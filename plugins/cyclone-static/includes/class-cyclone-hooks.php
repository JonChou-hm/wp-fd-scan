<?php
defined( 'ABSPATH' ) || exit;

/**
 * WordPress action/filter hooks for automatic regeneration.
 *
 * When a post or page is saved/published, its static file and the home page
 * are queued for regeneration. When a post is unpublished or deleted, its
 * static file is removed and CDN is purged.
 */
class Cyclone_Hooks {

	public static function register(): void {
		// Regenerate on save / publish
		add_action( 'save_post', [ __CLASS__, 'on_save_post' ], 20, 2 );
		add_action( 'transition_post_status', [ __CLASS__, 'on_transition_status' ], 10, 3 );

		// Clean up on delete
		add_action( 'before_delete_post', [ __CLASS__, 'on_delete_post' ] );

		// Term / taxonomy changes invalidate category/tag archive pages
		add_action( 'edited_term', [ __CLASS__, 'on_term_change' ], 10, 3 );
		add_action( 'delete_term', [ __CLASS__, 'on_term_change' ], 10, 3 );

		// Widget and sidebar changes affect every page that shares the sidebar —
		// queue a full site regeneration so no page is left with stale widget output.
		add_action( 'updated_option', [ __CLASS__, 'on_option_change' ], 10, 1 );

		// Comment approved — re-queue the post so the comment list is not stale
		add_action( 'comment_post',              [ __CLASS__, 'on_comment' ], 10, 2 );
		add_action( 'transition_comment_status', [ __CLASS__, 'on_comment_status' ], 10, 3 );

		// Clear the cache-htaccess health transient when any plugin is activated or
		// deactivated — security plugins (Wordfence, etc.) often rewrite .htaccess
		// files at that point, so we want to re-verify on the next request.
		add_action( 'activated_plugin',   [ 'Cyclone_Htaccess', 'bust_cache_htaccess_transient' ] );
		add_action( 'deactivated_plugin', [ 'Cyclone_Htaccess', 'bust_cache_htaccess_transient' ] );
	}

	public static function on_save_post( int $post_id, \WP_Post $post ): void {
		if ( ! self::should_process( $post_id, $post ) ) {
			return;
		}

		$url = get_permalink( $post_id );
		if ( ! $url ) {
			return;
		}

		// Queue the changed post at high priority
		Cyclone_Queue::enqueue( $url, $post_id, 1 );

		// Re-queue the home page and, when configured separately, the Posts Page
		// (Settings → Reading → "Posts page"). When show_on_front is 'posts' they
		// are the same URL; when it is 'page' they differ and both must be purged.
		Cyclone_Queue::enqueue( home_url( '/' ), null, 3 );
		$posts_url = self::get_posts_page_url();
		if ( $posts_url ) {
			Cyclone_Queue::enqueue( $posts_url, null, 3 );
		}

		// Re-queue related category/tag archives if category generation is enabled
		if ( Cyclone_Options::get( 'include_categories', false ) ) {
			$terms = get_the_terms( $post_id, 'category' );
			if ( $terms && ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$link = get_category_link( $term->term_id );
					if ( $link ) {
						Cyclone_Queue::enqueue( $link, null, 5 );
					}
				}
			}
		}

		if ( Cyclone_Options::get( 'include_tags', false ) ) {
			$terms = get_the_terms( $post_id, 'post_tag' );
			if ( $terms && ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$link = get_tag_link( $term->term_id );
					if ( $link && ! is_wp_error( $link ) ) {
						Cyclone_Queue::enqueue( $link, null, 5 );
					}
				}
			}
		}
	}

	public static function on_transition_status( string $new_status, string $old_status, \WP_Post $post ): void {
		// Post is being unpublished → remove its static file and re-queue index pages
		// so they are regenerated without the now-hidden post in their listings.
		if ( $old_status === 'publish' && $new_status !== 'publish' ) {
			$url = get_permalink( $post->ID );
			if ( $url ) {
				Cyclone_Generator::delete_file( $url );
			}
			Cyclone_Queue::enqueue( home_url( '/' ), null, 3 );
			$posts_url = self::get_posts_page_url();
			if ( $posts_url ) {
				Cyclone_Queue::enqueue( $posts_url, null, 3 );
			}
		}
	}

	public static function on_delete_post( int $post_id ): void {
		$url = get_permalink( $post_id );
		if ( $url ) {
			Cyclone_Generator::delete_file( $url );
		}
		// Re-queue the home page and Posts Page since the post count changed
		Cyclone_Queue::enqueue( home_url( '/' ), null, 3 );
		$posts_url = self::get_posts_page_url();
		if ( $posts_url ) {
			Cyclone_Queue::enqueue( $posts_url, null, 3 );
		}
	}

	public static function on_term_change( int $term_id, int $tt_id, string $taxonomy ): void {
		if ( $taxonomy === 'category' && Cyclone_Options::get( 'include_categories', false ) ) {
			$link = get_category_link( $term_id );
			if ( $link && ! is_wp_error( $link ) ) {
				Cyclone_Queue::enqueue( $link, null, 5 );
			}
		}
		if ( $taxonomy === 'post_tag' && Cyclone_Options::get( 'include_tags', false ) ) {
			$link = get_tag_link( $term_id );
			if ( $link && ! is_wp_error( $link ) ) {
				Cyclone_Queue::enqueue( $link, null, 5 );
			}
		}
	}

	/**
	 * Schedule a full site regeneration when widgets, menus, or theme options change.
	 * These are stored as options and affect every page that shares the sidebar/header/footer.
	 *
	 * We schedule a one-time cron event rather than calling generate_all() inline so that
	 * widget/menu saves in the admin return immediately. generate_all() issues hundreds of
	 * DB inserts on large sites, which would otherwise block the save response.
	 */
	public static function on_option_change( string $option ): void {
		// Widget data: widget_text, widget_recent-posts, etc.
		// Sidebar assignments: sidebars_widgets
		// Nav menus: nav_menu_options, theme_mods_*
		// Customizer: theme_mods_<theme-slug>
		if (
			str_starts_with( $option, 'widget_' ) ||
			$option === 'sidebars_widgets' ||
			str_starts_with( $option, 'theme_mods_' ) ||
			$option === 'nav_menu_options' ||
			// Reading Settings: front page type or page assignments changed
			in_array( $option, [ 'show_on_front', 'page_on_front', 'page_for_posts' ], true )
		) {
			// Deduplicate: if an event is already pending, don't stack another one.
			if ( ! wp_next_scheduled( 'cyclone_regen_all' ) ) {
				wp_schedule_single_event( time(), 'cyclone_regen_all' );
			}
		}
	}

	/**
	 * Re-queue a post when a new comment is posted and approved.
	 */
	public static function on_comment( int $comment_id, int|string $approved ): void {
		if ( $approved !== 1 && $approved !== '1' ) {
			return; // Pending or spam — page hasn't changed yet
		}
		$comment = get_comment( $comment_id );
		if ( ! $comment || ! $comment->comment_post_ID ) {
			return;
		}
		$url = get_permalink( (int) $comment->comment_post_ID );
		if ( $url ) {
			Cyclone_Queue::enqueue( $url, (int) $comment->comment_post_ID, 2 );
		}
	}

	/**
	 * Re-queue a post when a comment transitions to approved.
	 */
	public static function on_comment_status( string $new_status, string $old_status, \WP_Comment $comment ): void {
		if ( $new_status !== 'approved' || $old_status === 'approved' ) {
			return;
		}
		$url = get_permalink( (int) $comment->comment_post_ID );
		if ( $url ) {
			Cyclone_Queue::enqueue( $url, (int) $comment->comment_post_ID, 2 );
		}
	}

	/**
	 * Return the Posts Page URL when WordPress is configured with a static front
	 * page and a separate blog listing page (Settings → Reading → "A static page").
	 * Returns null when the home page itself IS the posts listing, since home_url('/')
	 * already covers that case.
	 */
	private static function get_posts_page_url(): ?string {
		if ( 'page' !== get_option( 'show_on_front' ) ) {
			return null;
		}
		$page_id = (int) get_option( 'page_for_posts' );
		if ( ! $page_id ) {
			return null;
		}
		$url = get_permalink( $page_id );
		return $url ?: null;
	}

	private static function should_process( int $post_id, \WP_Post $post ): bool {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return false;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return false;
		}
		if ( $post->post_status !== 'publish' ) {
			return false;
		}
		if ( ! in_array( $post->post_type, [ 'post', 'page' ], true ) ) {
			return false;
		}
		return true;
	}
}
