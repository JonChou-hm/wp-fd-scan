<?php
/**
 * Core plugin file
 *
 * @since      1.0
 * @package    post-page-reaction
 * @author     Hamid Azad
 */

/*
 * If this file is called directly, abort.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shortcode class
 */
class PPR_ShortCode
{
    /**
     * Get all available reactions configuration
     *
     * @return array
     */
    private function ppr_get_available_reactions()
    {
        return array(
            'neutral' => array(
                'label' => __('Neutral', 'post-page-reaction'),
                'icon' => 'fa-face-meh',
                'db_column' => 'straight_face_count',
                'id' => 'reaction-meh'
            ),
            'smile' => array(
                'label' => __('Happy', 'post-page-reaction'),
                'icon' => 'fa-face-smile',
                'db_column' => 'smiley_face_count',
                'id' => 'reaction-smile'
            ),
            'sad' => array(
                'label' => __('Sad', 'post-page-reaction'),
                'icon' => 'fa-face-sad-tear',
                'db_column' => 'sad_face_count',
                'id' => 'reaction-sad'
            ),
            'shy' => array(
                'label' => __('Shy', 'post-page-reaction'),
                'icon' => 'fa-face-grin-tongue-wink',
                'db_column' => 'shy_count',
                'id' => 'reaction-shy'
            ),
            'angry' => array(
                'label' => __('Angry', 'post-page-reaction'),
                'icon' => 'fa-face-angry',
                'db_column' => 'angry_count',
                'id' => 'reaction-angry'
            ),
            'boring' => array(
                'label' => __('Boring', 'post-page-reaction'),
                'icon' => 'fa-face-rolling-eyes',
                'db_column' => 'boring_count',
                'id' => 'reaction-boring'
            ),
            'love' => array(
                'label' => __('Love', 'post-page-reaction'),
                'icon' => 'fa-face-grin-hearts',
                'db_column' => 'love_count',
                'id' => 'reaction-love'
            ),
            'surprised' => array(
                'label' => __('Surprised', 'post-page-reaction'),
                'icon' => 'fa-face-surprise',
                'db_column' => 'surprised_count',
                'id' => 'reaction-surprised'
            )
        );
    }

    /**
     * Get selected reactions from settings
     *
     * @return array
     */
    private function ppr_get_selected_reactions()
    {
        $selected = get_option('ppr_selected_reactions', array('neutral', 'smile', 'sad'));
        $available = $this->ppr_get_available_reactions();
        
        $reactions = array();
        foreach ($selected as $key) {
            if (isset($available[$key])) {
                $reactions[$key] = $available[$key];
            }
        }
        
        return $reactions;
    }

    public function ppr_register_shortcode()
    {
        add_shortcode('ppr-reaction', array($this, 'ppr_render_shortcode_content'));
    }

    public function ppr_render_shortcode_content($atts, $content = null)
    {
        $user_id = get_current_user_id();
        $guest_id = '';
        $is_guest = false;
        
        // Get settings
        $allow_guest_reactions = get_option('ppr_allow_guest_reactions', '0');
        $redirect_url = get_option('ppr_redirect_url', '');
        $selected_reactions = $this->ppr_get_selected_reactions();
        
        // Check if user is not logged in
        if (!is_user_logged_in()) {
            $is_guest = true;
            // Use IP address as guest identifier
            $guest_id = $this->ppr_get_guest_id();
            $user_id = 0; // Set user_id to 0 for guests
        }
        
        $post_type = null;
        $post_or_page_id = null;

        if (is_single() || is_page()) {
            $post_or_page_id = get_the_ID();
            $post_type = is_single() ? 'post' : 'page';
        }

        global $wpdb;

        $table_reactions = $wpdb->prefix . 'ppr_post_page_reactions';

        // Get total counts for each selected reaction
        $reaction_totals = array();
        foreach ($selected_reactions as $key => $reaction) {
            $reaction_totals[$key] = $wpdb->get_var($wpdb->prepare(
                "SELECT SUM({$reaction['db_column']}) FROM $table_reactions WHERE post_type = %s AND post_or_page_id = %d",
                $post_type,
                $post_or_page_id
            ));
            $reaction_totals[$key] = $reaction_totals[$key] ? $reaction_totals[$key] : 0;
        }

        // Query based on whether user is guest or logged in
        // Build SELECT columns dynamically
        $select_columns = array('id');
        foreach ($selected_reactions as $reaction) {
            $select_columns[] = $reaction['db_column'];
        }
        $select_str = implode(', ', $select_columns);
        
        if ($is_guest) {
            $query = $wpdb->prepare(
                "SELECT {$select_str} FROM $table_reactions WHERE guest_id = %s AND post_type = %s AND post_or_page_id = %d",
                $guest_id,
                $post_type,
                $post_or_page_id
            );
        } else {
            $query = $wpdb->prepare(
                "SELECT {$select_str} FROM $table_reactions WHERE user_id = %d AND post_type = %s AND post_or_page_id = %d",
                $user_id,
                $post_type,
                $post_or_page_id
            );
        }
        $existing_row = $wpdb->get_row($query);

        // Determine icon sizes based on user's existing reactions
        $user_reactions = array();
        if ($existing_row) {
            foreach ($selected_reactions as $key => $reaction) {
                $db_column = $reaction['db_column'];
                $user_reactions[$key] = isset($existing_row->$db_column) ? $existing_row->$db_column : 0;
            }
        }

        // Build left icons (interactive) HTML
        $left_icons_html = '';
        
        // Handle non-logged-in users based on settings
        $can_react = is_user_logged_in() || $allow_guest_reactions === '1';
        
        if ($can_react) {
            // User can react - show active icons
            foreach ($selected_reactions as $key => $reaction) {
                $icon_size = isset($user_reactions[$key]) && $user_reactions[$key] > 0 ? 'fa-xl' : 'fa-sm';
                $left_icons_html .= '<div class="reaction-icon">
                    <i class="fa-sharp fa-solid ' . esc_attr($reaction['icon']) . ' ppr-reaction ' . esc_attr($icon_size) . '" 
                       data-reaction="' . esc_attr($key) . '" 
                       id="' . esc_attr($reaction['id']) . '" 
                       data-user-id="' . esc_attr($user_id) . '" 
                       data-guest-id="' . esc_attr($guest_id) . '" 
                       data-post-type="' . esc_attr($post_type) . '" 
                       data-post-or-page-id="' . esc_attr($post_or_page_id) . '" 
                       data-db-column="' . esc_attr($reaction['db_column']) . '"></i>
                </div>';
            }
        } else {
            // User cannot react
            if (!empty($redirect_url)) {
                // Redirect is configured
                foreach ($selected_reactions as $key => $reaction) {
                    $left_icons_html .= '<div class="reaction-icon icon-redirect">
                        <i class="fa-sharp fa-solid ' . esc_attr($reaction['icon']) . ' ppr-redirect" data-redirect-url="' . esc_attr($redirect_url) . '"></i>
                    </div>';
                }
            } else {
                // No redirect - just show disabled icons
                foreach ($selected_reactions as $key => $reaction) {
                    $left_icons_html .= '<div class="reaction-icon icon-disabled">
                        <i class="fa-sharp fa-solid ' . esc_attr($reaction['icon']) . '"></i>
                    </div>';
                }
            }
        }
        
        $left_icons = '<div class="left-reaction-icons">' . $left_icons_html . '</div>';

        // Build right icons (counts) HTML
        $right_icons_html = '';
        foreach ($selected_reactions as $key => $reaction) {
            $count = isset($reaction_totals[$key]) ? $reaction_totals[$key] : 0;
            $right_icons_html .= '<div class="reaction-icon">
                <i class="fa-sharp fa-solid ' . esc_attr($reaction['icon']) . '"></i>
                <div class="reaction-count" id="' . esc_attr($reaction['id']) . '-count">' . esc_html($count) . '</div>
            </div>';
        }
        
        $right_icons = '<div class="right-reaction-icons">' . $right_icons_html . '</div>';

        // Get styling options
        $container_width = get_option('ppr_container_width', 'full');
        $bg_color = get_option('ppr_container_bg_color', '#ffffff');
        $bg_opacity = get_option('ppr_container_bg_opacity', '1');
        $border_color = get_option('ppr_container_border_color', '#e0e0e0');
        $shadow = get_option('ppr_container_shadow', '1');
        $radius = get_option('ppr_container_radius', '8');
        $icon_size = get_option('ppr_icon_size', '1.3');
        $icon_color = get_option('ppr_icon_color', 'default');
        $icon_custom_color = get_option('ppr_icon_custom_color', '#333333');
        $icon_opacity = get_option('ppr_icon_opacity', '1');

        // Build inline styles
        $container_styles = array();
        
        // Width styles
        if ($container_width === 'content') {
            $container_styles[] = 'max-width: 800px; width: 100%; margin-left: auto; margin-right: auto;';
        } else {
            $container_styles[] = 'width: 100%; max-width: 100%;';
        }
        
        // Background color with opacity
        $bg_rgb = $this->ppr_hex_to_rgb($bg_color);
        $container_styles[] = 'background-color: rgba(' . $bg_rgb['r'] . ', ' . $bg_rgb['g'] . ', ' . $bg_rgb['b'] . ', ' . esc_attr($bg_opacity) . ');';
        
        // Border
        $container_styles[] = 'border: 1px solid ' . esc_attr($border_color) . ';';
        
        // Border radius
        $container_styles[] = 'border-radius: ' . esc_attr($radius) . 'px;';
        
        // Shadow
        $shadow_styles = array(
            '0' => 'none',
            '1' => '0 2px 4px rgba(0, 0, 0, 0.1)',
            '2' => '0 4px 8px rgba(0, 0, 0, 0.15)',
            '3' => '0 8px 16px rgba(0, 0, 0, 0.2)'
        );
        $container_styles[] = 'box-shadow: ' . $shadow_styles[$shadow] . ';';
        
        $style_attr = 'style="' . implode(' ', $container_styles) . '"';
        $data_icon_size = 'data-icon-size="' . esc_attr($icon_size) . '"';
        $data_icon_color = 'data-icon-color="' . esc_attr($icon_color) . '"';
        $data_icon_custom_color = 'data-icon-custom-color="' . esc_attr($icon_custom_color) . '"';
        $data_icon_opacity = 'data-icon-opacity="' . esc_attr($icon_opacity) . '"';
        $width_class = 'ppr-width-' . esc_attr($container_width);

        return '<div class="reaction-container ' . $width_class . '" ' . $style_attr . ' ' . $data_icon_size . ' ' . $data_icon_color . ' ' . $data_icon_custom_color . ' ' . $data_icon_opacity . '>' . $left_icons . $right_icons . '</div>';
    }

    public function ppr_save_reaction_data()
    {
        if ( ! wp_verify_nonce( $_POST['nonce'], 'ppr-nonce-hamid' ) ) {
            die ( 'Busted!');
        }
        global $wpdb;
        $table_reactions = $wpdb->prefix . 'ppr_post_page_reactions';
        
        $user_id = intval($_POST['user_id']);
        $guest_id = isset($_POST['guest_id']) ? sanitize_text_field($_POST['guest_id']) : '';
        $post_type = sanitize_text_field($_POST['post_type']);
        $post_or_page_id = intval($_POST['post_or_page_id']);
        $clicked_reaction = sanitize_text_field($_POST['clicked_reaction']);
        $db_column = sanitize_text_field($_POST['db_column']);

        // Get all available reactions
        $available_reactions = $this->ppr_get_available_reactions();
        
        // Query based on whether user is guest or logged in
        if ($user_id == 0 && !empty($guest_id)) {
            $query = $wpdb->prepare(
                "SELECT id FROM $table_reactions WHERE guest_id = %s AND post_type = %s AND post_or_page_id = %d",
                $guest_id,
                $post_type,
                $post_or_page_id
            );
        } else {
            $query = $wpdb->prepare(
                "SELECT id FROM $table_reactions WHERE user_id = %d AND post_type = %s AND post_or_page_id = %d",
                $user_id,
                $post_type,
                $post_or_page_id
            );
        }
        $existing_row_id = $wpdb->get_var($query);

        // Build update data - reset all reactions to 0, then set clicked to 1
        $update_data = array();
        foreach ($available_reactions as $key => $reaction) {
            $update_data[$reaction['db_column']] = 0;
        }
        // Set the clicked reaction to 1
        if (isset($available_reactions[$clicked_reaction])) {
            $update_data[$db_column] = 1;
        }

        if ($existing_row_id) {
            // Update existing row
            $wpdb->update($table_reactions, $update_data, array('id' => $existing_row_id));
        } else {
            // Insert new row
            $data = array(
                'user_id' => $user_id,
                'guest_id' => $guest_id,
                'post_type' => $post_type,
                'post_or_page_id' => $post_or_page_id,
                'created_at' => current_time('mysql', 1),
            );
            
            // Merge with reaction counts
            $data = array_merge($data, $update_data);
            
            // Build format array dynamically
            $format = array('%d', '%s', '%s', '%d');
            foreach ($available_reactions as $reaction) {
                $format[] = '%d';
            }
            $format[] = '%s';
            
            $wpdb->insert($table_reactions, $data, $format);
        }

        if ($wpdb->last_error) {
            wp_send_json(array('error' => 'Error inserting data into the table: ' . $wpdb->last_error));
        } else {
            wp_send_json(array('success' => true, 'user_id' => $user_id));
        }
    }
    public function ppr_save_reaction_count_data()
    {
        // Make sure to sanitize the input values to prevent SQL injection
        if ( ! wp_verify_nonce( $_POST['nonce'], 'ppr-nonce-hamid' ) ) {
            die ( 'Busted!');
        }
        
        // Make sure to sanitize the input values to prevent SQL injection
        $post_type = sanitize_text_field($_POST['post_type']);
        $post_or_page_id = intval($_POST['post_or_page_id']);

        global $wpdb;
        $table_reactions = $wpdb->prefix . 'ppr_post_page_reactions';

        // Get all available reactions
        $available_reactions = $this->ppr_get_available_reactions();
        
        // Build response with all reaction counts
        $reaction_counts = array();
        foreach ($available_reactions as $key => $reaction) {
            $count = $wpdb->get_var($wpdb->prepare(
                "SELECT SUM({$reaction['db_column']}) FROM $table_reactions WHERE post_type = %s AND post_or_page_id = %d",
                $post_type,
                $post_or_page_id
            ));
            $reaction_counts[$reaction['id']] = $count ? $count : 0;
        }

        wp_send_json(array('success' => true, 'counts' => $reaction_counts));
    }

    /**
     * Get guest identifier based on IP address and user agent
     *
     * @return string
     */
    private function ppr_get_guest_id()
    {
        // Get visitor's IP address
        $ip_address = '';
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip_address = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip_address = $_SERVER['HTTP_X_FORWARDED_FOR'];
        } else {
            $ip_address = $_SERVER['REMOTE_ADDR'];
        }
        
        // Get user agent
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
        
        // Create a unique hash for this guest
        $guest_id = md5($ip_address . $user_agent);
        
        return $guest_id;
    }

    /**
     * Convert hex color to RGB
     *
     * @param string $hex
     * @return array
     */
    private function ppr_hex_to_rgb($hex)
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) == 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        return array(
            'r' => hexdec(substr($hex, 0, 2)),
            'g' => hexdec(substr($hex, 2, 2)),
            'b' => hexdec(substr($hex, 4, 2))
        );
    }
}
