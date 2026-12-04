'use client';

import React, { useEffect, useState, Suspense } from 'react';
import Link from 'next/link';
import { useSearchParams } from 'next/navigation';
import { ShieldCheck, Search, CheckCircle2, AlertTriangle, ArrowLeft } from 'lucide-react';

function VerifyContent() {
  const sp = useSearchParams();
  const initialToken = sp.get('token') || '';
  const [query, setQuery] = useState(initialToken);
  const [result, setResult] = useState<Record<string, unknown> | null>(null);
  const [error, setError] = useState('');

  const handleLookup = async (val: string) => {
    const clean = val.trim();
    if (!clean) return;
    setError('');
    setResult(null);
    const res = await fetch(`/api/receipts/verify/${encodeURIComponent(clean)}`);
    const data = await res.json();
    if (!res.ok) {
      setError(data.error || 'Receipt could not be verified');
    } else {
      setResult(data);
    }
  };

  useEffect(() => {
    if (initialToken) {
      handleLookup(initialToken);
    }
  }, [initialToken]);

  return (
    <div className="mx-auto max-w-xl rounded-3xl border border-slate-200 bg-white p-8 shadow-sm">
      <Link href="/" className="inline-flex items-center gap-1 text-xs font-bold text-[#0B4C8C] hover:underline">
        <ArrowLeft className="h-3.5 w-3.5" /> Ihyaussunna Home
      </Link>
      <div className="mt-4 flex items-center gap-3">
        <ShieldCheck className="h-8 w-8 text-[#0B4C8C]" />
        <div>
          <h1 className="text-xl font-extrabold text-slate-900">Official Receipt Verification</h1>
          <p className="text-xs text-slate-500">AL MAHABAH • Ihyaussunna Cryptographic Voucher Lookup</p>
        </div>
      </div>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          handleLookup(query);
        }}
        className="mt-6 flex gap-2"
      >
        <input
          type="text"
          value={query}
          onChange={(e) => setQuery(e.target.value)}
          placeholder="Enter Receipt No (e.g. MHB-2026-1001) or token..."
          className="flex-1 rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm focus:border-[#0B4C8C] focus:outline-none"
        />
        <button
          type="submit"
          className="inline-flex items-center gap-1.5 rounded-xl bg-[#0B4C8C] px-4 py-2.5 text-xs font-bold text-white hover:bg-[#166EB4]"
        >
          <Search className="h-4 w-4" /> Verify
        </button>
      </form>

      {error && (
        <div className="mt-5 flex items-center gap-2 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs font-semibold text-rose-700">
          <AlertTriangle className="h-4 w-4" /> {error}
        </div>
      )}

      {result && (
        <div className="mt-6 space-y-2 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-5 text-xs">
          <div className="flex items-center gap-2 font-bold text-emerald-800">
            <CheckCircle2 className="h-4 w-4" />
            {result.valid ? 'AUTHENTIC VERIFIED RECEIPT' : `STATUS: ${String(result.status)}`}
          </div>
          <div className="grid grid-cols-2 gap-2 pt-2 text-slate-700">
            <span className="text-slate-500">Receipt Number:</span>
            <span className="font-mono font-bold">{String(result.receiptNumber)}</span>
            <span className="text-slate-500">Donor Name:</span>
            <span className="font-bold">{String(result.donorName)}</span>
            <span className="text-slate-500">Amount Received:</span>
            <span className="font-bold">₹{Number(result.amountInr).toFixed(2)}</span>
            <span className="text-slate-500">Payment Method:</span>
            <span>{String(result.method)}</span>
            <span className="text-slate-500">Issued (IST):</span>
            <span>{(result.issuedAtIst as { full: string })?.full}</span>
          </div>
        </div>
      )}
    </div>
  );
}

export default function VerifyReceiptPage() {
  return (
    <div className="min-h-screen bg-slate-50 px-4 py-14">
      <Suspense fallback={<div className="text-center text-sm text-slate-500">Loading verifier...</div>}>
        <VerifyContent />
      </Suspense>
    </div>
  );
}
