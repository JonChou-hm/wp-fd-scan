<?php
/**
 * Plugin Name:          Ad-Efficiency
 * Description:          Adds your Google Tag Manager container with Google consent mode v2 defaults, GA4 ecommerce events on WooCommerce stores and, if you turn it on, lead capture from your contact forms, ready for Ad-Efficiency tracking audits, GTM proposals and Google Ads lead conversions, and, if you turn them on, the product content and landing pages you approve.
 * Version:              1.4.2
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Author:               Serann LLC
 * Author URI:           https://ad-efficiency.com/
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          ad-efficiency
 * WC requires at least: 9.0
 * WC tested up to:      11.2
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

define( 'AEFF_VERSION', '1.4.2' );
define( 'AEFF_FILE', __FILE__ );
define( 'AEFF_DIR', plugin_dir_path( __FILE__ ) );

require_once AEFF_DIR . 'includes/class-aeff-guard.php';
require_once AEFF_DIR . 'includes/class-aeff-claims.php';
require_once AEFF_DIR . 'includes/class-aeff-settings.php';
require_once AEFF_DIR . 'includes/class-aeff-consent.php';
require_once AEFF_DIR . 'includes/class-aeff-context.php';
require_once AEFF_DIR . 'includes/class-aeff-tag.php';
require_once AEFF_DIR . 'includes/class-aeff-admin.php';
require_once AEFF_DIR . 'includes/class-aeff-click-ids.php';
require_once AEFF_DIR . 'includes/class-aeff-leads.php';
require_once AEFF_DIR . 'includes/class-aeff-lead-capture.php';
require_once AEFF_DIR . 'includes/class-aeff-rest.php';
require_once AEFF_DIR . 'includes/class-aeff-content.php';
require_once AEFF_DIR . 'includes/class-aeff-blocks.php';
require_once AEFF_DIR . 'includes/class-aeff-pages.php';
require_once AEFF_DIR . 'includes/class-aeff-page-tests.php';
require_once AEFF_DIR . 'includes/class-aeff-credential.php';
require_once AEFF_DIR . 'includes/class-aeff-service.php';
require_once AEFF_DIR . 'includes/class-aeff-connection.php';
require_once AEFF_DIR . 'includes/class-aeff-privacy.php';
require_once AEFF_DIR . 'includes/class-aeff-plugin.php';

// Before any other plugin's code can ask who the current user is: the
// application passwords earlier versions connected with are refused, and
// the site key Ad-Efficiency connects with works only for this plugin's
// REST routes.
AEFF_Credential::hook();
AEFF_Service::hook();
AEFF_Connection::hook();

register_activation_hook( __FILE__, array( 'AEFF_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, AEFF_Guard::wrap( array( 'AEFF_Claims', 'deactivate' ), 'deactivate' ) );
register_deactivation_hook( __FILE__, AEFF_Guard::wrap( array( 'AEFF_Credential', 'on_deactivate' ), 'revoke_pinned_passwords' ) );
register_deactivation_hook( __FILE__, AEFF_Guard::wrap( array( 'AEFF_Plugin', 'deactivate_service' ), 'deactivate_service' ) );

add_action( 'before_woocommerce_init', array( 'AEFF_Plugin', 'declare_wc_compatibility' ) );
add_action( 'plugins_loaded', array( 'AEFF_Plugin', 'init' ) );
