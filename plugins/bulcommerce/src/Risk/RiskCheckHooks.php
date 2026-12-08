<?php
/**
 * Where the cash-on-delivery risk check hangs, without reading it.
 *
 * RiskCheck talks to НепоСтоп about a telephone number: 18 KB of asking, caching the answer, putting
 * it on the order and reporting the outcome afterwards. All of it belongs to a checkout, an order
 * screen or a waybill, and none of it to a page somebody is reading.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Risk;

use BulCommerce\Support\DefersHooks;

final class RiskCheckHooks {

	use DefersHooks;

	public static function target(): string {
		return RiskCheck::class;
	}

	/** @return array<int,array{0:string,1:string,2?:int,3?:int}> hook, method, priority, arguments */
	public static function hooks(): array {
		return array(
			// After every other checkout validation, so no call is made while the buyer still has fields to fix.
			array( 'woocommerce_after_checkout_validation', 'classic_validation', 100, 2 ),
			array( 'woocommerce_checkout_create_order', 'attach', 20 ),
			array( 'woocommerce_checkout_order_processed', 'classic_processed', 20, 3 ),
			array( 'woocommerce_store_api_checkout_update_order_from_request', 'blocks', 20, 2 ),
			array( 'woocommerce_store_api_checkout_order_processed', 'announce', 20 ),
			array( 'bulcommerce_waybill_created', 'queue_report', 10, 2 ),
			array( RiskCheck::REPORT_HOOK, 'report' ),
			array( 'admin_init', 'register_setting' ),
			array( 'admin_post_bulcom_risk_recheck', 'recheck' ),
			array( 'add_meta_boxes', 'add_box' ),
		);
	}

	/** The one answer that needs nothing of the class behind it. */
	public static function register_own(): void {
		add_filter( 'option_page_capability_bulcom_risk_group', static fn() => 'manage_woocommerce' );
	}
}
