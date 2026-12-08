<?php
/**
 * The one setting this plugin owns.
 *
 * It is registered on `init`, not `admin_init`, so it exists during a REST
 * request as well as in wp-admin. That single detail is what makes the plugin
 * configurable by a tool over the REST API without inventing any custom
 * endpoint or any custom authentication: WordPress core's own
 * /wp/v2/settings writes it, behind core's own `manage_options` check.
 *
 * @package MeetAdmiralConversionTrackingForGoogleAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything off, nothing configured.
 *
 * @return array
 */
function admiral_ctga_defaults() {
	return array(
		'conversion_id'    => '',
		'conversion_label' => '',
		'load_google_tag'  => 'auto',
		'thank_you_paths'  => array(),
		'track_tel'        => false,
		'track_whatsapp'   => false,
		'track_cf7'        => false,
		'install_id'       => '',
	);
}

/**
 * Stored settings, with every key guaranteed present.
 *
 * @return array
 */
function admiral_ctga_settings() {
	$stored = get_option( ADMIRAL_CTGA_OPTION, array() );
	if ( ! is_array( $stored ) ) {
		$stored = array();
	}
	return array_merge( admiral_ctga_defaults(), $stored );
}

/**
 * The two shapes Google gives you, as regular expressions.
 *
 * They are defined once and used in three places — the REST schema, the
 * server-side sanitiser and the browser — so a value that one accepts can
 * never be a value another rejects.
 */
const ADMIRAL_CTGA_ID_RE    = '^AW-[0-9]{6,15}$';
const ADMIRAL_CTGA_LABEL_RE = '^[A-Za-z0-9_-]{1,40}$';

/**
 * The REST schema. `additionalProperties` is false so a caller cannot park
 * arbitrary data in a site's options table through this plugin.
 *
 * The two patterns matter more than they look. Without them a malformed
 * Conversion ID was accepted with a 200 and stored as an empty string, so the
 * caller — Admiral's own API included — was told the write succeeded while
 * the site quietly stopped reporting anything. With them, core answers 400
 * and names the field.
 *
 * @return array
 */
function admiral_ctga_schema() {
	return array(
		'type'                 => 'object',
		'properties'           => array(
			'conversion_id'    => array(
				'type'    => 'string',
				'pattern' => '^(AW-[0-9]{6,15})?$',
			),
			'conversion_label' => array(
				'type'      => 'string',
				'pattern'   => '^([A-Za-z0-9_-]{1,40})?$',
				'maxLength' => 40,
			),
			'load_google_tag'  => array(
				'type' => 'string',
				'enum' => array( 'auto', 'yes', 'no' ),
			),
			'thank_you_paths'  => array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			),
			'track_tel'        => array( 'type' => 'boolean' ),
			'track_whatsapp'   => array( 'type' => 'boolean' ),
			'track_cf7'        => array( 'type' => 'boolean' ),
			'install_id'       => array( 'type' => 'string' ),
		),
		'additionalProperties' => false,
	);
}

/**
 * One thank-you entry, reduced to a safe site-relative path.
 *
 * Accepts a full URL and keeps only its path, because "where do people land
 * after they convert" is a question people answer by pasting a URL.
 *
 * @param mixed $raw Raw user input.
 * @return string Path beginning with a slash, or '' if it cannot be trusted.
 */
function admiral_ctga_clean_path( $raw ) {
	$path = wp_parse_url( trim( (string) $raw ), PHP_URL_PATH );
	if ( ! is_string( $path ) || '' === $path ) {
		return '';
	}
	$path = '/' . ltrim( $path, '/' );
	if ( ! preg_match( '#^/[A-Za-z0-9\-_/\.%]{0,190}$#', $path ) ) {
		return '';
	}
	return $path;
}

/**
 * Remember a value a person typed that we could not accept, so the settings
 * screen can hand it back to them instead of showing an empty box.
 *
 * Per-user and short-lived: two administrators editing at once must not see
 * each other's mistakes, and a rejected value is worthless an hour later.
 *
 * @param array $rejected Field name => the raw string that was refused.
 * @return void
 */
function admiral_ctga_remember_rejected( $rejected ) {
	if ( empty( $rejected ) || ! function_exists( 'get_current_user_id' ) ) {
		return;
	}
	$uid = get_current_user_id();
	if ( $uid ) {
		set_transient( 'admiral_ctga_rejected_' . $uid, $rejected, 5 * MINUTE_IN_SECONDS );
	}
}

/**
 * What the current user last typed and had refused, then forget it.
 *
 * @return array Field name => raw string.
 */
function admiral_ctga_take_rejected() {
	if ( ! function_exists( 'get_current_user_id' ) ) {
		return array();
	}
	$uid = get_current_user_id();
	if ( ! $uid ) {
		return array();
	}
	$key   = 'admiral_ctga_rejected_' . $uid;
	$value = get_transient( $key );
	delete_transient( $key );
	return is_array( $value ) ? $value : array();
}

/**
 * Validate everything, keep nothing questionable.
 *
 * Accepts both shapes it can arrive in: an array of paths from the REST API,
 * and a textarea full of lines from the settings screen.
 *
 * Two rules about refusing input, both learned from the way this behaved
 * before. A value that cannot be parsed does NOT overwrite the working value
 * that is already saved — losing a live configuration to a typo is the worst
 * outcome available here. And a refusal is always said out loud, through
 * add_settings_error, rather than performed silently.
 *
 * Clearing a field on purpose is different from getting it wrong: an empty
 * string is accepted and clears the value.
 *
 * @param mixed $value Incoming settings.
 * @return array Clean settings.
 */
function admiral_ctga_sanitize( $value ) {
	$out = admiral_ctga_defaults();
	if ( ! is_array( $value ) ) {
		return $out;
	}

	// update_option() runs the sanitiser more than once in some flows — once
	// to work out whether anything changed, and again to store it. Saying the
	// same thing twice on one screen looks like two separate problems.
	static $spoken = false;
	$say            = ! $spoken;
	$spoken         = true;

	$current  = admiral_ctga_settings();
	$rejected = array();

	if ( isset( $value['conversion_id'] ) ) {
		$id = strtoupper( trim( (string) $value['conversion_id'] ) );
		if ( '' === $id ) {
			$out['conversion_id'] = '';
		} elseif ( preg_match( '/' . ADMIRAL_CTGA_ID_RE . '/', $id ) ) {
			$out['conversion_id'] = $id;
		} else {
			$out['conversion_id']      = $current['conversion_id'];
			$rejected['conversion_id'] = (string) $value['conversion_id'];
			if ( $say ) {
				add_settings_error(
					ADMIRAL_CTGA_OPTION,
					'admiral_ctga_conversion_id',
					__( 'That Conversion ID was not saved. Google writes it as AW- followed by 9 to 11 digits, like AW-123456789. Copy it from Google Ads rather than typing it, and leave out any spaces.', 'meetadmiral-conversion-tracking-google-ads' ),
					'error'
				);
			}
		}
	}

	if ( isset( $value['conversion_label'] ) ) {
		$label = trim( (string) $value['conversion_label'] );
		if ( '' === $label ) {
			$out['conversion_label'] = '';
		} elseif ( preg_match( '/' . ADMIRAL_CTGA_LABEL_RE . '/', $label ) ) {
			$out['conversion_label'] = $label;
		} else {
			$out['conversion_label']      = $current['conversion_label'];
			$rejected['conversion_label'] = (string) $value['conversion_label'];
			if ( $say ) {
				add_settings_error(
					ADMIRAL_CTGA_OPTION,
					'admiral_ctga_conversion_label',
					__( 'That Conversion label was not saved. A label is up to 40 letters, numbers, hyphens or underscores, like AbC-D_efGh. If you pasted the whole line Google showed you, keep only the part after the slash.', 'meetadmiral-conversion-tracking-google-ads' ),
					'error'
				);
			}
		}
	}

	admiral_ctga_remember_rejected( $rejected );

	if ( isset( $value['load_google_tag'] )
		&& in_array( $value['load_google_tag'], array( 'auto', 'yes', 'no' ), true ) ) {
		$out['load_google_tag'] = $value['load_google_tag'];
	}

	if ( isset( $value['thank_you_paths'] ) ) {
		$raw = $value['thank_you_paths'];
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\r\n,]+/', $raw );
		}
		$paths   = array();
		$dropped = array();
		foreach ( (array) $raw as $one ) {
			if ( '' === trim( (string) $one ) ) {
				continue;
			}
			if ( count( $paths ) >= 10 ) {
				$dropped[] = (string) $one;
				continue;
			}
			$clean = admiral_ctga_clean_path( $one );
			if ( '' === $clean ) {
				$dropped[] = (string) $one;
			} elseif ( ! in_array( $clean, $paths, true ) ) {
				$paths[] = $clean;
			}
		}
		$out['thank_you_paths'] = $paths;
		if ( $say && ! empty( $dropped ) ) {
			add_settings_error(
				ADMIRAL_CTGA_OPTION,
				'admiral_ctga_paths',
				sprintf(
					/* translators: %s: the lines that could not be used, comma separated. */
					__( 'These lines were not saved as pages: %s. A page needs to be a path on this site, like /thank-you, and there is room for ten of them.', 'meetadmiral-conversion-tracking-google-ads' ),
					implode( ', ', array_map( 'sanitize_text_field', array_slice( $dropped, 0, 5 ) ) )
				),
				'error'
			);
		}
	}

	foreach ( array( 'track_tel', 'track_whatsapp', 'track_cf7' ) as $flag ) {
		$out[ $flag ] = ! empty( $value[ $flag ] ) && 'false' !== $value[ $flag ];
	}

	if ( isset( $value['install_id'] ) ) {
		$out['install_id'] = substr(
			preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $value['install_id'] ) ),
			0,
			32
		);
	}

	return $out;
}

add_action( 'init', 'admiral_ctga_register_setting' );
/**
 * Register the setting for both wp-admin and the REST API.
 */
function admiral_ctga_register_setting() {
	register_setting(
		'admiral_ctga',
		ADMIRAL_CTGA_OPTION,
		array(
			'type'              => 'object',
			'label'             => __( 'Google Ads conversion tracking', 'meetadmiral-conversion-tracking-google-ads' ),
			'default'           => admiral_ctga_defaults(),
			'sanitize_callback' => 'admiral_ctga_sanitize',
			'show_in_rest'      => array( 'schema' => admiral_ctga_schema() ),
		)
	);
}
