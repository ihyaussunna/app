# IHYAUSSUNNA – Central API Reference

All portal endpoints enforce server-side authentication (`ihya_session`), MFA checks, project-scoped authorization (`user_project_access`), and CSRF header validation (`x-csrf-token`) on mutations.

---

## 1. Public Endpoints (Zero Portal Data)
| Method | Endpoint | Purpose |
| :--- | :--- | :--- |
| `GET` | `/api/public/overview` | Returns official listed projects (`AL MAHABAH`, `QUAF`, `Globeats`) & public announcements |
| `GET` | `/api/receipts/verify/[token]` | Cryptographic public lookup for official receipts by verification token or receipt number |

## 2. Central SSO & Security Endpoints
| Method | Endpoint | Purpose |
| :--- | :--- | :--- |
| `POST` | `/api/auth/login` | Rate-limited Argon2id login + TOTP MFA challenge |
| `POST` | `/api/auth/logout` | Revokes active session or all user sessions (`{ allDevices: true }`) |
| `GET` | `/api/auth/session` | Returns active authenticated session, CSRF token & assigned project grants |
| `POST` | `/api/auth/mfa` | Initialize, verify, and enable/disable RFC 6238 TOTP 2FA |

## 3. Central Super Admin Endpoints (`globalRole === 'SUPER_ADMIN'`)
| Method | Endpoint | Purpose |
| :--- | :--- | :--- |
| `GET` | `/api/admin/overview` | Project registry metrics, active sessions & IST audit trail |
| `POST` | `/api/admin/projects` | Register future official Ihyaussunna modules (rejects FesPro) |
| `GET/POST` | `/api/admin/users` | Create users (Argon2id) & assign project roles |

## 4. AL MAHABAH Operational Endpoints (`projectSlug === 'al-mahabah'`)
| Method | Endpoint | Purpose |
| :--- | :--- | :--- |
| `GET` | `/api/al-mahabah/dashboard` | Live ledger aggregations (separates Recorded, Receiver Cash, Leader Custody, Institutional Deposits) |
| `GET/POST` | `/api/al-mahabah/donors` | Role-scoped donor directory & registration (generates 10 isolated monthly dues Jun–Mar) |
| `GET/POST` | `/api/al-mahabah/payments` | Transactional FIFO & Manual allocations, unallocated credit application & auditable reversals |
| `GET/POST` | `/api/al-mahabah/handovers` | 3-stage physical cash verification workflow (`submit_receiver`, `verify_leader`, `deposit_admin`) |
| `GET/POST` | `/api/al-mahabah/commitment-requests` | Donor commitment change request & admin approval preserving history |
| `GET/POST` | `/api/al-mahabah/whatsapp` | Server-side Meta WhatsApp Cloud API dispatch & log |

## 5. Cashfree Payment Gateway Endpoints
| Method | Endpoint | Purpose |
| :--- | :--- | :--- |
| `POST` | `/api/payments/cashfree/create-order` | Creates backend Cashfree order in Sandbox/Production |
| `GET` | `/api/payments/cashfree/status` | Server-side Cashfree order status verification (never trusts redirect alone) |
| `POST` | `/api/webhooks/cashfree` | Raw-body HMAC-SHA256 webhook verification with `event_id` idempotency |

## 6. Audited Project Module Shells (`AUDIT_PENDING`)
| Method | Endpoint | Purpose |
| :--- | :--- | :--- |
| `GET` | `/api/quaf` | Strict project-scoped endpoint (`quaf` access required) |
| `GET` | `/api/globeats` | Strict project-scoped endpoint (`globeats` access required) |
