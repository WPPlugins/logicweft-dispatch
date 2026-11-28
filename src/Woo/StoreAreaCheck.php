<?php
/**
 * Whether an address is inside the store's delivery area.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

use LogicWeft\Dispatch\Area\GeoPoint;
use LogicWeft\Dispatch\Area\StoreArea;
use LogicWeft\Dispatch\Settings\Settings;

/**
 * The delivery method and checkout validation ask this whether a destination can have a delivery: the store's area
 * from the settings (Area\StoreArea), then `lwdispatch_delivery_covers`.
 */
final class StoreAreaCheck implements DeliveryArea {

	/**
	 * True inside the area, false outside, null when it cannot tell yet (no postcode typed, or a radius area without
	 * the customer's location).
	 *
	 * @param array<string, mixed> $destination WooCommerce package destination.
	 * @param string|null          $point       Customer location "lat,lng", or null.
	 */
	public function covers( array $destination, ?string $point ): ?bool {
		$area     = StoreArea::from_settings( Settings::all() );
		$geo      = null === $point ? null : GeoPoint::parse( $point );
		$postcode = (string) ( $destination['postcode'] ?? '' );
		if ( $area->needs_point() ) {
			$covered = null === $geo ? null : $area->covers( $postcode, $geo );
		} elseif ( $area->covers( $postcode, $geo ) ) {
			$covered = true;
		} else {
			$covered = '' === trim( $postcode ) ? null : false; // No postcode typed yet.
		}
		$cart = function_exists( 'WC' ) && null !== WC()->cart ? WC()->cart : null;

		/**
		 * Whether a destination gets delivery. Return true, false, or null for "not known yet" (the checkout then asks
		 * for a postcode or the customer's location).
		 *
		 * @since 0.2.0
		 * @param bool|null            $covered     The store's area answer.
		 * @param array<string, mixed> $destination WooCommerce package destination (country, state, postcode, city).
		 * @param string|null          $point       The customer's location "lat,lng", if they shared it.
		 * @param \WC_Cart|null        $cart        Cart being checked out, if any.
		 */
		$filtered = apply_filters( 'lwdispatch_delivery_covers', $covered, $destination, $point, $cart ); // Hooks::DELIVERY_COVERS.
		return is_bool( $filtered ) ? $filtered : null;
	}

	/**
	 * Whether the store's area is a radius, which needs the customer's location.
	 */
	public function needs_point(): bool {
		return StoreArea::from_settings( Settings::all() )->needs_point();
	}
}
