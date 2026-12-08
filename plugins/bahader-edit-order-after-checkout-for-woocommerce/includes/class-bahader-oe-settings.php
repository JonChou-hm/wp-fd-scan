<?php
/**
 * Settings under WooCommerce > Settings > Advanced > Edit order after checkout.
 *
 * @package Bahader_Edit_Order
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the settings section.
 */
class Bahader_OE_Settings {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'woocommerce_get_sections_advanced', array( __CLASS__, 'add_section' ) );
		add_filter( 'woocommerce_get_settings_advanced', array( __CLASS__, 'settings' ), 10, 2 );
	}

	/**
	 * Add the section link.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public static function add_section( $sections ) {
		$sections['bahader-oe'] = __( 'Edit order after checkout', 'bahader-edit-order-after-checkout-for-woocommerce' );
		return $sections;
	}

	/**
	 * Settings fields.
	 *
	 * @param array  $settings Existing settings.
	 * @param string $section  Current section.
	 * @return array
	 */
	public static function settings( $settings, $section ) {
		if ( 'bahader-oe' !== $section ) {
			return $settings;
		}

		return array(
			array(
				'title' => __( 'Edit order after checkout', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => esc_html__( 'Give customers a short window after checkout to fix their shipping address or cancel, without contacting you.', 'bahader-edit-order-after-checkout-for-woocommerce' ) . ' ' . self::pro_note(),
				'id'    => 'bahader_oe_options',
			),
			array(
				'title'   => __( 'Enable', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'desc'    => __( 'Let customers change orders after checkout', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'id'      => 'bahader_oe_enabled',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'title'             => __( 'Window length (minutes)', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'desc_tip'          => __( 'How long after the order is placed customers can make changes. Between 5 and 1440 minutes.', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'id'                => 'bahader_oe_window_minutes',
				'type'              => 'number',
				'default'           => '60',
				'custom_attributes' => array(
					'min'  => 5,
					'max'  => 1440,
					'step' => 1,
				),
			),
			array(
				'title'   => __( 'Address changes', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'desc'    => __( 'Let customers change the shipping address and phone', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'id'      => 'bahader_oe_allow_address',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'title'   => __( 'Cancellation', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'desc'    => __( 'Let customers cancel the order', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'id'      => 'bahader_oe_allow_cancel',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'title'    => __( 'Paid card orders', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'desc_tip' => __( 'What happens when a customer cancels an order paid through a gateway that supports refunds. Cash on delivery and bank transfer orders are always cancelled directly.', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'id'       => 'bahader_oe_cancel_mode',
				'type'     => 'select',
				'default'  => 'review',
				'options'  => array(
					'review' => __( 'Send to me for review (status: Cancel requested)', 'bahader-edit-order-after-checkout-for-woocommerce' ),
					'auto'   => __( 'Refund automatically and restock', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				),
			),
			array(
				'title'   => __( 'Hold orders', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'desc'    => __( 'Keep new orders in "Open for changes" until the window closes, then move them to Processing', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'id'      => 'bahader_oe_hold',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'title'   => __( 'Email link', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'desc'    => __( 'Add a "change your order" link to the customer order email', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'id'      => 'bahader_oe_email_link',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'bahader_oe_options',
			),
		);
	}
	/**
	 * One line about Pro under the section title: a link to its settings when it is active,
	 * otherwise a short note on what it adds.
	 *
	 * @return string HTML.
	 */
	private static function pro_note() {
		$url = apply_filters( 'bahader_oe_pro_settings_url', '' );
		if ( $url ) {
			return sprintf(
				/* translators: %s: link to the Pro settings page */
				esc_html__( 'Item changes, payments and reports are on the %s page.', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Bahader Edit Order After Checkout Pro', 'bahader-edit-order-after-checkout-for-woocommerce' ) . '</a>'
			);
		}

		return sprintf(
			/* translators: %s: link to the Pro add-on page */
			esc_html__( 'Want customers to change sizes, quantities and items too, with automatic refunds and top-ups? %s', 'bahader-edit-order-after-checkout-for-woocommerce' ),
			'<a href="https://bahaderlabs.com/edit-order?utm_source=plugin&amp;utm_medium=settings" target="_blank" rel="noopener">' . esc_html__( 'See Bahader Edit Order After Checkout Pro', 'bahader-edit-order-after-checkout-for-woocommerce' ) . '</a>'
		);
	}
}
