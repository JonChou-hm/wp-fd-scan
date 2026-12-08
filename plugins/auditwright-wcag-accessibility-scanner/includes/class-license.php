<?php
/**
 * Free vs Pro boundary.
 *
 * Deliberately a thin abstraction rather than Freemius calls scattered through
 * the codebase. Every paid feature asks this one question, so when Freemius is
 * wired in there is exactly one place to change, and the plugin stays testable
 * without a licensing service running.
 *
 * @package Auditwright
 */

namespace Auditwright;

defined( 'ABSPATH' ) || exit;

/**
 * Answers whether paid features are unlocked.
 */
class License {

	/**
	 * Is a Pro licence active?
	 *
	 * Currently always false. Once Freemius is connected this becomes
	 * `auditwright_fs()->can_use_premium_code__premium_only()`.
	 *
	 * The filter exists so the paid paths can be exercised in development and
	 * in tests without a licence server. It is intentionally not a supported
	 * way to unlock the plugin: anyone able to add a filter to a site can also
	 * edit the plugin's source, so there is nothing to protect here that is not
	 * already open. Guarding it harder would only punish honest developers.
	 *
	 * @return bool
	 */
	public static function is_pro() {
		return (bool) apply_filters( 'auditwright_is_pro', false );
	}

	/**
	 * Features reserved for Pro, with the copy shown when they are locked.
	 *
	 * Kept in one list so the upgrade messaging cannot drift out of sync with
	 * what is actually gated.
	 *
	 * @return array<string,string>
	 */
	public static function pro_features() {
		return array(
			'report'     => __( 'Client-ready audit report', 'auditwright-wcag-accessibility-scanner' ),
			'schedule'   => __( 'Automatic scheduled scans', 'auditwright-wcag-accessibility-scanner' ),
			'post_types' => __( 'WooCommerce products and custom post types', 'auditwright-wcag-accessibility-scanner' ),
			'history'    => __( 'Issue history and progress over time', 'auditwright-wcag-accessibility-scanner' ),
			'multisite'  => __( 'Manage multiple sites from one dashboard', 'auditwright-wcag-accessibility-scanner' ),
		);
	}

	/**
	 * Where the upgrade button points.
	 *
	 * Replaced with the Freemius checkout URL at launch.
	 *
	 * @return string
	 */
	public static function upgrade_url() {
		return (string) apply_filters( 'auditwright_upgrade_url', '' );
	}
}
