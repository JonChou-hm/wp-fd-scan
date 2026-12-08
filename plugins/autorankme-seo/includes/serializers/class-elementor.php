<?php
/**
 * Elementor serializer.
 *
 * Elementor stores its content as a JSON structure in post meta
 * `_elementor_data`, NOT in post_content. We build a minimal Elementor
 * template (single section → single column → text editor widgets per
 * h2/p/ul/ol) and write it as JSON.
 *
 * post_content keeps the raw HTML as a fallback for non-Elementor renders.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Serializer_Elementor {

	/**
	 * Returns the post_content (raw HTML), and as a side-effect persists
	 * the Elementor JSON via update_post_meta on the publisher's post_id
	 * after wp_insert_post returns. We can't update meta here because we
	 * don't have a post_id yet — see publisher::apply_builder_meta which
	 * also handles _elementor_data writes for us.
	 */
	public static function serialize( string $html ): string {
		// Stash the parsed widgets in a static so the publisher can pick
		// them up after wp_insert_post and write _elementor_data
		self::$pending_widgets = self::parse_to_widgets( $html );
		return trim( $html );
	}

	public static $pending_widgets = array();

	/**
	 * Pop the pending widget tree (called after the post is inserted).
	 */
	public static function pop_pending_data(): array {
		$data = array();
		if ( ! empty( self::$pending_widgets ) ) {
			$data = self::build_template( self::$pending_widgets );
			self::$pending_widgets = array();
		}
		return $data;
	}

	private static function parse_to_widgets( string $html ): array {
		$widgets = array();
		$pattern = '#<(h[2-6]|p|ul|ol|blockquote)\b[^>]*>(.*?)</\1>#is';
		if ( preg_match_all( $pattern, $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$tag   = strtolower( $m[1] );
				$inner = $m[2];
				$widgets[] = array(
					'tag'  => $tag,
					'html' => $m[0],
				);
			}
		}
		return $widgets;
	}

	/**
	 * Build a minimal Elementor template:
	 * Section → Column (100%) → text-editor widget per parsed chunk.
	 */
	private static function build_template( array $widgets ): array {
		$elements = array();
		foreach ( $widgets as $w ) {
			$elements[] = array(
				'id'         => substr( md5( $w['html'] . microtime() ), 0, 7 ),
				'elType'     => 'widget',
				'widgetType' => 'text-editor',
				'settings'   => array(
					'editor' => $w['html'],
				),
			);
		}

		return array(
			array(
				'id'       => substr( md5( 'section' . microtime() ), 0, 7 ),
				'elType'   => 'section',
				'settings' => array(),
				'elements' => array(
					array(
						'id'       => substr( md5( 'col' . microtime() ), 0, 7 ),
						'elType'   => 'column',
						'settings' => array( '_column_size' => 100 ),
						'elements' => $elements,
					),
				),
			),
		);
	}
}
