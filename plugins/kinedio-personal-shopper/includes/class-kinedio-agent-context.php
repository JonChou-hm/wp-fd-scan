<?php
/**
 * Mutable state for a single agent turn (last search, etc.).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Agent_Context
 */
class Kinedio_Agent_Context {

	/**
	 * Last search_catalog JSON result (used for server-side card hydration).
	 *
	 * @var array|null
	 */
	public $last_search_catalog = null;

	/**
	 * Last get_product_recommendations JSON result (used for server-side card hydration).
	 *
	 * @var array|null
	 */
	public $last_product_recommendations = null;

	/**
	 * When true, skip automatic card hydration from last_search_catalog this turn.
	 * Set when get_product_recommendations returns ask_clarification after search_catalog
	 * was used to identify a source product (lookup), not to browse complements.
	 *
	 * @var bool
	 */
	private $suppress_search_catalog_card_fallback = false;

	/**
	 * Last search_catalog input in this turn (used for store archive links).
	 *
	 * @var array|null
	 */
	public $last_catalog_search_input = null;

	/**
	 * Product IDs allowed for cards (keys = integer id, value true), populated by search_catalog and get_product_recommendations this turn.
	 *
	 * @var array<int,bool>
	 */
	public $allowed_card_product_ids = array();

	/**
	 * Variable parent IDs touched by resolve_variation this HTTP turn (card auto-fill when the model omits card_product_ids).
	 *
	 * @var array<int,bool>
	 */
	private $resolve_variation_parent_ids_this_turn = array();

	/**
	 * Structured reply from finalize_shop_reply (text + card ordering), when used.
	 *
	 * @var array{text:string,card_ids:int[],card_link_attributes?:array<int,array<string,string>>}|null
	 */
	public $finalize_reply = null;

	/**
	 * For each variable parent ID: latest pa_* taxonomy → term slug map from resolve_variation this turn.
	 * Includes partial selections when matched=false. Used for card PDP links when card_link_attributes is omitted.
	 *
	 * @var array<int, array<string, string>>
	 */
	public $resolved_variation_link_by_parent_id = array();

	/**
	 * For each variable parent: last variation_id from a successful resolve_variation (keeps price/card aligned with the tool).
	 *
	 * @var array<int, int>
	 */
	public $resolved_variation_id_by_parent_id = array();

	/**
	 * Current turn user message (base-sanitized raw text).
	 *
	 * @var string
	 */
	private $turn_user_message = '';

	/**
	 * Raw turn history (user/assistant) used by authorization checks.
	 *
	 * @var array
	 */
	private $turn_history = array();

	/**
	 * Last catalog search in this turn (pagination / total results).
	 *
	 * @var array|null
	 */
	private $last_catalog_snapshot = null;

	/**
	 * True when last_catalog_snapshot has been restored from the previous HTTP response (cross-message continuity).
	 *
	 * @var bool
	 */
	private $catalog_session_from_prior_turn = false;

	/**
	 * Search catalog filter signature (JSON without cursor) for which allowed_card_product_ids accumulates across pages.
	 *
	 * @var string|null
	 */
	private $allowed_card_merge_signature = null;

	/**
	 * Variable-product schema keyed by product ID (preserved across HTTP requests via client round-trip).
	 * decision_unlocked=true when the shopper has focused on a variable product (resolve_variation, or
	 * get_product_details for simple products). Used for variable inline "Add to cart" on cards; simple
	 * products are addable on browse cards without this flag.
	 *
	 * @var array<int,array{id:int,name:string,type:string,variation_dimensions?:array,decision_unlocked?:bool}>
	 */
	private $products_in_context = array();

	/**
	 * Insertion order for LRU eviction (product IDs).
	 *
	 * @var array<int,int>
	 */
	private $products_context_order = array();

	/**
	 * Max products kept in cross-message context.
	 */
	private const PRODUCTS_CONTEXT_MAX = 8;

	/**
	 * Products added to the cart via storefront card "Add to cart" buttons across this chat session.
	 * Round-tripped through the client so the agent knows they are already in the cart without calling get_cart.
	 *
	 * @var array<int,array{product_id:int,variation_id:int,quantity:int}>
	 */
	private $recently_added_via_ui = array();

	/**
	 * Insertion order for LRU eviction (product IDs).
	 *
	 * @var array<int,int>
	 */
	private $recently_added_order = array();

	/**
	 * Max entries kept in recently_added_via_ui.
	 */
	private const RECENTLY_ADDED_MAX = 10;

	/**
	 * True after a successful get_cart in the current HTTP turn.
	 *
	 * @var bool
	 */
	private $get_cart_called_this_turn = false;

	/**
	 * Cart snapshot awaiting shopper confirmation for clear_cart (cross-turn).
	 *
	 * @var array{item_count:int,line_names:array<int,string>}|null
	 */
	private $clear_cart_confirmation_pending = null;

	/**
	 * Product awaiting shopper confirmation for add_to_cart (cross-turn).
	 *
	 * @var array{product_id:int,variation_id:int,product_name:string}|null
	 */
	private $add_to_cart_confirmation_pending = null;

	/**
	 * Free-text search_catalog queries that returned zero matches in this HTTP turn.
	 *
	 * @var array<int,string>
	 */
	private $turn_failed_catalog_text_queries = array();

	/**
	 * Active browse-fallback state after structured filter browse following a failed text query.
	 *
	 * @var array{failed_query:string,filter_scope:array<string,mixed>,framing_required:bool,listing_mode:string}|null
	 */
	private $browse_fallback_state = null;

	/**
	 * Add ids from a search result (whitelist for finalize_shop_reply).
	 *
	 * @param array<int> $ids Product IDs.
	 * @return void
	 */
	public function merge_allowed_card_ids( array $ids ) {
		foreach ( $ids as $id ) {
			$id = absint( $id );
			if ( $id <= 0 ) {
				continue;
			}
			// Defense in depth: never whitelist a product that is not eligible to be surfaced to the
			// assistant (e.g. "hidden" visibility), so finalize_shop_reply cannot accept a card the
			// payload builder would then silently drop.
			$product = wc_get_product( $id );
			if ( ! Kinedio_Catalog_Visibility::is_product_eligible_for_chat( $product, $id ) ) {
				continue;
			}
			$this->allowed_card_product_ids[ $id ] = true;
		}
	}

	/**
	 * Whether finalize_shop_reply may show a card for this parent product ID.
	 *
	 * @param int $product_id Parent product ID.
	 * @return bool
	 */
	public function is_card_product_id_allowed( $product_id ) {
		$id = absint( $product_id );
		if ( $id <= 0 ) {
			return false;
		}
		if ( ! empty( $this->allowed_card_product_ids[ $id ] ) ) {
			return true;
		}
		// Cross-message continuity: IDs round-tripped via products_context were validated in a prior turn.
		return isset( $this->products_in_context[ $id ] ) && ! empty( $this->products_in_context[ $id ]['id'] );
	}

	/**
	 * Record that resolve_variation ran for a variable parent this turn.
	 *
	 * @param int $parent_product_id Variable parent product ID.
	 * @return void
	 */
	public function note_resolve_variation_for_product( $parent_product_id ) {
		$id = absint( $parent_product_id );
		if ( $id <= 0 ) {
			return;
		}
		$this->resolve_variation_parent_ids_this_turn[ $id ] = true;
	}

	/**
	 * Parent product IDs resolve_variation touched this HTTP turn (insertion order).
	 *
	 * @return array<int,int>
	 */
	public function get_resolve_variation_parent_ids_this_turn() {
		return array_map( 'absint', array_keys( $this->resolve_variation_parent_ids_this_turn ) );
	}

	/**
	 * Variable parent IDs with a successful resolve_variation (matched=true) in this HTTP turn.
	 *
	 * @return array<int,int>
	 */
	public function get_matched_resolve_variation_parent_ids_this_turn() {
		$out = array();
		foreach ( $this->get_resolve_variation_parent_ids_this_turn() as $pid ) {
			if ( ! empty( $this->resolved_variation_id_by_parent_id[ $pid ] ) ) {
				$out[] = $pid;
			}
		}
		return $out;
	}

	/**
	 * Skip search_catalog card fallback after recommendations asked for clarification post-lookup.
	 *
	 * @return void
	 */
	public function mark_suppress_search_catalog_card_fallback() {
		$this->suppress_search_catalog_card_fallback = true;
	}

	/**
	 * Whether last_search_catalog must not auto-hydrate storefront cards this turn.
	 *
	 * @return bool
	 */
	public function should_suppress_search_catalog_card_fallback() {
		return $this->suppress_search_catalog_card_fallback;
	}

	/**
	 * Card whitelist from search_catalog: merge across pages when filters match; reset when filters change.
	 *
	 * @param array<int> $ids           Product IDs from the current page.
	 * @param string     $filters_json  Same format as the snapshot (input without cursor, ksort, json_encode).
	 * @return void
	 */
	public function merge_allowed_card_ids_for_search( array $ids, $filters_json ) {
		$sig = is_string( $filters_json ) ? $filters_json : '';
		if ( $this->allowed_card_merge_signature !== $sig ) {
			$this->allowed_card_product_ids     = array();
			$this->allowed_card_merge_signature = $sig;
		}
		$this->merge_allowed_card_ids( $ids );
	}

	/**
	 * Record attributes for the variation permalink after resolve_variation (replaces prior map for this parent).
	 *
	 * @param int                  $parent_product_id          Variable parent product ID.
	 * @param array<string,string> $taxonomy_slug_to_term_slug E.g. pa_size => 39, pa_color => white.
	 * @return void
	 */
	public function remember_resolved_variation_link_attributes( $parent_product_id, array $taxonomy_slug_to_term_slug ) {
		$parent_product_id = absint( $parent_product_id );
		if ( $parent_product_id <= 0 ) {
			return;
		}
		$clean = self::sanitize_resolved_variation_attributes( $taxonomy_slug_to_term_slug );
		if ( empty( $clean ) ) {
			return;
		}
		$this->resolved_variation_link_by_parent_id[ $parent_product_id ] = $clean;
		$this->sync_variation_link_attributes_to_products_context( $parent_product_id );
	}

	/**
	 * Merge known attribute slugs for card PDP links (partial resolve_variation selections).
	 *
	 * @param int                  $parent_product_id          Variable parent product ID.
	 * @param array<string,string> $taxonomy_slug_to_term_slug E.g. pa_size => m.
	 * @return void
	 */
	public function merge_variation_link_attributes( $parent_product_id, array $taxonomy_slug_to_term_slug ) {
		$parent_product_id = absint( $parent_product_id );
		if ( $parent_product_id <= 0 ) {
			return;
		}
		$clean = self::sanitize_resolved_variation_attributes( $taxonomy_slug_to_term_slug );
		if ( empty( $clean ) ) {
			return;
		}
		$existing = array();
		if ( ! empty( $this->resolved_variation_link_by_parent_id[ $parent_product_id ] ) && is_array( $this->resolved_variation_link_by_parent_id[ $parent_product_id ] ) ) {
			$existing = $this->resolved_variation_link_by_parent_id[ $parent_product_id ];
		}
		$this->resolved_variation_link_by_parent_id[ $parent_product_id ] = array_merge( $existing, $clean );
		$this->sync_variation_link_attributes_to_products_context( $parent_product_id );
	}

	/**
	 * Copy turn-level variation link attributes into cross-message products_in_context when present.
	 *
	 * @param int $parent_product_id Variable parent product ID.
	 * @return void
	 */
	private function sync_variation_link_attributes_to_products_context( $parent_product_id ) {
		$parent = absint( $parent_product_id );
		if ( $parent <= 0 || ! isset( $this->products_in_context[ $parent ] ) ) {
			return;
		}
		if ( empty( $this->resolved_variation_link_by_parent_id[ $parent ] ) || ! is_array( $this->resolved_variation_link_by_parent_id[ $parent ] ) ) {
			return;
		}
		$this->products_in_context[ $parent ]['resolved_variation_attributes'] = self::sanitize_resolved_variation_attributes(
			$this->resolved_variation_link_by_parent_id[ $parent ]
		);
	}

	/**
	 * Record the resolved variation_id (last write wins per parent within the turn).
	 *
	 * @param int $parent_product_id Variable product ID.
	 * @param int $variation_id      Variation ID.
	 * @return void
	 */
	public function remember_resolved_variation_id( $parent_product_id, $variation_id ) {
		$parent = absint( $parent_product_id );
		$vid    = absint( $variation_id );
		if ( $parent <= 0 || $vid <= 0 ) {
			return;
		}
		$this->resolved_variation_id_by_parent_id[ $parent ] = $vid;
	}

	/**
	 * Store the input for the current turn.
	 *
	 * @param string $user_message Current user message.
	 * @param array  $history      History received from the UI.
	 * @return void
	 */
	public function set_turn_input( $user_message, array $history ) {
		$this->turn_user_message = is_string( $user_message ) ? $user_message : '';
		$this->turn_history      = $history;
	}

	/**
	 * Current turn user message.
	 *
	 * @return string
	 */
	public function get_user_message() {
		return $this->turn_user_message;
	}

	/**
	 * History available for the turn.
	 *
	 * @return array
	 */
	public function get_history() {
		return is_array( $this->turn_history ) ? $this->turn_history : array();
	}

	/**
	 * Mark that get_cart succeeded in this HTTP turn.
	 *
	 * @return void
	 */
	public function mark_get_cart_called_this_turn() {
		$this->get_cart_called_this_turn = true;
	}

	/**
	 * Whether get_cart was called during this HTTP turn.
	 *
	 * @return bool
	 */
	public function was_get_cart_called_this_turn() {
		return $this->get_cart_called_this_turn;
	}

	/**
	 * Update pending clear_cart confirmation from tool trace + shopper-visible reply.
	 *
	 * @param array<int,array<string,mixed>> $tool_trace           Agent loop tool trace.
	 * @param string                         $shopper_visible_text Final reply text.
	 * @return void
	 */
	public function refresh_clear_cart_confirmation_pending( array $tool_trace, $shopper_visible_text ) {
		$auth    = new Kinedio_Cart_Authorization();
		$pending = $auth->derive_clear_cart_confirmation_pending(
			$this->get_user_message(),
			$tool_trace,
			$shopper_visible_text
		);
		if ( null !== $pending ) {
			$this->clear_cart_confirmation_pending = $pending;
			return;
		}

		foreach ( $tool_trace as $step ) {
			if ( ! is_array( $step ) || 'get_cart' !== ( $step['tool'] ?? '' ) ) {
				continue;
			}
			$result = isset( $step['result'] ) && is_array( $step['result'] ) ? $step['result'] : array();
			if ( ! empty( $result['ok'] ) && empty( $result['item_count'] ) ) {
				$this->clear_clear_cart_confirmation_pending();
				return;
			}
		}
	}

	/**
	 * Whether a clear-cart confirmation snapshot is pending.
	 *
	 * @return bool
	 */
	public function has_clear_cart_confirmation_pending() {
		return is_array( $this->clear_cart_confirmation_pending )
			&& ! empty( $this->clear_cart_confirmation_pending['item_count'] );
	}

	/**
	 * True when the live cart still matches the pending clear snapshot.
	 *
	 * @return bool
	 */
	public function clear_cart_pending_matches_current_cart() {
		if ( ! $this->has_clear_cart_confirmation_pending() ) {
			return false;
		}
		$live = Kinedio_Cart_Authorization::build_live_cart_snapshot();
		return Kinedio_Cart_Authorization::cart_snapshots_match( $this->clear_cart_confirmation_pending, $live );
	}

	/**
	 * Clears the pending clear-cart confirmation for this turn.
	 *
	 * @return void
	 */
	public function clear_clear_cart_confirmation_pending() {
		$this->clear_cart_confirmation_pending = null;
	}

	/**
	 * Update pending add_to_cart confirmation from tool trace + shopper-visible reply.
	 *
	 * @param array<int,array<string,mixed>> $tool_trace           Agent loop tool trace.
	 * @param string                         $shopper_visible_text Final reply text.
	 * @return void
	 */
	public function refresh_add_to_cart_confirmation_pending( array $tool_trace, $shopper_visible_text ) {
		$auth    = new Kinedio_Cart_Authorization();
		$pending = $auth->derive_add_to_cart_confirmation_pending( $tool_trace, $shopper_visible_text, $this );
		if ( null !== $pending ) {
			$this->add_to_cart_confirmation_pending = $pending;
			return;
		}

		foreach ( $tool_trace as $step ) {
			if ( ! is_array( $step ) || 'add_to_cart' !== ( $step['tool'] ?? '' ) ) {
				continue;
			}
			$result = isset( $step['result'] ) && is_array( $step['result'] ) ? $step['result'] : array();
			if ( ! empty( $result['ok'] ) ) {
				$this->clear_add_to_cart_confirmation_pending();
				return;
			}
		}
	}

	/**
	 * Whether an add-to-cart confirmation snapshot is pending.
	 *
	 * @return bool
	 */
	public function has_add_to_cart_confirmation_pending() {
		return is_array( $this->add_to_cart_confirmation_pending )
			&& ! empty( $this->add_to_cart_confirmation_pending['product_id'] );
	}

	/**
	 * Whether the pending add-to-cart snapshot matches tool input.
	 *
	 * @param array $input add_to_cart tool input.
	 * @return bool
	 */
	public function add_to_cart_pending_matches_input( array $input ) {
		if ( ! $this->has_add_to_cart_confirmation_pending() ) {
			return false;
		}
		$pid = isset( $input['product_id'] ) ? absint( $input['product_id'] ) : 0;
		return $pid > 0 && (int) $this->add_to_cart_confirmation_pending['product_id'] === $pid;
	}

	/**
	 * Return the pending add-to-cart confirmation snapshot, if any.
	 *
	 * @return array{product_id:int,variation_id:int,product_name:string}|null
	 */
	public function get_add_to_cart_confirmation_pending() {
		return $this->has_add_to_cart_confirmation_pending()
			? $this->add_to_cart_confirmation_pending
			: null;
	}

	/**
	 * Clears the pending add-to-cart confirmation for this turn.
	 *
	 * @return void
	 */
	public function clear_add_to_cart_confirmation_pending() {
		$this->add_to_cart_confirmation_pending = null;
	}

	/**
	 * Product id + name rows from cross-message context (insertion order).
	 *
	 * @return array<int,array{id:int,name:string}>
	 */
	public function get_products_in_context_names() {
		$rows = array();
		foreach ( $this->products_context_order as $id ) {
			$id = (int) $id;
			if ( $id <= 0 || empty( $this->products_in_context[ $id ]['name'] ) ) {
				continue;
			}
			$rows[] = array(
				'id'   => $id,
				'name' => (string) $this->products_in_context[ $id ]['name'],
			);
		}
		return $rows;
	}

	/**
	 * Best-effort variation ID for add_to_cart when the model passes a bogus variation_id.
	 *
	 * @param int $product_id Parent product ID.
	 * @return int 0 when unknown.
	 */
	public function guess_variation_id_for_product( $product_id ) {
		$pid = absint( $product_id );
		if ( $pid <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return 0;
		}

		$resolved = $this->get_resolved_variation_id_for_product( $pid );
		if ( $resolved > 0 ) {
			return $resolved;
		}

		$attrs = $this->get_resolved_variation_link_attributes_for_product( $pid );
		if ( empty( $attrs ) ) {
			$attrs = $this->flatten_search_attributes_for_product( $pid );
		}
		if ( empty( $attrs ) ) {
			return 0;
		}

		return self::match_variation_id_from_attributes( $pid, $attrs );
	}

	/**
	 * Resolve a variation ID from parent product ID and attribute slugs.
	 *
	 * @param int                  $product_id Parent product ID.
	 * @param array<string,string> $attrs      Taxonomy => slug.
	 * @return int
	 */
	public static function match_variation_id_from_attributes( $product_id, array $attrs ) {
		$pid = absint( $product_id );
		if ( $pid <= 0 || empty( $attrs ) || ! function_exists( 'wc_get_product' ) ) {
			return 0;
		}
		$parent = wc_get_product( $pid );
		if ( ! $parent || ! $parent->is_type( 'variable' ) ) {
			return 0;
		}

		if ( class_exists( 'Kinedio_Product_Card_Url' ) ) {
			$attrs = Kinedio_Product_Card_Url::filter_requested_for_product( $pid, $attrs );
		}
		if ( empty( $attrs ) ) {
			return 0;
		}

		$attr_in = array();
		foreach ( $attrs as $tax => $slug ) {
			$tax  = sanitize_key( (string) $tax );
			$slug = sanitize_title( (string) $slug );
			if ( '' === $tax || '' === $slug ) {
				continue;
			}
			$key             = 0 === strpos( $tax, 'pa_' ) ? 'attribute_' . $tax : 'attribute_pa_' . $tax;
			$attr_in[ $key ] = $slug;
		}
		if ( empty( $attr_in ) ) {
			return 0;
		}

		$data_store = WC_Data_Store::load( 'product' );
		$var_id     = $data_store->find_matching_product_variation( $parent, $attr_in );
		return ( is_numeric( $var_id ) && (int) $var_id > 0 ) ? (int) $var_id : 0;
	}

	/**
	 * First search_catalog attribute slug per taxonomy, filtered for one product.
	 *
	 * @param int $product_id Parent product ID.
	 * @return array<string,string>
	 */
	private function flatten_search_attributes_for_product( $product_id ) {
		return self::flatten_catalog_search_input_for_product( $this->last_catalog_search_input, $product_id );
	}

	/**
	 * Flatten search_catalog attribute slugs for one product.
	 *
	 * @param array|null $search_input search_catalog input snapshot.
	 * @param int        $product_id   Parent product ID.
	 * @return array<string,string>
	 */
	public static function flatten_catalog_search_input_for_product( $search_input, $product_id ) {
		if ( empty( $search_input['attributes'] ) || ! is_array( $search_input['attributes'] ) ) {
			return array();
		}
		$flat = array();
		foreach ( $search_input['attributes'] as $tax => $terms ) {
			$tax = sanitize_key( (string) $tax );
			if ( '' === $tax ) {
				continue;
			}
			foreach ( (array) $terms as $t ) {
				$s = sanitize_title( (string) $t );
				if ( '' !== $s ) {
					$flat[ $tax ] = $s;
					break;
				}
			}
		}
		if ( empty( $flat ) ) {
			return array();
		}
		if ( class_exists( 'Kinedio_Product_Card_Url' ) ) {
			return Kinedio_Product_Card_Url::filter_requested_for_product( absint( $product_id ), $flat );
		}
		return $flat;
	}

	/**
	 * Public accessor for add_to_cart attribute fallback slugs.
	 *
	 * @param int $product_id Parent product ID.
	 * @return array<string,string>
	 */
	public function get_catalog_search_attributes_for_product( $product_id ) {
		return $this->flatten_search_attributes_for_product( $product_id );
	}

	/**
	 * Cached total_found for the same canonical filter set (pagination page 2+).
	 *
	 * @param string $filters_json Canonical search_catalog arguments without cursor.
	 * @return int|null Null when no matching snapshot.
	 */
	public function get_catalog_total_for_filters( $filters_json ) {
		if ( empty( $this->last_catalog_snapshot ) || ! is_array( $this->last_catalog_snapshot ) ) {
			return null;
		}
		$s = $this->last_catalog_snapshot;
		if ( empty( $s['filters_json'] ) || ! is_string( $s['filters_json'] ) ) {
			return null;
		}
		if ( $s['filters_json'] !== (string) $filters_json ) {
			return null;
		}
		$total = isset( $s['total_found'] ) ? (int) $s['total_found'] : 0;
		return $total > 0 ? $total : null;
	}

	/**
	 * Cached text search mode for pagination (exact vs term_groups OR fallback).
	 *
	 * @param string $filters_json Canonical search_catalog arguments without cursor.
	 * @return string|null exact, term_groups, none, or null when unknown.
	 */
	public function get_catalog_text_search_mode_for_filters( $filters_json ) {
		if ( empty( $this->last_catalog_snapshot ) || ! is_array( $this->last_catalog_snapshot ) ) {
			return null;
		}
		$s = $this->last_catalog_snapshot;
		if ( empty( $s['filters_json'] ) || ! is_string( $s['filters_json'] ) ) {
			return null;
		}
		if ( $s['filters_json'] !== (string) $filters_json ) {
			return null;
		}
		if ( empty( $s['text_search_mode'] ) || ! is_string( $s['text_search_mode'] ) ) {
			return null;
		}
		$mode = $s['text_search_mode'];
		return in_array( $mode, array( 'exact', 'term_groups', 'none' ), true ) ? $mode : null;
	}

	/**
	 * Update after search_catalog (overwrites the previous snapshot within the same turn).
	 *
	 * @param array $snapshot Pagination-compatible data.
	 * @return void
	 */
	public function set_last_catalog_snapshot( array $snapshot ) {
		if ( ! empty( $snapshot['has_more'] ) ) {
			$nc = isset( $snapshot['next_cursor'] ) && is_string( $snapshot['next_cursor'] ) ? trim( $snapshot['next_cursor'] ) : '';
			if ( '' === $nc ) {
				$snapshot['has_more']    = false;
				$snapshot['next_cursor'] = '';
			}
		}
		$this->last_catalog_snapshot           = $snapshot;
		$this->catalog_session_from_prior_turn = false;
	}

	/**
	 * Restore catalog state from the previous chat message (same browser), enabling pagination across AJAX requests.
	 *
	 * @param array<string,mixed> $data Client payload { v, snapshot }.
	 * @return void
	 */
	public function hydrate_catalog_session_from_client( array $data ) {
		if ( empty( $data['v'] ) || 1 !== (int) $data['v'] ) {
			return;
		}
		if ( empty( $data['snapshot'] ) || ! is_array( $data['snapshot'] ) ) {
			return;
		}
		$snap = $data['snapshot'];
		if ( empty( $snap['filters_json'] ) || ! is_string( $snap['filters_json'] ) ) {
			return;
		}
		$decoded = json_decode( $snap['filters_json'], true );
		if ( ! is_array( $decoded ) ) {
			return;
		}
		$this->last_catalog_search_input = $decoded;
		$has_more                        = ! empty( $snap['has_more'] );
		$next_cursor                     = isset( $snap['next_cursor'] ) && is_string( $snap['next_cursor'] ) ? trim( $snap['next_cursor'] ) : '';
		if ( $has_more && '' === $next_cursor ) {
			$has_more = false;
		}
		$this->last_catalog_snapshot           = array(
			'returned'         => isset( $snap['returned'] ) ? (int) $snap['returned'] : 0,
			'total_found'      => isset( $snap['total_found'] ) ? (int) $snap['total_found'] : 0,
			'limit'            => isset( $snap['limit'] ) ? (int) $snap['limit'] : 0,
			'has_more'         => $has_more,
			'next_cursor'      => $next_cursor,
			'filters_json'     => $snap['filters_json'],
			'text_search_mode' => isset( $snap['text_search_mode'] ) && is_string( $snap['text_search_mode'] ) ? $snap['text_search_mode'] : '',
		);
		$this->catalog_session_from_prior_turn = true;
	}

	/**
	 * State to send back to the browser to maintain catalog continuity across messages.
	 *
	 * @return array<string,mixed>|null
	 */
	public function export_catalog_session_for_client() {
		if ( empty( $this->last_catalog_snapshot ) || ! is_array( $this->last_catalog_snapshot ) ) {
			return null;
		}
		$s = $this->last_catalog_snapshot;
		if ( empty( $s['filters_json'] ) || ! is_string( $s['filters_json'] ) ) {
			return null;
		}
		return array(
			'v'        => 1,
			'snapshot' => $s,
		);
	}

	/**
	 * Record a failed free-text catalog query in this HTTP turn.
	 *
	 * @param string $query Sanitized query string.
	 * @return void
	 */
	public function record_failed_catalog_text_query( $query ) {
		$query = trim( (string) $query );
		if ( '' === $query ) {
			return;
		}
		if ( ! in_array( $query, $this->turn_failed_catalog_text_queries, true ) ) {
			$this->turn_failed_catalog_text_queries[] = $query;
		}
	}

	/**
	 * Failed free-text queries in this HTTP turn.
	 *
	 * @return array<int,string>
	 */
	public function get_turn_failed_catalog_text_queries() {
		return $this->turn_failed_catalog_text_queries;
	}

	/**
	 * Store browse-fallback state for the current turn.
	 *
	 * @param array{failed_query:string,filter_scope:array<string,mixed>,framing_required:bool,listing_mode:string} $state Browse fallback state.
	 * @return void
	 */
	public function set_browse_fallback_state( array $state ) {
		$this->browse_fallback_state = $state;
	}

	/**
	 * Return browse-fallback state for the current turn.
	 *
	 * @return array{failed_query:string,filter_scope:array<string,mixed>,framing_required:bool,listing_mode:string}|null
	 */
	public function get_browse_fallback_state() {
		return is_array( $this->browse_fallback_state ) ? $this->browse_fallback_state : null;
	}

	/**
	 * Whether browse-fallback framing is required for this turn.
	 *
	 * @return bool
	 */
	public function is_browse_fallback_active() {
		return is_array( $this->browse_fallback_state ) && ! empty( $this->browse_fallback_state['framing_required'] );
	}

	/**
	 * Clear browse-fallback state for the current turn.
	 *
	 * @return void
	 */
	public function clear_browse_fallback_state() {
		$this->browse_fallback_state = null;
	}

	/**
	 * Text block for the system session message (non-cached): browse-fallback framing reminder.
	 *
	 * @return string
	 */
	public function format_browse_fallback_session_extension() {
		return Kinedio_Catalog_Listing_Metadata::format_session_extension( $this );
	}

	/**
	 * Text block for the system session message (non-cached): pagination and result partiality.
	 *
	 * @return string
	 */
	public function format_catalog_session_extension() {
		if ( empty( $this->last_catalog_snapshot ) || ! is_array( $this->last_catalog_snapshot ) ) {
			return '';
		}
		$s = $this->last_catalog_snapshot;

		$returned    = isset( $s['returned'] ) ? (int) $s['returned'] : 0;
		$total_found = isset( $s['total_found'] ) ? (int) $s['total_found'] : 0;
		$limit       = isset( $s['limit'] ) ? (int) $s['limit'] : 0;
		$has_more    = ! empty( $s['has_more'] );
		$next_cursor = isset( $s['next_cursor'] ) && is_string( $s['next_cursor'] ) ? $s['next_cursor'] : '';
		$partial     = $total_found > $returned;

		$lines = array();
		if ( $this->catalog_session_from_prior_turn ) {
			$lines[] = 'LAST_CATALOG_SEARCH (from the previous shopper message / HTTP request — same search session as before; NOT a new search until you change filters):';
		} else {
			$lines[] = 'LAST_CATALOG_SEARCH (this HTTP request, most recent search_catalog):';
		}
		$lines[] = '- returned (products in this page): ' . $returned;
		$lines[] = '- total_found (all matching products): ' . $total_found;
		$lines[] = '- page_size_limit: ' . $limit;
		$lines[] = '- partial_listing: ' . ( $partial ? 'yes — the shopper sees only this page of results; more may exist.' : 'no — this page lists all matches (or zero).' );
		if ( $has_more && '' !== $next_cursor ) {
			$lines[] = '- pagination: more results exist for THIS exact filter set. To load the next page, call search_catalog with ONLY these changes: set cursor to "' . $next_cursor . '"; keep every other argument identical to filters_echo (same category_slugs, tag_slugs, attributes, query, search_term_groups, sort, limit). Do not add or remove filters.';
		}
		if ( ! empty( $s['filters_json'] ) && is_string( $s['filters_json'] ) ) {
			$lines[] = '- filters_echo (canonical search_catalog arguments without cursor — copy verbatim, then add cursor for next page): ' . $s['filters_json'];
		}
		$lines[] = '- PAGINATION_RULE: If the user asks for "more", "next", "the rest", "the fourth (nth) item", or similar, you MUST paginate: call search_catalog using filters_echo + cursor only. Starting a new search with different filters will change total_found and break continuity — forbidden unless the user explicitly changes what they are looking for.';
		if ( $partial ) {
			if ( (bool) get_option( 'kinedio_catalog_only_mode', false ) ) {
				$lines[] = 'When presenting products (CATALOG_ONLY_MODE): state that these are some of the current search results. Close informatively — invite the shopper to name a title for more detail in chat (then call get_product_details), open a product card link for fuller product information, compare titles, or ask for more results (next page). NEVER mention where to buy, purchase channels, or offline sales unless the shopper explicitly asked. Do NOT ask which product they want to buy or which one interests them for purchase. Do not claim you listed every product unless total_found equals returned.';
			} else {
				$lines[] = 'When presenting products: state clearly that these are some of the current search results (not necessarily the whole catalog). Offer details on shown products or, if partial_listing=yes, ask whether to show more results (next page). Do not claim you listed every product in the store unless total_found equals returned.';
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Remember one product row from search_catalog or get_product_recommendations (LRU cap).
	 *
	 * @param array<string,mixed> $row Tool product row.
	 * @return void
	 */
	public function remember_product_row( array $row ) {
		if ( empty( $row['id'] ) ) {
			return;
		}
		$id = absint( $row['id'] );
		if ( $id <= 0 ) {
			return;
		}

		$type  = isset( $row['type'] ) ? sanitize_key( (string) $row['type'] ) : '';
		$entry = array(
			'id'   => $id,
			'name' => isset( $row['name'] ) ? (string) $row['name'] : '',
			'type' => $type,
		);
		if ( 'variable' === $type ) {
			$dims                          = isset( $row['variation_dimensions'] ) && is_array( $row['variation_dimensions'] )
				? $row['variation_dimensions']
				: array();
			$entry['variation_dimensions'] = $this->sanitize_variation_dimensions_for_context( $dims );
		}

		$prior_unlocked = ! empty( $this->products_in_context[ $id ]['decision_unlocked'] );
		$row_unlocked   = ! empty( $row['decision_unlocked'] );
		if ( $prior_unlocked || $row_unlocked ) {
			$entry['decision_unlocked'] = true;
		}

		if ( ! empty( $row['resolved_variation_id'] ) ) {
			$entry['resolved_variation_id'] = absint( $row['resolved_variation_id'] );
		} elseif ( ! empty( $this->products_in_context[ $id ]['resolved_variation_id'] ) ) {
			$entry['resolved_variation_id'] = absint( $this->products_in_context[ $id ]['resolved_variation_id'] );
		}

		// Concrete attribute slugs chosen for the resolved variation (taxonomy => term slug), round-tripped
		// so the inline card add-to-cart can supply them for "Any" variations on a later HTTP request.
		if ( ! empty( $row['resolved_variation_attributes'] ) && is_array( $row['resolved_variation_attributes'] ) ) {
			$entry['resolved_variation_attributes'] = self::sanitize_resolved_variation_attributes( $row['resolved_variation_attributes'] );
		} elseif ( ! empty( $this->products_in_context[ $id ]['resolved_variation_attributes'] ) && is_array( $this->products_in_context[ $id ]['resolved_variation_attributes'] ) ) {
			$entry['resolved_variation_attributes'] = $this->products_in_context[ $id ]['resolved_variation_attributes'];
		}

		$this->products_in_context[ $id ] = $entry;
		$this->products_context_order     = array_values(
			array_filter(
				$this->products_context_order,
				static function ( $existing_id ) use ( $id ) {
					return (int) $existing_id !== $id;
				}
			)
		);
		$this->products_context_order[]   = $id;

		$to_evict = count( $this->products_context_order ) - self::PRODUCTS_CONTEXT_MAX;
		for ( $i = 0; $i < $to_evict; $i++ ) {
			$evict = (int) array_shift( $this->products_context_order );
			unset( $this->products_in_context[ $evict ] );
		}
	}

	/**
	 * Mark a product as decision-unlocked (the shopper has focused on it via get_product_details or resolve_variation).
	 * Persists through products_context across turns; never auto-cleared.
	 *
	 * @param int $product_id Parent product ID.
	 * @return void
	 */
	public function mark_product_decision_unlocked( $product_id ) {
		$id = absint( $product_id );
		if ( $id <= 0 ) {
			return;
		}
		if ( ! isset( $this->products_in_context[ $id ] ) ) {
			$this->products_in_context[ $id ] = array(
				'id'   => $id,
				'name' => '',
				'type' => '',
			);
			$this->products_context_order[]   = $id;
		}
		$this->products_in_context[ $id ]['decision_unlocked'] = true;
	}

	/**
	 * True when the product is unlocked for inline cart action (storefront cards).
	 *
	 * @param int $product_id Parent product ID.
	 * @return bool
	 */
	public function is_product_decision_unlocked( $product_id ) {
		$id = absint( $product_id );
		return $id > 0 && ! empty( $this->products_in_context[ $id ]['decision_unlocked'] );
	}

	/**
	 * Parent product IDs marked decision_unlocked in cross-message context (insertion order).
	 *
	 * @return array<int,int>
	 */
	public function get_decision_unlocked_product_ids() {
		$ids = array();
		foreach ( $this->products_context_order as $id ) {
			$id = (int) $id;
			if ( $id > 0 && $this->is_product_decision_unlocked( $id ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Variation ID confirmed in chat for a variable parent (from resolve_variation; round-tripped via products_context).
	 *
	 * @param int $product_id Parent product ID.
	 * @return int 0 when none stored.
	 */
	public function get_resolved_variation_id_for_product( $product_id ) {
		$id = absint( $product_id );
		if ( $id <= 0 ) {
			return 0;
		}
		if ( ! empty( $this->products_in_context[ $id ]['resolved_variation_id'] ) ) {
			return absint( $this->products_in_context[ $id ]['resolved_variation_id'] );
		}
		if ( ! empty( $this->resolved_variation_id_by_parent_id[ $id ] ) ) {
			return absint( $this->resolved_variation_id_by_parent_id[ $id ] );
		}
		return 0;
	}

	/**
	 * Taxonomy => slug map from the latest resolve_variation for this parent in the current turn.
	 *
	 * @param int $product_id Variable parent product ID.
	 * @return array<string,string>
	 */
	public function get_resolved_variation_link_attributes_for_product( $product_id ) {
		$id = absint( $product_id );
		if ( $id <= 0 ) {
			return array();
		}
		if ( ! empty( $this->resolved_variation_link_by_parent_id[ $id ] ) && is_array( $this->resolved_variation_link_by_parent_id[ $id ] ) ) {
			return $this->resolved_variation_link_by_parent_id[ $id ];
		}
		// Fresh HTTP requests (e.g. inline add-to-cart) only have the products_context round-trip.
		if ( ! empty( $this->products_in_context[ $id ]['resolved_variation_attributes'] ) && is_array( $this->products_in_context[ $id ]['resolved_variation_attributes'] ) ) {
			return $this->products_in_context[ $id ]['resolved_variation_attributes'];
		}
		return array();
	}

	/**
	 * Store the resolved variation for a variable parent in cross-message context.
	 *
	 * @param int $parent_product_id Variable parent ID.
	 * @param int $variation_id      Variation ID.
	 * @return void
	 */
	public function remember_resolved_variation_for_product( $parent_product_id, $variation_id ) {
		$parent = absint( $parent_product_id );
		$vid    = absint( $variation_id );
		if ( $parent <= 0 || $vid <= 0 ) {
			return;
		}
		$this->mark_product_decision_unlocked( $parent );
		if ( ! isset( $this->products_in_context[ $parent ] ) ) {
			return;
		}
		$this->products_in_context[ $parent ]['resolved_variation_id'] = $vid;

		// Persist the chosen attribute slugs alongside the variation id so they survive the
		// products_context round-trip (needed by inline add-to-cart for "Any" variations).
		if ( ! empty( $this->resolved_variation_link_by_parent_id[ $parent ] ) && is_array( $this->resolved_variation_link_by_parent_id[ $parent ] ) ) {
			$this->products_in_context[ $parent ]['resolved_variation_attributes'] = self::sanitize_resolved_variation_attributes( $this->resolved_variation_link_by_parent_id[ $parent ] );
		}
	}

	/**
	 * Sanitize a resolved-variation attribute map (taxonomy slug => term slug).
	 *
	 * @param mixed $map Raw map.
	 * @return array<string,string>
	 */
	private static function sanitize_resolved_variation_attributes( $map ) {
		$out = array();
		if ( ! is_array( $map ) ) {
			return $out;
		}
		foreach ( $map as $tax => $slug ) {
			$tax  = sanitize_key( (string) $tax );
			$slug = sanitize_title( (string) $slug );
			if ( '' !== $tax && '' !== $slug ) {
				$out[ $tax ] = $slug;
			}
		}
		return $out;
	}

	/**
	 * Remember multiple product rows.
	 *
	 * @param array<int,array<string,mixed>> $rows Product rows.
	 * @return void
	 */
	public function remember_product_rows( array $rows ) {
		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				$this->remember_product_row( $row );
			}
		}
	}

	/**
	 * Restore product context from the previous chat message (same browser).
	 *
	 * @param array<string,mixed> $data Client payload { v, products }.
	 * @return void
	 */
	public function hydrate_products_context_from_client( array $data ) {
		if ( empty( $data['v'] ) || 1 !== (int) $data['v'] ) {
			return;
		}
		if ( ! empty( $data['products'] ) && is_array( $data['products'] ) ) {
			foreach ( $data['products'] as $row ) {
				if ( is_array( $row ) ) {
					$this->remember_product_row( $row );
				}
			}
		}
		if ( ! empty( $data['recently_added'] ) && is_array( $data['recently_added'] ) ) {
			foreach ( $data['recently_added'] as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				$pid = isset( $entry['product_id'] ) ? absint( $entry['product_id'] ) : 0;
				$vid = isset( $entry['variation_id'] ) ? absint( $entry['variation_id'] ) : 0;
				$qty = isset( $entry['quantity'] ) ? max( 1, (int) $entry['quantity'] ) : 1;
				if ( $pid > 0 ) {
					$this->record_recently_added_via_ui( $pid, $vid, $qty );
				}
			}
		}
		if ( ! empty( $data['clear_cart_confirmation'] ) && is_array( $data['clear_cart_confirmation'] ) ) {
			$this->clear_cart_confirmation_pending = Kinedio_Cart_Authorization::sanitize_cart_snapshot(
				$data['clear_cart_confirmation']
			);
		}
		if ( ! empty( $data['add_to_cart_confirmation'] ) && is_array( $data['add_to_cart_confirmation'] ) ) {
			$this->add_to_cart_confirmation_pending = Kinedio_Cart_Authorization::sanitize_add_to_cart_pending(
				$data['add_to_cart_confirmation']
			);
		}
	}

	/**
	 * Record a product added to the cart via the storefront card "Add to cart" button.
	 *
	 * @param int $product_id   Parent product ID.
	 * @param int $variation_id Variation ID (0 for simple products).
	 * @param int $quantity     Quantity added (defaults to 1).
	 * @return void
	 */
	public function record_recently_added_via_ui( $product_id, $variation_id = 0, $quantity = 1 ) {
		$pid = absint( $product_id );
		if ( $pid <= 0 ) {
			return;
		}
		$vid = absint( $variation_id );
		$qty = max( 1, (int) $quantity );

		$this->recently_added_via_ui[ $pid ] = array(
			'product_id'   => $pid,
			'variation_id' => $vid,
			'quantity'     => $qty,
		);
		$this->recently_added_order          = array_values(
			array_filter(
				$this->recently_added_order,
				static function ( $existing_id ) use ( $pid ) {
					return (int) $existing_id !== $pid;
				}
			)
		);
		$this->recently_added_order[]        = $pid;

		$to_evict = count( $this->recently_added_order ) - self::RECENTLY_ADDED_MAX;
		for ( $i = 0; $i < $to_evict; $i++ ) {
			$evict = (int) array_shift( $this->recently_added_order );
			unset( $this->recently_added_via_ui[ $evict ] );
		}
	}

	/**
	 * Recently-added (via card UI) entries in insertion order.
	 *
	 * @return array<int,array{product_id:int,variation_id:int,quantity:int}>
	 */
	public function get_recently_added_via_ui() {
		$out = array();
		foreach ( $this->recently_added_order as $pid ) {
			$pid = (int) $pid;
			if ( $pid > 0 && isset( $this->recently_added_via_ui[ $pid ] ) ) {
				$out[] = $this->recently_added_via_ui[ $pid ];
			}
		}
		return $out;
	}

	/**
	 * State to send back to the browser (variation schema continuity across messages).
	 *
	 * @return array<string,mixed>|null
	 */
	public function export_products_context_for_client() {
		$products = array();
		foreach ( $this->products_context_order as $id ) {
			$id = (int) $id;
			if ( $id > 0 && isset( $this->products_in_context[ $id ] ) ) {
				$products[] = $this->products_in_context[ $id ];
			}
		}
		$recently = $this->get_recently_added_via_ui();

		if ( empty( $products ) && empty( $recently ) && ! $this->has_clear_cart_confirmation_pending() && ! $this->has_add_to_cart_confirmation_pending() ) {
			return null;
		}
		$out = array(
			'v'              => 1,
			'products'       => $products,
			'recently_added' => $recently,
		);
		if ( $this->has_clear_cart_confirmation_pending() ) {
			$out['clear_cart_confirmation'] = $this->clear_cart_confirmation_pending;
		}
		if ( $this->has_add_to_cart_confirmation_pending() ) {
			$out['add_to_cart_confirmation'] = $this->add_to_cart_confirmation_pending;
		}
		return $out;
	}

	/**
	 * Text block for the system session message: variable-product dimensions from recent tool results.
	 *
	 * @return string
	 */
	public function format_products_context_extension() {
		$recently = $this->get_recently_added_via_ui();

		if ( empty( $this->products_in_context ) && empty( $recently ) ) {
			return '';
		}

		$lines = array();

		if ( ! empty( $this->products_in_context ) ) {
			$lines[] = 'PRODUCTS_IN_CONTEXT (option schema from recent search_catalog / get_product_recommendations / get_product_details in this chat — preserved across HTTP requests; use when the shopper anchors a follow-up on one of these IDs or exact names without a new tool call in this turn):';

			foreach ( $this->products_context_order as $id ) {
				$id = (int) $id;
				if ( $id <= 0 || ! isset( $this->products_in_context[ $id ] ) ) {
					continue;
				}
				$p    = $this->products_in_context[ $id ];
				$name = isset( $p['name'] ) ? str_replace( '"', "'", (string) $p['name'] ) : '';
				$type = isset( $p['type'] ) ? (string) $p['type'] : '';
				$line = '- ' . $id . ' "' . $name . '" (' . $type . ')';

				if ( 'variable' === $type ) {
					$dims = isset( $p['variation_dimensions'] ) && is_array( $p['variation_dimensions'] )
						? $p['variation_dimensions']
						: array();
					if ( empty( $dims ) ) {
						$line .= ' — variation_dimensions: [] (no shopper choice required before add_to_cart)';
					} else {
						$parts = array();
						foreach ( $dims as $d ) {
							if ( ! is_array( $d ) || empty( $d['taxonomy'] ) ) {
								continue;
							}
							$tax     = sanitize_key( (string) $d['taxonomy'] );
							$count   = isset( $d['options_count'] ) ? (int) $d['options_count'] : 0;
							$parts[] = $tax . ' (' . $count . ' options)';
						}
						$line .= ' — variation_dimensions: ' . ( empty( $parts ) ? '[]' : implode( ', ', $parts ) );
					}
				}

				if ( 'variable' !== $type ) {
					$line .= ' — inline "Add to cart" on storefront cards is available for this simple product (including search results); you do not need get_product_details solely to enable the card button.';
				} elseif ( ! empty( $p['decision_unlocked'] ) && ! empty( $p['resolved_variation_id'] ) ) {
					$line .= ' — decision_unlocked: inline "Add to cart" on the card is available for variation_id ' . (int) $p['resolved_variation_id'] . ' only; options were already confirmed via resolve_variation.';
				} elseif ( 'variable' === $type ) {
					$line .= ' — inline card "Add to cart" requires resolve_variation first; get_product_details alone does not enable it.';
				}

				$lines[] = $line;
			}

			$lines[] = 'PRODUCTS_IN_CONTEXT_RULE: When the shopper refers to a product listed above (by ID, exact name, or clear positional reference to a prior reply that named it), treat that row\'s variation_dimensions as the only dimensions to ask about before add_to_cart. Never ask about any taxonomy not listed for that product. Still call get_product_details(product_ids:[parent_id], include_variations:true) in the same turn before listing option values or adding to cart.';
		}

		if ( ! empty( $recently ) ) {
			$lines[] = 'RECENTLY_ADDED_VIA_UI (products the shopper added to the cart by clicking the storefront card "Add to cart" button earlier in this chat session — already in the cart unless removed):';
			foreach ( $recently as $entry ) {
				$pid  = isset( $entry['product_id'] ) ? (int) $entry['product_id'] : 0;
				$vid  = isset( $entry['variation_id'] ) ? (int) $entry['variation_id'] : 0;
				$qty  = isset( $entry['quantity'] ) ? (int) $entry['quantity'] : 1;
				$bits = array( 'product_id=' . $pid );
				if ( $vid > 0 ) {
					$bits[] = 'variation_id=' . $vid;
				}
				$bits[]  = 'quantity=' . $qty;
				$lines[] = '- ' . implode( ', ', $bits );
			}
			$lines[] = 'RECENTLY_ADDED_VIA_UI_RULE: Treat these items as already in the cart for this turn. Do NOT call add_to_cart for them and do NOT ask the shopper to confirm adding them again. If they ask for more units, additional variants, or to remove them, verify with get_cart first. Acknowledge them naturally without restating the add (e.g. confirm cart contents and offer cart/checkout links when relevant).';
		}

		return implode( "\n", $lines );
	}

	/**
	 * Sanitize variation dimension rows for session context.
	 *
	 * @param array<int,array<string,mixed>> $dims Raw variation_dimensions rows.
	 * @return array<int,array{taxonomy:string,label:string,options_count:int}>
	 */
	private function sanitize_variation_dimensions_for_context( array $dims ) {
		$out = array();
		foreach ( $dims as $d ) {
			if ( ! is_array( $d ) || empty( $d['taxonomy'] ) ) {
				continue;
			}
			$out[] = array(
				'taxonomy'      => sanitize_key( (string) $d['taxonomy'] ),
				'label'         => isset( $d['label'] ) ? (string) $d['label'] : '',
				'options_count' => isset( $d['options_count'] ) ? max( 0, (int) $d['options_count'] ) : 0,
			);
		}
		return $out;
	}
}
