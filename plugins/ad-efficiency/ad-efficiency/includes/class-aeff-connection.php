<?php
/**
 * The site key Ad-Efficiency connects with.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Connecting to Ad-Efficiency gives it a key made by this plugin for this
 * site, not a WordPress credential:
 *
 * - The key is accepted only by this plugin's own REST routes
 *   (/wp-json/ad-efficiency/v1). Nothing else in WordPress reads it: it is
 *   not a login, not an application password, and it opens no other route,
 *   no XML-RPC and no admin screen. When the plugin is not running, the key
 *   does nothing at all.
 * - Those routes do only what the plugin offers: read the leads and record
 *   upload results, and, only if the owner turns them on, read and change
 *   product content and the pages Ad-Efficiency made. None of them installs,
 *   activates or removes plugins or themes, manages users, logs anyone in,
 *   changes WordPress settings or modifies site code.
 * - The key belongs to one site: it is kept in that site's options, so on a
 *   network it works on no other site.
 * - The routes never run as the user who approved the connection. They run
 *   as the plugin's service user (AEFF_Service), which has capabilities
 *   only while one of these routes answers a keyed request, and then only
 *   to read the leads and edit product content and pages, nothing
 *   administrative. The routes check them on every request.
 * - Only a keyed hash of the key is stored. Approving again replaces it;
 *   Disconnect on the Leads screen, deactivation and uninstall delete it.
 *
 * The approval page (Settings, hidden: admin.php?page=ad-efficiency-connect)
 * is opened from Ad-Efficiency. It only sends the key to Ad-Efficiency's own
 * address (SERVICE), whatever the request asks.
 */
class AEFF_Connection {

	/**
	 * Option holding the connection (per site).
	 */
	const OPTION = 'aeff_connection';

	/**
	 * Slug of the approval page.
	 */
	const PAGE = 'ad-efficiency-connect';

	/**
	 * The admin-post.php action of the approval form.
	 */
	const ACTION = 'aeff_connect';

	/**
	 * The admin-post.php action of Disconnect.
	 */
	const DISCONNECT = 'aeff_disconnect';

	/**
	 * Request header carrying the key.
	 */
	const HEADER = 'X-AEFF-Key';

	/**
	 * Start of every key.
	 */
	const PREFIX = 'aeffk';

	/**
	 * Characters after the prefix.
	 */
	const KEY_CHARS = 59;

	/**
	 * Ad-Efficiency, the only place a key is ever sent.
	 */
	const SERVICE = 'https://app.ad-efficiency.com';

	/**
	 * Where Ad-Efficiency receives the approval and the refusal.
	 */
	const CALLBACK_PATH = '/oauth/wpleads/callback';
	const REJECT_PATH   = '/oauth/wpleads/rejected';

	/**
	 * Start of the app_id Ad-Efficiency sends.
	 */
	const APP_ID_PREFIX = 'ad0eff1c-1ead-';

	/**
	 * Whether this request authenticated with the key.
	 *
	 * @var bool
	 */
	private static $keyed = false;

	/**
	 * Hook in.
	 */
	public static function hook() {
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'early_check' ), 1 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'reset' ), PHP_INT_MIN );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'authenticate' ), 5, 3 );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'after' ), PHP_INT_MAX, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'reset' ), PHP_INT_MIN );
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_approval' ) );
		add_action( 'admin_post_' . self::DISCONNECT, array( __CLASS__, 'handle_disconnect' ) );
	}

	/**
	 * Whether this request authenticated with the key.
	 *
	 * @return bool
	 */
	public static function keyed_request() {
		return self::$keyed;
	}

	/**
	 * The stored connection, or null.
	 *
	 * @return array|null
	 */
	public static function get() {
		$c = get_option( self::OPTION );
		if ( ! is_array( $c ) || empty( $c['hash'] ) || ! is_string( $c['hash'] ) || empty( $c['user_id'] ) ) {
			return null;
		}
		return $c;
	}

	/**
	 * Keyed hash of a key, as stored.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function digest( $key ) {
		return hash_hmac( 'sha256', $key, wp_salt( 'auth' ) );
	}

	/**
	 * Whether a value has the shape of a key.
	 *
	 * @param mixed $key Value.
	 * @return bool
	 */
	public static function key_shape( $key ) {
		return is_string( $key ) && 1 === preg_match( '/^' . self::PREFIX . '[A-Za-z0-9]{' . self::KEY_CHARS . '}$/D', $key );
	}

	/**
	 * Make a new key for a user and store its hash, replacing any earlier
	 * one. Returns the key, the only time it exists in clear.
	 *
	 * @param int    $user_id User who approved (kept as a record; the key never runs as this user).
	 * @param string $app_id  Ad-Efficiency's id for this connection.
	 * @return string
	 */
	public static function create( $user_id, $app_id ) {
		$key = self::PREFIX . wp_generate_password( self::KEY_CHARS, false, false );
		update_option(
			self::OPTION,
			array(
				'hash'    => self::digest( $key ),
				'user_id' => (int) $user_id,
				'app_id'  => (string) $app_id,
				'created' => time(),
			),
			false
		);
		return $key;
	}

	/**
	 * Forget the connection: the key stops working at once.
	 */
	public static function revoke() {
		delete_option( self::OPTION );
	}

	/**
	 * Whether a key matches the stored one: the service user it runs as, or null.
	 *
	 * @param mixed $key Key.
	 * @return WP_User|null
	 */
	private static function user_for( $key ) {
		$c = self::get();
		if ( ! self::key_shape( $key ) || null === $c || ! hash_equals( $c['hash'], self::digest( $key ) ) ) {
			return null;
		}
		// The restricted service user, never the approving user. Null when it
		// was changed (another role, a capability).
		$user = AEFF_Service::for_key( (int) $c['user_id'] );
		return $user instanceof WP_User ? $user : null;
	}

	/**
	 * A valid key whose site has not finished setting up its service user
	 * (just updated from 1.4.0, setup did not complete): answered 503, so
	 * Ad-Efficiency waits and keeps the key, instead of 401.
	 *
	 * @param mixed $key Key.
	 * @return bool
	 */
	private static function setting_up( $key ) {
		$c = self::get();
		return self::key_shape( $key ) && null !== $c && hash_equals( $c['hash'], self::digest( $key ) ) && ! AEFF_Service::ready();
	}

	/**
	 * Sites that keep their REST API to logged-in users (a security plugin)
	 * decide that in rest_authentication_errors, before any route runs. A
	 * request to this plugin's own routes that carries a valid key counts as
	 * authenticated there; nobody is logged in yet (that happens only when
	 * one of the plugin's routes is about to run, see authenticate()). Any
	 * other route is never looked at.
	 *
	 * @param mixed $result Answer so far.
	 * @return mixed
	 */
	public static function early_check( $result ) {
		if ( null !== $result || empty( $GLOBALS['wp']->query_vars['rest_route'] ) || is_user_logged_in() ) {
			return $result;
		}
		$route = (string) $GLOBALS['wp']->query_vars['rest_route'];
		$key   = isset( $_SERVER['HTTP_X_AEFF_KEY'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_AEFF_KEY'] ) ) : '';
		if ( '' === $key || ! AEFF_REST::in_namespace( $route ) || null === self::user_for( $key ) ) {
			return $result;
		}
		return true;
	}

	/**
	 * Nobody stays logged in with the key: before and after every REST
	 * dispatch, whatever happened in between.
	 *
	 * @param mixed $result Passed through.
	 * @return mixed
	 */
	public static function reset( $result = null ) {
		if ( self::$keyed ) {
			self::$keyed = false;
			wp_set_current_user( 0 );
		}
		return $result;
	}

	/**
	 * Just before one of this plugin's routes runs (WordPress found the
	 * route and the method; its permission check comes next): a request
	 * that carries the key runs as the service user (AEFF_Service), or is
	 * refused.
	 * after() logs out again as soon as the route is done, and reset() on
	 * every dispatch. Requests to any other route are never looked at, so the
	 * key opens nothing else.
	 *
	 * @param mixed $response Answer so far (an error stops the route).
	 * @param mixed $handler  Route handler.
	 * @param mixed $request  Request.
	 * @return mixed
	 */
	public static function authenticate( $response, $handler = null, $request = null ) {
		unset( $handler );
		self::reset();
		if ( is_wp_error( $response ) || ! $request instanceof WP_REST_Request || ! AEFF_REST::in_namespace( $request->get_route() ) ) {
			return $response;
		}
		$key = $request->get_header( self::HEADER );
		if ( null === $key || '' === $key ) {
			return $response;
		}
		$user = self::user_for( $key );
		if ( null === $user ) {
			if ( self::setting_up( $key ) ) {
				return new WP_Error( 'setting_up', AEFF_REST::MESSAGES['setting_up'], array( 'status' => 503 ) );
			}
			return new WP_Error( 'unauthorized', AEFF_REST::MESSAGES['unauthorized'], array( 'status' => 401 ) );
		}
		wp_set_current_user( $user->ID );
		self::$keyed = true;
		return $response;
	}

	/**
	 * After one of this plugin's routes answered a keyed request: nobody is
	 * logged in any more, so nothing that runs later in the same PHP request
	 * (another request of a batch, another plugin) runs as that user.
	 *
	 * @param mixed $response Response.
	 * @param mixed $handler  Route handler.
	 * @param mixed $request  Request.
	 * @return mixed
	 */
	public static function after( $response, $handler = null, $request = null ) {
		unset( $handler, $request );
		if ( self::$keyed ) {
			self::$keyed = false;
			wp_set_current_user( 0 );
		}
		return $response;
	}

	/**
	 * The approval page, hidden from the menu.
	 */
	public static function add_page() {
		$hook = add_submenu_page( 'options.php', __( 'Connect to Ad-Efficiency', 'ad-efficiency' ), '', AEFF_Leads::capability(), self::PAGE, array( __CLASS__, 'render' ) );
		unset( $hook );
	}

	/**
	 * Whether an address is exactly Ad-Efficiency's page at a path, with
	 * only a state in its query.
	 *
	 * @param mixed  $url  Address.
	 * @param string $path Expected path.
	 * @return bool
	 */
	public static function service_url( $url, $path ) {
		if ( ! is_string( $url ) || strlen( $url ) > 300 ) {
			return false;
		}
		$start = self::SERVICE . $path . '?state=';
		if ( 0 !== strpos( $url, $start ) ) {
			return false;
		}
		return 1 === preg_match( '/^[A-Za-z0-9_-]{20,100}$/D', substr( $url, strlen( $start ) ) );
	}

	/**
	 * Whether an app_id is one Ad-Efficiency sends.
	 *
	 * @param mixed $app_id Value.
	 * @return bool
	 */
	public static function app_id_ok( $app_id ) {
		return is_string( $app_id ) && 1 === preg_match( '/^' . self::APP_ID_PREFIX . '[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $app_id );
	}

	/**
	 * The request's approval details, checked, or null.
	 *
	 * @param array $source $_GET or $_POST.
	 * @return array|null
	 */
	private static function request_details( array $source ) {
		$app_id  = isset( $source['app_id'] ) ? sanitize_text_field( wp_unslash( $source['app_id'] ) ) : '';
		$success = isset( $source['success_url'] ) ? esc_url_raw( wp_unslash( $source['success_url'] ) ) : '';
		$reject  = isset( $source['reject_url'] ) ? esc_url_raw( wp_unslash( $source['reject_url'] ) ) : '';
		if ( ! self::app_id_ok( $app_id ) || ! self::service_url( $success, self::CALLBACK_PATH ) || ! self::service_url( $reject, self::REJECT_PATH ) ) {
			return null;
		}
		return array(
			'app_id'      => $app_id,
			'success_url' => $success,
			'reject_url'  => $reject,
		);
	}

	/**
	 * The approval page.
	 */
	public static function render() {
		if ( ! current_user_can( AEFF_Leads::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to connect this site.', 'ad-efficiency' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shown here; the form below carries a nonce and is checked again when sent.
		$d = self::request_details( $_GET );
		echo '<div class="wrap"><h1>' . esc_html__( 'Connect to Ad-Efficiency', 'ad-efficiency' ) . '</h1>';
		if ( null === $d ) {
			echo '<p>' . esc_html__( 'This connection request is not valid. Start again from Ad-Efficiency.', 'ad-efficiency' ) . '</p></div>';
			return;
		}
		if ( ! AEFF_REST::secure() ) {
			echo '<p>' . esc_html__( 'Ad-Efficiency needs this site to use HTTPS.', 'ad-efficiency' ) . '</p></div>';
			return;
		}
		echo '<p>' . esc_html__( 'Ad-Efficiency (app.ad-efficiency.com) asks to connect to this site. If you approve, this plugin makes a key for this site only and sends it to Ad-Efficiency.', 'ad-efficiency' ) . '</p>';
		echo '<p>' . esc_html__( 'The key works only for this plugin\'s own routes (/wp-json/ad-efficiency/v1), and never as your user: it runs as a restricted user named Ad-Efficiency that the plugin adds to this site. That user cannot log in, has no capability outside these routes, and none that is administrative (no plugins, themes, users, settings or code). Through those routes Ad-Efficiency can read the leads this plugin keeps (never what visitors typed) and record the result of each Google Ads upload you approve there. Only if you turn on Product content or Pages in Settings > Ad-Efficiency can it also read and change the content of your products, make new draft pages and change the pages it made, each only after you approve the change in Ad-Efficiency.', 'ad-efficiency' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'The key cannot log in, install or remove plugins or themes, manage users, change WordPress settings, edit code or reach any other part of WordPress.', 'ad-efficiency' ) . '</strong> ' . esc_html__( 'You can disconnect at any time on Settings > Ad-Efficiency leads; deactivating the plugin also deletes the key.', 'ad-efficiency' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		foreach ( $d as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
		}
		echo '<p><button type="submit" name="decision" value="approve" class="button button-primary">' . esc_html__( 'Approve', 'ad-efficiency' ) . '</button> ';
		echo '<button type="submit" name="decision" value="reject" class="button">' . esc_html__( 'Do not approve', 'ad-efficiency' ) . '</button></p>';
		echo '</form></div>';
	}

	/**
	 * The approval form was sent: make the key and send it to Ad-Efficiency,
	 * or tell Ad-Efficiency it was not approved.
	 */
	public static function handle_approval() {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( AEFF_Leads::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to connect this site.', 'ad-efficiency' ), 403 );
		}
		$d = self::request_details( $_POST );
		if ( null === $d ) {
			wp_die( esc_html__( 'This connection request is not valid. Start again from Ad-Efficiency.', 'ad-efficiency' ), 400 );
		}
		$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		if ( 'approve' !== $decision || ! AEFF_REST::secure() ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Only Ad-Efficiency's own refusal page (checked in request_details).
			wp_redirect( $d['reject_url'] );
			exit;
		}
		$service = AEFF_Service::ensure_user( get_current_user_id() );
		if ( null === $service ) {
			wp_die( esc_html__( 'The plugin could not set up its restricted Ad-Efficiency user on this site, so the site was not connected. Try again, or contact hello@ad-efficiency.com.', 'ad-efficiency' ), 500 );
		}
		$key = self::create( get_current_user_id(), $d['app_id'] );
		$url = $d['success_url'] . '&' . http_build_query(
			array(
				'site_url'   => home_url(),
				'user_login' => $service->user_login,
				'password'   => $key,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		nocache_headers();
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Only Ad-Efficiency's own address (checked in request_details).
		wp_redirect( $url );
		exit;
	}

	/**
	 * Disconnect on the Leads screen.
	 */
	public static function handle_disconnect() {
		check_admin_referer( self::DISCONNECT );
		if ( ! current_user_can( AEFF_Leads::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'ad-efficiency' ), 403 );
		}
		self::revoke();
		wp_safe_redirect( AEFF_Leads_Admin::url( array( 'disconnected' => 1 ) ) );
		exit;
	}
}
