<?php
/**
 * The site checks that fail or need attention, in words.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Setup;

/**
 * Words and links for the readiness checks (the core's and Checks::store()). Only a check that fails, or WooCommerce's
 * own Local Pickup being on, becomes a row: one sentence saying what it means for the store and a link to the screen
 * that fixes it. A check that passes prints nothing.
 */
final class ReadinessRows {

	/**
	 * The checks about the site itself: the only ones the wizard's first step shows, as the store's own (hours,
	 * shipping zones) are what the next steps set.
	 */
	private const SITE = array( 'woocommerce', 'wordpress', 'php', 'permalinks', 'coming_soon', 'shipping' );

	/**
	 * The rows to show, in check order.
	 *
	 * @param bool $site_only Only the checks about the site itself.
	 * @return array<int, array{id: string, blocking: bool, label: string, text: string, url: string, link: string}>
	 */
	public static function rows( bool $site_only ): array {
		$rows = array();
		foreach ( Setup::readiness()->checks() as $check ) {
			$id = (string) $check['id'];
			if ( $site_only && ! in_array( $id, self::SITE, true ) ) {
				continue;
			}
			$attention = 'wc_pickup' === $id && 'on' === ( $check['data']['state'] ?? '' );
			if ( false !== $check['ok'] && ! $attention ) {
				continue;
			}
			$rows[] = array(
				'id'       => $id,
				'blocking' => false === $check['ok'],
			) + self::words( $id, $check['data'] );
		}
		return $rows;
	}

	/**
	 * Whether no check fails (Local Pickup being on is information, not a failure).
	 */
	public static function ready(): bool {
		return Setup::readiness()->ready();
	}

	/**
	 * Prints the rows as a table, or a line saying all is well.
	 *
	 * @param bool   $site_only Only the checks about the site itself.
	 * @param string $all_clear What to say when there is no row; empty for nothing.
	 */
	public static function render( bool $site_only, string $all_clear = '' ): void {
		$rows = self::rows( $site_only );
		if ( array() === $rows ) {
			if ( '' !== $all_clear ) {
				echo '<p class="lwdispatch-checks-clear">' . esc_html( $all_clear ) . '</p>';
			}
			return;
		}
		echo '<table class="widefat striped lwdispatch-checks" style="max-width:900px;margin-bottom:16px"><caption class="screen-reader-text">' . esc_html__( 'Site checks', 'logicweft-dispatch' ) . '</caption><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><th scope="row">' . esc_html( $row['label'] ) . '</th><td>' . esc_html( $row['text'] );
			if ( '' !== $row['url'] ) {
				echo ' <a href="' . esc_url( $row['url'] ) . '">' . esc_html( $row['link'] ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * A check's label, its sentence and where to fix it.
	 *
	 * @param string               $id   Check id.
	 * @param array<string, mixed> $data What the check found.
	 * @return array{label: string, text: string, url: string, link: string}
	 */
	private static function words( string $id, array $data ): array {
		$runs  = (string) ( $data['version'] ?? '' );
		$needs = (string) ( $data['minimum'] ?? '' );
		$all   = array(
			'woocommerce'    => array(
				__( 'WooCommerce version', 'logicweft-dispatch' ),
				/* translators: 1: running WooCommerce version, 2: required version. */
				sprintf( __( 'This site runs WooCommerce %1$s. LogicWeft Dispatch needs %2$s or later.', 'logicweft-dispatch' ), $runs, $needs ),
				admin_url( 'plugins.php' ),
				__( 'Update WooCommerce', 'logicweft-dispatch' ),
			),
			'wordpress'      => array(
				__( 'WordPress version', 'logicweft-dispatch' ),
				/* translators: 1: running WordPress version, 2: required version. */
				sprintf( __( 'This site runs WordPress %1$s. LogicWeft Dispatch needs %2$s or later.', 'logicweft-dispatch' ), $runs, $needs ),
				admin_url( 'update-core.php' ),
				__( 'Update WordPress', 'logicweft-dispatch' ),
			),
			'php'            => array(
				__( 'PHP version', 'logicweft-dispatch' ),
				/* translators: 1: running PHP version, 2: required version. */
				sprintf( __( 'This site runs PHP %1$s. LogicWeft Dispatch needs %2$s or later. Your host can change it.', 'logicweft-dispatch' ), $runs, $needs ),
				'',
				'',
			),
			'permalinks'     => array(
				__( 'Pretty permalinks', 'logicweft-dispatch' ),
				__( 'Permalinks are set to Plain, so the Operator App cannot open. Choose any other structure.', 'logicweft-dispatch' ),
				admin_url( 'options-permalink.php' ),
				__( 'Open Settings → Permalinks', 'logicweft-dispatch' ),
			),
			'coming_soon'    => array(
				__( 'Store visible to visitors', 'logicweft-dispatch' ),
				__( 'Your store is in WooCommerce\'s "Coming soon" mode, so visitors cannot order yet.', 'logicweft-dispatch' ),
				admin_url( 'admin.php?page=wc-settings&tab=site-visibility' ),
				__( 'Open site visibility', 'logicweft-dispatch' ),
			),
			'shipping'       => array(
				__( 'Shipping in WooCommerce', 'logicweft-dispatch' ),
				__( 'Shipping is switched off in WooCommerce, so checkout offers no delivery or pickup. Under "Shipping location(s)", choose where you ship.', 'logicweft-dispatch' ),
				admin_url( 'admin.php?page=wc-settings&tab=general' ),
				__( 'Open WooCommerce general settings', 'logicweft-dispatch' ),
			),
			'hours_delivery' => array(
				__( 'Weekly hours for delivery', 'logicweft-dispatch' ),
				__( 'Delivery has no weekly hours yet, so checkout offers no delivery times.', 'logicweft-dispatch' ),
				admin_url( 'admin.php?page=lwdispatch-slot-rules' ),
				__( 'Add weekly hours', 'logicweft-dispatch' ),
			),
			'hours_pickup'   => array(
				__( 'Weekly hours for pickup', 'logicweft-dispatch' ),
				__( 'Pickup has no weekly hours yet, so checkout offers no pickup times.', 'logicweft-dispatch' ),
				admin_url( 'admin.php?page=lwdispatch-slot-rules' ),
				__( 'Add weekly hours', 'logicweft-dispatch' ),
			),
			'zone_delivery'  => array(
				__( 'Delivery in a shipping zone', 'logicweft-dispatch' ),
				__( 'Delivery is in no WooCommerce shipping zone, so checkout does not offer it. Add it to the zone that covers your customers.', 'logicweft-dispatch' ),
				admin_url( 'admin.php?page=wc-settings&tab=shipping' ),
				__( 'Open shipping zones', 'logicweft-dispatch' ),
			),
			'zone_pickup'    => array(
				__( 'Pickup in a shipping zone', 'logicweft-dispatch' ),
				__( 'Pickup is in no WooCommerce shipping zone, so checkout does not offer it. Add it to the zone that covers your customers.', 'logicweft-dispatch' ),
				admin_url( 'admin.php?page=wc-settings&tab=shipping' ),
				__( 'Open shipping zones', 'logicweft-dispatch' ),
			),
			'methods'        => array(
				__( 'Delivery or pickup switched on', 'logicweft-dispatch' ),
				__( 'Delivery and pickup are both switched off, so checkout offers no time slots.', 'logicweft-dispatch' ),
				SetupPage::url( 'methods' ),
				__( 'Switch one on', 'logicweft-dispatch' ),
			),
			'wc_pickup'      => array(
				__( 'WooCommerce\'s own Local Pickup', 'logicweft-dispatch' ),
				__( 'WooCommerce\'s own Local Pickup is on as well. Customers who pick up through it get no time slot.', 'logicweft-dispatch' ),
				admin_url( 'admin.php?page=wc-settings&tab=shipping&section=pickup_location' ),
				__( 'Open Local pickup settings', 'logicweft-dispatch' ),
			),
		);
		$words = $all[ $id ] ?? array( $id, __( 'This check needs attention.', 'logicweft-dispatch' ), '', '' );
		return array(
			'label' => $words[0],
			'text'  => $words[1],
			'url'   => $words[2],
			'link'  => $words[3],
		);
	}
}
