'use client';

import React, { useEffect, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import {
  ShieldCheck,
  LogOut,
  Users,
  FolderKanban,
  Activity,
  KeyRound,
  Plus,
  Moon,
  Sun,
  ArrowRight,
  Lock,
} from 'lucide-react';

interface SessionData {
  authenticated: boolean;
  user?: {
    id: string;
    name: string;
    username: string;
    globalRole: string;
    mfaEnabled: boolean;
  };
  csrfToken?: string;
  projects?: Array<{
    projectId: string;
    projectSlug: string;
    projectName: string;
    moduleStatus: string;
    projectRole: string;
  }>;
}

export default function CentralPortalPage() {
  const router = useRouter();
  const [session, setSession] = useState<SessionData | null>(null);
  const [adminData, setAdminData] = useState<{
    projects: Array<Record<string, unknown>>;
    metrics: Record<string, number>;
    recentAudit: Array<Record<string, unknown>>;
  } | null>(null);
  const [users, setUsers] = useState<Array<Record<string, unknown>>>([]);
  const [darkMode, setDarkMode] = useState(false);
  const [toast, setToast] = useState('');

  // MFA Setup State
  const [mfaSecret, setMfaSecret] = useState('');
  const [mfaCode, setMfaCode] = useState('');

  // Create User State
  const [newUserName, setNewUserName] = useState('');
  const [newUserUsername, setNewUserUsername] = useState('');
  const [newUserPassword, setNewUserPassword] = useState('');
  const [newUserGlobalRole, setNewUserGlobalRole] = useState<'STAFF' | 'DONOR' | 'SUPER_ADMIN'>('STAFF');
  const [newUserProj, setNewUserProj] = useState('al-mahabah');
  const [newUserProjRole, setNewUserProjRole] = useState('RECEIVER');

  const notify = (msg: string) => {
    setToast(msg);
    setTimeout(() => setToast(''), 4000);
  };

  const loadData = async () => {
    const sRes = await fetch('/api/auth/session');
    if (!sRes.ok) {
      router.push('/login');
      return;
    }
    const sJson = (await sRes.json()) as SessionData;
    setSession(sJson);

    if (sJson.user?.globalRole === 'SUPER_ADMIN') {
      const [aRes, uRes] = await Promise.all([fetch('/api/admin/overview'), fetch('/api/admin/users')]);
      if (aRes.ok) setAdminData(await aRes.json());
      if (uRes.ok) {
        const uJson = await uRes.json();
        setUsers(uJson.users || []);
      }
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const toggleTheme = () => {
    const next = !darkMode;
    setDarkMode(next);
    document.documentElement.classList.toggle('dark', next);
  };

  const handleLogout = async (allDevices = false) => {
    await fetch('/api/auth/logout', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ allDevices }),
    });
    router.push('/login');
  };

  const handleInitMfa = async () => {
    if (!session?.csrfToken) return;
    const res = await fetch('/api/auth/mfa', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': session.csrfToken },
      body: JSON.stringify({ action: 'init' }),
    });
    const d = await res.json();
    if (res.ok) {
      setMfaSecret(d.secretBase32);
      notify('MFA Secret generated. Enter 6-digit TOTP code to enable.');
    } else {
      notify(d.error || 'MFA init failed');
    }
  };

  const handleEnableMfa = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!session?.csrfToken) return;
    const res = await fetch('/api/auth/mfa', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': session.csrfToken },
      body: JSON.stringify({ action: 'enable', code: mfaCode }),
    });
    const d = await res.json();
    if (res.ok) {
      setMfaSecret('');
      setMfaCode('');
      notify('2FA / MFA enabled for your account!');
      loadData();
    } else {
      notify(d.error || 'Invalid verification code');
    }
  };

  const handleCreateUser = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!session?.csrfToken) return;
    const res = await fetch('/api/admin/users', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'x-csrf-token': session.csrfToken },
      body: JSON.stringify({
        name: newUserName,
        username: newUserUsername,
        password: newUserPassword,
        globalRole: newUserGlobalRole,
        assignments: [{ projectSlug: newUserProj, projectRole: newUserProjRole }],
      }),
    });
    const d = await res.json();
    if (res.ok) {
      setNewUserName('');
      setNewUserUsername('');
      setNewUserPassword('');
      notify(`Created user '${d.username}' with Argon2id security.`);
      loadData();
    } else {
      notify(d.error || 'Failed to create user');
    }
  };

  if (!session) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-slate-50 text-sm text-slate-500">
        Verifying Central SSO Session...
      </div>
    );
  }

  const isSuperAdmin = session.user?.globalRole === 'SUPER_ADMIN';

  return (
    <div className="min-h-screen bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
      {/* TOP BAR */}
      <header className="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
        <div className="mx-auto flex max-w-7xl items-center justify-between px-4 py-3.5 sm:px-6">
          <div className="flex items-center gap-3">
            <img src="/uploads/markaz_logo.png" alt="Logo" className="h-9 w-9 rounded-xl border border-slate-100 bg-white p-1" />
            <div>
              <h1 className="text-sm font-extrabold text-[#0B4C8C] dark:text-[#48AEE0] sm:text-base">
                IHYAUSSUNNA CENTRAL PORTAL
              </h1>
              <p className="text-[11px] text-slate-500">
                Signed in as <strong>{session.user?.name}</strong> ({session.user?.globalRole})
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2">
            <button
              onClick={toggleTheme}
              title="Toggle Theme"
              className="rounded-xl border border-slate-200 bg-white p-2 text-slate-600 hover:text-[#0B4C8C] dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300"
            >
              {darkMode ? <Sun className="h-4 w-4 text-amber-400" /> : <Moon className="h-4 w-4" />}
            </button>
            <button
              onClick={() => handleLogout(true)}
              className="hidden rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-bold text-rose-700 hover:bg-rose-100 sm:inline-flex"
            >
              Logout All Devices
            </button>
            <button
              onClick={() => handleLogout(false)}
              className="inline-flex items-center gap-1.5 rounded-xl bg-slate-900 px-3.5 py-2 text-xs font-bold text-white hover:bg-slate-800 dark:bg-slate-700"
            >
              <LogOut className="h-3.5 w-3.5" /> Logout
            </button>
          </div>
        </div>
      </header>

      <main className="mx-auto max-w-7xl space-y-8 px-4 py-8 sm:px-6">
        {toast && (
          <div className="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-800">
            {toast}
          </div>
        )}

        {/* ASSIGNED PROJECTS LAUNCHPAD */}
        <section>
          <div className="mb-4 flex items-center gap-2">
            <FolderKanban className="h-5 w-5 text-[#0B4C8C]" />
            <h2 className="text-lg font-extrabold">Your Assigned Ihyaussunna Modules</h2>
          </div>

          <div className="grid grid-cols-1 gap-5 md:grid-cols-3">
            {session.projects?.map((p) => (
              <Link
                key={p.projectId}
                href={`/portal/${p.projectSlug}`}
                className="group flex flex-col justify-between rounded-3xl border border-slate-200 bg-white p-6 shadow-sm transition hover:border-[#166EB4] hover:shadow-md dark:border-slate-800 dark:bg-slate-900"
              >
                <div>
                  <div className="mb-3 flex items-center justify-between">
                    <span className="rounded-full bg-blue-50 px-2.5 py-0.5 text-[10px] font-bold text-[#0B4C8C] dark:bg-blue-950 dark:text-blue-300">
                      Role: {p.projectRole}
                    </span>
                    <span
                      className={`rounded-full px-2.5 py-0.5 text-[10px] font-bold ${
                        p.moduleStatus === 'ACTIVE'
                          ? 'bg-emerald-50 text-emerald-700'
                          : 'bg-amber-50 text-amber-700'
                      }`}
                    >
                      {p.moduleStatus}
                    </span>
                  </div>
                  <h3 className="text-xl font-extrabold text-slate-900 dark:text-white">{p.projectName}</h3>
                  <p className="mt-1 text-xs text-slate-500">Click to enter scoped project dashboard</p>
                </div>

                <div className="mt-5 flex items-center justify-end text-xs font-bold text-[#0B4C8C] group-hover:underline dark:text-[#48AEE0]">
                  Enter Module <ArrowRight className="ml-1 h-3.5 w-3.5" />
                </div>
              </Link>
            ))}

            {(!session.projects || session.projects.length === 0) && (
              <div className="rounded-3xl border border-amber-200 bg-amber-50 p-6 text-xs font-semibold text-amber-800">
                No project permissions assigned to this account yet. Contact Central Super Admin.
              </div>
            )}
          </div>
        </section>

        {/* SECURITY & 2FA PANEL */}
        <section className="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
          <div className="flex flex-wrap items-center justify-between gap-4">
            <div className="flex items-center gap-3">
              <KeyRound className="h-5 w-5 text-[#0B4C8C]" />
              <div>
                <h3 className="text-sm font-extrabold">Account Security & Two-Factor Authentication (TOTP MFA)</h3>
                <p className="text-xs text-slate-500">
                  Status: {session.user?.mfaEnabled ? 'MFA Protected' : 'MFA Disabled (Recommended for Admins)'}
                </p>
              </div>
            </div>
            {!session.user?.mfaEnabled && !mfaSecret && (
              <button
                onClick={handleInitMfa}
                className="rounded-xl bg-[#0B4C8C] px-4 py-2 text-xs font-bold text-white hover:bg-[#166EB4]"
              >
                Setup 2FA Secret
              </button>
            )}
          </div>

          {mfaSecret && (
            <form onSubmit={handleEnableMfa} className="mt-4 flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 p-4 dark:bg-slate-800">
              <div className="text-xs">
                <span className="block font-bold">Authenticator Base32 Secret:</span>
                <code className="font-mono text-[#0B4C8C] dark:text-[#48AEE0]">{mfaSecret}</code>
              </div>
              <input
                type="text"
                maxLength={6}
                required
                value={mfaCode}
                onChange={(e) => setMfaCode(e.target.value)}
                placeholder="6-digit code"
                className="rounded-xl border border-slate-300 px-3 py-1.5 font-mono text-xs"
              />
              <button type="submit" className="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white">
                Verify & Enable MFA
              </button>
            </form>
          )}
        </section>

        {/* CENTRAL SUPER ADMIN CONTROLS */}
        {isSuperAdmin && adminData && (
          <>
            <section className="grid grid-cols-2 gap-4 sm:grid-cols-4">
              <div className="rounded-3xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <span className="text-[11px] font-bold text-slate-400">REGISTERED PROJECTS</span>
                <p className="mt-1 text-2xl font-extrabold">{adminData.projects.length}</p>
              </div>
              <div className="rounded-3xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <span className="text-[11px] font-bold text-slate-400">CENTRAL ACCOUNTS</span>
                <p className="mt-1 text-2xl font-extrabold">{adminData.metrics.totalUsers}</p>
              </div>
              <div className="rounded-3xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <span className="text-[11px] font-bold text-slate-400">ACTIVE SSO SESSIONS</span>
                <p className="mt-1 text-2xl font-extrabold">{adminData.metrics.activeSessions}</p>
              </div>
              <div className="rounded-3xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <span className="text-[11px] font-bold text-slate-400">AL MAHABAH VERIFIED RECORDED</span>
                <p className="mt-1 text-2xl font-extrabold text-[#0B4C8C] dark:text-[#48AEE0]">
                  ₹{(adminData.metrics.mahabahTotalReceivedPaise / 100).toLocaleString('en-IN')}
                </p>
              </div>
            </section>

            {/* USER & PROJECT ACCESS ASSIGNMENT */}
            <section className="grid grid-cols-1 gap-6 lg:grid-cols-12">
              <div className="rounded-3xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900 lg:col-span-5">
                <h3 className="mb-4 flex items-center gap-2 text-sm font-extrabold">
                  <Plus className="h-4 w-4 text-[#0B4C8C]" /> Create Scoped User Account
                </h3>
                <form onSubmit={handleCreateUser} className="space-y-3 text-xs">
                  <input
                    required
                    value={newUserName}
                    onChange={(e) => setNewUserName(e.target.value)}
                    placeholder="Full Name"
                    className="w-full rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-700 dark:bg-slate-800"
                  />
                  <input
                    required
                    value={newUserUsername}
                    onChange={(e) => setNewUserUsername(e.target.value)}
                    placeholder="Username (e.g. nf3_leader)"
                    className="w-full rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-700 dark:bg-slate-800"
                  />
                  <input
                    required
                    type="password"
                    value={newUserPassword}
                    onChange={(e) => setNewUserPassword(e.target.value)}
                    placeholder="Initial Password (min 6 chars)"
                    className="w-full rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-700 dark:bg-slate-800"
                  />
                  <div className="grid grid-cols-3 gap-2">
                    <select
                      value={newUserGlobalRole}
                      onChange={(e) => setNewUserGlobalRole(e.target.value as 'STAFF' | 'DONOR' | 'SUPER_ADMIN')}
                      className="rounded-xl border border-slate-200 px-2 py-2 dark:border-slate-700 dark:bg-slate-800"
                    >
                      <option value="STAFF">STAFF</option>
                      <option value="DONOR">DONOR</option>
                      <option value="SUPER_ADMIN">SUPER_ADMIN</option>
                    </select>
                    <select
                      value={newUserProj}
                      onChange={(e) => setNewUserProj(e.target.value)}
                      className="rounded-xl border border-slate-200 px-2 py-2 dark:border-slate-700 dark:bg-slate-800"
                    >
                      <option value="al-mahabah">AL MAHABAH</option>
                      <option value="quaf">QUAF</option>
                      <option value="globeats">Globeats</option>
                    </select>
                    <select
                      value={newUserProjRole}
                      onChange={(e) => setNewUserProjRole(e.target.value)}
                      className="rounded-xl border border-slate-200 px-2 py-2 dark:border-slate-700 dark:bg-slate-800"
                    >
                      <option value="RECEIVER">RECEIVER</option>
                      <option value="CLASS_LEADER">CLASS_LEADER</option>
                      <option value="ACCOUNTANT">ACCOUNTANT</option>
                      <option value="PROJECT_ADMIN">PROJECT_ADMIN</option>
                      <option value="DONOR">DONOR</option>
                    </select>
                  </div>
                  <button
                    type="submit"
                    className="flex w-full items-center justify-center gap-1.5 rounded-xl bg-[#0B4C8C] py-2.5 font-bold text-white hover:bg-[#166EB4]"
                  >
                    <Lock className="h-3.5 w-3.5" /> Create User & Assign Access
                  </button>
                </form>
              </div>

              <div className="rounded-3xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900 lg:col-span-7">
                <h3 className="mb-4 flex items-center gap-2 text-sm font-extrabold">
                  <Users className="h-4 w-4 text-[#0B4C8C]" /> Central User & Project Authorization Matrix
                </h3>
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-xs">
                    <thead>
                      <tr className="border-b border-slate-200 text-slate-500 dark:border-slate-800">
                        <th className="py-2">User</th>
                        <th className="py-2">Global Role</th>
                        <th className="py-2">Assigned Projects</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                      {users.map((u) => (
                        <tr key={String(u.id)}>
                          <td className="py-2.5">
                            <span className="font-bold">{String(u.name)}</span>
                            <span className="block font-mono text-[10px] text-slate-400">@{String(u.username)}</span>
                          </td>
                          <td className="py-2.5 font-semibold">{String(u.global_role)}</td>
                          <td className="py-2.5">
                            <div className="flex flex-wrap gap-1">
                              {((u.assignments as Array<Record<string, unknown>>) || []).map((a, idx) => (
                                <span
                                  key={idx}
                                  className="rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-[#0B4C8C] dark:bg-blue-950 dark:text-blue-300"
                                >
                                  {String(a.project_name)} ({String(a.project_role)})
                                </span>
                              ))}
                            </div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>
            </section>

            {/* IMMUTABLE AUDIT LOGS */}
            <section className="rounded-3xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
              <h3 className="mb-4 flex items-center gap-2 text-sm font-extrabold">
                <Activity className="h-4 w-4 text-[#0B4C8C]" /> Central Immutable Audit Trail (Asia/Kolkata IST)
              </h3>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead>
                    <tr className="border-b border-slate-200 text-slate-500 dark:border-slate-800">
                      <th className="py-2">Timestamp (IST)</th>
                      <th className="py-2">Actor</th>
                      <th className="py-2">Project</th>
                      <th className="py-2">Action</th>
                      <th className="py-2">Entity</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                    {adminData.recentAudit.map((a) => (
                      <tr key={String(a.id)}>
                        <td className="py-2 font-mono text-[11px]">{String(a.createdAtIst)}</td>
                        <td className="py-2 font-semibold">{String(a.username || a.actor_role || 'SYSTEM')}</td>
                        <td className="py-2">{String(a.project_slug || 'CENTRAL')}</td>
                        <td className="py-2 font-bold text-[#0B4C8C] dark:text-[#48AEE0]">{String(a.action)}</td>
                        <td className="py-2 text-slate-500">
                          {String(a.entity_type)}:{String(a.entity_id).slice(0, 14)}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>
          </>
        )}
      </main>
    </div>
  );
}
