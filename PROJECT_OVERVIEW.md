# NEW AL MAHABAH – Independent Donation Management & WhatsApp Automation Platform
## Project Overview & Strategic Blueprint

---

### Executive Summary

**NEW AL MAHABAH** is a next-generation, high-performance financial management and donor automation platform engineered specifically for **Ihyaussunna Markaz Students' Union (IMSU)**. It replaces fragmented legacy workflows with a unified, fintech-grade system designed to handle large-scale monthly donation pledges, multi-tier physical and digital cash collections, automated bilingual WhatsApp communications, real-time institutional handovers, and transparent financial analytics.

> [!IMPORTANT]
> **CRITICAL ARCHITECTURAL BOUNDARY: TWO INDEPENDENT SYSTEMS**
> The existing AL MAHABAH website and its legacy PHP/MySQL production system **must remain completely untouched, operational, and online**. 
> 
> Under no circumstances will development, staging, or testing alter, truncate, or inject changes into the existing production database or application scripts. NEW AL MAHABAH is built entirely from the ground up as an independent modern stack (Next.js, TypeScript, Tailwind CSS, Prisma ORM, Meta WhatsApp Cloud API, and Razorpay/Cashfree gateways). Existing records are securely imported via an idempotent, audited, read-only migration pipeline.

---

### 1. Vision, Identity & Brand Strategy

| Attribute | Specification |
| :--- | :--- |
| **Product Name** | **NEW AL MAHABAH** |
| **Full Institutional Name** | AL MAHABAH Donation Management & WhatsApp Automation Platform |
| **Institutional Owner** | Ihyaussunna Markaz Students' Union (IMSU) |
| **Official Slogan** | *“Connecting Hearts, Spreading Smiles”* (ഹൃദയങ്ങളെ കോർത്തുപിടിച്ച്, പുഞ്ചിരി വിടർത്തി) |
| **Target Scale** | 1,250+ active student campaigners/receivers across 17 institutional classes, tens of thousands of recurring and one-time donors, multi-lakh monthly collections |
| **Visual Philosophy** | Modern Fintech meets Spiritual Elegance: deep emerald greens, clean slate surfaces, crisp typography, responsive micro-interactions, and accessible bilingual English/Malayalam layouts |

---

### 2. The Core Problem Statement & Legacy Limitations

During Phase 1 discovery and technical audit of the legacy PHP application (`_mahabha`), several fundamental bottlenecks, UX friction points, and architectural risks were identified:

1. **Denormalized Donor & Transaction Data**:
   In the legacy MySQL schema, the `donations` table merged donor personal details (`donor_name`, `donor_phone`, `donor_whatsapp`, `donor_address`) with individual payment records (`amount`, `donation_month`, `receipt_no`, `status`). When a recurring donor paid for multiple months across separate interactions, duplicate or conflicting contact records were generated, making lifetime donor tracking, segmentation, and automated reminders impossible.

2. **Absence of Native WhatsApp Automation**:
   Legacy WhatsApp interactions relied on client-side `https://wa.me/` URLs requiring manual receiver clicks. This led to skipped receipts, inconsistent formatting, lost donor touchpoints, and no systematic delivery tracking or bulk reminder capability.

3. **Multi-Step Reconciliation Bottlenecks**:
   The workflow involves student **Receivers** collecting donations (predominantly cash and UPI), which are then handed over to **Class Leaders**, who consolidate and hand over funds to the central **Admin / Accountant**. In the legacy system, tracking discrepancies between unverified receipts, class handovers, and central bank deposits required tedious manual cross-referencing.

4. **Security & Credential Vulnerabilities**:
   The legacy codebase contained hardcoded root credentials, plain text passwords for class leaders and receivers, and dangerous administrative scripts (such as `TRUNCATE TABLE receivers` inside import routines).

---

### 3. The New AL MAHABAH Paradigm

NEW AL MAHABAH introduces enterprise-grade architecture and modern product principles:

```mermaid
flowchart TD
    subgraph LegacySystem["Legacy AL MAHABAH (Untouched & Operational)"]
        OldWeb["Legacy PHP Web Interface"]
        OldDB[("Legacy MySQL Database")]
        OldWeb --- OldDB
    end

    subgraph MigrationBridge["Secure One-Way Migration Bridge"]
        ETL["Read-Only ETL Pipeline & Checksum Validator"]
    end

    subgraph NewAlMahabah["NEW AL MAHABAH (Independent Modern Platform)"]
        NextApp["Next.js 15 Fullstack App (TypeScript + Tailwind)"]
        NewDB[("Normalized MariaDB / MySQL (Prisma ORM)")]
        Auth["Auth.js / NextAuth (Argon2id + RBAC)"]
        WhatsApp["Meta WhatsApp Cloud API (Automated Queue)"]
        Payment["Payment Gateway (Razorpay/Cashfree + UPI QR)"]
        Analytics["Real-time Recharts & Financial Ledger"]

        NextApp --> Auth
        NextApp --> NewDB
        NextApp --> WhatsApp
        NextApp --> Payment
        NextApp --> Analytics
    end

    OldDB -.->|Read-Only Snapshot & Validation| ETL
    ETL -->|Idempotent Seed & Schema Migration| NewDB
```

---

### 4. Key Value Propositions

#### A. Modern Fintech User Experience
- High-contrast, clean UI built with Tailwind CSS, Lucide icons, and Radix UI primitives.
- First-class Dark and Light mode support.
- Fully responsive across smartphones, tablets, laptops, and administrative desktops.
- Instant optimistic UI updates, responsive skeleton loaders, and zero full-page reloads.

#### B. Normalized Multi-Tier Data Architecture
- Clear architectural separation between:
  - **Donors** (persistent identity, contact info, lifetime analytics).
  - **Donation Plans** (pledges: ₹100, ₹200, ₹500, ₹1000/month or custom).
  - **Installments** (10-month academic cycle: Jun, Jul, Aug, Sep, Oct, Nov, Dec, Jan, Feb, Mar).
  - **Payments & Receipts** (individual financial transactions, immutable audit logs).

#### C. Official Meta WhatsApp Cloud API Automation
- Automated instant bilingual receipt delivery upon payment verification.
- Scheduled monthly payment reminders with zero manual receiver intervention.
- Morning daily summary broadcasts to receivers highlighting today's follow-up targets.
- Real-time webhook tracking for message delivery (`sent`, `delivered`, `read`, `failed`).

#### D. Streamlined 4-Tier Role-Based Workflow
1. **Super Admin**: Complete institutional oversight, system configurations, audit logs, and gateway credentials.
2. **Accountant**: Institutional financial verification, class handover approvals, and bank deposit reconciliation.
3. **Class Leader**: Class-wide receiver monitoring, cash collection aggregation, handover generation to admin.
4. **Receiver (Student Campaigner)**: Mobile-optimized donor directory, instant donation entry, real-time UPI QR display, and follow-up tracking.

---

### 5. Development Phases & Roadmap

| Phase | Milestone | Status / Timeline |
| :--- | :--- | :--- |
| **Phase 1** | Legacy System Audit & Database Discovery | **Completed** (Schema & code audited) |
| **Phase 2** | Architecture, Data Modeling & PRISMA Specification | **Completed** (Full schema defined) |
| **Phase 3** | Fintech UI/UX Design System & Component Library | In Progress |
| **Phase 4** | NextAuth / RBAC Authentication & Session Engine | Scheduled |
| **Phase 5** | Core Donor CRM, Pledge Plans & Multi-Mode Payments | Scheduled |
| **Phase 6** | Legacy Data Migration & Financial Reconciliation Engine | Scheduled |
| **Phase 7** | WhatsApp Cloud API Automation & Webhook Handlers | Scheduled |
| **Phase 8** | Financial Analytics, Class Leaderboards & PDF Reports | Scheduled |
| **Phase 9** | Security Hardening, Audit Logging & Load Testing | Scheduled |
| **Phase 10** | Production Deployment on Hostinger & Cutover | Scheduled |

---

### 6. Summary of Core Deliverables

1. **`PROJECT_OVERVIEW.md`** *(This Document)*: Strategic vision, legacy comparison, and roadmap.
2. **`SYSTEM_ARCHITECTURE.md`**: Complete system blueprint, tech stack, and network topology.
3. **`DATABASE_SCHEMA.md`**: Production Prisma schema, entity relationships, and indexes.
4. **`DATABASE_MIGRATION.md`**: Legacy data mapping, ETL extraction, and checksum validation.
5. **`USER_ROLES.md`**: Multi-tier RBAC matrix, authorization policies, and security guardrails.
6. **`FEATURES.md`**: Functional specifications of all 7 operational modules.
7. **`API_DOCUMENTATION.md`**: OpenAPI/RESTful endpoints, Server Actions, and payload schemas.
8. **`WHATSAPP_AUTOMATION.md`**: Meta Cloud API integration, templates, queueing, and webhooks.
9. **`PAYMENT_INTEGRATION.md`**: Razorpay/Cashfree, UPI dynamic QR, and physical cash ledger.
10. **`UI_UX_DESIGN_SYSTEM.md`**: Design tokens, color system, typography, and responsive rules.
11. **`DEPLOYMENT.md`**: Hostinger VPS/Cloud deployment, PM2, Nginx, SSL, and CI/CD pipelines.
12. **`SECURITY.md`**: Threat modeling, OWASP protections, audit logs, and encryption policies.
13. **`TESTING.md`**: Unit, integration, E2E Playwright, and financial reconciliation test suites.
14. **`TODO.md`**: Exhaustive development checklist tracking execution across all 10 phases.
