<?php
namespace PISOL\AAOT\ADMIN\conditions\pidatetime;

use PISOL\AAOT\ADMIN\conditions\Base_Condition;

/**
 * Pickup Location Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking selected pickup location of an order
 */
class Pickup_Location extends Base_Condition {
    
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
        return 'pi_pickup_location';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Selected Pickup Location', 'auto-assign-order-tags-for-woocommerce');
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
            'not_in' => __('Is not any of', 'auto-assign-order-tags-for-woocommerce'),
        );
    }
    
    /**
     * Get all available pickup locations
     *
     * @return array
     */
    private function get_pickup_locations() {
        $locations = array();
        
        $args = array(
            'post_type' => 'pisol_location',
            'posts_per_page' => -1,
            'post_status' => 'publish',
            'orderby' => 'title',
            'order' => 'ASC',
        );
        
        $location_posts = get_posts($args);
        
        if (!empty($location_posts)) {
            foreach ($location_posts as $location) {
                $locations[$location->ID] = $location->post_title;
            }
        }
        
        return $locations;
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
        $locations = $this->get_pickup_locations();
        
        // Make sure current value is an array
        if (!is_array($current_value)) {
            $current_value = empty($current_value) ? array() : array($current_value);
        }
        
        ob_start();
        ?>
        <div class="pisol-aaot-pickup-location-wrapper">
            <select 
                name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value][]" 
                class="pisol-aaot-pickup-location-select" 
                multiple="multiple"
                style="width: 100%; min-height: 100px;"
            >
                <?php foreach ($locations as $location_id => $location_name) : ?>
                    <option value="<?php echo esc_attr($location_id); ?>" <?php echo in_array($location_id, $current_value) ? 'selected="selected"' : ''; ?>>
                        <?php echo esc_html($location_name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="description"><?php esc_html_e('Select one or more pickup locations', 'auto-assign-order-tags-for-woocommerce'); ?></p>
            <?php if (empty($locations)) : ?>
                <p class="description" style="color: red;"><?php esc_html_e('No pickup locations found. Please create some locations first.', 'auto-assign-order-tags-for-woocommerce'); ?></p>
            <?php endif; ?>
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
        
        // Get the pickup location ID from order meta
        $order_location_id = $order->get_meta('pickup_location_id', true);
        
        if (empty($order_location_id)) {
            return false;
        }
        
        // Make sure value is an array
        if (!is_array($value)) {
            $value = array($value);
        }
        
        // Normalize the order location ID to string for comparison
        $order_location_id = (string) $order_location_id;
        
        // Check if the order's location is in the selected locations
        $is_in = in_array($order_location_id, $value);
        
        switch ($operator) {
            case 'in':
                return $is_in;
                
            case 'not_in':
                return !$is_in;
                
            default:
                return false;
        }
    }
}