export type Method = 'delivery' | 'pickup';
export type Availability = 'open' | 'few' | 'full' | 'paused' | 'closed';

export interface Money {
  amount: string;
  formatted: string;
  currency: string;
}

/** docs/rest.md `SlotCard`. */
export interface SlotCard {
  ref: string;
  method: Method;
  starts_at: string;
  ends_at: string;
  date: string;
  label: string;
  capacity: number;
  left: number;
  availability: Availability;
}

export interface Day {
  date: string;
  slots: SlotCard[];
}

export interface Hold {
  ref: string;
  expires_at: string;
}

/** `GET public/slots`. */
export interface SlotsResponse {
  timezone: string;
  now: string;
  method: Method;
  days: Day[];
  hold: Hold | null;
}

/** `window.LwdispatchCheckout` (Checkout\PickerAssets::config()). */
export interface CheckoutConfig {
  rest: string;
  nonce: string;
  /** `wp_rest` nonce, so a signed-in customer's request runs as them. */
  restNonce: string;
  namespace: string;
  timezone: string;
  locale: string;
  weekStart: number;
  needsPoint: boolean;
  requireSlot: boolean;
  /** Pre-select the earliest bookable time (setting `preselect_slot`). */
  preselect: boolean;
  rateIds: Record<Method, string>;
}

/** Store API cart extension data (Checkout\StoreApi::cart_data()). */
export interface CartExtension {
  methods: Method[];
  method: Method | null;
  slot: string | null;
  hold: Hold | null;
  needs_point: boolean;
  has_point: boolean;
  skip: boolean;
  /** Other shipping methods' rates that take slots (`lwdispatch_method_of_rate`): rate id → method. */
  rates?: Record<string, Method>;
}
