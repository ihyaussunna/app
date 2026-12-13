import crypto from 'node:crypto';
import mysql from 'mysql2/promise';
import { ACADEMIC_MONTHS, ensurePlatformSeeded, getDb, withTransaction } from '@/lib/db';
import { hashPasswordArgon2id } from '@/lib/security/password';
import { recordAuditLog } from '@/lib/audit';
import { nowUtcIso } from '@/lib/time';

export interface LegacyDbConnParams {
  host?: string;
  port?: number;
  user?: string;
  password?: string;
  database?: string;
}

const MONTH_ALIASES: Record<string, number> = {
  jun: 1,
  june: 1,
  jul: 2,
  july: 2,
  aug: 3,
  august: 3,
  sep: 4,
  sept: 4,
  september: 4,
  oct: 5,
  october: 5,
  nov: 6,
  november: 6,
  dec: 7,
  december: 7,
  jan: 8,
  january: 8,
  feb: 9,
  february: 9,
  mar: 10,
  march: 10,
};

/**
 * Parses the legacy `month_plan` column (e.g. "100/MONTH", "200", "One Time Payment")
 * into monthly commitment paise. Falls back to dividing total amount by paid month count
 * when `month_plan` has no numeric value.
 */
export function parseMonthlyPlanPaise(
  monthPlanRaw: unknown,
  amountPaise: number,
  monthCount: number
): number {
  const raw = String(monthPlanRaw ?? '').trim();
  if (raw.toLowerCase().includes('one time')) {
    return 0;
  }
  const match = raw.match(/(\d+(?:\.\d+)?)/);
  if (match) {
    const rupees = Number(match[1]);
    if (Number.isFinite(rupees) && rupees > 0) {
      return Math.round(rupees * 100);
    }
  }
  if (monthCount > 1 && amountPaise > 0) {
    return Math.max(10000, Math.round(amountPaise / monthCount));
  }
  return Math.max(10000, Math.min(amountPaise, 100000));
}

function resolveLegacyConfig(override?: LegacyDbConnParams) {
  const host = (override?.host || process.env.LEGACY_DB_HOST || 'localhost').trim();
  const port = Number(override?.port || process.env.LEGACY_DB_PORT || 3306);
  const user = (override?.user || process.env.LEGACY_DB_USER || '').trim();
  const password = override?.password ?? process.env.LEGACY_DB_PASSWORD ?? '';
  const database = (override?.database || process.env.LEGACY_DB_NAME || 'u788415270_mahabha').trim();
  return { host, port, user, password, database };
}

export function toSafeIso(val: unknown, fallback: string, preferIstNoon = false): string {
  if (!val) return fallback;
  if (val instanceof Date) {
    return Number.isNaN(val.getTime()) ? fallback : val.toISOString();
  }
  const s = String(val).trim();
  if (!s || s.startsWith('0000-00-00') || s.toLowerCase() === 'invalid date') return fallback;
  if (/^\d{4}-\d{2}-\d{2}$/.test(s) && preferIstNoon) {
    const dt = new Date(`${s}T12:00:00+05:30`);
    return Number.isNaN(dt.getTime()) ? fallback : dt.toISOString();
  }
  const dt = new Date(s);
  return Number.isNaN(dt.getTime()) ? fallback : dt.toISOString();
}

function parseMonthIndexes(raw: string): number[] {
  if (!raw) return [];
  const tokens = raw
    .toLowerCase()
    .split(/[,&+/|]+/)
    .map((s) => s.trim())
    .filter(Boolean);
  const found = new Set<number>();
  for (const t of tokens) {
    if (MONTH_ALIASES[t]) {
      found.add(MONTH_ALIASES[t]);
      continue;
    }
    for (const [k, idx] of Object.entries(MONTH_ALIASES)) {
      if (t.includes(k)) {
        found.add(idx);
      }
    }
  }
  return Array.from(found).sort((a, b) => a - b);
}

/**
 * Purges seeded demo donors, demo payments, demo receipts, and demo staff placeholders
 * from the active SQLite database so production starts at true institutional zero before sync.
 */
export async function purgeDemoData(actorUserId: string) {
  await ensurePlatformSeeded();
  return withTransaction((db) => {
    const demoUsers = ['usr-leader-thq', 'usr-rec-jazool', 'usr-donor-shafi', 'usr-quaf-only'];
    const demoDonors = ['dnr-shafi', 'dnr-farook'];

    db.prepare(`UPDATE mahabah_cashfree_orders SET created_payment_id = NULL WHERE created_payment_id = 'pay-seed-001'`).run();
    db.prepare(`DELETE FROM mahabah_cashfree_orders WHERE donor_id IN ('dnr-shafi', 'dnr-farook')`).run();
    const demoPay = db.prepare(`DELETE FROM mahabah_payment_allocations WHERE payment_id = 'pay-seed-001'`).run();
    db.prepare(`DELETE FROM mahabah_receipts WHERE id = 'rcp-seed-001' OR payment_id = 'pay-seed-001'`).run();
    db.prepare(`DELETE FROM mahabah_whatsapp_messages WHERE donor_id IN ('dnr-shafi', 'dnr-farook') OR payment_id = 'pay-seed-001'`).run();
    db.prepare(`DELETE FROM mahabah_cash_handover_items WHERE payment_id = 'pay-seed-001'`).run();
    db.prepare(`DELETE FROM mahabah_cash_handovers WHERE receiver_id = 'rec-thq-1'`).run();
    db.prepare(`DELETE FROM mahabah_unallocated_credit_ledger WHERE donor_id IN ('dnr-shafi', 'dnr-farook')`).run();
    const delPays = db.prepare(`DELETE FROM mahabah_payments WHERE id = 'pay-seed-001' OR donor_id IN ('dnr-shafi', 'dnr-farook')`).run();
    db.prepare(`UPDATE mahabah_payments SET recorded_by_user_id = NULL WHERE recorded_by_user_id IN ('usr-leader-thq', 'usr-rec-jazool', 'usr-donor-shafi', 'usr-quaf-only')`).run();
    db.prepare(`UPDATE mahabah_payments SET receiver_id = NULL WHERE receiver_id = 'rec-thq-1'`).run();
    db.prepare(`DELETE FROM mahabah_monthly_dues WHERE donor_id IN ('dnr-shafi', 'dnr-farook')`).run();
    db.prepare(`DELETE FROM mahabah_commitments WHERE donor_id IN ('dnr-shafi', 'dnr-farook')`).run();
    db.prepare(`DELETE FROM mahabah_commitment_requests WHERE donor_id IN ('dnr-shafi', 'dnr-farook')`).run();
    db.prepare(`UPDATE mahabah_commitment_requests SET reviewed_by_user_id = NULL WHERE reviewed_by_user_id IN ('usr-leader-thq', 'usr-rec-jazool', 'usr-donor-shafi', 'usr-quaf-only')`).run();
    db.prepare(`UPDATE mahabah_donors SET assigned_receiver_id = NULL WHERE assigned_receiver_id = 'rec-thq-1'`).run();
    const delDonors = db.prepare(`DELETE FROM mahabah_donors WHERE id IN ('dnr-shafi', 'dnr-farook')`).run();
    db.prepare(`DELETE FROM mahabah_receivers WHERE id = 'rec-thq-1'`).run();
    db.prepare(`UPDATE mahabah_classes SET leader_user_id = NULL WHERE leader_user_id = 'usr-leader-thq'`).run();
    db.prepare(`UPDATE audit_logs SET user_id = NULL WHERE user_id IN (${demoUsers.map(() => '?').join(',')})`).run(...demoUsers);
    db.prepare(`DELETE FROM notifications WHERE user_id IN (${demoUsers.map(() => '?').join(',')})`).run(...demoUsers);
    db.prepare(`DELETE FROM password_reset_tokens WHERE user_id IN (${demoUsers.map(() => '?').join(',')})`).run(...demoUsers);
    db.prepare(`DELETE FROM user_project_access WHERE user_id IN (${demoUsers.map(() => '?').join(',')})`).run(...demoUsers);
    db.prepare(`DELETE FROM sessions WHERE user_id IN (${demoUsers.map(() => '?').join(',')})`).run(...demoUsers);
    db.prepare(`DELETE FROM users WHERE id IN (${demoUsers.map(() => '?').join(',')})`).run(...demoUsers);
    void demoDonors;

    recordAuditLog(db, {
      userId: actorUserId,
      projectSlug: 'al-mahabah',
      action: 'DEMO_DATA_PURGED',
      entityType: 'system',
      entityId: 'demo_seed',
      newValue: {
        removedAllocations: Number(demoPay.changes || 0),
        removedPayments: Number(delPays.changes || 0),
        removedDonors: Number(delDonors.changes || 0),
      },
    });

    return {
      removedPayments: Number(delPays.changes || 0),
      removedDonors: Number(delDonors.changes || 0),
    };
  });
}

/**
 * Tests READ-ONLY connectivity against mahabha.ihyaussunna.in MySQL (u788415270_mahabha).
 */
export async function testLegacyMysqlConnection(override?: LegacyDbConnParams) {
  const cfg = resolveLegacyConfig(override);
  if (!cfg.user || !cfg.password) {
    return {
      connected: false,
      configured: false,
      error: 'Legacy MySQL credentials (LEGACY_DB_USER / LEGACY_DB_PASSWORD) are not configured on this server.',
    };
  }

  let conn: mysql.Connection | null = null;
  try {
    conn = await mysql.createConnection({
      host: cfg.host,
      port: cfg.port,
      user: cfg.user,
      password: cfg.password,
      database: cfg.database,
      connectTimeout: 8000,
    });

    const [recRows] = await conn.query('SELECT COUNT(*) as cnt FROM receivers');
    const [donRows] = await conn.query('SELECT COUNT(*) as cnt, COALESCE(SUM(amount), 0) as total FROM donations');
    const [hoRows] = await conn.query('SELECT COUNT(*) as cnt FROM class_handovers');

    const rCnt = Number((recRows as Array<{ cnt: number }>)[0]?.cnt || 0);
    const dRow = (donRows as Array<{ cnt: number; total: number | string }>)[0] || { cnt: 0, total: 0 };
    const hCnt = Number((hoRows as Array<{ cnt: number }>)[0]?.cnt || 0);

    return {
      connected: true,
      configured: true,
      database: cfg.database,
      host: cfg.host,
      summary: {
        receiversCount: rCnt,
        donationsCount: Number(dRow.cnt || 0),
        totalCollectionInr: Number(dRow.total || 0),
        classHandoversCount: hCnt,
      },
    };
  } catch (err) {
    return {
      connected: false,
      configured: true,
      database: cfg.database,
      host: cfg.host,
      error: err instanceof Error ? err.message : 'Unable to reach legacy MySQL database',
    };
  } finally {
    if (conn) {
      try {
        await conn.end();
      } catch {}
    }
  }
}

/**
 * Idempotently imports real receivers, donors, donations, and class handovers
 * from legacy u788415270_mahabha (STRICT READ-ONLY SELECT queries).
 */
export async function syncFromLegacyMysql(actorUserId: string, override?: LegacyDbConnParams) {
  await ensurePlatformSeeded();
  const cfg = resolveLegacyConfig(override);
  if (!cfg.user || !cfg.password) {
    throw new Error('Legacy MySQL credentials (LEGACY_DB_USER / LEGACY_DB_PASSWORD) are missing.');
  }

  let conn: mysql.Connection | null = null;
  try {
    conn = await mysql.createConnection({
      host: cfg.host,
      port: cfg.port,
      user: cfg.user,
      password: cfg.password,
      database: cfg.database,
      connectTimeout: 10000,
    });

    const [receiversRaw] = await conn.query('SELECT id, name, class_name, reg_number, hn_number, created_at FROM receivers ORDER BY id ASC');
    const [donationsRaw] = await conn.query(
      'SELECT id, receiver_id, donor_name, donor_phone, donor_whatsapp, donor_address, amount, donation_month, month_plan, verified_months, donation_date, receipt_no, is_verified, status, created_at FROM donations ORDER BY id ASC'
    );
    const [handoversRaw] = await conn.query(
      'SELECT id, class_name, handover_month, leader_name, leader_phone, amount, admin_name, receipt_no, created_at FROM class_handovers ORDER BY id ASC'
    );

    const receivers = receiversRaw as Array<Record<string, unknown>>;
    const donations = donationsRaw as Array<Record<string, unknown>>;
    const handovers = handoversRaw as Array<Record<string, unknown>>;

    const defaultPassHash = await hashPasswordArgon2id('Receiver@2026');
    const now = nowUtcIso();

    return withTransaction((db) => {
      const ay = db.prepare('SELECT id FROM mahabah_academic_years WHERE is_active = 1 LIMIT 1').get() as { id: string };

      const getClassByCode = db.prepare('SELECT id FROM mahabah_classes WHERE code = ? LIMIT 1');
      const insClass = db.prepare(`
        INSERT OR IGNORE INTO mahabah_classes (id, code, name, academic_year_id, leader_user_id, target_amount_paise, created_at_utc)
        VALUES (?, ?, ?, ?, NULL, 25000000, ?)
      `);
      const getRecByLegacy = db.prepare('SELECT id, class_id FROM mahabah_receivers WHERE legacy_receiver_id = ? LIMIT 1');
      const getRecByClassHn = db.prepare('SELECT id, class_id FROM mahabah_receivers WHERE class_id = ? AND hn_number = ? LIMIT 1');
      const getUserByUsername = db.prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
      const insUser = db.prepare(`
        INSERT OR IGNORE INTO users (id, name, username, phone, password_hash, global_role, mfa_enabled, is_active, created_at_utc, updated_at_utc)
        VALUES (?, ?, ?, NULL, ?, 'STAFF', 0, 1, ?, ?)
      `);
      const insAccess = db.prepare(`
        INSERT OR IGNORE INTO user_project_access (id, user_id, project_id, project_role, permissions_json, is_active, assigned_by, created_at_utc, updated_at_utc)
        VALUES (?, ?, 'proj-al-mahabah', 'RECEIVER', '["donation:create","handover:submit"]', 1, ?, ?, ?)
      `);
      const insRec = db.prepare(`
        INSERT OR IGNORE INTO mahabah_receivers (id, user_id, class_id, reg_number, hn_number, is_verified, verified_at_utc, legacy_receiver_id, created_at_utc)
        VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?)
      `);
      const linkLegacyRec = db.prepare(`UPDATE mahabah_receivers SET legacy_receiver_id = ? WHERE id = ?`);

      const recMap = new Map<number, { id: string; classId: string }>();
      let receiversSynced = 0;

      for (const r of receivers) {
        const legacyId = Number(r.id);
        const classCode = String(r.class_name || 'THQ').trim().toUpperCase();
        const hn = String(r.hn_number || legacyId).trim();
        const reg = String(r.reg_number || hn).trim();
        const name = String(r.name || `Student ${hn}`).trim();

        let cls = getClassByCode.get(classCode) as { id: string } | undefined;
        if (!cls) {
          const newClsId = `cls-${classCode.toLowerCase().replace(/[^a-z0-9]/g, '')}`;
          insClass.run(newClsId, classCode, `Class ${classCode}`, ay.id, now);
          cls = { id: newClsId };
        }

        const byLegacy = getRecByLegacy.get(legacyId) as { id: string; class_id: string } | undefined;
        if (byLegacy) {
          recMap.set(legacyId, { id: byLegacy.id, classId: byLegacy.class_id });
          continue;
        }

        const byHn = getRecByClassHn.get(cls.id, hn) as { id: string; class_id: string } | undefined;
        if (byHn) {
          linkLegacyRec.run(legacyId, byHn.id);
          recMap.set(legacyId, { id: byHn.id, classId: byHn.class_id });
          continue;
        }

        const baseUsername = `${classCode.toLowerCase()}_${hn.toLowerCase()}`.replace(/[^a-z0-9_]/g, '');
        const username = getUserByUsername.get(baseUsername) ? `${baseUsername}_lgc${legacyId}` : baseUsername;
        const userId = `usr-lgc-rec-${legacyId}`;
        const recId = `rec-lgc-${legacyId}`;
        const createdIso = toSafeIso(r.created_at, now);

        insUser.run(userId, name, username, defaultPassHash, createdIso, now);
        insAccess.run(`upa-lgc-${legacyId}`, userId, actorUserId, createdIso, now);
        insRec.run(recId, userId, cls.id, reg, hn, createdIso, legacyId, createdIso);
        recMap.set(legacyId, { id: recId, classId: cls.id });
        receiversSynced += 1;
      }

      const findDonorByKey = db.prepare('SELECT id FROM mahabah_donors WHERE legacy_donor_key = ? LIMIT 1');
      const insDonor = db.prepare(`
        INSERT INTO mahabah_donors (id, user_id, donor_code, name, phone, whatsapp, address, assigned_receiver_id, unallocated_credit_paise, legacy_donor_key, is_active, created_at_utc, updated_at_utc)
        VALUES (?, NULL, ?, ?, ?, ?, ?, ?, 0, ?, 1, ?, ?)
      `);
      const insCommit = db.prepare(`
        INSERT INTO mahabah_commitments (id, donor_id, academic_year_id, monthly_amount_paise, effective_from_month, is_active, created_at_utc)
        VALUES (?, ?, ?, ?, 1, 1, ?)
      `);
      const insDue = db.prepare(`
        INSERT OR IGNORE INTO mahabah_monthly_dues (id, donor_id, academic_year_id, month_index, month_name, due_amount_paise, paid_amount_paise, balance_amount_paise, status, created_at_utc, updated_at_utc)
        VALUES (?, ?, ?, ?, ?, ?, 0, ?, 'PENDING', ?, ?)
      `);
      const findPayByGatewayRef = db.prepare('SELECT id FROM mahabah_payments WHERE gateway_reference = ? LIMIT 1');
      const insPay = db.prepare(`
        INSERT INTO mahabah_payments (
          id, payment_number, receipt_number, donor_id, academic_year_id, receiver_id, class_id,
          total_amount_paise, allocated_amount_paise, unallocated_amount_paise, method, gateway_reference,
          status, allocation_mode, is_backdated, received_at_utc, recorded_at_utc, recorded_by_user_id
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'CASH', ?, 'COMPLETED', ?, 0, ?, ?, ?)
      `);
      const insAlloc = db.prepare(`
        INSERT OR IGNORE INTO mahabah_payment_allocations (id, payment_id, monthly_due_id, allocated_amount_paise, allocation_mode, created_at_utc)
        VALUES (?, ?, ?, ?, ?, ?)
      `);
      const getDueRow = db.prepare('SELECT id, due_amount_paise, paid_amount_paise, balance_amount_paise FROM mahabah_monthly_dues WHERE donor_id = ? AND academic_year_id = ? AND month_index = ?');
      const updDue = db.prepare('UPDATE mahabah_monthly_dues SET paid_amount_paise = ?, balance_amount_paise = ?, status = ?, updated_at_utc = ? WHERE id = ?');
      const insReceipt = db.prepare(`
        INSERT OR IGNORE INTO mahabah_receipts (id, receipt_number, payment_id, verification_token, verification_hash, issued_at_utc)
        VALUES (?, ?, ?, ?, ?, ?)
      `);

      let donorsCreated = 0;
      let paymentsImported = 0;

      const existingDonorMap = new Map<string, string>();
      for (const row of db.prepare('SELECT id, legacy_donor_key FROM mahabah_donors WHERE legacy_donor_key IS NOT NULL').all() as Array<{
        id: string;
        legacy_donor_key: string;
      }>) {
        existingDonorMap.set(row.legacy_donor_key, row.id);
      }

      const existingGatewayRefs = new Set<string>();
      for (const row of db.prepare('SELECT gateway_reference FROM mahabah_payments WHERE gateway_reference IS NOT NULL').all() as Array<{
        gateway_reference: string;
      }>) {
        existingGatewayRefs.add(row.gateway_reference);
      }

      const existingReceiptNos = new Set<string>();
      for (const row of db.prepare('SELECT receipt_number FROM mahabah_payments').all() as Array<{ receipt_number: string }>) {
        existingReceiptNos.add(row.receipt_number);
      }

      for (const d of donations) {
        const legacyDonId = Number(d.id);
        const gatewayRef = `legacy_don_${legacyDonId}`;
        if (existingGatewayRefs.has(gatewayRef) || findPayByGatewayRef.get(gatewayRef)) continue;

        const amountPaise = Math.round(Number(d.amount || 0) * 100);
        if (amountPaise <= 0) continue;

        const recInfo = recMap.get(Number(d.receiver_id));
        const donorName = String(d.donor_name || 'Donor').trim();
        const phoneClean = String(d.donor_whatsapp || d.donor_phone || '').replace(/\D/g, '');
        const whatsapp = phoneClean.length >= 10 ? (phoneClean.length === 10 ? `91${phoneClean}` : phoneClean) : '0000000000';
        const dKey = `${donorName.toLowerCase()}_${whatsapp}`;

        let donorIdResolved = existingDonorMap.get(dKey) || (findDonorByKey.get(dKey) as { id: string } | undefined)?.id;
        if (!donorIdResolved) {
          const donorId = `dnr-lgc-${crypto.createHash('md5').update(dKey).digest('hex').slice(0, 12)}`;
          const donorCode = `DNR-LGC-${String(legacyDonId).padStart(4, '0')}`;
          const monthlyPaise = parseMonthlyPlanPaise(
            d.month_plan,
            amountPaise,
            parseMonthIndexes(String(d.verified_months || d.donation_month || '')).length
          );
          const createdIso = toSafeIso(d.created_at, now);

          insDonor.run(
            donorId,
            donorCode,
            donorName,
            String(d.donor_phone || ''),
            whatsapp,
            d.donor_address ? String(d.donor_address) : null,
            recInfo?.id || null,
            dKey,
            createdIso,
            now
          );
          insCommit.run(`cmt-${donorId}`, donorId, ay.id, monthlyPaise, createdIso);
          for (const m of ACADEMIC_MONTHS) {
            insDue.run(`due-${donorId}-${m.index}`, donorId, ay.id, m.index, m.name, monthlyPaise, monthlyPaise, createdIso, now);
          }
          existingDonorMap.set(dKey, donorId);
          donorIdResolved = donorId;
          donorsCreated += 1;
        }
        const donorRow = { id: donorIdResolved };

        const receiptNo = String(d.receipt_no || `MHB-LGC-${legacyDonId}`).trim();
        const safeReceiptNo = existingReceiptNos.has(receiptNo) ? `${receiptNo}-${legacyDonId}` : receiptNo;
        existingReceiptNos.add(safeReceiptNo);
        existingGatewayRefs.add(gatewayRef);
        const payId = `pay-lgc-${legacyDonId}`;
        const payNo = `PAY-LGC-${String(legacyDonId).padStart(5, '0')}`;
        const recordedIso = toSafeIso(d.created_at, now);
        const receivedIso = toSafeIso(d.donation_date, recordedIso, true);

        const targetMonths = parseMonthIndexes(String(d.verified_months || d.donation_month || ''));
        const allocMode = targetMonths.length > 0 ? 'MANUAL' : 'FIFO';

        // Allocate evenly across explicitly paid months (e.g. ₹600 for 3 months = ₹200/mo),
        // or FIFO across unpaid months when no specific months are listed.
        let remaining = amountPaise;
        let allocated = 0;
        const pendingAllocs: Array<{ dueId: string; addPaise: number; newPaid: number; newBal: number; statusAfter: string }> = [];

        if (targetMonths.length > 0) {
          const perMonth = Math.floor(amountPaise / targetMonths.length);
          let extra = amountPaise - perMonth * targetMonths.length;
          for (const mIdx of targetMonths) {
            const due = getDueRow.get(donorRow.id, ay.id, mIdx) as
              | { id: string; due_amount_paise: number; paid_amount_paise: number; balance_amount_paise: number }
              | undefined;
            if (!due) continue;
            const take = perMonth + (extra > 0 ? 1 : 0);
            if (extra > 0) extra -= 1;
            if (take <= 0) continue;
            const newPaid = due.paid_amount_paise + take;
            const newBal = Math.max(0, due.due_amount_paise - newPaid);
            pendingAllocs.push({
              dueId: due.id,
              addPaise: take,
              newPaid,
              newBal,
              statusAfter: newBal === 0 ? 'PAID' : 'PARTIAL',
            });
            remaining -= take;
            allocated += take;
          }
        } else {
          for (const mIdx of [1, 2, 3, 4, 5, 6, 7, 8, 9, 10]) {
            if (remaining <= 0) break;
            const due = getDueRow.get(donorRow.id, ay.id, mIdx) as
              | { id: string; due_amount_paise: number; paid_amount_paise: number; balance_amount_paise: number }
              | undefined;
            if (!due || due.balance_amount_paise <= 0) continue;
            const take = Math.min(remaining, due.balance_amount_paise);
            const newPaid = due.paid_amount_paise + take;
            const newBal = Math.max(0, due.due_amount_paise - newPaid);
            pendingAllocs.push({
              dueId: due.id,
              addPaise: take,
              newPaid,
              newBal,
              statusAfter: newBal === 0 ? 'PAID' : 'PARTIAL',
            });
            remaining -= take;
            allocated += take;
          }
        }

        insPay.run(
          payId,
          payNo,
          safeReceiptNo,
          donorRow.id,
          ay.id,
          recInfo?.id || null,
          recInfo?.classId || null,
          amountPaise,
          allocated,
          remaining,
          gatewayRef,
          allocMode,
          receivedIso,
          recordedIso,
          actorUserId
        );

        for (const pa of pendingAllocs) {
          insAlloc.run(`alc-${payId}-${pa.dueId}`, payId, pa.dueId, pa.addPaise, allocMode, recordedIso);
          updDue.run(pa.newPaid, pa.newBal, pa.statusAfter, now, pa.dueId);
        }

        if (remaining > 0) {
          db.prepare(`UPDATE mahabah_donors SET unallocated_credit_paise = unallocated_credit_paise + ?, updated_at_utc = ? WHERE id = ?`).run(
            remaining,
            now,
            donorRow.id
          );
        }

        insReceipt.run(
          `rcp-${payId}`,
          safeReceiptNo,
          payId,
          crypto.randomBytes(16).toString('hex'),
          crypto.createHash('sha256').update(`${payId}:${safeReceiptNo}:${amountPaise}`).digest('hex'),
          recordedIso
        );
        paymentsImported += 1;
      }

      // Sync class_handovers cleanly
      let handoversImported = 0;
      const insHo = db.prepare(`
        INSERT OR IGNORE INTO mahabah_cash_handovers (
          id, handover_number, receiver_id, class_id, stage, submitted_amount_paise,
          leader_verified_amount_paise, admin_deposited_amount_paise, admin_remarks,
          bank_account_ref, deposit_slip_no, submitted_at_utc, leader_verified_at_utc, admin_deposited_at_utc
        ) VALUES (?, ?, ?, ?, 'ADMIN_DEPOSITED', ?, ?, ?, ?, 'LEGACY-PORTAL', ?, ?, ?, ?)
      `);

      for (const h of handovers) {
        const legacyHoId = Number(h.id);
        const classCode = String(h.class_name || 'THQ').trim().toUpperCase();
        const cls = getClassByCode.get(classCode) as { id: string } | undefined;
        if (!cls) continue;

        const firstRec = db.prepare('SELECT id FROM mahabah_receivers WHERE class_id = ? LIMIT 1').get(cls.id) as { id: string } | undefined;
        if (!firstRec) continue;

        const amountPaise = Math.round(Number(h.amount || 0) * 100);
        if (amountPaise <= 0) continue;

        const hoNo = `LGC-HO-${legacyHoId}`;
        const createdIso = toSafeIso(h.created_at, now);
        const hoRes = insHo.run(
          `ho-lgc-${legacyHoId}`,
          hoNo,
          firstRec.id,
          cls.id,
          amountPaise,
          amountPaise,
          amountPaise,
          `Synced from Legacy (${String(h.leader_name || '')} • ${String(h.handover_month || '')})`,
          String(h.receipt_no || hoNo),
          createdIso,
          createdIso,
          createdIso
        );
        handoversImported += Number(hoRes.changes || 0);
      }

      recordAuditLog(db, {
        userId: actorUserId,
        projectSlug: 'al-mahabah',
        action: 'LEGACY_MYSQL_SYNC_COMPLETED',
        entityType: 'legacy_mysql',
        entityId: cfg.database,
        newValue: { receiversSynced, donorsCreated, paymentsImported, handoversImported },
      });

      return { receiversSynced, donorsCreated, paymentsImported, handoversImported };
    });
  } finally {
    if (conn) {
      try {
        await conn.end();
      } catch {}
    }
  }
}
