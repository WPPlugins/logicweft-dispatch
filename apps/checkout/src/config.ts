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
  rateIds: { delivery: 'lwdispatch_delivery', pickup: 'lwdispatch_pickup' },
};

export function config(): CheckoutConfig {
  const fromPage = (window as unknown as { LwdispatchCheckout?: Partial<CheckoutConfig> }).LwdispatchCheckout;
  return { ...fallback, ...(fromPage ?? {}) };
}

/** The Dispatch method of a shipping rate id ("lwdispatch_pickup:4" → pickup), or null. */
export function methodOfRate(rateId: string | null | undefined, rateIds = config().rateIds): Method | null {
  if (!rateId) return null;
  const base = rateId.split(':')[0];
  if (base === rateIds.delivery) return 'delivery';
  if (base === rateIds.pickup) return 'pickup';
  return null;
}
