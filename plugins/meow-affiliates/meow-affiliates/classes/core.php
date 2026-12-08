<?php

defined( 'ABSPATH' ) || exit;

/**
 * Holds the parts of the plugin together: options, money, and who may manage affiliates.
 */
class Meow_MWAFF_Core {

	const OPTION = 'mwaff_options';

	/** @var Meow_MWAFF_DB */
	public $db;
	/** @var Meow_MWAFF_Tracking */
	public $tracking;
	/** @var Meow_MWAFF_Emails */
	public $emails;
	/** @var Meow_MWAFF_Shops_Shop[] Keyed by shop ID. Every shop we know, active on this site or not. */
	public $shops = array();

	private $options = null;
	private $booted  = false;

	public function __construct() {
		$this->db = new Meow_MWAFF_DB();
	}

	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;
		$this->db->maybe_upgrade();
		$this->tracking = new Meow_MWAFF_Tracking( $this );
		$this->emails   = new Meow_MWAFF_Emails( $this );
		foreach ( array( new Meow_MWAFF_Shops_EDD( $this ), new Meow_MWAFF_Shops_WooCommerce( $this ) ) as $shop ) {
			$this->shops[ $shop->id() ] = $shop;
			if ( $shop->is_available() && $this->get_option( 'shop_' . $shop->id() ) ) {
				$shop->hooks();
			}
		}
		new Meow_MWAFF_Area( $this );
		if ( is_admin() ) {
			new Meow_MWAFF_Admin( $this );
		}
	}

	public function default_options() {
		return array(
			'variable'          => 'ref',
			'rate'              => 20,
			'rate_type'         => 'percentage',
			'cookie_days'       => 30,
			'last_wins'         => false,
			'pay_after_days'    => 30,
			'exclude_tax'       => true,
			'exclude_shipping'  => true,
			'exclude_renewals'  => true,
			'exclude_upgrades'  => true,
			'reject_on_refund'  => true,
			'skip_free_orders'  => true,
			'shop_edd'          => true,
			'shop_woocommerce'  => true,
			'area_page'         => 0,
			'applications'      => false,
			'approve'           => true,
			'terms_page'        => 0,
			'currency'          => '',
			'from_name'         => '',
			'from_email'        => '',
			'manager_email'     => '',
			'email_logo'        => '',
			'email_plain'       => false,
			'emails'            => array(),
			'delete_data'       => false,
		);
	}

	public function get_options() {
		if ( null === $this->options ) {
			$this->options = array_merge( $this->default_options(), (array) get_option( self::OPTION, array() ) );
		}
		return $this->options;
	}

	public function get_option( $key, $default = null ) {
		$options = $this->get_options();
		return isset( $options[ $key ] ) ? $options[ $key ] : $default;
	}

	/** Only the keys we know are kept. */
	public function update_options( $values ) {
		$options       = array_merge( $this->get_options(), array_intersect_key( $values, $this->default_options() ) );
		$this->options = $options;
		update_option( self::OPTION, $options, false );
	}

	/** The capability needed for the dashboard and every action in it. */
	public function capability() {
		return apply_filters( 'mwaff_capability', 'manage_options' );
	}

	/** The shop's currency: ours if set, else the shop plugin's, else USD. */
	public function currency() {
		$currency = $this->get_option( 'currency' );
		if ( ! $currency && function_exists( 'edd_get_currency' ) && $this->get_option( 'shop_edd' ) ) {
			$currency = edd_get_currency();
		}
		if ( ! $currency && function_exists( 'get_woocommerce_currency' ) ) {
			$currency = get_woocommerce_currency();
		}
		return strtoupper( $currency ? $currency : 'USD' );
	}

	public function money( $amount ) {
		$symbols  = array( 'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'JPY' => '¥', 'AUD' => 'A$', 'CAD' => 'C$', 'CHF' => 'CHF ', 'INR' => '₹', 'BRL' => 'R$' );
		$currency = $this->currency();
		$number   = number_format_i18n( (float) $amount, 'JPY' === $currency ? 0 : 2 );
		return isset( $symbols[ $currency ] ) ? $symbols[ $currency ] . $number : $number . ' ' . $currency;
	}

	/** An affiliate's rate as text: "20%" or "$5.00". Falls back to the default rate. */
	public function rate_label( $affiliate ) {
		list( $rate, $type ) = $this->rate_of( $affiliate );
		return 'flat' === $type ? $this->money( $rate ) : (float) $rate . '%';
	}

	/** @return array Rate, then its type ('percentage' or 'flat'). */
	public function rate_of( $affiliate ) {
		if ( $affiliate && null !== $affiliate->rate && '' !== $affiliate->rate ) {
			return array( (float) $affiliate->rate, 'flat' === $affiliate->rate_type ? 'flat' : 'percentage' );
		}
		return array( (float) $this->get_option( 'rate' ), 'flat' === $this->get_option( 'rate_type' ) ? 'flat' : 'percentage' );
	}

	public function referral_url( $affiliate_id, $base = '' ) {
		return add_query_arg( $this->tracking->variable(), (int) $affiliate_id, $base ? $base : home_url( '/' ) );
	}

	public function area_url() {
		$page = (int) $this->get_option( 'area_page' );
		return $page ? get_permalink( $page ) : home_url( '/' );
	}
}
