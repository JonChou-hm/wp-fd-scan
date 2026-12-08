<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @var array $attributes
 */
echo Quickout_Checkout_Renderer::render(
	array(
		'layout' => isset( $attributes['layout'] ) ? $attributes['layout'] : 'two-column',
	)
);
