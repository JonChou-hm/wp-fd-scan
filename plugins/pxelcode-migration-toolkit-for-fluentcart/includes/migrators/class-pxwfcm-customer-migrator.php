<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds one FluentCart customer per unique email address found across
 * WooCommerce orders (registered customers and guests alike), same
 * dedup rule FluentCart's own EDD migrator uses.
 */
class PXWFCM_Customer_Migrator extends PXWFCM_Migrator_Base {

	const CACHE_KEY = 'pxwfcm_customer_source_list';

	public function key() {
		return 'customer';
	}

	/** Build (or reuse) the deduped list of source customers, cached in an option. */
	public function get_source_list() {
		$cached = get_option( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		$customers = array(); // email => data

		// Walk every real order and collect billing identity + address.
		$order_ids = wc_get_orders(
			array(
				'limit'   => -1,
				'return'  => 'ids',
				'orderby' => 'ID',
				'order'   => 'ASC',
			)
		);

		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order || ! PXWFCM_Helper::is_real_order_status( $order->get_status() ) ) {
				continue;
			}
			$email = strtolower( trim( $order->get_billing_email() ) );
			if ( ! $email ) {
				continue;
			}
			if ( ! isset( $customers[ $email ] ) ) {
				$customers[ $email ] = array(
					'email'      => $email,
					'user_id'    => $order->get_customer_id() ?: 0,
					'first_name' => $order->get_billing_first_name(),
					'last_name'  => $order->get_billing_last_name(),
					'country'    => $order->get_billing_country(),
					'state'      => $order->get_billing_state(),
					'city'       => $order->get_billing_city(),
					'postcode'   => $order->get_billing_postcode(),
					'address_1'  => $order->get_billing_address_1(),
					'address_2'  => $order->get_billing_address_2(),
					'phone'      => $order->get_billing_phone(),
					'shipping'   => array(
						'name'      => trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() ),
						'address_1' => $order->get_shipping_address_1(),
						'address_2' => $order->get_shipping_address_2(),
						'city'      => $order->get_shipping_city(),
						'state'     => $order->get_shipping_state(),
						'postcode'  => $order->get_shipping_postcode(),
						'country'   => $order->get_shipping_country(),
					),
				);
			} elseif ( empty( $customers[ $email ]['user_id'] ) && $order->get_customer_id() ) {
				$customers[ $email ]['user_id'] = $order->get_customer_id();
			}
		}

		// Also include registered WooCommerce customers who never placed an order.
		$user_query = new WP_User_Query(
			array(
				'role__in' => array( 'customer', 'subscriber' ),
				'fields'   => array( 'ID', 'user_email', 'display_name' ),
				'number'   => -1,
			)
		);
		foreach ( $user_query->get_results() as $u ) {
			$email = strtolower( trim( $u->user_email ) );
			if ( $email && ! isset( $customers[ $email ] ) ) {
				$name       = explode( ' ', trim( $u->display_name ), 2 );
				$customers[ $email ] = array(
					'email'      => $email,
					'user_id'    => $u->ID,
					'first_name' => isset( $name[0] ) ? $name[0] : '',
					'last_name'  => isset( $name[1] ) ? $name[1] : '',
					'country'    => get_user_meta( $u->ID, 'billing_country', true ),
					'state'      => get_user_meta( $u->ID, 'billing_state', true ),
					'city'       => get_user_meta( $u->ID, 'billing_city', true ),
					'postcode'   => get_user_meta( $u->ID, 'billing_postcode', true ),
					'address_1'  => get_user_meta( $u->ID, 'billing_address_1', true ),
					'address_2'  => get_user_meta( $u->ID, 'billing_address_2', true ),
					'phone'      => get_user_meta( $u->ID, 'billing_phone', true ),
					'shipping'   => array(),
				);
			}
		}

		$list = array_values( $customers );
		update_option( self::CACHE_KEY, $list, false );
		return $list;
	}

	public function total() {
		return count( $this->get_source_list() );
	}

	public function process_batch( $offset, $batch_size ) {
		global $wpdb;
		$list    = $this->get_source_list();
		$slice   = array_slice( $list, $offset, $batch_size );
		$result  = array( 'processed' => 0, 'skipped' => 0, 'errors' => 0 );
		$table   = PXWFCM_Helper::table( 'customers' );
		$addr_tb = PXWFCM_Helper::table( 'customer_addresses' );

		foreach ( $slice as $i => $c ) {
			$source_key = $offset + $i + 1; // synthetic source id since email has no numeric id
			try {
				$existing = PXWFCM_Helper::get_mapped_id( 'customer', $source_key );
				if ( $existing ) {
					$result['skipped']++;
					continue;
				}

				// Avoid duplicating a customer FluentCart already has for this email.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
				$fc_customer_id = (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT id FROM {$table} WHERE email = %s", $c['email'] )
				);

				if ( ! $fc_customer_id ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
					$fc_customer_id = PXWFCM_Writer::db_insert(
						$table,
						array(
							'user_id'    => $c['user_id'] ?: null,
							'email'      => $c['email'],
							'first_name' => $c['first_name'],
							'last_name'  => $c['last_name'],
							'status'     => 'active',
							'country'    => $c['country'],
							'city'       => $c['city'],
							'state'      => $c['state'],
							'postcode'   => $c['postcode'],
							'uuid'       => PXWFCM_Helper::uuid(),
							'created_at' => current_time( 'mysql' ),
							'updated_at' => current_time( 'mysql' ),
						)
					);

					if ( $c['address_1'] || $c['city'] ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
						PXWFCM_Writer::db_insert(
							$addr_tb,
							array(
								'customer_id' => $fc_customer_id,
								'is_primary'  => 1,
								'type'        => 'billing',
								'status'      => 'active',
								'name'        => trim( $c['first_name'] . ' ' . $c['last_name'] ),
								'address_1'   => $c['address_1'],
								'address_2'   => $c['address_2'],
								'city'        => $c['city'],
								'state'       => $c['state'],
								'phone'       => $c['phone'],
								'email'       => $c['email'],
								'postcode'    => $c['postcode'],
								'country'     => $c['country'],
								'created_at'  => current_time( 'mysql' ),
								'updated_at'  => current_time( 'mysql' ),
							)
						);
					}
					if ( ! empty( $c['shipping']['address_1'] ) ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
						PXWFCM_Writer::db_insert(
							$addr_tb,
							array(
								'customer_id' => $fc_customer_id,
								'is_primary'  => 0,
								'type'        => 'shipping',
								'status'      => 'active',
								'name'        => $c['shipping']['name'],
								'address_1'   => $c['shipping']['address_1'],
								'address_2'   => $c['shipping']['address_2'],
								'city'        => $c['shipping']['city'],
								'state'       => $c['shipping']['state'],
								'postcode'    => $c['shipping']['postcode'],
								'country'     => $c['shipping']['country'],
								'created_at'  => current_time( 'mysql' ),
								'updated_at'  => current_time( 'mysql' ),
							)
						);
					}

					if ( PXWFCM_Writer::is_dry_run() ) {
						$this->log( '[DRY RUN] Would create customer "' . $c['email'] . '"' );
					}
				}

				PXWFCM_Helper::set_mapped_id( 'customer', $source_key, $fc_customer_id, $c['email'] );
				// Also map by user_id when registered, so order/subscription lookups by user_id work directly.
				if ( $c['user_id'] ) {
					PXWFCM_Helper::set_mapped_id( 'customer_by_user', $c['user_id'], $fc_customer_id, $c['email'] );
				}
				PXWFCM_Helper::set_mapped_id( 'customer_by_email_hash', crc32( $c['email'] ), $fc_customer_id, $c['email'] );

				$result['processed']++;
			} catch ( Exception $e ) {
				$result['errors']++;
				$this->log( 'Customer ' . $c['email'] . ': ' . $e->getMessage(), 'error' );
			}
		}

		if ( ( $offset + $batch_size ) >= count( $list ) ) {
			delete_option( self::CACHE_KEY ); // done — force a fresh scan if the step is re-run later
		}

		return $result;
	}

	/** Look up (or lazily create) the FluentCart customer id for a raw email address. Used by the order migrator for stragglers. */
	public static function ensure_customer_for_email( $email, $name = '' ) {
		global $wpdb;
		$email = strtolower( trim( $email ) );
		if ( ! $email ) {
			return 0;
		}
		$table = PXWFCM_Helper::table( 'customers' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE email = %s", $email ) );
		if ( $id ) {
			return $id;
		}
		$parts = explode( ' ', trim( $name ), 2 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
		return PXWFCM_Writer::db_insert(
			$table,
			array(
				'email'      => $email,
				'first_name' => isset( $parts[0] ) ? $parts[0] : '',
				'last_name'  => isset( $parts[1] ) ? $parts[1] : '',
				'status'     => 'active',
				'uuid'       => PXWFCM_Helper::uuid(),
				'created_at' => current_time( 'mysql' ),
				'updated_at' => current_time( 'mysql' ),
			)
		);
	}
}
