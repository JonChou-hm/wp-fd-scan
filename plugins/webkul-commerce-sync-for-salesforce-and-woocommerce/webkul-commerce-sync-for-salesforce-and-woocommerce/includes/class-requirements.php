<?php
/**
 * Environment requirement checks.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector;

defined( 'ABSPATH' ) || exit;

/**
 * Checks PHP / WooCommerce versions before the plugin boots.
 */
class Requirements {

	/**
	 * Return problem codes (empty when everything is fine). Strings are built later, after `init`,
	 * so translations are not loaded too early.
	 *
	 * @return string[]
	 */
	public static function check() {
		$errors = array();
		if ( version_compare( PHP_VERSION, WKSFC_MIN_PHP, '<' ) ) {
			$errors[] = 'php';
		}
		if ( ! class_exists( 'WooCommerce' ) || ! defined( 'WC_VERSION' ) ) {
			$errors[] = 'wc_missing';
		} elseif ( version_compare( WC_VERSION, WKSFC_MIN_WC, '<' ) ) {
			$errors[] = 'wc_version';
		}
		return $errors;
	}

	/**
	 * Translate a problem code.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	private static function message( $code ) {
		switch ( $code ) {
			case 'php':
				/* translators: 1: required PHP version, 2: current PHP version. */
				return sprintf( __( 'Webkul Commerce Data Sync for Salesforce and WooCommerce requires PHP %1$s or newer. You are running %2$s.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), WKSFC_MIN_PHP, PHP_VERSION );
			case 'wc_missing':
				return __( 'Webkul Commerce Data Sync for Salesforce and WooCommerce requires WooCommerce to be installed and active.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' );
			case 'wc_version':
				/* translators: 1: required WooCommerce version, 2: current version. */
				return sprintf( __( 'Webkul Commerce Data Sync for Salesforce and WooCommerce requires WooCommerce %1$s or newer. You are running %2$s.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), WKSFC_MIN_WC, WC_VERSION );
		}
		return '';
	}

	/**
	 * Print the problems as an admin notice.
	 *
	 * @param string[] $errors Problem codes.
	 */
	public static function show_notice( array $errors ) {
		add_action(
			'admin_notices',
			static function () use ( $errors ) {
				if ( ! current_user_can( 'activate_plugins' ) ) {
					return;
				}
				echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Webkul Commerce Data Sync for Salesforce and WooCommerce is inactive.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . '</strong></p><ul>';
				foreach ( $errors as $code ) {
					echo '<li>' . esc_html( self::message( $code ) ) . '</li>';
				}
				echo '</ul></div>';
			}
		);
	}
}
