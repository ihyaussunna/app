import crypto from 'node:crypto';
import { NextResponse } from 'next/server';
import { z } from 'zod';
import { getDb, withTransaction, ensurePlatformSeeded } from '@/lib/db';
import { getServerSession, hasProjectAccess, verifyCsrfRequest } from '@/lib/auth/session';
import { recordAuditLog } from '@/lib/audit';
import { nowUtcIso } from '@/lib/time';

const reqCreateSchema = z.object({
  action: z.literal('request'),
  requestedAmountInr: z.number().min(10).max(1000000),
  effectiveFromMonth: z.number().int().min(1).max(10),
  reason: z.string().min(3).max(400),
});

const reqReviewSchema = z.object({
  action: z.literal('review'),
  requestId: z.string(),
  approve: z.boolean(),
});

export async function GET() {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah');
  if (!access.authorized || !session || !access.grant) {
    return NextResponse.json({ error: access.reason || 'Forbidden' }, { status: 403 });
  }

  const db = getDb();
  if (access.grant.projectRole === 'DONOR') {
    const donor = db.prepare('SELECT id FROM mahabah_donors WHERE user_id = ?').get(session.userId) as { id: string } | undefined;
    const rows = db
      .prepare('SELECT * FROM mahabah_commitment_requests WHERE donor_id = ? ORDER BY created_at_utc DESC')
      .all(donor?.id || '__none__');
    return NextResponse.json({ requests: rows });
  }

  const rows = db
    .prepare(`
      SELECT cr.*, d.name as donor_name, d.donor_code
      FROM mahabah_commitment_requests cr
      JOIN mahabah_donors d ON d.id = cr.donor_id
      ORDER BY cr.created_at_utc DESC
      LIMIT 50
    `)
    .all();
  return NextResponse.json({ requests: rows });
}

export async function POST(req: Request) {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah');
  if (!access.authorized || !session || !access.grant) {
    return NextResponse.json({ error: access.reason || 'Forbidden' }, { status: 403 });
  }
  const csrf = await verifyCsrfRequest(session);
  if (!csrf.ok) return NextResponse.json({ error: csrf.error }, { status: 403 });

  const body = await req.json().catch(() => null);
  const db = getDb();

  if (body?.action === 'request') {
    const parsed = reqCreateSchema.safeParse(body);
    if (!parsed.success) return NextResponse.json({ error: 'Invalid request payload' }, { status: 400 });

    const donor = db.prepare('SELECT id FROM mahabah_donors WHERE user_id = ?').get(session.userId) as { id: string } | undefined;
    if (!donor) return NextResponse.json({ error: 'Donor profile not found for this account.' }, { status: 404 });

    const ay = db.prepare('SELECT id FROM mahabah_academic_years WHERE is_active = 1 LIMIT 1').get() as { id: string };
    const currentCmt = db
      .prepare('SELECT monthly_amount_paise FROM mahabah_commitments WHERE donor_id = ? AND is_active = 1 ORDER BY created_at_utc DESC LIMIT 1')
      .get(donor.id) as { monthly_amount_paise: number } | undefined;

    const reqId = `cmtr-${crypto.randomUUID()}`;
    const now = nowUtcIso();
    const requestedPaise = Math.round(parsed.data.requestedAmountInr * 100);

    db.prepare(`
      INSERT INTO mahabah_commitment_requests (id, donor_id, academic_year_id, current_amount_paise, requested_amount_paise, effective_from_month, reason, status, created_at_utc)
      VALUES (?, ?, ?, ?, ?, ?, ?, 'PENDING', ?)
    `).run(reqId, donor.id, ay.id, currentCmt?.monthly_amount_paise || 0, requestedPaise, parsed.data.effectiveFromMonth, parsed.data.reason, now);

    recordAuditLog(db, {
      userId: session.userId,
      projectSlug: 'al-mahabah',
      actorRole: 'DONOR',
      action: 'COMMITMENT_CHANGE_REQUESTED',
      entityType: 'mahabah_commitment_request',
      entityId: reqId,
      newValue: { requestedPaise, effectiveFromMonth: parsed.data.effectiveFromMonth },
    });

    return NextResponse.json({ success: true, requestId: reqId }, { status: 201 });
  }

  if (access.grant.projectRole !== 'PROJECT_ADMIN' && session.globalRole !== 'SUPER_ADMIN') {
    return NextResponse.json({ error: 'Only Admin can approve commitment changes.' }, { status: 403 });
  }

  const parsed = reqReviewSchema.safeParse(body);
  if (!parsed.success) return NextResponse.json({ error: 'Invalid review payload' }, { status: 400 });

  try {
    const out = withTransaction((txDb) => {
      const cr = txDb
        .prepare('SELECT * FROM mahabah_commitment_requests WHERE id = ?')
        .get(parsed.data.requestId) as Record<string, unknown> | undefined;
      if (!cr) throw new Error('Commitment request not found.');
      if (cr.status !== 'PENDING') throw new Error(`Request is already ${cr.status}.`);

      const now = nowUtcIso();
      const newStatus = parsed.data.approve ? 'APPROVED' : 'REJECTED';
      txDb
        .prepare('UPDATE mahabah_commitment_requests SET status = ?, reviewed_by_user_id = ?, reviewed_at_utc = ? WHERE id = ?')
        .run(newStatus, session.userId, now, String(cr.id));

      if (parsed.data.approve) {
        // Preserve previous commitment history! Deactivate old instead of deleting.
        txDb.prepare('UPDATE mahabah_commitments SET is_active = 0 WHERE donor_id = ? AND academic_year_id = ?').run(
          String(cr.donor_id),
          String(cr.academic_year_id)
        );
        txDb
          .prepare(`
            INSERT INTO mahabah_commitments (id, donor_id, academic_year_id, monthly_amount_paise, effective_from_month, is_active, created_at_utc)
            VALUES (?, ?, ?, ?, ?, 1, ?)
          `)
          .run(
            `cmt-${crypto.randomUUID()}`,
            String(cr.donor_id),
            String(cr.academic_year_id),
            Number(cr.requested_amount_paise),
            Number(cr.effective_from_month),
            now
          );

        // Update future unpaid dues from effective_from_month onwards cleanly (never alters already paid months!)
        txDb
          .prepare(`
            UPDATE mahabah_monthly_dues
            SET due_amount_paise = ?,
                balance_amount_paise = MAX(0, ? - paid_amount_paise),
                status = CASE WHEN paid_amount_paise >= ? THEN 'PAID' WHEN paid_amount_paise > 0 THEN 'PARTIAL' ELSE 'PENDING' END,
                updated_at_utc = ?
            WHERE donor_id = ? AND academic_year_id = ? AND month_index >= ? AND paid_amount_paise = 0
          `)
          .run(
            Number(cr.requested_amount_paise),
            Number(cr.requested_amount_paise),
            Number(cr.requested_amount_paise),
            now,
            String(cr.donor_id),
            String(cr.academic_year_id),
            Number(cr.effective_from_month)
          );
      }

      recordAuditLog(txDb, {
        userId: session.userId,
        projectSlug: 'al-mahabah',
        actorRole: access.grant?.projectRole,
        action: `COMMITMENT_CHANGE_${newStatus}`,
        entityType: 'mahabah_commitment_request',
        entityId: String(cr.id),
      });

      return { status: newStatus };
    });

    return NextResponse.json({ success: true, ...out });
  } catch (err: unknown) {
    return NextResponse.json({ error: err instanceof Error ? err.message : 'Review failed' }, { status: 400 });
  }
}
