<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Email', false ) ) {
	return;
}

class AUCTVIBE_Email_Auction_Outbid extends \WC_Email {


	public $product;
	public $new_bid_amount;

	public function __construct() {
		$this->id             = 'AUCTVIBE_outbid';
		$this->title          = __( 'Auction Outbid', 'auctionvibe-for-woocommerce' );
		$this->description    = __( 'Sent to the previous high bidder when they are outbid.', 'auctionvibe-for-woocommerce' );
		$this->template_html  = 'emails/auction-outbid.php';
		$this->template_plain = 'emails/plain/auction-outbid.php';
		$this->template_base  = AUCTVIBE_PLUGIN_DIR . 'templates/';

		// Triggers
		add_action( 'auctvibe_user_outbid_notification', array( $this, 'trigger' ), 10, 3 );

		parent::__construct();
	}

	public function get_default_subject() {
		return __( 'You have been outbid on {product_title}', 'auctionvibe-for-woocommerce' );
	}

	public function get_default_heading() {
		return __( 'You were outbid!', 'auctionvibe-for-woocommerce' );
	}

	public function trigger( $user_id, $product_id, $new_bid_amount ) {
		$this->setup_locale();

		$this->product        = wc_get_product( $product_id );
		$this->new_bid_amount = $new_bid_amount;

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			$this->restore_locale();
			return;
		}
		if ( ! $this->product ) {
			$this->restore_locale();
			return;
		}

		$this->recipient                       = $user->user_email;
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
				'email'          => $this,
				'product'        => $this->product,
				'new_bid_amount' => $this->new_bid_amount,
				'email_heading'  => $this->get_heading(),
				'sent_to_admin'  => false,
				'plain_text'     => false,
			),
			'',
			$this->template_base
		);
	}

	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			array(
				'email'          => $this,
				'product'        => $this->product,
				'new_bid_amount' => $this->new_bid_amount,
				'email_heading'  => $this->get_heading(),
				'sent_to_admin'  => false,
				'plain_text'     => true,
			),
			'',
			$this->template_base
		);
	}
}
