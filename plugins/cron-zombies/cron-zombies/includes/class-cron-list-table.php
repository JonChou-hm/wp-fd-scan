<?php
/**
 * Display scheduled cron events in the administration table.
 *
 * @package CronZombies
 */

namespace CronZombies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/** Render sortable cron rows and their action buttons. */
class Cron_List_Table extends \WP_List_Table {

	/** Configure row labels and standard server-rendered controls. */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'cron_job',
				'plural'   => 'cron_jobs',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Prepare the items for display
	 */
	public function prepare_items() {
		$this->_column_headers = array(
			$this->get_columns(),
			array(),
			$this->get_sortable_columns(),
		);

		$this->items = $this->get_cron_jobs();
	}

	/**
	 * Define the columns for the table
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox" />',
			'hook'       => __( 'Hook', 'cron-zombies' ),
			'next_run'   => __( 'Next Run (UTC)', 'cron-zombies' ),
			'recurrence' => __( 'Recurrence', 'cron-zombies' ),
			'actions'    => __( 'Actions', 'cron-zombies' ),
		);
	}

	/**
	 * Set sortable columns
	 */
	public function get_sortable_columns() {
		return array(
			'hook'     => array( 'hook', false ),
			'next_run' => array( 'next_run', false ),
		);
	}

	/**
	 * Get bulk actions for the table
	 */
	protected function get_bulk_actions() {
		return array(
			'delete' => __( 'Delete Selected', 'cron-zombies' ),
		);
	}

	/**
	 * Fetch cron jobs
	 */
	private function get_cron_jobs() {
		$cron_jobs = _get_cron_array();
		$output    = array();

		foreach ( (array) $cron_jobs as $timestamp => $crons ) {
			foreach ( $crons as $hook => $details ) {
				foreach ( $details as $key => $event ) {
					$output[] = array(
						'hook'       => $hook,
						'next_run'   => gmdate( 'Y-m-d H:i:s', $timestamp ),
						'recurrence' => ! empty( $event['schedule'] ) ? $event['schedule'] : __( 'One-time', 'cron-zombies' ),
						'timestamp'  => (int) $timestamp,
						'id'         => bin2hex( wp_json_encode( array( (int) $timestamp, $hook, $key ) ) ),
					);
				}
			}
		}

		if ( isset( $_GET['orderby'] ) || isset( $_GET['order'] ) ) {
			check_admin_referer( 'bulk-cron-action', '_cron_nonce' );
		}
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'next_run';
		$order   = isset( $_GET['order'] ) && 'desc' === sanitize_key( wp_unslash( $_GET['order'] ) ) ? -1 : 1;
		if ( ! in_array( $orderby, array( 'hook', 'next_run' ), true ) ) {
			$orderby = 'next_run';
		}
		usort(
			$output,
			function ( $a, $b ) use ( $orderby, $order ) {
				return $order * strcmp( $a[ $orderby ], $b[ $orderby ] );
			}
		);
		return $output;
	}

	/**
	 * Checkbox column for bulk selection.
	 *
	 * @param array $item Event row.
	 * @return string Escaped selection control.
	 */
	protected function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="cron[]" value="%s" />',
			esc_attr( $item['id'] )
		);
	}

	/**
	 * Row buttons share the table's single form.
	 *
	 * @param array $item Event row.
	 * @return string Escaped action controls.
	 */
	public function column_actions( $item ) {
		return sprintf(
			'<button type="submit" name="delete_cron" value="%1$s" class="button button-small">%2$s</button>
             <button type="submit" name="run_cron" value="%1$s" class="button button-primary button-small">%3$s</button>',
			esc_attr( $item['id'] ),
			esc_html__( 'Delete', 'cron-zombies' ),
			esc_html__( 'Run Now', 'cron-zombies' )
		);
	}

	/**
	 * Display default column content.
	 *
	 * @param array  $item Event row.
	 * @param string $column_name Requested column.
	 * @return string Escaped cell content.
	 */
	public function column_default( $item, $column_name ) {
		return isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : '';
	}
}
