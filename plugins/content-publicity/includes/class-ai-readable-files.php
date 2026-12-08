<?php
/**
 * AI-readable public content files (llms.txt and per-page summaries).
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds, stores, and serves machine-readable public content summaries.
 */
final class Content_Visibility_AI_Readable_Files {

	public const META_KEY         = '_content_visibility_ai_summary';
	public const BATCH_OPTION_KEY = 'content_visibility_ai_readable_batch';
	public const LLMS_CACHE_KEY   = 'content_visibility_llms_txt_cache';
	public const BATCH_SIZE       = 20;

	/**
	 * @return array<string, mixed>
	 */
	public static function get_batch_state(): array {
		$stored = get_option( self::BATCH_OPTION_KEY, array() );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * @param array<string, mixed> $state Batch state payload.
	 */
	public static function save_batch_state( array $state ): void {
		update_option( self::BATCH_OPTION_KEY, $state, false );
	}

	public static function clear_batch_state(): void {
		delete_option( self::BATCH_OPTION_KEY );
	}

	public static function invalidate_llms_cache(): void {
		delete_transient( self::LLMS_CACHE_KEY );
	}

	/**
	 * @return list<string>
	 */
	public static function get_eligible_post_types(): array {
		$settings = Content_Visibility_Settings::get();
		$types    = array();

		if ( ! empty( $settings['ai_readable_include_posts'] ) ) {
			$types[] = 'post';
		}

		if ( ! empty( $settings['ai_readable_include_pages'] ) ) {
			$types[] = 'page';
		}

		if ( ! empty( $settings['ai_readable_include_products'] ) && Content_Visibility_Scan_Signals::is_woocommerce_active() ) {
			$types[] = 'product';
		}

		$types = array_values( array_unique( array_filter( $types ) ) );

		/**
		 * Filter post types eligible for AI-readable summaries.
		 *
		 * @param list<string>         $types    Post type slugs.
		 * @param array<string, mixed> $settings Plugin settings.
		 */
		return apply_filters( 'content_visibility_ai_readable_post_types', $types, $settings );
	}

	public static function count_eligible_posts(): int {
		$post_types = self::get_eligible_post_types();

		if ( empty( $post_types ) ) {
			return 0;
		}

		$query = new WP_Query(
			array(
				'post_type'              => $post_types,
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'has_password'           => false,
			)
		);

		return (int) $query->found_posts;
	}

	public static function count_generated_summaries(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s",
				self::META_KEY
			)
		);
	}

	public static function count_outdated_summaries(): int {
		$post_types = self::get_eligible_post_types();

		if ( empty( $post_types ) ) {
			return 0;
		}

		$query = new WP_Query(
			array(
				'post_type'              => $post_types,
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
				'has_password'           => false,
				'meta_query'             => array(
					array(
						'key'     => self::META_KEY,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$outdated = 0;

		foreach ( $query->posts as $post_id ) {
			$summary = self::get_stored_summary( (int) $post_id );
			if ( null === $summary || ! self::is_summary_current( (int) $post_id, $summary ) ) {
				++$outdated;
			}
		}

		return $outdated;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function get_stored_summary( int $post_id ): ?array {
		$stored = get_post_meta( $post_id, self::META_KEY, true );

		return is_array( $stored ) ? $stored : null;
	}

	/**
	 * @param array<string, mixed> $summary Stored summary payload.
	 */
	public static function is_valid_summary( ?array $summary ): bool {
		if ( null === $summary ) {
			return false;
		}

		if ( empty( $summary['generated_at'] ) || empty( $summary['summary_text'] ) ) {
			return false;
		}

		return '' !== trim( (string) $summary['summary_text'] );
	}

	/**
	 * @param array<string, mixed> $summary Stored summary payload.
	 */
	public static function is_summary_current( int $post_id, ?array $summary ): bool {
		if ( ! self::is_valid_summary( $summary ) ) {
			return false;
		}

		$modified = (int) get_post_modified_time( 'U', true, $post_id );
		$source   = (int) ( $summary['source_post_modified'] ?? 0 );

		return $modified > 0 && $source === $modified;
	}

	/**
	 * Whether a post is safe to expose through public AI-readable endpoints.
	 */
	public static function is_post_publicly_readable( int $post_id ): bool {
		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		if ( 'publish' !== $post->post_status ) {
			return false;
		}

		if ( ! empty( $post->post_password ) ) {
			return false;
		}

		if ( ! is_post_type_viewable( $post->post_type ) ) {
			return false;
		}

		$eligible_types = self::get_eligible_post_types();

		return in_array( $post->post_type, $eligible_types, true );
	}

	public static function get_summary_url( int $post_id ): string {
		return home_url( '/content-visibility-ai/' . $post_id . '.md' );
	}

	public static function get_index_url(): string {
		return home_url( '/content-visibility-ai/index.json' );
	}

	public static function get_llms_url(): string {
		return Content_Visibility_AI_Readable_Endpoints::get_llms_public_url();
	}

	/**
	 * @return array{post_ids: list<int>, total: int, offset: int, regenerate: bool}
	 */
	public static function start_batch( bool $regenerate = false ): array {
		$post_types = self::get_eligible_post_types();

		if ( empty( $post_types ) ) {
			return array(
				'post_ids'   => array(),
				'total'      => 0,
				'offset'     => 0,
				'regenerate' => $regenerate,
			);
		}

		$query = new WP_Query(
			array(
				'post_type'              => $post_types,
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'has_password'           => false,
			)
		);

		$post_ids = array_map( 'absint', $query->posts );

		self::save_batch_state(
			array(
				'post_ids'   => $post_ids,
				'total'      => count( $post_ids ),
				'offset'     => 0,
				'regenerate' => $regenerate,
				'started_at' => time(),
			)
		);

		return array(
			'post_ids'   => $post_ids,
			'total'      => count( $post_ids ),
			'offset'     => 0,
			'regenerate' => $regenerate,
		);
	}

	/**
	 * @return array{complete: bool, processed: int, total: int, generated: int, message: string}
	 */
	public static function process_batch(): array {
		$state = self::get_batch_state();

		if ( empty( $state['post_ids'] ) || ! is_array( $state['post_ids'] ) ) {
			return array(
				'complete'  => true,
				'processed' => 0,
				'total'     => 0,
				'generated' => 0,
				'message'   => __( 'No eligible public content was found for AI-readable summaries.', 'content-publicity' ),
			);
		}

		$post_ids = array_values( array_map( 'absint', $state['post_ids'] ) );
		$offset   = max( 0, (int) ( $state['offset'] ?? 0 ) );
		$total    = (int) ( $state['total'] ?? count( $post_ids ) );
		$slice    = array_slice( $post_ids, $offset, self::BATCH_SIZE );
		$generated = 0;

		foreach ( $slice as $post_id ) {
			if ( self::generate_summary_for_post( $post_id ) ) {
				++$generated;
			}
		}

		$offset += count( $slice );

		if ( $offset >= count( $post_ids ) ) {
			Content_Visibility_Settings::update(
				array(
					'ai_readable_summaries_enabled' => true,
				)
			);
			self::clear_batch_state();
			self::invalidate_llms_cache();

			return array(
				'complete'  => true,
				'processed' => $offset,
				'total'     => $total,
				'generated' => $generated,
				'message'   => __( 'AI-readable summaries generated successfully.', 'content-publicity' ),
			);
		}

		$state['offset'] = $offset;
		self::save_batch_state( $state );

		return array(
			'complete'  => false,
			'processed' => $offset,
			'total'     => $total,
			'generated' => $generated,
			'message'   => sprintf(
				/* translators: 1: processed count, 2: total count */
				__( 'Generated summaries for %1$d of %2$d items…', 'content-publicity' ),
				min( $offset, $total ),
				$total
			),
		);
	}

	public static function clear_all_summaries(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s",
				self::META_KEY
			)
		);

		Content_Visibility_Settings::update(
			array(
				'ai_readable_summaries_enabled' => false,
			)
		);

		self::clear_batch_state();
		self::invalidate_llms_cache();

		return $deleted;
	}

	public static function generate_summary_for_post( int $post_id ): bool {
		if ( ! self::is_post_publicly_readable( $post_id ) ) {
			return false;
		}

		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		$markdown = self::build_local_summary_markdown( $post );

		if ( '' === trim( $markdown ) ) {
			return false;
		}

		if ( Content_Visibility_Settings::ai_readable_openai_enhance_enabled() && Content_Visibility_Settings::has_openai_api_key() ) {
			$enhanced = Content_Visibility_OpenAI_Client::enhance_ai_readable_summary(
				Content_Visibility_Settings::get_openai_api_key(),
				self::build_enhance_payload( $post, $markdown )
			);

			if ( ! empty( $enhanced['success'] ) && '' !== trim( (string) ( $enhanced['text'] ?? '' ) ) ) {
				$markdown = (string) $enhanced['text'];
			}
		}

		$modified = (int) get_post_modified_time( 'U', true, $post );

		update_post_meta(
			$post_id,
			self::META_KEY,
			array(
				'generated_at'           => time(),
				'source_post_modified'   => $modified,
				'summary_hash'           => hash( 'sha256', $markdown . '|' . $modified ),
				'summary_text'           => $markdown,
				'enhanced_with_openai'   => Content_Visibility_Settings::ai_readable_openai_enhance_enabled() && Content_Visibility_Settings::has_openai_api_key(),
			)
		);

		return true;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function build_enhance_payload( WP_Post $post, string $markdown ): array {
		return array(
			'title'         => sanitize_text_field( get_the_title( $post ) ),
			'url'           => get_permalink( $post ),
			'post_type'     => sanitize_key( $post->post_type ),
			'local_summary' => $markdown,
		);
	}

	public static function build_local_summary_markdown( WP_Post $post ): string {
		$title     = sanitize_text_field( get_the_title( $post ) );
		$url       = get_permalink( $post );
		$type      = sanitize_key( $post->post_type );
		$modified  = get_post_modified_time( 'Y-m-d', true, $post );
		$excerpt   = self::get_public_excerpt( $post );
		$headings  = self::extract_headings( $post );
		$topics    = self::extract_topics( $post );
		$alt_texts = Content_Visibility_Settings::ai_readable_include_media_alt_enabled()
			? self::extract_media_alt_texts( $post )
			: array();
		$product   = 'product' === $post->post_type ? self::extract_product_context( $post ) : array();
		$scan_note = self::get_scan_note_for_post( $post );

		$lines   = array();
		$lines[] = '# ' . $title;
		$lines[] = '';
		$lines[] = '- **URL:** ' . $url;
		$lines[] = '- **Content type:** ' . $type;
		$lines[] = '- **Last modified:** ' . $modified;
		$lines[] = '';
		$lines[] = '## Summary';
		$lines[] = $excerpt;
		$lines[] = '';

		if ( ! empty( $headings ) ) {
			$lines[] = '## Main headings';
			foreach ( $headings as $heading ) {
				$lines[] = '- ' . $heading;
			}
			$lines[] = '';
		}

		if ( ! empty( $topics ) ) {
			$lines[] = '## Key topics';
			$lines[] = implode( ', ', $topics );
			$lines[] = '';
		}

		if ( ! empty( $alt_texts ) ) {
			$lines[] = '## Image alt text';
			foreach ( $alt_texts as $alt ) {
				$lines[] = '- ' . $alt;
			}
			$lines[] = '';
		}

		if ( ! empty( $product ) ) {
			$lines[] = '## Product context';
			foreach ( $product as $line ) {
				$lines[] = '- ' . $line;
			}
			$lines[] = '';
		}

		if ( '' !== $scan_note ) {
			$lines[] = '## Visibility notes';
			$lines[] = $scan_note;
			$lines[] = '';
		}

		$lines[] = '---';
		$lines[] = __( 'Generated from public WordPress content by Content Visibility.', 'content-publicity' );

		return implode( "\n", $lines );
	}

	public static function render_summary_markdown( int $post_id ): string {
		$summary = self::get_stored_summary( $post_id );

		if ( ! self::is_valid_summary( $summary ) ) {
			return '';
		}

		return (string) $summary['summary_text'];
	}

	public static function build_llms_txt(): string {
		$cached = get_transient( self::LLMS_CACHE_KEY );

		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$site_name = sanitize_text_field( get_bloginfo( 'name' ) );
		$site_url  = home_url( '/' );
		$tagline   = sanitize_text_field( get_bloginfo( 'description' ) );
		$lines     = array();

		$lines[] = '# ' . $site_name;
		$lines[] = '';
		if ( '' !== $tagline ) {
			$lines[] = '> ' . $tagline;
			$lines[] = '';
		}
		$lines[] = 'Site URL: ' . $site_url;
		$lines[] = 'Last updated: ' . gmdate( 'Y-m-d' );
		$lines[] = '';

		$sections = array(
			'page'    => __( 'Key pages', 'content-publicity' ),
			'post'    => __( 'Key posts', 'content-publicity' ),
			'product' => __( 'Key products', 'content-publicity' ),
		);

		foreach ( $sections as $type => $heading ) {
			$items = self::get_public_posts_for_llms( $type, 10 );
			if ( empty( $items ) ) {
				continue;
			}

			$lines[] = '## ' . $heading;
			foreach ( $items as $item ) {
				$line = '- [' . $item['title'] . '](' . $item['url'] . ')';
				if ( ! empty( $item['summary_url'] ) ) {
					$line .= ' — [AI summary](' . $item['summary_url'] . ')';
				}
				$lines[] = $line;
			}
			$lines[] = '';
		}

		if ( Content_Visibility_Settings::ai_readable_summaries_enabled() && self::count_generated_summaries() > 0 ) {
			$lines[] = '## AI-readable summaries';
			$lines[] = 'Index: ' . self::get_index_url();
			$lines[] = '';
		}

		$lines[] = '> ' . __(
			'This file is generated from public WordPress content only. It does not guarantee rankings, citations, or inclusion in any AI search platform.',
			'content-publicity'
		);

		$output = implode( "\n", $lines );
		set_transient( self::LLMS_CACHE_KEY, $output, HOUR_IN_SECONDS );

		return $output;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function build_index_json(): array {
		$entries = array();

		if ( ! Content_Visibility_Settings::ai_readable_summaries_enabled() ) {
			return array(
				'site_url'     => home_url( '/' ),
				'generated_at' => gmdate( 'c' ),
				'summaries'    => array(),
			);
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s",
				self::META_KEY
			)
		);

		foreach ( $post_ids as $post_id ) {
			$post_id = absint( $post_id );
			if ( ! self::is_post_publicly_readable( $post_id ) ) {
				continue;
			}

			$summary = self::get_stored_summary( $post_id );
			if ( ! self::is_valid_summary( $summary ) ) {
				continue;
			}

			$entries[] = array(
				'post_id'      => $post_id,
				'title'        => sanitize_text_field( get_the_title( $post_id ) ),
				'url'          => get_permalink( $post_id ),
				'summary_url'  => self::get_summary_url( $post_id ),
				'modified'     => get_post_modified_time( 'c', true, $post_id ),
				'generated_at' => ! empty( $summary['generated_at'] ) ? gmdate( 'c', (int) $summary['generated_at'] ) : '',
				'outdated'     => ! self::is_summary_current( $post_id, $summary ),
			);
		}

		return array(
			'site_url'     => home_url( '/' ),
			'generated_at' => gmdate( 'c' ),
			'summaries'    => $entries,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_export_data(): array {
		return array(
			'llms_enabled'         => Content_Visibility_Settings::ai_readable_llms_enabled(),
			'llms_url'             => self::get_llms_url(),
			'summaries_enabled'    => Content_Visibility_Settings::ai_readable_summaries_enabled(),
			'summaries_count'      => self::count_generated_summaries(),
			'eligible_count'       => self::count_eligible_posts(),
			'summaries_index_url'  => self::get_index_url(),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_dashboard_status(): array {
		$example_id = 0;

		if ( Content_Visibility_Settings::ai_readable_summaries_enabled() ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$example_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1",
					self::META_KEY
				)
			);
		}

		return array(
			'llms_enabled'        => Content_Visibility_Settings::ai_readable_llms_enabled(),
			'llms_url'            => self::get_llms_url(),
			'summaries_enabled'   => Content_Visibility_Settings::ai_readable_summaries_enabled(),
			'eligible_count'      => self::count_eligible_posts(),
			'generated_count'     => self::count_generated_summaries(),
			'outdated_count'      => self::count_outdated_summaries(),
			'index_url'           => self::get_index_url(),
			'example_summary_url' => $example_id > 0 && self::is_post_publicly_readable( $example_id )
				? self::get_summary_url( $example_id )
				: '',
		);
	}

	/**
	 * @return list<string>
	 */
	private static function extract_headings( WP_Post $post ): array {
		$content  = (string) $post->post_content;
		$headings = array();

		if ( preg_match_all( '/<h[2-4][^>]*>(.*?)<\/h[2-4]>/is', $content, $matches ) ) {
			foreach ( $matches[1] as $match ) {
				$heading = sanitize_text_field( wp_strip_all_tags( (string) $match ) );
				if ( '' !== $heading ) {
					$headings[] = $heading;
				}
			}
		}

		return array_values( array_slice( array_unique( $headings ), 0, 12 ) );
	}

	/**
	 * @return list<string>
	 */
	private static function extract_topics( WP_Post $post ): array {
		$topics = array();
		$terms  = wp_get_post_terms( $post->ID, get_object_taxonomies( $post->post_type, 'names' ) );

		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( $term instanceof WP_Term ) {
					$topics[] = sanitize_text_field( $term->name );
				}
			}
		}

		return array_values( array_slice( array_unique( $topics ), 0, 12 ) );
	}

	/**
	 * @return list<string>
	 */
	private static function extract_media_alt_texts( WP_Post $post ): array {
		$attachments = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_parent'    => $post->ID,
				'post_status'    => 'inherit',
				'posts_per_page' => 10,
				'post_mime_type' => 'image',
			)
		);

		$alts = array();

		foreach ( $attachments as $attachment ) {
			if ( ! $attachment instanceof WP_Post ) {
				continue;
			}

			$alt = sanitize_text_field( (string) get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true ) );
			if ( '' !== $alt ) {
				$alts[] = sanitize_file_name( $attachment->post_title ) . ': ' . $alt;
			}
		}

		return $alts;
	}

	/**
	 * @return list<string>
	 */
	private static function extract_product_context( WP_Post $post ): array {
		$context = array();
		$terms   = wp_get_post_terms( $post->ID, 'product_cat' );

		if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
			$names = array();
			foreach ( $terms as $term ) {
				if ( $term instanceof WP_Term ) {
					$names[] = sanitize_text_field( $term->name );
				}
			}
			if ( ! empty( $names ) ) {
				$context[] = __( 'Categories', 'content-publicity' ) . ': ' . implode( ', ', $names );
			}
		}

		$short = sanitize_textarea_field( wp_strip_all_tags( (string) $post->post_excerpt ) );
		if ( '' !== $short ) {
			$context[] = __( 'Short description', 'content-publicity' ) . ': ' . self::trim_words( $short, 80 );
		}

		return $context;
	}

	private static function get_public_excerpt( WP_Post $post ): string {
		$manual = sanitize_textarea_field( wp_strip_all_tags( (string) $post->post_excerpt ) );
		if ( '' !== $manual ) {
			return self::trim_words( $manual, Content_Visibility_Settings::ai_readable_include_full_content_enabled() ? 500 : 80 );
		}

		$content = wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) );
		$content = preg_replace( '/\s+/', ' ', trim( (string) $content ) );

		return self::trim_words( (string) $content, Content_Visibility_Settings::ai_readable_include_full_content_enabled() ? 500 : 80 );
	}

	private static function trim_words( string $text, int $limit ): string {
		$words = preg_split( '/\s+/u', trim( $text ) );
		if ( ! is_array( $words ) ) {
			return $text;
		}

		if ( count( $words ) <= $limit ) {
			return implode( ' ', $words );
		}

		return implode( ' ', array_slice( $words, 0, $limit ) ) . '…';
	}

	private static function get_scan_note_for_post( WP_Post $post ): string {
		$report = Content_Visibility_Scan_Results::get();
		if ( null === $report || empty( $report['findings'] ) || ! is_array( $report['findings'] ) ) {
			return '';
		}

		$notes = array();
		foreach ( $report['findings'] as $finding ) {
			if ( ! is_array( $finding ) ) {
				continue;
			}
			$title = sanitize_text_field( (string) ( $finding['title'] ?? '' ) );
			if ( '' !== $title ) {
				$notes[] = $title;
			}
			if ( count( $notes ) >= 3 ) {
				break;
			}
		}

		return implode( '; ', $notes );
	}

	/**
	 * @return list<array{title: string, url: string, summary_url: string}>
	 */
	private static function get_public_posts_for_llms( string $post_type, int $limit ): array {
		if ( 'product' === $post_type && ! Content_Visibility_Scan_Signals::is_woocommerce_active() ) {
			return array();
		}

		$settings = Content_Visibility_Settings::get();
		if ( 'post' === $post_type && empty( $settings['ai_readable_include_posts'] ) ) {
			return array();
		}
		if ( 'page' === $post_type && empty( $settings['ai_readable_include_pages'] ) ) {
			return array();
		}
		if ( 'product' === $post_type && empty( $settings['ai_readable_include_products'] ) ) {
			return array();
		}

		$query = new WP_Query(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'posts_per_page'         => $limit,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'has_password'           => false,
			)
		);

		$items = array();

		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$summary_url = '';
			if ( Content_Visibility_Settings::ai_readable_summaries_enabled() && self::is_valid_summary( self::get_stored_summary( $post->ID ) ) ) {
				$summary_url = self::get_summary_url( (int) $post->ID );
			}

			$items[] = array(
				'title'       => sanitize_text_field( get_the_title( $post ) ),
				'url'         => get_permalink( $post ),
				'summary_url' => $summary_url,
			);
		}

		return $items;
	}
}
