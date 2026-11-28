<?php
/**
 * Words for the admin app.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots\Admin;

/**
 * Every word apps/admin shows, translated here and passed in its config. Placeholders (%s, %d) are filled in by the
 * app. apps/admin/src/strings.test.ts keeps these keys equal to the ones the app uses.
 */
final class AdminStrings {

	/**
	 * Key => translated text.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
			// Shared.
			'actions'              => __( 'Actions', 'logicweft-dispatch' ),
			'cancel'               => __( 'Cancel', 'logicweft-dispatch' ),
			'close'                => __( 'Close', 'logicweft-dispatch' ),
			'conflict'             => __( 'Someone else changed this. Reload to see the latest version, then make your change again.', 'logicweft-dispatch' ),
			'conflictTitle'        => __( 'Someone else changed this', 'logicweft-dispatch' ),
			'delete'               => __( 'Delete', 'logicweft-dispatch' ),
			'delivery'             => __( 'Delivery', 'logicweft-dispatch' ),
			'edit'                 => __( 'Edit', 'logicweft-dispatch' ),
			'error'                => __( 'Something went wrong. Try again.', 'logicweft-dispatch' ),
			'error_invalid'        => __( 'Check this value.', 'logicweft-dispatch' ),
			'error_order'          => __( 'This must be after the start.', 'logicweft-dispatch' ),
			'error_overlap'        => __( 'This overlaps another window on the same day.', 'logicweft-dispatch' ),
			'error_past'           => __( 'Choose a time in the future.', 'logicweft-dispatch' ),
			'error_range'          => __( 'This is out of range.', 'logicweft-dispatch' ),
			'error_required'       => __( 'This is required.', 'logicweft-dispatch' ),
			'error_too_long'       => __( 'The window is shorter than one slot.', 'logicweft-dispatch' ),
			'loadFailed'           => __( 'This screen could not load', 'logicweft-dispatch' ),
			'loading'              => __( 'Loading…', 'logicweft-dispatch' ),
			'method'               => __( 'Method', 'logicweft-dispatch' ),
			'pickup'               => __( 'Pickup', 'logicweft-dispatch' ),
			'reloadLatest'         => __( 'Reload the latest version', 'logicweft-dispatch' ),
			'retry'                => __( 'Try again', 'logicweft-dispatch' ),
			'saveFailed'           => __( 'Not saved', 'logicweft-dispatch' ),
			// Slot rules.
			'addWindow'            => __( 'Add opening window', 'logicweft-dispatch' ),
			'capacityHint'         => __( 'Also applies to slots in the future that already have orders. Orders already placed stay in their slot.', 'logicweft-dispatch' ),
			'closes'               => __( 'Closes', 'logicweft-dispatch' ),
			'confirmDeleteWindow'  => __( 'Delete this opening window? Orders already placed keep their slot.', 'logicweft-dispatch' ),
			'day'                  => __( 'Day', 'logicweft-dispatch' ),
			'days'                 => __( 'Days', 'logicweft-dispatch' ),
			'editWindow'           => __( 'Edit opening window', 'logicweft-dispatch' ),
			'hours'                => __( 'Hours', 'logicweft-dispatch' ),
			/* translators: %d: minutes. */
			'minutes'              => __( '%d min', 'logicweft-dispatch' ),
			'noWindows'            => __( 'No opening windows yet', 'logicweft-dispatch' ),
			'noWindowsHint'        => __( 'Customers see no slots for this method until you add a window.', 'logicweft-dispatch' ),
			'off'                  => __( 'off', 'logicweft-dispatch' ),
			'opens'                => __( 'Opens', 'logicweft-dispatch' ),
			'ordersPerSlot'        => __( 'Orders per slot', 'logicweft-dispatch' ),
			'pickDays'             => __( 'Choose at least one day.', 'logicweft-dispatch' ),
			/* translators: %s: time zone name, e.g. Europe/London. */
			'rulesIntro'           => __( 'Each window is split into slots of the length you choose. Times are in the store’s time zone (%s), so clock changes never move a slot.', 'logicweft-dispatch' ),
			'saveWindow'           => __( 'Save window', 'logicweft-dispatch' ),
			'slotLength'           => __( 'Slot length', 'logicweft-dispatch' ),
			'slotLengthMinutes'    => __( 'Slot length (minutes)', 'logicweft-dispatch' ),
			'slots'                => __( 'Slots', 'logicweft-dispatch' ),
			'windowDeleted'        => __( 'Opening window deleted.', 'logicweft-dispatch' ),
			'windowOn'             => __( 'Offer slots in this window', 'logicweft-dispatch' ),
			'windowSaved'          => __( 'Opening window saved.', 'logicweft-dispatch' ),
			// Closures.
			'addClosure'           => __( 'Add closure', 'logicweft-dispatch' ),
			'bothMethods'          => __( 'Delivery and pickup', 'logicweft-dispatch' ),
			'closed'               => __( 'Closed', 'logicweft-dispatch' ),
			'closedFor'            => __( 'Closed for', 'logicweft-dispatch' ),
			'closureDeleted'       => __( 'Closure deleted.', 'logicweft-dispatch' ),
			'closureSaved'         => __( 'Closure saved.', 'logicweft-dispatch' ),
			/* translators: %s: time zone name. */
			'closuresIntro'        => __( 'Holidays and other times with no slots, plus pauses set from the Operator App. Times are in the store’s time zone (%s).', 'logicweft-dispatch' ),
			'confirmDeleteClosure' => __( 'Delete this closure? Its slots open again.', 'logicweft-dispatch' ),
			'confirmResume'        => __( 'End this pause now?', 'logicweft-dispatch' ),
			'editClosure'          => __( 'Edit closure', 'logicweft-dispatch' ),
			'firstDay'             => __( 'First day', 'logicweft-dispatch' ),
			'from'                 => __( 'From', 'logicweft-dispatch' ),
			'lastDay'              => __( 'Last day', 'logicweft-dispatch' ),
			'noClosures'           => __( 'No closures or pauses coming up.', 'logicweft-dispatch' ),
			'pauseEnded'           => __( 'Pause ended.', 'logicweft-dispatch' ),
			'paused'               => __( 'Paused', 'logicweft-dispatch' ),
			'reason'               => __( 'Reason', 'logicweft-dispatch' ),
			'reasonHint'           => __( 'For staff only, for example “Bank holiday”.', 'logicweft-dispatch' ),
			'resumeNow'            => __( 'End pause', 'logicweft-dispatch' ),
			'saveClosure'          => __( 'Save closure', 'logicweft-dispatch' ),
			'type'                 => __( 'Type', 'logicweft-dispatch' ),
			'until'                => __( 'Until', 'logicweft-dispatch' ),
			'wholeDays'            => __( 'Whole days', 'logicweft-dispatch' ),
			// Delivery area.
			'areaIntro'            => __( 'Where you deliver, the delivery fee and the minimum order. Add the Dispatch delivery method to a WooCommerce shipping zone as well.', 'logicweft-dispatch' ),
			'areaSaved'            => __( 'Delivery area saved.', 'logicweft-dispatch' ),
			'areaType'             => __( 'Delivery area', 'logicweft-dispatch' ),
			/* translators: %s: the postcodes that are not valid, comma separated. */
			'badPostcodes'         => __( 'These are not postcodes: %s', 'logicweft-dispatch' ),
			'deliveryFee'          => __( 'Delivery fee', 'logicweft-dispatch' ),
			'distanceFromStore'    => __( 'Distance from the store', 'logicweft-dispatch' ),
			'locating'             => __( 'Finding this device’s location…', 'logicweft-dispatch' ),
			'locationUnavailable'  => __( 'This browser could not share its location. Type the latitude and longitude instead.', 'logicweft-dispatch' ),
			'minimumOrder'         => __( 'Minimum order for delivery', 'logicweft-dispatch' ),
			'minimumOrderHint'     => __( '0 means no minimum.', 'logicweft-dispatch' ),
			'postcodeList'         => __( 'Postcode list', 'logicweft-dispatch' ),
			'postcodes'            => __( 'Postcodes', 'logicweft-dispatch' ),
			'postcodesHint'        => __( 'One per line. SW1* covers every postcode starting SW1; 90210...90299 covers a range. Leave empty to deliver wherever your WooCommerce shipping zones allow.', 'logicweft-dispatch' ),
			'radiusCustomerHint'   => __( 'At checkout customers share their location from their browser so the distance can be checked. No map or address lookup service is used.', 'logicweft-dispatch' ),
			'radiusKm'             => __( 'Distance (km)', 'logicweft-dispatch' ),
			'saveArea'             => __( 'Save delivery area', 'logicweft-dispatch' ),
			'storeLocation'        => __( 'Store location', 'logicweft-dispatch' ),
			'storeLocationHint'    => __( 'Latitude and longitude, for example 51.5007,-0.1246.', 'logicweft-dispatch' ),
			'useMyLocation'        => __( 'Use this device’s location', 'logicweft-dispatch' ),
			// Settings.
			'areaElsewhere'        => __( 'The delivery area, fee and minimum order are on their own screen.', 'logicweft-dispatch' ),
			'editArea'             => __( 'Edit the delivery area', 'logicweft-dispatch' ),
			'noSettings'           => __( 'Nothing to set on this tab.', 'logicweft-dispatch' ),
			'saveSettings'         => __( 'Save settings', 'logicweft-dispatch' ),
			'settingsSaved'        => __( 'Settings saved.', 'logicweft-dispatch' ),
			'settingsTabs'         => __( 'Settings sections', 'logicweft-dispatch' ),
			/* translators: %d: number of changed settings. */
			'unsaved'              => __( '%d unsaved changes', 'logicweft-dispatch' ),
		);
	}
}
