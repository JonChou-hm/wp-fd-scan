<?php
/**
 * What the preview and the application both decide about the categories.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories\Categories;

use CreatorAssistantCategories\Config;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The rules the preview (Category_Planner) and the application
 * (Category_Applier) share, so that the preview says what the application
 * does: which category a node keeps, which one is found by name, which
 * categories go. Nothing here writes.
 *
 * Design decisions (agreed with the user): the plugin reuses one of its own
 * categories or a hand-made one that is not protected (an adoption), and
 * never a protected one; the categories outside the new tree go, except the
 * default one, the protected ones and the hand-made ones that also hold content
 * the plugin never assigns. The protected categories are a parameter, read once
 * by the caller: recomputing them per node would cost several queries on every
 * category.
 */
final class Category_Matcher {

	/**
	 * Whether using a category makes it a topic of the plugin: it is a
	 * hand-made one, and not the default category, which is never marked.
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return bool
	 */
	public static function is_adoption( int $term_id ): bool {
		return (int) get_option( 'default_category' ) !== $term_id && '' === (string) get_term_meta( $term_id, Config::MANAGED_META, true );
	}

	/**
	 * The category a node keeps, if it can still be used: it exists, it is
	 * neither the default category nor protected, and no other node of the
	 * tree took it.
	 *
	 * Design decision (agreed with the user): one of the plugin's categories
	 * or a hand-made one that is not protected. The second kind is a
	 * suggestion the model adopted: it becomes a topic (create_terms() marks
	 * it) and may move like the others. A protected category is never
	 * touched, and the default one is never a topic (it is never marked as
	 * managed: WordPress puts every new post in it).
	 *
	 * @param mixed $node       Named node.
	 * @param int[] $used_terms Term IDs already used by this tree.
	 * @param int[] $protected_ids  Protected term IDs (Protected_Branches::all()).
	 *
	 * @return WP_Term|null
	 */
	public static function kept_term( $node, array $used_terms, array $protected_ids ): ?WP_Term {
		$term_id = is_array( $node ) && is_numeric( $node['existing_id'] ?? null ) ? (int) $node['existing_id'] : 0;

		if ( $term_id <= 0 || in_array( $term_id, $used_terms, true ) || (int) get_option( 'default_category' ) === $term_id ) {
			return null;
		}

		$term = get_term( $term_id, 'category' );

		if ( ! $term instanceof WP_Term || in_array( $term_id, $protected_ids, true ) ) {
			return null;
		}

		return $term;
	}

	/**
	 * The category with this name under this parent, if it exists and no
	 * other node of the tree uses it.
	 *
	 * A category already used is skipped: it belongs to another node, and
	 * the lookup could only find it again through the collation (see below)
	 * or, in plan(), where a node moved it away from (plan() does not move
	 * anything, apply() already did). In both cases apply() gives the node a
	 * category of its own, and the preview must say "new" too.
	 *
	 * @param string $name      Category name.
	 * @param int    $parent_id Parent term ID.
	 * @param int[]  $skip      Term IDs already used by this tree.
	 * @param int[]  $protected_ids Protected term IDs, skipped too.
	 *
	 * @return int|null Term ID, or null when there is none.
	 */
	public static function find_term( string $name, int $parent_id, array $skip, array $protected_ids ): ?int {
		// A protected category is never reused (Protected_Branches).
		$skip = array_merge( $skip, $protected_ids );

		// Not term_exists(): it ignores a parent of 0, so a top-level node
		// would reuse a same-named subcategory from another branch.
		// Accepted limitation: MySQL compares the name with the table's
		// collation, which ignores case and accents, so "Pates" reuses an
		// existing "Pâtes" (the namer already keeps such names apart among
		// siblings, so only a hand-made category can be matched this way).
		$existing = get_terms(
			array(
				'taxonomy'   => 'category',
				'name'       => $name,
				'parent'     => $parent_id,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => 1,
				'exclude'    => array_values( array_unique( array_map( 'intval', $skip ) ) ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- a few term IDs, on a lookup by name and parent.
			)
		);

		return is_array( $existing ) && array() !== $existing ? (int) $existing[0] : null;
	}

	/**
	 * Every category of the site, the post types of what each one holds and
	 * how many articles it holds.
	 *
	 * Two counts on purpose: what a category holds decides whether it goes,
	 * and there every object counts (doomed_terms()); the preview tells the
	 * owner how many articles it holds, which are only the post types the
	 * plugin categorizes and not the trashed ones.
	 *
	 * @return array{terms: array<int, WP_Term>, objects: array<int, array<string, int>>, articles: array<int, int>} Terms by ID; per term ID, post type => number of posts of any status; per term ID, number of articles not in the trash.
	 */
	public static function inventory(): array {
		global $wpdb;

		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
			)
		);

		$by_id = array();

		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( $term instanceof WP_Term ) {
				$by_id[ $term->term_id ] = $term;
			}
		}

		// One query for every category: get_objects_in_term() only returns
		// IDs, and loading every post of the site to read its type would cost
		// far more. Not cached: it runs on the plugin's page and under the
		// application's lock, and must see the categories as they are now.
		// The join on the posts skips relationships whose post no longer
		// exists, as the emptiness check before deleting does (holds_posts()).
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see above.
			$wpdb->prepare(
				"SELECT tt.term_id, p.post_type, COUNT(*) AS objects, SUM( p.post_status NOT IN ( %s, %s ) ) AS live
				FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tt.taxonomy = %s
				GROUP BY tt.term_id, p.post_type",
				'trash',
				'auto-draft',
				'category'
			),
			ARRAY_A
		);

		$covered  = array_flip( Config::category_post_types() );
		$objects  = array();
		$articles = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$term_id = (int) $row['term_id'];

			$objects[ $term_id ][ (string) $row['post_type'] ] = (int) $row['objects'];

			if ( isset( $covered[ (string) $row['post_type'] ] ) ) {
				$articles[ $term_id ] = ( $articles[ $term_id ] ?? 0 ) + (int) $row['live'];
			}
		}

		return array(
			'terms'    => $by_id,
			'objects'  => $objects,
			'articles' => $articles,
		);
	}

	/**
	 * The categories an application empties and deletes.
	 *
	 * Design decisions (agreed with the user): after an application the
	 * category structure belongs to the plugin, so every category outside the
	 * new tree goes, the hand-made ones too. Kept: the default category, the
	 * protected ones (Category_Protection), and a hand-made category that also
	 * holds content of a post type the plugin never assigns (a page, a custom
	 * type with categories that Hub does not summarize), which the plugin
	 * would otherwise strip of a category nobody can give back. A category
	 * created by the plugin goes even then: it was never the owner's.
	 *
	 * No category changes level because of the plugin: a category to delete
	 * that has a kept category below it is emptied but stays, because deleting
	 * it would make WordPress move the kept one up to its parent.
	 *
	 * @param int[] $used_terms Term IDs of the new tree.
	 * @param array $inventory  inventory().
	 * @param int[] $protected_ids  Protected term IDs.
	 *
	 * @return array{release: int[], delete: int[]} Categories to take every post out of; categories to delete, deepest first.
	 */
	public static function doomed_terms( array $used_terms, array $inventory, array $protected_ids ): array {
		$kept    = array_flip( array_merge( array_map( 'intval', $used_terms ), $protected_ids, array( (int) get_option( 'default_category' ) ) ) );
		$covered = array_flip( Config::category_post_types() );
		$doomed  = array();

		foreach ( $inventory['terms'] as $term_id => $term ) {
			if ( isset( $kept[ $term_id ] ) ) {
				continue;
			}

			$managed       = '' !== (string) get_term_meta( $term_id, Config::MANAGED_META, true );
			$other_content = array_diff_key( $inventory['objects'][ $term_id ] ?? array(), $covered );

			if ( $managed || array() === $other_content ) {
				$doomed[ $term_id ] = true;
			}
		}

		$delete = $doomed;
		$depths = array();

		foreach ( array_keys( $inventory['terms'] ) as $term_id ) {
			$ancestors = self::ancestors( $term_id, $inventory['terms'] );

			if ( ! isset( $doomed[ $term_id ] ) ) {
				foreach ( $ancestors as $ancestor ) {
					unset( $delete[ $ancestor ] );
				}
			}

			$depths[ $term_id ] = count( $ancestors );
		}

		// Deepest first, so a subcategory goes before its parent instead of
		// being moved up by WordPress when the parent goes.
		$order = array_intersect_key( $depths, $delete );
		arsort( $order );

		return array(
			'release' => array_keys( $doomed ),
			'delete'  => array_keys( $order ),
		);
	}

	/**
	 * The ancestors of a category, read from the inventory instead of one
	 * query per level.
	 *
	 * @param int                 $term_id Term ID.
	 * @param array<int, WP_Term> $terms   Every category by ID.
	 *
	 * @return int[] Nearest first.
	 */
	private static function ancestors( int $term_id, array $terms ): array {
		$ancestors = array();
		$parent    = (int) $terms[ $term_id ]->parent;

		// A broken hierarchy (a loop written by another plugin) must not hang
		// the request.
		while ( 0 !== $parent && isset( $terms[ $parent ] ) && ! in_array( $parent, $ancestors, true ) && $parent !== $term_id ) {
			$ancestors[] = $parent;
			$parent      = (int) $terms[ $parent ]->parent;
		}

		return $ancestors;
	}

	/**
	 * A category name as plain text, for a page that escapes it when it
	 * prints it: WordPress stores "&" as "&amp;".
	 *
	 * @param WP_Term $term Category.
	 *
	 * @return string
	 */
	public static function plain_name( WP_Term $term ): string {
		return html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
	}
}
