import { NextResponse } from 'next/server';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { getServerSession, hasProjectAccess } from '@/lib/auth/session';

export async function GET() {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'quaf');
  if (!access.authorized || !access.grant) {
    return NextResponse.json({ error: access.reason || 'Forbidden: Not assigned to QUAF' }, { status: 403 });
  }

  const db = getDb();
  const project = db.prepare('SELECT * FROM projects WHERE slug = ?').get('quaf');
  return NextResponse.json({
    project,
    assignedRole: access.grant.projectRole,
    auditChecklist: [
      'Inspect existing QUAF codebase & route architecture',
      'Inspect existing QUAF production MySQL schema & table relationships',
      'Document competition, registration, scoring, and finance business rules',
      'Design staging migration & SSO integration without breaking live QUAF site',
    ],
  });
}
