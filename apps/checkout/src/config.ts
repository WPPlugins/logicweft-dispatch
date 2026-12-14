import type { CheckoutConfig, Method } from './types';

const fallback: CheckoutConfig = {
  rest: '/wp-json/lwdispatch/v1/',
  nonce: '',
  restNonce: '',
  namespace: 'lwdispatch',
  timezone: 'UTC',
  locale: 'en',
  weekStart: 1,
  needsPoint: false,
  requireSlot: true,
  preselect: false,
  rateIds: { delivery: 'lwdispatch_delivery', pickup: 'lwdispatch_pickup' },
};

export function config(): CheckoutConfig {
  const fromPage = (window as unknown as { LwdispatchCheckout?: Partial<CheckoutConfig> }).LwdispatchCheckout;
  return { ...fallback, ...(fromPage ?? {}) };
}

/** This plugin's own method of a shipping rate id ("lwdispatch_pickup:4" → pickup), or null. */
export function ownMethodOfRate(rateId: string | null | undefined, rateIds = config().rateIds): Method | null {
  if (!rateId) return null;
  const base = rateId.split(':')[0];
  if (base === rateIds.delivery) return 'delivery';
  if (base === rateIds.pickup) return 'pickup';
  return null;
}

/**
 * The method whose slots a shipping rate takes, or null: this plugin's own rates, then the other methods' rates the
 * server mapped with `lwdispatch_method_of_rate` (rate id → method).
 */
export function methodOfRate(
  rateId: string | null | undefined,
  mapped: Record<string, string> | null | undefined = undefined,
  rateIds = config().rateIds,
): Method | null {
  const own = ownMethodOfRate(rateId, rateIds);
  if (own || !rateId || !mapped) return own;
  const value = mapped[rateId];
  return value === 'delivery' || value === 'pickup' ? value : null;
}

/** The mapped rates the classic checkout carries in its hidden `div.lwdispatch-rate-methods`, refreshed with the order review. */
export function mappedRates(root: ParentNode = document): Record<string, string> {
  const raw = root.querySelector<HTMLElement>('.lwdispatch-rate-methods')?.dataset.rates;
  if (!raw) return {};
  try {
    const parsed: unknown = JSON.parse(raw);
    return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? (parsed as Record<string, string>) : {};
  } catch {
    return {};
  }
}
