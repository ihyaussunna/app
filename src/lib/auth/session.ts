import crypto from 'node:crypto';
import { cookies, headers } from 'next/headers';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { sha256Hex } from '@/lib/security/rate-limit';
import { nowUtcIso } from '@/lib/time';

export const SESSION_COOKIE_NAME = 'ihya_session';
export const CSRF_COOKIE_NAME = 'ihya_csrf';
const SESSION_TTL_HOURS = 12;

export interface ProjectGrant {
  projectId: string;
  projectSlug: string;
  projectName: string;
  moduleStatus: string;
  projectRole: string;
  permissions: string[];
}

export interface AuthSession {
  sessionId: string;
  userId: string;
  name: string;
  username: string;
  email: string | null;
  globalRole: 'SUPER_ADMIN' | 'STAFF' | 'DONOR';
  mfaEnabled: boolean;
  mfaVerified: boolean;
  csrfSecret: string;
  projects: ProjectGrant[];
}

export interface CreateSessionOptions {
  userId: string;
  mfaVerified: boolean;
  ipAddress?: string | null;
  userAgent?: string | null;
}

export function createSessionRecord(options: CreateSessionOptions): {
  rawToken: string;
  csrfSecret: string;
  expiresAtUtc: string;
  sessionId: string;
} {
  const db = getDb();
  const rawToken = crypto.randomBytes(32).toString('hex');
  const tokenHash = sha256Hex(rawToken);
  const csrfSecret = crypto.randomBytes(24).toString('hex');
  const sessionId = `ses-${crypto.randomUUID()}`;
  const now = new Date();
  const expiresAtUtc = new Date(now.getTime() + SESSION_TTL_HOURS * 3600 * 1000).toISOString();

  db.prepare(`
    INSERT INTO sessions (id, token_hash, user_id, csrf_secret, mfa_verified, ip_address, user_agent, expires_at_utc, created_at_utc)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
  `).run(
    sessionId,
    tokenHash,
    options.userId,
    csrfSecret,
    options.mfaVerified ? 1 : 0,
    options.ipAddress ?? null,
    options.userAgent ?? null,
    expiresAtUtc,
    now.toISOString()
  );

  return { rawToken, csrfSecret, expiresAtUtc, sessionId };
}

export function resolveSessionByRawToken(rawToken: string | undefined | null): AuthSession | null {
  if (!rawToken) return null;
  const db = getDb();
  const tokenHash = sha256Hex(rawToken);
  const now = nowUtcIso();

  const row = db
    .prepare(`
      SELECT s.id as session_id, s.csrf_secret, s.mfa_verified, s.expires_at_utc, s.revoked_at_utc,
             u.id as user_id, u.name, u.username, u.email, u.global_role, u.mfa_enabled, u.is_active
      FROM sessions s
      JOIN users u ON u.id = s.user_id
      WHERE s.token_hash = ?
    `)
    .get(tokenHash) as Record<string, unknown> | undefined;

  if (!row) return null;
  if (row.revoked_at_utc || !row.is_active) return null;
  if (String(row.expires_at_utc) <= now) return null;

  const grantsRows = db
    .prepare(`
      SELECT p.id as project_id, p.slug as project_slug, p.name as project_name, p.module_status,
             upa.project_role, upa.permissions_json
      FROM user_project_access upa
      JOIN projects p ON p.id = upa.project_id
      WHERE upa.user_id = ? AND upa.is_active = 1
      ORDER BY p.display_order ASC
    `)
    .all(String(row.user_id)) as Record<string, unknown>[];

  const projects: ProjectGrant[] = grantsRows.map((g) => {
    let permissions: string[] = [];
    try {
      permissions = JSON.parse(String(g.permissions_json || '[]'));
    } catch {}
    return {
      projectId: String(g.project_id),
      projectSlug: String(g.project_slug),
      projectName: String(g.project_name),
      moduleStatus: String(g.module_status),
      projectRole: String(g.project_role),
      permissions,
    };
  });

  return {
    sessionId: String(row.session_id),
    userId: String(row.user_id),
    name: String(row.name),
    username: String(row.username),
    email: row.email ? String(row.email) : null,
    globalRole: String(row.global_role) as AuthSession['globalRole'],
    mfaEnabled: Boolean(row.mfa_enabled),
    mfaVerified: Boolean(row.mfa_verified),
    csrfSecret: String(row.csrf_secret),
    projects,
  };
}

export async function getServerSession(): Promise<AuthSession | null> {
  await ensurePlatformSeeded();
  const cookieStore = await cookies();
  const rawToken = cookieStore.get(SESSION_COOKIE_NAME)?.value;
  return resolveSessionByRawToken(rawToken);
}

export function revokeSessionById(sessionId: string): void {
  const db = getDb();
  db.prepare('UPDATE sessions SET revoked_at_utc = ? WHERE id = ?').run(nowUtcIso(), sessionId);
}

export function revokeAllUserSessions(userId: string): number {
  const db = getDb();
  const res = db
    .prepare('UPDATE sessions SET revoked_at_utc = ? WHERE user_id = ? AND revoked_at_utc IS NULL')
    .run(nowUtcIso(), userId);
  return Number(res.changes);
}

/**
 * Authorization verification helper:
 * Logging in NEVER grants cross-project access unless explicitly assigned in user_project_access!
 */
export function hasProjectAccess(
  session: AuthSession | null,
  projectSlug: string,
  allowedProjectRoles?: string[]
): { authorized: boolean; grant?: ProjectGrant; reason?: string } {
  if (!session) {
    return { authorized: false, reason: 'Authentication required' };
  }
  if (session.mfaEnabled && !session.mfaVerified) {
    return { authorized: false, reason: 'MFA verification required' };
  }
  const grant = session.projects.find((p) => p.projectSlug === projectSlug);
  if (!grant) {
    return { authorized: false, reason: `No access assigned for project: ${projectSlug}` };
  }
  if (allowedProjectRoles && allowedProjectRoles.length > 0 && !allowedProjectRoles.includes(grant.projectRole)) {
    return { authorized: false, reason: `Insufficient role (${grant.projectRole}) for project: ${projectSlug}` };
  }
  return { authorized: true, grant };
}

export async function verifyCsrfRequest(session: AuthSession | null): Promise<{ ok: boolean; error?: string }> {
  if (!session) return { ok: false, error: 'Unauthorized' };
  const hdrs = await headers();
  const csrfHeader = hdrs.get('x-csrf-token');
  const origin = hdrs.get('origin');
  const host = hdrs.get('host');

  if (origin && host) {
    try {
      const originHost = new URL(origin).host;
      if (originHost !== host) {
        return { ok: false, error: 'CSRF Origin mismatch' };
      }
    } catch {
      return { ok: false, error: 'Invalid Origin header' };
    }
  }

  if (!csrfHeader || csrfHeader.length !== session.csrfSecret.length) {
    return { ok: false, error: 'Missing or invalid CSRF token' };
  }
  const valid = crypto.timingSafeEqual(Buffer.from(csrfHeader), Buffer.from(session.csrfSecret));
  return valid ? { ok: true } : { ok: false, error: 'CSRF token mismatch' };
}

export async function getClientMetadata(): Promise<{ ipAddress: string; userAgent: string }> {
  const hdrs = await headers();
  const forwarded = hdrs.get('x-forwarded-for');
  const ipAddress = forwarded ? forwarded.split(',')[0].trim() : '127.0.0.1';
  const userAgent = hdrs.get('user-agent') || 'unknown';
  return { ipAddress, userAgent };
}
