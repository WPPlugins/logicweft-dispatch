import { Alert, Button, Field } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useRef, useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { t } from '../config';
import { useApp, useResource } from '../context';
import { detector, pickupToken } from '../qr/scan';
import type { OrderCard } from '../types';
import { ErrorAlert, LoadState, StatusBadge } from '../ui/bits';
import { runChange } from '../ui/change';
import { useNotice } from '../ui/notice';

/** The camera and its QR loop; calls onToken once per distinct pickup token. */
function Camera({ onToken, onError }: { onToken: (token: string) => void; onError: () => void }) {
  const video = useRef<HTMLVideoElement | null>(null);
  const handlers = useRef({ onToken, onError });
  handlers.current = { onToken, onError };
  useEffect(() => {
    let stream: MediaStream | null = null;
    let stopped = false;
    let last = '';
    void (async () => {
      try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
        if (stopped || !video.current) return;
        video.current.srcObject = stream;
        await video.current.play();
        const scan = await detector();
        const tick = async () => {
          if (stopped || !video.current) return;
          const raw = await scan.detect(video.current).catch(() => null);
          const token = raw ? pickupToken(raw) : null;
          if (token && token !== last) {
            last = token;
            handlers.current.onToken(token);
          }
          setTimeout(() => void tick(), 250);
        };
        void tick();
      } catch {
        handlers.current.onError();
      }
    })();
    return () => {
      stopped = true;
      stream?.getTracks().forEach((track) => track.stop());
    };
  }, []);
  return <video ref={video} className="lwdispatch-op-video" muted playsInline />;
}

/**
 * Handover at the counter (docs/spec.md "Handover"): scan the customer's QR code or type the 4-digit code, matched
 * only among Ready orders; or find the order by name and mark it collected. Handovers queue offline and sync later.
 */
export default function Handover(_props: ScreenProps) {
  const { config, queue, go } = useApp();
  const notify = useNotice();
  const [camera, setCamera] = useState(false);
  const [code, setCode] = useState('');
  const [query, setQuery] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const waiting = useResource<{ orders: OrderCard[] }>(`${ns('ops/handover/search')}?q=${encodeURIComponent(query)}`);

  const finish = (result: Awaited<ReturnType<typeof runChange>>) => {
    if (result.kind === 'done') {
      notify(t(config, 'handedOver', result.order.number));
      setCode('');
      waiting.reload();
    } else if (result.kind === 'queued') {
      notify(t(config, 'savedOffline'), 'warn');
      setCode('');
    } else if (result.kind === 'conflict') {
      setError(t(config, 'conflict'));
      waiting.reload();
    } else {
      setError(result.message);
    }
  };

  const submit = async (input: { token: string } | { code: string }) => {
    setBusy(true);
    setError(null);
    finish(await runChange(config, () => queue.handover(input)));
    setBusy(false);
  };

  const collect = async (order: OrderCard) => {
    setBusy(true);
    setError(null);
    finish(await runChange(config, () => queue.status(order.id, 'collected', order.version)));
    setBusy(false);
  };

  return (
    <section className="lwdispatch-op-screen" aria-labelledby="lwdispatch-handover-title">
      <header className="lwdispatch-op-head">
        <h1 id="lwdispatch-handover-title" className="lwdispatch-title">{t(config, 'handoverTitle')}</h1>
      </header>
      {error && <ErrorAlert text={error} />}
      <div className="lwdispatch-op-columns">
        <section className="lwdispatch-card lwdispatch-op-stack" aria-label={t(config, 'scan')}>
          {camera ? (
            <>
              <Camera onToken={(token) => void submit({ token })} onError={() => { setCamera(false); setError(t(config, 'cameraBlocked')); }} />
              <Button variant="secondary" size="staff" onClick={() => setCamera(false)}>{t(config, 'stopScan')}</Button>
            </>
          ) : (
            <Button size="staff" block onClick={() => setCamera(true)}>{t(config, 'scan')}</Button>
          )}
          <form
            className="lwdispatch-op-stack"
            onSubmit={(event) => {
              event.preventDefault();
              if (/^\d{4}$/.test(code)) void submit({ code });
            }}
          >
            <Field label={t(config, 'typeCode')}>
              <input className="lwdispatch-input lwdispatch-op-code" inputMode="numeric" autoComplete="off" pattern="[0-9]{4}" maxLength={4} value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))} />
            </Field>
            <Button type="submit" size="staff" block disabled={busy || code.length !== 4}>{t(config, 'handOver')}</Button>
          </form>
        </section>
        <section className="lwdispatch-card lwdispatch-op-stack" aria-label={t(config, 'findByName')}>
          <Field label={t(config, 'findByName')}>
            <input className="lwdispatch-input" type="search" value={query} onChange={(e) => setQuery(e.target.value)} />
          </Field>
          {!waiting.data ? (
            <LoadState config={config} error={waiting.error} onRetry={waiting.reload} />
          ) : waiting.data.orders.length === 0 ? (
            <Alert tone="neutral" title={t(config, 'noneWaiting')} />
          ) : (
            <>
              <p className="lwdispatch-small lwdispatch-muted">{t(config, 'waiting', waiting.data.orders.length)}</p>
              <ul className="lwdispatch-op-list">
                {waiting.data.orders.map((order) => (
                  <li key={order.id} className="lwdispatch-op-member">
                    <button type="button" className="lwdispatch-op-row__main lwdispatch-op-link" onClick={() => go(`/order/${order.id}`)}>
                      <span className="lwdispatch-body-strong">#{order.number} · {order.customer.name}</span>
                      <span className="lwdispatch-small lwdispatch-muted">{order.slot?.label} · {t(config, 'items', order.items)}</span>
                    </button>
                    <StatusBadge config={config} status={order.status} />
                    <Button size="staff" disabled={busy} onClick={() => void collect(order)}>{t(config, 'markCollected')}</Button>
                  </li>
                ))}
              </ul>
            </>
          )}
        </section>
      </div>
    </section>
  );
}
