<?php
/**
 * The "Add to existing order" shipping method. One rate is offered per eligible earlier order.
 *
 * @package Sablecraft_Add_To_Existing_Order
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shipping method class.
 */
class Sablecraft_ATEO_Shipping_Method extends WC_Shipping_Method {

	/**
	 * Constructor.
	 *
	 * @param int $instance_id Shipping zone instance.
	 */
	public function __construct( $instance_id = 0 ) {
		$this->id                 = Sablecraft_ATEO::METHOD_ID;
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'Add to existing order', 'sablecraft-add-to-existing-order' );
		$this->method_description = __( 'Lets logged-in customers send this order with one of their earlier orders that hasn’t shipped yet. Only shown when they have an eligible order.', 'sablecraft-add-to-existing-order' );
		$this->supports           = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );
		$this->init();
	}

	/**
	 * Load settings.
	 */
	public function init() {
		$this->instance_form_fields = $this->fields();
		$this->title                = $this->get_option( 'title' );
		$this->tax_status           = $this->get_option( 'tax_status' );
		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Settings shown in the shipping zone modal.
	 *
	 * @return array
	 */
	private function fields() {
		$statuses = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
		unset( $statuses['wc-completed'], $statuses['wc-cancelled'], $statuses['wc-refunded'], $statuses['wc-failed'], $statuses['wc-checkout-draft'] );

		return array(
			'title'                  => array(
				'title'       => __( 'Option name', 'sablecraft-add-to-existing-order' ),
				'type'        => 'text',
				'description' => __( 'Shown at checkout, once per eligible order. Tags: {order_number}, {date}, {items}.', 'sablecraft-add-to-existing-order' ),
				'default'     => __( 'Add to existing order #{order_number} (placed {date})', 'sablecraft-add-to-existing-order' ),
			),
			'cost'                   => array(
				'title'       => __( 'Cost', 'sablecraft-add-to-existing-order' ),
				'type'        => 'text',
				'placeholder' => '0',
				'description' => __( 'Usually 0 – postage was paid on the original order.', 'sablecraft-add-to-existing-order' ),
				'default'     => '0',
			),
			'tax_status'             => array(
				'title'   => __( 'Tax status', 'sablecraft-add-to-existing-order' ),
				'type'    => 'select',
				'default' => 'taxable',
				'options' => array(
					'taxable' => __( 'Taxable', 'sablecraft-add-to-existing-order' ),
					'none'    => _x( 'None', 'Tax status', 'sablecraft-add-to-existing-order' ),
				),
			),
			'statuses'               => array(
				'title'       => __( 'Orders that can be added to', 'sablecraft-add-to-existing-order' ),
				'type'        => 'multiselect',
				'class'       => 'wc-enhanced-select',
				'description' => __( 'Order statuses that count as “not shipped yet”.', 'sablecraft-add-to-existing-order' ),
				'default'     => array( 'wc-processing', 'wc-on-hold' ),
				'options'     => $statuses,
			),
			'exclude_methods'        => array(
				'title'       => __( 'Not for orders using', 'sablecraft-add-to-existing-order' ),
				'type'        => 'text',
				'description' => __( 'Shipping method IDs, comma separated. Orders using these (for example collection) can’t be added to.', 'sablecraft-add-to-existing-order' ),
				'default'     => 'local_pickup, pickup_location',
			),
			'max_orders'             => array(
				'title'             => __( 'Most orders to offer', 'sablecraft-add-to-existing-order' ),
				'type'              => 'number',
				'default'           => '3',
				'description'       => __( 'Newest first.', 'sablecraft-add-to-existing-order' ),
				'custom_attributes' => array(
					'min' => 1,
					'max' => 10,
				),
			),
			'max_age_days'           => array(
				'title'             => __( 'Only orders from the last … days', 'sablecraft-add-to-existing-order' ),
				'type'              => 'number',
				'default'           => '0',
				'description'       => __( '0 = no limit (pre-orders can be months old).', 'sablecraft-add-to-existing-order' ),
				'custom_attributes' => array( 'min' => 0 ),
			),
			'copy_address'           => array(
				'title'   => __( 'Delivery address', 'sablecraft-add-to-existing-order' ),
				'type'    => 'checkbox',
				'label'   => __( 'Use the earlier order’s delivery address on the new order', 'sablecraft-add-to-existing-order' ),
				'default' => 'yes',
			),
			'hide_for_subscriptions' => array(
				'title'   => __( 'Subscriptions', 'sablecraft-add-to-existing-order' ),
				'type'    => 'checkbox',
				'label'   => __( 'Don’t offer this when the basket contains a subscription', 'sablecraft-add-to-existing-order' ),
				'default' => 'yes',
			),
		);
	}

	/**
	 * Eligibility rules from this instance's settings.
	 *
	 * @return array
	 */
	public function rules() {
		$statuses = $this->get_option( 'statuses', array( 'wc-processing', 'wc-on-hold' ) );
		return array(
			'statuses'        => array_values( array_filter( (array) $statuses ) ),
			'exclude_methods' => array_values( array_filter( array_map( 'trim', explode( ',', (string) $this->get_option( 'exclude_methods', 'local_pickup, pickup_location' ) ) ) ) ),
			'max_orders'      => max( 1, min( 10, (int) $this->get_option( 'max_orders', 3 ) ) ),
			'max_age_days'    => max( 0, (int) $this->get_option( 'max_age_days', 0 ) ),
		);
	}

	/**
	 * Offer one rate per eligible earlier order.
	 *
	 * @param array $package Package.
	 */
	public function calculate_shipping( $package = array() ) {
		$user_id = isset( $package['user']['ID'] ) ? (int) $package['user']['ID'] : get_current_user_id();
		if ( $user_id <= 0 ) {
			return;
		}

		if ( class_exists( 'WC_Subscriptions_Cart' ) ) {
			// Never offer it for the shipping of future renewals.
			if ( method_exists( 'WC_Subscriptions_Cart', 'get_calculation_type' ) && 'recurring_total' === WC_Subscriptions_Cart::get_calculation_type() ) {
				return;
			}
			if ( 'yes' === $this->get_option( 'hide_for_subscriptions', 'yes' ) && WC_Subscriptions_Cart::cart_contains_subscription() ) {
				return;
			}
		}

		$cost = (float) wc_format_decimal( $this->get_option( 'cost', '0' ) );

		foreach ( Sablecraft_ATEO::eligible_orders( $user_id, $this->rules() ) as $order ) {
			$this->add_rate(
				array(
					'id'        => $this->get_rate_id( (string) $order->get_id() ),
					'label'     => Sablecraft_ATEO::label( (string) $this->get_option( 'title' ), $order ),
					'cost'      => max( 0, $cost ),
					'package'   => $package,
					'meta_data' => array( Sablecraft_ATEO::META_PARENT => $order->get_id() ),
				)
			);
		}
	}
}
