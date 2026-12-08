<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * Order Weight Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking total weight of products in an order
 */
class Weight extends Base_Condition {
    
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
        return 'order_weight';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Order Weight (PRO) &#128274;', 'auto-assign-order-tags-for-woocommerce');
    }
    
    /**
     * Get group for this condition
     *
     * @return string
     */
    public function get_group() {
        return 'Order';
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
        ob_start();
        ?>
        <div class="pisol-aaot-weight-value">
            <input 
                type="number" 
                name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value]"
                value="<?php echo esc_attr($current_value); ?>"
                min="0"
                step="0.01"
                class="regular-text"
                placeholder="<?php esc_attr_e('Enter weight', 'auto-assign-order-tags-for-woocommerce'); ?>"
            >
            <span class="description">
                <?php 
                    echo sprintf(
                        /* translators: %s: Weight unit */
                        esc_html__('Total weight of all items in the order (%s)', 'auto-assign-order-tags-for-woocommerce'),
                        esc_html(get_option('woocommerce_weight_unit'))
                    ); 
                ?>
            </span>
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
        
        $total_weight = 0;
        
        // Calculate total weight from all line items
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if ($product && $product->has_weight()) {
                $total_weight += (float) $product->get_weight() * $item->get_quantity();
            }
        }
        
        // Convert target value to float
        $target_weight = (float) $value;
        
        switch ($operator) {
            case 'eq':
                return $total_weight == $target_weight;
            case 'neq':
                return $total_weight != $target_weight;
            case 'gt':
                return $total_weight > $target_weight;
            case 'gte':
                return $total_weight >= $target_weight;
            case 'lt':
                return $total_weight < $target_weight;
            case 'lte':
                return $total_weight <= $target_weight;
            default:
                return false;
        }
    }
}