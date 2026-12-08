<?php
/**
 * Plugin Name: SiteLang
 * Description: Translate WordPress content locally and add language-specific URLs.
 * Version: 1.1.8
 * Author: SiteLang
 * Text Domain: sitelang
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package SiteLang
 */

defined( 'ABSPATH' ) || exit;

define( 'SITELANG_VERSION', '1.1.8' );
define( 'SITELANG_FILE', __FILE__ );
define( 'SITELANG_PATH', plugin_dir_path( __FILE__ ) );
define( 'SITELANG_URL', plugin_dir_url( __FILE__ ) );
define( 'SITELANG_BASENAME', plugin_basename( __FILE__ ) );
define( 'SITELANG_DIRECTORY_BUILD', true );

require_once SITELANG_PATH . 'includes/class-activator.php';
require_once SITELANG_PATH . 'includes/class-migrations.php';
require_once SITELANG_PATH . 'includes/class-languages.php';
require_once SITELANG_PATH . 'includes/class-flag-assets.php';
require_once SITELANG_PATH . 'includes/class-mapping-repository.php';
require_once SITELANG_PATH . 'includes/class-review-translations.php';
require_once SITELANG_PATH . 'includes/class-xliff-exchange.php';
require_once SITELANG_PATH . 'includes/class-license-manager.php';
require_once SITELANG_PATH . 'includes/class-entitlements.php';
require_once SITELANG_PATH . 'includes/class-content-access.php';
require_once SITELANG_PATH . 'includes/class-openai-model-registry.php';
require_once SITELANG_PATH . 'includes/class-openai-translator.php';
require_once SITELANG_PATH . 'includes/class-translation-service.php';
require_once SITELANG_PATH . 'includes/class-router.php';
require_once SITELANG_PATH . 'includes/class-switcher.php';
require_once SITELANG_PATH . 'includes/class-elementor.php';
require_once SITELANG_PATH . 'includes/class-seo.php';
require_once SITELANG_PATH . 'includes/class-woocommerce.php';
require_once SITELANG_PATH . 'includes/class-merchant-feed.php';
require_once SITELANG_PATH . 'includes/class-sitemap.php';
require_once SITELANG_PATH . 'includes/class-internal-links.php';
require_once SITELANG_PATH . 'includes/class-manual-translation-editor.php';
require_once SITELANG_PATH . 'includes/class-admin.php';
require_once SITELANG_PATH . 'includes/class-plugin.php';
require_once SITELANG_PATH . 'includes/functions.php';

register_activation_hook( __FILE__, array( 'SiteLangWC\\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SiteLangWC\\Activator', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		if ( ! SiteLangWC\Migrations::maybe_run() ) {
			add_action( 'admin_notices', array( 'SiteLangWC\\Migrations', 'render_pending_notice' ) );
			return;
		}
		SiteLangWC\Plugin::instance()->init();
	}
);

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SITELANG_FILE, true );
		}
	}
);
