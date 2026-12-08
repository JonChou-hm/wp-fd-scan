<?php
/**
 * Plugin Name:       ModelGain Event Abilities
 * Description:       Expose safe event-management capabilities through the native WordPress Abilities API.
 * Version:           0.1.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            ModelGain
 * Text Domain:       modelgain-event-abilities
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package ModelGainEventAbilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/src/class-plugin.php';

add_action(
	'plugins_loaded',
	static function (): void {
		\ModelGain\WordPress\EventAbilities\Plugin::instance()->register();
	}
);
