import React from 'react';
import PublicComplianceShell from '@/components/PublicComplianceShell';

export default function ContactPage() {
  return (
    <PublicComplianceShell
      title="Contact Us & Grievance Redressal"
      subtitle="Official administrative support for donors, students, and payment verification."
    >
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div className="rounded-2xl border border-slate-200 bg-slate-50 p-5">
          <h2 className="text-sm font-extrabold text-[#0B4C8C]">Registered Organization Address</h2>
          <p className="mt-2 text-xs leading-relaxed text-slate-700">
            <strong>Ihyaussunna Markaz Students&apos; Union (IMSU)</strong>
            <br />
            AL MAHABAH Administrative Office
            <br />
            Markaz Campus, Karanthur
            <br />
            Kozhikode, Kerala – 673571, India
          </p>
        </div>

        <div className="rounded-2xl border border-slate-200 bg-slate-50 p-5">
          <h2 className="text-sm font-extrabold text-[#0B4C8C]">Direct Support &amp; Grievance Officer</h2>
          <ul className="mt-2 space-y-1.5 text-xs text-slate-700">
            <li>
              <strong>Official Helpline / WhatsApp:</strong> +91 70251 68063
            </li>
            <li>
              <strong>Email:</strong>{' '}
              <a href="mailto:admin@ihyaussunna.in" className="font-bold text-[#0B4C8C] underline">
                admin@ihyaussunna.in
              </a>
            </li>
            <li>
              <strong>Support Hours:</strong> Monday – Saturday, 9:00 AM to 6:00 PM IST
            </li>
            <li>
              <strong>Grievance Response SLA:</strong> Within 48 working hours
            </li>
          </ul>
        </div>
      </div>

      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">Payment &amp; Receipt Inquiries</h2>
        <p>
          For any online Cashfree UPI/Card transaction inquiries or duplicate-debit refund requests, please quote your Cashfree Order ID (<code>ORD-...</code>) or Receipt Number (<code>MHB-...</code>) when contacting us.
        </p>
      </section>
    </PublicComplianceShell>
  );
}
