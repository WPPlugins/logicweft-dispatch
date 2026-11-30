import '@lwdispatch/ui/tokens.css';
import '@lwdispatch/ui/components.css';
import './styles.css';
import { createElement } from 'react';
import { createRoot } from 'react-dom/client';
import { keepStateHonest } from './address';
import { BlockPicker } from './BlockPicker';
import { ClassicPicker } from './ClassicPicker';
import { __ } from './i18n';
import { BLOCK_NAME, globals } from './wc';

const g = globals();

// Block checkout (frontend): an inner block of the Checkout block's fields.
g.wc?.blocksCheckout?.registerCheckoutBlock({
  metadata: { name: BLOCK_NAME, parent: ['woocommerce/checkout-fields-block'] },
  component: BlockPicker,
});

// Block checkout (frontend): an empty optional County must not stop the order (address.ts, D-060).
if (g.wc?.blocksCheckout && g.wc.wcBlocksData && !document.body?.classList.contains('wp-admin')) {
  keepStateHonest();
}

// Block editor: a placeholder the owner can move inside the checkout fields.
if (g.wp?.blocks && g.wp.blockEditor && !g.wp.blocks.getBlockType(BLOCK_NAME)) {
  const editor = g.wp.blockEditor;
  g.wp.blocks.registerBlockType(BLOCK_NAME, {
    apiVersion: 3,
    title: __('Delivery and pickup time', 'logicweft-dispatch'),
    description: __('Lets customers choose a delivery or pickup time slot.', 'logicweft-dispatch'),
    category: 'woocommerce',
    icon: 'clock',
    parent: ['woocommerce/checkout-fields-block'],
    supports: { html: false, multiple: false, reusable: false },
    attributes: { lock: { type: 'object', default: { remove: true, move: false } } },
    edit: () =>
      createElement(
        'div',
        editor.useBlockProps({ className: 'lwdispatch-block-placeholder' }),
        __('Customers choose a delivery or pickup time here.', 'logicweft-dispatch'),
      ),
    save: () => createElement('div', { ...editor.useBlockProps.save(), 'data-block-name': BLOCK_NAME }),
  });
}

// Classic checkout.
function mountClassic(): void {
  document.querySelectorAll<HTMLElement>('[data-lwdispatch-mount="classic"]').forEach((mount) => {
    if (mount.dataset.mounted) return;
    mount.dataset.mounted = '1';
    const form = mount.closest('form') ?? document;
    const field = form.querySelector<HTMLInputElement>('input[name="lwdispatch_slot"]');
    createRoot(mount).render(createElement(ClassicPicker, { field }));
  });
}
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', mountClassic);
} else {
  mountClassic();
}
