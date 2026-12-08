<?php
/**
 * SEO Health score and impact tiers per issue code.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Health_Score {

	public const TIER_CRITICAL = 'critical';
	public const TIER_HIGH     = 'high';
	public const TIER_MEDIUM   = 'medium';
	public const TIER_LOW      = 'low';

	private const PENALTY_CRITICAL = 15;
	private const PENALTY_HIGH     = 10;
	private const PENALTY_MEDIUM   = 6;
	private const PENALTY_LOW      = 3;

	/** Max total deduction from broken_link issues on one post. */
	private const BROKEN_LINK_CAP = 30;

	/**
	 * Impact tier for an issue code.
	 *
	 * @param string $code Issue code from audit rules.
	 */
	public static function tier_for_code( string $code ): string {
		$map = self::tier_map();

		return $map[ $code ] ?? self::TIER_LOW;
	}

	/**
	 * @return array<string, string> code => tier
	 */
	public static function tier_map(): array {
		return array(
			'broken_link'              => self::TIER_CRITICAL,
			'missing_h1'               => self::TIER_HIGH,
			'title_duplicate'          => self::TIER_HIGH,
			'title_generic'            => self::TIER_HIGH,
			'thin_content'             => self::TIER_MEDIUM,
			'title_short'              => self::TIER_MEDIUM,
			'title_h1_mismatch'        => self::TIER_MEDIUM,
			'heading_skip'             => self::TIER_MEDIUM,
			'missing_meta_description' => self::TIER_MEDIUM,
			'missing_image_alt'        => self::TIER_LOW,
			'title_long'               => self::TIER_LOW,
			'no_headings'              => self::TIER_LOW,
			'no_internal_links'        => self::TIER_LOW,
			'missing_excerpt'          => self::TIER_LOW,
			'meta_description_long'    => self::TIER_LOW,
			'missing_schema_jsonld'    => self::TIER_LOW,
			'missing_faq'              => self::TIER_LOW,
			'missing_faq_schema'       => self::TIER_LOW,
			'stale_modified'           => self::TIER_LOW,
			'stale_published'          => self::TIER_LOW,
		);
	}

	/**
	 * @return string[]
	 */
	public static function tier_order(): array {
		return array(
			self::TIER_CRITICAL,
			self::TIER_HIGH,
			self::TIER_MEDIUM,
			self::TIER_LOW,
		);
	}

	/**
	 * @return array<string, string>
	 */
	public static function tier_labels(): array {
		return array(
			self::TIER_CRITICAL => __( 'Critical', 'boorsuc-seo' ),
			self::TIER_HIGH     => __( 'High', 'boorsuc-seo' ),
			self::TIER_MEDIUM   => __( 'Medium', 'boorsuc-seo' ),
			self::TIER_LOW      => __( 'Low', 'boorsuc-seo' ),
		);
	}

	/**
	 * Points deducted for one occurrence at a tier.
	 *
	 * @param string $tier critical|high|medium|low.
	 */
	public static function penalty_for_tier( string $tier ): int {
		switch ( $tier ) {
			case self::TIER_CRITICAL:
				return self::PENALTY_CRITICAL;
			case self::TIER_HIGH:
				return self::PENALTY_HIGH;
			case self::TIER_MEDIUM:
				return self::PENALTY_MEDIUM;
			default:
				return self::PENALTY_LOW;
		}
	}

	/**
	 * Compute health from audit findings that are not marked resolved.
	 * Left-unsolved (dismissed) issues still reduce the score; only resolved issues are excluded.
	 *
	 * @param array<int, array<string, mixed>> $issues Issues affecting score (open or dismissed).
	 * @return array{
	 *   score:int,
	 *   deductions:array<int, array{code:string,tier:string,points:int,message:string}>,
	 *   by_tier:array<string, array<int, array<string, mixed>>>,
	 *   tier_counts:array<string, int>
	 * }
	 */
	public static function calculate( array $issues ): array {
		$deductions    = array();
		$by_tier       = array_fill_keys( self::tier_order(), array() );
		$tier_counts   = array_fill_keys( self::tier_order(), 0 );
		$seen_codes    = array();
		$broken_total  = 0;
		$total_penalty = 0;

		foreach ( $issues as $issue ) {
			if ( ! is_array( $issue ) ) {
				continue;
			}

			$code    = sanitize_key( (string) ( $issue['code'] ?? '' ) );
			$tier    = self::tier_for_code( $code );
			$message = (string) ( $issue['message'] ?? '' );

			$by_tier[ $tier ][] = $issue;
			++$tier_counts[ $tier ];

			if ( 'broken_link' === $code ) {
				$points = self::PENALTY_CRITICAL;
				$room   = self::BROKEN_LINK_CAP - $broken_total;
				if ( $room <= 0 ) {
					continue;
				}
				$points       = min( $points, $room );
				$broken_total += $points;
			} else {
				if ( isset( $seen_codes[ $code ] ) ) {
					continue;
				}
				$seen_codes[ $code ] = true;
				$points              = self::penalty_for_tier( $tier );
			}

			$total_penalty += $points;
			$deductions[]   = array(
				'code'    => $code,
				'tier'    => $tier,
				'points'  => $points,
				'message' => $message,
			);
		}

		$score = max( 0, min( 100, 100 - $total_penalty ) );

		return array(
			'score'       => (int) $score,
			'deductions'  => $deductions,
			'by_tier'     => $by_tier,
			'tier_counts' => $tier_counts,
		);
	}

	/**
	 * Average per-post health across audited items (excludes only resolved issues).
	 *
	 * @param array<int, array<string, mixed>> $items Audit rows.
	 */
	public static function site_average( array $items ): int {
		if ( empty( $items ) ) {
			return 100;
		}

		$total = 0;

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$post_id = (int) ( $item['post_id'] ?? 0 );
			$issues  = is_array( $item['issues'] ?? null ) ? $item['issues'] : array();

			if ( $post_id > 0 && ! empty( $issues ) ) {
				$status_map = Issue_Status::get_map( $post_id );
				$issues     = Issue_Status::with_status( $issues, $status_map );
				$issues     = Issue_Status::affects_score( $issues );
			}

			$total += self::calculate( $issues )['score'];
		}

		return (int) round( $total / count( $items ) );
	}

	/**
	 * CSS modifier for score bands.
	 *
	 * @param int $score 0–100.
	 */
	public static function score_band( int $score ): string {
		if ( $score >= 80 ) {
			return 'good';
		}
		if ( $score >= 60 ) {
			return 'fair';
		}
		if ( $score >= 40 ) {
			return 'poor';
		}

		return 'bad';
	}

	/**
	 * Flat list of issues sorted Critical → Low (for table display).
	 *
	 * @param array<int, array<string, mixed>> $issues
	 * @return array<int, array<string, mixed>>
	 */
	public static function sort_issues_by_tier( array $issues ): array {
		$rank = array_flip( self::tier_order() );

		usort(
			$issues,
			static function ( array $a, array $b ) use ( $rank ): int {
				$ta = $rank[ self::tier_for_code( (string) ( $a['code'] ?? '' ) ) ] ?? 99;
				$tb = $rank[ self::tier_for_code( (string) ( $b['code'] ?? '' ) ) ] ?? 99;

				return $ta <=> $tb;
			}
		);

		return $issues;
	}

	/**
	 * Issues that still affect SEO Health for a stored audit row.
	 *
	 * @param array<string, mixed> $item Audit row.
	 * @return array<int, array<string, mixed>>
	 */
	public static function score_issues_for_item( array $item ): array {
		$post_id = (int) ( $item['post_id'] ?? 0 );
		$issues  = is_array( $item['issues'] ?? null ) ? $item['issues'] : array();

		if ( $post_id <= 0 || empty( $issues ) ) {
			return $issues;
		}

		$status_map = Issue_Status::get_map( $post_id );

		return Issue_Status::affects_score( Issue_Status::with_status( $issues, $status_map ) );
	}

	/**
	 * Open issues for a stored audit row (actionable, not left unsolved).
	 *
	 * @param array<string, mixed> $item Audit row.
	 * @return array<int, array<string, mixed>>
	 */
	public static function open_issues_for_item( array $item ): array {
		$post_id = (int) ( $item['post_id'] ?? 0 );
		$issues  = is_array( $item['issues'] ?? null ) ? $item['issues'] : array();

		if ( $post_id <= 0 || empty( $issues ) ) {
			return $issues;
		}

		$status_map = Issue_Status::get_map( $post_id );

		return Issue_Status::open_only( Issue_Status::with_status( $issues, $status_map ) );
	}
}
