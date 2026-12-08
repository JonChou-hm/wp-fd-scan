<?php
/**
 * Small helpers shared by the plugin.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capability needed to manage the plugin (filterable).
 *
 * @return string
 */
function dotes_fiscal_capability() {
	/**
	 * Filters the capability that manages Dotes Fiscal.
	 *
	 * @param string $capability Default "manage_woocommerce".
	 */
	return (string) apply_filters( 'dotes_fiscal_capability', 'manage_woocommerce' );
}

/**
 * Keeps only the digits of a value.
 *
 * @param mixed $value Value.
 * @return string
 */
function dotes_fiscal_digits( $value ) {
	return (string) preg_replace( '/\D/', '', (string) $value );
}

/**
 * Whether a CNPJ (digits or formatted) has valid check digits.
 *
 * @param string $cnpj CNPJ.
 * @return bool
 */
function dotes_fiscal_is_valid_cnpj( $cnpj ) {
	$cnpj = dotes_fiscal_digits( $cnpj );
	if ( 14 !== strlen( $cnpj ) || preg_match( '/^(\d)\1{13}$/', $cnpj ) ) {
		return false;
	}
	foreach ( array( 12, 13 ) as $length ) {
		$sum    = 0;
		$weight = $length - 7;
		for ( $i = 0; $i < $length; $i++ ) {
			$sum   += (int) $cnpj[ $i ] * $weight;
			$weight = 2 === $weight ? 9 : $weight - 1;
		}
		$digit = $sum % 11 < 2 ? 0 : 11 - $sum % 11;
		if ( (int) $cnpj[ $length ] !== $digit ) {
			return false;
		}
	}
	return true;
}

/**
 * Formats a CNPJ as 00.000.000/0000-00 (other values are returned as given).
 *
 * @param string $cnpj CNPJ.
 * @return string
 */
function dotes_fiscal_format_cnpj( $cnpj ) {
	$digits = dotes_fiscal_digits( $cnpj );
	if ( 14 !== strlen( $digits ) ) {
		return (string) $cnpj;
	}
	return substr( $digits, 0, 2 ) . '.' . substr( $digits, 2, 3 ) . '.' . substr( $digits, 5, 3 ) . '/' . substr( $digits, 8, 4 ) . '-' . substr( $digits, 12, 2 );
}

/**
 * URL of the plugin page, optionally on a tab.
 *
 * @param string $tab Tab slug.
 * @return string
 */
function dotes_fiscal_page_url( $tab = '' ) {
	$url = admin_url( 'admin.php?page=dotes-fiscal' );
	return '' !== $tab ? $url . '#tab-' . sanitize_key( $tab ) : $url;
}

/**
 * URL of the Dotes NF-e page (filterable).
 *
 * @return string
 */
function dotes_fiscal_nfe_url() {
	/**
	 * Filters the URL of the Dotes NF-e page.
	 *
	 * @param string $url URL.
	 */
	return (string) apply_filters( 'dotes_fiscal_nfe_url', 'https://dotes.com.br/plugins/dotes-fiscal-nfe/#pro' );
}

/**
 * Enqueues the stylesheet of the product screens (list column and Fiscal tab).
 */
function dotes_fiscal_enqueue_products_style() {
	wp_enqueue_style( 'dotes-fiscal-admin-products', DOTES_FISCAL_PLUGIN_URL . 'assets/css/admin-products.css', array(), DOTES_FISCAL_VERSION );
}
