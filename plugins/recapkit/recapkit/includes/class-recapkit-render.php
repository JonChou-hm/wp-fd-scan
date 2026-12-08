<?php
/**
 * What a report prints: its cover details, branding and the sections with the blocks that hold something.
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Report data for the template.
 */
final class RecapKit_Render {

	/**
	 * Everything templates/report.php needs for one report.
	 *
	 * @param int $post_id Report ID.
	 * @return array
	 */
	public static function data( $post_id ) {
		$def     = RecapKit_Reports::definition( $post_id );
		$values  = RecapKit_Reports::values( $post_id );
		$details = RecapKit_Reports::details( $post_id );
		return self::assemble( (int) $post_id, get_the_title( $post_id ), $def, $values, $details, RecapKit_Review::is_draft( $post_id ) );
	}

	/**
	 * Report data from its parts; also used for a template preview with sample values.
	 *
	 * @param int    $post_id Report ID (0 for a preview).
	 * @param string $title   Report title.
	 * @param array  $def     Definition: name, cover, sections.
	 * @param array  $values  Values by block id.
	 * @param array  $details Cover details.
	 * @param bool   $draft   Print the watermark?
	 * @return array
	 */
	public static function assemble( $post_id, $title, array $def, array $values, array $details, $draft ) {
		$sections = array();
		$images   = array();
		foreach ( (array) ( $def['sections'] ?? array() ) as $section ) {
			$blocks = array();
			foreach ( (array) $section['blocks'] as $block ) {
				$value = $values[ $block['id'] ] ?? null;
				if ( RecapKit_Blocks::is_empty( $block, $value ) ) {
					continue;
				}
				if ( 'images' === $block['type'] ) {
					foreach ( (array) $value as $image ) {
						$images[] = (int) $image['id'];
					}
				}
				$blocks[] = array(
					'block' => $block,
					'value' => $value,
				);
			}
			if ( $blocks || '' !== trim( (string) ( $section['intro'] ?? '' ) ) ) {
				$sections[] = array(
					'id'     => $section['id'],
					'title'  => $section['title'],
					'intro'  => (string) ( $section['intro'] ?? '' ),
					'blocks' => $blocks,
				);
			}
		}

		$settings = RecapKit_Settings::get();
		$host     = $details['website'] ? (string) wp_parse_url( $details['website'], PHP_URL_HOST ) : '';
		$name     = (string) ( $def['name'] ?? '' );
		$cover    = (string) ( $def['cover'] ?? '' );

		return array(
			'post_id'  => $post_id,
			'title'    => (string) $title,
			'cover'    => '' !== $cover ? $cover : ( '' !== $name ? $name : __( 'Report', 'recapkit' ) ),
			'template' => $name,
			'details'  => array(
				'client'   => $details['client'],
				'website'  => $details['website'],
				'host'     => preg_replace( '/^www\./', '', $host ),
				'date'     => $details['date'] ? date_i18n( get_option( 'date_format' ), strtotime( $details['date'] ) ) : '',
				'date_raw' => $details['date'],
				'period'   => $details['period'],
				'prepared' => '' !== $details['prepared'] ? $details['prepared'] : (string) $settings['company'],
			),
			'brand'    => array(
				'company' => (string) $settings['company'],
				'logo'    => (int) $settings['logo'],
				'accent'  => (string) $settings['accent'],
				'cover'   => (string) $settings['cover'],
				'footer'  => RecapKit_Settings::footer(),
			),
			'sections' => $sections,
			'images'   => array_values( array_unique( $images ) ),
			'draft'    => (bool) $draft,
			'mark'     => (string) $settings['watermark'],
		);
	}

	/**
	 * A colour mixed with white: $amount 0 is the colour, 1 is white.
	 *
	 * @param string $hex    #rrggbb.
	 * @param float  $amount 0–1.
	 * @return string
	 */
	public static function tint( $hex, $amount ) {
		$rgb = self::rgb( $hex );
		return sprintf(
			'#%02x%02x%02x',
			...array_map(
				static function ( $c ) use ( $amount ) {
					return (int) round( $c + ( 255 - $c ) * $amount );
				},
				$rgb
			)
		);
	}

	/** A colour mixed with black: $amount 0 is the colour, 1 is black. */
	public static function shade( $hex, $amount ) {
		$rgb = self::rgb( $hex );
		return sprintf(
			'#%02x%02x%02x',
			...array_map(
				static function ( $c ) use ( $amount ) {
					return (int) round( $c * ( 1 - $amount ) );
				},
				$rgb
			)
		);
	}

	/** Black or white, whichever reads better on the colour. */
	public static function on( $hex ) {
		[ $r, $g, $b ] = self::rgb( $hex );
		$lum           = static function ( $c ) {
			$c /= 255;
			return $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
		};
		$l             = 0.2126 * $lum( $r ) + 0.7152 * $lum( $g ) + 0.0722 * $lum( $b );
		return $l > 0.36 ? '#111827' : '#ffffff';
	}

	/** [ r, g, b ] of a hex colour. */
	public static function rgb( $hex ) {
		$hex = sanitize_hex_color( $hex );
		$hex = ltrim( $hex ? $hex : '#2f5bea', '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		return array_map( 'hexdec', str_split( $hex, 2 ) );
	}
}
