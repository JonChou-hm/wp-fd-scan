<?php

if (!defined('ABSPATH')) {
    exit;
}

/** Template Name: EventQora Payment Process */
get_header();
echo '<div class="evqra-page-chrome">' . wp_kses_post(EVQRA_Core::frontend_navigation()) . '</div>';
$evqra_booking_id = absint(filter_input(INPUT_GET, 'booking_id', FILTER_SANITIZE_NUMBER_INT) ?: 0);
$evqra_payment_token = sanitize_text_field(wp_unslash(filter_input(INPUT_GET, 'evqra_payment_token', FILTER_SANITIZE_SPECIAL_CHARS) ?: ''));
$evqra_is_valid = $evqra_booking_id && $evqra_payment_token && hash_equals(EVQRA_Core::payment_token($evqra_booking_id), $evqra_payment_token) && get_post_type($evqra_booking_id) === 'evqra_booking' && EVQRA_Core::can_access_booking_payment($evqra_booking_id);

if (!$evqra_is_valid) {
    ?>
<main class="evqra-payment-page"><div class="evqra-payment-shell"><div class="evqra-payment-card"><span class="evqra-payment-kicker"><?php esc_html_e('Payment', 'eventqora'); ?></span><h1><?php esc_html_e('Payment link unavailable', 'eventqora'); ?></h1><p><?php esc_html_e('This payment link is invalid or has expired. Please return to your bookings and start payment again.', 'eventqora'); ?></p><a class="evqra-payment-btn evqra-payment-btn--primary" href="<?php echo esc_url(home_url('/my-bookings/')); ?>"><?php esc_html_e('Go to My Bookings', 'eventqora'); ?></a></div></div></main>
    <?php
    get_footer();
    return;
}

$evqra_name = get_post_meta($evqra_booking_id, '_evqra_booking_name', true);
$evqra_email = get_post_meta($evqra_booking_id, '_evqra_booking_email', true);
$evqra_event_id = absint(get_post_meta($evqra_booking_id, '_evqra_booking_event_id', true));
$evqra_ticket = get_post_meta($evqra_booking_id, '_evqra_booking_ticket', true);
$evqra_quantity = absint(get_post_meta($evqra_booking_id, '_evqra_booking_quantity', true));
$evqra_total = (float) get_post_meta($evqra_booking_id, '_evqra_total_price', true);
$evqra_currency = strtoupper(get_post_meta($evqra_booking_id, '_evqra_currency', true) ?: get_option('evqra_currency', 'USD'));
$mode = get_option('evqra_paypal_mode', 'sandbox') === 'live' ? 'live' : 'sandbox';
$evqra_prefix = $mode === 'live' ? 'live' : 'sandbox';
$evqra_client_id = get_option('evqra_paypal_' . $evqra_prefix . '_client_id', '');
$evqra_secret = get_option('evqra_paypal_' . $evqra_prefix . '_secret', '');
$evqra_paypal_enabled = (bool) get_option('evqra_paypal_enabled', 1);
$evqra_selected_gateway = sanitize_key(get_post_meta($evqra_booking_id, '_evqra_payment_gateway', true) ?: 'paypal');
$evqra_stripe_ready = $evqra_selected_gateway === 'stripe' && class_exists('EVQRA_Payment_Handler') && EVQRA_Payment_Handler::is_gateway_ready('stripe');
$evqra_paypal_ready = $evqra_paypal_enabled && (bool) ($evqra_client_id && $evqra_secret);
$evqra_paypal_settings_url = admin_url('edit.php?post_type=evqra_event&page=eventqora-settings&tab=paypal');
$status = sanitize_key(get_post_meta($evqra_booking_id, '_evqra_booking_status', true));
$evqra_nonce = wp_create_nonce('evqra_paypal_' . $evqra_booking_id);
$evqra_back_url = home_url('/my-bookings/');

$evqra_success_url = add_query_arg(['payment' => 'success', 'booking_id' => $evqra_booking_id], $evqra_back_url);
if ($evqra_paypal_ready && !$evqra_stripe_ready) {
    $evqra_paypal_sdk_url = add_query_arg([
        'client-id' => $evqra_client_id,
        'currency' => $evqra_currency,
        'intent' => 'capture',
    ], 'https://www.paypal.com/sdk/js');
    wp_enqueue_script('evqra-paypal-sdk', $evqra_paypal_sdk_url, [], null, true);
    wp_add_inline_script('evqra-paypal-sdk', 'window.EVQRAPayment=' . wp_json_encode([
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'bookingId' => $evqra_booking_id,
        'nonce' => $evqra_nonce,
        'paymentToken' => $evqra_payment_token,
        'successUrl' => $evqra_success_url,
        'genericError' => __('Payment could not be completed. Please try again.', 'eventqora'),
        'serverError' => __('We could not contact the payment server. Please try again or contact the site administrator.', 'eventqora'),
        'retryMessage' => __('A payment request is already being processed. Please wait a moment.', 'eventqora'),
        'capturingMessage' => __('Processing payment…', 'eventqora'),
        'cancelledMessage' => __('Payment was cancelled. Your reservation is still held while it remains within its expiry window.', 'eventqora'),
    ]) . ';', 'after');
}
if ($status === 'pending_payment' && class_exists('EVQRA_Ticket_Reservation')) {
    EVQRA_Ticket_Reservation::expire_due(25);
}

if ($status !== 'pending_payment') {
    ?>
    <main class="evqra-payment-page"><div class="evqra-payment-shell"><div class="evqra-payment-card"><span class="evqra-payment-kicker"><?php esc_html_e('Payment', 'eventqora'); ?></span><h1><?php esc_html_e('No payment is due', 'eventqora'); ?></h1><p><?php esc_html_e('This booking is no longer waiting for payment.', 'eventqora'); ?></p><a class="evqra-payment-btn evqra-payment-btn--primary" href="<?php echo esc_url($evqra_back_url); ?>"><?php esc_html_e('Return to My Bookings', 'eventqora'); ?></a></div></div></main>
    <?php
    get_footer();
    return;
}
?>
<main class="evqra-payment-page" aria-labelledby="evqra-payment-title">
    <div class="evqra-payment-shell">
        <div class="evqra-payment-layout">
            <section class="evqra-payment-card">
                <span class="evqra-payment-kicker"><?php esc_html_e('Secure checkout', 'eventqora'); ?></span>
                <h1 id="evqra-payment-title"><?php esc_html_e('Complete your payment', 'eventqora'); ?></h1>
                <p><?php esc_html_e('Your tickets are temporarily reserved. Complete payment before the reservation expires to confirm your place.', 'eventqora'); ?></p>
                <div class="evqra-payment-method">
                    <div class="evqra-payment-method-head"><div><strong><?php esc_html_e('PayPal', 'eventqora'); ?></strong><p class="evqra-payment-method-caption"><?php esc_html_e('Secure payment handled by PayPal.', 'eventqora'); ?></p></div><span class="evqra-payment-badge"><?php echo esc_html(strtoupper($mode)); ?></span></div>
                    <?php if ($evqra_stripe_ready) : ?>
                        <div class="evqra-stripe-button-container"><?php EVQRA_Payment_Handler::render_gateway_button($evqra_booking_id, $evqra_total, 'stripe'); ?></div>
                        <div class="evqra-payment-secure"><span aria-hidden="true">🔒</span><span><?php esc_html_e('Payment is verified server-side before your booking is confirmed.', 'eventqora'); ?></span></div>
                    <?php elseif ($evqra_paypal_ready) : ?>
                        <div id="evqra-paypal-button-container" class="evqra-paypal-button-container"></div>
                        <p id="evqra-payment-message" class="evqra-payment-message" aria-live="polite"></p>
                        <div class="evqra-payment-secure"><span aria-hidden="true">🔒</span><span><?php esc_html_e('Payment is verified server-side before your booking is confirmed.', 'eventqora'); ?></span></div>
                    <?php else : ?>
                        <div class="evqra-payment-alert" role="status">
                            <span class="evqra-payment-alert-icon" aria-hidden="true">!</span>
                            <div><strong><?php echo esc_html($evqra_paypal_enabled ? __('Online payments need setup', 'eventqora') : __('Online payments are disabled', 'eventqora')); ?></strong><p><?php echo esc_html($evqra_paypal_enabled ? __('PayPal is not configured for this site yet. A site administrator must add the correct PayPal credentials and save the settings before a paid booking can be completed.', 'eventqora') : __('PayPal payments are currently disabled by the site administrator.', 'eventqora')); ?></p>
                            <?php if (current_user_can('manage_options')) : ?><a class="evqra-payment-admin-link" href="<?php echo esc_url($evqra_paypal_settings_url); ?>"><?php esc_html_e('Open PayPal settings', 'eventqora'); ?> →</a><?php else : ?><p class="evqra-payment-help"><?php esc_html_e('Please contact the site administrator to enable and configure online payments.', 'eventqora'); ?></p><?php endif; ?></div>
                        </div>
                    <?php endif; ?>
                </div>
                <a class="evqra-payment-back" href="<?php echo esc_url($evqra_back_url); ?>">← <?php esc_html_e('Back to My Bookings', 'eventqora'); ?></a>
            </section>

            <aside class="evqra-payment-summary">
                <div class="evqra-payment-summary-top"><div><span><?php esc_html_e('Order summary', 'eventqora'); ?></span></div><span>#<?php echo esc_html($evqra_booking_id); ?></span></div>
                <div class="evqra-payment-total"><?php echo esc_html(strtoupper($evqra_currency) . ' ' . number_format($evqra_total, 2)); ?></div>
                <dl>
                    <div class="evqra-payment-detail"><dt><?php esc_html_e('Event', 'eventqora'); ?></dt><dd><?php echo esc_html(get_the_title($evqra_event_id)); ?></dd></div>
                    <div class="evqra-payment-detail"><dt><?php esc_html_e('Ticket', 'eventqora'); ?></dt><dd><?php echo esc_html($evqra_ticket); ?></dd></div>
                    <div class="evqra-payment-detail"><dt><?php esc_html_e('Quantity', 'eventqora'); ?></dt><dd><?php echo esc_html($evqra_quantity); ?></dd></div>
                    <div class="evqra-payment-detail"><dt><?php esc_html_e('Customer', 'eventqora'); ?></dt><dd><?php echo esc_html($evqra_name); ?></dd></div>
                    <div class="evqra-payment-detail"><dt><?php esc_html_e('Email', 'eventqora'); ?></dt><dd><?php echo esc_html($evqra_email); ?></dd></div>
                </dl>
                <p class="evqra-payment-footer-note"><?php esc_html_e('Your reservation remains held while payment is being completed. If payment is not completed, the reservation will expire and inventory will be released.', 'eventqora'); ?></p>
            </aside>
        </div>
    </div>
</main>
<?php get_footer(); ?>

