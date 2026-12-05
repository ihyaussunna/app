import Link from 'next/link';
import { getDb, ensurePlatformSeeded } from '@/lib/db';
import { notFound } from 'next/navigation';
import { ArrowLeft, ShieldCheck, Lock, Clock } from 'lucide-react';

export const dynamic = 'force-dynamic';

export default async function PublicProjectDetailPage({
  params,
}: {
  params: Promise<{ slug: string }>;
}) {
  await ensurePlatformSeeded();
  const { slug } = await params;
  const db = getDb();
  const project = db.prepare('SELECT * FROM projects WHERE slug = ? AND is_public_listed = 1').get(slug) as
    | Record<string, unknown>
    | undefined;

  if (!project) {
    notFound();
  }

  const isActive = project.module_status === 'ACTIVE';

  return (
    <div className="min-h-screen bg-slate-50 px-4 py-12">
      <div className="mx-auto max-w-3xl rounded-3xl border border-slate-200 bg-white p-8 shadow-sm">
        <Link href="/" className="inline-flex items-center gap-1.5 text-xs font-bold text-[#0B4C8C] hover:underline">
          <ArrowLeft className="h-3.5 w-3.5" /> Back to Ihyaussunna Home
        </Link>

        <div className="mt-6 flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-6">
          <div>
            <h1 className="text-3xl font-extrabold text-slate-900">{String(project.name)}</h1>
            <p className="mt-1 text-sm font-semibold text-[#166EB4]">{String(project.tagline)}</p>
          </div>
          <span
            className={`inline-flex items-center gap-1.5 rounded-full px-3.5 py-1 text-xs font-bold ${
              isActive ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'
            }`}
          >
            {isActive ? <ShieldCheck className="h-4 w-4" /> : <Clock className="h-4 w-4" />}
            {isActive ? 'ACTIVE OPERATIONAL MODULE' : 'FORMAL AUDIT PENDING'}
          </span>
        </div>

        <div className="mt-6 space-y-4 text-sm leading-relaxed text-slate-700">
          <p>{String(project.description_en)}</p>
          <p className="font-malayalam rounded-2xl bg-slate-50 p-4 text-xs text-slate-600">
            {String(project.description_ml)}
          </p>
        </div>

        <div className="mt-8 flex items-center justify-between rounded-2xl bg-blue-50/70 p-4">
          <p className="text-xs font-medium text-[#0B4C8C]">
            Authorized administrators, staff, or donors can sign in via Central SSO.
          </p>
          <Link
            href="/login"
            className="inline-flex items-center gap-1.5 rounded-xl bg-[#0B4C8C] px-4 py-2 text-xs font-bold text-white hover:bg-[#166EB4]"
          >
            <Lock className="h-3.5 w-3.5" /> Access Portal
          </Link>
        </div>
      </div>
    </div>
  );
}
