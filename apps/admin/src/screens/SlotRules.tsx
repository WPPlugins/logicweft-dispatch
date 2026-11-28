import { Alert, Button, SegmentedControl, useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import { ApiError } from '../api';
import { Check, fieldError, LoadError, Loading, Panel, SaveError, TextInput, weekdays } from '../common';
import { errorText, useAdmin, useLoad } from '../context';
import type { MethodId, SlotRule, SlotRulesPayload } from '../types';

interface Draft {
  id: number;
  version: number;
  weekdays: number[];
  opens: string;
  closes: string;
  slot_minutes: string;
  capacity: string;
  active: boolean;
}

/** Slot rules: the opening windows of each method per weekday, with slot length and orders per slot. */
export function SlotRules() {
  const { api, t, config } = useAdmin();
  const cx = useClasses();
  const load = useLoad(() => api.get<SlotRulesPayload>('admin/slot-rules'), 'slot-rules');
  const [method, setMethod] = useState<MethodId>('delivery');
  const [draft, setDraft] = useState<Draft | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [message, setMessage] = useState('');
  const [conflict, setConflict] = useState(false);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState('');

  if (load.error) return <LoadError message={load.error} onRetry={load.reload} />;
  if (!load.data) return <Loading />;
  const data = load.data;
  const days = weekdays(config.locale, config.weekStart);
  const rules = data.rules.filter((r) => r.method === method);

  const open = (rule: SlotRule | null) => {
    setErrors({});
    setMessage('');
    setConflict(false);
    setDraft(
      rule
        ? {
            id: rule.id,
            version: rule.version,
            weekdays: [rule.weekday],
            opens: rule.opens,
            closes: rule.closes,
            slot_minutes: String(rule.slot_minutes),
            capacity: String(rule.capacity),
            active: rule.active,
          }
        : {
            id: 0,
            version: 0,
            weekdays: [],
            opens: '09:00',
            closes: '17:00',
            slot_minutes: String(data.defaults.slot_minutes),
            capacity: String(data.defaults.capacity),
            active: true,
          },
    );
  };

  const fail = (e: unknown) => {
    setConflict(e instanceof ApiError && e.isConflict);
    setErrors(e instanceof ApiError ? e.fields : {});
    setMessage(errorText(e, t));
  };

  const save = async () => {
    if (!draft) return;
    if (draft.weekdays.length === 0) {
      setErrors({ weekday: 'required' });
      setMessage(t('pickDays'));
      return;
    }
    setBusy(true);
    const body = {
      method,
      opens: draft.opens,
      closes: draft.closes,
      slot_minutes: Number(draft.slot_minutes),
      capacity: Number(draft.capacity),
      active: draft.active,
    };
    try {
      if (draft.id) {
        await api.send('PUT', `admin/slot-rules/${draft.id}`, { ...body, weekday: draft.weekdays[0], version: draft.version });
      } else {
        for (const weekday of draft.weekdays) {
          await api.send('POST', 'admin/slot-rules', { ...body, weekday });
        }
      }
      setDraft(null);
      setNotice(t('windowSaved'));
      load.reload();
    } catch (e) {
      fail(e);
      if (!draft.id) load.reload();
    } finally {
      setBusy(false);
    }
  };

  const remove = async (rule: SlotRule) => {
    if (!window.confirm(t('confirmDeleteWindow'))) return;
    try {
      await api.send('DELETE', `admin/slot-rules/${rule.id}`, { version: rule.version });
      setNotice(t('windowDeleted'));
    } catch (e) {
      setNotice(errorText(e, t));
    }
    load.reload();
  };

  return (
    <div className={cx('admin__stack')}>
      <p className={cx('admin__muted')}>{t('rulesIntro', data.timezone)}</p>
      <div className={cx('admin__toolbar')}>
        <SegmentedControl
          label={t('method')}
          items={[
            { id: 'delivery', label: t('delivery') },
            { id: 'pickup', label: t('pickup') },
          ]}
          value={method}
          onChange={(v) => setMethod(v as MethodId)}
        />
        <Button onClick={() => open(null)}>{t('addWindow')}</Button>
      </div>
      {notice && <Alert tone="info" title={notice} />}
      {rules.length === 0 ? (
        <Alert tone="warn" title={t('noWindows')} description={t('noWindowsHint')} />
      ) : (
        <table className={cx('admin__table')}>
          <thead>
            <tr>
              <th scope="col">{t('day')}</th>
              <th scope="col">{t('hours')}</th>
              <th scope="col">{t('slotLength')}</th>
              <th scope="col">{t('ordersPerSlot')}</th>
              <th scope="col">{t('slots')}</th>
              <th scope="col">{t('actions')}</th>
            </tr>
          </thead>
          <tbody>
            {days.flatMap((day) =>
              rules
                .filter((r) => r.weekday === day.id)
                .map((r) => (
                  <tr key={r.id}>
                    <th scope="row">{day.label}</th>
                    <td>
                      {r.opens}–{r.closes} {!r.active && <span className={cx('admin__muted')}>({t('off')})</span>}
                    </td>
                    <td>{t('minutes', r.slot_minutes)}</td>
                    <td>{r.capacity}</td>
                    <td>{r.slots}</td>
                    <td>
                      <span className={cx('admin__actions')}>
                        <Button variant="secondary" size="sm" onClick={() => open(r)}>
                          {t('edit')}
                        </Button>
                        <Button variant="ghost" size="sm" onClick={() => void remove(r)}>
                          {t('delete')}
                        </Button>
                      </span>
                    </td>
                  </tr>
                )),
            )}
          </tbody>
        </table>
      )}
      {draft && (
        <Panel title={draft.id ? t('editWindow') : t('addWindow')} onClose={() => setDraft(null)}>
          <form
            className={cx('admin__form')}
            onSubmit={(e) => {
              e.preventDefault();
              void save();
            }}
          >
            <SaveError message={message} conflict={conflict} onReload={() => { setDraft(null); load.reload(); }} />
            <fieldset className={cx('admin__fieldset')}>
              <legend>{draft.id ? t('day') : t('days')}</legend>
              <div className={cx('admin__chips')}>
                {days.map((day) => (
                  <Check
                    key={day.id}
                    label={day.label}
                    checked={draft.weekdays.includes(day.id)}
                    onChange={(on) =>
                      setDraft({
                        ...draft,
                        weekdays: draft.id ? [day.id] : on ? [...draft.weekdays, day.id] : draft.weekdays.filter((d) => d !== day.id),
                      })
                    }
                  />
                ))}
              </div>
            </fieldset>
            <TextInput label={t('opens')} type="time" value={draft.opens} onChange={(v) => setDraft({ ...draft, opens: v })} error={fieldError(errors, 'opens', t)} required />
            <TextInput label={t('closes')} type="time" value={draft.closes} onChange={(v) => setDraft({ ...draft, closes: v })} error={fieldError(errors, 'closes', t)} required />
            <TextInput
              label={t('slotLengthMinutes')}
              type="number"
              min={15}
              max={480}
              step={5}
              value={draft.slot_minutes}
              onChange={(v) => setDraft({ ...draft, slot_minutes: v })}
              error={fieldError(errors, 'slot_minutes', t)}
            />
            <TextInput
              label={t('ordersPerSlot')}
              type="number"
              min={1}
              max={1000}
              value={draft.capacity}
              onChange={(v) => setDraft({ ...draft, capacity: v })}
              hint={draft.id ? t('capacityHint') : undefined}
              error={fieldError(errors, 'capacity', t)}
            />
            <Check label={t('windowOn')} checked={draft.active} onChange={(on) => setDraft({ ...draft, active: on })} />
            <div className={cx('admin__actions')}>
              <Button type="submit" disabled={busy}>
                {t('saveWindow')}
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
