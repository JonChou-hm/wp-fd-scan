<?php
/**
 * What the visitor's browser actually gets.
 *
 * @package MeetAdmiralConversionTrackingForGoogleAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * JSON for embedding in a script tag.
 *
 * Slashes stay literal — wp_json_encode escapes them by default, which would
 * turn the send_to value AW-1/Label into AW-1\/Label and quietly break both
 * the conversion and anything reading the page to check it landed. Angle
 * brackets are hex-escaped so no value can close the script tag.
 *
 * @param mixed $value Anything json_encode accepts.
 * @return string
 */
function admiral_ctga_js( $value ) {
	return (string) wp_json_encode( $value, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

/**
 * Settings plus the two decisions the front end needs, or null when there is
 * nothing to do. Computed once per request.
 *
 * @return array|null
 */
function admiral_ctga_active_config() {
	static $cached = false;
	if ( false !== $cached ) {
		return $cached;
	}

	$settings = admiral_ctga_settings();
	if ( '' === $settings['conversion_id'] || '' === $settings['conversion_label'] ) {
		$cached = null;
		return null;
	}

	$other = admiral_ctga_other_tag();
	if ( 'yes' === $settings['load_google_tag'] ) {
		$load = true;
	} elseif ( 'no' === $settings['load_google_tag'] ) {
		$load = false;
	} else {
		$load = ( '' === $other['source'] );
	}

	$settings['load']  = $load;
	$settings['other'] = $other;
	$cached            = $settings;
	return $cached;
}

/**
 * Does this request match one of the configured thank-you pages?
 *
 * @param array $paths Configured paths.
 * @return bool
 */
function admiral_ctga_is_conversion_page( $paths ) {
	if ( empty( $paths ) ) {
		return false;
	}
	$uri = isset( $_SERVER['REQUEST_URI'] )
		? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
		: '';
	$here = wp_parse_url( $uri, PHP_URL_PATH );
	$here = '/' . trim( (string) $here, '/' );
	foreach ( $paths as $path ) {
		if ( $here === '/' . trim( (string) $path, '/' ) ) {
			return true;
		}
	}
	return false;
}

add_action( 'wp_enqueue_scripts', 'admiral_ctga_enqueue', 99 );
/**
 * Load gtag.js when nobody else is, and the trigger script when it is needed.
 *
 * Priority 99: every other plugin has registered its scripts by now, which is
 * what makes the duplicate check above worth anything.
 */
function admiral_ctga_enqueue() {
	$config = admiral_ctga_active_config();
	if ( null === $config ) {
		return;
	}

	if ( $config['load'] ) {
		// Version is deliberately null: this file lives on Google's servers,
		// Google versions it, and appending our own ?ver= would change a URL
		// we do not own.
		wp_enqueue_script(
			'admiral-ctga-gtag',
			'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $config['conversion_id'] ),
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- external Google-hosted script; see above.
			false
		);
		wp_script_add_data( 'admiral-ctga-gtag', 'strategy', 'async' );
	}

	if ( $config['track_tel'] || $config['track_whatsapp'] || $config['track_cf7'] ) {
		wp_enqueue_script(
			'admiral-ctga-triggers',
			plugins_url( 'assets/admiral-tag.js', ADMIRAL_CTGA_FILE ),
			array(),
			ADMIRAL_CTGA_VERSION,
			true
		);
	}
}

add_action( 'wp_head', 'admiral_ctga_head', 20 );
/**
 * The marker, the config, and — on a thank-you page — the conversion itself.
 *
 * Priority 20 puts this after wp_print_head_scripts (9), so gtag.js is
 * already requested by the time the configuration runs. Order does not
 * actually matter — gtag() queues into dataLayer — but reading the page
 * should not require knowing that.
 */
function admiral_ctga_head() {
	$config = admiral_ctga_active_config();
	if ( null === $config ) {
		return;
	}

	// Deliberately detectable, the way Site Kit's own marker is: anything
	// checking whether this site is already tagged should be able to tell,
	// including tools that are not ours.
	echo "\n<!-- Google Ads conversion tracking by Admiral (" .
		esc_html( 'meetadmiral-conversion-tracking-google-ads ' . ADMIRAL_CTGA_VERSION ) .
		") -->\n";

	$payload = array(
		'v'             => 1,
		'conversion_id' => $config['conversion_id'],
		'label'         => $config['conversion_label'],
		'tag_source'    => $config['load'] ? 'self' : ( '' !== $config['other']['source'] ? $config['other']['source'] : 'other' ),
		'install_id'    => $config['install_id'],
		'version'       => ADMIRAL_CTGA_VERSION,
		'triggers'      => array(
			'paths'    => array_values( $config['thank_you_paths'] ),
			'tel'      => (bool) $config['track_tel'],
			'whatsapp' => (bool) $config['track_whatsapp'],
			'cf7'      => (bool) $config['track_cf7'],
		),
	);

	$javascript = 'window.dataLayer=window.dataLayer||[];' .
		'function gtag(){dataLayer.push(arguments);}';

	if ( $config['load'] ) {
		$javascript .= "gtag('js',new Date());" .
			'gtag(' . admiral_ctga_js( 'config' ) . ',' .
			admiral_ctga_js( $config['conversion_id'] ) . ');';
	} elseif ( $config['other']['id'] !== $config['conversion_id'] ) {
		// Somebody else's loader, but for a different Google Ads account. A
		// send_to for an ID that was never configured silently does nothing,
		// so configure ours on their loader. Configuring an extra ID cannot
		// double-count; only firing the same conversion twice can.
		$javascript .= 'gtag(' . admiral_ctga_js( 'config' ) . ',' .
			admiral_ctga_js( $config['conversion_id'] ) . ');';
	}

	$javascript .= 'window.admiralTagConfig=' . admiral_ctga_js( $payload ) . ';';

	if ( admiral_ctga_is_conversion_page( $config['thank_you_paths'] ) ) {
		$javascript .= 'gtag(' . admiral_ctga_js( 'event' ) . ',' .
			admiral_ctga_js( 'conversion' ) . ',{' . admiral_ctga_js( 'send_to' ) . ':' .
			admiral_ctga_js( $config['conversion_id'] . '/' . $config['conversion_label'] ) .
			'});';
	}

	wp_print_inline_script_tag( $javascript );
}
