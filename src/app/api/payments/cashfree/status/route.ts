import { NextResponse } from 'next/server';
import { getServerSession, hasProjectAccess } from '@/lib/auth/session';
import { verifyCashfreeOrderServerSide } from '@/lib/payments/cashfree';

export async function GET(req: Request) {
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah');
  if (!access.authorized) {
    return NextResponse.json({ error: access.reason || 'Forbidden' }, { status: 403 });
  }

  const { searchParams } = new URL(req.url);
  const orderId = searchParams.get('order_id');
  if (!orderId) {
    return NextResponse.json({ error: 'order_id query parameter required' }, { status: 400 });
  }

  try {
    const result = await verifyCashfreeOrderServerSide(orderId);
    return NextResponse.json(result);
  } catch (err: unknown) {
    return NextResponse.json({ error: err instanceof Error ? err.message : 'Verification failed' }, { status: 404 });
  }
}
