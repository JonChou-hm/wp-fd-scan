<?php
/**
 * The preview of an application.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories\Categories;

use CreatorAssistantCategories\Config;
use CreatorAssistantCategories\Protected_Branches;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Says what applying a tree would do to the existing categories, with the same
 * rules as Category_Applier (Category_Matcher), without changing anything.
 */
final class Category_Planner {

	/**
	 * What applying a tree would do to the existing categories, without
	 * changing anything: what happens to the category of every node, the
	 * categories it would reuse, those it would delete, those it would empty
	 * but keep because a kept category sits below them (both with how many
	 * articles they hold now) and the protected ones, which it keeps. For
	 * the preview.
	 *
	 * Uses the same lookups and the same rules as apply(), so the preview says
	 * what the application does. Names are plain text: WordPress stores them
	 * with HTML entities ("&amp;"), which the page would show escaped again.
	 *
	 * @param array $tree Named nodes, from the state.
	 *
	 * @return array{nodes: array<string, array{status: string, from: string, adopted: bool}>, reused: int[], deleted: array<int, array{term_id: int, name: string, count: int}>, emptied: array<int, array{term_id: int, name: string, count: int}>, protected: array<int, array{term_id: int, name: string}>, losing_protection: array<int, array{term_id: int, name: string}>} Per node id, status 'kept' (an existing category, same place), 'moved' (an existing category under a new parent; 'from' is the name of its parent now, '' at the top) or 'new', and whether the category is a hand-made one the model adopted as a topic. Also the protected categories and those that lose the flag.
	 */
	public static function plan( array $tree ): array {
		$protected_ids = Protected_Branches::all();

		$inventory = Category_Matcher::inventory();
		$reused    = array();
		$nodes     = array();
		$moves     = array();

		self::plan_nodes( $tree, 0, $inventory['terms'], $reused, $nodes, $moves, $protected_ids );

		// apply() decides what to delete after the moves, on the categories
		// as they are then: an old parent whose only kept child moves away
		// goes. The moves go into copies of the terms, so the preview gives
		// the same answer without writing anything. A category moving under
		// a parent still to be created is put at the top: every ancestor it
		// gets is a category of the tree, which is never deleted, so the
		// answer is the same.
		foreach ( $moves as $term_id => $new_parent ) {
			// Created by another request after the inventory was read.
			if ( ! isset( $inventory['terms'][ $term_id ] ) ) {
				continue;
			}

			$moved         = clone $inventory['terms'][ $term_id ];
			$moved->parent = $new_parent;

			$inventory['terms'][ $term_id ] = $moved;
		}

		$doomed    = Category_Matcher::doomed_terms( $reused, $inventory, $protected_ids );
		$protected = array();

		foreach ( $protected_ids as $term_id ) {
			if ( isset( $inventory['terms'][ $term_id ] ) ) {
				$protected[] = array(
					'term_id' => $term_id,
					'name'    => Category_Matcher::plain_name( $inventory['terms'][ $term_id ] ),
				);
			}
		}

		$losing = array();

		// The flags the application takes off first (Protected_Branches).
		foreach ( Protected_Branches::conflicts() as $term_id ) {
			if ( isset( $inventory['terms'][ $term_id ] ) ) {
				$losing[] = array(
					'term_id' => $term_id,
					'name'    => Category_Matcher::plain_name( $inventory['terms'][ $term_id ] ),
				);
			}
		}

		return array(
			'nodes'             => $nodes,
			'reused'            => $reused,
			'deleted'           => self::listed_terms( $doomed['delete'], $inventory ),
			// Emptied like the deleted ones, but kept for a category below
			// them: the owner should know why they are still there.
			'emptied'           => self::listed_terms( array_diff( $doomed['release'], $doomed['delete'] ), $inventory ),
			'protected'         => array_values( wp_list_sort( $protected, 'name' ) ),
			// Protected until now, and no longer: a category of the plugin is in
			// their branch.
			'losing_protection' => array_values( wp_list_sort( $losing, 'name' ) ),
		);
	}

	/**
	 * What would happen to the category of each of a list of sibling nodes,
	 * with the same lookups as create_terms(), top-down: the category the
	 * model kept (kept_term()), else one with the same name under the same
	 * parent (find_term()), else a new one.
	 *
	 * @param array               $nodes     Named nodes.
	 * @param int|null            $parent_id Parent term ID, 0 at the top, null when the parent would be created.
	 * @param array<int, WP_Term> $terms     Every category by ID (inventory()), for the names in 'from'.
	 * @param int[]               $reused    Term IDs the tree would reuse, updated.
	 * @param array               $plan      Node id => array{status, from, adopted}, updated.
	 * @param array<int, int>     $moves     Moved term ID => new parent term ID (0 when the parent would be created), updated.
	 * @param int[]               $protected_ids Protected term IDs.
	 *
	 * @return void
	 */
	private static function plan_nodes( array $nodes, ?int $parent_id, array $terms, array &$reused, array &$plan, array &$moves, array $protected_ids ): void {
		foreach ( $nodes as $node ) {
			// The preview reads the state of a page load: a malformed node is
			// skipped instead of breaking the page.
			if ( ! is_array( $node ) || ! is_scalar( $node['name'] ?? null ) || ! is_scalar( $node['id'] ?? null ) ) {
				continue;
			}

			$kept    = Category_Matcher::kept_term( $node, $reused, $protected_ids );
			$term_id = null;
			$status  = 'new';
			$from    = '';
			$adopted = null !== $kept && Category_Matcher::is_adoption( $kept->term_id );

			if ( null !== $kept ) {
				$term_id = $kept->term_id;
				// Under a parent that would be created, the kept category
				// moves too.
				$status = $parent_id === $kept->parent ? 'kept' : 'moved';
				$from   = isset( $terms[ $kept->parent ] ) ? Category_Matcher::plain_name( $terms[ $kept->parent ] ) : '';

				if ( 'moved' === $status ) {
					$moves[ $kept->term_id ] = $parent_id ?? 0;
				}
			} elseif ( null !== $parent_id ) {
				// A parent that does not exist yet has no category below it.
				$term_id = Category_Matcher::find_term( (string) $node['name'], $parent_id, $reused, $protected_ids );
				$status  = null === $term_id ? 'new' : 'kept';
				$adopted = null !== $term_id && Category_Matcher::is_adoption( $term_id );
			}

			if ( null !== $term_id ) {
				$reused[] = $term_id;
			}

			$plan[ (string) $node['id'] ] = array(
				'status'  => $status,
				'from'    => 'moved' === $status ? $from : '',
				// A hand-made category the model kept as a topic.
				'adopted' => $adopted,
			);

			if ( is_array( $node['children'] ?? null ) ) {
				self::plan_nodes( $node['children'], $term_id, $terms, $reused, $plan, $moves, $protected_ids );
			}
		}
	}

	/**
	 * Categories of the inventory as preview entries, sorted by name.
	 *
	 * @param int[] $term_ids  Term IDs.
	 * @param array $inventory inventory().
	 *
	 * @return array<int, array{term_id: int, name: string, count: int, other: int}>
	 */
	private static function listed_terms( array $term_ids, array $inventory ): array {
		$listed = array();

		$covered = array_flip( Config::category_post_types() );

		foreach ( $term_ids as $term_id ) {
			$listed[] = array(
				'term_id' => (int) $term_id,
				'name'    => Category_Matcher::plain_name( $inventory['terms'][ $term_id ] ),
				'count'   => (int) ( $inventory['articles'][ $term_id ] ?? 0 ),
				// Content the plugin never assigns (pages, other types): it leaves
				// the category too, which the owner may not expect from a category
				// the model adopted once.
				'other'   => (int) array_sum( array_diff_key( $inventory['objects'][ $term_id ] ?? array(), $covered ) ),
			);
		}

		return array_values( wp_list_sort( $listed, 'name' ) );
	}
}
