import { Alert, Badge, Button, Field } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { mapsUrl, telUrl } from '../board';
import { can, CAP, t, type Config } from '../config';
import { useApp, usePending, useRegistry, useResource, useSend } from '../context';
import { timeOf } from '../format';
import type { OrderAction, OrderPanel } from '../registry';
import type { OrderDetail, SlotsResponse, Status } from '../types';
import { Boundary } from '../ui/Boundary';
import { ConflictAlert, ErrorAlert, errorText, LoadState, methodWord, StatusBadge, statusWord } from '../ui/bits';
import { runChange } from '../ui/change';
import { useNotice } from '../ui/notice';
import { PrintButton } from '../ui/PrintButton';

/** Moving to another slot: live only (capacity is checked by the slot engine's route), never queued. */
function MoveSlot({ config, order, onMoved }: { config: Config; order: OrderDetail; onMoved: () => void }) {
  const { online } = useApp();
  const send = useSend();
  const notify = useNotice();
  const slots = useResource<SlotsResponse>(`${ns('ops/slots')}?from=${config.today}&days=7`);
  const [ref, setRef] = useState('');
  const [force, setForce] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const options = (slots.data?.days ?? []).flatMap((day) => day.methods[order.method] ?? []).filter((s) => s.ref !== order.slot?.ref);

  const move = async () => {
    setError(null);
    try {
      await send(ns(`ops/orders/${order.id}/move`), { method: 'POST', body: { ref, force, version: order.version } });
      notify(t(config, 'moved'));
      onMoved();
    } catch (e) {
      setError(errorText(config, e));
    }
  };

  return (
    <section className="lwdispatch-card lwdispatch-op-stack" aria-label={t(config, 'moveSlot')}>
      <h2 className="lwdispatch-heading">{t(config, 'moveSlot')}</h2>
      {error && <ErrorAlert text={error} />}
      <Field label={t(config, 'moveSlotRef')}>
        <select className="lwdispatch-input" value={ref} onChange={(e) => setRef(e.target.value)}>
          <option value="" />
          {options.map((s) => (
            <option key={s.ref} value={s.ref}>
              {s.date} {s.label} ({s.capacity > 0 ? t(config, 'slotLoad', s.booked, s.capacity) : t(config, 'orderCount', s.booked)})
            </option>
          ))}
        </select>
      </Field>
      <label className="lwdispatch-op-check">
        <input type="checkbox" checked={force} onChange={(e) => setForce(e.target.checked)} /> {t(config, 'moveForce')}
      </label>
      {!online && <Alert tone="warn" title={t(config, 'needsConnection')} />}
      <Button variant="secondary" size="staff" disabled={!ref || !online} onClick={() => void move()}>
        {t(config, 'moveSlot')}
      </Button>
    </section>
  );
}

/**
 * One order (docs/spec.md "Operator App", Order): items, customer, address or pickup, note, payment and cash, the
 * statuses this role may move it to (queued when offline), move to another slot (managers, live only), print the
 * slip, call, open in maps, history, and add-on panels and actions.
 */
export default function Order({ param }: ScreenProps) {
  const { config, queue, registry, go } = useApp();
  const notify = useNotice();
  const pending = usePending(queue);
  const id = Number.parseInt(param, 10);
  const order = useResource<OrderDetail>(Number.isFinite(id) ? ns(`ops/orders/${id}`) : null);
  const panels = useRegistry<OrderPanel>(registry, (r) => r.orderPanels());
  const actions = useRegistry<OrderAction>(registry, (r) => r.orderActions());
  const [conflict, setConflict] = useState(false);
  const [busy, setBusy] = useState(false);

  if (!order.data) return <LoadState config={config} error={order.error} onRetry={order.reload} />;
  const data = order.data;
  const tel = telUrl(data.customer.phone);

  const move = async (to: Status) => {
    setBusy(true);
    const result = await runChange(config, () => queue.status(data.id, to, data.version));
    setBusy(false);
    if (result.kind === 'done') {
      notify(t(config, 'statusSaved', statusWord(config, result.order.status)));
      order.reload();
    } else if (result.kind === 'queued') {
      order.set({ ...data, status: to, allowed: [] });
      notify(t(config, 'savedOffline'), 'warn');
    } else if (result.kind === 'conflict') {
      setConflict(true);
      order.reload();
    } else {
      notify(result.message, 'danger');
    }
  };

  return (
    <section className="lwdispatch-op-screen" aria-labelledby="lwdispatch-order-title">
      <header className="lwdispatch-op-head lwdispatch-op-head--row">
        <div>
          <Button variant="ghost" size="sm" onClick={() => window.history.length > 1 ? window.history.back() : go('/today')}>
            {t(config, 'back')}
          </Button>
          <h1 id="lwdispatch-order-title" className="lwdispatch-title">{t(config, 'orderTitle', data.number)}</h1>
          <p className="lwdispatch-op-row__badges">
            <StatusBadge config={config} status={data.status} />
            <Badge tone="neutral">{methodWord(config, data.method)}</Badge>
            {data.slot && <Badge tone="info-soft">{`${data.slot.date} · ${data.slot.label}`}</Badge>}
            {pending.has(data.id) && <Badge tone="warn">{t(config, 'pendingRow')}</Badge>}
            {data.conflict && <Badge tone="danger">{t(config, 'conflictBadge')}</Badge>}
          </p>
        </div>
        {can(config, CAP.pack) && (
          <PrintButton label={data.printed.slip ? t(config, 'printAgain') : t(config, 'print')} params={{ kind: 'slips', ids: String(data.id) }} mark={{ kind: 'slip', ids: [data.id] }} onMarked={order.reload} />
        )}
      </header>
      {conflict && <ConflictAlert config={config} onDismiss={() => setConflict(false)} />}

      {data.allowed.length > 0 && (
        <section className="lwdispatch-op-actions" aria-label={t(config, 'moveTo')}>
          {data.allowed.map((to, i) => (
            <Button key={to} variant={i === 0 ? 'primary' : 'secondary'} size="staff" disabled={busy} onClick={() => void move(to)}>
              {t(config, 'nextStatus', statusWord(config, to))}
            </Button>
          ))}
        </section>
      )}

      <div className="lwdispatch-op-columns">
        <section className="lwdispatch-card lwdispatch-op-stack" aria-label={t(config, 'customer')}>
          <h2 className="lwdispatch-heading">{data.customer.name}</h2>
          {data.address ? (
            <p>{data.address.lines.map((line) => <span key={line} className="lwdispatch-op-line">{line}</span>)}</p>
          ) : (
            <p className="lwdispatch-muted">{t(config, 'pickupAtStore')}</p>
          )}
          <div className="lwdispatch-op-actions">
            {tel && (
              <a className="lwdispatch-btn lwdispatch-btn--secondary lwdispatch-btn--staff" href={tel}>
                <span>{t(config, 'call')} {data.customer.phone}</span>
              </a>
            )}
            {data.address && data.address.query && (
              <a className="lwdispatch-btn lwdispatch-btn--secondary lwdispatch-btn--staff" href={mapsUrl(data.address.query)}>
                <span>{t(config, 'openInMaps')}</span>
              </a>
            )}
          </div>
          {data.customer_note && <Alert tone="info" title={t(config, 'customerNote')} description={data.customer_note} />}
          <p className="lwdispatch-small">
            {t(config, 'payment')}: {data.payment.title || data.payment.method} · {data.payment.paid ? t(config, 'paid') : t(config, 'unpaid')} · {t(config, 'total')} {data.total.formatted}
          </p>
          {data.payment.cod && !data.payment.paid && <Alert tone="warn" title={t(config, 'cashDue', data.payment.due.formatted)} />}
          {data.cash && <p className="lwdispatch-small">{t(config, 'cashCollected', data.cash.formatted)}</p>}
          {data.edit_url && (
            <a className="lwdispatch-small" href={data.edit_url}>
              {t(config, 'editInAdmin')}
            </a>
          )}
        </section>
        <section className="lwdispatch-card lwdispatch-op-stack" aria-label={t(config, 'lines')}>
          <h2 className="lwdispatch-heading">{t(config, 'lines')}</h2>
          <ul className="lwdispatch-op-list">
            {data.lines.map((line, i) => (
              <li key={i} className="lwdispatch-op-line-item">
                <span className="lwdispatch-body-strong lwdispatch-tnum">{line.qty} ×</span>
                <span>
                  {line.name}
                  {line.meta.length > 0 && <span className="lwdispatch-small lwdispatch-muted"> ({line.meta.map((m) => `${m.key}: ${m.value}`).join(', ')})</span>}
                  {line.sku && <span className="lwdispatch-small lwdispatch-muted"> · {line.sku}</span>}
                </span>
              </li>
            ))}
          </ul>
        </section>
      </div>

      {can(config, CAP.moveOrders) && data.status !== 'cancelled' && <MoveSlot config={config} order={data} onMoved={order.reload} />}

      {actions
        .filter((a) => (!a.capability || can(config, a.capability)) && (!a.visible || a.visible(data)))
        .map((action) => (
          <Button
            key={action.id}
            variant="secondary"
            size="staff"
            onClick={() =>
              void Promise.resolve(action.run(data, { reload: order.reload })).then((out) => {
                if (out && typeof out === 'object' && out.message) notify(out.message);
              })
            }
          >
            {action.label}
          </Button>
        ))}

      {data.panels.map((panel) => {
        const Panel = panels.find((p) => p.id === panel.id)?.component;
        return Panel ? (
          <Boundary key={panel.id}>
            <section className="lwdispatch-card" aria-label={panel.title}>
              <h2 className="lwdispatch-heading">{panel.title}</h2>
              <Panel order={data} panel={panel} />
            </section>
          </Boundary>
        ) : null;
      })}

      <section className="lwdispatch-card lwdispatch-op-stack" aria-label={t(config, 'history')}>
        <h2 className="lwdispatch-heading">{t(config, 'history')}</h2>
        {data.history.length === 0 ? (
          <p className="lwdispatch-muted">{t(config, 'noHistory')}</p>
        ) : (
          <ul className="lwdispatch-op-list">
            {data.history.map((h, i) => (
              <li key={i} className="lwdispatch-small">
                <span className="lwdispatch-tnum">{timeOf(h.at, config)}</span> · {t(config, 'historyRow', statusWord(config, h.from as Status), statusWord(config, h.to as Status))}
                {h.user ? ` · ${h.user}` : ''}
                {h.reason ? ` · ${h.reason}` : ''}
              </li>
            ))}
          </ul>
        )}
      </section>
    </section>
  );
}
