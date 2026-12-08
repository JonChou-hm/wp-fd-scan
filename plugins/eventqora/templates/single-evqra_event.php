<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Modern single Event template for EventQora 2.0.9.
 */
get_header();
$evqra_event_id = get_the_ID();
$evqra_date = get_post_meta($evqra_event_id, '_evqra_event_date', true);
$evqra_time = get_post_meta($evqra_event_id, '_evqra_event_time', true);
$evqra_end_date = get_post_meta($evqra_event_id, '_evqra_event_end_date', true);
$evqra_end_time = get_post_meta($evqra_event_id, '_evqra_event_end_time', true);
$evqra_timezone = get_post_meta($evqra_event_id, '_evqra_event_timezone', true) ?: wp_timezone_string();
$evqra_all_day = get_post_meta($evqra_event_id, '_evqra_event_all_day', true) === '1';
$evqra_rrule = get_post_meta($evqra_event_id, '_evqra_event_rrule', true);
$evqra_featured = get_post_meta($evqra_event_id, '_evqra_event_featured', true);
$evqra_event_start = class_exists('EVQRA_Core') ? EVQRA_Core::event_datetime($evqra_event_id, 'start') : null;
$evqra_event_end = class_exists('EVQRA_Core') ? EVQRA_Core::event_datetime($evqra_event_id, 'end') : null;
$evqra_terms = get_the_terms($evqra_event_id, 'evqra_event_category');
$evqra_organizer_id = absint(get_post_meta($evqra_event_id, '_evqra_event_organizer_id', true));
$evqra_venue_id = absint(get_post_meta($evqra_event_id, '_evqra_event_venue_id', true));
$evqra_organizer_name = $evqra_organizer_id ? get_the_title($evqra_organizer_id) : '';
$evqra_organizer_link = $evqra_organizer_id ? get_permalink($evqra_organizer_id) : '';
$evqra_organizer_email = $evqra_organizer_id ? get_post_meta($evqra_organizer_id, '_evqra_organizer_email', true) : '';
$evqra_venue_title = $evqra_venue_id ? get_the_title($evqra_venue_id) : '';
$evqra_venue_link = $evqra_venue_id ? get_permalink($evqra_venue_id) : '';
$evqra_venue_address = $evqra_venue_id ? get_post_meta($evqra_venue_id, '_evqra_venue_address', true) : '';
$evqra_venue_city = $evqra_venue_id ? get_post_meta($evqra_venue_id, '_evqra_venue_city', true) : '';
$evqra_venue_state = $evqra_venue_id ? get_post_meta($evqra_venue_id, '_evqra_venue_state', true) : '';
$evqra_venue_country = $evqra_venue_id ? get_post_meta($evqra_venue_id, '_evqra_venue_country', true) : '';
$evqra_venue_lat = $evqra_venue_id ? get_post_meta($evqra_venue_id, '_evqra_venue_lat', true) : '';
$evqra_venue_lng = $evqra_venue_id ? get_post_meta($evqra_venue_id, '_evqra_venue_lng', true) : '';
$evqra_venue_location = implode(', ', array_filter([$evqra_venue_address, $evqra_venue_city, $evqra_venue_state, $evqra_venue_country]));
$evqra_share_url = get_permalink($evqra_event_id);
$evqra_google_calendar_url = '';
if ($evqra_event_start) {
    $evqra_gc_start = $evqra_event_start->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    $evqra_gc_end_obj = $evqra_event_end ?: (clone $evqra_event_start)->modify('+2 hours');
    $evqra_gc_end = $evqra_gc_end_obj->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    $evqra_google_calendar_url = add_query_arg([
        'action' => 'TEMPLATE',
        'text' => get_the_title($evqra_event_id),
        'dates' => $evqra_gc_start . '/' . $evqra_gc_end,
        'details' => wp_strip_all_tags(get_the_excerpt()),
        'location' => $evqra_venue_location,
    ], 'https://calendar.google.com/calendar/render');
}
?>
<?php echo '<div class="evqra-page-chrome">' . wp_kses_post(wp_kses_post(EVQRA_Core::frontend_navigation())) . '</div>'; ?>
<main class="evqra-single-event-page">
    <article class="evqra-single-event">
        <header class="evqra-event-banner">
            <div class="evqra-event-banner-media">
                <?php if (has_post_thumbnail()) : ?>
                    <?php echo get_the_post_thumbnail($evqra_event_id, 'full', ['loading' => 'eager', 'fetchpriority' => 'high']); ?>
                <?php else : ?>
                    <div class="evqra-event-banner-placeholder" aria-hidden="true"><span>✦</span></div>
                <?php endif; ?>
                <div class="evqra-event-banner-shade"></div>
                <div class="evqra-event-banner-content">
                    <?php if ($evqra_featured) : ?><span class="evqra-event-banner-badge"><?php esc_html_e('Featured event', 'eventqora'); ?></span><?php endif; ?>
                    <h1><?php the_title(); ?></h1>
                    <?php if ($evqra_event_start) : ?>
                        <p class="evqra-event-banner-summary">
                            <span><?php echo esc_html(wp_date(get_option('date_format'), $evqra_event_start->getTimestamp(), class_exists('EVQRA_Core') ? EVQRA_Core::event_timezone($evqra_event_id) : wp_timezone())); ?></span>
                            <?php if (!$evqra_all_day && $evqra_time) : ?><span>· <?php echo esc_html($evqra_time . ($evqra_end_time ? ' – ' . $evqra_end_time : '')); ?></span><?php endif; ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </header>

        <div class="evqra-single-event-shell">
            <div class="evqra-single-event-main">
                <div class="evqra-single-event-toolbar">
                    <div class="evqra-event-categories evqra-event-categories--hero">
                        <?php if (!empty($evqra_terms) && !is_wp_error($evqra_terms)) : foreach (array_slice($evqra_terms, 0, 4) as $term) :
                            $evqra_palette_class = evqra_get_category_palette_class($term->term_id);
                        ?>
                            <a class="evqra-category-label <?php echo esc_attr($evqra_palette_class); ?>" href="<?php echo esc_url(get_term_link($term)); ?>"><?php echo esc_html($term->name); ?></a>
                        <?php endforeach; endif; ?>
                    </div>
                    <div class="evqra-event-actions" aria-label="<?php esc_attr_e('Event actions', 'eventqora'); ?>">
                        <?php if ($evqra_google_calendar_url) : ?><a class="evqra-action-button" href="<?php echo esc_url($evqra_google_calendar_url); ?>" target="_blank" rel="noopener noreferrer">＋ <?php esc_html_e('Google Calendar', 'eventqora'); ?></a><?php endif; ?>
                        <button type="button" class="evqra-action-button" data-evqra-share data-evqra-url="<?php echo esc_url($evqra_share_url); ?>" data-evqra-title="<?php echo esc_attr(get_the_title($evqra_event_id)); ?>">↗ <span class="evqra-share-label"><?php esc_html_e('Share', 'eventqora'); ?></span></button>
                    </div>
                </div>

                <section class="evqra-event-summary-grid" aria-label="<?php esc_attr_e('Event details', 'eventqora'); ?>">
                    <div class="evqra-event-detail-tile"><span class="evqra-event-detail-icon" aria-hidden="true">◷</span><div><span class="evqra-detail-label"><?php esc_html_e('Date & time', 'eventqora'); ?></span><strong><?php echo $evqra_event_start ? esc_html(wp_date(get_option('date_format'), $evqra_event_start->getTimestamp(), class_exists('EVQRA_Core') ? EVQRA_Core::event_timezone($evqra_event_id) : wp_timezone())) : esc_html($evqra_date); ?></strong><?php if (!$evqra_all_day && $evqra_time) : ?><span><?php echo esc_html($evqra_time . ($evqra_end_time ? ' – ' . $evqra_end_time : '')); ?></span><?php endif; ?></div></div>
                    <div class="evqra-event-detail-tile"><span class="evqra-event-detail-icon" aria-hidden="true">◎</span><div><span class="evqra-detail-label"><?php esc_html_e('Timezone', 'eventqora'); ?></span><strong><?php echo esc_html($evqra_timezone ?: wp_timezone_string()); ?></strong><span><?php echo $evqra_all_day ? esc_html__('All day event', 'eventqora') : esc_html__('Local event time', 'eventqora'); ?></span></div></div>
                    <?php if ($evqra_venue_title) : ?><div class="evqra-event-detail-tile"><span class="evqra-event-detail-icon" aria-hidden="true">⌖</span><div><span class="evqra-detail-label"><?php esc_html_e('Location', 'eventqora'); ?></span><strong><a href="<?php echo esc_url($evqra_venue_link); ?>"><?php echo esc_html($evqra_venue_title); ?></a></strong><span><?php echo esc_html($evqra_venue_location); ?></span></div></div><?php endif; ?>
                    <?php if ($evqra_organizer_name) : ?><div class="evqra-event-detail-tile"><span class="evqra-event-detail-icon" aria-hidden="true">◉</span><div><span class="evqra-detail-label"><?php esc_html_e('Organizer', 'eventqora'); ?></span><strong><a href="<?php echo esc_url($evqra_organizer_link); ?>"><?php echo esc_html($evqra_organizer_name); ?></a></strong><?php if ($evqra_organizer_email) : ?><span><?php echo esc_html($evqra_organizer_email); ?></span><?php endif; ?></div></div><?php endif; ?>
                </section>

                <?php if ($evqra_rrule) : ?>
                    <div class="evqra-event-recurrence-note"><span>↻</span><div><strong><?php esc_html_e('Recurring event', 'eventqora'); ?></strong><span><?php esc_html_e('This event repeats on a schedule. Calendar views and exports use the configured recurrence rules.', 'eventqora'); ?></span></div></div>
                <?php endif; ?>

                <section class="evqra-event-content-card evqra-event-content">
                    <div class="evqra-content-eyebrow"><?php esc_html_e('About this event', 'eventqora'); ?></div>
                    <?php the_content(); ?>
                </section>

                <?php
                $evqra_note = get_post_meta($evqra_event_id, '_evqra_event_note', true);
                if ($evqra_note) : ?>
                    <aside class="evqra-event-note-card"><span class="evqra-event-note-icon" aria-hidden="true">!</span><div><strong><?php esc_html_e('Good to know', 'eventqora'); ?></strong><p><?php echo esc_html($evqra_note); ?></p></div></aside>
                <?php endif; ?>

                <?php if ($evqra_gallery_ids = get_post_meta($evqra_event_id, '_evqra_event_gallery', true)) : $evqra_ids = array_filter(array_map('absint', explode(',', $evqra_gallery_ids))); if ($evqra_ids) : ?>
                    <section class="evqra-event-gallery-card"><div class="evqra-content-eyebrow"><?php esc_html_e('Event gallery', 'eventqora'); ?></div><div class="evqra-event-gallery-grid">
                        <?php foreach ($evqra_ids as $id) : $evqra_full = wp_get_attachment_url($id); if (!$evqra_full) continue; $evqra_alt = get_post_meta($id, '_wp_attachment_image_alt', true) ?: get_the_title($id); ?>
                            <a href="<?php echo esc_url($evqra_full); ?>" class="evqra-event-gallery-item" data-evqra-lightbox data-evqra-alt="<?php echo esc_attr($evqra_alt); ?>"><?php echo wp_get_attachment_image($id, 'medium_large', false, ['loading' => 'lazy']); ?><span class="evqra-gallery-zoom" aria-hidden="true">＋</span></a>
                        <?php endforeach; ?>
                    </div></section>
                <?php endif; endif; ?>

                <?php if ($evqra_organizer_name) : ?>
                    <section class="evqra-event-profile-card">
                        <div class="evqra-profile-avatar">
                            <?php if (has_post_thumbnail($evqra_organizer_id)) echo get_the_post_thumbnail($evqra_organizer_id, 'thumbnail'); else echo '<span>' . esc_html(function_exists('mb_substr') ? mb_substr($evqra_organizer_name, 0, 1) : substr($evqra_organizer_name, 0, 1)) . '</span>'; ?>
                        </div>
                        <div class="evqra-profile-copy"><span class="evqra-content-eyebrow"><?php esc_html_e('Organized by', 'eventqora'); ?></span><h2><a href="<?php echo esc_url($evqra_organizer_link); ?>"><?php echo esc_html($evqra_organizer_name); ?></a></h2><?php if ($evqra_organizer_email) : ?><a href="<?php echo esc_url('mailto:' . $evqra_organizer_email); ?>"><?php echo esc_html($evqra_organizer_email); ?></a><?php endif; ?></div>
                        <a class="evqra-profile-cta" href="<?php echo esc_url($evqra_organizer_link); ?>"><?php esc_html_e('View organizer', 'eventqora'); ?> →</a>
                    </section>
                <?php endif; ?>

                <?php if ($evqra_venue_title) : ?>
                    <section class="evqra-event-location-card">
                        <div class="evqra-location-header"><div><span class="evqra-content-eyebrow"><?php esc_html_e('Where it happens', 'eventqora'); ?></span><h2><a href="<?php echo esc_url($evqra_venue_link); ?>"><?php echo esc_html($evqra_venue_title); ?></a></h2><p><?php echo esc_html($evqra_venue_location); ?></p></div><a class="evqra-profile-cta" href="<?php echo esc_url($evqra_venue_link); ?>"><?php esc_html_e('Venue details', 'eventqora'); ?> →</a></div>
                        <?php $evqra_api_key = get_option('evqra_google_maps_api_key', ''); $evqra_enabled = get_option('evqra_google_maps_enabled', 1); $evqra_zoom = absint(get_option('evqra_google_maps_zoom', 15)); $evqra_map_query = ($evqra_venue_lat !== '' && $evqra_venue_lng !== '') ? $evqra_venue_lat . ',' . $evqra_venue_lng : $evqra_venue_location; ?>
                        <?php if ($evqra_enabled && $evqra_api_key && $evqra_map_query) : ?><iframe class="evqra-map-frame evqra-map-frame--event" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="<?php esc_attr_e('Event venue map', 'eventqora'); ?>" src="<?php echo esc_url('https://www.google.com/maps/embed/v1/place?key=' . rawurlencode($evqra_api_key) . '&q=' . rawurlencode($evqra_map_query) . '&zoom=' . $evqra_zoom); ?>"></iframe><?php endif; ?>
                        <a class="evqra-directions-link" href="<?php echo esc_url('https://www.google.com/maps/search/?api=1&query=' . rawurlencode($evqra_map_query)); ?>" target="_blank" rel="noopener noreferrer">⌖ <?php esc_html_e('Get directions', 'eventqora'); ?> →</a>
                    </section>
                <?php endif; ?>

                <section class="evqra-related-events-section">
                    <div class="evqra-profile-section-heading"><div><span class="evqra-content-eyebrow"><?php esc_html_e('Keep exploring', 'eventqora'); ?></span><h2><?php esc_html_e('You may also like', 'eventqora'); ?></h2></div><a class="evqra-profile-cta" href="<?php echo esc_url(get_page_link(absint(get_option('evqra_events_page_id')))); ?>"><?php esc_html_e('All events', 'eventqora'); ?> →</a></div>
                    <div class="evqra-related-events-grid">
                    <?php
                    $evqra_related_args = ['post_type' => 'evqra_event', 'post_status' => 'publish', 'posts_per_page' => 3, 'post__not_in' => [$evqra_event_id], 'orderby' => 'date', 'order' => 'DESC'];
                    if (!empty($evqra_terms) && !is_wp_error($evqra_terms)) $evqra_related_args['tax_query'] = [['taxonomy' => 'evqra_event_category', 'field' => 'term_id', 'terms' => wp_list_pluck($evqra_terms, 'term_id')]];
                    $evqra_related = new WP_Query($evqra_related_args);
                    if ($evqra_related->have_posts()) : while ($evqra_related->have_posts()) : $evqra_related->the_post();
                        $evqra_rid = get_the_ID(); $evqra_rdate = get_post_meta($evqra_rid, '_evqra_event_date', true); ?>
                        <a class="evqra-related-event-card" href="<?php the_permalink(); ?>"><?php if (has_post_thumbnail()) echo get_the_post_thumbnail($evqra_rid, 'medium', ['loading' => 'lazy']); ?><div><span><?php echo esc_html($evqra_rdate ? wp_date(get_option('date_format'), strtotime($evqra_rdate)) : ''); ?></span><h3><?php the_title(); ?></h3><strong><?php esc_html_e('View event', 'eventqora'); ?> →</strong></div></a>
                    <?php endwhile; wp_reset_postdata(); else : ?><div class="evqra-directory-empty"><h3><?php esc_html_e('More events coming soon', 'eventqora'); ?></h3><p><?php esc_html_e('Explore the events directory to discover more experiences.', 'eventqora'); ?></p></div><?php endif; ?>
                    </div>
                </section>
            </div>

            <aside class="evqra-single-event-sidebar">
                <div class="evqra-ticket-sidebar-card">
                    <div class="evqra-ticket-sidebar-head"><span class="evqra-content-eyebrow"><?php esc_html_e('Reserve your place', 'eventqora'); ?></span><h2><?php esc_html_e('Tickets & registration', 'eventqora'); ?></h2></div>
                    <?php
                    $evqra_raw_ticket_data = get_post_meta($evqra_event_id, '_evqra_ticket_data', true);
                    $evqra_tickets = is_array($evqra_raw_ticket_data) ? $evqra_raw_ticket_data : (is_string($evqra_raw_ticket_data) ? (json_decode($evqra_raw_ticket_data, true) ?: []) : []);
                    if (!empty($evqra_tickets)) :
                        $evqra_inventory_rows = class_exists('EVQRA_Ticket_Inventory') ? EVQRA_Ticket_Inventory::all_for_event($evqra_event_id) : [];
                        $evqra_inventory_by_key = [];
                        foreach ($evqra_inventory_rows as $evqra_inventory_row) $evqra_inventory_by_key[$evqra_inventory_row->ticket_key] = $evqra_inventory_row;
                    ?>
                        <div class="evqra-single-ticket-list">
                        <?php foreach ($evqra_tickets as $cat) : if (empty($cat['category_name']) || empty($cat['types'])) continue; ?>
                            <div class="evqra-single-ticket-category"><h3><?php echo esc_html($cat['category_name']); ?></h3>
                            <?php foreach ($cat['types'] as $type) :
                                if (empty($type['name'])) continue;
                                $evqra_key = sanitize_key($type['key'] ?? ''); $evqra_row = $evqra_key && isset($evqra_inventory_by_key[$evqra_key]) ? $evqra_inventory_by_key[$evqra_key] : null;
                                $evqra_available = $evqra_row ? (int) $evqra_row->available : max(0, (int) ($type['qty'] ?? 0));
                                $evqra_min_qty = $evqra_row ? max(1, (int) $evqra_row->min_qty) : max(1, (int) ($type['min_qty'] ?? 1));
                                $evqra_max_qty = $evqra_row ? max($evqra_min_qty, (int) $evqra_row->max_qty) : max($evqra_min_qty, (int) ($type['max_qty'] ?? 10));
                                if ($evqra_available > 0) $evqra_max_qty = min($evqra_max_qty, $evqra_available);
                                $evqra_price = (float) ($type['price'] ?? 0); $evqra_start_ts = !empty($type['start']) ? strtotime($type['start']) : 0; $evqra_end_ts = !empty($type['end']) ? strtotime($type['end']) : PHP_INT_MAX; $evqra_now_ts = current_time('timestamp');
                                $evqra_sales_not_started = $evqra_start_ts && $evqra_now_ts < $evqra_start_ts; $evqra_sales_closed = $evqra_end_ts && $evqra_now_ts > $evqra_end_ts; $evqra_sold_out = $evqra_available < $evqra_min_qty; $evqra_not_bookable = $evqra_sold_out || $evqra_sales_not_started || $evqra_sales_closed;
                                /* translators: %d is the number of tickets still available. */
                                $evqra_left_label = _n('%d left', '%d left', $evqra_available, 'eventqora');
                            ?>
                                <div class="evqra-single-ticket-row"><div><strong><?php echo esc_html($type['name']); ?></strong><span><?php echo esc_html(strtoupper(get_option('evqra_currency', 'USD')) . ' ' . number_format($evqra_price, 2)); ?></span><small class="<?php echo $evqra_sold_out ? 'is-danger' : ($evqra_available <= max(5, $evqra_min_qty * 2) ? 'is-warning' : ''); ?>"><?php if ($evqra_sold_out) { esc_html_e('Sold out', 'eventqora'); } else { echo esc_html(sprintf($evqra_left_label, absint($evqra_available))); } ?></small></div><button class="evqra-book-btn evqra-ticket-book-btn" type="button" data-ticket="<?php echo esc_attr($type['name']); ?>" data-ticket-key="<?php echo esc_attr($evqra_key); ?>" data-price="<?php echo esc_attr($evqra_price); ?>" data-available="<?php echo esc_attr($evqra_available); ?>" data-min="<?php echo esc_attr($evqra_min_qty); ?>" data-max="<?php echo esc_attr($evqra_max_qty); ?>" data-currency="<?php echo esc_attr(strtoupper(get_option('evqra_currency', 'USD'))); ?>" data-collect-attendees="1" <?php disabled($evqra_not_bookable, true); ?>><?php echo $evqra_sold_out ? esc_html__('Sold out', 'eventqora') : ($evqra_sales_not_started ? esc_html__('Sales not open', 'eventqora') : ($evqra_sales_closed ? esc_html__('Sales closed', 'eventqora') : esc_html__('Add ticket', 'eventqora'))); ?></button></div>
                            <?php endforeach; ?></div>
                        <?php endforeach; ?></div>
                    <?php else : ?>
                        <?php $evqra_booking_mode = sanitize_key((string) get_post_meta($evqra_event_id, '_evqra_booking_mode', true)); ?>
                        <div class="evqra-ticket-empty"><span>🎟</span><strong><?php if ($evqra_booking_mode === 'disabled') : esc_html_e('Online booking is currently disabled for this event.', 'eventqora'); else : esc_html_e('Registration opens soon', 'eventqora'); endif; ?></strong><p><?php esc_html_e('There are no tickets configured for this event yet.', 'eventqora'); ?></p></div>
                    <?php endif; ?>
                    <div id="evqra-booking-cart" class="evqra-booking-cart"><div class="evqra-booking-cart-empty">Select one or more ticket types to continue.</div></div>
                    <button type="button" id="evqra-open-checkout" class="evqra-button evqra-button-primary evqra-booking-checkout-button" disabled>Review &amp; checkout</button>
                    <?php if (class_exists('EVQRA_Booking_Manager')) EVQRA_Booking_Manager::render_booking_form($evqra_event_id); ?>
                </div>
            </aside>
        </div>
    </article>
</main>
<?php get_footer(); ?>
