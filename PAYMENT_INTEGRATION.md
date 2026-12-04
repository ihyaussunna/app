# IHYAUSSUNNA – Cashfree Payment Gateway Specification

---

## 1. Architecture & Zero-Trust Verification Rules

All online UPI, Card, and NetBanking contributions within **AL MAHABAH** are powered by **Cashfree Payment Gateway (PG API `v2023-08-01`)**.

### Core Safety Mandates
1. **Backend-Only Order Creation (`POST /api/payments/cashfree/create-order`)**:
   - Orders are initiated exclusively on the server using `process.env.CASHFREE_APP_ID` and `process.env.CASHFREE_SECRET_KEY`.
   - Frontend never receives or transmits gateway secret keys.
   - Sandbox mode (`CASHFREE_ENV=sandbox`) is mandatory during testing before enabling live production credentials.
2. **Never Trust Browser Redirects**:
   - Redirecting back to `return_url?order_id=...` never marks a donation as `PAID`.
   - `GET /api/payments/cashfree/status` queries Cashfree server-to-server (`GET /pg/orders/{order_id}`) or checks confirmed webhook state.
3. **Raw-Body HMAC-SHA256 Webhook Security (`POST /api/webhooks/cashfree`)**:
   - Reads exact unparsed raw request body via `await req.text()`.
   - Validates `x-webhook-signature` and `x-webhook-timestamp` by comparing `Base64(HMAC_SHA256(secret, timestamp + rawBody))` using constant-time comparison (`crypto.timingSafeEqual`).
4. **Strict Idempotency**:
   - Stores every verified event inside `mahabah_payment_gateway_events` with a `UNIQUE` index on `event_id`.
   - Replay webhooks or duplicate `cf_payment_id` references are rejected/deduplicated without duplicating ledger credits or receipts.
5. **Post-Verification Ledger Settlement**:
   - Upon verified `PAYMENT_SUCCESS_WEBHOOK`, an atomic transaction promotes the order to `PAID`, invokes `recordDonationPaymentInTx`, allocates monthly dues (FIFO/Manual), issues an immutable `MHB-YYYY-XXXX` receipt voucher, and logs an immutable audit entry.
