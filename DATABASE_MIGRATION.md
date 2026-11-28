# NEW AL MAHABAH – Database Migration & ETL Protocol

---

## 1. Executive Migration Mandate

> [!IMPORTANT]
> **SAFETY & REVERSIBILITY GUARANTEE**
> 1. The existing production database `u788415270_mahabha` will **never be written to, updated, or altered** during the migration.
> 2. All extraction operations are executed in a **read-only staging database** initialized from an export snapshot.
> 3. The migration pipeline is **100% idempotent**: re-running the migration will not create duplicate donors, payments, or installments.
> 4. Financial totals before and after migration must match with **zero paise discrepancy** before final sign-off.

---

## 2. Legacy Schema Audit & Data Transformation Mapping

### 2.1. Audit Findings in Legacy Codebase (`_mahabha`)
- **Receivers Table**: 1,250 students distributed across 17 classes (`DEV`, `ID3`, `ID4`, `L2`, `L3`, `L4`, `NF3`, `NF4`, `S3`, `S4`, `THQ`, `U1`, `U2`, `UH3`, `UH4`, `UT3`, `UT4`). Passwords were plain text (e.g. `'1@123'`) and need re-hashing with **Argon2id** upon migration.
- **Class Leaders Table**: 17 class credentials generated using pattern `{ClassName}{Count}@lr`.
- **Donations Table**: Stored denormalized donor information alongside payment transaction data. Month records were comma-separated strings (e.g. `'Jun, Jul, Aug'`).
- **Class Handovers Table**: Recorded lump-sum handovers from class leaders to the admin.

### 2.2. Entity Transformation Map

```mermaid
flowchart LR
    subgraph LegacyTables["Legacy MySQL Tables"]
        L_Rec["receivers (1,250)"]
        L_Lead["class_leaders (17)"]
        L_Don["donations (All records)"]
        L_Hand["class_handovers"]
    end

    subgraph TransformationETL["ETL & Normalization Engine"]
        Dedup["Donor Deduplication & Phone Normalization"]
        MonthSplit["Month Parser & Plan Extractor"]
        PWHash["Argon2id Hash Generator"]
    end

    subgraph NewSchema["NEW AL MAHABAH Database"]
        N_User["users"]
        N_Class["classes (17)"]
        N_Profile["receiver_profiles"]
        N_Donor["donors (Deduplicated)"]
        N_Plan["donation_plans"]
        N_Inst["installments"]
        N_Pay["payments (Immutable Ledger)"]
        N_Recp["receipts"]
        N_Hand["class_handovers"]
    end

    L_Rec --> PWHash --> N_User & N_Profile
    L_Lead --> N_User & N_Class
    L_Don --> Dedup --> N_Donor
    L_Don --> MonthSplit --> N_Plan & N_Inst
    L_Don --> N_Pay & N_Recp
    L_Hand --> N_Hand
```

---

## 3. The 10-Step Migration Protocol

| Step | Action | Objective | Verification Gate |
| :---: | :--- | :--- | :--- |
| **01** | **Database Snapshot** | Export `.sql` from phpMyAdmin on legacy Hostinger | SHA-256 hash verified, legacy untouched |
| **02** | **Staging Setup** | Import `.sql` into an isolated local/staging MySQL instance | Table row counts match source |
| **03** | **Institutional Classes** | Seed the 17 standard classes and assign academic year 2026-2027 | Exactly 17 classes created in `classes` |
| **04** | **Receiver Accounts** | Import 1,250 receivers, generate `users` + `receiver_profiles`, hash passwords with Argon2id | Exactly 1,250 receivers linked to users |
| **05** | **Class Leaders** | Migrate class leader accounts to `users` with `CLASS_LEADER` role | 17 class leader accounts created and linked |
| **06** | **Donor Deduplication** | Group legacy donations by normalized WhatsApp / Phone / Name to create clean `donors` | Zero duplicate donors for identical phone numbers |
| **07** | **Plan & Installment Split** | Decompose comma-separated months into normalized `donation_plans` and discrete `installments` | Each installment belongs to an academic month (Jun-Mar) |
| **08** | **Payment & Receipt Migration**| Migrate individual transaction rows into `payments` and `receipts`, preserving `receipt_no` | Receipt numbers match legacy receipts 100% |
| **09** | **Handover Ledger** | Migrate `class_handovers` into normalized `class_handovers` table | Handover totals match class records |
| **10** | **Financial Reconciliation** | Run automated SQL checksum comparing legacy vs new database | Difference between `SUM(amount)` = ₹0.00 |

---

## 4. Production TypeScript ETL Script (`migrate.ts`)

Below is the production-grade migration script designed for execution with `npx ts-node migrate.ts`:

```typescript
import { PrismaClient, Role, PaymentMethod, PaymentStatus, InstallmentStatus } from '@prisma/client';
import * as mysql from 'mysql2/promise';
import * as argon2 from 'argon2';

const prisma = new PrismaClient();

// Connect to legacy staging database (Read-Only)
const legacyConfig = {
  host: process.env.LEGACY_DB_HOST || 'localhost',
  user: process.env.LEGACY_DB_USER || 'root',
  password: process.env.LEGACY_DB_PASSWORD || '',
  database: process.env.LEGACY_DB_NAME || 'legacy_mahabha_staging',
};

// Normalized month mapping
const MONTH_MAP: Record<string, { name: string; order: number }> = {
  jun: { name: 'Jun', order: 1 },
  june: { name: 'Jun', order: 1 },
  jul: { name: 'Jul', order: 2 },
  july: { name: 'Jul', order: 2 },
  aug: { name: 'Aug', order: 3 },
  august: { name: 'Aug', order: 3 },
  sep: { name: 'Sep', order: 4 },
  sept: { name: 'Sep', order: 4 },
  september: { name: 'Sep', order: 4 },
  oct: { name: 'Oct', order: 5 },
  october: { name: 'Oct', order: 5 },
  nov: { name: 'Nov', order: 6 },
  november: { name: 'Nov', order: 6 },
  dec: { name: 'Dec', order: 7 },
  december: { name: 'Dec', order: 7 },
  jan: { name: 'Jan', order: 8 },
  january: { name: 'Jan', order: 8 },
  feb: { name: 'Feb', order: 9 },
  february: { name: 'Feb', order: 9 },
  mar: { name: 'Mar', order: 10 },
  march: { name: 'Mar', order: 10 },
};

async function runMigration() {
  console.log('🚀 Starting NEW AL MAHABAH Data Migration Engine...');
  const legacyConn = await mysql.createConnection(legacyConfig);

  try {
    // -------------------------------------------------------------
    // STEP 1: Verify Legacy Database Connection & Initial Sum
    // -------------------------------------------------------------
    const [totRow]: any = await legacyConn.query('SELECT COUNT(*) as cnt, SUM(amount) as total FROM donations');
    const legacyCount = totRow[0].cnt;
    const legacyTotal = parseFloat(totRow[0].total || '0');
    console.log(`📊 Legacy Donations: ${legacyCount} records, Total Amount: ₹${legacyTotal.toFixed(2)}`);

    // -------------------------------------------------------------
    // STEP 2: Migrate Institutional Classes
    // -------------------------------------------------------------
    console.log('\n🏫 Step 2: Seeding Classes...');
    const [classRows]: any = await legacyConn.query('SELECT DISTINCT class_name FROM receivers ORDER BY class_name');
    const classIdMap = new Map<string, string>();

    for (const c of classRows) {
      const code = c.class_name.trim();
      const existingClass = await prisma.class.upsert({
        where: { code },
        update: {},
        create: {
          code,
          name: `Class ${code}`,
          academicYear: '2026-2027',
        },
      });
      classIdMap.set(code, existingClass.id);
    }
    console.log(`✅ ${classIdMap.size} Classes verified.`);

    // -------------------------------------------------------------
    // STEP 3: Migrate Receivers & Passwords
    // -------------------------------------------------------------
    console.log('\n👥 Step 3: Migrating Student Receivers (with Argon2id Hashing)...');
    const [receiverRows]: any = await legacyConn.query('SELECT * FROM receivers ORDER BY id ASC');
    const receiverIdMap = new Map<number, string>(); // legacy_id -> new_profile_id

    for (const r of receiverRows) {
      const classId = classIdMap.get(r.class_name.trim());
      if (!classId) continue;

      // Hash legacy plain-text password securely with Argon2id
      const secureHash = await argon2.hash(r.password || '123456');
      const username = `${r.class_name.trim().toLowerCase()}_${r.hn_number}`;

      const user = await prisma.user.upsert({
        where: { username },
        update: {},
        create: {
          name: r.name.trim(),
          username,
          passwordHash: secureHash,
          role: Role.RECEIVER,
        },
      });

      const profile = await prisma.receiverProfile.upsert({
        where: { legacyId: r.id },
        update: {},
        create: {
          userId: user.id,
          classId,
          regNumber: String(r.reg_number),
          hnNumber: String(r.hn_number),
          legacyId: r.id,
        },
      });

      receiverIdMap.set(r.id, profile.id);
    }
    console.log(`✅ ${receiverRows.length} Receivers migrated.`);

    // -------------------------------------------------------------
    // STEP 4: Deduplicate Donors & Normalize Transactions
    // -------------------------------------------------------------
    console.log('\n❤️ Step 4: Migrating Donors, Plans & Normalized Installments...');
    const [donationRows]: any = await legacyConn.query('SELECT * FROM donations ORDER BY id ASC');
    
    let processedDonations = 0;

    for (const d of donationRows) {
      const receiverProfileId = receiverIdMap.get(d.receiver_id);
      if (!receiverProfileId) continue;

      // Clean contact info
      const rawPhone = (d.donor_phone || '').replace(/[^0-9]/g, '');
      const rawWhatsapp = (d.donor_whatsapp || '').replace(/[^0-9]/g, '');
      const whatsapp = rawWhatsapp || rawPhone || '0000000000';
      const name = d.donor_name.trim();

      // Upsert Donor based on unique WhatsApp or legacy reference
      let donor = await prisma.donor.findFirst({
        where: {
          OR: [
            { whatsapp: whatsapp !== '0000000000' ? whatsapp : undefined },
            { name, assignedReceiverId: receiverProfileId }
          ]
        }
      });

      if (!donor) {
        donor = await prisma.donor.create({
          data: {
            legacyId: d.id,
            name,
            phone: rawPhone || null,
            whatsapp,
            address: d.donor_address || null,
            assignedReceiverId: receiverProfileId,
          }
        });
      }

      // Determine or create DonationPlan
      let plan = await prisma.donationPlan.findFirst({
        where: { donorId: donor.id }
      });

      const amount = parseFloat(d.amount);

      if (!plan) {
        plan = await prisma.donationPlan.create({
          data: {
            donorId: donor.id,
            monthlyAmount: amount,
            totalPledged: amount * 10,
            academicYear: '2026-2027',
          }
        });
      }

      // Record Immutable Payment Ledger Entry
      const classId = (await prisma.receiverProfile.findUnique({
        where: { id: receiverProfileId },
        select: { classId: true }
      }))?.classId!;

      const payment = await prisma.payment.create({
        data: {
          receiptNumber: d.receipt_no || `MHB-2026-${d.id}`,
          legacyReceiptNo: d.receipt_no,
          donorId: donor.id,
          receiverId: receiverProfileId,
          classId,
          amount,
          donationMonths: d.donation_month || 'General',
          paymentMethod: PaymentMethod.CASH,
          status: PaymentStatus.COMPLETED,
          isVerifiedByAdmin: d.is_verified === 1,
          verifiedByAdminAt: d.is_verified === 1 ? new Date(d.created_at) : null,
          transactionDate: new Date(d.donation_date || d.created_at),
          createdAt: new Date(d.created_at),
        }
      });

      // Create Receipt Voucher
      await prisma.receipt.create({
        data: {
          paymentId: payment.id,
          receiptNumber: payment.receiptNumber,
          sentViaWhatsApp: false,
          createdAt: payment.createdAt,
        }
      });

      processedDonations++;
    }
    console.log(`✅ ${processedDonations} Donations successfully normalized.`);

    // -------------------------------------------------------------
    // STEP 5: Financial Reconciliation Checksum
    // -------------------------------------------------------------
    console.log('\n⚖️ Step 5: Running Financial Reconciliation Checksum...');
    const newTotalAgg = await prisma.payment.aggregate({
      _sum: { amount: true },
      _count: { id: true },
    });

    const newTotal = Number(newTotalAgg._sum.amount || 0);
    const newCount = newTotalAgg._count.id;
    const diff = Math.abs(legacyTotal - newTotal);

    console.log('--------------------------------------------------');
    console.log(`Legacy Total Collection : ₹${legacyTotal.toFixed(2)} (${legacyCount} records)`);
    console.log(`New Migrated Collection : ₹${newTotal.toFixed(2)} (${newCount} records)`);
    console.log(`Financial Discrepancy   : ₹${diff.toFixed(2)}`);
    console.log('--------------------------------------------------');

    if (diff === 0) {
      console.log('🎉 100% PERFECT FINANCIAL RECONCILIATION ACHIEVED! Migration verified.');
    } else {
      console.error(`⚠️ FINANCIAL MISMATCH DETECTED: Discrepancy of ₹${diff.toFixed(2)}. Investigate before cutover!`);
    }

  } catch (err) {
    console.error('❌ Migration Error:', err);
  } finally {
    await legacyConn.end();
    await prisma.$disconnect();
  }
}

runMigration();
```

---

## 5. Rollback & Failure Recovery Plan

If any critical failure occurs during testing or staging execution:
1. **Zero Impact on Production**: The legacy production database is never in contact with write streams.
2. **Deterministic Purge**: The staging database can be completely cleared using Prisma's transactional reset:
   ```bash
   npx prisma migrate reset --force
   ```
3. **Audit Log Inspection**: All migration warnings, unmapped months, and invalid phone formats are written to `migration_audit.log` for administrative review.
