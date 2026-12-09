import { NextResponse } from 'next/server';
import { z } from 'zod';
import { getServerSession, hasProjectAccess, verifyCsrfRequest, getClientMetadata } from '@/lib/auth/session';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { createCashfreeOrder } from '@/lib/payments/cashfree';
import { checkRateLimit } from '@/lib/security/rate-limit';

const createOrderSchema = z.object({
  donorId: z.string().optional(),
  amountInr: z.number().min(1).max(1000000),
  allocationMode: z.enum(['FIFO', 'MANUAL']).default('FIFO'),
  manualAllocations: z
    .array(z.object({ monthlyDueId: z.string(), amountInr: z.number().positive() }))
    .optional(),
});

export async function POST(req: Request) {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah');
  if (!access.authorized || !session || !access.grant) {
    return NextResponse.json({ error: access.reason || 'Forbidden' }, { status: 403 });
  }
  const csrf = await verifyCsrfRequest(session);
  if (!csrf.ok) return NextResponse.json({ error: csrf.error }, { status: 403 });

  const { ipAddress } = await getClientMetadata();
  const rl = checkRateLimit(`cf_order:${session.userId}:${ipAddress}`, 15, 60_000);
  if (!rl.allowed) {
    return NextResponse.json({ error: 'Too many order requests. Please wait before retrying.' }, { status: 429 });
  }

  const parsed = createOrderSchema.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return NextResponse.json({ error: 'Invalid order payload' }, { status: 400 });
  }

  const db = getDb();
  let donorId = parsed.data.donorId;
  if (access.grant.projectRole === 'DONOR') {
    const selfDonor = db.prepare('SELECT id FROM mahabah_donors WHERE user_id = ?').get(session.userId) as
      | { id: string }
      | undefined;
    if (!selfDonor) return NextResponse.json({ error: 'Donor profile missing' }, { status: 404 });
    donorId = selfDonor.id;
  }

  if (!donorId) {
    return NextResponse.json({ error: 'donorId is required' }, { status: 400 });
  }

  const baseUrl = process.env.NEXT_PUBLIC_APP_URL || 'http://localhost:3005';
  try {
    const order = await createCashfreeOrder({
      donorId,
      amountPaise: Math.round(parsed.data.amountInr * 100),
      allocationMode: parsed.data.allocationMode,
      manualPlan: parsed.data.manualAllocations?.map((m) => ({
        monthlyDueId: m.monthlyDueId,
        amountPaise: Math.round(m.amountInr * 100),
      })),
      returnUrlBase: `${baseUrl}/portal/al-mahabah`,
      actorUserId: session.userId,
    });
    return NextResponse.json({ success: true, order }, { status: 201 });
  } catch (err: unknown) {
    return NextResponse.json({ error: err instanceof Error ? err.message : 'Order creation failed' }, { status: 400 });
  }
}
