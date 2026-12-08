<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Template Name: My Bookings
 * Description: EventQora customer booking dashboard.
 */

if (!is_user_logged_in()) {
    wp_safe_redirect(wp_login_url(get_permalink()));
    exit;
}

get_header();

$evqra_current_user_id = get_current_user_id();
$current_user = wp_get_current_user();
$evqra_cancel_msg = '';
$evqra_cancel_type = 'success';

$evqra_request_method = strtoupper(sanitize_text_field(wp_unslash(filter_input(INPUT_SERVER, 'REQUEST_METHOD', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')));
if ($evqra_request_method === 'POST') {
    $evqra_booking_id = absint(filter_input(INPUT_POST, 'evqra_cancel_booking_id', FILTER_SANITIZE_NUMBER_INT) ?: 0);
    if (!$evqra_booking_id) {
        $evqra_booking_id = 0;
    }
    if (!$evqra_booking_id) {
        $evqra_cancel_msg = __('Invalid booking request.', 'eventqora');
        $evqra_cancel_type = 'error';
    }
    $evqra_nonce = filter_input(INPUT_POST, 'evqra_cancel_booking_nonce', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';

    if (!wp_verify_nonce($evqra_nonce, 'evqra_cancel_booking_action')) {
        $evqra_cancel_msg = __('Your session could not be verified. Please refresh the page and try again.', 'eventqora');
        $evqra_cancel_type = 'error';
    } else {
        $evqra_booking_post = get_post($evqra_booking_id);
        $evqra_owner_id = absint(get_post_meta($evqra_booking_id, '_evqra_booking_user_id', true));

        if (!$evqra_booking_post || $evqra_booking_post->post_type !== 'evqra_booking' || $evqra_owner_id !== $evqra_current_user_id) {
            $evqra_cancel_msg = __('You are not allowed to cancel this booking.', 'eventqora');
            $evqra_cancel_type = 'error';
        } else {
            $status = sanitize_key(get_post_meta($evqra_booking_id, '_evqra_booking_status', true));
            if (in_array($status, ['cancelled', 'expired', 'refunded'], true)) {
                $evqra_cancel_msg = __('This booking is already closed and cannot be cancelled again.', 'eventqora');
                $evqra_cancel_type = 'error';
            } else {
                if (class_exists('EVQRA_Ticket_Reservation') && $status === 'pending_payment') {
                    EVQRA_Ticket_Reservation::release($evqra_booking_id, EVQRA_Ticket_Reservation::CANCELLED);
                    update_post_meta($evqra_booking_id, '_evqra_payment_status', 'cancelled');
                } elseif ($status === 'pending_payment') {
                    $evqra_inventory_id = absint(get_post_meta($evqra_booking_id, '_evqra_booking_inventory_id', true));
                    $evqra_quantity = absint(get_post_meta($evqra_booking_id, '_evqra_booking_quantity', true));
                    if (class_exists('EVQRA_Ticket_Reservation') && EVQRA_Ticket_Reservation::has_active($evqra_booking_id)) {
                        EVQRA_Ticket_Reservation::release_all($evqra_booking_id);
                    } elseif ($evqra_inventory_id && $evqra_quantity && class_exists('EVQRA_Ticket_Inventory')) {
                        EVQRA_Ticket_Inventory::release($evqra_inventory_id, $evqra_quantity);
                    }
                    update_post_meta($evqra_booking_id, '_evqra_payment_status', 'cancelled');
                }
                update_post_meta($evqra_booking_id, '_evqra_booking_status', 'cancelled');
                update_post_meta($evqra_booking_id, '_evqra_cancelled_at', current_time('mysql'));
                delete_post_meta($evqra_booking_id, '_evqra_reservation_expires_at');
                $evqra_cancel_msg = __('Booking cancelled successfully. Your place has been released.', 'eventqora');
            }
        }
    }
}

$evqra_booking_posts = get_posts([
    'post_type'      => 'evqra_booking',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'orderby'        => 'date',
    'order'          => 'DESC',
    'meta_query'     => [[
        'key'     => '_evqra_booking_user_id',
        'value'   => $evqra_current_user_id,
        'compare' => '=',
        'type'    => 'NUMERIC',
    ]],
]);

$evqra_active_bookings = [];
$evqra_upcoming_bookings = [];
$evqra_cancelled_bookings = [];
$evqra_total_spent = 0.0;
$evqra_pending_payment_count = 0;
$evqra_confirmed_count = 0;

$evqra_site_tz = wp_timezone();
$evqra_now = new DateTimeImmutable('now', $evqra_site_tz);

foreach ($evqra_booking_posts as $evqra_booking) {
    $evqra_booking_id = $evqra_booking->ID;
    $evqra_event_id = absint(get_post_meta($evqra_booking_id, '_evqra_booking_event_id', true));
    $evqra_event = $evqra_event_id ? get_post($evqra_event_id) : null;
    $status = sanitize_key(get_post_meta($evqra_booking_id, '_evqra_booking_status', true) ?: 'pending');
    $evqra_payment_status = sanitize_key(get_post_meta($evqra_booking_id, '_evqra_payment_status', true) ?: 'pending');
    $evqra_quantity = max(1, absint(get_post_meta($evqra_booking_id, '_evqra_booking_quantity', true)));
    $evqra_total = (float) get_post_meta($evqra_booking_id, '_evqra_total_price', true);
    $evqra_currency = strtoupper(sanitize_text_field(get_post_meta($evqra_booking_id, '_evqra_currency', true) ?: get_option('evqra_currency', 'USD')));
    $evqra_ticket_title = sanitize_text_field(get_post_meta($evqra_booking_id, '_evqra_booking_ticket_title', true));
    $evqra_booking_items = class_exists('EVQRA_Booking_Item_Manager') ? EVQRA_Booking_Item_Manager::get_by_booking($evqra_booking_id) : [];
    $evqra_attendee_count = class_exists('EVQRA_Attendee_Manager') ? count(EVQRA_Attendee_Manager::get_by_booking($evqra_booking_id)) : 0;
    $evqra_event_start = $evqra_event_id && class_exists('EVQRA_Core') ? EVQRA_Core::event_datetime($evqra_event_id, 'start') : null;
    $evqra_event_end = $evqra_event_id && class_exists('EVQRA_Core') ? EVQRA_Core::event_datetime($evqra_event_id, 'end') : null;
    $evqra_event_url = $evqra_event ? get_permalink($evqra_event_id) : '';
    $evqra_event_image = $evqra_event && has_post_thumbnail($evqra_event_id) ? get_the_post_thumbnail_url($evqra_event_id, 'medium_large') : '';
    $evqra_created_at = get_post_time('U', true, $evqra_booking_id);
    $evqra_expires_at = get_post_meta($evqra_booking_id, '_evqra_reservation_expires_at', true);
    $evqra_expires_ts = $evqra_expires_at ? strtotime($evqra_expires_at . ' UTC') : false;
    $evqra_is_closed = in_array($status, ['cancelled', 'expired', 'refunded'], true);
    $evqra_is_upcoming = $evqra_event_start instanceof DateTimeInterface && $evqra_event_start >= $evqra_now && !$evqra_is_closed;

    if ($status === 'confirmed') {
        ++$evqra_confirmed_count;
        $evqra_total_spent += $evqra_total;
    }
    if ($status === 'pending_payment') {
        ++$evqra_pending_payment_count;
    }

    $evqra_item = [
        'id' => $evqra_booking_id,
        'event_id' => $evqra_event_id,
        'event' => $evqra_event,
        'event_url' => $evqra_event_url,
        'event_image' => $evqra_event_image,
        'event_start' => $evqra_event_start,
        'event_end' => $evqra_event_end,
        'status' => $status,
        'payment_status' => $evqra_payment_status,
        'ticket_title' => $evqra_ticket_title,
        'booking_items' => $evqra_booking_items,
        'quantity' => $evqra_quantity,
        'attendee_count' => $evqra_attendee_count,
        'total' => $evqra_total,
        'currency' => $evqra_currency,
        'created_at' => $evqra_created_at,
        'expires_ts' => $evqra_expires_ts,
    ];

    if ($evqra_is_closed) {
        $evqra_cancelled_bookings[] = $evqra_item;
    } else {
        $evqra_active_bookings[] = $evqra_item;
        if ($evqra_is_upcoming) {
            $evqra_upcoming_bookings[] = $evqra_item;
        }
    }
}

$evqra_payment_mode = get_option('evqra_paypal_mode', 'sandbox') === 'live' ? 'live' : 'sandbox';
$evqra_payment_prefix = $evqra_payment_mode === 'live' ? 'live' : 'sandbox';
$evqra_paypal_ready = (bool) (get_option('evqra_paypal_' . $evqra_payment_prefix . '_client_id', '') && get_option('evqra_paypal_' . $evqra_payment_prefix . '_secret', ''));

$evqra_format_booking_status = static function ($status) {
    $map = [
        'confirmed' => __('Confirmed', 'eventqora'),
        'pending_payment' => __('Payment pending', 'eventqora'),
        'cancelled' => __('Cancelled', 'eventqora'),
        'expired' => __('Expired', 'eventqora'),
        'refunded' => __('Refunded', 'eventqora'),
        'pending' => __('Pending', 'eventqora'),
    ];
    return $map[$status] ?? ucwords(str_replace('_', ' ', $status));
};

$evqra_format_money = static function ($amount, $evqra_currency) {
    return strtoupper($evqra_currency) . ' ' . number_format((float) $amount, 2);
};

$evqra_render_booking_card = static function (array $evqra_item) use ($evqra_format_booking_status, $evqra_format_money, $evqra_paypal_ready) {
    $evqra_booking_id = (int) $evqra_item['id'];
    $status = $evqra_item['status'];
    $evqra_payment_status = $evqra_item['payment_status'];
    $event_title = $evqra_item['event'] ? $evqra_item['event']->post_title : __('Event no longer available', 'eventqora');
    $evqra_event_start = $evqra_item['event_start'];
    $status_class = 'is-' . sanitize_html_class($status);
    $is_paid = $evqra_payment_status === 'paid' && (float) $evqra_item['total'] > 0;
    $display_status = ($status === 'confirmed' && $is_paid) ? __('Payment completed', 'eventqora') : (($status === 'pending_payment' && $is_paid) ? __('Payment received — confirmation pending', 'eventqora') : $evqra_format_booking_status($status));
    $payment_url = '';
    if ($status === 'pending_payment' && !$is_paid && $evqra_paypal_ready) {
        $payment_page_id = absint(get_option('evqra_payment_page_id'));
        $payment_url = $payment_page_id ? get_permalink($payment_page_id) : home_url('/payment-process/');
        $payment_url = add_query_arg([
            'evqra_process_payment' => 'yes',
            'booking_id' => $evqra_booking_id,
            'gateway' => 'paypal',
            'evqra_payment_token' => class_exists('EVQRA_Core') ? EVQRA_Core::payment_token($evqra_booking_id) : '',
        ], $payment_url);
    }
    ?>
    <article class="evqra-dashboard-booking-card">
        <a class="evqra-dashboard-booking-media" href="<?php echo esc_url($evqra_item['event_url'] ?: '#'); ?>" aria-label="<?php /* translators: %s is the event title. */ echo esc_attr(sprintf(__('View %s', 'eventqora'), $event_title)); ?>">
            <?php if ($evqra_item['event_image']) : ?>
                <img src="<?php echo esc_url($evqra_item['event_image']); ?>" alt="" loading="lazy" />
            <?php else : ?>
                <span class="evqra-dashboard-booking-placeholder" aria-hidden="true">✦</span>
            <?php endif; ?>
        </a>
        <div class="evqra-dashboard-booking-body">
            <div class="evqra-dashboard-booking-topline">
                <span class="evqra-dashboard-status <?php echo esc_attr($status_class); ?>"><?php echo esc_html($display_status); ?></span>
                <span class="evqra-dashboard-booking-id">#<?php echo esc_html($evqra_booking_id); ?></span>
            </div>
            <h3><a href="<?php echo esc_url($evqra_item['event_url'] ?: '#'); ?>"><?php echo esc_html($event_title); ?></a></h3>
            <div class="evqra-dashboard-booking-meta">
                <?php if ($evqra_event_start) : ?><span>◷ <?php echo esc_html(wp_date(get_option('date_format'), $evqra_event_start->getTimestamp(), class_exists('EVQRA_Core') ? EVQRA_Core::event_timezone($evqra_item['event_id']) : wp_timezone())); ?></span><?php endif; ?>
                <?php if (!empty($evqra_item['booking_items'])) : ?><span>🎟 <?php echo esc_html(implode(' · ', array_map(static function($line){ return $line->ticket_name . ' × ' . (int)$line->quantity; }, $evqra_item['booking_items']))); ?></span><?php else : ?><span>🎟 <?php echo esc_html($evqra_item['ticket_title'] ?: __('Ticket', 'eventqora')); ?> × <?php echo esc_html($evqra_item['quantity']); ?></span><?php endif; ?>
                <?php if ($evqra_item['attendee_count']) : ?>
                    <?php /* translators: %d is the number of attendees. */ ?><span>👥 <?php echo esc_html(sprintf(_n('%d attendee', '%d attendees', $evqra_item['attendee_count'], 'eventqora'), $evqra_item['attendee_count'])); ?></span><?php endif; ?>
                <span>◆ <?php echo esc_html($evqra_format_money($evqra_item['total'], $evqra_item['currency'])); ?></span>
            </div>
            <p class="evqra-dashboard-booking-created"><?php /* translators: %s is the booking date. */ echo esc_html(sprintf(__('Booked %s', 'eventqora'), wp_date(get_option('date_format'), $evqra_item['created_at'], wp_timezone()))); ?></p>
            <div class="evqra-dashboard-booking-actions">
                <?php if ($evqra_item['event_url']) : ?><a class="evqra-dashboard-btn evqra-dashboard-btn--secondary" href="<?php echo esc_url($evqra_item['event_url']); ?>"><?php esc_html_e('View event', 'eventqora'); ?></a><?php endif; ?>
                <?php if ($payment_url) : ?><a class="evqra-dashboard-btn evqra-dashboard-btn--primary" href="<?php echo esc_url($payment_url); ?>"><?php esc_html_e('Complete payment', 'eventqora'); ?></a><?php endif; ?>
                <?php if ($status === 'pending_payment' && !$evqra_paypal_ready) : ?><span class="evqra-dashboard-payment-note"><?php esc_html_e('Payment is not configured yet.', 'eventqora'); ?></span><?php endif; ?>
                <?php if (in_array($status, ['confirmed', 'pending_payment'], true)) : ?>
                    <form method="post" action="" class="evqra-dashboard-cancel-form" data-evqra-cancel-form>
                        <input type="hidden" name="evqra_cancel_booking_id" value="<?php echo esc_attr($evqra_booking_id); ?>" />
                        <?php wp_nonce_field('evqra_cancel_booking_action', 'evqra_cancel_booking_nonce'); ?>
                        <button class="evqra-dashboard-btn evqra-dashboard-btn--ghost-danger" type="submit"><?php esc_html_e('Cancel', 'eventqora'); ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </article>
    <?php
};
?>

<?php echo '<div class="evqra-page-chrome">' . wp_kses_post(wp_kses_post(EVQRA_Core::frontend_navigation())) . '</div>'; ?>
<main class="evqra-my-bookings-page" aria-labelledby="evqra-my-bookings-title">
    <div class="evqra-my-bookings-shell">
        <section class="evqra-dashboard-hero">
            <div class="evqra-dashboard-hero-copy">
                <span class="evqra-dashboard-eyebrow"><?php esc_html_e('Your EventQora account', 'eventqora'); ?></span>

                <h1 id="evqra-my-bookings-title"><?php /* translators: %s is the customer's display name. */ echo esc_html(sprintf(__('Welcome back, %s', 'eventqora'), $current_user->display_name ?: $current_user->user_login)); ?></h1>
                <p><?php esc_html_e('Keep every reservation, ticket and upcoming experience in one beautiful place.', 'eventqora'); ?></p>
            </div>
            <div class="evqra-dashboard-hero-art" aria-hidden="true"><span></span><span></span><span></span></div>
        </section>

        <?php if ($evqra_cancel_msg) : ?>
            <div class="evqra-dashboard-alert <?php echo esc_attr('is-' . $evqra_cancel_type); ?>" role="status"><?php echo esc_html($evqra_cancel_msg); ?></div>
        <?php endif; ?>

        <?php
        $evqra_success_booking_id = absint($_GET['booking_id'] ?? 0);
        $evqra_show_payment_success = false;
        if ($evqra_success_booking_id && sanitize_key(wp_unslash($_GET['payment'] ?? '')) === 'success') {
            $evqra_success_owner = absint(get_post_meta($evqra_success_booking_id, '_evqra_booking_user_id', true));
            $evqra_success_status = sanitize_key(get_post_meta($evqra_success_booking_id, '_evqra_booking_status', true));
            $evqra_success_payment_status = sanitize_key(get_post_meta($evqra_success_booking_id, '_evqra_payment_status', true));
            $evqra_show_payment_success = $evqra_success_owner === $evqra_current_user_id && $evqra_success_status === 'confirmed' && $evqra_success_payment_status === 'paid';
        }
        ?>
        <?php if ($evqra_show_payment_success) : ?>

            <div class="evqra-dashboard-alert is-success" role="status"><?php /* translators: %d is the booking ID. */ echo esc_html(sprintf(__('Payment completed successfully for booking #%d. Your booking is confirmed.', 'eventqora'), $evqra_success_booking_id)); ?></div>
        <?php endif; ?>

        <section class="evqra-dashboard-stats" aria-label="<?php esc_attr_e('Booking summary', 'eventqora'); ?>">
            <div class="evqra-dashboard-stat"><span class="evqra-dashboard-stat-icon">◷</span><div><strong><?php echo esc_html(number_format_i18n(count($evqra_upcoming_bookings))); ?></strong><span><?php esc_html_e('Upcoming', 'eventqora'); ?></span></div></div>
            <div class="evqra-dashboard-stat"><span class="evqra-dashboard-stat-icon">✓</span><div><strong><?php echo esc_html(number_format_i18n($evqra_confirmed_count)); ?></strong><span><?php esc_html_e('Confirmed', 'eventqora'); ?></span></div></div>
            <div class="evqra-dashboard-stat"><span class="evqra-dashboard-stat-icon">⌛</span><div><strong><?php echo esc_html(number_format_i18n($evqra_pending_payment_count)); ?></strong><span><?php esc_html_e('Awaiting payment', 'eventqora'); ?></span></div></div>
            <div class="evqra-dashboard-stat"><span class="evqra-dashboard-stat-icon">◆</span><div><strong><?php echo esc_html($evqra_format_money($evqra_total_spent, get_option('evqra_currency', 'USD'))); ?></strong><span><?php esc_html_e('Confirmed spend', 'eventqora'); ?></span></div></div>
        </section>

        <div class="evqra-dashboard-layout">
            <aside class="evqra-dashboard-nav" aria-label="<?php esc_attr_e('Account navigation', 'eventqora'); ?>">
                <div class="evqra-dashboard-profile-mini">
                    <div class="evqra-dashboard-avatar"><?php echo esc_html(strtoupper(function_exists('mb_substr') ? mb_substr($current_user->display_name ?: $current_user->user_login, 0, 1) : substr($current_user->display_name ?: $current_user->user_login, 0, 1))); ?></div>
                    <div><strong><?php echo esc_html($current_user->display_name ?: $current_user->user_login); ?></strong><span><?php echo esc_html($current_user->user_email); ?></span></div>
                </div>
                <button type="button" class="evqra-dashboard-tab is-active" data-tab="upcoming"><span>◷</span><?php esc_html_e('Upcoming', 'eventqora'); ?><b><?php echo esc_html(count($evqra_upcoming_bookings)); ?></b></button>
                <button type="button" class="evqra-dashboard-tab" data-tab="all"><span>▤</span><?php esc_html_e('All bookings', 'eventqora'); ?><b><?php echo esc_html(count($evqra_active_bookings)); ?></b></button>
                <button type="button" class="evqra-dashboard-tab" data-tab="cancelled"><span>×</span><?php esc_html_e('Past & cancelled', 'eventqora'); ?><b><?php echo esc_html(count($evqra_cancelled_bookings)); ?></b></button>
                <button type="button" class="evqra-dashboard-tab" data-tab="account"><span>◎</span><?php esc_html_e('Account', 'eventqora'); ?></button>
                <a class="evqra-dashboard-logout" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>"><?php esc_html_e('Sign out', 'eventqora'); ?> <span>↗</span></a>
            </aside>

            <div class="evqra-dashboard-panels">
                <section class="evqra-dashboard-panel is-active" data-panel="upcoming" aria-labelledby="evqra-upcoming-title">
                    <div class="evqra-dashboard-panel-head"><div><span><?php esc_html_e('Your next experiences', 'eventqora'); ?></span><h2 id="evqra-upcoming-title"><?php esc_html_e('Upcoming bookings', 'eventqora'); ?></h2></div><p><?php esc_html_e('Everything you have coming up.', 'eventqora'); ?></p></div>
                    <?php if ($evqra_upcoming_bookings) : ?>
                        <div class="evqra-dashboard-booking-list"><?php foreach ($evqra_upcoming_bookings as $evqra_item) $evqra_render_booking_card($evqra_item); ?></div>
                    <?php else : ?>
                        <div class="evqra-dashboard-empty"><div class="evqra-dashboard-empty-icon">✦</div><h3><?php esc_html_e('Your next great event is waiting.', 'eventqora'); ?></h3><p><?php esc_html_e('Discover an event you love and it will show up here.', 'eventqora'); ?></p><a class="evqra-dashboard-btn evqra-dashboard-btn--primary" href="<?php echo esc_url(home_url('/events/')); ?>"><?php esc_html_e('Explore events', 'eventqora'); ?> →</a></div>
                    <?php endif; ?>
                </section>

                <section class="evqra-dashboard-panel" data-panel="all" aria-labelledby="evqra-all-title">
                    <div class="evqra-dashboard-panel-head"><div><span><?php esc_html_e('Your activity', 'eventqora'); ?></span><h2 id="evqra-all-title"><?php esc_html_e('All active bookings', 'eventqora'); ?></h2></div><p><?php esc_html_e('Confirmed and payment-pending reservations.', 'eventqora'); ?></p></div>
                    <?php if ($evqra_active_bookings) : ?><div class="evqra-dashboard-booking-list"><?php foreach ($evqra_active_bookings as $evqra_item) $evqra_render_booking_card($evqra_item); ?></div><?php else : ?><div class="evqra-dashboard-empty"><div class="evqra-dashboard-empty-icon">◎</div><h3><?php esc_html_e('No active bookings yet.', 'eventqora'); ?></h3><p><?php esc_html_e('Your confirmed and pending reservations will appear here.', 'eventqora'); ?></p></div><?php endif; ?>
                </section>

                <section class="evqra-dashboard-panel" data-panel="cancelled" aria-labelledby="evqra-cancelled-title">
                    <div class="evqra-dashboard-panel-head"><div><span><?php esc_html_e('Completed history', 'eventqora'); ?></span><h2 id="evqra-cancelled-title"><?php esc_html_e('Past & cancelled', 'eventqora'); ?></h2></div><p><?php esc_html_e('Keep a record of closed reservations.', 'eventqora'); ?></p></div>
                    <?php if ($evqra_cancelled_bookings) : ?><div class="evqra-dashboard-booking-list"><?php foreach ($evqra_cancelled_bookings as $evqra_item) $evqra_render_booking_card($evqra_item); ?></div><?php else : ?><div class="evqra-dashboard-empty"><div class="evqra-dashboard-empty-icon">✓</div><h3><?php esc_html_e('Nothing closed yet.', 'eventqora'); ?></h3><p><?php esc_html_e('Cancelled, expired and refunded reservations will appear here.', 'eventqora'); ?></p></div><?php endif; ?>
                </section>

                <section class="evqra-dashboard-panel" data-panel="account" aria-labelledby="evqra-account-title">
                    <div class="evqra-dashboard-panel-head"><div><span><?php esc_html_e('Your account', 'eventqora'); ?></span><h2 id="evqra-account-title"><?php esc_html_e('Account details', 'eventqora'); ?></h2></div><p><?php esc_html_e('Your booking contact details are used for confirmations and payment.', 'eventqora'); ?></p></div>
                    <div class="evqra-account-grid">
                        <div class="evqra-account-card"><span><?php esc_html_e('Display name', 'eventqora'); ?></span><strong><?php echo esc_html($current_user->display_name ?: $current_user->user_login); ?></strong></div>
                        <div class="evqra-account-card"><span><?php esc_html_e('Email', 'eventqora'); ?></span><strong><?php echo esc_html($current_user->user_email); ?></strong></div>
                        <div class="evqra-account-card"><span><?php esc_html_e('Member since', 'eventqora'); ?></span><strong><?php echo esc_html(wp_date(get_option('date_format'), strtotime($current_user->user_registered), wp_timezone())); ?></strong></div>
                        <div class="evqra-account-card"><span><?php esc_html_e('Payment gateway', 'eventqora'); ?></span><strong><?php echo esc_html($evqra_paypal_ready ? __('PayPal ready', 'eventqora') : __('Payment setup required', 'eventqora')); ?></strong></div>
                    </div>
                    <div class="evqra-account-note"><strong><?php esc_html_e('Profile editing is coming soon.', 'eventqora'); ?></strong><span><?php esc_html_e('For now, EventQora uses your WordPress account email for booking confirmations and payment receipts.', 'eventqora'); ?></span></div>
                </section>
            </div>
        </div>
    </div>
</main>

<?php get_footer(); ?>

