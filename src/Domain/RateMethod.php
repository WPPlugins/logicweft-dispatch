<?php
/**
 * The fulfilment method a shipping rate stands for.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Domain;

/**
 * A shipping rate's fulfilment method, and whether the rate is one of this plugin's own (`lwdispatch_delivery`,
 * `lwdispatch_pickup`) or another shipping method that `lwdispatch_method_of_rate` maps to delivery or pickup. Both
 * get slots; only an own delivery rate is checked against the store's delivery area, because another method decides
 * its own area and price.
 */
final class RateMethod {

	/**
	 * Constructor.
	 *
	 * @param Method $method Fulfilment method.
	 * @param bool   $own    One of this plugin's own shipping methods.
	 */
	public function __construct(
		public readonly Method $method,
		public readonly bool $own
	) {
	}

	/**
	 * Whether checkout checks the delivery address against the store's area: own delivery rates only.
	 */
	public function checks_area(): bool {
		return $this->own && Method::DELIVERY === $this->method;
	}
}
