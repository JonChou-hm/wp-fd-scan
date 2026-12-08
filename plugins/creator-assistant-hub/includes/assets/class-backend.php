<?php
/**
 * Backend Assets.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Assets;

use CreatorAssistantHub\Assets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles back-end asset enqueueing scoped to specific admin screens.
 */
class Backend extends Assets {

	/**
	 * Assets to enqueue per admin screen ID.
	 *
	 * @var array<string, string[]>
	 */
	private static array $screen_assets = array();

	/**
	 * Registers the action that enqueues assets on the matching admin screen.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action(
			'admin_enqueue_scripts',
			function ( string $hook ): void {
				self::enqueue( self::$screen_assets[ $hook ] ?? array() );
			}
		);
	}

	/**
	 * Schedules handles to be enqueued when a specific admin screen is active.
	 *
	 * @param string   $screen  The admin screen ID (e.g. 'settings_page_creator-assistant-hub').
	 * @param string[] $handles Script/style handles to enqueue on that screen.
	 *
	 * @return void
	 */
	public static function enqueue_on_screen( string $screen, array $handles = array() ): void {
		self::$screen_assets[ $screen ] = array_unique( array_merge( self::$screen_assets[ $screen ] ?? array(), $handles ) );
	}
}
