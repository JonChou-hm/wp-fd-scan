<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * Membership Status Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking membership status
 */
class Woo_Membership_Plan extends Base_Condition {
    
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
        return 'membership_plan';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Membership plan', 'auto-assign-order-tags-pro-for-woocommerce');
    }

    /**
     * Get condition group
     *
     * @return string
     */
    public function get_group() {
        return 'WooCommerce Memberships';
    }
    
    /**
     * Get available operators
     *
     * @return array
     */
    public function get_operators() {
        return array(
            'in' => __('Is any of', 'auto-assign-order-tags-pro-for-woocommerce'),
            'not_in' => __('Is none of', 'auto-assign-order-tags-pro-for-woocommerce'),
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

        if( ! function_exists( 'wc_memberships_get_membership_plans' ) ) {
            return '<p>' . esc_html__( 'WooCommerce Memberships plugin is not active.', 'auto-assign-order-tags-pro-for-woocommerce' ) . '</p>';
        }

        $plans = wc_memberships_get_membership_plans();
        $options = array();
        foreach($plans as $plan){
            $options[$plan->get_id()] = $plan->get_name();
        }
        
        // Parse current value
        $current_values = !empty($current_value) ? (is_array($current_value) ? $current_value : array($current_value)) : array();
        
        ob_start();
        ?>
        <div class="pisol-aaot-membership-status-wrapper" style="margin-top: 10px;">
            <select 
                name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value][]"
                class="pisol-aaot-multi-select"
                multiple="multiple"
                style="width: 100%;"
                data-condition-id="<?php echo esc_attr($condition_id); ?>"
            >
                <?php foreach ($options as $plan_id => $plan_name) : ?>
                    <option value="<?php echo esc_attr($plan_id); ?>" <?php echo in_array($plan_id, $current_values) ? 'selected="selected"' : ''; ?>>
                        <?php echo esc_html($plan_name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="description">
                <?php esc_html_e('Select membership plans to include or exclude for this condition', 'auto-assign-order-tags-pro-for-woocommerce'); ?>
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
     * @param mixed $value Value to compare against.
     * @return bool
     */
    public function is_match($return, $order, $operator, $value) {
        // Early return if required data is missing
        if (empty($value)) {
            return false;
        }
        
        // Ensure value is an array
        $selected_plans = is_array($value) ? $value : array($value);
        
        $user_plans = $this->get_memebership_plans($order);
        
        // Check for plan intersection
        $has_matching_plan = false;
        foreach ($user_plans as $plan_id) {
            if (in_array($plan_id, $selected_plans)) {
                $has_matching_plan = true;
                break;
            }
        }
        
        switch ($operator) {
            case 'in':
                return $has_matching_plan;
            case 'not_in':
                return !$has_matching_plan;
            default:
                return false;
        }
    }

    /**
     * Get user membership plans
     * 
     * @param WC_Order $order
     * @return array
     */
    private function get_memebership_plans($order) {

        if ( ! is_a($order, 'WC_Order') ) {
            return array();
        }

        $customer_id = $order->get_user_id();
        if ( ! $customer_id ) {
            return array();
        }

        if ( ! function_exists( 'wc_memberships_get_user_memberships' ) ) {
            return array();
        }

        $memberships = wc_memberships_get_user_memberships( $customer_id );
        if ( empty( $memberships ) ) {
            return array();
        }
        $plans = array();
        foreach ( $memberships as $membership ) {
            $plan = $membership->get_plan();
            if ( $plan ) {
                $plans[] = $plan->get_id();
            }
        }
        return $plans;
    }
}
