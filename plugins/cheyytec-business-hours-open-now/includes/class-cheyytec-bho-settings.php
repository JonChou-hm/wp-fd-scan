<?php
/**
 * Settings page and shared data helpers for Cheyytec Business Hours & Open Now.
 *
 * @package CheyytecBusinessHoursOpenNow
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cheyytec_BHO_Settings
 */
class Cheyytec_BHO_Settings {

	const GROUP = 'cheyytec_bho_settings_group';

	/**
	 * Hook registration into WordPress.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Ordered list of weekday numbers (ISO-8601) and their labels.
	 *
	 * @return array<int,string>
	 */
	public static function days() {
		return array(
			1 => __( 'Monday', 'cheyytec-business-hours-open-now' ),
			2 => __( 'Tuesday', 'cheyytec-business-hours-open-now' ),
			3 => __( 'Wednesday', 'cheyytec-business-hours-open-now' ),
			4 => __( 'Thursday', 'cheyytec-business-hours-open-now' ),
			5 => __( 'Friday', 'cheyytec-business-hours-open-now' ),
			6 => __( 'Saturday', 'cheyytec-business-hours-open-now' ),
			7 => __( 'Sunday', 'cheyytec-business-hours-open-now' ),
		);
	}

	/**
	 * Get the saved schedule, guaranteeing every day is present.
	 *
	 * @return array<int,array{closed:int,open:string,close:string}>
	 */
	public static function get_hours() {
		$saved = get_option( CHEYYTEC_BHO_OPTION, array() );
		$hours = array();
		foreach ( array_keys( self::days() ) as $day ) {
			$row              = isset( $saved[ $day ] ) && is_array( $saved[ $day ] ) ? $saved[ $day ] : array();
			$hours[ $day ] = array(
				'closed' => ! empty( $row['closed'] ) ? 1 : 0,
				'open'   => isset( $row['open'] ) ? $row['open'] : '',
				'close'  => isset( $row['close'] ) ? $row['close'] : '',
			);
		}
		return $hours;
	}

	/**
	 * Register the admin menu page.
	 */
	public static function add_page() {
		add_options_page(
			__( 'Business Hours', 'cheyytec-business-hours-open-now' ),
			__( 'Business Hours', 'cheyytec-business-hours-open-now' ),
			'manage_options',
			'cheyytec-bho-settings',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register the setting and its sanitizer.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			CHEYYTEC_BHO_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitize the submitted schedule.
	 *
	 * @param mixed $input Raw option value.
	 * @return array Clean schedule.
	 */
	public static function sanitize( $input ) {
		$clean = array();
		foreach ( array_keys( self::days() ) as $day ) {
			$row              = ( is_array( $input ) && isset( $input[ $day ] ) ) ? $input[ $day ] : array();
			$clean[ $day ] = array(
				'closed' => ( ! empty( $row['closed'] ) ) ? 1 : 0,
				'open'   => self::sanitize_time( isset( $row['open'] ) ? $row['open'] : '' ),
				'close'  => self::sanitize_time( isset( $row['close'] ) ? $row['close'] : '' ),
			);
		}
		return $clean;
	}

	/**
	 * Keep only valid HH:MM (24h) values.
	 *
	 * @param string $value Raw time string.
	 * @return string Valid time or empty string.
	 */
	public static function sanitize_time( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $value ) ) {
			return $value;
		}
		return '';
	}

	/**
	 * Render the settings page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$hours = self::get_hours();
		$days  = self::days();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Business Hours', 'cheyytec-business-hours-open-now' ); ?></h1>
			<p><?php esc_html_e( 'Set your weekly opening hours. Use 24-hour format, e.g. 09:00 or 17:30.', 'cheyytec-business-hours-open-now' ); ?></p>
			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>
				<table class="form-table" role="presentation">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Day', 'cheyytec-business-hours-open-now' ); ?></th>
							<th><?php esc_html_e( 'Closed', 'cheyytec-business-hours-open-now' ); ?></th>
							<th><?php esc_html_e( 'Opens', 'cheyytec-business-hours-open-now' ); ?></th>
							<th><?php esc_html_e( 'Closes', 'cheyytec-business-hours-open-now' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $days as $num => $label ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $label ); ?></th>
							<td>
								<input type="checkbox" name="<?php echo esc_attr( CHEYYTEC_BHO_OPTION . '[' . $num . '][closed]' ); ?>" value="1" <?php checked( $hours[ $num ]['closed'], 1 ); ?> />
							</td>
							<td>
								<input type="time" name="<?php echo esc_attr( CHEYYTEC_BHO_OPTION . '[' . $num . '][open]' ); ?>" value="<?php echo esc_attr( $hours[ $num ]['open'] ); ?>" />
							</td>
							<td>
								<input type="time" name="<?php echo esc_attr( CHEYYTEC_BHO_OPTION . '[' . $num . '][close]' ); ?>" value="<?php echo esc_attr( $hours[ $num ]['close'] ); ?>" />
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'How to display', 'cheyytec-business-hours-open-now' ); ?></h2>
			<p><?php esc_html_e( 'Add these shortcodes to any page, post or widget:', 'cheyytec-business-hours-open-now' ); ?></p>
			<ul>
				<li><code>[cheyytec_opening_hours]</code> — <?php esc_html_e( 'the full weekly schedule.', 'cheyytec-business-hours-open-now' ); ?></li>
				<li><code>[cheyytec_open_now]</code> — <?php esc_html_e( 'a live badge showing if you are open right now.', 'cheyytec-business-hours-open-now' ); ?></li>
			</ul>
		</div>
		<?php
	}
}
