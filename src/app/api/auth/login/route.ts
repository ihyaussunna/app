import { NextResponse } from 'next/server';
import { z } from 'zod';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { verifyPasswordArgon2id } from '@/lib/security/password';
import { decryptSecret, verifyTotpCode } from '@/lib/security/totp';
import { checkRateLimit } from '@/lib/security/rate-limit';
import { recordAuditLog } from '@/lib/audit';
import {
  createSessionRecord,
  getClientMetadata,
  SESSION_COOKIE_NAME,
  CSRF_COOKIE_NAME,
} from '@/lib/auth/session';
import { nowUtcIso } from '@/lib/time';

const loginSchema = z.object({
  identifier: z.string().min(2).max(120),
  password: z.string().min(4).max(200),
  mfaCode: z.string().optional(),
});

export async function POST(req: Request) {
  await ensurePlatformSeeded();
  const { ipAddress, userAgent } = await getClientMetadata();

  let body: unknown;
  try {
    body = await req.json();
  } catch {
    return NextResponse.json({ error: 'Invalid JSON request body' }, { status: 400 });
  }

  const parsed = loginSchema.safeParse(body);
  if (!parsed.success) {
    return NextResponse.json({ error: 'Username/email and password are required.' }, { status: 400 });
  }

  const identifier = parsed.data.identifier.trim().toLowerCase();
  const rl = checkRateLimit(`login:${ipAddress}:${identifier}`, 12, 5 * 60_000);
  if (!rl.allowed) {
    return NextResponse.json(
      { error: `Too many login attempts. Retry in ${rl.retryAfterSeconds}s.` },
      { status: 429 }
    );
  }

  const db = getDb();
  const user = db
    .prepare(`
      SELECT id, name, username, email, password_hash, global_role, mfa_enabled, mfa_secret_enc,
             is_active, failed_login_attempts, locked_until_utc
      FROM users
      WHERE LOWER(username) = ? OR LOWER(email) = ?
      LIMIT 1
    `)
    .get(identifier, identifier) as Record<string, unknown> | undefined;

  const now = nowUtcIso();

  if (!user) {
    recordAuditLog(db, {
      action: 'LOGIN_FAILED_UNKNOWN_USER',
      entityType: 'user',
      entityId: identifier,
      remarks: 'Unknown identifier',
      ipAddress,
      userAgent,
    });
    return NextResponse.json({ error: 'Invalid credentials.' }, { status: 401 });
  }

  if (!user.is_active) {
    return NextResponse.json({ error: 'Account is disabled by Central Administration.' }, { status: 403 });
  }

  if (user.locked_until_utc && String(user.locked_until_utc) > now) {
    return NextResponse.json({ error: 'Account temporarily locked due to repeated failed logins.' }, { status: 423 });
  }

  const passwordValid = await verifyPasswordArgon2id(parsed.data.password, String(user.password_hash));
  if (!passwordValid) {
    const attempts = Number(user.failed_login_attempts || 0) + 1;
    const lockedUntil = attempts >= 5 ? new Date(Date.now() + 15 * 60_000).toISOString() : null;
    db.prepare('UPDATE users SET failed_login_attempts = ?, locked_until_utc = ?, updated_at_utc = ? WHERE id = ?').run(
      attempts,
      lockedUntil,
      now,
      String(user.id)
    );
    recordAuditLog(db, {
      userId: String(user.id),
      action: 'LOGIN_FAILED_BAD_PASSWORD',
      entityType: 'user',
      entityId: String(user.id),
      remarks: `Attempt ${attempts}`,
      ipAddress,
      userAgent,
    });
    return NextResponse.json({ error: 'Invalid credentials.' }, { status: 401 });
  }

  const mfaEnabled = Boolean(user.mfa_enabled);
  let mfaVerified = !mfaEnabled;

  if (mfaEnabled) {
    if (!parsed.data.mfaCode) {
      return NextResponse.json({ mfaRequired: true, message: 'Enter your 6-digit authenticator code.' }, { status: 202 });
    }
    const secretBase32 = decryptSecret(String(user.mfa_secret_enc || ''));
    if (!verifyTotpCode(secretBase32, parsed.data.mfaCode)) {
      recordAuditLog(db, {
        userId: String(user.id),
        action: 'LOGIN_FAILED_MFA',
        entityType: 'user',
        entityId: String(user.id),
        ipAddress,
        userAgent,
      });
      return NextResponse.json({ mfaRequired: true, error: 'Invalid MFA verification code.' }, { status: 401 });
    }
    mfaVerified = true;
  }

  db.prepare('UPDATE users SET failed_login_attempts = 0, locked_until_utc = NULL, last_login_utc = ?, updated_at_utc = ? WHERE id = ?').run(
    now,
    now,
    String(user.id)
  );

  const session = createSessionRecord({
    userId: String(user.id),
    mfaVerified,
    ipAddress,
    userAgent,
  });

  recordAuditLog(db, {
    userId: String(user.id),
    actorRole: String(user.global_role),
    action: 'LOGIN_SUCCESS',
    entityType: 'session',
    entityId: session.sessionId,
    ipAddress,
    userAgent,
  });

  const grants = db
    .prepare(`
      SELECT p.slug, p.name, p.module_status, upa.project_role
      FROM user_project_access upa
      JOIN projects p ON p.id = upa.project_id
      WHERE upa.user_id = ? AND upa.is_active = 1
      ORDER BY p.display_order ASC
    `)
    .all(String(user.id));

  const res = NextResponse.json({
    authenticated: true,
    user: {
      id: user.id,
      name: user.name,
      username: user.username,
      globalRole: user.global_role,
      mfaEnabled,
    },
    csrfToken: session.csrfSecret,
    projects: grants,
  });

  const isProd = process.env.NODE_ENV === 'production';
  res.cookies.set(SESSION_COOKIE_NAME, session.rawToken, {
    httpOnly: true,
    secure: isProd,
    sameSite: 'lax',
    path: '/',
    maxAge: 12 * 3600,
  });
  res.cookies.set(CSRF_COOKIE_NAME, session.csrfSecret, {
    httpOnly: false,
    secure: isProd,
    sameSite: 'lax',
    path: '/',
    maxAge: 12 * 3600,
  });

  return res;
}
