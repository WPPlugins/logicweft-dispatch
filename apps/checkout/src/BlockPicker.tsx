import { UiPrefix } from '@logicweft/wc-ops-core-ui/components';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ApiError, currentPoint, postHold } from './api';
import { config, methodOfRate, ownMethodOfRate } from './config';
import { __ } from './i18n';
import { Picker } from './Picker';
import { usePreselect } from './preselect';
import type { CartExtension, Hold } from './types';
import { useSlots } from './useSlots';
import { globals, type CartData, type ValidationError } from './wc';

const VALIDATION_ID = 'lwdispatch-slot';

interface Props {
  checkoutExtensionData?: { setExtensionData: (namespace: string, key: string, value: unknown) => void };
}

function message(e: unknown): string {
  return e instanceof Error && e.message ? e.message : __('That did not work. Please try again.', 'logicweft-dispatch');
}

/** The block checkout's picker: cart data from the Store API, choices through `cart/extensions` (namespace lwdispatch). */
export function BlockPicker({ checkoutExtensionData }: Props) {
  const g = globals();
  const data = g.wp?.data;
  const keys = g.wc?.wcBlocksData;
  const cfg = config();
  const cart = data && keys ? data.useSelect((select) => select(keys.CART_STORE_KEY).getCartData?.() as CartData, []) : undefined;
  const invalid = data && keys ? data.useSelect((select) => select(keys.VALIDATION_STORE_KEY).getValidationError?.(VALIDATION_ID) as ValidationError | undefined, []) : undefined;
  const ext = cart?.extensions?.[cfg.namespace] as CartExtension | undefined;
  const rate = cart?.shippingRates?.[0]?.shipping_rates?.find((r) => r.selected);
  const rateId = rate?.rate_id ?? rate?.method_id;
  const method = methodOfRate(rateId, ext?.rates);
  // Another method's rate decides its own area: no "Use my location" for it.
  const own = ownMethodOfRate(rateId) !== null;
  const active = method !== null && !!ext && !ext.skip && ext.methods.includes(method);
  const [chosen, setChosen] = useState<{ ref: string; hold: Hold | null } | null>(null);
  const current = chosen?.ref ?? ext?.slot ?? null;
  const selected = active && current?.startsWith(`${method}:`) ? current : null;
  const { days, hold, error: loadError, reload, refresh } = useSlots(active ? method : null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  // WooCommerce passes a new object on every render: keep the latest without making it an effect dependency.
  const extension = useRef(checkoutExtensionData);
  extension.current = checkoutExtensionData;
  const sent = useRef<string | null>(null);

  // The normal selection path, for a tap and for the pre-selection alike.
  const take = useCallback(async (ref: string) => {
    const response = await postHold({ ref });
    setChosen({ ref, hold: response.hold });
    sent.current = ref;
    extension.current?.setExtensionData(cfg.namespace, 'slot', ref);
  }, [cfg.namespace]);
  const preselect = usePreselect({
    enabled: cfg.preselect,
    method: active ? method : null,
    days,
    cartRef: current,
    selected,
    held: hold?.ref ?? null,
    locale: cfg.locale,
    take,
    reload,
  });

  // A basket change can make a time unbookable (a limit per slot through the slot filters): check the times again.
  const basket = (cart?.items ?? []).map((item) => `${item.key}:${item.quantity}`).join(',');
  const lastBasket = useRef(basket);
  useEffect(() => {
    if (lastBasket.current === basket) return;
    lastBasket.current = basket;
    if (cfg.preselect && active) refresh();
  }, [basket, cfg.preselect, active, refresh]);

  useEffect(() => {
    if (!data || !keys) return;
    const validation = data.dispatch(keys.VALIDATION_STORE_KEY);
    if (active && cfg.requireSlot && !selected) {
      validation.setValidationErrors?.({
        [VALIDATION_ID]: {
          message: method === 'pickup' ? __('Choose a pickup time.', 'logicweft-dispatch') : __('Choose a delivery time.', 'logicweft-dispatch'),
          hidden: true,
        },
      });
    } else {
      validation.clearValidationError?.(VALIDATION_ID);
    }
  }, [active, selected, method, cfg.requireSlot, data, keys]);

  useEffect(() => {
    if (selected && sent.current !== selected) {
      sent.current = selected;
      extension.current?.setExtensionData(cfg.namespace, 'slot', selected);
    }
  }, [selected, cfg.namespace]);

  if (!active || !method) return null;

  const update = (payload: Record<string, unknown>) => {
    const call = g.wc?.blocksCheckout?.extensionCartUpdate;
    if (!call) return Promise.resolve();
    return call({ namespace: cfg.namespace, data: payload });
  };

  // The choice goes to `POST public/hold` (same cart session), not `cart/extensions`: a cart update would answer
  // with the saved address and overwrite what the customer is still typing. The slot also travels with checkout.
  const onSelect = (ref: string) => {
    preselect.picked(ref);
    setBusy(true);
    setError(null);
    take(ref)
      .then(() => preselect.kept(ref))
      .catch((e: unknown) => setError(e instanceof ApiError ? e.message : message(e)))
      .finally(() => {
        setBusy(false);
        reload();
      });
  };

  const onUsePoint = () => {
    setBusy(true);
    setError(null);
    currentPoint()
      .then((point) => update({ action: 'point', point }))
      .catch(() => setError(__('Your location could not be read. Allow location access, or choose pickup.', 'logicweft-dispatch')))
      .finally(() => setBusy(false));
  };

  return (
    <UiPrefix value="lwdispatch">
      <div className="wc-block-components-checkout-step lwdispatch-block-picker">
        <Picker
          method={method}
          days={days}
          error={error ?? preselect.error ?? loadError ?? (invalid && !invalid.hidden ? invalid.message : null)}
          selected={selected}
          hold={chosen?.ref === selected ? chosen.hold : (ext.hold ?? hold)}
          busy={busy || preselect.busy}
          notice={cfg.preselect ? preselect.notice : undefined}
          needsPoint={own && ext.needs_point}
          hasPoint={ext.has_point}
          locale={cfg.locale}
          onSelect={onSelect}
          onUsePoint={onUsePoint}
        />
      </div>
    </UiPrefix>
  );
}
