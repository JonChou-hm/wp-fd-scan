<?php
/**
 * WordPress event-driven page-cache invalidation.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

/**
 * Maps rendered-content changes to one full generation rotation per request.
 */
final class InvalidationController {

	/**
	 * Hooks whose occurrence can change HTML at an unknown set of URLs.
	 *
	 * @var list<string>
	 */
	private const FULL_PURGE_HOOKS = array(
		'save_post',
		'deleted_post',
		'trashed_post',
		'untrashed_post',
		'created_term',
		'edited_term',
		'delete_term',
		'comment_post',
		'edit_comment',
		'deleted_comment',
		'trashed_comment',
		'untrashed_comment',
		'transition_comment_status',
		'wp_update_nav_menu',
		'wp_delete_nav_menu',
		'customize_save_after',
		'switch_theme',
		'activated_plugin',
		'deactivated_plugin',
		'deleted_plugin',
		'upgrader_process_complete',
		'add_option_basil_cache_rules_v1',
		'update_option_basil_cache_rules_v1',
		'delete_option_basil_cache_rules_v1',
	);

	/**
	 * Whether this request has already attempted correctness-first invalidation.
	 *
	 * @var bool
	 */
	private bool $invalidated = false;

	/**
	 * Create the event controller.
	 *
	 * @param InvalidationService $invalidation Owned cache invalidation boundary.
	 */
	public function __construct( private readonly InvalidationService $invalidation ) {
	}

	/**
	 * Register all planned correctness-first invalidation events.
	 */
	public function register(): void {
		foreach ( self::FULL_PURGE_HOOKS as $hook ) {
			add_action( $hook, array( $this, 'invalidate' ), 10, 0 );
		}

		foreach ( array( 'added_option', 'updated_option', 'deleted_option' ) as $hook ) {
			add_action( $hook, array( $this, 'maybe_invalidate_option' ), 10, 1 );
		}
	}

	/**
	 * Rotate at most once per request, including nested WordPress hook cascades.
	 */
	public function invalidate(): void {
		if ( $this->invalidated ) {
			return;
		}

		$this->invalidated = true;
		$this->invalidation->purge_all();
	}

	/**
	 * Invalidate dynamic widget and theme-mod option families.
	 *
	 * @param string $option Updated WordPress option name.
	 */
	public function maybe_invalidate_option( string $option ): void {
		if (
			'sidebars_widgets' === $option
			|| str_starts_with( $option, 'widget_' )
			|| str_starts_with( $option, 'theme_mods_' )
		) {
			$this->invalidate();
		}
	}
}
