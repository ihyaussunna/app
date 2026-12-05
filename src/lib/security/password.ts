import crypto from 'node:crypto';

const MEMORY_KIB = 65536; // 64 MiB
const PASSES = 3;
const PARALLELISM = 1;
const TAG_LENGTH = 32;

const hasNativeArgon2 = typeof (crypto as unknown as { argon2?: unknown }).argon2 === 'function';

/**
 * Hashes a password using Argon2id on Node 24+, falling back cleanly to crypto.scrypt
 * on older Node LTS runtimes (e.g. Hostinger Node 20/22) without native C++ addons.
 */
export function hashPasswordArgon2id(password: string): Promise<string> {
  if (!password || password.length < 4) {
    return Promise.reject(new Error('Password must be at least 4 characters.'));
  }
  const salt = crypto.randomBytes(16);

  if (hasNativeArgon2) {
    return new Promise((resolve, reject) => {
      crypto.argon2(
        'argon2id',
        {
          message: password,
          nonce: salt,
          parallelism: PARALLELISM,
          tagLength: TAG_LENGTH,
          memory: MEMORY_KIB,
          passes: PASSES,
        },
        (err, derivedKey) => {
          if (err) return reject(err);
          const saltB64 = salt.toString('base64').replace(/=+$/, '');
          const hashB64 = derivedKey.toString('base64').replace(/=+$/, '');
          resolve(`$argon2id$v=19$m=${MEMORY_KIB},t=${PASSES},p=${PARALLELISM}$${saltB64}$${hashB64}`);
        }
      );
    });
  }

  return new Promise((resolve, reject) => {
    crypto.scrypt(password, salt, 32, { N: 16384, r: 8, p: 1 }, (err, derivedKey) => {
      if (err) return reject(err);
      resolve(`$scrypt$N=16384,r=8,p=1$${salt.toString('base64')}$${derivedKey.toString('base64')}`);
    });
  });
}

/**
 * Verifies a password against an Argon2id or scrypt hash using constant-time comparison.
 */
export function verifyPasswordArgon2id(password: string, phcHash: string): Promise<boolean> {
  return new Promise((resolve) => {
    try {
      const parts = phcHash.split('$');
      if (parts[1] === 'argon2id' && parts.length === 6 && hasNativeArgon2) {
        const paramPairs = Object.fromEntries(
          parts[3].split(',').map((kv) => {
            const [k, v] = kv.split('=');
            return [k, Number(v)];
          })
        );
        const salt = Buffer.from(parts[4], 'base64');
        const expected = Buffer.from(parts[5], 'base64');
        crypto.argon2(
          'argon2id',
          {
            message: password,
            nonce: salt,
            parallelism: paramPairs.p || PARALLELISM,
            tagLength: expected.length,
            memory: paramPairs.m || MEMORY_KIB,
            passes: paramPairs.t || PASSES,
          },
          (err, derivedKey) => {
            if (err || derivedKey.length !== expected.length) return resolve(false);
            resolve(crypto.timingSafeEqual(derivedKey, expected));
          }
        );
        return;
      }

      if (parts[1] === 'scrypt' && parts.length === 5) {
        const salt = Buffer.from(parts[3], 'base64');
        const expected = Buffer.from(parts[4], 'base64');
        crypto.scrypt(password, salt, expected.length, { N: 16384, r: 8, p: 1 }, (err, derivedKey) => {
          if (err || derivedKey.length !== expected.length) return resolve(false);
          resolve(crypto.timingSafeEqual(derivedKey, expected));
        });
        return;
      }

      resolve(false);
    } catch {
      resolve(false);
    }
  });
}
