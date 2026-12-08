<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcsq_Helper' ) ) {
	class Wpcsq_Helper {
		protected static $instance = null;
		protected static $settings = [];

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			self::$settings = (array) get_option( 'wpcsq_settings', [] );

			// Cleanup cron handler
			add_action( 'wpcsq_cleanup_sessions', [ $this, 'cleanup_old_sessions' ] );
		}

		public static function get_settings() {
			return apply_filters( 'wpcsq_get_settings', self::$settings );
		}

		public static function get_setting( $name, $default = false ) {
			if ( ! empty( self::$settings ) && isset( self::$settings[ $name ] ) ) {
				$setting = self::$settings[ $name ];
			} else {
				$setting = get_option( 'wpcsq_' . $name, $default );
			}

			return apply_filters( 'wpcsq_get_setting', $setting, $name, $default );
		}

		public static function sanitize_array( $arr ) {
			foreach ( (array) $arr as $k => $v ) {
				if ( is_array( $v ) ) {
					$arr[ $k ] = self::sanitize_array( $v );
				} else {
					$arr[ $k ] = sanitize_post_field( 'post_content', $v, 0, 'db' );
				}
			}

			return $arr;
		}

		public static function generate_key( $length = 6 ) {
			$key     = '';
			$key_str = 'abcdefghijklmnopqrstuvwxyz0123456789';

			for ( $i = 0; $i < $length; $i ++ ) {
				$key .= $key_str[ random_int( 0, strlen( $key_str ) - 1 ) ];
			}

			if ( is_numeric( $key ) ) {
				$key = self::generate_key( $length );
			}

			return $key;
		}

		/**
		 * Get table name with WP prefix.
		 */
		public static function table( $name ) {
			global $wpdb;

			return $wpdb->prefix . WPCSQ_DB_PREFIX . $name;
		}

		/**
		 * Locate a template file.
		 * Checks theme/wpcsq/ first, then plugin templates/ directory.
		 */
		public static function locate_template( $template_name ) {
			$theme_template = locate_template( 'wpcsq/' . $template_name );

			if ( $theme_template ) {
				return $theme_template;
			}

			return WPCSQ_DIR . 'templates/' . $template_name;
		}

		/**
		 * Load a template with given variables.
		 */
		public static function get_template( $template_name, $args = [] ) {
			$template = self::locate_template( $template_name );

			if ( ! file_exists( $template ) ) {
				return;
			}

			extract( $args, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract

			include $template;
		}

		/**
		 * Get anonymous session key for quiz tracking.
		 */
		public static function get_session_key() {
			if ( is_user_logged_in() ) {
				return 'user_' . get_current_user_id();
			}

			if ( ! isset( $_COOKIE['wpcsq_session'] ) ) {
				$session_key = wp_generate_uuid4();
				setcookie( 'wpcsq_session', $session_key, time() + ( 30 * DAY_IN_SECONDS ), COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );

				return $session_key;
			}

			return sanitize_text_field( wp_unslash( $_COOKIE['wpcsq_session'] ) );
		}

		/**
		 * Create database tables.
		 */
		public static function create_tables() {
			global $wpdb;
			$charset_collate = $wpdb->get_charset_collate();

			// Quiz sessions / responses
			$table_sessions = esc_sql( self::table( 'sessions' ) );
			$sql_sessions   = "CREATE TABLE IF NOT EXISTS $table_sessions (
				id bigint(20) NOT NULL AUTO_INCREMENT,
				quiz_id bigint(20) NOT NULL,
				session_key varchar(64) NOT NULL,
				user_id bigint(20) DEFAULT 0,
				answers longtext DEFAULT NULL,
				result_ids text DEFAULT NULL,
				completed tinyint(1) DEFAULT 0,
				converted tinyint(1) DEFAULT 0,
				last_step int(11) DEFAULT 0,
				email varchar(255) DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY idx_quiz_completed (quiz_id, completed),
				KEY idx_session (session_key),
				KEY idx_created (created_at)
			) $charset_collate;";

			// Daily aggregated statistics
			$table_stats = esc_sql( self::table( 'stats' ) );
			$sql_stats   = "CREATE TABLE IF NOT EXISTS $table_stats (
				id bigint(20) NOT NULL AUTO_INCREMENT,
				quiz_id bigint(20) NOT NULL,
				stat_date date NOT NULL,
				starts int(11) DEFAULT 0,
				completions int(11) DEFAULT 0,
				conversions int(11) DEFAULT 0,
				emails_captured int(11) DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY idx_quiz_date (quiz_id, stat_date)
			) $charset_collate;";

			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( $sql_sessions );
			dbDelta( $sql_stats );

			// Migration: add last_step column if not exists.
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom database table schema migration check and alteration.
			$col_exists = $wpdb->get_results( "SHOW COLUMNS FROM $table_sessions LIKE 'last_step'" );
			if ( empty( $col_exists ) ) {
				$wpdb->query( "ALTER TABLE $table_sessions ADD COLUMN last_step int(11) DEFAULT 0 AFTER converted" );
			}
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		/**
		 * Cleanup old session data.
		 */
		public function cleanup_old_sessions() {
			global $wpdb;

			$retention = absint( self::get_setting( 'session_retention', 90 ) );
			$table     = esc_sql( self::table( 'sessions' ) );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table session cleanup cron query with escaped table name.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM $table WHERE created_at < %s",
					gmdate( 'Y-m-d H:i:s', strtotime( "-{$retention} days" ) )
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		/**
		 * Check if a WPC plugin is active.
		 */
		public static function is_plugin_active( $plugin ) {
			$checks = [
				'quick_view' => 'woosq_init',
				'compare'    => 'woosc_init',
				'wishlist'   => 'woosw_init',
				'fly_cart'   => 'woofc_init',
				'bundles'    => 'woosb_init',
				'fbt'        => 'woobt_init',
			];

			if ( isset( $checks[ $plugin ] ) ) {
				return function_exists( $checks[ $plugin ] );
			}

			return false;
		}

		/**
		 * Check if current user has permission to access a quiz based on allowed_roles.
		 *
		 * @param array $quiz Quiz data array.
		 * @return bool True if allowed, false otherwise.
		 */
		public static function user_can_access_quiz( $quiz ) {
			if ( empty( $quiz ) || ! is_array( $quiz ) ) {
				return false;
			}

			$settings      = $quiz['settings'] ?? [];
			$allowed_roles = isset( $settings['allowed_roles'] ) && is_array( $settings['allowed_roles'] )
				? $settings['allowed_roles']
				: [ 'all' ];

			// "all" means everyone can access
			if ( in_array( 'all', $allowed_roles, true ) ) {
				return true;
			}

			$is_logged_in = is_user_logged_in();

			// Check guest access
			if ( ! $is_logged_in ) {
				return in_array( 'guest', $allowed_roles, true );
			}

			// Check "users" (any logged-in user)
			if ( in_array( 'users', $allowed_roles, true ) ) {
				return true;
			}

			// Check specific roles
			$user = wp_get_current_user();
			if ( ! empty( $user->roles ) && is_array( $user->roles ) ) {
				foreach ( $user->roles as $role ) {
					if ( in_array( $role, $allowed_roles, true ) ) {
						return true;
					}
				}
			}

			return false;
		}
	}

	function Wpcsq_Helper() {
		return Wpcsq_Helper::instance();
	}
}
