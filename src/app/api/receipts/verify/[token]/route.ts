import { NextResponse } from 'next/server';
import { headers } from 'next/headers';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { checkRateLimit } from '@/lib/security/rate-limit';
import { formatIST } from '@/lib/time';

export async function GET(
  _req: Request,
  context: { params: Promise<{ token: string }> }
) {
  const hdrs = await headers();
  const ip = (hdrs.get('x-forwarded-for') || hdrs.get('x-real-ip') || 'unknown').split(',')[0].trim();
  const rl = checkRateLimit(`verify_receipt:${ip}`, 30, 60_000);
  if (!rl.allowed) {
    return NextResponse.json({ valid: false, error: 'Too many verification checks. Please retry shortly.' }, { status: 429 });
  }

  await ensurePlatformSeeded();
  const { token } = await context.params;
  const db = getDb();

  const row = db
    .prepare(`
      SELECT r.receipt_number, r.issued_at_utc, p.total_amount_paise, p.method, p.status,
             p.received_at_utc, p.allocation_mode, d.name as donor_name, d.donor_code
      FROM mahabah_receipts r
      JOIN mahabah_payments p ON p.id = r.payment_id
      JOIN mahabah_donors d ON d.id = p.donor_id
      WHERE r.verification_token = ? OR r.receipt_number = ?
      LIMIT 1
    `)
    .get(token, token) as Record<string, unknown> | undefined;

  if (!row) {
    return NextResponse.json({ valid: false, error: 'Receipt not found' }, { status: 404 });
  }

  return NextResponse.json({
    valid: row.status === 'COMPLETED',
    receiptNumber: row.receipt_number,
    status: row.status,
    donorCode: row.donor_code,
    donorName: row.donor_name,
    amountInr: Number(row.total_amount_paise) / 100,
    method: row.method,
    allocationMode: row.allocation_mode,
    receivedAtIst: formatIST(String(row.received_at_utc)),
    issuedAtIst: formatIST(String(row.issued_at_utc)),
  });
}
