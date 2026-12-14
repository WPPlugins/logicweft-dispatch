import { Alert, Button, Chip, useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useMemo, useRef, useState } from 'react';
import { clock, dayLabel, secondsUntil } from './format';
import { __, sprintf } from './i18n';
import type { Day, Hold, Method, SlotCard } from './types';

export interface PickerProps {
  method: Method;
  /** null while loading. */
  days: Day[] | null;
  error: string | null;
  selected: string | null;
  hold: Hold | null;
  busy: boolean;
  needsPoint: boolean;
  hasPoint: boolean;
  locale: string;
  onSelect: (ref: string) => void;
  onUsePoint?: () => void;
  /** Announced in a polite live region, e.g. the time pre-selected for the customer; the region exists when set (null included). */
  notice?: string | null;
  /** Clock for tests. */
  now?: () => number;
}

const COUNTDOWN_FROM = 5 * 60;

function bookable(slot: SlotCard): boolean {
  return slot.availability === 'open' || slot.availability === 'few';
}

/** The method, a date strip, then the times of that day; full ones visibly unavailable, never hidden. */
export function Picker(props: PickerProps) {
  const { method, days, error, selected, hold, busy, needsPoint, hasPoint, locale, onSelect, onUsePoint, notice } = props;
  const now = props.now ?? Date.now;
  const cx = useClasses();
  const initialDay = useMemo(() => {
    if (!days || days.length === 0) return null;
    const withSelected = selected ? days.find((d) => d.slots.some((s) => s.ref === selected)) : undefined;
    return (withSelected ?? days.find((d) => d.slots.some(bookable)) ?? days[0])?.date ?? null;
  }, [days, selected]);
  const [day, setDay] = useState<string | null>(initialDay);
  useEffect(() => {
    if (!days?.some((d) => d.date === day)) setDay(initialDay);
  }, [days, day, initialDay]);
  // A time selected from outside (pre-selected for the customer): show its day.
  const shown = useRef(selected);
  useEffect(() => {
    if (shown.current === selected) return;
    shown.current = selected;
    const withSelected = selected ? days?.find((d) => d.slots.some((s) => s.ref === selected)) : undefined;
    if (withSelected) setDay(withSelected.date);
  }, [selected, days]);

  const [, tick] = useState(0);
  const left = hold && hold.ref === selected ? secondsUntil(hold.expires_at, now()) : null;
  useEffect(() => {
    if (left === null || left > COUNTDOWN_FROM + 1 || left < -1) return undefined;
    const timer = window.setInterval(() => tick((n) => n + 1), 1000);
    return () => window.clearInterval(timer);
  }, [left]);

  const title = method === 'pickup' ? __('Pickup time', 'logicweft-dispatch') : __('Delivery time', 'logicweft-dispatch');
  const current = days?.find((d) => d.date === day) ?? null;

  return (
    <div className={`${cx('app')} lwdispatch-picker`} role="group" aria-labelledby="lwdispatch-picker-title">
      <h3 id="lwdispatch-picker-title" className={cx('heading')}>
        {title}
      </h3>

      {needsPoint && method === 'delivery' && !hasPoint && (
        <Alert
          tone="info"
          title={__('We deliver within a set distance of the store.', 'logicweft-dispatch')}
          description={__('Share your location so we can check that we deliver to you. It is only used for this check.', 'logicweft-dispatch')}
          actions={
            onUsePoint ? (
              <Button variant="secondary" onClick={onUsePoint} disabled={busy}>
                {__('Use my location', 'logicweft-dispatch')}
              </Button>
            ) : undefined
          }
        />
      )}

      {error && <Alert tone="danger" title={error} />}

      {notice !== undefined && (
        <div className="lwdispatch-picker__notice" role="status" aria-live="polite">
          {notice && <p className={cx('caption')}>{notice}</p>}
        </div>
      )}

      {days === null && <p className={cx('caption')}>{__('Loading times…', 'logicweft-dispatch')}</p>}

      {days !== null && days.length === 0 && (
        <p className={cx('caption')}>{__('No times are available right now. Please try again later or choose another method.', 'logicweft-dispatch')}</p>
      )}

      {days !== null && days.length > 0 && (
        <>
          <div className={`${cx('chip-row')} lwdispatch-picker__days`} role="group" aria-label={__('Day', 'logicweft-dispatch')}>
            {days.map((d) => (
              <Chip key={d.date} selected={d.date === day} onClick={() => setDay(d.date)} count={d.slots.filter(bookable).length}>
                {dayLabel(d.date, locale)}
              </Chip>
            ))}
          </div>
          <ul className="lwdispatch-picker__slots" aria-label={__('Times', 'logicweft-dispatch')}>
            {current?.slots.length === 0 && <li className={cx('caption')}>{__('No times on this day.', 'logicweft-dispatch')}</li>}
            {current?.slots.map((slot) => {
              const open = bookable(slot);
              const isSelected = slot.ref === selected;
              let note = '';
              if (slot.availability === 'full') note = __('Full', 'logicweft-dispatch');
              else if (!open) note = __('Unavailable', 'logicweft-dispatch');
              // translators: %d: places left in the slot.
              else if (slot.availability === 'few') note = sprintf(__('%d left', 'logicweft-dispatch'), slot.left);
              return (
                <li key={slot.ref}>
                  <button
                    type="button"
                    className={`lwdispatch-picker__slot${isSelected ? ' is-selected' : ''}${open ? '' : ' is-unavailable'}`}
                    aria-pressed={isSelected}
                    disabled={!open || busy}
                    onClick={() => onSelect(slot.ref)}
                  >
                    <span className="lwdispatch-picker__time">{slot.label}</span>
                    {note && <span className="lwdispatch-picker__note">{note}</span>}
                  </button>
                </li>
              );
            })}
          </ul>
        </>
      )}

      {left !== null && left <= COUNTDOWN_FROM && (
        <p className={`${cx('caption')} lwdispatch-picker__hold`} role="status">
          {left > 0
            ? // translators: %s: time left on the hold, e.g. 14:32.
              sprintf(__('We are holding this time for you for %s.', 'logicweft-dispatch'), clock(left))
            : __('Your hold on this time has ended. Choose the time again to keep it.', 'logicweft-dispatch')}
        </p>
      )}
    </div>
  );
}
