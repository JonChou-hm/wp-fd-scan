<?php
/**
 * Courier locality / office / address selection on the block checkout.
 *
 * The picker (assets/js/courier-blocks.js) sends each change through the Store
 * API cart-extension endpoint; the selection is kept in the same session as on
 * the classic checkout, so pricing, validation and saving are shared.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Methods\OfficeMethod;
use BulCommerce\Shipping\Methods\ProfileMethod;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Shipping\ShippingModule;

final class BlocksDeliveryFields {

	public const NAMESPACE = 'bulcom-delivery';

	public function __construct( private ?ClassicDeliveryFields $fields = null ) {}

	/**
	 * Built on first use, the way DeliveryDisplay does it.
	 *
	 * This class is registered on every request, because WooCommerce may already have loaded its
	 * blocks by then and the Store API has to be told at once. Building the 40 KB classic-checkout
	 * helper here would have read it on every request too, which is the very thing
	 * ClassicDeliveryHooks exists to avoid.
	 */
	private function fields(): ClassicDeliveryFields {
		return $this->fields ??= new ClassicDeliveryFields();
	}

	public function register(): void {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->store_api(); // WooCommerce may have loaded its blocks before this plugin booted
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this, 'store_api' ) );
		}
		add_action( 'woocommerce_blocks_checkout_block_registration', array( $this, 'integration' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'validate_and_save' ), 4, 2 );
		// Place order recalculates shipping before the order gets its payment method: the courier
		// price with cash on delivery must use the method being paid with.
		add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( $this, 'payment_method_first' ), 10, 2 );
	}

	public function store_api(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			return;
		}
		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => self::NAMESPACE,
				'callback'  => array( $this, 'update' ),
			)
		);
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
				'namespace'       => self::NAMESPACE,
				'data_callback'   => array( $this, 'cart_data' ),
				'schema_callback' => static fn() => array(
					'selections' => array(
						'description' => 'Courier locality and office chosen for each courier.',
						'type'        => 'object',
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
					'display'    => array(
						'description' => 'Shipping options per package as the checkout shows them.',
						'type'        => 'array',
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
					'payment_method' => array(
						'description' => 'Payment method the shipping prices were calculated for.',
						'type'        => 'string',
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
					'receiver_fee'   => array(
						'description' => 'Expected courier fee the buyer pays to the courier on delivery, in minor units.',
						'type'        => 'integer',
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
					'to_locker'      => array(
						'description' => 'Delivery is to a parcel locker, where nothing can be paid.',
						'type'        => 'boolean',
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
					'no_cod'         => array(
						'description' => 'Cash on delivery is not offered with the chosen delivery (the shop\'s choice for the courier).',
						'type'        => 'boolean',
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
				),
				'schema_type'     => ARRAY_A,
			)
		);
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
				'namespace'       => self::NAMESPACE,
				'schema_callback' => static fn() => array(
					'address_line' => array(
						'description' => 'Street address for courier delivery to an address.',
						'type'        => array( 'string', 'null' ),
						'context'     => array( 'view', 'edit' ),
					),
					'address'      => array(
						'description' => 'The address for courier delivery in parts: street or quarter (with the courier\'s id when chosen from its list), number, block, entrance, floor, apartment.',
						'type'        => array( 'object', 'null' ),
						'context'     => array( 'view', 'edit' ),
					),
				),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/** @param \Automattic\WooCommerce\Blocks\Integrations\IntegrationRegistry $registry */
	public function integration( $registry ): void {
		if ( interface_exists( \Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface::class ) ) {
			$registry->register( new BlocksIntegration() );
		}
	}

	/** Store API: the picker changed. */
	public function update( $data ): void {
		$data    = is_array( $data ) ? $data : array();
		if ( isset( $data['payment_method'] ) && function_exists( 'WC' ) && WC()->session ) {
			// The buyer picked another payment method: courier prices with cash on delivery follow it.
			$method   = sanitize_key( (string) $data['payment_method'] );
			$gateways = WC()->payment_gateways()->payment_gateways();
			// Only a method the shop offers: a switched-off gateway must not price the delivery as cash on delivery.
			if ( '' !== $method && isset( $gateways[ $method ] ) && 'yes' === $gateways[ $method ]->enabled ) {
				WC()->session->set( 'chosen_payment_method', $method );
			}
		}
		$courier = (string) ( $data['courier'] ?? '' );
		$profile = CourierProfiles::all()[ $courier ] ?? null;
		if ( isset( $data['city_id'] ) && $profile ) {
			// Looked up once here, so cart responses never scan the locality lists.
			$city              = absint( $data['city_id'] ) ? $profile->nomenclature()->city( absint( $data['city_id'] ) ) : null;
			$data['city_name'] = $city ? $city['name'] . ( $city['post_code'] ? ' (' . $city['post_code'] . ')' : '' ) : '';
			$data['city']      = (string) ( $city['name'] ?? '' );
			$data['post_code'] = (string) ( $city['post_code'] ?? '' );
		}
		if ( ! empty( $data['office_code'] ) && $profile ) {
			$office               = $profile->nomenclature()->office( (string) $data['office_code'] );
			$data['office_label'] = $office ? $office['name'] . ' (' . $office['code'] . ')' : '';
			// A town with several post codes has none of its own (BOX NOW): the office's stands for it.
			$town = $office ? $profile->nomenclature()->city( (int) $office['city_id'] ) : null;
			if ( $office && '' === (string) ( $town['post_code'] ?? '' ) && '' !== (string) ( $office['post_code'] ?? '' ) ) {
				$data['post_code'] = (string) $office['post_code'];
			}
		}
		$this->fields()->store_selection(
			array_filter(
				array(
					'bulcom_courier'      => (string) ( $data['courier'] ?? '' ),
					'bulcom_city_id'      => isset( $data['city_id'] ) ? absint( $data['city_id'] ) : null,
					'bulcom_office_code'  => isset( $data['office_code'] ) ? (string) $data['office_code'] : null,
					'bulcom_address_line' => isset( $data['address_line'] ) ? (string) $data['address_line'] : null,
					'bulcom_address'      => isset( $data['address'] ) && is_array( $data['address'] ) ? $data['address'] : null,
					'bulcom_city_label'   => isset( $data['city_name'] ) ? (string) $data['city_name'] : null,
					'bulcom_city_plain'   => isset( $data['city'] ) ? (string) $data['city'] : null,
					'bulcom_post_code'    => isset( $data['post_code'] ) ? (string) $data['post_code'] : null,
					'bulcom_office_label' => isset( $data['office_label'] ) ? (string) $data['office_label'] : null,
				),
				static fn( $v ) => null !== $v
			)
		);
	}

	/** The saved selections with locality names, so the picker shows them after a reload. */
	public function cart_data(): array {
		$out = array();
		foreach ( CourierProfiles::enabled() as $id => $profile ) {
			if ( $profile->uses_wc_address() ) {
				continue;
			}
			$selection = $this->fields()->selection( $id );
			if ( ! $selection ) {
				continue;
			}
			$label = (string) ( $selection['city_label'] ?? '' );
			// Only looked up when the label is missing: the lists are long and this runs per cart response.
			$city = '' === $label && ! empty( $selection['city_id'] ) ? $profile->nomenclature()->city( (int) $selection['city_id'] ) : null;
			if ( $city ) {
				$label = $city['name'] . ( $city['post_code'] ? ' (' . $city['post_code'] . ')' : '' ); // selection stored before labels were kept
			}
			$out[ $id ] = array(
				'city_id'      => (int) ( $selection['city_id'] ?? 0 ),
				'city_name'    => ! empty( $selection['city_id'] ) ? $label : '',
				'office_code'  => (string) ( $selection['office_code'] ?? '' ),
				'address_line' => (string) ( $selection['address_line'] ?? '' ),
				'address'      => (object) ( (array) ( $selection['address'] ?? array() ) ),
			);
			if ( CompactLayout::enabled() ) {
				// The compact block checkout fills WooCommerce's hidden address fields from these,
				// stored when the selection was saved (no list lookups on cart responses).
				$places = null;
				if ( ! isset( $selection['city_plain'] ) && ! empty( $selection['city_id'] ) ) {
					$places = $profile->nomenclature();
					$city   = $places->city( (int) $selection['city_id'] );
					$selection['city_plain'] = (string) ( $city['name'] ?? '' );
					$selection['post_code']  = (string) ( $city['post_code'] ?? '' );
				}
				if ( ! isset( $selection['office_label'] ) && '' !== $out[ $id ]['office_code'] ) {
					$office = ( $places ?? $profile->nomenclature() )->office( $out[ $id ]['office_code'] );
					$selection['office_label'] = $office ? $office['name'] . ' (' . $office['code'] . ')' : '';
				}
				$out[ $id ] += array(
					'city'         => ! empty( $selection['city_id'] ) ? (string) ( $selection['city_plain'] ?? '' ) : '',
					'post_code'    => ! empty( $selection['city_id'] ) ? (string) ( $selection['post_code'] ?? '' ) : '',
					'office_label' => '' !== $out[ $id ]['office_code'] ? (string) ( $selection['office_label'] ?? '' ) : '',
				);
			}
		}
		return array(
			'selections'     => (object) $out,
			'display'        => DeliveryDisplay::styled() ? ( new DeliveryDisplay( $this->fields() ) )->packages() : array(),
			'payment_method' => function_exists( 'WC' ) && WC()->session ? (string) WC()->session->get( 'chosen_payment_method' ) : '',
			// Expected courier fee the buyer pays on delivery (minor units), shown under the total.
			'receiver_fee'   => \BulCommerce\Shipping\ReceiverFee::for_cart(),
			// Whether that fee is only an estimate (a table price): the "≈" is shown only then.
			'receiver_fee_estimated' => \BulCommerce\Shipping\ReceiverFee::estimated_for_cart(),
			'to_locker'      => LockerPayment::locker_refuses_cod(),
			'no_cod'         => CodRules::refused_for_cart(),
		);
	}

	/**
	 * @param \WC_Customer     $customer
	 * @param \WP_REST_Request $request
	 */
	public function payment_method_first( $customer, $request ): void {
		if ( ! $request instanceof \WP_REST_Request || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$method = sanitize_key( (string) ( $request['payment_method'] ?? '' ) );
		if ( '' !== $method && WC()->session->get( 'chosen_payment_method' ) !== $method ) {
			WC()->session->set( 'chosen_payment_method', $method );
		}
	}

	/**
	 * Place order on the block checkout: the same checks as the classic checkout,
	 * then the delivery is stored on the order.
	 *
	 * @param \WC_Order $order
	 */
	public function validate_and_save( $order, $request = null ): void {
		// Only "Place order" (POST); the draft order is also updated while the buyer is still choosing.
		if ( ! $order instanceof \WC_Order || ( $request instanceof \WP_REST_Request && 'POST' !== $request->get_method() ) ) {
			return;
		}
		$rates  = array_map( static fn( \WC_Order_Item_Shipping $i ) => $i->get_method_id() . ':' . $i->get_instance_id(), array_values( $order->get_items( 'shipping' ) ) );
		$common = new \WP_Error();
		ClassicDeliveryFields::common_checks( $order->get_billing_phone() ?: $order->get_shipping_phone(), $order->get_payment_method(), \BulCommerce\Vat\Money::to_minor( (float) $order->get_total() ), $common, $rates ?: null );
		if ( $common->has_errors() ) {
			throw new RouteException( 'bulcom_delivery_incomplete', esc_html( (string) $common->get_error_message() ), 400 );
		}
		if ( ! ClassicDeliveryFields::chosen_method() ) {
			$order->delete_meta_data( \BulCommerce\Shipping\Delivery::ORDER_META ); // the draft order may carry an earlier attempt's delivery
			return;
		}
		$extension = $request instanceof \WP_REST_Request ? (array) ( $request['extensions'][ self::NAMESPACE ] ?? array() ) : array();
		$chosen = ClassicDeliveryFields::chosen_method();
		if ( isset( $extension['address'] ) && is_array( $extension['address'] ) && ( ! isset( $extension['address']['for_courier'] ) || ( $chosen && $chosen->courier_id() === (string) $extension['address']['for_courier'] ) ) ) {
			// Sent with the order itself, so an address typed just before "Place order" is never lost.
			$this->fields()->store_selection(
				array(
					'bulcom_courier' => ClassicDeliveryFields::chosen_method()->courier_id(),
					'bulcom_address' => $extension['address'],
				)
			);
		} elseif ( isset( $extension['address_line'] ) ) {
			$this->fields()->store_selection(
				array(
					'bulcom_courier'      => ClassicDeliveryFields::chosen_method()->courier_id(),
					'bulcom_address_line' => (string) $extension['address_line'],
				)
			);
		} elseif ( isset( $extension['office_code'] ) && '' !== (string) $extension['office_code'] && ( ! isset( $extension['for_courier'] ) || $chosen->courier_id() === (string) $extension['for_courier'] ) ) {
			// Sent with the order too, so an office picked just before "Place order" survives a dropped update().
			//
			// Only for the town the picker holds now, though. The office travels here the moment it is
			// picked and stays until another one is picked; a buyer who then moves to a second town and
			// leaves it without an office would otherwise be sent the first town's office back, silently,
			// as the destination of the order they just placed. A town that never reached the session
			// (its update was the dropped one) is the case this branch is for, so it is let through.
			$sent_city   = absint( $extension['city_id'] ?? 0 );
			$stored_city = (int) ( $this->fields()->selection( $chosen->courier_id() )['city_id'] ?? 0 );
			if ( 0 === $sent_city || 0 === $stored_city || $sent_city === $stored_city ) {
				$this->fields()->store_selection(
					array_filter(
						array(
							'bulcom_courier'     => $chosen->courier_id(),
							'bulcom_city_id'     => $sent_city ?: null,
							'bulcom_office_code' => (string) $extension['office_code'],
						),
						static fn( $v ) => null !== $v
					)
				);
			}
		}
		$errors = new \WP_Error();
		// The order's own phone and payment method: the common checks above already passed with them.
		$this->fields()->validate(
			array(
				'billing_phone'  => $order->get_billing_phone() ?: $order->get_shipping_phone(),
				'payment_method' => $order->get_payment_method(),
			),
			$errors
		);
		if ( $errors->has_errors() ) {
			throw new RouteException( 'bulcom_delivery_incomplete', esc_html( (string) $errors->get_error_message() ), 400 );
		}
		$this->fields()->save( $order, array() );
	}

	/** Script data: which rates need which picker. */
	public static function script_data(): array {
		$methods = array();
		foreach ( ShippingModule::methods( array() ) as $method_id => $class ) {
			if ( ! is_subclass_of( $class, ProfileMethod::class ) || ShippingModule::method_uses_wc_address( $method_id ) ) {
				continue;
			}
			$courier = preg_match( '/^bulcom_([a-z0-9]+)_/', $method_id, $m ) ? $m[1] : '';
			$profile = CourierProfiles::all()[ $courier ] ?? null;
			if ( ! $profile ) {
				continue;
			}
			$office              = is_subclass_of( $class, OfficeMethod::class );
			$methods[ $method_id ] = array(
				'courier'      => $courier,
				'type'         => $office ? ShipmentRequest::TO_OFFICE : ShipmentRequest::TO_ADDRESS,
				'lockers_only' => $profile->lockers_only() || is_subclass_of( $class, \BulCommerce\Shipping\Methods\LockerMethod::class ),
				'localities'   => rest_url( 'bulcom/v1/' . $courier . '/localities' ),
				'offices'      => rest_url( 'bulcom/v1/' . $courier . '/offices' ),
				'map'          => rest_url( 'bulcom/v1/' . $courier . '/map' ),
				'streets'      => rest_url( 'bulcom/v1/' . $courier . '/streets' ),
				'has_streets'  => $profile->provides_streets(),
			);
		}
		// Selling to other countries: the countries the buyer chooses from, Bulgaria first.
		$countries = array();
		if ( Abroad::enabled() ) {
			foreach ( Abroad::named( array_merge( array( 'BG' ), Abroad::countries() ) ) as $code => $name ) {
				$countries[] = array(
					'code' => $code,
					'name' => $name,
				);
			}
		}
		return DeliveryDisplay::script_strings() + array(
			'compact' => CompactLayout::enabled(),
			'abroad'  => $countries,
			'pickup'  => CompactLayout::shop_address(),
			'methods' => $methods,
			'i18n'    => array(
				'title'        => __( 'Delivery details', 'bulcommerce' ),
				'country'      => __( 'Country', 'bulcommerce' ),
				'feeGoodsTotal' => __( 'Total without delivery', 'bulcommerce' ),
				'feeTotal'      => __( 'Total with delivery', 'bulcommerce' ),
				/* translators: %s: expected courier fee */
				'feeNote'       => __( 'The delivery (%s) is paid to the courier when you receive the parcel.', 'bulcommerce' ),
				'town'         => __( 'Town / village', 'bulcommerce' ),
				'placeholder'  => __( 'Start typing, e.g. Plovdiv', 'bulcommerce' ),
				'office'       => __( 'Office', 'bulcommerce' ),
				'locker'       => __( 'Parcel locker', 'bulcommerce' ),
				'chooseOffice' => __( '- choose an office -', 'bulcommerce' ),
				'chooseLocker' => __( '- choose a parcel locker -', 'bulcommerce' ),
				'noOffice'     => __( 'There is no office in this locality. Choose a nearby town or delivery to address.', 'bulcommerce' ),
				'noLocker'     => __( 'There is no parcel locker in this locality. Choose a nearby town or another delivery option.', 'bulcommerce' ),
				'address'      => __( 'Street and number, block, entrance, floor, apartment', 'bulcommerce' ),
				'street'       => __( 'Street or quarter', 'bulcommerce' ),
				'streetHint'   => __( 'e.g. bul. Vitosha or Mladost 1', 'bulcommerce' ),
				'details'      => ClassicDeliveryFields::address_detail_labels(),
				'noResults'    => __( 'No matching locality', 'bulcommerce' ),
				/* translators: %s: region (province) of a locality in the town suggestions */
				'region'       => __( ', %s province', 'bulcommerce' ),
				'pending'      => __( 'Courier delivery', 'bulcommerce' ),
				'pickupLine'   => __( 'Pickup from the shop', 'bulcommerce' ),
				'error'        => __( 'Localities could not be loaded. Please try again.', 'bulcommerce' ),
				'filter'       => __( 'Filter offices by name or street', 'bulcommerce' ),
				'saveError'    => __( 'Your delivery choice could not be saved. Please try again.', 'bulcommerce' ),
				'loadError'    => __( 'The offices could not be loaded right now. Please try again in a moment.', 'bulcommerce' ),
			),
		);
	}
}
