<?php
namespace PISOL\AAOT\ADMIN\conditions\pidatetime;

use PISOL\AAOT\ADMIN\conditions\Base_Condition;

/**
 * Delivery Type Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking delivery type of an order
 */
class Delivery_Type extends Base_Condition {
    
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
        return 'pi_delivery_type';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Delivery Type', 'auto-assign-order-tags-for-woocommerce');
    }
    
    /**
     * Get group for this condition
     *
     * @return string
     */
    public function get_group() {
        return 'Date and time plugin';
    }
    
    /**
     * Get available operators
     *
     * @return array
     */
    public function get_operators() {
        return array(
            'eq' => __('Is', 'auto-assign-order-tags-for-woocommerce'),
            'neq' => __('Is not', 'auto-assign-order-tags-for-woocommerce'),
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
        $options = array(
            'delivery' => __('Delivery', 'auto-assign-order-tags-for-woocommerce'),
            'pickup' => __('Pickup', 'auto-assign-order-tags-for-woocommerce'),
            'both' => __('Delivery/Pickup', 'auto-assign-order-tags-for-woocommerce'),
            'none' => __('None of them', 'auto-assign-order-tags-for-woocommerce')
        );
        
        ob_start();

        if (empty($current_value) || is_array($current_value)) {
            $current_value = '';
        }
        ?>
        <div class="pisol-aaot-delivery-type-wrapper">
            <select 
                name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value]"
                class="pisol-aaot-select"
                style="width: 100%;"
                data-condition-id="<?php echo esc_attr($condition_id); ?>"
            >
                <?php foreach ($options as $value => $label) : ?>
                    <option value="<?php echo esc_attr($value); ?>" <?php selected($current_value, $value); ?>>
                        <?php echo esc_html($label); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="description"><?php esc_html_e('Select the delivery type option', 'auto-assign-order-tags-for-woocommerce'); ?></p>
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
     * @param mixed $value Value to check against.
     * @return bool
     */
    public function is_match($return, $order, $operator, $value) {
        if (!$order || !is_a($order, 'WC_Order') || empty($value)) {
            return false;
        }
        
        $order_delivery_type = $order->get_meta('pi_delivery_type', true) ;

        if(empty($order_delivery_type)) {
            $order_delivery_type = 'none';
        }

        if ('both' === $value) {
            $is_delivery_or_pickup = in_array($order_delivery_type, ['delivery', 'pickup'], true);
            if ('eq' === $operator) {
                return $is_delivery_or_pickup;
            } elseif ('neq' === $operator) {
                return !$is_delivery_or_pickup;
            }
            return false;
        }
        
        if ('eq' === $operator) {
            return $order_delivery_type === $value;
        }
        
        if ('neq' === $operator) {
            return $order_delivery_type !== $value;
        }
        
        return false;
    }
}