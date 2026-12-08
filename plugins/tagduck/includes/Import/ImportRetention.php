<?php
/**
 * How long the plugin keeps its local import records.
 *
 * @package TagDuck
 */

namespace TagDuck\Import;

use TagDuck\Options;
use TagDuck\Queue\Runtime;
use TagDuck\Queue\Worker;

defined( 'ABSPATH' ) || exit;

/**
 * Imports (and their photo rows: file names, descriptions, keywords, locations) are forgotten 30 days after they were
 * created; TagDuck itself keeps a job for seven. The sweep runs at most once a day from the import poller and the
 * Import screen. When a user is deleted, their imports go with them and still-open jobs are canceled at TagDuck.
 */
class ImportRetention {

	/** Days a local import is kept. */
	public const KEEP_DAYS = 30;

	/**
	 * Services.
	 *
	 * @var Runtime
	 */
	private Runtime $rt;

	/**
	 * Tables.
	 *
	 * @var ImportRepository
	 */
	private ImportRepository $repo;

	/**
	 * Constructor.
	 *
	 * @param Runtime|null          $rt   Services.
	 * @param ImportRepository|null $repo Tables.
	 */
	public function __construct( ?Runtime $rt = null, ?ImportRepository $repo = null ) {
		$this->rt   = $rt ?? new Runtime();
		$this->repo = $repo ?? new ImportRepository();
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'delete_user', array( $this, 'on_delete_user' ), 10, 1 );
	}

	/**
	 * Removes old imports unless it was already done in the last day.
	 *
	 * @return int Imports removed.
	 */
	public function purge_if_due(): int {
		if ( false !== get_transient( Options::IMPORT_PURGE ) ) {
			return 0;
		}
		set_transient( Options::IMPORT_PURGE, 1, DAY_IN_SECONDS );

		return $this->repo->purge_older_than( $this->rt->now() - self::KEEP_DAYS * DAY_IN_SECONDS );
	}

	/**
	 * `delete_user`: forgets the person's imports; open jobs are canceled at TagDuck in the background.
	 *
	 * @param mixed $user_id Deleted user.
	 * @return void
	 */
	public function on_delete_user( $user_id ): void {
		$user_id = (int) $user_id;
		if ( $user_id < 1 ) {
			return;
		}
		foreach ( $this->repo->for_user( $user_id, 1000 ) as $import ) {
			if ( in_array( $import['status'], Status::open(), true ) && '' !== $import['remote_job_id'] ) {
				$this->rt->scheduler->schedule_single( $this->rt->now(), Worker::HOOK_CANCEL, array( $import['remote_job_id'], 0 ), true );
			}
			$this->rt->scheduler->unschedule_all( ImportPoller::HOOK, array( (int) $import['id'] ) );
			$this->repo->delete( (int) $import['id'] );
		}
	}
}
