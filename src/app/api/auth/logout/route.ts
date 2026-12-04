import { NextResponse } from 'next/server';
import { getDb } from '@/lib/db';
import { recordAuditLog } from '@/lib/audit';
import {
  getServerSession,
  revokeSessionById,
  revokeAllUserSessions,
  getClientMetadata,
  SESSION_COOKIE_NAME,
  CSRF_COOKIE_NAME,
} from '@/lib/auth/session';

export async function POST(req: Request) {
  const session = await getServerSession();
  const { ipAddress, userAgent } = await getClientMetadata();
  let allDevices = false;

  try {
    const body = (await req.json()) as { allDevices?: boolean };
    allDevices = Boolean(body?.allDevices);
  } catch {}

  if (session) {
    const db = getDb();
    if (allDevices) {
      const revokedCount = revokeAllUserSessions(session.userId);
      recordAuditLog(db, {
        userId: session.userId,
        action: 'LOGOUT_ALL_DEVICES',
        entityType: 'user',
        entityId: session.userId,
        remarks: `Revoked ${revokedCount} active sessions`,
        ipAddress,
        userAgent,
      });
    } else {
      revokeSessionById(session.sessionId);
      recordAuditLog(db, {
        userId: session.userId,
        action: 'LOGOUT',
        entityType: 'session',
        entityId: session.sessionId,
        ipAddress,
        userAgent,
      });
    }
  }

  const res = NextResponse.json({ loggedOut: true, allDevices });
  res.cookies.delete(SESSION_COOKIE_NAME);
  res.cookies.delete(CSRF_COOKIE_NAME);
  return res;
}
