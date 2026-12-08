import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { nowUtcIso } from '@/lib/time';

export interface WhatsAppServerConfig {
  wabaId: string;
  phoneId: string;
  displayPhoneNumber: string;
  verifiedName: string;
  accessToken: string;
  enabled: boolean;
}

/**
 * Resolves WhatsApp Cloud API config strictly on the server.
 * Never exposes tokens to any frontend API or client component.
 */
export function getWhatsAppServerConfig(): WhatsAppServerConfig {
  const fromEnv: WhatsAppServerConfig = {
    wabaId: (process.env.WHATSAPP_WABA_ID || '').trim(),
    phoneId: (process.env.WHATSAPP_PHONE_ID || '').trim(),
    displayPhoneNumber: (process.env.WHATSAPP_DISPLAY_PHONE || '').trim(),
    verifiedName: (process.env.WHATSAPP_VERIFIED_NAME || '').trim(),
    accessToken: (process.env.WHATSAPP_ACCESS_TOKEN || '').trim(),
    enabled: Boolean(process.env.WHATSAPP_PHONE_ID && process.env.WHATSAPP_ACCESS_TOKEN),
  };

  if (fromEnv.enabled) return fromEnv;

  const cfgPath = path.join(process.cwd(), 'integrations.json');
  if (fs.existsSync(cfgPath)) {
    try {
      const parsed = JSON.parse(fs.readFileSync(cfgPath, 'utf8'));
      const wa = parsed.whatsapp || {};
      return {
        wabaId: String(wa.wabaId || ''),
        phoneId: String(wa.phoneId || ''),
        displayPhoneNumber: String(wa.displayPhoneNumber || ''),
        verifiedName: String(wa.verifiedName || ''),
        accessToken: String(wa.accessToken || ''),
        enabled: Boolean(wa.enabled && wa.phoneId && wa.accessToken),
      };
    } catch {}
  }

  return fromEnv;
}

export async function dispatchWhatsAppMessage(params: {
  recipientPhone: string;
  messageType: 'PAYMENT_CONFIRMATION' | 'MONTHLY_REMINDER' | 'AWARENESS' | 'HELLO_TEST';
  templateName: string;
  languageCode: string;
  donorId?: string | null;
  paymentId?: string | null;
  dryRun?: boolean;
}) {
  await ensurePlatformSeeded();
  const db = getDb();
  const cfg = getWhatsAppServerConfig();
  const now = nowUtcIso();

  let cleanPhone = params.recipientPhone.replace(/\D/g, '');
  if (cleanPhone.length === 10) cleanPhone = '91' + cleanPhone;
  if (cleanPhone.length < 10) {
    throw new Error('Invalid recipient WhatsApp phone number.');
  }

  // Deduplication check for payment confirmations (prevents duplicate sends for same event/payment)
  if (params.paymentId && params.messageType === 'PAYMENT_CONFIRMATION') {
    const existing = db
      .prepare(`SELECT id, status, provider_wamid FROM mahabah_whatsapp_messages WHERE payment_id = ? AND message_type = 'PAYMENT_CONFIRMATION' AND status IN ('SENT', 'DELIVERED', 'READ')`)
      .get(params.paymentId) as { id: string; status: string; provider_wamid: string } | undefined;
    if (existing) {
      return { duplicatePrevented: true, messageLogId: existing.id, wamid: existing.provider_wamid, status: existing.status };
    }
  }

  const logId = `wa-${crypto.randomUUID()}`;
  db.prepare(`
    INSERT INTO mahabah_whatsapp_messages (id, donor_id, payment_id, recipient_phone, message_type, template_name, status, created_at_utc)
    VALUES (?, ?, ?, ?, ?, ?, 'QUEUED', ?)
  `).run(logId, params.donorId ?? null, params.paymentId ?? null, cleanPhone, params.messageType, params.templateName, now);

  if (params.dryRun || !cfg.enabled || (process.env.VITEST === 'true' && process.env.WHATSAPP_FORCE_NETWORK_IN_TESTS !== 'true')) {
    db.prepare(`UPDATE mahabah_whatsapp_messages SET status = 'QUEUED', error_message = ? WHERE id = ?`).run(
      params.dryRun
        ? 'Dry-run queued cleanly'
        : process.env.VITEST === 'true'
          ? 'Test environment dry-run queued cleanly'
          : 'WhatsApp Cloud credentials not active in server env',
      logId
    );
    return { queued: true, messageLogId: logId, status: 'QUEUED' };
  }

  const metaRes = await fetch(`https://graph.facebook.com/v21.0/${cfg.phoneId}/messages`, {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${cfg.accessToken}`,
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({
      messaging_product: 'whatsapp',
      to: cleanPhone,
      type: 'template',
      template: {
        name: params.templateName,
        language: { code: params.languageCode },
      },
    }),
  });

  const metaData = (await metaRes.json()) as { messages?: Array<{ id: string }>; error?: { message: string } };
  if (metaRes.ok && metaData.messages?.[0]?.id) {
    const wamid = metaData.messages[0].id;
    db.prepare(`UPDATE mahabah_whatsapp_messages SET status = 'SENT', provider_wamid = ?, sent_at_utc = ? WHERE id = ?`).run(
      wamid,
      nowUtcIso(),
      logId
    );
    return { sent: true, messageLogId: logId, wamid, status: 'SENT' };
  }

  const errMsg = metaData.error?.message || `Meta Graph API HTTP ${metaRes.status}`;
  db.prepare(`UPDATE mahabah_whatsapp_messages SET status = 'FAILED', error_message = ? WHERE id = ?`).run(errMsg, logId);
  return { sent: false, messageLogId: logId, status: 'FAILED', error: errMsg };
}

export interface WhatsAppAutomationSettings {
  auto_send_on_payment: number;
  default_template: string;
  default_language: string;
  reminder_day_1: number;
  reminder_day_2: number;
  auto_retry_failed: number;
  updated_at_utc: string;
}

export async function getWhatsAppSettings(): Promise<WhatsAppAutomationSettings> {
  await ensurePlatformSeeded();
  const db = getDb();
  const row = db.prepare(`SELECT * FROM mahabah_whatsapp_settings WHERE id = 'default' LIMIT 1`).get() as
    | WhatsAppAutomationSettings
    | undefined;
  if (row) return row;
  return {
    auto_send_on_payment: 1,
    default_template: 'al_mahabah_awareness_ml',
    default_language: 'ml',
    reminder_day_1: 1,
    reminder_day_2: 10,
    auto_retry_failed: 0,
    updated_at_utc: nowUtcIso(),
  };
}

export async function updateWhatsAppSettings(patch: {
  autoSendOnPayment?: boolean;
  defaultTemplate?: string;
  defaultLanguage?: string;
  reminderDay1?: number;
  reminderDay2?: number;
  autoRetryFailed?: boolean;
}) {
  const current = await getWhatsAppSettings();
  const db = getDb();
  const now = nowUtcIso();
  const next = {
    auto_send_on_payment: patch.autoSendOnPayment !== undefined ? (patch.autoSendOnPayment ? 1 : 0) : current.auto_send_on_payment,
    default_template: patch.defaultTemplate || current.default_template,
    default_language: patch.defaultLanguage || current.default_language,
    reminder_day_1: patch.reminderDay1 ?? current.reminder_day_1,
    reminder_day_2: patch.reminderDay2 ?? current.reminder_day_2,
    auto_retry_failed: patch.autoRetryFailed !== undefined ? (patch.autoRetryFailed ? 1 : 0) : current.auto_retry_failed,
    updated_at_utc: now,
  };
  db.prepare(`
    INSERT INTO mahabah_whatsapp_settings (
      id, auto_send_on_payment, default_template, default_language, reminder_day_1, reminder_day_2, auto_retry_failed, updated_at_utc
    ) VALUES ('default', ?, ?, ?, ?, ?, ?, ?)
    ON CONFLICT(id) DO UPDATE SET
      auto_send_on_payment = excluded.auto_send_on_payment,
      default_template = excluded.default_template,
      default_language = excluded.default_language,
      reminder_day_1 = excluded.reminder_day_1,
      reminder_day_2 = excluded.reminder_day_2,
      auto_retry_failed = excluded.auto_retry_failed,
      updated_at_utc = excluded.updated_at_utc
  `).run(
    next.auto_send_on_payment,
    next.default_template,
    next.default_language,
    next.reminder_day_1,
    next.reminder_day_2,
    next.auto_retry_failed,
    now
  );
  return next;
}

/**
 * Automatically dispatches a WhatsApp confirmation if auto_send_on_payment is active.
 * Failsafe: never throws so financial ledger mutations cannot be rolled back by gateway issues.
 */
export async function autoDispatchPaymentWhatsApp(params: { donorId: string; paymentId: string }) {
  try {
    const settings = await getWhatsAppSettings();
    if (!settings.auto_send_on_payment) {
      return { skipped: true, reason: 'Auto-send disabled' };
    }
    const db = getDb();
    const donor = db
      .prepare('SELECT whatsapp, phone FROM mahabah_donors WHERE id = ? LIMIT 1')
      .get(params.donorId) as { whatsapp?: string; phone?: string } | undefined;
    const rawPhone = (donor?.whatsapp || donor?.phone || '').replace(/\D/g, '');
    if (rawPhone.length < 10) {
      return { skipped: true, reason: 'No valid donor WhatsApp number' };
    }
    return await dispatchWhatsAppMessage({
      recipientPhone: rawPhone,
      messageType: 'PAYMENT_CONFIRMATION',
      templateName: settings.default_template,
      languageCode: settings.default_language,
      donorId: params.donorId,
      paymentId: params.paymentId,
    });
  } catch (err) {
    return {
      skipped: true,
      reason: err instanceof Error ? err.message : 'Auto-dispatch failed cleanly',
    };
  }
}
