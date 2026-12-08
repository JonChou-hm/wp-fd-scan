<?php
/**
 * Azan wholesale Reseller
 *
 * Plugin Name: Azan Wholesale Reseller
 * Description: A WooCommerce dropshipping plugin that syncs stock from a parent website and sends orders automatically.
 * Version:     1.1.0
 * Author:      Azan Wholesale
 * Author URI:  https://azanwholesale.com/
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: azan-wholesale-reseller
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 */

// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

// Include config and initialize global variables FIRST
require_once plugin_dir_path(__FILE__) . 'config/config.php';

// Include the supplier columns functionality
include_once(plugin_dir_path(__FILE__) . 'includes/awsds-supplier-columns.php');
// Include Order Place functionality
include_once(plugin_dir_path(__FILE__) . 'includes/awsds-order-place.php');
// Include Stock status check from API functionality
include_once(plugin_dir_path(__FILE__) . 'includes/awsds-stock-status-check.php');
// Include the resend order functionality
require_once plugin_dir_path(__FILE__) . 'includes/awsds-resend-order.php';
// Include the API endpoint for product updates
require_once plugin_dir_path(__FILE__) . 'includes/awsds-rest-api.php';

// Check if WooCommerce is active & show an error if not 
if (!in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {
    // Deactivate the plugin immediately if WooCommerce is not active
    if (function_exists('deactivate_plugins')) {
        deactivate_plugins(plugin_basename(__FILE__));
    } else {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        deactivate_plugins(plugin_basename(__FILE__));
    }
    // Determine if WooCommerce is installed
    $wc_plugin_file = WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';
    if (file_exists($wc_plugin_file)) {
        $wc_url = wp_nonce_url(
            admin_url('plugins.php?action=activate&plugin=woocommerce/woocommerce.php'),
            'activate-plugin_woocommerce/woocommerce.php'
        );
        $wc_btn = '<a href="' . esc_url($wc_url) . '" class="button button-primary">Activate WooCommerce</a>';
    } else {
        $wc_url = wp_nonce_url(
            admin_url('update.php?action=install-plugin&plugin=woocommerce'),
            'install-plugin_woocommerce'
        );
        $wc_btn = '<a href="' . esc_url($wc_url) . '" class="button button-primary">Install WooCommerce</a>';
    }
    wp_die(
        "<h2>Azan Wholesale Reseller <span style='color:#d63638;'>🚫</span></h2>\n" .
        "<p style='font-size:16px;'>WooCommerce is required for this plugin to work.<br><br>" .
        "<strong>Please install and activate WooCommerce, then try again.</strong></p>" .
        '<div style="margin-top:20px;">' . wp_kses_post($wc_btn) . '</div>',
        'Plugin dependency check'
    );
    return;
}

// Declare a global variable to hold the notice message
global $awsds_plugin_notice;

/**
 * Enqueue admin styles and scripts
 */
function awsds_enqueue_admin_styles() {
    // Only load on our plugin pages or product edit pages
    $is_awsds_page = false;

    if (function_exists('get_current_screen')) {
        $screen = get_current_screen();
        if ($screen && (strpos($screen->base, 'awsds') !== false || $screen->base === 'edit' && isset($_GET['post_type']) && $_GET['post_type'] === 'product')) {
            $is_awsds_page = true;
        }
    }

    if (!isset($_GET['page']) && !$is_awsds_page) {
        return;
    }

    if (isset($_GET['page']) && strpos($_GET['page'], 'awsds') === false) {
        return;
    }

    // Enqueue SweetAlert2 library for popups
    wp_enqueue_style('sweetalert2', plugins_url('assets/lib/sweetalert2/sweetalert2.min.css', __FILE__), array(), '11.0.19');
    wp_enqueue_script('sweetalert2', plugins_url('assets/lib/sweetalert2/sweetalert2.all.min.js', __FILE__), array(), '11.0.19', true);

    $admin_js_ver = file_exists(plugin_dir_path(__FILE__) . 'assets/admin.js')
        ? filemtime(plugin_dir_path(__FILE__) . 'assets/admin.js')
        : '1.1.0';
    wp_enqueue_style('awsds-admin', plugins_url('assets/admin.css', __FILE__), array(), '1.1.0');
    wp_enqueue_script('awsds-admin', plugins_url('assets/admin.js', __FILE__), array('jquery', 'sweetalert2'), $admin_js_ver, true);

    wp_localize_script('awsds-admin', 'awsdsConfig', array(
        'url' => esc_url(admin_url('admin-ajax.php')),
        'nonce' => esc_attr(wp_create_nonce('awsds_generate_api_token_and_app_id_key')),
        'updateStockNonce' => esc_attr(wp_create_nonce('awsds_update_stock_bulk'))
    ));
}
add_action('admin_enqueue_scripts', 'awsds_enqueue_admin_styles');

/**
 * Enqueue frontend styles and scripts
 */
function awsds_enqueue_frontend_styles() {
    wp_enqueue_style('awsds-frontend', plugins_url('assets/frontend.css', __FILE__), array(), '1.1.0');
    wp_enqueue_script('awsds-frontend', plugins_url('assets/frontend.js', __FILE__), array(), '1.1.0', true);
}
add_action('wp_enqueue_scripts', 'awsds_enqueue_frontend_styles');

/**
 * Add custom menu and submenus
 */
function awsds_add_theme_page()
{
    // Main menu (redirects to first submenu page)
    add_menu_page(
        __('Azan Whole Sales', 'azan-wholesale-reseller'),
        __('Azan Whole Sales', 'azan-wholesale-reseller'),
        'manage_options',
        'awsds-api-configuration',
        'awsds_api_configuration_page',
        'dashicons-cart',
        56
    );

    // First submenu (API Configuration)
    add_submenu_page(
        'awsds-api-configuration',
        __('API Configuration', 'azan-wholesale-reseller'),
        __('API Configuration', 'azan-wholesale-reseller'),
        'manage_options',
        'awsds-api-configuration',
        'awsds_api_configuration_page'
    );

    // Second submenu (Import Products)
    add_submenu_page(
        'awsds-api-configuration',
        __('Import Products', 'azan-wholesale-reseller'),
        __('Import Products', 'azan-wholesale-reseller'),
        'manage_options',
        'awsds-import-product',
        'awsds_import_product_page'
    );

    // Add new submenu for Imported Products
    add_submenu_page(
        'awsds-api-configuration',
        __('Imported Products', 'azan-wholesale-reseller'),
        __('Imported Products', 'azan-wholesale-reseller'),
        'manage_options',
        'awsds-imported-products',
        'awsds_imported_products_page'
    );

    // Add Debug Manage 
    add_submenu_page(
        'awsds-api-configuration',
        __('Debug Log', 'azan-wholesale-reseller'),
        __('Debug Log', 'azan-wholesale-reseller'),
        'manage_options',
        'awsds-debug-log',
        'awsds_debug_log_page'
    );

    // Add Order log 
    add_submenu_page(
        'awsds-api-configuration',
        __('Order Log', 'azan-wholesale-reseller'),
        __('Order Log', 'azan-wholesale-reseller'),
        'manage_options',
        'awsds-order-log',
        'awsds_order_log_page'
    );
}
add_action('admin_menu', 'awsds_add_theme_page');

/**
 * Enqueue admin styles and scripts
 */
function awsds_admin_enqueue_scripts()
{
    $css_ver = file_exists(plugin_dir_path(__FILE__) . 'css/awsds-admin-style.css')
        ? filemtime(plugin_dir_path(__FILE__) . 'css/awsds-admin-style.css')
        : '1.2.0';
    $js_ver = file_exists(plugin_dir_path(__FILE__) . 'js/awsds-admin-script.js')
        ? filemtime(plugin_dir_path(__FILE__) . 'js/awsds-admin-script.js')
        : '1.2.0';

    // Enqueue CSS
    wp_enqueue_style(
        'awsds-admin-style',
        plugins_url('css/awsds-admin-style.css', __FILE__),
        array(),
        $css_ver
    );

    $script_deps = array('jquery');

    // Enqueue SelectWoo and select2 style for searchable dropdowns on Import Products page
    if (isset($_GET['page']) && in_array($_GET['page'], array('awsds-import-product', 'awsds_import_product_page'))) {
        $wc_url = function_exists('WC') ? WC()->plugin_url() : plugins_url('woocommerce');
        if (!wp_script_is('selectWoo', 'registered')) {
            wp_register_script('selectWoo', $wc_url . '/assets/js/selectWoo/selectWoo.full.min.js', array('jquery'), '1.0.6', true);
        }
        if (!wp_style_is('select2', 'registered')) {
            wp_register_style('select2', $wc_url . '/assets/css/select2.css', array(), '1.0.6');
        }
        wp_enqueue_script('selectWoo');
        wp_enqueue_style('select2');
        $script_deps[] = 'selectWoo';
    }

    // Enqueue JavaScript
    wp_enqueue_script(
        'awsds-admin-script',
        plugins_url('js/awsds-admin-script.js', __FILE__),
        $script_deps,
        $js_ver,
        true
    );

    // Localize for token generation
    wp_localize_script('awsds-token-generation-and-app-id-key', 'awsds_ajax', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('awsds_generate_api_token_and_app_id_key')
    ]);

    // Localize script to pass data to JavaScript
    $resend_js_ver = file_exists(plugin_dir_path(__FILE__) . 'js/awsds-resend-order.js')
        ? filemtime(plugin_dir_path(__FILE__) . 'js/awsds-resend-order.js')
        : '1.2.0';
    wp_enqueue_script('awsds-resend-order', plugin_dir_url(__FILE__) . 'js/awsds-resend-order.js', ['jquery'], $resend_js_ver, true);

    // Pass data to the script
    wp_localize_script('awsds-resend-order', 'awsds_ajax', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('resend_order_nonce')
    ]);
    // SweetAlert2 removed - external CDN resources not allowed by WordPress.org
}
add_action('admin_enqueue_scripts', 'awsds_admin_enqueue_scripts');

// AJAX handler to update stock from supplier API (bulk/single)
add_action('wp_ajax_awsds_update_stock_bulk', 'awsds_update_stock_bulk_handler');

function awsds_update_stock_bulk_handler()
{
    check_ajax_referer('awsds_update_stock_bulk', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => __('Permission denied.', 'azan-wholesale-reseller')));
        return;
    }

    $products = isset($_POST['products']) && is_array($_POST['products']) ? $_POST['products'] : array();
    if (empty($products)) {
        wp_send_json_error(array('message' => __('No products selected.', 'azan-wholesale-reseller')));
        return;
    }

    require_once dirname(__FILE__) . "/config/config.php";
    global $awsds_base_url;

    $results = array();
    $app_id = get_option('awsds-app-id');
    $secret_key = get_option('awsds-secret-key');

    if (empty($app_id) || empty($secret_key)) {
        wp_send_json_error(array('message' => __('API credentials not configured.', 'azan-wholesale-reseller')));
        return;
    }

    global $wpdb;
    $log_table = $wpdb->prefix . 'awsds_logs';
    $debug_enabled = get_option('awsds-debug-manage') == 1;

    foreach ($products as $item) {
        $product_id = isset($item['product_id']) ? absint($item['product_id']) : 0;
        $supplier_product_id = isset($item['supplier_product_id']) ? sanitize_text_field($item['supplier_product_id']) : '';

        if (!$product_id) {
            $results[] = array(
                'product_id' => $product_id,
                'success' => false,
                'message' => __('Missing product ID.', 'azan-wholesale-reseller')
            );
            if ($debug_enabled) {
                $wpdb->insert(
                    $log_table,
                    array(
                        'url' => admin_url('admin-ajax.php?action=awsds_update_stock_bulk'),
                        'type' => 'error',
                        'message' => sprintf('Stock Update (Bulk) - Missing product ID.'),
                        'date' => current_time('mysql')
                    )
                );
            }
            continue;
        }

        $product = wc_get_product($product_id);
        if (!$product) {
            $results[] = array(
                'product_id' => $product_id,
                'success' => false,
                'message' => __('Product not found.', 'azan-wholesale-reseller')
            );
            if ($debug_enabled) {
                $wpdb->insert(
                    $log_table,
                    array(
                        'url' => admin_url('admin-ajax.php?action=awsds_update_stock_bulk'),
                        'type' => 'error',
                        'message' => sprintf('Stock Update (Bulk) - Product ID %d: WooCommerce product not found.', $product_id),
                        'date' => current_time('mysql')
                    )
                );
            }
            continue;
        }

        $sku = $product->get_sku();
        if (empty($sku)) {
            $results[] = array(
                'product_id' => $product_id,
                'success' => false,
                'message' => __('Product SKU is missing.', 'azan-wholesale-reseller')
            );
            if ($debug_enabled) {
                $wpdb->insert(
                    $log_table,
                    array(
                        'url' => admin_url('admin-ajax.php?action=awsds_update_stock_bulk'),
                        'type' => 'error',
                        'message' => sprintf('Stock Update (Bulk) - "%s" (Product ID %d): SKU is missing. Cannot update stock via API.', $product->get_name(), $product_id),
                        'date' => current_time('mysql')
                    )
                );
            }
            continue;
        }

        $api_url = add_query_arg(array('skus[]' => $sku), $awsds_base_url . '/api/en/productsbyskus/by-api');
        $response = wp_remote_get($api_url, array(
            'headers' => array(
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'App-ID' => $app_id,
                'Secret-Key' => $secret_key,
            ),
            'timeout' => 30,
            'httpversion' => '1.1',
            'blocking' => true,
            'decompress' => true
        ));

        if (is_wp_error($response)) {
            $err_msg = $response->get_error_message();
            $results[] = array(
                'product_id' => $product_id,
                'success' => false,
                'message' => $err_msg
            );
            if ($debug_enabled) {
                $wpdb->insert(
                    $log_table,
                    array(
                        'url' => esc_url_raw($api_url),
                        'type' => 'error',
                        'message' => sprintf('Stock Update (Bulk) - Product ID %d (Supplier PID %s): WP HTTP Error - %s', $product_id, $supplier_product_id, $err_msg),
                        'date' => current_time('mysql')
                    )
                );
            }
            continue;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        $data = json_decode($response_body, true);

        if (!is_array($data)) {
            $results[] = array(
                'product_id' => $product_id,
                'success' => false,
                'message' => __('Invalid API response.', 'azan-wholesale-reseller')
            );
            if ($debug_enabled) {
                $wpdb->insert(
                    $log_table,
                    array(
                        'url' => esc_url_raw($api_url),
                        'type' => 'error',
                        'message' => sprintf('Stock Update (Bulk) - Product ID %d (Supplier PID %s): Invalid API response (HTTP %d) - %s', $product_id, $supplier_product_id, $response_code, substr($response_body, 0, 500)),
                        'date' => current_time('mysql')
                    )
                );
            }
            continue;
        }

        $stock = null;
        $product_data = null;
        if (!empty($data['data']) && is_array($data['data'])) {
            foreach ($data['data'] as $p) {
                if (!is_array($p)) {
                    continue;
                }
                if (
                    (isset($p['sku']) && (string)$p['sku'] === (string)$sku) ||
                    (isset($p['product_sku']) && (string)$p['product_sku'] === (string)$sku)
                ) {
                    $product_data = $p;
                    break;
                }
            }
            if ($product_data === null && count($data['data']) === 1 && isset($data['data'][0]) && is_array($data['data'][0])) {
                $product_data = $data['data'][0];
            }
        } elseif (is_array($data)) {
            if (isset($data[0]) && is_array($data[0])) {
                foreach ($data as $p) {
                    if (!is_array($p)) {
                        continue;
                    }
                    if (
                        (isset($p['sku']) && (string)$p['sku'] === (string)$sku) ||
                        (isset($p['product_sku']) && (string)$p['product_sku'] === (string)$sku)
                    ) {
                        $product_data = $p;
                        break;
                    }
                }
                if ($product_data === null && count($data) === 1) {
                    $product_data = $data[0];
                }
            } else {
                if (
                    (isset($data['sku']) && (string)$data['sku'] === (string)$sku) ||
                    (isset($data['product_sku']) && (string)$data['product_sku'] === (string)$sku)
                ) {
                    $product_data = $data;
                } else {
                    $product_data = $data;
                }
            }
        }

        if ($product_data === null) {
            $results[] = array(
                'product_id' => $product_id,
                'success' => false,
                'message' => __('No matching product found in API response for this SKU.', 'azan-wholesale-reseller')
            );
            if ($debug_enabled) {
                $wpdb->insert(
                    $log_table,
                    array(
                        'url' => esc_url_raw($api_url),
                        'type' => 'error',
                        'message' => sprintf('Stock Update (Bulk) - Product ID %d (SKU %s): No matching product found in API response (HTTP %d) - %s', $product_id, $sku, $response_code, substr(wp_json_encode($data), 0, 1000)),
                        'date' => current_time('mysql')
                    )
                );
            }
            continue;
        }

        if (is_array($product_data)) {
            if (isset($product_data['stock'])) {
                $stock = intval($product_data['stock']);
            } elseif (isset($product_data['quantity'])) {
                $stock = intval($product_data['quantity']);
            } elseif (isset($product_data['available_quantity'])) {
                $stock = intval($product_data['available_quantity']);
            } elseif (isset($product_data['available_stock'])) {
                $stock = intval($product_data['available_stock']);
            }
        }

        if ($stock === null) {
            $results[] = array(
                'product_id' => $product_id,
                'success' => false,
                'message' => __('Stock not found in API response for matched product.', 'azan-wholesale-reseller')
            );
            if ($debug_enabled) {
                $wpdb->insert(
                    $log_table,
                    array(
                        'url' => esc_url_raw($api_url),
                        'type' => 'error',
                        'message' => sprintf('Stock Update (Bulk) - Product ID %d (SKU %s): Stock not found in matched product data (HTTP %d) - %s', $product_id, $sku, $response_code, substr(wp_json_encode($product_data), 0, 1000)),
                        'date' => current_time('mysql')
                    )
                );
            }
            continue;
        }

        $product = wc_get_product($product_id);
        if (!$product) {
            $results[] = array(
                'product_id' => $product_id,
                'success' => false,
                'message' => __('Product not found.', 'azan-wholesale-reseller')
            );
            if ($debug_enabled) {
                $wpdb->insert(
                    $log_table,
                    array(
                        'url' => esc_url_raw($api_url),
                        'type' => 'error',
                        'message' => sprintf('Stock Update (Bulk) - Product ID %d (SKU %s): WooCommerce product not found.', $product_id, $sku),
                        'date' => current_time('mysql')
                    )
                );
            }
            continue;
        }

        // If product is a variation, update variation directly
        if (method_exists($product, 'get_type') && $product->get_type() === 'variation') {
            $old_stock = $product->get_stock_quantity();
            if (method_exists($product, 'set_manage_stock')) {
                $product->set_manage_stock(true);
            }
            if (method_exists($product, 'set_stock_quantity')) {
                $product->set_stock_quantity($stock);
            }
            if (method_exists($product, 'set_stock_status')) {
                $product->set_stock_status($stock > 0 ? 'instock' : 'outofstock');
            }
            $product->save();
            update_post_meta($product_id, '_manage_stock', 'yes');
            update_post_meta($product_id, '_stock', $stock);
            update_post_meta($product_id, '_stock_status', $stock > 0 ? 'instock' : 'outofstock');
            if (function_exists('wc_delete_product_transients')) {
                $parent_id_var = method_exists($product, 'get_parent_id') ? $product->get_parent_id() : 0;
                if ($parent_id_var) {
                    wc_delete_product_transients($parent_id_var);
                }
                wc_delete_product_transients($product_id);
            }
            clean_post_cache($product_id);
            wp_cache_delete($product_id, 'posts');
            wp_cache_delete($product_id, 'post_meta');
            if ($debug_enabled) {
                $parent_id_var_log = method_exists($product, 'get_parent_id') ? $product->get_parent_id() : 0;
                $wpdb->insert(
                    $log_table,
                    array(
                        'url' => esc_url_raw($api_url),
                        'type' => 'info',
                        'message' => sprintf('Stock Update (Bulk) - Variation "%s" (Variation ID %d, Parent %d, SKU %s): Stock %s → %s (HTTP %d)', $product->get_name(), $product_id, $parent_id_var_log, $sku, $old_stock === null ? 'N/A' : $old_stock, $stock, $response_code),
                        'date' => current_time('mysql')
                    )
                );
            }
            $results[] = array(
                'product_id' => $product_id,
                'success' => true,
                'stock' => $stock,
                'message' => __('Stock updated (variation).', 'azan-wholesale-reseller')
            );
            continue;
        }

        $old_stock = $product->get_stock_quantity();
        if (method_exists($product, 'set_manage_stock')) {
            $product->set_manage_stock(true);
        }
        if (method_exists($product, 'set_stock_quantity')) {
            $product->set_stock_quantity($stock);
        }
        if (method_exists($product, 'set_stock_status')) {
            $product->set_stock_status($stock > 0 ? 'instock' : 'outofstock');
        }
        $product->save();

        // Fallback/update post meta directly for compatibility
        update_post_meta($product_id, '_manage_stock', 'yes');
        update_post_meta($product_id, '_stock', $stock);
        update_post_meta($product_id, '_stock_status', $stock > 0 ? 'instock' : 'outofstock');

        // Clear caches
        if (function_exists('wc_delete_product_transients')) {
            wc_delete_product_transients($product_id);
        }
        clean_post_cache($product_id);
        wp_cache_delete($product_id, 'posts');
        wp_cache_delete($product_id, 'post_meta');

        if ($debug_enabled) {
            $wpdb->insert(
                $log_table,
                array(
                    'url' => esc_url_raw($api_url),
                    'type' => 'info',
                    'message' => sprintf('Stock Update (Bulk) - "%s" (Product ID %d, SKU %s): Stock %s → %s (HTTP %d)', $product->get_name(), $product_id, $sku, $old_stock === null ? 'N/A' : $old_stock, $stock, $response_code),
                    'date' => current_time('mysql')
                )
            );
        }

        $results[] = array(
            'product_id' => $product_id,
            'success' => true,
            'stock' => $stock,
            'message' => __('Stock updated.', 'azan-wholesale-reseller')
        );
    }

    $updated_count = 0;
    $failed_count = 0;
    $first_error = '';
    foreach ($results as $res) {
        if (!empty($res['success'])) {
            $updated_count++;
        } else {
            $failed_count++;
            if ($first_error === '' && !empty($res['message'])) {
                $first_error = $res['message'];
            }
        }
    }

    if ($updated_count === 0) {
        $error_msg = ($failed_count === 1 && $first_error !== '')
            ? $first_error
            : sprintf(
                // translators: %1$d is the number of failed products, %2$s is the first error message.
                __('Failed to update stock for %1$d product(s). %2$s', 'azan-wholesale-reseller'),
                $failed_count,
                $first_error
            );
        wp_send_json_error(array(
            'results' => $results,
            'updated_count' => $updated_count,
            'failed_count' => $failed_count,
            'message' => trim($error_msg)
        ));
    }

    $summary_msg = $failed_count > 0
        ? sprintf(
            // translators: %1$d is updated count, %2$d is failed count.
            __('%1$d product(s) updated, %2$d failed.', 'azan-wholesale-reseller'),
            $updated_count,
            $failed_count
        )
        : sprintf(
            // translators: %d is the number of products updated.
            __('%d product(s) stock updated successfully.', 'azan-wholesale-reseller'),
            $updated_count
        );

    wp_send_json_success(array(
        'results' => $results,
        'updated_count' => $updated_count,
        'failed_count' => $failed_count,
        'message' => $summary_msg
    ));
}

/**
 * Callback function for the API configuration page
 */
function awsds_api_configuration_page()
{
    // Check user capabilities
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'azan-wholesale-reseller'));
    }

    // Process form submission
    if (isset($_POST['submit'])) {
        if (!isset($_POST['awsds_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['awsds_nonce'])), 'awsds_api_configuration')) {
            wp_die(esc_html__('Security check failed.', 'azan-wholesale-reseller'));
        }

        // Save API Key
        if (isset($_POST['api_key'])) {
            update_option('awsds_api_key', sanitize_text_field(wp_unslash($_POST['api_key'])));
        }
        // Save App ID Key
        if (isset($_POST['app_id_key'])) {
            update_option('awsds_app_id_key', sanitize_text_field(wp_unslash($_POST['app_id_key'])));
        }
    }

    // Include the API configuration template
    $file_path = plugin_dir_path(__FILE__) . 'templates/awsds-api-configuration.php';
    if (file_exists($file_path)) {
        include $file_path;
    } else {
        wp_die(esc_html__('The API configuration template is missing.', 'azan-wholesale-reseller'));
    }
}

/**
 * Recursively flatten nested categories tree into a list with hierarchy indentation
 */
function awsds_flatten_categories($categories, $prefix = '')
{
    $flat = array();
    if (!is_array($categories)) {
        return $flat;
    }
    foreach ($categories as $cat) {
        if (!isset($cat['id'], $cat['name'])) {
            continue;
        }
        $flat[] = array(
            'id' => $cat['id'],
            'name' => ($prefix ? $prefix . ' ' : '') . $cat['name']
        );
        if (!empty($cat['sub_category']) && is_array($cat['sub_category'])) {
            $flat = array_merge($flat, awsds_flatten_categories($cat['sub_category'], ($prefix ? $prefix . ' ' : '') . $cat['name'] . ' →'));
        }
        if (!empty($cat['sub_sub_category']) && is_array($cat['sub_sub_category'])) {
            $flat = array_merge($flat, awsds_flatten_categories($cat['sub_sub_category'], ($prefix ? $prefix . ' ' : '') . $cat['name'] . ' →'));
        }
    }
    return $flat;
}

/**
 * Fetch categories from API with transient caching
 */
function awsds_get_api_categories()
{
    $cache_key = 'awsds_api_categories';
    $cached = get_transient($cache_key);
    if ($cached !== false && is_array($cached)) {
        return $cached;
    }

    global $awsds_base_url;
    $api_url = $awsds_base_url . '/api/categories';
    $response = wp_remote_get($api_url, array(
        'timeout' => 30,
        'headers' => array(
            'Accept' => 'application/json',
            'App-ID' => get_option('awsds-app-id'),
            'Secret-Key' => get_option('awsds-secret-key')
        )
    ));

    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return array();
    }

    $body = wp_remote_retrieve_body($response);
    $data = json_decode($body, true);
    $categories_data = isset($data['data']) ? $data['data'] : (is_array($data) ? $data : array());
    $flat = awsds_flatten_categories($categories_data);

    if (!empty($flat)) {
        set_transient($cache_key, $flat, 12 * HOUR_IN_SECONDS);
    }
    return $flat;
}

/**
 * Fetch brands from API with transient caching
 */
function awsds_get_api_brands()
{
    $cache_key = 'awsds_api_brands';
    $cached = get_transient($cache_key);
    if ($cached !== false && is_array($cached)) {
        return $cached;
    }

    global $awsds_base_url;
    $api_url = $awsds_base_url . '/api/v1/brands';
    $response = wp_remote_get($api_url, array(
        'timeout' => 30,
        'headers' => array(
            'Accept' => 'application/json',
            'App-ID' => get_option('awsds-app-id'),
            'Secret-Key' => get_option('awsds-secret-key')
        )
    ));

    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return array();
    }

    $body = wp_remote_retrieve_body($response);
    $data = json_decode($body, true);
    $brands_data = isset($data['data']) ? $data['data'] : (is_array($data) ? $data : array());

    $brands = array();
    foreach ($brands_data as $brand) {
        if (isset($brand['brand_id'], $brand['brand_name'])) {
            $brands[] = array(
                'id' => $brand['brand_id'],
                'name' => $brand['brand_name']
            );
        } elseif (isset($brand['id'], $brand['name'])) {
            $brands[] = array(
                'id' => $brand['id'],
                'name' => $brand['name']
            );
        }
    }

    usort($brands, function ($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });

    if (!empty($brands)) {
        set_transient($cache_key, $brands, 12 * HOUR_IN_SECONDS);
    }
    return $brands;
}

/**
 * Callback function for the Import Product page
 */

function awsds_import_product_page()
{
    // Check user capabilities
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'azan-wholesale-reseller'));
    }

    // Verify nonce when form parameters are submitted via GET
    $has_filter_params = isset($_GET['page_num']) || isset($_GET['product_search_name']) || isset($_GET['category_id']) || isset($_GET['brand_id']) || isset($_GET['min_price']) || isset($_GET['max_price']) || isset($_GET['sort_by']) || isset($_GET['selected_product']) || isset($_GET['added_from_date']) || isset($_GET['reference_sku']);
    if ($has_filter_params) {
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'awsds_import_product_action')) {
            wp_die(esc_html__('Security check failed. Please try again.', 'azan-wholesale-reseller'));
        }
    }

    // Declare the base_url as a global variable
    global $awsds_base_url;

    // Pagination parameters
    $current_page = isset($_GET['page_num']) ? absint($_GET['page_num']) : 1; // Current page number

    // Dynamic per_page value from input field
    $per_page = isset($_GET['items_per_page']) ? absint($_GET['items_per_page']) : (isset($_GET['per_page']) ? absint($_GET['per_page']) : 28);
    $per_page = max(1, min(300, $per_page));

    // Filter parameters
    $product_search_name = isset($_GET['product_search_name']) ? sanitize_text_field(wp_unslash($_GET['product_search_name'])) : '';

    // Handle category_id as array or comma-separated string
    $category_id = '';
    $selected_categories = array();
    if (!empty($_GET['category_id'])) {
        if (is_array($_GET['category_id'])) {
            $selected_categories = array_filter(array_map('absint', $_GET['category_id']));
            $category_id = implode(',', $selected_categories);
        } else {
            $category_id = sanitize_text_field(wp_unslash($_GET['category_id']));
            $selected_categories = array_filter(array_map('absint', explode(',', $category_id)));
        }
    }

    // Handle brand_id as array or comma-separated string
    $brand_id = '';
    $selected_brands = array();
    if (!empty($_GET['brand_id'])) {
        if (is_array($_GET['brand_id'])) {
            $selected_brands = array_filter(array_map('absint', $_GET['brand_id']));
            $brand_id = implode(',', $selected_brands);
        } else {
            $brand_id = sanitize_text_field(wp_unslash($_GET['brand_id']));
            $selected_brands = array_filter(array_map('absint', explode(',', $brand_id)));
        }
    }

    $min_price = (isset($_GET['min_price']) && $_GET['min_price'] !== '') ? floatval($_GET['min_price']) : '';
    $max_price = (isset($_GET['max_price']) && $_GET['max_price'] !== '') ? floatval($_GET['max_price']) : '';
    $sort_by = isset($_GET['sort_by']) ? sanitize_text_field(wp_unslash($_GET['sort_by'])) : '';

    $selected_product = (isset($_GET['selected_product']) && $_GET['selected_product'] !== '')
        ? sanitize_text_field(wp_unslash($_GET['selected_product']))
        : get_option('awsds-products-manage', 0);

    // Date-wise & Reference SKU filters (/api/products?date=DD-MM-YYYY&sku=...)
    $raw_from_date = isset($_GET['added_from_date']) ? sanitize_text_field(wp_unslash($_GET['added_from_date'])) : '';
    $added_from_date = ''; // YYYY-MM-DD for HTML <input type="date">
    $api_from_date = '';   // DD-MM-YYYY for Supplier API
    if ($raw_from_date !== '') {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw_from_date, $dm)) {
            $added_from_date = $raw_from_date;
            $api_from_date = "{$dm[3]}-{$dm[2]}-{$dm[1]}";
        } elseif (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $raw_from_date, $dm)) {
            $api_from_date = $raw_from_date;
            $added_from_date = "{$dm[3]}-{$dm[2]}-{$dm[1]}";
        } else {
            $api_from_date = $raw_from_date;
            $added_from_date = $raw_from_date;
        }
    }

    $reference_sku = isset($_GET['reference_sku']) ? trim(sanitize_text_field(wp_unslash($_GET['reference_sku']))) : '';
    $use_date_wise_api = ($api_from_date !== '' || $reference_sku !== '');

    // Fetch SKU of the newest supplier product imported in WooCommerce (ordered by supplier_product_id DESC, not WP post ID)
    global $wpdb;
    $latest_imported_sku = (string) $wpdb->get_var($wpdb->prepare(
        "SELECT pm_sku.meta_value
         FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} pm_sup ON p.ID = pm_sup.post_id AND pm_sup.meta_key = 'supplier' AND pm_sup.meta_value = %s
         INNER JOIN {$wpdb->postmeta} pm_pid ON p.ID = pm_pid.post_id AND pm_pid.meta_key = 'supplier_product_id'
         INNER JOIN {$wpdb->postmeta} pm_sku ON p.ID = pm_sku.post_id AND pm_sku.meta_key = '_sku' AND pm_sku.meta_value != ''
         WHERE p.post_type = 'product' AND p.post_status NOT IN ('trash', 'auto-draft')
         ORDER BY CAST(pm_pid.meta_value AS UNSIGNED) DESC, p.ID DESC LIMIT 1",
        AWSDS_DEFAULT_SUPPLIER
    ));

    // Add loading indicator via JavaScript
    wp_add_inline_script('awsds-admin-script', '
        jQuery(document).ready(function($) {
            $("#awsds-products-table").before(\'<div id="awsds-loading" style="display:none;">Loading products...</div>\');
            $(document).ajaxStart(function() {
                $("#awsds-loading").show();
            }).ajaxStop(function() {
                $("#awsds-loading").hide();
            });
        });
    ');

    // Fetch categories and brands for filter dropdowns
    $categories = awsds_get_api_categories();
    $brands = awsds_get_api_brands();
    $GLOBALS['awsds_api_notice'] = null;
    $pagination_meta = array();
    $data = array();

    if ($use_date_wise_api) {
        $date_query = array();
        if ($api_from_date !== '') {
            $date_query['date'] = $api_from_date;
        }
        if ($reference_sku !== '') {
            $date_query['sku'] = $reference_sku;
        }

        $api_url = add_query_arg($date_query, $awsds_base_url . '/api/products');
        $GLOBALS['awsds_api_url'] = $api_url;

        if (!function_exists('wp_tempnam')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $tmp_json_file = wp_tempnam('awsds_date_products_');

        // Stream response directly to disk so even 100MB+ full-catalog responses never exhaust PHP memory
        $response = wp_remote_get($api_url, array(
            'timeout' => 120,
            'stream' => true,
            'filename' => $tmp_json_file,
            'headers' => array(
                'Accept' => 'application/json',
                'App-ID' => get_option('awsds-app-id'),
                'Secret-Key' => get_option('awsds-secret-key'),
            ),
            'httpversion' => '1.1',
            'blocking' => true,
            'decompress' => true,
        ));

        $table_name = $wpdb->prefix . 'awsds_logs';

        try {
            if (is_wp_error($response)) {
                $err_text = $response->get_error_message();
                $wpdb->insert($table_name, [
                    'url' => esc_url_raw($api_url),
                    'type' => 'error',
                    'message' => 'Date-wise Products API WP Error: ' . $err_text,
                    'date' => current_time('mysql'),
                ]);
                $GLOBALS['awsds_api_notice'] = [
                    'type' => 'error',
                    'message' => sprintf(
                        // translators: %s is the request error message returned by WordPress.
                        __('Failed to fetch date-wise products: %s', 'azan-wholesale-reseller'),
                        $err_text
                    ),
                ];
            } else {
                $response_code = wp_remote_retrieve_response_code($response);
                $file_size = file_exists($tmp_json_file) ? (int) filesize($tmp_json_file) : 0;

                if ($response_code !== 200) {
                    $small_body = ($file_size > 0 && $file_size <= 65536) ? (string) file_get_contents($tmp_json_file) : '';
                    $err_decoded = $small_body !== '' ? json_decode($small_body, true) : null;
                    $api_err_msg = isset($err_decoded['message'])
                        ? (string) $err_decoded['message']
                        : sprintf(
                            // translators: %d is the HTTP response code.
                            __('API returned HTTP %d.', 'azan-wholesale-reseller'),
                            $response_code
                        );
                    $wpdb->insert($table_name, [
                        'url' => esc_url_raw($api_url),
                        'type' => 'warning',
                        'message' => "Date-wise Products API Error (HTTP {$response_code}): {$api_err_msg}",
                        'date' => current_time('mysql'),
                    ]);
                    $GLOBALS['awsds_api_notice'] = [
                        'type' => 'error',
                        'message' => $api_err_msg,
                    ];
                } elseif ($file_size > 0 && $file_size <= 4096) {
                    // Small payload: check if it is a validation error bag like {"date": ["..."]}
                    $small_body = (string) file_get_contents($tmp_json_file);
                    $small_decoded = json_decode($small_body, true);
                    if (is_array($small_decoded) && !isset($small_decoded['data']) && isset($small_decoded['date']) && is_array($small_decoded['date'])) {
                        $GLOBALS['awsds_api_notice'] = [
                            'type' => 'warning',
                            'message' => implode(' ', $small_decoded['date']),
                        ];
                    }
                }

                if ($response_code === 200 && empty($GLOBALS['awsds_api_notice']) && $file_size > 0) {
                    // Map selected category/brand IDs to names for optional secondary filtering
                    $selected_cat_names = [];
                    if (!empty($selected_categories) && is_array($categories)) {
                        foreach ($categories as $cat_row) {
                            if (isset($cat_row['id'], $cat_row['name']) && in_array((int) $cat_row['id'], $selected_categories, true)) {
                                $selected_cat_names[] = strtolower(trim((string) $cat_row['name']));
                            }
                        }
                    }
                    $selected_brand_names = [];
                    if (!empty($selected_brands) && is_array($brands)) {
                        foreach ($brands as $brand_row) {
                            if (isset($brand_row['id'], $brand_row['name']) && in_array((int) $brand_row['id'], $selected_brands, true)) {
                                $selected_brand_names[] = strtolower(trim((string) $brand_row['name']));
                            }
                        }
                    }

                    $normalize_item = static function (array $item): array {
                        $stock_val = isset($item['Stock']) ? (int) $item['Stock'] : (int) ($item['stock'] ?? 0);
                        $brand_str = isset($item['product_brands']) ? (string) $item['product_brands'] : (string) ($item['brand'] ?? '');
                        $cats_str = isset($item['product_categories'])
                            ? (string) $item['product_categories']
                            : (is_array($item['categories'] ?? null) ? implode(', ', $item['categories']) : (string) ($item['categories'] ?? ''));
                        $pics = !empty($item['pictures'])
                            ? (is_array($item['pictures']) ? $item['pictures'] : [$item['pictures']])
                            : (!empty($item['image']) ? [$item['image']] : []);

                        $item['stock'] = $stock_val;
                        $item['pictures'] = $pics;
                        $item['product_brands'] = $brand_str;
                        $item['product_categories'] = $cats_str;
                        return $item;
                    };

                    // Stream-scan JSON objects inside "data": [ ... ] one object at a time with constant O(1) memory
                    $matched_index = [];
                    // Keep the large supplier response streamed instead of loading it all into memory.
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Required for bounded-memory JSON streaming.
                    $fh = fopen($tmp_json_file, 'rb');
                    if ($fh) {
                        $in_data_array = false;
                        $header_buf = '';
                        $in_string = false;
                        $escaped = false;
                        $brace_depth = 0;
                        $obj_start_offset = 0;
                        $obj_buf = '';
                        $global_pos = 0;

                        while (!feof($fh)) {
                            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Read fixed-size chunks to keep memory usage bounded.
                            $chunk = fread($fh, 65536);
                            if ($chunk === false || $chunk === '') {
                                break;
                            }

                            $chunk_len = strlen($chunk);
                            $i = 0;

                            if (!$in_data_array) {
                                $header_buf .= $chunk;
                                if (preg_match('/"data"\s*:\s*\[/', $header_buf, $m, PREG_OFFSET_CAPTURE)) {
                                    $array_start_in_buf = $m[0][1] + strlen($m[0][0]);
                                    $in_data_array = true;
                                    // Calculate offset within current chunk
                                    $prev_len = strlen($header_buf) - $chunk_len;
                                    $i = max(0, $array_start_in_buf - $prev_len);
                                    $global_pos = $prev_len;
                                    $header_buf = '';
                                } else {
                                    if (strlen($header_buf) > 1024) {
                                        $global_pos += (strlen($header_buf) - 256);
                                        $header_buf = substr($header_buf, -256);
                                    }
                                    continue;
                                }
                            }

                            for (; $i < $chunk_len; $i++) {
                                $ch = $chunk[$i];

                                if ($brace_depth > 0) {
                                    $obj_buf .= $ch;
                                }

                                if ($in_string) {
                                    if ($escaped) {
                                        $escaped = false;
                                    } elseif ($ch === '\\') {
                                        $escaped = true;
                                    } elseif ($ch === '"') {
                                        $in_string = false;
                                    }
                                    continue;
                                }

                                if ($ch === '"') {
                                    $in_string = true;
                                } elseif ($ch === '{') {
                                    if ($brace_depth === 0) {
                                        $obj_start_offset = $global_pos + $i;
                                        $obj_buf = '{';
                                    }
                                    $brace_depth++;
                                } elseif ($ch === '}') {
                                    if ($brace_depth > 0) {
                                        $brace_depth--;
                                        if ($brace_depth === 0) {
                                            $obj_len = strlen($obj_buf);
                                            $item = json_decode($obj_buf, true);
                                            $obj_buf = '';

                                            if (is_array($item) && isset($item['id'])) {
                                                $brand_str = isset($item['product_brands']) ? (string) $item['product_brands'] : (string) ($item['brand'] ?? '');
                                                $cats_str = isset($item['product_categories'])
                                                    ? (string) $item['product_categories']
                                                    : (is_array($item['categories'] ?? null) ? implode(', ', $item['categories']) : (string) ($item['categories'] ?? ''));
                                                $item_mrp = floatval($item['mrp_price'] ?? 0);

                                                $keep = true;
                                                if ($product_search_name !== '' && stripos((string) ($item['name'] ?? ''), $product_search_name) === false && stripos((string) ($item['sku'] ?? ''), $product_search_name) === false) {
                                                    $keep = false;
                                                }
                                                if ($keep && $min_price !== '' && $item_mrp < $min_price) {
                                                    $keep = false;
                                                }
                                                if ($keep && $max_price !== '' && $item_mrp > $max_price) {
                                                    $keep = false;
                                                }
                                                if ($keep && !empty($selected_brand_names) && !in_array(strtolower(trim($brand_str)), $selected_brand_names, true)) {
                                                    $keep = false;
                                                }
                                                if ($keep && !empty($selected_cat_names)) {
                                                    $item_cats_lower = array_map(fn($c) => strtolower(trim($c)), explode(',', $cats_str));
                                                    if (empty(array_intersect($selected_cat_names, $item_cats_lower))) {
                                                        $keep = false;
                                                    }
                                                }

                                                if ($keep) {
                                                    $matched_index[] = [
                                                        'offset' => $obj_start_offset,
                                                        'len' => $obj_len,
                                                        'id' => (int) $item['id'],
                                                        'mrp' => $item_mrp,
                                                    ];
                                                }
                                            }
                                        }
                                    }
                                } elseif ($ch === ']' && $brace_depth === 0) {
                                    break 2;
                                }
                            }

                            $global_pos += $chunk_len;
                        }

                        if ($sort_by === 'price_low') {
                            usort($matched_index, fn($a, $b) => $a['mrp'] <=> $b['mrp']);
                        } elseif ($sort_by === 'price_high') {
                            usort($matched_index, fn($a, $b) => $b['mrp'] <=> $a['mrp']);
                        } elseif ($sort_by === 'latest') {
                            usort($matched_index, fn($a, $b) => $b['id'] <=> $a['id']);
                        } elseif ($sort_by === 'oldest') {
                            usort($matched_index, fn($a, $b) => $a['id'] <=> $b['id']);
                        }

                        $total_matched = count($matched_index);
                        $last_page = max(1, (int) ceil($total_matched / $per_page));
                        $current_page = min($current_page, $last_page);
                        $pagination_meta = array(
                            'total' => $total_matched,
                            'per_page' => $per_page,
                            'current_page' => $current_page,
                            'last_page' => $last_page,
                        );

                        $page_slice = array_slice($matched_index, ($current_page - 1) * $per_page, $per_page);
                        foreach ($page_slice as $idx_row) {
                            if (fseek($fh, $idx_row['offset']) === 0) {
                                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Read only the indexed JSON object from the stream.
                                $raw_obj = fread($fh, $idx_row['len']);
                                $decoded_item = ($raw_obj !== false) ? json_decode($raw_obj, true) : null;
                                if (is_array($decoded_item)) {
                                    $data[] = $normalize_item($decoded_item);
                                }
                            }
                        }

                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the stream opened for bounded-memory JSON parsing.
                        fclose($fh);

                        if (get_option('awsds-debug-manage') == 1) {
                            $wpdb->insert($table_name, [
                                'url' => esc_url_raw($api_url),
                                'type' => 'info',
                                'message' => sprintf('Date-wise API products fetch success (%d matched items).', $total_matched),
                                'date' => current_time('mysql'),
                            ]);
                        }
                    }
                }
            }
        } finally {
            if (!empty($tmp_json_file) && file_exists($tmp_json_file)) {
                wp_delete_file($tmp_json_file);
            }
        }
    } else {
        // Build API query parameters for standard paginated endpoint
        $api_query = array(
            'per_page' => $per_page,
            'page' => $current_page,
            'selected_product' => $selected_product,
        );

        if ($product_search_name !== '') {
            $api_query['product_search_name'] = $product_search_name;
        }
        if ($category_id !== '') {
            $api_query['category_id'] = $category_id;
        }
        if ($brand_id !== '') {
            $api_query['brand_id'] = $brand_id;
        }
        if ($min_price !== '') {
            $api_query['min_price'] = $min_price;
        }
        if ($max_price !== '') {
            $api_query['max_price'] = $max_price;
        }
        if ($sort_by !== '') {
            $api_query['sort_by'] = $sort_by;
        }

        // API endpoint with query parameters
        $api_url = add_query_arg($api_query, $awsds_base_url . '/api/en/products/by-api');
        $GLOBALS['awsds_api_url'] = $api_url;
        // Call the API with optimized settings
        $response = wp_remote_get($api_url, array(
            'timeout' => 120,    // Increased timeout for large datasets
            'headers' => array(
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'App-ID' => get_option('awsds-app-id'),
                'Secret-Key' => get_option('awsds-secret-key')
            ),
            'httpversion' => '1.1',
            'blocking' => true,
            'decompress' => true // Handle gzip compression
        ));

        // Enhanced error handling
        if (is_wp_error($response)) {
            error_log('AWSDS API Error: ' . $response->get_error_message());
            error_log('API URL: ' . $api_url);
            $table_name = $wpdb->prefix . 'awsds_logs';
            $wpdb->insert(
                $table_name,
                [
                    'url' => $awsds_base_url . '/api/en/products/by-api',
                    'type' => 'error',
                    'message' => $response->get_error_message(),
                    'date' => current_time('mysql')
                ]
            );
            wp_die(
                sprintf(
                    // translators: %s is the HTTP request error message.
                    esc_html__('Failed to fetch data from the API. Error: %s. Please try again or contact support if the issue persists.', 'azan-wholesale-reseller'),
                    esc_html($response->get_error_message())
                )
            );
        }

        // Check response code
        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            error_log('AWSDS API Error: Non-200 response code: ' . $response_code);
            error_log('API URL: ' . $api_url);
            $table_name = $wpdb->prefix . 'awsds_logs';
            $wpdb->insert(
                $table_name,
                [
                    'url' => esc_url_raw($api_url),
                    'type' => 'warning',
                    'message' => 'Non-200 response code: ' . $response_code,
                    'date' => current_time('mysql')
                ]
            );
            $error_message = '';
            switch ($response_code) {
                case 401:
                    $error_message = __('Authentication Failed (Error 401): Please verify that your App ID and Secret Key are correct in the API Configuration tab.', 'azan-wholesale-reseller');
                    break;
                case 403:
                    $error_message = __('Access Denied (Error 403): You do not have permission to access the product data. Please check your API credentials.', 'azan-wholesale-reseller');
                    break;
                case 404:
                    $error_message = __('Endpoint Not Found (Error 404): The requested API URL could not be found. Please check your configuration or contact support.', 'azan-wholesale-reseller');
                    break;
                case 500:
                case 502:
                case 503:
                case 504:
                    // translators: %s is the HTTP response code.
                    $error_message = sprintf(__('Server Error (Error %s): The remote supplier server is currently experiencing issues. Please try again later.', 'azan-wholesale-reseller'), $response_code);
                    break;
                default:
                    // translators: %s is the HTTP response code.
                    $error_message = sprintf(__('Unexpected API Error (Code %s): Please try again or contact support if the issue persists.', 'azan-wholesale-reseller'), $response_code);
                    break;
            }

            wp_die(
                '<h3>' . esc_html__('Azan Wholesale API Error', 'azan-wholesale-reseller') . '</h3>' .
                '<p>' . esc_html($error_message) . '</p>'
            );
        }

        // Decode the API response
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        // Check if data is valid and has the expected structure
        if (empty($data) || !is_array($data)) {
            $msg = empty($data)
                ? 'Empty response received from ' . $api_url
                : 'Invalid response format. Expected array, got ' . gettype($data) . '. Response: ' . print_r($data, true);
            error_log('AWSDS API Error: ' . $msg);
            $table_name = $wpdb->prefix . 'awsds_logs';
            if (get_option('awsds-debug-manage') == 1) {
                $wpdb->insert(
                    $table_name,
                    [
                        'url' => $awsds_base_url . '/api/en/products/by-api',
                        'type' => 'error',
                        'message' => $msg,
                        'date' => current_time('mysql')
                    ]
                );
            }
            wp_die(
                sprintf(
                    // translators: %s is the API URL.
                    esc_html__('No data found or invalid API response from %s', 'azan-wholesale-reseller'),
                    esc_html($api_url)
                )
            );
        }

        // Log success
        $table_name = $wpdb->prefix . 'awsds_logs';
        if (get_option('awsds-debug-manage') == 1) {
            $wpdb->insert(
                $table_name,
                [
                    'url' => $awsds_base_url . '/api/en/products/by-api',
                    'type' => 'info',
                    'message' => 'API products fetch success.',
                    'date' => current_time('mysql')
                ]
            );
        }

        // Extract pagination meta before unwrapping data
        $pagination_meta = isset($data['meta']) ? $data['meta'] : array();

        // Check if the data is nested in a specific key (common in API responses)
        if (isset($data['data'])) {
            $data = $data['data'];
        } elseif (isset($data['products'])) {
            $data = $data['products'];
        }
    }

    // Pass data to the template
    $file_path = plugin_dir_path(__FILE__) . 'templates/awsds-products.php';
    if (file_exists($file_path)) {
        // Make variables available globally and to template
        $GLOBALS['awsds_api_data'] = $data;
        $GLOBALS['awsds_api_meta'] = $pagination_meta;
        $GLOBALS['awsds_api_categories'] = $categories;
        $GLOBALS['awsds_api_brands'] = $brands;
        $GLOBALS['awsds_current_page'] = $current_page;
        $GLOBALS['awsds_per_page'] = $per_page;
        $GLOBALS['awsds_active_filters'] = array(
            'product_search_name' => $product_search_name,
            'category_id' => $category_id,
            'selected_categories' => $selected_categories,
            'brand_id' => $brand_id,
            'selected_brands' => $selected_brands,
            'min_price' => $min_price,
            'max_price' => $max_price,
            'sort_by' => $sort_by,
            'selected_product' => $selected_product,
            'added_from_date' => $added_from_date,
            'api_from_date' => $api_from_date,
            'reference_sku' => $reference_sku,
            'latest_imported_sku' => $latest_imported_sku,
            'use_date_wise_api' => $use_date_wise_api,
        );
        include $file_path;
    } else {
        wp_die(esc_html__('The Product template is missing.', 'azan-wholesale-reseller'));
    }
}

//For Download Image from API
function awsds_download_and_set_product_image($post_id, $image_url)
{
    require_once(ABSPATH . 'wp-admin/includes/media.php');
    require_once(ABSPATH . 'wp-admin/includes/file.php');
    require_once(ABSPATH . 'wp-admin/includes/image.php');

    // Download the image and set it as the featured image for the product
    $image_id = media_sideload_image($image_url, $post_id, '', 'id');
    if (!is_wp_error($image_id)) {
        set_post_thumbnail($post_id, $image_id);
    }
}
/**
 * Plugin activation hook
 */
register_activation_hook(__FILE__, 'awsds_plugin_activation');

function awsds_plugin_activation()
{
    add_option('awsds_plugin_do_activation_redirect', true);
    // Create import log table
    global $wpdb;
    $table_name = $wpdb->prefix . 'awsds_logs';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        url text NOT NULL,
        type varchar(20) NOT NULL,
        message text,
        date datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id)
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}

function awsds_check_required_plugin()
{
    // Ensure is_plugin_active() function is available
    if (!function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    // Check if WooCommerce is inactive
    if (!is_plugin_active('woocommerce/woocommerce.php')) {
        // Set a transient to show the custom admin notice
        set_transient('awsds_plugin_notice', true, 5);

        // Prevent plugin activation
        if (isset($_GET['activate'])) {
            unset($_GET['activate']);
        }

        // Remove the default "Plugin deactivated" notice
        add_action('admin_notices', function () {
            global $pagenow;
            if ($pagenow === 'plugins.php') {
                remove_action('admin_notices', 'plugin_deactivation_notice');
            }
        }, 1);
    } else {
        // Clear the transient if WooCommerce is active
        delete_transient('awsds_plugin_notice');
    }
}
add_action('admin_init', 'awsds_check_required_plugin');

// Display the custom admin notice only when WooCommerce is inactive
function awsds_admin_notice()
{
    if (get_transient('awsds_plugin_notice') && !is_plugin_active('woocommerce/woocommerce.php')) {
        $install_url = wp_nonce_url(
            add_query_arg(
                array(
                    'action' => 'install-plugin',
                    'plugin' => 'woocommerce'
                ),
                admin_url('update.php')
            ),
            'install-plugin_woocommerce'
        );

        $activate_url = wp_nonce_url(
            add_query_arg(
                array(
                    'action' => 'activate',
                    'plugin' => 'woocommerce/woocommerce.php'
                ),
                admin_url('plugins.php')
            ),
            'activate-plugin_woocommerce/woocommerce.php'
        );

        $woocommerce_link = sprintf(
            '<a href="%1$s" class="button button-primary">%2$s</a>',
            esc_url(!file_exists(WP_PLUGIN_DIR . '/woocommerce/woocommerce.php') ? $install_url : $activate_url),
            !file_exists(WP_PLUGIN_DIR . '/woocommerce/woocommerce.php') ? __('Install WooCommerce', 'azan-wholesale-reseller') : __('Activate WooCommerce', 'azan-wholesale-reseller')
        );

        $notice_message = sprintf(
            '<strong>%1$s</strong> requires WooCommerce to be installed and activated. %2$s',
            __('Azan Whole Sales', 'azan-wholesale-reseller'),
            $woocommerce_link
        );
        echo '<div class="error notice is-dismissible"><p>' . wp_kses_post($notice_message) . '</p></div>';
    }
}
add_action('admin_notices', 'awsds_admin_notice');

// Add the callback function for the Imported Products page

function awsds_imported_products_page()
{
    // Check user capabilities
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'azan-wholesale-reseller'));
    }

    // Get pagination parameters from URL
    $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
    $per_page = isset($_GET['items_per_page']) && intval($_GET['items_per_page']) > 0
        ? min(300, intval($_GET['items_per_page']))
        : 100;

    // Query products with the supplier meta
    $args = array(
        'post_type' => 'product',
        'posts_per_page' => $per_page,
        'paged' => $paged,
        'meta_query' => array(
            array(
                'key' => 'supplier',
                'value' => AWSDS_DEFAULT_SUPPLIER,
                'compare' => '='
            )
        )
    );

    $imported_products = new WP_Query($args);

    // Get total products for pagination
    $total_products = $imported_products->found_posts;

    // Pass variables to the template
    $GLOBALS['awsds_imported_products'] = $imported_products;
    $GLOBALS['awsds_imported_per_page'] = $per_page;
    $GLOBALS['awsds_imported_paged'] = $paged;
    $GLOBALS['awsds_imported_total'] = $total_products;

    // Include the Imported Products template
    $file_path = plugin_dir_path(__FILE__) . 'templates/awsds-imported-products.php';
    if (file_exists($file_path)) {
        include $file_path;
    } else {
        wp_die(esc_html__('The Imported Products template is missing.', 'azan-wholesale-reseller'));
    }
}

/**
 * Add the callback function for the Debug Log page
 */
function awsds_debug_log_page()
{
    // Check user capabilities
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'azan-wholesale-reseller'));
    }

    // Get current page from query string
    $page = isset($_GET['log_page']) ? max(1, intval($_GET['log_page'])) : 1;
    $per_page = 30;
    $offset = ($page - 1) * $per_page;

    global $wpdb;
    $table_name = $wpdb->prefix . 'awsds_logs';

    // Get total count
    $total_logs = $wpdb->get_var("SELECT COUNT(*) FROM $table_name");

    // Fetch logs for current page
    $logs = $wpdb->get_results(
        $wpdb->prepare("SELECT * FROM $table_name ORDER BY date DESC LIMIT %d OFFSET %d", $per_page, $offset),
        ARRAY_A
    );

    // Pass to template
    $GLOBALS['awsds_logs'] = $logs;
    $GLOBALS['awsds_logs_total'] = $total_logs;
    $GLOBALS['awsds_logs_page'] = $page;
    $GLOBALS['awsds_logs_per_page'] = $per_page;
    // Include the Debug Log template
    $file_path = plugin_dir_path(__FILE__) . 'templates/awsds-debug-log.php';
    if (file_exists($file_path)) {
        include $file_path;
    } else {
        wp_die(esc_html__('The Debug Log template is missing.', 'azan-wholesale-reseller'));
    }
}

/**
 * Add the callback function for the Order Log page
 */
function awsds_order_log_page()
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'azan-wholesale-reseller'));
    }

    global $wpdb;

    // Pagination
    $paged = isset($_GET['page_num']) ? max(1, intval($_GET['page_num'])) : 1;
    $per_page = isset($_GET['items_per_page']) && intval($_GET['items_per_page']) > 0
        ? intval($_GET['items_per_page'])
        : 100;
    $offset = ($paged - 1) * $per_page;

    // 1. Get total count for pagination
    $total_orders = $wpdb->get_var($wpdb->prepare("
        SELECT COUNT(DISTINCT oi.order_id)
        FROM {$wpdb->prefix}woocommerce_order_items oi
        INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
        INNER JOIN {$wpdb->prefix}postmeta pm ON oim.meta_value = pm.post_id
        WHERE oi.order_item_type = 'line_item'
          AND oim.meta_key = '_product_id'
          AND pm.meta_key = 'supplier'
          AND pm.meta_value = %s
    ", AWSDS_DEFAULT_SUPPLIER));

    // 2. Get only the current page's order IDs
    $order_ids_with_supplier = $wpdb->get_col($wpdb->prepare("
        SELECT DISTINCT oi.order_id
        FROM {$wpdb->prefix}woocommerce_order_items oi
        INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
        INNER JOIN {$wpdb->prefix}postmeta pm ON oim.meta_value = pm.post_id
        WHERE oi.order_item_type = 'line_item'
          AND oim.meta_key = '_product_id'
          AND pm.meta_key = 'supplier'
          AND pm.meta_value = %s
        ORDER BY oi.order_id DESC
        LIMIT %d OFFSET %d
    ", AWSDS_DEFAULT_SUPPLIER, $per_page, $offset));

    // 3. Fetch only those orders for the current page (compatible with both HPOS and Legacy CPT)
    $order_data = [];
    if (!empty($order_ids_with_supplier)) {
        foreach ($order_ids_with_supplier as $oid) {
            $oid = intval($oid);
            if (!$oid) {
                continue;
            }
            $wc_order = function_exists('wc_get_order') ? wc_get_order($oid) : false;
            if (!$wc_order) {
                continue;
            }

            $date_created = $wc_order->get_date_created();
            $supplier_order_id = function_exists('awsds_get_order_supplier_id')
                ? awsds_get_order_supplier_id($wc_order)
                : get_post_meta($oid, 'supplier_order_id', true);

            $row = new stdClass();
            $row->id = $oid;
            $row->status = 'wc-' . ltrim((string) $wc_order->get_status(), 'wc-');
            $row->total_amount = $wc_order->get_total();
            $row->date_created_gmt = $date_created ? $date_created->date('Y-m-d H:i:s') : '';
            $row->billing_first_name = $wc_order->get_billing_first_name();
            $row->billing_last_name = $wc_order->get_billing_last_name();
            $row->edit_url = method_exists($wc_order, 'get_edit_order_url')
                ? $wc_order->get_edit_order_url()
                : admin_url('post.php?post=' . $oid . '&action=edit');
            $row->supplier_order_id = $supplier_order_id;

            $order_data[] = $row;
        }
    }

    // Pass to template
    $GLOBALS['awsds_orders'] = $order_data;
    $GLOBALS['awsds_orders_total'] = $total_orders;
    $GLOBALS['awsds_orders_page'] = $paged;
    $GLOBALS['awsds_orders_per_page'] = $per_page;

    // Load template
    $file_path = plugin_dir_path(__FILE__) . 'templates/awsds-order-log.php';
    if (file_exists($file_path)) {
        include $file_path;
    } else {
        wp_die(esc_html__('The Order Log template is missing.', 'azan-wholesale-reseller'));
    }
}

// Generate a new API token and display it in the admin notice
add_action('wp_ajax_awsds_generate_app_id_key', function () {
    if (
        !current_user_can('manage_options') ||
        !isset($_POST['nonce']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'awsds_generate_api_token_and_app_id_key')
    ) {
        wp_send_json_error(['message' => 'Permission denied or invalid nonce']);
    }
    $app_id_key = '';
    for ($i = 0; $i < 16; $i++) {
        $app_id_key .= wp_rand(0, 9);
    }
    update_option('awsds_app_id_key', $app_id_key);
    wp_send_json_success(['app_id_key' => $app_id_key]);
});


add_action('wp_ajax_awsds_generate_api_token', function () {
    if (
        !current_user_can('manage_options') ||
        !isset($_POST['nonce']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'awsds_generate_api_token_and_app_id_key')
    ) {
        wp_send_json_error(['message' => 'Permission denied or invalid nonce']);
    }
    $token = bin2hex(random_bytes(32));
    update_option('awsds_api_key', $token);
    wp_send_json_success(['token' => $token]);
});

// Test API Connection AJAX Endpoint
add_action('wp_ajax_awsds_test_api_connection', function () {
    if (
        !current_user_can('manage_options') ||
        !isset($_POST['nonce']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'awsds_generate_api_token_and_app_id_key')
    ) {
        wp_send_json_error(['message' => esc_html__('Permission denied or invalid security nonce.', 'azan-wholesale-reseller')]);
    }

    $app_id = isset($_POST['app_id']) ? sanitize_text_field($_POST['app_id']) : get_option('awsds-app-id');
    $secret_key = isset($_POST['secret_key']) ? sanitize_text_field($_POST['secret_key']) : get_option('awsds-secret-key');

    if (empty($app_id) || empty($secret_key)) {
        wp_send_json_error(['message' => __('Please enter both App ID and Secret Key to test connection.', 'azan-wholesale-reseller')]);
    }

    require_once plugin_dir_path(__FILE__) . 'config/config.php';
    $awsds_base_url_local = function_exists('awsds_get_base_url') ? awsds_get_base_url() : ($GLOBALS['awsds_base_url'] ?? 'https://api.azanwholesale.com');
    $api_url = $awsds_base_url_local . '/api/en/products/by-api?per_page=1';

    $response = wp_remote_get($api_url, array(
        'timeout' => 15,
        'headers' => array(
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'App-ID' => $app_id,
            'Secret-Key' => $secret_key
        )
    ));

    if (is_wp_error($response)) {
        wp_send_json_error([
            'message' => sprintf(
                // translators: %s is the connection error message.
                esc_html__('Connection failed: %s', 'azan-wholesale-reseller'),
                esc_html($response->get_error_message())
            ),
        ]);
    }

    $status_code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    $decoded = json_decode($body, true);

    if ($status_code >= 200 && $status_code < 300 && (!empty($decoded['success']) || isset($decoded['data']))) {
        wp_send_json_success(['message' => __('Connection successful! Valid credentials.', 'azan-wholesale-reseller')]);
    } else {
        $msg = !empty($decoded['message']) ? $decoded['message'] : sprintf(
            // translators: %d is the HTTP response code.
            __('Authentication failed with HTTP %d. Please check your credentials.', 'azan-wholesale-reseller'),
            $status_code
        );
        wp_send_json_error(['message' => $msg]);
    }
});