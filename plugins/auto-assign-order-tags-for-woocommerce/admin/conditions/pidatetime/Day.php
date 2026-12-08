<?php
namespace PISOL\AAOT\ADMIN\conditions\pidatetime;

use PISOL\AAOT\ADMIN\conditions\Base_Condition;

/**
 * Day of Week Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking which day of the week the delivery date falls on
 */
class Day extends Base_Condition {
    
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
        return 'pi_day_of_week';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Delivery Day of Week', 'auto-assign-order-tags-for-woocommerce');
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
            'in' => __('Is any of', 'auto-assign-order-tags-for-woocommerce'),
            'not_in' => __('Is none of', 'auto-assign-order-tags-for-woocommerce'),
        );
    }
    
    /**
     * Get days of the week
     *
     * @return array
     */
    private function get_days_of_week() {
        return array(
            '0' => __('Sunday', 'auto-assign-order-tags-for-woocommerce'),
            '1' => __('Monday', 'auto-assign-order-tags-for-woocommerce'),
            '2' => __('Tuesday', 'auto-assign-order-tags-for-woocommerce'),
            '3' => __('Wednesday', 'auto-assign-order-tags-for-woocommerce'),
            '4' => __('Thursday', 'auto-assign-order-tags-for-woocommerce'),
            '5' => __('Friday', 'auto-assign-order-tags-for-woocommerce'),
            '6' => __('Saturday', 'auto-assign-order-tags-for-woocommerce'),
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
        $days = $this->get_days_of_week();
        $current_days = array();
        
        // Properly handle current value to ensure it's always an array
       if (is_array($current_value)) {
            $current_days = $current_value;
        } else {
            $current_days = array($current_value);
        }
        
        
        ob_start();
        ?>
        <div class="pisol-aaot-day-of-week-wrapper">
            <select 
                name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value][]" 
                class="pisol-aaot-select" 
                multiple="multiple" 
                style="width: 100%; min-height: 100px;">
                <?php foreach ($days as $day_value => $day_name) : ?>
                    <option value="<?php echo esc_attr($day_value); ?>" 
                            <?php selected(in_array((string)$day_value, array_map('strval', $current_days), true), true); ?>>
                        <?php echo esc_html($day_name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="description">
                <?php esc_html_e('Select one or more days of the week. Hold Ctrl/Cmd key to select multiple days.', 'auto-assign-order-tags-for-woocommerce'); ?>
            </p>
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
        
        // Convert date to timestamp and get day of week (0 = Sunday, 6 = Saturday)
        $order_date_ts = strtotime($order_date);
        if (!$order_date_ts) {
            return false;
        }
        
        $day_of_week = (string)wp_date('w', $order_date_ts);
        
        // Ensure value is array
        if (!is_array($value)) {
            // Handle possible serialized data
            if (is_string($value) && strpos($value, 'a:') === 0) {
                $value = maybe_unserialize($value);
                if (!is_array($value)) {
                    $value = array($value);
                }
            } else {
                $value = array($value);
            }
        }
        
        // Convert all values to strings for consistent comparison
        $value = array_map('strval', $value);
        
        switch ($operator) {
            case 'in':
                return in_array($day_of_week, $value, true);
                
            case 'not_in':
                return !in_array($day_of_week, $value, true);
                
            default:
                return false;
        }
    }
}