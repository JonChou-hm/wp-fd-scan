<?php
/** Deterministic Review Intelligence snapshot and schema safety helpers. */

defined( 'ABSPATH' ) || exit;

final class VBRIL_Insights {
	public static function invalidate(): void {
		$bump = (int) get_option( 'vbril_insights_cache_bump', 0 );
		update_option( 'vbril_insights_cache_bump', $bump + 1, false );
	}

	public static function snapshot( ?array $settings = null ): array {
		$settings = is_array( $settings ) ? $settings : VBRIL_Config::saved();
		$key      = 'vbril_snapshot_' . md5(
			wp_json_encode(
				array(
					'bump'     => (int) get_option( 'vbril_insights_cache_bump', 0 ),
					'settings'  => self::snapshot_signature( $settings ),
					'statuses'  => self::status_signature(),
				)
			)
		);
		$cached   = get_transient( $key );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}
		$snapshot = self::build_snapshot( $settings );
		set_transient( $key, $snapshot, 5 * MINUTE_IN_SECONDS );
		return $snapshot;
	}

	public static function schema_state( array $reviews, array $config, bool $demo = false ): array {
		$enabled             = ! empty( $config['schema'] );
		$eligible_reviews    = array();
		$excluded_pending    = 0;
		$excluded_draft      = 0;
		$excluded_trash      = 0;
		$excluded_demo       = 0;
		$excluded_rating     = 0;
		$excluded_missing    = 0;
		$excluded_other      = 0;

		foreach ( $reviews as $review ) {
			$source = sanitize_key( (string) ( $review['source'] ?? '' ) );
			if ( 'google' === $source ) {
				++$excluded_other;
				continue;
			}
			$status = sanitize_key( (string) ( $review['status'] ?? 'publish' ) );
			if ( $demo || ! empty( $review['demo'] ) ) {
				++$excluded_demo;
				continue;
			}
			if ( 'publish' !== $status ) {
				if ( 'pending' === $status ) {
					++$excluded_pending;
				} elseif ( 'draft' === $status ) {
					++$excluded_draft;
				} elseif ( 'trash' === $status ) {
					++$excluded_trash;
				} else {
					++$excluded_other;
				}
				continue;
			}

			$rating = absint( $review['rating'] ?? 0 );
			$name   = trim( sanitize_text_field( (string) ( $review['name'] ?? '' ) ) );
			$text   = trim( sanitize_textarea_field( (string) ( $review['text'] ?? '' ) ) );
			if ( $rating < 1 || $rating > 5 ) {
				++$excluded_rating;
				continue;
			}
			if ( '' === $name || '' === $text ) {
				++$excluded_missing;
				continue;
			}

			$eligible_reviews[] = array(
				'@type'        => 'Review',
				'author'       => array(
					'@type' => 'Person',
					'name'  => $name,
				),
				'reviewBody'   => wp_strip_all_tags( $text ),
				'reviewRating' => array(
					'@type'       => 'Rating',
					'ratingValue' => $rating,
					'bestRating'  => 5,
				),
			);
		}

		$eligible_count = count( $eligible_reviews );
		$published_count = self::count_reviews( $reviews, 'publish' );
		$status = 'Disabled';
		if ( $enabled ) {
			if ( $eligible_count > 0 ) {
				$status = 'Ready';
			} elseif ( $published_count > 0 && ( $excluded_rating > 0 || $excluded_missing > 0 ) ) {
				$status = 'Needs attention';
			} else {
				$status = 'No eligible reviews';
			}
		}

		return array(
			'enabled'                 => $enabled,
			'status'                  => $status,
			'eligible_reviews'        => $eligible_reviews,
			'eligible_count'          => $eligible_count,
			'published_count'         => $published_count,
			'pending_excluded'        => $excluded_pending,
			'draft_excluded'          => $excluded_draft,
			'trash_excluded'          => $excluded_trash,
			'invalid_rating_excluded'  => $excluded_rating,
			'missing_context_excluded' => $excluded_missing,
			'demo_excluded'           => $excluded_demo,
			'other_excluded'          => $excluded_other,
			'context_available'       => $eligible_count > 0,
			'can_render'              => $enabled && $eligible_count > 0,
			'message'                 => self::schema_message( $enabled, $status, $eligible_count, $published_count, $excluded_rating, $excluded_missing ),
		);
	}

	private static function build_snapshot( array $settings ): array {
		$records = self::records();
		$summary = array(
			'publish' => self::count_reviews( $records, 'publish' ),
			'pending' => self::count_reviews( $records, 'pending' ),
			'draft'   => self::count_reviews( $records, 'draft' ),
			'trash'   => self::count_reviews( $records, 'trash' ),
		);
		$published = array_values(
			array_filter(
				$records,
				static fn( array $record ): bool => 'publish' === ( $record['status'] ?? '' )
			)
		);
		$schema   = self::schema_state( $records, array( 'schema' => VBRIL_Config::review_schema_enabled() ) );
		$eligible = self::eligible_for_display( $published, $settings );
		$ages     = self::age_stats( $published );
		$rating   = self::rating_stats( $published );
		$sources  = self::source_stats( $published );
		$images   = self::field_percentage( $published, static fn( array $record ): bool => ! empty( $record['photo'] ) );
		$dates    = self::field_percentage( $published, static fn( array $record ): bool => self::valid_date( (string) ( $record['date'] ?? '' ) ) );
		$proven   = self::field_percentage( $published, static fn( array $record ): bool => in_array( (string) ( $record['source'] ?? '' ), array( 'website', 'manual' ), true ) );

		$components = array(
			'volume'     => array(
				'label' => __( 'Review volume and coverage', 'vanblaisa-review-intelligence-lite' ),
				'rule'  => __( 'Published reviews are scored from 0 to 15 using a 12-review ceiling.', 'vanblaisa-review-intelligence-lite' ),
				'score' => self::volume_score( $summary['publish'] ),
				'max'   => 15,
			),
			'freshness'  => array(
				'label' => __( 'Review freshness', 'vanblaisa-review-intelligence-lite' ),
				'rule'  => __( 'Newest published review age is scored from 0 to 20 with 30-day steps.', 'vanblaisa-review-intelligence-lite' ),
				'score' => self::freshness_score( $ages['newest_days'] ),
				'max'   => 20,
			),
			'sources'    => array(
				'label' => __( 'Source diversity', 'vanblaisa-review-intelligence-lite' ),
				'rule'  => __( 'One local source scores 8 and both local sources score 15.', 'vanblaisa-review-intelligence-lite' ),
				'score' => self::source_diversity_score( $sources['distinct_count'] ),
				'max'   => 15,
			),
			'rating'     => array(
				'label' => __( 'Rating health', 'vanblaisa-review-intelligence-lite' ),
				'rule'  => __( 'Average rating is scaled linearly from 3.0 to 5.0 into 0 to 15 points.', 'vanblaisa-review-intelligence-lite' ),
				'score' => self::rating_health_score( $rating['average'] ),
				'max'   => 15,
			),
			'completeness' => array(
				'label' => __( 'Review completeness', 'vanblaisa-review-intelligence-lite' ),
				'rule'  => __( 'Complete reviews have a name, body, valid date and valid rating.', 'vanblaisa-review-intelligence-lite' ),
				'score' => self::completeness_score( $published, $images['percent'], $dates['percent'], $proven['percent'] ),
				'max'   => 10,
			),
			'moderation' => array(
				'label' => __( 'Moderation health', 'vanblaisa-review-intelligence-lite' ),
				'rule'  => __( 'Backlog is pending plus draft reviews; fewer queued items score higher.', 'vanblaisa-review-intelligence-lite' ),
				'score' => self::moderation_score( $summary['pending'] + $summary['draft'] ),
				'max'   => 10,
			),
			'coverage'   => array(
				'label' => __( 'Display coverage', 'vanblaisa-review-intelligence-lite' ),
				'rule'  => __( 'Eligible published reviews versus published reviews determine coverage.', 'vanblaisa-review-intelligence-lite' ),
				'score' => self::coverage_score( $eligible['eligible_count'], $summary['publish'] ),
				'max'   => 10,
			),
			'schema'     => array(
				'label' => __( 'Schema safety', 'vanblaisa-review-intelligence-lite' ),
				'rule'  => __( 'Ready scores full points, disabled scores partial points, and no eligible reviews score zero.', 'vanblaisa-review-intelligence-lite' ),
				'score' => self::schema_score( $schema['status'] ),
				'max'   => 5,
			),
		);

		$score = 0;
		foreach ( $components as $component ) {
			$score += (int) $component['score'];
		}
		if ( 0 === $summary['publish'] && 0 === $summary['pending'] && 0 === $summary['draft'] ) {
			$score = 0;
		}
		$score = max( 0, min( 100, $score ) );

		return array(
			'score'           => $score,
			'status'          => self::status_label( $score ),
			'status_class'    => self::status_class( $score ),
			'components'      => $components,
			'metrics'         => array(
				'total_reviews'              => array_sum( $summary ),
				'published_reviews'          => $summary['publish'],
				'pending_reviews'            => $summary['pending'],
				'draft_reviews'              => $summary['draft'],
				'moderation_backlog'         => $summary['pending'] + $summary['draft'],
				'average_rating'             => $rating['average'],
				'rating_distribution'        => $rating['distribution'],
				'newest_published_review_age' => $ages['newest_days'],
				'oldest_published_review_age' => $ages['oldest_days'],
				'reviews_by_source'          => $sources['counts'],
				'percentage_with_image'      => $images['percent'],
				'percentage_with_date'       => $dates['percent'],
				'percentage_with_provenance' => $proven['percent'],
				'published_display_eligible' => $eligible['eligible_count'],
				'published_display_excluded'  => max( 0, $summary['publish'] - $eligible['eligible_count'] ),
			),
			'strengths'       => self::strengths( $summary, $rating, $ages, $sources, $images, $dates, $proven, $eligible, $schema ),
			'recommendations' => self::recommendations( $summary, $rating, $ages, $sources, $images, $dates, $proven, $eligible, $schema ),
			'links'           => array(
				'moderate' => admin_url( 'edit.php?post_type=' . VBRIL_Reviews::POST_TYPE . '&post_status=pending' ),
				'add'      => admin_url( 'post-new.php?post_type=' . VBRIL_Reviews::POST_TYPE ),
				'google'   => admin_url( 'admin.php?page=vbril-google' ),
				'builder'  => admin_url( 'admin.php?page=vbril-builder' ),
				'schema'   => admin_url( 'admin.php?page=vbril-settings' ),
			),
			'schema'          => $schema,
			'copy'            => __( 'VanBlaisa Review Intelligence Lite does more than display reviews. It evaluates review freshness, source coverage, moderation health, display coverage and schema eligibility using locally owned review data stored in WordPress. Google Connected Reviews remain a separate live display source.', 'vanblaisa-review-intelligence-lite' ),
		);
	}

	private static function records(): array {
		$ids = VBRIL_Reviews::local_posts(
			array(
				'post_type'      => VBRIL_Reviews::POST_TYPE,
				'post_status'    => array( 'publish', 'pending', 'draft', 'trash' ),
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		return array_map(
			static function ( int $post_id ): array {
				$post = get_post( $post_id );
				$name = (string) get_post_meta( $post_id, '_varm_reviewer_name', true );
				return array(
					'id'     => $post_id,
					'status' => $post ? $post->post_status : 'publish',
					'name'   => $name ? $name : ( $post ? $post->post_title : '' ),
					'text'   => (string) get_post_meta( $post_id, '_varm_original_text', true ),
					'rating' => (int) get_post_meta( $post_id, '_varm_rating', true ),
					'date'   => (string) get_post_meta( $post_id, '_varm_review_date', true ),
					'source' => sanitize_key( (string) get_post_meta( $post_id, '_varm_source', true ) ),
					'photo'  => (string) get_post_meta( $post_id, '_varm_reviewer_photo', true ),
				);
			},
			$ids
		);
	}

	private static function snapshot_signature( array $settings ): array {
		return array(
			'display_preset'         => $settings['display_preset'] ?? 'trust-grid',
			'reviews_per_page'       => (int) ( $settings['reviews_per_page'] ?? 6 ),
			'display_source'         => $settings['display_source'] ?? 'all',
			'min_rating_display'     => (int) ( $settings['min_rating_display'] ?? 1 ),
			'display_orderby'        => $settings['display_orderby'] ?? 'date',
			'review_schema'          => VBRIL_Config::review_schema_enabled(),
			'show_website_review_button' => ! empty( $settings['show_website_review_button'] ),
			'review_form_placement'  => $settings['review_form_placement'] ?? 'hidden',
			'website_reviews_require_approval' => ! empty( $settings['website_reviews_require_approval'] ),
		);
	}

	private static function status_signature(): array {
		return VBRIL_Reviews::local_counts();
	}

	private static function eligible_for_display( array $reviews, array $settings ): array {
		$source = sanitize_key( (string) ( $settings['display_source'] ?? 'all' ) );
		$source = in_array( $source, array( 'all', 'manual', 'website' ), true ) ? $source : 'all';
		$min    = max( 1, min( 5, absint( $settings['min_rating_display'] ?? 1 ) ) );
		$items  = array_filter(
			$reviews,
			static function ( array $review ) use ( $source, $min ): bool {
				$rating = absint( $review['rating'] ?? 0 );
				$review_source = sanitize_key( (string) ( $review['source'] ?? '' ) );
				if ( $rating < $min || $rating > 5 ) {
					return false;
				}
				if ( 'all' !== $source && $source !== $review_source ) {
					return false;
				}
				return true;
			}
		);
		return array(
			'eligible_count' => count( $items ),
			'items'          => array_values( $items ),
		);
	}

	private static function age_stats( array $reviews ): array {
		$ages = array_values(
			array_filter(
				array_map(
					static function ( array $review ): ?int {
						return self::valid_date( (string) ( $review['date'] ?? '' ) ) ? self::age_in_days( (string) $review['date'] ) : null;
					},
					$reviews
				),
				static fn( $age ): bool => null !== $age
			)
		);
		if ( ! $ages ) {
			return array(
				'newest_days' => null,
				'oldest_days' => null,
			);
		}
		return array(
			'newest_days' => min( $ages ),
			'oldest_days' => max( $ages ),
		);
	}

	private static function rating_stats( array $reviews ): array {
		$distribution = array_fill_keys( array( 1, 2, 3, 4, 5 ), 0 );
		$total = 0;
		$count = 0;
		foreach ( $reviews as $review ) {
			$rating = absint( $review['rating'] ?? 0 );
			if ( $rating < 1 || $rating > 5 ) {
				continue;
			}
			++$distribution[ $rating ];
			$total += $rating;
			++$count;
		}
		return array(
			'average'      => $count ? round( $total / $count, 2 ) : null,
			'distribution' => $distribution,
		);
	}

	private static function source_stats( array $reviews ): array {
		$counts = array_fill_keys( array( 'website', 'manual' ), 0 );
		foreach ( $reviews as $review ) {
			$source = sanitize_key( (string) ( $review['source'] ?? '' ) );
			if ( isset( $counts[ $source ] ) ) {
				++$counts[ $source ];
			}
		}
		$distinct = 0;
		foreach ( $counts as $count ) {
			if ( $count > 0 ) {
				++$distinct;
			}
		}
		return array(
			'counts'         => $counts,
			'distinct_count' => $distinct,
		);
	}

	private static function field_percentage( array $reviews, callable $callback ): array {
		$total = count( $reviews );
		if ( 0 === $total ) {
			return array(
				'count' => 0,
				'percent' => null,
			);
		}
		$count = 0;
		foreach ( $reviews as $review ) {
			if ( $callback( $review ) ) {
				++$count;
			}
		}
		return array(
			'count'   => $count,
			'percent' => round( ( $count / $total ) * 100, 1 ),
		);
	}

	private static function volume_score( int $published ): int {
		if ( $published < 1 ) {
			return 0;
		}
		return (int) round( 15 * min( $published, 12 ) / 12 );
	}

	private static function freshness_score( ?int $age_days ): int {
		if ( null === $age_days ) {
			return 0;
		}
		if ( $age_days <= 30 ) {
			return 20;
		}
		if ( $age_days <= 90 ) {
			return 16;
		}
		if ( $age_days <= 180 ) {
			return 12;
		}
		if ( $age_days <= 365 ) {
			return 6;
		}
		return 0;
	}

	private static function source_diversity_score( int $distinct_sources ): int {
		return array( 0, 8, 15 )[ min( 2, max( 0, $distinct_sources ) ) ];
	}

	private static function rating_health_score( ?float $average ): int {
		if ( null === $average ) {
			return 0;
		}
		return max( 0, min( 15, (int) round( ( ( $average - 3.0 ) / 2.0 ) * 15 ) ) );
	}

	private static function completeness_score( array $reviews, ?float $image_percent = null, ?float $date_percent = null, ?float $provenance_percent = null ): int {
		$total = count( $reviews );
		if ( 0 === $total ) {
			return 0;
		}
		$complete = 0;
		foreach ( $reviews as $review ) {
			$name = trim( sanitize_text_field( (string) ( $review['name'] ?? '' ) ) );
			$text = trim( sanitize_textarea_field( (string) ( $review['text'] ?? '' ) ) );
			$date = (string) ( $review['date'] ?? '' );
			$rating = absint( $review['rating'] ?? 0 );
			if ( '' !== $name && mb_strlen( $text ) >= 20 && self::valid_date( $date ) && $rating >= 1 && $rating <= 5 ) {
				++$complete;
			}
		}
		return (int) round( 10 * ( $complete / $total ) );
	}

	private static function moderation_score( int $backlog ): int {
		if ( 0 === $backlog ) {
			return 10;
		}
		if ( $backlog <= 2 ) {
			return 8;
		}
		if ( $backlog <= 5 ) {
			return 6;
		}
		if ( $backlog <= 10 ) {
			return 3;
		}
		return 0;
	}

	private static function coverage_score( int $eligible, int $published ): int {
		if ( $published < 1 || $eligible < 1 ) {
			return 0;
		}
		$ratio = $eligible / $published;
		if ( 1 === $eligible && 1 === $published ) {
			return 10;
		}
		if ( $ratio >= 0.75 ) {
			return 8;
		}
		if ( $ratio >= 0.5 ) {
			return 6;
		}
		return 3;
	}

	private static function schema_score( string $status ): int {
		return array(
			'Ready'            => 5,
			'Disabled'         => 2,
			'No eligible reviews' => 0,
			'Needs attention'  => 0,
		)[ $status ] ?? 0;
	}

	private static function status_label( int $score ): string {
		if ( $score < 40 ) {
			return __( 'Needs attention', 'vanblaisa-review-intelligence-lite' );
		}
		if ( $score < 70 ) {
			return __( 'Developing', 'vanblaisa-review-intelligence-lite' );
		}
		if ( $score < 85 ) {
			return __( 'Healthy', 'vanblaisa-review-intelligence-lite' );
		}
		return __( 'Strong', 'vanblaisa-review-intelligence-lite' );
	}

	private static function status_class( int $score ): string {
		if ( $score < 40 ) {
			return 'needs-attention';
		}
		if ( $score < 70 ) {
			return 'developing';
		}
		if ( $score < 85 ) {
			return 'healthy';
		}
		return 'strong';
	}

	private static function strengths( array $summary, array $rating, array $ages, array $sources, array $images, array $dates, array $proven, array $eligible, array $schema ): array {
		$out = array();
		if ( $summary['publish'] > 0 ) {
			$out[] = sprintf(
				/* translators: %d is the number of published reviews. */
				__( '%d published reviews are available.', 'vanblaisa-review-intelligence-lite' ),
				$summary['publish']
			);
		}
		if ( null !== $ages['newest_days'] ) {
			$out[] = sprintf(
				/* translators: %d is the age in days. */
				__( 'Your newest published review is %d days old.', 'vanblaisa-review-intelligence-lite' ),
				$ages['newest_days']
			);
		}
		if ( 2 === $sources['distinct_count'] ) {
			$out[] = __( 'Reviews currently come from both local sources.', 'vanblaisa-review-intelligence-lite' );
		}
		if ( 0 === ( $summary['pending'] + $summary['draft'] ) ) {
			$out[] = __( 'No reviews are waiting for moderation.', 'vanblaisa-review-intelligence-lite' );
		}
		if ( 100 === (int) round( ( $eligible['eligible_count'] / max( 1, $summary['publish'] ) ) * 100 ) ) {
			$out[] = __( 'All published reviews are visible in the active display.', 'vanblaisa-review-intelligence-lite' );
		}
		if ( 'Ready' === $schema['status'] ) {
			$out[] = __( 'Schema is ready to render from the current published review set.', 'vanblaisa-review-intelligence-lite' );
		}
		return array_slice( $out, 0, 4 );
	}

	private static function recommendations( array $summary, array $rating, array $ages, array $sources, array $images, array $dates, array $proven, array $eligible, array $schema ): array {
		$out = array();
		if ( $summary['pending'] > 0 ) {
			$out[] = sprintf(
				/* translators: %d is the number of pending reviews. */
				__( '%d submissions are awaiting moderation.', 'vanblaisa-review-intelligence-lite' ),
				$summary['pending']
			);
		}
		if ( $summary['draft'] > 0 ) {
			$out[] = sprintf(
				/* translators: %d is the number of draft reviews. */
				__( '%d reviews are still in draft.', 'vanblaisa-review-intelligence-lite' ),
				$summary['draft']
			);
		}
		if ( $sources['distinct_count'] < 2 && $summary['publish'] > 0 ) {
			$out[] = __( 'Reviews currently come from only one source.', 'vanblaisa-review-intelligence-lite' );
		}
		if ( null !== $ages['newest_days'] && $ages['newest_days'] > 90 ) {
			$out[] = sprintf(
				/* translators: %d is the age in days. */
				__( 'Your newest published review is %d days old.', 'vanblaisa-review-intelligence-lite' ),
				$ages['newest_days']
			);
		}
		if ( null !== $dates['percent'] && $dates['percent'] < 100 ) {
			$out[] = sprintf(
				/* translators: %d is the percentage of published reviews with a valid date. */
				__( '%d%% of published reviews are missing a valid review date.', 'vanblaisa-review-intelligence-lite' ),
				(int) round( 100 - $dates['percent'] )
			);
		}
		if ( null !== $images['percent'] && $images['percent'] < 100 ) {
			$out[] = sprintf(
				/* translators: %d is the percentage of published reviews with an image. */
				__( '%d%% of published reviews do not have a reviewer image.', 'vanblaisa-review-intelligence-lite' ),
				(int) round( 100 - $images['percent'] )
			);
		}
		if ( $summary['publish'] > $eligible['eligible_count'] ) {
			$out[] = sprintf(
				/* translators: %d is the number of published reviews excluded by the active filters. */
				__( '%d published reviews are excluded by the active display filters.', 'vanblaisa-review-intelligence-lite' ),
				max( 0, $summary['publish'] - $eligible['eligible_count'] )
			);
		}
		if ( 'Disabled' === $schema['status'] ) {
			$out[] = __( 'Open schema settings if you want the conservative JSON-LD output enabled.', 'vanblaisa-review-intelligence-lite' );
		} elseif ( 'No eligible reviews' === $schema['status'] ) {
			$out[] = __( 'No published reviews currently qualify for schema output.', 'vanblaisa-review-intelligence-lite' );
		} elseif ( 'Needs attention' === $schema['status'] ) {
			$out[] = __( 'Some published reviews are missing a valid rating or required text for schema output.', 'vanblaisa-review-intelligence-lite' );
		}
		return array_slice( $out, 0, 4 );
	}

	private static function valid_date( string $date ): bool {
		return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && strtotime( $date );
	}

	private static function age_in_days( string $date ): ?int {
		if ( ! self::valid_date( $date ) ) {
			return null;
		}
		return (int) floor( max( 0, time() - strtotime( $date . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS );
	}

	private static function count_reviews( array $reviews, string $status ): int {
		return count(
			array_filter(
				$reviews,
				static fn( array $review ): bool => ( $review['status'] ?? '' ) === $status
			)
		);
	}

	private static function schema_message( bool $enabled, string $status, int $eligible_count, int $published_count, int $excluded_rating, int $excluded_missing ): string {
		if ( ! $enabled ) {
			return __( 'Schema output is currently disabled.', 'vanblaisa-review-intelligence-lite' );
		}
		if ( 'Ready' === $status ) {
			return __( 'Schema is ready to render from eligible published reviews.', 'vanblaisa-review-intelligence-lite' );
		}
		if ( 'Needs attention' === $status ) {
			return __( 'Some published reviews are missing a valid rating or required text.', 'vanblaisa-review-intelligence-lite' );
		}
		return __( 'No published reviews currently qualify for conservative schema output.', 'vanblaisa-review-intelligence-lite' );
	}
}
