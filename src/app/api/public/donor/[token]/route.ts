import { NextResponse } from 'next/server';
import { z } from 'zod';
import { ensurePlatformSeeded, getDb } from '@/lib/db';
import { verifyDonorPortalToken } from '@/lib/mahabah/donor-portal-token';
import { createCashfreeOrder } from '@/lib/payments/cashfree';
import { checkRateLimit } from '@/lib/security/rate-limit';

const paySchema = z.object({
  amountInr: z.number().min(1).max(1000000),
  monthlyDueId: z.string().optional(),
});

export async function GET(
  _req: Request,
  context: { params: Promise<{ token: string }> }
) {
  await ensurePlatformSeeded();
  const { token } = await context.params;
  const donorId = verifyDonorPortalToken(token);
  if (!donorId) {
    return NextResponse.json({ error: 'Invalid or expired donor portal link' }, { status: 404 });
  }

  const db = getDb();
  const donor = db
    .prepare(`
      SELECT d.id, d.donor_code, d.name, d.whatsapp, d.unallocated_credit_paise,
        COALESCE((SELECT monthly_amount_paise FROM mahabah_commitments mc WHERE mc.donor_id = d.id AND mc.is_active = 1 ORDER BY mc.created_at_utc DESC LIMIT 1), 0) as monthly_commitment_paise,
        COALESCE((SELECT SUM(balance_amount_paise) FROM mahabah_monthly_dues md WHERE md.donor_id = d.id), 0) as outstanding_dues_paise,
        COALESCE((SELECT SUM(total_amount_paise) FROM mahabah_payments mp WHERE mp.donor_id = d.id AND mp.status = 'COMPLETED'), 0) as total_paid_paise
      FROM mahabah_donors d
      WHERE d.id = ?
      LIMIT 1
    `)
    .get(donorId) as Record<string, unknown> | undefined;

  if (!donor) {
    return NextResponse.json({ error: 'Donor not found' }, { status: 404 });
  }

  const dues = db
    .prepare(`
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
    `)
    .all(donorId);

  return NextResponse.json({ donor, dues });
}

export async function POST(
  req: Request,
  context: { params: Promise<{ token: string }> }
) {
  await ensurePlatformSeeded();
  const { token } = await context.params;
  const donorId = verifyDonorPortalToken(token);
  if (!donorId) {
    return NextResponse.json({ error: 'Invalid or expired donor portal link' }, { status: 404 });
  }

  const rl = checkRateLimit(`public_donor_pay:${donorId}`, 10, 60_000);
  if (!rl.allowed) {
    return NextResponse.json({ error: 'Too many payment attempts. Please wait a minute.' }, { status: 429 });
  }

  const parsed = paySchema.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return NextResponse.json({ error: 'Invalid payment amount' }, { status: 400 });
  }

  const db = getDb();
  const donor = db
    .prepare('SELECT id, name, whatsapp, email FROM mahabah_donors WHERE id = ? LIMIT 1')
    .get(donorId) as { id: string; name: string; whatsapp: string; email: string | null } | undefined;

  if (!donor) {
    return NextResponse.json({ error: 'Donor not found' }, { status: 404 });
  }

  try {
    const amountPaise = Math.round(parsed.data.amountInr * 100);
    const result = await createCashfreeOrder({
      donorId: donor.id,
      amountPaise,
      allocationMode: parsed.data.monthlyDueId ? 'MANUAL' : 'FIFO',
      manualPlan: parsed.data.monthlyDueId
        ? [{ monthlyDueId: parsed.data.monthlyDueId, amountPaise }]
        : undefined,
      returnUrlBase: `${(process.env.NEXT_PUBLIC_APP_URL || 'https://app.ihyaussunna.in').replace(/\/+$/, '')}/donor/${token}`,
    });

    return NextResponse.json({
      ok: true,
      orderId: result.orderId,
      paymentSessionId: result.paymentSessionId,
      environment: result.environment,
      checkoutMode: result.checkoutMode,
    });
  } catch (err: unknown) {
    return NextResponse.json(
      { error: err instanceof Error ? err.message : 'Could not initialize Cashfree order' },
      { status: 502 }
    );
  }
}
