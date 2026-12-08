<?php
namespace PISOL\AAOT\ADMIN\conditions\pidatetime;

use PISOL\AAOT\ADMIN\conditions\Base_Condition;

/**
 * Selected Date Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking selected date of an order
 */
class Selected_Date extends Base_Condition {
    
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
        return 'pi_selected_date';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Selected Delivery Date', 'auto-assign-order-tags-for-woocommerce');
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
            'before' => __('Is before', 'auto-assign-order-tags-for-woocommerce'),
            'after' => __('Is after', 'auto-assign-order-tags-for-woocommerce'),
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
        if (empty($current_value) || is_array($current_value)) {
            $current_value = '';
        }
        ?>
        <div class="pisol-aaot-selected-date-wrapper">
            <div class="pisol-aaot-date-field">
                <input 
                    type="date" 
                    name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value]"
                    class="pisol-aaot-date-input"
                    value="<?php echo esc_attr($current_value); ?>"
                />
                <p class="description"><?php esc_html_e('Select the delivery date', 'auto-assign-order-tags-for-woocommerce'); ?></p>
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
     * @param mixed $value Value to check against.
     * @return bool
     */
    public function is_match($return, $order, $operator, $value) {
        if (!$order || !is_a($order, 'WC_Order') || empty($value)) {
            return false;
        }
        
        $order_date = $order->get_meta('pi_system_delivery_date', true);
        
        if (empty($order_date)) {
            return false;
        }
        
        // Convert dates to comparable format (timestamp)
        $order_date_ts = strtotime($order_date);
        $compare_date_ts = strtotime($value);
        
        if (!$order_date_ts || !$compare_date_ts) {
            return false;
        }
        
        switch ($operator) {
            case 'eq':
                // Compare just the date parts, not time
                return wp_date('Y-m-d', $order_date_ts) === wp_date('Y-m-d', $compare_date_ts);
                
            case 'neq':
                return wp_date('Y-m-d', $order_date_ts) !== wp_date('Y-m-d', $compare_date_ts);
                
            case 'before':
                return $order_date_ts < $compare_date_ts;
                
            case 'after':
                return $order_date_ts > $compare_date_ts;
                
            default:
                return false;
        }
    }
}