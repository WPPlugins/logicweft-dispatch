import { Alert, Badge, Button, Field, SegmentedControl } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { t, type Config } from '../config';
import { useApp, useResource, useSend } from '../context';
import { dayOf, noonOf, timeOf } from '../format';
import type { Method, Pause, SlotCard, SlotsResponse } from '../types';
import { ErrorAlert, errorText, LoadState, methodWord } from '../ui/bits';
import { useNotice } from '../ui/notice';

function pauseText(config: Config, pause: Pause): string {
  const who = pause.method === '' ? t(config, 'both') : methodWord(config, pause.method);
  return pause.kind === 'closed'
    ? t(config, 'closedFromTo', who, `${dayOf(pause.starts_at, config, 'short')} ${timeOf(pause.starts_at, config)}`, `${dayOf(pause.ends_at, config, 'short')} ${timeOf(pause.ends_at, config)}`)
    : t(config, 'pausedUntil', who, `${dayOf(pause.ends_at, config, 'short')} ${timeOf(pause.ends_at, config)}`);
}

/**
 * Slots (docs/spec.md "Operator App"): today and the next days by method with their load; pause a slot or a method
 * until a time, add a closure, resume early. Live only: these change what customers can book.
 */
export default function Slots(_props: ScreenProps) {
  const { config, online } = useApp();
  const send = useSend();
  const notify = useNotice();
  const slots = useResource<SlotsResponse>(`${ns('ops/slots')}?from=${config.today}&days=7`);
  const [method, setMethod] = useState<'' | Method>('');
  const [until, setUntil] = useState('');
  const [from, setFrom] = useState('');
  const [reason, setReason] = useState('');
  const [error, setError] = useState<string | null>(null);

  if (!slots.data) return <LoadState config={config} error={slots.error} onRetry={slots.reload} />;
  const data = slots.data;

  const post = async (body: Record<string, unknown>) => {
    setError(null);
    try {
      await send(ns('ops/pauses'), { method: 'POST', body });
      notify(t(config, 'pausedSaved'));
      setReason('');
      slots.reload();
    } catch (e) {
      setError(errorText(config, e));
    }
  };
  const resume = async (id: number) => {
    setError(null);
    try {
      await send(ns(`ops/pauses/${id}`), { method: 'DELETE' });
      notify(t(config, 'resumed'));
      slots.reload();
    } catch (e) {
      setError(errorText(config, e));
    }
  };
  const pauseSlot = (slot: SlotCard) => void post({ slot: slot.ref, reason });

  return (
    <section className="lwdispatch-op-screen" aria-labelledby="lwdispatch-slots-title">
      <header className="lwdispatch-op-head">
        <h1 id="lwdispatch-slots-title" className="lwdispatch-title">{t(config, 'slotsTitle')}</h1>
      </header>
      {error && <ErrorAlert text={error} />}
      {!online && <Alert tone="warn" title={t(config, 'needsConnection')} />}

      <section className="lwdispatch-card lwdispatch-op-stack" aria-label={t(config, 'pauses')}>
        <h2 className="lwdispatch-heading">{t(config, 'pauses')}</h2>
        {data.pauses.length === 0 ? (
          <p className="lwdispatch-muted">{t(config, 'noPauses')}</p>
        ) : (
          <ul className="lwdispatch-op-list">
            {data.pauses.map((pause) => (
              <li key={pause.id} className="lwdispatch-op-member">
                <span className="lwdispatch-op-row__main">
                  <span className="lwdispatch-body-strong">{pauseText(config, pause)}</span>
                  {pause.reason && <span className="lwdispatch-small lwdispatch-muted">{pause.reason}</span>}
                </span>
                <Button variant="secondary" size="staff" disabled={!online} onClick={() => void resume(pause.id)}>
                  {t(config, 'resume')}
                </Button>
              </li>
            ))}
          </ul>
        )}
        <SegmentedControl
          label={t(config, 'slotLabel')}
          items={[
            { id: '', label: t(config, 'both') },
            { id: 'delivery', label: t(config, 'delivery') },
            { id: 'pickup', label: t(config, 'pickup') },
          ]}
          value={method}
          onChange={(id) => setMethod(id as '' | Method)}
        />
        <div className="lwdispatch-op-columns">
          <Field label={t(config, 'closureFrom')}>
            <input className="lwdispatch-input" type="datetime-local" value={from} onChange={(e) => setFrom(e.target.value)} />
          </Field>
          <Field label={t(config, 'closureTo')}>
            <input className="lwdispatch-input" type="datetime-local" value={until} onChange={(e) => setUntil(e.target.value)} />
          </Field>
        </div>
        <Field label={t(config, 'reason')}>
          <input className="lwdispatch-input" maxLength={190} value={reason} onChange={(e) => setReason(e.target.value)} />
        </Field>
        <div className="lwdispatch-op-actions">
          <Button size="staff" disabled={!online || !until} onClick={() => void post({ method, until, reason })}>
            {t(config, 'pauseMethod')}
          </Button>
          <Button variant="secondary" size="staff" disabled={!online || !until || !from} onClick={() => void post({ method, kind: 'closed', starts_at: from, until, reason })}>
            {t(config, 'addClosure')}
          </Button>
        </div>
      </section>

      {data.days.map((day) => (
        <section key={day.date} className="lwdispatch-card lwdispatch-op-stack" aria-label={day.date}>
          <h2 className="lwdispatch-heading">{dayOf(noonOf(day.date), config)}</h2>
          {(['delivery', 'pickup'] as Method[]).map((m) =>
            day.methods[m].length === 0 ? null : (
              <div key={m} className="lwdispatch-op-stack">
                <h3 className="lwdispatch-label">{methodWord(config, m)}</h3>
                <ul className="lwdispatch-op-list">
                  {day.methods[m].map((slot) => (
                    <li key={slot.ref} className="lwdispatch-op-member">
                      <span className="lwdispatch-op-row__main">
                        <span className="lwdispatch-body-strong">{slot.label}</span>
                        <span className="lwdispatch-small lwdispatch-muted">{t(config, 'slotLoad', slot.booked, slot.capacity)}</span>
                      </span>
                      {slot.availability === 'paused' && <Badge tone="warn">{t(config, 'slotPaused')}</Badge>}
                      {slot.availability === 'closed' && <Badge tone="warn">{t(config, 'slotClosed')}</Badge>}
                      {slot.availability === 'full' && <Badge tone="danger-soft">{t(config, 'slotFull')}</Badge>}
                      {slot.availability !== 'paused' && slot.availability !== 'closed' && (
                        <Button variant="ghost" size="staff" disabled={!online} onClick={() => pauseSlot(slot)}>
                          {t(config, 'pauseSlot')}
                        </Button>
                      )}
                    </li>
                  ))}
                </ul>
              </div>
            ),
          )}
          {day.methods.delivery.length + day.methods.pickup.length === 0 && <p className="lwdispatch-muted">{t(config, 'noSlots')}</p>}
        </section>
      ))}
    </section>
  );
}
