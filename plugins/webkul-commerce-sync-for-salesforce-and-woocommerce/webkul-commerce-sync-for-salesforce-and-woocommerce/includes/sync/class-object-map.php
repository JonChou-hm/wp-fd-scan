<?php
/**
 * Links between WooCommerce records and Salesforce records.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Sync;

use Webkul\SalesforceConnector\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Object map (one row per account + feed + WooCommerce record).
 *
 * wc_type values used by Lite: order, order_item (per-line-item feeds), order_line (OrderItem created
 * by an Order feed), note, product (Product2, feed_id 0), pbe:<Pricebook2Id> (PricebookEntry, feed_id 0).
 */
class Object_Map {

	/**
	 * Table.
	 *
	 * @return string
	 */
	private function table() {
		return Installer::tables()['object_map'];
	}

	/**
	 * Find a link.
	 *
	 * @param int    $account_id Account.
	 * @param int    $feed_id    Feed (0 for feed-independent links).
	 * @param string $wc_type    Type.
	 * @param int    $wc_id      WooCommerce id.
	 * @return object|null Row.
	 */
	public function get( $account_id, $feed_id, $wc_type, $wc_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE account_id = %d AND feed_id = %d AND wc_type = %s AND wc_id = %d", $account_id, $feed_id, $wc_type, $wc_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Salesforce id for a link (only successful links).
	 *
	 * @param int    $account_id Account.
	 * @param int    $feed_id    Feed.
	 * @param string $wc_type    Type.
	 * @param int    $wc_id      Id.
	 * @return string
	 */
	public function sf_id( $account_id, $feed_id, $wc_type, $wc_id ) {
		$row = $this->get( $account_id, $feed_id, $wc_type, $wc_id );
		return $row && '' !== $row->sf_id ? (string) $row->sf_id : '';
	}

	/**
	 * Insert or update a link.
	 *
	 * @param array $data account_id, feed_id, wc_type, wc_id, sf_object, sf_id, status, last_error.
	 */
	public function set( array $data ) {
		global $wpdb;
		$data     = wp_parse_args(
			$data,
			array(
				'account_id' => 0,
				'feed_id'    => 0,
				'wc_type'    => '',
				'wc_id'      => 0,
				'sf_object'  => '',
				'sf_id'      => '',
				'status'     => 'synced',
				'last_error' => '',
			)
		);
		$existing = $this->get( $data['account_id'], $data['feed_id'], $data['wc_type'], $data['wc_id'] );
		$row      = array(
			'sf_object'  => (string) $data['sf_object'],
			'status'     => (string) $data['status'],
			'last_error' => (string) $data['last_error'],
			'synced_at'  => current_time( 'mysql', true ),
		);
		// An error must not wipe a known Salesforce id.
		if ( '' !== $data['sf_id'] || ! $existing ) {
			$row['sf_id'] = (string) $data['sf_id'];
		}
		if ( $existing ) {
			$wpdb->update( $this->table(), $row, array( 'id' => $existing->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$this->table(),
				array_merge(
					$row,
					array(
						'account_id' => (int) $data['account_id'],
						'feed_id'    => (int) $data['feed_id'],
						'wc_type'    => (string) $data['wc_type'],
						'wc_id'      => (int) $data['wc_id'],
					)
				)
			);
		}
	}

	/**
	 * Remove a link.
	 *
	 * @param int    $account_id Account.
	 * @param int    $feed_id    Feed.
	 * @param string $wc_type    Type.
	 * @param int    $wc_id      Id.
	 */
	public function delete( $account_id, $feed_id, $wc_type, $wc_id ) {
		global $wpdb;
		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table(),
			array(
				'account_id' => (int) $account_id,
				'feed_id'    => (int) $feed_id,
				'wc_type'    => (string) $wc_type,
				'wc_id'      => (int) $wc_id,
			)
		);
	}

	/**
	 * All links of a set of WooCommerce records of one type.
	 *
	 * @param string $wc_type Type.
	 * @param int[]  $wc_ids  Ids.
	 * @return object[]
	 */
	public function for_wc( $wc_type, array $wc_ids ) {
		global $wpdb;
		$wc_ids = array_filter( array_map( 'intval', $wc_ids ) );
		if ( ! $wc_ids ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $wc_ids ), '%d' ) );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE wc_type = %s AND wc_id IN ($placeholders) ORDER BY id ASC", array_merge( array( $wc_type ), $wc_ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Links of a feed for a set of WooCommerce records of one type.
	 *
	 * @param int    $account_id Account.
	 * @param int    $feed_id    Feed.
	 * @param string $wc_type    Type.
	 * @param int[]  $wc_ids     WooCommerce ids.
	 * @return array<int,object> wc_id => row.
	 */
	public function for_feed_type( $account_id, $feed_id, $wc_type, array $wc_ids ) {
		$out = array();
		foreach ( $this->for_wc( $wc_type, $wc_ids ) as $row ) {
			if ( (int) $row->account_id === (int) $account_id && (int) $row->feed_id === (int) $feed_id ) {
				$out[ (int) $row->wc_id ] = $row;
			}
		}
		return $out;
	}

	/**
	 * Count links by status, e.g. for the dashboard.
	 *
	 * @param string $wc_type Type.
	 * @return array<string,int>
	 */
	public function count_by_status( $wc_type ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(DISTINCT wc_id) AS c FROM {$this->table()} WHERE wc_type = %s GROUP BY status", $wc_type ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row->status ] = (int) $row->c;
		}
		return $out;
	}
}
