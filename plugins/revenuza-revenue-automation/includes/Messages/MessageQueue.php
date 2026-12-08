<?php
/**
 * Action Scheduler message queue.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Messages;

use Revenuza\RevenueAutomation\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Class MessageQueue
 */
final class MessageQueue {

	/**
	 * Action Scheduler hook name.
	 */
	public const ACTION = 'revenuza_send_message';

	/**
	 * Action Scheduler group.
	 */
	public const GROUP = 'revenuza';

	/**
	 * Register queue handler.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::ACTION, array( self::class, 'handle' ), 10, 1 );
	}

	/**
	 * Enqueue a message for asynchronous sending.
	 *
	 * @param int $message_id Message ID.
	 * @return void
	 */
	public static function enqueue( int $message_id ): void {
		if ( $message_id <= 0 ) {
			return;
		}

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::ACTION, array( $message_id ), self::GROUP );
			return;
		}

		wp_schedule_single_event( time() + 1, self::ACTION, array( $message_id ) );
	}

	/**
	 * Process a queued message send job.
	 *
	 * @param int $message_id Message ID.
	 * @return void
	 */
	public static function handle( int $message_id ): void {
		Logger::log(
			'debug',
			'Processing queued WhatsApp message.',
			array(
				'message_id' => $message_id,
			)
		);

		( new MessageSender() )->send( $message_id );
	}
}
