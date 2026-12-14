import { useCallback, useEffect, useRef, useState } from 'react';
import { ApiError } from './api';
import { dayLabel } from './format';
import { __, sprintf } from './i18n';
import type { Day, Method, SlotCard } from './types';

/** Whether a slot can be held now: open, or with a few places left. */
export function isBookable(slot: SlotCard): boolean {
  return slot.availability === 'open' || slot.availability === 'few';
}

/** The earliest bookable slot of the days (as `GET public/slots` lists them for this basket), skipping some refs. */
export function earliestBookable(days: Day[] | null | undefined, skip: readonly string[] = []): SlotCard | null {
  let best: SlotCard | null = null;
  for (const day of days ?? []) {
    for (const slot of day.slots) {
      if (!isBookable(slot) || skip.includes(slot.ref)) continue;
      if (!best || Date.parse(slot.starts_at) < Date.parse(best.starts_at)) best = slot;
    }
  }
  return best;
}

/** Whether a ref is still bookable in the days. */
export function stillBookable(days: Day[] | null | undefined, ref: string): boolean {
  return (days ?? []).some((day) => day.slots.some((slot) => slot.ref === ref && isBookable(slot)));
}

/** What the browser tab remembers about the cart's slot: the time picked for the customer, or by them. */
export interface Remembered {
  auto?: string;
  picked?: string;
}

const STORAGE_KEY = 'lwdispatch_preselect';

// The same record for this page, for when the browser keeps no session storage.
let memory: Remembered = {};

export function recall(): Remembered {
  let raw: string | null;
  try {
    raw = window.sessionStorage.getItem(STORAGE_KEY);
  } catch {
    return { ...memory };
  }
  try {
    const parsed: unknown = JSON.parse(raw ?? '{}');
    if (!parsed || typeof parsed !== 'object') return {};
    const { auto, picked } = parsed as Record<string, unknown>;
    return { auto: typeof auto === 'string' ? auto : undefined, picked: typeof picked === 'string' ? picked : undefined };
  } catch {
    return {};
  }
}

export function remember(value: Remembered): void {
  memory = { ...value };
  try {
    window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(value));
  } catch {
    // Storage off (private mode): remembered for this page only.
  }
}

export interface PreselectState {
  /** The cart's slot, for any method (null: none). */
  cartRef: string | null;
  /** The cart's slot when it is for the active method. */
  selected: string | null;
  days: Day[] | null;
  remembered: Remembered;
  /** The customer picked a time on this page. */
  pickedHere: boolean;
  /** The time the cart holds, as the latest slot list reported it (null: none; undefined: not known). */
  held?: string | null;
}

/**
 * Whether to pre-select now. Never once the customer has picked a time (on this page, or the cart's slot is the one
 * they picked), never over a slot it did not pick itself (one chosen before, in another tab, or before the setting was
 * on); again when its own pick is no longer bookable for this basket, or the method changed and this method has none.
 */
export function shouldPreselect(state: PreselectState): boolean {
  const { cartRef, selected, days, remembered, pickedHere, held } = state;
  if (days === null || pickedHere) return false;
  if (cartRef !== null && cartRef === remembered.picked) return false;
  // The cart holds a time this page does not know of (chosen in another tab): it is not this page's to change.
  if (held && held !== cartRef && held !== remembered.auto) return false;
  if (selected !== null) return selected === remembered.auto && !stillBookable(days, selected);
  return cartRef === null || cartRef === remembered.auto;
}

export interface PreselectOptions {
  enabled: boolean;
  method: Method | null;
  days: Day[] | null;
  cartRef: string | null;
  selected: string | null;
  /** The time the cart holds, from the latest slot list. */
  held?: string | null;
  locale: string;
  /** The normal selection path (`POST public/hold` and the picker's own state); rejects with an ApiError. */
  take: (ref: string) => Promise<void>;
  /** Reload the slots after a hold. */
  reload: () => void;
}

export interface Preselect {
  /** Announcement of the pre-selected time while it is the selection, for the picker's live region. */
  notice: string | null;
  /** The pre-selection's error, once the next time also failed: the customer chooses. */
  error: string | null;
  busy: boolean;
  /** The customer is picking a time themselves: never pre-select again on this page. */
  picked: (ref: string) => void;
  /** The customer's time was held: remembered for the tab, so it is never replaced after a reload either. */
  kept: (ref: string) => void;
}

function announce(slot: SlotCard, locale: string): string {
  // translators: 1: day, e.g. "Tue 15 Dec"; 2: time, e.g. "18:00–18:30".
  return sprintf(__('We chose the earliest available time for you: %1$s, %2$s. You can choose another time.', 'logicweft-dispatch'), dayLabel(slot.date, locale), slot.label);
}

/**
 * Pre-selects the earliest bookable time through the normal selection path when the store turns it on. When the hold
 * is refused (the time just filled up), it tries the next bookable time once; when that fails too it shows the error
 * and leaves the choice to the customer.
 */
export function usePreselect(options: PreselectOptions): Preselect {
  const { enabled, method, cartRef, selected, held, locale, take, reload } = options;
  // Right after a method change the list on screen is still the previous method's: wait for this method's.
  const days = options.days && method && options.days.every((day) => day.slots.every((slot) => slot.method === method)) ? options.days : null;
  const [notice, setNotice] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const pickedHere = useRef(false);
  const running = useRef(false);
  const stopped = useRef(false);
  const latest = useRef({ take, reload, locale, enabled });
  latest.current = { take, reload, locale, enabled };

  useEffect(() => {
    if (!enabled || !method || running.current || stopped.current) return;
    if (!shouldPreselect({ cartRef, selected, days, held, remembered: recall(), pickedHere: pickedHere.current })) return;
    const first = earliestBookable(days);
    if (!first) return; // Nothing bookable: the picker says so.
    running.current = true;
    setBusy(true);
    const attempt = async (slot: SlotCard, retried: boolean): Promise<void> => {
      try {
        await latest.current.take(slot.ref);
        if (pickedHere.current) return;
        remember({ auto: slot.ref });
        setNotice(announce(slot, latest.current.locale));
        setError(null);
      } catch (e: unknown) {
        const next = e instanceof ApiError && e.status === 409 && !retried ? earliestBookable(days, [slot.ref]) : null;
        if (next && !pickedHere.current) {
          await attempt(next, true);
          return;
        }
        stopped.current = true;
        setNotice(null);
        if (!pickedHere.current) setError(e instanceof Error && e.message ? e.message : __('That did not work. Please try again.', 'logicweft-dispatch'));
      }
    };
    void attempt(first, false).finally(() => {
      running.current = false;
      setBusy(false);
      latest.current.reload();
    });
  }, [enabled, method, days, cartRef, selected, held]);

  const picked = useCallback(() => {
    pickedHere.current = true;
    setNotice(null);
    setError(null);
  }, []);
  const kept = useCallback((ref: string) => {
    if (latest.current.enabled) remember({ picked: ref });
  }, []);

  // The announcement belongs to the pre-selected time only.
  const auto = recall().auto;
  return { notice: notice && selected !== null && selected === auto ? notice : null, error, busy, picked, kept };
}
