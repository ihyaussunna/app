import crypto from 'node:crypto';
import { withTransaction, ensurePlatformSeeded } from '@/lib/db';
import { recordAuditLog } from '@/lib/audit';
import { nowUtcIso } from '@/lib/time';

export async function submitReceiverCashHandover(params: {
  receiverId: string;
  paymentIds: string[];
  actorUserId: string;
  ipAddress?: string | null;
}) {
  await ensurePlatformSeeded();
  if (!params.paymentIds || params.paymentIds.length === 0) {
    throw new Error('At least one cash payment must be selected for handover.');
  }

  return withTransaction((db) => {
    const rec = db
      .prepare('SELECT id, class_id, user_id FROM mahabah_receivers WHERE id = ?')
      .get(params.receiverId) as { id: string; class_id: string; user_id: string } | undefined;
    if (!rec) throw new Error('Receiver not found.');

    let totalPaise = 0;
    const validPayments: Array<{ id: string; total_amount_paise: number }> = [];

    for (const pid of params.paymentIds) {
      const p = db
        .prepare('SELECT id, receiver_id, method, status, total_amount_paise FROM mahabah_payments WHERE id = ?')
        .get(pid) as { id: string; receiver_id: string | null; method: string; status: string; total_amount_paise: number } | undefined;
      if (!p) throw new Error(`Payment not found: ${pid}`);
      if (p.receiver_id !== params.receiverId) throw new Error(`Security Violation: Payment ${pid} does not belong to receiver.`);
      if (p.method !== 'CASH') throw new Error(`Only CASH payments can enter physical cash handover (${pid} is ${p.method}).`);
      if (p.status !== 'COMPLETED') throw new Error(`Payment ${pid} is ${p.status} and cannot be handed over.`);

      const existing = db.prepare('SELECT handover_id FROM mahabah_cash_handover_items WHERE payment_id = ?').get(pid);
      if (existing) throw new Error(`Payment ${pid} is already included in another handover.`);

      totalPaise += p.total_amount_paise;
      validPayments.push(p);
    }

    const now = nowUtcIso();
    const handoverId = `ho-${crypto.randomUUID()}`;
    const handoverNumber = `HO-${new Date(now).getUTCFullYear()}-${crypto.randomBytes(3).toString('hex').toUpperCase()}`;

    db.prepare(`
      INSERT INTO mahabah_cash_handovers (
        id, handover_number, receiver_id, class_id, submitted_amount_paise, stage, submitted_at_utc
      ) VALUES (?, ?, ?, ?, ?, 'RECEIVER_SUBMITTED', ?)
    `).run(handoverId, handoverNumber, rec.id, rec.class_id, totalPaise, now);

    const insItem = db.prepare(`
      INSERT INTO mahabah_cash_handover_items (id, handover_id, payment_id, amount_paise)
      VALUES (?, ?, ?, ?)
    `);
    for (const p of validPayments) {
      insItem.run(`hoi-${crypto.randomUUID()}`, handoverId, p.id, p.total_amount_paise);
    }

    recordAuditLog(db, {
      userId: params.actorUserId,
      projectSlug: 'al-mahabah',
      action: 'HANDOVER_SUBMITTED_BY_RECEIVER',
      entityType: 'mahabah_cash_handover',
      entityId: handoverId,
      newValue: { handoverNumber, receiverId: rec.id, submittedAmountPaise: totalPaise, paymentCount: validPayments.length },
      ipAddress: params.ipAddress,
    });

    return { handoverId, handoverNumber, submittedAmountPaise: totalPaise, stage: 'RECEIVER_SUBMITTED', submittedAtUtc: now };
  });
}

export async function verifyClassLeaderHandover(params: {
  handoverId: string;
  leaderUserId: string;
  isSuperAdminOverride?: boolean;
  countedAmountPaise: number;
  remarks: string;
  approve: boolean;
  ipAddress?: string | null;
}) {
  await ensurePlatformSeeded();
  if (!Number.isInteger(params.countedAmountPaise) || params.countedAmountPaise < 0) {
    throw new Error('Counted cash amount must be a valid non-negative integer in paise.');
  }

  return withTransaction((db) => {
    const ho = db
      .prepare(`
        SELECT h.*, c.leader_user_id
        FROM mahabah_cash_handovers h
        JOIN mahabah_classes c ON c.id = h.class_id
        WHERE h.id = ?
      `)
      .get(params.handoverId) as Record<string, unknown> | undefined;

    if (!ho) throw new Error('Handover not found.');
    if (ho.stage !== 'RECEIVER_SUBMITTED') {
      throw new Error(`Invalid Stage: Handover is '${ho.stage}', expected 'RECEIVER_SUBMITTED'.`);
    }
    if (!params.isSuperAdminOverride && ho.leader_user_id !== params.leaderUserId) {
      throw new Error('Access Denied: Only the assigned Class Leader can verify this handover.');
    }

    const submittedPaise = Number(ho.submitted_amount_paise);
    const discrepancyPaise = params.countedAmountPaise - submittedPaise;
    const remarksTrimmed = (params.remarks || '').trim();

    if ((discrepancyPaise !== 0 || !params.approve) && remarksTrimmed.length < 3) {
      throw new Error('Mandatory Audit Remark: Discrepancies or rejections require explanatory remarks.');
    }

    const now = nowUtcIso();
    const newStage = params.approve ? 'LEADER_VERIFIED' : 'LEADER_REJECTED';

    db.prepare(`
      UPDATE mahabah_cash_handovers
      SET class_leader_user_id = ?, leader_verified_amount_paise = ?, discrepancy_paise = ?,
          leader_remarks = ?, stage = ?, leader_verified_at_utc = ?
      WHERE id = ?
    `).run(params.leaderUserId, params.countedAmountPaise, discrepancyPaise, remarksTrimmed || null, newStage, now, params.handoverId);

    // If rejected, release payment items so receiver can re-submit corrected batch
    if (!params.approve) {
      db.prepare('DELETE FROM mahabah_cash_handover_items WHERE handover_id = ?').run(params.handoverId);
    }

    recordAuditLog(db, {
      userId: params.leaderUserId,
      projectSlug: 'al-mahabah',
      actorRole: 'CLASS_LEADER',
      action: params.approve ? 'HANDOVER_VERIFIED_BY_LEADER' : 'HANDOVER_REJECTED_BY_LEADER',
      entityType: 'mahabah_cash_handover',
      entityId: params.handoverId,
      previousValue: { stage: 'RECEIVER_SUBMITTED', submittedAmountPaise: submittedPaise },
      newValue: { stage: newStage, countedAmountPaise: params.countedAmountPaise, discrepancyPaise },
      remarks: remarksTrimmed || null,
      ipAddress: params.ipAddress,
    });

    return {
      handoverId: params.handoverId,
      stage: newStage,
      leaderVerifiedAmountPaise: params.countedAmountPaise,
      discrepancyPaise,
      leaderVerifiedAtUtc: now,
    };
  });
}

export async function confirmAdminInstitutionalDeposit(params: {
  handoverId: string;
  adminUserId: string;
  bankAccountRef: string;
  depositSlipNo: string;
  remarks?: string;
  ipAddress?: string | null;
}) {
  await ensurePlatformSeeded();
  if (!params.depositSlipNo || params.depositSlipNo.trim().length < 2) {
    throw new Error('Deposit slip or bank reference number is required.');
  }
  if (!params.bankAccountRef || params.bankAccountRef.trim().length < 2) {
    throw new Error('Institutional bank account reference is required.');
  }

  return withTransaction((db) => {
    const ho = db.prepare('SELECT * FROM mahabah_cash_handovers WHERE id = ?').get(params.handoverId) as Record<string, unknown> | undefined;
    if (!ho) throw new Error('Handover not found.');
    if (ho.stage !== 'LEADER_VERIFIED') {
      throw new Error(`Invalid Stage: Handover must be 'LEADER_VERIFIED' before Super Admin institutional deposit (currently '${ho.stage}').`);
    }

    const depositedAmountPaise = Number(ho.leader_verified_amount_paise ?? ho.submitted_amount_paise);
    const now = nowUtcIso();

    db.prepare(`
      UPDATE mahabah_cash_handovers
      SET super_admin_user_id = ?, admin_deposited_amount_paise = ?, bank_account_ref = ?,
          deposit_slip_no = ?, admin_remarks = ?, stage = 'ADMIN_DEPOSITED', admin_deposited_at_utc = ?
      WHERE id = ?
    `).run(
      params.adminUserId,
      depositedAmountPaise,
      params.bankAccountRef.trim(),
      params.depositSlipNo.trim(),
      params.remarks?.trim() || null,
      now,
      params.handoverId
    );

    recordAuditLog(db, {
      userId: params.adminUserId,
      projectSlug: 'al-mahabah',
      actorRole: 'SUPER_ADMIN',
      action: 'HANDOVER_DEPOSITED_BY_ADMIN',
      entityType: 'mahabah_cash_handover',
      entityId: params.handoverId,
      previousValue: { stage: 'LEADER_VERIFIED' },
      newValue: {
        stage: 'ADMIN_DEPOSITED',
        adminDepositedAmountPaise: depositedAmountPaise,
        bankAccountRef: params.bankAccountRef.trim(),
        depositSlipNo: params.depositSlipNo.trim(),
      },
      remarks: params.remarks?.trim() || null,
      ipAddress: params.ipAddress,
    });

    return {
      handoverId: params.handoverId,
      stage: 'ADMIN_DEPOSITED',
      adminDepositedAmountPaise: depositedAmountPaise,
      adminDepositedAtUtc: now,
    };
  });
}
