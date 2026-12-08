<?php
/**
 * Per-attachment states (`_tagduck_state`).
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Allowed values: queued -> sending -> processing -> suggested -> accepted | error | skipped | canceled.
 */
final class State {

	public const QUEUED     = 'queued';
	public const SENDING    = 'sending';
	public const PROCESSING = 'processing';
	public const SUGGESTED  = 'suggested';
	public const ERROR      = 'error';
	public const SKIPPED    = 'skipped';
	public const CANCELED   = 'canceled';
	public const ACCEPTED   = 'accepted';

	/**
	 * All states in display order.
	 *
	 * @return list<string>
	 */
	public static function all(): array {
		return array( self::QUEUED, self::SENDING, self::PROCESSING, self::SUGGESTED, self::ERROR, self::SKIPPED, self::CANCELED, self::ACCEPTED );
	}

	/**
	 * States of an image that is already in the pipeline (cannot be queued again).
	 *
	 * @return list<string>
	 */
	public static function in_pipeline(): array {
		return array( self::QUEUED, self::SENDING, self::PROCESSING );
	}

	/**
	 * Translated label.
	 *
	 * @param string $state State.
	 * @return string
	 */
	public static function label( string $state ): string {
		switch ( $state ) {
			case self::QUEUED:
				return __( 'Queued', 'tagduck' );
			case self::SENDING:
				return __( 'Sending', 'tagduck' );
			case self::PROCESSING:
				return __( 'Processing', 'tagduck' );
			case self::SUGGESTED:
				return __( 'Suggested', 'tagduck' );
			case self::ERROR:
				return __( 'Error', 'tagduck' );
			case self::SKIPPED:
				return __( 'Skipped', 'tagduck' );
			case self::CANCELED:
				return __( 'Canceled', 'tagduck' );
			case self::ACCEPTED:
				return __( 'Accepted', 'tagduck' );
		}

		return '';
	}
}
