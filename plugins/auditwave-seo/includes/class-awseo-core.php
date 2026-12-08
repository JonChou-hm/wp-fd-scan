<?php
/**
 * Core class for the AuditWave SEO plugin.
 *
 * @package AuditWaveSEO
 * @since   1.0.0
 */

namespace Shyhan\AuditWaveSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core functionality and constants.
 */
class AWSEO_Core {

	/**
	 * Score thresholds.
	 */
	const SCORE_THRESHOLD_GREAT   = 90;
	const SCORE_THRESHOLD_WARNING = 70;

	/**
	 * Status labels.
	 */
	const STATUS_GREAT     = 'Great';
	const STATUS_NEEDS_FIX = 'Needs Fix';
	const STATUS_POOR      = 'Poor';

	/**
	 * Scan limit for performance.
	 */
	const SCAN_LIMIT = 200;

	/**
	 * Cache expiry in seconds (7 days).
	 */
	const CACHE_EXPIRY = WEEK_IN_SECONDS;

	/**
	 * Supported post types.
	 *
	 * @var array
	 */
	protected $supported_post_types = [ 'post', 'page' ];

	/**
	 * All post statuses.
	 *
	 * @var array
	 */
	protected $post_statuses = [];

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->post_statuses = get_post_stati();

		/**
		 * Filter supported post types.
		 *
		 * @since 2.0.0
		 * @param array $post_types Array of supported post types.
		 */
		$this->supported_post_types = apply_filters( 'awseo_supported_post_types', $this->supported_post_types );
	}

	/**
	 * Get supported post types.
	 *
	 * @return array
	 */
	public function get_supported_post_types() {
		return $this->supported_post_types;
	}

	/**
	 * Get all post statuses.
	 *
	 * @return array
	 */
	public function get_post_statuses() {
		return $this->post_statuses;
	}

	/**
	 * Get score threshold label.
	 *
	 * @param int $score The score.
	 * @return string
	 */
	public function get_score_label( $score ) {
		if ( $score >= self::SCORE_THRESHOLD_GREAT ) {
			return self::STATUS_GREAT;
		} elseif ( $score >= self::SCORE_THRESHOLD_WARNING ) {
			return self::STATUS_NEEDS_FIX;
		}
		return self::STATUS_POOR;
	}

	/**
	 * Get score CSS class.
	 *
	 * @param int $score The score.
	 * @return string
	 */
	public function get_score_class( $score ) {
		if ( $score >= self::SCORE_THRESHOLD_GREAT ) {
			return 'awseo-score-good';
		} elseif ( $score >= self::SCORE_THRESHOLD_WARNING ) {
			return 'awseo-score-warning';
		}
		return 'awseo-score-bad';
	}

	/**
	 * Get audit tips for UI.
	 *
	 * @return array
	 */
	public function get_audit_tips() {
		return [
			'title'       => [
				'tip' => __( 'Ensure your title is engaging and includes your primary keyword near the beginning. Keep it under 60 characters to prevent truncation.', 'auditwave-seo' ),
			],
			'description' => [
				'tip' => __( 'The meta description should be compelling, accurate, and include a call-to-action or benefit. Limit it to about 155 characters.', 'auditwave-seo' ),
			],
			'slug'        => [
				'tip' => __( 'Keep your URL slug short, readable, and include your main keyword. Avoid stop words and use hyphens to separate words.', 'auditwave-seo' ),
			],
			'headings'    => [
				'tip' => __( 'Use a clear heading structure—one H1 tag, followed by H2 tags for main sections, and H3/H4 for sub-sections. Headings guide both users and search engines.', 'auditwave-seo' ),
			],
			'images'      => [
				'tip' => __( 'All meaningful images must have descriptive ALT text. This improves accessibility and helps search engines understand the image content. Keep file sizes small for faster loading.', 'auditwave-seo' ),
			],
			'wordcount'   => [
				'tip' => __( 'Content length is important. Aim for at least 300 words for informational posts. Deeper topics may require 1000 words for comprehensive coverage.', 'auditwave-seo' ),
			],
			'links'       => [
				'tip' => __( 'Include both internal and external links to provide context and credibility. Broken links hurt user experience and SEO.', 'auditwave-seo' ),
			],
		];
	}
}
