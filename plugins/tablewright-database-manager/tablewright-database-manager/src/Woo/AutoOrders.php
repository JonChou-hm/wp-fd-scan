<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Woo;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Actions\ActionLog;
use Tablewright\DatabaseManager\Actions\AutoCleanup;

/**
 * An optional daily run of step 1 only: stale orders go to the WooCommerce trash, where they can be restored.
 * Deleting for good is never automatic. Off until the owner turns it on, and it uses the same ages, skips and
 * safety rules as the manual step. Each run is capped, takes a lock, and stops by itself when the numbers look wrong.
 */
final class AutoOrders {
	public const OPTION        = 'tablewright_dm_woo_auto';
	public const STATE         = 'tablewright_dm_woo_auto_state';
	public const LOCK          = 'tablewright_dm_woo_auto_lock';
	public const CAP           = Rules::PER_CLICK;
	public const BREAKER_MAX   = 5000;
	public const BREAKER_FLOOR = 500;
	public const BUDGET        = 20.0;

	public static function on(): bool {
		return '1' === (string) get_option( self::OPTION, '0' );
	}

	public static function save( bool $on ): void {
		update_option( self::OPTION, $on ? '1' : '0', false );
	}

	/** Too many candidates, or a jump from the last run, means a person should look first. */
	public static function tripped( int $candidates, ?int $previous ): bool {
		return AutoCleanup::tripped( $candidates, $previous, self::BREAKER_MAX, self::BREAKER_FLOOR );
	}

	/** @return array{time:int,prev:?int,moved:int,skipped:int,held:int,total:int} */
	public static function state(): array {
		$s = get_option( self::STATE, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'time'    => (int) ( $s['time'] ?? 0 ),
			'prev'    => isset( $s['prev'] ) ? (int) $s['prev'] : null,
			'moved'   => (int) ( $s['moved'] ?? 0 ),
			'skipped' => (int) ( $s['skipped'] ?? 0 ),
			'held'    => (int) ( $s['held'] ?? 0 ),
			'total'   => (int) ( $s['total'] ?? 0 ),
		);
	}

	/**
	 * @param float $seconds How long one run may spend moving orders. A run also stops at the cap.
	 * @return array{ran:bool,reason:string,moved:int}
	 */
	public static function run( float $seconds = self::BUDGET ): array {
		$none = array(
			'ran'    => false,
			'reason' => '',
			'moved'  => 0,
		);
		if ( ! self::on() ) {
			return array( 'reason' => 'off' ) + $none;
		}
		if ( ! ( new WooOrders() )->available() ) {
			return array( 'reason' => 'unavailable' ) + $none;
		}
		if ( ! AutoCleanup::lock( self::LOCK ) ) {
			return array( 'reason' => 'locked' ) + $none;
		}
		$state      = self::state();
		$moved      = 0;
		$skipped    = 0;
		$tripped    = false;
		$candidates = 0;
		try {
			// An order the owner restored from the trash is left alone from now on, so the run never undoes a decision.
			OrderCleaner::holdRestored();
			$candidates = OrderCleaner::previewTrash()['total'];
			$tripped    = self::tripped( $candidates, $state['prev'] );
			if ( $tripped ) {
				ActionLog::add( 'woo_auto_skipped', 0, sprintf( 'Automatic stale order cleaning held back: %d candidates is more than the safety limit allows. Review them in the WooCommerce section and move them by hand.', $candidates ) );
			} elseif ( $candidates > 0 ) {
				ActionLog::setSource( 'automatic' );
				$r       = OrderCleaner::trash( $candidates, $seconds );
				$moved   = (int) $r['moved'];
				$skipped = (int) $r['skipped'];
			}
		} finally {
			ActionLog::setSource( null );
			AutoCleanup::unlock( self::LOCK );
		}
		update_option(
			self::STATE,
			array(
				'time'    => time(),
				'prev'    => $candidates,
				'moved'   => $moved,
				'skipped' => $skipped,
				'held'    => $tripped ? $candidates : 0,
				'total'   => $state['total'] + $moved,
			),
			false
		);
		return array(
			'ran'    => true,
			'reason' => $tripped ? 'held' : '',
			'moved'  => $moved,
		);
	}
}
