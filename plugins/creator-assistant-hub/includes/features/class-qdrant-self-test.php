<?php
/**
 * Qdrant Self-Test.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Features;

use CreatorAssistantHub\Clients\Qdrant_Client;
use CreatorAssistantHub\Utils\Collection_Names;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs a full lifecycle check of the Qdrant client against a temporary,
 * isolated collection using synthetic vectors.
 *
 * Design decision: the test never touches real content. It works on a dedicated
 * collection (`hub_selftest`, namespaced like every collection) that is created at the start and always removed at the
 * end (even on failure), and it uses random vectors of the configured dimension so
 * no OpenAI call is required — the goal is to verify the Qdrant transport layer in
 * isolation. Intended to be triggered manually from the admin Tools tab while
 * WP_DEBUG is enabled.
 */
class Qdrant_Self_Test {

	/**
	 * Name of the temporary collection used for the test.
	 *
	 * @var string
	 */
	private const LOGICAL_NAME = 'hub_selftest';

	/**
	 * Name of the temporary collection.
	 *
	 * @return string
	 */
	private static function collection(): string {
		return Collection_Names::name( self::LOGICAL_NAME );
	}

	/**
	 * Runs the full self-test and returns the structured result.
	 *
	 * @return array{steps: array<int, array{label: string, ok: bool, detail: string}>, passed: bool}
	 */
	public static function run(): array {
		$steps = array();
		$dim   = (int) apply_filters( 'creator_assistant_hub_embedding_dimension', 1536 );

		// The cluster must be reachable before anything else; abort early otherwise.
		$ready   = Qdrant_Client::ready();
		$steps[] = self::step( 'Cluster reachable (ready)', $ready );
		if ( ! $ready ) {
			return self::result( $steps );
		}

		// Best-effort pre-clean in case a previous run crashed before cleanup.
		Qdrant_Client::delete_collection( self::collection() );

		try {
			$steps[] = self::step(
				'Create test collection',
				Qdrant_Client::create_collection( self::collection() )
			);

			$steps[] = self::step(
				'Collection exists',
				true === Qdrant_Client::collection_exists( self::collection() )
			);

			$steps[] = self::step(
				'Create payload index (post_id)',
				Qdrant_Client::create_payload_index( self::collection(), 'post_id', 'integer' )
			);

			// The values are irrelevant to the test, so a single vector is reused for
			// every point and query instead of rebuilding a 1536-element array each time.
			$vector = self::vector( $dim );

			$points = array(
				Qdrant_Client::create_point( 1, $vector, array( 'post_id' => 101 ) ),
				Qdrant_Client::create_point( 2, $vector, array( 'post_id' => 102 ) ),
				Qdrant_Client::create_point( 3, $vector, array( 'post_id' => 103 ) ),
			);

			// wait=true so the following read/query steps see the points deterministically.
			$steps[] = self::step(
				'Upsert 3 points (wait)',
				Qdrant_Client::upsert_points( self::collection(), $points, true )
			);

			$point   = Qdrant_Client::get_point( self::collection(), 1 );
			$steps[] = self::step(
				'Retrieve point by id',
				is_array( $point ) && 101 === (int) ( $point['payload']['post_id'] ?? 0 )
			);

			$query_results = Qdrant_Client::query_points( self::collection(), $vector, 10, true, array(), 0.0 );
			$steps[]       = self::step(
				'Vector query returns points',
				count( $query_results ) >= 1,
				/* translators: %d: number of points returned. */
				sprintf( _n( '%d point', '%d points', count( $query_results ), 'creator-assistant-hub' ), count( $query_results ) )
			);

			$prefetch_results = Qdrant_Client::query_points_with_prefetch(
				self::collection(),
				$vector,
				array( $vector ),
				10,
				true,
				array(),
				0.0
			);
			$steps[]          = self::step(
				'RRF prefetch query returns points',
				count( $prefetch_results ) >= 1,
				/* translators: %d: number of points returned. */
				sprintf( _n( '%d point', '%d points', count( $prefetch_results ), 'creator-assistant-hub' ), count( $prefetch_results ) )
			);

			$filter  = array(
				'must' => array(
					array(
						'key'   => 'post_id',
						'match' => array( 'value' => 101 ),
					),
				),
			);
			$steps[] = self::step(
				'Delete points by filter',
				Qdrant_Client::delete_points_by_filter( self::collection(), $filter )
			);

			$steps[] = self::step(
				'Delete point by id',
				Qdrant_Client::delete_point( self::collection(), 2 )
			);
		} finally {
			// Always remove the temporary collection so no test data is left behind.
			$deleted = Qdrant_Client::delete_collection( self::collection() );
			$steps[] = self::step( 'Delete test collection (cleanup)', $deleted );
			$steps[] = self::step(
				'Collection removed',
				false === Qdrant_Client::collection_exists( self::collection() )
			);
		}

		return self::result( $steps );
	}

	/**
	 * Generates a synthetic vector of the given dimension.
	 *
	 * Uses random components in the [-1, 1] range. Any non-zero vector is valid for
	 * a Cosine-distance collection; the values themselves are irrelevant to the test.
	 *
	 * @param int $dim Vector dimension.
	 *
	 * @return float[] The synthetic vector.
	 */
	private static function vector( int $dim ): array {
		$vector = array();
		for ( $i = 0; $i < $dim; $i++ ) {
			$vector[] = wp_rand( -1000, 1000 ) / 1000;
		}

		return $vector;
	}

	/**
	 * Builds a single step result entry.
	 *
	 * @param string $label  Human-readable step description.
	 * @param bool   $ok     Whether the step passed.
	 * @param string $detail Optional extra detail shown next to the label.
	 *
	 * @return array{label: string, ok: bool, detail: string}
	 */
	private static function step( string $label, bool $ok, string $detail = '' ): array {
		return array(
			'label'  => $label,
			'ok'     => $ok,
			'detail' => $detail,
		);
	}

	/**
	 * Wraps the collected steps into the final result structure.
	 *
	 * @param array<int, array{label: string, ok: bool, detail: string}> $steps Collected step results.
	 *
	 * @return array{steps: array<int, array{label: string, ok: bool, detail: string}>, passed: bool}
	 */
	private static function result( array $steps ): array {
		$failed = array_filter(
			$steps,
			static function ( array $step ): bool {
				return ! $step['ok'];
			}
		);

		return array(
			'steps'  => $steps,
			'passed' => empty( $failed ),
		);
	}
}
