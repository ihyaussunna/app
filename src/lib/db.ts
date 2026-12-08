import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { DatabaseSync } from 'node:sqlite';
import { hashPasswordArgon2id } from './security/password';
import { generateTotpSecret, encryptSecret } from './security/totp';
import { nowUtcIso } from './time';

let dbInstance: DatabaseSync | null = null;
let initializedPath: string | null = null;

function resolveDbFile(): string {
  if (process.env.SQLITE_DB_PATH) return process.env.SQLITE_DB_PATH;
  const dataDir = path.join(process.cwd(), 'data');
  fs.mkdirSync(dataDir, { recursive: true });
  return path.join(dataDir, 'ihyaussunna.db');
}

export function getDb(): DatabaseSync {
  const target = resolveDbFile();
  if (dbInstance && initializedPath === target) {
    return dbInstance;
  }

  const db = new DatabaseSync(target);
  const schemaPath = path.join(process.cwd(), 'migrations', 'sqlite', '001_central_platform.sql');
  const schemaSql = fs.readFileSync(schemaPath, 'utf8');
  db.exec(schemaSql);

  // Idempotent runtime migrations for existing live databases
  const recCols = db.prepare(`PRAGMA table_info(mahabah_receivers)`).all() as Array<{ name: string }>;
  if (!recCols.some((c) => c.name === 'place')) {
    db.exec(`ALTER TABLE mahabah_receivers ADD COLUMN place TEXT`);
  }

  dbInstance = db;
  initializedPath = target;
  return db;
}

export function resetDbForTests(customPath?: string): DatabaseSync {
  if (dbInstance) {
    try {
      dbInstance.close();
    } catch {}
    dbInstance = null;
    initializedPath = null;
  }
  if (customPath) {
    process.env.SQLITE_DB_PATH = customPath;
    if (customPath !== ':memory:' && fs.existsSync(customPath)) {
      fs.unlinkSync(customPath);
    }
  }
  return getDb();
}

export function withTransaction<T>(fn: (db: DatabaseSync) => T): T {
  const db = getDb();
  db.exec('BEGIN IMMEDIATE');
  try {
    const res = fn(db);
    db.exec('COMMIT');
    return res;
  } catch (err) {
    try {
      db.exec('ROLLBACK');
    } catch {}
    throw err;
  }
}

export const ACADEMIC_MONTHS = [
  { index: 1, name: 'June' },
  { index: 2, name: 'July' },
  { index: 3, name: 'August' },
  { index: 4, name: 'September' },
  { index: 5, name: 'October' },
  { index: 6, name: 'November' },
  { index: 7, name: 'December' },
  { index: 8, name: 'January' },
  { index: 9, name: 'February' },
  { index: 10, name: 'March' },
] as const;

let seedPromise: Promise<void> | null = null;

/**
 * Ensures baseline central projects, academic year, classes, and default accounts exist.
 * Idempotent: never duplicates rows or overwrites existing operational financial data.
 */
export async function ensurePlatformSeeded(): Promise<void> {
  if (seedPromise) return seedPromise;
  seedPromise = (async () => {
    const db = getDb();
    const now = nowUtcIso();

    // 1. Seed Official Ihyaussunna Project Registry (NO FesPro anywhere!)
    const projectSeeds = [
      {
        id: 'proj-al-mahabah',
        slug: 'al-mahabah',
        name: 'AL MAHABAH',
        tagline: 'Connecting Hearts, Spreading Smiles',
        description_en:
          'Transparent Student Union donation management platform featuring month-wise installment ledgers (June–March), FIFO and manual allocations, three-stage cash custody verification, verified Cashfree online payments, and official WhatsApp receipt automation.',
        description_ml:
          'ഇഹ്‌യാഉസ്സുന്ന മർകസ് സ്റ്റുഡന്റ്സ് യൂണിയൻ നയിക്കുന്ന സുതാര്യമായ പ്രതിമാസ സഹായ സംവിധാനം. ജൂൺ മുതൽ മാർച്ച് വരെയുള്ള കൃത്യമായ കണക്കുകൾ, Cashfree ഓൺലൈൻ പേയ്‌മെന്റ്, വാട്‌സ്ആപ്പ് ഡിജിറ്റൽ റസീപ്റ്റുകൾ എന്നിവ ഇതിൽ ഉൾപ്പെടുന്നു.',
        module_status: 'ACTIVE',
        route_prefix: '/portal/al-mahabah',
        display_order: 1,
      },
      {
        id: 'proj-quaf',
        slug: 'quaf',
        name: 'QUAF',
        tagline: 'Cultural Festival Management System',
        description_en:
          'Official Ihyaussunna Cultural Festival module registered in the central SSO registry. Existing QUAF database and business rules are queued for formal audit before live migration and feature activation.',
        description_ml:
          'ഇഹ്‌യാഉസ്സുന്നയുടെ ഔദ്യോഗിക കലാമേള (QUAF) മാനേജ്‌മെന്റ് മൊഡ്യൂൾ. നിലവിലുള്ള സിസ്റ്റവും ഡാറ്റാബേസും പൂർണ്ണമായി ഓഡിറ്റ് ചെയ്തതിനു ശേഷമായിരിക്കും തുടർ ഫീച്ചറുകൾ സജീവമാക്കുക.',
        module_status: 'AUDIT_PENDING',
        route_prefix: '/portal/quaf',
        display_order: 2,
      },
      {
        id: 'proj-globeats',
        slug: 'globeats',
        name: 'Globeats',
        tagline: 'Digital Publishing & Magazine Platform',
        description_en:
          'Official Ihyaussunna literary and digital magazine publishing platform registered in the central SSO directory. Public publishing workflows await verified editorial audit without disturbing the live magazine site.',
        description_ml:
          'ഇഹ്‌യാഉസ്സുന്നയുടെ ഡിജിറ്റൽ പ്രസാധന-സാഹിത്യ വേദിയായ ഗ്ലോബീറ്റ്സ് (Globeats). നിലവിലുള്ള വെബ്‌സൈറ്റ് ഓഡിറ്റ് ചെയ്തതിനു ശേഷമായിരിക്കും എഡിറ്റോറിയൽ ടൂളുകൾ ഇതിൽ ബന്ധിപ്പിക്കുക.',
        module_status: 'AUDIT_PENDING',
        route_prefix: '/portal/globeats',
        display_order: 3,
      },
    ];

    const insertProj = db.prepare(`
      INSERT INTO projects (id, slug, name, tagline, description_en, description_ml, module_status, route_prefix, is_public_listed, display_order, created_at_utc, updated_at_utc)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)
      ON CONFLICT(slug) DO UPDATE SET
        name = excluded.name,
        tagline = excluded.tagline,
        description_en = excluded.description_en,
        description_ml = excluded.description_ml,
        module_status = excluded.module_status,
        route_prefix = excluded.route_prefix,
        display_order = excluded.display_order,
        updated_at_utc = excluded.updated_at_utc
    `);

    for (const p of projectSeeds) {
      insertProj.run(
        p.id,
        p.slug,
        p.name,
        p.tagline,
        p.description_en,
        p.description_ml,
        p.module_status,
        p.route_prefix,
        p.display_order,
        now,
        now
      );
    }

    // 2. Seed Public News / Announcements (public-safe data only)
    const existingNews = db.prepare('SELECT COUNT(*) as cnt FROM public_announcements').get() as { cnt: number };
    if (existingNews.cnt === 0) {
      const insNews = db.prepare(`
        INSERT INTO public_announcements (id, project_slug, title_en, title_ml, summary_en, summary_ml, category, published_at_utc, is_published)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
      `);
      insNews.run(
        'news-1',
        'al-mahabah',
        'Ihyaussunna Central Platform & AL MAHABAH Launched',
        'ഇഹ്‌യാഉസ്സുന്ന സെൻട്രൽ പ്ലാറ്റ്‌ഫോമും അൽ-മഹബ്ബയും സജ്ജമായി',
        'Unified institutional identity portal launched for AL MAHABAH, QUAF, and Globeats with enterprise-grade financial transparency.',
        'അൽ-മഹബ്ബ, ഖാഫ്, ഗ്ലോബീറ്റ്സ് എന്നിവയെ ഒരൊറ്റ സുരക്ഷിത സംവിധാനത്തിന് കീഴിൽ ഏകോപിപ്പിക്കുന്ന സെൻട്രൽ പ്ലാറ്റ്‌ഫോം നിലവിൽ വന്നു.',
        'Institutional',
        now
      );
      insNews.run(
        'news-2',
        'al-mahabah',
        'Academic Year 2026–2027 Monthly Collection (June–March)',
        '2026–2027 അധ്യയന വർഷത്തെ പ്രതിമാസ കളക്ഷൻ ആരംഭിച്ചു',
        'Donors can now view month-wise balances, receive official bilingual digital receipts on WhatsApp, and contribute securely via Cashfree UPI.',
        'ദാതാക്കൾക്ക് ജൂൺ മുതൽ മാർച്ച് വരെയുള്ള മാസവരി വിവരങ്ങൾ പരിശോധിക്കാനും Cashfree UPI വഴി സംഭാവന നൽകാനും ഡിജിറ്റൽ റസീപ്റ്റുകൾ നേടാനും സാധിക്കും.',
        'Campaign',
        now
      );
    }

    // 3. Seed Baseline Users & Project Access Assignments (if users table empty)
    const userCnt = db.prepare('SELECT COUNT(*) as cnt FROM users').get() as { cnt: number };
    if (userCnt.cnt === 0) {
      const adminPass = await hashPasswordArgon2id(process.env.SEED_ADMIN_PASSWORD || 'MarkazAdmin@2026');
      const leaderPass = await hashPasswordArgon2id('Leader@2026');
      const receiverPass = await hashPasswordArgon2id('Receiver@2026');
      const donorPass = await hashPasswordArgon2id('Donor@2026');
      const quafPass = await hashPasswordArgon2id('QuafStaff@2026');

      const adminMfaSecret = generateTotpSecret();

      const insUser = db.prepare(`
        INSERT INTO users (id, name, username, email, phone, password_hash, global_role, mfa_enabled, mfa_secret_enc, is_active, created_at_utc, updated_at_utc)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)
      `);

      insUser.run('usr-admin', 'Union Central Admin', 'superadmin', 'admin@ihyaussunna.in', '917025168063', adminPass, 'SUPER_ADMIN', 0, encryptSecret(adminMfaSecret), now, now);
      insUser.run('usr-leader-thq', 'THQ Class Leader', 'leader_thq', 'leader.thq@ihyaussunna.in', '919847000101', leaderPass, 'STAFF', 0, null, now, now);
      insUser.run('usr-rec-jazool', 'Jazool Sayyid Hashim', 'thq_1', 'thq1@ihyaussunna.in', '919847000201', receiverPass, 'STAFF', 0, null, now, now);
      insUser.run('usr-donor-shafi', 'Muhammed Shafi', 'donor_shafi', 'shafi@donor.local', '919447012345', donorPass, 'DONOR', 0, null, now, now);
      insUser.run('usr-quaf-only', 'QUAF Coordinator', 'quaf_coord', 'quaf@ihyaussunna.in', '919847000301', quafPass, 'STAFF', 0, null, now, now);

      const insAccess = db.prepare(`
        INSERT INTO user_project_access (id, user_id, project_id, project_role, permissions_json, is_active, assigned_by, created_at_utc, updated_at_utc)
        VALUES (?, ?, ?, ?, ?, 1, 'usr-admin', ?, ?)
      `);

      // Super Admin assigned to all 3 registered projects
      insAccess.run('upa-1', 'usr-admin', 'proj-al-mahabah', 'PROJECT_ADMIN', '["*"]', now, now);
      insAccess.run('upa-2', 'usr-admin', 'proj-quaf', 'PROJECT_ADMIN', '["*"]', now, now);
      insAccess.run('upa-3', 'usr-admin', 'proj-globeats', 'PROJECT_ADMIN', '["*"]', now, now);

      // AL MAHABAH scoped staff & donor (zero access to QUAF or Globeats)
      insAccess.run('upa-4', 'usr-leader-thq', 'proj-al-mahabah', 'CLASS_LEADER', '["class:read","handover:verify"]', now, now);
      insAccess.run('upa-5', 'usr-rec-jazool', 'proj-al-mahabah', 'RECEIVER', '["donation:create","handover:submit"]', now, now);
      insAccess.run('upa-6', 'usr-donor-shafi', 'proj-al-mahabah', 'DONOR', '["self:read","payment:create"]', now, now);

      // QUAF-only user (STRICTLY blocked from AL MAHABAH and Globeats)
      insAccess.run('upa-7', 'usr-quaf-only', 'proj-quaf', 'PROJECT_ADMIN', '["quaf:audit"]', now, now);

      // 4. Seed Academic Year 2026-2027 (June - March) & Initial Classes
      db.prepare(`
        INSERT INTO mahabah_academic_years (id, code, start_date, end_date, is_active, created_at_utc)
        VALUES ('ay-2026-2027', '2026-2027', '2026-06-01', '2027-03-31', 1, ?)
      `).run(now);

      const insClass = db.prepare(`
        INSERT INTO mahabah_classes (id, code, name, academic_year_id, leader_user_id, target_amount_paise, created_at_utc)
        VALUES (?, ?, ?, 'ay-2026-2027', ?, ?, ?)
      `);
      insClass.run('cls-thq', 'THQ', 'Class THQ', 'usr-leader-thq', 25000000, now);
      insClass.run('cls-nf3', 'NF3', 'Class NF3', null, 30000000, now);
      insClass.run('cls-id3', 'ID3', 'Class ID3', null, 20000000, now);

      db.prepare(`
        INSERT INTO mahabah_receivers (id, user_id, class_id, reg_number, hn_number, is_verified, verified_at_utc, legacy_receiver_id, created_at_utc)
        VALUES ('rec-thq-1', 'usr-rec-jazool', 'cls-thq', '1600', '1', 1, ?, 1, ?)
      `).run(now, now);

      // Seed Donors + Commitments + 10 Monthly Dues (June -> March)
      const insDonor = db.prepare(`
        INSERT INTO mahabah_donors (id, user_id, donor_code, name, phone, whatsapp, email, address, assigned_receiver_id, unallocated_credit_paise, is_active, created_at_utc, updated_at_utc)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, ?, ?)
      `);
      insDonor.run('dnr-shafi', 'usr-donor-shafi', 'DNR-2026-001', 'Muhammed Shafi', '9447012345', '919447012345', 'shafi@donor.local', 'Green Villa, Calicut', 'rec-thq-1', now, now);
      insDonor.run('dnr-farook', null, 'DNR-2026-002', 'Farook Abdul Rahiman', '9847123456', '919847123456', null, 'Markaz Road, Karanthur', 'rec-thq-1', now, now);

      const insCommit = db.prepare(`
        INSERT INTO mahabah_commitments (id, donor_id, academic_year_id, monthly_amount_paise, effective_from_month, is_active, created_at_utc)
        VALUES (?, ?, 'ay-2026-2027', ?, 1, 1, ?)
      `);
      insCommit.run('cmt-shafi', 'dnr-shafi', 50000, now);
      insCommit.run('cmt-farook', 'dnr-farook', 20000, now);

      const insDue = db.prepare(`
        INSERT INTO mahabah_monthly_dues (id, donor_id, academic_year_id, month_index, month_name, due_amount_paise, paid_amount_paise, balance_amount_paise, status, created_at_utc, updated_at_utc)
        VALUES (?, ?, 'ay-2026-2027', ?, ?, ?, 0, ?, 'PENDING', ?, ?)
      `);

      for (const m of ACADEMIC_MONTHS) {
        insDue.run(`due-shafi-${m.index}`, 'dnr-shafi', m.index, m.name, 50000, 50000, now, now);
        insDue.run(`due-farook-${m.index}`, 'dnr-farook', m.index, m.name, 20000, 20000, now, now);
      }

      // Record one initial verified payment for Muhammed Shafi (June cleared, July partial 200 -> 300 due, matching real state)
      const initPayId = 'pay-seed-001';
      db.prepare(`
        INSERT INTO mahabah_payments (
          id, payment_number, receipt_number, donor_id, academic_year_id, receiver_id, class_id,
          total_amount_paise, allocated_amount_paise, unallocated_amount_paise, method, status,
          allocation_mode, is_backdated, received_at_utc, recorded_at_utc, recorded_by_user_id
        ) VALUES (?, 'PAY-2026-0001', 'MHB-2026-1001', 'dnr-shafi', 'ay-2026-2027', 'rec-thq-1', 'cls-thq', 70000, 70000, 0, 'CASH', 'COMPLETED', 'FIFO', 0, ?, ?, 'usr-rec-jazool')
      `).run(initPayId, now, now);

      db.prepare(`
        INSERT INTO mahabah_payment_allocations (id, payment_id, monthly_due_id, allocated_amount_paise, allocation_mode, created_at_utc)
        VALUES ('alloc-seed-1', ?, 'due-shafi-1', 50000, 'FIFO', ?), ('alloc-seed-2', ?, 'due-shafi-2', 20000, 'FIFO', ?)
      `).run(initPayId, now, initPayId, now);

      db.prepare(`UPDATE mahabah_monthly_dues SET paid_amount_paise = 50000, balance_amount_paise = 0, status = 'PAID', updated_at_utc = ? WHERE id = 'due-shafi-1'`).run(now);
      db.prepare(`UPDATE mahabah_monthly_dues SET paid_amount_paise = 20000, balance_amount_paise = 30000, status = 'PARTIAL', updated_at_utc = ? WHERE id = 'due-shafi-2'`).run(now);

      db.prepare(`
        INSERT INTO mahabah_receipts (id, receipt_number, payment_id, verification_token, verification_hash, issued_at_utc)
        VALUES ('rcp-seed-001', 'MHB-2026-1001', ?, ?, ?, ?)
      `).run(
        initPayId,
        crypto.randomBytes(16).toString('hex'),
        crypto.createHash('sha256').update(`${initPayId}:MHB-2026-1001:70000`).digest('hex'),
        now
      );
    }

    // 5. Idempotently ensure all 16 official union classes & default WhatsApp automation settings exist
    const existingAy = db.prepare('SELECT id FROM mahabah_academic_years WHERE is_active = 1 LIMIT 1').get() as
      | { id: string }
      | undefined;
    if (existingAy) {
      const allClassCodes = ['THQ', 'U1', 'U2', 'UT3', 'UH3', 'S3', 'ID3', 'NF3', 'UT4', 'UH4', 'S4', 'ID4', 'NF4', 'L2', 'L3', 'L4'];
      const upsertClass = db.prepare(`
        INSERT OR IGNORE INTO mahabah_classes (id, code, name, academic_year_id, leader_user_id, target_amount_paise, created_at_utc)
        VALUES (?, ?, ?, ?, NULL, ?, ?)
      `);
      for (const code of allClassCodes) {
        const clsId = `cls-${code.toLowerCase()}`;
        upsertClass.run(clsId, code, `Class ${code}`, existingAy.id, 25000000, now);
      }
    }

    db.prepare(`
      INSERT OR IGNORE INTO mahabah_whatsapp_settings (
        id, auto_send_on_payment, default_template, default_language, reminder_day_1, reminder_day_2, auto_retry_failed, updated_at_utc
      ) VALUES ('default', 1, 'al_mahabah_awareness_ml', 'ml', 1, 10, 0, ?)
    `).run(now);
  })();

  try {
    await seedPromise;
  } catch (err) {
    seedPromise = null;
    throw err;
  }
}

export function resetSeedFlagForTests() {
  seedPromise = null;
}
