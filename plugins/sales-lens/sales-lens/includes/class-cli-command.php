<?php
/**
 * WP-CLI: wp sales-lens ...
 *
 * @package SalesLens
 */

namespace SalesLens;

defined( 'ABSPATH' ) || exit;

/**
 * Sales reports from the command line.
 */
class Cli_Command {

	/**
	 * Show a sales report.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : day, week, month, quarter, year or custom.
	 * ---
	 * default: month
	 * ---
	 *
	 * [--date=<date>]
	 * : Any date (YYYY-MM-DD) inside the period. Defaults to today.
	 *
	 * [--start=<date>]
	 * : Custom range start.
	 *
	 * [--end=<date>]
	 * : Custom range end (inclusive).
	 *
	 * [--compare=<mode>]
	 * : previous, year, custom or none.
	 * ---
	 * default: previous
	 * ---
	 *
	 * [--compare-date=<date>]
	 * : Period to compare with when --compare=custom.
	 *
	 * [--show=<what>]
	 * : kpis, series, products, categories, customers, coupons, payment, locations or statuses.
	 * ---
	 * default: kpis
	 * ---
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp sales-lens report --type=year --compare=year
	 *     wp sales-lens report --type=month --date=2026-10-01 --show=products --format=csv
	 *     wp sales-lens report --type=custom --start=2026-01-01 --end=2026-03-31 --show=series
	 *
	 * @param array $args       Positional.
	 * @param array $assoc_args Assoc.
	 */
	public function report( $args, $assoc_args ) {
		$get    = function ( $k, $d = null ) use ( $assoc_args ) {
			return \WP_CLI\Utils\get_flag_value( $assoc_args, $k, $d );
		};
		$report = Report::get(
			array(
				'type'         => $get( 'type', 'month' ),
				'date'         => $get( 'date' ),
				'start'        => $get( 'start' ),
				'end'          => $get( 'end' ),
				'compare'      => $get( 'compare', 'previous' ),
				'compare_date' => $get( 'compare-date' ),
			)
		);
		if ( is_wp_error( $report ) ) {
			\WP_CLI::error( $report->get_error_message() );
		}
		$format = $get( 'format', 'table' );
		$show   = $get( 'show', 'kpis' );

		if ( 'table' === $format ) {
			\WP_CLI::log( $report['range']['label'] . ( $report['range']['in_progress'] ? ' (in progress)' : '' ) . ( $report['compare'] ? ' vs ' . $report['compare']['label'] : '' ) );
			foreach ( $report['insights'] as $line ) {
				\WP_CLI::log( '• ' . $line );
			}
			\WP_CLI::log( '' );
		}

		switch ( $show ) {
			case 'kpis':
				$rows = array();
				foreach ( $report['kpis'] as $k => $v ) {
					$rows[] = array(
						'metric'   => $k,
						'value'    => $v['value'],
						'previous' => $v['previous'],
						'change'   => null === $v['change'] ? '' : $v['change'] . ( 'pp' === $v['unit'] ? ' pp' : '%' ),
					);
				}
				\WP_CLI\Utils\format_items( $format, $rows, array( 'metric', 'value', 'previous', 'change' ) );
				return;
			case 'series':
				\WP_CLI\Utils\format_items( $format, $report['series'], array( 'label', 'orders', 'gross_sales', 'discounts', 'refunds', 'net_sales', 'total_sales', 'aov' ) );
				return;
			case 'statuses':
				\WP_CLI\Utils\format_items( $format, $report['statuses'], array( 'name', 'orders', 'counted' ) );
				return;
		}
		if ( ! isset( $report['breakdowns'][ $show ] ) ) {
			\WP_CLI::error( 'Unknown --show value.' );
		}
		$rows = $report['breakdowns'][ $show ];
		if ( ! $rows ) {
			\WP_CLI::log( 'No data.' );
			return;
		}
		\WP_CLI\Utils\format_items( $format, $rows, array_keys( $rows[0] ) );
	}

	/**
	 * Clear cached reports.
	 *
	 * @param array $args       Positional.
	 * @param array $assoc_args Assoc.
	 */
	public function flush( $args, $assoc_args ) {
		Plugin::flush_cache();
		\WP_CLI::success( 'Sales Lens cache cleared.' );
	}
}
