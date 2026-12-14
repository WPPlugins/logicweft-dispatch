<?php
/**
 * Public hook names.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Extend;

/**
 * Every public action and filter name, so code fires and listens through one constant and docs/hooks.md lists the
 * same set (a unit test keeps them equal). Fire hooks by their literal name next to a `// Hooks::NAME` comment so
 * WPCS checks the prefix. Treat as public API: deprecate before removing. Names for later phases are reserved here
 * so parallel phases agree on them; arguments for every hook: docs/hooks.md.
 */
final class Hooks {

	// Lifecycle.
	public const LOADED      = 'lwdispatch_loaded';
	public const ACTIVATED   = 'lwdispatch_activated';
	public const DEACTIVATED = 'lwdispatch_deactivated';

	// Slot actions, fired after commit.
	public const SLOT_HELD     = 'lwdispatch_slot_held';
	public const SLOT_BOOKED   = 'lwdispatch_slot_booked';
	public const SLOT_RELEASED = 'lwdispatch_slot_released';
	public const ORDER_MOVED   = 'lwdispatch_order_moved';

	// Fulfilment actions, fired after commit.
	public const STATUS_CHANGED      = 'lwdispatch_status_changed';
	public const ORDER_READY         = 'lwdispatch_order_ready';
	public const OUT_FOR_DELIVERY    = 'lwdispatch_out_for_delivery';
	public const DELIVERED           = 'lwdispatch_delivered';
	public const COLLECTED           = 'lwdispatch_collected';
	public const NOT_COLLECTED       = 'lwdispatch_not_collected';
	public const DELIVERY_FAILED     = 'lwdispatch_delivery_failed';
	public const DELIVERY_COMPLETING = 'lwdispatch_delivery_completing';

	// Policy filters.
	public const AVAILABLE_SLOTS  = 'lwdispatch_available_slots';
	public const SLOT_CAPACITY    = 'lwdispatch_slot_capacity';
	public const METHODS_FOR_CART = 'lwdispatch_methods_for_cart';
	public const DELIVERY_COVERS  = 'lwdispatch_delivery_covers';
	public const DELIVERIES       = 'lwdispatch_deliveries';
	public const METHOD_OF_RATE   = 'lwdispatch_method_of_rate';

	// Registries.
	public const SETTINGS_TABS     = 'lwdispatch_settings_tabs';
	public const SETTINGS_SCHEMA   = 'lwdispatch_settings_schema';
	public const DAY_CLOSE_SOURCES = 'lwdispatch_day_close_sources';
	public const ORDER_PANELS      = 'lwdispatch_order_panels';
	public const SETUP_STEPS       = 'lwdispatch_setup_steps';
	public const SETUP_LABELS      = 'lwdispatch_setup_labels';
	public const SETUP_RENDER_STEP = 'lwdispatch_setup_render_step';
	public const DEMO_PARTS        = 'lwdispatch_demo_parts';

	// Admin.
	public const ADMIN_OVERVIEW    = 'lwdispatch_admin_overview';
	public const SHOW_PRO_PAGE     = 'lwdispatch_show_pro_page';
	public const SHOW_MORE_PLUGINS = 'lwdispatch_show_more_plugins';

	// Operator App.
	public const OPERATOR_ENQUEUE = 'lwdispatch_operator_enqueue';
	public const APP_SLUG         = 'lwdispatch_app_slug';

	/**
	 * Every public hook name.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array_values( ( new \ReflectionClass( self::class ) )->getConstants() );
	}
}
