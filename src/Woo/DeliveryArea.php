<?php
/**
 * Whether an address is inside the delivery area.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Woo;

/**
 * The delivery method and checkout validation ask this whether a destination can have a delivery. StoreAreaCheck
 * answers from the store's area (Area\StoreArea).
 */
interface DeliveryArea {

	/**
	 * True inside the area, false outside, null when it cannot tell yet (a radius area without the customer's
	 * location).
	 *
	 * @param array<string, mixed> $destination WooCommerce package destination (country, state, postcode, city).
	 * @param string|null          $point       Customer location "lat,lng" from "Use my location", or null.
	 */
	public function covers( array $destination, ?string $point ): ?bool;

	/**
	 * Whether the area needs the customer's location (a radius area).
	 */
	public function needs_point(): bool;
}
