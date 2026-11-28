import { Alert, Badge, Button, Field } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { mapsUrl, telUrl } from '../board';
import { can, t, type Config } from '../config';
import { useApp, usePending, useRegistry, useResource } from '../context';
import type { DeliveryStep } from '../registry';
import type { DeliveriesResponse, OrderCard } from '../types';
import type { WordKey } from '../words';
import { Boundary } from '../ui/Boundary';
import { ConflictAlert, DateField, LoadState, StatusBadge, statusWord } from '../ui/bits';
import { runChange, type ChangeResult } from '../ui/change';
import { useNotice } from '../ui/notice';

const REASONS: WordKey[] = ['failNobodyHome', 'failWrongAddress', 'failRefused', 'failOther'];

type Mode = { kind: 'delivered' | 'failed'; order: OrderCard } | null;

/** The delivered or failed form for one order. */
function Finish({ config, mode, steps, onDone, onCancel }: { config: Config; mode: NonNullable<Mode>; steps: DeliveryStep[]; onDone: (result: ChangeResult) => void; onCancel: () => void }) {
  const { queue } = useApp();
  const { order } = mode;
  const [cash, setCash] = useState(order.payment.cod && !order.payment.paid ? order.payment.due.amount : '');
  const [note, setNote] = useState('');
  const [reason, setReason] = useState<WordKey>('failNobodyHome');
  const [other, setOther] = useState('');
  const [input, setInput] = useState<Record<string, unknown>>({});
  const [busy, setBusy] = useState(false);
  const cod = order.payment.cod && !order.payment.paid;
  const visible = steps.filter((s) => (!s.capability || can(config, s.capability)) && (!s.visible || s.visible(order)));

  const submit = async () => {
    setBusy(true);
    const result =
      mode.kind === 'delivered'
        ? await runChange(config, () => queue.delivered(order.id, order.version, { ...input, ...(cod ? { cash } : {}), ...(note.trim() ? { note: note.trim() } : {}) }))
        : await runChange(config, () => queue.failed(order.id, order.version, reason === 'failOther' && other.trim() ? other.trim() : t(config, reason)));
    setBusy(false);
    onDone(result);
  };

  return (
    <div className="lwdispatch-op-stack lwdispatch-op-finish">
      {mode.kind === 'delivered' ? (
        <>
          {visible.map((step) => {
            const Step = step.component;
            return (
              <Boundary key={step.id}>
                <Step order={order} setInput={(values) => setInput((now) => ({ ...now, ...values }))} />
              </Boundary>
            );
          })}
          {cod && (
            <Field label={t(config, 'cashAmount')} hint={t(config, 'cashDue', order.payment.due.formatted)}>
              <input className="lwdispatch-input" inputMode="decimal" value={cash} onChange={(e) => setCash(e.target.value.replace(/[^0-9.]/g, ''))} />
            </Field>
          )}
          <Field label={t(config, 'deliveryNote')}>
            <input className="lwdispatch-input" maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} />
          </Field>
          <Button size="staff" block disabled={busy || (cod && !/^\d+(\.\d{1,4})?$/.test(cash))} onClick={() => void submit()}>
            {t(config, 'confirmDelivered')}
          </Button>
        </>
      ) : (
        <>
          <fieldset className="lwdispatch-op-reasons">
            <legend className="lwdispatch-label">{t(config, 'failReason')}</legend>
            {REASONS.map((r) => (
              <label key={r} className="lwdispatch-op-check">
                <input type="radio" name={`reason-${order.id}`} checked={reason === r} onChange={() => setReason(r)} /> {t(config, r)}
              </label>
            ))}
          </fieldset>
          {reason === 'failOther' && (
            <Field label={t(config, 'reason')}>
              <input className="lwdispatch-input" maxLength={190} value={other} onChange={(e) => setOther(e.target.value)} />
            </Field>
          )}
          <Button variant="danger" size="staff" block disabled={busy || (reason === 'failOther' && !other.trim())} onClick={() => void submit()}>
            {t(config, 'confirmFailed')}
          </Button>
        </>
      )}
      <Button variant="ghost" size="staff" block onClick={onCancel}>
        {t(config, 'cancel')}
      </Button>
    </div>
  );
}

/**
 * The driver view (D-008): the day's deliveries in slot order; call the customer (`tel:`), open the address in the
 * device's maps app (only on tap), take a packed order out, mark it delivered with the cash collected or failed with a
 * reason. Delivered and failed queue offline and sync later.
 */
export default function Deliveries(_props: ScreenProps) {
  const { config, queue, registry, go } = useApp();
  const notify = useNotice();
  const pending = usePending(queue);
  const steps = useRegistry<DeliveryStep>(registry, (r) => r.deliverySteps());
  const [date, setDate] = useState(config.today);
  const list = useResource<DeliveriesResponse>(`${ns('ops/deliveries')}?date=${date}`);
  const [mode, setMode] = useState<Mode>(null);
  const [conflict, setConflict] = useState(false);

  if (!list.data) return <LoadState config={config} error={list.error} onRetry={list.reload} />;
  const data = list.data;
  const replace = (card: OrderCard) => list.set({ ...data, orders: data.orders.map((o) => (o.id === card.id ? card : o)) });

  const handle = (order: OrderCard, result: ChangeResult, word: WordKey, optimistic: OrderCard['status']) => {
    setMode(null);
    if (result.kind === 'done') {
      replace(result.order);
      notify(t(config, word, result.order.number));
    } else if (result.kind === 'queued') {
      replace({ ...order, status: optimistic, next: null });
      notify(t(config, 'savedOffline'), 'warn');
    } else if (result.kind === 'conflict') {
      replace(result.order);
      setConflict(true);
    } else {
      notify(result.message, 'danger');
    }
  };

  const takeOut = async (order: OrderCard) => {
    handle(order, await runChange(config, () => queue.status(order.id, 'out', order.version)), 'statusSaved', 'out');
  };

  return (
    <section className="lwdispatch-op-screen" aria-labelledby="lwdispatch-deliveries-title">
      <header className="lwdispatch-op-head lwdispatch-op-head--row">
        <h1 id="lwdispatch-deliveries-title" className="lwdispatch-title">{t(config, 'deliveriesTitle')}</h1>
        <DateField label={t(config, 'dcDate')} value={date} onChange={setDate} />
      </header>
      {conflict && <ConflictAlert config={config} onDismiss={() => setConflict(false)} />}
      {data.orders.length === 0 ? (
        <Alert tone="neutral" title={t(config, 'noDeliveries')} />
      ) : (
        <ol className="lwdispatch-op-list">
          {data.orders.map((order) => {
            const tel = telUrl(order.customer.phone);
            const open = mode?.order.id === order.id ? mode : null;
            return (
              <li key={order.id} className="lwdispatch-card lwdispatch-op-delivery" data-status={order.status}>
                <div className="lwdispatch-op-delivery__head">
                  <span className="lwdispatch-body-strong lwdispatch-tnum">{order.slot?.label}</span>
                  <StatusBadge config={config} status={order.status} />
                  {pending.has(order.id) && <Badge tone="warn">{t(config, 'pendingRow')}</Badge>}
                </div>
                <button type="button" className="lwdispatch-op-link lwdispatch-op-row__main" onClick={() => go(`/order/${order.id}`)}>
                  <span className="lwdispatch-body-strong">#{order.number} · {order.customer.name}</span>
                  {order.address?.lines.map((line) => <span key={line}>{line}</span>)}
                </button>
                {order.payment.cod && !order.payment.paid && <Alert tone="warn" title={t(config, 'cashDue', order.payment.due.formatted)} />}
                {order.cash && <span className="lwdispatch-small">{t(config, 'cashCollected', order.cash.formatted)}</span>}
                <div className="lwdispatch-op-actions">
                  {tel && (
                    <a className="lwdispatch-btn lwdispatch-btn--secondary lwdispatch-btn--staff" href={tel}>
                      <span>{t(config, 'call')}</span>
                    </a>
                  )}
                  {order.address?.query && (
                    <a className="lwdispatch-btn lwdispatch-btn--secondary lwdispatch-btn--staff" href={mapsUrl(order.address.query)}>
                      <span>{t(config, 'openInMaps')}</span>
                    </a>
                  )}
                  {(order.status === 'packed' || order.status === 'failed_delivery') && (
                    <Button size="staff" onClick={() => void takeOut(order)}>{t(config, 'takeOut')}</Button>
                  )}
                  {order.status === 'out' && !open && (
                    <>
                      <Button size="staff" onClick={() => setMode({ kind: 'delivered', order })}>{t(config, 'markDelivered')}</Button>
                      <Button variant="danger" size="staff" onClick={() => setMode({ kind: 'failed', order })}>{t(config, 'markFailed')}</Button>
                    </>
                  )}
                </div>
                {open && (
                  <Finish
                    config={config}
                    mode={open}
                    steps={steps}
                    onCancel={() => setMode(null)}
                    onDone={(result) => handle(order, result, open.kind === 'delivered' ? 'delivered' : 'failed', open.kind === 'delivered' ? 'delivered' : 'failed_delivery')}
                  />
                )}
                {order.status !== 'out' && order.next && order.status !== 'packed' && order.status !== 'failed_delivery' && (
                  <span className="lwdispatch-small lwdispatch-muted">{statusWord(config, order.status)}</span>
                )}
              </li>
            );
          })}
        </ol>
      )}
    </section>
  );
}
