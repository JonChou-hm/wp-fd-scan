<?php
/**
 * One-off migration from the short names Hub used before it adopted the plugin's
 * full prefix.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub;

use CreatorAssistantHub\Clients\Qdrant_Client;
use CreatorAssistantHub\Features\Post_Vectorizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Moves a site that ran an older Hub to the current names.
 *
 * What changed, and why nothing needs copying:
 * - The payload-index hashes and the cached Google access token were caches
 *   stored under `cah_*`: they are deleted and rebuilt on demand.
 * - The two Qdrant collections were called `post_chunk` and `post_summary` and
 *   now carry the prefix. Qdrant cannot rename a collection, and the vectors
 *   are derived from the posts, so the old ones are deleted and the status
 *   that marks each post as vectorized is cleared: the hourly cron indexes
 *   everything again into the new collections.
 *
 * Runs from admin_init, once; the Qdrant part waits for the cluster to answer.
 */
final class Migration {

	/**
	 * Set when the migration has completed; its value is the step reached.
	 */
	public const DONE_OPTION = 'creator_assistant_hub_prefix_migrated';

	/**
	 * Step of the latest migration. 1 moved to the plugin's prefix, 2 to names
	 * that carry the install's identifier (see Collection_Names).
	 */
	private const CURRENT_STEP = 2;

	/**
	 * Collections Hub used before the identifier: the original, unprefixed
	 * names, and the prefixed ones of the intermediate version.
	 */
	private const LEGACY_COLLECTIONS = array(
		'post_chunk',
		'post_summary',
		'creator_assistant_hub_post_chunk',
		'creator_assistant_hub_post_summary',
	);

	/**
	 * Marks an unreachable cluster, so it is not tried again on every admin page.
	 */
	private const RETRY_TRANSIENT = 'creator_assistant_hub_prefix_migration_retry';

	/**
	 * Seconds to wait before asking an unreachable cluster again.
	 */
	private const RETRY_DELAY = 900;

	/**
	 * Hooks the migration to the admin.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_init', array( self::class, 'maybe_run' ) );
	}

	/**
	 * Runs the migration if it has not completed yet.
	 *
	 * @return void
	 */
	public static function maybe_run(): void {
		if ( (int) get_option( self::DONE_OPTION ) >= self::CURRENT_STEP ) {
			return;
		}

		self::delete_legacy_caches();

		if ( ! self::migrate_collections() ) {
			return;
		}

		update_option( self::DONE_OPTION, (string) self::CURRENT_STEP, false );
	}

	/**
	 * Deletes the caches stored under the old names: the short prefix, and the
	 * payload-index hashes of the intermediate collection names.
	 *
	 * @return void
	 */
	private static function delete_legacy_caches(): void {
		delete_option( 'cah_payload_idx_post_chunk' );
		delete_option( 'cah_payload_idx_post_summary' );
		delete_option( 'creator_assistant_hub_payload_idx_creator_assistant_hub_post_chunk' );
		delete_option( 'creator_assistant_hub_payload_idx_creator_assistant_hub_post_summary' );
		delete_transient( 'cah_google_access_token' );
	}

	/**
	 * Deletes the old collections and queues the reindex.
	 *
	 * A collection whose existence is unknown (the request failed), or whose
	 * delete failed, stops the step, to be retried later: marking the migration
	 * done would leave that collection on the cluster for good.
	 *
	 * @return bool True when there is nothing left to do; false when Qdrant did
	 *              not answer about every collection or a delete failed, and the
	 *              step must be retried.
	 */
	private static function migrate_collections(): bool {
		if ( get_transient( self::RETRY_TRANSIENT ) ) {
			return false;
		}

		// No Qdrant credentials, so no collection can have been created.
		if ( ! Qdrant_Client::is_configured() ) {
			return true;
		}

		$had_data = false;
		$complete = true;

		foreach ( self::LEGACY_COLLECTIONS as $collection ) {
			$exists = Qdrant_Client::collection_exists( $collection );

			if ( null === $exists ) {
				$complete = false;
				break;
			}

			if ( ! $exists ) {
				continue;
			}

			// A failed delete leaves the collection in place: the retry finds it
			// again, so only a collection actually deleted needs the reindex now.
			if ( ! Qdrant_Client::delete_collection( $collection ) ) {
				$complete = false;
				break;
			}

			$had_data = true;
		}

		// A fresh install has nothing to index again. Cleared even when the step
		// stops halfway: the retry no longer finds what was already deleted.
		if ( $had_data ) {
			Post_Vectorizer::clear_all_post_meta();
		}

		if ( ! $complete ) {
			// Leave a trace: a Qdrant that keeps failing would otherwise make
			// the step retry every RETRY_DELAY seconds without a word.
			Plugin::log( 'Migration: the old Qdrant collections could not all be checked or deleted, retrying later.' );
			set_transient( self::RETRY_TRANSIENT, 1, self::RETRY_DELAY );

			return false;
		}

		return true;
	}
}
