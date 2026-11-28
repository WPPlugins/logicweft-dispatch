<?php
/**
 * The demo store's content.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Demo;

/**
 * Products per store type, customers and the order plan, as data. Emails use the reserved example.com domain and
 * phone numbers a range set aside for fiction (01632 960xxx), so the demo never reaches a real person.
 */
final class DemoData {

	/**
	 * Six products for a store type: name, price (decimal string). "other" gets the grocery list.
	 *
	 * @param string $type Store type.
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function products( string $type ): array {
		$lists = array(
			'grocery'   => array(
				array( __( 'Bananas (bunch)', 'logicweft-dispatch' ), '1.80' ),
				array( __( 'Free-range eggs (12)', 'logicweft-dispatch' ), '3.90' ),
				array( __( 'Whole milk (2 l)', 'logicweft-dispatch' ), '1.65' ),
				array( __( 'Sourdough loaf', 'logicweft-dispatch' ), '3.50' ),
				array( __( 'Seasonal vegetable box', 'logicweft-dispatch' ), '18.00' ),
				array( __( 'Ground coffee (250 g)', 'logicweft-dispatch' ), '6.50' ),
			),
			'bakery'    => array(
				array( __( 'Sourdough loaf', 'logicweft-dispatch' ), '4.50' ),
				array( __( 'Butter croissants (4)', 'logicweft-dispatch' ), '6.00' ),
				array( __( 'Cinnamon buns (4)', 'logicweft-dispatch' ), '7.20' ),
				array( __( 'Seeded rye', 'logicweft-dispatch' ), '4.80' ),
				array( __( 'Lemon tart', 'logicweft-dispatch' ), '18.00' ),
				array( __( 'Birthday cake (8 slices)', 'logicweft-dispatch' ), '32.00' ),
			),
			'florist'   => array(
				array( __( 'Seasonal bouquet', 'logicweft-dispatch' ), '35.00' ),
				array( __( 'Twelve red roses', 'logicweft-dispatch' ), '48.00' ),
				array( __( 'Potted orchid', 'logicweft-dispatch' ), '28.00' ),
				array( __( 'Peony bunch', 'logicweft-dispatch' ), '30.00' ),
				array( __( 'Sympathy wreath', 'logicweft-dispatch' ), '75.00' ),
				array( __( 'Glass vase', 'logicweft-dispatch' ), '12.00' ),
			),
			'butcher'   => array(
				array( __( 'Rump steaks (2 × 225 g)', 'logicweft-dispatch' ), '14.00' ),
				array( __( 'Free-range chicken', 'logicweft-dispatch' ), '12.50' ),
				array( __( 'Pork sausages (6)', 'logicweft-dispatch' ), '5.40' ),
				array( __( 'Lamb mince (500 g)', 'logicweft-dispatch' ), '7.20' ),
				array( __( 'Roasting beef (1 kg)', 'logicweft-dispatch' ), '24.00' ),
				array( __( 'Smoked back bacon (300 g)', 'logicweft-dispatch' ), '4.80' ),
			),
			'meal_prep' => array(
				array( __( 'Chicken teriyaki bowl', 'logicweft-dispatch' ), '8.50' ),
				array( __( 'Vegetable chilli', 'logicweft-dispatch' ), '7.50' ),
				array( __( 'Salmon and greens', 'logicweft-dispatch' ), '9.90' ),
				array( __( 'Breakfast oats (5)', 'logicweft-dispatch' ), '12.00' ),
				array( __( 'Weekly plan (10 meals)', 'logicweft-dispatch' ), '75.00' ),
				array( __( 'Protein snack box', 'logicweft-dispatch' ), '6.00' ),
			),
		);
		return $lists[ $type ] ?? $lists['grocery'];
	}

	/**
	 * Customers: first name, last name.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function customers(): array {
		return array(
			array( 'Asha', 'Rao' ),
			array( 'Tom', 'Becker' ),
			array( 'Mei', 'Lin' ),
			array( 'Kwame', 'Mensah' ),
			array( 'Sofia', 'Garcia' ),
			array( 'Liam', 'Byrne' ),
			array( 'Fatima', 'Khan' ),
			array( 'Noah', 'Williams' ),
			array( 'Yuki', 'Tanaka' ),
			array( 'Elena', 'Rossi' ),
			array( 'Omar', 'Haddad' ),
			array( 'Priya', 'Nair' ),
			array( 'Jonas', 'Berg' ),
			array( 'Grace', 'Okafor' ),
			array( 'Lucas', 'Martin' ),
			array( 'Hannah', 'Schmidt' ),
		);
	}

	/**
	 * A customer's demo email.
	 *
	 * @param int $index Customer index.
	 */
	public static function email( int $index ): string {
		$customers = self::customers();
		$customer  = $customers[ $index % count( $customers ) ];
		return strtolower( $customer[0] . '.' . $customer[1] ) . '.demo@example.com';
	}

	/**
	 * A fictional phone number.
	 *
	 * @param int $index Customer index.
	 */
	public static function phone( int $index ): string {
		return sprintf( '01632 960%03d', 100 + $index );
	}

	/**
	 * Street names for delivery addresses (the store's own city and postcode are used with them).
	 *
	 * @return string[]
	 */
	public static function streets(): array {
		return array( 'Mill Lane', 'Station Road', 'Church Street', 'Park Avenue', 'Queen Street', 'Orchard Close', 'Bridge Street', 'Elm Grove' );
	}

	/**
	 * The orders: day (0 today, 1 tomorrow), method, where in the day's slots (0 first … 1 last), the fulfilment
	 * status to bring it to, and whether it is paid in cash on delivery.
	 *
	 * @return array<int, array{day: int, method: string, at: float, status: string, cod: bool}>
	 */
	public static function plan(): array {
		$rows = array(
			array( 0, 'pickup', 0.0, 'collected', false ),
			array( 0, 'pickup', 0.0, 'collected', false ),
			array( 0, 'pickup', 0.25, 'collected', false ),
			array( 0, 'pickup', 0.25, 'ready', false ),
			array( 0, 'pickup', 0.5, 'ready', false ),
			array( 0, 'pickup', 0.5, 'packed', false ),
			array( 0, 'pickup', 0.75, 'packing', false ),
			array( 0, 'pickup', 0.75, 'new', false ),
			array( 0, 'pickup', 1.0, 'new', false ),
			array( 0, 'delivery', 0.0, 'delivered', true ),
			array( 0, 'delivery', 0.0, 'delivered', false ),
			array( 0, 'delivery', 0.34, 'delivered', false ),
			array( 0, 'delivery', 0.34, 'out', false ),
			array( 0, 'delivery', 0.67, 'out', true ),
			array( 0, 'delivery', 0.67, 'packed', false ),
			array( 0, 'delivery', 1.0, 'packing', false ),
			array( 0, 'delivery', 1.0, 'new', false ),
			array( 1, 'pickup', 0.0, 'new', false ),
			array( 1, 'pickup', 0.5, 'new', false ),
			array( 1, 'pickup', 1.0, 'new', false ),
			array( 1, 'delivery', 0.0, 'new', false ),
			array( 1, 'delivery', 0.5, 'new', true ),
			array( 1, 'delivery', 1.0, 'new', false ),
		);
		return array_map(
			static fn( array $r ): array => array(
				'day'    => $r[0],
				'method' => $r[1],
				'at'     => $r[2],
				'status' => $r[3],
				'cod'    => $r[4],
			),
			$rows
		);
	}

	/**
	 * The statuses an order passes through to reach a target, after New.
	 *
	 * @param string $method "delivery" or "pickup".
	 * @param string $target Target status.
	 * @return string[]
	 */
	public static function path( string $method, string $target ): array {
		$path = 'pickup' === $method ? array( 'packing', 'packed', 'ready', 'collected' ) : array( 'packing', 'packed', 'out', 'delivered' );
		$at   = array_search( $target, $path, true );
		return false === $at ? array() : array_slice( $path, 0, (int) $at + 1 );
	}

	/**
	 * The slot index for a position in a day's slots.
	 *
	 * @param float $at    Position, 0 (first) to 1 (last).
	 * @param int   $count Slots that day.
	 */
	public static function slot_index( float $at, int $count ): int {
		return $count < 1 ? -1 : (int) round( max( 0.0, min( 1.0, $at ) ) * ( $count - 1 ) );
	}
}
