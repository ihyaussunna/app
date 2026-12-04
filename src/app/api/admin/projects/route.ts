import crypto from 'node:crypto';
import { NextResponse } from 'next/server';
import { z } from 'zod';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { getServerSession, verifyCsrfRequest } from '@/lib/auth/session';
import { recordAuditLog } from '@/lib/audit';
import { nowUtcIso } from '@/lib/time';

const createProjSchema = z.object({
  slug: z.string().regex(/^[a-z0-9-]+$/).min(2).max(50),
  name: z.string().min(2).max(100),
  tagline: z.string().min(2).max(200),
  descriptionEn: z.string().min(10).max(1000),
  descriptionMl: z.string().min(4).max(1000),
  moduleStatus: z.enum(['ACTIVE', 'AUDIT_PENDING', 'PLANNED']),
});

export async function POST(req: Request) {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  if (!session || session.globalRole !== 'SUPER_ADMIN') {
    return NextResponse.json({ error: 'Forbidden' }, { status: 403 });
  }
  const csrf = await verifyCsrfRequest(session);
  if (!csrf.ok) return NextResponse.json({ error: csrf.error }, { status: 403 });

  const parsed = createProjSchema.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return NextResponse.json({ error: 'Invalid project payload', details: parsed.error.flatten() }, { status: 400 });
  }

  // Policy enforcement: FesPro is permanently excluded from the Ihyaussunna platform
  const checkStr = `${parsed.data.slug} ${parsed.data.name}`.toLowerCase();
  if (checkStr.includes('fespro')) {
    return NextResponse.json(
      { error: 'Policy Violation: FesPro is an independent external project and cannot be added.' },
      { status: 400 }
    );
  }

  const db = getDb();
  const now = nowUtcIso();
  const id = `proj-${crypto.randomUUID()}`;
  const routePrefix = `/portal/${parsed.data.slug}`;

  try {
    db.prepare(`
      INSERT INTO projects (id, slug, name, tagline, description_en, description_ml, module_status, route_prefix, is_public_listed, display_order, created_at_utc, updated_at_utc)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 10, ?, ?)
    `).run(
      id,
      parsed.data.slug,
      parsed.data.name,
      parsed.data.tagline,
      parsed.data.descriptionEn,
      parsed.data.descriptionMl,
      parsed.data.moduleStatus,
      routePrefix,
      now,
      now
    );
  } catch {
    return NextResponse.json({ error: `Project slug '${parsed.data.slug}' already exists.` }, { status: 409 });
  }

  recordAuditLog(db, {
    userId: session.userId,
    actorRole: 'SUPER_ADMIN',
    action: 'PROJECT_REGISTERED',
    entityType: 'project',
    entityId: id,
    newValue: parsed.data,
  });

  return NextResponse.json({ id, slug: parsed.data.slug, routePrefix }, { status: 201 });
}
