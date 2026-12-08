<?php
defined( 'ABSPATH' ) || exit;

function pum_register_monitor_blocks() {
	wp_register_script( 'pum-blocks', plugins_url( 'monitor-blocks.js', __FILE__ ),
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render' ),
		filemtime( __DIR__ . '/monitor-blocks.js' ), true );
	wp_register_style( 'pum-block-style', plugins_url( 'pum.css', __FILE__ ), array(), filemtime( __DIR__ . '/pum.css' ) );
	$labels = array(
		'table' => __( 'Monitor status table', 'powies-uptime-robot' ),
		'cloud' => __( 'Monitor status cloud', 'powies-uptime-robot' ),
		'provider' => __( 'Provider', 'powies-uptime-robot' ),
		'defaultSource' => __( 'Use plugin settings', 'powies-uptime-robot' ),
		'monitor' => __( 'Monitor Name', 'powies-uptime-robot' ),
	);
	wp_localize_script( 'pum-blocks', 'pumBlockLabels', $labels );
	foreach ( array( 'table', 'cloud' ) as $layout ) {
		register_block_type( 'powies-uptime-robot/' . $layout, array(
			'api_version' => 2,
			'title' => $labels[ $layout ],
			'category' => 'widgets',
			'attributes' => array( 'source' => array( 'type' => 'string' ), 'monitor' => array( 'type' => 'string' ) ),
			'editor_script' => 'pum-blocks',
			'editor_style' => 'pum-block-style',
			'render_callback' => 'pum_render_monitor_block',
		) );
	}
}
add_action( 'init', 'pum_register_monitor_blocks' );

function pum_render_monitor_block( $attributes, $content, $block ) {
	$options = array();
	if ( isset( $attributes['source'] ) && in_array( $attributes['source'], array( 'uptimerobot', 'kuma' ), true ) ) {
		$options['source'] = $attributes['source'];
	}
	if ( isset( $attributes['monitor'] ) && '' !== $attributes['monitor'] ) {
		$options['monitor'] = $attributes['monitor'];
	}
	$html = pum_monitor_output( $options, 'powies-uptime-robot/cloud' === $block->name );
	return $html === '' ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
}
