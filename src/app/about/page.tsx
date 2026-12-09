import React from 'react';
import PublicComplianceShell from '@/components/PublicComplianceShell';

export default function AboutPage() {
  return (
    <PublicComplianceShell
      title="About Ihyaussunna Markaz Students' Union (IMSU) & AL MAHABAH"
      subtitle="Transparent educational welfare, student leadership, and community donation governance."
    >
      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">Institutional Identity</h2>
        <p>
          <strong>IHYAUSSUNNA</strong> is the official central digital platform of{' '}
          <strong>Ihyaussunna Markaz Students&apos; Union (IMSU)</strong>, operated for academic, cultural, literary, and charitable student welfare activities under the Markaz campus community in Karanthur, Kozhikode, Kerala, India.
        </p>
      </section>

      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">AL MAHABAH Welfare &amp; Monthly Sponsorship Program</h2>
        <p>
          <strong>AL MAHABAH</strong> (<em>&ldquo;Connecting Hearts, Spreading Smiles&rdquo;</em>) is IMSU&apos;s flagship 10-month academic welfare initiative (June to March). Voluntary community sponsors pledge monthly contributions (INR ₹100, ₹200, ₹500, ₹1,000, or custom one-time amounts) to fund student educational support, hostel welfare, and community relief.
        </p>
        <ul className="list-disc space-y-1 pl-5 text-xs sm:text-sm">
          <li>Every contribution generates an immutable digital voucher &amp; publicly verifiable QR receipt at <code>/verify</code>.</li>
          <li>All transactions are denominated strictly in <strong>Indian Rupees (INR ₹)</strong>.</li>
          <li>Online UPI, NetBanking, and Card contributions are processed securely via <strong>Cashfree Payments</strong>.</li>
        </ul>
      </section>

      <section className="space-y-2">
        <h2 className="text-base font-extrabold text-slate-900">Official Registered Programs</h2>
        <ul className="list-disc space-y-1 pl-5 text-xs sm:text-sm">
          <li><strong>AL MAHABAH</strong> (<code>mahabha.ihyaussunna.in</code>) — Educational Welfare &amp; Sponsorship Portal</li>
          <li><strong>QUAF</strong> (<code>quaf.ihyaussunna.in</code>) — Cultural Festival Management Module</li>
          <li><strong>Globeats</strong> (<code>globeats.ihyaussunna.in</code>) — Digital Literary &amp; Magazine Platform</li>
        </ul>
      </section>
    </PublicComplianceShell>
  );
}
