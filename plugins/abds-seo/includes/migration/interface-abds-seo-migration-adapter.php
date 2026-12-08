<?php
/**
 * Contract every "source" SEO plugin adapter must implement so the
 * ABDS_SEO_Migration_Manager can read its data through one uniform interface.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Uniform read/deactivate contract for a source SEO plugin adapter.
 */
interface ABDS_SEO_Migration_Adapter {

	/**
	 * Whether the source plugin is currently installed and active.
	 *
	 * @return bool
	 */
	public function is_active(): bool;

	/**
	 * Human-readable name of the source plugin, e.g. "Yoast SEO".
	 *
	 * @return string
	 */
	public function get_name(): string;

	/**
	 * Machine-readable slug, e.g. "yoast". Used as `source_plugin` in the migration log.
	 *
	 * @return string
	 */
	public function get_slug(): string;

	/**
	 * Reads the source plugin's meta title for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public function get_meta_title( int $post_id ): string;

	/**
	 * Reads the source plugin's meta description for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public function get_meta_description( int $post_id ): string;

	/**
	 * Reads the source plugin's canonical URL for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public function get_canonical( int $post_id ): string;

	/**
	 * Reads the source plugin's robots meta (noindex/nofollow) for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{noindex: bool, nofollow: bool}
	 */
	public function get_robots( int $post_id ): array;

	/**
	 * Reads the source plugin's Open Graph title for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public function get_og_title( int $post_id ): string;

	/**
	 * Reads the source plugin's Open Graph description for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public function get_og_description( int $post_id ): string;

	/**
	 * Reads the source plugin's focus keyword for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public function get_focus_keyword( int $post_id ): string;

	/**
	 * Number of posts/pages that have at least one migratable field set.
	 * Used to show a count before migration starts.
	 *
	 * @return int
	 */
	public function count_migratable_pages(): int;

	/**
	 * Attempts to deactivate the source plugin after a confirmed migration.
	 *
	 * @return bool True if the plugin was found active and is now deactivated.
	 */
	public function deactivate_self(): bool;
}
