import { NextResponse } from 'next/server';
import { z } from 'zod';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { getServerSession, hasProjectAccess, verifyCsrfRequest } from '@/lib/auth/session';
import { dispatchWhatsAppMessage, getWhatsAppServerConfig } from '@/lib/notifications/whatsapp';
import { formatIST } from '@/lib/time';

const sendWaSchema = z.object({
  recipientPhone: z.string().min(10).max(20),
  messageType: z.enum(['PAYMENT_CONFIRMATION', 'MONTHLY_REMINDER', 'AWARENESS', 'HELLO_TEST']),
  templateName: z.enum(['al_mahabah_awareness_ml', 'hello_world']).default('al_mahabah_awareness_ml'),
  languageCode: z.enum(['ml', 'en_US']).default('ml'),
  donorId: z.string().optional(),
  paymentId: z.string().optional(),
  dryRun: z.boolean().optional(),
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
  const logs = db
    .prepare('SELECT * FROM mahabah_whatsapp_messages ORDER BY created_at_utc DESC LIMIT 50')
    .all()
    .map((r: Record<string, unknown>) => ({
      ...r,
      createdAtIst: formatIST(String(r.created_at_utc)),
    }));

  // NEVER expose accessToken to frontend! Only public sender status!
  return NextResponse.json({
    providerStatus: {
      configured: cfg.enabled,
      displayPhoneNumber: cfg.displayPhoneNumber || null,
      verifiedName: cfg.verifiedName || null,
    },
    logs,
  });
}

export async function POST(req: Request) {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah', ['PROJECT_ADMIN', 'ACCOUNTANT', 'CLASS_LEADER', 'RECEIVER']);
  if (!access.authorized || !session) {
    return NextResponse.json({ error: access.reason || 'Forbidden' }, { status: 403 });
  }
  const csrf = await verifyCsrfRequest(session);
  if (!csrf.ok) return NextResponse.json({ error: csrf.error }, { status: 403 });

  const parsed = sendWaSchema.safeParse(await req.json().catch(() => null));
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
