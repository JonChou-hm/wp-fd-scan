<?php

namespace Heureka\Repositories;

use ErrorException;
use Heureka\Controllers\ProductItemIdController;
use Heureka\Helpers\VariationCombinations;
use Heureka\Models\OrderModel;
use HeurekaDeps\Hcapi\Services\OrderSend as OrderSendService;

/**
 * @method OrderModel|null get( $source = null )
 * @method OrderModel[] find( array $args = array() )
 * @method OrderModel[] find_all( array $args = array() )
 */
class OrderRepository extends \HeurekaDeps\Wpify\Model\OrderRepository {

	private SettingsRepository $settings_repository;
	private ProductItemIdController $product_item_id_controller;
	private VariationCombinations $combinations;

	public function __construct(
		ProductItemIdController $product_item_id_controller,
		SettingsRepository $settings_repository,
		VariationCombinations $combinations
	) {
		$this->settings_repository        = $settings_repository;
		$this->product_item_id_controller = $product_item_id_controller;
		$this->combinations               = $combinations;
	}

	/**
	 * @inheritDoc
	 */
	public function model(): string {
		return OrderModel::class;
	}

	/**
	 * @param array $data
	 *
	 * @return bool|OrderModel|\WC_Order|\WP_Error
	 * @throws \WC_Data_Exception
	 */
	public function create_order_from_heureka_data( array $data ) {
		$customer         = isset( $data[ OrderSendService::KEY_CUSTOMER ] ) && is_array( $data[ OrderSendService::KEY_CUSTOMER ] ) ? $data[ OrderSendService::KEY_CUSTOMER ] : array();
		$delivery_address = isset( $data[ OrderSendService::KEY_DELIVERY_ADDRESS ] ) && is_array( $data[ OrderSendService::KEY_DELIVERY_ADDRESS ] ) ? $data[ OrderSendService::KEY_DELIVERY_ADDRESS ] : array();

		$billing = array(
			'first_name' => $customer[ OrderSendService::CUSTOMER_FIRSTNAME ] ?? '',
			'last_name'  => $customer[ OrderSendService::CUSTOMER_LASTNAME ] ?? '',
			'company'    => $customer[ OrderSendService::CUSTOMER_COMPANY ] ?? '',
			'email'      => $customer[ OrderSendService::CUSTOMER_EMAIL ] ?? '',
			'phone'      => $customer[ OrderSendService::CUSTOMER_PHONE ] ?? '',
			'address_1'  => $customer[ OrderSendService::CUSTOMER_STREET ] ?? '',
			'city'       => $customer[ OrderSendService::CUSTOMER_CITY ] ?? '',
			'postcode'   => $customer[ OrderSendService::CUSTOMER_POST_CODE ] ?? '',
			'country'    => $customer[ OrderSendService::CUSTOMER_STATE ] ?? '',
		);

		$shipping = array(
			'first_name' => $delivery_address[ OrderSendService::DELIVERY_ADDRESS_FIRSTNAME ] ?? '',
			'last_name'  => $delivery_address[ OrderSendService::DELIVERY_ADDRESS_LASTNAME ] ?? '',
			'company'    => $delivery_address[ OrderSendService::DELIVERY_ADDRESS_COMPANY ] ?? '',
			'address_1'  => $delivery_address[ OrderSendService::DELIVERY_ADDRESS_STREET ] ?? '',
			'city'       => $delivery_address[ OrderSendService::DELIVERY_ADDRESS_CITY ] ?? '',
			'postcode'   => $delivery_address[ OrderSendService::DELIVERY_ADDRESS_POST_CODE ] ?? '',
			'country'    => $delivery_address[ OrderSendService::DELIVERY_ADDRESS_STATE ] ?? '',
		);

		$order = wc_create_order();

		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$order->set_address( $billing );
		$order->set_address( $shipping, 'shipping' );

		if ( isset( $customer[ OrderSendService::CUSTOMER_IC ] ) ) {
			$order->add_meta_data( '_billing_ic', $customer[ OrderSendService::CUSTOMER_IC ] );
		}
		if ( isset( $customer[ OrderSendService::CUSTOMER_DIC ] ) ) {
			$order->add_meta_data( '_billing_dic', $customer[ OrderSendService::CUSTOMER_DIC ] );
		}

		// Pickup-point identifier per Heureka 2022-11 spec (originalId is the current
		// field; depotId is deprecated but still sent — store both for compatibility).
		if ( ! empty( $delivery_address[ OrderSendService::DELIVERY_ADDRESS_ORIGINAL_ID ] ) ) {
			$order->add_meta_data( '_heureka_pickup_point_id', (string) $delivery_address[ OrderSendService::DELIVERY_ADDRESS_ORIGINAL_ID ] );
		}
		if ( ! empty( $delivery_address[ OrderSendService::DELIVERY_ADDRESS_DEPOT_ID ] ) ) {
			$order->add_meta_data( '_heureka_depot_id', (string) $delivery_address[ OrderSendService::DELIVERY_ADDRESS_DEPOT_ID ] );
		}

		// Electronic license flag (optional).
		if ( isset( $data[ OrderSendService::KEY_E_LICENCE ] ) ) {
			$order->add_meta_data( '_heureka_e_licence', (bool) $data[ OrderSendService::KEY_E_LICENCE ] ? 'yes' : 'no' );
		}

		// Online payment details (Adyen / legacy PayU-like).
		if ( isset( $data[ OrderSendService::KEY_PAYMENT_ONLINE_TYPE ] ) && is_array( $data[ OrderSendService::KEY_PAYMENT_ONLINE_TYPE ] ) ) {
			$order->add_meta_data( '_heureka_payment_online_type', $data[ OrderSendService::KEY_PAYMENT_ONLINE_TYPE ] );
		}

		$products = isset( $data[ OrderSendService::KEY_PRODUCTS ] ) && is_array( $data[ OrderSendService::KEY_PRODUCTS ] ) ? $data[ OrderSendService::KEY_PRODUCTS ] : array();
		foreach ( $products as $product ) {
			$raw_item_id = (string) ( $product[ OrderSendService::PRODUCT_ID ] ?? '' );
			$quantity    = (int) ( $product[ OrderSendService::PRODUCT_COUNT ] ?? 0 );

			// Generic `_Q_` combination ID — parse deterministically and add WC line item
			// with the exact attribute map. Fails closed: malformed / unknown / invalid →
			// ErrorException → HTTP 400 via ApiDispatcherTrait (not silent HTTP 500).
			if ( $this->combinations->is_combination_id( $raw_item_id ) ) {
				$parsed = $this->combinations->parse_id( $raw_item_id );
				if ( null === $parsed ) {
					throw new ErrorException( sprintf(
						/* translators: %s: raw combination ID */
						__( 'Invalid combination ID format: %s', 'heureka' ),
						$raw_item_id
					) );
				}

				$variation = wc_get_product( $parsed['variation_id'] );
				if ( ! $variation || ! $variation->is_type( 'variation' ) ) {
					throw new ErrorException( sprintf(
						/* translators: %s: raw combination ID */
						__( 'Combination ID references unknown variation: %s', 'heureka' ),
						$raw_item_id
					) );
				}

				$invalid = $this->combinations->validate_attributes_against_parent( $variation, $parsed['attributes'] );
				if ( ! empty( $invalid ) ) {
					throw new ErrorException( sprintf(
						/* translators: %s: raw combination ID */
						__( 'Combination ID contains invalid attribute values: %s', 'heureka' ),
						$raw_item_id
					) );
				}

				$tax_rate_info = 0;
				$tax_rates     = \WC_Tax::get_rates( $variation->get_tax_class() );
				if ( ! empty( $tax_rates ) ) {
					$tax_rate      = reset( $tax_rates );
					$tax_rate_info = (int) $tax_rate['rate'];
				}

				$product_args = array(
					'subtotal'  => $this->get_price_ex_vat( (float) ( $product[ OrderSendService::PRODUCT_PRICE ] ?? 0 ), $tax_rate_info ),
					'total'     => $this->get_price_ex_vat( (float) ( $product[ OrderSendService::PRODUCT_TOTAL_PRICE ] ?? 0 ), $tax_rate_info ),
					'variation' => $this->combinations->attributes_for_add_product( $parsed['attributes'] ),
				);

				$order->add_product( $variation, $quantity, $product_args );
				continue;
			}

			$wc_product    = wc_get_product( $this->product_item_id_controller->get_product_id( $raw_item_id ) );
			$tax_rate_info = 0;

			if ( $wc_product ) {
				$tax_rates = \WC_Tax::get_rates( $wc_product->get_tax_class() );
				if ( ! empty( $tax_rates ) ) {
					$tax_rate      = reset( $tax_rates );
					$tax_rate_info = (int) $tax_rate['rate'];
				}
			}

			$product_args = array(
				'subtotal' => $this->get_price_ex_vat( (float) ( $product[ OrderSendService::PRODUCT_PRICE ] ?? 0 ), $tax_rate_info ),
				'total'    => $this->get_price_ex_vat( (float) ( $product[ OrderSendService::PRODUCT_TOTAL_PRICE ] ?? 0 ), $tax_rate_info ),
			);

			$order->add_product( $wc_product, $quantity, $product_args );
		}

		$calculate_tax_for = array(
			'country'  => $delivery_address[ OrderSendService::DELIVERY_ADDRESS_STATE ] ?? '',
			'state'    => '', // Can be set (optional)
			'postcode' => '', // Can be set (optional)
			'city'     => '', // Can be set (optional)
		);

		$shipping_method = isset( $data[ OrderSendService::KEY_DELIVERY_ID ] )
			? $this->settings_repository->get_shipping_method_by_id( $data[ OrderSendService::KEY_DELIVERY_ID ] )
			: null;
		if ( $shipping_method ) {
			$item = new \WC_Order_Item_Shipping();
			$item->set_props(
				array(
					'method_title' => $shipping_method['name'],
					'method_id'    => $shipping_method['method'],
					'total'        => $this->get_price_ex_vat( (float) ( $data[ OrderSendService::KEY_DELIVERY_PRICE ] ?? 0 ), (float) $shipping_method['vat'] ),
				)
			);
			$item->calculate_taxes( $calculate_tax_for );
			$item->save();
			$order->add_item( $item );
		}

		$payment = isset( $data[ OrderSendService::KEY_PAYMENT_ID ] )
			? $this->settings_repository->get_payment_method_by_id( $data[ OrderSendService::KEY_PAYMENT_ID ] )
			: null;
		if ( $payment ) {
			// `method` is the WC gateway key (e.g. "bacs", "cod") — what set_payment_method()
			// expects. `id` is the merchant-defined numeric ID used only for Heureka pairing.
			$gateway_key = $payment['method'] ?? '';
			if ( '' !== $gateway_key ) {
				$order->set_payment_method( $gateway_key );
			}
			$order->set_payment_method_title( $payment['name'] );

			$payment_price = (float) ( $data[ OrderSendService::KEY_PAYMENT_PRICE ] ?? 0 );
			if ( $payment_price > 0 ) {
				$fee = new \WC_Order_Item_Fee();
				$fee->set_props( array(
					'name'  => $payment['name'],
					'total' => $payment_price,
				) );
				$fee->calculate_taxes( $calculate_tax_for );
				$fee->save();
				$order->add_item( $fee );
			}
		}
		if ( ! empty( $data[ OrderSendService::KEY_NOTE ] ) ) {
			$order->set_customer_note( (string) $data[ OrderSendService::KEY_NOTE ] );
		}

		$order->calculate_totals();

		$order_model              = $this->get( $order->get_id() );
		$order_model->_heureka_id = $data[ OrderSendService::KEY_HEUREKA_ID ] ?? null;

		return $this->save( $order_model );
	}

	/**
	 * Get price ex vat
	 *
	 * @param float $price Price.
	 * @param float $vat   VAT.
	 *
	 * @return int|float
	 */
	private function get_price_ex_vat( float $price, float $vat ) {
		if ( 0.0 !== $vat ) {
			return $price / ( 100 + $vat ) * 100;
		}

		return $price;
	}
}
