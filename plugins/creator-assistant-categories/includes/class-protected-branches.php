<?php
/**
 * The branches of the category tree the owner protected.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out which categories are protected from the plugin.
 *
 * Design decisions (agreed with the user): the flag (Config::PROTECTED_META)
 * is stored only on the category the owner chose, and the protection covers
 * the whole branch, that is its ancestors and all its descendants, computed
 * every time: a subcategory added later is protected at once, and removing the
 * flag frees the branch. A branch can hold no category created by the plugin
 * (a "managed" one): the flag of a category that does is not effective, and
 * it is removed at the next save of a category or application
 * (release_conflicts()), so the preview and the application agree even before
 * the flag is gone.
 */
final class Protected_Branches {

	/**
	 * The categories that carry the flag, effective or not.
	 *
	 * @return int[] Term IDs.
	 */
	public static function flagged(): array {
		return self::ids_with_meta( Config::PROTECTED_META );
	}

	/**
	 * The flagged categories whose branch holds a category of the plugin.
	 *
	 * @return int[] Term IDs.
	 */
	public static function conflicts(): array {
		return self::conflicts_in( self::read() );
	}

	/**
	 * The flags that protect: the flagged categories without a conflict.
	 *
	 * @return int[] Term IDs.
	 */
	public static function flags(): array {
		return self::flags_in( self::read() );
	}

	/**
	 * Every protected category: the effective flags with their ancestors and
	 * descendants.
	 *
	 * @return int[] Term IDs.
	 */
	public static function all(): array {
		$tree = self::read();
		$all  = array();

		foreach ( self::flags_in( $tree ) as $term_id ) {
			$all = array_merge( $all, self::branch( $term_id, $tree['parents'], $tree['children'] ) );
		}

		return array_values( array_unique( $all ) );
	}

	/**
	 * Whether a category is protected, by its own flag or by a branch.
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return bool
	 */
	public static function is_protected( int $term_id ): bool {
		return in_array( $term_id, self::all(), true );
	}

	/**
	 * The flags that protect a category: its own, or those of the categories
	 * above and below it.
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return int[] Term IDs; empty when the category is not protected.
	 */
	public static function owners( int $term_id ): array {
		$tree   = self::read();
		$owners = array();

		foreach ( self::flags_in( $tree ) as $flag ) {
			if ( in_array( $term_id, self::branch( $flag, $tree['parents'], $tree['children'] ), true ) ) {
				$owners[] = $flag;
			}
		}

		return $owners;
	}

	/**
	 * Whether the owner may protect a category: it is not one the plugin
	 * created and no category of the plugin is above or below it.
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return bool
	 */
	public static function can_protect( int $term_id ): bool {
		$tree = self::read();

		return array() === array_intersect( self::branch( $term_id, $tree['parents'], $tree['children'] ), $tree['managed'] );
	}

	/**
	 * The categories created by the plugin and everything below them: a
	 * category made by hand that sits here is at the mercy of the next
	 * application, and cannot be protected.
	 *
	 * @return int[] Term IDs.
	 */
	public static function under_plugin(): array {
		$tree  = self::read();
		$below = array_fill_keys( $tree['managed'], true );
		$queue = $tree['managed'];

		while ( array() !== $queue ) {
			$current = array_shift( $queue );

			foreach ( $tree['children'][ $current ] ?? array() as $child ) {
				if ( ! isset( $below[ $child ] ) ) {
					$below[ $child ] = true;
					$queue[]         = $child;
				}
			}
		}

		return array_keys( $below );
	}

	/**
	 * Takes the flag off the categories that cannot keep it.
	 *
	 * @return array<int, array{term_id: int, name: string}> The categories that lost it.
	 */
	public static function release_conflicts(): array {
		$released = array();

		foreach ( self::conflicts() as $term_id ) {
			$term = get_term( $term_id, 'category' );

			delete_term_meta( $term_id, Config::PROTECTED_META );

			$released[] = array(
				'term_id' => $term_id,
				'name'    => $term instanceof \WP_Term ? html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : '',
			);
		}

		return $released;
	}

	/**
	 * What every answer is computed from, read once per call: the flagged and
	 * the managed categories and the hierarchy.
	 *
	 * @return array{flagged: int[], managed: int[], parents: array<int, int>, children: array<int, int[]>}
	 */
	private static function read(): array {
		$parents = self::parents();

		return array(
			'flagged'  => self::flagged(),
			'managed'  => self::ids_with_meta( Config::MANAGED_META ),
			'parents'  => $parents,
			'children' => self::children( $parents ),
		);
	}

	/**
	 * The flagged categories with a category of the plugin in their branch.
	 *
	 * @param array{flagged: int[], managed: int[], parents: array<int, int>, children: array<int, int[]>} $tree read().
	 *
	 * @return int[] Term IDs.
	 */
	private static function conflicts_in( array $tree ): array {
		if ( array() === $tree['managed'] ) {
			return array();
		}

		$conflicts = array();

		foreach ( $tree['flagged'] as $term_id ) {
			if ( array() !== array_intersect( self::branch( $term_id, $tree['parents'], $tree['children'] ), $tree['managed'] ) ) {
				$conflicts[] = $term_id;
			}
		}

		return $conflicts;
	}

	/**
	 * The flagged categories without a conflict.
	 *
	 * @param array{flagged: int[], managed: int[], parents: array<int, int>, children: array<int, int[]>} $tree read().
	 *
	 * @return int[] Term IDs.
	 */
	private static function flags_in( array $tree ): array {
		return array_values( array_diff( $tree['flagged'], self::conflicts_in( $tree ) ) );
	}

	/**
	 * The categories that carry a meta key.
	 *
	 * @param string $meta_key Term meta key.
	 *
	 * @return int[] Term IDs.
	 */
	private static function ids_with_meta( string $meta_key ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'fields'     => 'ids',
				'meta_key'   => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a handful of terms, cached by WordPress.
			)
		);

		return is_array( $terms ) ? array_map( 'intval', $terms ) : array();
	}

	/**
	 * Every category with its parent, from one query.
	 *
	 * @return array<int, int> Term ID => parent term ID.
	 */
	private static function parents(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'fields'     => 'id=>parent',
			)
		);

		return is_array( $terms ) ? array_map( 'intval', $terms ) : array();
	}

	/**
	 * The children of every category.
	 *
	 * @param array<int, int> $parents parents().
	 *
	 * @return array<int, int[]> Parent term ID => child term IDs.
	 */
	private static function children( array $parents ): array {
		$children = array();

		foreach ( $parents as $term_id => $parent ) {
			$children[ $parent ][] = (int) $term_id;
		}

		return $children;
	}

	/**
	 * A category with its ancestors and descendants. A loop in the hierarchy
	 * (written by another plugin) must not hang the request.
	 *
	 * @param int               $term_id  Term ID.
	 * @param array<int, int>   $parents  parents().
	 * @param array<int, int[]> $children children().
	 *
	 * @return int[] Term IDs.
	 */
	private static function branch( int $term_id, array $parents, array $children ): array {
		$branch = array( $term_id => true );
		$parent = $parents[ $term_id ] ?? 0;

		while ( 0 !== $parent && ! isset( $branch[ $parent ] ) ) {
			$branch[ $parent ] = true;
			$parent            = $parents[ $parent ] ?? 0;
		}

		$queue = array( $term_id );

		while ( array() !== $queue ) {
			$current = array_shift( $queue );

			foreach ( $children[ $current ] ?? array() as $child ) {
				if ( ! isset( $branch[ $child ] ) ) {
					$branch[ $child ] = true;
					$queue[]          = $child;
				}
			}
		}

		return array_keys( $branch );
	}
}
