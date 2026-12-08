<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Actions;

defined( 'ABSPATH' ) || exit;

/**
 * One optional daily run for a cleaner: off until the owner turns it on, its own lock, and a safety stop when the
 * number of candidates looks wrong (over 5,000, or over max(500, 5 times the last run)). The cleaner itself caps
 * what one run does. Three options per run: <base>, <base>_state and <base>_lock.
 */
final class AutoRun {
	public const BREAKER_MAX   = 5000;
	public const BREAKER_FLOOR = 500;

	public function __construct( private string $base ) {}

	public function on(): bool {
		return '1' === (string) get_option( $this->base, '0' );
	}

	public function save( bool $on ): void {
		update_option( $this->base, $on ? '1' : '0', false );
	}

	/** @return array{time:int,prev:?int,moved:int,held:int,total:int} */
	public function state(): array {
		$s = get_option( $this->base . '_state', array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'time'  => (int) ( $s['time'] ?? 0 ),
			'prev'  => isset( $s['prev'] ) ? (int) $s['prev'] : null,
			'moved' => (int) ( $s['moved'] ?? 0 ),
			'held'  => (int) ( $s['held'] ?? 0 ),
			'total' => (int) ( $s['total'] ?? 0 ),
		);
	}

	/**
	 * @param string   $log   Action log name. A held-back run logs "<name>_skipped".
	 * @param string   $what  What the run does, for the held-back line.
	 * @param callable $count Returns how many candidates there are now.
	 * @param callable $act   Takes that count, does one capped batch, returns how many it changed.
	 * @return array{ran:bool,reason:string,moved:int}
	 */
	public function run( string $log, string $what, callable $count, callable $act ): array {
		$none = array(
			'ran'    => false,
			'reason' => '',
			'moved'  => 0,
		);
		if ( ! $this->on() ) {
			return array( 'reason' => 'off' ) + $none;
		}
		if ( ! AutoCleanup::lock( $this->base . '_lock' ) ) {
			return array( 'reason' => 'locked' ) + $none;
		}
		$state      = $this->state();
		$moved      = 0;
		$tripped    = false;
		$candidates = 0;
		try {
			$candidates = (int) $count();
			$tripped    = AutoCleanup::tripped( $candidates, $state['prev'], self::BREAKER_MAX, self::BREAKER_FLOOR );
			if ( $tripped ) {
				ActionLog::add( $log . '_skipped', 0, sprintf( 'Automatic %1$s held back: %2$d candidates is more than the safety limit allows. Review them and clean by hand.', $what, $candidates ) );
			} elseif ( $candidates > 0 ) {
				ActionLog::setSource( 'automatic' );
				$moved = (int) $act( $candidates );
			}
		} finally {
			ActionLog::setSource( null );
			AutoCleanup::unlock( $this->base . '_lock' );
		}
		update_option(
			$this->base . '_state',
			array(
				'time'  => time(),
				'prev'  => $candidates,
				'moved' => $moved,
				'held'  => $tripped ? $candidates : 0,
				'total' => $state['total'] + $moved,
			),
			false
		);
		return array(
			'ran'    => true,
			'reason' => $tripped ? 'held' : '',
			'moved'  => $moved,
		);
	}

	/**
	 * The switch in a section: a checkbox that saves on its own, what the last run did, and a notice when a run was held back.
	 *
	 * @param string $action   The admin-post action and nonce name of the section.
	 * @param string $label    The checkbox label, which says what the run does.
	 * @param string $help     The sentence under it.
	 * @param string $lastFmt  "Last run" line with %1$s time, %2$s changed, %3$s total.
	 * @param string $heldFmt  Notice with %s candidates.
	 */
	public function draw( string $action, string $heading, string $label, string $help, string $lastFmt, string $heldFmt ): void {
		$on = $this->on();
		echo '<h3>' . esc_html( $heading ) . '</h3>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( $action );
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="do" value="auto">';
		echo '<p><label><input type="checkbox" name="auto_on" value="1"' . checked( $on, true, false ) . '> ' . esc_html( $label ) . '</label> <button type="submit" class="button">' . esc_html__( 'Save', 'tablewright-database-manager' ) . '</button></p></form>';
		echo '<p class="description">' . esc_html( $help ) . '</p>';
		$s = $this->state();
		if ( $s['time'] > 0 ) {
			echo '<p class="description">' . esc_html( sprintf( $lastFmt, wp_date( 'Y-m-d H:i', $s['time'] ), number_format_i18n( $s['moved'] ), number_format_i18n( $s['total'] ) ) ) . '</p>';
		}
		if ( $on && $s['held'] > 0 ) {
			echo '<p class="notice notice-warning inline" style="padding:6px 10px">' . esc_html( sprintf( $heldFmt, number_format_i18n( $s['held'] ) ) ) . '</p>';
		}
	}
}
