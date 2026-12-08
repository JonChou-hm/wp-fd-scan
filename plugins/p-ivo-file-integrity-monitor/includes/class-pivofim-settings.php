<?php
defined( 'ABSPATH' ) || exit;

/**
 * Registers pivofim_settings via the Settings API and owns both
 * sanitization and field rendering. Pivofim_Admin (admin/class-pivofim-admin.php) only
 * wraps this in a <form> and calls settings_fields()/do_settings_sections()
 * against PIVOFIM_SETTINGS_SLUG — it doesn't know the individual fields.
 */
class Pivofim_Settings {

	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	public static function register_settings() {
		register_setting(
			'pivofim_settings_group',
			'pivofim_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => array(),
			)
		);

		/*
		 * Three sections instead of one so do_settings_sections() renders
		 * three separate <h2>+<table> pairs (the "ledger card" layout) —
		 * purely a rendering grouping. Field names, IDs, and sanitize logic
		 * are untouched; only the 5th add_settings_field() argument changes.
		 */
		add_settings_section( 'pivofim_schedule_section', __( 'Scan Schedule', 'p-ivo-file-integrity-monitor' ), '__return_false', PIVOFIM_SETTINGS_SLUG );
		add_settings_section( 'pivofim_notifications_section', __( 'Notifications', 'p-ivo-file-integrity-monitor' ), '__return_false', PIVOFIM_SETTINGS_SLUG );
		add_settings_section( 'pivofim_exclusions_section', __( 'Exclusions & Data', 'p-ivo-file-integrity-monitor' ), '__return_false', PIVOFIM_SETTINGS_SLUG );

		add_settings_field( 'scan_interval', __( 'Scan interval', 'p-ivo-file-integrity-monitor' ), array( __CLASS__, 'render_scan_interval_field' ), PIVOFIM_SETTINGS_SLUG, 'pivofim_schedule_section' );

		add_settings_field( 'notification_emails', __( 'Email recipients', 'p-ivo-file-integrity-monitor' ), array( __CLASS__, 'render_emails_field' ), PIVOFIM_SETTINGS_SLUG, 'pivofim_notifications_section' );
		add_settings_field( 'notification_cooldown', __( 'Cooldown between email alerts (minutes)', 'p-ivo-file-integrity-monitor' ), array( __CLASS__, 'render_cooldown_field' ), PIVOFIM_SETTINGS_SLUG, 'pivofim_notifications_section' );

		add_settings_field( 'excluded_paths', __( 'Excluded paths', 'p-ivo-file-integrity-monitor' ), array( __CLASS__, 'render_excluded_paths_field' ), PIVOFIM_SETTINGS_SLUG, 'pivofim_exclusions_section' );
		add_settings_field( 'batch_size', __( 'Files per batch', 'p-ivo-file-integrity-monitor' ), array( __CLASS__, 'render_batch_size_field' ), PIVOFIM_SETTINGS_SLUG, 'pivofim_exclusions_section' );
		add_settings_field( 'delete_data_on_uninstall', __( 'Data deletion', 'p-ivo-file-integrity-monitor' ), array( __CLASS__, 'render_delete_on_uninstall_field' ), PIVOFIM_SETTINGS_SLUG, 'pivofim_exclusions_section' );
	}

	/**
	 * Re-validates every field server-side: a crafted POST must not be able to
	 * store anything the form could not have produced (an unknown interval, an
	 * out-of-range batch size, ...).
	 */
	public static function sanitize_settings( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = get_option( 'pivofim_settings', array() );

		return array(
			'scan_interval'            => self::sanitize_scan_interval( isset( $input['scan_interval'] ) ? $input['scan_interval'] : '' ),
			'notification_emails'      => self::sanitize_emails( isset( $input['notification_emails'] ) ? $input['notification_emails'] : '', self::previous( $current, 'notification_emails' ) ),
			'excluded_paths'           => self::sanitize_excluded_paths( isset( $input['excluded_paths'] ) ? $input['excluded_paths'] : '' ),
			'batch_size'               => self::sanitize_batch_size( isset( $input['batch_size'] ) ? $input['batch_size'] : 0 ),
			'notification_cooldown'    => self::sanitize_cooldown( isset( $input['notification_cooldown'] ) ? $input['notification_cooldown'] : 0 ),
			'delete_data_on_uninstall' => ! empty( $input['delete_data_on_uninstall'] ),
		);
	}

	private static function previous( array $current, $key ) {
		return isset( $current[ $key ] ) && is_array( $current[ $key ] ) ? $current[ $key ] : array();
	}

	private static function sanitize_scan_interval( $value ) {
		$default = Pivofim_Activator::get_default_interval();
		$allowed = Pivofim_Activator::get_allowed_intervals();

		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	/**
	 * An empty field is a deliberate, valid configuration ("no email
	 * notifications, rely on the Dashboard instead"), distinct from a
	 * non-empty field that fails to parse into any valid address (a typo, not
	 * an intentional opt-out) -- only the latter is rejected, keeping the
	 * previous recipients.
	 */
	private static function sanitize_emails( $value, array $previous ) {
		$lines  = is_array( $value ) ? $value : preg_split( '/[\r\n,]+/', (string) $value );
		$emails = array();
		$blank  = true;

		foreach ( $lines as $line ) {
			if ( '' !== trim( (string) $line ) ) {
				$blank = false;
			}

			$line = sanitize_email( trim( $line ) );

			if ( is_email( $line ) ) {
				$emails[] = $line;
			}
		}

		$emails = array_values( array_unique( $emails ) );

		if ( empty( $emails ) && ! $blank ) {
			add_settings_error(
				'pivofim_settings',
				'pivofim_email_invalid',
				__( "That doesn't look like a valid email address. Email recipients were not changed.", 'p-ivo-file-integrity-monitor' )
			);

			return $previous;
		}

		return $emails;
	}

	private static function sanitize_excluded_paths( $value ) {
		$lines    = is_array( $value ) ? $value : preg_split( '/[\r\n]+/', (string) $value );
		$patterns = array();

		foreach ( $lines as $line ) {
			$line = trim( wp_strip_all_tags( $line ) );

			if ( '' !== $line ) {
				$patterns[] = $line;
			}
		}

		return array_values( array_unique( $patterns ) );
	}

	private static function sanitize_batch_size( $value ) {
		$value = (int) $value;

		if ( $value < 50 ) {
			return 50;
		}

		return $value > 5000 ? 5000 : $value;
	}

	/**
	 * The form field shows/accepts minutes (1-1440); pivofim_settings
	 * keeps storing notification_cooldown in seconds. This is the only place
	 * that converts between the two — bounds are exact multiples of
	 * MINUTE_IN_SECONDS, so no rounding drift at either edge.
	 */
	private static function sanitize_cooldown( $value ) {
		$min_minutes = 1;
		$max_minutes = (int) ( DAY_IN_SECONDS / MINUTE_IN_SECONDS );

		$minutes = max( $min_minutes, min( $max_minutes, (int) $value ) );

		return $minutes * MINUTE_IN_SECONDS;
	}

	/**
	 * A select with every allowed interval. The scan runs once a day at a
	 * fixed time of day; the other intervals start counting from the moment
	 * the setting is saved.
	 */
	public static function render_scan_interval_field() {
		$settings = get_option( 'pivofim_settings', array() );
		$current  = isset( $settings['scan_interval'] ) ? $settings['scan_interval'] : Pivofim_Activator::get_default_interval();
		$allowed  = Pivofim_Activator::get_allowed_intervals();

		echo '<select name="pivofim_settings[scan_interval]">';

		foreach ( $allowed as $key ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $key ),
				selected( $current, $key, false ),
				esc_html( Pivofim_Scan_Schedule::get_interval_label( $key ) )
			);
		}

		echo '</select>';
		echo '<p class="description">' . sprintf(
			/* translators: %s: time of day of the daily scan, e.g. "03:00" */
			esc_html__( 'Once daily scans run at %s (site time); the other intervals start from the moment you save.', 'p-ivo-file-integrity-monitor' ),
			esc_html( Pivofim_Scan_Schedule::START_TIME )
		) . '</p>';
	}

	public static function render_emails_field() {
		$settings = get_option( 'pivofim_settings', array() );
		$emails   = isset( $settings['notification_emails'] ) && is_array( $settings['notification_emails'] ) ? $settings['notification_emails'] : array();

		printf(
			'<textarea name="pivofim_settings[notification_emails]" rows="4" cols="50" class="large-text">%s</textarea>',
			esc_textarea( implode( "\n", $emails ) )
		);
		echo '<p class="description">' . esc_html__( 'One email per line. Leave empty to turn off email notifications and rely on the Dashboard instead.', 'p-ivo-file-integrity-monitor' ) . '</p>';
	}

	public static function render_excluded_paths_field() {
		$settings = get_option( 'pivofim_settings', array() );
		$patterns = isset( $settings['excluded_paths'] ) && is_array( $settings['excluded_paths'] ) ? $settings['excluded_paths'] : array();

		printf(
			'<textarea name="pivofim_settings[excluded_paths]" rows="4" cols="50" class="large-text">%s</textarea>',
			esc_textarea( implode( "\n", $patterns ) )
		);
		echo '<p class="description">' . esc_html__( 'One pattern per line. A file is skipped if its path contains any of these strings.', 'p-ivo-file-integrity-monitor' ) . '</p>';
	}

	public static function render_batch_size_field() {
		$settings = get_option( 'pivofim_settings', array() );
		$value    = isset( $settings['batch_size'] ) ? (int) $settings['batch_size'] : 500;

		printf(
			'<input type="number" min="50" max="5000" step="50" name="pivofim_settings[batch_size]" value="%d" class="small-text" />',
			esc_attr( $value )
		);
	}

	public static function render_cooldown_field() {
		$settings    = get_option( 'pivofim_settings', array() );
		$seconds     = isset( $settings['notification_cooldown'] ) ? (int) $settings['notification_cooldown'] : 15 * MINUTE_IN_SECONDS;
		$minutes     = (int) round( $seconds / MINUTE_IN_SECONDS );
		$max_minutes = (int) ( DAY_IN_SECONDS / MINUTE_IN_SECONDS );

		printf(
			'<input type="number" min="1" max="%1$d" step="1" name="pivofim_settings[notification_cooldown]" value="%2$d" class="small-text" />',
			esc_attr( $max_minutes ),
			esc_attr( $minutes )
		);
		echo '<p class="description">' . esc_html__( 'Minimum time between email notifications, to group multiple detected changes into one email instead of sending several in a row.', 'p-ivo-file-integrity-monitor' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Setting this below your scan interval means you may receive an email after every scan. Setting it above groups changes from multiple scans into fewer emails, at the cost of a delayed alert.', 'p-ivo-file-integrity-monitor' ) . '</p>';
	}

	public static function render_delete_on_uninstall_field() {
		$settings = get_option( 'pivofim_settings', array() );
		$checked  = ! empty( $settings['delete_data_on_uninstall'] );

		printf(
			'<label><input type="checkbox" name="pivofim_settings[delete_data_on_uninstall]" value="1"%s /> %s</label>',
			checked( $checked, true, false ),
			esc_html__( 'Delete all P-ivo File Integrity Monitor tables and data when the plugin is deleted (not just deactivated). If disabled, the data stays in the database.', 'p-ivo-file-integrity-monitor' )
		);
	}
}
