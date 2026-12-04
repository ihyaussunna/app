import crypto from 'node:crypto';

const MEMORY_KIB = 65536; // 64 MiB
const PASSES = 3;
const PARALLELISM = 1;
const TAG_LENGTH = 32;

/**
 * Hashes a password using Argon2id (OpenSSL / Node.js 24 native crypto.argon2).
 * Outputs standard PHC string format: $argon2id$v=19$m=65536,t=3,p=1$<b64salt>$<b64hash>
 */
export function hashPasswordArgon2id(password: string): Promise<string> {
  if (!password || password.length < 4) {
    return Promise.reject(new Error('Password must be at least 4 characters.'));
  }
  const salt = crypto.randomBytes(16);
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

/**
 * Verifies a password against an Argon2id PHC hash using constant-time comparison.
 */
export function verifyPasswordArgon2id(password: string, phcHash: string): Promise<boolean> {
  return new Promise((resolve) => {
    try {
      const parts = phcHash.split('$');
      // ['', 'argon2id', 'v=19', 'm=65536,t=3,p=1', '<salt>', '<hash>']
      if (parts.length !== 6 || parts[1] !== 'argon2id') {
        return resolve(false);
      }

      const paramPairs = Object.fromEntries(
        parts[3].split(',').map((kv) => {
          const [k, v] = kv.split('=');
          return [k, Number(v)];
        })
      );
      const memory = paramPairs.m || MEMORY_KIB;
      const passes = paramPairs.t || PASSES;
      const parallelism = paramPairs.p || PARALLELISM;

      const salt = Buffer.from(parts[4], 'base64');
      const expected = Buffer.from(parts[5], 'base64');

      crypto.argon2(
        'argon2id',
        {
          message: password,
          nonce: salt,
          parallelism,
          tagLength: expected.length,
          memory,
          passes,
        },
        (err, derivedKey) => {
          if (err || derivedKey.length !== expected.length) {
            return resolve(false);
          }
          resolve(crypto.timingSafeEqual(derivedKey, expected));
        }
      );
    } catch {
      resolve(false);
    }
  });
}
