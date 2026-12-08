<?php
/**
 * Payment item DAO.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Payment_Item_DAO
 */
class NXTAF_Payment_Item_DAO {


	/**
	 * Database handle.
	 *
	 * @var wpdb
	 */
	protected $wpdb;

	/**
	 * Payment items table name.
	 *
	 * @var string
	 */
	protected $table_name;

	/**
	 * Payments table name.
	 *
	 * @var string
	 */
	protected $payments_table;

	/**
	 * Commissions table name.
	 *
	 * @var string
	 */
	protected $commissions_table;

	/**
	 * Allowed columns and formats.
	 *
	 * @var array<string, string>
	 */
	protected $allowed_columns = array(
		'payment_id'                  => '%d',
		'commission_id'               => '%d',
		'affiliate_id'                => '%d',
		'amount'                      => '%f',
		'currency'                    => '%s',
		'adjustment_amount'           => '%f',
		'invalidated_amount_snapshot' => '%f',
		'meta_json'                   => '%s',
		'created_at'                  => '%s',
	);

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	public function __construct() {
		global $wpdb;

		$this->wpdb              = $wpdb;
		$this->table_name        = $wpdb->prefix . 'nxtaf_payment_items';
		$this->payments_table    = $wpdb->prefix . 'nxtaf_payments';
		$this->commissions_table = $wpdb->prefix . 'nxtaf_commissions';
	}

	/**
	 * Insert a payment-item row.
	 *
	 * @param  array $data Row data.
	 * @return int|false
	 */
	public function insert_payment_item( $data ) {
		$data = $this->filter_data( $data );

		if ( empty( $data ) ) {
			return false;
		}

		$result = $this->wpdb->insert( $this->table_name, $data, $this->get_formats( $data ) );

		if ( false === $result ) {
			return false;
		}

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Get payment items for one payment.
	 *
	 * @param  int $payment_id Payment ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_payment_items_by_payment_id( $payment_id ) {
		$payment_id = absint( $payment_id );

		if ( $payment_id < 1 ) {
			return array();
		}

     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are internal only.
		$sql = "SELECT pi.id, pi.payment_id, pi.commission_id, pi.affiliate_id, pi.amount, pi.currency, pi.adjustment_amount, pi.invalidated_amount_snapshot, pi.meta_json, pi.created_at, c.commission_number, c.order_id, c.status AS commission_status, c.invalidated_amount, c.commission_amount FROM {$this->table_name} pi LEFT JOIN {$this->commissions_table} c ON pi.commission_id = c.id WHERE pi.payment_id = %d ORDER BY pi.id ASC";
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with a scalar payment ID.
		$prepared = $this->wpdb->prepare( $sql, $payment_id );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$rows = $this->wpdb->get_results( $prepared, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Check whether a commission is already linked to a payment.
	 *
	 * @param  int  $commission_id Commission ID.
	 * @param  bool $active_only   Whether to consider only non-cancelled payments.
	 * @return array<string, mixed>|null
	 */
	public function commission_linked_to_payment( $commission_id, $active_only = true ) {
		$commission_id = absint( $commission_id );

		if ( $commission_id < 1 ) {
			return null;
		}

		$sql    = "SELECT pi.id, pi.payment_id, pi.meta_json, p.payment_number, p.status AS payment_status FROM {$this->table_name} pi INNER JOIN {$this->payments_table} p ON pi.payment_id = p.id WHERE pi.commission_id = %d";
		$params = array( $commission_id );

		if ( $active_only ) {
			$sql     .= ' AND p.status != %s';
			$params[] = 'cancelled';
		}

		$sql .= ' ORDER BY pi.id ASC LIMIT 1';
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is built internally and prepared immediately with scalar values.
		$prepared = $this->wpdb->prepare( $sql, $params );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$row = $this->wpdb->get_row( $prepared, ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get payment-item links for a small commission set.
	 *
	 * @param  int[] $commission_ids Commission IDs.
	 * @param  bool  $active_only    Whether to include only non-cancelled payment links.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_payment_items_for_commissions( $commission_ids, $active_only = true ) {
		$commission_ids = array_values( array_filter( array_map( 'absint', (array) $commission_ids ) ) );

		if ( empty( $commission_ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $commission_ids ), '%d' ) );
     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names and placeholder string are internal only.
		$sql    = "SELECT pi.id, pi.payment_id, pi.commission_id, pi.affiliate_id, pi.amount, pi.currency, pi.meta_json, pi.created_at, p.payment_number, p.status AS payment_status FROM {$this->table_name} pi INNER JOIN {$this->payments_table} p ON pi.payment_id = p.id WHERE pi.commission_id IN ( {$placeholders} )";
		$params = $commission_ids;

		if ( $active_only ) {
			$sql     .= ' AND p.status != %s';
			$params[] = 'cancelled';
		}

		$sql .= ' ORDER BY pi.id ASC';
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared with scalar values only.
		$prepared = $this->wpdb->prepare( $sql, $params );
     // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query was prepared above.
		$rows = $this->wpdb->get_results( $prepared, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Filter a data array down to allowed DB columns.
	 *
	 * @param  array $data Raw data.
	 * @return array<string, mixed>
	 */
	protected function filter_data( $data ) {
		$filtered = array();

		foreach ( $this->allowed_columns as $column => $format ) {
			unset( $format );

			if ( array_key_exists( $column, $data ) ) {
				$filtered[ $column ] = $data[ $column ];
			}
		}

		return $filtered;
	}

	/**
	 * Get the format list for a subset of data.
	 *
	 * @param  array $data Data subset.
	 * @return string[]
	 */
	protected function get_formats( $data ) {
		$formats = array();

		foreach ( $data as $column => $value ) {
			unset( $value );

			if ( isset( $this->allowed_columns[ $column ] ) ) {
				$formats[] = $this->allowed_columns[ $column ];
			}
		}

		return $formats;
	}
}
