import { useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useAdmin } from './context';
import { Area } from './screens/Area';
import { Closures } from './screens/Closures';
import { Settings } from './screens/Settings';
import { SlotRules } from './screens/SlotRules';

export function App() {
  const { config } = useAdmin();
  const cx = useClasses();
  const screen = (() => {
    switch (config.screen) {
      case 'slot-rules':
        return <SlotRules />;
      case 'closures':
        return <Closures />;
      case 'area':
        return <Area />;
      case 'settings':
        return <Settings />;
      default:
        return null;
    }
  })();
  return <div className={cx('admin__screen')}>{screen}</div>;
}
