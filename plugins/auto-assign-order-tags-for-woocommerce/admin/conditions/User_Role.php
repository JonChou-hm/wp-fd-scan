<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * User Role Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking user role of customers who placed the order
 */
class User_Role extends Base_Condition {
    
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
        return 'user_role';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('User Role', 'auto-assign-order-tags-for-woocommerce');
    }
    
    /**
     * Get group for this condition
     *
     * @return string
     */
    public function get_group() {
        return 'Customer';
    }
    
    /**
     * Get available operators
     *
     * @return array
     */
    public function get_operators() {
        return array(
            'in' => __('Any role matches', 'auto-assign-order-tags-for-woocommerce'),
            'not_in' => __('No role matches', 'auto-assign-order-tags-for-woocommerce'),
            'all_in' => __('All roles match', 'auto-assign-order-tags-for-woocommerce'),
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
        $roles = $this->get_user_roles();
        $current_roles = array();
        
        if (!empty($current_value)) {
            $current_roles = is_array($current_value) ? $current_value : array($current_value);
        }
        
        ob_start();
        ?>
        <select name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value][]" 
                class="pisol-aaot-select" 
                multiple="multiple" 
                style="width: 100%; min-height: 100px;">
            <?php foreach ($roles as $role_id => $role_name) : ?>
                <option value="<?php echo esc_attr($role_id); ?>" 
                        <?php echo in_array($role_id, $current_roles, true) ? 'selected="selected"' : ''; ?>>
                    <?php echo esc_html($role_name); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="description">
            <?php esc_html_e('Select one or more user roles to match. Hold Ctrl/Cmd key to select multiple roles.', 'auto-assign-order-tags-for-woocommerce'); ?>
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
     * @param mixed $value Role(s) to check.
     * @return bool
     */
    public function is_match($return, $order, $operator, $value) {
        if (!$order || !is_a($order, 'WC_Order') || empty($value)) {
            return false;
        }
        
        // Ensure we have an array of roles
        $roles_to_check = is_array($value) ? $value : array($value);
        
        $user_id = $order->get_user_id();
        $user_roles = array();
        
        // Guest orders (user_id = 0)
        if ($user_id === 0) {
            $user_roles = array('guest');
        } else {
            // For registered users, get their roles
            $user = get_userdata($user_id);
            if (!$user) {
                return false;
            }
            $user_roles = $user->roles;
        }
        
        // Find roles that match between user roles and roles to check
        $matching_roles = array_intersect($roles_to_check, $user_roles);
        $matching_count = count($matching_roles);
        
        switch ($operator) {
            case 'in':
                return $matching_count > 0; // Any role matches
            case 'not_in':
                return $matching_count === 0; // No role matches
            case 'all_in':
                return $matching_count === count($roles_to_check); // All roles match
            default:
                return false;
        }
    }
    
    /**
     * Get available user roles including a guest option
     *
     * @return array
     */
    private function get_user_roles() {
        global $wp_roles;
        
        if (!isset($wp_roles)) {
            $wp_roles = new \WP_Roles();
        }
        
        $all_roles = $wp_roles->get_names();
        
        // Add a "guest" role for customers who are not logged in
        $all_roles['guest'] = __('Guest (Not logged in)', 'auto-assign-order-tags-for-woocommerce');
        
        return $all_roles;
    }
}