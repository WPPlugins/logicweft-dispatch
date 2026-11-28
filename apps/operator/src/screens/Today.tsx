import { Badge, Button } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useRef, useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { chime, newOrders, orderIds, unprinted, withCard } from '../board';
import { dayOf, noonOf } from '../format';
import { can, CAP, t, type Config } from '../config';
import { useApp, usePending, useRegistry, useResource } from '../context';
import type { TodayCard } from '../registry';
import type { AlertItem, OrderCard, SlotGroup, TodayResponse } from '../types';
import type { WordKey } from '../words';
import { Boundary } from '../ui/Boundary';
import { ConflictAlert, DateField, LoadState, methodWord, StatusBadge, statusWord } from '../ui/bits';
import { mayMove, runChange } from '../ui/change';
import { useNotice } from '../ui/notice';
import { PrintButton } from '../ui/PrintButton';

const ALERT_WORD: Record<string, WordKey> = {
  over_capacity: 'alertOverCapacity',
  slot_conflict: 'alertSlotConflict',
  no_slot: 'alertNoSlot',
  day_not_closed: 'alertDayNotClosed',
};

/** Whether the device plays the new-order sound (the store's setting, then this device's choice under More). */
export function soundOn(config: Pick<Config, 'sound'>): boolean {
  if (!config.sound) return false;
  try {
    return window.localStorage.getItem('lwdispatch-sound') !== 'off';
  } catch {
    return true;
  }
}

function Alerts({ config, alerts, go }: { config: Config; alerts: AlertItem[]; go: (path: string) => void }) {
  if (alerts.length === 0) return null;
  return (
    <section className="lwdispatch-op-stack" aria-label={t(config, 'alerts')}>
      {alerts.map((alert) => (
        <button key={alert.id} type="button" className="lwdispatch-op-alertrow" data-tone={alert.severity} onClick={() => go(alert.link)}>
          <span className="lwdispatch-body-strong">{ALERT_WORD[alert.rule] ? t(config, ALERT_WORD[alert.rule] as WordKey, alert.count) : alert.rule}</span>
        </button>
      ))}
    </section>
  );
}

function OrderRow({ config, order, pending, onNext, go }: { config: Config; order: OrderCard; pending: boolean; onNext: (order: OrderCard) => void; go: (path: string) => void }) {
  const next = order.next && mayMove(config, order.status, order.next) ? order.next : null;
  return (
    <li className="lwdispatch-op-order" data-status={order.status}>
      <button type="button" className="lwdispatch-op-order__main" onClick={() => go(`/order/${order.id}`)}>
        <span className="lwdispatch-body-strong">{`#${order.number} · ${order.customer.name}`}</span>
        <span className="lwdispatch-small lwdispatch-muted">
          {t(config, 'items', order.items)} · {order.total.formatted}
          {order.payment.cod && !order.payment.paid ? ` · ${t(config, 'cashDue', order.payment.due.formatted)}` : ''}
        </span>
        <span className="lwdispatch-op-row__badges">
          <StatusBadge config={config} status={order.status} />
          {pending && <Badge tone="warn">{t(config, 'pendingRow')}</Badge>}
          {order.conflict && <Badge tone="danger">{t(config, 'conflictBadge')}</Badge>}
          {!order.printed.slip && order.status !== 'cancelled' && <Badge tone="outline">{t(config, 'notPrinted')}</Badge>}
        </span>
      </button>
      {next && (
        <Button size="staff" className="lwdispatch-op-order__next" onClick={() => onNext(order)}>
          {t(config, 'nextStatus', statusWord(config, next))}
        </Button>
      )}
    </li>
  );
}

function Group({ config, group, date, pending, onNext, go, reload }: { config: Config; group: SlotGroup; date: string; pending: ReadonlySet<number>; onNext: (order: OrderCard) => void; go: (path: string) => void; reload: () => void }) {
  const { slot } = group;
  const availability = slot.availability === 'paused' ? 'slotPaused' : slot.availability === 'closed' ? 'slotClosed' : slot.availability === 'full' ? 'slotFull' : null;
  return (
    <section className="lwdispatch-card lwdispatch-op-slot" aria-label={`${methodWord(config, slot.method)} ${slot.label}`}>
      <header className="lwdispatch-op-slot__head">
        <div>
          <h2 className="lwdispatch-heading">
            {`${slot.label} · ${methodWord(config, slot.method)}`}
          </h2>
          <span className="lwdispatch-small lwdispatch-muted">
            {slot.capacity > 0 ? t(config, 'slotLoad', group.booked, slot.capacity) : t(config, 'orderCount', group.booked)}
          </span>{' '}
          {availability && <Badge tone={slot.availability === 'full' ? 'danger-soft' : 'warn'}>{t(config, availability)}</Badge>}
        </div>
        {can(config, CAP.pack) && group.orders.length > 0 && (
          <div className="lwdispatch-op-actions">
            <Button variant="ghost" size="staff" onClick={() => go(`/picklist?slot=${encodeURIComponent(slot.ref)}&date=${date}`)}>
              {t(config, 'pickListTitle')}
            </Button>
            <PrintButton
              label={t(config, 'printSlips')}
              params={{ kind: 'slips', date, slot: slot.ref }}
              mark={{ kind: 'slip', ids: group.orders.map((o) => o.id) }}
              onMarked={reload}
            />
          </div>
        )}
      </header>
      <ul className="lwdispatch-op-list">
        {group.orders.map((order) => (
          <OrderRow key={order.id} config={config} order={order} pending={pending.has(order.id)} onNext={onNext} go={go} />
        ))}
      </ul>
    </section>
  );
}

/**
 * Today (docs/spec.md "Operator App"): the day's slots with their load, orders under each with status chips and the
 * one-tap next status (queued when offline), alerts, unprinted slips with "Print again", tomorrow's load (or the chosen day's own load on another day), and a chime
 * when a new order arrives.
 */
export function Today(_props: ScreenProps) {
  const { config, queue, registry, go } = useApp();
  const notify = useNotice();
  const pending = usePending(queue);
  const cards = useRegistry<TodayCard>(registry, (r) => r.todayCards());
  const [date, setDate] = useState(config.today);
  const board = useResource<TodayResponse>(`${ns('ops/today')}?date=${date}`);
  const [conflict, setConflict] = useState(false);
  const seen = useRef<Set<number> | null>(null);
  const seenDate = useRef(date);

  useEffect(() => {
    if (!board.data || board.data.date !== date) return;
    if (seenDate.current !== date) {
      seenDate.current = date;
      seen.current = null;
    }
    const fresh = newOrders(seen.current, board.data);
    if (fresh.length > 0) {
      notify(t(config, 'newOrders', fresh.length), 'info');
      if (soundOn(config)) chime();
    }
    seen.current = orderIds(board.data);
  }, [board.data, date, config, notify]);

  if (!board.data) return <LoadState config={config} error={board.error} onRetry={board.reload} />;
  const data = board.data;

  const onNext = async (order: OrderCard) => {
    if (!order.next) return;
    const result = await runChange(config, () => queue.status(order.id, order.next as string, order.version));
    if (result.kind === 'done') {
      board.set(withCard(data, result.order));
      notify(t(config, 'statusSaved', statusWord(config, result.order.status)));
    } else if (result.kind === 'queued') {
      board.set(withCard(data, { ...order, status: order.next, next: null }));
      notify(t(config, 'savedOffline'), 'warn');
    } else if (result.kind === 'conflict') {
      board.set(withCard(data, result.order));
      setConflict(true);
    } else {
      notify(result.message, 'danger');
    }
  };

  const slips = unprinted(data);
  const visibleCards = cards.filter((card) => !card.capability || can(config, card.capability));

  return (
    <section className="lwdispatch-op-screen" aria-labelledby="lwdispatch-today-title">
      <header className="lwdispatch-op-head lwdispatch-op-head--row">
        <div>
          <h1 id="lwdispatch-today-title" className="lwdispatch-title">{t(config, 'todayTitle')}</h1>
          <p className="lwdispatch-small lwdispatch-muted">
            {data.date === data.today
              ? t(config, 'tomorrowLoad', data.tomorrow.booked, data.tomorrow.capacity)
              : t(config, 'dayLoad', dayOf(noonOf(data.date), config), data.load.booked, data.load.capacity)}
          </p>
        </div>
        <div className="lwdispatch-op-toolbar">
          <DateField label={t(config, 'dcDate')} value={date} onChange={setDate} />
        </div>
      </header>
      {conflict && <ConflictAlert config={config} onDismiss={() => setConflict(false)} />}
      <Alerts config={config} alerts={data.alerts} go={go} />
      {can(config, CAP.pack) && slips.length > 0 && (
        <div className="lwdispatch-op-actions lwdispatch-op-printbar">
          <span className="lwdispatch-body-strong">{t(config, 'slipsToPrint', slips.length)}</span>
          <PrintButton
            label={t(config, 'printAgain')}
            params={{ kind: 'slips', ids: slips.map((o) => o.id).join(',') }}
            mark={{ kind: 'slip', ids: slips.map((o) => o.id) }}
            onMarked={board.reload}
          />
        </div>
      )}
      {data.slots.length === 0 ? (
        <div className="lwdispatch-card lwdispatch-op-empty">
          <h2 className="lwdispatch-heading">{t(config, 'emptyToday')}</h2>
          <p className="lwdispatch-muted">{t(config, 'emptyTodayText')}</p>
        </div>
      ) : (
        data.slots.map((group) => (
          <Group key={group.slot.ref} config={config} group={group} date={date} pending={pending} onNext={(o) => void onNext(o)} go={go} reload={board.reload} />
        ))
      )}
      {visibleCards.length > 0 && (
        <section className="lwdispatch-op-stack" aria-label={t(config, 'extras')}>
          {visibleCards.map((card) => {
            const Card = card.component;
            return (
              <Boundary key={card.id}>
                <Card date={date} />
              </Boundary>
            );
          })}
        </section>
      )}
    </section>
  );
}
