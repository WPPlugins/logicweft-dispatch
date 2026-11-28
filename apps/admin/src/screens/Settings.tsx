import { Alert, Button, Field, SegmentedControl, useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useState } from 'react';
import { ApiError } from '../api';
import { Check, LoadError, Loading, SaveError } from '../common';
import { errorText, useAdmin, useLoad } from '../context';
import type { SettingField, SettingsPayload } from '../types';

/** Settings: every tab and field comes from the schema (Settings::fields(), add-ons' included); nothing is hard-coded. */
export function Settings() {
  const { api, t, config } = useAdmin();
  const cx = useClasses();
  const load = useLoad(() => api.get<SettingsPayload>('admin/settings'), 'settings');
  const [tab, setTab] = useState('');
  const [values, setValues] = useState<Record<string, unknown>>({});
  const [saved, setSaved] = useState<Record<string, unknown>>({});
  const [version, setVersion] = useState('');
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  const [message, setMessage] = useState('');
  const [conflict, setConflict] = useState(false);

  useEffect(() => {
    if (load.data) {
      setValues(load.data.values);
      setSaved(load.data.values);
      setVersion(load.data.version);
      setTab((current) => current || load.data?.tabs[0]?.id || '');
    }
  }, [load.data]);

  if (load.error) return <LoadError message={load.error} onRetry={load.reload} />;
  if (!load.data) return <Loading />;

  const inTab = load.data.fields.filter((f) => f.tab === tab);
  const fields = inTab.filter((f) => f.screen !== 'area');
  const areaHere = inTab.some((f) => f.screen === 'area');
  const changed = Object.keys(values).filter((k) => JSON.stringify(values[k]) !== JSON.stringify(saved[k]));

  const save = async () => {
    setBusy(true);
    setDone(false);
    setMessage('');
    try {
      const payload: Record<string, unknown> = {};
      changed.forEach((k) => {
        payload[k] = values[k];
      });
      const res = await api.send<SettingsPayload>('PUT', 'admin/settings', { values: payload, version });
      setValues(res.values);
      setSaved(res.values);
      setVersion(res.version);
      setDone(true);
    } catch (e) {
      setConflict(e instanceof ApiError && e.isConflict);
      setMessage(errorText(e, t));
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className={cx('admin__stack')}>
      <SegmentedControl label={t('settingsTabs')} items={load.data.tabs} value={tab} onChange={setTab} />
      {done && <Alert tone="info" title={t('settingsSaved')} />}
      <SaveError message={message} conflict={conflict} onReload={() => { setMessage(''); load.reload(); }} />
      <form
        className={cx('admin__form', 'admin__form--wide')}
        onSubmit={(e) => {
          e.preventDefault();
          void save();
        }}
      >
        {areaHere && (
          <p className={cx('admin__muted')}>
            {t('areaElsewhere')} <a href={config.links.area}>{t('editArea')}</a>
          </p>
        )}
        {fields.length === 0 && !areaHere && <p className={cx('admin__muted')}>{t('noSettings')}</p>}
        {fields.map((f) => (
          <SettingInput key={f.key} field={f} value={values[f.key]} onChange={(v) => setValues((all) => ({ ...all, [f.key]: v }))} />
        ))}
        <div className={cx('admin__actions')}>
          <Button type="submit" disabled={busy || changed.length === 0}>
            {t('saveSettings')}
          </Button>
          {changed.length > 0 && <span className={cx('admin__muted')}>{t('unsaved', changed.length)}</span>}
        </div>
      </form>
    </div>
  );
}

export function SettingInput({ field, value, onChange }: { field: SettingField; value: unknown; onChange: (v: unknown) => void }) {
  const cx = useClasses();
  const hint = field.help || undefined;
  switch (field.type) {
    case 'bool':
      return <Check label={field.label} checked={value === true} onChange={onChange} hint={hint} />;
    case 'int':
      return (
        <Field label={field.label} hint={hint}>
          <input
            className={cx('input')}
            type="number"
            min={field.min}
            max={field.max}
            value={typeof value === 'number' ? value : String(value ?? '')}
            onChange={(e) => onChange(e.target.value === '' ? '' : Number(e.target.value))}
          />
        </Field>
      );
    case 'decimal':
      return (
        <Field label={field.label} hint={hint}>
          <input className={cx('input')} type="text" inputMode="decimal" value={String(value ?? '')} onChange={(e) => onChange(e.target.value)} />
        </Field>
      );
    case 'time':
      return (
        <Field label={field.label} hint={hint}>
          <input className={cx('input')} type="time" value={String(value ?? '')} onChange={(e) => onChange(e.target.value)} />
        </Field>
      );
    case 'choice':
      return (
        <Field label={field.label} hint={hint}>
          <select className={cx('input')} value={String(value ?? '')} onChange={(e) => onChange(e.target.value)}>
            {(field.choices ?? []).map((c) => (
              <option key={c.value} value={c.value}>
                {c.label}
              </option>
            ))}
          </select>
        </Field>
      );
    case 'multi': {
      const picked = Array.isArray(value) ? (value as string[]) : [];
      return (
        <fieldset className={cx('admin__fieldset')}>
          <legend>{field.label}</legend>
          {hint && <p className={cx('admin__muted')}>{hint}</p>}
          {(field.choices ?? []).map((c) => (
            <Check
              key={c.value}
              label={c.label}
              checked={picked.includes(c.value)}
              onChange={(on) => onChange(on ? [...picked, c.value] : picked.filter((p) => p !== c.value))}
            />
          ))}
        </fieldset>
      );
    }
    case 'lines':
      return (
        <Field label={field.label} hint={hint}>
          <textarea
            className={cx('input')}
            rows={4}
            value={Array.isArray(value) ? value.join('\n') : ''}
            onChange={(e) => onChange(e.target.value.split('\n'))}
          />
        </Field>
      );
    case 'textarea':
      return (
        <Field label={field.label} hint={hint}>
          <textarea className={cx('input')} rows={4} value={String(value ?? '')} onChange={(e) => onChange(e.target.value)} />
        </Field>
      );
    default:
      return (
        <Field label={field.label} hint={hint}>
          <input className={cx('input')} type="text" value={String(value ?? '')} onChange={(e) => onChange(e.target.value)} />
        </Field>
      );
  }
}
