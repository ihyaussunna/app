# NEW AL MAHABAH – Quality Assurance, Testing & Financial Verification Standard

---

## 1. Quality Assurance Philosophy

In a high-volume financial management platform, testing must guarantee both **software correctness** and **absolute financial integrity**. 

```mermaid
graph TD
    E2E["1. End-to-End Tests (Playwright)<br/>Full user workflows, receipt viewing, role switching"]
    Integration["2. Integration Tests (Vitest & Prisma)<br/>API route handlers, Server Actions, Webhook signatures"]
    Reconciliation["3. Financial Reconciliation Suite (Automated Checksums)<br/>Legacy-to-New sum matching, Double-entry zero drift"]
    Unit["4. Unit Tests (Vitest)<br/>Month algorithms, Currency decimals, Token hashing"]

    E2E --> Integration
    Integration --> Reconciliation
    Reconciliation --> Unit
```

---

## 2. Unit Testing Suite (`Vitest`)

Target: Pure business logic, cryptographic functions, and mathematical transformations.

### 2.1. Academic Month Ordering & Deduplication Test
```typescript
import { describe, it, expect } from 'vitest';
import { normalizeAndSortMonths } from '@/lib/utils/months';

describe('Month Normalization Engine', () => {
  it('correctly orders non-consecutive academic months', () => {
    const input = 'August, June, October';
    const result = normalizeAndSortMonths(input);
    expect(result).toBe('Jun, Aug, Oct');
  });

  it('deduplicates identical months and removes case variations', () => {
    const input = 'june, Jun, JULY, jul, aug';
    const result = normalizeAndSortMonths(input);
    expect(result).toBe('Jun, Jul, Aug');
  });
});
```

### 2.2. Decimal Financial Precision Test
```typescript
import { describe, it, expect } from 'vitest';
import { calculateInstallmentBreakdown } from '@/lib/financial/installments';

describe('Financial Installment Engine', () => {
  it('divides lump-sum donation across months with zero rounding drift', () => {
    const totalAmount = 1500;
    const months = ['Jun', 'Jul', 'Aug'];
    const breakdown = calculateInstallmentBreakdown(totalAmount, months);

    expect(breakdown).toHaveLength(3);
    expect(breakdown[0].amount).toBe(500);
    expect(breakdown[1].amount).toBe(500);
    expect(breakdown[2].amount).toBe(500);
    expect(breakdown.reduce((sum, b) => sum + b.amount, 0)).toBe(totalAmount);
  });
});
```

---

## 3. Financial Reconciliation & Migration Verification Test

This automated test executes against the staging database post-migration to certify financial accuracy before any production deployment:

```typescript
import { describe, it, expect } from 'vitest';
import { PrismaClient } from '@prisma/client';
import * as mysql from 'mysql2/promise';

const prisma = new PrismaClient();

describe('Pre-Cutover Financial Reconciliation', () => {
  it('certifies that migrated payment sum equals legacy donation sum to 0.00 paise', async () => {
    const legacyConn = await mysql.createConnection({
      host: process.env.LEGACY_DB_HOST,
      user: process.env.LEGACY_DB_USER,
      password: process.env.LEGACY_DB_PASSWORD,
      database: process.env.LEGACY_DB_NAME,
    });

    // 1. Fetch Legacy Aggregate
    const [legacyRes]: any = await legacyConn.query(
      'SELECT COUNT(*) as cnt, COALESCE(SUM(amount), 0) as total FROM donations'
    );
    const legacyCount = Number(legacyRes[0].cnt);
    const legacyTotal = Number(legacyRes[0].total);

    // 2. Fetch New Platform Aggregate
    const newAgg = await prisma.payment.aggregate({
      _count: { id: true },
      _sum: { amount: true },
    });
    const newCount = newAgg._count.id;
    const newTotal = Number(newAgg._sum.amount || 0);

    await legacyConn.end();

    // 3. Strict Assertions
    expect(newCount).toBe(legacyCount);
    expect(newTotal).toBeCloseTo(legacyTotal, 2);
    expect(Math.abs(legacyTotal - newTotal)).toBe(0);
  });
});
```

---

## 4. End-to-End (E2E) Testing with Playwright

Simulates realistic field interactions across all four user tiers:

1. **Receiver E2E Flow**:
   - Log in with class `THQ`, HN `1`, and password.
   - Enter new donation of ₹1000 for "Muhammed Shafi" for months `Jun, Jul`.
   - Verify dynamic UPI QR renders with correct intent URL.
   - Verify payment record appears in personal collection table with status `COMPLETED`.
   - Verify public receipt URL opens and renders receipt image.
2. **Class Leader E2E Flow**:
   - Log in with class leader credentials for `THQ`.
   - Verify class summary shows total collected by all class receivers.
   - Select unverified student collections and click **"Generate Class Handover Slip"**.
   - Verify handover status is `SUBMITTED`.
3. **Central Admin E2E Flow**:
   - Log in as `SUPER_ADMIN`.
   - View pending handovers tab.
   - Verify and approve `THQ` handover slip.
   - Verify associated student collections automatically transition to `isVerifiedByAdmin = true`.
   - Check audit log records the approval action.

---

## 5. Performance & Load Testing (`k6`)

Simulates peak field campaign conditions:
- **Test Scenario**: 1,250 concurrent student campaigners recording donations, searching donors, and generating receipts within a 60-minute peak window.
- **Performance Budget**:
  - `p95` response time for donation entry `< 250ms`.
  - `p99` response time for dashboard analytics `< 500ms`.
  - Zero dropped connections or 5xx server errors under 200 requests/second load.
