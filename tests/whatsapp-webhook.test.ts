import crypto from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { GET, POST } from '@/app/api/webhooks/whatsapp/route';
import { resetDbForTests, resetSeedFlagForTests, ensurePlatformSeeded, getDb } from '@/lib/db';

const dbFile = path.join(os.tmpdir(), `ihya_wa_webhook_${Date.now()}_${Math.random().toString(16).slice(2)}.db`);

beforeAll(async () => {
  process.env.WHATSAPP_WEBHOOK_VERIFY_TOKEN = 'test_verify_token';
  process.env.WHATSAPP_APP_SECRET = 'test_app_secret_123';
  resetDbForTests(dbFile);
  resetSeedFlagForTests();
  await ensurePlatformSeeded();
});

afterAll(() => {
  resetDbForTests();
  resetSeedFlagForTests();
  delete process.env.WHATSAPP_WEBHOOK_VERIFY_TOKEN;
  delete process.env.WHATSAPP_APP_SECRET;
  try {
    fs.rmSync(dbFile, { force: true });
  } catch {}
});

describe('Meta WhatsApp Webhook Handler', () => {
  it('verifies hub.challenge on valid subscribe token and rejects invalid token', async () => {
    const okRes = await GET(
      new Request('https://app.ihyaussunna.in/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=test_verify_token&hub.challenge=CHALLENGE_999')
    );
    expect(okRes.status).toBe(200);
    expect(await okRes.text()).toBe('CHALLENGE_999');

    const badRes = await GET(
      new Request('https://app.ihyaussunna.in/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=X')
    );
    expect(badRes.status).toBe(403);
  });

  it('rejects forged signature and records asynchronous FAILED error details on valid webhook', async () => {
    const db = getDb();
    const wamid = 'wamid.TEST_FAILED_131042';
    db.prepare(`
      INSERT INTO mahabah_whatsapp_messages (id, recipient_phone, message_type, template_name, status, provider_wamid, created_at_utc)
      VALUES ('wa-test-1', '917012450418', 'AWARENESS', 'al_mahabah_awareness_ml', 'SENT', ?, '2026-12-08T11:00:00.000Z')
    `).run(wamid);

    const payload = JSON.stringify({
      entry: [
        {
          changes: [
            {
              value: {
                statuses: [
                  {
                    id: wamid,
                    status: 'failed',
                    errors: [
                      {
                        code: 131042,
                        title: 'Business eligibility payment issue',
                        error_data: { details: 'Message failed to send because there were one or more errors related to your payment method.' },
                      },
                    ],
                  },
                ],
              },
            },
          ],
        },
      ],
    });

    const forgedRes = await POST(
      new Request('https://app.ihyaussunna.in/api/webhooks/whatsapp', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'x-hub-signature-256': 'sha256=0000' },
        body: payload,
      })
    );
    expect(forgedRes.status).toBe(401);

    const validSig = 'sha256=' + crypto.createHmac('sha256', 'test_app_secret_123').update(payload, 'utf8').digest('hex');
    const validRes = await POST(
      new Request('https://app.ihyaussunna.in/api/webhooks/whatsapp', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'x-hub-signature-256': validSig },
        body: payload,
      })
    );
    expect(validRes.status).toBe(200);
    const body = await validRes.json();
    expect(body.updated).toBe(1);

    const row = db.prepare('SELECT status, error_message FROM mahabah_whatsapp_messages WHERE provider_wamid = ?').get(wamid) as {
      status: string;
      error_message: string;
    };
    expect(row.status).toBe('FAILED');
    expect(row.error_message).toContain('131042');
    expect(row.error_message).toContain('Business eligibility payment issue');
  });
});
