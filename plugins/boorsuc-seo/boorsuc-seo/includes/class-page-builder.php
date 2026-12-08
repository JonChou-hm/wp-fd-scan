<?php
/**
 * Detect how a post's layout is stored (Elementor, WPBakery, ACF blocks, etc.).
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Page_Builder {

	public const ELEMENTOR     = 'elementor';
	public const WPBAKERY      = 'wpbakery';
	public const ACF_BLOCKS    = 'acf_blocks';
	public const BLOCK_EDITOR  = 'block_editor';
	public const CLASSIC       = 'classic';

	/**
	 * Primary builder for a post (first strong match wins).
	 */
	public static function detect( \WP_Post $post ): string {
		$post_id = (int) $post->ID;
		$content = (string) $post->post_content;

		$detected = self::detect_from_signals( $post_id, $content );

		/**
		 * @param string   $detected Builder slug.
		 * @param \WP_Post $post     Post object.
		 */
		return (string) apply_filters( 'boorsuc_seo_page_builder', $detected, $post );
	}

	/**
	 * @param int    $post_id Post ID.
	 * @param string $content post_content.
	 */
	public static function detect_from_signals( int $post_id, string $content ): string {
		if ( self::content_has_wpbakery( $content ) ) {
			return self::WPBAKERY;
		}

		if ( self::content_has_acf_blocks( $content ) ) {
			return self::ACF_BLOCKS;
		}

		if ( function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
			return self::BLOCK_EDITOR;
		}

		// Elementor is checked after concrete content signals, so stale Elementor
		// meta does not hijack Gutenberg/WPBakery/ACF posts.
		if ( $post_id > 0 && self::uses_elementor( $post_id ) ) {
			return self::ELEMENTOR;
		}

		return self::CLASSIC;
	}

	public static function uses_elementor( int $post_id ): bool {
		if ( $post_id <= 0 ) {
			return false;
		}

		$edit_mode = get_post_meta( $post_id, '_elementor_edit_mode', true );
		if ( 'builder' === $edit_mode ) {
			return true;
		}

		$data = get_post_meta( $post_id, '_elementor_data', true );
		if ( ! is_string( $data ) ) {
			return false;
		}

		$trim = trim( $data );
		return '' !== $trim && '[' === $trim[0];
	}

	public static function content_has_wpbakery( string $content ): bool {
		return (bool) preg_match( '/\[(?:\/?vc_)/i', $content );
	}

	public static function content_has_acf_blocks( string $content ): bool {
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'has_blocks' ) || ! has_blocks( $content ) ) {
			return false;
		}

		return self::blocks_contain_acf( parse_blocks( $content ) );
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks
	 */
	private static function blocks_contain_acf( array $blocks ): bool {
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name = (string) ( $block['blockName'] ?? '' );
			if ( str_starts_with( $name, 'acf/' ) ) {
				return true;
			}

			$inner = $block['innerBlocks'] ?? null;
			if ( is_array( $inner ) && ! empty( $inner ) && self::blocks_contain_acf( $inner ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Admin label for hints / messages.
	 */
	public static function label( string $builder ): string {
		switch ( $builder ) {
			case self::ELEMENTOR:
				return __( 'Elementor', 'boorsuc-seo' );
			case self::WPBAKERY:
				return __( 'WPBakery', 'boorsuc-seo' );
			case self::ACF_BLOCKS:
				return __( 'ACF blocks', 'boorsuc-seo' );
			case self::BLOCK_EDITOR:
				return __( 'block editor', 'boorsuc-seo' );
			default:
				return __( 'classic editor', 'boorsuc-seo' );
		}
	}

	/**
	 * Resolve hint for heading-related issues (optional post context).
	 *
	 * @param string   $issue_code Issue code.
	 * @param int|null $post_id    Post ID when on issues screen.
	 */
	public static function heading_resolve_hint( string $issue_code, ?int $post_id = null ): string {
		$builder = self::CLASSIC;
		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post instanceof \WP_Post ) {
				$builder = self::detect( $post );
			}
		}

		if ( 'missing_h1' === $issue_code ) {
			return self::missing_h1_hint( $builder );
		}

		if ( 'no_headings' === $issue_code ) {
			return self::no_headings_hint( $builder );
		}

		return '';
	}

	private static function missing_h1_hint( string $builder ): string {
		switch ( $builder ) {
			case self::ELEMENTOR:
				return __( 'Add or edit a Heading widget set to H1 at the top of the layout in Elementor, save, then Run audit again. AI Apply can insert a Heading widget when possible.', 'boorsuc-seo' );
			case self::WPBAKERY:
				return __( 'Add a Custom Heading element with H1 tag in WPBakery, save, then Run audit again. AI Apply can insert a Custom Heading shortcode when possible.', 'boorsuc-seo' );
			case self::ACF_BLOCKS:
				return __( 'Set the main title/heading field in your ACF block (e.g. hero or cover), save, then Run audit again. AI Apply tries to fill an empty title field or prepends a heading block.', 'boorsuc-seo' );
			case self::BLOCK_EDITOR:
				return __( 'Add a Heading block set to H1 in the content, save, then Run audit again. AI Apply can insert an H1 block.', 'boorsuc-seo' );
			default:
				return __( 'Add a clear H1 in the page content or confirm the page title works as the main heading, save, then Run audit again.', 'boorsuc-seo' );
		}
	}

	private static function no_headings_hint( string $builder ): string {
		switch ( $builder ) {
			case self::ELEMENTOR:
				return __( 'Add Heading widgets (H2 or H3) in Elementor to structure sections, save, then Run audit again.', 'boorsuc-seo' );
			case self::WPBAKERY:
				return __( 'Add Custom Heading elements (H2/H3) in WPBakery, save, then Run audit again.', 'boorsuc-seo' );
			case self::ACF_BLOCKS:
				return __( 'Add subheadings in your ACF block fields or add H2 blocks in the editor, save, then Run audit again.', 'boorsuc-seo' );
			case self::BLOCK_EDITOR:
				return __( 'Add at least one subheading (H2 or H3) in the content, save, then Run audit again.', 'boorsuc-seo' );
			default:
				return __( 'Add at least one subheading (H2 or H3) in the content to structure the page, save, then Run audit again.', 'boorsuc-seo' );
		}
	}
}
