import crypto from 'node:crypto';
import { NextResponse } from 'next/server';
import { ensurePlatformSeeded, getDb } from '@/lib/db';

function verifyMetaWebhookSignature(rawBody: string, signatureHeader: string | null, appSecret: string): boolean {
  if (!signatureHeader || !signatureHeader.startsWith('sha256=')) return false;
  const providedHex = signatureHeader.slice('sha256='.length).trim();
  const expectedHex = crypto.createHmac('sha256', appSecret).update(rawBody, 'utf8').digest('hex');
  const providedBuf = Buffer.from(providedHex, 'hex');
  const expectedBuf = Buffer.from(expectedHex, 'hex');
  if (providedBuf.length === 0 || providedBuf.length !== expectedBuf.length) return false;
  return crypto.timingSafeEqual(providedBuf, expectedBuf);
}

/**
 * Meta WhatsApp Cloud API Webhook Challenge Verification (GET).
 */
export async function GET(req: Request) {
  const { searchParams } = new URL(req.url);
  const mode = searchParams.get('hub.mode');
  const token = searchParams.get('hub.verify_token');
  const challenge = searchParams.get('hub.challenge');
  const expectedToken = (process.env.WHATSAPP_WEBHOOK_VERIFY_TOKEN || 'ihyaussunna_wa_verify_2026').trim();

  if (mode === 'subscribe' && token && token === expectedToken && challenge) {
    return new NextResponse(challenge, { status: 200, headers: { 'Content-Type': 'text/plain' } });
  }

  return NextResponse.json({ error: 'Invalid webhook verification token' }, { status: 403 });
}

interface MetaWebhookStatus {
  id?: string;
  status?: string;
  errors?: Array<{
    code?: number;
    title?: string;
    message?: string;
    error_data?: { details?: string };
  }>;
}

/**
 * Meta WhatsApp Cloud API Delivery Status Webhook (POST).
 * Updates mahabah_whatsapp_messages from SENT -> DELIVERED / READ / FAILED with exact Meta error reasons.
 */
export async function POST(req: Request) {
  const rawBody = await req.text();
  const appSecret = (process.env.WHATSAPP_APP_SECRET || '').trim();
  if (appSecret) {
    const signature = req.headers.get('x-hub-signature-256');
    if (!verifyMetaWebhookSignature(rawBody, signature, appSecret)) {
      return NextResponse.json({ error: 'Invalid Meta webhook signature' }, { status: 401 });
    }
  }

  let payload: {
    entry?: Array<{
      changes?: Array<{
        value?: {
          statuses?: MetaWebhookStatus[];
        };
      }>;
    }>;
  };

  try {
    payload = JSON.parse(rawBody);
  } catch {
    return NextResponse.json({ error: 'Invalid JSON payload' }, { status: 400 });
  }

  await ensurePlatformSeeded();
  const db = getDb();
  const statusMap: Record<string, string> = {
    sent: 'SENT',
    delivered: 'DELIVERED',
    read: 'READ',
    failed: 'FAILED',
  };

  let updated = 0;
  for (const entry of payload.entry || []) {
    for (const change of entry.changes || []) {
      for (const st of change.value?.statuses || []) {
        if (!st.id || !st.status) continue;
        const mapped = statusMap[st.status.toLowerCase()];
        if (!mapped) continue;

        const firstErr = st.errors?.[0];
        const errText = firstErr
          ? `[${firstErr.code ?? 'META'}] ${firstErr.title || firstErr.message || 'Delivery failed'}${firstErr.error_data?.details ? ` — ${firstErr.error_data.details}` : ''}`
          : null;

        const info = db
          .prepare(`UPDATE mahabah_whatsapp_messages SET status = ?, error_message = COALESCE(?, error_message) WHERE provider_wamid = ?`)
          .run(mapped, errText, st.id);
        updated += Number(info.changes || 0);
      }
    }
  }

  return NextResponse.json({ received: true, updated });
}
