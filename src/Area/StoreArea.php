<?php
/**
 * The store's delivery area.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Area;

use InvalidArgumentException;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Money\Money;

/**
 * Where the store delivers, with its delivery fee and minimum order, stored as settings (docs/decisions.md D-004).
 * **Postcode:** a list in WooCommerce's shipping-zone syntax (Postcodes); an empty list adds no limit beyond the
 * WooCommerce shipping zone the delivery method sits in. **Radius:** kilometres around the store's point; it covers
 * a customer whose point ("Use my location") is that close, and nothing while the store's point is unset. Adapted
 * from Plattivo 1.2.1's `Domain/Delivery/Zone` (D-002). Immutable and pure.
 */
final class StoreArea {

	public const TYPE_POSTCODE = 'postcode';
	public const TYPE_RADIUS   = 'radius';

	/**
	 * Radius limits in metres (the `area_radius_km` setting's 0.1 to 100 km).
	 */
	public const MIN_RADIUS_M = 100;
	public const MAX_RADIUS_M = 100000;

	/**
	 * Creates the area; use from_settings() or from_array().
	 *
	 * @param string        $type      TYPE_POSTCODE or TYPE_RADIUS.
	 * @param string[]      $postcodes Cleaned postcode entries (kept for a radius area too, so switching back keeps them).
	 * @param int           $radius_m  Radius in metres.
	 * @param GeoPoint|null $origin    The store's point.
	 * @param Money         $fee       Delivery fee.
	 * @param Money         $min_order Minimum items total.
	 */
	private function __construct(
		public readonly string $type,
		public readonly array $postcodes,
		public readonly int $radius_m,
		public readonly ?GeoPoint $origin,
		public readonly Money $fee,
		public readonly Money $min_order,
	) {
	}

	/**
	 * The store's area from the settings values (already sanitized by the settings schema); anything unusable
	 * falls back to its default.
	 *
	 * @param array<string, mixed> $settings Settings values (Settings::all()).
	 */
	public static function from_settings( array $settings ): self {
		$postcodes = array();
		foreach ( (array) ( $settings['area_postcodes'] ?? array() ) as $entry ) {
			$clean = is_scalar( $entry ) ? Postcodes::pattern( (string) $entry ) : null;
			if ( null !== $clean ) {
				$postcodes[] = $clean;
			}
		}
		$radius = self::metres( (string) ( $settings['area_radius_km'] ?? '5' ) );
		return new self(
			self::TYPE_RADIUS === ( $settings['area_type'] ?? '' ) ? self::TYPE_RADIUS : self::TYPE_POSTCODE,
			array_values( array_unique( $postcodes ) ),
			null === $radius ? 5000 : max( self::MIN_RADIUS_M, min( self::MAX_RADIUS_M, $radius ) ),
			GeoPoint::parse( (string) ( $settings['store_point'] ?? '' ) ),
			self::money( $settings['delivery_fee'] ?? '0' ) ?? Money::zero(),
			self::money( $settings['min_order'] ?? '0' ) ?? Money::zero(),
		);
	}

	/**
	 * Validates the admin screen's values (`type`, `postcodes` as a list or lines, `radius_km`, `store_point`,
	 * `fee`, `min_order`) and builds the area.
	 *
	 * @param array<string, mixed> $data Values.
	 * @throws InvalidData With every field's error.
	 */
	public static function from_array( array $data ): self {
		$errors = array();
		$type   = (string) ( $data['type'] ?? self::TYPE_POSTCODE );
		if ( ! in_array( $type, array( self::TYPE_POSTCODE, self::TYPE_RADIUS ), true ) ) {
			$errors['type'] = InvalidData::INVALID;
		}

		$raw = $data['postcodes'] ?? array();
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\r\n,;]+/', $raw );
		}
		$postcodes = array();
		foreach ( is_array( $raw ) ? array_values( $raw ) : array() as $i => $entry ) {
			$text = is_scalar( $entry ) ? trim( (string) $entry ) : '';
			if ( '' === $text ) {
				continue;
			}
			$clean = Postcodes::pattern( $text );
			if ( null === $clean ) {
				$errors[ "postcodes.{$i}" ] = InvalidData::INVALID;
				continue;
			}
			$postcodes[] = $clean;
		}
		if ( count( $postcodes ) > Postcodes::MAX_PATTERNS ) {
			$errors['postcodes'] = InvalidData::RANGE;
		}

		$radius = self::metres( is_scalar( $data['radius_km'] ?? null ) ? (string) $data['radius_km'] : '5' );
		if ( null === $radius || $radius < self::MIN_RADIUS_M || $radius > self::MAX_RADIUS_M ) {
			$errors['radius_km'] = InvalidData::RANGE;
		}

		$point_text = is_scalar( $data['store_point'] ?? null ) ? trim( (string) $data['store_point'] ) : '';
		$origin     = '' === $point_text ? null : GeoPoint::parse( $point_text );
		if ( '' !== $point_text && null === $origin ) {
			$errors['store_point'] = InvalidData::INVALID;
		} elseif ( self::TYPE_RADIUS === $type && null === $origin ) {
			$errors['store_point'] = InvalidData::REQUIRED;
		}

		$fee = self::money( $data['fee'] ?? '0' );
		if ( null === $fee ) {
			$errors['fee'] = InvalidData::INVALID;
		}
		$min = self::money( $data['min_order'] ?? '0' );
		if ( null === $min ) {
			$errors['min_order'] = InvalidData::INVALID;
		}

		if ( array() !== $errors ) {
			$invalid = new InvalidData( $errors );
			throw $invalid;
		}
		return new self( $type, array_values( array_unique( $postcodes ) ), (int) $radius, $origin, $fee ?? Money::zero(), $min ?? Money::zero() );
	}

	/**
	 * Whether the area covers a destination.
	 *
	 * @param string        $postcode Postcode (any formatting; "" when unknown).
	 * @param GeoPoint|null $point    The customer's point, if known.
	 */
	public function covers( string $postcode, ?GeoPoint $point = null ): bool {
		if ( self::TYPE_RADIUS === $this->type ) {
			return null !== $point && null !== $this->origin && $this->origin->distance_m( $point ) <= $this->radius_m;
		}
		return array() === $this->postcodes || Postcodes::matches( $postcode, $this->postcodes );
	}

	/**
	 * Whether the area can only be matched with the customer's point.
	 */
	public function needs_point(): bool {
		return self::TYPE_POSTCODE !== $this->type;
	}

	/**
	 * Plain values, in the admin screen's shape (amounts and kilometres as decimal strings).
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'type'        => $this->type,
			'postcodes'   => $this->postcodes,
			'radius_km'   => self::trim( intdiv( $this->radius_m, 1000 ) . '.' . str_pad( (string) ( $this->radius_m % 1000 ), 3, '0', STR_PAD_LEFT ) ),
			'store_point' => null === $this->origin ? '' : $this->origin->to_string(),
			'fee'         => self::trim( $this->fee->to_decimal() ),
			'min_order'   => self::trim( $this->min_order->to_decimal() ),
		);
	}

	/**
	 * The settings values the area is stored as.
	 *
	 * @return array<string, mixed>
	 */
	public function to_settings(): array {
		$plain = $this->to_array();
		return array(
			'area_type'      => $plain['type'],
			'area_postcodes' => $plain['postcodes'],
			'area_radius_km' => $plain['radius_km'],
			'store_point'    => $plain['store_point'],
			'delivery_fee'   => $plain['fee'],
			'min_order'      => $plain['min_order'],
		);
	}

	/**
	 * Whole metres for a non-negative kilometre decimal ("2.5" → 2500), or null when it is not one.
	 *
	 * @param string $km Kilometres.
	 */
	private static function metres( string $km ): ?int {
		if ( 1 !== preg_match( '/^(\d{1,6})(?:\.(\d{1,3}))?$/', trim( $km ), $m ) ) {
			return null;
		}
		return (int) $m[1] * 1000 + (int) str_pad( $m[2] ?? '', 3, '0' );
	}

	/**
	 * Money from a non-negative decimal string, or null.
	 *
	 * @param mixed $value Value.
	 */
	private static function money( mixed $value ): ?Money {
		$text = is_int( $value ) ? (string) $value : ( is_string( $value ) ? trim( str_replace( ',', '.', $value ) ) : '' );
		if ( 1 !== preg_match( '/^\d{1,12}(\.\d{1,4})?$/', $text ) ) {
			return null;
		}
		try {
			return Money::of( $text );
		} catch ( InvalidArgumentException ) {
			return null;
		}
	}

	/**
	 * A decimal string without trailing zeros ("3.5000" → "3.5", "40.0000" → "40").
	 *
	 * @param string $decimal Decimal.
	 */
	private static function trim( string $decimal ): string {
		return str_contains( $decimal, '.' ) ? rtrim( rtrim( $decimal, '0' ), '.' ) : $decimal;
	}
}
