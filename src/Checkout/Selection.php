<?php
/**
 * Choosing a slot at checkout.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Checkout;

use LogicWeft\Dispatch\Capacity\Clock;
use LogicWeft\Dispatch\Capacity\SlotLoad;
use LogicWeft\Dispatch\Capacity\Slots;
use LogicWeft\Dispatch\Domain\Hold;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\RateMethod;
use LogicWeft\Dispatch\Domain\Slot;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Woo\Areas;
use LogicWeft\Dispatch\Woo\CustomerPoint;
use LogicWeft\Dispatch\Woo\Methods;
use LogicWeft\Dispatch\Woo\OrderSlots;
use WC_Cart;
use WC_Order;
use WP_Error;

/**
 * The one validation and hold service behind the block checkout (Store API), the classic checkout and
 * `POST public/hold`, so both checkouts accept and refuse exactly the same things:
 *
 * - selecting a slot checks the reference, the method (allowed for the cart, and the one the cart ships with when
 *   it has chosen one), that the store offers the slot now, and takes or renews the cart's hold;
 * - validating a checkout skips carts whose shipping rate has no slots (and Plattivo food carts), refuses a
 *   missing slot when `require_slot` is on, a slot of the other method, and, for this plugin's own delivery rate, an
 *   address the area does not cover (another method mapped by `lwdispatch_method_of_rate` decides its own area);
 * - placing the order renews the hold (or takes the place again) and hands it to the order.
 */
final class Selection {

	/**
	 * Constructor.
	 *
	 * @param SlotLoad   $guard  Capacity guard.
	 * @param OrderSlots $orders Order slots.
	 */
	public function __construct(
		private readonly SlotLoad $guard = new SlotLoad(),
		private readonly OrderSlots $orders = new OrderSlots()
	) {
	}

	/**
	 * Selects a slot for the cart: takes or renews its hold and remembers the choice.
	 *
	 * @param string       $ref  Slot reference.
	 * @param WC_Cart|null $cart Cart.
	 * @return Hold|WP_Error
	 */
	public function select( string $ref, ?WC_Cart $cart ) {
		$slot = $this->offered( $ref, $cart );
		if ( $slot instanceof WP_Error ) {
			return $slot;
		}
		$key = CartSession::cart_key();
		if ( null === $key ) {
			return new WP_Error( 'lwdispatch_no_session', __( 'Your session expired. Reload the page and try again.', 'logicweft-dispatch' ), array( 'status' => 400 ) );
		}
		$hold = $this->guard->hold( $key, $slot, self::expiry() );
		if ( null === $hold ) {
			return OrderSlots::full_error();
		}
		CartSession::set_slot( $slot->ref );
		return $hold;
	}

	/**
	 * Clears the cart's choice and gives its place back.
	 */
	public function clear(): void {
		$key = CartSession::cart_key();
		if ( null !== $key ) {
			$this->guard->release_cart( $key, 'changed' );
		}
		CartSession::set_slot( null );
	}

	/**
	 * The cart's current hold (unexpired), or null.
	 */
	public function hold(): ?Hold {
		$key = CartSession::cart_key();
		if ( null === $key ) {
			return null;
		}
		$hold = ( new \LogicWeft\Dispatch\Capacity\Holds() )->for_cart( $key );
		return null !== $hold && ! $hold->expired( Clock::now() ) ? $hold : null;
	}

	/**
	 * Checks a checkout. Returns the slot to place (null when the order needs none) or an error.
	 *
	 * @param WC_Cart|null         $cart        Cart.
	 * @param string|null          $ref         Posted slot reference (null: the session's).
	 * @param RateMethod|null      $rate        Shipping rate of the order (null: the cart's chosen one).
	 * @param array<string, mixed> $destination Shipping destination (country, postcode, …).
	 * @return Slot|WP_Error|null
	 */
	public function validate( ?WC_Cart $cart, ?string $ref, ?RateMethod $rate, array $destination ) {
		$rate = $rate ?? CartSession::chosen_rate();
		if ( null === $rate || ! in_array( $rate->method->value, Methods::for_cart( $cart ), true ) ) {
			return null;
		}
		$method = $rate->method;
		$ref    = null === $ref || '' === $ref ? CartSession::slot()?->to_string() : $ref;
		if ( null === $ref ) {
			if ( ! Settings::get( Settings::REQUIRE_SLOT ) ) {
				return null;
			}
			return new WP_Error(
				'lwdispatch_slot_required',
				Method::PICKUP === $method ? __( 'Choose a pickup time.', 'logicweft-dispatch' ) : __( 'Choose a delivery time.', 'logicweft-dispatch' ),
				array( 'status' => 400 )
			);
		}
		$slot = $this->offered( $ref, $cart );
		if ( $slot instanceof WP_Error ) {
			return $slot;
		}
		if ( $slot->ref->method !== $method ) {
			return new WP_Error( 'lwdispatch_wrong_method', __( 'The time you chose is for another delivery method. Choose a time again.', 'logicweft-dispatch' ), array( 'status' => 400 ) );
		}
		if ( $rate->checks_area() ) {
			$covered = Areas::current()->covers( $destination, CustomerPoint::get() );
			if ( false === $covered ) {
				return new WP_Error( 'lwdispatch_outside_area', __( 'We do not deliver to this address. Choose pickup or another address.', 'logicweft-dispatch' ), array( 'status' => 400 ) );
			}
			if ( null === $covered && Areas::current()->needs_point() ) {
				return new WP_Error( 'lwdispatch_needs_location', __( 'Tap "Use my location" so we can check that we deliver to you.', 'logicweft-dispatch' ), array( 'status' => 400 ) );
			}
		}
		return $slot;
	}

	/**
	 * Places the order's slot: renews the cart's hold (or takes the place again) and hands it to the order. The
	 * caller saves the order.
	 *
	 * @param WC_Order $order Order (with an id).
	 * @param Slot     $slot  Validated slot.
	 * @return true|WP_Error
	 */
	public function place( WC_Order $order, Slot $slot ) {
		$key = CartSession::cart_key() ?? \LogicWeft\Dispatch\Capacity\SlotLoad::order_key( (int) $order->get_id(), wp_salt() );
		return $this->orders->checkout( $order, $slot, $key );
	}

	/**
	 * The slot a reference names, when the store offers it for this cart now.
	 *
	 * @param string       $ref  Reference.
	 * @param WC_Cart|null $cart Cart.
	 * @return Slot|WP_Error
	 */
	public function offered( string $ref, ?WC_Cart $cart ) {
		$parsed = SlotRef::try_parse( $ref );
		if ( null === $parsed ) {
			return new WP_Error( 'lwdispatch_bad_slot', __( 'That time is not valid. Choose another time.', 'logicweft-dispatch' ), array( 'status' => 400 ) );
		}
		if ( ! in_array( $parsed->method->value, Methods::for_cart( $cart ), true ) ) {
			return new WP_Error( 'lwdispatch_method_unavailable', __( 'That delivery method is not available for this order.', 'logicweft-dispatch' ), array( 'status' => 400 ) );
		}
		$slot = Slots::source()->find( $parsed, Clock::now(), $cart );
		if ( null === $slot || ! in_array( $slot->availability(), array( Slot::OPEN, Slot::FEW ), true ) ) {
			return new WP_Error( 'lwdispatch_no_slot', __( 'That time is no longer available. Please choose another time.', 'logicweft-dispatch' ), array( 'status' => 409 ) );
		}
		return $slot;
	}

	/**
	 * A new hold's expiry.
	 */
	public static function expiry(): \DateTimeImmutable {
		return Clock::now()->modify( '+' . OrderSlots::hold_minutes() . ' minutes' );
	}
}
