<?php
/**
 * Setup step: finish.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Setup\Steps;

use LogicWeft\Dispatch\Admin\ActivationNotice;
use LogicWeft\Dispatch\Demo\ZonePart;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Setup\Checks;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * The last step: the checks again and the links to try it. Saving finishes setup (the core's SetupProgress) once
 * the required steps are done, and puts the activation notice away, since it only points here. Delivery and Pickup
 * that the demo store put in a zone become the owner's (Demo\ZonePart::keep()), so removing the demo later leaves
 * them at checkout.
 */
final class FinishStep implements SetupStep {

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'finish';
	}

	/**
	 * Capability on top of the setup one.
	 */
	public function capability(): string {
		return Roles::CAP_MANAGE_SETTINGS;
	}

	/**
	 * The final step is never skipped.
	 */
	public function required(): bool {
		return true;
	}

	/**
	 * No fields.
	 *
	 * @return array<string, string|array<string, mixed>>
	 */
	public function args(): array {
		return array();
	}

	/**
	 * Links to try the store.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		return array(
			'app_url'      => home_url( '/' . (string) Settings::get( Settings::APP_SLUG ) . '/' ),
			'checkout_url' => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '',
			'shop_url'     => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '',
			'methods'      => array_map( static fn( $method ): string => $method->value, Checks::enabled() ),
		);
	}

	/**
	 * Finishes setup, and keeps the shipping zone methods the demo added.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 */
	public function save( AuditContext $context, array $data ): void {
		delete_option( ActivationNotice::OPTION );
		ZonePart::keep();
	}
}
