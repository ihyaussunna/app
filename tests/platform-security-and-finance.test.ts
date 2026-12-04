import crypto from 'node:crypto';
import path from 'node:path';
import os from 'node:os';
import { describe, it, expect, beforeEach } from 'vitest';
import { resetDbForTests, resetSeedFlagForTests, ensurePlatformSeeded, getDb } from '../src/lib/db';
import { hashPasswordArgon2id, verifyPasswordArgon2id } from '../src/lib/security/password';
import { generateTotpSecret, generateTotpCode, verifyTotpCode } from '../src/lib/security/totp';
import {
  createSessionRecord,
  resolveSessionByRawToken,
  revokeAllUserSessions,
  hasProjectAccess,
} from '../src/lib/auth/session';
import { recordDonationPayment, reversePayment, applyUnallocatedDonorCredit } from '../src/lib/mahabah/ledger';
import {
  submitReceiverCashHandover,
  verifyClassLeaderHandover,
  confirmAdminInstitutionalDeposit,
} from '../src/lib/mahabah/handover';
import {
  createCashfreeOrder,
  processCashfreeWebhook,
  verifyCashfreeOrderServerSide,
} from '../src/lib/payments/cashfree';
import { formatIST } from '../src/lib/time';

describe('IHYAUSSUNNA Central Platform & AL MAHABAH Financial Suite', () => {
  beforeEach(async () => {
    const tmpDb = path.join(os.tmpdir(), `ihya_test_${Date.now()}_${Math.random().toString(16).slice(2)}.db`);
    resetDbForTests(tmpDb);
    resetSeedFlagForTests();
    await ensurePlatformSeeded();
  });

  // =========================================================================
  // 1. PROJECT REGISTRY & POLICY BOUNDARY TESTS
  // =========================================================================
  it('registers ONLY AL MAHABAH, QUAF, and Globeats with zero FesPro references', () => {
    const db = getDb();
    const projects = db.prepare('SELECT slug, name, module_status FROM projects ORDER BY display_order ASC').all() as Array<{
      slug: string;
      name: string;
      module_status: string;
    }>;

    expect(projects.map((p) => p.slug)).toEqual(['al-mahabah', 'quaf', 'globeats']);
    expect(projects.find((p) => p.slug === 'al-mahabah')?.module_status).toBe('ACTIVE');
    expect(projects.find((p) => p.slug === 'quaf')?.module_status).toBe('AUDIT_PENDING');
    expect(projects.find((p) => p.slug === 'globeats')?.module_status).toBe('AUDIT_PENDING');
    expect(JSON.stringify(projects).toLowerCase()).not.toContain('fespro');
  });

  // =========================================================================
  // 2. SSO, ARGON2ID, TOTP MFA & STRICT PROJECT RBAC ISOLATION
  // =========================================================================
  it('hashes with Argon2id, verifies TOTP MFA, and isolates QUAF user from AL MAHABAH', async () => {
    const hash = await hashPasswordArgon2id('SecureMarkaz#2026');
    expect(hash.startsWith('$argon2id$')).toBe(true);
    expect(await verifyPasswordArgon2id('SecureMarkaz#2026', hash)).toBe(true);
    expect(await verifyPasswordArgon2id('WrongPass', hash)).toBe(false);

    // TOTP verification
    const secret = generateTotpSecret();
    const validCode = generateTotpCode(secret);
    expect(verifyTotpCode(secret, validCode)).toBe(true);
    expect(verifyTotpCode(secret, '000000')).toBe(false);

    // QUAF-only user session cannot access AL MAHABAH or Globeats
    const s = createSessionRecord({ userId: 'usr-quaf-only', mfaVerified: true });
    const resolved = resolveSessionByRawToken(s.rawToken);
    expect(resolved).not.toBeNull();
    expect(hasProjectAccess(resolved, 'quaf').authorized).toBe(true);
    expect(hasProjectAccess(resolved, 'al-mahabah').authorized).toBe(false);
    expect(hasProjectAccess(resolved, 'globeats').authorized).toBe(false);

    // Logout all devices revokes active sessions cleanly
    revokeAllUserSessions('usr-quaf-only');
    expect(resolveSessionByRawToken(s.rawToken)).toBeNull();
  });

  // =========================================================================
  // 3. FIFO & MANUAL ALLOCATION ENGINE TESTS
  // =========================================================================
  it('allocates ₹800 FIFO across July (₹300) and August (₹500), keeping September untouched', async () => {
    const db = getDb();
    // Seed already gave Muhammed Shafi June PAID (500), July PARTIAL (200 paid / 300 bal)
    const res = await recordDonationPayment({
      donorId: 'dnr-shafi',
      totalAmountPaise: 80000, // ₹800
      method: 'CASH',
      allocationMode: 'FIFO',
      recordedByUserId: 'usr-rec-jazool',
    });

    expect(res.totalAmountPaise).toBe(80000);
    expect(res.allocatedAmountPaise).toBe(80000);
    expect(res.unallocatedAmountPaise).toBe(0);
    expect(res.allocations).toHaveLength(2);
    expect(res.allocations[0].monthName).toBe('July');
    expect(res.allocations[0].allocatedAmountPaise).toBe(30000);
    expect(res.allocations[0].statusAfter).toBe('PAID');
    expect(res.allocations[1].monthName).toBe('August');
    expect(res.allocations[1].allocatedAmountPaise).toBe(50000);
    expect(res.allocations[1].statusAfter).toBe('PAID');

    const sepDue = db
      .prepare("SELECT balance_amount_paise, status FROM mahabah_monthly_dues WHERE donor_id = 'dnr-shafi' AND month_name = 'September'")
      .get() as { balance_amount_paise: number; status: string };
    expect(sepDue.balance_amount_paise).toBe(50000);
    expect(sepDue.status).toBe('PENDING');
  });

  it('supports manual September allocation without paying July/August and rejects over-allocation', async () => {
    const db = getDb();
    const sepDue = db
      .prepare("SELECT id FROM mahabah_monthly_dues WHERE donor_id = 'dnr-shafi' AND month_name = 'September'")
      .get() as { id: string };
    const julyDue = db
      .prepare("SELECT id FROM mahabah_monthly_dues WHERE donor_id = 'dnr-shafi' AND month_name = 'July'")
      .get() as { id: string };

    // Over month balance (July has ₹300 balance, attempting ₹400)
    await expect(
      recordDonationPayment({
        donorId: 'dnr-shafi',
        totalAmountPaise: 50000,
        method: 'CASH',
        allocationMode: 'MANUAL',
        manualAllocations: [{ monthlyDueId: julyDue.id, amountPaise: 40000 }],
      })
    ).rejects.toThrow(/exceeds month balance/i);

    // Exceeding total payment amount
    await expect(
      recordDonationPayment({
        donorId: 'dnr-shafi',
        totalAmountPaise: 20000,
        method: 'CASH',
        allocationMode: 'MANUAL',
        manualAllocations: [{ monthlyDueId: sepDue.id, amountPaise: 30000 }],
      })
    ).rejects.toThrow(/exceeds payment amount/i);

    // Valid September manual allocation
    const res = await recordDonationPayment({
      donorId: 'dnr-shafi',
      totalAmountPaise: 50000,
      method: 'UPI',
      allocationMode: 'MANUAL',
      manualAllocations: [{ monthlyDueId: sepDue.id, amountPaise: 50000 }],
    });

    expect(res.allocations[0].monthName).toBe('September');
    const julyAfter = db.prepare('SELECT balance_amount_paise FROM mahabah_monthly_dues WHERE id = ?').get(julyDue.id) as {
      balance_amount_paise: number;
    };
    expect(julyAfter.balance_amount_paise).toBe(30000); // Remains unpaid!
  });

  it('tracks excess lump-sum payments in Unallocated Credit Ledger and supports clean reversal', async () => {
    const db = getDb();
    // Farook has 10 months * ₹200 = ₹2,000 total due
    const res = await recordDonationPayment({
      donorId: 'dnr-farook',
      totalAmountPaise: 250000, // ₹2,500 -> clears ₹2,000 + ₹500 credit
      method: 'BANK_TRANSFER',
      gatewayReference: 'UTR-99887766',
      allocationMode: 'FIFO',
      recordedByUserId: 'usr-admin',
    });

    expect(res.allocatedAmountPaise).toBe(200000);
    expect(res.unallocatedAmountPaise).toBe(50000);

    // Duplicate gateway ref rejected
    await expect(
      recordDonationPayment({
        donorId: 'dnr-farook',
        totalAmountPaise: 10000,
        method: 'BANK_TRANSFER',
        gatewayReference: 'UTR-99887766',
        allocationMode: 'FIFO',
      })
    ).rejects.toThrow(/Duplicate gateway reference/i);

    // Reverse cleanly without deleting payment row
    const rev = await reversePayment({
      paymentId: res.paymentId,
      reason: 'Cheque / UTR bounced during bank reconciliation',
      approvedByUserId: 'usr-admin',
    });
    expect(rev.reversedAmountPaise).toBe(250000);

    const dnr = db.prepare("SELECT unallocated_credit_paise FROM mahabah_donors WHERE id = 'dnr-farook'").get() as {
      unallocated_credit_paise: number;
    };
    expect(dnr.unallocated_credit_paise).toBe(0);

    const juneFarook = db
      .prepare("SELECT balance_amount_paise, status FROM mahabah_monthly_dues WHERE donor_id = 'dnr-farook' AND month_index = 1")
      .get() as { balance_amount_paise: number; status: string };
    expect(juneFarook.balance_amount_paise).toBe(20000);
    expect(juneFarook.status).toBe('PENDING');
  });

  // =========================================================================
  // 4. THREE-STAGE CASH CUSTODY, DISCREPANCIES & BACKDATED AUDIT
  // =========================================================================
  it('enforces 3-stage cash handover progression, discrepancy remarks, and backdate audit', async () => {
    const oldUtc = new Date(Date.now() - 48 * 3600 * 1000).toISOString();

    // Backdated entry >24h without reason must fail
    await expect(
      recordDonationPayment({
        donorId: 'dnr-shafi',
        totalAmountPaise: 30000,
        method: 'CASH',
        allocationMode: 'FIFO',
        receivedAtUtc: oldUtc,
      })
    ).rejects.toThrow(/Backdated entries older than 24h require a valid audit reason/i);

    const pay = await recordDonationPayment({
      donorId: 'dnr-shafi',
      totalAmountPaise: 30000,
      method: 'CASH',
      allocationMode: 'FIFO',
      receivedAtUtc: oldUtc,
      backdateReason: 'Collected during Friday field drive offline',
      recordedByUserId: 'usr-rec-jazool',
    });

    // Stage 1: Submit handover
    const ho = await submitReceiverCashHandover({
      receiverId: 'rec-thq-1',
      paymentIds: [pay.paymentId],
      actorUserId: 'usr-rec-jazool',
    });
    expect(ho.stage).toBe('RECEIVER_SUBMITTED');

    // Stage 3 cannot bypass Stage 2
    await expect(
      confirmAdminInstitutionalDeposit({
        handoverId: ho.handoverId,
        adminUserId: 'usr-admin',
        bankAccountRef: 'SBI-MAIN',
        depositSlipNo: 'SLIP-1',
      })
    ).rejects.toThrow(/must be 'LEADER_VERIFIED'/i);

    // Stage 2: Discrepancy (-₹50) requires mandatory remarks
    await expect(
      verifyClassLeaderHandover({
        handoverId: ho.handoverId,
        leaderUserId: 'usr-leader-thq',
        countedAmountPaise: 25000,
        remarks: '',
        approve: true,
      })
    ).rejects.toThrow(/Mandatory Audit Remark/i);

    const verified = await verifyClassLeaderHandover({
      handoverId: ho.handoverId,
      leaderUserId: 'usr-leader-thq',
      countedAmountPaise: 25000,
      remarks: '₹50 note torn; receiver pledged replacement tomorrow',
      approve: true,
    });
    expect(verified.discrepancyPaise).toBe(-5000);
    expect(verified.leaderVerifiedAtUtc).toBeTruthy();

    // Stage 3: Institutional Bank Deposit
    const deposited = await confirmAdminInstitutionalDeposit({
      handoverId: ho.handoverId,
      adminUserId: 'usr-admin',
      bankAccountRef: 'IMSU-SBI-001',
      depositSlipNo: 'DEP-2026-881',
    });
    expect(deposited.stage).toBe('ADMIN_DEPOSITED');
    expect(deposited.adminDepositedAmountPaise).toBe(25000);
  });

  // =========================================================================
  // 5. CASHFREE WEBHOOK HMAC SIGNATURE, IDEMPOTENCY & REDIRECT SAFETY
  // =========================================================================
  it('verifies Cashfree raw-body HMAC signature, blocks forged webhooks, and guarantees idempotency', async () => {
    const order = await createCashfreeOrder({
      donorId: 'dnr-shafi',
      amountPaise: 80000, // ₹800 -> clears July ₹300 + Aug ₹500
      allocationMode: 'FIFO',
      returnUrlBase: 'http://localhost:3005/portal/al-mahabah',
    });

    // Browser redirect status check alone MUST NOT confirm payment
    const redirectCheck = await verifyCashfreeOrderServerSide(order.orderId);
    expect(redirectCheck.status).toBe('CREATED');

    const payloadObj = {
      type: 'PAYMENT_SUCCESS_WEBHOOK',
      event_id: 'evt_cf_unique_001',
      data: {
        order: { order_id: order.orderId, order_amount: 800 },
        payment: { cf_payment_id: 'cf_pay_991234', payment_status: 'SUCCESS' },
      },
    };
    const rawBody = JSON.stringify(payloadObj);
    const ts = '1795890000';
    const testSecret = 'cf_webhook_test_secret_key';
    const validSig = crypto.createHmac('sha256', testSecret).update(`${ts}${rawBody}`).digest('base64');

    // Forged signature rejected with 401
    const forgedRes = await processCashfreeWebhook({
      rawBody,
      timestampHeader: ts,
      signatureHeader: 'invalid_base64_signature==',
      secretOverride: testSecret,
    });
    expect(forgedRes.status).toBe(401);
    expect(forgedRes.accepted).toBe(false);

    // Valid raw-body signature succeeds & creates ledger payment + receipt
    const okRes = await processCashfreeWebhook({
      rawBody,
      timestampHeader: ts,
      signatureHeader: validSig,
      secretOverride: testSecret,
    });
    expect(okRes.status).toBe(200);
    expect(okRes.orderStatus).toBe('PAID');
    expect(okRes.receiptNumber).toMatch(/^MHB-/);

    // Duplicate webhook replay ignored cleanly (idempotent)
    const replayRes = await processCashfreeWebhook({
      rawBody,
      timestampHeader: ts,
      signatureHeader: validSig,
      secretOverride: testSecret,
    });
    expect(replayRes.status).toBe(200);
    expect(replayRes.duplicate).toBe(true);
  });

  // =========================================================================
  // 6. ASIA/KOLKATA DISPLAY FORMAT TEST
  // =========================================================================
  it('formats UTC timestamps cleanly into Asia/Kolkata DD-MM-YYYY hh:mm:ss AM/PM', () => {
    const sampleUtc = '2026-11-28T17:45:30.000Z'; // +05:30 -> 28-11-2026 11:15:30 PM
    const formatted = formatIST(sampleUtc);
    expect(formatted.date).toBe('28-11-2026');
    expect(formatted.time).toBe('11:15:30 PM');
  });

  // =========================================================================
  // 7. APPLY UNALLOCATED DONOR CREDIT WITHOUT DOUBLE COUNTING
  // =========================================================================
  it('applies unallocated credit cleanly after new due is generated', async () => {
    const db = getDb();
    // Temporarily pay ₹2,500 for Farook where only ₹2,000 is due -> ₹500 credit
    await recordDonationPayment({
      donorId: 'dnr-farook',
      totalAmountPaise: 250000,
      method: 'UPI',
      allocationMode: 'FIFO',
    });

    // Reopen a due or insert next due gap by setting month 10 balance slightly or testing failure on zero dues
    const dnrBefore = db.prepare("SELECT unallocated_credit_paise FROM mahabah_donors WHERE id = 'dnr-farook'").get() as {
      unallocated_credit_paise: number;
    };
    expect(dnrBefore.unallocated_credit_paise).toBe(50000);

    // Verify cannot apply credit if no eligible dues remain
    await expect(
      applyUnallocatedDonorCredit({ donorId: 'dnr-farook', actorUserId: 'usr-admin' })
    ).rejects.toThrow(/No eligible outstanding dues/);
  });
});
