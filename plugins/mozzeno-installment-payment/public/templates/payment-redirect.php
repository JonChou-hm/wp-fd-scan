<?php
/**
 * Mozzeno Payment Redirect Template
 *
 * Variables injected from handle_payment_redirect():
 * $mozzeno_order_reference, $mozzeno_total, $mozzeno_order
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo esc_html(get_bloginfo('name')); ?> - <?php esc_html_e('Payment', 'mozzeno-installment-payment'); ?></title>
    <?php wp_print_styles('mozzeno-redirect'); ?>
</head>
<body>

<div class="redirect-container">
    <h2>🚀 <?php esc_html_e('Financing with mozzeno.', 'mozzeno-installment-payment'); ?></h2>
    <p class="redirect-description">
        <?php esc_html_e('You are invited to submit your credit application in just a few minutes with mozzeno.', 'mozzeno-installment-payment'); ?>
    </p>

    <div class="order-details">
        <p class="order-detail-item">
            <span class="detail-icon">🔹</span>
            <strong><?php esc_html_e('Order:', 'mozzeno-installment-payment'); ?></strong>
            <?php echo esc_html($mozzeno_order_reference); ?>
        </p>
        <p class="order-detail-item">
            <span class="detail-icon">🔹</span>
            <strong><?php esc_html_e('Amount:', 'mozzeno-installment-payment'); ?></strong>
            <?php echo wp_kses_post(wc_price($mozzeno_total)); ?>
        </p>
    </div>

    <div class="mozzeno-widget-container" id="mozzeno-redirect-widget">
        <button type="button" class="mozzeno-payment-btn" id="mozzeno-btn">
            <img src="<?php echo esc_url(MOZZENO_PLUGIN_URL . 'assets/logo.png'); ?>" alt="mozzeno" width="24" height="24" class="mozzeno-widget-logo">
            <?php esc_html_e('Pay with mozzeno', 'mozzeno-installment-payment'); ?>
        </button>
    </div>

    <p class="mozzeno-help-text">
        <span class="help-icon">⏱</span>
        <?php esc_html_e('Redirection is automatic. If nothing happens, click below to start your credit application again.', 'mozzeno-installment-payment'); ?>
    </p>

    <div class="mozzeno-buttons">
        <button type="button" class="btn btn-primary mozzeno-manual-trigger" onclick="document.getElementById('mozzeno-btn').click();">
            ➔ <?php esc_html_e('Continue to mozzeno', 'mozzeno-installment-payment'); ?>
        </button>
        <a href="<?php echo esc_url(wc_get_account_endpoint_url('orders')); ?>" class="btn btn-secondary">
            📋 <?php esc_html_e('View my orders', 'mozzeno-installment-payment'); ?>
        </a>
    </div>
</div>

<?php wp_print_scripts('mozzeno-redirect'); ?>

</body>
</html>
