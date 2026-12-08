<?php
/**
 * Audit engine — computes weighted SEO scores and suggestions.
 *
 * @package AuditWaveSEO
 * @since   1.0.0
 */

namespace Shyhan\AuditWaveSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DOMDocument;

/**
 * Audit engine for individual posts/pages.
 */
class AWSEO_Audit {

	/**
	 * Core instance.
	 *
	 * @var AWSEO_Core
	 */
	protected $core;

	/**
	 * Constructor.
	 *
	 * @param AWSEO_Core $core Core instance.
	 */
	public function __construct( AWSEO_Core $core ) {
		$this->core = $core;
	}

	/**
	 * Get full audit report for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public function get_audit_report( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post || ! is_a( $post, 'WP_Post' ) ) {
			return $this->empty_report();
		}

		try {
			$content_data = $this->get_post_content( $post );

			$checks = [
				'title'       => $this->analyze_title( $post ),
				'description' => $this->analyze_meta_description( $post ),
				'slug'        => $this->analyze_slug( $post ),
				'headings'    => $this->analyze_headings( $content_data ),
				'images'      => $this->analyze_images( $content_data ),
				'wordcount'   => $this->analyze_wordcount( $content_data ),
				'links'       => $this->analyze_links( $content_data ),
			];

			/**
			 * Filter audit checks.
			 *
			 * @since 2.0.0
			 * @param array $checks   Audit checks.
			 * @param int   $post_id  Post ID.
			 * @param array $content_data Content data.
			 */
			$checks = apply_filters( 'awseo_audit_checks', $checks, $post_id, $content_data );

			$weights = $this->get_default_weights();

			/**
			 * Filter audit weights.
			 *
			 * @since 2.0.0
			 * @param array $weights Audit weights.
			 */
			$weights = apply_filters( 'awseo_audit_weights', $weights );

			$score       = $this->calculate_score( $checks, $weights );
			$suggestions = $this->generate_suggestions( $checks );

			return [
				'score'       => (int) $score,
				'checks'      => $checks,
				'suggestions' => $suggestions,
				'timestamp'   => time(),
			];
		} catch ( \Exception $e ) {
			return $this->empty_report();
		}
	}

	/**
	 * Get default weights.
	 *
	 * @return array
	 */
	protected function get_default_weights() {
		return [
			'title'       => 15,
			'description' => 15,
			'slug'        => 10,
			'headings'    => 20,
			'images'      => 15,
			'wordcount'   => 15,
			'links'       => 10,
		];
	}

	/**
	 * Generate empty report structure.
	 *
	 * @return array
	 */
	protected function empty_report() {
		return [
			'score'       => 0,
			'checks'      => [],
			'suggestions' => [],
			'timestamp'   => time(),
		];
	}

	/**
	 * Get post content and parse with DOMDocument.
	 *
	 * @param WP_Post $post Post object.
	 * @return array
	 * @throws \Exception If DOM parsing fails.
	 */
	protected function get_post_content( \WP_Post $post ) {
		$content = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		$html = mb_convert_encoding( '<div>' . $content . '</div>', 'HTML-ENTITIES', 'UTF-8' );

		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		$errors = libxml_get_errors();
		libxml_clear_errors();

		if ( ! $dom->documentElement ) {
			throw new \Exception( 'Failed to parse post content.' );
		}

		return [
			'content' => $content,
			'dom'     => $dom,
		];
	}

	/**
	 * Analyze post title.
	 *
	 * @param WP_Post $post Post object.
	 * @return array
	 */
	protected function analyze_title( \WP_Post $post ) {
		$title_text = wp_strip_all_tags( (string) $post->post_title );
		$length     = mb_strlen( $title_text );

		if ( $length >= 10 && $length <= 60 ) {
			$score  = 100;
			$status = __( 'Title length is ideal (10–60 chars).', 'auditwave-seo' );
		} elseif ( $length < 10 ) {
			$score  = 40;
			$status = __( 'Title is very short—add descriptive words and your primary keyword.', 'auditwave-seo' );
		} else {
			$score  = 80;
			$status = __( 'Title is long—consider shortening and placing the main keyword earlier.', 'auditwave-seo' );
		}

		return [
			'score'   => (int) $score,
			'status'  => $status,
			'details' => [ 'length' => $length ],
		];
	}

	/**
	 * Analyze meta description.
	 *
	 * @param WP_Post $post Post object.
	 * @return array
	 */
	protected function analyze_meta_description( \WP_Post $post ) {
		$desc = '';

		// Check common SEO plugin meta descriptions.
		$yoast_desc   = get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true );
		$rank_desc    = get_post_meta( $post->ID, 'rank_math_description', true );
		$aioseop_desc = get_post_meta( $post->ID, '_aioseop_description', true );
		$seopress_desc = get_post_meta( $post->ID, '_seopress_titles_desc', true );

		if ( ! empty( $yoast_desc ) ) {
			$desc = $yoast_desc;
		} elseif ( ! empty( $rank_desc ) ) {
			$desc = $rank_desc;
		} elseif ( ! empty( $aioseop_desc ) ) {
			$desc = $aioseop_desc;
		} elseif ( ! empty( $seopress_desc ) ) {
			$desc = $seopress_desc;
		} elseif ( ! empty( $post->post_excerpt ) ) {
			$desc = $post->post_excerpt;
		}

		$length = mb_strlen( wp_strip_all_tags( (string) $desc ) );

		if ( $length >= 100 && $length <= 160 ) {
			$score  = 100;
			$status = __( 'Meta description length is ideal (100–160 chars).', 'auditwave-seo' );
		} elseif ( $length > 0 && $length < 100 ) {
			$score  = 60;
			$status = __( 'Meta description is short—consider expanding to about 120–155 characters.', 'auditwave-seo' );
		} elseif ( $length > 160 ) {
			$score  = 80;
			$status = __( 'Meta description is long and may be truncated in search results.', 'auditwave-seo' );
		} else {
			$score  = 30;
			$status = __( 'No meta description found.', 'auditwave-seo' );
		}

		return [
			'score'   => (int) $score,
			'status'  => $status,
			'details' => [ 'length' => $length ],
		];
	}

	/**
	 * Analyze URL slug.
	 *
	 * @param WP_Post $post Post object.
	 * @return array
	 */
	protected function analyze_slug( \WP_Post $post ) {
		$permalink = get_permalink( $post->ID );
		if ( ! $permalink ) {
			return [
				'score'   => 30,
				'status'  => __( 'Unable to retrieve permalink for this post.', 'auditwave-seo' ),
				'details' => [ 'slug' => '', 'length' => 0 ],
			];
		}

		$slug = trim( basename( $permalink ) );
		$len  = mb_strlen( $slug );

		if ( $len === 0 ) {
			$score  = 30;
			$status = __( 'Empty slug—set a proper URL slug.', 'auditwave-seo' );
		} elseif ( $len > 50 ) {
			$score  = 50;
			$status = __( 'Slug is very long—keep it short and focused on the main keyword.', 'auditwave-seo' );
		} elseif ( strpos( $slug, '_' ) !== false ) {
			$score  = 75;
			$status = __( 'Slug uses underscores—prefer hyphens (-) for readability.', 'auditwave-seo' );
		} else {
			$score  = 95;
			$status = __( 'Slug looks good.', 'auditwave-seo' );
		}

		return [
			'score'   => (int) $score,
			'status'  => $status,
			'details' => [ 'slug' => $slug, 'length' => $len ],
		];
	}

	/**
	 * Analyze heading structure.
	 *
	 * @param array $content_data Content data.
	 * @return array
	 */
	protected function analyze_headings( array $content_data ) {
		$dom     = $content_data['dom'];
		$h1count = (int) $dom->getElementsByTagName( 'h1' )->length;
		$h2count = (int) $dom->getElementsByTagName( 'h2' )->length;
		$h3count = (int) $dom->getElementsByTagName( 'h3' )->length;

		if ( $h1count === 1 ) {
			$score  = ( $h2count >= 1 ) ? 100 : 80;
			$status = ( $h2count >= 1 )
				? __( 'One H1 and H2s present—ideal structure.', 'auditwave-seo' )
				: __( 'One H1 found but no H2s—consider adding H2s for sections.', 'auditwave-seo' );
		} elseif ( $h1count === 0 ) {
			$score  = 10;
			$status = __( 'No H1 heading found—this is a critical structural issue.', 'auditwave-seo' );
		} else {
			$score  = 40;
			$status = __( 'Multiple H1 headings found—aim for a single H1 per page.', 'auditwave-seo' );
		}

		return [
			'score'   => (int) $score,
			'status'  => $status,
			'details' => [
				'h1count' => $h1count,
				'h2count' => $h2count,
				'h3count' => $h3count,
			],
		];
	}

	/**
	 * Analyze images and ALT text.
	 *
	 * @param array $content_data Content data.
	 * @return array
	 */
	protected function analyze_images( array $content_data ) {
		$images  = $content_data['dom']->getElementsByTagName( 'img' );
		$total   = (int) $images->length;
		$missing = 0;

		if ( $total > 0 ) {
			foreach ( $images as $img ) {
				if ( trim( $img->getAttribute( 'alt' ) ) === '' ) {
					$missing++;
				}
			}
			$with_alt = $total - $missing;
			$score    = (int) round( $with_alt / max( 1, $total ) * 100 );
			$status   = sprintf(
				/* translators: 1: images with ALT, 2: total images */
				_n( '%1$d/%2$d image has ALT text.', '%1$d/%2$d images have ALT text.', $total, 'auditwave-seo' ),
				$with_alt,
				$total
			);
		} else {
			$score  = 40;
			$status = __( 'No images found. Add relevant images to improve engagement and SEO.', 'auditwave-seo' );
		}

		return [
			'score'   => (int) $score,
			'status'  => $status,
			'details' => [ 'total' => $total, 'missing_alt' => $missing ],
		];
	}

	/**
	 * Analyze word count (UTF-8 safe).
	 *
	 * @param array $content_data Content data.
	 * @return array
	 */
	protected function analyze_wordcount( array $content_data ) {
		$text  = wp_strip_all_tags( (string) ( $content_data['content'] ?? '' ) );
		$count = preg_match_all( '/\p{L}+/u', $text );

		if ( false === $count ) {
			$count = 0;
		}

		if ( $count >= 2000 ) {
			$score  = 100;
			$status = __( 'Excellent word count. This is comprehensive, long-form content.', 'auditwave-seo' );
		} elseif ( $count >= 1500 ) {
			$score  = 95;
			$status = __( 'Great word count for a detailed article.', 'auditwave-seo' );
		} elseif ( $count >= 900 ) {
			$score  = 80;
			$status = __( 'Good word count, meets the threshold for substantial content.', 'auditwave-seo' );
		} elseif ( $count >= 300 ) {
			$score  = 60;
			$status = __( 'Fair word count, but consider expanding to 900 words for better ranking potential.', 'auditwave-seo' );
		} else {
			$score  = 20;
			$status = __( 'Low word count—thin content. Aim for at least 300 words.', 'auditwave-seo' );
		}

		return [
			'score'   => (int) $score,
			'status'  => $status,
			'details' => [ 'count' => (int) $count ],
		];
	}

	/**
	 * Analyze links in content.
	 *
	 * @param array $content_data Content data.
	 * @return array
	 */
	protected function analyze_links( array $content_data ) {
		$dom           = $content_data['dom'];
		$anchors       = $dom->getElementsByTagName( 'a' );
		$total_links   = (int) $anchors->length;
		$internal      = 0;
		$external      = 0;
		$missing_title = 0;

		$site_url = home_url();

		foreach ( $anchors as $a ) {
			$href = $a->getAttribute( 'href' );
			$title = trim( $a->getAttribute( 'title' ) );
			$text  = trim( $a->textContent );

			if ( empty( $title ) && empty( $text ) ) {
				$missing_title++;
			}

			if ( strpos( $href, $site_url ) === 0 || strpos( $href, '/' ) === 0 || strpos( $href, '#' ) === 0 ) {
				$internal++;
			} elseif ( filter_var( $href, FILTER_VALIDATE_URL ) ) {
				$external++;
			}
		}

		if ( $total_links === 0 ) {
			$score  = 40;
			$status = __( 'No links found. Add internal and external links to improve SEO.', 'auditwave-seo' );
		} else {
			$score  = 100;
			if ( $internal === 0 ) {
				$score -= 20;
			}
			if ( $external === 0 ) {
				$score -= 15;
			}
			if ( $missing_title > 0 ) {
				$score -= min( 20, $missing_title * 5 );
			}
			$score = max( 0, $score );
			$status = sprintf(
				/* translators: 1: internal links, 2: external links */
				__( '%1$d internal and %2$d external links found.', 'auditwave-seo' ),
				$internal,
				$external
			);
		}

		return [
			'score'   => (int) $score,
			'status'  => $status,
			'details' => [
				'total_links'   => $total_links,
				'internal'      => $internal,
				'external'      => $external,
				'missing_title' => $missing_title,
			],
		];
	}

	/**
	 * Calculate weighted score.
	 *
	 * @param array $checks  Audit checks.
	 * @param array $weights Weights.
	 * @return float
	 */
	protected function calculate_score( array $checks, array $weights ) {
		$total = 0;
		foreach ( $weights as $key => $w ) {
			$total += ( (int) ( $checks[ $key ]['score'] ?? 0 ) ) * $w / 100;
		}
		return min( 100, round( $total ) );
	}

	/**
	 * Generate suggestions based on checks.
	 *
	 * @param array $checks Audit checks.
	 * @return array
	 */
	protected function generate_suggestions( array $checks ) {
		$suggestions = [];

		if ( ( $checks['title']['score'] ?? 100 ) < 70 ) {
			$suggestions[] = __( 'Improve the title to be between 10–60 characters and include the primary keyword.', 'auditwave-seo' );
		}
		if ( ( $checks['description']['score'] ?? 100 ) < 50 ) {
			$suggestions[] = __( 'Add a meta description (100–160 characters) to improve search appearance and CTR.', 'auditwave-seo' );
		}
		if ( ( $checks['slug']['score'] ?? 100 ) < 80 ) {
			$suggestions[] = __( 'Set a short, readable URL slug with hyphens (-) that includes your target keyword.', 'auditwave-seo' );
		}
		if ( ( $checks['headings']['details']['h1count'] ?? 1 ) !== 1 ) {
			$suggestions[] = __( 'Add exactly one H1 heading that clearly reflects the page topic.', 'auditwave-seo' );
		}
		if ( ( $checks['headings']['details']['h2count'] ?? 1 ) < 1 ) {
			$suggestions[] = __( 'Add H2 headings to break content into clear sections and improve scannability.', 'auditwave-seo' );
		}
		if ( ( $checks['images']['details']['total'] ?? 1 ) < 1 ) {
			$suggestions[] = __( 'Add relevant images to the content to improve user engagement.', 'auditwave-seo' );
		} elseif ( ( $checks['images']['details']['missing_alt'] ?? 0 ) > 0 ) {
			$suggestions[] = sprintf(
				/* translators: %d: number of images missing alt */
				_n( 'Add ALT text to %d image to improve accessibility and SEO.', 'Add ALT text to %d images to improve accessibility and SEO.', (int) $checks['images']['details']['missing_alt'], 'auditwave-seo' ),
				(int) $checks['images']['details']['missing_alt']
			);
		}
		if ( ( $checks['wordcount']['score'] ?? 100 ) < 70 ) {
			$suggestions[] = __( 'Increase the content length to at least 900 words to cover the topic more comprehensively.', 'auditwave-seo' );
		}
		if ( ( $checks['links']['details']['internal'] ?? 0 ) < 1 ) {
			$suggestions[] = __( 'Add internal links to related posts or pages to improve site structure.', 'auditwave-seo' );
		}
		if ( ( $checks['links']['details']['external'] ?? 0 ) < 1 ) {
			$suggestions[] = __( 'Add external links to authoritative sources to improve content credibility.', 'auditwave-seo' );
		}

		/**
		 * Filter suggestions.
		 *
		 * @since 2.0.0
		 * @param array $suggestions Generated suggestions.
		 * @param array $checks      Audit checks.
		 */
		return apply_filters( 'awseo_audit_suggestions', $suggestions, $checks );
	}
}
