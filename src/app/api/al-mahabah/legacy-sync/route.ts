import { NextResponse } from 'next/server';
import { z } from 'zod';
import { ensurePlatformSeeded } from '@/lib/db';
import { getServerSession, hasProjectAccess, verifyCsrfRequest } from '@/lib/auth/session';
import { purgeDemoData, syncFromLegacyMysql, testLegacyMysqlConnection } from '@/lib/mahabah/legacy-sync';

const postSchema = z.object({
  action: z.enum(['purge_demo', 'test_connection', 'sync_now']),
  host: z.string().optional(),
  port: z.number().int().optional(),
  user: z.string().optional(),
  password: z.string().optional(),
  database: z.string().optional(),
});

export async function GET() {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah', ['PROJECT_ADMIN']);
  if (!access.authorized || !session || session.globalRole !== 'SUPER_ADMIN') {
    return NextResponse.json({ error: 'Only Super Admin can inspect legacy MySQL sync status.' }, { status: 403 });
  }

  const status = await testLegacyMysqlConnection();
  return NextResponse.json(status);
}

export async function POST(req: Request) {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah', ['PROJECT_ADMIN']);
  if (!access.authorized || !session || session.globalRole !== 'SUPER_ADMIN') {
    return NextResponse.json({ error: 'Only Super Admin can execute database sync or demo reset.' }, { status: 403 });
  }
  const csrf = await verifyCsrfRequest(session);
  if (!csrf.ok) return NextResponse.json({ error: csrf.error }, { status: 403 });

  const parsed = postSchema.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return NextResponse.json({ error: 'Invalid sync action payload' }, { status: 400 });
  }

  try {
    if (parsed.data.action === 'purge_demo') {
      const res = await purgeDemoData(session.userId);
      return NextResponse.json({ success: true, purged: res });
    }

    const override = parsed.data.user
      ? {
          host: parsed.data.host,
          port: parsed.data.port,
          user: parsed.data.user,
          password: parsed.data.password,
          database: parsed.data.database,
        }
      : undefined;

    if (parsed.data.action === 'test_connection') {
      const res = await testLegacyMysqlConnection(override);
      return NextResponse.json(res, { status: res.connected ? 200 : 400 });
    }

    const out = await syncFromLegacyMysql(session.userId, override);
    return NextResponse.json({ success: true, synced: out });
  } catch (err) {
    return NextResponse.json(
      { error: err instanceof Error ? err.message : 'Legacy MySQL sync failed' },
      { status: 400 }
    );
  }
}
