<?php
/**
 * FAQ detection, storage, and schema helpers.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Faq_Parser {

	public const META_KEY = '_boorsuc_seo_faq';

	/** Minimum on-page FAQ pairs before missing_faq_schema is reported. */
	public const MIN_PAIRS_FOR_SCHEMA = 2;

	/**
	 * @return array<int, array{question:string,answer:string}>
	 */
	public static function get_stored_pairs( int $post_id ): array {
		if ( $post_id <= 0 ) {
			return array();
		}

		$raw = get_post_meta( $post_id, self::META_KEY, true );
		if ( is_string( $raw ) && '' !== trim( $raw ) ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : array();
		}

		return self::sanitize_pairs( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * @param array<int, array<string, mixed>> $pairs
	 */
	public static function save_pairs( int $post_id, array $pairs ): bool {
		if ( $post_id <= 0 ) {
			return false;
		}

		$clean = self::sanitize_pairs( $pairs );
		if ( empty( $clean ) ) {
			delete_post_meta( $post_id, self::META_KEY );
			return true;
		}

		return (bool) update_post_meta( $post_id, self::META_KEY, wp_json_encode( $clean ) );
	}

	public static function has_stored_schema( int $post_id ): bool {
		return count( self::get_stored_pairs( $post_id ) ) >= self::MIN_PAIRS_FOR_SCHEMA;
	}

	/**
	 * Whether FAQ schema is already handled (stored meta or major SEO plugin FAQ block).
	 */
	public static function has_faq_schema( \WP_Post $post ): bool {
		if ( self::has_stored_schema( (int) $post->ID ) ) {
			return true;
		}

		return self::has_third_party_faq_schema( $post );
	}

	public static function has_third_party_faq_schema( \WP_Post $post ): bool {
		if ( ! self::has_major_seo_plugin() ) {
			return false;
		}

		$content = (string) $post->post_content;

		return (bool) preg_match( '/wp:(yoast\/faq-block|rank-math\/faq-block)/i', $content );
	}

	private static function has_major_seo_plugin(): bool {
		return has_action( 'wp_head', 'wpseo_head' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' );
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	public static function is_faq_worthy( \WP_Post $post, int $words, array $settings ): bool {
		$min_words = (int) ( $settings['faq_min_words'] ?? 400 );
		if ( $words >= $min_words ) {
			return true;
		}

		return 'page' === $post->post_type && $words >= (int) ( $settings['thin_content_words'] ?? 300 );
	}

	/**
	 * Detect FAQ question/answer pairs from rendered HTML and stored builder data.
	 *
	 * @return array<int, array{question:string,answer:string}>
	 */
	public static function detect_pairs_for_post( \WP_Post $post, string $html ): array {
		$pairs = array();

		foreach ( self::parse_from_html( $html ) as $pair ) {
			$pairs[] = $pair;
		}

		foreach ( self::parse_from_post_content( (string) $post->post_content ) as $pair ) {
			$pairs[] = $pair;
		}

		if ( Page_Builder::uses_elementor( (int) $post->ID ) ) {
			$data = Builder_Storage::load_elementor_data( (int) $post->ID );
			if ( is_array( $data ) ) {
				foreach ( self::parse_from_elementor_tree( $data ) as $pair ) {
					$pairs[] = $pair;
				}
			}
		}

		return self::dedupe_pairs( $pairs );
	}

	/**
	 * @param array<int, array{question:string,answer:string}> $pairs
	 * @return array<int, array{question:string,answer:string}>
	 */
	public static function dedupe_pairs( array $pairs ): array {
		$out   = array();
		$seen  = array();

		foreach ( self::sanitize_pairs( $pairs ) as $pair ) {
			$key = strtolower( $pair['question'] );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $pair;
		}

		return $out;
	}

	/**
	 * @param array<int, array<string, mixed>> $pairs
	 * @return array<int, array{question:string,answer:string}>
	 */
	public static function sanitize_pairs( array $pairs ): array {
		$out = array();

		foreach ( $pairs as $pair ) {
			if ( ! is_array( $pair ) ) {
				continue;
			}

			$question = trim( wp_strip_all_tags( (string) ( $pair['question'] ?? '' ) ) );
			$answer   = trim( wp_strip_all_tags( (string) ( $pair['answer'] ?? '' ) ) );

			if ( '' === $question || '' === $answer ) {
				continue;
			}

			if ( mb_strlen( $question ) < 8 || mb_strlen( $answer ) < 12 ) {
				continue;
			}

			$out[] = array(
				'question' => $question,
				'answer'   => $answer,
			);
		}

		return $out;
	}

	/**
	 * @param array<int, array{question:string,answer:string}> $pairs
	 */
	public static function format_pairs_display( array $pairs ): string {
		$lines = array();

		foreach ( self::sanitize_pairs( $pairs ) as $pair ) {
			$lines[] = 'Q: ' . $pair['question'];
			$lines[] = 'A: ' . $pair['answer'];
			$lines[] = '';
		}

		return trim( implode( "\n", $lines ) );
	}

	/**
	 * Parse editor / AI text: "Q: ...\\nA: ..." blocks or JSON array.
	 *
	 * @return array<int, array{question:string,answer:string}>
	 */
	public static function parse_pairs_from_text( string $text ): array {
		$text = trim( $text );
		if ( '' === $text ) {
			return array();
		}

		if ( str_starts_with( $text, '[' ) ) {
			$decoded = json_decode( $text, true );
			if ( is_array( $decoded ) ) {
				return self::sanitize_pairs( $decoded );
			}
		}

		$pairs   = array();
		$blocks  = preg_split( "/\n{2,}/", str_replace( array( "\r\n", "\r" ), "\n", $text ) );
		$blocks  = is_array( $blocks ) ? $blocks : array( $text );
		$current = array( 'question' => '', 'answer' => '' );

		foreach ( $blocks as $block ) {
			$lines = preg_split( "/\n+/", trim( (string) $block ) );
			if ( ! is_array( $lines ) ) {
				continue;
			}

			foreach ( $lines as $line ) {
				$line = trim( (string) $line );
				if ( preg_match( '/^Q:\s*(.+)$/iu', $line, $m ) ) {
					if ( '' !== $current['question'] && '' !== $current['answer'] ) {
						$pairs[] = $current;
					}
					$current = array(
						'question' => trim( (string) $m[1] ),
						'answer'   => '',
					);
					continue;
				}
				if ( preg_match( '/^A:\s*(.+)$/iu', $line, $m ) ) {
					$current['answer'] = trim( (string) $m[1] );
					continue;
				}
				if ( '' !== $current['question'] && '' === $current['answer'] ) {
					$current['answer'] = $line;
				}
			}
		}

		if ( '' !== $current['question'] && '' !== $current['answer'] ) {
			$pairs[] = $current;
		}

		return self::sanitize_pairs( $pairs );
	}

	/**
	 * @return array<int, array{question:string,answer:string}>
	 */
	public static function parse_from_html( string $html ): array {
		$html = trim( $html );
		if ( '' === $html ) {
			return array();
		}

		$pairs = array();

		if ( preg_match_all( '/<details\b[^>]*>.*?<summary\b[^>]*>(.*?)<\/summary>(.*?)<\/details>/is', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$pairs[] = array(
					'question' => wp_strip_all_tags( (string) ( $match[1] ?? '' ) ),
					'answer'   => wp_strip_all_tags( (string) ( $match[2] ?? '' ) ),
				);
			}
		}

		if ( preg_match_all( '/<div[^>]*class="[^"]*elementor-accordion-item[^"]*"[^>]*>.*?<(?:a|div)[^>]*class="[^"]*elementor-accordion-title[^"]*"[^>]*>(.*?)<\/(?:a|div)>.*?<div[^>]*class="[^"]*elementor-accordion-content[^"]*"[^>]*>(.*?)<\/div>/is', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$pairs[] = array(
					'question' => wp_strip_all_tags( (string) ( $match[1] ?? '' ) ),
					'answer'   => wp_strip_all_tags( (string) ( $match[2] ?? '' ) ),
				);
			}
		}

		if ( preg_match_all( '/<div[^>]*class="[^"]*elementor-toggle-item[^"]*"[^>]*>.*?<(?:a|div)[^>]*class="[^"]*elementor-toggle-title[^"]*"[^>]*>(.*?)<\/(?:a|div)>.*?<div[^>]*class="[^"]*elementor-toggle-content[^"]*"[^>]*>(.*?)<\/div>/is', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$pairs[] = array(
					'question' => wp_strip_all_tags( (string) ( $match[1] ?? '' ) ),
					'answer'   => wp_strip_all_tags( (string) ( $match[2] ?? '' ) ),
				);
			}
		}

		if ( preg_match_all( '/<h([2-4])\b[^>]*>([^<]*\?[^<]*)<\/h\1>\s*(?:<p\b[^>]*>(.*?)<\/p>|<div\b[^>]*>(.*?)<\/div>)/is', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$answer = (string) ( $match[3] ?? '' );
				if ( '' === trim( $answer ) ) {
					$answer = (string) ( $match[4] ?? '' );
				}
				$pairs[] = array(
					'question' => wp_strip_all_tags( (string) ( $match[2] ?? '' ) ),
					'answer'   => wp_strip_all_tags( $answer ),
				);
			}
		}

		if ( preg_match_all( '/<dt\b[^>]*>(.*?)<\/dt>\s*<dd\b[^>]*>(.*?)<\/dd>/is', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$pairs[] = array(
					'question' => wp_strip_all_tags( (string) ( $match[1] ?? '' ) ),
					'answer'   => wp_strip_all_tags( (string) ( $match[2] ?? '' ) ),
				);
			}
		}

		return self::sanitize_pairs( $pairs );
	}

	/**
	 * @return array<int, array{question:string,answer:string}>
	 */
	public static function parse_from_post_content( string $content ): array {
		$content = trim( $content );
		if ( '' === $content ) {
			return array();
		}

		$pairs = array();

		if ( preg_match_all( '/<details\b[^>]*>.*?<summary\b[^>]*>(.*?)<\/summary>(.*?)<\/details>/is', $content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$pairs[] = array(
					'question' => wp_strip_all_tags( (string) ( $match[1] ?? '' ) ),
					'answer'   => wp_strip_all_tags( (string) ( $match[2] ?? '' ) ),
				);
			}
		}

		if ( function_exists( 'parse_blocks' ) && has_blocks( $content ) ) {
			$blocks = parse_blocks( $content );
			if ( is_array( $blocks ) ) {
				foreach ( self::parse_from_blocks( $blocks ) as $pair ) {
					$pairs[] = $pair;
				}
			}
		}

		return self::sanitize_pairs( $pairs );
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks
	 * @return array<int, array{question:string,answer:string}>
	 */
	private static function parse_from_blocks( array $blocks ): array {
		$pairs = array();

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name = (string) ( $block['blockName'] ?? '' );

			if ( 'core/details' === $name ) {
				$inner = is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array();
				$question = '';
				$answer   = '';

				foreach ( $inner as $inner_block ) {
					if ( ! is_array( $inner_block ) ) {
						continue;
					}
					$inner_name = (string) ( $inner_block['blockName'] ?? '' );
					if ( 'core/details-summary' === $inner_name || str_contains( (string) ( $inner_block['innerHTML'] ?? '' ), 'summary' ) ) {
						$question = wp_strip_all_tags( (string) ( $inner_block['innerHTML'] ?? '' ) );
					} else {
						$answer .= ' ' . wp_strip_all_tags( (string) ( $inner_block['innerHTML'] ?? '' ) );
					}
				}

				if ( '' === trim( $question ) ) {
					$question = wp_strip_all_tags( (string) ( $block['innerHTML'] ?? '' ) );
				}

				$pairs[] = array(
					'question' => trim( $question ),
					'answer'   => trim( $answer ),
				);
				continue;
			}

			if ( str_contains( $name, 'faq' ) ) {
				$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
				$items = $attrs['questions'] ?? $attrs['faq_list'] ?? null;
				if ( is_array( $items ) ) {
					foreach ( $items as $item ) {
						if ( ! is_array( $item ) ) {
							continue;
						}
						$pairs[] = array(
							'question' => (string) ( $item['question'] ?? $item['title'] ?? $item['name'] ?? '' ),
							'answer'   => (string) ( $item['answer'] ?? $item['text'] ?? $item['content'] ?? '' ),
						);
					}
				}
			}

			$inner_blocks = is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array();
			if ( ! empty( $inner_blocks ) ) {
				foreach ( self::parse_from_blocks( $inner_blocks ) as $pair ) {
					$pairs[] = $pair;
				}
			}
		}

		return self::sanitize_pairs( $pairs );
	}

	/**
	 * @param array<int, array<string, mixed>> $elements
	 * @return array<int, array{question:string,answer:string}>
	 */
	private static function parse_from_elementor_tree( array $elements ): array {
		$pairs = array();

		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( 'widget' === ( $element['elType'] ?? '' ) ) {
				$type     = (string) ( $element['widgetType'] ?? '' );
				$settings = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();

				if ( in_array( $type, array( 'accordion', 'toggle', 'tabs' ), true ) ) {
					$tabs = $settings['tabs'] ?? array();
					if ( is_array( $tabs ) ) {
						foreach ( $tabs as $tab ) {
							if ( ! is_array( $tab ) ) {
								continue;
							}
							$pairs[] = array(
								'question' => (string) ( $tab['tab_title'] ?? $tab['title'] ?? '' ),
								'answer'   => (string) ( $tab['tab_content'] ?? $tab['content'] ?? '' ),
							);
						}
					}
				}
			}

			$children = is_array( $element['elements'] ?? null ) ? $element['elements'] : array();
			if ( ! empty( $children ) ) {
				foreach ( self::parse_from_elementor_tree( $children ) as $pair ) {
					$pairs[] = $pair;
				}
			}
		}

		return self::sanitize_pairs( $pairs );
	}

	/**
	 * Build FAQPage mainEntity list for JSON-LD.
	 *
	 * @param array<int, array{question:string,answer:string}> $pairs
	 * @return array<int, array<string, mixed>>
	 */
	public static function build_schema_entities( array $pairs ): array {
		$entities = array();

		foreach ( self::sanitize_pairs( $pairs ) as $pair ) {
			$entities[] = array(
				'@type'          => 'Question',
				'name'           => $pair['question'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $pair['answer'],
				),
			);
		}

		return $entities;
	}
}
