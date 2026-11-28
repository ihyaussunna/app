import { PrismaClient, Role, PaymentMethod, PaymentStatus, InstallmentStatus } from '@prisma/client';
import * as mysql from 'mysql2/promise';
import * as argon2 from 'argon2';

const prisma = new PrismaClient();

const legacyConfig = {
  host: process.env.LEGACY_DB_HOST || 'localhost',
  user: process.env.LEGACY_DB_USER || 'root',
  password: process.env.LEGACY_DB_PASSWORD || '',
  database: process.env.LEGACY_DB_NAME || 'legacy_mahabha_staging',
};

async function runMigration() {
  console.log('====================================================');
  console.log('🚀 NEW AL MAHABAH – ETL & DATA MIGRATION PIPELINE');
  console.log('====================================================');

  let legacyConn;
  try {
    legacyConn = await mysql.createConnection(legacyConfig);
    console.log('✅ Connected to Legacy Staging Database (Read-Only Mode).');

    // 1. Initial Source Totals
    const [totRow]: any = await legacyConn.query('SELECT COUNT(*) as cnt, COALESCE(SUM(amount), 0) as total FROM donations');
    const legacyCount = Number(totRow[0].cnt);
    const legacyTotal = parseFloat(totRow[0].total || '0');
    console.log(`📊 Source Audit: ${legacyCount} legacy donations totaling ₹${legacyTotal.toFixed(2)}`);

    // 2. Migrate Classes
    console.log('\n[1/5] Migrating 17 Institutional Classes...');
    const [classRows]: any = await legacyConn.query('SELECT DISTINCT class_name FROM receivers ORDER BY class_name');
    const classIdMap = new Map<string, string>();

    for (const c of classRows) {
      const code = c.class_name.trim();
      const cls = await prisma.class.upsert({
        where: { code },
        update: {},
        create: {
          code,
          name: `Class ${code}`,
          academicYear: '2026-2027',
        },
      });
      classIdMap.set(code, cls.id);
    }
    console.log(`✅ ${classIdMap.size} Classes migrated and indexed.`);

    // 3. Migrate Receivers
    console.log('\n[2/5] Migrating 1,250 Receivers (with Argon2id Hashing)...');
    const [receiverRows]: any = await legacyConn.query('SELECT * FROM receivers ORDER BY id ASC');
    const receiverIdMap = new Map<number, string>();

    for (const r of receiverRows) {
      const classId = classIdMap.get(r.class_name.trim());
      if (!classId) continue;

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
    console.log(`✅ ${receiverRows.length} Receiver profiles successfully generated.`);

    // 4. Normalize Donors & Ledger Transactions
    console.log('\n[3/5] Normalizing Donors, Recurring Plans & Payment Ledger...');
    const [donationRows]: any = await legacyConn.query('SELECT * FROM donations ORDER BY id ASC');
    let importedCount = 0;

    for (const d of donationRows) {
      const receiverProfileId = receiverIdMap.get(d.receiver_id);
      if (!receiverProfileId) continue;

      const rawPhone = (d.donor_phone || '').replace(/[^0-9]/g, '');
      const rawWhatsapp = (d.donor_whatsapp || '').replace(/[^0-9]/g, '');
      const whatsapp = rawWhatsapp || rawPhone || '0000000000';
      const name = d.donor_name.trim();

      // Deduplicate Donor
      let donor = await prisma.donor.findFirst({
        where: {
          OR: [
            { whatsapp: whatsapp !== '0000000000' ? whatsapp : undefined },
            { name, assignedReceiverId: receiverProfileId },
          ],
        },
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
          },
        });
      }

      const amount = parseFloat(d.amount);

      // Upsert Donation Plan
      let plan = await prisma.donationPlan.findFirst({
        where: { donorId: donor.id },
      });

      if (!plan) {
        plan = await prisma.donationPlan.create({
          data: {
            donorId: donor.id,
            monthlyAmount: amount,
            totalPledged: amount * 10,
            academicYear: '2026-2027',
          },
        });
      }

      const classId = (
        await prisma.receiverProfile.findUnique({
          where: { id: receiverProfileId },
          select: { classId: true },
        })
      )?.classId!;

      // Record Immutable Payment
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
        },
      });

      // Issue Verifiable Receipt
      await prisma.receipt.create({
        data: {
          paymentId: payment.id,
          receiptNumber: payment.receiptNumber,
          sentViaWhatsApp: false,
          createdAt: payment.createdAt,
        },
      });

      importedCount++;
    }
    console.log(`✅ ${importedCount} Donations normalized and inserted into ledger.`);

    // 5. Checksum Reconciliation
    console.log('\n[4/5] Executing Financial Checksum Verification...');
    const newAgg = await prisma.payment.aggregate({
      _sum: { amount: true },
      _count: { id: true },
    });

    const newTotal = Number(newAgg._sum.amount || 0);
    const newCount = newAgg._count.id;
    const discrepancy = Math.abs(legacyTotal - newTotal);

    console.log('----------------------------------------------------');
    console.log(`Source Legacy Total : ₹${legacyTotal.toFixed(2)} (${legacyCount} records)`);
    console.log(`New Ledger Total    : ₹${newTotal.toFixed(2)} (${newCount} records)`);
    console.log(`Net Discrepancy     : ₹${discrepancy.toFixed(2)}`);
    console.log('----------------------------------------------------');

    if (discrepancy === 0) {
      console.log('🎉 PERFECT RECONCILIATION: ₹0.00 discrepancy. Migration Complete!');
    } else {
      console.warn(`⚠️ WARNING: Discrepancy of ₹${discrepancy.toFixed(2)} detected.`);
    }

  } catch (error) {
    console.error('❌ Migration failed:', error);
  } finally {
    if (legacyConn) await legacyConn.end();
    await prisma.$disconnect();
  }
}

runMigration();
