<?php
/**
 * Helper functions.
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

/**
 * Get a plugin setting.
 *
 * @param string $key     Setting key.
 * @param mixed  $default Default value.
 * @return mixed
 */
function fillnova_get_setting( $key, $default = '' ) {
	$settings = get_option( 'fillnova_settings', array() );
	$value    = isset( $settings[ $key ] ) && '' !== $settings[ $key ] ? $settings[ $key ] : $default;
	/**
	 * Filter one Fillnova setting (e.g. to set it from code or wp-config).
	 *
	 * @param mixed  $value Value.
	 * @param string $key   Setting key.
	 */
	return apply_filters( 'fillnova_setting', $value, $key );
}

/**
 * Whether the Pro add-on is active and licensed.
 *
 * @return bool
 */
function fillnova_is_pro() {
	return (bool) apply_filters( 'fillnova_is_pro', false );
}

/**
 * Field types available on the Free plan. Everything else is shown locked (Pro).
 *
 * @return string[]
 */
function fillnova_free_field_types() {
	return (array) apply_filters(
		'fillnova_free_field_types',
		array( 'text', 'textarea', 'email', 'name', 'phone', 'select', 'radio', 'checkbox', 'consent' )
	);
}

/**
 * Template IDs available on the Free plan. Everything else is shown locked (Pro).
 *
 * @return string[]
 */
function fillnova_free_templates() {
	return (array) apply_filters(
		'fillnova_free_templates',
		array( 'contact', 'callback', 'download' )
	);
}

/**
 * How many forms the Free plan may create (0 = unlimited). Pro is always unlimited.
 *
 * @return int
 */
function fillnova_free_form_limit() {
	return (int) apply_filters( 'fillnova_free_form_limit', 3 );
}

/**
 * Upgrade URL.
 *
 * @return string
 */
function fillnova_upgrade_url() {
	return (string) apply_filters( 'fillnova_pro_url', 'https://fillnova.com/pricing/' );
}

/**
 * Brand name (white-label aware).
 *
 * @return string
 */
function fillnova_brand_name() {
	return (string) apply_filters( 'fillnova_brand_name', 'Fillnova' );
}

/**
 * Generate a short unique field id.
 *
 * @return string
 */
function fillnova_uid() {
	return 'f_' . strtolower( wp_generate_password( 6, false, false ) );
}

/**
 * Get the client IP address (best effort, not trusted for security decisions).
 *
 * @return string
 */
function fillnova_client_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
}

/**
 * Allowed HTML for HTML blocks inside forms.
 *
 * @return array
 */
function fillnova_allowed_html() {
	return wp_kses_allowed_html( 'post' );
}

/**
 * Locate a value inside an array by dot path.
 *
 * @param array  $array Array.
 * @param string $key   Key.
 * @param mixed  $default Default.
 * @return mixed
 */
function fillnova_arr( $array, $key, $default = null ) {
	return ( is_array( $array ) && array_key_exists( $key, $array ) ) ? $array[ $key ] : $default;
}

/**
 * Convert a submitted value to a display string.
 *
 * @param mixed $value Value.
 * @return string
 */
function fillnova_value_to_string( $value ) {
	if ( is_array( $value ) ) {
		$flat = array();
		array_walk_recursive(
			$value,
			function ( $v ) use ( &$flat ) {
				if ( '' !== (string) $v ) {
					$flat[] = (string) $v;
				}
			}
		);
		return implode( ', ', $flat );
	}
	return (string) $value;
}

/**
 * Asset version that changes whenever the file changes (busts browser and CDN caches after updates).
 *
 * @param string $rel  Path relative to the plugin folder.
 * @param string $base Plugin folder path.
 * @param string $ver  Plugin version.
 * @return string
 */
function fillnova_asset_ver( $rel, $base = '', $ver = '' ) {
	$base = $base ? $base : FILLNOVA_PATH;
	$ver  = $ver ? $ver : FILLNOVA_VERSION;
	$file = $base . ltrim( $rel, '/' );
	return file_exists( $file ) ? $ver . '.' . filemtime( $file ) : $ver;
}


/**
 * Default validation messages (editable in Settings → Validation).
 *
 * Placeholders: {label} field label, {limit} number limit, {file} file name.
 *
 * @return array key => array( label, default )
 */
function fillnova_message_defaults() {
	return array(
		'required'  => array( __( 'Required field', 'fillnova' ), __( 'This field is required.', 'fillnova' ) ),
		'email'     => array( __( 'Email', 'fillnova' ), __( 'Please enter a valid email address.', 'fillnova' ) ),
		'url'       => array( __( 'Website URL', 'fillnova' ), __( 'Please enter a valid URL.', 'fillnova' ) ),
		'phone'     => array( __( 'Phone', 'fillnova' ), __( 'Please enter a valid phone number.', 'fillnova' ) ),
		'number'    => array( __( 'Number', 'fillnova' ), __( 'Please enter a valid number.', 'fillnova' ) ),
		'min'       => array( __( 'Number below minimum', 'fillnova' ), __( 'The minimum value is {limit}.', 'fillnova' ) ),
		'max'       => array( __( 'Number above maximum', 'fillnova' ), __( 'The maximum value is {limit}.', 'fillnova' ) ),
		'minlength' => array( __( 'Text too short', 'fillnova' ), __( 'Please enter at least {limit} characters.', 'fillnova' ) ),
		'maxlength' => array( __( 'Text too long', 'fillnova' ), __( 'Please enter no more than {limit} characters.', 'fillnova' ) ),
		'date'      => array( __( 'Date', 'fillnova' ), __( 'Please enter a valid date.', 'fillnova' ) ),
		'time'      => array( __( 'Time', 'fillnova' ), __( 'Please enter a valid time.', 'fillnova' ) ),
		'choice'    => array( __( 'Choices (dropdown, radio, checkboxes)', 'fillnova' ), __( 'Please choose one of the available options.', 'fillnova' ) ),
		'rating'    => array( __( 'Rating', 'fillnova' ), __( 'Please choose a rating.', 'fillnova' ) ),
		'consent'   => array( __( 'Consent / GDPR', 'fillnova' ), __( 'You must agree to continue.', 'fillnova' ) ),
		'file_size' => array( __( 'File too large', 'fillnova' ), __( 'The file is too large.', 'fillnova' ) ),
		'file_type' => array( __( 'File type not allowed', 'fillnova' ), __( 'This file type is not allowed.', 'fillnova' ) ),
		'unique'    => array( __( 'Value already used (unique fields)', 'fillnova' ), __( 'This value has already been submitted.', 'fillnova' ) ),
	);
}

/**
 * A validation message: the site's custom text or the default.
 *
 * @param string $key  Message key.
 * @param array  $vars Placeholder values, e.g. array( 'limit' => 5 ).
 * @return string
 */
function fillnova_message( $key, $vars = array() ) {
	$defaults = fillnova_message_defaults();
	$custom   = trim( (string) fillnova_get_setting( 'msg_' . $key ) );
	$text     = '' !== $custom ? $custom : ( isset( $defaults[ $key ] ) ? $defaults[ $key ][1] : '' );
	$map      = array();
	foreach ( (array) $vars as $k => $v ) {
		$map[ '{' . $k . '}' ] = (string) $v;
	}
	$map['{label}'] = isset( $vars['label'] ) ? (string) $vars['label'] : '';
	return trim( strtr( $text, $map ) );
}
