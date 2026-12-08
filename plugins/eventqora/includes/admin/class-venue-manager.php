<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * First-class venue management.
 */

final class EVQRA_Venue_Manager {
    private static $event_counts = null;

    public function __construct() {
        add_action('init', [$this, 'register_post_type']);
        add_action('add_meta_boxes', [$this, 'add_meta_boxes']);
        add_action('save_post_evqra_venue', [$this, 'save_meta'], 10, 3);
        add_filter('manage_evqra_venue_posts_columns', [$this, 'admin_columns']);
        add_action('manage_evqra_venue_posts_custom_column', [$this, 'render_admin_column'], 10, 2);
    }

    public function register_post_type() {
        $labels = [
            'name' => __('Event Venues', 'eventqora'),
            'singular_name' => __('Event Venue', 'eventqora'),
            'add_new' => __('Add New Venue', 'eventqora'),
            'add_new_item' => __('Add New Venue', 'eventqora'),
            'edit_item' => __('Edit Venue', 'eventqora'),
            'new_item' => __('New Venue', 'eventqora'),
            'view_item' => __('View Venue', 'eventqora'),
            'search_items' => __('Search Venues', 'eventqora'),
            'not_found' => __('No venues found', 'eventqora'),
            'not_found_in_trash' => __('No venues found in Trash', 'eventqora'),
            'menu_name' => __('Event Venues', 'eventqora'),
        ];

        register_post_type('evqra_venue', [
            'labels' => $labels,
            'public' => true,
            'show_in_menu' => 'edit.php?post_type=evqra_event',
            'supports' => ['title', 'editor', 'thumbnail', 'excerpt'],
            'menu_icon' => 'dashicons-location-alt',
            'has_archive' => false,
            'rewrite' => ['slug' => 'venue', 'with_front' => false],
            'show_in_rest' => true,
            'publicly_queryable' => true,
            'query_var' => true,
        ]);
    }

    public function admin_columns($columns) {
        return [
            'cb'         => $columns['cb'] ?? '<input type="checkbox" />',
            'title'      => __('Venue', 'eventqora'),
            'evqra_location' => __('Location', 'eventqora'),
            'evqra_phone'  => __('Phone', 'eventqora'),
            'evqra_events' => __('Events', 'eventqora'),
            'evqra_website'=> __('Website', 'eventqora'),
            'date'       => $columns['date'] ?? __('Date', 'eventqora'),
        ];
    }

    public function render_admin_column($column, $post_id) {
        switch ($column) {
            case 'evqra_location':
                $parts = array_filter([
                    sanitize_text_field(get_post_meta($post_id, '_evqra_venue_city', true)),
                    sanitize_text_field(get_post_meta($post_id, '_evqra_venue_state', true)),
                    sanitize_text_field(get_post_meta($post_id, '_evqra_venue_country', true)),
                ]);
                echo $parts ? esc_html(implode(', ', $parts)) : '&mdash;';
                break;

            case 'evqra_phone':
                $phone = sanitize_text_field(get_post_meta($post_id, '_evqra_venue_phone', true));
                echo $phone ? esc_html($phone) : '&mdash;';
                break;

            case 'evqra_events':
                $counts = $this->get_event_counts();
                echo esc_html((string) ($counts[$post_id] ?? 0));
                break;

            case 'evqra_website':
                $website = esc_url(get_post_meta($post_id, '_evqra_venue_website', true));
                if ($website) {
                    printf('<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url($website), esc_html__('Visit', 'eventqora'));
                } else {
                    echo '&mdash;';
                }
                break;
        }
    }

    private function get_event_counts() {
        if (self::$event_counts !== null) return self::$event_counts;

        $counts = [];
        $post_ids = [];
        if (!empty($GLOBALS['wp_query']->posts)) {
            foreach ($GLOBALS['wp_query']->posts as $post) {
                if ($post instanceof WP_Post) $post_ids[] = (int) $post->ID;
            }
        }

        if (!$post_ids) {
            self::$event_counts = $counts;
            return $counts;
        }

        $events = get_posts([
            'post_type'      => 'evqra_event',
            'post__in'       => $post_ids,
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_query'     => [
                [
                    'key'     => '_evqra_event_venue_id',
                    'compare' => 'EXISTS',
                ],
            ],
        ]);
        foreach ($events as $event_id) {
            $venue_id = absint(get_post_meta($event_id, '_evqra_event_venue_id', true));
            if ($venue_id) {
                $counts[$venue_id] = ($counts[$venue_id] ?? 0) + 1;
            }
        }

        self::$event_counts = $counts;
        return $counts;
    }

    public function add_meta_boxes() {
        add_meta_box(
            'evqra_venue_meta',
            __('Venue Information', 'eventqora'),
            [$this, 'render_meta_box'],
            'evqra_venue',
            'normal',
            'default'
        );
    }

    public function render_meta_box($post) {
        wp_nonce_field('evqra_venue_meta_nonce', 'evqra_venue_meta_nonce_field');

        $fields = [
            'address', 'city', 'country', 'state', 'postal_code', 'phone', 'website',
            'lat', 'lng', 'show_map', 'show_map_link',
        ];
        foreach ($fields as $field) {
            ${$field} = get_post_meta($post->ID, '_evqra_venue_' . $field, true);
        }
        ?>
        <table class="form-table" role="presentation">
            <tr><th scope="row"><label for="evqra_venue_address">Address</label></th>
                <td><input type="text" name="evqra_venue_address" id="evqra_venue_address" class="widefat" value="<?php echo esc_attr($address); ?>" /></td></tr>
            <tr><th scope="row"><label for="evqra_venue_city">City</label></th>
                <td><input type="text" name="evqra_venue_city" id="evqra_venue_city" class="regular-text" value="<?php echo esc_attr($city); ?>" /></td></tr>
            <tr><th scope="row"><label for="evqra_venue_state">State / Province</label></th>
                <td><input type="text" name="evqra_venue_state" id="evqra_venue_state" class="regular-text" value="<?php echo esc_attr($state); ?>" /></td></tr>
            <tr><th scope="row"><label for="evqra_venue_postal_code">Postal Code</label></th>
                <td><input type="text" name="evqra_venue_postal_code" id="evqra_venue_postal_code" class="regular-text" value="<?php echo esc_attr($postal_code); ?>" /></td></tr>
            <tr><th scope="row"><label for="evqra_venue_country">Country</label></th>
                <td><input type="text" name="evqra_venue_country" id="evqra_venue_country" class="regular-text" value="<?php echo esc_attr($country); ?>" /></td></tr>
            <tr><th scope="row"><label for="evqra_venue_phone">Phone</label></th>
                <td><input type="text" name="evqra_venue_phone" id="evqra_venue_phone" class="regular-text" value="<?php echo esc_attr($phone); ?>" /></td></tr>
            <tr><th scope="row"><label for="evqra_venue_website">Website</label></th>
                <td><input type="url" name="evqra_venue_website" id="evqra_venue_website" class="widefat" value="<?php echo esc_attr($website); ?>" placeholder="https://example.com" /></td></tr>
            <tr><th scope="row"><label for="evqra_venue_lat">Latitude</label></th>
                <td><input type="number" step="any" name="evqra_venue_lat" id="evqra_venue_lat" class="regular-text" value="<?php echo esc_attr($lat); ?>" /></td></tr>
            <tr><th scope="row"><label for="evqra_venue_lng">Longitude</label></th>
                <td><input type="number" step="any" name="evqra_venue_lng" id="evqra_venue_lng" class="regular-text" value="<?php echo esc_attr($lng); ?>" /></td></tr>
            <tr><th scope="row"><?php esc_html_e('Map', 'eventqora'); ?></th>
                <td><label><input type="checkbox" name="evqra_venue_show_map" value="1" <?php checked($show_map, '1'); ?> /> <?php esc_html_e('Show an embedded map on the venue page.', 'eventqora'); ?></label><br>
                <label><input type="checkbox" name="evqra_venue_show_map_link" value="1" <?php checked($show_map_link, '1'); ?> /> <?php esc_html_e('Show a directions link.', 'eventqora'); ?></label></td></tr>
        </table>
        <?php
    }

    public function save_meta($post_id, $post, $update) {
        if (!isset($_POST['evqra_venue_meta_nonce_field'])) return;
        $nonce = sanitize_text_field(wp_unslash($_POST['evqra_venue_meta_nonce_field']));
        if (!wp_verify_nonce($nonce, 'evqra_venue_meta_nonce')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
        if (!$post instanceof WP_Post || $post->post_type !== 'evqra_venue') return;
        if (!current_user_can('edit_post', $post_id)) return;

        foreach (['address', 'city', 'state', 'postal_code', 'country', 'phone'] as $field) {
            $value = isset($_POST['evqra_venue_' . $field]) ? sanitize_text_field(wp_unslash($_POST['evqra_venue_' . $field])) : '';
            update_post_meta($post_id, '_evqra_venue_' . $field, $value);
        }

        $website = isset($_POST['evqra_venue_website']) ? esc_url_raw(wp_unslash($_POST['evqra_venue_website'])) : '';
        update_post_meta($post_id, '_evqra_venue_website', $website);

        $lat_raw = isset($_POST['evqra_venue_lat']) ? sanitize_text_field(wp_unslash($_POST['evqra_venue_lat'])) : '';
        $lng_raw = isset($_POST['evqra_venue_lng']) ? sanitize_text_field(wp_unslash($_POST['evqra_venue_lng'])) : '';
        $lat = $lat_raw !== '' ? (float) $lat_raw : '';
        $lng = $lng_raw !== '' ? (float) $lng_raw : '';
        if ($lat !== '') $lat = max(-90, min(90, $lat));
        if ($lng !== '') $lng = max(-180, min(180, $lng));
        update_post_meta($post_id, '_evqra_venue_lat', $lat);
        update_post_meta($post_id, '_evqra_venue_lng', $lng);
        update_post_meta($post_id, '_evqra_venue_show_map', isset($_POST['evqra_venue_show_map']) ? '1' : '0');
        update_post_meta($post_id, '_evqra_venue_show_map_link', isset($_POST['evqra_venue_show_map_link']) ? '1' : '0');
    }
}

new EVQRA_Venue_Manager();

