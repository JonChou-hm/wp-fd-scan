<?php
namespace PISOL\AAOT\ADMIN;

defined('ABSPATH') || exit;

/**
 * Class for bulk editing order tags in selected orders
 */
class Order_Tag_Bulk_Edit {
    
    /**
     * The single instance of this class
     *
     * @var Order_Tag_Bulk_Edit
     */
    private static $instance = null;

    public static function get_instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        // Add button and form to order list page
        add_action('admin_footer', array($this, 'add_bulk_edit_button_and_modal'));
        
        // Enqueue scripts and styles
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        
        // AJAX handler for bulk edit
        add_action('wp_ajax_pisol_aaot_bulk_edit_tags', array($this, 'handle_bulk_edit_ajax'));
    }

    /**
     * Enqueue scripts and styles for bulk edit functionality
     */
    public function enqueue_scripts($hook) {
        // Only load on order list pages
        if ($hook !== 'woocommerce_page_wc-orders' && $hook !== 'edit.php') {
            return;
        }

        $screen = get_current_screen();
        if (!$screen || ($screen->id !== 'woocommerce_page_wc-orders' && $screen->post_type !== 'shop_order')) {
            return;
        }

        wp_enqueue_script(
            'pisol-aaot-bulk-edit',
            plugin_dir_url(__FILE__) . 'assets/js/order-tag-bulk-edit.js',
            array('jquery', 'selectWoo'),
            PISOL_AAOT_VERSION,
            true
        );

        wp_localize_script('pisol-aaot-bulk-edit', 'pisolAAOTBulkEdit', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('pisol_aaot_bulk_edit_nonce'),
            'strings' => array(
                'no_orders_selected' => __('Please select at least one order.', 'auto-assign-order-tags-pro-for-woocommerce'),
                'no_tags_selected' => __('Please select at least one tag to add or remove.', 'auto-assign-order-tags-pro-for-woocommerce'),
                'processing' => __('Processing...', 'auto-assign-order-tags-pro-for-woocommerce'),
                'error' => __('An error occurred. Please try again.', 'auto-assign-order-tags-pro-for-woocommerce'),
            )
        ));

        wp_enqueue_style(
            'pisol-aaot-bulk-edit',
            plugin_dir_url(__FILE__) . 'assets/css/order-tag-bulk-edit.css',
            array(),
            PISOL_AAOT_VERSION
        );
    }

    /**
     * Add bulk edit button and modal form to order list page
     */
    public function add_bulk_edit_button_and_modal() {
        $screen = get_current_screen();
        if (!$screen || ($screen->id !== 'woocommerce_page_wc-orders' && $screen->post_type !== 'shop_order')) {
            return;
        }

        // Get all published tags
        $tags = $this->get_all_tags();
        ?>
        <div id="pisol-aaot-bulk-edit-modal" style="display:none;">
            <div class="pisol-aaot-modal-overlay"></div>
            <div class="pisol-aaot-modal-content">
                <div class="pisol-aaot-modal-header">
                    <h2><?php esc_html_e('Bulk Edit Order Tags', 'auto-assign-order-tags-pro-for-woocommerce'); ?></h2>
                    <button type="button" class="pisol-aaot-modal-close">&times;</button>
                </div>
                <div class="pisol-aaot-modal-body">
                    <form id="pisol-aaot-bulk-edit-form">
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="pisol-aaot-add-tags"><?php esc_html_e('Add Tags', 'auto-assign-order-tags-pro-for-woocommerce'); ?></label>
                                </th>
                                <td>
                                    <select id="pisol-aaot-add-tags" name="add_tags[]" multiple="multiple" style="width:100%;">
                                        <?php foreach ($tags as $tag_id => $tag_name) : ?>
                                            <option value="<?php echo esc_attr($tag_id); ?>"><?php echo esc_html($tag_name); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="description"><?php esc_html_e('Tags to add to the selected orders.', 'auto-assign-order-tags-pro-for-woocommerce'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="pisol-aaot-remove-tags"><?php esc_html_e('Remove Tags', 'auto-assign-order-tags-pro-for-woocommerce'); ?></label>
                                </th>
                                <td>
                                    <select id="pisol-aaot-remove-tags" name="remove_tags[]" multiple="multiple" style="width:100%;">
                                        <?php foreach ($tags as $tag_id => $tag_name) : ?>
                                            <option value="<?php echo esc_attr($tag_id); ?>"><?php echo esc_html($tag_name); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="description"><?php esc_html_e('Tags to remove from the selected orders.', 'auto-assign-order-tags-pro-for-woocommerce'); ?></p>
                                </td>
                            </tr>
                        </table>
                        <?php if (empty($tags)) : ?>
                            <p class="description"><?php esc_html_e('No tags available. Please create some tags first.', 'auto-assign-order-tags-pro-for-woocommerce'); ?></p>
                        <?php endif; ?>
                    </form>
                </div>
                <div class="pisol-aaot-modal-footer">
                    <button type="button" class="button button-secondary pisol-aaot-modal-cancel"><?php esc_html_e('Cancel', 'auto-assign-order-tags-pro-for-woocommerce'); ?></button>
                    <button type="button" class="button button-primary pisol-aaot-submit-bulk-edit"><?php esc_html_e('Apply', 'auto-assign-order-tags-pro-for-woocommerce'); ?></button>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Get all published tags
     * 
     * @return array Array of tag_id => tag_name
     */
    private function get_all_tags() {
        $tags = array();
        
        $tag_posts = get_posts(array(
            'post_type' => 'pisol_aaot_tags',
            'post_status' => 'publish',
            'numberposts' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ));
        
        if (empty($tag_posts)) {
            return array();
        }
        
        foreach ($tag_posts as $post) {
            $tags[$post->ID] = $post->post_title;
        }
        
        return $tags;
    }

    /**
     * Handle AJAX request for bulk editing tags
     */
    public function handle_bulk_edit_ajax() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'pisol_aaot_bulk_edit_nonce')) {
            wp_send_json_error(array(
                'message' => __('Security check failed.', 'auto-assign-order-tags-pro-for-woocommerce')
            ));
        }

        // Check user capabilities
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(array(
                'message' => __('You do not have permission to perform this action.', 'auto-assign-order-tags-pro-for-woocommerce')
            ));
        }

        // Get and validate input
        $add_tag_ids   = isset($_POST['add_tags']) ? array_map('intval', (array) $_POST['add_tags']) : array();
        $remove_tag_ids = isset($_POST['remove_tags']) ? array_map('intval', (array) $_POST['remove_tags']) : array();
        $order_ids     = isset($_POST['order_ids']) ? array_map('intval', (array) $_POST['order_ids']) : array();

        if (empty($order_ids)) {
            wp_send_json_error(array(
                'message' => __('No orders selected.', 'auto-assign-order-tags-pro-for-woocommerce')
            ));
        }

        if (empty($add_tag_ids) && empty($remove_tag_ids)) {
            wp_send_json_error(array(
                'message' => __('Please select at least one tag to add or remove.', 'auto-assign-order-tags-pro-for-woocommerce')
            ));
        }

        // Process each order: add first, then remove, then save once
        $processed = 0;
        $errors = array();

        foreach ($order_ids as $order_id) {
            // Check permission for each order
            if (!current_user_can('edit_post', $order_id)) {
                $errors[] = sprintf(__('No permission to edit order #%d', 'auto-assign-order-tags-pro-for-woocommerce'), $order_id);
                continue;
            }

            // Get order object (works with both classic and HPOS)
            $order = wc_get_order($order_id);
            if (!$order) {
                $errors[] = sprintf(__('Order #%d not found', 'auto-assign-order-tags-pro-for-woocommerce'), $order_id);
                continue;
            }

            // Get existing tags
            $existing_tags = $order->get_meta('_aaot_order_tags', true);
            if (!is_array($existing_tags)) {
                $existing_tags = array();
            }

            // Step 1: Add tags (merge without duplicates)
            if (!empty($add_tag_ids)) {
                $existing_tags = array_unique(array_merge($existing_tags, $add_tag_ids));
            }

            // Step 2: Remove tags
            if (!empty($remove_tag_ids)) {
                $existing_tags = array_diff($existing_tags, $remove_tag_ids);
            }

            // Update order meta (single save)
            $order->update_meta_data('_aaot_order_tags', array_values($existing_tags));
            $order->save_meta_data();

            $processed++;
        }

        // Prepare success message
        $parts = array();
        if (!empty($add_tag_ids)) {
            $parts[] = sprintf(
                _n(
                    '%d tag added',
                    '%d tags added',
                    count($add_tag_ids),
                    'auto-assign-order-tags-pro-for-woocommerce'
                ),
                count($add_tag_ids)
            );
        }
        if (!empty($remove_tag_ids)) {
            $parts[] = sprintf(
                _n(
                    '%d tag removed',
                    '%d tags removed',
                    count($remove_tag_ids),
                    'auto-assign-order-tags-pro-for-woocommerce'
                ),
                count($remove_tag_ids)
            );
        }
        $action_desc = implode(', ', $parts);
        $message = sprintf(
            _n(
                '%s from %d order.',
                '%s from %d orders.',
                $processed,
                'auto-assign-order-tags-pro-for-woocommerce'
            ),
            $action_desc,
            $processed
        );

        if (!empty($errors)) {
            $message .= ' ' . sprintf(__('Errors: %s', 'auto-assign-order-tags-pro-for-woocommerce'), implode(', ', $errors));
        }

        wp_send_json_success(array(
            'message' => $message,
            'processed' => $processed,
            'errors' => $errors
        ));
    }
}
