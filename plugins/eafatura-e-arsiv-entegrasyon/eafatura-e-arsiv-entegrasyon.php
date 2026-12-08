<?php

/**
 * Plugin Name: Eafatura Kargo & E-Arşiv ve E-Fatura Entegrasyonu
 * Plugin URI:  https://www.eafatura.com/
 * Description: Eafatura.com müşterileri için WooCommerce e-Arşiv Fatura, TY E-Faturam ve Kargo Barkod entegrasyonu.
 * Version:     2.1.8.2
 * Author:      Mersev Bilişim Yazılım Ltd. Şti.
 * Author URI:  https://www.mersev.com.tr/
 * License:     GPL v2 or later
 * Text Domain: eafatura-e-arsiv-entegrasyon
 * Requires at least: 6.0
 * Tested up to: 7.1
 * Requires PHP: 8.0
 */

if (!defined('ABSPATH')) exit;

define('EAEE_FILE', __FILE__);
define('EAEE_PATH', plugin_dir_path(__FILE__));
define('EAEE_URL',  plugin_dir_url(__FILE__));
define('EAEE_VER',  '2.1.8.2');

require_once EAEE_PATH . 'includes/helpers.php';

/**
 * ------------------------------------------------------------
 * Aktivasyonda tek seferlik onboarding
 * ------------------------------------------------------------
 */
register_activation_hook(__FILE__, function () {

    eaee_create_logs_table();

    if (! get_option('eaee_plugin_version')) {
        add_option('eaee_do_onboarding_redirect', 1);
    }

    if (get_option('eaee_enable_shipped_status', null) === null) {
        add_option('eaee_enable_shipped_status', 1);
    }
    if (get_option('eaee_auto_packed_active', null) === null) {
        add_option('eaee_auto_packed_active', 0);
    }

    update_option('eaee_plugin_version', EAEE_VER);
});

/**
 * ------------------------------------------------------------
 * Admin menü yüklendikten sonra tek seferlik yönlendirme
 * ------------------------------------------------------------
 */
add_action('admin_init', function () {
    if (! current_user_can('manage_options')) {
        return;
    }
    if (get_option('eaee_do_onboarding_redirect')) {
        delete_option('eaee_do_onboarding_redirect');
        wp_safe_redirect(admin_url('admin.php?page=eafatura-onboarding'));
        exit;
    }
}, 0);

/**
 * ------------------------------------------------------------
 * Autoload
 * ------------------------------------------------------------
 */
spl_autoload_register(function ($class) {
    $prefix = 'EAEE\\';
    if (strpos($class, $prefix) !== 0) return;
    $rel = substr($class, strlen($prefix));
    $file = EAEE_PATH . 'includes/' . str_replace('\\', '/', $rel) . '.php';
    if (is_readable($file)) require_once $file;
});


/**
 * ------------------------------------------------------------
 * (Plugins Loader)
 * ------------------------------------------------------------
 */
add_action('plugins_loaded', function () {

    // 1. Admin Menü
    if (class_exists('\\EAEE\\Admin\\Menu')) {
        \EAEE\Admin\Menu::init();
    }

    // 2. Sipariş Durumu (ShippingStatus)
    if (class_exists('\\EAEE\\Woo\\ShippingStatus') && get_option('eaee_enable_shipped_status', 0)) {
        \EAEE\Woo\ShippingStatus::init();
    }

    // ---------------------------------------------------------
    // 3. E-Posta Sınıfı
    // ---------------------------------------------------------
    add_filter('woocommerce_email_classes', function ($emails) {
        if (class_exists('\\EAEE\\Woo\\Email\\ShippingSent') && get_option('eaee_enable_shipped_email', 0)) {
            $emails['wc_ea_shipped'] = new \EAEE\Woo\Email\ShippingSent();
        }
        return $emails;
    });
    if (get_option('eaee_enable_shipped_email', 0)) {
        add_filter('woocommerce_email_actions', function ($actions) {
            $actions[] = 'woocommerce_order_status_ea-shipped';
            return $actions;
        });
    }

    add_filter('woocommerce_locate_template', function ($template, $template_name, $template_path) {
        $plugin_templates = [
            'emails/customer-shipped-order.php' => EAEE_PATH . 'templates/emails/customer-shipped-order.php',
            'emails/plain/customer-shipped-order.php' => EAEE_PATH . 'templates/emails/plain/customer-shipped-order.php',
        ];

        if (isset($plugin_templates[$template_name]) && file_exists($plugin_templates[$template_name])) {
            return $plugin_templates[$template_name];
        }

        return $template;
    }, 20, 3);
    // ---------------------------------------------------------

    // 4. Sipariş Listesi ve Bulk Actions
    if (class_exists('\\EAEE\\Admin\\OrdersList')) {
        \EAEE\Admin\OrdersList::register();
    }
    if (class_exists('\\EAEE\\Admin\\BulkBarcode')) {
        \EAEE\Admin\BulkBarcode::register();
    }

    // Ödeme sayfasında Fatura Tipi (ayarlardan açılır, varsayılan kapalı)
    if (class_exists('\\EAEE\\Woo\\InvoiceTypeFields')) {
        \EAEE\Woo\InvoiceTypeFields::init();
    }

    // 5. Shortcode
    if (class_exists('\\EAEE\\Frontend\\TrackingShortcode')) {
        \EAEE\Frontend\TrackingShortcode::register();
    }

    if (class_exists('\\EAEE\\Frontend\\AccountOrdersColumn')) {
        \EAEE\Frontend\AccountOrdersColumn::register();
    }


    // 6. App Boot
    if (class_exists('\\EAEE\\App') && method_exists('\\EAEE\\App', 'boot')) {
        \EAEE\App::boot();
    }

    require_once EAEE_PATH . 'includes/helpers.php';
}, 0);


/**
 * ------------------------------------------------------------
 * Migration / Update / Deactivation
 * ------------------------------------------------------------
 */
add_action('plugins_loaded', 'eaee_maybe_run_upgrade', 1);

function eaee_maybe_run_upgrade()
{
    $stored_version = get_option('eaee_plugin_version');
    if (!$stored_version) {
        eaee_install_logs_table();
        update_option('eaee_plugin_version', EAEE_VER);
        return;
    }
    if (version_compare($stored_version, EAEE_VER, '<')) {
        eaee_run_migration_once_per_version(EAEE_VER);
        update_option('eaee_plugin_version', EAEE_VER);
        add_option('eaee_after_update_notice', 1);
    }
}

function eaee_run_migration_once_per_version($version)
{
    $flag_key = 'eaee_cleanup_done_' . $version;
    if (get_option($flag_key)) return;

    eaee_install_logs_table();

    eaee_delete_legacy_shipping_credentials();

    $cached_customer = get_transient('eaee_customer_data_cache');
    if (is_array($cached_customer) && !empty($cached_customer['term_sign_url'])) {
        delete_transient('eaee_customer_data_cache');
    }

    add_option($flag_key, 1);
}

register_deactivation_hook(__FILE__, 'eaee_on_plugin_deactivate');

function eaee_on_plugin_deactivate()
{
    wp_clear_scheduled_hook('eaee_product_trends_refresh');
    wp_clear_scheduled_hook('eaee_product_trends_refresh_now');
    delete_option('eaee_product_trends');
    delete_transient('eaee_product_trends_backoff');

    delete_option('eaee_license_id');
    delete_transient('eaee_customer_data_cache');
    delete_site_transient('eaee_customer_data_cache');
    delete_option('_transient_eaee_customer_data_cache');
    delete_option('_site_transient_eaee_customer_data_cache');
}

add_action('admin_notices', function () {
    if (! current_user_can('manage_options')) return;
    if (! get_option('eaee_after_update_notice')) return;

    echo '<div class="notice notice-success is-dismissible"><p>Eafatura eklentisi güncellendi.</p></div>';
    delete_option('eaee_after_update_notice');
});

add_filter('plugin_row_meta', function ($links, $file) {

    if ($file !== plugin_basename(__FILE__)) {
        return $links;
    }

    $links[] = '<a href="https://www.eafatura.com/panel" target="_blank" rel="noopener">'
        . esc_html__('Eafatura.com Panel', 'eafatura-e-arsiv-entegrasyon') . '</a>';

    $links[] = '<a href="https://www.youtube.com/@mersevbilisim" target="_blank" rel="noopener">🎥 '
        . esc_html__('YouTube', 'eafatura-e-arsiv-entegrasyon') . '</a>';

    $links[] = '<a href="https://wa.me/efatura" target="_blank" rel="noopener">💬 '
        . esc_html__('WhatsApp Destek', 'eafatura-e-arsiv-entegrasyon') . '</a>';

    return $links;
}, 10, 2);
