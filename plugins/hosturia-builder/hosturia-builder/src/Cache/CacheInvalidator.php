<?php
/**
 * Clears caches after a document changes.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Cache;

use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;

defined( 'ABSPATH' ) || exit;

/**
 * Object cache, LiteSpeed Cache, and every cache plugin that listens to
 * clean_post_cache (WP Rocket, W3TC, WP Super Cache, ...).
 */
final class CacheInvalidator {

	/**
	 * Constructor.
	 *
	 * @param DocumentRepository $documents Documents.
	 */
	public function __construct( private readonly DocumentRepository $documents ) {}

	/**
	 * Purge everything cached for one post.
	 *
	 * @param int $post_id Post id.
	 */
	public function purge_post( int $post_id ): void {
		$this->documents->forget( $post_id );
		clean_post_cache( $post_id );

		// LiteSpeed Cache public API; a no-op when the plugin is not active.
		// A header or footer appears on many pages, so a template purges everything.
		if ( get_post_type( $post_id ) === TemplatePostType::name() ) {
			do_action( 'litespeed_purge_all', 'Hosturia Builder template saved' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache hook.
		} else {
			do_action( 'litespeed_purge_post', $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache hook.
		}

		/**
		 * Fires after the builder purged a post, for other cache layers.
		 *
		 * @param int $post_id Post id.
		 */
		do_action( 'hosturia_builder/cache/purged_post', $post_id );
	}
}
