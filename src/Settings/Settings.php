<?php
/**
 * Plugin settings.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Settings;

/**
 * Every setting with its default, in one autoloaded option (`lwdispatch_settings`, a few hundred bytes). The field
 * list is a schema: the settings screen renders every field and the REST settings route validates against it, so
 * every option has a screen. Add-ons add fields with the `lwdispatch_settings_schema` filter and tabs with
 * `lwdispatch_settings_tabs`.
 *
 * Opening hours, slot length and capacity per weekday are slot rules (their own table); the values here apply to a
 * whole method or are the starting values of a new rule.
 */
final class Settings {

	public const OPTION = 'lwdispatch_settings';

	// General.
	public const STORE_TYPE               = 'store_type';
	public const PUBLIC_RATE_LIMIT        = 'public_rate_limit';
	public const DELETE_DATA_ON_UNINSTALL = 'delete_data_on_uninstall';
	// Slots.
	public const DAYS_AHEAD           = 'days_ahead';
	public const HOLD_MINUTES         = 'hold_minutes';
	public const REQUIRE_SLOT         = 'require_slot';
	public const PRESELECT_SLOT       = 'preselect_slot';
	public const BOOKED_STATUSES      = 'booked_statuses';
	public const DEFAULT_SLOT_MINUTES = 'default_slot_minutes';
	public const DEFAULT_CAPACITY     = 'default_capacity';
	// Delivery.
	public const DELIVERY_ENABLED      = 'delivery_enabled';
	public const DELIVERY_LEAD_MINUTES = 'delivery_lead_minutes';
	public const DELIVERY_CUTOFF       = 'delivery_cutoff';
	public const AREA_TYPE             = 'area_type';
	public const AREA_POSTCODES        = 'area_postcodes';
	public const AREA_RADIUS_KM        = 'area_radius_km';
	public const STORE_POINT           = 'store_point';
	public const DELIVERY_FEE          = 'delivery_fee';
	public const MIN_ORDER             = 'min_order';
	// Pickup.
	public const PICKUP_ENABLED      = 'pickup_enabled';
	public const PICKUP_LEAD_MINUTES = 'pickup_lead_minutes';
	public const PICKUP_CUTOFF       = 'pickup_cutoff';
	public const PICKUP_INSTRUCTIONS = 'pickup_instructions';
	// Emails.
	public const QUIET_HOURS_START = 'quiet_hours_start';
	public const QUIET_HOURS_END   = 'quiet_hours_end';
	// Operator App.
	public const APP_SLUG             = 'app_slug';
	public const NEW_ORDER_SOUND      = 'new_order_sound';
	public const COMPLETE_ON_HANDOVER = 'complete_on_handover';

	/**
	 * Store types the setup wizard's presets start from.
	 */
	public const STORE_TYPES = array( 'grocery', 'bakery', 'florist', 'butcher', 'meal_prep', 'other' );

	/**
	 * WooCommerce order statuses (without "wc-") that may hold a slot as a booking (docs/decisions.md D-005).
	 */
	public const BOOKABLE_STATUSES = array( 'processing', 'completed', 'on-hold' );

	/**
	 * Cached merged values for this request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Tabs: id => label.
	 *
	 * @return array<string, string>
	 */
	public static function tabs(): array {
		$tabs = array(
			'general'  => __( 'General', 'logicweft-dispatch' ),
			'slots'    => __( 'Slots', 'logicweft-dispatch' ),
			'delivery' => __( 'Delivery', 'logicweft-dispatch' ),
			'pickup'   => __( 'Pickup', 'logicweft-dispatch' ),
			'emails'   => __( 'Emails', 'logicweft-dispatch' ),
			'app'      => __( 'Operator App', 'logicweft-dispatch' ),
		);
		/**
		 * Settings tabs. Add-ons add their tabs here instead of their own settings pages.
		 *
		 * @since 0.1.0
		 * @param array<string, string> $tabs Tab id => label.
		 */
		return (array) apply_filters( 'lwdispatch_settings_tabs', $tabs ); // Hooks::SETTINGS_TABS.
	}

	/**
	 * The field schema without labels: key => {type, default, tab, min?, max?, choices?, empty?}. Pure, so defaults
	 * and sanitizing are unit tested without translations. Times are store-local `H:i`; `empty` allows "" (off).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function core_fields(): array {
		return array(
			self::STORE_TYPE               => array(
				'type'    => 'choice',
				'default' => 'other',
				'choices' => self::STORE_TYPES,
				'tab'     => 'general',
			),
			self::PUBLIC_RATE_LIMIT        => array(
				'type'    => 'int',
				'default' => 30,
				'min'     => 0,
				'max'     => 1000,
				'tab'     => 'general',
			),
			self::DELETE_DATA_ON_UNINSTALL => array(
				'type'    => 'bool',
				'default' => false,
				'tab'     => 'general',
			),
			self::DAYS_AHEAD               => array(
				'type'    => 'int',
				'default' => 7,
				'min'     => 0,
				'max'     => 60,
				'tab'     => 'slots',
			),
			self::HOLD_MINUTES             => array(
				'type'    => 'int',
				'default' => 15,
				'min'     => 5,
				'max'     => 60,
				'tab'     => 'slots',
			),
			self::REQUIRE_SLOT             => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'slots',
			),
			self::PRESELECT_SLOT           => array(
				'type'    => 'bool',
				'default' => false,
				'tab'     => 'slots',
			),
			self::BOOKED_STATUSES          => array(
				'type'    => 'multi',
				'default' => self::BOOKABLE_STATUSES,
				'choices' => self::BOOKABLE_STATUSES,
				'tab'     => 'slots',
			),
			self::DEFAULT_SLOT_MINUTES     => array(
				'type'    => 'int',
				'default' => 60,
				'min'     => 15,
				'max'     => 480,
				'tab'     => 'slots',
			),
			self::DEFAULT_CAPACITY         => array(
				'type'    => 'int',
				'default' => 10,
				'min'     => 1,
				'max'     => 1000,
				'tab'     => 'slots',
			),
			self::DELIVERY_ENABLED         => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'delivery',
			),
			self::DELIVERY_LEAD_MINUTES    => array(
				'type'    => 'int',
				'default' => 120,
				'min'     => 0,
				'max'     => 10080,
				'tab'     => 'delivery',
			),
			self::DELIVERY_CUTOFF          => array(
				'type'    => 'time',
				'default' => '14:00',
				'empty'   => true,
				'tab'     => 'delivery',
			),
			self::AREA_TYPE                => array(
				'type'    => 'choice',
				'default' => 'postcode',
				'choices' => array( 'postcode', 'radius' ),
				'tab'     => 'delivery',
			),
			self::AREA_POSTCODES           => array(
				'type'    => 'lines',
				'default' => array(),
				'max'     => 1000,
				'tab'     => 'delivery',
			),
			self::AREA_RADIUS_KM           => array(
				'type'    => 'decimal',
				'default' => '5',
				'min'     => '0.1',
				'max'     => '100',
				'tab'     => 'delivery',
			),
			self::STORE_POINT              => array(
				'type'    => 'point',
				'default' => '',
				'tab'     => 'delivery',
			),
			self::DELIVERY_FEE             => array(
				'type'    => 'decimal',
				'default' => '0',
				'min'     => '0',
				'max'     => '100000',
				'tab'     => 'delivery',
			),
			self::MIN_ORDER                => array(
				'type'    => 'decimal',
				'default' => '0',
				'min'     => '0',
				'max'     => '1000000',
				'tab'     => 'delivery',
			),
			self::PICKUP_ENABLED           => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'pickup',
			),
			self::PICKUP_LEAD_MINUTES      => array(
				'type'    => 'int',
				'default' => 60,
				'min'     => 0,
				'max'     => 10080,
				'tab'     => 'pickup',
			),
			self::PICKUP_CUTOFF            => array(
				'type'    => 'time',
				'default' => '',
				'empty'   => true,
				'tab'     => 'pickup',
			),
			self::PICKUP_INSTRUCTIONS      => array(
				'type'    => 'textarea',
				'default' => '',
				'max'     => 1000,
				'tab'     => 'pickup',
			),
			self::QUIET_HOURS_START        => array(
				'type'    => 'time',
				'default' => '21:00',
				'empty'   => true,
				'tab'     => 'emails',
			),
			self::QUIET_HOURS_END          => array(
				'type'    => 'time',
				'default' => '08:00',
				'empty'   => true,
				'tab'     => 'emails',
			),
			self::APP_SLUG                 => array(
				'type'    => 'slug',
				'default' => 'dispatch-app',
				'tab'     => 'app',
			),
			self::NEW_ORDER_SOUND          => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'app',
			),
			self::COMPLETE_ON_HANDOVER     => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'app',
			),
		);
	}

	/**
	 * The full schema: core fields plus add-on fields.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields(): array {
		/**
		 * Settings fields, the same shape as Settings::core_fields(). Add-ons add fields under their own keys and tabs;
		 * changing a core field's type or default is not supported.
		 *
		 * @since 0.1.0
		 * @param array<string, array<string, mixed>> $fields Key => field.
		 */
		$fields = apply_filters( 'lwdispatch_settings_schema', self::core_fields() ); // Hooks::SETTINGS_SCHEMA.
		return (array) $fields;
	}

	/**
	 * Defaults keyed by setting.
	 *
	 * @param array<string, array<string, mixed>>|null $fields Schema; the full schema when null.
	 * @return array<string, mixed>
	 */
	public static function defaults( ?array $fields = null ): array {
		$fields ??= self::fields();
		return array_map( static fn( array $f ) => $f['default'], $fields );
	}

	/**
	 * One setting's value (stored, else default); null for an unknown key.
	 *
	 * @param string $key Setting.
	 * @return mixed
	 */
	public static function get( string $key ) {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * Every value, stored over defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? array_intersect_key( $stored, self::fields() ) : array() );
		}
		return self::$cache;
	}

	/**
	 * Saves some values after sanitizing each by its schema; unknown keys are dropped.
	 *
	 * @param array<string, mixed> $values Values.
	 * @return array<string, mixed> Everything as now stored.
	 */
	public static function update( array $values ): array {
		$fields = self::fields();
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( $values as $key => $value ) {
			if ( isset( $fields[ $key ] ) ) {
				$stored[ $key ] = self::sanitize( $fields[ $key ], $value );
			}
		}
		update_option( self::OPTION, $stored, true );
		self::$cache = null;
		return self::all();
	}

	/**
	 * Sanitizes one value by its field. Pure apart from WordPress's sanitizers.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Raw value.
	 * @return mixed
	 */
	public static function sanitize( array $field, $value ) {
		switch ( $field['type'] ) {
			case 'bool':
				return in_array( $value, array( true, 1, '1', 'true', 'yes', 'on' ), true );
			case 'int':
				$int = is_numeric( $value ) ? (int) $value : (int) $field['default'];
				return max( (int) ( $field['min'] ?? PHP_INT_MIN ), min( (int) ( $field['max'] ?? PHP_INT_MAX ), $int ) );
			case 'slug':
				$slug = sanitize_title( is_scalar( $value ) ? (string) $value : '' );
				return '' === $slug ? $field['default'] : substr( $slug, 0, 60 );
			case 'choice':
				return in_array( $value, (array) $field['choices'], true ) ? $value : $field['default'];
			case 'multi':
				$picked = is_array( $value ) ? $value : array();
				return array_values( array_filter( (array) $field['choices'], static fn( $choice ): bool => in_array( $choice, $picked, true ) ) );
			case 'time':
				$raw = is_scalar( $value ) ? trim( (string) $value ) : '';
				if ( '' === $raw && ! empty( $field['empty'] ) ) {
					return '';
				}
				return 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $raw ) ? $raw : $field['default'];
			case 'decimal':
				return self::decimal( $field, $value );
			case 'point':
				return self::point( $value );
			case 'lines':
				$lines = is_array( $value ) ? $value : preg_split( '/\R/', is_scalar( $value ) ? (string) $value : '' );
				$lines = array_values( array_filter( array_map( static fn( $l ) => substr( sanitize_text_field( is_scalar( $l ) ? (string) $l : '' ), 0, 190 ), (array) $lines ), static fn( string $l ): bool => '' !== $l ) );
				return array_slice( array_values( array_unique( $lines ) ), 0, (int) ( $field['max'] ?? 50 ) );
			case 'textarea':
				return substr( sanitize_textarea_field( is_scalar( $value ) ? (string) $value : '' ), 0, (int) ( $field['max'] ?? 1000 ) );
			default:
				return substr( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ), 0, 500 );
		}
	}

	/**
	 * Drops the per-request cache (tests, and after another writer changed the option).
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * An exact amount as a decimal string inside the field's bounds, never a float.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Raw value.
	 */
	private static function decimal( array $field, $value ): string {
		$raw = is_scalar( $value ) ? trim( str_replace( ',', '.', (string) $value ) ) : '';
		if ( 1 !== preg_match( '/^\d{1,12}(\.\d{1,4})?$/', $raw ) ) {
			return (string) $field['default'];
		}
		if ( isset( $field['min'] ) && self::compare( $raw, (string) $field['min'] ) < 0 ) {
			$raw = (string) $field['min'];
		}
		if ( isset( $field['max'] ) && self::compare( $raw, (string) $field['max'] ) > 0 ) {
			$raw = (string) $field['max'];
		}
		$raw = ltrim( $raw, '0' );
		$raw = ( '' === $raw || '.' === $raw[0] ) ? '0' . $raw : $raw;
		return str_contains( $raw, '.' ) ? rtrim( rtrim( $raw, '0' ), '.' ) : $raw;
	}

	/**
	 * Compares two non-negative decimal strings without floats.
	 *
	 * @param string $a Left.
	 * @param string $b Right.
	 * @return int -1, 0 or 1.
	 */
	private static function compare( string $a, string $b ): int {
		[ $ai, $af ] = array_pad( explode( '.', $a, 2 ), 2, '' );
		[ $bi, $bf ] = array_pad( explode( '.', $b, 2 ), 2, '' );
		$ai          = ltrim( $ai, '0' );
		$bi          = ltrim( $bi, '0' );
		if ( strlen( $ai ) !== strlen( $bi ) ) {
			return strlen( $ai ) <=> strlen( $bi );
		}
		$len = max( strlen( $af ), strlen( $bf ) );
		return strcmp( $ai . str_pad( $af, $len, '0' ), $bi . str_pad( $bf, $len, '0' ) ) <=> 0;
	}

	/**
	 * A "lat,lng" point with six decimals, or "" when the value is not a point on Earth.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function point( $value ): string {
		$raw = is_scalar( $value ) ? str_replace( ' ', '', (string) $value ) : '';
		if ( 1 !== preg_match( '/^(-?\d{1,3}(?:\.\d+)?),(-?\d{1,3}(?:\.\d+)?)$/', $raw, $m ) ) {
			return '';
		}
		$lat = (float) $m[1];
		$lng = (float) $m[2];
		if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
			return '';
		}
		return sprintf( '%.6F,%.6F', $lat, $lng );
	}
}
