<?php
/**
 * Scanner provider contract — heuristic checks today, AI providers later.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A scan provider contributes checks during batched processing and finalization.
 */
interface Content_Visibility_Scanner_Provider_Interface {

	/**
	 * Process a batch of published posts.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @param list<\WP_Post>       $posts    Current batch.
	 * @param array<string, mixed> $carry    Mutable accumulated scan state.
	 */
	public function process_posts_batch( array $settings, array $posts, array &$carry ): void;

	/**
	 * Process a batch of media attachments.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @param list<\WP_Post>       $media    Current batch.
	 * @param array<string, mixed> $carry    Mutable accumulated scan state.
	 */
	public function process_media_batch( array $settings, array $media, array &$carry ): void;

	/**
	 * Build findings after all batches complete.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @param array<string, mixed> $carry    Accumulated scan state.
	 * @return list<array<string, mixed>>
	 */
	public function finalize( array $settings, array $carry ): array;
}
