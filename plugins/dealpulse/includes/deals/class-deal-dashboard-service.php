<?php
/**
 * Deal dashboard stats for admin home.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds active/inactive deal summaries for the admin dashboard.
 */
class WPEXT_Dealpulse_Deal_Dashboard_Service {

	/**
	 * Summary.
	 * @param string|null $locale Optional admin locale.
	 * @return array<string, mixed>
	 */
	public static function get_payload( $locale = null ) {
		$deals = WPEXT_Dealpulse_Deal_Repository::all( $locale );

		$stats = array(
			'total'     => count( $deals ),
			'active'    => 0,
			'inactive'  => 0,
			'running'   => 0,
			'scheduled' => 0,
			'finished'  => 0,
		);

		$active_list   = array();
		$inactive_list = array();

		foreach ( $deals as $deal ) {
			$row       = self::format_deal_row( $deal );
			$is_active = 'active' === ( $deal['status'] ?? '' );

			if ( $is_active ) {
				++$stats['active'];
				$active_list[] = $row;
			} else {
				++$stats['inactive'];
				$inactive_list[] = $row;
			}

			if ( 'running' === $row['runtime_status'] ) {
				++$stats['running'];
			} elseif ( 'scheduled' === $row['runtime_status'] ) {
				++$stats['scheduled'];
			} elseif ( 'finished' === $row['runtime_status'] ) {
				++$stats['finished'];
			}
		}

		return array(
			'stats'              => $stats,
			'overview'           => self::build_overview_cards( $stats ),
			'active_deals'   => $active_list,
			'inactive_deals' => $inactive_list,
		);
	}

	/**
	 * Overview KPI cards for the getting started page.
	 *
	 * @param array<string, int> $stats Dashboard stats.
	 * @return array<int, array<string, mixed>>
	 */
	public static function build_overview_cards( $stats ) {
		/**
		 * Number of orders that used a deal (supplied by an add-on).
		 *
		 * @param int $order_count Order count.
		 */
		$order_count = (int) apply_filters( 'wpext_dealpulse_deal_order_count', 0 );

		return array(
			array(
				'id'    => 'active',
				'label' => __( 'Active deals', 'dealpulse' ),
				'value' => (string) ( $stats['active'] ?? 0 ),
				'tone'  => 'active',
			),
			array(
				'id'    => 'running',
				'label' => __( 'Running now', 'dealpulse' ),
				'value' => (string) ( $stats['running'] ?? 0 ),
				'tone'  => 'running',
			),
			array(
				'id'    => 'deal_orders',
				'label' => __( 'Deal orders', 'dealpulse' ),
				'value' => (string) $order_count,
				'tone'  => 'orders',
			),
			array(
				'id'    => 'scheduled',
				'label' => __( 'Scheduled', 'dealpulse' ),
				'value' => (string) ( $stats['scheduled'] ?? 0 ),
				'tone'  => 'scheduled',
			),
			array(
				'id'    => 'finished',
				'label' => __( 'Finished', 'dealpulse' ),
				'value' => (string) ( $stats['finished'] ?? 0 ),
				'tone'  => 'finished',
			),
		);
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal row.
	 * @return array<string, mixed>
	 */
	public static function format_deal_row( $deal ) {
		$schedule  = $deal['settings']['schedule'] ?? array();
		$discount  = $deal['settings']['discount'] ?? array();
		$elements  = $deal['settings']['elements'] ?? array();
		$inventory = $deal['settings']['inventory'] ?? array();

		$runtime = WPEXT_Dealpulse_Schedule_Resolver::get_display_status( $deal );

		$features = array();
		if ( ! empty( $discount['discount_enabled'] ) ) {
			$features[] = 'discount';
		}
		if ( ( $elements['timer_visibility'] ?? 'hide' ) === 'show' ) {
			$features[] = 'timer';
		}
		if ( ( $elements['bar_visibility'] ?? 'hide' ) === 'show' ) {
			$features[] = 'bar';
		}
		if ( ! empty( $inventory['inventory_enabled'] ) && 'yes' === $inventory['inventory_enabled'] ) {
			$features[] = 'inventory';
		}

		return array(
			'id'             => (int) ( $deal['id'] ?? 0 ),
			'title'          => (string) ( $deal['title'] ?? '' ),
			'status'         => (string) ( $deal['status'] ?? 'inactive' ),
			'runtime_status' => $runtime,
			'priority'       => isset( $deal['priority'] ) ? (int) $deal['priority'] : 10,
			'deal_type'  => (string) ( $deal['deal_type'] ?? 'one_time' ),
			'start_at'       => (string) ( $deal['start_at'] ?? '' ),
			'end_at'         => (string) ( $deal['end_at'] ?? '' ),
			'start_date'     => (string) ( $schedule['start_date'] ?? '' ),
			'start_time'     => (string) ( $schedule['start_time'] ?? '' ),
			'end_date'       => (string) ( $schedule['end_date'] ?? '' ),
			'end_time'       => (string) ( $schedule['end_time'] ?? '' ),
			'discount'       => array(
				'enabled' => ! empty( $discount['discount_enabled'] ),
				'type'    => (string) ( $discount['discount_type'] ?? 'percentage' ),
				'amount'  => isset( $discount['discount_amount'] ) ? (float) $discount['discount_amount'] : 0,
			),
			'features'       => $features,
			'updated_at'     => (string) ( $deal['updated_at'] ?? '' ),
		);
	}
}
