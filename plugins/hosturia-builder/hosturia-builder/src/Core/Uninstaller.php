<?php
/**
 * Full cleanup on uninstall.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Core;

use Hosturia\Builder\Data\SchemaManager;
use Hosturia\Builder\Data\SettingsRepository;
use Hosturia\Builder\Data\TemplateRepository;
use Hosturia\Builder\Forms\SubmissionPostType;
use Hosturia\Builder\Frontend\PageController;
use Hosturia\Builder\Library\Importer;
use Hosturia\Builder\ThemeBuilder\PageOverrides;
use Hosturia\Builder\ThemeBuilder\PreviewTargets;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;

defined( 'ABSPATH' ) || exit;

/**
 * Removes everything the plugin created: tables, options, transients, post
 * meta, its templates and form submissions, capabilities and the uploads
 * folder. Pages themselves are kept (with the clean text copy of their design).
 */
final class Uninstaller {

	/**
	 * Run for every site.
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::uninstall_site();
			return;
		}

		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( (int) $site_id );
			self::uninstall_site();
			restore_current_blog();
		}
	}

	/**
	 * Clean the current site.
	 */
	private static function uninstall_site(): void {
		( new SchemaManager() )->drop();
		SubmissionPostType::delete_all();
		self::delete_posts( TemplatePostType::name() );
		( new Capabilities() )->remove();
		( new UploadsDirectory() )->remove_all();

		delete_option( SettingsRepository::OPTION );
		delete_option( TemplateRepository::OPTION_TYPES );
		delete_option( Logger::OPTION_FILE_KEY );
		delete_option( \Hosturia\Builder\Styling\StyleRegenerationQueue::OPTION );
		delete_option( \Hosturia\Builder\Styling\StyleRegenerationQueue::OPTION_CHECKED );
		wp_clear_scheduled_hook( \Hosturia\Builder\Styling\StyleRegenerationQueue::HOOK );
		// Catalog cache of versions before 1.5.0 (the library came from a server then).
		delete_transient( 'hosturia_builder_library_manifest' );
		self::delete_rate_limits();
		foreach ( array( PageController::META_ENABLED, TemplateRepository::META, PageOverrides::META, PreviewTargets::META, Importer::META_SOURCE ) as $key ) {
			delete_post_meta_by_key( $key );
		}

		// Not every object cache can flush one group; WordPress warns when it cannot.
		if ( wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( (string) Config::get( 'cache_group' ) );
		}
	}

	/**
	 * Delete every post of a type, in batches (also used for form submissions).
	 *
	 * @param string $post_type Post type.
	 */
	public static function delete_posts( string $post_type ): void {
		do {
			$ids = get_posts(
				array(
					'post_type'      => $post_type,
					// "any" leaves out trashed posts: list every status.
					'post_status'    => array_keys( get_post_stati() ),
					'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Uninstall, in batches.
					'fields'         => 'ids',
				)
			);
			foreach ( $ids as $id ) {
				wp_delete_post( (int) $id, true );
			}
			$batch = count( $ids );
		} while ( 200 === $batch );
	}

	/**
	 * Remove the per-visitor rate-limit counters (transients that expire
	 * within a minute anyway).
	 */
	private static function delete_rate_limits(): void {
		global $wpdb;
		$like         = $wpdb->esc_like( '_transient_hosturia_builder_rl_' ) . '%';
		$like_timeout = $wpdb->esc_like( '_transient_timeout_hosturia_builder_rl_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall only.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like, $like_timeout ) );
	}
}
