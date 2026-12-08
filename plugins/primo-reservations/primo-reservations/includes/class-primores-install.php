<?php
defined( 'ABSPATH' ) || exit;

/**
 * Database tables and capabilities.
 */
class Primores_Install {

	const CAP_HOST   = 'primores_host';     // Use the host stand: take, edit, seat reservations.
	const CAP_MANAGE = 'primores_manage';   // Settings, floor plan, guests.

	public static function activate() {
		self::migrate_legacy();
		self::create_tables();
		self::add_roles();
		Primores_Hoststand::add_rewrite();
		flush_rewrite_rules();
		if ( false === get_option( 'primores_settings' ) ) {
			add_option( 'primores_settings', Primores_Settings::defaults() );
		}
	}

	public static function deactivate() {
		flush_rewrite_rules();
	}

	public static function maybe_upgrade() {
		if ( self::migrate_legacy() ) {
			// The host stand address changed internally; rebuild permalinks once WordPress is ready.
			add_action( 'init', 'flush_rewrite_rules', 99 );
		}
		$from = (int) get_option( 'primores_db_version', 0 );
		if ( (string) $from !== PRIMORES_DB_VERSION ) {
			self::create_tables();
			self::add_roles();
			if ( $from > 0 && $from < 3 ) {
				Primores_Guests::backfill(); // Guests became real records in v0.3.
			}
		}
	}

	/**
	 * One-time move of data saved by development builds before 1.0, which used shorter
	 * storage names. Renames those tables, settings, import history and the host role so
	 * nothing is lost, and only reads the old names for this purpose. Returns true when
	 * something was moved.
	 */
	public static function migrate_legacy() {
		global $wpdb;
		$legacy = 'primo' . '_'; // Storage prefix of pre-1.0 builds.
		if ( false === get_option( $legacy . 'db_version' ) && false === get_option( $legacy . 'settings' ) ) {
			return false;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time move of the plugin's own tables.
		$exists = function ( $table ) use ( $wpdb ) {
			return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		};
		$empty = function ( $table ) use ( $wpdb ) {
			return 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		};
		$copy = array();
		foreach ( array( 'areas', 'tables', 'reservations', 'events', 'guests' ) as $name ) { // Add-ons move their own tables.
			$old = $wpdb->prefix . $legacy . $name;
			$new = self::table( $name );
			if ( ! $exists( $old ) ) {
				continue;
			}
			if ( $exists( $new ) && $empty( $new ) ) {
				$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $new ) ); // An empty table made before the move ran.
			}
			if ( ! $exists( $new ) ) {
				$quiet = $wpdb->suppress_errors( true );
				$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old, $new ) );
				$wpdb->suppress_errors( $quiet );
				if ( ! $exists( $new ) ) {
					$copy[ $old ] = $new; // Database without RENAME TABLE: copy the rows instead.
				}
			}
		}
		if ( $copy ) {
			self::create_tables();
			foreach ( $copy as $old => $new ) {
				$cols = array_values( array_intersect(
					$wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $old ) ),
					$wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $new ) )
				) );
				if ( ! $cols ) {
					continue;
				}
				$cols = array_flip( $cols );
				for ( $offset = 0; ; $offset += 500 ) {
					$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id LIMIT %d OFFSET %d', $old, 500, $offset ), ARRAY_A );
					if ( ! $rows ) {
						break;
					}
					foreach ( $rows as $row ) {
						$wpdb->insert( $new, array_intersect_key( $row, $cols ) );
					}
				}
				if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $old ) ) === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $new ) ) ) {
					$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $old ) );
				}
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

		$names = array( 'settings', 'email', 'tags', 'spaces', 'db_version', 'pro_db_version', 'import_index' );
		foreach ( (array) get_option( $legacy . 'import_index', array() ) as $batch ) {
			$names[] = 'import_' . sanitize_key( $batch );
		}
		foreach ( $names as $name ) {
			$value = get_option( $legacy . $name, null );
			if ( null !== $value ) {
				if ( false === get_option( 'primores_' . $name ) || in_array( $name, array( 'db_version', 'pro_db_version' ), true ) ) {
					update_option( 'primores_' . $name, $value, in_array( $name, array( 'settings', 'email', 'tags', 'spaces' ), true ) );
				}
				delete_option( $legacy . $name );
			}
		}

		self::add_roles();
		// Staff keep their assignment under the new name.
		$old_role = $legacy . 'host';
		if ( get_role( $old_role ) ) {
			foreach ( get_users( array( 'role' => $old_role, 'fields' => 'ID' ) ) as $user_id ) {
				$user = new WP_User( $user_id );
				$user->remove_role( $old_role );
				$user->add_role( 'primores_host' );
			}
			remove_role( $old_role );
		}
		foreach ( array( 'administrator', 'editor' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->remove_cap( $legacy . 'host' );
				$role->remove_cap( $legacy . 'manage' );
			}
		}
		return true;
	}

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'primores_' . $name;
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		$areas        = self::table( 'areas' );
		$tables       = self::table( 'tables' );
		$reservations = self::table( 'reservations' );
		$guests       = self::table( 'guests' );

		dbDelta( "CREATE TABLE $areas (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(100) NOT NULL DEFAULT '',
			sort_order int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id)
		) $c;" );

		dbDelta( "CREATE TABLE $tables (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			area_id bigint(20) unsigned NOT NULL DEFAULT 0,
			label varchar(20) NOT NULL DEFAULT '',
			min_seats smallint(5) unsigned NOT NULL DEFAULT 1,
			max_seats smallint(5) unsigned NOT NULL DEFAULT 2,
			shape varchar(10) NOT NULL DEFAULT 'square',
			pos_x int(11) NOT NULL DEFAULT 0,
			pos_y int(11) NOT NULL DEFAULT 0,
			width int(11) NOT NULL DEFAULT 70,
			height int(11) NOT NULL DEFAULT 70,
			bookable_online tinyint(1) NOT NULL DEFAULT 1,
			combinable tinyint(1) NOT NULL DEFAULT 1,
			active tinyint(1) NOT NULL DEFAULT 1,
			PRIMARY KEY  (id),
			KEY area_id (area_id)
		) $c;" );

		dbDelta( "CREATE TABLE $reservations (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			code varchar(12) NOT NULL DEFAULT '',
			token_hash varchar(64) NOT NULL DEFAULT '',
			res_date date NOT NULL,
			res_time time NOT NULL,
			duration smallint(5) unsigned NOT NULL DEFAULT 90,
			party_size smallint(5) unsigned NOT NULL DEFAULT 2,
			first_name varchar(100) NOT NULL DEFAULT '',
			last_name varchar(100) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(40) NOT NULL DEFAULT '',
			guest_notes text,
			staff_notes text,
			tags varchar(255) NOT NULL DEFAULT '',
			table_ids varchar(255) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'booked',
			source varchar(20) NOT NULL DEFAULT 'online',
			event_id bigint(20) unsigned NOT NULL DEFAULT 0,
			guest_id bigint(20) unsigned NOT NULL DEFAULT 0,
			marketing_opt_in tinyint(1) NOT NULL DEFAULT 0,
			import_batch varchar(20) NOT NULL DEFAULT '',
			external_ref varchar(64) NOT NULL DEFAULT '',
			space varchar(20) NOT NULL DEFAULT '',
			package_name varchar(150) NOT NULL DEFAULT '',
			package_price decimal(10,2) NOT NULL DEFAULT 0,
			request_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			arrived_at datetime DEFAULT NULL,
			seated_at datetime DEFAULT NULL,
			completed_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY code (code),
			KEY res_date (res_date),
			KEY status (status),
			KEY email (email),
			KEY guest_id (guest_id),
			KEY external_ref (external_ref),
			KEY import_batch (import_batch),
			KEY space (space)
		) $c;" );

		dbDelta( "CREATE TABLE $guests (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			first_name varchar(100) NOT NULL DEFAULT '',
			last_name varchar(100) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(40) NOT NULL DEFAULT '',
			phone_digits varchar(20) NOT NULL DEFAULT '',
			marketing_opt_in tinyint(1) NOT NULL DEFAULT 0,
			opt_in_at datetime DEFAULT NULL,
			opt_in_source varchar(20) NOT NULL DEFAULT '',
			tags varchar(255) NOT NULL DEFAULT '',
			notes text,
			prior_visits int(11) NOT NULL DEFAULT 0,
			import_batch varchar(20) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY email (email),
			KEY phone_digits (phone_digits)
		) $c;" );


		update_option( 'primores_db_version', PRIMORES_DB_VERSION );
	}

	/**
	 * Administrators run everything. Front-of-house staff get the "Host (Reservations)" role,
	 * which opens the host stand and nothing else in WordPress; editors can use it too.
	 */
	public static function add_roles() {
		if ( ! get_role( 'primores_host' ) ) {
			// Role names are stored untranslated; WordPress translates them for display.
			add_role( 'primores_host', 'Host (Reservations)', array( 'read' => true, self::CAP_HOST => true ) );
		}
		$role = get_role( 'administrator' );
		if ( $role ) {
			$role->add_cap( self::CAP_HOST );
			$role->add_cap( self::CAP_MANAGE );
		}
		$role = get_role( 'editor' );
		if ( $role ) {
			$role->add_cap( self::CAP_HOST );
		}
	}
}
