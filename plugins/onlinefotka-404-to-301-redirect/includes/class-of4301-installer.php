<?php
defined( 'ABSPATH' ) || exit;

class OF4301_Installer {

	const DB_VERSION = '1.2';

	public static function install(): void {
		if ( ! class_exists( 'OF4301_Dead_Check' ) ) {
			require_once __DIR__ . '/class-of4301-dead-check.php';
		}
		self::create_tables();
		self::maybe_upgrade();
		self::set_defaults();
		self::schedule_cron();
		update_option( 'of4301_db_version', self::DB_VERSION );
	}

	public static function uninstall(): void {
		if ( ! get_option( 'of4301_delete_on_uninstall' ) ) {
			return;
		}
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}of4301_logs" );      // phpcs:ignore
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}of4301_redirects" ); // phpcs:ignore
		$options = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'of4301_%'" ); // phpcs:ignore
		foreach ( $options as $opt ) {
			delete_option( $opt );
		}
		delete_transient( 'of4301_url_index' );
		delete_transient( 'of4301_gsc_token' );
	}

	private static function create_tables(): void {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();

		$logs_sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}of4301_logs (
			id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			url         VARCHAR(2000)       NOT NULL DEFAULT '',
			referrer    VARCHAR(2000)       NOT NULL DEFAULT '',
			user_agent  VARCHAR(500)        NOT NULL DEFAULT '',
			ip          VARCHAR(45)         NOT NULL DEFAULT '',
			suggestion  VARCHAR(2000)       NOT NULL DEFAULT '',
			created_at  DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
			hit_count   BIGINT(20) UNSIGNED NOT NULL DEFAULT 1,
			PRIMARY KEY (id),
			KEY url_idx (url(191)),
			KEY created_idx (created_at)
		) $charset;";

		$redirects_sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}of4301_redirects (
			id               BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			source           VARCHAR(2000)       NOT NULL DEFAULT '',
			destination      VARCHAR(2000)       NOT NULL DEFAULT '',
			match_type       VARCHAR(20)         NOT NULL DEFAULT 'exact',
			http_code        SMALLINT(4)         NOT NULL DEFAULT 301,
			sort_order       INT(11)             NOT NULL DEFAULT 0,
			enabled          TINYINT(1)          NOT NULL DEFAULT 1,
			hit_count        BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			created_at       DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
			dest_status      VARCHAR(10)                  DEFAULT NULL,
			dest_http_code   SMALLINT(4)                  DEFAULT NULL,
			dest_checked_at  DATETIME                     DEFAULT NULL,
			PRIMARY KEY (id),
			KEY source_idx (source(191)),
			KEY enabled_idx (enabled)
		) $charset;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $logs_sql );
		dbDelta( $redirects_sql );
	}

	// Add new columns to existing installs via ALTER TABLE.
	private static function maybe_upgrade(): void {
		global $wpdb;
		$current = get_option( 'of4301_db_version', '0' );
		if ( version_compare( $current, '1.1', '<' ) ) {
			$cols = $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}of4301_logs" ); // phpcs:ignore
			if ( ! in_array( 'suggestion', $cols, true ) ) {
				$wpdb->query( "ALTER TABLE {$wpdb->prefix}of4301_logs ADD COLUMN suggestion VARCHAR(2000) NOT NULL DEFAULT '' AFTER ip" ); // phpcs:ignore
			}
			$rcols = $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}of4301_redirects" ); // phpcs:ignore
			if ( ! in_array( 'hit_count', $rcols, true ) ) {
				$wpdb->query( "ALTER TABLE {$wpdb->prefix}of4301_redirects ADD COLUMN hit_count BIGINT(20) UNSIGNED NOT NULL DEFAULT 0 AFTER enabled" ); // phpcs:ignore
			}
		}
		if ( version_compare( $current, '1.2', '<' ) ) {
			$rcols = $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}of4301_redirects" ); // phpcs:ignore
			if ( ! in_array( 'dest_status', $rcols, true ) ) {
				$wpdb->query( "ALTER TABLE {$wpdb->prefix}of4301_redirects ADD COLUMN dest_status VARCHAR(10) DEFAULT NULL" ); // phpcs:ignore
			}
			if ( ! in_array( 'dest_http_code', $rcols, true ) ) {
				$wpdb->query( "ALTER TABLE {$wpdb->prefix}of4301_redirects ADD COLUMN dest_http_code SMALLINT(4) DEFAULT NULL" ); // phpcs:ignore
			}
			if ( ! in_array( 'dest_checked_at', $rcols, true ) ) {
				$wpdb->query( "ALTER TABLE {$wpdb->prefix}of4301_redirects ADD COLUMN dest_checked_at DATETIME DEFAULT NULL" ); // phpcs:ignore
			}
			// Schedule dead-check cron for existing installs upgrading to 1.2.
			OF4301_Dead_Check::schedule();
		}
	}

	private static function set_defaults(): void {
		$defaults = [
			'of4301_redirect_enabled'    => '1',
			'of4301_redirect_type'       => '301',
			'of4301_redirect_target'     => '',
			'of4301_log_enabled'         => '1',
			'of4301_log_retention_days'  => '90',
			'of4301_log_skip_bots'       => '1',
			'of4301_email_enabled'       => '0',
			'of4301_email_address'       => get_option( 'admin_email' ),
			'of4301_email_threshold'     => '10',
			'of4301_email_cooldown'      => '60',
			'of4301_email_digest'        => 'none',
			'of4301_wc_auto_redirect'    => '1',
			'of4301_wc_skip_ajax'        => '1',
			'of4301_wc_skip_rest'        => '1',
			'of4301_wc_variant_redirect' => '1',
			'of4301_exclude_paths'       => '',
			'of4301_ignore_query'        => '1',
			'of4301_ip_blacklist'        => '',
			'of4301_delete_on_uninstall' => '0',
			'of4301_gsc_client_id'       => '',
			'of4301_gsc_client_secret'   => '',
			'of4301_gsc_site_url'        => '',
		];
		foreach ( $defaults as $key => $val ) {
			if ( false === get_option( $key ) ) {
				add_option( $key, $val, '', 'no' );
			}
		}
	}

	private static function schedule_cron(): void {
		// Unschedule first to avoid duplicates on deactivate→reactivate.
		$ts = wp_next_scheduled( 'of4301_auto_clean_logs' );
		if ( $ts ) {
			wp_unschedule_event( $ts, 'of4301_auto_clean_logs' );
		}
		wp_schedule_event( time(), 'daily', 'of4301_auto_clean_logs' );
		OF4301_Dead_Check::unschedule();
		OF4301_Dead_Check::schedule();
	}
}
