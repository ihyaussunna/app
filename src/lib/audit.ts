import crypto from 'node:crypto';
import type { DatabaseSync } from 'node:sqlite';
import { nowUtcIso } from './time';

export interface AuditEntryInput {
  userId?: string | null;
  projectSlug?: string | null;
  actorRole?: string | null;
  action: string;
  entityType: string;
  entityId: string;
  previousValue?: unknown;
  newValue?: unknown;
  remarks?: string | null;
  ipAddress?: string | null;
  userAgent?: string | null;
}

export function recordAuditLog(db: DatabaseSync, entry: AuditEntryInput): string {
  const id = `aud-${crypto.randomUUID()}`;
  const now = nowUtcIso();
  db.prepare(`
    INSERT INTO audit_logs (
      id, user_id, project_slug, actor_role, action, entity_type, entity_id,
      previous_value_json, new_value_json, remarks, ip_address, user_agent, created_at_utc
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
  `).run(
    id,
    entry.userId ?? null,
    entry.projectSlug ?? null,
    entry.actorRole ?? null,
    entry.action,
    entry.entityType,
    entry.entityId,
    entry.previousValue !== undefined ? JSON.stringify(entry.previousValue) : null,
    entry.newValue !== undefined ? JSON.stringify(entry.newValue) : null,
    entry.remarks ?? null,
    entry.ipAddress ?? null,
    entry.userAgent ?? null,
    now
  );
  return id;
}

export function createNotification(
  db: DatabaseSync,
  params: {
    userId: string;
    projectSlug?: string;
    title: string;
    body: string;
    channel?: string;
  }
): string {
  const id = `ntf-${crypto.randomUUID()}`;
  db.prepare(`
    INSERT INTO notifications (id, user_id, project_slug, title, body, channel, is_read, created_at_utc)
    VALUES (?, ?, ?, ?, ?, ?, 0, ?)
  `).run(id, params.userId, params.projectSlug ?? null, params.title, params.body, params.channel ?? 'IN_APP', nowUtcIso());
  return id;
}
