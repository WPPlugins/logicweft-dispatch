/**
 * Fulfilment changes that survive a Wi-Fi drop (docs/spec.md "Behaviour requirements"): status changes, handover
 * and "delivered" / "failed" run at once when online; offline, or when the request cannot reach the server, they are
 * queued in IndexedDB with an op id and the order version the user saw, and replayed in order when the connection
 * returns, through the core's runner and replay. The server answers a replay it already has with `changed: false`
 * (the order is at that status), so nothing is applied twice; one it refuses (409 someone else changed it, 422) is
 * dropped and reported. Moving an order to another slot is never queued: capacity must be checked live, so it goes
 * through api() directly and fails offline with a message.
 */
import { replay, runner, type QueuedOp, type QueueStore, type ReplayResult } from '@logicweft/wc-ops-core-ui';
import { api, ns, type ApiConfig } from '../api';
import { uuid } from '../uuid';

export interface OpsQueueOptions {
  config: ApiConfig;
  store: QueueStore;
  /** Sent as X-Lwdispatch-Device with handovers (the server limits wrong codes per device). */
  device?: string;
  online?: () => boolean;
  newId?: () => string;
  now?: () => number;
  send?: (op: QueuedOp) => Promise<unknown>;
}

export interface Outcome<T = unknown> {
  queued: boolean;
  opId: string;
  result?: T;
}

/** The order an op is about: `lwdispatch/v1/ops/orders/41/status` → 41. */
export const ORDER_PATH = /^lwdispatch\/v1\/ops\/orders\/(\d+)\/(status|delivered|failed)$/;

/** Paths the queue may hold; anything else must reach the server now. */
export const QUEUEABLE = [ORDER_PATH, /^lwdispatch\/v1\/ops\/handover$/];

export function isQueueable(path: string): boolean {
  return QUEUEABLE.some((pattern) => pattern.test(path));
}

export class OpsQueue {
  private readonly listeners = new Set<() => void>();
  private pendingIds: ReadonlySet<number> = new Set<number>();
  private pendingCount = 0;
  private replaying: Promise<ReplayResult> | null = null;

  constructor(private readonly options: OpsQueueOptions) {}

  private online(): boolean {
    return this.options.online ? this.options.online() : navigator.onLine;
  }

  private headers(path: string): Record<string, string> {
    return path.endsWith('/handover') && this.options.device ? { 'X-Lwdispatch-Device': this.options.device } : {};
  }

  private send = (op: QueuedOp): Promise<unknown> =>
    this.options.send
      ? this.options.send(op)
      : api(this.options.config, op.request.path, { method: op.request.method, body: op.request.body, headers: this.headers(op.request.path) });

  /** Runs a queueable write now or queues it. A server refusal (an error with a status) is thrown, never queued. */
  async run<T>(path: string, body: Record<string, unknown>): Promise<Outcome<T>> {
    if (!isQueueable(path)) throw new Error(`${path} is not queueable.`);
    const opId = this.options.newId ? this.options.newId() : uuid();
    const run = runner({
      store: this.options.store,
      send: this.send,
      online: () => this.online(),
      newId: () => opId,
      ...(this.options.now ? { now: this.options.now } : {}),
    });
    const result = await run({ path, method: 'POST', body: { ...body, op_id: opId } });
    const queued = typeof result === 'object' && result !== null && (result as { queued?: unknown }).queued === true;
    if (queued) await this.refresh();
    return { queued, opId, ...(queued ? {} : { result: result as T }) };
  }

  /** A status change. */
  status(orderId: number, to: string, version: number) {
    return this.run(ns(`ops/orders/${orderId}/status`), { to, version });
  }

  /** Delivered, with the cash collected for a cash on delivery order. */
  delivered(orderId: number, version: number, extra: Record<string, unknown> = {}) {
    return this.run(ns(`ops/orders/${orderId}/delivered`), { version, ...extra });
  }

  /** A failed delivery. */
  failed(orderId: number, version: number, reason: string) {
    return this.run(ns(`ops/orders/${orderId}/failed`), { version, reason });
  }

  /** A handover by scanned token or typed code. */
  handover(input: { token: string } | { code: string }) {
    return this.run(ns('ops/handover'), input);
  }

  /** Sends what is queued, oldest first (once at a time). Refused ops are dropped and returned. */
  sync(): Promise<ReplayResult> {
    this.replaying ??= replay(this.options.store, this.send).finally(() => {
      this.replaying = null;
      return this.refresh();
    });
    return this.replaying;
  }

  /** Order ids with a change waiting to sync. */
  pending(): ReadonlySet<number> {
    return this.pendingIds;
  }

  /** Every op waiting, handovers included. */
  size(): number {
    return this.pendingCount;
  }

  async refresh(): Promise<void> {
    const ops = await this.options.store.all();
    const ids = new Set<number>();
    for (const op of ops) {
      const match = ORDER_PATH.exec(op.request.path);
      if (match) ids.add(Number(match[1]));
    }
    this.pendingIds = ids;
    this.pendingCount = ops.length;
    this.listeners.forEach((listener) => listener());
  }

  subscribe(listener: () => void): () => void {
    this.listeners.add(listener);
    return () => this.listeners.delete(listener);
  }

  /** Log out: nothing queued may replay under the next user. */
  async clear(): Promise<void> {
    await this.options.store.clear();
    await this.refresh();
  }
}
