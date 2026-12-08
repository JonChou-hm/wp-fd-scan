<?php
/**
 * Storage for service groups and bundle discounts.
 *
 * Both are kept in WordPress options, in the same shape the rules engine
 * reads, so they survive plugin updates and can be managed from the admin.
 *
 * @package RisaksinServiceBundlePricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class RISAKSIN_Store
 */
class RISAKSIN_Store {

	/**
	 * Option that holds the service groups, keyed by group slug.
	 */
	const GROUPS_OPTION = 'risaksin_groups';

	/**
	 * Option that holds the list of discount rules.
	 */
	const RULES_OPTION = 'risaksin_rules';

	/**
	 * Get all service groups, keyed by slug.
	 *
	 * @return array
	 */
	public static function get_groups() {
		$groups = get_option( self::GROUPS_OPTION, array() );
		return is_array( $groups ) ? $groups : array();
	}

	/**
	 * Get one service group.
	 *
	 * @param string $slug Group slug.
	 * @return array|null
	 */
	public static function get_group( $slug ) {
		$groups = self::get_groups();
		return isset( $groups[ $slug ] ) ? $groups[ $slug ] : null;
	}

	/**
	 * Get all discount rules.
	 *
	 * @return array
	 */
	public static function get_rules() {
		$rules = get_option( self::RULES_OPTION, array() );
		return is_array( $rules ) ? array_values( $rules ) : array();
	}

	/**
	 * Get one discount rule.
	 *
	 * @param string $id Rule ID.
	 * @return array|null
	 */
	public static function get_rule( $id ) {
		foreach ( self::get_rules() as $rule ) {
			if ( isset( $rule['id'] ) && $rule['id'] === $id ) {
				return $rule;
			}
		}
		return null;
	}

	/**
	 * Create or update a service group.
	 *
	 * @param string $slug Slug of the group to update, or '' to create one.
	 * @param array  $raw  Input with label, category_ids and products.
	 * @return string|WP_Error Slug of the saved group.
	 */
	public static function save_group( $slug, array $raw ) {
		$group = self::sanitize_group( $raw );

		if ( '' === $group['label'] ) {
			return new WP_Error( 'risaksin_group_label', __( 'Please give the service group a name.', 'risaksin-service-bundle-pricing' ) );
		}
		if ( empty( $group['category_ids'] ) && empty( $group['products'] ) ) {
			return new WP_Error( 'risaksin_group_empty', __( 'Choose at least one category or product for this service group.', 'risaksin-service-bundle-pricing' ) );
		}

		$groups = self::get_groups();
		if ( '' === $slug || ! isset( $groups[ $slug ] ) ) {
			$slug = self::unique_key( $group['label'], array_map( 'strval', array_keys( $groups ) ), 'service' );
		}

		$groups[ $slug ] = $group;
		update_option( self::GROUPS_OPTION, $groups );

		return $slug;
	}

	/**
	 * Delete a service group and remove it from every discount.
	 *
	 * A discount that used the group as a condition (required it, needed it
	 * in an "at least one of" list that is now empty, or excluded it) can no
	 * longer work as it was set up, so it is switched off instead of silently
	 * applying more widely.
	 *
	 * @param string $slug Group slug.
	 * @return int|false Number of discounts switched off, or false if the group does not exist.
	 */
	public static function delete_group( $slug ) {
		$groups = self::get_groups();
		if ( ! isset( $groups[ $slug ] ) ) {
			return false;
		}
		unset( $groups[ $slug ] );
		update_option( self::GROUPS_OPTION, $groups );

		$switched_off = 0;
		$rules        = self::get_rules();
		foreach ( $rules as $index => $rule ) {
			$conditions = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $rule['conditions'] : array();
			$broken     = false;

			if ( ! empty( $conditions['requires_all'] ) && in_array( $slug, (array) $conditions['requires_all'], true ) ) {
				$conditions['requires_all'] = array_values( array_diff( (array) $conditions['requires_all'], array( $slug ) ) );
				$broken                     = true;
			}

			if ( ! empty( $conditions['requires_any'] ) ) {
				$buckets = array();
				foreach ( (array) $conditions['requires_any'] as $bucket ) {
					$kept = array_values( array_diff( (array) $bucket, array( $slug ) ) );
					if ( empty( $kept ) ) {
						$broken = true;
						continue;
					}
					$buckets[] = $kept;
				}
				$conditions['requires_any'] = $buckets;
			}

			if ( ! empty( $conditions['excludes'] ) && in_array( $slug, (array) $conditions['excludes'], true ) ) {
				$conditions['excludes'] = array_values( array_diff( (array) $conditions['excludes'], array( $slug ) ) );
				$broken                 = true;
			}

			$rule['conditions'] = array_filter( $conditions );

			if ( isset( $rule['discounts'][ $slug ] ) ) {
				unset( $rule['discounts'][ $slug ] );
			}

			if ( $broken && ! empty( $rule['active'] ) ) {
				$rule['active'] = false;
				++$switched_off;
			}

			$rules[ $index ] = $rule;
		}
		update_option( self::RULES_OPTION, array_values( $rules ) );

		return $switched_off;
	}

	/**
	 * Create or update a discount rule.
	 *
	 * @param string $id  ID of the rule to update, or '' to create one.
	 * @param array  $raw Input; see sanitize_rule().
	 * @return string|WP_Error ID of the saved rule.
	 */
	public static function save_rule( $id, array $raw ) {
		$existing = '' !== $id ? self::get_rule( $id ) : null;
		$rule     = self::sanitize_rule( $raw, $existing );
		$valid    = self::validate_rule( $rule );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$rules = self::get_rules();
		$found = false;
		foreach ( $rules as $index => $existing ) {
			if ( '' !== $id && isset( $existing['id'] ) && $existing['id'] === $id ) {
				$rule['id']      = $id;
				$rules[ $index ] = $rule;
				$found           = true;
				break;
			}
		}

		if ( ! $found ) {
			$rule['id'] = self::unique_key( $rule['label'], wp_list_pluck( $rules, 'id' ), 'discount' );
			$rules[]    = $rule;
		}

		update_option( self::RULES_OPTION, array_values( $rules ) );

		return $rule['id'];
	}

	/**
	 * Create a bundle discount in one step.
	 *
	 * Each chosen category or product becomes one part of the bundle. A service
	 * group is created for each part, or an existing group is reused when it
	 * holds exactly that category or product. The new discount needs every part
	 * in the cart and takes the same percentage off each of them.
	 *
	 * Nothing is saved if a part could never be recognised in the cart, for
	 * example because an earlier service group already claims its products.
	 *
	 * @param array $raw Input with label, category_ids, products and percent.
	 * @return string|WP_Error ID of the new discount.
	 */
	public static function create_quick_bundle( array $raw ) {
		$label   = isset( $raw['label'] ) && is_scalar( $raw['label'] ) ? sanitize_text_field( (string) $raw['label'] ) : '';
		$chosen  = self::sanitize_group(
			array(
				'category_ids' => isset( $raw['category_ids'] ) ? $raw['category_ids'] : array(),
				'products'     => isset( $raw['products'] ) ? $raw['products'] : array(),
			)
		);
		$percent = isset( $raw['percent'] ) && is_scalar( $raw['percent'] ) ? round( (float) str_replace( ',', '.', (string) $raw['percent'] ), 2 ) : 0;

		if ( '' === $label ) {
			return new WP_Error( 'risaksin_quick_label', __( 'Please give the bundle a name.', 'risaksin-service-bundle-pricing' ) );
		}
		if ( count( $chosen['category_ids'] ) + count( $chosen['products'] ) < 2 ) {
			return new WP_Error( 'risaksin_quick_parts', __( 'Choose at least two categories or products that customers buy together.', 'risaksin-service-bundle-pricing' ) );
		}
		if ( $percent <= 0 || $percent > 100 ) {
			return new WP_Error( 'risaksin_quick_percent', __( 'Enter a discount between 0.01% and 100%.', 'risaksin-service-bundle-pricing' ) );
		}

		// The parts, each with the category IDs (ancestors included) it covers.
		$parts = array();
		foreach ( $chosen['category_ids'] as $term_id ) {
			$term    = get_term( $term_id, 'product_cat' );
			$parts[] = array(
				'type'  => 'category',
				'id'    => (int) $term_id,
				'name'  => $term->name,
				'terms' => array_merge( array( (int) $term_id ), array_map( 'intval', get_ancestors( $term_id, 'product_cat', 'taxonomy' ) ) ),
			);
		}
		foreach ( $chosen['products'] as $product_id ) {
			$product = wc_get_product( $product_id );
			$filed   = self::product_terms( $product_id );
			$parts[] = array(
				'type'   => 'product',
				'id'     => (int) $product_id,
				'parent' => $filed['parent'],
				'name'   => $product ? wp_strip_all_tags( $product->get_name() ) : (string) $product_id,
				'terms'  => $filed['terms'],
			);
		}

		// A product belongs to one service group only, so no part may contain another.
		foreach ( $parts as $outer ) {
			foreach ( $parts as $inner ) {
				if ( $outer === $inner ) {
					continue;
				}
				$inside = 'category' === $outer['type']
					? in_array( $outer['id'], $inner['terms'], true )
					: ( 'product' === $inner['type'] && $inner['parent'] === $outer['id'] );
				if ( ! $inside ) {
					continue;
				}
				return new WP_Error(
					'risaksin_quick_overlap',
					sprintf(
						/* translators: 1: category or product name, 2: category or product name */
						__( '“%1$s” is part of “%2$s”. Choose only one of the two.', 'risaksin-service-bundle-pricing' ),
						$inner['name'],
						$outer['name']
					)
				);
			}
		}

		// Reuse a saved group that holds exactly this part. Stop if another group
		// would take some or all of its products: in the cart a product counts as
		// the first group it matches, so those products would not count here.
		$saved  = self::get_groups();
		$groups = RISAKSIN_Plugin::instance()->get_service_groups();
		$slugs  = array();
		foreach ( $parts as $index => $part ) {
			foreach ( $groups as $slug => $group ) {
				if ( ! is_array( $group ) ) {
					continue;
				}
				$slug = (string) $slug;
				if ( isset( $saved[ $slug ] ) && self::group_is_part( $group, $part ) ) {
					$slugs[ $index ] = $slug;
					break;
				}
				if ( self::group_takes_from_part( $group, $part ) ) {
					return new WP_Error(
						'risaksin_quick_claimed',
						sprintf(
							/* translators: 1: category or product name, 2: service group name */
							__( '“%1$s” overlaps the service group “%2$s”: products in both count as “%2$s”, so they would not count towards this bundle. Pick something else, or set up the discount from your service groups with “Add discount”.', 'risaksin-service-bundle-pricing' ),
							$part['name'],
							isset( $group['label'] ) && is_scalar( $group['label'] ) ? (string) $group['label'] : $slug
						)
					);
				}
			}
		}

		// Everything checks out: create the missing groups, then the discount.
		// If anything fails, remove the groups made here so nothing is left half done.
		$created = array();
		$result  = null;
		foreach ( $parts as $index => $part ) {
			if ( isset( $slugs[ $index ] ) ) {
				continue;
			}
			$slug = self::save_group(
				'',
				array(
					'label'        => $part['name'],
					'category_ids' => 'category' === $part['type'] ? array( $part['id'] ) : array(),
					'products'     => 'product' === $part['type'] ? array( $part['id'] ) : array(),
				)
			);
			if ( is_wp_error( $slug ) ) {
				$result = $slug;
				break;
			}
			$created[]       = $slug;
			$slugs[ $index ] = $slug;
		}

		if ( null === $result ) {
			$result = self::save_rule(
				'',
				array(
					'label'        => $label,
					'active'       => true,
					'priority'     => 10,
					'requires_all' => array_values( $slugs ),
					'discounts'    => array_fill_keys( array_values( $slugs ), $percent ),
				)
			);
		}

		if ( is_wp_error( $result ) && $created ) {
			$groups = self::get_groups();
			foreach ( $created as $slug ) {
				unset( $groups[ $slug ] );
			}
			update_option( self::GROUPS_OPTION, $groups );
		}

		return $result;
	}

	/**
	 * Does a service group hold exactly one bundle part, and nothing else?
	 *
	 * @param array $group Service group.
	 * @param array $part  Bundle part from create_quick_bundle().
	 * @return bool
	 */
	private static function group_is_part( array $group, array $part ) {
		if ( ! empty( $group['categories'] ) ) {
			return false;
		}
		$categories = isset( $group['category_ids'] ) ? array_map( 'intval', (array) $group['category_ids'] ) : array();
		$products   = isset( $group['products'] ) ? array_map( 'intval', (array) $group['products'] ) : array();

		if ( 'category' === $part['type'] ) {
			return array( $part['id'] ) === $categories && empty( $products );
		}
		return array( $part['id'] ) === $products && empty( $categories );
	}

	/**
	 * Would a service group take some or all of a bundle part's products?
	 *
	 * Mirrors how the cart matches products: by product or parent product ID,
	 * and by category (sub-categories included).
	 *
	 * @param array $group Service group.
	 * @param array $part  Bundle part from create_quick_bundle().
	 * @return bool
	 */
	private static function group_takes_from_part( array $group, array $part ) {
		$categories = isset( $group['category_ids'] ) ? array_map( 'intval', (array) $group['category_ids'] ) : array();
		foreach ( isset( $group['categories'] ) ? (array) $group['categories'] : array() as $category_slug ) {
			$term = is_scalar( $category_slug ) ? get_term_by( 'slug', (string) $category_slug, 'product_cat' ) : false;
			if ( $term ) {
				$categories[] = (int) $term->term_id;
			}
		}
		$products = isset( $group['products'] ) ? array_map( 'intval', (array) $group['products'] ) : array();

		// The group's category is the part's category, or holds the part.
		if ( array_intersect( $categories, $part['terms'] ) ) {
			return true;
		}

		if ( 'category' === $part['type'] ) {
			// A sub-category of the part, or a product filed under it.
			foreach ( $categories as $category_id ) {
				if ( in_array( $part['id'], array_map( 'intval', get_ancestors( $category_id, 'product_cat', 'taxonomy' ) ), true ) ) {
					return true;
				}
			}
			foreach ( $products as $product_id ) {
				$filed = self::product_terms( $product_id );
				if ( in_array( $part['id'], $filed['terms'], true ) ) {
					return true;
				}
			}
			return false;
		}

		// The same product, its parent, or one of its variations.
		foreach ( $products as $product_id ) {
			$filed = self::product_terms( $product_id );
			if ( $product_id === $part['id'] || $product_id === $part['parent'] || $filed['parent'] === $part['id'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Where a product is filed: the product the cart reads categories from (the
	 * parent for a variation) and its category IDs, ancestors included.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return array { parent: int, terms: int[] }
	 */
	private static function product_terms( $product_id ) {
		$product   = wc_get_product( $product_id );
		$parent_id = $product && $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : (int) $product_id;
		$terms     = array();
		foreach ( wc_get_product_term_ids( $parent_id, 'product_cat' ) as $term_id ) {
			$terms[] = (int) $term_id;
			$terms   = array_merge( $terms, array_map( 'intval', get_ancestors( $term_id, 'product_cat', 'taxonomy' ) ) );
		}

		return array(
			'parent' => $parent_id,
			'terms'  => array_values( array_unique( $terms ) ),
		);
	}

	/**
	 * Delete a discount rule.
	 *
	 * @param string $id Rule ID.
	 * @return bool False if the rule does not exist.
	 */
	public static function delete_rule( $id ) {
		$rules = self::get_rules();
		foreach ( $rules as $index => $rule ) {
			if ( isset( $rule['id'] ) && $rule['id'] === $id ) {
				unset( $rules[ $index ] );
				update_option( self::RULES_OPTION, array_values( $rules ) );
				return true;
			}
		}
		return false;
	}

	/**
	 * Turn a discount rule on or off.
	 *
	 * @param string $id Rule ID.
	 * @return string|false 'on', 'off', 'incomplete' (cannot be turned on as it is), or false if not found.
	 */
	public static function toggle_rule( $id ) {
		$rules = self::get_rules();
		foreach ( $rules as $index => $rule ) {
			if ( ! isset( $rule['id'] ) || $rule['id'] !== $id ) {
				continue;
			}

			if ( empty( $rule['active'] ) ) {
				if ( is_wp_error( self::validate_rule( $rule ) ) ) {
					return 'incomplete';
				}
				$rule['active'] = true;
			} else {
				$rule['active'] = false;
			}

			$rules[ $index ] = $rule;
			update_option( self::RULES_OPTION, array_values( $rules ) );

			return $rule['active'] ? 'on' : 'off';
		}
		return false;
	}

	/**
	 * Clean a service group.
	 *
	 * @param array $raw Input with label, category_ids and products.
	 * @return array
	 */
	public static function sanitize_group( array $raw ) {
		$label = isset( $raw['label'] ) && is_scalar( $raw['label'] ) ? sanitize_text_field( (string) $raw['label'] ) : '';

		$category_ids = array_values(
			array_filter(
				self::sanitize_ids( isset( $raw['category_ids'] ) ? $raw['category_ids'] : array() ),
				function ( $term_id ) {
					$term = get_term( $term_id, 'product_cat' );
					return $term && ! is_wp_error( $term );
				}
			)
		);

		$products = array_values(
			array_filter(
				self::sanitize_ids( isset( $raw['products'] ) ? $raw['products'] : array() ),
				function ( $product_id ) {
					return in_array( get_post_type( $product_id ), array( 'product', 'product_variation' ), true );
				}
			)
		);

		return array(
			'label'        => $label,
			'category_ids' => $category_ids,
			'products'     => $products,
		);
	}

	/**
	 * Clean a discount rule. Unknown service groups are dropped.
	 *
	 * @param array      $raw      Input with label, active, priority, requires_all, requires_any,
	 *                             excludes, min_groups, discounts (group slug => percent) and
	 *                             extra (fields added to the form by extensions).
	 * @param array|null $existing The saved rule when an existing rule is edited.
	 * @return array Rule without an ID.
	 */
	public static function sanitize_rule( array $raw, $existing = null ) {
		$known = array_map( 'strval', array_keys( self::get_groups() ) );

		$requires_all = self::sanitize_slugs( isset( $raw['requires_all'] ) ? $raw['requires_all'] : array(), $known );
		$requires_any = self::sanitize_slugs( isset( $raw['requires_any'] ) ? $raw['requires_any'] : array(), $known );
		$excludes     = self::sanitize_slugs( isset( $raw['excludes'] ) ? $raw['excludes'] : array(), $known );
		$min_groups   = isset( $raw['min_groups'] ) && is_scalar( $raw['min_groups'] ) ? absint( $raw['min_groups'] ) : 0;

		$conditions = array();
		if ( $requires_all ) {
			$conditions['requires_all'] = $requires_all;
		}
		if ( $requires_any ) {
			$conditions['requires_any'] = array( $requires_any );
		}
		if ( $excludes ) {
			$conditions['excludes'] = $excludes;
		}
		if ( $min_groups > 0 ) {
			$conditions['min_groups'] = $min_groups;
		}

		$discounts = array();
		if ( isset( $raw['discounts'] ) && is_array( $raw['discounts'] ) ) {
			foreach ( $raw['discounts'] as $slug => $percent ) {
				$slug = sanitize_key( $slug );
				if ( ! in_array( $slug, $known, true ) || ! is_scalar( $percent ) ) {
					continue;
				}
				$percent = round( (float) str_replace( ',', '.', (string) $percent ), 2 );
				$percent = max( 0, min( 100, $percent ) );
				if ( $percent > 0 ) {
					$discounts[ $slug ] = $percent;
				}
			}
		}

		$rule = array(
			'label'      => isset( $raw['label'] ) && is_scalar( $raw['label'] ) ? sanitize_text_field( (string) $raw['label'] ) : '',
			'active'     => ! empty( $raw['active'] ),
			'priority'   => isset( $raw['priority'] ) && is_scalar( $raw['priority'] ) ? (int) $raw['priority'] : 10,
			'conditions' => $conditions,
			'discounts'  => $discounts,
		);

		// Keep settings that other plugins stored on the rule, so editing it
		// while such a plugin is inactive does not lose them. The plugin can
		// still change or remove them in the filter below.
		if ( is_array( $existing ) ) {
			$rule = array_merge( array_diff_key( $existing, $rule, array( 'id' => true ) ), $rule );
		}

		/**
		 * Filter a discount rule before it is saved.
		 *
		 * Extensions use this to clean and store their own settings. Fields an
		 * extension adds to the form as risaksin_extra[...] arrive in $raw['extra'],
		 * already unslashed and passed through sanitize_text_field(). When an
		 * existing rule is edited, keys other plugins stored on it are already
		 * in $rule; unset them here to remove them.
		 *
		 * @since 0.1.0
		 *
		 * @param array $rule Sanitized rule (without its ID).
		 * @param array $raw  Input the rule was built from.
		 */
		return (array) apply_filters( 'risaksin_sanitize_rule', $rule, $raw );
	}

	/**
	 * Does a rule give any discount?
	 *
	 * @param array $rule Rule.
	 * @return bool
	 */
	public static function rule_has_discount( array $rule ) {
		/**
		 * Filter whether a rule gives a discount. Extensions that add their own
		 * kind of discount return true when the rule uses it.
		 *
		 * @since 0.1.0
		 *
		 * @param bool  $has_discount True when the rule has a percentage above 0.
		 * @param array $rule         Rule.
		 */
		return (bool) apply_filters( 'risaksin_rule_has_discount', ! empty( $rule['discounts'] ), $rule );
	}

	/**
	 * Check that a rule can be used.
	 *
	 * @param array $rule Sanitized rule.
	 * @return true|WP_Error
	 */
	public static function validate_rule( array $rule ) {
		$conditions = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $rule['conditions'] : array();

		if ( empty( $rule['label'] ) ) {
			return new WP_Error( 'risaksin_rule_label', __( 'Please give the discount a name.', 'risaksin-service-bundle-pricing' ) );
		}

		if ( empty( $conditions['requires_all'] ) && empty( $conditions['requires_any'] ) && empty( $conditions['min_groups'] ) ) {
			return new WP_Error( 'risaksin_rule_conditions', __( 'Choose when this discount applies: pick at least one service group the cart must contain, or set a minimum number of different services.', 'risaksin-service-bundle-pricing' ) );
		}

		if ( ! empty( $conditions['requires_all'] ) && ! empty( $conditions['excludes'] ) && array_intersect( (array) $conditions['requires_all'], (array) $conditions['excludes'] ) ) {
			return new WP_Error( 'risaksin_rule_conflict', __( 'A service group cannot be both required and excluded. Remove it from one of the two lists.', 'risaksin-service-bundle-pricing' ) );
		}

		if ( ! self::rule_has_discount( $rule ) ) {
			return new WP_Error( 'risaksin_rule_discounts', __( 'Enter a discount above 0% for at least one service group.', 'risaksin-service-bundle-pricing' ) );
		}

		/**
		 * Filter the result of checking a rule before it is saved or turned on.
		 *
		 * @since 0.1.0
		 *
		 * @param true|WP_Error $result True when the rule is usable.
		 * @param array         $rule   Rule.
		 */
		return apply_filters( 'risaksin_validate_rule', true, $rule );
	}

	/**
	 * Turn a value into a list of unique positive integers.
	 *
	 * @param mixed $value Array or single value.
	 * @return int[]
	 */
	private static function sanitize_ids( $value ) {
		$ids = array();
		foreach ( (array) $value as $item ) {
			if ( is_scalar( $item ) && absint( $item ) > 0 ) {
				$ids[] = absint( $item );
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Keep only known group slugs.
	 *
	 * @param mixed    $value Array of slugs.
	 * @param string[] $known Known group slugs.
	 * @return string[]
	 */
	private static function sanitize_slugs( $value, array $known ) {
		$slugs = array();
		foreach ( (array) $value as $item ) {
			$slug = is_scalar( $item ) ? sanitize_key( $item ) : '';
			if ( '' !== $slug && in_array( $slug, $known, true ) ) {
				$slugs[] = $slug;
			}
		}
		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Build a unique key from a name.
	 *
	 * @param string   $label    Name to build the key from.
	 * @param string[] $existing Keys already in use.
	 * @param string   $fallback Key to use when the name has no usable characters.
	 * @return string
	 */
	private static function unique_key( $label, array $existing, $fallback ) {
		$base = sanitize_key( str_replace( '-', '_', sanitize_title( $label ) ) );
		$base = substr( '' === $base ? $fallback : $base, 0, 40 );

		$key    = $base;
		$suffix = 2;
		while ( in_array( $key, $existing, true ) ) {
			$key = $base . '_' . $suffix;
			++$suffix;
		}
		return $key;
	}
}
