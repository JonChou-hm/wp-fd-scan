<?php
/**
 * REST API: thin wrappers over the index, scan runner, quarantine and settings.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Rest;

use SafeMediaCleaner\Index;
use SafeMediaCleaner\Keep;
use SafeMediaCleaner\Plugin;
use SafeMediaCleaner\Quarantine;
use SafeMediaCleaner\Scan_Runner;
use SafeMediaCleaner\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Controller service. */
final class Controller {

	const NS = 'rapid-media-reclaim/v1';

	/** Most IDs accepted by one bulk request. */
	const MAX_IDS      = 500;
	const MAX_FILE_IDS = 10;

	/** Most IDs returned by "select all matching". */
	const MAX_SELECT = 5000;

	/**
	 * Register WordPress hooks.
	 */
	public function init(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes and permission callbacks.
	 */
	public function register_routes(): void {
		$read  = WP_REST_Server::READABLE;
		$write = WP_REST_Server::CREATABLE;

		$this->route( '/summary', $read, 'get_summary' );
		$this->route( '/scan', $write, 'start_scan' );
		$this->route( '/scan/step', $write, 'step_scan' );
		$this->route( '/scan/cancel', $write, 'cancel_scan' );
		$this->route( '/media', $read, 'get_media', $this->query_args() );
		$this->route(
			'/media/ids',
			$read,
			'get_media_ids',
			array_diff_key( $this->query_args(), array_flip( array( 'page', 'per_page' ) ) )
		);
		$this->route(
			'/media/(?P<id>\d+)',
			$read,
			'get_item',
			array(
				'id' => array(
					'type'     => 'integer',
					'minimum'  => 1,
					'required' => true,
				),
			)
		);
		$this->route( '/usage', $read, 'get_usage', array( 'ids' => $this->ids_arg( true ) ) );
		$this->route( '/quarantine', $write, 'quarantine', array( 'ids' => $this->ids_arg( true, self::MAX_FILE_IDS ) ) );
		$this->route(
			'/restore',
			$write,
			'restore',
			array(
				'ids'   => $this->ids_arg( false, self::MAX_FILE_IDS ),
				'batch' => array(
					'type'      => 'string',
					'pattern'   => '^[A-Za-z0-9]{1,32}$',
					'maxLength' => 32,
				),
			)
		);
		$this->route(
			'/purge',
			$write,
			'purge',
			array(
				'retry_only' => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'ids'        => $this->ids_arg( true, self::MAX_FILE_IDS ),
				'force'      => array(
					'type'    => 'boolean',
					'default' => false,
				),
			)
		);
		$this->route(
			'/keep',
			$write,
			'keep',
			array(
				'ids'  => $this->ids_arg( true ),
				'keep' => array(
					'type'    => 'boolean',
					'default' => true,
				),
			)
		);

		register_rest_route(
			self::NS,
			'/settings',
			array(
				array(
					'methods'             => $read,
					'callback'            => $this->guarded( 'get_settings' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => $write,
					'callback'            => $this->guarded( 'update_settings' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(
						'quarantine_days' => array(
							'type'    => 'integer',
							'minimum' => 14,
							'maximum' => 365,
						),
						'upload_aliases'  => array(
							'type'     => 'array',
							'maxItems' => 10,
							'items'    => array(
								'type'      => 'string',
								'maxLength' => 2048,
								'pattern'   => '^https?://',
							),
						),
						'include_drafts'  => array( 'type' => 'boolean' ),
						'include_trash'   => array( 'type' => 'boolean' ),
						'request_watch'   => array( 'type' => 'boolean' ),
						'auto_restore'    => array( 'type' => 'boolean' ),
						'frontend_crawl'  => array( 'type' => 'boolean' ),
						'crawl_limit'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 500,
						),
					),
				),
			)
		);
	}

	/**
	 * Permission.
	 *
	 * @return true|WP_Error
	 */
	public function permission() {
		if ( current_user_can( Plugin::capability() ) ) {
			return true;
		}
		return new WP_Error(
			'safe_media_cleaner_forbidden',
			__( 'Sorry, you are not allowed to manage media cleanup on this site.', 'rapid-media-reclaim' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	// ------------------------------------------------------------------
	// Payloads shared with the admin screen (boot data).
	// ------------------------------------------------------------------

	/**
	 * Summary, scan state and settings in one payload.
	 */
	public static function summary_payload(): array {
		$summary = Index::summary();
		\SafeMediaCleaner\Savings_Report::remember_estimate( $summary );
		return array(
			'summary'  => $summary,
			'scan'     => Scan_Runner::state(),
			'settings' => Settings::get(),
		);
	}

	/**
	 * Default list query for a view, matching what the app requests first.
	 *
	 * @param string $status Status.
	 */
	public static function default_query( string $status ): array {
		return array(
			'status'     => $status,
			'type'       => '',
			'confidence' => '',
			'search'     => '',
			'orderby'    => in_array( $status, array( 'unused', 'quarantined' ), true ) ? 'size' : 'date',
			'order'      => 'desc',
			'page'       => 1,
			'per_page'   => 60,
		);
	}

	// ------------------------------------------------------------------
	// Callbacks.
	// ------------------------------------------------------------------

	/**
	 * Get summary.
	 */
	public function get_summary(): array {
		return self::summary_payload();
	}

	/**
	 * Start a scan from an authorized REST request.
	 */
	public function start_scan(): array {
		return array( 'scan' => Scan_Runner::start() );
	}

	/**
	 * Process a scan step from an authorized REST request.
	 */
	public function step_scan(): array {
		// Shorter steps when the screen drives the scan, so progress feels live.
		add_filter( 'safe_media_cleaner_scan_step_seconds', array( $this, 'interactive_step_seconds' ) );
		$scan = Scan_Runner::step();
		remove_filter( 'safe_media_cleaner_scan_step_seconds', array( $this, 'interactive_step_seconds' ) );
		$data = array( 'scan' => $scan );
		if ( 'running' !== $scan['status'] ) {
			// The scan just finished (or stopped): send fresh counts with it.
			$data['summary'] = Index::summary();
		}
		return $data;
	}

	/**
	 * Interactive step seconds.
	 *
	 * @param float $seconds Default step duration in seconds.
	 */
	public function interactive_step_seconds( $seconds ): float {
		return min( (float) $seconds, 2.5 );
	}

	/**
	 * Cancel a scan from an authorized REST request.
	 */
	public function cancel_scan(): array {
		return array(
			'scan'    => Scan_Runner::cancel(),
			'summary' => Index::summary(),
		);
	}

	/**
	 * Return indexed media for the requested filters.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function get_media( WP_REST_Request $request ): array {
		return Index::query( $this->query_from( $request ) );
	}

	/**
	 * Return indexed media IDs for the requested filters.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function get_media_ids( WP_REST_Request $request ): array {
		$args             = $this->query_from( $request );
		$args['ids_only'] = true;
		$args['page']     = 1;
		$args['per_page'] = self::MAX_SELECT;
		$result           = Index::query( $args );

		return array(
			'ids'    => $result['ids'],
			'total'  => $result['total'],
			'capped' => $result['total'] > self::MAX_SELECT,
			'limit'  => self::MAX_SELECT,
		);
	}

	/**
	 * Get item.
	 *
	 * @return array|WP_Error
	 * @param WP_REST_Request $request Request.
	 */
	public function get_item( WP_REST_Request $request ) {
		$item = Index::item( (int) $request['id'] );
		if ( ! $item ) {
			return new WP_Error( 'safe_media_cleaner_not_found', __( 'This file no longer exists in the Media Library.', 'rapid-media-reclaim' ), array( 'status' => 404 ) );
		}
		return $item;
	}

	/**
	 * Strong usage counts and status for a few attachments (Media Library integration).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function get_usage( WP_REST_Request $request ): array {
		$ids    = $request['ids'];
		$counts = Index::usage_counts( $ids );
		$items  = array();
		foreach ( $ids as $id ) {
			$items[ $id ] = array(
				'count'       => (int) ( $counts[ $id ] ?? 0 ),
				'quarantined' => (bool) get_post_meta( $id, Quarantine::META, true ),
				'kept'        => (bool) get_post_meta( $id, Keep::META, true ),
			);
		}
		return array(
			'scanned' => Index::generation() > 0,
			'items'   => (object) $items,
		);
	}

	/**
	 * Quarantine attachments from an authorized REST request.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function quarantine( WP_REST_Request $request ): array {
		$result = Quarantine::move( Index::with_copies( (array) $request['ids'] ) );
		return $this->with_summary( $result );
	}

	/**
	 * Restore quarantined attachments under the operation lock.
	 *
	 * @return array|WP_Error
	 * @param WP_REST_Request $request Request.
	 */
	public function restore( WP_REST_Request $request ) {
		$batch = (string) $request['batch'];
		$ids   = (array) $request['ids'];
		if ( '' !== $batch ) {
			$result = Quarantine::restore_batch( $batch, self::MAX_FILE_IDS );
		} elseif ( $ids ) {
			$result = Quarantine::restore( Index::with_copies( $ids ) );
		} else {
			return new WP_Error( 'safe_media_cleaner_missing_ids', __( 'Choose at least one file to restore.', 'rapid-media-reclaim' ), array( 'status' => 400 ) );
		}
		return $this->with_summary( $result );
	}

	/**
	 * Purge quarantined attachments under the operation lock.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function purge( WP_REST_Request $request ): array {
		$ids     = Index::with_copies( (array) $request['ids'] );
		$allowed = array();
		$denied  = array();
		foreach ( $ids as $id ) {
			// Permanent deletion also needs the WordPress right to delete that item
			// (a deleted attachment post no longer exists: retries are allowed).
			if ( ! get_post( $id ) || current_user_can( 'delete_post', $id ) ) {
				$allowed[] = $id;
			} else {
				$denied[] = array(
					'id'      => $id,
					'code'    => 'forbidden',
					'message' => __( 'You are not allowed to delete this media item.', 'rapid-media-reclaim' ),
				);
			}
		}
		$result           = Quarantine::purge( $allowed, (bool) $request['force'], (bool) $request['retry_only'] );
		$result['failed'] = array_merge( $result['failed'], $denied );
		return $this->with_summary( $result );
	}

	/**
	 * Update attachment protection from an authorized REST request.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function keep( WP_REST_Request $request ): array {
		$ids  = $request['ids'];
		$keep = (bool) $request['keep'];
		Keep::set( Index::with_copies( $ids ), $keep );
		return $this->with_summary(
			array(
				'ids'  => $ids,
				'keep' => $keep,
			)
		);
	}

	/**
	 * Return the plugin settings.
	 */
	public function get_settings(): array {
		return Settings::get();
	}

	/**
	 * Persist settings from an authorized REST request.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_settings( WP_REST_Request $request ) {
		// Settings (browser watching, auto-restore, crawling) stay administrator-only,
		// even when a site lowers the plugin capability for day-to-day cleanup.
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'safe_media_cleaner_forbidden', __( 'Only administrators can change these settings.', 'rapid-media-reclaim' ), array( 'status' => 403 ) );
		}
		$values = array();
		foreach ( array( 'quarantine_days', 'include_drafts', 'include_trash', 'request_watch', 'auto_restore', 'frontend_crawl', 'crawl_limit', 'upload_aliases' ) as $key ) {
			if ( null !== $request->get_param( $key ) ) {
				$values[ $key ] = $request->get_param( $key );
			}
		}
		$before   = Settings::get();
		$settings = Settings::update( $values );

		return array(
			'settings'     => $settings,
			// Changing what counts as use only takes effect after a new scan.
			'needs_rescan' => $before['include_drafts'] !== $settings['include_drafts'] || $before['include_trash'] !== $settings['include_trash'] || $before['frontend_crawl'] !== $settings['frontend_crawl'] || $before['crawl_limit'] !== $settings['crawl_limit'] || $before['upload_aliases'] !== $settings['upload_aliases'],
			'summary'      => Index::summary(),
		);
	}

	// ------------------------------------------------------------------
	// Helpers.
	// ------------------------------------------------------------------

	/**
	 * Route.
	 *
	 * @param string $path Path.
	 * @param string $methods Methods.
	 * @param string $callback Callback.
	 * @param array  $args Args.
	 */
	private function route( string $path, string $methods, string $callback, array $args = array() ): void {
		register_rest_route(
			self::NS,
			$path,
			array(
				'methods'             => $methods,
				'callback'            => $this->guarded( $callback ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => $args,
			)
		);
	}

	/**
	 * Wrap a callback so unexpected failures become a friendly JSON error
	 * instead of a broken response.
	 *
	 * @param string $method Method.
	 */
	private function guarded( string $method ): callable {
		return function ( WP_REST_Request $request ) use ( $method ) {
			try {
				$result = $this->{$method}( $request );
			} catch ( \Throwable $e ) {
				return new WP_Error(
					'safe_media_cleaner_error',
					__( 'Something went wrong on the server. Please try again.', 'rapid-media-reclaim' ),
					array(
						'status' => 500,
						'detail' => current_user_can( Plugin::capability() ) && defined( 'WP_DEBUG' ) && WP_DEBUG ? $e->getMessage() : null,
					)
				);
			}
			return is_wp_error( $result ) ? $result : new WP_REST_Response( $result );
		};
	}

	/**
	 * Attach current library totals to an operation result.
	 *
	 * @param array $result Result.
	 */
	private function with_summary( array $result ): array {
		$result['summary'] = Index::summary();
		return $result;
	}

	/**
	 * Define the REST attachment ID argument.
	 *
	 * @param bool $required Required.
	 * @param int  $limit Maximum request IDs.
	 */
	private function ids_arg( bool $required, int $limit = self::MAX_IDS ): array {
		return array(
			'type'              => 'array',
			'items'             => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'minItems'          => $required ? 1 : 0,
			'maxItems'          => $limit,
			'required'          => $required,
			'sanitize_callback' => static function ( $value ) use ( $limit ) {
				return array_slice( array_values( array_unique( array_filter( wp_parse_id_list( $value ) ) ) ), 0, $limit );
			},
			'validate_callback' => 'rest_validate_request_arg',
		);
	}

	/**
	 * Define supported REST media query arguments.
	 */
	private function query_args(): array {
		return array(
			'status'     => array(
				'type'    => 'string',
				'enum'    => Index::STATUSES,
				'default' => 'unused',
			),
			'type'       => array(
				'type'    => 'string',
				'enum'    => array_merge( array( '' ), Index::TYPES ),
				'default' => '',
			),
			'confidence' => array(
				'type'    => 'string',
				'enum'    => array_merge( array( '' ), Index::CONFIDENCES ),
				'default' => '',
			),
			'search'     => array(
				'type'              => 'string',
				'maxLength'         => 200,
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'orderby'    => array(
				'type'    => 'string',
				'enum'    => array( 'size', 'date', 'name' ),
				'default' => 'size',
			),
			'order'      => array(
				'type'    => 'string',
				'enum'    => array( 'asc', 'desc' ),
				'default' => 'desc',
			),
			'page'       => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 100000,
				'default' => 1,
			),
			'per_page'   => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 100,
				'default' => 60,
			),
		);
	}

	/**
	 * Normalize media query arguments from a REST request.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private function query_from( WP_REST_Request $request ): array {
		$args = array();
		foreach ( array( 'status', 'type', 'confidence', 'search', 'orderby', 'order', 'page', 'per_page' ) as $key ) {
			$args[ $key ] = $request[ $key ];
		}
		return $args;
	}
}
