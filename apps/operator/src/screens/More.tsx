import { forgetOfflineData, workerNames } from '@logicweft/wc-ops-core-ui';
import { Alert, Button, SegmentedControl } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { can, t } from '../config';
import { useApp, usePendingCount, useRegistry } from '../context';
import type { OpsRoute } from '../registry';

/**
 * More: the screens that do not fit the tab bar, add-on routes, this device's new-order sound, a link to the store
 * settings for owners, and sign out (which deletes anything still queued on this device).
 */
export default function More(_props: ScreenProps) {
  const { config, queue, registry, go } = useApp();
  const pending = usePendingCount(queue);
  const routes = useRegistry<OpsRoute>(registry, (r) => r.routes()).filter((r) => can(config, r.capability));
  const screens = config.screens.filter((s) => s.slot === 'more' && s.id !== 'more');
  const [sound, setSound] = useState(() => {
    try {
      return window.localStorage.getItem('lwdispatch-sound') !== 'off';
    } catch {
      return true;
    }
  });

  const setDeviceSound = (on: boolean) => {
    setSound(on);
    try {
      window.localStorage.setItem('lwdispatch-sound', on ? 'on' : 'off');
    } catch {
      // Private mode: the choice lasts for this visit.
    }
  };

  const signOut = async () => {
    await forgetOfflineData({ names: workerNames('lwdispatch'), container: navigator.serviceWorker, caches: globalThis.caches, stores: [queue] });
    window.location.href = config.logoutUrl;
  };

  return (
    <section className="lwdispatch-op-screen" aria-labelledby="lwdispatch-more-title">
      <header className="lwdispatch-op-head">
        <h1 id="lwdispatch-more-title" className="lwdispatch-title">{t(config, 'moreTitle')}</h1>
        <p className="lwdispatch-muted">{t(config, 'signedInAs', `${config.user.name} · ${config.user.role}`)}</p>
      </header>
      {(screens.length > 0 || routes.length > 0) && (
        <ul className="lwdispatch-op-list">
          {screens.map((s) => (
            <li key={s.id}>
              <Button variant="secondary" size="staff" block onClick={() => go(s.path)}>{s.label}</Button>
            </li>
          ))}
          {routes.map((r) => (
            <li key={r.id}>
              <Button variant="secondary" size="staff" block onClick={() => go(`/x${r.path}`)}>{r.title}</Button>
            </li>
          ))}
        </ul>
      )}
      {config.sound && (
        <SegmentedControl
          label={t(config, 'newOrderSound')}
          items={[
            { id: 'on', label: t(config, 'soundOn') },
            { id: 'off', label: t(config, 'soundOff') },
          ]}
          value={sound ? 'on' : 'off'}
          onChange={(id) => setDeviceSound(id === 'on')}
        />
      )}
      {config.adminUrl && (
        <a className="lwdispatch-btn lwdispatch-btn--ghost lwdispatch-btn--staff" href={config.adminUrl}>
          <span>{t(config, 'settings')}</span>
        </a>
      )}
      {pending > 0 && <Alert tone="warn" title={t(config, 'signOutPending', pending)} />}
      <Button variant="danger" size="staff" block onClick={() => void signOut()}>{t(config, 'signOut')}</Button>
      <p className="lwdispatch-small lwdispatch-muted">{t(config, 'version', config.version)}</p>
    </section>
  );
}
