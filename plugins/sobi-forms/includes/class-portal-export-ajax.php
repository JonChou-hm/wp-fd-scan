<?php
/**
 * Portal inbox export AJAX (#091) — session + ACL, reuses Export_Jobs.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Portal-auth export endpoints (wp_ajax + nopriv).
 */
final class Sobiforms_Portal_Export_Ajax {

	/**
	 * Register hooks.
	 */
	public static function init() {
		$actions = array(
			'sobiforms_portal_export_columns' => 'ajax_columns',
			'sobiforms_portal_export_count'   => 'ajax_count',
			'sobiforms_portal_export_start'   => 'ajax_start',
			'sobiforms_portal_export_status'  => 'ajax_status',
		);

		foreach ( $actions as $action => $method ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, $method ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( __CLASS__, $method ) );
		}

		add_action( 'wp_ajax_sobiforms_portal_export_download', array( __CLASS__, 'ajax_download' ) );
		add_action( 'wp_ajax_nopriv_sobiforms_portal_export_download', array( __CLASS__, 'ajax_download' ) );
	}

	/**
	 * Require portal viewer with export permission.
	 *
	 * @return Sobiforms_Portal_Actor
	 */
	private static function verify_portal_export_actor() {
		$actor = Sobiforms_Admin_Inbox_Ajax::verify_inbox_request();
		if ( ! $actor->is_portal_viewer() ) {
			wp_send_json_error( array( 'message' => __( 'Portal export is only available to portal viewers.', 'sobi-forms' ) ), 403 );
		}
		if ( ! $actor->can_export() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to export.', 'sobi-forms' ) ), 403 );
		}
		return $actor;
	}

	/**
	 * @param Sobiforms_Portal_Actor $actor Actor.
	 * @param int                    $form_id Form ID.
	 */
	private static function require_form_access( $actor, $form_id ) {
		$form_id = absint( $form_id );
		if ( $form_id < 1 || ! $actor->can_access_form( $form_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'sobi-forms' ) ), 403 );
		}
	}

	/**
	 * Parse Settings-style export filters from POST.
	 *
	 * @return array{filter_args: array<string, mixed>, form_id: int}
	 */
	private static function parse_export_post() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in verify_portal_export_actor().
		$bucket = array();

		if ( isset( $_POST['sobiforms_form_id'] ) ) {
			$bucket['sobiforms_form_id'] = absint( wp_unslash( $_POST['sobiforms_form_id'] ) );
		}

		$view = isset( $_POST['sobiforms_export_view'] )
			? sanitize_key( wp_unslash( $_POST['sobiforms_export_view'] ) )
			: 'all';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		switch ( $view ) {
			case 'unread':
				$bucket['unread'] = '1';
				break;
			case 'read':
				$bucket['read'] = '1';
				break;
			case 'starred':
				$bucket['starred'] = '1';
				break;
		}

		$filter_args = Sobiforms_Admin::parse_inbox_filter_args( $bucket );
		$form_id     = isset( $filter_args['sobiforms_form_id'] ) ? absint( $filter_args['sobiforms_form_id'] ) : 0;

		return array(
			'filter_args' => $filter_args,
			'form_id'     => $form_id,
		);
	}

	/**
	 * AJAX — column catalog.
	 */
	public static function ajax_columns() {
		$actor = self::verify_portal_export_actor();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$form_id = isset( $_POST['sobiforms_form_id'] ) ? absint( wp_unslash( $_POST['sobiforms_form_id'] ) ) : 0;
		self::require_form_access( $actor, $form_id );

		$form = Sobiforms_Form_Repository::get_by_id( $form_id );
		if ( ! $form || ! Sobiforms_Form_Repository::form_saves_submissions( $form ) ) {
			wp_send_json_error( array( 'message' => __( 'Form not found or does not store submissions.', 'sobi-forms' ) ), 400 );
		}

		$columns = array();
		foreach ( Sobiforms_Export_Csv::get_pickable_columns( $form ) as $col ) {
			$columns[] = array(
				'key'   => (string) ( $col['key'] ?? '' ),
				'label' => (string) ( $col['label'] ?? '' ),
				'kind'  => (string) ( $col['kind'] ?? 'field' ),
			);
		}

		wp_send_json_success( array( 'columns' => $columns ) );
	}

	/**
	 * AJAX — row count preview.
	 */
	public static function ajax_count() {
		$actor  = self::verify_portal_export_actor();
		$parsed = self::parse_export_post();
		self::require_form_access( $actor, $parsed['form_id'] );

		if ( $parsed['form_id'] < 1 ) {
			wp_send_json_success( array( 'count' => 0 ) );
		}

		$state = Sobiforms_Admin::get_inbox_filter_state( $parsed['filter_args'] );
		$count = Sobiforms_Submission_Store::count_filtered(
			$parsed['form_id'],
			$state['search'],
			$state['unread_only'],
			$state['starred_only'],
			$state['spam_only'],
			$state['read_only'],
			$state['not_starred_only'],
			$state['trashed_only'],
			$state['tag_id']
		);

		wp_send_json_success( array( 'count' => $count ) );
	}

	/**
	 * AJAX — start export job (no email notify).
	 */
	public static function ajax_start() {
		$actor  = self::verify_portal_export_actor();
		$parsed = self::parse_export_post();
		self::require_form_access( $actor, $parsed['form_id'] );

		if ( $parsed['form_id'] < 1 ) {
			wp_send_json_error( array( 'message' => __( 'Select a form to export.', 'sobi-forms' ) ), 400 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$format = isset( $_POST['sobiforms_export_format'] )
			? Sobiforms_Export_Jobs::sanitize_format( sanitize_text_field( wp_unslash( $_POST['sobiforms_export_format'] ) ) )
			: Sobiforms_Export_Jobs::FORMAT_CSV;

		$column_keys = null;
		if ( isset( $_POST['columns'] ) ) {
			$raw = wp_unslash( $_POST['columns'] );
			if ( is_string( $raw ) ) {
				$decoded = json_decode( $raw, true );
				$raw     = is_array( $decoded ) ? $decoded : array();
			}
			if ( ! is_array( $raw ) ) {
				$raw = array();
			}
			// Present (including []) means custom selection — never coerce empty to “all”.
			$column_keys = array_map( 'strval', $raw );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$job_id = Sobiforms_Export_Jobs::create(
			0,
			$parsed['form_id'],
			$parsed['filter_args'],
			false,
			$format,
			$column_keys,
			$actor->get_email()
		);

		if ( is_wp_error( $job_id ) ) {
			wp_send_json_error( array( 'message' => $job_id->get_error_message() ), 400 );
		}
		if ( ! $job_id ) {
			wp_send_json_error( array( 'message' => __( 'Could not start export.', 'sobi-forms' ) ), 400 );
		}

		$job = Sobiforms_Export_Jobs::get( (int) $job_id );
		wp_send_json_success(
			array(
				'job' => $job ? Sobiforms_Export_Jobs::serialize_for_portal( $job ) : array( 'id' => (int) $job_id, 'status' => 'pending' ),
			)
		);
	}

	/**
	 * AJAX — poll current job status.
	 */
	public static function ajax_status() {
		$actor = self::verify_portal_export_actor();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$job_id = isset( $_POST['job_id'] ) ? absint( wp_unslash( $_POST['job_id'] ) ) : 0;
		$job    = $job_id ? Sobiforms_Export_Jobs::get( $job_id ) : null;

		if ( ! $job || ! Sobiforms_Export_Jobs::portal_actor_owns_job( $job, $actor ) ) {
			wp_send_json_error( array( 'message' => __( 'Export not found.', 'sobi-forms' ) ), 404 );
		}

		wp_send_json_success( array( 'job' => Sobiforms_Export_Jobs::serialize_for_portal( $job ) ) );
	}

	/**
	 * Download ready export for portal viewer (GET).
	 */
	public static function ajax_download() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- check_ajax_referer below.
		$job_id = isset( $_GET['job_id'] ) ? absint( wp_unslash( $_GET['job_id'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! $job_id ) {
			wp_die( esc_html__( 'Invalid download request.', 'sobi-forms' ), 400 );
		}

		check_ajax_referer( 'sobiforms_portal_export_download_' . $job_id );

		$actor = Sobiforms_Inbox_Actor::current();
		if ( ! $actor || ! $actor->is_portal_viewer() || ! $actor->can_export() ) {
			wp_die( esc_html__( 'You do not have permission to download exports.', 'sobi-forms' ), 403 );
		}

		$job = Sobiforms_Export_Jobs::get( $job_id );
		if ( ! $job || ! Sobiforms_Export_Jobs::portal_actor_owns_job( $job, $actor ) ) {
			wp_die( esc_html__( 'Export not found.', 'sobi-forms' ), 404 );
		}

		Sobiforms_Export_Jobs::stream_authorized_job_file( $job_id );
	}
}
