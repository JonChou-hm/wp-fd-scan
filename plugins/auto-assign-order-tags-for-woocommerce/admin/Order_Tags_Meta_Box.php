<?php
namespace PISOL\AAOT\ADMIN;

defined('ABSPATH') || exit;

/**
 * Class for displaying assigned order tags in the order edit screen
 */
class Order_Tags_Meta_Box {
    
    /**
     * The single instance of this class
     *
     * @var Order_Tags_Meta_Box
     */
    private static $instance = null;

    public static $screen_ids = ['shop_order', 'woocommerce_page_wc-orders'];

    /**
     * Main instance
     * 
     * Ensures only one instance is loaded or can be loaded.
     *
     * @return Order_Tags_Meta_Box
     */
    public static function get_instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    public function __construct() {
        // Add meta box to order edit screen
        add_action('add_meta_boxes', array($this, 'add_order_tags_meta_box'), 10);
        
        // Enqueue scripts and styles for admin
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        
        // Ajax handler for updating tags
        add_action('wp_ajax_pisol_aaot_edit_tag', array($this, 'ajax_update_order_tags'));
    }

    /**
     * Enqueue scripts and styles for the order tags meta box
     *
     * @param string $hook The current admin page
     */
    public function enqueue_scripts($hook) {
        // Check if user has appropriate permissions to edit orders
        if (!current_user_can('edit_shop_orders')) {
            return;
        }
        
        $current_screen = get_current_screen();
        $current_screen_id = $current_screen->id;
        if (in_array($current_screen_id, self::$screen_ids) || $current_screen_id == 'edit-shop_order') {
            // Enqueue SelectWoo from WooCommerce
            wp_enqueue_script('selectWoo');
            wp_enqueue_style('woocommerce_admin_styles');
            
            // Enqueue our custom scripts and styles
            wp_enqueue_script(
                'pisol-aaot-order-tags', 
                PISOL_AAOT_FOLDER_URL . 'admin/assets/js/order-tags-meta-box.js', 
                array('jquery', 'selectWoo'), 
                filemtime(PISOL_AAOT_FOLDER_PATH . 'admin/assets/js/order-tags-meta-box.js'), 
                true
            );
            
            wp_enqueue_style(
                'pisol-aaot-order-tags', 
                PISOL_AAOT_FOLDER_URL . 'admin/assets/css/order-tags-meta-box.css',
                array(),
                filemtime(PISOL_AAOT_FOLDER_PATH . 'admin/assets/css/order-tags-meta-box.css')
            );
            
            // Localize script with translations and variables
            wp_localize_script('pisol-aaot-order-tags', 'pisol_aaot_params', array(
                'select_placeholder' => __('Select tags...', 'auto-assign-order-tags-for-woocommerce'),
                'confirm_remove' => __('Are you sure you want to remove this tag?', 'auto-assign-order-tags-for-woocommerce'),
                'updating_text' => __('Updating...', 'auto-assign-order-tags-for-woocommerce'),
                'update_text' => __('Update Tags', 'auto-assign-order-tags-for-woocommerce'),
                'error_message' => __('An error occurred while updating tags.', 'auto-assign-order-tags-for-woocommerce'),
                'is_hpos' => $current_screen_id === 'woocommerce_page_wc-orders',
                'nonce' => wp_create_nonce('pisol_aaot_update_order_tags')
            ));
        }
    }

    /**
     * Register the order tags meta box
     */
    public function add_order_tags_meta_box() {
        add_meta_box(
            'pisol_aaot_order_tags',
            __('Order Tags', 'auto-assign-order-tags-for-woocommerce'),
            array($this, 'render_order_tags_meta_box'),
            self::$screen_ids,
            'side',
            'default'
        );
    }

    /**
     * Render the order tags meta box
     * 
     * @param \WP_Post $post Post object
     */
    public function render_order_tags_meta_box($post) {
        if(is_a($post, 'WP_Post')) {
            $order_id = $post->ID;
            $order = wc_get_order($order_id);
        }elseif(is_a($post, 'WC_Order')) {
            $order = $post;
            $order_id = $post->get_id();
        }
        
        
        if (!$order) {
            esc_html_e('Order not found.', 'auto-assign-order-tags-for-woocommerce');
            return;
        }
        
        // Get assigned tags
        $tag_ids = $order->get_meta('_aaot_order_tags', true);

        self::select_tags($tag_ids);
        
        if (!is_array($tag_ids) || empty($tag_ids)) {
            esc_html_e('No tags assigned to this order.', 'auto-assign-order-tags-for-woocommerce');
            return;
        }
        
        // Display current tags
        echo '<ul class="pisol-aaot-tags-list">';
        
        foreach ($tag_ids as $tag_id) {
            $tag = get_post($tag_id);
            if ($tag && $tag->post_type === 'pisol_aaot_tags') {
                // Get tag description for tooltip
                $description = $tag->post_content;
                $description_attr = !empty($description) ? esc_attr(wp_strip_all_tags($description)) : '';
                
                // Get tag color from meta if available
                $tag_color = get_post_meta($tag_id, '_pisol_aaot_tag_color', true);
                $style = !empty($tag_color) ? sprintf('background-color:%s;', esc_attr($tag_color)) : '';
                $text_color = '#fff';
                if (!empty($tag_color)) {
                    $text_color = self::get_contrast_color($tag_color);
                    $style = sprintf('background-color:%s; color:%s;', esc_attr($tag_color), esc_attr($text_color));
                }

                //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                printf(
                    '<li><span class="pisol-aaot-tag" style="%s">%s%s</span></li>',
                    esc_attr($style), // Custom inline style for background color
                    esc_html($tag->post_title),
                    !empty($description_attr) ? ' <span class="woocommerce-help-tip" data-tip="' . esc_attr($description_attr) . '" style="color:' . esc_attr($text_color) . '"></span>' : ''
                );
            }
        }
        
        echo '</ul>';
    }

    /**
     * Handle AJAX request to update order tags
     */
    public function ajax_update_order_tags() {
        // Check nonce for security
        if (!isset($_POST['security']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['security'])), 'pisol_aaot_update_order_tags')) {
            wp_send_json_error(array(
                'message' => __('Security check failed.', 'auto-assign-order-tags-for-woocommerce')
            ));
        }

        // Check required parameters
        if (!isset($_POST['order_id'])) {
            wp_send_json_error(array(
                'message' => __('Order ID is missing.', 'auto-assign-order-tags-for-woocommerce')
            ));
        }

        $order_id = intval($_POST['order_id']);
        $tag_ids = isset($_POST['tag_ids']) ? array_map('intval', (array)$_POST['tag_ids']) : array();
        
        // Get order
        $order = wc_get_order($order_id);
        if (!$order) {
            wp_send_json_error(array(
                'message' => __('Order not found.', 'auto-assign-order-tags-for-woocommerce')
            ));
        }

        // Get existing order tags before update
        $existing_tag_ids = $order->get_meta('_aaot_order_tags', true);
        if (!is_array($existing_tag_ids)) {
            $existing_tag_ids = array();
        }

        // Validate tag IDs
        foreach ($tag_ids as $key => $tag_id) {
            $tag = get_post($tag_id);
            if (!$tag || $tag->post_type !== 'pisol_aaot_tags') {
                unset($tag_ids[$key]);
            }
        }

        // Update order meta
        $order->update_meta_data('_aaot_order_tags', $tag_ids);
        $order->save_meta_data();
        
        // Identify newly added tags
        $added_tags = array_diff($tag_ids, $existing_tag_ids);
        
        // Trigger action for each newly added tag
        foreach ($added_tags as $tag_id) {
            /**
             * Action fired when a tag is applied to an order by admin
             *
             * @param int $tag_id Tag ID that was applied
             * @param int $order_id Order ID the tag was applied to
             * @param string $source Source of the tag application
             * @param bool $force Whether to force the execution
             */
            do_action('pisol_aaot_tag_applied', $tag_id, $order_id, 'admin-edit', false);
        }

        // Generate HTML for the updated meta box content
        ob_start();
        $this->render_order_tags_meta_box($order);
        $html = ob_get_clean();

        // Send success response
        wp_send_json_success(array(
            'message' => __('Order tags updated successfully.', 'auto-assign-order-tags-for-woocommerce'),
            'html' => $html
        ));
    }

    static function select_tags($tag_ids){

        if(!is_array($tag_ids)) {
            $tag_ids = array();
        }
        // Add multi-select dropdown for updating tags
        $args = array(
            'post_type'      => 'pisol_aaot_tags',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'post_status'    => 'publish',
        );

        $all_tags = get_posts($args);
        
        if (!empty($all_tags)) {
            wp_nonce_field('pisol_aaot_update_order_tags', 'pisol_aaot_tags_nonce');
            
            echo '<div class="pisol-aaot-tag-selector">';
            echo '<p><strong>' . esc_html__('Update Order Tags:', 'auto-assign-order-tags-for-woocommerce') . '</strong></p>';
            echo '<select name="pisol_aaot_order_tags[]" multiple="multiple" style="width: 100%; max-width: 100%;">';
            
            foreach ($all_tags as $tag) {
                $selected = in_array($tag->ID, $tag_ids) ? 'selected' : '';
                printf(
                    '<option value="%1$s" %2$s>%3$s</option>',
                    esc_attr($tag->ID),
                    esc_attr($selected),
                    esc_html($tag->post_title)
                );
            }
            
            echo '</select>';
            echo '<p><button type="button" class="button button-primary" name="pisol_aaot_update_tags">' . 
            esc_html__('Update Tags', 'auto-assign-order-tags-for-woocommerce') . 
            '</button></p>';
            echo '</div>';
        }
    }

    static function get_contrast_color($hexColor) {
        $hexColor = ltrim($hexColor, '#');

        if (strlen($hexColor) === 3) {
            $hexColor = $hexColor[0].$hexColor[0].$hexColor[1].$hexColor[1].$hexColor[2].$hexColor[2];
        }

        $r = hexdec(substr($hexColor, 0, 2));
        $g = hexdec(substr($hexColor, 2, 2));
        $b = hexdec(substr($hexColor, 4, 2));

        // Calculate luminance
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;

        return ($luminance > 0.5) ? '#000000' : '#FFFFFF';
    }
}
