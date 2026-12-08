<?php
/**
 * Build the response payload: text + cards (finalize_shop_reply, catalog/recommendation fallbacks, or resolved variation safety net).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Payload_Builder
 */
class Kinedio_Payload_Builder {

	/**
	 * Build the frontend payload.
	 *
	 * @param string                $text    Final agent text.
	 * @param Kinedio_Agent_Context $context Context with last_search_catalog / last_product_recommendations.
	 * @param array                 $meta    Meta (iterations, trace).
	 * @return array
	 */
	public function build( $text, Kinedio_Agent_Context $context, array $meta = array() ) {
		$cards            = array();
		$hydration_source = 'none';
		$finalize         = is_array( $context->finalize_reply ) ? $context->finalize_reply : null;

		$search_input = is_array( $context->last_catalog_search_input ) ? $context->last_catalog_search_input : array();

		$skip_card_ids = self::collect_successful_add_to_cart_product_ids( $meta );
		foreach ( $context->get_recently_added_via_ui() as $entry ) {
			$recent_pid = isset( $entry['product_id'] ) ? absint( $entry['product_id'] ) : 0;
			if ( $recent_pid > 0 ) {
				$skip_card_ids[ $recent_pid ] = true;
			}
		}

		if ( null !== $finalize && array_key_exists( 'card_ids', $finalize ) && is_array( $finalize['card_ids'] ) ) {
			$attrs_map = isset( $finalize['card_link_attributes'] ) && is_array( $finalize['card_link_attributes'] ) ? $finalize['card_link_attributes'] : array();
			foreach ( $finalize['card_ids'] as $pid ) {
				$pid = (int) $pid;
				if ( isset( $skip_card_ids[ $pid ] ) ) {
					continue;
				}
				$hint = array();
				if ( isset( $attrs_map[ $pid ] ) && is_array( $attrs_map[ $pid ] ) ) {
					$hint = $attrs_map[ $pid ];
				} elseif ( isset( $attrs_map[ (string) $pid ] ) && is_array( $attrs_map[ (string) $pid ] ) ) {
					$hint = $attrs_map[ (string) $pid ];
				}
				$hint = $this->resolve_card_link_attributes( $hint, $search_input, $pid, $context );
				$vid  = ! empty( $context->resolved_variation_id_by_parent_id[ $pid ] ) ? (int) $context->resolved_variation_id_by_parent_id[ $pid ] : null;
				$c    = $this->hydrate_card( $pid, $vid, $hint, $context );
				if ( $c ) {
					$cards[] = $c;
				}
			}
			$hydration_source = 'finalize_shop_reply';
		} elseif ( is_array( $finalize ) && isset( $finalize['text'] ) && '' !== trim( (string) $finalize['text'] ) ) {
			// finalize_shop_reply produced text but no valid card_ids (e.g. incomplete data): no fallback to last_search.
			$hydration_source = 'finalize_shop_reply';
		}

		$suppress_search_fallback = $context->should_suppress_search_catalog_card_fallback();

		if ( 'finalize_shop_reply' !== $hydration_source && ! $suppress_search_fallback && is_array( $context->last_search_catalog ) && ! empty( $context->last_search_catalog['products'] ) ) {
			$products = $context->last_search_catalog['products'];
			$max      = Kinedio_Catalog_Config::get_cards_max();
			$slice    = array_slice( $products, 0, max( 1, $max ) );
			foreach ( $slice as $p ) {
				if ( empty( $p['id'] ) ) {
					continue;
				}
				$pid = (int) $p['id'];
				if ( isset( $skip_card_ids[ $pid ] ) ) {
					continue;
				}
				$link_attrs = $this->resolve_card_link_attributes( array(), $search_input, $pid, $context );
				$vid        = ! empty( $context->resolved_variation_id_by_parent_id[ $pid ] ) ? (int) $context->resolved_variation_id_by_parent_id[ $pid ] : null;
				$cards[]    = $this->hydrate_card( $pid, $vid, $link_attrs, $context );
			}
			if ( ! empty( $cards ) ) {
				$hydration_source = 'last_search_catalog';
			}
		}

		if ( 'none' === $hydration_source && is_array( $context->last_product_recommendations ) && ! empty( $context->last_product_recommendations['products'] ) ) {
			$products = $context->last_product_recommendations['products'];
			$max      = Kinedio_Catalog_Config::get_cards_max();
			$slice    = array_slice( $products, 0, max( 1, $max ) );
			foreach ( $slice as $p ) {
				if ( empty( $p['id'] ) ) {
					continue;
				}
				$pid = (int) $p['id'];
				if ( isset( $skip_card_ids[ $pid ] ) ) {
					continue;
				}
				$link_attrs = $this->resolve_card_link_attributes( array(), $search_input, $pid, $context );
				$vid        = ! empty( $context->resolved_variation_id_by_parent_id[ $pid ] ) ? (int) $context->resolved_variation_id_by_parent_id[ $pid ] : null;
				$cards[]    = $this->hydrate_card( $pid, $vid, $link_attrs, $context );
			}
			if ( ! empty( $cards ) ) {
				$hydration_source = 'last_product_recommendations';
			}
		}

		if ( 'none' === $hydration_source ) {
			$max = Kinedio_Catalog_Config::get_cards_max();
			foreach ( $context->get_matched_resolve_variation_parent_ids_this_turn() as $pid ) {
				if ( count( $cards ) >= $max ) {
					break;
				}
				$pid = absint( $pid );
				if ( $pid <= 0 || isset( $skip_card_ids[ $pid ] ) ) {
					continue;
				}
				if ( ! $context->is_card_product_id_allowed( $pid ) ) {
					continue;
				}
				$vid = ! empty( $context->resolved_variation_id_by_parent_id[ $pid ] )
					? absint( $context->resolved_variation_id_by_parent_id[ $pid ] )
					: 0;
				if ( $vid <= 0 ) {
					continue;
				}
				$link_attrs = $this->resolve_card_link_attributes( array(), $search_input, $pid, $context );
				$c          = $this->hydrate_card( $pid, $vid, $link_attrs, $context );
				if ( $c ) {
					$cards[] = $c;
				}
			}
			if ( ! empty( $cards ) ) {
				$hydration_source = 'resolved_variation';
			}
		}

		$meta = self::strip_tool_trace_results_for_client( $meta );

		$archive_links = array();
		$archive_title = '';
		if ( ! empty( $search_input ) && class_exists( 'Kinedio_Catalog_Archive_Links' ) ) {
			$archive_links = Kinedio_Catalog_Archive_Links::build( $search_input );
		}
		if ( ! empty( $archive_links ) ) {
			$archive_title = __( 'Explore in the store', 'kinedio-personal-shopper' );
		}

		return array(
			'version'             => 1,
			'text'                => wp_kses_post( $text ),
			'text_format'         => 'markdown',
			'cards'               => array_values( array_filter( $cards ) ),
			'meta'                => $meta,
			'hydration_source'    => $hydration_source,
			'archive_links'       => $archive_links,
			'archive_links_title' => $archive_title,
		);
	}

	/**
	 * Explicit hint from finalize_shop_reply; when empty, derive from the latest search_catalog.attributes.
	 *
	 * @param array                 $explicit     Taxonomy => slug (from the model).
	 * @param array                 $search_input Latest search_catalog input.
	 * @param int                   $product_id   Parent product for the card.
	 * @param Kinedio_Agent_Context $context      Turn state (resolve_variation).
	 * @return array<string,string> Taxonomy => slug for build_url.
	 */
	private function resolve_card_link_attributes( array $explicit, array $search_input, $product_id, Kinedio_Agent_Context $context ) {
		$pid = absint( $product_id );
		if ( ! empty( $explicit ) ) {
			return Kinedio_Product_Card_Url::filter_requested_for_product( $pid, $explicit );
		}
		$base = $this->flatten_catalog_search_attributes_for_links( $search_input );
		if ( $pid > 0 ) {
			$resolved = $context->get_resolved_variation_link_attributes_for_product( $pid );
			if ( ! empty( $resolved ) ) {
				$base = array_merge( $base, $resolved );
			}
		}
		return Kinedio_Product_Card_Url::filter_requested_for_product( $pid, $base );
	}

	/**
	 * First entry per taxonomy from search_catalog.attributes (mirrors the OR-within-same-attribute query).
	 * Uses the same taxonomy allowlist as search_catalog (not archive-link viewability).
	 *
	 * @param array $search_input Tool input.
	 * @return array<string,string>
	 */
	private function flatten_catalog_search_attributes_for_links( array $search_input ) {
		if ( empty( $search_input['attributes'] ) || ! is_array( $search_input['attributes'] ) ) {
			return array();
		}
		$out = array();
		foreach ( $search_input['attributes'] as $tax => $terms ) {
			$tax = sanitize_key( (string) $tax );
			if ( '' === $tax ) {
				continue;
			}
			if ( class_exists( 'Kinedio_Catalog_Visibility' ) && ! Kinedio_Catalog_Visibility::is_taxonomy_allowed( $tax ) ) {
				continue;
			}
			foreach ( (array) $terms as $t ) {
				$s = sanitize_title( (string) $t );
				if ( '' !== $s ) {
					$out[ $tax ] = $s;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Catalog visibility / password / stock aligned with the store (no cards for catalog-hidden products).
	 *
	 * Does not rely solely on WC_Product::is_visible(): in AJAX context is_search() is false and "search-only"
	 * products would be excluded even though search_catalog can return them.
	 *
	 * @param WC_Product $product    Product.
	 * @param int        $product_id ID (same as $product).
	 * @return bool
	 */
	private function is_product_eligible_for_chat_card( $product, $product_id ) {
		return Kinedio_Catalog_Visibility::is_product_eligible_for_chat( $product, $product_id );
	}

	/**
	 * Card data for the payload (only products eligible for the storefront).
	 *
	 * @param int                        $product_id      Parent product ID.
	 * @param int|null                   $variation_id    Known variation (e.g. from resolve_variation); otherwise inferred from $link_attributes.
	 * @param array<string,string>       $link_attributes Variable-product permalink attributes.
	 * @param Kinedio_Agent_Context|null $context         Turn context (used to decide inline cart action).
	 * @return array<string,mixed>|null
	 */
	private function hydrate_card( $product_id, $variation_id, array $link_attributes = array(), ?Kinedio_Agent_Context $context = null ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return null;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== get_post_status( $product_id ) ) {
			return null;
		}
		if ( ! $this->is_product_eligible_for_chat_card( $product, $product_id ) ) {
			return null;
		}

		$effective_vid = ( null !== $variation_id && (int) $variation_id > 0 ) ? (int) $variation_id : null;
		if ( null !== $effective_vid && ! $this->is_valid_purchasable_variation_of( $effective_vid, $product_id ) ) {
			$effective_vid = null;
		}
		if ( null === $effective_vid && $product->is_type( 'variable' ) && ! empty( $link_attributes ) ) {
			$matched = $this->match_variation_id_from_link_attributes( $product, $link_attributes );
			if ( $matched > 0 && $this->is_valid_purchasable_variation_of( $matched, $product_id ) ) {
				$effective_vid = $matched;
			}
		}

		$price_product = $product;
		$out_var_id    = null;
		if ( null !== $effective_vid ) {
			$var = wc_get_product( $effective_vid );
			if ( $var && $var->is_type( 'variation' ) ) {
				$price_product = $var;
				$out_var_id    = $effective_vid;
			}
		}

		$url       = Kinedio_Product_Card_Url::build_url( $product_id, $link_attributes );
		$image_url = '';
		$img_id    = (int) $price_product->get_image_id();
		if ( ! $img_id && null !== $out_var_id ) {
			$img_id = (int) $product->get_image_id();
		}
		if ( $img_id ) {
			$image_url = (string) wp_get_attachment_image_url( $img_id, 'woocommerce_thumbnail' );
		}
		$price_html = $this->build_clean_price_text( $price_product );

		return array(
			'product_id'   => $product_id,
			'variation_id' => $out_var_id,
			'title'        => $price_product->get_name(),
			'url'          => $url,
			'image'        => $image_url,
			'price_html'   => $price_html,
			'price'        => $this->build_card_price( $price_product, $price_html ),
			'addable'      => $this->is_card_addable( $product, $product_id, $price_product, $out_var_id, $context ),
		);
	}

	/**
	 * Decide whether the storefront card should expose an inline "Add to cart" action.
	 *
	 * Simple products are addable on any storefront card when purchasable and in stock.
	 * Variable products require decision_unlocked and a variation confirmed via resolve_variation.
	 *
	 * @param WC_Product                 $product         Parent product.
	 * @param int                        $product_id      Parent product ID.
	 * @param WC_Product                 $price_product   Product or variation used for pricing.
	 * @param int|null                   $variation_id    Resolved variation ID (variable products).
	 * @param Kinedio_Agent_Context|null $context         Turn context.
	 * @return bool
	 */
	private function is_card_addable( WC_Product $product, $product_id, WC_Product $price_product, $variation_id, ?Kinedio_Agent_Context $context = null ) {
		if ( (bool) get_option( 'kinedio_catalog_only_mode', false ) ) {
			return false;
		}
		if ( ! $price_product->is_purchasable() || ! $price_product->is_in_stock() ) {
			return false;
		}
		if ( ! $product->is_type( 'variable' ) ) {
			return true;
		}
		if ( null === $variation_id || (int) $variation_id <= 0 ) {
			return false;
		}
		if ( ! $context instanceof Kinedio_Agent_Context ) {
			return false;
		}
		if ( ! $context->is_product_decision_unlocked( (int) $product_id ) ) {
			return false;
		}
		$confirmed = $context->get_resolved_variation_id_for_product( (int) $product_id );
		return $confirmed > 0 && $confirmed === (int) $variation_id;
	}

	/**
	 * Find variation_id from a taxonomy → slug map (same logic as resolve_variation for attribute_*).
	 *
	 * @param WC_Product           $parent_product  Variable product.
	 * @param array<string,string> $link_attributes E.g. pa_color => white.
	 * @return int 0 when no match.
	 */
	private function match_variation_id_from_link_attributes( $parent_product, array $link_attributes ) {
		if ( ! is_a( $parent_product, 'WC_Product' ) || ! $parent_product->is_type( 'variable' ) ) {
			return 0;
		}
		$attr_in = array();
		foreach ( $link_attributes as $tax => $slug ) {
			$tax  = sanitize_key( (string) $tax );
			$slug = sanitize_title( (string) $slug );
			if ( '' === $tax || '' === $slug ) {
				continue;
			}
			if ( 0 === strpos( $tax, 'attribute_' ) ) {
				$attr_key = $tax;
			} elseif ( 0 === strpos( $tax, 'pa_' ) ) {
				$attr_key = 'attribute_' . $tax;
			} else {
				$attr_key = 'attribute_pa_' . $tax;
			}
			$attr_in[ $attr_key ] = $slug;
		}
		if ( empty( $attr_in ) ) {
			return 0;
		}
		$data_store = WC_Data_Store::load( 'product' );
		$var_id     = $data_store->find_matching_product_variation( $parent_product, $attr_in );
		return ( is_numeric( $var_id ) && (int) $var_id > 0 ) ? (int) $var_id : 0;
	}

	/**
	 * Variation ID belongs to the parent and is purchasable.
	 *
	 * @param int $variation_id Variation ID.
	 * @param int $parent_id    Variable product ID.
	 * @return bool
	 */
	private function is_valid_purchasable_variation_of( $variation_id, $parent_id ) {
		$vid = absint( $variation_id );
		$pid = absint( $parent_id );
		if ( $vid <= 0 || $pid <= 0 ) {
			return false;
		}
		$v = wc_get_product( $vid );
		return $v && $v->is_type( 'variation' ) && $v->is_purchasable() && (int) $v->get_parent_id() === $pid;
	}

	/**
	 * Build a clean price text, avoiding duplicated accessibility text.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private function build_clean_price_text( WC_Product $product ) {
		if ( $product->is_type( 'variable' ) ) {
			$min = (float) $product->get_variation_price( 'min', true );
			$max = (float) $product->get_variation_price( 'max', true );
			if ( $min > 0 && $max > 0 ) {
				$min_text = html_entity_decode( wp_strip_all_tags( wc_price( $min ) ), ENT_QUOTES, 'UTF-8' );
				$max_text = html_entity_decode( wp_strip_all_tags( wc_price( $max ) ), ENT_QUOTES, 'UTF-8' );
				if ( abs( $max - $min ) < 0.0001 ) {
					return $min_text;
				}
				return $min_text . ' - ' . $max_text;
			}
		}

		return self::clean_price_html( $product->get_price_html() );
	}

	/**
	 * Structured price for the card so the client can render a strikethrough on sale.
	 *
	 * For variable parents (price range) sale splitting is skipped; the range text is used as-is.
	 *
	 * @param WC_Product $product  Product or variation used for pricing.
	 * @param string     $fallback Plain price text already computed (range-aware).
	 * @return array{text:string,regular:string,sale:string,on_sale:bool}
	 */
	private function build_card_price( WC_Product $product, $fallback ) {
		$fallback = (string) $fallback;
		$out      = array(
			'text'    => $fallback,
			'regular' => '',
			'sale'    => '',
			'on_sale' => false,
		);

		if ( $product->is_type( 'variable' ) ) {
			return $out;
		}

		$regular_amount = (float) $product->get_regular_price();
		if ( ! $product->is_on_sale() || $regular_amount <= 0 ) {
			return $out;
		}

		$regular_display = (float) wc_get_price_to_display( $product, array( 'price' => $regular_amount ) );
		$active_display  = (float) wc_get_price_to_display( $product );
		if ( $active_display <= 0 ) {
			return $out;
		}

		$out['sale'] = self::clean_price_html( wc_price( $active_display ) );
		if ( $active_display >= $regular_display || $regular_display <= 0 ) {
			// Sale price without a lower regular (or identical amounts): show current price only.
			$out['on_sale'] = true;
			$out['text']    = $out['sale'];
			return $out;
		}

		$out['regular'] = self::clean_price_html( wc_price( $regular_display ) );
		$out['on_sale'] = true;

		return $out;
	}

	/**
	 * Convert a WooCommerce price_html string to clean visible text.
	 *
	 * Drops screen-reader-only nodes (e.g. the localized "original price was: …" sentence
	 * WooCommerce emits for sale prices) that wp_strip_all_tags would otherwise leave behind
	 * and duplicate next to the visible amounts. Also removes the configurable price suffix
	 * (WooCommerce → Settings → Tax → "Price display suffix") and other promo fragments
	 * some themes/plugins append via wc_price / get_price_html filters.
	 *
	 * @param string $price_html Raw price HTML from get_price_html() or wc_price().
	 * @return string
	 */
	public static function clean_price_html( $price_html ) {
		$price_html = (string) $price_html;
		// Remove screen-reader-only spans (text intended for assistive tech, duplicated visually otherwise).
		$price_html = preg_replace(
			'#<span\b[^>]*class=("|\')[^"\']*\bscreen-reader-text\b[^"\']*\1[^>]*>.*?</span>#is',
			'',
			$price_html
		);
		// Drop WooCommerce price suffix (e.g. tax hints or custom "You save …" text from store settings).
		$price_html = preg_replace(
			'#<small\b[^>]*class=("|\')[^"\']*\bwoocommerce-price-suffix\b[^"\']*\1[^>]*>.*?</small>#is',
			'',
			$price_html
		);
		$price_text = html_entity_decode( wp_strip_all_tags( (string) $price_html ), ENT_QUOTES, 'UTF-8' );
		$price_text = trim( preg_replace( '/\s+/u', ' ', (string) $price_text ) );

		return self::strip_price_promo_suffix( $price_text );
	}

	/**
	 * Remove trailing promotional fragments (broken "You save (%)", "Save 10%", etc.).
	 *
	 * @param string $price_text Plain price text.
	 * @return string
	 */
	private static function strip_price_promo_suffix( $price_text ) {
		$price_text = trim( (string) $price_text );
		if ( '' === $price_text ) {
			return '';
		}

		// English / Italian variants themes and plugins sometimes append after the amount.
		$patterns = array(
			'/\s*(?:you\s+save|save|risparmi(?:a)?)\s*(?:\([^)]*\)|\d[\d.,]*\s*%?)\s*$/iu',
			'/\s*-\s*\d[\d.,]*\s*%\s*$/u',
		);
		foreach ( $patterns as $pattern ) {
			$price_text = preg_replace( $pattern, '', $price_text );
		}

		return trim( (string) $price_text );
	}

	/**
	 * (Parent) product IDs successfully added to the cart in this turn — do not show catalog cards for them.
	 *
	 * @param array $meta Meta with tool_trace (before strip_tool_trace_results_for_client).
	 * @return array<int,bool> Keys = product_id.
	 */
	private static function collect_successful_add_to_cart_product_ids( array $meta ) {
		$out = array();
		if ( empty( $meta['tool_trace'] ) || ! is_array( $meta['tool_trace'] ) ) {
			return $out;
		}
		foreach ( $meta['tool_trace'] as $step ) {
			if ( ! is_array( $step ) || 'add_to_cart' !== ( $step['tool'] ?? '' ) ) {
				continue;
			}
			$res = isset( $step['result'] ) && is_array( $step['result'] ) ? $step['result'] : array();
			if ( empty( $res['ok'] ) ) {
				continue;
			}
			$pid = isset( $step['input']['product_id'] ) ? absint( $step['input']['product_id'] ) : 0;
			if ( $pid > 0 ) {
				$out[ $pid ] = true;
			}
		}
		return $out;
	}

	/**
	 * Strip tool results from the meta sent to the browser (they stay only in server-side logs).
	 * Does not mutate the original array (the full trace is still needed by the logger after build).
	 *
	 * @param array $meta Meta payload.
	 * @return array
	 */
	private static function strip_tool_trace_results_for_client( array $meta ) {
		if ( empty( $meta['tool_trace'] ) || ! is_array( $meta['tool_trace'] ) ) {
			return $meta;
		}
		$meta['tool_trace'] = array_map(
			static function ( $step ) {
				if ( ! is_array( $step ) || ! array_key_exists( 'result', $step ) ) {
					return $step;
				}
				$copy = $step;
				unset( $copy['result'] );
				return $copy;
			},
			$meta['tool_trace']
		);
		return $meta;
	}
}
