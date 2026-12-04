# IHYAUSSUNNA – Central Roles & Project Permission Matrix

Central SSO authentication (`users`) is strictly decoupled from module permissions (`user_project_access`). Signing in does **not** grant access to unassigned projects.

| Role | Global Scope | AL MAHABAH Capabilities | QUAF / Globeats |
| :--- | :--- | :--- | :--- |
| **SUPER_ADMIN** | All Registered Projects, User Creation, Security & Audit Logs, Project Registration | Full control, Stage 3 Institutional Bank Deposits, Payment Reversals, Commitment Approvals | Audit Oversight |
| **PROJECT_ADMIN** | Scoped strictly to assigned project | Full operational control within AL MAHABAH, approvals, Stage 3 deposits | Scoped Project Admin |
| **ACCOUNTANT** | Scoped financial oversight | View ledgers, Stage 3 reconciliation, reversals | No implicit access |
| **CLASS_LEADER** | Scoped to assigned class | View class donors/payments, Stage 2 Physical Cash Verification & Discrepancy Remarks | No access |
| **RECEIVER** | Scoped to assigned donors | Record Cash/UPI/Bank donations, Stage 1 Cash Handover Submission, Issue Receipts | No access |
| **DONOR** | Self-service only | View own profile/dues (Jun–Mar), Cashfree UPI pay, Download 1080x1350 receipts, Request commitment change | No access |
