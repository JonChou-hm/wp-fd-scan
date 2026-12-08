<?php
/**
 * Sales put on hold at the till.
 *
 * A customer remembers one more thing and walks back into the shop, and the
 * next one is already waiting with their goods on the counter. The first
 * basket is set aside here and picked up again later, on this till or on
 * another device logged in to the same shop.
 *
 * Kept in one option rather than as draft orders on purpose: a draft order
 * shows up in the order list, in reports and in stock reservations, and a
 * basket on hold is none of those things yet.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Storage for baskets on hold.
 */
class CounterPOS_Parked {

	const OPTION = 'counterpos_parked';

	const MAX = 30;

	/**
	 * Every basket on hold, newest first.
	 *
	 * @return array[]
	 */
	public static function all() {
		$lijst = get_option( self::OPTION, array() );
		if ( ! is_array( $lijst ) ) {
			return array();
		}
		usort(
			$lijst,
			static function ( $a, $b ) {
				return ( $b['created'] ?? 0 ) <=> ( $a['created'] ?? 0 );
			}
		);
		return array_values( $lijst );
	}

	/**
	 * Put a basket on hold.
	 *
	 * Only what the till needs to show the basket again is kept, cleaned. The
	 * prices are for display: when the sale is finally checked out, the order
	 * is built from the products as they are at that moment, as always.
	 *
	 * @param array $data Basket from the till.
	 * @return array|WP_Error The stored entry.
	 */
	public static function add( array $data ) {
		$regels = array();
		foreach ( (array) ( $data['lines'] ?? array() ) as $regel ) {
			$id     = absint( $regel['id'] ?? 0 );
			$aantal = (int) ( $regel['qty'] ?? 0 );
			if ( ! $id || $aantal < 1 ) {
				continue;
			}
			$regels[] = array(
				'id'    => $id,
				'qty'   => min( 9999, $aantal ),
				'name'  => sanitize_text_field( (string) ( $regel['name'] ?? '' ) ),
				'sku'   => sanitize_text_field( (string) ( $regel['sku'] ?? '' ) ),
				'price' => round( (float) ( $regel['price'] ?? 0 ), 4 ),
				'stock' => isset( $regel['stock'] ) && null !== $regel['stock'] ? (int) $regel['stock'] : null,
				'image' => esc_url_raw( (string) ( $regel['image'] ?? '' ) ),
			);
		}

		if ( ! $regels ) {
			return new WP_Error( 'counterpos_empty', __( 'There is nothing in the basket.', 'tillbon' ), array( 'status' => 400 ) );
		}

		$klant = null;
		if ( ! empty( $data['customer'] ) && is_array( $data['customer'] ) ) {
			$klant = array(
				'user_id' => absint( $data['customer']['user_id'] ?? 0 ),
				'email'   => sanitize_email( (string) ( $data['customer']['email'] ?? '' ) ),
				'name'    => sanitize_text_field( (string) ( $data['customer']['name'] ?? '' ) ),
			);
		}

		$gebruiker = wp_get_current_user();
		$totaal    = 0.0;
		foreach ( $regels as $regel ) {
			$totaal += $regel['price'] * $regel['qty'];
		}

		$item = array(
			'id'            => strtolower( wp_generate_password( 10, false, false ) ),
			'created'       => time(),
			'by'            => $gebruiker ? $gebruiker->display_name : '',
			'label'         => sanitize_text_field( (string) ( $data['label'] ?? '' ) ),
			'lines'         => $regels,
			'customer'      => $klant,
			'discount'      => max( 0, (float) ( $data['discount'] ?? 0 ) ),
			'discount_type' => 'amount' === ( $data['discount_type'] ?? '' ) ? 'amount' : 'percent',
			'payment'       => sanitize_text_field( (string) ( $data['payment'] ?? '' ) ),
			'note'          => sanitize_textarea_field( (string) ( $data['note'] ?? '' ) ),
			'total'         => round( $totaal, 2 ),
		);

		$lijst   = self::all();
		$lijst[] = $item;
		if ( count( $lijst ) > self::MAX ) {
			return new WP_Error(
				'counterpos_too_many_parked',
				sprintf(
					/* translators: %d: maximum number of sales on hold. */
					__( 'There are already %d sales on hold. Finish or remove a few first.', 'tillbon' ),
					self::MAX
				),
				array( 'status' => 400 )
			);
		}
		update_option( self::OPTION, $lijst, false );

		return self::shape( $item );
	}

	/**
	 * Take a basket off hold, which removes it from the list.
	 *
	 * Taking and removing are one step, so two tills cannot both pick up the
	 * same basket and ring it up twice.
	 *
	 * @param string $id Entry id.
	 * @return array|WP_Error The entry as it was stored.
	 */
	public static function take( $id ) {
		$id    = sanitize_key( $id );
		$lijst = self::all();
		foreach ( $lijst as $i => $item ) {
			if ( ( $item['id'] ?? '' ) === $id ) {
				unset( $lijst[ $i ] );
				update_option( self::OPTION, array_values( $lijst ), false );
				return self::shape( $item );
			}
		}
		return new WP_Error( 'counterpos_no_parked', __( 'That sale is no longer on hold. Someone may have picked it up already.', 'tillbon' ), array( 'status' => 404 ) );
	}

	/**
	 * The entries as the till shows them in the list.
	 *
	 * @return array[]
	 */
	public static function listing() {
		return array_map( array( __CLASS__, 'shape' ), self::all() );
	}

	/**
	 * One entry, with a readable time.
	 *
	 * @param array $item Stored entry.
	 * @return array
	 */
	private static function shape( array $item ) {
		$stuks = 0;
		foreach ( (array) ( $item['lines'] ?? array() ) as $regel ) {
			$stuks += (int) $regel['qty'];
		}
		$item['pieces'] = $stuks;
		$item['when']   = wp_date( 'd/m H:i', (int) ( $item['created'] ?? time() ) );
		return $item;
	}
}
