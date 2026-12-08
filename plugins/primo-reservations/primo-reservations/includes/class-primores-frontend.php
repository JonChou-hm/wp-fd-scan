<?php
defined( 'ABSPATH' ) || exit;

/**
 * Guest-facing booking form ([primores_booking]) and the cancel-by-link page.
 */
class Primores_Frontend {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_shortcode( 'primores_booking', array( __CLASS__, 'shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'manage_page' ), 1 );
	}

	public static function register_assets() {
		wp_register_style( 'primores-booking', PRIMORES_URL . 'assets/booking.css', array(), PRIMORES_VERSION );
		$colors = Primores_Settings::colors_css();
		if ( $colors ) {
			wp_add_inline_style( 'primores-booking', $colors );
		}
		wp_register_script( 'primores-booking', PRIMORES_URL . 'assets/booking.js', array(), PRIMORES_VERSION, true );
		wp_register_script( 'primores-manage', PRIMORES_URL . 'assets/manage.js', array(), PRIMORES_VERSION, true );
		wp_localize_script( 'primores-booking', 'PRIMORES_BOOK', array(
			'rest'       => esc_url_raw( rest_url( Primores_REST::NS ) ),
			'today'      => current_datetime()->format( 'Y-m-d' ),
			'maxDate'    => current_datetime()->modify( '+' . (int) Primores_Settings::get( 'window_days' ) . ' days' )->format( 'Y-m-d' ),
			'maxParty'   => (int) Primores_Settings::get( 'max_party_online' ),
			'phone'      => Primores_Settings::get( 'phone' ),
			'message'    => Primores_Settings::get( 'booking_message' ),
			'optin'      => Primores_Settings::get( 'optin_enabled' ) ? Primores_Settings::optin_label() : '',
			'timeFormat' => false !== stripos( get_option( 'time_format', 'g:i a' ), 'H' ) ? '24' : '12',
		) );
	}

	/**
	 * [primores_booking title="" party="2" button_text="" accent="#hex"]
	 *
	 * Add-ons can accept more attributes (filter "shortcode_atts_primores_booking") and add
	 * content above or below the form (filters "primores_booking_before" and "primores_booking_after").
	 */
	public static function shortcode( $atts ) {
		$a = shortcode_atts( array(
			'title'        => __( 'Reserve a table', 'primo-reservations' ),
			'button_text'  => __( 'Find a table', 'primo-reservations' ),
			'accent'       => '',
			'party'        => '2',
		), $atts, 'primores_booking' );

		if ( ! wp_script_is( 'primores-booking', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'primores-booking' );
		wp_enqueue_script( 'primores-booking' );

		$style  = '';
		$accent = sanitize_hex_color( $a['accent'] );
		if ( $accent ) {
			$style = '--hlb-accent:' . $accent . ';';
		}
		$form = sprintf(
			'<div class="hlb" data-title="%1$s" data-button="%2$s" data-party="%3$d"><noscript>%4$s</noscript></div>',
			esc_attr( $a['title'] ),
			esc_attr( $a['button_text'] ),
			max( 1, (int) $a['party'] ),
			esc_html__( 'Please enable JavaScript to book a table.', 'primo-reservations' )
		);
		$before = (string) apply_filters( 'primores_booking_before', '', $a );
		$after  = (string) apply_filters( 'primores_booking_after', '', $a );
		return '<div class="hlb-wrap" style="' . esc_attr( $style ) . '">' . $before . $form . $after . '</div>';
	}

	/** ?hl_manage=CODE&t=TOKEN — lets a guest view and cancel their reservation. */
	public static function manage_page() {
		if ( empty( $_GET['hl_manage'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view parameter; nothing is changed.
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex' );
		$code  = strtoupper( sanitize_text_field( wp_unslash( $_GET['hl_manage'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public cancel link, authenticated by its secret token (hash_equals below), not by a nonce.
		$token = isset( $_GET['t'] ) ? sanitize_text_field( wp_unslash( $_GET['t'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The secret token itself is the authentication for this link.
		$row   = Primores_DB::get_reservation_by_code( $code );
		$valid = $row && $token && hash_equals( $row->token_hash, Primores_DB::token_hash( $token ) );
		$r     = $valid ? Primores_DB::format_reservation( $row ) : null;
		$name  = Primores_Settings::get( 'restaurant_name' );
		?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?php echo esc_html( $name ); ?> · <?php esc_html_e( 'Your reservation', 'primo-reservations' ); ?></title>
<?php
self::register_assets();
/**
 * Fires on the guest's "Your reservation" page before its styles print; add-ons enqueue their own here.
 *
 * @param array|null $r The reservation, or null when the link isn't valid.
 */
do_action( 'primores_manage_page_assets', $r );
wp_print_styles( array_merge( array( 'primores-booking' ), (array) apply_filters( 'primores_manage_page_styles', array(), $r ) ) ); // Registered stylesheets (and the colours from Settings, added inline).
?>
</head>
<body class="hlb-manage-body">
<div class="hlb hlb-manage">
	<h2 class="hlb-title"><?php echo esc_html( $name ); ?></h2>
	<?php if ( ! $r ) : ?>
		<p><?php esc_html_e( 'We could not find that reservation. Please call us for help.', 'primo-reservations' ); ?></p>
	<?php else : ?>
		<div class="hlb-summary">
			<div><span><?php esc_html_e( 'Name', 'primo-reservations' ); ?></span><b><?php echo esc_html( $r['first_name'] . ' ' . $r['last_name'] ); ?></b></div>
			<div><span><?php esc_html_e( 'Date', 'primo-reservations' ); ?></span><b><?php echo esc_html( Primores_Emails::nice_date( $r['date'] ) ); ?></b></div>
			<div><span><?php esc_html_e( 'Time', 'primo-reservations' ); ?></span><b><?php echo esc_html( Primores_Emails::nice_time( $r['time'] ) ); ?></b></div>
			<div><span><?php esc_html_e( 'Guests', 'primo-reservations' ); ?></span><b><?php echo (int) $r['party_size']; ?></b></div>
			<div><span><?php esc_html_e( 'Confirmation #', 'primo-reservations' ); ?></span><b><?php echo esc_html( $r['code'] ); ?></b></div>
		</div>
		<?php if ( 'cancelled' === $r['status'] ) : ?>
			<p class="hlb-msg"><?php esc_html_e( 'This reservation has been cancelled.', 'primo-reservations' ); ?></p>
		<?php elseif ( in_array( $r['status'], array( 'booked', 'confirmed' ), true ) ) : ?>
			<p id="hlb-cancel-msg" class="hlb-msg" hidden></p>
			<button id="hlb-cancel" class="hlb-btn hlb-btn-danger"><?php esc_html_e( 'Cancel my reservation', 'primo-reservations' ); ?></button>
			<?php
			wp_localize_script( 'primores-manage', 'PRIMORES_MANAGE', array(
				'url'     => esc_url_raw( rest_url( Primores_REST::NS . '/public/cancel' ) ),
				'code'    => $r['code'],
				'token'   => $token,
				'confirm' => __( 'Cancel this reservation?', 'primo-reservations' ),
				'done'    => __( 'Your reservation has been cancelled. We hope to see you another time.', 'primo-reservations' ),
			) );
			?>
		<?php endif; ?>
		<?php
		/**
		 * Fires on the guest's "Your reservation" page, below the reservation details.
		 *
		 * @param array  $r     The reservation.
		 * @param string $token The secret token from the guest's link.
		 */
		do_action( 'primores_manage_page', $r, $token );
		?>
		<?php if ( Primores_Settings::get( 'phone' ) ) : ?>
			<p class="hlb-fine"><?php esc_html_e( 'To change your reservation, call us at', 'primo-reservations' ); ?> <?php echo esc_html( Primores_Settings::get( 'phone' ) ); ?>.</p>
		<?php endif; ?>
	<?php endif; ?>
	<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>">&larr; <?php echo esc_html( $name ); ?></a></p>
</div>
<?php wp_print_scripts( array_merge( array( 'primores-manage' ), (array) apply_filters( 'primores_manage_page_scripts', array(), $r ) ) ); ?>
</body>
</html>
		<?php
		exit;
	}
}
