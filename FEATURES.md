# NEW AL MAHABAH – Functional Specifications & Feature Catalog

---

## 1. Overview of Platform Modules

NEW AL MAHABAH re-imagines donation tracking and institutional communication across **seven enterprise modules** engineered specifically for the operational dynamics of the **Ihyaussunna Markaz Students' Union (IMSU)**.

```mermaid
graph TD
    Dashboard["1. Executive Fintech Dashboard"]
    DonorCRM["2. Advanced Donor CRM"]
    PaymentMgr["3. Multi-Mode Payment Management"]
    WhatsAppEngine["4. WhatsApp Cloud Automation"]
    FollowUp["5. Smart Follow-up Engine"]
    ClassHandover["6. Class Handover & Settlement"]
    ReportsAnalytics["7. Reports & Financial Audit"]

    Dashboard --> DonorCRM
    Dashboard --> PaymentMgr
    PaymentMgr --> WhatsAppEngine
    PaymentMgr --> ClassHandover
    DonorCRM --> FollowUp
    PaymentMgr --> ReportsAnalytics
    ClassHandover --> ReportsAnalytics
```

---

## 2. Module 1: Executive Fintech Dashboard

Designed with a modern financial terminal aesthetic, the dashboard presents actionable metrics at sub-second speeds.

### Key Capabilities:
- **Real-Time Collection Speedometer**: Visualizes total verified funds vs. institutional campaign target (with percentage achievement and projection curves).
- **Executive Metric Cards**:
  - *Total Registered Donors*: Active recurring vs. one-time contributors.
  - *Verified Central Collection*: Funds physically confirmed and deposited in Central Bank.
  - *Pending Field Collection*: Cash held in hand by student campaigners awaiting handover.
  - *Current Month Velocity*: Day-by-day comparison against previous month's trajectory.
  - *Installment Health*: Real-time breakdown of `Paid`, `Pending`, and `Overdue` pledges.
- **WhatsApp Gateway Health Tile**: Live counter of automated messages queued, sent, delivered, read, and failed.
- **Dynamic Class Leaderboard**: Real-time ranking of all 17 classes sorted by collection volume, target completion percentage, and active student participation rate.
- **Fast Filter Bar**: Instant toggle between academic years, class cohorts, and date intervals without page reloads.

---

## 3. Module 2: Advanced Donor CRM & Pledge Plans

Transforms fragmented donor records into rich, 360-degree relationship profiles.

### Key Capabilities:
- **Unified Donor Profiles**:
  - Permanent donor identity with phone, WhatsApp, location, and preferred contact language.
  - Lifetime Contribution Value (LCV) and total donation history.
  - Active pledge status and 10-month academic installment visual tracker (`Jun` to `Mar`).
- **Flexible Monthly Donation Plans**:
  - Standardized tiers: ₹100, ₹200, ₹500, ₹1000/month.
  - Custom contribution plans with custom payment intervals.
- **Duplicate Prevention Engine**: Real-time phone and WhatsApp number uniqueness checking during entry.
- **Family & Institution Tagging**: Group multiple donors under a household or commercial patron account for consolidated receipts.
- **Search & Filter Matrix**: Multi-parameter search by Donor Name, Phone Number, Receipt Number, Class, Receiver, or Installment Status.

---

## 4. Module 3: Intelligent Payment Management

Supports field-level cash handling, direct UPI payments, and automated reconciliation.

### Key Capabilities:
- **Multi-Mode Collection Entry**:
  - *Cash Collection*: Fast-entry mode for field volunteers collecting physical cash.
  - *Dynamic UPI QR Generator*: Instantly displays a custom UPI QR code containing the exact amount and unique transaction reference for instant field payments via GPay, PhonePe, Paytm, or BHIM.
  - *Payment Gateway Integration*: Integrated online payment links powered by Razorpay and Cashfree for outstation and diaspora donors.
- **Double-Entry Verification Pipeline**:
  - *Level 1 (Field Collection)*: Recorded by student campaigner with instant pending receipt.
  - *Level 2 (Class Verification)*: Verified by Class Leader upon receiving cash from the student.
  - *Level 3 (Central Ledger Settlement)*: Verified by Central Accountant/Admin upon physical handover.
- **Partial & Advance Payments**: Automatic distribution of advance lump-sum donations across upcoming academic months.
- **Immutable Transaction Records**: Strict financial protection—amounts cannot be altered without an administrative audit log entry detailing the reason.

---

## 5. Module 4: Automated WhatsApp Communications Center

Replaces manual copy-pasting with the official **Meta WhatsApp Cloud API**.

### Key Capabilities:
- **Automated Instant Bilingual Receipts**:
  - Triggered automatically as soon as a payment is recorded or verified.
  - Dispatches an elegant bilingual (English & Malayalam) WhatsApp message with the donor's name, amount, months cleared, student name, and a one-tap secure link to download the high-resolution receipt PDF.
- **Automated Monthly Due Reminders**:
  - Automated cron dispatches respectful, spiritually uplifting monthly reminder messages at configured dates (e.g. 1st and 10th of every month).
  - Includes a direct one-click UPI pay button (`upi://pay?pa=...&am=...`).
- **Receiver Morning Digest**:
  - Automated morning broadcast sent directly to student campaigners listing their assigned donors due for follow-up today.
- **Message Queue & Delivery Tracking**:
  - Live tracking of message status (`QUEUED`, `SENT`, `DELIVERED`, `READ`, `FAILED`).
  - Automatic exponential retry on network failures.
  - Manual one-click resend button for failed deliveries.

---

## 6. Module 5: Smart Follow-up & Reminder Engine

Empowers student campaigners to maintain donor relationships and maximize collection rates.

### Key Capabilities:
- **Daily Prioritized Action List**: Each student receiver logs into a personalized mobile screen showing:
  - Donors who have not paid for the current month.
  - Overdue donors with pledges pending from previous months.
  - Donors who requested a callback or reminder on today's date.
- **Call & WhatsApp Quick Actions**: Direct action buttons triggering phone calls or pre-composed WhatsApp chat prompts.
- **Interaction Notes & Scheduling**: Ability to log interaction outcomes (*"Promised payment on Friday"*, *"Call next week"*, *"Transferred via Google Pay"*).
- **Automated Overdue Escalation**: Flags long-pending donors for class leader assistance.

---

## 7. Module 6: Institutional Class Handover & Settlement

Digitalizes the cash settlement hierarchy between 17 classes and the central leadership.

### Key Capabilities:
- **Digital Handover Submission**:
  - Class Leaders select the month, enter collected amounts, and submit handover requests directly from their dashboard.
- **Printable Handover Vouchers**:
  - Automatically generates an official Handover Slip with breakdown of student collections, class summary, and dual signature blocks.
- **Central Administration Verification**:
  - Central Accountant reviews submitted handovers against the sum of student receipts.
  - One-click approval seals the handover, marks all associated student collections as centrally verified, and issues a central settlement receipt.
- **Discrepancy Alerts**: Visual warning flags if the physical cash handed over differs from the sum of issued student receipts.

---

## 8. Module 7: Reports, Financial Analytics & Audit Center

Provides institutional transparency, audit readiness, and performance recognition.

### Key Capabilities:
- **Comprehensive Financial Reports**:
  - Daily, weekly, monthly, and yearly cash flow statements.
  - Bank deposit reconciliation reports matching physical cash and gateway payouts.
- **Class & Student Performance Rankings**:
  - Comparative analytics highlighting highest collecting classes, top campaigners, and fastest target completions.
  - Gamified achievement badges for student volunteers reaching collection milestones.
- **Export Capabilities**:
  - One-click streaming export of clean datasets in Microsoft Excel (`.xlsx`) and printable PDF format.
- **Tamper-Evident Audit Trail**:
  - Forensic log recording every administrative action, user login, role change, and receipt verification with timestamp, IP address, and browser metadata.
