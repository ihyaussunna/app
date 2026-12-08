-- =====================================================================
-- IHYAUSSUNNA CENTRAL DIGITAL PLATFORM - SQLITE ACID SCHEMA
-- Strict Foreign Keys, Unique Constraints, Integer Paise Ledger
-- Timestamps stored in UTC ISO-8601; UI displays Asia/Kolkata.
-- =====================================================================

PRAGMA foreign_keys = ON;
PRAGMA journal_mode = WAL;

CREATE TABLE IF NOT EXISTS projects (
  id TEXT PRIMARY KEY,
  slug TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL,
  tagline TEXT NOT NULL,
  description_en TEXT NOT NULL,
  description_ml TEXT NOT NULL,
  module_status TEXT NOT NULL CHECK(module_status IN ('ACTIVE', 'AUDIT_PENDING', 'PLANNED', 'ARCHIVED')),
  route_prefix TEXT NOT NULL,
  is_public_listed INTEGER NOT NULL DEFAULT 1,
  display_order INTEGER NOT NULL DEFAULT 0,
  created_at_utc TEXT NOT NULL,
  updated_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS users (
  id TEXT PRIMARY KEY,
  name TEXT NOT NULL,
  username TEXT NOT NULL UNIQUE,
  email TEXT UNIQUE,
  phone TEXT,
  password_hash TEXT NOT NULL,
  global_role TEXT NOT NULL CHECK(global_role IN ('SUPER_ADMIN', 'STAFF', 'DONOR')),
  mfa_enabled INTEGER NOT NULL DEFAULT 0,
  mfa_secret_enc TEXT,
  is_active INTEGER NOT NULL DEFAULT 1,
  failed_login_attempts INTEGER NOT NULL DEFAULT 0,
  locked_until_utc TEXT,
  last_login_utc TEXT,
  created_at_utc TEXT NOT NULL,
  updated_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS user_project_access (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  project_id TEXT NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
  project_role TEXT NOT NULL CHECK(project_role IN ('PROJECT_ADMIN', 'ACCOUNTANT', 'CLASS_LEADER', 'RECEIVER', 'EDITOR', 'VIEWER', 'DONOR')),
  permissions_json TEXT NOT NULL DEFAULT '[]',
  is_active INTEGER NOT NULL DEFAULT 1,
  assigned_by TEXT REFERENCES users(id),
  created_at_utc TEXT NOT NULL,
  updated_at_utc TEXT NOT NULL,
  UNIQUE(user_id, project_id)
);

CREATE TABLE IF NOT EXISTS sessions (
  id TEXT PRIMARY KEY,
  token_hash TEXT NOT NULL UNIQUE,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  csrf_secret TEXT NOT NULL,
  mfa_verified INTEGER NOT NULL DEFAULT 0,
  ip_address TEXT,
  user_agent TEXT,
  expires_at_utc TEXT NOT NULL,
  revoked_at_utc TEXT,
  created_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  token_hash TEXT NOT NULL UNIQUE,
  expires_at_utc TEXT NOT NULL,
  used_at_utc TEXT,
  created_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS audit_logs (
  id TEXT PRIMARY KEY,
  user_id TEXT REFERENCES users(id),
  project_slug TEXT,
  actor_role TEXT,
  action TEXT NOT NULL,
  entity_type TEXT NOT NULL,
  entity_id TEXT NOT NULL,
  previous_value_json TEXT,
  new_value_json TEXT,
  remarks TEXT,
  ip_address TEXT,
  user_agent TEXT,
  created_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS notifications (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  project_slug TEXT,
  title TEXT NOT NULL,
  body TEXT NOT NULL,
  channel TEXT NOT NULL DEFAULT 'IN_APP',
  is_read INTEGER NOT NULL DEFAULT 0,
  created_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS public_announcements (
  id TEXT PRIMARY KEY,
  project_slug TEXT,
  title_en TEXT NOT NULL,
  title_ml TEXT NOT NULL,
  summary_en TEXT NOT NULL,
  summary_ml TEXT NOT NULL,
  category TEXT NOT NULL,
  published_at_utc TEXT NOT NULL,
  is_published INTEGER NOT NULL DEFAULT 1
);

-- =====================================================================
-- AL MAHABAH DOMAIN TABLES (INTEGER PAISE FOR EXACT CURRENCY ARITHMETIC)
-- =====================================================================

CREATE TABLE IF NOT EXISTS mahabah_academic_years (
  id TEXT PRIMARY KEY,
  code TEXT NOT NULL UNIQUE,
  start_date TEXT NOT NULL,
  end_date TEXT NOT NULL,
  is_active INTEGER NOT NULL DEFAULT 0,
  created_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS mahabah_classes (
  id TEXT PRIMARY KEY,
  code TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL,
  academic_year_id TEXT NOT NULL REFERENCES mahabah_academic_years(id),
  leader_user_id TEXT REFERENCES users(id),
  target_amount_paise INTEGER NOT NULL DEFAULT 0,
  created_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS mahabah_receivers (
  id TEXT PRIMARY KEY,
  user_id TEXT NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
  class_id TEXT NOT NULL REFERENCES mahabah_classes(id),
  reg_number TEXT NOT NULL,
  hn_number TEXT NOT NULL,
  is_verified INTEGER NOT NULL DEFAULT 1,
  verified_at_utc TEXT,
  legacy_receiver_id INTEGER UNIQUE,
  created_at_utc TEXT NOT NULL,
  UNIQUE(class_id, hn_number)
);

CREATE TABLE IF NOT EXISTS mahabah_donors (
  id TEXT PRIMARY KEY,
  user_id TEXT UNIQUE REFERENCES users(id),
  donor_code TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL,
  phone TEXT,
  whatsapp TEXT NOT NULL,
  email TEXT,
  address TEXT,
  assigned_receiver_id TEXT REFERENCES mahabah_receivers(id),
  unallocated_credit_paise INTEGER NOT NULL DEFAULT 0 CHECK(unallocated_credit_paise >= 0),
  legacy_donor_key TEXT,
  is_active INTEGER NOT NULL DEFAULT 1,
  created_at_utc TEXT NOT NULL,
  updated_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS mahabah_commitments (
  id TEXT PRIMARY KEY,
  donor_id TEXT NOT NULL REFERENCES mahabah_donors(id) ON DELETE CASCADE,
  academic_year_id TEXT NOT NULL REFERENCES mahabah_academic_years(id),
  monthly_amount_paise INTEGER NOT NULL CHECK(monthly_amount_paise > 0),
  effective_from_month INTEGER NOT NULL CHECK(effective_from_month BETWEEN 1 AND 10),
  is_active INTEGER NOT NULL DEFAULT 1,
  created_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS mahabah_commitment_requests (
  id TEXT PRIMARY KEY,
  donor_id TEXT NOT NULL REFERENCES mahabah_donors(id) ON DELETE CASCADE,
  academic_year_id TEXT NOT NULL REFERENCES mahabah_academic_years(id),
  current_amount_paise INTEGER NOT NULL,
  requested_amount_paise INTEGER NOT NULL CHECK(requested_amount_paise > 0),
  effective_from_month INTEGER NOT NULL CHECK(effective_from_month BETWEEN 1 AND 10),
  reason TEXT,
  status TEXT NOT NULL DEFAULT 'PENDING' CHECK(status IN ('PENDING', 'APPROVED', 'REJECTED')),
  reviewed_by_user_id TEXT REFERENCES users(id),
  reviewed_at_utc TEXT,
  created_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS mahabah_monthly_dues (
  id TEXT PRIMARY KEY,
  donor_id TEXT NOT NULL REFERENCES mahabah_donors(id) ON DELETE CASCADE,
  academic_year_id TEXT NOT NULL REFERENCES mahabah_academic_years(id),
  month_index INTEGER NOT NULL CHECK(month_index BETWEEN 1 AND 10),
  month_name TEXT NOT NULL,
  due_amount_paise INTEGER NOT NULL CHECK(due_amount_paise >= 0),
  paid_amount_paise INTEGER NOT NULL DEFAULT 0 CHECK(paid_amount_paise >= 0),
  balance_amount_paise INTEGER NOT NULL CHECK(balance_amount_paise >= 0),
  status TEXT NOT NULL DEFAULT 'PENDING' CHECK(status IN ('PENDING', 'PARTIAL', 'PAID')),
  created_at_utc TEXT NOT NULL,
  updated_at_utc TEXT NOT NULL,
  UNIQUE(donor_id, academic_year_id, month_index)
);

CREATE TABLE IF NOT EXISTS mahabah_payments (
  id TEXT PRIMARY KEY,
  payment_number TEXT NOT NULL UNIQUE,
  receipt_number TEXT NOT NULL UNIQUE,
  donor_id TEXT NOT NULL REFERENCES mahabah_donors(id),
  academic_year_id TEXT NOT NULL REFERENCES mahabah_academic_years(id),
  receiver_id TEXT REFERENCES mahabah_receivers(id),
  class_id TEXT REFERENCES mahabah_classes(id),
  total_amount_paise INTEGER NOT NULL CHECK(total_amount_paise > 0),
  allocated_amount_paise INTEGER NOT NULL CHECK(allocated_amount_paise >= 0),
  unallocated_amount_paise INTEGER NOT NULL DEFAULT 0 CHECK(unallocated_amount_paise >= 0),
  method TEXT NOT NULL CHECK(method IN ('CASH', 'UPI', 'CASHFREE_ONLINE', 'BANK_TRANSFER')),
  gateway_reference TEXT UNIQUE,
  bank_name TEXT,
  status TEXT NOT NULL DEFAULT 'COMPLETED' CHECK(status IN ('COMPLETED', 'REVERSED')),
  allocation_mode TEXT NOT NULL CHECK(allocation_mode IN ('FIFO', 'MANUAL')),
  is_backdated INTEGER NOT NULL DEFAULT 0,
  backdate_reason TEXT,
  received_at_utc TEXT NOT NULL,
  recorded_at_utc TEXT NOT NULL,
  recorded_by_user_id TEXT REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS mahabah_payment_allocations (
  id TEXT PRIMARY KEY,
  payment_id TEXT NOT NULL REFERENCES mahabah_payments(id),
  monthly_due_id TEXT NOT NULL REFERENCES mahabah_monthly_dues(id),
  allocated_amount_paise INTEGER NOT NULL CHECK(allocated_amount_paise > 0),
  allocation_mode TEXT NOT NULL CHECK(allocation_mode IN ('FIFO', 'MANUAL')),
  created_at_utc TEXT NOT NULL,
  UNIQUE(payment_id, monthly_due_id)
);

CREATE TABLE IF NOT EXISTS mahabah_unallocated_credit_ledger (
  id TEXT PRIMARY KEY,
  donor_id TEXT NOT NULL REFERENCES mahabah_donors(id) ON DELETE CASCADE,
  payment_id TEXT NOT NULL REFERENCES mahabah_payments(id),
  delta_paise INTEGER NOT NULL,
  balance_after_paise INTEGER NOT NULL CHECK(balance_after_paise >= 0),
  entry_type TEXT NOT NULL CHECK(entry_type IN ('CREDIT_ADDED', 'CREDIT_APPLIED', 'CREDIT_REVERSED')),
  remarks TEXT,
  created_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS mahabah_payment_reversals (
  id TEXT PRIMARY KEY,
  original_payment_id TEXT NOT NULL UNIQUE REFERENCES mahabah_payments(id),
  reversal_number TEXT NOT NULL UNIQUE,
  reversed_amount_paise INTEGER NOT NULL CHECK(reversed_amount_paise > 0),
  reason TEXT NOT NULL,
  approved_by_user_id TEXT NOT NULL REFERENCES users(id),
  created_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS mahabah_receipts (
  id TEXT PRIMARY KEY,
  receipt_number TEXT NOT NULL UNIQUE,
  payment_id TEXT NOT NULL UNIQUE REFERENCES mahabah_payments(id),
  verification_token TEXT NOT NULL UNIQUE,
  verification_hash TEXT NOT NULL,
  issued_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS mahabah_cash_handovers (
  id TEXT PRIMARY KEY,
  handover_number TEXT NOT NULL UNIQUE,
  receiver_id TEXT NOT NULL REFERENCES mahabah_receivers(id),
  class_id TEXT NOT NULL REFERENCES mahabah_classes(id),
  class_leader_user_id TEXT REFERENCES users(id),
  super_admin_user_id TEXT REFERENCES users(id),
  submitted_amount_paise INTEGER NOT NULL CHECK(submitted_amount_paise > 0),
  leader_verified_amount_paise INTEGER,
  discrepancy_paise INTEGER NOT NULL DEFAULT 0,
  leader_remarks TEXT,
  admin_deposited_amount_paise INTEGER,
  bank_account_ref TEXT,
  deposit_slip_no TEXT,
  admin_remarks TEXT,
  stage TEXT NOT NULL DEFAULT 'RECEIVER_SUBMITTED' CHECK(stage IN ('RECEIVER_SUBMITTED', 'LEADER_VERIFIED', 'LEADER_REJECTED', 'ADMIN_DEPOSITED')),
  submitted_at_utc TEXT NOT NULL,
  leader_verified_at_utc TEXT,
  admin_deposited_at_utc TEXT
);

CREATE TABLE IF NOT EXISTS mahabah_cash_handover_items (
  id TEXT PRIMARY KEY,
  handover_id TEXT NOT NULL REFERENCES mahabah_cash_handovers(id) ON DELETE CASCADE,
  payment_id TEXT NOT NULL UNIQUE REFERENCES mahabah_payments(id),
  amount_paise INTEGER NOT NULL CHECK(amount_paise > 0)
);

CREATE TABLE IF NOT EXISTS mahabah_cashfree_orders (
  id TEXT PRIMARY KEY,
  order_id TEXT NOT NULL UNIQUE,
  donor_id TEXT NOT NULL REFERENCES mahabah_donors(id),
  academic_year_id TEXT NOT NULL REFERENCES mahabah_academic_years(id),
  amount_paise INTEGER NOT NULL CHECK(amount_paise > 0),
  currency TEXT NOT NULL DEFAULT 'INR',
  allocation_mode TEXT NOT NULL DEFAULT 'FIFO' CHECK(allocation_mode IN ('FIFO', 'MANUAL')),
  manual_plan_json TEXT,
  cf_order_id TEXT,
  payment_session_id TEXT,
  environment TEXT NOT NULL DEFAULT 'sandbox',
  status TEXT NOT NULL DEFAULT 'CREATED' CHECK(status IN ('CREATED', 'PENDING', 'PAID', 'FAILED', 'EXPIRED', 'REFUNDED')),
  verified_at_utc TEXT,
  created_payment_id TEXT REFERENCES mahabah_payments(id),
  created_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS mahabah_payment_gateway_events (
  id TEXT PRIMARY KEY,
  gateway TEXT NOT NULL DEFAULT 'cashfree',
  event_id TEXT NOT NULL UNIQUE,
  order_id TEXT,
  event_type TEXT NOT NULL,
  raw_payload_json TEXT NOT NULL,
  signature_verified INTEGER NOT NULL CHECK(signature_verified IN (0, 1)),
  processed_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS mahabah_whatsapp_messages (
  id TEXT PRIMARY KEY,
  donor_id TEXT REFERENCES mahabah_donors(id),
  payment_id TEXT REFERENCES mahabah_payments(id),
  recipient_phone TEXT NOT NULL,
  message_type TEXT NOT NULL,
  template_name TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'QUEUED',
  provider_wamid TEXT UNIQUE,
  error_message TEXT,
  sent_at_utc TEXT,
  created_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS mahabah_whatsapp_settings (
  id TEXT PRIMARY KEY,
  auto_send_on_payment INTEGER NOT NULL DEFAULT 1,
  default_template TEXT NOT NULL DEFAULT 'al_mahabah_awareness_ml',
  default_language TEXT NOT NULL DEFAULT 'ml',
  reminder_day_1 INTEGER NOT NULL DEFAULT 1,
  reminder_day_2 INTEGER NOT NULL DEFAULT 10,
  auto_retry_failed INTEGER NOT NULL DEFAULT 0,
  updated_at_utc TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS mahabah_expenses (
  id TEXT PRIMARY KEY,
  category TEXT NOT NULL,
  description TEXT NOT NULL,
  amount_paise INTEGER NOT NULL CHECK(amount_paise > 0),
  approved_by_user_id TEXT NOT NULL REFERENCES users(id),
  spent_at_utc TEXT NOT NULL,
  created_at_utc TEXT NOT NULL
);
