<?php
/**
 * Where Guard hangs, without reading it.
 *
 * Guard is 26 KB: the refusal at the checkout, the calls to the shared risk network, the pop-up and
 * the reporting. Whether any of it hooks at all depends on one switch, which is why the switch is
 * GuardOptions' - read here, on every request, without reading Guard itself.
 *
 * A shop with Guard off keeps three hooks and the retirement of the daily scan, exactly as before.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Guard;

use BulCommerce\Support\DefersHooks;

final class GuardHooks {

	use DefersHooks;

	public static function target(): string {
		return Guard::class;
	}

	/**
	 * popup_assets() and gateway_refresh_assets() leave at once off a checkout, and
	 * wp_enqueue_scripts fires on every page of the shop.
	 *
	 * @return array<int,string>
	 */
	public static function only_on_checkout(): array {
		return array( 'popup_assets', 'gateway_refresh_assets' );
	}

	/** @return array<int,array{0:string,1:string,2?:int,3?:int}> hook, method, priority, arguments */
	public static function hooks(): array {
		$hooks = array(
			array( 'admin_init', 'register_setting' ),
			array( 'wp_ajax_bulcom_guard_verify', 'ajax_verify' ),
		);
		if ( ! GuardOptions::enabled() ) {
			return $hooks; // nothing else hooks while Guard is off - no checkout weight, and no fatal
		}
		// The check runs after every other checkout validation, so it is never made while the buyer
		// still has fields to fix.
		$hooks[] = array( 'woocommerce_after_checkout_validation', 'classic_validation', 100, 2 );
		$hooks[] = array( 'woocommerce_checkout_create_order', 'attach', 20 );
		$hooks[] = array( 'woocommerce_checkout_order_processed', 'classic_processed', 20, 3 );
		$hooks[] = array( 'woocommerce_store_api_checkout_update_order_from_request', 'blocks', 20, 2 );
		$hooks[] = array( 'woocommerce_store_api_checkout_order_processed', 'announce', 20 );
		$hooks[] = array( 'wp_enqueue_scripts', 'popup_assets' );
		if ( 'yes' === GuardOptions::settings()['remove_cod'] ) {
			// Take the cash-on-delivery option away for a risky customer, rather than only erroring at
			// "Place order".
			$hooks[] = array( 'woocommerce_available_payment_gateways', 'filter_gateways', 20 );
			// Refresh the payment options when the phone changes, so cash on delivery comes back for a
			// safe number.
			$hooks[] = array( 'wp_enqueue_scripts', 'gateway_refresh_assets' );
		}
		return $hooks;
	}

	/** What needs nothing of Guard itself, and what comes with it when it is on. */
	public static function register_own(): void {
		add_filter( 'option_page_capability_bulcom_guard_group', static fn() => 'manage_woocommerce' );
		if ( ! GuardOptions::enabled() ) {
			// The daily reporting scan is scheduled by GuardReporter below, which is never reached while
			// Guard is off - so a shop that tried Guard and switched it off again would keep the event
			// for good, fired every day against a hook with no listener and re-armed each time. Retire
			// it here instead, the way AccountantDigest does with its own.
			add_action(
				'init',
				static function (): void {
					if ( wp_next_scheduled( GuardReporter::SCAN_HOOK ) ) {
						wp_unschedule_hook( GuardReporter::SCAN_HOOK );
					}
				}
			);
			return;
		}
		( new GuardReporter() )->register();
		( new GuardOrder() )->register();
	}
}
