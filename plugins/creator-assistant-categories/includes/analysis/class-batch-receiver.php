<?php
/**
 * Receives the cluster tree from Hub.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories\Analysis;

use CreatorAssistantCategories\Config;
use CreatorAssistantCategories\Run_State;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the batch the clustering job posted to Hub and hands the slow work
 * (naming) to cron. Design decision: nothing external happens here, because
 * the job waits for Hub's answer with a 120-second timeout.
 */
final class Batch_Receiver {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'creator_assistant_hub_cluster_batch_received', array( self::class, 'receive' ) );
	}

	/**
	 * Handles a batch: only the summary collection, only while an analysis
	 * waits for it.
	 *
	 * @param mixed $batch The batch from creator_assistant_hub_cluster_batch_received.
	 *
	 * @return void
	 */
	public static function receive( $batch ): void {
		if ( ! is_array( $batch ) || Config::summary_collection() !== ( $batch['collection'] ?? null ) || ! is_array( $batch['clusters'] ?? null ) ) {
			return;
		}

		$received = Run_State::transition(
			array( Run_State::PENDING ),
			array(
				'status'          => Run_State::RECEIVED,
				'received_at'     => time(),
				'raw_tree'        => $batch['clusters'],
				'task_stopped_at' => null,
			)
		);

		if ( ! $received ) {
			return;
		}

		wp_schedule_single_event( time(), Config::NAME_HOOK );

		// The monitor stays on while the naming runs: it re-queues a naming
		// that got lost and ends one that never finishes (naming_timeout).
		Run_Monitor::schedule_next();

		// Start the naming now instead of at the next visit: core's own
		// loopback, non-blocking. If it is skipped (DISABLE_WP_CRON, a recent
		// spawn) the event stays queued and Run_Monitor re-queues it anyway.
		spawn_cron();
	}
}
