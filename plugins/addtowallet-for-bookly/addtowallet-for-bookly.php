<?php
/**
 * Plugin Name:       AddToWallet for Bookly
 * Plugin URI:        https://addtowallet.co/connectors/bookly
 * Description:       Adds "Add to Apple Wallet" and "Add to Google Wallet" buttons to Bookly's booking confirmation step, backed by a wallet pass created server-side.
 * Version:           2.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            AddToWallet
 * Author URI:        https://addtowallet.co
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       addtowallet-for-bookly
 * Requires Plugins:  bookly-responsive-appointment-booking-tool
 *
 * The API key is stored in WordPress options and never reaches the browser. The
 * front-end sends only Bookly's own order token, which Bookly hands to the person who just
 * booked; the booking is then read server-side from Bookly's tables, so pass contents
 * cannot be forged and passes cannot be minted for other people's bookings.
 *
 * Everything this plugin defines is prefixed ATW_Bookly_ / atw_bookly_ / atw-bookly-, so
 * it loads side by side with the 1.x "AddToWallet for Bookly" zip (Bookly_ATW_,
 * bookly_atw_) and with the other AddToWallet connectors.
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ATW_BOOKLY_VERSION', '2.0.0');
define('ATW_BOOKLY_FILE', __FILE__);
define('ATW_BOOKLY_DIR', plugin_dir_path(__FILE__));
define('ATW_BOOKLY_URL', plugin_dir_url(__FILE__));

/**
 * Fixed, not a setting. Pointing an install at another host would send the account's
 * API key somewhere it does not belong, and there is no legitimate reason to change it.
 * Defined with a guard so a test harness can still override it.
 */
if (!defined('ATW_BOOKLY_API_BASE')) {
    define('ATW_BOOKLY_API_BASE', 'https://app.addtowallet.co');
}

require_once ATW_BOOKLY_DIR . 'includes/interface-provider.php';
require_once ATW_BOOKLY_DIR . 'includes/providers/class-provider-bookly.php';
require_once ATW_BOOKLY_DIR . 'includes/class-providers.php';
require_once ATW_BOOKLY_DIR . 'includes/class-template.php';
require_once ATW_BOOKLY_DIR . 'includes/class-settings.php';
require_once ATW_BOOKLY_DIR . 'includes/class-legacy.php';
require_once ATW_BOOKLY_DIR . 'includes/class-admin.php';
require_once ATW_BOOKLY_DIR . 'includes/class-passes-list.php';
require_once ATW_BOOKLY_DIR . 'includes/class-pass-builder.php';
require_once ATW_BOOKLY_DIR . 'includes/class-api-client.php';
require_once ATW_BOOKLY_DIR . 'includes/class-pass-store.php';
require_once ATW_BOOKLY_DIR . 'includes/class-rest.php';
require_once ATW_BOOKLY_DIR . 'includes/class-support.php';
require_once ATW_BOOKLY_DIR . 'includes/class-assets.php';
require_once ATW_BOOKLY_DIR . 'includes/class-status-listener.php';

/** True when at least one supported booking plugin is active. */
function atw_bookly_has_provider() {
    return (bool) ATW_Bookly_Providers::available();
}

function atw_bookly_bootstrap() {
    ATW_Bookly_Legacy::init();
    ATW_Bookly_Settings::init();
    ATW_Bookly_Rest::init();
    ATW_Bookly_Support::init();
    ATW_Bookly_Assets::init();
    ATW_Bookly_Status_Listener::init();
}
add_action('plugins_loaded', 'atw_bookly_bootstrap');

register_activation_hook(__FILE__, function () {
    ATW_Bookly_Settings::on_activate();
    ATW_Bookly_Status_Listener::on_activate();
});

register_deactivation_hook(__FILE__, function () {
    ATW_Bookly_Status_Listener::on_deactivate();
});
