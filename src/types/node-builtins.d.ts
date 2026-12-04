declare module 'node:sqlite' {
  export type SQLInputValue = string | number | bigint | Uint8Array | null;

  export interface StatementResultingChanges {
    changes: number | bigint;
    lastInsertRowid: number | bigint;
  }

  export class StatementSync {
    all(...params: SQLInputValue[]): Record<string, unknown>[];
    get(...params: SQLInputValue[]): Record<string, unknown> | undefined;
    run(...params: SQLInputValue[]): StatementResultingChanges;
  }

  export class DatabaseSync {
    constructor(location: string);
    exec(sql: string): void;
    prepare(sql: string): StatementSync;
    close(): void;
  }
}

declare module 'node:crypto' {
  export function argon2(
    algorithm: 'argon2d' | 'argon2i' | 'argon2id',
    parameters: {
      message: string | Buffer | NodeJS.ArrayBufferView;
      nonce: string | Buffer | NodeJS.ArrayBufferView;
      parallelism: number;
      tagLength: number;
      memory: number;
      passes: number;
      secret?: string | Buffer | NodeJS.ArrayBufferView;
      associatedData?: string | Buffer | NodeJS.ArrayBufferView;
    },
    callback: (err: Error | null, derivedKey: Buffer) => void
  ): void;
}
