<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * First-class event organizer management.
 */
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Organizer_Manager {
    private static $event_counts = null;

    public function __construct() {
        add_action('init', [$this, 'register_post_type']);
        add_action('add_meta_boxes', [$this, 'add_meta_box']);
        add_action('save_post_evqra_organizer', [$this, 'save_meta'], 10, 3);
        add_filter('manage_evqra_organizer_posts_columns', [$this, 'admin_columns']);
        add_action('manage_evqra_organizer_posts_custom_column', [$this, 'render_admin_column'], 10, 2);
    }

    public function register_post_type() {
        $labels = [
            'name' => __('Organizers', 'eventqora'),
            'singular_name' => __('Organizer', 'eventqora'),
            'add_new' => __('Add New Organizer', 'eventqora'),
            'add_new_item' => __('Add New Organizer', 'eventqora'),
            'edit_item' => __('Edit Organizer', 'eventqora'),
            'new_item' => __('New Organizer', 'eventqora'),
            'view_item' => __('View Organizer', 'eventqora'),
            'search_items' => __('Search Organizers', 'eventqora'),
            'not_found' => __('No organizers found', 'eventqora'),
            'not_found_in_trash' => __('No organizers found in Trash', 'eventqora'),
            'menu_name' => __('Organizers', 'eventqora'),
        ];

        register_post_type('evqra_organizer', [
            'labels' => $labels,
            'public' => true,
            'show_ui' => true,
            'show_in_menu' => 'edit.php?post_type=evqra_event',
            'show_in_rest' => true,
            'supports' => ['title', 'editor', 'thumbnail', 'excerpt'],
            'menu_icon' => 'dashicons-groups',
            'has_archive' => false,
            'rewrite' => ['slug' => 'organizer', 'with_front' => false],
            'publicly_queryable' => true,
            'query_var' => true,
        ]);
    }

    public function admin_columns($columns) {
        return [
            'cb'        => $columns['cb'] ?? '<input type="checkbox" />',
            'title'     => __('Organizer', 'eventqora'),
            'evqra_email' => __('Email', 'eventqora'),
            'evqra_phone' => __('Phone', 'eventqora'),
            'evqra_events'=> __('Events', 'eventqora'),
            'date'      => $columns['date'] ?? __('Date', 'eventqora'),
        ];
    }

    public function render_admin_column($column, $post_id) {
        switch ($column) {
            case 'evqra_email':
                $email = sanitize_email(get_post_meta($post_id, '_evqra_organizer_email', true));
                if ($email) {
                    printf('<a href="mailto:%s">%s</a>', esc_attr($email), esc_html($email));
                } else {
                    echo '&mdash;';
                }
                break;

            case 'evqra_phone':
                $phone = sanitize_text_field(get_post_meta($post_id, '_evqra_organizer_phone', true));
                echo $phone ? esc_html($phone) : '&mdash;';
                break;

            case 'evqra_events':
                $counts = $this->get_event_counts();
                echo esc_html((string) ($counts[$post_id] ?? 0));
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
                    'key'     => '_evqra_event_organizer_id',
                    'compare' => 'EXISTS',
                ],
            ],
        ]);
        foreach ($events as $event_id) {
            $organizer_id = absint(get_post_meta($event_id, '_evqra_event_organizer_id', true));
            if ($organizer_id) {
                $counts[$organizer_id] = ($counts[$organizer_id] ?? 0) + 1;
            }
        }

        self::$event_counts = $counts;
        return $counts;
    }

    public function add_meta_box() {
        add_meta_box(
            'evqra_organizer_details',
            __('Organizer Details', 'eventqora'),
            [$this, 'render_meta_box'],
            'evqra_organizer',
            'normal',
            'high'
        );
    }

    public function render_meta_box($post) {
        wp_nonce_field('evqra_organizer_meta_nonce', 'evqra_organizer_meta_nonce_field');
        $fields = [
            'email' => __('Email', 'eventqora'),
            'phone' => __('Phone', 'eventqora'),
            'website' => __('Website', 'eventqora'),
            'facebook' => __('Facebook', 'eventqora'),
            'instagram' => __('Instagram', 'eventqora'),
            'linkedin' => __('LinkedIn', 'eventqora'),
            'twitter' => __('X / Twitter', 'eventqora'),
        ];
        ?>
        <div class="evqra-organizer-fields">
            <p><?php esc_html_e('These details are shown on organizer profiles and can be reused across events.', 'eventqora'); ?></p>
            <table class="form-table" role="presentation">
                <?php foreach ($fields as $key => $label) :
                    $value = get_post_meta($post->ID, '_evqra_organizer_' . $key, true);
                    $type = $key === 'email' ? 'email' : ($key === 'website' || in_array($key, ['facebook', 'instagram', 'linkedin', 'twitter'], true) ? 'url' : 'text');
                    ?>
                    <tr>
                        <th scope="row"><label for="evqra_organizer_<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
                        <td><input type="<?php echo esc_attr($type); ?>" class="regular-text" id="evqra_organizer_<?php echo esc_attr($key); ?>" name="evqra_organizer_<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value); ?>" /></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
        <?php
    }

    public function save_meta($post_id, $post, $update) {
        if (!isset($_POST['evqra_organizer_meta_nonce_field']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['evqra_organizer_meta_nonce_field'])), 'evqra_organizer_meta_nonce')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
        if (!$post instanceof WP_Post || $post->post_type !== 'evqra_organizer') return;
        if (!current_user_can('edit_post', $post_id)) return;

        $text_fields = ['phone'];
        $url_fields = ['website', 'facebook', 'instagram', 'linkedin', 'twitter'];
        foreach ($text_fields as $field) {
            $value = isset($_POST['evqra_organizer_' . $field]) ? sanitize_text_field(wp_unslash($_POST['evqra_organizer_' . $field])) : '';
            update_post_meta($post_id, '_evqra_organizer_' . $field, $value);
        }
        $email = isset($_POST['evqra_organizer_email']) ? sanitize_email(wp_unslash($_POST['evqra_organizer_email'])) : '';
        update_post_meta($post_id, '_evqra_organizer_email', $email);
        foreach ($url_fields as $field) {
            $value = isset($_POST['evqra_organizer_' . $field]) ? esc_url_raw(wp_unslash($_POST['evqra_organizer_' . $field])) : '';
            update_post_meta($post_id, '_evqra_organizer_' . $field, $value);
        }
    }
}

new EVQRA_Organizer_Manager();

