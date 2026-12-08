<?php
/**
 * Plugin composition root.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Plugin {
	/**
	 * URL of a built file in public/build.
	 *
	 * Every built script and stylesheet ships twice: readable ("name.js") and minified ("name.min.js").
	 * The minified copy loads by default; with SCRIPT_DEBUG on, the readable copy of the same code loads.
	 *
	 * @param string $accurateorbitab_file Readable file name, for example "accurateorbitab-admin.js".
	 * @return string File URL.
	 */
	public static function accurateorbitab_build_url( string $accurateorbitab_file ): string {
		if ( ! defined( 'SCRIPT_DEBUG' ) || ! SCRIPT_DEBUG ) {
			$accurateorbitab_file = (string) preg_replace( '/\.(js|css)$/', '.min.$1', $accurateorbitab_file );
		}
		return ACCURATEORBITAB_PLUGIN_URL . 'public/build/' . $accurateorbitab_file;
	}

	/**
	 * Load the plugin-owned classes through an explicit class map.
	 *
	 * @return void Operation result.
	 */
	public static function accurateorbitab_load(): void {
		foreach ( array(
			'Supports/class-accurateorbitab-database.php',
			'Supports/class-accurateorbitab-validation.php',
			'Supports/class-accurateorbitab-shifts.php',
			'Supports/class-accurateorbitab-addons.php',
			'Modules/Staff/class-accurateorbitab-staff-repository.php',
			'Modules/Service/class-accurateorbitab-service-repository.php',
			'Modules/Customer/class-accurateorbitab-customer-repository.php',
			'Modules/Form/class-accurateorbitab-form-repository.php',
			'Modules/Notification/class-accurateorbitab-notification-repository.php',
			'Modules/Notification/class-accurateorbitab-admin-notifications.php',
			'Modules/Appointment/class-accurateorbitab-appointment-repository.php',
			'Modules/Appointment/class-accurateorbitab-order-repository.php',
			'Modules/Payment/class-accurateorbitab-stripe.php',
			'Modules/Payment/class-accurateorbitab-order-payments.php',
			'REST/class-accurateorbitab-order-rest.php',
			'REST/class-accurateorbitab-rest.php',
			'REST/class-accurateorbitab-setup-rest.php',
			'REST/class-accurateorbitab-addon-rest.php',
			'REST/class-accurateorbitab-booking-rest.php',
			'REST/class-accurateorbitab-payment-rest.php',
			'REST/class-accurateorbitab-admin-notification-rest.php',
			'Admin/class-accurateorbitab-admin.php',
			'Frontend/class-accurateorbitab-frontend.php',
			'Frontend/class-accurateorbitab-customer-panel.php',
		) as $accurateorbitab_file ) {
			require_once __DIR__ . '/' . $accurateorbitab_file;
		}
	}

	/**
	 * Create or upgrade schema and grant the service management capability.
	 *
	 * On multisite, network activation sets up every site of the network; each site keeps its own tables,
	 * settings and version. A site that cannot be set up is retried by the upgrade check on its next admin
	 * request, so one failing site never blocks the others.
	 *
	 * @param bool $accurateorbitab_network_wide Whether the plugin is being network activated.
	 * @return void Operation result.
	 */
	public static function accurateorbitab_activate( $accurateorbitab_network_wide = false ): void {
		self::accurateorbitab_load();
		if ( is_multisite() && $accurateorbitab_network_wide ) {
			foreach ( self::accurateorbitab_site_ids() as $accurateorbitab_site_id ) {
				self::accurateorbitab_set_up_site( $accurateorbitab_site_id );
			}
			return;
		}
		$accurateorbitab_result = self::accurateorbitab_run_updates();
		if ( is_wp_error( $accurateorbitab_result ) ) {
			wp_die( esc_html( $accurateorbitab_result->get_error_message() ) );
		}
	}

	/**
	 * Set up a site created after the plugin was network activated.
	 *
	 * Runs on wp_initialize_site after WordPress has created the site's own tables.
	 *
	 * @param WP_Site $accurateorbitab_site New site.
	 * @return void
	 */
	public static function accurateorbitab_initialize_site( $accurateorbitab_site ): void {
		if ( ! $accurateorbitab_site instanceof WP_Site ) {
			return;
		}
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( ACCURATEORBITAB_PLUGIN_FILE ) ) ) {
			return;
		}
		self::accurateorbitab_load();
		self::accurateorbitab_set_up_site( (int) $accurateorbitab_site->blog_id );
	}

	/**
	 * Set up one site of the network without stopping the others.
	 *
	 * Network activation prints nothing and never stops halfway: a site whose setup fails (even with an
	 * unexpected error) keeps its old version and is set up again by the upgrade check on its next admin request.
	 *
	 * @param int $accurateorbitab_site_id Site ID.
	 * @return void
	 */
	private static function accurateorbitab_set_up_site( int $accurateorbitab_site_id ): void {
		switch_to_blog( $accurateorbitab_site_id );
		try {
			self::accurateorbitab_run_updates();
		} catch ( Throwable $accurateorbitab_error ) {
			unset( $accurateorbitab_error );
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Add this plugin's tables to the list WordPress drops when a site is deleted from the network.
	 *
	 * @param string[] $accurateorbitab_tables  Tables WordPress will drop.
	 * @param int      $accurateorbitab_site_id Deleted site ID.
	 * @return string[]
	 */
	public static function accurateorbitab_drop_site_tables( $accurateorbitab_tables, $accurateorbitab_site_id ): array {
		global $wpdb;
		$accurateorbitab_tables = is_array( $accurateorbitab_tables ) ? $accurateorbitab_tables : array();
		$accurateorbitab_prefix = $wpdb->get_blog_prefix( (int) $accurateorbitab_site_id ) . 'accurateorbitab_';
		foreach ( array( 'admin_notifications', 'order_payments', 'order_items', 'orders', 'appointment_fields', 'notification_log', 'time_locks', 'appointments', 'form_field_options', 'form_fields', 'notification_templates', 'customers', 'service_staff', 'services', 'categories', 'staff' ) as $accurateorbitab_suffix ) {
			$accurateorbitab_tables[] = $accurateorbitab_prefix . $accurateorbitab_suffix;
		}
		return $accurateorbitab_tables;
	}

	/**
	 * IDs of every site in the current network.
	 *
	 * @return int[]
	 */
	private static function accurateorbitab_site_ids(): array {
		return array_map(
			'intval',
			get_sites(
				array(
					'fields'     => 'ids',
					'number'     => 0,
					'network_id' => get_current_network_id(),
				)
			)
		);
	}

	/**
	 * Run pending versioned upgrades, then restore the capability and reminder schedule.
	 *
	 * The capability and cron checks run every time because deactivation clears the schedule.
	 *
	 * @return true|WP_Error True when the site is up to date.
	 */
	public static function accurateorbitab_run_updates() {
		accurateorbitab_Database::accurateorbitab_migrate_option_names();
		// A site without a stored version (current or pre-1.0) is being installed for the first time.
		$accurateorbitab_fresh  = '' === (string) accurateorbitab_Database::accurateorbitab_get_db_store( 'db_version', '' ) && false === get_option( 'ACCURATEORBITAB_db_version', false );
		$accurateorbitab_result = include ACCURATEORBITAB_PLUGIN_PATH . 'src/plugin-lifecycle/accurateorbitab-update-db-store.php';
		if ( is_wp_error( $accurateorbitab_result ) ) {
			return $accurateorbitab_result;
		}
		// Fresh installs start without the Staff addon; earlier installs keep booking through staff.
		accurateorbitab_Addons::accurateorbitab_install_defaults( $accurateorbitab_fresh );
		$accurateorbitab_role = get_role( 'administrator' );
		if ( $accurateorbitab_role ) {
			$accurateorbitab_role->add_cap( 'accurateorbitab_manage_services' );
		}
		// The hourly reminder job is retired: built-in emails are sent when an appointment is saved.
		wp_clear_scheduled_hook( 'accurateorbitab_send_reminders' );
		return true;
	}

	/**
	 * Register module hooks after WordPress loads plugins.
	 *
	 * @return void Operation result.
	 */
	public static function accurateorbitab_boot(): void {
		self::accurateorbitab_load();
		accurateorbitab_Database::accurateorbitab_migrate_option_names();
		accurateorbitab_Database::accurateorbitab_migrate_currency_format();
		// Default settings and form fields are added on install and by versioned upgrades
		// (src/plugin-lifecycle), not on every request.
		add_action( 'phpmailer_init', array( 'accurateorbitab_Notification_Repository', 'accurateorbitab_phpmailer' ) );
		if ( (string) accurateorbitab_Database::accurateorbitab_get_db_store( 'db_version', '' ) !== ACCURATEORBITAB_VERSION ) {
			// Migrations only run for administrators, never from anonymous traffic.
			add_action( 'admin_init', array( __CLASS__, 'accurateorbitab_upgrade' ) );
		}
		new accurateorbitab_Admin();
		new accurateorbitab_Frontend();
		new accurateorbitab_Customer_Panel();
		new accurateorbitab_REST();
		new accurateorbitab_Setup_REST();
		new accurateorbitab_Addon_REST();
		new accurateorbitab_Payment_REST();
		new accurateorbitab_Order_REST();
		new accurateorbitab_Admin_Notification_REST();
		accurateorbitab_Admin_Notifications::accurateorbitab_boot();
		accurateorbitab_Order_Payments::accurateorbitab_boot();
		/**
		 * Fires once the plugin has registered its modules, so extensions can attach to its hooks.
		 *
		 * @param string $accurateorbitab_version Plugin version.
		 */
		do_action( 'accurateorbitab_loaded', ACCURATEORBITAB_VERSION );
	}

	/**
	 * Apply versioned upgrades for authorized administrators.
	 *
	 * @return void Operation result.
	 */
	public static function accurateorbitab_upgrade(): void {
		// On multisite, site administrators usually cannot activate plugins, but they manage their own site.
		if ( ! current_user_can( 'activate_plugins' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$accurateorbitab_result = self::accurateorbitab_run_updates();
		if ( is_wp_error( $accurateorbitab_result ) ) {
			// Keep wp-admin usable; the stored version is unchanged, so the upgrade retries on the next request.
			add_action(
				'admin_notices',
				static function () use ( $accurateorbitab_result ) {
					echo '<div class="notice notice-error accurateorbitab-upgrade-notice"><p>' . esc_html( $accurateorbitab_result->get_error_message() ) . '</p></div>';
				}
			);
		}
	}

	/**
	 * Clear scheduled plugin jobs while retaining business data; on every site when network deactivated.
	 *
	 * @param bool $accurateorbitab_network_wide Whether the plugin is being network deactivated.
	 * @return void Operation result.
	 */
	public static function accurateorbitab_deactivate( $accurateorbitab_network_wide = false ): void {
		if ( is_multisite() && $accurateorbitab_network_wide ) {
			foreach ( self::accurateorbitab_site_ids() as $accurateorbitab_site_id ) {
				switch_to_blog( $accurateorbitab_site_id );
				self::accurateorbitab_clear_jobs();
				restore_current_blog();
			}
			return;
		}
		self::accurateorbitab_clear_jobs();
	}

	/**
	 * Remove the current site's scheduled plugin jobs.
	 *
	 * @return void
	 */
	private static function accurateorbitab_clear_jobs(): void {
		wp_clear_scheduled_hook( 'accurateorbitab_send_reminders' );
	}
}
