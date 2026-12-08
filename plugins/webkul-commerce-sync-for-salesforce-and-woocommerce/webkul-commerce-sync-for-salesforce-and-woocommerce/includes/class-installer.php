<?php
/**
 * Installation, upgrades and deactivation.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector;

use Webkul\SalesforceConnector\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Creates database tables and capabilities.
 */
class Installer {

	const DB_VERSION         = '1.0.0';
	const DB_VERSION_OPTION  = 'wksfc_db_version';
	const REDIRECT_TRANSIENT = 'wksfc_activation_redirect';

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( $site_id );
				self::install();
				restore_current_blog();
			}
			return;
		}
		self::install();
		if ( ! get_option( 'wksfc_wizard_state' ) ) {
			set_transient( self::REDIRECT_TRANSIENT, 1, 60 );
		}
	}

	/**
	 * Deactivation: stop scheduled work, keep data.
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'wksfc' );
		}
	}

	/**
	 * Run install when the stored schema version is older than the code.
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Create / update tables, capabilities and default options.
	 */
	public static function install() {
		self::create_tables();
		Capabilities::add();
		add_option( 'wksfc_settings', array(), '', false );
		add_option( 'wksfc_installed_at', time(), '', false );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );

		/**
		 * Fires after the schema was installed or upgraded.
		 *
		 * @since 1.0.0
		 */
		do_action( 'wksfc_installed' );
	}

	/**
	 * Table names.
	 *
	 * @return array<string,string>
	 */
	public static function tables() {
		global $wpdb;
		return array(
			'accounts'   => $wpdb->prefix . 'wksfc_accounts',
			'feeds'      => $wpdb->prefix . 'wksfc_feeds',
			'object_map' => $wpdb->prefix . 'wksfc_object_map',
			'logs'       => $wpdb->prefix . 'wksfc_logs',
		);
	}

	/**
	 * DbDelta schema.
	 */
	private static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collate = $wpdb->get_charset_collate();
		$t       = self::tables();

		dbDelta(
			"CREATE TABLE {$t['accounts']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(190) NOT NULL DEFAULT '',
				environment varchar(20) NOT NULL DEFAULT 'production',
				auth_type varchar(30) NOT NULL DEFAULT 'oauth',
				login_domain varchar(190) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'draft',
				credentials longtext NULL,
				settings longtext NULL,
				cache longtext NULL,
				last_error text NULL,
				connected_at datetime NULL DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY status (status)
			) $collate;

			CREATE TABLE {$t['feeds']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				account_id bigint(20) unsigned NOT NULL DEFAULT 0,
				name varchar(190) NOT NULL DEFAULT '',
				sf_object varchar(100) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'inactive',
				entity varchar(30) NOT NULL DEFAULT 'order',
				events longtext NULL,
				mapping longtext NULL,
				filters longtext NULL,
				options longtext NULL,
				priority int(11) NOT NULL DEFAULT 10,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY account_status (account_id,status)
			) $collate;

			CREATE TABLE {$t['object_map']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				account_id bigint(20) unsigned NOT NULL DEFAULT 0,
				feed_id bigint(20) unsigned NOT NULL DEFAULT 0,
				wc_type varchar(30) NOT NULL DEFAULT '',
				wc_id bigint(20) unsigned NOT NULL DEFAULT 0,
				sf_object varchar(100) NOT NULL DEFAULT '',
				sf_id varchar(18) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'synced',
				last_error text NULL,
				synced_at datetime NULL DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY link (account_id,feed_id,wc_type,wc_id),
				KEY wc (wc_type,wc_id),
				KEY sf_id (sf_id)
			) $collate;

			CREATE TABLE {$t['logs']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				account_id bigint(20) unsigned NOT NULL DEFAULT 0,
				feed_id bigint(20) unsigned NOT NULL DEFAULT 0,
				wc_type varchar(30) NOT NULL DEFAULT '',
				wc_id bigint(20) unsigned NOT NULL DEFAULT 0,
				sf_object varchar(100) NOT NULL DEFAULT '',
				sf_id varchar(18) NOT NULL DEFAULT '',
				action varchar(20) NOT NULL DEFAULT '',
				event varchar(60) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'success',
				message text NULL,
				request longtext NULL,
				response longtext NULL,
				extra longtext NULL,
				duration_ms int(10) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY wc (wc_type,wc_id),
				KEY status_created (status,created_at),
				KEY created_at (created_at),
				KEY account_feed (account_id,feed_id)
			) $collate;"
		);
	}
}
