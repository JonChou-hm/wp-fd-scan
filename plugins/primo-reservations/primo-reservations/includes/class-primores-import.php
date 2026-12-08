<?php
defined( 'ABSPATH' ) || exit;

/**
 * Import reservations and guests from OpenTable (or any spreadsheet export).
 *
 * Flow: upload CSV → columns matched automatically (adjustable) → test run shows exactly
 * what will happen → import runs in small chunks → every import can be undone.
 *
 * - Reservations are matched to guests the same way as everywhere else (email, then phone).
 * - Re-importing the same file never creates duplicates (OpenTable confirmation # when the
 *   file has one, otherwise date + time + name + phone).
 * - No confirmation emails are ever sent for imported bookings.
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Imports write to and read from Primo's own tables; duplicate checks must see live data.

class Primores_Import {

	const CHUNK = 200;

	/** Primo field => [label, header names it is usually called]. Order matters for detection. */
	public static function fields() {
		return array(
			'date'           => array( __( 'Reservation date', 'primo-reservations' ), array( 'visit date', 'reservation date', 'res date', 'date', 'booking date' ) ),
			'time'           => array( __( 'Reservation time', 'primo-reservations' ), array( 'visit time', 'reservation time', 'res time', 'time' ) ),
			'full_name'      => array( __( 'Guest name (first + last together)', 'primo-reservations' ), array( 'guest name', 'name', 'full name', 'diner name', 'guest' ) ),
			'first_name'     => array( __( 'First name', 'primo-reservations' ), array( 'first name', 'firstname', 'given name', 'guest first name' ) ),
			'last_name'      => array( __( 'Last name', 'primo-reservations' ), array( 'last name', 'lastname', 'surname', 'family name', 'guest last name' ) ),
			'email'          => array( __( 'Email', 'primo-reservations' ), array( 'email', 'e-mail', 'email address', 'guest email', 'e mail' ) ),
			'phone'          => array( __( 'Phone', 'primo-reservations' ), array( 'phone number', 'phone', 'mobile', 'mobile phone', 'cell', 'cell phone', 'guest phone', 'primary phone' ) ),
			'party'          => array( __( 'Party size', 'primo-reservations' ), array( 'size', 'party size', 'covers', 'party', 'guests', 'number of guests' ) ),
			'status'         => array( __( 'Status', 'primo-reservations' ), array( 'status', 'reservation status', 'visit status' ) ),
			'table'          => array( __( 'Table(s)', 'primo-reservations' ), array( 'table', 'tables', 'table number', 'table name' ) ),
			'source'         => array( __( 'Booked via', 'primo-reservations' ), array( 'source', 'booking source', 'channel', 'origin', 'booked via' ) ),
			'experience'     => array( __( 'Experience / event', 'primo-reservations' ), array( 'experience title', 'experience', 'event', 'event name' ) ),
			'guest_requests' => array( __( 'Guest requests', 'primo-reservations' ), array( 'guest requests', 'special requests', 'requests', 'guest request' ) ),
			'visit_notes'    => array( __( 'Visit notes (staff)', 'primo-reservations' ), array( 'visit notes', 'reservation notes', 'reservation note', 'visit note' ) ),
			'res_tags'       => array( __( 'Reservation tags', 'primo-reservations' ), array( 'reservation tags', 'visit tags' ) ),
			'guest_tags'     => array( __( 'Guest profile tags', 'primo-reservations' ), array( 'guest tags', 'tags', 'profile tags' ) ),
			'guest_notes'    => array( __( 'Guest profile notes', 'primo-reservations' ), array( 'guest notes', 'profile notes', 'notes', 'guest note' ) ),
			'visits'         => array( __( 'Completed visits (count)', 'primo-reservations' ), array( 'completed visits', 'total visits', 'visits', 'visit count', 'number of visits' ) ),
			'opt_in'         => array( __( 'Marketing opt-in (yes/no)', 'primo-reservations' ), array( 'email opt in', 'email opt-in', 'marketing opt in', 'marketing opt-in', 'restaurant marketing opt in', 'opted in', 'opt in', 'opt-in', 'email subscription', 'subscribed', 'accepts marketing', 'restaurant email opt in' ) ),
			'confirmation'   => array( __( 'Confirmation #', 'primo-reservations' ), array( 'confirmation number', 'confirmation #', 'confirmation', 'conf #', 'conf number', 'reservation id', 'reservation number' ) ),
		);
	}

	/** OpenTable status words → Primo status. "future" statuses depend on the date. */
	private static function default_status( $v ) {
		$v = strtolower( trim( $v ) );
		$map = array(
			'completed' => array( 'done', 'finished', 'completed', 'paid', 'check dropped', 'bussing needed', 'seated', 'partially seated', 'arrived', 'partially arrived', 'appetizer', 'appetizers', 'entree', 'entrée', 'entrees', 'dessert', 'main course', 'left' ),
			'cancelled' => array( 'cancelled', 'canceled', 'cancelled by guest', 'cancelled by restaurant', 'canceled by guest', 'canceled by restaurant', 'cancellation', 'cxl' ),
			'no_show'   => array( 'no show', 'no-show', 'noshow', 'no shows' ),
			'confirmed' => array( 'confirmed', 'reconfirmed', 'confirmed by guest' ),
		);
		foreach ( $map as $st => $words ) {
			if ( in_array( $v, $words, true ) ) {
				return $st;
			}
		}
		return 'booked'; // Not confirmed, left message, pending, requested, blank…
	}

	private static function default_source( $v ) {
		$v = strtolower( trim( $v ) );
		if ( false !== strpos( $v, 'walk' ) ) {
			return 'walkin';
		}
		if ( false !== strpos( $v, 'phone' ) || false !== strpos( $v, 'in-house' ) || false !== strpos( $v, 'in house' ) ) {
			return 'phone';
		}
		return 'online'; // "OpenTable Network", "Your Network" (your website widget), Google, etc.
	}

	/** OpenTable tag wording → Primo tag. Anything else is kept as text in the notes. */
	private static function map_tag( $t ) {
		$k   = strtolower( trim( $t ) );
		$map = array(
			'vip' => 'VIP', 'birthday' => 'Birthday', 'anniversary' => 'Anniversary',
			'special occasion' => 'Special occasion', 'celebration' => 'Special occasion', 'date night' => 'Special occasion',
			'business meal' => 'Business', 'business' => 'Business',
			'allergy' => 'Allergy', 'food allergy' => 'Allergy', 'allergies' => 'Allergy', 'gluten free' => 'Allergy', 'dietary restriction' => 'Allergy', 'dietary restrictions' => 'Allergy',
			'high chair' => 'High chair', 'highchair' => 'High chair', 'booster' => 'High chair', 'booster seat' => 'High chair',
			'wheelchair' => 'Wheelchair', 'wheelchair access' => 'Wheelchair', 'accessible' => 'Wheelchair', 'ada' => 'Wheelchair',
			'regular' => 'Regular', 'frequent diner' => 'Regular', 'regular guest' => 'Regular',
			'outdoor' => 'Outdoor pref', 'patio' => 'Outdoor pref', 'outdoor seating' => 'Outdoor pref',
		);
		// A tag with the same name in your Tags list wins; otherwise use the usual OpenTable wording, if that tag still exists.
		return Primores_Tags::find( $k ) ?: Primores_Tags::find( $map[ $k ] ?? '' );
	}

	public static function init() {
		add_action( 'admin_post_primores_import_upload', array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_primores_import_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_primores_import_undo', array( __CLASS__, 'handle_undo' ) );
		add_action( 'admin_post_primores_import_discard', array( __CLASS__, 'handle_discard' ) );
		add_action( 'rest_api_init', function () {
			register_rest_route( Primores_REST::NS, '/manage/import/(?P<id>[a-z0-9]+)/run', array(
				'methods'             => 'POST',
				'permission_callback' => array( 'Primores_REST', 'can_manage' ),
				'callback'            => array( __CLASS__, 'rest_run' ),
			) );
		} );
	}

	/* =========================================================
	 * Batch records (one small option per import; no row data)
	 * ======================================================= */

	private static function index() {
		$i = get_option( 'primores_import_index', array() );
		return is_array( $i ) ? $i : array();
	}

	public static function get_batch( $id ) {
		if ( ! preg_match( '/^[a-z0-9]{6,20}$/', (string) $id ) ) {
			return null;
		}
		$b = get_option( 'primores_import_' . $id );
		return is_array( $b ) ? $b : null;
	}

	private static function save_batch( $b ) {
		update_option( 'primores_import_' . $b['id'], $b, false );
		$idx = self::index();
		if ( ! in_array( $b['id'], $idx, true ) ) {
			array_unshift( $idx, $b['id'] );
			update_option( 'primores_import_index', $idx, false );
		}
	}

	private static function dir() {
		$u   = wp_upload_dir();
		$dir = trailingslashit( $u['basedir'] ) . 'primores-private';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! Primores_Files::exists( $dir . '/.htaccess' ) ) {
			Primores_Files::put( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
			Primores_Files::put( $dir . '/index.php', "<?php // Silence.\n" );
		}
		return $dir;
	}

	private static function file_path( $b ) {
		return self::dir() . '/' . basename( $b['file'] );
	}

	private static function delete_file( $b ) {
		$p = self::file_path( $b );
		if ( $b['file'] && Primores_Files::exists( $p ) ) {
			wp_delete_file( $p );
		}
	}

	/* =========================================================
	 * CSV reading
	 * ======================================================= */

	/** Returns [headers[], rows[][]] with UTF-8 text, any delimiter. */
	public static function read_csv( $path ) {
		$raw = Primores_Files::get( $path );
		if ( false === $raw || '' === $raw ) {
			return array( array(), array() );
		}
		if ( "\xFF\xFE" === substr( $raw, 0, 2 ) || "\xFE\xFF" === substr( $raw, 0, 2 ) ) {
			$raw = mb_convert_encoding( substr( $raw, 2 ), 'UTF-8', "\xFF\xFE" === substr( $raw, 0, 2 ) ? 'UTF-16LE' : 'UTF-16BE' );
		} elseif ( "\xEF\xBB\xBF" === substr( $raw, 0, 3 ) ) {
			$raw = substr( $raw, 3 );
		} elseif ( ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			$raw = mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252' );
		}
		$headers = array();
		$rows    = array();
		foreach ( Primores_CSV::parse( $raw ) as $r ) {
			if ( ! $headers ) {
				$headers = array_map( function ( $h ) {
					return trim( (string) $h );
				}, $r );
				continue;
			}
			if ( 1 === count( $r ) && '' === trim( (string) $r[0] ) ) {
				continue; // Blank line.
			}
			$rows[] = $r;
		}
		return array( $headers, $rows );
	}

	private static function norm( $s ) {
		return trim( preg_replace( '/\s+/', ' ', preg_replace( '/[^a-z0-9#\-]+/', ' ', strtolower( (string) $s ) ) ) );
	}

	/** Match file headers to Primo fields. Returns field => column index (or -1). */
	public static function detect( $headers ) {
		$norm = array_map( array( __CLASS__, 'norm' ), $headers );
		$used = array();
		$map  = array();
		foreach ( self::fields() as $key => $f ) {
			$map[ $key ] = -1;
			foreach ( $f[1] as $syn ) {
				$i = array_search( self::norm( $syn ), $norm, true );
				if ( false !== $i && ! isset( $used[ $i ] ) ) {
					$map[ $key ] = $i;
					$used[ $i ]  = true;
					break;
				}
			}
		}
		// A full-name column only makes sense when first/last aren't there.
		if ( $map['first_name'] >= 0 && $map['last_name'] >= 0 ) {
			$map['full_name'] = -1;
		}
		return $map;
	}

	/* =========================================================
	 * Value parsing
	 * ======================================================= */

	public static function parse_date( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return '';
		}
		if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})/', $v, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return sprintf( '%04d-%02d-%02d', $m[1], $m[2], $m[3] );
		}
		if ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{2,4})#', $v, $m ) ) {
			$y = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];
			if ( checkdate( (int) $m[1], (int) $m[2], $y ) ) {
				return sprintf( '%04d-%02d-%02d', $y, $m[1], $m[2] ); // US month/day.
			}
		}
		$ts = strtotime( $v );
		return $ts ? gmdate( 'Y-m-d', $ts ) : '';
	}

	public static function parse_time( $v ) {
		$v = strtolower( trim( (string) $v ) );
		if ( preg_match( '/(\d{1,2})(?::(\d{2}))?(?::\d{2})?\s*([ap])\.?m?\.?/', $v, $m ) ) {
			$h = (int) $m[1] % 12 + ( 'p' === $m[3] ? 12 : 0 );
			return sprintf( '%02d:%02d', $h, (int) ( $m[2] ?? 0 ) );
		}
		if ( preg_match( '/(\d{1,2}):(\d{2})/', $v, $m ) && (int) $m[1] < 24 ) {
			return sprintf( '%02d:%02d', $m[1], $m[2] );
		}
		return '';
	}

	public static function split_name( $full ) {
		$full = trim( preg_replace( '/\s+/', ' ', (string) $full ) );
		if ( false !== strpos( $full, ',' ) ) { // "Olson, Adam"
			list( $l, $f ) = array_map( 'trim', explode( ',', $full, 2 ) );
			return array( $f, $l );
		}
		$parts = explode( ' ', $full );
		$first = array_shift( $parts );
		return array( (string) $first, implode( ' ', $parts ) );
	}

	private static function yes( $v ) {
		$v = strtolower( trim( (string) $v ) );
		return in_array( $v, array( 'yes', 'y', 'true', '1', 'opted in', 'opt in', 'subscribed', 'x', '✓' ), true );
	}

	private static function split_list( $v ) {
		$v = trim( (string) $v, " []\t\n\r" );
		if ( '' === $v ) {
			return array();
		}
		return array_values( array_filter( array_map( function ( $x ) {
			return trim( $x, " \"'" );
		}, preg_split( '/[,;|]/', $v ) ) ) );
	}

	/* =========================================================
	 * Row processing (shared by test run and real run)
	 * ======================================================= */

	private static function cell( $row, $map, $key ) {
		$i = $map[ $key ] ?? -1;
		return ( $i >= 0 && isset( $row[ $i ] ) ) ? trim( (string) $row[ $i ] ) : '';
	}

	/**
	 * Turn one CSV row into what we'll save. Returns ['skip' => reason] or a plan array.
	 */
	public static function plan_row( $row, $b, $ctx ) {
		$map  = $b['map'];
		$c    = function ( $k ) use ( $row, $map ) {
			return self::cell( $row, $map, $k );
		};
		$first = $c( 'first_name' );
		$last  = $c( 'last_name' );
		if ( '' === $first && '' === $last && '' !== $c( 'full_name' ) ) {
			list( $first, $last ) = self::split_name( $c( 'full_name' ) );
		}
		$email = sanitize_email( $c( 'email' ) );
		$phone = mb_substr( sanitize_text_field( $c( 'phone' ) ), 0, 40 );

		$guest_tags  = array();
		$extra_notes = array();
		foreach ( self::split_list( $c( 'guest_tags' ) ) as $t ) {
			$m = self::map_tag( $t );
			if ( $m ) {
				$guest_tags[] = $m;
			} else {
				$extra_notes[] = $t;
			}
		}
		$guest = array(
			'first_name' => mb_substr( sanitize_text_field( $first ), 0, 100 ),
			'last_name'  => mb_substr( sanitize_text_field( $last ), 0, 100 ),
			'email'      => is_email( $email ) ? $email : '',
			'phone'      => $phone,
			'tags'       => array_unique( $guest_tags ),
			'notes'      => trim( sanitize_textarea_field( $c( 'guest_notes' ) ) . ( $extra_notes ? "\nOpenTable tags: " . implode( ', ', $extra_notes ) : '' ) ),
			'visits'     => max( 0, (int) $c( 'visits' ) ),
			'opt_in'     => $map['opt_in'] >= 0 && self::yes( $c( 'opt_in' ) ),
		);

		if ( 'guests' === $b['type'] ) {
			if ( '' === $guest['email'] && '' === Primores_Guests::digits( $phone ) ) {
				return array( 'skip' => 'no_contact' );
			}
			return array( 'guest' => $guest );
		}

		// ---- Reservation rows ----
		$date = self::parse_date( $c( 'date' ) );
		if ( ! $date ) {
			return array( 'skip' => 'bad_date' );
		}
		$time = self::parse_time( $c( 'time' ) );
		if ( ! $time ) {
			return array( 'skip' => 'bad_time' );
		}
		$party = (int) preg_replace( '/\D/', '', $c( 'party' ) );
		if ( $party < 1 || $party > 200 ) {
			return array( 'skip' => 'bad_party' );
		}
		$raw_status = $c( 'status' );
		$status     = $b['status_map'][ strtolower( $raw_status ) ] ?? self::default_status( $raw_status );
		if ( 'skip' === $status ) {
			return array( 'skip' => 'status_skipped' );
		}
		$future = $date >= $ctx['today'];
		if ( ! $future && in_array( $status, array( 'booked', 'confirmed' ), true ) ) {
			$status = $b['options']['past_open'] ?? 'completed';
			if ( 'skip' === $status ) {
				return array( 'skip' => 'past_open' );
			}
		}
		if ( $future && in_array( $status, array( 'completed', 'no_show' ), true ) ) {
			$status = 'booked'; // Can't have finished a meal that hasn't happened.
		}
		$raw_source = $c( 'source' );
		$source     = $b['source_map'][ strtolower( $raw_source ) ] ?? self::default_source( $raw_source );

		$res_tags = array();
		$unmapped = array();
		foreach ( self::split_list( $c( 'res_tags' ) ) as $t ) {
			$m = self::map_tag( $t );
			if ( $m ) {
				$res_tags[] = $m;
			} else {
				$unmapped[] = $t;
			}
		}

		// Tables by name.
		$table_ids = array();
		$missing   = array();
		foreach ( self::split_list( $c( 'table' ) ) as $lab ) {
			$k = strtolower( $lab );
			if ( isset( $ctx['tables'][ $k ] ) ) {
				$table_ids[] = $ctx['tables'][ $k ];
			} else {
				$missing[] = $lab;
			}
		}
		if ( $missing ) {
			$table_ids = array(); // Partial matches would seat a big party at half a table.
		}

		$staff = array();
		if ( '' !== $c( 'visit_notes' ) ) {
			$staff[] = sanitize_textarea_field( $c( 'visit_notes' ) );
		}
		if ( $unmapped ) {
			$staff[] = 'OpenTable tags: ' . implode( ', ', $unmapped );
		}
		if ( $missing ) {
			$staff[] = 'OpenTable table: ' . implode( '+', $missing );
		}
		$experience = sanitize_text_field( $c( 'experience' ) );

		$ref = $c( 'confirmation' );
		$ref = '' !== $ref
			? 'ot:' . substr( preg_replace( '/[^A-Za-z0-9\-]/', '', $ref ), 0, 40 )
			: 'h:' . substr( sha1( $date . '|' . $time . '|' . strtolower( $first . ' ' . $last ) . '|' . Primores_Guests::digits( $phone ) ), 0, 40 );

		return array(
			'guest'       => $guest,
			'reservation' => array(
				'res_date'    => $date,
				'res_time'    => $time . ':00',
				'party_size'  => $party,
				'duration'    => Primores_Settings::duration_for( $party ),
				'first_name'  => $guest['first_name'],
				'last_name'   => $guest['last_name'],
				'email'       => $guest['email'],
				'phone'       => $phone,
				'guest_notes' => mb_substr( sanitize_textarea_field( $c( 'guest_requests' ) ), 0, 2000 ),
				'staff_notes' => mb_substr( implode( "\n", $staff ), 0, 2000 ),
				'tags'        => implode( ',', array_unique( $res_tags ) ),
				'table_ids'   => implode( ',', $table_ids ),
				'status'      => $status,
				'source'      => $source,
				'external_ref' => $ref,
			),
			'future'      => $future,
			'missing'     => $missing,
			'experience'  => $experience,
			'raw_status'  => $raw_status,
			'raw_source'  => $raw_source,
		);
	}

	private static function context() {
		$tables = array();
		foreach ( Primores_DB::get_tables() as $t ) {
			$tables[ strtolower( trim( $t['label'] ) ) ] = $t['id'];
		}
		return array( 'today' => current_datetime()->format( 'Y-m-d' ), 'tables' => $tables );
	}

	private static function ref_exists( $ref ) {
		global $wpdb;
		$t = Primores_Install::table( 'reservations' );
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE external_ref = %s LIMIT 1', $t, $ref ) );
	}

	/* =========================================================
	 * Test run
	 * ======================================================= */

	public static function test_run( $b ) {
		list( , $rows ) = self::read_csv( self::file_path( $b ) );
		$ctx  = self::context();
		$s    = array(
			'rows' => count( $rows ), 'import' => 0, 'dupes' => 0, 'skip' => array(), 'future' => 0, 'past' => 0, 'covers' => 0,
			'statuses' => array(), 'sources' => array(), 'missing_tables' => array(), 'experiences' => array(),
			'new_guests' => 0, 'matched_guests' => 0, 'no_contact' => 0, 'opt_in' => 0, 'samples' => array(), 'replace' => 0,
			'first' => '', 'last' => '', 'closed_days' => array(),
		);
		$seen_refs  = array();
		$seen_guest = array();
		$replacing  = array();
		$closed     = array();
		if ( 'reservations' === $b['type'] && ! empty( $b['options']['replace_future'] ) ) {
			$replacing = array_flip( self::replaceable_refs( $b['id'] ) );
		}
		foreach ( $rows as $row ) {
			$p = self::plan_row( $row, $b, $ctx );
			if ( isset( $p['skip'] ) ) {
				$s['skip'][ $p['skip'] ] = ( $s['skip'][ $p['skip'] ] ?? 0 ) + 1;
				continue;
			}
			if ( isset( $p['reservation'] ) ) {
				$r = $p['reservation'];
				if ( isset( $seen_refs[ $r['external_ref'] ] ) || ( ! isset( $replacing[ $r['external_ref'] ] ) && self::ref_exists( $r['external_ref'] ) ) ) {
					$s['dupes']++;
					continue;
				}
				$seen_refs[ $r['external_ref'] ] = true;
				$s[ $p['future'] ? 'future' : 'past' ]++;
				$s['covers'] += $r['party_size'];
				$label = $p['raw_status'] . ' → ' . $r['status'];
				$s['statuses'][ $label ] = ( $s['statuses'][ $label ] ?? 0 ) + 1;
				$lab2 = ( '' === $p['raw_source'] ? '(blank)' : $p['raw_source'] ) . ' → ' . $r['source'];
				$s['sources'][ $lab2 ] = ( $s['sources'][ $lab2 ] ?? 0 ) + 1;
				foreach ( $p['missing'] as $m ) {
					$s['missing_tables'][ $m ] = ( $s['missing_tables'][ $m ] ?? 0 ) + 1;
				}
				if ( $p['experience'] ) {
					$k = $p['experience'] . '|' . $r['res_date'];
					$s['experiences'][ $k ] = ( $s['experiences'][ $k ] ?? 0 ) + 1;
				}
				if ( $p['future'] ) {
					if ( ! isset( $closed[ $r['res_date'] ] ) ) {
						$closed[ $r['res_date'] ] = Primores_Availability::day_info( $r['res_date'] )['closed'];
					}
					if ( $closed[ $r['res_date'] ] ) {
						$s['closed_days'][ $r['res_date'] ] = ( $s['closed_days'][ $r['res_date'] ] ?? 0 ) + 1;
					}
				}
				$s['first'] = ! $s['first'] || $r['res_date'] < $s['first'] ? $r['res_date'] : $s['first'];
				$s['last']  = $r['res_date'] > $s['last'] ? $r['res_date'] : $s['last'];
				if ( count( $s['samples'] ) < 8 ) {
					$s['samples'][] = $p;
				}
			}
			$g     = $p['guest'];
			$gkey  = $g['email'] ? strtolower( $g['email'] ) : Primores_Guests::digits( $g['phone'] );
			if ( ! $gkey ) {
				$s['no_contact']++;
			} elseif ( ! isset( $seen_guest[ $gkey ] ) ) {
				$seen_guest[ $gkey ] = true;
				if ( Primores_Guests::find_match( $g['email'], Primores_Guests::digits( $g['phone'] ) ) ) {
					$s['matched_guests']++;
				} else {
					$s['new_guests']++;
				}
				if ( $g['opt_in'] ) {
					$s['opt_in']++;
				}
			}
			$s['import']++;
		}
		if ( 'reservations' === $b['type'] && ! empty( $b['options']['replace_future'] ) ) {
			$s['replace'] = self::replaceable_count( $b['id'] );
		}
		return $s;
	}

	/*
	 * "Replaceable" = future bookings from an earlier import that nobody has touched in Primo
	 * (still booked/confirmed and never edited, so updated_at = created_at).
	 */
	private static function replaceable_refs( $batch_id ) {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare(
			"SELECT external_ref FROM %i WHERE import_batch <> '' AND import_batch <> %s AND res_date >= %s AND status IN ('booked','confirmed') AND updated_at = created_at",
			Primores_Install::table( 'reservations' ), $batch_id, current_datetime()->format( 'Y-m-d' )
		) );
	}

	private static function replaceable_count( $batch_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM %i WHERE import_batch <> '' AND import_batch <> %s AND res_date >= %s AND status IN ('booked','confirmed') AND updated_at = created_at",
			Primores_Install::table( 'reservations' ), $batch_id, current_datetime()->format( 'Y-m-d' )
		) );
	}

	private static function delete_replaceable( $batch_id ) {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare(
			"DELETE FROM %i WHERE import_batch <> '' AND import_batch <> %s AND res_date >= %s AND status IN ('booked','confirmed') AND updated_at = created_at",
			Primores_Install::table( 'reservations' ), $batch_id, current_datetime()->format( 'Y-m-d' )
		) );
	}

	/* =========================================================
	 * Real run (chunked)
	 * ======================================================= */

	/** Fill blanks / add tags, notes, visit count and opt-in on a guest profile. */
	private static function enrich_guest( $gid, $g, $batch_id, $created ) {
		global $wpdb;
		$gt  = Primores_Install::table( 'guests' );
		$cur = Primores_Guests::get( $gid );
		if ( ! $cur ) {
			return;
		}
		$row = array( 'updated_at' => current_time( 'mysql' ) );
		if ( $created ) {
			$row['import_batch'] = $batch_id;
		}
		$tags = array_unique( array_merge( $cur['tags'], $g['tags'] ) );
		if ( $tags !== $cur['tags'] ) {
			$row['tags'] = implode( ',', $tags );
		}
		if ( $g['notes'] && false === strpos( $cur['notes'], $g['notes'] ) ) {
			$row['notes'] = trim( $cur['notes'] . "\n" . $g['notes'] );
		}
		if ( $g['visits'] > (int) ( $cur['prior_visits'] ?? 0 ) ) {
			$row['prior_visits'] = $g['visits'];
		}
		if ( '' === $cur['email'] && $g['email'] && ! Primores_Guests::find_match( $g['email'], '', $gid ) ) {
			$row['email'] = $g['email'];
		}
		if ( '' === $cur['phone'] && Primores_Guests::digits( $g['phone'] ) ) {
			$row['phone']        = $g['phone'];
			$row['phone_digits'] = Primores_Guests::digits( $g['phone'] );
		}
		if ( $g['opt_in'] && ! $cur['marketing_opt_in'] ) {
			$row['marketing_opt_in'] = 1;
			$row['opt_in_at']        = current_time( 'mysql' );
			$row['opt_in_source']    = 'opentable';
		}
		$wpdb->update( $gt, $row, array( 'id' => $gid ) );
	}

	public static function run_chunk( $id, $offset ) {
		global $wpdb;
		$b = self::get_batch( $id );
		if ( ! $b || 'ready' !== $b['state'] && 'running' !== $b['state'] ) {
			return new WP_Error( 'hl_state', __( 'This import is not ready to run.', 'primo-reservations' ) );
		}
		list( , $rows ) = self::read_csv( self::file_path( $b ) );
		$ctx            = self::context();
		$rt             = Primores_Install::table( 'reservations' );
		$gt             = Primores_Install::table( 'guests' );
		$now            = current_time( 'mysql' );

		if ( 0 === $offset ) {
			$b['state']   = 'running';
			$b['result']  = array( 'reservations' => 0, 'guests_new' => 0, 'guests_updated' => 0, 'dupes' => 0, 'skipped' => 0, 'replaced' => 0, 'auto_tables' => 0 );
			$b['addons'] = array();
			if ( 'reservations' === $b['type'] && ! empty( $b['options']['replace_future'] ) ) {
				$b['result']['replaced'] = self::delete_replaceable( $b['id'] );
			}
		}
		$end = min( count( $rows ), $offset + self::CHUNK );
		for ( $i = $offset; $i < $end; $i++ ) {
			$p = self::plan_row( $rows[ $i ], $b, $ctx );
			if ( isset( $p['skip'] ) ) {
				$b['result']['skipped']++;
				continue;
			}
			$g      = $p['guest'];
			$digits = Primores_Guests::digits( $g['phone'] );

			if ( 'guests' === $b['type'] ) {
				$gid     = Primores_Guests::find_match( $g['email'], $digits );
				$created = false;
				if ( ! $gid ) {
					$wpdb->insert( $gt, array(
						'first_name' => $g['first_name'], 'last_name' => $g['last_name'], 'email' => $g['email'], 'phone' => $g['phone'],
						'phone_digits' => $digits, 'tags' => '', 'notes' => '', 'created_at' => $now, 'updated_at' => $now,
					) );
					$gid     = (int) $wpdb->insert_id;
					$created = true;
					$b['result']['guests_new']++;
				} else {
					$b['result']['guests_updated']++;
				}
				self::enrich_guest( $gid, $g, $b['id'], $created );
				continue;
			}

			$r = $p['reservation'];
			if ( self::ref_exists( $r['external_ref'] ) ) {
				$b['result']['dupes']++;
				continue;
			}
			if ( ! $r['table_ids'] && $p['future'] && ! empty( $b['options']['auto_tables'] ) && in_array( $r['status'], array( 'booked', 'confirmed' ), true ) ) {
				$res  = Primores_DB::reservations_for_date( $r['res_date'], Primores_DB::ACTIVE_STATUSES );
				$tids = Primores_Availability::find_tables( substr( $r['res_time'], 0, 5 ), $r['party_size'], $r['duration'], $res, Primores_DB::get_tables(), false );
				if ( $tids ) {
					$r['table_ids'] = implode( ',', $tids );
					$b['result']['auto_tables']++;
				}
			}
			$existing = Primores_Guests::find_match( $g['email'], $digits );
			$info          = Primores_Availability::day_info( $r['res_date'] );
			$r['event_id'] = (int) $info['link_id'];
			// Add-ons can link the OpenTable "Experience" to their own records (and keep notes in $b['addons']).
			do_action_ref_array( 'primores_import_row', array( &$r, $p, &$b ) );
			if ( $p['experience'] && ! $r['event_id'] ) {
				$r['staff_notes'] = trim( $r['staff_notes'] . "\nOpenTable experience: " . $p['experience'] );
			}
			$sit = $r['res_date'] . ' ' . $r['res_time'];
			$wpdb->insert( $rt, array_merge( $r, array(
				'code'         => Primores_DB::generate_code(),
				'token_hash'   => Primores_DB::token_hash( wp_generate_password( 32, false, false ) ),
				'guest_id'     => 0,
				'import_batch' => $b['id'],
				'created_by'   => get_current_user_id(),
				'created_at'   => $now,
				'updated_at'   => $now,
				'arrived_at'   => 'completed' === $r['status'] ? $sit : null,
				'seated_at'    => 'completed' === $r['status'] ? $sit : null,
				'completed_at' => null, // Real table time isn't in the export; leave it out of averages.
			) ) );
			$rid = (int) $wpdb->insert_id;
			if ( ! $rid ) {
				$b['result']['skipped']++;
				continue;
			}
			$b['result']['reservations']++;
			$gid = Primores_Guests::link_reservation( $rid );
			if ( $gid ) {
				self::enrich_guest( $gid, $g, $b['id'], ! $existing );
				$b['result'][ $existing ? 'guests_updated' : 'guests_new' ]++;
			}
		}
		$done = $end >= count( $rows );
		if ( $done ) {
			$b['state']       = 'imported';
			$b['imported_at'] = $now;
			self::delete_file( $b ); // The raw file isn't needed any more.
		}
		self::save_batch( $b );
		return array( 'next' => $end, 'total' => count( $rows ), 'done' => $done, 'result' => $b['result'] );
	}

	public static function rest_run( WP_REST_Request $req ) {
		$p   = $req->get_json_params() ?: array();
		$res = self::run_chunk( sanitize_key( $req['id'] ), max( 0, (int) ( $p['offset'] ?? 0 ) ) );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/** Remove everything an import added. */
	public static function undo( $id ) {
		global $wpdb;
		$b = self::get_batch( $id );
		if ( ! $b ) {
			return 0;
		}
		$rt = Primores_Install::table( 'reservations' );
		$gt = Primores_Install::table( 'guests' );
		$n  = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE import_batch = %s', $rt, $id ) );
		// Guests this import created and who have nothing else left.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE import_batch = %s AND id NOT IN (SELECT guest_id FROM %i WHERE guest_id > 0)', $gt, $id, $rt ) );
		do_action( 'primores_import_undone', $b );
		$b['state']    = 'undone';
		$b['undone_at'] = current_time( 'mysql' );
		self::delete_file( $b );
		self::save_batch( $b );
		return $n;
	}

	/* =========================================================
	 * Admin handlers
	 * ======================================================= */

	private static function require_manager() {
		if ( ! current_user_can( Primores_Install::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'Not allowed.', 'primo-reservations' ), 403 );
		}
	}

	private static function back( $args = array(), $error = '' ) {
		if ( $error ) {
			set_transient( 'primores_import_error_' . get_current_user_id(), $error, 60 );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=primores-import' ) ) );
		exit;
	}

	public static function handle_upload() {
		check_admin_referer( 'primores_import_upload' );
		self::require_manager();
		if ( empty( $_FILES['file']['name'] ) || ! empty( $_FILES['file']['error'] ) ) {
			self::back( array(), __( 'Upload failed. Please choose a CSV file.', 'primo-reservations' ) );
		}
		$original = sanitize_file_name( wp_unslash( $_FILES['file']['name'] ) );
		$size     = isset( $_FILES['file']['size'] ) ? (int) $_FILES['file']['size'] : 0;
		if ( $size > 30 * MB_IN_BYTES ) {
			self::back( array(), __( 'That file is larger than 30 MB. Split it into smaller date ranges and import each.', 'primo-reservations' ) );
		}
		$id   = strtolower( wp_generate_password( 10, false, false ) );
		$name = $id . '-' . wp_generate_password( 24, false, false ) . '.csv';
		$dir  = self::dir();

		// Store the upload in Primo's private folder under a random name, using WordPress's own upload handling.
		$to_private = function ( $u ) use ( $dir ) {
			$u['path']   = $dir;
			$u['subdir'] = '';
			$u['url']    = '';
			return $u;
		};
		add_filter( 'upload_dir', $to_private );
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$moved = wp_handle_upload(
			$_FILES['file'], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_handle_upload() validates the file array itself (type, size, upload origin).
			array(
				'test_form'                => false,
				'mimes'                    => array( 'csv' => 'text/csv', 'txt' => 'text/plain', 'tsv' => 'text/tsv' ),
				'unique_filename_callback' => function () use ( $name ) {
					return $name;
				},
			)
		);
		remove_filter( 'upload_dir', $to_private );
		if ( empty( $moved['file'] ) || ! empty( $moved['error'] ) ) {
			self::back( array(), ! empty( $moved['error'] ) ? $moved['error'] . ' ' . __( 'Please upload a .csv file (in Excel: File → Save As → CSV).', 'primo-reservations' ) : __( 'Could not save the file on the server.', 'primo-reservations' ) );
		}
		$name = basename( $moved['file'] );
		$dest = $moved['file'];
		list( $headers, $rows ) = self::read_csv( $dest );
		if ( ! $headers || ! $rows ) {
			wp_delete_file( $dest );
			self::back( array(), __( 'That file has no rows to import.', 'primo-reservations' ) );
		}
		$map  = self::detect( $headers );
		$type = $map['date'] >= 0 ? 'reservations' : 'guests';
		self::save_batch( array(
			'id'          => $id,
			'file'        => $name,
			'name'        => $original,
			'uploaded_at' => current_time( 'mysql' ),
			'user'        => get_current_user_id(),
			'type'        => $type,
			'headers'     => array_slice( $headers, 0, 200 ),
			'rows'        => count( $rows ),
			'map'         => $map,
			'status_map'  => array(),
			'source_map'  => array(),
			'options'     => (array) apply_filters( 'primores_import_default_options', array( 'past_open' => 'completed', 'auto_tables' => 1, 'replace_future' => 1 ) ),
			'state'       => 'mapping',
		) );
		self::back( array( 'batch' => $id ) );
	}

	public static function handle_save() {
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read only to build the object-bound nonce action, which is verified on the next line.
		check_admin_referer( 'primores_import_save_' . $id );
		self::require_manager();
		$b = self::get_batch( $id );
		if ( ! $b || in_array( $b['state'], array( 'imported', 'undone', 'running' ), true ) ) {
			self::back();
		}
		$n   = count( $b['headers'] );
		$map = array();
		foreach ( array_keys( self::fields() ) as $k ) {
			$v         = isset( $_POST['map'][ $k ] ) ? intval( $_POST['map'][ $k ] ) : -1;
			$map[ $k ] = $v >= 0 && $v < $n ? $v : -1;
		}
		$b['map']  = $map;
		$b['type'] = isset( $_POST['type'] ) && 'guests' === sanitize_key( wp_unslash( $_POST['type'] ) ) ? 'guests' : 'reservations';
		$ok_status = array( 'completed', 'cancelled', 'no_show', 'booked', 'confirmed', 'skip' );
		$ok_source = array( 'online', 'phone', 'walkin', 'host' );
		$b['status_map'] = array();
		$posted = isset( $_POST['status_map'] ) ? map_deep( wp_unslash( (array) $_POST['status_map'] ), 'sanitize_text_field' ) : array();
		foreach ( $posted as $k => $v ) {
			$v = sanitize_key( $v );
			if ( in_array( $v, $ok_status, true ) ) {
				$b['status_map'][ strtolower( sanitize_text_field( $k ) ) ] = $v;
			}
		}
		$b['source_map'] = array();
		$posted = isset( $_POST['source_map'] ) ? map_deep( wp_unslash( (array) $_POST['source_map'] ), 'sanitize_text_field' ) : array();
		foreach ( $posted as $k => $v ) {
			$v = sanitize_key( $v );
			if ( in_array( $v, $ok_source, true ) ) {
				$b['source_map'][ strtolower( sanitize_text_field( $k ) ) ] = $v;
			}
		}
		$past = isset( $_POST['past_open'] ) ? sanitize_key( wp_unslash( $_POST['past_open'] ) ) : 'completed';
		$b['options'] = array(
			'past_open'      => in_array( $past, array( 'completed', 'no_show', 'skip' ), true ) ? $past : 'completed',
			'auto_tables'    => empty( $_POST['auto_tables'] ) ? 0 : 1,
			'replace_future' => empty( $_POST['replace_future'] ) ? 0 : 1,
		);
		// Add-ons read their own options from the same (already verified) form.
		$b['options'] = (array) apply_filters( 'primores_import_posted_options', $b['options'] );
		$errors = array();
		if ( 'reservations' === $b['type'] ) {
			foreach ( array( 'date', 'time', 'party' ) as $k ) {
				if ( $map[ $k ] < 0 ) {
					/* translators: %s: field label */
					$errors[] = sprintf( __( 'Choose which column holds "%s".', 'primo-reservations' ), self::fields()[ $k ][0] );
				}
			}
		}
		if ( $map['full_name'] < 0 && $map['first_name'] < 0 && $map['last_name'] < 0 ) {
			$errors[] = __( 'Choose the guest name column(s).', 'primo-reservations' );
		}
		if ( $map['email'] < 0 && $map['phone'] < 0 ) {
			$errors[] = __( 'Choose an email or phone column so guests can be matched.', 'primo-reservations' );
		}
		$b['state'] = $errors ? 'mapping' : 'ready';
		if ( ! $errors ) {
			$b['test'] = self::test_run( $b );
		}
		self::save_batch( $b );
		self::back( array( 'batch' => $id ), implode( ' ', $errors ) );
	}

	public static function handle_undo() {
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read only to build the object-bound nonce action, which is verified on the next line.
		check_admin_referer( 'primores_import_undo_' . $id );
		self::require_manager();
		$n = self::undo( $id );
		set_transient( 'primores_import_msg_' . get_current_user_id(), sprintf( /* translators: %d: count */ __( 'Import undone: %d reservations removed.', 'primo-reservations' ), $n ), 60 );
		self::back();
	}

	public static function handle_discard() {
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read only to build the object-bound nonce action, which is verified on the next line.
		check_admin_referer( 'primores_import_discard_' . $id );
		self::require_manager();
		$b = self::get_batch( $id );
		if ( $b && in_array( $b['state'], array( 'mapping', 'ready' ), true ) ) {
			self::delete_file( $b );
			delete_option( 'primores_import_' . $id );
			update_option( 'primores_import_index', array_values( array_diff( self::index(), array( $id ) ) ), false );
		}
		self::back();
	}

	/* =========================================================
	 * Screens
	 * ======================================================= */

	private static function notices() {
		$uid = get_current_user_id();
		if ( ( $e = get_transient( 'primores_import_error_' . $uid ) ) ) {
			delete_transient( 'primores_import_error_' . $uid );
			echo '<div class="notice notice-error"><p>' . esc_html( $e ) . '</p></div>';
		}
		if ( ( $m = get_transient( 'primores_import_msg_' . $uid ) ) ) {
			delete_transient( 'primores_import_msg_' . $uid );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $m ) . '</p></div>';
		}
	}

	public static function page() {
		if ( ! current_user_can( Primores_Install::CAP_MANAGE ) ) {
			return;
		}
		$id = isset( $_GET['batch'] ) ? sanitize_key( wp_unslash( $_GET['batch'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view parameter; nothing is changed.
		$b  = $id ? self::get_batch( $id ) : null;
		echo '<div class="wrap hl-admin hli">';
		if ( $b && in_array( $b['state'], array( 'mapping', 'ready', 'running' ), true ) ) {
			self::page_batch( $b );
		} else {
			self::page_home();
		}
		echo '</div>';
	}

	private static function page_home() {
		$labels = array( 'mapping' => __( 'Not imported yet', 'primo-reservations' ), 'ready' => __( 'Not imported yet', 'primo-reservations' ), 'running' => __( 'Interrupted — open to resume', 'primo-reservations' ), 'imported' => __( 'Imported', 'primo-reservations' ), 'undone' => __( 'Undone', 'primo-reservations' ) );
		?>
		<h1><?php esc_html_e( 'Import from OpenTable', 'primo-reservations' ); ?></h1>
		<?php self::notices(); ?>
		<div class="hl-two-col">
			<div class="hl-box">
				<h2><?php esc_html_e( 'Upload a file', 'primo-reservations' ); ?></h2>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="primores_import_upload">
					<?php wp_nonce_field( 'primores_import_upload' ); ?>
					<p><input type="file" name="file" accept=".csv,.txt,.tsv" required></p>
					<p><button class="button button-primary"><?php esc_html_e( 'Upload and check', 'primo-reservations' ); ?></button></p>
					<p class="description"><?php esc_html_e( 'Nothing is saved until you review a test run and click Import. No emails are sent to guests.', 'primo-reservations' ); ?></p>
				</form>
			</div>
			<div class="hl-box">
				<h2><?php esc_html_e( 'Getting files out of OpenTable', 'primo-reservations' ); ?></h2>
				<ol class="hl-steps">
					<li><strong><?php esc_html_e( 'Reservations:', 'primo-reservations' ); ?></strong> <?php esc_html_e( 'Guest Center → Reporting → Reservations, pick a date range, Export. Do the past (for history and analytics) and today onward (future bookings) as separate files.', 'primo-reservations' ); ?></li>
					<li><strong><?php esc_html_e( 'Guests:', 'primo-reservations' ); ?></strong> <?php esc_html_e( 'Reporting → Guests → Guest Export → All Guest Profiles. OpenTable emails a download link that expires in 48 hours. This adds emails, tags and notes to guest profiles.', 'primo-reservations' ); ?></li>
					<li><strong><?php esc_html_e( 'On switch day:', 'primo-reservations' ); ?></strong> <?php esc_html_e( 'export today onward again and import it. Earlier imported future bookings that nobody changed in Primo are replaced, so moved or cancelled bookings stay correct.', 'primo-reservations' ); ?></li>
				</ol>
			</div>
		</div>
		<?php
		$idx = self::index();
		if ( ! $idx ) {
			return;
		}
		?>
		<div class="hl-box">
			<h2><?php esc_html_e( 'Past imports', 'primo-reservations' ); ?></h2>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'File', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Uploaded', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Type', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Result', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Status', 'primo-reservations' ); ?></th><th></th></tr></thead>
				<tbody>
				<?php foreach ( $idx as $bid ) :
					$x = self::get_batch( $bid );
					if ( ! $x ) {
						continue;
					}
					$r = $x['result'] ?? array(); ?>
					<tr>
						<td><?php echo esc_html( $x['name'] ); ?></td>
						<td><?php echo esc_html( Primores_Guests::fmt_date( $x['uploaded_at'] ) ); ?></td>
						<td><?php echo 'guests' === $x['type'] ? esc_html__( 'Guest list', 'primo-reservations' ) : esc_html__( 'Reservations', 'primo-reservations' ); ?></td>
						<td><?php
						if ( $r ) {
							echo esc_html( sprintf(
								/* translators: 1: reservations 2: new guests 3: updated guests 4: duplicates */
								__( '%1$d reservations · %2$d new guests · %3$d guests updated · %4$d already imported', 'primo-reservations' ),
								$r['reservations'] ?? 0, $r['guests_new'] ?? 0, $r['guests_updated'] ?? 0, $r['dupes'] ?? 0
							) );
						} else {
							echo '—';
						}
						?></td>
						<td><?php echo esc_html( $labels[ $x['state'] ] ?? $x['state'] ); ?></td>
						<td>
							<?php if ( in_array( $x['state'], array( 'mapping', 'ready', 'running' ), true ) ) : ?>
								<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'primores-import', 'batch' => $bid ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Continue', 'primo-reservations' ); ?></a>
							<?php endif; ?>
							<?php if ( in_array( $x['state'], array( 'imported', 'running' ), true ) ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('Remove every reservation this import added? Guests it created are removed too, unless they have other reservations.');">
									<input type="hidden" name="action" value="primores_import_undo"><input type="hidden" name="id" value="<?php echo esc_attr( $bid ); ?>">
									<?php wp_nonce_field( 'primores_import_undo_' . $bid ); ?>
									<button class="button hl-btn-danger"><?php esc_html_e( 'Undo import', 'primo-reservations' ); ?></button>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	private static function page_batch( $b ) {
		list( $headers, $rows ) = self::read_csv( self::file_path( $b ) );
		if ( ! $headers ) {
			echo '<h1>' . esc_html__( 'Import', 'primo-reservations' ) . '</h1><p>' . esc_html__( 'The uploaded file is no longer available. Please upload it again.', 'primo-reservations' ) . '</p>';
			return;
		}
		$fields   = self::fields();
		$map      = $b['map'];
		$is_res   = 'reservations' === $b['type'];
		$status_v = array();
		$source_v = array();
		if ( $is_res ) {
			foreach ( $rows as $r ) {
				if ( $map['status'] >= 0 ) {
					$v = trim( (string) ( $r[ $map['status'] ] ?? '' ) );
					$status_v[ $v ] = ( $status_v[ $v ] ?? 0 ) + 1;
				}
				if ( $map['source'] >= 0 ) {
					$v = trim( (string) ( $r[ $map['source'] ] ?? '' ) );
					$source_v[ $v ] = ( $source_v[ $v ] ?? 0 ) + 1;
				}
			}
			arsort( $status_v );
			arsort( $source_v );
		}
		$st_labels = array( 'booked' => __( 'Booked (future)', 'primo-reservations' ), 'confirmed' => __( 'Confirmed (future)', 'primo-reservations' ), 'completed' => __( 'Finished / dined', 'primo-reservations' ), 'no_show' => __( 'No-show', 'primo-reservations' ), 'cancelled' => __( 'Cancelled', 'primo-reservations' ), 'skip' => __( 'Don’t import', 'primo-reservations' ) );
		$src_labels = array( 'online' => __( 'Online', 'primo-reservations' ), 'phone' => __( 'Phone', 'primo-reservations' ), 'walkin' => __( 'Walk-in', 'primo-reservations' ), 'host' => __( 'In person', 'primo-reservations' ) );
		$used      = array_flip( array_filter( $map, function ( $v ) { return $v >= 0; } ) );
		$unused    = array_values( array_diff_key( $headers, $used ) );
		$t         = $b['test'] ?? null;
		$ready     = in_array( $b['state'], array( 'ready', 'running' ), true ) && $t;
		?>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=primores-import' ) ); ?>">&larr; <?php esc_html_e( 'Imports', 'primo-reservations' ); ?></a></p>
		<h1><?php echo esc_html( sprintf( /* translators: %s: file name */ __( 'Import “%s”', 'primo-reservations' ), $b['name'] ) ); ?></h1>
		<?php self::notices(); ?>
		<p class="description"><?php echo esc_html( sprintf( /* translators: 1: rows 2: columns */ __( '%1$d rows, %2$d columns. Columns were matched automatically — check them, then run the test.', 'primo-reservations' ), count( $rows ), count( $headers ) ) ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hli-form">
			<input type="hidden" name="action" value="primores_import_save">
			<input type="hidden" name="id" value="<?php echo esc_attr( $b['id'] ); ?>">
			<?php wp_nonce_field( 'primores_import_save_' . $b['id'] ); ?>

			<div class="hl-box">
				<h2><?php esc_html_e( '1. What is in this file?', 'primo-reservations' ); ?></h2>
				<label class="hl-radio"><input type="radio" name="type" value="reservations" <?php checked( $is_res ); ?>> <?php esc_html_e( 'Reservations (one row per booking or visit)', 'primo-reservations' ); ?></label>
				<label class="hl-radio"><input type="radio" name="type" value="guests" <?php checked( ! $is_res ); ?>> <?php esc_html_e( 'Guest list (one row per person)', 'primo-reservations' ); ?></label>
			</div>

			<div class="hl-box">
				<h2><?php esc_html_e( '2. Match the columns', 'primo-reservations' ); ?></h2>
				<table class="widefat hli-map">
					<thead><tr><th><?php esc_html_e( 'Primo field', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Column in your file', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Example', 'primo-reservations' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $fields as $k => $f ) :
						$sel = $map[ $k ];
						$ex  = '';
						if ( $sel >= 0 ) {
							foreach ( $rows as $r ) {
								if ( '' !== trim( (string) ( $r[ $sel ] ?? '' ) ) ) {
									$ex = (string) $r[ $sel ];
									break;
								}
							}
						} ?>
						<tr class="<?php echo $sel >= 0 ? 'on' : ''; ?>">
							<td><?php echo esc_html( $f[0] ); ?></td>
							<td><select name="map[<?php echo esc_attr( $k ); ?>]">
								<option value="-1"><?php esc_html_e( '— not in this file —', 'primo-reservations' ); ?></option>
								<?php foreach ( $headers as $i => $h ) : ?><option value="<?php echo (int) $i; ?>" <?php selected( $sel, $i ); ?>><?php echo esc_html( $h ); ?></option><?php endforeach; ?>
							</select></td>
							<td class="hli-ex"><?php echo esc_html( mb_strimwidth( $ex, 0, 60, '…' ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $unused ) : ?>
					<p class="description"><?php echo esc_html( sprintf( /* translators: %s: column list */ __( 'Not imported: %s (payments and POS figures stay in OpenTable).', 'primo-reservations' ), implode( ', ', array_slice( $unused, 0, 30 ) ) ) ); ?></p>
				<?php endif; ?>
			</div>

			<?php if ( $is_res ) : ?>
			<div class="hl-box">
				<h2><?php esc_html_e( '3. How OpenTable statuses and sources translate', 'primo-reservations' ); ?></h2>
				<div class="hla-two">
					<div>
						<?php if ( $status_v ) : ?>
						<table class="widefat striped">
							<thead><tr><th><?php esc_html_e( 'OpenTable status', 'primo-reservations' ); ?></th><th class="num"><?php esc_html_e( 'Rows', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Becomes', 'primo-reservations' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( $status_v as $v => $n ) :
								$cur = $b['status_map'][ strtolower( $v ) ] ?? self::default_status( $v ); ?>
								<tr><td><?php echo esc_html( '' === $v ? '(blank)' : $v ); ?></td><td class="num"><?php echo (int) $n; ?></td>
									<td><select name="status_map[<?php echo esc_attr( $v ); ?>]">
										<?php foreach ( $st_labels as $sk => $sl ) : ?><option value="<?php echo esc_attr( $sk ); ?>" <?php selected( $cur, $sk ); ?>><?php echo esc_html( $sl ); ?></option><?php endforeach; ?>
									</select></td></tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<?php endif; ?>
						<p><label><?php esc_html_e( 'Past reservations still marked booked/confirmed in OpenTable:', 'primo-reservations' ); ?>
							<select name="past_open">
								<option value="completed" <?php selected( $b['options']['past_open'], 'completed' ); ?>><?php esc_html_e( 'Count as dined', 'primo-reservations' ); ?></option>
								<option value="no_show" <?php selected( $b['options']['past_open'], 'no_show' ); ?>><?php esc_html_e( 'Count as no-show', 'primo-reservations' ); ?></option>
								<option value="skip" <?php selected( $b['options']['past_open'], 'skip' ); ?>><?php esc_html_e( 'Don’t import', 'primo-reservations' ); ?></option>
							</select></label></p>
					</div>
					<div>
						<?php if ( $source_v ) : ?>
						<table class="widefat striped">
							<thead><tr><th><?php esc_html_e( 'OpenTable source', 'primo-reservations' ); ?></th><th class="num"><?php esc_html_e( 'Rows', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Counts in Primo as', 'primo-reservations' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( $source_v as $v => $n ) :
								$cur = $b['source_map'][ strtolower( $v ) ] ?? self::default_source( $v ); ?>
								<tr><td><?php echo esc_html( '' === $v ? '(blank)' : $v ); ?></td><td class="num"><?php echo (int) $n; ?></td>
									<td><select name="source_map[<?php echo esc_attr( $v ); ?>]">
										<?php foreach ( $src_labels as $sk => $sl ) : ?><option value="<?php echo esc_attr( $sk ); ?>" <?php selected( $cur, $sk ); ?>><?php echo esc_html( $sl ); ?></option><?php endforeach; ?>
									</select></td></tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<p class="description"><?php esc_html_e( '“Your Network” is OpenTable’s name for bookings from your own website and channels; “OpenTable Network” came through the OpenTable app or site. Both count as online.', 'primo-reservations' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
				<p><label class="hl-radio"><input type="checkbox" name="auto_tables" value="1" <?php checked( $b['options']['auto_tables'] ); ?>> <?php esc_html_e( 'For future bookings whose OpenTable table name isn’t on your Primo floor plan, assign the best Primo table automatically', 'primo-reservations' ); ?></label>
				<?php do_action( 'primores_import_option_fields', $b['options'] ); ?>
				<label class="hl-radio"><input type="checkbox" name="replace_future" value="1" <?php checked( $b['options']['replace_future'] ); ?>> <?php esc_html_e( 'Replace future bookings from earlier imports that nobody has changed in Primo (use when re-importing on switch day)', 'primo-reservations' ); ?></label></p>
			</div>
			<?php endif; ?>

			<p>
				<button class="button button-primary button-large"><?php echo $ready ? esc_html__( 'Re-run test with these settings', 'primo-reservations' ) : esc_html__( 'Run test (nothing is saved)', 'primo-reservations' ); ?></button>
			</p>
		</form>

		<?php if ( $ready ) :
			$skip_labels = array( 'bad_date' => __( 'date missing or unreadable', 'primo-reservations' ), 'bad_time' => __( 'time missing or unreadable', 'primo-reservations' ), 'bad_party' => __( 'party size missing', 'primo-reservations' ), 'status_skipped' => __( 'status set to “don’t import”', 'primo-reservations' ), 'past_open' => __( 'past booking never closed in OpenTable', 'primo-reservations' ), 'no_contact' => __( 'no email or phone', 'primo-reservations' ) ); ?>
			<div class="hl-box hli-test" id="hli-test">
				<h2><?php esc_html_e( '4. Test run — here’s what will happen', 'primo-reservations' ); ?></h2>
				<div class="hl-cards">
					<?php if ( $is_res ) : ?>
						<div class="hl-stat"><b><?php echo (int) ( $t['future'] + $t['past'] ); ?></b><span><?php echo esc_html( sprintf( /* translators: 1: future 2: past */ __( 'reservations to add (%1$d upcoming, %2$d past)', 'primo-reservations' ), $t['future'], $t['past'] ) ); ?></span></div>
						<div class="hl-stat"><b><?php echo (int) $t['covers']; ?></b><span><?php esc_html_e( 'covers', 'primo-reservations' ); ?></span></div>
					<?php endif; ?>
					<div class="hl-stat"><b><?php echo (int) $t['new_guests']; ?></b><span><?php esc_html_e( 'new guest profiles', 'primo-reservations' ); ?></span></div>
					<div class="hl-stat"><b><?php echo (int) $t['matched_guests']; ?></b><span><?php esc_html_e( 'matched to guests you already have', 'primo-reservations' ); ?></span></div>
				</div>
				<ul class="hli-notes">
					<?php if ( $is_res && $t['first'] ) : ?><li><?php echo esc_html( sprintf( /* translators: 1: date 2: date */ __( 'Dates from %1$s to %2$s.', 'primo-reservations' ), Primores_Guests::fmt_date( $t['first'] ), Primores_Guests::fmt_date( $t['last'] ) ) ); ?></li><?php endif; ?>
					<?php if ( $t['dupes'] ) : ?><li><?php echo esc_html( sprintf( /* translators: %d: count */ __( '%d rows were already imported earlier and will be skipped.', 'primo-reservations' ), $t['dupes'] ) ); ?></li><?php endif; ?>
					<?php if ( $t['replace'] ) : ?><li><strong><?php echo esc_html( sprintf( /* translators: %d: count */ __( '%d future bookings from an earlier import that nobody changed in Primo will be removed and replaced with this file’s version (so moved or cancelled OpenTable bookings stay correct). Bookings your team edited in Primo are kept.', 'primo-reservations' ), $t['replace'] ) ); ?></strong></li><?php endif; ?>
					<?php foreach ( $t['skip'] as $why => $n ) : ?><li><?php echo esc_html( sprintf( /* translators: 1: count 2: reason */ __( '%1$d rows skipped: %2$s.', 'primo-reservations' ), $n, $skip_labels[ $why ] ?? $why ) ); ?></li><?php endforeach; ?>
					<?php if ( $t['no_contact'] ) : ?><li><?php echo esc_html( sprintf( /* translators: %d: count */ __( '%d bookings have no phone or email, so they import without a guest profile.', 'primo-reservations' ), $t['no_contact'] ) ); ?></li><?php endif; ?>
					<?php if ( $t['opt_in'] ) : ?><li><?php echo esc_html( sprintf( /* translators: %d: count */ __( '%d guests are marked as opted in to marketing emails.', 'primo-reservations' ), $t['opt_in'] ) ); ?></li><?php elseif ( $b['map']['opt_in'] < 0 ) : ?><li><?php esc_html_e( 'This file has no marketing opt-in column, so nobody is marked as OK to email.', 'primo-reservations' ); ?></li><?php endif; ?>
					<?php if ( $t['missing_tables'] ) : ?><li><?php echo esc_html( sprintf( /* translators: %s: list */ __( 'OpenTable tables not on your Primo floor plan: %s. Those bookings come in without a table (the OpenTable table is kept in staff notes)', 'primo-reservations' ), implode( ', ', array_keys( $t['missing_tables'] ) ) ) ); ?><?php echo ! empty( $b['options']['auto_tables'] ) ? esc_html__( ', and future ones get the best Primo table.', 'primo-reservations' ) : '.'; ?></li><?php endif; ?>
					<?php foreach ( $t['closed_days'] ?? array() as $d => $n ) : ?>
						<li><strong><?php echo esc_html( sprintf( /* translators: 1: count 2: date */ __( '%1$d bookings are on %2$s, which Primo has marked as Closed. They will still be imported — check Special Events if you are actually open that day.', 'primo-reservations' ), $n, Primores_Guests::fmt_date( $d ) ) ); ?></strong></li>
					<?php endforeach; ?>
					<?php foreach ( $t['experiences'] as $k => $n ) :
						list( $title, $d ) = explode( '|', $k ); ?>
						<li><?php echo esc_html( sprintf( /* translators: 1: title 2: date 3: count */ __( 'Experience “%1$s” on %2$s (%3$d bookings)', 'primo-reservations' ), $title, Primores_Guests::fmt_date( $d ), $n ) ); ?></li>
					<?php endforeach; ?>
					<li><?php esc_html_e( 'No emails will be sent to guests.', 'primo-reservations' ); ?></li>
				</ul>
				<?php if ( $is_res && $t['statuses'] ) : ?>
					<p class="description"><?php echo esc_html( implode( ' · ', array_map( function ( $k, $v ) { return $k . ': ' . $v; }, array_keys( $t['statuses'] ), $t['statuses'] ) ) ); ?></p>
				<?php endif; ?>

				<?php if ( $t['samples'] ) : ?>
				<h3><?php esc_html_e( 'First rows, as they will look in Primo', 'primo-reservations' ); ?></h3>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Date', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Time', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Guest', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Phone', 'primo-reservations' ); ?></th><th class="num"><?php esc_html_e( 'Party', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Status', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Via', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Table', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Tags / requests', 'primo-reservations' ); ?></th></tr></thead>
					<tbody>
					<?php $labels = Primores_DB::table_labels();
					foreach ( $t['samples'] as $s ) :
						$r = $s['reservation']; ?>
						<tr>
							<td><?php echo esc_html( Primores_Guests::fmt_date( $r['res_date'] ) ); ?></td>
							<td><?php echo esc_html( Primores_Emails::nice_time( substr( $r['res_time'], 0, 5 ) ) ); ?></td>
							<td><?php echo esc_html( $r['first_name'] . ' ' . $r['last_name'] ); ?></td>
							<td><?php echo esc_html( $r['phone'] ?: '—' ); ?></td>
							<td class="num"><?php echo (int) $r['party_size']; ?></td>
							<td><?php echo esc_html( $st_labels[ $r['status'] ] ?? $r['status'] ); ?></td>
							<td><?php echo esc_html( $src_labels[ $r['source'] ] ?? $r['source'] ); ?></td>
							<td><?php echo $r['table_ids'] ? esc_html( implode( '+', array_map( function ( $x ) use ( $labels ) { return $labels[ $x ] ?? $x; }, explode( ',', $r['table_ids'] ) ) ) ) : ( $s['missing'] ? '<span class="description">' . esc_html( sprintf( /* translators: %s: table */ __( 'OT %s → auto', 'primo-reservations' ), implode( '+', $s['missing'] ) ) ) . '</span>' : '—' ); ?></td>
							<td><?php echo esc_html( trim( str_replace( ',', ', ', $r['tags'] ) . ( $r['guest_notes'] ? ' “' . mb_strimwidth( $r['guest_notes'], 0, 50, '…' ) . '”' : '' ) ) ?: '—' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php endif; ?>

				<div class="hli-run">
					<button type="button" class="button button-primary button-hero" id="hli-go" data-total="<?php echo (int) count( $rows ); ?>" <?php disabled( 0 === $t['import'] && 0 === $t['replace'] ); ?>>
						<?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Import %d rows', 'primo-reservations' ), $t['import'] ) ); ?>
					</button>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
						<input type="hidden" name="action" value="primores_import_discard"><input type="hidden" name="id" value="<?php echo esc_attr( $b['id'] ); ?>">
						<?php wp_nonce_field( 'primores_import_discard_' . $b['id'] ); ?>
						<button class="button"><?php esc_html_e( 'Cancel and delete file', 'primo-reservations' ); ?></button>
					</form>
					<div class="hli-progress" hidden><div class="hli-bar"><span></span></div><p class="hli-msg"></p></div>
				</div>
			</div>
			<?php
			wp_enqueue_script( 'primores-import' );
			wp_localize_script( 'primores-import', 'PRIMORES_IMPORT', array(
				'url'     => esc_url_raw( rest_url( Primores_REST::NS . '/manage/import/' . $b['id'] . '/run' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'done'    => admin_url( 'admin.php?page=primores-import' ),
				'confirm' => __( 'Import now? You can undo it later from the Imports page.', 'primo-reservations' ),
				'failed'  => __( 'Import failed', 'primo-reservations' ),
				'resume'  => __( 'reload this page to resume.', 'primo-reservations' ),
			) );
			?>
		<?php endif; ?>
		<?php
	}
}
