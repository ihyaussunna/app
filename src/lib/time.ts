/**
 * Authoritative UTC Storage & Asia/Kolkata Display Helpers
 * Server system time is strictly authoritative for recorded timestamps.
 */

export function nowUtcIso(): string {
  return new Date().toISOString();
}

/**
 * Formats a UTC ISO timestamp (or Date) into Asia/Kolkata display format:
 * Date: DD-MM-YYYY
 * Time: hh:mm:ss AM/PM
 */
export function formatIST(input: string | Date | null | undefined): {
  date: string;
  time: string;
  full: string;
} {
  if (!input) {
    return { date: '—', time: '—', full: '—' };
  }
  const d = typeof input === 'string' ? new Date(input) : input;
  if (isNaN(d.getTime())) {
    return { date: 'Invalid', time: 'Invalid', full: 'Invalid' };
  }

  const parts = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Kolkata',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hour12: true,
  }).formatToParts(d);

  const map: Record<string, string> = {};
  for (const p of parts) {
    if (p.type !== 'literal') {
      map[p.type] = p.value;
    }
  }

  const day = map.day || '01';
  const month = map.month || '01';
  const year = map.year || '1970';
  const hour = map.hour || '12';
  const minute = map.minute || '00';
  const second = map.second || '00';
  const dayPeriod = (map.dayPeriod || 'AM').toUpperCase();

  const dateStr = `${day}-${month}-${year}`;
  const timeStr = `${hour}:${minute}:${second} ${dayPeriod}`;
  return {
    date: dateStr,
    time: timeStr,
    full: `${dateStr} ${timeStr}`,
  };
}

export function formatINRFromPaise(paise: number | bigint | null | undefined): string {
  const num = Number(paise ?? 0) / 100;
  return new Intl.NumberFormat('en-IN', {
    style: 'currency',
    currency: 'INR',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(num);
}
