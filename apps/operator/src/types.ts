/** Response shapes of `lwdispatch/v1/ops/*` (docs/rest.md). */
export interface Money {
  amount: string;
  formatted: string;
  currency: string;
}

export type Method = 'delivery' | 'pickup';

export type Status =
  | 'new'
  | 'packing'
  | 'packed'
  | 'ready'
  | 'out'
  | 'collected'
  | 'delivered'
  | 'not_collected'
  | 'failed_delivery'
  | 'cancelled';

export interface SlotCard {
  ref: string;
  method: Method;
  starts_at: string;
  ends_at: string;
  date: string;
  label: string;
  capacity: number;
  booked: number;
  left: number;
  availability: 'open' | 'few' | 'full' | 'paused' | 'closed';
}

export interface OrderCard {
  id: number;
  number: string;
  status: Status;
  next: Status | null;
  method: Method;
  slot: SlotCard | null;
  customer: { name: string; phone: string };
  address: { lines: string[]; query: string } | null;
  items: number;
  total: Money;
  payment: { method: string; title: string; paid: boolean; cod: boolean; due: Money };
  cash: Money | null;
  printed: { slip: boolean };
  conflict: boolean;
  wc_status: string;
  note: boolean;
  version: number;
}

export interface OrderDetail extends OrderCard {
  lines: { name: string; qty: number; sku: string; meta: { key: string; value: string }[] }[];
  customer_note: string;
  email: string;
  allowed: Status[];
  history: { at: string; user: string; from: string; to: string; reason: string }[];
  panels: { id: string; title: string; data: unknown }[];
  edit_url: string | null;
}

export interface AlertItem {
  id: string;
  rule: string;
  severity: 'info' | 'warn' | 'danger';
  count: number;
  link: string;
  data: Record<string, unknown>;
}

export interface SlotGroup {
  slot: SlotCard;
  booked: number;
  orders: OrderCard[];
}

export interface TodayResponse {
  date: string;
  today: string;
  timezone: string;
  slots: SlotGroup[];
  counts: Record<Status, number>;
  alerts: AlertItem[];
  load: { date: string; booked: number; capacity: number };
  tomorrow: { date: string; booked: number; capacity: number };
}

export interface DeliveriesResponse {
  date: string;
  today: string;
  orders: OrderCard[];
}

export interface ChangeResponse {
  order: OrderCard;
  changed: boolean;
}

export interface PickLine {
  key: string;
  name: string;
  sku: string;
  qty: number;
  orders: number;
}

export interface PickListResponse {
  date: string;
  slot: SlotCard | null;
  lines: PickLine[];
  orders: OrderCard[];
  printed: string | null;
}

export interface Pause {
  id: number;
  method: '' | Method;
  kind: 'paused' | 'closed';
  starts_at: string;
  ends_at: string;
  reason: string;
  version: number;
}

export interface SlotsResponse {
  from: string;
  today: string;
  days: { date: string; methods: Record<Method, SlotCard[]> }[];
  pauses: Pause[];
}

export interface Check {
  id: string;
  severity: 'block' | 'warn';
  count: number;
  items: Record<string, unknown>[];
  override: string | null;
}

export interface DayCloseResponse {
  business_date: string;
  date_text: string;
  state: 'open' | 'closed';
  today: string;
  checks: Check[];
  summary: {
    orders?: { total: number; delivered: number; collected: number; not_collected: number; cancelled: number; by_method: Record<Method, number> };
    notes?: { text: string; carry_over: { business_date: string; notes: string } | null };
  };
  cash?: { orders: number; expected: Money; collected: Money; difference: Money; missing: number[] };
  money?: { total: Money; paid: Money; refunds: Money; payments: { label: string; orders: number; amount: Money }[] };
}
