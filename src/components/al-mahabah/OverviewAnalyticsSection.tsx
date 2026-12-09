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
} from 'lucide-react';
import {
  ResponsiveContainer,
  BarChart,
  Bar,
  XAxis,
  YAxis,
  Tooltip,
  CartesianGrid,
} from 'recharts';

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
  const formatInr = (paise: number) =>
    (paise / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  return (
    <div className="space-y-6">
      {/* Executive Header */}
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <div className="mb-1.5 inline-flex items-center gap-1.5 rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1 text-[11px] font-bold text-[#0B4C8C]">
            <Sparkles className="h-3.5 w-3.5 text-amber-500" /> Real-Time Program Overview
          </div>
          <h2 className="text-2xl font-black tracking-tight text-slate-900">Executive Dashboard</h2>
          <p className="text-xs text-slate-500">Live metrics, verified receipts, cash custody separation, and program collection momentum.</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <button
            onClick={() => onNavigateTab('collect')}
            className="rounded-xl bg-[#0B4C8C] px-4 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#166EB4]"
          >
            + Record Entry
          </button>
          <button
            onClick={onExportSummary}
            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 shadow-sm hover:bg-slate-50"
          >
            <Download className="h-3.5 w-3.5 text-[#0B4C8C]" /> Export Summary
          </button>
        </div>
      </div>

      {/* 5 Legacy-Matching Executive KPI Cards */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
        <div className="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="mb-3 flex items-center justify-between">
            <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-emerald-500 to-sky-500 text-white shadow-sm">
              <IndianRupee className="h-5 w-5" />
            </div>
            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[10px] font-bold text-emerald-700">
              <span className="h-1.5 w-1.5 rounded-full bg-emerald-500" /> Live
            </span>
          </div>
          <p className="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 font-display">Total Collection</p>
          <h3 className="stat-number mt-1 text-2xl font-bold text-slate-900">₹ {formatInr(metrics.totalReceivedPaise || 0)}</h3>
        </div>

        <div className="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="mb-3 flex items-center justify-between">
            <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-600 to-purple-600 text-white shadow-sm">
              <Users className="h-5 w-5" />
            </div>
            <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-[10px] font-bold text-slate-600">Active</span>
          </div>
          <p className="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 font-display">Total Students</p>
          <h3 className="stat-number mt-1 text-2xl font-bold text-slate-900">{(metrics.totalStudents || 0).toLocaleString('en-IN')}</h3>
        </div>

        <div className="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="mb-3 flex items-center justify-between">
            <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-rose-500 to-amber-500 text-white shadow-sm">
              <HeartHandshake className="h-5 w-5" />
            </div>
            <span className="rounded-full bg-blue-50 px-2.5 py-0.5 text-[10px] font-bold text-[#0B4C8C]">Registered</span>
          </div>
          <p className="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 font-display">Total Donors</p>
          <h3 className="stat-number mt-1 text-2xl font-bold text-slate-900">{(metrics.totalDonors || 0).toLocaleString('en-IN')}</h3>
        </div>

        <div className="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="mb-3 flex items-center justify-between">
            <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-amber-500 to-orange-500 text-white shadow-sm">
              <Banknote className="h-5 w-5" />
            </div>
            <span className="rounded-full bg-amber-50 px-2.5 py-0.5 text-[10px] font-bold text-amber-700">Today</span>
          </div>
          <p className="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 font-display">Today&apos;s Entry</p>
          <h3 className="stat-number mt-1 text-2xl font-bold text-slate-900">₹ {formatInr(metrics.todayEntryPaise || 0)}</h3>
        </div>

        <div className="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="mb-3 flex items-center justify-between">
            <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-purple-600 to-indigo-700 text-white shadow-sm">
              <Award className="h-5 w-5" />
            </div>
            <span className="rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-[10px] font-bold text-amber-700">
              #1 Rank
            </span>
          </div>
          <p className="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 font-display">Top Class</p>
          <h3 className="stat-number mt-1 text-2xl font-bold text-slate-900">{topClassCode || '—'}</h3>
        </div>
      </div>

      {/* 3-Stage Cash Custody Separation Bar */}
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div className="flex items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50/70 p-4">
          <Wallet className="h-5 w-5 shrink-0 text-amber-700" />
          <div>
            <p className="text-[10px] font-bold uppercase text-amber-700">Stage 1: Receiver Cash-in-Hand</p>
            <p className="text-base font-extrabold text-amber-900">₹{((metrics.receiverCashInHandPaise || 0) / 100).toLocaleString('en-IN')}</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-2xl border border-blue-200 bg-blue-50/70 p-4">
          <ShieldCheck className="h-5 w-5 shrink-0 text-[#0B4C8C]" />
          <div>
            <p className="text-[10px] font-bold uppercase text-[#0B4C8C]">Stage 2: Class Leader Custody</p>
            <p className="text-base font-extrabold text-[#0B4C8C]">₹{((metrics.classLeaderCustodyPaise || 0) / 100).toLocaleString('en-IN')}</p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4">
          <Building2 className="h-5 w-5 shrink-0 text-emerald-700" />
          <div>
            <p className="text-[10px] font-bold uppercase text-emerald-700">Stage 3: Settled + Digital</p>
            <p className="text-base font-extrabold text-emerald-800">
              ₹{(((metrics.adminDepositedCashPaise || 0) + (metrics.digitalSettledPaise || 0)) / 100).toLocaleString('en-IN')}
            </p>
          </div>
        </div>
        <div className="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4">
          <Clock className="h-5 w-5 shrink-0 text-slate-600" />
          <div>
            <p className="text-[10px] font-bold uppercase text-slate-500">Outstanding Dues</p>
            <p className="text-base font-extrabold text-slate-900">₹{((metrics.outstandingDuesPaise || 0) / 100).toLocaleString('en-IN')}</p>
          </div>
        </div>
      </div>

      {/* 30-Day Daily Collection Chart + Recent Activity Log */}
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
        <div className="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-8">
          <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
            <div>
              <h3 className="text-base font-extrabold text-slate-900">Daily Collection Detailed View</h3>
              <p className="text-xs text-slate-500">30-day contribution inflows (Settled vs Pending Handover)</p>
            </div>
            <div className="flex items-center gap-4 text-xs font-semibold text-slate-600">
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
                <CartesianGrid strokeDasharray="3 3" stroke="#e2e8f0" vertical={false} />
                <XAxis dataKey="label" tick={{ fontSize: 10, fill: '#64748b' }} interval={4} />
                <YAxis tick={{ fontSize: 10, fill: '#64748b' }} tickFormatter={(v) => `₹${v}`} />
                <Tooltip
                  formatter={(val, name) => [`₹${Number(val || 0).toLocaleString('en-IN')}`, name === 'receivedInr' ? 'Received' : 'Pending']}
                  contentStyle={{ borderRadius: '12px', fontSize: '12px', border: '1px solid #e2e8f0' }}
                />
                <Bar dataKey="receivedInr" stackId="a" fill="#10b981" radius={[0, 0, 0, 0]} />
                <Bar dataKey="pendingInr" stackId="a" fill="#f59e0b" radius={[4, 4, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          </div>
        </div>

        <div className="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-4">
          <div className="mb-3 flex items-center justify-between">
            <h3 className="text-base font-extrabold text-slate-900">Recent Activity Log</h3>
            <button onClick={() => onNavigateTab('donations')} className="text-[11px] font-bold text-[#0B4C8C] hover:underline">
              View All →
            </button>
          </div>
          <div className="space-y-2.5 max-h-72 overflow-y-auto pr-1">
            {recentPayments.map((p) => (
              <div key={String(p.id)} className="rounded-2xl border border-slate-100 bg-slate-50 p-3 text-xs">
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <p className="font-extrabold text-slate-900">₹{(Number(p.total_amount_paise) / 100).toFixed(2)}</p>
                    <p className="text-[11px] font-semibold text-slate-700">From {String(p.donor_name)}</p>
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
