<?php
/**
 * Widget Shortcode Handler
 *
 * Registers and handles the [neuroon_search] shortcode.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Widget_Shortcode {

	public static function init() {
		add_shortcode( 'neuroon_search', array( __CLASS__, 'render' ) );
		add_shortcode( 'neuroon_widget', array( __CLASS__, 'render' ) );
	}

	/**
	 * Valid enum values for sanitization
	 */
	private static $valid_themes  = array( 'auto', 'light', 'dark' );
	private static $valid_layouts = array( 'full', 'compact', 'minimal', 'icon' );

	public static function render( $atts = array(), $content = null, $tag = '' ) {
		$defaults = array(
			'theme'            => '',
			'locale'           => '',
			'layout'           => '',
			'placeholder'      => '',
			'primary_color'    => '',
			'results_per_page' => '',
			'show_filters'     => '',
			'show_voice'       => '',
			'show_image'       => '',
			'show_ai'          => '',
			'show_comparison'  => '',
			'show_prices'      => '',
			'show_brands'      => '',
			'show_suggestions' => '',
			'class'            => '',
			'id'               => '',
		);

		$atts = shortcode_atts( $defaults, $atts, $tag );

		// Validate enum values - reset to empty if invalid (will use defaults in Widget_Manager)
		if ( '' !== $atts['theme'] && ! in_array( $atts['theme'], self::$valid_themes, true ) ) {
			$atts['theme'] = '';
		}
		if ( '' !== $atts['locale'] && ! in_array( $atts['locale'], Neuroon_Widget_Config::VALID_LOCALES, true ) ) {
			$atts['locale'] = '';
		}
		if ( '' !== $atts['layout'] && ! in_array( $atts['layout'], self::$valid_layouts, true ) ) {
			$atts['layout'] = '';
		}

		$filtered_atts = array_filter( $atts, function( $value ) {
			return '' !== $value;
		});

		// wp_kses wrap is required by the Plugin Directory reviewer: shortcode
		// callbacks must escape the return value at the callback level even
		// when the underlying renderer already escapes internally.
		return Neuroon_Widget_Manager::render_safe( $filtered_atts );
	}

	public static function get_documentation() {
		return array(
			'shortcode'   => '[neuroon_search]',
			'description' => __( 'Displays the Neuroon semantic search widget.', 'neuroon-search' ),
			'parameters'  => array(
				array(
					'name'        => 'theme',
					'type'        => 'string',
					'default'     => 'auto',
					'description' => __( 'Widget theme: auto, light, dark', 'neuroon-search' ),
				),
				array(
					'name'        => 'locale',
					'type'        => 'string',
					'default'     => 'auto',
					'description' => __( 'Language: auto, es, en', 'neuroon-search' ),
				),
				array(
					'name'        => 'layout',
					'type'        => 'string',
					'default'     => 'full',
					'description' => __( 'Layout: full, compact, minimal, icon', 'neuroon-search' ),
				),
				array(
					'name'        => 'placeholder',
					'type'        => 'string',
					'default'     => '',
					'description' => __( 'Custom placeholder text', 'neuroon-search' ),
				),
				array(
					'name'        => 'primary_color',
					'type'        => 'string',
					'default'     => '#0e7490',
					'description' => __( 'Primary brand color (hex)', 'neuroon-search' ),
				),
				array(
					'name'        => 'results_per_page',
					'type'        => 'integer',
					'default'     => 20,
					'description' => __( 'Number of results per page (1-50)', 'neuroon-search' ),
				),
				array(
					'name'        => 'show_filters',
					'type'        => 'boolean',
					'default'     => true,
					'description' => __( 'Show filter sidebar', 'neuroon-search' ),
				),
				array(
					'name'        => 'show_voice',
					'type'        => 'boolean',
					'default'     => true,
					'description' => __( 'Enable voice search', 'neuroon-search' ),
				),
				array(
					'name'        => 'show_image',
					'type'        => 'boolean',
					'default'     => true,
					'description' => __( 'Enable image search', 'neuroon-search' ),
				),
				array(
					'name'        => 'show_ai',
					'type'        => 'boolean',
					'default'     => true,
					'description' => __( 'Show AI assistant responses', 'neuroon-search' ),
				),
				array(
					'name'        => 'show_comparison',
					'type'        => 'boolean',
					'default'     => true,
					'description' => __( 'Enable product comparison', 'neuroon-search' ),
				),
				array(
					'name'        => 'show_suggestions',
					'type'        => 'boolean',
					'default'     => true,
					'description' => __( 'Show search suggestions autocomplete', 'neuroon-search' ),
				),
			),
			'examples'    => array(
				'[neuroon_search]',
				'[neuroon_search theme="dark" locale="en"]',
				'[neuroon_search layout="compact" show_filters="false"]',
				'[neuroon_search layout="icon" show_suggestions="true"]',
				'[neuroon_search primary_color="#10b981" placeholder="Search our store..."]',
			),
		);
	}
}
