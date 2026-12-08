<?php
/**
 * Plugin Name:       Booking Calendar Schedule Form
 * Description:       Customizable booking calendar & schedule form for hotels, rentals, and appointments. Shortcode [qbwdgt_booking]. Enhanced with security improvements and performance optimizations.
 * Version:           1.1.9
 * Author:            Ayesha Tariq
 * Author URI:        https://profiles.wordpress.org/ayeshatariq1/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       quick-booking-widget
 * Requires at least: 5.6
 * Requires PHP:      7.4
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// Keep at 1.1.9 for WordPress.org / SVN — bump QBWDGT_SCHEMA_REV when DB/code needs upgrade without a public version bump.
define( 'QBWDGT_VERSION', '1.1.9' );
define( 'QBWDGT_SCHEMA_REV', 3 );
define( 'QBWDGT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'QBWDGT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Gumroad product_id (from License key module on product content page — NOT the permalink).
 * Override in wp-config.php: define( 'QBWDGT_GUMROAD_PRODUCT_ID', 'your-product-id' );
 */
if ( ! defined( 'QBWDGT_GUMROAD_PRODUCT_ID' ) ) {
	define( 'QBWDGT_GUMROAD_PRODUCT_ID', 'TNhIxzTZcgN2veXU08be8Q==' );
}

/**
 * Gumroad purchase URL — edit once here.
 * Example: https://yourname.gumroad.com/l/quick-booking-widget-pro
 */
if ( ! defined( 'QBWDGT_GUMROAD_BUY_URL' ) ) {
	define( 'QBWDGT_GUMROAD_BUY_URL', 'https://tariqayesha1.gumroad.com/l/tweoln' );
}

/**
 * Gumroad permalink slug (fallback for license API) — from /l/tweoln
 */
if ( ! defined( 'QBWDGT_GUMROAD_PRODUCT_PERMALINK' ) ) {
	define( 'QBWDGT_GUMROAD_PRODUCT_PERMALINK', 'tweoln' );
}

if ( ! class_exists( 'QBWDGT_License_Client', false ) ) {
	require_once QBWDGT_PLUGIN_DIR . 'includes/class-license-client.php';
}
require_once QBWDGT_PLUGIN_DIR . 'admin/pro-features.php';

register_activation_hook( __FILE__, 'qbwdgt_activate_plugin' );

/**
 * Create or upgrade DB schema (activation + version bumps).
 */
function qbwdgt_install_database_schema() {
	global $wpdb;

	$table   = $wpdb->prefix . 'quick_bookings';
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE IF NOT EXISTS $table (
        id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        arrival_date    DATE            NOT NULL,
        arrival_time    TIME            NOT NULL,
        return_date     DATE            NOT NULL,
        return_time     TIME            NOT NULL,
        customer_name   VARCHAR(120)    NOT NULL DEFAULT '',
        customer_email  VARCHAR(180)    NOT NULL DEFAULT '',
        customer_phone  VARCHAR(40)     NOT NULL DEFAULT '',
        guests          SMALLINT UNSIGNED NOT NULL DEFAULT 1,
        booking_notes   TEXT            NULL,
        status          VARCHAR(30)     NOT NULL DEFAULT 'pending',
        created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset;";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
	qbwdgt_upgrade_booking_columns();
	update_option( 'qbwdgt_db_version', QBWDGT_VERSION );
	if ( defined( 'QBWDGT_SCHEMA_REV' ) ) {
		update_option( 'qbwdgt_schema_rev', (int) QBWDGT_SCHEMA_REV );
	}
}

/**
 * Activation callback.
 */
function qbwdgt_activate_plugin() {
	qbwdgt_install_database_schema();
}

/**
 * Ensure guests / notes columns exist (dbDelta sometimes skips on existing tables).
 */
function qbwdgt_upgrade_booking_columns() {
	global $wpdb;
	$table = esc_sql( $wpdb->prefix . 'quick_bookings' );
	$prev  = $wpdb->suppress_errors( true );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is a known, esc_sql()-escaped identifier (wpdb prefix + fixed literal), not user input.
	$rows = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`", ARRAY_A );
	$wpdb->suppress_errors( $prev );
	$cols = array();
	if ( is_array( $rows ) ) {
		foreach ( $rows as $row ) {
			if ( ! empty( $row['Field'] ) ) {
				$cols[] = (string) $row['Field'];
			}
		}
	}
	if ( empty( $cols ) ) {
		return;
	}
	if ( ! in_array( 'guests', $cols, true ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Required one-time schema migration for existing plugin installations; $table is a known, esc_sql()-escaped identifier.
		$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN guests SMALLINT UNSIGNED NOT NULL DEFAULT 1" );
	}
	if ( ! in_array( 'booking_notes', $cols, true ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Required one-time schema migration for existing plugin installations; $table is a known, esc_sql()-escaped identifier.
		$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN booking_notes TEXT NULL" );
	}
}

/**
 * Skip DB work while WordPress is installing/updating plugins (prevents update failures).
 *
 * @return bool
 */
function qbwdgt_is_plugin_updating() {
	if ( defined( 'WP_INSTALLING' ) && WP_INSTALLING ) {
		return true;
	}

	if ( wp_doing_ajax() ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only upgrader action name.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( in_array( $action, array( 'update-plugin', 'install-plugin', 'activate-plugin', 'update-selected' ), true ) ) {
			return true;
		}
	}

	global $pagenow;
	if ( isset( $pagenow ) && 'update.php' === $pagenow ) {
		return true;
	}

	return false;
}

/**
 * Run DB upgrade when schema rev increases (public plugin version stays 1.1.9 for SVN).
 */
function qbwdgt_maybe_upgrade_db() {
	if ( qbwdgt_is_plugin_updating() ) {
		return;
	}

	$need_rev = defined( 'QBWDGT_SCHEMA_REV' ) ? (int) QBWDGT_SCHEMA_REV : 0;
	$have_rev = (int) get_option( 'qbwdgt_schema_rev', 0 );
	if ( $need_rev > 0 && $have_rev >= $need_rev ) {
		return;
	}

	// Legacy installs only tracked qbwdgt_db_version (e.g. 2.0.38) — still upgrade once via schema rev.
	qbwdgt_install_database_schema();
}

add_action( 'plugins_loaded', 'qbwdgt_maybe_upgrade_db', 5 );

$qbwdgt_features_file = QBWDGT_PLUGIN_DIR . 'includes/features.php';
if ( ! is_readable( $qbwdgt_features_file ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p><strong>Booking Calendar:</strong> ';
			esc_html_e( 'Incomplete plugin upload. Upload the full folder including the includes/ directory.', 'quick-booking-widget' );
			echo '</p></div>';
		}
	);
	return;
}
require_once $qbwdgt_features_file;

$qbwdgt_elementor_file = QBWDGT_PLUGIN_DIR . 'includes/elementor.php';
if ( is_readable( $qbwdgt_elementor_file ) ) {
	require_once $qbwdgt_elementor_file;
}

/**
 * AJAX URL — always match site protocol (fixes HTTP 0 on HTTPS sites).
 *
 * @return string
 */
function qbwdgt_ajax_url() {
	$url = admin_url( 'admin-ajax.php' );
	if ( is_ssl() ) {
		$url = set_url_scheme( $url, 'https' );
	}
	return esc_url_raw( $url );
}

/**
 * Default form style & label settings.
 *
 * @return array<string,string>
 */
function qbwdgt_default_settings() {
	return array(
		'form_title'       => 'Book Your Schedule',
		'business_type'    => 'hotel',
		'theme_preset'     => 'dark_gold',
		'accent_color'     => '#f5c518',
		'accent_text'      => '#111111',
		'panel_bg'         => 'rgba(15,15,15,0.93)',
		'wrapper_bg'       => 'dark_stripes',
		'text_color'       => '#ffffff',
		'label_color'      => '#c8c8c8',
		'input_bg'         => 'rgba(255,255,255,0.06)',
		'input_text'       => '#ffffff',
		'border_radius'    => '12',
		'title_size'       => '26',
		'font_family'      => 'barlow',
		'btn_step1'          => 'Next',
		'btn_step2'          => 'Complete booking',
		'show_progress_tracker' => '1',
		'display_mode'       => 'inline',
		'inline_layout_mode' => 'horizontal',
		'inline_guests_same_row' => '0',
		'popup_trigger_text' => 'Book Now',
		'layout_structure'   => 'horizontal',
		'fields_columns'     => '4',
		'flex_align'         => 'stretch',
		'flex_justify'       => 'flex-end',
		'title_weight'       => '800',
		'body_font_weight'   => '500',
		'max_width'          => '100%',
		'field_input_width'    => '100%',
		'popup_max_width'      => '720px',
		'popup_fields_per_row' => '2',
		'fw_arrival_date'      => '50%',
		'fw_arrival_time'      => '50%',
		'fw_return_date'       => '50%',
		'fw_return_time'       => '50%',
		'fw_guests'            => '100%',
		'fw_customer_name'     => '50%',
		'fw_customer_email'    => '50%',
		'fw_customer_phone'    => '100%',
		'fw_booking_notes'     => '100%',
		'show_field_icons'     => '1',
		'field_icon_color'     => '#f5c518',
		'field_icon_size'      => '18',
		'custom_css'           => '',
		'thank_you_url'      => '',
		'show_guests_field'  => '1',
		'guests_label'       => 'Number of Guests',
		'show_notes_field'   => '1',
		'min_stay_days'      => '0',
		'max_stay_days'      => '0',
		'min_days_ahead'     => '0',
		'max_days_ahead'     => '0',
		'use_flatpickr'      => '1',
		'admin_email_subject' => 'New Booking #{booking_id} - {site_name}',
		'admin_email_body'    => "New booking received:\n\nName: {name}\nEmail: {email}\nPhone: {phone}\nGuests: {guests}\nArrival: {arrival_date} at {arrival_time}\nReturn: {return_date} at {return_time}\nNotes: {notes}",
		'customer_email_subject' => 'Booking Received | {site_name}',
		'customer_email_body'    => "Hi {name},\n\nThank you! Your booking has been received.\n\nBooking ID: #{booking_id}\nArrival: {arrival_date} at {arrival_time}\nReturn: {return_date} at {return_time}\nGuests: {guests}\n\nPayment method: {payment_method_label}\nPayment status: {payment_status_label}\n\nOnline meeting: {online_meeting_url}\n\n-- {site_name}",
	);
}

/**
 * Layout + display options (admin defaults, overridable via shortcode).
 *
 * @param array<string,string>|string $atts Shortcode attributes.
 * @return array<string,string>
 */
function qbwdgt_parse_layout_atts( $atts ) {
	$s    = qbwdgt_get_settings();
	$atts = shortcode_atts(
		array(
			'mode'      => isset( $s['display_mode'] ) ? $s['display_mode'] : 'inline',
			'layout'    => isset( $s['layout_structure'] ) ? $s['layout_structure'] : 'horizontal',
			'trigger'   => isset( $s['popup_trigger_text'] ) ? $s['popup_trigger_text'] : 'Book Now',
			'align'     => isset( $s['flex_align'] ) ? $s['flex_align'] : 'stretch',
			'columns'   => isset( $s['fields_columns'] ) ? $s['fields_columns'] : '4',
			'max_width' => isset( $s['max_width'] ) ? $s['max_width'] : '100%',
		),
		is_array( $atts ) ? $atts : array(),
		'qbwdgt_booking'
	);

	$modes = array( 'inline', 'popup' );
	if ( ! in_array( $atts['mode'], $modes, true ) ) {
		$atts['mode'] = 'inline';
	}

	$layouts = array( 'horizontal', 'stacked', 'compact' );
	if ( ! in_array( $atts['layout'], $layouts, true ) ) {
		$atts['layout'] = 'horizontal';
	}

	$aligns = array( 'start', 'center', 'end', 'stretch' );
	if ( ! in_array( $atts['align'], $aligns, true ) ) {
		$atts['align'] = 'stretch';
	}

	$cols = array( '1', '2', '4' );
	if ( ! in_array( (string) $atts['columns'], $cols, true ) ) {
		$atts['columns'] = '4';
	}

	$atts['trigger']   = sanitize_text_field( $atts['trigger'] );
	$atts['max_width'] = qbwdgt_sanitize_max_width( $atts['max_width'] );

	return $atts;
}

/**
 * @param string $value Max width.
 * @return string
 */
function qbwdgt_sanitize_max_width( $value ) {
	$value = sanitize_text_field( $value );
	if ( preg_match( '/^(\d{3,4}px|100%)$/', $value ) ) {
		return $value;
	}
	return '100%';
}

/**
 * Input field width (Contact Form 7 style).
 *
 * @param string $value Width.
 * @return string
 */
function qbwdgt_sanitize_field_width( $value ) {
	$value = sanitize_text_field( (string) $value );
	if ( preg_match( '/^(100%|75%|50%)$/', $value ) ) {
		return $value;
	}
	if ( preg_match( '/^(\d{2,4})px$/', $value, $m ) ) {
		$px = (int) $m[1];
		if ( $px >= 120 && $px <= 800 ) {
			return $px . 'px';
		}
	}
	return '100%';
}

/**
 * Allowed column width (% of row) per field — Contact Form style.
 *
 * @param string $value Width.
 * @return string
 */
function qbwdgt_sanitize_field_col_width( $value ) {
	$allowed = array( '25%', '33%', '50%', '66%', '75%', '100%' );
	$value   = sanitize_text_field( (string) $value );
	return in_array( $value, $allowed, true ) ? $value : '100%';
}

/**
 * Default % width per field key.
 *
 * @return array<string,string>
 */
function qbwdgt_default_field_col_widths() {
	return array(
		'arrival_date'   => '50%',
		'arrival_time'   => '50%',
		'return_date'    => '50%',
		'return_time'    => '50%',
		'guests'         => '100%',
		'customer_name'  => '50%',
		'customer_email' => '50%',
		'customer_phone' => '100%',
		'booking_notes'  => '100%',
	);
}

/**
 * Admin labels for per-field width settings.
 *
 * @return array<string,string>
 */
function qbwdgt_field_layout_labels() {
	$labels   = qbwdgt_get_field_labels();
	$s        = qbwdgt_get_settings();
	$defaults = array(
		'arrival_date'   => $labels['date1'],
		'arrival_time'   => $labels['time1'],
		'return_date'    => $labels['date2'],
		'return_time'    => $labels['time2'],
		'guests'         => isset( $s['guests_label'] ) ? $s['guests_label'] : __( 'Number of guests', 'quick-booking-widget' ),
		'customer_name'  => __( 'Full name', 'quick-booking-widget' ),
		'customer_email' => __( 'Email', 'quick-booking-widget' ),
		'customer_phone' => __( 'Phone', 'quick-booking-widget' ),
		'booking_notes'  => __( 'Special requests', 'quick-booking-widget' ),
	);
	return $defaults;
}

/**
 * @param string $key Field key (arrival_date, customer_name, …).
 * @return string e.g. 50%
 */
function qbwdgt_get_field_col_width( $key ) {
	$s       = qbwdgt_get_settings();
	$opt_key = 'fw_' . $key;
	if ( isset( $s[ $opt_key ] ) ) {
		return qbwdgt_sanitize_field_col_width( $s[ $opt_key ] );
	}
	$defaults = qbwdgt_default_field_col_widths();
	if ( isset( $defaults[ $key ] ) ) {
		return $defaults[ $key ];
	}
	if ( isset( $s['popup_fields_per_row'] ) && '2' === (string) $s['popup_fields_per_row'] ) {
		return in_array( $key, array( 'guests', 'customer_phone', 'booking_notes' ), true ) ? '100%' : '50%';
	}
	return '100%';
}

/**
 * Inline style for .qb-field-group column width.
 *
 * @param string $key Field key.
 * @return string
 */
function qbwdgt_field_col_style( $key ) {
	return '--qb-col:' . qbwdgt_get_field_col_width( $key );
}

/**
 * CSS class for grid column span (12-col layout).
 *
 * @param string $key Field key.
 * @return string
 */
function qbwdgt_field_col_class( $key ) {
	$map = array(
		'25%'  => 'qb-fw-25',
		'33%'  => 'qb-fw-33',
		'50%'  => 'qb-fw-50',
		'66%'  => 'qb-fw-66',
		'75%'  => 'qb-fw-75',
		'100%' => 'qb-fw-100',
	);
	$w   = qbwdgt_get_field_col_width( $key );
	return isset( $map[ $w ] ) ? $map[ $w ] : 'qb-fw-100';
}

/**
 * Grid column span (1–12) for % layout row.
 *
 * @param string $key Field key.
 * @return int
 */
function qbwdgt_field_col_span( $key ) {
	$map = array(
		'25%'  => 3,
		'33%'  => 4,
		'50%'  => 6,
		'66%'  => 8,
		'75%'  => 9,
		'100%' => 12,
	);
	$w = qbwdgt_get_field_col_width( $key );
	return isset( $map[ $w ] ) ? (int) $map[ $w ] : 12;
}

/**
 * Attributes for a field group (class + inline grid column).
 *
 * @param string $key   Field key.
 * @param string $extra Extra classes.
 * @return string
 */
function qbwdgt_field_group_attrs( $key, $extra = '' ) {
	$span    = qbwdgt_field_col_span( $key );
	$classes = trim( 'qb-field-group ' . qbwdgt_field_col_class( $key ) . ' ' . $extra );
	return sprintf(
		'class="%s" style="grid-column:span %d / span %d" data-qb-span="%d"',
		esc_attr( $classes ),
		$span,
		$span,
		$span
	);
}

/**
 * Whether step 1 uses horizontal bar (inline default) or % grid.
 *
 * @param bool $is_popup Popup mode.
 * @return bool True = use % width grid (qb-col-flex-row).
 */
function qbwdgt_use_percent_step1_layout( $is_popup ) {
	if ( $is_popup ) {
		return true;
	}
	$s = qbwdgt_get_settings();
	return isset( $s['inline_layout_mode'] ) && 'custom' === $s['inline_layout_mode'];
}

/**
 * Opening tag for a field group (horizontal bar vs % grid).
 *
 * @param string $key         Field key.
 * @param string $extra       Extra classes.
 * @param bool   $use_percent Use % layout.
 * @return string
 */
function qbwdgt_field_group_open( $key, $extra = '', $use_percent = true ) {
	if ( $use_percent ) {
		return qbwdgt_field_group_attrs( $key, $extra );
	}
	$classes = trim( 'qb-field-group ' . $extra );
	return 'class="' . esc_attr( $classes ) . '"';
}

/**
 * SVG icon button beside date/time/number inputs.
 *
 * @param string $type date|time|number|text|email|tel.
 */
function qbwdgt_field_trigger( $type = 'date' ) {
	$s = qbwdgt_get_settings();
	if ( ! isset( $s['show_field_icons'] ) || '1' !== $s['show_field_icons'] ) {
		return;
	}
	$labels = array(
		'date'   => __( 'Open calendar', 'quick-booking-widget' ),
		'time'   => __( 'Open time picker', 'quick-booking-widget' ),
		'number' => __( 'Change number', 'quick-booking-widget' ),
		'text'   => __( 'Focus field', 'quick-booking-widget' ),
		'email'  => __( 'Focus field', 'quick-booking-widget' ),
		'tel'    => __( 'Focus field', 'quick-booking-widget' ),
	);
	$label = isset( $labels[ $type ] ) ? $labels[ $type ] : $labels['text'];
	$svg   = qbwdgt_field_trigger_svg( $type );
	printf(
		'<button type="button" class="qb-field-trigger qb-field-trigger-%1$s" data-qb-trigger="%1$s" aria-label="%2$s">%3$s</button>',
		esc_attr( $type ),
		esc_attr( $label ),
		$svg // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	);
}

/**
 * @param string $type Field type.
 * @return string
 */
function qbwdgt_field_trigger_svg( $type ) {
	$common = 'class="qb-icon-svg" width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
	switch ( $type ) {
		case 'time':
			return '<svg ' . $common . '><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>';
		case 'number':
			return '<svg ' . $common . '><path d="M8 8h8M8 12h8M8 16h8"/><path d="M6 4h12v16H6z"/></svg>';
		case 'email':
			return '<svg ' . $common . '><path d="M4 6h16v12H4z"/><path d="M4 8l8 5 8-5"/></svg>';
		case 'tel':
			return '<svg ' . $common . '><path d="M6 4h12v16H6z"/><path d="M9 17h6"/></svg>';
		case 'text':
			return '<svg ' . $common . '><path d="M6 4h12v16H6z"/><path d="M8 9h8M8 13h6"/></svg>';
		default:
			return '<svg ' . $common . '><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>';
	}
}

/**
 * @param string $css Custom CSS.
 * @return string
 */
function qbwdgt_sanitize_custom_css( $css ) {
	$css = wp_strip_all_tags( (string) $css );
	$css = preg_replace( '/@import|expression\s*\(|javascript\s*:|<\/style/i', '', $css );
	return trim( $css );
}

/**
 * Theme presets (one-click form look).
 *
 * @return array<string,array<string,string>>
 */
function qbwdgt_theme_presets() {
	return array(
		'dark_gold' => array(
			'accent_color'  => '#f5c518',
			'accent_text'   => '#111111',
			'panel_bg'      => 'rgba(15,15,15,0.93)',
			'wrapper_bg'    => 'dark_stripes',
			'text_color'    => '#ffffff',
			'label_color'   => '#c8c8c8',
			'input_bg'      => 'rgba(255,255,255,0.06)',
			'input_text'    => '#ffffff',
		),
		'dark'      => array(
			'accent_color'  => '#00a8ff',
			'accent_text'   => '#ffffff',
			'panel_bg'      => 'rgba(20,20,20,0.95)',
			'wrapper_bg'    => 'dark_flat',
			'text_color'    => '#ffffff',
			'label_color'   => '#aaaaaa',
			'input_bg'      => 'rgba(255,255,255,0.08)',
			'input_text'    => '#ffffff',
		),
		'light'     => array(
			'accent_color'  => '#2563eb',
			'accent_text'   => '#ffffff',
			'panel_bg'      => '#ffffff',
			'wrapper_bg'    => 'light',
			'text_color'    => '#111111',
			'label_color'   => '#444444',
			'input_bg'      => '#f3f4f6',
			'input_text'    => '#111111',
		),
		'hotel'     => array(
			'accent_color'  => '#b8860b',
			'accent_text'   => '#ffffff',
			'panel_bg'      => 'rgba(18,18,22,0.94)',
			'wrapper_bg'    => 'dark_stripes',
			'text_color'    => '#f5f5f5',
			'label_color'   => '#d4c4a8',
			'input_bg'      => 'rgba(255,255,255,0.07)',
			'input_text'    => '#ffffff',
		),
		'mint'      => array(
			'accent_color'  => '#10b981',
			'accent_text'   => '#ffffff',
			'panel_bg'      => '#f0fdf4',
			'wrapper_bg'    => 'light',
			'text_color'    => '#064e3b',
			'label_color'   => '#047857',
			'input_bg'      => '#ffffff',
			'input_text'    => '#064e3b',
		),
		'rose'      => array(
			'accent_color'  => '#ec4899',
			'accent_text'   => '#ffffff',
			'panel_bg'      => '#fff1f2',
			'wrapper_bg'    => 'light',
			'text_color'    => '#881337',
			'label_color'   => '#9f1239',
			'input_bg'      => '#ffffff',
			'input_text'    => '#881337',
		),
		'ocean'     => array(
			'accent_color'  => '#0ea5e9',
			'accent_text'   => '#ffffff',
			'panel_bg'      => 'rgba(12,30,55,0.95)',
			'wrapper_bg'    => 'dark_flat',
			'text_color'    => '#e0f2fe',
			'label_color'   => '#7dd3fc',
			'input_bg'      => 'rgba(255,255,255,0.08)',
			'input_text'    => '#ffffff',
		),
		/* Bookly-style clean white form + orange accents */
		'bookly_orange' => array(
			'accent_color'  => '#f55d2c',
			'accent_text'   => '#ffffff',
			'panel_bg'      => '#ffffff',
			'wrapper_bg'    => 'light',
			'text_color'    => '#333333',
			'label_color'   => '#f55d2c',
			'input_bg'      => '#ffffff',
			'input_text'    => '#333333',
			'field_icon_color' => '#f55d2c',
		),
	);
}

/**
 * Build front-end CSS from saved form style options.
 *
 * @param array<string,string> $s Settings.
 * @return string
 */
function qbwdgt_build_inline_styles( $s ) {
	$accent  = sanitize_hex_color( $s['accent_color'] );
	$accent  = $accent ? $accent : '#f5c518';
	$atext   = sanitize_hex_color( $s['accent_text'] );
	$atext   = $atext ? $atext : '#111111';
	$panel   = qbwdgt_sanitize_css_color( $s['panel_bg'], 'rgba(15,15,15,0.93)' );
	$text    = qbwdgt_sanitize_css_color( $s['text_color'], '#ffffff' );
	$label   = qbwdgt_sanitize_css_color( $s['label_color'], '#c8c8c8' );
	$inbg    = qbwdgt_sanitize_css_color( $s['input_bg'], 'rgba(255,255,255,0.06)' );
	$intxt   = qbwdgt_sanitize_css_color( $s['input_text'], '#ffffff' );
	$radius  = max( 0, min( 24, absint( $s['border_radius'] ) ) );
	$tsize   = max( 16, min( 42, absint( $s['title_size'] ) ) );
	$tweight = max( 400, min( 900, absint( $s['title_weight'] ) ) );
	$fweight = max( 400, min( 700, absint( $s['body_font_weight'] ) ) );
	$maxw    = qbwdgt_sanitize_max_width( $s['max_width'] );
	$fieldw     = qbwdgt_sanitize_field_width( isset( $s['field_input_width'] ) ? $s['field_input_width'] : '100%' );
	$popupw     = qbwdgt_sanitize_max_width( isset( $s['popup_max_width'] ) ? $s['popup_max_width'] : '720px' );
	$icon_color = sanitize_hex_color( isset( $s['field_icon_color'] ) ? $s['field_icon_color'] : '#f5c518' );
	$icon_color = $icon_color ? $icon_color : '#f5c518';
	$icon_size  = max( 14, min( 32, absint( isset( $s['field_icon_size'] ) ? $s['field_icon_size'] : 18 ) ) );

	$fonts = array(
		'barlow' => "'Barlow', sans-serif",
		'inter'  => "'Inter', sans-serif",
		'system' => 'system-ui, -apple-system, sans-serif',
	);
	$font  = isset( $fonts[ $s['font_family'] ] ) ? $fonts[ $s['font_family'] ] : $fonts['barlow'];

	$css  = ':root{--qb-accent:' . $accent . ';--qb-accent-text:' . $atext . ';--qb-panel-bg:' . $panel . ';';
	$css .= '--qb-text:' . $text . ';--qb-label:' . $label . ';--qb-input-bg:' . $inbg . ';--qb-input-text:' . $intxt . ';';
	$css .= '--qb-radius:' . $radius . 'px;--qb-max-width:' . $maxw . ';--qb-field-width:' . $fieldw . ';--qb-popup-max-width:' . $popupw . ';';
	$css .= '--qb-icon-color:' . $icon_color . ';--qb-icon-size:' . $icon_size . 'px;}';
	$css .= '.qb-field-group{width:100%;box-sizing:border-box;min-width:0;}';
	$css .= '.qb-col-flex-row .qb-field-group .qb-input-wrap{width:100%!important;max-width:100%!important;box-sizing:border-box;}';
	/* Fixed field width must NOT squash the inline horizontal bar */
	$css .= '.qb-fields-row:not(.qb-col-flex-row):not(.qb-inline-bar) .qb-field-group .qb-input-wrap{width:var(--qb-field-width);max-width:100%;box-sizing:border-box;}';
	$css .= '.qb-fields-row.qb-inline-bar .qb-field-group .qb-input-wrap{width:100%!important;max-width:100%!important;box-sizing:border-box;}';
	$css .= '.qb-field-group .qb-input-wrap input,.qb-field-group .qb-input-wrap select,.qb-field-group .qb-input-wrap textarea{width:100%;max-width:100%;box-sizing:border-box;}';
	$css .= '.qb-field-trigger{color:var(--qb-icon-color);}';
	$css .= '.qb-field-trigger .qb-icon-svg{width:var(--qb-icon-size);height:var(--qb-icon-size);}';
	$css .= '.qb-fields-row.qb-col-flex-row,.qb-details-row.qb-col-flex-row{display:grid!important;grid-template-columns:repeat(12,minmax(0,1fr))!important;gap:14px!important;align-items:end!important;width:100%!important;}';
	$css .= '.qb-col-flex-row>.qb-next-btn,.qb-col-flex-row>.qb-step2-actions{grid-column:span 12!important;width:100%!important;}';
	for ( $span_n = 1; $span_n <= 12; $span_n++ ) {
		$css .= '.qb-col-flex-row>[data-qb-span="' . $span_n . '"]{grid-column:span ' . $span_n . '!important;max-width:100%;min-width:0;}';
	}
	$css .= '.qb-popup-dialog{max-width:min(var(--qb-popup-max-width),96vw)!important;}';
	$css .= '.qb-booking-root{font-family:' . $font . ';}';
	$css .= '.qb-hero-wrapper{max-width:' . $maxw . ';width:100%;box-sizing:border-box;}';
	if ( 'light' === $s['wrapper_bg'] ) {
		$css .= '.qb-hero-wrapper{background:#eef0f4!important;}';
	} elseif ( 'dark_flat' === $s['wrapper_bg'] ) {
		$css .= '.qb-hero-wrapper{background:#0a0a0a!important;}';
	}
	$css .= '.qb-booking-panel{background:' . $panel . '!important;border-radius:' . $radius . 'px!important;}';
	$css .= '.qb-title{font-size:' . $tsize . 'px!important;font-weight:' . $tweight . '!important;color:' . $text . '!important;}';
	$css .= '.qb-label{color:' . $label . '!important;font-weight:' . $fweight . '!important;}';
	$css .= '.qb-input-wrap input{font-weight:' . $fweight . '!important;background:' . $inbg . '!important;color:' . $intxt . '!important;border-radius:' . max( 0, $radius - 4 ) . 'px!important;}';
	$css .= '.qb-btn-check{font-weight:' . $tweight . '!important;background:' . $accent . '!important;border-color:' . $accent . '!important;color:' . $atext . '!important;border-radius:' . max( 0, $radius - 2 ) . 'px!important;}';
	$css .= '.qb-btn-back{background:' . $accent . '!important;border-color:' . $accent . '!important;color:' . $atext . '!important;border-radius:' . max( 0, $radius - 2 ) . 'px!important;}';
	$css .= '.qb-input-wrap select,.qb-input-wrap textarea{background:' . $inbg . '!important;color:' . $intxt . '!important;border-radius:' . max( 0, $radius - 4 ) . 'px!important;}';

	$custom = qbwdgt_sanitize_custom_css( isset( $s['custom_css'] ) ? $s['custom_css'] : '' );
	if ( $custom ) {
		$css .= "\n" . $custom;
	}
	return $css;
}

/**
 * @param string $value Raw color.
 * @param string $fallback Default.
 * @return string
 */
function qbwdgt_sanitize_css_color( $value, $fallback ) {
	$value = sanitize_text_field( $value );
	if ( preg_match( '/^(#[0-9a-fA-F]{3,8}|rgba?\([^)]+\))$/', $value ) ) {
		return $value;
	}
	return $fallback;
}

/**
 * @return array<string,string>
 */
function qbwdgt_get_settings() {
	$saved = get_option( 'qbwdgt_settings', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	$out = qbwdgt_default_settings();
	foreach ( $out as $key => $default ) {
		if ( isset( $saved[ $key ] ) && is_scalar( $saved[ $key ] ) ) {
			$out[ $key ] = (string) $saved[ $key ];
		}
	}
	return apply_filters( 'qbwdgt_get_settings', $out );
}

/**
 * Whether to use the Pro multi-step wizard (Service → Time → Details → Payment → Done).
 * Free default: false (classic live form). Pro enables when license is valid.
 *
 * @return bool
 */
function qbwdgt_use_pro_wizard() {
	return (bool) apply_filters( 'qbwdgt_use_pro_wizard', false );
}

/**
 * Whether the booking wizard should show the Payment step.
 * Free default: false. Pro enables via filter when license is valid.
 *
 * @return bool
 */
function qbwdgt_show_payment_step() {
	if ( ! qbwdgt_use_pro_wizard() ) {
		return false;
	}
	return (bool) apply_filters( 'qbwdgt_show_payment_step', false );
}

/**
 * Whether Pro online-meeting UI should appear in free admin/front.
 *
 * @return bool
 */
function qbwdgt_show_pro_meeting_ui() {
	return (bool) apply_filters( 'qbwdgt_show_pro_meeting_ui', false );
}

/**
 * Whether Pro booking-list columns (service, extras, meeting) are shown.
 *
 * @return bool
 */
function qbwdgt_show_pro_booking_columns() {
	return (bool) apply_filters( 'qbwdgt_show_pro_booking_columns', false );
}

/**
 * Safe unique id for form fields (all WordPress versions).
 *
 * @return string
 */
function qbwdgt_unique_id() {
	if ( function_exists( 'wp_unique_id' ) ) {
		return wp_unique_id();
	}
	static $qbwdgt_id = 0;
	++$qbwdgt_id;
	return (string) $qbwdgt_id;
}

/**
 * Save booking time as GMT (WordPress standard — display converts to site timezone).
 *
 * @return string
 */
function qbwdgt_now_mysql() {
	return current_time( 'mysql', 1 );
}

/**
 * Show GMT datetime from DB in site timezone (e.g. Asia/Karachi).
 *
 * @param string $mysql_datetime GMT value from database.
 * @param string $format Date format.
 * @return string
 */
function qbwdgt_format_datetime( $mysql_datetime, $format = 'd M Y, g:i a' ) {
	if ( empty( $mysql_datetime ) ) {
		return '';
	}
	$formatted = get_date_from_gmt( $mysql_datetime, $format );
	return $formatted ? $formatted : $mysql_datetime;
}

/**
 * Calendar field labels by booking type.
 *
 * @return array<string,string>
 */
function qbwdgt_get_field_labels() {
	$type = qbwdgt_get_settings()['business_type'];
	$map  = array(
		'hotel'       => array(
			'date1' => 'Check-in Date',
			'time1' => 'Check-in Time',
			'date2' => 'Check-out Date',
			'time2' => 'Check-out Time',
		),
		'car_rental'  => array(
			'date1' => 'Arrival Date',
			'time1' => 'Arrival Time',
			'date2' => 'Return Date',
			'time2' => 'Return Time',
		),
		'appointment' => array(
			'date1' => 'Appointment Date',
			'time1' => 'Start Time',
			'date2' => 'End Date',
			'time2' => 'End Time',
		),
		'rental'      => array(
			'date1' => 'Pick-up Date',
			'time1' => 'Pick-up Time',
			'date2' => 'Drop-off Date',
			'time2' => 'Drop-off Time',
		),
	);
	return isset( $map[ $type ] ) ? $map[ $type ] : $map['hotel'];
}

/* ─────────────────────────────────────────────
   EMAIL FAILURE HANDLER
   Catches wp_mail() failures silently and
   shows admin notice so user knows to fix SMTP
───────────────────────────────────────────── */
add_action( 'wp_mail_failed', 'qbwdgt_mail_failed_handler' );

/**
 * From address for booking emails.
 * Prefer WordPress admin email — fake noreply@ often bounces on shared hosts
 * (mailbox does not exist / catch-all maps to invalid user).
 *
 * @return string
 */
function qbwdgt_get_mail_from_email() {
	$admin = sanitize_email( (string) get_option( 'admin_email' ) );
	$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$host  = preg_replace( '/^www\./i', '', $host );

	$from = apply_filters( 'qbwdgt_mail_from_email', $admin );
	$from = sanitize_email( (string) $from );

	// Prefer a From address on the site domain (mismatched Gmail/Yahoo From → spam).
	if ( $host && is_email( $from ) ) {
		$from_host = strtolower( (string) substr( strrchr( $from, '@' ), 1 ) );
		if ( $from_host && $from_host !== strtolower( $host ) && 'localhost' !== strtolower( $host ) ) {
			$domain_from = 'booking@' . $host;
			if ( is_email( $domain_from ) ) {
				$from = $domain_from;
			}
		}
	}

	if ( is_email( $from ) ) {
		return $from;
	}
	if ( is_email( $admin ) ) {
		return $admin;
	}
	return $host ? 'wordpress@' . $host : 'wordpress@localhost';
}

/**
 * Display name for From header.
 *
 * @return string
 */
function qbwdgt_get_mail_from_name() {
	$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$name = apply_filters( 'qbwdgt_mail_from_name', $name );
	return is_string( $name ) && '' !== $name ? $name : 'WordPress';
}

/**
 * Standard mail headers for booking notifications.
 *
 * @return array<int,string>
 */
function qbwdgt_get_mail_headers() {
	$from_email = qbwdgt_get_mail_from_email();
	$from_name  = qbwdgt_get_mail_from_name();
	$headers    = array(
		'Content-Type: text/plain; charset=UTF-8',
		'From: ' . $from_name . ' <' . $from_email . '>',
		'Reply-To: ' . $from_email,
	);
	/**
	 * Filter booking email headers.
	 *
	 * @param array<int,string> $headers Headers.
	 */
	return apply_filters( 'qbwdgt_mail_headers', $headers );
}

function qbwdgt_mail_failed_handler( $wp_error ) {
    update_option( 'qbwdgt_mail_last_error', sanitize_text_field( $wp_error->get_error_message() ) );
    update_option( 'qbwdgt_mail_failed', '1' );
}

/* ─────────────────────────────────────────────
   ADMIN NOTICE — tells admin to install SMTP
   if no SMTP plugin is detected
───────────────────────────────────────────── */
add_action( 'admin_notices', 'qbwdgt_smtp_admin_notice' );

function qbwdgt_smtp_admin_notice() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin page routing, no data modification.
    if ( empty( $_GET['page'] ) || sanitize_text_field( wp_unslash( $_GET['page'] ) ) !== 'quick-bookings' ) {
        return;
    }
    if ( get_option( 'qbwdgt_smtp_notice_dismissed' ) ) return;

    // If any known SMTP plugin is active, no warning needed
    $smtp_plugins = [
        'wp-mail-smtp/wp_mail_smtp.php',
        'post-smtp/postman-smtp.php',
        'easy-wp-smtp/easy-wp-smtp.php',
        'fluent-smtp/fluent-smtp.php',
    ];
    if ( ! function_exists( 'is_plugin_active' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    foreach ( $smtp_plugins as $plugin ) {
        if ( is_plugin_active( $plugin ) ) return;
    }

    $error = get_option( 'qbwdgt_mail_last_error', '' );
    $link  = admin_url( 'plugin-install.php?s=wp+mail+smtp&tab=search&type=term' );
    ?>
    <div class="notice notice-warning is-dismissible">
        <p>
            <strong>Booking Calendar Schedule Form:</strong>
            Customer confirmation emails may not be delivered — your server email is not configured.
            <?php if ( $error ) : ?>
                <br><em>Error: <?php echo esc_html( $error ); ?></em>
            <?php endif; ?>
            <br>
            Please install <a href="<?php echo esc_url( $link ); ?>" target="_blank">WP Mail SMTP</a>
            to ensure emails are sent reliably.
        </p>
    </div>
    <?php
}

/**
 * Insert booking row; only uses columns that exist in the table.
 *
 * @param array<string,mixed> $data Row data.
 * @return int|false Booking ID or false.
 */
function qbwdgt_insert_booking( $data ) {
	global $wpdb;
	$table = esc_sql( $wpdb->prefix . 'quick_bookings' );
	$prev  = $wpdb->suppress_errors( true );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is a known, esc_sql()-escaped identifier (wpdb prefix + fixed literal), not user input.
	$col_rows = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`", ARRAY_A );
	$wpdb->suppress_errors( $prev );
	$cols     = array();
	if ( is_array( $col_rows ) ) {
		foreach ( $col_rows as $cr ) {
			if ( ! empty( $cr['Field'] ) ) {
				$cols[] = $cr['Field'];
			}
		}
	}
	if ( empty( $cols ) ) {
		return false;
	}

	$row = array(
		'arrival_date'   => $data['arrival_date'],
		'arrival_time'   => $data['arrival_time'],
		'return_date'    => $data['return_date'],
		'return_time'    => $data['return_time'],
		'customer_name'  => $data['customer_name'],
		'customer_email' => $data['customer_email'],
		'customer_phone' => $data['customer_phone'],
		'guests'         => isset( $data['guests'] ) ? $data['guests'] : 1,
		'booking_notes'  => isset( $data['booking_notes'] ) ? $data['booking_notes'] : '',
		'status'         => isset( $data['status'] ) ? $data['status'] : 'pending',
		'created_at'     => $data['created_at'],
	);

	// Optional Pro columns (added by Pro plugin when present).
	if ( isset( $data['resource_id'] ) && '' !== $data['resource_id'] && null !== $data['resource_id'] ) {
		$row['resource_id'] = absint( $data['resource_id'] );
	}
	if ( isset( $data['staff_id'] ) && '' !== $data['staff_id'] && null !== $data['staff_id'] ) {
		$row['staff_id'] = absint( $data['staff_id'] );
	}
	if ( isset( $data['total_price'] ) ) {
		$row['total_price'] = (float) $data['total_price'];
	}
	if ( isset( $data['series_id'] ) ) {
		$row['series_id'] = absint( $data['series_id'] );
	}
	if ( isset( $data['payment_status'] ) ) {
		$row['payment_status'] = sanitize_key( (string) $data['payment_status'] );
	}
	if ( isset( $data['amount_paid'] ) ) {
		$row['amount_paid'] = (float) $data['amount_paid'];
	}
	if ( isset( $data['deposit_paid'] ) ) {
		$row['deposit_paid'] = (float) $data['deposit_paid'];
	}
	if ( isset( $data['pro_meta'] ) && '' !== $data['pro_meta'] ) {
		$row['pro_meta'] = is_string( $data['pro_meta'] ) ? $data['pro_meta'] : wp_json_encode( $data['pro_meta'] );
	}

	$formats_map = array(
		'arrival_date'   => '%s',
		'arrival_time'   => '%s',
		'return_date'    => '%s',
		'return_time'    => '%s',
		'customer_name'  => '%s',
		'customer_email' => '%s',
		'customer_phone' => '%s',
		'guests'         => '%d',
		'booking_notes'  => '%s',
		'status'         => '%s',
		'created_at'     => '%s',
		'resource_id'    => '%d',
		'staff_id'       => '%d',
		'total_price'    => '%f',
		'series_id'      => '%d',
		'payment_status' => '%s',
		'amount_paid'    => '%f',
		'deposit_paid'   => '%f',
		'pro_meta'       => '%s',
	);

	$insert_row     = array();
	$insert_formats = array();
	foreach ( $row as $key => $value ) {
		if ( in_array( $key, $cols, true ) ) {
			$insert_row[ $key ]     = $value;
			$insert_formats[]       = $formats_map[ $key ];
		}
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
	$ok = $wpdb->insert( $table, $insert_row, $insert_formats );
	if ( false === $ok ) {
		return false;
	}
	return (int) $wpdb->insert_id;
}

/* ─────────────────────────────────────────────
   1b. CLEANUP EMPTY/CORRUPT RECORDS
   Runs once on init — deletes old buggy rows
   where customer_name AND customer_email are empty
───────────────────────────────────────────── */
add_action( 'init', 'qbwdgt_cleanup_empty_records' );

function qbwdgt_cleanup_empty_records() {
    // Run only once — check a flag so we don't query on every page load
    if ( get_option( 'qbwdgt_cleanup_done' ) ) {
        return;
    }
    global $wpdb;
    // Only delete rows where BOTH name and email are empty (these are the buggy ghost records)
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            'DELETE FROM `' . $wpdb->prefix . 'quick_bookings` WHERE customer_name = %s AND customer_email = %s',
            '',
            ''
        )
    );
    update_option( 'qbwdgt_cleanup_done', '1' );
}

/* ─────────────────────────────────────────────
   2.  ENQUEUE ASSETS
───────────────────────────────────────────── */
add_action( 'wp_enqueue_scripts', 'qbwdgt_enqueue_assets' );

/**
 * @param bool $force Load even when shortcode not detected (e.g. page builder).
 */
function qbwdgt_enqueue_assets( $force = false ) {
	static $done = false;
	if ( $done ) {
		return;
	}

	if ( ! $force && ! qbwdgt_page_has_booking_form() ) {
		return;
	}

	$done = true;

    wp_enqueue_style( 'qbwdgt-style', QBWDGT_PLUGIN_URL . 'assets/style.css', [], QBWDGT_VERSION );

    $s = qbwdgt_get_settings();
    wp_add_inline_style( 'qbwdgt-style', qbwdgt_build_inline_styles( $s ) );

    // WordPress.org plugins must not offload runtime assets to third-party CDNs.
    // Inter uses the configured CSS font-family with a local system fallback.
    // Flatpickr is optional; if it is not bundled locally, the existing native date-input
    // fallback in assets/script.js remains active.
    $flatpickr_js  = QBWDGT_PLUGIN_DIR . 'assets/vendor/flatpickr/flatpickr.min.js';
    $flatpickr_css = QBWDGT_PLUGIN_DIR . 'assets/vendor/flatpickr/flatpickr.min.css';
    $has_flatpickr = '1' === $s['use_flatpickr'] && is_readable( $flatpickr_js ) && is_readable( $flatpickr_css );

    if ( $has_flatpickr ) {
        wp_enqueue_style(
            'flatpickr',
            QBWDGT_PLUGIN_URL . 'assets/vendor/flatpickr/flatpickr.min.css',
            array(),
            '4.6.13'
        );
        wp_enqueue_script(
            'flatpickr',
            QBWDGT_PLUGIN_URL . 'assets/vendor/flatpickr/flatpickr.min.js',
            array(),
            '4.6.13',
            true
        );
    }

    $script_deps = array( 'jquery' );
    if ( $has_flatpickr ) {
        $script_deps[] = 'flatpickr';
    }
    wp_enqueue_script( 'qbwdgt-script', QBWDGT_PLUGIN_URL . 'assets/script.js', $script_deps, QBWDGT_VERSION, true );

    wp_localize_script(
		'qbwdgt-script',
		'QBWDGT_AJAX',
		array(
			'ajax_url'      => qbwdgt_ajax_url(),
			'nonce'         => wp_create_nonce( 'qbwdgt_booking_nonce' ),
			'thank_you_url' => esc_url( $s['thank_you_url'] ),
			'min_stay'      => max( 1, (int) $s['min_stay_days'] ),
			'max_stay'      => max( 1, (int) $s['max_stay_days'] ),
			'min_ahead'     => max( 0, (int) $s['min_days_ahead'] ),
			'max_ahead'     => max( 0, (int) ( isset( $s['max_days_ahead'] ) ? $s['max_days_ahead'] : 0 ) ),
			'use_flatpickr'  => $has_flatpickr,
			'rtl'            => is_rtl(),
			'business_type'  => isset( $s['business_type'] ) ? $s['business_type'] : 'hotel',
			'slot_length'    => max( 5, (int) ( isset( $s['slot_length'] ) ? $s['slot_length'] : 30 ) ),
			'has_payment'    => function_exists( 'qbwdgt_show_payment_step' ) && qbwdgt_show_payment_step() ? 1 : 0,
			'use_wizard'     => function_exists( 'qbwdgt_use_pro_wizard' ) && qbwdgt_use_pro_wizard() ? 1 : 0,
			'i18n'           => array(
				'connection' => __( 'Connection failed. Allow admin-ajax.php or clear cache.', 'quick-booking-widget' ),
				'timeout'    => __( 'Request timed out. Please try again.', 'quick-booking-widget' ),
				'noSlots'    => __( 'No time is available for selected criteria.', 'quick-booking-widget' ),
			),
		)
	);
}

/**
 * Whether the current page may contain the booking shortcode.
 *
 * @return bool
 */
function qbwdgt_page_has_booking_form() {
	if ( is_singular() ) {
		$post = get_post();
		if ( $post && has_shortcode( $post->post_content, 'qbwdgt_booking' ) ) {
			return true;
		}
		if ( $post ) {
			$elementor = get_post_meta( $post->ID, '_elementor_data', true );
			if ( is_string( $elementor ) && ( false !== strpos( $elementor, 'qbwdgt_booking' ) ) ) {
				return true;
			}
		}
	}
	return (bool) apply_filters( 'qbwdgt_force_enqueue_assets', false );
}

/* ─────────────────────────────────────────────
   3.  SHORTCODE  [qbwdgt_booking]
───────────────────────────────────────────── */
add_shortcode( 'qbwdgt_booking', 'qbwdgt_render_form' );

/**
 * Unique HTML id prefix for one form instance (PHP 7.4+ compatible).
 *
 * @param string $suffix Field suffix.
 * @return string
 */
function qbwdgt_field_id( $suffix ) {
	global $qbwdgt_uid;
	$uid = ( isset( $qbwdgt_uid ) && $qbwdgt_uid ) ? $qbwdgt_uid : 'i1';
	return $uid . '_' . sanitize_key( $suffix );
}

/**
 * Render booking form. Optional shortcode attributes override Form Style defaults.
 *
 * @param array<string,string>|string $atts mode, layout, trigger, align, columns, max_width.
 * @return string
 */
function qbwdgt_render_form( $atts = array() ) {
	global $qbwdgt_uid, $qbwdgt_layout;

	if ( ! is_array( $atts ) ) {
		$atts = array();
	}

	qbwdgt_enqueue_assets( true );

	$qbwdgt_layout = qbwdgt_parse_layout_atts( $atts );
	$qbwdgt_uid    = 'i' . qbwdgt_unique_id();

	/**
	 * Fires when booking form shortcode renders (used for analytics view tracking).
	 */
	do_action( 'qbwdgt_booking_form_viewed', isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );

	ob_start();
	$use_wizard = function_exists( 'qbwdgt_use_pro_wizard' ) && qbwdgt_use_pro_wizard();
	$template   = $use_wizard
		? QBWDGT_PLUGIN_DIR . 'templates/form-wizard.php'
		: QBWDGT_PLUGIN_DIR . 'templates/form.php';
	if ( ! is_readable( $template ) ) {
		// Fallback if wizard file missing.
		$template = QBWDGT_PLUGIN_DIR . 'templates/form.php';
	}
	if ( ! is_readable( $template ) ) {
		return '<p>' . esc_html__( 'Booking form template missing.', 'quick-booking-widget' ) . '</p>';
	}
	include $template;
	return ob_get_clean();
}

/* ─────────────────────────────────────────────
   4.  AJAX HANDLER  (logged-in + guests)
───────────────────────────────────────────── */
add_action( 'wp_ajax_qbwdgt_submit',        'qbwdgt_handle_submission' );
add_action( 'wp_ajax_nopriv_qbwdgt_submit', 'qbwdgt_handle_submission' );

function qbwdgt_handle_submission() {
	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}

    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'qbwdgt_booking_nonce' ) ) {
        wp_send_json_error( [ 'message' => 'Security check failed.' ] );
    }

    $arrival_date   = sanitize_text_field( wp_unslash( $_POST['arrival_date']   ?? '' ) );
    $arrival_time   = sanitize_text_field( wp_unslash( $_POST['arrival_time']   ?? '' ) );
    $return_date    = sanitize_text_field( wp_unslash( $_POST['return_date']    ?? '' ) );
    $return_time    = sanitize_text_field( wp_unslash( $_POST['return_time']    ?? '' ) );
    $customer_name  = sanitize_text_field( wp_unslash( $_POST['customer_name']  ?? '' ) );
    $customer_email = sanitize_email( wp_unslash( $_POST['customer_email'] ?? '' ) );
    $customer_phone = sanitize_text_field( wp_unslash( $_POST['customer_phone'] ?? '' ) );
	$s              = qbwdgt_get_settings();
	$guests         = isset( $_POST['guests'] ) ? max( 1, min( 99, absint( wp_unslash( $_POST['guests'] ) ) ) ) : 1;
	$booking_notes  = isset( $_POST['booking_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['booking_notes'] ) ) : '';
	$resource_id    = isset( $_POST['resource_id'] ) ? absint( wp_unslash( $_POST['resource_id'] ) ) : 0;
	$staff_id       = isset( $_POST['staff_id'] ) ? absint( wp_unslash( $_POST['staff_id'] ) ) : 0;
	$payment_method_raw = isset( $_POST['payment_method'] ) ? sanitize_key( wp_unslash( $_POST['payment_method'] ) ) : 'local';
	$payment_allowed    = apply_filters(
		'qbwdgt_allowed_payment_methods',
		array( 'local', 'paypal', 'stripe', 'credit_card', 'jazzcash', 'easypaisa', 'bank_transfer', 'woocommerce' )
	);
	if ( ! is_array( $payment_allowed ) || empty( $payment_allowed ) ) {
		$payment_allowed = array( 'local' );
	}
	$payment_method = in_array( $payment_method_raw, $payment_allowed, true ) ? $payment_method_raw : 'local';

	// Collect Pro custom_* fields posted from the form.
	$custom_answers = array();
	foreach ( $_POST as $pkey => $pval ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		if ( 0 !== strpos( (string) $pkey, 'custom_' ) ) {
			continue;
		}
		$key = sanitize_key( $pkey );
		if ( is_array( $pval ) ) {
			$custom_answers[ $key ] = array_map( 'sanitize_text_field', array_map( 'strval', wp_unslash( $pval ) ) );
		} else {
			$custom_answers[ $key ] = sanitize_text_field( wp_unslash( $pval ) );
		}
	}
	$pro_meta = array();
	if ( ! empty( $custom_answers ) ) {
		$pro_meta['custom_fields'] = $custom_answers;
	}
	if ( $staff_id ) {
		$pro_meta['staff_id'] = $staff_id;
	}
	if ( $resource_id ) {
		$pro_meta['resource_id'] = $resource_id;
	}
	if ( $payment_method ) {
		$pro_meta['payment_method'] = $payment_method;
	}
	/**
	 * Allow Pro to enrich booking meta before insert.
	 *
	 * @param array $pro_meta Meta bag.
	 * @param array $_POST    Request (unsanitized keys already filtered above).
	 */
	$pro_meta = apply_filters( 'qbwdgt_booking_pro_meta', $pro_meta, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

    if ( ! $arrival_date || ! $arrival_time || ! $return_date || ! $return_time ) {
        wp_send_json_error( [ 'message' => __( 'Please fill all date & time fields.', 'quick-booking-widget' ) ] );
    }
    if ( ! $customer_name ) {
        wp_send_json_error( [ 'message' => __( 'Please enter your name.', 'quick-booking-widget' ) ] );
    }
    if ( ! is_email( $customer_email ) ) {
        wp_send_json_error( [ 'message' => __( 'Please enter a valid email.', 'quick-booking-widget' ) ] );
    }

    $arr_dt = strtotime( "$arrival_date $arrival_time" );
    $ret_dt = strtotime( "$return_date $return_time" );
    if ( $ret_dt <= $arr_dt ) {
        wp_send_json_error( [ 'message' => __( 'Return must be after arrival.', 'quick-booking-widget' ) ] );
    }

	$date_check = qbwdgt_validate_booking_dates( $arrival_date, $return_date );
	if ( is_wp_error( $date_check ) ) {
		wp_send_json_error( [ 'message' => $date_check->get_error_message() ] );
	}

	/**
	 * Pro (and others) can reject bookings that violate blocked dates / staff hours.
	 *
	 * @param true|WP_Error $ok           Pass-through.
	 * @param string        $arrival_date Date Y-m-d.
	 * @param string        $arrival_time Time.
	 * @param int           $staff_id     Staff ID.
	 * @param int           $resource_id  Service ID.
	 */
	$avail_check = apply_filters( 'qbwdgt_validate_booking_availability', true, $arrival_date, $arrival_time, $staff_id, $resource_id );
	if ( is_wp_error( $avail_check ) ) {
		wp_send_json_error( array( 'message' => $avail_check->get_error_message() ) );
	}

	$email_payload = array(
		'booking_id'     => 0,
		'customer_name'  => $customer_name,
		'customer_email' => $customer_email,
		'customer_phone' => $customer_phone,
		'arrival_date'   => $arrival_date,
		'arrival_time'   => $arrival_time,
		'return_date'    => $return_date,
		'return_time'    => $return_time,
		'guests'         => $guests,
		'booking_notes'  => $booking_notes,
	);

	$insert_data = array(
		'arrival_date'   => $arrival_date,
		'arrival_time'   => $arrival_time,
		'return_date'    => $return_date,
		'return_time'    => $return_time,
		'customer_name'  => $customer_name,
		'customer_email' => $customer_email,
		'customer_phone' => $customer_phone,
		'guests'         => $guests,
		'booking_notes'  => $booking_notes,
		'resource_id'    => $resource_id ? $resource_id : null,
		'pro_meta'       => ! empty( $pro_meta ) ? wp_json_encode( $pro_meta ) : '',
		'created_at'     => qbwdgt_now_mysql(),
	);
	if ( $staff_id ) {
		$insert_data['staff_id'] = $staff_id;
	}
	/**
	 * Let Pro attach total_price / deposit fields before insert.
	 *
	 * @param array $insert_data Booking row.
	 * @param array $post        Sanitized request subset is not passed; raw POST for Pro extras.
	 */
	$insert_data = apply_filters( 'qbwdgt_booking_submission_data', $insert_data, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$booking_id  = qbwdgt_insert_booking( $insert_data );

    if ( ! $booking_id ) {
        wp_send_json_error( array( 'message' => __( 'Could not save booking. Please try again or contact the site administrator.', 'quick-booking-widget' ) ) );
    }

	$email_payload['booking_id'] = $booking_id;

	/**
	 * Fires after booking insert — Pro uses this for auto-approval, staff, WhatsApp, etc.
	 *
	 * @param int   $booking_id    New booking ID.
	 * @param array $email_payload Booking data array.
	 */
	do_action( 'qbwdgt_booking_created', $booking_id, $email_payload );

	$send_emails = apply_filters( 'qbwdgt_should_send_initial_booking_emails', true, $email_payload, $booking_id );
	if ( $send_emails ) {
		qbwdgt_send_booking_emails( $email_payload );
	}

	$thank_you = ! empty( $s['thank_you_url'] ) ? esc_url( $s['thank_you_url'] ) : '';

	$response = array(
		'message'        => __( 'Booking confirmed! Check your email.', 'quick-booking-widget' ),
		'customer_email' => $customer_email,
		'booking_id'     => $booking_id,
		'redirect_url'   => $thank_you,
	);

	$response = apply_filters( 'qbwdgt_booking_submission_response', $response, $email_payload );

    wp_send_json_success( $response );
}

/**
 * @param array<string,mixed> $p Email payload.
 */
function qbwdgt_send_booking_emails( $p ) {
	if ( ! function_exists( 'wp_mail' ) ) {
		return;
	}
	$s           = qbwdgt_get_settings();
	$admin_email = get_option( 'admin_email' );
	$headers     = qbwdgt_get_mail_headers();

	$vars = qbwdgt_email_vars_from_booking( $p );

	$admin_subject = qbwdgt_replace_email_tags( $s['admin_email_subject'], $vars );
	$admin_body    = qbwdgt_replace_email_tags( $s['admin_email_body'], $vars ) . "\n\nView: " . admin_url( 'admin.php?page=quick-bookings' );
	@wp_mail( $admin_email, $admin_subject, $admin_body, $headers ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

	$c_subject = qbwdgt_replace_email_tags( $s['customer_email_subject'], $vars );
	$c_body    = qbwdgt_replace_email_tags( $s['customer_email_body'], $vars );
	$c_body    = apply_filters( 'qbwdgt_customer_email_body', $c_body, $p, $vars );
	@wp_mail( $p['customer_email'], $c_subject, $c_body, $headers ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
}

/* ─────────────────────────────────────────────
   5.  ADMIN MENU
───────────────────────────────────────────── */
add_action( 'admin_menu', 'qbwdgt_admin_menu' );

/**
 * Capability required for All Bookings (staff roles + administrators).
 *
 * @return string
 */
function qbwdgt_bookings_admin_cap() {
	return 'manage_qbwdgt_appointments';
}

/**
 * Ensure administrators can open All Bookings even before Pro syncs roles.
 */
add_action(
	'init',
	static function () {
		$admin = get_role( 'administrator' );
		if ( $admin && ! $admin->has_cap( 'manage_qbwdgt_appointments' ) ) {
			$admin->add_cap( 'manage_qbwdgt_appointments' );
		}
	},
	5
);

function qbwdgt_admin_menu() {
    add_menu_page(
        __( 'Booking Calendar Schedule', 'quick-booking-widget' ),
        __( 'Booking Calendar', 'quick-booking-widget' ),
        qbwdgt_bookings_admin_cap(),
        'quick-bookings',
        'qbwdgt_admin_page',
        'dashicons-calendar-alt',
        30
    );
    add_submenu_page(
        'quick-bookings',
        __( 'All Bookings', 'quick-booking-widget' ),
        __( 'All Bookings', 'quick-booking-widget' ),
        qbwdgt_bookings_admin_cap(),
        'quick-bookings',
        'qbwdgt_admin_page'
    );
    add_submenu_page(
        'quick-bookings',
        __( 'Form Style & Labels', 'quick-booking-widget' ),
        __( 'Form Style', 'quick-booking-widget' ),
        'manage_options',
        'qbwdgt-form-settings',
        'qbwdgt_settings_page'
    );
    add_submenu_page(
        'quick-bookings',
        __( 'Pro Features', 'quick-booking-widget' ),
        __( 'Pro Features ⭐', 'quick-booking-widget' ),
        'manage_options',
        'qbwdgt-pro-features',
        'qbwdgt_pro_features_page'
    );
}

/**
 * Register settings.
 */
add_action( 'admin_init', 'qbwdgt_register_settings' );

function qbwdgt_register_settings() {
    register_setting(
        'qbwdgt_settings_group',
        'qbwdgt_settings',
        array(
            'type'              => 'array',
            'sanitize_callback' => 'qbwdgt_sanitize_settings',
            'default'           => qbwdgt_default_settings(),
        )
    );
}

/**
 * @param array<string,mixed> $input Settings.
 * @return array<string,string>
 */
function qbwdgt_sanitize_settings( $input ) {
    $out   = qbwdgt_default_settings();
    $input = is_array( $input ) ? $input : array();

    if ( isset( $input['form_title'] ) ) {
        $out['form_title'] = sanitize_text_field( wp_unslash( $input['form_title'] ) );
    }
    $allowed_types = array( 'hotel', 'car_rental', 'appointment', 'rental' );
    if ( isset( $input['business_type'] ) && in_array( $input['business_type'], $allowed_types, true ) ) {
        $out['business_type'] = $input['business_type'];
    }

    $presets = array_keys( qbwdgt_theme_presets() );
    if ( isset( $input['theme_preset'] ) && in_array( $input['theme_preset'], $presets, true ) ) {
        $out['theme_preset'] = $input['theme_preset'];
        $out                = array_merge( $out, qbwdgt_theme_presets()[ $input['theme_preset'] ] );
    }

    foreach ( array( 'accent_color', 'accent_text' ) as $hex_key ) {
        if ( isset( $input[ $hex_key ] ) ) {
            $color = sanitize_hex_color( wp_unslash( $input[ $hex_key ] ) );
            if ( $color ) {
                $out[ $hex_key ] = $color;
            }
        }
    }

    foreach ( array( 'panel_bg', 'text_color', 'label_color', 'input_bg', 'input_text' ) as $color_key ) {
        if ( isset( $input[ $color_key ] ) ) {
            $out[ $color_key ] = qbwdgt_sanitize_css_color( wp_unslash( $input[ $color_key ] ), $out[ $color_key ] );
        }
    }

    $wrappers = array( 'dark_stripes', 'dark_flat', 'light' );
    if ( isset( $input['wrapper_bg'] ) && in_array( $input['wrapper_bg'], $wrappers, true ) ) {
        $out['wrapper_bg'] = $input['wrapper_bg'];
    }

    $fonts = array( 'barlow', 'inter', 'system' );
    if ( isset( $input['font_family'] ) && in_array( $input['font_family'], $fonts, true ) ) {
        $out['font_family'] = $input['font_family'];
    }

    if ( isset( $input['border_radius'] ) ) {
        $out['border_radius'] = (string) max( 0, min( 24, absint( $input['border_radius'] ) ) );
    }
    if ( isset( $input['title_size'] ) ) {
        $out['title_size'] = (string) max( 16, min( 42, absint( $input['title_size'] ) ) );
    }
    if ( isset( $input['btn_step1'] ) ) {
        $out['btn_step1'] = sanitize_text_field( wp_unslash( $input['btn_step1'] ) );
    }
    if ( isset( $input['btn_step2'] ) ) {
        $out['btn_step2'] = sanitize_text_field( wp_unslash( $input['btn_step2'] ) );
    }

    $modes = array( 'inline', 'popup' );
    if ( isset( $input['display_mode'] ) && in_array( $input['display_mode'], $modes, true ) ) {
        $out['display_mode'] = $input['display_mode'];
    }
	if ( isset( $input['inline_layout_mode'] ) && in_array( $input['inline_layout_mode'], array( 'horizontal', 'custom' ), true ) ) {
		$out['inline_layout_mode'] = $input['inline_layout_mode'];
	}
	$out['inline_guests_same_row'] = ( isset( $input['inline_guests_same_row'] ) && '1' === $input['inline_guests_same_row'] ) ? '1' : '0';
    if ( isset( $input['popup_trigger_text'] ) ) {
        $out['popup_trigger_text'] = sanitize_text_field( wp_unslash( $input['popup_trigger_text'] ) );
    }
    $layouts = array( 'horizontal', 'stacked', 'compact' );
    if ( isset( $input['layout_structure'] ) && in_array( $input['layout_structure'], $layouts, true ) ) {
        $out['layout_structure'] = $input['layout_structure'];
    }
    if ( isset( $input['fields_columns'] ) && in_array( (string) $input['fields_columns'], array( '1', '2', '4' ), true ) ) {
        $out['fields_columns'] = (string) $input['fields_columns'];
    }
    $aligns = array( 'start', 'center', 'end', 'stretch' );
    if ( isset( $input['flex_align'] ) && in_array( $input['flex_align'], $aligns, true ) ) {
        $out['flex_align'] = $input['flex_align'];
    }
    $justify = array( 'flex-start', 'center', 'flex-end', 'space-between' );
    if ( isset( $input['flex_justify'] ) && in_array( $input['flex_justify'], $justify, true ) ) {
        $out['flex_justify'] = $input['flex_justify'];
    }
    if ( isset( $input['title_weight'] ) ) {
        $out['title_weight'] = (string) max( 400, min( 900, absint( $input['title_weight'] ) ) );
    }
    if ( isset( $input['body_font_weight'] ) ) {
        $out['body_font_weight'] = (string) max( 400, min( 700, absint( $input['body_font_weight'] ) ) );
    }
    if ( isset( $input['max_width'] ) ) {
        $out['max_width'] = qbwdgt_sanitize_max_width( wp_unslash( $input['max_width'] ) );
    }
	if ( isset( $input['field_input_width'] ) ) {
		$out['field_input_width'] = qbwdgt_sanitize_field_width( wp_unslash( $input['field_input_width'] ) );
	}
	if ( isset( $input['popup_max_width'] ) ) {
		$out['popup_max_width'] = qbwdgt_sanitize_max_width( wp_unslash( $input['popup_max_width'] ) );
	}
	if ( isset( $input['popup_fields_per_row'] ) && in_array( (string) $input['popup_fields_per_row'], array( '1', '2' ), true ) ) {
		$out['popup_fields_per_row'] = (string) $input['popup_fields_per_row'];
	}
	foreach ( array_keys( qbwdgt_default_field_col_widths() ) as $fw_key ) {
		$opt = 'fw_' . $fw_key;
		if ( isset( $input[ $opt ] ) ) {
			$out[ $opt ] = qbwdgt_sanitize_field_col_width( wp_unslash( $input[ $opt ] ) );
		}
	}
	if ( isset( $input['field_layout_preset'] ) && 'all_full' === $input['field_layout_preset'] ) {
		foreach ( array_keys( qbwdgt_default_field_col_widths() ) as $fw_key ) {
			$out[ 'fw_' . $fw_key ] = '100%';
		}
	} elseif ( isset( $input['field_layout_preset'] ) && 'contact_50' === $input['field_layout_preset'] ) {
		foreach ( qbwdgt_default_field_col_widths() as $fw_key => $val ) {
			$out[ 'fw_' . $fw_key ] = $val;
		}
	}
	$out['show_field_icons'] = ( isset( $input['show_field_icons'] ) && '1' === $input['show_field_icons'] ) ? '1' : '0';
	if ( isset( $input['field_icon_color'] ) ) {
		$ic = sanitize_hex_color( wp_unslash( $input['field_icon_color'] ) );
		if ( $ic ) {
			$out['field_icon_color'] = $ic;
		}
	}
	if ( isset( $input['field_icon_size'] ) ) {
		$out['field_icon_size'] = (string) max( 14, min( 32, absint( $input['field_icon_size'] ) ) );
	}
    if ( isset( $input['custom_css'] ) ) {
        $out['custom_css'] = qbwdgt_sanitize_custom_css( wp_unslash( $input['custom_css'] ) );
    }
	if ( isset( $input['thank_you_url'] ) ) {
		$out['thank_you_url'] = esc_url_raw( wp_unslash( $input['thank_you_url'] ) );
	}
	$out['show_guests_field'] = ( isset( $input['show_guests_field'] ) && '1' === $input['show_guests_field'] ) ? '1' : '0';
	$out['show_progress_tracker'] = ( isset( $input['show_progress_tracker'] ) && '1' === $input['show_progress_tracker'] ) ? '1' : '0';
	$out['show_notes_field']  = ( isset( $input['show_notes_field'] ) && '1' === $input['show_notes_field'] ) ? '1' : '0';
	if ( isset( $input['guests_label'] ) ) {
		$out['guests_label'] = sanitize_text_field( wp_unslash( $input['guests_label'] ) );
	}
	$out['min_stay_days']  = (string) max( 0, min( 365, absint( $input['min_stay_days'] ?? 0 ) ) );
	$out['max_stay_days']  = (string) max( 0, min( 3650, absint( $input['max_stay_days'] ?? 0 ) ) );
	$out['min_days_ahead'] = (string) max( 0, min( 365, absint( $input['min_days_ahead'] ?? 0 ) ) );
	$out['max_days_ahead'] = (string) max( 0, min( 730, absint( $input['max_days_ahead'] ?? 0 ) ) );
	$out['use_flatpickr']  = ( isset( $input['use_flatpickr'] ) && '1' === $input['use_flatpickr'] ) ? '1' : '0';
	foreach ( array( 'admin_email_subject', 'customer_email_subject' ) as $subj_key ) {
		if ( isset( $input[ $subj_key ] ) ) {
			$out[ $subj_key ] = sanitize_text_field( wp_unslash( $input[ $subj_key ] ) );
		}
	}
	foreach ( array( 'admin_email_body', 'customer_email_body' ) as $body_key ) {
		if ( isset( $input[ $body_key ] ) ) {
			$out[ $body_key ] = sanitize_textarea_field( wp_unslash( $input[ $body_key ] ) );
		}
	}
    return $out;
}

/**
 * Form settings screen.
 */
function qbwdgt_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    include QBWDGT_PLUGIN_DIR . 'admin/form-settings.php';
}

/* ─────────────────────────────────────────────
   6.  ADMIN ENQUEUE
───────────────────────────────────────────── */
add_action( 'admin_enqueue_scripts', 'qbwdgt_admin_assets' );
add_action( 'admin_head', 'qbwdgt_admin_sidebar_fix' );

/**
 * Prevent WordPress responsive admin menu backdrop from duplicating the sidebar on desktop.
 */
function qbwdgt_admin_sidebar_fix() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen ) {
		return;
	}
	if ( false === strpos( $screen->id, 'quick-bookings' ) && false === strpos( $screen->id, 'qbwdgt' ) ) {
		return;
	}
	?>
	<style id="qbwdgt-admin-sidebar-fix">
		@media screen and (min-width: 783px) {
			#adminmenuback { display: none !important; }
		}
	</style>
	<?php
}

function qbwdgt_admin_assets( $hook ) {
	// All Booking Calendar screens (free + Pro submenu pages).
	if ( false === strpos( (string) $hook, 'quick-bookings' ) && false === strpos( (string) $hook, 'qbwdgt' ) ) {
		return;
	}
    wp_enqueue_style( 'qbwdgt-admin-style', QBWDGT_PLUGIN_URL . 'assets/admin.css', [], QBWDGT_VERSION );
    wp_enqueue_script( 'qbwdgt-admin-script', QBWDGT_PLUGIN_URL . 'assets/admin.js', [ 'jquery' ], QBWDGT_VERSION, true );
    wp_localize_script( 'qbwdgt-admin-script', 'QBWDGT_ADMIN', [
        'ajax_url' => qbwdgt_ajax_url(),
        'nonce'    => wp_create_nonce( 'qbwdgt_admin_nonce' ),
		'i18n'     => array(
			'settings_saved' => __( 'Settings saved successfully.', 'quick-booking-widget' ),
			'saving'         => __( 'Saving settings…', 'quick-booking-widget' ),
		),
    ] );
}

/* ─────────────────────────────────────────────
   7.  ADMIN PAGE CALLBACK
───────────────────────────────────────────── */

/**
 * Load bookings list data for the admin screen.
 *
 * @return array<string,mixed>
 */
function qbwdgt_load_bookings_admin_data() {
    global $wpdb;

    $has_status_filter = ( null !== filter_input( INPUT_GET, 'status_filter' ) );
    $has_paged         = ( null !== filter_input( INPUT_GET, 'paged' ) );
    $has_search        = ( null !== filter_input( INPUT_GET, 'qbwdgt_search' ) );

    if ( $has_status_filter || $has_paged || $has_search ) {
        $nonce = filter_input( INPUT_GET, '_wpnonce', FILTER_DEFAULT );
        if ( ! is_string( $nonce ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), 'qbwdgt_admin_filter' ) ) {
            wp_die(
                esc_html__( 'Security check failed.', 'quick-booking-widget' ),
                esc_html__( 'Error', 'quick-booking-widget' ),
                array( 'response' => 403 )
            );
        }
    }

    $per_page = 20;

    $paged_raw    = filter_input( INPUT_GET, 'paged', FILTER_SANITIZE_NUMBER_INT );
    $current_page = ( is_string( $paged_raw ) && '' !== $paged_raw ) ? max( 1, absint( $paged_raw ) ) : 1;

    $offset = ( $current_page - 1 ) * $per_page;

    $filter_status = '';
    $status_raw    = filter_input( INPUT_GET, 'status_filter', FILTER_DEFAULT );
    if ( is_string( $status_raw ) && '' !== $status_raw ) {
        $filter_status = sanitize_text_field( wp_unslash( $status_raw ) );
    }

    $allowed_statuses = array( 'pending', 'approved', 'rejected', 'cancelled' );
    if ( $filter_status && ! in_array( $filter_status, $allowed_statuses, true ) ) {
        $filter_status = '';
    }

	$search = '';
	$search_raw = filter_input( INPUT_GET, 'qbwdgt_search', FILTER_DEFAULT );
	if ( is_string( $search_raw ) && '' !== trim( $search_raw ) ) {
		$search = sanitize_text_field( wp_unslash( $search_raw ) );
	}

	// Pro staff: restrict list to linked staff member's appointments.
	$staff_filter = (int) apply_filters( 'qbwdgt_admin_bookings_query_staff_id', 0 );

	$where  = '1=1';
	$params = array();
	if ( $filter_status ) {
		$where   .= ' AND status = %s';
		$params[] = $filter_status;
	}
	if ( '' !== $search ) {
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$digits   = preg_replace( '/\D+/', '', $search );
		$where   .= ' AND (
			customer_name LIKE %s
			OR customer_email LIKE %s
			OR customer_phone LIKE %s
			OR CAST(id AS CHAR) = %s';
		$params[] = $like;
		$params[] = $like;
		$params[] = $like;
		$params[] = $search;
		if ( strlen( (string) $digits ) >= 4 ) {
			$where   .= ' OR REPLACE(REPLACE(REPLACE(REPLACE(customer_phone, "+", ""), "-", ""), " ", ""), "/", "") LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $digits ) . '%';
		}
		$where .= ' )';
	}
	if ( $staff_filter > 0 ) {
		$where   .= ' AND staff_id = %d';
		$params[] = $staff_filter;
	} elseif ( $staff_filter < 0 ) {
		$where .= ' AND 1=0';
	}

	$bookings_table = esc_sql( $wpdb->prefix . 'quick_bookings' );

	$count_sql = 'SELECT COUNT(*) FROM `' . $bookings_table . '` WHERE ' . $where;
	if ( ! empty( $params ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is a known, esc_sql()-escaped identifier; other values are passed through $wpdb->prepare().
		$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) );
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is a known, esc_sql()-escaped identifier; no user-supplied values in this branch.
		$total = (int) $wpdb->get_var( $count_sql );
	}

    $pages = (int) ceil( $total / $per_page );

	$list_sql   = 'SELECT * FROM `' . $bookings_table . '` WHERE ' . $where . ' ORDER BY id DESC LIMIT %d OFFSET %d';
	$list_params = array_merge( $params, array( $per_page, $offset ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is a known, esc_sql()-escaped identifier; other values are passed through $wpdb->prepare().
	$results = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ) );

	$counts_sql = 'SELECT status, COUNT(*) as cnt FROM `' . $bookings_table . '` WHERE ' . $where . ' GROUP BY status';
	if ( ! empty( $params ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is a known, esc_sql()-escaped identifier; other values are passed through $wpdb->prepare().
		$counts = $wpdb->get_results( $wpdb->prepare( $counts_sql, $params ), OBJECT_K );
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is a known, esc_sql()-escaped identifier; no user-supplied values in this branch.
		$counts = $wpdb->get_results( $counts_sql, OBJECT_K );
	}
    $pending   = isset( $counts['pending']->cnt ) ? (int) $counts['pending']->cnt : 0;
    $approved  = isset( $counts['approved']->cnt ) ? (int) $counts['approved']->cnt : 0;
    $rejected  = isset( $counts['rejected']->cnt ) ? (int) $counts['rejected']->cnt : 0;
    $cancelled = isset( $counts['cancelled']->cnt ) ? (int) $counts['cancelled']->cnt : 0;

    return array(
        'qbwdgt_per_page'      => $per_page,
        'qbwdgt_current_page'  => $current_page,
        'qbwdgt_filter_status' => $filter_status,
        'qbwdgt_search'        => $search,
        'qbwdgt_total'         => $total,
        'qbwdgt_pages'         => $pages,
        'qbwdgt_results'       => $results,
        'qbwdgt_pending'       => $pending,
        'qbwdgt_approved'      => $approved,
        'qbwdgt_rejected'      => $rejected,
        'qbwdgt_cancelled'     => $cancelled,
    );
}

function qbwdgt_admin_page() {
    if ( ! current_user_can( 'manage_options' ) && ! current_user_can( qbwdgt_bookings_admin_cap() ) ) {
        wp_die(
            esc_html__( 'You do not have sufficient permissions to access this page.', 'quick-booking-widget' ),
            esc_html__( 'Error', 'quick-booking-widget' ),
            array( 'response' => 403 )
        );
    }

    $qbwdgt_admin_data = qbwdgt_load_bookings_admin_data();
    foreach ( $qbwdgt_admin_data as $qbwdgt_key => $qbwdgt_value ) {
        ${$qbwdgt_key} = $qbwdgt_value;
    }

    include QBWDGT_PLUGIN_DIR . 'admin/bookings-list.php';
}

/* ─────────────────────────────────────────────
   8.  AJAX: UPDATE STATUS
───────────────────────────────────────────── */
add_action( 'wp_ajax_qbwdgt_update_status', 'qbwdgt_update_status' );

function qbwdgt_update_status() {
    while ( ob_get_level() ) { ob_end_clean(); }

    // 1) isset  2) nonce (CSRF)  3) capability  4) sanitize / whitelist
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'qbwdgt_admin_nonce' ) ) {
        wp_send_json_error( 'Nonce failed' );
        wp_die();
    }
    if ( ! current_user_can( 'manage_options' ) && ! current_user_can( qbwdgt_bookings_admin_cap() ) ) {
        wp_send_json_error( 'Permission denied' );
        wp_die();
    }

    global $wpdb;
    $id     = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
    $status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';

    $allowed = [ 'pending', 'approved', 'rejected', 'cancelled' ];
    if ( ! in_array( $status, $allowed, true ) ) {
        wp_send_json_error( 'Invalid status.' ); wp_die();
    }
    if ( $id <= 0 ) {
        wp_send_json_error( 'Invalid booking ID' ); wp_die();
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $booking = $wpdb->get_row(
        $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}quick_bookings` WHERE id = %d", $id )
    );

    if ( ! $booking ) {
        wp_send_json_error( 'Booking not found.' ); wp_die();
    }

	$staff_filter = (int) apply_filters( 'qbwdgt_admin_bookings_query_staff_id', 0 );
	if ( $staff_filter > 0 && (int) ( isset( $booking->staff_id ) ? $booking->staff_id : 0 ) !== $staff_filter ) {
		wp_send_json_error( 'Permission denied' );
		wp_die();
	}
	if ( $staff_filter < 0 ) {
		wp_send_json_error( 'Permission denied' );
		wp_die();
	}

    // Pro Booking Approval: email + WhatsApp + calendars on approve/reject.
    if ( class_exists( 'QBWDGT_Pro_Booking_Approval' ) && method_exists( 'QBWDGT_Pro_Booking_Approval', 'get_instance' ) ) {
        $approval = QBWDGT_Pro_Booking_Approval::get_instance();
        if ( $approval ) {
            if ( 'approved' === $status ) {
                $approval->approve_booking( $id );
            } elseif ( 'rejected' === $status ) {
                $approval->reject_booking( $id );
            } else {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->update(
                    $wpdb->prefix . 'quick_bookings',
                    [ 'status' => $status ],
                    [ 'id'     => $id ],
                    [ '%s' ],
                    [ '%d' ]
                );
                $payload = [
                    'booking_id'     => (int) $id,
                    'customer_name'  => $booking->customer_name,
                    'customer_email' => $booking->customer_email,
                    'customer_phone' => $booking->customer_phone,
                    'arrival_date'   => $booking->arrival_date,
                    'arrival_time'   => $booking->arrival_time,
                    'return_date'    => $booking->return_date,
                    'return_time'    => $booking->return_time,
                    'guests'         => isset( $booking->guests ) ? (int) $booking->guests : 1,
                ];
                if ( 'cancelled' === $status ) {
                    do_action( 'qbwdgt_booking_cancelled', $id, $payload );
                }
                do_action(
                    'qbwdgt_booking_status_changed',
                    $id,
                    $status,
                    $booking->status,
                    $payload
                );
            }
            wp_send_json_success( [
                'message'    => 'Status updated to ' . $status,
                'email_sent' => in_array( $status, [ 'approved', 'rejected', 'pending' ], true ),
            ] );
            wp_die();
        }
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->update(
        $wpdb->prefix . 'quick_bookings',
        [ 'status' => $status ],
        [ 'id'     => $id ],
        [ '%s' ],
        [ '%d' ]
    );

    $payload = [
        'booking_id'     => (int) $id,
        'customer_name'  => $booking->customer_name,
        'customer_email' => $booking->customer_email,
        'customer_phone' => $booking->customer_phone,
        'arrival_date'   => $booking->arrival_date,
        'arrival_time'   => $booking->arrival_time,
        'return_date'    => $booking->return_date,
        'return_time'    => $booking->return_time,
        'guests'         => isset( $booking->guests ) ? (int) $booking->guests : 1,
    ];

    // Send email on approve/reject
    $headers = function_exists( 'qbwdgt_get_mail_headers' ) ? qbwdgt_get_mail_headers() : array( 'Content-Type: text/plain; charset=UTF-8' );
    $site_name = get_bloginfo( 'name' );

    if ( 'approved' === $status ) {
        $subject = "Your Booking #{$booking->id} is Approved! - {$site_name}";
        $body    = "Hi {$booking->customer_name},\n\n"
                 . "Great news! Your booking has been APPROVED.\n\n"
                 . "Booking ID: #{$booking->id}\n"
                 . "Arrival:    {$booking->arrival_date} at {$booking->arrival_time}\n"
                 . "Return:     {$booking->return_date} at {$booking->return_time}\n\n"
                 . "We look forward to serving you.\n\n"
                 . "-- {$site_name}";
        wp_mail( $booking->customer_email, $subject, $body, $headers );
        do_action( 'qbwdgt_booking_confirmed', $id, $payload );

    } elseif ( 'rejected' === $status ) {
        $subject = "Your Booking #{$booking->id} - Update from {$site_name}";
        $body    = "Hi {$booking->customer_name},\n\n"
                 . "We\'re sorry, your booking request has been REJECTED.\n\n"
                 . "Booking ID: #{$booking->id}\n"
                 . "Arrival:    {$booking->arrival_date} at {$booking->arrival_time}\n"
                 . "Return:     {$booking->return_date} at {$booking->return_time}\n\n"
                 . "Please contact us if you have questions.\n\n"
                 . "-- {$site_name}";
        wp_mail( $booking->customer_email, $subject, $body, $headers );
    } elseif ( 'cancelled' === $status ) {
        do_action( 'qbwdgt_booking_cancelled', $id, $payload );
    }

    do_action( 'qbwdgt_booking_status_changed', $id, $status, $booking->status, $payload );

    wp_send_json_success( [
        'message'    => 'Status updated to ' . $status,
        'email_sent' => in_array( $status, [ 'approved', 'rejected' ], true ),
    ] );
    wp_die();
}

function qbwdgt_delete_booking() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Permission denied' );
    }
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'qbwdgt_admin_nonce' ) ) {
        wp_send_json_error( 'Nonce failed' );
    }
    global $wpdb;
    $id = absint( $_POST['id'] ?? 0 );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->delete(
        $wpdb->prefix . 'quick_bookings',
        [ 'id' => $id ],
        [ '%d' ]
    );
    wp_send_json_success( [ 'message' => 'Booking deleted' ] );
}

/* ─────────────────────────────────────────────
   10. AJAX: EDIT BOOKING DETAILS
───────────────────────────────────────────── */
add_action( 'wp_ajax_qbwdgt_delete_booking', 'qbwdgt_delete_booking' );
add_action( 'wp_ajax_qbwdgt_edit_booking', 'qbwdgt_edit_booking' );

function qbwdgt_edit_booking() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Permission denied' );
    }
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'qbwdgt_admin_nonce' ) ) {
        wp_send_json_error( 'Nonce failed' );
    }
    global $wpdb;
    $id   = absint( $_POST['id'] ?? 0 );
    $data = [
        'customer_name'  => sanitize_text_field( wp_unslash( $_POST['customer_name']  ?? '' ) ),
        'customer_email' => sanitize_email( wp_unslash( $_POST['customer_email'] ?? '' ) ),
        'customer_phone' => sanitize_text_field( wp_unslash( $_POST['customer_phone'] ?? '' ) ),
        'arrival_date'   => sanitize_text_field( wp_unslash( $_POST['arrival_date']   ?? '' ) ),
        'arrival_time'   => sanitize_text_field( wp_unslash( $_POST['arrival_time']   ?? '' ) ),
        'return_date'    => sanitize_text_field( wp_unslash( $_POST['return_date']    ?? '' ) ),
        'return_time'    => sanitize_text_field( wp_unslash( $_POST['return_time']    ?? '' ) ),
    ];
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $updated = $wpdb->update(
        $wpdb->prefix . 'quick_bookings',
        $data,
        [ 'id' => $id ],
        array_fill( 0, count( $data ), '%s' ),
        [ '%d' ]
    );
    if ( false === $updated ) {
        wp_send_json_error( 'Database error' );
    }
    wp_send_json_success( 'Booking updated' );
}
