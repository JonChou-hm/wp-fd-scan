<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}


class DominoPost_Update_Reminder
{
    public function __construct()
    {
        add_action('add_meta_boxes', array($this, 'add_meta_box'));
        add_action('save_post', array($this, 'save_meta_box'));
        add_action('admin_notices', array($this, 'show_admin_notifications'));
        add_action('admin_init', array($this, 'handle_notification_actions'));
        add_filter('the_content', array($this, 'add_last_updated_notice'));
    }

    /**
     * Add meta box for update reminders + Related Posts selection
     */
    public function add_meta_box($post_type)
    {
        $allowed_post_types = array('post', 'page');
        
        if (!in_array($post_type, $allowed_post_types)) {
            return;
        }

        // Update Reminder
        add_meta_box(
            'dominopost_update_reminder',
            __('Update Reminder', 'dominopost-advanced-post-editor'),
            array($this, 'render_reminder_meta_box'),
            $post_type,
            'side',
            'default'
        );
        
        // Related Posts Manual Selection
        add_meta_box(
            'dominopost_related_posts_select',
            __('Related Posts', 'dominopost-advanced-post-editor'),
            array($this, 'render_related_posts_meta_box'),
            $post_type,
            'side',
            'default'
        );
    }

    /**
     * Render reminder meta box
     */
    public function render_reminder_meta_box($post)
    {
        wp_nonce_field('dominopost_update_reminder_nonce', 'dominopost_update_reminder_nonce');
        
        $reminder_date = get_post_meta($post->ID, '_dominopost_reminder_date', true);
        $evergreen = get_post_meta($post->ID, '_dominopost_evergreen', true);
        $last_updated = get_post_meta($post->ID, '_dominopost_last_updated', true);
        
        $is_evergreen = ($evergreen === '1');
        ?>
        <div class="dp-reminder-container">
            <!-- Evergreen Status Card -->
            <div class="dp-reminder-card <?php echo $is_evergreen ? 'dp-card-evergreen' : 'dp-card-standard'; ?>" id="dp-reminder-status-card">
                <label class="dp-reminder-checkbox-label">
                    <input type="checkbox" name="dominopost_evergreen" id="dp-reminder-evergreen-toggle" value="1" <?php checked($is_evergreen); ?> />
                    <span class="dp-reminder-checkbox-text"><?php esc_html_e('Mark as Evergreen', 'dominopost-advanced-post-editor'); ?></span>
                </label>
                <p class="dp-reminder-card-desc"><?php esc_html_e("Evergreen content doesn't trigger update reminders.", 'dominopost-advanced-post-editor'); ?></p>
            </div>

            <!-- Date Picker Field -->
            <div class="dp-reminder-field" id="dp-reminder-date-wrapper" style="<?php echo $is_evergreen ? 'display:none;' : ''; ?>">
                <label class="dp-reminder-label"><?php esc_html_e('NEXT REVIEW DATE', 'dominopost-advanced-post-editor'); ?></label>
                <div class="dp-reminder-input-wrap">
                    <input type="date" name="dominopost_reminder_date" id="dp-reminder-date-input" class="dp-reminder-input" value="<?php echo esc_attr($reminder_date); ?>" />
                    <span class="dashicons dashicons-calendar-alt dp-reminder-calendar-icon"></span>
                </div>
            </div>

            <!-- Last Updated Box -->
            <?php if ($last_updated): ?>
                <div class="dp-reminder-last-updated">
                    <div class="dp-last-updated-left">
                        <span class="dashicons dashicons-clock"></span>
                        <span><?php esc_html_e('Last Updated', 'dominopost-advanced-post-editor'); ?></span>
                    </div>
                    <span class="dp-last-updated-date"><?php echo esc_html(wp_date('F j, Y', strtotime($last_updated))); ?></span>
                </div>
            <?php endif; ?>

            <!-- Action Button -->
            <input type="hidden" name="dominopost_mark_updated" id="dp-mark-updated-hidden" value="0" />
            <button type="button" id="dp-reminder-mark-updated-btn" class="button dp-reminder-btn-primary">
                <span class="dashicons dashicons-yes-alt"></span>
                <?php esc_html_e('Mark as Updated Now', 'dominopost-advanced-post-editor'); ?>
            </button>
        </div>
        <?php
    }

    /**
     * Render related posts meta box
     */
    public function render_related_posts_meta_box($post)
    {
        wp_nonce_field('dominopost_related_posts_nonce', 'dominopost_related_posts_nonce');
        
        $selected_posts = get_post_meta($post->ID, '_dominopost_related_posts', true);
        if (!is_array($selected_posts)) {
            $selected_posts = array();
        }
        
        // Get all posts to select from
        $all_posts_raw = get_posts(array(
            'post_type' => 'post',
            'posts_per_page' => -1,
            'post__not_in' => array($post->ID),
            'orderby' => 'title',
            'order' => 'ASC'
        ));
        
        ?>
        <div class="dp-related-container">
            <!-- Selected badge list -->
            <div class="dp-related-selected-section">
                <span class="dp-related-section-title"><?php esc_html_e('SELECTED ARTICLES', 'dominopost-advanced-post-editor'); ?></span>
                <div id="dp-related-selected-badges" class="dp-related-badges-wrap">
                    <?php 
                    $has_selected = false;
                    foreach ($all_posts_raw as $p) {
                        if (in_array($p->ID, $selected_posts)) {
                            $has_selected = true;
                            ?>
                            <div class="dp-related-badge" data-id="<?php echo esc_attr($p->ID); ?>">
                                <span class="dp-related-badge-text"><?php echo esc_html($p->post_title); ?></span>
                                <span class="dp-related-badge-remove">&times;</span>
                            </div>
                            <?php
                        }
                    }
                    if (!$has_selected) {
                        echo '<p class="dp-related-empty-msg">' . esc_html__('No articles selected.', 'dominopost-advanced-post-editor') . '</p>';
                    }
                    ?>
                </div>
            </div>

            <!-- Search field -->
            <div class="dp-related-search-wrap">
                <span class="dashicons dashicons-search dp-search-icon"></span>
                <input type="text" id="dp-related-search-input" class="dp-related-search-input" placeholder="<?php esc_attr_e('Search articles...', 'dominopost-advanced-post-editor'); ?>" />
            </div>

            <!-- Scrollable Selector List -->
            <div class="dp-related-list-wrap">
                <ul class="dp-related-list" id="dp-related-items-list">
                    <?php foreach ($all_posts_raw as $p): 
                        $is_checked = in_array($p->ID, $selected_posts);
                        ?>
                        <li class="dp-related-item <?php echo $is_checked ? 'dp-item-selected' : ''; ?>" data-id="<?php echo esc_attr($p->ID); ?>" data-title="<?php echo esc_attr($p->post_title); ?>">
                            <label class="dp-related-item-label">
                                <input type="checkbox" name="dominopost_related_posts[]" class="dp-related-checkbox" value="<?php echo esc_attr($p->ID); ?>" <?php checked($is_checked); ?> />
                                <span class="dp-related-item-title"><?php echo esc_html($p->post_title); ?></span>
                            </label>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <?php
    }

    /**
     * Save meta box data
     */
    public function save_meta_box($post_id)
    {
        // Save reminder
        if (isset($_POST['dominopost_update_reminder_nonce']) && 
            wp_verify_nonce($_POST['dominopost_update_reminder_nonce'], 'dominopost_update_reminder_nonce')) {
            
            if (current_user_can('edit_post', $post_id)) {
                // Save evergreen status
                $evergreen = isset($_POST['dominopost_evergreen']) ? '1' : '0';
                update_post_meta($post_id, '_dominopost_evergreen', $evergreen);

                // Save reminder date
                if (isset($_POST['dominopost_reminder_date']) && !empty($_POST['dominopost_reminder_date'])) {
                    update_post_meta($post_id, '_dominopost_reminder_date', sanitize_text_field($_POST['dominopost_reminder_date']));
                }

                // Mark as updated
                if (isset($_POST['dominopost_mark_updated']) && $_POST['dominopost_mark_updated'] === '1') {
                    update_post_meta($post_id, '_dominopost_last_updated', current_time('mysql'));
                    
                    // Set next reminder based on interval
                    $options = get_option('dominopost_general_options', array());
                    $interval = isset($options['reminder_interval']) ? intval($options['reminder_interval']) : 60;
                    $next_date = gmdate( 'Y-m-d', strtotime( "+{$interval} days" ) );
                    update_post_meta($post_id, '_dominopost_reminder_date', $next_date);
                }
            }
        }
        
        // Save related posts
        if (isset($_POST['dominopost_related_posts_nonce']) && 
            wp_verify_nonce($_POST['dominopost_related_posts_nonce'], 'dominopost_related_posts_nonce')) {
            
            if (current_user_can('edit_post', $post_id)) {
                $selected = isset($_POST['dominopost_related_posts']) ? array_map('intval', $_POST['dominopost_related_posts']) : array();
                update_post_meta($post_id, '_dominopost_related_posts', $selected);
            }
        }
    }

    /**
     * Show admin notifications for posts needing update
     */
    public function show_admin_notifications()
    {
        $screen = get_current_screen();
        if (!$screen || $screen->base !== 'dashboard') {
            return;
        }

        $posts = $this->get_posts_needing_update(10);
        
        if (empty($posts)) {
            return;
        }

        foreach ($posts as $post) {
            $reminder_date = get_post_meta($post->ID, '_dominopost_reminder_date', true);
            $days_overdue = floor((strtotime('today') - strtotime($reminder_date)) / 86400);
            
            // Check if already dismissed temporarily
            $dismissed_until = get_transient('dominopost_reminder_dismissed_' . $post->ID);
            if ($dismissed_until) {
                continue;
            }
            
            $notified_action = add_query_arg(array(
                'action' => 'dominopost_notified',
                'post_id' => $post->ID,
                'nonce' => wp_create_nonce('dominopost_reminder_' . $post->ID)
            ), admin_url('index.php'));
            
            $remind_later_action = add_query_arg(array(
                'action' => 'dominopost_remind_later',
                'post_id' => $post->ID,
                'nonce' => wp_create_nonce('dominopost_reminder_' . $post->ID)
            ), admin_url('index.php'));
            
            ?>
            <div class="notice notice-warning is-dismissible dominopost-update-notice">
                <p>
                    <strong><?php esc_html_e('Content needs update:', 'dominopost-advanced-post-editor'); ?></strong>
                    <a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>"><?php echo esc_html($post->post_title); ?></a>
                    <?php if ($days_overdue > 0): ?>
                        - <span style="color: #dc3232;"><?php
                            /* translators: %d: Number of days a post update is overdue */
                            printf( esc_html__( '%d days overdue', 'dominopost-advanced-post-editor' ), (int) $days_overdue );
                        ?></span>
                    <?php else: ?>
                        - <?php esc_html_e('Due today', 'dominopost-advanced-post-editor'); ?>
                    <?php endif; ?>
                </p>
                <p>
                    <a href="<?php echo esc_url($notified_action); ?>" class="button button-primary">
                        <?php esc_html_e('Notified', 'dominopost-advanced-post-editor'); ?>
                    </a>
                    <a href="<?php echo esc_url($remind_later_action); ?>" class="button">
                        <?php esc_html_e('Remind me 2 days later', 'dominopost-advanced-post-editor'); ?>
                    </a>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Handle notification action clicks
     */
    public function handle_notification_actions()
    {
        if (!isset($_GET['action']) || !isset($_GET['post_id']) || !isset($_GET['nonce'])) {
            return;
        }

        $action = sanitize_text_field($_GET['action']);
        $post_id = intval($_GET['post_id']);
        
        if (!wp_verify_nonce($_GET['nonce'], 'dominopost_reminder_' . $post_id)) {
            return;
        }

        if ($action === 'dominopost_notified') {
            // Mark as done - update the reminder to 60 days from now
            $options = get_option('dominopost_general_options', array());
            $interval = isset($options['reminder_interval']) ? intval($options['reminder_interval']) : 60;
            $next_date = gmdate( 'Y-m-d', strtotime( "+{$interval} days" ) );
            update_post_meta($post_id, '_dominopost_reminder_date', $next_date);
            update_post_meta($post_id, '_dominopost_last_updated', current_time('mysql'));
            
            wp_safe_redirect( admin_url( 'index.php' ) );
            exit;
        }
        
        if ($action === 'dominopost_remind_later') {
            // Postpone for 2 days using transient
            set_transient('dominopost_reminder_dismissed_' . $post_id, time(), 2 * DAY_IN_SECONDS);
            
            wp_safe_redirect( admin_url( 'index.php' ) );
            exit;
        }
    }

    /**
     * Get posts needing update
     */
    public function get_posts_needing_update($limit = 10)
    {
        $args = array(
            'post_type' => array('post', 'page'),
            'post_status' => 'publish',
            'posts_per_page' => $limit,
            'meta_query' => array(
                array(
                    'key' => '_dominopost_evergreen',
                    'compare' => 'NOT EXISTS'
                ),
                array(
                    'key' => '_dominopost_reminder_date',
                    'value' => gmdate( 'Y-m-d' ),
                    'compare' => '<=',
                    'type' => 'DATE'
                )
            ),
            'orderby' => 'meta_value',
            'order' => 'ASC'
        );

        return get_posts($args);
    }

    /**
     * Add "Last Updated" notice to content
     */
    public function add_last_updated_notice($content)
    {
        if (!is_single() || !in_the_loop()) {
            return $content;
        }

        $options = get_option('dominopost_general_options', array());
        $show_updated = isset($options['show_last_updated']) ? $options['show_last_updated'] : '0';
        
        if ($show_updated !== '1') {
            return $content;
        }

        global $post;
        $last_updated = get_post_meta($post->ID, '_dominopost_last_updated', true);
        
        if (!$last_updated) {
            return $content;
        }

        $notice = '<div class="dominopost-last-updated">';
        $notice .= '<span class="dominopost-updated-icon">🔄</span> ';
        $notice .= '<strong>' . esc_html__('Last Updated:', 'dominopost-advanced-post-editor') . '</strong> ';
        $notice .= esc_html( wp_date( 'F j, Y', strtotime( $last_updated ) ) );
        $notice .= '</div>';

        return $notice . $content;
    }
}
