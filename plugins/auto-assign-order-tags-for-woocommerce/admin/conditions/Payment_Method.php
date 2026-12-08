<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * Payment Method Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking payment method used for an order
 */
class Payment_Method extends Base_Condition {
    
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
        return 'payment_method';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Payment Method (PRO) &#128274;', 'auto-assign-order-tags-for-woocommerce');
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
            'in' => __('Payment method is', 'auto-assign-order-tags-for-woocommerce'),
            'not_in' => __('Payment method is not', 'auto-assign-order-tags-for-woocommerce'),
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
        $payment_methods = $this->get_payment_methods();
        $current_methods = array();
        
        if (!empty($current_value)) {
            $current_methods = is_array($current_value) ? $current_value : array($current_value);
        }
        
        ob_start();
        ?>
        <select name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value][]" 
                class="pisol-aaot-select" 
                multiple="multiple" 
                style="width: 100%; min-height: 100px;">
            <?php foreach ($payment_methods as $method_id => $method_name) : ?>
                <option value="<?php echo esc_attr($method_id); ?>" 
                        <?php echo in_array($method_id, $current_methods, true) ? 'selected="selected"' : ''; ?>>
                    <?php echo esc_html($method_name); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="description">
            <?php esc_html_e('Select one or more payment methods to match. Hold Ctrl/Cmd key to select multiple methods.', 'auto-assign-order-tags-for-woocommerce'); ?>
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
     * @param mixed $value Payment method(s) to check.
     * @return bool
     */
    public function is_match($return, $order, $operator, $value) {
        if (!$order || !is_a($order, 'WC_Order') || empty($value)) {
            return false;
        }
        
        // Ensure we have an array of payment methods
        $methods_to_check = is_array($value) ? $value : array($value);
        
        // Get the payment method used for this order
        $order_payment_method = $order->get_payment_method();
        
        if (empty($order_payment_method)) {
            return false;
        }
        
        // Check if the order's payment method is in the list of methods to check
        $is_in_list = in_array($order_payment_method, $methods_to_check, true);
        
        if ($operator === 'in') {
            return $is_in_list;
        } else { // 'not_in'
            return !$is_in_list;
        }
    }
    
    /**
     * Get all available payment methods
     *
     * @return array
     */
    private function get_payment_methods() {
        $payment_methods = array();
        
        // Make sure WooCommerce is active
        if (!function_exists('WC')) {
            return $payment_methods;
        }
        
        // Get all payment gateways
        $gateways = WC()->payment_gateways->payment_gateways();
        
        // Format each gateway for the dropdown
        foreach ($gateways as $id => $gateway) {
            if (isset($gateway->id) && isset($gateway->title)) {
                $payment_methods[$gateway->id] = $gateway->title;
            }
        }
        
        return $payment_methods;
    }
}