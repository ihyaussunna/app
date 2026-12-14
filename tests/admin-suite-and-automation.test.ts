import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { ensurePlatformSeeded, getDb, resetDbForTests, resetSeedFlagForTests } from '@/lib/db';
import {
  autoDispatchPaymentWhatsApp,
  getWhatsAppSettings,
  updateWhatsAppSettings,
} from '@/lib/notifications/whatsapp';
import { parseMonthlyPlanPaise, purgeDemoData, toSafeIso } from '@/lib/mahabah/legacy-sync';
import { createDonorPortalToken, verifyDonorPortalToken } from '@/lib/mahabah/donor-portal-token';

const dbFile = path.join(os.tmpdir(), `ihya_admin_suite_${Date.now()}_${Math.random().toString(16).slice(2)}.db`);

beforeAll(async () => {
  resetDbForTests(dbFile);
  resetSeedFlagForTests();
  await ensurePlatformSeeded();
});

afterAll(() => {
  resetDbForTests();
  resetSeedFlagForTests();
  try {
    fs.rmSync(dbFile, { force: true });
  } catch {}
});

describe('AL MAHABAH Admin Suite & WhatsApp Automation', () => {
  it('seeds all 16 union classes and official student roster CSV is present', () => {
    const db = getDb();
    const classes = db.prepare('SELECT code FROM mahabah_classes ORDER BY code ASC').all() as Array<{ code: string }>;
    const codes = classes.map((c) => c.code);
    expect(codes.length).toBeGreaterThanOrEqual(16);
    expect(codes).toEqual(
      expect.arrayContaining(['THQ', 'U1', 'U2', 'UT3', 'UH3', 'S3', 'ID3', 'NF3', 'UT4', 'UH4', 'S4', 'ID4', 'NF4', 'L2', 'L3', 'L4'])
    );

    const rosterPath = path.join(process.cwd(), 'src', 'data', 'students_roster.csv');
    expect(fs.existsSync(rosterPath)).toBe(true);
    const lines = fs.readFileSync(rosterPath, 'utf8').trim().split(/\r?\n/);
    expect(lines.length).toBe(1251); // 1 header + 1250 student campaigners
  });

  it('persists WhatsApp automation rules and respects auto-send toggle cleanly', async () => {
    const initial = await getWhatsAppSettings();
    expect(initial.auto_send_on_payment).toBe(1);

    const updated = await updateWhatsAppSettings({
      autoSendOnPayment: false,
      reminderDay1: 2,
      reminderDay2: 15,
    });
    expect(updated.auto_send_on_payment).toBe(0);
    expect(updated.reminder_day_1).toBe(2);
    expect(updated.reminder_day_2).toBe(15);

    const skipped = await autoDispatchPaymentWhatsApp({ donorId: 'dnr-shafi', paymentId: 'pay-seed-001' });
    expect(skipped).toEqual({ skipped: true, reason: 'Auto-send disabled' });

    await updateWhatsAppSettings({ autoSendOnPayment: true });
  });

  it('purges seeded demo donors and sample ₹700 payment cleanly while keeping superadmin and 16 classes', async () => {
    const res = await purgeDemoData('usr-admin');
    expect(res.removedPayments).toBe(1);
    expect(res.removedDonors).toBe(2);

    const db = getDb();
    const donorCnt = (db.prepare('SELECT COUNT(*) as c FROM mahabah_donors').get() as { c: number }).c;
    const payCnt = (db.prepare('SELECT COUNT(*) as c FROM mahabah_payments').get() as { c: number }).c;
    const adminRow = db.prepare("SELECT username FROM users WHERE username = 'superadmin'").get() as { username: string } | undefined;
    expect(donorCnt).toBe(0);
    expect(payCnt).toBe(0);
    expect(adminRow?.username).toBe('superadmin');
  });

  it('parses MySQL Date instances and invalid dates safely in toSafeIso', () => {
    const fb = '2026-12-09T00:00:00.000Z';
    expect(toSafeIso(new Date('2026-12-08T10:15:00Z'), fb)).toBe('2026-12-08T10:15:00.000Z');
    expect(toSafeIso('2026-12-08', fb, true)).toBe('2026-12-08T06:30:00.000Z');
    expect(toSafeIso('0000-00-00', fb, true)).toBe(fb);
    expect(toSafeIso(new Date('invalid'), fb)).toBe(fb);
    expect(toSafeIso(null, fb)).toBe(fb);
  });

  it('inserts legacy cash handovers with admin_remarks cleanly against live SQLite schema', () => {
    const db = getDb();
    db.prepare(`INSERT OR IGNORE INTO mahabah_receivers (id, user_id, class_id, reg_number, hn_number, is_verified, created_at_utc) VALUES ('rec-ho-test', 'usr-admin', 'cls-thq', '9999', '99', 1, '2026-12-09T00:00:00.000Z')`).run();
    const res = db.prepare(`
      INSERT OR IGNORE INTO mahabah_cash_handovers (
        id, handover_number, receiver_id, class_id, stage, submitted_amount_paise,
        leader_verified_amount_paise, admin_deposited_amount_paise, admin_remarks,
        bank_account_ref, deposit_slip_no, submitted_at_utc, leader_verified_at_utc, admin_deposited_at_utc
      ) VALUES ('ho-test-1', 'LGC-HO-TEST', 'rec-ho-test', 'cls-thq', 'ADMIN_DEPOSITED', 50000, 50000, 50000, 'Verified', 'LEGACY-PORTAL', 'SLIP-1', '2026-12-09T00:00:00.000Z', '2026-12-09T00:00:00.000Z', '2026-12-09T00:00:00.000Z')
    `).run();
    expect(Number(res.changes)).toBe(1);
  });

  it('parses legacy month_plan strings into exact monthly paise', () => {
    expect(parseMonthlyPlanPaise('100/MONTH', 60000, 4)).toBe(10000);
    expect(parseMonthlyPlanPaise('200/MONTH', 80000, 4)).toBe(20000);
    expect(parseMonthlyPlanPaise('500', 50000, 1)).toBe(50000);
    expect(parseMonthlyPlanPaise('One Time Payment', 60000, 4)).toBe(0);
    expect(parseMonthlyPlanPaise('', 25000, 1)).toBe(25000);
  });

  it('creates and verifies HMAC-signed donor portal tokens', () => {
    const token = createDonorPortalToken('dnr-lgc-1648');
    expect(verifyDonorPortalToken(token)).toBe('dnr-lgc-1648');
    expect(verifyDonorPortalToken(`${token}tampered`)).toBeNull();
    expect(verifyDonorPortalToken('invalid')).toBeNull();
  });
});
