/**
 * WooCommerce's block checkout (seen with 11.3) can mount its address form before the cart's country is known. Its
 * state/county field then checks itself once, as the default "State/County" field (required), and keeps that hidden
 * "Please enter a valid state/county" error after the country's locale makes the field optional: an empty value
 * never changes, so nothing checks it again, and Place Order stops on the empty, optional County of a UK address.
 * It happens with WooCommerce alone (docs/decisions.md D-060).
 *
 * keepStateHonest() watches WooCommerce's validation store and drops that error only while the field is empty and the
 * address's country does not require it (WooCommerce's own country locale, `wcSettings.countryData`, over its default
 * fields). A state the country requires (US, IN), or any value typed, keeps WooCommerce's own check.
 */

type Store = Record<string, (...args: unknown[]) => unknown>;

interface FieldConfig {
  label?: string;
  required?: boolean;
  hidden?: boolean;
}

interface CountryData {
  locale?: { state?: FieldConfig };
}

interface Address {
  country?: string;
  state?: string;
}

/** The WordPress and WooCommerce Blocks globals used here (typed loosely). */
export interface AddressGlobals {
  wp?: {
    data?: {
      select: (store: string) => Store;
      dispatch: (store: string) => Store;
      subscribe: (listener: () => void) => () => void;
    };
  };
  wc?: {
    wcBlocksData?: { CART_STORE_KEY?: string; VALIDATION_STORE_KEY?: string };
    wcSettings?: { getSetting: <T>(name: string, fallback?: T) => T };
  };
}

/** Whether a country requires the state field (its locale over WooCommerce's default field). */
export function stateRequired(country: string, countryData: Record<string, CountryData>, defaults: FieldConfig | undefined): boolean {
  const field = { ...(defaults ?? { required: true }), ...(countryData[country]?.locale?.state ?? {}) };
  return field.required !== false && field.hidden !== true;
}

/** The validation errors to drop: an empty state/county field the address's country does not require. */
export function staleStateErrors(
  addresses: Record<'shipping' | 'billing', Address | undefined>,
  hasError: (id: string) => boolean,
  countryData: Record<string, CountryData>,
  defaults: FieldConfig | undefined,
): string[] {
  const stale: string[] = [];
  for (const type of ['shipping', 'billing'] as const) {
    const id = `${type}-state`;
    const address = addresses[type];
    const country = address?.country ?? '';
    if (country === '' || (address?.state ?? '') !== '' || !hasError(id)) continue;
    if (!stateRequired(country, countryData, defaults)) stale.push(id);
  }
  return stale;
}

/** Starts watching; false where the block checkout's stores are not loaded (the classic checkout, the editor). */
export function keepStateHonest(g: AddressGlobals = window as unknown as AddressGlobals): boolean {
  const data = g.wp?.data;
  const settings = g.wc?.wcSettings;
  if (!data || !settings || typeof data.subscribe !== 'function') return false;
  const cartKey = g.wc?.wcBlocksData?.CART_STORE_KEY ?? 'wc/store/cart';
  const validationKey = g.wc?.wcBlocksData?.VALIDATION_STORE_KEY ?? 'wc/store/validation';
  const countryData = settings.getSetting<Record<string, CountryData>>('countryData', {}) ?? {};
  const defaults = (settings.getSetting<Record<string, FieldConfig>>('defaultFields', {}) ?? {}).state;
  let busy = false;
  const check = () => {
    if (busy) return;
    const getError = data.select(validationKey)?.getValidationError;
    const getCustomer = data.select(cartKey)?.getCustomerData;
    if (typeof getError !== 'function' || typeof getCustomer !== 'function') return;
    const customer = (getCustomer() ?? {}) as { shippingAddress?: Address; billingAddress?: Address };
    const stale = staleStateErrors(
      { shipping: customer.shippingAddress, billing: customer.billingAddress },
      (id) => !!getError(id),
      countryData,
      defaults,
    );
    if (stale.length === 0) return;
    busy = true; // Clearing notifies the subscribers again.
    try {
      const clear = data.dispatch(validationKey).clearValidationErrors;
      if (typeof clear === 'function') clear(stale);
    } finally {
      busy = false;
    }
  };
  data.subscribe(check);
  check();
  return true;
}
