<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * Backorder Product Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking if order contains any products on backorder
 */
class Backorder_Product extends Base_Condition {
    
    /**
     * Constructor
     */
    public function __construct() {
        parent::__construct();
    }
    
    /**
     * Get condition ID
     *
     * @return string
     */
    public function get_id() {
        return 'backorder_product';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Product On Backorder (PRO) &#128274;', 'auto-assign-order-tags-for-woocommerce');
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
            'yes' => __('Has backorder products', 'auto-assign-order-tags-for-woocommerce'),
            'no' => __('Has no backorder products', 'auto-assign-order-tags-for-woocommerce'),
        );
    }
    
    /**
     * Get HTML for value field
     * This condition doesn't need a value field as it's a boolean condition
     *
     * @param string $html Current HTML.
     * @param string $condition_id Condition ID.
     * @param string $unused_param Unused parameter.
     * @param mixed $current_value Current value.
     * @return string
     */
    public function get_value_field($html, $condition_id, $unused_param, $current_value) {
        ob_start();
        ?>
        <input type="hidden" name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value]" value="yes">
        <p class="description">
            <?php esc_html_e('This condition checks if an order contains any products that are on backorder. No additional value needed.', 'auto-assign-order-tags-for-woocommerce'); ?>
        </p>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Check if condition is met
     *
     * @param mixed $return Return value.
     * @param mixed $order WC_Order object.
     * @param string $operator Operator.
     * @param mixed $value Value to compare against (not used in this condition).
     * @return bool
     */
    public function is_match($return, $order, $operator, $value) {
        if (!$order || !is_a($order, 'WC_Order')) {
            return false;
        }
        
        $has_backorder_product = false;
        $items = $order->get_items();
        
        foreach ($items as $item) {
            $product_id = $item->get_product_id();
            $product = wc_get_product($product_id);
            
            if (!$product) {
                continue;
            }
            
            // Get order item's quantity
            $quantity = $item->get_quantity();
            
            // Check if this specific product is on backorder
            if ($product->get_stock_status() === 'onbackorder' || 
                ($product->managing_stock() && $product->get_backorders() !== 'no' && 
                ($product->get_stock_quantity() === null || $product->get_stock_quantity() < $quantity))) {
                $has_backorder_product = true;
                break;
            }
            
            // For variable products, check the specific variation
            if ($product->is_type('variable')) {
                $variation_id = $item->get_variation_id();
                if ($variation_id) {
                    $variation = wc_get_product($variation_id);
                    if ($variation && 
                        ($variation->get_stock_status() === 'onbackorder' || 
                        ($variation->managing_stock() && $variation->get_backorders() !== 'no' && 
                        ($variation->get_stock_quantity() === null || $variation->get_stock_quantity() < $quantity)))) {
                        $has_backorder_product = true;
                        break;
                    }
                }
            }
        }
        
        // Match based on the operator
        if ($operator === 'yes') {
            return $has_backorder_product;
        } else { // 'no'
            return !$has_backorder_product;
        }
    }
}