<?php
/**
 * Admin scan and export handlers.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles scan execution and report export requests.
 */
final class Content_Visibility_Admin_Scan {

	public static function init(): void {
		add_action( 'admin_post_content_visibility_export_report', array( self::class, 'handle_export_report' ) );
		add_action( 'wp_ajax_content_visibility_scan_start', array( self::class, 'handle_ajax_start' ) );
		add_action( 'wp_ajax_content_visibility_scan_continue', array( self::class, 'handle_ajax_continue' ) );
		add_action( 'wp_ajax_content_visibility_scan_restart', array( self::class, 'handle_ajax_restart' ) );
		add_action( 'wp_ajax_content_visibility_scan_batch', array( self::class, 'handle_ajax_batch' ) );
		add_action( 'wp_ajax_content_visibility_scan_cancel', array( self::class, 'handle_ajax_cancel' ) );
	}

	public static function handle_ajax_start(): void {
		self::assert_permissions();
		check_ajax_referer( 'content_visibility_scan', 'nonce' );

		$result = Content_Visibility_Scanner::start_scan( false );
		self::send_ajax_result( $result );
	}

	public static function handle_ajax_continue(): void {
		self::assert_permissions();
		check_ajax_referer( 'content_visibility_scan', 'nonce' );

		$result = Content_Visibility_Scanner::continue_scan();
		self::send_ajax_result( $result );
	}

	public static function handle_ajax_restart(): void {
		self::assert_permissions();
		check_ajax_referer( 'content_visibility_scan', 'nonce' );

		$result = Content_Visibility_Scanner::restart_scan();
		self::send_ajax_result( $result );
	}

	public static function handle_ajax_batch(): void {
		self::assert_permissions();
		check_ajax_referer( 'content_visibility_scan', 'nonce' );

		$result = Content_Visibility_Scanner::process_next_batch();
		self::send_ajax_result( $result );
	}

	public static function handle_ajax_cancel(): void {
		self::assert_permissions();
		check_ajax_referer( 'content_visibility_scan', 'nonce' );

		$result = Content_Visibility_Scanner::cancel_scan();
		self::send_ajax_result( $result );
	}

	/**
	 * @param array<string, mixed> $result Scan step result.
	 */
	private static function send_ajax_result( array $result ): void {
		wp_send_json_success(
			array(
				'complete'  => ! empty( $result['complete'] ),
				'cancelled' => ! empty( $result['cancelled'] ),
				'blocked'   => ! empty( $result['blocked'] ),
				'message'   => isset( $result['message'] ) ? (string) $result['message'] : '',
				'progress'  => $result['progress'] ?? array(),
				'status'    => $result['status'] ?? Content_Visibility_Scanner::get_status(),
				'report'   => $result['report'] ?? null,
			)
		);
	}

	public static function handle_export_report(): void {
		self::assert_permissions();
		check_admin_referer( 'content_visibility_export_report' );

		$report = Content_Visibility_Scan_Results::get();
		if ( null === $report ) {
			self::redirect_with_notice(
				'export_failed',
				__( 'No scan report is available to export yet.', 'content-publicity' ),
				'error'
			);
		}

		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( (string) $_GET['format'] ) ) : 'json';
		if ( 'csv' === $format ) {
			self::export_csv( $report );
		}

		self::export_json( $report );
	}

	private static function assert_permissions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'content-publicity' ) );
		}
	}

	/**
	 * @param array<string, mixed> $report Scan report.
	 */
	private static function export_json( array $report ): void {
		$plan = Content_Visibility_AI_Improvement_Plan::get_for_export();
		if ( null !== $plan ) {
			$report['ai_improvement_plan'] = $plan;
		}

		$report['ai_readable_files'] = Content_Visibility_AI_Readable_Files::get_export_data();

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header(
			'Content-Disposition: attachment; filename="content-visibility-report-' . gmdate( 'Y-m-d-His' ) . '.json"'
		);

		echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * @param array<string, mixed> $report Scan report.
	 */
	private static function export_csv( array $report ): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header(
			'Content-Disposition: attachment; filename="content-visibility-report-' . gmdate( 'Y-m-d-His' ) . '.csv"'
		);

		$output = fopen( 'php://output', 'w' );
		if ( false === $output ) {
			wp_die( esc_html__( 'Unable to export the report.', 'content-publicity' ) );
		}

		fputcsv(
			$output,
			array( 'id', 'flag', 'category', 'severity', 'title', 'description', 'source' ),
			',',
			'"',
			''
		);

		$findings = isset( $report['findings'] ) && is_array( $report['findings'] ) ? $report['findings'] : array();
		foreach ( $findings as $finding ) {
			fputcsv(
				$output,
				array(
					$finding['id'] ?? '',
					$finding['flag'] ?? '',
					$finding['category'] ?? '',
					$finding['severity'] ?? '',
					$finding['title'] ?? '',
					$finding['description'] ?? '',
					$finding['source'] ?? 'heuristic',
				),
				',',
				'"',
				''
			);
		}

		exit;
	}

	private static function redirect_with_notice( string $code, string $message, string $type = 'success' ): void {
		add_settings_error( 'content_visibility', $code, $message, $type );
		set_transient(
			'content_visibility_settings_errors',
			get_settings_errors( 'content_visibility' ),
			30
		);

		wp_safe_redirect( admin_url( 'admin.php?page=content-publicity' ) );
		exit;
	}
}
