<?php
/**
 * The Operator App's words, translated.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Operator;

/**
 * Same keys and English text as apps/operator/src/words.ts (written by `pnpm words`; a Vitest test keeps them in
 * step). Built in the user's locale and sent in the config, so the app needs no JavaScript translation files.
 */
final class Words {

	/**
	 * Every word, by key.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
			'screens'            => __( 'Screens', 'logicweft-dispatch' ),
			'noPermission'       => __( 'You cannot open this screen', 'logicweft-dispatch' ),
			'noPermissionText'   => __( 'Your role does not include it. Pick a screen below or ask the store owner.', 'logicweft-dispatch' ),
			'loading'            => __( 'Loading…', 'logicweft-dispatch' ),
			'loadError'          => __( 'This could not be loaded', 'logicweft-dispatch' ),
			'retry'              => __( 'Try again', 'logicweft-dispatch' ),
			'offline'            => __( 'Offline', 'logicweft-dispatch' ),
			'offlineBanner'      => __( 'You are offline. Status changes, handovers and deliveries are saved on this device and sent when the connection returns. Moving an order to another slot needs a connection.', 'logicweft-dispatch' ),
			/* translators: %d: number of changes. */
			'pendingSync'        => __( 'Pending sync: %d', 'logicweft-dispatch' ),
			'pendingRow'         => __( 'Pending sync', 'logicweft-dispatch' ),
			/* translators: %d: number of changes. */
			'synced'             => __( 'Changes synced: %d', 'logicweft-dispatch' ),
			/* translators: %d: number of changes. */
			'syncDropped'        => __( 'Changes not synced because someone else changed the order: %d. Check the board.', 'logicweft-dispatch' ),
			'conflict'           => __( 'Someone else changed this', 'logicweft-dispatch' ),
			'conflictText'       => __( 'The latest state is shown. Check it and try again.', 'logicweft-dispatch' ),
			'actionFailed'       => __( 'That change was not saved', 'logicweft-dispatch' ),
			'needsConnection'    => __( 'This needs a connection. Try again when you are back online.', 'logicweft-dispatch' ),
			'savedOffline'       => __( 'Saved on this device. It will sync when the connection returns.', 'logicweft-dispatch' ),
			'back'               => __( 'Back', 'logicweft-dispatch' ),
			'close'              => __( 'Close', 'logicweft-dispatch' ),
			'cancel'             => __( 'Cancel', 'logicweft-dispatch' ),
			'save'               => __( 'Save', 'logicweft-dispatch' ),
			'search'             => __( 'Search', 'logicweft-dispatch' ),
			'print'              => __( 'Print', 'logicweft-dispatch' ),
			'printAgain'         => __( 'Print again', 'logicweft-dispatch' ),
			'printed'            => __( 'Printed', 'logicweft-dispatch' ),
			'notPrinted'         => __( 'Not printed', 'logicweft-dispatch' ),
			'didItPrint'         => __( 'Did it print?', 'logicweft-dispatch' ),
			'didItPrintText'     => __( 'A browser cannot tell whether the printer printed. Mark it printed once you have the paper.', 'logicweft-dispatch' ),
			'markPrinted'        => __( 'Yes, mark printed', 'logicweft-dispatch' ),
			'printSlips'         => __( 'Print slips', 'logicweft-dispatch' ),
			'printPickList'      => __( 'Print pick list', 'logicweft-dispatch' ),
			'todayTitle'         => __( 'Today', 'logicweft-dispatch' ),
			/* translators: 1: places booked, 2: places in all. */
			'tomorrowLoad'       => __( 'Tomorrow: %1$d of %2$d places booked', 'logicweft-dispatch' ),
			/* translators: 1: a day, e.g. "Friday 20 November", 2: places booked, 3: places in all. */
			'dayLoad'            => __( '%1$s: %2$d of %3$d places booked', 'logicweft-dispatch' ),
			'emptyToday'         => __( 'No orders for this day', 'logicweft-dispatch' ),
			'emptyTodayText'     => __( 'Orders show here under their slot once customers book.', 'logicweft-dispatch' ),
			/* translators: 1: orders booked, 2: capacity. */
			'slotLoad'           => __( '%1$d of %2$d', 'logicweft-dispatch' ),
			'slotFull'           => __( 'Full', 'logicweft-dispatch' ),
			'slotPaused'         => __( 'Paused', 'logicweft-dispatch' ),
			'slotClosed'         => __( 'Closed', 'logicweft-dispatch' ),
			/* translators: %d: number of orders. */
			'orderCount'         => __( 'Orders: %d', 'logicweft-dispatch' ),
			/* translators: %d: number of items. */
			'items'              => __( 'Items: %d', 'logicweft-dispatch' ),
			'alerts'             => __( 'Alerts', 'logicweft-dispatch' ),
			/* translators: %d: number of slots. */
			'alertOverCapacity'  => __( 'Slots over capacity: %d', 'logicweft-dispatch' ),
			/* translators: %d: number of orders. */
			'alertSlotConflict'  => __( 'Orders whose slot filled up before payment: %d', 'logicweft-dispatch' ),
			/* translators: %d: number of orders. */
			'alertNoSlot'        => __( 'Recent orders with no slot saved: %d', 'logicweft-dispatch' ),
			'alertDayNotClosed'  => __( 'A day is not closed yet', 'logicweft-dispatch' ),
			'conflictBadge'      => __( 'Pick a new slot', 'logicweft-dispatch' ),
			/* translators: %s: status name. */
			'nextStatus'         => __( 'Mark %s', 'logicweft-dispatch' ),
			'delivery'           => __( 'Delivery', 'logicweft-dispatch' ),
			'pickup'             => __( 'Pickup', 'logicweft-dispatch' ),
			'stNew'              => __( 'New', 'logicweft-dispatch' ),
			'stPacking'          => __( 'Packing', 'logicweft-dispatch' ),
			'stPacked'           => __( 'Packed', 'logicweft-dispatch' ),
			'stReady'            => __( 'Ready', 'logicweft-dispatch' ),
			'stOut'              => __( 'Out for delivery', 'logicweft-dispatch' ),
			'stCollected'        => __( 'Collected', 'logicweft-dispatch' ),
			'stDelivered'        => __( 'Delivered', 'logicweft-dispatch' ),
			'stNotCollected'     => __( 'Not collected', 'logicweft-dispatch' ),
			'stFailed'           => __( 'Delivery failed', 'logicweft-dispatch' ),
			'stCancelled'        => __( 'Cancelled', 'logicweft-dispatch' ),
			/* translators: %s: order number. */
			'orderTitle'         => __( 'Order #%s', 'logicweft-dispatch' ),
			'customer'           => __( 'Customer', 'logicweft-dispatch' ),
			'call'               => __( 'Call', 'logicweft-dispatch' ),
			'openInMaps'         => __( 'Open in maps', 'logicweft-dispatch' ),
			'address'            => __( 'Address', 'logicweft-dispatch' ),
			'pickupAtStore'      => __( 'Pickup at the store', 'logicweft-dispatch' ),
			'customerNote'       => __( 'Customer note', 'logicweft-dispatch' ),
			'lines'              => __( 'Items', 'logicweft-dispatch' ),
			'history'            => __( 'History', 'logicweft-dispatch' ),
			'noHistory'          => __( 'No changes yet.', 'logicweft-dispatch' ),
			/* translators: 1: previous status, 2: new status. */
			'historyRow'         => __( '%1$s → %2$s', 'logicweft-dispatch' ),
			'moveTo'             => __( 'Change status', 'logicweft-dispatch' ),
			'moveSlot'           => __( 'Move to another slot', 'logicweft-dispatch' ),
			'moveSlotRef'        => __( 'New slot', 'logicweft-dispatch' ),
			'moveForce'          => __( 'Add even though the slot is full', 'logicweft-dispatch' ),
			'moved'              => __( 'Order moved', 'logicweft-dispatch' ),
			'editInAdmin'        => __( 'Open in WooCommerce', 'logicweft-dispatch' ),
			'payment'            => __( 'Payment', 'logicweft-dispatch' ),
			'paid'               => __( 'Paid', 'logicweft-dispatch' ),
			'unpaid'             => __( 'Not paid', 'logicweft-dispatch' ),
			/* translators: %s: amount. */
			'cashDue'            => __( 'Collect %s in cash', 'logicweft-dispatch' ),
			/* translators: %s: amount. */
			'cashCollected'      => __( 'Cash collected: %s', 'logicweft-dispatch' ),
			'total'              => __( 'Total', 'logicweft-dispatch' ),
			/* translators: %s: status name. */
			'statusSaved'        => __( 'Saved: %s', 'logicweft-dispatch' ),
			'pickListTitle'      => __( 'Pick list', 'logicweft-dispatch' ),
			'wholeDay'           => __( 'Whole day', 'logicweft-dispatch' ),
			'slotLabel'          => __( 'Slot', 'logicweft-dispatch' ),
			'qty'                => __( 'Qty', 'logicweft-dispatch' ),
			'product'            => __( 'Product', 'logicweft-dispatch' ),
			'sku'                => __( 'SKU', 'logicweft-dispatch' ),
			'ordersLabel'        => __( 'Orders', 'logicweft-dispatch' ),
			'nothingToPick'      => __( 'Nothing to pick for this slot.', 'logicweft-dispatch' ),
			/* translators: %s: time. */
			'printedAt'          => __( 'Printed at %s', 'logicweft-dispatch' ),
			/* translators: %d: number of slips. */
			'slipsToPrint'       => __( 'Slips not printed: %d', 'logicweft-dispatch' ),
			'handoverTitle'      => __( 'Handover', 'logicweft-dispatch' ),
			'scan'               => __( 'Scan QR code', 'logicweft-dispatch' ),
			'stopScan'           => __( 'Stop camera', 'logicweft-dispatch' ),
			'cameraBlocked'      => __( 'The camera could not start. Type the 4-digit code instead.', 'logicweft-dispatch' ),
			'typeCode'           => __( '4-digit code', 'logicweft-dispatch' ),
			'handOver'           => __( 'Hand over', 'logicweft-dispatch' ),
			/* translators: %s: order number. */
			'handedOver'         => __( 'Handed over: order #%s', 'logicweft-dispatch' ),
			'findByName'         => __( 'Find by name or order number', 'logicweft-dispatch' ),
			/* translators: %d: number of orders. */
			'waiting'            => __( 'Waiting for pickup: %d', 'logicweft-dispatch' ),
			'noneWaiting'        => __( 'No orders are waiting for pickup.', 'logicweft-dispatch' ),
			'markCollected'      => __( 'Mark collected', 'logicweft-dispatch' ),
			'notAPickupCode'     => __( 'That QR code is not a pickup code from this store.', 'logicweft-dispatch' ),
			'deliveriesTitle'    => __( 'Deliveries', 'logicweft-dispatch' ),
			'noDeliveries'       => __( 'No deliveries for this day.', 'logicweft-dispatch' ),
			'markDelivered'      => __( 'Mark delivered', 'logicweft-dispatch' ),
			'markFailed'         => __( 'Delivery failed', 'logicweft-dispatch' ),
			'takeOut'            => __( 'Take out', 'logicweft-dispatch' ),
			'cashAmount'         => __( 'Cash collected', 'logicweft-dispatch' ),
			'deliveryNote'       => __( 'Note (optional)', 'logicweft-dispatch' ),
			'failReason'         => __( 'Why did it fail?', 'logicweft-dispatch' ),
			'failNobodyHome'     => __( 'Nobody home', 'logicweft-dispatch' ),
			'failWrongAddress'   => __( 'Wrong address', 'logicweft-dispatch' ),
			'failRefused'        => __( 'Refused', 'logicweft-dispatch' ),
			'failOther'          => __( 'Other', 'logicweft-dispatch' ),
			'confirmDelivered'   => __( 'Confirm delivered', 'logicweft-dispatch' ),
			'confirmFailed'      => __( 'Confirm failed', 'logicweft-dispatch' ),
			/* translators: %s: order number. */
			'delivered'          => __( 'Delivered: order #%s', 'logicweft-dispatch' ),
			/* translators: %s: order number. */
			'failed'             => __( 'Marked failed: order #%s', 'logicweft-dispatch' ),
			'slotsTitle'         => __( 'Slots', 'logicweft-dispatch' ),
			'pauseMethod'        => __( 'Pause until', 'logicweft-dispatch' ),
			'pauseSlot'          => __( 'Pause slot', 'logicweft-dispatch' ),
			'resume'             => __( 'Resume', 'logicweft-dispatch' ),
			'addClosure'         => __( 'Add a closure', 'logicweft-dispatch' ),
			'closureFrom'        => __( 'From', 'logicweft-dispatch' ),
			'closureTo'          => __( 'Until', 'logicweft-dispatch' ),
			'reason'             => __( 'Reason', 'logicweft-dispatch' ),
			'both'               => __( 'Both', 'logicweft-dispatch' ),
			'pauses'             => __( 'Pauses and closures', 'logicweft-dispatch' ),
			'noPauses'           => __( 'Nothing is paused or closed.', 'logicweft-dispatch' ),
			/* translators: 1: delivery, pickup or both, 2: date and time. */
			'pausedUntil'        => __( '%1$s paused until %2$s', 'logicweft-dispatch' ),
			/* translators: 1: delivery, pickup or both, 2: start, 3: end. */
			'closedFromTo'       => __( '%1$s closed %2$s – %3$s', 'logicweft-dispatch' ),
			'pausedSaved'        => __( 'Paused', 'logicweft-dispatch' ),
			'resumed'            => __( 'Resumed', 'logicweft-dispatch' ),
			'noSlots'            => __( 'No slots with orders on this day.', 'logicweft-dispatch' ),
			/* translators: %s: date. */
			'dcHeading'          => __( 'Close %s', 'logicweft-dispatch' ),
			/* translators: %s: date. */
			'dcClosed'           => __( '%s is closed', 'logicweft-dispatch' ),
			'dcDate'             => __( 'Day', 'logicweft-dispatch' ),
			'reportTitle'        => __( 'Day close report', 'logicweft-dispatch' ),
			'ordersTotal'        => __( 'Orders', 'logicweft-dispatch' ),
			'deliveredLabel'     => __( 'Delivered', 'logicweft-dispatch' ),
			'collectedLabel'     => __( 'Collected', 'logicweft-dispatch' ),
			'notCollectedLabel'  => __( 'Not collected', 'logicweft-dispatch' ),
			'cancelledLabel'     => __( 'Cancelled', 'logicweft-dispatch' ),
			'cashTitle'          => __( 'Cash on delivery', 'logicweft-dispatch' ),
			'cashExpected'       => __( 'Expected', 'logicweft-dispatch' ),
			'cashCollectedLabel' => __( 'Collected', 'logicweft-dispatch' ),
			'cashDifference'     => __( 'Difference', 'logicweft-dispatch' ),
			/* translators: %d: number of orders. */
			'cashMissing'        => __( 'Delivered with no cash recorded: %d', 'logicweft-dispatch' ),
			'money'              => __( 'Money', 'logicweft-dispatch' ),
			'payments'           => __( 'Payments', 'logicweft-dispatch' ),
			'noPayments'         => __( 'No payments for this day.', 'logicweft-dispatch' ),
			'refunds'            => __( 'Refunds', 'logicweft-dispatch' ),
			/* translators: %d: number of orders. */
			'orders'             => __( 'Orders: %d', 'logicweft-dispatch' ),
			'beforeClosing'      => __( 'Before closing', 'logicweft-dispatch' ),
			/* translators: %d: number of orders. */
			'chkOpen'            => __( 'Orders still open: %d', 'logicweft-dispatch' ),
			/* translators: %d: number of orders. */
			'chkNotCollected'    => __( 'Pickups not collected, marked “Not collected” on close: %d', 'logicweft-dispatch' ),
			/* translators: %d: number of orders. */
			'chkCashMissing'     => __( 'Deliveries with no cash recorded: %d', 'logicweft-dispatch' ),
			'chkCashDifference'  => __( 'Cash collected does not match what was expected', 'logicweft-dispatch' ),
			/* translators: %s: date. */
			'carryOver'          => __( 'Note from %s', 'logicweft-dispatch' ),
			'notesLabel'         => __( 'Note for tomorrow', 'logicweft-dispatch' ),
			'notesHint'          => __( 'Shown when the next day is closed.', 'logicweft-dispatch' ),
			'closeDay'           => __( 'Close the day', 'logicweft-dispatch' ),
			'dayClosed'          => __( 'Day closed', 'logicweft-dispatch' ),
			'reopenReason'       => __( 'Reason for reopening', 'logicweft-dispatch' ),
			'reopenHint'         => __( 'Saved in the audit log.', 'logicweft-dispatch' ),
			'reopenDay'          => __( 'Reopen the day', 'logicweft-dispatch' ),
			'dayReopened'        => __( 'Day reopened', 'logicweft-dispatch' ),
			'dcOffline'          => __( 'Closing the day needs a connection.', 'logicweft-dispatch' ),
			'moreTitle'          => __( 'More', 'logicweft-dispatch' ),
			/* translators: %s: user name and role. */
			'signedInAs'         => __( 'Signed in as %s', 'logicweft-dispatch' ),
			'settings'           => __( 'Store settings', 'logicweft-dispatch' ),
			'newOrderSound'      => __( 'Sound on new orders', 'logicweft-dispatch' ),
			'soundOn'            => __( 'On', 'logicweft-dispatch' ),
			'soundOff'           => __( 'Off', 'logicweft-dispatch' ),
			'signOut'            => __( 'Sign out', 'logicweft-dispatch' ),
			/* translators: %d: number of changes. */
			'signOutPending'     => __( 'Changes waiting to sync: %d. Signing out deletes them from this device.', 'logicweft-dispatch' ),
			/* translators: %s: version number. */
			'version'            => __( 'Version %s', 'logicweft-dispatch' ),
			'extras'             => __( 'Extras', 'logicweft-dispatch' ),
			/* translators: %d: number of orders. */
			'newOrders'          => __( 'New orders: %d', 'logicweft-dispatch' ),
		);
	}
}
