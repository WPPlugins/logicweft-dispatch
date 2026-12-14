<?php
/**
 * Classic checkout: the slot picker field set.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Checkout;

use Exception;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Woo\Methods;
use WC_Order;
use WP_Error;

/**
 * The classic (shortcode) checkout: the same picker mounted after the order review (outside the fragment that
 * WooCommerce refreshes), posting the chosen slot in a hidden field. Validation is the shared Selection service; the
 * hold goes to the order when WooCommerce creates it.
 */
final class ClassicFields {

	public const FIELD = 'lwdispatch_slot';
	public const NONCE = 'lwdispatch_slot_nonce';
	public const RATES = 'div.lwdispatch-rate-methods';

	/**
	 * The slot validated for this request's order.
	 *
	 * @var Slot|null
	 */
	private static ?Slot $validated = null;

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'woocommerce_checkout_order_review', array( self::class, 'render' ), 15 );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'validate' ), 10, 2 );
		add_action( 'woocommerce_checkout_order_created', array( self::class, 'created' ) );
		add_action( 'woocommerce_checkout_order_processed', array( self::class, 'processed' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'woocommerce_update_order_review_fragments', array( self::class, 'fragments' ) );
	}

	/**
	 * Loads the picker on the classic checkout page.
	 */
	public static function enqueue(): void {
		if ( function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url() && ! self::is_block_checkout() ) {
			PickerAssets::enqueue();
		}
	}

	/**
	 * Prints the mount point, the hidden field and its nonce.
	 */
	public static function render(): void {
		$ref = CartSession::slot();
		echo '<div class="lwdispatch-classic-picker" data-lwdispatch-mount="classic"></div>';
		echo '<input type="hidden" name="' . esc_attr( self::FIELD ) . '" value="' . esc_attr( null === $ref ? '' : $ref->to_string() ) . '" />';
		wp_nonce_field( 'lwdispatch_classic_checkout', self::NONCE, false );
		echo '<div class="lwdispatch-rate-methods" hidden data-rates="' . esc_attr( self::rates_json() ) . '"></div>';
	}

	/**
	 * Refreshes the other methods' rates that have slots whenever WooCommerce refreshes the order review.
	 *
	 * @param array<string, string> $fragments Selector => HTML.
	 * @return array<string, string>
	 */
	public static function fragments( $fragments ): array {
		$fragments                = (array) $fragments;
		$fragments[ self::RATES ] = self::rates_element();
		return $fragments;
	}

	/**
	 * A hidden element carrying the other methods' rates that have slots (rate id => method, from
	 * `lwdispatch_method_of_rate`), so the picker knows to show for them.
	 */
	public static function rates_element(): string {
		return '<div class="lwdispatch-rate-methods" hidden data-rates="' . esc_attr( self::rates_json() ) . '"></div>';
	}

	/**
	 * The other methods' rates that have slots, as JSON.
	 */
	private static function rates_json(): string {
		return (string) wp_json_encode( (object) Methods::mapped_rates() );
	}

	/**
	 * Validates the slot and renews the cart's hold.
	 *
	 * @param array<string, mixed> $data   Posted checkout data (sanitized by WooCommerce).
	 * @param WP_Error             $errors Errors.
	 */
	public static function validate( $data, $errors ): void {
		self::$validated = null;
		if ( ! $errors instanceof WP_Error ) {
			return;
		}
		$data  = (array) $data;
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';
		$ref   = null;
		if ( '' !== $nonce && false !== wp_verify_nonce( $nonce, 'lwdispatch_classic_checkout' ) && isset( $_POST[ self::FIELD ] ) ) {
			$ref = sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) );
		}
		$rate = null;
		foreach ( (array) ( $data['shipping_method'] ?? array() ) as $rate_id ) {
			$rate = $rate ?? Methods::rate( (string) $rate_id );
		}
		$group     = ! empty( $data['ship_to_different_address'] ) ? 'shipping' : 'billing';
		$selection = new Selection();
		$slot      = $selection->validate(
			WC()->cart,
			$ref,
			$rate,
			array(
				'country'  => (string) ( $data[ $group . '_country' ] ?? '' ),
				'postcode' => (string) ( $data[ $group . '_postcode' ] ?? '' ),
			)
		);
		if ( $slot instanceof WP_Error ) {
			$errors->add( $slot->get_error_code(), $slot->get_error_message() );
			return;
		}
		if ( ! $slot instanceof Slot ) {
			return;
		}
		$hold = $selection->select( $slot->ref->to_string(), WC()->cart );
		if ( $hold instanceof WP_Error ) {
			$errors->add( $hold->get_error_code(), $hold->get_error_message() );
			return;
		}
		self::$validated = $slot;
	}

	/**
	 * WooCommerce created the order: hand it the hold.
	 *
	 * @param WC_Order|mixed $order Order.
	 * @throws Exception When the slot filled up meanwhile (WooCommerce shows the message).
	 */
	public static function created( $order ): void {
		if ( ! $order instanceof WC_Order || null === self::$validated ) {
			return;
		}
		$placed = ( new Selection() )->place( $order, self::$validated );
		if ( $placed instanceof WP_Error ) {
			throw new Exception( esc_html( $placed->get_error_message() ) );
		}
		$order->save();
	}

	/**
	 * The order is placed: forget the cart's choice.
	 *
	 * @param int $order_id Order.
	 */
	public static function processed( $order_id ): void {
		if ( null !== self::$validated ) {
			CartSession::set_slot( null );
			self::$validated = null;
		}
		unset( $order_id );
	}

	/**
	 * Whether the checkout page uses the Checkout block.
	 */
	private static function is_block_checkout(): bool {
		$page = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'checkout' ) : 0;
		return $page > 0 && has_block( 'woocommerce/checkout', $page );
	}
}
