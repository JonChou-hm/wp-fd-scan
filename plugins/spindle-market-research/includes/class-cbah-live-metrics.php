<?php
/** Standalone REST, cache and invalidation service for live market data. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class CBAH_Live_Metrics {
	private $analytics;
	public function __construct( CBAH_Market_Analytics $analytics ) {
		$this->analytics = $analytics;
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'save_post_cbah_market_report', array( $this, 'invalidate_live_metrics_cache' ), 20 );
		add_action( 'before_delete_post', array( $this, 'invalidate_live_metrics_cache_before_delete' ), 20 );
		add_action( 'deleted_post', array( $this, 'invalidate_live_metrics_cache' ), 20 );
		add_action( 'trashed_post', array( $this, 'invalidate_live_metrics_cache' ), 20 );
		add_action( 'cbah_demo_content_changed', array( $this, 'refresh_live_metrics' ) );
	}
	/**
	 * Registers the lightweight public REST endpoint used by frontend live polling.
	 *
	 * Public access is intentional because the returned market metrics are already
	 * displayed publicly by the plugin. The endpoint is cached server-side to keep
	 * repeated public requests inexpensive.
	 *
	 * @return void
	 */
	public function register_rest_routes() {
		register_rest_route(
			'spindle-market-research/v1',
			'/live-metrics',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_rest_live_metrics' ),
				'permission_callback' => '__return_true',
				'schema'              => array( $this, 'get_live_metrics_schema' ),
			)
		);
	}

	/**
	 * Describes the public live metrics response.
	 *
	 * @return array REST response schema.
	 */
	public function get_live_metrics_schema() {
		$item_schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'ticker'     => array( 'type' => 'string' ),
				'price'      => array( 'type' => 'string' ),
				'percentage' => array( 'type' => 'string' ),
			),
		);

		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'spindle_market_research_live_metrics',
			'type'       => 'object',
			'properties' => array(
				'report_id' => array( 'type' => 'integer' ),
				'gainers' => array(
					'type'  => 'array',
					'items' => $item_schema,
				),
				'losers' => array(
					'type'  => 'array',
					'items' => $item_schema,
				),
			),
		);
	}

	/**
	 * Builds the transient and lock cache keys used for the public live
	 * metrics payload.
	 *
	 * On multisite the keys are scoped to the current site ID so that
	 * installs sharing a persistent object cache do not serve one site's
	 * cached market data to another.
	 *
	 * @return array {
	 *     @type string $cache_key Transient key for the cached payload.
	 *     @type string $lock_key  Transient/option key for the refresh lock.
	 * }
	 */
	private function get_live_metrics_cache_keys() {
		$suffix = is_multisite() ? '_' . get_current_blog_id() : '';

		return array(
			'cache_key' => 'spindle_mr_live_metrics_v3' . $suffix,
			'lock_key'  => 'spindle_mr_live_metrics_lock_v3' . $suffix,
		);
	}

	/**
	 * Absolute filesystem path for the static live-metrics JSON offload file.
	 *
	 * @return string Absolute path.
	 */
	private function get_live_metrics_static_file_path() {
		$upload_dir = wp_upload_dir();
		return trailingslashit( $upload_dir['basedir'] ) . 'spindle-market-research/live-metrics.json';
	}

	/**
	 * Public URL for the static live-metrics JSON offload file.
	 *
	 * @return string Public URL.
	 */
	public function get_live_metrics_static_file_url() {
		$upload_dir = wp_upload_dir();
		return trailingslashit( $upload_dir['baseurl'] ) . 'spindle-market-research/live-metrics.json';
	}

	/**
	 * Writes the live metrics payload to a static JSON file in the uploads
	 * directory, so that repeat visitor traffic can be served directly by
	 * the webserver (no PHP/WordPress bootstrap) instead of always hitting
	 * the REST endpoint. This is a best-effort optimization on top of the
	 * REST endpoint and its transient cache, not a replacement for either:
	 * if the write fails (restrictive file permissions, read-only uploads
	 * directory, etc.) the REST endpoint remains fully functional and the
	 * frontend transparently falls back to it.
	 *
	 * @param array $payload Live metrics payload to persist.
	 * @return void
	 */
	private function write_live_metrics_static_file( $payload ) {
		$file_path = $this->get_live_metrics_static_file_path();
		$dir       = dirname( $file_path );

		if ( ! wp_mkdir_p( $dir ) ) {
			return;
		}

		global $wp_filesystem;

		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		if ( empty( $wp_filesystem ) ) {
			return;
		}

		$wp_filesystem->put_contents(
			$file_path,
			wp_json_encode( $payload ),
			FS_CHMOD_FILE
		);

		// Keep the uploads directory from being publicly listable/indexable.
		$index_path = trailingslashit( $dir ) . 'index.html';
		if ( ! $wp_filesystem->exists( $index_path ) ) {
			$wp_filesystem->put_contents( $index_path, '', FS_CHMOD_FILE );
		}
	}

	/**
	 * Gets the lightweight live metrics payload from the server-side cache.
	 *
	 * The current plugin stores market data in ACF fields rather than retrieving it
	 * from an external financial API. The transient therefore caches the actual
	 * WordPress data lookup performed by the live polling path.
	 *
	 * A fresh payload is served for 60 seconds. The cached payload is retained for
	 * up to five minutes so stale data can be served while another request refreshes
	 * the cache. This prevents a cache-expiry burst from rebuilding the same data
	 * for many visitors at once.
	 *
	 * @return array Live metrics payload.
	 */
	public function get_cached_live_metrics() {
		$keys      = $this->get_live_metrics_cache_keys();
		$cache_key = $keys['cache_key'];
		$lock_key  = $keys['lock_key'];
		$fresh_ttl = 60;
		$stale_ttl = 300;
		$lock_ttl  = 15;
		$cached    = get_transient( $cache_key );
		$now       = time();

		if ( is_array( $cached ) && isset( $cached['data'], $cached['expires'] ) ) {
			if ( $cached['expires'] > $now && is_array( $cached['data'] ) ) {
				return $cached['data'];
			}
		}

		// Use the persistent object cache when available. The option lock provides
		// a cross-request fallback on hosts without a persistent object cache.
		$lock_acquired = wp_using_ext_object_cache()
			? wp_cache_add( $lock_key, $now, 'spindle_market_research', $lock_ttl )
			: false;
		$lock_type = 'object';

		if ( ! $lock_acquired ) {
			$existing_lock = get_option( $lock_key, false );

			if ( false !== $existing_lock && ( $now - (int) $existing_lock ) >= $lock_ttl ) {
				delete_option( $lock_key );
				$existing_lock = false;
			}

			if ( false === $existing_lock ) {
				$lock_acquired = add_option( $lock_key, $now, '', 'no' );
				$lock_type     = 'option';
			}
		}

		if ( ! $lock_acquired ) {
			if ( is_array( $cached ) && isset( $cached['data'] ) && is_array( $cached['data'] ) ) {
				// A stale snapshot is not authoritative after a newer report is published.
				if ( isset( $cached['data']['report_id'] ) && (int) $cached['data']['report_id'] === $this->analytics->get_latest_market_report_id() ) {
					return $cached['data'];
				}
			}

			return new WP_Error( 'cbah_live_metrics_busy', __( 'Live market metrics are refreshing.', 'spindle-market-research' ), array( 'status' => 503 ) );
		}

		try {
			$report_id = $this->analytics->get_latest_market_report_id();

			$payload = array(
				'report_id' => (int) $report_id,
				'gainers' => array(),
				'losers'  => array(),
			);

			$movers = $this->analytics->get_latest_market_movers();
			$payload['gainers'] = $this->sanitize_live_metrics_rows( $movers['gainers'] );
			$payload['losers']  = $this->sanitize_live_metrics_rows( $movers['losers'] );

			set_transient(
				$cache_key,
				array(
					'data'    => $payload,
					'expires' => $now + $fresh_ttl,
				),
				$stale_ttl
			);

			// Best-effort static file offload: keeps ordinary polling traffic
			// off PHP entirely. Never allowed to block or fail the response
			// above, which remains the source of truth either way.
			$this->write_live_metrics_static_file( $payload );

			return $payload;
		} finally {
			if ( 'object' === $lock_type ) {
				wp_cache_delete( $lock_key, 'spindle_market_research' );
			} else {
				delete_option( $lock_key );
			}
		}
	}

	/**
	 * Normalizes public live metrics rows before caching and returning them.
	 *
	 * Ranked by percentage magnitude (see sort_market_movers_by_percentage())
	 * before truncating to the top 7, so the periodic live-poll refresh stays
	 * ranked the same way as the initial page render rather than drifting
	 * back to raw entry order every time it refreshes.
	 *
	 * @param mixed $rows Raw ACF repeater value.
	 * @return array Sanitized live metric rows.
	 */
	private function sanitize_live_metrics_rows( $rows ) {
		$result = array();

		// Same ranking and limit as the server-rendered dashboard tables.
		foreach ( $this->analytics->rank_market_movers( $rows, CBAH_Market_Analytics::MOVERS_LIMIT ) as $row ) {
			$result[] = array(
				'ticker'     => sanitize_text_field( $row['ticker'] ),
				'price'      => sanitize_text_field( $row['price'] ),
				'percentage' => sanitize_text_field( $row['percentage'] ),
			);
		}

		return $result;
	}

	/** Remove the public cache and generated JSON when there is no published report. */
	public function clear_live_metrics_cache() {
		$keys = $this->get_live_metrics_cache_keys();
		delete_transient( $keys['cache_key'] );
		delete_option( $keys['lock_key'] );
		wp_cache_delete( $keys['lock_key'], 'spindle_market_research' );
		$path = $this->get_live_metrics_static_file_path();
		if ( is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Invalidates live metrics when a market report changes.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function invalidate_live_metrics_cache( $post_id ) {
		if ( 'cbah_market_report' !== get_post_type( $post_id ) ) {
			return;
		}

		$this->refresh_live_metrics();
	}

	/**
	 * Drops the cached payload and locks, then rebuilds the payload and the static
	 * offload file straight away (an empty payload when no market report exists).
	 *
	 * @return void
	 */
	public function refresh_live_metrics() {
		$keys = $this->get_live_metrics_cache_keys();

		delete_transient( $keys['cache_key'] );
		wp_cache_delete( $keys['lock_key'], 'spindle_market_research' );
		delete_option( $keys['lock_key'] );

		// Recompute and rewrite the static offload file immediately, here in
		// the admin save request, rather than waiting for the next visitor
		// request to trigger it. Ordinary frontend traffic increasingly reads
		// the static file directly and may no longer touch this class at all
		// between edits, so the file has to be refreshed at the edit itself.
		$this->get_cached_live_metrics();
	}

	/**
	 * Invalidates live metrics immediately before a market report is deleted.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function invalidate_live_metrics_cache_before_delete( $post_id ) {
		$this->invalidate_live_metrics_cache( $post_id );
	}

	/**
	 * Serves the public live metrics REST response.
	 *
	 * @return WP_REST_Response|WP_Error REST response or dependency error.
	 */
	public function handle_rest_live_metrics() {
		$payload = $this->get_cached_live_metrics();
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}
		$response = rest_ensure_response( $payload );
		$response->header( 'Cache-Control', 'public, max-age=30, stale-while-revalidate=60' );

		return $response;
	}

	/**
	 * Serves the legacy AJAX live metrics response for backward compatibility.
	 *
	 * The frontend no longer uses admin-ajax.php. This compatibility handler is
	 * retained for integrations that may still call the historical action. It
	 * returns the same cached payload and applies a short per-client throttle so
	 * legacy traffic cannot recreate the original expensive workload.
	 *
	 * @deprecated 1.8.3 Use the REST endpoint instead.
	 * @return void
	 */
	public function handle_ajax_data_request() {
		$client_address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$rate_key       = 'spindle_mr_legacy_ajax_' . md5( wp_hash( $client_address ) );

		if ( false !== get_transient( $rate_key ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Please use the REST endpoint for live metrics.', 'spindle-market-research' ),
				),
				429
			);
		}

		set_transient( $rate_key, 1, 5 );
		wp_send_json_success( $this->get_cached_live_metrics() );
	}

}
