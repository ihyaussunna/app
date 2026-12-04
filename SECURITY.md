# IHYAUSSUNNA – Security Architecture & Authorization Design

---

## 1. Security Boundary Separation

- **Public Institutional Website (`/`, `/projects/*`, `/verify`)**: Renders zero internal user rosters, zero donor phone lists, and zero financial ledgers. Only explicitly listed projects and published announcements are exposed.
- **Management Portal (`/portal/*`)**: Guarded strictly at every API route and data boundary by opaque server-backed session cookies, CSRF tokens, MFA enforcement, and project assignment validation.

---

## 2. Authentication, Password Hashing & Session Controls

1. **Password Storage**: Native **Argon2id** (`m=65536 KiB, t=3, p=1`, 16-byte random CSPRNG salt, 32-byte tag) verified using `crypto.timingSafeEqual`.
2. **Brute-Force Protection & Rate Limiting**: Sliding-window throttling per IP + account identifier (`12 attempts / 5 minutes`), plus automatic 15-minute account lockouts after 5 consecutive failed logins.
3. **Opaque DB-Backed Sessions (`sessions` table)**:
   - Session tokens are SHA-256 hashed before DB storage; raw secrets remain strictly in `HttpOnly`, `SameSite=Lax`, `Secure` (production) cookies.
   - Instant single-session revocation (`LOGOUT`) and **Revoke All Devices** (`LOGOUT_ALL_DEVICES`).
4. **Two-Factor Authentication (TOTP MFA - RFC 6238)**:
   - Privileged accounts can enroll Base32 authenticator secrets encrypted at rest with AES-256-GCM (`src/lib/security/totp.ts`).
5. **CSRF Protection**:
   - Every mutating portal endpoint verifies both `Origin`/`Host` consistency and timing-safe `x-csrf-token` validation tied to the session's `csrfSecret`.

---

## 3. Multi-Project RBAC & Data Isolation

Signing into the central SSO **NEVER** grants implicit access to any project:
- Every project API calls `hasProjectAccess(session, projectSlug, allowedProjectRoles)`.
- Example: A user assigned strictly to `QUAF` receives `403 Forbidden` on `/api/al-mahabah/*` and `/api/globeats/*`.
- A `DONOR` role inside `AL MAHABAH` can query **only** their own `user_id`-linked donor profile, dues, payments, and receipts (IDOR prevention).

---

## 4. Secret Hygiene & Security Headers

- Gateway credentials (`CASHFREE_APP_ID`, `CASHFREE_SECRET_KEY`, `CASHFREE_WEBHOOK_SECRET`) and Meta WhatsApp Permanent Tokens (`WHATSAPP_ACCESS_TOKEN`, `WHATSAPP_PHONE_ID`) remain strictly in server environment variables / server config files and are **never returned to frontend bundles or APIs**.
- Security response headers (`X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`) enforced globally via `next.config.ts`.
