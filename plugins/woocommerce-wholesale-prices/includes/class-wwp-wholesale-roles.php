<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Model that houses the logic of wholesale roles.
 *
 * @since 1.0.0
 * @since 2.2.9 Harden registered wholesale roles option reads against over-serialized values.
 */
class WWP_Wholesale_Roles {

    /**
     * Property that holds the single main instance of WWP_Wholesale_Roles.
     *
     * @since 1.0.0
     * @access private
     * @var WWP_Wholesale_Roles
     */
    private static $_instance;

    /**
     * Whether 'wwp_wholesale_role_for_product' narrowing is switched off for the current call stack.
     *
     * @since 2.4.0
     * @access private
     * @var bool
     */
    private static $narrowing_suspended = false;

    /**
     * WWP_Wholesale_Roles constructor.
     *
     * @since 2.1.7
     * @access public
     *
     * @param array $dependencies Array of instance objects of all dependencies of WWP_Wholesale_Roles model.
     */
    public function __construct( $dependencies = array() ) {
        // Nothing to see here yet.
    }

    /**
     * Ensure that only one instance of WWP_Wholesale_Roles is loaded or can be loaded (Singleton Pattern).
     * *NOTE: Will be remove on future versions and update to instance() method.
     *
     * @since 1.0.0
     * @access public
     *
     * @return WWP_Wholesale_Roles
     */
    public static function getInstance() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
        if ( ! self::$_instance instanceof self ) {
            self::$_instance = new self();
        }

        return self::$_instance;
    }

    /**
     * Add custom user role.
     *
     * @since 1.0.0
     * @since 2.2.9 Fall back to a minimal capability set when the WooCommerce 'customer' role is
     *              unavailable (e.g. multisite sub-site network activation) so the role is always created.
     *
     * @param string $roleKey  Role key.
     * @param string $roleName Role name.
     */
    public function addCustomRole( $roleKey, $roleName ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
        global $wp_roles;
        if ( ! isset( $wp_roles ) ) {
            $wp_roles = new WP_Roles(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        }

        $customerRole = $wp_roles->get_role( 'customer' ); // Copy customer role capabilities.

        /*
         * Fall back to a minimal capability set when the WooCommerce 'customer' role is not
         * registered yet. This happens during multisite network activation on a fresh sub-site
         * where WooCommerce has not set up its roles for that site; the previous
         * `if ( $customerRole )` guard skipped role creation entirely, so the subsequent
         * addCustomCapability() call then fataled with add_cap() on a null role.
         */
        $capabilities = $customerRole ? $customerRole->capabilities : array( 'read' => true );

        do_action( 'wwp_action_before_add_custom_role', $roleKey, $roleName, $capabilities );

        add_role( $roleKey, $roleName, $capabilities );

        do_action( 'wwp_action_after_add_custom_role', $roleKey, $roleName, $capabilities );
    }

    /**
     * Add custom capability to a given user role.
     *
     * @since 1.0.0
     * @since 2.2.9 Guard against a missing role to avoid a fatal `add_cap()` on null during
     *              multisite network activation.
     *
     * @param string $roleKey Role key.
     * @param string $cap     Capability.
     */
    public function addCustomCapability( $roleKey, $cap ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
        do_action( 'wwp_action_before_add_custom_cap', $roleKey, $cap );

        $role = get_role( $roleKey );

        // Guard against a missing role so activation does not fatal with add_cap() on null
        // (e.g. the role could not be created because the WooCommerce 'customer' role was
        // unavailable when addCustomRole() ran on a fresh multisite sub-site).
        if ( $role instanceof WP_Role ) {
            $role->add_cap( $cap );
        }

        do_action( 'wwp_action_after_add_custom_cap', $roleKey, $cap );
    }

    /**
     * Remove custom user role.
     *
     * @since 1.0.0
     *
     * @param string $roleKey Role key.
     */
    public function removeCustomRole( $roleKey ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
        do_action( 'wwp_action_before_remove_custom_role', $roleKey );

        remove_role( $roleKey );

        do_action( 'wwp_action_after_remove_custom_role', $roleKey );
    }

    /**
     * Remove custom user capability to a given role.
     *
     * @since 1.0.0
     *
     * @param string $roleKey Role key.
     * @param string $cap     Capability.
     */
    public function removeCustomCapability( $roleKey, $cap ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
        do_action( 'wwp_action_before_remove_custom_cap', $roleKey, $cap );

        $role = get_role( $roleKey );

        if ( $role instanceof WP_Role ) {
            $role->remove_cap( $cap );
        }

        do_action( 'wwp_action_after_remove_custom_cap', $roleKey, $cap );
    }

    /**
     * Register a custom role to the plugin custom role options, the plugin custom role options is used to track
     * all custom roles added via this plugin.
     *
     * @since 1.0.0
     * @since 2.2.9 Read the option through the over-serialization tolerant reader.
     *
     * @param string $roleKey  Role key.
     * @param string $roleName Role name.
     * @param array  $attr     Role attributes.
     */
    public function registerCustomRole( $roleKey, $roleName, $attr ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
        do_action( 'wwp_action_before_register_custom_role', $roleKey, $roleName );

        $registeredCustomRoles = $this->get_registered_custom_roles_option();
        $registeredCustomRoles = array_filter( $registeredCustomRoles );

        $newRole = array( 'roleName' => $roleName );
        foreach ( $attr as $attKey => $attVal ) {
            $newRole[ $attKey ] = $attVal;
        }

        $newRole = apply_filters( 'wwp_filter_new_role', $newRole, $roleKey );

        if ( isset( $registeredCustomRoles[ $roleKey ] ) ) {
            $registeredCustomRoles[ $roleKey ] = $newRole;
        } else {
            $newRegisteredCustomRoles = array( $roleKey => $newRole );
            $registeredCustomRoles    = array_merge( $registeredCustomRoles, $newRegisteredCustomRoles );
        }

        update_option( WWP_OPTIONS_REGISTERED_CUSTOM_ROLES, maybe_serialize( $registeredCustomRoles ), 'no' );

        do_action( 'wwp_action_after_register_custom_role', $roleKey, $roleName );
    }

    /**
     * Unregister a custom role from the plugin custom role options, the plugin custom role options is used to track
     * all custom roles added via this plugin.
     *
     * @since 1.0.0
     * @since 2.2.9 Read the option through the over-serialization tolerant reader.
     *
     * @param string $roleKey  Role key.
     */
    public function unregisterCustomRole( $roleKey ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
        do_action( 'wwp_action_before_unregister_custom_role', $roleKey );

        $registeredCustomRoles = $this->get_registered_custom_roles_option();

        if ( is_array( $registeredCustomRoles ) && array_key_exists( $roleKey, $registeredCustomRoles ) ) {
            unset( $registeredCustomRoles[ $roleKey ] );
        }

        update_option( WWP_OPTIONS_REGISTERED_CUSTOM_ROLES, maybe_serialize( $registeredCustomRoles ), 'no' );

        do_action( 'wwp_action_after_unregister_custom_role', $roleKey );
    }

    /**
     * Return all registered custom role from the plugin custom role options, the plugin custom role options is used to
     * track all custom roles added via this plugin.
     *
     * @since 1.0.0
     * @since 1.3.0 Refactor codebase. Make sure we return an array.
     * @since 2.2.9 Read the option through the over-serialization tolerant reader.
     * @access public
     *
     * @return array
     */
    public function getAllRegisteredWholesaleRoles() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
        $all_registered_wholesale_roles = $this->get_registered_custom_roles_option();

        return apply_filters( 'wwp_registered_wholesale_roles', $all_registered_wholesale_roles );
    }

    /**
     * Read the registered wholesale roles option, tolerating over-serialized values.
     *
     * The option is intentionally stored double-serialized: writers pre-serialize the
     * roles array and update_option() serializes it once more, so a healthy read needs
     * two unserialize passes (get_option() performs one, this method one more). A faulty
     * re-save elsewhere can leave the value triple-serialized, which the normal read
     * cannot resolve — it yields a string, the roles resolve to none, and wholesale
     * pricing disappears across the store. This method unwraps every serialization layer
     * until it resolves the array, and when it detects an over-serialized value it
     * re-saves the option in its canonical form so other readers of the option recover.
     * That repair is a one-time write performed during a read: it is skipped for healthy
     * values and stops recurring once the stored value has been normalized.
     *
     * @since 2.2.9
     * @access private
     *
     * @return array Registered wholesale roles, or an empty array when none are stored.
     */
    private function get_registered_custom_roles_option() {
        $value  = get_option( WWP_OPTIONS_REGISTERED_CUSTOM_ROLES );
        $layers = 0;

        // Unwrap every serialization layer; stop when a pass no longer changes the
        // value so malformed data cannot loop indefinitely.
        while ( is_string( $value ) && is_serialized( $value ) ) {
            $unserialized = maybe_unserialize( $value );
            if ( $unserialized === $value ) {
                break;
            }
            $value = $unserialized;
            ++$layers;
        }

        if ( ! is_array( $value ) ) {
            return array();
        }

        // get_option() already performs one unserialize pass, so a correctly stored
        // (double-serialized) value resolves in exactly one unwrap here. More unwraps
        // mean the stored value was over-serialized, so repair it to the canonical form
        // so the option's other direct readers recover as well. The autoload argument is
        // omitted so this read-path repair only corrects the serialized value and leaves
        // the option's existing autoload setting untouched.
        $expected_unwrap_layers = 1;
        if ( $layers > $expected_unwrap_layers ) {
            update_option( WWP_OPTIONS_REGISTERED_CUSTOM_ROLES, maybe_serialize( $value ) );
        }

        return $value;
    }

    /**
     * Return all WordPress registered user roles.
     *
     * @since 1.0.0
     *
     * @return mixed
     */
    public function getAllRoles() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
        global $wp_roles;

        if ( ! isset( $wp_roles ) ) {
            $wp_roles = new WP_Roles(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        }

        return $wp_roles->get_names();
    }

    /**
     * Return all roles for the current user
     *
     * @since 1.0.0
     * @since 1.2.10 Make sure it returns an array.
     * @since 1.6.0 Add support for passing $user object.
     *
     * @param WP_User|null $user WP_User object, null by default.
     * @return mixed
     */
    public function getUserRoles( $user = null ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
        if ( ! function_exists( 'wp_get_current_user' ) ) {
            include ABSPATH . 'wp-includes/pluggable.php';
        }

        $current_user = is_null( $user ) ? wp_get_current_user() : $user;

        return $current_user->ID && is_array( $current_user->roles ) ? $current_user->roles : array();
    }

    /**
     * Return current user's wholesale role, array is empty if none.
     * We return an array coz we do not close the possibility of allowing a user having multiple wholesale roles in the future.
     * But for the mean time, tho it returns an array, it will only return an array with single element, and that element is the user's current wholesale role.
     *
     * @since 1.0.0
     * @since 1.2.10 Re-index the returned array of wholesale roles.
     * @since 1.6.0 Add support for passing $user object.
     * @since 1.6.4 Add 'wwp_user_wholesale_role' filter to allow 3rd party codes to alter the returned current user's wholesale role.
     * Note that since version 1.0.0 of this plugin, this function returns an array with only 1 element, and that one element is considered
     * as the user's current wholesale role. That is why in various places in this and wwpp's code base we are using [0] to get the first element of the array
     * the array value that was returned by this function, as use it as the current user's wholesale role.
     * As of this version, we do not support multiple wholesale role for one user. The doors are not closed however that why we set this to return an array.
     *
     * @param WP_User|null $user WP_User object, null by default.
     * @return array Array of user wholesale roles.
     */
    public function getUserWholesaleRole( $user = null ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
        $wholesaleRoleKeys = array();

        foreach ( $this->getAllRegisteredWholesaleRoles() as $roleKey => $roleName ) {
            $wholesaleRoleKeys[] = $roleKey;
        }

        if ( ! function_exists( 'wp_get_current_user' ) ) {
            include ABSPATH . 'wp-includes/pluggable.php';
        }

        $user = is_null( $user ) ? wp_get_current_user() : $user;

        return apply_filters( 'wwp_user_wholesale_role', array_values( array_intersect( $this->getUserRoles( $user ), $wholesaleRoleKeys ) ), $user );
    }

    /**
     * Narrow a resolved wholesale role for the product being priced.
     *
     * The user's wholesale role is resolved once per request, before any product is known. This lets
     * integrations restrict that role per product (e.g. a marketplace vendor allowing only some
     * wholesale roles on the vendor's own products) without narrowing it for every other product
     * on the same request. Returning an empty array, or anything that is not an array, prices the
     * product as non-wholesale.
     *
     * A product narrowed away counts as retail for that customer. With WWPP's "remove retail products
     * from cart" setting on, it is removed from a wholesale customer's cart rather than charged its
     * regular price.
     *
     * The price HTML narrows on a variable parent, while the cart narrows on each variation. Callbacks
     * must give the same answer for a parent and its variations, or the displayed range and the cart
     * price disagree.
     *
     * The paths narrowed in full are the price HTML, get_product_raw_wholesale_price(), the v2 and v3
     * shop prices, get_product_wholesale_price_on_cart() and the cart loop. They narrow whatever role
     * they are given, so explicit-role callers (admin product list, REST requests that name a role)
     * are narrowed too. Callers that apply discount filters themselves with the full role, such as
     * order re-pricing, must narrow before those filters. Saves that read a price to decide what to
     * store, and the `wholesale-suite/get-wholesale-price` ability when a `manage_woocommerce` caller
     * reads the stored price, run inside without_role_narrowing().
     *
     * Cost: the callback can run more than once for the same product per request (price HTML, then
     * the shop price, then the raw price). WWP's cart loop runs it once per item; extensions that price
     * cart items themselves (the custom product type filter, WWPP's cart lookups) may narrow the same
     * item again. Any hooked callback also turns off the variable-price aggregate fast path for every
     * product, so each variation is priced in a loop.
     *
     * @since 2.4.0
     * @access public
     *
     * @param array          $user_wholesale_role Resolved wholesale roles.
     * @param int|WC_Product $product             Product being priced. May be a variable parent or one of its variations.
     * @return array Wholesale roles that apply to the product. Empty or non-array input is returned unchanged.
     */
    public static function get_wholesale_role_for_product( $user_wholesale_role, $product ) {
        // Nothing to narrow, nobody narrowing, or a save that must see the full role: hand the role back untouched.
        if ( empty( $user_wholesale_role ) || ! is_array( $user_wholesale_role ) || self::$narrowing_suspended || ! has_filter( 'wwp_wholesale_role_for_product' ) ) {
            return $user_wholesale_role;
        }

        $product = is_a( $product, 'WC_Product' ) ? $product : wc_get_product( $product );

        if ( ! is_a( $product, 'WC_Product' ) ) {
            return $user_wholesale_role;
        }

        /**
         * Filter the wholesale roles that apply to the product being priced.
         * Roles that are not in the input are dropped: the filter can only narrow.
         *
         * @since 2.4.0
         *
         * @param array      $user_wholesale_role Resolved wholesale roles.
         * @param WC_Product $product             Product being priced. May be a variable parent or one of its variations.
         */
        $roles = apply_filters( 'wwp_wholesale_role_for_product', $user_wholesale_role, $product );

        // Narrow only: a role the user does not hold is dropped, so order meta can still match the line's role.
        return is_array( $roles ) ? array_values( array_intersect( $roles, $user_wholesale_role ) ) : array();
    }

    /**
     * Whether an integration narrowed every wholesale role away for a product.
     *
     * Price lookups return their non-wholesale result early when this is true, before their cache
     * and price filters run, so those callbacks never receive an empty role.
     *
     * @since 2.4.0
     * @access public
     *
     * @param array $user_wholesale_role    Wholesale roles before narrowing.
     * @param array $product_wholesale_role Wholesale roles get_wholesale_role_for_product() returned.
     * @return bool True when the user had a wholesale role and none applies to the product.
     */
    public static function is_narrowed_away( $user_wholesale_role, $product_wholesale_role ) {
        return ! empty( $user_wholesale_role ) && empty( $product_wholesale_role );
    }

    /**
     * Run a callable with 'wwp_wholesale_role_for_product' narrowing switched off.
     *
     * Narrowing is a per-request answer. Code that reads a price to decide what to store as product
     * state (e.g. the `{role}_have_wholesale_price` flag) runs inside this, so the stored state does not
     * change when an integration narrows the role for the current request.
     *
     * Narrowing is off for everything the callable runs, filter callbacks included, not only for the
     * product the caller has in mind. The cart loop relies on no `wwp_filter_wholesale_price_cart`
     * callback pricing a product other than the cart item's own; none of WWPP's callbacks does.
     *
     * @since 2.4.0
     * @access public
     *
     * @param callable $callback Code to run without narrowing.
     * @return mixed The callable's return value.
     */
    public static function without_role_narrowing( callable $callback ) {
        $previous                  = self::$narrowing_suspended;
        self::$narrowing_suspended = true;

        try {
            return $callback();
        } finally {
            self::$narrowing_suspended = $previous;
        }
    }

    /**
     * Return the wholesale role(s) to use when pricing a REST request.
     *
     * The wholesale_role request parameter is untrusted input: anyone can add it to any REST route,
     * including WooCommerce routes WWP does not gate. It is therefore never used as the role directly.
     * WWP_REST_API::resolve_wholesale_role_from_authenticated_user() calls this method, so the wholesale/v1
     * request parameter follows the same rules. The first rule that applies wins:
     *
     * 1. A user who holds a wholesale role (the roles getUserWholesaleRole() returns, filters included) is
     *    priced with it. A user with several wholesale roles may name one they hold to price with that role;
     *    any other value is ignored.
     * 2. A user who may preview roles (see WWP_Wholesale_Role_Preview::CAPABILITY) may name any registered
     *    wholesale role to price with it. This includes an administrator with an active role preview, so a
     *    REST client that sends a customer's role as an administrator (WWOF 2.x and below) prices that role.
     * 3. A user with an active role preview who names no registered role is priced with the previewed role.
     * 4. Any other user (guest, customer) gets no wholesale role, whatever the parameter says.
     *
     * An active preview replaces the roles getUserWholesaleRole() returns, so rule 1 does not apply to it.
     *
     * Reading the superglobals here is safe with or without a caller that writes the resolved role back
     * into them, because the value is checked against the user's own roles and capability.
     *
     * @since 2.3.1
     * @access public
     *
     * @param string|null $supplied_role The sanitized wholesale role the request names. Null reads the
     *                                   wholesale_role parameter from $_REQUEST.
     * @return array Wholesale role keys to price with, empty when none applies.
     */
    public function get_rest_request_wholesale_role( $supplied_role = null ) {
        $user_roles = array_values( array_filter( (array) $this->getUserWholesaleRole() ) );

        if ( is_null( $supplied_role ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $supplied_role = isset( $_REQUEST['wholesale_role'] ) && is_string( $_REQUEST['wholesale_role'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['wholesale_role'] ) ) : '';
        }

        $registered_roles = $this->getAllRegisteredWholesaleRoles();
        $can_preview      = current_user_can( WWP_Wholesale_Role_Preview::CAPABILITY );

        // The preview filter makes getUserWholesaleRole() return only the previewed role.
        $preview_role  = $can_preview ? WWP_Wholesale_Role_Preview::instance()->get_active_preview_role( $registered_roles ) : '';
        $is_previewing = '' !== $preview_role && array( $preview_role ) === $user_roles;

        if ( ! empty( $user_roles ) && ! $is_previewing ) {
            return in_array( $supplied_role, $user_roles, true ) ? array( $supplied_role ) : $user_roles;
        }

        if ( '' !== $supplied_role && $can_preview && isset( $registered_roles[ $supplied_role ] ) ) {
            return array( $supplied_role );
        }

        return $is_previewing ? $user_roles : array();
    }

    /**
     * Add current user wholesale role, if any, on body tag classes.
     *
     * @since 1.1.2
     * @since 1.4.0 Refactor codebase.
     * @access public
     *
     * @param array $classes Array of classes for the body tag.
     * @return array Filtered array of classes for the body tag.
     */
    public function add_wholesale_role_to_body_class( $classes ) {
        $wholesale_role = $this->getUserWholesaleRole();

        if ( is_array( $wholesale_role ) && ! empty( $wholesale_role ) ) {
            foreach ( $wholesale_role as $role ) {
                $classes[] = $role;
            }
        }

        return $classes;
    }

    /**
     * Only return wholesale customer role only if WWP is active and WWPP is deactivated.
     *
     * @since 1.11
     * @access public
     *
     * @param array $wholesale_roles Array of wholesale roles.
     * @return array
     */
    public function filter_registered_wholesale_roles( $wholesale_roles ) {
        if ( ! WWP_Helper_Functions::is_plugin_active( 'woocommerce-wholesale-prices-premium/woocommerce-wholesale-prices-premium.bootstrap.php' ) ) {

            if ( isset( $wholesale_roles['wholesale_customer'] ) ) {
                return array( 'wholesale_customer' => $wholesale_roles['wholesale_customer'] );
            }
        }

        return $wholesale_roles;
    }

    /**
     * Integration of WC Navigation Bar.
     *
     * @since 1.11.3
     * @access public
     */
    public function wc_navigation_bar() {
        if ( function_exists( 'wc_admin_connect_page' ) ) {
            wc_admin_connect_page(
                array(
                    'id'        => 'wholesale-roles-page',
                    'screen_id' => 'wholesale_page_wwpp-wholesale-roles-page',
                    'title'     => __( 'Wholesale Roles', 'woocommerce-wholesale-prices' ),
                )
            );
        }
    }

    /**
     * Get wholesale user ids.
     *
     * @since 2.0
     * @access public
     */
    public function get_all_wholesale_user_ids() {
        global $wpdb;

        $wholesale_roles                = array();
        $all_registered_wholesale_roles = $this->getAllRegisteredWholesaleRoles();

        $placeholders = array();
        $values       = array();

        foreach ( $all_registered_wholesale_roles as $role_key => $role_data ) {
            $placeholders[] = 'meta_value LIKE %s';
            $values[]       = '%' . $wpdb->esc_like( $role_key ) . '%';
        }

        $query = "SELECT ID FROM {$wpdb->users}
            WHERE ID IN (
                SELECT user_id FROM {$wpdb->usermeta}
                WHERE meta_key = %s
                AND (" . implode( ' OR ', $placeholders ) . ')
            )';

        array_unshift( $values, $wpdb->prefix . 'capabilities' );
        $query_result = $wpdb->get_results( $wpdb->prepare( $query, $values ), ARRAY_A ); //phpcs:ignore.

        $wholesale_user_ids = array();

        foreach ( $query_result as $result ) {
            $wholesale_user_ids[] = $result['ID'];
        }

        return $wholesale_user_ids;
    }

    /**
     * Whether the site has at least one user with a registered wholesale role.
     *
     * A cheap yes/no check for "any wholesale customers yet?" questions: it stops at the first
     * match (`LIMIT 1`) instead of collecting every ID like {@see self::get_all_wholesale_user_ids()},
     * and matches the quoted role key in the serialized capabilities, so a role whose key contains
     * another role's key isn't mistaken for it. On a store with no wholesale users it still scans the
     * capabilities rows, so call it from places that run rarely (a dashboard load, a one-shot cron),
     * never on every request (#1094).
     *
     * Scaffold for epic #1104. Consumed by: the inbox note (#1113). The dashboard prompt (#1112) reads the
     * onboarding detector's cached `customer` signal instead.
     *
     * @since 2.4.0
     * @access public
     *
     * @return bool
     */
    public function has_any_wholesale_user() {
        global $wpdb;

        $role_keys = array_keys( (array) $this->getAllRegisteredWholesaleRoles() );

        if ( empty( $role_keys ) ) {
            return false;
        }

        $placeholders = array();
        $values       = array( $wpdb->get_blog_prefix() . 'capabilities' );

        foreach ( $role_keys as $role_key ) {
            $placeholders[] = 'meta_value LIKE %s';
            $values[]       = '%' . $wpdb->esc_like( '"' . $role_key . '"' ) . '%';
        }

        $query = "SELECT 1 FROM {$wpdb->usermeta}
            WHERE meta_key = %s
            AND (" . implode( ' OR ', $placeholders ) . ')
            LIMIT 1';

        return null !== $wpdb->get_var( $wpdb->prepare( $query, $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
    }

    /**
     * Execute model.
     *
     * @since 1.4.0
     * @access public
     */
    public function run() {
        add_filter( 'body_class', array( $this, 'add_wholesale_role_to_body_class' ), 10, 1 );
        add_filter( 'wwp_registered_wholesale_roles', array( $this, 'filter_registered_wholesale_roles' ), 10, 1 );
        add_action( 'init', array( $this, 'wc_navigation_bar' ) );
    }
}
