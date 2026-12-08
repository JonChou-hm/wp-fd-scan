<?php
/**
 * Extract human-readable text and HTML from posts (blocks, ACF, builders).
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Content_Extractor {

	/** Max plain text kept for audits (prevents OOM on huge ACF/Elementor fields). */
	public const MAX_AUDIT_TEXT_CHARS = 200000;

	/** Max HTML kept for heading/link checks during audits. */
	public const MAX_AUDIT_HTML_CHARS = 400000;

	/** Max length of a single string collected from field trees. */
	private const MAX_FIELD_STRING_CHARS = 50000;

	/** @var array<int, string> */
	private static array $html_cache = array();

	/** @var array<int, string> */
	private static array $text_cache = array();

	/** @var array<int, true> */
	private static array $html_in_progress = array();

	/** @var array<int, true> */
	private static array $text_in_progress = array();

	/** Allow the_content / render_block (e.g. single-post AI); batched audits keep this false. */
	private static bool $allow_heavy_render = false;

	/** Site-wide audit: skip expensive ACF get_fields() and use block/meta paths only. */
	private static bool $audit_mode = false;

	/** Skip parsing Elementor JSON larger than this (bytes). */
	private const MAX_ELEMENTOR_JSON_BYTES = 524288;

	/**
	 * Enable full block rendering for one request (AI suggest on ACF/Elementor pages).
	 */
	public static function enable_heavy_render(): void {
		self::$allow_heavy_render = true;
	}

	public static function disable_heavy_render(): void {
		self::$allow_heavy_render = false;
	}

	public static function enable_audit_mode(): void {
		self::$audit_mode           = true;
		self::$allow_heavy_render    = false;
	}

	public static function disable_audit_mode(): void {
		self::$audit_mode = false;
	}

	public static function is_audit_mode(): bool {
		return self::$audit_mode;
	}

	/**
	 * Clear per-post caches (call after auditing a post in long batches).
	 */
	public static function clear_post_cache( int $post_id ): void {
		if ( $post_id <= 0 ) {
			return;
		}

		unset(
			self::$html_cache[ $post_id ],
			self::$text_cache[ $post_id ],
			self::$html_in_progress[ $post_id ],
			self::$text_in_progress[ $post_id ]
		);
	}

	/**
	 * Skip full front-end render unless AI explicitly enabled heavy mode.
	 */
	private static function should_skip_heavy_render(): bool {
		return ! self::$allow_heavy_render;
	}

	/**
	 * Bound strings used during audits (word count, thin content, rules).
	 */
	public static function cap_for_audit_text( string $text ): string {
		$max = self::$audit_mode ? 80000 : self::MAX_AUDIT_TEXT_CHARS;

		return self::truncate_chars( $text, $max );
	}

	/**
	 * Bound HTML used during audits (headings, links, images).
	 */
	public static function cap_for_audit_html( string $html ): string {
		$max = self::$audit_mode ? 160000 : self::MAX_AUDIT_HTML_CHARS;

		return self::truncate_chars( $html, $max );
	}

	/**
	 * Run callback and discard anything echoed (keeps return value).
	 * Prevents plugin renders from breaking admin-ajax JSON responses.
	 *
	 * @param callable(): mixed $callback
	 * @return mixed
	 */
	private static function with_silenced_output( callable $callback ) {
		ob_start();

		try {
			return $callback();
		} finally {
			ob_end_clean();
		}
	}

	/**
	 * Plain text for audits, AI summaries, and word counts.
	 */
	public static function extract_text_for_post( \WP_Post $post ): string {
		$post_id = (int) $post->ID;
		if ( $post_id > 0 && isset( self::$text_cache[ $post_id ] ) ) {
			return self::$text_cache[ $post_id ];
		}

		if ( $post_id > 0 && ! empty( self::$text_in_progress[ $post_id ] ) ) {
			return '';
		}

		if ( $post_id > 0 ) {
			self::$text_in_progress[ $post_id ] = true;
		}

		try {
			$text = self::build_text_for_post( $post );
			$text = self::normalize_whitespace( $text );

			$text = self::sanitize_for_context( $text );
			$text = self::cap_for_audit_text( $text );

			if ( $post_id > 0 ) {
				self::$text_cache[ $post_id ] = $text;
			}

			return $text;
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( 'Boorsuc SEO extract_text post ' . $post_id . ': ' . $e->getMessage() );
			}

			return '';
		} finally {
			if ( $post_id > 0 ) {
				unset( self::$text_in_progress[ $post_id ] );
			}
		}
	}

	/**
	 * Rendered HTML for heading/link/image checks.
	 */
	public static function extract_html_for_post( \WP_Post $post ): string {
		$post_id = (int) $post->ID;
		if ( $post_id > 0 && isset( self::$html_cache[ $post_id ] ) ) {
			return self::$html_cache[ $post_id ];
		}

		if ( $post_id > 0 && ! empty( self::$html_in_progress[ $post_id ] ) ) {
			return '';
		}

		if ( $post_id > 0 ) {
			self::$html_in_progress[ $post_id ] = true;
		}

		try {
			$html = self::build_html_for_post( $post );
			$html = is_string( $html ) ? trim( $html ) : '';
			$html = self::cap_for_audit_html( $html );

			if ( $post_id > 0 ) {
				self::$html_cache[ $post_id ] = $html;
			}

			return $html;
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( 'Boorsuc SEO extract_html post ' . $post_id . ': ' . $e->getMessage() );
			}

			return '';
		} finally {
			if ( $post_id > 0 ) {
				unset( self::$html_in_progress[ $post_id ] );
			}
		}
	}

	public static function word_count( string $text ): int {
		$text = self::cap_for_audit_text( self::normalize_whitespace( wp_strip_all_tags( $text ) ) );
		if ( '' === $text ) {
			return 0;
		}

		$byte_len = strlen( $text );
		// Avoid preg_split on multi‑MB strings (OOM on 128M hosts).
		if ( $byte_len > 120000 ) {
			return (int) min( 50000, (int) round( $byte_len / 6 ) );
		}

		$parts = preg_split( '/\s+/u', $text, 50001, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) || empty( $parts ) ) {
			$parts = preg_split( '/\s+/', $text, 50001, PREG_SPLIT_NO_EMPTY );
		}

		if ( ! is_array( $parts ) ) {
			return 0;
		}

		if ( count( $parts ) >= 50000 ) {
			return 50000;
		}

		return count( $parts );
	}

	public static function word_count_for_post( \WP_Post $post ): int {
		return self::word_count( self::extract_text_for_post( $post ) );
	}

	/**
	 * @param string $content Raw post_content.
	 */
	public static function extract_text_from_content( string $content ): string {
		if ( function_exists( 'parse_blocks' ) && function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
			$from_blocks = self::collect_text_from_blocks( parse_blocks( $content ) );
			$from_blocks = self::normalize_whitespace( $from_blocks );
			if ( self::is_meaningful_text( $from_blocks ) ) {
				return $from_blocks;
			}
		}

		$stripped = self::strip_block_comments( $content );
		$text     = self::normalize_whitespace( wp_strip_all_tags( $stripped ) );
		if ( self::is_meaningful_text( $text ) ) {
			return $text;
		}

		if ( self::content_looks_like_wpbakery( $content ) ) {
			$from_vc = self::normalize_whitespace(
				wp_strip_all_tags(
					(string) self::with_silenced_output(
						static function () use ( $content ): string {
							return do_shortcode( $content );
						}
					)
				)
			);
			if ( self::is_meaningful_text( $from_vc ) ) {
				return $from_vc;
			}
		}

		return self::normalize_whitespace( wp_strip_all_tags( self::strip_block_comments( $content ) ) );
	}

	private static function strip_block_comments( string $content ): string {
		$stripped = preg_replace( '/<!--[\s\S]*?-->/', ' ', $content );
		return is_string( $stripped ) ? $stripped : $content;
	}

	private static function build_text_for_post( \WP_Post $post ): string {
		$from_elementor = self::extract_text_from_elementor( $post );
		if ( self::is_meaningful_text( $from_elementor ) ) {
			return $from_elementor;
		}

		$content = (string) $post->post_content;

		$from_wpbakery = self::extract_text_from_wpbakery( $content );
		if ( self::is_meaningful_text( $from_wpbakery ) ) {
			return $from_wpbakery;
		}

		$from_acf = self::extract_text_from_acf_fields( (int) $post->ID );
		if ( self::is_meaningful_text( $from_acf ) ) {
			return $from_acf;
		}

		$from_content = self::extract_text_from_content( $content );
		if ( self::is_meaningful_text( $from_content ) ) {
			return $from_content;
		}

		$excerpt = trim( wp_strip_all_tags( (string) $post->post_excerpt ) );
		if ( self::is_meaningful_text( $excerpt ) ) {
			return $excerpt;
		}

		if ( ! self::should_skip_heavy_render() ) {
			$rendered = self::extract_html_for_post( $post );
			if ( '' !== $rendered ) {
				$from_rendered = self::normalize_whitespace( wp_strip_all_tags( $rendered ) );
				if ( self::is_meaningful_text( $from_rendered ) ) {
					return $from_rendered;
				}
			}
		}

		return '';
	}

	/**
	 * Post-level ACF field groups (flexible content, page settings, etc.).
	 */
	private static function extract_text_from_acf_fields( int $post_id ): string {
		if ( $post_id <= 0 || ! function_exists( 'get_fields' ) ) {
			return '';
		}

		// get_fields() can load hundreds of MB on flexible-content pages; audits use block data only.
		if ( self::$audit_mode ) {
			return '';
		}

		$fields = get_fields( $post_id, false );
		if ( ! is_array( $fields ) || empty( $fields ) ) {
			return '';
		}

		$parts = array();
		self::collect_strings_from_array( $fields, $parts );

		$text = self::normalize_whitespace( implode( ' ', $parts ) );
		if ( self::is_block_metadata_garbage( $text ) ) {
			return '';
		}

		return $text;
	}

	/**
	 * ACF copy for titles: prefer longer, descriptive field values over labels.
	 */
	private static function extract_acf_snippet_for_title( int $post_id ): string {
		if ( $post_id <= 0 || ! function_exists( 'get_fields' ) ) {
			return '';
		}

		if ( self::$audit_mode ) {
			return '';
		}

		$fields = get_fields( $post_id, false );
		if ( ! is_array( $fields ) || empty( $fields ) ) {
			return '';
		}

		$parts = array();
		self::collect_strings_from_array( $fields, $parts );
		if ( empty( $parts ) ) {
			return '';
		}

		usort(
			$parts,
			static function ( string $a, string $b ): int {
				return strlen( $b ) <=> strlen( $a );
			}
		);

		$chosen = array();
		$seen   = array();
		foreach ( $parts as $part ) {
			$part = self::sanitize_title_source_text( $part );
			if ( '' === $part || self::is_title_boilerplate( $part ) || self::looks_like_gibberish_phrase( $part ) ) {
				continue;
			}
			if ( self::word_count( $part ) < 4 ) {
				continue;
			}
			$key = strtolower( substr( $part, 0, 40 ) );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ]     = true;
			$chosen[]         = $part;
			if ( count( $chosen ) >= 3 ) {
				break;
			}
		}

		return self::normalize_whitespace( implode( ' ', $chosen ) );
	}

	private static function build_html_for_post( \WP_Post $post ): string {
		$post_id = (int) $post->ID;
		$content = (string) $post->post_content;

		$from_blocks = self::extract_html_from_content( $content );
		if ( '' !== trim( wp_strip_all_tags( $from_blocks ) ) ) {
			return $from_blocks;
		}

		if ( $post_id > 0 && self::post_uses_elementor( $post_id ) ) {
			$from_elementor = self::extract_html_from_elementor( $post_id );
			if ( '' !== trim( wp_strip_all_tags( $from_elementor ) ) ) {
				return $from_elementor;
			}
		}

		if ( self::should_skip_heavy_render() ) {
			return '';
		}

		if ( $post_id > 0 && self::post_uses_elementor( $post_id ) ) {
			$html = self::render_elementor_html( $post_id );
			if ( '' !== trim( $html ) ) {
				return $html;
			}
		}

		if ( self::content_looks_like_wpbakery( $content ) ) {
			$html = (string) self::with_silenced_output(
				static function () use ( $content ): string {
					return do_shortcode( $content );
				}
			);
			if ( '' !== trim( wp_strip_all_tags( $html ) ) ) {
				return $html;
			}
		}

		return self::render_post_content( $post );
	}

	/**
	 * HTML for heading/link checks on Elementor pages (whitelist + optional render).
	 */
	private static function extract_html_from_elementor( int $post_id ): string {
		$parts = array();
		$data  = self::load_elementor_data( $post_id );
		if ( is_array( $data ) && ! empty( $data ) ) {
			self::collect_elementor_html_fragments( $data, $parts );
		}

		$html = trim( implode( "\n", $parts ) );
		if ( '' !== trim( wp_strip_all_tags( $html ) ) ) {
			return $html;
		}

		if ( ! self::should_skip_heavy_render() ) {
			return self::render_elementor_html( $post_id );
		}

		return '';
	}

	/**
	 * Strip Elementor/ACF noise tokens before titles, meta, and AI context.
	 */
	public static function sanitize_for_context( string $text ): string {
		$text = self::normalize_whitespace( wp_strip_all_tags( $text ) );
		if ( '' === $text ) {
			return '';
		}

		$text = preg_replace( '/\bclasses\s+e-[a-f0-9]{5,}\b/iu', ' ', $text );
		$text = preg_replace( '/\be-[a-f0-9]{5,}\b/iu', ' ', $text );
		$text = preg_replace( '/\b(?:html-v\d+|html|v\d+|string)\b/iu', ' ', $text );
		$text = preg_replace( '/\bclasses\b/iu', ' ', $text );

		$words = preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( is_array( $words ) ) {
			$words = array_values(
				array_filter(
					$words,
					static function ( $word ): bool {
						return ! self::looks_like_elementor_token( (string) $word );
					}
				)
			);
			$text = implode( ' ', $words );
		}

		return self::normalize_whitespace( $text );
	}

	/**
	 * Curated text for title suggestions (skips noise, boilerplate, and duplicate ACF dumps).
	 */
	public static function extract_text_for_title( \WP_Post $post ): string {
		$sources = array();

		$html = self::extract_html_for_post( $post );
		if ( '' !== $html && class_exists( Audit_Rules::class ) ) {
			$heading = Audit_Rules::extract_primary_heading_text( $html );
			$heading = self::sanitize_title_source_text( $heading, $post );
			if ( '' !== $heading && ! Audit_Rules::title_is_generic( $heading ) && ! self::looks_like_gibberish_phrase( $heading ) ) {
				$sources[] = $heading;
			}
		}

		$from_acf = self::extract_acf_snippet_for_title( (int) $post->ID );
		if ( self::is_meaningful_text( $from_acf ) ) {
			$sources[] = $from_acf;
		}

		$from_content = self::extract_text_from_content( (string) $post->post_content );
		$from_content = self::sanitize_title_source_text( $from_content, $post );
		if ( self::is_meaningful_text( $from_content ) && ! self::looks_like_gibberish_phrase( substr( $from_content, 0, 40 ) ) ) {
			$sources[] = $from_content;
		}

		$excerpt = self::sanitize_title_source_text( trim( wp_strip_all_tags( (string) $post->post_excerpt ) ), $post );
		if ( self::is_meaningful_text( $excerpt ) ) {
			$sources[] = $excerpt;
		}

		if ( empty( $sources ) ) {
			$sources[] = self::sanitize_title_source_text( self::extract_text_for_post( $post ), $post );
		}

		$passage = self::build_title_focused_passage( implode( "\n", $sources ), $post );
		if ( self::title_passage_needs_render_fallback( $passage ) && ! self::should_skip_heavy_render() ) {
			$rendered = self::sanitize_title_source_text(
				self::normalize_whitespace( wp_strip_all_tags( self::render_post_content( $post ) ) ),
				$post
			);
			if ( self::is_meaningful_text( $rendered ) ) {
				$rendered_passage = self::build_title_focused_passage( $rendered, $post );
				if ( self::word_count( $rendered_passage ) > self::word_count( $passage ) ) {
					return $rendered_passage;
				}
			}
		}

		return $passage;
	}

	private static function title_passage_needs_render_fallback( string $passage ): bool {
		$passage = trim( $passage );
		if ( '' === $passage || self::word_count( $passage ) < 8 ) {
			return true;
		}
		if ( self::looks_like_gibberish_phrase( substr( $passage, 0, 48 ) ) || self::is_title_boilerplate( substr( $passage, 0, 120 ) ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Remove gibberish tokens, boilerplate, URLs, and admin UI noise from title context.
	 */
	public static function sanitize_title_source_text( string $text, ?\WP_Post $post = null ): string {
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/\bu003c\/?[a-z0-9]+\b/iu', ' ', $text );
		$text = preg_replace( '/[^\P{L}\P{N}\s.,;:!?\'"()\-–—]/u', ' ', (string) $text );
		$text = self::sanitize_for_context( $text );
		if ( '' === $text ) {
			return '';
		}

		$text = preg_replace( '#\bhttps?://\S+#iu', ' ', $text );
		$text = preg_replace( '#\bwww\.\S+#iu', ' ', (string) $text );
		$text = preg_replace( '/#[0-9a-f]{3,8}\b/i', ' ', (string) $text );
		$text = preg_replace( '/\b\d+(?:px|em|rem|%)\b/i', ' ', (string) $text );
		$text = preg_replace( '/\b(?:write title|center large|black full)\b/i', ' ', (string) $text );
		$text = preg_replace( '/\bh[1-6]\b/i', ' ', (string) $text );

		$words = preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $words ) ) {
			return '';
		}

		$clean = array();
		foreach ( $words as $word ) {
			$word = trim( (string) $word, ".,;:!?\"'()[]" );
			if ( '' === $word ) {
				continue;
			}
			if ( self::looks_like_gibberish_word( $word ) ) {
				continue;
			}
			if ( preg_match( '/^\d+$/', $word ) ) {
				continue;
			}
			if ( preg_match( '/^(?:card|slider)\s*\d*$/i', $word ) ) {
				continue;
			}
			$clean[] = $word;
		}

		$text = self::normalize_whitespace( implode( ' ', $clean ) );

		if ( $post instanceof \WP_Post ) {
			$label = Audit_Rules::normalize_title_compare( get_the_title( $post ) );
			if ( '' !== $label && Audit_Rules::title_is_generic( get_the_title( $post ) ) ) {
				$pattern = '/\b' . preg_quote( $label, '/' ) . '\b/iu';
				$text    = preg_replace( $pattern, ' ', $text );
				$text    = self::normalize_whitespace( (string) $text );
			}
		}

		return self::normalize_whitespace( (string) $text );
	}

	/**
	 * Pick the best unique sentences for title/AI context (max ~700 chars).
	 */
	public static function build_title_focused_passage( string $text, ?\WP_Post $post = null ): string {
		$text = self::sanitize_title_source_text( $text, $post );
		if ( '' === $text ) {
			return '';
		}

		$sentences = preg_split( '/(?<=[.!?])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $sentences ) || count( $sentences ) < 2 ) {
			$sentences = preg_split( '/\n+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		}
		if ( ! is_array( $sentences ) || empty( $sentences ) ) {
			$sentences = array( $text );
		}

		$scored = array();
		foreach ( $sentences as $sentence ) {
			$sentence = trim( (string) $sentence );
			if ( '' === $sentence ) {
				continue;
			}
			$score = self::score_sentence_for_title( $sentence, $post );
			if ( $score <= 0 ) {
				continue;
			}
			$scored[] = array(
				'sentence' => $sentence,
				'score'    => $score,
			);
		}

		if ( empty( $scored ) ) {
			return self::truncate_chars( self::best_title_word_window( $text, $post ), 700 );
		}

		usort(
			$scored,
			static function ( array $a, array $b ): int {
				return $b['score'] <=> $a['score'];
			}
		);

		$chosen = array();
		$seen   = array();
		$length = 0;
		foreach ( $scored as $row ) {
			$sentence = (string) $row['sentence'];
			$key      = strtolower( preg_replace( '/\s+/', ' ', substr( $sentence, 0, 48 ) ) );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$chosen[]     = $sentence;
			$length      += strlen( $sentence ) + 1;
			if ( $length >= 700 || count( $chosen ) >= 4 ) {
				break;
			}
		}

		return self::truncate_chars( implode( ' ', $chosen ), 900 );
	}

	/**
	 * Best single sentence for a content-derived title.
	 */
	public static function best_sentence_for_title( string $text, ?\WP_Post $post = null ): string {
		$passage = self::build_title_focused_passage( $text, $post );
		if ( '' === $passage ) {
			return '';
		}

		$sentences = preg_split( '/(?<=[.!?])\s+/u', $passage, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $sentences ) || empty( $sentences ) ) {
			return self::truncate_chars( $passage, 120 );
		}

		$best    = '';
		$best_sc = -1;
		foreach ( $sentences as $sentence ) {
			$sentence = trim( (string) $sentence );
			$score    = self::score_sentence_for_title( $sentence, $post );
			if ( $score > $best_sc ) {
				$best_sc = $score;
				$best    = $sentence;
			}
		}

		return trim( $best, " \t\n\r\0\x0B." );
	}

	public static function looks_like_gibberish_word( string $word ): bool {
		$word = trim( $word, ".,;:!?\"'()[]" );
		if ( '' === $word ) {
			return true;
		}

		$letters = preg_replace( '/[^\p{L}]/u', '', $word );
		if ( ! is_string( $letters ) || strlen( $letters ) < 6 ) {
			return false;
		}

		if ( preg_match( '/^\d+$/', $letters ) ) {
			return false;
		}

		if ( ! preg_match( '/[aeiouy]/iu', $letters ) ) {
			return true;
		}

		if ( preg_match( '/[bcdfghjklmnpqrstvwxyz]{6,}/iu', $letters ) ) {
			return true;
		}

		$vowels = preg_match_all( '/[aeiouy]/iu', $letters );
		$ratio  = is_int( $vowels ) ? $vowels / max( 1, strlen( $letters ) ) : 0;
		if ( strlen( $letters ) >= 10 && $ratio < 0.15 ) {
			return true;
		}

		return false;
	}

	public static function looks_like_gibberish_phrase( string $text ): bool {
		$words = preg_split( '/\s+/u', self::normalize_whitespace( $text ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $words ) || empty( $words ) ) {
			return false;
		}

		$gibberish = 0;
		foreach ( $words as $word ) {
			if ( self::looks_like_gibberish_word( (string) $word ) ) {
				++$gibberish;
			}
		}

		return $gibberish > 0 && $gibberish >= (int) ceil( count( $words ) / 2 );
	}

	public static function is_title_boilerplate( string $sentence ): bool {
		$lower = strtolower( self::normalize_whitespace( $sentence ) );
		if ( '' === $lower ) {
			return true;
		}

		$needles = array(
			'this is an example page',
			'different from a blog post',
			'most people start with an about page',
			'might say something like this',
			'potential site visitors',
			'build with an ai agent',
			'your project uses node',
			'agent runners work best',
			'learn how to update your node',
			'check out the full announcement',
			'netlify support forums',
			'node version deprecation',
			'read more to',
		);

		foreach ( $needles as $needle ) {
			if ( str_contains( $lower, $needle ) ) {
				return true;
			}
		}

		if ( preg_match( '/\b(?:card|slider)\s*\d+\b/i', $lower ) ) {
			return true;
		}

		if ( preg_match( '/\bthis is an example page\b/i', $lower ) ) {
			return true;
		}

		if ( preg_match( '/\bread more\b/i', $lower ) ) {
			return true;
		}

		if ( preg_match( '/\bvar:preset\|/i', $lower ) ) {
			return true;
		}

		return false;
	}

	/**
	 * @param \WP_Post|null $post
	 */
	public static function score_sentence_for_title( string $sentence, ?\WP_Post $post = null ): int {
		$sentence = self::sanitize_title_source_text( $sentence, $post );
		if ( '' === $sentence ) {
			return -100;
		}

		if ( self::looks_like_gibberish_phrase( $sentence ) || self::is_title_boilerplate( $sentence ) ) {
			return -50;
		}

		if ( preg_match( '#https?://#i', $sentence ) ) {
			return -30;
		}

		$words = self::word_count( $sentence );
		if ( $words < 4 ) {
			return -10;
		}

		if ( preg_match( '/\b(?:title|h[1-6]|px|#[0-9a-f]{3,8})\b/i', $sentence ) ) {
			return -20;
		}

		$score = min( 40, $words * 3 );
		$len   = function_exists( 'mb_strlen' ) ? mb_strlen( $sentence ) : strlen( $sentence );
		if ( $len >= 40 && $len <= 160 ) {
			$score += 15;
		}
		if ( $len > 220 ) {
			$score -= 10;
		}

		if ( preg_match( '/\b(?:leading|professional|guide|workflow|marketing|fitness|real estate|agribusiness|streamline)\b/i', $sentence ) ) {
			$score += 12;
		}

		if ( preg_match( '/\bwe are\b/i', $sentence ) && preg_match( '/\b(?:leading|building|provide|help|offer)\b/i', $sentence ) ) {
			$score += 20;
		}

		return $score;
	}

	/**
	 * @param \WP_Post|null $post
	 */
	private static function best_title_word_window( string $text, ?\WP_Post $post = null ): string {
		$words = preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $words ) || count( $words ) < 4 ) {
			return $text;
		}

		$best    = '';
		$best_sc = -1;
		$window  = 10;
		$max     = count( $words );

		for ( $i = 0; $i <= $max - 4; $i++ ) {
			$start = $i;
			if ( isset( $words[ $i - 1 ], $words[ $i ] ) && 'we' === strtolower( (string) $words[ $i - 1 ] ) && 'are' === strtolower( (string) $words[ $i ] ) ) {
				$start = $i - 1;
			}
			$chunk = implode( ' ', array_slice( $words, $start, $window ) );
			$score = self::score_sentence_for_title( $chunk, $post );
			if ( $score > $best_sc ) {
				$best_sc = $score;
				$best    = $chunk;
			}
		}

		return '' !== $best ? $best : implode( ' ', array_slice( $words, 0, min( 12, $max ) ) );
	}

	private static function truncate_chars( string $text, int $max ): string {
		$text = trim( $text );
		if ( '' === $text || $max <= 0 ) {
			return '';
		}
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $text ) <= $max ) {
				return $text;
			}
			return rtrim( mb_substr( $text, 0, $max ) );
		}
		if ( strlen( $text ) <= $max ) {
			return $text;
		}
		return rtrim( substr( $text, 0, $max ) );
	}

	/**
	 * Whether a token is Elementor/CSS noise, not human copy.
	 */
	public static function looks_like_elementor_token( string $text ): bool {
		$text = trim( $text );
		if ( '' === $text ) {
			return true;
		}

		if ( preg_match( '/^e-[a-f0-9]{5,}$/i', $text ) ) {
			return true;
		}

		if ( in_array( strtolower( $text ), array( 'classes', 'html', 'string', 'v3', 'v2', 'v1', 'elementor' ), true ) ) {
			return true;
		}

		if ( preg_match( '/^(?:html-)?v\d+$/i', $text ) ) {
			return true;
		}

		return false;
	}

	/**
	 * HTML from block innerHTML and ACF field markup (no the_content).
	 */
	private static function extract_html_from_content( string $content ): string {
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'has_blocks' ) || ! has_blocks( $content ) ) {
			return '';
		}

		return self::collect_html_from_blocks( parse_blocks( $content ) );
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks
	 */
	private static function collect_html_from_blocks( array $blocks ): string {
		$parts = array();

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$chunk = self::collect_html_from_single_block( $block );
			if ( '' !== $chunk ) {
				$parts[] = $chunk;
			}
		}

		return trim( implode( "\n", $parts ) );
	}

	/**
	 * @param array<string, mixed> $block
	 */
	private static function collect_html_from_single_block( array $block ): string {
		$parts = array();

		if ( ! empty( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ) {
			$parts[] = $block['innerHTML'];
		}

		if ( ! empty( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
			foreach ( $block['innerContent'] as $chunk ) {
				if ( is_string( $chunk ) && str_contains( $chunk, '<' ) ) {
					$parts[] = $chunk;
				}
			}
		}

		$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
		if ( ! empty( $attrs['data'] ) && is_array( $attrs['data'] ) ) {
			self::collect_html_markup_from_array( $attrs['data'], $parts );
		}

		if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			$nested = self::collect_html_from_blocks( $block['innerBlocks'] );
			if ( '' !== $nested ) {
				$parts[] = $nested;
			}
		}

		return trim( implode( "\n", $parts ) );
	}

	/**
	 * @param array<string, mixed> $data
	 * @param string[]             $parts
	 */
	private static function collect_html_markup_from_array( array $data, array &$parts, int $depth = 0 ): void {
		if ( $depth > 12 ) {
			return;
		}

		foreach ( $data as $value ) {
			if ( is_string( $value ) && str_contains( $value, '<' ) ) {
				if ( strlen( $value ) > self::MAX_FIELD_STRING_CHARS ) {
					$value = self::truncate_chars( $value, self::MAX_FIELD_STRING_CHARS );
				}
				$parts[] = $value;
				continue;
			}

			if ( is_array( $value ) ) {
				self::collect_html_markup_from_array( $value, $parts, $depth + 1 );
			}
		}
	}

	private static function render_post_content( \WP_Post $post ): string {
		$content = (string) $post->post_content;
		if ( '' === trim( $content ) ) {
			return '';
		}

		$rendered = self::with_silenced_output(
			static function () use ( $post, $content ): string {
				$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				setup_postdata( $post );
				$html = apply_filters( 'the_content', $content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- intentional use of core content filter for rendering.
				wp_reset_postdata();

				return is_string( $html ) ? $html : '';
			}
		);

		return is_string( $rendered ) ? $rendered : '';
	}

	private static function post_uses_elementor( int $post_id ): bool {
		if ( $post_id <= 0 ) {
			return false;
		}

		$edit_mode = get_post_meta( $post_id, '_elementor_edit_mode', true );
		if ( 'builder' === $edit_mode ) {
			return true;
		}

		$data = get_post_meta( $post_id, '_elementor_data', true );
		return is_string( $data ) && '' !== trim( $data ) && '[' === trim( $data )[0];
	}

	private static function extract_text_from_elementor( \WP_Post $post ): string {
		if ( ! self::post_uses_elementor( (int) $post->ID ) ) {
			return '';
		}

		$post_id = (int) $post->ID;

		// Prefer rendered frontend HTML (accurate for AI titles / meta).
		if ( ! self::should_skip_heavy_render() ) {
			$html = self::render_elementor_html( $post_id );
			$text = self::sanitize_for_context( self::normalize_whitespace( wp_strip_all_tags( $html ) ) );
			if ( self::is_meaningful_text( $text ) ) {
				return $text;
			}
		}

		$data = self::load_elementor_data( $post_id );
		if ( is_array( $data ) && ! empty( $data ) ) {
			$parts = array();
			self::collect_elementor_whitelisted_text( $data, $parts );
			$text = self::sanitize_for_context( self::normalize_whitespace( implode( ' ', $parts ) ) );
			if ( self::is_meaningful_text( $text ) ) {
				return $text;
			}
		}

		return '';
	}

	/**
	 * @return array<int, array<string, mixed>>|null
	 */
	private static function load_elementor_data( int $post_id ): ?array {
		if ( $post_id <= 0 ) {
			return null;
		}

		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( is_string( $raw ) ) {
			if ( strlen( $raw ) > self::MAX_ELEMENTOR_JSON_BYTES ) {
				return array();
			}
			$decoded = json_decode( $raw, true );
			return is_array( $decoded ) ? $decoded : array();
		}

		return is_array( $raw ) ? $raw : array();
	}

	private static function render_elementor_html( int $post_id ): string {
		if ( $post_id <= 0 || ! did_action( 'elementor/loaded' ) ) {
			return '';
		}

		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return '';
		}

		$html = self::with_silenced_output(
			static function () use ( $post_id ): string {
				$plugin = \Elementor\Plugin::$instance;
				if ( ! isset( $plugin->frontend ) || ! is_object( $plugin->frontend ) ) {
					return '';
				}

				if ( method_exists( $plugin->frontend, 'get_builder_content_for_display' ) ) {
					$content = $plugin->frontend->get_builder_content_for_display( $post_id );
					return is_string( $content ) ? $content : '';
				}

				if ( method_exists( $plugin->frontend, 'get_builder_content' ) ) {
					$content = $plugin->frontend->get_builder_content( $post_id, true );
					return is_string( $content ) ? $content : '';
				}

				return '';
			}
		);

		return is_string( $html ) ? $html : '';
	}

	/**
	 * Widget-specific settings that contain visible copy (never walk all settings).
	 *
	 * @return array<string, string[]>
	 */
	private static function elementor_widget_text_keys(): array {
		return array(
			'heading'         => array( 'title' ),
			'text-editor'     => array( 'editor' ),
			'button'          => array( 'text' ),
			'icon-box'        => array( 'title_text', 'description_text' ),
			'icon-list'       => array( 'text' ),
			'testimonial'     => array( 'content', 'name', 'job', 'title' ),
			'accordion'       => array( 'title', 'tab_title', 'tab_content', 'text' ),
			'tabs'            => array( 'tab_title', 'tab_content', 'title' ),
			'toggle'          => array( 'tab_title', 'tab_content', 'title' ),
			'alert'           => array( 'alert_title', 'alert_description', 'title', 'description' ),
			'blockquote'      => array( 'blockquote_content' ),
			'call-to-action'  => array( 'title', 'description', 'button' ),
			'image-box'       => array( 'title_text', 'description_text' ),
			'price-table'     => array( 'heading', 'sub_heading', 'button_text' ),
			'counter'         => array( 'title', 'prefix', 'suffix' ),
			'progress'        => array( 'title', 'inner_text' ),
			'star-rating'     => array( 'title' ),
			'animated-headline' => array( 'before_text', 'highlighted_text', 'after_text' ),
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 * @param string[]                         $parts
	 */
	private static function collect_elementor_whitelisted_text( array $elements, array &$parts ): void {
		$widget_keys = self::elementor_widget_text_keys();

		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			$widget_type = (string) ( $element['widgetType'] ?? '' );
			$settings    = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();

			if ( '' !== $widget_type && isset( $widget_keys[ $widget_type ] ) ) {
				foreach ( $widget_keys[ $widget_type ] as $key ) {
					self::push_elementor_setting_text( $settings, $key, $parts );
				}
			}

			// Generic text-like keys on any widget (strict patterns only).
			foreach ( $settings as $key => $value ) {
				if ( ! is_string( $key ) || ! is_string( $value ) ) {
					continue;
				}
				if ( ! preg_match( '/^(title|editor|content|description|text|heading|subtitle|tab_|alert_)/i', $key ) ) {
					continue;
				}
				if ( self::should_skip_elementor_setting_key( $key ) ) {
					continue;
				}
				self::push_elementor_setting_value( $value, $parts );
			}

			$children = $element['elements'] ?? null;
			if ( is_array( $children ) && ! empty( $children ) ) {
				self::collect_elementor_whitelisted_text( $children, $parts );
			}
		}
	}

	/**
	 * @param array<string, mixed> $settings
	 * @param string[]             $parts
	 */
	private static function push_elementor_setting_text( array $settings, string $key, array &$parts ): void {
		if ( ! isset( $settings[ $key ] ) || ! is_string( $settings[ $key ] ) ) {
			return;
		}

		self::push_elementor_setting_value( (string) $settings[ $key ], $parts );
	}

	/**
	 * @param string[] $parts
	 */
	private static function push_elementor_setting_value( string $value, array &$parts ): void {
		$text = self::normalize_whitespace( wp_strip_all_tags( $value ) );
		if ( self::is_meaningful_fragment( $text ) && ! self::looks_like_elementor_token( $text ) ) {
			$parts[] = $text;
		}
	}

	private static function should_skip_elementor_setting_key( string $key ): bool {
		$key = strtolower( $key );
		return in_array(
			$key,
			array(
				'classes',
				'css_classes',
				'_css_classes',
				'custom_css_class',
				'link',
				'url',
				'href',
				'src',
				'icon',
				'__dynamic__',
				'_element_id',
				'html_tag',
			),
			true
		) || self::should_skip_array_key( $key );
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 * @param string[]                         $parts
	 */
	private static function collect_elementor_html_fragments( array $elements, array &$parts ): void {
		$widget_keys = self::elementor_widget_text_keys();

		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			$widget_type = (string) ( $element['widgetType'] ?? '' );
			$settings    = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();

			if ( 'heading' === $widget_type ) {
				$title = trim( (string) ( $settings['title'] ?? '' ) );
				$size  = (string) ( $settings['header_size'] ?? 'h2' );
				if ( '' !== $title && preg_match( '/^h[1-6]$/i', $size ) ) {
					$parts[] = '<' . strtolower( $size ) . '>' . esc_html( $title ) . '</' . strtolower( $size ) . '>';
				}
			}

			if ( '' !== $widget_type && isset( $widget_keys[ $widget_type ] ) ) {
				foreach ( $widget_keys[ $widget_type ] as $key ) {
					if ( ! isset( $settings[ $key ] ) || ! is_string( $settings[ $key ] ) ) {
						continue;
					}
					$raw = trim( $settings[ $key ] );
					if ( str_contains( $raw, '<' ) ) {
						$parts[] = $raw;
					}
				}
			}

			$children = $element['elements'] ?? null;
			if ( is_array( $children ) && ! empty( $children ) ) {
				self::collect_elementor_html_fragments( $children, $parts );
			}
		}
	}

	private static function content_looks_like_wpbakery( string $content ): bool {
		return (bool) preg_match( '/\[(?:\/?vc_)/i', $content );
	}

	private static function extract_text_from_wpbakery( string $content ): string {
		if ( ! self::content_looks_like_wpbakery( $content ) ) {
			return '';
		}

		$from_shortcodes = self::extract_text_from_wpbakery_shortcodes( $content );
		if ( self::is_meaningful_text( $from_shortcodes ) ) {
			return $from_shortcodes;
		}

		$html = (string) self::with_silenced_output(
			static function () use ( $content ): string {
				return do_shortcode( $content );
			}
		);

		return self::normalize_whitespace( wp_strip_all_tags( $html ) );
	}

	/**
	 * Read common WPBakery shortcode fields without rendering the full page.
	 */
	private static function extract_text_from_wpbakery_shortcodes( string $content ): string {
		$parts = array();

		if ( preg_match_all( '/\[vc_column_text[^\]]*\](.*?)\[\/vc_column_text\]/is', $content, $matches ) ) {
			foreach ( $matches[1] as $chunk ) {
				$text = self::normalize_whitespace( wp_strip_all_tags( (string) $chunk ) );
				if ( self::is_meaningful_fragment( $text ) ) {
					$parts[] = $text;
				}
			}
		}

		if ( preg_match_all( '/\[vc_custom_heading\b([^\]]*)\]/i', $content, $matches ) ) {
			foreach ( $matches[1] as $attrs ) {
				if ( preg_match( '/\btext\s*=\s*"([^"]*)"/i', (string) $attrs, $text_match ) ) {
					$text = self::normalize_whitespace( wp_strip_all_tags( html_entity_decode( $text_match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
					if ( self::is_meaningful_fragment( $text ) ) {
						$parts[] = $text;
					}
				}
			}
		}

		if ( preg_match_all( '/\[vc_single_image\b([^\]]*)\]/i', $content, $matches ) ) {
			foreach ( $matches[1] as $attrs ) {
				if ( preg_match( '/\btitle\s*=\s*"([^"]*)"/i', (string) $attrs, $title_match ) ) {
					$text = self::normalize_whitespace( wp_strip_all_tags( $title_match[1] ) );
					if ( self::is_meaningful_fragment( $text ) ) {
						$parts[] = $text;
					}
				}
			}
		}

		return self::normalize_whitespace( implode( ' ', array_filter( $parts ) ) );
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks
	 */
	private static function collect_text_from_blocks( array $blocks ): string {
		$parts = array();

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$block_parts = self::collect_text_from_single_block( $block );
			if ( '' !== $block_parts ) {
				$parts[] = $block_parts;
			}
		}

		$combined = trim( implode( ' ', array_filter( array_map( 'trim', $parts ) ) ) );
		if ( self::is_block_metadata_garbage( $combined ) ) {
			return '';
		}

		return $combined;
	}

	/**
	 * @param array<string, mixed> $block
	 */
	private static function collect_text_from_single_block( array $block ): string {
		$parts = array();
		$name  = (string) ( $block['blockName'] ?? '' );

		if ( ! empty( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ) {
			$chunk = self::normalize_whitespace( wp_strip_all_tags( $block['innerHTML'] ) );
			if ( self::is_meaningful_fragment( $chunk ) ) {
				$parts[] = $chunk;
			}
		}

		if ( ! empty( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
			foreach ( $block['innerContent'] as $chunk ) {
				if ( ! is_string( $chunk ) || '' === trim( $chunk ) || self::chunk_contains_block_metadata( $chunk ) ) {
					continue;
				}
				$text = self::normalize_whitespace( wp_strip_all_tags( $chunk ) );
				if ( self::is_meaningful_fragment( $text ) && ! self::is_block_metadata_garbage( $text ) ) {
					$parts[] = $text;
				}
			}
		}

		$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
		if ( ! empty( $attrs['data'] ) && is_array( $attrs['data'] ) ) {
			self::collect_strings_from_array( $attrs['data'], $parts );
		}

		self::collect_block_attrs_strings( $attrs, $parts );

		if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			$nested = self::collect_text_from_blocks( $block['innerBlocks'] );
			if ( '' !== $nested ) {
				$parts[] = $nested;
			}
		}

		$combined = trim( implode( ' ', array_filter( array_map( 'trim', $parts ) ) ) );
		if ( '' !== $combined && ! self::is_block_metadata_garbage( $combined ) ) {
			return $combined;
		}

		if ( '' !== $name && function_exists( 'render_block' ) && ! self::should_skip_heavy_render() ) {
			$rendered = self::with_silenced_output(
				static function () use ( $block ): string {
					$html = render_block( $block );
					return is_string( $html ) ? $html : '';
				}
			);
			if ( is_string( $rendered ) && '' !== trim( wp_strip_all_tags( $rendered ) ) ) {
				return self::normalize_whitespace( wp_strip_all_tags( $rendered ) );
			}
		}

		return '';
	}

	/**
	 * @param array<string, mixed> $attrs
	 * @param string[]             $parts
	 */
	private static function collect_block_attrs_strings( array $attrs, array &$parts ): void {
		$skip_keys = self::block_attr_skip_keys();

		foreach ( $attrs as $key => $value ) {
			if ( 'data' === $key || in_array( $key, $skip_keys, true ) ) {
				continue;
			}

			if ( is_string( $value ) ) {
				$text = self::normalize_whitespace( wp_strip_all_tags( $value ) );
				if ( self::is_meaningful_fragment( $text ) && ! self::looks_like_block_slug( $text ) ) {
					$parts[] = $text;
				}
				continue;
			}

			if ( is_array( $value ) ) {
				self::collect_strings_from_array( $value, $parts );
			}
		}
	}

	/**
	 * @param array<string, mixed> $data
	 * @param string[]             $parts
	 */
	private static function collect_strings_from_array( array $data, array &$parts, int $depth = 0 ): void {
		if ( $depth > 12 ) {
			return;
		}

		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && self::should_skip_array_key( $key ) ) {
				continue;
			}

			if ( is_string( $value ) ) {
				$text = self::normalize_whitespace( wp_strip_all_tags( $value ) );
				if ( strlen( $text ) > self::MAX_FIELD_STRING_CHARS ) {
					$text = self::truncate_chars( $text, self::MAX_FIELD_STRING_CHARS );
				}
				if ( ! self::is_meaningful_fragment( $text ) ) {
					continue;
				}
				if ( self::looks_like_block_slug( $text ) || self::looks_like_json_blob( $text ) ) {
					continue;
				}
				$parts[] = $text;
				continue;
			}

			if ( is_array( $value ) ) {
				self::collect_strings_from_array( $value, $parts, $depth + 1 );
			}
		}
	}

	/**
	 * @return string[]
	 */
	private static function block_attr_skip_keys(): array {
		return array(
			'name',
			'mode',
			'id',
			'anchor',
			'className',
			'align',
			'layout',
			'lock',
			'metadata',
			'ref',
			'namespace',
		);
	}

	private static function should_skip_array_key( string $key ): bool {
		$key = strtolower( $key );
		if ( in_array( $key, self::block_attr_skip_keys(), true ) ) {
			return true;
		}

		if ( str_starts_with( $key, '_' ) && ! str_contains( $key, 'title' ) && ! str_contains( $key, 'text' ) && ! str_contains( $key, 'content' ) ) {
			return true;
		}

		return in_array(
			$key,
			array(
				'url',
				'link',
				'href',
				'src',
				'icon',
				'uuid',
				'widgettype',
				'eltype',
				'isinner',
				'islinked',
				'classes',
				'css_classes',
				'_css_classes',
				'custom_css_class',
				'_element_id',
				'__dynamic__',
				'html_tag',
			),
			true
		);
	}

	private static function looks_like_block_slug( string $text ): bool {
		$text = trim( $text );
		if ( '' === $text ) {
			return false;
		}

		return (bool) preg_match( '#^(?:acf|core|yoast|gravityforms|woocommerce)/[\w/-]+$#i', $text );
	}

	private static function looks_like_json_blob( string $text ): bool {
		$trim = trim( $text );
		if ( '' === $trim ) {
			return false;
		}

		if ( ( str_starts_with( $trim, '{' ) && str_ends_with( $trim, '}' ) )
			|| ( str_starts_with( $trim, '[' ) && str_ends_with( $trim, ']' ) ) ) {
			return true;
		}

		return strlen( $trim ) > 200 && false !== strpos( $trim, '":"' );
	}

	public static function is_block_metadata_garbage( string $text ): bool {
		$text = self::normalize_whitespace( $text );
		if ( '' === $text ) {
			return false;
		}

		if ( preg_match_all( '#\b(?:acf|core|yoast|gravityforms|woocommerce)/[\w-]+\b#i', $text, $matches ) && ! empty( $matches[0] ) ) {
			$slug_count = count( $matches[0] );
			$stripped   = preg_replace( '#\b(?:acf|core|yoast|gravityforms|woocommerce)/[\w-]+\b#i', ' ', $text );
			$stripped   = preg_replace( '/\bedit\b/i', ' ', (string) $stripped );
			$stripped   = self::normalize_whitespace( (string) $stripped );
			if ( '' === $stripped || self::word_count( $stripped ) < 3 || $slug_count >= 2 ) {
				return true;
			}
		}

		if ( preg_match( '/^(?:[\w-]+\/[\w-]+\s+)*(?:edit\s*)+$/i', $text ) ) {
			return true;
		}

		return false;
	}

	private static function chunk_contains_block_metadata( string $chunk ): bool {
		if ( str_contains( $chunk, '<!--' ) || str_contains( $chunk, 'wp:' ) ) {
			return true;
		}

		$text = self::normalize_whitespace( wp_strip_all_tags( $chunk ) );
		if ( '' === $text ) {
			return false;
		}

		return self::is_block_metadata_garbage( $text ) || self::looks_like_block_slug( $text );
	}

	public static function is_meaningful_text( string $text ): bool {
		$text = self::normalize_whitespace( wp_strip_all_tags( $text ) );
		if ( '' === $text ) {
			return false;
		}

		if ( self::is_block_metadata_garbage( $text ) || self::is_elementor_metadata_garbage( $text ) ) {
			return false;
		}

		if ( self::word_count( $text ) >= 3 ) {
			return true;
		}

		return strlen( $text ) >= 24;
	}

	private static function is_meaningful_fragment( string $text ): bool {
		$text = self::normalize_whitespace( $text );
		if ( '' === $text ) {
			return false;
		}

		if ( self::looks_like_block_slug( $text ) || self::is_block_metadata_garbage( $text ) || self::looks_like_elementor_token( $text ) ) {
			return false;
		}

		if ( in_array( strtolower( $text ), array( 'edit', 'preview', 'auto' ), true ) ) {
			return false;
		}

		if ( preg_match( '#\b(?:acf|core)/[\w-]+\b#i', $text ) ) {
			return false;
		}

		return strlen( $text ) >= 2;
	}

	public static function is_elementor_metadata_garbage( string $text ): bool {
		$text = self::normalize_whitespace( $text );
		if ( '' === $text ) {
			return false;
		}

		if ( preg_match_all( '/\be-[a-f0-9]{5,}\b/i', $text, $matches ) && ! empty( $matches[0] ) ) {
			$stripped = preg_replace( '/\be-[a-f0-9]{5,}\b/iu', ' ', $text );
			$stripped = preg_replace( '/\bclasses\b/iu', ' ', (string) $stripped );
			$stripped = self::normalize_whitespace( (string) $stripped );
			if ( '' === $stripped || self::word_count( $stripped ) < 3 ) {
				return true;
			}
		}

		return false;
	}

	private static function normalize_whitespace( string $text ): string {
		$text = trim( wp_strip_all_tags( $text ) );
		$text = is_string( $text ) ? trim( preg_replace( '/\s+/u', ' ', $text ) ) : '';
		return is_string( $text ) ? $text : '';
	}
}
