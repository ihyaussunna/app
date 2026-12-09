import React from 'react';
import PublicComplianceShell from '@/components/PublicComplianceShell';

export default function RefundPolicyPage() {
  return (
    <PublicComplianceShell
      title="Refund & Cancellation Policy"
      subtitle="Last Updated: December 2026 • Donation & Contribution Refund Terms"
    >
      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">1. Voluntary Contribution Policy</h2>
        <p>
          Contributions made to <strong>AL MAHABAH</strong> (Ihyaussunna Markaz Students&apos; Union) are voluntary charitable donations used for student welfare and educational activities. Once a donation is successfully verified and an official receipt is issued, it is generally <strong>non-refundable and non-cancellable</strong>.
        </p>
      </section>

      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">2. Duplicate or Erroneous Transactions</h2>
        <p>
          We honor full refunds in verified cases of:
        </p>
        <ul className="list-disc space-y-1 pl-5">
          <li>Duplicate payment deduction for the same pledge or receipt due to network/gateway retry.</li>
          <li>Accidental erroneous debit or technical transaction failure where funds were debited without corresponding allocation.</li>
        </ul>
      </section>

      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">3. How to Request a Refund &amp; Processing Timeline</h2>
        <p>
          To request a refund or cancellation review, please contact our administration within <strong>7 calendar days</strong> of the transaction with your Donor Name, Cashfree Order ID / UTR / Receipt Number, and registered WhatsApp number:
        </p>
        <ul className="list-disc space-y-1 pl-5">
          <li>Email: <a href="mailto:admin@ihyaussunna.in" className="font-bold text-[#0B4C8C] underline">admin@ihyaussunna.in</a></li>
          <li>Phone / WhatsApp Support: <strong>+91 70251 68063</strong></li>
        </ul>
        <p>
          Upon verification by the Finance Committee, approved refunds are processed back exclusively to the <strong>original source payment method / bank account within 5 to 7 working days</strong> (subject to banking settlement timelines), and the corresponding voucher is cleanly reversed in our immutable audit ledger.
        </p>
      </section>
    </PublicComplianceShell>
  );
}
