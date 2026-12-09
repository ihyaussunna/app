'use client';

import React from 'react';
import {
  IndianRupee,
  Users,
  HeartHandshake,
  Banknote,
  Award,
  Download,
  Sparkles,
  Wallet,
  ShieldCheck,
  Building2,
  Clock,
  ArrowRight,
} from 'lucide-react';
import { ResponsiveContainer, BarChart, Bar, XAxis, YAxis, Tooltip, CartesianGrid } from 'recharts';
import { useTheme } from '@/components/ThemeProvider';

export interface DailyChartPoint {
  date: string;
  label: string;
  receivedInr: number;
  pendingInr: number;
}

interface Props {
  metrics: Record<string, number>;
  topClassCode: string;
  dailyChart: DailyChartPoint[];
  recentPayments: Array<Record<string, unknown>>;
  onNavigateTab: (tab: string) => void;
  onExportSummary: () => void;
}

export default function OverviewAnalyticsSection({
  metrics,
  topClassCode,
  dailyChart,
  recentPayments,
  onNavigateTab,
  onExportSummary,
}: Props) {
  const { theme } = useTheme();
  const isDark = theme === 'dark';

  const formatInr = (paise: number) =>
    (paise / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  return (
    <div className="space-y-6">
      {/* Executive Header */}
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <div className="mb-1.5 inline-flex items-center gap-1.5 rounded-full border border-teal-200/80 bg-teal-50 px-3 py-1 text-[11px] font-bold text-teal-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300">
            <Sparkles className="h-3.5 w-3.5 text-amber-500" /> Real-Time Program Overview
          </div>
          <h2 className="text-2xl font-black tracking-tight text-slate-900 dark:text-white">Executive Dashboard</h2>
          <p className="text-xs text-slate-500 dark:text-slate-400">
            Live metrics, verified receipts, cash custody separation, and program collection momentum.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <button
            onClick={() => onNavigateTab('collect')}
            className="rounded-xl bg-teal-700 px-4 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-teal-600 dark:bg-emerald-600 dark:hover:bg-emerald-500"
          >
            + Record Entry
          </button>
          <button
            onClick={onExportSummary}
            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-slate-700 dark:bg-[#10192D] dark:text-slate-200 dark:hover:bg-slate-800"
          >
            <Download className="h-3.5 w-3.5 text-teal-700 dark:text-emerald-400" /> Export Summary
          </button>
        </div>
      </div>

      {/* 5 Executive KPI Cards — Emerald, Midnight Teal & Warm Amber Palette */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
        <div className="group rounded-3xl border border-slate-200/80 bg-white p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] transition duration-200 hover:-translate-y-0.5 hover:shadow-md dark:border-slate-800 dark:bg-[#10192D]">
          <div className="mb-3 flex items-center justify-between">
            <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-700 text-white shadow-sm">
              <IndianRupee className="h-5 w-5" />
            </div>
            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[10px] font-bold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
              <span className="h-1.5 w-1.5 rounded-full bg-emerald-500" /> Live
            </span>
          </div>
          <p className="font-display text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-400">Total Collection</p>
          <h3 className="stat-number mt-1 text-2xl font-bold text-slate-900 dark:text-white">
            ₹ {formatInr(metrics.totalReceivedPaise || 0)}
          </h3>
        </div>

        <div className="group rounded-3xl border border-slate-200/80 bg-white p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] transition duration-200 hover:-translate-y-0.5 hover:shadow-md dark:border-slate-800 dark:bg-[#10192D]">
          <div className="mb-3 flex items-center justify-between">
            <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-slate-700 to-slate-900 text-white shadow-sm dark:from-cyan-600 dark:to-teal-700">
              <Users className="h-5 w-5" />
            </div>
            <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-[10px] font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
              Active
            </span>
          </div>
          <p className="font-display text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-400">Total Students</p>
          <h3 className="stat-number mt-1 text-2xl font-bold text-slate-900 dark:text-white">
            {(metrics.totalStudents || 0).toLocaleString('en-IN')}
          </h3>
        </div>

        <div className="group rounded-3xl border border-slate-200/80 bg-white p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] transition duration-200 hover:-translate-y-0.5 hover:shadow-md dark:border-slate-800 dark:bg-[#10192D]">
          <div className="mb-3 flex items-center justify-between">
            <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-teal-600 to-cyan-700 text-white shadow-sm">
              <HeartHandshake className="h-5 w-5" />
            </div>
            <span className="rounded-full bg-teal-50 px-2.5 py-0.5 text-[10px] font-bold text-teal-800 dark:bg-teal-500/15 dark:text-teal-300">
              Registered
            </span>
          </div>
          <p className="font-display text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-400">Total Donors</p>
          <h3 className="stat-number mt-1 text-2xl font-bold text-slate-900 dark:text-white">
            {(metrics.totalDonors || 0).toLocaleString('en-IN')}
          </h3>
        </div>

        <div className="group rounded-3xl border border-slate-200/80 bg-white p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] transition duration-200 hover:-translate-y-0.5 hover:shadow-md dark:border-slate-800 dark:bg-[#10192D]">
          <div className="mb-3 flex items-center justify-between">
            <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 text-white shadow-sm">
              <Banknote className="h-5 w-5" />
            </div>
            <span className="rounded-full bg-amber-50 px-2.5 py-0.5 text-[10px] font-bold text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
              Today
            </span>
          </div>
          <p className="font-display text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-400">Today&apos;s Entry</p>
          <h3 className="stat-number mt-1 text-2xl font-bold text-slate-900 dark:text-white">
            ₹ {formatInr(metrics.todayEntryPaise || 0)}
          </h3>
        </div>

        <div className="group rounded-3xl border border-slate-200/80 bg-white p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] transition duration-200 hover:-translate-y-0.5 hover:shadow-md dark:border-slate-800 dark:bg-[#10192D]">
          <div className="mb-3 flex items-center justify-between">
            <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-amber-500 to-yellow-600 text-white shadow-sm">
              <Award className="h-5 w-5" />
            </div>
            <span className="rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-[10px] font-bold text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/15 dark:text-amber-300">
              #1 Rank
            </span>
          </div>
          <p className="font-display text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-400">Top Class</p>
          <h3 className="stat-number mt-1 text-2xl font-bold text-slate-900 dark:text-white">{topClassCode || '—'}</h3>
        </div>
      </div>

      {/* 3-Stage Cash Custody Separation Flow */}
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div className="flex items-center justify-between rounded-2xl border border-amber-200/80 bg-amber-50/70 p-4 dark:border-amber-500/25 dark:bg-amber-500/10">
          <div className="flex items-center gap-3">
            <Wallet className="h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" />
            <div>
              <p className="text-[10px] font-bold uppercase text-amber-700 dark:text-amber-300">Stage 1: Receiver Custody</p>
              <p className="stat-number text-base font-extrabold text-amber-950 dark:text-white">
                ₹{((metrics.receiverCashInHandPaise || 0) / 100).toLocaleString('en-IN')}
              </p>
            </div>
          </div>
          <ArrowRight className="hidden h-4 w-4 text-amber-400 lg:block" />
        </div>

        <div className="flex items-center justify-between rounded-2xl border border-teal-200/80 bg-teal-50/70 p-4 dark:border-teal-500/25 dark:bg-teal-500/10">
          <div className="flex items-center gap-3">
            <ShieldCheck className="h-5 w-5 shrink-0 text-teal-700 dark:text-teal-300" />
            <div>
              <p className="text-[10px] font-bold uppercase text-teal-800 dark:text-teal-300">Stage 2: Leader Custody</p>
              <p className="stat-number text-base font-extrabold text-teal-950 dark:text-white">
                ₹{((metrics.classLeaderCustodyPaise || 0) / 100).toLocaleString('en-IN')}
              </p>
            </div>
          </div>
          <ArrowRight className="hidden h-4 w-4 text-teal-400 lg:block" />
        </div>

        <div className="flex items-center gap-3 rounded-2xl border border-emerald-200/80 bg-emerald-50/70 p-4 dark:border-emerald-500/25 dark:bg-emerald-500/10">
          <Building2 className="h-5 w-5 shrink-0 text-emerald-700 dark:text-emerald-400" />
          <div>
            <p className="text-[10px] font-bold uppercase text-emerald-700 dark:text-emerald-300">Stage 3: Settled + Digital</p>
            <p className="stat-number text-base font-extrabold text-emerald-950 dark:text-white">
              ₹{(((metrics.adminDepositedCashPaise || 0) + (metrics.digitalSettledPaise || 0)) / 100).toLocaleString('en-IN')}
            </p>
          </div>
        </div>

        <div className="flex items-center gap-3 rounded-2xl border border-slate-200/80 bg-white p-4 dark:border-slate-800 dark:bg-[#10192D]">
          <Clock className="h-5 w-5 shrink-0 text-slate-600 dark:text-slate-400" />
          <div>
            <p className="text-[10px] font-bold uppercase text-slate-500 dark:text-slate-400">Outstanding Dues</p>
            <p className="stat-number text-base font-extrabold text-slate-900 dark:text-white">
              ₹{((metrics.outstandingDuesPaise || 0) / 100).toLocaleString('en-IN')}
            </p>
          </div>
        </div>
      </div>

      {/* 30-Day Daily Collection Chart + Recent Activity Log */}
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
        <div className="rounded-3xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-[#10192D] lg:col-span-8">
          <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
            <div>
              <h3 className="text-base font-extrabold text-slate-900 dark:text-white">Daily Collection Detailed View</h3>
              <p className="text-xs text-slate-500 dark:text-slate-400">30-day contribution inflows (Settled vs Pending Handover)</p>
            </div>
            <div className="flex items-center gap-4 text-xs font-semibold text-slate-600 dark:text-slate-300">
              <span className="inline-flex items-center gap-1.5">
                <span className="h-2.5 w-2.5 rounded-sm bg-emerald-500" /> Received
              </span>
              <span className="inline-flex items-center gap-1.5">
                <span className="h-2.5 w-2.5 rounded-sm bg-amber-500" /> Pending Handover
              </span>
            </div>
          </div>

          <div className="h-72 w-full">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={dailyChart} margin={{ top: 8, right: 8, left: -12, bottom: 0 }}>
                <CartesianGrid strokeDasharray="3 3" stroke={isDark ? '#1e293b' : '#e2e8f0'} vertical={false} />
                <XAxis dataKey="label" tick={{ fontSize: 10, fill: isDark ? '#94a3b8' : '#64748b' }} interval={4} />
                <YAxis tick={{ fontSize: 10, fill: isDark ? '#94a3b8' : '#64748b' }} tickFormatter={(v) => `₹${v}`} />
                <Tooltip
                  formatter={(val, name) => [
                    `₹${Number(val || 0).toLocaleString('en-IN')}`,
                    name === 'receivedInr' ? 'Received' : 'Pending',
                  ]}
                  contentStyle={{
                    borderRadius: '12px',
                    fontSize: '12px',
                    backgroundColor: isDark ? '#0f172a' : '#ffffff',
                    color: isDark ? '#f8fafc' : '#0f172a',
                    border: isDark ? '1px solid #334155' : '1px solid #e2e8f0',
                  }}
                />
                <Bar dataKey="receivedInr" stackId="a" fill="#10b981" radius={[0, 0, 0, 0]} />
                <Bar dataKey="pendingInr" stackId="a" fill="#f59e0b" radius={[4, 4, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          </div>
        </div>

        <div className="rounded-3xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-[#10192D] lg:col-span-4">
          <div className="mb-3 flex items-center justify-between">
            <h3 className="text-base font-extrabold text-slate-900 dark:text-white">Recent Activity Log</h3>
            <button onClick={() => onNavigateTab('donations')} className="text-[11px] font-bold text-teal-700 hover:underline dark:text-emerald-400">
              View All →
            </button>
          </div>
          <div className="max-h-72 space-y-2.5 overflow-y-auto pr-1">
            {recentPayments.map((p) => (
              <div
                key={String(p.id)}
                className="rounded-2xl border border-slate-100 bg-slate-50/80 p-3 text-xs dark:border-slate-800 dark:bg-slate-900/60"
              >
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <p className="stat-number font-bold text-emerald-700 dark:text-emerald-400">
                      ₹{(Number(p.total_amount_paise) / 100).toFixed(2)}
                    </p>
                    <p className="text-[11px] font-semibold text-slate-800 dark:text-slate-200">From {String(p.donor_name)}</p>
                    <p className="text-[10px] text-slate-400">
                      {p.receiver_name ? `Collected by ${String(p.receiver_name)}` : String(p.method)}
                      {p.class_code ? ` (${String(p.class_code)})` : ''}
                    </p>
                  </div>
                  <span className="shrink-0 text-right text-[10px] text-slate-400">
                    {(p.recordedAtIst as { date: string })?.date}
                    <br />
                    {(p.recordedAtIst as { time: string })?.time}
                  </span>
                </div>
              </div>
            ))}
            {recentPayments.length === 0 && <p className="text-xs text-slate-400">No contributions recorded yet.</p>}
          </div>
        </div>
      </div>
    </div>
  );
}
