<?php
/**
 * Freemius licensing bootstrap.
 *
 * SETUP STEPS (do this once you have a Freemius account):
 * 1. Sign up at https://freemius.com and create a new product ("Quickout").
 * 2. Freemius gives you a "Quick Start" PHP snippet with your real
 *    plugin_id / public_key / secret_key — plus their SDK files.
 * 3. Download the SDK into includes/freemius/ (it ships as a folder named
 *    something like "freemius/start.php" — keep that path).
 * 4. Replace the placeholder ids below with the ones from your dashboard.
 * 5. Delete the fallback stub block at the bottom of this file — once the
 *    real SDK is present, quickout_fs() below takes over automatically,
 *    but the stub stays as a safety net until then so the plugin doesn't
 *    fatal-error while you're still building.
 *
 * Until real credentials are wired in, every "is this Pro?" check in the
 * plugin resolves to false (free plan) via the stub, so free-tier
 * development and testing works normally without a Freemius account.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( function_exists( 'quickout_fs' ) ) {
	return;
}

$quickout_fs_sdk = QUICKOUT_PATH . 'includes/freemius/start.php';

if ( file_exists( $quickout_fs_sdk ) ) {

	function quickout_fs() {
		global $quickout_fs;

		if ( ! isset( $quickout_fs ) ) {
			require_once QUICKOUT_PATH . 'includes/freemius/start.php';

			$quickout_fs = fs_dynamic_init(
				array(
					'id'             => 'REPLACE_WITH_YOUR_PLUGIN_ID',
					'slug'           => 'quickout',
					'type'           => 'plugin',
					'public_key'     => 'REPLACE_WITH_YOUR_PUBLIC_KEY',
					'is_premium'     => false, // The free/wordpress.org build stays "false" forever; the Pro zip Freemius generates for you flips this to true automatically.
					'premium_suffix' => 'Pro',
					'has_addons'     => false,
					'has_paid_plans' => true,
					'menu'           => array(
						'slug'    => 'edit.php?post_type=quickout_funnel',
						'account' => true,
						'support' => false,
					),
				)
			);
		}

		return $quickout_fs;
	}

	quickout_fs();
	do_action( 'quickout_fs_loaded' );

} else {

	/**
	 * Fallback stub — used until the real Freemius SDK is dropped in.
	 * Mimics just enough of the Freemius API surface for the rest of the
	 * plugin's is__premium_only() / can_use_premium_code() checks to work.
	 */
	class Quickout_Freemius_Stub {
		public function is__premium_only() {
			return false;
		}
		public function can_use_premium_code() {
			return false;
		}
		public function is_plan_or_trial( $plan, $exact = false ) {
			return false;
		}
		public function is_registered() {
			return false;
		}
	}

	function quickout_fs() {
		static $stub = null;
		if ( null === $stub ) {
			$stub = new Quickout_Freemius_Stub();
		}
		return $stub;
	}
}
