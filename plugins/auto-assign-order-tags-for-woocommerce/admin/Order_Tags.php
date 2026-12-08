<?php
namespace PISOL\AAOT\ADMIN;
/**
 * Custom Post Type for Order Tags
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class responsible for registering and managing the Order Tags post type
 */
class Order_Tags {

    /**
     * The single instance of this class
     *
     * @var Order_Tags
     */
    private static $instance = null;

    /**
     * Allowed HTML for condition fields
     * 
     * @var array
     */
    private static $allowed_html;

    /**
     * Main instance
     * 
     * Ensures only one instance is loaded or can be loaded.
     *
     * @return Order_Tags
     */
    public static function get_instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    public function __construct() {
        // Define allowed HTML for condition fields
        self::$allowed_html = array(
            'input' => array(
                'type' => array(),
                'name' => array(),
                'id' => array(),
                'class' => array(),
                'value' => array(),
                'placeholder' => array(),
                'min' => array(),
                'max' => array(),
                'step' => array(),
                'checked' => array(),
                'required' => array(),
                'data-*' => true,
            ),
            'select' => array(
                'name' => array(),
                'id' => array(),
                'class' => array(),
                'multiple' => array(),
                'data-*' => true,
            ),
            'option' => array(
                'value' => array(),
                'selected' => array(),
            ),
            'optiongroup' => array(
                'label' => array(),
            ),
            'span' => array(
                'class' => array(),
                'id' => array(),
                'data-*' => true,
            ),
            'div' => array(
                'class' => array(),
                'id' => array(),
                'data-*' => true,
            ),
            'label' => array(
                'for' => array(),
                'class' => array(),
            ),
            'p' => array(
                'class' => array(),
            ),
        );

        // Register custom post type
        add_action('init', array($this, 'register_post_type'));
        
        // Add the post type under WooCommerce menu
        add_action('admin_menu', array($this, 'add_to_woocommerce_menu'));
        
        // Remove original menu item
        add_action('admin_menu', array($this, 'remove_default_menu_item'), 999);

        // Add meta box for conditions
        add_action('add_meta_boxes', array($this, 'add_conditions_meta_box'));
        
        // Save conditions when post is saved
        add_action('save_post_pisol_aaot_tags', array($this, 'save_conditions'), 10, 3);
        
        // Enqueue scripts and styles
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));

        // Ensure WooCommerce parent menu stays open & submenu highlighted when viewing our CPT
        add_filter('parent_file', array($this, 'set_parent_file'));
        add_filter('submenu_file', array($this, 'set_submenu_file'));

        add_action('admin_footer', array($this, 'help'));
    }

    /**
     * Get allowed HTML for condition fields
     * 
     * @return array Allowed HTML tags and attributes
     */
    public static function get_allowed_html() {
        return self::$allowed_html;
    }

    /**
     * Register the custom post type
     */
    public function register_post_type() {
        $labels = array(
            'name'               => _x('Order Tags', 'post type general name', 'auto-assign-order-tags-for-woocommerce'),
            'singular_name'      => _x('Order Tag', 'post type singular name', 'auto-assign-order-tags-for-woocommerce'),
            'menu_name'          => _x('Order Tags', 'admin menu', 'auto-assign-order-tags-for-woocommerce'),
            'name_admin_bar'     => _x('Order Tag', 'add new on admin bar', 'auto-assign-order-tags-for-woocommerce'),
            'add_new'            => _x('Add New', 'order tag', 'auto-assign-order-tags-for-woocommerce'),
            'add_new_item'       => __('Add New Order Tag', 'auto-assign-order-tags-for-woocommerce'),
            'new_item'           => __('New Order Tag', 'auto-assign-order-tags-for-woocommerce'),
            'edit_item'          => __('Edit Order Tag', 'auto-assign-order-tags-for-woocommerce'),
            'view_item'          => __('View Order Tag', 'auto-assign-order-tags-for-woocommerce'),
            'all_items'          => __('All Order Tags', 'auto-assign-order-tags-for-woocommerce'),
            'search_items'       => __('Search Order Tags', 'auto-assign-order-tags-for-woocommerce'),
            'parent_item_colon'  => __('Parent Order Tags:', 'auto-assign-order-tags-for-woocommerce'),
            'not_found'          => __('No order tags found.', 'auto-assign-order-tags-for-woocommerce'),
            'not_found_in_trash' => __('No order tags found in Trash.', 'auto-assign-order-tags-for-woocommerce'),
        );

        $args = array(
            'labels'             => $labels,
            'description'        => __('Conditional order tags for WooCommerce orders', 'auto-assign-order-tags-for-woocommerce'),
            'public'             => false,
            'publicly_queryable' => false,
            'show_ui'            => true,
            // Do not create a top-level menu entry; we'll manually add under WooCommerce
            'show_in_menu'       => false,
            'query_var'          => false,
            'rewrite'            => false,
            'capability_type'    => 'post',
            'has_archive'        => false,
            'hierarchical'       => false,
            'menu_position'      => null,
            'supports'           => array('title', 'excerpt'), // Added 'editor' for description
            'menu_icon'          => 'dashicons-tag',
        );

        register_post_type('pisol_aaot_tags', $args);
    }

    /**
     * Add the post type as a submenu under WooCommerce
     */
    public function add_to_woocommerce_menu() {
        add_submenu_page(
            'woocommerce',
            __('Order Tags', 'auto-assign-order-tags-for-woocommerce'),
            __('Order Tags', 'auto-assign-order-tags-for-woocommerce'),
            'manage_woocommerce',
            'edit.php?post_type=pisol_aaot_tags'
        );
    }

    /**
     * Force WooCommerce menu to stay selected as parent for our CPT screens
     *
     * @param string $parent_file
     * @return string
     */
    public function set_parent_file($parent_file){
        global $current_screen;
        if( isset($current_screen->post_type) && 'pisol_aaot_tags' === $current_screen->post_type ){
            $parent_file = 'woocommerce';
        }
        return $parent_file;
    }

    /**
     * Highlight the correct submenu item under WooCommerce for our CPT
     *
     * @param string $submenu_file
     * @return string
     */
    public function set_submenu_file($submenu_file){
        global $current_screen;
        if( isset($current_screen->post_type) && 'pisol_aaot_tags' === $current_screen->post_type ){
            $submenu_file = 'edit.php?post_type=pisol_aaot_tags';
        }
        return $submenu_file;
    }

    /**
     * Remove the default menu item since we're adding it under WooCommerce
     */
    public function remove_default_menu_item() {
        remove_menu_page('edit.php?post_type=pisol_aaot_tags');
    }

    /**
     * Add meta box for tag conditions
     */
    public function add_conditions_meta_box() {
        add_meta_box(
            'pisol_aaot_tag_conditions',
            __('Step 1: Conditions that decide when to apply the tag (Required) ', 'auto-assign-order-tags-for-woocommerce'),
            array($this, 'render_conditions_meta_box'),
            'pisol_aaot_tags',
            'normal',
            'high'
        );
    }

    /**
     * Render the conditions meta box content
     *
     * @param \WP_Post $post The post object.
     */
    public function render_conditions_meta_box($post) {
        // Add nonce for security
        wp_nonce_field('pisol_aaot_save_conditions', 'pisol_aaot_conditions_nonce');

        $conditions = get_post_meta($post->ID, '_pisol_aaot_conditions', true);
        $conditions = $conditions ? $conditions : array();
        
        // Debug - show the stored conditions (remove in production)
        // echo '<pre>' . esc_html(print_r($conditions, true)) . '</pre>';
        
        $condition_types = $this->get_condition_types();
        $logic_operators = array('AND', 'OR');
        
        // Include the template for conditions form
        include plugin_dir_path(__FILE__) . 'templates/conditions-form.php';
    }

    /**
     * Get all available condition types from condition classes
     *
     * @return array Array of condition types
     */
    private function get_condition_types() {
        $condition_types = array();
        
        // Apply filter to allow condition classes to register themselves
        $flat_condition_types = apply_filters('pisol_aaot_condition_types', array());
        
        // Get the condition objects to organize by group
        $condition_objects = apply_filters('pisol_aaot_condition_objects', array());
        
        // Create grouped structure if we have condition objects
        if (!empty($condition_objects)) {
            $grouped_conditions = array();
            
            // Group conditions by their group property
            foreach ($condition_objects as $condition) {
                if (method_exists($condition, 'get_id') && method_exists($condition, 'get_name') && method_exists($condition, 'get_group')) {
                    $group = $condition->get_group();
                    $id = $condition->get_id();
                    $name = $condition->get_name();
                    
                    if (!isset($grouped_conditions[$group])) {
                        $grouped_conditions[$group] = array();
                    }
                    
                    $grouped_conditions[$group][$id] = $name;
                }
            }
            
            // Sort groups alphabetically
            ksort($grouped_conditions);
            
            // Within each group, sort conditions alphabetically
            foreach ($grouped_conditions as $group => $conditions) {
                asort($conditions);
                $grouped_conditions[$group] = $conditions;
            }
            
            return $grouped_conditions;
        }
        
        // Fallback to flat structure if no condition objects are available
        return $flat_condition_types;
    }

    /**
     * Save conditions when the post is saved
     *
     * @param int $post_id The post ID.
     * @param \WP_Post $post The post object.
     * @param bool $update Whether this is an existing post being updated.
     */
    public function save_conditions($post_id, $post, $update) {
        // Check if nonce is valid
        if (!isset($_POST['pisol_aaot_conditions_nonce']) || !wp_verify_nonce( sanitize_text_field(wp_unslash($_POST['pisol_aaot_conditions_nonce'])), 'pisol_aaot_save_conditions')) {
            return;
        }

        // Check if user has permission
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Don't save during autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // Check if correct post type
        if ('pisol_aaot_tags' !== $post->post_type) {
            return;
        }

        // Sanitize and save conditions
        if (isset($_POST['pisol_aaot_conditions']) && is_array($_POST['pisol_aaot_conditions'])) {
            $raw_consitions = map_deep(wp_unslash($_POST['pisol_aaot_conditions']), 'sanitize_text_field');
            $conditions = $this->sanitize_conditions($raw_consitions);
            
            update_post_meta($post_id, '_pisol_aaot_conditions', $conditions);
        } else {
            delete_post_meta($post_id, '_pisol_aaot_conditions');
        }
    }

    /**
     * Sanitize the conditions array
     *
     * @param array $conditions The raw conditions array.
     * @return array Sanitized conditions.
     */
    private function sanitize_conditions($conditions) {
        $sanitized = array();
        
        if (!is_array($conditions)) {
            return $sanitized;
        }
        
        
        
        foreach ($conditions as $group_id => $group) {
            // Skip empty groups (no conditions or invalid data)
            if (empty($group['conditions']) || !is_array($group['conditions'])) {
                continue;
            }
            
            // Initialize this group in the sanitized array
            $sanitized[$group_id] = array(
                'match_type' => isset($group['match_type']) && in_array($group['match_type'], array('all', 'any')) 
                    ? sanitize_text_field($group['match_type']) 
                    : 'all',
                'conditions' => array(),
            );
            
            // Add logic operator for group (except first group)
            if (isset($group['logic'])) {
                $sanitized[$group_id]['logic'] = in_array($group['logic'], array('AND', 'OR')) 
                    ? $group['logic'] 
                    : 'AND';
            }
            
            // Process each condition in this group
            foreach ($group['conditions'] as $condition_id => $condition) {
                // Skip empty conditions
                if (empty($condition['type'])) {
                    continue;
                }
            
                
                $sanitized[$group_id]['conditions'][$condition_id] = array(
                    'type' => sanitize_text_field($condition['type']),
                    'operator' => isset($condition['operator']) ? sanitize_text_field($condition['operator']) : '',
                );
                
                // We no longer need logic for individual conditions
                // The group's match_type handles this logic now
                
                // Handle different value types (array for multi-select or string for regular fields)
                if (isset($condition['value'])) {
                    if (is_array($condition['value'])) {
                        // For multi-select fields, sanitize each value and join with comma
                        $sanitized_values = array_map('sanitize_text_field', $condition['value']);
                        $sanitized[$group_id]['conditions'][$condition_id]['value'] = $sanitized_values;
                        
                    } else {
                        $sanitized[$group_id]['conditions'][$condition_id]['value'] = sanitize_text_field($condition['value']);
                    }
                } else {
                    $sanitized[$group_id]['conditions'][$condition_id]['value'] = '';
                }
            }
            
            // If no valid conditions in this group after sanitizing, remove the group
            if (empty($sanitized[$group_id]['conditions'])) {
                unset($sanitized[$group_id]);
            }
        }
        
        return $sanitized;
    }

    /**
     * Enqueue scripts and styles for the admin
     *
     * @param string $hook Current admin page.
     */
    public function enqueue_scripts($hook) {
        global $post_type;
        
        // Only enqueue on our post type edit screens
        if (!isset($post_type) || !is_string($post_type) || 'pisol_aaot_tags' !== $post_type) {
            return;
        }
        
        // First check if WooCommerce is active before using WC()
        if (!function_exists('WC')) {
            return;
        }
        
        // Enqueue WooCommerce admin styles with correct handle
        wp_enqueue_style('woocommerce_admin_styles');
        
        // Enqueue SelectWoo script without making it a dependency
        wp_enqueue_script('selectWoo');
        
        // Enqueue our admin styles with no Select2 dependency
        wp_enqueue_style(
            'pisol-aaot-admin',
            plugin_dir_url(__FILE__) . 'assets/css/admin.css',
            array(),
            '1.0.0'
        );
        
        wp_enqueue_script(
            'pisol-aaot-conditions',
            plugin_dir_url(__FILE__) . 'assets/js/conditions.js',
            array('jquery', 'jquery-ui-sortable', 'wp-util', 'selectWoo'),
            '1.0.0',
            true
        );
        
        // Localize script with data
        wp_localize_script(
            'pisol-aaot-conditions',
            'pisol_aaot_conditions',
            array(
                'nonce' => wp_create_nonce('pisol_aaot_ajax_nonce'),
                'condition_types' => $this->get_condition_types(),
                'texts' => array(
                    'add_group' => __('Add Condition Group', 'auto-assign-order-tags-for-woocommerce'),
                    'add_rule' => __('Add Condition', 'auto-assign-order-tags-for-woocommerce'),
                    'remove' => __('Remove', 'auto-assign-order-tags-for-woocommerce'),
                    'choose_condition' => __('Select Condition', 'auto-assign-order-tags-for-woocommerce'),
                    'confirm_remove_group' => __('Are you sure you want to remove this condition group?', 'auto-assign-order-tags-for-woocommerce'),
                )
            )
        );
    }

    function help(){
        global $post_type;
        
        // Only enqueue on our post type edit screens
        if (!isset($post_type) || !is_string($post_type) || 'pisol_aaot_tags' !== $post_type) {
            return;
        }

        $website_url = home_url();
        $plugin_name = 'auto-assign-order-tags-for-woocommerce';
        ?>
        <form action="https://www.piwebsolution.com/quick-support/" method="post" target="_blank" style="display:inline; position:fixed; bottom:30px; right:30px; z-index:9999;" >
            <input type="hidden" name="website_url" value="<?php echo esc_attr( $website_url ); ?>">
            <input type="hidden" name="plugin_name" value="<?php echo esc_attr( $plugin_name ); ?>">
            <button type="submit" style="background:none;border:none;cursor:pointer;padding:0;">
                <img src="<?php echo esc_url( plugin_dir_url( __FILE__ ) ); ?>img/chat.png" 
                    alt="Live Support" title="Quick Support" style="width:60px;height:60px;">
            </button>
        </form>
        <?php
    }
}
