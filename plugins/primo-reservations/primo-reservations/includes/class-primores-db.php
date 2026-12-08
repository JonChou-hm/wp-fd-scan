<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Primo keeps reservations in its own tables (no WordPress API exists for them); data is live and changes every few seconds at the host stand, so it is not cached.

/**
 * Data access for reservations and the floor plan. All queries are prepared, with table names passed as %i identifiers.
 */
class Primores_DB {

	const ACTIVE_STATUSES = array( 'booked', 'confirmed', 'arrived', 'seated' );
	const ALL_STATUSES    = array( 'booked', 'confirmed', 'arrived', 'seated', 'completed', 'cancelled', 'no_show' );
	// Starting tag list for new installs (Primores_Tags). Primo Reservations Pro adds a screen to edit it.
	const TAGS            = array( 'VIP', 'Birthday', 'Anniversary', 'Special occasion', 'Business', 'Allergy', 'High chair', 'Wheelchair', 'Regular', 'Outdoor pref' );


	/* ---------------- Reservations ---------------- */

	public static function format_reservation( $row ) {
		if ( ! $row ) {
			return null;
		}
		return array(
			'id'           => (int) $row->id,
			'code'         => $row->code,
			'date'         => $row->res_date,
			'time'         => substr( $row->res_time, 0, 5 ),
			'duration'     => (int) $row->duration,
			'party_size'   => (int) $row->party_size,
			'first_name'   => $row->first_name,
			'last_name'    => $row->last_name,
			'email'        => $row->email,
			'phone'        => $row->phone,
			'guest_notes'  => (string) $row->guest_notes,
			'staff_notes'  => (string) $row->staff_notes,
			'tags'         => array_values( array_filter( explode( ',', (string) $row->tags ) ) ),
			'table_ids'    => array_map( 'intval', array_values( array_filter( explode( ',', (string) $row->table_ids ) ) ) ),
			'status'       => $row->status,
			'source'       => $row->source,
			'event_id'     => (int) $row->event_id,
			'guest_id'     => (int) ( $row->guest_id ?? 0 ),
			'opt_in'       => (bool) ( $row->marketing_opt_in ?? 0 ),
			'imported'     => ! empty( $row->import_batch ),
			'space'        => (string) ( $row->space ?? '' ),
			'space_name'   => ! empty( $row->space ) ? (string) apply_filters( 'primores_space_name', (string) $row->space, (string) $row->space ) : '',
			'package_name' => (string) ( $row->package_name ?? '' ),
			'package_price' => (float) ( $row->package_price ?? 0 ),
			'request_id'   => (int) ( $row->request_id ?? 0 ),
			'created_at'   => $row->created_at,
			'arrived_at'   => $row->arrived_at,
			'seated_at'    => $row->seated_at,
			'completed_at' => $row->completed_at,
		);
	}

	public static function get_reservation( $id ) {
		global $wpdb;
		$t = Primores_Install::table( 'reservations' );
		return self::format_reservation( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $t, $id ) ) );
	}

	public static function get_reservation_by_code( $code ) {
		global $wpdb;
		$t = Primores_Install::table( 'reservations' );
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE code = %s', $t, $code ) );
	}

	/** Reservations for a date. $statuses null = all. */
	public static function reservations_for_date( $date, $statuses = null ) {
		global $wpdb;
		$t    = Primores_Install::table( 'reservations' );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE res_date = %s ORDER BY res_time ASC, id ASC', $t, $date ) );
		if ( is_array( $statuses ) && $statuses ) {
			// One day's bookings is a small set, so status filtering happens here rather than in SQL.
			$rows = array_filter( $rows, function ( $r ) use ( $statuses ) {
				return in_array( $r->status, $statuses, true );
			} );
		}
		return array_values( array_map( array( __CLASS__, 'format_reservation' ), $rows ) );
	}

	public static function search_reservations( $q, $limit = 30 ) {
		global $wpdb;
		$t    = Primores_Install::table( 'reservations' );
		$like = '%' . $wpdb->esc_like( $q ) . '%';
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM %i WHERE first_name LIKE %s OR last_name LIKE %s OR phone LIKE %s OR email LIKE %s OR code LIKE %s
			 ORDER BY res_date DESC, res_time DESC LIMIT %d',
			$t, $like, $like, $like, $like, $like, $limit
		) );
		return array_map( array( __CLASS__, 'format_reservation' ), $rows );
	}

	/** Visit count for a guest (completed / seated / arrived), matched by email or phone. */
	public static function guest_visits( $email, $phone ) {
		global $wpdb;
		$t = Primores_Install::table( 'reservations' );
		if ( ! $email && ! $phone ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM %i WHERE status = 'completed' AND ( (email <> '' AND email = %s) OR (phone <> '' AND phone = %s) )",
			$t, $email, $phone
		) );
	}

	public static function generate_code() {
		$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		do {
			$code = '';
			for ( $i = 0; $i < 6; $i++ ) {
				$code .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
			}
		} while ( self::get_reservation_by_code( $code ) );
		return $code;
	}

	public static function token_hash( $token ) {
		return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}

	/**
	 * Clean incoming reservation fields. Returns array of DB columns (only those provided).
	 */
	public static function clean_fields( $data ) {
		$out = array();
		if ( isset( $data['date'] ) ) {
			$out['res_date'] = Primores_Settings::clean_date( $data['date'] );
		}
		if ( isset( $data['time'] ) ) {
			$t               = Primores_Settings::clean_time( $data['time'] );
			$out['res_time'] = $t ? $t . ':00' : '';
		}
		if ( isset( $data['party_size'] ) ) {
			$out['party_size'] = max( 1, min( 200, (int) $data['party_size'] ) );
		}
		if ( isset( $data['duration'] ) ) {
			$out['duration'] = max( 15, min( 600, (int) $data['duration'] ) );
		}
		foreach ( array( 'first_name', 'last_name', 'phone' ) as $k ) {
			if ( isset( $data[ $k ] ) ) {
				$out[ $k ] = mb_substr( sanitize_text_field( $data[ $k ] ), 0, 100 );
			}
		}
		if ( isset( $data['email'] ) ) {
			$out['email'] = sanitize_email( $data['email'] );
		}
		foreach ( array( 'guest_notes', 'staff_notes' ) as $k ) {
			if ( isset( $data[ $k ] ) ) {
				$out[ $k ] = mb_substr( sanitize_textarea_field( $data[ $k ] ), 0, 2000 );
			}
		}
		if ( isset( $data['tags'] ) ) {
			$tags        = is_array( $data['tags'] ) ? $data['tags'] : explode( ',', (string) $data['tags'] );
			$out['tags'] = implode( ',', Primores_Tags::filter( $tags ) );
		}
		if ( isset( $data['table_ids'] ) ) {
			$ids              = is_array( $data['table_ids'] ) ? $data['table_ids'] : explode( ',', (string) $data['table_ids'] );
			$ids              = array_unique( array_filter( array_map( 'absint', $ids ) ) );
			$out['table_ids'] = implode( ',', $ids );
		}
		if ( isset( $data['status'] ) && in_array( $data['status'], self::ALL_STATUSES, true ) ) {
			$out['status'] = $data['status'];
		}
		if ( isset( $data['source'] ) && in_array( $data['source'], array( 'online', 'phone', 'walkin', 'host' ), true ) ) {
			$out['source'] = $data['source'];
		}
		if ( isset( $data['event_id'] ) ) {
			$out['event_id'] = absint( $data['event_id'] );
		}
		if ( isset( $data['opt_in'] ) ) {
			$out['marketing_opt_in'] = empty( $data['opt_in'] ) ? 0 : 1;
		}
		return $out;
	}

	/** Insert. $fields = cleaned columns. Returns [id, token]. */
	public static function insert_reservation( $fields ) {
		global $wpdb;
		$now   = current_time( 'mysql' );
		$token = wp_generate_password( 32, false, false );
		$row   = array_merge( array(
			'code'        => self::generate_code(),
			'token_hash'  => self::token_hash( $token ),
			'duration'    => Primores_Settings::duration_for( (int) ( $fields['party_size'] ?? 2 ) ),
			'status'      => 'booked',
			'source'      => 'online',
			'guest_notes' => '',
			'staff_notes' => '',
			'created_by'  => get_current_user_id(),
			'created_at'  => $now,
			'updated_at'  => $now,
		), $fields );
		if ( 'seated' === $row['status'] ) {
			$row['seated_at'] = $now;
		}
		$wpdb->insert( Primores_Install::table( 'reservations' ), $row );
		$id = (int) $wpdb->insert_id;
		if ( $id ) {
			Primores_Guests::link_reservation( $id );
		}
		return array( $id, $token );
	}

	public static function update_reservation( $id, $fields ) {
		global $wpdb;
		$fields['updated_at'] = current_time( 'mysql' );
		$relink               = isset( $fields['email'] ) || isset( $fields['phone'] ) || ! empty( $fields['marketing_opt_in'] );
		if ( isset( $fields['status'] ) ) {
			$now = current_time( 'mysql' );
			$map = array( 'arrived' => 'arrived_at', 'seated' => 'seated_at', 'completed' => 'completed_at' );
			if ( isset( $map[ $fields['status'] ] ) ) {
				$fields[ $map[ $fields['status'] ] ] = $now;
			}
			if ( 'booked' === $fields['status'] || 'confirmed' === $fields['status'] ) {
				$fields['arrived_at'] = null;
				$fields['seated_at']  = null;
			}
		}
		$ok = false !== $wpdb->update( Primores_Install::table( 'reservations' ), $fields, array( 'id' => (int) $id ) );
		if ( $ok && $relink ) {
			Primores_Guests::link_reservation( (int) $id );
		}
		return $ok;
	}

	/* ---------------- Floor plan ---------------- */

	public static function get_areas() {
		global $wpdb;
		$t    = Primores_Install::table( 'areas' );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY sort_order ASC, id ASC', $t ) );
		return array_map( function ( $r ) {
			return array( 'id' => (int) $r->id, 'name' => $r->name, 'sort_order' => (int) $r->sort_order );
		}, $rows );
	}

	public static function get_tables( $active_only = true ) {
		global $wpdb;
		$t    = Primores_Install::table( 'tables' );
		$rows = $active_only
			? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE active = 1 ORDER BY id ASC', $t ) )
			: $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC', $t ) );
		return array_map( function ( $r ) {
			return array(
				'id' => (int) $r->id, 'area_id' => (int) $r->area_id, 'label' => $r->label,
				'min_seats' => (int) $r->min_seats, 'max_seats' => (int) $r->max_seats, 'shape' => $r->shape,
				'x' => (int) $r->pos_x, 'y' => (int) $r->pos_y, 'w' => (int) $r->width, 'h' => (int) $r->height,
				'online' => (bool) $r->bookable_online,
				'combinable' => (bool) $r->combinable,
			);
		}, $rows );
	}

	/**
	 * Save the whole floor plan in one go. Areas/tables missing from the payload are removed
	 * (tables are soft-deleted so old reservations keep their table labels).
	 * New items carry a temporary string id like "new-3"; returns the saved plan.
	 */
	public static function save_floorplan( $areas, $tables ) {
		global $wpdb;
		$ta = Primores_Install::table( 'areas' );
		$tt = Primores_Install::table( 'tables' );

		$area_map  = array(); // client id => db id
		$keep_area = array();
		foreach ( array_values( (array) $areas ) as $i => $a ) {
			$name = mb_substr( sanitize_text_field( $a['name'] ?? '' ), 0, 100 );
			if ( '' === $name ) {
				$name = 'Area ' . ( $i + 1 );
			}
			$cid = (string) ( $a['id'] ?? '' );
			if ( ctype_digit( $cid ) && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', $ta, $cid ) ) ) {
				$wpdb->update( $ta, array( 'name' => $name, 'sort_order' => $i ), array( 'id' => (int) $cid ) );
				$dbid = (int) $cid;
			} else {
				$wpdb->insert( $ta, array( 'name' => $name, 'sort_order' => $i ) );
				$dbid = (int) $wpdb->insert_id;
			}
			$area_map[ $cid ] = $dbid;
			$keep_area[]      = $dbid;
		}
		// Remove areas that are no longer on the plan.
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i', $ta ) ) as $existing ) {
			if ( ! in_array( (int) $existing, $keep_area, true ) ) {
				$wpdb->delete( $ta, array( 'id' => (int) $existing ) );
			}
		}

		$keep_table = array();
		foreach ( (array) $tables as $t ) {
			$area_cid = (string) ( $t['area_id'] ?? '' );
			if ( ! isset( $area_map[ $area_cid ] ) ) {
				continue;
			}
			$min   = max( 1, min( 100, (int) ( $t['min_seats'] ?? 1 ) ) );
			$max   = max( $min, min( 100, (int) ( $t['max_seats'] ?? 2 ) ) );
			$row   = array(
				'area_id'   => $area_map[ $area_cid ],
				'label'     => mb_substr( sanitize_text_field( $t['label'] ?? '' ), 0, 20 ),
				'min_seats' => $min,
				'max_seats' => $max,
				'shape'     => in_array( $t['shape'] ?? '', array( 'square', 'round', 'rect' ), true ) ? $t['shape'] : 'square',
				'pos_x'           => max( 0, min( 3000, (int) ( $t['x'] ?? 0 ) ) ),
				'pos_y'           => max( 0, min( 3000, (int) ( $t['y'] ?? 0 ) ) ),
				'width'           => max( 30, min( 400, (int) ( $t['w'] ?? 70 ) ) ),
				'height'          => max( 30, min( 400, (int) ( $t['h'] ?? 70 ) ) ),
				'bookable_online' => empty( $t['online'] ) ? 0 : 1,
				'combinable'      => isset( $t['combinable'] ) && ! $t['combinable'] ? 0 : 1,
				'active'    => 1,
			);
			$cid = (string) ( $t['id'] ?? '' );
			if ( ctype_digit( $cid ) && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', $tt, $cid ) ) ) {
				$wpdb->update( $tt, $row, array( 'id' => (int) $cid ) );
				$keep_table[] = (int) $cid;
			} else {
				$wpdb->insert( $tt, $row );
				$keep_table[] = (int) $wpdb->insert_id;
			}
		}
		// Soft-delete tables that were removed, so past reservations keep their table names.
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE active = 1', $tt ) ) as $existing ) {
			if ( ! in_array( (int) $existing, $keep_table, true ) ) {
				$wpdb->update( $tt, array( 'active' => 0 ), array( 'id' => (int) $existing ) );
			}
		}
		return array( 'areas' => self::get_areas(), 'tables' => self::get_tables() );
	}

	/** Label lookup including inactive tables (for history). */
	public static function table_labels() {
		$out = array();
		foreach ( self::get_tables( false ) as $t ) {
			$out[ $t['id'] ] = $t['label'];
		}
		return $out;
	}
}
