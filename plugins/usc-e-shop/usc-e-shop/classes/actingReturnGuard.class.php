<?php
/**
 * Acting return guard.
 *
 * Helpers that check the settlement returns and notices.
 *
 * @package  Welcart
 * @author   Welcart Inc.
 * @since    2.12.10
 */

defined( 'ABSPATH' ) || exit;

/**
 * Acting return guard.
 */
class USCES_ACTING_RETURN_GUARD {

	/**
	 * Session key that holds the transaction keys issued for the current shopper.
	 *
	 * @var string
	 */
	const SESSION_KEY = 'usces_acting_issued_key';

	/**
	 * Option that records the ways to confirm the payment that have worked at least once in this shop.
	 *
	 * @var string
	 */
	const VERIFIED_CHANNEL_OPTION = 'usces_acting_verified_channel';

	/**
	 * Access log type of the mark that a verified payment notice arrived before the order was registered.
	 *
	 * @var string
	 */
	const PAID_NOTICE_TYPE = 'acting_paid_notice';

	/**
	 * Log type of the one-time token that allows a return without the shopper's session to restore the saved order data.
	 * It is kept apart from the tokens of the payment classes ( 'acting_restore_auth' ).
	 *
	 * @var string
	 */
	const RESTORE_AUTH_TYPE = 'acting_return_restore_auth';

	/**
	 * Lifetime of the restore token, in seconds. It is longer than the session, because the token is used when the session has expired.
	 *
	 * @var int
	 */
	const RESTORE_AUTH_TTL = 3600;

	/**
	 * Name of the request parameter that carries the restore token. It is short, because it goes into the return URL.
	 *
	 * @var string
	 */
	const RESTORE_AUTH_PARAM = 'rauth';

	/**
	 * Log type of the record of a payment made by the shop server: the key of the order data it was made for, and its amount.
	 *
	 * @var string
	 */
	const CHARGE_RECORD_TYPE = 'acting_charge';

	/**
	 * Lifetime of the charge record, in seconds.
	 *
	 * @var int
	 */
	const CHARGE_RECORD_TTL = 86400;

	/**
	 * Default maximum length ( bytes ) of a return URL with the restore token.
	 * The settlement companies limit the length of the return URL; when the URL with the token would be longer,
	 * the token is not added and the return URL is handed over unchanged ( the return then needs the shopper's session, as before ).
	 *
	 * @var int
	 */
	const RESTORE_AUTH_URL_MAX_LENGTH = 256;

	/**
	 * Maximum length ( bytes ) of the return URL in the connection specifications of each settlement company.
	 * Remise: RETURL 240 bytes ( card and multi payment ). Telecom Credit: redirect_url 255. PaymentFor: OKURL 100 bytes.
	 * The payment methods not listed here use RESTORE_AUTH_URL_MAX_LENGTH.
	 *
	 * @var array
	 */
	private static $restore_auth_url_max_lengths = array(
		'remise_card'       => 240,
		'remise_conv'       => 240,
		'telecom_card'      => 255,
		'digitalcheck_card' => 100,
	);

	/**
	 * Transaction keys whose restore token has been verified in this request.
	 *
	 * @var array
	 */
	private static $restore_authorized = array();

	/**
	 * Whether this request is a settlement notice that the payment module has verified with the settlement company.
	 *
	 * @var bool
	 */
	private static $verified_notice = false;

	/**
	 * Remember the transaction key issued for the current shopper.
	 * Call this when the key is handed to the settlement company (confirmation page, or the server-side capture).
	 *
	 * @param string $acting Acting name (e.g. 'mizuho_card').
	 * @param string $key    Transaction key.
	 * @return void
	 */
	public static function issue_key( $acting, $key ) {
		if ( ! is_string( $acting ) || '' === $acting || ! is_scalar( $key ) || '' === (string) $key ) {
			return;
		}
		if ( ! isset( $_SESSION[ self::SESSION_KEY ] ) || ! is_array( $_SESSION[ self::SESSION_KEY ] ) ) {
			$_SESSION[ self::SESSION_KEY ] = array();
		}
		$_SESSION[ self::SESSION_KEY ][ $acting ] = (string) $key;
	}

	/**
	 * Whether the transaction key returned by the browser is the one issued for the current shopper.
	 * The key is consumed when it matches.
	 *
	 * @param string $acting Acting name.
	 * @param mixed  $key    Transaction key returned by the browser.
	 * @return bool
	 */
	public static function verify_issued_key( $acting, $key ) {
		if ( ! is_string( $acting ) || '' === $acting || ! is_scalar( $key ) || '' === (string) $key ) {
			return false;
		}
		if ( empty( $_SESSION[ self::SESSION_KEY ][ $acting ] ) || ! is_string( $_SESSION[ self::SESSION_KEY ][ $acting ] ) ) {
			return false;
		}
		if ( ! hash_equals( $_SESSION[ self::SESSION_KEY ][ $acting ], (string) $key ) ) {
			return false;
		}
		unset( $_SESSION[ self::SESSION_KEY ][ $acting ] );
		return true;
	}

	/**
	 * Whether the transaction key sent by the browser is the one issued for the current shopper.
	 * Unlike verify_issued_key(), the key is kept (it is checked again on the browser return).
	 *
	 * @param string $acting Acting name.
	 * @param mixed  $key    Transaction key sent by the browser.
	 * @return bool
	 */
	public static function is_issued_key( $acting, $key ) {
		if ( ! is_string( $acting ) || '' === $acting || ! is_scalar( $key ) || '' === (string) $key ) {
			return false;
		}
		if ( empty( $_SESSION[ self::SESSION_KEY ][ $acting ] ) || ! is_string( $_SESSION[ self::SESSION_KEY ][ $acting ] ) ) {
			return false;
		}
		return hash_equals( $_SESSION[ self::SESSION_KEY ][ $acting ], (string) $key );
	}

	/**
	 * Mark the order as paid and add the points, unless it is already paid.
	 * Call this only from a payment notice whose source has been verified.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function mark_order_receipted( $order_id ) {
		global $usces, $wpdb;

		$order_id = (int) $order_id;
		if ( 0 >= $order_id ) {
			return;
		}
		$order_status = $wpdb->get_var( $wpdb->prepare( "SELECT `order_status` FROM {$wpdb->prefix}usces_order WHERE `ID` = %d", $order_id ) );
		if ( null === $order_status || $usces->is_status( 'receipted', $order_status ) ) {
			return; // Not found, or already paid: do not add the points twice.
		}
		usces_change_order_receipt( $order_id, 'receipted' );
		usces_action_acting_getpoint( $order_id );
	}

	/**
	 * Remove "pending" from a card order whose payment has been confirmed, and add the points.
	 * The order then has no payment status, like a card order registered after the confirmation.
	 * Call this only when the payment has been confirmed: in a payment notice whose source and amount have been verified,
	 * on the browser return that uses the mark left by such a notice, or when the shop server received the result directly.
	 *
	 * The payment was made for the order data saved under the transaction key ( the confirmation page, or the purchase ).
	 * "pending" is removed only when the order has the same total as that order data: an order registered from a cart
	 * changed after the confirmation page stays "pending".
	 *
	 * @param int    $order_id    Order ID.
	 * @param string $control_key Transaction key of the order data the payment was made for.
	 * @return bool True when "pending" was removed by this call.
	 */
	public static function mark_order_settled( $order_id, $control_key ) {
		global $usces, $wpdb;

		$order_id = (int) $order_id;
		if ( 0 >= $order_id ) {
			return false;
		}
		$order_total = self::get_order_total_amount( $order_id );
		if ( null === $order_total ) {
			return false;
		}
		$control_total = self::get_acting_data_order_total( $control_key );
		if ( null === $control_total ) {
			// The order data has been deleted on the admin page: it cannot be compared, so remove "pending" as before.
			self::save_amount_log( $control_key, 'AMOUNT NOT CHECKED (NO ORDER DATA, order ' . $order_id . ')' );
		} elseif ( ! self::is_same_amount( $order_total, $control_total ) ) {
			self::save_amount_log( $control_key, 'SETTLE REFUSED: AMOUNT MISMATCH (order ' . $order_id . ' ' . $order_total . ', confirmed ' . $control_total . ')' );
			return false;
		}
		// Only the call that actually removes "pending" adds the points ( a notice sent again changes nothing ).
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}usces_order SET `order_status` = REPLACE( REPLACE( `order_status`, 'pending,', '' ), 'pending', '' ) WHERE `ID` = %d AND LOCATE( 'pending', `order_status` ) > 0",
				$order_id
			)
		);
		if ( 1 !== (int) $updated ) {
			return false;
		}
		$usces->set_order_meta_value( 'receipted_date', get_date_from_gmt( gmdate( 'Y-m-d H:i:s', time() ) ), $order_id );
		usces_action_acting_getpoint( $order_id );
		return true;
	}

	/**
	 * Whether the order registered now is a card payment of the given settlement that has not been confirmed yet.
	 * Used by usces_filter_reg_orderdata_status: a card order is registered as "pending" unless this request
	 * is a payment notice whose source and amount have been verified.
	 *
	 * @param string $status     Order status.
	 * @param array  $entry      Entry data.
	 * @param string $settlement Settlement name of the card payment ( e.g. 'acting_remise_card' ).
	 * @return string
	 */
	public static function pending_status_unless_verified( $status, $entry, $settlement ) {
		global $usces;

		if ( empty( $entry['order']['payment_name'] ) ) {
			return $status;
		}
		$payment = $usces->getPayments( $entry['order']['payment_name'] );
		if ( ! isset( $payment['settlement'] ) || $settlement !== $payment['settlement'] ) {
			return $status;
		}
		if ( self::is_verified_notice() || false !== strpos( (string) $status, 'pending' ) ) {
			return $status;
		}
		return ( '' === (string) $status ) ? 'pending' : 'pending,' . $status;
	}

	/**
	 * Keep a mark that a verified payment notice arrived before the order was registered.
	 *
	 * @param string $acting Acting name.
	 * @param string $key    Transaction key.
	 * @param array  $data   Notice data.
	 * @return bool
	 */
	public static function save_paid_notice( $acting, $key, $data = array() ) {
		global $wpdb;

		$acc_key = self::paid_notice_key( $acting, $key );
		if ( '' === $acc_key ) {
			return false;
		}
		self::delete_paid_notice( $acc_key );
		$res = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}usces_access ( `acc_key`, `acc_type`, `acc_value`, `acc_date` ) VALUES ( %s, %s, %s, %s )",
				$acc_key,
				self::PAID_NOTICE_TYPE,
				usces_serialize( $data ),
				current_time( 'Y-m-d' )
			)
		);
		return (bool) $res;
	}

	/**
	 * Use the mark that a verified payment notice arrived before the order was registered.
	 *
	 * @param string $acting Acting name.
	 * @param string $key    Transaction key.
	 * @return bool True when the mark existed (it is deleted).
	 */
	public static function consume_paid_notice( $acting, $key ) {
		$acc_key = self::paid_notice_key( $acting, $key );
		if ( '' === $acc_key ) {
			return false;
		}
		return ( 0 < (int) self::delete_paid_notice( $acc_key ) );
	}

	/**
	 * Use the mark that a verified payment notice arrived before the order was registered, and return its notice data.
	 *
	 * @param string $acting Acting name.
	 * @param string $key    Transaction key.
	 * @return array|null Notice data when the mark existed (it is deleted), or null.
	 */
	public static function pull_paid_notice( $acting, $key ) {
		global $wpdb;

		$acc_key = self::paid_notice_key( $acting, $key );
		if ( '' === $acc_key ) {
			return null;
		}
		$value = $wpdb->get_var(
			$wpdb->prepare( "SELECT `acc_value` FROM {$wpdb->prefix}usces_access WHERE `acc_type` = %s AND `acc_key` = %s LIMIT 1", self::PAID_NOTICE_TYPE, $acc_key )
		);
		if ( null === $value || 0 >= (int) self::delete_paid_notice( $acc_key ) ) {
			return null; // No mark, or another request has just used it.
		}
		$data = usces_unserialize( $value );
		return ( is_array( $data ) ) ? $data : array();
	}

	/**
	 * Access key of the paid notice mark. The column is VARCHAR(50), so a long key is hashed.
	 *
	 * @param string $acting Acting name.
	 * @param string $key    Transaction key.
	 * @return string
	 */
	private static function paid_notice_key( $acting, $key ) {
		if ( ! is_string( $acting ) || '' === $acting || ! is_scalar( $key ) || '' === (string) $key ) {
			return '';
		}
		$acc_key = $acting . ':' . (string) $key;
		if ( 50 < strlen( $acc_key ) ) {
			$acc_key = md5( $acc_key );
		}
		return $acc_key;
	}

	/**
	 * Delete the paid notice mark.
	 *
	 * @param string $acc_key Access key.
	 * @return int|bool Number of deleted rows, or false on error.
	 */
	private static function delete_paid_notice( $acc_key ) {
		global $wpdb;

		return $wpdb->query(
			$wpdb->prepare( "DELETE FROM {$wpdb->prefix}usces_access WHERE `acc_type` = %s AND `acc_key` = %s", self::PAID_NOTICE_TYPE, $acc_key )
		);
	}

	/**
	 * Issue a one-time token for the transaction key.
	 * The token goes into the return URL handed to the settlement company, so that the shopper's return can restore
	 * the saved order data even when the session has expired. Only the hash is stored.
	 *
	 * @param string $key Transaction key ( the key of usces_save_order_acting_data() ).
	 * @return string Token, or '' when it could not be issued.
	 */
	public static function issue_restore_token( $key ) {
		global $wpdb;

		if ( ! is_scalar( $key ) || '' === (string) $key ) {
			return '';
		}
		try {
			// 128 bits, written in 22 URL-safe characters ( base64url without padding ) to keep the return URL short.
			$token = rtrim( strtr( base64_encode( random_bytes( 16 ) ), '+/', '-_' ), '=' );
		} catch ( Exception $e ) {
			return '';
		}
		$ttl  = (int) apply_filters( 'usces_filter_acting_restore_auth_ttl', self::RESTORE_AUTH_TTL );
		$data = array(
			'hash'   => hash( 'sha256', $token ),
			'expire' => time() + $ttl,
		);
		self::delete_restore_token( (string) $key );
		$res = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}usces_log ( `datetime`, `log`, `log_type`, `log_key` ) VALUES ( %s, %s, %s, %s )",
				current_time( 'mysql' ),
				usces_serialize( $data ),
				self::RESTORE_AUTH_TYPE,
				(string) $key
			)
		);
		return ( $res ) ? $token : '';
	}

	/**
	 * Add the restore token of the transaction key to a return URL.
	 * The URL is returned unchanged when the URL with the token would be longer than the settlement company accepts,
	 * or when no token can be issued. The return then needs the shopper's session, as before; the checks of the return are the same.
	 *
	 * @param string $url    Return URL.
	 * @param string $key    Transaction key.
	 * @param string $acting Acting name of the payment method ( e.g. 'remise_card' ), for the length limit filter and the log.
	 * @return string
	 */
	public static function add_restore_token( $url, $key, $acting = '' ) {
		$delim      = ( false === strpos( $url, '?' ) ) ? '?' : '&';
		$added      = $delim . self::RESTORE_AUTH_PARAM . '=' . str_repeat( 'x', 22 );
		$max_length = isset( self::$restore_auth_url_max_lengths[ $acting ] ) ? self::$restore_auth_url_max_lengths[ $acting ] : self::RESTORE_AUTH_URL_MAX_LENGTH;
		/**
		 * Maximum length ( bytes ) of the return URL with the restore token.
		 *
		 * @param int    $max_length Maximum length. The limit in the specifications of the settlement company, otherwise 256.
		 * @param string $acting     Acting name of the payment method.
		 * @param string $url        Return URL without the token.
		 */
		$max_length = (int) apply_filters( 'usces_filter_acting_restore_auth_url_max_length', $max_length, $acting, $url );
		if ( strlen( $url . $added ) > $max_length ) {
			usces_log( 'restore token not added ( return URL too long ) : acting=' . $acting . ' length=' . strlen( $url . $added ) . ' max=' . $max_length, 'acting_transaction.log' );
			return $url;
		}
		$token = self::issue_restore_token( $key );
		if ( '' === $token ) {
			return $url;
		}
		return $url . $delim . self::RESTORE_AUTH_PARAM . '=' . $token;
	}

	/**
	 * Whether the restore token for the transaction key is valid. The token is consumed when it matches.
	 * Once verified, the same key is authorized for the rest of the request ( the result check and the session restore both ask ).
	 *
	 * @param string $key   Transaction key.
	 * @param mixed  $token Token sent by the browser.
	 * @return bool
	 */
	public static function verify_restore_token( $key, $token ) {
		global $wpdb;

		if ( ! is_scalar( $key ) || '' === (string) $key ) {
			return false;
		}
		$key = (string) $key;
		if ( ! empty( self::$restore_authorized[ $key ] ) ) {
			return true;
		}
		if ( ! is_string( $token ) || '' === $token ) {
			return false;
		}
		$data = usces_unserialize(
			$wpdb->get_var(
				$wpdb->prepare( "SELECT `log` FROM {$wpdb->prefix}usces_log WHERE `log_type` = %s AND `log_key` = %s ORDER BY `ID` DESC LIMIT 1", self::RESTORE_AUTH_TYPE, $key )
			)
		);
		if ( ! is_array( $data ) || empty( $data['hash'] ) || empty( $data['expire'] ) ) {
			return false;
		}
		if ( (int) $data['expire'] < time() ) {
			self::delete_restore_token( $key );
			return false;
		}
		if ( ! hash_equals( (string) $data['hash'], hash( 'sha256', $token ) ) ) {
			return false;
		}
		/* Consume the token. Only the request that actually deletes it is authorized. */
		if ( 0 >= (int) self::delete_restore_token( $key ) ) {
			return false;
		}
		self::$restore_authorized[ $key ] = true;
		return true;
	}

	/**
	 * Whether the current request carries a valid restore token for the transaction key.
	 *
	 * @param string $key Transaction key.
	 * @return bool
	 */
	public static function is_restore_authorized( $key ) {
		$token = ( isset( $_REQUEST[ self::RESTORE_AUTH_PARAM ] ) && is_string( $_REQUEST[ self::RESTORE_AUTH_PARAM ] ) ) ? sanitize_text_field( wp_unslash( $_REQUEST[ self::RESTORE_AUTH_PARAM ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return self::verify_restore_token( $key, $token );
	}

	/**
	 * Mark this request as a settlement notice that has been verified with the settlement company
	 * ( e.g. the payment was confirmed through the settlement company's API ).
	 * Such a notice is sent server to server without the shopper's session, so it may restore the saved order data to register the order.
	 * Call this only after the verification, and only in a request that is not a shopper's browser request.
	 *
	 * @return void
	 */
	public static function set_verified_notice() {
		self::$verified_notice = true;
	}

	/**
	 * Whether this request has been marked as a verified settlement notice.
	 *
	 * @return bool
	 */
	public static function is_verified_notice() {
		return self::$verified_notice;
	}

	/**
	 * Delete the restore tokens that have expired without being used ( the shopper did not come back ).
	 * wc_cron ( daily )
	 *
	 * @return void
	 */
	public static function clear_expired_restore_tokens() {
		global $wpdb;

		$ttl = (int) apply_filters( 'usces_filter_acting_restore_auth_ttl', self::RESTORE_AUTH_TTL );
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}usces_log WHERE `log_type` = %s AND `datetime` < %s",
				self::RESTORE_AUTH_TYPE,
				date_i18n( 'Y-m-d H:i:s', (int) current_time( 'timestamp' ) - max( $ttl, 0 ) )
			)
		);
	}

	/**
	 * Delete the restore token of the transaction key.
	 *
	 * @param string $key Transaction key.
	 * @return int|bool Number of deleted rows, or false on error.
	 */
	private static function delete_restore_token( $key ) {
		global $wpdb;

		return $wpdb->query(
			$wpdb->prepare( "DELETE FROM {$wpdb->prefix}usces_log WHERE `log_type` = %s AND `log_key` = %s", self::RESTORE_AUTH_TYPE, $key )
		);
	}

	/**
	 * Total amount of the order (the same formula as USCES_ORDER_DATA).
	 *
	 * @param int $order_id Order ID.
	 * @return int|null Total amount, or null when the order is not found.
	 */
	public static function get_order_total_price( $order_id ) {
		global $wpdb;

		$order = $wpdb->get_row(
			$wpdb->prepare( "SELECT `order_item_total_price`, `order_usedpoint`, `order_discount`, `order_shipping_charge`, `order_cod_fee`, `order_tax` FROM {$wpdb->prefix}usces_order WHERE `ID` = %d", (int) $order_id ),
			ARRAY_A
		);
		if ( ! $order ) {
			return null;
		}
		$total = $order['order_item_total_price'] - $order['order_usedpoint'] + $order['order_discount'] + $order['order_shipping_charge'] + $order['order_cod_fee'] + $order['order_tax'];
		if ( 0 > $total ) {
			$total = 0;
		}
		return (int) round( $total );
	}

	/**
	 * Total amount of the order, in 2 decimal places ( the same formula as get_order_total_price() ).
	 * Used to compare with the order data saved under the transaction key, also for a shop in a foreign currency.
	 *
	 * @param int $order_id Order ID.
	 * @return float|null Total amount, or null when the order is not found.
	 */
	public static function get_order_total_amount( $order_id ) {
		global $wpdb;

		$order = $wpdb->get_row(
			$wpdb->prepare( "SELECT `order_item_total_price`, `order_usedpoint`, `order_discount`, `order_shipping_charge`, `order_cod_fee`, `order_tax` FROM {$wpdb->prefix}usces_order WHERE `ID` = %d", (int) $order_id ),
			ARRAY_A
		);
		if ( ! $order ) {
			return null;
		}
		$total = (float) $order['order_item_total_price'] - (float) $order['order_usedpoint'] + (float) $order['order_discount'] + (float) $order['order_shipping_charge'] + (float) $order['order_cod_fee'] + (float) $order['order_tax'];
		return round( max( $total, 0 ), 2 );
	}

	/**
	 * Total amount of the order data saved under the transaction key, by the same formula as the order total.
	 * total_full_price is not used: another plugin can change it with usces_filter_set_cart_fees_total_full_price,
	 * and the order total is calculated from these fields.
	 *
	 * @param string $key Transaction key.
	 * @return float|null Total amount in 2 decimal places, or null when the data is not found.
	 */
	public static function get_acting_data_order_total( $key ) {
		if ( ! is_scalar( $key ) || '' === (string) $key ) {
			return null;
		}
		$acting_data = usces_get_acting_data( (string) $key );
		if ( empty( $acting_data['datetime'] ) || ! isset( $acting_data['usces_entry']['order'] ) || ! is_array( $acting_data['usces_entry']['order'] ) ) {
			return null;
		}
		$order  = $acting_data['usces_entry']['order'];
		$total  = 0.0;
		$fields = array(
			'total_items_price' => 1,
			'usedpoint'         => -1,
			'discount'          => 1,
			'shipping_charge'   => 1,
			'cod_fee'           => 1,
			'tax'               => 1,
		);
		foreach ( $fields as $field => $sign ) {
			if ( ! isset( $order[ $field ] ) || ! is_numeric( $order[ $field ] ) ) {
				return null;
			}
			$total += $sign * (float) $order[ $field ];
		}
		return round( max( $total, 0 ), 2 );
	}

	/**
	 * Whether the current cart and entry are the same as the order data saved under the transaction key.
	 * Both the item total of the cart and the total of the entry are compared: the entry total is recalculated only
	 * when the fees are calculated again, so an item added to the cart without opening the confirmation page again
	 * changes only the cart.
	 *
	 * @param string $key Transaction key.
	 * @return bool|null True when they are the same, false when they differ, null when the order data is not found.
	 */
	public static function is_entry_matched_acting_data( $key ) {
		global $usces;

		if ( ! is_scalar( $key ) || '' === (string) $key ) {
			return null;
		}
		$acting_data = usces_get_acting_data( (string) $key );
		if ( empty( $acting_data['datetime'] ) ) {
			return null;
		}
		$saved_cart = self::get_saved_cart_rows( $acting_data );
		$cart       = $usces->cart->get_cart();
		if ( empty( $saved_cart ) || empty( $cart ) ) {
			return false; // get_total_price() reads the session cart when it is given an empty cart.
		}
		if ( ! self::is_same_amount( $usces->get_total_price(), $usces->get_total_price( $saved_cart ) ) ) {
			return false;
		}
		$entry = $usces->cart->get_entry();
		if ( ! isset( $entry['order']['total_full_price'], $acting_data['usces_entry']['order']['total_full_price'] ) ) {
			return false;
		}
		return self::is_same_amount( $entry['order']['total_full_price'], $acting_data['usces_entry']['order']['total_full_price'] );
	}

	/**
	 * Whether the order registered from the current session is the one paid for: the entry total is the amount of the payment,
	 * and the items in the cart are the items the entry total was calculated for ( the order item total is taken from the cart ).
	 *
	 * @param mixed $amount Amount of the payment ( the entry total when the payment was made ).
	 * @return bool
	 */
	public static function is_session_paid_amount( $amount ) {
		global $usces;

		$entry = $usces->cart->get_entry();
		if ( ! isset( $entry['order']['total_full_price'], $entry['order']['total_items_price'] ) || empty( $usces->cart->get_cart() ) ) {
			return false;
		}
		return self::is_same_amount( $entry['order']['total_full_price'], $amount )
			&& self::is_same_amount( $usces->get_total_price(), $entry['order']['total_items_price'] );
	}

	/**
	 * Rows of the cart saved in the order data, in the form of $usces->cart->get_cart().
	 * The order data keeps the session cart as it is ( keyed by the serial ), so it is converted by the same method.
	 *
	 * @param array $acting_data Order data ( usces_get_acting_data() ).
	 * @return array
	 */
	private static function get_saved_cart_rows( $acting_data ) {
		global $usces;

		if ( empty( $acting_data['usces_cart'] ) || ! is_array( $acting_data['usces_cart'] ) ) {
			return array();
		}
		$has_cart = isset( $_SESSION['usces_cart'] );
		$current  = $has_cart ? $_SESSION['usces_cart'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Kept as it is and put back below.

		$_SESSION['usces_cart'] = $acting_data['usces_cart'];
		$rows                   = $usces->cart->get_cart();
		if ( $has_cart ) {
			$_SESSION['usces_cart'] = $current;
		} else {
			unset( $_SESSION['usces_cart'] );
		}
		return $rows;
	}

	/**
	 * Compare two amounts in 2 decimal places.
	 *
	 * @param mixed $amount1 Amount.
	 * @param mixed $amount2 Amount.
	 * @return bool
	 */
	public static function is_same_amount( $amount1, $amount2 ) {
		if ( ! is_numeric( $amount1 ) || ! is_numeric( $amount2 ) ) {
			return false;
		}
		return ( 0 === (int) round( ( (float) $amount1 - (float) $amount2 ) * 100 ) );
	}

	/**
	 * Save the result of an amount check in the settlement error log ( shown on the admin page ).
	 *
	 * @param string $key    Transaction key.
	 * @param string $result Result.
	 * @param string $acting Acting name.
	 * @return void
	 */
	public static function save_amount_log( $key, $result, $acting = '' ) {
		usces_save_order_acting_error(
			array(
				'acting' => ( '' !== $acting ) ? $acting : 'amount_check',
				'key'    => is_scalar( $key ) ? (string) $key : '',
				'result' => $result,
			)
		);
	}

	/**
	 * Record which order data a payment was made for, and its amount, under the settlement company's transaction ID.
	 * The record is read when the shopper comes back after the payment, to check that the cart has not been changed.
	 *
	 * @param string $acting      Acting name.
	 * @param string $txn         Transaction ID of the settlement company.
	 * @param string $control_key Transaction key of the order data.
	 * @param mixed  $amount      Amount of the payment.
	 * @return bool
	 */
	public static function save_charge_record( $acting, $txn, $control_key, $amount ) {
		global $wpdb;

		$log_key = self::charge_record_key( $acting, $txn );
		if ( '' === $log_key || ! is_scalar( $control_key ) || '' === (string) $control_key || ! is_numeric( $amount ) ) {
			return false;
		}
		$wpdb->query(
			$wpdb->prepare( "DELETE FROM {$wpdb->prefix}usces_log WHERE `log_type` = %s AND `log_key` = %s", self::CHARGE_RECORD_TYPE, $log_key )
		);
		$data = array(
			'control_key' => (string) $control_key,
			'amount'      => round( (float) $amount, 2 ),
		);
		return (bool) $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}usces_log ( `datetime`, `log`, `log_type`, `log_key` ) VALUES ( %s, %s, %s, %s )",
				current_time( 'mysql' ),
				usces_serialize( $data ),
				self::CHARGE_RECORD_TYPE,
				$log_key
			)
		);
	}

	/**
	 * Read the record of a payment. The record is not deleted ( it is deleted by wc_cron ).
	 *
	 * @param string $acting Acting name.
	 * @param string $txn    Transaction ID of the settlement company.
	 * @return array|null Array of control_key and amount, or null when there is no record.
	 */
	public static function get_charge_record( $acting, $txn ) {
		global $wpdb;

		$log_key = self::charge_record_key( $acting, $txn );
		if ( '' === $log_key ) {
			return null;
		}
		$data = usces_unserialize(
			$wpdb->get_var(
				$wpdb->prepare( "SELECT `log` FROM {$wpdb->prefix}usces_log WHERE `log_type` = %s AND `log_key` = %s ORDER BY `ID` DESC LIMIT 1", self::CHARGE_RECORD_TYPE, $log_key )
			)
		);
		if ( ! is_array( $data ) || empty( $data['control_key'] ) || ! isset( $data['amount'] ) ) {
			return null;
		}
		return array(
			'control_key' => (string) $data['control_key'],
			'amount'      => (float) $data['amount'],
		);
	}

	/**
	 * Delete the records of payments older than one day.
	 * wc_cron ( daily )
	 *
	 * @return void
	 */
	public static function clear_expired_charge_records() {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}usces_log WHERE `log_type` = %s AND `datetime` < %s",
				self::CHARGE_RECORD_TYPE,
				date_i18n( 'Y-m-d H:i:s', (int) current_time( 'timestamp' ) - self::CHARGE_RECORD_TTL )
			)
		);
	}

	/**
	 * Log key of the record of a payment. The column is VARCHAR(255), so a long key is hashed.
	 *
	 * @param string $acting Acting name.
	 * @param string $txn    Transaction ID of the settlement company.
	 * @return string
	 */
	private static function charge_record_key( $acting, $txn ) {
		if ( ! is_string( $acting ) || '' === $acting || ! is_scalar( $txn ) || '' === (string) $txn ) {
			return '';
		}
		$log_key = $acting . ':' . (string) $txn;
		if ( 255 < strlen( $log_key ) ) {
			$log_key = md5( $log_key );
		}
		return $log_key;
	}

	/**
	 * Total amount of the order data saved on the confirmation page ( usces_save_order_acting_data() ).
	 * It can be read even before the order is registered.
	 *
	 * @param string $key Transaction key.
	 * @return int|null Total amount, or null when the data is not found.
	 */
	public static function get_acting_data_total( $key ) {
		if ( ! is_scalar( $key ) || '' === (string) $key ) {
			return null;
		}
		$acting_data = usces_get_acting_data( (string) $key );
		if ( empty( $acting_data['datetime'] ) || ! isset( $acting_data['usces_entry']['order']['total_full_price'] ) ) {
			return null;
		}
		return (int) round( (float) usces_crform( $acting_data['usces_entry']['order']['total_full_price'], false, false, 'return', false ) );
	}

	/**
	 * Compare the amount in a payment notice with the expected amount.
	 *
	 * @param mixed    $notice_amount Amount in the notice.
	 * @param int|null $expected      Expected amount.
	 * @return bool|null True when they match, false when they differ, null when they cannot be compared.
	 */
	public static function is_amount_matched( $notice_amount, $expected ) {
		if ( null === $expected || ! is_scalar( $notice_amount ) || ! is_numeric( (string) $notice_amount ) ) {
			return null;
		}
		return ( (int) round( (float) $notice_amount ) === (int) $expected );
	}

	/**
	 * Record that a way to confirm the payment ( a payment notice or an inquiry to the settlement company ) has worked in this shop.
	 * Until it has worked once, the shop may not be set up for it, so an order is not left "pending" for want of it.
	 *
	 * @param string $channel Name of the way to confirm ( e.g. 'epsilon_sales_check' ).
	 * @return void
	 */
	public static function mark_channel_verified( $channel ) {
		if ( ! is_string( $channel ) || '' === $channel || self::is_channel_verified( $channel ) ) {
			return;
		}
		$channels = get_option( self::VERIFIED_CHANNEL_OPTION, array() );
		if ( ! is_array( $channels ) ) {
			$channels = array();
		}
		$channels[ $channel ] = time();
		update_option( self::VERIFIED_CHANNEL_OPTION, $channels, false );
	}

	/**
	 * Whether the way to confirm the payment has worked at least once in this shop.
	 *
	 * @param string $channel Name of the way to confirm.
	 * @return bool
	 */
	public static function is_channel_verified( $channel ) {
		$channels = get_option( self::VERIFIED_CHANNEL_OPTION, array() );
		return ( is_array( $channels ) && ! empty( $channels[ $channel ] ) );
	}
}
