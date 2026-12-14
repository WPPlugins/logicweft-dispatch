import { UiPrefix } from '@logicweft/wc-ops-core-ui/components';
import { useCallback, useEffect, useState } from 'react';
import { ApiError, currentPoint, postHold } from './api';
import { config, mappedRates, methodOfRate, ownMethodOfRate } from './config';
import { __ } from './i18n';
import { Picker } from './Picker';
import { recall, usePreselect } from './preselect';
import type { Hold, Method } from './types';
import { useSlots } from './useSlots';
import { globals } from './wc';

/** The shipping rate the classic checkout form has chosen. */
export function chosenRate(root: ParentNode = document): string | null {
  const checked = root.querySelector<HTMLInputElement>('input[name^="shipping_method"]:checked');
  if (checked) return checked.value;
  const single = root.querySelector<HTMLInputElement>('input[name^="shipping_method"][type="hidden"]');
  if (single) return single.value;
  const select = root.querySelector<HTMLSelectElement>('select[name^="shipping_method"]');
  return select ? select.value : null;
}

/** The classic checkout's picker: choices through `POST public/hold`, the reference in the hidden field. */
export function ClassicPicker({ field }: { field: HTMLInputElement | null }) {
  const cfg = config();
  const [method, setMethod] = useState<Method | null>(() => methodOfRate(chosenRate(), mappedRates()));
  const [own, setOwn] = useState(() => ownMethodOfRate(chosenRate()) !== null);
  const [selected, setSelected] = useState<string | null>(field?.value || null);
  const [hold, setHold] = useState<Hold | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [hasPoint, setHasPoint] = useState(false);
  const slots = useSlots(method);
  const current = method && selected?.startsWith(`${method}:`) ? selected : null;

  // The normal selection path, for a tap and for the pre-selection alike.
  const take = useCallback(
    async (ref: string) => {
      const response = await postHold({ ref });
      setSelected(ref);
      setHold(response.hold);
      if (field) field.value = ref;
    },
    [field],
  );
  const preselect = usePreselect({
    enabled: cfg.preselect,
    method,
    days: slots.days,
    cartRef: selected,
    selected: current,
    held: slots.hold?.ref ?? null,
    locale: cfg.locale,
    take,
    reload: slots.reload,
  });
  const recheck = slots.refresh;

  useEffect(() => {
    const refresh = () => {
      const rate = chosenRate();
      setMethod(methodOfRate(rate, mappedRates()));
      setOwn(ownMethodOfRate(rate) !== null);
    };
    const updated = () => {
      refresh();
      // The order review was refreshed (basket, coupon): the pre-selected time may no longer fit the basket.
      const auto = recall().auto;
      if (config().preselect && auto && auto === field?.value) recheck();
    };
    const $ = globals().jQuery;
    $?.(document.body).on('updated_checkout', updated);
    document.addEventListener('change', refresh);
    return () => {
      $?.(document.body).off?.('updated_checkout', updated);
      document.removeEventListener('change', refresh);
    };
  }, [field, recheck]);

  useEffect(() => {
    if (slots.hold) setHold(slots.hold);
  }, [slots.hold]);

  if (!method) return null;

  const onSelect = (ref: string) => {
    preselect.picked(ref);
    setBusy(true);
    setError(null);
    take(ref)
      .then(() => preselect.kept(ref))
      .catch((e: unknown) => setError(e instanceof ApiError ? e.message : __('That did not work. Please try again.', 'logicweft-dispatch')))
      .finally(() => {
        setBusy(false);
        slots.reload();
      });
  };

  const onUsePoint = () => {
    setBusy(true);
    setError(null);
    currentPoint()
      .then((point) => postHold({ point }))
      .then(() => {
        setHasPoint(true);
        globals().jQuery?.(document.body).trigger('update_checkout');
      })
      .catch(() => setError(__('Your location could not be read. Allow location access, or choose pickup.', 'logicweft-dispatch')))
      .finally(() => setBusy(false));
  };

  return (
    <UiPrefix value="lwdispatch">
      <Picker
        method={method}
        days={slots.days}
        error={error ?? preselect.error ?? slots.error}
        selected={current}
        hold={hold}
        busy={busy || preselect.busy}
        notice={cfg.preselect ? preselect.notice : undefined}
        needsPoint={own && cfg.needsPoint}
        hasPoint={hasPoint}
        locale={cfg.locale}
        onSelect={onSelect}
        onUsePoint={onUsePoint}
      />
    </UiPrefix>
  );
}
