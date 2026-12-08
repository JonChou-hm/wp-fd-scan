<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * Shipping Zone Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking if order belongs to specific shipping zones
 */
class Shipping_Zone extends Base_Condition {
    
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
        return 'shipping_zone';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Shipping Zone (PRO) &#128274;', 'auto-assign-order-tags-for-woocommerce');
    }
    
    /**
     * Get group for this condition
     *
     * @return string
     */
    public function get_group() {
        return 'Location';
    }
    
    /**
     * Get available operators
     *
     * @return array
     */
    public function get_operators() {
        return array(
            'in' => __('Is in zone', 'auto-assign-order-tags-for-woocommerce'),
            'not_in' => __('Is not in zone', 'auto-assign-order-tags-for-woocommerce'),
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
        $current_zones = !empty($current_value) ? (is_array($current_value) ? $current_value : array($current_value)) : array();
        
        // Get all shipping zones
        $shipping_zones = $this->get_shipping_zones();
        
        ob_start();
        ?>
        <div class="pisol-aaot-shipping-zone-wrapper">
            <select 
                name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value][]"
                class="pisol-aaot-multi-select"
                multiple="multiple"
                style="width: 100%;"
                data-condition-id="<?php echo esc_attr($condition_id); ?>"
            >
                <?php foreach ($shipping_zones as $zone_id => $zone_name) : ?>
                    <option value="<?php echo esc_attr($zone_id); ?>" <?php echo in_array($zone_id, $current_zones) ? 'selected="selected"' : ''; ?>>
                        <?php echo esc_html($zone_name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="description"><?php esc_html_e('Select one or more shipping zones', 'auto-assign-order-tags-for-woocommerce'); ?></p>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Get all WooCommerce shipping zones
     *
     * @return array Associative array of zone_id => zone_name
     */
    private function get_shipping_zones() {
        $zones = array();
        
        // Add "Rest of the World" zone which has ID 0
        $zones[0] = __('Rest of the World', 'auto-assign-order-tags-for-woocommerce');
        
        // Get all other defined zones
        $defined_zones = \WC_Shipping_Zones::get_zones();
        foreach ($defined_zones as $zone) {
            $zones[$zone['id']] = $zone['zone_name'];
        }
        
        return $zones;
    }
    
    /**
     * Check if condition is met
     *
     * @param mixed $return Return value.
     * @param mixed $order WC_Order object.
     * @param string $operator Operator.
     * @param mixed $value Zone IDs to check.
     * @return bool
     */
    public function is_match($return, $order, $operator, $value) {
        if (!$order || !is_a($order, 'WC_Order') || empty($value)) {
            return false;
        }
        
        // Ensure we have an array of zone IDs
        $zone_ids = is_array($value) ? $value : array($value);
        
        // Convert to integers
        $zone_ids = array_map('intval', $zone_ids);
        
        // Get the shipping zone ID based on the order's shipping address
        $order_zone_id = $this->get_shipping_zone_id_from_order($order);
        
        switch ($operator) {
            case 'in':
                return in_array($order_zone_id, $zone_ids);
            case 'not_in':
                return !in_array($order_zone_id, $zone_ids);
            default:
                return false;
        }
    }
    
    /**
     * Get shipping zone ID from order
     * 
     * @param WC_Order $order Order object.
     * @return int Zone ID
     */
    private function get_shipping_zone_id_from_order($order) {
        $shipping_country = $order->get_shipping_country();
        $shipping_state = $order->get_shipping_state();
        $shipping_postcode = $order->get_shipping_postcode();
        
        // If no shipping address is available, fall back to billing
        if (empty($shipping_country)) {
            $shipping_country = $order->get_billing_country();
            $shipping_state = $order->get_billing_state();
            $shipping_postcode = $order->get_billing_postcode();
        }
        
        // Get the shipping zone based on the address
        $zone = \WC_Shipping_Zones::get_zone_matching_package(array(
            'destination' => array(
                'country' => $shipping_country,
                'state' => $shipping_state,
                'postcode' => $shipping_postcode,
            ),
        ));
        
        return $zone->get_id();
    }
}