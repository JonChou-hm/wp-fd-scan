<?php
defined( 'ABSPATH' ) || exit;

/**
 * Connects guest data to WordPress's privacy tools (Tools → Export / Erase Personal Data)
 * and suggests text for the site's privacy policy.
 *
 * Erasing keeps each reservation's date, time, party size and status (for covers and
 * no-show counts) but removes every personal detail from it, and deletes the guest profile.
 * Upcoming reservations are left untouched and reported, so a booking is never wiped
 * without the restaurant knowing.
 */
class Primores_Privacy {

	const PER_PAGE = 50;

	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	public static function register_exporter( $exporters ) {
		$exporters['primo-reservations'] = array(
			'exporter_friendly_name' => __( 'Primo Reservations', 'primo-reservations' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['primo-reservations'] = array(
			'eraser_friendly_name' => __( 'Primo Reservations', 'primo-reservations' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/** Page 1 exports guest profiles; later pages export reservations, 50 at a time. */
	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$email = sanitize_email( $email );
		$page  = max( 1, (int) $page );
		$items = array();
		if ( '' === $email ) {
			return array( 'data' => array(), 'done' => true );
		}
		if ( 1 === $page ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy export from the plugin's own table.
			$guests = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', Primores_Install::table( 'guests' ), $email ), ARRAY_A );
			foreach ( $guests as $g ) {
				$items[] = array(
					'group_id'    => 'primores-guest',
					'group_label' => __( 'Restaurant guest profile', 'primo-reservations' ),
					'item_id'     => 'primores-guest-' . (int) $g['id'],
					'data'        => self::pairs( array(
						__( 'First name', 'primo-reservations' )      => $g['first_name'],
						__( 'Last name', 'primo-reservations' )       => $g['last_name'],
						__( 'Email', 'primo-reservations' )           => $g['email'],
						__( 'Phone', 'primo-reservations' )           => $g['phone'],
						__( 'Tags', 'primo-reservations' )            => $g['tags'],
						__( 'Notes', 'primo-reservations' )           => $g['notes'],
						__( 'Marketing emails', 'primo-reservations' ) => $g['marketing_opt_in'] ? __( 'Yes', 'primo-reservations' ) : __( 'No', 'primo-reservations' ),
						__( 'Created', 'primo-reservations' )         => $g['created_at'],
					) ),
				);
			}
			return array( 'data' => $items, 'done' => false );
		}
		$offset = ( $page - 2 ) * self::PER_PAGE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy export from the plugin's own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id ASC LIMIT %d OFFSET %d', Primores_Install::table( 'reservations' ), $email, self::PER_PAGE, $offset ), ARRAY_A );
		foreach ( $rows as $r ) {
			$items[] = array(
				'group_id'    => 'primores-reservations',
				'group_label' => __( 'Restaurant reservations', 'primo-reservations' ),
				'item_id'     => 'primores-reservation-' . (int) $r['id'],
				'data'        => self::pairs( array(
					__( 'Confirmation #', 'primo-reservations' ) => $r['code'],
					__( 'Date', 'primo-reservations' )           => $r['res_date'],
					__( 'Time', 'primo-reservations' )           => substr( (string) $r['res_time'], 0, 5 ),
					__( 'Guests', 'primo-reservations' )         => $r['party_size'],
					__( 'Name', 'primo-reservations' )           => trim( $r['first_name'] . ' ' . $r['last_name'] ),
					__( 'Email', 'primo-reservations' )          => $r['email'],
					__( 'Phone', 'primo-reservations' )          => $r['phone'],
					__( 'Your notes', 'primo-reservations' )     => $r['guest_notes'],
					__( 'Status', 'primo-reservations' )         => $r['status'],
					__( 'Booked', 'primo-reservations' )         => $r['created_at'],
				) ),
			);
		}
		return array( 'data' => $items, 'done' => count( $rows ) < self::PER_PAGE );
	}

	/** Remove personal details for this email address. */
	public static function erase( $email, $page = 1 ) {
		global $wpdb;
		$email    = sanitize_email( $email );
		$removed  = false;
		$retained = false;
		$messages = array();
		if ( '' === $email ) {
			return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
		}
		$rt    = Primores_Install::table( 'reservations' );
		$today = current_datetime()->format( 'Y-m-d' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy erasure in the plugin's own tables.
		$upcoming = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE email = %s AND res_date >= %s AND status IN ('booked','confirmed','arrived','seated')", $rt, $email, $today ) );
		$n        = $wpdb->query( $wpdb->prepare(
			"UPDATE %i SET first_name = '', last_name = '', email = '', phone = '', guest_notes = '', staff_notes = '', tags = '', guest_id = 0, marketing_opt_in = 0 WHERE email = %s AND NOT ( res_date >= %s AND status IN ('booked','confirmed','arrived','seated') )",
			$rt, $email, $today
		) );
		$removed = $n > 0;
		if ( $upcoming ) {
			$retained   = true;
			/* translators: %d: number of reservations */
			$messages[] = sprintf( _n( '%d upcoming reservation was kept so the restaurant can honor it. Cancel it first, then erase again.', '%d upcoming reservations were kept so the restaurant can honor them. Cancel them first, then erase again.', $upcoming, 'primo-reservations' ), $upcoming );
		} else {
			$gt  = Primores_Install::table( 'guests' );
			$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s', $gt, $email ) ) );
			foreach ( $ids as $id ) {
				$wpdb->update( $rt, array( 'first_name' => '', 'last_name' => '', 'email' => '', 'phone' => '', 'guest_notes' => '', 'staff_notes' => '', 'tags' => '', 'guest_id' => 0, 'marketing_opt_in' => 0 ), array( 'guest_id' => $id ) );
				$wpdb->delete( $gt, array( 'id' => $id ) );
				$removed = true;
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return array( 'items_removed' => $removed, 'items_retained' => $retained, 'messages' => $messages, 'done' => true );
	}

	/** Suggested privacy policy text (Settings → Privacy → Policy guide). */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . __( 'When you make a reservation on this website we store your name, email address, phone number, the date, time and size of your party, and any notes you add. Our staff may add notes and tags to help look after you (for example allergies or seating preferences). We use this to hold your table, send your confirmation, and recognise you when you visit again.', 'primo-reservations' ) . '</p>'
			. '<p>' . __( 'If you tick the box to hear from us, we also record that choice and when you made it. Reservation details are kept on this website and are not sent to any outside reservation service. Confirmation emails include optional links to Google Calendar and Google Maps that only open if you choose to use them.', 'primo-reservations' ) . '</p>'
			. '<p>' . __( 'You can ask us for a copy of your reservation data, or ask us to erase it. Past reservations are kept without your personal details so we can count how busy we were.', 'primo-reservations' ) . '</p>';
		wp_add_privacy_policy_content( __( 'Primo Reservations', 'primo-reservations' ), wp_kses_post( $text ) );
	}

	private static function pairs( $map ) {
		$out = array();
		foreach ( $map as $name => $value ) {
			if ( '' !== (string) $value ) {
				$out[] = array( 'name' => $name, 'value' => (string) $value );
			}
		}
		return $out;
	}
}
