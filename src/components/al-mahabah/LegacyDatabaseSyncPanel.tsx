'use client';

import React, { useEffect, useState } from 'react';
import { Database, Trash2, RefreshCw, CheckCircle2, AlertTriangle, Server } from 'lucide-react';

interface Props {
  csrfToken: string;
  onRefresh: () => void;
  onToast: (msg: string) => void;
}

export default function LegacyDatabaseSyncPanel({ csrfToken, onRefresh, onToast }: Props) {
  const [status, setStatus] = useState<Record<string, unknown> | null>(null);
  const [busy, setBusy] = useState(false);

  const [host, setHost] = useState('localhost');
  const [database, setDatabase] = useState('u788415270_mahabha');
  const [user, setUser] = useState('');
  const [password, setPassword] = useState('');

  const checkStatus = async () => {
    const r = await fetch('/api/al-mahabah/legacy-sync');
    if (r.ok) {
      setStatus(await r.json());
    }
  };

  useEffect(() => {
    checkStatus();
  }, []);

  const handlePurgeDemo = async () => {
    if (!window.confirm('Remove demo donors (Muhammed Shafi / Farook) and ₹700 sample payment?')) return;
    setBusy(true);
    const r = await fetch('/api/al-mahabah/legacy-sync', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({ action: 'purge_demo' }),
    });
    const d = await r.json();
    setBusy(false);
    if (r.ok) {
      onToast(`Demo cleanup done: removed ${d.purged.removedPayments} payment(s) and ${d.purged.removedDonors} demo donor(s).`);
      onRefresh();
    } else {
      onToast('Error: ' + (d.error || 'Purge failed'));
    }
  };

  const handleTestOrSync = async (action: 'test_connection' | 'sync_now') => {
    setBusy(true);
    const payload: Record<string, unknown> = { action };
    if (user.trim() && password) {
      payload.host = host.trim() || 'localhost';
      payload.database = database.trim() || 'u788415270_mahabha';
      payload.user = user.trim();
      payload.password = password;
    }

    const r = await fetch('/api/al-mahabah/legacy-sync', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify(payload),
    });
    const d = await r.json();
    setBusy(false);

    if (action === 'test_connection') {
      setStatus(d);
      onToast(
        d.connected
          ? `Connected to ${d.database}: ${d.summary.donationsCount} donations (₹${Number(d.summary.totalCollectionInr).toLocaleString('en-IN')})`
          : `Connection failed: ${d.error}`
      );
    } else if (r.ok) {
      onToast(
        `Synced from Legacy MySQL: ${d.synced.receiversSynced} students, ${d.synced.donorsCreated} donors, ${d.synced.paymentsImported} donations!`
      );
      onRefresh();
    } else {
      onToast('Sync Error: ' + (d.error || 'Sync failed'));
    }
  };

  const summary = (status?.summary || {}) as Record<string, number>;

  return (
    <div className="space-y-6">
      {/* 1. Remove Demo Data Card */}
      <div className="flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-rose-200 bg-rose-50/60 p-6">
        <div>
          <h2 className="flex items-center gap-2 text-base font-extrabold text-rose-900">
            <Trash2 className="h-5 w-5 text-rose-600" /> Remove Demo Amounts &amp; Sample Data
          </h2>
          <p className="mt-1 text-xs text-rose-700">
            Clears the ₹700 sample payment (`PAY-2026-0001`), demo donors (`Muhammed Shafi`, `Farook`), and placeholder student/leader test rows without affecting Super Admin or your real synced records.
          </p>
        </div>
        <button
          onClick={handlePurgeDemo}
          disabled={busy}
          className="inline-flex items-center gap-2 rounded-xl bg-rose-600 px-4 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-rose-700 disabled:opacity-50"
        >
          <Trash2 className="h-3.5 w-3.5" /> Clean Demo Data (Reset to ₹0)
        </button>
      </div>

      {/* 2. Read-Only Live Legacy MySQL Connection Card */}
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
        <div className="rounded-3xl border border-slate-200 bg-white p-6 space-y-4 lg:col-span-6 shadow-sm">
          <div className="flex items-center justify-between">
            <h3 className="flex items-center gap-2 text-base font-extrabold text-slate-900">
              <Database className="h-5 w-5 text-[#0B4C8C]" /> Connect Live Mahabha MySQL (`u788415270_mahabha`)
            </h3>
            {status?.connected ? (
              <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-3 py-1 text-[11px] font-bold text-emerald-700">
                <CheckCircle2 className="h-3.5 w-3.5" /> Connected
              </span>
            ) : (
              <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-3 py-1 text-[11px] font-bold text-amber-700">
                <AlertTriangle className="h-3.5 w-3.5" /> Not Connected
              </span>
            )}
          </div>

          <p className="text-xs text-slate-500">
            Strictly <strong>read-only SELECT</strong> sync from your live <code>mahabha.ihyaussunna.in</code> database. Your existing PHP website and database stay 100% untouched. Leave fields blank if <code>LEGACY_DB_*</code> env vars are already set in Hostinger hPanel.
          </p>

          <div className="grid grid-cols-2 gap-3 text-xs">
            <input
              value={host}
              onChange={(e) => setHost(e.target.value)}
              placeholder="MySQL Host (localhost on Hostinger)"
              className="rounded-xl border border-slate-200 px-3 py-2"
            />
            <input
              value={database}
              onChange={(e) => setDatabase(e.target.value)}
              placeholder="Database (u788415270_mahabha)"
              className="rounded-xl border border-slate-200 px-3 py-2"
            />
            <input
              value={user}
              onChange={(e) => setUser(e.target.value)}
              placeholder="MySQL Username (optional if in env)"
              className="rounded-xl border border-slate-200 px-3 py-2"
            />
            <input
              type="password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              placeholder="MySQL Password (optional if in env)"
              className="rounded-xl border border-slate-200 px-3 py-2"
            />
          </div>

          <div className="flex flex-wrap gap-2.5">
            <button
              onClick={() => handleTestOrSync('test_connection')}
              disabled={busy}
              className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-50"
            >
              <Server className="h-3.5 w-3.5 text-[#0B4C8C]" /> Test Connection
            </button>
            <button
              onClick={() => handleTestOrSync('sync_now')}
              disabled={busy}
              className="inline-flex items-center gap-1.5 rounded-xl bg-[#0B4C8C] px-5 py-2.5 text-xs font-bold text-white hover:bg-[#166EB4] disabled:opacity-50"
            >
              <RefreshCw className="h-3.5 w-3.5" /> Sync All Real Data Now
            </button>
          </div>
        </div>

        <div className="rounded-3xl border border-slate-200 bg-white p-6 space-y-4 lg:col-span-6 shadow-sm">
          <h3 className="text-base font-extrabold text-slate-900">Source Database Telemetry</h3>
          {status?.connected ? (
            <div className="grid grid-cols-2 gap-3 text-xs">
              <div className="rounded-2xl bg-slate-50 p-4 border border-slate-100">
                <span className="text-[10px] font-bold text-slate-400">SOURCE TOTAL COLLECTION</span>
                <p className="stat-number mt-1 text-xl font-bold text-emerald-700">
                  ₹ {Number(summary.totalCollectionInr || 0).toLocaleString('en-IN', { minimumFractionDigits: 2 })}
                </p>
              </div>
              <div className="rounded-2xl bg-slate-50 p-4 border border-slate-100">
                <span className="text-[10px] font-bold text-slate-400">SOURCE STUDENT CAMPAIGNERS</span>
                <p className="stat-number mt-1 text-xl font-bold text-[#0B4C8C]">
                  {Number(summary.receiversCount || 0).toLocaleString('en-IN')}
                </p>
              </div>
              <div className="rounded-2xl bg-slate-50 p-4 border border-slate-100">
                <span className="text-[10px] font-bold text-slate-400">SOURCE DONATIONS / ENTRIES</span>
                <p className="stat-number mt-1 text-xl font-bold text-slate-900">
                  {Number(summary.donationsCount || 0).toLocaleString('en-IN')}
                </p>
              </div>
              <div className="rounded-2xl bg-slate-50 p-4 border border-slate-100">
                <span className="text-[10px] font-bold text-slate-400">CLASS HANDOVERS</span>
                <p className="stat-number mt-1 text-xl font-bold text-slate-900">
                  {Number(summary.classHandoversCount || 0).toLocaleString('en-IN')}
                </p>
              </div>
            </div>
          ) : (
            <div className="rounded-2xl border border-slate-100 bg-slate-50 p-4 text-xs text-slate-600 space-y-2">
              <p className="font-bold text-slate-800">{String(status?.error || 'Add LEGACY_DB_USER & LEGACY_DB_PASSWORD in Hostinger Environment Variables to connect.')}</p>
              <p>On Hostinger hPanel for <code>app.ihyaussunna.in</code>, set:</p>
              <ul className="list-disc pl-4 font-mono text-[11px] text-slate-700 space-y-1">
                <li>LEGACY_DB_HOST=localhost</li>
                <li>LEGACY_DB_NAME=u788415270_mahabha</li>
                <li>LEGACY_DB_USER=u788415270_mahabhauser</li>
                <li>LEGACY_DB_PASSWORD=(your Hostinger MySQL password)</li>
                <li>SEED_DEMO_DATA=false</li>
              </ul>
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
