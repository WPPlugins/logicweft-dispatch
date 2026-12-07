<?php
/**
 * Dispatch → Set up: the setup wizard screen.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Setup;

use LogicWeft\Dispatch\Admin\OperatorAppLink;
use LogicWeft\Dispatch\Admin\PluginLinks;
use LogicWeft\Dispatch\Demo\ZonePart;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Extend\Api;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Setup\Steps\DemoStep;
use LogicWeft\Dispatch\Setup\Steps\HoursStep;
use LogicWeft\Dispatch\Setup\Steps\MethodsStep;
use LogicWeft\Dispatch\Setup\Steps\StaffStep;
use LogicWeft\Dispatch\Setup\Steps\StoreStep;
use Throwable;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\SetupProgress;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\SetupRefusal;

/**
 * Server-rendered wizard, as in LogicWeft Studio (its D-030): the step list, one nonced form per step posting to
 * admin-post `lwdispatch_setup` (save, skip, load the demo), the readiness checks on the first and last steps, and a
 * panel on the Overview page. Saving goes through the core's Wizard; this class words its refusals.
 */
final class SetupPage {

	public const SLUG = 'lwdispatch-setup';

	public const ACTION = 'lwdispatch_setup';

	public const DONE = 'finished';

	/**
	 * Where a form on Dispatch → Overview goes back to (not a step).
	 */
	public const OVERVIEW = 'overview';

	private const STEP_NONCE = 'lwdispatch_setup_step';

	private const NOTICE = 'lwdispatch_setup_notice_';

	/**
	 * Hooks the page, its handler and the Overview panel.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'save' ) );
		add_action( 'lwdispatch_admin_overview', array( self::class, 'overview' ), 5 ); // Hooks::ADMIN_OVERVIEW.
	}

	/**
	 * Dispatch → Set up.
	 */
	public static function menu(): void {
		add_submenu_page( Api::MENU_SLUG, __( 'Set up delivery and pickup', 'logicweft-dispatch' ), __( 'Set up', 'logicweft-dispatch' ), Setup::CAPABILITY, self::SLUG, array( self::class, 'render' ), 1 );
	}

	/**
	 * The wizard's link, optionally at a step: a plain URL, so save() can redirect to it; escape it for HTML (D-066).
	 *
	 * @param string $step Step id, or empty for the first one still to do.
	 */
	public static function url( string $step = '' ): string {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		return '' === $step ? $url : add_query_arg( '_wpnonce', wp_create_nonce( self::STEP_NONCE ), add_query_arg( 'step', $step, $url ) );
	}

	/**
	 * Compact rows on this screen.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function enqueue( string $hook ): void {
		if ( ! str_ends_with( $hook, '_page_' . self::SLUG ) ) {
			return;
		}
		wp_register_style( 'lwdispatch-setup', false, array(), LWDISPATCH_VERSION );
		wp_enqueue_style( 'lwdispatch-setup' );
		wp_add_inline_style( 'lwdispatch-setup', '.lwdispatch-setup .lwdispatch-steps{display:flex;flex-wrap:wrap;gap:8px;margin:16px 0;padding:0;list-style:none}.lwdispatch-setup .lwdispatch-steps li{margin:0}.lwdispatch-setup .lwdispatch-steps a{display:inline-flex;align-items:center;min-height:32px;padding:0 12px;border:1px solid currentColor;border-radius:16px;text-decoration:none}.lwdispatch-setup .lwdispatch-steps a[aria-current=step]{font-weight:600;border-width:2px}.lwdispatch-setup .widefat td,.lwdispatch-setup .widefat th{vertical-align:middle}.lwdispatch-setup .lwdispatch-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:16px}.lwdispatch-setup .lwdispatch-card{max-width:900px}.lwdispatch-setup fieldset label{display:inline-block;margin-block:4px;margin-inline-end:16px}.lwdispatch-setup .lwdispatch-types label{display:block;margin-block:8px}' );
	}

	/**
	 * The step to show: the nonced `step` query, else the first one still to do.
	 */
	public static function current(): string {
		$ids  = array_keys( Setup::wizard()->steps()->all() );
		$step = '';
		if ( isset( $_GET['_wpnonce'], $_GET['step'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::STEP_NONCE ) ) {
			$step = sanitize_key( wp_unslash( $_GET['step'] ) );
		}
		if ( self::DONE === $step || in_array( $step, $ids, true ) ) {
			return $step;
		}
		if ( Setup::complete() ) {
			return self::DONE;
		}
		$progress = Setup::progress();
		foreach ( $ids as $id ) {
			if ( SetupProgress::TODO === $progress->state( $id ) ) {
				return $id;
			}
		}
		return Setup::FINAL_STEP;
	}

	/**
	 * Step labels; add-on steps show their id until they filter a label in.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		$labels = array(
			'store'   => __( 'Your store', 'logicweft-dispatch' ),
			'methods' => __( 'Delivery and pickup', 'logicweft-dispatch' ),
			'hours'   => __( 'Weekly hours', 'logicweft-dispatch' ),
			'area'    => __( 'Delivery area', 'logicweft-dispatch' ),
			'staff'   => __( 'Staff', 'logicweft-dispatch' ),
			'demo'    => __( 'Demo store', 'logicweft-dispatch' ),
			'finish'  => __( 'Finish', 'logicweft-dispatch' ),
		);
		/**
		 * Labels of the setup steps in the wizard's step list.
		 *
		 * @since 0.1.0
		 * @param array<string, string> $labels Step id => label.
		 */
		$labels = (array) apply_filters( 'lwdispatch_setup_labels', $labels ); // Hooks::SETUP_LABELS.
		$out    = array();
		foreach ( array_keys( Setup::wizard()->steps()->all() ) as $id ) {
			$out[ $id ] = (string) ( $labels[ $id ] ?? $id );
		}
		return $out;
	}

	/**
	 * Store types and what each preset offers.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function store_types(): array {
		return array(
			'grocery'   => array( __( 'Grocery', 'logicweft-dispatch' ), __( 'Delivery Monday to Saturday 10:00–20:00 in hour slots, pickup every day 9:00–20:00; order 3 hours ahead, same-day delivery until 16:00.', 'logicweft-dispatch' ) ),
			'bakery'    => array( __( 'Bakery', 'logicweft-dispatch' ), __( 'Pre-orders: pickup Tuesday to Sunday 7:30–13:30 in half-hour slots, morning delivery Tuesday to Saturday; order 12 hours ahead, up to two weeks out.', 'logicweft-dispatch' ) ),
			'florist'   => array( __( 'Florist', 'logicweft-dispatch' ), __( 'Delivery Monday to Saturday 9:00–17:00 in two-hour slots, same-day until 13:00, and pickup; book up to 30 days ahead for occasions.', 'logicweft-dispatch' ) ),
			'butcher'   => array( __( 'Butcher', 'logicweft-dispatch' ), __( 'Tuesday to Saturday: pickup 8:00–17:00 in hour slots, delivery 10:00–18:00 in two-hour slots, same-day until 12:00.', 'logicweft-dispatch' ) ),
			'meal_prep' => array( __( 'Meal-prep kitchen', 'logicweft-dispatch' ), __( 'Delivery on Wednesday and Sunday evenings and pickup on Sunday, ordered two days ahead.', 'logicweft-dispatch' ) ),
			'other'     => array( __( 'Another kind of store', 'logicweft-dispatch' ), __( 'Delivery and pickup Monday to Saturday in hour slots; order 2 hours ahead, same-day delivery until 14:00.', 'logicweft-dispatch' ) ),
		);
	}

	/**
	 * Verifies the request and runs it; returns the step to go to and the notice. Separate from save() for tests.
	 *
	 * @return array{step: string, type: string, message: string}
	 */
	public static function handle(): array {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( Setup::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to set up delivery and pickup.', 'logicweft-dispatch' ), 403 );
		}
		$id     = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$intent = isset( $_POST['intent'] ) ? sanitize_key( wp_unslash( $_POST['intent'] ) ) : 'save';
		if ( 'zone' === $intent ) {
			return self::add_to_zone( $id );
		}
		// Each leaf is sanitized here, then the wizard validates and types it by the step's own fields (Input).
		$raw    = isset( $_POST['data'] ) && is_array( $_POST['data'] ) ? map_deep( wp_unslash( $_POST['data'] ), 'sanitize_textarea_field' ) : array();
		$wizard = Setup::wizard();
		if ( 'demo' === $intent ) {
			$id  = 'demo';
			$raw = array( 'load' => '1' );
		}
		$step = $wizard->steps()->get( $id );
		if ( null === $step ) {
			return self::notice( '', 'error', __( 'That step does not exist.', 'logicweft-dispatch' ) );
		}
		$context = Setup::context( get_current_user_id() );
		// What removing the demo would take out of a shipping zone, to say so afterwards.
		$zone_out = 'demo' === $id && 'demo' !== $intent ? ZonePart::pending() : array();
		try {
			$result = 'skip' === $intent ? $wizard->skip( $context->scope_id, $id ) : $wizard->save( $context, $id, $raw );
		} catch ( SetupRefusal $refusal ) {
			return self::notice( $id, 'error', self::refusal( $refusal ) );
		} catch ( Throwable ) {
			return self::notice( $id, 'error', 'demo' === $id ? __( 'The demo store could not be loaded, and nothing of it was kept. Try again.', 'logicweft-dispatch' ) : __( 'That could not be saved. Try again.', 'logicweft-dispatch' ) );
		}
		if ( $result['complete'] && Setup::FINAL_STEP === $id ) {
			return self::notice( self::DONE, 'success', ReadinessRows::ready() ? __( 'Delivery and pickup are set up.', 'logicweft-dispatch' ) : __( 'Setup is saved. Some things are still missing: they are listed below.', 'logicweft-dispatch' ) );
		}
		$remove = in_array( $raw['remove'] ?? '', array( '1', 'yes', 'on', 'true' ), true );
		$load   = in_array( $raw['load'] ?? '', array( '1', 'yes', 'on', 'true' ), true );
		if ( 'demo' === $id && $remove && array() !== $zone_out && array() !== Checks::without_zone() ) {
			$labels = Method::labels();
			$names  = array_map( static fn( Method $method ): string => (string) ( $labels[ $method->value ] ?? $method->value ), Checks::without_zone() );
			/* translators: %s: "Delivery", "Pickup" or both. */
			return self::notice( Setup::FINAL_STEP, 'success', sprintf( __( 'Demo store removed. It also took these out of your shipping zone, so checkout no longer offers them: %s. Add them to a zone below, or under WooCommerce → Settings → Shipping.', 'logicweft-dispatch' ), implode( ', ', $names ) ) );
		}
		$message = match ( true ) {
			'skip' === $intent        => __( 'Step skipped. You can come back to it any time.', 'logicweft-dispatch' ),
			'demo' === $id && $remove => __( 'Demo store removed.', 'logicweft-dispatch' ),
			'demo' === $id && $load   => __( 'Demo store loaded: products, weekly hours where you had none, and orders for today and tomorrow at every stage. Open the Today board in the Operator App to try it, or place a test order.', 'logicweft-dispatch' ),
			'hours' === $id           => self::hours_message(),
			default                   => __( 'Saved.', 'logicweft-dispatch' ),
		};
		return self::notice( 'demo' === $intent ? 'demo' : self::next( $id ), 'success', $message );
	}

	/**
	 * "Add to this zone": puts the methods that are on and in no shipping zone into the zone the owner chose, then
	 * goes back to where the form was. Called by handle() after its nonce and capability checks; the zone is
	 * WooCommerce's, so it needs `manage_woocommerce` as the methods step does.
	 *
	 * @param string $step The step the form was on, or empty for a form outside the wizard's steps.
	 * @return array{step: string, type: string, message: string}
	 */
	private static function add_to_zone( string $step ): array {
		check_admin_referer( self::ACTION );
		$from = isset( $_POST['back'] ) ? sanitize_key( wp_unslash( $_POST['back'] ) ) : '';
		$back = match ( true ) {
			Setup::FINAL_STEP === $step, Setup::FINAL_STEP === $from => Setup::FINAL_STEP,
			self::OVERVIEW === $from                                  => self::OVERVIEW,
			default                                                   => self::DONE,
		};
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return self::notice( $back, 'error', __( 'You are not allowed to change shipping zones.', 'logicweft-dispatch' ) );
		}
		$zone  = isset( $_POST['zone'] ) ? sanitize_text_field( wp_unslash( $_POST['zone'] ) ) : '';
		$zones = Checks::zones();
		if ( 1 !== preg_match( '/^\d{1,10}$/', $zone ) || ! isset( $zones[ (int) $zone ] ) ) {
			return self::notice( $back, 'error', __( 'Choose a shipping zone first.', 'logicweft-dispatch' ) );
		}
		$added = Checks::add_missing_to_zone( (int) $zone );
		if ( array() === $added ) {
			return self::notice( $back, 'success', __( 'Delivery and pickup were already in a shipping zone. Nothing was changed.', 'logicweft-dispatch' ) );
		}
		$labels = Method::labels();
		$names  = array_map( static fn( Method $method ): string => (string) ( $labels[ $method->value ] ?? $method->value ), $added );
		/* translators: 1: "Delivery", "Pickup" or both, 2: shipping zone name. */
		return self::notice( $back, 'success', sprintf( __( 'Added to the shipping zone "%2$s": %1$s.', 'logicweft-dispatch' ), implode( ', ', $names ), $zones[ (int) $zone ] ) );
	}

	/**
	 * Handles the admin-post request and goes to the next step.
	 */
	public static function save(): void {
		$result = self::handle();
		set_transient(
			self::NOTICE . get_current_user_id(),
			array(
				'type'    => $result['type'],
				'message' => $result['message'],
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( self::OVERVIEW === $result['step'] ? admin_url( 'admin.php?page=' . Api::MENU_SLUG ) : self::url( $result['step'] ) );
		exit;
	}

	/**
	 * Prints the wizard.
	 */
	public static function render(): void {
		if ( ! current_user_can( Setup::CAPABILITY ) ) {
			return;
		}
		$current = self::current();
		$state   = Setup::wizard()->get( Setup::context( get_current_user_id() )->scope_id );
		$values  = array();
		echo '<div class="wrap lwdispatch-admin lwdispatch-setup"><div class="lwdispatch-card">';
		echo '<h1>' . esc_html__( 'Set up delivery and pickup', 'logicweft-dispatch' ) . '</h1>';
		echo '<p>' . esc_html__( 'Under 10 minutes. You can change everything later under Dispatch and in its settings.', 'logicweft-dispatch' ) . '</p>';
		self::print_notice();
		echo '<nav aria-label="' . esc_attr__( 'Setup steps', 'logicweft-dispatch' ) . '"><ol class="lwdispatch-steps">';
		$number = 1;
		foreach ( $state['steps'] as $row ) {
			$values[ $row['id'] ] = $row['values'];
			$mark                 = match ( $row['state'] ) {
				SetupProgress::DONE    => ' ✓',
				SetupProgress::SKIPPED => ' –',
				default                => '',
			};
			printf(
				'<li><a href="%1$s"%2$s>%3$s</a></li>',
				esc_url( self::url( $row['id'] ) ),
				$current === $row['id'] ? ' aria-current="step"' : '',
				esc_html( $number . ' ' . ( self::labels()[ $row['id'] ] ?? $row['id'] ) . $mark )
			);
			++$number;
		}
		echo '</ol></nav>';

		if ( self::DONE === $current ) {
			self::render_done( $values[ Setup::FINAL_STEP ] ?? array() );
			PluginLinks::help();
			echo '</div></div>';
			return;
		}
		// Forms of their own come before the step's form, so a submit button of theirs is never the step form's default
		// (pressing Enter in a field submits with the form's first submit button).
		if ( 'store' === $current ) {
			self::render_demo_offer();
		} elseif ( Setup::FINAL_STEP === $current ) {
			self::render_finish();
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="step" value="' . esc_attr( $current ) . '">';
		$step_values = $values[ $current ] ?? array();
		switch ( $current ) {
			case 'store':
				self::render_store( $step_values );
				break;
			case 'methods':
				self::render_methods( $step_values );
				break;
			case 'hours':
				self::render_hours( $step_values );
				break;
			case 'area':
				self::render_area( $step_values );
				break;
			case 'staff':
				self::render_staff( $step_values );
				break;
			case 'demo':
				self::render_demo( $step_values );
				break;
			case Setup::FINAL_STEP:
				break; // Printed above the form: the step has no fields.
			default:
				/**
				 * Prints an add-on step's fields, named `data[...]`, inside the wizard's form.
				 *
				 * @since 0.1.0
				 * @param string               $step   Step id.
				 * @param array<string, mixed> $values The step's current values.
				 */
				do_action( 'lwdispatch_setup_render_step', $current, $step_values ); // Hooks::SETUP_RENDER_STEP.
		}
		self::render_actions( $current, $state );
		echo '</form>';
		PluginLinks::help();
		echo '</div></div>';
	}

	/**
	 * The setup panel on Dispatch → Overview: progress, readiness, the demo, and the wizard link.
	 */
	public static function overview(): void {
		if ( ! current_user_can( Setup::CAPABILITY ) ) {
			return;
		}
		$complete = Setup::complete();
		echo '<div class="card lwdispatch-setup-card" style="max-width:900px">';
		echo '<h2>' . esc_html( $complete ? __( 'Delivery and pickup setup', 'logicweft-dispatch' ) : __( 'Set up delivery and pickup', 'logicweft-dispatch' ) ) . '</h2>';
		if ( ! $complete ) {
			echo '<p>' . esc_html__( 'Choose your store type, the methods you offer, your weekly hours and where you deliver, or try everything with a demo store first.', 'logicweft-dispatch' ) . '</p>';
		}
		self::print_notice();
		ReadinessRows::render( false, $complete ? __( 'Customers can choose a delivery or pickup time at checkout.', 'logicweft-dispatch' ) : '' );
		self::render_zone_form( self::OVERVIEW );
		self::render_other_methods( Checks::other_methods( true ) );
		if ( Setup::demo()->loaded() ) {
			echo '<p>' . esc_html__( 'The demo store is loaded. Remove it before you take real orders.', 'logicweft-dispatch' ) . '</p>';
		}
		// The staff app is the main button once there is something to see in it: setup is finished, or the demo store is loaded.
		$working = $complete || Setup::demo()->loaded();
		$shop    = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : '';
		if ( $working ) {
			echo '<p>' . esc_html__( 'Staff pack orders, hand over pickups and deliver from the Operator App, on a tablet or phone.', 'logicweft-dispatch' ) . '</p>';
		}
		echo '<p class="lwdispatch-actions">';
		if ( $working ) {
			OperatorAppLink::button( true );
			if ( '' !== $shop ) {
				printf( ' <a class="button" href="%1$s">%2$s</a>', esc_url( $shop ), esc_html__( 'Place a test order', 'logicweft-dispatch' ) );
			}
		}
		printf(
			' <a class="button%1$s" href="%2$s">%3$s</a>',
			$working ? '' : ' button-primary',
			esc_url( self::url( $complete ? self::DONE : '' ) ),
			esc_html( $complete ? __( 'Review setup', 'logicweft-dispatch' ) : __( 'Start setup', 'logicweft-dispatch' ) )
		);
		echo '</p>';
		if ( ! $complete ) {
			self::render_demo_offer();
		}
		echo '</div>';
	}

	/**
	 * "Load demo store": a form of its own with one button that loads the demo store (the wizard's demo step, intent
	 * `demo`), and what it adds, including the shipping zone change. Shown only while no demo is loaded, to users who
	 * may load it: on Dispatch → Overview and above the wizard's first step (outside the step's form, so it is never
	 * that form's default button).
	 */
	public static function render_demo_offer(): void {
		if ( Setup::demo()->loaded() || ! current_user_can( Setup::CAPABILITY ) || ! current_user_can( DemoStep::CAPABILITY ) ) {
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lwdispatch-demo-offer">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="step" value="demo">';
		echo '<p>' . esc_html__( 'Want to look around first? A demo store adds six products, weekly hours and about twenty orders for today and tomorrow, so you can try the Today board in the Operator App and place a test order. It sends no email, and you remove it in one step.', 'logicweft-dispatch' ) . '</p>';
		echo '<p>' . esc_html__( 'If Delivery or Pickup is in no shipping zone, the demo also adds it to your store\'s zone, so real customers can see it at checkout. Removing the demo takes it out again, unless you finished setup first.', 'logicweft-dispatch' ) . '</p>';
		echo '<p><button type="submit" class="button" name="intent" value="demo" formnovalidate>' . esc_html__( 'Load demo store', 'logicweft-dispatch' ) . '</button></p>';
		echo '</form>';
	}

	/**
	 * The checks that fail or need attention, each with a sentence and a link (ReadinessRows); nothing for a check
	 * that passes.
	 *
	 * @param bool $store_only False on the wizard's first step, which shows only the checks about the site itself;
	 *                         true elsewhere (the last step, the finished view and the Overview panel), where the
	 *                         store's own checks show as well.
	 */
	public static function render_readiness( bool $store_only ): void {
		ReadinessRows::render( ! $store_only, $store_only ? '' : __( 'Your site passed every check.', 'logicweft-dispatch' ) );
	}

	/**
	 * The store and its type, with the site checks.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	private static function render_store( array $values ): void {
		echo '<h2>' . esc_html__( 'Your store', 'logicweft-dispatch' ) . '</h2>';
		$type = (string) ( $values['store_type'] ?? 'other' );
		echo '<fieldset class="lwdispatch-types"><legend><strong>' . esc_html__( 'What kind of store is it?', 'logicweft-dispatch' ) . '</strong></legend>';
		foreach ( self::store_types() as $id => $words ) {
			printf(
				'<label><input type="radio" name="data[store_type]" value="%1$s"%2$s required> <strong>%3$s</strong> – %4$s</label>',
				esc_attr( $id ),
				checked( $type, $id, false ),
				esc_html( $words[0] ),
				esc_html( $words[1] )
			);
		}
		echo '</fieldset>';
		$applied = '' !== (string) ( $values['applied'] ?? '' );
		printf(
			'<p><label><input type="checkbox" name="data[preset]" value="1"%1$s> %2$s</label></p>',
			checked( ! $applied, true, false ),
			esc_html__( 'Use the starting values for this store type in the next steps (lead times, cut-offs, days ahead and weekly hours)', 'logicweft-dispatch' )
		);
		$address = (string) ( $values['address'] ?? '' );
		printf(
			'<p>%1$s <strong>%2$s</strong> · <a href="%3$s">%4$s</a></p>',
			esc_html__( 'Deliveries go out from, and customers pick up at, your store address:', 'logicweft-dispatch' ),
			esc_html( '' === trim( $address, ', ' ) ? __( 'not set yet', 'logicweft-dispatch' ) : $address ),
			esc_url( admin_url( 'admin.php?page=wc-settings&tab=general' ) ),
			esc_html__( 'Change it in WooCommerce settings', 'logicweft-dispatch' )
		);
		printf(
			'<p>%1$s <strong>%2$s</strong> · <a href="%3$s">%4$s</a></p>',
			esc_html__( 'Slots follow your site\'s time zone:', 'logicweft-dispatch' ),
			esc_html( (string) ( $values['timezone'] ?? '' ) ),
			esc_url( admin_url( 'options-general.php' ) ),
			esc_html__( 'Change it in Settings → General', 'logicweft-dispatch' )
		);
		echo '<h3>' . esc_html__( 'Site checks', 'logicweft-dispatch' ) . '</h3>';
		self::render_readiness( false );
	}

	/**
	 * Delivery and pickup settings and the shipping zone.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	private static function render_methods( array $values ): void {
		echo '<h2>' . esc_html__( 'Delivery and pickup', 'logicweft-dispatch' ) . '</h2>';
		echo '<p>' . esc_html__( 'Lead time is how long you need between an order and its slot. A same-day cut-off stops same-day orders after that time; leave it empty for none.', 'logicweft-dispatch' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';
		self::checkbox_row( 'lwdispatch-delivery', __( 'Offer delivery', 'logicweft-dispatch' ), Settings::DELIVERY_ENABLED, true === ( $values[ Settings::DELIVERY_ENABLED ] ?? false ) );
		self::number_row( 'lwdispatch-delivery-lead', __( 'Delivery lead time (minutes)', 'logicweft-dispatch' ), Settings::DELIVERY_LEAD_MINUTES, (int) ( $values[ Settings::DELIVERY_LEAD_MINUTES ] ?? 0 ), 0, 10080 );
		self::time_row( 'lwdispatch-delivery-cutoff', __( 'Same-day delivery cut-off', 'logicweft-dispatch' ), Settings::DELIVERY_CUTOFF, (string) ( $values[ Settings::DELIVERY_CUTOFF ] ?? '' ) );
		self::checkbox_row( 'lwdispatch-pickup', __( 'Offer pickup at the store', 'logicweft-dispatch' ), Settings::PICKUP_ENABLED, true === ( $values[ Settings::PICKUP_ENABLED ] ?? false ) );
		self::number_row( 'lwdispatch-pickup-lead', __( 'Pickup lead time (minutes)', 'logicweft-dispatch' ), Settings::PICKUP_LEAD_MINUTES, (int) ( $values[ Settings::PICKUP_LEAD_MINUTES ] ?? 0 ), 0, 10080 );
		self::time_row( 'lwdispatch-pickup-cutoff', __( 'Same-day pickup cut-off', 'logicweft-dispatch' ), Settings::PICKUP_CUTOFF, (string) ( $values[ Settings::PICKUP_CUTOFF ] ?? '' ) );
		printf(
			'<tr><th scope="row"><label for="lwdispatch-pickup-instructions">%1$s</label></th><td><textarea id="lwdispatch-pickup-instructions" class="large-text" rows="3" maxlength="1000" name="data[%2$s]">%3$s</textarea><p class="description">%4$s</p></td></tr>',
			esc_html__( 'Pickup instructions', 'logicweft-dispatch' ),
			esc_attr( Settings::PICKUP_INSTRUCTIONS ),
			esc_textarea( (string) ( $values[ Settings::PICKUP_INSTRUCTIONS ] ?? '' ) ),
			esc_html__( 'Shown at checkout and in the "ready for pickup" email, e.g. where to park or which counter to go to.', 'logicweft-dispatch' )
		);
		self::number_row( 'lwdispatch-days-ahead', __( 'Days ahead customers can book', 'logicweft-dispatch' ), Settings::DAYS_AHEAD, (int) ( $values[ Settings::DAYS_AHEAD ] ?? 7 ), 0, 60, __( '0 offers today only.', 'logicweft-dispatch' ) );
		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'Shipping zone', 'logicweft-dispatch' ) . '</h3>';
		echo '<p>' . esc_html__( 'Checkout offers delivery and pickup in the WooCommerce shipping zone of the customer\'s address. Choose the zone that covers your customers; the methods you switched on that are in no zone yet are added to it. You can add them to other zones under WooCommerce → Settings → Shipping.', 'logicweft-dispatch' ) . '</p>';
		$in = (array) ( $values['in_zones'] ?? array() );
		foreach ( array( Method::DELIVERY->value, Method::PICKUP->value ) as $method ) {
			$names = (array) ( $in[ $method ] ?? array() );
			if ( array() !== $names ) {
				$label = Method::DELIVERY->value === $method ? __( 'Delivery is in:', 'logicweft-dispatch' ) : __( 'Pickup is in:', 'logicweft-dispatch' );
				echo '<p><strong>' . esc_html( $label ) . '</strong> ' . esc_html( implode( ', ', array_map( 'strval', $names ) ) ) . '</p>';
			}
		}
		$chosen = (int) ( $values['zone'] ?? MethodsStep::KEEP );
		echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row"><label for="lwdispatch-zone">' . esc_html__( 'Add to zone', 'logicweft-dispatch' ) . '</label></th><td><select id="lwdispatch-zone" name="data[zone]">';
		echo '<option value="' . esc_attr( (string) MethodsStep::KEEP ) . '"' . selected( $chosen, MethodsStep::KEEP, false ) . '>' . esc_html__( 'Leave as is (add to no zone)', 'logicweft-dispatch' ) . '</option>';
		foreach ( (array) ( $values['zones'] ?? array() ) as $id => $name ) {
			echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( $chosen, (int) $id, false ) . '>' . esc_html( (string) $name ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Usually the zone that covers your store\'s own address. "Leave as is" changes no zone.', 'logicweft-dispatch' ) . '</p></td></tr></tbody></table>';
		self::render_other_methods( (array) ( $values['other_methods'] ?? array() ) );
		if ( true === ( $values['wc_pickup'] ?? false ) ) {
			wp_admin_notice(
				esc_html__( 'WooCommerce\'s own Local Pickup is on as well. Customers who pick up through it get no pickup slot. To give every pickup a slot, turn it off under WooCommerce → Settings → Shipping → Local pickup.', 'logicweft-dispatch' ),
				array(
					'type'               => 'warning',
					'additional_classes' => array( 'inline' ),
				)
			);
		}
	}

	/**
	 * Weekly hours per method.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	private static function render_hours( array $values ): void {
		echo '<h2>' . esc_html__( 'When can customers get their orders?', 'logicweft-dispatch' ) . '</h2>';
		$methods = (array) ( $values['methods'] ?? array() );
		if ( array() === $methods ) {
			echo '<p>' . esc_html__( 'Switch on delivery or pickup in the previous step first.', 'logicweft-dispatch' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'One window per method to start with: the days, the hours and how many orders each slot takes. Days that already have hours keep them. Add more windows, such as shorter Sunday hours, on the Slot rules screen.', 'logicweft-dispatch' ) . '</p>';
		$days  = self::weekdays();
		$names = Method::labels();
		foreach ( $methods as $method ) {
			$method   = (string) $method;
			$window   = (array) ( $values[ $method ] ?? array() );
			$existing = (array) ( $values['existing'][ $method ] ?? array() );
			echo '<h3>' . esc_html( (string) ( $names[ $method ] ?? $method ) ) . '</h3>';
			if ( array() !== $existing ) {
				$rows = array();
				foreach ( $existing as $rule ) {
					/* translators: 1: weekday, 2: opening time, 3: closing time, 4: slot length in minutes, 5: orders per slot. */
					$rows[] = sprintf( __( '%1$s %2$s–%3$s (%4$d-minute slots, %5$d orders each)', 'logicweft-dispatch' ), $days[ (int) $rule['weekday'] ] ?? '', (string) $rule['opens'], (string) $rule['closes'], (int) $rule['slot_minutes'], (int) $rule['capacity'] );
				}
				echo '<p><strong>' . esc_html__( 'Hours you have:', 'logicweft-dispatch' ) . '</strong> ' . esc_html( implode( '; ', $rows ) ) . '</p>';
			}
			$chosen = array() === $existing ? array_map( 'intval', (array) ( $window['days'] ?? array() ) ) : array();
			echo '<table class="form-table" role="presentation"><tbody>';
			/* translators: %s: Delivery or Pickup. */
			$legend = sprintf( __( '%s days', 'logicweft-dispatch' ), (string) ( $names[ $method ] ?? $method ) );
			echo '<tr><th scope="row">' . esc_html__( 'Days', 'logicweft-dispatch' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html( $legend ) . '</legend>';
			foreach ( $days as $day => $label ) {
				printf( '<label><input type="checkbox" name="data[%1$s][days][]" value="%2$d"%3$s> %4$s</label>', esc_attr( $method ), (int) $day, checked( in_array( $day, $chosen, true ), true, false ), esc_html( $label ) );
			}
			echo '</fieldset></td></tr>';
			$id = 'lwdispatch-' . $method;
			printf( '<tr><th scope="row"><label for="%1$s-opens">%2$s</label></th><td><input type="time" id="%1$s-opens" name="data[%3$s][opens]" value="%4$s"></td></tr>', esc_attr( $id ), esc_html__( 'Opens', 'logicweft-dispatch' ), esc_attr( $method ), esc_attr( (string) ( $window['opens'] ?? '09:00' ) ) );
			printf( '<tr><th scope="row"><label for="%1$s-closes">%2$s</label></th><td><input type="time" id="%1$s-closes" name="data[%3$s][closes]" value="%4$s"></td></tr>', esc_attr( $id ), esc_html__( 'Closes', 'logicweft-dispatch' ), esc_attr( $method ), esc_attr( (string) ( $window['closes'] ?? '17:00' ) ) );
			printf( '<tr><th scope="row"><label for="%1$s-slot">%2$s</label></th><td><input type="number" class="small-text" id="%1$s-slot" min="15" max="480" step="5" name="data[%3$s][slot_minutes]" value="%4$d"></td></tr>', esc_attr( $id ), esc_html__( 'Slot length (minutes)', 'logicweft-dispatch' ), esc_attr( $method ), (int) ( $window['slot_minutes'] ?? 60 ) );
			printf( '<tr><th scope="row"><label for="%1$s-capacity">%2$s</label></th><td><input type="number" class="small-text" id="%1$s-capacity" min="1" max="1000" name="data[%3$s][capacity]" value="%4$d"><p class="description">%5$s</p></td></tr>', esc_attr( $id ), esc_html__( 'Orders per slot', 'logicweft-dispatch' ), esc_attr( $method ), (int) ( $window['capacity'] ?? 10 ), esc_html__( 'A full slot shows as Full at checkout and can no longer be chosen.', 'logicweft-dispatch' ) );
			echo '</tbody></table>';
		}
	}

	/**
	 * The delivery area.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	private static function render_area( array $values ): void {
		echo '<h2>' . esc_html__( 'Where do you deliver?', 'logicweft-dispatch' ) . '</h2>';
		if ( true !== ( $values['delivery'] ?? false ) ) {
			echo '<p>' . esc_html__( 'Delivery is off, so there is no area to set. Skip this step, or switch delivery on first.', 'logicweft-dispatch' ) . '</p>';
			return;
		}
		$type     = (string) ( $values['type'] ?? 'postcode' );
		$currency = (string) ( $values['currency']['symbol'] ?? '' );
		echo '<p>' . esc_html__( 'Delivery is offered only inside this area. With no postcodes, it is offered wherever the shipping zone reaches.', 'logicweft-dispatch' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Area by', 'logicweft-dispatch' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Area by', 'logicweft-dispatch' ) . '</legend>';
		printf( '<label><input type="radio" name="data[type]" value="postcode"%1$s> %2$s</label>', checked( 'postcode', $type, false ), esc_html__( 'Postcodes', 'logicweft-dispatch' ) );
		printf( '<label><input type="radio" name="data[type]" value="radius"%1$s> %2$s</label>', checked( 'radius', $type, false ), esc_html__( 'Distance from the store', 'logicweft-dispatch' ) );
		echo '</fieldset></td></tr>';
		printf(
			'<tr><th scope="row"><label for="lwdispatch-postcodes">%1$s</label></th><td><textarea id="lwdispatch-postcodes" class="large-text code" rows="4" name="data[postcodes]">%2$s</textarea><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Postcodes', 'logicweft-dispatch' ),
			esc_textarea( implode( "\n", array_map( 'strval', (array) ( $values['postcodes'] ?? array() ) ) ) ),
			esc_html__( 'One per line, as in WooCommerce shipping zones: BS1 4DJ, a wildcard like BS1*, or a range like 90210...90299.', 'logicweft-dispatch' )
		);
		printf( '<tr><th scope="row"><label for="lwdispatch-radius">%1$s</label></th><td><input id="lwdispatch-radius" class="small-text" inputmode="decimal" name="data[radius_km]" value="%2$s"></td></tr>', esc_html__( 'Distance (km)', 'logicweft-dispatch' ), esc_attr( (string) ( $values['radius_km'] ?? '5' ) ) );
		printf(
			'<tr><th scope="row"><label for="lwdispatch-point">%1$s</label></th><td><input id="lwdispatch-point" class="regular-text" name="data[store_point]" value="%2$s" placeholder="51.4545,-2.5879"><p class="description">%3$s</p><p class="description">%4$s <a href="%5$s">%6$s</a></p></td></tr>',
			esc_html__( 'Store location (latitude, longitude)', 'logicweft-dispatch' ),
			esc_attr( (string) ( $values['store_point'] ?? '' ) ),
			esc_html__( 'Needed for a distance area. To find it, open your store in any map app, press and hold (or right-click) on it, and copy the two numbers shown, like 51.4545,-2.5879. Customers share their location in the browser at checkout; no map service is used.', 'logicweft-dispatch' ),
			esc_html__( 'At the store now? The Delivery area screen can fill it in from this device\'s location.', 'logicweft-dispatch' ),
			esc_url( admin_url( 'admin.php?page=lwdispatch-area' ) ),
			esc_html__( 'Open Delivery area', 'logicweft-dispatch' )
		);
		/* translators: %s: currency symbol. */
		$fee_label = sprintf( __( 'Delivery fee (%s)', 'logicweft-dispatch' ), $currency );
		/* translators: %s: currency symbol. */
		$min_label = sprintf( __( 'Minimum order (%s)', 'logicweft-dispatch' ), $currency );
		printf( '<tr><th scope="row"><label for="lwdispatch-fee">%1$s</label></th><td><input id="lwdispatch-fee" class="small-text" inputmode="decimal" name="data[fee]" value="%2$s"></td></tr>', esc_html( $fee_label ), esc_attr( (string) ( $values['fee'] ?? '0' ) ) );
		printf( '<tr><th scope="row"><label for="lwdispatch-min">%1$s</label></th><td><input id="lwdispatch-min" class="small-text" inputmode="decimal" name="data[min_order]" value="%2$s"><p class="description">%3$s</p></td></tr>', esc_html( $min_label ), esc_attr( (string) ( $values['min_order'] ?? '0' ) ), esc_html__( '0 means no minimum.', 'logicweft-dispatch' ) );
		echo '</tbody></table>';
	}

	/**
	 * Staff roles and the Operator App.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	private static function render_staff( array $values ): void {
		echo '<h2>' . esc_html__( 'Your packers and drivers', 'logicweft-dispatch' ) . '</h2>';
		if ( OperatorAppLink::available() ) {
			printf(
				'<p>%1$s <a href="%2$s">%2$s</a></p>',
				esc_html__( 'Staff pack orders, hand over pickups and deliver in the Operator App, on a tablet or phone:', 'logicweft-dispatch' ),
				esc_url( OperatorAppLink::url() )
			);
		} else {
			echo '<p>' . esc_html__( 'Staff pack orders, hand over pickups and deliver in the Operator App, on a tablet or phone.', 'logicweft-dispatch' ) . '</p>';
			OperatorAppLink::button( false );
		}
		echo '<p>' . esc_html__( 'Give existing users a role here; the role is added beside the ones they have. To add someone new, create their user first under Users → Add New, then come back.', 'logicweft-dispatch' ) . '</p>';
		self::render_existing( (array) ( $values['staff'] ?? array() ), __( 'Staff already set up:', 'logicweft-dispatch' ) );
		if ( ! current_user_can( 'promote_users' ) ) {
			echo '<p>' . esc_html__( 'Only an administrator can give users a role. Skip this step, or ask your administrator.', 'logicweft-dispatch' ) . '</p>';
			return;
		}
		$labels = Roles::labels();
		$roles  = array();
		foreach ( StaffStep::ROLES as $role ) {
			$roles[ $role ] = $labels[ $role ] ?? $role;
		}
		$users = (array) ( $values['users'] ?? array() );
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'User', 'logicweft-dispatch' ) . '</th><th scope="col">' . esc_html__( 'Role', 'logicweft-dispatch' ) . '</th></tr></thead><tbody>';
		for ( $i = 0; $i < StaffStep::ROWS; $i++ ) {
			/* translators: %d: row number. */
			$row = sprintf( __( 'Person %d', 'logicweft-dispatch' ), $i + 1 );
			echo '<tr><td>';
			self::select( sprintf( 'data[people][%d][user_id]', $i ), $users, 0, __( 'Choose a user', 'logicweft-dispatch' ), $row . ' – ' . __( 'user', 'logicweft-dispatch' ) );
			echo '</td><td>';
			self::select( sprintf( 'data[people][%d][role]', $i ), $roles, Roles::PACKER, null, $row . ' – ' . __( 'role', 'logicweft-dispatch' ) );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Packers see the Today board, print pick lists and hand over pickups. Drivers see the day\'s deliveries and mark them delivered. Store managers also change slots and close the day.', 'logicweft-dispatch' ) . '</p>';
	}

	/**
	 * The demo store.
	 *
	 * @param array<string, mixed> $values Demo status.
	 */
	private static function render_demo( array $values ): void {
		echo '<h2>' . esc_html__( 'Try it with a demo store', 'logicweft-dispatch' ) . '</h2>';
		if ( true === ( $values['loaded'] ?? false ) ) {
			echo '<p>' . esc_html__( 'The demo store is loaded: its products, the weekly hours it added and its orders are on your site. Remove it before you take real orders; your own products, hours and orders stay.', 'logicweft-dispatch' ) . '</p>';
			echo '<p>' . esc_html__( 'Try it now: the Today board in the Operator App shows today\'s demo orders by slot, and a test order shows the time slots at checkout (choose Delivery or Pickup there).', 'logicweft-dispatch' ) . '</p>';
			echo '<p class="lwdispatch-actions">';
			OperatorAppLink::button( true, __( 'Open the Today board', 'logicweft-dispatch' ) );
			$shop = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : '';
			if ( '' !== $shop ) {
				printf( ' <a class="button" href="%1$s">%2$s</a>', esc_url( $shop ), esc_html__( 'Place a test order', 'logicweft-dispatch' ) );
			}
			echo '</p>';
			printf( '<p><label><input type="checkbox" name="data[remove]" value="1"> %s</label></p>', esc_html__( 'Remove the demo store, permanently', 'logicweft-dispatch' ) );
			return;
		}
		echo '<p>' . esc_html__( 'Load a demo store for your store type: six products, weekly hours for any method that has none, and about twenty orders for today and tomorrow at every stage (new, packing, packed, ready, out, collected and delivered, one paid in cash on delivery), so you can try the Today board, pick lists, handover and the driver view. It sends no email, and you can remove it in one step later; your own data stays.', 'logicweft-dispatch' ) . '</p>';
		echo '<p>' . esc_html__( 'If Delivery or Pickup is in no shipping zone yet, the demo adds it to the zone that covers your store\'s address, so real customers can see it at checkout. Removing the demo takes it out again, unless you finished setup first.', 'logicweft-dispatch' ) . '</p>';
		echo '<p>' . esc_html__( 'Loading takes up to a minute: keep this page open until the page reloads.', 'logicweft-dispatch' ) . '</p>';
		if ( ! current_user_can( DemoStep::CAPABILITY ) ) {
			echo '<p>' . esc_html__( 'Only a user who can add products can load the demo store. Skip this step, or ask your administrator.', 'logicweft-dispatch' ) . '</p>';
			return;
		}
		echo '<p><button type="submit" class="button" name="intent" value="demo" formnovalidate>' . esc_html__( 'Load demo store', 'logicweft-dispatch' ) . '</button></p>';
	}

	/**
	 * The last step: the store's checks, printed above the step's form (the step has no fields), so the "Add to this
	 * zone" form is a form of its own.
	 */
	private static function render_finish(): void {
		echo '<h2>' . esc_html__( 'Check and finish', 'logicweft-dispatch' ) . '</h2>';
		self::render_readiness( true );
		self::render_zone_form( Setup::FINAL_STEP );
		self::render_other_methods( Checks::other_methods( true ) );
		echo '<p>' . esc_html( ReadinessRows::ready() ? __( 'Everything is in place: customers can choose a delivery or pickup time at checkout. Finish setup, then place a test order.', 'logicweft-dispatch' ) : __( 'Fix these so customers can choose a time at checkout. You can also finish now and fix them later: they stay listed under Dispatch → Overview.', 'logicweft-dispatch' ) ) . '</p>';
	}

	/**
	 * The finished view.
	 *
	 * @param array<string, mixed> $values Finish values.
	 */
	private static function render_done( array $values ): void {
		// Never "ready" while a check fails: the heading says so, and the rows below list what is still missing.
		echo '<h2>' . esc_html( ReadinessRows::ready() ? __( 'Customers can now choose a delivery or pickup time at checkout', 'logicweft-dispatch' ) : __( 'Setup is saved, but a few things are still missing', 'logicweft-dispatch' ) ) . '</h2>';
		self::render_readiness( true );
		self::render_zone_form( self::DONE );
		self::render_other_methods( Checks::other_methods( true ) );
		echo '<p>' . esc_html__( 'Staff work from the Operator App, on a tablet or phone: they see each slot\'s orders, pack them, hand over pickups and mark deliveries done.', 'logicweft-dispatch' ) . '</p>';
		echo '<p class="lwdispatch-actions">';
		OperatorAppLink::button( true );
		echo '</p>';
		echo '<ul class="ul-disc">';
		if ( '' !== (string) ( $values['shop_url'] ?? '' ) ) {
			printf( '<li><a href="%1$s">%2$s</a> <span class="description">%3$s</span></li>', esc_url( (string) $values['shop_url'] ), esc_html__( 'Place a test order from your shop', 'logicweft-dispatch' ), esc_html__( 'At checkout, choose Delivery or Pickup to see the time slots.', 'logicweft-dispatch' ) );
		}
		printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( admin_url( 'admin.php?page=' . Api::MENU_SLUG ) ), esc_html__( 'Go to the Dispatch overview', 'logicweft-dispatch' ) );
		printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( self::url( 'store' ) ), esc_html__( 'Run the setup again', 'logicweft-dispatch' ) );
		echo '</ul>';
	}

	/**
	 * "Add to this zone", shown while a method that is on is in no shipping zone: the zone to choose and the button.
	 * Nothing is added until the owner presses it. Always a form of its own, so its button is never another form's
	 * default.
	 *
	 * @param string $back Setup::FINAL_STEP, DONE or OVERVIEW: where the form is.
	 */
	public static function render_zone_form( string $back ): void {
		$missing = Checks::without_zone();
		if ( array() === $missing || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$suggested = Checks::suggested_zone();
		$labels    = Method::labels();
		$names     = implode( ', ', array_map( static fn( Method $method ): string => (string) ( $labels[ $method->value ] ?? $method->value ), $missing ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lwdispatch-zone-form">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="back" value="' . esc_attr( $back ) . '">';
		echo '<p class="lwdispatch-zone-form__row"><label for="lwdispatch-add-zone"><strong>';
		/* translators: %s: "Delivery", "Pickup" or both. */
		echo esc_html( sprintf( __( 'Shipping zone for %s:', 'logicweft-dispatch' ), $names ) );
		echo '</strong></label> <select id="lwdispatch-add-zone" name="zone">';
		if ( null === $suggested ) {
			echo '<option value="">' . esc_html__( 'Choose a zone', 'logicweft-dispatch' ) . '</option>';
		}
		foreach ( Checks::zones() as $id => $name ) {
			echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( $suggested, $id, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select> <button type="submit" class="button" name="intent" value="zone" formnovalidate>' . esc_html__( 'Add to this zone', 'logicweft-dispatch' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Checkout offers delivery and pickup only to addresses in a zone that holds them. Choose the zone that covers your customers, usually the one with your store\'s own address.', 'logicweft-dispatch' ) . '</p>';
		echo '</form>';
	}

	/**
	 * The other shipping methods in the store's zones: orders that use them get no time slot, and the block checkout
	 * never chooses pickup by itself while another method is offered.
	 *
	 * @param array<int|string, mixed> $zones Checks::other_methods().
	 */
	public static function render_other_methods( array $zones ): void {
		if ( array() === $zones ) {
			return;
		}
		echo '<div class="lwdispatch-other-methods"><p><strong>' . esc_html__( 'Other shipping methods in your zones', 'logicweft-dispatch' ) . '</strong><br>';
		echo esc_html__( 'Customers see time slots only after they choose Delivery or Pickup at checkout. Orders using these other methods get no time slot:', 'logicweft-dispatch' ) . '</p><ul class="ul-disc">';
		$shown = 0;
		foreach ( $zones as $zone ) {
			if ( ! is_array( $zone ) || ++$shown > 6 ) {
				continue;
			}
			printf(
				'<li><strong>%1$s</strong>: %2$s · <a href="%3$s">%4$s</a></li>',
				esc_html( (string) ( $zone['name'] ?? '' ) ),
				esc_html( implode( ', ', array_map( 'strval', (array) ( $zone['methods'] ?? array() ) ) ) ),
				esc_url( (string) ( $zone['url'] ?? '' ) ),
				esc_html__( 'Open this zone', 'logicweft-dispatch' )
			);
		}
		echo '</ul>';
		if ( count( $zones ) > 6 ) {
			/* translators: %d: how many more shipping zones. */
			echo '<p>' . esc_html( sprintf( _n( 'And %d more zone.', 'And %d more zones.', count( $zones ) - 6, 'logicweft-dispatch' ), count( $zones ) - 6 ) ) . '</p>';
		}
		if ( array( Method::PICKUP ) === Checks::enabled() ) {
			echo '<p>' . esc_html__( 'You offer pickup only: the Checkout block never chooses pickup by itself while another shipping method is offered, so customers must choose Pickup to see the pickup times. Switch the other methods off in these zones if every order should be a pickup.', 'logicweft-dispatch' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * A checkbox form-table row for a setting.
	 *
	 * @param string $id      Element id.
	 * @param string $label   Label.
	 * @param string $key     Setting key.
	 * @param bool   $checked Checked.
	 */
	private static function checkbox_row( string $id, string $label, string $key, bool $checked ): void {
		printf(
			'<tr><th scope="row">%1$s</th><td><label for="%2$s"><input type="checkbox" id="%2$s" name="data[%3$s]" value="1"%4$s> %1$s</label></td></tr>',
			esc_html( $label ),
			esc_attr( $id ),
			esc_attr( $key ),
			checked( $checked, true, false )
		);
	}

	/**
	 * A number form-table row for a setting.
	 *
	 * @param string $id    Element id.
	 * @param string $label Label.
	 * @param string $key   Setting key.
	 * @param int    $value Value.
	 * @param int    $min   Minimum.
	 * @param int    $max   Maximum.
	 * @param string $help  Help text.
	 */
	private static function number_row( string $id, string $label, string $key, int $value, int $min, int $max, string $help = '' ): void {
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="number" class="small-text" id="%1$s" name="data[%3$s]" min="%4$d" max="%5$d" value="%6$d">%7$s</td></tr>',
			esc_attr( $id ),
			esc_html( $label ),
			esc_attr( $key ),
			(int) $min,
			(int) $max,
			(int) $value,
			'' === $help ? '' : '<p class="description">' . esc_html( $help ) . '</p>'
		);
	}

	/**
	 * A time form-table row for a setting (empty allowed).
	 *
	 * @param string $id    Element id.
	 * @param string $label Label.
	 * @param string $key   Setting key.
	 * @param string $value Value.
	 */
	private static function time_row( string $id, string $label, string $key, string $value ): void {
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="time" id="%1$s" name="data[%3$s]" value="%4$s"></td></tr>',
			esc_attr( $id ),
			esc_html( $label ),
			esc_attr( $key ),
			esc_attr( $value )
		);
	}

	/**
	 * Weekday names, ISO numbered, in the site's language.
	 *
	 * @return array<int, string>
	 */
	private static function weekdays(): array {
		global $wp_locale;
		$out = array();
		for ( $day = 1; $day <= 7; $day++ ) {
			$out[ $day ] = $wp_locale instanceof \WP_Locale ? (string) $wp_locale->get_weekday( $day % 7 ) : (string) $day;
		}
		return $out;
	}

	/**
	 * A short list of what exists already.
	 *
	 * @param array<int, mixed> $names Names.
	 * @param string            $label Label.
	 */
	private static function render_existing( array $names, string $label ): void {
		if ( array() === $names ) {
			return;
		}
		$shown = array_slice( array_map( 'strval', array_values( $names ) ), 0, 12 );
		$more  = count( $names ) - count( $shown );
		/* translators: %d: how many more. */
		$tail = $more > 0 ? ' ' . sprintf( _n( 'and %d more', 'and %d more', $more, 'logicweft-dispatch' ), $more ) : '';
		echo '<p><strong>' . esc_html( $label ) . '</strong> ' . esc_html( implode( ', ', $shown ) . $tail ) . '</p>';
	}

	/**
	 * A select.
	 *
	 * @param string                    $name     Field name.
	 * @param array<int|string, string> $options  Value => label.
	 * @param int|string                $selected Selected value.
	 * @param string|null               $none     Label of a "none" (0) option.
	 * @param string                    $label    Accessible label.
	 */
	private static function select( string $name, array $options, int|string $selected, ?string $none, string $label ): void {
		echo '<select name="' . esc_attr( $name ) . '" aria-label="' . esc_attr( $label ) . '">';
		if ( null !== $none ) {
			echo '<option value="0">' . esc_html( $none ) . '</option>';
		}
		foreach ( $options as $value => $text ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $selected, (string) $value, false ) . '>' . esc_html( (string) $text ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Back, Skip, Save and continue.
	 *
	 * @param string               $current Step id.
	 * @param array<string, mixed> $state   Wizard state (Wizard::get()).
	 */
	private static function render_actions( string $current, array $state ): void {
		$steps    = is_array( $state['steps'] ?? null ) ? $state['steps'] : array();
		$ids      = array_column( $steps, 'id' );
		$required = array_column( $steps, 'required', 'id' );
		$index    = (int) array_search( $current, $ids, true );
		echo '<div class="lwdispatch-actions">';
		if ( $index > 0 ) {
			printf( '<a class="button" href="%1$s">%2$s</a>', esc_url( self::url( $ids[ $index - 1 ] ) ), esc_html__( 'Back', 'logicweft-dispatch' ) );
		}
		if ( empty( $required[ $current ] ) ) {
			echo '<button type="submit" class="button" name="intent" value="skip" formnovalidate>' . esc_html__( 'Skip for now', 'logicweft-dispatch' ) . '</button>';
		}
		$label = Setup::FINAL_STEP === $current ? __( 'Finish setup', 'logicweft-dispatch' ) : __( 'Save and continue', 'logicweft-dispatch' );
		echo '<button type="submit" class="button button-primary" name="intent" value="save">' . esc_html( $label ) . '</button>';
		echo '</div>';
	}

	/**
	 * What the hours step did, in words.
	 */
	private static function hours_message(): string {
		$added = HoursStep::$last['added'];
		$kept  = HoursStep::$last['kept'];
		if ( $kept > 0 ) {
			/* translators: 1: windows added, 2: days kept as they were. */
			return sprintf( _n( 'Saved: %1$d window added; %2$d days already had hours and kept them.', 'Saved: %1$d windows added; %2$d days already had hours and kept them.', $added, 'logicweft-dispatch' ), $added, $kept );
		}
		/* translators: %d: windows added. */
		return sprintf( _n( 'Saved: %d window added.', 'Saved: %d windows added.', $added, 'logicweft-dispatch' ), $added );
	}

	/**
	 * A refusal in words.
	 *
	 * @param SetupRefusal $refusal Refusal.
	 */
	public static function refusal( SetupRefusal $refusal ): string {
		$labels = self::labels();
		switch ( $refusal->reason ) {
			case SetupRefusal::INCOMPLETE:
				$todo = array_map( static fn( mixed $id ): string => $labels[ (string) $id ] ?? (string) $id, (array) ( $refusal->data['todo'] ?? array() ) );
				/* translators: %s: list of step names. */
				return sprintf( __( 'Finish these steps first: %s.', 'logicweft-dispatch' ), implode( ', ', $todo ) );
			case SetupRefusal::FORBIDDEN:
				return __( 'You are not allowed to change this step.', 'logicweft-dispatch' );
			case SetupRefusal::REQUIRED:
				return __( 'This step cannot be skipped.', 'logicweft-dispatch' );
			case SetupRefusal::UNKNOWN_STEP:
				return __( 'That step does not exist.', 'logicweft-dispatch' );
		}
		$errors = (array) ( $refusal->data['errors'] ?? array() );
		$field  = (string) array_key_first( $errors );
		return match ( true ) {
			'store_type' === $field                   => __( 'Choose what kind of store it is.', 'logicweft-dispatch' ),
			str_ends_with( $field, '.days' )          => __( 'Choose at least one day for each method you offer, or add hours on the Slot rules screen.', 'logicweft-dispatch' ),
			str_ends_with( $field, '.closes' ), str_ends_with( $field, '.opens' ) => __( 'Each window needs an opening time before its closing time, with room for at least one slot.', 'logicweft-dispatch' ),
			str_ends_with( $field, '.slot_minutes' )  => __( 'Enter a slot length from 15 to 480 minutes.', 'logicweft-dispatch' ),
			str_ends_with( $field, '.capacity' )      => __( 'Enter the orders per slot as a whole number from 1 to 1000.', 'logicweft-dispatch' ),
			str_starts_with( $field, 'postcodes' )    => __( 'One of the postcodes is not valid. Use a postcode, a wildcard like BS1* or a range like 90210...90299.', 'logicweft-dispatch' ),
			'radius_km' === $field                    => __( 'Enter a distance from 0.1 to 100 km.', 'logicweft-dispatch' ),
			'store_point' === $field                  => __( 'A distance area needs the store\'s location as latitude, longitude, like 51.4545,-2.5879.', 'logicweft-dispatch' ),
			'fee' === $field, 'min_order' === $field  => __( 'Enter amounts as numbers, like 3 or 2.50.', 'logicweft-dispatch' ),
			str_ends_with( $field, '_lead_minutes' ), 'days_ahead' === $field => __( 'Enter whole numbers within the limits shown.', 'logicweft-dispatch' ),
			str_starts_with( $field, 'people.' )      => __( 'Choose a user and a role on each row you fill in.', 'logicweft-dispatch' ),
			default                                   => __( 'Some fields were not valid. Check them and save again.', 'logicweft-dispatch' ),
		};
	}

	/**
	 * The step after $id, or the final step.
	 *
	 * @param string $id Step id.
	 */
	private static function next( string $id ): string {
		$ids   = array_keys( Setup::wizard()->steps()->all() );
		$index = array_search( $id, $ids, true );
		return false === $index ? Setup::FINAL_STEP : ( $ids[ $index + 1 ] ?? Setup::FINAL_STEP );
	}

	/**
	 * A handler result.
	 *
	 * @param string $step    Step to go to.
	 * @param string $type    `success` or `error`.
	 * @param string $message Message.
	 * @return array{step: string, type: string, message: string}
	 */
	private static function notice( string $step, string $type, string $message ): array {
		return array(
			'step'    => $step,
			'type'    => $type,
			'message' => $message,
		);
	}

	/**
	 * Prints and forgets the stored notice.
	 */
	private static function print_notice(): void {
		$key    = self::NOTICE . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) || ! is_string( $notice['message'] ?? null ) ) {
			return;
		}
		delete_transient( $key );
		wp_admin_notice(
			esc_html( $notice['message'] ),
			array(
				'type'        => 'error' === ( $notice['type'] ?? '' ) ? 'error' : 'success',
				'dismissible' => true,
			)
		);
	}
}
