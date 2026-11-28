import { describe, it, expect } from 'vitest';
import {
  MonthDue,
  allocateFIFO,
  allocateManual,
  ACADEMIC_MONTHS,
} from '../src/core/allocation-engine';
import {
  CashPaymentRecord,
  createReceiverHandover,
  verifyClassLeaderHandover,
  confirmAdminInstitutionalDeposit,
} from '../src/core/custody-engine';

describe('AL MAHABAH Financial Engine - Phase 1 Verification', () => {

  // Helper to generate a donor's 10-month dues (June - March)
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

  // =========================================================================
  // TEST SUITE 1: FIFO ALLOCATION TESTS (SPECIFICATION REQUIREMENT)
  // =========================================================================
  describe('FIFO Allocation Engine', () => {
    it('accurately allocates ₹800 to July (₹300) and August (₹500) as specified in prompt', () => {
      const dues = createStandardDues('donor-101', 500);

      // Setup state matching prompt example:
      // June: ₹500 due, ₹500 paid, balance ₹0
      dues[0].paidAmount = 500;
      dues[0].balanceAmount = 0;
      dues[0].status = 'PAID';

      // July: ₹500 due, ₹200 paid, balance ₹300
      dues[1].paidAmount = 200;
      dues[1].balanceAmount = 300;
      dues[1].status = 'PARTIAL';

      // August: ₹500 due, ₹0 paid, balance ₹500
      // September: ₹500 due, ₹0 paid, balance ₹500

      // Execute FIFO with ₹800 payment
      const result = allocateFIFO(dues, 800);

      expect(result.mode).toBe('FIFO');
      expect(result.paymentAmount).toBe(800);
      expect(result.totalAllocated).toBe(800);
      expect(result.unallocatedCredit).toBe(0);
      expect(result.allocations).toHaveLength(2);

      // July allocation
      expect(result.allocations[0].monthName).toBe('July');
      expect(result.allocations[0].allocatedAmount).toBe(300);
      expect(result.allocations[0].newBalance).toBe(0);
      expect(result.allocations[0].statusAfter).toBe('PAID');

      // August allocation
      expect(result.allocations[1].monthName).toBe('August');
      expect(result.allocations[1].allocatedAmount).toBe(500);
      expect(result.allocations[1].newBalance).toBe(0);
      expect(result.allocations[1].statusAfter).toBe('PAID');

      // Verify updated dues state
      const julyUpdated = result.updatedDues.find(d => d.monthName === 'July')!;
      const augUpdated = result.updatedDues.find(d => d.monthName === 'August')!;
      const sepUpdated = result.updatedDues.find(d => d.monthName === 'September')!;

      expect(julyUpdated.balanceAmount).toBe(0);
      expect(julyUpdated.status).toBe('PAID');
      expect(augUpdated.balanceAmount).toBe(0);
      expect(augUpdated.status).toBe('PAID');
      expect(sepUpdated.balanceAmount).toBe(500); // Unaltered
      expect(sepUpdated.status).toBe('PENDING');
    });

    it('correctly handles partial FIFO payments and remaining balance', () => {
      const dues = createStandardDues('donor-102', 500);
      // Donor owes ₹500 in June, pays only ₹250
      const result = allocateFIFO(dues, 250);

      expect(result.totalAllocated).toBe(250);
      expect(result.unallocatedCredit).toBe(0);
      expect(result.allocations[0].monthName).toBe('June');
      expect(result.allocations[0].allocatedAmount).toBe(250);
      expect(result.allocations[0].newBalance).toBe(250);
      expect(result.allocations[0].statusAfter).toBe('PARTIAL');
    });

    it('stores excess payment as Unallocated Donor Credit when payment exceeds total dues', () => {
      const dues = createStandardDues('donor-103', 100); // 10 months * 100 = ₹1,000 total due
      
      // Donor makes a lump sum payment of ₹1,500
      const result = allocateFIFO(dues, 1500);

      expect(result.totalAllocated).toBe(1000); // All 10 months fully cleared
      expect(result.unallocatedCredit).toBe(500); // ₹500 excess stored as credit
      expect(result.totalAllocated + result.unallocatedCredit).toBe(1500);

      // Verify all 10 months are marked PAID with 0 balance
      result.updatedDues.forEach(d => {
        expect(d.balanceAmount).toBe(0);
        expect(d.status).toBe('PAID');
      });
    });

    it('throws error if payment amount is zero or negative', () => {
      const dues = createStandardDues('donor-104', 500);
      expect(() => allocateFIFO(dues, 0)).toThrow('Payment amount must be greater than zero.');
      expect(() => allocateFIFO(dues, -100)).toThrow('Invalid monetary amount');
    });
  });

  // =========================================================================
  // TEST SUITE 2: MANUAL MONTH ALLOCATION TESTS
  // =========================================================================
  describe('Manual Allocation Engine', () => {
    it('allows donor to manually allocate ₹500 to September leaving prior months unpaid', () => {
      const dues = createStandardDues('donor-201', 500);
      
      // Target September due explicitly
      const septemberDue = dues.find(d => d.monthName === 'September')!;

      const manualPlan = [
        { dueId: septemberDue.id, amount: 500 }
      ];

      const result = allocateManual(dues, manualPlan, 500);

      expect(result.mode).toBe('MANUAL');
      expect(result.totalAllocated).toBe(500);
      expect(result.unallocatedCredit).toBe(0);
      expect(result.allocations).toHaveLength(1);
      expect(result.allocations[0].monthName).toBe('September');
      expect(result.allocations[0].allocatedAmount).toBe(500);
      expect(result.allocations[0].newBalance).toBe(0);
      expect(result.allocations[0].statusAfter).toBe('PAID');

      // June and July must still remain untouched and UNPAID
      const june = result.updatedDues.find(d => d.monthName === 'June')!;
      const july = result.updatedDues.find(d => d.monthName === 'July')!;
      expect(june.balanceAmount).toBe(500);
      expect(june.status).toBe('PENDING');
      expect(july.balanceAmount).toBe(500);
      expect(july.status).toBe('PENDING');
    });

    it('rejects allocation when manual amount exceeds month outstanding balance', () => {
      const dues = createStandardDues('donor-202', 500);
      dues[0].balanceAmount = 300; // June balance is only 300

      const manualPlan = [
        { dueId: dues[0].id, amount: 400 } // Attempting to pay 400
      ];

      expect(() => allocateManual(dues, manualPlan, 500)).toThrow(/Allocation Exceeds Balance/);
    });

    it('rejects allocation when sum of manual items exceeds total payment amount', () => {
      const dues = createStandardDues('donor-203', 500);

      const manualPlan = [
        { dueId: dues[0].id, amount: 400 },
        { dueId: dues[1].id, amount: 300 } // 400 + 300 = 700, but payment is only 500
      ];

      expect(() => allocateManual(dues, manualPlan, 500)).toThrow(/Allocation Exceeds Payment/);
    });

    it('rejects allocation to a due ID that does not belong to the donor', () => {
      const dues = createStandardDues('donor-204', 500);
      const alienPlan = [{ dueId: 'alien-due-id', amount: 200 }];
      expect(() => allocateManual(dues, alienPlan, 200)).toThrow(/Invalid Allocation Target/);
    });
  });

  // =========================================================================
  // TEST SUITE 3: THREE-STAGE CASH CUSTODY & VERIFICATION
  // =========================================================================
  describe('Three-Stage Cash Custody Engine', () => {
    it('successfully processes full 3-stage custody transition: Receiver -> Leader -> Super Admin', () => {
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

      // Stage 1: Receiver submits handover of ₹800
      const batch = createReceiverHandover(
        'ho-batch-101',
        'HO-2026-001',
        'rec-shafeeque',
        'leader-musthafa',
        'class-thq',
        payments
      );

      expect(batch.stage).toBe('RECEIVER_SUBMITTED');
      expect(batch.submittedAmount).toBe(800);
      expect(batch.paymentIds).toEqual(['pay-001', 'pay-002']);
      expect(batch.leaderVerifiedAt).toBeNull();
      expect(batch.adminDepositedAt).toBeNull();

      // Stage 2: Class Leader counts physical cash (₹800 exact match)
      const leaderVerified = verifyClassLeaderHandover(
        batch,
        'leader-musthafa',
        800,
        'Physical cash counted and verified.'
      );

      expect(leaderVerified.stage).toBe('LEADER_VERIFIED');
      expect(leaderVerified.leaderVerifiedAmount).toBe(800);
      expect(leaderVerified.leaderDiscrepancy).toBe(0);
      expect(leaderVerified.leaderVerifiedAt).not.toBeNull();

      // Stage 3: Super Admin accepts handover and records institutional bank deposit
      const adminDeposited = confirmAdminInstitutionalDeposit(
        leaderVerified,
        'admin-central',
        'BANK-SBI-MAIN',
        'CHQ-DEPOSIT-883921',
        'Deposited in Central IMSU SBI Account'
      );

      expect(adminDeposited.stage).toBe('ADMIN_DEPOSITED');
      expect(adminDeposited.adminDepositedAmount).toBe(800);
      expect(adminDeposited.adminDepositSlipNo).toBe('CHQ-DEPOSIT-883921');
      expect(adminDeposited.adminDepositedAt).not.toBeNull();
    });

    it('detects cash discrepancy at Class Leader verification and enforces mandatory audit remarks', () => {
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

      // Class Leader finds ₹900 instead of ₹1000 (₹100 short) with no remarks -> Must throw error
      expect(() => {
        verifyClassLeaderHandover(batch, 'leader-hassan', 900, '');
      }).toThrow(/Mandatory Audit Remark/);

      // Class Leader provides remarks -> Successfully records discrepancy of -₹100
      const verifiedWithRemarks = verifyClassLeaderHandover(
        batch,
        'leader-hassan',
        900,
        'One ₹100 note was damaged and held back by receiver.'
      );

      expect(verifiedWithRemarks.stage).toBe('LEADER_VERIFIED');
      expect(verifiedWithRemarks.leaderVerifiedAmount).toBe(900);
      expect(verifiedWithRemarks.leaderDiscrepancy).toBe(-100);
    });

    it('prevents unauthorized Class Leader from verifying handover', () => {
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

      // Impostor trying to verify
      expect(() => {
        verifyClassLeaderHandover(batch, 'leader-impostor', 500, 'Ok');
      }).toThrow(/Access Denied/);
    });

    it('prevents direct institutional deposit without prior Class Leader verification', () => {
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

      const unverifiedBatch = createReceiverHandover(
        'ho-batch-104',
        'HO-2026-004',
        'rec-ali',
        'leader-hassan',
        'class-nf3',
        payments
      );

      // Attempting to bypass Stage 2 directly to Stage 3
      expect(() => {
        confirmAdminInstitutionalDeposit(unverifiedBatch, 'admin-1', 'BANK-1', 'SLIP-1');
      }).toThrow(/Invalid State.*must be 'LEADER_VERIFIED'/);
    });
  });

});
