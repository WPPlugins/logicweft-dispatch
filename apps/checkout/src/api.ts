import { config } from './config';
import type { Hold, Method, SlotsResponse } from './types';

export class ApiError extends Error {
  constructor(
    message: string,
    public readonly code: string,
    public readonly status: number,
  ) {
    super(message);
  }
}

async function parse<T>(response: Response): Promise<T> {
  const body = (await response.json().catch(() => ({}))) as { code?: string; message?: string };
  if (!response.ok) {
    throw new ApiError(body.message ?? response.statusText, body.code ?? 'error', response.status);
  }
  return body as T;
}

function url(route: string, params: Record<string, string> = {}): string {
  const base = config().rest;
  const query = new URLSearchParams(params).toString();
  if (base.includes('?')) {
    return `${base}${route}${query ? `&${query}` : ''}`;
  }
  return `${base}${route}${query ? `?${query}` : ''}`;
}

/**
 * WordPress's REST nonce. With the login cookie but without it, WordPress answers a REST request as a guest, so a
 * signed-in customer's Dispatch nonce would not verify.
 */
function restHeaders(): Record<string, string> {
  const { restNonce } = config();
  return restNonce ? { 'X-WP-Nonce': restNonce } : {};
}

/** `GET public/slots?method`. */
export async function fetchSlots(method: Method): Promise<SlotsResponse> {
  return parse<SlotsResponse>(
    await fetch(url('public/slots', { method }), { credentials: 'same-origin', headers: restHeaders() }),
  );
}

/** `POST public/hold` (classic checkout): `{ ref }` to choose ("" clears) and/or `{ point }`. */
export async function postHold(body: { ref?: string; point?: string }): Promise<{ hold: Hold | null }> {
  return parse<{ hold: Hold | null }>(
    await fetch(url('public/hold'), {
      method: 'POST',
      credentials: 'same-origin',
      headers: { ...restHeaders(), 'Content-Type': 'application/json', 'X-Lwdispatch-Nonce': config().nonce },
      body: JSON.stringify(body),
    }),
  );
}

/** The browser's location as "lat,lng" (asked only when the customer taps "Use my location"). */
export function currentPoint(): Promise<string> {
  return new Promise((resolve, reject) => {
    if (!('geolocation' in navigator)) {
      reject(new Error('unsupported'));
      return;
    }
    navigator.geolocation.getCurrentPosition(
      (position) => resolve(`${position.coords.latitude.toFixed(5)},${position.coords.longitude.toFixed(5)}`),
      reject,
      { enableHighAccuracy: false, timeout: 15000, maximumAge: 300000 },
    );
  });
}
