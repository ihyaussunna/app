'use client';

import { useEffect, useState } from 'react';
import { useParams } from 'next/navigation';
import { CheckCircle2, CreditCard, ShieldCheck } from 'lucide-react';

interface DueItem {
  id: string;
  month_index: number;
  month_name: string;
  due_amount_paise: number;
  paid_amount_paise: number;
  balance_amount_paise: number;
  status: string;
  receipt_number?: string | null;
  payment_date_utc?: string | null;
}

interface DonorSummary {
  id: string;
  donor_code: string;
  name: string;
  whatsapp: string;
  monthly_commitment_paise: number;
  outstanding_dues_paise: number;
  total_paid_paise: number;
}

export default function PublicDonorPortalPage() {
  const params = useParams<{ token: string }>();
  const token = params?.token || '';
  const [donor, setDonor] = useState<DonorSummary | null>(null);
  const [dues, setDues] = useState<DueItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [paying, setPaying] = useState(false);
  const [payMessage, setPayMessage] = useState<string | null>(null);

  useEffect(() => {
    if (!token) return;
    fetch(`/api/public/donor/${encodeURIComponent(token)}`)
      .then(async (res) => {
        const data = await res.json();
        if (!res.ok) throw new Error(data.error || 'Could not load donor details');
        setDonor(data.donor);
        setDues(data.dues || []);
      })
      .catch((err: unknown) => {
        setError(err instanceof Error ? err.message : 'Unable to load portal');
      })
      .finally(() => setLoading(false));
  }, [token]);

  async function handlePayDue(amountInr: number, monthlyDueId?: string) {
    if (!token || amountInr <= 0) return;
    setPaying(true);
    setPayMessage(null);
    try {
      const res = await fetch(`/api/public/donor/${encodeURIComponent(token)}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ amountInr, monthlyDueId }),
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data.error || 'Payment initialization failed');
      if (data.paymentLink) {
        window.location.href = data.paymentLink;
        return;
      }
      setPayMessage(`Order ${data.orderId} created. Complete payment via Cashfree.`);
    } catch (err: unknown) {
      setPayMessage(err instanceof Error ? err.message : 'Payment error');
    } finally {
      setPaying(false);
    }
  }

  if (loading) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-slate-950 text-sm text-slate-300">
        Loading your AL MAHABAH ledger...
      </div>
    );
  }

  if (error || !donor) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-slate-950 p-6 text-center">
        <div className="max-w-md rounded-3xl border border-slate-800 bg-slate-900 p-8">
          <h1 className="text-lg font-bold text-white">Donor Portal Unavailable</h1>
          <p className="mt-2 text-xs text-slate-400">{error || 'Invalid or expired link.'}</p>
        </div>
      </div>
    );
  }

  const isOneTime = donor.monthly_commitment_paise === 0;

  return (
    <div className="min-h-screen bg-slate-950 px-4 py-8 text-slate-100">
      <div className="mx-auto max-w-3xl space-y-6">
        <div className="rounded-3xl border border-slate-800 bg-slate-900/90 p-6 shadow-xl">
          <div className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-800 pb-4">
            <div>
              <span className="font-mono text-xs font-bold text-emerald-400">{donor.donor_code}</span>
              <h1 className="mt-1 text-2xl font-extrabold text-white">{donor.name}</h1>
              <p className="text-xs text-slate-400">
                AL MAHABAH • {isOneTime ? 'One Time Payment' : `Monthly Plan: ₹${(donor.monthly_commitment_paise / 100).toFixed(0)}/mo`}
              </p>
            </div>
            <div className="text-right">
              <div className="text-sm font-bold text-emerald-400">
                Paid: ₹{(donor.total_paid_paise / 100).toFixed(0)}
              </div>
              <div className="text-sm font-bold text-amber-400">
                Due: ₹{(donor.outstanding_dues_paise / 100).toFixed(0)}
              </div>
            </div>
          </div>

          <div className="mt-5 grid grid-cols-2 gap-2 text-center text-xs sm:grid-cols-5">
            {dues.map((due) => {
              const isPaid = due.paid_amount_paise > 0;
              const paidDateLabel =
                isPaid && due.payment_date_utc
                  ? new Date(due.payment_date_utc).toLocaleDateString('en-IN', { day: '2-digit', month: 'short' })
                  : null;
              return (
                <div
                  key={due.id}
                  className={`rounded-2xl border p-3 ${
                    due.status === 'PAID'
                      ? 'border-emerald-500/30 bg-emerald-500/15 text-emerald-200'
                      : due.status === 'PARTIAL'
                      ? 'border-amber-500/30 bg-amber-500/15 text-amber-200'
                      : 'border-slate-800 bg-slate-950/70 text-slate-400'
                  }`}
                >
                  <div className="font-bold">{due.month_name.slice(0, 3)}</div>
                  <div className="mt-1 text-sm font-extrabold">
                    {isPaid
                      ? `₹${(due.paid_amount_paise / 100).toFixed(0)}`
                      : isOneTime
                      ? '—'
                      : `₹${(due.due_amount_paise / 100).toFixed(0)}`}
                  </div>
                  {paidDateLabel && <div className="mt-0.5 text-[10px] opacity-80">{paidDateLabel}</div>}
                  {isPaid && due.receipt_number && (
                    <div className="mt-0.5 truncate font-mono text-[10px] opacity-75">{due.receipt_number}</div>
                  )}
                </div>
              );
            })}
          </div>

          {donor.outstanding_dues_paise > 0 && !isOneTime && (
            <div className="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-emerald-500/30 bg-emerald-500/10 p-4">
              <div>
                <p className="text-sm font-bold text-white">
                  Outstanding Balance: ₹{(donor.outstanding_dues_paise / 100).toFixed(0)}
                </p>
                <p className="text-xs text-slate-300">Pay securely via UPI, Card, or NetBanking (Cashfree)</p>
              </div>
              <button
                type="button"
                disabled={paying}
                onClick={() => handlePayDue(donor.outstanding_dues_paise / 100)}
                className="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-500 disabled:opacity-50"
              >
                <CreditCard className="h-4 w-4" />
                {paying ? 'Initializing...' : `Pay ₹${(donor.outstanding_dues_paise / 100).toFixed(0)} Now`}
              </button>
            </div>
          )}

          {donor.outstanding_dues_paise === 0 && (
            <div className="mt-6 flex items-center gap-2 rounded-2xl border border-emerald-500/30 bg-emerald-500/10 p-4 text-xs font-bold text-emerald-300">
              <CheckCircle2 className="h-4 w-4" />
              All monthly commitments are up to date. JazakAllah Khair!
            </div>
          )}

          {payMessage && (
            <p className="mt-3 text-xs font-medium text-amber-300">{payMessage}</p>
          )}
        </div>

        <div className="flex items-center justify-center gap-2 text-[11px] text-slate-500">
          <ShieldCheck className="h-3.5 w-3.5 text-emerald-500" />
          Secured by IHYAUSSUNNA Central Platform • Cashfree Verified
        </div>
      </div>
    </div>
  );
}
