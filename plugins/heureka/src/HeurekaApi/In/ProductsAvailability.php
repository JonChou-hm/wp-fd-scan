<?php

namespace Heureka\HeurekaApi\In;

use Heureka\Controllers\ProductItemIdController;
use Heureka\Helpers\VariationCombinations;
use Heureka\Models\ProductModel;
use Heureka\Repositories\ProductRepository;
use Heureka\Repositories\SettingsRepository;
use HeurekaDeps\Hcapi\Services\ProductsAvailability as ProductsAvailabilityService;

/**
 * @author Oldřich Taufer <oldrich.taufer@heureka.cz>
 */
class ProductsAvailability {

	private ProductRepository $product_repository;
	private SettingsRepository $settings_repository;
	private ProductItemIdController $product_item_id_controller;
	private VariationCombinations $combinations;

	public function __construct(
		ProductRepository $product_repository,
		SettingsRepository $settings_repository,
		ProductItemIdController $product_item_id_controller,
		VariationCombinations $combinations
	) {
		$this->product_repository         = $product_repository;
		$this->settings_repository        = $settings_repository;
		$this->product_item_id_controller = $product_item_id_controller;
		$this->combinations               = $combinations;
	}

	/**
	 * Obtains data from Heureka, process them and returns response from shop for PRODUCTS/AVAILABILITY.
	 *
	 * Supports three ID shapes on input:
	 *   - `_Q_` combination ID (generic variation expansion) → resolves to variation_id
	 *   - Custom ITEM_ID mapped via `ProductItemIdRepository` → resolves to product_id
	 *   - Numeric WC product / variation ID → used as-is
	 *
	 * @param array $receive_data
	 *
	 * @return array
	 */
	public function handle_request( array $receive_data ): array {
		$input_products = isset( $receive_data[ ProductsAvailabilityService::KEY_PRODUCTS ] ) && is_array( $receive_data[ ProductsAvailabilityService::KEY_PRODUCTS ] )
			? $receive_data[ ProductsAvailabilityService::KEY_PRODUCTS ]
			: array();

		// Keep raw IDs (what Heureka sent) + map each to a WC ID (what we query the DB for).
		// `raw_ids_in_order` preserves input order for the "not-found" fallback echo.
		$raw_ids_in_order = array();
		$raw_to_wc        = array();
		$counts           = array();

		foreach ( $input_products as $item ) {
			$raw = isset( $item[ ProductsAvailabilityService::PRODUCT_ID ] ) ? (string) $item[ ProductsAvailabilityService::PRODUCT_ID ] : '';
			if ( '' === $raw ) {
				continue;
			}
			$raw_ids_in_order[]  = $raw;
			$counts[ $raw ]      = (int) ( $item[ ProductsAvailabilityService::PRODUCT_COUNT ] ?? 0 );

			if ( $this->combinations->is_combination_id( $raw ) ) {
				$parsed = $this->combinations->parse_id( $raw );
				if ( $parsed && $parsed['variation_id'] > 0 ) {
					$raw_to_wc[ $raw ] = (int) $parsed['variation_id'];
				}
				continue;
			}

			$wc_id = $this->product_item_id_controller->get_product_id( $raw );
			if ( $wc_id > 0 ) {
				$raw_to_wc[ $raw ] = $wc_id;
			}
		}

		// Load resolved WC products (unique IDs). `ProductRepository::find_by_ids()` doesn't
		// return variations (wc_get_products filters them out), so we `get()` per ID which
		// handles both products and variations uniformly.
		$products_by_wc_id = array();
		foreach ( array_unique( $raw_to_wc ) as $wc_id ) {
			$product = $this->product_repository->get( (int) $wc_id );
			if ( $product ) {
				$products_by_wc_id[ (int) $wc_id ] = $product;
			}
		}

		$result = array();
		$total  = 0.0;

		foreach ( $raw_ids_in_order as $raw ) {
			if ( ! isset( $raw_to_wc[ $raw ] ) || ! isset( $products_by_wc_id[ $raw_to_wc[ $raw ] ] ) ) {
				// Unknown to the shop — echo it back as unavailable.
				$result[] = array(
					ProductsAvailabilityService::PRODUCT_ID          => $raw,
					ProductsAvailabilityService::PRODUCT_AVAILABLE   => false,
					ProductsAvailabilityService::PRODUCT_COUNT       => 0,
					ProductsAvailabilityService::PRODUCT_DELIVERY    => '-1',
					ProductsAvailabilityService::PRODUCT_NAME        => '',
					ProductsAvailabilityService::PRODUCT_PRICE       => 0.0,
					ProductsAvailabilityService::PRODUCT_PRICE_TOTAL => 0.0,
				);
				continue;
			}

			/** @var ProductModel $product */
			$product     = $products_by_wc_id[ $raw_to_wc[ $raw ] ];
			$wc_product  = $product->get_wc_product();
			$requested   = $counts[ $raw ] ?? 0;
			$count       = $wc_product && $wc_product->get_manage_stock()
				? min( $product->stock_quantity, $requested )
				: $requested;
			$available   = $wc_product && $wc_product->get_manage_stock()
				? $product->stock_quantity >= $count
				: $product->is_in_stock;
			$price_total = (float) $product->price * $count;
			$total       += $price_total;

			$result[] = array(
				// Echo back the original raw ID — Heureka pairs by what it sent.
				ProductsAvailabilityService::PRODUCT_ID          => $raw,
				ProductsAvailabilityService::PRODUCT_AVAILABLE   => $available,
				ProductsAvailabilityService::PRODUCT_COUNT       => $count,
				ProductsAvailabilityService::PRODUCT_DELIVERY    => $product->is_in_stock && $wc_product && ! $wc_product->is_on_backorder()
					? (int) $this->settings_repository->get_feed_setting( 'delivery' )
					: (int) $this->settings_repository->get_feed_setting( 'delivery_out_of_stock' ),
				// Heureka spec: name max 255 chars.
				ProductsAvailabilityService::PRODUCT_NAME        => mb_substr( (string) $product->name, 0, 255, 'UTF-8' ),
				ProductsAvailabilityService::PRODUCT_PRICE       => $product->price,
				ProductsAvailabilityService::PRODUCT_PRICE_TOTAL => $price_total,
			);
		}

		return array(
			ProductsAvailabilityService::KEY_PRODUCTS  => $result,
			ProductsAvailabilityService::KEY_PRICE_SUM => (float) $total,
		);
	}

}
