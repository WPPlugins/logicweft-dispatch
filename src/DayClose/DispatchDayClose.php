<?php
/**
 * LogicWeft Dispatch's day close.
 *
 * @package LogicWeft\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\Dispatch\DayClose;

use Closure;
use DateTimeImmutable;
use LogicWeft\Dispatch\Fulfilment\Transaction;
use LogicWeft\Dispatch\Install\Schema;
use LogicWeft\Dispatch\Operator\Events;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\DayClose;
use LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\LedgerSources;

/**
 * The core's DayClose (wc-ops-core ADR-003) with Dispatch's sources: orders, cash on delivery, money and notes. It
 * runs in Fulfilment\Transaction, so marking Ready orders Not collected joins the close's transaction and the
 * fulfilment hooks and `day.closed` reach the change feed after its commit. Add-ons add sources on
 * `lwdispatch_day_close_sources`; reopening needs a reason and is audited.
 */
final class DispatchDayClose {

	/**
	 * The core service.
	 *
	 * @var DayClose
	 */
	private DayClose $close;

	/**
	 * Builds it.
	 *
	 * @param NotesSource                         $notes   The notes source (the close passes the note through it).
	 * @param (Closure(LedgerSources): void)|null $sources Registers extra sources (tests); add-ons use the hook.
	 */
	public function __construct( private readonly NotesSource $notes = new NotesSource(), ?Closure $sources = null ) {
		$notes       = $this->notes;
		$this->close = new DayClose(
			Days::business_days(),
			Days::audit(),
			static function ( LedgerSources $registry ) use ( $notes, $sources ): void {
				$registry->register( new OrdersSource() );
				$registry->register( new CashSource() );
				$registry->register( new MoneySource() );
				$registry->register( $notes );
				if ( null !== $sources ) {
					$sources( $registry );
				}
				/**
				 * Registers day close ledger sources (`LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\LedgerSource`, prefixed in the zip): their
				 * checks, summary sections and what a close marks. The plugin registers orders, cash, money and notes.
				 *
				 * @since 0.1.0
				 * @param LedgerSources $registry The registry.
				 */
				do_action( 'lwdispatch_day_close_sources', $registry ); // Hooks::DAY_CLOSE_SOURCES.
			},
			static fn( Closure $work ): mixed => Transaction::run( $work ),
			static function ( string $type, int $scope, int $id, array $payload ): void {
				unset( $scope ); // The core's callback signature.
				Transaction::after_commit(
					static function () use ( $type, $id, $payload ): void {
						Events::record( $type, 'business_day', $id, $payload );
					}
				);
			},
			static fn( array $summary ): array => array(
				'orders'    => (int) ( $summary[ OrdersSource::ID ]['total'] ?? 0 ),
				'cash'      => (string) ( $summary[ CashSource::ID ]['collected'] ?? '0' ),
				'delivered' => (int) ( $summary[ OrdersSource::ID ]['delivered'] ?? 0 ),
				'collected' => (int) ( $summary[ OrdersSource::ID ]['collected'] ?? 0 ),
			),
		);
	}

	/**
	 * The close screen's data.
	 *
	 * @param string $business_date Y-m-d.
	 * @return array<string, mixed>
	 * @throws \LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\DayCloseConflict On a malformed date.
	 */
	public function preview( string $business_date ): array {
		return $this->close->preview( Schema::LIBRARY_KEY, $business_date );
	}

	/**
	 * Closes a day.
	 *
	 * @param string $business_date Y-m-d.
	 * @param string $notes         Carry-over notes for the next day.
	 * @return array<string, mixed>
	 * @throws \LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\DayCloseConflict When the core refuses the close.
	 */
	public function close( string $business_date, string $notes = '' ): array {
		$this->notes->use_notes( $notes );
		return $this->close->close( new AuditContext( Schema::LIBRARY_KEY, get_current_user_id(), new DateTimeImmutable( 'now' ) ), $business_date );
	}

	/**
	 * Reopens a closed day with a reason (audited) and returns its close screen data.
	 *
	 * @param string $business_date Y-m-d.
	 * @param string $reason        Why.
	 * @return array<string, mixed>
	 * @throws \LogicWeft\Dispatch\Vendor\WcOpsCore\DayClose\DayCloseConflict When the day is not closed or there is no reason.
	 */
	public function reopen( string $business_date, string $reason ): array {
		$this->close->reopen( new AuditContext( Schema::LIBRARY_KEY, get_current_user_id(), new DateTimeImmutable( 'now' ) ), $business_date, $reason );
		return $this->preview( $business_date );
	}
}
