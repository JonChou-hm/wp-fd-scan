<?php
/**
 * Heuristic content and support visibility checks.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scans content quality and visitor-facing answer coverage.
 */
final class Content_Visibility_Scanner_Content implements Content_Visibility_Scanner_Provider_Interface {

	public function process_posts_batch( array $settings, array $posts, array &$carry ): void {
		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			if ( self::post_is_faq( $post ) ) {
				$carry['content']['has_faq'] = true;
			}

			$this->inspect_support_page( $settings, $post, $carry );
			$this->inspect_visitor_answer_gap( $settings, $post, $carry );
			$this->inspect_product_questions( $post, $carry );
		}
	}

	public function process_media_batch( array $settings, array $media, array &$carry ): void {
		unset( $settings, $media, $carry );
	}

	public function finalize( array $settings, array $carry ): array {
		$findings = array();

		if ( ! $carry['content']['has_faq'] ) {
			$faq_page = get_page_by_path( 'faq' );
			if ( $faq_page instanceof WP_Post && 'publish' === $faq_page->post_status ) {
				$carry['content']['has_faq'] = true;
			}
		}

		if ( ! $carry['content']['has_faq'] ) {
			$findings[] = self::finding(
				'missing_faqs_site',
				'missing_faqs',
				__( 'No FAQ content detected', 'content-publicity' ),
				__( 'The scan did not find FAQ pages, FAQ-style headings, or structured FAQ patterns in your published content.', 'content-publicity' ),
				'medium'
			);
		}

		if ( null !== $carry['content']['weak_support_finding'] ) {
			$findings[] = $carry['content']['weak_support_finding'];
		} elseif ( ! $carry['content']['found_support'] ) {
			$findings[] = self::finding(
				'missing_support_page',
				'weak_support_content',
				__( 'No dedicated support or contact page found', 'content-publicity' ),
				__( 'Published content does not include an obvious contact, help, or support page for visitors.', 'content-publicity' ),
				'low'
			);
		}

		if ( $carry['content']['thin_pages_with_comments'] > 0 ) {
			$count      = (int) $carry['content']['thin_pages_with_comments'];
			$findings[] = self::finding(
				'visitor_answer_gaps',
				'visitor_answer_gaps',
				__( 'Some pages attract questions but stay thin on answers', 'content-publicity' ),
				sprintf(
					/* translators: %d: number of pages with comments but thin on-page content */
					_n(
						'%d page has comments but relatively little on-page content to answer visitors or crawlers.',
						'%d pages have comments but relatively little on-page content to answer visitors or crawlers.',
						$count,
						'content-publicity'
					),
					$count
				),
				'medium',
				array( 'pages_affected' => $count )
			);
		}

		if ( ! empty( $settings['scan_comments'] ) ) {
			$repeated = self::evaluate_repeated_comment_questions( $settings );
			if ( null !== $repeated ) {
				$findings[] = $repeated;
			}
		}

		if ( $carry['content']['products_with_questions'] > 0 ) {
			$count      = (int) $carry['content']['products_with_questions'];
			$findings[] = self::finding(
				'product_questions',
				'product_questions',
				__( 'Product content raises questions without clear FAQ coverage', 'content-publicity' ),
				sprintf(
					/* translators: %d: number of product pages with unanswered-style questions */
					_n(
						'%d product page includes unanswered-style questions in its content.',
						'%d product pages include unanswered-style questions in their content.',
						$count,
						'content-publicity'
					),
					$count
				),
				'medium',
				array( 'products_affected' => $count )
			);
		}

		unset( $settings );
		return $findings;
	}

	/**
	 * @param array<string, mixed> $settings Plugin settings.
	 * @param \WP_Post             $post     Current post.
	 * @param array<string, mixed> $carry    Mutable scan state.
	 */
	private function inspect_support_page( array $settings, WP_Post $post, array &$carry ): void {
		$keywords  = array( 'contact', 'support', 'help', 'customer-service', 'customer service' );
		$threshold = absint( $settings['weak_support_word_threshold'] );
		$haystack  = strtolower( $post->post_title . ' ' . $post->post_name );

		foreach ( $keywords as $keyword ) {
			if ( ! str_contains( $haystack, $keyword ) ) {
				continue;
			}

			$carry['content']['found_support'] = true;
			$word_count                        = self::word_count( $post->post_content );

			if ( $word_count < $threshold ) {
				$carry['affected']['weak_support_content'][ $post->ID ] = true;
			}

			if ( $word_count < $threshold && null === $carry['content']['weak_support_finding'] ) {
				$carry['content']['weak_support_finding'] = self::finding(
					'weak_support_content_' . $post->ID,
					'weak_support_content',
					__( 'Support page content looks thin', 'content-publicity' ),
					sprintf(
						/* translators: 1: page title, 2: word count, 3: support page word threshold */
						__( '“%1$s” has about %2$d words. Support-oriented pages under %3$d words may leave visitor questions unanswered.', 'content-publicity' ),
						$post->post_title,
						$word_count,
						$threshold
					),
					'medium',
					array(
						'post_id'    => $post->ID,
						'word_count' => $word_count,
					)
				);
			}
		}
	}

	/**
	 * @param array<string, mixed> $settings Plugin settings.
	 * @param \WP_Post             $post     Current post.
	 * @param array<string, mixed> $carry    Mutable scan state.
	 */
	private function inspect_visitor_answer_gap( array $settings, WP_Post $post, array &$carry ): void {
		if ( empty( $settings['scan_comments'] ) ) {
			return;
		}

		$comment_count = (int) get_comments_number( $post );
		$word_count    = self::word_count( $post->post_content );

		if ( $comment_count >= 3 && $word_count < 300 ) {
			++$carry['content']['thin_pages_with_comments'];
			$carry['affected']['visitor_answer_gaps'][ $post->ID ] = true;
		}
	}

	/**
	 * @param \WP_Post             $post  Current post.
	 * @param array<string, mixed> $carry Mutable scan state.
	 */
	private function inspect_product_questions( WP_Post $post, array &$carry ): void {
		if ( 'product' !== $post->post_type ) {
			return;
		}

		$content = $post->post_content . ' ' . $post->post_excerpt;
		if ( substr_count( strtolower( $content ), '?' ) >= 2 && ! self::post_is_faq( $post ) ) {
			++$carry['content']['products_with_questions'];
			$carry['affected']['product_questions'][ $post->ID ] = true;
		}
	}

	private static function post_is_faq( WP_Post $post ): bool {
		$title = strtolower( $post->post_title );
		$slug  = strtolower( $post->post_name );

		if ( str_contains( $title, 'faq' ) || str_contains( $slug, 'faq' ) || str_contains( $title, 'frequently asked' ) ) {
			return true;
		}

		$content  = strtolower( $post->post_content );
		$patterns = array(
			'faqpage',
			'frequently asked question',
			'<!-- wp:yoast/faq-block',
			'<!-- wp:details',
			'class="faq',
		);

		foreach ( $patterns as $pattern ) {
			if ( str_contains( $content, $pattern ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<string, mixed>|null
	 */
	private static function evaluate_repeated_comment_questions( array $settings ): ?array {
		$max_comments = max( 1, min( 1000, absint( $settings['max_comments_inspected'] ?? 100 ) ) );

		$comments = get_comments(
			array(
				'status'  => 'approve',
				'number'  => $max_comments,
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
			)
		);

		if ( empty( $comments ) ) {
			return null;
		}

		$counts = array();

		foreach ( $comments as $comment ) {
			$text = strtolower( trim( wp_strip_all_tags( $comment->comment_content ) ) );

			if ( strlen( $text ) < 12 || ! str_contains( $text, '?' ) ) {
				continue;
			}

			$key = substr( $text, 0, 80 );
			if ( ! isset( $counts[ $key ] ) ) {
				$counts[ $key ] = 0;
			}
			++$counts[ $key ];
		}

		$repeated = 0;
		foreach ( $counts as $count ) {
			if ( $count >= 2 ) {
				++$repeated;
			}
		}

		if ( $repeated <= 0 ) {
			return null;
		}

		return self::finding(
			'repeated_buyer_questions',
			'repeated_buyer_questions',
			__( 'Repeated visitor questions detected in comments', 'content-publicity' ),
			sprintf(
				/* translators: %d: number of repeated question patterns in comments */
				_n(
					'%d repeated question pattern was found in recent comments. Consider answering it in on-page content or FAQs.',
					'%d repeated question patterns were found in recent comments. Consider answering them in on-page content or FAQs.',
					$repeated,
					'content-publicity'
				),
				$repeated
			),
			'medium',
			array( 'patterns' => $repeated )
		);
	}

	private static function word_count( string $content ): int {
		return str_word_count( wp_strip_all_tags( $content ) );
	}

	/**
	 * @param array<string, mixed> $meta Optional metadata.
	 * @return array<string, mixed>
	 */
	private static function finding(
		string $id,
		string $flag,
		string $title,
		string $description,
		string $severity,
		array $meta = array()
	): array {
		return array(
			'id'          => $id,
			'flag'        => $flag,
			'category'    => 'content',
			'title'       => $title,
			'description' => $description,
			'severity'    => $severity,
			'meta'        => $meta,
			'source'      => 'heuristic',
		);
	}
}
