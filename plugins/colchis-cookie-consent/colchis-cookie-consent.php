<?php
/**
 * Plugin Name:       Colchis Cookie Consent
 * Description:       Cookie consent banner with automatic tracker blocking. Works on its own; connect it to a free Colchis account for a dashboard, cookie scan, colours and a consent log.
 * Version:           0.9.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            ColchisLab
 * Author URI:        https://colchislab.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       colchis-cookie-consent
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'COLCHIS_CC_VERSION', '0.9.2' );
define( 'COLCHIS_CC_OPTION', 'colchis_cc_settings' );
define( 'COLCHIS_CC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'COLCHIS_CC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

// Addresses of the optional Colchis service. They are used only after the site owner has connected the
// site on the settings page. They must never change (see section 3 of the project plan).
// Advanced users can override them in wp-config.php.
//
// The banner's core script, the one that blocks trackers, is always this plugin's own file: it is never
// loaded from anywhere else, connected or not. Only the interface file below (texts, styles and dialogs,
// which loads in the background after the core) comes from the service on a connected site.
// The number in its name is the agreement between the two files and changes only when it breaks.
if ( ! defined( 'COLCHIS_CC_UI_URL' ) ) {
	define( 'COLCHIS_CC_UI_URL', 'https://cdn.colchislab.com/cookie-banner-ui-1.js' );
}
if ( ! defined( 'COLCHIS_CC_API_URL' ) ) {
	define( 'COLCHIS_CC_API_URL', 'https://api.colchislab.com' );
}
// The owner's dashboard. The Connect button sends the owner there (only when pressed); once the site is
// connected it is also the target of the links on the settings page.
if ( ! defined( 'COLCHIS_CC_APP_URL' ) ) {
	define( 'COLCHIS_CC_APP_URL', 'https://app.colchislab.com/' );
}

require_once __DIR__ . '/includes/class-colchis-cc-settings.php';
require_once __DIR__ . '/includes/class-colchis-cc-assets.php';
require_once __DIR__ . '/includes/class-colchis-cc-upgrade.php';
require_once __DIR__ . '/includes/class-colchis-cc-frontend.php';
require_once __DIR__ . '/includes/class-colchis-cc-blocker.php';
require_once __DIR__ . '/includes/class-colchis-cc-consent-cookie.php';
require_once __DIR__ . '/includes/class-colchis-cc-config.php';
require_once __DIR__ . '/includes/class-colchis-cc-connect.php';

if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-colchis-cc-admin.php';
	new Colchis_CC_Admin();
}

// Translations come from translate.wordpress.org and are loaded by WordPress itself;
// the plugin ships only the /languages/*.pot template. load_plugin_textdomain() has
// been unnecessary for WordPress.org-hosted plugins since WordPress 4.6.

add_action( 'plugins_loaded', array( 'Colchis_CC_Upgrade', 'maybe_run' ), 5 );
add_action( Colchis_CC_Assets::LEGACY_CLEANUP, array( 'Colchis_CC_Assets', 'cleanup_legacy' ) );

new Colchis_CC_Frontend();
new Colchis_CC_Blocker();
new Colchis_CC_Consent_Cookie();
new Colchis_CC_Connect();
new Colchis_CC_Config();

register_activation_hook( __FILE__, array( 'Colchis_CC_Upgrade', 'maybe_run' ) );
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( Colchis_CC_Consent_Cookie::CRON_HOOK );
		wp_clear_scheduled_hook( Colchis_CC_Connect::CRON_POLL );
		wp_clear_scheduled_hook( Colchis_CC_Config::CRON_HOOK );
	}
);
