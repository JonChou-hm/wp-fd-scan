<?php
/**
 * Install routine.
 *
 * @package DevDiggers Waitlist for WooCommerce
 */

namespace DDWCWaitingList\Includes;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( __NAMESPACE__ . '\DDWCWL_Install', false ) ) {
	/**
	 * Install class.
	 */
	class DDWCWL_Install {
		/**
		 * Get subscribers table name.
		 *
		 * @return string
		 */
		public static function get_table_name() {
			global $wpdb;
			return $wpdb->prefix . 'ddwcwl_subscribers';
		}

		/**
		 * Create the subscribers table. dbDelta leaves an existing table and its rows alone.
		 *
		 * @return void
		 */
		public static function install() {
			global $wpdb;

			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			$table   = self::get_table_name();
			$collate = $wpdb->get_charset_collate();

			// utf8mb4 needs 4 bytes a character, so the unique key indexes the first 180 characters of the email:
			// 8 + 720 bytes stays under the 767-byte index limit of older MySQL and MariaDB.
			// Tables made before this kept the full-length key; swap it so dbDelta does not add a second one.
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Schema change on install only.
			if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				$sub_part = $wpdb->get_var( $wpdb->prepare( "SELECT SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = 'product_email' AND COLUMN_NAME = 'email'", $table ) );

				if ( null === $sub_part && $wpdb->get_var( $wpdb->prepare( "SHOW INDEX FROM %i WHERE Key_name = 'product_email'", $table ) ) ) {
					$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX product_email', $table ) );
				}
			}
			// phpcs:enable
			dbDelta(
				"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				product_id bigint(20) unsigned NOT NULL,
				parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
				email varchar(190) NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				status varchar(20) NOT NULL DEFAULT 'waiting',
				token varchar(64) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				notified_at datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY product_email (product_id,email(180)),
				KEY parent_id (parent_id),
				KEY status (status),
				KEY email (email),
				KEY token (token),
				KEY created_at (created_at)
				) {$collate};"
			);
		}
	}
}
