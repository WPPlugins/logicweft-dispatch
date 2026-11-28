/**
 * Runs a fulfilment change through the offline queue and sorts out what came back: done (with the new order card),
 * queued (offline), conflict (someone else changed it; the current card is shown), or an error to show.
 */
import { ApiError } from '../api';
import { CAP, t, type Config } from '../config';
import type { Outcome } from '../offline/queue';
import type { ChangeResponse, OrderCard, Status } from '../types';

export type ChangeResult =
  | { kind: 'done'; order: OrderCard }
  | { kind: 'queued' }
  | { kind: 'conflict'; order: OrderCard }
  | { kind: 'error'; message: string };

export async function runChange(config: Config, run: () => Promise<Outcome<unknown>>): Promise<ChangeResult> {
  try {
    const out = await run();
    if (out.queued) return { kind: 'queued' };
    return { kind: 'done', order: (out.result as ChangeResponse).order };
  } catch (error) {
    if (error instanceof ApiError && error.isConflict && error.data.current) {
      return { kind: 'conflict', order: error.data.current as OrderCard };
    }
    if (error instanceof ApiError) return { kind: 'error', message: error.message || t(config, 'actionFailed') };
    return { kind: 'error', message: t(config, 'needsConnection') };
  }
}

/** The capability a change to $to needs, as the server's Fulfilment\Transitions decides it. */
export function capabilityFor(from: Status, to: Status): string[] {
  if (to === 'collected') return [CAP.handover];
  if (to === 'delivered' || to === 'failed_delivery') return [CAP.deliver];
  if (to === 'not_collected' || to === 'cancelled') return [CAP.closeDay];
  if (to === 'out' || (from === 'failed_delivery' && to === 'packed')) return [CAP.pack, CAP.deliver];
  return [CAP.pack];
}

export function mayMove(config: Pick<Config, 'caps'>, from: Status, to: Status): boolean {
  return capabilityFor(from, to).some((cap) => config.caps.includes(cap));
}
