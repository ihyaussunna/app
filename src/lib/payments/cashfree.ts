import crypto from 'node:crypto';
import { getDb, withTransaction, ensurePlatformSeeded } from '@/lib/db';
import { recordDonationPaymentInTx } from '@/lib/mahabah/ledger';
import { recordAuditLog } from '@/lib/audit';
import { autoDispatchPaymentWhatsApp } from '@/lib/notifications/whatsapp';
import { nowUtcIso } from '@/lib/time';

export interface CashfreeConfig {
  env: 'sandbox' | 'production';
  appId: string;
  secretKey: string;
  webhookSecret: string;
  apiVersion: string;
  baseUrl: string;
  isConfigured: boolean;
}

export function getCashfreeServerConfig(): CashfreeConfig {
  const env = process.env.CASHFREE_ENV === 'production' ? 'production' : 'sandbox';
  const appId = (process.env.CASHFREE_APP_ID || '').trim();
  const secretKey = (process.env.CASHFREE_SECRET_KEY || '').trim();
  const webhookSecret = (process.env.CASHFREE_WEBHOOK_SECRET || secretKey).trim();
  const apiVersion = process.env.CASHFREE_API_VERSION || '2023-08-01';
  const baseUrl = env === 'production' ? 'https://api.cashfree.com/pg' : 'https://sandbox.cashfree.com/pg';
  return {
    env,
    appId,
    secretKey,
    webhookSecret,
    apiVersion,
    baseUrl,
    isConfigured: Boolean(appId && secretKey),
  };
}

/**
 * Verifies Cashfree Webhook HMAC-SHA256 signature against exact raw request body.
 * Spec: signature = Base64(HMAC_SHA256(secretKey, timestamp + rawBody))
 */
export function verifyCashfreeWebhookSignature(
  rawBody: string,
  timestampHeader: string | null | undefined,
  signatureHeader: string | null | undefined,
  secretOverride?: string
): boolean {
  const cfg = getCashfreeServerConfig();
  const secret = (secretOverride ?? cfg.webhookSecret).trim();
  if (!secret || !timestampHeader || !signatureHeader) {
    return false;
  }
  const signedPayload = `${timestampHeader}${rawBody}`;
  const expectedSig = crypto.createHmac('sha256', secret).update(signedPayload, 'utf8').digest('base64');

  const sigBuf = Buffer.from(signatureHeader.trim());
  const expBuf = Buffer.from(expectedSig);
  if (sigBuf.length !== expBuf.length) {
    return false;
  }
  return crypto.timingSafeEqual(sigBuf, expBuf);
}

/**
 * Creates a backend Cashfree order in Sandbox/Production and stores an immutable CREATED record.
 * Never marks payment as PAID at order creation.
 */
export async function createCashfreeOrder(params: {
  donorId: string;
  amountPaise: number;
  allocationMode: 'FIFO' | 'MANUAL';
  manualPlan?: Array<{ monthlyDueId: string; amountPaise: number }>;
  academicYearId?: string;
  returnUrlBase: string;
  actorUserId?: string | null;
}) {
  await ensurePlatformSeeded();
  if (!Number.isInteger(params.amountPaise) || params.amountPaise < 100) {
    throw new Error('Minimum online contribution is ₹1.00 (100 paise).');
  }

  const db = getDb();
  const donor = db
    .prepare('SELECT id, donor_code, name, phone, whatsapp, email FROM mahabah_donors WHERE id = ?')
    .get(params.donorId) as
    | { id: string; donor_code: string; name: string; phone: string | null; whatsapp: string; email: string | null }
    | undefined;
  if (!donor) throw new Error('Donor not found.');

  const ay = params.academicYearId
    ? ({ id: params.academicYearId } as { id: string })
    : (db.prepare('SELECT id FROM mahabah_academic_years WHERE is_active = 1 LIMIT 1').get() as { id: string } | undefined);
  if (!ay) throw new Error('Active academic year not found.');

  const orderId = `CFMHB_${Date.now()}_${crypto.randomBytes(3).toString('hex').toUpperCase()}`;
  const orderRowId = `cfo-${crypto.randomUUID()}`;
  const amountInr = Number((params.amountPaise / 100).toFixed(2));
  const cfg = getCashfreeServerConfig();
  const now = nowUtcIso();

  let cfOrderId = `cf_sim_${crypto.randomBytes(6).toString('hex')}`;
  let paymentSessionId = `session_sandbox_unconfigured_${orderId}`;
  let checkoutMode: 'live-gateway' | 'sandbox-simulation' = 'sandbox-simulation';

  if (cfg.isConfigured) {
    const cleanPhone = (donor.phone || donor.whatsapp || '9999999999').replace(/\D/g, '').slice(-10);
    const res = await fetch(`${cfg.baseUrl}/orders`, {
      method: 'POST',
      headers: {
        'x-client-id': cfg.appId,
        'x-client-secret': cfg.secretKey,
        'x-api-version': cfg.apiVersion,
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({
        order_id: orderId,
        order_amount: amountInr,
        order_currency: 'INR',
        customer_details: {
          customer_id: donor.donor_code,
          customer_name: donor.name,
          customer_email: donor.email || 'donor@ihyaussunna.in',
          customer_phone: cleanPhone,
        },
        order_meta: {
          return_url: `${params.returnUrlBase}?order_id={order_id}`,
        },
      }),
    });

    const data = (await res.json()) as Record<string, unknown>;
    if (!res.ok) {
      throw new Error(`Cashfree Order Creation Failed: ${String(data.message || res.statusText)}`);
    }
    cfOrderId = String(data.cf_order_id || '');
    paymentSessionId = String(data.payment_session_id || '');
    checkoutMode = 'live-gateway';
  }

  db.prepare(`
    INSERT INTO mahabah_cashfree_orders (
      id, order_id, donor_id, academic_year_id, amount_paise, currency, allocation_mode,
      manual_plan_json, cf_order_id, payment_session_id, environment, status, created_at_utc
    ) VALUES (?, ?, ?, ?, ?, 'INR', ?, ?, ?, ?, ?, 'CREATED', ?)
  `).run(
    orderRowId,
    orderId,
    donor.id,
    ay.id,
    params.amountPaise,
    params.allocationMode,
    params.manualPlan ? JSON.stringify(params.manualPlan) : null,
    cfOrderId,
    paymentSessionId,
    cfg.env,
    now
  );

  recordAuditLog(db, {
    userId: params.actorUserId ?? null,
    projectSlug: 'al-mahabah',
    action: 'CASHFREE_ORDER_CREATED',
    entityType: 'mahabah_cashfree_order',
    entityId: orderId,
    newValue: { amountPaise: params.amountPaise, environment: cfg.env, checkoutMode },
  });

  return {
    orderId,
    cfOrderId,
    paymentSessionId,
    environment: cfg.env,
    checkoutMode,
    amountInr,
    status: 'CREATED',
  };
}

/**
 * Processes an incoming Cashfree webhook using RAW request body HMAC verification
 * and strict idempotency via unique event_id.
 */
export async function processCashfreeWebhook(params: {
  rawBody: string;
  timestampHeader: string | null;
  signatureHeader: string | null;
  secretOverride?: string;
}): Promise<{
  status: number;
  accepted: boolean;
  duplicate?: boolean;
  orderStatus?: string;
  paymentId?: string;
  receiptNumber?: string;
  error?: string;
}> {
  await ensurePlatformSeeded();

  const sigValid = verifyCashfreeWebhookSignature(
    params.rawBody,
    params.timestampHeader,
    params.signatureHeader,
    params.secretOverride
  );
  if (!sigValid) {
    return { status: 401, accepted: false, error: 'Invalid Cashfree webhook signature' };
  }

  let parsed: Record<string, unknown>;
  try {
    parsed = JSON.parse(params.rawBody) as Record<string, unknown>;
  } catch {
    return { status: 400, accepted: false, error: 'Invalid JSON payload' };
  }

  const eventType = String(parsed.type || 'UNKNOWN');
  const dataObj = (parsed.data || {}) as Record<string, unknown>;
  const orderObj = (dataObj.order || {}) as Record<string, unknown>;
  const paymentObj = (dataObj.payment || {}) as Record<string, unknown>;

  const orderId = String(orderObj.order_id || '');
  const cfPaymentId = String(paymentObj.cf_payment_id || '');
  const paymentStatus = String(paymentObj.payment_status || '');
  const eventId = String(parsed.event_id || '') || crypto.createHash('sha256').update(params.rawBody).digest('hex');

  const webhookResult = withTransaction((db) => {
    // 1. Idempotency check
    const existingEvent = db
      .prepare('SELECT id FROM mahabah_payment_gateway_events WHERE event_id = ?')
      .get(eventId);
    if (existingEvent) {
      return { status: 200, accepted: true, duplicate: true };
    }

    const now = nowUtcIso();
    db.prepare(`
      INSERT INTO mahabah_payment_gateway_events (id, gateway, event_id, order_id, event_type, raw_payload_json, signature_verified, processed_at_utc)
      VALUES (?, 'cashfree', ?, ?, ?, ?, 1, ?)
    `).run(`pge-${crypto.randomUUID()}`, eventId, orderId || null, eventType, params.rawBody, now);

    if (!orderId) {
      return { status: 200, accepted: true, orderStatus: 'IGNORED_NO_ORDER_ID' };
    }

    const orderRow = db
      .prepare('SELECT * FROM mahabah_cashfree_orders WHERE order_id = ?')
      .get(orderId) as Record<string, unknown> | undefined;
    if (!orderRow) {
      return { status: 404, accepted: false, error: `Unknown Cashfree order: ${orderId}` };
    }

    // Already processed as PAID previously? Return idempotent success.
    if (orderRow.status === 'PAID' && orderRow.created_payment_id) {
      return {
        status: 200,
        accepted: true,
        duplicate: true,
        orderStatus: 'PAID',
        paymentId: String(orderRow.created_payment_id),
      };
    }

    if (eventType === 'PAYMENT_SUCCESS_WEBHOOK' && paymentStatus === 'SUCCESS') {
      const manualPlan = orderRow.manual_plan_json
        ? (JSON.parse(String(orderRow.manual_plan_json)) as Array<{ monthlyDueId: string; amountPaise: number }>)
        : undefined;

      const recorded = recordDonationPaymentInTx(db, {
        donorId: String(orderRow.donor_id),
        academicYearId: String(orderRow.academic_year_id),
        totalAmountPaise: Number(orderRow.amount_paise),
        method: 'CASHFREE_ONLINE',
        gatewayReference: cfPaymentId || orderId,
        allocationMode: String(orderRow.allocation_mode) as 'FIFO' | 'MANUAL',
        manualAllocations: manualPlan,
        receivedAtUtc: now,
        actorRole: 'CASHFREE_WEBHOOK',
      });

      db.prepare(`
        UPDATE mahabah_cashfree_orders
        SET status = 'PAID', verified_at_utc = ?, created_payment_id = ?
        WHERE order_id = ?
      `).run(now, recorded.paymentId, orderId);

      return {
        status: 200,
        accepted: true,
        orderStatus: 'PAID',
        paymentId: recorded.paymentId,
        receiptNumber: recorded.receiptNumber,
        donorId: String(orderRow.donor_id),
      };
    }

    if (eventType === 'PAYMENT_FAILED_WEBHOOK' || paymentStatus === 'FAILED') {
      db.prepare(`UPDATE mahabah_cashfree_orders SET status = 'FAILED', verified_at_utc = ? WHERE order_id = ?`).run(now, orderId);
      return { status: 200, accepted: true, orderStatus: 'FAILED' };
    }

    return { status: 200, accepted: true, orderStatus: String(orderRow.status) };
  });

  if (webhookResult.orderStatus === 'PAID' && webhookResult.paymentId && !webhookResult.duplicate && 'donorId' in webhookResult && webhookResult.donorId) {
    await autoDispatchPaymentWhatsApp({
      donorId: String(webhookResult.donorId),
      paymentId: webhookResult.paymentId,
    });
  }

  return webhookResult;
}

/**
 * Server-side status check against Cashfree API (never relies on browser redirect query params).
 */
export async function verifyCashfreeOrderServerSide(orderId: string) {
  await ensurePlatformSeeded();
  const db = getDb();
  const orderRow = db
    .prepare('SELECT * FROM mahabah_cashfree_orders WHERE order_id = ?')
    .get(orderId) as Record<string, unknown> | undefined;
  if (!orderRow) throw new Error('Order not found');

  if (orderRow.status === 'PAID' || orderRow.status === 'FAILED') {
    return {
      orderId,
      status: String(orderRow.status),
      paymentId: orderRow.created_payment_id ? String(orderRow.created_payment_id) : null,
      verifiedAtUtc: orderRow.verified_at_utc ? String(orderRow.verified_at_utc) : null,
    };
  }

  const cfg = getCashfreeServerConfig();
  if (!cfg.isConfigured) {
    // Without configured sandbox/production Cashfree credentials, NEVER promote to PAID automatically!
    return {
      orderId,
      status: String(orderRow.status),
      paymentId: null,
      note: 'Awaiting verified Cashfree webhook event (redirect URL alone is never trusted).',
    };
  }

  const res = await fetch(`${cfg.baseUrl}/orders/${encodeURIComponent(orderId)}`, {
    headers: {
      'x-client-id': cfg.appId,
      'x-client-secret': cfg.secretKey,
      'x-api-version': cfg.apiVersion,
    },
  });
  const cfOrder = (await res.json()) as Record<string, unknown>;
  if (!res.ok) {
    throw new Error(`Cashfree verification API error: ${String(cfOrder.message || res.statusText)}`);
  }

  const cfStatus = String(cfOrder.order_status || 'ACTIVE');
  if (cfStatus !== 'PAID') {
    return { orderId, status: cfStatus === 'EXPIRED' ? 'EXPIRED' : 'PENDING', paymentId: null };
  }

  // Verified PAID by Cashfree Server API — settle atomically
  return withTransaction((txDb) => {
    const fresh = txDb.prepare('SELECT * FROM mahabah_cashfree_orders WHERE order_id = ?').get(orderId) as Record<string, unknown>;
    if (fresh.status === 'PAID' && fresh.created_payment_id) {
      return { orderId, status: 'PAID', paymentId: String(fresh.created_payment_id) };
    }
    const now = nowUtcIso();
    const manualPlan = fresh.manual_plan_json
      ? (JSON.parse(String(fresh.manual_plan_json)) as Array<{ monthlyDueId: string; amountPaise: number }>)
      : undefined;
    const recorded = recordDonationPaymentInTx(txDb, {
      donorId: String(fresh.donor_id),
      academicYearId: String(fresh.academic_year_id),
      totalAmountPaise: Number(fresh.amount_paise),
      method: 'CASHFREE_ONLINE',
      gatewayReference: String(cfOrder.cf_order_id || orderId),
      allocationMode: String(fresh.allocation_mode) as 'FIFO' | 'MANUAL',
      manualAllocations: manualPlan,
      receivedAtUtc: now,
      actorRole: 'CASHFREE_SERVER_VERIFY',
    });
    txDb.prepare(`UPDATE mahabah_cashfree_orders SET status = 'PAID', verified_at_utc = ?, created_payment_id = ? WHERE order_id = ?`).run(
      now,
      recorded.paymentId,
      orderId
    );
    return { orderId, status: 'PAID', paymentId: recorded.paymentId, receiptNumber: recorded.receiptNumber };
  });
}
