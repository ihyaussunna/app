import crypto from 'node:crypto';
import { NextResponse } from 'next/server';
import { z } from 'zod';
import { getDb, ensurePlatformSeeded, withTransaction } from '@/lib/db';
import { getServerSession, verifyCsrfRequest } from '@/lib/auth/session';
import { hashPasswordArgon2id } from '@/lib/security/password';
import { recordAuditLog } from '@/lib/audit';
import { nowUtcIso } from '@/lib/time';

const createUserSchema = z.object({
  name: z.string().min(2).max(100),
  username: z.string().min(3).max(50).regex(/^[a-zA-Z0-9_.-]+$/),
  email: z.string().email().optional().or(z.literal('')),
  phone: z.string().max(20).optional(),
  password: z.string().min(6).max(128),
  globalRole: z.enum(['SUPER_ADMIN', 'STAFF', 'DONOR']),
  assignments: z
    .array(
      z.object({
        projectSlug: z.string(),
        projectRole: z.enum(['PROJECT_ADMIN', 'ACCOUNTANT', 'CLASS_LEADER', 'RECEIVER', 'EDITOR', 'VIEWER', 'DONOR']),
      })
    )
    .default([]),
});

export async function GET() {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  if (!session || session.globalRole !== 'SUPER_ADMIN') {
    return NextResponse.json({ error: 'Forbidden' }, { status: 403 });
  }

  const db = getDb();
  const users = db
    .prepare('SELECT id, name, username, email, phone, global_role, mfa_enabled, is_active, last_login_utc, created_at_utc FROM users ORDER BY created_at_utc ASC')
    .all() as Array<Record<string, unknown>>;

  const grants = db
    .prepare(`
      SELECT upa.user_id, p.slug as project_slug, p.name as project_name, upa.project_role
      FROM user_project_access upa
      JOIN projects p ON p.id = upa.project_id
      WHERE upa.is_active = 1
    `)
    .all() as Array<Record<string, unknown>>;

  const result = users.map((u) => ({
    ...u,
    assignments: grants.filter((g) => g.user_id === u.id),
  }));

  return NextResponse.json({ users: result });
}

export async function POST(req: Request) {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  if (!session || session.globalRole !== 'SUPER_ADMIN') {
    return NextResponse.json({ error: 'Forbidden' }, { status: 403 });
  }
  const csrf = await verifyCsrfRequest(session);
  if (!csrf.ok) return NextResponse.json({ error: csrf.error }, { status: 403 });

  const parsed = createUserSchema.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return NextResponse.json({ error: 'Invalid user details', details: parsed.error.flatten() }, { status: 400 });
  }

  const pwHash = await hashPasswordArgon2id(parsed.data.password);
  const now = nowUtcIso();
  const userId = `usr-${crypto.randomUUID()}`;

  try {
    withTransaction((db) => {
      db.prepare(`
        INSERT INTO users (id, name, username, email, phone, password_hash, global_role, mfa_enabled, is_active, created_at_utc, updated_at_utc)
        VALUES (?, ?, ?, ?, ?, ?, ?, 0, 1, ?, ?)
      `).run(
        userId,
        parsed.data.name,
        parsed.data.username.toLowerCase(),
        parsed.data.email ? parsed.data.email.toLowerCase() : null,
        parsed.data.phone ?? null,
        pwHash,
        parsed.data.globalRole,
        now,
        now
      );

      for (const a of parsed.data.assignments) {
        const proj = db.prepare('SELECT id FROM projects WHERE slug = ?').get(a.projectSlug) as { id: string } | undefined;
        if (!proj) throw new Error(`Unknown project slug: ${a.projectSlug}`);

        db.prepare(`
          INSERT INTO user_project_access (id, user_id, project_id, project_role, permissions_json, is_active, assigned_by, created_at_utc, updated_at_utc)
          VALUES (?, ?, ?, ?, '[]', 1, ?, ?, ?)
        `).run(`upa-${crypto.randomUUID()}`, userId, proj.id, a.projectRole, session.userId, now, now);
      }

      recordAuditLog(db, {
        userId: session.userId,
        actorRole: 'SUPER_ADMIN',
        action: 'USER_CREATED_AND_ASSIGNED',
        entityType: 'user',
        entityId: userId,
        newValue: { username: parsed.data.username, globalRole: parsed.data.globalRole, assignments: parsed.data.assignments },
      });
    });
  } catch (err: unknown) {
    const msg = err instanceof Error ? err.message : 'Database constraint violation';
    return NextResponse.json({ error: msg }, { status: 400 });
  }

  return NextResponse.json({ id: userId, username: parsed.data.username }, { status: 201 });
}
