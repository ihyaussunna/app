import React from 'react';
import PublicComplianceShell from '@/components/PublicComplianceShell';

export default function PrivacyPolicyPage() {
  return (
    <PublicComplianceShell
      title="Privacy Policy"
      subtitle="Last Updated: December 2026 • Applicable to app.ihyaussunna.in & AL MAHABAH Services"
    >
      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">1. Information We Collect</h2>
        <p>
          Ihyaussunna Markaz Students&apos; Union (IMSU) collects only information strictly necessary to manage donor pledges, generate verifiable donation receipts, and operate authorized student-union accounts:
        </p>
        <ul className="list-disc space-y-1 pl-5">
          <li>Donor name, mobile/WhatsApp phone number, optional email address, and residential place/address.</li>
          <li>Contribution amounts, academic-month allocation records (June–March), receipt numbers, and payment gateway references.</li>
          <li>Authorized staff/student campaigner audit logs (IP address, login timestamps, role boundaries).</li>
        </ul>
      </section>

      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">2. Payment Gateway Security (Cashfree PCI-DSS Compliance)</h2>
        <p>
          All online payments (UPI, Cards, NetBanking) are processed directly through <strong>Cashfree Payments India Pvt. Ltd.</strong>, a PCI-DSS certified payment aggregator.{' '}
          <strong>We never collect, view, or store your debit/credit card numbers, CVV, NetBanking credentials, or UPI PINs on our servers.</strong>
        </p>
      </section>

      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">3. WhatsApp Notifications &amp; Data Protection</h2>
        <p>
          Donor WhatsApp numbers are used exclusively for delivering official contribution receipts, verified monthly statement reminders, and institutional AL MAHABAH updates via Meta WhatsApp Cloud API. Passwords are protected with Argon2id cryptographic hashing and all web traffic is encrypted via HTTPS/TLS.
        </p>
      </section>

      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">4. Data Retention &amp; Contact</h2>
        <p>
          Financial ledger and receipt audit entries are retained for institutional transparency and accounting verification. To request correction or removal of personal contact details, email{' '}
          <a href="mailto:admin@ihyaussunna.in" className="font-bold text-[#0B4C8C] underline">
            admin@ihyaussunna.in
          </a>{' '}
          or call <strong>+91 70251 68063</strong>.
        </p>
      </section>
    </PublicComplianceShell>
  );
}
