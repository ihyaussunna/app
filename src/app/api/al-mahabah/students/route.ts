import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { NextResponse } from 'next/server';
import { z } from 'zod';
import { ensurePlatformSeeded, getDb, withTransaction } from '@/lib/db';
import { getServerSession, hasProjectAccess, verifyCsrfRequest } from '@/lib/auth/session';
import { hashPasswordArgon2id } from '@/lib/security/password';
import { recordAuditLog } from '@/lib/audit';
import { nowUtcIso } from '@/lib/time';

const createStudentSchema = z.object({
  action: z.literal('create').optional(),
  name: z.string().min(2).max(120),
  classCode: z.string().min(1).max(20),
  hnNumber: z.string().min(1).max(20),
  regNumber: z.string().min(1).max(30),
  place: z.string().max(120).optional(),
  phone: z.string().max(20).optional(),
  password: z.string().min(6).max(100).optional(),
});

const toggleVerifySchema = z.object({
  action: z.literal('toggle_verify'),
  receiverId: z.string(),
  isVerified: z.boolean(),
});

function parseCsvLine(line: string): string[] {
  const out: string[] = [];
  let cur = '';
  let inQuotes = false;
  for (let i = 0; i < line.length; i++) {
    const ch = line[i];
    if (ch === '"') {
      inQuotes = !inQuotes;
    } else if (ch === ',' && !inQuotes) {
      out.push(cur.trim());
      cur = '';
    } else {
      cur += ch;
    }
  }
  out.push(cur.trim());
  return out;
}

export async function GET() {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah', ['PROJECT_ADMIN', 'ACCOUNTANT', 'CLASS_LEADER', 'RECEIVER']);
  if (!access.authorized || !session || !access.grant) {
    return NextResponse.json({ error: access.reason || 'Forbidden' }, { status: 403 });
  }

  const db = getDb();
  let whereSql = '';
  const args: string[] = [];
  if (access.grant.projectRole === 'CLASS_LEADER') {
    const cls = db.prepare('SELECT id FROM mahabah_classes WHERE leader_user_id = ? LIMIT 1').get(session.userId) as
      | { id: string }
      | undefined;
    whereSql = 'WHERE r.class_id = ?';
    args.push(cls?.id || '__none__');
  }

  const students = db
    .prepare(`
      SELECT
        r.id, r.user_id, r.class_id, r.reg_number, r.hn_number, r.place, r.is_verified, r.created_at_utc,
        u.name, u.username, u.phone, u.is_active,
        c.code as class_code, c.name as class_name,
        (SELECT COUNT(*) FROM mahabah_donors d WHERE d.assigned_receiver_id = r.id) as donor_count,
        (SELECT COUNT(*) FROM mahabah_payments p WHERE p.receiver_id = r.id AND p.status = 'COMPLETED') as receipt_count,
        (SELECT COALESCE(SUM(p.total_amount_paise), 0) FROM mahabah_payments p WHERE p.receiver_id = r.id AND p.status = 'COMPLETED') as collected_paise
      FROM mahabah_receivers r
      JOIN users u ON u.id = r.user_id
      JOIN mahabah_classes c ON c.id = r.class_id
      ${whereSql}
      ORDER BY collected_paise DESC, c.code ASC, CAST(r.hn_number AS INTEGER) ASC
    `)
    .all(...args);

  const classes = db.prepare('SELECT id, code, name FROM mahabah_classes ORDER BY code ASC').all();
  return NextResponse.json({ students, classes, totalCount: students.length });
}

export async function POST(req: Request) {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah', ['PROJECT_ADMIN', 'ACCOUNTANT']);
  if (!access.authorized || !session || !access.grant) {
    return NextResponse.json({ error: access.reason || 'Only Admin or Accountant can manage students' }, { status: 403 });
  }
  const csrf = await verifyCsrfRequest(session);
  if (!csrf.ok) return NextResponse.json({ error: csrf.error }, { status: 403 });

  const rawBody = await req.json().catch(() => null);
  const now = nowUtcIso();

  if (rawBody?.action === 'import_roster') {
    const candidates = [
      path.join(process.cwd(), 'src', 'data', 'students_roster.csv'),
      path.join(process.cwd(), 'legacy_audit', '_mahabha', 'Students list (Recivers).csv'),
    ];
    const csvPath = candidates.find((p) => fs.existsSync(p));
    if (!csvPath) {
      return NextResponse.json({ error: 'Official student roster CSV not found on server' }, { status: 404 });
    }

    const lines = fs.readFileSync(csvPath, 'utf8').trim().split(/\r?\n/).slice(1);
    const defaultPassHash = await hashPasswordArgon2id('Receiver@2026');

    const result = withTransaction((db) => {
      const ay = db.prepare('SELECT id FROM mahabah_academic_years WHERE is_active = 1 LIMIT 1').get() as
        | { id: string }
        | undefined;
      if (!ay) throw new Error('Active academic year not initialized');

      const getClass = db.prepare('SELECT id FROM mahabah_classes WHERE code = ? LIMIT 1');
      const insClass = db.prepare(`
        INSERT OR IGNORE INTO mahabah_classes (id, code, name, academic_year_id, leader_user_id, target_amount_paise, created_at_utc)
        VALUES (?, ?, ?, ?, NULL, 25000000, ?)
      `);
      const insUser = db.prepare(`
        INSERT OR IGNORE INTO users (id, name, username, email, phone, password_hash, global_role, mfa_enabled, is_active, created_at_utc, updated_at_utc)
        VALUES (?, ?, ?, NULL, NULL, ?, 'STAFF', 0, 1, ?, ?)
      `);
      const insAccess = db.prepare(`
        INSERT OR IGNORE INTO user_project_access (id, user_id, project_id, project_role, permissions_json, is_active, assigned_by, created_at_utc, updated_at_utc)
        VALUES (?, ?, 'proj-al-mahabah', 'RECEIVER', '["donation:create","handover:submit"]', 1, ?, ?, ?)
      `);
      const insRec = db.prepare(`
        INSERT OR IGNORE INTO mahabah_receivers (id, user_id, class_id, reg_number, hn_number, place, is_verified, verified_at_utc, created_at_utc)
        VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)
      `);
      const checkExistingRec = db.prepare('SELECT id FROM mahabah_receivers WHERE class_id = ? AND hn_number = ? LIMIT 1');
      const checkExistingUser = db.prepare('SELECT id FROM users WHERE username = ? LIMIT 1');

      let imported = 0;
      let skipped = 0;

      for (const line of lines) {
        if (!line.trim()) continue;
        const cols = parseCsvLine(line);
        const classCode = (cols[1] || '').toUpperCase().trim();
        const hnNumber = (cols[2] || '').trim();
        const regNumber = (cols[3] || '').trim();
        const name = (cols[4] || '').trim();
        const place = (cols[5] || '').trim();
        if (!classCode || !hnNumber || !name) {
          skipped += 1;
          continue;
        }

        let clsRow = getClass.get(classCode) as { id: string } | undefined;
        if (!clsRow) {
          const newClsId = `cls-${classCode.toLowerCase()}`;
          insClass.run(newClsId, classCode, `Class ${classCode}`, ay.id, now);
          clsRow = { id: newClsId };
        }

        const existsRec = checkExistingRec.get(clsRow.id, hnNumber);
        if (existsRec) {
          skipped += 1;
          continue;
        }

        const baseUsername = `${classCode.toLowerCase()}_${hnNumber.toLowerCase()}`;
        const existingUser = checkExistingUser.get(baseUsername);
        const username = existingUser ? `${baseUsername}_${regNumber || crypto.randomBytes(2).toString('hex')}` : baseUsername;
        const userId = `usr-rec-${crypto.randomUUID()}`;
        const recId = `rec-${classCode.toLowerCase()}-${hnNumber}-${crypto.randomBytes(2).toString('hex')}`;

        insUser.run(userId, name, username, defaultPassHash, now, now);
        insAccess.run(`upa-${crypto.randomUUID()}`, userId, session.userId, now, now);
        insRec.run(recId, userId, clsRow.id, regNumber || hnNumber, hnNumber, place || null, now, now);
        imported += 1;
      }

      recordAuditLog(db, {
        userId: session.userId,
        actorRole: access.grant?.projectRole || null,
        projectSlug: 'al-mahabah',
        action: 'STUDENTS_ROSTER_IMPORTED',
        entityType: 'mahabah_receivers',
        entityId: 'roster_csv',
        newValue: { imported, skipped },
      });

      return { imported, skipped, totalRows: lines.length };
    });

    return NextResponse.json({ success: true, ...result }, { status: 201 });
  }

  const parsed = createStudentSchema.safeParse(rawBody);
  if (!parsed.success) {
    return NextResponse.json({ error: 'Invalid student payload' }, { status: 400 });
  }

  const passHash = await hashPasswordArgon2id(parsed.data.password || 'Receiver@2026');
  try {
    const created = withTransaction((db) => {
      const ay = db.prepare('SELECT id FROM mahabah_academic_years WHERE is_active = 1 LIMIT 1').get() as
        | { id: string }
        | undefined;
      if (!ay) throw new Error('Active academic year missing');

      const code = parsed.data.classCode.toUpperCase().trim();
      let cls = db.prepare('SELECT id FROM mahabah_classes WHERE code = ? LIMIT 1').get(code) as { id: string } | undefined;
      if (!cls) {
        const clsId = `cls-${code.toLowerCase()}`;
        db.prepare(`
          INSERT INTO mahabah_classes (id, code, name, academic_year_id, target_amount_paise, created_at_utc)
          VALUES (?, ?, ?, ?, 25000000, ?)
        `).run(clsId, code, `Class ${code}`, ay.id, now);
        cls = { id: clsId };
      }

      const username = `${code.toLowerCase()}_${parsed.data.hnNumber.trim()}`;
      const dupUser = db.prepare('SELECT id FROM users WHERE username = ? LIMIT 1').get(username);
      if (dupUser) {
        throw new Error(`Student username ${username} already exists`);
      }

      const userId = `usr-rec-${crypto.randomUUID()}`;
      const recId = `rec-${crypto.randomUUID()}`;

      db.prepare(`
        INSERT INTO users (id, name, username, phone, password_hash, global_role, mfa_enabled, is_active, created_at_utc, updated_at_utc)
        VALUES (?, ?, ?, ?, ?, 'STAFF', 0, 1, ?, ?)
      `).run(userId, parsed.data.name.trim(), username, parsed.data.phone || null, passHash, now, now);

      db.prepare(`
        INSERT INTO user_project_access (id, user_id, project_id, project_role, permissions_json, is_active, assigned_by, created_at_utc, updated_at_utc)
        VALUES (?, ?, 'proj-al-mahabah', 'RECEIVER', '["donation:create","handover:submit"]', 1, ?, ?, ?)
      `).run(`upa-${crypto.randomUUID()}`, userId, session.userId, now, now);

      db.prepare(`
        INSERT INTO mahabah_receivers (id, user_id, class_id, reg_number, hn_number, place, is_verified, verified_at_utc, created_at_utc)
        VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)
      `).run(recId, userId, cls.id, parsed.data.regNumber.trim(), parsed.data.hnNumber.trim(), parsed.data.place?.trim() || null, now, now);

      return { id: recId, username, name: parsed.data.name.trim(), classCode: code };
    });

    return NextResponse.json({ success: true, student: created }, { status: 201 });
  } catch (err: unknown) {
    return NextResponse.json({ error: err instanceof Error ? err.message : 'Failed to create student' }, { status: 400 });
  }
}

export async function PUT(req: Request) {
  await ensurePlatformSeeded();
  const session = await getServerSession();
  const access = hasProjectAccess(session, 'al-mahabah', ['PROJECT_ADMIN', 'ACCOUNTANT']);
  if (!access.authorized || !session) {
    return NextResponse.json({ error: access.reason || 'Forbidden' }, { status: 403 });
  }
  const csrf = await verifyCsrfRequest(session);
  if (!csrf.ok) return NextResponse.json({ error: csrf.error }, { status: 403 });

  const parsed = toggleVerifySchema.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return NextResponse.json({ error: 'Invalid verification payload' }, { status: 400 });
  }

  const db = getDb();
  const now = nowUtcIso();
  db.prepare(`UPDATE mahabah_receivers SET is_verified = ?, verified_at_utc = ? WHERE id = ?`).run(
    parsed.data.isVerified ? 1 : 0,
    parsed.data.isVerified ? now : null,
    parsed.data.receiverId
  );

  return NextResponse.json({ success: true });
}
