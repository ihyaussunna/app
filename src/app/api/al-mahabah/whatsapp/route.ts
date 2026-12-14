import { NextResponse } from 'next/server';
import { z } from 'zod';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { getServerSession, hasProjectAccess, verifyCsrfRequest } from '@/lib/auth/session';
import { recordAuditLog } from '@/lib/audit';
import {
  dispatchWhatsAppMessage,
  getWhatsAppServerConfig,
  getWhatsAppSettings,
  updateWhatsAppSettings,
} from '@/lib/notifications/whatsapp';
import { formatIST } from '@/lib/time';
import { createDonorPortalToken } from '@/lib/mahabah/donor-portal-token';

const sendWaSchema = z.object({
  action: z.literal('send_single').optional(),
  recipientPhone: z.string().min(10).max(20),
  messageType: z.enum(['PAYMENT_CONFIRMATION', 'MONTHLY_REMINDER', 'AWARENESS', 'HELLO_TEST']),
  templateName: z.string().min(2).max(80).default('al_mahabah_awareness_ml'),
  languageCode: z.enum(['ml', 'en_US']).default('ml'),
  donorId: z.string().optional(),
  paymentId: z.string().optional(),
  dryRun: z.boolean().optional(),
});

const batchRemindersSchema = z.object({
  action: z.literal('send_due_reminders'),
  classId: z.string().optional(),
  monthIndex: z.number().int().min(1).max(10).optional(),
  templateName: z.string().min(2).max(80).default('al_mahabah_awareness_ml'),
  languageCode: z.enum(['ml', 'en_US']).default('ml'),
  limit: z.number().int().min(1).max(50).default(25),
});

const retryFailedSchema = z.object({
  action: z.literal('retry_failed'),
  limit: z.number().int().min(1).max(25).default(10),
});

const settingsSchema = z.object({
  autoSendOnPayment: z.boolean().optional(),
  defaultTemplate: z.string().min(2).max(80).optional(),
  defaultLanguage: z.enum(['ml', 'en_US']).optional(),
  reminderDay1: z.number().int().min(1).max(28).optional(),
  reminderDay2: z.number().int().min(1).max(28).optional(),
  autoRetryFailed: z.boolean().optional(),
});

export async function GET() {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah', ['PROJECT_ADMIN', 'ACCOUNTANT', 'CLASS_LEADER', 'RECEIVER']);
  if (!access.authorized || !session) {
    return NextResponse.json({ error: access.reason || 'Forbidden' }, { status: 403 });
  }

  const db = getDb();
  const cfg = getWhatsAppServerConfig();
  const settings = await getWhatsAppSettings();
  const logs = db
    .prepare('SELECT * FROM mahabah_whatsapp_messages ORDER BY created_at_utc DESC LIMIT 80')
    .all()
    .map((r: Record<string, unknown>) => ({
      ...r,
      createdAtIst: formatIST(String(r.created_at_utc)),
    }));

  const statsRow = db
    .prepare(`
      SELECT
        COUNT(*) as total,
        SUM(CASE WHEN status = 'QUEUED' THEN 1 ELSE 0 END) as queued,
        SUM(CASE WHEN status = 'SENT' THEN 1 ELSE 0 END) as sent,
        SUM(CASE WHEN status = 'DELIVERED' THEN 1 ELSE 0 END) as delivered,
        SUM(CASE WHEN status = 'READ' THEN 1 ELSE 0 END) as read,
        SUM(CASE WHEN status = 'FAILED' THEN 1 ELSE 0 END) as failed
      FROM mahabah_whatsapp_messages
    `)
    .get() as Record<string, number>;

  // NEVER expose accessToken to frontend! Only public sender status!
  return NextResponse.json({
    providerStatus: {
      configured: cfg.enabled,
      displayPhoneNumber: cfg.displayPhoneNumber || null,
      verifiedName: cfg.verifiedName || null,
    },
    settings,
    stats: {
      total: statsRow.total || 0,
      queued: statsRow.queued || 0,
      sent: statsRow.sent || 0,
      delivered: statsRow.delivered || 0,
      read: statsRow.read || 0,
      failed: statsRow.failed || 0,
    },
    logs,
  });
}

export async function PUT(req: Request) {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah', ['PROJECT_ADMIN', 'ACCOUNTANT']);
  if (!access.authorized || !session || !access.grant) {
    return NextResponse.json({ error: access.reason || 'Only Admin or Accountant can update automation rules' }, { status: 403 });
  }
  const csrf = await verifyCsrfRequest(session);
  if (!csrf.ok) return NextResponse.json({ error: csrf.error }, { status: 403 });

  const parsed = settingsSchema.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return NextResponse.json({ error: 'Invalid WhatsApp automation settings' }, { status: 400 });
  }

  const next = await updateWhatsAppSettings(parsed.data);
  const db = getDb();
  recordAuditLog(db, {
    userId: session.userId,
    actorRole: access.grant.projectRole,
    projectSlug: 'al-mahabah',
    action: 'WHATSAPP_AUTOMATION_SETTINGS_UPDATED',
    entityType: 'mahabah_whatsapp_settings',
    entityId: 'default',
    newValue: next,
  });

  return NextResponse.json({ success: true, settings: next });
}

export async function POST(req: Request) {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah', ['PROJECT_ADMIN', 'ACCOUNTANT', 'CLASS_LEADER', 'RECEIVER']);
  if (!access.authorized || !session || !access.grant) {
    return NextResponse.json({ error: access.reason || 'Forbidden' }, { status: 403 });
  }
  const csrf = await verifyCsrfRequest(session);
  if (!csrf.ok) return NextResponse.json({ error: csrf.error }, { status: 403 });

  const rawBody = await req.json().catch(() => null);
  const db = getDb();

  if (rawBody?.action === 'send_due_reminders') {
    if (!['PROJECT_ADMIN', 'ACCOUNTANT', 'CLASS_LEADER'].includes(access.grant.projectRole) && session.globalRole !== 'SUPER_ADMIN') {
      return NextResponse.json({ error: 'Batch reminders require Admin, Accountant, or Class Leader role' }, { status: 403 });
    }
    const parsed = batchRemindersSchema.safeParse(rawBody);
    if (!parsed.success) return NextResponse.json({ error: 'Invalid batch reminder payload' }, { status: 400 });

    const whereParts = ['d.is_active = 1', 'md.balance_amount_paise > 0', 'mc.monthly_amount_paise > 0'];
    const args: Array<string | number> = [];
    if (parsed.data.classId) {
      whereParts.push('r.class_id = ?');
      args.push(parsed.data.classId);
    }
    if (parsed.data.monthIndex) {
      whereParts.push('md.month_index = ?');
      args.push(parsed.data.monthIndex);
    }

    const candidates = db
      .prepare(`
        SELECT DISTINCT d.id as donor_id, d.name, d.whatsapp, d.phone,
          SUM(md.balance_amount_paise) as pending_paise,
          MIN(md.month_name) as month_name
        FROM mahabah_donors d
        JOIN mahabah_commitments mc ON mc.donor_id = d.id AND mc.is_active = 1
        JOIN mahabah_monthly_dues md ON md.donor_id = d.id
        LEFT JOIN mahabah_receivers r ON r.id = d.assigned_receiver_id
        WHERE ${whereParts.join(' AND ')}
        GROUP BY d.id
        ORDER BY pending_paise DESC
        LIMIT ?
      `)
      .all(...args, parsed.data.limit) as Array<{
        donor_id: string;
        name: string;
        whatsapp: string;
        phone: string | null;
        pending_paise: number;
        month_name: string;
      }>;

    const appUrl = (process.env.NEXT_PUBLIC_APP_URL || 'https://app.ihyaussunna.in').replace(/\/+$/, '');
    let sentCount = 0;
    let failedCount = 0;
    let skippedCount = 0;
    for (const c of candidates) {
      const targetPhone = (c.whatsapp || c.phone || '').replace(/\D/g, '');
      if (targetPhone.length < 10) {
        skippedCount += 1;
        continue;
      }
      const portalUrl = `${appUrl}/donor/${createDonorPortalToken(c.donor_id)}`;
      const res = await dispatchWhatsAppMessage({
        recipientPhone: targetPhone,
        messageType: 'MONTHLY_REMINDER',
        templateName: parsed.data.templateName,
        languageCode: parsed.data.languageCode,
        donorId: c.donor_id,
      });
      if (res.sent || res.queued) sentCount += 1;
      else failedCount += 1;
    }

    return NextResponse.json({
      success: true,
      targeted: candidates.length,
      sentCount,
      failedCount,
      skippedCount,
    });
  }

  if (rawBody?.action === 'retry_failed') {
    const parsed = retryFailedSchema.safeParse(rawBody);
    if (!parsed.success) return NextResponse.json({ error: 'Invalid retry payload' }, { status: 400 });

    const failedRows = db
      .prepare(`SELECT id, donor_id, payment_id, recipient_phone, message_type, template_name FROM mahabah_whatsapp_messages WHERE status = 'FAILED' ORDER BY created_at_utc DESC LIMIT ?`)
      .all(parsed.data.limit) as Array<{
        id: string;
        donor_id: string | null;
        payment_id: string | null;
        recipient_phone: string;
        message_type: 'PAYMENT_CONFIRMATION' | 'MONTHLY_REMINDER' | 'AWARENESS' | 'HELLO_TEST';
        template_name: string;
      }>;

    let retried = 0;
    let succeeded = 0;
    for (const row of failedRows) {
      retried += 1;
      const lang = row.template_name === 'hello_world' ? 'en_US' : 'ml';
      const out = await dispatchWhatsAppMessage({
        recipientPhone: row.recipient_phone,
        messageType: row.message_type,
        templateName: row.template_name,
        languageCode: lang,
        donorId: row.donor_id,
        paymentId: row.payment_id,
      });
      if (out.sent || out.queued) succeeded += 1;
    }

    return NextResponse.json({ success: true, retried, succeeded });
  }

  const parsed = sendWaSchema.safeParse(rawBody);
  if (!parsed.success) {
    return NextResponse.json({ error: 'Invalid WhatsApp dispatch payload' }, { status: 400 });
  }

  try {
    const out = await dispatchWhatsAppMessage(parsed.data);
    return NextResponse.json(out);
  } catch (err: unknown) {
    return NextResponse.json({ error: err instanceof Error ? err.message : 'WhatsApp send failed' }, { status: 400 });
  }
}
