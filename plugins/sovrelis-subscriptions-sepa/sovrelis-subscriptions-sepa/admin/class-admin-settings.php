<?php
/**
 * Unified settings page under WooCommerce > Settings > Sovrelis SEPA.
 *
 * @package Sovrelis_Sepa_Subscriptions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sovrelis_Sepa_Admin_Settings extends WC_Settings_Page {

	/**
	 * Constructor: registers the Sovrelis SEPA tab.
	 */
	public function __construct() {
		$this->id    = 'sovrelis_sepa';
		$this->label = __( 'Sovrelis SEPA', 'sovrelis-subscriptions-sepa' );

		parent::__construct();
	}

	/**
	 * Defines the tab sub-sections (WC_Settings_Page applies woocommerce_get_sections_{id} automatically).
	 *
	 * @return array<string, string>
	 */
	public function get_sections() {
		return array(
			''        => __( 'SEPA & Checkout Rules', 'sovrelis-subscriptions-sepa' ),
			'license' => __( 'Pro Version & License', 'sovrelis-subscriptions-sepa' ),
		);
	}

	/**
	 * Returns settings fields for the active section.
	 *
	 * @param string $section_id Active section ID.
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_settings_for_section_core( $section_id ) {
		$current_section = (string) $section_id;

		if ( 'license' === $current_section ) {
			return $this->get_license_section_settings();
		}

		$settings = array(
			array(
				'title' => __( 'Payment Gateways & Cart Filtering', 'sovrelis-subscriptions-sepa' ),
				'type'  => 'title',
				'desc'  => __( 'Configure checkout behavior for SEPA Direct Debit subscription products.', 'sovrelis-subscriptions-sepa' ),
				'id'    => 'sovrelis_sepa_general_options',
			),
			array(
				'title'   => __( 'Restrict SEPA to subscriptions', 'sovrelis-subscriptions-sepa' ),
				'desc'    => __( 'Hide SEPA Direct Debit on one-time orders containing no subscription items (keeps card/PayPal available).', 'sovrelis-subscriptions-sepa' ),
				'id'      => 'sovrelis_sepa_restrict_onetime_sepa',
				'default' => 'yes',
				'type'    => 'checkbox',
			),
			array(
				'title'   => __( 'Block mixed carts', 'sovrelis-subscriptions-sepa' ),
				'desc'    => __( 'Prevent adding both a one-time item and a SEPA subscription to the same cart (recommended for SEPA mandate clarity).', 'sovrelis-subscriptions-sepa' ),
				'id'      => 'sovrelis_sepa_block_mixed_cart',
				'default' => 'yes',
				'type'    => 'checkbox',
			),
			array(
				'title'    => __( 'SEPA Mandate Legal Notice (Checkout)', 'sovrelis-subscriptions-sepa' ),
				'desc'     => __( 'Legal notice displayed above the order confirmation button when subscribing via SEPA Direct Debit.', 'sovrelis-subscriptions-sepa' ),
				'id'       => 'sovrelis_sepa_mandate_notice',
				'default'  => __( 'By placing this order, you authorize recurring SEPA Direct Debit payments according to your subscription billing schedule.', 'sovrelis-subscriptions-sepa' ),
				'type'     => 'textarea',
				'css'      => 'min-width:450px; height:85px;',
				'desc_tip' => true,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'sovrelis_sepa_general_options',
			),
		);

		/**
		 * Allows the Pro add-on to inject additional settings (1st-of-month anchor, Day +3/+7 retries, pre-notification).
		 */
		return apply_filters( 'sovrelis_sepa_general_settings', $settings );
	}

	/**
	 * Renders the Pro Version section (feature overview or license fields if Pro add-on is installed).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_license_section_settings(): array {
		$pro_settings = apply_filters( 'sovrelis_sepa_license_settings', array() );
		if ( ! empty( $pro_settings ) ) {
			return $pro_settings;
		}

		return array(
			array(
				'title' => __( 'Upgrade to Sovrelis Subscriptions & SEPA Pro', 'sovrelis-subscriptions-sepa' ),
				'type'  => 'title',
				'desc'  => __( 'Unlock advanced B2B and recurring billing features: automatic 1st-of-month billing anchor (with or without proration), sign-up fees, free trials, variable products, automated failed-payment retries (Day +3 / Day +7), and self-service portal controls (pause, plan switch, SEPA mandate update). Available at https://sovrelis.fr.', 'sovrelis-subscriptions-sepa' ),
				'id'    => 'sovrelis_sepa_pro_upsell',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'sovrelis_sepa_pro_upsell',
			),
		);
	}
}