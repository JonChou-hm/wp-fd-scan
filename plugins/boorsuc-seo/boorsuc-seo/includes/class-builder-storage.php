<?php
/**
 * Shared save helpers for builder-backed post storage.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Builder_Storage {

	/**
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	public static function save_post_content( \WP_Post $post, string $content, string $builder ): array {
		$updated = wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_content' => $content,
			),
			true
		);

		if ( is_wp_error( $updated ) ) {
			return array(
				'ok'    => false,
				'error' => $updated->get_error_message(),
			);
		}

		return array(
			'ok'      => true,
			'builder' => $builder,
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $data
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	public static function save_elementor_data( int $post_id, array $data ): array {
		self::prepare_elementor_document_for_save( $data );

		$json = wp_json_encode( $data );
		if ( ! is_string( $json ) ) {
			return array(
				'ok'    => false,
				'error' => __( 'Could not encode Elementor layout.', 'boorsuc-seo' ),
			);
		}

		update_post_meta( $post_id, '_elementor_data', wp_slash( $json ) );
		self::clear_elementor_post_caches( $post_id );

		return array(
			'ok'      => true,
			'builder' => Page_Builder::ELEMENTOR,
		);
	}

	/**
	 * Normalize columns and repair hybrid flexbox + legacy layouts before save/render.
	 *
	 * @param array<int, array<string, mixed>> $data
	 */
	public static function prepare_elementor_document_for_save( array &$data ): void {
		self::normalize_elementor_document( $data );
		self::repair_flexbox_hybrid_document( $data );
	}

	/**
	 * @param mixed $data
	 * @return mixed
	 */
	public static function filter_builder_content_data( $data, $post_id ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		self::normalize_elementor_document( $data );

		return $data;
	}

	public static function clear_elementor_post_caches( int $post_id ): void {
		delete_post_meta( $post_id, '_elementor_element_cache' );
		delete_post_meta( $post_id, '_elementor_css' );

		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return;
		}

		$plugin = \Elementor\Plugin::$instance;

		if ( isset( $plugin->files_manager ) && is_object( $plugin->files_manager ) && method_exists( $plugin->files_manager, 'clear_cache' ) ) {
			$plugin->files_manager->clear_cache();
		}

		if ( isset( $plugin->documents ) && is_object( $plugin->documents ) && method_exists( $plugin->documents, 'get' ) ) {
			$document = $plugin->documents->get( $post_id, false );
			if ( is_object( $document ) && method_exists( $document, 'delete_meta' ) ) {
				$document->delete_meta( '_elementor_element_cache' );
			}
		}
	}

	/**
	 * @return array<int, array<string, mixed>>|null
	 */
	public static function load_elementor_data( int $post_id ): ?array {
		if ( ! Page_Builder::uses_elementor( $post_id ) ) {
			return null;
		}

		$data = get_post_meta( $post_id, '_elementor_data', true );
		if ( is_string( $data ) ) {
			$decoded = json_decode( $data, true );
			return is_array( $decoded ) ? $decoded : array();
		}

		return is_array( $data ) ? $data : array();
	}

	/**
	 * @param array<int, array<string, mixed>> $data
	 */
	public static function normalize_elementor_document( array &$data ): void {
		self::normalize_elementor_elements( $data );
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 */
	private static function normalize_elementor_elements( array &$elements ): void {
		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			$el_type = (string) ( $element['elType'] ?? '' );

			if ( 'column' === $el_type ) {
				self::elementor_ensure_column_settings( $element );
			}

			if ( in_array( $el_type, array( 'section', 'column', 'container', 'widget' ), true ) ) {
				if ( ! isset( $element['isInner'] ) ) {
					$element['isInner'] = false;
				}
			}

			if ( 'widget' === $el_type ) {
				if ( ! is_array( $element['elements'] ?? null ) ) {
					$element['elements'] = array();
				}
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				self::normalize_elementor_elements( $element['elements'] );
			}
		}

		unset( $element );
	}

	/**
	 * @param array<string, mixed> $column
	 */
	public static function elementor_ensure_column_settings( array &$column ): void {
		if ( ! is_array( $column['settings'] ?? null ) ) {
			$column['settings'] = array();
		}

		if ( ! isset( $column['settings']['_column_size'] ) ) {
			$column['settings']['_column_size'] = 100;
		}

		if ( ! array_key_exists( '_inline_size', $column['settings'] ) ) {
			$column['settings']['_inline_size'] = null;
		}

		if ( ! isset( $column['isInner'] ) ) {
			$column['isInner'] = false;
		}
	}

	/**
	 * @return array<string, int|null>
	 */
	public static function elementor_default_column_settings(): array {
		return array(
			'_column_size' => 100,
			'_inline_size' => null,
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $data
	 * @return array<string, int|null>
	 */
	public static function elementor_column_settings_from_document( array $data ): array {
		$found = self::elementor_find_first_column_settings( $data );
		if ( is_array( $found ) && isset( $found['_column_size'] ) ) {
			return $found;
		}

		return self::elementor_default_column_settings();
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 * @return array<string, mixed>|null
	 */
	private static function elementor_find_first_column_settings( array $elements ): ?array {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( 'column' === ( $element['elType'] ?? '' ) && is_array( $element['settings'] ?? null ) ) {
				return $element['settings'];
			}

			$children = $element['elements'] ?? null;
			if ( is_array( $children ) && ! empty( $children ) ) {
				$nested = self::elementor_find_first_column_settings( $children );
				if ( is_array( $nested ) ) {
					return $nested;
				}
			}
		}

		return null;
	}

	public static function elementor_random_id(): string {
		return substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 7 );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function elementor_create_column( ?array $settings = null ): array {
		$settings = is_array( $settings ) ? $settings : self::elementor_default_column_settings();

		return array(
			'id'       => self::elementor_random_id(),
			'elType'   => 'column',
			'isInner'  => false,
			'settings' => $settings,
			'elements' => array(),
		);
	}

	/**
	 * @param array<int, array<string, mixed>>|null $data Existing document for column settings clone.
	 * @return array<string, mixed>
	 */
	public static function elementor_create_section( ?array $data = null ): array {
		$settings = is_array( $data ) ? self::elementor_column_settings_from_document( $data ) : self::elementor_default_column_settings();

		return array(
			'id'       => self::elementor_random_id(),
			'elType'   => 'section',
			'isInner'  => false,
			'settings' => array(),
			'elements' => array(
				self::elementor_create_column( $settings ),
			),
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $widgets
	 * @return array<string, mixed>
	 */
	public static function elementor_create_container( array $widgets ): array {
		return array(
			'id'       => self::elementor_random_id(),
			'elType'   => 'container',
			'isInner'  => false,
			'settings' => array(),
			'elements' => $widgets,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function elementor_empty_section( ?array $document = null ): array {
		return self::elementor_create_section( $document );
	}

	/**
	 * @return array<string, mixed>
	 */
	/**
	 * @param array<int, array<string, mixed>> $data
	 */
	public static function document_uses_flexbox( array $data ): bool {
		return self::tree_contains_el_type( $data, 'e-flexbox' );
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 */
	private static function tree_contains_el_type( array $elements, string $type ): bool {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( $type === (string) ( $element['elType'] ?? '' ) ) {
				return true;
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				if ( self::tree_contains_el_type( $element['elements'], $type ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @param array<int, array<string, mixed>>|null $document
	 */
	public static function elementor_content_widget( string $html, ?array $document = null ): array {
		if ( is_array( $document ) && self::document_uses_flexbox( $document ) ) {
			return self::elementor_atomic_paragraph_widget( $html );
		}

		return self::elementor_text_editor_widget( $html );
	}

	/**
	 * @param array<int, array<string, mixed>>|null $document
	 */
	public static function elementor_heading_widget_for_document( string $title, string $header_size, ?array $document = null ): array {
		if ( is_array( $document ) && self::document_uses_flexbox( $document ) ) {
			return self::elementor_atomic_heading_widget( $title, $header_size );
		}

		return self::elementor_heading_widget( $title, $header_size );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function elementor_atomic_paragraph_widget( string $html ): array {
		return self::elementor_atomic_widget_shell(
			'e-paragraph',
			array(
				'paragraph' => array(
					'$$type' => 'html-v3',
					'value'  => array(
						'content'  => array(
							'$$type' => 'string',
							'value'  => $html,
						),
						'children' => array(),
					),
				),
				'link'      => array(
					'$$type' => 'link',
					'value'  => array(
						'isTargetBlank' => null,
					),
				),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function elementor_atomic_heading_widget( string $title, string $header_size ): array {
		$tag = in_array( $header_size, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $header_size : 'h2';

		return self::elementor_atomic_widget_shell(
			'e-heading',
			array(
				'tag'   => array(
					'$$type' => 'string',
					'value'  => $tag,
				),
				'title' => array(
					'$$type' => 'html-v3',
					'value'  => array(
						'content'  => array(
							'$$type' => 'string',
							'value'  => $title,
						),
						'children' => array(),
					),
				),
				'link'  => array(
					'$$type' => 'link',
					'value'  => array(
						'isTargetBlank' => null,
					),
				),
			)
		);
	}

	/**
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	private static function elementor_atomic_widget_shell( string $widget_type, array $settings ): array {
		return array(
			'id'              => self::elementor_random_id(),
			'elType'          => 'widget',
			'widgetType'      => $widget_type,
			'isInner'         => false,
			'settings'        => $settings,
			'elements'        => array(),
			'styles'          => array(),
			'interactions'    => array(),
			'editor_settings' => array(),
			'version'         => '0.0',
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function elementor_text_editor_widget( string $html ): array {
		return array(
			'id'         => self::elementor_random_id(),
			'elType'     => 'widget',
			'widgetType' => 'text-editor',
			'isInner'    => false,
			'settings'   => array(
				'editor' => $html,
			),
			'elements'   => array(),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function elementor_heading_widget( string $title, string $header_size ): array {
		return array(
			'id'         => self::elementor_random_id(),
			'elType'     => 'widget',
			'widgetType' => 'heading',
			'isInner'    => false,
			'settings'   => array(
				'title'       => $title,
				'header_size' => $header_size,
			),
			'elements'   => array(),
		);
	}

	/**
	 * @param array<string, mixed> $section
	 * @param array<string, mixed> $widget
	 */
	public static function elementor_append_widget_to_section( array &$section, array $widget ): void {
		if ( empty( $section['elements'] ) || ! is_array( $section['elements'] ) ) {
			$section['elements'] = array( self::elementor_create_column() );
		}

		$column_idx = count( $section['elements'] ) - 1;
		$column     = &$section['elements'][ $column_idx ];

		if ( ! is_array( $column ) || 'column' !== ( $column['elType'] ?? '' ) ) {
			$section['elements'][] = self::elementor_create_column();
			$column_idx            = count( $section['elements'] ) - 1;
			$column                = &$section['elements'][ $column_idx ];
		}

		self::elementor_ensure_column_settings( $column );

		if ( ! is_array( $column['elements'] ?? null ) ) {
			$column['elements'] = array();
		}

		$column['elements'][] = $widget;
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 */
	public static function elementor_prepend_widget( array &$elements, array $widget ): bool {
		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( 'column' === ( $element['elType'] ?? '' ) ) {
				self::elementor_ensure_column_settings( $element );
				if ( ! isset( $element['elements'] ) || ! is_array( $element['elements'] ) ) {
					$element['elements'] = array();
				}
				array_unshift( $element['elements'], $widget );
				return true;
			}

			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				if ( self::elementor_prepend_widget( $element['elements'], $widget ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @param array<int, array<string, mixed>> $data
	 */
	public static function document_uses_containers( array $data ): bool {
		foreach ( $data as $element ) {
			if ( is_array( $element ) && 'container' === ( $element['elType'] ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<int, array<string, mixed>>  $data
	 * @param array<int, array<string, mixed>>  $widgets
	 */
	public static function elementor_append_widgets_to_document( array &$data, array $widgets ): void {
		if ( self::document_uses_flexbox( $data ) ) {
			self::elementor_append_widgets_to_flexbox( $data, $widgets );
			return;
		}

		if ( self::document_uses_containers( $data ) ) {
			self::elementor_append_widgets_to_containers( $data, $widgets );
			return;
		}

		$index = self::elementor_last_section_index( $data );
		if ( null === $index ) {
			$section = self::elementor_create_section( $data );
			foreach ( $widgets as $widget ) {
				self::elementor_append_widget_to_section( $section, $widget );
			}
			$data[] = $section;
			return;
		}

		foreach ( $widgets as $widget ) {
			self::elementor_append_widget_to_section( $data[ $index ], $widget );
		}
	}

	/**
	 * @param array<int, array<string, mixed>>  $data
	 * @param array<int, array<string, mixed>>  $widgets
	 */
	/**
	 * @param array<int, array<string, mixed>>  $data
	 * @param array<int, array<string, mixed>>  $widgets
	 */
	private static function elementor_append_widgets_to_flexbox( array &$data, array $widgets ): void {
		$holder = array(
			'elements' => null,
			'score'    => -1,
		);
		self::elementor_score_flexbox_targets( $data, $holder );

		if ( ! is_array( $holder['elements'] ) ) {
			$data[] = self::elementor_create_flexbox( $widgets );
			return;
		}

		foreach ( $widgets as $widget ) {
			$holder['elements'][] = $widget;
		}
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 * @param array{elements: array<int, array<string, mixed>>|null, score: int} $holder
	 */
	private static function elementor_score_flexbox_targets( array &$elements, array &$holder, int $depth = 0 ): void {
		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( 'e-flexbox' === ( $element['elType'] ?? '' ) ) {
				$score = $depth * 10;
				foreach ( $element['elements'] ?? array() as $child ) {
					if ( ! is_array( $child ) ) {
						continue;
					}
					$widget_type = (string) ( $child['widgetType'] ?? '' );
					if ( in_array( $widget_type, array( 'e-paragraph', 'text-editor' ), true ) ) {
						$score += 100;
					}
				}

				if ( $score >= $holder['score'] ) {
					$holder['score'] = $score;
					if ( ! is_array( $element['elements'] ?? null ) ) {
						$element['elements'] = array();
					}
					$holder['elements'] =& $element['elements'];
				}
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				self::elementor_score_flexbox_targets( $element['elements'], $holder, $depth + 1 );
			}
		}

		unset( $element );
	}

	/**
	 * @param array<int, array<string, mixed>> $widgets
	 * @return array<string, mixed>
	 */
	public static function elementor_create_flexbox( array $widgets ): array {
		return array(
			'id'              => self::elementor_random_id(),
			'elType'          => 'e-flexbox',
			'isInner'         => false,
			'settings'        => array(),
			'elements'        => $widgets,
			'styles'          => array(),
			'interactions'    => array(),
			'editor_settings' => array(),
			'version'         => '0.0',
		);
	}

	/**
	 * Move legacy section/column blocks (added by SEO fixes) into flexbox on atomic layouts.
	 *
	 * @param array<int, array<string, mixed>> $data
	 */
	public static function repair_flexbox_hybrid_document( array &$data ): void {
		if ( ! self::document_uses_flexbox( $data ) ) {
			return;
		}

		$migrated = array();
		$changed  = false;

		foreach ( $data as $idx => $element ) {
			if ( ! is_array( $element ) || 'section' !== ( $element['elType'] ?? '' ) ) {
				continue;
			}

			$widgets = self::extract_legacy_widgets_from_section( $element );
			if ( empty( $widgets ) ) {
				continue;
			}

			foreach ( $widgets as $widget ) {
				$migrated[] = self::migrate_legacy_widget_to_atomic( $widget );
			}

			unset( $data[ $idx ] );
			$changed = true;
		}

		if ( ! $changed ) {
			return;
		}

		$data = array_values( $data );

		if ( ! empty( $migrated ) ) {
			self::elementor_append_widgets_to_flexbox( $data, $migrated );
		}
	}

	/**
	 * @param array<string, mixed> $section
	 * @return array<int, array<string, mixed>>
	 */
	private static function extract_legacy_widgets_from_section( array $section ): array {
		$widgets = array();

		foreach ( $section['elements'] ?? array() as $column ) {
			if ( ! is_array( $column ) || 'column' !== ( $column['elType'] ?? '' ) ) {
				return array();
			}

			foreach ( $column['elements'] ?? array() as $widget ) {
				if ( ! is_array( $widget ) || 'widget' !== ( $widget['elType'] ?? '' ) ) {
					return array();
				}

				$type = (string) ( $widget['widgetType'] ?? '' );
				if ( ! in_array( $type, array( 'text-editor', 'heading' ), true ) ) {
					return array();
				}

				$widgets[] = $widget;
			}
		}

		return $widgets;
	}

	/**
	 * @param array<string, mixed> $widget
	 * @return array<string, mixed>
	 */
	private static function migrate_legacy_widget_to_atomic( array $widget ): array {
		$type = (string) ( $widget['widgetType'] ?? '' );

		if ( 'text-editor' === $type ) {
			$html = (string) ( $widget['settings']['editor'] ?? '' );
			return self::elementor_atomic_paragraph_widget( $html );
		}

		if ( 'heading' === $type ) {
			$title = (string) ( $widget['settings']['title'] ?? '' );
			$size  = (string) ( $widget['settings']['header_size'] ?? 'h2' );
			return self::elementor_atomic_heading_widget( $title, $size );
		}

		return $widget;
	}

	/**
	 * @param array<int, array<string, mixed>>  $data
	 * @param array<int, array<string, mixed>>  $widgets
	 */
	private static function elementor_append_widgets_to_containers( array &$data, array $widgets ): void {
		$index = self::elementor_last_container_index( $data );
		if ( null === $index ) {
			$data[] = self::elementor_create_container( $widgets );
			return;
		}

		if ( ! is_array( $data[ $index ]['elements'] ?? null ) ) {
			$data[ $index ]['elements'] = array();
		}

		foreach ( $widgets as $widget ) {
			$data[ $index ]['elements'][] = $widget;
		}
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 */
	public static function elementor_last_section_index( array $elements ): ?int {
		$last = null;

		foreach ( $elements as $idx => $element ) {
			if ( is_array( $element ) && 'section' === ( $element['elType'] ?? '' ) ) {
				$last = (int) $idx;
			}
		}

		return $last;
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 */
	public static function elementor_last_container_index( array $elements ): ?int {
		$last = null;

		foreach ( $elements as $idx => $element ) {
			if ( is_array( $element ) && 'container' === ( $element['elType'] ?? '' ) ) {
				$last = (int) $idx;
			}
		}

		return $last;
	}

	public static function wpbakery_text_block( string $html ): string {
		return '[vc_column_text css=""]' . $html . '[/vc_column_text]';
	}

	/**
	 * @param 'h1'|'h2'|'h3' $tag
	 */
	public static function wpbakery_heading_shortcode( string $text, string $tag ): string {
		$tag = in_array( $tag, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $tag : 'h2';

		return sprintf(
			'[vc_custom_heading text="%s" font_container="tag:%s|text_align:left" use_theme_fonts="yes"]',
			esc_attr( $text ),
			$tag
		);
	}

	/**
	 * Insert at the start of the first row (headings).
	 */
	public static function wpbakery_prepend_shortcode( string $content, string $shortcode ): string {
		$content = (string) $content;
		if ( '' === trim( $content ) ) {
			return self::wpbakery_wrap_minimal_layout( $shortcode );
		}

		if ( preg_match( '/\[vc_row[^\]]*\]/i', $content, $match, PREG_OFFSET_CAPTURE ) ) {
			$pos = $match[0][1] + strlen( $match[0][0] );
			return substr( $content, 0, $pos ) . $shortcode . substr( $content, $pos );
		}

		return self::wpbakery_wrap_minimal_layout( $shortcode ) . "\n\n" . $content;
	}

	/**
	 * Append inside the last column (preferred for body content / H2 blocks).
	 */
	public static function wpbakery_append_shortcode( string $content, string $shortcode ): string {
		$content = (string) $content;
		if ( '' === trim( $content ) ) {
			return self::wpbakery_wrap_minimal_layout( $shortcode );
		}

		if ( preg_match_all( '/\[\/vc_column\]/i', $content, $matches, PREG_OFFSET_CAPTURE ) && ! empty( $matches[0] ) ) {
			$last = $matches[0][ count( $matches[0] ) - 1 ];
			$pos  = (int) $last[1];
			return substr( $content, 0, $pos ) . $shortcode . substr( $content, $pos );
		}

		if ( preg_match_all( '/\[\/vc_row\]/i', $content, $matches, PREG_OFFSET_CAPTURE ) && ! empty( $matches[0] ) ) {
			$last = $matches[0][ count( $matches[0] ) - 1 ];
			$pos  = (int) $last[1];
			return substr( $content, 0, $pos ) . $shortcode . substr( $content, $pos );
		}

		return trim( $content ) . "\n\n" . $shortcode;
	}

	public static function wpbakery_wrap_minimal_layout( string $inner ): string {
		return '[vc_row][vc_column width="1/1"]' . $inner . '[/vc_column][/vc_row]';
	}

	/**
	 * Update the first WPBakery H1 heading shortcode, if present.
	 */
	public static function wpbakery_update_first_h1( string $content, string $h1 ): string {
		$updated = false;

		$next = (string) preg_replace_callback(
			'/\[vc_custom_heading\b([^\]]*)\]/i',
			static function ( array $match ) use ( $h1, &$updated ): string {
				$attrs = $match[1];
				if ( ! preg_match( '/font_container\s*=\s*"[^"]*tag\s*:\s*h1\b/i', $attrs ) ) {
					return $match[0];
				}

				$updated = true;
				if ( preg_match( '/\btext\s*=\s*"([^"]*)"/i', $attrs ) ) {
					$attrs = (string) preg_replace(
						'/\btext\s*=\s*"[^"]*"/i',
						'text="' . esc_attr( $h1 ) . '"',
						$attrs,
						1
					);
				} else {
					$attrs = ' text="' . esc_attr( $h1 ) . '"' . $attrs;
				}

				return '[vc_custom_heading' . $attrs . ']';
			},
			$content,
			1
		);

		if ( $updated ) {
			return $next;
		}

		if ( preg_match( '/<h1\b[^>]*>.*?<\/h1>/is', $content ) ) {
			return (string) preg_replace(
				'/<h1\b[^>]*>.*?<\/h1>/is',
				'<h1>' . esc_html( $h1 ) . '</h1>',
				$content,
				1
			);
		}

		return $content;
	}

	public static function gutenberg_paragraph_block( string $text ): string {
		$html = wpautop( esc_html( $text ) );
		return "<!-- wp:paragraph -->\n{$html}\n<!-- /wp:paragraph -->";
	}

	public static function gutenberg_h1_block( string $h1 ): string {
		return sprintf(
			"<!-- wp:heading {\"level\":1} -->\n<h1>%s</h1>\n<!-- /wp:heading -->",
			esc_html( $h1 )
		);
	}

	public static function gutenberg_h2_block( string $h2 ): string {
		return sprintf(
			"<!-- wp:heading -->\n<h2>%s</h2>\n<!-- /wp:heading -->",
			esc_html( $h2 )
		);
	}
}
