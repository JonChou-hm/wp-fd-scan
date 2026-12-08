<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Email', false ) ) {
	return;
}

class AUCTVIBE_Email_Auction_Won extends \WC_Email {


	public $product;
	public $order;
	public $winning_bid_amount;

	public function __construct() {
		$this->id             = 'AUCTVIBE_won';
		$this->title          = __( 'Auction Won', 'auctionvibe-for-woocommerce' );
		$this->description    = __( 'Sent to the winner when an auction ends.', 'auctionvibe-for-woocommerce' );
		$this->template_html  = 'emails/auction-won.php';
		$this->template_plain = 'emails/plain/auction-won.php';
		$this->template_base  = AUCTVIBE_PLUGIN_DIR . 'templates/';

		// Triggers
		add_action( 'auctvibe_auction_won_notification', array( $this, 'trigger' ), 10, 3 );

		parent::__construct();
	}

	public function get_default_subject() {
		return __( 'Congratulations! You won the auction for {product_title}', 'auctionvibe-for-woocommerce' );
	}

	public function get_default_heading() {
		return __( 'You Won!', 'auctionvibe-for-woocommerce' );
	}

	public function trigger( $order_id, $product_id, $winning_bid_amount ) {
		$this->setup_locale();

		$this->order              = $order_id ? wc_get_order( $order_id ) : null;
		$this->product            = wc_get_product( $product_id );
		$this->winning_bid_amount = $winning_bid_amount;

		if ( ! $this->product ) {
			$this->restore_locale();
			return;
		}

		if ( is_a( $this->order, 'WC_Order' ) ) {
			$this->recipient = $this->order->get_billing_email();

			if ( empty( $this->recipient ) && $this->order->get_customer_id() ) {
				$user = get_userdata( $this->order->get_customer_id() );
				if ( $user ) {
					$this->recipient = $user->user_email;
				}
			}
		} else {
			$winner_id = (int) $this->product->get_meta( '_auctvibe_auction_winner_user_id' );
			if ( $winner_id ) {
				$user = get_userdata( $winner_id );
				if ( $user ) {
					$this->recipient = $user->user_email;
				}
			}
		}

		$this->placeholders['{product_title}'] = $this->product->get_title();

		if ( $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}

		$this->restore_locale();
	}

	public function get_content_html() {
		return wc_get_template_html(
			$this->template_html,
			array(
				'email'              => $this,
				'order'              => $this->order,
				'product'            => $this->product,
				'winning_bid_amount' => $this->winning_bid_amount,
				'email_heading'      => $this->get_heading(),
				'sent_to_admin'      => false,
				'plain_text'         => false,
			),
			'',
			$this->template_base
		);
	}

	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			array(
				'email'              => $this,
				'order'              => $this->order,
				'product'            => $this->product,
				'winning_bid_amount' => $this->winning_bid_amount,
				'email_heading'      => $this->get_heading(),
				'sent_to_admin'      => false,
				'plain_text'         => true,
			),
			'',
			$this->template_base
		);
	}
}
