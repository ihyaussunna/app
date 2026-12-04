import { NextResponse } from 'next/server';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { getServerSession, hasProjectAccess } from '@/lib/auth/session';
import { formatIST } from '@/lib/time';

export async function GET() {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah');
  if (!access.authorized || !session || !access.grant) {
    return NextResponse.json({ error: access.reason || 'Forbidden' }, { status: 403 });
  }

  const db = getDb();
  const role = access.grant.projectRole;
  const activeAy = db.prepare('SELECT id, code FROM mahabah_academic_years WHERE is_active = 1 LIMIT 1').get() as
    | { id: string; code: string }
    | undefined;

  if (role === 'DONOR') {
    const donor = db
      .prepare('SELECT * FROM mahabah_donors WHERE user_id = ? LIMIT 1')
      .get(session.userId) as Record<string, unknown> | undefined;

    if (!donor) {
      return NextResponse.json({ role, donor: null, dues: [], payments: [], commitmentRequests: [] });
    }

    const dues = db
      .prepare(`
        SELECT id, month_index, month_name, due_amount_paise, paid_amount_paise, balance_amount_paise, status
        FROM mahabah_monthly_dues
        WHERE donor_id = ? AND academic_year_id = ?
        ORDER BY month_index ASC
      `)
      .all(String(donor.id), activeAy?.id || '');

    const paymentRows = db
      .prepare(`
        SELECT p.id, p.payment_number, p.receipt_number, p.total_amount_paise, p.allocated_amount_paise,
               p.unallocated_amount_paise, p.method, p.status, p.allocation_mode, p.received_at_utc,
               p.recorded_at_utc, r.verification_token
        FROM mahabah_payments p
        LEFT JOIN mahabah_receipts r ON r.payment_id = p.id
        WHERE p.donor_id = ?
        ORDER BY p.recorded_at_utc DESC
      `)
      .all(String(donor.id)) as Array<Record<string, unknown>>;

    const payments = paymentRows.map((p) => ({
      ...p,
      receivedAtIst: formatIST(String(p.received_at_utc)),
      recordedAtIst: formatIST(String(p.recorded_at_utc)),
    }));

    const commitment = db
      .prepare('SELECT monthly_amount_paise, effective_from_month FROM mahabah_commitments WHERE donor_id = ? AND is_active = 1 ORDER BY created_at_utc DESC LIMIT 1')
      .get(String(donor.id)) as { monthly_amount_paise: number; effective_from_month: number } | undefined;

    const totalPaidPaise = paymentRows
      .filter((p) => p.status === 'COMPLETED')
      .reduce((acc, p) => acc + Number(p.total_amount_paise || 0), 0);

    const totalOutstandingPaise = (dues as Array<Record<string, unknown>>).reduce(
      (acc, d) => acc + Number(d.balance_amount_paise || 0),
      0
    );

    const commitmentRequests = db
      .prepare('SELECT * FROM mahabah_commitment_requests WHERE donor_id = ? ORDER BY created_at_utc DESC')
      .all(String(donor.id));

    return NextResponse.json({
      role,
      academicYear: activeAy?.code || '2026-2027',
      donor,
      summary: {
        monthlyCommitmentPaise: commitment?.monthly_amount_paise || 0,
        totalPaidPaise,
        totalOutstandingPaise,
        unallocatedCreditPaise: Number(donor.unallocated_credit_paise || 0),
      },
      dues,
      payments,
      commitmentRequests,
    });
  }

  // Staff / Leader / Admin dashboard derived strictly from SQL ledgers (zero hardcoded totals)
  let classFilterId: string | null = null;
  let receiverFilterId: string | null = null;

  if (role === 'CLASS_LEADER') {
    const cls = db.prepare('SELECT id FROM mahabah_classes WHERE leader_user_id = ? LIMIT 1').get(session.userId) as
      | { id: string }
      | undefined;
    classFilterId = cls?.id || '__none__';
  } else if (role === 'RECEIVER') {
    const rec = db.prepare('SELECT id FROM mahabah_receivers WHERE user_id = ? LIMIT 1').get(session.userId) as
      | { id: string }
      | undefined;
    receiverFilterId = rec?.id || '__none__';
  }

  const donorWhere = receiverFilterId
    ? 'WHERE assigned_receiver_id = ?'
    : classFilterId
    ? 'WHERE assigned_receiver_id IN (SELECT id FROM mahabah_receivers WHERE class_id = ?)'
    : '';
  const donorArg = receiverFilterId ? [receiverFilterId] : classFilterId ? [classFilterId] : [];

  const donorStats = db
    .prepare(`SELECT COUNT(*) as total_donors, SUM(CASE WHEN is_active=1 THEN 1 ELSE 0 END) as active_donors, COALESCE(SUM(unallocated_credit_paise), 0) as unallocated_credits_paise FROM mahabah_donors ${donorWhere}`)
    .get(...donorArg) as Record<string, number>;

  const payWhere = receiverFilterId
    ? "WHERE status = 'COMPLETED' AND receiver_id = ?"
    : classFilterId
    ? "WHERE status = 'COMPLETED' AND class_id = ?"
    : "WHERE status = 'COMPLETED'";

  const payStats = db
    .prepare(`SELECT COALESCE(SUM(total_amount_paise), 0) as total_received_paise, COUNT(*) as total_payments FROM mahabah_payments ${payWhere}`)
    .get(...donorArg) as Record<string, number>;

  const custodyStats = db
    .prepare(`
      SELECT
        COALESCE(SUM(CASE WHEN p.method = 'CASH' AND hi.payment_id IS NULL THEN p.total_amount_paise ELSE 0 END), 0) as receiver_cash_in_hand_paise,
        COALESCE(SUM(CASE WHEN p.method = 'CASH' AND h.stage = 'RECEIVER_SUBMITTED' THEN p.total_amount_paise ELSE 0 END), 0) as pending_leader_verification_paise,
        COALESCE(SUM(CASE WHEN p.method = 'CASH' AND h.stage = 'LEADER_VERIFIED' THEN h.leader_verified_amount_paise ELSE 0 END), 0) as class_leader_custody_paise,
        COALESCE(SUM(CASE WHEN p.method = 'CASH' AND h.stage = 'ADMIN_DEPOSITED' THEN h.admin_deposited_amount_paise ELSE 0 END), 0) as admin_deposited_cash_paise,
        COALESCE(SUM(CASE WHEN p.method != 'CASH' THEN p.total_amount_paise ELSE 0 END), 0) as digital_settled_paise
      FROM mahabah_payments p
      LEFT JOIN mahabah_cash_handover_items hi ON hi.payment_id = p.id
      LEFT JOIN mahabah_cash_handovers h ON h.id = hi.handover_id
      ${payWhere.replace(/status/g, 'p.status').replace(/receiver_id/g, 'p.receiver_id').replace(/class_id/g, 'p.class_id')}
    `)
    .get(...donorArg) as Record<string, number>;

  const dueStats = db
    .prepare(`SELECT COALESCE(SUM(balance_amount_paise), 0) as outstanding_dues_paise FROM mahabah_monthly_dues WHERE academic_year_id = ?`)
    .get(activeAy?.id || '') as { outstanding_dues_paise: number };

  const pendingCashfree = db
    .prepare(`SELECT COUNT(*) as cnt, COALESCE(SUM(amount_paise), 0) as total_paise FROM mahabah_cashfree_orders WHERE status IN ('CREATED', 'PENDING')`)
    .get() as Record<string, number>;

  const classRankings = db
    .prepare(`
      SELECT c.id, c.code, c.name, c.target_amount_paise,
        COALESCE(SUM(CASE WHEN p.status = 'COMPLETED' THEN p.total_amount_paise ELSE 0 END), 0) as recorded_paise,
        COALESCE((SELECT SUM(h.leader_verified_amount_paise) FROM mahabah_cash_handovers h WHERE h.class_id = c.id AND h.stage IN ('LEADER_VERIFIED', 'ADMIN_DEPOSITED')), 0) as leader_verified_paise,
        COALESCE((SELECT SUM(h.admin_deposited_amount_paise) FROM mahabah_cash_handovers h WHERE h.class_id = c.id AND h.stage = 'ADMIN_DEPOSITED'), 0) as admin_deposited_paise
      FROM mahabah_classes c
      LEFT JOIN mahabah_payments p ON p.class_id = c.id
      GROUP BY c.id
      ORDER BY admin_deposited_paise DESC, recorded_paise DESC
    `)
    .all();

  const receiverRankings = db
    .prepare(`
      SELECT r.id, u.name, c.code as class_code, r.hn_number,
        COALESCE(SUM(CASE WHEN p.status = 'COMPLETED' THEN p.total_amount_paise ELSE 0 END), 0) as recorded_paise,
        COUNT(DISTINCT CASE WHEN p.status = 'COMPLETED' THEN p.id END) as receipt_count
      FROM mahabah_receivers r
      JOIN users u ON u.id = r.user_id
      JOIN mahabah_classes c ON c.id = r.class_id
      LEFT JOIN mahabah_payments p ON p.receiver_id = r.id
      GROUP BY r.id
      ORDER BY recorded_paise DESC
      LIMIT 20
    `)
    .all();

  const recentPayments = db
    .prepare(`
      SELECT p.id, p.payment_number, p.receipt_number, p.total_amount_paise, p.allocated_amount_paise,
             p.unallocated_amount_paise, p.method, p.status, p.allocation_mode, p.received_at_utc, p.recorded_at_utc,
             d.name as donor_name, d.donor_code
      FROM mahabah_payments p
      JOIN mahabah_donors d ON d.id = p.donor_id
      ${payWhere.replace(/status/g, 'p.status').replace(/receiver_id/g, 'p.receiver_id').replace(/class_id/g, 'p.class_id')}
      ORDER BY p.recorded_at_utc DESC
      LIMIT 15
    `)
    .all(...donorArg)
    .map((p: Record<string, unknown>) => ({
      ...p,
      receivedAtIst: formatIST(String(p.received_at_utc)),
      recordedAtIst: formatIST(String(p.recorded_at_utc)),
    }));

  const classes = db.prepare('SELECT id, code, name FROM mahabah_classes ORDER BY code ASC').all();
  const receivers = db
    .prepare('SELECT r.id, u.name, c.code as class_code, r.hn_number FROM mahabah_receivers r JOIN users u ON u.id=r.user_id JOIN mahabah_classes c ON c.id=r.class_id')
    .all();

  return NextResponse.json({
    role,
    academicYear: activeAy?.code || '2026-2027',
    metrics: {
      totalDonors: donorStats.total_donors || 0,
      activeDonors: donorStats.active_donors || 0,
      totalReceivedPaise: payStats.total_received_paise || 0,
      totalPayments: payStats.total_payments || 0,
      receiverCashInHandPaise: custodyStats.receiver_cash_in_hand_paise || 0,
      pendingLeaderVerificationPaise: custodyStats.pending_leader_verification_paise || 0,
      classLeaderCustodyPaise: custodyStats.class_leader_custody_paise || 0,
      adminDepositedCashPaise: custodyStats.admin_deposited_cash_paise || 0,
      digitalSettledPaise: custodyStats.digital_settled_paise || 0,
      outstandingDuesPaise: dueStats.outstanding_dues_paise || 0,
      unallocatedCreditsPaise: donorStats.unallocated_credits_paise || 0,
      pendingCashfreeOrders: pendingCashfree.cnt || 0,
    },
    classRankings,
    receiverRankings,
    recentPayments,
    classes,
    receivers,
  });
}
