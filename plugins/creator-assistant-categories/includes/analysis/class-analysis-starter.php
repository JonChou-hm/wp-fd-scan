<?php
/**
 * Starts an analysis.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories\Analysis;

use CreatorAssistantCategories\Config;
use CreatorAssistantCategories\Run_State;
use CreatorAssistantCategories\Settings;
use CreatorAssistantHub\Clients\Clustering_Client;
use CreatorAssistantHub\Clients\Qdrant_Client;
use CreatorAssistantHub\Features\Settings as Hub_Settings;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Asks Hub's clustering job for a tree of the post summaries.
 */
final class Analysis_Starter {

	/**
	 * Checks the preconditions and triggers the clustering job.
	 *
	 * @return true|WP_Error
	 */
	public static function start() {
		if ( ! Hub_Settings::is_service_active() ) {
			return new WP_Error( 'service_inactive', __( 'Creator Assistant Hub is not connected yet: complete its settings first.', 'creator-assistant-categories' ) );
		}

		$post_types = Config::category_post_types();

		if ( array() === $post_types ) {
			return new WP_Error( 'no_post_types', __( 'No post type with categories is summarized by Creator Assistant Hub.', 'creator-assistant-categories' ) );
		}

		$collection = Config::summary_collection();
		$filter     = array(
			'must' => array(
				array(
					'key'   => 'post_type',
					'match' => array( 'any' => $post_types ),
				),
			),
		);

		// The job never calls back for an empty collection (it has nothing to
		// post), so the run would wait for its 24-hour timeout: check first.
		// Two points at least, since one post cannot be split into categories.
		$sample = Qdrant_Client::scroll_points( $collection, 2, null, $filter, false );

		if ( count( $sample['points'] ) < 2 ) {
			// scroll_points() answers a failed request with no points: ask
			// whether the collection exists to tell "too few summaries" from
			// "Qdrant did not answer", which the user fixes in another way.
			// A missing collection means Hub has summarized nothing yet.
			if ( null === Qdrant_Client::collection_exists( $collection ) ) {
				return new WP_Error( 'summaries_unavailable', __( 'The article summaries could not be read from Qdrant. Check the Creator Assistant Hub settings and try again.', 'creator-assistant-categories' ) );
			}

			return new WP_Error( 'not_enough_summaries', __( 'Not enough articles are summarized yet. Try again after Creator Assistant Hub has processed them.', 'creator-assistant-categories' ) );
		}

		$settings = Settings::get();

		// Tells this analysis apart from the next one: a late writer of this
		// one must not write into a newer analysis with the same status
		// (see Run_State::transition()).
		$run_id = wp_generate_uuid4();

		// Claim the state before the external call, under the lock: a double
		// submit would trigger two jobs, and a start during an apply would
		// overwrite the state under the applier. The batch cannot arrive
		// before the job is triggered, so PENDING first is safe.
		$previous = Run_State::begin(
			array( Run_State::IDLE, Run_State::READY, Run_State::APPLIED, Run_State::FAILED ),
			array(
				'status'     => Run_State::PENDING,
				'run_id'     => $run_id,
				'started_at' => time(),
				'task_arn'   => null,
				'settings'   => $settings,
			)
		);

		if ( null === $previous ) {
			return new WP_Error( 'analysis_running', __( 'An analysis is already running.', 'creator-assistant-categories' ) );
		}

		// Queued right after the claim, not after the trigger: if this request
		// dies in between, the monitor is what notices that the analysis was
		// never triggered (trigger_lost) instead of leaving it pending.
		Run_Monitor::schedule_next();

		$points_url = add_query_arg(
			array( 'match[post_type]' => implode( ',', $post_types ) ),
			rest_url( 'creator-assistant-hub/v1/collections/' . $collection . '/points' )
		);

		$task_arn = null;
		$accepted = Clustering_Client::trigger(
			$points_url,
			$collection,
			array(
				'algorithm'             => 'hierarchical',
				'similarity_thresholds' => $settings['thresholds'],
				'min_cluster_size'      => $settings['min_cluster_size'],
			),
			$task_arn
		);

		if ( ! $accepted ) {
			// Give back what was there (a ready preview must survive a refused
			// trigger). If that fails too, end the run now rather than leave it
			// pending for the monitor to find.
			if ( ! Run_State::restore( array( Run_State::PENDING ), $previous ) ) {
				Run_State::fail( array( Run_State::PENDING ), 'trigger_failed', array(), $run_id );
			}

			return new WP_Error( 'trigger_failed', __( 'The analysis service did not accept the request. Try again later.', 'creator-assistant-categories' ) );
		}

		// triggered_at tells the monitor the job was started (see trigger_lost).
		Run_State::transition(
			array( Run_State::PENDING ),
			array(
				'task_arn'     => $task_arn,
				'triggered_at' => time(),
			),
			$run_id
		);

		return true;
	}
}
