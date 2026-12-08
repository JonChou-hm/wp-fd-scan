<?php
/**
 * Which service address this plugin talks to. The plugin and its uninstaller both read it here.
 *
 * Release builds use the live service. A test build (build-zip.sh with a service address)
 * writes another address on the line below. AUDITRA_CRO_API_BASE in wp-config.php wins over both.
 *
 * @package Webnotics_CRO_Audit_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'AUDITRA_CRO_DEFAULT_API_BASE' ) ) {
	define( 'AUDITRA_CRO_DEFAULT_API_BASE', 'https://croaudit.webnotics.solutions' );
}
if ( ! defined( 'AUDITRA_CRO_API_BASE' ) ) {
	define( 'AUDITRA_CRO_API_BASE', AUDITRA_CRO_DEFAULT_API_BASE ); // build-zip.sh: service address.
}
