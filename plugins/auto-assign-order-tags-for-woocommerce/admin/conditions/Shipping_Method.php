<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * Order Note Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking if an order has specific shipping methods
 */
class Shipping_Method extends Base_Condition {
    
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
        return 'shipping_method';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Shipping Method (PRO) &#128274;', 'auto-assign-order-tags-pro-for-woocommerce');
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
            'has_method' => __('Order Has shipping method', 'auto-assign-order-tags-pro-for-woocommerce'),
            'no_method' => __('Order does not have shipping method', 'auto-assign-order-tags-pro-for-woocommerce'),
        );
    }
    
    /**
     * Get HTML for value field
     *
     * @param string $html Current HTML.
     * @param string $condition_id Condition ID.
     * @param string $operator Operator.
     * @param mixed $current_value Current value.
     * @return string
     */
    public function get_value_field($html, $condition_id, $operator, $current_value) {
       
        // For 'contains' and 'not_contains' operators, show text input
        $current_value = is_array($current_value) ? implode('', $current_value) : $current_value;
        
        ob_start();
        ?>
        <div class="pisol-aaot-order-shipping-method-wrapper">
            <input 
                type="text" 
                name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value]"
                value="<?php echo esc_attr($current_value); ?>"
                placeholder="<?php esc_attr_e('flat_rate:23', 'auto-assign-order-tags-pro-for-woocommerce'); ?>"
                style="width: 100%;"
            />
            <p class="description"><?php esc_html_e('Enter the system name of the shipping method, click here on how to see system name of shipping method', 'auto-assign-order-tags-pro-for-woocommerce'); ?> <a href="<?php echo esc_url(admin_url('admin.php?page=wc-settings&tab=pisol_aaot_order_tag')); ?>#pisol_aaot_shipping_method_settings-description" class="pisol-aaot-help-link" target="_blank"><?php esc_html_e('Help', 'auto-assign-order-tags-pro-for-woocommerce'); ?></a></p>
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
     * @param mixed $value Value to check.
     * @return bool
     */
    public function is_match($return, $order, $operator, $value) {
        return false;
    }

    static function get_shipping_methods($order) {
        if (!$order || !is_a($order, 'WC_Order')) {
            return array();
        }

        $session_method = WC()->session ? WC()->session->get('chosen_shipping_methods') : null;
        if ($session_method) {
            return $session_method;
        }

        return array();
    }
}