<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_REST_API' ) ) {

    /**
     * Model that houses the logic of WWPP API.
     *
     * @since 1.12
     * @since 2.2.9 Resolve the wholesale role from the authenticated user for wholesale/v1 reads.
     */
    class WWP_REST_API {

        /**
         * Class Properties.
         */

        /**
         * Property that holds the single main instance of WWP_REST_API.
         *
         * @since 1.12.0
         * @access private
         * @var WWP_REST_API
         */
        private static $_instance;

        /**
         * Property that holds WWP API Products Controllers.
         *
         * @since 1.12.0
         * @access public
         * @var WWP_REST_API_Wholesale_Products_Controller
         */
        public $wwp_rest_api_wholesale_products_controller;

        /**
         * Property that holds WWP API Variations Controllers.
         *
         * @since 1.12.0
         * @access public
         * @var WWP_REST_API_Wholesale_Variations_Controller
         */
        public $wwp_rest_api_wholesale_variations_controller;

        /**
         * Property that holds WWP API Wholesale Roles Controllers.
         *
         * @since 1.12.0
         * @access public
         * @var WWP_REST_API_Wholesale_Roles_Controller
         */
        public $wwp_rest_api_wholesale_roles_controller;

        /**
         * Class Methods.
         */

        /**
         * WWP_REST_API constructor.
         *
         * @since 1.12.0
         * @access public
         *
         * @param array $dependencies Array of instance objects of all dependencies of WWP_REST_API model.
         */
        public function __construct( $dependencies = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
            add_action( 'woocommerce_loaded', array( $this, 'load_wwp_api' ), 10 );
        }

        /**
         * Load WWP API.
         *
         * @since 1.16.0
         * @since 2.2.9 Pin the request wholesale_role to the authenticated user's real role for wholesale/v1 reads.
         * @access public
         */
        public function load_wwp_api() {
            // API controllers using wholesale/v1 namespace.
            add_action( 'rest_api_init', array( $this, 'load_api_wwp_controllers' ), 5 );

            // Authenticate users if api keys are provided.
            add_action( 'woocommerce_rest_is_request_to_rest_api', array( $this, 'authenticate_user' ) );

            // Resolve the wholesale role from the authenticated user, ignoring a tampered request param.
            add_filter( 'rest_pre_dispatch', array( $this, 'resolve_wholesale_role_from_authenticated_user' ), 10, 3 );
        }

        /**
         * Ensure that only one instance of WWP_REST_API is loaded or can be loaded (Singleton Pattern).
         *
         * @since 1.12.0
         * @access public
         *
         * @param array $dependencies Array of instance objects of all dependencies of WWP_REST_API model.
         * @return WWP_REST_API
         */
        public static function instance( $dependencies = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
            if ( ! self::$_instance instanceof self ) {
                self::$_instance = new self();
            }

            return self::$_instance;
        }

        /**
         * WWPP API controllers under wwpp/v1 namespace.
         *
         * @since 1.12
         * @access public
         */
        public function load_api_wwp_controllers() {
            require_once WWP_INCLUDES_PATH . 'api/v1/class-wwp-rest-api-wholesale-products-v1-controller.php';
            require_once WWP_INCLUDES_PATH . 'api/v1/class-wwp-rest-api-wholesale-products-variations-v1-controller.php';
            require_once WWP_INCLUDES_PATH . 'api/v1/class-wwp-rest-api-wholesale-roles-v1-controller.php';

            $this->wwp_rest_api_wholesale_products_controller   = new WWP_REST_Wholesale_Products_V1_Controller();
            $this->wwp_rest_api_wholesale_variations_controller = new WWP_REST_Wholesale_Product_Variations_V1_Controller();
            $this->wwp_rest_api_wholesale_roles_controller      = new WWP_REST_Wholesale_Roles_V1_Controller();
        }

        /**
         * Authenticate if user if using WWPP rest base if api keys are provided.
         *
         * @since 1.12
         * @since 2.3.1 Match the wholesale/v1 route case-insensitively, on the route WordPress serves: the ?rest_route= query
         *              route once REST dispatch is confirmed, else the path after the home path and the REST prefix.
         * @access public
         *
         * @param bool $rest_request Whether the request is a REST API request.
         * @return boolean
         */
        public function authenticate_user( $rest_request ) {
            $route = $this->route_from_request_uri();

            // Authenticate if the request is using the wholesale/v1 endpoint. The route's letter case is ignored by the helper.
            if ( WWP_Helper_Functions::is_wholesale_v1_route( '/' . $route ) ) {
                return true;
            }

            return $rest_request;
        }

        /**
         * Resolve the wholesale role a wholesale user is priced and shown as.
         *
         * The requested role when the user holds it, otherwise the first role they hold. The request role resolver
         * writes it into the wholesale_role request param and the products controller scrub uses it, so the param that
         * WWPP prices with and the role whose data the response shows agree.
         *
         * @since 2.3.1
         *
         * @param string   $requested  Requested wholesale role, an empty string when none.
         * @param string[] $user_roles Wholesale roles the user holds, not empty.
         * @return string The role slug.
         */
        public static function resolve_viewer_wholesale_role( $requested, array $user_roles ) {
            return in_array( $requested, $user_roles, true ) ? $requested : (string) $user_roles[0];
        }

        /**
         * The REST route the request URI points to, resolved the way WordPress and WooCommerce resolve it.
         *
         * Mirrors WC_REST_Authentication::route_from_request_uri(), and also decodes the path.
         * Returns the route without the REST prefix or surrounding slashes, e.g. 'wholesale/v1/products'. A route
         * named in the query string wins over the path, as in WP::parse_request(), but is only trusted once REST
         * dispatch is confirmed; until then, and for any URI outside the REST prefix, an empty string is returned.
         *
         * WWP keeps its own copy because WooCommerce's method is private and missing from older WooCommerce versions.
         * Keep it in step with how WP::parse_request() and WooCommerce resolve the route: if they diverge, API-key
         * auth is turned on for a route WordPress does not serve, or left off for one it does.
         *
         * @since 2.3.1
         * @access private
         *
         * @return string
         */
        private function route_from_request_uri() {
            if ( empty( $_SERVER['REQUEST_URI'] ) ) {
                return '';
            }

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed and compared against REST route prefixes only, never output or stored; sanitizing would diverge from the route WordPress dispatches.
            $request_uri = wp_unslash( $_SERVER['REQUEST_URI'] );

            // Collapse a leading "//" first: wp_parse_url() would read the next segment as a host, and WordPress trims it when routing.
            if ( str_starts_with( $request_uri, '//' ) ) {
                $request_uri = '/' . ltrim( $request_uri, '/' );
            }

            $query_string = wp_parse_url( $request_uri, PHP_URL_QUERY );
            $query_params = array();

            if ( is_string( $query_string ) ) {
                parse_str( $query_string, $query_params );
            }

            // Plain permalinks carry the route in the query string, and WordPress serves it over the path.
            if ( isset( $query_params['rest_route'] ) ) {
                // wp_is_rest_endpoint() needs WordPress 6.5; earlier versions only have the REST_REQUEST constant.
                $is_rest_dispatch = function_exists( 'wp_is_rest_endpoint' ) ? wp_is_rest_endpoint() : ( defined( 'REST_REQUEST' ) && REST_REQUEST );

                // Only trust and read it once dispatch is confirmed and it's a single value.
                if ( ! $is_rest_dispatch || ! is_string( $query_params['rest_route'] ) ) {
                    return '';
                }

                return trim( $query_params['rest_route'], '/' );
            }

            $request_path = wp_parse_url( $request_uri, PHP_URL_PATH );

            if ( ! is_string( $request_path ) ) {
                return '';
            }

            // Strip the site's home path the way WP::parse_request() does: from the raw path, because home_url() keeps its
            // path encoded. Only the remainder is decoded, so the REST prefix is matched at the start.
            $request_path = trim( $request_path, '/' );
            $home_path    = wp_parse_url( home_url(), PHP_URL_PATH );

            if ( is_string( $home_path ) && '' !== $home_path ) {
                $home_path = trim( $home_path, '/' );

                if ( 0 === stripos( $request_path, $home_path ) ) {
                    $request_path = trim( substr( $request_path, strlen( $home_path ) ), '/' );
                }
            }

            $request_path = rawurldecode( $request_path );

            if ( str_starts_with( $request_path, 'index.php/' ) ) {
                $request_path = substr( $request_path, strlen( 'index.php/' ) );
            }

            // The prefix is matched as WordPress does, case-sensitively; anything else is not a REST request.
            $rest_prefix = trailingslashit( rest_get_url_prefix() );

            if ( ! str_starts_with( $request_path, $rest_prefix ) ) {
                return '';
            }

            return trim( substr( $request_path, strlen( $rest_prefix ) ), '/' );
        }

        /**
         * Pin a mismatched wholesale_role request param to the authenticated user's real role.
         *
         * On wholesale/v1 read requests the wholesale role is the source of truth for both
         * authorization and which per-role prices/variations are returned. When the request
         * carries a wholesale_role that does not match the authenticated wholesale user's
         * actual role, the server overrides it with the user's real role so a tampered or
         * mismatched param can neither trigger a 403 for a legitimate wholesale user nor
         * expose another role's data. Requests without a wholesale_role param, and users
         * who have no wholesale role (guests, admins, shop managers, plain customers), are
         * left untouched so their existing capability-based authorization is preserved.
         *
         * The role comes from WWP_Wholesale_Roles::get_rest_request_wholesale_role(), the same
         * rules REST price rendering uses. See that method for the order in which the rules apply.
         *
         * Hooked on rest_pre_dispatch so the correction lands on the shared WP_REST_Request
         * before the route's permission callback and query run.
         *
         * @since 2.2.9
         * @since 2.3.1 Resolve the role with WWP_Wholesale_Roles::get_rest_request_wholesale_role(), so an
         *              explicit registered role from a user who may preview roles wins over an active preview.
         * @since 2.3.1 Match the wholesale/v1 route case-insensitively and anchored to the namespace.
         * @access public
         *
         * @param mixed           $result  Response to replace the requested version with, or null to continue.
         * @param WP_REST_Server  $server  Server instance.
         * @param WP_REST_Request $request Request used to generate the response.
         * @return mixed The unmodified $result.
         */
        public function resolve_wholesale_role_from_authenticated_user( $result, $server, $request ) {
            // Never interfere when another handler already short-circuited the dispatch.
            if ( is_wp_error( $result ) || ! ( $request instanceof WP_REST_Request ) ) {
                return $result;
            }

            // Only wholesale/v1 read requests resolve a role.
            if ( 'GET' !== $request->get_method() || ! WWP_Helper_Functions::is_wholesale_v1_route( $request->get_route() ) ) {
                return $result;
            }

            $supplied_role = $request->get_param( 'wholesale_role' );

            // Only act when the client supplied a wholesale_role. An absent param keeps the
            // request untouched so the no-role authorization path is unchanged.
            if ( ! is_string( $supplied_role ) || '' === $supplied_role ) {
                return $result;
            }

            global $wc_wholesale_prices;

            if ( ! is_object( $wc_wholesale_prices ) || ! isset( $wc_wholesale_prices->wwp_wholesale_roles ) ) {
                return $result;
            }

            $supplied_role = sanitize_text_field( $supplied_role );
            $user_roles    = $wc_wholesale_prices->wwp_wholesale_roles->get_rest_request_wholesale_role( $supplied_role );

            // Users who resolve to no wholesale role (guests, plain customers, admins naming an
            // unregistered role) authorize via their capabilities, so leave their request param as-is.
            if ( empty( $user_roles ) ) {
                return $result;
            }

            // Server is the source of truth: when the supplied role is not the resolved one, replace
            // it with the user's real role (the first, as only one is supported). A param that
            // already matches one of the resolved roles is left untouched.
            if ( self::resolve_viewer_wholesale_role( $supplied_role, $user_roles ) !== $supplied_role ) {
                $request->set_param( 'wholesale_role', $user_roles[0] );
            }

            return $result;
        }
    }

}
