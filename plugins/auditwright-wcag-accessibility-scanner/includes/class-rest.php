<?php
/**
 * REST endpoints driving the browser-side scanner.
 *
 * @package Auditwright
 */

namespace Auditwright;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the scan API.
 */
class Rest {

	const NAMESPACE = 'auditwright/v1';

	/**
	 * Hook registration.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Only administrators may scan or read results.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Register routes.
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/targets',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_targets' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/run',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'start_run' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/run/finish',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'finish_run' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/results',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'save_results' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/ignore',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'set_ignore' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'fingerprint' => array(
						'type'     => 'string',
						'required' => true,
					),
					'reason'      => array(
						'type'        => 'string',
						'description' => 'One of the ignore reasons, or an empty string to restore the finding.',
						'default'     => '',
					),
					'note'        => array( 'type' => 'string' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/reset',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reset' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
	}

	/**
	 * The URLs to scan.
	 *
	 * Free tier is posts and pages. Custom post types are a Pro feature,
	 * mirroring where the category's paywall already sits.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_targets() {
		/**
		 * Which post types the scan covers.
		 *
		 * Posts and pages here. Pro extends this to WooCommerce products and
		 * any other public type.
		 *
		 * @param string[] $post_types Post type slugs.
		 */
		$post_types = apply_filters( 'auditwright_scan_post_types', array( 'post', 'page' ) );

		$query = new \WP_Query(
			array(
				'post_type'              => array_map( 'sanitize_key', (array) $post_types ),
				'post_status'            => 'publish',
				// Must not be a fixed cap. A 202-page test site silently lost
				// its last two pages at 200, and a scan that quietly skips
				// content is worse than one that refuses to run.
				'posts_per_page'         => -1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$targets = array();

		foreach ( $query->posts as $post ) {
			$targets[] = array(
				'post_id' => (int) $post->ID,
				'title'   => get_the_title( $post ),
				'url'     => add_query_arg( 'auditwright_scan', '1', get_permalink( $post ) ),
				'type'    => $post->post_type,
			);
		}

		return rest_ensure_response( array( 'targets' => $targets ) );
	}

	/**
	 * Open a scan run.
	 *
	 * @return \WP_REST_Response
	 */
	public function start_run() {
		return rest_ensure_response( array( 'run_id' => Database::start_run() ) );
	}

	/**
	 * Close a scan run and roll up its totals.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function finish_run( $request ) {
		$run_id = absint( $request->get_param( 'run_id' ) );

		if ( ! $run_id ) {
			return new \WP_Error( 'auditwright_bad_run', __( 'Missing run ID.', 'auditwright-wcag-accessibility-scanner' ), array( 'status' => 400 ) );
		}

		Database::finish_run( $run_id );

		/**
		 * Fires once a whole scan run has completed.
		 *
		 * @param int $run_id Completed run.
		 */
		do_action( 'auditwright_run_finished', $run_id );

		return rest_ensure_response( array( 'finished' => true, 'run_id' => $run_id ) );
	}

	/**
	 * Persist one page's results.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_results( $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		$run_id  = absint( $request->get_param( 'run_id' ) );
		$url     = esc_url_raw( (string) $request->get_param( 'url' ) );
		$status  = sanitize_key( (string) $request->get_param( 'status' ) );
		$raw     = $request->get_param( 'issues' );

		if ( ! $post_id ) {
			return new \WP_Error( 'auditwright_bad_post', __( 'Missing post ID.', 'auditwright-wcag-accessibility-scanner' ), array( 'status' => 400 ) );
		}

		$issues = array();

		if ( is_array( $raw ) ) {
			foreach ( $raw as $issue ) {
				$issues[] = array(
					'rule_id'   => sanitize_key( (string) ( $issue['rule_id'] ?? '' ) ),
					'impact'    => sanitize_key( (string) ( $issue['impact'] ?? '' ) ),
					'wcag_tags' => sanitize_text_field( (string) ( $issue['wcag_tags'] ?? '' ) ),
					'help'      => self::sanitize_prose( $issue['help'] ?? '', 500 ),
					'help_url'  => esc_url_raw( (string) ( $issue['help_url'] ?? '' ) ),
					'target'    => self::sanitize_prose( $issue['target'] ?? '', 500 ),
					'html'      => self::sanitize_prose( $issue['html'] ?? '', 500 ),
					// axe "incomplete" results are questions, not verdicts. They
					// are stored, shown separately, and never counted as failures.
					'needs_review' => ! empty( $issue['needs_review'] ),
				);
			}
		}

		$scan_id = Database::save_result(
			$post_id,
			$url,
			array(
				'issues'     => $issues,
				'passes'     => absint( $request->get_param( 'passes' ) ),
				'incomplete' => absint( $request->get_param( 'incomplete' ) ),
				'status'     => $status ? $status : 'complete',
			),
			$run_id
		);

		/**
		 * Fires after a page's results are stored.
		 *
		 * Pro uses this to clear the "scan due" flag once work has actually
		 * happened, rather than when the reminder was sent.
		 *
		 * @param int $post_id Scanned post ID.
		 * @param int $scan_id Stored scan row ID.
		 */
		do_action( 'auditwright_results_saved', $post_id, $scan_id );

		return rest_ensure_response(
			array(
				'saved'   => true,
				'scan_id' => $scan_id,
				'issues'  => count( $issues ),
			)
		);
	}

	/**
	 * Clean a value that is displayed as plain text but legitimately contains
	 * angle brackets.
	 *
	 * sanitize_text_field() cannot be used here. axe help strings talk *about*
	 * elements ("<ul> and <ol> must only directly contain <li>...") and the
	 * offending-markup snippet is the single most useful field in a report.
	 * Stripping tags destroys both. These values are never rendered as markup,
	 * they are escaped with esc_html() at every output site, so the correct
	 * treatment is to store the characters intact and escape on output.
	 *
	 * @param mixed $value  Raw value.
	 * @param int   $length Maximum stored length.
	 * @return string
	 */
	private static function sanitize_prose( $value, $length ) {
		$value = (string) $value;
		$value = wp_check_invalid_utf8( $value );
		$value = preg_replace( '/[\r\n\t]+/', ' ', $value );
		$value = trim( preg_replace( '/\s{2,}/', ' ', $value ) );

		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $length ) : substr( $value, 0, $length );
	}

	/**
	 * Set a finding aside, or bring it back.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function set_ignore( $request ) {
		$fingerprint = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $request->get_param( 'fingerprint' ) ) );
		$reason      = sanitize_key( (string) $request->get_param( 'reason' ) );
		$note        = self::sanitize_prose( $request->get_param( 'note' ) ?? '', 300 );

		if ( 32 !== strlen( $fingerprint ) ) {
			return new \WP_Error( 'auditwright_bad_fingerprint', __( 'Unknown finding.', 'auditwright-wcag-accessibility-scanner' ), array( 'status' => 400 ) );
		}

		if ( '' === $reason ) {
			Database::remove_ignore( $fingerprint );

			return rest_ensure_response(
				array(
					'fingerprint' => $fingerprint,
					'reason'      => '',
					'summary'     => Database::get_scoped_summary(),
				)
			);
		}

		if ( ! Database::add_ignore( $fingerprint, $reason, $note ) ) {
			return new \WP_Error( 'auditwright_bad_reason', __( 'That is not a reason Auditwright recognises.', 'auditwright-wcag-accessibility-scanner' ), array( 'status' => 400 ) );
		}

		return rest_ensure_response(
			array(
				'fingerprint' => $fingerprint,
				'reason'      => $reason,
				'summary'     => Database::get_scoped_summary(),
			)
		);
	}

	/**
	 * Clear stored results.
	 *
	 * @return \WP_REST_Response
	 */
	public function reset() {
		Database::reset();
		return rest_ensure_response( array( 'reset' => true ) );
	}
}
