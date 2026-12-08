<?php
/**
 * Plugin deactivation.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Core;

defined( 'ABSPATH' ) || exit;

use Hosturia\Builder\Styling\StyleRegenerationQueue;

/**
 * Stops the plugin's background work when it is deactivated (data stays,
 * so pages come back unchanged on reactivation; uninstall removes it).
 */
final class Deactivator {

	/**
	 * Remove scheduled events.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( StyleRegenerationQueue::HOOK );
	}
}
