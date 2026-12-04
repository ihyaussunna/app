-- =====================================================================
-- IHYAUSSUNNA CENTRAL DIGITAL PLATFORM - MYSQL PRODUCTION MIGRATION
-- Engine: InnoDB, utf8mb4, TIMESTAMPTZ semantics via DATETIME(3) UTC
-- Zero FesPro references. Extensible multi-project architecture.
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS projects (
  id VARCHAR(64) PRIMARY KEY,
  slug VARCHAR(64) NOT NULL UNIQUE,
  name VARCHAR(191) NOT NULL,
  tagline VARCHAR(255),
  description TEXT,
  module_status VARCHAR(32) NOT NULL DEFAULT 'AUDIT_PENDING',
  route_prefix VARCHAR(128) NOT NULL,
  is_public_listed TINYINT(1) NOT NULL DEFAULT 1,
  display_order INT NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id VARCHAR(64) PRIMARY KEY,
  name VARCHAR(191) NOT NULL,
  username VARCHAR(100) NOT NULL UNIQUE,
  email VARCHAR(191) UNIQUE,
  phone VARCHAR(32),
  password_hash TEXT NOT NULL,
  global_role VARCHAR(32) NOT NULL DEFAULT 'STAFF',
  mfa_enabled TINYINT(1) NOT NULL DEFAULT 0,
  mfa_secret_enc TEXT,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  failed_login_attempts INT NOT NULL DEFAULT 0,
  locked_until_utc DATETIME(3),
  last_login_utc DATETIME(3),
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_project_access (
  id VARCHAR(64) PRIMARY KEY,
  user_id VARCHAR(64) NOT NULL,
  project_id VARCHAR(64) NOT NULL,
  project_role VARCHAR(32) NOT NULL,
  permissions_json JSON,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  assigned_by VARCHAR(64),
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_user_project (user_id, project_id),
  CONSTRAINT fk_upa_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_upa_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sessions (
  id VARCHAR(64) PRIMARY KEY,
  token_hash VARCHAR(128) NOT NULL UNIQUE,
  user_id VARCHAR(64) NOT NULL,
  csrf_secret VARCHAR(128) NOT NULL,
  mfa_verified TINYINT(1) NOT NULL DEFAULT 0,
  ip_address VARCHAR(64),
  user_agent VARCHAR(512),
  expires_at_utc DATETIME(3) NOT NULL,
  revoked_at_utc DATETIME(3),
  created_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_sessions_user (user_id),
  CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id VARCHAR(64) PRIMARY KEY,
  user_id VARCHAR(64) NOT NULL,
  token_hash VARCHAR(128) NOT NULL UNIQUE,
  expires_at_utc DATETIME(3) NOT NULL,
  used_at_utc DATETIME(3),
  created_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  CONSTRAINT fk_prt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_logs (
  id VARCHAR(64) PRIMARY KEY,
  user_id VARCHAR(64),
  project_slug VARCHAR(64),
  actor_role VARCHAR(64),
  action VARCHAR(128) NOT NULL,
  entity_type VARCHAR(64) NOT NULL,
  entity_id VARCHAR(64) NOT NULL,
  previous_value_json JSON,
  new_value_json JSON,
  remarks TEXT,
  ip_address VARCHAR(64),
  user_agent VARCHAR(512),
  created_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_audit_entity (project_slug, entity_type, entity_id),
  INDEX idx_audit_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mahabah_academic_years (
  id VARCHAR(64) PRIMARY KEY,
  code VARCHAR(32) NOT NULL UNIQUE,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  created_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mahabah_classes (
  id VARCHAR(64) PRIMARY KEY,
  code VARCHAR(32) NOT NULL UNIQUE,
  name VARCHAR(128) NOT NULL,
  academic_year_id VARCHAR(64) NOT NULL,
  leader_user_id VARCHAR(64),
  target_amount DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
  created_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  CONSTRAINT fk_mc_ay FOREIGN KEY (academic_year_id) REFERENCES mahabah_academic_years(id),
  CONSTRAINT fk_mc_leader FOREIGN KEY (leader_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mahabah_receivers (
  id VARCHAR(64) PRIMARY KEY,
  user_id VARCHAR(64) NOT NULL UNIQUE,
  class_id VARCHAR(64) NOT NULL,
  reg_number VARCHAR(64) NOT NULL,
  hn_number VARCHAR(32) NOT NULL,
  is_verified TINYINT(1) NOT NULL DEFAULT 0,
  verified_at_utc DATETIME(3),
  legacy_receiver_id INT UNIQUE,
  created_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_class_hn (class_id, hn_number),
  CONSTRAINT fk_mr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_mr_class FOREIGN KEY (class_id) REFERENCES mahabah_classes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mahabah_donors (
  id VARCHAR(64) PRIMARY KEY,
  user_id VARCHAR(64) UNIQUE,
  donor_code VARCHAR(32) NOT NULL UNIQUE,
  name VARCHAR(191) NOT NULL,
  phone VARCHAR(32),
  whatsapp VARCHAR(32) NOT NULL,
  email VARCHAR(191),
  address TEXT,
  assigned_receiver_id VARCHAR(64),
  unallocated_credit DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  CONSTRAINT fk_md_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_md_receiver FOREIGN KEY (assigned_receiver_id) REFERENCES mahabah_receivers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mahabah_monthly_dues (
  id VARCHAR(64) PRIMARY KEY,
  donor_id VARCHAR(64) NOT NULL,
  academic_year_id VARCHAR(64) NOT NULL,
  month_index INT NOT NULL,
  month_name VARCHAR(32) NOT NULL,
  due_amount DECIMAL(10, 2) NOT NULL,
  paid_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  balance_amount DECIMAL(10, 2) NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'PENDING',
  created_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_donor_ay_month (donor_id, academic_year_id, month_index),
  CONSTRAINT fk_mmd_donor FOREIGN KEY (donor_id) REFERENCES mahabah_donors(id) ON DELETE CASCADE,
  CONSTRAINT fk_mmd_ay FOREIGN KEY (academic_year_id) REFERENCES mahabah_academic_years(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mahabah_payments (
  id VARCHAR(64) PRIMARY KEY,
  payment_number VARCHAR(64) NOT NULL UNIQUE,
  receipt_number VARCHAR(64) NOT NULL UNIQUE,
  donor_id VARCHAR(64) NOT NULL,
  academic_year_id VARCHAR(64) NOT NULL,
  receiver_id VARCHAR(64),
  class_id VARCHAR(64),
  total_amount DECIMAL(12, 2) NOT NULL,
  allocated_amount DECIMAL(12, 2) NOT NULL,
  unallocated_amount DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
  method VARCHAR(32) NOT NULL,
  gateway_reference VARCHAR(128) UNIQUE,
  status VARCHAR(16) NOT NULL DEFAULT 'COMPLETED',
  allocation_mode VARCHAR(16) NOT NULL DEFAULT 'FIFO',
  is_backdated TINYINT(1) NOT NULL DEFAULT 0,
  backdate_reason TEXT,
  received_at_utc DATETIME(3) NOT NULL,
  recorded_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  recorded_by_user_id VARCHAR(64),
  CONSTRAINT fk_mp_donor FOREIGN KEY (donor_id) REFERENCES mahabah_donors(id),
  CONSTRAINT fk_mp_ay FOREIGN KEY (academic_year_id) REFERENCES mahabah_academic_years(id),
  CONSTRAINT fk_mp_receiver FOREIGN KEY (receiver_id) REFERENCES mahabah_receivers(id),
  CONSTRAINT fk_mp_class FOREIGN KEY (class_id) REFERENCES mahabah_classes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mahabah_payment_allocations (
  id VARCHAR(64) PRIMARY KEY,
  payment_id VARCHAR(64) NOT NULL,
  monthly_due_id VARCHAR(64) NOT NULL,
  allocated_amount DECIMAL(10, 2) NOT NULL,
  allocation_mode VARCHAR(16) NOT NULL,
  created_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_payment_due (payment_id, monthly_due_id),
  CONSTRAINT fk_mpa_payment FOREIGN KEY (payment_id) REFERENCES mahabah_payments(id),
  CONSTRAINT fk_mpa_due FOREIGN KEY (monthly_due_id) REFERENCES mahabah_monthly_dues(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mahabah_cash_handovers (
  id VARCHAR(64) PRIMARY KEY,
  handover_number VARCHAR(64) NOT NULL UNIQUE,
  receiver_id VARCHAR(64) NOT NULL,
  class_id VARCHAR(64) NOT NULL,
  class_leader_user_id VARCHAR(64),
  super_admin_user_id VARCHAR(64),
  submitted_amount DECIMAL(12, 2) NOT NULL,
  leader_verified_amount DECIMAL(12, 2),
  discrepancy_amount DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
  leader_remarks TEXT,
  admin_deposited_amount DECIMAL(12, 2),
  bank_account_ref VARCHAR(128),
  deposit_slip_no VARCHAR(128),
  admin_remarks TEXT,
  stage VARCHAR(32) NOT NULL DEFAULT 'RECEIVER_SUBMITTED',
  submitted_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  leader_verified_at_utc DATETIME(3),
  admin_deposited_at_utc DATETIME(3),
  CONSTRAINT fk_mch_receiver FOREIGN KEY (receiver_id) REFERENCES mahabah_receivers(id),
  CONSTRAINT fk_mch_class FOREIGN KEY (class_id) REFERENCES mahabah_classes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mahabah_cash_handover_items (
  id VARCHAR(64) PRIMARY KEY,
  handover_id VARCHAR(64) NOT NULL,
  payment_id VARCHAR(64) NOT NULL UNIQUE,
  amount DECIMAL(10, 2) NOT NULL,
  CONSTRAINT fk_mchi_ho FOREIGN KEY (handover_id) REFERENCES mahabah_cash_handovers(id) ON DELETE CASCADE,
  CONSTRAINT fk_mchi_pay FOREIGN KEY (payment_id) REFERENCES mahabah_payments(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mahabah_cashfree_orders (
  id VARCHAR(64) PRIMARY KEY,
  order_id VARCHAR(64) NOT NULL UNIQUE,
  donor_id VARCHAR(64) NOT NULL,
  academic_year_id VARCHAR(64) NOT NULL,
  amount DECIMAL(12, 2) NOT NULL,
  currency VARCHAR(8) NOT NULL DEFAULT 'INR',
  allocation_mode VARCHAR(16) NOT NULL DEFAULT 'FIFO',
  manual_plan_json JSON,
  cf_order_id VARCHAR(128),
  payment_session_id TEXT,
  environment VARCHAR(16) NOT NULL DEFAULT 'sandbox',
  status VARCHAR(16) NOT NULL DEFAULT 'CREATED',
  verified_at_utc DATETIME(3),
  created_payment_id VARCHAR(64),
  created_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  CONSTRAINT fk_mco_donor FOREIGN KEY (donor_id) REFERENCES mahabah_donors(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mahabah_payment_gateway_events (
  id VARCHAR(64) PRIMARY KEY,
  gateway VARCHAR(32) NOT NULL DEFAULT 'cashfree',
  event_id VARCHAR(128) NOT NULL UNIQUE,
  order_id VARCHAR(64),
  event_type VARCHAR(64) NOT NULL,
  raw_payload_json JSON NOT NULL,
  signature_verified TINYINT(1) NOT NULL,
  processed_at_utc DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
