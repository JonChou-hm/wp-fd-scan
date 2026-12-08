<?php
/**
 * Deterministic content / SEO audit rules (no AI).
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Audit_Rules {

	/**
	 * @param \WP_Post $post Post object.
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<int, array<string, mixed>>
	 */
	public static function analyze_post( \WP_Post $post, array $settings ): array {
		$issues   = array();
		$content  = (string) $post->post_content;
		$html     = Content_Extractor::extract_html_for_post( $post );
		$title    = get_the_title( $post );
		$words    = Content_Extractor::word_count_for_post( $post );
		$meta_ctx = self::get_meta_description_context( $post, $settings );
		$meta     = (string) ( $meta_ctx['value'] ?? '' );

		$stale_days = (int) ( $settings['stale_days'] ?? 365 );
		$modified   = strtotime( $post->post_modified_gmt . ' GMT' );
		$published  = strtotime( $post->post_date_gmt . ' GMT' );
		$cutoff     = time() - ( $stale_days * DAY_IN_SECONDS );

		if ( $modified && $modified < $cutoff ) {
			$issues[] = self::issue(
				'stale_modified',
				'warning',
				sprintf(
					/* translators: %d: number of days */
					__( 'Last updated more than %d days ago.', 'boorsuc-seo' ),
					$stale_days
				),
				array(
					'modified' => gmdate( 'Y-m-d', $modified ),
				)
			);
		}

		if ( $published && $published < $cutoff && ( ! $modified || $modified === $published ) ) {
			$issues[] = self::issue(
				'stale_published',
				'info',
				sprintf(
					/* translators: %d: number of days */
					__( 'Published more than %d days ago and never meaningfully updated.', 'boorsuc-seo' ),
					$stale_days
				),
				array(
					'published' => gmdate( 'Y-m-d', $published ),
				)
			);
		}

		$thin_min = (int) ( $settings['thin_content_words'] ?? 300 );
		if ( $words > 0 && $words < $thin_min ) {
			$issues[] = self::issue(
				'thin_content',
				'warning',
				sprintf(
					/* translators: 1: word count, 2: minimum */
					__( 'Thin content: %1$d words (minimum recommended %2$d).', 'boorsuc-seo' ),
					$words,
					$thin_min
				),
				array( 'words' => $words )
			);
		}

		$issues = array_merge( $issues, self::analyze_title( $post, $title, $html, $settings ) );

		if (
			self::should_flag_missing_excerpt( $post->post_type )
			&& '' === trim( (string) $post->post_excerpt )
			&& $words > 0
		) {
			$issues[] = self::issue(
				'missing_excerpt',
				'info',
				__( 'No excerpt set — search/social snippets may use auto-trimmed content.', 'boorsuc-seo' )
			);
		}

		$meta_min = (int) ( $settings['meta_min_length'] ?? 50 );
		$meta_max = (int) ( $settings['meta_max_length'] ?? 160 );
		$meta_len   = mb_strlen( $meta );
		$meta_ready = ! empty( $meta_ctx['expects_meta_tag'] );

		if ( ! $meta_ready || $meta_len < $meta_min ) {
			$issues[] = self::issue(
				'missing_meta_description',
				'info',
				__( 'Meta description is missing or too short.', 'boorsuc-seo' ),
				array( 'length' => $meta_len )
			);
		} elseif ( $meta_len > $meta_max ) {
			$issues[] = self::issue(
				'meta_description_long',
				'info',
				sprintf(
					/* translators: 1: length, 2: max */
					__( 'Meta description may be long (%1$d chars; suggested max %2$d).', 'boorsuc-seo' ),
					$meta_len,
					$meta_max
				),
				array( 'length' => $meta_len )
			);
		}

		if ( ! empty( $settings['auto_jsonld'] ) ) {
			// If the plugin is outputting JSON-LD, don't report it missing.
		} elseif ( ! self::has_jsonld_schema() ) {
			$issues[] = self::issue(
				'missing_schema_jsonld',
				'info',
				__( 'No JSON-LD structured data detected in the page head.', 'boorsuc-seo' )
			);
		}

		$issues = array_merge( $issues, self::analyze_headings( $html, $post ) );
		$issues = array_merge( $issues, self::analyze_internal_links( $html ) );
		$issues = array_merge( $issues, self::analyze_images( $html, $post ) );
		$issues = array_merge( $issues, self::analyze_faq( $post, $html, $words, $settings ) );

		if ( ! empty( $settings['check_broken_links'] ) ) {
			$max_links = (int) ( $settings['max_links_per_post'] ?? 15 );
			$broken    = Link_Checker::find_broken_links( $html, $max_links );
			$seen_urls = array();

			foreach ( $broken as $link ) {
				$url = (string) ( $link['url'] ?? '' );
				if ( '' !== $url ) {
					$seen_urls[ $url ] = true;
				}
				$issues[] = self::issue(
					'broken_link',
					'error',
					sprintf(
						/* translators: 1: URL, 2: status message */
						__( 'Broken link: %1$s (%2$s)', 'boorsuc-seo' ),
						$link['url'],
						$link['message']
					),
					$link
				);
			}

			foreach ( Link_Checker::find_broken_upload_images( $html ) as $link ) {
				$url = (string) ( $link['url'] ?? '' );
				if ( '' === $url || isset( $seen_urls[ $url ] ) ) {
					continue;
				}
				$seen_urls[ $url ] = true;
				$issues[]          = self::issue(
					'broken_link',
					'error',
					sprintf(
						/* translators: 1: URL, 2: status message */
						__( 'Broken media image: %1$s (%2$s)', 'boorsuc-seo' ),
						$link['url'],
						$link['message']
					),
					$link
				);
			}
		}

		return $issues;
	}

	/**
	 * Meta description audit context.
	 *
	 * @param \WP_Post             $post     Post object.
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array{value:string,expects_meta_tag:bool}
	 */
	private static function get_meta_description_context( \WP_Post $post, array $settings ): array {
		$has_major_seo_plugin = self::has_major_seo_plugin();
		$auto_meta_enabled    = ! empty( $settings['auto_meta_description'] );

		if ( ! $auto_meta_enabled && ! $has_major_seo_plugin ) {
			// No known output path for <meta name="description">.
			return array(
				'value'            => '',
				'expects_meta_tag' => false,
			);
		}

		// SEO plugin fields win over post_excerpt on most sites (audit used to read excerpt first and over-count).
		$yoast = (string) get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true );
		$yoast = trim( wp_strip_all_tags( $yoast ) );
		if ( '' !== $yoast ) {
			return array(
				'value'            => $yoast,
				'expects_meta_tag' => true,
			);
		}

		$rank_math = (string) get_post_meta( $post->ID, 'rank_math_description', true );
		$rank_math = trim( wp_strip_all_tags( $rank_math ) );
		if ( '' !== $rank_math ) {
			return array(
				'value'            => $rank_math,
				'expects_meta_tag' => true,
			);
		}

		$aioseo = (string) get_post_meta( $post->ID, '_aioseo_description', true );
		$aioseo = trim( wp_strip_all_tags( $aioseo ) );
		if ( '' !== $aioseo ) {
			return array(
				'value'            => $aioseo,
				'expects_meta_tag' => true,
			);
		}

		if ( $auto_meta_enabled ) {
			return array(
				'value'            => Frontend::generate_meta_description( $post ),
				'expects_meta_tag' => true,
			);
		}

		$excerpt = trim( wp_strip_all_tags( (string) $post->post_excerpt ) );
		if ( '' !== $excerpt ) {
			return array(
				'value'            => $excerpt,
				'expects_meta_tag' => true,
			);
		}

		$extracted = Content_Extractor::extract_text_for_post( $post );
		if ( '' !== $extracted ) {
			$meta_max = (int) ( $settings['meta_max_length'] ?? 160 );
			$clipped  = Frontend::clip_description( $extracted, $meta_max );
			if ( '' !== $clipped ) {
				return array(
					'value'            => $clipped,
					'expects_meta_tag' => true,
				);
			}
		}

		if ( $has_major_seo_plugin ) {
			return array(
				'value'            => '',
				'expects_meta_tag' => true,
			);
		}

		return array(
			'value'            => '',
			'expects_meta_tag' => false,
		);
	}

	private static function has_jsonld_schema(): bool {
		$settings = Settings::get();
		if ( ! empty( $settings['auto_jsonld'] ) ) {
			return true;
		}

		// Heuristic: major SEO plugins or themes often output JSON-LD.
		if ( has_action( 'wp_head', 'wpseo_head' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) ) {
			return true;
		}

		return false;
	}

	private static function has_major_seo_plugin(): bool {
		return has_action( 'wp_head', 'wpseo_head' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' );
	}

	/**
	 * FAQ content and FAQPage schema checks.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<int, array<string, mixed>>
	 */
	private static function analyze_faq( \WP_Post $post, string $html, int $words, array $settings ): array {
		if ( empty( $settings['faq_audit_enabled'] ) ) {
			return array();
		}

		$post_types = is_array( $settings['post_types'] ?? null ) ? $settings['post_types'] : array( 'post', 'page' );
		if ( ! in_array( $post->post_type, $post_types, true ) ) {
			return array();
		}

		if ( ! Faq_Parser::is_faq_worthy( $post, $words, $settings ) ) {
			return array();
		}

		$detected = Faq_Parser::detect_pairs_for_post( $post, $html );
		$count    = count( $detected );

		if ( $count >= Faq_Parser::MIN_PAIRS_FOR_SCHEMA && ! Faq_Parser::has_faq_schema( $post ) ) {
			return array(
				self::issue(
					'missing_faq_schema',
					'info',
					sprintf(
						/* translators: %d: number of FAQ items detected */
						__( 'FAQ content found (%d items) but no FAQPage schema is output for this page.', 'boorsuc-seo' ),
						$count
					),
					array(
						'pair_count' => $count,
						'pairs'      => array_slice( $detected, 0, 12 ),
					)
				),
			);
		}

		if ( $count < 1 ) {
			return array(
				self::issue(
					'missing_faq',
					'info',
					__( 'No FAQ section found on this page.', 'boorsuc-seo' ),
					array(
						'words' => $words,
					)
				),
			);
		}

		return array();
	}

	/**
	 * Whether missing_excerpt should be reported for this post type.
	 *
	 * @param string $post_type Post type slug.
	 */
	public static function should_flag_missing_excerpt( string $post_type ): bool {
		return '' !== $post_type && post_type_supports( $post_type, 'excerpt' );
	}

	/**
	 * Drop invalid missing_excerpt rows (e.g. legacy audits before v0.2.2).
	 *
	 * @param array<int, array<string, mixed>> $issues
	 * @param string                         $post_type Post type slug.
	 * @return array<int, array<string, mixed>>
	 */
	public static function filter_issues_for_post_type( array $issues, string $post_type ): array {
		if ( self::should_flag_missing_excerpt( $post_type ) ) {
			return $issues;
		}

		return array_values(
			array_filter(
				$issues,
				static function ( $issue ): bool {
					return is_array( $issue ) && 'missing_excerpt' !== (string) ( $issue['code'] ?? '' );
				}
			)
		);
	}

	/**
	 * Flag images without alt text (Gutenberg blocks, HTML img tags, featured image).
	 *
	 * @param string   $content Post content.
	 * @param \WP_Post $post    Post object.
	 * @return array<int, array<string, mixed>>
	 */
	private static function analyze_images( string $html, \WP_Post $post ): array {
		$missing  = array();
		$raw_body = (string) $post->post_content;

		$thumb_id = (int) get_post_thumbnail_id( $post );
		if ( $thumb_id > 0 && ! self::attachment_has_alt( $thumb_id ) ) {
			$missing[] = self::missing_image_entry( 'featured', $thumb_id, __( 'Featured image', 'boorsuc-seo' ) );
		}

		if ( function_exists( 'parse_blocks' ) && function_exists( 'has_blocks' ) && has_blocks( $raw_body ) ) {
			self::collect_missing_alt_from_blocks( parse_blocks( $raw_body ), $missing );
		}

		if ( preg_match_all( '/<img\b[^>]*>/i', $html, $img_tags ) ) {
			foreach ( $img_tags[0] as $tag ) {
				if ( ! self::img_tag_missing_alt( $tag ) ) {
					continue;
				}

				$id = self::attachment_id_from_img_tag( $tag );

				// Rendered <img> alt is what crawlers see; attachment meta alone is not enough.

				if ( self::missing_image_already_listed( $missing, $id, $tag, self::img_src_from_tag( $tag ) ) ) {
					continue;
				}

				$label     = $id > 0 ? ( get_the_title( $id ) ?: __( 'Image', 'boorsuc-seo' ) ) : __( 'Content image', 'boorsuc-seo' );
				$missing[] = self::missing_image_entry( 'content', $id, $label, self::img_src_from_tag( $tag ) );
			}
		}

		if ( empty( $missing ) ) {
			return array();
		}

		$count = count( $missing );

		return array(
			self::issue(
				'missing_image_alt',
				'warning',
				sprintf(
					/* translators: %d: number of images */
					_n(
						'%d image is missing alt text.',
						'%d images are missing alt text.',
						$count,
						'boorsuc-seo'
					),
					$count
				),
				array( 'images' => $missing )
			),
		);
	}

	/**
	 * @param string $source featured|block|gallery|content.
	 * @param int    $id     Attachment ID (0 if unknown).
	 * @param string $label  Human-readable label.
	 * @param string $url    Image URL when known.
	 * @return array<string, mixed>
	 */
	private static function missing_image_entry( string $source, int $id, string $label, string $url = '' ): array {
		if ( '' === $url && $id > 0 ) {
			$attachment_url = wp_get_attachment_url( $id );
			$url            = is_string( $attachment_url ) ? $attachment_url : '';
		}

		return array(
			'source' => $source,
			'id'     => $id,
			'label'  => $label,
			'url'    => $url,
		);
	}

	private static function img_src_from_tag( string $tag ): string {
		if ( preg_match( '/\bsrc=(["\'])(.*?)\1/i', $tag, $match ) ) {
			return esc_url_raw( trim( (string) $match[2] ) );
		}

		return '';
	}

	/**
	 * Resolve a media attachment ID from common img tag patterns.
	 */
	private static function attachment_id_from_img_tag( string $tag ): int {
		if ( preg_match( '/wp-image-(\d+)/i', $tag, $match ) ) {
			return (int) $match[1];
		}

		$src = self::img_src_from_tag( $tag );
		if ( '' !== $src && function_exists( 'attachment_url_to_postid' ) ) {
			$id = (int) attachment_url_to_postid( $src );
			if ( $id > 0 ) {
				return $id;
			}
		}

		if ( preg_match( '/\bid=(["\'])(\d+)\1/i', $tag, $match ) ) {
			$id = (int) $match[2];
			if ( $id > 0 && 'attachment' === get_post_type( $id ) ) {
				return $id;
			}
		}

		return 0;
	}

	private static function attachment_has_alt( int $attachment_id ): bool {
		if ( $attachment_id <= 0 ) {
			return false;
		}

		$alt = trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );

		return '' !== $alt;
	}

	private static function img_tag_missing_alt( string $tag ): bool {
		if ( ! preg_match( '/\balt=(["\'])(.*?)\1/i', $tag, $match ) ) {
			return true;
		}

		return '' === trim( $match[2] );
	}

	/**
	 * @param array<int, array<string, mixed>> $missing Accumulator.
	 * @param int                              $id      Attachment ID.
	 * @param string                           $tag     Raw img tag (for dedupe when id is 0).
	 */
	private static function missing_image_already_listed( array $missing, int $id, string $tag, string $url = '' ): bool {
		$url = esc_url_raw( trim( $url ) );

		foreach ( $missing as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			if ( $id > 0 && (int) ( $entry['id'] ?? 0 ) === $id ) {
				return true;
			}

			if ( '' !== $url ) {
				$entry_url = esc_url_raw( trim( (string) ( $entry['url'] ?? '' ) ) );
				if ( '' !== $entry_url && $entry_url === $url ) {
					return true;
				}
			}

			if ( 0 === $id && isset( $entry['tag'] ) && $entry['tag'] === $tag ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks  Parsed blocks.
	 * @param array<int, array<string, mixed>> $missing Accumulator.
	 */
	private static function collect_missing_alt_from_blocks( array $blocks, array &$missing ): void {
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name  = (string) ( $block['blockName'] ?? '' );
			$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();

			if ( 'core/image' === $name ) {
				$id  = (int) ( $attrs['id'] ?? 0 );
				$alt = isset( $attrs['alt'] ) ? trim( (string) $attrs['alt'] ) : '';

				if ( '' === $alt && ! self::missing_image_already_listed( $missing, $id, '' ) ) {
					$label     = $id > 0 ? ( get_the_title( $id ) ?: __( 'Image', 'boorsuc-seo' ) ) : __( 'Image block', 'boorsuc-seo' );
					$missing[] = self::missing_image_entry( 'block', $id, $label );
				}
			}

			if ( 'core/gallery' === $name && ! empty( $attrs['ids'] ) && is_array( $attrs['ids'] ) ) {
				foreach ( $attrs['ids'] as $gallery_id ) {
					$gallery_id = (int) $gallery_id;
					if ( $gallery_id > 0 && ! self::attachment_has_alt( $gallery_id ) && ! self::missing_image_already_listed( $missing, $gallery_id, '' ) ) {
						$missing[] = self::missing_image_entry(
							'gallery',
							$gallery_id,
							get_the_title( $gallery_id ) ?: __( 'Gallery image', 'boorsuc-seo' )
						);
					}
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				self::collect_missing_alt_from_blocks( $block['innerBlocks'], $missing );
			}
		}
	}

	/**
	 * Title checks for relevance, uniqueness, SERP display, and H1 alignment.
	 *
	 * @param \WP_Post $post     Post object.
	 * @param string   $title    Post title.
	 * @param string   $content  Post content HTML.
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<int, array<string, mixed>>
	 */
	private static function analyze_title( \WP_Post $post, string $title, string $content, array $settings ): array {
		$issues    = array();
		$title     = trim( $title );
		$min_len   = (int) ( $settings['title_min_length'] ?? 30 );
		$max_len   = (int) ( $settings['title_max_length'] ?? 60 );
		$min_words = (int) ( $settings['title_min_words'] ?? 4 );
		$title_len = self::title_char_length( $title );
		$wc        = self::count_title_words( $title );
		$h1        = self::extract_first_h1_text( $content );

		if ( self::is_generic_title( $title ) ) {
			$issues[] = self::issue(
				'title_generic',
				'warning',
				__( 'Title does not describe this page in search results (e.g. Home, Blog, or a random name). Use Resolve with AI to suggest a title from the page content.', 'boorsuc-seo' ),
				array(
					'length' => $title_len,
					'words'  => $wc,
				)
			);
		}

		$duplicate_id = self::find_duplicate_title_post_id( $title, (int) $post->ID, $settings );
		if ( $duplicate_id > 0 ) {
			$issues[] = self::issue(
				'title_duplicate',
				'warning',
				sprintf(
					/* translators: %d: duplicate post ID */
					__( 'Another published item uses the same title (post ID %d). Use a unique title per page.', 'boorsuc-seo' ),
					$duplicate_id
				),
				array(
					'duplicate_post_id' => $duplicate_id,
					'length'            => $title_len,
				)
			);
		}

		if ( $title_len < $min_len || $wc < $min_words ) {
			$issues[] = self::issue(
				'title_short',
				'warning',
				sprintf(
					/* translators: 1: char count, 2: min chars, 3: word count, 4: min words */
					__( 'Title is too short for SEO (%1$d chars, aim for %2$d+; %3$d words, aim for %4$d+). Lead with the main topic.', 'boorsuc-seo' ),
					$title_len,
					$min_len,
					$wc,
					$min_words
				),
				array(
					'length'    => $title_len,
					'words'     => $wc,
					'min_chars' => $min_len,
					'min_words' => $min_words,
					'h1'        => $h1,
				)
			);
		} elseif ( $title_len > $max_len ) {
			$issues[] = self::issue(
				'title_long',
				'info',
				sprintf(
					/* translators: 1: char count, 2: SERP hint max */
					__( 'Title may be truncated in Google results (%1$d chars; keep key topic in the first ~%2$d).', 'boorsuc-seo' ),
					$title_len,
					$max_len
				),
				array(
					'length'  => $title_len,
					'max_len' => $max_len,
					'h1'      => $h1,
				)
			);
		}

		if ( '' !== $h1 && ! self::titles_align( $title, $h1 ) ) {
			$issues[] = self::issue(
				'title_h1_mismatch',
				'warning',
				sprintf(
					/* translators: %s: H1 text from content */
					__( 'Page title and H1 do not match well (H1: “%s”). Align them so search and visitors see the same main topic.', 'boorsuc-seo' ),
					$h1
				),
				array(
					'h1'     => $h1,
					'length' => $title_len,
				)
			);
		}

		return $issues;
	}

	/**
	 * Context passed to AI title suggestions.
	 *
	 * @return array{content_summary:string,h1:string,duplicate_post_id:int,title_words:int,title_chars:int}
	 */
	public static function extract_post_text_content( string $content ): string {
		return Content_Extractor::extract_text_from_content( $content );
	}

	/**
	 * Extract readable text from a post (blocks, ACF, builders, rendered HTML).
	 */
	public static function extract_post_text_for_post( \WP_Post $post ): string {
		return Content_Extractor::extract_text_for_post( $post );
	}

	/**
	 * Focused excerpt for title_generic / title suggestions (less noise than full-page extract).
	 */
	public static function extract_post_text_for_title( \WP_Post $post ): string {
		return Content_Extractor::extract_text_for_title( $post );
	}

	public static function get_title_suggestion_context( \WP_Post $post ): array {
		$html    = Content_Extractor::extract_html_for_post( $post );
		$title   = get_the_title( $post );
		$summary = Content_Extractor::sanitize_title_source_text( self::extract_post_text_for_title( $post ), $post );
		if ( function_exists( 'mb_substr' ) ) {
			$summary = mb_substr( $summary, 0, 500 );
		} else {
			$summary = substr( $summary, 0, 500 );
		}

		return array(
			'content_summary'     => $summary,
			'h1'                  => self::extract_primary_heading_text( $html ),
			'duplicate_post_id'   => self::find_duplicate_title_post_id( $title, (int) $post->ID, Settings::get() ),
			'title_words'         => self::count_title_words_internal( $title ),
			'title_chars'         => self::title_char_length( $title ),
		);
	}

	public static function extract_first_h1_text( string $content ): string {
		if ( ! preg_match( '/<h1\b[^>]*>(.*?)<\/h1>/is', $content, $match ) ) {
			return '';
		}
		return self::decode_title_entities( (string) $match[1] );
	}

	/**
	 * First H1, or first H2/H3 when no H1 (common in block editor).
	 */
	public static function extract_primary_heading_text( string $content ): string {
		$h1 = self::extract_first_h1_text( $content );
		if ( '' !== $h1 ) {
			return $h1;
		}
		if ( preg_match( '/<h[2-3]\b[^>]*>(.*?)<\/h[2-3]>/is', $content, $match ) ) {
			return self::decode_title_entities( (string) $match[1] );
		}
		return '';
	}

	/**
	 * Decode HTML entities so title length matches what visitors and SERPs display.
	 */
	public static function decode_title_entities( string $title ): string {
		$title = trim( wp_strip_all_tags( $title ) );
		if ( '' === $title ) {
			return '';
		}

		if ( function_exists( 'wp_specialchars_decode' ) ) {
			$title = wp_specialchars_decode( $title, ENT_QUOTES );
		}

		$decoded = html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( is_string( $decoded ) ? $decoded : $title );
	}

	/**
	 * Visible character length after entity decode (matches SERP / browser display).
	 */
	public static function title_char_length( string $title ): int {
		$title = self::decode_title_entities( $title );
		if ( '' === $title ) {
			return 0;
		}

		return mb_strlen( $title );
	}

	/**
	 * Same word counting as title validation.
	 */
	public static function count_title_words( string $title ): int {
		return self::count_title_words_internal( $title );
	}

	private static function count_title_words_internal( string $title ): int {
		$title = self::decode_title_entities( $title );
		if ( '' === $title ) {
			return 0;
		}
		$parts = preg_split( '/\s+/u', $title, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) || empty( $parts ) ) {
			$parts = preg_split( '/\s+/', $title, -1, PREG_SPLIT_NO_EMPTY );
		}
		return is_array( $parts ) ? count( $parts ) : 0;
	}

	public static function title_is_generic( string $title ): bool {
		return self::is_generic_title( $title );
	}

	private static function is_generic_title( string $title ): bool {
		$normalized = strtolower( self::decode_title_entities( $title ) );
		$normalized = preg_replace( '/[^\p{L}\p{N}\s]/u', '', $normalized );
		$normalized = is_string( $normalized ) ? trim( preg_replace( '/\s+/', ' ', $normalized ) ) : '';

		if ( '' === $normalized ) {
			return true;
		}

		$generic = array(
			'home',
			'blog',
			'untitled',
			'services',
			'about',
			'contact',
			'page',
			'post',
			'news',
			'articles',
			'events',
			'new page',
			'draft',
			'sample page',
		);

		if ( in_array( $normalized, $generic, true ) ) {
			return true;
		}

		return self::count_title_words_internal( $title ) < 2;
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private static function find_duplicate_title_post_id( string $title, int $post_id, array $settings ): int {
		$title = trim( $title );
		if ( '' === $title || $post_id <= 0 ) {
			return 0;
		}

		$post_types = is_array( $settings['post_types'] ?? null ) ? $settings['post_types'] : array( 'post', 'page' );
		$post_types = array_values( array_filter( array_map( 'sanitize_key', $post_types ) ) );
		if ( empty( $post_types ) ) {
			return 0;
		}

		$found = get_posts(
			array(
				'post_type'              => $post_types,
				'post_status'            => array( 'publish', 'future', 'private' ),
				'title'                  => $title,
				'posts_per_page'         => 5,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $found as $found_id ) {
			$found_id = (int) $found_id;
			if ( $found_id > 0 && $found_id !== $post_id ) {
				return $found_id;
			}
		}

		return 0;
	}

	public static function normalize_title_compare( string $text ): string {
		$text = strtolower( self::decode_title_entities( $text ) );
		$text = preg_replace( '/[^\p{L}\p{N}\s]/u', ' ', $text );
		$text = is_string( $text ) ? preg_replace( '/\s+/', ' ', $text ) : '';
		return trim( (string) $text );
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	public static function has_duplicate_title( string $title, int $post_id, array $settings ): bool {
		return self::find_duplicate_title_post_id( $title, $post_id, $settings ) > 0;
	}

	/**
	 * True when the title is still the page name or slug (e.g. "Blog", "Gcgu").
	 */
	public static function title_repeats_page_label( string $title, \WP_Post $post ): bool {
		$normalized = self::normalize_title_compare( $title );
		if ( '' === $normalized ) {
			return true;
		}
		$page_title = self::normalize_title_compare( get_the_title( $post ) );
		if ( $normalized === $page_title ) {
			return true;
		}
		$slug = str_replace( array( '-', '_' ), ' ', (string) $post->post_name );
		$slug_norm = self::normalize_title_compare( $slug );
		if ( $normalized === $slug_norm ) {
			return true;
		}
		if ( '' === $page_title && '' === $slug_norm ) {
			return false;
		}
		foreach ( array_filter( array( $page_title, $slug_norm ) ) as $label ) {
			if ( self::title_leads_with_page_label( $normalized, $label ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * True when the title is only the page label or "Label: …" / "Label - …".
	 */
	private static function title_leads_with_page_label( string $normalized_title, string $normalized_label ): bool {
		if ( '' === $normalized_label || strlen( $normalized_label ) < 2 ) {
			return false;
		}
		if ( $normalized_title === $normalized_label ) {
			return true;
		}
		$prefix = $normalized_label . ' ';
		if ( 0 !== strpos( $normalized_title, $prefix ) ) {
			return false;
		}
		$rest = trim( substr( $normalized_title, strlen( $prefix ) ) );
		if ( '' === $rest ) {
			return true;
		}
		return self::count_title_words_internal( $rest ) < 2;
	}

	/**
	 * Validation for title_generic rewrites: topic from content, not the page label.
	 *
	 * @param array<string, mixed> $settings
	 * @return string|null Error message or null if acceptable.
	 */
	public static function validate_generic_title_rewrite( string $title, int $post_id, \WP_Post $post, array $settings ): ?string {
		$title = trim( $title );
		if ( '' === $title ) {
			return __( 'Title cannot be empty.', 'boorsuc-seo' );
		}
		$max_len = (int) ( $settings['title_max_length'] ?? 60 );
		if ( self::title_char_length( $title ) > $max_len ) {
			return sprintf(
				/* translators: %d: max characters */
				__( 'Title is too long for search results (max %d characters). Shorten it or click Apply again after Generate.', 'boorsuc-seo' ),
				$max_len
			);
		}
		if ( self::title_repeats_page_label( $title, $post ) ) {
			return __( 'Title must describe the page content, not repeat the page name or slug.', 'boorsuc-seo' );
		}
		if ( self::is_generic_title( $title ) ) {
			return __( 'Title is still too generic. Use a specific topic from the page content.', 'boorsuc-seo' );
		}
		if ( self::find_duplicate_title_post_id( $title, $post_id, $settings ) > 0 ) {
			return __( 'Another page already uses this title. Choose a unique title.', 'boorsuc-seo' );
		}
		if ( self::title_char_length( $title ) < 12 || self::count_title_words_internal( $title ) < 3 ) {
			return __( 'Title is too short. Write a clear sentence about what this page offers.', 'boorsuc-seo' );
		}
		if ( Content_Extractor::looks_like_gibberish_phrase( $title ) ) {
			return __( 'Title contains random or placeholder text. Use a clear topic from the page content.', 'boorsuc-seo' );
		}
		if ( Content_Extractor::is_title_boilerplate( $title ) ) {
			return __( 'Title still reads like placeholder or template text. Use a specific topic from the page.', 'boorsuc-seo' );
		}
		return null;
	}

	/**
	 * @param array<string, mixed> $settings
	 * @return string|null Error message or null if acceptable.
	 */
	public static function validate_suggested_title( string $title, int $post_id, array $settings ): ?string {
		$title = trim( $title );
		if ( '' === $title ) {
			return __( 'Title cannot be empty.', 'boorsuc-seo' );
		}
		if ( self::is_generic_title( $title ) ) {
			return __( 'Title is still too generic. Use a specific topic.', 'boorsuc-seo' );
		}
		$dup = self::find_duplicate_title_post_id( $title, $post_id, $settings );
		if ( $dup > 0 ) {
			return __( 'Another page already uses this title. Choose a unique title.', 'boorsuc-seo' );
		}
		$min_len   = (int) ( $settings['title_min_length'] ?? 30 );
		$min_words = (int) ( $settings['title_min_words'] ?? 4 );
		if ( self::title_char_length( $title ) < $min_len || self::count_title_words_internal( $title ) < $min_words ) {
			return __( 'Title is still too short. Lead with the main topic and add more specific words.', 'boorsuc-seo' );
		}
		return null;
	}

	private static function titles_align( string $title, string $h1 ): bool {
		$a = self::normalize_title_compare( $title );
		$b = self::normalize_title_compare( $h1 );
		if ( '' === $a || '' === $b ) {
			return true;
		}
		if ( $a === $b ) {
			return true;
		}
		if ( false !== strpos( $a, $b ) || false !== strpos( $b, $a ) ) {
			return true;
		}
		$pct = 0.0;
		similar_text( $a, $b, $pct );
		return $pct >= 55.0;
	}

	/**
	 * @param string $content HTML content.
	 * @param \WP_Post $post Post object.
	 * @return array<int, array<string, mixed>>
	 */
	private static function analyze_headings( string $content, \WP_Post $post ): array {
		$issues = array();

		if ( '' === trim( $content ) ) {
			return $issues;
		}

		$has_h1 = (bool) preg_match( '/<h1\b[^>]*>/i', $content );
		$levels = array();

		if ( preg_match_all( '/<h([1-6])\b[^>]*>/i', $content, $matches ) ) {
			foreach ( $matches[1] as $level ) {
				$levels[] = (int) $level;
			}
		}

		/*
		 * Many themes output the page title as the primary H1 outside post_content
		 * (for example .page-header .entry-title). If the post has a real title,
		 * avoid false positives for missing_h1 in content-only audits.
		 */
		$has_theme_level_h1 = '' !== trim( (string) get_the_title( $post ) );

		if ( ! $has_h1 && ! empty( $levels ) && ! $has_theme_level_h1 ) {
			$issues[] = self::issue(
				'missing_h1',
				'warning',
				__( 'No H1 found in content (page title may be the only H1).', 'boorsuc-seo' )
			);
		}

		if ( empty( $levels ) && '' !== trim( wp_strip_all_tags( $content ) ) ) {
			$issues[] = self::issue(
				'no_headings',
				'info',
				__( 'No heading tags (H2–H6) in content.', 'boorsuc-seo' )
			);
		}

		$prev = 0;
		foreach ( $levels as $level ) {
			if ( $prev > 0 && $level > $prev + 1 ) {
				$issues[] = self::issue(
					'heading_skip',
					'warning',
					sprintf(
						/* translators: 1: previous level, 2: current level */
						__( 'Skipped heading level (H%1$d followed by H%2$d).', 'boorsuc-seo' ),
						$prev,
						$level
					)
				);
				break;
			}
			$prev = $level;
		}

		return $issues;
	}

	/**
	 * @param string $content HTML content.
	 * @return array<int, array<string, mixed>>
	 */
	private static function analyze_internal_links( string $content ): array {
		$issues = array();
		$home   = home_url( '/' );
		$count  = 0;

		if ( preg_match_all( '/href=["\']([^"\']+)["\']/i', $content, $matches ) ) {
			foreach ( $matches[1] as $href ) {
				$href = trim( $href );
				if ( str_starts_with( $href, '/' ) || str_starts_with( $href, $home ) ) {
					++$count;
				}
			}
		}

		$words = Content_Extractor::word_count( $content );
		if ( $words > 400 && 0 === $count ) {
			$issues[] = self::issue(
				'no_internal_links',
				'info',
				__( 'No internal links detected in content.', 'boorsuc-seo' )
			);
		}

		return $issues;
	}

	/**
	 * @param string               $code     Machine-readable code.
	 * @param string               $severity error|warning|info.
	 * @param string               $message  Human-readable message.
	 * @param array<string, mixed> $meta     Optional metadata.
	 * @return array<string, mixed>
	 */
	private static function issue( string $code, string $severity, string $message, array $meta = array() ): array {
		return array(
			'code'     => $code,
			'severity' => $severity,
			'message'  => $message,
			'meta'     => $meta,
		);
	}
}
