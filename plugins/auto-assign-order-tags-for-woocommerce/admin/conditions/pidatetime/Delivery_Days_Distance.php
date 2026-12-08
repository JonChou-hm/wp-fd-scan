<?php
namespace PISOL\AAOT\ADMIN\conditions\pidatetime;

use PISOL\AAOT\ADMIN\conditions\Base_Condition;

/**
 * Delivery Days Distance Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking how many days away the delivery date is from today
 */
class Delivery_Days_Distance extends Base_Condition {
    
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
        return 'pi_delivery_days_distance';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Days Until Delivery', 'auto-assign-order-tags-for-woocommerce');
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
            'eq' => __('Is exactly', 'auto-assign-order-tags-for-woocommerce'),
            'neq' => __('Is not', 'auto-assign-order-tags-for-woocommerce'),
            'gt' => __('Is greater than', 'auto-assign-order-tags-for-woocommerce'),
            'lt' => __('Is less than', 'auto-assign-order-tags-for-woocommerce'),
            'gte' => __('Is greater than or equal to', 'auto-assign-order-tags-for-woocommerce'),
            'lte' => __('Is less than or equal to', 'auto-assign-order-tags-for-woocommerce'),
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
        <div class="pisol-aaot-days-distance-wrapper">
            <div class="pisol-aaot-number-field">
                <input 
                    type="number" 
                    min="0"
                    name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value]"
                    class="pisol-aaot-number-input"
                    value="<?php echo esc_attr($current_value); ?>"
                />
                <p class="description"><?php esc_html_e('Number of days (Leave empty  means same day delivery)', 'auto-assign-order-tags-for-woocommerce'); ?></p>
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
        if (!$order || !is_a($order, 'WC_Order')) {
            return false;
        }
        
        // Consider empty value as 0
        if ($value === '' || $value === null) {
            $value = 0;
        } else if (!is_numeric($value)) {
            return false;
        }
        
        // Get the delivery date from order meta
        $order_date = $order->get_meta('pi_system_delivery_date', true);
        
        if (empty($order_date)) {
            return false;
        }
        
        // Convert order date to timestamp
        $order_date_ts = strtotime($order_date);
        
        if (!$order_date_ts) {
            return false;
        }
        
        // Get today's date at midnight
        $today = strtotime(wp_date('Y-m-d'));
        
        // Calculate days difference
        $days_diff = floor(($order_date_ts - $today) / (60 * 60 * 24));
        
        // Compare the days difference based on the operator
        switch ($operator) {
            case 'eq': // Equal to
                return $days_diff == $value;
                
            case 'neq': // Not equal to
                return $days_diff != $value;
                
            case 'gt': // Greater than
                return $days_diff > $value;
                
            case 'lt': // Less than
                return $days_diff < $value;
                
            case 'gte': // Greater than or equal to
                return $days_diff >= $value;
                
            case 'lte': // Less than or equal to
                return $days_diff <= $value;
                
            default:
                return false;
        }
    }
}