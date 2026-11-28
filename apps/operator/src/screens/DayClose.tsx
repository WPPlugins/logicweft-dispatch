import { Alert, Button, Field } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { t, type Config } from '../config';
import { useApp, useResource, useSend } from '../context';
import { dayOf, noonOf } from '../format';
import type { Check, DayCloseResponse } from '../types';
import type { WordKey } from '../words';
import { DateField, ErrorAlert, errorText, LoadState, Tile } from '../ui/bits';
import { useNotice } from '../ui/notice';

const CHECK_WORD: Record<string, WordKey> = {
  open_orders: 'chkOpen',
  not_collected: 'chkNotCollected',
  cash_missing: 'chkCashMissing',
  cash_difference: 'chkCashDifference',
};

function CheckLine({ config, check }: { config: Config; check: Check }) {
  if (check.count === 0) return null;
  const word = CHECK_WORD[check.id];
  return <Alert tone={check.severity === 'block' ? 'danger' : 'warn'} title={word ? t(config, word, check.count) : `${check.id}: ${check.count}`} />;
}

/**
 * Day close (docs/spec.md) through the core's DayClose with Dispatch's sources: orders delivered, collected and not
 * collected; cash on delivery collected against expected; money by payment method; the previous day's note and one
 * for tomorrow. Closing marks Ready pickups Not collected and locks the day; reopening needs a reason. Printable with
 * the browser's print (app.css styles it for paper).
 */
export default function DayClose(_props: ScreenProps) {
  const { config, online } = useApp();
  const send = useSend();
  const notify = useNotice();
  const query = new URLSearchParams(window.location.search).get('date') ?? '';
  const [date, setDate] = useState(/^\d{4}-\d{2}-\d{2}$/.test(query) ? query : config.today);
  const day = useResource<DayCloseResponse>(`${ns('ops/day-close')}?date=${date}`);
  const [notes, setNotes] = useState('');
  const [reason, setReason] = useState('');
  const [working, setWorking] = useState(false);
  const [error, setError] = useState<string | null>(null);

  if (!day.data) return <LoadState config={config} error={day.error} onRetry={day.reload} />;
  const data = day.data;
  const orders = data.summary.orders;
  const carry = data.summary.notes?.carry_over ?? null;
  const closed = data.state === 'closed';

  const run = async (path: string, body: Record<string, unknown>, done: WordKey) => {
    setWorking(true);
    setError(null);
    try {
      day.set(await send<DayCloseResponse>(ns(path), { method: 'POST', body }));
      notify(t(config, done));
      setReason('');
    } catch (e) {
      setError(errorText(config, e));
      day.reload();
    } finally {
      setWorking(false);
    }
  };

  return (
    <section className="lwdispatch-op-screen lwdispatch-op-dayclose" aria-labelledby="lwdispatch-dc-title">
      <header className="lwdispatch-op-head lwdispatch-op-head--row">
        <div>
          <p className="lwdispatch-label lwdispatch-muted lwdispatch-op-print-only">{t(config, 'reportTitle')}</p>
          <h1 id="lwdispatch-dc-title" className="lwdispatch-title">{closed ? t(config, 'dcClosed', data.date_text) : t(config, 'dcHeading', data.date_text)}</h1>
        </div>
        <div className="lwdispatch-op-toolbar lwdispatch-op-no-print">
          <DateField label={t(config, 'dcDate')} value={date} max={data.today} onChange={setDate} />
          <Button variant="secondary" size="staff" onClick={() => window.print()}>{t(config, 'print')}</Button>
        </div>
      </header>
      {error && <ErrorAlert text={error} />}

      {orders && (
        <div className="lwdispatch-op-tiles">
          <Tile label={t(config, 'ordersTotal')} value={orders.total} sub={`${t(config, 'delivery')} ${orders.by_method.delivery} · ${t(config, 'pickup')} ${orders.by_method.pickup}`} />
          <Tile label={t(config, 'deliveredLabel')} value={orders.delivered} />
          <Tile label={t(config, 'collectedLabel')} value={orders.collected} />
          <Tile label={t(config, 'notCollectedLabel')} value={orders.not_collected} sub={orders.cancelled > 0 ? `${t(config, 'cancelledLabel')}: ${orders.cancelled}` : undefined} />
        </div>
      )}

      {data.cash && (
        <section className="lwdispatch-card lwdispatch-op-stack" aria-labelledby="lwdispatch-dc-cash">
          <h2 id="lwdispatch-dc-cash" className="lwdispatch-heading">{t(config, 'cashTitle')}</h2>
          <div className="lwdispatch-op-tiles">
            <Tile label={t(config, 'cashExpected')} value={data.cash.expected.formatted} sub={t(config, 'orders', data.cash.orders)} />
            <Tile label={t(config, 'cashCollectedLabel')} value={data.cash.collected.formatted} />
            <Tile label={t(config, 'cashDifference')} value={data.cash.difference.formatted} />
          </div>
          {data.cash.missing.length > 0 && <Alert tone="warn" title={t(config, 'cashMissing', data.cash.missing.length)} />}
        </section>
      )}

      {data.money && (
        <section className="lwdispatch-card lwdispatch-op-stack" aria-labelledby="lwdispatch-dc-money">
          <h2 id="lwdispatch-dc-money" className="lwdispatch-heading">
            {t(config, 'money')}: <span className="lwdispatch-money-l">{data.money.total.formatted}</span>
          </h2>
          <h3 className="lwdispatch-label">{t(config, 'payments')}</h3>
          {data.money.payments.length === 0 ? (
            <p className="lwdispatch-muted">{t(config, 'noPayments')}</p>
          ) : (
            <ul className="lwdispatch-op-list">
              {data.money.payments.map((p) => (
                <li key={p.label} className="lwdispatch-op-member">
                  <span className="lwdispatch-op-row__main">
                    <span className="lwdispatch-body-strong">{p.label}</span>
                    <span className="lwdispatch-small lwdispatch-muted">{t(config, 'orders', p.orders)}</span>
                  </span>
                  <span className="lwdispatch-money">{p.amount.formatted}</span>
                </li>
              ))}
            </ul>
          )}
          {Number(data.money.refunds.amount) > 0 && <p className="lwdispatch-small">{t(config, 'refunds')}: {data.money.refunds.formatted}</p>}
        </section>
      )}

      {carry && <Alert tone="info" title={t(config, 'carryOver', dayOf(noonOf(carry.business_date), config))} description={carry.notes} />}

      {closed ? (
        <>
          {data.summary.notes?.text && <Alert tone="neutral" title={t(config, 'notesLabel')} description={data.summary.notes.text} />}
          <form
            className="lwdispatch-op-stack lwdispatch-op-no-print"
            onSubmit={(event) => {
              event.preventDefault();
              if (reason.trim()) void run('ops/day-close/reopen', { date: data.business_date, reason: reason.trim() }, 'dayReopened');
            }}
          >
            <Field label={t(config, 'reopenReason')} hint={t(config, 'reopenHint')}>
              <input className="lwdispatch-input" value={reason} maxLength={190} required onChange={(e) => setReason(e.target.value)} />
            </Field>
            <Button type="submit" variant="secondary" size="staff" block disabled={working || !online || !reason.trim()}>{t(config, 'reopenDay')}</Button>
          </form>
        </>
      ) : (
        <div className="lwdispatch-op-stack lwdispatch-op-no-print">
          {data.checks.some((c) => c.count > 0) && (
            <section className="lwdispatch-op-stack" aria-label={t(config, 'beforeClosing')}>
              <h2 className="lwdispatch-heading">{t(config, 'beforeClosing')}</h2>
              {data.checks.map((check) => <CheckLine key={check.id} config={config} check={check} />)}
            </section>
          )}
          <Field label={t(config, 'notesLabel')} hint={t(config, 'notesHint')}>
            <textarea className="lwdispatch-input" rows={3} maxLength={2000} value={notes} onChange={(e) => setNotes(e.target.value)} />
          </Field>
          {!online && <Alert tone="warn" title={t(config, 'dcOffline')} />}
          <Button size="staff" block disabled={working || !online} onClick={() => void run('ops/day-close', { date: data.business_date, notes }, 'dayClosed')}>
            {t(config, 'closeDay')}
          </Button>
        </div>
      )}
    </section>
  );
}
