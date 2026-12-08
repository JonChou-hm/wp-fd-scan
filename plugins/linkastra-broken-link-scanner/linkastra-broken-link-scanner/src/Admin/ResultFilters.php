<?php
/**
 * Results filters read from the request (shared by the table and the CSV export).
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Admin;

use Linkastra\BrokenLinkScanner\Reports\ReportRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filter parsing.
 */
final class ResultFilters {

	/** Query args that carry filters (kept in export links and redirects). */
	const KEYS = array( 'status', 'post_type', 'host', 'source', 'checked', 's', 'orderby', 'order' );

	/**
	 * Current filter values (sanitised, whitelisted).
	 *
	 * @param array|null $request Source array (default $_REQUEST).
	 * @return array{tab:string, post_type:string, host:string, source:string, checked:int, search:string, orderby:string, order:string}
	 */
	public static function from_request( $request = null ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filtering; state changes verify their own nonce.
		$request = null === $request ? $_REQUEST : $request;

		$get = function ( $key ) use ( $request ) {
			return isset( $request[ $key ] ) && is_scalar( $request[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $request[ $key ] ) ) : '';
		};

		$tab     = sanitize_key( $get( 'status' ) );
		$source  = sanitize_key( $get( 'source' ) );
		$orderby = sanitize_key( $get( 'orderby' ) );

		return array(
			'tab'       => in_array( $tab, ReportRepository::TABS, true ) ? $tab : 'all',
			'post_type' => sanitize_key( $get( 'post_type' ) ),
			'host'      => \Linkastra\BrokenLinkScanner\Support\Ascii::lower( (string) preg_replace( '/[^A-Za-z0-9.\-:\[\]]/', '', $get( 'host' ) ) ),
			'source'    => in_array( $source, array( 'html', 'block', 'elementor' ), true ) ? $source : '',
			'checked'   => in_array( (int) $get( 'checked' ), array( 1, 7, 30 ), true ) ? (int) $get( 'checked' ) : 0,
			'search'    => $get( 's' ),
			'orderby'   => isset( ReportRepository::ORDER_BY[ $orderby ] ) ? $orderby : 'status',
			'order'     => 'desc' === \Linkastra\BrokenLinkScanner\Support\Ascii::lower( $get( 'order' ) ) ? 'desc' : 'asc',
		);
	}

	/**
	 * Filters as query args (for links that must keep the current view).
	 *
	 * @param array $f Filters from from_request().
	 * @return array<string,string>
	 */
	public static function to_query( array $f ) {
		return array_filter(
			array(
				'status'    => 'all' === $f['tab'] ? '' : $f['tab'],
				'post_type' => $f['post_type'],
				'host'      => $f['host'],
				'source'    => $f['source'],
				'checked'   => $f['checked'] ? (string) $f['checked'] : '',
				's'         => $f['search'],
				'orderby'   => 'status' === $f['orderby'] ? '' : $f['orderby'],
				'order'     => 'asc' === $f['order'] ? '' : $f['order'],
			),
			function ( $value ) {
				return '' !== $value;
			}
		);
	}
}
