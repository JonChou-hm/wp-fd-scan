<?php
namespace BasisRedirects\Admin\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use function add_action;
use function current_user_can;
use function check_admin_referer;
use function sanitize_text_field;
use function wp_unslash;
use function nocache_headers;
use function admin_url;
use function add_query_arg;
use function wp_safe_redirect;
use function wp_die;




use BasisRedirects\Admin\Admin;
use BasisRedirects\Model\RedirectRepository;
use BasisRedirects\Model\LogRepository;

class ImportExportController {

	private RedirectRepository $repo;
	private LogRepository $logs;

	public function __construct() {
		$this->repo = new RedirectRepository();
		$this->logs = new LogRepository();
	}

	public function register(): void {
		\add_action( 'admin_post_basis_redirects_export', array( $this, 'handle_export' ) );
		\add_action( 'admin_post_basis_redirects_import', array( $this, 'handle_import' ) );
		\add_action( 'admin_post_basis_redirects_export_logs', array( $this, 'handle_export_logs' ) );
	}

	public function handle_export(): void {
		if ( ! \current_user_can( Admin::CAPABILITY ) ) {
			\wp_die( \esc_html__( 'Forbidden', 'basis-redirects' ) );
		}
		\check_admin_referer( 'basis_redirects_export' );

		$args = array();
		foreach ( array( 'enabled', 'match_type', 'status_code', 's' ) as $k ) {
			if ( isset( $_GET[ $k ] ) && $_GET[ $k ] !== '' ) {
				$args[ $k ] = \sanitize_text_field( \wp_unslash( $_GET[ $k ] ) );
			}
		}

		$rows = $this->repo->list(
			$args + array(
				'orderby' => 'id',
				'order'   => 'ASC',
			),
			PHP_INT_MAX,
			1
		);

		\nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="basis-redirects-export.csv"' );
		$out     = fopen( 'php://output', 'w' );
		$headers = array( 'id', 'source', 'target', 'match_type', 'regex_pattern', 'status_code', 'priority', 'enabled', 'notes', 'start_at', 'end_at', 'recurrence_days', 'recurrence_start', 'recurrence_end', 'cond_device', 'cond_ua_regex', 'cond_countries', 'hits', 'last_hit', 'created_at', 'updated_at' );
		fputcsv( $out, $headers );
		foreach ( $rows as $r ) {
			$line = array();
			foreach ( $headers as $h ) {
				$line[] = $r[ $h ] ?? ''; }
			fputcsv( $out, $line );
		}
		exit;
	}

	public function handle_export_logs(): void {
		if ( ! \current_user_can( Admin::CAPABILITY ) ) {
			\wp_die( \esc_html__( 'Forbidden', 'basis-redirects' ) );
		}
		\check_admin_referer( 'basis_redirects_export_logs' );
		$args = array();
		if ( ! empty( $_GET['status_code'] ) ) {
			$args['status_code'] = (int) $_GET['status_code'];
		}
		if ( ! empty( $_GET['q'] ) ) {
			$args['q'] = \sanitize_text_field( \wp_unslash( $_GET['q'] ) );
		}
		$rows = $this->logs->recent( $args, 5000, 1 );
		\nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="basis-redirects-logs.csv"' );
		$out     = fopen( 'php://output', 'w' );
		$headers = array( 'id', 'redirect_id', 'source_url', 'dest_url', 'status_code', 'referrer', 'user_agent', 'created_at' );
		fputcsv( $out, $headers );
		foreach ( $rows as $r ) {
			$line = array();
			foreach ( $headers as $h ) {
				$line[] = $r[ $h ] ?? ''; }
			fputcsv( $out, $line );
		}
		exit;
	}

	public function handle_import(): void {
		if ( ! \current_user_can( Admin::CAPABILITY ) ) {
			\wp_die( \esc_html__( 'Forbidden', 'basis-redirects' ) );
		}
		\check_admin_referer( 'basis_redirects_import' );
		$tmp = isset( $_FILES['csv']['tmp_name'] ) ? \sanitize_text_field( \wp_unslash( $_FILES['csv']['tmp_name'] ) ) : '';
		if ( $tmp === '' || ! is_uploaded_file( $tmp ) ) {
			\wp_safe_redirect(
				\add_query_arg(
					array(
						'page'  => 'basis-redirects-import-export',
						'error' => 'nofile',
					),
					\admin_url( 'admin.php' )
				)
			);
			exit;
		}
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once \ABSPATH . 'wp-admin/includes/file.php';
		}
		\WP_Filesystem();
		global $wp_filesystem;
		$content = $wp_filesystem ? $wp_filesystem->get_contents( $tmp ) : file_get_contents( $tmp );
		if ( $content === false || $content === '' ) {
			\wp_safe_redirect(
				\add_query_arg(
					array(
						'page'  => 'basis-redirects-import-export',
						'error' => 'read',
					),
					\admin_url( 'admin.php' )
				)
			);
			exit;
		}
		$lines = preg_split( "/\r?\n/", $content );
		if ( ! $lines || trim( (string) $lines[0] ) === '' ) {
			\wp_safe_redirect(
				\add_query_arg(
					array(
						'page'  => 'basis-redirects-import-export',
						'error' => 'empty',
					),
					\admin_url( 'admin.php' )
				)
			);
			exit;
		}
		$headers = str_getcsv( array_shift( $lines ) );
		$map     = array();
		foreach ( $headers as $i => $h ) {
			$map[ strtolower( trim( $h ) ) ] = $i; }

		$inserted = 0;
		$updated  = 0;
		$errors   = 0;
		$lineNo   = 1;
		foreach ( $lines as $line ) {
			if ( trim( (string) $line ) === '' ) {
				continue; }
			$row = str_getcsv( $line );
			++$lineNo;
			$get           = function ( string $key ) use ( $map, $row ) {
				return isset( $map[ $key ] ) ? trim( (string) ( $row[ $map[ $key ] ] ?? '' ) ) : '';
			};
			$source        = '/' . ltrim( $get( 'source' ), '/' );
			$target        = $get( 'target' );
			$match_type    = $get( 'match_type' ) ?: 'exact';
			$regex_pattern = $get( 'regex_pattern' );
			$status_code   = (int) ( $get( 'status_code' ) ?: 301 );
			$priority      = (int) ( $get( 'priority' ) ?: 10 );
			$enabled       = $get( 'enabled' ) === '' ? 1 : (int) $get( 'enabled' );
			$notes         = $get( 'notes' );
			// Scheduling fields
			$start_at         = $get( 'start_at' );
			$end_at           = $get( 'end_at' );
			$recurrence_days  = $get( 'recurrence_days' ); // comma-separated like mon,tue
			$recurrence_start = $get( 'recurrence_start' );
			$recurrence_end   = $get( 'recurrence_end' );

			// Conditions
			$cond_device   = $get( 'cond_device' );
			$cond_device   = in_array( $cond_device, array( 'mobile', 'desktop' ), true ) ? $cond_device : '';
			$cond_ua_regex = $get( 'cond_ua_regex' );
			if ( $cond_ua_regex !== '' ) {
				$ok = ( false !== \filter_var( '', \FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => $cond_ua_regex ) ) ) );
				if ( ! $ok ) {
					$cond_ua_regex = '';
				}
			}
			$cond_countries = $get( 'cond_countries' );
			if ( $cond_countries !== '' ) {
				$parts          = array_filter( array_map( 'trim', explode( ',', strtoupper( $cond_countries ) ) ) );
				$parts          = array_values(
					array_filter(
						$parts,
						function ( $c ) {
							return preg_match( '/^[A-Z]{2}$/', $c ) === 1;
						}
					)
				);
				$cond_countries = ! empty( $parts ) ? implode( ',', $parts ) : '';
			}

			if ( $source === '/' || $target === '' ) {
				++$errors;
				continue; }
			if ( $match_type === 'regex' && $regex_pattern === '' ) {
				++$errors;
				continue; }
			$data     = compact( 'source', 'target', 'match_type', 'regex_pattern', 'status_code', 'priority', 'enabled', 'notes', 'start_at', 'end_at', 'recurrence_days', 'recurrence_start', 'recurrence_end', 'cond_device', 'cond_ua_regex', 'cond_countries' );
			$existing = $this->repo->find_by_source_match_type( $source, $match_type );
			if ( $existing ) {
				$this->repo->update( (int) $existing['id'], $data );
				++$updated;
			} else {
				$this->repo->insert( $data );
				++$inserted;
			}
		}
		$nonce = \wp_create_nonce( 'basis_redirects_import_result' );
		\wp_safe_redirect(
			\add_query_arg(
				array(
					'page'     => 'basis-redirects-import-export',
					'imported' => $inserted,
					'updated'  => $updated,
					'errors'   => $errors,
					'_wpnonce' => $nonce,
				),
				\admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
