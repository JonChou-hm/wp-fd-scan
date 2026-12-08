<?php
/**
 * Validation of the cluster tree sent by the clustering job.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories\Analysis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns the raw batch into a clean tree. The batch comes from an external
 * job over the network, so nothing in it is trusted: every node is checked,
 * posts that cannot get a category are dropped, and the structure is
 * simplified with the same rule the job follows (a level that does not
 * split anything does not become a category).
 *
 * Accepted limitation: the depth cut happens on the raw levels, before a
 * single-child level is collapsed, so a collapsed branch can end one level
 * shallower than the job's tree would have allowed. Keeping a fourth raw
 * level around for that case is not worth the complexity.
 */
final class Tree_Normalizer {

	public const MAX_DEPTH = 3;

	/**
	 * Normalizes the top-level clusters of a batch.
	 *
	 * @param mixed    $clusters      The raw "clusters" of the batch.
	 * @param callable $is_valid_post fn( int $post_id ): bool.
	 *
	 * @return array<int, array{id: string, members: int[], core_points: int[], children: array}>
	 */
	public static function normalize( $clusters, callable $is_valid_post ): array {
		if ( ! is_array( $clusters ) ) {
			return array();
		}

		$valid_ids = array();
		$seen_ids  = array();
		$nodes     = self::nodes( $clusters, 1, null, $is_valid_post, $valid_ids, $seen_ids );

		// The root follows the node rule too: a single top-level category
		// holding everything gives way to its children.
		$count = count( $nodes );

		while ( 1 === $count && array() !== $nodes[0]['children'] ) {
			$nodes = $nodes[0]['children'];
			$count = count( $nodes );
		}

		return $nodes;
	}

	/**
	 * Every post id that looks valid in a raw tree, down to MAX_DEPTH: lets
	 * the caller load the posts in one query before normalize() checks them.
	 * Not deeper: normalize() never reads those levels, and the tree comes
	 * from the network, so its depth is not to be trusted.
	 *
	 * @param mixed $clusters The raw "clusters" of the batch.
	 * @param int   $depth    Optional. Depth of these nodes (1 = top level). Default 1.
	 *
	 * @return int[]
	 */
	public static function member_ids( $clusters, int $depth = 1 ): array {
		$ids = array();

		if ( $depth > self::MAX_DEPTH ) {
			return $ids;
		}

		foreach ( is_array( $clusters ) ? $clusters : array() as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}

			foreach ( is_array( $raw['members'] ?? null ) ? $raw['members'] : array() as $member ) {
				$post_id = self::post_id( $member );

				if ( null !== $post_id ) {
					$ids[ $post_id ] = $post_id;
				}
			}

			foreach ( self::member_ids( $raw['children'] ?? null, $depth + 1 ) as $post_id ) {
				$ids[ $post_id ] = $post_id;
			}
		}

		return array_values( $ids );
	}

	/**
	 * A post id from the batch: an integer, or a string of digits.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return int|null Null when it is not a positive id.
	 */
	private static function post_id( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : null;
		}

		if ( is_string( $value ) && ctype_digit( $value ) && (int) $value > 0 ) {
			return (int) $value;
		}

		return null;
	}

	/**
	 * Normalizes a list of sibling nodes.
	 *
	 * Design decision: a post listed in two siblings stays only in the first
	 * one. The job's sibling clusters are meant to be disjoint; a post in
	 * both would get whichever category the applier writes last, while the
	 * preview counted it in both. First wins keeps the preview and the
	 * result the same, and no post gets two categories at one level.
	 *
	 * @param array                 $raw_nodes     Raw sibling nodes.
	 * @param int                   $depth         Depth of these nodes (1 = top level).
	 * @param array<int, true>|null $parent_set    Members of the parent as keys, null at the top.
	 * @param callable              $is_valid_post fn( int $post_id ): bool.
	 * @param array<int, bool>      $valid_ids     Cache post id => bool, shared by the whole call.
	 * @param array<string, true>   $seen_ids      Node ids met so far, shared by the whole call.
	 *
	 * @return array
	 */
	private static function nodes( array $raw_nodes, int $depth, ?array $parent_set, callable $is_valid_post, array &$valid_ids, array &$seen_ids ): array {
		$nodes = array();
		$taken = array();

		foreach ( $raw_nodes as $raw ) {
			$node = self::node( $raw, $depth, $parent_set, $taken, $is_valid_post, $valid_ids, $seen_ids );

			if ( null !== $node ) {
				$nodes[] = $node;
				$taken  += array_fill_keys( $node['members'], true );
			}
		}

		return $nodes;
	}

	/**
	 * Normalizes one node, or returns null when nothing usable is left.
	 *
	 * @param mixed                 $raw           Raw node.
	 * @param int                   $depth         Its depth.
	 * @param array<int, true>|null $parent_set    Members of the parent as keys, null at the top.
	 * @param array<int, true>      $taken         Members of the earlier siblings as keys.
	 * @param callable              $is_valid_post fn( int $post_id ): bool.
	 * @param array<int, bool>      $valid_ids     Cache post id => bool.
	 * @param array<string, true>   $seen_ids      Node ids met so far.
	 *
	 * @return array{id: string, members: int[], core_points: int[], children: array}|null
	 */
	private static function node( $raw, int $depth, ?array $parent_set, array $taken, callable $is_valid_post, array &$valid_ids, array &$seen_ids ): ?array {
		if ( ! is_array( $raw ) || ! is_string( $raw['id'] ?? null ) || '' === $raw['id'] || ! is_array( $raw['members'] ?? null ) ) {
			return null;
		}

		// Ids name the nodes in the LLM request and its answer: a repeated
		// one would give two categories the same name.
		if ( isset( $seen_ids[ $raw['id'] ] ) ) {
			return null;
		}

		$seen_ids[ $raw['id'] ] = true;

		$members    = array();
		$member_set = array();

		foreach ( $raw['members'] as $member ) {
			$post_id = self::post_id( $member );

			if ( null === $post_id || isset( $member_set[ $post_id ] ) || isset( $taken[ $post_id ] ) ) {
				continue;
			}

			if ( null !== $parent_set && ! isset( $parent_set[ $post_id ] ) ) {
				continue;
			}

			if ( ! array_key_exists( $post_id, $valid_ids ) ) {
				$valid_ids[ $post_id ] = (bool) $is_valid_post( $post_id );
			}

			if ( $valid_ids[ $post_id ] ) {
				$members[]              = $post_id;
				$member_set[ $post_id ] = true;
			}
		}

		if ( array() === $members ) {
			return null;
		}

		$core_points = array();

		foreach ( is_array( $raw['core-points'] ?? null ) ? $raw['core-points'] : array() as $point ) {
			$post_id = self::post_id( $point );

			if ( null !== $post_id && isset( $member_set[ $post_id ] ) ) {
				$core_points[ $post_id ] = $post_id;
			}
		}

		$children = array();

		if ( $depth < self::MAX_DEPTH && is_array( $raw['children'] ?? null ) ) {
			$children = self::nodes( $raw['children'], $depth + 1, $member_set, $is_valid_post, $valid_ids, $seen_ids );

			// A single child is the same group as its parent: skip that level.
			$child_count = count( $children );

			while ( 1 === $child_count ) {
				$children    = $children[0]['children'];
				$child_count = count( $children );
			}
		}

		return array(
			'id'          => $raw['id'],
			'members'     => $members,
			'core_points' => array_values( $core_points ),
			'children'    => $children,
		);
	}
}
