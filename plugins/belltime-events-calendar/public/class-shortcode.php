<?php
/**
 * Shortcoden.
 *
 * `[belltime_events view="month" limit="20" days="365" category="concerts"]`
 *
 * Den er en tynd skal om `Belltime_Renderer` - blokken bruger PRAECIS den
 * samme, saa de to visninger ikke kan naa at opfoere sig forskelligt.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shortcoden.
 */
final class Belltime_Shortcode {

	/** Navnet. Praefikset som alt andet - navnerummet deles med 60.000 plugins. */
	const TAG = 'belltime_events';

	/**
	 * Registrér. Ingen forespoergsel, intet arbejde.
	 *
	 * @return void
	 */
	public static function hooks(): void {
		add_shortcode( self::TAG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Tegn.
	 *
	 * @param array|string $atts Attributter fra shortcoden.
	 * @return string
	 */
	public static function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'view'     => '',
				'limit'    => '',
				'days'     => '',
				'category' => '',
				'month'    => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		$clean = array();
		if ( '' !== $atts['view'] ) {
			$clean['view'] = sanitize_key( (string) $atts['view'] );
		}
		if ( '' !== $atts['limit'] ) {
			$clean['limit'] = max( 1, min( BELLTIME_QUERY_LIMIT, (int) $atts['limit'] ) );
		}
		if ( '' !== $atts['days'] ) {
			$clean['days'] = max( 1, min( Belltime_Query::MAX_SPAN_DAYS, (int) $atts['days'] ) );
		}
		if ( '' !== $atts['category'] ) {
			$clean['category'] = sanitize_title( (string) $atts['category'] );
		}
		if ( '' !== $atts['month'] ) {
			$clean['month'] = sanitize_text_field( (string) $atts['month'] );
		}

		return Belltime_Renderer::render( $clean );
	}
}
