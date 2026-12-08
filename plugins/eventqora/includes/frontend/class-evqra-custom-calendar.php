<?php
/**
 * Independently implemented server-rendered EventQora calendar.
 *
 * Uses EventQora's own occurrence engine and WordPress APIs. This file does not
 * copy or depend on Eventward source code.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class EVQRA_Custom_Calendar {
    const VIEWS = ['month', 'week', 'day', 'list', 'photo', 'map'];

    private static $legacy_events_callback = null;

    public static function boot() {
        // Register after other plugin bootstrap callbacks so this shortcode
        // becomes the single calendar renderer without changing other shortcodes.
        add_action('init', [__CLASS__, 'register_shortcode'], 99);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
    }

    public static function register_shortcode() {
        global $shortcode_tags;

        add_shortcode('evqra_event_calendar', [__CLASS__, 'render']);
        // Preserve the older public shortcode as an alias to avoid breaking
        // existing pages that use [evqra_calendar].
        add_shortcode('evqra_calendar', [__CLASS__, 'render']);

        // Route explicit calendar-view requests through the new renderer while
        // leaving the default [evqra_events] directory behavior untouched.
        if (isset($shortcode_tags['evqra_events']) && self::$legacy_events_callback === null) {
            self::$legacy_events_callback = $shortcode_tags['evqra_events'];
        }
        add_shortcode('evqra_events', [__CLASS__, 'render_events_shortcode']);
    }

    public static function render_events_shortcode($atts = [], $content = null, $tag = 'evqra_events') {
        $provided_atts = is_array($atts) ? $atts : [];
        $view = isset($provided_atts['view']) ? sanitize_key($provided_atts['view']) : '';

        if (in_array($view, self::VIEWS, true)) {
            return self::render($provided_atts);
        }

        if (is_callable(self::$legacy_events_callback)) {
            return call_user_func(self::$legacy_events_callback, $atts, $content, $tag);
        }

        return '';
    }

    public static function enqueue_assets() {
        if (!is_singular()) {
            return;
        }
        $post = get_queried_object();
        if ($post instanceof WP_Post && (
            has_shortcode($post->post_content, 'evqra_event_calendar')
            || has_shortcode($post->post_content, 'evqra_calendar')
            || has_shortcode($post->post_content, 'evqra_events')
        )) {
            wp_enqueue_style('evqra-custom-calendar', EVQRA_CSS_URL . 'evqra-custom-calendar.css', [], EVQRA_PLUGIN_VERSION);
            wp_enqueue_script('evqra-custom-calendar', EVQRA_JS_URL . 'evqra-custom-calendar.js', [], EVQRA_PLUGIN_VERSION, true);
        }
    }

    public static function render($atts = []) {
        $atts = shortcode_atts([
            'default_date' => '',
            'category' => '',
            'view' => '',
        ], is_array($atts) ? $atts : [], 'evqra_event_calendar');

        $timezone = EVQRA_Core::timezone();
        $raw_date = isset($_GET['evqra_calendar_date'])
            ? sanitize_text_field(wp_unslash($_GET['evqra_calendar_date']))
            : sanitize_text_field($atts['default_date']);
        try {
            $date = $raw_date ? new DateTimeImmutable($raw_date, $timezone) : new DateTimeImmutable('today', $timezone);
        } catch (Exception $exception) {
            $date = new DateTimeImmutable('today', $timezone);
        }

        $requested_view = isset($_GET['evqra_calendar_view'])
            ? sanitize_key(wp_unslash($_GET['evqra_calendar_view']))
            : sanitize_key($atts['view']);
                $default_view = sanitize_key(get_option('evqra_default_view', 'month'));
        $legacy_views = ['month-view' => 'month', 'week-view' => 'week', 'day-view' => 'day', 'list-view' => 'list'];
        $default_view = $legacy_views[$default_view] ?? $default_view;
        $enabled_views = get_option('evqra_calendar_enabled_views', ['month', 'week', 'list', 'photo', 'map', 'day']);
        $enabled_views = array_values(array_intersect(self::VIEWS, is_array($enabled_views) ? $enabled_views : self::VIEWS));
        if (!$enabled_views) {
            $enabled_views = ['month'];
        }
        if (!in_array($default_view, $enabled_views, true)) {
            $default_view = $enabled_views[0];
        }
        $view = in_array($requested_view, $enabled_views, true) ? $requested_view : $default_view;

        $category = isset($_GET['evqra_calendar_category'])
            ? sanitize_title(wp_unslash($_GET['evqra_calendar_category']))
            : sanitize_title($atts['category']);
        $filters = [
            'search' => isset($_GET['evqra_calendar_search']) ? sanitize_text_field(wp_unslash($_GET['evqra_calendar_search'])) : '',
            'venue' => isset($_GET['evqra_calendar_venue']) ? absint($_GET['evqra_calendar_venue']) : 0,
            'organizer' => isset($_GET['evqra_calendar_organizer']) ? absint($_GET['evqra_calendar_organizer']) : 0,
        ];

        $range = self::range($date, $view);
        $events = self::get_events($range['start'], $range['end'], $category, $filters);
        $base_url = remove_query_arg(['evqra_calendar_date', 'evqra_calendar_view', 'evqra_calendar_category', 'evqra_calendar_search', 'evqra_calendar_venue', 'evqra_calendar_organizer', 'evqra_calendar_nav']);
        $previous = self::navigation_url($base_url, $date, $view, -1, $category);
        $next = self::navigation_url($base_url, $date, $view, 1, $category);
        $today = self::url_for($base_url, new DateTimeImmutable('today', $timezone), $view, $category);
        $title = self::range_title($date, $view, $range);
        $categories = get_terms([
            'taxonomy' => 'evqra_event_category',
            'hide_empty' => true,
            'orderby' => 'name',
            'order' => 'ASC',
        ]);

        ob_start();
        ?>
        <?php
        $category_colors = get_option('evqra_calendar_category_colors', 'background');
        if (!in_array($category_colors, ['line', 'background', 'off'], true)) {
            $category_colors = 'background';
        }
        $show_filters = (bool) get_option('evqra_calendar_show_filters', 1);
        $full_event_names = (bool) get_option('evqra_calendar_full_event_names', 0);
        ?>
        <section class="evqra-calendar-shell evqra-calendar-colors--<?php echo esc_attr($category_colors); ?><?php echo $full_event_names ? ' evqra-calendar-full-event-names' : ''; ?>" aria-label="<?php esc_attr_e('Event calendar', 'eventqora'); ?>">
            <div class="evqra-calendar-heading">
                <div><p class="evqra-calendar-eyebrow"><?php esc_html_e('Discover and join upcoming events', 'eventqora'); ?></p><h2 class="evqra-calendar-title"><?php esc_html_e('Event Calendar', 'eventqora'); ?></h2></div>
                <p class="evqra-calendar-summary"><?php echo esc_html(sprintf(_n('%d event found', '%d events found', count($events), 'eventqora'), count($events))); ?></p>
            </div>
            <?php if ($show_filters) : ?>
            <form class="evqra-calendar-category-filter evqra-calendar-search-filter" method="get" action="<?php echo esc_url($base_url); ?>">
                <label class="screen-reader-text" for="evqra-calendar-search"><?php esc_html_e('Search events by title, venue, or organizer', 'eventqora'); ?></label>
                <input id="evqra-calendar-search" type="search" name="evqra_calendar_search" value="<?php echo esc_attr($filters['search']); ?>" placeholder="<?php esc_attr_e('Search events by title, venue, or organizer…', 'eventqora'); ?>" />
                <?php
                $venues = get_posts(['post_type' => 'evqra_venue', 'post_status' => 'publish', 'posts_per_page' => 100, 'orderby' => 'title', 'order' => 'ASC']);
                $organizers = get_posts(['post_type' => 'evqra_organizer', 'post_status' => 'publish', 'posts_per_page' => 100, 'orderby' => 'title', 'order' => 'ASC']);
                ?>
                <label class="screen-reader-text" for="evqra-calendar-category"><?php esc_html_e('Filter by category', 'eventqora'); ?></label>
                <select id="evqra-calendar-category" name="evqra_calendar_category">
                    <option value=""><?php esc_html_e('All categories', 'eventqora'); ?></option>
                    <?php if (!is_wp_error($categories) && $categories) : foreach ($categories as $term) : ?>
                        <option value="<?php echo esc_attr($term->slug); ?>" <?php selected($category, $term->slug); ?>><?php echo esc_html($term->name); ?></option>
                    <?php endforeach; endif; ?>
                </select>
                <label class="screen-reader-text" for="evqra-calendar-venue"><?php esc_html_e('Filter by venue', 'eventqora'); ?></label>
                <select id="evqra-calendar-venue" name="evqra_calendar_venue">
                    <option value="0"><?php esc_html_e('All venues', 'eventqora'); ?></option>
                    <?php foreach ($venues as $venue) : ?><option value="<?php echo esc_attr($venue->ID); ?>" <?php selected($filters['venue'], $venue->ID); ?>><?php echo esc_html($venue->post_title); ?></option><?php endforeach; ?>
                </select>
                <label class="screen-reader-text" for="evqra-calendar-organizer"><?php esc_html_e('Filter by organizer', 'eventqora'); ?></label>
                <select id="evqra-calendar-organizer" name="evqra_calendar_organizer">
                    <option value="0"><?php esc_html_e('All organizers', 'eventqora'); ?></option>
                    <?php foreach ($organizers as $organizer) : ?><option value="<?php echo esc_attr($organizer->ID); ?>" <?php selected($filters['organizer'], $organizer->ID); ?>><?php echo esc_html($organizer->post_title); ?></option><?php endforeach; ?>
                </select>
                <input type="hidden" name="evqra_calendar_date" value="<?php echo esc_attr($date->format('Y-m-d')); ?>" />
                <input type="hidden" name="evqra_calendar_view" value="<?php echo esc_attr($view); ?>" />
                <button type="submit" class="evqra-calendar-apply"><?php esc_html_e('Search', 'eventqora'); ?></button>
                <?php if ($filters['search'] || $category || $filters['venue'] || $filters['organizer']) : ?>
                    <a class="evqra-calendar-clear" href="<?php echo esc_url(self::url_for($base_url, $date, $view, '', false)); ?>"><?php esc_html_e('Clear filters', 'eventqora'); ?></a>
                <?php endif; ?>
            </form>
            <?php endif; ?>
            <div class="evqra-calendar-toolbar">
                <div class="evqra-calendar-navigation" aria-label="<?php esc_attr_e('Calendar navigation', 'eventqora'); ?>">
                    <a class="evqra-calendar-nav" href="<?php echo esc_url($previous); ?>" aria-label="<?php esc_attr_e('Previous period', 'eventqora'); ?>">&lsaquo;</a>
                    <a class="evqra-calendar-nav" href="<?php echo esc_url($next); ?>" aria-label="<?php esc_attr_e('Next period', 'eventqora'); ?>">&rsaquo;</a>
                    <a class="evqra-calendar-today" href="<?php echo esc_url($today); ?>"><?php esc_html_e('Today', 'eventqora'); ?></a>
                </div>
                <nav class="evqra-calendar-views" aria-label="<?php esc_attr_e('Calendar views', 'eventqora'); ?>">
                    <?php foreach ($enabled_views as $view_key) : ?>
                        <a class="evqra-calendar-view<?php echo $view === $view_key ? ' is-active' : ''; ?>" href="<?php echo esc_url(self::url_for($base_url, $date, $view_key, $category)); ?>" <?php echo $view === $view_key ? 'aria-current="page"' : ''; ?>><?php echo esc_html(self::view_label($view_key)); ?></a>
                    <?php endforeach; ?>
                </nav>
            </div>

            <?php self::render_view($view, $date, $range, $events, $base_url, $category); ?>
            <?php self::render_event_dialogs($events); ?>
        </section>
        <?php
        return ob_get_clean();
    }

    private static function range($date, $view) {
        if ($view === 'day') {
            $start = $date->setTime(0, 0, 0);
            return ['start' => $start, 'end' => $start->modify('+1 day')];
        }
        if ($view === 'week') {
            $first_day = max(0, min(6, absint(get_option('evqra_calendar_first_day', 0))));
            $start = $date->setTime(0, 0, 0);
            $days_back = ((int) $start->format('w') - $first_day + 7) % 7;
            $start = $start->modify('-' . $days_back . ' days');
            return ['start' => $start, 'end' => $start->modify('+7 days')];
        }
        if ($view === 'month') {
            $start = $date->modify('first day of this month')->setTime(0, 0, 0);
            $first_day = max(0, min(6, absint(get_option('evqra_calendar_first_day', 0))));
            $days_back = ((int) $start->format('w') - $first_day + 7) % 7;
            $start = $start->modify('-' . $days_back . ' days');
            $end_month = $date->modify('last day of this month')->setTime(0, 0, 0);
            $days_forward = (6 - (int) $end_month->format('w') + $first_day) % 7;
            return ['start' => $start, 'end' => $end_month->modify('+' . ($days_forward + 1) . ' days')];
        }
        $start = $date->setTime(0, 0, 0);
        return ['start' => $start, 'end' => $start->modify('+1 month')];
    }

    private static function get_events($start, $end, $category, $filters = []) {
        $query = new WP_Query([
            'post_type' => 'evqra_event',
            'post_status' => 'publish',
            'posts_per_page' => 5000,
            'fields' => 'ids',
            'no_found_rows' => true,
            'meta_query' => [
                [
                    'key' => '_evqra_event_date',
                    'value' => $end->format('Y-m-d'),
                    'compare' => '<=',
                    'type' => 'DATE',
                ],
            ],
        ]);
        $ids = array_map('absint', $query->posts);
        if (!$ids) {
            return [];
        }

        $events = [];
        $offset = 0;
        do {
            $occurrences = EVQRA_Occurrence_Engine::query([
                'start' => $start,
                'end' => $end,
                'event_ids' => $ids,
                'limit' => 1000,
                'offset' => $offset,
            ]);
            foreach ($occurrences as $occurrence) {
            $event_id = absint($occurrence->event_id);
            if (!$event_id || get_post_status($event_id) !== 'publish') {
                continue;
            }
            if ($category) {
                $terms = get_the_terms($event_id, 'evqra_event_category');
                $slugs = [];
                if (is_array($terms)) {
                    foreach ($terms as $term) {
                        $slugs[] = $term->slug;
                    }
                }
                if (!in_array($category, $slugs, true)) {
                    continue;
                }
            }
            $start_local = isset($occurrence->start_local) ? $occurrence->start_local : $occurrence->start;
            $end_local = isset($occurrence->end_local) ? $occurrence->end_local : $occurrence->end;
            if (!$start_local instanceof DateTimeInterface) {
                try { $start_local = new DateTimeImmutable((string) $start_local, EVQRA_Core::timezone()); } catch (Exception $exception) { continue; }
            }
            if (!$end_local instanceof DateTimeInterface) {
                try { $end_local = new DateTimeImmutable((string) $end_local, EVQRA_Core::timezone()); } catch (Exception $exception) { $end_local = null; }
            }
            $venue_id = !empty($occurrence->effective_venue_id)
                ? absint($occurrence->effective_venue_id)
                : absint(get_post_meta($event_id, '_evqra_event_venue_id', true));
            $organizer_id = absint(get_post_meta($event_id, '_evqra_event_organizer_id', true));
            if (!empty($filters['venue']) && $venue_id !== absint($filters['venue'])) {
                continue;
            }
            if (!empty($filters['organizer']) && $organizer_id !== absint($filters['organizer'])) {
                continue;
            }
            $venue_title = $venue_id ? get_the_title($venue_id) : '';
            $organizer_title = $organizer_id ? get_the_title($organizer_id) : '';
            $event_title = get_the_title($event_id);
            $search_text = strtolower($event_title . ' ' . $venue_title . ' ' . $organizer_title);
            if (!empty($filters['search']) && strpos($search_text, strtolower($filters['search'])) === false) {
                continue;
            }
            $terms = get_the_terms($event_id, 'evqra_event_category');
            $category_name = '';
            $category_slug = '';
            if (is_array($terms) && !empty($terms)) {
                $category_name = $terms[0]->name;
                $category_slug = $terms[0]->slug;
            }
            $venue_address = $venue_id ? get_post_meta($venue_id, '_evqra_venue_address', true) : '';
            $venue_city = $venue_id ? get_post_meta($venue_id, '_evqra_venue_city', true) : '';
            $venue_state = $venue_id ? get_post_meta($venue_id, '_evqra_venue_state', true) : '';
            $venue_country = $venue_id ? get_post_meta($venue_id, '_evqra_venue_country', true) : '';
            $events[] = [
                'id' => $event_id,
                'title' => $event_title,
                'url' => get_permalink($event_id),
                'start' => $start_local,
                'end' => $end_local,
                'venue_id' => $venue_id,
                'venue_title' => $venue_title,
                'venue_address' => trim(implode(', ', array_filter([$venue_address, $venue_city, $venue_state, $venue_country]))),
                'organizer_id' => $organizer_id,
                'organizer_title' => $organizer_title,
                'description' => wp_trim_words(wp_strip_all_tags(get_the_excerpt($event_id) ?: get_post_field('post_content', $event_id)), 42),
                'category_name' => $category_name,
                'category_slug' => $category_slug,
                'color' => abs(crc32($category_slug)) % 4,
                'image' => get_the_post_thumbnail_url($event_id, 'medium_large'),
                'all_day' => get_post_meta($event_id, '_evqra_event_all_day', true) === '1',
            ];
            }
            $offset += count($occurrences);
        } while (count($occurrences) === 1000 && $offset < 100000);

        usort($events, static function ($a, $b) {
            return $a['start'] <=> $b['start'];
        });
        return $events;
    }

    private static function render_view($view, $date, $range, $events, $base_url, $category) {
        if ($view === 'month') {
            self::render_month($date, $range, $events, $base_url, $category);
        } elseif ($view === 'week') {
            self::render_week($range, $events, $base_url, $category);
        } elseif ($view === 'day') {
            self::render_list($events, true);
        } elseif ($view === 'photo') {
            self::render_photo($events);
        } elseif ($view === 'map') {
            self::render_map($events);
        } else {
            self::render_list($events, false);
        }
    }

    private static function render_month($date, $range, $events, $base_url, $category) {
        $days = [];
        for ($day = $range['start']; $day < $range['end']; $day = $day->modify('+1 day')) {
            $days[] = $day;
        }
        $show_weekends = (bool) get_option('evqra_calendar_show_weekends', 1);
        $first_day = max(0, min(6, absint(get_option('evqra_calendar_first_day', 0))));
        $labels = [];
        for ($i = 0; $i < 7; $i++) {
            $weekday_date = new DateTimeImmutable('Sunday +' . (($first_day + $i) % 7) . ' days', new DateTimeZone('UTC'));
            $labels[] = wp_date('D', $weekday_date->getTimestamp(), new DateTimeZone('UTC'));
        }
        $grid_class = $show_weekends ? 'evqra-calendar-month-grid' : 'evqra-calendar-month-grid evqra-calendar-month-grid--weekdays';
        $weekdays_class = $show_weekends ? 'evqra-calendar-weekdays' : 'evqra-calendar-weekdays evqra-calendar-weekdays--weekdays';
        echo '<div class="evqra-calendar-month"><div class="' . esc_attr($weekdays_class) . '">';
        foreach ($labels as $i => $label) {
            if (!$show_weekends && in_array(($first_day + $i) % 7, [0, 6], true)) continue;
            echo '<div class="evqra-calendar-weekday">' . esc_html($label) . '</div>';
        }
        echo '</div><div class="' . esc_attr($grid_class) . '">';
        foreach ($days as $day) {
            $weekday = (int) $day->format('w');
            if (!$show_weekends && in_array($weekday, [0, 6], true)) continue;
            echo '<div class="evqra-calendar-cell' . ($day->format('m') !== $date->format('m') ? ' is-outside-month' : '') . '">';
            echo '<a class="evqra-calendar-date" href="' . esc_url(self::url_for($base_url, $day, 'day', $category)) . '" aria-label="' . esc_attr(sprintf(__('View events on %s', 'eventqora'), wp_date(get_option('date_format'), $day->getTimestamp()))) . '"><time datetime="' . esc_attr($day->format('Y-m-d')) . '">' . esc_html($day->format('j')) . '</time><span class="screen-reader-text">' . esc_html__('View day', 'eventqora') . '</span></a>';
            $day_events = [];
            foreach ($events as $event) {
                if (self::event_overlaps_day($event, $day)) {
                    $day_events[] = $event;
                }
            }
            foreach (array_slice($day_events, 0, 2) as $event) {
                self::event_link($event, 'evqra-calendar-event');
            }
            if (count($day_events) > 2) {
                echo '<a class="evqra-calendar-more" href="' . esc_url(self::url_for($base_url, $day, 'day', $category)) . '">+' . esc_html(count($day_events) - 2) . ' ' . esc_html__('more events', 'eventqora') . '</a>';
            }
            echo '</div>';
        }
        echo '</div></div>';
    }

    private static function render_week($range, $events, $base_url, $category) {
        $show_weekends = (bool) get_option('evqra_calendar_show_weekends', 1);
        echo '<div class="evqra-calendar-week-wrap">';
        echo '<div class="evqra-calendar-week' . ($show_weekends ? '' : ' evqra-calendar-week--weekdays') . '">';
        for ($day = $range['start']; $day < $range['end']; $day = $day->modify('+1 day')) {
            if (!$show_weekends && in_array((int) $day->format('w'), [0, 6], true)) {
                continue;
            }
            $is_today = $day->format('Y-m-d') === current_time('Y-m-d');
            echo '<section class="evqra-calendar-week-day' . ($is_today ? ' is-today' : '') . '">';
            echo '<header class="evqra-calendar-week-day-header">';
            echo '<span class="evqra-calendar-week-day-name">' . esc_html(wp_date('l', $day->getTimestamp())) . '</span>';
            echo '<a class="evqra-calendar-week-day-date" href="' . esc_url(self::url_for($base_url, $day, 'day', $category)) . '"><time datetime="' . esc_attr($day->format('Y-m-d')) . '">' . esc_html(wp_date('M j', $day->getTimestamp())) . '</time></a>';
            echo '</header>';
            echo '<div class="evqra-calendar-week-day-events">';
            $day_events = [];
            foreach ($events as $event) {
                if (self::event_overlaps_day($event, $day)) {
                    $day_events[] = $event;
                }
            }
            if (!$day_events) {
                echo '<p class="evqra-calendar-empty-day">' . esc_html__('No events scheduled', 'eventqora') . '</p>';
            } else {
                foreach ($day_events as $event) {
                    self::event_link($event, 'evqra-calendar-event');
                }
            }
            echo '</div></section>';
        }
        echo '</div></div>';
    }

    private static function render_list($events, $single_day) {
        if (!$events) {
            echo '<p class="evqra-calendar-empty" role="status">' . esc_html__('No events found for this period.', 'eventqora') . '</p>';
            return;
        }
        echo '<div class="evqra-calendar-list">';
        $events_per_page = max(1, min(200, absint(get_option('evqra_events_per_page', 10))));
        foreach (array_slice($events, 0, $events_per_page) as $event) {
            echo '<article class="evqra-calendar-list-item"><time datetime="' . esc_attr($event['start']->format(DateTimeInterface::ATOM)) . '">' . esc_html(wp_date(get_option('date_format'), $event['start']->getTimestamp()));
            if (!$event['all_day']) {
                echo ' ' . esc_html(self::format_time($event['start']->getTimestamp()));
            }
            echo '</time>';
            self::event_link($event, 'evqra-calendar-event');
            if (!$event['all_day'] && $event['end'] instanceof DateTimeInterface && get_option('evqra_calendar_show_event_end', 1)) {
                echo '<span class="evqra-calendar-event-time">' . esc_html(self::format_time($event['end']->getTimestamp())) . '</span>';
            }
            echo '</article>';
        }
        echo '</div>';
    }

    private static function render_photo($events) {
        if (!$events) { self::render_list([], false); return; }
        echo '<div class="evqra-calendar-photo-grid">';
        foreach ($events as $event) {
            echo '<article class="evqra-calendar-photo-card">';
            if ($event['image']) echo '<a href="' . esc_url($event['url']) . '"><img src="' . esc_url($event['image']) . '" alt="' . esc_attr($event['title']) . '" loading="lazy"></a>';
            echo '<div class="evqra-calendar-photo-content"><time datetime="' . esc_attr($event['start']->format(DateTimeInterface::ATOM)) . '">' . esc_html(wp_date(get_option('date_format'), $event['start']->getTimestamp()));
            if (!$event['all_day']) echo ' ' . esc_html(self::format_time($event['start']->getTimestamp()));
            echo '</time>';
            self::event_link($event, 'evqra-calendar-event');
            echo '</div></article>';
        }
        echo '</div>';
    }

    private static function render_map($events) {
        if (!$events) { self::render_list([], false); return; }
        echo '<div class="evqra-calendar-map-list">';
        foreach ($events as $event) {
            $venue_id = $event['venue_id'];
            $address = $venue_id ? get_post_meta($venue_id, '_evqra_venue_address', true) : '';
            $city = $venue_id ? get_post_meta($venue_id, '_evqra_venue_city', true) : '';
            $state = $venue_id ? get_post_meta($venue_id, '_evqra_venue_state', true) : '';
            $country = $venue_id ? get_post_meta($venue_id, '_evqra_venue_country', true) : '';
            $location = trim(implode(', ', array_filter([$address, $city, $state, $country])));
            echo '<article class="evqra-calendar-map-item"><div><time datetime="' . esc_attr($event['start']->format(DateTimeInterface::ATOM)) . '">' . esc_html(wp_date(get_option('date_format'), $event['start']->getTimestamp())) . '</time>';
            self::event_link($event, 'evqra-calendar-event');
            if ($location) echo '<p>' . esc_html($location) . '</p>';
            echo '</div>';
            if ($location) echo '<a class="evqra-calendar-map-link" href="' . esc_url('https://www.google.com/maps/search/?api=1&query=' . rawurlencode($location)) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Open map', 'eventqora') . '</a>';
            echo '</article>';
        }
        echo '</div>';
    }

    private static function format_time($timestamp) {
        $format = get_option('evqra_calendar_time_format', 'wordpress');
        if ($format === '24h') {
            $format = 'H:i';
        } elseif ($format === '12h') {
            $format = 'g:i a';
        } else {
            $format = get_option('time_format');
        }
        return wp_date($format, $timestamp);
    }

    private static function event_link($event, $class) {
        $dialog_id = self::event_dialog_id($event);
        $time_label = $event['all_day']
            ? __('All day', 'eventqora')
            : self::format_time($event['start']->getTimestamp());
        echo '<a class="' . esc_attr($class) . ' evqra-calendar-event--color-' . absint($event['color']) . '" href="' . esc_url($event['url']) . '" data-evqra-dialog="' . esc_attr($dialog_id) . '" aria-haspopup="dialog">';
        echo '<span class="evqra-calendar-event-time">' . esc_html($time_label) . '</span>';
        echo '<span class="evqra-calendar-event-title">' . esc_html($event['title']) . '</span>';
        if (!empty($event['venue_title'])) echo '<span class="evqra-calendar-event-venue">' . esc_html($event['venue_title']) . '</span>';
        echo '</a>';
    }

    private static function event_dialog_id($event) {
        return 'evqra-event-dialog-' . absint($event['id']) . '-' . sanitize_key($event['start']->format('YmdHis'));
    }

    private static function render_event_dialogs($events) {
        $rendered = [];
        foreach ($events as $event) {
            $dialog_id = self::event_dialog_id($event);
            if (isset($rendered[$dialog_id])) {
                continue;
            }
            $rendered[$dialog_id] = true;
            ?>
            <div class="evqra-calendar-dialog-backdrop" data-evqra-backdrop="<?php echo esc_attr($dialog_id); ?>" hidden>
                <section id="<?php echo esc_attr($dialog_id); ?>" class="evqra-calendar-dialog" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr($dialog_id . '-title'); ?>" tabindex="-1">
                    <button type="button" class="evqra-calendar-dialog-close" data-evqra-close aria-label="<?php esc_attr_e('Close event details', 'eventqora'); ?>">×</button>
                    <?php if (!empty($event['image'])) : ?><img class="evqra-calendar-dialog-image" src="<?php echo esc_url($event['image']); ?>" alt="<?php echo esc_attr($event['title']); ?>" loading="lazy" /><?php endif; ?>
                    <?php if (!empty($event['category_name'])) : ?><span class="evqra-calendar-dialog-category evqra-calendar-event--color-<?php echo absint($event['color']); ?>"><?php echo esc_html($event['category_name']); ?></span><?php endif; ?>
                    <h3 id="<?php echo esc_attr($dialog_id . '-title'); ?>"><?php echo esc_html($event['title']); ?></h3>
                    <p class="evqra-calendar-dialog-meta"><span aria-hidden="true">▦</span><span><?php echo esc_html(wp_date(get_option('date_format'), $event['start']->getTimestamp())); ?></span></p>
                    <p class="evqra-calendar-dialog-meta"><span aria-hidden="true">◷</span><span><?php echo esc_html($event['all_day'] ? __('All day', 'eventqora') : wp_date(get_option('time_format'), $event['start']->getTimestamp()) . ($event['end'] instanceof DateTimeInterface ? ' – ' . self::format_time($event['end']->getTimestamp()) : '')); ?></span></p>
                    <?php if (!empty($event['venue_title'])) : ?><p class="evqra-calendar-dialog-meta"><span aria-hidden="true">⌖</span><span><strong><?php echo esc_html($event['venue_title']); ?></strong><?php if (!empty($event['venue_address'])) : ?><br /><span class="evqra-calendar-dialog-muted"><?php echo esc_html($event['venue_address']); ?></span><?php endif; ?></span></p><?php endif; ?>
                    <?php if (!empty($event['organizer_title'])) : ?><p class="evqra-calendar-dialog-meta"><span aria-hidden="true">♧</span><span><strong><?php echo esc_html($event['organizer_title']); ?></strong><br /><span class="evqra-calendar-dialog-muted"><?php esc_html_e('Organizer', 'eventqora'); ?></span></span></p><?php endif; ?>
                    <?php if (!empty($event['description'])) : ?><p class="evqra-calendar-dialog-description"><?php echo esc_html($event['description']); ?></p><?php endif; ?>
                    <a class="evqra-calendar-dialog-action" href="<?php echo esc_url($event['url']); ?>"><?php esc_html_e('View event details', 'eventqora'); ?> <span aria-hidden="true">→</span></a>
                </section>
            </div>
            <?php
        }
    }

    private static function event_overlaps_day($event, $day) {
        $day_start = $day->setTime(0, 0, 0);
        $day_end = $day_start->modify('+1 day');
        $event_end = $event['end'] instanceof DateTimeInterface
            ? $event['end']
            : $event['start']->modify('+1 second');
        return $event['start'] < $day_end && $event_end > $day_start;
    }

    private static function range_title($date, $view, $range) {
        if ($view === 'day') return wp_date(get_option('date_format'), $date->getTimestamp());
        if ($view === 'week') {
            $last_day = $range['end']->modify('-1 day');
            return wp_date('M j', $range['start']->getTimestamp()) . ' – ' . wp_date('M j, Y', $last_day->getTimestamp());
        }
        if ($view === 'month') return wp_date('F Y', $date->getTimestamp());
        $last_day = $range['end']->modify('-1 day');
        return wp_date('M j', $range['start']->getTimestamp()) . ' – ' . wp_date('M j, Y', $last_day->getTimestamp());
    }

    private static function view_label($view) {
        $labels = ['month' => __('Month', 'eventqora'), 'week' => __('Week', 'eventqora'), 'day' => __('Day', 'eventqora'), 'list' => __('List', 'eventqora'), 'photo' => __('Photo', 'eventqora'), 'map' => __('Map', 'eventqora')];
        return isset($labels[$view]) ? $labels[$view] : __('Month', 'eventqora');
    }

    private static function navigation_url($base_url, $date, $view, $direction, $category) {
        if ($view === 'day') $date = $date->modify(($direction > 0 ? '+' : '') . $direction . ' day');
        elseif ($view === 'week') $date = $date->modify(($direction > 0 ? '+' : '') . ($direction * 7) . ' days');
        elseif ($view === 'list' || $view === 'photo' || $view === 'map') $date = $date->modify(($direction > 0 ? '+' : '') . $direction . ' month');
        else $date = $date->modify(($direction > 0 ? '+' : '') . $direction . ' month');
        return self::url_for($base_url, $date, $view, $category);
    }

    private static function url_for($base_url, $date, $view, $category, $preserve_filters = true) {
        $args = ['evqra_calendar_date' => $date->format('Y-m-d'), 'evqra_calendar_view' => $view];
        if ($category) $args['evqra_calendar_category'] = $category;
        if ($preserve_filters) {
            $search = isset($_GET['evqra_calendar_search']) ? sanitize_text_field(wp_unslash($_GET['evqra_calendar_search'])) : '';
            $venue = isset($_GET['evqra_calendar_venue']) ? absint($_GET['evqra_calendar_venue']) : 0;
            $organizer = isset($_GET['evqra_calendar_organizer']) ? absint($_GET['evqra_calendar_organizer']) : 0;
            if ($search !== '') $args['evqra_calendar_search'] = $search;
            if ($venue) $args['evqra_calendar_venue'] = $venue;
            if ($organizer) $args['evqra_calendar_organizer'] = $organizer;
        }
        return add_query_arg($args, $base_url);
    }
}

EVQRA_Custom_Calendar::boot();
