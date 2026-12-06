<?php
/**
 * A one-time request for a WordPress.org review, after real use (docs/decisions.md D-062).
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Admin;

use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Fulfilment\Orders;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Setup\Setup;
use LogicWeft\Dispatch\Setup\SetupPage;

/**
 * Asks once for a review, after 10 orders handed over (delivered or collected in the Operator App, or with a slot and
 * marked Completed in WooCommerce) and 14 days since activation, on the Dispatch screens only (Overview first among
 * them), to users who can manage the settings, and never while the demo store is loaded (D-062, amended by D-065). One answer per site: "Leave a review" and
 * "Don't ask again" end it, "Maybe later" waits 30 days. A plain notice with three links to admin-post.php: no
 * JavaScript, no remote request, no tracking.
 */
final class ReviewPrompt {

	public const OPTION     = 'lwdispatch_review_prompt';
	public const FIRST_SEEN = 'lwdispatch_first_seen';
	public const COUNT      = 'lwdispatch_review_count';
	/** The plugin version whose first admin screen checked the start of the 14 days (autoloaded). */
	public const CLOCK_CHECKED = 'lwdispatch_review_clock';
	public const ACTION        = 'lwdispatch_review_prompt';
	public const REVIEW_URL    = 'https://wordpress.org/support/plugin/logicweft-dispatch/reviews/#new-post';

	public const MIN_ORDERS = 10;
	public const MIN_DAYS   = 14;
	public const LATER_DAYS = 30;

	/**
	 * The only screens it may show on (`page` of admin.php): Overview, Set up, Slot rules, Closures, Delivery area
	 * and Settings. Other pages under the Dispatch menu are left out.
	 */
	public const SCREENS = array(
		Api::MENU_SLUG,
		SetupPage::SLUG,
		'lwdispatch-slot-rules',
		'lwdispatch-closures',
		'lwdispatch-area',
		'lwdispatch-settings',
	);

	/** Seconds in a day; the pure checks run without WordPress loaded. */
	private const DAY = 86400;

	/** Counting stops here: the notice only rounds down to these steps. */
	private const STEPS = array( 500, 250, 100, 50, 25, 10 );

	/**
	 * Hooks the notice and the answer handler.
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Whether to ask now.
	 *
	 * @param array<string, mixed> $state      The stored answer (`state`, `until`), or empty.
	 * @param int                  $first_seen When the plugin first ran here (Unix time).
	 * @param int                  $now        Unix time.
	 * @param int                  $handed     Orders handed over.
	 */
	public static function due( array $state, int $first_seen, int $now, int $handed ): bool {
		$answer = (string) ( $state['state'] ?? 'pending' );
		if ( 'done' === $answer || 'dismissed' === $answer ) {
			return false;
		}
		if ( 'snoozed' === $answer && (int) ( $state['until'] ?? 0 ) > $now ) {
			return false;
		}
		return $now - $first_seen >= self::MIN_DAYS * self::DAY && $handed >= self::MIN_ORDERS;
	}

	/**
	 * The count the notice shows: the orders rounded down to 10, 25, 50, 100, 250 or 500.
	 *
	 * @param int $handed Orders delivered or collected.
	 */
	public static function milestone( int $handed ): int {
		foreach ( self::STEPS as $step ) {
			if ( $handed >= $step ) {
				return $step;
			}
		}
		return 0;
	}

	/**
	 * What an answer stores.
	 *
	 * @param string $answer `review`, `later` or `never`.
	 * @param int    $now    Unix time.
	 * @return array{state: string, until: int|null}|null Null for an unknown answer.
	 */
	public static function answer( string $answer, int $now ): ?array {
		return match ( $answer ) {
			'review' => array(
				'state' => 'done',
				'until' => null,
			),
			'later'  => array(
				'state' => 'snoozed',
				'until' => $now + self::LATER_DAYS * self::DAY,
			),
			'never'  => array(
				'state' => 'dismissed',
				'until' => null,
			),
			default  => null,
		};
	}

	/**
	 * Whether a screen (admin.php's `page`) is one it may show on.
	 *
	 * @param string $page The `page` of admin.php, or empty on other screens.
	 */
	public static function on_screen( string $page ): bool {
		return in_array( $page, self::SCREENS, true );
	}

	/**
	 * Prints the notice on the Dispatch screens, when it is due.
	 */
	public static function render(): void {
		global $plugin_page;
		if ( ! is_string( $plugin_page ) || ! self::on_screen( $plugin_page ) || ! current_user_can( Roles::CAP_MANAGE_SETTINGS ) ) {
			return;
		}
		// Not while the demo store is loaded: its orders are not the store's, and on a public demo site the
		// visitors' login can manage the settings. Checked before the clock and the count, so nothing else runs.
		if ( Setup::demo()->loaded() ) {
			return;
		}
		$now   = time();
		$state = get_option( self::OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		$first = self::first_seen( $now );
		// The answer and the clock first, so a site that has answered, or is too new, is never counted.
		if ( ! self::due( $state, $first, $now, PHP_INT_MAX ) ) {
			return;
		}
		$handed = self::handed();
		if ( ! self::due( $state, $first, $now, $handed ) ) {
			return;
		}
		$shown = self::milestone( $handed );

		$link = static fn( string $answer ): string => wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'answer' => $answer,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION
		);
		echo '<div class="notice notice-info lwdispatch-review-prompt"><p><strong>';
		echo esc_html(
			sprintf(
				/* translators: %d: number of orders, rounded down (10, 25, 50, 100, 250 or 500). */
				_n( 'LogicWeft Dispatch has delivered or handed over %d order for your store.', 'LogicWeft Dispatch has delivered or handed over %d orders for your store.', $shown, 'logicweft-dispatch' ),
				$shown
			)
		);
		echo '</strong> ' . esc_html__( 'If it\'s working for you, a review on WordPress.org helps other stores find it. It takes a minute.', 'logicweft-dispatch' ) . '</p><p>';
		printf(
			'<a class="button button-primary" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s<span class="screen-reader-text"> %3$s</span></a> <a class="button" href="%4$s">%5$s</a> <a href="%6$s">%7$s</a>',
			esc_url( $link( 'review' ) ),
			esc_html__( 'Leave a review', 'logicweft-dispatch' ),
			/* translators: accessibility text for a link that opens in a new tab. */
			esc_html__( '(opens in a new tab)', 'logicweft-dispatch' ),
			esc_url( $link( 'later' ) ),
			esc_html__( 'Maybe later', 'logicweft-dispatch' ),
			esc_url( $link( 'never' ) ),
			esc_html__( 'Don\'t ask again', 'logicweft-dispatch' )
		);
		echo '</p></div>';
	}

	/**
	 * Stores the answer, then goes to the review form or back to the screen.
	 */
	public static function handle(): void {
		if ( ! current_user_can( Roles::CAP_MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'logicweft-dispatch' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$answer = isset( $_GET['answer'] ) ? sanitize_key( wp_unslash( $_GET['answer'] ) ) : '';
		$stored = self::answer( $answer, time() );
		if ( null !== $stored ) {
			update_option( self::OPTION, $stored, false );
			delete_transient( self::COUNT );
		}
		if ( 'review' === $answer ) {
			add_filter( 'allowed_redirect_hosts', array( self::class, 'allow_review_host' ) );
			wp_safe_redirect( self::REVIEW_URL );
			exit;
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . Api::MENU_SLUG ) );
		exit;
	}

	/**
	 * Lets the "Leave a review" answer go on to the review form on WordPress.org.
	 *
	 * @param mixed $hosts Allowed redirect hosts.
	 * @return string[]
	 */
	public static function allow_review_host( $hosts ): array {
		$hosts   = is_array( $hosts ) ? array_map( 'strval', $hosts ) : array();
		$hosts[] = (string) wp_parse_url( self::REVIEW_URL, PHP_URL_HOST );
		return $hosts;
	}

	/**
	 * Starts the 14 days, once: on activation, and on the first admin screen after an update for a site that had no
	 * start yet. A site that has one keeps it. Not autoloaded; read only in wp-admin.
	 */
	public static function start_clock(): void {
		add_option( self::FIRST_SEEN, time(), '', false );
	}

	/**
	 * Runs start_clock() once per plugin version, on the first wp-admin screen after an update: CLOCK_CHECKED is
	 * autoloaded, so on every other request this costs no query (FIRST_SEEN is not autoloaded and is read only here
	 * and on the Dispatch screens).
	 */
	public static function maybe_start_clock(): void {
		if ( LWDISPATCH_VERSION === get_option( self::CLOCK_CHECKED ) ) {
			return;
		}
		self::start_clock();
		update_option( self::CLOCK_CHECKED, LWDISPATCH_VERSION, true );
	}

	/**
	 * When the 14 days started; stored now if they never did.
	 *
	 * @param int $now Unix time.
	 */
	private static function first_seen( int $now ): int {
		$first = (int) get_option( self::FIRST_SEEN, 0 );
		if ( $first <= 0 ) {
			add_option( self::FIRST_SEEN, $now, '', false );
			return $now;
		}
		return $first;
	}

	/**
	 * Orders handed over (Orders::count_handed_over()), counted no further than 500 and cached for 12 hours.
	 */
	private static function handed(): int {
		$cached = get_transient( self::COUNT );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$count = Orders::count_handed_over( self::STEPS[0] );
		set_transient( self::COUNT, $count, 12 * HOUR_IN_SECONDS );
		return $count;
	}
}
