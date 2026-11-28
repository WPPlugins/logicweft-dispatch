<?php
/**
 * Setup step: weekly hours.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Setup\Steps;

use InvalidArgumentException;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\SlotRule;
use LogicWeft\Dispatch\Install\Roles;
use LogicWeft\Dispatch\Rest\AdminSlotRulesController;
use LogicWeft\Dispatch\Settings\Settings;
use LogicWeft\Dispatch\Setup\Checks;
use LogicWeft\Dispatch\Setup\Presets;
use LogicWeft\Dispatch\Setup\Setup;
use LogicWeft\Dispatch\Slots\SlotRuleRepository;
use LogicWeft\Dispatch\Slots\StoreAuditTrail;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Input\InputResult;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\SetupRefusal;
use LogicWeft\Dispatch\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * One weekly window per method that is on (days, opening and closing time, slot length, places per slot), prefilled
 * from the store type's preset, saved as slot rules: one per chosen day, audited like the Slot rules screen. A day
 * that already has an overlapping window for the method keeps it, so running the wizard again never changes or
 * removes hours; more windows and changes are on the Slot rules screen. Setup needs weekly hours for every method
 * that is on, from this step or from that screen.
 */
final class HoursStep implements SetupStep {

	/**
	 * What the last save did: windows added and days kept as they were (for the wizard's notice).
	 *
	 * @var array{added: int, kept: int}
	 */
	public static array $last = array(
		'added' => 0,
		'kept'  => 0,
	);

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'hours';
	}

	/**
	 * Capability on top of the setup one.
	 */
	public function capability(): string {
		return Roles::CAP_MANAGE_SLOTS;
	}

	/**
	 * Setup needs weekly hours.
	 */
	public function required(): bool {
		return true;
	}

	/**
	 * Fields: one window per method.
	 *
	 * @return array<string, string|array<string, mixed>>
	 */
	public function args(): array {
		$window = array(
			'type'       => 'object',
			'properties' => array(
				'days'         => array(
					'type'  => 'list',
					'max'   => 7,
					'items' => array(
						'type' => 'int',
						'min'  => 1,
						'max'  => 7,
					),
				),
				'opens'        => array(
					'type' => 'text',
					'max'  => 5,
				),
				'closes'       => array(
					'type' => 'text',
					'max'  => 5,
				),
				'slot_minutes' => array(
					'type' => 'int',
					'min'  => SlotRule::MIN_SLOT_MINUTES,
					'max'  => SlotRule::MAX_SLOT_MINUTES,
				),
				'capacity'     => array(
					'type' => 'int',
					'min'  => 1,
					'max'  => SlotRule::MAX_CAPACITY,
				),
			),
		);
		return array(
			Method::DELIVERY->value => $window,
			Method::PICKUP->value   => $window,
		);
	}

	/**
	 * Per method that is on: the preset's window and the windows it has.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		$type   = (string) ( Setup::progress()->value( StoreStep::PRESET ) ?? Settings::get( Settings::STORE_TYPE ) );
		$repo   = new SlotRuleRepository();
		$values = array( 'methods' => array() );
		foreach ( Checks::enabled() as $method ) {
			$values['methods'][]                  = $method->value;
			$values[ $method->value ]             = Presets::hours( $type, $method );
			$values['existing'][ $method->value ] = array_map(
				static fn( SlotRule $rule ): array => array(
					'weekday'      => $rule->weekday,
					'opens'        => $rule->opens,
					'closes'       => $rule->closes,
					'slot_minutes' => $rule->slot_minutes,
					'capacity'     => $rule->capacity,
				),
				$repo->active( $method )
			);
		}
		return $values;
	}

	/**
	 * Adds a slot rule for each chosen day without an overlapping window.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 * @throws SetupRefusal When a window is invalid, or a method that is on would have no hours.
	 */
	public function save( AuditContext $context, array $data ): void {
		$repo  = new SlotRuleRepository();
		$audit = new StoreAuditTrail();
		$rules = array();
		foreach ( Checks::enabled() as $method ) {
			$window = is_array( $data[ $method->value ] ?? null ) ? $data[ $method->value ] : array();
			foreach ( array_unique( array_map( 'intval', (array) ( $window['days'] ?? array() ) ) ) as $day ) {
				try {
					$rules[] = new SlotRule( 0, $method, $day, (string) ( $window['opens'] ?? '' ), (string) ( $window['closes'] ?? '' ), (int) ( $window['slot_minutes'] ?? 0 ), (int) ( $window['capacity'] ?? 0 ) );
				} catch ( InvalidArgumentException ) {
					$refusal = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => array( $method->value . '.closes' => InputResult::FORMAT ) ) );
					throw $refusal;
				}
			}
		}
		self::$last = array(
			'added' => 0,
			'kept'  => 0,
		);
		foreach ( $rules as $rule ) {
			if ( null !== $repo->overlapping( $rule ) ) {
				++self::$last['kept'];
				continue;
			}
			$saved = $repo->create( $rule );
			$audit->record( 'slot_rule.created', 'slot_rule', $saved->id, null, AdminSlotRulesController::shape( $saved ) );
			++self::$last['added'];
		}
		foreach ( Checks::enabled() as $method ) {
			if ( array() === $repo->active( $method ) ) {
				$refusal = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => array( $method->value . '.days' => InputResult::REQUIRED ) ) );
				throw $refusal;
			}
		}
	}
}
