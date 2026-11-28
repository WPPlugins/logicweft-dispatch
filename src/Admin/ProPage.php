<?php
/**
 * The "Dispatch Pro" page.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Admin;

use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Install\Roles;

/**
 * The plugin's one Pro page (WordPress.org guideline 11): a submenu under Dispatch with a short list of what the
 * separate Pro plugin adds and one link to logicweft.com. No prices, remote images, tracking or notices; nothing
 * else in this plugin mentions Pro. Hidden when Pro is active or when `lwdispatch_show_pro_page` returns false.
 * The list names only what Pro 1.0 is planned to ship (docs/spec.md); a line comes off if it does not ship.
 */
final class ProPage {

	public const SLUG = 'lwdispatch-pro';

	public const URL = 'https://logicweft.com/pricing';

	/**
	 * Hooks the submenu (late, so it is the last entry under Dispatch).
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add' ), 99 );
	}

	/**
	 * Whether the page shows: not when LogicWeft Dispatch Pro is active.
	 */
	public static function visible(): bool {
		$show = ! class_exists( '\\LogicWeft\\DispatchPro\\Plugin' );
		/**
		 * Whether to show the Dispatch → Dispatch Pro page. False hides it, e.g. for an agency's client sites.
		 *
		 * @since 0.1.0
		 * @param bool $show True unless LogicWeft Dispatch Pro is active.
		 */
		return (bool) apply_filters( 'lwdispatch_show_pro_page', $show ); // Hooks::SHOW_PRO_PAGE.
	}

	/**
	 * Adds the submenu.
	 */
	public static function add(): void {
		if ( ! self::visible() ) {
			return;
		}
		add_submenu_page(
			Api::MENU_SLUG,
			__( 'LogicWeft Dispatch Pro', 'logicweft-dispatch' ),
			__( 'Dispatch Pro', 'logicweft-dispatch' ),
			Roles::CAP_MANAGE_SETTINGS,
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * What Pro adds: title => one line.
	 *
	 * @return array<string, string>
	 */
	public static function features(): array {
		return array(
			__( 'Paid and express slots', 'logicweft-dispatch' ) => __( 'Charge for evening, same-day or one-hour slots, with higher prices on busy days.', 'logicweft-dispatch' ),
			__( 'Delivery zones and fees', 'logicweft-dispatch' ) => __( 'Zones drawn on a map, by radius or by postcode, each with its own fee, free-delivery threshold, minimum order and slots.', 'logicweft-dispatch' ),
			__( 'Driver app', 'logicweft-dispatch' )    => __( 'Assign deliveries to drivers, plan the stop order, take proof of delivery and balance cash per driver.', 'logicweft-dispatch' ),
			__( 'Product rules', 'logicweft-dispatch' ) => __( 'Lead times and daily limits per product or category, and products that are pickup-only or delivery-only.', 'logicweft-dispatch' ),
		);
	}

	/**
	 * Renders the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( Roles::CAP_MANAGE_SETTINGS ) ) {
			return;
		}
		echo '<div class="wrap lwdispatch-admin lwdispatch-pro-page">';
		echo '<h1>' . esc_html__( 'LogicWeft Dispatch Pro', 'logicweft-dispatch' ) . '</h1>';
		echo '<p>' . esc_html__( 'LogicWeft Dispatch is complete on its own. Pro is a separate, paid plugin for stores that want to charge for slots or run several drivers. It adds:', 'logicweft-dispatch' ) . '</p>';
		echo '<ul class="ul-disc lwdispatch-pro-page__list">';
		foreach ( self::features() as $title => $line ) {
			echo '<li><strong>' . esc_html( $title ) . '</strong> — ' . esc_html( $line ) . '</li>';
		}
		echo '</ul>';
		echo '<p>' . esc_html__( 'Your slots, orders and settings stay where they are: Pro adds to them, and if you remove it, everything in LogicWeft Dispatch keeps working.', 'logicweft-dispatch' ) . '</p>';
		printf(
			'<p><a class="button button-primary" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s<span class="screen-reader-text"> %3$s</span></a></p>',
			esc_url( self::URL ),
			esc_html__( 'Read about Pro on logicweft.com', 'logicweft-dispatch' ),
			/* translators: accessibility text for a link that opens in a new tab. */
			esc_html__( '(opens in a new tab)', 'logicweft-dispatch' )
		);
		echo '</div>';
	}
}
