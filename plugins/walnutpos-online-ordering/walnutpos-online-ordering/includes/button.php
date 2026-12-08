<?php
/**
 * The button: shortcode, block and floating button.
 *
 * The link gets the classes of WordPress's own Button block (wp-block-button__link and
 * wp-element-button) inside a wp-block-button wrapper, so it takes the theme's button style.
 * Block themes style it through theme.json; classic themes style the Button block's classes.
 *
 * @package WalnutPOS_Online_Ordering
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The text to show: this button's own text, else the saved text, else "Order online".
 *
 * @param string $text This button's own text, or ''.
 * @return string
 */
function walnutpos_ordering_button_text( $text = '' ) {
	$text = trim( (string) $text );
	if ( '' === $text ) {
		$settings = walnutpos_ordering_get_settings();
		$text     = trim( $settings['text'] );
	}
	if ( '' === $text ) {
		$text = __( 'Order online', 'walnutpos-online-ordering' );
	}

	return $text;
}

/**
 * The link itself, or '' when no ordering page link is saved.
 *
 * @param string $text This button's own text, or '' for the saved text.
 * @return string
 */
function walnutpos_ordering_button_link( $text = '' ) {
	$settings = walnutpos_ordering_get_settings();
	$link     = walnutpos_ordering_normalize_link( $settings['link'] );
	if ( '' === $link ) {
		return '';
	}

	return sprintf(
		'<a class="wp-block-button__link wp-element-button walnutpos-order-button" href="%1$s">%2$s</a>',
		esc_url( $link ),
		esc_html( walnutpos_ordering_button_text( $text ) )
	);
}

/**
 * Registers the stylesheet, the editor script and the block.
 */
function walnutpos_ordering_register_block() {
	wp_register_style(
		'walnutpos-online-ordering',
		plugins_url( 'assets/button.css', WALNUTPOS_ORDERING_FILE ),
		array(),
		WALNUTPOS_ORDERING_VERSION
	);

	wp_register_script(
		'walnutpos-order-button-editor',
		plugins_url( 'blocks/order-button/index.js', WALNUTPOS_ORDERING_FILE ),
		array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
		WALNUTPOS_ORDERING_VERSION,
		true
	);
	wp_set_script_translations( 'walnutpos-order-button-editor', 'walnutpos-online-ordering' );

	register_block_type(
		WALNUTPOS_ORDERING_DIR . 'blocks/order-button',
		array(
			'render_callback' => 'walnutpos_ordering_render_block',
		)
	);
}
add_action( 'init', 'walnutpos_ordering_register_block' );

/**
 * Loads the plugin's stylesheet, and WordPress's own Button block stylesheet where it is loaded
 * on its own (block themes load each block's styles only on pages that use the block). With it
 * comes the theme's theme.json style for buttons, so this button matches the theme's Button
 * blocks on pages that have none of them.
 */
function walnutpos_ordering_enqueue_styles() {
	if ( wp_style_is( 'wp-block-button', 'registered' ) ) {
		wp_enqueue_style( 'wp-block-button' );
	}
	wp_enqueue_style( 'walnutpos-online-ordering' );
}

/**
 * Renders the "WalnutPOS order button" block.
 *
 * @param array $attributes The block's attributes.
 * @return string
 */
function walnutpos_ordering_render_block( $attributes ) {
	$text   = isset( $attributes['text'] ) ? sanitize_text_field( (string) $attributes['text'] ) : '';
	$button = walnutpos_ordering_button_link( $text );
	if ( '' === $button ) {
		return '';
	}

	walnutpos_ordering_enqueue_styles();

	return sprintf(
		'<div %1$s>%2$s</div>',
		get_block_wrapper_attributes( array( 'class' => 'wp-block-button' ) ),
		$button
	);
}

/**
 * The [walnutpos_order_button] shortcode. Takes an optional text attribute.
 *
 * @param array|string $atts The shortcode's attributes.
 * @return string
 */
function walnutpos_ordering_shortcode( $atts ) {
	$atts   = shortcode_atts( array( 'text' => '' ), $atts, 'walnutpos_order_button' );
	$button = walnutpos_ordering_button_link( sanitize_text_field( (string) $atts['text'] ) );
	if ( '' === $button ) {
		return '';
	}

	walnutpos_ordering_enqueue_styles();

	return '<span class="wp-block-button walnutpos-order-button-wrap">' . $button . '</span>';
}
add_shortcode( 'walnutpos_order_button', 'walnutpos_ordering_shortcode' );

/**
 * Whether the floating button shows on this request.
 *
 * @return bool
 */
function walnutpos_ordering_floating_is_on() {
	$settings = walnutpos_ordering_get_settings();

	return $settings['floating'] && '' !== walnutpos_ordering_normalize_link( $settings['link'] );
}

/**
 * Loads the styles in the page head when the floating button is on. Priority 5 runs before
 * WordPress adds the theme's per-block styles at 10, so the button styles come with it.
 */
function walnutpos_ordering_enqueue_floating_style() {
	if ( walnutpos_ordering_floating_is_on() ) {
		walnutpos_ordering_enqueue_styles();
	}
}
add_action( 'wp_enqueue_scripts', 'walnutpos_ordering_enqueue_floating_style', 5 );

/**
 * Prints the floating button at the end of the page.
 */
function walnutpos_ordering_print_floating_button() {
	if ( ! walnutpos_ordering_floating_is_on() ) {
		return;
	}

	$button = walnutpos_ordering_button_link();
	if ( '' === $button ) {
		return;
	}

	echo wp_kses_post( '<div class="wp-block-button walnutpos-order-floating">' . $button . '</div>' ) . "\n";
}
add_action( 'wp_footer', 'walnutpos_ordering_print_floating_button' );
