/**
 * The Operator App's module registry on `window.LwdispatchOps` (docs/hooks.md "Operator App"). The shell prints a
 * small classic script (LogicWeft\Dispatch\Operator\Registry::bootstrap) that defines the five register functions as
 * queues before any module bundle runs; installRegistry() drains those queues when the app starts and swaps in live
 * functions, so a bundle that registers later still shows. A bad registration is skipped with a console warning: a
 * faulty add-on cannot take the shell down. With nothing registered the app is complete.
 */
import type { ComponentType } from 'react';
import type { OrderCard, OrderDetail } from './types';

export interface RouteProps {
  /** Opens another app route, e.g. `go('/order/41')`. */
  go: (path: string) => void;
}

export interface OpsRoute {
  id: string;
  /** `/example`; shown under More, opened at `/{app}/x/example`. */
  path: string;
  title: string;
  capability: string;
  component: ComponentType<RouteProps>;
}

export interface OrderActionContext {
  /** Reloads the order after the action changed something. */
  reload: () => void;
}

export interface OrderAction {
  id: string;
  label: string;
  capability?: string;
  /** Only orders it applies to; every order by default. */
  visible?: (order: OrderDetail) => boolean;
  /** May return `{ message }`, shown as the confirmation. */
  run: (order: OrderDetail, context: OrderActionContext) => void | { message?: string } | Promise<void | { message?: string }>;
}

export interface OrderPanelProps<Data = unknown> {
  order: OrderDetail;
  panel: { id: string; title: string; data: Data };
}

export interface OrderPanel {
  /** Same id as a panel from `lwdispatch_order_panels`; that panel's data is passed in. */
  id: string;
  component: ComponentType<OrderPanelProps>;
}

export interface TodayCard {
  id: string;
  capability?: string;
  component: ComponentType<{ date: string }>;
}

/** A step the driver completes before "Delivered"; the server's `lwdispatch_delivery_completing` filter enforces it. */
export interface DeliveryStepProps {
  order: OrderCard;
  /** Values merged into the delivered request. */
  setInput: (values: Record<string, unknown>) => void;
}

export interface DeliveryStep {
  id: string;
  capability?: string;
  visible?: (order: OrderCard) => boolean;
  component: ComponentType<DeliveryStepProps>;
}

interface Queues {
  routes: unknown[];
  orderActions: unknown[];
  orderPanels: unknown[];
  todayCards: unknown[];
  deliverySteps: unknown[];
}

export interface OpsGlobal {
  apiVersion?: string;
  __queue?: Queues;
  registerRoute: (route: OpsRoute) => void;
  registerOrderAction: (action: OrderAction) => void;
  registerOrderPanel: (panel: OrderPanel) => void;
  registerTodayCard: (card: TodayCard) => void;
  registerDeliveryStep: (step: DeliveryStep) => void;
  [extra: string]: unknown;
}

export interface Registry {
  routes(): OpsRoute[];
  orderActions(): OrderAction[];
  orderPanels(): OrderPanel[];
  todayCards(): TodayCard[];
  deliverySteps(): DeliveryStep[];
  subscribe(listener: () => void): () => void;
  version(): number;
}

const ID = /^[a-z][a-z0-9_-]{0,63}$/;
const PATH = /^\/[a-z0-9][a-z0-9/-]*$/;
const CAP = /^[a-z][a-z0-9_]*$/;

const isObject = (value: unknown): value is Record<string, unknown> => typeof value === 'object' && value !== null;
const isComponent = (value: unknown): boolean => typeof value === 'function' || (isObject(value) && '$$typeof' in value);
const optionalCap = (value: Record<string, unknown>): boolean =>
  value.capability === undefined || (typeof value.capability === 'string' && CAP.test(value.capability));
const optionalFn = (value: unknown): boolean => value === undefined || typeof value === 'function';

const validRoute = (v: unknown): v is OpsRoute =>
  isObject(v) && typeof v.id === 'string' && ID.test(v.id) && typeof v.path === 'string' && PATH.test(v.path) &&
  typeof v.title === 'string' && v.title.trim() !== '' && typeof v.capability === 'string' && CAP.test(v.capability) && isComponent(v.component);

const validAction = (v: unknown): v is OrderAction =>
  isObject(v) && typeof v.id === 'string' && ID.test(v.id) && typeof v.label === 'string' && v.label.trim() !== '' &&
  typeof v.run === 'function' && optionalCap(v) && optionalFn(v.visible);

const validPanel = (v: unknown): v is OrderPanel => isObject(v) && typeof v.id === 'string' && ID.test(v.id) && isComponent(v.component);

const validCard = (v: unknown): v is TodayCard =>
  isObject(v) && typeof v.id === 'string' && ID.test(v.id) && isComponent(v.component) && optionalCap(v);

const validStep = (v: unknown): v is DeliveryStep =>
  isObject(v) && typeof v.id === 'string' && ID.test(v.id) && isComponent(v.component) && optionalCap(v) && optionalFn(v.visible);

/**
 * Installs the live registry on `host[name]` and returns it. Safe without the bootstrap (tests): the global is
 * created. `extras` (React, components, api) are set on the global for module bundles.
 */
export function installRegistry(
  host: object = window,
  name = 'LwdispatchOps',
  extras: Record<string, unknown> = {},
  warn: (message: string) => void = (message) => console.warn(message),
): Registry {
  const target = host as Record<string, OpsGlobal | undefined>;
  const ops = (target[name] ??= {} as OpsGlobal);
  const queued: Queues = { routes: [], orderActions: [], orderPanels: [], todayCards: [], deliverySteps: [], ...(ops.__queue ?? {}) };

  const maps = {
    routes: new Map<string, OpsRoute>(),
    orderActions: new Map<string, OrderAction>(),
    orderPanels: new Map<string, OrderPanel>(),
    todayCards: new Map<string, TodayCard>(),
    deliverySteps: new Map<string, DeliveryStep>(),
  };
  const listeners = new Set<() => void>();
  let version = 0;
  const changed = () => {
    version++;
    listeners.forEach((listener) => listener());
  };
  function adder<T extends { id: string }>(kind: string, map: Map<string, T>, valid: (value: unknown) => value is T) {
    return (value: unknown): void => {
      if (!valid(value)) {
        warn(`${name}.register${kind}: skipped an invalid registration.`);
        return;
      }
      map.set(value.id, value);
      changed();
    };
  }

  const add = {
    routes: adder('Route', maps.routes, validRoute),
    orderActions: adder('OrderAction', maps.orderActions, validAction),
    orderPanels: adder('OrderPanel', maps.orderPanels, validPanel),
    todayCards: adder('TodayCard', maps.todayCards, validCard),
    deliverySteps: adder('DeliveryStep', maps.deliverySteps, validStep),
  };
  (Object.keys(add) as (keyof Queues)[]).forEach((kind) => {
    queued[kind].forEach(add[kind]);
    queued[kind].length = 0;
  });

  Object.assign(ops, extras, {
    __queue: queued,
    registerRoute: add.routes,
    registerOrderAction: add.orderActions,
    registerOrderPanel: add.orderPanels,
    registerTodayCard: add.todayCards,
    registerDeliveryStep: add.deliverySteps,
  });

  return {
    routes: () => [...maps.routes.values()],
    orderActions: () => [...maps.orderActions.values()],
    orderPanels: () => [...maps.orderPanels.values()],
    todayCards: () => [...maps.todayCards.values()],
    deliverySteps: () => [...maps.deliverySteps.values()],
    subscribe: (listener) => {
      listeners.add(listener);
      return () => listeners.delete(listener);
    },
    version: () => version,
  };
}
