<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * Product Tag Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for product tag condition
 */
class Product_Tag extends Base_Condition {
    
    /**
     * Constructor
     */
    public function __construct() {
        parent::__construct();
        
        // Enqueue required scripts
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        
        // Register AJAX handler for product tag search
        add_action('wp_ajax_pisol_aaot_json_search_product_tags', array($this, 'json_search_product_tags'));
    }
    
    /**
     * Enqueue necessary scripts for product tag search
     */
    public function enqueue_scripts() {
        if (!is_admin() || !function_exists('get_current_screen')) {
            return;
        }
        
        $screen = get_current_screen();
        if (isset($screen->id) && strpos($screen->id, 'aaot') !== false) {
            wp_enqueue_script('wc-enhanced-select');
            wp_enqueue_style('woocommerce_admin_styles');
        }
    }
    
    /**
     * AJAX handler for searching product tags
     */
    public function json_search_product_tags() {

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'auto-assign-order-tags-for-woocommerce' ) );
        }

        $term = isset($_GET['term']) ? sanitize_text_field(wp_unslash($_GET['term'])) : '';
        $results = array();

        if (empty($term)) {
            wp_die();
        }

        $args = array(
            'taxonomy'   => 'product_tag',
            'hide_empty' => false,
            'search'     => $term,
        );

        $product_tags = get_terms($args);

        if (!empty($product_tags) && !is_wp_error($product_tags)) {
            foreach ($product_tags as $tag) {
                $results[$tag->term_id] = sanitize_term_field('name', $tag->name, $tag->term_id, 'product_tag', 'display');
            }
        }

        wp_send_json($results);
    }
    
    /**
     * Get condition ID
     *
     * @return string
     */
    public function get_id() {
        return 'product_tag';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Product Tag (PRO) &#128274;', 'auto-assign-order-tags-for-woocommerce');
    }
    
    /**
     * Get group for this condition
     *
     * @return string
     */
    public function get_group() {
        return 'Product';
    }
    
    /**
     * Get available operators
     *
     * @return array
     */
    public function get_operators() {
        return array(
            'in' => __('Contains product with tags', 'auto-assign-order-tags-for-woocommerce'),
            'not_in' => __('Does not contain product with tags', 'auto-assign-order-tags-for-woocommerce'),
        );
    }
    
    /**
     * Get HTML for value field
     *
     * @param string $html Current HTML.
     * @param string $condition_id Condition ID.
     * @param string $unused_param Unused parameter.
     * @param mixed $current_value Current value.
     * @return string
     */
    public function get_value_field($html, $condition_id, $unused_param, $current_value) {
        // Handle when current_value is passed in different formats
        $current_tag_ids = array();
        
        if (!empty($current_value)) {
            if (is_array($current_value)) {
                $current_tag_ids = $current_value;
            } else if (is_string($current_value) && strpos($current_value, ',') !== false) {
                $current_tag_ids = array_map('trim', explode(',', $current_value));
            } else {
                $current_tag_ids = array($current_value);
            }
        }
        
        ob_start();
        ?>
        <div class="pisol-aaot-product-tag-wrapper">
            <input type="hidden" name="product_tag_search_nonce" value="<?php echo esc_attr(wp_create_nonce('search-product-tags')); ?>" />
            <select 
                name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value][]"
                class="wc-product-search"
                data-placeholder="<?php esc_attr_e('Search for product tags...', 'auto-assign-order-tags-for-woocommerce'); ?>"
                data-action="pisol_aaot_json_search_product_tags"
                data-security="<?php echo esc_attr(wp_create_nonce('search-product-tags')); ?>"
                multiple="multiple"
                style="width: 100%;"
            >
                <?php 
                if (!empty($current_tag_ids)) : 
                    foreach ($current_tag_ids as $tag_id) :
                        if (empty($tag_id)) continue;
                        $term = get_term($tag_id, 'product_tag');
                        if ($term && !is_wp_error($term)) : ?>
                            <option value="<?php echo esc_attr($tag_id); ?>" selected="selected">
                                <?php echo esc_html($term->name); ?>
                            </option>
                        <?php endif;
                    endforeach;
                endif; 
                ?>
            </select>
            <p class="description"><?php esc_html_e('Select one or more product tags', 'auto-assign-order-tags-for-woocommerce'); ?></p>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Check if condition is met
     *
     * @param mixed $return Return value.
     * @param mixed $order WC_Order object.
     * @param string $operator Operator.
     * @param mixed $value Tag IDs to check.
     * @return bool
     */
    public function is_match($return, $order, $operator, $value) {
        if (!$order || !is_a($order, 'WC_Order') || empty($value)) {
            return false;
        }
        
        $items = $order->get_items();
        if (empty($items)) {
            return false;
        }
        
        // Ensure we have an array of tag IDs
        $tag_ids = is_array($value) ? $value : array($value);
        
        $found_tags = array();
        
        foreach ($items as $item) {
            $product_id = $item->get_product_id();
            $product_tags = wc_get_product_term_ids($product_id, 'product_tag');
            
            // Check each product tag against our list of tags
            foreach ($product_tags as $product_tag) {
                if (in_array($product_tag, $tag_ids)) {
                    $found_tags[] = $product_tag;
                }
            }
        }
        
        $contains_tag = !empty($found_tags);
        
        switch ($operator) {
            case 'in':
                return $contains_tag;
            case 'not_in':
                return !$contains_tag;
            default:
                return false;
        }
    }
}