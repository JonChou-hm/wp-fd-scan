<?php
/**
 * Qdrant Keep-Alive.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Features;

use CreatorAssistantHub\Clients\Qdrant_Client;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends a daily ping to the Qdrant Cloud free-tier cluster so that the server
 * is not automatically suspended due to inactivity.
 *
 * The ping is a lightweight GET /cluster request (reusing Qdrant_Client::ready())
 * and is only sent when Qdrant has been configured and is reachable.
 */
class Qdrant_Keepalive {

	const CRON_HOOK     = 'creator_assistant_hub_qdrant_keepalive';
	const CRON_INTERVAL = 'daily';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( self::CRON_HOOK, array( __CLASS__, 'ping' ) );

		add_action( 'wp', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Schedule the daily cron event if it is not already scheduled.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), self::CRON_INTERVAL, self::CRON_HOOK );
		}
	}

	/**
	 * Unschedule the cron event (called on plugin deactivation).
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		$timestamp = wp_next_scheduled( self::CRON_HOOK );

		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::CRON_HOOK );
		}
	}

	/**
	 * WordPress action callback: fires the ping and discards the result.
	 *
	 * Registered as the cron hook callback. Action callbacks must be void;
	 * callers that need the outcome should use do_ping() directly.
	 *
	 * @return void
	 */
	public static function ping(): void {
		self::do_ping();
	}

	/**
	 * Send a lightweight ping to Qdrant to keep the free-tier cluster alive.
	 *
	 * Uses Qdrant_Client::ready() which calls GET /cluster — minimal overhead,
	 * no writes, no side effects.
	 *
	 * @return bool True if Qdrant responded successfully, false otherwise.
	 */
	public static function do_ping(): bool {
		return Qdrant_Client::ready();
	}
}
