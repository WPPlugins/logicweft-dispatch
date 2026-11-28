import { useCallback, useEffect, useRef, useState } from 'react';
import { ApiError, fetchSlots } from './api';
import { __ } from './i18n';
import type { Day, Hold, Method } from './types';

export interface SlotsState {
  days: Day[] | null;
  hold: Hold | null;
  error: string | null;
  reload: () => void;
}

/** Loads `GET public/slots` for a method (again when it changes or reload() is called). */
export function useSlots(method: Method | null, fetcher: typeof fetchSlots = fetchSlots): SlotsState {
  const [days, setDays] = useState<Day[] | null>(null);
  const [hold, setHold] = useState<Hold | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [version, setVersion] = useState(0);
  const latest = useRef(0);

  useEffect(() => {
    if (!method) return;
    const call = ++latest.current;
    setDays(null);
    fetcher(method)
      .then((response) => {
        if (call !== latest.current) return;
        setDays(response.days);
        setHold(response.hold);
        setError(null);
      })
      .catch((e: unknown) => {
        if (call !== latest.current) return;
        setDays([]);
        setError(e instanceof ApiError ? e.message : __('Times could not be loaded. Check your connection and try again.', 'logicweft-dispatch'));
      });
  }, [method, version, fetcher]);

  const reload = useCallback(() => setVersion((v) => v + 1), []);
  return { days, hold, error, reload };
}
