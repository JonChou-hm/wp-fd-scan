<?php

namespace Heureka\HeurekaApi\In;

use Heureka\Controllers\ProductItemIdController;
use Heureka\Helpers\VariationCombinations;
use Heureka\Repositories\SettingsRepository;
use Heureka\Settings;
use HeurekaDeps\Hcapi\Codes\StoreType;
use HeurekaDeps\Hcapi\Services\PaymentDelivery as PaymentDeliveryService;
use WC_Product;

/**
 * Handler for the inbound `payment/delivery` endpoint.
 *
 * Heureka sends the current cart contents (`products[]`: id + count) and expects
 * the shop to respond with available shipping methods, payment methods and their
 * valid combinations (bindings). Combination IDs from the "any variations" feature
 * are resolved unconditionally — the toggle does not apply to inbound requests.
 *
 * Default behaviour returns the full list of configured methods regardless of cart.
 * Site-specific filters (`heureka_payment_delivery_transport` / `_payment` / `_binding`)
 * receive the resolved cart items as the 2nd argument so the merchant can filter by
 * weight, total price or any other cart-based rule.
 *
 * @author Oldřich Taufer <oldrich.taufer@heureka.cz>
 */
class PaymentDelivery {

	private SettingsRepository $settings_repository;
	private ProductItemIdController $product_item_id_controller;
	private VariationCombinations $combinations;

	public function __construct(
		SettingsRepository $settings_repository,
		ProductItemIdController $product_item_id_controller,
		VariationCombinations $combinations
	) {
		$this->settings_repository        = $settings_repository;
		$this->product_item_id_controller = $product_item_id_controller;
		$this->combinations               = $combinations;
	}

	/**
	 * @param array $receive_data
	 *
	 * @return array
	 */
	public function handle_request( array $receive_data ): array {
		$cart_items = $this->resolve_cart_items( $receive_data );

		$transport = array_map(
			function ( $item ) {
				$data = array(
					PaymentDeliveryService::TRANSPORT_ID          => (int) $item['id'],
					PaymentDeliveryService::TRANSPORT_TYPE        => (int) $item['heureka_method'],
					PaymentDeliveryService::TRANSPORT_NAME        => $item['name'],
					PaymentDeliveryService::TRANSPORT_PRICE       => floatval( $item['price'] ),
					PaymentDeliveryService::TRANSPORT_DESCRIPTION => isset( $item['description'] ) ? $item['description'] : '',
				);

				if ( ! empty( $item['store'] ) ) {
					$stores = $this->settings_repository->get_option( Settings::SECTION_MARKETPLACE, 'stores' );
					foreach ( $stores as $store ) {
						if ( $store['id'] === $item['store'] ) {
							$data[ PaymentDeliveryService::KEY_STORE ] = array(
								PaymentDeliveryService::STORE_TYPE => StoreType::STORE_TYPE_INTERNAL,
								PaymentDeliveryService::STORE_ID   => (int) $store['id'],
							);
							break;
						} elseif ( $store['shipper_id'] === $item['store'] ) {
							$data[ PaymentDeliveryService::KEY_STORE ] = array(
								PaymentDeliveryService::STORE_TYPE => StoreType::STORE_TYPE_DEPOT_API,
								PaymentDeliveryService::STORE_ID   => (int) $store['shipper_id'],
							);
						}
					}
				}

				return $data;
			},
			$this->settings_repository->get_option( Settings::SECTION_MARKETPLACE, 'shipping_methods', array() )
		);

		$payment = array_map(
			function ( $item ) {
				return array(
					PaymentDeliveryService::PAYMENT_ID    => (int) $item['id'],
					PaymentDeliveryService::PAYMENT_TYPE  => (int) $item['heureka_method'],
					PaymentDeliveryService::PAYMENT_PRICE => floatval( $item['price'] ),
					PaymentDeliveryService::PAYMENT_NAME  => $item['name'],
				);
			},
			$this->settings_repository->get_option( Settings::SECTION_MARKETPLACE, 'payment_methods', array() )
		);

		$binding = array_map(
			function ( $item ) {
				return array(
					PaymentDeliveryService::BINDING_ID           => (int) $item['id'],
					PaymentDeliveryService::BINDING_TRANSPORT_ID => (int) $item['shipping'],
					PaymentDeliveryService::BINDING_PAYMENT_ID   => (int) $item['payment'],
				);
			},
			$this->settings_repository->get_option( Settings::SECTION_MARKETPLACE, 'shipping_payment_bindings', array() )
		);

		return array(
			PaymentDeliveryService::KEY_TRANSPORT => (array) apply_filters( 'heureka_payment_delivery_transport', $transport, $cart_items ),
			PaymentDeliveryService::KEY_PAYMENT   => (array) apply_filters( 'heureka_payment_delivery_payment', $payment, $cart_items ),
			PaymentDeliveryService::KEY_BINDING   => (array) apply_filters( 'heureka_payment_delivery_binding', $binding, $cart_items ),
		);
	}

	/**
	 * Resolve input products[] (raw Heureka IDs, including `_Q_` combinations) to a list
	 * of WC products with their requested quantities. Empty / unknown IDs are silently
	 * skipped (endpoint never fails on bad cart input).
	 *
	 * @return array<int, array{raw_id:string, wc_product:WC_Product, quantity:int}>
	 */
	private function resolve_cart_items( array $receive_data ): array {
		$input_products = isset( $receive_data[ PaymentDeliveryService::KEY_PRODUCTS ] ) && is_array( $receive_data[ PaymentDeliveryService::KEY_PRODUCTS ] )
			? $receive_data[ PaymentDeliveryService::KEY_PRODUCTS ]
			: array();

		$cart_items = array();
		foreach ( $input_products as $entry ) {
			$raw = isset( $entry[ PaymentDeliveryService::PRODUCT_ID ] ) ? (string) $entry[ PaymentDeliveryService::PRODUCT_ID ] : '';
			$qty = (int) ( $entry[ PaymentDeliveryService::PRODUCT_COUNT ] ?? 0 );
			if ( '' === $raw || $qty <= 0 ) {
				continue;
			}

			if ( $this->combinations->is_combination_id( $raw ) ) {
				$parsed = $this->combinations->parse_id( $raw );
				if ( $parsed && $parsed['variation_id'] > 0 ) {
					$wc_product = wc_get_product( $parsed['variation_id'] );
					if ( $wc_product instanceof WC_Product ) {
						$cart_items[] = array(
							'raw_id'     => $raw,
							'wc_product' => $wc_product,
							'quantity'   => $qty,
						);
					}
				}
				continue;
			}

			$wc_id = $this->product_item_id_controller->get_product_id( $raw );
			if ( $wc_id <= 0 ) {
				continue;
			}
			$wc_product = wc_get_product( $wc_id );
			if ( $wc_product instanceof WC_Product ) {
				$cart_items[] = array(
					'raw_id'     => $raw,
					'wc_product' => $wc_product,
					'quantity'   => $qty,
				);
			}
		}

		return $cart_items;
	}
}
