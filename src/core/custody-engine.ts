/**
 * AL MAHABAH – Fund Collection Management System
 * Three-Stage Cash Custody and Financial Verification Engine
 * 
 * Strict Financial Separation:
 * 1. Donor Payment Recorded
 * 2. Receiver Cash-in-Hand Custody
 * 3. Class Leader Cash Custody
 * 4. Super Admin Custody
 * 5. Institutional Bank Balance
 */

import { sanitizeCurrency } from './allocation-engine.ts';

export type HandoverStage = 
  | 'RECEIVER_SUBMITTED'
  | 'LEADER_VERIFIED'
  | 'LEADER_REJECTED'
  | 'ADMIN_DEPOSITED';

export interface CashPaymentRecord {
  paymentId: string;
  donorId: string;
  receiverId: string;
  classId: string;
  amount: number;
  receivedAt: string; // ISO UTC
  handoverId: string | null;
}

export interface CashHandoverBatch {
  id: string;
  handoverNumber: string;
  receiverId: string;
  classLeaderId: string;
  superAdminId: string | null;
  classId: string;
  
  paymentIds: string[];
  submittedAmount: number;
  leaderVerifiedAmount: number | null;
  leaderDiscrepancy: number; // verified - submitted
  leaderRemarks: string | null;
  
  adminDepositedAmount: number | null;
  adminBankReference: string | null;
  adminDepositSlipNo: string | null;
  adminRemarks: string | null;

  stage: HandoverStage;
  submittedAt: string;       // ISO UTC
  leaderVerifiedAt: string | null;
  adminDepositedAt: string | null;
}

export interface CustodyLedgerSummary {
  receiverId: string;
  classLeaderId: string;
  totalCollectedCash: number;
  receiverCashInHand: number;
  submittedToLeaderPending: number;
  classLeaderCustodyVerified: number;
  institutionallyDeposited: number;
  netDiscrepancies: number;
}

/**
 * Stage 1: Receiver submits a cash handover request to the Class Leader
 */
export function createReceiverHandover(
  handoverId: string,
  handoverNumber: string,
  receiverId: string,
  classLeaderId: string,
  classId: string,
  payments: CashPaymentRecord[]
): CashHandoverBatch {
  if (payments.length === 0) {
    throw new Error('Cannot create handover batch with zero payments.');
  }

  // Validate all payments belong to this receiver and have not been handed over
  let totalSubmitted = 0;
  const paymentIds: string[] = [];

  for (const p of payments) {
    if (p.receiverId !== receiverId) {
      throw new Error(`Security Violation: Payment ${p.paymentId} does not belong to receiver ${receiverId}.`);
    }
    if (p.handoverId !== null) {
      throw new Error(`Duplicate Handover: Payment ${p.paymentId} has already been included in batch ${p.handoverId}.`);
    }
    totalSubmitted = sanitizeCurrency(totalSubmitted + p.amount);
    paymentIds.push(p.paymentId);
  }

  const now = new Date().toISOString();

  return {
    id: handoverId,
    handoverNumber,
    receiverId,
    classLeaderId,
    superAdminId: null,
    classId,
    paymentIds,
    submittedAmount: totalSubmitted,
    leaderVerifiedAmount: null,
    leaderDiscrepancy: 0,
    leaderRemarks: null,
    adminDepositedAmount: null,
    adminBankReference: null,
    adminDepositSlipNo: null,
    adminRemarks: null,
    stage: 'RECEIVER_SUBMITTED',
    submittedAt: now,
    leaderVerifiedAt: null,
    adminDepositedAt: null,
  };
}

/**
 * Stage 2: Class Leader verifies physical cash received from Receiver
 */
export function verifyClassLeaderHandover(
  batch: CashHandoverBatch,
  classLeaderId: string,
  actualCountedAmount: number,
  remarks: string
): CashHandoverBatch {
  if (batch.stage !== 'RECEIVER_SUBMITTED') {
    throw new Error(`Invalid State: Batch ${batch.id} is in stage '${batch.stage}', not 'RECEIVER_SUBMITTED'.`);
  }
  if (batch.classLeaderId !== classLeaderId) {
    throw new Error(`Access Denied: Only assigned Class Leader ${batch.classLeaderId} can verify this batch.`);
  }

  const counted = sanitizeCurrency(actualCountedAmount);
  const rawDiscrepancy = counted - batch.submittedAmount;
  const discrepancy = Math.round((rawDiscrepancy + Number.EPSILON) * 100) / 100;

  if (discrepancy !== 0 && (!remarks || remarks.trim().length === 0)) {
    throw new Error('Mandatory Audit Remark: A discrepancy was detected. You must record explanatory remarks.');
  }

  const now = new Date().toISOString();

  return {
    ...batch,
    leaderVerifiedAmount: counted,
    leaderDiscrepancy: discrepancy,
    leaderRemarks: remarks.trim() || null,
    stage: 'LEADER_VERIFIED',
    leaderVerifiedAt: now,
  };
}

/**
 * Stage 3: Super Admin confirms physical handover from Class Leader and marks Institutional Deposit
 */
export function confirmAdminInstitutionalDeposit(
  batch: CashHandoverBatch,
  superAdminId: string,
  bankAccountId: string,
  depositSlipNo: string,
  remarks?: string
): CashHandoverBatch {
  if (batch.stage !== 'LEADER_VERIFIED') {
    throw new Error(`Invalid State: Handover ${batch.id} must be 'LEADER_VERIFIED' before Admin deposit.`);
  }
  if (!depositSlipNo || depositSlipNo.trim().length === 0) {
    throw new Error('Audit Requirement: Bank deposit slip or transaction reference number is required.');
  }

  const verifiedAmount = batch.leaderVerifiedAmount ?? batch.submittedAmount;
  const now = new Date().toISOString();

  return {
    ...batch,
    superAdminId,
    adminDepositedAmount: verifiedAmount,
    adminBankReference: bankAccountId,
    adminDepositSlipNo: depositSlipNo.trim(),
    adminRemarks: remarks ? remarks.trim() : null,
    stage: 'ADMIN_DEPOSITED',
    adminDepositedAt: now,
  };
}
