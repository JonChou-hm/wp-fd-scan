<?php
/**
 * Avra — Freemius (licences, checkout and updates for Avra Pro).
 *
 * Fill in the two values below from the Freemius dashboard (Product → SDK
 * Integration). Until they are filled in, Freemius stays off and the plugin
 * works exactly as before: the Pro features run whenever the Pro files are
 * present. Once they are filled in, the Pro features need an active licence.
 *
 * @package Avra
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// From the Freemius dashboard: Product ID (numbers) and Public Key (pk_…).
if ( ! defined( 'AVRA_FS_ID' ) ) {
	define( 'AVRA_FS_ID', '46490' );
}
if ( ! defined( 'AVRA_FS_PUBLIC_KEY' ) ) {
	define( 'AVRA_FS_PUBLIC_KEY', 'pk_c702901d90266a05fd01ffe972099' );
}

/**
 * Where people can buy Pro when Freemius is not set up yet.
 */
define( 'AVRA_SITE_URL', 'https://avra-plugin.com' );

/**
 * Whether Freemius has been set up (both values filled in).
 *
 * @return bool
 */
function avra_fs_configured() {
	return '' !== AVRA_FS_ID && '' !== AVRA_FS_PUBLIC_KEY && file_exists( GFB_ASSISTANT_DIR . 'vendor/freemius/start.php' );
}

/**
 * Whether these are the Pro files (the free version has no Pro folder).
 *
 * @return bool
 */
function avra_has_pro_files() {
	return file_exists( GFB_ASSISTANT_DIR . 'includes/pro__premium_only/pro.php' );
}

if ( avra_fs_configured() && ! function_exists( 'avra_fs' ) ) {
	/**
	 * The Freemius instance.
	 *
	 * @return Freemius
	 */
	function avra_fs() {
		global $avra_fs;
		if ( ! isset( $avra_fs ) ) {
			require_once GFB_ASSISTANT_DIR . 'vendor/freemius/start.php';
			$avra_fs = fs_dynamic_init(
				array(
					'id'                  => AVRA_FS_ID,
					'slug'                => 'avra-ai',
					'premium_slug'        => 'avra-pro',
					'type'                => 'plugin',
					'public_key'          => AVRA_FS_PUBLIC_KEY,
					'is_premium'          => avra_has_pro_files(),
					'premium_suffix'      => 'Pro',
					'has_premium_version' => true,
					'has_addons'          => false,
					'has_paid_plans'      => true,
					'is_org_compliant'    => true,
					'menu'                => array(
						'slug'    => 'avra',
						'support' => false,
					),
				)
			);
		}
		return $avra_fs;
	}
	avra_fs();
	// The Avra icon on the Freemius screens (licence, opt-in, pricing).
	avra_fs()->add_filter(
		'plugin_icon',
		function () {
			return GFB_ASSISTANT_DIR . 'assets/img/avra-icon.png';
		}
	);
	do_action( 'avra_fs_loaded' );
}

/**
 * Whether the Pro features may run: the Pro files are here and, once
 * Freemius is set up, there is an active licence (or trial).
 *
 * @return bool
 */
function avra_pro_allowed() {
	if ( ! avra_has_pro_files() ) {
		return false;
	}
	if ( ! function_exists( 'avra_fs' ) ) {
		return true;
	}
	return avra_fs()->can_use_premium_code();
}

/**
 * Link to buy Pro: the Freemius checkout when set up, otherwise the website.
 *
 * @return string
 */
function avra_upgrade_url() {
	return function_exists( 'avra_fs' ) ? avra_fs()->get_upgrade_url() : AVRA_SITE_URL;
}
