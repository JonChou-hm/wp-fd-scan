<?php
namespace BasisRedirects\Model;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Migration {

	public static function activate( $network_wide = false ): void {
		if ( \is_multisite() && $network_wide ) {
			$sites = \get_sites( array( 'fields' => 'ids' ) );
			foreach ( $sites as $blog_id ) {
				\switch_to_blog( $blog_id );
				self::create_tables();
				\restore_current_blog();
			}
		} else {
			self::create_tables();
		}
	}

	public static function create_tables(): void {
		global $wpdb;
		require_once \ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset_collate = $wpdb->get_charset_collate();

		$redirects = $wpdb->prefix . 'basis_redirects';
		$logs      = $wpdb->prefix . 'basis_redirect_logs';
		$scans     = $wpdb->prefix . 'basis_link_scans';
		$queue     = $wpdb->prefix . 'basis_link_scan_queue';
		$broken    = $wpdb->prefix . 'basis_broken_links';

		$sql = "CREATE TABLE {$redirects} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source VARCHAR(255) NOT NULL,
            target TEXT NOT NULL,
            match_type VARCHAR(20) NOT NULL DEFAULT 'exact',
            regex_pattern TEXT NULL,
            status_code SMALLINT NOT NULL DEFAULT 301,
            priority INT NOT NULL DEFAULT 10,
            notes TEXT NULL,
            enabled TINYINT NOT NULL DEFAULT 1,
            start_at DATETIME NULL,
            end_at DATETIME NULL,
            recurrence_days VARCHAR(50) NULL,
            recurrence_start TIME NULL,
            recurrence_end TIME NULL,
            cond_device VARCHAR(10) NULL,
            cond_ua_regex TEXT NULL,
            cond_countries VARCHAR(255) NULL,
            hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
            last_hit DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY source (source),
            KEY enabled (enabled),
            KEY priority (priority),
            KEY start_at (start_at),
            KEY end_at (end_at),
            KEY match_enabled (match_type, enabled),
            KEY cond_device (cond_device)
        ) {$charset_collate};";

		\dbDelta( $sql );

		$sql2 = "CREATE TABLE {$logs} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            redirect_id BIGINT UNSIGNED NULL,
            source_url TEXT NOT NULL,
            dest_url TEXT NOT NULL,
            status_code SMALLINT NOT NULL,
            referrer TEXT NULL,
            user_agent TEXT NULL,
            ua_browser VARCHAR(50) NULL,
            ua_os VARCHAR(50) NULL,
            ua_device VARCHAR(20) NULL,
            country VARCHAR(2) NULL,
            region VARCHAR(100) NULL,
            city VARCHAR(100) NULL,
            conversion TINYINT NOT NULL DEFAULT 0,
            ip VARBINARY(16) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY redirect_id (redirect_id),
            KEY created_at (created_at),
            KEY status_code (status_code)
        ) {$charset_collate};";

		\dbDelta( $sql2 );

		// Link Scans table
		$sql3 = "CREATE TABLE {$scans} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            status VARCHAR(20) NOT NULL DEFAULT 'running',
            scope_host VARCHAR(191) NULL,
            scope_paths LONGTEXT NULL,
            respect_robots TINYINT NOT NULL DEFAULT 1,
            include_sitemap TINYINT NOT NULL DEFAULT 1,
            total INT NOT NULL DEFAULT 0,
            processed INT NOT NULL DEFAULT 0,
            found_broken INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) {$charset_collate};";
		\dbDelta( $sql3 );

		// Scan queue table
		$sql4 = "CREATE TABLE {$queue} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            scan_id BIGINT UNSIGNED NOT NULL,
            url TEXT NOT NULL,
            referrer_url TEXT NULL,
            depth INT NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            tries INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY scan_id (scan_id)
        ) {$charset_collate};";
		\dbDelta( $sql4 );

		// Broken links table
		$sql5 = "CREATE TABLE {$broken} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            scan_id BIGINT UNSIGNED NOT NULL,
            url TEXT NOT NULL,
            status_code SMALLINT NOT NULL,
            referrer_url TEXT NULL,
            first_seen DATETIME NULL,
            last_checked DATETIME NULL,
            PRIMARY KEY (id),
            KEY scan_id (scan_id),
            KEY status_code (status_code)
        ) {$charset_collate};";
		\dbDelta( $sql5 );
	}
}
