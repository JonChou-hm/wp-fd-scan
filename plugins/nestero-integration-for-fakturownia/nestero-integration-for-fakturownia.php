<?php
/**
 * Plugin Name: Nestero Integration for Fakturownia
 * Plugin URI:  https://nestero.pl/wtyczka-fakturownia-woocommerce/
 * Description: Automatic VAT invoices in Fakturownia.pl for WooCommerce orders.
 * Version:     0.9.4
 * Requires at least: 6.9
 * Requires PHP: 8.1
 * WC requires at least: 8.9
 * WC tested up to: 11.0
 * Author:      Nestero
 * Author URI:  https://nestero.pl/
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: nestero-integration-for-fakturownia
 * Domain Path: /languages
 * Requires Plugins: woocommerce
 *
 * @package Nestero\Fakturownia
 */

declare(strict_types=1);

namespace Nestero\Fakturownia;

if (!defined('ABSPATH')) {
    exit;
}

define('NESTERO_FAKT_VERSION', '0.9.4');
define('NESTERO_FAKT_DB_VERSION', '1.0.4');
define('NESTERO_FAKT_PLUGIN_FILE', __FILE__);
define('NESTERO_FAKT_PLUGIN_DIR', __DIR__);
define('NESTERO_FAKT_PLUGIN_URL', plugin_dir_url(__FILE__));
define('NESTERO_FAKT_TEXTDOMAIN', 'nestero-integration-for-fakturownia');

if (is_readable(NESTERO_FAKT_PLUGIN_DIR . '/vendor/autoload.php')) {
    require_once NESTERO_FAKT_PLUGIN_DIR . '/vendor/autoload.php';
} else {
    require_once NESTERO_FAKT_PLUGIN_DIR . '/src/autoload.php';
}

// HPOS i checkout blokowy: bez tej deklaracji WooCommerce oznacza wtyczkę jako
// niezgodną i ostrzega przy włączaniu funkcji, mimo że kod ich używa.
add_action(
    'before_woocommerce_init',
    static function (): void {
        if (!class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
            return;
        }

        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            NESTERO_FAKT_PLUGIN_FILE,
            true
        );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'cart_checkout_blocks',
            NESTERO_FAKT_PLUGIN_FILE,
            true
        );
    }
);

register_activation_hook(NESTERO_FAKT_PLUGIN_FILE, [Core\Activator::class, 'activate']);
register_deactivation_hook(NESTERO_FAKT_PLUGIN_FILE, [Core\Deactivator::class, 'deactivate']);

add_action(
    'plugins_loaded',
    static function (): void {
        if (!class_exists(\WooCommerce::class)) {
            add_action(
                'admin_notices',
                static function (): void {
                    echo '<div class="error"><p>';
                    esc_html_e(
                        'Nestero Integration for Fakturownia requires WooCommerce to be active.',
                        'nestero-integration-for-fakturownia'
                    );
                    echo '</p></div>';
                }
            );

            return;
        }

        (new Plugin())->run();
    },
    20
);
