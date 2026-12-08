<?php
/**
 * Engine + storage bootstrap.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpext_dealpulse_engine_dir = trailingslashit( __DIR__ );

require_once $wpext_dealpulse_engine_dir . '../storage/class-db-installer.php';
require_once $wpext_dealpulse_engine_dir . '../storage/class-deal-table.php';
require_once $wpext_dealpulse_engine_dir . '../storage/class-counter-table.php';
require_once $wpext_dealpulse_engine_dir . '../storage/class-plugin-settings-table.php';
require_once $wpext_dealpulse_engine_dir . '../storage/class-migrator.php';
require_once $wpext_dealpulse_engine_dir . '../storage/class-deal-translation-table.php';
require_once $wpext_dealpulse_engine_dir . '../i18n/class-locale-registry.php';
require_once $wpext_dealpulse_engine_dir . '../i18n/class-locale-compat.php';
require_once $wpext_dealpulse_engine_dir . '../i18n/class-deal-translation-service.php';
require_once $wpext_dealpulse_engine_dir . '../i18n/class-language-compat.php';
require_once $wpext_dealpulse_engine_dir . '../deals/rules/class-rule-helpers.php';
require_once $wpext_dealpulse_engine_dir . 'class-rule-engine.php';
require_once $wpext_dealpulse_engine_dir . 'class-schedule-resolver.php';
	require_once $wpext_dealpulse_engine_dir . 'class-deal-engine.php';
	require_once $wpext_dealpulse_engine_dir . 'class-deal-lifecycle.php';
	require_once $wpext_dealpulse_engine_dir . 'class-theme-helper.php';
	require_once $wpext_dealpulse_engine_dir . '../class-wpext-dealpulse-device-detect.php';

/**
 * Boot engine on plugins_loaded after deals registries exist.
 *
 * @return void
 */
function wpext_dealpulse_engine_init() {
	$base = trailingslashit( __DIR__ );

	WPEXT_Dealpulse_DB_Installer::maybe_upgrade();
	WPEXT_Dealpulse_Migrator::maybe_migrate();
	WPEXT_Dealpulse_Migrator::maybe_repair_schedule_index();
	WPEXT_Dealpulse_Locale_Compat::init();
	WPEXT_Dealpulse_Deal_Translation_Service::maybe_seed_existing_deals();
	WPEXT_Dealpulse_Deal_Engine::init();
	WPEXT_Dealpulse_Deal_Lifecycle::init();

	if ( defined( 'WPEXT_Dealpulse_Pro_DEMO_LANGUAGES' ) && WPEXT_Dealpulse_Pro_DEMO_LANGUAGES ) {
		add_filter(
			'wpext_dealpulse_detected_languages',
			static function ( $detected ) {
				if ( count( $detected ) > 1 ) {
					return $detected;
				}
				$default = WPEXT_Dealpulse_Locale_Registry::get_default_locale();
				$demo    = array( 'en', 'de', 'fr', 'ur' );
				$map     = array();

				foreach ( $demo as $code ) {
					if ( $code === $default ) {
						continue;
					}
					$map[ $code ] = WPEXT_Dealpulse_Locale_Registry::get_native_language_label( $code );
				}

				return array_merge(
					array( $default => WPEXT_Dealpulse_Locale_Registry::get_native_language_label( $default ) ),
					$map
				);
			}
		);
	}
	WPEXT_Dealpulse_Theme_Helper::init();
	WPEXT_Dealpulse_Device_Detect::init();

	if ( class_exists( 'WooCommerce' ) ) {
		require_once $base . '../woocommerce/class-wc-bootstrap.php';
		WPEXT_Dealpulse_WC_Bootstrap::init();
	}

	require_once $base . '../components/class-component-registry.php';
	WPEXT_Dealpulse_Component_Registry::init();

	require_once $base . '../addons/class-addon-loader.php';
	WPEXT_Dealpulse_Addon_Loader::init();
}

add_action( 'wpext_dealpulse_loaded', 'wpext_dealpulse_engine_init', 5 );
