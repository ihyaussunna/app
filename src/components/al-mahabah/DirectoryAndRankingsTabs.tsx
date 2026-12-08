'use client';

import React, { useState } from 'react';
import {
  Search,
  Download,
  Award,
  Users,
  Receipt,
  MessageSquare,
  RotateCcw,
  Upload,
  Plus,
  CheckCircle2,
} from 'lucide-react';
import type { ReceiptPosterData } from '@/components/ReceiptPosterModal';

const MONTH_SHORT = ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar'];

function downloadCsv(filename: string, headers: string[], rows: Array<Array<string | number>>) {
  const escape = (v: string | number) => `"${String(v ?? '').replace(/"/g, '""')}"`;
  const csv = [headers.map(escape).join(','), ...rows.map((r) => r.map(escape).join(','))].join('\n');
  const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  a.click();
  URL.revokeObjectURL(url);
}

export function ClassRankingsTab({ classRankings }: { classRankings: Array<Record<string, unknown>> }) {
  const [search, setSearch] = useState('');
  const filtered = classRankings.filter((c) =>
    String(c.code || '').toLowerCase().includes(search.toLowerCase()) ||
    String(c.name || '').toLowerCase().includes(search.toLowerCase())
  );

  return (
    <div className="space-y-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-extrabold text-slate-900">Class Rankings &amp; Progress</h2>
          <p className="text-xs text-slate-500">Live rankings across all {classRankings.length} union classes by recorded &amp; settled totals.</p>
        </div>
        <div className="flex items-center gap-2">
          <div className="relative">
            <Search className="absolute left-3 top-2.5 h-3.5 w-3.5 text-slate-400" />
            <input
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Search class..."
              className="rounded-xl border border-slate-200 py-2 pl-8 pr-3 text-xs"
            />
          </div>
          <button
            onClick={() =>
              downloadCsv(
                'AL_MAHABAH_Class_Rankings.csv',
                ['Rank', 'Class', 'Students', 'Donors', 'Receipts', 'Recorded INR', 'Admin Deposited INR'],
                filtered.map((c, idx) => [
                  idx + 1,
                  String(c.code),
                  Number(c.student_count || 0),
                  Number(c.donor_count || 0),
                  Number(c.receipt_count || 0),
                  (Number(c.recorded_paise || 0) / 100).toFixed(2),
                  (Number(c.admin_deposited_paise || 0) / 100).toFixed(2),
                ])
              )
            }
            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
          >
            <Download className="h-3.5 w-3.5" /> Export CSV
          </button>
        </div>
      </div>

      <div className="overflow-x-auto">
        <table className="w-full text-left text-xs">
          <thead>
            <tr className="border-b border-slate-200 text-slate-500">
              <th className="py-2.5 px-2">Rank</th>
              <th className="py-2.5 px-2">Class</th>
              <th className="py-2.5 px-2">Students</th>
              <th className="py-2.5 px-2">Donors</th>
              <th className="py-2.5 px-2">Receipts</th>
              <th className="py-2.5 px-2">Recorded</th>
              <th className="py-2.5 px-2">Leader Verified</th>
              <th className="py-2.5 px-2">Deposited</th>
              <th className="py-2.5 px-2">Target %</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {filtered.map((c, idx) => {
              const recorded = Number(c.recorded_paise || 0);
              const target = Number(c.target_amount_paise || 25000000);
              const pct = target > 0 ? Math.min(100, (recorded / target) * 100) : 0;
              return (
                <tr key={String(c.id)} className="hover:bg-slate-50">
                  <td className="py-2.5 px-2 font-black text-[#0B4C8C]">#{idx + 1}</td>
                  <td className="py-2.5 px-2 font-bold">{String(c.code)}</td>
                  <td className="py-2.5 px-2">{Number(c.student_count || 0)}</td>
                  <td className="py-2.5 px-2">{Number(c.donor_count || 0)}</td>
                  <td className="py-2.5 px-2">{Number(c.receipt_count || 0)}</td>
                  <td className="py-2.5 px-2 font-bold">₹{(recorded / 100).toLocaleString('en-IN')}</td>
                  <td className="py-2.5 px-2 text-[#0B4C8C]">₹{(Number(c.leader_verified_paise || 0) / 100).toLocaleString('en-IN')}</td>
                  <td className="py-2.5 px-2 font-bold text-emerald-600">₹{(Number(c.admin_deposited_paise || 0) / 100).toLocaleString('en-IN')}</td>
                  <td className="py-2.5 px-2">
                    <div className="flex items-center gap-2">
                      <div className="h-2 w-20 overflow-hidden rounded-full bg-slate-100">
                        <div className="h-full bg-emerald-500" style={{ width: `${pct}%` }} />
                      </div>
                      <span className="text-[10px] font-bold">{pct.toFixed(1)}%</span>
                    </div>
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </div>
  );
}

export function ClassDashboardTab({
  classes,
  classRankings,
  students,
  payments,
}: {
  classes: Array<{ id: string; code: string; name: string }>;
  classRankings: Array<Record<string, unknown>>;
  students: Array<Record<string, unknown>>;
  payments: Array<Record<string, unknown>>;
}) {
  const [selectedCode, setSelectedCode] = useState(classes[0]?.code || 'THQ');
  const clsInfo = classRankings.find((c) => c.code === selectedCode) || {};
  const clsStudents = students.filter((s) => s.class_code === selectedCode);
  const clsPayments = payments.filter((p) => p.class_code === selectedCode);

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
        <div>
          <h2 className="text-lg font-extrabold text-slate-900">Class Dashboards</h2>
          <p className="text-xs text-slate-500">Inspect collection momentum, student campaigners, and receipts per class.</p>
        </div>
        <select
          value={selectedCode}
          onChange={(e) => setSelectedCode(e.target.value)}
          className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-bold text-[#0B4C8C]"
        >
          {classes.map((c) => (
            <option key={c.id} value={c.code}>
              Class {c.code}
            </option>
          ))}
        </select>
      </div>

      <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div className="rounded-2xl border border-slate-200 bg-white p-4">
          <span className="text-[10px] font-bold text-slate-400">CLASS RECORDED</span>
          <p className="mt-1 text-xl font-black text-slate-900">₹{(Number(clsInfo.recorded_paise || 0) / 100).toLocaleString('en-IN')}</p>
        </div>
        <div className="rounded-2xl border border-slate-200 bg-white p-4">
          <span className="text-[10px] font-bold text-slate-400">CLASS STUDENTS</span>
          <p className="mt-1 text-xl font-black text-[#0B4C8C]">{clsStudents.length}</p>
        </div>
        <div className="rounded-2xl border border-slate-200 bg-white p-4">
          <span className="text-[10px] font-bold text-slate-400">CLASS DONORS</span>
          <p className="mt-1 text-xl font-black text-emerald-700">{Number(clsInfo.donor_count || 0)}</p>
        </div>
        <div className="rounded-2xl border border-slate-200 bg-white p-4">
          <span className="text-[10px] font-bold text-slate-400">ADMIN DEPOSITED</span>
          <p className="mt-1 text-xl font-black text-emerald-600">₹{(Number(clsInfo.admin_deposited_paise || 0) / 100).toLocaleString('en-IN')}</p>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div className="rounded-3xl border border-slate-200 bg-white p-5">
          <h3 className="mb-3 text-sm font-extrabold">Campaigners in Class {selectedCode}</h3>
          <div className="space-y-2 max-h-80 overflow-y-auto text-xs">
            {clsStudents.slice(0, 50).map((s) => (
              <div key={String(s.id)} className="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 px-3 py-2">
                <div>
                  <span className="font-bold">{String(s.name)}</span>
                  <span className="ml-2 text-[10px] text-slate-400">
                    HN {String(s.hn_number)} • Reg {String(s.reg_number)}
                  </span>
                </div>
                <span className="font-bold text-[#0B4C8C]">₹{(Number(s.collected_paise || 0) / 100).toFixed(0)}</span>
              </div>
            ))}
            {clsStudents.length === 0 && <p className="text-slate-400">No students imported in {selectedCode} yet.</p>}
          </div>
        </div>

        <div className="rounded-3xl border border-slate-200 bg-white p-5">
          <h3 className="mb-3 text-sm font-extrabold">Recent Entries for Class {selectedCode}</h3>
          <div className="space-y-2 max-h-80 overflow-y-auto text-xs">
            {clsPayments.map((p) => (
              <div key={String(p.id)} className="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 px-3 py-2">
                <div>
                  <span className="font-mono font-bold">{String(p.receipt_number)}</span> • {String(p.donor_name)}
                  <span className="block text-[10px] text-slate-400">{(p.recordedAtIst as { full: string })?.full}</span>
                </div>
                <span className="font-extrabold">₹{(Number(p.total_amount_paise) / 100).toFixed(2)}</span>
              </div>
            ))}
            {clsPayments.length === 0 && <p className="text-slate-400">No receipts recorded for {selectedCode} yet.</p>}
          </div>
        </div>
      </div>
    </div>
  );
}

export function ClassCollectionsMatrixTab({
  classes,
  classMonthMatrix,
}: {
  classes: Array<{ id: string; code: string; name: string }>;
  classMonthMatrix: Array<{ class_id: string; class_code: string; month_index: number | null; due_paise: number; paid_paise: number; balance_paise: number }>;
}) {
  return (
    <div className="space-y-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
      <div>
        <h2 className="text-lg font-extrabold text-slate-900">Class Collections Fee Matrix (June–March)</h2>
        <p className="text-xs text-slate-500">Month-by-month verified collections aggregated across all 10 academic months per class.</p>
      </div>
      <div className="overflow-x-auto">
        <table className="w-full text-left text-[11px]">
          <thead>
            <tr className="border-b border-slate-200 text-slate-500">
              <th className="py-2 px-2">Class</th>
              {MONTH_SHORT.map((m) => (
                <th key={m} className="py-2 px-2 text-right">
                  {m}
                </th>
              ))}
              <th className="py-2 px-2 text-right font-extrabold text-slate-900">Total Paid</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {classes.map((cls) => {
              let rowTotal = 0;
              return (
                <tr key={cls.id} className="hover:bg-slate-50">
                  <td className="py-2.5 px-2 font-bold text-[#0B4C8C]">{cls.code}</td>
                  {MONTH_SHORT.map((_, idx) => {
                    const mIdx = idx + 1;
                    const cell = classMonthMatrix.find((r) => r.class_id === cls.id && r.month_index === mIdx);
                    const paid = Number(cell?.paid_paise || 0);
                    rowTotal += paid;
                    return (
                      <td key={mIdx} className="py-2.5 px-2 text-right">
                        {paid > 0 ? <span className="font-bold text-emerald-700">₹{(paid / 100).toFixed(0)}</span> : <span className="text-slate-300">—</span>}
                      </td>
                    );
                  })}
                  <td className="py-2.5 px-2 text-right font-black text-slate-900">₹{(rowTotal / 100).toLocaleString('en-IN')}</td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </div>
  );
}

export function AllDonationsTab({
  payments,
  classes,
  onViewReceipt,
  onReverse,
  onSendWhatsApp,
}: {
  payments: Array<Record<string, unknown>>;
  classes: Array<{ id: string; code: string; name: string }>;
  onViewReceipt: (r: ReceiptPosterData) => void;
  onReverse: (id: string) => void;
  onSendWhatsApp: (phone: string, donorId: string, paymentId: string) => void;
}) {
  const [search, setSearch] = useState('');
  const [classFilter, setClassFilter] = useState('ALL');
  const [methodFilter, setMethodFilter] = useState('ALL');

  const filtered = payments.filter((p) => {
    if (classFilter !== 'ALL' && p.class_code !== classFilter) return false;
    if (methodFilter !== 'ALL' && p.method !== methodFilter) return false;
    if (!search) return true;
    const q = search.toLowerCase();
    return (
      String(p.receipt_number || '').toLowerCase().includes(q) ||
      String(p.donor_name || '').toLowerCase().includes(q) ||
      String(p.donor_whatsapp || '').toLowerCase().includes(q)
    );
  });

  return (
    <div className="space-y-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-extrabold text-slate-900">All Donations &amp; Receipts</h2>
          <p className="text-xs text-slate-500">Immutable financial vouchers with instant 1080×1350 receipt posters &amp; WhatsApp dispatch.</p>
        </div>
        <button
          onClick={() =>
            downloadCsv(
              'AL_MAHABAH_Donations.csv',
              ['Receipt No', 'Donor', 'WhatsApp', 'Class', 'Amount INR', 'Method', 'Mode', 'Status', 'Recorded IST'],
              filtered.map((p) => [
                String(p.receipt_number),
                String(p.donor_name),
                String(p.donor_whatsapp || ''),
                String(p.class_code || ''),
                (Number(p.total_amount_paise) / 100).toFixed(2),
                String(p.method),
                String(p.allocation_mode),
                String(p.status),
                (p.recordedAtIst as { full: string })?.full || '',
              ])
            )
          }
          className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
        >
          <Download className="h-3.5 w-3.5" /> Export CSV
        </button>
      </div>

      <div className="grid grid-cols-1 gap-2 sm:grid-cols-3 text-xs">
        <div className="relative">
          <Search className="absolute left-3 top-2.5 h-3.5 w-3.5 text-slate-400" />
          <input
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search receipt, donor, phone..."
            className="w-full rounded-xl border border-slate-200 py-2 pl-8 pr-3"
          />
        </div>
        <select value={classFilter} onChange={(e) => setClassFilter(e.target.value)} className="rounded-xl border border-slate-200 px-3 py-2">
          <option value="ALL">All Classes</option>
          {classes.map((c) => (
            <option key={c.id} value={c.code}>
              Class {c.code}
            </option>
          ))}
        </select>
        <select value={methodFilter} onChange={(e) => setMethodFilter(e.target.value)} className="rounded-xl border border-slate-200 px-3 py-2">
          <option value="ALL">All Payment Methods</option>
          <option value="CASH">Cash</option>
          <option value="UPI">UPI</option>
          <option value="CASHFREE_ONLINE">Cashfree Online</option>
          <option value="BANK_TRANSFER">Bank Transfer</option>
        </select>
      </div>

      <div className="overflow-x-auto">
        <table className="w-full text-left text-xs">
          <thead>
            <tr className="border-b border-slate-200 text-slate-500">
              <th className="py-2.5 px-2">Receipt</th>
              <th className="py-2.5 px-2">Donor &amp; Phone</th>
              <th className="py-2.5 px-2">Class &amp; Months</th>
              <th className="py-2.5 px-2">Amount</th>
              <th className="py-2.5 px-2">Method / Status</th>
              <th className="py-2.5 px-2 text-right">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {filtered.map((p) => {
              const allocs = (p.allocations || []) as Array<{ month_name: string }>;
              const monthsStr = allocs.map((a) => a.month_name).join(', ') || 'Advance Credit';
              return (
                <tr key={String(p.id)} className="hover:bg-slate-50">
                  <td className="py-2.5 px-2 font-mono font-bold text-[#0B4C8C]">{String(p.receipt_number)}</td>
                  <td className="py-2.5 px-2">
                    <div className="font-bold">{String(p.donor_name)}</div>
                    <div className="text-[10px] text-slate-400">{String(p.donor_whatsapp || '')}</div>
                  </td>
                  <td className="py-2.5 px-2">
                    <span className="font-bold">{String(p.class_code || '-')}</span>
                    <span className="block text-[10px] text-slate-500">{monthsStr}</span>
                  </td>
                  <td className="py-2.5 px-2 font-extrabold">₹{(Number(p.total_amount_paise) / 100).toFixed(2)}</td>
                  <td className="py-2.5 px-2">
                    <span className="font-semibold">{String(p.method)}</span>
                    <span
                      className={`ml-1.5 rounded-full px-2 py-0.5 text-[10px] font-bold ${
                        p.status === 'REVERSED' ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700'
                      }`}
                    >
                      {String(p.status)}
                    </span>
                  </td>
                  <td className="py-2.5 px-2 text-right space-x-1">
                    <button
                      onClick={() =>
                        onViewReceipt({
                          receiptNumber: String(p.receipt_number),
                          donorName: String(p.donor_name),
                          amountInr: Number(p.total_amount_paise) / 100,
                          dateIst: (p.receivedAtIst as { date: string })?.date || '',
                          monthsLabel: monthsStr,
                          method: String(p.method),
                          verificationToken: p.verification_token ? String(p.verification_token) : null,
                        })
                      }
                      title="Receipt Poster"
                      className="inline-flex items-center gap-1 rounded-lg bg-[#0B4C8C] px-2 py-1 text-[10px] font-bold text-white"
                    >
                      <Receipt className="h-3 w-3" /> Poster
                    </button>
                    {p.donor_whatsapp ? (
                      <button
                        onClick={() => onSendWhatsApp(String(p.donor_whatsapp), String(p.donor_id), String(p.id))}
                        title="Send WhatsApp Receipt"
                        className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2 py-1 text-[10px] font-bold text-white"
                      >
                        <MessageSquare className="h-3 w-3" /> WA
                      </button>
                    ) : null}
                    {p.status === 'COMPLETED' && (
                      <button
                        onClick={() => onReverse(String(p.id))}
                        title="Reverse"
                        className="inline-flex items-center rounded-lg border border-rose-200 px-2 py-1 text-rose-600 hover:bg-rose-50"
                      >
                        <RotateCcw className="h-3 w-3" />
                      </button>
                    )}
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </div>
  );
}

export function StudentsDirectoryTab({
  students,
  classes,
  csrfToken,
  role,
  onRefresh,
  onToast,
}: {
  students: Array<Record<string, unknown>>;
  classes: Array<{ id: string; code: string; name: string }>;
  csrfToken: string;
  role: string;
  onRefresh: () => void;
  onToast: (msg: string) => void;
}) {
  const [search, setSearch] = useState('');
  const [classFilter, setClassFilter] = useState('ALL');
  const [importing, setImporting] = useState(false);

  const [name, setName] = useState('');
  const [classCode, setClassCode] = useState(classes[0]?.code || 'THQ');
  const [hn, setHn] = useState('');
  const [reg, setReg] = useState('');
  const [place, setPlace] = useState('');

  const filtered = students.filter((s) => {
    if (classFilter !== 'ALL' && s.class_code !== classFilter) return false;
    if (!search) return true;
    const q = search.toLowerCase();
    return (
      String(s.name || '').toLowerCase().includes(q) ||
      String(s.reg_number || '').toLowerCase().includes(q) ||
      String(s.hn_number || '').toLowerCase().includes(q) ||
      String(s.place || '').toLowerCase().includes(q)
    );
  });

  const handleImportRoster = async () => {
    setImporting(true);
    const res = await fetch('/api/al-mahabah/students', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({ action: 'import_roster' }),
    });
    const d = await res.json();
    setImporting(false);
    if (res.ok) {
      onToast(`Imported ${d.imported} student campaigners cleanly (${d.skipped} already present)!`);
      onRefresh();
    } else {
      onToast('Error: ' + (d.error || 'Import failed'));
    }
  };

  const handleCreateStudent = async (e: React.FormEvent) => {
    e.preventDefault();
    const res = await fetch('/api/al-mahabah/students', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({
        action: 'create',
        name,
        classCode,
        hnNumber: hn,
        regNumber: reg,
        place,
      }),
    });
    const d = await res.json();
    if (res.ok) {
      onToast(`Student ${d.student.name} (${d.student.username}) added!`);
      setName('');
      setHn('');
      setReg('');
      setPlace('');
      onRefresh();
    } else {
      onToast('Error: ' + (d.error || 'Failed to add student'));
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
        <div>
          <h2 className="text-lg font-extrabold text-slate-900">Students Directory ({students.length})</h2>
          <p className="text-xs text-slate-500">All union campaigners across 16 classes with HN &amp; Reg tracking.</p>
        </div>
        {['PROJECT_ADMIN', 'ACCOUNTANT'].includes(role) && (
          <button
            onClick={handleImportRoster}
            disabled={importing}
            className="inline-flex items-center gap-1.5 rounded-xl bg-[#0B4C8C] px-4 py-2.5 text-xs font-bold text-white hover:bg-[#166EB4] disabled:opacity-50"
          >
            <Upload className="h-3.5 w-3.5" />
            {importing ? 'Importing Roster...' : 'Import 1,250 Official Students (CSV)'}
          </button>
        )}
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
        {['PROJECT_ADMIN', 'ACCOUNTANT'].includes(role) && (
          <form onSubmit={handleCreateStudent} className="rounded-3xl border border-slate-200 bg-white p-5 space-y-3 text-xs lg:col-span-4 shadow-sm h-fit">
            <h3 className="flex items-center gap-1.5 text-sm font-extrabold">
              <Plus className="h-4 w-4 text-[#0B4C8C]" /> Add Student Campaigner
            </h3>
            <input required value={name} onChange={(e) => setName(e.target.value)} placeholder="Student Full Name" className="w-full rounded-xl border border-slate-200 px-3 py-2" />
            <select value={classCode} onChange={(e) => setClassCode(e.target.value)} className="w-full rounded-xl border border-slate-200 px-3 py-2">
              {classes.map((c) => (
                <option key={c.id} value={c.code}>
                  Class {c.code}
                </option>
              ))}
            </select>
            <div className="grid grid-cols-2 gap-2">
              <input required value={hn} onChange={(e) => setHn(e.target.value)} placeholder="HN No" className="w-full rounded-xl border border-slate-200 px-3 py-2" />
              <input required value={reg} onChange={(e) => setReg(e.target.value)} placeholder="Reg No" className="w-full rounded-xl border border-slate-200 px-3 py-2" />
            </div>
            <input value={place} onChange={(e) => setPlace(e.target.value)} placeholder="Place" className="w-full rounded-xl border border-slate-200 px-3 py-2" />
            <button type="submit" className="w-full rounded-xl bg-slate-900 py-2.5 font-bold text-white">
              Register Campaigner
            </button>
          </form>
        )}

        <div className={`rounded-3xl border border-slate-200 bg-white p-5 shadow-sm ${['PROJECT_ADMIN', 'ACCOUNTANT'].includes(role) ? 'lg:col-span-8' : 'lg:col-span-12'}`}>
          <div className="mb-3 flex flex-wrap gap-2 text-xs">
            <div className="relative flex-1 min-w-[180px]">
              <Search className="absolute left-3 top-2.5 h-3.5 w-3.5 text-slate-400" />
              <input
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Search student, HN, reg, place..."
                className="w-full rounded-xl border border-slate-200 py-2 pl-8 pr-3"
              />
            </div>
            <select value={classFilter} onChange={(e) => setClassFilter(e.target.value)} className="rounded-xl border border-slate-200 px-3 py-2">
              <option value="ALL">All Classes</option>
              {classes.map((c) => (
                <option key={c.id} value={c.code}>
                  {c.code}
                </option>
              ))}
            </select>
          </div>

          <div className="max-h-[540px] overflow-y-auto overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead>
                <tr className="border-b border-slate-200 text-slate-500">
                  <th className="py-2 px-2">Student</th>
                  <th className="py-2 px-2">Class / HN</th>
                  <th className="py-2 px-2">Reg No</th>
                  <th className="py-2 px-2">Donors</th>
                  <th className="py-2 px-2">Collected</th>
                  <th className="py-2 px-2">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {filtered.slice(0, 150).map((s) => (
                  <tr key={String(s.id)} className="hover:bg-slate-50">
                    <td className="py-2 px-2">
                      <div className="font-bold">{String(s.name)}</div>
                      <div className="text-[10px] text-slate-400">
                        {String(s.place || '')} • @{String(s.username)}
                      </div>
                    </td>
                    <td className="py-2 px-2 font-bold">
                      {String(s.class_code)} #{String(s.hn_number)}
                    </td>
                    <td className="py-2 px-2 font-mono">{String(s.reg_number)}</td>
                    <td className="py-2 px-2">{Number(s.donor_count || 0)}</td>
                    <td className="py-2 px-2 font-bold text-[#0B4C8C]">₹{(Number(s.collected_paise || 0) / 100).toLocaleString('en-IN')}</td>
                    <td className="py-2 px-2">
                      <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700">
                        <CheckCircle2 className="h-3 w-3" /> Active
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  );
}

export function StudentPerformanceTab({ receiverRankings }: { receiverRankings: Array<Record<string, unknown>> }) {
  const [classFilter, setClassFilter] = useState('ALL');
  const uniqueClasses = Array.from(new Set(receiverRankings.map((r) => String(r.class_code || ''))));
  const filtered = receiverRankings.filter((r) => classFilter === 'ALL' || r.class_code === classFilter);

  return (
    <div className="space-y-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="flex items-center gap-2 text-lg font-extrabold text-slate-900">
            <Award className="h-5 w-5 text-amber-500" /> Campaigner Performance Stats
          </h2>
          <p className="text-xs text-slate-500">Top student campaigners ranked by verified collection &amp; registered donors.</p>
        </div>
        <select value={classFilter} onChange={(e) => setClassFilter(e.target.value)} className="rounded-xl border border-slate-200 px-3 py-2 text-xs">
          <option value="ALL">All Classes</option>
          {uniqueClasses.map((code) => (
            <option key={code} value={code}>
              Class {code}
            </option>
          ))}
        </select>
      </div>
      <div className="overflow-x-auto">
        <table className="w-full text-left text-xs">
          <thead>
            <tr className="border-b border-slate-200 text-slate-500">
              <th className="py-2 px-2">Rank</th>
              <th className="py-2 px-2">Student Name</th>
              <th className="py-2 px-2">Class / HN</th>
              <th className="py-2 px-2">Donors</th>
              <th className="py-2 px-2">Receipts</th>
              <th className="py-2 px-2 text-right">Collected</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {filtered.map((r, idx) => (
              <tr key={String(r.id)} className="hover:bg-slate-50">
                <td className="py-2.5 px-2 font-black text-[#0B4C8C]">#{idx + 1}</td>
                <td className="py-2.5 px-2">
                  <div className="font-bold">{String(r.name)}</div>
                  <div className="text-[10px] text-slate-400">{String(r.place || '')}</div>
                </td>
                <td className="py-2.5 px-2 font-semibold">
                  {String(r.class_code)} • HN {String(r.hn_number)}
                </td>
                <td className="py-2.5 px-2">
                  <span className="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-[#0B4C8C]">
                    <Users className="h-3 w-3" /> {Number(r.donor_count || 0)}
                  </span>
                </td>
                <td className="py-2.5 px-2">{Number(r.receipt_count || 0)}</td>
                <td className="py-2.5 px-2 text-right font-black text-emerald-700">₹{(Number(r.recorded_paise || 0) / 100).toLocaleString('en-IN')}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
