<?php
/**
 * The `lwdispatch_delivery` shipping method.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Settings\Settings;
use WC_Shipping_Method;

/**
 * Local delivery from the store with a delivery slot. Offered inside the delivery area and at or above the minimum
 * order, with the flat delivery fee as its cost (Dispatch → Settings → Delivery).
 */
class DeliveryMethod extends WC_Shipping_Method {

	/**
	 * Creates the method.
	 *
	 * @param int $instance_id Shipping-zone instance.
	 */
	public function __construct( $instance_id = 0 ) {
		parent::__construct( $instance_id );
		$this->id                 = Methods::DELIVERY;
		$this->method_title       = __( 'Local delivery with a time slot', 'logicweft-dispatch' );
		$this->method_description = __( 'Delivery from your store in a time slot the customer picks. Fee, minimum order and delivery area are under Dispatch → Settings → Delivery.', 'logicweft-dispatch' );
		$this->supports           = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );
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
				'default' => __( 'Delivery', 'logicweft-dispatch' ),
			),
		);
		$this->title                = (string) $this->get_option( 'title', __( 'Delivery', 'logicweft-dispatch' ) );
		$this->tax_status           = 'taxable';
	}

	/**
	 * Adds the rate when the package can be delivered.
	 *
	 * @param array<string, mixed> $package Package.
	 */
	public function calculate_shipping( $package = array() ): void {
		$package = (array) $package;
		$cart    = function_exists( 'WC' ) ? WC()->cart : null;
		if ( ! in_array( Method::DELIVERY->value, Methods::for_cart( $cart ), true ) || ! Methods::meets_minimum( $package ) ) {
			return;
		}
		if ( false === Areas::current()->covers( (array) ( $package['destination'] ?? array() ), CustomerPoint::get() ) ) {
			return;
		}
		$fee = (string) Settings::get( Settings::DELIVERY_FEE );
		$this->add_rate(
			array(
				'id'      => $this->get_rate_id(),
				'label'   => $this->title,
				'cost'    => '' === $fee ? '0' : $fee,
				'package' => $package,
			)
		);
	}
}
