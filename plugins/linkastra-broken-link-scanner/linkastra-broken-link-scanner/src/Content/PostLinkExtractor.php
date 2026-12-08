<?php
/**
 * Post → unique, absolute links with anchor text, context and counts.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Content;

use Linkastra\BrokenLinkScanner\Url\ExclusionRules;
use Linkastra\BrokenLinkScanner\Url\HrefResolver;
use Linkastra\BrokenLinkScanner\Url\UrlNormalizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Combines the content parsers with URL resolution and per-post de-duplication.
 */
final class PostLinkExtractor {

	/**
	 * Post source.
	 *
	 * @var PostSource
	 */
	private $posts;

	/**
	 * HTML parser.
	 *
	 * @var HtmlLinkParser
	 */
	private $html;

	/**
	 * Block-attribute parser.
	 *
	 * @var BlockLinkParser
	 */
	private $blocks;

	/**
	 * Href resolver.
	 *
	 * @var HrefResolver
	 */
	private $resolver;

	/**
	 * Elementor adapter.
	 *
	 * @var ElementorAdapter
	 */
	private $elementor;

	/**
	 * URL normaliser.
	 *
	 * @var UrlNormalizer
	 */
	private $normalizer;

	/**
	 * Exclusion rules (built from settings on first use).
	 *
	 * @var ExclusionRules|null
	 */
	private $exclusions;

	/**
	 * Which content the last call read: post_content|elementor.
	 *
	 * @var string
	 */
	private $content_source = '';

	/**
	 * Skipped hrefs from the last call, reason => count (for diagnostics).
	 *
	 * @var array<string, int>
	 */
	private $skipped = array();

	/**
	 * Whether the last call hit a parser limit.
	 *
	 * @var bool
	 */
	private $truncated = false;

	/**
	 * Constructor.
	 *
	 * @param PostSource|null       $posts    Post source.
	 * @param HtmlLinkParser|null   $html     HTML parser.
	 * @param BlockLinkParser|null  $blocks   Block parser.
	 * @param HrefResolver|null     $resolver  Resolver.
	 * @param ElementorAdapter|null $elementor  Elementor adapter.
	 * @param UrlNormalizer|null    $normalizer URL normaliser.
	 * @param ExclusionRules|null   $exclusions Exclusion rules; null builds them from settings.
	 */
	public function __construct( $posts = null, $html = null, $blocks = null, $resolver = null, $elementor = null, $normalizer = null, $exclusions = null ) {
		$this->posts      = $posts ? $posts : new PostSource();
		$this->html       = $html ? $html : new HtmlLinkParser();
		$this->blocks     = $blocks ? $blocks : new BlockLinkParser();
		$this->resolver   = $resolver ? $resolver : new HrefResolver();
		$this->elementor  = $elementor ? $elementor : new ElementorAdapter( null, $this->html );
		$this->normalizer = $normalizer ? $normalizer : new UrlNormalizer();
		$this->exclusions = $exclusions;
	}

	/**
	 * Unique links in a published post, in first-seen order.
	 *
	 * Relative links resolve against the post's permalink (how a browser
	 * would resolve them). Never renders content: no the_content filter,
	 * no do_blocks(), no shortcodes.
	 *
	 * @param int $post_id Post ID.
	 * @return ExtractedLink[] Empty if the post is not scannable.
	 */
	public function get_urls_from_post( $post_id ) {
		$this->skipped        = array();
		$this->truncated      = false;
		$this->content_source = '';

		$post = $this->posts->get( (int) $post_id );

		if ( null === $post ) {
			return array();
		}

		$is_library = 'elementor_library' === $post['type'];

		// Saved page/section/widget templates are only shown where embedded (and are
		// expanded there); only Theme Builder parts and popups are scanned on their own.
		if ( $is_library && ! $this->elementor->is_displayed_template( (int) $post_id ) ) {
			return array();
		}

		// get_permalink() loads and caches the full WP_Post (content included). On a long
		// scan that would grow memory per post, so evict it again — but only if we caused it.
		$was_cached = false !== wp_cache_get( (int) $post_id, 'posts' );
		$base       = get_permalink( (int) $post_id );

		if ( ! $was_cached ) {
			wp_cache_delete( (int) $post_id, 'posts' );
		}

		$base = is_string( $base ) && '' !== $base && ! $is_library ? $base : home_url( '/' );

		// Elementor-built page with Elementor active: its data is the source of truth.
		// Elementor also writes a plain copy into post_content; reading both would double-count.
		$elementor_links = $this->elementor->links_for_post( (int) $post_id );

		if ( null !== $elementor_links ) {
			$this->content_source = 'elementor';
			$links                = $this->resolve_unique( $elementor_links, $base );
			$stats                = $this->elementor->stats();

			if ( $stats['dynamic_unresolved'] > 0 ) {
				$this->skipped['dynamic_tag_unresolved'] = $stats['dynamic_unresolved'];
			}

			return $links;
		}

		$this->content_source = 'post_content';

		return $this->extract( $post['content'], $base );
	}

	/**
	 * Extract unique resolved links from raw content.
	 *
	 * @param string $content Raw post_content.
	 * @param string $base    Absolute URL relative links resolve against.
	 * @return ExtractedLink[]
	 */
	public function extract( $content, $base ) {
		$found           = array_merge( $this->html->parse( $content ), $this->blocks->parse( $content ) );
		$this->truncated = $this->html->was_truncated();

		return $this->resolve_unique( $found, $base );
	}

	/**
	 * Resolve raw links and merge duplicates by resolved URL.
	 *
	 * @param ExtractedLink[] $found Raw links in document order.
	 * @param string          $base  Base URL.
	 * @return ExtractedLink[]
	 */
	private function resolve_unique( array $found, $base ) {
		/** Unique links keyed by resolved URL. @var array<string, ExtractedLink> $unique */
		$unique = array();

		if ( null === $this->exclusions ) {
			$this->exclusions = ExclusionRules::from_settings();
		}

		foreach ( $found as $link ) {
			$url = $this->resolver->resolve( $link->href, $base );

			if ( null === $url ) {
				$this->count_skip( $this->resolver->last_skip_reason() );
				continue;
			}

			$url = $this->normalizer->normalize( $url );

			if ( null === $url ) {
				$this->count_skip( $this->normalizer->last_skip_reason() );
				continue;
			}

			$excluded = $this->exclusions->reason( $url );

			if ( '' !== $excluded ) {
				$this->count_skip( $excluded );
				continue;
			}

			if ( isset( $unique[ $url ] ) ) {
				++$unique[ $url ]->occurrences;

				// Prefer a real anchor text over an empty one.
				if ( '' === $unique[ $url ]->anchor_text && '' !== $link->anchor_text ) {
					$unique[ $url ]->anchor_text = $link->anchor_text;
					$unique[ $url ]->context     = $link->context;
				}

				continue;
			}

			$link->url      = $url;
			$unique[ $url ] = $link;
		}//end foreach

		return array_values( $unique );
	}

	/**
	 * Count a skipped href.
	 *
	 * @param string $reason Reason code.
	 * @return void
	 */
	private function count_skip( $reason ) {
		$this->skipped[ $reason ] = isset( $this->skipped[ $reason ] ) ? $this->skipped[ $reason ] + 1 : 1;
	}

	/**
	 * Elementor diagnostics for the last post (templates expanded, dynamic tags resolved/unresolved).
	 *
	 * @return array{templates:int, dynamic_resolved:int, dynamic_unresolved:int}
	 */
	public function elementor_stats() {
		return $this->elementor->stats();
	}

	/**
	 * Hrefs skipped in the last call, reason => count.
	 *
	 * @return array<string, int>
	 */
	public function skipped() {
		return $this->skipped;
	}

	/**
	 * Which content the last get_urls_from_post() read: post_content|elementor ('' if none).
	 *
	 * @return string
	 */
	public function content_source() {
		return $this->content_source;
	}

	/**
	 * Why Elementor data was not used for the last post ('' if it was or not applicable).
	 *
	 * @return string
	 */
	public function elementor_fallback_reason() {
		return $this->elementor->fallback_reason();
	}

	/**
	 * Whether the last call hit the parser's size or link limit.
	 *
	 * @return bool
	 */
	public function was_truncated() {
		return $this->truncated;
	}
}
