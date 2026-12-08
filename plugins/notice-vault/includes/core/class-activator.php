<?php
/**
 * Activator Class
 *
 * Handles plugin activation tasks.
 *
 * @package Notice_Vault
 * @subpackage Core
 */

namespace Notice_Vault\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activator Class
 *
 * Runs on plugin activation.
 *
 * @since 1.0.0
 */
class Activator {

	/**
	 * Activate the plugin.
	 *
	 * On a network-wide activation WordPress fires this hook once for the whole
	 * network rather than per site, so the per-site setup is repeated for every
	 * blog. Without that, only the current site got its table, defaults, and cron.
	 *
	 * @since 1.0.0
	 * @param bool $network_wide True when the plugin was network-activated.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		// Check WordPress version.
		if ( version_compare( get_bloginfo( 'version' ), '6.4', '<' ) ) {
			wp_die(
				esc_html__( 'Notice Vault requires WordPress 6.4 or higher.', 'notice-vault' ),
				esc_html__( 'Plugin Activation Error', 'notice-vault' ),
				array( 'back_link' => true )
			);
		}

		// Check PHP version.
		if ( version_compare( PHP_VERSION, '7.2', '<' ) ) {
			wp_die(
				esc_html__( 'Notice Vault requires PHP 7.2 or higher.', 'notice-vault' ),
				esc_html__( 'Plugin Activation Error', 'notice-vault' ),
				array( 'back_link' => true )
			);
		}

		if ( $network_wide && is_multisite() ) {
			foreach ( self::network_blog_ids() as $blog_id ) {
				switch_to_blog( $blog_id );
				self::activate_single_site();
				restore_current_blog();
			}

			return;
		}

		self::activate_single_site();
	}

	/**
	 * Per-site activation work: table, defaults, and the cleanup cron.
	 *
	 * @since 1.0.5
	 * @return void
	 */
	private static function activate_single_site() {
		// Create the notices custom table. Schema definition lives in Upgrader so
		// both fresh activation and the on-admin-init migrator share one source.
		Upgrader::ensure_table();

		// Seed default settings (autoload=no — this plugin is admin-only).
		self::set_default_options();

		// Schedule the daily cleanup cron immediately so it runs even on installs
		// that activate the plugin without ever visiting wp-admin afterward.
		if ( ! wp_next_scheduled( 'notice_vault_cleanup_notices' ) ) {
			wp_schedule_event( time(), 'daily', 'notice_vault_cleanup_notices' );
		}
	}

	/**
	 * Blog IDs on the current network, bounded so a huge network can't stall.
	 *
	 * @since 1.0.5
	 * @return int[]
	 */
	public static function network_blog_ids() {
		if ( ! is_multisite() || ! function_exists( 'get_sites' ) ) {
			return array();
		}

		return array_map(
			'intval',
			get_sites(
				array(
					'fields'                 => 'ids',
					'number'                 => 0,
					'update_site_meta_cache' => false,
				)
			)
		);
	}

	/**
	 * Per-type rule defaults, without touching the stored option.
	 *
	 * Shared with Upgrader::seed_missing_type_rules() so a site that never ran
	 * activation still gets the same defaults a fresh install would.
	 *
	 * @since 1.0.6
	 * @return array<string,string>
	 */
	public static function default_type_rules() {
		// Error and System default to 'nothing' so critical alerts and WordPress
		// update/security nags stay on the dashboard; everything else goes to the popup.
		$severe = array( 'error', 'system' );
		$rules  = array();

		foreach ( array_keys( \Notice_Vault\Notices\Notice_Classifier::get_types() ) as $type ) {
			$rules[ 'notice_' . $type ] = in_array( $type, $severe, true ) ? 'nothing' : 'popup';
		}

		return $rules;
	}

	/**
	 * Set default plugin options.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function set_default_options() {
		$defaults = array(
			'popup_style'      => 'slide-right', // slide-right, modal, panel.
			'auto_expire_days' => 30,
			'version'          => NOTICE_VAULT_VERSION,
			// Mark schema migration as done so Upgrader doesn't re-run it on
			// the very next admin request.
			'migrations'       => array(
				'schema_v1'                => NOTICE_VAULT_VERSION,
				'notices_option_to_table'  => NOTICE_VAULT_VERSION,
				'settings_autoload_no'     => NOTICE_VAULT_VERSION,
				'schema_html_column'       => NOTICE_VAULT_VERSION,
				'remove_hide_rule'         => NOTICE_VAULT_VERSION,
				'error_warning_default'    => NOTICE_VAULT_VERSION,
				'rehash_normalized'        => NOTICE_VAULT_VERSION,
				'strip_captured_dismiss'   => NOTICE_VAULT_VERSION,
				'schema_mediumtext'        => NOTICE_VAULT_VERSION,
				'system_default_dashboard' => NOTICE_VAULT_VERSION,
				'unique_user_hash'         => NOTICE_VAULT_VERSION,
				'decode_stored_entities'   => NOTICE_VAULT_VERSION,
				'recontent_sanitized'      => NOTICE_VAULT_VERSION,
			),
		);

		// Defaults for each registered notice category. Uses the filtered list so
		// custom buckets registered via `notice_vault_notice_types` get sensible defaults too.
		// Error and System notices default to 'nothing' so critical alerts stay on the
		// dashboard and are never hidden in the popup unless the user opts in. System covers
		// WordPress core/plugin/theme update and security nags (`update-nag`, `update-message`,
		// `plugin-update-tr`, `theme-update-message`) — hiding those by default would suppress
		// security reminders from wp-admin. Warning (and every other category) defaults to
		// 'popup' — shown in the popup.
		$defaults = array_merge( $defaults, self::default_type_rules() );

		// Only set if not already exists. autoload=no so the option is not
		// loaded on front-end requests — this plugin is admin-only.
		if ( ! get_option( 'notice_vault_settings' ) ) {
			add_option( 'notice_vault_settings', $defaults, '', false );
		}
	}
}
