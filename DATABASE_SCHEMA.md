# NEW AL MAHABAH – Database Schema & Data Dictionary

---

## 1. Schema Design Philosophy

The legacy database structure contained critical denormalization issues:
- The `donations` table merged donor personal details (`donor_name`, `donor_phone`, `donor_whatsapp`, `donor_address`) with payment details (`amount`, `receipt_no`, `donation_month`).
- When a donor paid across multiple months or renewed, duplicate rows were inserted with repeated or mismatched contact info.
- Installments were stored as unstructured comma-separated strings (e.g. `'Jun, Jul, Aug'`), making relational reporting, overdue detection, and per-month verification extremely fragile.

**NEW AL MAHABAH resolves this by introducing a normalized 3NF financial schema**:
1. **`User` & `ReceiverProfile`**: Decouples login identity from student campaigner metadata.
2. **`Class`**: First-class institutional entity linking students, leaders, targets, and collections.
3. **`Donor`**: Single source of truth for donor identities, lifetime metrics, and contact preferences.
4. **`DonationPlan`**: Represents the recurring pledge commitment (₹100, ₹200, ₹500, ₹1000/month or custom).
5. **`Installment`**: Discrete record for each of the 10 academic months (`Jun` through `Mar`), enabling fine-grained status tracking (`PAID`, `PENDING`, `OVERDUE`).
6. **`Payment`**: Immutable ledger of financial transactions, recording exact method (`CASH`, `UPI`, `ONLINE`), gateway IDs, and double-entry verification timestamps.
7. **`Receipt`**: Cryptographically verifiable receipt vouchers with public verification tokens.
8. **`ClassHandover`**: Institutional physical cash settlement pipeline between Class Leaders and Central Administration.
9. **`WhatsAppMessage`**: Full queue and delivery audit log for Meta Cloud API communications.

---

## 2. Production Prisma Schema (`schema.prisma`)

```prisma
datasource db {
  provider = "mysql"
  url      = env("DATABASE_URL")
}

generator client {
  provider = "prisma-client-js"
}

// -------------------------------------------------------------
// ENUMS
// -------------------------------------------------------------

enum Role {
  SUPER_ADMIN
  ACCOUNTANT
  CLASS_LEADER
  RECEIVER
  DONOR
}

enum PaymentMethod {
  CASH
  UPI
  RAZORPAY
  CASHFREE
  BANK_TRANSFER
}

enum PaymentStatus {
  PENDING
  COMPLETED
  FAILED
  REFUNDED
}

enum InstallmentStatus {
  PENDING
  PAID
  PARTIAL
  OVERDUE
  WAIVED
}

enum HandoverStatus {
  SUBMITTED
  VERIFIED
  REJECTED
}

enum PlanType {
  MONTHLY_100
  MONTHLY_200
  MONTHLY_500
  MONTHLY_1000
  CUSTOM
}

enum MessageStatus {
  QUEUED
  SENT
  DELIVERED
  READ
  FAILED
}

enum MessageType {
  RECEIPT
  MONTHLY_REMINDER
  OVERDUE_NUDGE
  RECEIVER_DIGEST
  CLASS_SUMMARY
}

// -------------------------------------------------------------
// USER & AUTHENTICATION
// -------------------------------------------------------------

model User {
  id            String    @id @default(cuid())
  name          String
  username      String?   @unique
  email         String?   @unique
  phone         String?   @unique
  passwordHash  String
  role          Role      @default(RECEIVER)
  isActive      Boolean   @default(true)
  lastLoginAt   DateTime?
  createdAt     DateTime  @default(now())
  updatedAt     DateTime  @updatedAt

  // Profile extensions
  receiverProfile ReceiverProfile?
  ledClasses      Class[]          @relation("ClassLeader")
  
  // Auditing
  auditLogs       AuditLog[]
  verifiedPayments Payment[]       @relation("AdminVerifier")
  receivedHandovers ClassHandover[] @relation("AdminHandoverReceiver")
  submittedHandovers ClassHandover[] @relation("LeaderHandoverSubmitter")

  @@map("users")
}

// -------------------------------------------------------------
// INSTITUTIONAL CLASSES & RECEIVERS
// -------------------------------------------------------------

model Class {
  id             String           @id @default(cuid())
  code           String           @unique // e.g. "THQ", "ID3", "ID4", "DEV"
  name           String           // Full Class Name
  academicYear   String           @default("2026-2027")
  targetAmount   Decimal          @default(0.00) @db.Decimal(12, 2)
  leaderId       String?          
  leader         User?            @relation("ClassLeader", fields: [leaderId], references: [id])
  
  receivers      ReceiverProfile[]
  handovers      ClassHandover[]
  payments       Payment[]
  createdAt      DateTime         @default(now())
  updatedAt      DateTime         @updatedAt

  @@map("classes")
}

model ReceiverProfile {
  id             String    @id @default(cuid())
  userId         String    @unique
  user           User      @relation(fields: [userId], references: [id], onDelete: Cascade)
  classId        String
  class          Class     @relation(fields: [classId], references: [id])
  
  regNumber      String    // e.g. "1600"
  hnNumber       String    // e.g. "1"
  place          String?   // Candidate origin
  targetAmount   Decimal   @default(0.00) @db.Decimal(10, 2)
  
  legacyId       Int?      @unique // Mapping to legacy receivers.id
  
  donations      Payment[]
  followUps      FollowUp[]
  assignedDonors Donor[]

  createdAt      DateTime  @default(now())
  updatedAt      DateTime  @updatedAt

  @@unique([classId, hnNumber])
  @@index([classId])
  @@index([regNumber])
  @@map("receiver_profiles")
}

// -------------------------------------------------------------
// DONOR CRM & PLANS
// -------------------------------------------------------------

model Donor {
  id             String         @id @default(cuid())
  legacyId       Int?           @unique // Legacy reference ID
  name           String
  phone          String?        
  whatsapp       String         // Primary contact for receipts & reminders
  email          String?
  address        String?        @db.Text
  city           String?
  district       String?
  state          String?        @default("Kerala")
  pincode        String?
  
  assignedReceiverId String?
  assignedReceiver   ReceiverProfile? @relation(fields: [assignedReceiverId], references: [id])

  plans          DonationPlan[]
  installments   Installment[]
  payments       Payment[]
  followUps      FollowUp[]
  messages       WhatsAppMessage[]

  createdAt      DateTime       @default(now())
  updatedAt      DateTime       @updatedAt

  @@index([phone])
  @@index([whatsapp])
  @@index([name])
  @@map("donors")
}

model DonationPlan {
  id             String         @id @default(cuid())
  donorId        String
  donor          Donor          @relation(fields: [donorId], references: [id], onDelete: Cascade)
  
  planType       PlanType       @default(MONTHLY_500)
  monthlyAmount  Decimal        @db.Decimal(10, 2)
  academicYear   String         @default("2026-2027")
  startMonth     String         @default("Jun")
  endMonth       String         @default("Mar")
  totalPledged   Decimal        @db.Decimal(12, 2)
  isActive       Boolean        @default(true)
  
  installments   Installment[]

  createdAt      DateTime       @default(now())
  updatedAt      DateTime       @updatedAt

  @@index([donorId])
  @@map("donation_plans")
}

model Installment {
  id             String            @id @default(cuid())
  planId         String
  plan           DonationPlan      @relation(fields: [planId], references: [id], onDelete: Cascade)
  donorId        String
  donor          Donor             @relation(fields: [donorId], references: [id], onDelete: Cascade)
  
  monthName      String            // "Jun", "Jul", "Aug", etc.
  monthOrder     Int               // 1 to 10
  academicYear   String            @default("2026-2027")
  targetAmount   Decimal           @db.Decimal(10, 2)
  paidAmount     Decimal           @default(0.00) @db.Decimal(10, 2)
  status         InstallmentStatus @default(PENDING)
  dueDate        DateTime
  paidDate       DateTime?

  payments       Payment[]

  createdAt      DateTime          @default(now())
  updatedAt      DateTime          @updatedAt

  @@unique([planId, monthName, academicYear])
  @@index([donorId, status])
  @@index([monthName, academicYear])
  @@map("installments")
}

// -------------------------------------------------------------
// PAYMENTS & RECEIPTS
// -------------------------------------------------------------

model Payment {
  id                  String         @id @default(cuid())
  receiptNumber       String         @unique // Format: "MHB-2026-XXXX"
  legacyReceiptNo     String?        // Legacy receipt number mapping
  
  donorId             String
  donor               Donor          @relation(fields: [donorId], references: [id])
  receiverId          String
  receiver            ReceiverProfile @relation(fields: [receiverId], references: [id])
  classId             String
  class               Class          @relation(fields: [classId], references: [id])
  installmentId       String?
  installment         Installment?   @relation(fields: [installmentId], references: [id])

  amount              Decimal        @db.Decimal(10, 2)
  donationMonths      String         // Comma separated normalized months: "Jun, Jul"
  paymentMethod       PaymentMethod  @default(CASH)
  gatewayReferenceId  String?        // Razorpay / Cashfree order/payment ID
  status              PaymentStatus  @default(COMPLETED)

  // Double-Entry Verification Pipeline
  isVerifiedByLeader  Boolean        @default(false)
  verifiedByLeaderAt  DateTime?
  
  isVerifiedByAdmin   Boolean        @default(false)
  verifiedByAdminId   String?
  verifiedByAdmin     User?          @relation("AdminVerifier", fields: [verifiedByAdminId], references: [id])
  verifiedByAdminAt   DateTime?

  transactionDate     DateTime       @default(now())
  createdAt           DateTime       @default(now())
  updatedAt           DateTime       @updatedAt

  receipt             Receipt?
  messages            WhatsAppMessage[]

  @@index([donorId])
  @@index([receiverId])
  @@index([classId])
  @@index([receiptNumber])
  @@index([status, isVerifiedByAdmin])
  @@index([transactionDate])
  @@map("payments")
}

model Receipt {
  id              String    @id @default(cuid())
  paymentId       String    @unique
  payment         Payment   @relation(fields: [paymentId], references: [id], onDelete: Cascade)
  
  receiptNumber   String    @unique
  publicToken     String    @unique @default(cuid()) // For secure public verification URL
  pdfUrl          String?
  imageUrl        String?
  hash            String?   // SHA-256 integrity hash
  downloadCount   Int       @default(0)
  sentViaWhatsApp Boolean   @default(false)
  
  createdAt       DateTime  @default(now())

  @@map("receipts")
}

// -------------------------------------------------------------
// CLASS HANDOVERS & CASH SETTLEMENT
// -------------------------------------------------------------

model ClassHandover {
  id               String         @id @default(cuid())
  handoverNumber   String         @unique // "HND-2026-XXXX"
  classId          String
  class            Class          @relation(fields: [classId], references: [id])
  
  handoverMonth    String         // e.g. "June 2026"
  academicYear     String         @default("2026-2027")
  amount           Decimal        @db.Decimal(12, 2)
  status           HandoverStatus @default(SUBMITTED)
  
  submittedByLeaderId String
  submittedByLeader   User        @relation("LeaderHandoverSubmitter", fields: [submittedByLeaderId], references: [id])
  leaderPhone      String?
  
  verifiedByAdminId   String?
  verifiedByAdmin     User?       @relation("AdminHandoverReceiver", fields: [verifiedByAdminId], references: [id])
  verifiedAt       DateTime?
  
  remarks          String?        @db.Text
  slipUrl          String?        // Printable handover voucher
  createdAt        DateTime       @default(now())
  updatedAt        DateTime       @updatedAt

  @@index([classId, handoverMonth])
  @@map("class_handovers")
}

// -------------------------------------------------------------
// WHATSAPP AUTOMATION ENGINE
// -------------------------------------------------------------

model WhatsAppMessage {
  id             String        @id @default(cuid())
  donorId        String?
  donor          Donor?        @relation(fields: [donorId], references: [id])
  paymentId      String?
  payment        Payment?      @relation(fields: [paymentId], references: [id])
  
  recipientPhone String        // E.164 format: e.g. "+919876543210"
  messageType    MessageType   @default(RECEIPT)
  templateName   String
  templateParams Json          // Template variable substitutions
  
  status         MessageStatus @default(QUEUED)
  wamid          String?       @unique // Meta WhatsApp message ID
  errorDetails   String?       @db.Text
  retryCount     Int           @default(0)
  
  scheduledFor   DateTime?
  sentAt         DateTime?
  deliveredAt    DateTime?
  readAt         DateTime?
  createdAt      DateTime      @default(now())
  updatedAt      DateTime      @updatedAt

  @@index([recipientPhone])
  @@index([status])
  @@index([messageType])
  @@map("whatsapp_messages")
}

// -------------------------------------------------------------
// CRM FOLLOW-UPS & ENGAGEMENT
// -------------------------------------------------------------

model FollowUp {
  id                 String           @id @default(cuid())
  donorId            String
  donor              Donor            @relation(fields: [donorId], references: [id], onDelete: Cascade)
  assignedReceiverId String
  assignedReceiver   ReceiverProfile  @relation(fields: [assignedReceiverId], references: [id])
  
  dueDate            DateTime
  status             String           @default("PENDING") // PENDING, COMPLETED, SNOOZED
  notes              String?          @db.Text
  contactChannel     String?          // WHATSAPP, CALL, IN_PERSON
  completedAt        DateTime?
  createdAt          DateTime         @default(now())
  updatedAt          DateTime         @updatedAt

  @@index([assignedReceiverId, dueDate])
  @@index([status])
  @@map("follow_ups")
}

// -------------------------------------------------------------
// AUDIT LOGS & SETTINGS
// -------------------------------------------------------------

model AuditLog {
  id          String   @id @default(cuid())
  userId      String?
  user        User?    @relation(fields: [userId], references: [id])
  action      String   // e.g. "PAYMENT_VERIFIED", "HANDOVER_APPROVED"
  entity      String   // "Payment", "ClassHandover", "User"
  entityId    String
  oldValues   Json?
  newValues   Json?
  ipAddress   String?
  userAgent   String?
  createdAt   DateTime @default(now())

  @@index([entity, entityId])
  @@index([userId])
  @@map("audit_logs")
}

model AppSetting {
  id          String   @id @default(cuid())
  category    String   @default("GENERAL") // RECEIPT, GATEWAY, WHATSAPP, SYSTEM
  keyName     String   @unique
  keyValue    String   @db.Text
  description String?
  isEncrypted Boolean  @default(false)
  updatedAt   DateTime @updatedAt

  @@map("app_settings")
}
```

---

## 3. Detailed Data Dictionary

### 3.1. Financial Precision & Consistency Rules
- **Decimals**: All currency values (`amount`, `targetAmount`, `paidAmount`, `monthlyAmount`) use high-precision decimals (`Decimal(10,2)` or `Decimal(12,2)`). Floating point operations are strictly prohibited in the business logic layer to prevent rounding drift.
- **Academic Months Ordering**: The 10 canonical months of the AL MAHABAH campaign are indexed deterministically:
  1. `Jun` (June)
  2. `Jul` (July)
  3. `Aug` (August)
  4. `Sep` (September)
  5. `Oct` (October)
  6. `Nov` (November)
  7. `Dec` (December)
  8. `Jan` (January)
  9. `Feb` (February)
  10. `Mar` (March)

---

## 4. Performance Indexes & Query Optimization

| Index Name | Table | Columns | Purpose |
| :--- | :--- | :--- | :--- |
| `idx_payments_donor` | `payments` | `(donorId)` | Fast retrieval of a donor's lifetime transaction history. |
| `idx_payments_verification` | `payments` | `(status, isVerifiedByAdmin)` | Instant calculation of Central Bank verified vs unverified funds. |
| `idx_installments_overdue` | `installments` | `(donorId, status)` | High-speed identification of overdue donor pledges. |
| `idx_receiver_lookup` | `receiver_profiles` | `(classId, hnNumber)` | Instant student authentication and ranking lookups. |
| `idx_whatsapp_queue` | `whatsapp_messages` | `(status, scheduledFor)` | Polling queue worker retrieval for pending message dispatches. |
| `idx_audit_entity` | `audit_logs` | `(entity, entityId)` | Complete forensic audit trail rendering for any record. |
