<?php
/**
 * Where the fiscal device's work hangs, without reading it.
 *
 * FiscalModule is 30 KB: talking to the device, the receipt, the reversal, what is kept when an order
 * is deleted. It answers order statuses, a queued print and the admin screens - never a page of the
 * shop, which read all of it anyway.
 *
 * Which statuses it answers depends on the shop's own fiscal settings, and those are read from
 * FiscalSettings, which is small and was always going to be read.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Fiscal;

use BulCommerce\Support\DefersHooks;

final class FiscalModuleHooks {

	use DefersHooks;

	public static function target(): string {
		return FiscalModule::class;
	}

	/** @return array<int,array{0:string,1:string,2?:int,3?:int}> hook, method, priority, arguments */
	public static function hooks(): array {
		$hooks = array(
			array( 'admin_init', 'register_setting' ),
			array( 'rest_api_init', 'routes' ),
			array( 'bulcommerce_order_panel_documents', 'render_panel' ),
			array( 'admin_enqueue_scripts', 'assets' ),
			array( 'bulcom_fiscal_auto_print', 'auto_print', 10, 2 ),
			// An order's fiscal receipts live on the order: deleting it would erase them.
			array( 'woocommerce_before_delete_order', 'keep_on_delete', 10, 2 ),
			array( 'before_delete_post', 'keep_on_delete', 10, 2 ),
			// The two corrections of a sale are separate: the invoice gets a credit note, the fiscal
			// receipt a reversal.
			array( 'woocommerce_order_refunded', 'refund_needs_reversal', 20, 2 ),
			array( 'woocommerce_order_status_cancelled', 'refund_needs_reversal', 20 ),
			// Whether a sale needs a fiscal receipt follows the payment method, not the buyer.
			array( 'woocommerce_order_status_processing', 'payment_needs_receipt', 30 ),
			array( 'woocommerce_order_status_completed', 'payment_needs_receipt', 30 ),
		);
		$settings = FiscalSettings::all();
		if ( 'yes' === $settings['enabled'] && 'server' === $settings['mode'] && 'manual' !== $settings['auto_status'] ) {
			$hooks[] = array( 'woocommerce_order_status_' . $settings['auto_status'], 'queue_auto_print', 20, 2 );
			if ( 'completed' !== $settings['auto_status'] ) {
				// Cash on delivery is paid when the parcel is delivered: its receipt waits for that.
				$hooks[] = array( 'woocommerce_order_status_completed', 'queue_auto_print', 20, 2 );
			}
		}
		return $hooks;
	}

	/** The one answer that needs nothing of the class behind it. */
	public static function register_own(): void {
		add_filter( 'option_page_capability_bulcom_fiscal_group', static fn() => 'manage_woocommerce' );
	}
}
