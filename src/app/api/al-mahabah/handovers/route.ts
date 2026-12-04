import { NextResponse } from 'next/server';
import { z } from 'zod';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { getServerSession, hasProjectAccess, verifyCsrfRequest, getClientMetadata } from '@/lib/auth/session';
import {
  submitReceiverCashHandover,
  verifyClassLeaderHandover,
  confirmAdminInstitutionalDeposit,
} from '@/lib/mahabah/handover';
import { formatIST } from '@/lib/time';

const handoverActionSchema = z.discriminatedUnion('stageAction', [
  z.object({
    stageAction: z.literal('submit_receiver'),
    paymentIds: z.array(z.string()).min(1),
  }),
  z.object({
    stageAction: z.literal('verify_leader'),
    handoverId: z.string(),
    countedAmountInr: z.number().min(0),
    remarks: z.string(),
    approve: z.boolean(),
  }),
  z.object({
    stageAction: z.literal('deposit_admin'),
    handoverId: z.string(),
    bankAccountRef: z.string().min(2),
    depositSlipNo: z.string().min(2),
    remarks: z.string().optional(),
  }),
]);

export async function GET() {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah', ['PROJECT_ADMIN', 'ACCOUNTANT', 'CLASS_LEADER', 'RECEIVER']);
  if (!access.authorized || !session || !access.grant) {
    return NextResponse.json({ error: access.reason || 'Forbidden' }, { status: 403 });
  }

  const db = getDb();
  const role = access.grant.projectRole;
  let scopeSql = '';
  const args: Array<string | number | null> = [];

  if (role === 'RECEIVER') {
    const rec = db.prepare('SELECT id FROM mahabah_receivers WHERE user_id = ?').get(session.userId) as { id: string } | undefined;
    scopeSql = 'WHERE h.receiver_id = ?';
    args.push(rec?.id || '__none__');
  } else if (role === 'CLASS_LEADER') {
    const cls = db.prepare('SELECT id FROM mahabah_classes WHERE leader_user_id = ?').get(session.userId) as { id: string } | undefined;
    scopeSql = 'WHERE h.class_id = ?';
    args.push(cls?.id || '__none__');
  }

  const handovers = db
    .prepare(`
      SELECT h.*, u.name as receiver_name, c.code as class_code
      FROM mahabah_cash_handovers h
      JOIN mahabah_receivers r ON r.id = h.receiver_id
      JOIN users u ON u.id = r.user_id
      JOIN mahabah_classes c ON c.id = h.class_id
      ${scopeSql}
      ORDER BY h.submitted_at_utc DESC
      LIMIT 100
    `)
    .all(...args)
    .map((h: Record<string, unknown>) => ({
      ...h,
      submittedAtIst: formatIST(String(h.submitted_at_utc)),
      leaderVerifiedAtIst: h.leader_verified_at_utc ? formatIST(String(h.leader_verified_at_utc)) : null,
      adminDepositedAtIst: h.admin_deposited_at_utc ? formatIST(String(h.admin_deposited_at_utc)) : null,
    }));

  // Also return unsubmitted cash payments held by receiver if receiver
  let unsubmittedCashPayments: unknown[] = [];
  if (role === 'RECEIVER') {
    const rec = db.prepare('SELECT id FROM mahabah_receivers WHERE user_id = ?').get(session.userId) as { id: string } | undefined;
    if (rec) {
      unsubmittedCashPayments = db
        .prepare(`
          SELECT p.id, p.receipt_number, p.total_amount_paise, p.received_at_utc, d.name as donor_name
          FROM mahabah_payments p
          JOIN mahabah_donors d ON d.id = p.donor_id
          LEFT JOIN mahabah_cash_handover_items hi ON hi.payment_id = p.id
          WHERE p.receiver_id = ? AND p.method = 'CASH' AND p.status = 'COMPLETED' AND hi.payment_id IS NULL
          ORDER BY p.received_at_utc DESC
        `)
        .all(rec.id);
    }
  }

  return NextResponse.json({ handovers, unsubmittedCashPayments });
}

export async function POST(req: Request) {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah', ['PROJECT_ADMIN', 'ACCOUNTANT', 'CLASS_LEADER', 'RECEIVER']);
  if (!access.authorized || !session || !access.grant) {
    return NextResponse.json({ error: access.reason || 'Forbidden' }, { status: 403 });
  }
  const csrf = await verifyCsrfRequest(session);
  if (!csrf.ok) return NextResponse.json({ error: csrf.error }, { status: 403 });

  const parsed = handoverActionSchema.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return NextResponse.json({ error: 'Invalid handover action', details: parsed.error.flatten() }, { status: 400 });
  }

  const { ipAddress } = await getClientMetadata();
  const role = access.grant.projectRole;
  const db = getDb();

  try {
    if (parsed.data.stageAction === 'submit_receiver') {
      const rec = db.prepare('SELECT id FROM mahabah_receivers WHERE user_id = ?').get(session.userId) as { id: string } | undefined;
      if (!rec) return NextResponse.json({ error: 'Only registered receivers can submit cash handovers.' }, { status: 403 });
      const res = await submitReceiverCashHandover({
        receiverId: rec.id,
        paymentIds: parsed.data.paymentIds,
        actorUserId: session.userId,
        ipAddress,
      });
      return NextResponse.json({ success: true, handover: res }, { status: 201 });
    }

    if (parsed.data.stageAction === 'verify_leader') {
      if (!['CLASS_LEADER', 'PROJECT_ADMIN'].includes(role) && session.globalRole !== 'SUPER_ADMIN') {
        return NextResponse.json({ error: 'Only Class Leader or Admin can verify handovers.' }, { status: 403 });
      }
      const res = await verifyClassLeaderHandover({
        handoverId: parsed.data.handoverId,
        leaderUserId: session.userId,
        isSuperAdminOverride: role === 'PROJECT_ADMIN' || session.globalRole === 'SUPER_ADMIN',
        countedAmountPaise: Math.round(parsed.data.countedAmountInr * 100),
        remarks: parsed.data.remarks,
        approve: parsed.data.approve,
        ipAddress,
      });
      return NextResponse.json({ success: true, handover: res });
    }

    if (role !== 'PROJECT_ADMIN' && role !== 'ACCOUNTANT' && session.globalRole !== 'SUPER_ADMIN') {
      return NextResponse.json({ error: 'Only Central Super Admin / Accountant can confirm Stage 3 institutional deposits.' }, { status: 403 });
    }
    const res = await confirmAdminInstitutionalDeposit({
      handoverId: parsed.data.handoverId,
      adminUserId: session.userId,
      bankAccountRef: parsed.data.bankAccountRef,
      depositSlipNo: parsed.data.depositSlipNo,
      remarks: parsed.data.remarks,
      ipAddress,
    });
    return NextResponse.json({ success: true, handover: res });
  } catch (err: unknown) {
    return NextResponse.json({ error: err instanceof Error ? err.message : 'Handover error' }, { status: 400 });
  }
}
