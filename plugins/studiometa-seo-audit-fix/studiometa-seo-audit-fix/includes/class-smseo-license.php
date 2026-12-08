<?php
/**
 * License activation, quota and plan state.
 *
 * The caching strategy is copied from the voice plugin because it is the part
 * that took real production traffic to get right:
 *
 *  - The quota answer is cached in a transient keyed by a hash of the
 *    CREDENTIALS, so swapping a license cannot serve the previous one's quota.
 *  - An admin page render never blocks on the network. It reads the cache; if
 *    the cache is cold it asks WP-Cron to warm it and renders
 *    a skeleton. A plugin that makes wp-admin wait on a remote host is a
 *    plugin the customer eventually deactivates.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_License {

	const QUOTA_CACHE_PREFIX = 'smseo_quota_';
	const QUOTA_CACHE_TTL    = 300;
	const WARMING_FLAG       = 'smseo_quota_warming';
	/** One-off WP-Cron event that refreshes the cached plan and usage. */
	const HOOK_WARM          = 'smseo_warm_quota';
	/** One-time secret the service reads back to confirm who is asking. */
	const PROOF_TRANSIENT    = 'smseo_site_proof';

	/** @var SMSEO_Api_Client */
	private $api;

	public function __construct( SMSEO_Api_Client $api ) {
		$this->api = $api;
	}

	public static function is_connected() {
		return get_option( 'smseo_license_key', '' ) && get_option( 'smseo_internal_token', '' );
	}

	public static function cache_key() {
		return self::QUOTA_CACHE_PREFIX . md5(
			get_option( 'smseo_license_key', '' ) . '|' . get_option( 'smseo_internal_token', '' )
		);
	}

	public static function clear_caches() {
		delete_transient( self::cache_key() );
		delete_transient( self::WARMING_FLAG );
	}

	/**
	 * Start the Free plan: no expiry, nothing locked afterwards.
	 *
	 * The only call that runs without a credential. One site has one license,
	 * so a reinstall gets the same one back. The service first reads a one-time
	 * secret from this site (serve_site_proof), so that nobody who merely knows
	 * the address and email can ask for it.
	 */
	public function start_free() {
		$proof = wp_generate_password( 48, false );
		set_transient( self::PROOF_TRANSIENT, $proof, 5 * MINUTE_IN_SECONDS );

		$result = $this->api->post(
			// The service's address for creating a license; the plan asked for is Free.
			'/plugin/license/trial-activate',
			array(
				'site_url'       => home_url(),
				'admin_email'    => get_option( 'admin_email' ),
				'wp_version'     => get_bloginfo( 'version' ),
				'plugin_version' => SMSEO_VERSION,
				'locale'         => SMSEO_I18n::primary_locale(),
				'plan'           => 'free',
				'site_proof'     => $proof,
			),
			// Longer than a plain call: the service calls this site back.
			array( 'auth' => false, 'timeout' => 40 )
		);
		delete_transient( self::PROOF_TRANSIENT );

		if ( 'site_already_registered' === ( $result['code'] ?? '' ) ) {
			$result['message'] = __( 'This site is already registered. Enter your license key to reconnect it, or contact StudioMeta support.', 'studiometa-seo-audit-fix' );
		}
		if ( 'site_proof_failed' === ( $result['code'] ?? '' ) ) {
			$result['message'] = __( 'This site is already registered and the service could not reach it to confirm the request. Enter your license key, or contact StudioMeta support.', 'studiometa-seo-audit-fix' );
		}

		if ( ! $result['ok'] || empty( $result['data']['license_key'] ) ) {
			return $result;
		}

		$this->store_credentials( $result['data'] );
		return $result;
	}

	/**
	 * A call the service accepts only once this site has answered it back: it
	 * reads a one-time secret from here (serve_site_proof).
	 */
	public function post_with_proof( $path, array $body = array() ) {
		$proof = wp_generate_password( 48, false );
		set_transient( self::PROOF_TRANSIENT, $proof, 5 * MINUTE_IN_SECONDS );
		$body['site_proof'] = $proof;
		$result = $this->api->post( $path, $body, array( 'timeout' => 40 ) );
		delete_transient( self::PROOF_TRANSIENT );
		if ( 'site_proof_failed' === ( $result['code'] ?? '' ) ) {
			$result['message'] = __( 'The service could not reach your site to confirm the request. Make sure the site is reachable from the internet, then try again.', 'studiometa-seo-audit-fix' );
		}
		return $result;
	}

	/**
	 * Answer the service while a "Start free" click is waiting for it.
	 *
	 * Prints the hash of the one-time secret, never the secret itself, and only
	 * during the few seconds that secret exists.
	 */
	public static function serve_site_proof() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only answer to the service, which has no WordPress session
		if ( ! isset( $_GET['smseo_site_proof'] ) ) {
			return;
		}
		$proof = get_transient( self::PROOF_TRANSIENT );
		if ( ! $proof ) {
			return;
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		echo esc_html( hash( 'sha256', $proof ) );
		exit;
	}

	/**
	 * Activate an existing key.
	 *
	 * A `needs_confirmation` response is not an error: the license is at its
	 * site limit and the UI asks whether to release the oldest site.
	 */
	public function activate( $license_key, $confirm_replace = false ) {
		$result = $this->api->post(
			'/plugin/license/activate',
			array(
				'license_key'     => $license_key,
				'site_url'        => home_url(),
				'admin_email'     => get_option( 'admin_email' ),
				'wp_version'      => get_bloginfo( 'version' ),
				'plugin_version'  => SMSEO_VERSION,
				'locale'          => SMSEO_I18n::primary_locale(),
				'confirm_replace' => (bool) $confirm_replace,
			),
			array( 'auth' => false, 'timeout' => 20 )
		);

		if ( $result['ok'] && ! empty( $result['data']['needs_confirmation'] ) ) {
			return $result;
		}
		if ( ! $result['ok'] ) {
			return $result;
		}

		$data                = $result['data'];
		$data['license_key'] = $license_key;
		$this->store_credentials( $data );
		return $result;
	}

	public function deactivate() {
		$result = $this->api->post( '/plugin/license/deactivate' );
		// The local credential is cleared regardless of the response. A
		// customer who clicks Disconnect must end up disconnected even if the
		// backend is unreachable; the site row expires on its own.
		delete_option( 'smseo_license_key' );
		delete_option( 'smseo_internal_token' );
		delete_option( 'smseo_plan' );
		delete_option( 'smseo_site_replaced' );
		self::clear_caches();
		return $result;
	}

	private function store_credentials( array $data ) {
		if ( ! empty( $data['license_key'] ) ) {
			update_option( 'smseo_license_key', sanitize_text_field( $data['license_key'] ) );
		}
		if ( ! empty( $data['internal_token'] ) ) {
			update_option( 'smseo_internal_token', sanitize_text_field( $data['internal_token'] ) );
		}
		if ( ! empty( $data['plan'] ) ) {
			update_option( 'smseo_plan', sanitize_text_field( $data['plan'] ) );
		}
		delete_option( 'smseo_site_replaced' );
		self::clear_caches();
	}

	/**
	 * Quota and plan state.
	 *
	 * @param bool $allow_remote Whether this call may block on the network.
	 *                           False during a page render.
	 */
	public function quota( $force = false, $allow_remote = true ) {
		if ( ! self::is_connected() ) {
			return array( 'connected' => false );
		}

		$key = self::cache_key();
		if ( ! $force ) {
			$cached = get_transient( $key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		if ( ! $allow_remote ) {
			/*
			 * One exception to "never block a page render": until the first
			 * successful sync the plan label has nothing to show, and a
			 * customer who has just connected would read the wrong plan. So
			 * this blocks once; every later render uses the transient.
			 */
			if ( ! self::has_synced() ) {
				return $this->quota( $force, true );
			}
			$this->warm_cache_async();
			return array( 'connected' => true, 'pending' => true );
		}

		$result = $this->api->get( '/plugin/license/quota-status' );
		if ( ! $result['ok'] ) {
			// A short negative cache stops a broken backend from producing one
			// outbound request per admin page view.
			set_transient( $key, array( 'connected' => true, 'error' => $result['code'] ), 60 );
			return array( 'connected' => true, 'error' => $result['code'], 'message' => $result['message'] );
		}

		$data              = $result['data'];
		$data['connected'] = true;
		set_transient( $key, $data, self::QUOTA_CACHE_TTL );

		if ( ! empty( $data['plan'] ) ) {
			self::remember( 'smseo_plan', sanitize_text_field( $data['plan'] ) );
		}
		if ( isset( $data['features'] ) && is_array( $data['features'] ) ) {
			self::remember( 'smseo_features', $data['features'] );
		}

		return $data;
	}

	/**
	 * update_option(), for a value two requests may be saving at once.
	 *
	 * When another request has just written the same value, MySQL changes no
	 * row, update_option() returns false and leaves this request's cache on the
	 * old value. Coming back from a payment, the License screen then read
	 * "Your plan is now Free" (aarenocare.ca, 2026-12-06). Dropping the cached
	 * copy makes the next read ask the database.
	 */
	private static function remember( $name, $value ) {
		if ( ! update_option( $name, $value ) ) {
			wp_cache_delete( $name, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}
	}

	/**
	 * Refresh the cache from WP-Cron, and return at once.
	 *
	 * The in-flight flag stops a burst of page views from queueing thirty of
	 * them.
	 */
	private function warm_cache_async() {
		if ( get_transient( self::WARMING_FLAG ) ) {
			return;
		}
		set_transient( self::WARMING_FLAG, 1, 30 );
		if ( ! wp_next_scheduled( self::HOOK_WARM ) ) {
			wp_schedule_single_event( time(), self::HOOK_WARM );
		}
		spawn_cron();
	}

	/** The scheduled refresh itself. */
	public static function warm_cache() {
		if ( self::is_connected() ) {
			SMSEO_Plugin::get_instance()->license->quota( true, true );
		}
	}

	public static function plan() {
		return get_option( 'smseo_plan', 'seo_free' );
	}

	/**
	 * The paid plans, for the License tab: id, label, price_usd and limits.
	 *
	 * Read from the service so prices are never written twice, and kept for
	 * twelve hours: the catalog changes with a release, not with a page view.
	 * Only the License tab asks, and only when it offers plans.
	 */
	public function plans() {
		$cached = get_transient( 'smseo_plans' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$result = $this->api->get( '/plugin/license/plans', array(), array( 'auth' => false, 'timeout' => 8 ) );
		$plans  = array();
		foreach ( (array) ( $result['ok'] ? ( $result['data']['plans'] ?? array() ) : array() ) as $p ) {
			if ( ! empty( $p['id'] ) && ! empty( $p['price_usd'] ) ) {
				$plans[] = $p;
			}
		}
		set_transient( 'smseo_plans', $plans, $plans ? 12 * HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
		return $plans;
	}

	/**
	 * Whether the service writes fixes by itself after an audit, or when asked.
	 *
	 * Only chooses the wording of a task. Nothing in this plugin is switched
	 * off by it: what a plan includes is decided by the service, per request.
	 */
	public static function service_writes_fixes() {
		$features = get_option( 'smseo_features', array() );
		return is_array( $features ) && ! empty( $features['auto_fixes'] );
	}

	/**
	 * Has the backend ever told us what this license includes?
	 *
	 * Distinguishes a plan that was read from one that has not been yet.
	 */
	public static function has_synced() {
		$features = get_option( 'smseo_features', null );
		return is_array( $features ) && ! empty( $features );
	}
}
