<?php
/**
 * One row of the jobs table.
 *
 * @package TagDuck
 */

namespace TagDuck\Db;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable view of a `tagduck_jobs` row; times are Unix timestamps (UTC).
 */
final class Job {

	/**
	 * Constructor.
	 *
	 * @param int      $id               Local row id.
	 * @param string   $uuid             Local uuid (Idempotency-Key of `POST /jobs`).
	 * @param string   $remote_job_id    TagDuck job id ('' until created).
	 * @param string   $mode             Job mode.
	 * @param string   $status           One of JobRepository::STATUS_*.
	 * @param string   $request_hash     Hash of the request snapshot.
	 * @param string   $context          Context sent.
	 * @param string[] $keywords         Must-have keywords sent.
	 * @param string   $language         Language sent.
	 * @param int      $image_count      Images intended for this job.
	 * @param int      $created_at       Creation time.
	 * @param int|null $submitted_at     Submit time.
	 * @param int|null $last_progress_at Last time something moved forward.
	 * @param int|null $next_poll_at     Next time the job needs attention (poll or retry).
	 * @param int      $failures         Consecutive transient failures (backoff step).
	 * @param int      $reuploads        Re-upload rounds after `upload_incomplete`.
	 * @param string   $last_error       Last error message.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $uuid,
		public readonly string $remote_job_id,
		public readonly string $mode,
		public readonly string $status,
		public readonly string $request_hash,
		public readonly string $context,
		public readonly array $keywords,
		public readonly string $language,
		public readonly int $image_count,
		public readonly int $created_at,
		public readonly ?int $submitted_at,
		public readonly ?int $last_progress_at,
		public readonly ?int $next_poll_at,
		public readonly int $failures,
		public readonly int $reuploads,
		public readonly string $last_error
	) {}

	/**
	 * The request snapshot this job was created from.
	 *
	 * @return array{context:string,keywords:list<string>,language:string}
	 */
	public function snapshot(): array {
		return array(
			'context'  => $this->context,
			'keywords' => $this->keywords,
			'language' => $this->language,
		);
	}

	/**
	 * Whether the job is still being worked on.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return in_array( $this->status, array( JobRepository::STATUS_CREATING, JobRepository::STATUS_UPLOADING, JobRepository::STATUS_SUBMITTED ), true );
	}

	/**
	 * Whether images were not all handed to TagDuck yet.
	 *
	 * @return bool
	 */
	public function is_unsent(): bool {
		return in_array( $this->status, array( JobRepository::STATUS_CREATING, JobRepository::STATUS_UPLOADING ), true );
	}

	/**
	 * Latest sign of progress (falls back to the creation time).
	 *
	 * @return int
	 */
	public function progress_at(): int {
		return max( $this->created_at, (int) $this->last_progress_at );
	}
}
