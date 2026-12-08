<?php
namespace BasisRedirects\Admin\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}



use function add_action;
use function current_user_can;
use function wp_die;

use function check_admin_referer;
use function wp_parse_url;
use function home_url;
use function sanitize_text_field;
use function sanitize_textarea_field;
use function wp_unslash;
use function esc_url_raw;
use function add_query_arg;
use function admin_url;
use function nocache_headers;
use function wp_safe_redirect;


use BasisRedirects\Admin\Admin;
use BasisRedirects\Model\LinkScanRepository;
use BasisRedirects\Model\RedirectRepository;

class LinkScannerController {

	private LinkScanRepository $repo;

	public function __construct() {
		$this->repo = new LinkScanRepository();
	}

	public function register(): void {
		\add_action( 'admin_post_basis_link_scanner_start', array( $this, 'handle_start' ) );
		\add_action( 'admin_post_basis_link_scanner_enqueue', array( $this, 'handle_enqueue' ) );
		\add_action( 'admin_post_basis_link_scanner_export', array( $this, 'handle_export' ) );
		\add_action( 'admin_post_basis_link_scanner_bulk_create', array( $this, 'handle_bulk_create' ) );
	}

	public function handle_start(): void {
		if ( ! \current_user_can( Admin::CAPABILITY ) ) {
			\wp_die( \esc_html__( 'Forbidden', 'basis-redirects' ) );
		}
		\check_admin_referer( 'basis_link_scanner' );
		$scope_host      = \wp_parse_url( \home_url( '/' ), PHP_URL_HOST ) ?: '';
		$respect_robots  = ! empty( $_POST['respect_robots'] );
		$include_sitemap = ! empty( $_POST['include_sitemap'] );
		$scope_paths     = isset( $_POST['scope_paths'] ) ? \sanitize_text_field( \wp_unslash( $_POST['scope_paths'] ) ) : '';
		$scope_paths     = trim( $scope_paths ) !== '' ? $scope_paths : null;
		$scan_id         = $this->repo->start_scan( $scope_host, $scope_paths, $respect_robots, $include_sitemap );
		// Seed with homepage and default sitemap location
		$seeds = array( \home_url( '/' ) );
		if ( $include_sitemap ) {
			$seeds[] = \home_url( '/sitemap.xml' );
		}
		$this->repo->enqueue_urls( $scan_id, $seeds );
		\wp_safe_redirect(
			\add_query_arg(
				array(
					'page' => 'basis-redirects-link-scanner',
					'scan' => $scan_id,
				),
				\admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function handle_enqueue(): void {
		if ( ! \current_user_can( Admin::CAPABILITY ) ) {
			\wp_die( \esc_html__( 'Forbidden', 'basis-redirects' ) );
		}
		\check_admin_referer( 'basis_link_scanner' );
		$scan_id  = isset( $_POST['scan_id'] ) ? (int) $_POST['scan_id'] : 0;
		$urls_raw = isset( $_POST['urls'] ) ? \sanitize_textarea_field( \wp_unslash( $_POST['urls'] ) ) : '';
		$urls     = array_filter(
			array_map(
				function ( $u ) {
					return \esc_url_raw( trim( (string) $u ) );
				},
				preg_split( '/\r?\n/', $urls_raw ) ?: array()
			)
		);
		$this->repo->enqueue_urls( $scan_id, $urls );
		\wp_safe_redirect(
			\add_query_arg(
				array(
					'page'     => 'basis-redirects-link-scanner',
					'scan'     => $scan_id,
					'enqueued' => 1,
				),
				\admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function handle_export(): void {
		if ( ! \current_user_can( Admin::CAPABILITY ) ) {
			\wp_die( \esc_html__( 'Forbidden', 'basis-redirects' ) );
		}
		\check_admin_referer( 'basis_link_scanner' );
		$scan_id = isset( $_GET['scan_id'] ) ? (int) $_GET['scan_id'] : 0;
		$filters = array();
		if ( ! empty( $_GET['status_code'] ) ) {
			$filters['status_code'] = (int) $_GET['status_code'];
		}
		if ( ! empty( $_GET['status_range'] ) ) {
			$filters['status_range'] = \sanitize_text_field( \wp_unslash( $_GET['status_range'] ) );
		}
		if ( ! empty( $_GET['q'] ) ) {
			$filters['q'] = \sanitize_text_field( \wp_unslash( $_GET['q'] ) );
		}
		$rows = $this->repo->get_broken_links_filtered( $scan_id, $filters, PHP_INT_MAX, 1 );
		\nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="basis-broken-links.csv"' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'url', 'status_code', 'referrer_url', 'first_seen', 'last_checked' ) );
		foreach ( $rows as $r ) {
			fputcsv( $out, array( $r['url'], $r['status_code'], $r['referrer_url'], $r['first_seen'], $r['last_checked'] ) );
		}
		exit;
	}

	public function handle_bulk_create(): void {
		if ( ! \current_user_can( Admin::CAPABILITY ) ) {
			\wp_die( \esc_html__( 'Forbidden', 'basis-redirects' ) );
		}
		\check_admin_referer( 'basis_link_scanner' );
		$source_paths   = isset( $_POST['sources'] ) ? array_map( 'sanitize_text_field', (array) \wp_unslash( $_POST['sources'] ) ) : array();
		$status_code    = isset( $_POST['status_code'] ) ? (int) $_POST['status_code'] : 301;
		$default_target = isset( $_POST['default_target'] ) ? \sanitize_text_field( \wp_unslash( $_POST['default_target'] ) ) : '';
		$repo           = new RedirectRepository();
		$created        = 0;
		foreach ( $source_paths as $src ) {
			$src = '/' . ltrim( \sanitize_text_field( \wp_unslash( $src ) ), '/' );
			if ( $src === '/' ) {
				continue;
			}
			$exists = $repo->find_by_source_match_type( $src, 'exact' );
			if ( $exists ) {
				continue;
			}
			$repo->insert(
				array(
					'source'      => $src,
					'target'      => $default_target ?: '/',
					'match_type'  => 'exact',
					'status_code' => $status_code,
					'priority'    => 10,
					'enabled'     => 1,
				)
			);
			++$created;
		}
		\wp_safe_redirect(
			\add_query_arg(
				array(
					'page'         => 'basis-redirects-link-scanner',
					'bulk_created' => $created,
				),
				\admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
