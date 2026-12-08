<?php
/**
 * Heuristic performance-related visibility checks.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scans performance signals that affect content visibility.
 */
final class Content_Visibility_Scanner_Performance implements Content_Visibility_Scanner_Provider_Interface {

	public function process_posts_batch( array $settings, array $posts, array &$carry ): void {
		$threshold = absint( $settings['heavy_page_word_threshold'] );

		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$words = str_word_count( wp_strip_all_tags( $post->post_content ) );
			$bytes = strlen( $post->post_content );

			if ( $words >= $threshold || $bytes >= 150000 ) {
				++$carry['performance']['heavy_pages'];
				$carry['affected']['heavy_pages'][ $post->ID ] = true;
			}

			$content = $post->post_content;
			$images  = substr_count( strtolower( $content ), '<img' );
			$embeds  = substr_count( strtolower( $content ), '<iframe' ) + substr_count( strtolower( $content ), '<video' );

			if ( $images >= 10 || $embeds >= 4 ) {
				++$carry['performance']['media_heavy_pages'];
				$carry['affected']['slow_content'][ $post->ID ] = true;
			}

			if ( substr_count( strtolower( $content ), '<script' ) >= 2 ) {
				++$carry['performance']['inline_script_pages'];
				$carry['affected']['render_blocking_assets'][ $post->ID ] = true;
			}

			$excerpt = trim( (string) $post->post_excerpt );
			if ( '' === $excerpt && strlen( wp_strip_all_tags( $post->post_content ) ) > 400 ) {
				++$carry['performance']['missing_excerpt_pages'];
				$carry['affected']['crawl_accessibility_page_weight'][ $post->ID ] = true;
			}
		}
	}

	public function process_media_batch( array $settings, array $media, array &$carry ): void {
		$threshold_bytes = absint( $settings['large_media_threshold_kb'] ) * 1024;

		foreach ( $media as $attachment ) {
			if ( ! $attachment instanceof WP_Post ) {
				continue;
			}

			$path = get_attached_file( $attachment->ID );
			if ( ! $path || ! file_exists( $path ) ) {
				continue;
			}

			$size = filesize( $path );
			if ( false !== $size && $size >= $threshold_bytes ) {
				++$carry['performance']['large_files'];
				$carry['affected']['large_media'][ $attachment->ID ] = true;
			}
		}
	}

	public function finalize( array $settings, array $carry ): array {
		$findings       = array();
		$active_plugins = count( (array) get_option( 'active_plugins', array() ) );
		$carry['performance']['active_plugins'] = $active_plugins;
		$large_media_threshold_kb = absint( $settings['large_media_threshold_kb'] ?? 500 );

		if ( $carry['performance']['heavy_pages'] > 0 ) {
			$count      = (int) $carry['performance']['heavy_pages'];
			$findings[] = self::finding(
				'heavy_pages',
				'heavy_pages',
				__( 'Heavy pages detected', 'content-publicity' ),
				sprintf(
					/* translators: %d: number of heavy pages */
					_n(
						'%d page has unusually large HTML or word count.',
						'%d pages have unusually large HTML or word count.',
						$count,
						'content-publicity'
					),
					$count
				),
				'medium',
				array( 'pages_affected' => $count )
			);
		}

		if ( $carry['performance']['media_heavy_pages'] > 0 ) {
			$count      = (int) $carry['performance']['media_heavy_pages'];
			$findings[] = self::finding(
				'slow_content',
				'slow_content',
				__( 'Media-heavy content may load slowly', 'content-publicity' ),
				sprintf(
					/* translators: %d: number of media-heavy pages */
					_n(
						'%d page contains many images or embedded media items.',
						'%d pages contain many images or embedded media items.',
						$count,
						'content-publicity'
					),
					$count
				),
				'medium',
				array( 'pages_affected' => $count )
			);
		}

		if ( $carry['performance']['large_files'] >= 3 ) {
			$findings[] = self::finding(
				'large_media',
				'large_media',
				__( 'Large media files may slow content delivery', 'content-publicity' ),
				sprintf(
					/* translators: 1: number of large media files, 2: large media threshold in KB */
					__( '%1$d media files exceed %2$d KB. Large assets can delay how quickly content becomes visible.', 'content-publicity' ),
					(int) $carry['performance']['large_files'],
					$large_media_threshold_kb
				),
				'medium',
				array( 'files_affected' => (int) $carry['performance']['large_files'] )
			);
		}

		$inline_script_pages = (int) $carry['performance']['inline_script_pages'];
		if ( $inline_script_pages > 0 || $active_plugins >= 25 ) {
			$findings[] = self::finding(
				'render_blocking_assets',
				'render_blocking_assets',
				__( 'Render-blocking asset patterns detected', 'content-publicity' ),
				$active_plugins >= 25
					? __( 'This site runs many active plugins, and some content includes inline scripts. Together, these patterns can increase render-blocking resources.', 'content-publicity' )
					: __( 'Some published content includes inline scripts, which can contribute to render-blocking behaviour.', 'content-publicity' ),
				'medium',
				array(
					'inline_script_pages' => $inline_script_pages,
					'active_plugins'      => $active_plugins,
				)
			);
		}

		if ( $carry['performance']['missing_excerpt_pages'] >= 3 ) {
			$count      = (int) $carry['performance']['missing_excerpt_pages'];
			$findings[] = self::finding(
				'crawl_accessibility_page_weight',
				'crawl_accessibility_page_weight',
				__( 'Long pages without excerpts may be harder to summarize for crawlers', 'content-publicity' ),
				sprintf(
					/* translators: %d: number of long pages without excerpts */
					__( '%d long pages have no excerpt, which can make key content harder to surface in previews and crawl summaries.', 'content-publicity' ),
					$count
				),
				'low',
				array( 'pages_affected' => $count )
			);
		}

		$performance_flags = array(
			'heavy_pages',
			'slow_content',
			'large_media',
			'render_blocking_assets',
			'crawl_accessibility_page_weight',
		);

		$matched = array_filter(
			array_map(
				static fn( array $finding ): string => (string) $finding['flag'],
				$findings
			),
			static fn( string $flag ): bool => in_array( $flag, $performance_flags, true )
		);

		if ( count( $matched ) >= 2 ) {
			$findings[] = self::finding(
				'performance_visibility',
				'performance_visibility',
				__( 'Multiple performance-related visibility issues found', 'content-publicity' ),
				__( 'Several content weight or delivery patterns may reduce how quickly important pages are seen by visitors and crawlers.', 'content-publicity' ),
				'high'
			);
		}

		return $findings;
	}

	/**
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
			'category'    => 'performance',
			'title'       => $title,
			'description' => $description,
			'severity'    => $severity,
			'meta'        => $meta,
			'source'      => 'heuristic',
		);
	}
}
