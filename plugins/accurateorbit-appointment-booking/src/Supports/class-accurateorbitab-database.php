<?php
/**
 * Versioned service storage.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Dedicated tables need fresh administrative reads and transactional writes; no persistent query cache is used.

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Database {
	/** Rename legacy option keys without changing values or settings payload keys. */
	public static function accurateorbitab_migrate_option_names(): void {
		if ( get_option( 'ACCURATEORBITAB_option_prefix_version', false ) ) {
			return;
		}
		global $wpdb;
		// Exact binary matching avoids case-insensitive option-name collation matches.
		$accurateorbitab_names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE BINARY option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'accurateorbitab_' ) . '%' ) );
		foreach ( $accurateorbitab_names as $accurateorbitab_old ) {
			$accurateorbitab_new = 'ACCURATEORBITAB_' . substr( $accurateorbitab_old, 11 );
			if ( false === $wpdb->update( $wpdb->options, array( 'option_name' => $accurateorbitab_new ), array( 'option_name' => $accurateorbitab_old ), array( '%s' ), array( '%s' ) ) ) {
				return;
			}
			wp_cache_delete( $accurateorbitab_old, 'options' );
			wp_cache_delete( $accurateorbitab_new, 'options' );
		}
		// WordPress owns these cache keys; they cannot be renamed to a plugin prefix.
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		update_option( 'ACCURATEORBITAB_option_prefix_version', 1, false );
	}

	/**
	 * Turn the old "Currency position" setting into the Currency format setting, once.
	 *
	 * "After" showed "117 $", which is the After Symbol space format; "Before" is Before Symbol.
	 * Runs on every load but only reads the autoloaded settings until a site still has the old key.
	 *
	 * @return void
	 */
	public static function accurateorbitab_migrate_currency_format(): void {
		$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
		if ( ! is_array( $accurateorbitab_settings ) || ! array_key_exists( 'accurateorbitab_currency_position', $accurateorbitab_settings ) ) {
			return;
		}
		if ( ! isset( $accurateorbitab_settings['accurateorbitab_currency_format'] ) ) {
			$accurateorbitab_settings['accurateorbitab_currency_format'] = accurateorbitab_Validation::accurateorbitab_currency_format( $accurateorbitab_settings );
		}
		if ( ! isset( $accurateorbitab_settings['accurateorbitab_currency_separator'] ) ) {
			$accurateorbitab_settings['accurateorbitab_currency_separator'] = 'comma_dot';
		}
		unset( $accurateorbitab_settings['accurateorbitab_currency_position'] );
		update_option( 'ACCURATEORBITAB_settings', $accurateorbitab_settings );
	}

	/**
	 * Save the dragged staff order. Every staff profile must be sent exactly once.
	 *
	 * The order lives in one option because staff lists are short and it needs no schema change.
	 *
	 * @param array $accurateorbitab_ids Staff IDs in their new order.
	 * @return array|WP_Error Operation result.
	 */
	public static function accurateorbitab_save_staff_order( array $accurateorbitab_ids ) {
		global $wpdb;
		$accurateorbitab_current = $wpdb->get_col( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i', self::accurateorbitab_table( 'staff' ) ) );
		if ( ! is_array( $accurateorbitab_current ) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		$accurateorbitab_ids      = array_values( array_map( 'intval', $accurateorbitab_ids ) );
		$accurateorbitab_expected = array_map( 'intval', $accurateorbitab_current );
		$accurateorbitab_sent     = $accurateorbitab_ids;
		sort( $accurateorbitab_expected );
		sort( $accurateorbitab_sent );
		if ( $accurateorbitab_sent !== $accurateorbitab_expected ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Send every staff member once, in the new order.', 'accurateorbit-appointment-booking' ) );
		}
		update_option( 'ACCURATEORBITAB_staff_order', $accurateorbitab_ids, false );
		return array( 'accurateorbitab_reordered' => true );
	}

	/**
	 * Sort staff rows by the saved drag order; staff added later follow by ID.
	 *
	 * @param array $accurateorbitab_rows Rows with an accurateorbitab_id key.
	 * @return array Sorted rows.
	 */
	public static function accurateorbitab_sort_staff( array $accurateorbitab_rows ): array {
		$accurateorbitab_order = array_flip( array_map( 'intval', (array) get_option( 'ACCURATEORBITAB_staff_order', array() ) ) );
		usort(
			$accurateorbitab_rows,
			static function ( array $accurateorbitab_left, array $accurateorbitab_right ) use ( $accurateorbitab_order ): int {
				$accurateorbitab_left_id  = (int) $accurateorbitab_left['accurateorbitab_id'];
				$accurateorbitab_right_id = (int) $accurateorbitab_right['accurateorbitab_id'];
				return array( $accurateorbitab_order[ $accurateorbitab_left_id ] ?? PHP_INT_MAX, $accurateorbitab_left_id ) <=> array( $accurateorbitab_order[ $accurateorbitab_right_id ] ?? PHP_INT_MAX, $accurateorbitab_right_id );
			}
		);
		return $accurateorbitab_rows;
	}

	/**
	 * Resolve an allowlisted custom table name for the current site.
	 *
	 * @param string $accurateorbitab_suffix  suffix value.
	 * @return string Operation result.
	 * @throws InvalidArgumentException When a table suffix is not allowlisted.
	 */
	public static function accurateorbitab_table( string $accurateorbitab_suffix ): string {
		global $wpdb;
		if ( ! in_array( $accurateorbitab_suffix, array( 'orders', 'order_items', 'order_payments', 'categories', 'staff', 'services', 'service_staff', 'customers', 'appointments', 'time_locks', 'form_fields', 'form_field_options', 'appointment_fields', 'notification_templates', 'notification_log', 'admin_notifications' ), true ) ) {
			throw new InvalidArgumentException( 'Unknown Accurate table.' );
		}
		return $wpdb->prefix . 'accurateorbitab_' . $accurateorbitab_suffix;
	}

	/**
	 * Read one value from the plugin's version store (installed version and upgrade dates).
	 *
	 * @param string $accurateorbitab_key     Store key, for example db_version.
	 * @param mixed  $accurateorbitab_default Value when the key is not stored yet.
	 * @return mixed Stored value.
	 */
	public static function accurateorbitab_get_db_store( string $accurateorbitab_key, $accurateorbitab_default = null ) {
		$accurateorbitab_store = get_option( 'ACCURATEORBITAB_db_store', array() );
		return is_array( $accurateorbitab_store ) && array_key_exists( $accurateorbitab_key, $accurateorbitab_store ) ? $accurateorbitab_store[ $accurateorbitab_key ] : $accurateorbitab_default;
	}

	/**
	 * Write one value to the plugin's version store. The store is not autoloaded.
	 *
	 * @param string $accurateorbitab_key   Store key.
	 * @param mixed  $accurateorbitab_value Value to store.
	 * @return void
	 */
	public static function accurateorbitab_update_db_store( string $accurateorbitab_key, $accurateorbitab_value ): void {
		$accurateorbitab_store                         = get_option( 'ACCURATEORBITAB_db_store', array() );
		$accurateorbitab_store                         = is_array( $accurateorbitab_store ) ? $accurateorbitab_store : array();
		$accurateorbitab_store[ $accurateorbitab_key ] = $accurateorbitab_value;
		update_option( 'ACCURATEORBITAB_db_store', $accurateorbitab_store, false );
	}

	/**
	 * Create indexed InnoDB tables and idempotent seed records.
	 *
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$accurateorbitab_charset    = $wpdb->get_charset_collate();
		$accurateorbitab_categories = self::accurateorbitab_table( 'categories' );
		$accurateorbitab_staff      = self::accurateorbitab_table( 'staff' );
		$accurateorbitab_services   = self::accurateorbitab_table( 'services' );
		$accurateorbitab_links      = self::accurateorbitab_table( 'service_staff' );
		dbDelta(
			"CREATE TABLE $accurateorbitab_categories (
			accurateorbitab_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			accurateorbitab_name varchar(120) NOT NULL,
			accurateorbitab_slug varchar(191) NOT NULL,
			accurateorbitab_description text NOT NULL,
			accurateorbitab_color varchar(7) NOT NULL DEFAULT '#3560fb',
			accurateorbitab_sort_order int(10) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_created_at datetime NOT NULL,
			accurateorbitab_updated_at datetime NOT NULL,
			PRIMARY KEY  (accurateorbitab_id),
			UNIQUE KEY accurateorbitab_slug (accurateorbitab_slug)
		) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		dbDelta(
			"CREATE TABLE $accurateorbitab_staff (
			accurateorbitab_id bigint(20) unsigned NOT NULL,
			accurateorbitab_name varchar(120) NOT NULL,
			accurateorbitab_email varchar(190) NOT NULL,
			accurateorbitab_phone_code varchar(8) NOT NULL DEFAULT '',
			accurateorbitab_phone varchar(20) NOT NULL DEFAULT '',
			accurateorbitab_position varchar(100) NOT NULL DEFAULT '',
			accurateorbitab_bio varchar(500) NOT NULL DEFAULT '',
			accurateorbitab_image_id bigint(20) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_status varchar(10) NOT NULL DEFAULT 'active',
			accurateorbitab_created_at datetime NOT NULL,
			accurateorbitab_updated_at datetime NOT NULL,
			PRIMARY KEY  (accurateorbitab_id)
		) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		dbDelta(
			"CREATE TABLE $accurateorbitab_services (
			accurateorbitab_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			accurateorbitab_category_id bigint(20) unsigned NOT NULL,
			accurateorbitab_name varchar(160) NOT NULL,
			accurateorbitab_description text NOT NULL,
			accurateorbitab_image_id bigint(20) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_price decimal(12,2) unsigned NOT NULL DEFAULT 0.00,
			accurateorbitab_duration_value int(10) unsigned NOT NULL DEFAULT 30,
			accurateorbitab_duration_unit varchar(1) NOT NULL DEFAULT 'm',
			accurateorbitab_skip_days_off tinyint(1) NOT NULL DEFAULT 0,
			accurateorbitab_buffer_before int(10) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_buffer_after int(10) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_buffer_booked_only tinyint(1) NOT NULL DEFAULT 1,
			accurateorbitab_slot_step int(10) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_min_booking_mode varchar(10) NOT NULL DEFAULT 'inherit',
			accurateorbitab_min_booking_days int(10) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_min_booking_hours int(10) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_min_booking_minutes int(10) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_max_booking_mode varchar(10) NOT NULL DEFAULT 'inherit',
			accurateorbitab_max_booking_days int(10) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_max_booking_hours int(10) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_max_booking_minutes int(10) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_color varchar(7) NOT NULL DEFAULT '#3560fb',
			accurateorbitab_status varchar(10) NOT NULL DEFAULT 'active',
			accurateorbitab_sort_order int(10) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_created_at datetime NOT NULL,
			accurateorbitab_updated_at datetime NOT NULL,
			PRIMARY KEY  (accurateorbitab_id),
			KEY accurateorbitab_category_status (accurateorbitab_category_id,accurateorbitab_status),
			KEY accurateorbitab_status_order (accurateorbitab_status,accurateorbitab_sort_order,accurateorbitab_id)
		) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		dbDelta(
			"CREATE TABLE $accurateorbitab_links (
			accurateorbitab_service_id bigint(20) unsigned NOT NULL,
			accurateorbitab_staff_id bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (accurateorbitab_service_id,accurateorbitab_staff_id),
			KEY accurateorbitab_staff_id (accurateorbitab_staff_id)
		) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		$accurateorbitab_customers    = self::accurateorbitab_table( 'customers' );
		$accurateorbitab_appointments = self::accurateorbitab_table( 'appointments' );
		$accurateorbitab_locks        = self::accurateorbitab_table( 'time_locks' );
		$accurateorbitab_fields       = self::accurateorbitab_table( 'form_fields' );
		$accurateorbitab_options      = self::accurateorbitab_table( 'form_field_options' );
		$accurateorbitab_answers      = self::accurateorbitab_table( 'appointment_fields' );
		$accurateorbitab_templates    = self::accurateorbitab_table( 'notification_templates' );
		$accurateorbitab_log          = self::accurateorbitab_table( 'notification_log' );
		dbDelta(
			"CREATE TABLE $accurateorbitab_customers (
			accurateorbitab_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			accurateorbitab_name varchar(160) NOT NULL,
			accurateorbitab_email varchar(190) NOT NULL,
			accurateorbitab_phone_code varchar(8) NOT NULL DEFAULT '',
			accurateorbitab_phone varchar(40) NOT NULL DEFAULT '',
			accurateorbitab_notes varchar(500) NOT NULL DEFAULT '',
			accurateorbitab_created_at datetime NOT NULL,
			accurateorbitab_updated_at datetime NOT NULL,
			PRIMARY KEY  (accurateorbitab_id),
			UNIQUE KEY accurateorbitab_email (accurateorbitab_email)
		) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		dbDelta(
			"CREATE TABLE $accurateorbitab_appointments (
			accurateorbitab_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			accurateorbitab_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_request_key varchar(64) DEFAULT NULL,
			accurateorbitab_customer_id bigint(20) unsigned NOT NULL,
			accurateorbitab_service_id bigint(20) unsigned NOT NULL,
			accurateorbitab_staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_start_utc datetime NOT NULL,
			accurateorbitab_end_utc datetime NOT NULL,
			accurateorbitab_duration_minutes int(10) unsigned NOT NULL,
			accurateorbitab_all_day tinyint(1) NOT NULL DEFAULT 0,
			accurateorbitab_status varchar(20) NOT NULL DEFAULT 'pending',
			accurateorbitab_payment_gateway varchar(20) NOT NULL DEFAULT 'on_arrival',
			accurateorbitab_payment_status varchar(20) NOT NULL DEFAULT 'pending',
			accurateorbitab_price decimal(12,2) unsigned NOT NULL DEFAULT 0.00,
			accurateorbitab_note text NOT NULL,
			accurateorbitab_created_at datetime NOT NULL,
			accurateorbitab_updated_at datetime NOT NULL,
			PRIMARY KEY  (accurateorbitab_id),
			KEY accurateorbitab_staff_range (accurateorbitab_staff_id,accurateorbitab_start_utc,accurateorbitab_end_utc),
			KEY accurateorbitab_user_start (accurateorbitab_user_id,accurateorbitab_start_utc),
			UNIQUE KEY accurateorbitab_request_key (accurateorbitab_request_key),
			KEY accurateorbitab_customer_start (accurateorbitab_customer_id,accurateorbitab_start_utc),
			KEY accurateorbitab_status_start (accurateorbitab_status,accurateorbitab_start_utc)
		) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		dbDelta(
			"CREATE TABLE $accurateorbitab_locks (
			accurateorbitab_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			accurateorbitab_staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_start_utc datetime NOT NULL,
			accurateorbitab_end_utc datetime NOT NULL,
			accurateorbitab_created_at datetime NOT NULL,
			PRIMARY KEY  (accurateorbitab_id),
			KEY accurateorbitab_staff_range (accurateorbitab_staff_id,accurateorbitab_start_utc,accurateorbitab_end_utc)
		) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		dbDelta(
			"CREATE TABLE $accurateorbitab_fields (
			accurateorbitab_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			accurateorbitab_key varchar(64) NOT NULL,
			accurateorbitab_label varchar(160) NOT NULL,
			accurateorbitab_type varchar(20) NOT NULL DEFAULT 'text',
			accurateorbitab_required tinyint(1) NOT NULL DEFAULT 0,
			accurateorbitab_sort_order int(10) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_visibility varchar(20) NOT NULL DEFAULT 'always',
			accurateorbitab_is_default tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (accurateorbitab_id),
			UNIQUE KEY accurateorbitab_key (accurateorbitab_key),
			KEY accurateorbitab_sort_order (accurateorbitab_sort_order)
		) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		dbDelta(
			"CREATE TABLE $accurateorbitab_options (
			accurateorbitab_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			accurateorbitab_field_id bigint(20) unsigned NOT NULL,
			accurateorbitab_label varchar(160) NOT NULL,
			accurateorbitab_value varchar(160) NOT NULL,
			accurateorbitab_sort_order int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (accurateorbitab_id),
			KEY accurateorbitab_field_order (accurateorbitab_field_id,accurateorbitab_sort_order)
		) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		dbDelta(
			"CREATE TABLE $accurateorbitab_answers (
			accurateorbitab_appointment_id bigint(20) unsigned NOT NULL,
			accurateorbitab_field_id bigint(20) unsigned NOT NULL,
			accurateorbitab_value varchar(500) NOT NULL,
			PRIMARY KEY  (accurateorbitab_appointment_id,accurateorbitab_field_id),
			KEY accurateorbitab_field_id (accurateorbitab_field_id)
		) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		dbDelta(
			"CREATE TABLE $accurateorbitab_templates (
			accurateorbitab_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			accurateorbitab_event varchar(40) NOT NULL,
			accurateorbitab_channel varchar(20) NOT NULL DEFAULT 'email',
			accurateorbitab_subject varchar(190) NOT NULL,
			accurateorbitab_body text NOT NULL,
			accurateorbitab_enabled tinyint(1) NOT NULL DEFAULT 1,
			PRIMARY KEY  (accurateorbitab_id),
			UNIQUE KEY accurateorbitab_event_channel (accurateorbitab_event,accurateorbitab_channel)
		) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		dbDelta(
			"CREATE TABLE $accurateorbitab_log (
			accurateorbitab_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			accurateorbitab_appointment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			accurateorbitab_event varchar(40) NOT NULL,
			accurateorbitab_recipient varchar(190) NOT NULL,
			accurateorbitab_status varchar(20) NOT NULL DEFAULT 'queued',
			accurateorbitab_created_at datetime NOT NULL,
			PRIMARY KEY  (accurateorbitab_id),
			KEY accurateorbitab_created_at (accurateorbitab_created_at),
			KEY accurateorbitab_appointment_id (accurateorbitab_appointment_id)
		) ENGINE=InnoDB $accurateorbitab_charset;"
		);
		foreach ( array( $accurateorbitab_categories, $accurateorbitab_staff, $accurateorbitab_services, $accurateorbitab_links, $accurateorbitab_customers, $accurateorbitab_appointments, $accurateorbitab_locks, $accurateorbitab_fields, $accurateorbitab_options, $accurateorbitab_answers, $accurateorbitab_templates, $accurateorbitab_log ) as $accurateorbitab_table ) {
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $accurateorbitab_table ) ) ) !== $accurateorbitab_table ) {
				return new WP_Error( 'accurateorbitab_install_failed', __( 'Service tables could not be created. Check database permissions and reactivate the plugin.', 'accurateorbit-appointment-booking' ) );
			}
		}
		$accurateorbitab_now = current_time( 'mysql', true );
		// Unique IDs/slugs make repeated activation safe and preserve edited data.
		$accurateorbitab_category = $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_slug = %s', $accurateorbitab_categories, 'uncategorized' ) );
		if ( ! $accurateorbitab_category && false === $wpdb->insert(
			$accurateorbitab_categories,
			array(
				'accurateorbitab_name'        => __( 'Uncategorized', 'accurateorbit-appointment-booking' ),
				'accurateorbitab_slug'        => 'uncategorized',
				'accurateorbitab_description' => '',
				'accurateorbitab_created_at'  => $accurateorbitab_now,
				'accurateorbitab_updated_at'  => $accurateorbitab_now,
			)
		) ) {
			return new WP_Error( 'accurateorbitab_seed_failed', __( 'The default category could not be created.', 'accurateorbit-appointment-booking' ) );
		}
		// No staff profile is seeded: bookings run per service until the Staff addon is turned on.
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i LIMIT 1', self::accurateorbitab_table( 'form_fields' ) ) ) ) {
			$accurateorbitab_defaults = array(
				array( 'name', __( 'Name', 'accurateorbit-appointment-booking' ), 'text', 1, 1 ),
				array( 'email', __( 'Email', 'accurateorbit-appointment-booking' ), 'text', 1, 2 ),
				array( 'phone', __( 'Phone', 'accurateorbit-appointment-booking' ), 'text', 1, 3 ),
				array( 'note', __( 'Note', 'accurateorbit-appointment-booking' ), 'textarea', 0, 4 ),
			);
			foreach ( $accurateorbitab_defaults as $accurateorbitab_default ) {
				if ( false === $wpdb->insert(
					self::accurateorbitab_table( 'form_fields' ),
					array(
						'accurateorbitab_key'        => $accurateorbitab_default[0],
						'accurateorbitab_label'      => $accurateorbitab_default[1],
						'accurateorbitab_type'       => $accurateorbitab_default[2],
						'accurateorbitab_required'   => $accurateorbitab_default[3],
						'accurateorbitab_sort_order' => $accurateorbitab_default[4],
						'accurateorbitab_visibility' => 'always',
						'accurateorbitab_is_default' => 1,
					)
				) ) {
					return new WP_Error( 'accurateorbitab_seed_failed', __( 'The default form fields could not be created.', 'accurateorbit-appointment-booking' ) );
				}
			}
		}
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i LIMIT 1', self::accurateorbitab_table( 'notification_templates' ) ) ) ) {
			$accurateorbitab_events = array(
				'booking_created'   => array( __( 'Your appointment is booked', 'accurateorbit-appointment-booking' ), __( 'Hello {customer_name}, your {service_name} appointment is booked for {appointment_time}.', 'accurateorbit-appointment-booking' ) ),
				'booking_cancelled' => array( __( 'Your appointment was cancelled', 'accurateorbit-appointment-booking' ), __( 'Hello {customer_name}, your {service_name} appointment on {appointment_time} was cancelled.', 'accurateorbit-appointment-booking' ) ),
				'reminder'          => array( __( 'Appointment reminder', 'accurateorbit-appointment-booking' ), __( 'Hello {customer_name}, this is a reminder for your {service_name} appointment on {appointment_time}.', 'accurateorbit-appointment-booking' ) ),
			);
			foreach ( $accurateorbitab_events as $accurateorbitab_event => $accurateorbitab_copy ) {
				if ( false === $wpdb->insert(
					self::accurateorbitab_table( 'notification_templates' ),
					array(
						'accurateorbitab_event'   => $accurateorbitab_event,
						'accurateorbitab_channel' => 'email',
						'accurateorbitab_subject' => $accurateorbitab_copy[0],
						'accurateorbitab_body'    => $accurateorbitab_copy[1],
						'accurateorbitab_enabled' => 1,
					)
				) ) {
					return new WP_Error( 'accurateorbitab_seed_failed', __( 'Notification templates could not be created.', 'accurateorbit-appointment-booking' ) );
				}
			}
		}
		add_option(
			'ACCURATEORBITAB_settings',
			array(
				'accurateorbitab_business_name'    => get_bloginfo( 'name' ),
				'accurateorbitab_currency'         => 'USD',
				'accurateorbitab_slot_step'        => 0,
				'accurateorbitab_color'            => '#3560fb',
				'accurateorbitab_font_size'        => 14,
				'accurateorbitab_from_name'        => get_bloginfo( 'name' ),
				'accurateorbitab_from_email'       => get_option( 'admin_email' ),
				'accurateorbitab_category_step'    => 'auto',
				'accurateorbitab_hide_price'       => false,
				'accurateorbitab_hide_duration'    => false,
				'accurateorbitab_hide_description' => false,
				'accurateorbitab_hide_payment_description' => false,
				'accurateorbitab_show_booking_id' => false,
				'accurateorbitab_show_payment_gateway' => false,
				'accurateorbitab_hide_staff_admin' => false,
				'accurateorbitab_hide_book_another' => false,
				'accurateorbitab_hide_add_to_calendar' => false,
				'accurateorbitab_hide_print' => false,
				'accurateorbitab_staff_after_slot' => true,
				'accurateorbitab_allow_cancel'     => false,
				'accurateorbitab_allow_reschedule' => false,
				'accurateorbitab_mail_method'      => 'wp_mail',
				'accurateorbitab_smtp_host'        => '',
				'accurateorbitab_smtp_port'        => 587,
				'accurateorbitab_smtp_username'    => '',
				'accurateorbitab_smtp_password'    => '',
				'accurateorbitab_smtp_secure'      => 'tls',
				'accurateorbitab_setup_complete'   => false,
			)
		);
		$accurateorbitab_saved = get_option( 'ACCURATEORBITAB_settings', array() );
		if ( is_array( $accurateorbitab_saved ) && ! isset( $accurateorbitab_saved['accurateorbitab_from_email'] ) ) {
			$accurateorbitab_saved['accurateorbitab_from_name']  = get_bloginfo( 'name' );
			$accurateorbitab_saved['accurateorbitab_from_email'] = get_option( 'admin_email' );
			update_option( 'ACCURATEORBITAB_settings', $accurateorbitab_saved );
		}
		$accurateorbitab_orders_result = accurateorbitab_Order_Repository::accurateorbitab_install();
		if ( is_wp_error( $accurateorbitab_orders_result ) ) {
			return $accurateorbitab_orders_result; }
		self::accurateorbitab_form_defaults();
		self::accurateorbitab_slot_default();
		self::accurateorbitab_settings_defaults();
		return true;
	}

	/**
	 * Keep the default Note field and a required email address on existing sites.
	 *
	 * @return void Operation result.
	 */
	public static function accurateorbitab_form_defaults(): void {
		global $wpdb;
		$accurateorbitab_table = self::accurateorbitab_table( 'form_fields' );
		$wpdb->update(
			$accurateorbitab_table,
			array(
				'accurateorbitab_required' => 1,
				'accurateorbitab_type'     => 'text',
			),
			array(
				'accurateorbitab_key' => 'email',
			)
		);
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_key = %s', $accurateorbitab_table, 'terms' ) ) ) {
			$wpdb->insert(
				$accurateorbitab_table,
				array(
					'accurateorbitab_key'        => 'terms',
					'accurateorbitab_label'      => __( 'I agree with the terms & conditions', 'accurateorbit-appointment-booking' ),
					'accurateorbitab_type'       => 'checkbox',
					'accurateorbitab_required'   => 1,
					'accurateorbitab_sort_order' => 100,
					'accurateorbitab_visibility' => 'always',
					'accurateorbitab_is_default' => 0,
				)
			);
		}
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_key = %s', $accurateorbitab_table, 'note' ) ) ) {
			return;
		}
		$accurateorbitab_sort = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(accurateorbitab_sort_order), 0) + 1 FROM %i', $accurateorbitab_table ) );
		$wpdb->insert(
			$accurateorbitab_table,
			array(
				'accurateorbitab_key'        => 'note',
				'accurateorbitab_label'      => __( 'Note', 'accurateorbit-appointment-booking' ),
				'accurateorbitab_type'       => 'textarea',
				'accurateorbitab_required'   => 0,
				'accurateorbitab_sort_order' => max( 1, $accurateorbitab_sort ),
				'accurateorbitab_visibility' => 'always',
				'accurateorbitab_is_default' => 1,
			)
		);
	}

	/**
	 * Select As Per Service Duration once, replacing the previous 15-minute default.
	 *
	 * @return void Operation result.
	 */
	public static function accurateorbitab_slot_default(): void {
		if ( get_option( 'ACCURATEORBITAB_slot_duration_default' ) ) {
			return;
		}
		$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
		if ( is_array( $accurateorbitab_settings ) && 15 === (int) ( $accurateorbitab_settings['accurateorbitab_slot_step'] ?? 15 ) ) {
			$accurateorbitab_settings['accurateorbitab_slot_step'] = 0;
			update_option( 'ACCURATEORBITAB_settings', $accurateorbitab_settings );
		}
		add_option( 'ACCURATEORBITAB_slot_duration_default', 1, '', false );
	}

	/**
	 * Fold the retired Customer Panel "Hide Cancel Button" switch into "Let customers cancel".
	 *
	 * Both switches controlled the same Cancel button. A site that hid the button keeps it hidden by
	 * turning customer cancellation off; the old key is then removed. Safe to run again.
	 *
	 * @return void
	 */
	public static function accurateorbitab_fold_cancel_setting(): void {
		$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
		if ( ! is_array( $accurateorbitab_settings ) || ! array_key_exists( 'accurateorbitab_hide_customer_cancel', $accurateorbitab_settings ) ) {
			return;
		}
		if ( ! empty( $accurateorbitab_settings['accurateorbitab_hide_customer_cancel'] ) ) {
			$accurateorbitab_settings['accurateorbitab_allow_cancel'] = false;
		}
		unset( $accurateorbitab_settings['accurateorbitab_hide_customer_cancel'] );
		update_option( 'ACCURATEORBITAB_settings', $accurateorbitab_settings );
	}

	/**
	 * Add every missing general, booking form and mail setting with its default value.
	 *
	 * Existing values are never changed. Runs on install and in versioned upgrades, so settings added in
	 * a new release appear on sites that update.
	 *
	 * @return void
	 */
	public static function accurateorbitab_settings_defaults(): void {
		$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
		if ( ! is_array( $accurateorbitab_settings ) ) {
			return;
		}
		$accurateorbitab_defaults = array_merge( accurateorbitab_Validation::accurateorbitab_general_defaults(), accurateorbitab_Validation::accurateorbitab_booking_form_defaults(), accurateorbitab_Validation::accurateorbitab_mail_defaults() );
		$accurateorbitab_missing  = array_diff_key( $accurateorbitab_defaults, $accurateorbitab_settings );
		if ( $accurateorbitab_missing ) {
			update_option( 'ACCURATEORBITAB_settings', array_merge( $accurateorbitab_settings, $accurateorbitab_missing ) );
		}
	}
}
