<?php
/**
 * The customer's location for a radius area.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

use LogicWeft\Dispatch\Area\GeoPoint;

/**
 * The point "Use my location" sent from the slot picker, kept in the WooCommerce session only (never stored on the
 * order or elsewhere) and used for the radius check.
 */
final class CustomerPoint {

	public const SESSION_KEY = 'lwdispatch_point';

	/**
	 * The point in this session, or null.
	 */
	public static function get(): ?string {
		if ( ! function_exists( 'WC' ) || null === WC()->session ) {
			return null;
		}
		$value = WC()->session->get( self::SESSION_KEY );
		return is_string( $value ) && null !== GeoPoint::parse( $value ) ? $value : null;
	}

	/**
	 * Saves a point (null clears it). Returns false when the value is not a point.
	 *
	 * @param string|null $point "lat,lng".
	 */
	public static function set( ?string $point ): bool {
		if ( ! function_exists( 'WC' ) || null === WC()->session ) {
			return false;
		}
		if ( null === $point || '' === $point ) {
			WC()->session->set( self::SESSION_KEY, null );
			return true;
		}
		$parsed = GeoPoint::parse( $point );
		if ( null === $parsed ) {
			return false;
		}
		WC()->session->set( self::SESSION_KEY, $parsed->to_string() );
		return true;
	}
}
