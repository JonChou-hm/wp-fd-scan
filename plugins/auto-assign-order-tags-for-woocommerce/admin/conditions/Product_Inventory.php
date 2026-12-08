<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * Product Inventory Level Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking inventory levels of products in an order
 */
class Product_Inventory extends Base_Condition {
    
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
        return 'product_inventory';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Product Inventory Level (PRO) &#128274;', 'auto-assign-order-tags-for-woocommerce');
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
        // Handle case when $current_value is an array
        if (is_array($current_value)) {
            $current_value = isset($current_value[0]) ? $current_value[0] : '';
        }
        
        // Default to 5 if no value is set
        if (empty($current_value)) {
            $current_value = '5';
        }
        
        ob_start();
        ?>
        <div class="pisol-aaot-inventory-value">
            <input 
                type="number" 
                name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value]"
                value="<?php echo esc_attr($current_value); ?>"
                min="0"
                step="1"
                class="regular-text"
                placeholder="<?php esc_attr_e('Enter inventory threshold', 'auto-assign-order-tags-for-woocommerce'); ?>"
            >
            <span class="description"><?php esc_html_e('Order will match if any product in the order has inventory level that matches this condition', 'auto-assign-order-tags-for-woocommerce'); ?></span>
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
        if (!$order || !is_a($order, 'WC_Order')) {
            return false;
        }
        
        // Convert value to integer
        $threshold = absint($value);
        
        // Check each item in the order
        foreach ($order->get_items() as $item) {
            $product_id = $item->get_product_id();
            $product = wc_get_product($product_id);
            
            if (!$product) {
                continue;
            }
            
            // Skip products that aren't managed stock
            if (!$product->managing_stock()) {
                continue;
            }
            
            // Get current stock quantity
            $stock_quantity = $product->get_stock_quantity();
            
            // If stock quantity is null or false, skip this product
            if ($stock_quantity === null || $stock_quantity === false) {
                continue;
            }
            
            // Evaluate based on operator
            $condition_met = false;
            
            switch ($operator) {
                case 'eq':
                    $condition_met = ($stock_quantity == $threshold);
                    break;
                case 'neq':
                    $condition_met = ($stock_quantity != $threshold);
                    break;
                case 'gt':
                    $condition_met = ($stock_quantity > $threshold);
                    break;
                case 'gte':
                    $condition_met = ($stock_quantity >= $threshold);
                    break;
                case 'lt':
                    $condition_met = ($stock_quantity < $threshold);
                    break;
                case 'lte':
                    $condition_met = ($stock_quantity <= $threshold);
                    break;
                default:
                    $condition_met = false;
            }
            
            // If any product meets the condition, return true immediately
            if ($condition_met) {
                return true;
            }
        }
        
        // If no products matched the condition, return false
        return false;
    }
}