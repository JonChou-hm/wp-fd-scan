<?php
/**
 * Content analyzer.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides comprehensive on-page SEO and readability checks.
 */
final class Analyzer {
	/**
	 * Score a post.
	 *
	 * @param \WP_Post            $post Post.
	 * @param array<string,mixed> $data SEO data.
	 * @return array<string,mixed>
	 */
	public static function score_post( \WP_Post $post, array $data ): array {
		$raw_content = $post->post_content;
		$content     = wp_strip_all_tags( $raw_content );
		$title       = trim( $data['title'] ?: get_the_title( $post ) );
		$desc        = trim( $data['description'] );
		$keywords    = (array) ( $data['keywords'] ?? array() );
		$primary     = ! empty( $keywords[0] ) ? trim( $keywords[0] ) : '';

		$word_count   = str_word_count( $content );
		$char_count   = mb_strlen( $content );
		$title_len    = mb_strlen( $title );
		$desc_len     = mb_strlen( $desc );
		$flesch_score = self::calculate_flesch_score( $content );

		$checks = array();
		$score  = 0;

		// 1. Focus Keyword Checks
		if ( empty( $primary ) ) {
			$checks[] = array(
				'id'       => 'focus_keyword',
				'category' => 'basic',
				'status'   => 'critical',
				'title'    => __( 'Focus Keyword', 'rank-pro-seo' ),
				'message'  => __( 'No focus keyword set. Add a primary keyword for targeted optimization.', 'rank-pro-seo' ),
			);
		} else {
			$score += 15;
			$checks[] = array(
				'id'       => 'focus_keyword',
				'category' => 'basic',
				'status'   => 'passed',
				'title'    => __( 'Focus Keyword', 'rank-pro-seo' ),
				/* translators: 1: Variable */
				'message'  => sprintf( __( 'Primary focus keyword "%s" is set.', 'rank-pro-seo' ), esc_html( $primary ) ),
			);

			// Keyword in SEO Title
			if ( false !== mb_stripos( $title, $primary ) ) {
				$score += 10;
				$checks[] = array(
					'id'       => 'keyword_in_title',
					'category' => 'basic',
					'status'   => 'passed',
					'title'    => __( 'Keyword in Title', 'rank-pro-seo' ),
					'message'  => __( 'Focus keyword appears in the SEO title.', 'rank-pro-seo' ),
				);
			} else {
				$checks[] = array(
					'id'       => 'keyword_in_title',
					'category' => 'basic',
					'status'   => 'warning',
					'title'    => __( 'Keyword in Title', 'rank-pro-seo' ),
					'message'  => __( 'Add your primary focus keyword to the SEO title.', 'rank-pro-seo' ),
				);
			}

			// Keyword in Meta Description
			if ( false !== mb_stripos( $desc, $primary ) ) {
				$score += 10;
				$checks[] = array(
					'id'       => 'keyword_in_desc',
					'category' => 'basic',
					'status'   => 'passed',
					'title'    => __( 'Keyword in Meta Description', 'rank-pro-seo' ),
					'message'  => __( 'Focus keyword appears in the meta description.', 'rank-pro-seo' ),
				);
			} else {
				$checks[] = array(
					'id'       => 'keyword_in_desc',
					'category' => 'basic',
					'status'   => 'warning',
					'title'    => __( 'Keyword in Meta Description', 'rank-pro-seo' ),
					'message'  => __( 'Include your focus keyword in the meta description to improve click-through rate.', 'rank-pro-seo' ),
				);
			}

			// Keyword in first 10% of content
			$first_10_percent = mb_substr( $content, 0, max( 200, (int) ( mb_strlen( $content ) * 0.15 ) ) );
			if ( false !== mb_stripos( $first_10_percent, $primary ) ) {
				$score += 10;
				$checks[] = array(
					'id'       => 'keyword_in_intro',
					'category' => 'basic',
					'status'   => 'passed',
					'title'    => __( 'Keyword in Introduction', 'rank-pro-seo' ),
					'message'  => __( 'Focus keyword appears early in the first 10% of content.', 'rank-pro-seo' ),
				);
			} else {
				$checks[] = array(
					'id'       => 'keyword_in_intro',
					'category' => 'basic',
					'status'   => 'warning',
					'title'    => __( 'Keyword in Introduction', 'rank-pro-seo' ),
					'message'  => __( 'Mention your focus keyword near the beginning of your content.', 'rank-pro-seo' ),
				);
			}

			// Keyword Density
			if ( $word_count > 0 ) {
				$keyword_count = mb_substr_count( mb_strtolower( $content ), mb_strtolower( $primary ) );
				$density       = round( ( $keyword_count / $word_count ) * 100, 2 );
				if ( $density >= 0.5 && $density <= 3.0 ) {
					$score += 10;
					$checks[] = array(
						'id'       => 'keyword_density',
						'category' => 'advanced',
						'status'   => 'passed',
						'title'    => __( 'Keyword Density', 'rank-pro-seo' ),
						/* translators: 1: Variable */
						'message'  => sprintf( __( 'Keyword density is healthy at %1$s%% (%2$d occurrences).', 'rank-pro-seo' ), $density, $keyword_count ),
					);
				} elseif ( $density > 3.0 ) {
					$checks[] = array(
						'id'       => 'keyword_density',
						'category' => 'advanced',
						'status'   => 'warning',
						'title'    => __( 'Keyword Density High', 'rank-pro-seo' ),
						/* translators: 1: Variable */
						'message'  => sprintf( __( 'Keyword density is %1$s%% (%2$d times). Avoid keyword stuffing.', 'rank-pro-seo' ), $density, $keyword_count ),
					);
				} else {
					$checks[] = array(
						'id'       => 'keyword_density',
						'category' => 'advanced',
						'status'   => 'opportunity',
						'title'    => __( 'Keyword Density Low', 'rank-pro-seo' ),
						/* translators: 1: Variable */
						'message'  => sprintf( __( 'Keyword density is %s%%. Consider using your keyword naturally a few more times.', 'rank-pro-seo' ), $density ),
					);
				}
			}
		}

		// 2. SEO Title Length Checks
		if ( $title_len >= 30 && $title_len <= 65 ) {
			$score += 10;
			$checks[] = array(
				'id'       => 'title_length',
				'category' => 'basic',
				'status'   => 'passed',
				'title'    => __( 'SEO Title Length', 'rank-pro-seo' ),
				/* translators: 1: Variable */
				'message'  => sprintf( __( 'SEO title length is optimal (%d characters).', 'rank-pro-seo' ), $title_len ),
			);
		} elseif ( $title_len > 0 ) {
			$checks[] = array(
				'id'       => 'title_length',
				'category' => 'basic',
				'status'   => 'warning',
				'title'    => __( 'SEO Title Length', 'rank-pro-seo' ),
				/* translators: 1: Variable */
				'message'  => sprintf( __( 'SEO title is %d characters. Aim for 40-60 characters for best SERP display.', 'rank-pro-seo' ), $title_len ),
			);
		} else {
			$checks[] = array(
				'id'       => 'title_length',
				'category' => 'basic',
				'status'   => 'critical',
				'title'    => __( 'SEO Title Missing', 'rank-pro-seo' ),
				'message'  => __( 'Add an SEO title for search engine listings.', 'rank-pro-seo' ),
			);
		}

		// 3. Meta Description Length Checks
		if ( $desc_len >= 120 && $desc_len <= 165 ) {
			$score += 10;
			$checks[] = array(
				'id'       => 'desc_length',
				'category' => 'basic',
				'status'   => 'passed',
				'title'    => __( 'Meta Description Length', 'rank-pro-seo' ),
				/* translators: 1: Variable */
				'message'  => sprintf( __( 'Meta description length is optimal (%d characters).', 'rank-pro-seo' ), $desc_len ),
			);
		} elseif ( $desc_len > 0 ) {
			$score += 5;
			$checks[] = array(
				'id'       => 'desc_length',
				'category' => 'basic',
				'status'   => 'opportunity',
				'title'    => __( 'Meta Description Length', 'rank-pro-seo' ),
				/* translators: 1: Variable */
				'message'  => sprintf( __( 'Meta description is %d characters. Recommended is 120-160 characters.', 'rank-pro-seo' ), $desc_len ),
			);
		} else {
			$checks[] = array(
				'id'       => 'desc_length',
				'category' => 'basic',
				'status'   => 'warning',
				'title'    => __( 'Meta Description Missing', 'rank-pro-seo' ),
				'message'  => __( 'Provide a concise meta description to encourage clicks from search results.', 'rank-pro-seo' ),
			);
		}

		// 4. Content Depth & Word Count
		if ( $word_count >= 600 ) {
			$score += 10;
			$checks[] = array(
				'id'       => 'word_count',
				'category' => 'content',
				'status'   => 'passed',
				'title'    => __( 'Content Length', 'rank-pro-seo' ),
				/* translators: 1: Variable */
				'message'  => sprintf( __( 'Great job! Content contains %d words.', 'rank-pro-seo' ), $word_count ),
			);
		} elseif ( $word_count >= 300 ) {
			$score += 6;
			$checks[] = array(
				'id'       => 'word_count',
				'category' => 'content',
				'status'   => 'passed',
				'title'    => __( 'Content Length', 'rank-pro-seo' ),
				/* translators: 1: Variable */
				'message'  => sprintf( __( 'Content contains %d words (recommended: 600+ words).', 'rank-pro-seo' ), $word_count ),
			);
		} else {
			$checks[] = array(
				'id'       => 'word_count',
				'category' => 'content',
				'status'   => 'warning',
				'title'    => __( 'Thin Content', 'rank-pro-seo' ),
				/* translators: 1: Variable */
				'message'  => sprintf( __( 'Content is quite short (%d words). Expand with useful information.', 'rank-pro-seo' ), $word_count ),
			);
		}

		// 5. Headings Structure (H2, H3)
		$has_h2 = (bool) preg_match( '/<h2[^>]*>/i', $raw_content );
		$has_h3 = (bool) preg_match( '/<h3[^>]*>/i', $raw_content );
		if ( $has_h2 || $has_h3 ) {
			$score += 5;
			$checks[] = array(
				'id'       => 'subheadings',
				'category' => 'content',
				'status'   => 'passed',
				'title'    => __( 'Subheadings Structure', 'rank-pro-seo' ),
				'message'  => __( 'Content is well structured with H2/H3 subheadings.', 'rank-pro-seo' ),
			);
		} else {
			$checks[] = array(
				'id'       => 'subheadings',
				'category' => 'content',
				'status'   => 'opportunity',
				'title'    => __( 'Subheadings Missing', 'rank-pro-seo' ),
				'message'  => __( 'Add H2 and H3 subheadings to break up sections and improve readability.', 'rank-pro-seo' ),
			);
		}

		// 6. Links (Internal & External)
		$has_links = (bool) preg_match( '/<a\s[^>]*href=["\']([^"\']+)["\']/i', $raw_content );
		if ( $has_links ) {
			$score += 5;
			$checks[] = array(
				'id'       => 'links',
				'category' => 'content',
				'status'   => 'passed',
				'title'    => __( 'Links Present', 'rank-pro-seo' ),
				'message'  => __( 'Content contains links to guide readers and provide references.', 'rank-pro-seo' ),
			);
		} else {
			$checks[] = array(
				'id'       => 'links',
				'category' => 'content',
				'status'   => 'opportunity',
				'title'    => __( 'Add Links', 'rank-pro-seo' ),
				'message'  => __( 'Add relevant internal and external links to boost context and crawl depth.', 'rank-pro-seo' ),
			);
		}

		// 7. Images & ALT attributes
		$has_images = (bool) preg_match( '/<img/i', $raw_content );
		if ( $has_images ) {
			$has_alt = (bool) preg_match( '/<img[^>]+alt=["\'][^"\']+["\']/i', $raw_content );
			if ( $has_alt ) {
				$score += 5;
				$checks[] = array(
					'id'       => 'images_alt',
					'category' => 'content',
					'status'   => 'passed',
					'title'    => __( 'Image ALT Attributes', 'rank-pro-seo' ),
					'message'  => __( 'Images with descriptive ALT attributes found.', 'rank-pro-seo' ),
				);
			} else {
				$checks[] = array(
					'id'       => 'images_alt',
					'category' => 'content',
					'status'   => 'warning',
					'title'    => __( 'Missing Image ALT Attributes', 'rank-pro-seo' ),
					'message'  => __( 'Some images are missing ALT text for accessibility and search rankings.', 'rank-pro-seo' ),
				);
			}
		} else {
			$score += 3;
			$checks[] = array(
				'id'       => 'images_alt',
				'category' => 'content',
				'status'   => 'opportunity',
				'title'    => __( 'Add Media / Images', 'rank-pro-seo' ),
				'message'  => __( 'Adding visual media or charts can improve user engagement.', 'rank-pro-seo' ),
			);
		}

		// 8. Readability / Flesch Score
		if ( $flesch_score >= 60 ) {
			$score += 10;
			$checks[] = array(
				'id'       => 'readability',
				'category' => 'readability',
				'status'   => 'passed',
				'title'    => __( 'Readability Score', 'rank-pro-seo' ),
				/* translators: 1: Variable */
				'message'  => sprintf( __( 'Good reading ease (Flesch score: %d/100). Easy for most readers to understand.', 'rank-pro-seo' ), $flesch_score ),
			);
		} elseif ( $flesch_score >= 40 ) {
			$score += 5;
			$checks[] = array(
				'id'       => 'readability',
				'category' => 'readability',
				'status'   => 'opportunity',
				'title'    => __( 'Readability Score', 'rank-pro-seo' ),
				/* translators: 1: Variable */
				'message'  => sprintf( __( 'Moderate reading ease (Flesch score: %d/100). Consider shorter sentences.', 'rank-pro-seo' ), $flesch_score ),
			);
		} else {
			$checks[] = array(
				'id'       => 'readability',
				'category' => 'readability',
				'status'   => 'warning',
				'title'    => __( 'Readability Complex', 'rank-pro-seo' ),
				/* translators: 1: Variable */
				'message'  => sprintf( __( 'Flesch score is %d/100. Use simpler words and shorter paragraphs.', 'rank-pro-seo' ), $flesch_score ),
			);
		}

		$final_score = min( 100, max( 0, $score ) );

		return array(
			'score'       => $final_score,
			'label'       => self::label( $final_score ),
			'word_count'  => $word_count,
			'flesch_score'=> $flesch_score,
			'checks'      => $checks,
		);
	}

	/**
	 * Calculate Flesch Reading Ease score.
	 *
	 * @param string $text Clean text.
	 * @return int
	 */
	public static function calculate_flesch_score( string $text ): int {
		$words = str_word_count( $text );
		if ( $words < 20 ) {
			return 70; // Default reasonable score for short snippets.
		}

		// Count sentences.
		$sentences = max( 1, preg_match_all( '/[.!?]+(\s|$)/', $text, $matches ) );

		// Estimate syllables by counting vowel sequences.
		$syllable_count = 0;
		$word_array     = preg_split( '/\s+/', mb_strtolower( $text ) );
		if ( is_array( $word_array ) ) {
			foreach ( $word_array as $w ) {
				$clean = preg_replace( '/[^a-z]/', '', $w );
				if ( ! empty( $clean ) ) {
					$syllables = preg_match_all( '/[aeiouy]{1,2}/', $clean, $m );
					$syllable_count += max( 1, $syllables );
				}
			}
		}

		$score = 206.835 - ( 1.015 * ( $words / $sentences ) ) - ( 84.6 * ( $syllable_count / $words ) );
		return (int) round( max( 0, min( 100, $score ) ) );
	}

	/**
	 * Score label.
	 *
	 * @param int $score Score.
	 * @return string
	 */
	public static function label( int $score ): string {
		if ( $score >= 85 ) {
			return __( 'Excellent', 'rank-pro-seo' );
		}
		if ( $score >= 70 ) {
			return __( 'Good', 'rank-pro-seo' );
		}
		if ( $score >= 45 ) {
			return __( 'Needs Work', 'rank-pro-seo' );
		}
		return __( 'Poor', 'rank-pro-seo' );
	}
}
