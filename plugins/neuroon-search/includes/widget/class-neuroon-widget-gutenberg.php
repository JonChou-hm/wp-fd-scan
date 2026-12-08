<?php
/**
 * Gutenberg Block Registration
 *
 * Registers the neuroon/search block for the WordPress block editor.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Widget_Gutenberg {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'init', array( __CLASS__, 'register_frontend_style' ) );
	}

	/**
	 * Register the widget-areas style as a handle. The style is referenced from
	 * block.json's "viewStyle" field, so WordPress only enqueues it when a page
	 * actually renders the block.
	 */
	public static function register_frontend_style() {
		wp_register_style(
			'neuroon-widget-areas',
			NEUROON_PLUGIN_URL . 'assets/css/widget-areas.css',
			array(),
			NEUROON_VERSION
		);
	}

	/**
	 * Register the Neuroon Search block.
	 *
	 * Uses block.json as the source of truth for scripts and styles.
	 * No manual wp_register_script/wp_register_style needed since WP 5.8+
	 * automatically handles this from block.json editorScript/editorStyle.
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		$block_dir = NEUROON_PLUGIN_DIR . 'includes/widget/gutenberg';

		$tipo_de_bloque = register_block_type( $block_dir . '/block.json', array(
			'render_callback' => array( __CLASS__, 'render_block' ),
		) );

		if ( ! $tipo_de_bloque || ! function_exists( 'wp_set_script_translations' ) ) {
			return;
		}

		foreach ( (array) $tipo_de_bloque->editor_script_handles as $manejador ) {
			wp_set_script_translations( $manejador, 'neuroon-search', NEUROON_PLUGIN_DIR . 'languages' );
		}
	}

	public static function render_block( $attributes, $content, $block ) {
		$inner = Neuroon_Widget_Manager::render( self::render_atts( $attributes ) );
		if ( '' === $inner ) {
			return '';
		}

		$output = '<div ' . self::wrapper_attributes( $block ) . '>' . $inner . '</div>';

		return wp_kses( $output, Neuroon_Widget_Manager::get_allowed_html() );
	}

	private static function render_atts( $attributes ) {
		$primary_color    = isset( $attributes['primaryColor'] ) ? sanitize_hex_color( $attributes['primaryColor'] ) : '#0e7490';
		$results_per_page = isset( $attributes['resultsPerPage'] ) ? absint( $attributes['resultsPerPage'] ) : 20;

		$atts = array(
			'theme'            => self::allowed_value( $attributes, 'theme', 'auto', array( 'auto', 'light', 'dark' ) ),
			'locale'           => self::allowed_value( $attributes, 'locale', 'auto', array( 'auto', 'es', 'en' ) ),
			'layout'           => self::allowed_value( $attributes, 'layout', 'full', array( 'full', 'compact', 'minimal', 'icon' ) ),
			'placeholder'      => isset( $attributes['placeholder'] ) ? sanitize_text_field( $attributes['placeholder'] ) : '',
			'primary_color'    => $primary_color ?: '#0e7490',
			'show_filters'     => isset( $attributes['showFilters'] ) ? (bool) $attributes['showFilters'] : true,
			'show_voice'       => isset( $attributes['showVoice'] ) ? (bool) $attributes['showVoice'] : true,
			'show_image'       => isset( $attributes['showImage'] ) ? (bool) $attributes['showImage'] : true,
			'show_ai'          => isset( $attributes['showAi'] ) ? (bool) $attributes['showAi'] : true,
			'show_comparison'  => isset( $attributes['showComparison'] ) ? (bool) $attributes['showComparison'] : true,
			'show_prices'      => isset( $attributes['showPrices'] ) ? (bool) $attributes['showPrices'] : true,
			'show_brands'      => isset( $attributes['showBrands'] ) ? (bool) $attributes['showBrands'] : true,
			'show_suggestions' => isset( $attributes['showSuggestions'] ) ? (bool) $attributes['showSuggestions'] : true,
			'results_per_page' => max( 1, min( 50, $results_per_page ) ),
		);

		$launcher_style = self::allowed_value( $attributes, 'launcherStyle', '', array( 'inline', 'bubble' ) );
		if ( '' !== $launcher_style ) {
			$atts['launcher_style'] = $launcher_style;
		}

		return $atts;
	}

	private static function allowed_value( $attributes, $key, $default, $allowed ) {
		$value = isset( $attributes[ $key ] ) ? sanitize_text_field( $attributes[ $key ] ) : $default;

		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	private static function wrapper_attributes( $block ) {
		$align_class = '';
		if ( ! empty( $block->attributes['align'] ) ) {
			$align = sanitize_html_class( $block->attributes['align'] );
			if ( in_array( $align, array( 'left', 'center', 'right', 'wide', 'full' ), true ) ) {
				$align_class = 'align' . $align;
			}
		}

		return get_block_wrapper_attributes( array(
			'class' => trim( 'wp-block-neuroon-search ' . $align_class ),
		) );
	}
}
