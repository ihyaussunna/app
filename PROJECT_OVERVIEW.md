# IHYAUSSUNNA – Central Digital Management Platform
## Project Overview & Multi-Module Governance

---

## 1. Executive Mandate

**IHYAUSSUNNA Central Digital Management Platform** is the unified digital ecosystem of **Ihyaussunna Markaz Students' Union (IMSU)**. Rather than acting as a single-purpose fundraising tool, it provides one central authentication authority, strict project-scoped authorization boundaries, and an extensible institutional registry supporting official union projects:

| Order | Official Project | Scope & Purpose | Operational Status |
| :---: | :--- | :--- | :--- |
| **1** | **AL MAHABAH** | Institutional Donation Management, 10-Month Installments (June–March), Cash Custody Reconciliation, Cashfree PG & WhatsApp Automation | **ACTIVE (First Operational Module)** |
| **2** | **QUAF** | Cultural Festival Management System | **AUDIT_PENDING (Phase 9)** |
| **3** | **Globeats** | Digital Publishing & Magazine Platform | **AUDIT_PENDING (Phase 10)** |

> [!CAUTION]
> **Strict Project Policy**
> - **FesPro** is an independent external project and is permanently excluded from the Ihyaussunna platform codebase, database, and UI.
> - **QUAF** and **Globeats** domain workflows are intentionally locked until formal codebase and database audits are completed. No unverified features or rules are invented.

---

## 2. Two Separated Digital Experiences

1. **Public Institutional Website (`/`, `/projects/[slug]`, `/verify`)**:
   - Presents official organizational mission, vision, bilingual Malayalam/English content, announcements, media gallery, and cryptographic receipt verification.
   - Completely isolated from internal portal data, user credentials, donor rosters, and financial ledgers.
2. **Secure Management Portal (`/login`, `/portal`, `/portal/al-mahabah`, `/portal/quaf`, `/portal/globeats`)**:
   - Central Super Admin governance, user creation, project assignment matrix, MFA enrollment, session revocation ("Logout all devices"), immutable audit logs, and role-scoped project workspaces.

---

## 3. Hosting Architecture Alignment (Hostinger Business Web Hosting)

Verified compatibility against **Hostinger Business Web Hosting (`ihyaussunna.in`)**:
- **Available Capacity**: ~3 GB RAM, 2 CPU cores, 120 active processes, 60 entry processes, managed Node.js/Next.js subdomain deployment (`app.ihyaussunna.in`), MySQL/MariaDB database, Let's Encrypt SSL.
- **Architectural Adaptation**: Business Web Hosting does not permit long-running background queue daemons (`PM2`, Redis, persistent timers). Therefore, all transaction processing runs synchronously inside ACID database transactions via Next.js server routes, while scheduled WhatsApp reminders trigger cleanly via **Hostinger Cron Jobs** hitting authenticated endpoints (upgradable seamlessly to KVM VPS if dedicated daemons are added later).
