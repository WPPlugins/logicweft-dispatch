<?php
/**
 * The `lwdispatch_pickup` shipping method.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Settings\Settings;
use WC_Shipping_Method;

/**
 * Pickup at the store (WooCommerce's store address) in a time slot, free, with the pickup instructions from the
 * settings. Declares `local-pickup` so the block checkout shows it under Pickup (D-006).
 */
class PickupMethod extends WC_Shipping_Method {

	/**
	 * Creates the method.
	 *
	 * @param int $instance_id Shipping-zone instance.
	 */
	public function __construct( $instance_id = 0 ) {
		parent::__construct( $instance_id );
		$this->id                 = Methods::PICKUP;
		$this->method_title       = __( 'Store pickup with a time slot', 'logicweft-dispatch' );
		$this->method_description = __( 'Customers collect the order at your store in a time slot they pick. Instructions are under Dispatch → Settings → Pickup.', 'logicweft-dispatch' );
		$this->supports           = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal', 'local-pickup' );
		$this->init();
	}

	/**
	 * Settings.
	 */
	public function init(): void {
		$this->instance_form_fields = array(
			'title' => array(
				'title'   => __( 'Name at checkout', 'logicweft-dispatch' ),
				'type'    => 'text',
				'default' => __( 'Pickup at the store', 'logicweft-dispatch' ),
			),
		);
		$this->title                = (string) $this->get_option( 'title', __( 'Pickup at the store', 'logicweft-dispatch' ) );
		$this->tax_status           = 'none';
	}

	/**
	 * Adds the free pickup rate.
	 *
	 * @param array<string, mixed> $package Package.
	 */
	public function calculate_shipping( $package = array() ): void {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;
		if ( ! in_array( Method::PICKUP->value, Methods::for_cart( $cart ), true ) ) {
			return;
		}
		$this->add_rate(
			array(
				'id'        => $this->get_rate_id(),
				'label'     => $this->title,
				'cost'      => 0,
				'package'   => (array) $package,
				'meta_data' => array(
					'pickup_location' => wp_strip_all_tags( (string) get_bloginfo( 'name' ) ),
					'pickup_address'  => Methods::store_address(),
					'pickup_details'  => (string) Settings::get( Settings::PICKUP_INSTRUCTIONS ),
				),
			)
		);
	}
}
