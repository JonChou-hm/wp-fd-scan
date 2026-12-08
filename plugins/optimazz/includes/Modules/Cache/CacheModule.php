<?php
/**
 * Page cache module — purge triggers and preloading.
 *
 * Page serving happens in advanced-cache.php (the drop-in) via the engine.
 * This module handles invalidation when content changes.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Cache;

use Optimazz\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

class CacheModule extends AbstractModule {

	/**
	 * Address of each published post just before it was changed, keyed by ID
	 * (see remember_link()).
	 *
	 * @var array<int,string>
	 */
	private $old_links = array();

	public function id() {
		return 'cache';
	}

	public function name() {
		return __( 'Page Cache', 'optimazz' );
	}

	/**
	 * Wire purge triggers. Only runs when the module is enabled.
	 *
	 * @return void
	 */
	public function register() {
		// Make sure the drop-in + engine config exist for the current settings.
		Manager::ensure( $this->settings->for_module( 'cache' ) );

		add_action( 'wp_trash_post', array( $this, 'remember_link' ), 10, 1 ); // Before the slug gets its __trashed suffix.
		add_action( 'pre_post_update', array( $this, 'remember_link' ), 10, 1 );
		add_action( 'before_delete_post', array( $this, 'remember_link' ), 10, 1 ); // By deleted_post it has no address at all.
		add_action( 'save_post', array( $this, 'purge_post' ), 10, 1 );
		add_action( 'deleted_post', array( $this, 'purge_post' ), 10, 1 );

		// A comment only changes the page it belongs to — purging the whole
		// site here would throw away every cached page on any site with active
		// comments, and the preloader would have to rebuild all of it.
		add_action( 'comment_post', array( $this, 'purge_comment' ), 10, 1 );
		add_action( 'edit_comment', array( $this, 'purge_comment' ), 10, 1 );
		add_action( 'deleted_comment', array( $this, 'purge_comment' ), 10, 2 );
		add_action( 'transition_comment_status', array( $this, 'purge_comment_transition' ), 10, 3 );

		add_action( 'switch_theme', array( $this, 'purge_all' ) );
		add_action( 'wp_update_nav_menu', array( $this, 'purge_all' ) );

		// Page builders keep each page's CSS in a file (uploads/elementor/css/
		// post-16.css …) and delete those files when their own CSS cache is
		// cleared (builder update, "Regenerate files", some settings). A file
		// only comes back when the page renders through PHP — which a cached
		// page never does — so the cached HTML would keep pointing at a missing
		// stylesheet and the page shows unstyled. Clear the page cache with them.
		add_action( 'elementor/core/files/clear_cache', array( $this, 'purge_all' ) );
		add_action( 'fl_builder_cache_cleared', array( $this, 'purge_all' ) ); // Beaver Builder.
		add_action( 'upgrader_process_complete', array( $this, 'purge_after_update' ), 10, 2 );

		// Cache preloading (cron warmer). The admin-bar quick actions live in
		// the Admin\AdminBar class so they are available even when this module
		// is toggled off.
		add_action( Preloader::HOOK, array( Preloader::class, 'run' ) );
		add_action( Preloader::HOOK . '_once', array( Preloader::class, 'run' ) );
		add_action( Preloader::REBUILD_HOOK, array( Preloader::class, 'rebuild' ) );
		Preloader::schedule( (bool) $this->option( 'preload', true ), (string) $this->option( 'preload_interval', 'twicedaily' ) );
	}

	/**
	 * Maximum URLs purged for a single post change. Guards against a post that
	 * is attached to a pathological number of terms.
	 */
	const PURGE_LIMIT = 60;

	/**
	 * Purge a single post and every archive that lists it.
	 *
	 * Purging only the permalink leaves category/tag/author/date archives and
	 * feeds serving the old content — and because the default cache lifespan is
	 * "never expire", those pages would stay stale until a manual full purge.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function purge_post( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! $post_id || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		$storage = Manager::storage();
		$urls    = $this->related_urls( $post_id );

		// The post's old address when it changed (trashed, unpublished or a
		// new slug): nothing lives there any more, so drop it at once.
		if ( isset( $this->old_links[ $post_id ] ) ) {
			if ( ! in_array( $this->old_links[ $post_id ], $urls, true ) ) {
				$storage->purge_url( $this->old_links[ $post_id ] );
			}
			unset( $this->old_links[ $post_id ] );
		}

		// A published post that changed: keep the old pages as stale copies,
		// which visitors get until the new ones are built (right away, in the
		// background), instead of the next visitor waiting for a rebuild.
		// Deleted, trashed, unpublished or password-protected posts are purged
		// outright so the old public page disappears at once.
		$stale = $this->option( 'serve_stale', true )
			&& method_exists( $storage, 'mark_stale' )
			&& 'deleted_post' !== current_action()
			&& 'publish' === get_post_status( $post_id )
			&& '' === (string) get_post_field( 'post_password', $post_id );
		if ( ! $stale ) {
			foreach ( $urls as $url ) {
				$storage->purge_url( $url );
			}
			return;
		}
		foreach ( $urls as $url ) {
			$storage->mark_stale( $url );
		}
		Preloader::queue_rebuild( array_diff( $urls, array( get_feed_link() ) ) ); // Feeds are never cached.
	}

	/**
	 * Remember a published post's address before WordPress changes the post.
	 * Trashing renames the slug (…__trashed, already visible in pre_post_update,
	 * hence wp_trash_post too) and drafts get a plain ?p= link, so by save_post
	 * the address that is actually cached can't be worked out. The first
	 * address seen wins.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function remember_link( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! isset( $this->old_links[ $post_id ] ) && 'publish' === get_post_status( $post_id ) ) {
			$link = get_permalink( $post_id );
			if ( $link ) {
				$this->old_links[ $post_id ] = $link;
			}
		}
	}

	/**
	 * Collect every cached URL that a change to this post can invalidate.
	 *
	 * @param int $post_id Post ID.
	 * @return string[] Absolute URLs.
	 */
	private function related_urls( $post_id ) {
		$urls = array( home_url( '/' ) );

		// The post itself. On deleted_post the permalink may no longer resolve.
		$permalink = get_permalink( $post_id );
		if ( $permalink ) {
			$urls[] = $permalink;
		}

		// The blog page, when it is not the front page.
		$page_for_posts = (int) get_option( 'page_for_posts' );
		if ( $page_for_posts ) {
			$blog = get_permalink( $page_for_posts );
			if ( $blog ) {
				$urls[] = $blog;
			}
		}

		$post_type = get_post_type( $post_id );

		// Post-type archive.
		if ( $post_type ) {
			$archive = get_post_type_archive_link( $post_type );
			if ( $archive ) {
				$urls[] = $archive;
			}
		}

		// Every taxonomy term archive that lists this post.
		foreach ( (array) get_object_taxonomies( $post_type ) as $taxonomy ) {
			if ( function_exists( 'is_taxonomy_viewable' ) && ! is_taxonomy_viewable( $taxonomy ) ) {
				continue;
			}
			$terms = get_the_terms( $post_id, $taxonomy );
			if ( ! is_array( $terms ) ) {
				continue; // No terms, or a WP_Error.
			}
			foreach ( $terms as $term ) {
				$link = get_term_link( $term );
				if ( ! is_wp_error( $link ) ) {
					$urls[] = $link;
				}
			}
		}

		// Author archive.
		$author = (int) get_post_field( 'post_author', $post_id );
		if ( $author ) {
			$urls[] = get_author_posts_url( $author );
		}

		// Date archives.
		$date = get_post_field( 'post_date', $post_id );
		if ( $date ) {
			$year  = (int) substr( $date, 0, 4 );
			$month = (int) substr( $date, 5, 2 );
			if ( $year ) {
				$urls[] = get_year_link( $year );
				if ( $month ) {
					$urls[] = get_month_link( $year, $month );
				}
			}
		}

		// Main feed.
		$feed = get_feed_link();
		if ( $feed ) {
			$urls[] = $feed;
		}

		$urls = array_values( array_unique( array_filter( $urls ) ) );

		/**
		 * Filter the URLs purged when a post changes.
		 *
		 * @param string[] $urls    URLs to purge.
		 * @param int      $post_id Post ID.
		 */
		$urls = (array) apply_filters( 'optimazz_purge_post_urls', $urls, $post_id );

		return array_slice( $urls, 0, self::PURGE_LIMIT );
	}

	/**
	 * Purge the post a comment belongs to (not the whole site).
	 *
	 * @param int             $comment_id Comment ID.
	 * @param \WP_Comment|null $comment   Comment object, passed by deleted_comment.
	 * @return void
	 */
	public function purge_comment( $comment_id, $comment = null ) {
		if ( ! $comment ) {
			$comment = get_comment( $comment_id );
		}
		if ( $comment && ! empty( $comment->comment_post_ID ) ) {
			$this->purge_post( (int) $comment->comment_post_ID );
		}
	}

	/**
	 * Purge when a comment is approved, unapproved, spammed or trashed.
	 *
	 * @param string      $new_status New status.
	 * @param string      $old_status Old status.
	 * @param \WP_Comment $comment    Comment object.
	 * @return void
	 */
	public function purge_comment_transition( $new_status, $old_status, $comment ) {
		if ( $new_status === $old_status ) {
			return;
		}
		if ( $comment && ! empty( $comment->comment_post_ID ) ) {
			$this->purge_post( (int) $comment->comment_post_ID );
		}
	}

	/**
	 * Plugins whose update changes the page markup or the CSS files pages link
	 * to (page builders). Filter: optimazz_purge_on_update_plugins.
	 */
	const BUILDER_PLUGINS = array( 'elementor', 'elementor-pro', 'beaver-builder-lite-version', 'bb-plugin', 'bb-theme-builder', 'divi-builder', 'oxygen', 'breakdance', 'brizy', 'brizy-pro', 'js_composer', 'siteorigin-panels', 'thrive-visual-editor', 'kadence-blocks', 'generateblocks', 'generateblocks-pro', 'ultimate-addons-for-gutenberg', 'spectra-pro', 'stackable-ultimate-gutenberg-blocks', 'essential-addons-for-elementor-lite', 'jet-engine' );

	/**
	 * After a theme or page-builder update, clear the page cache (see register()).
	 *
	 * @param \WP_Upgrader $upgrader Upgrader (unused).
	 * @param array        $extra    { type, action, plugins?, themes? }.
	 * @return void
	 */
	public function purge_after_update( $upgrader, $extra ) {
		if ( ! is_array( $extra ) || empty( $extra['type'] ) || ( isset( $extra['action'] ) && 'update' !== $extra['action'] ) ) {
			return;
		}
		if ( 'theme' === $extra['type'] ) {
			$this->purge_all();
			return;
		}
		if ( 'plugin' !== $extra['type'] ) {
			return;
		}
		$updated  = isset( $extra['plugins'] ) ? (array) $extra['plugins'] : ( isset( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() );
		$builders = (array) apply_filters( 'optimazz_purge_on_update_plugins', self::BUILDER_PLUGINS );
		foreach ( $updated as $file ) {
			if ( in_array( dirname( (string) $file ), $builders, true ) ) {
				$this->purge_all();
				return;
			}
		}
	}

	/**
	 * Purge everything.
	 *
	 * @return void
	 */
	public function purge_all() {
		Manager::storage()->purge_all();
		// Rewarm the cache shortly after a full purge.
		if ( $this->option( 'preload', true ) ) {
			Preloader::queue_soon();
		}
	}
}
