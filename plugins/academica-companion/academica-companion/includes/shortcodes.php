<?php
/**
 * Shortcodes for the blocks, for page builders, classic widgets and the
 * classic editor. Each one renders its block, so the output and styles are
 * the same as the block's.
 *
 * [academica_events count="3" layout="list" category="" excerpt="no" view_all="yes"]
 * [academica_calendar category="" heading="2"]
 * [academica_people department="" columns="3" search="yes" filter="yes"]
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The shortcodes: the block each one renders, and its attributes as
 * shortcode name => array( block attribute, type ).
 *
 * @return array[]
 */
function academica_school_kit_shortcodes() {
	return array(
		'academica_events'   => array(
			'block' => 'academica/upcoming-events',
			'atts'  => array(
				'count'    => array( 'count', 'int' ),
				'layout'   => array( 'layout', 'string' ),
				'category' => array( 'category', 'string' ),
				'excerpt'  => array( 'showExcerpt', 'bool' ),
				'view_all' => array( 'showViewAll', 'bool' ),
			),
		),
		'academica_calendar' => array(
			'block' => 'academica/events-calendar',
			'atts'  => array(
				'category' => array( 'category', 'string' ),
				'heading'  => array( 'headingLevel', 'int' ),
			),
		),
		'academica_people'   => array(
			'block' => 'academica/people-directory',
			'atts'  => array(
				'department' => array( 'department', 'string' ),
				'columns'    => array( 'columns', 'int' ),
				'search'     => array( 'showSearch', 'bool' ),
				'filter'     => array( 'showFilter', 'bool' ),
			),
		),
	);
}

/**
 * Register the shortcodes.
 */
function academica_school_kit_register_shortcodes() {
	foreach ( array_keys( academica_school_kit_shortcodes() ) as $tag ) {
		add_shortcode( $tag, 'academica_school_kit_render_shortcode' );
	}
}
add_action( 'init', 'academica_school_kit_register_shortcodes' );

/**
 * Render a shortcode as its block.
 *
 * @param array|string $atts    Attributes as typed.
 * @param string|null  $content Enclosed content (not used).
 * @param string       $tag     Shortcode tag.
 * @return string
 */
function academica_school_kit_render_shortcode( $atts, $content = null, $tag = '' ) {
	$shortcodes = academica_school_kit_shortcodes();
	if ( ! isset( $shortcodes[ $tag ] ) || ! WP_Block_Type_Registry::get_instance()->is_registered( $shortcodes[ $tag ]['block'] ) ) {
		return '';
	}

	$atts  = array_change_key_case( (array) $atts, CASE_LOWER );
	$attrs = array();
	foreach ( $shortcodes[ $tag ]['atts'] as $name => $map ) {
		if ( ! isset( $atts[ $name ] ) ) {
			continue;
		}
		$value = trim( (string) $atts[ $name ] );
		if ( 'int' === $map[1] ) {
			$attrs[ $map[0] ] = (int) $value;
		} elseif ( 'bool' === $map[1] ) {
			$attrs[ $map[0] ] = ! in_array( strtolower( $value ), array( '', '0', 'no', 'false', 'off' ), true );
		} else {
			$attrs[ $map[0] ] = sanitize_text_field( $value );
		}
	}
	if ( isset( $atts['align'] ) && in_array( $atts['align'], array( 'wide', 'full' ), true ) ) {
		$attrs['align'] = $atts['align'];
	}
	if ( ! empty( $atts['class'] ) ) {
		$attrs['className'] = implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', trim( $atts['class'] ) ) ) );
	}

	return render_block(
		array(
			'blockName'    => $shortcodes[ $tag ]['block'],
			'attrs'        => $attrs,
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		)
	);
}
