'use client';

import React, { useState } from 'react';
import { Send, RefreshCw, CheckCircle2, AlertTriangle, Settings, MessageSquare, Users } from 'lucide-react';

interface WaSettings {
  auto_send_on_payment: number;
  default_template: string;
  default_language: string;
  reminder_day_1: number;
  reminder_day_2: number;
}

interface Props {
  csrfToken: string;
  providerStatus: { configured?: boolean; displayPhoneNumber?: string | null; verifiedName?: string | null };
  settings: WaSettings | null;
  stats: Record<string, number>;
  logs: Array<Record<string, unknown>>;
  classes: Array<{ id: string; code: string; name: string }>;
  onRefresh: () => void;
  onToast: (msg: string) => void;
}

export default function WhatsAppAutomationPanel({
  csrfToken,
  providerStatus,
  settings,
  stats,
  logs,
  classes,
  onRefresh,
  onToast,
}: Props) {
  const [phone, setPhone] = useState('7012450418');
  const [templateName, setTemplateName] = useState(settings?.default_template || 'al_mahabah_awareness_ml');
  const [batchClassId, setBatchClassId] = useState('');
  const [batchTemplate, setBatchTemplate] = useState('al_mahabah_awareness_ml');
  const [busy, setBusy] = useState(false);

  const [autoSend, setAutoSend] = useState(Boolean(settings?.auto_send_on_payment ?? 1));
  const [reminderDay1, setReminderDay1] = useState(String(settings?.reminder_day_1 ?? 1));
  const [reminderDay2, setReminderDay2] = useState(String(settings?.reminder_day_2 ?? 10));

  const saveSettings = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true);
    const res = await fetch('/api/al-mahabah/whatsapp', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({
        autoSendOnPayment: autoSend,
        defaultTemplate: templateName,
        defaultLanguage: templateName === 'hello_world' ? 'en_US' : 'ml',
        reminderDay1: Number(reminderDay1) || 1,
        reminderDay2: Number(reminderDay2) || 10,
      }),
    });
    const d = await res.json();
    setBusy(false);
    if (res.ok) {
      onToast('WhatsApp Automation Rules Saved!');
      onRefresh();
    } else {
      onToast('Error: ' + (d.error || 'Could not update settings'));
    }
  };

  const sendSingle = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true);
    const res = await fetch('/api/al-mahabah/whatsapp', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({
        action: 'send_single',
        recipientPhone: phone,
        messageType: templateName === 'al_mahabah_awareness_ml' ? 'AWARENESS' : 'HELLO_TEST',
        templateName,
        languageCode: templateName === 'hello_world' ? 'en_US' : 'ml',
      }),
    });
    const d = await res.json();
    setBusy(false);
    if (res.ok) {
      onToast(d.sent ? `Accepted by Meta API (${d.wamid})` : `Status: ${d.status} ${d.error || ''}`);
      onRefresh();
    } else {
      onToast('Error: ' + (d.error || 'Send failed'));
    }
  };

  const sendBatchReminders = async () => {
    setBusy(true);
    const res = await fetch('/api/al-mahabah/whatsapp', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({
        action: 'send_due_reminders',
        classId: batchClassId || undefined,
        templateName: batchTemplate,
        languageCode: batchTemplate === 'hello_world' ? 'en_US' : 'ml',
        limit: 25,
      }),
    });
    const d = await res.json();
    setBusy(false);
    if (res.ok) {
      onToast(`Batch Reminders Dispatched: ${d.sentCount} accepted, ${d.failedCount} failed, ${d.skippedCount} skipped`);
      onRefresh();
    } else {
      onToast('Error: ' + (d.error || 'Batch send failed'));
    }
  };

  const retryFailed = async () => {
    setBusy(true);
    const res = await fetch('/api/al-mahabah/whatsapp', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({ action: 'retry_failed', limit: 15 }),
    });
    const d = await res.json();
    setBusy(false);
    if (res.ok) {
      onToast(`Retried ${d.retried} failed message(s); ${d.succeeded} accepted.`);
      onRefresh();
    } else {
      onToast('Error: ' + (d.error || 'Retry failed'));
    }
  };

  return (
    <div className="space-y-6">
      {/* Meta Gateway Status + Delivery Funnel */}
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
        <div className="flex items-center gap-3">
          <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-700">
            <MessageSquare className="h-5 w-5" />
          </div>
          <div>
            <h2 className="text-base font-extrabold text-slate-900">WhatsApp Cloud Automation Center</h2>
            <p className="text-xs text-slate-500">
              {providerStatus.configured ? (
                <>
                  Connected: <strong>{providerStatus.displayPhoneNumber || '+91 70251 68063'}</strong> (
                  {providerStatus.verifiedName || 'Ihyaussunna'}) • Meta Graph API v21.0
                </>
              ) : (
                'Server tokens not active — messages queue safely'
              )}
            </p>
          </div>
        </div>
        <div className="flex flex-wrap gap-2 text-xs font-bold">
          <span className="rounded-xl bg-slate-100 px-3 py-1.5 text-slate-700">Sent: {stats.sent || 0}</span>
          <span className="rounded-xl bg-emerald-50 px-3 py-1.5 text-emerald-700">Delivered: {stats.delivered || 0}</span>
          <span className="rounded-xl bg-blue-50 px-3 py-1.5 text-[#0B4C8C]">Read: {stats.read || 0}</span>
          <span className="rounded-xl bg-rose-50 px-3 py-1.5 text-rose-700">Failed: {stats.failed || 0}</span>
        </div>
      </div>

      {/* Important Meta Billing / Webhook Notice */}
      <div className="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50/70 p-4 text-xs text-amber-900">
        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
        <div>
          <strong>Meta Cloud API Delivery Note:</strong> Marketing templates (<code>al_mahabah_awareness_ml</code>) require a billing payment method in Meta Business Suite, or delivery drops asynchronously after API acceptance. Add Webhook URL{' '}
          <code>https://app.ihyaussunna.in/api/webhooks/whatsapp</code> in Meta Developer App to track live <code>DELIVERED</code> / <code>FAILED</code> statuses.
        </div>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
        {/* Column 1: Automation Rules & Batch Reminders & Single Dispatch */}
        <div className="space-y-6 lg:col-span-5">
          {/* Auto-Trigger Rules */}
          <form onSubmit={saveSettings} className="rounded-3xl border border-slate-200 bg-white p-5 space-y-3 text-xs shadow-sm">
            <h3 className="flex items-center gap-1.5 text-sm font-extrabold text-slate-900">
              <Settings className="h-4 w-4 text-[#0B4C8C]" /> Automation Rules
            </h3>
            <label className="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 p-3">
              <div>
                <span className="font-bold text-slate-800">Auto-Send on Payment Entry &amp; Cashfree</span>
                <span className="block text-[10px] text-slate-500">Automatically dispatches template upon verified payment</span>
              </div>
              <input
                type="checkbox"
                checked={autoSend}
                onChange={(e) => setAutoSend(e.target.checked)}
                className="h-4 w-4 accent-[#0B4C8C]"
              />
            </label>
            <div className="grid grid-cols-2 gap-2">
              <div>
                <label className="mb-1 block text-[10px] font-bold text-slate-500">Reminder Cycle Day 1</label>
                <input
                  type="number"
                  min={1}
                  max={28}
                  value={reminderDay1}
                  onChange={(e) => setReminderDay1(e.target.value)}
                  className="w-full rounded-xl border border-slate-200 px-3 py-2"
                />
              </div>
              <div>
                <label className="mb-1 block text-[10px] font-bold text-slate-500">Reminder Cycle Day 2</label>
                <input
                  type="number"
                  min={1}
                  max={28}
                  value={reminderDay2}
                  onChange={(e) => setReminderDay2(e.target.value)}
                  className="w-full rounded-xl border border-slate-200 px-3 py-2"
                />
              </div>
            </div>
            <button
              type="submit"
              disabled={busy}
              className="flex w-full items-center justify-center gap-1.5 rounded-xl bg-slate-900 py-2.5 font-bold text-white hover:bg-slate-800"
            >
              <CheckCircle2 className="h-3.5 w-3.5" /> Save Automation Rules
            </button>
          </form>

          {/* Batch Due Reminders */}
          <div className="rounded-3xl border border-slate-200 bg-white p-5 space-y-3 text-xs shadow-sm">
            <h3 className="flex items-center gap-1.5 text-sm font-extrabold text-slate-900">
              <Users className="h-4 w-4 text-[#0B4C8C]" /> Batch Monthly Due Reminders
            </h3>
            <p className="text-[11px] text-slate-500">Dispatches reminder templates to donors with unpaid June–March balances (max 25 per batch).</p>
            <select
              value={batchClassId}
              onChange={(e) => setBatchClassId(e.target.value)}
              className="w-full rounded-xl border border-slate-200 px-3 py-2"
            >
              <option value="">All Classes (Unpaid Donors)</option>
              {classes.map((c) => (
                <option key={c.id} value={c.id}>
                  Class {c.code}
                </option>
              ))}
            </select>
            <select
              value={batchTemplate}
              onChange={(e) => setBatchTemplate(e.target.value)}
              className="w-full rounded-xl border border-slate-200 px-3 py-2"
            >
              <option value="al_mahabah_awareness_ml">al_mahabah_awareness_ml (Malayalam)</option>
              <option value="hello_world">hello_world (English Utility Test)</option>
            </select>
            <button
              type="button"
              disabled={busy}
              onClick={sendBatchReminders}
              className="flex w-full items-center justify-center gap-1.5 rounded-xl bg-[#0B4C8C] py-2.5 font-bold text-white hover:bg-[#166EB4]"
            >
              <Send className="h-3.5 w-3.5" /> Dispatch Batch Due Reminders
            </button>
          </div>

          {/* Single Template Dispatch */}
          <form onSubmit={sendSingle} className="rounded-3xl border border-slate-200 bg-white p-5 space-y-3 text-xs shadow-sm">
            <h3 className="text-sm font-extrabold text-slate-900">Server-Side Single Dispatch</h3>
            <input
              required
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
              placeholder="Recipient Phone (+91...)"
              className="w-full rounded-xl border border-slate-200 px-3 py-2"
            />
            <select
              value={templateName}
              onChange={(e) => setTemplateName(e.target.value)}
              className="w-full rounded-xl border border-slate-200 px-3 py-2"
            >
              <option value="al_mahabah_awareness_ml">al_mahabah_awareness_ml (Malayalam)</option>
              <option value="hello_world">hello_world (English Utility Test)</option>
            </select>
            <button
              type="submit"
              disabled={busy}
              className="flex w-full items-center justify-center gap-1.5 rounded-xl bg-emerald-600 py-2.5 font-bold text-white hover:bg-emerald-700"
            >
              <Send className="h-3.5 w-3.5" /> Dispatch Verified Template
            </button>
          </form>
        </div>

        {/* Column 2: Audit Log */}
        <div className="rounded-3xl border border-slate-200 bg-white p-6 lg:col-span-7 shadow-sm">
          <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
            <div>
              <h3 className="text-sm font-extrabold text-slate-900">WhatsApp Dispatch Audit Log</h3>
              <span className="text-[11px] text-slate-500">SENT = Meta API Accepted • DELIVERED/FAILED updated via Webhook</span>
            </div>
            {(stats.failed || 0) > 0 && (
              <button
                onClick={retryFailed}
                disabled={busy}
                className="inline-flex items-center gap-1 rounded-xl border border-rose-200 bg-rose-50 px-3 py-1.5 text-[11px] font-bold text-rose-700 hover:bg-rose-100"
              >
                <RefreshCw className="h-3 w-3" /> Retry Failed
              </button>
            )}
          </div>
          <div className="space-y-2 text-xs max-h-[640px] overflow-y-auto pr-1">
            {logs.map((w) => {
              const statusStr = String(w.status || 'QUEUED');
              const badgeStyle =
                statusStr === 'DELIVERED' || statusStr === 'READ'
                  ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                  : statusStr === 'FAILED'
                    ? 'border-rose-200 bg-rose-50 text-rose-700'
                    : 'border-slate-200 bg-white text-slate-700';
              return (
                <div key={String(w.id)} className="flex items-start justify-between gap-3 rounded-xl border border-slate-100 bg-slate-50 p-3">
                  <div className="min-w-0">
                    <span className="font-bold">+{String(w.recipient_phone)}</span> •{' '}
                    <span className="font-mono text-[10px]">{String(w.template_name)}</span> •{' '}
                    <span className="text-[10px] text-slate-500">{String(w.message_type)}</span>
                    <span className="block text-[10px] text-slate-400">{(w.createdAtIst as { full: string })?.full}</span>
                    {w.error_message ? (
                      <span className="mt-1 block text-[11px] font-medium text-rose-600">{String(w.error_message)}</span>
                    ) : null}
                  </div>
                  <div className="flex shrink-0 items-center gap-2">
                    <a
                      href={`https://wa.me/${String(w.recipient_phone)}`}
                      target="_blank"
                      rel="noreferrer"
                      className="rounded-lg border border-emerald-200 bg-white px-2 py-0.5 text-[10px] font-bold text-emerald-700 hover:bg-emerald-50"
                    >
                      wa.me ↗
                    </a>
                    <span className={`rounded-full border px-2.5 py-0.5 text-[10px] font-bold ${badgeStyle}`}>{statusStr}</span>
                  </div>
                </div>
              );
            })}
            {logs.length === 0 && <p className="text-slate-400">No WhatsApp messages dispatched yet.</p>}
          </div>
        </div>
      </div>
    </div>
  );
}
