<?php
/**
 * Opening and closing the till for the day.
 *
 * The point of a day close is not the report, it is the moment where the cash
 * in the drawer is compared with what the till says should be there. A
 * difference found the same evening is a mistake you can still explain; one
 * found a month later is just a hole in the accounts.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shifts and the cash count that ends them.
 */
class CounterPOS_Shift {

	const META = '_counterpos_shift';

	/**
	 * Table holding the shifts.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'counterpos_shifts';
	}

	/**
	 * Create or update the table. Called from the stocktake installer.
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collate = $wpdb->get_charset_collate();
		$tabel   = self::table();

		dbDelta(
			"CREATE TABLE {$tabel} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				opened DATETIME NOT NULL,
				opened_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
				float_start DECIMAL(12,2) NOT NULL DEFAULT 0,
				closed DATETIME NULL,
				closed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
				counted DECIMAL(12,2) NULL,
				expected DECIMAL(12,2) NULL,
				note TEXT NULL,
				PRIMARY KEY  (id),
				KEY closed (closed)
			) {$collate};"
		);
	}

	/**
	 * The shift that is currently open, if any.
	 *
	 * @return object|null
	 */
	public static function current() {
		global $wpdb;
		$tabel = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( "SELECT * FROM {$tabel} WHERE closed IS NULL ORDER BY id DESC LIMIT 1" );
	}

	/**
	 * Open the till.
	 *
	 * @param float $float_start Cash in the drawer to start with.
	 * @return int|WP_Error
	 */
	public static function open( $float_start = 0.0 ) {
		global $wpdb;

		if ( self::current() ) {
			return new WP_Error( 'counterpos_shift_open', __( 'The till is already open.', 'tillbon' ), array( 'status' => 400 ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			self::table(),
			array(
				'opened'      => current_time( 'mysql' ),
				'opened_by'   => get_current_user_id(),
				'float_start' => round( (float) $float_start, 2 ),
			),
			array( '%s', '%d', '%f' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Everything the close screen needs about a shift.
	 *
	 * @param int $id Shift id.
	 * @return array|WP_Error
	 */
	public static function figures( $id ) {
		$shift = self::row( $id );
		if ( ! $shift ) {
			return new WP_Error( 'counterpos_no_shift', __( 'That till session no longer exists.', 'tillbon' ), array( 'status' => 404 ) );
		}

		$orders = wc_get_orders(
			array(
				'limit'      => -1,
				'meta_key'   => self::META,   // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => (string) $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		$per_wijze = array();
		$omzet     = 0.0;
		$terug     = 0.0;
		$aantal    = 0;

		foreach ( (array) $orders as $order ) {
			if ( in_array( $order->get_status(), array( 'trash', 'cancelled', 'failed' ), true ) ) {
				continue;
			}

			$wijze = $order->get_payment_method_title();
			if ( ! isset( $per_wijze[ $wijze ] ) ) {
				$per_wijze[ $wijze ] = array(
					'method'   => $wijze,
					'count'    => 0,
					'total'    => 0.0,
					'refunded' => 0.0,
				);
			}

			$bruto  = (float) $order->get_total();
			$betaald = (float) $order->get_total_refunded();

			$per_wijze[ $wijze ]['count']++;
			$per_wijze[ $wijze ]['total']    += $bruto;
			$per_wijze[ $wijze ]['refunded'] += $betaald;

			$omzet += $bruto;
			$terug += $betaald;
			$aantal++;
		}

		$contant = (string) CounterPOS_Settings::get( 'cash_method' );

		// A cash method that is not one of the shop's own payment methods is a
		// misconfiguration. Better to say the drawer cannot be checked than to
		// hand someone a confident figure that quietly ignores their takings.
		if ( '' !== $contant && ! in_array( $contant, CounterPOS_Settings::payment_methods(), true ) ) {
			$contant = '';
		}

		$kas = null;
		if ( '' !== $contant && isset( $per_wijze[ $contant ] ) ) {
			$kas = (float) $shift->float_start
				+ $per_wijze[ $contant ]['total']
				- $per_wijze[ $contant ]['refunded'];
		} elseif ( '' !== $contant ) {
			$kas = (float) $shift->float_start;
		}

		$cijfers = array(
			'id'          => (int) $shift->id,
			'opened'      => mysql2date( 'd/m/Y H:i', $shift->opened ),
			'closed'      => $shift->closed ? mysql2date( 'd/m/Y H:i', $shift->closed ) : '',
			'float_start' => (float) $shift->float_start,
			'orders'      => $aantal,
			'turnover'    => round( $omzet - $terug, 2 ),
			'gross'       => round( $omzet, 2 ),
			'refunded'    => round( $terug, 2 ),
			'methods'     => array_values( $per_wijze ),
			'cash_method' => $contant,
			'expected'    => null === $kas ? null : round( $kas, 2 ),
			'counted'     => null === $shift->counted ? null : (float) $shift->counted,
			'note'        => (string) $shift->note,
			'breakdowns'  => array(),
		);

		/**
		 * Lets add-ons add their own split of the day, shown as extra tables
		 * on the close screen. Each breakdown is
		 * array( 'title' => string, 'rows' => array( array( 'label', 'count', 'total' ) ) ).
		 *
		 * @param array      $cijfers The figures.
		 * @param WC_Order[] $orders  The sales of this session.
		 */
		return apply_filters( 'counterpos_shift_figures', $cijfers, (array) $orders );
	}

	/**
	 * One shift row.
	 *
	 * @param int $id Shift id.
	 * @return object|null
	 */
	public static function row( $id ) {
		global $wpdb;
		$tabel = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tabel} WHERE id = %d", absint( $id ) ) );
	}

	/**
	 * Close the till and record what was actually in the drawer.
	 *
	 * @param int    $id      Shift id.
	 * @param float  $counted Cash counted.
	 * @param string $note    Anything worth remembering.
	 * @return array|WP_Error
	 */
	public static function close( $id, $counted, $note = '' ) {
		global $wpdb;

		$shift = self::row( $id );
		if ( ! $shift ) {
			return new WP_Error( 'counterpos_no_shift', __( 'That till session no longer exists.', 'tillbon' ), array( 'status' => 404 ) );
		}
		if ( $shift->closed ) {
			return new WP_Error( 'counterpos_shift_closed', __( 'This till session is already closed.', 'tillbon' ), array( 'status' => 400 ) );
		}

		$cijfers = self::figures( $id );
		if ( is_wp_error( $cijfers ) ) {
			return $cijfers;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			self::table(),
			array(
				'closed'    => current_time( 'mysql' ),
				'closed_by' => get_current_user_id(),
				'counted'   => round( (float) $counted, 2 ),
				'expected'  => null === $cijfers['expected'] ? null : $cijfers['expected'],
				'note'      => sanitize_textarea_field( $note ),
			),
			array( 'id' => absint( $id ) ),
			array( '%s', '%d', '%f', '%f', '%s' ),
			array( '%d' )
		);

		$cijfers = self::figures( $id );

		/**
		 * Fires once a till session is closed and its figures are final, for
		 * example to mail the day report.
		 *
		 * @param int   $id      Shift id.
		 * @param array $cijfers The figures as the close screen shows them.
		 */
		do_action( 'counterpos_shift_closed', absint( $id ), $cijfers );

		return $cijfers;
	}

	/**
	 * The sales stamped with a session, the same set the figures count.
	 *
	 * @param int $id Shift id.
	 * @return WC_Order[]
	 */
	public static function orders( $id ) {
		$orders = wc_get_orders(
			array(
				'limit'      => -1,
				'meta_key'   => self::META,   // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => (string) absint( $id ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return array_filter(
			(array) $orders,
			static function ( $order ) {
				return ! in_array( $order->get_status(), array( 'trash', 'cancelled', 'failed' ), true );
			}
		);
	}

	/**
	 * Correct a day close afterwards.
	 *
	 * A float typed wrong in the morning or a miscounted drawer should not stay
	 * in the books forever. The expected amount is worked out again from the
	 * sales, because a different float changes what should have been there.
	 *
	 * @param int    $id          Shift id.
	 * @param float  $float_start Opening float.
	 * @param float  $counted     Cash counted.
	 * @param string $note        Note.
	 * @return array|WP_Error
	 */
	public static function update( $id, $float_start, $counted, $note ) {
		global $wpdb;

		$shift = self::row( $id );
		if ( ! $shift ) {
			return new WP_Error( 'counterpos_no_shift', __( 'That till session no longer exists.', 'tillbon' ), array( 'status' => 404 ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			self::table(),
			array( 'float_start' => round( (float) $float_start, 2 ) ),
			array( 'id' => absint( $id ) ),
			array( '%f' ),
			array( '%d' )
		);

		if ( ! $shift->closed ) {
			return self::figures( $id );
		}

		$cijfers = self::figures( $id );
		if ( is_wp_error( $cijfers ) ) {
			return $cijfers;
		}

		$velden  = array(
			'counted' => null === $counted ? null : round( (float) $counted, 2 ),
			'note'    => sanitize_textarea_field( $note ),
		);
		$formaat = array( '%f', '%s' );

		if ( null !== $cijfers['expected'] ) {
			$velden['expected'] = $cijfers['expected'];
			$formaat[]          = '%f';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( self::table(), $velden, array( 'id' => absint( $id ) ), $formaat, array( '%d' ) );

		return self::figures( $id );
	}

	/**
	 * Remove a day close.
	 *
	 * Only the close itself goes. The sales in it are real orders and stay
	 * exactly as they are; they simply no longer belong to a session.
	 *
	 * @param int $id Shift id.
	 * @return true|WP_Error
	 */
	public static function delete( $id ) {
		global $wpdb;

		$shift = self::row( $id );
		if ( ! $shift ) {
			return new WP_Error( 'counterpos_no_shift', __( 'That till session no longer exists.', 'tillbon' ), array( 'status' => 404 ) );
		}
		if ( ! $shift->closed ) {
			return new WP_Error( 'counterpos_shift_open', __( 'Close the till before removing this session.', 'tillbon' ), array( 'status' => 400 ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::table(), array( 'id' => absint( $id ) ), array( '%d' ) );

		return true;
	}

	/**
	 * Earlier closes, newest first.
	 *
	 * @param int $limit How many.
	 * @return array[]
	 */
	public static function history( $limit = 20 ) {
		global $wpdb;
		$tabel = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rijen = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$tabel} WHERE closed IS NOT NULL ORDER BY id DESC LIMIT %d", max( 1, (int) $limit ) )
		);

		$uit = array();
		foreach ( (array) $rijen as $rij ) {
			$verschil = ( null === $rij->counted || null === $rij->expected )
				? null
				: round( (float) $rij->counted - (float) $rij->expected, 2 );

			$uit[] = array(
				'id'         => (int) $rij->id,
				'opened'     => mysql2date( 'd/m/Y H:i', $rij->opened ),
				'closed'     => mysql2date( 'd/m/Y H:i', $rij->closed ),
				'counted'    => null === $rij->counted ? null : (float) $rij->counted,
				'expected'   => null === $rij->expected ? null : (float) $rij->expected,
				'difference' => $verschil,
				'float'      => (float) $rij->float_start,
				'note'       => (string) $rij->note,
			);
		}
		return $uit;
	}

	/**
	 * Stamp a fresh sale with the shift it belongs to.
	 *
	 * @param WC_Order $order The order.
	 */
	public static function stamp( $order ) {
		$shift = self::current();
		if ( $shift ) {
			$order->update_meta_data( self::META, (string) $shift->id );
		}
	}
}
