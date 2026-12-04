import { NextResponse } from 'next/server';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { getServerSession } from '@/lib/auth/session';
import { formatIST, nowUtcIso } from '@/lib/time';

export async function GET() {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  if (!session || session.globalRole !== 'SUPER_ADMIN') {
    return NextResponse.json({ error: 'Forbidden: Central Super Admin required' }, { status: 403 });
  }

  const db = getDb();
  const projects = db.prepare('SELECT * FROM projects ORDER BY display_order ASC').all();
  const userStats = db.prepare('SELECT COUNT(*) as total, SUM(CASE WHEN mfa_enabled=1 THEN 1 ELSE 0 END) as mfa_count FROM users').get() as Record<string, number>;
  const activeSessions = db
    .prepare('SELECT COUNT(*) as cnt FROM sessions WHERE revoked_at_utc IS NULL AND expires_at_utc > ?')
    .get(nowUtcIso()) as { cnt: number };

  const recentAudit = db
    .prepare(`
      SELECT a.id, a.project_slug, a.actor_role, a.action, a.entity_type, a.entity_id, a.remarks, a.created_at_utc, u.username
      FROM audit_logs a
      LEFT JOIN users u ON u.id = a.user_id
      ORDER BY a.created_at_utc DESC
      LIMIT 30
    `)
    .all()
    .map((r: Record<string, unknown>) => ({
      ...r,
      createdAtIst: formatIST(String(r.created_at_utc)).full,
    }));

  const mahabahTotals = db
    .prepare(`
      SELECT
        COALESCE(SUM(CASE WHEN status = 'COMPLETED' THEN total_amount_paise ELSE 0 END), 0) as total_received_paise,
        COUNT(*) as payment_count
      FROM mahabah_payments
    `)
    .get() as Record<string, number>;

  return NextResponse.json({
    projects,
    metrics: {
      totalUsers: userStats.total || 0,
      mfaProtectedUsers: userStats.mfa_count || 0,
      activeSessions: activeSessions.cnt || 0,
      mahabahTotalReceivedPaise: mahabahTotals.total_received_paise || 0,
      mahabahPaymentCount: mahabahTotals.payment_count || 0,
    },
    recentAudit,
  });
}
