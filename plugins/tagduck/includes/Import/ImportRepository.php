<?php
/**
 * Rows of the `tagduck_imports` and `tagduck_import_items` tables.
 *
 * @package TagDuck
 */

namespace TagDuck\Import;

use TagDuck\Db\JobRepository;
use TagDuck\Db\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Time fields are Unix timestamps in the API of this class and UTC `datetime` values in the tables.
 * Tests replace the class with an in-memory subclass.
 *
 * @phpstan-type ImportRow array{id:int,uuid:string,user_id:int,remote_job_id:string,status:string,settings:array<string,mixed>,item_count:int,uploaded_count:int,created_at:int,submitted_at:?int,last_activity_at:int,last_progress_at:?int,next_poll_at:?int,failures:int,last_error:string}
 * @phpstan-type ItemRow array{id:int,import_id:int,original_name:string,size:int,mime:string,per_image_context:string,remote_image_id:string,status:string,error_code:string,error_message:string,final_filename:string,description:string,keywords:list<string>,latitude:?float,longitude:?float,edited:bool,attachment_id:?int,added_at:?int}
 */
class ImportRepository {

	private const IMPORT_FIELDS = array( 'remote_job_id', 'status', 'settings', 'item_count', 'uploaded_count', 'submitted_at', 'last_activity_at', 'last_progress_at', 'next_poll_at', 'failures', 'last_error' );

	private const ITEM_FIELDS = array( 'remote_image_id', 'status', 'error_code', 'error_message', 'final_filename', 'description', 'keywords', 'latitude', 'longitude', 'edited', 'attachment_id', 'added_at', 'size', 'mime', 'original_name', 'per_image_context' );

	/**
	 * Inserts an import.
	 *
	 * @param int                 $user_id        Owner.
	 * @param string              $uuid           Idempotency key sent to TagDuck.
	 * @param string              $remote_job_id  Remote job id.
	 * @param array<string,mixed> $settings       What the user chose (shown again, never the key).
	 * @param int                 $item_count     Number of photos.
	 * @param int                 $now            Time.
	 * @return int New row id (0 on failure).
	 */
	public function create( int $user_id, string $uuid, string $remote_job_id, array $settings, int $item_count, int $now ): int {
		global $wpdb;

		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
			Schema::imports_table(),
			array(
				'uuid'             => $uuid,
				'user_id'          => $user_id,
				'remote_job_id'    => $remote_job_id,
				'status'           => Status::DRAFT,
				'settings'         => (string) wp_json_encode( $settings ),
				'item_count'       => $item_count,
				'uploaded_count'   => 0,
				'created_at'       => JobRepository::to_datetime( $now ),
				'last_activity_at' => JobRepository::to_datetime( $now ),
				'failures'         => 0,
			)
		);

		return false === $ok ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * One import.
	 *
	 * @param int $id Import id.
	 * @return array<string,mixed>|null ImportRow.
	 */
	public function find( int $id ): ?array {
		global $wpdb;

		$table = Schema::imports_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.

		return is_array( $row ) ? self::import_from_row( $row ) : null;
	}

	/**
	 * The import with this idempotency key, if any.
	 *
	 * @param string $uuid Key.
	 * @return array<string,mixed>|null ImportRow.
	 */
	public function find_by_uuid( string $uuid ): ?array {
		global $wpdb;

		$table = Schema::imports_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE uuid = %s", $uuid ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.

		return is_array( $row ) ? self::import_from_row( $row ) : null;
	}

	/**
	 * A user's imports, newest first.
	 *
	 * @param int $user_id Owner.
	 * @param int $limit   Maximum rows.
	 * @return list<array<string,mixed>> ImportRow list.
	 */
	public function for_user( int $user_id, int $limit = 50 ): array {
		global $wpdb;

		$table = Schema::imports_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY id DESC LIMIT %d", $user_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
		$out   = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) ) {
				$out[] = self::import_from_row( $row );
			}
		}

		return $out;
	}

	/**
	 * Updates an import (only known columns; time fields are Unix timestamps or null).
	 *
	 * @param int                 $id     Import id.
	 * @param array<string,mixed> $fields Fields.
	 * @return void
	 */
	public function update( int $id, array $fields ): void {
		global $wpdb;

		$data = $this->import_data( $fields );
		if ( array() !== $data ) {
			$wpdb->update( Schema::imports_table(), $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
		}
	}

	/**
	 * Table columns for the known import fields.
	 *
	 * @param array<string,mixed> $fields Fields.
	 * @return array<string,mixed>
	 */
	private function import_data( array $fields ): array {
		$data = array();
		foreach ( $fields as $key => $value ) {
			if ( ! in_array( $key, self::IMPORT_FIELDS, true ) ) {
				continue;
			}
			if ( in_array( $key, array( 'submitted_at', 'last_activity_at', 'last_progress_at', 'next_poll_at' ), true ) ) {
				$data[ $key ] = null === $value ? null : JobRepository::to_datetime( (int) $value );
			} elseif ( 'settings' === $key ) {
				$data[ $key ] = (string) wp_json_encode( $value );
			} else {
				$data[ $key ] = $value;
			}
		}

		return $data;
	}

	/**
	 * Updates an import only while it still has the given status (a user cancel must never be overwritten by a
	 * poll that started before it).
	 *
	 * @param int                 $id     Import id.
	 * @param string              $status Status the row must still have.
	 * @param array<string,mixed> $fields Fields (same rules as update()).
	 * @return bool Whether the row was changed.
	 */
	public function update_while( int $id, string $status, array $fields ): bool {
		global $wpdb;

		$data = $this->import_data( $fields );
		if ( array() === $data ) {
			return false;
		}
		$rows = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
			Schema::imports_table(),
			$data,
			array(
				'id'     => $id,
				'status' => $status,
			)
		);

		return is_int( $rows ) && $rows > 0;
	}

	/**
	 * Deletes imports (and their photos) created before a time.
	 *
	 * @param int $before Unix time.
	 * @return int Imports removed.
	 */
	public function purge_older_than( int $before ): int {
		global $wpdb;

		$imports = Schema::imports_table();
		$items   = Schema::items_table();
		$cutoff  = JobRepository::to_datetime( $before );
		$wpdb->query( $wpdb->prepare( "DELETE i FROM {$items} i INNER JOIN {$imports} m ON m.id = i.import_id WHERE m.created_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin tables.
		$removed = $wpdb->query( $wpdb->prepare( "DELETE FROM {$imports} WHERE created_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.

		return is_int( $removed ) ? $removed : 0;
	}

	/**
	 * Deletes an import and its photos.
	 *
	 * @param int $id Import id.
	 * @return void
	 */
	public function delete( int $id ): void {
		global $wpdb;

		$wpdb->delete( Schema::items_table(), array( 'import_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
		$wpdb->delete( Schema::imports_table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
	}

	/**
	 * Imports whose results still depend on the API key: still open at TagDuck (draft / processing), or finished
	 * with processed photos that were not added to the Media Library yet. Used to warn before the key is replaced.
	 *
	 * @return array{imports:int,photos:int} Imports counted, and their photos that could still be fetched but were not added.
	 */
	public function pending_summary(): array {
		global $wpdb;

		$imports = Schema::imports_table();
		$items   = Schema::items_table();

		$import_count = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin tables.
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$imports} m WHERE m.status IN (%s,%s) OR ( m.status IN (%s,%s) AND EXISTS ( SELECT 1 FROM {$items} i WHERE i.import_id = m.id AND i.status = %s AND ( i.attachment_id IS NULL OR i.attachment_id = 0 ) ) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names built from $wpdb->prefix.
				Status::DRAFT,
				Status::PROCESSING,
				Status::DONE,
				Status::PARTIAL_ERROR,
				Status::ITEM_DONE
			)
		);
		$photo_count  = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin tables.
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$items} i INNER JOIN {$imports} m ON m.id = i.import_id WHERE m.status IN (%s,%s,%s,%s) AND i.status IN (%s,%s,%s,%s) AND ( i.attachment_id IS NULL OR i.attachment_id = 0 )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names built from $wpdb->prefix.
				Status::DRAFT,
				Status::PROCESSING,
				Status::DONE,
				Status::PARTIAL_ERROR,
				Status::ITEM_UPLOADED,
				Status::ITEM_PENDING,
				Status::ITEM_PROCESSING,
				Status::ITEM_DONE
			)
		);

		return array(
			'imports' => (int) $import_count,
			'photos'  => (int) $photo_count,
		);
	}

	/**
	 * Registers photos of an import.
	 *
	 * @param int                                                       $import_id Import id.
	 * @param list<array{name:string,size:int,mime:string,note:string}> $files     Photos.
	 * @return list<int> Item ids in the same order (they are the `clientRef` values).
	 */
	public function add_items( int $import_id, array $files ): array {
		global $wpdb;

		$ids = array();
		foreach ( $files as $file ) {
			$ok    = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
				Schema::items_table(),
				array(
					'import_id'         => $import_id,
					'original_name'     => $file['name'],
					'size'              => $file['size'],
					'mime'              => $file['mime'],
					'per_image_context' => '' === $file['note'] ? null : $file['note'],
					'status'            => Status::ITEM_REGISTERED,
				)
			);
			$ids[] = false === $ok ? 0 : (int) $wpdb->insert_id;
		}

		return $ids;
	}

	/**
	 * Photos of an import in registration order.
	 *
	 * @param int $import_id Import id.
	 * @return list<array<string,mixed>> ItemRow list.
	 */
	public function items( int $import_id ): array {
		global $wpdb;

		$table = Schema::items_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE import_id = %d ORDER BY id ASC", $import_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
		$out   = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) ) {
				$out[] = self::item_from_row( $row );
			}
		}

		return $out;
	}

	/**
	 * Photos of several imports with one query, grouped by import id (registration order inside each).
	 *
	 * @param int[] $import_ids Import ids.
	 * @return array<int,list<array<string,mixed>>> Import id => ItemRow list.
	 */
	public function items_for( array $import_ids ): array {
		global $wpdb;

		$import_ids = array_values( array_unique( array_map( 'intval', $import_ids ) ) );
		if ( array() === $import_ids ) {
			return array();
		}
		$table        = Schema::items_table();
		$placeholders = implode( ',', array_fill( 0, count( $import_ids ), '%d' ) );
		$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE import_id IN ({$placeholders}) ORDER BY id ASC", $import_ids ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Plugin table, placeholders built from the id count.
		$out          = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) ) {
				$item                        = self::item_from_row( $row );
				$out[ $item['import_id'] ][] = $item;
			}
		}

		return $out;
	}

	/**
	 * Photos by row id (one query), keyed by id. Used to fill in data for attachments added before the plugin
	 * stored it on the attachment itself.
	 *
	 * @param int[] $item_ids Photo row ids.
	 * @return array<int,array<string,mixed>> Item id => ItemRow.
	 */
	public function items_by_ids( array $item_ids ): array {
		global $wpdb;

		$item_ids = array_values( array_unique( array_filter( array_map( 'intval', $item_ids ) ) ) );
		if ( array() === $item_ids ) {
			return array();
		}
		$table        = Schema::items_table();
		$placeholders = implode( ',', array_fill( 0, count( $item_ids ), '%d' ) );
		$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id IN ({$placeholders})", $item_ids ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Plugin table, placeholders built from the id count.
		$out          = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) ) {
				$item               = self::item_from_row( $row );
				$out[ $item['id'] ] = $item;
			}
		}

		return $out;
	}

	/**
	 * Updates a photo (only known columns).
	 *
	 * @param int                 $id     Item id.
	 * @param array<string,mixed> $fields Fields.
	 * @return void
	 */
	public function update_item( int $id, array $fields ): void {
		global $wpdb;

		$data = array();
		foreach ( $fields as $key => $value ) {
			if ( ! in_array( $key, self::ITEM_FIELDS, true ) ) {
				continue;
			}
			if ( 'keywords' === $key ) {
				$data[ $key ] = (string) wp_json_encode( array_values( (array) $value ) );
			} elseif ( 'added_at' === $key ) {
				$data[ $key ] = null === $value ? null : JobRepository::to_datetime( (int) $value );
			} elseif ( 'edited' === $key ) {
				$data[ $key ] = $value ? 1 : 0;
			} else {
				$data[ $key ] = $value;
			}
		}
		if ( array() !== $data ) {
			$wpdb->update( Schema::items_table(), $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
		}
	}

	/**
	 * Maps a table row.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed> ImportRow.
	 */
	public static function import_from_row( array $row ): array {
		$settings = json_decode( (string) ( $row['settings'] ?? '' ), true );

		return array(
			'id'               => (int) ( $row['id'] ?? 0 ),
			'uuid'             => (string) ( $row['uuid'] ?? '' ),
			'user_id'          => (int) ( $row['user_id'] ?? 0 ),
			'remote_job_id'    => (string) ( $row['remote_job_id'] ?? '' ),
			'status'           => (string) ( $row['status'] ?? '' ),
			'settings'         => is_array( $settings ) ? $settings : array(),
			'item_count'       => (int) ( $row['item_count'] ?? 0 ),
			'uploaded_count'   => (int) ( $row['uploaded_count'] ?? 0 ),
			'created_at'       => (int) JobRepository::from_datetime( $row['created_at'] ?? null ),
			'submitted_at'     => JobRepository::from_datetime( $row['submitted_at'] ?? null ),
			'last_activity_at' => (int) JobRepository::from_datetime( $row['last_activity_at'] ?? null ),
			'last_progress_at' => JobRepository::from_datetime( $row['last_progress_at'] ?? null ),
			'next_poll_at'     => JobRepository::from_datetime( $row['next_poll_at'] ?? null ),
			'failures'         => (int) ( $row['failures'] ?? 0 ),
			'last_error'       => (string) ( $row['last_error'] ?? '' ),
		);
	}

	/**
	 * Maps a table row.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed> ItemRow.
	 */
	public static function item_from_row( array $row ): array {
		$keywords = json_decode( (string) ( $row['keywords'] ?? '' ), true );

		return array(
			'id'                => (int) ( $row['id'] ?? 0 ),
			'import_id'         => (int) ( $row['import_id'] ?? 0 ),
			'original_name'     => (string) ( $row['original_name'] ?? '' ),
			'size'              => (int) ( $row['size'] ?? 0 ),
			'mime'              => (string) ( $row['mime'] ?? '' ),
			'per_image_context' => (string) ( $row['per_image_context'] ?? '' ),
			'remote_image_id'   => (string) ( $row['remote_image_id'] ?? '' ),
			'status'            => (string) ( $row['status'] ?? '' ),
			'error_code'        => (string) ( $row['error_code'] ?? '' ),
			'error_message'     => (string) ( $row['error_message'] ?? '' ),
			'final_filename'    => (string) ( $row['final_filename'] ?? '' ),
			'description'       => (string) ( $row['description'] ?? '' ),
			'keywords'          => is_array( $keywords ) ? array_values( array_filter( $keywords, 'is_string' ) ) : array(),
			'latitude'          => isset( $row['latitude'] ) && is_numeric( $row['latitude'] ) ? (float) $row['latitude'] : null,
			'longitude'         => isset( $row['longitude'] ) && is_numeric( $row['longitude'] ) ? (float) $row['longitude'] : null,
			'edited'            => ! empty( $row['edited'] ),
			'attachment_id'     => isset( $row['attachment_id'] ) && (int) $row['attachment_id'] > 0 ? (int) $row['attachment_id'] : null,
			'added_at'          => JobRepository::from_datetime( $row['added_at'] ?? null ),
		);
	}
}
