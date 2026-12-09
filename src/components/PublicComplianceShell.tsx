import React from 'react';
import Link from 'next/link';
import { ArrowLeft, ShieldCheck } from 'lucide-react';
import { ThemeToggle } from '@/components/ThemeProvider';

export function PublicComplianceFooter({ compact = false }: { compact?: boolean }) {
  const links = [
    { href: '/about', label: 'About Us' },
    { href: '/privacy-policy', label: 'Privacy Policy' },
    { href: '/terms', label: 'Terms & Conditions' },
    { href: '/refund-policy', label: 'Refund & Cancellation Policy' },
    { href: '/contact', label: 'Contact Us' },
    { href: '/verify', label: 'Verify Receipt' },
  ];

  if (compact) {
    return (
      <div className="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-[11px] text-slate-500 dark:text-slate-400">
        {links.map((l) => (
          <Link key={l.href} href={l.href} className="hover:text-teal-700 hover:underline dark:hover:text-emerald-400">
            {l.label}
          </Link>
        ))}
      </div>
    );
  }

  return (
    <footer className="mt-16 border-t border-slate-200 bg-white py-8 text-xs text-slate-500 dark:border-slate-800 dark:bg-[#0B1324] dark:text-slate-400">
      <div className="mx-auto flex max-w-4xl flex-col items-center justify-between gap-4 px-4 sm:flex-row">
        <div>
          <p className="font-bold text-slate-800 dark:text-white">Ihyaussunna Markaz Students&apos; Union (IMSU)</p>
          <p className="text-[11px] text-slate-400">Official Central Digital Management &amp; AL MAHABAH Portal • INR (₹)</p>
        </div>
        <div className="flex flex-wrap justify-center gap-x-4 gap-y-1.5 font-medium">
          {links.map((l) => (
            <Link key={l.href} href={l.href} className="hover:text-teal-700 hover:underline dark:hover:text-emerald-400">
              {l.label}
            </Link>
          ))}
        </div>
      </div>
    </footer>
  );
}

export default function PublicComplianceShell({
  title,
  subtitle,
  children,
}: {
  title: string;
  subtitle: string;
  children: React.ReactNode;
}) {
  return (
    <div className="flex min-h-screen flex-col bg-[#F4F7FA] text-slate-900 dark:bg-[#080E1A] dark:text-slate-100">
      <header className="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-[#0B1324]">
        <div className="mx-auto flex max-w-4xl items-center justify-between px-4 py-4">
          <Link href="/" className="flex items-center gap-2.5">
            <img src="/uploads/ihyaussunna_logo.png" alt="IHYAUSSUNNA" className="h-9 w-9 rounded-xl bg-white p-1 object-contain" />
            <div>
              <span className="font-display block text-sm font-black tracking-tight text-teal-800 dark:text-emerald-400">IHYAUSSUNNA</span>
              <span className="block text-[10px] font-semibold tracking-wider text-slate-500 dark:text-slate-400">MARKAZ STUDENTS&apos; UNION</span>
            </div>
          </Link>
          <div className="flex items-center gap-3 text-xs font-bold">
            <ThemeToggle compact />
            <Link href="/verify" className="text-slate-600 hover:text-teal-700 dark:text-slate-300 dark:hover:text-emerald-400">
              Verify Receipt
            </Link>
            <Link
              href="/login"
              className="inline-flex items-center gap-1.5 rounded-xl bg-teal-700 px-3.5 py-2 text-white hover:bg-teal-600 dark:bg-emerald-600"
            >
              <ArrowLeft className="h-3.5 w-3.5" /> Portal Login
            </Link>
          </div>
        </div>
      </header>

      <main className="mx-auto w-full max-w-4xl flex-1 px-4 py-8 sm:py-12">
        <div className="rounded-3xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-[#10192D] sm:p-10">
          <div className="mb-6 border-b border-slate-100 pb-5 dark:border-slate-800">
            <span className="inline-flex items-center gap-1.5 rounded-full bg-teal-50 px-3 py-1 text-[11px] font-bold text-teal-800 dark:bg-emerald-500/15 dark:text-emerald-300">
              <ShieldCheck className="h-3.5 w-3.5" /> Official Institutional Governance
            </span>
            <h1 className="mt-3 text-2xl font-black text-slate-900 dark:text-white sm:text-3xl">{title}</h1>
            <p className="mt-1 text-xs text-slate-500 dark:text-slate-400 sm:text-sm">{subtitle}</p>
          </div>
          <div className="space-y-5 text-sm leading-relaxed text-slate-700 dark:text-slate-300">{children}</div>
        </div>
      </main>

      <PublicComplianceFooter />
    </div>
  );
}
