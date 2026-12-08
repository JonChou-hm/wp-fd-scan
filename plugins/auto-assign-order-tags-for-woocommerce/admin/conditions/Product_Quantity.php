<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * Product Quantity Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for specific product quantity condition
 */
class Product_Quantity extends Base_Condition {
    
    /**
     * Constructor
     */
    public function __construct() {
        parent::__construct();
        
        // Enqueue required scripts
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
    }
    
    /**
     * Enqueue necessary scripts for product search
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
     * Get condition ID
     *
     * @return string
     */
    public function get_id() {
        return 'product_quantity';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Product Quantity', 'auto-assign-order-tags-for-woocommerce');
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
            'eq' => __('Equal to', 'auto-assign-order-tags-for-woocommerce'),
            'neq' => __('Not equal to', 'auto-assign-order-tags-for-woocommerce'),
            'gt' => __('Greater than', 'auto-assign-order-tags-for-woocommerce'),
            'gte' => __('Greater than or equal to', 'auto-assign-order-tags-for-woocommerce'),
            'lt' => __('Less than', 'auto-assign-order-tags-for-woocommerce'),
            'lte' => __('Less than or equal to', 'auto-assign-order-tags-for-woocommerce'),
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
        $current_product_id = '';
        $current_quantity = '';
        
        // Parse current value if exists
        if (!empty($current_value) && is_array($current_value)) {
            $current_product_id = isset($current_value['product_id']) ? $current_value['product_id'] : '';
            $current_quantity = isset($current_value['quantity']) ? $current_value['quantity'] : '';
        }
        
        ob_start();
        ?>
        <div class="pisol-aaot-product-quantity-wrapper" style="display: flex; align-items: center; gap: 10px;">
            <div class="pisol-aaot-product-select" style="flex: 3;">
                <select 
                    name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value][product_id]"
                    class="wc-product-search"
                    data-placeholder="<?php esc_attr_e('Search for a product...', 'auto-assign-order-tags-for-woocommerce'); ?>"
                    data-action="woocommerce_json_search_products_and_variations"
                    style="width: 100%;"
                >
                    <?php if (!empty($current_product_id)) : 
                        $product = wc_get_product($current_product_id);
                        if ($product) : ?>
                            <option value="<?php echo esc_attr($current_product_id); ?>" selected="selected">
                                <?php echo esc_html($product->get_formatted_name()); ?>
                            </option>
                        <?php endif;
                    endif; ?>
                </select>
            </div>
            <div class="pisol-aaot-quantity-input" style="flex: 1;">
                <input 
                    type="number" 
                    name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value][quantity]"
                    value="<?php echo esc_attr($current_quantity); ?>"
                    min="1"
                    step="1"
                    class="regular-text"
                    placeholder="<?php esc_attr_e('Qty', 'auto-assign-order-tags-for-woocommerce'); ?>"
                    style="width: 100%;"
                >
            </div>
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
     * @param mixed $value Value to compare against.
     * @return bool
     */
    public function is_match($return, $order, $operator, $value) {
        if (!$order || !is_a($order, 'WC_Order') || !is_array($value) || 
            !isset($value['product_id']) || !isset($value['quantity'])) {
            return false;
        }
        
        $product_id = absint($value['product_id']);
        $target_quantity = absint($value['quantity']);
        $actual_quantity = 0;
        
        // Check each line item for the specific product
        foreach ($order->get_items() as $item) {
            $item_product_id = $item->get_product_id();
            $item_variation_id = $item->get_variation_id();
            
            // Match either the product ID or variation ID
            if ($product_id === $item_product_id || ($item_variation_id && $product_id === $item_variation_id)) {
                $actual_quantity += $item->get_quantity();
            }
        }
        
        switch ($operator) {
            case 'eq':
                return $actual_quantity == $target_quantity;
            case 'neq':
                return $actual_quantity != $target_quantity;
            case 'gt':
                return $actual_quantity > $target_quantity;
            case 'gte':
                return $actual_quantity >= $target_quantity;
            case 'lt':
                return $actual_quantity < $target_quantity;
            case 'lte':
                return $actual_quantity <= $target_quantity;
            default:
                return false;
        }
    }
}
