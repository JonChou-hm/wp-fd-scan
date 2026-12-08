<?php
/**
 * "Select all matching": the next batch of images to describe.
 *
 * @package TagDuck
 */

namespace TagDuck\Library;

defined( 'ABSPATH' ) || exit;

/**
 * The browser sends the filter and the exclusions, never thousands of IDs. The server resolves one
 * batch at a time with a cursor on the attachment ID (IDs only ever go down, so a status that changes
 * while the loop runs cannot skip or repeat an image).
 */
class Batch {

	/**
	 * Query.
	 *
	 * @var LibraryQuery
	 */
	private LibraryQuery $query;

	/**
	 * Constructor.
	 *
	 * @param LibraryQuery|null $query Library query.
	 */
	public function __construct( ?LibraryQuery $query = null ) {
		$this->query = $query ?? new LibraryQuery();
	}

	/**
	 * The next batch.
	 *
	 * @param array<string,string> $filter  Normalised filter.
	 * @param int[]                $exclude IDs the user unticked.
	 * @param int                  $cursor  Last ID of the previous batch (0 = start).
	 * @return array{ids:list<int>,next_cursor:int,done:bool}
	 */
	public function next( array $filter, array $exclude, int $cursor ): array {
		$scope = LibraryQuery::scope_for_current_user( true, $exclude, $cursor );
		$found = $this->query->page( $filter, $scope, 1, Filter::BATCH, false );
		$ids   = $found['ids'];

		return array(
			'ids'         => $ids,
			'next_cursor' => array() === $ids ? $cursor : min( $ids ),
			'done'        => count( $ids ) < Filter::BATCH,
		);
	}
}
