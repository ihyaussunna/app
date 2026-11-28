# NEW AL MAHABAH – Payment Gateway & Cash Reconciliation Architecture

---

## 1. Multi-Mode Financial Rails

NEW AL MAHABAH is designed around the reality of institutional community fundraising in Kerala and South India, where contributions span **Physical Cash**, **Direct UPI Transfers**, and **Online Gateway Checkouts**.

```mermaid
graph TD
    subgraph DonationSources["Donor Payment Channels"]
        Cash["Physical Cash Handed to Student"]
        UPI_Field["Field UPI QR Scan (GPay / PhonePe / Paytm)"]
        OnlineGateway["Online Gateway Checkout (Razorpay / Cashfree)"]
    end

    subgraph CollectionPipeline["Verification & Handover Pipeline"]
        RecEntry["Student Records Collection<br/>(Status: COMPLETED, Unverified)"]
        LeaderBatch["Class Leader Handover Aggregation<br/>(Physical Cash Verification)"]
        CentralAudit["Central Accountant / Admin Settlement<br/>(Bank Deposit & Receipt Settlement)"]
    end

    subgraph Ledger["Immutable Financial Ledger"]
        VerifiedCash["Centrally Verified Cash Reserve"]
        BankDirect["Bank / Gateway Settled Funds"]
    end

    Cash --> RecEntry
    UPI_Field --> RecEntry
    OnlineGateway -->|Automated Webhook| BankDirect
    RecEntry --> LeaderBatch
    LeaderBatch --> CentralAudit
    CentralAudit --> VerifiedCash
```

---

## 2. Dynamic UPI QR Code Architecture

For in-person contributions where donors prefer paying digitally:
1. When a receiver enters an amount (e.g. ₹500 for August), the app renders an instant **Dynamic UPI QR Code**.
2. **UPI Specification**:
   ```
   upi://pay?pa=mahabah@icici&pn=AL+MAHABAH+IMSU&am=500.00&cu=INR&tn=MHB-REC-1600-AUG
   ```
   - `pa`: Payee VPA (Official institutional account of Ihyaussunna Markaz).
   - `pn`: Payee Name (`AL MAHABAH IMSU`).
   - `am`: Exact pledged installment amount.
   - `tn`: Transaction note containing receiver registration number and month for automated bank statement cross-matching.
3. Donors scan with any UPI app (Google Pay, PhonePe, Paytm, BHIM), eliminating payee account typing errors.

---

## 3. Online Payment Gateway Integration (Razorpay & Cashfree)

For outstation, overseas, or self-service donors paying via debit cards, credit cards, or net banking:

### 3.1. Razorpay Order Creation (`Server Action`)
```typescript
import Razorpay from 'razorpay';

const razorpay = new Razorpay({
  key_id: process.env.RAZORPAY_KEY_ID!,
  key_secret: process.env.RAZORPAY_KEY_SECRET!,
});

export async function createOnlineOrder(donorId: string, amount: number, months: string) {
  const order = await razorpay.orders.create({
    amount: Math.round(amount * 100), // In paise
    currency: 'INR',
    receipt: `order_mhb_${Date.now()}`,
    notes: { donorId, months },
  });

  return { orderId: order.id, amount: order.amount, currency: order.currency };
}
```

### 3.2. Webhook Signature Verification (`HMAC-SHA256`)
```typescript
import crypto from 'crypto';

export async function verifyRazorpayWebhook(payload: string, signature: string) {
  const expectedSignature = crypto
    .createHmac('sha256', process.env.RAZORPAY_WEBHOOK_SECRET!)
    .update(payload)
    .digest('hex');

  // Use timing-safe comparison to prevent timing attacks
  return crypto.timingSafeEqual(Buffer.from(expectedSignature), Buffer.from(signature));
}
```

---

## 4. Idempotency & Double-Entry Protection

To prevent accidental double-billing or duplicate records caused by network retries or multiple clicks:
1. **Client-Side Deduplication**: Buttons disable immediately upon click and display an animated spinner.
2. **Database Unique Constraints**: `receiptNumber` enforces unique values (`MHB-2026-XXXX`).
3. **Time-Window Idempotency**:
   - The payment endpoint checks if an identical payment (`donorId`, `amount`, `receiverId`) was created within the previous 15 seconds. If detected, it safely returns the existing receipt instead of generating a new charge.

---

## 5. Physical Cash Handover & Settlement Pipeline

1. **Step 1: Student Collection**:
   - As students collect cash, their dashboard displays **"Cash in Hand (Unverified)"**.
2. **Step 2: Class Handover Submission**:
   - The Class Leader collects physical cash from their class campaigners, reviews individual receipts in their dashboard, and submits an official **Class Handover Slip** (`HND-2026-XXXX`).
3. **Step 3: Central Settlement**:
   - The Central Accountant counts physical currency packets, verifies the handover slip on the administrative portal, and clicks **"Approve & Settle"**.
   - All associated student payments are atomically marked `isVerifiedByAdmin = true`.
   - A digital signed settlement voucher is archived and available for printing.
