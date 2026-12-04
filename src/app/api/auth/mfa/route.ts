import { NextResponse } from 'next/server';
import { z } from 'zod';
import { getDb } from '@/lib/db';
import { getServerSession, verifyCsrfRequest } from '@/lib/auth/session';
import { generateTotpSecret, encryptSecret, decryptSecret, verifyTotpCode } from '@/lib/security/totp';
import { recordAuditLog } from '@/lib/audit';
import { nowUtcIso } from '@/lib/time';

const mfaActionSchema = z.discriminatedUnion('action', [
  z.object({ action: z.literal('init') }),
  z.object({ action: z.literal('enable'), code: z.string().length(6) }),
  z.object({ action: z.literal('disable'), code: z.string().length(6) }),
]);

export async function POST(req: Request) {
  const session = await getServerSession();
  if (!session) {
    return NextResponse.json({ error: 'Unauthorized' }, { status: 401 });
  }
  const csrf = await verifyCsrfRequest(session);
  if (!csrf.ok) {
    return NextResponse.json({ error: csrf.error }, { status: 403 });
  }

  let body: unknown;
  try {
    body = await req.json();
  } catch {
    return NextResponse.json({ error: 'Invalid JSON' }, { status: 400 });
  }

  const parsed = mfaActionSchema.safeParse(body);
  if (!parsed.success) {
    return NextResponse.json({ error: 'Invalid MFA request' }, { status: 400 });
  }

  const db = getDb();
  const userRow = db
    .prepare('SELECT id, username, mfa_enabled, mfa_secret_enc FROM users WHERE id = ?')
    .get(session.userId) as { id: string; username: string; mfa_enabled: number; mfa_secret_enc: string | null };

  const now = nowUtcIso();

  if (parsed.data.action === 'init') {
    const secret = generateTotpSecret();
    db.prepare('UPDATE users SET mfa_secret_enc = ?, updated_at_utc = ? WHERE id = ?').run(
      encryptSecret(secret),
      now,
      session.userId
    );
    const otpauthUrl = `otpauth://totp/Ihyaussunna:${encodeURIComponent(userRow.username)}?secret=${secret}&issuer=IhyaussunnaCentral`;
    return NextResponse.json({ secretBase32: secret, otpauthUrl });
  }

  if (!userRow.mfa_secret_enc) {
    return NextResponse.json({ error: 'Initialize MFA secret first.' }, { status: 400 });
  }

  const secretBase32 = decryptSecret(userRow.mfa_secret_enc);
  if (!verifyTotpCode(secretBase32, parsed.data.code)) {
    return NextResponse.json({ error: 'Invalid 6-digit verification code.' }, { status: 400 });
  }

  const enableFlag = parsed.data.action === 'enable' ? 1 : 0;
  db.prepare('UPDATE users SET mfa_enabled = ?, updated_at_utc = ? WHERE id = ?').run(enableFlag, now, session.userId);

  recordAuditLog(db, {
    userId: session.userId,
    action: enableFlag ? 'MFA_ENABLED' : 'MFA_DISABLED',
    entityType: 'user',
    entityId: session.userId,
  });

  return NextResponse.json({ success: true, mfaEnabled: Boolean(enableFlag) });
}
