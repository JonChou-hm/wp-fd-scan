<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * Order Subtotal Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for order subtotal condition
 */
class Order_Subtotal extends Base_Condition {
    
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
        return 'order_subtotal';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Order Subtotal', 'auto-assign-order-tags-for-woocommerce');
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
     * @param string $current_value Current value.
     * @return string
     */
    public function get_value_field($html, $condition_id, $unused_param, $current_value) {
        ob_start();
        ?>
        <div class="pisol-aaot-subtotal-value">
            <input 
                type="number" 
                name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value]"
                value="<?php echo esc_attr($current_value); ?>"
                step="0.01"
                min="0"
                class="regular-text"
                placeholder="<?php esc_attr_e('Subtotal amount', 'auto-assign-order-tags-for-woocommerce'); ?>"
            >
            <span class="description"><?php echo esc_html(get_woocommerce_currency_symbol()); ?></span>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Check if condition is met
     *
     * @param mixed $order WC_Order object.
     * @param string $operator Operator.
     * @param mixed $value Value to compare against.
     * @return bool
     */
    public function is_match($return, $order, $operator, $value) {
        if (!$order || !is_a($order, 'WC_Order')) {
            return false;
        }
        
        $subtotal = $order->get_subtotal();
        $value = (float) $value;
        
        switch ($operator) {
            case 'eq':
                return $subtotal == $value;
            case 'neq':
                return $subtotal != $value;
            case 'gt':
                return $subtotal > $value;
            case 'gte':
                return $subtotal >= $value;
            case 'lt':
                return $subtotal < $value;
            case 'lte':
                return $subtotal <= $value;
            default:
                return false;
        }
    }
}
