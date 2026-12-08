'use client';

import React, { useEffect, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import {
  ArrowLeft,
  CreditCard,
  Users,
  Wallet,
  CheckCircle2,
  ShieldAlert,
  Receipt,
  MessageSquare,
  Plus,
  Send,
  RotateCcw,
} from 'lucide-react';
import ReceiptPosterModal, { ReceiptPosterData } from '@/components/ReceiptPosterModal';

interface MonthlyDue {
  id: string;
  month_index: number;
  month_name: string;
  due_amount_paise: number;
  paid_amount_paise: number;
  balance_amount_paise: number;
  status: string;
}

interface DonorRecord {
  id: string;
  donor_code: string;
  name: string;
  whatsapp: string;
  address: string | null;
  unallocated_credit_paise: number;
  monthly_commitment_paise: number;
  outstanding_dues_paise: number;
  total_paid_paise: number;
  dues: MonthlyDue[];
}

export default function AlMahabahPortalPage() {
  const router = useRouter();
  const [csrfToken, setCsrfToken] = useState('');
  const [role, setRole] = useState<string>('');
  const [error, setError] = useState('');
  const [toast, setToast] = useState('');
  const [activeTab, setActiveTab] = useState<'overview' | 'collect' | 'donors' | 'handovers' | 'cashfree' | 'whatsapp'>('overview');

  const [dashboard, setDashboard] = useState<Record<string, unknown> | null>(null);
  const [donors, setDonors] = useState<DonorRecord[]>([]);
  const [payments, setPayments] = useState<Array<Record<string, unknown>>>([]);
  const [handoverData, setHandoverData] = useState<{
    handovers: Array<Record<string, unknown>>;
    unsubmittedCashPayments: Array<Record<string, unknown>>;
  }>({ handovers: [], unsubmittedCashPayments: [] });
  const [waLogs, setWaLogs] = useState<Array<Record<string, unknown>>>([]);

  const [activeReceipt, setActiveReceipt] = useState<ReceiptPosterData | null>(null);

  // Payment Entry State
  const [selectedDonorId, setSelectedDonorId] = useState('');
  const [payAmountInr, setPayAmountInr] = useState('500');
  const [payMethod, setPayMethod] = useState<'CASH' | 'UPI' | 'BANK_TRANSFER'>('CASH');
  const [allocMode, setAllocMode] = useState<'FIFO' | 'MANUAL'>('FIFO');
  const [manualAmounts, setManualAmounts] = useState<Record<string, string>>({});
  const [backdateDate, setBackdateDate] = useState('');
  const [backdateReason, setBackdateReason] = useState('');

  // Donor Creation State
  const [newDonorName, setNewDonorName] = useState('');
  const [newDonorWhatsapp, setNewDonorWhatsapp] = useState('');
  const [newDonorAddress, setNewDonorAddress] = useState('');
  const [newDonorMonthly, setNewDonorMonthly] = useState('500');

  // Donor Self-Pay / Request State
  const [reqAmountInr, setReqAmountInr] = useState('1000');
  const [reqMonth, setReqMonth] = useState('4');
  const [reqReason, setReqReason] = useState('');
  const [cfOrderResult, setCfOrderResult] = useState<Record<string, unknown> | null>(null);

  // Handover State
  const [selectedHoPayments, setSelectedHoPayments] = useState<string[]>([]);
  const [verifyHoId, setVerifyHoId] = useState('');
  const [verifyCountedInr, setVerifyCountedInr] = useState('');
  const [verifyRemarks, setVerifyRemarks] = useState('');
  const [depositBankRef, setDepositBankRef] = useState('IMSU-SBI-MAIN');
  const [depositSlipNo, setDepositSlipNo] = useState('');

  // WhatsApp Quick Send State
  const [waPhone, setWaPhone] = useState('7012450418');
  const [waTemplate, setWaTemplate] = useState<'al_mahabah_awareness_ml' | 'hello_world'>('al_mahabah_awareness_ml');

  const showToast = (msg: string) => {
    setToast(msg);
    setTimeout(() => setToast(''), 4500);
  };

  const loadAll = async () => {
    const sRes = await fetch('/api/auth/session');
    if (!sRes.ok) {
      router.push('/login');
      return;
    }
    const sJson = await sRes.json();
    setCsrfToken(sJson.csrfToken || '');

    const dRes = await fetch('/api/al-mahabah/dashboard');
    if (dRes.status === 403) {
      const errJ = await dRes.json();
      setError(errJ.error || 'Access Forbidden for AL MAHABAH module');
      return;
    }
    const dJson = await dRes.json();
    setDashboard(dJson);
    setRole(dJson.role);

    if (dJson.role !== 'DONOR') {
      const [dnRes, payRes, hoRes, waRes] = await Promise.all([
        fetch('/api/al-mahabah/donors'),
        fetch('/api/al-mahabah/payments'),
        fetch('/api/al-mahabah/handovers'),
        fetch('/api/al-mahabah/whatsapp'),
      ]);
      if (dnRes.ok) {
        const j = await dnRes.json();
        setDonors(j.donors || []);
        if (!selectedDonorId && j.donors?.[0]?.id) setSelectedDonorId(j.donors[0].id);
      }
      if (payRes.ok) setPayments((await payRes.json()).payments || []);
      if (hoRes.ok) setHandoverData(await hoRes.json());
      if (waRes.ok) setWaLogs((await waRes.json()).logs || []);
    }
  };

  useEffect(() => {
    loadAll();
  }, []);

  const selectedDonor = donors.find((d) => d.id === selectedDonorId);

  const handleRecordPayment = async (e: React.FormEvent) => {
    e.preventDefault();
    const manualList =
      allocMode === 'MANUAL' && selectedDonor
        ? selectedDonor.dues
            .filter((due) => Number(manualAmounts[due.id] || 0) > 0)
            .map((due) => ({ monthlyDueId: due.id, amountInr: Number(manualAmounts[due.id]) }))
        : undefined;

    const res = await fetch('/api/al-mahabah/payments', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({
        donorId: selectedDonorId,
        amountInr: Number(payAmountInr),
        method: payMethod,
        allocationMode: allocMode,
        manualAllocations: manualList,
        receivedAtIso: backdateDate ? new Date(backdateDate).toISOString() : undefined,
        backdateReason: backdateReason || undefined,
      }),
    });
    const d = await res.json();
    if (!res.ok) {
      showToast('Error: ' + (d.error || 'Failed to record payment'));
      return;
    }

    const monthsStr = (d.payment.allocations as Array<{ monthName: string }>).map((a) => a.monthName).join(', ') || 'Credit';
    showToast(`Recorded ${d.payment.receiptNumber} (${allocMode})!`);
    setActiveReceipt({
      receiptNumber: d.payment.receiptNumber,
      donorName: selectedDonor?.name || 'Donor',
      donorAddress: selectedDonor?.address,
      amountInr: d.payment.totalAmountPaise / 100,
      dateIst: new Date().toLocaleDateString('en-GB').replace(/\//g, '-'),
      monthsLabel: monthsStr,
      method: payMethod,
      verificationToken: d.payment.verificationToken,
    });
    setManualAmounts({});
    setBackdateReason('');
    loadAll();
  };

  const handleCreateDonor = async (e: React.FormEvent) => {
    e.preventDefault();
    const res = await fetch('/api/al-mahabah/donors', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({
        name: newDonorName,
        whatsapp: newDonorWhatsapp,
        address: newDonorAddress,
        monthlyAmountInr: Number(newDonorMonthly),
      }),
    });
    const d = await res.json();
    if (res.ok) {
      showToast(`Donor ${d.donorCode} created with 10 isolated monthly dues (June-March)!`);
      setNewDonorName('');
      setNewDonorWhatsapp('');
      setNewDonorAddress('');
      loadAll();
    } else {
      showToast('Error: ' + d.error);
    }
  };

  const handleSubmitReceiverHandover = async () => {
    const res = await fetch('/api/al-mahabah/handovers', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({ stageAction: 'submit_receiver', paymentIds: selectedHoPayments }),
    });
    const d = await res.json();
    if (res.ok) {
      showToast(`Stage 1 Handover ${d.handover.handoverNumber} submitted!`);
      setSelectedHoPayments([]);
      loadAll();
    } else {
      showToast('Error: ' + d.error);
    }
  };

  const handleVerifyLeaderHandover = async (approve: boolean) => {
    const res = await fetch('/api/al-mahabah/handovers', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({
        stageAction: 'verify_leader',
        handoverId: verifyHoId,
        countedAmountInr: Number(verifyCountedInr),
        remarks: verifyRemarks,
        approve,
      }),
    });
    const d = await res.json();
    if (res.ok) {
      showToast(`Stage 2 ${d.handover.stage} completed!`);
      setVerifyHoId('');
      loadAll();
    } else {
      showToast('Error: ' + d.error);
    }
  };

  const handleAdminDeposit = async (handoverId: string) => {
    const res = await fetch('/api/al-mahabah/handovers', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({
        stageAction: 'deposit_admin',
        handoverId,
        bankAccountRef: depositBankRef,
        depositSlipNo: depositSlipNo || `SLIP-${Date.now().toString().slice(-5)}`,
      }),
    });
    const d = await res.json();
    if (res.ok) {
      showToast('Stage 3 Institutional Bank Deposit Confirmed!');
      loadAll();
    } else {
      showToast('Error: ' + d.error);
    }
  };

  const handleReversePayment = async (paymentId: string) => {
    const reason = window.prompt('Enter mandatory reversal reason (never deletes record):');
    if (!reason) return;
    const res = await fetch('/api/al-mahabah/payments', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({ action: 'reverse', paymentId, reason }),
    });
    const d = await res.json();
    if (res.ok) {
      showToast(`Reversed cleanly via ${d.reversal.reversalNumber}`);
      loadAll();
    } else {
      showToast('Error: ' + d.error);
    }
  };

  const handleCreateCashfreeOrder = async (donorId?: string, amount = 500) => {
    const res = await fetch('/api/payments/cashfree/create-order', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({
        donorId,
        amountInr: amount,
        allocationMode: 'FIFO',
      }),
    });
    const d = await res.json();
    if (res.ok) {
      setCfOrderResult(d.order);
      showToast(`Cashfree Order ${d.order.orderId} created (${d.order.environment}). Redirect alone never marks paid!`);
    } else {
      showToast('Error: ' + d.error);
    }
  };

  const handleSendWhatsApp = async (e: React.FormEvent) => {
    e.preventDefault();
    const res = await fetch('/api/al-mahabah/whatsapp', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({
        recipientPhone: waPhone,
        messageType: waTemplate === 'al_mahabah_awareness_ml' ? 'AWARENESS' : 'HELLO_TEST',
        templateName: waTemplate,
        languageCode: waTemplate === 'al_mahabah_awareness_ml' ? 'ml' : 'en_US',
      }),
    });
    const d = await res.json();
    if (res.ok) {
      showToast(d.sent ? `WhatsApp Dispatched! (${d.wamid})` : `Status: ${d.status} ${d.error || ''}`);
      loadAll();
    } else {
      showToast('Error: ' + d.error);
    }
  };

  if (error) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-slate-50 p-4">
        <div className="max-w-md rounded-3xl border border-rose-200 bg-white p-8 text-center shadow-sm">
          <ShieldAlert className="mx-auto h-10 w-10 text-rose-600" />
          <h1 className="mt-3 text-lg font-extrabold text-slate-900">Access Boundary Enforced (403)</h1>
          <p className="mt-2 text-xs text-slate-600">{error}</p>
          <Link href="/portal" className="mt-5 inline-block rounded-xl bg-[#0B4C8C] px-4 py-2 text-xs font-bold text-white">
            Return to Assigned Projects
          </Link>
        </div>
      </div>
    );
  }

  if (!dashboard) {
    return <div className="flex min-h-screen items-center justify-center text-sm text-slate-500">Loading AL MAHABAH...</div>;
  }

  // DONOR SELF-SERVICE PORTAL VIEW
  if (role === 'DONOR') {
    const donorProfile = dashboard.donor as Record<string, unknown> | null;
    const summary = (dashboard.summary || {}) as Record<string, number>;
    const dues = (dashboard.dues || []) as MonthlyDue[];
    const donorPays = (dashboard.payments || []) as Array<Record<string, unknown>>;

    return (
      <div className="min-h-screen bg-slate-50 p-4 sm:p-8 dark:bg-slate-950">
        <ReceiptPosterModal receipt={activeReceipt} onClose={() => setActiveReceipt(null)} />
        <div className="mx-auto max-w-5xl space-y-6">
          <div className="flex items-center justify-between">
            <div className="flex items-center gap-3">
              <img src="/uploads/mahabba_logo.png" alt="Al Mahabah" className="h-10 object-contain" />
              <div>
                <h1 className="text-lg font-extrabold text-[#0B4C8C]">Donor Self-Service Portal</h1>
                <p className="text-xs text-slate-500">
                  {String(donorProfile?.name || '')} • {String(donorProfile?.donor_code || '')}
                </p>
              </div>
            </div>
            <Link href="/portal" className="text-xs font-bold text-[#0B4C8C] hover:underline">
              ← Central Portal
            </Link>
          </div>

          {toast && <div className="rounded-2xl bg-emerald-50 p-3 text-xs font-bold text-emerald-800">{toast}</div>}

          <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <div className="rounded-3xl bg-white p-5 shadow-sm border border-slate-200">
              <span className="text-[10px] font-bold text-slate-400">MONTHLY COMMITMENT</span>
              <p className="mt-1 text-xl font-extrabold">₹{(summary.monthlyCommitmentPaise / 100).toFixed(2)}</p>
            </div>
            <div className="rounded-3xl bg-white p-5 shadow-sm border border-slate-200">
              <span className="text-[10px] font-bold text-slate-400">ACADEMIC YEAR PAID</span>
              <p className="mt-1 text-xl font-extrabold text-emerald-600">₹{(summary.totalPaidPaise / 100).toFixed(2)}</p>
            </div>
            <div className="rounded-3xl bg-white p-5 shadow-sm border border-slate-200">
              <span className="text-[10px] font-bold text-slate-400">OUTSTANDING DUES</span>
              <p className="mt-1 text-xl font-extrabold text-amber-600">₹{(summary.totalOutstandingPaise / 100).toFixed(2)}</p>
            </div>
            <div className="rounded-3xl bg-white p-5 shadow-sm border border-slate-200">
              <span className="text-[10px] font-bold text-slate-400">UNALLOCATED CREDIT</span>
              <p className="mt-1 text-xl font-extrabold text-[#0B4C8C]">₹{(summary.unallocatedCreditPaise / 100).toFixed(2)}</p>
            </div>
          </div>

          {/* MONTH-WISE DUES & ONLINE PAY */}
          <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
            <div className="rounded-3xl border border-slate-200 bg-white p-6 lg:col-span-7">
              <div className="mb-4 flex items-center justify-between">
                <h2 className="text-sm font-extrabold">June–March Monthly Dues ({String(dashboard.academicYear)})</h2>
                <button
                  onClick={() => handleCreateCashfreeOrder(String(donorProfile?.id), 500)}
                  className="rounded-xl bg-[#0B4C8C] px-3.5 py-2 text-xs font-bold text-white hover:bg-[#166EB4]"
                >
                  Pay ₹500 via Cashfree UPI
                </button>
              </div>
              {cfOrderResult && (
                <div className="mb-4 rounded-2xl border border-blue-200 bg-blue-50 p-3 text-xs text-[#0B4C8C]">
                  Order Created: <strong className="font-mono">{String(cfOrderResult.orderId)}</strong> • Status:{' '}
                  <strong>{String(cfOrderResult.status)}</strong> (Confirmed strictly via verified Cashfree webhook)
                </div>
              )}
              <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-5">
                {dues.map((d) => (
                  <div
                    key={d.id}
                    className={`rounded-2xl border p-3 text-center text-xs ${
                      d.status === 'PAID'
                        ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                        : d.status === 'PARTIAL'
                        ? 'border-amber-200 bg-amber-50 text-amber-800'
                        : 'border-slate-200 bg-slate-50 text-slate-700'
                    }`}
                  >
                    <p className="font-bold">{d.month_name}</p>
                    <p className="mt-1 text-[11px]">Bal: ₹{(d.balance_amount_paise / 100).toFixed(0)}</p>
                    <span className="mt-1 inline-block text-[9px] font-bold uppercase">{d.status}</span>
                  </div>
                ))}
              </div>
            </div>

            <div className="rounded-3xl border border-slate-200 bg-white p-6 lg:col-span-5">
              <h2 className="mb-3 text-sm font-extrabold">Request Commitment Change</h2>
              <form
                onSubmit={async (e) => {
                  e.preventDefault();
                  const r = await fetch('/api/al-mahabah/commitment-requests', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
                    body: JSON.stringify({
                      action: 'request',
                      requestedAmountInr: Number(reqAmountInr),
                      effectiveFromMonth: Number(reqMonth),
                      reason: reqReason,
                    }),
                  });
                  const d = await r.json();
                  showToast(r.ok ? 'Commitment request submitted for Admin review.' : d.error);
                  if (r.ok) {
                    setReqReason('');
                    loadAll();
                  }
                }}
                className="space-y-3 text-xs"
              >
                <input
                  type="number"
                  required
                  value={reqAmountInr}
                  onChange={(e) => setReqAmountInr(e.target.value)}
                  placeholder="New Monthly Amount (₹)"
                  className="w-full rounded-xl border border-slate-200 px-3 py-2"
                />
                <input
                  required
                  value={reqReason}
                  onChange={(e) => setReqReason(e.target.value)}
                  placeholder="Reason / effective notes"
                  className="w-full rounded-xl border border-slate-200 px-3 py-2"
                />
                <button className="w-full rounded-xl bg-slate-900 py-2 font-bold text-white">Submit for Approval</button>
              </form>
            </div>
          </div>

          <div className="rounded-3xl border border-slate-200 bg-white p-6">
            <h2 className="mb-3 text-sm font-extrabold">Official Payment History & Receipts</h2>
            <div className="space-y-2 text-xs">
              {donorPays.map((p) => (
                <div key={String(p.id)} className="flex flex-wrap items-center justify-between rounded-2xl border border-slate-100 bg-slate-50 p-3">
                  <div>
                    <span className="font-mono font-bold">{String(p.receipt_number)}</span>
                    <span className="ml-3 text-slate-500">{(p.recordedAtIst as { full: string })?.full} IST</span>
                  </div>
                  <div className="flex items-center gap-3">
                    <span className="font-bold">₹{(Number(p.total_amount_paise) / 100).toFixed(2)}</span>
                    <button
                      onClick={() =>
                        setActiveReceipt({
                          receiptNumber: String(p.receipt_number),
                          donorName: String(donorProfile?.name || 'Donor'),
                          donorAddress: donorProfile?.address ? String(donorProfile.address) : undefined,
                          amountInr: Number(p.total_amount_paise) / 100,
                          dateIst: (p.receivedAtIst as { date: string })?.date || '',
                          monthsLabel: 'Verified',
                          method: String(p.method),
                          verificationToken: p.verification_token ? String(p.verification_token) : null,
                        })
                      }
                      className="rounded-xl bg-[#0B4C8C] px-3 py-1.5 font-bold text-white"
                    >
                      View Poster
                    </button>
                  </div>
                </div>
              ))}
            </div>
          </div>
        </div>
      </div>
    );
  }

  // STAFF / CLASS LEADER / RECEIVER / SUPER ADMIN OPERATIONAL PORTAL
  const m = (dashboard.metrics || {}) as Record<string, number>;
  const classRankings = (dashboard.classRankings || []) as Array<Record<string, unknown>>;

  return (
    <div className="min-h-screen bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
      <ReceiptPosterModal receipt={activeReceipt} onClose={() => setActiveReceipt(null)} />

      <header className="sticky top-0 z-30 border-b border-slate-200 bg-white/95 px-4 py-3.5 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
        <div className="mx-auto flex max-w-7xl items-center justify-between">
          <div className="flex items-center gap-3">
            <Link href="/portal" className="rounded-xl border border-slate-200 p-2 text-slate-600 hover:text-[#0B4C8C]">
              <ArrowLeft className="h-4 w-4" />
            </Link>
            <img src="/uploads/mahabba_logo.png" alt="AL MAHABAH" className="h-9 object-contain" />
            <div>
              <h1 className="text-sm font-extrabold text-[#0B4C8C] dark:text-[#48AEE0]">AL MAHABAH OPERATIONS</h1>
              <p className="text-[11px] text-slate-500">
                Academic Year {String(dashboard.academicYear)} • Role: <strong>{role}</strong>
              </p>
            </div>
          </div>
        </div>
      </header>

      <main className="mx-auto max-w-7xl space-y-6 px-4 py-6">
        {toast && (
          <div className="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-800">
            {toast}
          </div>
        )}

        {/* NAVIGATION PILLS */}
        <div className="flex flex-wrap gap-2 rounded-2xl border border-slate-200 bg-white p-1.5 dark:border-slate-800 dark:bg-slate-900">
          {[
            { id: 'overview', label: 'Custody & Dashboard', icon: Wallet },
            { id: 'collect', label: 'Record Payment (FIFO/Manual)', icon: CreditCard },
            { id: 'donors', label: 'Donors & 10-Month Dues', icon: Users },
            { id: 'handovers', label: '3-Stage Cash Handover', icon: CheckCircle2 },
            { id: 'cashfree', label: 'Cashfree Gateway', icon: Receipt },
            { id: 'whatsapp', label: 'WhatsApp Automation', icon: MessageSquare },
          ].map((tab) => {
            const Icon = tab.icon;
            const active = activeTab === tab.id;
            return (
              <button
                key={tab.id}
                onClick={() => setActiveTab(tab.id as typeof activeTab)}
                className={`flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-xs font-bold transition ${
                  active ? 'bg-[#0B4C8C] text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300'
                }`}
              >
                <Icon className="h-3.5 w-3.5" /> {tab.label}
              </button>
            );
          })}
        </div>

        {/* TAB 1: DASHBOARD & STRICT CUSTODY SEPARATION */}
        {activeTab === 'overview' && (
          <div className="space-y-6">
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
              <div className="rounded-3xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <span className="text-[10px] font-bold uppercase text-slate-400">Donor Payments Recorded</span>
                <p className="mt-1 text-2xl font-extrabold">₹{(m.totalReceivedPaise / 100).toLocaleString('en-IN')}</p>
                <p className="mt-1 text-[11px] text-slate-500">{m.totalPayments} immutable vouchers</p>
              </div>

              <div className="rounded-3xl border border-amber-200 bg-amber-50/50 p-5 dark:bg-slate-900">
                <span className="text-[10px] font-bold uppercase text-amber-700">Stage 1: Receiver Cash-in-Hand</span>
                <p className="mt-1 text-2xl font-extrabold text-amber-800">₹{(m.receiverCashInHandPaise / 100).toLocaleString('en-IN')}</p>
                <p className="mt-1 text-[11px] text-amber-700">Pending Handover to Leader</p>
              </div>

              <div className="rounded-3xl border border-blue-200 bg-blue-50/50 p-5 dark:bg-slate-900">
                <span className="text-[10px] font-bold uppercase text-[#0B4C8C]">Stage 2: Class Leader Custody</span>
                <p className="mt-1 text-2xl font-extrabold text-[#0B4C8C]">₹{(m.classLeaderCustodyPaise / 100).toLocaleString('en-IN')}</p>
                <p className="mt-1 text-[11px] text-[#166EB4]">Pending Admin Bank Deposit</p>
              </div>

              <div className="rounded-3xl border border-emerald-200 bg-emerald-50/60 p-5 dark:bg-slate-900">
                <span className="text-[10px] font-bold uppercase text-emerald-700">Stage 3: Institutional Deposits</span>
                <p className="mt-1 text-2xl font-extrabold text-emerald-700">
                  ₹{((m.adminDepositedCashPaise + m.digitalSettledPaise) / 100).toLocaleString('en-IN')}
                </p>
                <p className="mt-1 text-[11px] text-emerald-700">Verified Cash + Online Settled</p>
              </div>
            </div>

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
              <div className="rounded-3xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
                <h3 className="mb-3 text-sm font-extrabold">Class Custody & Collection Rankings</h3>
                <table className="w-full text-left text-xs">
                  <thead>
                    <tr className="border-b border-slate-200 text-slate-500">
                      <th className="py-2">Class</th>
                      <th className="py-2">Recorded</th>
                      <th className="py-2">Leader Verified</th>
                      <th className="py-2">Admin Deposited</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {classRankings.map((c) => (
                      <tr key={String(c.id)}>
                        <td className="py-2.5 font-bold">{String(c.code)}</td>
                        <td className="py-2.5">₹{(Number(c.recorded_paise) / 100).toFixed(2)}</td>
                        <td className="py-2.5 text-[#0B4C8C]">₹{(Number(c.leader_verified_paise) / 100).toFixed(2)}</td>
                        <td className="py-2.5 font-bold text-emerald-600">₹{(Number(c.admin_deposited_paise) / 100).toFixed(2)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              <div className="rounded-3xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
                <h3 className="mb-3 text-sm font-extrabold">Recent Verified Payment Vouchers (IST)</h3>
                <div className="space-y-2 text-xs">
                  {payments.slice(0, 6).map((p) => (
                    <div key={String(p.id)} className="flex items-center justify-between rounded-2xl border border-slate-100 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-800">
                      <div>
                        <span className="font-mono font-bold">{String(p.receipt_number)}</span> •{' '}
                        <span className="font-semibold">{String(p.donor_name)}</span>
                        <span className="block text-[10px] text-slate-400">
                          {String(p.method)} • {String(p.allocation_mode)} • {(p.recordedAtIst as { full: string })?.full}
                          {p.status === 'REVERSED' && ' • [REVERSED]'}
                        </span>
                      </div>
                      <div className="flex items-center gap-2">
                        <span className="font-extrabold">₹{(Number(p.total_amount_paise) / 100).toFixed(2)}</span>
                        {p.status === 'COMPLETED' && (
                          <button
                            onClick={() => handleReversePayment(String(p.id))}
                            title="Reverse Transaction (Audit Trail)"
                            className="rounded-lg border border-rose-200 bg-white p-1.5 text-rose-600 hover:bg-rose-50"
                          >
                            <RotateCcw className="h-3 w-3" />
                          </button>
                        )}
                      </div>
                    </div>
                  ))}
                </div>
              </div>
            </div>
          </div>
        )}

        {/* TAB 2: RECORD DONATION (FIFO & MANUAL ALLOCATION ENGINE) */}
        {activeTab === 'collect' && (
          <div className="mx-auto max-w-2xl rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 className="mb-4 text-base font-extrabold">Record Contribution & Execute Allocation</h2>
            <form onSubmit={handleRecordPayment} className="space-y-4 text-xs">
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                  <label className="mb-1 block font-bold">Select Donor</label>
                  <select
                    value={selectedDonorId}
                    onChange={(e) => setSelectedDonorId(e.target.value)}
                    className="w-full rounded-xl border border-slate-200 px-3 py-2.5 dark:border-slate-700 dark:bg-slate-800"
                  >
                    {donors.map((d) => (
                      <option key={d.id} value={d.id}>
                        {d.name} ({d.donor_code})
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="mb-1 block font-bold">Amount Received (₹)</label>
                  <input
                    type="number"
                    required
                    min={1}
                    value={payAmountInr}
                    onChange={(e) => setPayAmountInr(e.target.value)}
                    className="w-full rounded-xl border border-slate-200 px-3 py-2.5 font-bold dark:border-slate-700 dark:bg-slate-800"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                  <label className="mb-1 block font-bold">Payment Method</label>
                  <select
                    value={payMethod}
                    onChange={(e) => setPayMethod(e.target.value as typeof payMethod)}
                    className="w-full rounded-xl border border-slate-200 px-3 py-2.5 dark:border-slate-700 dark:bg-slate-800"
                  >
                    <option value="CASH">Cash (Enters Stage 1 Receiver Custody)</option>
                    <option value="UPI">UPI Direct</option>
                    <option value="BANK_TRANSFER">Bank Transfer (UTR)</option>
                  </select>
                </div>

                <div>
                  <label className="mb-1 block font-bold">Allocation Mode</label>
                  <div className="grid grid-cols-2 gap-2">
                    <button
                      type="button"
                      onClick={() => setAllocMode('FIFO')}
                      className={`rounded-xl py-2.5 font-bold ${
                        allocMode === 'FIFO' ? 'bg-[#0B4C8C] text-white' : 'border border-slate-200 text-slate-600'
                      }`}
                    >
                      FIFO (Auto Oldest)
                    </button>
                    <button
                      type="button"
                      onClick={() => setAllocMode('MANUAL')}
                      className={`rounded-xl py-2.5 font-bold ${
                        allocMode === 'MANUAL' ? 'bg-[#0B4C8C] text-white' : 'border border-slate-200 text-slate-600'
                      }`}
                    >
                      Manual Months
                    </button>
                  </div>
                </div>
              </div>

              {allocMode === 'MANUAL' && selectedDonor && (
                <div className="rounded-2xl border border-blue-200 bg-blue-50/50 p-4 space-y-2">
                  <p className="font-bold text-[#0B4C8C]">Select Specific Months & Exact Allocation Amounts:</p>
                  <div className="grid grid-cols-2 gap-2 sm:grid-cols-5">
                    {selectedDonor.dues.map((due) => (
                      <div key={due.id} className="rounded-xl bg-white p-2 border border-slate-200">
                        <span className="block font-bold">{due.month_name}</span>
                        <span className="text-[10px] text-slate-500">Bal: ₹{(due.balance_amount_paise / 100).toFixed(0)}</span>
                        <input
                          type="number"
                          min={0}
                          max={due.balance_amount_paise / 100}
                          disabled={due.balance_amount_paise === 0}
                          value={manualAmounts[due.id] || ''}
                          onChange={(e) => setManualAmounts({ ...manualAmounts, [due.id]: e.target.value })}
                          placeholder="0"
                          className="mt-1 w-full rounded border border-slate-200 px-1.5 py-1 text-xs"
                        />
                      </div>
                    ))}
                  </div>
                </div>
              )}

              <div className="grid grid-cols-1 gap-3 rounded-2xl bg-slate-50 p-3 sm:grid-cols-2 dark:bg-slate-800">
                <div>
                  <label className="mb-1 block text-[10px] font-bold text-slate-500">Optional Backdated Received Time</label>
                  <input
                    type="datetime-local"
                    value={backdateDate}
                    onChange={(e) => setBackdateDate(e.target.value)}
                    className="w-full rounded-xl border border-slate-200 px-2.5 py-1.5"
                  />
                </div>
                <div>
                  <label className="mb-1 block text-[10px] font-bold text-slate-500">Mandatory Reason if Backdated &gt; 24h</label>
                  <input
                    type="text"
                    value={backdateReason}
                    onChange={(e) => setBackdateReason(e.target.value)}
                    placeholder="Reason for backdated entry"
                    className="w-full rounded-xl border border-slate-200 px-2.5 py-1.5"
                  />
                </div>
              </div>

              <button type="submit" className="w-full rounded-2xl bg-[#0B4C8C] py-3 font-bold text-white hover:bg-[#166EB4]">
                Confirm Receipt & Allocate Atomically
              </button>
            </form>
          </div>
        )}

        {/* TAB 3: DONORS & 10-MONTH ISOLATED DUES */}
        {activeTab === 'donors' && (
          <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
            <div className="rounded-3xl border border-slate-200 bg-white p-6 lg:col-span-4 dark:border-slate-800 dark:bg-slate-900">
              <h3 className="mb-3 flex items-center gap-1.5 text-sm font-extrabold">
                <Plus className="h-4 w-4 text-[#0B4C8C]" /> Register New Donor
              </h3>
              <form onSubmit={handleCreateDonor} className="space-y-3 text-xs">
                <input required value={newDonorName} onChange={(e) => setNewDonorName(e.target.value)} placeholder="Donor Full Name" className="w-full rounded-xl border border-slate-200 px-3 py-2" />
                <input required value={newDonorWhatsapp} onChange={(e) => setNewDonorWhatsapp(e.target.value)} placeholder="WhatsApp Number (+91...)" className="w-full rounded-xl border border-slate-200 px-3 py-2" />
                <input value={newDonorAddress} onChange={(e) => setNewDonorAddress(e.target.value)} placeholder="Place / Address" className="w-full rounded-xl border border-slate-200 px-3 py-2" />
                <input required type="number" min={10} value={newDonorMonthly} onChange={(e) => setNewDonorMonthly(e.target.value)} placeholder="Monthly Commitment (₹)" className="w-full rounded-xl border border-slate-200 px-3 py-2" />
                <button type="submit" className="w-full rounded-xl bg-[#0B4C8C] py-2.5 font-bold text-white">
                  Create Donor & 10 Monthly Dues
                </button>
              </form>
            </div>

            <div className="space-y-4 lg:col-span-8">
              {donors.map((d) => (
                <div key={d.id} className="rounded-3xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                  <div className="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100">
                    <div>
                      <span className="font-mono text-[10px] font-bold text-[#0B4C8C]">{d.donor_code}</span>
                      <h4 className="text-sm font-extrabold">{d.name}</h4>
                      <p className="text-[11px] text-slate-500">WhatsApp: {d.whatsapp} • Commitment: ₹{(d.monthly_commitment_paise / 100).toFixed(0)}/mo</p>
                    </div>
                    <div className="text-right text-xs">
                      <span className="block font-bold text-emerald-600">Paid: ₹{(d.total_paid_paise / 100).toFixed(0)}</span>
                      <span className="block font-bold text-amber-600">Due: ₹{(d.outstanding_dues_paise / 100).toFixed(0)}</span>
                      {d.unallocated_credit_paise > 0 && (
                        <span className="block font-bold text-[#0B4C8C]">Credit: ₹{(d.unallocated_credit_paise / 100).toFixed(0)}</span>
                      )}
                    </div>
                  </div>
                  <div className="mt-3 grid grid-cols-5 gap-1.5 sm:grid-cols-10 text-center text-[10px]">
                    {d.dues.map((due) => (
                      <div
                        key={due.id}
                        className={`rounded-lg p-1.5 font-bold ${
                          due.status === 'PAID'
                            ? 'bg-emerald-100 text-emerald-800'
                            : due.status === 'PARTIAL'
                            ? 'bg-amber-100 text-amber-800'
                            : 'bg-slate-100 text-slate-600'
                        }`}
                      >
                        <div>{due.month_name.slice(0, 3)}</div>
                        <div>₹{(due.balance_amount_paise / 100).toFixed(0)}</div>
                      </div>
                    ))}
                  </div>
                </div>
              ))}
            </div>
          </div>
        )}

        {/* TAB 4: 3-STAGE CASH HANDOVER */}
        {activeTab === 'handovers' && (
          <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
            {role === 'RECEIVER' && (
              <div className="rounded-3xl border border-slate-200 bg-white p-5 lg:col-span-5">
                <h3 className="mb-3 text-sm font-extrabold">Stage 1: Receiver Cash Handover</h3>
                <div className="space-y-2 text-xs">
                  {handoverData.unsubmittedCashPayments.map((cp) => (
                    <label key={String(cp.id)} className="flex items-center justify-between rounded-xl border border-slate-200 p-2.5">
                      <div className="flex items-center gap-2">
                        <input
                          type="checkbox"
                          checked={selectedHoPayments.includes(String(cp.id))}
                          onChange={(e) =>
                            setSelectedHoPayments((prev) =>
                              e.target.checked ? [...prev, String(cp.id)] : prev.filter((x) => x !== String(cp.id))
                            )
                          }
                        />
                        <span>{String(cp.receipt_number)} ({String(cp.donor_name)})</span>
                      </div>
                      <span className="font-bold">₹{(Number(cp.total_amount_paise) / 100).toFixed(2)}</span>
                    </label>
                  ))}
                  {handoverData.unsubmittedCashPayments.length === 0 && (
                    <p className="text-slate-500">Zero unsubmitted cash receipts in hand.</p>
                  )}
                  <button
                    disabled={selectedHoPayments.length === 0}
                    onClick={handleSubmitReceiverHandover}
                    className="mt-2 w-full rounded-xl bg-[#0B4C8C] py-2.5 font-bold text-white disabled:opacity-50"
                  >
                    Submit Cash Handover to Class Leader
                  </button>
                </div>
              </div>
            )}

            <div className={`rounded-3xl border border-slate-200 bg-white p-6 ${role === 'RECEIVER' ? 'lg:col-span-7' : 'lg:col-span-12'}`}>
              <h3 className="mb-4 text-sm font-extrabold">3-Stage Handover Audit Ledger</h3>
              <div className="space-y-3 text-xs">
                {handoverData.handovers.map((h) => (
                  <div key={String(h.id)} className="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div>
                        <span className="font-mono font-bold text-[#0B4C8C]">{String(h.handover_number)}</span> •{' '}
                        <strong>{String(h.receiver_name)}</strong> ({String(h.class_code)})
                        <p className="text-[11px] text-slate-500">
                          Submitted: ₹{(Number(h.submitted_amount_paise) / 100).toFixed(2)} at {(h.submittedAtIst as { full: string })?.full}
                        </p>
                      </div>
                      <span className="rounded-full bg-white px-3 py-1 font-bold text-slate-700 border border-slate-200">
                        {String(h.stage)}
                      </span>
                    </div>

                    {h.stage === 'RECEIVER_SUBMITTED' && ['CLASS_LEADER', 'PROJECT_ADMIN'].includes(role) && (
                      <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3">
                        <input
                          type="number"
                          placeholder="Counted ₹"
                          value={verifyHoId === String(h.id) ? verifyCountedInr : ''}
                          onChange={(e) => {
                            setVerifyHoId(String(h.id));
                            setVerifyCountedInr(e.target.value);
                          }}
                          className="w-28 rounded-lg border border-slate-300 px-2 py-1"
                        />
                        <input
                          type="text"
                          placeholder="Audit remarks (mandatory if discrepancy)"
                          value={verifyHoId === String(h.id) ? verifyRemarks : ''}
                          onChange={(e) => {
                            setVerifyHoId(String(h.id));
                            setVerifyRemarks(e.target.value);
                          }}
                          className="flex-1 rounded-lg border border-slate-300 px-2 py-1"
                        />
                        <button
                          onClick={() => handleVerifyLeaderHandover(true)}
                          className="rounded-lg bg-emerald-600 px-3 py-1.5 font-bold text-white"
                        >
                          Verify Physical Cash
                        </button>
                      </div>
                    )}

                    {h.stage === 'LEADER_VERIFIED' && role === 'PROJECT_ADMIN' && (
                      <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3">
                        <input
                          type="text"
                          value={depositBankRef}
                          onChange={(e) => setDepositBankRef(e.target.value)}
                          placeholder="Bank Ref"
                          className="rounded-lg border border-slate-300 px-2 py-1"
                        />
                        <input
                          type="text"
                          value={depositSlipNo}
                          onChange={(e) => setDepositSlipNo(e.target.value)}
                          placeholder="Deposit Slip No"
                          className="rounded-lg border border-slate-300 px-2 py-1"
                        />
                        <button
                          onClick={() => handleAdminDeposit(String(h.id))}
                          className="rounded-lg bg-[#0B4C8C] px-3 py-1.5 font-bold text-white"
                        >
                          Confirm Stage 3 Bank Deposit
                        </button>
                      </div>
                    )}
                  </div>
                ))}
              </div>
            </div>
          </div>
        )}

        {/* TAB 5: CASHFREE GATEWAY */}
        {activeTab === 'cashfree' && (
          <div className="mx-auto max-w-2xl rounded-3xl border border-slate-200 bg-white p-6 space-y-4">
            <h2 className="text-base font-extrabold">Cashfree Payment Gateway (Sandbox First)</h2>
            <p className="text-xs text-slate-600">
              All Cashfree orders are generated strictly on the backend using server-side credentials. Online contributions are NEVER marked paid from redirect URLs—confirmation occurs exclusively via HMAC-SHA256 verified webhooks or Cashfree server verification.
            </p>
            <button
              onClick={() => handleCreateCashfreeOrder(selectedDonorId, Number(payAmountInr || 500))}
              className="rounded-xl bg-[#0B4C8C] px-5 py-2.5 text-xs font-bold text-white"
            >
              Create Test Cashfree Order (₹{payAmountInr || 500})
            </button>
            {cfOrderResult && (
              <pre className="overflow-x-auto rounded-2xl bg-slate-900 p-4 text-[11px] text-emerald-300">
                {JSON.stringify(cfOrderResult, null, 2)}
              </pre>
            )}
          </div>
        )}

        {/* TAB 6: WHATSAPP AUTOMATION */}
        {activeTab === 'whatsapp' && (
          <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
            <form onSubmit={handleSendWhatsApp} className="rounded-3xl border border-slate-200 bg-white p-6 space-y-3 text-xs lg:col-span-5">
              <h3 className="text-sm font-extrabold">Server-Side WhatsApp Dispatch</h3>
              <p className="text-[11px] text-slate-500">Tokens remain strictly on the server and are never exposed to client JS.</p>
              <input
                required
                value={waPhone}
                onChange={(e) => setWaPhone(e.target.value)}
                placeholder="Recipient Phone (+91...)"
                className="w-full rounded-xl border border-slate-200 px-3 py-2"
              />
              <select
                value={waTemplate}
                onChange={(e) => setWaTemplate(e.target.value as typeof waTemplate)}
                className="w-full rounded-xl border border-slate-200 px-3 py-2"
              >
                <option value="al_mahabah_awareness_ml">al_mahabah_awareness_ml (Malayalam)</option>
                <option value="hello_world">hello_world (English)</option>
              </select>
              <button type="submit" className="flex w-full items-center justify-center gap-1.5 rounded-xl bg-emerald-600 py-2.5 font-bold text-white">
                <Send className="h-3.5 w-3.5" /> Dispatch Verified Template
              </button>
            </form>

            <div className="rounded-3xl border border-slate-200 bg-white p-6 lg:col-span-7">
              <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-sm font-extrabold">WhatsApp Dispatch Audit Log</h3>
                <span className="text-[11px] text-slate-500">
                  SENT = Accepted by Meta API • DELIVERED/FAILED requires Webhook subscription
                </span>
              </div>
              <div className="space-y-2 text-xs">
                {waLogs.map((w) => {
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
                        <span className="font-mono text-[10px]">{String(w.template_name)}</span>
                        <span className="block text-[10px] text-slate-400">{(w.createdAtIst as { full: string })?.full}</span>
                        {w.error_message ? (
                          <span className="mt-1 block text-[11px] font-medium text-rose-600">{String(w.error_message)}</span>
                        ) : null}
                      </div>
                      <span className={`shrink-0 rounded-full border px-2.5 py-0.5 text-[10px] font-bold ${badgeStyle}`}>
                        {statusStr}
                      </span>
                    </div>
                  );
                })}
              </div>
            </div>
          </div>
        )}
      </main>
    </div>
  );
}
