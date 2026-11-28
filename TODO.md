# NEW AL MAHABAH – Master Development Roadmap & TODO Tracker

---

## 📌 Executive Status Dashboard

- **Project Name**: NEW AL MAHABAH
- **Institutional Owner**: Ihyaussunna Markaz Students' Union (IMSU)
- **Primary Technology Stack**: Next.js 15 (App Router), TypeScript, Tailwind CSS, Prisma ORM, Meta WhatsApp Cloud API, Razorpay/Cashfree
- **Current Development Stage**: Phase 3 (Design System & App Implementation)

---

## 🚀 Phase-by-Phase Implementation Checklist

### PHASE 1: Existing System Audit & Database Discovery
- [x] Unpack and inspect legacy codebase (`_mahabha` PHP system).
- [x] Audit legacy database schema, column definitions, and indices.
- [x] Identify critical flaws: denormalized `donations` table, plain text credentials, lack of automated WhatsApp API.
- [x] Extract and catalog the 17 institutional classes and 1,250 receiver records.
- [x] Document legacy receipt layout coordinates and graphic templates.
- [x] Establish strict safety policy: **Zero modifications to existing production website or database**.

---

### PHASE 2: New Product Architecture & Database Design
- [x] Create comprehensive `PROJECT_OVERVIEW.md` defining project vision, brand identity, and dual-system independence.
- [x] Create `SYSTEM_ARCHITECTURE.md` specifying client, server, database, and integration tiers.
- [x] Design normalized 3NF Prisma schema in `DATABASE_SCHEMA.md` (`User`, `Class`, `ReceiverProfile`, `Donor`, `DonationPlan`, `Installment`, `Payment`, `Receipt`, `ClassHandover`, `WhatsAppMessage`, `AuditLog`).
- [x] Formulate ETL migration protocol and reconciliation script in `DATABASE_MIGRATION.md`.
- [x] Formulate Role-Based Access Control (RBAC) and permissions matrix in `USER_ROLES.md`.
- [x] Detail module specifications in `FEATURES.md`.
- [x] Document REST endpoints and Server Actions in `API_DOCUMENTATION.md`.
- [x] Design Meta WhatsApp Cloud API integration in `WHATSAPP_AUTOMATION.md`.
- [x] Design dynamic UPI QR and multi-tier cash reconciliation in `PAYMENT_INTEGRATION.md`.
- [x] Establish visual identity, tokens, and responsive rules in `UI_UX_DESIGN_SYSTEM.md`.
- [x] Document Hostinger VPS/Cloud deployment runbook in `DEPLOYMENT.md`.
- [x] Author enterprise security and OWASP hardening rules in `SECURITY.md`.
- [x] Detail quality assurance, financial checksums, and E2E tests in `TESTING.md`.

---

### PHASE 3: Fintech UI/UX Design System & Project Scaffold
- [ ] Initialize Next.js 15 application with TypeScript, Tailwind CSS, and ESLint.
- [ ] Configure `components.json` for shadcn/ui and Radix UI primitives.
- [ ] Set up bilingual font pairing (`Inter` / `Space Grotesk` + `Anek Malayalam`).
- [ ] Implement responsive layout shell with dark/light mode toggle.
- [ ] Build reusable UI atoms: `StatCard`, `SpeedometerGauge`, `DataTable`, `ActionDrawer`, `SkeletonPulse`.

---

### PHASE 4: Authentication & User Roles (RBAC)
- [ ] Configure Auth.js (NextAuth v5) with Credentials Provider.
- [ ] Implement Argon2id password hashing and verification.
- [ ] Build login screens:
  - Central Administrative & Accountant Login (Username/Email + Password + 2FA).
  - Class Leader Login (Class dropdown + Password).
  - Student Campaigner Mobile Login (Class + HN Number + Password).
- [ ] Enforce Edge Middleware route protection (`/admin/*`, `/leader/*`, `/receiver/*`).
- [ ] Add session security headers, brute-force rate limiting, and audit logging for logins.

---

### PHASE 5: Core Donor, Plans & Payment Modules
- [ ] Implement Donor Directory with real-time search, filters, and duplicate prevention.
- [ ] Build 360° Donor Profile with 10-month academic installment visual tracker (`Jun` - `Mar`).
- [ ] Build Field Donation Entry interface for student campaigners:
  - Amount input with quick-select chips (₹100, ₹200, ₹500, ₹1000).
  - Multi-month selector with automatic installment allocation.
  - Dynamic UPI QR Code generator for instant digital field collection.
- [ ] Develop bilingual high-resolution Receipt Generation Engine (Image & PDF formats with cryptographic verification tokens).
- [ ] Build Class Leader Cash Handover submission modal with auto-calculated student receipts.
- [ ] Build Central Administrative Double-Entry Verification console.

---

### PHASE 6: Existing Data Migration & Validation Pipeline
- [ ] Set up staging database from legacy MySQL export snapshot.
- [ ] Execute `migrate.ts` ETL pipeline:
  - Seed 17 Classes.
  - Import 1,250 Receivers with Argon2id password hashing.
  - Import Class Leaders.
  - Deduplicate and normalize Donors.
  - Generate normalized Plans, Installments, Payments, and Receipts.
- [ ] Run automated financial checksum validation:
  $$\Delta = \left| \sum \text{Legacy Donations} - \sum \text{New Migrated Payments} \right| = ₹0.00$$
- [ ] Generate migration audit report for IMSU central executive review.

---

### PHASE 7: WhatsApp Automation & Webhook Integration
- [ ] Register and verify WhatsApp Business Account (WABA) for AL MAHABAH.
- [ ] Submit bilingual Meta message templates for approval:
  - `mahabah_donation_receipt_v1`
  - `mahabah_monthly_reminder_v1`
  - `mahabah_receiver_daily_digest_v1`
- [ ] Implement asynchronous queue worker (`whatsapp_messages` table polling with exponential backoff).
- [ ] Build webhook handler at `/api/v1/webhooks/whatsapp` with signature verification.
- [ ] Track delivery states (`sent`, `delivered`, `read`, `failed`) on the administrative dashboard.
- [ ] Implement client-side `wa.me` fallback sharing button for offline field situations.

---

### PHASE 8: Reports, Class Leaderboard & Financial Analytics
- [ ] Build real-time Collection Speedometer and Progress Gauges.
- [ ] Develop Class Leaderboard ranking 17 classes by collection volume and participation rate.
- [ ] Implement streaming data exports to Microsoft Excel (`.xlsx`) and printable PDF.
- [ ] Generate Central Bank reconciliation statements and class handover settlement vouchers.
- [ ] Implement Receiver gamification badges for collection milestones (₹5k, ₹10k, ₹25k, ₹50k).

---

### PHASE 9: Performance, Security Hardening & Testing
- [ ] Execute unit test suite with Vitest for month logic, decimals, and token generation.
- [ ] Execute Playwright E2E tests for Receiver, Class Leader, and Admin workflows.
- [ ] Run k6 load simulation (1,250 concurrent users, 200 req/sec target).
- [ ] Perform OWASP Top 10 security audit and penetration check.
- [ ] Verify tamper-evident audit logging for all mutations.

---

### PHASE 10: Production Deployment on Hostinger & Cutover
- [ ] Provision Hostinger VPS (Ubuntu 22.04 LTS, Node.js 22 LTS, MariaDB 10.11).
- [ ] Configure Nginx reverse proxy, gzip compression, HTTP/2, and Let's Encrypt SSL.
- [ ] Set up PM2 cluster mode with automatic process restart.
- [ ] Configure production `.env` with secured credentials.
- [ ] Set up automated daily offsite database backup script in crontab.
- [ ] Execute final data snapshot synchronization.
- [ ] Verify live domain `mahabah.imsmarkaz.org` with zero downtime.
- [ ] Official launch of **NEW AL MAHABAH**!
