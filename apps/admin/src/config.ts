/** What PHP puts on the page (`window.LwdispatchAdmin`, Slots\Admin\Screens::config). */
export type ScreenId = 'slot-rules' | 'closures' | 'area' | 'settings';

export interface AdminConfig {
  screen: ScreenId;
  restRoot: string;
  /** REST nonce (`wp_rest`), sent as X-WP-Nonce. */
  nonce: string;
  /** BCP 47 locale for dates (`determine_locale()`). */
  locale: string;
  /** 0 = Sunday … 6 = Saturday (WordPress `start_of_week`). */
  weekStart: number;
  /** Today in the store's time zone, `Y-m-d`. */
  today: string;
  timezone: string;
  /** Links to the other Dispatch screens. */
  links: Record<ScreenId, string>;
  /** Every word the screens show, translated by PHP (AdminStrings). */
  labels: Record<string, string>;
}

declare global {
  interface Window {
    LwdispatchAdmin?: AdminConfig;
  }
}

export function readConfig(): AdminConfig | null {
  const config = window.LwdispatchAdmin;
  return config && typeof config.restRoot === 'string' ? config : null;
}

/** A translated word; the key itself when PHP sent none (a test keeps the two lists equal). */
export function makeT(labels: Record<string, string>) {
  return (key: string, ...args: (string | number)[]): string => {
    let i = 0;
    return (labels[key] ?? key).replace(/%(\d+\$)?[sd]/g, (match, pos?: string) => {
      const index = pos ? Number(pos.slice(0, -1)) - 1 : i++;
      const value = args[index];
      return value === undefined ? match : String(value);
    });
  };
}

export type T = ReturnType<typeof makeT>;
