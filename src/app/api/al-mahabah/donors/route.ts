import crypto from 'node:crypto';
import { NextResponse } from 'next/server';
import { z } from 'zod';
import { getDb, withTransaction, ensurePlatformSeeded, ACADEMIC_MONTHS } from '@/lib/db';
import { getServerSession, hasProjectAccess, verifyCsrfRequest } from '@/lib/auth/session';
import { recordAuditLog } from '@/lib/audit';
import { nowUtcIso } from '@/lib/time';

const createDonorSchema = z.object({
  name: z.string().min(2).max(120),
  phone: z.string().max(20).optional(),
  whatsapp: z.string().min(10).max(20),
  email: z.string().email().optional().or(z.literal('')),
  address: z.string().max(400).optional(),
  monthlyAmountInr: z.number().min(10).max(1000000),
  assignedReceiverId: z.string().optional(),
});

export async function GET(req: Request) {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah');
  if (!access.authorized || !session || !access.grant) {
    return NextResponse.json({ error: access.reason || 'Forbidden' }, { status: 403 });
  }

  const { searchParams } = new URL(req.url);
  const q = (searchParams.get('q') || '').trim().toLowerCase();
  const role = access.grant.projectRole;
  const db = getDb();

  let scopeSql = '';
  const args: Array<string | number | null> = [];

  if (role === 'DONOR') {
    scopeSql = 'AND d.user_id = ?';
    args.push(session.userId);
  } else if (role === 'RECEIVER') {
    const rec = db.prepare('SELECT id FROM mahabah_receivers WHERE user_id = ? LIMIT 1').get(session.userId) as
      | { id: string }
      | undefined;
    scopeSql = 'AND d.assigned_receiver_id = ?';
    args.push(rec?.id || '__none__');
  } else if (role === 'CLASS_LEADER') {
    const cls = db.prepare('SELECT id FROM mahabah_classes WHERE leader_user_id = ? LIMIT 1').get(session.userId) as
      | { id: string }
      | undefined;
    scopeSql = 'AND r.class_id = ?';
    args.push(cls?.id || '__none__');
  }

  if (q) {
    scopeSql += ' AND (LOWER(d.name) LIKE ? OR LOWER(d.donor_code) LIKE ? OR d.whatsapp LIKE ?)';
    const like = `%${q}%`;
    args.push(like, like, like);
  }

  const donors = db
    .prepare(`
      SELECT d.*, u.name as receiver_name, c.code as class_code,
        COALESCE((SELECT monthly_amount_paise FROM mahabah_commitments mc WHERE mc.donor_id = d.id AND mc.is_active = 1 ORDER BY mc.created_at_utc DESC LIMIT 1), 0) as monthly_commitment_paise,
        COALESCE((SELECT SUM(balance_amount_paise) FROM mahabah_monthly_dues md WHERE md.donor_id = d.id), 0) as outstanding_dues_paise,
        COALESCE((SELECT SUM(total_amount_paise) FROM mahabah_payments mp WHERE mp.donor_id = d.id AND mp.status = 'COMPLETED'), 0) as total_paid_paise
      FROM mahabah_donors d
      LEFT JOIN mahabah_receivers r ON r.id = d.assigned_receiver_id
      LEFT JOIN users u ON u.id = r.user_id
      LEFT JOIN mahabah_classes c ON c.id = r.class_id
      WHERE 1=1 ${scopeSql}
      ORDER BY d.created_at_utc DESC
      LIMIT 100
    `)
    .all(...args) as Array<Record<string, unknown>>;

  const duesStmt = db.prepare(`
    SELECT md.id, md.month_index, md.month_name, md.due_amount_paise, md.paid_amount_paise, md.balance_amount_paise, md.status,
      (
        SELECT mp.receipt_number
        FROM mahabah_payment_allocations mpa
        JOIN mahabah_payments mp ON mp.id = mpa.payment_id
        WHERE mpa.monthly_due_id = md.id AND mp.status = 'COMPLETED'
        ORDER BY mp.received_at_utc DESC, mpa.created_at_utc DESC
        LIMIT 1
      ) as receipt_number,
      (
        SELECT mp.received_at_utc
        FROM mahabah_payment_allocations mpa
        JOIN mahabah_payments mp ON mp.id = mpa.payment_id
        WHERE mpa.monthly_due_id = md.id AND mp.status = 'COMPLETED'
        ORDER BY mp.received_at_utc DESC, mpa.created_at_utc DESC
        LIMIT 1
      ) as payment_date_utc
    FROM mahabah_monthly_dues md
    WHERE md.donor_id = ?
    ORDER BY md.month_index ASC
  `);

  const enriched = donors.map((d) => ({
    ...d,
    dues: duesStmt.all(String(d.id)),
  }));

  return NextResponse.json({ donors: enriched });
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

  const parsed = createDonorSchema.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return NextResponse.json({ error: 'Invalid donor details', details: parsed.error.flatten() }, { status: 400 });
  }

  const result = withTransaction((db) => {
    const ay = db.prepare('SELECT id FROM mahabah_academic_years WHERE is_active = 1 LIMIT 1').get() as { id: string };
    const now = nowUtcIso();
    const donorId = `dnr-${crypto.randomUUID()}`;
    const donorCode = `DNR-${new Date(now).getUTCFullYear()}-${crypto.randomBytes(2).toString('hex').toUpperCase()}`;
    const monthlyPaise = Math.round(parsed.data.monthlyAmountInr * 100);

    let receiverId = parsed.data.assignedReceiverId || null;
    if (!receiverId && access.grant?.projectRole === 'RECEIVER') {
      const rec = db.prepare('SELECT id FROM mahabah_receivers WHERE user_id = ?').get(session.userId) as { id: string } | undefined;
      receiverId = rec?.id || null;
    }

    db.prepare(`
      INSERT INTO mahabah_donors (id, donor_code, name, phone, whatsapp, email, address, assigned_receiver_id, unallocated_credit_paise, is_active, created_at_utc, updated_at_utc)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 1, ?, ?)
    `).run(
      donorId,
      donorCode,
      parsed.data.name.trim(),
      parsed.data.phone?.trim() || null,
      parsed.data.whatsapp.replace(/\D/g, ''),
      parsed.data.email?.trim() || null,
      parsed.data.address?.trim() || null,
      receiverId,
      now,
      now
    );

    db.prepare(`
      INSERT INTO mahabah_commitments (id, donor_id, academic_year_id, monthly_amount_paise, effective_from_month, is_active, created_at_utc)
      VALUES (?, ?, ?, ?, 1, 1, ?)
    `).run(`cmt-${crypto.randomUUID()}`, donorId, ay.id, monthlyPaise, now);

    const insDue = db.prepare(`
      INSERT INTO mahabah_monthly_dues (id, donor_id, academic_year_id, month_index, month_name, due_amount_paise, paid_amount_paise, balance_amount_paise, status, created_at_utc, updated_at_utc)
      VALUES (?, ?, ?, ?, ?, ?, 0, ?, 'PENDING', ?, ?)
    `);

    for (const m of ACADEMIC_MONTHS) {
      insDue.run(`due-${donorId}-${m.index}`, donorId, ay.id, m.index, m.name, monthlyPaise, monthlyPaise, now, now);
    }

    recordAuditLog(db, {
      userId: session.userId,
      projectSlug: 'al-mahabah',
      actorRole: access.grant?.projectRole,
      action: 'DONOR_REGISTERED',
      entityType: 'mahabah_donor',
      entityId: donorId,
      newValue: { donorCode, name: parsed.data.name, monthlyPaise },
    });

    return { id: donorId, donorCode };
  });

  return NextResponse.json(result, { status: 201 });
}
