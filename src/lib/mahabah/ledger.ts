import crypto from 'node:crypto';
import type { DatabaseSync } from 'node:sqlite';
import { getDb, withTransaction, ensurePlatformSeeded } from '@/lib/db';
import { recordAuditLog, createNotification } from '@/lib/audit';
import { nowUtcIso } from '@/lib/time';

export interface ManualAllocationItem {
  monthlyDueId: string;
  amountPaise: number;
}

export interface RecordPaymentInput {
  donorId: string;
  academicYearId?: string;
  receiverId?: string | null;
  classId?: string | null;
  totalAmountPaise: number;
  method: 'CASH' | 'UPI' | 'CASHFREE_ONLINE' | 'BANK_TRANSFER';
  gatewayReference?: string | null;
  bankName?: string | null;
  allocationMode: 'FIFO' | 'MANUAL';
  manualAllocations?: ManualAllocationItem[];
  receivedAtUtc?: string;
  backdateReason?: string | null;
  recordedByUserId?: string | null;
  actorRole?: string | null;
  ipAddress?: string | null;
  userAgent?: string | null;
}

export interface RecordedPaymentResult {
  paymentId: string;
  paymentNumber: string;
  receiptNumber: string;
  verificationToken: string;
  totalAmountPaise: number;
  allocatedAmountPaise: number;
  unallocatedAmountPaise: number;
  allocations: Array<{
    dueId: string;
    monthIndex: number;
    monthName: string;
    allocatedAmountPaise: number;
    newBalancePaise: number;
    statusAfter: string;
  }>;
  receivedAtUtc: string;
  recordedAtUtc: string;
}

function validateIntegerPaise(amount: number, allowZero = false): number {
  if (!Number.isInteger(amount) || amount < 0 || (!allowZero && amount === 0)) {
    throw new Error(`Invalid integer paise amount: ${amount}`);
  }
  return amount;
}

export async function recordDonationPayment(input: RecordPaymentInput): Promise<RecordedPaymentResult> {
  await ensurePlatformSeeded();
  return withTransaction((db) => recordDonationPaymentInTx(db, input));
}

export function recordDonationPaymentInTx(db: DatabaseSync, input: RecordPaymentInput): RecordedPaymentResult {
  const totalAmountPaise = validateIntegerPaise(input.totalAmountPaise);
  const now = nowUtcIso();
  const receivedAtUtc = input.receivedAtUtc || now;

  // Backdated check (> 24 hours older than server recorded time)
  const receivedMs = new Date(receivedAtUtc).getTime();
  const nowMs = new Date(now).getTime();
  if (isNaN(receivedMs)) {
    throw new Error('Invalid receivedAtUtc timestamp');
  }
  const isBackdated = nowMs - receivedMs > 24 * 3600 * 1000;
  if (isBackdated && (!input.backdateReason || input.backdateReason.trim().length < 5)) {
    throw new Error('Backdated entries older than 24h require a valid audit reason.');
  }

  // Prevent duplicate gateway references
  if (input.gatewayReference) {
    const dup = db
      .prepare('SELECT id FROM mahabah_payments WHERE gateway_reference = ?')
      .get(input.gatewayReference);
    if (dup) {
      throw new Error(`Duplicate gateway reference rejected: ${input.gatewayReference}`);
    }
  }

  const donor = db
    .prepare('SELECT id, assigned_receiver_id, unallocated_credit_paise FROM mahabah_donors WHERE id = ?')
    .get(input.donorId) as { id: string; assigned_receiver_id: string | null; unallocated_credit_paise: number } | undefined;
  if (!donor) {
    throw new Error(`Donor not found: ${input.donorId}`);
  }

  let academicYearId = input.academicYearId;
  if (!academicYearId) {
    const activeAy = db
      .prepare('SELECT id FROM mahabah_academic_years WHERE is_active = 1 LIMIT 1')
      .get() as { id: string } | undefined;
    if (!activeAy) throw new Error('No active academic year found.');
    academicYearId = activeAy.id;
  } else {
    const ayExists = db.prepare('SELECT id FROM mahabah_academic_years WHERE id = ?').get(academicYearId);
    if (!ayExists) throw new Error(`Invalid academic year: ${academicYearId}`);
  }

  // Fetch donor's academic year dues ordered June(1) -> March(10)
  const dues = db
    .prepare(`
      SELECT id, donor_id, academic_year_id, month_index, month_name, due_amount_paise, paid_amount_paise, balance_amount_paise, status
      FROM mahabah_monthly_dues
      WHERE donor_id = ? AND academic_year_id = ?
      ORDER BY month_index ASC
    `)
    .all(input.donorId, academicYearId) as Array<{
    id: string;
    donor_id: string;
    academic_year_id: string;
    month_index: number;
    month_name: string;
    due_amount_paise: number;
    paid_amount_paise: number;
    balance_amount_paise: number;
    status: string;
  }>;

  const allocPlan: Array<{
    dueId: string;
    monthIndex: number;
    monthName: string;
    allocatedAmountPaise: number;
    newPaidPaise: number;
    newBalancePaise: number;
    statusAfter: 'PENDING' | 'PARTIAL' | 'PAID';
  }> = [];

  let allocatedSum = 0;

  if (input.allocationMode === 'FIFO') {
    let remaining = totalAmountPaise;
    for (const d of dues) {
      if (remaining <= 0) break;
      if (d.balance_amount_paise <= 0) continue;

      const alloc = Math.min(remaining, d.balance_amount_paise);
      const newPaid = d.paid_amount_paise + alloc;
      const newBal = d.due_amount_paise - newPaid;
      const statusAfter = newBal === 0 ? 'PAID' : 'PARTIAL';

      allocPlan.push({
        dueId: d.id,
        monthIndex: d.month_index,
        monthName: d.month_name,
        allocatedAmountPaise: alloc,
        newPaidPaise: newPaid,
        newBalancePaise: newBal,
        statusAfter,
      });

      allocatedSum += alloc;
      remaining -= alloc;
    }
  } else {
    // MANUAL mode validation
    const items = input.manualAllocations || [];
    if (items.length === 0) {
      throw new Error('Manual allocation requires at least one month allocation.');
    }
    const duesMap = new Map(dues.map((d) => [d.id, d]));
    const seenDueIds = new Set<string>();

    for (const item of items) {
      const alloc = validateIntegerPaise(item.amountPaise);
      if (seenDueIds.has(item.monthlyDueId)) {
        throw new Error(`Duplicate manual allocation for due ${item.monthlyDueId}`);
      }
      seenDueIds.add(item.monthlyDueId);

      const d = duesMap.get(item.monthlyDueId);
      if (!d) {
        throw new Error(`Invalid allocation target: due ${item.monthlyDueId} does not belong to donor/academic year.`);
      }
      if (alloc > d.balance_amount_paise) {
        throw new Error(`Allocation exceeds month balance for ${d.month_name}: ₹${(alloc / 100).toFixed(2)} > ₹${(d.balance_amount_paise / 100).toFixed(2)}`);
      }
      allocatedSum += alloc;
      if (allocatedSum > totalAmountPaise) {
        throw new Error('Sum of manual allocations exceeds payment amount.');
      }

      const newPaid = d.paid_amount_paise + alloc;
      const newBal = d.due_amount_paise - newPaid;
      const statusAfter = newBal === 0 ? 'PAID' : 'PARTIAL';

      allocPlan.push({
        dueId: d.id,
        monthIndex: d.month_index,
        monthName: d.month_name,
        allocatedAmountPaise: alloc,
        newPaidPaise: newPaid,
        newBalancePaise: newBal,
        statusAfter,
      });
    }
  }

  const unallocatedAmountPaise = totalAmountPaise - allocatedSum;

  // Derive receiver and class context cleanly
  let classId = input.classId ?? null;
  const receiverId = input.receiverId ?? donor.assigned_receiver_id ?? null;
  if (!classId && receiverId) {
    const recRow = db
      .prepare('SELECT class_id FROM mahabah_receivers WHERE id = ?')
      .get(receiverId) as { class_id: string } | undefined;
    if (recRow) classId = recRow.class_id;
  }

  const paymentId = `pay-${crypto.randomUUID()}`;
  const randSuffix = crypto.randomBytes(3).toString('hex').toUpperCase();
  const yearStr = new Date(now).getUTCFullYear();
  const paymentNumber = `PAY-${yearStr}-${randSuffix}`;
  const receiptNumber = `MHB-${yearStr}-${randSuffix}`;

  db.prepare(`
    INSERT INTO mahabah_payments (
      id, payment_number, receipt_number, donor_id, academic_year_id, receiver_id, class_id,
      total_amount_paise, allocated_amount_paise, unallocated_amount_paise, method, gateway_reference,
      bank_name, status, allocation_mode, is_backdated, backdate_reason, received_at_utc, recorded_at_utc, recorded_by_user_id
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'COMPLETED', ?, ?, ?, ?, ?, ?)
  `).run(
    paymentId,
    paymentNumber,
    receiptNumber,
    input.donorId,
    academicYearId,
    receiverId,
    classId,
    totalAmountPaise,
    allocatedSum,
    unallocatedAmountPaise,
    input.method,
    input.gatewayReference ?? null,
    input.bankName ?? null,
    input.allocationMode,
    isBackdated ? 1 : 0,
    input.backdateReason ?? null,
    receivedAtUtc,
    now,
    input.recordedByUserId ?? null
  );

  // Persist allocations and update monthly dues
  const insAlloc = db.prepare(`
    INSERT INTO mahabah_payment_allocations (id, payment_id, monthly_due_id, allocated_amount_paise, allocation_mode, created_at_utc)
    VALUES (?, ?, ?, ?, ?, ?)
  `);
  const updDue = db.prepare(`
    UPDATE mahabah_monthly_dues
    SET paid_amount_paise = ?, balance_amount_paise = ?, status = ?, updated_at_utc = ?
    WHERE id = ?
  `);

  for (const a of allocPlan) {
    insAlloc.run(`alc-${crypto.randomUUID()}`, paymentId, a.dueId, a.allocatedAmountPaise, input.allocationMode, now);
    updDue.run(a.newPaidPaise, a.newBalancePaise, a.statusAfter, now, a.dueId);
  }

  // Persist unallocated donor credit ledger if excess paid
  if (unallocatedAmountPaise > 0) {
    const newCredit = donor.unallocated_credit_paise + unallocatedAmountPaise;
    db.prepare('UPDATE mahabah_donors SET unallocated_credit_paise = ?, updated_at_utc = ? WHERE id = ?').run(
      newCredit,
      now,
      donor.id
    );
    db.prepare(`
      INSERT INTO mahabah_unallocated_credit_ledger (id, donor_id, payment_id, delta_paise, balance_after_paise, entry_type, remarks, created_at_utc)
      VALUES (?, ?, ?, ?, ?, 'CREDIT_ADDED', ?, ?)
    `).run(
      `crd-${crypto.randomUUID()}`,
      donor.id,
      paymentId,
      unallocatedAmountPaise,
      newCredit,
      `Excess amount from ${paymentNumber} stored as donor credit`,
      now
    );
  }

  // Generate immutable digital receipt voucher
  const verificationToken = crypto.randomBytes(16).toString('hex');
  const verificationHash = crypto
    .createHash('sha256')
    .update(`${paymentId}:${receiptNumber}:${totalAmountPaise}:${now}`)
    .digest('hex');

  db.prepare(`
    INSERT INTO mahabah_receipts (id, receipt_number, payment_id, verification_token, verification_hash, issued_at_utc)
    VALUES (?, ?, ?, ?, ?, ?)
  `).run(`rcp-${crypto.randomUUID()}`, receiptNumber, paymentId, verificationToken, verificationHash, now);

  // Immutable Audit Log
  recordAuditLog(db, {
    userId: input.recordedByUserId,
    projectSlug: 'al-mahabah',
    actorRole: input.actorRole || input.method,
    action: 'PAYMENT_RECORDED',
    entityType: 'mahabah_payment',
    entityId: paymentId,
    newValue: {
      paymentNumber,
      receiptNumber,
      donorId: input.donorId,
      totalAmountPaise,
      allocatedAmountPaise: allocatedSum,
      unallocatedAmountPaise,
      method: input.method,
      allocationMode: input.allocationMode,
      isBackdated,
    },
    remarks: input.backdateReason ?? `Receipt ${receiptNumber} issued`,
    ipAddress: input.ipAddress,
    userAgent: input.userAgent,
  });

  return {
    paymentId,
    paymentNumber,
    receiptNumber,
    verificationToken,
    totalAmountPaise,
    allocatedAmountPaise: allocatedSum,
    unallocatedAmountPaise,
    allocations: allocPlan.map((a) => ({
      dueId: a.dueId,
      monthIndex: a.monthIndex,
      monthName: a.monthName,
      allocatedAmountPaise: a.allocatedAmountPaise,
      newBalancePaise: a.newBalancePaise,
      statusAfter: a.statusAfter,
    })),
    receivedAtUtc,
    recordedAtUtc: now,
  };
}

/**
 * Reverses a confirmed payment safely without ever deleting records.
 * Rolls back monthly allocations and adjusts donor credit ledger cleanly.
 */
export async function reversePayment(params: {
  paymentId: string;
  reason: string;
  approvedByUserId: string;
  actorRole?: string;
  ipAddress?: string | null;
}) {
  await ensurePlatformSeeded();
  if (!params.reason || params.reason.trim().length < 5) {
    throw new Error('Reversal reason is mandatory (minimum 5 characters).');
  }

  return withTransaction((db) => {
    const pay = db
      .prepare('SELECT * FROM mahabah_payments WHERE id = ?')
      .get(params.paymentId) as Record<string, unknown> | undefined;

    if (!pay) throw new Error('Payment not found.');
    if (pay.status === 'REVERSED') throw new Error('Payment has already been reversed.');

    // Block reversal if cash is already included in a non-rejected handover unless resolved first
    const hoItem = db
      .prepare(`
        SELECT hi.handover_id, h.stage
        FROM mahabah_cash_handover_items hi
        JOIN mahabah_cash_handovers h ON h.id = hi.handover_id
        WHERE hi.payment_id = ? AND h.stage != 'LEADER_REJECTED'
      `)
      .get(params.paymentId) as { handover_id: string; stage: string } | undefined;
    if (hoItem) {
      throw new Error(`Cannot reverse payment already attached to active cash handover ${hoItem.handover_id} (${hoItem.stage}).`);
    }

    const now = nowUtcIso();
    const reversalId = `rev-${crypto.randomUUID()}`;
    const reversalNumber = `REV-${new Date(now).getUTCFullYear()}-${crypto.randomBytes(3).toString('hex').toUpperCase()}`;

    // Rollback allocations
    const allocs = db
      .prepare('SELECT * FROM mahabah_payment_allocations WHERE payment_id = ?')
      .all(params.paymentId) as Array<{ monthly_due_id: string; allocated_amount_paise: number }>;

    for (const a of allocs) {
      const due = db
        .prepare('SELECT id, due_amount_paise, paid_amount_paise FROM mahabah_monthly_dues WHERE id = ?')
        .get(a.monthly_due_id) as { id: string; due_amount_paise: number; paid_amount_paise: number };

      const newPaid = Math.max(0, due.paid_amount_paise - a.allocated_amount_paise);
      const newBalance = due.due_amount_paise - newPaid;
      const newStatus = newPaid === 0 ? 'PENDING' : newBalance === 0 ? 'PAID' : 'PARTIAL';

      db.prepare('UPDATE mahabah_monthly_dues SET paid_amount_paise = ?, balance_amount_paise = ?, status = ?, updated_at_utc = ? WHERE id = ?')
        .run(newPaid, newBalance, newStatus, now, due.id);
    }

    // Rollback unallocated credit if any was added
    const unalloc = Number(pay.unallocated_amount_paise || 0);
    if (unalloc > 0) {
      const dnr = db
        .prepare('SELECT id, unallocated_credit_paise FROM mahabah_donors WHERE id = ?')
        .get(String(pay.donor_id)) as { id: string; unallocated_credit_paise: number };

      const newCredit = Math.max(0, dnr.unallocated_credit_paise - unalloc);
      db.prepare('UPDATE mahabah_donors SET unallocated_credit_paise = ?, updated_at_utc = ? WHERE id = ?').run(newCredit, now, dnr.id);
      db.prepare(`
        INSERT INTO mahabah_unallocated_credit_ledger (id, donor_id, payment_id, delta_paise, balance_after_paise, entry_type, remarks, created_at_utc)
        VALUES (?, ?, ?, ?, ?, 'CREDIT_REVERSED', ?, ?)
      `).run(`crd-${crypto.randomUUID()}`, dnr.id, params.paymentId, -unalloc, newCredit, params.reason, now);
    }

    db.prepare(`UPDATE mahabah_payments SET status = 'REVERSED' WHERE id = ?`).run(params.paymentId);
    db.prepare(`
      INSERT INTO mahabah_payment_reversals (id, original_payment_id, reversal_number, reversed_amount_paise, reason, approved_by_user_id, created_at_utc)
      VALUES (?, ?, ?, ?, ?, ?, ?)
    `).run(reversalId, params.paymentId, reversalNumber, Number(pay.total_amount_paise), params.reason, params.approvedByUserId, now);

    recordAuditLog(db, {
      userId: params.approvedByUserId,
      projectSlug: 'al-mahabah',
      actorRole: params.actorRole || 'ADMIN',
      action: 'PAYMENT_REVERSED',
      entityType: 'mahabah_payment',
      entityId: params.paymentId,
      previousValue: { status: 'COMPLETED', totalAmountPaise: pay.total_amount_paise },
      newValue: { status: 'REVERSED', reversalNumber },
      remarks: params.reason,
      ipAddress: params.ipAddress,
    });

    createNotification(db, {
      userId: params.approvedByUserId,
      projectSlug: 'al-mahabah',
      title: `Payment Reversed (${pay.receipt_number})`,
      body: `Reversal ${reversalNumber} completed with reason: ${params.reason}`,
    });

    return { reversalId, reversalNumber, reversedAmountPaise: Number(pay.total_amount_paise) };
  });
}

/**
 * Applies a donor's available unallocated credit cleanly to outstanding monthly dues (FIFO).
 */
export async function applyUnallocatedDonorCredit(params: {
  donorId: string;
  academicYearId?: string;
  actorUserId: string;
}) {
  await ensurePlatformSeeded();
  return withTransaction((db) => {
    const donor = db
      .prepare('SELECT id, unallocated_credit_paise FROM mahabah_donors WHERE id = ?')
      .get(params.donorId) as { id: string; unallocated_credit_paise: number } | undefined;
    if (!donor) throw new Error('Donor not found');
    if (donor.unallocated_credit_paise <= 0) throw new Error('No unallocated donor credit available.');

    const ay = params.academicYearId
      ? ({ id: params.academicYearId } as { id: string })
      : (db.prepare('SELECT id FROM mahabah_academic_years WHERE is_active = 1 LIMIT 1').get() as { id: string } | undefined);
    if (!ay) throw new Error('Active academic year not found.');

    // Create a synthetic reference adjustment payment or allocate directly against an existing credit ledger entry
    // Wait: to keep sum of payments accurate without inflating cash received, we link allocations to the originating excess payment or use credit ledger!
    const sourcePayment = db
      .prepare(`
        SELECT id, unallocated_amount_paise
        FROM mahabah_payments
        WHERE donor_id = ? AND status = 'COMPLETED' AND unallocated_amount_paise > 0
        ORDER BY recorded_at_utc ASC
        LIMIT 1
      `)
      .get(params.donorId) as { id: string; unallocated_amount_paise: number } | undefined;
    if (!sourcePayment) {
      throw new Error('No unallocated source payment found.');
    }

    const dues = db
      .prepare(`
        SELECT id, month_index, month_name, due_amount_paise, paid_amount_paise, balance_amount_paise
        FROM mahabah_monthly_dues
        WHERE donor_id = ? AND academic_year_id = ? AND balance_amount_paise > 0
        ORDER BY month_index ASC
      `)
      .all(params.donorId, ay.id) as Array<{
      id: string;
      month_index: number;
      month_name: string;
      due_amount_paise: number;
      paid_amount_paise: number;
      balance_amount_paise: number;
    }>;

    let remainingCredit = Math.min(donor.unallocated_credit_paise, sourcePayment.unallocated_amount_paise);
    let appliedTotal = 0;
    const now = nowUtcIso();
    const appliedMonths: string[] = [];

    for (const d of dues) {
      if (remainingCredit <= 0) break;
      // Avoid unique constraint collision if sourcePayment already allocated to this due
      const existingAlloc = db
        .prepare('SELECT id FROM mahabah_payment_allocations WHERE payment_id = ? AND monthly_due_id = ?')
        .get(sourcePayment.id, d.id);
      if (existingAlloc) continue;

      const apply = Math.min(remainingCredit, d.balance_amount_paise);
      const newPaid = d.paid_amount_paise + apply;
      const newBal = d.due_amount_paise - newPaid;
      const status = newBal === 0 ? 'PAID' : 'PARTIAL';

      db.prepare(`
        INSERT INTO mahabah_payment_allocations (id, payment_id, monthly_due_id, allocated_amount_paise, allocation_mode, created_at_utc)
        VALUES (?, ?, ?, ?, 'FIFO', ?)
      `).run(`alc-${crypto.randomUUID()}`, sourcePayment.id, d.id, apply, now);

      db.prepare(`UPDATE mahabah_monthly_dues SET paid_amount_paise = ?, balance_amount_paise = ?, status = ?, updated_at_utc = ? WHERE id = ?`)
        .run(newPaid, newBal, status, now, d.id);

      remainingCredit -= apply;
      appliedTotal += apply;
      appliedMonths.push(d.month_name);
    }

    if (appliedTotal === 0) {
      throw new Error('No eligible outstanding dues found to apply credit.');
    }

    const newDonorCredit = donor.unallocated_credit_paise - appliedTotal;
    db.prepare('UPDATE mahabah_donors SET unallocated_credit_paise = ?, updated_at_utc = ? WHERE id = ?').run(
      newDonorCredit,
      now,
      donor.id
    );
    db.prepare(`
      UPDATE mahabah_payments
      SET allocated_amount_paise = allocated_amount_paise + ?, unallocated_amount_paise = unallocated_amount_paise - ?
      WHERE id = ?
    `).run(appliedTotal, appliedTotal, sourcePayment.id);

    db.prepare(`
      INSERT INTO mahabah_unallocated_credit_ledger (id, donor_id, payment_id, delta_paise, balance_after_paise, entry_type, remarks, created_at_utc)
      VALUES (?, ?, ?, ?, ?, 'CREDIT_APPLIED', ?, ?)
    `).run(
      `crd-${crypto.randomUUID()}`,
      donor.id,
      sourcePayment.id,
      -appliedTotal,
      newDonorCredit,
      `Applied credit to months: ${appliedMonths.join(', ')}`,
      now
    );

    recordAuditLog(db, {
      userId: params.actorUserId,
      projectSlug: 'al-mahabah',
      action: 'UNALLOCATED_CREDIT_APPLIED',
      entityType: 'mahabah_donor',
      entityId: donor.id,
      newValue: { appliedTotalPaise: appliedTotal, appliedMonths, remainingCreditPaise: newDonorCredit },
    });

    return { appliedTotalPaise: appliedTotal, remainingCreditPaise: newDonorCredit, appliedMonths };
  });
}
