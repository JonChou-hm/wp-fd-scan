<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * [evqra_event_list] shortcode with filters and AJAX-ready pagination.
 */
function evqra_event_list_shortcode($atts) {
    wp_enqueue_style('evqra-events-style', EVQRA_CSS_URL . 'evqra-events.css', [], EVQRA_PLUGIN_VERSION);
    wp_enqueue_script('evqra-events-js', EVQRA_JS_URL . 'evqra-events.js', ['jquery'], EVQRA_PLUGIN_VERSION, true);
    ob_start();
    echo '<div class="evqra-page-chrome">' . wp_kses_post(EVQRA_Core::frontend_navigation()) . '</div>';
    ?>
    <div class="evqra-event-list-shell">
        <form id="evqra-event-filters" class="evqra-event-filters evqra-event-filters--modern">
            <div class="evqra-filter-search"><label for="evqra-filter-keyword"><?php esc_html_e('Search events', 'eventqora'); ?></label><input type="search" name="keyword" id="evqra-filter-keyword" placeholder="<?php esc_attr_e('Search by event name…', 'eventqora'); ?>" /></div>
            <div class="evqra-filter-field"><label for="evqra-filter-category"><?php esc_html_e('Category', 'eventqora'); ?></label><select name="category" id="evqra-filter-category"><option value=""><?php esc_html_e('All categories', 'eventqora'); ?></option><?php $categories = get_terms(['taxonomy' => 'evqra_event_category', 'hide_empty' => false]); if (!is_wp_error($categories)) foreach ($categories as $cat) echo '<option value="' . esc_attr($cat->slug) . '">' . esc_html($cat->name) . '</option>'; ?></select></div>
            <div class="evqra-filter-field"><label for="evqra-filter-venue"><?php esc_html_e('Venue', 'eventqora'); ?></label><select name="venue" id="evqra-filter-venue"><option value=""><?php esc_html_e('All venues', 'eventqora'); ?></option><?php $venues = get_posts(['post_type' => 'evqra_venue', 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => 'title', 'order' => 'ASC']); foreach ($venues as $venue) echo '<option value="' . esc_attr($venue->ID) . '">' . esc_html($venue->post_title) . '</option>'; ?></select></div>
            <div class="evqra-filter-field"><label for="evqra-filter-organizer"><?php esc_html_e('Organizer', 'eventqora'); ?></label><select name="organizer" id="evqra-filter-organizer"><option value=""><?php esc_html_e('All organizers', 'eventqora'); ?></option><?php $organizers = get_posts(['post_type' => 'evqra_organizer', 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => 'title', 'order' => 'ASC']); foreach ($organizers as $organizer) echo '<option value="' . esc_attr($organizer->ID) . '">' . esc_html($organizer->post_title) . '</option>'; ?></select></div>
            <div class="evqra-filter-field"><label for="evqra-filter-date"><?php esc_html_e('Date', 'eventqora'); ?></label><input type="date" name="date" id="evqra-filter-date" /></div>
            <div class="evqra-filter-actions"><button type="submit" id="evqra-filter-submit" class="evqra-btn evqra-btn--primary"><?php esc_html_e('Find events', 'eventqora'); ?></button><button type="button" id="evqra-filter-reset" class="evqra-btn evqra-btn--ghost"><?php esc_html_e('Reset', 'eventqora'); ?></button></div>
        </form>
        <?php ob_start(); $initial_state = evqra_render_event_list(); $initial_html = ob_get_clean(); ?>
        <div id="evqra-event-list-results" class="evqra-event-results"><?php echo wp_kses_post($initial_html); ?></div>
        <div id="evqra-event-load-more-container" class="evqra-load-more-wrap<?php echo !empty($initial_state['has_more']) ? '' : ' is-hidden'; ?>">
            <button type="button" id="evqra-load-more-btn" class="evqra-btn evqra-btn--secondary" data-page="1" data-has-more="<?php echo !empty($initial_state['has_more']) ? '1' : '0'; ?>"><?php esc_html_e('Load more events', 'eventqora'); ?></button>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('evqra_event_list', 'evqra_event_list_shortcode');

function evqra_event_has_valid_thumbnail($event_id) {
    $thumbnail_id = get_post_thumbnail_id($event_id);
    if (!$thumbnail_id || !wp_attachment_is_image($thumbnail_id)) {
        return false;
    }

    $image_url = wp_get_attachment_image_url($thumbnail_id, 'medium_large');
    if (!$image_url) {
        return false;
    }

    // A thumbnail can have a valid attachment record while its local file has
    // been deleted. Treat that as missing so the frontend renders the EventQora
    // placeholder instead of a broken image.
    $attached_file = get_attached_file($thumbnail_id);
    if ($attached_file) {
        return file_exists($attached_file);
    }

    // Keep compatibility with offloaded/external media where no local file
    // path is available.
    return true;
}

function evqra_render_event_list($paged = 1, $filters = []) {
    $per_page = max(1, min(100, absint(get_option('evqra_events_per_page', 10)) ?: 10));
    $args = [
        'post_type' => 'evqra_event',
        'posts_per_page' => $per_page,
        'paged' => max(1, absint($paged)),
        'meta_key' => '_evqra_event_date',
        'orderby' => 'meta_value',
        'order' => 'ASC',
    ];
    if (!empty($filters['category'])) $args['tax_query'][] = ['taxonomy' => 'evqra_event_category', 'field' => 'slug', 'terms' => sanitize_text_field($filters['category'])];
    if (!empty($filters['organizer'])) $args['meta_query'][] = ['key' => '_evqra_event_organizer_id', 'value' => absint($filters['organizer']), 'compare' => '=', 'type' => 'NUMERIC'];
    if (!empty($filters['venue'])) $args['meta_query'][] = ['key' => '_evqra_event_venue_id', 'value' => absint($filters['venue']), 'compare' => '=', 'type' => 'NUMERIC'];
    if (!empty($filters['date'])) $args['meta_query'][] = ['key' => '_evqra_event_date', 'value' => sanitize_text_field($filters['date']), 'compare' => '='];
    if (!empty($filters['keyword'])) $args['s'] = sanitize_text_field($filters['keyword']);

    $events = new WP_Query($args);
    if (!$events->have_posts()) {
        echo '<div class="evqra-event-empty" data-evqra-has-more="0"><div class="evqra-empty-icon" aria-hidden="true">⌁</div><h3>' . esc_html__('Nothing matched your search', 'eventqora') . '</h3><p>' . esc_html__('Try a different category, venue, organizer, or date.', 'eventqora') . '</p></div>';
        return ['found' => false, 'has_more' => false];
    }

    $current_page = max(1, absint($paged));
    $has_more = $events->max_num_pages > $current_page;
    echo '<div class="evqra-event-list-wrapper" data-evqra-has-more="' . esc_attr($has_more ? '1' : '0') . '">';
    while ($events->have_posts()) : $events->the_post();
        $event_id = get_the_ID();
        $date = get_post_meta($event_id, '_evqra_event_date', true);
        $time = get_post_meta($event_id, '_evqra_event_time', true);
        $end_time = get_post_meta($event_id, '_evqra_event_end_time', true);
        $venue_id = absint(get_post_meta($event_id, '_evqra_event_venue_id', true));
        $organizer_id = absint(get_post_meta($event_id, '_evqra_event_organizer_id', true));
        $venue = $venue_id ? get_the_title($venue_id) : '';
        $organizer = $organizer_id ? get_the_title($organizer_id) : '';
        $categories = wp_get_post_terms($event_id, 'evqra_event_category');
        $permalink = get_permalink();
        $date_display = $date ? wp_date(get_option('date_format'), strtotime($date)) : '';
        $month = $date ? wp_date('M', strtotime($date)) : '';
        $day = $date ? wp_date('d', strtotime($date)) : '';
        $excerpt = wp_trim_words(wp_strip_all_tags(get_the_excerpt() ?: get_the_content()), 18);

        echo '<article class="evqra-event-card">';
        echo '<a href="' . esc_url($permalink) . '" class="evqra-event-thumb">';
        if (evqra_event_has_valid_thumbnail($event_id)) echo get_the_post_thumbnail($event_id, 'medium_large', ['loading' => 'lazy']); else echo '<span class="evqra-card-placeholder" aria-hidden="true">✦</span>';
        if (get_post_meta($event_id, '_evqra_event_featured', true)) echo '<span class="evqra-event-featured">' . esc_html__('Featured', 'eventqora') . '</span>';
        echo '<span class="evqra-card-arrow" aria-hidden="true">↗</span></a>';

        echo '<div class="evqra-event-info">';
        if (!empty($categories) && !is_wp_error($categories)) {
            echo '<div class="evqra-event-categories">';
            foreach (array_slice($categories, 0, 2) as $term) {
                $palette_class = evqra_get_category_palette_class($term->term_id);
                echo '<a class="evqra-category-label ' . esc_attr($palette_class) . '" href="' . esc_url(get_term_link($term)) . '">' . esc_html($term->name) . '</a>';
            }
            echo '</div>';
        }
        echo '<div class="evqra-event-date-badge"><span>' . esc_html($month) . '</span><strong>' . esc_html($day) . '</strong></div>';
        echo '<h3 class="evqra-event-name"><a href="' . esc_url($permalink) . '">' . esc_html(get_the_title()) . '</a></h3>';
        if ($excerpt) echo '<p class="evqra-event-excerpt">' . esc_html($excerpt) . '</p>';
        echo '<div class="evqra-event-meta-list">';
        if ($date_display) echo '<span><i aria-hidden="true">◷</i>' . esc_html($date_display . ($time ? ' · ' . $time : '') . ($end_time ? ' – ' . $end_time : '')) . '</span>';
        if ($venue) echo '<span><i aria-hidden="true">⌖</i>' . esc_html($venue) . '</span>';
        if ($organizer) echo '<span><i aria-hidden="true">◎</i>' . esc_html($organizer) . '</span>';
        echo '</div>';
        echo '<div class="evqra-card-footer"><a href="' . esc_url($permalink) . '" class="evqra-event-discover-link">' . esc_html__('View details', 'eventqora') . ' →</a>';
        $booking_open = get_post_meta($event_id, '_evqra_booking_start', true);
        $booking_close = get_post_meta($event_id, '_evqra_booking_end', true);
        if ($booking_open && $booking_close) {
            $now = current_time('timestamp'); $start = strtotime($booking_open); $end = strtotime($booking_close);
            $is_open = ($now >= $start && $now <= $end);
            echo '<span class="evqra-event-booking-status ' . esc_attr($is_open ? 'open' : 'closed') . '">' . esc_html($is_open ? __('Booking Open', 'eventqora') : __('Booking Closed', 'eventqora')) . '</span>';
        }
        echo '</div></div></article>';
    endwhile;
    echo '</div>';
    wp_reset_postdata();
    return ['found' => true, 'has_more' => $has_more];
}
