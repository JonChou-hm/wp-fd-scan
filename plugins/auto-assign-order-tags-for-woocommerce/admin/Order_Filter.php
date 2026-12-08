<?php
namespace PISOL\AAOT\ADMIN;


defined('ABSPATH') || exit;


class Order_Filter {
    private static $instance = null;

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
        // Add filter to shop order screen (classic)
        add_action('restrict_manage_posts', array($this, 'add_order_tags_filter'));
        
        // Add filter to shop order screen (HPOS)
        add_action('woocommerce_order_list_table_restrict_manage_orders', array($this, 'add_order_tags_filter'));
        
        // Modify the query to filter by tags
        add_action('pre_get_posts', array($this, 'filter_orders_by_tag'), PHP_INT_MAX);
        
        // For HPOS
        add_filter('woocommerce_shop_order_list_table_prepare_items_query_args', array($this, 'filter_orders_by_tag_hpos'), PHP_INT_MAX);

        // Enqueue scripts
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
    }

    /**
     * Enqueue necessary scripts and styles for the filter
     */
    public function enqueue_scripts($hook) {
        global $typenow, $pagenow;

        // Only on order list screens
        if (('edit.php' !== $pagenow || 'shop_order' !== $typenow) && 
            (!isset($_GET['page']) || $_GET['page'] !== 'wc-orders')) {
            return;
        }
        
        // Enqueue SelectWoo for the filter dropdown
        wp_enqueue_script('selectWoo');
        wp_enqueue_style('woocommerce_admin_styles');
        
        // Get currently selected tags for placeholder text
        $current_tags = isset($_GET['pisol_order_tag']) ? array_map('absint', (array) $_GET['pisol_order_tag']) : array();
        
        // Add inline script to initialize SelectWoo
        $inline_script = "
            jQuery(document).ready(function($) {
                if (typeof $.fn.selectWoo !== 'undefined') {
                    $('.pisol-order-tags-filter').selectWoo({
                    placeholder: '" . esc_js(__('Filter by order tags', 'auto-assign-order-tags-for-woocommerce')) . "',
                    allowClear: true,
                    width: '200px'
                    });
                }
            });
        ";
        
        wp_add_inline_script('jquery', $inline_script);
    }

    /**
     * Add the order tags filter dropdown
     */
    public function add_order_tags_filter() {
        global $typenow, $pagenow;

        // Only on order list screens
        if (('edit.php' !== $pagenow || 'shop_order' !== $typenow) && 
            (!isset($_GET['page']) || $_GET['page'] !== 'wc-orders')) {
            return;
        }

        // Get all order tags
        $args = array(
            'post_type'      => 'pisol_aaot_tags',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'post_status'    => 'publish',
        );

        $all_tags = get_posts($args);
        
        if (empty($all_tags)) {
            return;
        }

        // Get currently selected tags
        $current_tags = isset($_GET['pisol_order_tag']) ? array_map('absint', (array) $_GET['pisol_order_tag']) : array();
        
        // Get filter logic (AND/OR)
        $filter_logic = isset($_GET['pisol_tag_filter_logic']) ? sanitize_text_field(wp_unslash($_GET['pisol_tag_filter_logic'])) : 'OR';

        // Output the filter fields wrapped in a div
        ?>
        <div class="pisol-order-tag-filter-group" style="display: inline-block; margin-right: 8px; border:1px solid #ccc; padding: 5px; border-radius: 3px; float:left;">
            <select name="pisol_tag_filter_logic" class="pisol-tag-filter-logic" style="margin-right: 8px; vertical-align: middle;">
                <option value="OR" <?php selected($filter_logic, 'OR'); ?>><?php esc_html_e('Any tag (OR)', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                <option value="AND" <?php selected($filter_logic, 'AND'); ?>><?php esc_html_e('All tags (AND)', 'auto-assign-order-tags-for-woocommerce'); ?></option>
            </select>
            
            <!-- Output select field for tags -->
            <select name="pisol_order_tag[]" class="pisol-order-tags-filter" multiple="multiple" data-placeholder="<?php esc_attr_e('Filter by order tags', 'auto-assign-order-tags-for-woocommerce'); ?>">
                <?php foreach ($all_tags as $tag) : ?>
                    <option value="<?php echo esc_attr($tag->ID); ?>" <?php echo in_array($tag->ID, $current_tags) ? 'selected="selected"' : ''; ?>>
                        <?php echo esc_html($tag->post_title); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php
    }

    /**
     * Filter orders by selected tags (for classic admin)
     * 
     * @param \WP_Query $query The query object
     */
    public function filter_orders_by_tag($query) {
        global $pagenow, $typenow;

        // Only on shop order list page
        if (!is_admin() || 'edit.php' !== $pagenow || 'shop_order' !== $typenow || !$query->is_main_query()) {
            return;
        }

        // Check if we're filtering by tags
        if (!isset($_GET['pisol_order_tag']) || empty($_GET['pisol_order_tag'])) {
            return;
        }

        // Sanitize tag IDs
        $tag_ids = array_map('absint', (array) $_GET['pisol_order_tag']);
        
        // Get filter logic (AND/OR)
        $filter_logic = isset($_GET['pisol_tag_filter_logic']) ? sanitize_text_field(wp_unslash($_GET['pisol_tag_filter_logic'])) : 'OR';

        // Get existing meta query
        $meta_query = $query->get('meta_query');
        if (!is_array($meta_query)) {
            $meta_query = array();
        }

        // Add meta query to find orders with any of the selected tags
        $tag_meta_query = array('relation' => $filter_logic);
        
        foreach ($tag_ids as $tag_id) {
            // Look for the tag ID in the serialized array
            // This works because WP stores serialized arrays using standard PHP serialization format
            // For a tag with ID 5, we're looking for patterns like 'i:5;' in the serialized data
            $tag_meta_query[] = array(
                'key'     => '_aaot_order_tags',
                'value'   => 'i:' . $tag_id . ';',
                'compare' => 'LIKE',
            );
        }
        
        $meta_query[] = $tag_meta_query;
        $query->set('meta_query', $meta_query);
    }

    /**
     * Filter orders by selected tags (for HPOS)
     * 
     * @param array $query_args Query arguments for the order list table
     * @return array Modified query arguments
     */
    public function filter_orders_by_tag_hpos($query_args) {
        // Check if we're filtering by tags
        if (!isset($_GET['pisol_order_tag']) || empty($_GET['pisol_order_tag'])) {
            return $query_args;
        }

        // Sanitize tag IDs
        $tag_ids = array_map('absint', (array) $_GET['pisol_order_tag']);
        
        // Get filter logic (AND/OR)
        $filter_logic = isset($_GET['pisol_tag_filter_logic']) ? sanitize_text_field(wp_unslash($_GET['pisol_tag_filter_logic'])) : 'OR';

        if (!isset($query_args['meta_query'])) {
            $query_args['meta_query'] = array();
        }

        // Add meta query to find orders with any of the selected tags
        $tag_meta_query = array('relation' => $filter_logic);
        
        foreach ($tag_ids as $tag_id) {
            // Look for the tag ID in the serialized array
            $tag_meta_query[] = array(
                'key'     => '_aaot_order_tags',
                'value'   => 'i:' . $tag_id . ';',
                'compare' => 'LIKE',
            );
        }
        
        $query_args['meta_query'][] = $tag_meta_query;
        return $query_args;
    }
}