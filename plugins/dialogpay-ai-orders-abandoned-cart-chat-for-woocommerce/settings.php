<?php
/**
 * Plugin activation, deactivation, and dependency checks.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check if WooCommerce is installed and active.
 *
 * @return bool True if WooCommerce is active, false otherwise.
 */
function dialogpay_is_woocommerce_active()
{
    if (class_exists('WooCommerce')) {
        return true;
    }
    if (!function_exists('is_plugin_active')) {
        include_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    return function_exists('is_plugin_active') && (
        is_plugin_active('woocommerce/woocommerce.php') ||
        (is_multisite() && is_plugin_active_for_network('woocommerce/woocommerce.php'))
    );
}

/**
 * Check if WooCommerce is active during plugin activation.
 * Prevents activation and dies with a modal link if WooCommerce is missing.
 */
function dialogpay_plugin_activation_check()
{
    include_once ABSPATH . 'wp-admin/includes/plugin.php';
    dialogpay_clear_transients();

    if (!dialogpay_is_woocommerce_active()) {
        set_transient('dialogpay_wc_missing_notice', true, 60);
        if (defined('DIALOGPAY_PLUGIN_BASENAME')) {
            deactivate_plugins(DIALOGPAY_PLUGIN_BASENAME);
        }

        $wc_popup_url = admin_url('plugin-install.php?tab=plugin-information&plugin=woocommerce&TB_iframe=true&width=600&height=550');
        $error_message = sprintf(
            /* translators: %s: WooCommerce plugin link */
            __('DialogPay AI Orders requires %s to be installed and activated before this plugin can be activated.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'),
            '<a href="' . esc_url($wc_popup_url) . '" class="thickbox open-plugin-details-modal" aria-label="' . esc_attr__('More information about WooCommerce', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce') . '">' . esc_html__('WooCommerce', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce') . '</a>'
        );

        wp_die(
            wp_kses(
                $error_message,
                [
                    'a' => [
                        'href'       => [],
                        'class'      => [],
                        'aria-label' => [],
                        'target'     => [],
                    ],
                ]
            ),
            __('Plugin Dependency Check Failed', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'),
            ['back_link' => true]
        );
    } else {
        set_transient('dialogpay_wc_active_notice', true, 5);

        // Auto-generate auth secret key on install if it doesn't exist
        $existing_key = get_option('dialogpay_auth_secret_key', 'default-secret-key');
        if ($existing_key === 'default-secret-key' || empty($existing_key)) {
            $random_bytes = random_bytes(32);
            $new_key = rtrim(strtr(base64_encode($random_bytes), '+/', '-_'), '=');
            update_option('dialogpay_auth_secret_key', $new_key);
        }

        // Create Abandoned Cart DB table
        require_once DIALOGPAY_PLUGIN_DIR . 'includes/abandoned-cart/class-dialogpay-abandoned-cart-db.php';
        Dialogpay_Abandoned_Cart_DB::create_table();

        // M-4: Set flag to flush rewrite rules on next init
        update_option('dialogpay_flush_rewrite_rules', true);
    }
}
if (defined('DIALOGPAY_PLUGIN_FILE')) {
    register_activation_hook(DIALOGPAY_PLUGIN_FILE, 'dialogpay_plugin_activation_check');
}

/** 
 * Clear transients when the plugin is deactivated.
 */
function dialogpay_plugin_deactivation()
{
    dialogpay_clear_transients();
}
if (defined('DIALOGPAY_PLUGIN_FILE')) {
    register_deactivation_hook(DIALOGPAY_PLUGIN_FILE, 'dialogpay_plugin_deactivation');
}

/**
 * Helper function to clear transients.
 */
function dialogpay_clear_transients()
{
    delete_transient('dialogpay_wc_missing_notice');
    delete_transient('dialogpay_wc_active_notice');
}

/**
 * Prevent the plugin from running if WooCommerce is not active.
 */
function dialogpay_prevent_plugin_execution()
{
    if (!dialogpay_is_woocommerce_active()) {
        if (defined('DIALOGPAY_PLUGIN_BASENAME')) {
            if (!function_exists('deactivate_plugins')) {
                include_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            if (function_exists('is_plugin_active') && is_plugin_active(DIALOGPAY_PLUGIN_BASENAME)) {
                deactivate_plugins(DIALOGPAY_PLUGIN_BASENAME);
                set_transient('dialogpay_wc_missing_notice', true, 60);
                if (isset($_GET['activate'])) {
                    unset($_GET['activate']);
                }
            }
        }
    }
}
add_action('plugins_loaded', 'dialogpay_prevent_plugin_execution', 5);

/**
 * Enqueue Thickbox assets in admin to ensure details popup works across admin pages.
 */
function dialogpay_admin_dependencies_scripts()
{
    add_thickbox();
}
add_action('admin_enqueue_scripts', 'dialogpay_admin_dependencies_scripts');

/**
 * Display admin notice prompting user to install or activate WooCommerce.
 */
function dialogpay_woocommerce_admin_notices()
{
    if (get_transient('dialogpay_wc_missing_notice') || !dialogpay_is_woocommerce_active()) {
        $wc_popup_url = admin_url('plugin-install.php?tab=plugin-information&plugin=woocommerce&TB_iframe=true&width=600&height=550');
        ?>
        <div class="notice notice-error is-dismissible">
            <p>
                <strong><?php esc_html_e('DialogPay AI Orders:', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></strong>
                <?php
                echo wp_kses(
                    sprintf(
                        /* translators: %s: WooCommerce plugin link */
                        __('Requires %s to be installed and activated.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'),
                        '<a href="' . esc_url($wc_popup_url) . '" class="thickbox open-plugin-details-modal" aria-label="' . esc_attr__('More information about WooCommerce', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce') . '">' . esc_html__('WooCommerce', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce') . '</a>'
                    ),
                    [
                        'a' => [
                            'href'       => [],
                            'class'      => [],
                            'aria-label' => [],
                            'target'     => [],
                        ],
                    ]
                );
                ?>
            </p>
        </div>
        <?php
        delete_transient('dialogpay_wc_missing_notice');
    }
}
add_action('admin_notices', 'dialogpay_woocommerce_admin_notices');


/**
 * Include admin settings files when WooCommerce is active.
 */
function dialogpay_include_admin_files()
{
    if (is_admin() && dialogpay_is_woocommerce_active()) {
        require_once DIALOGPAY_PLUGIN_DIR . 'admin/settings.php';
    }
}
add_action('plugins_loaded', 'dialogpay_include_admin_files', 25);
