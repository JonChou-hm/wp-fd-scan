<?php
/**
 * [gruver_calendar] shortcode.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar;

use GruVer\Calendar\Render\View;

/**
 * For page builders and text widgets:
 * [gruver_calendar view="list" count="10" feed="cubs" compact="yes"] or [gruver_calendar view="month"].
 */
final class Shortcode {

	public const TAG = 'gruver_calendar';

	/**
	 * Render the shortcode.
	 *
	 * @param array<string, string>|string $atts Attributes; WordPress passes an empty string without attributes.
	 */
	public static function render( array|string $atts ): string {
		$atts = shortcode_atts(
			array(
				'feed'    => '',
				'view'    => '',
				'count'   => '5',
				'compact' => 'no',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		return View::render(
			array(
				'feed'    => sanitize_key( $atts['feed'] ),
				'view'    => sanitize_key( $atts['view'] ),
				'count'   => absint( $atts['count'] ),
				'compact' => in_array( strtolower( (string) $atts['compact'] ), array( '1', 'yes', 'true', 'on' ), true ),
			)
		);
	}
}
