<?php
/**
 * Words for the settings schema.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots\Admin;

use LogicWeft\Dispatch\Settings\Settings;

/**
 * Labels, help text and choice labels for every core setting, so the Settings screen renders the schema with
 * translated words. A field an add-on adds may carry its own `label`, `help` and `choice_labels`; otherwise its key is
 * shown in sentence case. The delivery-area fields are edited on the Delivery area screen (`screen: area`).
 */
final class SettingsLabels {

	/**
	 * Settings the Delivery area screen edits.
	 */
	public const AREA_KEYS = array(
		Settings::AREA_TYPE,
		Settings::AREA_POSTCODES,
		Settings::AREA_RADIUS_KM,
		Settings::STORE_POINT,
		Settings::DELIVERY_FEE,
		Settings::MIN_ORDER,
	);

	/**
	 * One field for the Settings screen.
	 *
	 * @param string               $key   Setting key.
	 * @param array<string, mixed> $field Schema field.
	 * @return array<string, mixed>
	 */
	public static function describe( string $key, array $field ): array {
		$words   = self::core()[ $key ] ?? array();
		$labels  = (array) ( $field['choice_labels'] ?? array() ) + self::choices();
		$choices = array();
		foreach ( (array) ( $field['choices'] ?? array() ) as $choice ) {
			$choice    = (string) $choice;
			$choices[] = array(
				'value' => $choice,
				'label' => (string) ( $labels[ $choice ] ?? ucfirst( str_replace( array( '_', '-' ), ' ', $choice ) ) ),
			);
		}
		return array_filter(
			array(
				'key'     => $key,
				'type'    => (string) ( $field['type'] ?? 'text' ),
				'tab'     => (string) ( $field['tab'] ?? 'general' ),
				'default' => $field['default'] ?? null,
				'min'     => $field['min'] ?? null,
				'max'     => $field['max'] ?? null,
				'empty'   => empty( $field['empty'] ) ? null : true,
				'choices' => array() === $choices ? null : $choices,
				'label'   => (string) ( $field['label'] ?? $words[0] ?? ucfirst( str_replace( '_', ' ', $key ) ) ),
				'help'    => (string) ( $field['help'] ?? $words[1] ?? '' ),
				'screen'  => in_array( $key, self::AREA_KEYS, true ) ? 'area' : null,
			),
			static fn( $v ): bool => null !== $v
		);
	}

	/**
	 * Core fields: key => [label, help].
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function core(): array {
		return array(
			Settings::STORE_TYPE               => array( __( 'Store type', 'logicweft-dispatch' ), __( 'What you sell. The setup wizard uses it to suggest slot times.', 'logicweft-dispatch' ) ),
			Settings::PUBLIC_RATE_LIMIT        => array( __( 'Slot requests per visitor (10 minutes)', 'logicweft-dispatch' ), __( 'Protects checkout from abuse. 0 turns the limit off.', 'logicweft-dispatch' ) ),
			Settings::DELETE_DATA_ON_UNINSTALL => array( __( 'Delete all data on uninstall', 'logicweft-dispatch' ), __( 'Removes slot rules, closures, holds and settings when the plugin is deleted. WooCommerce orders stay.', 'logicweft-dispatch' ) ),
			Settings::DAYS_AHEAD               => array( __( 'Days ahead customers can choose', 'logicweft-dispatch' ), __( 'Days after today. 0 offers today only.', 'logicweft-dispatch' ) ),
			Settings::HOLD_MINUTES             => array( __( 'Hold a slot during checkout (minutes)', 'logicweft-dispatch' ), __( 'How long a chosen slot stays reserved while the customer pays.', 'logicweft-dispatch' ) ),
			Settings::REQUIRE_SLOT             => array( __( 'Require a slot at checkout', 'logicweft-dispatch' ), __( 'Customers cannot place a delivery or pickup order without choosing a slot.', 'logicweft-dispatch' ) ),
			Settings::PRESELECT_SLOT           => array( __( 'Pre-select the earliest available time', 'logicweft-dispatch' ), __( 'At checkout, the earliest time that fits the basket is chosen and held for the customer, who can still choose another. A time the customer chose is never changed.', 'logicweft-dispatch' ) ),
			Settings::BOOKED_STATUSES          => array( __( 'Order statuses that keep their slot', 'logicweft-dispatch' ), __( 'An order in one of these statuses holds its place in the slot.', 'logicweft-dispatch' ) ),
			Settings::DEFAULT_SLOT_MINUTES     => array( __( 'Slot length for new windows (minutes)', 'logicweft-dispatch' ), __( 'The starting value when you add an opening window.', 'logicweft-dispatch' ) ),
			Settings::DEFAULT_CAPACITY         => array( __( 'Orders per slot for new windows', 'logicweft-dispatch' ), __( 'The starting value when you add an opening window.', 'logicweft-dispatch' ) ),
			Settings::DELIVERY_ENABLED         => array( __( 'Offer delivery', 'logicweft-dispatch' ), __( 'Add the Dispatch delivery method to a WooCommerce shipping zone too.', 'logicweft-dispatch' ) ),
			Settings::DELIVERY_LEAD_MINUTES    => array( __( 'Delivery lead time (minutes)', 'logicweft-dispatch' ), __( 'The earliest delivery slot starts at least this long after the order.', 'logicweft-dispatch' ) ),
			Settings::DELIVERY_CUTOFF          => array( __( 'Same-day delivery cut-off', 'logicweft-dispatch' ), __( 'After this time no delivery slots are offered for today. Leave empty for no cut-off.', 'logicweft-dispatch' ) ),
			Settings::AREA_TYPE                => array( __( 'Delivery area', 'logicweft-dispatch' ), __( 'A list of postcodes or a distance from the store.', 'logicweft-dispatch' ) ),
			Settings::AREA_POSTCODES           => array( __( 'Postcodes', 'logicweft-dispatch' ), __( 'One per line. Use SW1* for every postcode starting SW1 and 90210...90299 for a range.', 'logicweft-dispatch' ) ),
			Settings::AREA_RADIUS_KM           => array( __( 'Distance from the store (km)', 'logicweft-dispatch' ), '' ),
			Settings::STORE_POINT              => array( __( 'Store location', 'logicweft-dispatch' ), __( 'Latitude and longitude, for example 51.5007,-0.1246.', 'logicweft-dispatch' ) ),
			Settings::DELIVERY_FEE             => array( __( 'Delivery fee', 'logicweft-dispatch' ), '' ),
			Settings::MIN_ORDER                => array( __( 'Minimum order for delivery', 'logicweft-dispatch' ), __( '0 means no minimum.', 'logicweft-dispatch' ) ),
			Settings::PICKUP_ENABLED           => array( __( 'Offer pickup', 'logicweft-dispatch' ), __( 'Customers collect at the store address in WooCommerce settings.', 'logicweft-dispatch' ) ),
			Settings::PICKUP_LEAD_MINUTES      => array( __( 'Pickup lead time (minutes)', 'logicweft-dispatch' ), __( 'The earliest pickup slot starts at least this long after the order.', 'logicweft-dispatch' ) ),
			Settings::PICKUP_CUTOFF            => array( __( 'Same-day pickup cut-off', 'logicweft-dispatch' ), __( 'After this time no pickup slots are offered for today. Leave empty for no cut-off.', 'logicweft-dispatch' ) ),
			Settings::PICKUP_INSTRUCTIONS      => array( __( 'Pickup instructions', 'logicweft-dispatch' ), __( 'Shown at checkout and in the ready-for-pickup email.', 'logicweft-dispatch' ) ),
			Settings::QUIET_HOURS_START        => array( __( 'Quiet hours start', 'logicweft-dispatch' ), __( 'Customer emails wait until quiet hours end. Leave both empty to send at any time.', 'logicweft-dispatch' ) ),
			Settings::QUIET_HOURS_END          => array( __( 'Quiet hours end', 'logicweft-dispatch' ), '' ),
			Settings::APP_SLUG                 => array( __( 'Operator App address', 'logicweft-dispatch' ), __( 'The part after your site address, for example dispatch-app.', 'logicweft-dispatch' ) ),
			Settings::NEW_ORDER_SOUND          => array( __( 'Sound on new orders', 'logicweft-dispatch' ), __( 'The Today board plays a sound when an order arrives.', 'logicweft-dispatch' ) ),
			Settings::COMPLETE_ON_HANDOVER     => array( __( 'Complete the order on handover', 'logicweft-dispatch' ), __( 'Sets the WooCommerce order to Completed when it is delivered or collected.', 'logicweft-dispatch' ) ),
		);
	}

	/**
	 * Choice labels.
	 *
	 * @return array<string, string>
	 */
	public static function choices(): array {
		$out = array(
			'grocery'   => __( 'Grocery', 'logicweft-dispatch' ),
			'bakery'    => __( 'Bakery', 'logicweft-dispatch' ),
			'florist'   => __( 'Florist', 'logicweft-dispatch' ),
			'butcher'   => __( 'Butcher', 'logicweft-dispatch' ),
			'meal_prep' => __( 'Meal prep', 'logicweft-dispatch' ),
			'other'     => __( 'Other', 'logicweft-dispatch' ),
			'postcode'  => __( 'Postcode list', 'logicweft-dispatch' ),
			'radius'    => __( 'Distance from the store', 'logicweft-dispatch' ),
		);
		foreach ( Settings::BOOKABLE_STATUSES as $status ) {
			$out[ $status ] = function_exists( 'wc_get_order_status_name' ) ? (string) wc_get_order_status_name( $status ) : ucfirst( str_replace( '-', ' ', $status ) );
		}
		return $out;
	}
}
