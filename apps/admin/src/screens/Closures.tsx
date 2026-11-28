import { Alert, Button, useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import { ApiError } from '../api';
import { Check, fieldError, LoadError, Loading, Panel, SaveError, Select, TextInput } from '../common';
import { errorText, useAdmin, useLoad } from '../context';
import type { ClosureRow, ClosuresPayload } from '../types';

interface Draft {
  id: number;
  version: number;
  method: string;
  wholeDays: boolean;
  /** `Y-m-d` when whole days, else `Y-m-dTH:i` (store-local). */
  from: string;
  to: string;
  reason: string;
}

/** The day after a `Y-m-d` date (calendar arithmetic in UTC, so no time zone can shift it). */
export function nextDay(date: string): string {
  const d = new Date(`${date}T00:00:00Z`);
  d.setUTCDate(d.getUTCDate() + 1);
  return d.toISOString().slice(0, 10);
}

/** The day before a `Y-m-d` date. */
export function previousDay(date: string): string {
  const d = new Date(`${date}T00:00:00Z`);
  d.setUTCDate(d.getUTCDate() - 1);
  return d.toISOString().slice(0, 10);
}

/** What to send for a draft: whole days run from the first date's midnight to the midnight after the last. */
export function closureBody(draft: Draft): Record<string, unknown> {
  return {
    method: draft.method,
    kind: 'closed',
    starts_at: draft.wholeDays ? draft.from : draft.from.replace('T', ' '),
    ends_at: draft.wholeDays ? nextDay(draft.to) : draft.to.replace('T', ' '),
    reason: draft.reason,
  };
}

/** Closures: holidays and other closed periods, plus the pauses set from the Operator App. */
export function Closures() {
  const { api, t, config } = useAdmin();
  const cx = useClasses();
  const load = useLoad(() => api.get<ClosuresPayload>('admin/closures'), 'closures');
  const [draft, setDraft] = useState<Draft | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [message, setMessage] = useState('');
  const [conflict, setConflict] = useState(false);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState('');

  if (load.error) return <LoadError message={load.error} onRetry={load.reload} />;
  if (!load.data) return <Loading />;
  const data = load.data;

  const methodLabel = (m: string) => (m === 'delivery' ? t('delivery') : m === 'pickup' ? t('pickup') : t('bothMethods'));

  const open = (row: ClosureRow | null) => {
    setErrors({});
    setMessage('');
    setConflict(false);
    if (!row) {
      setDraft({ id: 0, version: 0, method: '', wholeDays: true, from: config.today, to: config.today, reason: '' });
      return;
    }
    const whole = row.starts_local.endsWith(' 00:00') && row.ends_local.endsWith(' 00:00');
    setDraft({
      id: row.id,
      version: row.version,
      method: row.method,
      wholeDays: whole,
      from: whole ? row.starts_local.slice(0, 10) : row.starts_local.replace(' ', 'T'),
      to: whole ? previousDay(row.ends_local.slice(0, 10)) : row.ends_local.replace(' ', 'T'),
      reason: row.reason,
    });
  };

  const save = async () => {
    if (!draft) return;
    setBusy(true);
    try {
      if (draft.id) {
        const { kind: _kind, ...body } = closureBody(draft);
        void _kind;
        await api.send('PUT', `admin/closures/${draft.id}`, { ...body, version: draft.version });
      } else {
        await api.send('POST', 'admin/closures', closureBody(draft));
      }
      setDraft(null);
      setNotice(t('closureSaved'));
      load.reload();
    } catch (e) {
      setConflict(e instanceof ApiError && e.isConflict);
      setErrors(e instanceof ApiError ? e.fields : {});
      setMessage(errorText(e, t));
    } finally {
      setBusy(false);
    }
  };

  const remove = async (row: ClosureRow) => {
    if (!window.confirm(row.kind === 'paused' ? t('confirmResume') : t('confirmDeleteClosure'))) return;
    try {
      await api.send('DELETE', `admin/closures/${row.id}`, { version: row.version });
      setNotice(row.kind === 'paused' ? t('pauseEnded') : t('closureDeleted'));
    } catch (e) {
      setNotice(errorText(e, t));
    }
    load.reload();
  };

  return (
    <div className={cx('admin__stack')}>
      <p className={cx('admin__muted')}>{t('closuresIntro', data.timezone)}</p>
      <div className={cx('admin__toolbar')}>
        <Button onClick={() => open(null)}>{t('addClosure')}</Button>
      </div>
      {notice && <Alert tone="info" title={notice} />}
      {data.closures.length === 0 ? (
        <p className={cx('admin__muted')}>{t('noClosures')}</p>
      ) : (
        <table className={cx('admin__table')}>
          <thead>
            <tr>
              <th scope="col">{t('from')}</th>
              <th scope="col">{t('until')}</th>
              <th scope="col">{t('method')}</th>
              <th scope="col">{t('type')}</th>
              <th scope="col">{t('reason')}</th>
              <th scope="col">{t('actions')}</th>
            </tr>
          </thead>
          <tbody>
            {data.closures.map((row) => (
              <tr key={row.id}>
                <td>{row.starts_local}</td>
                <td>{row.ends_local}</td>
                <td>{methodLabel(row.method)}</td>
                <td>{row.kind === 'paused' ? t('paused') : t('closed')}</td>
                <td>{row.reason}</td>
                <td>
                  <span className={cx('admin__actions')}>
                    {row.kind === 'closed' && (
                      <Button variant="secondary" size="sm" onClick={() => open(row)}>
                        {t('edit')}
                      </Button>
                    )}
                    <Button variant="ghost" size="sm" onClick={() => void remove(row)}>
                      {row.kind === 'paused' ? t('resumeNow') : t('delete')}
                    </Button>
                  </span>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {draft && (
        <Panel title={draft.id ? t('editClosure') : t('addClosure')} onClose={() => setDraft(null)}>
          <form
            className={cx('admin__form')}
            onSubmit={(e) => {
              e.preventDefault();
              void save();
            }}
          >
            <SaveError message={message} conflict={conflict} onReload={() => { setDraft(null); load.reload(); }} />
            <Select
              label={t('closedFor')}
              value={draft.method}
              onChange={(v) => setDraft({ ...draft, method: v })}
              options={[
                { value: '', label: t('bothMethods') },
                { value: 'delivery', label: t('delivery') },
                { value: 'pickup', label: t('pickup') },
              ]}
            />
            <Check
              label={t('wholeDays')}
              checked={draft.wholeDays}
              onChange={(on) =>
                setDraft({
                  ...draft,
                  wholeDays: on,
                  from: on ? draft.from.slice(0, 10) : `${draft.from.slice(0, 10)}T09:00`,
                  to: on ? draft.to.slice(0, 10) : `${draft.to.slice(0, 10)}T17:00`,
                })
              }
            />
            <TextInput
              label={draft.wholeDays ? t('firstDay') : t('from')}
              type={draft.wholeDays ? 'date' : 'datetime-local'}
              value={draft.from}
              onChange={(v) => setDraft({ ...draft, from: v })}
              error={fieldError(errors, 'starts_at', t)}
              required
            />
            <TextInput
              label={draft.wholeDays ? t('lastDay') : t('until')}
              type={draft.wholeDays ? 'date' : 'datetime-local'}
              value={draft.to}
              onChange={(v) => setDraft({ ...draft, to: v })}
              error={fieldError(errors, 'ends_at', t)}
              required
            />
            <TextInput label={t('reason')} value={draft.reason} onChange={(v) => setDraft({ ...draft, reason: v })} hint={t('reasonHint')} />
            <div className={cx('admin__actions')}>
              <Button type="submit" disabled={busy}>
                {t('saveClosure')}
              </Button>
              <Button variant="ghost" onClick={() => setDraft(null)}>
                {t('cancel')}
              </Button>
            </div>
          </form>
        </Panel>
      )}
    </div>
  );
}
