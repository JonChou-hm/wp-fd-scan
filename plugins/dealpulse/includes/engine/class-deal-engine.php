<?php
/**
 * Loads and matches active deals for storefront runtime.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deal engine.
 */
class WPEXT_Dealpulse_Deal_Engine {

	/** @var array<string, array<int, array<string, mixed>>> */
	private static $running_cache = array();

	/** @var array<string, bool> Cache keys currently being resolved (prevents infinite recursion). */
	private static $running_cache_pending = array();

	/** @var int Nested get_running_deals depth (blocks all re-entry while resolving). */
	private static $resolve_depth = 0;

	/** @var array<int, array<string, mixed>>|null Request cache for query_active(). */
	private static $active_candidates_cache = null;

	/** @var array<string, array<string, mixed>> Normalized settings per deal + locale. */
	private static $merged_settings_cache = array();

	/** @var array<string, array<string, mixed>|null> Per-context matched deal cache. */
	private static $matched_product_cache = array();

	/** @var array<string, array<string, mixed>|null> Per-context discount deal cache. */
	private static $discount_product_cache = array();

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		// Booted via engine bootstrap.
	}

	/**
	 * Whether a deal query is already in progress (nested WooCommerce product API calls).
	 *
	 * @return bool
	 */
	public static function is_resolving_deals() {
		return self::$resolve_depth > 0 || ! empty( self::$running_cache_pending );
	}

	/**
	 * Mark a rule evaluation outside get_running_deals() (e.g. per-variation checks) so
	 * nested WooCommerce price/stock getters do not start another deal query.
	 *
	 * @return void
	 */
	public static function begin_rule_evaluation() {
		++self::$resolve_depth;
	}

	/**
	 * Summary.
	 * @return void
	 */
	public static function end_rule_evaluation() {
		self::$resolve_depth = max( 0, self::$resolve_depth - 1 );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $context Runtime context.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_running_deals( $context = array() ) {
		if ( wpext_dealpulse_should_skip_storefront_runtime( $context ) ) {
			return array();
		}

		if ( ! isset( $context['locale'] ) || '' === $context['locale'] ) {
			$locale            = self::get_current_locale( $context );
			$context['locale'] = $locale ?? '';
		}

		$cache_key = self::get_cache_key( $context );

		if ( ! empty( $context['force_refresh'] ) ) {
			unset( self::$running_cache[ $cache_key ], self::$running_cache_pending[ $cache_key ] );
		}

		if ( isset( self::$running_cache[ $cache_key ] ) ) {
			return self::$running_cache[ $cache_key ];
		}

		// Nested WooCommerce product API calls (price/stock rules) must not start another full query.
		if ( self::$resolve_depth > 0 || isset( self::$running_cache_pending[ $cache_key ] ) ) {
			return array();
		}

		self::$running_cache_pending[ $cache_key ] = true;
		++self::$resolve_depth;

		/**
		 * Before deal query.
		 *
		 * @param array<string, mixed> $context Context.
		 */
		do_action( 'wpext_dealpulse_before_query', $context );

		$candidates = self::get_active_candidates();
		$matched    = array();
		$locale     = $context['locale'] ? self::get_current_locale( $context ) : null;

		foreach ( $candidates as $deal ) {
			$deal = self::prepare_deal_for_runtime( $deal, $locale );
			if ( null === $deal ) {
				continue;
			}

			if ( ! WPEXT_Dealpulse_Schedule_Resolver::is_running( $deal ) ) {
				continue;
			}

			if ( ! WPEXT_Dealpulse_Schedule_Type_Registry::matches_display_context( $deal, $context ) ) {
				continue;
			}

			/**
			 * Before rules apply.
			 *
			 * @param array<string, mixed> $deal Deal.
			 * @param array<string, mixed> $context  Context.
			 */
			do_action( 'wpext_dealpulse_before_apply_rules', $deal, $context );

			$original_rules = isset( $deal['rules'] ) && is_array( $deal['rules'] ) ? $deal['rules'] : array();
			/**
			 * Filter the rule groups used to match a deal in the current context.
			 *
			 * @param array<string, mixed> $rules   Rule groups.
			 * @param array<string, mixed> $deal    Deal.
			 * @param array<string, mixed> $context Context.
			 */
			$rules = apply_filters( 'wpext_dealpulse_deal_rules_for_context', $original_rules, $deal, $context );
			$rules = is_array( $rules ) ? $rules : $original_rules;
			if ( ! WPEXT_Dealpulse_Rule_Engine::match_groups( $rules, $context ) ) {
				continue;
			}

			// match_groups() already evaluated every group with this product context. Only
			// re-check the product when a filter changed the rules above.
			$context_product_id = WPEXT_Dealpulse_Rule_Helpers::get_product_id_from_context( $context );
			if (
				$context_product_id > 0
				&& $rules !== $original_rules
				&& WPEXT_Dealpulse_Rule_Helpers::deal_has_product_select_rules( $deal )
				&& ! WPEXT_Dealpulse_Rule_Helpers::deal_includes_product( $deal, $context_product_id )
			) {
				continue;
			}

			$deal['occurrence_key'] = WPEXT_Dealpulse_Schedule_Resolver::get_occurrence_key( $deal );
			$deal['active_window']  = WPEXT_Dealpulse_Schedule_Resolver::get_active_window( $deal );

			/**
			 * After rules apply.
			 *
			 * @param array<string, mixed> $deal Deal.
			 * @param array<string, mixed> $context  Context.
			 */
			do_action( 'wpext_dealpulse_after_apply_rules', $deal, $context );

			$matched[] = $deal;
		}

		self::$running_cache[ $cache_key ] = apply_filters( 'wpext_dealpulse_running_deals', $matched, $context );

		/**
		 * After deal query.
		 *
		 * @param array<int, array<string, mixed>> $matched Matched deals.
		 * @param array<string, mixed>             $context Context.
		 */
		do_action( 'wpext_dealpulse_after_query', self::$running_cache[ $cache_key ], $context );

		unset( self::$running_cache_pending[ $cache_key ] );
		--self::$resolve_depth;

		return self::$running_cache[ $cache_key ];
	}

	/**
	 * Summary.
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_active_candidates() {
		if ( null !== self::$active_candidates_cache ) {
			return self::$active_candidates_cache;
		}

		self::$active_candidates_cache = WPEXT_Dealpulse_Deal_Repository::query_active();

		return self::$active_candidates_cache;
	}

	/**
	 * Merge defaults, apply locale, and filter inactive rows once per deal per request.
	 *
	 * @param array<string, mixed> $deal Deal row.
	 * @param string|null          $locale   Storefront locale.
	 * @return array<string, mixed>|null
	 */
	private static function prepare_deal_for_runtime( $deal, $locale ) {
		if ( ! is_array( $deal ) ) {
			return null;
		}

		$deal_id  = (int) ( $deal['id'] ?? 0 );
		$locale_key   = $locale ? (string) $locale : '_default';
		$settings_key = $deal_id . '|' . $locale_key;

		if ( $deal_id > 0 && isset( self::$merged_settings_cache[ $settings_key ] ) ) {
			$deal['settings'] = self::$merged_settings_cache[ $settings_key ];
		} elseif ( isset( $deal['settings'] ) && is_array( $deal['settings'] ) ) {
			$deal['settings'] = WPEXT_Dealpulse_Deal_Fields_Registry::merge_settings_with_defaults( $deal['settings'] );
			if ( $deal_id > 0 ) {
				self::$merged_settings_cache[ $settings_key ] = $deal['settings'];
			}
		}

		if ( $locale ) {
			if ( ! WPEXT_Dealpulse_Deal_Translation_Service::is_locale_active( $deal, $locale ) ) {
				return null;
			}

			return WPEXT_Dealpulse_Deal_Translation_Service::localize_deal( $deal, $locale );
		}

		if ( ( $deal['status'] ?? 'inactive' ) !== 'active' ) {
			return null;
		}

		return $deal;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $context Runtime context.
	 * @return string
	 */
	private static function get_product_result_cache_key( $context ) {
		return self::get_cache_key( $context );
	}

	/**
	 * Highest-priority running deal for a product (any feature: timer, inventory, discount).
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $context    Extra context.
	 * @return array<string, mixed>|null
	 */
	public static function get_matched_deal_for_product( $product_id, $context = array() ) {
		$product_id                 = absint( $product_id );
		$context['product_id']      = $product_id;
		$context['display_context'] = $context['display_context'] ?? 'exclude_cart';
		$result_key                 = 'matched|' . self::get_product_result_cache_key( $context );

		if ( array_key_exists( $result_key, self::$matched_product_cache ) ) {
			return self::$matched_product_cache[ $result_key ];
		}

		$deals = self::get_running_deals( $context );
		$result    = ! empty( $deals ) ? $deals[0] : null;

		self::$matched_product_cache[ $result_key ] = $result;

		return $result;
	}

	/**
	 * Highest-priority running deal with product-level discount enabled.
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $context    Extra context.
	 * @return array<string, mixed>|null
	 */
	public static function get_discount_deal_for_product( $product_id, $context = array() ) {
		$product_id                 = absint( $product_id );
		$context['product_id']      = $product_id;
		$context['display_context'] = $context['display_context'] ?? 'exclude_cart';
		$result_key                 = 'discount|' . self::get_product_result_cache_key( $context );

		if ( array_key_exists( $result_key, self::$discount_product_cache ) ) {
			return self::$discount_product_cache[ $result_key ];
		}

		$result = null;

		foreach ( self::get_running_deals( $context ) as $deal ) {
			// Rules were already matched for this product_id by get_running_deals().
			if ( ! WPEXT_Dealpulse_Product_Deal_Meta::deal_has_product_discount( $deal ) ) {
				continue;
			}

			$result = $deal;
			break;
		}

		self::$discount_product_cache[ $result_key ] = $result;

		return $result;
	}

	/**
	 * Highest-priority matching deal with product-level discount enabled.
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $context Extra context.
	 * @return array<string, mixed>|null
	 */
	public static function get_deal_for_product( $product_id, $context = array() ) {
		return self::get_discount_deal_for_product( $product_id, $context );
	}

	/**
	 * Highest-priority active deal for a product regardless of runtime status.
	 * Returns the first active deal matching product rules (scheduled, running, or finished).
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $context    Extra context.
	 * @return array<string, mixed>|null
	 */
	public static function get_any_matched_deal_for_product( $product_id, $context = array() ) {
		$product_id                 = absint( $product_id );
		$context['product_id']      = $product_id;
		$context['display_context'] = $context['display_context'] ?? 'exclude_cart';
		$context['locale']          = $context['locale'] ?? self::get_current_locale( $context );

		$candidates = self::get_active_candidates();
		$locale     = $context['locale'] ? self::get_current_locale( $context ) : null;

		foreach ( $candidates as $candidate ) {
			$candidate = self::prepare_deal_for_runtime( $candidate, $locale );
			if ( null === $candidate ) {
				continue;
			}

			if ( ! WPEXT_Dealpulse_Schedule_Type_Registry::matches_display_context( $candidate, $context ) ) {
				continue;
			}

			$rules = isset( $candidate['rules'] ) && is_array( $candidate['rules'] ) ? $candidate['rules'] : array();
			// match_groups() evaluates every group (incl. product rules) with this product context.
			if ( ! WPEXT_Dealpulse_Rule_Engine::match_groups( $rules, $context ) ) {
				continue;
			}

			$candidate['active_window']  = WPEXT_Dealpulse_Schedule_Resolver::get_active_window( $candidate );
			$candidate['occurrence_key'] = WPEXT_Dealpulse_Schedule_Resolver::get_occurrence_key( $candidate );

			return $candidate;
		}

		return null;
	}

	/**
	 * Summary.
	 * @return void
	 */
	public static function flush_cache() {
		self::$running_cache           = array();
		self::$running_cache_pending   = array();
		self::$resolve_depth           = 0;
		self::$active_candidates_cache = null;
		self::$merged_settings_cache   = array();
		self::$matched_product_cache   = array();
		self::$discount_product_cache  = array();

		if ( class_exists( 'WPEXT_Dealpulse_Discount_Module' ) ) {
			WPEXT_Dealpulse_Discount_Module::flush_product_cache();
		}

		if ( class_exists( 'WPEXT_Dealpulse_Inventory_Module' ) ) {
			WPEXT_Dealpulse_Inventory_Module::flush_stock_context_cache();
		}
	}

	/**
	 * Cache key from rule-relevant context (product id, locale, no-product flag).
	 *
	 * @param array<string, mixed> $context Runtime context.
	 * @return string
	 */
	private static function get_cache_key( $context ) {
		$product_id = WPEXT_Dealpulse_Rule_Helpers::get_product_id_from_context( $context );
		$allow      = ! empty( $context['allow_no_product'] ) ? '1' : '0';
		$locale     = ! empty( $context['locale'] ) ? (string) $context['locale'] : '';
		$display    = ! empty( $context['display_context'] ) ? (string) $context['display_context'] : '';
		$page       = ! empty( $context['page'] ) ? sanitize_key( (string) $context['page'] ) : '';
		$cart_sig   = self::get_cart_signature( $context );

		return md5( $product_id . '|' . $allow . '|' . $locale . '|' . $display . '|' . $page . '|' . $cart_sig );
	}

	/**
	 * Fingerprint cart contents for cache busting when line items change.
	 *
	 * @param array<string, mixed> $context Runtime context.
	 * @return string
	 */
	private static function get_cart_signature( $context ) {
		$cart = null;
		if ( ! empty( $context['cart'] ) && $context['cart'] instanceof WC_Cart ) {
			$cart = $context['cart'];
		} elseif ( function_exists( 'WC' ) && WC()->cart ) {
			$cart = WC()->cart;
		}

		if ( ! $cart ) {
			return '';
		}

		$parts = array();
		foreach ( $cart->get_cart() as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$variation_id = isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0;
			$product_id   = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
			$id           = $variation_id > 0 ? $variation_id : $product_id;
			$qty          = isset( $item['quantity'] ) ? max( 0, (int) $item['quantity'] ) : 0;

			if ( $id > 0 ) {
				$parts[] = $id . 'x' . $qty;
			}
		}

		sort( $parts );

		return implode( ',', $parts );
	}

	/**
	 * Resolve storefront locale from context or multilingual plugins.
	 *
	 * @param array<string, mixed> $context Runtime context.
	 * @return string|null
	 */
	private static function get_current_locale( $context ) {
		if ( ! empty( $context['locale'] ) ) {
			return WPEXT_Dealpulse_Locale_Registry::resolve_locale( $context['locale'] );
		}

		$locale = WPEXT_Dealpulse_Locale_Registry::get_default_locale();

		/**
		 * Filter current storefront locale for deal content.
		 *
		 * @param string               $locale  Locale code.
		 * @param array<string, mixed> $context Context.
		 */
		$locale = apply_filters( 'wpext_dealpulse_current_locale', $locale, $context );

		if ( ! WPEXT_Dealpulse_Locale_Registry::is_multilingual_enabled() ) {
			return null;
		}

		return WPEXT_Dealpulse_Locale_Registry::resolve_locale( $locale );
	}
}
