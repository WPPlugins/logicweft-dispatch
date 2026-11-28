import { Alert, Button, Field, SegmentedControl, useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useState } from 'react';
import { ApiError } from '../api';
import { fieldError, LoadError, Loading, SaveError, TextInput } from '../common';
import { errorText, useAdmin, useLoad } from '../context';
import type { AreaPayload } from '../types';

/** The postcode lines the server refused (`postcodes.3` → the fourth non-empty line). */
export function badPostcodes(errors: Record<string, string>, lines: string[]): string[] {
  const entries = lines.map((l) => l.trim()).filter((l) => l !== '');
  return Object.keys(errors)
    .filter((k) => k.startsWith('postcodes.'))
    .map((k) => entries[Number(k.slice(10))] ?? '')
    .filter((l) => l !== '');
}

/** Delivery area: a postcode list or a distance from the store, the delivery fee and the minimum order. */
export function Area() {
  const { api, t } = useAdmin();
  const cx = useClasses();
  const load = useLoad(() => api.get<AreaPayload>('admin/area'), 'area');
  const [area, setArea] = useState<AreaPayload | null>(null);
  const [postcodes, setPostcodes] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [message, setMessage] = useState('');
  const [conflict, setConflict] = useState(false);
  const [busy, setBusy] = useState(false);
  const [saved, setSaved] = useState(false);
  const [locating, setLocating] = useState('');

  useEffect(() => {
    if (load.data) {
      setArea(load.data);
      setPostcodes(load.data.postcodes.join('\n'));
    }
  }, [load.data]);

  if (load.error) return <LoadError message={load.error} onRetry={load.reload} />;
  if (!area) return <Loading />;

  const lines = postcodes.split('\n');
  const money = (label: string) => (area.currency.symbol ? `${label} (${area.currency.symbol})` : label);

  const save = async () => {
    setBusy(true);
    setSaved(false);
    try {
      const res = await api.send<AreaPayload>('PUT', 'admin/area', {
        type: area.type,
        postcodes: lines.map((l) => l.trim()).filter((l) => l !== ''),
        radius_km: area.radius_km,
        store_point: area.store_point,
        fee: area.fee,
        min_order: area.min_order,
        version: area.version,
      });
      setArea(res);
      setPostcodes(res.postcodes.join('\n'));
      setErrors({});
      setMessage('');
      setSaved(true);
    } catch (e) {
      setConflict(e instanceof ApiError && e.isConflict);
      setErrors(e instanceof ApiError ? e.fields : {});
      setMessage(errorText(e, t));
    } finally {
      setBusy(false);
    }
  };

  const locate = () => {
    if (!('geolocation' in navigator)) {
      setLocating(t('locationUnavailable'));
      return;
    }
    setLocating(t('locating'));
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        setArea({ ...area, store_point: `${pos.coords.latitude.toFixed(6)},${pos.coords.longitude.toFixed(6)}` });
        setLocating('');
      },
      () => setLocating(t('locationUnavailable')),
      { enableHighAccuracy: true, timeout: 15000 },
    );
  };

  const bad = badPostcodes(errors, lines);

  return (
    <form
      className={cx('admin__form', 'admin__form--wide')}
      onSubmit={(e) => {
        e.preventDefault();
        void save();
      }}
    >
      <p className={cx('admin__muted')}>{t('areaIntro')}</p>
      {saved && <Alert tone="info" title={t('areaSaved')} />}
      <SaveError message={message} conflict={conflict} onReload={() => { setErrors({}); setMessage(''); load.reload(); }} />
      <SegmentedControl
        label={t('areaType')}
        items={[
          { id: 'postcode', label: t('postcodeList') },
          { id: 'radius', label: t('distanceFromStore') },
        ]}
        value={area.type}
        onChange={(v) => setArea({ ...area, type: v === 'radius' ? 'radius' : 'postcode' })}
      />
      {area.type === 'postcode' ? (
        <Field label={t('postcodes')} hint={bad.length > 0 ? t('badPostcodes', bad.join(', ')) : t('postcodesHint')}>
          <textarea
            className={cx('input')}
            rows={8}
            value={postcodes}
            aria-invalid={bad.length > 0 ? true : undefined}
            onChange={(e) => setPostcodes(e.target.value)}
          />
        </Field>
      ) : (
        <>
          <TextInput
            label={t('radiusKm')}
            inputMode="decimal"
            value={area.radius_km}
            onChange={(v) => setArea({ ...area, radius_km: v })}
            error={fieldError(errors, 'radius_km', t)}
          />
          <TextInput
            label={t('storeLocation')}
            value={area.store_point}
            onChange={(v) => setArea({ ...area, store_point: v })}
            hint={locating || t('storeLocationHint')}
            error={fieldError(errors, 'store_point', t)}
          />
          <div className={cx('admin__actions')}>
            <Button variant="secondary" size="sm" onClick={locate}>
              {t('useMyLocation')}
            </Button>
          </div>
          <p className={cx('admin__muted')}>{t('radiusCustomerHint')}</p>
        </>
      )}
      <TextInput label={money(t('deliveryFee'))} inputMode="decimal" value={area.fee} onChange={(v) => setArea({ ...area, fee: v })} error={fieldError(errors, 'fee', t)} />
      <TextInput
        label={money(t('minimumOrder'))}
        inputMode="decimal"
        value={area.min_order}
        onChange={(v) => setArea({ ...area, min_order: v })}
        hint={t('minimumOrderHint')}
        error={fieldError(errors, 'min_order', t)}
      />
      <div className={cx('admin__actions')}>
        <Button type="submit" disabled={busy}>
          {t('saveArea')}
        </Button>
      </div>
    </form>
  );
}
