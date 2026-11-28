import { Badge, Field } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { can, CAP, t } from '../config';
import { useApp, useResource } from '../context';
import { timeOf } from '../format';
import type { PickListResponse, TodayResponse } from '../types';
import { DateField, LoadState, methodWord } from '../ui/bits';
import { PrintButton } from '../ui/PrintButton';

/**
 * Pick list (docs/spec.md "Printing"): product totals across a slot's orders (or the whole day), printed from the
 * browser and marked printed when staff confirm (D-012).
 */
export default function PickList(_props: ScreenProps) {
  const { config, go } = useApp();
  const query = new URLSearchParams(window.location.search);
  const [date, setDate] = useState(query.get('date') || config.today);
  const [slot, setSlot] = useState(query.get('slot') || '');
  const list = useResource<PickListResponse>(`${ns('ops/picklist')}?date=${date}&slot=${encodeURIComponent(slot)}`);
  const today = useResource<TodayResponse>(can(config, CAP.viewOrders) ? `${ns('ops/today')}?date=${date}` : null);

  return (
    <section className="lwdispatch-op-screen" aria-labelledby="lwdispatch-pick-title">
      <header className="lwdispatch-op-head lwdispatch-op-head--row">
        <div>
          <h1 id="lwdispatch-pick-title" className="lwdispatch-title">{t(config, 'pickListTitle')}</h1>
          {list.data?.printed ? (
            <Badge tone="success-soft">{t(config, 'printedAt', timeOf(list.data.printed, config))}</Badge>
          ) : (
            <Badge tone="outline">{t(config, 'notPrinted')}</Badge>
          )}
        </div>
        <div className="lwdispatch-op-toolbar">
          <DateField label={t(config, 'dcDate')} value={date} onChange={(d) => { setDate(d); setSlot(''); }} />
          <Field label={t(config, 'slotLabel')}>
            <select className="lwdispatch-input" value={slot} onChange={(e) => setSlot(e.target.value)}>
              <option value="">{t(config, 'wholeDay')}</option>
              {(today.data?.slots ?? []).map((g) => (
                <option key={g.slot.ref} value={g.slot.ref}>
                  {g.slot.label} · {methodWord(config, g.slot.method)}
                </option>
              ))}
            </select>
          </Field>
          <PrintButton label={t(config, 'printPickList')} variant="primary" params={{ kind: 'picklist', date, slot }} mark={{ kind: 'picklist', date, slot }} onMarked={list.reload} />
        </div>
      </header>
      {!list.data ? (
        <LoadState config={config} error={list.error} onRetry={list.reload} />
      ) : list.data.lines.length === 0 ? (
        <p className="lwdispatch-muted">{t(config, 'nothingToPick')}</p>
      ) : (
        <>
          <div className="lwdispatch-op-scroll">
            <table className="lwdispatch-op-table">
              <thead>
                <tr>
                  <th scope="col">{t(config, 'qty')}</th>
                  <th scope="col">{t(config, 'product')}</th>
                  <th scope="col">{t(config, 'sku')}</th>
                  <th scope="col">{t(config, 'ordersLabel')}</th>
                </tr>
              </thead>
              <tbody>
                {list.data.lines.map((line) => (
                  <tr key={line.key}>
                    <td className="lwdispatch-tnum lwdispatch-body-strong">{line.qty}</td>
                    <td>{line.name}</td>
                    <td className="lwdispatch-muted">{line.sku}</td>
                    <td className="lwdispatch-tnum">{line.orders}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <h2 className="lwdispatch-heading">{t(config, 'ordersLabel')}</h2>
          <ul className="lwdispatch-op-list">
            {list.data.orders.map((o) => (
              <li key={o.id}>
                <button type="button" className="lwdispatch-op-member lwdispatch-op-link" onClick={() => go(`/order/${o.id}`)}>
                  #{o.number} · {o.customer.name} · {t(config, 'items', o.items)}
                </button>
              </li>
            ))}
          </ul>
        </>
      )}
    </section>
  );
}
