<?php
/**
 * Data access for the hosturia_builder_documents table.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Data;

use Hosturia\Builder\Core\Config;
use Hosturia\Builder\Document\Document;
use Hosturia\Builder\Document\Migrator;
use Hosturia\Builder\Document\DocumentRecord;

defined( 'ABSPATH' ) || exit;

/**
 * The only class that reads or writes builder documents.
 *
 * Reads are cached in the object cache (per request without a persistent
 * cache, shared across requests with Redis or Memcached).
 */
final class DocumentRepository {

	/**
	 * Find the document of a post.
	 *
	 * @param int $post_id Post id.
	 */
	public function find( int $post_id ): ?DocumentRecord {
		$group  = (string) Config::get( 'cache_group' );
		$cached = wp_cache_get( $this->cache_key( $post_id ), $group );

		if ( is_array( $cached ) ) {
			return $this->hydrate( $cached );
		}

		global $wpdb;
		$table = SchemaManager::table( SchemaManager::TABLE_DOCUMENTS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached above.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT post_id, doc_type, schema_version, content, css, css_hash, assets, updated_at FROM %i WHERE post_id = %d',
				$table,
				$post_id
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			// Cache the miss too, so a missing document never costs a second query.
			wp_cache_set( $this->cache_key( $post_id ), array(), $group );
			return null;
		}

		wp_cache_set( $this->cache_key( $post_id ), $row, $group );

		return $this->hydrate( $row );
	}

	/**
	 * Load several documents with one query and keep them in the cache,
	 * so later find() calls cost nothing (page + header + footer = one query).
	 *
	 * @param int[] $post_ids Post ids.
	 */
	public function prime( array $post_ids ): void {
		$group   = (string) Config::get( 'cache_group' );
		$missing = array_values(
			array_filter(
				array_unique( array_map( 'intval', $post_ids ) ),
				fn( int $id ): bool => $id > 0 && false === wp_cache_get( $this->cache_key( $id ), $group )
			)
		);

		if ( array() === $missing ) {
			return;
		}

		global $wpdb;
		$table        = SchemaManager::table( SchemaManager::TABLE_DOCUMENTS );
		$placeholders = implode( ',', array_fill( 0, count( $missing ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fills the cache.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One %d per value, built above.
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The %d placeholders are built above.
				"SELECT post_id, doc_type, schema_version, content, css, css_hash, assets, updated_at FROM %i WHERE post_id IN ({$placeholders})",
				$table,
				...$missing
			),
			ARRAY_A
		);

		$found = array();
		foreach ( $rows as $row ) {
			$found[ (int) $row['post_id'] ] = true;
			wp_cache_set( $this->cache_key( (int) $row['post_id'] ), $row, $group );
		}
		foreach ( $missing as $id ) {
			if ( ! isset( $found[ $id ] ) ) {
				wp_cache_set( $this->cache_key( $id ), array(), $group );
			}
		}
	}

	/**
	 * Insert or update a post's document.
	 *
	 * @param int                  $post_id  Post id.
	 * @param string               $doc_type Document type.
	 * @param Document             $document Validated document.
	 * @param string               $css      Sanitized CSS.
	 * @param array<string, mixed> $assets Small metadata (widget style hashes).
	 * @return bool
	 */
	public function save( int $post_id, string $doc_type, Document $document, string $css, array $assets = array() ): bool {
		global $wpdb;
		$table = SchemaManager::table( SchemaManager::TABLE_DOCUMENTS );

		$content = wp_json_encode( $document->to_array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $content ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cache cleared below.
		$result = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (post_id, doc_type, schema_version, content, css, css_hash, assets, updated_at)
				VALUES (%d, %s, %d, %s, %s, %s, %s, %s)
				ON DUPLICATE KEY UPDATE doc_type = VALUES(doc_type), schema_version = VALUES(schema_version),
				content = VALUES(content), css = VALUES(css), css_hash = VALUES(css_hash),
				assets = VALUES(assets), updated_at = VALUES(updated_at)',
				$table,
				$post_id,
				$doc_type,
				$document->schema_version(),
				$content,
				$css,
				'' === $css ? '' : md5( $css ),
				(string) wp_json_encode( (object) $assets ),
				current_time( 'mysql', true )
			)
		);

		$this->forget( $post_id );

		return false !== $result;
	}

	/**
	 * Post id => assets of every document (admin tools only).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function all_assets(): array {
		global $wpdb;
		$table = SchemaManager::table( SchemaManager::TABLE_DOCUMENTS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin tool.
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, assets FROM %i', $table ), ARRAY_A );
		$assets = array();

		foreach ( $rows as $row ) {
			$decoded                         = json_decode( (string) $row['assets'], true );
			$assets[ (int) $row['post_id'] ] = is_array( $decoded ) ? $decoded : array();
		}

		return $assets;
	}

	/**
	 * Delete a post's document.
	 *
	 * @param int $post_id Post id.
	 */
	public function delete( int $post_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cache cleared below.
		$wpdb->delete( SchemaManager::table( SchemaManager::TABLE_DOCUMENTS ), array( 'post_id' => $post_id ), array( '%d' ) );

		$this->forget( $post_id );
	}

	/**
	 * Remove a post's document from the cache.
	 *
	 * @param int $post_id Post id.
	 */
	public function forget( int $post_id ): void {
		wp_cache_delete( $this->cache_key( $post_id ), (string) Config::get( 'cache_group' ) );
	}

	/**
	 * Build a record from a database row. Invalid JSON yields null.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	private function hydrate( array $row ): ?DocumentRecord {
		if ( array() === $row ) {
			return null;
		}

		$data = json_decode( (string) $row['content'], true );
		if ( ! is_array( $data ) || ! isset( $data['nodes'] ) || ! is_array( $data['nodes'] ) ) {
			return null;
		}

		$assets = json_decode( (string) ( $row['assets'] ?? '' ), true );
		$assets = is_array( $assets ) ? $assets : array();

		// Documents saved in an older format are upgraded in memory.
		$migrated = Migrator::migrate( (int) $row['schema_version'], $data['nodes'] );

		return new DocumentRecord(
			(int) $row['post_id'],
			(string) $row['doc_type'],
			new Document( $migrated['version'], $migrated['nodes'] ),
			(string) $row['css'],
			(string) $row['css_hash'],
			(string) $row['updated_at'],
			array_values( array_filter( (array) ( $assets['scripts'] ?? array() ), 'is_string' ) ),
			! empty( $assets['dynamic'] ),
			array_values( array_filter( array_map( 'intval', (array) ( $assets['depends'] ?? array() ) ) ) )
		);
	}

	/**
	 * Post ids of documents saved in an older format (Tools upgrade).
	 *
	 * @param int $limit Maximum ids.
	 * @return int[]
	 */
	public function outdated( int $limit ): array {
		global $wpdb;
		$table = SchemaManager::table( SchemaManager::TABLE_DOCUMENTS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin tool, must be live.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE schema_version < %d LIMIT %d', $table, HOSTURIA_BUILDER_SCHEMA_VERSION, $limit ) ) );
	}

	/**
	 * Cache key of a post's document.
	 *
	 * @param int $post_id Post id.
	 */
	private function cache_key( int $post_id ): string {
		return 'doc_' . $post_id;
	}
}
