<?php
/**
 * Feed storage.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Data;

use OddevenLeadRouting\DTO\Feed;
use OddevenLeadRouting\Support\Result;
use wpdb;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin tables have no core API; feed lookups happen once per submission, not per page view.

/**
 * Reads and writes the feeds table.
 *
 * Feeds hold no secrets, so unlike {@see ConnectionRepository} every read path
 * returns fully populated objects. The JSON columns (`mapping`, `conditions`,
 * `options`) are decoded on the way out and encoded on the way in; callers work
 * with arrays only.
 */
final class FeedRepository {

	/**
	 * WordPress database handle.
	 *
	 * @var wpdb
	 */
	private $wpdb;

	/**
	 * Constructor.
	 *
	 * @param wpdb $wpdb WordPress database handle.
	 */
	public function __construct( wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	/**
	 * Fetch one feed.
	 *
	 * @param int $id Feed id.
	 * @return Feed|null Null when the row does not exist.
	 */
	public function find( int $id ): ?Feed {
		$wpdb = $this->wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				Schema::table( Schema::TABLE_FEEDS ),
				$id
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		/** @var array<string, mixed> $row */
		return Feed::from_row( $row );
	}

	/**
	 * Active feeds bound to one form of one source.
	 *
	 * This is the hot path: it runs on every form submission, so it is covered by
	 * the `source_form` index.
	 *
	 * @param string $source         Adapter source id, for example `cf7`.
	 * @param string $source_form_id Host plugin form identifier.
	 * @return array<int, Feed>
	 */
	public function find_active_for_form( string $source, string $source_form_id ): array {
		$rows = QueryBuilder::from( Schema::TABLE_FEEDS )
			->where( 'source', $source )
			->where( 'source_form_id', $source_form_id )
			->where( 'is_active', 1 )
			->order_by( 'id' )
			->get_rows( $this->wpdb );

		return $this->hydrate_many( $rows );
	}

	/**
	 * List feeds.
	 *
	 * @param array<string, mixed> $args Optional `source`, `is_active`, `limit`, `offset`.
	 * @return array<int, Feed>
	 */
	public function find_all( array $args = array() ): array {
		$query = QueryBuilder::from( Schema::TABLE_FEEDS );

		if ( isset( $args['source'] ) && is_string( $args['source'] ) && '' !== $args['source'] ) {
			$query->where( 'source', $args['source'] );
		}

		if ( isset( $args['is_active'] ) ) {
			$query->where( 'is_active', $args['is_active'] ? 1 : 0 );
		}

		if ( isset( $args['connection_external_id'] ) && is_string( $args['connection_external_id'] ) ) {
			$query->where( 'connection_external_id', $args['connection_external_id'] );
		}

		$query->order_by(
			isset( $args['orderby'] ) && is_string( $args['orderby'] ) ? $args['orderby'] : 'name',
			isset( $args['order'] ) && is_string( $args['order'] ) ? $args['order'] : QueryBuilder::ASC,
			'name'
		);

		$query->limit( isset( $args['limit'] ) && is_numeric( $args['limit'] ) ? (int) $args['limit'] : 100 );
		$query->offset( isset( $args['offset'] ) && is_numeric( $args['offset'] ) ? (int) $args['offset'] : 0 );

		return $this->hydrate_many( $query->get_rows( $this->wpdb ) );
	}

	/**
	 * Number of stored feeds.
	 *
	 * @return int
	 */
	public function count(): int {
		return QueryBuilder::from( Schema::TABLE_FEEDS )->count( $this->wpdb );
	}

	/**
	 * Insert or update a feed.
	 *
	 * @param Feed $feed Feed to persist.
	 * @return Result Success value is the feed id as an int.
	 */
	public function save( Feed $feed ): Result {
		$wpdb = $this->wpdb;

		$now = gmdate( 'Y-m-d H:i:s' );

		// A feed keeps its portable id for life. Generated here rather than in the DTO
		// so that an unsaved object cannot claim one, exactly as connections do it.
		$external_id = '' === $feed->get_external_id() ? wp_generate_uuid4() : $feed->get_external_id();

		$data = array(
			'external_id'            => $external_id,
			'name'                   => $feed->get_name(),
			'source'                 => $feed->get_source(),
			'source_form_id'         => $feed->get_source_form_id(),
			'connection_external_id' => $feed->get_connection_external_id(),
			'transport'              => $feed->get_transport(),
			'sobject'                => $feed->get_sobject(),
			'org_id'                 => $feed->get_org_id(),
			'mapping'                => self::encode_json( $feed->get_mapping() ),
			'conditions'             => self::encode_json( $feed->get_conditions() ),
			'options'                => self::encode_json( $feed->get_options() ),
			'is_active'              => $feed->is_active() ? 1 : 0,
			'updated_at'             => $now,
		);

		$table = Schema::table( Schema::TABLE_FEEDS );
		$id    = $feed->get_id();

		$formats = ColumnFormats::for_columns( Schema::TABLE_FEEDS, $data );

		if ( null === $id ) {
			$data['created_at'] = $now;
			$formats[]          = '%s';

			if ( false === $wpdb->insert( $table, $data, $formats ) ) {
				return Result::fail( 'db_insert_failed', $wpdb->last_error );
			}

			return Result::ok( (int) $wpdb->insert_id );
		}

		if ( false === $wpdb->update( $table, $data, array( 'id' => $id ), $formats, array( '%d' ) ) ) {
			return Result::fail( 'db_update_failed', $wpdb->last_error );
		}

		return Result::ok( $id );
	}

	/**
	 * Activate or deactivate a feed.
	 *
	 * @param int  $id        Feed id.
	 * @param bool $is_active Whether the feed should run.
	 * @return Result Success value is null.
	 */
	public function set_active( int $id, bool $is_active ): Result {
		$wpdb = $this->wpdb;

		$data = array(
			'is_active'  => $is_active ? 1 : 0,
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		);

		$updated = $wpdb->update(
			Schema::table( Schema::TABLE_FEEDS ),
			$data,
			array( 'id' => $id ),
			ColumnFormats::for_columns( Schema::TABLE_FEEDS, $data ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return Result::fail( 'db_update_failed', $wpdb->last_error );
		}

		return Result::ok();
	}

	/**
	 * Delete a feed.
	 *
	 * Submissions belonging to it are kept, so that a delivery history survives a
	 * configuration change.
	 *
	 * @param int $id Feed id.
	 * @return Result Success value is the number of rows deleted.
	 */
	public function delete( int $id ): Result {
		$wpdb = $this->wpdb;

		$deleted = $wpdb->delete(
			Schema::table( Schema::TABLE_FEEDS ),
			array( 'id' => $id ),
			array( '%d' )
		);

		if ( false === $deleted ) {
			return Result::fail( 'db_delete_failed', $wpdb->last_error );
		}

		return Result::ok( (int) $deleted );
	}

	/**
	 * Build Feed objects from raw rows.
	 *
	 * @param mixed $rows Result of wpdb::get_results() with ARRAY_A.
	 * @return array<int, Feed>
	 */
	private function hydrate_many( $rows ): array {
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$feeds = array();

		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				/** @var array<string, mixed> $row */
				$feeds[] = Feed::from_row( $row );
			}
		}

		return $feeds;
	}

	/**
	 * Encode one JSON column.
	 *
	 * @param array<string, mixed> $value Decoded column value.
	 * @return string
	 */
	private static function encode_json( array $value ): string {
		$encoded = wp_json_encode( $value );

		return is_string( $encoded ) ? $encoded : '{}';
	}
}
