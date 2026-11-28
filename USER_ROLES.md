# NEW AL MAHABAH – User Roles & Access Control (RBAC)

---

## 1. Role Architecture Overview

NEW AL MAHABAH implements an enterprise-grade **Role-Based Access Control (RBAC)** model with strict institutional boundary enforcement. Every operational transaction (donation entry, collection verification, cash handover, and receipt generation) is restricted by role and tenant scope.

```mermaid
graph TD
    SuperAdmin["SUPER ADMIN<br/>(IMSU Leadership / System Administrator)"]
    Accountant["ACCOUNTANT<br/>(Central Finance Committee)"]
    ClassLeader["CLASS LEADER<br/>(Class Representative - 17 Classes)"]
    Receiver["RECEIVER / CAMPAIGNER<br/>(1,250 Student Volunteers)"]
    Donor["DONOR<br/>(Public Verification Portal)"]

    SuperAdmin -->|Full Institutional Oversight| Accountant
    Accountant -->|Financial Settlement & Verification| ClassLeader
    ClassLeader -->|Class Collection & Handover| Receiver
    Receiver -->|Direct Relationship & Receipts| Donor
```

---

## 2. Institutional Role Personas & Scope

| Role | Target Persona | Institutional Scope | Primary Authentication Method |
| :--- | :--- | :--- | :--- |
| **`SUPER_ADMIN`** | IMSU President, General Secretary, System Architect | Global Institutional Access across all 17 classes, all donors, financial ledgers, and system configurations. | Username/Email + Argon2id Password + 2FA / Session OTP |
| **`ACCOUNTANT`** | Central Cashier, Treasurer, Financial Auditor | Full access to financial ledgers, bank reconciliation, central cash deposits, and class handover approvals. | Email + Argon2id Password + 2FA |
| **`CLASS_LEADER`** | Class Representative (1 per class across 17 classes) | Class-scoped access. Can view all receivers and donors in their designated class, verify physical cash collections, and submit handovers to Admin. | Class Code + Password (e.g. `THQ`, `ID3`) |
| **`RECEIVER`** | Student Campaigners (1,250 students) | Individual-scoped access. Can view assigned donors, enter new donations, view personalized collection totals, and trigger instant WhatsApp receipts. | Class + HN Number + Password (e.g. `THQ-1`) |
| **`DONOR`** | Contributors, Well-wishers, Monthly Subscribers | Self-service view only. Tokenized access to download receipts, view installment progress, and make online UPI contributions. | Public Secure URL / OTP Verification |

---

## 3. Granular Permissions Matrix

| Module / Operation | `SUPER_ADMIN` | `ACCOUNTANT` | `CLASS_LEADER` | `RECEIVER` | `DONOR` |
| :--- | :---: | :---: | :---: | :---: | :---: |
| **DASHBOARD & ANALYTICS** |
| Global Institutional Analytics & Speedometer | ✅ Full | ✅ Full | ❌ | ❌ | ❌ |
| Class Analytics & Student Leaderboards | ✅ Full | ✅ Full | ✅ Own Class | ❌ | ❌ |
| Personal Collection Progress & Targets | ✅ | ✅ | ✅ | ✅ Own Stats | ❌ |
| **DONOR MANAGEMENT** |
| View All Institutional Donors | ✅ Full | ✅ Full | ❌ | ❌ | ❌ |
| View Class Donors | ✅ | ✅ | ✅ Own Class | ❌ | ❌ |
| View & Manage Assigned Donors | ✅ | ✅ | ✅ Own Class | ✅ Assigned Only| ❌ |
| Create New Donor Record | ✅ | ✅ | ✅ Own Class | ✅ | ❌ |
| Edit Donor Profile & Contact Details | ✅ | ✅ | ❌ | ⚠️ Request Edit | ❌ |
| Export Donor Directory (Excel/PDF) | ✅ Full | ✅ Financial Only | ❌ | ❌ | ❌ |
| **DONATIONS & PAYMENTS** |
| Enter New Donation (Cash / UPI) | ✅ | ✅ | ✅ | ✅ | ❌ |
| Pay Installments / Renew Pledge | ✅ | ✅ | ✅ | ✅ | ✅ Self-pay |
| Edit Donation Amount / Months | ✅ (Audit logged) | ⚠️ Request Review | ❌ | ❌ | ❌ |
| Delete / Void Donation Record | ✅ (Requires Reason) | ❌ | ❌ | ❌ | ❌ |
| View All Historical Payments | ✅ | ✅ | ✅ Own Class | ✅ Own Receipts| ✅ Own Only |
| **VERIFICATION & SETTLEMENT** |
| Verify Physical Cash (Class Level) | ✅ | ✅ | ✅ Own Class | ❌ | ❌ |
| Verify Central Handover (Admin Level)| ✅ | ✅ | ❌ | ❌ | ❌ |
| Submit Class Cash Handover Slip | ✅ | ❌ | ✅ Own Class | ❌ | ❌ |
| Approve / Reject Class Handover Slip | ✅ | ✅ | ❌ | ❌ | ❌ |
| **WHATSAPP AUTOMATION** |
| Instant Receipt Delivery Trigger | ✅ | ✅ | ✅ | ✅ | ❌ |
| Scheduled Monthly Reminder Dispatch | ✅ | ✅ | ❌ | ❌ | ❌ |
| Broadcast Daily Digest to Receivers | ✅ | ❌ | ✅ Own Class | ❌ | ❌ |
| Manage Meta WhatsApp Templates | ✅ | ❌ | ❌ | ❌ | ❌ |
| View WhatsApp Delivery Logs (wamid) | ✅ | ✅ | ⚠️ Class Summary | ❌ | ❌ |
| **SYSTEM ADMINISTRATION** |
| Manage User Accounts & Passwords | ✅ | ❌ | ❌ | ❌ | ❌ |
| Re-assign Receivers to Classes | ✅ | ❌ | ❌ | ❌ | ❌ |
| Configure Gateway (Razorpay/Cashfree)| ✅ | ❌ | ❌ | ❌ | ❌ |
| View Immutable Audit Logs | ✅ Full | ⚠️ Financial Only| ❌ | ❌ | ❌ |
| Execute Data Migration / Reset | ✅ | ❌ | ❌ | ❌ | ❌ |

---

## 4. Multi-Tenant Scoping & Query Isolation Rules

To prevent **Insecure Direct Object References (IDOR)** and ensure data privacy:
1. **Receiver Isolation**:
   Every database query initiated by a `RECEIVER` automatically appends `WHERE receiverId = session.user.receiverProfileId`. Under no circumstances can a student campaigner view donor contact numbers or payment amounts recorded by another student.
2. **Class Leader Scoping**:
   Queries initiated by a `CLASS_LEADER` enforce `WHERE classId = session.user.classId`. Class leaders can track the overall collection of their batch, identify top-performing students, and aggregate physical cash without viewing other classes.
3. **Audit Trail Immutability**:
   Any action performed by `SUPER_ADMIN` or `ACCOUNTANT` modifying financial totals, re-verifying collections, or voiding receipts generates an append-only row in `audit_logs` storing previous values, new values, IP address, and session ID.

---

## 5. Session Security & Credential Hardening

- **Password Hashing**: Migration completely removes plain text passwords found in the legacy database, upgrading all accounts to **Argon2id** (memory cost: 65,536 KiB, time cost: 3 iterations, parallelism: 4).
- **Session Tokens**: Handled via cryptographically signed HTTP-only cookies (`__Host-mahabah-session`) with `SameSite=Strict` and `Secure=true`.
- **Brute-Force Protection**: Login endpoints implement progressive delay and IP/Account lockouts after 5 consecutive failed attempts.
