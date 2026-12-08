<?php
/**
 * Plugin deactivation handler.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation;

defined( 'ABSPATH' ) || exit;

/**
 * Class Deactivator
 */
final class Deactivator {

	/**
	 * Run deactivation tasks.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}
}
