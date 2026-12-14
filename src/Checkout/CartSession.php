<?php
/**
 * The cart's slot choice in the WooCommerce session.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Checkout;

use LogicWeft\Dispatch\Domain\Hold;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\RateMethod;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Woo\Methods;

/**
 * The chosen slot reference and the cart key (a keyed hash of WooCommerce's session customer id, so the holds table
 * never stores the id itself), both from WooCommerce's session.
 */
final class CartSession {

	public const SLOT_KEY = 'lwdispatch_slot';

	/**
	 * Whether a WooCommerce session is loaded.
	 */
	public static function ready(): bool {
		return function_exists( 'WC' ) && null !== WC()->session;
	}

	/**
	 * The cart key, or null without a session.
	 */
	public static function cart_key(): ?string {
		if ( ! self::ready() ) {
			return null;
		}
		$id = (string) WC()->session->get_customer_id();
		return '' === $id ? null : Hold::cart_key( $id, wp_salt() );
	}

	/**
	 * The chosen slot, or null.
	 */
	public static function slot(): ?SlotRef {
		if ( ! self::ready() ) {
			return null;
		}
		$ref = WC()->session->get( self::SLOT_KEY );
		return is_string( $ref ) ? SlotRef::try_parse( $ref ) : null;
	}

	/**
	 * Saves (or clears) the chosen slot.
	 *
	 * @param SlotRef|null $ref Slot.
	 */
	public static function set_slot( ?SlotRef $ref ): void {
		if ( self::ready() ) {
			WC()->session->set( self::SLOT_KEY, null === $ref ? null : $ref->to_string() );
		}
	}

	/**
	 * The fulfilment method of the cart's chosen shipping rate, or null (a rate without slots, or none chosen yet).
	 */
	public static function chosen_method(): ?Method {
		return self::chosen_rate()?->method;
	}

	/**
	 * The cart's chosen shipping rate that has slots (this plugin's own, or another mapped by
	 * `lwdispatch_method_of_rate`), or null.
	 */
	public static function chosen_rate(): ?RateMethod {
		if ( ! self::ready() ) {
			return null;
		}
		$chosen = (array) WC()->session->get( 'chosen_shipping_methods', array() );
		foreach ( $chosen as $rate_id ) {
			$rate = Methods::rate( (string) $rate_id );
			if ( null !== $rate ) {
				return $rate;
			}
		}
		return null;
	}
}
