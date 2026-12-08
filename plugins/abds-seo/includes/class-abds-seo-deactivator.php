<?php
/**
 * Runs on plugin deactivation. Deliberately does not remove any data —
 * that only happens in uninstall.php, and only with user consent.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deactivation routine: unschedules pending background actions.
 */
class ABDS_SEO_Deactivator {

	/**
	 * Runs on plugin deactivation.
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'abds_seo_run_site_scan', array(), 'abds-seo' );
			as_unschedule_all_actions( 'abds_seo_scan_batch', array(), 'abds-seo' );
			as_unschedule_all_actions( 'abds_seo_cro_aggregate', array(), 'abds-seo' );
			as_unschedule_all_actions( 'abds_seo_cro_retention', array(), 'abds-seo' );
			as_unschedule_all_actions( 'abds_seo_ctr_rotate', array(), 'abds-seo' );
			as_unschedule_all_actions( 'abds_seo_license_check', array(), 'abds-seo' );
			as_unschedule_all_actions( 'abds_seo_cabinet_push', array(), 'abds-seo' );
			as_unschedule_all_actions( 'abds_seo_cabinet_push_retry', array(), 'abds-seo' );
		}

		flush_rewrite_rules();
	}
}
