<?php
/**
 * AJAX endpoints for the report page.
 */

defined( 'ABSPATH' ) || exit;

class TFML_Ajax {

	public static function init(): void {
		add_action( 'wp_ajax_tfml_report', array( __CLASS__, 'report' ) );
		add_action( 'wp_ajax_tfml_enable_cogs', array( __CLASS__, 'enable_cogs' ) );
	}

	public static function report(): void {
		check_ajax_referer( 'tfml_admin' );

		if ( ! current_user_can( 'view_woocommerce_reports' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}

		list( $from, $to ) = self::read_range();

		$report = TFML_Reports_Query::get_report( $from, $to );

		// Same-length period immediately before the range, for KPI deltas.
		$days      = (int) ( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS ) + 1;
		$prev_to   = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
		$prev_from = gmdate( 'Y-m-d', strtotime( $prev_to . ' -' . ( $days - 1 ) . ' days' ) );

		$report['previous'] = TFML_Reports_Query::sum_series(
			TFML_Reports_Query::get_daily_series( $prev_from, $prev_to )
		);

		/**
		 * Filters the report payload sent to the dashboard.
		 *
		 * @param array  $report The report data.
		 * @param string $from   Range start (Y-m-d).
		 * @param string $to     Range end (Y-m-d).
		 */
		wp_send_json_success( apply_filters( 'tfml_report_data', $report, $from, $to ) );
	}

	public static function enable_cogs(): void {
		check_ajax_referer( 'tfml_admin' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}

		TFML_Cogs_Status::enable();

		wp_send_json_success( array( 'enabled' => TFML_Cogs_Status::is_enabled() ) );
	}

	/**
	 * Validate and normalize the posted date range.
	 *
	 * @return array{0:string,1:string} [from, to] as Y-m-d.
	 */
	private static function read_range(): array {
		$from = isset( $_POST['date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['date_from'] ) ) : '';
		$to   = isset( $_POST['date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['date_to'] ) ) : '';

		$valid = static function ( $date ) {
			$d = DateTime::createFromFormat( 'Y-m-d', $date );
			return $d && $d->format( 'Y-m-d' ) === $date;
		};

		if ( ! $valid( $from ) || ! $valid( $to ) ) {
			$to   = current_time( 'Y-m-d' );
			$from = gmdate( 'Y-m-d', strtotime( $to . ' -29 days' ) );
		}

		if ( $from > $to ) {
			list( $from, $to ) = array( $to, $from );
		}

		// Cap the range at 5 years to keep queries bounded.
		if ( strtotime( $to ) - strtotime( $from ) > 5 * YEAR_IN_SECONDS ) {
			$from = gmdate( 'Y-m-d', strtotime( $to . ' -5 years' ) );
		}

		return array( $from, $to );
	}
}
