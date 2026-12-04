import { NextResponse } from 'next/server';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { getServerSession, hasProjectAccess } from '@/lib/auth/session';

export async function GET() {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'globeats');
  if (!access.authorized || !access.grant) {
    return NextResponse.json({ error: access.reason || 'Forbidden: Not assigned to Globeats' }, { status: 403 });
  }

  const db = getDb();
  const project = db.prepare('SELECT * FROM projects WHERE slug = ?').get('globeats');
  return NextResponse.json({
    project,
    assignedRole: access.grant.projectRole,
    auditChecklist: [
      'Audit existing Globeats live public website & CMS structure',
      'Document verified author/editorial publishing workflows without inventing assumptions',
      'Establish read-only or editorial bridge under Central Ihyaussunna SSO',
    ],
  });
}
