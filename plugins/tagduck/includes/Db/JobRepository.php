<?php
/**
 * Job rows: constants, request-snapshot helpers and the table access.
 *
 * @package TagDuck
 */

namespace TagDuck\Db;

defined( 'ABSPATH' ) || exit;

/**
 * The `tagduck_jobs` table. Static helpers define what a request snapshot is;
 * instance methods read and write rows (tests replace them with an in-memory
 * subclass). Time fields are Unix timestamps in the API of this class and
 * UTC `datetime` values in the table.
 */
class JobRepository {

	public const STATUS_CREATING      = 'creating';
	public const STATUS_UPLOADING     = 'uploading';
	public const STATUS_SUBMITTED     = 'submitted';
	public const STATUS_DONE          = 'done';
	public const STATUS_PARTIAL_ERROR = 'partial_error';
	public const STATUS_CANCELED      = 'canceled';
	public const STATUS_EXPIRED       = 'expired';
	public const STATUS_STALLED       = 'stalled';
	public const STATUS_FAILED        = 'failed';

	public const MODE_METADATA_ONLY = 'metadata_only';

	/**
	 * All statuses.
	 *
	 * @return list<string>
	 */
	public static function statuses(): array {
		return array(
			self::STATUS_CREATING,
			self::STATUS_UPLOADING,
			self::STATUS_SUBMITTED,
			self::STATUS_DONE,
			self::STATUS_PARTIAL_ERROR,
			self::STATUS_CANCELED,
			self::STATUS_EXPIRED,
			self::STATUS_STALLED,
			self::STATUS_FAILED,
		);
	}

	/**
	 * Normalises a request snapshot: context trimmed, keywords trimmed,
	 * deduplicated with order kept, language as given.
	 *
	 * @param string   $context  Context.
	 * @param string[] $keywords Must-have keywords.
	 * @param string   $language Output language code.
	 * @return array{context:string,keywords:list<string>,language:string}
	 */
	public static function normalize_snapshot( string $context, array $keywords, string $language ): array {
		$clean = array();
		foreach ( $keywords as $keyword ) {
			$keyword = trim( (string) $keyword );
			if ( '' !== $keyword && ! in_array( $keyword, $clean, true ) ) {
				$clean[] = $keyword;
			}
		}

		return array(
			'context'  => trim( $context ),
			'keywords' => $clean,
			'language' => $language,
		);
	}

	/**
	 * Hash of a normalised snapshot (groups images that can share one job).
	 *
	 * @param array{context:string,keywords:list<string>,language:string} $snapshot Normalised snapshot.
	 * @return string sha256 hex (64 chars).
	 */
	public static function request_hash( array $snapshot ): string {
		return hash(
			'sha256',
			(string) wp_json_encode(
				array(
					'context'  => $snapshot['context'],
					'keywords' => $snapshot['keywords'],
					'language' => $snapshot['language'],
				)
			)
		);
	}

	/**
	 * Body of `POST /jobs` for a snapshot. Stored values must equal this body
	 * exactly so an idempotent retry sends the identical request.
	 *
	 * @param array{context:string,keywords:list<string>,language:string} $snapshot Normalised snapshot.
	 * @param string                                                      $mode     Job mode.
	 * @return array<string,mixed>
	 */
	public static function create_body( array $snapshot, string $mode = self::MODE_METADATA_ONLY ): array {
		$body = array(
			'mode'     => $mode,
			'language' => $snapshot['language'],
		);
		if ( '' !== $snapshot['context'] ) {
			$body['context'] = $snapshot['context'];
		}
		if ( array() !== $snapshot['keywords'] ) {
			$body['mustHaveKeywords'] = $snapshot['keywords'];
		}

		return $body;
	}

	/**
	 * Time columns (given and returned as Unix timestamps).
	 */
	private const TIME_COLUMNS = array( 'created_at', 'submitted_at', 'last_progress_at', 'next_poll_at' );

	/**
	 * Creates a job row in status `creating`.
	 *
	 * @param array{context:string,keywords:list<string>,language:string} $snapshot    Normalised snapshot (language resolved, never empty).
	 * @param int                                                         $image_count Images intended for the job.
	 * @param string                                                      $uuid        Local uuid (Idempotency-Key).
	 * @param int                                                         $now         Current time.
	 * @return int New row id, 0 on failure.
	 */
	public function create( array $snapshot, int $image_count, string $uuid, int $now ): int {
		global $wpdb;

		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table.
			Schema::table(),
			array(
				'uuid'             => $uuid,
				'mode'             => self::MODE_METADATA_ONLY,
				'status'           => self::STATUS_CREATING,
				'request_hash'     => self::request_hash( $snapshot ),
				'context'          => $snapshot['context'],
				'keywords'         => (string) wp_json_encode( $snapshot['keywords'] ),
				'language'         => $snapshot['language'],
				'image_count'      => $image_count,
				'created_at'       => self::to_datetime( $now ),
				'last_progress_at' => self::to_datetime( $now ),
			)
		);

		return false === $ok ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Loads one job.
	 *
	 * @param int $id Local row id.
	 * @return Job|null
	 */
	public function find( int $id ): ?Job {
		global $wpdb;

		$table = Schema::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table, name built from $wpdb->prefix.

		return is_array( $row ) ? self::from_row( $row ) : null;
	}

	/**
	 * Jobs that still need work (creating, uploading, submitted), oldest first.
	 *
	 * @return list<Job>
	 */
	public function active(): array {
		global $wpdb;

		$table = Schema::table();
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table.
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status IN (%s,%s,%s) ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name built from $wpdb->prefix.
				self::STATUS_CREATING,
				self::STATUS_UPLOADING,
				self::STATUS_SUBMITTED
			),
			ARRAY_A
		);

		return self::from_rows( $rows );
	}

	/**
	 * Latest jobs, newest first (queue page).
	 *
	 * @param int $limit Maximum rows.
	 * @return list<Job>
	 */
	public function recent( int $limit ): array {
		global $wpdb;

		$table = Schema::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table, name built from $wpdb->prefix.

		return self::from_rows( $rows );
	}

	/**
	 * Updates columns of a job.
	 *
	 * @param int                 $id     Local row id.
	 * @param array<string,mixed> $fields Column => value; time columns take Unix timestamps or null.
	 * @return void
	 */
	public function update( int $id, array $fields ): void {
		global $wpdb;

		if ( array() === $fields ) {
			return;
		}
		foreach ( self::TIME_COLUMNS as $column ) {
			if ( array_key_exists( $column, $fields ) ) {
				$fields[ $column ] = null === $fields[ $column ] ? null : self::to_datetime( (int) $fields[ $column ] );
			}
		}
		$wpdb->update( Schema::table(), $fields, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table.
	}

	/**
	 * Converts a table row to a Job.
	 *
	 * @param array<string,mixed> $row Row (ARRAY_A).
	 * @return Job
	 */
	public static function from_row( array $row ): Job {
		$keywords = json_decode( (string) ( $row['keywords'] ?? '[]' ), true );
		$clean    = array();
		if ( is_array( $keywords ) ) {
			foreach ( $keywords as $keyword ) {
				if ( is_string( $keyword ) ) {
					$clean[] = $keyword;
				}
			}
		}

		return new Job(
			(int) ( $row['id'] ?? 0 ),
			(string) ( $row['uuid'] ?? '' ),
			(string) ( $row['remote_job_id'] ?? '' ),
			(string) ( $row['mode'] ?? self::MODE_METADATA_ONLY ),
			(string) ( $row['status'] ?? self::STATUS_FAILED ),
			(string) ( $row['request_hash'] ?? '' ),
			(string) ( $row['context'] ?? '' ),
			$clean,
			(string) ( $row['language'] ?? '' ),
			(int) ( $row['image_count'] ?? 0 ),
			(int) self::from_datetime( $row['created_at'] ?? null ),
			self::from_datetime( $row['submitted_at'] ?? null ),
			self::from_datetime( $row['last_progress_at'] ?? null ),
			self::from_datetime( $row['next_poll_at'] ?? null ),
			(int) ( $row['failures'] ?? 0 ),
			(int) ( $row['reuploads'] ?? 0 ),
			(string) ( $row['last_error'] ?? '' )
		);
	}

	/**
	 * Converts query results to jobs.
	 *
	 * @param mixed $rows Result of get_results( ..., ARRAY_A ).
	 * @return list<Job>
	 */
	private static function from_rows( $rows ): array {
		$jobs = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				if ( is_array( $row ) ) {
					$jobs[] = self::from_row( $row );
				}
			}
		}

		return $jobs;
	}

	/**
	 * Unix time to a UTC `datetime` value.
	 *
	 * @param int $timestamp Unix time.
	 * @return string
	 */
	public static function to_datetime( int $timestamp ): string {
		return gmdate( 'Y-m-d H:i:s', $timestamp );
	}

	/**
	 * UTC `datetime` value to Unix time.
	 *
	 * @param mixed $value Column value.
	 * @return int|null
	 */
	public static function from_datetime( $value ): ?int {
		if ( ! is_string( $value ) || '' === $value || str_starts_with( $value, '0000' ) ) {
			return null;
		}
		$time = strtotime( $value . ' UTC' );

		return false === $time ? null : $time;
	}
}
