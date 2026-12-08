<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct access
}

// Initialize error messages
$app_id_error = '';
$secret_key_error = '';

// Handle form submission
if (isset($_POST['submit'])) {
    // Verify nonce for security
    if (!isset($_POST['awsds_api_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['awsds_api_nonce'])), 'awsds_api_configuration')) {
        wp_die(esc_html__('Security check failed. Please try again.', 'azan-wholesale-reseller'));
    }

    $app_id = sanitize_text_field(wp_unslash($_POST['awsds-app-id'] ?? ''));
    $secret_key = sanitize_text_field(wp_unslash($_POST['awsds-secret-key'] ?? ''));
    $order_manage = isset($_POST['awsds-order-manage']) ? 1 : 0;
    $sandbox_manage = isset($_POST['awsds-sandbox-manage']) ? 1 : 0;
    $debug_manage = isset($_POST['awsds-debug-manage']) ? 1 : 0;
    $full_order_manage = isset($_POST['awsds-full-order-manage']) ? 1 : 0;
    $products_manage = isset($_POST['awsds-products-manage']) ? 1 : 0; // Add this line
    $shipping_charge = isset($_POST['awsds-shipping-charge']) ? 1 : 0;
    $errors = array();

    // Validate App ID
    if (empty($app_id)) {
        $errors['app_id'] = __('App ID is required', 'azan-wholesale-reseller');
        $app_id_error = __('App ID is required', 'azan-wholesale-reseller');
    }

    // Validate Secret Key
    if (empty($secret_key)) {
        $errors['secret_key'] = __('Secret Key is required', 'azan-wholesale-reseller');
        $secret_key_error = __('Secret Key is required', 'azan-wholesale-reseller');
    }
    // If no errors, update options
    if (empty($errors)) {
        update_option('awsds-app-id', $app_id);
        update_option('awsds-secret-key', $secret_key);
        update_option('awsds-order-manage', $order_manage);
        update_option('awsds-sandbox-manage', $sandbox_manage);
        update_option('awsds-debug-manage', $debug_manage);
        update_option('awsds-full-order-manage', $full_order_manage);
        update_option('awsds-products-manage', $products_manage); // Add this line
        update_option('awsds-shipping-charge', $shipping_charge);
        // Clear WooCommerce cache
        wc_delete_shop_order_transients();
        wc_delete_product_transients();

        // Clear product category transients
        delete_transient('wc_term_counts');
        // Clear specific WooCommerce transients
        global $wpdb;
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", '_transient_wc_%'));
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", '_transient_timeout_wc_%'));
        // Add success message
        echo wp_kses_post('<div class="notice notice-success is-dismissible"><p>' . esc_html__('Settings saved successfully!', 'azan-wholesale-reseller') . '</p></div>');
    } else {
        // Display error messages
        echo wp_kses_post('<div class="notice notice-error is-dismissible"><p>' . esc_html__('Please fix the following errors:', 'azan-wholesale-reseller') . '</p><ul>');
        foreach ($errors as $error) {
            echo wp_kses_post('<li>' . esc_html($error) . '</li>');
        }
        echo '</ul></div>';
    }
}
?>
<?php
$app_id = get_option('awsds-app-id', '');
$secret_key = get_option('awsds-secret-key', '');
$order_manage = get_option('awsds-order-manage', 0);
$sandbox_manage = get_option('awsds-sandbox-manage', 0);
$debug_manage = get_option('awsds-debug-manage', 0);
$full_order_manage = get_option('awsds-full-order-manage', 0);
$products_manage = get_option('awsds-products-manage', 0);
$shipping_charge = get_option('awsds-shipping-charge', 0);
$app_id_key = get_option('awsds_app_id_key', '');
$api_key = get_option('awsds_api_key', '');

$is_sandbox = ($sandbox_manage == 1);
$has_permalinks = !empty(get_option('permalink_structure'));
$stock_endpoint = rest_url('awsds/v3/update-stock');
$product_endpoint = rest_url('awsds/v3/update-product');
$is_configured = (!empty($app_id) && !empty($secret_key));
?>

<div class="wrap awsds-config-wrapper">
    <!-- Header Banner -->
    <div class="awsds-config-header">
        <div class="awsds-config-title-group">
            <h1>
                <span class="dashicons dashicons-admin-generic" style="color: #2271b1; font-size: 24px; width: 24px; height: 24px;"></span>
                <?php echo esc_html__('API Configuration', 'azan-wholesale-reseller'); ?>
            </h1>
            <p><?php echo esc_html__('Connect your WooCommerce store with Azan Wholesale for automated catalog sync and fulfillment.', 'azan-wholesale-reseller'); ?></p>
        </div>

        <div class="awsds-header-actions">
            <a href="https://azanwholesale.com/register" target="_blank" class="button" style="display: inline-flex; align-items: center; gap: 4px;">
                <span class="dashicons dashicons-external" style="font-size: 15px; width: 15px; height: 15px; line-height: 15px;"></span>
                <?php echo esc_html__('Azan Portal', 'azan-wholesale-reseller'); ?>
            </a>
        </div>
    </div>

    <!-- Permalink Warning Notice -->
    <?php if (!$has_permalinks): ?>
        <div class="awsds-config-alert alert-warning">
            <span class="dashicons dashicons-warning" style="color: #f59e0b; font-size: 20px; width: 20px; height: 20px;"></span>
            <div>
                <strong><?php echo esc_html__('Action Required: Permalinks Configuration', 'azan-wholesale-reseller'); ?></strong>
                <p style="margin: 3px 0 0;"><?php echo esc_html__('To allow incoming webhook calls from Azan Wholesale, please visit WordPress Permalinks settings and select "Post name".', 'azan-wholesale-reseller'); ?>
                    <a href="<?php echo esc_url(admin_url('options-permalink.php')); ?>" style="font-weight: 600; text-decoration: underline;">
                        <?php echo esc_html__('Go to Permalinks Settings →', 'azan-wholesale-reseller'); ?>
                    </a>
                </p>
            </div>
        </div>
    <?php endif; ?>

    <!-- Sandbox Mode Banner -->
    <?php if ($is_sandbox): ?>
        <div class="awsds-config-alert alert-warning" id="awsds-sandbox-banner">
            <span class="dashicons dashicons-flag" style="color: #b45309; font-size: 20px; width: 20px; height: 20px;"></span>
            <div>
                <strong><?php echo esc_html__('Sandbox Mode is Active', 'azan-wholesale-reseller'); ?></strong>
                <p style="margin: 3px 0 0;"><?php echo esc_html__('Your store is currently pointing to the Azan testing/staging environment. Live orders will not be processed.', 'azan-wholesale-reseller'); ?></p>
            </div>
        </div>
    <?php endif; ?>

    <form method="post" action="" id="awsds-api-config-form">
        <?php wp_nonce_field('awsds_api_configuration', 'awsds_api_nonce'); ?>
        <?php wp_nonce_field('awsds_api_configuration', 'awsds_nonce'); ?>

        <div class="awsds-config-layout">
            <!-- Left Main Column (70%) -->
            <div class="awsds-config-main">

                <!-- CARD 1: Azan Wholesale API Credentials -->
                <div class="awsds-card">
                    <div class="awsds-card-header">
                        <div class="awsds-card-header-left">
                            <div class="awsds-card-icon">
                                <span class="dashicons dashicons-admin-network"></span>
                            </div>
                            <div>
                                <h3 class="awsds-card-title"><?php echo esc_html__('Azan Wholesale Credentials', 'azan-wholesale-reseller'); ?></h3>
                                <p class="awsds-card-subtitle"><?php echo esc_html__('Enter the credentials obtained from your Azan Wholesale supplier account.', 'azan-wholesale-reseller'); ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="awsds-card-body">
                        <!-- App ID Field -->
                        <div class="awsds-form-row">
                            <label class="awsds-label" for="awsds-app-id">
                                <?php echo esc_html__('App ID', 'azan-wholesale-reseller'); ?> <span style="color: #e11d48;">*</span>
                            </label>
                            <input type="text" name="awsds-app-id" id="awsds-app-id" class="awsds-input-standalone"
                                value="<?php echo esc_attr($app_id); ?>"
                                placeholder="<?php echo esc_attr__('e.g. 202609018439', 'azan-wholesale-reseller'); ?>" required>
                            <span id="app-id-error" class="error-message"><?php echo esc_html($app_id_error); ?></span>
                        </div>

                        <!-- Secret Key Field -->
                        <div class="awsds-form-row">
                            <label class="awsds-label" for="awsds-secret-key">
                                <?php echo esc_html__('Secret Key', 'azan-wholesale-reseller'); ?> <span style="color: #e11d48;">*</span>
                            </label>
                            <div class="awsds-input-group">
                                <input type="password" name="awsds-secret-key" id="awsds-secret-key"
                                    value="<?php echo esc_attr($secret_key); ?>"
                                    placeholder="<?php echo esc_attr__('Enter Secret Key', 'azan-wholesale-reseller'); ?>" required>
                                <div class="awsds-input-group-addon">
                                    <button type="button" class="awsds-icon-btn" id="awsds-secret-key-eye-btn" title="<?php esc_attr_e('Show/Hide Secret Key', 'azan-wholesale-reseller'); ?>" tabindex="-1">
                                        <span class="dashicons dashicons-visibility"></span>
                                    </button>
                                    <button type="button" class="awsds-icon-btn" id="awsds-secret-key-copy-btn" title="<?php esc_attr_e('Copy Secret Key', 'azan-wholesale-reseller'); ?>" tabindex="-1">
                                        <span class="dashicons dashicons-admin-page"></span>
                                    </button>
                                </div>
                            </div>
                            <span id="secret-key-error" class="error-message"><?php echo esc_html($secret_key_error); ?></span>
                            <div class="awsds-input-help">
                                <?php echo esc_html__('Keep this key private. It authenticates all catalog requests to Azan Wholesale.', 'azan-wholesale-reseller'); ?>
                                <a href="https://azanwholesale.com/register" target="_blank" style="margin-left: 6px; font-weight: 500;">
                                    <?php echo esc_html__('Get credentials ↗', 'azan-wholesale-reseller'); ?>
                                </a>
                            </div>
                        </div>

                        <!-- Test Connection Row -->
                        <div class="awsds-connection-test-row">
                            <button type="button" class="button button-secondary awsds-test-btn" id="awsds-test-connection-btn">
                                <span class="dashicons dashicons-update"></span>
                                <span id="awsds-test-btn-text"><?php echo esc_html__('Test Connection', 'azan-wholesale-reseller'); ?></span>
                            </button>

                            <div id="awsds-connection-status" class="awsds-status-badge <?php echo $is_configured ? 'status-idle' : 'status-error'; ?>">
                                <span class="dashicons <?php echo $is_configured ? 'dashicons-marker' : 'dashicons-warning'; ?>"></span>
                                <span id="awsds-connection-status-text">
                                    <?php echo $is_configured ? esc_html__('Ready to Test', 'azan-wholesale-reseller') : esc_html__('Credentials Missing', 'azan-wholesale-reseller'); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- CARD 2: Webhooks & Local Access Keys -->
                <div class="awsds-card">
                    <div class="awsds-card-header">
                        <div class="awsds-card-header-left">
                            <div class="awsds-card-icon" style="background: #f0fdf4; color: #16a34a;">
                                <span class="dashicons dashicons-rest-api"></span>
                            </div>
                            <div>
                                <h3 class="awsds-card-title"><?php echo esc_html__('Webhook Endpoints & Security Keys', 'azan-wholesale-reseller'); ?></h3>
                                <p class="awsds-card-subtitle"><?php echo esc_html__('Azan Wholesale uses these endpoints and security tokens to push live updates to your store.', 'azan-wholesale-reseller'); ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="awsds-card-body">
                        <!-- APP ID Key -->
                        <div class="awsds-form-row">
                            <label class="awsds-label" for="awsds-app-id-key"><?php echo esc_html__('App ID Key', 'azan-wholesale-reseller'); ?></label>
                            <div class="awsds-input-group">
                                <input type="password" name="awsds-app-id-key" id="awsds-app-id-key"
                                    value="<?php echo esc_attr($app_id_key); ?>" readonly
                                    placeholder="<?php echo esc_attr__('Auto-generated App ID Key', 'azan-wholesale-reseller'); ?>">
                                <div class="awsds-input-group-addon">
                                    <button type="button" class="awsds-icon-btn" id="awsds-app-id-key-eye-btn" title="<?php esc_attr_e('Show/Hide App ID Key', 'azan-wholesale-reseller'); ?>" tabindex="-1">
                                        <span class="dashicons dashicons-visibility"></span>
                                    </button>
                                    <button type="button" class="awsds-icon-btn" id="awsds-app-id-key-copy-btn" title="<?php esc_attr_e('Copy App ID Key', 'azan-wholesale-reseller'); ?>" tabindex="-1">
                                        <span class="dashicons dashicons-admin-page"></span>
                                    </button>
                                    <button type="button" class="awsds-icon-btn" id="awsds-app-id-key-refresh-btn" title="<?php esc_attr_e('Generate New Key', 'azan-wholesale-reseller'); ?>" tabindex="-1">
                                        <span class="dashicons dashicons-update"></span>
                                    </button>
                                </div>
                            </div>
                            <div class="awsds-input-help"><?php echo esc_html__('Unique identifier sent in webhook headers by Azan.', 'azan-wholesale-reseller'); ?></div>
                        </div>

                        <!-- API Token -->
                        <div class="awsds-form-row">
                            <label class="awsds-label" for="awsds-api-key"><?php echo esc_html__('Webhook API Token', 'azan-wholesale-reseller'); ?></label>
                            <div class="awsds-input-group">
                                <input type="password" name="awsds-api-key" id="awsds-api-key"
                                    value="<?php echo esc_attr($api_key); ?>" readonly
                                    placeholder="<?php echo esc_attr__('Auto-generated API Token', 'azan-wholesale-reseller'); ?>">
                                <div class="awsds-input-group-addon">
                                    <button type="button" class="awsds-icon-btn" id="awsds-eye-btn" title="<?php esc_attr_e('Show/Hide Token', 'azan-wholesale-reseller'); ?>" tabindex="-1">
                                        <span class="dashicons dashicons-visibility"></span>
                                    </button>
                                    <button type="button" class="awsds-icon-btn" id="awsds-copy-btn" title="<?php esc_attr_e('Copy Token', 'azan-wholesale-reseller'); ?>" tabindex="-1">
                                        <span class="dashicons dashicons-admin-page"></span>
                                    </button>
                                    <button type="button" class="awsds-icon-btn" id="awsds-refresh-btn" title="<?php esc_attr_e('Generate New Token', 'azan-wholesale-reseller'); ?>" tabindex="-1">
                                        <span class="dashicons dashicons-update"></span>
                                    </button>
                                </div>
                            </div>
                            <div class="awsds-input-help"><?php echo esc_html__('Secure bearer token required by Azan to authenticate webhook requests.', 'azan-wholesale-reseller'); ?></div>
                        </div>

                        <!-- Webhook Endpoints -->
                        <div style="margin-top: 22px;">
                            <label class="awsds-label"><?php echo esc_html__('Live Webhook URLs for Azan Wholesale', 'azan-wholesale-reseller'); ?></label>

                            <!-- Stock Endpoint -->
                            <div class="awsds-endpoint-card">
                                <div class="awsds-endpoint-meta">
                                    <span class="awsds-endpoint-label">
                                        <span class="awsds-method-tag">POST</span>
                                        <?php echo esc_html__('Stock Update Webhook', 'azan-wholesale-reseller'); ?>
                                    </span>
                                    <span class="awsds-endpoint-url" id="awsds-stock-url"><?php echo esc_html($stock_endpoint); ?></span>
                                </div>
                                <button type="button" class="button awsds-copy-endpoint-btn" data-clipboard-target="#awsds-stock-url">
                                    <span class="dashicons dashicons-admin-page" style="margin-bottom: 10px;"></span>
                                    <?php echo esc_html__('Copy URL', 'azan-wholesale-reseller'); ?>
                                </button>
                            </div>

                            <!-- Product Endpoint -->
                            <div class="awsds-endpoint-card">
                                <div class="awsds-endpoint-meta">
                                    <span class="awsds-endpoint-label">
                                        <span class="awsds-method-tag">POST</span>
                                        <?php echo esc_html__('Product Details Webhook', 'azan-wholesale-reseller'); ?>
                                    </span>
                                    <span class="awsds-endpoint-url" id="awsds-product-url"><?php echo esc_html($product_endpoint); ?></span>
                                </div>
                                <button type="button" class="button awsds-copy-endpoint-btn" data-clipboard-target="#awsds-product-url">
                                    <span class="dashicons dashicons-admin-page" style="margin-bottom: 10px;"></span>
                                    <?php echo esc_html__('Copy URL', 'azan-wholesale-reseller'); ?>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- CARD 3: Automation & Order Sync Settings -->
                <div class="awsds-card">
                    <div class="awsds-card-header">
                        <div class="awsds-card-header-left">
                            <div class="awsds-card-icon" style="background: #fef3c7; color: #d97706;">
                                <span class="dashicons dashicons-update"></span>
                            </div>
                            <div>
                                <h3 class="awsds-card-title"><?php echo esc_html__('Automation & Order Settings', 'azan-wholesale-reseller'); ?></h3>
                                <p class="awsds-card-subtitle"><?php echo esc_html__('Configure background synchronization and order management behavior.', 'azan-wholesale-reseller'); ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="awsds-card-body">
                        <!-- Products Manage -->
                        <div class="awsds-switch-item">
                            <div class="awsds-switch-text">
                                <span class="awsds-switch-title"><?php echo esc_html__('Automatic Product Sync', 'azan-wholesale-reseller'); ?></span>
                                <p class="awsds-switch-desc"><?php echo esc_html__('Automatically keep product titles, pricing, and stock status synced with Azan Wholesale.', 'azan-wholesale-reseller'); ?></p>
                            </div>
                            <label class="awsds-switch">
                                <input type="checkbox" name="awsds-products-manage" id="awsds-products-manage" value="1" <?php checked($products_manage, 1); ?>>
                                <span class="awsds-switch-slider"></span>
                            </label>
                        </div>

                        <!-- Order Manage -->
                        <div class="awsds-switch-item">
                            <div class="awsds-switch-text">
                                <span class="awsds-switch-title"><?php echo esc_html__('Order Forwarding to Azan', 'azan-wholesale-reseller'); ?></span>
                                <p class="awsds-switch-desc"><?php echo esc_html__('Automatically forward WooCommerce orders containing Azan products to the Azan Wholesale order system.', 'azan-wholesale-reseller'); ?></p>
                            </div>
                            <label class="awsds-switch">
                                <input type="checkbox" name="awsds-order-manage" id="awsds-order-manage" value="1" <?php checked($order_manage, 1); ?>>
                                <span class="awsds-switch-slider"></span>
                            </label>
                        </div>

                        <!-- Full Order Manage -->
                        <div class="awsds-switch-item">
                            <div class="awsds-switch-text">
                                <span class="awsds-switch-title"><?php echo esc_html__('Full Order Fulfillment (End-to-End)', 'azan-wholesale-reseller'); ?></span>
                                <p class="awsds-switch-desc"><?php echo esc_html__('Let Azan Wholesale handle complete warehouse fulfillment, packing, and courier shipping for wholesale orders.', 'azan-wholesale-reseller'); ?></p>
                            </div>
                            <label class="awsds-switch">
                                <input type="checkbox" name="awsds-full-order-manage" id="awsds-full-order-manage" value="1" <?php checked($full_order_manage, 1); ?>>
                                <span class="awsds-switch-slider"></span>
                            </label>
                        </div>

                        <!-- Shipping Charge -->
                        <div class="awsds-switch-item">
                            <div class="awsds-switch-text">
                                <span class="awsds-switch-title"><?php echo esc_html__('Automated Shipping Charges', 'azan-wholesale-reseller'); ?></span>
                                <p class="awsds-switch-desc"><?php echo esc_html__('Calculate and apply Azan wholesale supplier shipping charges during customer checkout.', 'azan-wholesale-reseller'); ?></p>
                            </div>
                            <label class="awsds-switch">
                                <input type="checkbox" name="awsds-shipping-charge" id="awsds-shipping-charge" value="1" <?php checked($shipping_charge, 1); ?>>
                                <span class="awsds-switch-slider"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- CARD 4: Environment & Debugging -->
                <div class="awsds-card">
                    <div class="awsds-card-header">
                        <div class="awsds-card-header-left">
                            <div class="awsds-card-icon" style="background: #f1f5f9; color: #475569;">
                                <span class="dashicons dashicons-admin-tools"></span>
                            </div>
                            <div>
                                <h3 class="awsds-card-title"><?php echo esc_html__('Environment & Developer Tools', 'azan-wholesale-reseller'); ?></h3>
                                <p class="awsds-card-subtitle"><?php echo esc_html__('Manage testing environments and detailed API troubleshooting logs.', 'azan-wholesale-reseller'); ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="awsds-card-body">
                        <!-- Sandbox Manage -->
                        <div class="awsds-switch-item">
                            <div class="awsds-switch-text">
                                <span class="awsds-switch-title">
                                    <?php echo esc_html__('Sandbox Mode (Testing Environment)', 'azan-wholesale-reseller'); ?>
                                    <span class="awsds-pill-mini <?php echo $is_sandbox ? 'pill-amber' : ''; ?>">
                                        <?php echo $is_sandbox ? esc_html__('Active', 'azan-wholesale-reseller') : esc_html__('Disabled', 'azan-wholesale-reseller'); ?>
                                    </span>
                                </span>
                                <p class="awsds-switch-desc"><?php echo esc_html__('Use test API endpoints to simulate order and product sync without processing live transactions.', 'azan-wholesale-reseller'); ?></p>
                            </div>
                            <label class="awsds-switch">
                                <input type="checkbox" name="awsds-sandbox-manage" id="awsds-sandbox-manage" value="1" <?php checked($sandbox_manage, 1); ?>>
                                <span class="awsds-switch-slider"></span>
                            </label>
                        </div>

                        <!-- Debug Manage -->
                        <div class="awsds-switch-item">
                            <div class="awsds-switch-text">
                                <span class="awsds-switch-title"><?php echo esc_html__('System Debug Logging', 'azan-wholesale-reseller'); ?></span>
                                <p class="awsds-switch-desc">
                                    <?php echo esc_html__('Record full HTTP request and response payloads to the database log table for technical troubleshooting.', 'azan-wholesale-reseller'); ?>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=awsds-debug-log')); ?>" style="margin-left: 6px; font-weight: 500;">
                                        <?php echo esc_html__('View Logs →', 'azan-wholesale-reseller'); ?>
                                    </a>
                                </p>
                            </div>
                            <label class="awsds-switch">
                                <input type="checkbox" name="awsds-debug-manage" id="awsds-debug-manage" value="1" <?php checked($debug_manage, 1); ?>>
                                <span class="awsds-switch-slider"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Primary Save Action Bar -->
                <div class="awsds-save-bar">
                    <button type="submit" name="submit" class="button button-primary awsds-btn-save">
                        <span class="dashicons dashicons-saved" style="margin-bottom: 10px; !important;"></span>
                        <?php echo esc_attr__('Save Configuration Changes', 'azan-wholesale-reseller'); ?>
                    </button>
                    <span style="font-size: 12px; color: #64748b;">
                        <?php echo esc_html__('Caches are refreshed immediately after saving.', 'azan-wholesale-reseller'); ?>
                    </span>
                </div>
            </div>

            <!-- Right Sidebar Column (30%) -->
            <div class="awsds-config-sidebar">

                <!-- Sidebar Card 1: Integration Health -->
                <div class="awsds-sidebar-card">
                    <div class="awsds-sidebar-header">
                        <span class="dashicons dashicons-heart" style="color: #dc2626;"></span>
                        <?php echo esc_html__('Integration Health', 'azan-wholesale-reseller'); ?>
                    </div>
                    <div class="awsds-sidebar-body">
                        <ul class="awsds-status-list">
                            <li class="awsds-status-item">
                                <span><?php echo esc_html__('Environment:', 'azan-wholesale-reseller'); ?></span>
                                <span class="awsds-pill-mini <?php echo $is_sandbox ? 'pill-amber' : 'pill-green'; ?>">
                                    <?php echo $is_sandbox ? esc_html__('Sandbox', 'azan-wholesale-reseller') : esc_html__('Live', 'azan-wholesale-reseller'); ?>
                                </span>
                            </li>
                            <li class="awsds-status-item">
                                <span><?php echo esc_html__('Permalinks:', 'azan-wholesale-reseller'); ?></span>
                                <span class="awsds-pill-mini <?php echo $has_permalinks ? 'pill-green' : 'pill-amber'; ?>">
                                    <?php echo $has_permalinks ? esc_html__('Ready', 'azan-wholesale-reseller') : esc_html__('Needs Post name', 'azan-wholesale-reseller'); ?>
                                </span>
                            </li>
                            <li class="awsds-status-item">
                                <span><?php echo esc_html__('WooCommerce:', 'azan-wholesale-reseller'); ?></span>
                                <span class="awsds-pill-mini pill-green"><?php echo esc_html__('Active', 'azan-wholesale-reseller'); ?></span>
                            </li>
                            <li class="awsds-status-item">
                                <span><?php echo esc_html__('Credentials:', 'azan-wholesale-reseller'); ?></span>
                                <span class="awsds-pill-mini <?php echo $is_configured ? 'pill-green' : 'pill-amber'; ?>">
                                    <?php echo $is_configured ? esc_html__('Entered', 'azan-wholesale-reseller') : esc_html__('Pending', 'azan-wholesale-reseller'); ?>
                                </span>
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- Sidebar Card 2: Quick Navigation -->
                <div class="awsds-sidebar-card">
                    <div class="awsds-sidebar-header">
                        <span class="dashicons dashicons-menu-alt"></span>
                        <?php echo esc_html__('Quick Navigation', 'azan-wholesale-reseller'); ?>
                    </div>
                    <div class="awsds-sidebar-body" style="padding: 10px 14px;">
                        <ul class="awsds-sidebar-links">
                            <li>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=awsds-import-product')); ?>">
                                    <span class="dashicons dashicons-download"></span>
                                    <?php echo esc_html__('Import Products', 'azan-wholesale-reseller'); ?>
                                </a>
                            </li>
                            <li>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=awsds-imported-products')); ?>">
                                    <span class="dashicons dashicons-products"></span>
                                    <?php echo esc_html__('Imported Catalog', 'azan-wholesale-reseller'); ?>
                                </a>
                            </li>
                            <li>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=awsds-order-log')); ?>">
                                    <span class="dashicons dashicons-clipboard"></span>
                                    <?php echo esc_html__('Order Management Log', 'azan-wholesale-reseller'); ?>
                                </a>
                            </li>
                            <li>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=awsds-debug-log')); ?>">
                                    <span class="dashicons dashicons-list-view"></span>
                                    <?php echo esc_html__('System Debug Log', 'azan-wholesale-reseller'); ?>
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- Sidebar Card 3: Support & Resources -->
                <div class="awsds-sidebar-card">
                    <div class="awsds-sidebar-header">
                        <span class="dashicons dashicons-info"></span>
                        <?php echo esc_html__('Need Assistance?', 'azan-wholesale-reseller'); ?>
                    </div>
                    <div class="awsds-sidebar-body">
                        <p style="font-size: 12px; color: #64748b; margin: 0 0 12px 0; line-height: 1.5;">
                            <?php echo esc_html__('Having issues connecting your store or need higher API rate limits? Contact Azan Wholesale support.', 'azan-wholesale-reseller'); ?>
                        </p>
                        <a href="https://azanwholesale.com" target="_blank" class="button" style="width: 100%; text-align: center; justify-content: center; display: inline-flex; align-items: center; gap: 4px;">
                            <span class="dashicons dashicons-external" style="font-size: 14px; width: 14px; height: 14px; margin-bottom: 10px;"></span>
                            <?php echo esc_html__('Visit Azan Wholesale', 'azan-wholesale-reseller'); ?>
                        </a>
                    </div>
                </div>

            </div>
        </div>
    </form>
</div>

<?php
// Admin scripts are now properly enqueued via wp_enqueue_script in the main plugin file
?>
