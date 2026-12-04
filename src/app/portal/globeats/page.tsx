'use client';

import React, { useEffect, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { ShieldAlert, BookOpen, CheckSquare, ArrowLeft } from 'lucide-react';

export default function GlobeatsPortalPage() {
  const router = useRouter();
  const [data, setData] = useState<{
    project: Record<string, unknown>;
    assignedRole: string;
    auditChecklist: string[];
  } | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    fetch('/api/globeats')
      .then(async (res) => {
        if (res.status === 401) {
          router.push('/login');
          return;
        }
        const j = await res.json();
        if (!res.ok) setError(j.error || 'Access Denied');
        else setData(j);
      })
      .catch(() => setError('Failed to verify access'));
  }, []);

  if (error) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-slate-50 p-4">
        <div className="max-w-md rounded-3xl border border-rose-200 bg-white p-8 text-center">
          <ShieldAlert className="mx-auto h-10 w-10 text-rose-600" />
          <h1 className="mt-3 text-lg font-extrabold">403 Forbidden – Project Isolation</h1>
          <p className="mt-2 text-xs text-slate-600">{error}</p>
          <Link href="/portal" className="mt-4 inline-block rounded-xl bg-[#0B4C8C] px-4 py-2 text-xs font-bold text-white">
            Back to Central Portal
          </Link>
        </div>
      </div>
    );
  }

  if (!data) return <div className="p-8 text-center text-sm text-slate-500">Verifying Globeats access...</div>;

  return (
    <div className="min-h-screen bg-slate-50 p-6">
      <div className="mx-auto max-w-3xl rounded-3xl border border-slate-200 bg-white p-8 shadow-sm">
        <Link href="/portal" className="inline-flex items-center gap-1 text-xs font-bold text-[#0B4C8C] hover:underline">
          <ArrowLeft className="h-3.5 w-3.5" /> Back to Central Portal
        </Link>

        <div className="mt-4 flex items-center justify-between border-b border-slate-100 pb-4">
          <div className="flex items-center gap-3">
            <BookOpen className="h-7 w-7 text-indigo-600" />
            <div>
              <h1 className="text-xl font-extrabold">{String(data.project.name)} Editorial Module Shell</h1>
              <p className="text-xs text-slate-500">Assigned Role: {data.assignedRole}</p>
            </div>
          </div>
          <span className="rounded-full bg-amber-50 px-3 py-1 text-xs font-bold text-amber-700 border border-amber-200">
            AUDIT PENDING (PHASE 10)
          </span>
        </div>

        <p className="mt-4 text-xs leading-relaxed text-slate-600">
          Globeats publishing workflows and public magazine integration remain isolated and untouched until formal verification and editorial audit. No unverified features have been invented.
        </p>

        <div className="mt-6 space-y-2">
          <h2 className="text-xs font-extrabold uppercase text-slate-500">Mandatory Pre-Implementation Audit Steps</h2>
          {data.auditChecklist.map((item, i) => (
            <div key={i} className="flex items-center gap-2 rounded-xl bg-slate-50 p-3 text-xs font-medium text-slate-700">
              <CheckSquare className="h-4 w-4 text-indigo-600 shrink-0" />
              <span>{item}</span>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}
