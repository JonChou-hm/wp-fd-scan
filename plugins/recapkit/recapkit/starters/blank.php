<?php
/**
 * Starter: blank (one section with a text block).
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

return array(
	'name'        => __( 'Blank', 'recapkit' ),
	'description' => __( 'One section with a text block. Build the rest yourself.', 'recapkit' ),
	'cover'       => __( 'Report', 'recapkit' ),
	'sections'    => array(
		array(
			'title'  => __( 'Summary', 'recapkit' ),
			'blocks' => array(
				array(
					'type'  => 'text',
					'label' => __( 'Summary', 'recapkit' ),
				),
			),
		),
	),
);
