/**
 * Pure helpers for the board, the driver's list and the order screen: status words and tones, call and maps links,
 * replacing one order after a change, and spotting new orders for the sound.
 */
import type { Tone } from '@logicweft/wc-ops-core-ui/components';
import type { OrderCard, Status, TodayResponse } from './types';
import type { WordKey } from './words';

export const STATUS: Record<Status, [WordKey, Tone]> = {
  new: ['stNew', 'info'],
  packing: ['stPacking', 'warn'],
  packed: ['stPacked', 'info-soft'],
  ready: ['stReady', 'success'],
  out: ['stOut', 'success'],
  collected: ['stCollected', 'success-soft'],
  delivered: ['stDelivered', 'success-soft'],
  not_collected: ['stNotCollected', 'danger-soft'],
  failed_delivery: ['stFailed', 'danger'],
  cancelled: ['stCancelled', 'outline'],
};

export const isFinal = (status: Status): boolean => status === 'delivered' || status === 'collected' || status === 'cancelled';

/**
 * "Open in maps": the device's own maps app with the address, only when staff tap it. Apple devices take `maps:`,
 * everything else the standard `geo:` URI (Android opens the maps app the driver chose). No map service is called
 * by the plugin (docs/decisions.md D-041).
 */
export function mapsUrl(query: string, userAgent: string = navigator.userAgent): string {
  const q = encodeURIComponent(query);
  return /iPhone|iPad|iPod|Macintosh/.test(userAgent) ? `maps:?q=${q}` : `geo:0,0?q=${q}`;
}

/** A `tel:` link with only the characters a dialler reads. */
export function telUrl(phone: string): string | null {
  const digits = phone.replace(/[^0-9+*#]/g, '');
  return digits.length >= 3 ? `tel:${digits}` : null;
}

/** The board with one order replaced by its new card (after a change answered with it). */
export function withCard(today: TodayResponse, card: OrderCard): TodayResponse {
  return {
    ...today,
    slots: today.slots.map((group) => ({
      ...group,
      orders: group.orders.map((order) => (order.id === card.id ? { ...card, slot: order.slot } : order)),
    })),
  };
}

/** Ids of every order on the board. */
export function orderIds(today: TodayResponse): Set<number> {
  return new Set(today.slots.flatMap((group) => group.orders.map((order) => order.id)));
}

/** Orders on the new board that the previous one did not have (none on the first load). */
export function newOrders(previous: Set<number> | null, next: TodayResponse): number[] {
  if (previous === null) return [];
  return [...orderIds(next)].filter((id) => !previous.has(id));
}

/** Orders whose packing slip is not marked printed. */
export function unprinted(today: TodayResponse): OrderCard[] {
  return today.slots.flatMap((group) => group.orders.filter((order) => !order.printed.slip && order.status !== 'cancelled'));
}

/** A short chime for new orders, made with Web Audio (no sound file, nothing fetched). */
export function chime(context?: AudioContext): void {
  try {
    const Ctx = (window as unknown as { AudioContext?: typeof AudioContext; webkitAudioContext?: typeof AudioContext }).AudioContext ??
      (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
    const ctx = context ?? (Ctx ? new Ctx() : null);
    if (!ctx) return;
    const now = ctx.currentTime;
    [880, 1320].forEach((freq, i) => {
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.frequency.value = freq;
      gain.gain.setValueAtTime(0.0001, now + i * 0.18);
      gain.gain.exponentialRampToValueAtTime(0.25, now + i * 0.18 + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.0001, now + i * 0.18 + 0.3);
      osc.connect(gain).connect(ctx.destination);
      osc.start(now + i * 0.18);
      osc.stop(now + i * 0.18 + 0.32);
    });
  } catch {
    // Audio blocked until the user interacts; the board still shows the order.
  }
}

/** A random install id for this device, kept in localStorage (wrong-code limit per device). */
export function deviceId(storage: Pick<Storage, 'getItem' | 'setItem'> | null, make: () => string): string {
  try {
    const existing = storage?.getItem('lwdispatch-device');
    if (existing && /^[A-Za-z0-9-]{8,64}$/.test(existing)) return existing;
    const id = make();
    storage?.setItem('lwdispatch-device', id);
    return id;
  } catch {
    return make();
  }
}
