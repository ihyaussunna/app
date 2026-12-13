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
  Menu,
  X,
  PieChart,
  Trophy,
  Monitor,
  HandCoins,
  TrendingUp,
  Search,
  Send,
  Database,
} from 'lucide-react';
import ReceiptPosterModal, { ReceiptPosterData } from '@/components/ReceiptPosterModal';
import { ThemeToggle } from '@/components/ThemeProvider';
import OverviewAnalyticsSection, { DailyChartPoint } from '@/components/al-mahabah/OverviewAnalyticsSection';
import WhatsAppAutomationPanel from '@/components/al-mahabah/WhatsAppAutomationPanel';
import LegacyDatabaseSyncPanel from '@/components/al-mahabah/LegacyDatabaseSyncPanel';
import {
  ClassRankingsTab,
  ClassDashboardTab,
  ClassCollectionsMatrixTab,
  AllDonationsTab,
  StudentsDirectoryTab,
  StudentPerformanceTab,
} from '@/components/al-mahabah/DirectoryAndRankingsTabs';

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

type AdminTab =
  | 'overview'
  | 'class_rankings'
  | 'class_dashboard'
  | 'donations'
  | 'collect'
  | 'verify'
  | 'donors'
  | 'class_collections'
  | 'cashfree'
  | 'students'
  | 'student_stats'
  | 'whatsapp'
  | 'db_sync';

export default function AlMahabahPortalPage() {
  const router = useRouter();
  const [csrfToken, setCsrfToken] = useState('');
  const [role, setRole] = useState<string>('');
  const [error, setError] = useState('');
  const [toast, setToast] = useState('');
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const [activeTab, setActiveTab] = useState<AdminTab>('overview');

  const [dashboard, setDashboard] = useState<Record<string, unknown> | null>(null);
  const [donors, setDonors] = useState<DonorRecord[]>([]);
  const [donorSearch, setDonorSearch] = useState('');
  const [payments, setPayments] = useState<Array<Record<string, unknown>>>([]);
  const [students, setStudents] = useState<Array<Record<string, unknown>>>([]);
  const [commitmentRequests, setCommitmentRequests] = useState<Array<Record<string, unknown>>>([]);
  const [legacyInfo, setLegacyInfo] = useState<{ connected?: boolean; summary?: { receiversCount: number; donationsCount: number; totalCollectionInr: number } } | null>(null);
  const [syncingLegacy, setSyncingLegacy] = useState(false);
  const [handoverData, setHandoverData] = useState<{
    handovers: Array<Record<string, unknown>>;
    unsubmittedCashPayments: Array<Record<string, unknown>>;
  }>({ handovers: [], unsubmittedCashPayments: [] });

  const [waState, setWaState] = useState<{
    providerStatus: { configured?: boolean; displayPhoneNumber?: string | null; verifiedName?: string | null };
    settings: {
      auto_send_on_payment: number;
      default_template: string;
      default_language: string;
      reminder_day_1: number;
      reminder_day_2: number;
    } | null;
    stats: Record<string, number>;
    logs: Array<Record<string, unknown>>;
  }>({
    providerStatus: {},
    settings: null,
    stats: {},
    logs: [],
  });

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
  const [reqMonth] = useState('4');
  const [reqReason, setReqReason] = useState('');
  const [cfOrderResult, setCfOrderResult] = useState<Record<string, unknown> | null>(null);

  // Handover State
  const [selectedHoPayments, setSelectedHoPayments] = useState<string[]>([]);
  const [verifyHoId, setVerifyHoId] = useState('');
  const [verifyCountedInr, setVerifyCountedInr] = useState('');
  const [verifyRemarks, setVerifyRemarks] = useState('');
  const [depositBankRef, setDepositBankRef] = useState('IMSU-SBI-MAIN');
  const [depositSlipNo, setDepositSlipNo] = useState('');

  const showToast = (msg: string) => {
    setToast(msg);
    setTimeout(() => setToast(''), 5000);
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
      const [dnRes, payRes, hoRes, waRes, stRes, crRes] = await Promise.all([
        fetch('/api/al-mahabah/donors'),
        fetch('/api/al-mahabah/payments'),
        fetch('/api/al-mahabah/handovers'),
        fetch('/api/al-mahabah/whatsapp'),
        fetch('/api/al-mahabah/students'),
        fetch('/api/al-mahabah/commitment-requests'),
      ]);
      if (dnRes.ok) {
        const j = await dnRes.json();
        setDonors(j.donors || []);
        if (!selectedDonorId && j.donors?.[0]?.id) setSelectedDonorId(j.donors[0].id);
      }
      if (payRes.ok) setPayments((await payRes.json()).payments || []);
      if (hoRes.ok) setHandoverData(await hoRes.json());
      if (waRes.ok) {
        const w = await waRes.json();
        setWaState({
          providerStatus: w.providerStatus || {},
          settings: w.settings || null,
          stats: w.stats || {},
          logs: w.logs || [],
        });
      }
      if (stRes.ok) setStudents((await stRes.json()).students || []);
      if (crRes.ok) setCommitmentRequests((await crRes.json()).requests || []);

      if (sJson.user?.globalRole === 'SUPER_ADMIN') {
        const lgRes = await fetch('/api/al-mahabah/legacy-sync');
        if (lgRes.ok) setLegacyInfo(await lgRes.json());
      }
    }
  };

  const handleInstantLegacySync = async () => {
    setSyncingLegacy(true);
    const r = await fetch('/api/al-mahabah/legacy-sync', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({ action: 'sync_now' }),
    });
    const d = await r.json();
    setSyncingLegacy(false);
    if (r.ok) {
      showToast(`Live Sync Complete: ${d.synced.receiversSynced} students, ${d.synced.donorsCreated} donors, ${d.synced.paymentsImported} donations!`);
      loadAll();
    } else {
      showToast('Sync Error: ' + (d.error || 'Could not sync'));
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
    const waNote = d.whatsapp?.sent ? ' • WhatsApp Auto-Dispatched!' : '';
    showToast(`Recorded ${d.payment.receiptNumber} (${allocMode})${waNote}`);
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

  const handleQuickWhatsApp = async (phone: string, donorId?: string, paymentId?: string) => {
    const res = await fetch('/api/al-mahabah/whatsapp', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({
        action: 'send_single',
        recipientPhone: phone,
        messageType: paymentId ? 'PAYMENT_CONFIRMATION' : 'MONTHLY_REMINDER',
        templateName: waState.settings?.default_template || 'al_mahabah_awareness_ml',
        languageCode: waState.settings?.default_language === 'en_US' ? 'en_US' : 'ml',
        donorId,
        paymentId,
      }),
    });
    const d = await res.json();
    if (res.ok) {
      showToast(d.sent ? `WhatsApp Dispatched (${d.wamid})` : `Status: ${d.status} ${d.error || ''}`);
      loadAll();
    } else {
      showToast('Error: ' + (d.error || 'Dispatch failed'));
    }
  };

  const handleReviewCommitment = async (requestId: string, approve: boolean) => {
    const res = await fetch('/api/al-mahabah/commitment-requests', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': csrfToken },
      body: JSON.stringify({ action: 'review', requestId, approve }),
    });
    const d = await res.json();
    if (res.ok) {
      showToast(`Commitment request ${approve ? 'approved' : 'rejected'}!`);
      loadAll();
    } else {
      showToast('Error: ' + (d.error || 'Failed to review request'));
    }
  };

  const handleExportSummary = () => {
    const rows = payments
      .map((p) => [
        String(p.receipt_number),
        String(p.donor_name),
        String(p.class_code || ''),
        (Number(p.total_amount_paise) / 100).toFixed(2),
        String(p.method),
        String(p.status),
        (p.recordedAtIst as { full: string })?.full || '',
      ].join(','))
      .join('\n');
    const blob = new Blob([`Receipt,Donor,Class,AmountINR,Method,Status,RecordedIST\n${rows}`], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'AL_MAHABAH_Executive_Summary.csv';
    a.click();
    URL.revokeObjectURL(url);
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
    return <div className="flex min-h-screen items-center justify-center text-sm text-slate-500">Loading AL MAHABAH Admin Suite...</div>;
  }

  // DONOR SELF-SERVICE PORTAL VIEW
  if (role === 'DONOR') {
    const donorProfile = dashboard.donor as Record<string, unknown> | null;
    const summary = (dashboard.summary || {}) as Record<string, number>;
    const dues = (dashboard.dues || []) as MonthlyDue[];
    const donorPays = (dashboard.payments || []) as Array<Record<string, unknown>>;

    return (
      <div className="min-h-screen bg-[#F4F7FA] p-4 sm:p-8 dark:bg-[#080E1A]">
        <ReceiptPosterModal receipt={activeReceipt} onClose={() => setActiveReceipt(null)} />
        <div className="mx-auto max-w-5xl space-y-6">
          <div className="flex items-center justify-between">
            <div className="flex items-center gap-3">
              <img src="/uploads/mahabba_logo.png" alt="Al Mahabah" className="h-10 rounded-xl bg-white p-1 object-contain shadow-sm" />
              <div>
                <h1 className="text-lg font-extrabold text-teal-800 dark:text-emerald-400">Donor Self-Service Portal</h1>
                <p className="text-xs text-slate-500 dark:text-slate-400">
                  {String(donorProfile?.name || '')} • {String(donorProfile?.donor_code || '')}
                </p>
              </div>
            </div>
            <div className="flex items-center gap-2.5">
              <ThemeToggle />
              <Link href="/portal" className="text-xs font-bold text-teal-700 hover:underline dark:text-emerald-400">
                ← Central Portal
              </Link>
            </div>
          </div>

          {toast && <div className="rounded-2xl bg-emerald-50 p-3 text-xs font-bold text-emerald-800">{toast}</div>}

          <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <div className="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
              <span className="text-[10px] font-bold text-slate-400">MONTHLY COMMITMENT</span>
              <p className="mt-1 text-xl font-extrabold">₹{(summary.monthlyCommitmentPaise / 100).toFixed(2)}</p>
            </div>
            <div className="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
              <span className="text-[10px] font-bold text-slate-400">ACADEMIC YEAR PAID</span>
              <p className="mt-1 text-xl font-extrabold text-emerald-600">₹{(summary.totalPaidPaise / 100).toFixed(2)}</p>
            </div>
            <div className="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
              <span className="text-[10px] font-bold text-slate-400">OUTSTANDING DUES</span>
              <p className="mt-1 text-xl font-extrabold text-amber-600">₹{(summary.totalOutstandingPaise / 100).toFixed(2)}</p>
            </div>
            <div className="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
              <span className="text-[10px] font-bold text-slate-400">UNALLOCATED CREDIT</span>
              <p className="mt-1 text-xl font-extrabold text-[#0B4C8C]">₹{(summary.unallocatedCreditPaise / 100).toFixed(2)}</p>
            </div>
          </div>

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
                  <strong>{String(cfOrderResult.status)}</strong>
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
            <h2 className="mb-3 text-sm font-extrabold">Official Payment History &amp; Receipts</h2>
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

  // =========================================================================
  // FULL AL MAHABAH ADMIN SUITE + WHATSAPP AUTOMATION
  // =========================================================================
  const m = (dashboard.metrics || {}) as Record<string, number>;
  const classRankings = (dashboard.classRankings || []) as Array<Record<string, unknown>>;
  const receiverRankings = (dashboard.receiverRankings || []) as Array<Record<string, unknown>>;
  const classesList = (dashboard.classes || []) as Array<{ id: string; code: string; name: string }>;
  const dailyChart = (dashboard.dailyCollection30d || []) as DailyChartPoint[];
  const recentPayments = (dashboard.recentPayments || []) as Array<Record<string, unknown>>;
  const classMonthMatrix = (dashboard.classMonthMatrix || []) as Array<{
    class_id: string;
    class_code: string;
    month_index: number | null;
    due_paise: number;
    paid_paise: number;
    balance_paise: number;
  }>;

  const navSections: Array<{ title: string; items: Array<{ id: AdminTab; label: string; icon: React.ComponentType<{ className?: string }> }> }> = [
    {
      title: 'OVERVIEW & ANALYTICS',
      items: [
        { id: 'overview', label: 'Dashboard', icon: PieChart },
        { id: 'class_rankings', label: 'Class Rankings', icon: Trophy },
        { id: 'class_dashboard', label: 'Class Dashboards', icon: Monitor },
      ],
    },
    {
      title: 'DONATIONS & VERIFICATION',
      items: [
        { id: 'donations', label: 'All Donations', icon: Receipt },
        { id: 'collect', label: 'Record Entry', icon: CreditCard },
        { id: 'verify', label: 'Verify Requests', icon: CheckCircle2 },
        { id: 'donors', label: 'Donors Directory', icon: Users },
        { id: 'class_collections', label: 'Class Collections', icon: HandCoins },
        { id: 'cashfree', label: 'Cashfree Gateway', icon: Wallet },
      ],
    },
    {
      title: 'CAMPAIGNERS & STUDENTS',
      items: [
        { id: 'students', label: 'Students Directory', icon: Users },
        { id: 'student_stats', label: 'Performance Stats', icon: TrendingUp },
      ],
    },
    {
      title: 'AUTOMATION & DATABASE',
      items: [
        { id: 'whatsapp', label: 'WhatsApp Automation', icon: MessageSquare },
        { id: 'db_sync', label: 'Live DB Sync & Reset', icon: Database },
      ],
    },
  ];

  const tabTitles: Record<AdminTab, string> = {
    overview: 'Dashboard Analytics',
    class_rankings: 'Class Rankings & Progress',
    class_dashboard: 'Class Dashboards',
    donations: 'All Donations & Receipts',
    collect: 'Record Payment (FIFO / Manual)',
    verify: 'Verify Requests & Handover Custody',
    donors: 'Donors Directory & 10-Month Dues',
    class_collections: 'Class Collections Fee Matrix',
    cashfree: 'Cashfree PG Gateway',
    students: 'Students Directory',
    student_stats: 'Campaigner Performance Stats',
    whatsapp: 'WhatsApp Cloud Automation',
    db_sync: 'Remove Demo & Sync Legacy MySQL',
  };

  const filteredDonors = donors.filter((d) => {
    if (!donorSearch) return true;
    const q = donorSearch.toLowerCase();
    return d.name.toLowerCase().includes(q) || d.donor_code.toLowerCase().includes(q) || d.whatsapp.includes(q);
  });

  return (
    <div className="flex min-h-screen bg-[#F4F7FA] text-slate-900 dark:bg-[#080E1A] dark:text-slate-100">
      <ReceiptPosterModal receipt={activeReceipt} onClose={() => setActiveReceipt(null)} />

      {/* Mobile Sidebar Overlay */}
      {sidebarOpen && <div onClick={() => setSidebarOpen(false)} className="fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-xs lg:hidden" />}

      {/* Obsidian-Midnight & Emerald Sidebar */}
      <aside
        className={`fixed inset-y-0 left-0 z-50 flex w-64 shrink-0 flex-col border-r border-slate-800/40 bg-gradient-to-b from-[#091526] via-[#0B1B2E] to-[#072026] text-slate-200 transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0 ${
          sidebarOpen ? 'translate-x-0' : '-translate-x-full'
        }`}
      >
        <div className="flex items-center justify-between border-b border-white/10 px-4 py-4">
          <div className="flex items-center gap-2.5">
            <img src="/uploads/mahabba_logo.png" alt="AL MAHABAH" className="h-9 w-9 rounded-xl bg-white p-1 object-contain shadow-sm" />
            <div>
              <p className="font-display text-sm font-black tracking-tight text-white">AL MAHABAH</p>
              <p className="text-[10px] font-bold tracking-wider text-emerald-400">ADMIN SUITE</p>
            </div>
          </div>
          <button onClick={() => setSidebarOpen(false)} className="text-slate-300 lg:hidden">
            <X className="h-5 w-5" />
          </button>
        </div>

        <div className="mx-3 mt-4 rounded-2xl border border-white/10 bg-white/5 p-3">
          <p className="text-xs font-extrabold text-white">Admin Console</p>
          <p className="mt-0.5 flex items-center gap-1.5 text-[10px] text-emerald-300">
            <span className="h-1.5 w-1.5 rounded-full bg-emerald-400" /> {role} • AY {String(dashboard.academicYear)}
          </p>
        </div>

        <nav className="flex-1 space-y-4 overflow-y-auto px-3 py-4">
          {navSections.map((sec) => (
            <div key={sec.title}>
              <p className="mb-1.5 px-3 text-[10px] font-extrabold tracking-wider text-teal-300/65">{sec.title}</p>
              <div className="space-y-0.5">
                {sec.items.map((item) => {
                  const Icon = item.icon;
                  const active = activeTab === item.id;
                  return (
                    <button
                      key={item.id}
                      onClick={() => {
                        setActiveTab(item.id);
                        setSidebarOpen(false);
                      }}
                      className={`flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-xs font-semibold transition ${
                        active
                          ? 'border-l-2 border-emerald-400 bg-emerald-500/15 text-white shadow-sm'
                          : 'border-l-2 border-transparent text-slate-300 hover:bg-white/5 hover:text-white'
                      }`}
                    >
                      <Icon className={`h-4 w-4 ${active ? 'text-emerald-400' : 'text-teal-300/80'}`} />
                      <span>{item.label}</span>
                    </button>
                  );
                })}
              </div>
            </div>
          ))}
        </nav>

        <div className="border-t border-white/10 p-3">
          <Link
            href="/portal"
            className="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-teal-200 hover:bg-white/10 hover:text-white"
          >
            <ArrowLeft className="h-4 w-4" /> Central SSO Portal
          </Link>
        </div>
      </aside>

      {/* Main Content Area */}
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex items-center justify-between border-b border-slate-200/80 bg-white/90 px-4 py-3.5 backdrop-blur-md dark:border-slate-800 dark:bg-[#0B1324]/90 sm:px-6">
          <div className="flex items-center gap-3">
            <button onClick={() => setSidebarOpen(true)} className="rounded-xl border border-slate-200 p-2 text-slate-700 dark:border-slate-700 dark:text-slate-200 lg:hidden">
              <Menu className="h-4 w-4" />
            </button>
            <div>
              <p className="text-[10px] font-bold text-slate-400">
                AL MAHABAH &gt; <span className="text-teal-700 dark:text-emerald-400">{tabTitles[activeTab]}</span>
              </p>
              <h1 className="text-base font-black text-slate-900 dark:text-white sm:text-lg">{tabTitles[activeTab]}</h1>
            </div>
          </div>
          <div className="flex items-center gap-2">
            {legacyInfo?.connected && (
              <button
                onClick={handleInstantLegacySync}
                disabled={syncingLegacy}
                className="inline-flex items-center gap-1.5 rounded-xl bg-teal-700 px-3 py-1.5 text-xs font-bold text-white hover:bg-teal-600 disabled:opacity-60 dark:bg-emerald-600 dark:hover:bg-emerald-500"
              >
                <Database className="h-3.5 w-3.5" /> {syncingLegacy ? 'Syncing...' : 'Sync Live DB'}
              </button>
            )}
            <ThemeToggle />
            <button
              onClick={() => setActiveTab('whatsapp')}
              className="hidden items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-700 hover:bg-emerald-100 dark:border-emerald-500/30 dark:bg-emerald-500/15 dark:text-emerald-300 sm:inline-flex"
            >
              <MessageSquare className="h-3.5 w-3.5" /> WhatsApp
            </button>
          </div>
        </header>

        <main className="mx-auto w-full max-w-7xl flex-1 space-y-6 p-4 sm:p-6">
          {toast && (
            <div className="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-800 shadow-sm dark:border-emerald-500/30 dark:bg-emerald-500/15 dark:text-emerald-200">
              {toast}
            </div>
          )}

          {activeTab === 'overview' && (m.totalDonors || 0) === 0 && legacyInfo?.connected && legacyInfo.summary && (
            <div className="flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-teal-200 bg-teal-50/90 p-5 shadow-sm dark:border-emerald-500/30 dark:bg-emerald-500/10">
              <div>
                <p className="text-xs font-extrabold text-teal-800 dark:text-emerald-300">
                  ✅ Connected to Live Mahabha MySQL (`u788415270_mahabha`)
                </p>
                <p className="mt-1 text-xs text-slate-700 dark:text-slate-300">
                  Found <strong>{legacyInfo.summary.receiversCount.toLocaleString('en-IN')} students</strong>,{' '}
                  <strong>{legacyInfo.summary.donationsCount.toLocaleString('en-IN')} donations</strong> totaling{' '}
                  <strong>₹{legacyInfo.summary.totalCollectionInr.toLocaleString('en-IN')}</strong>. Click to sync into this portal now.
                </p>
              </div>
              <button
                onClick={handleInstantLegacySync}
                disabled={syncingLegacy}
                className="rounded-xl bg-teal-700 px-5 py-2.5 text-xs font-bold text-white shadow hover:bg-teal-600 disabled:opacity-60 dark:bg-emerald-600 dark:hover:bg-emerald-500"
              >
                {syncingLegacy ? 'Syncing Real Data...' : 'Sync All Real Data Now'}
              </button>
            </div>
          )}

          {activeTab === 'overview' && (
            <OverviewAnalyticsSection
              metrics={m}
              topClassCode={String(dashboard.metrics ? (dashboard.metrics as Record<string, unknown>).topClassCode || '—' : '—')}
              dailyChart={dailyChart}
              recentPayments={recentPayments}
              onNavigateTab={(t) => setActiveTab(t as AdminTab)}
              onExportSummary={handleExportSummary}
            />
          )}

          {activeTab === 'class_rankings' && <ClassRankingsTab classRankings={classRankings} />}

          {activeTab === 'class_dashboard' && (
            <ClassDashboardTab classes={classesList} classRankings={classRankings} students={students} payments={payments} />
          )}

          {activeTab === 'donations' && (
            <AllDonationsTab
              payments={payments}
              classes={classesList}
              onViewReceipt={(r) => setActiveReceipt(r)}
              onReverse={handleReversePayment}
              onSendWhatsApp={(phone, donorId, paymentId) => handleQuickWhatsApp(phone, donorId, paymentId)}
            />
          )}

          {activeTab === 'class_collections' && (
            <ClassCollectionsMatrixTab classes={classesList} classMonthMatrix={classMonthMatrix} />
          )}

          {activeTab === 'students' && (
            <StudentsDirectoryTab
              students={students}
              classes={classesList}
              csrfToken={csrfToken}
              role={role}
              onRefresh={loadAll}
              onToast={showToast}
            />
          )}

          {activeTab === 'student_stats' && <StudentPerformanceTab receiverRankings={receiverRankings} />}

          {activeTab === 'whatsapp' && (
            <WhatsAppAutomationPanel
              csrfToken={csrfToken}
              providerStatus={waState.providerStatus}
              settings={waState.settings}
              stats={waState.stats}
              logs={waState.logs}
              classes={classesList}
              onRefresh={loadAll}
              onToast={showToast}
            />
          )}

          {activeTab === 'db_sync' && (
            <LegacyDatabaseSyncPanel csrfToken={csrfToken} onRefresh={loadAll} onToast={showToast} />
          )}

          {/* RECORD DONATION (FIFO & MANUAL + AUTO WHATSAPP) */}
          {activeTab === 'collect' && (
            <div className="mx-auto max-w-2xl rounded-3xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-[#10192D]">
              <h2 className="mb-4 text-base font-extrabold text-slate-900 dark:text-white">Record Contribution &amp; Execute Allocation</h2>
              <form onSubmit={handleRecordPayment} className="space-y-4 text-xs">
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                  <div>
                    <label className="mb-1 block font-bold">Select Donor</label>
                    <select
                      value={selectedDonorId}
                      onChange={(e) => setSelectedDonorId(e.target.value)}
                      className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 dark:border-slate-700 dark:bg-slate-900"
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
                      className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 font-bold dark:border-slate-700 dark:bg-slate-900"
                    />
                  </div>
                </div>

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                  <div>
                    <label className="mb-1 block font-bold">Payment Method</label>
                    <select
                      value={payMethod}
                      onChange={(e) => setPayMethod(e.target.value as typeof payMethod)}
                      className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 dark:border-slate-700 dark:bg-slate-900"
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
                          allocMode === 'FIFO'
                            ? 'bg-teal-700 text-white dark:bg-emerald-600'
                            : 'border border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-300'
                        }`}
                      >
                        FIFO (Auto Oldest)
                      </button>
                      <button
                        type="button"
                        onClick={() => setAllocMode('MANUAL')}
                        className={`rounded-xl py-2.5 font-bold ${
                          allocMode === 'MANUAL'
                            ? 'bg-teal-700 text-white dark:bg-emerald-600'
                            : 'border border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-300'
                        }`}
                      >
                        Manual Months
                      </button>
                    </div>
                  </div>
                </div>

                {allocMode === 'MANUAL' && selectedDonor && (
                  <div className="space-y-2 rounded-2xl border border-teal-200 bg-teal-50/50 p-4 dark:border-emerald-500/30 dark:bg-emerald-500/10">
                    <p className="font-bold text-teal-800 dark:text-emerald-300">Select Specific Months &amp; Exact Allocation Amounts:</p>
                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-5">
                      {selectedDonor.dues.map((due) => (
                        <div key={due.id} className="rounded-xl border border-slate-200 bg-white p-2 dark:border-slate-700 dark:bg-slate-900">
                          <span className="block font-bold">{due.month_name}</span>
                          <span className="text-[10px] text-slate-500 dark:text-slate-400">Bal: ₹{(due.balance_amount_paise / 100).toFixed(0)}</span>
                          <input
                            type="number"
                            min={0}
                            max={due.balance_amount_paise / 100}
                            disabled={due.balance_amount_paise === 0}
                            value={manualAmounts[due.id] || ''}
                            onChange={(e) => setManualAmounts({ ...manualAmounts, [due.id]: e.target.value })}
                            placeholder="0"
                            className="mt-1 w-full rounded border border-slate-200 bg-white px-1.5 py-1 text-xs dark:border-slate-700 dark:bg-slate-800"
                          />
                        </div>
                      ))}
                    </div>
                  </div>
                )}

                <div className="grid grid-cols-1 gap-3 rounded-2xl bg-slate-50 p-3 dark:bg-slate-900/60 sm:grid-cols-2">
                  <div>
                    <label className="mb-1 block text-[10px] font-bold text-slate-500 dark:text-slate-400">Optional Backdated Received Time</label>
                    <input
                      type="datetime-local"
                      value={backdateDate}
                      onChange={(e) => setBackdateDate(e.target.value)}
                      className="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 dark:border-slate-700 dark:bg-slate-800"
                    />
                  </div>
                  <div>
                    <label className="mb-1 block text-[10px] font-bold text-slate-500 dark:text-slate-400">Mandatory Reason if Backdated &gt; 24h</label>
                    <input
                      type="text"
                      value={backdateReason}
                      onChange={(e) => setBackdateReason(e.target.value)}
                      placeholder="Reason for backdated entry"
                      className="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 dark:border-slate-700 dark:bg-slate-800"
                    />
                  </div>
                </div>

                <button type="submit" className="w-full rounded-2xl bg-teal-700 py-3 font-bold text-white hover:bg-teal-600 dark:bg-emerald-600 dark:hover:bg-emerald-500">
                  Confirm Receipt, Allocate Atomically &amp; Auto-Send WhatsApp
                </button>
              </form>
            </div>
          )}

          {/* DONORS DIRECTORY */}
          {activeTab === 'donors' && (
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
              <div className="h-fit rounded-3xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-[#10192D] lg:col-span-4">
                <h3 className="mb-3 flex items-center gap-1.5 text-sm font-extrabold text-slate-900 dark:text-white">
                  <Plus className="h-4 w-4 text-teal-700 dark:text-emerald-400" /> Register New Donor
                </h3>
                <form onSubmit={handleCreateDonor} className="space-y-3 text-xs">
                  <input required value={newDonorName} onChange={(e) => setNewDonorName(e.target.value)} placeholder="Donor Full Name" className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-900" />
                  <input required value={newDonorWhatsapp} onChange={(e) => setNewDonorWhatsapp(e.target.value)} placeholder="WhatsApp Number (+91...)" className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-900" />
                  <input value={newDonorAddress} onChange={(e) => setNewDonorAddress(e.target.value)} placeholder="Place / Address" className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-900" />
                  <input required type="number" min={10} value={newDonorMonthly} onChange={(e) => setNewDonorMonthly(e.target.value)} placeholder="Monthly Commitment (₹)" className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-900" />
                  <button type="submit" className="w-full rounded-xl bg-teal-700 py-2.5 font-bold text-white hover:bg-teal-600 dark:bg-emerald-600 dark:hover:bg-emerald-500">
                    Create Donor &amp; 10 Monthly Dues
                  </button>
                </form>
              </div>

              <div className="space-y-4 lg:col-span-8">
                <div className="relative">
                  <Search className="absolute left-3.5 top-3 h-4 w-4 text-slate-400" />
                  <input
                    value={donorSearch}
                    onChange={(e) => setDonorSearch(e.target.value)}
                    placeholder="Search donors by name, donor code, or WhatsApp..."
                    className="w-full rounded-2xl border border-slate-200/80 bg-white py-2.5 pl-10 pr-4 text-xs shadow-sm dark:border-slate-800 dark:bg-[#10192D]"
                  />
                </div>
                {filteredDonors.map((d) => (
                  <div key={d.id} className="rounded-3xl border border-slate-200/80 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-[#10192D]">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
                      <div>
                        <span className="font-mono text-[10px] font-bold text-teal-700 dark:text-emerald-400">{d.donor_code}</span>
                        <h4 className="text-sm font-extrabold text-slate-900 dark:text-white">{d.name}</h4>
                        <p className="text-[11px] text-slate-500 dark:text-slate-400">
                          WhatsApp: {d.whatsapp} • {d.monthly_commitment_paise === 0 ? 'Plan: One Time Payment' : `Commitment: ₹${(d.monthly_commitment_paise / 100).toFixed(0)}/mo`}
                        </p>
                      </div>
                      <div className="flex items-center gap-3 text-right text-xs">
                        <div>
                          <span className="stat-number block font-bold text-emerald-600 dark:text-emerald-400">Paid: ₹{(d.total_paid_paise / 100).toFixed(0)}</span>
                          <span className="stat-number block font-bold text-amber-600 dark:text-amber-400">Due: ₹{(d.outstanding_dues_paise / 100).toFixed(0)}</span>
                          {d.unallocated_credit_paise > 0 && (
                            <span className="stat-number block font-bold text-teal-700 dark:text-teal-300">Credit: ₹{(d.unallocated_credit_paise / 100).toFixed(0)}</span>
                          )}
                        </div>
                        <button
                          onClick={() => handleQuickWhatsApp(d.whatsapp, d.id)}
                          className="inline-flex items-center gap-1 rounded-xl bg-emerald-600 px-3 py-2 text-[11px] font-bold text-white hover:bg-emerald-500"
                        >
                          <Send className="h-3 w-3" /> Remind WA
                        </button>
                      </div>
                    </div>
                    <div className="mt-3 grid grid-cols-5 gap-1.5 text-center text-[10px] sm:grid-cols-10">
                      {d.dues.map((due: any) => {
                        const isPaid = due.paid_amount_paise > 0;
                        const isOneTime = d.monthly_commitment_paise === 0;
                        const paidDateLabel =
                          isPaid && due.payment_date_utc
                            ? new Date(due.payment_date_utc).toLocaleDateString('en-IN', { day: '2-digit', month: 'short' })
                            : null;
                        return (
                          <div
                            key={due.id}
                            title={
                              isPaid
                                ? `${due.month_name}: Paid ₹${(due.paid_amount_paise / 100).toFixed(0)}${due.receipt_number ? ` • ${due.receipt_number}` : ''}${paidDateLabel ? ` • ${paidDateLabel}` : ''}`
                                : isOneTime
                                ? `${due.month_name}: One Time Payment`
                                : `${due.month_name}: Plan ₹${(due.due_amount_paise / 100).toFixed(0)}`
                            }
                            className={`rounded-lg p-1.5 font-bold ${
                              due.status === 'PAID'
                                ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300'
                                : due.status === 'PARTIAL'
                                ? 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300'
                                : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400'
                            }`}
                          >
                            <div>{due.month_name.slice(0, 3)}</div>
                            <div className="stat-number">
                              {isPaid
                                ? `₹${(due.paid_amount_paise / 100).toFixed(0)}`
                                : isOneTime
                                ? '—'
                                : `₹${(due.due_amount_paise / 100).toFixed(0)}`}
                            </div>
                            {paidDateLabel && (
                              <div className="mt-0.5 text-[8px] font-medium opacity-80">{paidDateLabel}</div>
                            )}
                            {isPaid && due.receipt_number && (
                              <div className="truncate font-mono text-[8px] opacity-75">{due.receipt_number}</div>
                            )}
                          </div>
                        );
                      })}
                    </div>
                  </div>
                ))}
              </div>
            </div>
          )}

          {/* VERIFY REQUESTS (3-STAGE CASH HANDOVERS + COMMITMENT REQUESTS) */}
          {activeTab === 'verify' && (
            <div className="space-y-6">
              {commitmentRequests.length > 0 && (
                <div className="rounded-3xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-[#10192D]">
                  <h3 className="mb-3 text-sm font-extrabold text-slate-900 dark:text-white">Donor Monthly Commitment Change Requests</h3>
                  <div className="space-y-2 text-xs">
                    {commitmentRequests.map((cr) => (
                      <div key={String(cr.id)} className="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-slate-100 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-900/60">
                        <div>
                          <span className="font-bold text-slate-900 dark:text-white">{String(cr.donor_name)}</span> ({String(cr.donor_code)}) •{' '}
                          <span>Requested: ₹{(Number(cr.requested_amount_paise) / 100).toFixed(0)}/mo from Month {String(cr.effective_from_month)}</span>
                          <p className="text-[11px] text-slate-500 dark:text-slate-400">Reason: {String(cr.reason || '')}</p>
                        </div>
                        <div className="flex items-center gap-2">
                          {cr.status === 'PENDING' && role === 'PROJECT_ADMIN' ? (
                            <>
                              <button
                                onClick={() => handleReviewCommitment(String(cr.id), true)}
                                className="rounded-lg bg-emerald-600 px-3 py-1.5 font-bold text-white"
                              >
                                Approve
                              </button>
                              <button
                                onClick={() => handleReviewCommitment(String(cr.id), false)}
                                className="rounded-lg border border-rose-200 bg-white px-3 py-1.5 font-bold text-rose-600 dark:border-rose-500/30 dark:bg-slate-800 dark:text-rose-400"
                              >
                                Reject
                              </button>
                            </>
                          ) : (
                            <span className="rounded-full border border-slate-200 bg-white px-2.5 py-0.5 text-[10px] font-bold dark:border-slate-700 dark:bg-slate-800">
                              {String(cr.status)}
                            </span>
                          )}
                        </div>
                      </div>
                    ))}
                  </div>
                </div>
              )}

              <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                {role === 'RECEIVER' && (
                  <div className="rounded-3xl border border-slate-200/80 bg-white p-5 dark:border-slate-800 dark:bg-[#10192D] lg:col-span-5">
                    <h3 className="mb-3 text-sm font-extrabold text-slate-900 dark:text-white">Stage 1: Receiver Cash Handover</h3>
                    <div className="space-y-2 text-xs">
                      {handoverData.unsubmittedCashPayments.map((cp) => (
                        <label key={String(cp.id)} className="flex items-center justify-between rounded-xl border border-slate-200 p-2.5 dark:border-slate-700">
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
                            <span>
                              {String(cp.receipt_number)} ({String(cp.donor_name)})
                            </span>
                          </div>
                          <span className="stat-number font-bold">₹{(Number(cp.total_amount_paise) / 100).toFixed(2)}</span>
                        </label>
                      ))}
                      {handoverData.unsubmittedCashPayments.length === 0 && (
                        <p className="text-slate-500 dark:text-slate-400">Zero unsubmitted cash receipts in hand.</p>
                      )}
                      <button
                        disabled={selectedHoPayments.length === 0}
                        onClick={handleSubmitReceiverHandover}
                        className="mt-2 w-full rounded-xl bg-teal-700 py-2.5 font-bold text-white disabled:opacity-50 dark:bg-emerald-600"
                      >
                        Submit Cash Handover to Class Leader
                      </button>
                    </div>
                  </div>
                )}

                <div className={`rounded-3xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-[#10192D] ${role === 'RECEIVER' ? 'lg:col-span-7' : 'lg:col-span-12'}`}>
                  <h3 className="mb-4 text-sm font-extrabold text-slate-900 dark:text-white">3-Stage Cash Handover Verification Ledger</h3>
                  <div className="space-y-3 text-xs">
                    {handoverData.handovers.map((h) => (
                      <div key={String(h.id)} className="rounded-2xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-900/60">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                          <div>
                            <span className="font-mono font-bold text-teal-700 dark:text-emerald-400">{String(h.handover_number)}</span> •{' '}
                            <strong>{String(h.receiver_name)}</strong> ({String(h.class_code)})
                            <p className="text-[11px] text-slate-500 dark:text-slate-400">
                              Submitted: ₹{(Number(h.submitted_amount_paise) / 100).toFixed(2)} at {(h.submittedAtIst as { full: string })?.full}
                            </p>
                          </div>
                          <span className="rounded-full border border-slate-200 bg-white px-3 py-1 font-bold text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                            {String(h.stage)}
                          </span>
                        </div>

                        {h.stage === 'RECEIVER_SUBMITTED' && ['CLASS_LEADER', 'PROJECT_ADMIN'].includes(role) && (
                          <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                            <input
                              type="number"
                              placeholder="Counted ₹"
                              value={verifyHoId === String(h.id) ? verifyCountedInr : ''}
                              onChange={(e) => {
                                setVerifyHoId(String(h.id));
                                setVerifyCountedInr(e.target.value);
                              }}
                              className="w-28 rounded-lg border border-slate-300 bg-white px-2 py-1 dark:border-slate-700 dark:bg-slate-800"
                            />
                            <input
                              type="text"
                              placeholder="Audit remarks (mandatory if discrepancy)"
                              value={verifyHoId === String(h.id) ? verifyRemarks : ''}
                              onChange={(e) => {
                                setVerifyHoId(String(h.id));
                                setVerifyRemarks(e.target.value);
                              }}
                              className="flex-1 rounded-lg border border-slate-300 bg-white px-2 py-1 dark:border-slate-700 dark:bg-slate-800"
                            />
                            <button onClick={() => handleVerifyLeaderHandover(true)} className="rounded-lg bg-emerald-600 px-3 py-1.5 font-bold text-white">
                              Verify Physical Cash
                            </button>
                          </div>
                        )}

                        {h.stage === 'LEADER_VERIFIED' && role === 'PROJECT_ADMIN' && (
                          <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                            <input
                              type="text"
                              value={depositBankRef}
                              onChange={(e) => setDepositBankRef(e.target.value)}
                              placeholder="Bank Ref"
                              className="rounded-lg border border-slate-300 bg-white px-2 py-1 dark:border-slate-700 dark:bg-slate-800"
                            />
                            <input
                              type="text"
                              value={depositSlipNo}
                              onChange={(e) => setDepositSlipNo(e.target.value)}
                              placeholder="Deposit Slip No"
                              className="rounded-lg border border-slate-300 bg-white px-2 py-1 dark:border-slate-700 dark:bg-slate-800"
                            />
                            <button onClick={() => handleAdminDeposit(String(h.id))} className="rounded-lg bg-teal-700 px-3 py-1.5 font-bold text-white dark:bg-emerald-600">
                              Confirm Stage 3 Bank Deposit
                            </button>
                          </div>
                        )}
                      </div>
                    ))}
                    {handoverData.handovers.length === 0 && <p className="text-slate-400">No cash handovers awaiting verification.</p>}
                  </div>
                </div>
              </div>
            </div>
          )}

          {/* CASHFREE GATEWAY */}
          {activeTab === 'cashfree' && (
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
              <div className="space-y-4 rounded-3xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-[#10192D] lg:col-span-6">
                <h2 className="text-base font-extrabold text-slate-900 dark:text-white">Cashfree Payment Gateway (Sandbox &amp; Production)</h2>
                <p className="text-xs text-slate-600 dark:text-slate-300">
                  All Cashfree orders are generated strictly on the backend using server-side credentials. Online contributions are NEVER marked paid from redirect URLs — confirmation occurs exclusively via HMAC-SHA256 verified webhooks or Cashfree server verification, which also triggers auto-WhatsApp receipts.
                </p>
                <div className="grid grid-cols-2 gap-2 text-xs">
                  <select
                    value={selectedDonorId}
                    onChange={(e) => setSelectedDonorId(e.target.value)}
                    className="rounded-xl border border-slate-200 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-900"
                  >
                    {donors.map((d) => (
                      <option key={d.id} value={d.id}>
                        {d.name} ({d.donor_code})
                      </option>
                    ))}
                  </select>
                  <input
                    type="number"
                    min={1}
                    value={payAmountInr}
                    onChange={(e) => setPayAmountInr(e.target.value)}
                    placeholder="Amount (₹)"
                    className="rounded-xl border border-slate-200 bg-white px-3 py-2 font-bold dark:border-slate-700 dark:bg-slate-900"
                  />
                </div>
                <button
                  disabled={!selectedDonorId}
                  onClick={() => handleCreateCashfreeOrder(selectedDonorId, Number(payAmountInr || 500))}
                  className="rounded-xl bg-teal-700 px-5 py-2.5 text-xs font-bold text-white disabled:opacity-50 dark:bg-emerald-600"
                >
                  Create Cashfree Order (₹{payAmountInr || 500})
                </button>
                {cfOrderResult && (
                  <pre className="overflow-x-auto rounded-2xl bg-slate-950 p-4 text-[11px] text-emerald-300">
                    {JSON.stringify(cfOrderResult, null, 2)}
                  </pre>
                )}
              </div>

              <div className="space-y-3 rounded-3xl border border-slate-200/80 bg-white p-6 text-xs shadow-sm dark:border-slate-800 dark:bg-[#10192D] lg:col-span-6">
                <h3 className="text-sm font-extrabold text-slate-900 dark:text-white">Cashfree Merchant KYC &amp; Approval Checklist</h3>
                <p className="text-slate-500 dark:text-slate-400">All mandatory public compliance pages are live on your domain for Cashfree onboarding verification:</p>
                <ul className="space-y-2 text-[11px]">
                  {[
                    { label: 'About Us', href: '/about' },
                    { label: 'Privacy Policy', href: '/privacy-policy' },
                    { label: 'Terms & Conditions', href: '/terms' },
                    { label: 'Refund & Cancellation Policy', href: '/refund-policy' },
                    { label: 'Contact & Grievance Office', href: '/contact' },
                  ].map((item) => (
                    <li
                      key={item.href}
                      className="flex items-center justify-between rounded-xl border border-emerald-200/80 bg-emerald-50/50 px-3 py-2 dark:border-emerald-500/25 dark:bg-emerald-500/10"
                    >
                      <span className="font-bold text-emerald-800 dark:text-emerald-300">✅ {item.label}</span>
                      <a href={item.href} target="_blank" rel="noreferrer" className="font-mono text-teal-700 underline dark:text-emerald-300">
                        https://app.ihyaussunna.in{item.href}
                      </a>
                    </li>
                  ))}
                </ul>
                <div className="space-y-1 rounded-xl border border-slate-200 bg-slate-50 p-3 text-[11px] dark:border-slate-800 dark:bg-slate-900/60">
                  <p>
                    <strong>Webhook URL (Cashfree v2023-08-01):</strong>{' '}
                    <code>https://app.ihyaussunna.in/api/webhooks/cashfree</code>
                  </p>
                  <p>
                    <strong>Env Variables Required for Live PG:</strong>{' '}
                    <code>CASHFREE_ENV=production</code>, <code>CASHFREE_APP_ID</code>, <code>CASHFREE_SECRET_KEY</code>, <code>CASHFREE_WEBHOOK_SECRET</code>
                  </p>
                </div>
              </div>
            </div>
          )}
        </main>
      </div>
    </div>
  );
}
