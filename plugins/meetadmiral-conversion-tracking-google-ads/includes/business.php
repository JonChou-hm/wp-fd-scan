<?php
/**
 * Structured data saying what the business is.
 *
 * A home page that carries no structured data leaves search engines and AI
 * assistants to guess who is behind it. This prints one schema.org
 * Organization block on the front page, built only from what somebody typed
 * or confirmed: a name, the website, a sentence about the business and the
 * places it serves. No phone number, address or profile link is invented.
 *
 * It is its own option in its own settings group, deliberately. options.php
 * resets every option of a group that is missing from the posted form, so
 * sharing the conversion settings' group would wipe this every time somebody
 * saved that screen.
 *
 * @package MeetAdmiralConversionTrackingForGoogleAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ADMIRAL_CTGA_BUSINESS_OPTION', 'admiral_ctga_business' );

/**
 * Nothing said about the business.
 *
 * @return array
 */
function admiral_ctga_business_defaults() {
	return array(
		'name'        => '',
		'url'         => '',
		'description' => '',
		'area_served' => array(),
		'install_id'  => '',
	);
}

/**
 * Stored business details, with every key present.
 *
 * @return array
 */
function admiral_ctga_business() {
	$stored = get_option( ADMIRAL_CTGA_BUSINESS_OPTION, array() );
	if ( ! is_array( $stored ) ) {
		$stored = array();
	}
	return array_merge( admiral_ctga_business_defaults(), $stored );
}

/**
 * The REST schema. Fixed fields only, so this cannot be used to print
 * arbitrary markup or arbitrary structured data on somebody's site.
 *
 * @return array
 */
function admiral_ctga_business_schema() {
	return array(
		'type'                 => 'object',
		'properties'           => array(
			'name'        => array(
				'type'      => 'string',
				'maxLength' => 200,
			),
			'url'         => array(
				'type'      => 'string',
				'maxLength' => 300,
				'pattern'   => '^(https?://.+)?$',
			),
			'description' => array(
				'type'      => 'string',
				'maxLength' => 500,
			),
			'area_served' => array(
				'type'     => 'array',
				'maxItems' => 10,
				'items'    => array(
					'type'      => 'string',
					'maxLength' => 100,
				),
			),
			'install_id'  => array(
				'type'    => 'string',
				'pattern' => '^[a-z0-9]{0,32}$',
			),
		),
		'additionalProperties' => false,
	);
}

/**
 * Validate everything. Accepts the REST shape (an array of places) and the
 * settings screen's shape (one place per line).
 *
 * @param mixed $value Incoming details.
 * @return array Clean details.
 */
function admiral_ctga_business_sanitize( $value ) {
	$out = admiral_ctga_business_defaults();
	if ( ! is_array( $value ) ) {
		return $out;
	}

	if ( isset( $value['name'] ) ) {
		$out['name'] = mb_substr( sanitize_text_field( (string) $value['name'] ), 0, 200 );
	}

	if ( isset( $value['url'] ) ) {
		$url = esc_url_raw( trim( (string) $value['url'] ), array( 'http', 'https' ) );
		$out['url'] = strlen( $url ) <= 300 ? $url : '';
	}

	if ( isset( $value['description'] ) ) {
		$out['description'] = mb_substr( sanitize_textarea_field( (string) $value['description'] ), 0, 500 );
	}

	if ( isset( $value['area_served'] ) ) {
		$raw = $value['area_served'];
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\r\n]+/', $raw );
		}
		$places = array();
		foreach ( (array) $raw as $one ) {
			$place = mb_substr( sanitize_text_field( (string) $one ), 0, 100 );
			if ( '' !== $place && ! in_array( $place, $places, true ) && count( $places ) < 10 ) {
				$places[] = $place;
			}
		}
		$out['area_served'] = $places;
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

add_action( 'init', 'admiral_ctga_register_business' );
/**
 * Register it for wp-admin and for core's /wp/v2/settings, the same way as
 * the conversion settings: no route of our own, core's own permission check.
 */
function admiral_ctga_register_business() {
	register_setting(
		'admiral_ctga_business',
		ADMIRAL_CTGA_BUSINESS_OPTION,
		array(
			'type'              => 'object',
			'label'             => __( 'What search engines are told about the business', 'meetadmiral-conversion-tracking-google-ads' ),
			'default'           => admiral_ctga_business_defaults(),
			'sanitize_callback' => 'admiral_ctga_business_sanitize',
			'show_in_rest'      => array( 'schema' => admiral_ctga_business_schema() ),
		)
	);
}

/**
 * The schema.org block, or null when there is not enough to say anything.
 *
 * @param array $business Stored details.
 * @return array|null
 */
function admiral_ctga_business_jsonld( $business ) {
	if ( '' === $business['name'] || '' === $business['url'] ) {
		return null;
	}
	$data = array(
		'@context' => 'https://schema.org',
		'@type'    => 'Organization',
		'name'     => $business['name'],
		'url'      => $business['url'],
	);
	if ( '' !== $business['description'] ) {
		$data['description'] = $business['description'];
	}
	if ( ! empty( $business['area_served'] ) ) {
		$data['areaServed'] = array_values( $business['area_served'] );
	}
	return $data;
}

add_action( 'wp_head', 'admiral_ctga_print_business', 21 );
/**
 * Print it on the front page only: that is the page that speaks for the
 * business, and the page anything checking for it reads.
 */
function admiral_ctga_print_business() {
	if ( ! is_front_page() ) {
		return;
	}
	$business = admiral_ctga_business();
	$data     = admiral_ctga_business_jsonld( $business );
	if ( null === $data ) {
		return;
	}
	$attributes = array( 'type' => 'application/ld+json' );
	if ( '' !== $business['install_id'] ) {
		// How Admiral finds its own block again, to check it or remove it.
		$attributes['data-admiral-fix'] = $business['install_id'];
	}
	// JSON_HEX_TAG and JSON_HEX_AMP: nothing anybody typed can close the tag.
	wp_print_inline_script_tag(
		(string) wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
		$attributes
	);
}
