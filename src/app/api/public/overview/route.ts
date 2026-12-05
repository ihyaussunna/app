import { NextResponse } from 'next/server';
import { getDb, ensurePlatformSeeded } from '@/lib/db';

export const dynamic = 'force-dynamic';

export async function GET() {
  await ensurePlatformSeeded();
  const db = getDb();

  const projects = db
    .prepare(`
      SELECT id, slug, name, tagline, description_en, description_ml, module_status, route_prefix
      FROM projects
      WHERE is_public_listed = 1
      ORDER BY display_order ASC
    `)
    .all();

  const announcements = db
    .prepare(`
      SELECT id, project_slug, title_en, title_ml, summary_en, summary_ml, category, published_at_utc
      FROM public_announcements
      WHERE is_published = 1
      ORDER BY published_at_utc DESC
      LIMIT 10
    `)
    .all();

  return NextResponse.json({
    organization: {
      name: "Ihyaussunna Markaz Students' Union",
      platformName: 'IHYAUSSUNNA Central Platform',
      slogan: 'Connecting Hearts, Spreading Smiles',
    },
    projects,
    announcements,
  });
}
