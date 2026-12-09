'use client';

import React, { useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { Eye, EyeOff, ArrowUpRight, AlertCircle, KeyRound } from 'lucide-react';
import { PublicComplianceFooter } from '@/components/PublicComplianceShell';

const PROJECT_HOME_LINKS = [
  {
    name: 'QUAF',
    subtitle: 'quaf.ihyaussunna.in',
    href: 'https://quaf.ihyaussunna.in/',
    logo: '/uploads/quaf_logo.png',
    accent: 'hover:border-amber-300/60',
  },
  {
    name: 'AL MAHABAH',
    subtitle: 'mahabha.ihyaussunna.in',
    href: 'https://mahabha.ihyaussunna.in/',
    logo: '/uploads/mahabba_logo.png',
    accent: 'hover:border-sky-300/60',
  },
  {
    name: 'Globeats',
    subtitle: 'globeats.ihyaussunna.in',
    href: 'https://globeats.ihyaussunna.in/',
    logo: '/uploads/globeats_logo.png',
    accent: 'hover:border-indigo-300/60',
  },
];

export default function PortalSplitEntry() {
  const router = useRouter();
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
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
      const raw = await res.text();
      let data: {
        mfaRequired?: boolean;
        error?: string;
        user?: { globalRole?: string };
        projects?: Array<{ slug: string }>;
      } = {};
      if (raw) {
        try {
          data = JSON.parse(raw);
        } catch {
          setError(
            res.status >= 500
              ? `Server is temporarily unavailable (HTTP ${res.status}). Please wait a few seconds and try again.`
              : `Unexpected server response (HTTP ${res.status}). Please refresh and try again.`
          );
          setLoading(false);
          return;
        }
      }

      if (res.status === 202 && data.mfaRequired) {
        setMfaRequired(true);
        setLoading(false);
        return;
      }

      if (!res.ok) {
        setError(data.error || 'Invalid username or password');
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
    } catch {
      setError('Unable to reach server. Please try again.');
      setLoading(false);
    }
  };

  return (
    <div className="min-h-screen bg-white text-slate-900 grid grid-cols-1 lg:grid-cols-2">
      {/* LEFT PANEL: CLEAN MINIMAL SSO LOGIN */}
      <div className="flex flex-col justify-center px-6 py-10 sm:px-12 lg:px-16 xl:px-24">
        <div className="mx-auto w-full max-w-[360px]">
          {/* Official Brand Header */}
          <div className="mb-8 flex items-center gap-3">
            <img
              src="/uploads/ihyaussunna_logo.png"
              alt="Ihyaussunna Logo"
              className="h-11 w-11 shrink-0 object-contain"
            />
            <div>
              <h1 className="font-heading text-lg font-extrabold tracking-tight text-[#1E3A8A] leading-none">
                IHYAUSSUNNA
              </h1>
              <p className="mt-1 text-[10px] font-bold tracking-[0.16em] text-slate-500 uppercase">
                MARKAZ STUDENTS&apos; UNION
              </p>
            </div>
          </div>

          <h2 className="font-heading text-2xl font-bold tracking-tight text-slate-900">
            Welcome back
          </h2>
          <p className="mt-1 text-xs text-slate-500">Sign in to your account</p>

          <form onSubmit={handleLogin} className="mt-6 space-y-4">
            <div>
              <label className="mb-1.5 block text-xs font-semibold text-slate-700">
                Username
              </label>
              <input
                type="text"
                required
                value={identifier}
                onChange={(e) => setIdentifier(e.target.value)}
                placeholder="Enter your username"
                className="w-full rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#0B5CA8] focus:outline-none focus:ring-2 focus:ring-[#0B5CA8]/15 transition"
              />
            </div>

            <div>
              <label className="mb-1.5 block text-xs font-semibold text-slate-700">
                Password
              </label>
              <div className="relative">
                <input
                  type={showPassword ? 'text' : 'password'}
                  required
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  placeholder="Enter your password"
                  className="w-full rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 pr-10 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#0B5CA8] focus:outline-none focus:ring-2 focus:ring-[#0B5CA8]/15 transition"
                />
                <button
                  type="button"
                  onClick={() => setShowPassword((prev) => !prev)}
                  aria-label="Toggle password visibility"
                  className="absolute inset-y-0 right-3 flex items-center text-slate-400 hover:text-slate-600"
                >
                  {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                </button>
              </div>
            </div>

            {mfaRequired && (
              <div className="rounded-xl border border-blue-200 bg-blue-50/70 p-3.5">
                <label className="mb-1 flex items-center gap-1.5 text-xs font-semibold text-[#1E3A8A]">
                  <KeyRound className="h-3.5 w-3.5" /> 2FA Authenticator Code
                </label>
                <input
                  type="text"
                  maxLength={6}
                  required
                  value={mfaCode}
                  onChange={(e) => setMfaCode(e.target.value)}
                  placeholder="6-digit code"
                  className="w-full rounded-lg border border-blue-200 bg-white px-3 py-2 font-mono text-sm tracking-widest focus:outline-none"
                />
              </div>
            )}

            {error && (
              <div className="flex items-center gap-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700">
                <AlertCircle className="h-4 w-4 shrink-0" />
                <span>{error}</span>
              </div>
            )}

            <button
              type="submit"
              disabled={loading}
              className="mt-1 w-full rounded-lg bg-[#0A6EB4] py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#1E3A8A] disabled:opacity-50"
            >
              {loading ? 'Signing in...' : mfaRequired ? 'Verify & Sign In' : 'Sign In'}
            </button>
          </form>

          <div className="mt-7 text-center text-[11px] text-slate-400 space-y-2">
            <p>Secure login • Ihyaussunna Portal</p>
            <p>
              Need help? Contact your administrator •{' '}
              <Link href="/verify" className="font-medium text-[#0A6EB4] hover:underline">
                Verify Receipt
              </Link>
            </p>
            <div className="pt-2 border-t border-slate-100">
              <PublicComplianceFooter compact />
            </div>
          </div>
        </div>
      </div>

      {/* RIGHT PANEL: VIBRANT BRAND CARD WITH QUAF / AL MAHABAH / GLOBEATS BUTTONS */}
      <div className="p-3 sm:p-5 lg:p-6 flex">
        <div className="relative flex w-full flex-col justify-between overflow-hidden rounded-[28px] bg-gradient-to-br from-[#1D2F83] via-[#0A6EB4] to-[#26A3DF] p-7 sm:p-10 text-white shadow-xl">
          {/* Subtle decorative rings inspired by reference screenshot */}
          <div className="pointer-events-none absolute -right-16 -top-16 h-64 w-64 rounded-full border-[22px] border-white/10" />
          <div className="pointer-events-none absolute -right-6 -top-6 h-36 w-36 rounded-full border-[14px] border-white/10" />
          <div className="pointer-events-none absolute -bottom-20 -left-16 h-64 w-64 rounded-full bg-white/5 blur-2xl" />

          {/* Top Brand Tag */}
          <div className="relative z-10 flex items-center justify-between">
            <span className="inline-flex items-center rounded-full border border-white/25 bg-white/10 px-3.5 py-1 text-[11px] font-semibold tracking-wide backdrop-blur-sm">
              MARKAZ STUDENTS&apos; UNION
            </span>
            <img
              src="/uploads/ihyaussunna_logo.png"
              alt="Ihyaussunna Mark"
              className="h-10 w-10 rounded-xl bg-white p-1.5 object-contain shadow-md"
            />
          </div>

          {/* Center Minimal Brand Display */}
          <div className="relative z-10 my-10 text-center space-y-3">
            <div className="mx-auto flex h-24 w-24 items-center justify-center rounded-3xl bg-white/95 p-3 shadow-2xl">
              <img
                src="/uploads/ihyaussunna_logo.png"
                alt="Ihyaussunna Emblem"
                className="h-full w-full object-contain"
              />
            </div>
            <h2 className="font-heading text-3xl sm:text-4xl font-extrabold tracking-tight text-white">
              IHYAUSSUNNA
            </h2>
            <p className="text-xs font-medium tracking-[0.2em] text-blue-100 uppercase">
              Digital Portals
            </p>
          </div>

          {/* Official Platform Homepage Buttons: QUAF, AL MAHABAH, Globeats */}
          <div className="relative z-10 space-y-2.5">
            <p className="text-center text-[11px] font-semibold uppercase tracking-widest text-blue-100/80 mb-3">
              Visit Official Websites
            </p>

            <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
              {PROJECT_HOME_LINKS.map((item) => (
                <a
                  key={item.name}
                  href={item.href}
                  target="_blank"
                  rel="noopener noreferrer"
                  className={`group flex items-center justify-between sm:flex-col sm:items-start gap-3 rounded-2xl border border-white/20 bg-white/15 p-3.5 backdrop-blur-md transition duration-200 hover:-translate-y-0.5 hover:bg-white hover:text-slate-900 ${item.accent}`}
                >
                  <div className="flex w-full items-center justify-between">
                    <div className="flex h-10 w-16 items-center justify-center rounded-xl bg-white px-2 py-1 shadow-sm">
                      <img
                        src={item.logo}
                        alt={item.name}
                        className="max-h-7 w-auto object-contain"
                      />
                    </div>
                    <ArrowUpRight className="h-4 w-4 text-white/75 transition group-hover:text-[#0A6EB4]" />
                  </div>

                  <div className="text-left">
                    <div className="font-heading text-sm font-bold leading-tight">
                      {item.name}
                    </div>
                    <div className="text-[10px] text-blue-100/85 group-hover:text-slate-500">
                      {item.subtitle}
                    </div>
                  </div>
                </a>
              ))}
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
