import { NextResponse } from 'next/server';
import { ensurePlatformSeeded, getDb } from '@/lib/db';
import { createDonorPortalToken } from '@/lib/mahabah/donor-portal-token';
import { dispatchWhatsAppMessage, getWhatsAppSettings } from '@/lib/notifications/whatsapp';

/**
 * Automated monthly due reminder cron endpoint.
 * Hostinger Cron Job can call:
 *   GET https://app.ihyaussunna.in/api/cron/monthly-reminders
 * with header: x-cron-secret: <CRON_SECRET>
 *
 * Excludes One Time Payment donors (monthly_amount_paise = 0)
 * and donors who have already paid for the current month (balance_amount_paise = 0).
 */
export async function GET(req: Request) {
  const expectedSecret = process.env.CRON_SECRET;
  const providedSecret = req.headers.get('x-cron-secret') || new URL(req.url).searchParams.get('secret');
  if (!expectedSecret || providedSecret !== expectedSecret) {
    return NextResponse.json({ error: 'Unauthorized' }, { status: 401 });
  }

  await ensurePlatformSeeded();
  const settings = await getWhatsAppSettings();
  const istDay = Number(
    new Intl.DateTimeFormat('en-IN', { timeZone: 'Asia/Kolkata', day: 'numeric' }).format(new Date())
  );
  const force = new URL(req.url).searchParams.get('force') === '1';

  if (!force && istDay !== settings.reminder_day_1 && istDay !== settings.reminder_day_2) {
    return NextResponse.json({
      skipped: true,
      reason: `Today (IST day ${istDay}) is not reminder_day_1 (${settings.reminder_day_1}) or reminder_day_2 (${settings.reminder_day_2})`,
    });
  }

  const db = getDb();
  const candidates = db
    .prepare(`
      SELECT DISTINCT d.id as donor_id, d.name, d.whatsapp, d.phone,
        SUM(md.balance_amount_paise) as pending_paise,
        MIN(md.month_name) as month_name
      FROM mahabah_donors d
      JOIN mahabah_commitments mc ON mc.donor_id = d.id AND mc.is_active = 1
      JOIN mahabah_monthly_dues md ON md.donor_id = d.id
      WHERE d.is_active = 1
        AND mc.monthly_amount_paise > 0
        AND md.balance_amount_paise > 0
      GROUP BY d.id
      ORDER BY pending_paise DESC
      LIMIT 100
    `)
    .all() as Array<{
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
      templateName: settings.default_template || 'al_mahabah_monthly_due_ml',
      languageCode: settings.default_language || 'ml',
      donorId: c.donor_id,
    });
    if (res.sent || res.queued) sentCount += 1;
    else failedCount += 1;
  }

  return NextResponse.json({
    ok: true,
    istDay,
    targeted: candidates.length,
    sentCount,
    failedCount,
    skippedCount,
  });
}
