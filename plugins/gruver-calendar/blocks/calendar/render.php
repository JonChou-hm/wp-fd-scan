<?php
/**
 * Server-side rendering of the block.
 *
 * @package GruVer\Calendar
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$gruver_calendar_output = GruVer\Calendar\Render\View::render(
	array(
		'feed'    => sanitize_key( (string) ( $attributes['feed'] ?? '' ) ),
		'view'    => sanitize_key( (string) ( $attributes['view'] ?? '' ) ),
		'count'   => absint( $attributes['count'] ?? 5 ),
		'compact' => ! empty( $attributes['compact'] ),
	)
);

if ( '' !== $gruver_calendar_output ) {
	printf(
		'<div %s>%s</div>',
		get_block_wrapper_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by WordPress.
		$gruver_calendar_output // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while rendering.
	);
}
