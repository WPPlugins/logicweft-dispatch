/** Shapes of the admin routes (docs/rest.md "Admin"). */
export type MethodId = 'delivery' | 'pickup';

export interface SlotRule {
  id: number;
  method: MethodId;
  /** ISO weekday, 1 = Monday … 7 = Sunday. */
  weekday: number;
  opens: string;
  closes: string;
  slot_minutes: number;
  capacity: number;
  active: boolean;
  /** Slots the window makes. */
  slots: number;
  version: number;
}

export interface SlotRulesPayload {
  rules: SlotRule[];
  defaults: { slot_minutes: number; capacity: number };
  timezone: string;
}

export interface ClosureRow {
  id: number;
  method: '' | MethodId;
  kind: 'closed' | 'paused';
  starts_at: string;
  ends_at: string;
  /** Store-local `Y-m-d H:i`. */
  starts_local: string;
  ends_local: string;
  reason: string;
  version: number;
}

export interface ClosuresPayload {
  closures: ClosureRow[];
  timezone: string;
  now: string;
}

export interface AreaPayload {
  type: 'postcode' | 'radius';
  postcodes: string[];
  radius_km: string;
  store_point: string;
  fee: string;
  min_order: string;
  version: string;
  currency: { code: string; symbol: string; decimals: number };
}

export interface SettingChoice {
  value: string;
  label: string;
}

export interface SettingField {
  key: string;
  type: string;
  tab: string;
  label: string;
  help?: string;
  min?: number | string;
  max?: number | string;
  empty?: boolean;
  choices?: SettingChoice[];
  /** Edited on another screen (the delivery area). */
  screen?: 'area';
}

export interface SettingsPayload {
  tabs: { id: string; label: string }[];
  fields: SettingField[];
  values: Record<string, unknown>;
  version: string;
}
