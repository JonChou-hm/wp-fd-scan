<?php
/**
 * Builder-aware H1 / H2 insertion for AI apply (missing_h1, no_headings).
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Heading_Mutator {

	/**
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	public static function insert_h1( \WP_Post $post, string $h1 ): array {
		$h1 = trim( wp_strip_all_tags( $h1 ) );
		if ( '' === $h1 ) {
			return array(
				'ok'    => false,
				'error' => __( 'H1 text is empty.', 'boorsuc-seo' ),
			);
		}

		$builder = Page_Builder::detect( $post );
		$result  = self::dispatch_h1( $post, $h1, $builder );

		/**
		 * @param array{ok: bool, error?: string, builder?: string} $result
		 * @param \WP_Post                                          $post
		 * @param string                                            $h1
		 * @param string                                            $builder
		 */
		return apply_filters( 'boorsuc_seo_insert_h1_result', $result, $post, $h1, $builder );
	}

	/**
	 * @param string[] $headings Plain heading lines (H2).
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	public static function insert_subheadings( \WP_Post $post, array $headings ): array {
		$headings = array_values(
			array_filter(
				array_map(
					static function ( $line ): string {
						return trim( wp_strip_all_tags( (string) $line ) );
					},
					$headings
				)
			)
		);

		if ( empty( $headings ) ) {
			return array(
				'ok'    => false,
				'error' => __( 'No heading lines to insert.', 'boorsuc-seo' ),
			);
		}

		$builder = Page_Builder::detect( $post );
		$result  = self::dispatch_h2( $post, $headings, $builder );

		/**
		 * @param array{ok: bool, error?: string, builder?: string} $result
		 * @param \WP_Post                                          $post
		 * @param string[]                                          $headings
		 * @param string                                            $builder
		 */
		return apply_filters( 'boorsuc_seo_insert_subheadings_result', $result, $post, $headings, $builder );
	}

	/**
	 * Update the primary H1 to match the page title (title_h1_mismatch).
	 *
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	public static function set_primary_h1( \WP_Post $post, string $h1 ): array {
		$h1 = trim( wp_strip_all_tags( $h1 ) );
		if ( '' === $h1 ) {
			return array(
				'ok'    => false,
				'error' => __( 'H1 text is empty.', 'boorsuc-seo' ),
			);
		}

		$builder = Page_Builder::detect( $post );

		if ( Page_Builder::ELEMENTOR === $builder && self::elementor_update_first_h1( $post, $h1 ) ) {
			return array( 'ok' => true, 'builder' => $builder );
		}

		if ( Page_Builder::WPBAKERY === $builder && self::wpbakery_sync_first_h1( $post, $h1 ) ) {
			return array( 'ok' => true, 'builder' => $builder );
		}

		if ( Page_Builder::ACF_BLOCKS === $builder && self::acf_update_primary_heading( $post, $h1, 1 ) ) {
			return array( 'ok' => true, 'builder' => $builder );
		}

		$content = (string) $post->post_content;
		if ( preg_match( '/<h1\b[^>]*>.*?<\/h1>/is', $content ) ) {
			$next = (string) preg_replace(
				'/(<h1\b[^>]*>)(.*?)(<\/h1>)/is',
				'$1' . esc_html( $h1 ) . '$3',
				$content,
				1
			);
			return Builder_Storage::save_post_content( $post, $next, Page_Builder::BLOCK_EDITOR );
		}

		return self::insert_h1( $post, $h1 );
	}

	/**
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function dispatch_h1( \WP_Post $post, string $h1, string $builder ): array {
		switch ( $builder ) {
			case Page_Builder::ELEMENTOR:
				return self::insert_h1_elementor( $post, $h1 );
			case Page_Builder::WPBAKERY:
				return self::insert_h1_wpbakery( $post, $h1 );
			case Page_Builder::ACF_BLOCKS:
				return self::insert_h1_acf_or_blocks( $post, $h1 );
			default:
				return self::insert_h1_block_editor( $post, $h1 );
		}
	}

	/**
	 * @param string[] $headings
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function dispatch_h2( \WP_Post $post, array $headings, string $builder ): array {
		switch ( $builder ) {
			case Page_Builder::ELEMENTOR:
				return self::insert_h2_elementor( $post, $headings );
			case Page_Builder::WPBAKERY:
				return self::insert_h2_wpbakery( $post, $headings );
			case Page_Builder::ACF_BLOCKS:
				return self::insert_h2_acf_or_blocks( $post, $headings );
			default:
				return self::insert_h2_block_editor( $post, $headings );
		}
	}

	/**
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function insert_h1_block_editor( \WP_Post $post, string $h1 ): array {
		$content = (string) $post->post_content;
		if ( preg_match( '/<h1\b[^>]*>/i', $content ) ) {
			return array(
				'ok'      => true,
				'builder' => Page_Builder::BLOCK_EDITOR,
			);
		}

		$next = self::gutenberg_h1_block( $h1 ) . ( '' !== trim( $content ) ? "\n\n" . $content : '' );
		return self::save_post_content( $post, $next, Page_Builder::BLOCK_EDITOR );
	}

	/**
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function insert_h2_block_editor( \WP_Post $post, array $headings ): array {
		$next = self::gutenberg_append_h2_blocks( (string) $post->post_content, $headings );
		return self::save_post_content( $post, $next, Page_Builder::BLOCK_EDITOR );
	}

	/**
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function insert_h1_wpbakery( \WP_Post $post, string $h1 ): array {
		$content = (string) $post->post_content;
		if ( preg_match( '/font_container="tag:h1/i', $content ) || preg_match( '/<h1\b/i', $content ) ) {
			return array(
				'ok'      => true,
				'builder' => Page_Builder::WPBAKERY,
			);
		}

		$shortcode = Builder_Storage::wpbakery_heading_shortcode( $h1, 'h1' );
		$next      = Builder_Storage::wpbakery_prepend_shortcode( $content, $shortcode );

		return self::save_post_content( $post, $next, Page_Builder::WPBAKERY );
	}

	/**
	 * @param string[] $headings
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function insert_h2_wpbakery( \WP_Post $post, array $headings ): array {
		$next = (string) $post->post_content;
		foreach ( array_slice( $headings, 0, 3 ) as $heading ) {
			$shortcode = Builder_Storage::wpbakery_heading_shortcode( $heading, 'h2' );
			$next      = Builder_Storage::wpbakery_append_shortcode( $next, $shortcode );
		}

		return self::save_post_content( $post, $next, Page_Builder::WPBAKERY );
	}

	/**
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function insert_h1_elementor( \WP_Post $post, string $h1 ): array {
		$post_id = (int) $post->ID;
		if ( ! Page_Builder::uses_elementor( $post_id ) ) {
			return array(
				'ok'    => false,
				'error' => __( 'Elementor data not found for this post.', 'boorsuc-seo' ),
			);
		}

		$data = get_post_meta( $post_id, '_elementor_data', true );
		if ( is_string( $data ) ) {
			$decoded = json_decode( $data, true );
			$data    = is_array( $decoded ) ? $decoded : array();
		}

		if ( ! is_array( $data ) ) {
			$data = array();
		}

		$widget = Builder_Storage::elementor_heading_widget_for_document( $h1, 'h1', $data );

		if ( empty( $data ) ) {
			$section = Builder_Storage::elementor_create_section( $data );
			Builder_Storage::elementor_append_widget_to_section( $section, $widget );
			$data = array( $section );
		} elseif ( ! Builder_Storage::elementor_prepend_widget( $data, $widget ) ) {
			$section = Builder_Storage::elementor_create_section( $data );
			Builder_Storage::elementor_append_widget_to_section( $section, $widget );
			array_unshift( $data, $section );
		}

		return Builder_Storage::save_elementor_data( $post_id, $data );
	}

	/**
	 * @param string[] $headings
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function insert_h2_elementor( \WP_Post $post, array $headings ): array {
		$post_id = (int) $post->ID;
		if ( ! Page_Builder::uses_elementor( $post_id ) ) {
			return array(
				'ok'    => false,
				'error' => __( 'Elementor data not found for this post.', 'boorsuc-seo' ),
			);
		}

		$data = get_post_meta( $post_id, '_elementor_data', true );
		if ( is_string( $data ) ) {
			$decoded = json_decode( $data, true );
			$data    = is_array( $decoded ) ? $decoded : array();
		}

		if ( ! is_array( $data ) ) {
			$data = array();
		}

		$widgets = array();
		foreach ( array_slice( $headings, 0, 3 ) as $heading ) {
			$widgets[] = Builder_Storage::elementor_heading_widget_for_document( $heading, 'h2', $data );
		}

		if ( empty( $data ) ) {
			$section = Builder_Storage::elementor_create_section( $data );
			foreach ( $widgets as $widget ) {
				Builder_Storage::elementor_append_widget_to_section( $section, $widget );
			}
			$data = array( $section );
		} else {
			Builder_Storage::elementor_append_widgets_to_document( $data, $widgets );
		}

		return Builder_Storage::save_elementor_data( $post_id, $data );
	}

	/**
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function insert_h1_acf_or_blocks( \WP_Post $post, string $h1 ): array {
		if ( self::acf_blocks_set_heading( $post, $h1, 1 ) ) {
			return array(
				'ok'      => true,
				'builder' => Page_Builder::ACF_BLOCKS,
			);
		}

		return self::insert_h1_block_editor( $post, $h1 );
	}

	/**
	 * @param string[] $headings
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function insert_h2_acf_or_blocks( \WP_Post $post, array $headings ): array {
		$applied = 0;
		foreach ( array_slice( $headings, 0, 3 ) as $heading ) {
			if ( self::acf_blocks_set_heading( $post, $heading, 2 ) ) {
				++$applied;
			}
		}

		if ( $applied > 0 ) {
			return array(
				'ok'      => true,
				'builder' => Page_Builder::ACF_BLOCKS,
			);
		}

		return self::insert_h2_block_editor( $post, $headings );
	}

	/**
	 * Try to set an empty title-like field in ACF block attrs.data.
	 */
	private static function acf_blocks_set_heading( \WP_Post $post, string $text, int $level ): bool {
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
			return false;
		}

		$content = (string) $post->post_content;
		if ( ! has_blocks( $content ) ) {
			return false;
		}

		$blocks  = parse_blocks( $content );
		$changed = self::acf_blocks_set_heading_recursive( $blocks, $text, $level );

		if ( ! $changed ) {
			return false;
		}

		$updated = wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_content' => serialize_blocks( $blocks ),
			),
			true
		);

		return ! is_wp_error( $updated );
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks
	 */
	private static function acf_blocks_set_heading_recursive( array &$blocks, string $text, int $level ): bool {
		foreach ( $blocks as &$block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name = (string) ( $block['blockName'] ?? '' );
			if ( str_starts_with( $name, 'acf/' ) && self::acf_block_apply_heading( $block, $text, $level ) ) {
				return true;
			}

			$inner = $block['innerBlocks'] ?? null;
			if ( is_array( $inner ) && self::acf_blocks_set_heading_recursive( $inner, $text, $level ) ) {
				$block['innerBlocks'] = $inner;
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string, mixed> $block
	 */
	private static function acf_block_apply_heading( array &$block, string $text, int $level ): bool {
		if ( ! isset( $block['attrs'] ) || ! is_array( $block['attrs'] ) ) {
			$block['attrs'] = array();
		}

		$data = $block['attrs']['data'] ?? null;
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		$key = self::acf_find_heading_field_key( $data, $level );
		if ( null === $key ) {
			return false;
		}

		$current = $data[ $key ] ?? '';
		if ( is_string( $current ) && '' !== trim( wp_strip_all_tags( $current ) ) ) {
			return false;
		}

		$data[ $key ]         = $text;
		$block['attrs']['data'] = $data;

		return true;
	}

	/**
	 * @param array<string, mixed> $data ACF block field data.
	 */
	private static function acf_find_heading_field_key( array $data, int $level ): ?string {
		$patterns = 1 === $level
			? array( '/^(title|heading|headline|hero_title|main_title|h1)$/i', '/title|heading|headline|hero/i' )
			: array( '/^(subtitle|subheading|section_title|h2)$/i', '/subtitle|subheading|section_title/i' );

		foreach ( $patterns as $pattern ) {
			foreach ( $data as $key => $value ) {
				if ( ! is_string( $key ) || ! is_scalar( $value ) ) {
					continue;
				}
				if ( preg_match( $pattern, $key ) ) {
					return $key;
				}
			}
		}

		return null;
	}

	private static function gutenberg_h1_block( string $h1 ): string {
		return sprintf(
			"<!-- wp:heading {\"level\":1} -->\n<h1>%s</h1>\n<!-- /wp:heading -->",
			esc_html( $h1 )
		);
	}

	private static function gutenberg_h2_block( string $h2 ): string {
		return sprintf(
			"<!-- wp:heading -->\n<h2>%s</h2>\n<!-- /wp:heading -->",
			esc_html( $h2 )
		);
	}

	/**
	 * @param string[] $headings
	 */
	private static function gutenberg_append_h2_blocks( string $content, array $headings ): string {
		$blocks = array();
		foreach ( array_slice( $headings, 0, 3 ) as $heading ) {
			$blocks[] = self::gutenberg_h2_block( $heading );
		}

		if ( '' === trim( $content ) ) {
			return implode( "\n\n", $blocks );
		}

		if ( preg_match_all( '/<!-- \/wp:paragraph -->/i', $content, $matches, PREG_OFFSET_CAPTURE ) && count( $matches[0] ) >= 2 ) {
			$positions = $matches[0];
			$count     = count( $positions );
			$insert_at = array(
				$positions[0][1] + strlen( $positions[0][0] ),
				$positions[ (int) floor( $count / 2 ) ][1] + strlen( $positions[ (int) floor( $count / 2 ) ][0] ),
				$positions[ $count - 1 ][1] + strlen( $positions[ $count - 1 ][0] ),
			);
			$insert_at = array_unique( $insert_at );
			rsort( $insert_at );

			$idx = 0;
			foreach ( $insert_at as $pos ) {
				if ( ! isset( $blocks[ $idx ] ) ) {
					break;
				}
				$content = substr( $content, 0, $pos ) . "\n\n" . $blocks[ $idx ] . substr( $content, $pos );
				++$idx;
			}

			return $content;
		}

		return $content . "\n\n" . implode( "\n\n", $blocks );
	}

	/**
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function save_post_content( \WP_Post $post, string $content, string $builder ): array {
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

	private static function elementor_update_first_h1( \WP_Post $post, string $h1 ): bool {
		$data = Builder_Storage::load_elementor_data( (int) $post->ID );
		if ( ! is_array( $data ) ) {
			return false;
		}

		if ( ! self::elementor_set_heading_text_recursive( $data, $h1, true ) ) {
			return false;
		}

		$result = Builder_Storage::save_elementor_data( (int) $post->ID, $data );
		return ! empty( $result['ok'] );
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 */
	private static function elementor_set_heading_text_recursive( array &$elements, string $text, bool $h1_only ): bool {
		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( 'widget' === ( $element['elType'] ?? '' ) && 'heading' === ( $element['widgetType'] ?? '' ) ) {
				$size = (string) ( $element['settings']['header_size'] ?? 'h2' );
				if ( $h1_only && 'h1' !== $size ) {
					continue;
				}
				$element['settings']['title'] = $text;
				if ( $h1_only ) {
					$element['settings']['header_size'] = 'h1';
				}
				return true;
			}

			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				if ( self::elementor_set_heading_text_recursive( $element['elements'], $text, $h1_only ) ) {
					return true;
				}
			}
		}

		return false;
	}

	private static function wpbakery_sync_first_h1( \WP_Post $post, string $h1 ): bool {
		$content = (string) $post->post_content;
		$next    = Builder_Storage::wpbakery_update_first_h1( $content, $h1 );

		if ( $next === $content ) {
			return false;
		}

		$result = Builder_Storage::save_post_content( $post, $next, Page_Builder::WPBAKERY );
		return ! empty( $result['ok'] );
	}

	private static function acf_update_primary_heading( \WP_Post $post, string $text, int $level ): bool {
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
			return false;
		}

		$content = (string) $post->post_content;
		if ( ! has_blocks( $content ) ) {
			return false;
		}

		$blocks  = parse_blocks( $content );
		$changed = self::acf_set_heading_recursive( $blocks, $text, $level, true );

		if ( ! $changed ) {
			return false;
		}

		$updated = wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_content' => serialize_blocks( $blocks ),
			),
			true
		);

		return ! is_wp_error( $updated );
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks
	 */
	private static function acf_set_heading_recursive( array &$blocks, string $text, int $level, bool $overwrite ): bool {
		foreach ( $blocks as &$block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name = (string) ( $block['blockName'] ?? '' );
			if ( str_starts_with( $name, 'acf/' ) ) {
				$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
				$data  = is_array( $attrs['data'] ?? null ) ? $attrs['data'] : array();
				$key   = self::acf_find_heading_field_key( $data, $level );
				if ( null !== $key ) {
					if ( ! $overwrite && '' !== trim( wp_strip_all_tags( (string) ( $data[ $key ] ?? '' ) ) ) ) {
						continue;
					}
					$data[ $key ]           = $text;
					$block['attrs']['data'] = $data;
					return true;
				}
			}

			$inner = $block['innerBlocks'] ?? null;
			if ( is_array( $inner ) && self::acf_set_heading_recursive( $inner, $text, $level, $overwrite ) ) {
				$block['innerBlocks'] = $inner;
				return true;
			}
		}

		return false;
	}
}
