<?php
// phpcs:disable WordPress.Security.NonceVerification.Missing -- every form handler in this file starts with JVMK_Dashboard::guard(), which calls check_admin_referer() before any posted value is read.
/**
 * Returns, refunds and disputes. A buyer asks for money back on their order (My Account > Orders); the seller
 * refunds it (a real WooCommerce refund to the card) or declines with a reason; the buyer can then ask the
 * marketplace to step in. Every refund - from here or from wp-admin - takes the seller's share off their earnings.
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns + refunds.
 */
class JVMK_Returns {

	const WINDOW_DAYS = 30;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'buyer_box' ) );
		foreach ( array( 'return_ask', 'return_decide', 'return_escalate', 'return_admin' ) as $a ) {
			add_action( 'admin_post_jvmk_' . $a, array( __CLASS__, 'handle_' . substr( $a, 7 ) ) );
		}
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'on_refund' ), 10, 2 );
	}

	/**
	 * Return requests are private posts.
	 */
	public static function register() {
		register_post_type( 'jvmk_return', array( 'public' => false, 'show_ui' => false, 'supports' => array( 'title' ) ) );
	}

	/**
	 * Requests for an order.
	 *
	 * @param int $order_id Order.
	 * @return WP_Post[]
	 */
	public static function for_order( $order_id ) {
		return get_posts( array( 'post_type' => 'jvmk_return', 'numberposts' => 20, 'post_status' => 'any', 'meta_key' => '_jvmk_order', 'meta_value' => $order_id ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	}

	/**
	 * On the buyer's order page: ask, see the answer, escalate.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function buyer_box( $order ) {
		if ( ! $order || (int) $order->get_customer_id() !== get_current_user_id() ) {
			return;
		}
		$sellers = array();
		foreach ( $order->get_items() as $item ) {
			$v = (int) $item->get_meta( '_jvmk_vendor' );
			if ( $v ) {
				$sellers[ $v ] = ( $sellers[ $v ] ?? 0 ) + (float) $item->get_total();
			}
		}
		if ( ! $sellers ) {
			return;
		}
		echo '<section class="jvmk-returns"><h2>' . esc_html__( 'Problem with your order?', 'joyvo-marketplace' ) . '</h2>';
		foreach ( self::for_order( $order->get_id() ) as $r ) {
			$m = self::meta( $r->ID );
			echo '<p class="jvmk-banner-note">' . esc_html( JVMK_Vendor::store_name( $m['vendor'] ) ) . ': ' . esc_html( self::label( $m['status'] ) ) . ( $m['note'] ? ' - ' . esc_html( $m['note'] ) : '' ) . '</p>';
			if ( 'declined' === $m['status'] ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'jvmk_return_escalate' );
				echo '<input type="hidden" name="action" value="jvmk_return_escalate" /><input type="hidden" name="return" value="' . esc_attr( (string) $r->ID ) . '" /><button class="button" type="submit">' . esc_html__( 'Ask the marketplace to step in', 'joyvo-marketplace' ) . '</button></form>';
			}
		}
		$age = time() - ( $order->get_date_completed() ? $order->get_date_completed()->getTimestamp() : $order->get_date_created()->getTimestamp() );
		if ( in_array( $order->get_status(), array( 'processing', 'completed', 'on-hold' ), true ) && $age < self::WINDOW_DAYS * DAY_IN_SECONDS ) {
			echo '<details><summary>' . esc_html__( 'Ask for a return or refund', 'joyvo-marketplace' ) . '</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'jvmk_return_ask' );
			echo '<input type="hidden" name="action" value="jvmk_return_ask" /><input type="hidden" name="order" value="' . esc_attr( (string) $order->get_id() ) . '" /><p><select name="vendor">';
			foreach ( $sellers as $v => $total ) {
				echo '<option value="' . esc_attr( (string) $v ) . '">' . esc_html( JVMK_Vendor::store_name( $v ) . ' - ' . wp_strip_all_tags( wc_price( $total ) ) ) . '</option>';
			}
			echo '</select></p><p><select name="reason"><option>' . esc_html__( 'Not as described', 'joyvo-marketplace' ) . '</option><option>' . esc_html__( 'Arrived damaged', 'joyvo-marketplace' ) . '</option><option>' . esc_html__( 'Wrong item', 'joyvo-marketplace' ) . '</option><option>' . esc_html__( 'Never arrived', 'joyvo-marketplace' ) . '</option><option>' . esc_html__( 'Changed my mind', 'joyvo-marketplace' ) . '</option></select></p>';
			echo '<p><textarea name="details" rows="3" maxlength="2000" placeholder="' . esc_attr__( 'Tell the seller more', 'joyvo-marketplace' ) . '"></textarea></p><p><button class="button" type="submit">' . esc_html__( 'Send request', 'joyvo-marketplace' ) . '</button></p></form></details>';
		}
		echo '</section>';
	}

	/**
	 * A request's data.
	 *
	 * @param int $id Request.
	 * @return array
	 */
	public static function meta( $id ) {
		return wp_parse_args( (array) get_post_meta( $id, '_jvmk_return', true ), array( 'order' => 0, 'vendor' => 0, 'buyer' => 0, 'amount' => 0, 'status' => 'requested', 'reason' => '', 'details' => '', 'note' => '' ) );
	}

	/**
	 * Words for a status.
	 *
	 * @param string $s Status.
	 * @return string
	 */
	public static function label( $s ) {
		$l = array(
			'requested' => __( 'Return requested - waiting for the seller', 'joyvo-marketplace' ),
			'declined'  => __( 'The seller declined', 'joyvo-marketplace' ),
			'escalated' => __( 'The marketplace is looking at it', 'joyvo-marketplace' ),
			'refunded'  => __( 'Refunded', 'joyvo-marketplace' ),
			'closed'    => __( 'Closed', 'joyvo-marketplace' ),
		);
		return $l[ $s ] ?? $s;
	}

	/**
	 * Save a request's data.
	 *
	 * @param int   $id Request.
	 * @param array $m  Data.
	 */
	private static function save( $id, $m ) {
		update_post_meta( $id, '_jvmk_return', $m );
		update_post_meta( $id, '_jvmk_vendor', (int) $m['vendor'] );
		update_post_meta( $id, '_jvmk_status', $m['status'] );
	}

	/**
	 * Buyer asks.
	 */
	public static function handle_ask() {
		$uid   = get_current_user_id();
		check_admin_referer( 'jvmk_return_ask' );
		$order = wc_get_order( absint( $_POST['order'] ?? 0 ) );
		$v     = absint( $_POST['vendor'] ?? 0 );
		if ( ! $order || (int) $order->get_customer_id() !== $uid ) {
			wp_die( esc_html__( 'Not your order.', 'joyvo-marketplace' ) );
		}
		$amount = 0.0;
		foreach ( $order->get_items() as $item ) {
			if ( (int) $item->get_meta( '_jvmk_vendor' ) === $v ) {
				$amount += (float) $item->get_total() - (float) $order->get_total_refunded_for_item( $item->get_id() );
			}
		}
		foreach ( self::for_order( $order->get_id() ) as $r ) {
			$m = self::meta( $r->ID );
			if ( (int) $m['vendor'] === $v && in_array( $m['status'], array( 'requested', 'declined', 'escalated' ), true ) ) {
				wp_safe_redirect( $order->get_view_order_url() );
				exit;
			}
		}
		if ( $amount <= 0 ) {
			wp_safe_redirect( $order->get_view_order_url() );
			exit;
		}
		$id = wp_insert_post( array( 'post_type' => 'jvmk_return', 'post_status' => 'publish', 'post_title' => 'Order ' . $order->get_order_number(), 'post_author' => $uid ) );
		update_post_meta( $id, '_jvmk_order', $order->get_id() );
		self::save( $id, array( 'order' => $order->get_id(), 'vendor' => $v, 'buyer' => $uid, 'amount' => round( $amount, 2 ), 'status' => 'requested', 'reason' => sanitize_text_field( wp_unslash( $_POST['reason'] ?? '' ) ), 'details' => sanitize_textarea_field( wp_unslash( $_POST['details'] ?? '' ) ), 'note' => '' ) );
		/* translators: %s: order number */
		wp_mail( get_userdata( $v )->user_email, sprintf( __( 'Return request on order %s', 'joyvo-marketplace' ), $order->get_order_number() ), JVMK_Dashboard::url( 'returns' ) );
		$order->add_order_note( __( 'The buyer asked for a return / refund.', 'joyvo-marketplace' ) );
		wp_safe_redirect( $order->get_view_order_url() );
		exit;
	}

	/**
	 * Refund the seller's part of an order to the buyer (a real WooCommerce refund).
	 *
	 * @param array  $m   Request.
	 * @param string $who seller | admin.
	 * @return true|WP_Error
	 */
	private static function refund( $m, $who ) {
		$order = wc_get_order( (int) $m['order'] );
		$lines = array();
		$total = 0.0;
		foreach ( $order->get_items() as $id => $item ) {
			if ( (int) $item->get_meta( '_jvmk_vendor' ) === (int) $m['vendor'] ) {
				$left = (float) $item->get_total() - (float) $order->get_total_refunded_for_item( $id );
				if ( $left > 0 ) {
					$lines[ $id ] = array( 'qty' => 0, 'refund_total' => $left );
					$total       += $left;
				}
			}
		}
		if ( $total <= 0 ) {
			return new WP_Error( 'jvmk_nothing', __( 'There is nothing left to refund.', 'joyvo-marketplace' ) );
		}
		$r = wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => round( $total, 2 ), 'reason' => sprintf( 'Marketplace return (%s)', $who ), 'line_items' => $lines, 'refund_payment' => true ) );
		if ( is_wp_error( $r ) ) { // the gateway could not refund automatically - record it, the admin pays it by hand
			$r = wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => round( $total, 2 ), 'reason' => sprintf( 'Marketplace return (%s) - refund the card by hand', $who ), 'line_items' => $lines, 'refund_payment' => false ) );
		}
		return is_wp_error( $r ) ? $r : true;
	}

	/**
	 * Seller approves (refund) or declines.
	 */
	public static function handle_decide() {
		$vid = JVMK_Dashboard::guard( 'return_decide' );
		$id  = absint( $_POST['return'] ?? 0 );
		$m   = self::meta( $id );
		if ( (int) $m['vendor'] !== $vid || 'requested' !== $m['status'] ) {
			wp_die( esc_html__( 'Not waiting for you.', 'joyvo-marketplace' ) );
		}
		$note = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
		if ( 'approve' === sanitize_key( wp_unslash( $_POST['do'] ?? '' ) ) ) {
			$res = self::refund( $m, 'seller' );
			if ( is_wp_error( $res ) ) {
				JVMK_Dashboard::back( 'returns', '', $res->get_error_message() );
			}
			$m['status'] = 'refunded';
		} else {
			if ( strlen( $note ) < 3 ) {
				JVMK_Dashboard::back( 'returns', '', __( 'Tell the buyer why.', 'joyvo-marketplace' ) );
			}
			$m['status'] = 'declined';
		}
		$m['note'] = $note;
		self::save( $id, $m );
		$buyer = get_userdata( (int) $m['buyer'] );
		if ( $buyer ) {
			wp_mail( $buyer->user_email, __( 'An update on your return', 'joyvo-marketplace' ), self::label( $m['status'] ) . ( $note ? "\n\n" . $note : '' ) );
		}
		JVMK_Dashboard::back( 'returns', 'saved' );
	}

	/**
	 * Buyer escalates a declined request.
	 */
	public static function handle_escalate() {
		check_admin_referer( 'jvmk_return_escalate' );
		$id = absint( $_POST['return'] ?? 0 );
		$m  = self::meta( $id );
		if ( (int) $m['buyer'] !== get_current_user_id() || 'declined' !== $m['status'] ) {
			wp_die( esc_html__( 'Not allowed.', 'joyvo-marketplace' ) );
		}
		$m['status'] = 'escalated';
		self::save( $id, $m );
		wp_safe_redirect( wc_get_order( (int) $m['order'] )->get_view_order_url() );
		exit;
	}

	/**
	 * Admin settles a dispute: refund or close.
	 */
	public static function handle_admin() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'jvmk_return_admin' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'joyvo-marketplace' ) );
		}
		$id = absint( $_POST['return'] ?? 0 );
		$m  = self::meta( $id );
		if ( 'refund' === sanitize_key( wp_unslash( $_POST['do'] ?? '' ) ) ) {
			$res = self::refund( $m, 'admin' );
			$m['status'] = is_wp_error( $res ) ? $m['status'] : 'refunded';
		} else {
			$m['status'] = 'closed';
		}
		$m['note'] = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
		self::save( $id, $m );
		wp_safe_redirect( admin_url( 'admin.php?page=jvmk-returns&jvmk_done=1' ) );
		exit;
	}

	/**
	 * Every refund (here or in wp-admin): the seller gives back their share of each refunded line.
	 *
	 * @param int $order_id  Order.
	 * @param int $refund_id Refund.
	 */
	public static function on_refund( $order_id, $refund_id ) {
		$refund = wc_get_order( $refund_id );
		$order  = wc_get_order( $order_id );
		if ( ! $refund || ! $order ) {
			return;
		}
		foreach ( $refund->get_items() as $rid => $ritem ) {
			$orig = $order->get_item( (int) $ritem->get_meta( '_refunded_item_id' ) );
			$v    = $orig ? (int) $orig->get_meta( '_jvmk_vendor' ) : 0;
			$amt  = $orig ? JVMK_Designs::seller_refund( $orig, abs( (float) $ritem->get_total() ) ) : 0;
			if ( $v && $amt > 0 ) {
				JVMK_Ledger::adjust( $v, $order_id, $rid, -$amt, JVMK_More::rate_for( $v, $orig->get_product_id() ) );
			}
		}
	}

	/**
	 * Seller's Returns tab.
	 *
	 * @param int $uid Seller.
	 */
	public static function tab_returns( $uid ) {
		$rs = get_posts( array( 'post_type' => 'jvmk_return', 'numberposts' => 100, 'post_status' => 'any', 'meta_key' => '_jvmk_vendor', 'meta_value' => $uid ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( ! $rs ) {
			echo '<p class="jvmk-muted">' . esc_html__( 'No return or refund requests. Happy buyers!', 'joyvo-marketplace' ) . '</p>';
			return;
		}
		foreach ( $rs as $r ) {
			$m = self::meta( $r->ID );
			echo '<div class="jvmk-order"><div class="jvmk-order-head"><strong>' . esc_html( $r->post_title ) . '</strong> <span class="jvmk-pill">' . esc_html( self::label( $m['status'] ) ) . '</span> <strong class="jvmk-right">' . wp_kses_post( wc_price( $m['amount'] ) ) . '</strong></div>';
			echo '<p><strong>' . esc_html( $m['reason'] ) . '</strong> ' . esc_html( $m['details'] ) . '</p>';
			if ( 'requested' === $m['status'] ) {
				echo '<form class="jvmk-inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'jvmk_return_decide' );
				echo '<input type="hidden" name="action" value="jvmk_return_decide" /><input type="hidden" name="return" value="' . esc_attr( (string) $r->ID ) . '" /><input type="text" name="note" maxlength="1000" placeholder="' . esc_attr__( 'Note to the buyer (needed to decline)', 'joyvo-marketplace' ) . '" /> ';
				echo '<button class="jvmk-btn" name="do" value="approve" type="submit" onclick="return confirm(\'' . esc_js( __( 'Refund this to the buyer?', 'joyvo-marketplace' ) ) . '\');">' . esc_html__( 'Refund', 'joyvo-marketplace' ) . '</button> <button class="jvmk-btn jvmk-btn-ghost" name="do" value="decline" type="submit">' . esc_html__( 'Decline', 'joyvo-marketplace' ) . '</button></form>';
			}
			echo '</div>';
		}
	}

	/**
	 * Admin: disputes and every request.
	 */
	public static function page_admin() {
		$rs = get_posts( array( 'post_type' => 'jvmk_return', 'numberposts' => 200, 'post_status' => 'any' ) );
		echo '<div class="wrap jvmk-admin"><h1>' . esc_html__( 'Returns & disputes', 'joyvo-marketplace' ) . '</h1><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Order', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Store', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Amount', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Why', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Status', 'joyvo-marketplace' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $rs ) {
			echo '<tr><td colspan="6">' . esc_html__( 'Nothing here.', 'joyvo-marketplace' ) . '</td></tr>';
		}
		foreach ( $rs as $r ) {
			$m = self::meta( $r->ID );
			echo '<tr><td><a href="' . esc_url( admin_url( 'post.php?post=' . (int) $m['order'] . '&action=edit' ) ) . '">' . esc_html( $r->post_title ) . '</a></td><td>' . esc_html( JVMK_Vendor::store_name( (int) $m['vendor'] ) ) . '</td><td>' . wp_kses_post( wc_price( $m['amount'] ) ) . '</td><td>' . esc_html( $m['reason'] . ' ' . $m['details'] ) . ( $m['note'] ? '<br><em>' . esc_html( $m['note'] ) . '</em>' : '' ) . '</td><td>' . esc_html( self::label( $m['status'] ) ) . '</td><td>';
			if ( in_array( $m['status'], array( 'requested', 'declined', 'escalated' ), true ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'jvmk_return_admin' );
				echo '<input type="hidden" name="action" value="jvmk_return_admin" /><input type="hidden" name="return" value="' . esc_attr( (string) $r->ID ) . '" /><input type="text" name="note" placeholder="' . esc_attr__( 'Note to both sides', 'joyvo-marketplace' ) . '" /> <button class="button button-primary" name="do" value="refund">' . esc_html__( 'Refund buyer', 'joyvo-marketplace' ) . '</button> <button class="button" name="do" value="close">' . esc_html__( 'Close', 'joyvo-marketplace' ) . '</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
