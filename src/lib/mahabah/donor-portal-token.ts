import crypto from 'node:crypto';

function getSigningSecret(): string {
  return (
    process.env.SESSION_SECRET ||
    process.env.RECEIPT_SIGNING_SECRET ||
    'ihyaussunna-donor-portal-fallback-secret'
  );
}

/**
 * Generates an HMAC-SHA256 signed URL-safe token for a donor's personal portal.
 * Format: <donorIdB64Url>.<sigHex16>
 */
export function createDonorPortalToken(donorId: string): string {
  const payload = Buffer.from(donorId, 'utf8').toString('base64url');
  const sig = crypto
    .createHmac('sha256', getSigningSecret())
    .update(payload)
    .digest('hex')
    .slice(0, 24);
  return `${payload}.${sig}`;
}

/**
 * Verifies a donor portal token using timing-safe comparison and returns donorId or null.
 */
export function verifyDonorPortalToken(token: string): string | null {
  const parts = String(token || '').split('.');
  if (parts.length !== 2) return null;
  const [payload, sig] = parts;
  if (!payload || !sig) return null;

  const expected = crypto
    .createHmac('sha256', getSigningSecret())
    .update(payload)
    .digest('hex')
    .slice(0, 24);

  const a = Buffer.from(sig, 'utf8');
  const b = Buffer.from(expected, 'utf8');
  if (a.length !== b.length || !crypto.timingSafeEqual(a, b)) {
    return null;
  }

  try {
    const donorId = Buffer.from(payload, 'base64url').toString('utf8');
    return donorId || null;
  } catch {
    return null;
  }
}
