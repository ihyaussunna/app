# IHYAUSSUNNA – Central Digital Management Platform Architecture

---

## 1. Multi-Project Platform Architecture

```mermaid
flowchart TD
    subgraph PublicExperience["A. Public Institutional Website (No Portal Data)"]
        PubHome["/ (Bilingual Home: EN / ML)"]
        PubProj["/projects/[slug] (AL MAHABAH, QUAF, Globeats)"]
        PubVerify["/verify (Receipt Token Verifier)"]
    end

    subgraph AuthSecurity["B. Central SSO & Security Boundary"]
        Login["/login (Rate Limit + Argon2id + TOTP MFA)"]
        SessionGuard["Opaque DB Sessions (HttpOnly Cookie + CSRF)"]
        RBAC["Project Access Matrix (user_project_access)"]
    end

    subgraph PortalModules["C. Scoped Management Portals"]
        Admin["/portal (Super Admin Registry, Users, Audit Logs)"]
        Mahabah["/portal/al-mahabah (Active Module + Donor Portal)"]
        Quaf["/portal/quaf (AUDIT_PENDING Shell)"]
        Globeats["/portal/globeats (AUDIT_PENDING Shell)"]
    end

    subgraph DomainEngines["D. ACID Engines & External Integrations"]
        Ledger["FIFO / Manual Allocation + Credit Ledger + Reversals"]
        Custody["3-Stage Custody (Receiver -> Leader -> Admin Deposit)"]
        Cashfree["Cashfree PG v2023-08-01 (HMAC Raw-Body Webhooks)"]
        WhatsApp["Meta WhatsApp Cloud API v21.0 (Server-Only)"]
    end

    subgraph Persistence["E. Dual-Verified Persistence"]
        SQLite["Node 24 ACID SQLite (Local Dev / Automated Test Suite)"]
        MySQL["MySQL / MariaDB 8.0 + Prisma ORM (Hostinger Production)"]
    end

    PublicExperience --> AuthSecurity
    AuthSecurity --> SessionGuard --> RBAC --> PortalModules
    PortalModules --> DomainEngines --> Persistence
```

---

## 2. Non-Negotiable Architecture Rules Enforced in Code

1. **Zero FesPro**: Excluded from schema, seed registry, UI, and explicitly rejected by `/api/admin/projects`.
2. **Audit-Before-Build**: `QUAF` and `Globeats` remain locked in `AUDIT_PENDING` shells without invented business rules.
3. **Separate Custody Layers**: Donor payments recorded (`mahabah_payments`) never mark institutional deposit until Stage 2 Leader verification and Stage 3 Super Admin bank deposit confirmation complete (`mahabah_cash_handovers`).
4. **Immutable Ledgers**: Confirmed payments are never updated or deleted; corrections execute via `reversePayment()` creating `mahabah_payment_reversals` and `audit_logs` records.
5. **UTC & IST Discipline**: Every database timestamp stores UTC ISO/DATETIME; UI surfaces convert deterministically to `Asia/Kolkata` (`DD-MM-YYYY hh:mm:ss AM/PM`).
