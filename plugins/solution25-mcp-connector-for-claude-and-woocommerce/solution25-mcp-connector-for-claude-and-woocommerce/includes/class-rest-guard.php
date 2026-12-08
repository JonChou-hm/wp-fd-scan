<?php
/**
 * What a connection's key may reach beyond its role's capabilities.
 *
 * @package Solution25\AiConnector
 */

namespace Solution25\AiConnector;

defined( 'ABSPATH' ) || exit;

/**
 * Narrows the REST API for key users where WooCommerce's capability checks
 * are wider than what was granted, and opens the two things the gateway
 * needs that no capability expresses on its own.
 *
 * - Only the WooCommerce REST API v3. Before version 11.1, WooCommerce
 *   accepts its keys on any URL that contains "wp-json/wc/", also in the
 *   query string, so a key would otherwise reach the WordPress API, and
 *   admin-ajax.php, admin-post.php or the storefront as a signed-in user.
 *   A key user is therefore signed in only when the request's path is the
 *   WooCommerce REST API v3, and only REST routes in it are dispatched.
 * - The gateway's status check reads the WooCommerce and WordPress version
 *   from system_status, which needs manage_woocommerce. A key user may read
 *   exactly those two fields and nothing else of system_status.
 * - Adding a note to an order needs publish_shop_orders, which would also
 *   allow creating orders and refunds. A key user with Orders: Edit may add
 *   notes; creating orders needs Orders: Create.
 * - Refunds can pay money back through the payment provider: never.
 * - Reviews, categories, tags and attributes follow the granted level for
 *   each action: Edit, Create and Delete are separate grants, although
 *   WooCommerce asks for one capability for several of them (edit_products
 *   for every change to a review, edit_product_terms to edit and create).
 * - Customers: read only, and only users whose only role is customer, never
 *   staff, also staff who are customers too.
 * - With High-Performance Order Storage and no sync to posts, an order's post
 *   is a placeholder whose post type asks for the capabilities of blog posts
 *   (edit_others_posts and so on). For key users the order capabilities are
 *   asked instead, so Orders: Edit and Delete work without any right on posts.
 */
final class Rest_Guard {

	private const NAMESPACE_ROUTE = '/wc/v3';

	private const SYSTEM_STATUS_ROUTE = '/wc/v3/system_status';

	private const ORDER_NOTES_ROUTE = '#^/wc/v3/orders/\d+/notes$#';

	private const VERSION_FIELDS = array( 'environment.version', 'environment.wp_version' );

	private const CUSTOMER_ROLE = 'customer';

	private const ORDER_PLACEHOLDER = 'shop_order_placehold';

	private const POST_META_CAPABILITIES = array( 'read_post', 'edit_post', 'delete_post' );

	private const HTTP_FORBIDDEN = 403;

	/**
	 * WooCommerce signs keys in on determine_current_user at priority 15.
	 */
	private const AFTER_WOOCOMMERCE_AUTHENTICATION = 20;

	/**
	 * The request whose permission is being checked.
	 *
	 * @var \WP_REST_Request|null
	 */
	private static $request = null;

	/**
	 * Hooks into the REST API.
	 */
	public static function register(): void {
		add_filter( 'determine_current_user', array( self::class, 'only_on_the_api' ), self::AFTER_WOOCOMMERCE_AUTHENTICATION );
		add_filter( 'rest_pre_dispatch', array( self::class, 'refuse_other_apis' ), 10, 3 );
		add_filter( 'rest_request_before_callbacks', array( self::class, 'remember_request' ), 10, 3 );
		add_filter( 'woocommerce_rest_check_permissions', array( self::class, 'check' ), 100, 4 );
		add_filter( 'woocommerce_rest_customer_query', array( self::class, 'only_customers' ), 100 );
		add_filter( 'map_meta_cap', array( self::class, 'order_placeholder_capabilities' ), 10, 4 );
	}

	/**
	 * Signs a key user in only on the WooCommerce REST API v3. On any other
	 * request, such as admin-ajax.php or a storefront page whose query string
	 * names the API, the request runs as a visitor.
	 *
	 * WooCommerce hands over the key's user id as a string, as the database
	 * returns it.
	 *
	 * @param int|string|false|mixed $user_id User WordPress and WooCommerce found.
	 * @return int|string|false|mixed
	 */
	public static function only_on_the_api( $user_id ) {
		if ( ! is_numeric( $user_id ) || ! Key_User::is_key_user( (int) $user_id ) || self::request_is_the_api() ) {
			return $user_id;
		}

		return 0;
	}

	/**
	 * Whether the request is the WooCommerce REST API v3: its path under the
	 * site's REST address (also /index.php/wp-json/...). The query string
	 * never counts.
	 */
	private static function request_is_the_api(): bool {
		// A rest_route parameter overrides the path in WordPress, and an empty one
		// makes the request a storefront page. Pairing needs pretty permalinks, so
		// a connected shop never needs it.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Only checks that the parameter is there.
		if ( isset( $_GET['rest_route'] ) || isset( $_POST['rest_route'] ) ) {
			return false;
		}

		// The raw address, as WordPress routes on it: esc_url_raw() drops characters,
		// so a copy of it can name the API while WordPress serves another page.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared, never output or stored.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		// WordPress trims leading slashes, but wp_parse_url() would read // as a host.
		$uri  = '/' . ltrim( $uri, '/' );
		$path = untrailingslashit( rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) ) );
		$home = untrailingslashit( rawurldecode( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) );

		foreach ( array( $home, $home . '/index.php' ) as $base ) {
			$prefix = $base . '/' . rest_get_url_prefix();
			if ( str_starts_with( $path, $prefix . '/' ) && self::is_the_api_route( substr( $path, strlen( $prefix ) ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a REST route is the WooCommerce REST API v3 or below it.
	 *
	 * @param string $route Route, such as /wc/v3/products.
	 */
	private static function is_the_api_route( string $route ): bool {
		$route = untrailingslashit( $route );

		return self::NAMESPACE_ROUTE === $route || str_starts_with( $route, self::NAMESPACE_ROUTE . '/' );
	}

	/**
	 * Refuses every REST route outside the WooCommerce REST API v3.
	 *
	 * @param mixed                  $result  Answer so far.
	 * @param \WP_REST_Server        $server  Server.
	 * @param \WP_REST_Request|mixed $request Request.
	 * @return mixed
	 */
	public static function refuse_other_apis( $result, $server, $request ) {
		if ( ! self::is_key_user() || ! $request instanceof \WP_REST_Request ) {
			return $result;
		}

		$route = untrailingslashit( $request->get_route() );
		if ( self::NAMESPACE_ROUTE === $route || str_starts_with( $route, self::NAMESPACE_ROUTE . '/' ) ) {
			return $result;
		}

		return self::refusal();
	}

	/**
	 * Keeps the request for check(), which WooCommerce calls without it.
	 *
	 * @param mixed                  $response Answer so far.
	 * @param array<mixed>           $handler  Route handler.
	 * @param \WP_REST_Request|mixed $request  Request.
	 * @return mixed
	 */
	public static function remember_request( $response, $handler, $request ) {
		self::$request = $request instanceof \WP_REST_Request ? $request : null;

		return $response;
	}

	/**
	 * WooCommerce's permission answer, narrowed or opened for key users.
	 *
	 * @param bool   $permission  WooCommerce's answer from the capabilities.
	 * @param string $context     read, create, edit, delete or batch.
	 * @param int    $object_id   Object, or 0.
	 * @param string $object_type Post type, taxonomy or object name.
	 * @return bool
	 */
	public static function check( $permission, $context, $object_id, $object_type ) {
		if ( ! self::is_key_user() ) {
			return $permission;
		}

		$permission = (bool) $permission;

		switch ( $object_type ) {
			case 'system_status':
				return 'read' === $context && self::asks_versions_only();
			case 'shop_order':
				return $permission || ( 'create' === $context && self::adds_order_note() && current_user_can( 'edit_others_shop_orders' ) );
			case 'shop_order_refund':
				return 'read' === $context && $permission;
			case 'attributes':
				return self::granted( 'category', (string) $context );
			case 'product_review':
				return $permission && self::granted( 'review', (string) $context );
			case 'user':
				return $permission && 'read' === $context && ( 0 === (int) $object_id || self::is_customer( (int) $object_id ) );
		}

		if ( is_object_in_taxonomy( 'product', (string) $object_type ) ) {
			return $permission && self::granted( 'category', (string) $context );
		}

		return $permission;
	}

	/**
	 * Whether the key user was granted the level a request's context needs in
	 * an area: View to read, Edit, Create or Delete to change, all three for a
	 * batch. WooCommerce's capabilities cannot tell these apart everywhere,
	 * for example Edit and Create of categories.
	 *
	 * @param string $area    Permission area, such as review.
	 * @param string $context read, create, edit, delete or batch.
	 */
	private static function granted( string $area, string $context ): bool {
		$levels = array(
			'read'   => array( Permissions::VIEW ),
			'edit'   => array( Permissions::EDIT ),
			'create' => array( Permissions::CREATE ),
			'delete' => array( Permissions::DELETE ),
			'batch'  => array( Permissions::EDIT, Permissions::CREATE, Permissions::DELETE ),
		);
		if ( ! isset( $levels[ $context ] ) ) {
			return false;
		}

		foreach ( $levels[ $context ] as $level ) {
			if ( ! Key_User::has_grant( get_current_user_id(), $area . '.' . $level ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Lists only customers to key users, whatever role the request asks for.
	 *
	 * @param array<string, mixed>|mixed $query_args Arguments for WP_User_Query.
	 * @return array<string, mixed>|mixed
	 */
	public static function only_customers( $query_args ) {
		if ( self::is_key_user() && is_array( $query_args ) ) {
			unset( $query_args['role__in'] );
			$query_args['role']         = self::CUSTOMER_ROLE;
			$query_args['role__not_in'] = array_values( array_diff( array_keys( wp_roles()->roles ), array( self::CUSTOMER_ROLE ) ) );
		}

		return $query_args;
	}

	/**
	 * Asks a key user for order capabilities on an HPOS order placeholder.
	 *
	 * @param list<string> $caps    Capabilities WordPress will check.
	 * @param string       $cap     Meta capability asked for.
	 * @param int          $user_id User.
	 * @param array<mixed> $args    The post id first.
	 * @return list<string>
	 */
	public static function order_placeholder_capabilities( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, self::POST_META_CAPABILITIES, true ) || ! isset( $args[0] ) || ! is_numeric( $args[0] ) || ! Key_User::is_key_user( (int) $user_id ) ) {
			return $caps;
		}
		if ( self::ORDER_PLACEHOLDER !== get_post_type( (int) $args[0] ) ) {
			return $caps;
		}

		$placeholder = get_post_type_object( self::ORDER_PLACEHOLDER );
		$orders      = get_post_type_object( 'shop_order' );
		if ( null === $placeholder || null === $orders ) {
			return $caps;
		}

		$names = array_flip( (array) $placeholder->cap );

		return array_map( static fn ( $capability ) => isset( $names[ $capability ] ) ? (string) $orders->cap->{ $names[ $capability ] } : $capability, (array) $caps );
	}

	/**
	 * Whether the current user is a connection's key user.
	 */
	private static function is_key_user(): bool {
		return Key_User::is_key_user( get_current_user_id() );
	}

	/**
	 * Whether the request is GET system_status for the two version fields only.
	 */
	private static function asks_versions_only(): bool {
		$request = self::$request;
		if ( null === $request || 'GET' !== $request->get_method() || self::SYSTEM_STATUS_ROUTE !== untrailingslashit( $request->get_route() ) ) {
			return false;
		}

		$fields = $request->get_param( '_fields' );
		$fields = is_array( $fields ) ? $fields : explode( ',', (string) $fields );
		$fields = array_filter( array_map( 'trim', $fields ) );

		return array() !== $fields && array() === array_diff( $fields, self::VERSION_FIELDS );
	}

	/**
	 * Whether the request adds a note to an order.
	 */
	private static function adds_order_note(): bool {
		$request = self::$request;

		return null !== $request && 'POST' === $request->get_method() && 1 === preg_match( self::ORDER_NOTES_ROUTE, untrailingslashit( $request->get_route() ) );
	}

	/**
	 * Whether a user has the customer role and no other.
	 *
	 * @param int $user_id User.
	 */
	private static function is_customer( int $user_id ): bool {
		$user = get_userdata( $user_id );

		return false !== $user && array( self::CUSTOMER_ROLE ) === array_values( (array) $user->roles );
	}

	/**
	 * The answer for a refused request.
	 */
	private static function refusal(): \WP_Error {
		return new \WP_Error(
			's25_aic_not_granted',
			__( 'This key belongs to an AI connection and may only use the WooCommerce REST API for what was granted.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			array( 'status' => self::HTTP_FORBIDDEN )
		);
	}
}
