<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function edznet_geo_register_block() {
	if ( ! function_exists( 'register_block_type' ) ) {
		return;
	}

	wp_register_script(
		'edznet-geo-block-editor',
		plugin_dir_url( dirname( __FILE__ ) ) . 'blocks/editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-i18n', 'wp-block-editor' ),
		EDZNET_GEO_VERSION,
		true
	);

	register_block_type( 'edznet/geo', array(
		'render_callback' => 'edznet_geo_block_render',
		'editor_script'   => 'edznet-geo-block-editor',
		'attributes'      => array(
			'fields' => array(
				'type'    => 'string',
				'default' => 'flag,country,city,region,isp,timezone,currency',
			),
			'className' => array(
				'type'    => 'string',
				'default' => '',
			),
		),
	) );
}
add_action( 'init', 'edznet_geo_register_block' );

function edznet_geo_block_render( $attributes, $content ) {
	$fields = ! empty( $attributes['fields'] ) ? $attributes['fields'] : 'flag,country,city,region,isp,timezone,currency';
	$class  = ! empty( $attributes['className'] ) ? $attributes['className'] : '';
	return do_shortcode( '[edznet_geo fields="' . esc_attr( $fields ) . '" class="' . esc_attr( $class ) . '"]' );
}
