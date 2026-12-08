<?php
/**
 * Rules Engine - evaluates cart service groups against the discount rules
 * and returns a single winning rule (priority + specificity model).
 *
 * @package RisaksinServiceBundlePricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class RISAKSIN_Rules_Engine
 */
class RISAKSIN_Rules_Engine {

	/**
	 * Service groups config.
	 *
	 * @var array
	 */
	protected $service_groups;

	/**
	 * Rules config.
	 *
	 * @var array
	 */
	protected $rules;

	/**
	 * Constructor.
	 *
	 * @param array $service_groups Service groups registry.
	 * @param array $rules          Rules config.
	 */
	public function __construct( array $service_groups, array $rules ) {
		$this->service_groups = $service_groups;
		$this->rules          = $rules;
	}

	/**
	 * Group slug per product ID, cached for the current request.
	 *
	 * @var array
	 */
	protected $group_cache = array();

	/**
	 * Determine the service group slug for a given product ID.
	 *
	 * Iterates through service groups in definition order and returns the
	 * FIRST group the product belongs to (by product ID match or category
	 * match including parent categories).
	 *
	 * @param int $product_id WooCommerce product or variation ID.
	 * @return string|null Group slug or null if no group matches.
	 */
	public function get_group_for_product( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id <= 0 ) {
			return null;
		}
		if ( array_key_exists( $product_id, $this->group_cache ) ) {
			return $this->group_cache[ $product_id ];
		}

		// For variations, resolve to the parent product ID for category checks.
		$parent_id = $product_id;
		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			if ( $product && $product->is_type( 'variation' ) ) {
				$parent_id = $product->get_parent_id();
			}
		}

		$terms = $this->get_product_category_terms( $parent_id );
		$found = null;

		foreach ( $this->service_groups as $slug => $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}

			// Direct product or variation ID match.
			if ( ! empty( $group['products'] ) ) {
				$ids = array_map( 'intval', (array) $group['products'] );
				if ( in_array( $product_id, $ids, true ) || in_array( $parent_id, $ids, true ) ) {
					$found = (string) $slug;
					break;
				}
			}

			// Category match by term ID (saved from the admin).
			if ( ! empty( $group['category_ids'] ) && array_intersect( array_map( 'intval', (array) $group['category_ids'] ), $terms['ids'] ) ) {
				$found = (string) $slug;
				break;
			}

			// Category match by slug (for groups added through the risaksin_service_groups filter).
			if ( ! empty( $group['categories'] ) && array_intersect( (array) $group['categories'], $terms['slugs'] ) ) {
				$found = (string) $slug;
				break;
			}
		}

		$this->group_cache[ $product_id ] = $found;
		return $found;
	}

	/**
	 * Get the product category IDs and slugs for a product, ancestors included.
	 *
	 * @param int $product_id Product ID.
	 * @return array { ids: int[], slugs: string[] }
	 */
	protected function get_product_category_terms( $product_id ) {
		$result = array(
			'ids'   => array(),
			'slugs' => array(),
		);

		$terms = wp_get_post_terms( (int) $product_id, 'product_cat' );
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return $result;
		}

		foreach ( $terms as $term ) {
			$result['ids'][]   = (int) $term->term_id;
			$result['slugs'][] = $term->slug;

			// Walk ancestors so products in sub-categories still match parent categories.
			foreach ( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) as $ancestor_id ) {
				$ancestor = get_term( $ancestor_id, 'product_cat' );
				if ( $ancestor && ! is_wp_error( $ancestor ) ) {
					$result['ids'][]   = (int) $ancestor->term_id;
					$result['slugs'][] = $ancestor->slug;
				}
			}
		}

		$result['ids']   = array_values( array_unique( $result['ids'] ) );
		$result['slugs'] = array_values( array_unique( $result['slugs'] ) );
		return $result;
	}

	/**
	 * Find the single winning rule for a given set of service group slugs present in the cart.
	 *
	 * @param string[] $present_groups Service group slugs currently in the cart.
	 * @param array    $context        Where the check runs. In the cart: 'source' => 'cart',
	 *                                 'cart' => WC_Cart and 'subtotal' => float (before the
	 *                                 bundle discount). In the admin tester: 'source' => 'tester'.
	 * @return array|null The winning rule, or null if none match.
	 */
	public function find_matching_rule( array $present_groups, array $context = array() ) {
		$present_groups = array_values( array_unique( array_filter( $present_groups ) ) );

		$candidates = array();
		foreach ( $this->rules as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			// Skip discounts that were turned off in the admin.
			if ( isset( $rule['active'] ) && ! $rule['active'] ) {
				continue;
			}
			$matches = $this->rule_matches( $rule, $present_groups );

			/**
			 * Filter whether a rule matches. Extensions use this to add their own
			 * conditions, for example dates or customer checks.
			 *
			 * @since 0.1.0
			 *
			 * @param bool     $matches        Whether the rule's service-group conditions match.
			 * @param array    $rule           Rule.
			 * @param string[] $present_groups Service group slugs in the cart.
			 * @param array    $context        See find_matching_rule().
			 */
			if ( apply_filters( 'risaksin_rule_matches', $matches, $rule, $present_groups, $context ) ) {
				$candidates[] = $rule;
			}
		}

		if ( empty( $candidates ) ) {
			return null;
		}

		// Sort by priority DESC, then by specificity DESC, then by id ASC for determinism.
		usort(
			$candidates,
			function ( $a, $b ) {
				$pa = isset( $a['priority'] ) ? (int) $a['priority'] : 10;
				$pb = isset( $b['priority'] ) ? (int) $b['priority'] : 10;
				if ( $pa !== $pb ) {
					return $pb <=> $pa;
				}
				$sa = $this->compute_specificity( $a );
				$sb = $this->compute_specificity( $b );
				if ( $sa !== $sb ) {
					return $sb <=> $sa;
				}
				return strcmp( (string) ( $a['id'] ?? '' ), (string) ( $b['id'] ?? '' ) );
			}
		);

		return $candidates[0];
	}

	/**
	 * Does a single rule match the given present groups?
	 *
	 * @param array    $rule           Rule config.
	 * @param string[] $present_groups Groups present in cart.
	 * @return bool
	 */
	protected function rule_matches( array $rule, array $present_groups ) {
		$conditions = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $rule['conditions'] : array();

		// requires_all: every listed group must be present.
		if ( ! empty( $conditions['requires_all'] ) ) {
			foreach ( (array) $conditions['requires_all'] as $group_slug ) {
				if ( ! in_array( $group_slug, $present_groups, true ) ) {
					return false;
				}
			}
		}

		// requires_any: each OR-bucket must have at least one member present.
		if ( ! empty( $conditions['requires_any'] ) ) {
			foreach ( (array) $conditions['requires_any'] as $bucket ) {
				$bucket = (array) $bucket;
				if ( empty( $bucket ) ) {
					continue;
				}
				$found = false;
				foreach ( $bucket as $group_slug ) {
					if ( in_array( $group_slug, $present_groups, true ) ) {
						$found = true;
						break;
					}
				}
				if ( ! $found ) {
					return false;
				}
			}
		}

		// excludes: none of these groups may be in cart.
		if ( ! empty( $conditions['excludes'] ) ) {
			foreach ( (array) $conditions['excludes'] as $group_slug ) {
				if ( in_array( $group_slug, $present_groups, true ) ) {
					return false;
				}
			}
		}

		// min_groups: cart must have at least this many distinct service groups.
		if ( isset( $conditions['min_groups'] ) ) {
			if ( count( $present_groups ) < (int) $conditions['min_groups'] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Compute a specificity score for a rule. Higher = more specific.
	 *
	 * Specificity = (# requires_all slugs) + (# requires_any buckets) + (has excludes ? 1 : 0) + min_groups
	 *
	 * @param array $rule Rule config.
	 * @return int
	 */
	protected function compute_specificity( array $rule ) {
		$score      = 0;
		$conditions = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $rule['conditions'] : array();

		if ( ! empty( $conditions['requires_all'] ) ) {
			$score += count( (array) $conditions['requires_all'] );
		}
		if ( ! empty( $conditions['requires_any'] ) ) {
			$score += count( (array) $conditions['requires_any'] );
		}
		if ( ! empty( $conditions['excludes'] ) ) {
			++$score;
		}
		if ( ! empty( $conditions['min_groups'] ) ) {
			$score += (int) $conditions['min_groups'];
		}

		return $score;
	}
}
