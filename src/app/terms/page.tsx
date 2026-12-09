import React from 'react';
import PublicComplianceShell from '@/components/PublicComplianceShell';

export default function TermsPage() {
  return (
    <PublicComplianceShell
      title="Terms & Conditions"
      subtitle="Last Updated: December 2026 • Ihyaussunna Markaz Students' Union (IMSU)"
    >
      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">1. Acceptance of Terms</h2>
        <p>
          By accessing <code>https://app.ihyaussunna.in</code> or making a voluntary contribution towards the AL MAHABAH welfare program, you agree to these Terms &amp; Conditions.
        </p>
      </section>

      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">2. Voluntary Contributions &amp; Receipts</h2>
        <p>
          All contributions submitted through authorized student campaigners, UPI, or Cashfree Payment Gateway are voluntary charitable contributions denominated in <strong>INR (₹)</strong> supporting student educational and welfare initiatives under IMSU. Every confirmed payment issues an official receipt verifiable online at{' '}
          <code>/verify</code>.
        </p>
      </section>

      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">3. Payment Confirmation Policy</h2>
        <p>
          Online Cashfree payments are reconciled strictly through cryptographically signed server-to-server webhooks and Cashfree order verification APIs. Incomplete or pending gateway sessions do not constitute settled contributions until verified by Cashfree.
        </p>
      </section>

      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">4. Account Security &amp; Jurisdiction</h2>
        <p>
          Staff, Class Leader, and Receiver accounts are strictly bound by role-based access controls and immutable audit logs. Unauthorized access attempts or misuse are prohibited. Any disputes are subject to the jurisdiction of courts in Kozhikode, Kerala, India.
        </p>
      </section>
    </PublicComplianceShell>
  );
}
