'use client';

import React, { useEffect, useState } from 'react';
import Link from 'next/link';
import {
  ShieldCheck,
  ArrowRight,
  Globe,
  BookOpen,
  HeartHandshake,
  Sparkles,
  Newspaper,
  Mail,
  Phone,
  MapPin,
  Lock,
  CheckCircle2,
  Clock,
} from 'lucide-react';

interface PublicProject {
  id: string;
  slug: string;
  name: string;
  tagline: string;
  description_en: string;
  description_ml: string;
  module_status: string;
  route_prefix: string;
}

interface Announcement {
  id: string;
  project_slug: string | null;
  title_en: string;
  title_ml: string;
  summary_en: string;
  summary_ml: string;
  category: string;
}

export default function InstitutionalHomePage() {
  const [lang, setLang] = useState<'en' | 'ml'>('en');
  const [projects, setProjects] = useState<PublicProject[]>([]);
  const [announcements, setAnnouncements] = useState<Announcement[]>([]);

  useEffect(() => {
    fetch('/api/public/overview')
      .then((r) => r.json())
      .then((data) => {
        if (Array.isArray(data.projects)) setProjects(data.projects);
        if (Array.isArray(data.announcements)) setAnnouncements(data.announcements);
      })
      .catch(() => {});
  }, []);

  const t = {
    brandSub:
      lang === 'ml'
        ? 'ഇഹ്‌യാഉസ്സുന്ന മർകസ് സ്റ്റുഡന്റ്സ് യൂണിയൻ'
        : "Ihyaussunna Markaz Students' Union",
    heroBadge:
      lang === 'ml' ? 'സെൻട്രൽ ഡിജിറ്റൽ പ്ലാറ്റ്‌ഫോം' : 'Official Institutional Platform',
    heroTitle:
      lang === 'ml'
        ? 'ഇഹ്‌യാഉസ്സുന്ന സംരംഭങ്ങൾക്കായി ഒരു ഏകീകൃത ഡിജിറ്റൽ സംവിധാനം'
        : 'One Unified Digital Ecosystem for Ihyaussunna Initiatives',
    heroDesc:
      lang === 'ml'
        ? 'അൽ-മഹബ്ബ, ഖാഫ്, ഗ്ലോബീറ്റ്സ് എന്നീ ഔദ്യോഗിക പദ്ധതികളെ സുരക്ഷിതവും സുതാര്യവുമായ ഒരൊറ്റ കേന്ദ്ര പ്ലാറ്റ്‌ഫോമിലൂടെ ഏകോപിപ്പിക്കുന്നു.'
        : 'Empowering institutional transparency, student welfare fundraising, cultural coordination, and literary publishing through a centralized, security-first platform.',
    portalCta: lang === 'ml' ? 'പോർട്ടൽ ലോഗിൻ (SSO)' : 'Portal Login (SSO)',
    verifyCta: lang === 'ml' ? 'റസീപ്റ്റ് പരിശോധിക്കുക' : 'Verify Receipt',
    missionTitle: lang === 'ml' ? 'ഞങ്ങളുടെ ദൗത്യം' : 'Mission & Institutional Governance',
    missionBody:
      lang === 'ml'
        ? 'കേവലമൊരു പ്രോജക്റ്റ് പോർട്ടലിനപ്പുറം, സംഘടനയുടെ സാമ്പത്തിക സുതാര്യതയും ദാതാക്കളുമായുള്ള വിശ്വാസവും ഉറപ്പുവരുത്തുന്ന ആധുനിക ഭരണസംവിധാനമാണിത്.'
        : 'Built around strict financial accountability, separated cash custody stages, cryptographic verification, and unified central access governance for every official project.',
    projectsTitle: lang === 'ml' ? 'ഔദ്യോഗിക പദ്ധതികൾ' : 'Official Ihyaussunna Projects',
    newsTitle: lang === 'ml' ? 'വാർത്തകളും അറിയിപ്പുകളും' : 'News & Announcements',
    galleryTitle: lang === 'ml' ? 'മീഡിയ ഗാലറി' : 'Institutional Media Gallery',
    contactTitle: lang === 'ml' ? 'ബന്ധപ്പെടുക' : 'Contact Administration',
  };

  return (
    <div className="min-h-screen bg-slate-50 text-slate-900">
      {/* HEADER (Isolated Public Surface) */}
      <header className="sticky top-0 z-40 border-b border-slate-200/80 bg-white/95 backdrop-blur-md">
        <div className="mx-auto flex max-w-7xl items-center justify-between px-4 py-3.5 sm:px-6 lg:px-8">
          <div className="flex items-center gap-3">
            <img
              src="/uploads/markaz_logo.png"
              alt="Markaz Logo"
              className="h-10 w-10 rounded-xl border border-slate-100 bg-white object-contain p-1 shadow-sm"
            />
            <div>
              <h1 className="text-base font-extrabold tracking-tight text-[#0B4C8C] sm:text-lg">
                IHYAUSSUNNA
              </h1>
              <p className={`text-[11px] font-medium text-slate-500 ${lang === 'ml' ? 'font-malayalam' : ''}`}>
                {t.brandSub}
              </p>
            </div>
          </div>

          <nav className="hidden items-center gap-6 text-xs font-semibold text-slate-600 md:flex">
            <a href="#projects" className="hover:text-[#0B4C8C]">
              Projects
            </a>
            <a href="#news" className="hover:text-[#0B4C8C]">
              News
            </a>
            <a href="#gallery" className="hover:text-[#0B4C8C]">
              Gallery
            </a>
            <Link href="/verify" className="hover:text-[#0B4C8C]">
              Verify Receipt
            </Link>
            <a href="#contact" className="hover:text-[#0B4C8C]">
              Contact
            </a>
          </nav>

          <div className="flex items-center gap-2.5">
            <button
              onClick={() => setLang(lang === 'en' ? 'ml' : 'en')}
              className="flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:border-[#166EB4] hover:text-[#0B4C8C]"
            >
              <Globe className="h-3.5 w-3.5 text-[#166EB4]" />
              <span>{lang === 'en' ? 'മലയാളം' : 'English'}</span>
            </button>

            <Link
              href="/login"
              className="flex items-center gap-1.5 rounded-full bg-[#0B4C8C] px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-[#166EB4]"
            >
              <Lock className="h-3.5 w-3.5" />
              <span className={lang === 'ml' ? 'font-malayalam' : ''}>{t.portalCta}</span>
            </Link>
          </div>
        </div>
      </header>

      {/* HERO SECTION */}
      <section className="relative overflow-hidden bg-gradient-to-br from-[#0B4C8C] via-[#166EB4] to-[#2B8AC4] py-16 text-white sm:py-24">
        <div className="mx-auto grid max-w-7xl items-center gap-10 px-4 sm:px-6 lg:grid-cols-12 lg:px-8">
          <div className="space-y-6 lg:col-span-7">
            <span className="inline-flex items-center gap-2 rounded-full border border-white/25 bg-white/10 px-3.5 py-1 text-xs font-semibold backdrop-blur-sm">
              <ShieldCheck className="h-4 w-4 text-[#48AEE0]" />
              <span className={lang === 'ml' ? 'font-malayalam' : ''}>{t.heroBadge}</span>
            </span>

            <h2 className={`text-3xl font-extrabold leading-tight tracking-tight sm:text-5xl ${lang === 'ml' ? 'font-malayalam' : ''}`}>
              {t.heroTitle}
            </h2>

            <p className={`max-w-2xl text-sm leading-relaxed text-blue-50/90 sm:text-base ${lang === 'ml' ? 'font-malayalam' : ''}`}>
              {t.heroDesc}
            </p>

            <div className="flex flex-wrap gap-3 pt-2">
              <Link
                href="/login"
                className="inline-flex items-center gap-2 rounded-2xl bg-white px-6 py-3 text-sm font-bold text-[#0B4C8C] shadow-lg transition hover:bg-blue-50"
              >
                <span className={lang === 'ml' ? 'font-malayalam' : ''}>{t.portalCta}</span>
                <ArrowRight className="h-4 w-4" />
              </Link>
              <Link
                href="/verify"
                className="inline-flex items-center gap-2 rounded-2xl border border-white/30 bg-white/10 px-6 py-3 text-sm font-bold text-white backdrop-blur-sm transition hover:bg-white/20"
              >
                <CheckCircle2 className="h-4 w-4 text-[#48AEE0]" />
                <span className={lang === 'ml' ? 'font-malayalam' : ''}>{t.verifyCta}</span>
              </Link>
            </div>
          </div>

          <div className="lg:col-span-5">
            <div className="rounded-3xl border border-white/20 bg-white/10 p-6 backdrop-blur-md">
              <div className="mb-4 flex items-center justify-between border-b border-white/15 pb-3">
                <span className="text-xs font-bold uppercase tracking-wider text-blue-100">
                  Institutional Trust Pillar
                </span>
                <span className="rounded-full bg-emerald-400/20 px-2.5 py-0.5 text-[10px] font-bold text-emerald-200">
                  Zero Cross-Project Leakage
                </span>
              </div>
              <h3 className={`mb-2 text-lg font-bold ${lang === 'ml' ? 'font-malayalam' : ''}`}>
                {t.missionTitle}
              </h3>
              <p className={`text-xs leading-relaxed text-blue-50/90 ${lang === 'ml' ? 'font-malayalam' : ''}`}>
                {t.missionBody}
              </p>
              <div className="mt-5 grid grid-cols-3 gap-2.5 text-center">
                <div className="rounded-2xl bg-white/10 p-3">
                  <p className="text-lg font-extrabold">3</p>
                  <p className="text-[10px] text-blue-100">Registered Modules</p>
                </div>
                <div className="rounded-2xl bg-white/10 p-3">
                  <p className="text-lg font-extrabold">SSO</p>
                  <p className="text-[10px] text-blue-100">Argon2id + MFA</p>
                </div>
                <div className="rounded-2xl bg-white/10 p-3">
                  <p className="text-lg font-extrabold">100%</p>
                  <p className="text-[10px] text-blue-100">Audit Logged</p>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>

      {/* OFFICIAL PROJECT DIRECTORY */}
      <section id="projects" className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
        <div className="mb-10 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
          <div>
            <span className="text-xs font-bold uppercase tracking-wider text-[#166EB4]">
              Central Project Registry
            </span>
            <h2 className={`mt-1 text-2xl font-extrabold text-slate-900 sm:text-3xl ${lang === 'ml' ? 'font-malayalam' : ''}`}>
              {t.projectsTitle}
            </h2>
          </div>
          <p className="max-w-md text-xs text-slate-500">
            Strictly scoped under Ihyaussunna governance. Access is granted per project assignment after central SSO login.
          </p>
        </div>

        <div className="grid grid-cols-1 gap-6 md:grid-cols-3">
          {projects.map((p) => {
            const isActive = p.module_status === 'ACTIVE';
            const icon =
              p.slug === 'al-mahabah' ? (
                <HeartHandshake className="h-6 w-6 text-[#0B4C8C]" />
              ) : p.slug === 'quaf' ? (
                <Sparkles className="h-6 w-6 text-amber-600" />
              ) : (
                <BookOpen className="h-6 w-6 text-indigo-600" />
              );

            return (
              <div
                key={p.id}
                className="flex flex-col justify-between rounded-3xl border border-slate-200 bg-white p-6 shadow-sm transition hover:border-[#48AEE0] hover:shadow-md"
              >
                <div>
                  <div className="mb-4 flex items-center justify-between">
                    <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-50 border border-slate-100">
                      {icon}
                    </div>
                    <span
                      className={`inline-flex items-center gap-1 rounded-full px-3 py-1 text-[10px] font-bold ${
                        isActive
                          ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                          : 'bg-amber-50 text-amber-700 border border-amber-200'
                      }`}
                    >
                      {isActive ? <CheckCircle2 className="h-3 w-3" /> : <Clock className="h-3 w-3" />}
                      {isActive ? 'OPERATIONAL MODULE' : 'AUDIT PENDING'}
                    </span>
                  </div>

                  {p.slug === 'al-mahabah' && (
                    <img
                      src="/uploads/mahabba_logo.png"
                      alt="AL MAHABAH Logo"
                      className="mb-3 h-10 object-contain"
                    />
                  )}

                  <h3 className="text-xl font-extrabold text-slate-900">{p.name}</h3>
                  <p className="mt-0.5 text-xs font-semibold text-[#166EB4]">{p.tagline}</p>
                  <p
                    className={`mt-3 text-xs leading-relaxed text-slate-600 ${
                      lang === 'ml' ? 'font-malayalam' : ''
                    }`}
                  >
                    {lang === 'ml' ? p.description_ml : p.description_en}
                  </p>
                </div>

                <div className="mt-6 flex items-center justify-between border-t border-slate-100 pt-4">
                  <Link
                    href={`/projects/${p.slug}`}
                    className="text-xs font-bold text-[#0B4C8C] hover:underline"
                  >
                    Project Brief →
                  </Link>
                  <Link
                    href="/login"
                    className="rounded-xl bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-[#0B4C8C] hover:text-white"
                  >
                    Open Portal
                  </Link>
                </div>
              </div>
            );
          })}
        </div>
      </section>

      {/* NEWS & ANNOUNCEMENTS */}
      <section id="news" className="border-y border-slate-200 bg-white py-14">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <div className="mb-8 flex items-center gap-2.5">
            <Newspaper className="h-5 w-5 text-[#0B4C8C]" />
            <h2 className={`text-2xl font-extrabold text-slate-900 ${lang === 'ml' ? 'font-malayalam' : ''}`}>
              {t.newsTitle}
            </h2>
          </div>

          <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
            {announcements.map((a) => (
              <div
                key={a.id}
                className="rounded-3xl border border-slate-200/80 bg-slate-50/70 p-6"
              >
                <span className="rounded-full bg-blue-100 px-2.5 py-0.5 text-[10px] font-bold text-[#0B4C8C]">
                  {a.category}
                </span>
                <h3 className={`mt-3 text-base font-bold text-slate-900 ${lang === 'ml' ? 'font-malayalam' : ''}`}>
                  {lang === 'ml' ? a.title_ml : a.title_en}
                </h3>
                <p className={`mt-2 text-xs leading-relaxed text-slate-600 ${lang === 'ml' ? 'font-malayalam' : ''}`}>
                  {lang === 'ml' ? a.summary_ml : a.summary_en}
                </p>
              </div>
            ))}
          </div>
        </div>
      </section>

      {/* MEDIA GALLERY */}
      <section id="gallery" className="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
        <h2 className={`mb-6 text-2xl font-extrabold text-slate-900 ${lang === 'ml' ? 'font-malayalam' : ''}`}>
          {t.galleryTitle}
        </h2>
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
          {['/uploads/web-banner-1.jpeg', '/uploads/web-banner-2.jpeg', '/uploads/web-banner-3.jpeg'].map(
            (src, idx) => (
              <div key={src} className="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <img
                  src={src}
                  alt={`Ihyaussunna Institutional Banner ${idx + 1}`}
                  className="h-48 w-full object-cover transition duration-300 hover:scale-105"
                />
              </div>
            )
          )}
        </div>
      </section>

      {/* CONTACT & FOOTER */}
      <footer id="contact" className="border-t border-slate-200 bg-slate-900 py-12 text-slate-300">
        <div className="mx-auto grid max-w-7xl gap-8 px-4 sm:px-6 md:grid-cols-3 lg:px-8">
          <div>
            <h3 className="text-base font-extrabold text-white">IHYAUSSUNNA</h3>
            <p className="mt-1 text-xs text-slate-400">
              Central Digital Management Platform • Markaz Students&apos; Union
            </p>
            <p className="mt-3 text-xs text-slate-400">
              Official modules: AL MAHABAH, QUAF, and Globeats.
            </p>
          </div>
          <div className="space-y-2 text-xs">
            <h4 className={`font-bold text-white ${lang === 'ml' ? 'font-malayalam' : ''}`}>
              {t.contactTitle}
            </h4>
            <p className="flex items-center gap-2">
              <MapPin className="h-3.5 w-3.5 text-[#48AEE0]" /> Markaz Campus, Karanthur, Kozhikode, Kerala
            </p>
            <p className="flex items-center gap-2">
              <Phone className="h-3.5 w-3.5 text-[#48AEE0]" /> +91 70251 68063
            </p>
            <p className="flex items-center gap-2">
              <Mail className="h-3.5 w-3.5 text-[#48AEE0]" /> admin@ihyaussunna.in
            </p>
          </div>
          <div className="flex flex-col justify-between text-xs">
            <div className="space-x-4">
              <Link href="/login" className="font-bold text-[#48AEE0] hover:underline">
                Staff & Donor Login
              </Link>
              <Link href="/verify" className="font-bold text-slate-300 hover:underline">
                Receipt Verification
              </Link>
            </div>
            <p className="mt-4 text-[11px] text-slate-500">
              © {new Date().getFullYear()} Ihyaussunna Markaz Students&apos; Union. All rights reserved.
            </p>
          </div>
        </div>
      </footer>
    </div>
  );
}
