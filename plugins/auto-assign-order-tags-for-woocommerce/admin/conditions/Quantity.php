<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * Total Quantity Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking total quantity of products in an order
 */
class Quantity extends Base_Condition {
    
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
        return 'total_quantity';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Total Quantity', 'auto-assign-order-tags-for-woocommerce');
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
        // Handle case when $current_value is an array
        if (is_array($current_value)) {
            $current_value = isset($current_value[0]) ? $current_value[0] : '';
        }
        
        ob_start();
        ?>
        <div class="pisol-aaot-quantity-value">
            <input 
                type="number" 
                name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value]"
                value="<?php echo esc_attr($current_value); ?>"
                min="1"
                step="1"
                class="regular-text"
                placeholder="<?php esc_attr_e('Enter quantity', 'auto-assign-order-tags-for-woocommerce'); ?>"
            >
            <span class="description"><?php esc_html_e('Total quantity of all items in the order', 'auto-assign-order-tags-for-woocommerce'); ?></span>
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
        
        $total_quantity = 0;
        
        // Calculate total quantity from all line items
        foreach ($order->get_items() as $item) {
            $total_quantity += $item->get_quantity();
        }
        
        // Convert target value to integer
        $target_quantity = absint($value);
        
        switch ($operator) {
            case 'eq':
                return $total_quantity == $target_quantity;
            case 'neq':
                return $total_quantity != $target_quantity;
            case 'gt':
                return $total_quantity > $target_quantity;
            case 'gte':
                return $total_quantity >= $target_quantity;
            case 'lt':
                return $total_quantity < $target_quantity;
            case 'lte':
                return $total_quantity <= $target_quantity;
            default:
                return false;
        }
    }
}