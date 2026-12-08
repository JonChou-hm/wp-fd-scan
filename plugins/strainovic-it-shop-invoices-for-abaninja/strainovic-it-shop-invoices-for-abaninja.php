<?php
/**
 * Plugin Name:       Strainovic IT Shop Invoices for AbaNinja
 * Plugin URI:        https://www.strainovic-it.ch/abaninja-shop-connector/
 * Description:       Transfers WooCommerce orders to AbaNinja as an address and an invoice, one order at a time via the order action.
 * Version:           0.3.3
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            Strainovic IT
 * Author URI:        https://www.strainovic-it.ch/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       strainovic-it-shop-invoices-for-abaninja
 * Domain Path:       /languages
 * WC requires at least: 8.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

spl_autoload_register(static function (string $klasse): void {
    $praefix = 'StrainovicIT\\AbaNinjaShop\\';
    if (str_starts_with($klasse, $praefix)) {
        $datei = __DIR__ . '/src/' . str_replace('\\', '/', substr($klasse, strlen($praefix))) . '.php';
        if (is_file($datei)) {
            require_once $datei;
        }
    }
});

add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

add_action('plugins_loaded', [StrainovicIT\AbaNinjaShop\Plugin::class, 'starten']);
