<?php

namespace OCMPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sdk {

	const URL_OPTION = 'ocm_pulse_sdk_url';

	const URL_REFRESH_BACKOFF_TRANSIENT = 'ocm_pulse_sdk_url_refresh_failed';

	/**
	 * The service worker must live at the site root so its scope covers the
	 * whole origin. The OCM Pulse server tells the SDK to register this exact
	 * path (app config "service_worker_path", default "/ocm-push-worker.js").
	 */
	const WORKER_FILENAME = 'ocm-push-worker.js';

	/**
	 * Marker written into every file this plugin creates. We only ever overwrite
	 * or delete a file that carries it, so a file placed at that path by
	 * anything else is left alone.
	 */
	const WORKER_SIGNATURE = 'OCM Pulse service worker';

	const INJECT_OPTION = 'ocm_pulse_inject_sdk';

	const REACHABLE_TRANSIENT = 'ocm_pulse_worker_reachable';

	/**
	 * Set when writing the worker file fails, so a site whose root is not
	 * writable is not retried on every single admin request.
	 */
	const INSTALL_BACKOFF_TRANSIENT = 'ocm_pulse_worker_install_failed';

	/**
	 * Whether SDK injection is on, defaulting to on.
	 *
	 * A site only reaches this question after deliberately connecting an OCM
	 * Pulse app, and an app that never injects the SDK cannot collect a single
	 * subscriber — so off is never the useful default. An explicit opt-out is
	 * stored as a real option value and still wins over this default.
	 */
	public static function inject_enabled() {
		return (bool) get_option( self::INJECT_OPTION, true );
	}

	public function init() {
		// Priority 1 — fire before WordPress starts routing, so we can intercept
		// the service worker URL and exit before any output is sent. This is only
		// a fallback: many hosts serve *.js straight off disk and never reach PHP,
		// which is why install_worker_file() writes a real file at the site root.
		add_action( 'init', array( $this, 'maybe_serve_worker' ), 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_script' ) );
		add_action( 'admin_init', array( $this, 'ensure_sdk_url' ) );

		// Injection is on by default, so the worker file has to appear without
		// anyone pressing Save — on a fresh connection, on update, and again if
		// the file is ever deleted or the server URL changes.
		add_action( 'admin_init', array( $this, 'ensure_worker_installed' ) );
	}

	/**
	 * Backfill the direct SDK URL for sites connected before the API exposed it.
	 *
	 * New connections store the value during their initial app lookup. Existing
	 * connections perform this authenticated lookup on their next admin or frontend
	 * request. A temporary API failure skips injection and delays the retry.
	 */
	public function ensure_sdk_url() {
		if ( ! $this->is_enabled() || get_option( self::URL_OPTION, '' ) ) {
			return;
		}

		if ( get_transient( self::URL_REFRESH_BACKOFF_TRANSIENT ) ) {
			return;
		}

		$app = ( new OcmApi() )->get_app();

		if ( is_wp_error( $app ) || ! get_option( self::URL_OPTION, '' ) ) {
			set_transient( self::URL_REFRESH_BACKOFF_TRANSIENT, 1, HOUR_IN_SECONDS );
		}
	}

	/**
	 * Install the worker file if it is enabled but missing or out of date.
	 */
	public function ensure_worker_installed() {
		if ( ! $this->is_enabled() || get_transient( self::INSTALL_BACKOFF_TRANSIENT ) ) {
			return;
		}

		$result = $this->install_worker_file();

		if ( is_wp_error( $result ) ) {
			// The settings screen reports the reason; this only paces the retry.
			set_transient( self::INSTALL_BACKOFF_TRANSIENT, $result->get_error_message(), HOUR_IN_SECONDS );
		}
	}

	/**
	 * Intercept GET /ocm-push-worker.js and proxy the service worker from the
	 * OCM Pulse server.
	 *
	 * Fallback path only, for installs where the root file could not be written.
	 * Hosts that answer *.js requests from the web server never run this, so it
	 * cannot be the primary mechanism.
	 */
	public function maybe_serve_worker() {
		if ( ! $this->is_enabled() ) {
			return;
		}

		$path = isset( $_SERVER['REQUEST_URI'] )
			? wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH )
			: '';

		if ( $this->worker_path() !== $path ) {
			return;
		}

		$api_url  = trailingslashit( (string) get_option( 'ocm_pulse_api_url', '' ) );
		$response = wp_remote_get(
			$api_url . 'sdk/' . self::WORKER_FILENAME,
			array(
				'timeout'   => 10,
				'sslverify' => (bool) OCM_PULSE_SSLVERIFY,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			status_header( 502 );
			exit;
		}

		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'Service-Worker-Allowed: /' );
		header( 'Cache-Control: no-cache' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo wp_remote_retrieve_body( $response );
		exit;
	}

	/**
	 * Enqueue the SDK script on every frontend page.
	 * Prepends a window.__OCM_PUSH_OVERRIDES__ inline block when skip-consent is enabled.
	 */
	public function maybe_enqueue_script() {
		if ( ! $this->is_enabled() ) {
			return;
		}

		$src = (string) get_option( self::URL_OPTION, '' );

		if ( ! $src ) {
			$this->ensure_sdk_url();
			$src = (string) get_option( self::URL_OPTION, '' );
		}

		if ( ! $src ) {
			return;
		}

		// null, not a version: WordPress would append ?ver=, a CDN cache key the
		// server never purges, so SDK rebuilds would not reach this site. false
		// is no better: it appends the WordPress core version instead.
		wp_enqueue_script( 'ocm-pulse-sdk', esc_url( $src ), array(), null, array( 'strategy' => 'defer' ) );

		if ( get_option( 'ocm_pulse_sdk_skip_consent' ) ) {
			wp_add_inline_script(
				'ocm-pulse-sdk',
				'window.__OCM_PUSH_OVERRIDES__ = { skipConsentCheck: true };',
				'before'
			);
		}
	}

	// -------------------------------------------------------------------------
	// Worker file installation
	// -------------------------------------------------------------------------

	/**
	 * Write the service worker to the site root.
	 *
	 * The file is a one-line importScripts() stub pointing at the worker on the
	 * OCM Pulse server, which is itself a stub for the versioned worker on the
	 * CDN — so the file on disk never needs updating when the SDK changes.
	 * Serving a real file means the web server answers the request directly, and
	 * neither WordPress rewrites, page caches, nor host-level handling of static
	 * assets can turn the URL into a 404.
	 *
	 * @return true|\WP_Error True on success, including when already current.
	 */
	public function install_worker_file() {
		// Checked before trailingslashit(), which turns '' into '/' and would
		// otherwise sail past this guard and write a relative importScripts().
		$api_url = (string) get_option( 'ocm_pulse_api_url', '' );

		if ( ! $api_url ) {
			return new \WP_Error( 'ocm_pulse_no_api_url', __( 'No OCM Pulse server URL is configured.', 'ocm-pulse' ) );
		}

		$api_url = trailingslashit( $api_url );

		$path     = $this->worker_file();
		$contents = $this->worker_contents( $api_url );

		// Checked before touching any cached state: this runs on every admin
		// request, and the common case is a file that is already correct.
		if ( file_exists( $path ) ) {
			if ( ! $this->is_our_file( $path ) ) {
				return new \WP_Error(
					'ocm_pulse_worker_foreign',
					sprintf(
						/* translators: %s: absolute file path */
						__( 'A file this plugin did not create already exists at %s. Remove or rename it, then save again.', 'ocm-pulse' ),
						$path
					)
				);
			}

			if ( $contents === $this->read_file( $path ) ) {
				return true;
			}
		}

		global $wp_filesystem;
		require_once ABSPATH . 'wp-admin/includes/file.php';

		if ( ! WP_Filesystem() || ! $wp_filesystem->put_contents( $path, $contents, FS_CHMOD_FILE ) ) {
			return new \WP_Error(
				'ocm_pulse_worker_unwritable',
				sprintf(
					/* translators: %s: absolute file path */
					__( 'Could not write the service worker to %s — the site root is not writable by WordPress.', 'ocm-pulse' ),
					$path
				)
			);
		}

		delete_transient( self::REACHABLE_TRANSIENT );
		delete_transient( self::INSTALL_BACKOFF_TRANSIENT );

		return true;
	}

	/**
	 * Delete the worker file, but only when this plugin wrote it.
	 */
	public function remove_worker_file() {
		delete_transient( self::REACHABLE_TRANSIENT );

		$path = $this->worker_file();

		if ( ! file_exists( $path ) || ! $this->is_our_file( $path ) ) {
			return;
		}

		global $wp_filesystem;
		require_once ABSPATH . 'wp-admin/includes/file.php';

		if ( WP_Filesystem() ) {
			$wp_filesystem->delete( $path );
		}
	}

	/**
	 * Where the worker stands, checked over HTTP rather than inferred from the
	 * file existing — the whole class of bug this guards against is a host
	 * answering the URL differently than the filesystem suggests.
	 *
	 * @return array{url:string,path:string,installed:bool,reachable:bool|null,detail:string}
	 */
	public function worker_status() {
		$path = $this->worker_file();

		$status = array(
			'url'       => $this->worker_url(),
			'path'      => $path,
			'installed' => file_exists( $path ) && $this->is_our_file( $path ),
			'reachable' => null,
			'detail'    => '',
		);

		$cached = get_transient( self::REACHABLE_TRANSIENT );

		if ( is_array( $cached ) ) {
			return array_merge( $status, $cached );
		}

		$response = wp_remote_get(
			$status['url'],
			array(
				'timeout'   => 10,
				'sslverify' => (bool) OCM_PULSE_SSLVERIFY,
			)
		);

		if ( is_wp_error( $response ) ) {
			$result = array(
				'reachable' => null,
				'detail'    => sprintf(
					/* translators: %s: HTTP error message */
					__( 'Could not be checked from this server: %s', 'ocm-pulse' ),
					$response->get_error_message()
				),
			);
		} else {
			$code      = (int) wp_remote_retrieve_response_code( $response );
			$is_worker = 200 === $code
				&& false !== strpos( (string) wp_remote_retrieve_body( $response ), 'importScripts' );

			$result = array(
				'reachable' => $is_worker,
				'detail'    => $is_worker
					? ''
					: sprintf(
						/* translators: %d: HTTP status code */
						__( 'The site returned HTTP %d instead of the service worker.', 'ocm-pulse' ),
						$code
					),
			);
		}

		set_transient( self::REACHABLE_TRANSIENT, $result, 5 * MINUTE_IN_SECONDS );

		return array_merge( $status, $result );
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Returns true when the plugin is connected AND the SDK injection toggle is on.
	 */
	private function is_enabled() {
		return self::inject_enabled() && get_option( 'ocm_pulse_api_token' );
	}

	private function worker_contents( $api_url ) {
		return sprintf(
			"// %s — written by the OCM Pulse WordPress plugin. Do not edit; it is regenerated automatically.\n" .
			"importScripts(%s);\n",
			self::WORKER_SIGNATURE,
			// Unescaped slashes purely for legibility — "https:\/\/…" is valid JS either way.
			wp_json_encode( $api_url . 'sdk/' . self::WORKER_FILENAME, JSON_UNESCAPED_SLASHES )
		);
	}

	private function is_our_file( $path ) {
		return false !== strpos( (string) $this->read_file( $path, 512 ), self::WORKER_SIGNATURE );
	}

	/**
	 * Read the worker file. Deliberately not routed through WP_Filesystem:
	 * that exists to obtain *write* credentials, and on a host where it falls
	 * back to FTP a failed read would make our own file look like someone
	 * else's and block reinstallation.
	 *
	 * @param string   $path
	 * @param int|null $length Bytes to read, or null for the whole file.
	 * @return string
	 */
	private function read_file( $path, $length = null ) {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$contents = null === $length
			? @file_get_contents( $path )
			: @file_get_contents( $path, false, null, 0, $length );

		return is_string( $contents ) ? $contents : '';
	}

	/**
	 * Public URL the SDK registers the worker from.
	 */
	public function worker_url() {
		return home_url( '/' . self::WORKER_FILENAME );
	}

	/**
	 * Host-relative path of the worker: "/ocm-push-worker.js", or
	 * "/blog/ocm-push-worker.js" when the site itself lives at /blog.
	 */
	private function worker_path() {
		$path = wp_parse_url( $this->worker_url(), PHP_URL_PATH );

		return is_string( $path ) ? $path : '/' . self::WORKER_FILENAME;
	}

	private function worker_file() {
		return $this->site_root() . self::WORKER_FILENAME;
	}

	/**
	 * Directory the site is served from, which is not always ABSPATH: in a
	 * "WordPress in its own directory" install, site_url() is home_url() plus
	 * one or more path segments, and the site root sits that many levels above
	 * the WordPress directory.
	 */
	private function site_root() {
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		$site = trim( (string) wp_parse_url( site_url(), PHP_URL_PATH ), '/' );
		$dir  = untrailingslashit( ABSPATH );

		if ( '' === $site || $site === $home || 0 !== strpos( $site, $home ) ) {
			return trailingslashit( $dir );
		}

		$extra = trim( substr( $site, strlen( $home ) ), '/' );

		if ( '' !== $extra ) {
			foreach ( explode( '/', $extra ) as $ignored ) {
				$dir = dirname( $dir );
			}
		}

		return trailingslashit( $dir );
	}
}
