<?php
/**
 * Plugin Name:          Search Desk – Product Search for WooCommerce
 * Plugin URI:           https://wedoingood.com/plugins/search-desk/
 * Description:          Fast, typo-tolerant product search with live suggestions in any theme: SKUs, variations, attributes, synonyms and a results page in the same order.
 * Version:              1.2.1
 * Requires at least:    6.6
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 9.6
 * WC tested up to:      11.3
 * Author:               wedoingood
 * Author URI:           https://wedoingood.com/
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          search-desk
 * Domain Path:          /languages
 *
 * @package SearchDesk
 */

defined( 'ABSPATH' ) || exit;

define( 'SEARCH_DESK_VERSION', '1.2.1' );
define( 'SEARCH_DESK_API', '1' );
define( 'SEARCH_DESK_FILE', __FILE__ );
define( 'SEARCH_DESK_PATH', plugin_dir_path( __FILE__ ) );
define( 'SEARCH_DESK_URL', plugin_dir_url( __FILE__ ) );

require_once SEARCH_DESK_PATH . 'includes/class-regional-translations.php';
\SearchDesk\Regional_Translations::init();

foreach ( array( 'class-text', 'class-settings', 'class-synonyms', 'class-fields', 'class-query', 'class-result', 'interface-language-provider', 'class-language-none', 'class-language-wpml', 'class-language-polylang', 'class-languages', 'class-document-builder', 'interface-index-backend', 'class-option-engine', 'class-ranker', 'class-option-index', 'class-index-manager', 'class-visibility', 'class-native-fallback', 'class-searcher', 'class-results-query', 'class-request-guard', 'class-suggest-endpoint', 'class-assets', 'class-forms', 'class-admin', 'class-admin-status', 'class-feedback', 'class-pro-notes', 'class-cli', 'class-plugin' ) as $search_desk_file ) {
	require_once SEARCH_DESK_PATH . 'includes/' . $search_desk_file . '.php';
}

register_activation_hook( __FILE__, array( '\SearchDesk\Plugin', 'activate' ) );
register_activation_hook( __FILE__, array( '\SearchDesk\Pro_Notes', 'remember_start' ) );
register_deactivation_hook( __FILE__, array( '\SearchDesk\Plugin', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

\SearchDesk\Plugin::boot();
