<?php
/**
 * Plugin Name:       Cookie Consent Hub
 * Plugin URI:        https://cookieconsenthub.com/documentation
 * Description:       GDPR/CCPA cookie consent banner powered by CookieConsentHub. Server-side script blocking, cache-compatible, and fully managed from your dashboard.
 * Version:           1.0.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            CookieConsentHub
 * Author URI:        https://cookieconsenthub.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cookie-consent-hub
 * Domain Path:       /languages
 *
 * @package Cookie_Consent_Hub
 */

defined( 'ABSPATH' ) || exit;

define( 'CCHUB_VERSION', '1.0.2' );

/**
 * Option-schema version. Bumped when stored options are renamed or their
 * accepted values change, so CCHub_Loader::maybe_upgrade() can migrate.
 *
 * 1 — original `cch_*` option names, region vocabulary included "all".
 * 2 — `cchub_*` option names, "all" coerced to "global".
 * 3 — onboarding and subscription-state options added.
 * 4 — subscription period end stored, so the screen can show renewal/trial dates.
 */
define( 'CCHUB_DB_VERSION', 4 );

define( 'CCHUB_PLUGIN_FILE', __FILE__ );
define( 'CCHUB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CCHUB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
/**
 * Where the plugin talks to CookieConsentHub.
 *
 * Guarded rather than defined outright so a staging site can point the plugin
 * at a non-production environment from wp-config.php:
 *
 *     define( 'CCHUB_SITE_URL', 'https://dev.cookieconsenthub.com' );
 *
 * The three URLs below are all derived from it, so overriding one host is
 * enough — there is no way to end up half-pointed at two environments.
 */
defined( 'CCHUB_SITE_URL' ) || define( 'CCHUB_SITE_URL', 'https://cookieconsenthub.com' );

defined( 'CCHUB_API_BASE' ) || define( 'CCHUB_API_BASE', CCHUB_SITE_URL . '/api/wp' );
defined( 'CCHUB_DASHBOARD_URL' ) || define( 'CCHUB_DASHBOARD_URL', CCHUB_SITE_URL . '/dashboard' );

/** Where API keys are generated: dashboard → your site → Integrations. */
defined( 'CCHUB_API_KEYS_URL' ) || define( 'CCHUB_API_KEYS_URL', CCHUB_SITE_URL . '/dashboard/sites' );

require_once CCHUB_PLUGIN_DIR . 'includes/class-cchub-loader.php';

register_activation_hook( __FILE__, array( 'CCHub_Loader', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CCHub_Loader', 'deactivate' ) );

CCHub_Loader::init();
