<?php
/**
 * Settings › BooknTalk: the site owner's username and the default for the "Booking by BooknTalk" line.
 *
 * @package BooknTalk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page.
 */
class BooknTalk_Settings {

	const OPTION_USERNAME = 'bookntalk_username';
	const OPTION_BRANDING = 'bookntalk_branding';
	const PAGE            = 'bookntalk';

	/**
	 * Hooks the page in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Adds Settings › BooknTalk.
	 */
	public static function menu() {
		add_options_page(
			__( 'BooknTalk', 'bookntalk-booking-widget' ),
			__( 'BooknTalk', 'bookntalk-booking-widget' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'page' )
		);
	}

	/**
	 * Registers the two options and their fields.
	 */
	public static function register() {
		register_setting(
			self::PAGE,
			self::OPTION_USERNAME,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_username' ),
				'default'           => '',
				'show_in_rest'      => true,
			)
		);
		register_setting(
			self::PAGE,
			self::OPTION_BRANDING,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_branding' ),
				'default'           => '1',
				'show_in_rest'      => true,
			)
		);

		add_settings_section( 'bookntalk_main', '', '__return_false', self::PAGE );

		add_settings_field(
			self::OPTION_USERNAME,
			__( 'Your BooknTalk username', 'bookntalk-booking-widget' ),
			array( __CLASS__, 'username_field' ),
			self::PAGE,
			'bookntalk_main',
			array( 'label_for' => self::OPTION_USERNAME )
		);
		add_settings_field(
			self::OPTION_BRANDING,
			__( 'Signature', 'bookntalk-booking-widget' ),
			array( __CLASS__, 'branding_field' ),
			self::PAGE,
			'bookntalk_main'
		);
	}

	/**
	 * Accepts a username or a pasted BooknTalk link and keeps the username.
	 *
	 * @param mixed $value Raw input.
	 * @return string Username.
	 */
	public static function sanitize_username( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '#^https?://[^/]+/([^/?\#]+)#i', $value, $m ) ) {
			$value = $m[1];
		}
		return sanitize_title( $value );
	}

	/**
	 * The checkbox posts nothing when unticked.
	 *
	 * @param mixed $value Raw input.
	 * @return string '1' or '0'.
	 */
	public static function sanitize_branding( $value ) {
		return '1' === (string) $value ? '1' : '0';
	}

	/**
	 * Username field.
	 */
	public static function username_field() {
		$value = (string) get_option( self::OPTION_USERNAME, '' );
		printf(
			'<code>%s/</code><input type="text" class="regular-text" id="%s" name="%s" value="%s" placeholder="yourname" />',
			esc_html( BooknTalk_Widget::origin() ),
			esc_attr( self::OPTION_USERNAME ),
			esc_attr( self::OPTION_USERNAME ),
			esc_attr( $value )
		);
		echo '<p class="description">' . esc_html__( 'The part of your booking page address after bookntalk.com/. With it set, a widget only needs the event’s short name, e.g. [bookntalk event="intro-call"].', 'bookntalk-booking-widget' ) . '</p>';
	}

	/**
	 * Branding field.
	 */
	public static function branding_field() {
		$on = '1' === (string) get_option( self::OPTION_BRANDING, '1' );
		printf(
			'<label><input type="checkbox" name="%s" value="1" %s /> %s</label>',
			esc_attr( self::OPTION_BRANDING ),
			checked( $on, true, false ),
			esc_html__( 'Show “Booking by BooknTalk” under widgets', 'bookntalk-booking-widget' )
		);
		echo '<p class="description">' . esc_html__( 'The default for every widget. Each widget can still switch it on or off.', 'bookntalk-booking-widget' ) . '</p>';
	}

	/**
	 * The page itself, with a short how-to under the form.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'BooknTalk', 'bookntalk-booking-widget' ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::PAGE );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>

			<?php self::events_table(); ?>

			<h2><?php esc_html_e( 'Adding a widget', 'bookntalk-booking-widget' ); ?></h2>
			<p><?php esc_html_e( 'In the block editor, add the “BooknTalk Booking” block. Anywhere else (classic editor, widgets, page builders), use the shortcode:', 'bookntalk-booking-widget' ); ?></p>
			<table class="widefat striped" style="max-width:860px">
				<tbody>
					<tr><td><code>[bookntalk event="intro-call"]</code></td><td><?php esc_html_e( 'The calendar, inline in the page.', 'bookntalk-booking-widget' ); ?></td></tr>
					<tr><td><code>[bookntalk event="intro-call" size="compact"]</code></td><td><?php esc_html_e( 'Smaller, for sidebars (from 280px wide).', 'bookntalk-booking-widget' ); ?></td></tr>
					<tr><td><code>[bookntalk event="intro-call" type="floating" label="Book a call" color="#2c3930"]</code></td><td><?php esc_html_e( 'A button in the corner of the page; a click opens the calendar on top.', 'bookntalk-booking-widget' ); ?></td></tr>
					<tr><td><code>[bookntalk event="intro-call" type="popup" label="Book a call"]</code></td><td><?php esc_html_e( 'A button where you put it; a click opens the calendar on top.', 'bookntalk-booking-widget' ); ?></td></tr>
					<tr><td><code>[bookntalk event="https://bookntalk.com/yourname/e/intro-call"]</code></td><td><?php esc_html_e( 'A full event link works too, with no username set.', 'bookntalk-booking-widget' ); ?></td></tr>
					<tr><td><code>branding="off"</code></td><td><?php esc_html_e( 'Leaves out the “Booking by BooknTalk” line for one widget.', 'bookntalk-booking-widget' ); ?></td></tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * The user's events with a ready shortcode each, so nobody has to work out an event's short name.
	 */
	private static function events_table() {
		$username = (string) get_option( self::OPTION_USERNAME, '' );
		if ( '' === $username ) {
			return;
		}
		$events = BooknTalk_Events::fetch( $username );
		?>
		<h2><?php esc_html_e( 'Your events', 'bookntalk-booking-widget' ); ?></h2>
		<?php if ( is_wp_error( $events ) ) : ?>
			<div class="notice notice-warning inline"><p><?php echo esc_html( $events->get_error_message() ); ?></p></div>
		<?php elseif ( empty( $events ) ) : ?>
			<p><?php esc_html_e( 'Your BooknTalk account has no public events yet.', 'bookntalk-booking-widget' ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'In the block editor, pick one from the list in the “BooknTalk Booking” block. Elsewhere, copy its shortcode.', 'bookntalk-booking-widget' ); ?></p>
			<table class="widefat striped" style="max-width:860px">
				<tbody>
					<?php foreach ( $events as $event ) : ?>
						<tr>
							<td><?php echo esc_html( $event['title'] ); ?></td>
							<td><input type="text" readonly class="large-text code" onfocus="this.select()" value="<?php echo esc_attr( '[bookntalk event="' . $event['slug'] . '"]' ); ?>" /></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}
}
