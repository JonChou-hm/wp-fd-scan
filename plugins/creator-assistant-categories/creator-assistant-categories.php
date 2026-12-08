<?php
/**
 * Creator Assistant Categories
 *
 * @package           CreatorAssistantCategories
 * @author            Alessandro Lioce
 * @copyright         2026 Alessandro Lioce
 * @license           GPL-2.0+
 *
 * @wordpress-plugin
 * Plugin Name: Creator Assistant Categories
 * Plugin URI: https://www.creator-assistant.it
 * Description: Groups your articles by topic, builds a category tree from the groups and keeps every article in the right category.
 * Version: 1.1.0
 * Requires at least: 6.8
 * Requires PHP: 7.4
 * Requires Plugins: creator-assistant-hub
 * Author: Alessandro Lioce
 * Author URI: https://alessandrolioce.it/
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: creator-assistant-categories
 * Domain Path: /languages
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

add_action(
	'creator_assistant_hub_loaded',
	static function (): void {
		// The clustering client, the batch action and the points filter this
		// plugin is built on arrived together in Hub. Requires Plugins cannot
		// ask for a version, so an older Hub leaves the plugin idle with a
		// notice instead of a fatal error.
		if ( ! class_exists( 'CreatorAssistantHub\Clients\Clustering_Client' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Creator Assistant Categories needs Creator Assistant Hub 1.2.0 or later.', 'creator-assistant-categories' ) . '</p></div>';
				}
			);

			return;
		}

		CreatorAssistantHub\Plugin::autoload_register( 'CreatorAssistantCategories', __FILE__ );
		CreatorAssistantCategories\Features::init();
	}
);

// At the top level, not in the closure above: activate_{$plugin} fires right
// after this file is included, before creator_assistant_hub_loaded runs for
// the request (.agents/plugin-reactivation-vectorizer-catchup.md). The plugin
// turns on Hub's summary vectorizer, so posts saved while it was off must be
// vectorized now, not at the next hourly run.
register_activation_hook(
	__FILE__,
	static function (): void {
		if ( class_exists( 'CreatorAssistantHub\Features\Cron_Vectorizer' ) ) {
			CreatorAssistantHub\Features\Cron_Vectorizer::schedule_catchup();
		}
	}
);

// Outside the closure: the cron events must go away even when Hub is missing.
register_deactivation_hook(
	__FILE__,
	static function (): void {
		wp_clear_scheduled_hook( 'creator_assistant_categories_name_tree' );
		wp_clear_scheduled_hook( 'creator_assistant_categories_check_run' );
	}
);
