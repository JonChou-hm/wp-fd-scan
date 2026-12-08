<?php
/**
 * Deleting the plugin (uninstall.php): with Settings › Remove All Data on Deletion on, every row the
 * plugin wrote goes, on every site of a network.
 *
 * Smart Swatches Pro reads and writes the same storage (settings, attribute options, term swatches,
 * the 2.0 settings and onboarding). While Pro is installed all of that stays, so Pro keeps working;
 * only the free plugin's own bookkeeping goes.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Uninstaller.
 */
final class Uninstaller {

	/**
	 * Smart Swatches Pro's main file.
	 */
	const PRO = 'smart-swatches-pro/smart-swatches-pro.php';

	/**
	 * Hooks of scheduled work.
	 */
	const SCHEDULED = array( 'smart_swatches_run_job', 'smart_swatches_make_image_sizes' );

	/**
	 * Options only the free plugin writes.
	 */
	const OWN = array( 'smart_swatches_version', 'smart_swatches_db_version', 'smart_swatches_first_version', 'smart_swatches_activation_date', 'sp_swatch_review_notice', 'sp_swatches_review_notice_dismiss' );

	/**
	 * Run for the whole install.
	 */
	public static function run() {
		if ( ! is_multisite() ) {
			self::clean_site();
			return;
		}
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( $site_id );
			self::clean_site();
			restore_current_blog();
		}
	}

	/**
	 * Whether this site asked for its data to be removed (Settings › Remove All Data on Deletion).
	 *
	 * @return bool
	 */
	public static function enabled() {
		$settings = get_option( 'smart_swatches_pro_settings', array() );
		if ( is_array( $settings ) && array_key_exists( 'remove_data_on_delete', $settings ) ) {
			return ! empty( $settings['remove_data_on_delete'] );
		}
		// Not saved since 2.0: 1.0.13's own "Clean-up Data on Deletion" (top level of its settings) still
		// counts, as the settings screen shows it (Schema `remove_data_on_delete`).
		$legacy = get_option( 'smart_swatches_ssp_settings', array() );
		return is_array( $legacy ) && isset( $legacy['clean_data'] ) && \ShapedPlugin\SmartSwatches\Settings\Types::to_bool( $legacy['clean_data'] );
	}

	/**
	 * Whether Smart Swatches Pro is installed (it shares the storage).
	 *
	 * @return bool
	 */
	public static function pro_installed() {
		/**
		 * Filter whether Smart Swatches Pro's shared storage must stay (tests only).
		 *
		 * @since 2.0.0
		 *
		 * @param bool $installed Smart Swatches Pro is installed.
		 */
		return (bool) apply_filters( 'smart_swatches_uninstall_pro_installed', self::find_pro() );
	}

	/**
	 * Whether Smart Swatches Pro is on the site: loaded, in its own folder, or in a renamed one
	 * (e.g. uploaded as `smart-swatches-pro-2.0.0/`).
	 *
	 * @return bool
	 */
	private static function find_pro() {
		if ( defined( 'SMART_SWATCHES_PRO_VERSION' ) || file_exists( WP_PLUGIN_DIR . '/' . self::PRO ) ) {
			return true;
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( '/smart-swatches-pro.php' === substr( $file, -strlen( '/smart-swatches-pro.php' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Remove this site's data, if it asked for that.
	 *
	 * @return bool Whether anything was removed.
	 */
	public static function clean_site() {
		global $wpdb;
		if ( ! self::enabled() ) {
			return false;
		}
		foreach ( self::OWN as $name ) {
			delete_option( $name );
		}
		// The offer banners this plugin showed, as 1.0.13 (other ShapedPlugin plugins keep their own).
		delete_option( 'shapedplugin_offer_banner_dismissed_black_friday_2025' );
		delete_option( 'shapedplugin_offer_banner_dismissed_new_year_2026' );
		// The shared ShapedPlugin BFCM 2026 notice (src/Admin/shapedplugin-bfcm-notice.php), as 1.0.13.
		delete_option( 'shapedplugin_bfcm_2026_dismissed' );
		if ( self::pro_installed() ) {
			return true;
		}

		// Everything else is shared with Pro, which is not installed: remove it all.
		$patterns = array( 'smart\_swatches\_pro\_%', 'smart\_swatches\_job\_%', 'smart\_swatches\_smart\_swatches\_attr\_%', 'smart\_swatches\_attr\_%' );
		$names    = array( 'smart_swatches_migration_log', 'smart_swatches_onboarding', 'smart_swatches_upgrade_notice', 'smart_swatches_smart_swatches_attr', 'smart_swatches_image_size_queue', 'smart_swatches_ssp_settings', 'ssp_settings' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- uninstall: one pass over known keys.
		foreach ( $patterns as $pattern ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $pattern ) );
		}
		foreach ( $names as $name ) {
			delete_option( $name );
		}
		// Left by the Roll Back of 2.0 development builds.
		delete_transient( 'smart_swatches_rollback_releases' );
		delete_transient( 'ssw_custom_attributes' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", 'ssp\_attribute\_options\_%' ) );
		$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_key IN ( 'ssp_card_attr', 'ssp_card_attr_scope', 'ssp_card_attr_rule_index' )" );
		$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ( 'ssp_settings', '_ssp_card_attr_from_rule' )" );
		// phpcs:enable

		foreach ( self::SCHEDULED as $hook ) {
			wp_clear_scheduled_hook( $hook );
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( $hook );
			}
		}
		wp_cache_flush();
		return true;
	}
}
