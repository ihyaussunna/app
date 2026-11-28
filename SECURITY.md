# NEW AL MAHABAH – Security Architecture & Data Protection Standard

---

## 1. Security Architecture Principles

NEW AL MAHABAH handles institutional financial collections, donor phone numbers, and WhatsApp communication logs. Security is built into the architecture using a **Defense-in-Depth** model.

```mermaid
graph TD
    subgraph Perimeter["Perimeter & Transport Security"]
        Cloudflare["DDoS Protection & WAF"]
        TLS["TLS 1.3 Transport Encryption"]
        Headers["Strict Security Headers (CSP, HSTS)"]
    end

    subgraph AuthLayer["Authentication & Authorization"]
        Argon2["Argon2id Password Hashing"]
        HttpOnly["Encrypted HttpOnly Session Cookies"]
        RBAC["Multi-Tenant RBAC Guard (Zero-Trust)"]
    end

    subgraph AppData["Application & Data Security"]
        Zod["Zod Strict Runtime Validation"]
        PrismaParam["Prisma Parameterized Queries (Zero SQLi)"]
        HMAC["HMAC-SHA256 Webhook Signatures"]
        AuditLog["Tamper-Evident Audit Logging"]
    end

    Perimeter --> AuthLayer
    AuthLayer --> AppData
```

---

## 2. Threat Modeling & OWASP Top 10 Mitigations

| OWASP Vulnerability | Threat Scenario | NEW AL MAHABAH Countermeasure |
| :--- | :--- | :--- |
| **A01: Broken Access Control** | A receiver attempts to view another class's donors or edit admin totals. | Strict tenant boundary enforcement at the database query level (`WHERE receiverId = session.user.receiverProfileId`). Server Actions explicitly verify session claims before executing queries. |
| **A02: Cryptographic Failures** | Plain text passwords in database (as found in legacy audit). | All passwords upgraded to **Argon2id** (memory cost: 65,536 KiB, time cost: 3 iterations). Sensitive API keys and tokens stored in secured `.env` files with `chmod 600`. |
| **A03: Injection (SQL / XSS)** | Malicious donor names or notes containing SQL or script tags. | **Prisma ORM** uses 100% parameterized queries under the hood, making SQL injection impossible. React/Next.js automatically escapes JSX outputs, neutralizing Stored and Reflected XSS. |
| **A04: Insecure Design** | Double-submission of donations resulting in duplicate receipts. | Time-window idempotency filters duplicate entries within 15 seconds. Financial totals are validated with double-entry reconciliation before status flips to `VERIFIED`. |
| **A05: Security Misconfiguration**| Exposed debug files or open directory indexing. | Production build strips source maps. Nginx blocks direct access to `.env`, `.git`, and private directories. Disables `X-Powered-By` headers. |
| **A06: Vulnerable Components** | Outdated npm packages. | Automated dependency vulnerability scans via `npm audit` and Dependabot alerts. |
| **A07: Auth & Identification** | Brute-force credential guessing on receiver accounts. | Sliding-window rate limiting on login routes (5 attempts per 15 minutes per IP). Progressive delay on failed authentication attempts. |
| **A08: Software & Data Integrity**| Forged incoming webhooks from attackers mimicking Meta or Razorpay. | Mandatory **HMAC-SHA256** cryptographic signature validation with timing-safe string comparison (`crypto.timingSafeEqual`) on all webhook endpoints. |
| **A09: Logging & Monitoring** | Unauthorized financial edits occur without accountability. | The `AuditLog` table permanently captures user ID, IP address, user agent, old value, and new value for every financial update, deletion, or verification. |
| **A10: SSRF** | Attacker supplies custom image URL for receipt generation. | Dynamic receipt rendering uses local internal templates and vectors only; external resource fetching is strictly prohibited. |

---

## 3. Cryptographic Receipt Verification Token

To eliminate counterfeit donation receipts:
1. Every receipt is issued with a cryptographically secure public verification token:
   $$\text{Token} = \text{HMAC-SHA256}(\text{PaymentId} \parallel \text{Amount} \parallel \text{Timestamp}, \text{SecretSalt})$$
2. A QR code printed on the physical and digital receipt resolves to:
   ```
   https://mahabah.imsmarkaz.org/verify-receipt/{publicToken}
   ```
3. When scanned, the system fetches and displays the genuine, unalterable receipt details directly from the immutable database, instantly exposing forged slips.

---

## 4. Secure Environment Variables & Key Rotation

- Secrets are never committed to version control (`.gitignore` enforces exclusions for `.env*`).
- Production environment variables are owned exclusively by the system administrator on the Hostinger VPS.
- WhatsApp permanent system user tokens and Razorpay secret keys are rotated every 90 days according to institutional security protocol.
