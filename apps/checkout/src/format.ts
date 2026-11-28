/** "Tue 8 Dec" for a store-local `Y-m-d`, in the site's language. */
export function dayLabel(date: string, locale: string): string {
  const at = new Date(`${date}T12:00:00Z`);
  try {
    return new Intl.DateTimeFormat(locale, { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' }).format(at);
  } catch {
    return date;
  }
}

/** "4:05" for a number of seconds. */
export function clock(seconds: number): string {
  const s = Math.max(0, Math.floor(seconds));
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

/** Seconds from now until an ISO time. */
export function secondsUntil(iso: string, now: number = Date.now()): number {
  return (new Date(iso).getTime() - now) / 1000;
}
