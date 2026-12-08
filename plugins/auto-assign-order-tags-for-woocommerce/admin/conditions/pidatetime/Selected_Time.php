<?php
namespace PISOL\AAOT\ADMIN\conditions\pidatetime;

use PISOL\AAOT\ADMIN\conditions\Base_Condition;

/**
 * Selected Time Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking selected time of an order
 */
class Selected_Time extends Base_Condition {
    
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
        return 'pi_selected_time';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Selected Delivery Time', 'auto-assign-order-tags-for-woocommerce');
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
            'lt' => __('Is before', 'auto-assign-order-tags-for-woocommerce'),
            'gt' => __('Is after', 'auto-assign-order-tags-for-woocommerce'),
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
        <div class="pisol-aaot-selected-time-wrapper">
            <div class="pisol-aaot-time-field">
                <input 
                    type="time" 
                    name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value]"
                    class="pisol-aaot-time-input"
                    value="<?php echo esc_attr($current_value); ?>"
                />
                <p class="description"><?php esc_html_e('Select the delivery time (24-hour format)', 'auto-assign-order-tags-for-woocommerce'); ?></p>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Parse time string to extract the relevant time part
     * 
     * @param string $time_string The time string to parse
     * @param bool $get_end_time Whether to get the end time from a range
     * @return string|false Normalized time in H:i format or false if invalid
     */
    private function parse_time_string($time_string, $get_end_time = false) {
        $time_string = trim($time_string);
        
        // Check if it's a time range (contains a hyphen)
        if (strpos($time_string, '-') !== false) {
            $parts = array_map('trim', explode('-', $time_string));
            
            // If requesting end time and it exists
            if ($get_end_time && !empty($parts[1])) {
                return $this->normalize_time_format($parts[1]);
            }
            
            // Otherwise return the start time
            return $this->normalize_time_format($parts[0]);
        }
        
        // Single time format
        return $this->normalize_time_format($time_string);
    }
    
    /**
     * Normalize time format to ensure it's in H:i format
     * 
     * @param string $time Time string
     * @return string|false Normalized time or false if invalid
     */
    private function normalize_time_format($time) {
        $time = trim($time);
        if (empty($time)) {
            return false;
        }
        
        // Try to parse the time
        $timestamp = strtotime("2000-01-01 {$time}");
        if ($timestamp === false) {
            return false;
        }
        
        return date('H:i', $timestamp);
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
        
        // Get the order time
        $order_time = $order->get_meta('pi_delivery_time', true);
        
        if (empty($order_time)) {
            return false;
        }
        
        // For time comparison, we need to extract the relevant part of the time string
        // For "before" comparisons, we should use the end time if available
        $get_end_time = ($operator === 'lt') ? false : true;
        
        $order_time_normalized = $this->parse_time_string($order_time, $get_end_time);
        $compare_time_normalized = $this->normalize_time_format($value);
        
        if (!$order_time_normalized || !$compare_time_normalized) {
            return false;
        }
        
        // Convert to minutes since midnight for easier comparison
        $order_minutes = $this->time_to_minutes($order_time_normalized);
        $compare_minutes = $this->time_to_minutes($compare_time_normalized);
        
        switch ($operator) {
            case 'eq':
                return $order_time_normalized === $compare_time_normalized;
                
            case 'neq':
                return $order_time_normalized !== $compare_time_normalized;
                
            case 'lt': // Before
                return $order_minutes < $compare_minutes;
                
            case 'gt': // After
                return $order_minutes > $compare_minutes;
                
            default:
                return false;
        }
    }
    
    /**
     * Convert time string to minutes since midnight
     * 
     * @param string $time Time in H:i format
     * @return int Minutes since midnight
     */
    private function time_to_minutes($time) {
        list($hours, $minutes) = explode(':', $time);
        return (intval($hours) * 60) + intval($minutes);
    }
}