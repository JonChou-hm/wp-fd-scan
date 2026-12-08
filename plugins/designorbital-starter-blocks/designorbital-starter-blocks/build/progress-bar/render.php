<?php
/**
 * Front end of the Progress Bar block. The markup is built in
 * includes/progress-bar.php, so other layouts can join through its filters.
 *
 * @package DesignOrbitalStarterBlocks
 *
 * @var array $attributes Block attributes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo dosb_progress_bar_render( $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in dosb_progress_bar_render().
