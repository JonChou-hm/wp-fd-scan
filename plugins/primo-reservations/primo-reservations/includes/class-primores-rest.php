<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Host stand endpoints read Primo's own tables and must return live data.

class Primores_REST {

	const NS = 'primores/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function can_host() {
		return current_user_can( Primores_Install::CAP_HOST );
	}

	public static function can_manage() {
		return current_user_can( Primores_Install::CAP_MANAGE );
	}

	/**
	 * Guest-facing routes (availability, booking, cancelling) are used by visitors who are not
	 * logged in, so they can't require a WordPress login or capability. They are protected
	 * instead by strict validation of every field, per-IP rate limits, and, for cancelling,
	 * the reservation's secret token (compared with hash_equals). They never expose table
	 * ids or other guests' details.
	 */
	public static function public_permission() {
		return true;
	}

	public static function routes() {
		$public = array( __CLASS__, 'public_permission' );
		$host   = array( __CLASS__, 'can_host' );
		$manage = array( __CLASS__, 'can_manage' );

		$date_arg  = array( 'required' => true, 'type' => 'string', 'validate_callback' => function ( $v ) {
			return '' !== Primores_Settings::clean_date( $v );
		} );
		$party_arg = array( 'required' => true, 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 );

		// ---- Public (guest booking) ----
		register_rest_route( self::NS, '/public/availability', array(
			'methods' => 'GET', 'permission_callback' => $public, 'callback' => array( __CLASS__, 'public_availability' ),
			'args' => array( 'date' => $date_arg, 'party' => $party_arg ),
		) );
		register_rest_route( self::NS, '/public/book', array(
			'methods' => 'POST', 'permission_callback' => $public, 'callback' => array( __CLASS__, 'public_book' ),
		) );
		register_rest_route( self::NS, '/public/cancel', array(
			'methods' => 'POST', 'permission_callback' => $public, 'callback' => array( __CLASS__, 'public_cancel' ),
		) );

		// ---- Host stand ----
		register_rest_route( self::NS, '/host/day', array(
			'methods' => 'GET', 'permission_callback' => $host, 'callback' => array( __CLASS__, 'host_day' ),
			'args' => array( 'date' => $date_arg ),
		) );
		register_rest_route( self::NS, '/host/availability', array(
			'methods' => 'GET', 'permission_callback' => $host, 'callback' => array( __CLASS__, 'host_availability' ),
			'args' => array( 'date' => $date_arg, 'party' => $party_arg ),
		) );
		register_rest_route( self::NS, '/host/month', array(
			'methods' => 'GET', 'permission_callback' => $host, 'callback' => array( __CLASS__, 'host_month' ),
			'args' => array( 'month' => array( 'required' => true, 'type' => 'string', 'pattern' => '^\\d{4}-(0[1-9]|1[0-2])$' ) ),
		) );
		register_rest_route( self::NS, '/host/suggest', array(
			'methods' => 'GET', 'permission_callback' => $host, 'callback' => array( __CLASS__, 'host_suggest' ),
			'args' => array( 'date' => $date_arg, 'party' => $party_arg ),
		) );
		register_rest_route( self::NS, '/host/search', array(
			'methods' => 'GET', 'permission_callback' => $host, 'callback' => array( __CLASS__, 'host_search' ),
		) );
		register_rest_route( self::NS, '/host/reservations', array(
			'methods' => 'POST', 'permission_callback' => $host, 'callback' => array( __CLASS__, 'host_create' ),
		) );
		register_rest_route( self::NS, '/host/reservations/(?P<id>\d+)', array(
			'methods' => 'POST', 'permission_callback' => $host, 'callback' => array( __CLASS__, 'host_update' ),
		) );
		register_rest_route( self::NS, '/host/reservations/(?P<id>\d+)/status', array(
			'methods' => 'POST', 'permission_callback' => $host, 'callback' => array( __CLASS__, 'host_status' ),
		) );
		register_rest_route( self::NS, '/host/reservations/(?P<id>\d+)/tags', array(
			'methods' => 'POST', 'permission_callback' => $host, 'callback' => array( __CLASS__, 'host_tags' ),
		) );

		// ---- Manager ----
		register_rest_route( self::NS, '/manage/floorplan', array(
			array( 'methods' => 'GET', 'permission_callback' => $manage, 'callback' => array( __CLASS__, 'get_floorplan' ) ),
			array( 'methods' => 'POST', 'permission_callback' => $manage, 'callback' => array( __CLASS__, 'save_floorplan' ) ),
		) );
	}

	/* =============== Public =============== */

	public static function public_availability( WP_REST_Request $req ) {
		$date  = Primores_Settings::clean_date( $req['date'] );
		$party = (int) $req['party'];
		$res   = Primores_Availability::slots( $date, $party, 'online' );
		// Never expose table ids publicly.
		$res['slots'] = array_map( function ( $s ) {
			return array( 'time' => $s['time'] );
		}, $res['slots'] );
		return rest_ensure_response( $res );
	}

	/** Simple per-IP rate limit. */
	private static function rate_limited( $bucket, $max, $seconds ) {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key = 'primores_rl_' . $bucket . '_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= $max ) {
			return true;
		}
		set_transient( $key, $n + 1, $seconds );
		return false;
	}

	private static function lock( $date ) {
		$name = 'primores_lock_' . str_replace( '-', '', $date );
		for ( $i = 0; $i < 20; $i++ ) {
			if ( add_option( $name, time(), '', 'no' ) ) {
				return $name;
			}
			if ( (int) get_option( $name ) < time() - 10 ) {
				delete_option( $name ); // Stale lock.
			}
			usleep( 150000 );
		}
		return false;
	}

	private static function unlock( $name ) {
		if ( $name ) {
			delete_option( $name );
		}
	}

	public static function public_book( WP_REST_Request $req ) {
		$p = $req->get_json_params() ?: $req->get_body_params();

		// Honeypot: real people never fill this hidden field.
		if ( ! empty( $p['website'] ) ) {
			return new WP_Error( 'hl_spam', __( 'Unable to book.', 'primo-reservations' ), array( 'status' => 400 ) );
		}
		if ( self::rate_limited( 'book', 8, HOUR_IN_SECONDS ) ) {
			return new WP_Error( 'hl_rate', __( 'Too many attempts. Please call us to book.', 'primo-reservations' ), array( 'status' => 429 ) );
		}

		$f = Primores_DB::clean_fields( array(
			'date'        => $p['date'] ?? '',
			'time'        => $p['time'] ?? '',
			'party_size'  => $p['party_size'] ?? 0,
			'first_name'  => $p['first_name'] ?? '',
			'last_name'   => $p['last_name'] ?? '',
			'email'       => $p['email'] ?? '',
			'phone'       => $p['phone'] ?? '',
			'guest_notes' => $p['guest_notes'] ?? '',
			'opt_in'      => Primores_Settings::get( 'optin_enabled' ) && ! empty( $p['opt_in'] ),
		) );

		$errors = array();
		if ( empty( $f['res_date'] ) || empty( $f['res_time'] ) ) {
			$errors[] = __( 'Please choose a date and time.', 'primo-reservations' );
		}
		if ( '' === $f['first_name'] || '' === $f['last_name'] ) {
			$errors[] = __( 'Please enter your first and last name.', 'primo-reservations' );
		}
		if ( ! is_email( $f['email'] ) ) {
			$errors[] = __( 'Please enter a valid email address.', 'primo-reservations' );
		}
		if ( strlen( preg_replace( '/\D/', '', $f['phone'] ) ) < 7 ) {
			$errors[] = __( 'Please enter a phone number.', 'primo-reservations' );
		}
		if ( $errors ) {
			return new WP_Error( 'hl_invalid', implode( ' ', $errors ), array( 'status' => 400 ) );
		}

		$time = substr( $f['res_time'], 0, 5 );
		$lock = self::lock( $f['res_date'] );
		$slot = Primores_Availability::check_online( $f['res_date'], $time, $f['party_size'] );
		if ( ! $slot ) {
			self::unlock( $lock );
			return new WP_Error( 'hl_taken', __( 'Sorry, that time is no longer available. Please choose another.', 'primo-reservations' ), array( 'status' => 409 ) );
		}
		$info = Primores_Availability::day_info( $f['res_date'] );
		$f['source']    = 'online';
		$f['status']    = 'booked';
		$f['table_ids'] = implode( ',', $slot['table_ids'] );
		$f['event_id']  = (int) $info['link_id'];
		list( $id, $token ) = Primores_DB::insert_reservation( $f );
		self::unlock( $lock );

		if ( ! $id ) {
			return new WP_Error( 'hl_db', __( 'Something went wrong. Please call us to book.', 'primo-reservations' ), array( 'status' => 500 ) );
		}
		$r = Primores_DB::get_reservation( $id );
		Primores_Emails::guest_confirmation( $r, $token );
		Primores_Emails::staff_notice( $r, 'new' );

		return rest_ensure_response( array(
			'code'       => $r['code'],
			'date'       => $r['date'],
			'time'       => $r['time'],
			'party_size' => $r['party_size'],
			'date_label' => Primores_Emails::nice_date( $r['date'] ),
			'time_label' => Primores_Emails::nice_time( $r['time'] ),
		) );
	}

	public static function public_cancel( WP_REST_Request $req ) {
		if ( self::rate_limited( 'cancel', 20, HOUR_IN_SECONDS ) ) {
			return new WP_Error( 'hl_rate', __( 'Too many attempts.', 'primo-reservations' ), array( 'status' => 429 ) );
		}
		$code  = strtoupper( sanitize_text_field( $req['code'] ?? '' ) );
		$token = sanitize_text_field( $req['token'] ?? '' );
		$row   = $code ? Primores_DB::get_reservation_by_code( $code ) : null;
		if ( ! $row || ! $token || ! hash_equals( $row->token_hash, Primores_DB::token_hash( $token ) ) ) {
			return new WP_Error( 'hl_notfound', __( 'Reservation not found.', 'primo-reservations' ), array( 'status' => 404 ) );
		}
		if ( ! in_array( $row->status, array( 'booked', 'confirmed' ), true ) ) {
			return new WP_Error( 'hl_state', __( 'This reservation can no longer be cancelled online.', 'primo-reservations' ), array( 'status' => 409 ) );
		}
		Primores_DB::update_reservation( $row->id, array( 'status' => 'cancelled' ) );
		$r = Primores_DB::get_reservation( $row->id );
		Primores_Emails::guest_cancelled( $r );
		Primores_Emails::staff_notice( $r, 'cancel' );
		return rest_ensure_response( array( 'cancelled' => true ) );
	}

	/* =============== Host stand =============== */

	/** Profile info per guest: previous visits, profile tags & notes, opt-in. */
	private static function guest_map( $reservations ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', wp_list_pluck( $reservations, 'guest_id' ) ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$rt  = Primores_Install::table( 'reservations' );
		$gt  = Primores_Install::table( 'guests' );
		$ph  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$out = array();
		// $ph is a generated list of %d placeholders, one per guest id; every value is still bound by prepare().
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $ph holds only %d placeholders; values are bound by prepare().
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, tags, notes, marketing_opt_in, prior_visits FROM %i WHERE id IN ($ph)", array_merge( array( $gt ), $ids ) ) ) as $g ) {
			$out[ (int) $g->id ] = array( 'visits' => 0, 'prior' => (int) $g->prior_visits, 'tags' => array_values( array_filter( explode( ',', (string) $g->tags ) ) ), 'notes' => (string) $g->notes, 'opt_in' => (bool) $g->marketing_opt_in );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $ph holds only %d placeholders; values are bound by prepare().
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT guest_id, COUNT(*) AS n FROM %i WHERE status = 'completed' AND guest_id IN ($ph) GROUP BY guest_id", array_merge( array( $rt ), $ids ) ) ) as $r ) {
			if ( isset( $out[ (int) $r->guest_id ] ) ) {
				$out[ (int) $r->guest_id ]['visits'] = (int) $r->n;
			}
		}
		return $out;
	}

	public static function host_day( WP_REST_Request $req ) {
		$date   = Primores_Settings::clean_date( $req['date'] );
		$res    = Primores_DB::reservations_for_date( $date );
		$guests = self::guest_map( $res );
		foreach ( $res as &$r ) {
			$g                    = $guests[ $r['guest_id'] ] ?? null;
			$r['visits']          = $g ? max( $g['prior'], max( 0, $g['visits'] - ( 'completed' === $r['status'] ? 1 : 0 ) ) ) : 0;
			$r['profile_tags']    = $g ? $g['tags'] : array();
			$r['profile_notes']   = $g ? $g['notes'] : '';
			$r['guest_opted_in']  = $g ? $g['opt_in'] : false;
		}
		unset( $r );
		$info = Primores_Availability::day_info( $date );
		$now  = current_datetime();
		/**
		 * Filters the host stand's data for one day before it is sent to the iPad.
		 * Add-ons can add their own keys, or extra fields to each reservation.
		 *
		 * @param array  $data The day: reservations, tables, areas, opening periods and notes.
		 * @param string $date The day, as Y-m-d.
		 */
		return rest_ensure_response( (array) apply_filters( 'primores_host_day', array(
			'date'         => $date,
			'date_label'   => Primores_Emails::nice_date( $date ),
			'today'        => $now->format( 'Y-m-d' ),
			'now'          => $now->format( 'H:i' ),
			'periods'      => $info['periods'],
			'closed'       => $info['closed'],
			'staff_notes'  => array_values( (array) $info['staff_notes'] ),
			'reservations' => $res,
			'areas'        => Primores_DB::get_areas(),
			'tables'       => Primores_DB::get_tables(),
			'labels'       => Primores_DB::table_labels(),
			'optinLabel'   => Primores_Settings::get( 'optin_enabled' ) ? Primores_Settings::optin_label() : '',
		), $date ) );
	}

	public static function host_availability( WP_REST_Request $req ) {
		$exclude = absint( $req['exclude'] ?? 0 );
		return rest_ensure_response( Primores_Availability::slots( Primores_Settings::clean_date( $req['date'] ), (int) $req['party'], 'host', $exclude ) );
	}

	/** Per-day covers, closed days and labels for the host stand calendar. */
	public static function host_month( WP_REST_Request $req ) {
		global $wpdb;
		$ym    = sanitize_text_field( $req['month'] );
		$start = new DateTimeImmutable( $ym . '-01', wp_timezone() );
		$from  = $start->format( 'Y-m-d' );
		$to    = $start->format( 'Y-m-t' );
		$t     = Primores_Install::table( 'reservations' );
		$rows  = $wpdb->get_results( $wpdb->prepare(
			"SELECT res_date, SUM(party_size) AS covers, COUNT(*) AS parties FROM %i WHERE res_date BETWEEN %s AND %s AND status NOT IN ('cancelled','no_show') GROUP BY res_date",
			$t, $from, $to
		) );
		$hours = Primores_Settings::get( 'hours' );
		$days  = array();
		for ( $d = $start; $d->format( 'Y-m-d' ) <= $to; $d = $d->modify( '+1 day' ) ) {
			$days[ $d->format( 'Y-m-d' ) ] = array( 'covers' => 0, 'parties' => 0, 'closed' => empty( $hours[ (int) $d->format( 'w' ) ] ), 'label' => '' );
		}
		foreach ( $rows as $r ) {
			if ( isset( $days[ $r->res_date ] ) ) {
				$days[ $r->res_date ]['covers']  = (int) $r->covers;
				$days[ $r->res_date ]['parties'] = (int) $r->parties;
			}
		}
		// Add-ons can mark days closed or open and add a label (shown as a dot with a tooltip).
		$days = (array) apply_filters( 'primores_calendar_days', $days, $from, $to );
		return rest_ensure_response( array( 'month' => $ym, 'days' => $days ) );
	}

	public static function host_suggest( WP_REST_Request $req ) {
		$ids    = Primores_Availability::suggest_now( Primores_Settings::clean_date( $req['date'] ), (int) $req['party'], absint( $req['exclude'] ?? 0 ) );
		$labels = Primores_DB::table_labels();
		return rest_ensure_response( array(
			'table_ids' => $ids,
			'label'     => implode( '+', array_map( function ( $id ) use ( $labels ) {
				return $labels[ $id ] ?? $id;
			}, $ids ) ),
		) );
	}

	public static function host_search( WP_REST_Request $req ) {
		$q = sanitize_text_field( $req['q'] ?? '' );
		if ( mb_strlen( $q ) < 2 ) {
			return rest_ensure_response( array() );
		}
		return rest_ensure_response( Primores_DB::search_reservations( $q ) );
	}

	/** Warn (don't block) when a table is already used around this time. */
	private static function table_warnings( $r ) {
		if ( ! $r || empty( $r['table_ids'] ) || ! in_array( $r['status'], Primores_DB::ACTIVE_STATUSES, true ) ) {
			return array();
		}
		$labels = Primores_DB::table_labels();
		$start  = Primores_Availability::to_min( $r['time'] );
		$end    = $start + $r['duration'];
		$warn   = array();
		foreach ( Primores_DB::reservations_for_date( $r['date'], Primores_DB::ACTIVE_STATUSES ) as $o ) {
			if ( $o['id'] === $r['id'] ) {
				continue;
			}
			if ( $r['space'] && $r['space'] === $o['space'] && 'seats' === apply_filters( 'primores_space_mode', '', $r['space'] ) ) {
				continue; // Parties booked by the seat (e.g. a chef's counter) share tables on purpose.
			}
			$os = Primores_Availability::to_min( $o['time'] );
			$oe = $os + $o['duration'];
			$shared = array_intersect( $r['table_ids'], $o['table_ids'] );
			if ( $shared && $start < $oe && $os < $end ) {
				$names = array_map( function ( $id ) use ( $labels ) {
					return $labels[ $id ] ?? $id;
				}, $shared );
				/* translators: 1: table, 2: guest, 3: time */
				$warn[] = sprintf( __( 'Table %1$s overlaps with %2$s at %3$s.', 'primo-reservations' ), implode( '+', $names ), trim( $o['first_name'] . ' ' . $o['last_name'] ) ?: __( 'Walk-in', 'primo-reservations' ), Primores_Emails::nice_time( $o['time'] ) );
			}
		}
		return $warn;
	}

	public static function host_create( WP_REST_Request $req ) {
		$p = $req->get_json_params() ?: array();
		$f = Primores_DB::clean_fields( $p );

		$walkin = ! empty( $p['walkin'] );
		if ( $walkin ) {
			$now           = current_datetime();
			$f['res_date'] = $now->format( 'Y-m-d' );
			// Round down to 5 minutes.
			$m             = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
			$f['res_time'] = Primores_Availability::to_hhmm( $m - ( $m % 5 ) ) . ':00';
			$f['source']   = 'walkin';
			$f['status']   = 'seated';
		}
		if ( empty( $f['res_date'] ) || empty( $f['res_time'] ) || empty( $f['party_size'] ) ) {
			return new WP_Error( 'hl_invalid', __( 'Date, time and party size are required.', 'primo-reservations' ), array( 'status' => 400 ) );
		}
		if ( ! $walkin && '' === ( $f['first_name'] ?? '' ) && '' === ( $f['last_name'] ?? '' ) ) {
			return new WP_Error( 'hl_invalid', __( 'Please enter a guest name.', 'primo-reservations' ), array( 'status' => 400 ) );
		}
		$f['source'] = $f['source'] ?? 'phone';
		$f['status'] = $f['status'] ?? 'booked';

		$time = substr( $f['res_time'], 0, 5 );
		if ( empty( $f['table_ids'] ) && ! $walkin ) {
			// Auto-assign the best free table (any table, not just online ones).
			$res    = Primores_DB::reservations_for_date( $f['res_date'], Primores_DB::ACTIVE_STATUSES );
			$tids   = Primores_Availability::find_tables( $time, $f['party_size'], $f['duration'] ?? Primores_Settings::duration_for( $f['party_size'] ), $res, Primores_DB::get_tables(), false );
			$f['table_ids'] = implode( ',', $tids );
		}
		$info          = Primores_Availability::day_info( $f['res_date'] );
		$f['event_id'] = (int) $info['link_id'];

		list( $id, $token ) = Primores_DB::insert_reservation( $f );
		if ( ! $id ) {
			return new WP_Error( 'hl_db', __( 'Could not save the reservation.', 'primo-reservations' ), array( 'status' => 500 ) );
		}
		$r = Primores_DB::get_reservation( $id );
		if ( ! empty( $p['send_email'] ) && ! $walkin ) {
			Primores_Emails::guest_confirmation( $r, $token );
		}
		return rest_ensure_response( array( 'reservation' => $r, 'warnings' => self::table_warnings( $r ) ) );
	}

	public static function host_update( WP_REST_Request $req ) {
		$id  = (int) $req['id'];
		$old = Primores_DB::get_reservation( $id );
		if ( ! $old ) {
			return new WP_Error( 'hl_notfound', __( 'Reservation not found.', 'primo-reservations' ), array( 'status' => 404 ) );
		}
		$p = $req->get_json_params() ?: array();
		unset( $p['status'], $p['source'] ); // Status changes go through /status.
		$f = Primores_DB::clean_fields( $p );
		if ( array_key_exists( 'res_date', $f ) && ! $f['res_date'] ) {
			unset( $f['res_date'] );
		}
		if ( array_key_exists( 'res_time', $f ) && ! $f['res_time'] ) {
			unset( $f['res_time'] );
		}
		if ( isset( $f['party_size'] ) && ! isset( $f['duration'] ) && $f['party_size'] !== $old['party_size'] && ! $old['space'] ) {
			$f['duration'] = Primores_Settings::duration_for( $f['party_size'] );
		}
		if ( isset( $f['res_date'] ) && $f['res_date'] !== $old['date'] ) {
			$info          = Primores_Availability::day_info( $f['res_date'] );
			$f['event_id'] = (int) $info['link_id'];
		}
		Primores_DB::update_reservation( $id, $f );
		$r = Primores_DB::get_reservation( $id );
		return rest_ensure_response( array( 'reservation' => $r, 'warnings' => self::table_warnings( $r ) ) );
	}

	public static function host_status( WP_REST_Request $req ) {
		$id  = (int) $req['id'];
		$old = Primores_DB::get_reservation( $id );
		if ( ! $old ) {
			return new WP_Error( 'hl_notfound', __( 'Reservation not found.', 'primo-reservations' ), array( 'status' => 404 ) );
		}
		$p      = $req->get_json_params() ?: array();
		$status = sanitize_key( $p['status'] ?? '' );
		if ( ! in_array( $status, Primores_DB::ALL_STATUSES, true ) ) {
			return new WP_Error( 'hl_invalid', __( 'Unknown status.', 'primo-reservations' ), array( 'status' => 400 ) );
		}
		$f = array( 'status' => $status );
		if ( isset( $p['table_ids'] ) ) {
			$f = array_merge( $f, Primores_DB::clean_fields( array( 'table_ids' => $p['table_ids'] ) ) );
		}
		Primores_DB::update_reservation( $id, $f );
		$r = Primores_DB::get_reservation( $id );
		if ( 'cancelled' === $status && 'cancelled' !== $old['status'] && ! empty( $p['notify'] ) ) {
			Primores_Emails::guest_cancelled( $r );
		}
		return rest_ensure_response( array( 'reservation' => $r, 'warnings' => self::table_warnings( $r ) ) );
	}

	/**
	 * Add or remove tags from the host stand.
	 * "tags" are for this visit (any host). "profile_tags" stay on the guest for every visit (managers only).
	 */
	public static function host_tags( WP_REST_Request $req ) {
		global $wpdb;
		$id  = (int) $req['id'];
		$old = Primores_DB::get_reservation( $id );
		if ( ! $old ) {
			return new WP_Error( 'hl_notfound', __( 'Reservation not found.', 'primo-reservations' ), array( 'status' => 404 ) );
		}
		$p = $req->get_json_params() ?: array();
		if ( isset( $p['tags'] ) ) {
			Primores_DB::update_reservation( $id, Primores_DB::clean_fields( array( 'tags' => (array) $p['tags'] ) ) );
		}
		if ( isset( $p['profile_tags'] ) ) {
			if ( ! self::can_manage() ) {
				return new WP_Error( 'hl_forbidden', __( 'Only managers can change the tags saved on a guest profile.', 'primo-reservations' ), array( 'status' => 403 ) );
			}
			if ( empty( $old['guest_id'] ) ) {
				return new WP_Error( 'hl_invalid', __( 'This reservation has no guest profile.', 'primo-reservations' ), array( 'status' => 400 ) );
			}
			$tags = Primores_Tags::filter( (array) $p['profile_tags'] );
			$wpdb->update( Primores_Install::table( 'guests' ), array( 'tags' => implode( ',', $tags ) ), array( 'id' => (int) $old['guest_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single-row write to the plugin's own table.
		}
		$r = Primores_DB::get_reservation( $id );
		$g = self::guest_map( array( $r ) );
		$r['profile_tags'] = isset( $g[ $r['guest_id'] ] ) ? $g[ $r['guest_id'] ]['tags'] : array();
		return rest_ensure_response( array( 'reservation' => $r ) );
	}

	/* =============== Manager =============== */

	public static function get_floorplan() {
		return rest_ensure_response( array( 'areas' => Primores_DB::get_areas(), 'tables' => Primores_DB::get_tables() ) );
	}

	public static function save_floorplan( WP_REST_Request $req ) {
		$p = $req->get_json_params() ?: array();
		return rest_ensure_response( Primores_DB::save_floorplan( $p['areas'] ?? array(), $p['tables'] ?? array() ) );
	}
}
