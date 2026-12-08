<?php
/**
 * Settings, options blob, per-site key generation, and the admin surface (§3, §10).
 *
 * The options blob (`frontpagely_settings`) holds: the hashed inbound adapter key, the
 * outbound restricted metrics key, the tracked entity id, per-feature toggles
 * (all default OFF), and endpoint bases. The plaintext adapter key is shown ONCE
 * at generation and never stored in the clear.
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FRONTPAGELY_Settings {

	const MENU_SLUG     = 'frontpagely';
	const SETTINGS_SLUG = 'frontpagely-settings';

	/** Separate, non-autoloaded option: when Frontpagely last called this site with the site key. */
	const LAST_SEEN_OPT = 'frontpagely_last_seen';

	/** Where a pasted key or entity id comes from. */
	const CONNECTIONS_PATH = '/app?view=connections';

	/** @var string[] Hook suffixes of our admin pages (for asset loading). */
	private static $page_hooks = array();

	/**
	 * Default options blob — everything the admin has not opted into is OFF (§10).
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'site_key_hash'    => '',   // wp_hash_password() of the inbound adapter key.
			'site_key_last4'   => '',
			'site_key_set_at'  => 0,
			'entity_id'        => '',   // Frontpagely tracked entity public id (ent_…).
			'metrics_key'      => '',   // plugin key (frontpagely_live_pk_…) — outbound, cannot be hashed.
			'connected_name'   => '',   // Business name from the one-click connect.
			'connected_at'     => 0,
			'connected_user_id'=> 0,
			'metrics_api_base' => 'https://api.frontpagely.com',
			'app_base'         => 'https://frontpagely.com',
			'default_post_type'=> 'post',
			'default_category' => 0,
			'default_author'   => 0,    // 0 = the admin who connected the site.
			'indexnow_key'     => '',
			'features'         => array(
				'llms_txt'  => false,
				'llms_full' => false,
				'sitemap'   => false,
				'redirects' => false,
				'meta'      => false,
				'schema'    => false,
			),
			'apply_enabled'    => false,
			'apply_kinds'      => array(
				'meta'      => false,
				'canonical' => false,
				'schema'    => false,
				'redirect'  => false,
				'alt'       => false,
				'llms'      => false,
				'sitemap'   => false,
				'robots'    => false,
			),
			'llms_entries'     => array(),
			'sitemap_urls'     => array(),
			'robots_sitemap_ref' => false,
			'robots_unblock_paths' => array(),
			'site_schema_jsonld' => '',
			'site_schema_type' => '',
			'site_revision_id' => '',
			'uninstall_purge'  => false,
		);
	}

	/**
	 * Register admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_frontpagely_save_settings', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_frontpagely_generate_key', array( __CLASS__, 'handle_generate_key' ) );
		add_action( 'admin_post_frontpagely_test_connection', array( __CLASS__, 'handle_test_connection' ) );
		add_action( 'admin_post_frontpagely_revert_apply', array( __CLASS__, 'handle_revert_apply' ) );
		add_action( 'admin_post_frontpagely_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Load the bundled admin CSS/JS on our pages and the Dashboard (widget) only.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'index.php' !== $hook && ! in_array( $hook, self::$page_hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'frontpagely-admin', FRONTPAGELY_PLUGIN_URL . 'assets/admin.css', array(), FRONTPAGELY_VERSION );
		if ( 'index.php' === $hook ) {
			return; // The widget needs styles only.
		}
		wp_enqueue_script( 'frontpagely-admin', FRONTPAGELY_PLUGIN_URL . 'assets/admin.js', array(), FRONTPAGELY_VERSION, true );
		wp_localize_script(
			'frontpagely-admin',
			'frontpagelyAdmin',
			array(
				'copied'     => __( 'Copied', 'frontpagely' ),
				'copyFailed' => __( 'Selected — press Ctrl+C (Cmd+C on a Mac) to copy', 'frontpagely' ),
			)
		);
	}

	/**
	 * Record that Frontpagely just called this site with a valid site key.
	 * Throttled to one write a minute so busy publishing never hammers options.
	 */
	public static function mark_seen() {
		$last = (int) get_option( self::LAST_SEEN_OPT, 0 );
		if ( time() - $last < MINUTE_IN_SECONDS ) {
			return;
		}
		update_option( self::LAST_SEEN_OPT, time(), false );
	}

	/**
	 * @return int Unix time of Frontpagely's last authenticated call (0 = never).
	 */
	public static function last_seen() {
		$seen   = (int) get_option( self::LAST_SEEN_OPT, 0 );
		$key_at = (int) self::get( 'site_key_set_at', 0 );
		// A call made with an older (now replaced) key does not count.
		return ( $seen > 0 && $seen >= $key_at ) ? $seen : 0;
	}

	/**
	 * Frontpagely app URL for a path (Connections page by default).
	 *
	 * @param string $path App path + query.
	 * @return string
	 */
	public static function app_url( $path = self::CONNECTIONS_PATH ) {
		return untrailingslashit( (string) self::get( 'app_base', 'https://frontpagely.com' ) ) . $path;
	}

	/**
	 * "5 minutes ago" for a unix time.
	 *
	 * @param int $ts Unix time.
	 * @return string
	 */
	public static function ago( $ts ) {
		$ts = (int) $ts;
		if ( $ts <= 0 ) {
			return '';
		}
		if ( time() - $ts < MINUTE_IN_SECONDS ) {
			return __( 'just now', 'frontpagely' );
		}
		/* translators: %s: human-readable time difference, e.g. "5 mins". */
		return sprintf( __( '%s ago', 'frontpagely' ), human_time_diff( $ts, time() ) );
	}

	// ---------------------------------------------------------------- options

	/**
	 * Full options blob, merged over defaults so missing keys are always present.
	 *
	 * @return array
	 */
	public static function all() {
		$opt = get_option( FRONTPAGELY_OPT );
		if ( ! is_array( $opt ) ) {
			$opt = array();
		}
		$merged             = array_merge( self::defaults(), $opt );
		$merged['features'] = array_merge( self::defaults()['features'], is_array( $opt['features'] ?? null ) ? $opt['features'] : array() );
		$merged['apply_kinds'] = array_merge( self::defaults()['apply_kinds'], is_array( $opt['apply_kinds'] ?? null ) ? $opt['apply_kinds'] : array() );
		return $merged;
	}

	/**
	 * @param string $key
	 * @param mixed  $default
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Merge a patch into the options blob.
	 *
	 * @param array $patch
	 */
	public static function update( array $patch ) {
		$all = self::all();
		if ( isset( $patch['features'] ) && is_array( $patch['features'] ) ) {
			$patch['features'] = array_merge( $all['features'], $patch['features'] );
		}
		update_option( FRONTPAGELY_OPT, array_merge( $all, $patch ) );
	}

	/**
	 * @param string $name
	 * @return bool
	 */
	public static function feature_enabled( $name ) {
		$features = self::get( 'features', array() );
		return ! empty( $features[ $name ] );
	}

	/**
	 * @return bool True once a per-site adapter key has been generated.
	 */
	public static function is_connected() {
		return '' !== (string) self::get( 'site_key_hash', '' );
	}

	// --------------------------------------------------------------- key mgmt

	/**
	 * Generate a fresh per-site adapter key, store only its hash + last4, and
	 * return the plaintext ONCE (§3). Regenerating invalidates the old key.
	 *
	 * @return string Plaintext key (base64url, 43 chars from 32 bytes).
	 */
	public static function generate_site_key() {
		$raw = self::base64url( random_bytes( 32 ) );
		self::set_site_key( $raw );

		FRONTPAGELY_Logger::log( 'connection.key_generated', array( 'object_type' => 'connection', 'actor' => 'operator' ) );

		return $raw;
	}

	/**
	 * Store a site key as hash + last4 (the plaintext is never kept).
	 *
	 * @param string $raw Plaintext key.
	 */
	public static function set_site_key( $raw ) {
		self::update(
			array(
				'site_key_hash'   => wp_hash_password( (string) $raw ),
				'site_key_last4'  => substr( (string) $raw, -4 ),
				'site_key_set_at' => time(),
			)
		);
	}

	/**
	 * Constant-time verification of a presented adapter key against the stored hash.
	 *
	 * @param string $presented
	 * @return bool
	 */
	public static function verify_site_key( $presented ) {
		$hash = (string) self::get( 'site_key_hash', '' );
		if ( '' === $hash || '' === (string) $presented ) {
			return false;
		}
		// wp_check_password() hashes then hash_equals() — constant-time (§3).
		return wp_check_password( $presented, $hash );
	}

	/**
	 * URL-safe base64 without padding.
	 *
	 * @param string $bytes
	 * @return string
	 */
	private static function base64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' );
	}

	/**
	 * This site's origin URL (what the admin pastes into Frontpagely as external_id).
	 *
	 * @return string
	 */
	public static function site_origin() {
		return untrailingslashit( home_url() );
	}

	// ----------------------------------------------------------------- admin

	public static function menu() {
		self::$page_hooks[] = add_menu_page(
			__( 'Frontpagely', 'frontpagely' ),
			__( 'Frontpagely', 'frontpagely' ),
			'manage_options',
			self::MENU_SLUG,
			array( 'FRONTPAGELY_Metrics', 'render_page' ),
			'dashicons-visibility',
			58
		);

		self::$page_hooks[] = (string) add_submenu_page(
			self::MENU_SLUG,
			__( 'Frontpagely — SeenRate', 'frontpagely' ),
			__( 'SeenRate', 'frontpagely' ),
			'manage_options',
			self::MENU_SLUG,
			array( 'FRONTPAGELY_Metrics', 'render_page' )
		);

		self::$page_hooks[] = (string) add_submenu_page(
			self::MENU_SLUG,
			__( 'Frontpagely — Connect & settings', 'frontpagely' ),
			__( 'Connect & settings', 'frontpagely' ),
			'manage_options',
			self::SETTINGS_SLUG,
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Render the settings screen (markup in admin/settings-page.php).
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'frontpagely' ) );
		}

		$opt         = self::all();
		$seo_plugin  = FRONTPAGELY_SEO::detect_seo_plugin();
		$site_origin = self::site_origin();
		// A freshly-generated key is passed once via a short-lived transient.
		$fresh_key = get_transient( 'frontpagely_fresh_key_' . get_current_user_id() );
		if ( false !== $fresh_key ) {
			delete_transient( 'frontpagely_fresh_key_' . get_current_user_id() );
		}

		$test = get_transient( 'frontpagely_test_result_' . get_current_user_id() );
		if ( false !== $test ) {
			delete_transient( 'frontpagely_test_result_' . get_current_user_id() );
		}
		// Back from the one-click connect: run both checks so the admin sees them
		// green (or why not) without another click. Read-only display flag.
		$frontpagely_notice = isset( $_GET['frontpagely_notice'] ) ? sanitize_key( wp_unslash( $_GET['frontpagely_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag; the checks change nothing.
		if ( false === $test && 'connected' === $frontpagely_notice && '' !== (string) $opt['connected_name'] ) {
			delete_transient( FRONTPAGELY_Metrics::CACHE_KEY );
			$test = self::test_connection();
		}
		$last_seen      = self::last_seen();
		$metrics_status = FRONTPAGELY_Metrics::last_status();

		require FRONTPAGELY_PLUGIN_DIR . 'admin/settings-page.php';
	}

	// ------------------------------------------------------------- post handlers

	/**
	 * Save toggles, endpoint bases, metrics key, post-type/category defaults.
	 */
	public static function handle_save() {
		self::require_manage_options();
		check_admin_referer( 'frontpagely_save_settings' );

		// The settings screen posts two independent forms: the connection card
		// (step 2) and the site-features form. Each only patches its own fields so
		// saving one never resets the other. No section = the legacy all-in-one post.
		$section = isset( $_POST['frontpagely_section'] ) ? sanitize_key( wp_unslash( $_POST['frontpagely_section'] ) ) : 'all';
		$patch   = array();

		if ( 'connection' === $section || 'all' === $section ) {
			$patch['entity_id']        = self::sanitize_entity_id( sanitize_text_field( wp_unslash( $_POST['entity_id'] ?? '' ) ) );
			if ( $patch['entity_id'] !== (string) self::get( 'entity_id', '' ) ) {
				$patch['connected_name'] = '';
			}
			$patch['metrics_api_base'] = esc_url_raw( wp_unslash( $_POST['metrics_api_base'] ?? '' ) ) ?: self::defaults()['metrics_api_base'];
			$patch['app_base']         = esc_url_raw( wp_unslash( $_POST['app_base'] ?? '' ) ) ?: self::defaults()['app_base'];

			// The metrics key is write-only from the UI: only overwrite if a new,
			// non-masked value was submitted.
			$submitted_key = sanitize_text_field( wp_unslash( $_POST['metrics_key'] ?? '' ) );
			if ( '' !== $submitted_key && ! self::is_masked( $submitted_key ) ) {
				$patch['metrics_key'] = $submitted_key;
			}
		}

		$features = null;
		if ( 'site' === $section || 'all' === $section ) {
			$features = array(
				'llms_txt'  => ! empty( $_POST['feature_llms_txt'] ),
				'llms_full' => ! empty( $_POST['feature_llms_full'] ),
				'sitemap'   => ! empty( $_POST['feature_sitemap'] ),
				'redirects' => ! empty( $_POST['feature_redirects'] ),
				'meta'      => ! empty( $_POST['feature_meta'] ),
				'schema'    => ! empty( $_POST['feature_schema'] ),
			);
			$apply_kinds = array();
			foreach ( array_keys( self::defaults()['apply_kinds'] ) as $kind ) {
				$apply_kinds[ $kind ] = ! empty( $_POST[ 'apply_kind_' . $kind ] );
			}
			$patch['features']          = $features;
			$patch['apply_enabled']     = ! empty( $_POST['apply_enabled'] );
			$patch['apply_kinds']       = $apply_kinds;
			$patch['default_post_type'] = sanitize_key( wp_unslash( $_POST['default_post_type'] ?? 'post' ) );
			$patch['default_category']  = absint( wp_unslash( $_POST['default_category'] ?? 0 ) );
			$patch['default_author']    = self::sanitize_author_id( absint( wp_unslash( $_POST['default_author'] ?? 0 ) ) );
			$patch['indexnow_key']      = sanitize_text_field( wp_unslash( $_POST['indexnow_key'] ?? '' ) );
			$patch['uninstall_purge']   = ! empty( $_POST['uninstall_purge'] );
		}

		self::update( $patch );

		if ( null !== $features ) {
			// Feature toggles can change llms.txt / IndexNow key routes — refresh rewrites.
			FRONTPAGELY_SEO::register_rewrites();
			flush_rewrite_rules();
		}

		FRONTPAGELY_Logger::log( 'settings.save', array( 'object_type' => 'settings', 'actor' => 'operator', 'detail' => array( 'section' => $section, 'features' => $features ) ) );

		if ( 'connection' === $section ) {
			// New key or entity: drop cached numbers and check the pair right away
			// so the admin sees "working" (or why not) without another click.
			delete_transient( FRONTPAGELY_Metrics::CACHE_KEY );
			set_transient( 'frontpagely_test_result_' . get_current_user_id(), self::test_connection(), 120 );
			self::redirect_back( 'connection_saved', 'fp-connect' );
		}

		self::redirect_back( 'saved', 'site' === $section ? 'fp-features' : '' );
	}

	/**
	 * Generate a new adapter key and stash the plaintext for one render.
	 */
	public static function handle_generate_key() {
		self::guard( 'frontpagely_generate_key' );
		$raw = self::generate_site_key();
		set_transient( 'frontpagely_fresh_key_' . get_current_user_id(), $raw, 120 );
		self::redirect_back( 'key', 'fp-connect' );
	}

	/**
	 * Round-trip the adapter route (expect 401 unauth) + a metrics fetch (§10).
	 */
	public static function handle_test_connection() {
		self::guard( 'frontpagely_test_connection' );

		$result = self::test_connection();
		set_transient( 'frontpagely_test_result_' . get_current_user_id(), $result, 120 );
		self::redirect_back( 'tested', 'fp-connect' );
	}

	/**
	 * Revert an applied remediation from the local, nonce-protected activity UI.
	 */
	public static function handle_revert_apply() {
		self::require_manage_options();
		check_admin_referer( 'frontpagely_revert_apply' );
		$token = sanitize_text_field( wp_unslash( $_POST['revert_token'] ?? '' ) );
		$result = FRONTPAGELY_Remediation::revert_token( $token, true, 'operator' );
		self::redirect_back( ! empty( $result['ok'] ) ? 'reverted' : 'revert_failed', 'fp-changes' );
	}

	/**
	 * Disconnect (1.3.1): tell Frontpagely to drop this site and revoke the
	 * plugin key, then forget both keys and the business here. Frontpagely can
	 * no longer publish or apply anything on this site, and the SeenRate panel
	 * goes back to its "connect first" state. Reverting earlier changes still
	 * works: the apply log and its rollback records stay.
	 */
	public static function handle_disconnect() {
		self::guard( 'frontpagely_disconnect' );
		$had_connection = self::is_connected() || '' !== (string) self::get( 'metrics_key', '' );
		$told = FRONTPAGELY_Connect::notify_disconnect();
		self::clear_connection();
		FRONTPAGELY_Logger::log(
			'connection.disconnected',
			array(
				'object_type' => 'connection',
				'actor'       => 'operator',
				'detail'      => array(
					'frontpagely_notified' => $told,
					'had_connection'       => $had_connection,
				),
			)
		);
		self::redirect_back( $told ? 'disconnected' : 'disconnected_local', 'fp-connect' );
	}

	/**
	 * Forget the site key, the plugin key, the business and every cached
	 * reading. Feature switches, apply permissions and the change log are kept.
	 */
	public static function clear_connection() {
		self::update(
			array(
				'site_key_hash'     => '',
				'site_key_last4'    => '',
				'site_key_set_at'   => 0,
				'entity_id'         => '',
				'metrics_key'       => '',
				'connected_name'    => '',
				'connected_at'      => 0,
				'connected_user_id' => 0,
			)
		);
		delete_option( self::LAST_SEEN_OPT );
		delete_transient( FRONTPAGELY_Metrics::CACHE_KEY );
		delete_transient( 'frontpagely_metrics_status' );
	}

	/**
	 * (a) self-request /site-config unauthenticated expecting 401 — proves the
	 *     route is registered, unblocked, and redirect-free; (b) metrics fetch.
	 *
	 * @return array{adapter:array,metrics:array}
	 */
	public static function test_connection() {
		$adapter = array(
			'ok'     => false,
			'status' => 0,
			'detail' => '',
		);

		$url = rest_url( FRONTPAGELY_REST_NS . '/site-config' );
		$res = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $res ) ) {
			$adapter['detail'] = $res->get_error_message();
		} else {
			$code              = (int) wp_remote_retrieve_response_code( $res );
			$adapter['status'] = $code;
			// A clean 401 is success: the route exists and rejects unauth traffic.
			$adapter['ok']     = ( 401 === $code );
			$adapter['detail'] = ( 401 === $code )
				? __( 'Frontpagely’s address on this site is open and locked: it answers only when the site key is presented.', 'frontpagely' )
				: sprintf(
					/* translators: %d: HTTP status code. */
					__( 'Something on this site answered with code %d instead of letting the request through. A security plugin, firewall or redirect is usually the cause: allow requests to /wp-json/frontpagely/v1/.', 'frontpagely' ),
					$code
				);
		}
		if ( ! $adapter['ok'] && is_wp_error( $res ) ) {
			$adapter['detail'] = sprintf(
				/* translators: %s: error message from the HTTP request. */
				__( 'This site could not reach its own Frontpagely address (%s). Some hosts block a site from calling itself; if Frontpagely itself shows the connection as active, you can ignore this.', 'frontpagely' ),
				$res->get_error_message()
			);
		}

		$metrics = FRONTPAGELY_Metrics::test_fetch();

		return array(
			'adapter' => $adapter,
			'metrics' => $metrics,
		);
	}

	// ----------------------------------------------------------------- helpers

	/**
	 * Capability + nonce guard shared by every admin-post handler.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		self::require_manage_options();
		check_admin_referer( $action );
	}

	/**
	 * Capability half of the guard. Handlers that read $_POST call this and then
	 * check_admin_referer() inline so the nonce check sits next to the input read.
	 */
	private static function require_manage_options() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'frontpagely' ), 403 );
		}
	}

	/**
	 * @param string $status Notice code.
	 * @param string $anchor Optional in-page anchor to land on.
	 */
	private static function redirect_back( $status, $anchor = '' ) {
		$url = add_query_arg(
			array(
				'page'       => self::SETTINGS_SLUG,
				'frontpagely_notice'  => $status,
			),
			admin_url( 'admin.php' )
		);
		if ( '' !== $anchor ) {
			$url .= '#' . $anchor;
		}
		wp_safe_redirect( $url );
		exit;
	}

	public static function maybe_notice() {
		// Display-only status flag set by our own nonce-checked redirect_back(); no state changes here.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$notice = isset( $_GET['frontpagely_notice'] ) ? sanitize_key( wp_unslash( $_GET['frontpagely_notice'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( '' === $notice || self::SETTINGS_SLUG !== $page ) {
			return;
		}
		$map    = array(
			'saved'  => __( 'Settings saved.', 'frontpagely' ),
			'key'    => __( 'New site key made. Copy it from step 1 now; it is shown only once.', 'frontpagely' ),
			'tested' => __( 'Connection checked. The results are in the Connect card.', 'frontpagely' ),
			'connection_saved' => __( 'Saved and checked. The results are in the Connect card.', 'frontpagely' ),
			'connected' => __( 'Connected to Frontpagely. Both checks are in the Connect card.', 'frontpagely' ),
			'reverted' => __( 'The fix was reverted.', 'frontpagely' ),
			'disconnected' => __( 'Disconnected. Frontpagely no longer has access to this site. Press Connect to Frontpagely whenever you want it back.', 'frontpagely' ),
			'disconnected_local' => __( 'Disconnected on this site. Frontpagely could not be reached to tell it; if Connections there still lists this site, press Disconnect on it.', 'frontpagely' ),
			'revert_failed' => __( 'The fix could not be reverted because the target changed or the rollback record is unavailable.', 'frontpagely' ),
		);
		if ( isset( $map[ $notice ] ) ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $map[ $notice ] ) );
		}
	}

	/**
	 * A masked metrics key (what we render back) so a re-save without editing
	 * doesn't clobber the stored value.
	 *
	 * @param string $value
	 * @return bool
	 */
	private static function is_masked( $value ) {
		return false !== strpos( $value, '••' ) || false !== strpos( $value, '•' );
	}

	/**
	 * @param string $value
	 * @return string
	 */
	public static function mask_key( $value ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return '';
		}
		return str_repeat( '•', 6 ) . substr( $value, -4 );
	}

	/**
	 * Entity ids are `ent_…` public ids; keep it conservative.
	 *
	 * @param string $value
	 * @return string
	 */
	/**
	 * Default author (1.4.4): keep only a user who exists and may publish posts;
	 * anything else is 0 (the connecting admin).
	 *
	 * @param int $user_id
	 * @return int
	 */
	public static function sanitize_author_id( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$user = get_userdata( $user_id );
		return ( $user && user_can( $user, 'publish_posts' ) ) ? $user_id : 0;
	}

	private static function sanitize_entity_id( $value ) {
		$value = trim( (string) $value );
		return preg_replace( '/[^A-Za-z0-9_\-]/', '', $value );
	}
}
