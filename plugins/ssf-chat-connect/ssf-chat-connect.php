<?php
/**
 * Plugin Name: SSF Chat Connect – Product Enquiry Basket
 * Plugin URI: https://ssfllc.com/ssf-chat-connect/
 * Description: Let visitors collect products and quantities, review their enquiry, then contact one WhatsApp business number. Includes WooCommerce variations and business hours.
 * Version: 0.2.1
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: Smart Solutions Framework
 * Author URI: https://ssfllc.com/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ssf-chat-connect
 *
 * @package SSF_Chat_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SSFCC_VERSION', '0.2.1' );
define( 'SSFCC_PLUGIN_FILE', __FILE__ );

/**
 * Return the original, opt-in defaults. No owner contacts ship in the plugin.
 *
 * @return array
 */
function ssfcc_defaults() {
	return array(
		'enabled'  => false,
		'phone'    => '',
		'label'    => __( 'Chat with us', 'ssf-chat-connect' ),
		'message'  => __( 'Hello! I would like to ask about {page_title}: {page_url}', 'ssf-chat-connect' ),
		'colour'   => '#087f5b',
		'position' => 'right',
		'devices'  => 'both',
		'basket_enabled' => false,
		'hours_enabled' => false,
		'hours' => array_fill( 0, 7, array( 'enabled' => false, 'open' => '09:00', 'close' => '17:00' ) ),
		'away_message' => __( 'Outside our business hours. You can leave an enquiry and we will respond when available.', 'ssf-chat-connect' ),
	);
}

/**
 * Validate an international destination, accepting ordinary presentation marks.
 *
 * @param string $phone Phone number supplied by an administrator.
 * @return string Digits, or an empty string for an invalid value.
 */
function ssfcc_normalize_phone( $phone ) {
	if ( ! is_string( $phone ) || preg_match( '/[\x00-\x1F\x7F]/', $phone ) ) {
		return '';
	}
	$phone = trim( $phone );
	if ( ! preg_match( '/^\+?[0-9][0-9 ().-]*$/D', $phone ) ) {
		return '';
	}
	$digits = preg_replace( '/[^0-9]/', '', $phone );
	return preg_match( '/^[1-9][0-9]{6,14}$/D', $digits ) ? $digits : '';
}

/**
 * Bound text using characters where the host supports multibyte strings.
 *
 * @param string $text Text.
 * @param int    $length Maximum length.
 * @return string
 */
function ssfcc_limit_text( $text, $length ) {
	return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
}

/**
 * Choose black or white to retain readable contrast with a configured colour.
 *
 * @param string $colour Validated hex colour.
 * @return string
 */
function ssfcc_text_colour( $colour ) {
	$colour = sanitize_hex_color( $colour );
	$hex    = ltrim( $colour ? $colour : '#087f5b', '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$channels = array();
	foreach ( array( 0, 2, 4 ) as $offset ) {
		$value      = hexdec( substr( $hex, $offset, 2 ) ) / 255;
		$channels[] = $value <= 0.04045 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
	}
	$luminance = ( 0.2126 * $channels[0] ) + ( 0.7152 * $channels[1] ) + ( 0.0722 * $channels[2] );
	return $luminance > 0.179 ? '#000000' : '#ffffff';
}

/**
 * Pure sanitisation shared by stored reads and the Settings API.
 *
 * @param mixed $input Untrusted settings.
 * @return array
 */
function ssfcc_sanitize_settings( $input ) {
	$defaults = ssfcc_defaults();
	$input    = is_array( $input ) ? $input : array();
	$phone    = ssfcc_normalize_phone( isset( $input['phone'] ) && is_string( $input['phone'] ) ? $input['phone'] : '' );
	$label    = isset( $input['label'] ) && is_string( $input['label'] ) ? sanitize_text_field( $input['label'] ) : $defaults['label'];
	$message  = isset( $input['message'] ) && is_string( $input['message'] ) ? sanitize_textarea_field( $input['message'] ) : $defaults['message'];
	$colour   = isset( $input['colour'] ) && is_string( $input['colour'] ) ? sanitize_hex_color( $input['colour'] ) : '';
	if ( $colour && 4 === strlen( $colour ) ) {
		$colour = '#' . $colour[1] . $colour[1] . $colour[2] . $colour[2] . $colour[3] . $colour[3];
	}
	return array(
		'enabled'  => ! empty( $input['enabled'] ) && '' !== $phone,
		'phone'    => $phone,
		'label'    => ssfcc_limit_text( '' !== $label ? $label : $defaults['label'], 80 ),
		'message'  => ssfcc_limit_text( $message, 2000 ),
		'colour'   => $colour ? $colour : $defaults['colour'],
		'position' => isset( $input['position'] ) && 'left' === $input['position'] ? 'left' : 'right',
		'devices'  => isset( $input['devices'] ) && in_array( $input['devices'], array( 'both', 'mobile', 'desktop' ), true ) ? $input['devices'] : 'both',
		'basket_enabled' => ! empty( $input['basket_enabled'] ),
		'hours_enabled' => ! empty( $input['hours_enabled'] ),
		'hours' => ssfcc_basket_sanitize_hours( $input['hours'] ?? array() ),
		'away_message' => isset( $input['away_message'] ) && is_string( $input['away_message'] ) ? ssfcc_limit_text( sanitize_textarea_field( $input['away_message'] ), 500 ) : $defaults['away_message'],
	);
}

/**
 * Get bounded settings without creating options or modifying stored records.
 *
 * @return array
 */
function ssfcc_get_settings() {
	return ssfcc_sanitize_settings( get_option( 'ssfcc_settings', ssfcc_defaults() ) );
}

/**
 * Build a link to the fixed WhatsApp destination, not a user-controlled host.
 *
 * @param string $phone International number.
 * @param string $message Plain prepared message.
 * @return string Empty when invalid.
 */
function ssfcc_build_link( $phone, $message = '' ) {
	$phone = ssfcc_normalize_phone( $phone );
	if ( '' === $phone || ! is_string( $message ) ) {
		return '';
	}
	$message = ssfcc_limit_text( wp_strip_all_tags( $message ), 6000 );
	return 'https://wa.me/' . $phone . ( '' !== $message ? '?text=' . rawurlencode( $message ) : '' );
}

/**
 * Generate a public canonical URL, retaining only required WordPress routing.
 * Visitor request URLs, campaign parameters and fragments are never consulted.
 * Plain permalinks need routing queries such as ?p=123 or ?product=tractor.
 *
 * @param int $post_id Public post identifier; zero uses the site homepage.
 * @return string
 */
function ssfcc_public_canonical_url( $post_id = 0 ) {
	$home = esc_url_raw( preg_replace( '/[?#].*$/', '', home_url( '/' ) ), array( 'http', 'https' ) );
	$post = get_post( absint( $post_id ) );
	if ( ! $post_id || ! $post || ! is_post_publicly_viewable( $post ) || '' !== (string) $post->post_password || post_password_required( $post ) ) {
		return $home;
	}
	$permalink = esc_url_raw( (string) get_permalink( $post ), array( 'http', 'https' ) );
	if ( '' === $permalink ) {
		return $home;
	}
	$parts = wp_parse_url( $permalink );
	$base  = preg_replace( '/[?#].*$/', '', $permalink );
	$query = array();
	if ( ! empty( $parts['query'] ) ) {
		wp_parse_str( $parts['query'], $query );
	}
	$safe = array();
	foreach ( array( 'p', 'page_id', 'attachment_id' ) as $key ) {
		if ( isset( $query[ $key ] ) && is_scalar( $query[ $key ] ) && ctype_digit( (string) $query[ $key ] ) && absint( $query[ $key ] ) === (int) $post->ID ) {
			$safe[ $key ] = (int) $post->ID;
		}
	}
	if ( isset( $query['post_type'] ) && is_string( $query['post_type'] ) && $query['post_type'] === $post->post_type ) {
		$safe['post_type'] = $post->post_type;
	}
	$type      = get_post_type_object( $post->post_type );
	$query_var = $type && is_string( $type->query_var ) ? $type->query_var : '';
	if ( $query_var && isset( $query[ $query_var ] ) && is_string( $query[ $query_var ] ) && in_array( $query[ $query_var ], array( $post->post_name, rawurldecode( $post->post_name ) ), true ) ) {
		$safe[ $query_var ] = $post->post_name;
	}
	if ( 'page' === $post->post_type && isset( $query['pagename'] ) && is_string( $query['pagename'] ) && in_array( $query['pagename'], array( get_page_uri( $post ), rawurldecode( get_page_uri( $post ) ) ), true ) ) {
		$safe['pagename'] = get_page_uri( $post );
	}
	return esc_url_raw( $safe ? add_query_arg( $safe, $base ) : $base, array( 'http', 'https' ) );
}

/**
 * Public content context generated from WordPress, never a visitor request URL.
 *
 * @return array
 */
function ssfcc_context() {
	$post_id = is_singular() ? absint( get_queried_object_id() ) : 0;
	$post    = $post_id ? get_post( $post_id ) : null;
	if ( ! $post || ! is_post_publicly_viewable( $post ) || '' !== (string) $post->post_password || post_password_required( $post ) ) {
		$post_id = 0;
	}
	$url   = ssfcc_public_canonical_url( $post_id );
	$title = $post_id ? get_the_title( $post_id ) : get_bloginfo( 'name' );
	return array(
		'site_name'  => wp_strip_all_tags( html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, get_bloginfo( 'charset' ) ? get_bloginfo( 'charset' ) : 'UTF-8' ) ),
		'page_title' => wp_strip_all_tags( html_entity_decode( (string) $title, ENT_QUOTES, get_bloginfo( 'charset' ) ? get_bloginfo( 'charset' ) : 'UTF-8' ) ),
		'page_url'   => $url,
		'post_id'    => $post_id,
	);
}

/**
 * Expand only known context fields; never evaluate arbitrary template code.
 *
 * @param string $template Administrator's template.
 * @param array  $context Context.
 * @return string
 */
function ssfcc_expand_message( $template, $context ) {
	if ( ! is_string( $template ) || ! is_array( $context ) ) {
		return '';
	}
	$replacements = array();
	foreach ( array( 'site_name', 'page_title', 'page_url' ) as $key ) {
		$value = isset( $context[ $key ] ) && is_scalar( $context[ $key ] ) ? (string) $context[ $key ] : '';
		if ( 'page_url' === $key ) {
			$value = ssfcc_public_canonical_url( isset( $context['post_id'] ) ? absint( $context['post_id'] ) : 0 );
		} else {
			$value = sanitize_text_field( $value );
		}
		$replacements[ '{' . $key . '}' ] = $value;
	}
	return ssfcc_limit_text( wp_strip_all_tags( strtr( $template, $replacements ) ), 6000 );
}

/**
 * Whether the Free frontend is eligible, also allowing an add-on to replace it.
 *
 * @return bool
 */
function ssfcc_use_free_widget() {
	$settings = ssfcc_get_settings();
	return $settings['enabled'] && '' !== $settings['phone'] && ! is_admin() && ! is_feed() && ! is_embed() && (bool) apply_filters( 'ssfcc_use_free_widget', true );
}

/** Enqueue local assets only when a valid, enabled button can be shown. */
function ssfcc_enqueue_frontend() {
	if ( ! ssfcc_use_free_widget() ) {
		return;
	}
	wp_enqueue_style( 'ssf-chat-connect', plugins_url( 'assets/frontend.css', __FILE__ ), array(), SSFCC_VERSION );
	$settings = ssfcc_get_settings();
	wp_add_inline_style( 'ssf-chat-connect', '.ssfcc-button{--ssfcc-colour:' . $settings['colour'] . ';--ssfcc-text:' . ssfcc_text_colour( $settings['colour'] ) . ';}' );
}
add_action( 'wp_enqueue_scripts', 'ssfcc_enqueue_frontend' );

/**
 * Original generic speech-bubble icon; no third-party brand artwork is bundled.
 *
 * @return string
 */
function ssfcc_icon() {
	return '<svg class="ssfcc-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M20 11.5a8 8 0 0 1-8.2 7.8 9.7 9.7 0 0 1-3.5-.7L4 20l1.3-4.1A7.5 7.5 0 0 1 3.5 11 8 8 0 0 1 12 3.5a8 8 0 0 1 8 8Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M8 11.5h.01M12 11.5h.01M16 11.5h.01" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg>';
}

/**
 * Render the same destination for floating and inline placements.
 *
 * @param bool   $floating Floating placement.
 * @param string $label Optional shortcode label.
 * @return string
 */
function ssfcc_button_html( $floating = false, $label = '' ) {
	if ( ! ssfcc_use_free_widget() ) {
		return '';
	}
	$settings = ssfcc_get_settings();
	$message  = ssfcc_expand_message( $settings['message'], ssfcc_context() );
	$link     = ssfcc_build_link( $settings['phone'], $message );
	$label    = '' !== $label ? ssfcc_limit_text( sanitize_text_field( $label ), 80 ) : $settings['label'];
	$classes  = 'ssfcc-button ssfcc-device-' . $settings['devices'];
	$classes .= $floating ? ' ssfcc-floating ssfcc-position-' . $settings['position'] : ' ssfcc-inline';
	if ( $settings['basket_enabled'] ) {
		return '<button type="button" class="' . esc_attr( $classes ) . '" data-ssfcc-open aria-haspopup="dialog">' . ssfcc_icon() . '<span>' . esc_html( $label ) . '</span> <span data-ssfcc-count aria-label="' . esc_attr__( 'Basket item count', 'ssf-chat-connect' ) . '">0</span></button>';
	}
	/* translators: %s: the visible contact button label. */
	$aria = sprintf( __( '%s — opens WhatsApp in a new tab', 'ssf-chat-connect' ), $label );
	return '<a class="' . esc_attr( $classes ) . '" href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr( $aria ) . '">' . ssfcc_icon() . '<span>' . esc_html( $label ) . '</span></a>';
}

/** Output one floating contact button. */
function ssfcc_render_floating() {
	// The complete HTML is escaped at construction; the SVG is fixed local markup.
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo ssfcc_button_html( true );
}
add_action( 'wp_footer', 'ssfcc_render_floating' );

/**
 * Shortcode: [ssf_chat_connect label="Ask us"].
 *
 * @param array $attributes Shortcode attributes.
 * @return string
 */
function ssfcc_shortcode( $attributes ) {
	$attributes = shortcode_atts( array( 'label' => '' ), $attributes, 'ssf_chat_connect' );
	$html       = ssfcc_button_html( false, is_string( $attributes['label'] ) ? $attributes['label'] : '' );
	return apply_filters( 'ssfcc_shortcode_output', $html, $attributes );
}
add_shortcode( 'ssf_chat_connect', 'ssfcc_shortcode' );

require_once __DIR__ . '/includes/basket.php';
require_once __DIR__ . '/includes/admin.php';

// Optional administrator information; no front-end output or remote requests.
if ( is_admin() ) {
    require_once __DIR__ . '/includes/class-ssf-upgrade-info.php';
    \SSFCCUP_Upgrade_Info::boot( __FILE__ );
}
