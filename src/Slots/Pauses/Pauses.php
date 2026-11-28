<?php
/**
 * Pausing a method or a slot, and resuming on time.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\Slots\Pauses;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Dispatch\Domain\Closure;
use LogicWeft\Dispatch\Domain\Method;
use LogicWeft\Dispatch\Domain\SlotRef;
use LogicWeft\Dispatch\Install\Installer;
use LogicWeft\Dispatch\Slots\AuditTrail;
use LogicWeft\Dispatch\Slots\ClosureRepository;
use LogicWeft\Dispatch\Slots\InvalidInput;
use LogicWeft\Dispatch\Slots\StoreAuditTrail;
use LogicWeft\Dispatch\Slots\VersionConflict;

/**
 * A pause is a `paused` row of the closures table: a whole method (or both) from now until a time, or one slot for
 * its own span. Availability shows paused slots as paused while the row lasts, so a pause ends on time even if no
 * job runs; one Action Scheduler action at the end, carrying the row's version, then removes the row (a later change
 * to the row makes that action do nothing). Resuming early removes the row and its action. Every pause and resume is
 * audited. Adapted from Plattivo 1.2.1's `PauseScheduler` (docs/decisions.md D-002).
 */
final class Pauses {

	/**
	 * Action Scheduler hook of the resume job.
	 */
	public const RESUME_HOOK = 'lwdispatch_resume_pause';

	/**
	 * Creates the service.
	 *
	 * @param ClosureRepository $closures Closures table.
	 * @param AuditTrail        $audit    Audit log.
	 */
	public function __construct(
		private readonly ClosureRepository $closures = new ClosureRepository(),
		private readonly AuditTrail $audit = new StoreAuditTrail(),
	) {
	}

	/**
	 * Hooks the resume job.
	 */
	public static function register(): void {
		add_action( self::RESUME_HOOK, array( self::class, 'run_resume' ), 10, 2 );
	}

	/**
	 * The resume job's callback.
	 *
	 * @param mixed $id      Row id.
	 * @param mixed $version Row version the action was scheduled for.
	 */
	public static function run_resume( $id = 0, $version = 0 ): void {
		( new self() )->expire( (int) $id, (int) $version, new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) );
	}

	/**
	 * Pauses a method (or both, when null) from now until $until.
	 *
	 * @param Method|null       $method Method, or null for both.
	 * @param DateTimeImmutable $until  End.
	 * @param string            $reason Staff note.
	 * @param DateTimeImmutable $now    Now.
	 * @throws InvalidInput When the end is not after now.
	 */
	public function pause_method( ?Method $method, DateTimeImmutable $until, string $reason, DateTimeImmutable $now ): Closure {
		if ( $until <= $now ) {
			$invalid = new InvalidInput( array( 'until' => InvalidInput::PAST ) );
			throw $invalid;
		}
		return $this->save( new Closure( 0, $method, Closure::PAUSED, $now, $until, $reason ) );
	}

	/**
	 * Pauses one slot for its own span.
	 *
	 * @param SlotRef           $slot   Slot.
	 * @param DateTimeImmutable $end    Slot end (UTC).
	 * @param string            $reason Staff note.
	 * @param DateTimeImmutable $now    Now.
	 * @throws InvalidInput When the slot is over.
	 */
	public function pause_slot( SlotRef $slot, DateTimeImmutable $end, string $reason, DateTimeImmutable $now ): Closure {
		if ( $end <= $now || $end <= $slot->start ) {
			$invalid = new InvalidInput( array( 'ref' => InvalidInput::PAST ) );
			throw $invalid;
		}
		return $this->save( new Closure( 0, $slot->method, Closure::PAUSED, $slot->start, $end, $reason ) );
	}

	/**
	 * Ends a pause now (removes it).
	 *
	 * @param int $id Pause id.
	 * @return bool False when there is no such pause.
	 */
	public function resume( int $id ): bool {
		$pause = $this->closures->find( $id );
		if ( null === $pause || Closure::PAUSED !== $pause->kind ) {
			return false;
		}
		try {
			$this->closures->delete( $id, null );
		} catch ( VersionConflict ) {
			return false;
		}
		self::unschedule( $pause );
		$this->audit->record( 'pause.resumed', 'closure', $id, self::plain( $pause ), null );
		return true;
	}

	/**
	 * Removes a pause that has ended, when it is still at the version its action was scheduled for.
	 *
	 * @param int               $id      Pause id.
	 * @param int               $version Version.
	 * @param DateTimeImmutable $now     Now.
	 */
	public function expire( int $id, int $version, DateTimeImmutable $now ): bool {
		$pause = $this->closures->find( $id );
		if ( null === $pause || Closure::PAUSED !== $pause->kind || $pause->version !== $version || $pause->ends > $now ) {
			return false;
		}
		try {
			$this->closures->delete( $id, $version );
		} catch ( VersionConflict ) {
			return false;
		}
		$this->audit->record( 'pause.ended', 'closure', $id, self::plain( $pause ), null );
		return true;
	}

	/**
	 * Schedules the end of a saved pause (also after its time was changed).
	 *
	 * @param Closure $pause Saved pause.
	 */
	public static function schedule( Closure $pause ): void {
		if ( Closure::PAUSED === $pause->kind && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( $pause->ends->getTimestamp(), self::RESUME_HOOK, self::args( $pause ), Installer::AS_GROUP, true );
		}
	}

	/**
	 * Removes the scheduled end of a pause.
	 *
	 * @param Closure $pause Pause.
	 */
	public static function unschedule( Closure $pause ): void {
		if ( function_exists( 'as_unschedule_action' ) ) {
			as_unschedule_action( self::RESUME_HOOK, self::args( $pause ), Installer::AS_GROUP );
		}
	}

	/**
	 * Saves a pause, schedules its end and audits it.
	 *
	 * @param Closure $pause Pause.
	 */
	private function save( Closure $pause ): Closure {
		$saved = $this->closures->create( $pause, get_current_user_id() );
		self::schedule( $saved );
		$this->audit->record( 'pause.created', 'closure', $saved->id, null, self::plain( $saved ), $saved->reason );
		return $saved;
	}

	/**
	 * The resume action's arguments.
	 *
	 * @param Closure $pause Pause.
	 * @return array{id: int, version: int}
	 */
	private static function args( Closure $pause ): array {
		return array(
			'id'      => $pause->id,
			'version' => $pause->version,
		);
	}

	/**
	 * Plain values for the audit log.
	 *
	 * @param Closure $closure Closure.
	 * @return array<string, mixed>
	 */
	public static function plain( Closure $closure ): array {
		return array(
			'method'  => null === $closure->method ? '' : $closure->method->value,
			'kind'    => $closure->kind,
			'starts'  => $closure->starts->format( 'Y-m-d H:i:s' ),
			'ends'    => $closure->ends->format( 'Y-m-d H:i:s' ),
			'reason'  => $closure->reason,
			'version' => $closure->version,
		);
	}
}
