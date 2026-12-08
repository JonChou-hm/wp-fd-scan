<?php
/**
 * Text kept in custom fields (ACF and others), so checks that count a page's words see it.
 *
 * The editor analysis reads the same fields in the browser (assets/js/editor.js); this is the
 * server side, used by the site audit.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Custom-field text.
 */
class AriSEO_Fields {

	/**
	 * ACF field types whose value is text a visitor reads.
	 */
	const TEXT_TYPES = array( 'text', 'textarea', 'wysiwyg' );

	/**
	 * Containers whose rows hold more fields.
	 */
	const CONTAINERS = array( 'repeater', 'group', 'flexible_content' );

	/**
	 * Post content plus custom-field text, as HTML.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function content( WP_Post $post ) {
		$html  = (string) $post->post_content;
		$extra = self::acf( $post->ID );
		if ( '' !== $extra ) {
			$html .= "\n" . $extra;
		}
		/**
		 * Filter the HTML AriSEO counts as a page's content (site audit word count).
		 * Add text that your theme or page builder keeps outside the post content.
		 *
		 * @param string  $html Post content plus ACF text fields.
		 * @param WP_Post $post Post.
		 */
		return (string) apply_filters( 'ariseo_content_html', $html, $post );
	}

	/**
	 * Words in some HTML. Block-level closing tags and line breaks count as spaces, so
	 * <li>one</li><li>two</li> is two words, not "onetwo".
	 *
	 * @param string $html HTML.
	 * @return int
	 */
	public static function word_count( $html ) {
		$html = preg_replace( '#</(p|li|h[1-6]|div|td|th|dt|dd|blockquote|figcaption|pre|section|article|header|footer|tr)>|<br\s*/?>#i', '$0 ', (string) $html );
		$text = trim( wp_strip_all_tags( strip_shortcodes( $html ), true ) );
		return '' === $text ? 0 : count( preg_split( '/\s+/u', $text ) );
	}

	/**
	 * Text of a post's ACF fields, repeaters, groups and flexible content included.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function acf( $post_id ) {
		if ( ! function_exists( 'get_field_objects' ) ) {
			return '';
		}
		$objects = get_field_objects( $post_id, false );
		if ( ! is_array( $objects ) ) {
			return '';
		}
		$out = array();
		foreach ( $objects as $field ) {
			if ( is_array( $field ) ) {
				self::walk( $field, isset( $field['value'] ) ? $field['value'] : null, $out );
			}
		}
		return implode( "\n", $out );
	}

	/**
	 * Collect text from one field and anything inside it.
	 *
	 * @param array    $field Field definition (type, sub_fields or layouts).
	 * @param mixed    $value Raw value.
	 * @param string[] $out   Collected HTML.
	 */
	private static function walk( array $field, $value, array &$out ) {
		$type = isset( $field['type'] ) ? (string) $field['type'] : '';
		if ( in_array( $type, self::TEXT_TYPES, true ) ) {
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$out[] = 'wysiwyg' === $type ? $value : '<p>' . esc_html( $value ) . '</p>';
			}
			return;
		}
		if ( ! in_array( $type, self::CONTAINERS, true ) || ! is_array( $value ) ) {
			return;
		}
		if ( 'group' === $type ) {
			self::walk_row( isset( $field['sub_fields'] ) ? (array) $field['sub_fields'] : array(), $value, $out );
			return;
		}
		foreach ( $value as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$subs = isset( $field['sub_fields'] ) ? (array) $field['sub_fields'] : array();
			if ( 'flexible_content' === $type ) {
				$subs   = array();
				$layout = isset( $row['acf_fc_layout'] ) ? (string) $row['acf_fc_layout'] : '';
				foreach ( isset( $field['layouts'] ) ? (array) $field['layouts'] : array() as $def ) {
					if ( is_array( $def ) && isset( $def['name'] ) && $def['name'] === $layout ) {
						$subs = isset( $def['sub_fields'] ) ? (array) $def['sub_fields'] : array();
					}
				}
			}
			self::walk_row( $subs, $row, $out );
		}
	}

	/**
	 * One row of sub fields. Raw rows are keyed by field key; formatted ones by name.
	 *
	 * @param array    $subs Sub field definitions.
	 * @param array    $row  Row values.
	 * @param string[] $out  Collected HTML.
	 */
	private static function walk_row( array $subs, array $row, array &$out ) {
		foreach ( $subs as $sub ) {
			if ( ! is_array( $sub ) ) {
				continue;
			}
			$value = null;
			foreach ( array( 'key', 'name' ) as $id ) {
				if ( isset( $sub[ $id ] ) && array_key_exists( $sub[ $id ], $row ) ) {
					$value = $row[ $sub[ $id ] ];
					break;
				}
			}
			self::walk( $sub, $value, $out );
		}
	}
}
