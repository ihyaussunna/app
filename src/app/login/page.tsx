'use client';

import React, { useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { Lock, Shield, ArrowLeft, KeyRound, AlertCircle } from 'lucide-react';

export default function CentralLoginPage() {
  const router = useRouter();
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [mfaCode, setMfaCode] = useState('');
  const [mfaRequired, setMfaRequired] = useState(false);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const handleLogin = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    setLoading(true);

    try {
      const res = await fetch('/api/auth/login', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          identifier,
          password,
          mfaCode: mfaRequired ? mfaCode : undefined,
        }),
      });
      const data = await res.json();

      if (res.status === 202 && data.mfaRequired) {
        setMfaRequired(true);
        setLoading(false);
        return;
      }

      if (!res.ok) {
        setError(data.error || 'Authentication failed');
        setLoading(false);
        return;
      }

      if (data.user?.globalRole === 'SUPER_ADMIN') {
        router.push('/portal');
      } else if (data.projects?.length === 1) {
        router.push(`/portal/${data.projects[0].slug}`);
      } else {
        router.push('/portal');
      }
    } catch (err) {
      setError('Network error communicating with authentication server.');
      setLoading(false);
    }
  };

  return (
    <div className="flex min-h-screen items-center justify-center bg-gradient-to-br from-slate-100 via-blue-50/40 to-slate-100 px-4 py-12">
      <div className="w-full max-w-md rounded-3xl border border-slate-200 bg-white p-8 shadow-xl">
        <Link href="/" className="inline-flex items-center gap-1 text-xs font-bold text-[#0B4C8C] hover:underline">
          <ArrowLeft className="h-3.5 w-3.5" /> Back to Public Website
        </Link>

        <div className="mt-5 flex items-center gap-3">
          <img
            src="/uploads/markaz_logo.png"
            alt="Markaz Logo"
            className="h-12 w-12 rounded-2xl border border-slate-100 p-1 shadow-sm"
          />
          <div>
            <h1 className="text-xl font-extrabold text-[#0B4C8C]">Ihyaussunna Central SSO</h1>
            <p className="text-xs text-slate-500">Single Sign-On for Authorized Staff & Donors</p>
          </div>
        </div>

        <form onSubmit={handleLogin} className="mt-6 space-y-4">
          <div>
            <label className="mb-1 block text-xs font-bold text-slate-700">Username or Email</label>
            <input
              type="text"
              required
              value={identifier}
              onChange={(e) => setIdentifier(e.target.value)}
              placeholder="e.g. superadmin, leader_thq, thq_1, donor_shafi"
              className="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm focus:border-[#0B4C8C] focus:outline-none"
            />
          </div>

          <div>
            <label className="mb-1 block text-xs font-bold text-slate-700">Password</label>
            <input
              type="password"
              required
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              placeholder="Enter your password"
              className="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm focus:border-[#0B4C8C] focus:outline-none"
            />
          </div>

          {mfaRequired && (
            <div className="rounded-2xl border border-blue-200 bg-blue-50/70 p-4">
              <label className="mb-1 flex items-center gap-1.5 text-xs font-bold text-[#0B4C8C]">
                <KeyRound className="h-3.5 w-3.5" /> Two-Factor Authenticator Code (TOTP)
              </label>
              <input
                type="text"
                maxLength={6}
                required
                value={mfaCode}
                onChange={(e) => setMfaCode(e.target.value)}
                placeholder="Enter 6-digit code"
                className="w-full rounded-xl border border-blue-300 bg-white px-3.5 py-2 font-mono text-sm tracking-widest focus:outline-none"
              />
            </div>
          )}

          {error && (
            <div className="flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700">
              <AlertCircle className="h-4 w-4 shrink-0" />
              <span>{error}</span>
            </div>
          )}

          <button
            type="submit"
            disabled={loading}
            className="flex w-full items-center justify-center gap-2 rounded-2xl bg-[#0B4C8C] py-3 text-sm font-bold text-white shadow-md transition hover:bg-[#166EB4] disabled:opacity-50"
          >
            <Lock className="h-4 w-4" />
            <span>{loading ? 'Verifying Credentials...' : mfaRequired ? 'Verify 2FA & Sign In' : 'Sign In Securely'}</span>
          </button>
        </form>

        <div className="mt-6 rounded-2xl border border-slate-100 bg-slate-50 p-4 text-[11px] text-slate-600">
          <p className="mb-1 flex items-center gap-1.5 font-bold text-slate-800">
            <Shield className="h-3.5 w-3.5 text-emerald-600" /> Access Boundary Notice
          </p>
          <p>
            Logging in authenticates your central identity. You can access ONLY the official Ihyaussunna projects explicitly assigned to your account.
          </p>
        </div>
      </div>
    </div>
  );
}
