<?php
/**
 * Complete DükkanKit data cleanup orchestration.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Admin;

final class DataCleanupService {
	public const OPTION_NAMES = array(
		'wctt_custom_fields',
		'wctt_custom_validation',
		'wctt_proforma',
		'wctt_bulk_kdv_journal',
		'wctt_checkout_editor',
		'wctt_require_invoice_identity',
		'wctt_enable_city_district',
		'wctt_kdv_managed_rate_ids',
		'wctt_kdv_20_enabled',
		'wctt_kdv_20_rate',
		'wctt_kdv_20_name',
		'wctt_kdv_20_shipping',
		'wctt_kdv_10_enabled',
		'wctt_kdv_10_rate',
		'wctt_kdv_10_name',
		'wctt_kdv_10_shipping',
		'wctt_kdv_1_enabled',
		'wctt_kdv_1_rate',
		'wctt_kdv_1_name',
		'wctt_kdv_1_shipping',
	);

	public const ORDER_META_KEYS = array(
		'_wctt_custom_fields',
		'_wctt_invoice_type',
		'_wctt_tckn',
		'_wctt_vkn',
		'_wctt_tax_office',
		'_wc_other/woocommerce-turkiye-toolkit/invoice-type',
		'_wc_other/woocommerce-turkiye-toolkit/tckn',
		'_wc_other/woocommerce-turkiye-toolkit/vkn',
		'_wc_other/woocommerce-turkiye-toolkit/tax-office',
	);

	public function __construct( private readonly DataCleanupRepository $repository ) {}

	/** @return array{tax_rates: int, orders: int, options: int} */
	public function cleanup(): array {
		$rate_ids      = $this->repository->managed_tax_rate_ids();
		$deleted_rates = 0;
		foreach ( $rate_ids as $rate_id ) {
			$this->repository->delete_tax_rate( $rate_id );
			$rate_ids = array_values( array_diff( $rate_ids, array( $rate_id ) ) );
			$this->repository->store_managed_tax_rate_ids( $rate_ids );
			++$deleted_rates;
		}

		$cleaned_orders = 0;
		$page           = 1;
		do {
			$order_ids   = $this->repository->order_ids( $page, 100 );
			$order_count = count( $order_ids );
			foreach ( $order_ids as $order_id ) {
				$this->repository->delete_order_meta( $order_id, self::ORDER_META_KEYS );
				++$cleaned_orders;
			}
			++$page;
		} while ( 100 === $order_count );

		return array(
			'tax_rates' => $deleted_rates,
			'orders'    => $cleaned_orders,
			'options'   => $this->repository->delete_options( self::OPTION_NAMES ),
		);
	}
}
