<?php
/**
 * The bridge itself: connect, handshake, status, disconnect.
 *
 * Flow (see readme.txt, "External services"):
 *  1. An administrator chooses a non-administrator user (an Editor) and
 *     presses "Connect to Falco". The plugin keeps the hash of a one-time
 *     code for 15 minutes and sends the user to the Falco panel:
 *     {panel}/connect/wordpress?site=...&code=...
 *  2. In the panel the user picks one of their agents and confirms. Falco
 *     calls POST /wp-json/falco/v1/handshake with the code and two fresh
 *     keys made by Falco: the site key and the content key. The plugin burns
 *     the code and stores the site key and the hash of the content key.
 *     WordPress hands over no password or other credential.
 *  3. Falco sends the content key with its REST requests. Only this plugin
 *     understands it, only on the posts, pages, media and categories routes
 *     of this site, and only while the plugin is active.
 *  4. The plugin asks {api}/wp/status with X-Falco-Site-Key for the dashboard
 *     widget, and can disconnect with DELETE {api}/wp/connection.
 *
 * Nothing leaves the site before step 1 is triggered by the administrator.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Falco_Connection {

	const OPTION_SITE_KEY     = 'falco_site_key';
	const OPTION_CONTENT_HASH = 'falco_content_key_hash';
	const OPTION_AGENT        = 'falco_agent';       // array: slug, name, panel_url, connected_at, user_id
	const TRANSIENT_PENDING   = 'falco_pending_connect';
	const TRANSIENT_STATUS    = 'falco_status_cache';
	const PENDING_TTL         = 15 * MINUTE_IN_SECONDS;
	const STATUS_TTL          = 10 * MINUTE_IN_SECONDS;
	const STATUS_RETRY_TTL    = 2 * MINUTE_IN_SECONDS;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'admin_init', array( __CLASS__, 'drop_old_connection' ) );
		add_action( 'admin_post_falco_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_falco_disconnect', array( __CLASS__, 'handle_disconnect' ) );
	}

	/**
	 * Registered when the plugin file loads (see askfalco.php), before any
	 * authentication can happen.
	 */
	public static function guard() {
		// Before WordPress looks for an Application Password (priority 20).
		add_filter( 'determine_current_user', array( __CLASS__, 'authenticate_content_key' ), 15 );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'limit_falco_request' ), 10, 3 );
	}

	/** True when the current request carries the content key. */
	private static $falco_request = false;

	/**
	 * A REST request over HTTPS carrying the content key (HTTP Basic, the
	 * key as the password) runs as the user chosen at "Connect to Falco".
	 * What it may do is decided in limit_falco_request().
	 */
	public static function authenticate_content_key( $user_id ) {
		if ( $user_id || ! defined( 'REST_REQUEST' ) || ! REST_REQUEST || ! isset( $_SERVER['PHP_AUTH_PW'] ) ) {
			return $user_id;
		}
		if ( ! is_ssl() && 'local' !== wp_get_environment_type() ) {
			return $user_id;
		}
		$key    = sanitize_text_field( wp_unslash( $_SERVER['PHP_AUTH_PW'] ) );
		$stored = (string) get_option( self::OPTION_CONTENT_HASH, '' );
		$agent  = self::agent();
		if ( '' === $stored || empty( $agent['user_id'] ) || ! preg_match( '/^fck_[0-9a-f]{64}$/', $key ) || ! hash_equals( $stored, hash( 'sha256', $key ) ) ) {
			return $user_id;
		}
		self::$falco_request = true;
		return (int) $agent['user_id'];
	}

	/**
	 * What a request carrying the content key may do: read, create and
	 * edit posts, pages, media and categories. Any other route (users,
	 * settings, plugins, themes, batch) and any deletion is refused, and so
	 * is everything if the chosen user has become an administrator. WordPress
	 * then checks that user's capabilities, as for any other request.
	 */
	public static function limit_falco_request( $response, $handler, $request ) {
		if ( ! self::$falco_request || is_wp_error( $response ) ) {
			return $response;
		}
		if ( ! self::can_publish_for_falco( wp_get_current_user() ) ) {
			return new WP_Error( 'falco_user_not_allowed', __( 'Falco only works with a non-administrator user who can publish posts and pages.', 'askfalco' ), array( 'status' => 403 ) );
		}
		if ( ! in_array( $request->get_method(), array( 'GET', 'POST' ), true )
			|| ! preg_match( '#^/wp/v2/(posts|pages|media|categories)(/\d+)?$#', untrailingslashit( (string) $request->get_route() ) ) ) {
			return new WP_Error( 'falco_route_not_allowed', __( 'Falco can only read, create and edit posts, pages, media and categories.', 'askfalco' ), array( 'status' => 403 ) );
		}
		return $response;
	}

	/* ------------------------------------------------------------------ */
	/* State                                                               */
	/* ------------------------------------------------------------------ */

	public static function is_connected() {
		return (bool) get_option( self::OPTION_SITE_KEY, '' );
	}

	public static function agent() {
		$a = get_option( self::OPTION_AGENT, array() );
		return is_array( $a ) ? $a : array();
	}

	/** The Falco panel page for this site's agent, or the panel root. */
	public static function panel_url() {
		$a = self::agent();
		if ( ! empty( $a['panel_url'] ) && ! empty( $a['slug'] ) ) {
			return trailingslashit( $a['panel_url'] ) . rawurlencode( $a['slug'] );
		}
		return FALCO_PANEL_URL;
	}

	/* ------------------------------------------------------------------ */
	/* Step 1: the administrator presses "Connect to Falco"                */
	/* ------------------------------------------------------------------ */

	public static function handle_connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to connect this site.', 'askfalco' ) );
		}
		check_admin_referer( 'falco_connect' );

		if ( ! get_option( 'permalink_structure' ) ) {
			// With "Plain" permalinks /wp-json/... answers with the home page,
			// not the REST API: the connection would fail inside Falco with an
			// unclear error. Say it here, with the fix.
			self::redirect_with( 'plain-permalinks' );
		}
		if ( ! is_ssl() && 'local' !== wp_get_environment_type() ) {
			// The content key never travels over plain HTTP. Say it here instead
			// of failing later inside Falco.
			self::redirect_with( 'no-ssl' );
		}
		if ( self::is_connected() ) {
			// Already connected: a new Connect would replace the site key
			// without telling Falco. Disconnect first.
			self::redirect_with( 'already-connected' );
		}

		// The user Falco publishes as: chosen on the plugin page, among the
		// non-administrator users with the capabilities Falco needs (an Editor).
		$user_id = isset( $_POST['falco_user'] ) ? absint( wp_unslash( $_POST['falco_user'] ) ) : 0;
		$chosen  = $user_id ? get_userdata( $user_id ) : false;
		if ( ! $chosen || ! self::can_publish_for_falco( $chosen ) ) {
			self::redirect_with( 'bad-user' );
		}

		// The code itself is never stored, only its SHA-256 hash.
		$code = wp_generate_password( 40, false, false );
		set_transient( self::TRANSIENT_PENDING, array(
			'code_hash' => hash( 'sha256', $code ),
			'user_id'   => $user_id,
		), self::PENDING_TTL );

		$url = add_query_arg(
			array( 'site' => rawurlencode( home_url( '/' ) ), 'code' => $code ),
			FALCO_PANEL_URL . '/connect/wordpress'
		);
		// The panel lives on another host: allow that host only for this
		// redirect. If it were refused, wp_safe_redirect() would fall back to
		// the admin, never to an unknown site.
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_panel_host' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/** Adds the Falco panel host to the hosts wp_safe_redirect() accepts. */
	public static function allow_panel_host( $hosts ) {
		$host = wp_parse_url( FALCO_PANEL_URL, PHP_URL_HOST );
		if ( $host && ! in_array( $host, (array) $hosts, true ) ) {
			$hosts[] = $host;
		}
		return $hosts;
	}

	/* ------------------------------------------------------------------ */
	/* Step 2: Falco calls back                                            */
	/* ------------------------------------------------------------------ */

	public static function register_routes() {
		register_rest_route( 'falco/v1', '/handshake', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'rest_handshake' ),
			// Public on purpose: the caller is the Falco server, which has no
			// WordPress login. The guard is in the callback: it answers only
			// while an administrator's "Connect to Falco" is pending (15
			// minutes), only to the 40-character one-time code created then
			// (compared as a SHA-256 hash with hash_equals), and only once.
			// It returns no credential: the keys come from the caller.
			'permission_callback' => '__return_true',
			'args'                => array(
				'code'        => array( 'required' => true, 'type' => 'string', 'pattern' => '^[A-Za-z0-9]{40}$' ),
				'site_key'    => array( 'required' => true, 'type' => 'string', 'pattern' => '^fsk_[0-9a-f]{64}$' ),
				'content_key' => array( 'required' => true, 'type' => 'string', 'pattern' => '^fck_[0-9a-f]{64}$' ),
				// No sanitize_callback: WordPress then validates the type itself
				// (rest_parse_request_arg, an array gets a 400) and the callback
				// sanitizes each value where it is stored.
				'agent_slug'  => array( 'required' => false, 'type' => 'string' ),
				'agent_name'  => array( 'required' => false, 'type' => 'string' ),
				'panel_url'   => array( 'required' => false, 'type' => 'string', 'format' => 'uri' ),
			),
		) );
		register_rest_route( 'falco/v1', '/ping', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'rest_ping' ),
			'permission_callback' => array( __CLASS__, 'rest_site_key_ok' ),
		) );
	}

	public static function rest_handshake( WP_REST_Request $req ) {
		if ( ! is_ssl() && 'local' !== wp_get_environment_type() ) {
			return new WP_Error( 'falco_no_ssl', __( 'Falco only connects over HTTPS.', 'askfalco' ), array( 'status' => 403 ) );
		}
		$pending = get_transient( self::TRANSIENT_PENDING );
		if ( ! is_array( $pending ) || empty( $pending['code_hash'] ) ) {
			return new WP_Error( 'falco_no_pending', __( 'No connection in progress. Press "Connect to Falco" in the site admin.', 'askfalco' ), array( 'status' => 410 ) );
		}
		$code = (string) $req->get_param( 'code' );
		if ( ! hash_equals( $pending['code_hash'], hash( 'sha256', $code ) ) ) {
			return new WP_Error( 'falco_bad_code', __( 'Connection code not valid.', 'askfalco' ), array( 'status' => 403 ) );
		}
		// One shot: the right code burns the pending connection before
		// anything else, so a second request with the same code finds nothing.
		if ( ! delete_transient( self::TRANSIENT_PENDING ) ) {
			return new WP_Error( 'falco_no_pending', __( 'No connection in progress. Press "Connect to Falco" in the site admin.', 'askfalco' ), array( 'status' => 410 ) );
		}
		// The user may have been promoted to administrator (or lost a needed
		// capability) since Connect was pressed: then nothing is connected.
		$user = get_userdata( (int) $pending['user_id'] );
		if ( ! self::can_publish_for_falco( $user ) ) {
			return new WP_Error( 'falco_user_not_allowed', __( 'The chosen user is now an administrator or can no longer publish. Choose an Editor in the site admin and connect again.', 'askfalco' ), array( 'status' => 403 ) );
		}

		// The panel link may only point to the Falco panel host.
		$panel      = (string) $req->get_param( 'panel_url' );
		$panel_host = wp_parse_url( FALCO_PANEL_URL, PHP_URL_HOST );
		if ( ! $panel || 0 !== strpos( $panel, 'https://' ) || wp_parse_url( $panel, PHP_URL_HOST ) !== $panel_host ) {
			$panel = FALCO_PANEL_URL;
		}
		update_option( self::OPTION_SITE_KEY, (string) $req->get_param( 'site_key' ), false );
		update_option( self::OPTION_CONTENT_HASH, hash( 'sha256', (string) $req->get_param( 'content_key' ) ), false );
		update_option( self::OPTION_AGENT, array(
			'slug'         => sanitize_title( (string) $req->get_param( 'agent_slug' ) ),
			'name'         => sanitize_text_field( (string) $req->get_param( 'agent_name' ) ),
			'panel_url'    => esc_url_raw( $panel ),
			'connected_at' => time(),
			'user_id'      => (int) $pending['user_id'],
		), false );
		delete_transient( self::TRANSIENT_STATUS );

		return rest_ensure_response( array(
			'ok'             => true,
			'site_url'       => site_url( '/' ),   // where /wp-json lives
			'home_url'       => home_url( '/' ),
			'site_name'      => get_bloginfo( 'name' ),
			'language'       => get_locale(),
			'timezone'       => wp_timezone_string(),
			'username'       => $user->user_login,
			'auth'           => 'content_key',
			'plugin_version' => FALCO_VERSION,
			'wp_version'     => get_bloginfo( 'version' ),
		) );
	}

	public static function rest_site_key_ok( WP_REST_Request $req ) {
		$stored = (string) get_option( self::OPTION_SITE_KEY, '' );
		$given  = (string) $req->get_header( 'X-Falco-Site-Key' );
		return $stored && $given && hash_equals( $stored, $given );
	}

	public static function rest_ping() {
		return rest_ensure_response( array(
			'ok'             => true,
			'plugin_version' => FALCO_VERSION,
			'wp_version'     => get_bloginfo( 'version' ),
			'llms'           => (bool) get_option( 'falco_llms_enabled', '1' ),
		) );
	}

	/* ------------------------------------------------------------------ */
	/* Step 3: status for the dashboard widget                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Cached 10 minutes; a failure is cached 2 minutes, so an unreachable
	 * Falco does not slow every admin page. null when not connected.
	 */
	public static function status( $force = false ) {
		if ( ! self::is_connected() ) {
			return null;
		}
		if ( ! $force ) {
			$cached = get_transient( self::TRANSIENT_STATUS );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$res = wp_remote_get( FALCO_API_URL . '/wp/status', array(
			'timeout' => 5,
			'headers' => array(
				'X-Falco-Site-Key' => get_option( self::OPTION_SITE_KEY, '' ),
				'Accept'           => 'application/json',
				'User-Agent'       => 'Falco-WordPress/' . FALCO_VERSION . '; ' . home_url( '/' ),
			),
		) );
		if ( is_wp_error( $res ) ) {
			return self::status_failed( 'unreachable' );
		}
		$code = wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 401 === $code ) {
			return self::status_failed( 'unauthorized' );
		}
		if ( 200 !== $code || ! is_array( $body ) ) {
			return self::status_failed( 'http_' . $code );
		}
		set_transient( self::TRANSIENT_STATUS, $body, self::STATUS_TTL );
		return $body;
	}

	private static function status_failed( $error ) {
		$failed = array( 'ok' => false, 'error' => $error );
		set_transient( self::TRANSIENT_STATUS, $failed, self::STATUS_RETRY_TTL );
		return $failed;
	}

	/* ------------------------------------------------------------------ */
	/* Disconnect                                                          */
	/* ------------------------------------------------------------------ */

	public static function handle_disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to disconnect this site.', 'askfalco' ) );
		}
		check_admin_referer( 'falco_disconnect' );
		self::disconnect( true );
		self::redirect_with( 'disconnected' );
	}

	/**
	 * Forget the connection on this site: from here on the content key opens
	 * nothing. Only then tell Falco (best effort).
	 */
	public static function disconnect( $notify = true ) {
		$key = self::forget();
		if ( $notify && $key ) {
			self::notify_disconnected( array( $key ) );
		}
	}

	/**
	 * Before 02/12/2026 the plugin, downloaded from askfalco.com, connected with
	 * an Application Password. That password is deleted and the site must be
	 * connected again.
	 */
	public static function drop_old_connection() {
		$a = self::agent();
		if ( empty( $a['password_uuid'] ) || empty( $a['user_id'] ) ) {
			return;
		}
		if ( class_exists( 'WP_Application_Passwords' ) ) {
			WP_Application_Passwords::delete_application_password( (int) $a['user_id'], (string) $a['password_uuid'] );
		}
		self::disconnect( true );
	}

	/** Deletes the local connection. Returns the site key it had, or ''. */
	public static function forget() {
		$key = (string) get_option( self::OPTION_SITE_KEY, '' );
		delete_option( self::OPTION_CONTENT_HASH );
		delete_option( self::OPTION_SITE_KEY );
		delete_option( self::OPTION_AGENT );
		delete_transient( self::TRANSIENT_PENDING );
		delete_transient( self::TRANSIENT_STATUS );
		return $key;
	}

	/** Tells Falco which sites are gone: best effort, about ten seconds in all. */
	public static function notify_disconnected( $keys ) {
		$stop = time() + 10;
		foreach ( $keys as $key ) {
			if ( time() >= $stop ) {
				return;
			}
			wp_remote_request( FALCO_API_URL . '/wp/connection', array(
				'method'  => 'DELETE',
				'timeout' => 4,
				'headers' => array( 'X-Falco-Site-Key' => $key ),
			) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * What Falco does on the site, as WordPress capabilities: publishes posts
	 * and the two llms pages, edits posts and pages it did not create (the
	 * site banner, repairs), uploads cover images, creates the "Blog"
	 * category. The Editor role has all of them.
	 */
	const NEEDED_CAPS = array( 'publish_posts', 'edit_others_posts', 'publish_pages', 'edit_others_pages', 'upload_files', 'manage_categories' );

	/**
	 * Administrative capabilities: plugins, themes, users, settings, core,
	 * import/export, the network. A user holding any of them is never used by
	 * Falco, so the service can manage content and nothing else.
	 */
	const ADMIN_CAPS = array(
		'manage_options', 'activate_plugins', 'install_plugins', 'update_plugins', 'delete_plugins', 'edit_plugins',
		'switch_themes', 'install_themes', 'update_themes', 'delete_themes', 'edit_themes', 'edit_theme_options',
		'create_users', 'edit_users', 'delete_users', 'promote_users', 'remove_users', 'list_users',
		'update_core', 'import', 'export', 'edit_files', 'unfiltered_upload',
		'install_languages', 'update_languages', 'resume_plugins', 'resume_themes',
		'manage_network', 'manage_sites', 'manage_network_users', 'manage_network_plugins', 'manage_network_themes', 'manage_network_options',
		'upgrade_network', 'setup_network', 'create_sites', 'delete_sites', 'delete_site',
	);

	public static function has_admin_caps( $user ) {
		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}
		if ( is_super_admin( $user->ID ) ) {
			return true;
		}
		foreach ( self::ADMIN_CAPS as $cap ) {
			if ( user_can( $user, $cap ) ) {
				return true;
			}
		}
		return false;
	}

	/** A non-administrator member of this site with every capability Falco needs. */
	public static function can_publish_for_falco( $user ) {
		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}
		if ( is_multisite() && ! is_user_member_of_blog( $user->ID ) ) {
			return false;
		}
		if ( self::has_admin_caps( $user ) ) {
			return false;
		}
		foreach ( self::NEEDED_CAPS as $cap ) {
			if ( ! user_can( $user, $cap ) ) {
				return false;
			}
		}
		return true;
	}

	/** Users of this site who can publish for Falco: never administrators. */
	public static function eligible_users() {
		// Only roles that carry every needed capability and no administrative
		// one (the Editor, or a custom role like it): administrators and
		// subscribers never enter the query.
		$roles = array();
		foreach ( wp_roles()->roles as $slug => $role ) {
			$caps = isset( $role['capabilities'] ) ? (array) $role['capabilities'] : array();
			$ok   = true;
			foreach ( self::NEEDED_CAPS as $cap ) {
				if ( empty( $caps[ $cap ] ) ) {
					$ok = false;
					break;
				}
			}
			foreach ( self::ADMIN_CAPS as $cap ) {
				if ( ! empty( $caps[ $cap ] ) ) {
					$ok = false;
					break;
				}
			}
			if ( $ok ) {
				$roles[] = $slug;
			}
		}
		$users = $roles ? get_users( array(
			'role__in' => $roles,
			'orderby'  => 'display_name',
			'number'   => 200,
		) ) : array();
		// Each user is checked again: a second role or a single capability
		// can make an Editor an administrator.
		return array_values( array_filter( $users, array( __CLASS__, 'can_publish_for_falco' ) ) );
	}

	/** The user's role as WordPress shows it (translated), for the list. */
	public static function role_label( $user ) {
		$names = wp_roles()->get_names();
		$role  = $user->roles ? reset( $user->roles ) : '';
		return ( $role && isset( $names[ $role ] ) ) ? translate_user_role( $names[ $role ] ) : '';
	}

	/** The connected user, if Falco can no longer use it (promoted, removed, capabilities lost). */
	public static function connected_user_problem() {
		$a = self::agent();
		if ( ! self::is_connected() || empty( $a['user_id'] ) ) {
			return false;
		}
		return ! self::can_publish_for_falco( get_userdata( (int) $a['user_id'] ) );
	}

	private static function redirect_with( $status ) {
		wp_safe_redirect( add_query_arg( 'falco', rawurlencode( $status ), admin_url( 'admin.php?page=falco' ) ) );
		exit;
	}
}
