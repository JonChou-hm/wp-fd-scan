<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nothing under pro/ loads unless the site has an active Quickout Pro
 * license — that's the actual enforcement point, not just a UI restriction.
 * See includes/class-quickout-limits.php for how is_pro() resolves.
 */
class Quickout_Pro_Loader {

	public static function init() {
		if ( ! Quickout_Limits::is_pro() ) {
			return;
		}

		require_once QUICKOUT_PATH . 'pro/class-quickout-order-bumps.php';
		require_once QUICKOUT_PATH . 'pro/class-quickout-multistep-checkout.php';
		require_once QUICKOUT_PATH . 'pro/class-quickout-instant-checkout.php';
		require_once QUICKOUT_PATH . 'pro/class-quickout-analytics.php';
		require_once QUICKOUT_PATH . 'pro/class-quickout-upsells.php';

		Quickout_Order_Bumps::init();
		Quickout_Multistep_Checkout::init();
		Quickout_Instant_Checkout::init();
		Quickout_Analytics::init();
		Quickout_Upsells::init();
	}
}
