<?php
/**
 * Data access for Theme Builder templates.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Data;

use Hosturia\Builder\Core\Config;
use Hosturia\Builder\ThemeBuilder\Conditions\ConditionRegistry;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;

defined( 'ABSPATH' ) || exit;

/**
 * Settings live in one post meta value (the editable source). On every change
 * they are compiled into the indexed hosturia_builder_conditions table, which
 * is what the front end reads: one indexed query per request, and none at all
 * when no published template of the needed type exists (tracked in a tiny
 * autoloaded option).
 */
final class TemplateRepository {

	public const META = '_hosturia_builder_template';

	public const OPTION_TYPES = 'hosturia_builder_active_template_types';

	private const CACHE_KEY = 'template_rules';

	/**
	 * Constructor.
	 *
	 * @param ConditionRegistry $conditions Conditions (for specificity).
	 */
	public function __construct( private readonly ConditionRegistry $conditions ) {}

	/**
	 * Settings of a template, or null when the post is not a template.
	 *
	 * @param int $post_id Template id.
	 * @return array<string, mixed>|null
	 */
	public function settings( int $post_id ): ?array {
		if ( get_post_type( $post_id ) !== TemplatePostType::name() ) {
			return null;
		}

		$settings = json_decode( (string) get_post_meta( $post_id, self::META, true ), true );

		return is_array( $settings ) ? $settings : null;
	}

	/**
	 * Save sanitized settings and rebuild the index rows.
	 *
	 * @param int                  $post_id  Template id.
	 * @param array<string, mixed> $settings Sanitized settings.
	 */
	public function save_settings( int $post_id, array $settings ): void {
		update_post_meta( $post_id, self::META, wp_slash( (string) wp_json_encode( $settings, JSON_UNESCAPED_UNICODE ) ) );
		$this->sync( $post_id );
	}

	/**
	 * Templates for the dashboard (all statuses except trash).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function all(): array {
		return array_values( array_filter( $this->all_templates(), static fn( array $template ): bool => current_user_can( 'edit_post', (int) $template['id'] ) ) );
	}

	/**
	 * Every template, without the per-template permission check of all().
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function all_templates(): array {
		$posts = get_posts(
			array(
				'post_type'      => TemplatePostType::name(),
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Admin dashboard: every template on one screen.
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		$templates = array();
		foreach ( $posts as $post ) {
			$templates[] = array(
				'id'       => $post->ID,
				'title'    => get_the_title( $post ),
				'status'   => $post->post_status,
				'modified' => $post->post_modified_gmt,
				'settings' => $this->settings( $post->ID ),
			);
		}

		return $templates;
	}

	/**
	 * Rule rows of active, published templates of some types (front end).
	 *
	 * @param string[] $types Template types.
	 * @return array<int, array<string, mixed>>
	 */
	public function rules_for( array $types ): array {
		$types = array_values( array_intersect( $types, (array) get_option( self::OPTION_TYPES, array() ) ) );
		if ( array() === $types ) {
			return array();
		}

		$group  = (string) Config::get( 'cache_group' );
		$key    = self::CACHE_KEY . '_' . md5( implode( ',', $types ) . wp_cache_get_last_changed( self::CACHE_KEY ) );
		$cached = wp_cache_get( $key, $group );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		$table        = SchemaManager::table( SchemaManager::TABLE_CONDITIONS );
		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached below.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One %s per value, built above.
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The %s placeholders are built above.
				"SELECT template_id, template_type, rule, context, subject, object_id, specificity, priority, updated_at FROM %i WHERE active = 1 AND template_type IN ({$placeholders})",
				$table,
				...$types
			),
			ARRAY_A
		);

		wp_cache_set( $key, $rows, $group );

		return $rows;
	}

	/**
	 * Rebuild the index rows of one template from its settings and status.
	 *
	 * @param int $post_id Template id.
	 */
	public function sync( int $post_id ): void {
		global $wpdb;
		$table = SchemaManager::table( SchemaManager::TABLE_CONDITIONS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cache cleared below.
		$wpdb->delete( $table, array( 'template_id' => $post_id ), array( '%d' ) );

		$settings = $this->settings( $post_id );
		$post     = get_post( $post_id );

		if ( null !== $settings && $post instanceof \WP_Post && 'publish' === $post->post_status && ! empty( $settings['active'] ) ) {
			foreach ( (array) $settings['conditions'] as $rule ) {
				$condition = $this->conditions->get( (string) $rule['condition'] );
				if ( null === $condition ) {
					continue;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Index write; cache cleared below.
				$wpdb->insert(
					$table,
					array(
						'template_id'   => $post_id,
						'template_type' => (string) $settings['type'],
						'rule'          => (string) $rule['rule'],
						'context'       => $condition->id(),
						'subject'       => (string) $rule['subject'],
						'object_id'     => (int) $rule['object_id'],
						'specificity'   => $condition->specificity( (int) $rule['object_id'] ),
						'priority'      => (int) $settings['priority'],
						'active'        => 1,
						'updated_at'    => $post->post_modified_gmt,
					),
					array( '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s' )
				);
			}//end foreach
		}//end if

		$this->refresh_types();
	}

	/**
	 * Remove the index rows of a template.
	 *
	 * @param int $post_id Template id.
	 */
	public function forget( int $post_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cache cleared below.
		$wpdb->delete( SchemaManager::table( SchemaManager::TABLE_CONDITIONS ), array( 'template_id' => $post_id ), array( '%d' ) );
		$this->refresh_types();
	}

	/**
	 * Recompute which template types have published rules, and clear caches.
	 */
	private function refresh_types(): void {
		global $wpdb;
		$table = SchemaManager::table( SchemaManager::TABLE_CONDITIONS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin write path.
		$types = array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT template_type FROM %i WHERE active = 1 AND rule = 'include'", $table ) ) );
		sort( $types );

		update_option( self::OPTION_TYPES, $types, true );

		// Changing "last changed" makes every cached rule set stale (works with any object cache).
		wp_cache_set_last_changed( self::CACHE_KEY );
	}
}
