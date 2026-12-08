<?php

defined( 'ABSPATH' ) || exit;

/**
 * What every shop plugin has in common: a commission is placed (pending) with the order, confirmed when the
 * order is paid, and cancelled when it is refunded or dropped. Each shop only translates its own hooks.
 */
abstract class Meow_MWAFF_Shops_Shop {

	const RATE_META     = '_mwaff_rate';
	const DISABLED_META = '_mwaff_no_commission';
	const COUPON_META   = '_mwaff_affiliate';

	protected $core;

	public function __construct( $core ) {
		$this->core = $core;
	}

	/** Short ID stored with each referral: 'edd', 'woocommerce'. */
	abstract public function id();

	abstract public function name();

	/** Whether the shop plugin is active on this site. */
	abstract public function is_available();

	abstract public function hooks();

	/** The admin URL of an order, or an empty string. */
	abstract public function order_url( $order_id );

	/**
	 * Creates the pending commission of an order, if an affiliate earned one.
	 *
	 * @param int    $order_id
	 * @param string $email            The buyer's email.
	 * @param array  $lines            Each: 'name', 'product_id', 'base' (the amount the commission is taken on).
	 * @param string $currency
	 * @param int    $coupon_affiliate The affiliate linked to a coupon of the order. Wins over the visitor's link.
	 * @return int Referral ID, or 0.
	 */
	protected function place( $order_id, $email, $lines, $currency, $coupon_affiliate = 0 ) {
		$db = $this->core->db;
		if ( ! $order_id || $db->get_referral_by_order( $this->id(), $order_id ) ) {
			return 0; // One commission per order, however many times the checkout runs.
		}
		$visitor   = $this->core->tracking->current();
		$affiliate = $db->get_affiliate( $coupon_affiliate ? $coupon_affiliate : $visitor['affiliate_id'] );
		if ( ! $affiliate || 'active' !== $affiliate->status || $this->is_own_purchase( $affiliate, $email ) ) {
			return 0;
		}
		$lines = array_values( array_filter( $lines, function ( $line ) {
			return ! get_post_meta( $line['product_id'], self::DISABLED_META, true );
		} ) );
		if ( ! $lines ) {
			return 0;
		}
		$amount = $this->commission( $affiliate, $lines );
		if ( $amount <= 0 && $this->core->get_option( 'skip_free_orders' ) ) {
			return 0;
		}
		$referral_id = $db->insert_referral( array(
			'affiliate_id' => (int) $affiliate->id,
			'visit_id'     => $coupon_affiliate ? 0 : $visitor['visit_id'],
			'shop'         => $this->id(),
			'order_id'     => (int) $order_id,
			'description'  => implode( ', ', wp_list_pluck( $lines, 'name' ) ),
			'amount'       => $amount,
			'currency'     => strtoupper( substr( (string) $currency, 0, 3 ) ),
		) );
		if ( $referral_id ) {
			do_action( 'mwaff_referral_placed', $referral_id );
		}
		return $referral_id;
	}

	/** The order is paid: the commission is owed. */
	protected function confirm( $order_id ) {
		$referral = $this->core->db->get_referral_by_order( $this->id(), $order_id );
		if ( $referral && 'pending' === $referral->status && $this->core->db->set_referral_status( $referral->id, 'unpaid' ) ) {
			do_action( 'mwaff_referral_confirmed', (int) $referral->id );
		}
	}

	/** The order is refunded, cancelled or deleted: no commission, unless it was already paid out. */
	protected function cancel( $order_id ) {
		$referral = $this->core->db->get_referral_by_order( $this->id(), $order_id );
		if ( $referral ) {
			$this->core->db->set_referral_status( $referral->id, 'rejected' );
		}
	}

	/**
	 * A percentage is taken on each product, with the product's own rate when it has one.
	 * A flat rate is one amount per order.
	 */
	private function commission( $affiliate, $lines ) {
		list( $rate, $type ) = $this->core->rate_of( $affiliate );
		if ( 'flat' === $type ) {
			return round( $rate, 2 );
		}
		$amount = 0;
		foreach ( $lines as $line ) {
			$own     = get_post_meta( $line['product_id'], self::RATE_META, true );
			$amount += max( 0, (float) $line['base'] ) * ( '' === $own || null === $own ? $rate : (float) $own ) / 100;
		}
		return round( $amount, 2 );
	}

	/** Affiliates earn nothing on what they buy themselves. */
	private function is_own_purchase( $affiliate, $email ) {
		$email = strtolower( trim( (string) $email ) );
		if ( is_user_logged_in() && get_current_user_id() === (int) $affiliate->user_id ) {
			return true;
		}
		return '' !== $email && in_array( $email, array( strtolower( (string) $affiliate->user_email ), strtolower( (string) $affiliate->payment_email ) ), true );
	}

	/** A drop-down of the active affiliates, to link a coupon to one of them. */
	protected function affiliate_select( $selected ) {
		$html = '<select name="mwaff_affiliate" id="mwaff_affiliate"><option value="0">' . esc_html__( 'No affiliate', 'meow-affiliates' ) . '</option>';
		foreach ( $this->core->db->get_affiliates( 'active' ) as $affiliate ) {
			$html .= '<option value="' . (int) $affiliate->id . '"' . selected( (int) $selected, (int) $affiliate->id, false ) . '>' . esc_html( $this->core->db->name_of( $affiliate ) . ' (#' . $affiliate->id . ')' ) . '</option>';
		}
		return $html . '</select>';
	}
}
