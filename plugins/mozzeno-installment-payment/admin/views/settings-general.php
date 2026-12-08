<?php
/**
 * General Settings Tab
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!current_user_can('manage_woocommerce')) {
    wp_die(esc_html__('Unauthorized access', 'mozzeno-installment-payment'));
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file included in a method scope; variables are local, not global.
$branch_id = get_option('mozzeno_branch_id', '');
$webhook_secret = get_option('mozzeno_webhook_secret', '');
$live_mode = get_option('mozzeno_live_mode', '0');
$payment_enabled = get_option('mozzeno_payment_method_enabled', '1');
$product_widget = get_option('mozzeno_product_widget_enabled', '1');
$basket_widget = get_option('mozzeno_basket_widget_enabled', '1');
$show_payment_info = get_option('mozzeno_show_payment_info', '1');
$webhook_url = home_url('/wc-api/mozzeno_webhook');

$order_status_choices = class_exists('Mozzeno_Gateway') ? Mozzeno_Gateway::get_order_status_choices_for_settings() : array('processing' => esc_html__('Processing', 'mozzeno-installment-payment'));
$shipment_notify_selected = get_option('mozzeno_shipment_notify_statuses', false);
if ($shipment_notify_selected === false || !is_array($shipment_notify_selected)) {
    $shipment_notify_selected = class_exists('Mozzeno_Gateway')
        ? Mozzeno_Gateway::get_shipment_notify_statuses()
        : array('processing');
}
?>

<form method="post" action="options.php">
    <?php settings_fields('mozzeno_general_settings'); ?>
    
    <table class="form-table">
        <tbody>
            <!-- Environment -->
            <tr>
                <th scope="row">
                    <label for="mozzeno_live_mode"><?php esc_html_e('Production mode', 'mozzeno-installment-payment'); ?></label>
                </th>
                <td>
                    <label class="mozzeno-toggle-switch">
                        <input type="checkbox" name="mozzeno_live_mode" id="mozzeno_live_mode" value="1" <?php checked($live_mode, '1'); ?>>
                        <span class="mozzeno-toggle-slider"></span>
                        <span class="mozzeno-toggle-label">
                            <?php echo $live_mode === '1' ? esc_html__('Production', 'mozzeno-installment-payment') : esc_html__('Sandbox (Test)', 'mozzeno-installment-payment'); ?>
                        </span>
                    </label>
                    <p class="description">
                        <?php esc_html_e('Use Sandbox to test with fake data. Switch to Production to go live.', 'mozzeno-installment-payment'); ?>
                    </p>
                    <div id="environment-badge" class="mozzeno-environment-badge">
                        <span class="badge <?php echo $live_mode === '1' ? 'badge-production' : 'badge-sandbox'; ?>">
                            <?php echo $live_mode === '1' ? esc_html__('PRODUCTION', 'mozzeno-installment-payment') : esc_html__('SANDBOX (TEST)', 'mozzeno-installment-payment'); ?>
                        </span>
                    </div>
                </td>
            </tr>
            
            <!-- Enable Payment Method -->
            <tr>
                <th scope="row">
                    <label for="mozzeno_payment_method_enabled"><?php esc_html_e('Enable mozzeno', 'mozzeno-installment-payment'); ?></label>
                </th>
                <td>
                    <label class="mozzeno-toggle-switch">
                        <input type="checkbox" name="mozzeno_payment_method_enabled" id="mozzeno_payment_method_enabled" value="1" <?php checked($payment_enabled, '1'); ?>>
                        <span class="mozzeno-toggle-slider"></span>
                        <span class="mozzeno-toggle-label">
                            <?php echo $payment_enabled === '1' ? esc_html__('Enabled', 'mozzeno-installment-payment') : esc_html__('Disabled', 'mozzeno-installment-payment'); ?>
                        </span>
                    </label>
                    <p class="description">
                        <?php esc_html_e('Enable mozzeno as a payment method in your store. Required to display this financing option.', 'mozzeno-installment-payment'); ?>
                    </p>
                </td>
            </tr>
            
            <!-- Branch ID -->
            <tr>
                <th scope="row">
                    <label for="mozzeno_branch_id"><?php esc_html_e('Branch ID', 'mozzeno-installment-payment'); ?> <span class="required">*</span></label>
                </th>
                <td>
                    <input type="text" name="mozzeno_branch_id" id="mozzeno_branch_id" value="<?php echo esc_attr($branch_id); ?>" class="regular-text" required>
                    <p class="description">
                        <?php esc_html_e('Your unique mozzeno merchant identifier. Provided in your mozzeno dashboard.', 'mozzeno-installment-payment'); ?>
                    </p>
                </td>
            </tr>
        </tbody>
    </table>
    
    <h2><?php esc_html_e('Webhook Configuration', 'mozzeno-installment-payment'); ?></h2>
    
    <table class="form-table">
        <tbody>
            <!-- Webhook URL -->
            <tr>
                <th scope="row">
                    <label><?php esc_html_e('Webhook URL', 'mozzeno-installment-payment'); ?></label>
                </th>
                <td>
                    <input type="text" value="<?php echo esc_url($webhook_url); ?>" class="large-text" readonly onclick="this.select();">
                    <p class="description">
                        <?php esc_html_e('Copy this URL and configure it in your mozzeno dashboard to receive payment notifications.', 'mozzeno-installment-payment'); ?>
                    </p>
                </td>
            </tr>
            
            <!-- Webhook Secret -->
            <tr>
                <th scope="row">
                    <label for="mozzeno_webhook_secret"><?php esc_html_e('Webhook Secret', 'mozzeno-installment-payment'); ?></label>
                </th>
                <td>
                    <div class="mozzeno-webhook-secret-field">
                        <input type="text" name="mozzeno_webhook_secret" id="mozzeno_webhook_secret" value="<?php echo esc_attr($webhook_secret); ?>" class="regular-text" readonly onclick="this.select();">
                        <button type="button" class="button" id="mozzeno-regenerate-secret">
                            <?php esc_html_e('Regenerate', 'mozzeno-installment-payment'); ?>
                        </button>
                    </div>
                    <p class="description">
                        <?php esc_html_e('Used to verify webhook authenticity. Copy this to your mozzeno dashboard.', 'mozzeno-installment-payment'); ?>
                    </p>
                </td>
            </tr>
        </tbody>
    </table>

    <h2><?php esc_html_e('Orders & Mozzeno API', 'mozzeno-installment-payment'); ?></h2>

    <table class="form-table">
        <tbody>
            <tr>
                <th scope="row">
                    <label for="mozzeno_shipment_notify_statuses"><?php esc_html_e('Order status triggering shipment notification to Mozzeno', 'mozzeno-installment-payment'); ?></label>
                </th>
                <td>
                    <select name="mozzeno_shipment_notify_statuses[]" id="mozzeno_shipment_notify_statuses" class="mozzeno-select2" multiple="multiple" style="min-width: 350px;">
                        <?php foreach ($order_status_choices as $slug => $label) : ?>
                            <option value="<?php echo esc_attr($slug); ?>" <?php selected(in_array($slug, $shipment_notify_selected, true), true); ?>>
                                <?php echo esc_html($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description">
                        <?php esc_html_e('This status will notify Mozzeno that the order has been shipped. This is required to finalize the payment. Default: Processing.', 'mozzeno-installment-payment'); ?>
                    </p>
                </td>
            </tr>
        </tbody>
    </table>
    
    <h2><?php esc_html_e('Widget Configuration', 'mozzeno-installment-payment'); ?></h2>
    
    <table class="form-table">
        <tbody>
            <!-- Product Widget -->
            <tr>
                <th scope="row">
                    <label for="mozzeno_product_widget_enabled"><?php esc_html_e('Product page widget', 'mozzeno-installment-payment'); ?></label>
                </th>
                <td>
                    <label class="mozzeno-toggle-switch">
                        <input type="checkbox" name="mozzeno_product_widget_enabled" id="mozzeno_product_widget_enabled" value="1" <?php checked($product_widget, '1'); ?>>
                        <span class="mozzeno-toggle-slider"></span>
                        <span class="mozzeno-toggle-label">
                            <?php echo $product_widget === '1' ? esc_html__('Enabled', 'mozzeno-installment-payment') : esc_html__('Disabled', 'mozzeno-installment-payment'); ?>
                        </span>
                    </label>
                    <p class="description">
                        <?php esc_html_e('Display financing simulation on product pages.', 'mozzeno-installment-payment'); ?>
                    </p>
                </td>
            </tr>
            
            <!-- Cart Widget -->
            <tr>
                <th scope="row">
                    <label for="mozzeno_basket_widget_enabled"><?php esc_html_e('Cart page widget', 'mozzeno-installment-payment'); ?></label>
                </th>
                <td>
                    <label class="mozzeno-toggle-switch">
                        <input type="checkbox" name="mozzeno_basket_widget_enabled" id="mozzeno_basket_widget_enabled" value="1" <?php checked($basket_widget, '1'); ?>>
                        <span class="mozzeno-toggle-slider"></span>
                        <span class="mozzeno-toggle-label">
                            <?php echo $basket_widget === '1' ? esc_html__('Enabled', 'mozzeno-installment-payment') : esc_html__('Disabled', 'mozzeno-installment-payment'); ?>
                        </span>
                    </label>
                    <p class="description">
                        <?php esc_html_e('Show payment options in cart/checkout.', 'mozzeno-installment-payment'); ?>
                    </p>
                </td>
            </tr>
            
            <!-- Payment Info -->
            <tr>
                <th scope="row">
                    <label for="mozzeno_show_payment_info"><?php esc_html_e('Payment page widget', 'mozzeno-installment-payment'); ?></label>
                </th>
                <td>
                    <label class="mozzeno-toggle-switch">
                        <input type="checkbox" name="mozzeno_show_payment_info" id="mozzeno_show_payment_info" value="1" <?php checked($show_payment_info, '1'); ?>>
                        <span class="mozzeno-toggle-slider"></span>
                        <span class="mozzeno-toggle-label">
                            <?php echo $show_payment_info === '1' ? esc_html__('Enabled', 'mozzeno-installment-payment') : esc_html__('Disabled', 'mozzeno-installment-payment'); ?>
                        </span>
                    </label>
                    <p class="description">
                        <?php esc_html_e('Display additional details during checkout.', 'mozzeno-installment-payment'); ?>
                    </p>
                </td>
            </tr>
        </tbody>
    </table>
    
    <div class="mozzeno-dashboard-link">
        <div class="notice notice-info inline">
            <p>
                <strong><?php esc_html_e('Access the mozzeno platform configuration page', 'mozzeno-installment-payment'); ?></strong><br>
                <?php
                $lang = substr(get_locale(), 0, 2);
                $dashboard_url = 'https://mozzeno.com/wooCommerce/' . $lang;
                if (!empty($branch_id)) {
                    $dashboard_url .= '?' . urlencode($branch_id);
                }
                ?>
                <a href="<?php echo esc_url($dashboard_url); ?>" target="_blank" class="button button-secondary">
                    <?php esc_html_e('Access your mozzeno dashboard', 'mozzeno-installment-payment'); ?>
                </a>
            </p>
        </div>
    </div>
    
    <?php submit_button(); ?>
</form>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
