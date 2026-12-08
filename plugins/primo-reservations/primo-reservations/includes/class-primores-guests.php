<?php
defined( 'ABSPATH' ) || exit;

/**
 * Guest profiles.
 *
 * Every reservation and walk-in with an email or phone is linked to a guest record.
 * Guests are matched by email first, then by phone (only when the emails don't conflict,
 * so two people sharing one number stay separate). Managers can edit, merge and delete
 * guests, and download the list as CSV.
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Guest profiles live in Primo's own table; data changes with every booking, so it is read live rather than cached.

class Primores_Guests {

	const PER_PAGE = 50;

	public static function init() {
		add_action( 'admin_post_primores_export_guests', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_primores_save_guest', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_primores_delete_guest', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_primores_merge_guest', array( __CLASS__, 'handle_merge' ) );
	}

	/* =========================================================
	 * Model
	 * ======================================================= */

	public static function digits( $phone ) {
		$d = preg_replace( '/\D/', '', (string) $phone );
		// Treat +1 406… and 406… as the same number.
		if ( 11 === strlen( $d ) && '1' === $d[0] ) {
			$d = substr( $d, 1 );
		}
		return strlen( $d ) >= 7 ? $d : '';
	}

	public static function get( $id ) {
		global $wpdb;
		$t = Primores_Install::table( 'guests' );
		$g = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $t, $id ), ARRAY_A );
		if ( $g ) {
			$g['id']               = (int) $g['id'];
			$g['marketing_opt_in'] = (int) $g['marketing_opt_in'];
			$g['tags']             = array_values( array_filter( explode( ',', (string) $g['tags'] ) ) );
			$g['notes']            = (string) $g['notes'];
		}
		return $g;
	}

	/** Find an existing guest for this email / phone, or 0. */
	public static function find_match( $email, $digits, $exclude = 0 ) {
		global $wpdb;
		$t     = Primores_Install::table( 'guests' );
		$email = strtolower( trim( (string) $email ) );
		if ( $email ) {
			$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE LOWER(email) = %s AND id <> %d ORDER BY id ASC LIMIT 1', $t, $email, $exclude ) );
			if ( $id ) {
				return $id;
			}
		}
		if ( $digits ) {
			// Same phone matches only if one side has no email (else they are different people).
			return $email
				? (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE phone_digits = %s AND email = '' AND id <> %d ORDER BY id ASC LIMIT 1", $t, $digits, $exclude ) )
				: (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE phone_digits = %s AND id <> %d ORDER BY id ASC LIMIT 1', $t, $digits, $exclude ) );
		}
		return 0;
	}

	private static function apply_opt_in( $guest_id, $source ) {
		global $wpdb;
		$t = Primores_Install::table( 'guests' );
		$wpdb->query( $wpdb->prepare(
			'UPDATE %i SET marketing_opt_in = 1, opt_in_at = %s, opt_in_source = %s, updated_at = %s WHERE id = %d AND marketing_opt_in = 0',
			$t, current_time( 'mysql' ), $source, current_time( 'mysql' ), $guest_id
		) );
	}

	/**
	 * Attach a reservation to a guest (creating one if needed) and copy the opt-in across.
	 * Existing guest details are never overwritten here — only blanks are filled — so edits
	 * made in the admin stay put.
	 */
	public static function link_reservation( $reservation_id ) {
		global $wpdb;
		$rt = Primores_Install::table( 'reservations' );
		$gt = Primores_Install::table( 'guests' );
		$r  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $rt, $reservation_id ) );
		if ( ! $r ) {
			return 0;
		}
		$email  = strtolower( trim( $r->email ) );
		$digits = self::digits( $r->phone );
		$gid    = (int) $r->guest_id;

		if ( ! $gid ) {
			$gid = self::find_match( $email, $digits );
		}
		if ( ! $gid && ( $email || $digits ) ) {
			$now = current_time( 'mysql' );
			$wpdb->insert( $gt, array(
				'first_name'   => $r->first_name,
				'last_name'    => $r->last_name,
				'email'        => $r->email,
				'phone'        => $r->phone,
				'phone_digits' => $digits,
				'tags'         => '',
				'notes'        => '',
				'created_at'   => $r->created_at ?: $now,
				'updated_at'   => $now,
			) );
			$gid = (int) $wpdb->insert_id;
		} elseif ( $gid ) {
			$g   = self::get( $gid );
			$fix = array();
			if ( $g && '' === $g['email'] && $email && ! self::find_match( $email, '', $gid ) ) {
				$fix['email'] = $r->email;
			}
			if ( $g && '' === $g['phone'] && $digits ) {
				$fix['phone']        = $r->phone;
				$fix['phone_digits'] = $digits;
			}
			if ( $g && '' === trim( $g['first_name'] . $g['last_name'] ) && '' !== trim( $r->first_name . $r->last_name ) ) {
				$fix['first_name'] = $r->first_name;
				$fix['last_name']  = $r->last_name;
			}
			if ( $fix ) {
				$fix['updated_at'] = current_time( 'mysql' );
				$wpdb->update( $gt, $fix, array( 'id' => $gid ) );
			}
		}
		if ( $gid && (int) $r->guest_id !== $gid ) {
			$wpdb->update( $rt, array( 'guest_id' => $gid ), array( 'id' => (int) $r->id ) );
		}
		if ( $gid && (int) $r->marketing_opt_in ) {
			self::apply_opt_in( $gid, $r->source );
		}
		return $gid;
	}

	/** One-time: link every existing reservation to a guest (oldest first). */
	public static function backfill() {
		global $wpdb;
		$rt  = Primores_Install::table( 'reservations' );
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE guest_id = 0 ORDER BY res_date ASC, res_time ASC, id ASC', $rt ) );
		foreach ( $ids as $id ) {
			self::link_reservation( (int) $id );
		}
		return count( $ids );
	}

	/** Update a guest profile and copy name / email / phone onto all their reservations. */
	public static function update( $id, $data ) {
		global $wpdb;
		$g = self::get( $id );
		if ( ! $g ) {
			return new WP_Error( 'hl_notfound', __( 'Guest not found.', 'primo-reservations' ) );
		}
		$first = mb_substr( sanitize_text_field( $data['first_name'] ?? '' ), 0, 100 );
		$last  = mb_substr( sanitize_text_field( $data['last_name'] ?? '' ), 0, 100 );
		$email = sanitize_email( $data['email'] ?? '' );
		$phone = mb_substr( sanitize_text_field( $data['phone'] ?? '' ), 0, 40 );
		if ( '' !== trim( (string) ( $data['email'] ?? '' ) ) && ! is_email( $email ) ) {
			return new WP_Error( 'hl_invalid', __( 'That email address is not valid.', 'primo-reservations' ) );
		}
		if ( '' === $email && '' === self::digits( $phone ) ) {
			return new WP_Error( 'hl_invalid', __( 'A guest needs an email or a phone number. To remove them completely, use Delete guest.', 'primo-reservations' ) );
		}
		if ( $email ) {
			$other = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE LOWER(email) = %s AND id <> %d LIMIT 1', Primores_Install::table( 'guests' ), strtolower( $email ), $id ) );
			if ( $other ) {
				$o = self::get( $other );
				/* translators: %s: guest name */
				return new WP_Error( 'hl_dupe', sprintf( __( 'Another guest (%s) already uses this email. If they are the same person, use "Merge" below instead.', 'primo-reservations' ), trim( $o['first_name'] . ' ' . $o['last_name'] ) ?: $email ) );
			}
		}
		$tags = Primores_Tags::filter( (array) ( $data['tags'] ?? array() ) );
		$row  = array(
			'first_name'   => $first,
			'last_name'    => $last,
			'email'        => $email,
			'phone'        => $phone,
			'phone_digits' => self::digits( $phone ),
			'tags'         => implode( ',', array_unique( $tags ) ),
			'notes'        => mb_substr( sanitize_textarea_field( $data['notes'] ?? '' ), 0, 5000 ),
			'updated_at'   => current_time( 'mysql' ),
		);
		$opt = ! empty( $data['marketing_opt_in'] );
		if ( $opt && ! $g['marketing_opt_in'] ) {
			$row['marketing_opt_in'] = 1;
			$row['opt_in_at']        = current_time( 'mysql' );
			$row['opt_in_source']    = 'admin';
		} elseif ( ! $opt && $g['marketing_opt_in'] ) {
			$row['marketing_opt_in'] = 0;
			$row['opt_in_at']        = null;
			$row['opt_in_source']    = '';
		}
		$wpdb->update( Primores_Install::table( 'guests' ), $row, array( 'id' => (int) $id ) );
		$wpdb->update( Primores_Install::table( 'reservations' ), array(
			'first_name' => $first, 'last_name' => $last, 'email' => $email, 'phone' => $phone,
		), array( 'guest_id' => (int) $id ) );
		return true;
	}

	/** Move everything from $remove into $keep, then delete $remove. */
	public static function merge( $keep, $remove ) {
		global $wpdb;
		$a = self::get( $keep );
		$b = self::get( $remove );
		if ( ! $a || ! $b || $keep === $remove ) {
			return new WP_Error( 'hl_notfound', __( 'Guest not found.', 'primo-reservations' ) );
		}
		$row = array( 'updated_at' => current_time( 'mysql' ) );
		foreach ( array( 'first_name', 'last_name', 'email', 'phone', 'phone_digits' ) as $k ) {
			if ( '' === $a[ $k ] && '' !== $b[ $k ] ) {
				$row[ $k ] = $b[ $k ];
			}
		}
		$row['tags']  = implode( ',', array_unique( array_merge( $a['tags'], $b['tags'] ) ) );
		$row['notes'] = trim( $a['notes'] . ( $a['notes'] && $b['notes'] ? "\n" : '' ) . $b['notes'] );
		if ( ! $a['marketing_opt_in'] && $b['marketing_opt_in'] ) {
			$row['marketing_opt_in'] = 1;
			$row['opt_in_at']        = $b['opt_in_at'];
			$row['opt_in_source']    = $b['opt_in_source'];
		}
		$wpdb->update( Primores_Install::table( 'guests' ), $row, array( 'id' => $keep ) );
		$wpdb->update( Primores_Install::table( 'reservations' ), array( 'guest_id' => $keep ), array( 'guest_id' => $remove ) );
		$wpdb->delete( Primores_Install::table( 'guests' ), array( 'id' => $remove ) );
		$k = self::get( $keep );
		$wpdb->update( Primores_Install::table( 'reservations' ), array(
			'first_name' => $k['first_name'], 'last_name' => $k['last_name'], 'email' => $k['email'], 'phone' => $k['phone'],
		), array( 'guest_id' => $keep ) );
		return true;
	}

	public static function upcoming_count( $id ) {
		global $wpdb;
		$t = Primores_Install::table( 'reservations' );
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM %i WHERE guest_id = %d AND res_date >= %s AND status IN ('booked','confirmed','arrived','seated')",
			$t, $id, current_datetime()->format( 'Y-m-d' )
		) );
	}

	/**
	 * Delete a guest. Their past reservations are kept for analytics (covers, no-shows…)
	 * but every personal detail on them is erased.
	 */
	public static function delete( $id ) {
		global $wpdb;
		if ( ! self::get( $id ) ) {
			return new WP_Error( 'hl_notfound', __( 'Guest not found.', 'primo-reservations' ) );
		}
		$n = self::upcoming_count( $id );
		if ( $n ) {
			/* translators: %d: count */
			return new WP_Error( 'hl_upcoming', sprintf( _n( 'This guest has %d upcoming reservation. Cancel it in the host stand first, then delete the guest.', 'This guest has %d upcoming reservations. Cancel them in the host stand first, then delete the guest.', $n, 'primo-reservations' ), $n ) );
		}
		$wpdb->update( Primores_Install::table( 'reservations' ), array(
			'first_name' => '', 'last_name' => '', 'email' => '', 'phone' => '', 'guest_notes' => '', 'staff_notes' => '',
			'guest_id' => 0, 'marketing_opt_in' => 0,
		), array( 'guest_id' => (int) $id ) );
		$wpdb->delete( Primores_Install::table( 'guests' ), array( 'id' => (int) $id ) );
		return true;
	}

	/** Likely duplicates of a guest: same phone, same email, or same full name. */
	public static function possible_duplicates( $g ) {
		global $wpdb;
		$t   = Primores_Install::table( 'guests' );
		$ids = array();
		if ( $g['phone_digits'] ) {
			$ids = array_merge( $ids, $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE phone_digits = %s AND id <> %d ORDER BY id ASC LIMIT 10', $t, $g['phone_digits'], $g['id'] ) ) );
		}
		if ( '' !== trim( $g['first_name'] . $g['last_name'] ) ) {
			$ids = array_merge( $ids, $wpdb->get_col( $wpdb->prepare(
				'SELECT id FROM %i WHERE LOWER(first_name) = %s AND LOWER(last_name) = %s AND id <> %d ORDER BY id ASC LIMIT 10',
				$t, strtolower( $g['first_name'] ), strtolower( $g['last_name'] ), $g['id']
			) ) );
		}
		$ids = array_slice( array_unique( array_map( 'intval', $ids ) ), 0, 10 );
		return array_values( array_filter( array_map( array( __CLASS__, 'get' ), $ids ) ) );
	}

	/** Stats per guest from their reservations. */
	public static function build() {
		global $wpdb;
		$gt     = Primores_Install::table( 'guests' );
		$rt     = Primores_Install::table( 'reservations' );
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC', $gt ), ARRAY_A );
		$res    = $wpdb->get_results( $wpdb->prepare( 'SELECT guest_id, status, source, res_date FROM %i WHERE guest_id > 0 ORDER BY res_date ASC', $rt ) );
		$today  = current_datetime()->format( 'Y-m-d' );
		$guests = array();
		foreach ( $rows as $g ) {
			$guests[ (int) $g['id'] ] = array(
				'id' => (int) $g['id'], 'first_name' => $g['first_name'], 'last_name' => $g['last_name'],
				'email' => $g['email'], 'phone' => $g['phone'], 'opt_in' => (int) $g['marketing_opt_in'], 'opt_in_at' => $g['opt_in_at'],
				'tags' => array_values( array_filter( explode( ',', (string) $g['tags'] ) ) ), 'notes' => (string) $g['notes'],
				'created_at' => $g['created_at'], 'prior' => (int) $g['prior_visits'],
				'reservations' => 0, 'visits' => 0, 'no_shows' => 0, 'cancellations' => 0,
				'first_visit' => '', 'last_visit' => '', 'next' => '', 'walkin' => false,
			);
		}
		foreach ( $res as $r ) {
			$id = (int) $r->guest_id;
			if ( ! isset( $guests[ $id ] ) ) {
				continue;
			}
			$g = &$guests[ $id ];
			$g['reservations']++;
			if ( in_array( $r->status, array( 'completed', 'seated', 'arrived' ), true ) ) {
				$g['visits']++;
				$g['first_visit'] = $g['first_visit'] ?: $r->res_date;
				$g['last_visit']  = $r->res_date;
			}
			if ( 'no_show' === $r->status ) {
				$g['no_shows']++;
			}
			if ( 'cancelled' === $r->status ) {
				$g['cancellations']++;
			}
			if ( in_array( $r->status, array( 'booked', 'confirmed' ), true ) && $r->res_date >= $today && ! $g['next'] ) {
				$g['next'] = $r->res_date;
			}
			if ( 'walkin' === $r->source ) {
				$g['walkin'] = true;
			}
			unset( $g );
		}
		foreach ( $guests as &$g ) {
			$g['visits'] = max( $g['visits'], $g['prior'] ); // OpenTable's visit count, when it knows more.
		}
		unset( $g );
		$no_info = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE guest_id = 0', $rt ) );
		return array( 'guests' => array_values( $guests ), 'no_info' => $no_info );
	}

	public static function filter( $guests, $args ) {
		$q = strtolower( trim( $args['s'] ?? '' ) );
		if ( '' !== $q ) {
			$qd     = preg_replace( '/\D/', '', $q );
			$guests = array_filter( $guests, function ( $g ) use ( $q, $qd ) {
				$hay = strtolower( $g['first_name'] . ' ' . $g['last_name'] . ' ' . $g['email'] . ' ' . implode( ' ', $g['tags'] ) );
				return false !== strpos( $hay, $q ) || ( strlen( $qd ) >= 3 && false !== strpos( preg_replace( '/\D/', '', $g['phone'] ), $qd ) );
			} );
		}
		$tests = array(
			'email'  => function ( $g ) { return '' !== $g['email']; },
			'optin'  => function ( $g ) { return $g['opt_in'] && '' !== $g['email']; },
			'repeat' => function ( $g ) { return $g['visits'] >= 2; },
			'walkin' => function ( $g ) { return $g['walkin']; },
		);
		if ( isset( $tests[ $args['show'] ?? '' ] ) ) {
			$guests = array_filter( $guests, $tests[ $args['show'] ] );
		}
		$orderby = in_array( $args['orderby'] ?? '', array( 'name', 'visits', 'last_visit', 'reservations' ), true ) ? $args['orderby'] : 'last_visit';
		$desc    = 'asc' !== ( $args['order'] ?? '' ?: ( 'name' === $orderby ? 'asc' : 'desc' ) );
		usort( $guests, function ( $a, $b ) use ( $orderby, $desc ) {
			if ( 'name' === $orderby ) {
				$c = strcasecmp( $a['last_name'] . ' ' . $a['first_name'], $b['last_name'] . ' ' . $b['first_name'] );
			} elseif ( 'last_visit' === $orderby ) {
				$c = strcmp( $a['last_visit'] ?: $a['next'], $b['last_visit'] ?: $b['next'] );
			} else {
				$c = $a[ $orderby ] <=> $b[ $orderby ];
			}
			return $desc ? -$c : $c;
		} );
		return array_values( $guests );
	}

	/* =========================================================
	 * Admin screens
	 * ======================================================= */

	private static function request_args() {
		return array(
			's'       => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view parameter; nothing is changed.
			'show'    => isset( $_REQUEST['show'] ) ? sanitize_key( wp_unslash( $_REQUEST['show'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view parameter; nothing is changed.
			'orderby' => isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view parameter; nothing is changed.
			'order'   => isset( $_REQUEST['order'] ) ? sanitize_key( wp_unslash( $_REQUEST['order'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view parameter; nothing is changed.
		);
	}

	public static function fmt_date( $d ) {
		return $d ? wp_date( 'M j, Y', ( new DateTimeImmutable( substr( $d, 0, 10 ), wp_timezone() ) )->getTimestamp() ) : '—';
	}

	private static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=primores-guests' ) );
	}

	private static function notices() {
		$msg = isset( $_GET['hl_msg'] ) ? sanitize_key( wp_unslash( $_GET['hl_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view parameter; nothing is changed.
		$map = array(
			'saved'   => __( 'Guest saved. Their reservations were updated too.', 'primo-reservations' ),
			'merged'  => __( 'Guests merged into one profile.', 'primo-reservations' ),
			'deleted' => __( 'Guest deleted. Their past visits stay in your analytics without any personal details.', 'primo-reservations' ),
		);
		if ( isset( $map[ $msg ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $map[ $msg ] ) . '</p></div>';
		}
		$err = get_transient( 'primores_guest_error_' . get_current_user_id() );
		if ( $err ) {
			delete_transient( 'primores_guest_error_' . get_current_user_id() );
			echo '<div class="notice notice-error"><p>' . esc_html( $err ) . '</p></div>';
		}
	}

	public static function page() {
		if ( ! current_user_can( Primores_Install::CAP_MANAGE ) ) {
			return;
		}
		$gid = isset( $_GET['guest'] ) ? absint( $_GET['guest'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view parameter; nothing is changed.
		if ( $gid ) {
			self::page_edit( $gid );
			return;
		}
		self::page_list();
	}

	private static function page_list() {
		$args  = self::request_args();
		$all   = self::build();
		$list  = self::filter( $all['guests'], $args );
		$total = count( $list );
		$paged = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view parameter; nothing is changed.
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$paged = min( $paged, $pages );
		$rows  = array_slice( $list, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE );

		$g          = $all['guests'];
		$with_email = count( array_filter( $g, function ( $x ) { return '' !== $x['email']; } ) );
		$opted      = count( array_filter( $g, function ( $x ) { return $x['opt_in'] && '' !== $x['email']; } ) );
		$repeat     = count( array_filter( $g, function ( $x ) { return $x['visits'] >= 2; } ) );

		$keep       = array_filter( array( 's' => $args['s'], 'show' => $args['show'] ) );
		$export_url = wp_nonce_url( add_query_arg( array_merge( $keep, array( 'action' => 'primores_export_guests' ) ), admin_url( 'admin-post.php' ) ), 'primores_export_guests' );
		$export_all = wp_nonce_url( add_query_arg( array( 'action' => 'primores_export_guests' ), admin_url( 'admin-post.php' ) ), 'primores_export_guests' );
		$export_opt = wp_nonce_url( add_query_arg( array( 'action' => 'primores_export_guests', 'show' => 'optin' ), admin_url( 'admin-post.php' ) ), 'primores_export_guests' );

		$sort_link = function ( $col, $label ) use ( $keep, $args ) {
			$cur     = $args['orderby'] ?: 'last_visit';
			$default = 'name' === $col ? 'asc' : 'desc';
			$now     = $cur === $col ? ( $args['order'] ?: $default ) : '';
			$order   = $now ? ( 'asc' === $now ? 'desc' : 'asc' ) : $default;
			$arrow   = $now ? ( 'asc' === $now ? ' ▲' : ' ▼' ) : '';
			printf( '<a href="%s">%s%s</a>', esc_url( self::url( array_merge( $keep, array( 'orderby' => $col, 'order' => $order ) ) ) ), esc_html( $label ), esc_html( $arrow ) );
		};
		$filters = array(
			''       => __( 'All guests', 'primo-reservations' ),
			'email'  => __( 'Has email', 'primo-reservations' ),
			'optin'  => __( 'Opted in to marketing', 'primo-reservations' ),
			'repeat' => __( 'Repeat guests', 'primo-reservations' ),
			'walkin' => __( 'Walk-ins', 'primo-reservations' ),
		);
		?>
		<div class="wrap hl-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Guests', 'primo-reservations' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( $export_all ); ?>"><?php esc_html_e( 'Download all (CSV)', 'primo-reservations' ); ?></a>
			<a class="page-title-action" href="<?php echo esc_url( $export_opt ); ?>"><?php esc_html_e( 'Download marketing list (CSV)', 'primo-reservations' ); ?></a>
			<hr class="wp-header-end">
			<?php self::notices(); ?>
			<p class="description"><?php esc_html_e( 'Everyone who has booked online, by phone or walked in. Click a name to edit, merge duplicates or delete. The marketing list only includes guests who said yes to emails.', 'primo-reservations' ); ?></p>

			<div class="hl-cards">
				<div class="hl-stat"><b><?php echo (int) count( $g ); ?></b><span><?php esc_html_e( 'guests', 'primo-reservations' ); ?></span></div>
				<div class="hl-stat"><b><?php echo (int) $with_email; ?></b><span><?php esc_html_e( 'with an email address', 'primo-reservations' ); ?></span></div>
				<div class="hl-stat"><b><?php echo (int) $opted; ?></b><span><?php esc_html_e( 'opted in to marketing emails', 'primo-reservations' ); ?></span></div>
				<div class="hl-stat"><b><?php echo (int) $repeat; ?></b><span><?php esc_html_e( 'repeat guests (2+ visits)', 'primo-reservations' ); ?></span></div>
			</div>

			<form method="get" class="hl-guest-tools">
				<input type="hidden" name="page" value="primores-guests">
				<div class="hl-filter-links">
					<?php foreach ( $filters as $k => $label ) : ?>
						<a class="<?php echo $args['show'] === $k ? 'current' : ''; ?>" href="<?php echo esc_url( self::url( array_filter( array( 's' => $args['s'], 'show' => $k ) ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</div>
				<?php if ( $args['show'] ) : ?><input type="hidden" name="show" value="<?php echo esc_attr( $args['show'] ); ?>"><?php endif; ?>
				<div class="hl-search">
					<input type="search" name="s" value="<?php echo esc_attr( $args['s'] ); ?>" placeholder="<?php esc_attr_e( 'Name, email, phone or tag', 'primo-reservations' ); ?>">
					<button class="button"><?php esc_html_e( 'Search', 'primo-reservations' ); ?></button>
					<a class="button button-primary" href="<?php echo esc_url( $export_url ); ?>">
						<?php
						/* translators: %d: number of guests */
						printf( esc_html__( 'Download these %d (CSV)', 'primo-reservations' ), (int) $total );
						?>
					</a>
				</div>
			</form>

			<table class="widefat striped hl-guests">
				<thead><tr>
					<th><?php $sort_link( 'name', __( 'Name', 'primo-reservations' ) ); ?></th>
					<th><?php esc_html_e( 'Email', 'primo-reservations' ); ?></th>
					<th><?php esc_html_e( 'Phone', 'primo-reservations' ); ?></th>
					<th class="num"><?php esc_html_e( 'Emails OK', 'primo-reservations' ); ?></th>
					<th class="num"><?php $sort_link( 'visits', __( 'Visits', 'primo-reservations' ) ); ?></th>
					<th class="num"><?php $sort_link( 'reservations', __( 'Bookings', 'primo-reservations' ) ); ?></th>
					<th><?php $sort_link( 'last_visit', __( 'Last visit', 'primo-reservations' ) ); ?></th>
					<th><?php esc_html_e( 'Next', 'primo-reservations' ); ?></th>
					<th><?php esc_html_e( 'Tags', 'primo-reservations' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="10"><?php esc_html_e( 'No guests found.', 'primo-reservations' ); ?></td></tr>
				<?php endif; ?>
				<?php
				$tag_colors = Primores_Tags::color_map();
				foreach ( $rows as $row ) :
					$edit = self::url( array( 'guest' => $row['id'] ) ); ?>
					<tr>
						<td><a class="row-title" href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) ?: __( '(no name)', 'primo-reservations' ) ); ?></a>
							<?php if ( $row['no_shows'] ) : ?><br><span class="hl-pill hl-pill-closed"><?php /* translators: %d: count */ printf( esc_html( _n( '%d no-show', '%d no-shows', $row['no_shows'], 'primo-reservations' ) ), (int) $row['no_shows'] ); ?></span><?php endif; ?>
						</td>
						<td><?php echo $row['email'] ? '<a href="mailto:' . esc_attr( $row['email'] ) . '">' . esc_html( $row['email'] ) . '</a>' : '—'; ?></td>
						<td><?php echo $row['phone'] ? esc_html( $row['phone'] ) : '—'; ?></td>
						<td class="num"><?php echo $row['opt_in'] ? '<span class="hl-yes" title="' . esc_attr( self::fmt_date( $row['opt_in_at'] ) ) . '">✓</span>' : '<span class="hl-no">—</span>'; ?></td>
						<td class="num"><?php echo (int) $row['visits']; ?></td>
						<td class="num"><?php echo (int) $row['reservations']; ?></td>
						<td><?php echo esc_html( self::fmt_date( $row['last_visit'] ) ); ?></td>
						<td><?php echo esc_html( $row['next'] ? self::fmt_date( $row['next'] ) : '—' ); ?></td>
						<td><?php foreach ( $row['tags'] as $tag ) : ?><span class="hl-pill hlt-c-<?php echo esc_attr( $tag_colors[ $tag ] ?? '' ?: 'std' ); ?>"><?php echo esc_html( $tag ); ?></span> <?php endforeach; ?></td>
						<td><a href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit', 'primo-reservations' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<div class="hl-pager">
				<span class="description">
					<?php
					/* translators: %d: count */
					printf( esc_html( _n( '%d guest', '%d guests', $total, 'primo-reservations' ) ), (int) $total );
					if ( $all['no_info'] ) {
						/* translators: %d: count */
						echo ' · ' . esc_html( sprintf( _n( '%d walk-in or booking without email or phone is not listed', '%d walk-ins or bookings without email or phone are not listed', $all['no_info'], 'primo-reservations' ), $all['no_info'] ) );
					}
					?>
				</span>
				<?php if ( $pages > 1 ) : ?>
					<span class="hl-pages">
						<?php for ( $i = 1; $i <= $pages; $i++ ) : ?>
							<?php if ( $i === $paged ) : ?><strong><?php echo (int) $i; ?></strong>
							<?php else : ?><a href="<?php echo esc_url( self::url( array_merge( $keep, array_filter( array( 'orderby' => $args['orderby'], 'order' => $args['order'] ) ), array( 'paged' => $i ) ) ) ); ?>"><?php echo (int) $i; ?></a><?php endif; ?>
						<?php endfor; ?>
					</span>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	private static function page_edit( $id ) {
		global $wpdb;
		$g = self::get( $id );
		if ( ! $g ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Guest not found', 'primo-reservations' ) . '</h1><p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'All guests', 'primo-reservations' ) . '</a></p></div>';
			return;
		}
		$rt      = Primores_Install::table( 'reservations' );
		$history = array_map( array( 'Primores_DB', 'format_reservation' ), $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE guest_id = %d ORDER BY res_date DESC, res_time DESC', $rt, $id ) ) );
		$labels  = Primores_DB::table_labels();
		$dupes   = self::possible_duplicates( $g );
		$upcoming = self::upcoming_count( $id );
		$status  = array( 'booked' => 'Booked', 'confirmed' => 'Confirmed', 'arrived' => 'Checked in', 'seated' => 'Seated', 'completed' => 'Finished', 'cancelled' => 'Cancelled', 'no_show' => 'No-show' );
		$sources = array( 'online' => 'Online', 'phone' => 'Phone', 'walkin' => 'Walk-in', 'host' => 'In person', 'admin' => 'Admin', 'opentable' => 'OpenTable' );
		$visits  = max( (int) $g['prior_visits'], count( array_filter( $history, function ( $r ) { return in_array( $r['status'], array( 'completed', 'seated', 'arrived' ), true ); } ) ) );
		$name    = trim( $g['first_name'] . ' ' . $g['last_name'] ) ?: __( '(no name)', 'primo-reservations' );
		?>
		<div class="wrap hl-admin">
			<p><a href="<?php echo esc_url( self::url() ); ?>">&larr; <?php esc_html_e( 'All guests', 'primo-reservations' ); ?></a></p>
			<h1><?php echo esc_html( $name ); ?></h1>
			<?php self::notices(); ?>
			<div class="hl-two-col">
				<div>
					<div class="hl-box">
						<h2><?php esc_html_e( 'Guest details', 'primo-reservations' ); ?></h2>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hl-form">
							<input type="hidden" name="action" value="primores_save_guest">
							<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
							<?php wp_nonce_field( 'primores_save_guest_' . (int) $id ); ?>
							<p class="hl-inline">
								<label><?php esc_html_e( 'First name', 'primo-reservations' ); ?><br><input type="text" name="first_name" value="<?php echo esc_attr( $g['first_name'] ); ?>"></label>
								<label><?php esc_html_e( 'Last name', 'primo-reservations' ); ?><br><input type="text" name="last_name" value="<?php echo esc_attr( $g['last_name'] ); ?>"></label>
							</p>
							<p class="hl-inline">
								<label><?php esc_html_e( 'Email', 'primo-reservations' ); ?><br><input type="email" name="email" class="regular-text" value="<?php echo esc_attr( $g['email'] ); ?>"></label>
								<label><?php esc_html_e( 'Phone', 'primo-reservations' ); ?><br><input type="tel" name="phone" value="<?php echo esc_attr( $g['phone'] ); ?>"></label>
							</p>
							<p><label class="hl-radio"><input type="checkbox" name="marketing_opt_in" value="1" <?php checked( $g['marketing_opt_in'] ); ?>> <?php esc_html_e( 'OK to send marketing emails', 'primo-reservations' ); ?></label>
								<?php if ( $g['marketing_opt_in'] && $g['opt_in_at'] ) : ?>
									<span class="description">
									<?php
									/* translators: 1: date, 2: where */
									printf( esc_html__( 'Opted in %1$s (%2$s)', 'primo-reservations' ), esc_html( self::fmt_date( $g['opt_in_at'] ) ), esc_html( $sources[ $g['opt_in_source'] ] ?? $g['opt_in_source'] ) );
									?>
									</span>
								<?php endif; ?>
							</p>
							<fieldset><legend><?php esc_html_e( 'Profile tags (shown to hosts on every visit)', 'primo-reservations' ); ?> · <a href="<?php echo esc_url( admin_url( 'admin.php?page=primores-tags' ) ); ?>"><?php esc_html_e( 'Manage tags', 'primo-reservations' ); ?></a></legend>
								<?php foreach ( Primores_Tags::names() as $tag ) : ?>
									<label class="hl-tagcheck"><input type="checkbox" name="tags[]" value="<?php echo esc_attr( $tag ); ?>" <?php checked( in_array( $tag, $g['tags'], true ) ); ?>> <?php echo esc_html( $tag ); ?></label>
								<?php endforeach; ?>
							</fieldset>
							<p><label><?php esc_html_e( 'Profile notes (shown to hosts, never to the guest)', 'primo-reservations' ); ?><br>
								<textarea name="notes" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'e.g. Prefers booth 12. Celiac. Friend of the owner.', 'primo-reservations' ); ?>"><?php echo esc_textarea( $g['notes'] ); ?></textarea></label></p>
							<p class="description"><?php esc_html_e( 'Saving also updates the name, email and phone on all of this guest’s reservations.', 'primo-reservations' ); ?></p>
							<p><button class="button button-primary"><?php esc_html_e( 'Save guest', 'primo-reservations' ); ?></button></p>
						</form>
					</div>

					<div class="hl-box">
						<h2><?php esc_html_e( 'Merge a duplicate', 'primo-reservations' ); ?></h2>
						<?php if ( ! $dupes ) : ?>
							<p class="description"><?php esc_html_e( 'No likely duplicates found (same name or phone number).', 'primo-reservations' ); ?></p>
						<?php else : ?>
							<p class="description"><?php esc_html_e( 'These guests look like the same person. Merging moves their visits, tags and notes into this profile and removes the duplicate.', 'primo-reservations' ); ?></p>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Merge the selected guest into this profile?');">
								<input type="hidden" name="action" value="primores_merge_guest">
								<input type="hidden" name="keep" value="<?php echo (int) $id; ?>">
								<?php wp_nonce_field( 'primores_merge_guest_' . (int) $id ); ?>
								<?php foreach ( $dupes as $i => $d ) : ?>
									<label class="hl-radio"><input type="radio" name="remove" value="<?php echo (int) $d['id']; ?>" <?php checked( 0, $i ); ?>>
										<?php echo esc_html( trim( $d['first_name'] . ' ' . $d['last_name'] ) . ' · ' . ( $d['email'] ?: '—' ) . ' · ' . ( $d['phone'] ?: '—' ) ); ?>
									</label>
								<?php endforeach; ?>
								<p><button class="button"><?php esc_html_e( 'Merge into this guest', 'primo-reservations' ); ?></button></p>
							</form>
						<?php endif; ?>
					</div>

					<div class="hl-box hl-danger">
						<h2><?php esc_html_e( 'Delete guest', 'primo-reservations' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Removes this guest and erases their name, email, phone and notes from every reservation (for example when someone asks you to delete their data). Visit counts stay in your analytics, without personal details. This cannot be undone.', 'primo-reservations' ); ?></p>
						<?php if ( $upcoming ) : ?>
							<p><strong><?php /* translators: %d: count */ printf( esc_html( _n( 'This guest has %d upcoming reservation — cancel it in the host stand first.', 'This guest has %d upcoming reservations — cancel them in the host stand first.', $upcoming, 'primo-reservations' ) ), (int) $upcoming ); ?></strong></p>
						<?php else : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Delete this guest and erase their details? This cannot be undone.');">
								<input type="hidden" name="action" value="primores_delete_guest">
								<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
								<?php wp_nonce_field( 'primores_delete_guest_' . (int) $id ); ?>
								<button class="button hl-btn-danger"><?php esc_html_e( 'Delete guest', 'primo-reservations' ); ?></button>
							</form>
						<?php endif; ?>
					</div>
				</div>

				<div class="hl-box">
					<h2>
						<?php
						/* translators: 1: visits, 2: bookings */
						printf( esc_html__( 'History · %1$d visits, %2$d bookings', 'primo-reservations' ), (int) $visits, count( $history ) );
						?>
					</h2>
					<p class="description">
						<?php
						/* translators: %s: date */
						printf( esc_html__( 'Guest since %s', 'primo-reservations' ), esc_html( self::fmt_date( $g['created_at'] ) ) );
						?>
					</p>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Date', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Time', 'primo-reservations' ); ?></th><th class="num"><?php esc_html_e( 'Guests', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Table', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Status', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Via', 'primo-reservations' ); ?></th></tr></thead>
						<tbody>
						<?php if ( ! $history ) : ?><tr><td colspan="6"><?php esc_html_e( 'No reservations.', 'primo-reservations' ); ?></td></tr><?php endif; ?>
						<?php foreach ( $history as $r ) : ?>
							<tr>
								<td><?php echo esc_html( self::fmt_date( $r['date'] ) ); ?></td>
								<td><?php echo esc_html( Primores_Emails::nice_time( $r['time'] ) ); ?></td>
								<td class="num"><?php echo (int) $r['party_size']; ?></td>
								<td><?php echo esc_html( implode( '+', array_map( function ( $t ) use ( $labels ) { return $labels[ $t ] ?? $t; }, $r['table_ids'] ) ) ?: '—' ); ?></td>
								<td><span class="hl-pill hl-st-<?php echo esc_attr( $r['status'] ); ?>"><?php echo esc_html( $status[ $r['status'] ] ?? $r['status'] ); ?></span></td>
								<td><?php echo esc_html( ( $sources[ $r['source'] ] ?? $r['source'] ) . ( $r['imported'] ? ' · OpenTable' : '' ) ); ?></td>
							</tr>
							<?php if ( $r['guest_notes'] ) : ?><tr><td></td><td colspan="5" class="description">“<?php echo esc_html( $r['guest_notes'] ); ?>”</td></tr><?php endif; ?>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
	}

	/* =========================================================
	 * Handlers
	 * ======================================================= */

	private static function require_manager() {
		if ( ! current_user_can( Primores_Install::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'Not allowed.', 'primo-reservations' ), 403 );
		}
	}

	private static function back( $args, $error = null ) {
		if ( $error ) {
			set_transient( 'primores_guest_error_' . get_current_user_id(), $error, 60 );
		}
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	public static function handle_save() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read only to build the object-bound nonce action, which is verified on the next line.
		check_admin_referer( 'primores_save_guest_' . $id );
		self::require_manager();
		$data = array();
		foreach ( array( 'first_name', 'last_name', 'email', 'phone', 'notes', 'marketing_opt_in' ) as $k ) {
			$data[ $k ] = isset( $_POST[ $k ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ) : '';
		}
		$data['tags'] = isset( $_POST['tags'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['tags'] ) ) : array();
		$res          = self::update( $id, $data );
		self::back( array( 'guest' => $id, 'hl_msg' => is_wp_error( $res ) ? '' : 'saved' ), is_wp_error( $res ) ? $res->get_error_message() : null );
	}

	public static function handle_merge() {
		$keep = isset( $_POST['keep'] ) ? absint( $_POST['keep'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read only to build the object-bound nonce action, which is verified on the next line.
		check_admin_referer( 'primores_merge_guest_' . $keep );
		self::require_manager();
		$remove = isset( $_POST['remove'] ) ? absint( $_POST['remove'] ) : 0;
		$res = self::merge( $keep, $remove );
		self::back( array( 'guest' => $keep, 'hl_msg' => is_wp_error( $res ) ? '' : 'merged' ), is_wp_error( $res ) ? $res->get_error_message() : null );
	}

	public static function handle_delete() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read only to build the object-bound nonce action, which is verified on the next line.
		check_admin_referer( 'primores_delete_guest_' . $id );
		self::require_manager();
		$res = self::delete( $id );
		if ( is_wp_error( $res ) ) {
			self::back( array( 'guest' => $id ), $res->get_error_message() );
		}
		self::back( array( 'hl_msg' => 'deleted' ) );
	}

	/** Spreadsheet apps run cells starting with = + - @ as formulas; neutralise them. */
	private static function cell( $v, $is_phone = false ) {
		$v = (string) $v;
		if ( $is_phone && preg_match( '/^\+?[\d\s().\-]+$/', $v ) ) {
			return $v;
		}
		return ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) ? "'" . $v : $v;
	}

	public static function export() {
		check_admin_referer( 'primores_export_guests' );
		self::require_manager();
		$args   = self::request_args();
		$guests = self::filter( self::build()['guests'], array_merge( $args, array( 'orderby' => 'name', 'order' => 'asc' ) ) );
		$suffix = 'optin' === $args['show'] ? '-marketing' : '';
		$name   = sanitize_title( Primores_Settings::get( 'restaurant_name' ) ?: 'restaurant' ) . '-guests' . $suffix . '-' . current_datetime()->format( 'Y-m-d' ) . '.csv';

		$rows = array();
		foreach ( $guests as $g ) {
			$rows[] = array(
				self::cell( $g['first_name'] ), self::cell( $g['last_name'] ), self::cell( $g['email'] ), self::cell( $g['phone'], true ),
				$g['opt_in'] ? 'Yes' : 'No', $g['opt_in'] && $g['opt_in_at'] ? substr( $g['opt_in_at'], 0, 10 ) : '',
				$g['visits'], $g['reservations'], $g['no_shows'], $g['cancellations'],
				$g['first_visit'], $g['last_visit'], $g['next'], self::cell( implode( ', ', $g['tags'] ) ),
			);
		}
		Primores_CSV::download( $name, array( 'First name', 'Last name', 'Email', 'Phone', 'Marketing opt-in', 'Opt-in date', 'Visits', 'Bookings', 'No-shows', 'Cancellations', 'First visit', 'Last visit', 'Next reservation', 'Tags' ), $rows );
	}
}
