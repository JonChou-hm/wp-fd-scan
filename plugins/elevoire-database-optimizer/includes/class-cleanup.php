<?php
/**
 * Abstract base class for a cleanup module (revisions, auto-drafts,
 * trash, spam comments, expired transients). Each concrete module
 * implements scanning (counting) and batched, reversible-aware cleanup.
 *
 * @package Elevoire_Database_Optimizer
 */

defined( 'ABSPATH' ) || exit;

abstract class EDBO_Cleanup_Module {

	/**
	 * Unique slug, e.g. 'revisions'.
	 *
	 * @return string
	 */
	abstract public function get_slug();

	/**
	 * Human-readable label.
	 *
	 * @return string
	 */
	abstract public function get_label();

	/**
	 * Short description of what this module detects.
	 *
	 * @return string
	 */
	abstract public function get_description();

	/**
	 * Whether this operation is destructive/irreversible.
	 *
	 * @return bool
	 */
	abstract public function is_destructive();

	/**
	 * Count how many records currently qualify for cleanup, plus an
	 * approximate size estimate in bytes.
	 *
	 * @return array {
	 *     @type int $count           Number of qualifying records.
	 *     @type int $estimated_bytes Approximate space involved (0 if unknown).
	 * }
	 */
	abstract public function scan();

	/**
	 * Fetch a batch of record IDs eligible for cleanup.
	 *
	 * @param int $limit  Max records to return.
	 * @param int $offset Offset for pagination (some modules may ignore
	 *                     this and always take from the front, since IDs
	 *                     shrink as records are deleted).
	 * @return array Array of record identifiers.
	 */
	abstract public function get_batch_ids( $limit, $offset = 0 );

	/**
	 * Delete/clean a specific batch of record IDs.
	 *
	 * @param array $ids Record identifiers from get_batch_ids().
	 * @return int Number of records actually processed.
	 */
	abstract public function clean_batch( array $ids );

	/**
	 * Default batch size, filterable per-module.
	 *
	 * @return int
	 */
	public function get_batch_size() {
		$size = apply_filters( 'edbo_batch_size', 200, $this->get_slug() );

		return EDBO_Security::sanitize_int( $size, 200, 10, 2000 );
	}

	/**
	 * Run a single batch step. Used both by the manual AJAX "continue"
	 * loop and by the scheduled cron task.
	 *
	 * @return array {
	 *     @type int  $processed  Records processed this step.
	 *     @type bool $done       Whether the queue is now empty.
	 * }
	 */
	public function run_batch_step() {
		$ids = $this->get_batch_ids( $this->get_batch_size() );

		if ( empty( $ids ) ) {
			return array(
				'processed' => 0,
				'done'      => true,
			);
		}

		$processed = $this->clean_batch( $ids );

		$remaining = $this->scan();

		return array(
			'processed' => $processed,
			'done'      => empty( $remaining['count'] ),
		);
	}
}

require_once __DIR__ . '/cleanup/class-revisions.php';
require_once __DIR__ . '/cleanup/class-auto-drafts.php';
require_once __DIR__ . '/cleanup/class-trash.php';
require_once __DIR__ . '/cleanup/class-spam-comments.php';
require_once __DIR__ . '/cleanup/class-transients.php';

/**
 * Registry / factory for cleanup modules.
 */
class EDBO_Cleanup_Registry {

	/**
	 * @var EDBO_Cleanup_Module[]
	 */
	private static $modules = null;

	/**
	 * Get all registered modules, keyed by slug.
	 *
	 * @return EDBO_Cleanup_Module[]
	 */
	public static function all() {
		if ( null === self::$modules ) {
			self::$modules = array(
				'revisions'     => new EDBO_Cleanup_Revisions(),
				'auto-drafts'   => new EDBO_Cleanup_Auto_Drafts(),
				'trash'         => new EDBO_Cleanup_Trash(),
				'spam-comments' => new EDBO_Cleanup_Spam_Comments(),
				'transients'    => new EDBO_Cleanup_Transients(),
			);

			self::$modules = apply_filters( 'edbo_cleanup_modules', self::$modules );
		}

		return self::$modules;
	}

	/**
	 * Get a single module by slug.
	 *
	 * @param string $slug Module slug (must already be validated).
	 * @return EDBO_Cleanup_Module|null
	 */
	public static function get( $slug ) {
		$modules = self::all();

		return isset( $modules[ $slug ] ) ? $modules[ $slug ] : null;
	}
}
