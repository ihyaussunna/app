import { NextResponse } from 'next/server';
import { processCashfreeWebhook } from '@/lib/payments/cashfree';

/**
 * Cashfree PG Verified Webhook Endpoint
 * Strictly reads raw request body BEFORE JSON parsing to validate x-webhook-signature.
 */
export async function POST(req: Request) {
  const rawBody = await req.text();
  const timestamp = req.headers.get('x-webhook-timestamp');
  const signature = req.headers.get('x-webhook-signature');

  const result = await processCashfreeWebhook({
    rawBody,
    timestampHeader: timestamp,
    signatureHeader: signature,
  });

  if (!result.accepted) {
    return NextResponse.json({ error: result.error }, { status: result.status });
  }

  return NextResponse.json(result, { status: result.status });
}
