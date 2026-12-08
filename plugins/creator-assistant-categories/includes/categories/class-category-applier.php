<?php
/**
 * Applies the named tree to the site's categories.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories\Categories;

use CreatorAssistantCategories\Config;
use CreatorAssistantCategories\Protected_Branches;
use CreatorAssistantCategories\Run_State;
use CreatorAssistantHub\Plugin;
use CreatorAssistantHub\Utils\Db_Lock;
use Throwable;
use WP_Error;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates (or reuses) one category per node and puts every post in the
 * category of the deepest node that holds it, as its topic and primary
 * category.
 *
 * Design decisions (agreed with the user): only the deepest category is
 * assigned, since a category archive already lists its children's posts and
 * assigning the whole branch would inflate counts and the category lists of
 * themes. After an application the category structure belongs to the plugin,
 * except for the protected branches (Protected_Branches): service categories
 * for the theme or other plugins, which the plugin never creates, moves,
 * deletes, uses to classify or fills. So the assignment gives each post one
 * topic category, keeps the protected ones it already had and takes out every
 * other, and every other category outside the new tree is emptied and
 * deleted (Category_Matcher::doomed_terms()). A category the naming model kept for a node
 * (existing_id) is reused and, if needed, moved (reuse_kept_term()): one of
 * the plugin's, or a hand-made one that was not protected, which the model
 * may adopt as a topic and which then keeps its ID, address, SEO data and
 * menu items. Otherwise a category with the same name under the same parent
 * is reused, so a new analysis that finds the same topics keeps the same
 * categories.
 */
final class Category_Applier {

	/**
	 * Applies the ready preview.
	 *
	 * Design decision: the preview is claimed first (ready → applying), so a
	 * new analysis started meanwhile cannot replace the state under the
	 * application, and a second click on "apply" finds nothing to claim.
	 * Whatever goes wrong afterwards puts the preview back to ready, so the
	 * user can retry instead of finding the analysis stuck.
	 *
	 * @return array{created: int, reused: int, moved: int, adopted: int, deleted: int, assigned: int, skipped: int, released: int}|WP_Error
	 */
	public static function apply() {
		// applying_at lets Run_Monitor recognize an application that died
		// halfway and give the preview back.
		$claimed = Run_State::transition(
			array( Run_State::READY ),
			array(
				'status'      => Run_State::APPLYING,
				'applying_at' => time(),
			)
		);

		if ( ! $claimed ) {
			// A second click while the first one works is not "no preview".
			if ( Run_State::APPLYING === Run_State::get()['status'] ) {
				return new WP_Error( 'apply_busy', __( 'The categories are already being applied.', 'creator-assistant-categories' ) );
			}

			return new WP_Error( 'no_preview', __( 'There is no preview to apply. Run an analysis first.', 'creator-assistant-categories' ) );
		}

		try {
			$result = Db_Lock::request( Config::LOCK . '_apply', array( self::class, 'apply_claimed_tree' ) );
		} catch ( Throwable $e ) {
			Plugin::log( '[creator-assistant-categories] Category_Applier::apply: ' . $e->getMessage() );

			$result = new WP_Error( 'apply_failed', __( 'The categories could not be applied. Try again.', 'creator-assistant-categories' ) );
		}

		if ( is_wp_error( $result ) ) {
			Run_State::transition(
				array( Run_State::APPLYING ),
				array(
					'status'      => Run_State::READY,
					'applying_at' => null,
				)
			);
		}

		return $result;
	}

	/**
	 * The work under the lock, on a state already claimed as applying.
	 *
	 * @return array{created: int, reused: int, moved: int, adopted: int, deleted: int, assigned: int, skipped: int, released: int}|WP_Error
	 */
	public static function apply_claimed_tree() {
		$state = Run_State::get();

		if ( Run_State::APPLYING !== $state['status'] || ! is_array( $state['tree'] ?? null ) ) {
			return new WP_Error( 'no_preview', __( 'There is no preview to apply. Run an analysis first.', 'creator-assistant-categories' ) );
		}

		// One wp_set_post_categories() per post: on a large blog this outlives
		// the default 30 seconds. Raised here only, for this request.
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long by design, see above.
		}

		return self::apply_tree( $state );
	}

	/**
	 * Applies the tree of an application already claimed.
	 *
	 * @param array<string, mixed> $state The applying state, with its tree.
	 *
	 * @return array{created: int, reused: int, moved: int, adopted: int, deleted: int, assigned: int, skipped: int, released: int}|WP_Error
	 */
	private static function apply_tree( array $state ) {
		$stats = array(
			'created'  => 0,
			'reused'   => 0,
			// Reused categories that changed parent: a part of 'reused'.
			'moved'    => 0,
			// Hand-made categories the model kept as topics: a part of 'reused'.
			'adopted'  => 0,
			'deleted'  => 0,
			'assigned' => 0,
			'skipped'  => 0,
			'released' => 0,
		);

		// A protected category that ended up in a branch with one of the plugin's
		// loses the protection first (the preview listed it), so what is deleted
		// below is decided on the categories as they are now.
		Protected_Branches::release_conflicts();
		$protected_ids = Protected_Branches::all();

		$used_terms   = array();
		$post_to_term = array();

		self::create_terms( $state['tree'], 0, $stats, $used_terms, $post_to_term, $protected_ids );

		// The same rules as Category_Planner::plan(), on the terms the tree really used: the
		// preview and the result cannot diverge, except for a category another
		// request created between the lookup and the insert (term_for()).
		$doomed = Category_Matcher::doomed_terms( $used_terms, Category_Matcher::inventory(), $protected_ids );

		$stats['assigned'] = self::assign_posts( $post_to_term, $protected_ids );
		$stats['released'] = self::release_left_out_posts( $doomed['release'] );
		$stats['deleted']  = self::delete_doomed_terms( $doomed['delete'] );

		self::unmark_left_out_terms( $used_terms );

		$applied = Run_State::transition(
			array( Run_State::APPLYING ),
			array(
				'status'      => Run_State::APPLIED,
				'applied_at'  => time(),
				'applying_at' => null,
				'stats'       => $stats,
			)
		);

		// The categories are in place, but a state left in applying would block
		// the plugin until the monitor recovers it: report a failure, so the
		// caller puts the preview back to ready (if it still is applying) and
		// the user can apply again, which is idempotent.
		if ( ! $applied ) {
			Plugin::log( '[creator-assistant-categories] the applied state could not be saved.' );

			return new WP_Error( 'apply_failed', __( 'The categories could not be applied. Try again.', 'creator-assistant-categories' ) );
		}

		return $stats;
	}

	/**
	 * Takes the managed mark off every category the new tree does not use and
	 * that is still there: a protected category an older tree reused, an old
	 * category emptied but kept for a category below it, one that could not
	 * be emptied.
	 *
	 * Design decision: "managed" means "a topic of the tree applied last".
	 * Left on, the mark would offer such a category to the naming model as a
	 * current topic (Current_Tree) and make New_Post_Assigner take a post
	 * that sits only there as already placed.
	 *
	 * @param int[] $used_terms Term IDs of the new tree.
	 *
	 * @return void
	 */
	private static function unmark_left_out_terms( array $used_terms ): void {
		$marked = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'fields'     => 'ids',
				'meta_key'   => Config::MANAGED_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the categories of one tree, once per application.
			)
		);

		foreach ( array_diff( is_array( $marked ) ? array_map( 'intval', $marked ) : array(), array_map( 'intval', $used_terms ) ) as $term_id ) {
			delete_term_meta( $term_id, Config::MANAGED_META );
		}
	}

	/**
	 * Puts every post that can still get a category in its category only.
	 *
	 * @param array<int, int> $post_to_term Post ID => term ID.
	 * @param int[]           $protected_ids    Protected term IDs.
	 *
	 * @return int How many posts were assigned.
	 */
	private static function assign_posts( array $post_to_term, array $protected_ids ): int {
		$is_categorizable = Config::categorizable_post_checker();
		$assigned         = 0;

		// One query for every post instead of one per post; the term cache too,
		// when there are protected categories to look for on each post:
		// get_the_terms() below reads that cache.
		_prime_post_caches( array_keys( $post_to_term ), array() !== $protected_ids, false );

		// Every assignment would recount the old and new categories of the
		// post; deferred, each category is recounted once at the end. In a
		// finally, so a failure halfway does not leave counting off for the
		// rest of the request.
		wp_defer_term_counting( true );

		try {
			foreach ( $post_to_term as $post_id => $term_id ) {
				if ( ! $is_categorizable( (int) $post_id ) ) {
					continue;
				}

				// The topic replaces every other category except the protected
				// ones (Category_Protection), which the owner set on purpose.
				$kept = array() === $protected_ids ? array() : array_intersect( self::post_category_ids( (int) $post_id ), $protected_ids );

				if ( ! is_wp_error( wp_set_post_categories( (int) $post_id, array_values( array_unique( array_merge( array( $term_id ), $kept ) ) ) ) ) ) {
					// The topic is the primary category until the owner changes it by
					// hand (Primary_Category).
					Primary_Category::set( (int) $post_id, $term_id );
					++$assigned;
				}
			}
		} finally {
			wp_defer_term_counting( false );
		}

		return $assigned;
	}

	/**
	 * The categories of a post, from the object term cache when it is primed
	 * (wp_get_post_categories() does not read it).
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return int[] Term IDs.
	 */
	private static function post_category_ids( int $post_id ): array {
		$terms = get_the_terms( $post_id, 'category' );

		return is_array( $terms ) ? array_map( 'intval', wp_list_pluck( $terms, 'term_id' ) ) : array();
	}

	/**
	 * Creates or reuses the categories of a list of sibling nodes, depth
	 * first, and maps each member to the deepest node that holds it (a
	 * child's mapping overwrites its parent's, because children come after).
	 *
	 * @param array           $nodes        Named nodes.
	 * @param int             $parent_id    Parent term ID, 0 at the top.
	 * @param array           $stats        Counters, updated.
	 * @param int[]           $used_terms   Term IDs of this tree, updated.
	 * @param array<int, int> $post_to_term Post ID => term ID, updated.
	 * @param int[]           $protected_ids    Protected term IDs.
	 *
	 * @return void
	 */
	private static function create_terms( array $nodes, int $parent_id, array &$stats, array &$used_terms, array &$post_to_term, array $protected_ids ): void {
		$default = (int) get_option( 'default_category' );

		foreach ( $nodes as $node ) {
			$term_id = self::reuse_kept_term( $node, $parent_id, $stats, $used_terms, $protected_ids ) ?? self::term_for( (string) $node['name'], $parent_id, $stats, $used_terms, $protected_ids );

			// The whole subtree goes: its posts stay in the parent category.
			// At the top level they get no topic: they keep only the categories
			// that stay, since every doomed one is emptied
			// (release_left_out_posts()), so most end up in the default
			// category. Counted, so the page does not report a complete
			// application.
			if ( null === $term_id ) {
				$skipped           = count( $node['members'] );
				$stats['skipped'] += $skipped;

				Plugin::log( '[creator-assistant-categories] ' . $skipped . ' posts not placed in "' . $node['name'] . '" and its subcategories.' );
				continue;
			}

			$used_terms[] = $term_id;

			// A node named like the default category reuses it, but it is never
			// marked as managed: WordPress puts every new post in it, so
			// New_Post_Assigner would take any new post as already placed.
			if ( $default !== $term_id ) {
				update_term_meta( $term_id, Config::MANAGED_META, '1' );
			}

			foreach ( $node['members'] as $post_id ) {
				$post_to_term[ (int) $post_id ] = $term_id;
			}

			self::create_terms( $node['children'], $term_id, $stats, $used_terms, $post_to_term, $protected_ids );
		}
	}

	/**
	 * The category the naming model chose to keep for a node (existing_id),
	 * placed under the node's parent.
	 *
	 * Design decision (agreed with the user): a kept category is reused by its
	 * ID and moved, not created again under the new parent, so it keeps its
	 * ID, description, SEO data and menu items; only its address changes,
	 * because the address contains the parent.
	 *
	 * The nodes are visited top-down, which rules out a loop in the hierarchy:
	 * when a node is visited, its parent and every ancestor above it are
	 * already in their final place, each one a category of an ancestor node.
	 * A category is used by one node only (the check on $used_terms), so the
	 * category being moved cannot be one of those ancestors, and putting it
	 * under the parent cannot make it its own ancestor. This holds also when
	 * the tree swaps a parent and a child (old A > B, new B > A): B moves to
	 * the top first, then A moves under B.
	 *
	 * A category that cannot be kept (kept_term()) or moved is not reused: the
	 * node gets a category under its parent, by name or created.
	 *
	 * @param mixed $node       Named node.
	 * @param int   $parent_id  Parent term ID, 0 at the top.
	 * @param array $stats      Counters, updated.
	 * @param int[] $used_terms Term IDs already used by this tree.
	 * @param int[] $protected_ids Protected term IDs.
	 *
	 * @return int|null Term ID, or null when the node keeps no category that
	 *                  can still be used: the caller then looks it up by name
	 *                  or creates it.
	 */
	private static function reuse_kept_term( $node, int $parent_id, array &$stats, array $used_terms, array $protected_ids ): ?int {
		$term = Category_Matcher::kept_term( $node, $used_terms, $protected_ids );

		if ( null === $term ) {
			return null;
		}

		$adopted = Category_Matcher::is_adoption( $term->term_id );

		if ( $parent_id !== $term->parent ) {
			$moved = wp_update_term( $term->term_id, 'category', array( 'parent' => $parent_id ) );

			// Left where it is, the category would carry its new children to
			// the wrong place: the node gets a category under the right parent
			// instead, and the old one goes like any category left out.
			if ( is_wp_error( $moved ) ) {
				Plugin::log( '[creator-assistant-categories] could not move category ' . $term->term_id . ': ' . $moved->get_error_message() );
				return null;
			}

			++$stats['moved'];
		}

		++$stats['reused'];

		if ( $adopted ) {
			++$stats['adopted'];
		}

		return $term->term_id;
	}


	/**
	 * The category with this name under this parent, created if missing.
	 *
	 * @param string $name       Category name.
	 * @param int    $parent_id  Parent term ID.
	 * @param array  $stats      Counters, updated.
	 * @param int[]  $used_terms Term IDs already used by this tree, never reused again.
	 * @param int[]  $protected_ids Protected term IDs.
	 *
	 * @return int|null Term ID, or null when WordPress refused to create it.
	 */
	private static function term_for( string $name, int $parent_id, array &$stats, array $used_terms, array $protected_ids ): ?int {
		$existing = Category_Matcher::find_term( $name, $parent_id, $used_terms, $protected_ids );

		if ( null !== $existing ) {
			++$stats['reused'];

			// A hand-made category found by name becomes a topic like one the
			// model kept (create_terms() marks it).
			if ( Category_Matcher::is_adoption( $existing ) ) {
				++$stats['adopted'];
			}

			return $existing;
		}

		$created = wp_insert_term( $name, 'category', array( 'parent' => $parent_id ) );

		// WordPress found the category after all (a stricter check than the
		// lookup above, or another request created it meanwhile): reuse it.
		if ( is_wp_error( $created ) && 'term_exists' === $created->get_error_code() && is_numeric( $created->get_error_data() ) ) {
			// A protected category with this name is not the plugin's to reuse
			// (the namer refuses such a name, so only a category protected
			// after the preview gets here).
			if ( in_array( (int) $created->get_error_data(), $protected_ids, true ) ) {
				Plugin::log( '[creator-assistant-categories] "' . $name . '" is a protected category: not used.' );
				return null;
			}

			++$stats['reused'];
			return (int) $created->get_error_data();
		}

		if ( is_wp_error( $created ) ) {
			Plugin::log( '[creator-assistant-categories] could not create category "' . $name . '": ' . $created->get_error_message() );
			return null;
		}

		++$stats['created'];

		return (int) $created['term_id'];
	}











	/**
	 * Takes every post out of the categories that go: the posts the analysis
	 * did not cover (drafts, scheduled or private posts, published posts Hub
	 * has not summarized yet), and the content of other post types in the
	 * plugin's old categories. The analyzed posts already left them in
	 * assign_posts(). They keep their protected categories, the categories of
	 * the new tree and every other kept category; a post left with none gets
	 * the default category, as WordPress does for any post.
	 *
	 * Design decision (agreed with the user): a category does not survive just
	 * because a draft sits in it. A post taken out gets the category of its
	 * nearest post when Hub summarizes it after publication
	 * (New_Post_Assigner), like any new post.
	 *
	 * @param int[] $doomed Term IDs to empty (doomed_terms()).
	 *
	 * @return int How many posts were taken out.
	 */
	private static function release_left_out_posts( array $doomed ): int {
		if ( array() === $doomed ) {
			return 0;
		}

		$post_ids = get_objects_in_term( $doomed, 'category' );

		if ( ! is_array( $post_ids ) || array() === $post_ids ) {
			return 0;
		}

		$released = 0;

		// Same reason as in assign_posts(): one recount per category at the end.
		wp_defer_term_counting( true );

		try {
			foreach ( array_unique( array_map( 'intval', $post_ids ) ) as $post_id ) {
				$kept = array_values( array_diff( array_map( 'intval', wp_get_post_categories( $post_id ) ), $doomed ) );

				// An empty list makes WordPress use the default category.
				if ( ! is_wp_error( wp_set_post_categories( $post_id, $kept ) ) ) {
					++$released;
				}
			}
		} finally {
			wp_defer_term_counting( false );
		}

		return $released;
	}

	/**
	 * Deletes the categories that go, once they are empty.
	 *
	 * A category that still holds something (a post WordPress refused to
	 * move, one added meanwhile) stays, and so do its ancestors: deleting them
	 * would move it up a level.
	 *
	 * @param int[] $terms Term IDs, deepest first (doomed_terms()).
	 *
	 * @return int How many were deleted.
	 */
	private static function delete_doomed_terms( array $terms ): int {
		$deleted = 0;
		$blocked = array();

		foreach ( $terms as $term_id ) {
			if ( isset( $blocked[ $term_id ] ) ) {
				continue;
			}

			if ( ! self::holds_posts( $term_id ) && true === wp_delete_term( $term_id, 'category' ) ) {
				++$deleted;
				continue;
			}

			foreach ( get_ancestors( $term_id, 'category', 'taxonomy' ) as $ancestor ) {
				$blocked[ (int) $ancestor ] = true;
			}
		}

		return $deleted;
	}

	/**
	 * Whether a category still holds a post that exists.
	 *
	 * The same join as inventory(), so the application deletes what the
	 * preview announced: a relationship left behind by a post deleted with a
	 * raw query does not keep the category. wp_delete_term() moves such a
	 * row to the default category, where it does no harm: WordPress counts
	 * only the posts that exist. Not cached: it must see the category as it
	 * is after the posts left it.
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return bool
	 */
	private static function holds_posts( int $term_id ): bool {
		global $wpdb;

		return null !== $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see above.
			$wpdb->prepare(
				"SELECT tr.object_id
				FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tt.term_id = %d AND tt.taxonomy = %s
				LIMIT 1",
				$term_id,
				'category'
			)
		);
	}
}
