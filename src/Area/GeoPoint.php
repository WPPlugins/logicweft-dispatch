<?php
/**
 * A point on the map.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Area;

/**
 * Latitude and longitude in degrees: the store's point and a customer's. Distances are great-circle (haversine) in
 * whole metres. Copied from Plattivo 1.2.1's `Domain/Delivery/GeoPoint` (docs/decisions.md D-002). Pure.
 */
final class GeoPoint {

	/**
	 * Mean Earth radius in metres (IUGG).
	 */
	private const EARTH_RADIUS_M = 6371008.8;

	/**
	 * Creates the point; use from() or parse() for untrusted values.
	 *
	 * @param float $lat Latitude, −90..90.
	 * @param float $lng Longitude, −180..180.
	 */
	private function __construct(
		public readonly float $lat,
		public readonly float $lng,
	) {
	}

	/**
	 * A point from loose values: numbers or numeric strings in range; null when either is missing or out of range.
	 *
	 * @param mixed $lat Latitude.
	 * @param mixed $lng Longitude.
	 */
	public static function from( mixed $lat, mixed $lng ): ?self {
		if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
			return null;
		}
		$lat = (float) $lat;
		$lng = (float) $lng;
		if ( ! is_finite( $lat ) || ! is_finite( $lng ) || $lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0 ) {
			return null;
		}
		// 7 decimals, about 1 cm.
		return new self( round( $lat, 7 ), round( $lng, 7 ) );
	}

	/**
	 * A point from "lat,lng" (the `store_point` setting), or null.
	 *
	 * @param string $point Text.
	 */
	public static function parse( string $point ): ?self {
		$parts = explode( ',', str_replace( ' ', '', $point ) );
		return 2 === count( $parts ) ? self::from( $parts[0], $parts[1] ) : null;
	}

	/**
	 * Great-circle distance to another point, in whole metres (rounded up).
	 *
	 * @param self $other Other point.
	 */
	public function distance_m( self $other ): int {
		$phi1 = deg2rad( $this->lat );
		$phi2 = deg2rad( $other->lat );
		$dphi = $phi2 - $phi1;
		$dlam = deg2rad( $other->lng - $this->lng );
		$a    = sin( $dphi / 2 ) ** 2 + cos( $phi1 ) * cos( $phi2 ) * sin( $dlam / 2 ) ** 2;
		return (int) ceil( 2 * self::EARTH_RADIUS_M * asin( min( 1.0, sqrt( $a ) ) ) );
	}

	/**
	 * "lat,lng" with six decimals, as the `store_point` setting stores it.
	 */
	public function to_string(): string {
		return sprintf( '%.6F,%.6F', $this->lat, $this->lng );
	}

	/**
	 * Plain values.
	 *
	 * @return array{lat: float, lng: float}
	 */
	public function to_array(): array {
		return array(
			'lat' => $this->lat,
			'lng' => $this->lng,
		);
	}
}
