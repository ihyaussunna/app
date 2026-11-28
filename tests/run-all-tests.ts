/**
 * AL MAHABAH – Automated Financial Engine Test Runner
 * Built for Node 24 Native TypeScript Execution
 */

import assert from 'node:assert';
import type { MonthDue } from '../src/core/allocation-engine.ts';
import {
  allocateFIFO,
  allocateManual,
  ACADEMIC_MONTHS,
} from '../src/core/allocation-engine.ts';
import type { CashPaymentRecord } from '../src/core/custody-engine.ts';
import {
  createReceiverHandover,
  verifyClassLeaderHandover,
  confirmAdminInstitutionalDeposit,
} from '../src/core/custody-engine.ts';

function createStandardDues(donorId: string, monthlyCommitment: number): MonthDue[] {
  return ACADEMIC_MONTHS.map(m => ({
    id: `due-${m.index}-${donorId}`,
    donorId,
    academicYearId: 'ay-2026-2027',
    monthIndex: m.index,
    monthName: m.name,
    dueAmount: monthlyCommitment,
    paidAmount: 0,
    balanceAmount: monthlyCommitment,
    status: 'PENDING' as const,
  }));
}

let passed = 0;
let failed = 0;

function test(name: string, fn: () => void) {
  try {
    fn();
    console.log(`  ✅ PASS: ${name}`);
    passed++;
  } catch (err: any) {
    console.error(`  ❌ FAIL: ${name}`);
    console.error(`     Error: ${err.message}`);
    failed++;
  }
}

console.log('\n======================================================');
console.log('🏛️  AL MAHABAH FINANCIAL & CUSTODY ENGINE TEST SUITE');
console.log('======================================================\n');

console.log('📦 1. FIFO ALLOCATION TESTS (June - March Academic Year)');

test('FIFO: ₹800 allocated to July (₹300) and August (₹500)', () => {
  const dues = createStandardDues('donor-101', 500);

  // Setup state:
  // June: ₹500 due, ₹500 paid, balance ₹0
  dues[0].paidAmount = 500;
  dues[0].balanceAmount = 0;
  dues[0].status = 'PAID';

  // July: ₹500 due, ₹200 paid, balance ₹300
  dues[1].paidAmount = 200;
  dues[1].balanceAmount = 300;
  dues[1].status = 'PARTIAL';

  // Execute FIFO with ₹800 payment
  const result = allocateFIFO(dues, 800);

  assert.strictEqual(result.mode, 'FIFO');
  assert.strictEqual(result.paymentAmount, 800);
  assert.strictEqual(result.totalAllocated, 800);
  assert.strictEqual(result.unallocatedCredit, 0);
  assert.strictEqual(result.allocations.length, 2);

  // July allocation
  assert.strictEqual(result.allocations[0].monthName, 'July');
  assert.strictEqual(result.allocations[0].allocatedAmount, 300);
  assert.strictEqual(result.allocations[0].newBalance, 0);
  assert.strictEqual(result.allocations[0].statusAfter, 'PAID');

  // August allocation
  assert.strictEqual(result.allocations[1].monthName, 'August');
  assert.strictEqual(result.allocations[1].allocatedAmount, 500);
  assert.strictEqual(result.allocations[1].newBalance, 0);
  assert.strictEqual(result.allocations[1].statusAfter, 'PAID');

  // Verify updated dues
  const july = result.updatedDues.find(d => d.monthName === 'July')!;
  const aug = result.updatedDues.find(d => d.monthName === 'August')!;
  const sep = result.updatedDues.find(d => d.monthName === 'September')!;

  assert.strictEqual(july.balanceAmount, 0);
  assert.strictEqual(july.status, 'PAID');
  assert.strictEqual(aug.balanceAmount, 0);
  assert.strictEqual(aug.status, 'PAID');
  assert.strictEqual(sep.balanceAmount, 500);
  assert.strictEqual(sep.status, 'PENDING');
});

test('FIFO: Partial allocation leaves accurate outstanding balance', () => {
  const dues = createStandardDues('donor-102', 500);
  const result = allocateFIFO(dues, 250);

  assert.strictEqual(result.totalAllocated, 250);
  assert.strictEqual(result.unallocatedCredit, 0);
  assert.strictEqual(result.allocations[0].monthName, 'June');
  assert.strictEqual(result.allocations[0].allocatedAmount, 250);
  assert.strictEqual(result.allocations[0].newBalance, 250);
  assert.strictEqual(result.allocations[0].statusAfter, 'PARTIAL');
});

test('FIFO: Excess payment stored in Unallocated Donor Credit ledger', () => {
  const dues = createStandardDues('donor-103', 100); // 10 months * 100 = 1000 total due
  const result = allocateFIFO(dues, 1500);

  assert.strictEqual(result.totalAllocated, 1000);
  assert.strictEqual(result.unallocatedCredit, 500);
  assert.strictEqual(result.totalAllocated + result.unallocatedCredit, 1500);

  result.updatedDues.forEach(d => {
    assert.strictEqual(d.balanceAmount, 0);
    assert.strictEqual(d.status, 'PAID');
  });
});

console.log('\n📦 2. MANUAL MONTH ALLOCATION TESTS');

test('Manual: Donor pays ₹500 directly for September (July/August untouched)', () => {
  const dues = createStandardDues('donor-201', 500);
  const septemberDue = dues.find(d => d.monthName === 'September')!;

  const result = allocateManual(dues, [{ dueId: septemberDue.id, amount: 500 }], 500);

  assert.strictEqual(result.mode, 'MANUAL');
  assert.strictEqual(result.totalAllocated, 500);
  assert.strictEqual(result.unallocatedCredit, 0);
  assert.strictEqual(result.allocations.length, 1);
  assert.strictEqual(result.allocations[0].monthName, 'September');
  assert.strictEqual(result.allocations[0].allocatedAmount, 500);
  assert.strictEqual(result.allocations[0].newBalance, 0);

  const june = result.updatedDues.find(d => d.monthName === 'June')!;
  const july = result.updatedDues.find(d => d.monthName === 'July')!;
  assert.strictEqual(june.balanceAmount, 500);
  assert.strictEqual(june.status, 'PENDING');
  assert.strictEqual(july.balanceAmount, 500);
  assert.strictEqual(july.status, 'PENDING');
});

test('Manual: Rejects allocation exceeding month outstanding balance', () => {
  const dues = createStandardDues('donor-202', 500);
  dues[0].balanceAmount = 300;

  assert.throws(
    () => allocateManual(dues, [{ dueId: dues[0].id, amount: 400 }], 500),
    /Allocation Exceeds Balance/
  );
});

test('Manual: Rejects allocation exceeding total payment amount', () => {
  const dues = createStandardDues('donor-203', 500);
  assert.throws(
    () => allocateManual(
      dues,
      [
        { dueId: dues[0].id, amount: 300 },
        { dueId: dues[1].id, amount: 300 },
      ],
      500
    ),
    /Allocation Exceeds Payment/
  );
});

console.log('\n📦 3. THREE-STAGE CASH CUSTODY & VERIFICATION TESTS');

test('Custody: Full 3-stage custody transition (Receiver -> Leader -> Admin)', () => {
  const payments: CashPaymentRecord[] = [
    {
      paymentId: 'pay-001',
      donorId: 'd-1',
      receiverId: 'rec-shafeeque',
      classId: 'class-thq',
      amount: 500,
      receivedAt: new Date().toISOString(),
      handoverId: null,
    },
    {
      paymentId: 'pay-002',
      donorId: 'd-2',
      receiverId: 'rec-shafeeque',
      classId: 'class-thq',
      amount: 300,
      receivedAt: new Date().toISOString(),
      handoverId: null,
    },
  ];

  // Stage 1: Receiver submits
  const batch = createReceiverHandover(
    'ho-batch-101',
    'HO-2026-001',
    'rec-shafeeque',
    'leader-musthafa',
    'class-thq',
    payments
  );
  assert.strictEqual(batch.stage, 'RECEIVER_SUBMITTED');
  assert.strictEqual(batch.submittedAmount, 800);
  assert.strictEqual(batch.leaderVerifiedAt, null);

  // Stage 2: Class Leader verifies
  const leaderVerified = verifyClassLeaderHandover(
    batch,
    'leader-musthafa',
    800,
    'Physical cash counted.'
  );
  assert.strictEqual(leaderVerified.stage, 'LEADER_VERIFIED');
  assert.strictEqual(leaderVerified.leaderVerifiedAmount, 800);
  assert.strictEqual(leaderVerified.leaderDiscrepancy, 0);
  assert.ok(leaderVerified.leaderVerifiedAt !== null);

  // Stage 3: Super Admin deposits
  const adminDeposited = confirmAdminInstitutionalDeposit(
    leaderVerified,
    'admin-central',
    'BANK-SBI-MAIN',
    'CHQ-DEPOSIT-883921',
    'Deposited in Central IMSU SBI Account'
  );
  assert.strictEqual(adminDeposited.stage, 'ADMIN_DEPOSITED');
  assert.strictEqual(adminDeposited.adminDepositedAmount, 800);
  assert.strictEqual(adminDeposited.adminDepositSlipNo, 'CHQ-DEPOSIT-883921');
  assert.ok(adminDeposited.adminDepositedAt !== null);
});

test('Custody: Discrepancy enforces mandatory audit remarks', () => {
  const payments: CashPaymentRecord[] = [
    {
      paymentId: 'pay-003',
      donorId: 'd-3',
      receiverId: 'rec-ali',
      classId: 'class-nf3',
      amount: 1000,
      receivedAt: new Date().toISOString(),
      handoverId: null,
    },
  ];

  const batch = createReceiverHandover(
    'ho-batch-102',
    'HO-2026-002',
    'rec-ali',
    'leader-hassan',
    'class-nf3',
    payments
  );

  // Empty remarks on discrepancy must throw
  assert.throws(
    () => verifyClassLeaderHandover(batch, 'leader-hassan', 900, ''),
    /Mandatory Audit Remark/
  );

  // With remarks -> passes with negative discrepancy
  const verified = verifyClassLeaderHandover(
    batch,
    'leader-hassan',
    900,
    'One 100 note was damaged.'
  );
  assert.strictEqual(verified.leaderDiscrepancy, -100);
});

test('Custody: Prevents unauthorized Class Leader verification', () => {
  const payments: CashPaymentRecord[] = [
    {
      paymentId: 'pay-004',
      donorId: 'd-4',
      receiverId: 'rec-ali',
      classId: 'class-nf3',
      amount: 500,
      receivedAt: new Date().toISOString(),
      handoverId: null,
    },
  ];

  const batch = createReceiverHandover(
    'ho-batch-103',
    'HO-2026-003',
    'rec-ali',
    'leader-hassan',
    'class-nf3',
    payments
  );

  assert.throws(
    () => verifyClassLeaderHandover(batch, 'leader-impostor', 500, 'Ok'),
    /Access Denied/
  );
});

test('Custody: Blocks bypassing Stage 2 to Stage 3 direct deposit', () => {
  const payments: CashPaymentRecord[] = [
    {
      paymentId: 'pay-005',
      donorId: 'd-5',
      receiverId: 'rec-ali',
      classId: 'class-nf3',
      amount: 500,
      receivedAt: new Date().toISOString(),
      handoverId: null,
    },
  ];

  const unverified = createReceiverHandover(
    'ho-batch-104',
    'HO-2026-004',
    'rec-ali',
    'leader-hassan',
    'class-nf3',
    payments
  );

  assert.throws(
    () => confirmAdminInstitutionalDeposit(unverified, 'admin-1', 'BANK-1', 'SLIP-1'),
    /Invalid State.*must be 'LEADER_VERIFIED'/
  );
});

console.log('\n======================================================');
console.log(`📊 TEST RESULTS: ${passed} PASSED, ${failed} FAILED`);
console.log('======================================================\n');

if (failed > 0) {
  process.exit(1);
}
