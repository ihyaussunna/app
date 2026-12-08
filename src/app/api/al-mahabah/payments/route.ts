import { NextResponse } from 'next/server';
import { z } from 'zod';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { getServerSession, hasProjectAccess, verifyCsrfRequest, getClientMetadata } from '@/lib/auth/session';
import { recordDonationPayment, reversePayment, applyUnallocatedDonorCredit } from '@/lib/mahabah/ledger';
import { autoDispatchPaymentWhatsApp } from '@/lib/notifications/whatsapp';
import { formatIST } from '@/lib/time';

const recordSchema = z.object({
  action: z.literal('record').optional(),
  donorId: z.string(),
  amountInr: z.number().positive().max(10000000),
  method: z.enum(['CASH', 'UPI', 'BANK_TRANSFER']),
  gatewayReference: z.string().optional(),
  bankName: z.string().optional(),
  allocationMode: z.enum(['FIFO', 'MANUAL']),
  manualAllocations: z
    .array(z.object({ monthlyDueId: z.string(), amountInr: z.number().positive() }))
    .optional(),
  receivedAtIso: z.string().optional(),
  backdateReason: z.string().optional(),
});

const reverseSchema = z.object({
  action: z.literal('reverse'),
  paymentId: z.string(),
  reason: z.string().min(5),
});

const applyCreditSchema = z.object({
  action: z.literal('apply_credit'),
  donorId: z.string(),
});

export async function GET() {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah');
  if (!access.authorized || !session || !access.grant) {
    return NextResponse.json({ error: access.reason || 'Forbidden' }, { status: 403 });
  }

  const db = getDb();
  const role = access.grant.projectRole;
  let scopeWhere = '';
  const args: Array<string | number | null> = [];

  if (role === 'DONOR') {
    const donor = db.prepare('SELECT id FROM mahabah_donors WHERE user_id = ?').get(session.userId) as { id: string } | undefined;
    scopeWhere = 'WHERE p.donor_id = ?';
    args.push(donor?.id || '__none__');
  } else if (role === 'RECEIVER') {
    const rec = db.prepare('SELECT id FROM mahabah_receivers WHERE user_id = ?').get(session.userId) as { id: string } | undefined;
    scopeWhere = 'WHERE p.receiver_id = ?';
    args.push(rec?.id || '__none__');
  } else if (role === 'CLASS_LEADER') {
    const cls = db.prepare('SELECT id FROM mahabah_classes WHERE leader_user_id = ?').get(session.userId) as { id: string } | undefined;
    scopeWhere = 'WHERE p.class_id = ?';
    args.push(cls?.id || '__none__');
  }

  const rows = db
    .prepare(`
      SELECT p.*, d.name as donor_name, d.donor_code, d.whatsapp as donor_whatsapp,
             r.verification_token, c.code as class_code,
             (SELECT handover_id FROM mahabah_cash_handover_items hi WHERE hi.payment_id = p.id LIMIT 1) as handover_id
      FROM mahabah_payments p
      JOIN mahabah_donors d ON d.id = p.donor_id
      LEFT JOIN mahabah_receipts r ON r.payment_id = p.id
      LEFT JOIN mahabah_classes c ON c.id = p.class_id
      ${scopeWhere}
      ORDER BY p.recorded_at_utc DESC
      LIMIT 100
    `)
    .all(...args) as Array<Record<string, unknown>>;

  const allocStmt = db.prepare(`
    SELECT pa.allocated_amount_paise, md.month_name, md.month_index
    FROM mahabah_payment_allocations pa
    JOIN mahabah_monthly_dues md ON md.id = pa.monthly_due_id
    WHERE pa.payment_id = ?
    ORDER BY md.month_index ASC
  `);

  const payments = rows.map((p) => ({
    ...p,
    receivedAtIst: formatIST(String(p.received_at_utc)),
    recordedAtIst: formatIST(String(p.recorded_at_utc)),
    allocations: allocStmt.all(String(p.id)),
  }));

  return NextResponse.json({ payments });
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

  const rawBody = await req.json().catch(() => null);
  const { ipAddress, userAgent } = await getClientMetadata();
  const role = access.grant.projectRole;

  if (rawBody?.action === 'reverse') {
    if (!['PROJECT_ADMIN', 'ACCOUNTANT'].includes(role) && session.globalRole !== 'SUPER_ADMIN') {
      return NextResponse.json({ error: 'Only Admin or Accountant can reverse a confirmed transaction.' }, { status: 403 });
    }
    const parsed = reverseSchema.safeParse(rawBody);
    if (!parsed.success) return NextResponse.json({ error: 'Invalid reversal input' }, { status: 400 });
    try {
      const rev = await reversePayment({
        paymentId: parsed.data.paymentId,
        reason: parsed.data.reason,
        approvedByUserId: session.userId,
        actorRole: role,
        ipAddress,
      });
      return NextResponse.json({ success: true, reversal: rev });
    } catch (err: unknown) {
      return NextResponse.json({ error: err instanceof Error ? err.message : 'Reversal failed' }, { status: 400 });
    }
  }

  if (rawBody?.action === 'apply_credit') {
    const parsed = applyCreditSchema.safeParse(rawBody);
    if (!parsed.success) return NextResponse.json({ error: 'Invalid donor ID' }, { status: 400 });
    try {
      const applied = await applyUnallocatedDonorCredit({
        donorId: parsed.data.donorId,
        actorUserId: session.userId,
      });
      return NextResponse.json({ success: true, applied });
    } catch (err: unknown) {
      return NextResponse.json({ error: err instanceof Error ? err.message : 'Failed to apply credit' }, { status: 400 });
    }
  }

  const parsed = recordSchema.safeParse(rawBody);
  if (!parsed.success) {
    return NextResponse.json({ error: 'Invalid donation payload', details: parsed.error.flatten() }, { status: 400 });
  }

  const db = getDb();
  let receiverId: string | null = null;
  if (role === 'RECEIVER') {
    const rec = db.prepare('SELECT id FROM mahabah_receivers WHERE user_id = ?').get(session.userId) as { id: string } | undefined;
    receiverId = rec?.id || null;
  }

  try {
    const res = await recordDonationPayment({
      donorId: parsed.data.donorId,
      receiverId,
      totalAmountPaise: Math.round(parsed.data.amountInr * 100),
      method: parsed.data.method,
      gatewayReference: parsed.data.gatewayReference,
      bankName: parsed.data.bankName,
      allocationMode: parsed.data.allocationMode,
      manualAllocations: parsed.data.manualAllocations?.map((item) => ({
        monthlyDueId: item.monthlyDueId,
        amountPaise: Math.round(item.amountInr * 100),
      })),
      receivedAtUtc: parsed.data.receivedAtIso,
      backdateReason: parsed.data.backdateReason,
      recordedByUserId: session.userId,
      actorRole: role,
      ipAddress,
      userAgent,
    });
    const whatsappResult = await autoDispatchPaymentWhatsApp({
      donorId: parsed.data.donorId,
      paymentId: res.paymentId,
    });
    return NextResponse.json({ success: true, payment: res, whatsapp: whatsappResult }, { status: 201 });
  } catch (err: unknown) {
    return NextResponse.json({ error: err instanceof Error ? err.message : 'Payment error' }, { status: 400 });
  }
}
