<?php
/**
 * Order meta keys.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Domain;

/**
 * The keys LogicWeft Dispatch keeps on a WooCommerce order. Read and write them only through `WC_Order` CRUD
 * (`get_meta()`, `update_meta_data()`, `save()`) and `wc_get_orders()` meta queries, so HPOS and the older storage
 * both work. Times are UTC `Y-m-d H:i:s`; money is a decimal string. The leading underscore keeps them out of the
 * order screen's custom fields box.
 */
final class OrderMeta {

	public const METHOD         = '_lwdispatch_method';
	public const SLOT_START     = '_lwdispatch_slot_start';
	public const SLOT_END       = '_lwdispatch_slot_end';
	public const SLOT_DATE      = '_lwdispatch_slot_date';
	public const SLOT_LABEL     = '_lwdispatch_slot_label';
	public const LOAD_ID        = '_lwdispatch_load_id';
	public const STATUS         = '_lwdispatch_status';
	public const STATUS_AT      = '_lwdispatch_status_at';
	public const PICKUP_CODE    = '_lwdispatch_pickup_code_hash';
	public const PICKUP_TOKEN   = '_lwdispatch_pickup_token_hash';
	public const HANDLED_BY     = '_lwdispatch_handled_by';
	public const CASH_COLLECTED = '_lwdispatch_cash_collected';
	public const SLOT_CONFLICT  = '_lwdispatch_slot_conflict';
	public const PRINTED_SLIP   = '_lwdispatch_printed_slip';
	public const VERSION        = '_lwdispatch_version';
	public const SLOT_BOOKED    = '_lwdispatch_slot_booked';

	/**
	 * Every key, for the privacy exporter and eraser.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array_values( ( new \ReflectionClass( self::class ) )->getConstants() );
	}
}
