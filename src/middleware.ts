import { NextRequest, NextResponse } from 'next/server';

const BLOCKED_EXACT = new Set([
  '/.env',
  '/.env.local',
  '/.env.production',
  '/integrations.json',
  '/integrations.example.json',
  '/package.json',
  '/package-lock.json',
]);

export function middleware(req: NextRequest) {
  const { pathname } = req.nextUrl;
  const lower = pathname.toLowerCase();

  // Block direct static/hidden exposure of configuration, SQLite DBs, or dotfiles
  if (
    BLOCKED_EXACT.has(lower) ||
    lower.startsWith('/.git') ||
    lower.startsWith('/data/') ||
    lower.endsWith('.db') ||
    lower.endsWith('.db-wal') ||
    lower.endsWith('.db-shm') ||
    lower.endsWith('.sql') ||
    lower.endsWith('.php')
  ) {
    return new NextResponse('Forbidden', { status: 403 });
  }

  // Edge session cookie guard for authenticated portal workspaces
  if (pathname === '/portal' || pathname.startsWith('/portal/')) {
    const sessionCookie = req.cookies.get('ihya_session')?.value;
    if (!sessionCookie || sessionCookie.length < 16) {
      const loginUrl = req.nextUrl.clone();
      loginUrl.pathname = '/login';
      loginUrl.searchParams.set('next', pathname);
      return NextResponse.redirect(loginUrl);
    }
  }

  return NextResponse.next();
}

export const config = {
  matcher: ['/((?!_next/static|_next/image|favicon.ico).*)'],
};
