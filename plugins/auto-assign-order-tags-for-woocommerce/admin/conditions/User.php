<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * User Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking if a specific user placed the order
 */
class User extends Base_Condition {
    
    /**
     * Constructor
     */
    public function __construct() {
        parent::__construct();
        
        // Enqueue required scripts
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        
        // Register AJAX handler for user search
        add_action('wp_ajax_pisol_aaot_json_search_users', array($this, 'json_search_users'));
    }
    
    /**
     * Enqueue necessary scripts for user search
     */
    public function enqueue_scripts() {
        if (!is_admin() || !function_exists('get_current_screen')) {
            return;
        }
        
        $screen = get_current_screen();
        if (isset($screen->id) && strpos($screen->id, 'aaot') !== false) {
            wp_enqueue_script('wc-enhanced-select');
            wp_enqueue_style('woocommerce_admin_styles');
        }
    }
    
    /**
     * AJAX handler for searching users by email
     */
    public function json_search_users() {
        //check_ajax_referer('search-users', 'security');
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'auto-assign-order-tags-for-woocommerce' ) );
        }

        $term = isset($_GET['term']) ? sanitize_text_field(wp_unslash($_GET['term'])) : '';
        $results = array();

        if (empty($term)) {
            wp_die();
        }

        // Search for users with matching email
        $args = array(
            'search'         => '*' . $term . '*',
            'search_columns' => array('user_email', 'user_login', 'display_name'),
            'number'         => 20,
        );

        $user_query = new \WP_User_Query($args);
        $users = $user_query->get_results();

        if (!empty($users)) {
            foreach ($users as $user) {
                $user_email = sanitize_email($user->user_email);
                $user_name = sanitize_text_field($user->display_name);
                $display_name = sprintf('%s (%s)', $user_name, $user_email);
                $results[$user->ID] = $display_name;
            }
        }

        // Add a special entry for guest user
        if ('guest' === strtolower($term) || 'customer' === strtolower($term)) {
            $results['guest'] = __('Guest Checkout (No Account)', 'auto-assign-order-tags-for-woocommerce');
        }

        wp_send_json($results);
    }
    
    /**
     * Get condition ID
     *
     * @return string
     */
    public function get_id() {
        return 'user';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('User (search by Email)', 'auto-assign-order-tags-for-woocommerce');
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
            'in' => __('Is one of these users', 'auto-assign-order-tags-for-woocommerce'),
            'not_in' => __('Is not one of these users', 'auto-assign-order-tags-for-woocommerce'),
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
        // Handle when current_value is passed in different formats
        $current_user_ids = array();
        
        if (!empty($current_value)) {
            if (is_array($current_value)) {
                $current_user_ids = $current_value;
            } else if (is_string($current_value) && strpos($current_value, ',') !== false) {
                $current_user_ids = array_map('trim', explode(',', $current_value));
            } else {
                $current_user_ids = array($current_value);
            }
        }
        
        ob_start();
        ?>
        <div class="pisol-aaot-user-wrapper">
            <input type="hidden" name="user_search_nonce" value="<?php echo esc_attr(wp_create_nonce('search-users')); ?>" />
            <select 
                name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value][]"
                class="wc-product-search"
                data-placeholder="<?php esc_attr_e('Search for users by email...', 'auto-assign-order-tags-for-woocommerce'); ?>"
                data-action="pisol_aaot_json_search_users"
                data-security="<?php echo esc_attr(wp_create_nonce('search-users')); ?>"
                multiple="multiple"
                style="width: 100%;"
            >
                <?php 
                if (!empty($current_user_ids)) : 
                    foreach ($current_user_ids as $user_id) :
                        if (empty($user_id)) continue;
                        
                        if ($user_id === 'guest') {
                            // Special handling for guest users
                            echo '<option value="guest" selected="selected">';
                            echo esc_html__('Guest Checkout (No Account)', 'auto-assign-order-tags-for-woocommerce');
                            echo '</option>';
                        } else {
                            // Get registered user data
                            $user = get_user_by('id', $user_id);
                            if ($user) {
                                $user_email = sanitize_email($user->user_email);
                                $user_name = sanitize_text_field($user->display_name);
                                $display_name = sprintf('%s (%s)', $user_name, $user_email);
                                echo '<option value="' . esc_attr($user_id) . '" selected="selected">';
                                echo esc_html($display_name);
                                echo '</option>';
                            }
                        }
                    endforeach;
                endif; 
                ?>
            </select>
            <p class="description"><?php esc_html_e('Search and select one or more users by email', 'auto-assign-order-tags-for-woocommerce'); ?></p>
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
     * @param mixed $value User IDs to check.
     * @return bool
     */
    public function is_match($return, $order, $operator, $value) {
        if (!$order || !is_a($order, 'WC_Order') || empty($value)) {
            return false;
        }
        
        // Ensure we have an array of user IDs
        $user_ids = is_array($value) ? $value : array($value);
        
        // Check if the order was placed by a registered user or guest
        $order_user_id = $order->get_user_id();
        $is_guest = ($order_user_id === 0);
        
        // Check if the order user matches any of the selected users
        $match = false;
        
        if ($is_guest) {
            // Check if guest is in the list of users to match
            $match = in_array('guest', $user_ids);
        } else {
            // Check if the order's user ID is in the list of users to match
            $match = in_array($order_user_id, $user_ids);
        }
        
        switch ($operator) {
            case 'in':
                return $match;
            case 'not_in':
                return !$match;
            default:
                return false;
        }
    }
}