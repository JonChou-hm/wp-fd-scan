<?php
/**
 * Builder-aware content changes (thin content, links, broken URLs, stale refresh).
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Content_Mutator {

	/**
	 * Append HTML/text to the page in a builder-appropriate way.
	 *
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	public static function append_content( \WP_Post $post, string $html ): array {
		$html = trim( $html );
		if ( '' === $html ) {
			return array(
				'ok'    => false,
				'error' => __( 'Content to append is empty.', 'boorsuc-seo' ),
			);
		}

		$builder = Page_Builder::detect( $post );
		$html    = wp_kses_post( $html );

		switch ( $builder ) {
			case Page_Builder::ELEMENTOR:
				return self::append_elementor( $post, $html );
			case Page_Builder::WPBAKERY:
				return self::append_wpbakery( $post, $html );
			case Page_Builder::ACF_BLOCKS:
				return self::append_acf_or_blocks( $post, $html );
			default:
				return self::append_block_editor( $post, $html );
		}
	}

	/**
	 * Insert internal link suggestions.
	 *
	 * @param array<int, array{anchor:string,url:string}> $links
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	public static function insert_internal_links( \WP_Post $post, array $links ): array {
		if ( empty( $links ) ) {
			return array(
				'ok'    => false,
				'error' => __( 'No links to insert.', 'boorsuc-seo' ),
			);
		}

		$builder = Page_Builder::detect( $post );
		$items   = array();
		foreach ( array_slice( $links, 0, 5 ) as $link ) {
			$anchor = trim( (string) ( $link['anchor'] ?? '' ) );
			$url    = trim( (string) ( $link['url'] ?? '' ) );
			if ( '' === $anchor || '' === $url ) {
				continue;
			}
			$items[] = array(
				'anchor' => wp_strip_all_tags( $anchor ),
				'url'    => esc_url_raw( $url ),
			);
		}

		if ( empty( $items ) ) {
			return array(
				'ok'    => false,
				'error' => __( 'No valid internal links to insert.', 'boorsuc-seo' ),
			);
		}

		$inserted = 0;
		$changed  = false;

		$content = (string) $post->post_content;
		if ( function_exists( 'parse_blocks' ) && function_exists( 'serialize_blocks' ) && function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
			$blocks = parse_blocks( $content );
			if ( self::insert_internal_links_into_blocks( $blocks, $items, $inserted ) ) {
				$content = serialize_blocks( $blocks );
				$changed = true;
			}
		} else {
			$next = self::insert_internal_links_into_markup( $content, $items, $inserted );
			if ( $next !== $content ) {
				$content = $next;
				$changed = true;
			}
		}

		if ( $changed ) {
			$result = Builder_Storage::save_post_content( $post, $content, $builder );
			if ( empty( $result['ok'] ) ) {
				return $result;
			}
		}

		if ( Page_Builder::uses_elementor( (int) $post->ID ) ) {
			$data = Builder_Storage::load_elementor_data( (int) $post->ID );
			if ( is_array( $data ) && self::insert_internal_links_into_elementor_tree( $data, $items, $inserted ) ) {
				$el_result = Builder_Storage::save_elementor_data( (int) $post->ID, $data );
				if ( empty( $el_result['ok'] ) ) {
					return $el_result;
				}
				$changed = true;
			}
		}

		if ( $inserted <= 0 || ! $changed ) {
			return array(
				'ok'    => false,
				'error' => __( 'Could not place internal links into existing content automatically. Please add them manually in the editor.', 'boorsuc-seo' ),
			);
		}

		return array(
			'ok'      => true,
			'builder' => $builder,
		);
	}

	/**
	 * @param array<int, array<string, mixed>>             $blocks
	 * @param array<int, array{anchor:string,url:string}>  $links
	 */
	private static function insert_internal_links_into_blocks( array &$blocks, array $links, int &$inserted ): bool {
		$changed = false;

		foreach ( $blocks as &$block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name = (string) ( $block['blockName'] ?? '' );

			if ( '' !== ( $block['innerHTML'] ?? '' ) && self::block_allows_inline_links( $name ) ) {
				$inner = (string) $block['innerHTML'];
				$next  = self::insert_internal_links_into_markup( $inner, $links, $inserted );
				if ( $next !== $inner ) {
					$block['innerHTML'] = $next;
					$changed            = true;
				}
			}

			if ( ! empty( $block['innerContent'] ) && is_array( $block['innerContent'] ) && self::block_allows_inline_links( $name ) ) {
				foreach ( $block['innerContent'] as $idx => $part ) {
					if ( ! is_string( $part ) || '' === trim( $part ) ) {
						continue;
					}
					$next = self::insert_internal_links_into_markup( $part, $links, $inserted );
					if ( $next !== $part ) {
						$block['innerContent'][ $idx ] = $next;
						$changed                       = true;
					}
				}
			}

			$inner_blocks = is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array();
			if ( ! empty( $inner_blocks ) && self::insert_internal_links_into_blocks( $inner_blocks, $links, $inserted ) ) {
				$block['innerBlocks'] = $inner_blocks;
				$changed              = true;
			}
		}

		return $changed;
	}

	private static function block_allows_inline_links( string $name ): bool {
		return in_array(
			$name,
			array(
				'core/paragraph',
				'core/heading',
				'core/list',
				'core/quote',
				'core/pullquote',
				'core/table',
				'',
			),
			true
		);
	}

	/**
	 * @param array<int, array{anchor:string,url:string}> $links
	 */
	private static function insert_internal_links_into_markup( string $markup, array $links, int &$inserted ): string {
		$next = $markup;

		foreach ( $links as $item ) {
			$anchor = trim( (string) ( $item['anchor'] ?? '' ) );
			$url    = trim( (string) ( $item['url'] ?? '' ) );
			if ( '' === $anchor || '' === $url ) {
				continue;
			}

			if ( preg_match( '/<a\b[^>]*>\s*' . preg_quote( $anchor, '/' ) . '\s*<\/a>/iu', $next ) ) {
				continue;
			}

			$replacement = '<a href="' . esc_url( $url ) . '">' . esc_html( $anchor ) . '</a>';
			$patterns    = self::internal_link_match_patterns( $anchor );

			foreach ( $patterns as $pattern ) {
				$updated = preg_replace( $pattern, $replacement, $next, 1, $count );
				if ( is_string( $updated ) && $count > 0 ) {
					$next = $updated;
					++$inserted;
					break;
				}
			}
		}

		return $next;
	}

	/**
	 * @return array<int, string>
	 */
	private static function internal_link_match_patterns( string $anchor ): array {
		$anchor = trim( $anchor );
		if ( '' === $anchor ) {
			return array();
		}

		$patterns   = array();
		$quoted     = preg_quote( $anchor, '/' );
		$tail       = '(?=[\s\.,;:!?\)\]]|$)(?![^<]*>)';
		$patterns[] = '/(?<!["\'>\w])' . $quoted . $tail . '/iu';

		$words = preg_split( '/\s+/u', $anchor, -1, PREG_SPLIT_NO_EMPTY );
		if ( is_array( $words ) && count( $words ) >= 3 ) {
			for ( $len = min( 4, count( $words ) ); $len >= 2; $len-- ) {
				$short = implode( ' ', array_slice( $words, 0, $len ) );
				if ( '' !== $short && mb_strlen( $short ) >= 8 && $short !== $anchor ) {
					$patterns[] = '/(?<!["\'>\w])' . preg_quote( $short, '/' ) . $tail . '/iu';
				}
			}
		}

		return array_values( array_unique( $patterns ) );
	}

	/**
	 * @param array<int, array<string, mixed>>            $elements
	 * @param array<int, array{anchor:string,url:string}> $links
	 */
	private static function insert_internal_links_into_elementor_tree( array &$elements, array $links, int &$inserted ): bool {
		$changed = false;

		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( isset( $element['settings'] ) && is_array( $element['settings'] ) ) {
				foreach ( $element['settings'] as $key => $value ) {
					if ( ! is_string( $value ) || '' === trim( $value ) ) {
						continue;
					}
					if ( ! preg_match( '/[a-z0-9]{3,}/iu', $value ) ) {
						continue;
					}
					$next = self::insert_internal_links_into_markup( $value, $links, $inserted );
					if ( $next !== $value ) {
						$element['settings'][ $key ] = $next;
						$changed                     = true;
					}
				}
			}

			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				if ( self::insert_internal_links_into_elementor_tree( $element['elements'], $links, $inserted ) ) {
					$changed = true;
				}
			}
		}

		return $changed;
	}

	/**
	 * Remove a broken URL from stored layout.
	 *
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	public static function remove_broken_url( \WP_Post $post, string $url ): array {
		$url = esc_url_raw( trim( $url ) );
		if ( '' === $url ) {
			return array(
				'ok'    => false,
				'error' => __( 'URL is empty.', 'boorsuc-seo' ),
			);
		}

		$changed = false;

		$content = (string) $post->post_content;
		$next    = self::strip_url_from_html_content( $content, $url );
		if ( $next !== $content ) {
			$result = Builder_Storage::save_post_content( $post, $next, Page_Builder::detect( $post ) );
			if ( empty( $result['ok'] ) ) {
				return $result;
			}
			$changed = true;
			$post    = get_post( $post->ID );
			if ( ! $post instanceof \WP_Post ) {
				return array( 'ok' => false, 'error' => __( 'Post not found after update.', 'boorsuc-seo' ) );
			}
		}

		if ( Page_Builder::uses_elementor( (int) $post->ID ) ) {
			$data = Builder_Storage::load_elementor_data( (int) $post->ID );
			if ( is_array( $data ) ) {
				$variants = self::url_variants( $url );
				$new_data = self::strip_url_from_elementor_tree( $data, $variants );
				$encoded  = wp_json_encode( $data );
				$new_enc  = wp_json_encode( $new_data );
				if ( is_string( $encoded ) && is_string( $new_enc ) && $encoded !== $new_enc ) {
					$el_result = Builder_Storage::save_elementor_data( (int) $post->ID, $new_data );
					if ( empty( $el_result['ok'] ) ) {
						return $el_result;
					}
					$changed = true;
				}
			}
		}

		if ( ! $changed ) {
			return array(
				'ok'    => false,
				'error' => __( 'Could not find that URL in the post content to remove.', 'boorsuc-seo' ),
			);
		}

		return array(
			'ok'      => true,
			'builder' => Page_Builder::detect( $post ),
		);
	}

	/**
	 * Mark page as updated (stale_modified / stale_published) and optionally append refresh note.
	 *
	 * @return array{ok: bool, error?: string}
	 */
	public static function refresh_stale_post( \WP_Post $post, string $note_html = '' ): array {
		if ( '' !== trim( $note_html ) ) {
			$append = self::append_content( $post, $note_html );
			if ( empty( $append['ok'] ) ) {
				return $append;
			}
			$post = get_post( $post->ID );
			if ( ! $post instanceof \WP_Post ) {
				return array( 'ok' => false, 'error' => __( 'Post not found.', 'boorsuc-seo' ) );
			}
		}

		$updated = wp_update_post(
			array(
				'ID'                => $post->ID,
				'post_modified'     => current_time( 'mysql' ),
				'post_modified_gmt' => current_time( 'mysql', true ),
			),
			true
		);

		if ( is_wp_error( $updated ) ) {
			return array(
				'ok'    => false,
				'error' => $updated->get_error_message(),
			);
		}

		return array( 'ok' => true );
	}

	/**
	 * Normalize skipped heading levels in stored markup where possible.
	 *
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	public static function fix_heading_skip( \WP_Post $post ): array {
		$builder = Page_Builder::detect( $post );
		$fixed   = false;

		if ( Page_Builder::ELEMENTOR === $builder ) {
			$data = Builder_Storage::load_elementor_data( (int) $post->ID );
			if ( is_array( $data ) ) {
				$prev = wp_json_encode( $data );
				self::fix_elementor_heading_sizes( $data );
				$next = wp_json_encode( $data );
				if ( is_string( $prev ) && is_string( $next ) && $prev !== $next ) {
					$fixed = true;
					$result = Builder_Storage::save_elementor_data( (int) $post->ID, $data );
					if ( empty( $result['ok'] ) ) {
						return $result;
					}
				}
			}
		}

		$content = (string) $post->post_content;
		$next    = self::fix_html_heading_skip( $content );
		if ( $next !== $content ) {
			$result = Builder_Storage::save_post_content( $post, $next, $builder );
			if ( empty( $result['ok'] ) ) {
				return $result;
			}
			$fixed = true;
		}

		if ( ! $fixed ) {
			return array(
				'ok'    => false,
				'error' => __( 'No skipped heading levels found to fix automatically.', 'boorsuc-seo' ),
			);
		}

		return array(
			'ok'      => true,
			'builder' => $builder,
		);
	}

	/**
	 * Write alt text to attachment meta and into block markup where the page outputs empty alt.
	 *
	 * @param array<int, array{id:int,alt:string}> $rows
	 * @return array{ok: bool, error?: string, builder?: string, updated?: int}
	 */
	public static function apply_image_alt_map( \WP_Post $post, array $rows ): array {
		$alt_by_id = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id  = (int) ( $row['id'] ?? 0 );
			$url = esc_url_raw( trim( (string) ( $row['url'] ?? '' ) ) );
			$alt = sanitize_text_field( (string) ( $row['alt'] ?? '' ) );
			if ( $id <= 0 && '' !== $url && filter_var( $url, FILTER_VALIDATE_URL ) && function_exists( 'attachment_url_to_postid' ) ) {
				$id = (int) attachment_url_to_postid( $url );
			}
			if ( $id > 0 && '' !== $alt ) {
				$alt_by_id[ $id ] = $alt;
			}
		}

		if ( empty( $alt_by_id ) ) {
			return array(
				'ok'    => false,
				'error' => __( 'No valid image alt entries to apply.', 'boorsuc-seo' ),
			);
		}

		foreach ( $alt_by_id as $id => $alt ) {
			update_post_meta( (int) $id, '_wp_attachment_image_alt', $alt );
		}

		$content = (string) $post->post_content;
		$changed = false;

		if ( function_exists( 'parse_blocks' ) && function_exists( 'serialize_blocks' ) && function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
			$blocks  = parse_blocks( $content );
			$changed = self::apply_image_alt_to_blocks( $blocks, $alt_by_id );
			if ( $changed ) {
				$content = serialize_blocks( $blocks );
			}
		}

		$next = self::patch_img_alts_in_html( $content, $alt_by_id );
		if ( $next !== $content ) {
			$content = $next;
			$changed = true;
		}

		if ( $changed ) {
			$result = Builder_Storage::save_post_content( $post, $content, Page_Builder::detect( $post ) );
			if ( empty( $result['ok'] ) ) {
				return $result;
			}
		}

		if ( Page_Builder::uses_elementor( (int) $post->ID ) ) {
			$data = Builder_Storage::load_elementor_data( (int) $post->ID );
			if ( is_array( $data ) && self::apply_image_alt_to_elementor_tree( $data, $alt_by_id ) ) {
				$result = Builder_Storage::save_elementor_data( (int) $post->ID, $data );
				if ( empty( $result['ok'] ) ) {
					return $result;
				}
				$changed = true;
			}
		}

		return array(
			'ok'      => true,
			'builder' => Page_Builder::detect( $post ),
			'updated' => count( $alt_by_id ),
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks
	 * @param array<int, string>               $alt_by_id
	 */
	private static function apply_image_alt_to_blocks( array &$blocks, array $alt_by_id ): bool {
		$changed = false;

		foreach ( $blocks as &$block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name  = (string) ( $block['blockName'] ?? '' );
			$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();

			if ( in_array( $name, array( 'core/image', 'core/cover', 'core/media-text' ), true ) ) {
				$id = (int) ( $attrs['id'] ?? $attrs['mediaId'] ?? 0 );
				if ( $id > 0 && isset( $alt_by_id[ $id ] ) ) {
					$block['attrs']['alt'] = $alt_by_id[ $id ];
					$changed               = true;

					if ( 'core/cover' === $name ) {
						$attachment_url = wp_get_attachment_url( $id );
						if ( is_string( $attachment_url ) && '' !== $attachment_url ) {
							if ( '' !== ( $block['innerHTML'] ?? '' ) ) {
								$inner = (string) $block['innerHTML'];
								$next  = self::patch_img_alt_by_src( $inner, $attachment_url, $alt_by_id[ $id ] );
								if ( $next !== $inner ) {
									$block['innerHTML'] = $next;
									$changed            = true;
								}
							}
							if ( ! empty( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
								foreach ( $block['innerContent'] as $idx => $part ) {
									if ( ! is_string( $part ) || false === stripos( $part, '<img' ) ) {
										continue;
									}
									$next = self::patch_img_alt_by_src( $part, $attachment_url, $alt_by_id[ $id ] );
									if ( $next !== $part ) {
										$block['innerContent'][ $idx ] = $next;
										$changed                       = true;
									}
								}
							}
						}
					}
				}
			}

			if ( '' !== ( $block['innerHTML'] ?? '' ) ) {
				$inner = (string) $block['innerHTML'];
				$next  = self::patch_img_alts_in_html( $inner, $alt_by_id );
				if ( $next !== $inner ) {
					$block['innerHTML'] = $next;
					$changed            = true;
				}
			}

			if ( ! empty( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
				foreach ( $block['innerContent'] as $idx => $part ) {
					if ( ! is_string( $part ) || false === stripos( $part, '<img' ) ) {
						continue;
					}
					$next = self::patch_img_alts_in_html( $part, $alt_by_id );
					if ( $next !== $part ) {
						$block['innerContent'][ $idx ] = $next;
						$changed                       = true;
					}
				}
			}

			$inner_blocks = is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array();
			if ( ! empty( $inner_blocks ) && self::apply_image_alt_to_blocks( $inner_blocks, $alt_by_id ) ) {
				$block['innerBlocks'] = $inner_blocks;
				$changed              = true;
			}
		}

		return $changed;
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 * @param array<int, string>               $alt_by_id
	 */
	private static function apply_image_alt_to_elementor_tree( array &$elements, array $alt_by_id ): bool {
		$changed = false;

		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( isset( $element['settings'] ) && is_array( $element['settings'] ) ) {
				foreach ( $element['settings'] as $key => &$value ) {
					if ( ! is_string( $value ) ) {
						continue;
					}
					if ( false === stripos( $value, '<img' ) && ! str_contains( $value, '<!-- wp:' ) ) {
						continue;
					}
					$next = self::patch_image_alt_in_markup_string( $value, $alt_by_id );
					if ( $next !== $value ) {
						$element['settings'][ $key ] = $next;
						$value                       = $next;
						$changed                     = true;
					}
				}
				unset( $value );
			}

			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				if ( self::apply_image_alt_to_elementor_tree( $element['elements'], $alt_by_id ) ) {
					$changed = true;
				}
			}
		}

		return $changed;
	}

	/**
	 * @param array<int, string> $alt_by_id
	 */
	private static function patch_image_alt_in_markup_string( string $markup, array $alt_by_id ): string {
		$next = $markup;

		if ( function_exists( 'parse_blocks' ) && function_exists( 'serialize_blocks' ) && str_contains( $markup, '<!-- wp:' ) ) {
			$blocks = parse_blocks( $markup );
			if ( ! empty( $blocks ) && self::apply_image_alt_to_blocks( $blocks, $alt_by_id ) ) {
				$serialized = serialize_blocks( $blocks );
				if ( '' !== trim( $serialized ) ) {
					$next = $serialized;
				}
			}
		}

		if ( str_contains( $next, '<img' ) ) {
			$next = self::patch_img_alts_in_html( $next, $alt_by_id );
		}

		return $next;
	}

	/**
	 * @param array<int, string> $alt_by_id
	 */
	private static function patch_img_alts_in_html( string $html, array $alt_by_id ): string {
		if ( '' === trim( $html ) || empty( $alt_by_id ) ) {
			return $html;
		}

		foreach ( $alt_by_id as $id => $alt ) {
			$id       = (int) $id;
			$alt_attr = esc_attr( $alt );
			$pattern  = '/<img\b([^>]*\bclass="[^"]*\bwp-image-' . $id . '\b[^"]*"[^>]*)>/i';
			$html     = (string) preg_replace_callback(
				$pattern,
				static function ( array $match ) use ( $alt_attr ): string {
					$tag = $match[0];
					if ( preg_match( '/\balt=(["\'])(.*?)\1/i', $tag ) ) {
						return (string) preg_replace( '/\balt=(["\'])(.*?)\1/i', 'alt="' . $alt_attr . '"', $tag, 1 );
					}

					return rtrim( substr( $tag, 0, -1 ) ) . ' alt="' . $alt_attr . '">';
				},
				$html
			);

			$attachment_url = wp_get_attachment_url( $id );
			if ( is_string( $attachment_url ) && '' !== $attachment_url ) {
				$html = self::patch_img_alt_by_src( $html, $attachment_url, $alt );
			}
		}

		return $html;
	}

	/**
	 * Patch img tags that match an attachment URL (cover blocks often omit wp-image-* classes).
	 */
	private static function patch_img_alt_by_src( string $html, string $src, string $alt ): string {
		if ( '' === trim( $html ) || '' === trim( $src ) || '' === trim( $alt ) ) {
			return $html;
		}

		$alt_attr = esc_attr( $alt );
		foreach ( self::url_variants( $src ) as $variant ) {
			if ( '' === $variant ) {
				continue;
			}
			$quoted = preg_quote( $variant, '#' );
			$html   = (string) preg_replace_callback(
				'#<img\b([^>]*\bsrc=(["\'])' . $quoted . '\2[^>]*)>#i',
				static function ( array $match ) use ( $alt_attr ): string {
					$tag = $match[0];
					if ( preg_match( '/\balt=(["\'])(.*?)\1/i', $tag ) ) {
						return (string) preg_replace( '/\balt=(["\'])(.*?)\1/i', 'alt="' . $alt_attr . '"', $tag, 1 );
					}

					return rtrim( substr( $tag, 0, -1 ) ) . ' alt="' . $alt_attr . '">';
				},
				$html
			);
		}

		return $html;
	}

	/**
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function append_block_editor( \WP_Post $post, string $html ): array {
		$content = (string) $post->post_content;
		$block   = self::gutenberg_blocks_from_append_html( $html );
		$next    = '' !== trim( $content ) ? $content . "\n\n" . $block : $block;
		return Builder_Storage::save_post_content( $post, $next, Page_Builder::BLOCK_EDITOR );
	}

	/**
	 * Convert AI append text into native Gutenberg blocks.
	 * Falls back to an HTML block only when markup is too complex.
	 */
	private static function gutenberg_blocks_from_append_html( string $html ): string {
		$html = trim( $html );
		if ( '' === $html ) {
			return '';
		}

		if ( str_contains( $html, '<!-- wp:' ) ) {
			return $html;
		}

		$normalized = str_replace( array( "\r\n", "\r" ), "\n", $html );
		$chunks     = preg_split( "/\n{2,}/", $normalized );
		if ( ! is_array( $chunks ) ) {
			$chunks = array( $normalized );
		}

		$blocks = array();
		foreach ( $chunks as $chunk ) {
			$chunk = trim( (string) $chunk );
			if ( '' === $chunk ) {
				continue;
			}

			// Markdown heading support when AI starts a line with ## / ###.
			if ( preg_match( '/^(#{1,6})\s+(.+)$/s', $chunk, $m ) ) {
				$level = max( 1, min( 6, strlen( (string) $m[1] ) ) );
				$text  = trim( wp_kses_post( (string) $m[2] ) );
				if ( '' !== $text ) {
					$blocks[] = sprintf(
						'<!-- wp:heading {"level":%1$d} --><h%1$d>%2$s</h%1$d><!-- /wp:heading -->',
						$level,
						$text
					);
					continue;
				}
			}

			// Simple markdown list support.
			$lines     = preg_split( "/\n+/", $chunk );
			$list_items = array();
			if ( is_array( $lines ) && count( $lines ) >= 2 ) {
				foreach ( $lines as $line ) {
					$line = trim( (string) $line );
					if ( preg_match( '/^[-*]\s+(.+)$/', $line, $mm ) ) {
						$list_items[] = '<li>' . wp_kses_post( trim( (string) $mm[1] ) ) . '</li>';
					} else {
						$list_items = array();
						break;
					}
				}
			}
			if ( ! empty( $list_items ) ) {
				$blocks[] = '<!-- wp:list --><ul>' . implode( '', $list_items ) . '</ul><!-- /wp:list -->';
				continue;
			}

			// Preserve explicit heading/list HTML when AI returns it.
			if ( preg_match( '/^<h([1-6])\b[^>]*>(.*?)<\/h\1>$/is', $chunk, $m ) ) {
				$level = (int) $m[1];
				$text  = trim( wp_kses_post( (string) $m[2] ) );
				if ( '' !== $text ) {
					$blocks[] = sprintf(
						'<!-- wp:heading {"level":%1$d} --><h%1$d>%2$s</h%1$d><!-- /wp:heading -->',
						$level,
						$text
					);
					continue;
				}
			}
			if ( preg_match( '/^<(ul|ol)\b[^>]*>[\s\S]*<\/\1>$/i', $chunk ) ) {
				$tag      = ( false !== stripos( $chunk, '<ol' ) ) ? 'ol' : 'ul';
				$ordered  = 'ol' === $tag;
				$list_tag = wp_kses_post( $chunk );
				$blocks[] = $ordered
					? '<!-- wp:list {"ordered":true} -->' . $list_tag . '<!-- /wp:list -->'
					: '<!-- wp:list -->' . $list_tag . '<!-- /wp:list -->';
				continue;
			}

			// If it already looks like a paragraph, keep inner markup.
			if ( preg_match( '/^<p\b[^>]*>(.*?)<\/p>$/is', $chunk, $m ) ) {
				$text = trim( wp_kses_post( (string) $m[1] ) );
				if ( '' !== $text ) {
					$blocks[] = '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->';
					continue;
				}
			}

			// Complex HTML fallback.
			if ( preg_match( '/<[^>]+>/', $chunk ) ) {
				$safe     = wp_kses_post( $chunk );
				$blocks[] = "<!-- wp:html -->\n{$safe}\n<!-- /wp:html -->";
				continue;
			}

			$text = trim( wp_kses_post( $chunk ) );
			if ( '' !== $text ) {
				$blocks[] = '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->';
			}
		}

		if ( empty( $blocks ) ) {
			$safe = wp_kses_post( $html );
			return "<!-- wp:html -->\n{$safe}\n<!-- /wp:html -->";
		}

		return implode( "\n\n", $blocks );
	}

	/**
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function append_wpbakery( \WP_Post $post, string $html ): array {
		$shortcode = Builder_Storage::wpbakery_text_block( $html );
		$next      = Builder_Storage::wpbakery_append_shortcode( (string) $post->post_content, $shortcode );
		return Builder_Storage::save_post_content( $post, $next, Page_Builder::WPBAKERY );
	}

	/**
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function append_elementor( \WP_Post $post, string $html ): array {
		$post_id = (int) $post->ID;
		$data    = Builder_Storage::load_elementor_data( $post_id );
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		$widget = Builder_Storage::elementor_content_widget( $html, $data );
		if ( empty( $data ) ) {
			$section = Builder_Storage::elementor_create_section( $data );
			Builder_Storage::elementor_append_widget_to_section( $section, $widget );
			$data = array( $section );
		} else {
			Builder_Storage::elementor_append_widgets_to_document( $data, array( $widget ) );
		}

		return Builder_Storage::save_elementor_data( $post_id, $data );
	}

	/**
	 * @return array{ok: bool, error?: string, builder?: string}
	 */
	private static function append_acf_or_blocks( \WP_Post $post, string $html ): array {
		if ( self::acf_append_to_wysiwyg_field( $post, $html ) ) {
			return array(
				'ok'      => true,
				'builder' => Page_Builder::ACF_BLOCKS,
			);
		}

		return self::append_block_editor( $post, $html );
	}

	private static function acf_append_to_wysiwyg_field( \WP_Post $post, string $html ): bool {
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
			return false;
		}

		$content = (string) $post->post_content;
		if ( ! has_blocks( $content ) ) {
			return false;
		}

		$blocks  = parse_blocks( $content );
		$plain   = wp_strip_all_tags( $html );
		$changed = self::acf_append_html_recursive( $blocks, $plain );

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
	private static function acf_append_html_recursive( array &$blocks, string $append_text ): bool {
		foreach ( $blocks as &$block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name = (string) ( $block['blockName'] ?? '' );
			if ( str_starts_with( $name, 'acf/' ) ) {
				$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
				$data  = is_array( $attrs['data'] ?? null ) ? $attrs['data'] : array();
				$key   = self::acf_find_wysiwyg_key( $data );
				if ( null !== $key ) {
					$current        = (string) ( $data[ $key ] ?? '' );
					$data[ $key ]   = trim( $current . "\n\n" . $append_text );
					$block['attrs']['data'] = $data;
					return true;
				}
			}

			$inner = $block['innerBlocks'] ?? null;
			if ( is_array( $inner ) && self::acf_append_html_recursive( $inner, $append_text ) ) {
				$block['innerBlocks'] = $inner;
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private static function acf_find_wysiwyg_key( array $data ): ?string {
		foreach ( $data as $key => $value ) {
			if ( ! is_string( $key ) ) {
				continue;
			}
			if ( ! is_string( $value ) ) {
				continue;
			}
			if ( preg_match( '/content|text|body|description|wysiwyg/i', $key ) ) {
				return $key;
			}
		}

		return null;
	}

	private static function strip_url_from_html_content( string $content, string $url ): string {
		if ( '' === trim( $content ) ) {
			return $content;
		}

		foreach ( self::url_variants( $url ) as $variant ) {
			$quoted  = preg_quote( $variant, '#' );
			$content = (string) preg_replace(
				'#<a\b[^>]*\bhref=["\']' . $quoted . '["\'][^>]*>(.*?)</a>#is',
				'$1',
				$content
			);
			$content = (string) preg_replace(
				'#<img\b[^>]*\bsrc=["\']' . $quoted . '["\'][^>]*/?\s*>#i',
				'',
				$content
			);
			$content = (string) str_replace( $variant, '', $content );
		}

		if ( function_exists( 'parse_blocks' ) && function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
			$blocks  = parse_blocks( $content );
			$blocks  = self::filter_blocks_with_url( $blocks, self::url_variants( $url ) );
			$content = serialize_blocks( $blocks );
		}

		return trim( (string) preg_replace( "/\n{3,}/", "\n\n", $content ) );
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks
	 * @param string[]                         $url_variants
	 * @return array<int, array<string, mixed>>
	 */
	private static function filter_blocks_with_url( array $blocks, array $url_variants ): array {
		$filtered = array();
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$inner = is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array();
			if ( ! empty( $inner ) ) {
				$block['innerBlocks'] = self::filter_blocks_with_url( $inner, $url_variants );
			}

			$haystack = wp_json_encode( $block );
			$haystack = is_string( $haystack ) ? $haystack : '';
			$remove   = false;
			foreach ( $url_variants as $variant ) {
				if ( '' !== $variant && false !== strpos( $haystack, $variant ) ) {
					$name = (string) ( $block['blockName'] ?? '' );
					if ( false !== strpos( $name, 'image' ) || false !== strpos( $haystack, '<img' ) ) {
						$remove = true;
						break;
					}
				}
			}

			if ( ! $remove ) {
				$filtered[] = $block;
			}
		}

		return $filtered;
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 * @param string[]                         $variants
	 * @return array<int, array<string, mixed>>
	 */
	private static function strip_url_from_elementor_tree( array $elements, array $variants ): array {
		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( isset( $element['settings'] ) && is_array( $element['settings'] ) ) {
				foreach ( $element['settings'] as $key => $value ) {
					if ( is_string( $value ) ) {
						foreach ( $variants as $variant ) {
							if ( '' !== $variant && str_contains( $value, $variant ) ) {
								if ( 'url' === $key || 'link' === $key || str_contains( $key, 'url' ) ) {
									$element['settings'][ $key ] = '';
								} else {
									$element['settings'][ $key ] = str_replace( $variant, '', $value );
								}
							}
						}
					}
				}
			}

			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$element['elements'] = self::strip_url_from_elementor_tree( $element['elements'], $variants );
			}
		}

		return $elements;
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 */
	private static function fix_elementor_heading_sizes( array &$elements ): void {
		$prev = 0;
		self::fix_elementor_heading_sizes_walk( $elements, $prev );
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 */
	private static function fix_elementor_heading_sizes_walk( array &$elements, int &$prev ): void {
		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( 'widget' === ( $element['elType'] ?? '' ) && 'heading' === ( $element['widgetType'] ?? '' ) ) {
				$size  = (string) ( $element['settings']['header_size'] ?? 'h2' );
				$level = (int) preg_replace( '/\D/', '', $size );
				if ( $level <= 0 ) {
					$level = 2;
				}
				if ( $prev > 0 && $level > $prev + 1 ) {
					$level = $prev + 1;
					$element['settings']['header_size'] = 'h' . $level;
				}
				$prev = $level;
			}

			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				self::fix_elementor_heading_sizes_walk( $element['elements'], $prev );
			}
		}
	}

	private static function fix_html_heading_skip( string $content ): string {
		if ( ! preg_match_all( '/<h([1-6])\b[^>]*>/i', $content, $matches, PREG_OFFSET_CAPTURE ) ) {
			return $content;
		}

		$prev = 0;
		foreach ( $matches[1] as $idx => $level_match ) {
			$level = (int) $level_match[0];
			if ( $prev > 0 && $level > $prev + 1 ) {
				$full = $matches[0][ $idx ][0];
				$new  = preg_replace( '/h' . $level . '\b/i', 'h' . ( $prev + 1 ), $full, 1 );
				if ( is_string( $new ) ) {
					$content = str_replace( $full, $new, $content );
					$level   = $prev + 1;
				}
			}
			$prev = $level;
		}

		return $content;
	}

	/**
	 * @return string[]
	 */
	private static function url_variants( string $url ): array {
		$variants = array( $url );
		$path     = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( '' !== $path && $path !== $url ) {
			$variants[] = $path;
		}
		return array_values( array_unique( array_filter( $variants ) ) );
	}
}
