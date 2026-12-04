import { NextResponse } from 'next/server';
import { getServerSession } from '@/lib/auth/session';

export async function GET() {
  const session = await getServerSession();
  if (!session) {
    return NextResponse.json({ authenticated: false }, { status: 401 });
  }
  return NextResponse.json({
    authenticated: true,
    user: {
      id: session.userId,
      name: session.name,
      username: session.username,
      email: session.email,
      globalRole: session.globalRole,
      mfaEnabled: session.mfaEnabled,
      mfaVerified: session.mfaVerified,
    },
    csrfToken: session.csrfSecret,
    projects: session.projects,
  });
}
