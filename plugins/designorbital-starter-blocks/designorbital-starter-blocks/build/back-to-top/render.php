<?php
/**
 * Front end of the Back to Top block. The markup is built in
 * includes/back-to-top.php, so other code can join through its filters.
 *
 * @package DesignOrbitalStarterBlocks
 *
 * @var array $attributes Block attributes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo dosb_back_to_top_render( $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in dosb_back_to_top_render().
