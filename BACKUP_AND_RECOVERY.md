# IHYAUSSUNNA – Backup, Disaster Recovery & Rollback Plan

---

## 1. Authoritative Data Protection Policy

- Legacy production database (`u788415270_mahabha`) remains **100% read-only / untouched** throughout development, testing, and staging migration.
- Financial records inside `mahabah_payments` are **immutable after confirmation**: edits and deletes are blocked; errors generate signed reversal records in `mahabah_payment_reversals`.

---

## 2. Automated Backup Schedule (MySQL / MariaDB Production)

1. **Daily Automated Snapshot**:
   - Cron-triggered `mysqldump --single-transaction --routines --triggers` compressed (`gzip`) and SHA-256 checksummed.
   - Stored outside public web roots (`private_backups/` / offsite encrypted bucket).
2. **Pre-Migration Mandatory Checkpoint**:
   - Full snapshot taken immediately prior to running any legacy ETL script (`scripts/migrate-legacy.ts`).
3. **Financial Checksum Gate**:
   - Every backup & restore verification computes row counts and `SUM(total_amount_paise)` / `SUM(amount)` reconciliation before traffic resumes.

---

## 3. Tested Restoration & Recovery Procedure

1. Place application portal in maintenance boundary (`503 Maintenance`).
2. Provision isolated staging verification DB and restore latest verified SQL snapshot.
3. Verify table counts (`projects`, `users`, `mahabah_donors`, `mahabah_monthly_dues`, `mahabah_payments`, `mahabah_cash_handovers`, `audit_logs`).
4. Verify zero discrepancy between total payments, allocations, unallocated credit balances, and institutional deposit slips.
5. Switch live connection string / symlink and resume traffic after smoke tests pass.
