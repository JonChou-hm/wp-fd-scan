<?php
/**
 * WordPress Admin Controller for Naqla Store Migrator for Salla and Zid.
 *
 * @package NaqlaSallaZid\Admin
 */

declare(strict_types=1);

namespace NaqlaSallaZid\Admin;

use NaqlaSallaZid\Core\Database;
use NaqlaSallaZid\Core\I18n;
use NaqlaSallaZid\Core\Plugin;
use NaqlaSallaZid\Core\ReadinessChecker;
use NaqlaSallaZid\Core\Settings;
use NaqlaSallaZid\Migrator\MigrationEngine;
use NaqlaSallaZid\SEO\RedirectManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AdminController {

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_handle_downloads' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect_on_activation' ) );
		add_filter( 'plugin_action_links_' . NAQLA_SZ_BASENAME, array( __CLASS__, 'plugin_action_links' ) );

		$ajax_actions = array(
			'naqla_sz_upload_stage',
			'naqla_sz_start_batch',
			'naqla_sz_process_chunk',
			'naqla_sz_rollback_batch',
			'naqla_sz_scan_sitemap',
			'naqla_sz_add_redirect',
			'naqla_sz_delete_redirect',
			'naqla_sz_save_settings',
			'naqla_sz_import_settings',
			'naqla_sz_purge_logs',
		);

		foreach ( $ajax_actions as $action ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, 'ajax_' . substr( $action, strlen( 'naqla_sz_' ) ) ) );
		}
	}

	public static function capability(): string {
		return (string) apply_filters( 'naqla_sz_manage_capability', 'manage_woocommerce' );
	}

	private static function can_manage(): bool {
		return current_user_can( self::capability() ) || current_user_can( 'manage_options' );
	}

	/**
	 * @param array<int, string> $links Links.
	 * @return array<int, string>
	 */
	public static function plugin_action_links( array $links ): array {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=naqla-for-salla-zid' ) ) . '">' . esc_html( __( 'Open Migrator', 'naqla-for-salla-zid' ) ) . '</a>'
		);
		return $links;
	}

	public static function maybe_redirect_on_activation(): void {
		if ( ! get_transient( 'naqla_sz_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'naqla_sz_activation_redirect' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( is_network_admin() || isset( $_GET['activate-multi'] ) || wp_doing_ajax() ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=naqla-for-salla-zid' ) );
		exit;
	}

	public static function register_menu(): void {
		$cap = current_user_can( self::capability() ) ? self::capability() : 'manage_options';

		add_menu_page(
			__( 'Naqla for Salla & Zid', 'naqla-for-salla-zid' ),
			__( 'Naqla Salla & Zid', 'naqla-for-salla-zid' ),
			$cap,
			'naqla-for-salla-zid',
			array( __CLASS__, 'render_page' ),
			'dashicons-store',
			58
		);

		$subpages = array(
			'dashboard' => __( 'Dashboard', 'naqla-for-salla-zid' ),
			'products'  => __( 'Products Importer', 'naqla-for-salla-zid' ),
			'orders'    => __( 'Orders, Customers & Coupons', 'naqla-for-salla-zid' ),
			'redirects' => __( 'SEO 301 & Sitemap', 'naqla-for-salla-zid' ),
			'logs'      => __( 'Batches & Rollback', 'naqla-for-salla-zid' ),
			'settings'  => __( 'Readiness & Settings', 'naqla-for-salla-zid' ),
		);

		foreach ( $subpages as $slug => $label ) {
			$menu_slug = ( 'dashboard' === $slug ) ? 'naqla-for-salla-zid' : 'naqla-for-salla-zid&tab=' . $slug;
			add_submenu_page(
				'naqla-for-salla-zid',
				__( 'Naqla Salla & Zid', 'naqla-for-salla-zid' ) . ' — ' . $label,
				$label,
				$cap,
				$menu_slug,
				array( __CLASS__, 'render_page' )
			);
		}
	}

	public static function enqueue_assets( string $hook_suffix ): void {
		if ( ! str_contains( $hook_suffix, 'naqla-for-salla-zid' ) ) {
			return;
		}

		$is_rtl = I18n::is_rtl();

		wp_enqueue_style( 'naqla-sz-admin', NAQLA_SZ_URL . 'assets/css/naqla-sz-admin.css', array(), NAQLA_SZ_VERSION );
		if ( $is_rtl ) {
			wp_enqueue_style( 'naqla-sz-admin-rtl', NAQLA_SZ_URL . 'assets/css/naqla-sz-admin-rtl.css', array( 'naqla-sz-admin' ), NAQLA_SZ_VERSION );
		}

		wp_enqueue_script( 'naqla-sz-admin', NAQLA_SZ_URL . 'assets/js/naqla-sz-admin.js', array(), NAQLA_SZ_VERSION, true );

		wp_localize_script(
			'naqla-sz-admin',
			'NAQLA_SZ_ADMIN',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'naqla_sz_admin_nonce' ),
				'isRtl'   => $is_rtl,
				'i18n'    => array(
					'analyzing'       => __( 'Analyzing file & healing Arabic encoding...', 'naqla-for-salla-zid' ),
					'importing'       => __( 'Importing batch...', 'naqla-for-salla-zid' ),
					'completed'       => __( 'Import completed successfully!', 'naqla-for-salla-zid' ),
					'saved'           => __( 'Settings saved successfully.', 'naqla-for-salla-zid' ),
					'scanning'        => __( 'Scanning sitemap & matching URLs...', 'naqla-for-salla-zid' ),
					'error'           => __( 'An error occurred. Please check the file or logs.', 'naqla-for-salla-zid' ),
					'confirmRollback' => __( 'Are you sure you want to roll back and permanently delete all items imported in this batch?', 'naqla-for-salla-zid' ),
					'confirmPurge'    => __( 'Clear all diagnostic logs?', 'naqla-for-salla-zid' ),
				),
			)
		);
	}

	public static function render_page(): void {
		if ( ! self::can_manage() ) {
			wp_die( esc_html( __( 'You do not have permission to access this page.', 'naqla-for-salla-zid' ) ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'dashboard';
		$allowed = array( 'dashboard', 'products', 'orders', 'redirects', 'logs', 'settings' );
		if ( ! in_array( $tab, $allowed, true ) ) {
			$tab = 'dashboard';
		}

		$settings  = Settings::get_all();
		$stats     = Database::get_stats();
		$readiness = ReadinessChecker::audit();
		$is_rtl    = I18n::is_rtl();
		$wc_active = Plugin::is_woocommerce_active();

		require NAQLA_SZ_DIR . 'includes/Admin/Views/layout.php';
	}

	public static function maybe_handle_downloads(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['naqla_sz_download'] ) ) {
			return;
		}
		if ( ! self::can_manage() ) {
			wp_die( 'Forbidden', 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'naqla_sz_download_nonce' ) ) {
			wp_die( 'Invalid security token', 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type = sanitize_key( wp_unslash( (string) $_GET['naqla_sz_download'] ) );

		if ( 'sample_salla' === $type ) {
			MigrationEngine::stream_sample_csv( 'salla' );
			exit;
		}
		if ( 'sample_zid' === $type ) {
			MigrationEngine::stream_sample_csv( 'zid' );
			exit;
		}
		if ( 'redirects_rankmath' === $type ) {
			RedirectManager::stream_csv( 'rankmath' );
			exit;
		}
		if ( 'redirects_csv' === $type ) {
			RedirectManager::stream_csv( 'standard' );
			exit;
		}
		if ( 'settings_json' === $type ) {
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="naqla-salla-zid-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
			echo Settings::export_json(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}
		if ( 'logs_csv' === $type ) {
			self::stream_logs_csv();
			exit;
		}
	}

	private static function stream_logs_csv(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, batch_id, platform, level, entity_type, message, created_at FROM %i ORDER BY id DESC LIMIT 1000', Database::table( 'logs' ) ),
			ARRAY_A
		);

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="naqla-salla-zid-logs-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo "\xEF\xBB\xBF";
		$out = fopen( 'php://output', 'w' );
		if ( $out ) {
			fputcsv( $out, array( 'ID', 'Batch', 'Platform', 'Level', 'Entity', 'Message', 'Date (UTC)' ) );
			if ( is_array( $rows ) ) {
				foreach ( $rows as $r ) {
					fputcsv( $out, $r );
				}
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $out );
		}
	}

	/**
	 * Handle CSV/XLSX file upload, Arabic encoding repair, platform detection, and preview staging.
	 */
	public static function ajax_upload_stage(): void {
		check_ajax_referer( 'naqla_sz_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-for-salla-zid' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( empty( $_FILES['file'] ) || empty( $_FILES['file']['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Please select a .xlsx or .csv file exported from Salla or Zid.', 'naqla-for-salla-zid' ) ) );
		}

		$orig_name = isset( $_FILES['file']['name'] ) ? sanitize_file_name( wp_unslash( (string) $_FILES['file']['name'] ) ) : 'export.csv';
		$ext       = strtolower( pathinfo( $orig_name, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'csv', 'xlsx', 'tsv', 'txt' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Only .xlsx and .csv export files are supported.', 'naqla-for-salla-zid' ) ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$tmp_path = (string) $_FILES['file']['tmp_name'];
		if ( ! is_uploaded_file( $tmp_path ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid file upload.', 'naqla-for-salla-zid' ) ) );
		}
		$entity  = isset( $_POST['entity_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['entity_type'] ) ) : 'products';
		$platform = isset( $_POST['platform'] ) ? sanitize_key( wp_unslash( (string) $_POST['platform'] ) ) : 'auto';

		$staged = MigrationEngine::stage_file( $tmp_path, $orig_name, $entity, $platform );
		if ( $staged['ok'] ) {
			wp_send_json_success( $staged );
		}
		wp_send_json_error( $staged );
	}

	public static function ajax_start_batch(): void {
		check_ajax_referer( 'naqla_sz_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-for-salla-zid' ) ), 403 );
		}

		$job_id   = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['job_id'] ) ) : '';
		$platform = isset( $_POST['platform'] ) ? sanitize_key( wp_unslash( (string) $_POST['platform'] ) ) : 'salla';
		$dry_run  = isset( $_POST['dry_run'] ) && '1' === sanitize_text_field( wp_unslash( (string) $_POST['dry_run'] ) );
		$map_raw  = isset( $_POST['mapping'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['mapping'] ) ) : '';
		$map      = self::sanitize_mapping( '' !== $map_raw ? json_decode( $map_raw, true ) : array() );

		$res = MigrationEngine::start_batch_from_job( $job_id, $platform, $map, $dry_run );
		if ( $res['ok'] ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( $res );
	}

	/**
	 * Sanitize a decoded column-mapping payload: field keys => source column names.
	 *
	 * @param mixed $map Decoded JSON.
	 * @return array<string, string>
	 */
	private static function sanitize_mapping( $map ): array {
		$clean = array();
		if ( ! is_array( $map ) ) {
			return $clean;
		}
		foreach ( $map as $field => $column ) {
			if ( ! is_string( $field ) || ! is_scalar( $column ) ) {
				continue;
			}
			$key = sanitize_key( $field );
			if ( '' === $key ) {
				continue;
			}
			$clean[ $key ] = sanitize_text_field( (string) $column );
		}
		return $clean;
	}

	public static function ajax_process_chunk(): void {
		check_ajax_referer( 'naqla_sz_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-for-salla-zid' ) ), 403 );
		}

		$batch_id = isset( $_POST['batch_id'] ) ? absint( wp_unslash( $_POST['batch_id'] ) ) : 0;
		$job_id   = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['job_id'] ) ) : '';
		$offset   = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;

		$res = MigrationEngine::process_chunk( $batch_id, $job_id, $offset );
		if ( $res['ok'] ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( $res );
	}

	public static function ajax_rollback_batch(): void {
		check_ajax_referer( 'naqla_sz_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-for-salla-zid' ) ), 403 );
		}

		$batch_id = isset( $_POST['batch_id'] ) ? absint( wp_unslash( $_POST['batch_id'] ) ) : 0;
		$res      = MigrationEngine::rollback_batch( $batch_id );
		if ( ! empty( $res['ok'] ) ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( array( 'message' => __( 'Invalid batch ID.', 'naqla-for-salla-zid' ) ) );
	}

	public static function ajax_scan_sitemap(): void {
		check_ajax_referer( 'naqla_sz_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-for-salla-zid' ) ), 403 );
		}

		$url      = isset( $_POST['sitemap_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['sitemap_url'] ) ) : '';
		$platform = isset( $_POST['platform'] ) ? sanitize_key( wp_unslash( (string) $_POST['platform'] ) ) : 'salla';

		$res = RedirectManager::scan_sitemap_and_match( $url, $platform );
		if ( $res['ok'] ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( $res );
	}

	public static function ajax_add_redirect(): void {
		check_ajax_referer( 'naqla_sz_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-for-salla-zid' ) ), 403 );
		}

		$source   = isset( $_POST['source_path'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['source_path'] ) ) : '';
		$target   = isset( $_POST['target_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['target_url'] ) ) : '';
		$platform = isset( $_POST['platform'] ) ? sanitize_key( wp_unslash( (string) $_POST['platform'] ) ) : 'salla';
		$code     = isset( $_POST['status_code'] ) ? absint( wp_unslash( $_POST['status_code'] ) ) : 301;

		$id = RedirectManager::register( $source, $target, $platform, 'manual', 0, 0, in_array( $code, array( 301, 302, 307 ), true ) ? $code : 301 );
		if ( $id > 0 ) {
			wp_send_json_success( array( 'id' => $id, 'message' => __( 'Redirect saved successfully.', 'naqla-for-salla-zid' ) ) );
		}
		wp_send_json_error( array( 'message' => __( 'Please enter a valid source path and target URL.', 'naqla-for-salla-zid' ) ) );
	}

	public static function ajax_delete_redirect(): void {
		check_ajax_referer( 'naqla_sz_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-for-salla-zid' ) ), 403 );
		}

		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		wp_send_json_success( array( 'deleted' => RedirectManager::delete( $id ) ) );
	}

	public static function ajax_save_settings(): void {
		check_ajax_referer( 'naqla_sz_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-for-salla-zid' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded and strictly sanitized field-by-field in Settings::update().
		$raw_json = isset( $_POST['payload'] ) ? wp_unslash( (string) $_POST['payload'] ) : '';
		$raw      = '' !== $raw_json ? json_decode( $raw_json, true ) : array();
		if ( ! is_array( $raw ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid settings payload.', 'naqla-for-salla-zid' ) ) );
		}

		$saved = Settings::update( $raw );
		wp_send_json_success( array( 'message' => __( 'Settings saved successfully.', 'naqla-for-salla-zid' ), 'settings' => $saved ) );
	}

	public static function ajax_import_settings(): void {
		check_ajax_referer( 'naqla_sz_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-for-salla-zid' ) ), 403 );
		}

		$json = isset( $_POST['json'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['json'] ) ) : '';
		$res  = Settings::import_json( $json );
		if ( $res['ok'] ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( $res );
	}

	public static function ajax_purge_logs(): void {
		check_ajax_referer( 'naqla_sz_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-for-salla-zid' ) ), 403 );
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', Database::table( 'logs' ) ) );
		wp_send_json_success( array( 'message' => __( 'Logs cleared successfully.', 'naqla-for-salla-zid' ) ) );
	}
}
