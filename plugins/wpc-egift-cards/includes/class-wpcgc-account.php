<?php
defined( 'ABSPATH' ) || exit;

/**
 * My Account > Gift Cards tab for customers.
 */
class Wpcgc_Account {

	public static function init() {
		add_action( 'init', [ __CLASS__, 'add_endpoint' ] );
		add_filter( 'query_vars', [ __CLASS__, 'query_vars' ] );
		add_filter( 'woocommerce_account_menu_items', [ __CLASS__, 'menu_items' ] );
		add_action( 'woocommerce_account_gift-cards_endpoint', [ __CLASS__, 'content' ] );
		add_action( 'wp_ajax_wpcgc_frontend_get_transactions', [ __CLASS__, 'ajax_get_transactions' ] );
		add_action( 'wp_ajax_wpcgc_check_balance', [ __CLASS__, 'ajax_check_balance' ] );
		add_action( 'wp_ajax_nopriv_wpcgc_check_balance', [ __CLASS__, 'ajax_check_balance' ] );
	}

	public static function add_endpoint() {
		add_rewrite_endpoint( 'gift-cards', EP_ROOT | EP_PAGES );
	}

	public static function query_vars( $vars ) {
		$vars[] = 'gift-cards';
		return $vars;
	}

	public static function menu_items( $items ) {
		$new_items = [];
		foreach ( $items as $key => $label ) {
			$new_items[ $key ] = $label;
			if ( 'orders' === $key ) {
				$new_items['gift-cards'] = __( 'Gift Cards', 'wpc-egift-cards' );
			}
		}
		return $new_items;
	}

	public static function content() {
		$user  = wp_get_current_user();
		$email = $user->user_email;

		// Cards received
		$received = Wpcgc_Card_Manager::get_by_recipient( $email );

		// Cards purchased (via orders)
		global $wpdb;
		$cards_table = Wpcgc_Install::cards_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$purchased = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$cards_table} WHERE sender_email = %s ORDER BY created_at DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$email
		) );

		include WPCGC_DIR . 'templates/myaccount/gift-cards.php';
	}

	/**
	 * Check balance shortcode [wpcgc_check_balance].
	 */
	public static function check_balance_shortcode( $atts ) {
		ob_start();
		include WPCGC_DIR . 'templates/shortcodes/check-balance.php';
		return ob_get_clean();
	}

	/**
	 * AJAX: Check balance.
	 */
	public static function ajax_check_balance() {
		check_ajax_referer( 'wpcgc-nonce', 'nonce' );

		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? 'unknown' ) );
		$limit_key = 'wpcgc_check_limit_' . md5( $ip );
		$attempts  = (int) get_transient( $limit_key );

		if ( $attempts > 15 ) {
			wp_send_json_error( [ 'message' => __( 'Too many attempts. Please try again later.', 'wpc-egift-cards' ) ] );
		}
		
		// Increment attempts (expires in 1 hour)
		set_transient( $limit_key, $attempts + 1, HOUR_IN_SECONDS );

		$code = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ?? '' ) ) : '';

		if ( empty( $code ) ) {
			wp_send_json_error( [ 'message' => __( 'Please enter a gift card code.', 'wpc-egift-cards' ) ] );
		}

		$card = Wpcgc_Card_Manager::get_by_code( $code );

		if ( ! $card ) {
			wp_send_json_error( [ 'message' => __( 'Invalid gift card code.', 'wpc-egift-cards' ) ] );
		}

		$formatted = wc_price( $card->current_balance, [ 'currency' => $card->currency ] );

		// Only successful requests might clear/reduce the limit if we wanted, but we can just leave it as an hourly limit.
		
		wp_send_json_success( [
			/* translators: %s: formatted gift card balance */
			'balance' => sprintf( __( 'Balance: %s', 'wpc-egift-cards' ), $formatted ),
			/* translators: %s: expiration date */
			'details' => $card->expires_at ? sprintf( __( 'Expires on %s', 'wpc-egift-cards' ), wp_date( get_option( 'date_format' ), strtotime( $card->expires_at ) ) ) : __( 'Never expires', 'wpc-egift-cards' ),
		] );
	}

	/**
	 * AJAX fetch transactions for frontend.
	 */
	public static function ajax_get_transactions() {
		check_ajax_referer( 'wpcgc-nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Please log in.', 'wpc-egift-cards' ) ] );
		}

		$card_id = absint( wp_unslash( $_POST['card_id'] ?? 0 ) );
		$card    = Wpcgc_Card_Manager::get( $card_id );

		if ( ! $card ) {
			wp_send_json_error( [ 'message' => __( 'Card not found.', 'wpc-egift-cards' ) ] );
		}

		$current_user = wp_get_current_user();
		if ( $current_user->user_email !== $card->recipient_email ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'wpc-egift-cards' ) ] );
		}

		global $wpdb;
		$table = Wpcgc_Install::transactions_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$transactions = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE card_id = %d ORDER BY created_at DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$card_id
		) );

		ob_start();
		if ( empty( $transactions ) ) {
			echo '<tr><td colspan="5" style="text-align:center;">' . esc_html__( 'No transactions found.', 'wpc-egift-cards' ) . '</td></tr>';
		} else {
			foreach ( $transactions as $txn ) {
				$amount  = ( 'credit' === $txn->type ? '+' : '-' ) . wc_price( $txn->amount, [ 'currency' => $card->currency ] );
				$balance = wc_price( $txn->balance_after, [ 'currency' => $card->currency ] );
				$date    = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $txn->created_at ) );

				echo '<tr>';
				echo '<td>' . esc_html( ucfirst( $txn->type ) ) . '</td>';
				echo '<td>' . wp_kses_post( $amount ) . '</td>';
				echo '<td>' . wp_kses_post( $balance ) . '</td>';
				echo '<td>' . esc_html( $txn->note ) . '</td>';
				echo '<td>' . esc_html( $date ) . '</td>';
				echo '</tr>';
			}
		}
		$html = ob_get_clean();

		wp_send_json_success( [ 'html' => $html ] );
	}
}
