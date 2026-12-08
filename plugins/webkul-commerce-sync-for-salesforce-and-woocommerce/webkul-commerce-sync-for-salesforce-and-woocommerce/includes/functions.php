<?php
/**
 * Public helper functions. These are part of the stable extension API.
 *
 * @package Webkul\SalesforceConnector
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'wksfc' ) ) {
	/**
	 * Main plugin instance (service container).
	 *
	 * @return \Webkul\SalesforceConnector\Plugin
	 */
	function wksfc() {
		return \Webkul\SalesforceConnector\Plugin::instance();
	}
}

if ( ! function_exists( 'wksfc_feature_enabled' ) ) {
	/**
	 * Whether a feature is registered (by this plugin or by an active add-on).
	 *
	 * @param string $feature_id Feature id.
	 * @return bool
	 */
	function wksfc_feature_enabled( $feature_id ) {
		return wksfc()->features()->is_enabled( $feature_id );
	}
}

if ( ! function_exists( 'wksfc_is_pro_active' ) ) {
	/**
	 * Whether the Pro extension is registered and compatible.
	 *
	 * @return bool
	 */
	function wksfc_is_pro_active() {
		return wksfc()->extensions()->is_registered( 'pro' );
	}
}
