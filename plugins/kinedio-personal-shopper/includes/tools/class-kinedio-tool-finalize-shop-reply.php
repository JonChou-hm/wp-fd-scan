<?php
/**
 * Tool: finalize_shop_reply — user-visible text + card IDs (whitelisted by catalog tools this turn).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Tool_Finalize_Shop_Reply
 */
class Kinedio_Tool_Finalize_Shop_Reply extends Kinedio_Tool_Abstract {

	/**
	 * Turn context.
	 *
	 * @var Kinedio_Agent_Context|null
	 */
	private $context;

	/**
	 * Constructor.
	 *
	 * @param Kinedio_Agent_Context|null $context Context.
	 */
	public function __construct( ?Kinedio_Agent_Context $context = null ) {
		$this->context = $context;
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'finalize_shop_reply';
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return 'MUST be called once to end every turn that presents catalog results, focused product detail, or a resolved variable product. Provides the user-visible markdown reply and which product IDs to show as storefront cards. card_product_ids may only list parent IDs returned by search_catalog, get_product_recommendations, get_product_details (products[].id, ok=true), or resolve_variation in this turn — subset is fine; omit or empty for text-only. When the shopper asks for more info on one product, call get_product_details first, then include that ID in card_product_ids. MANDATORY after resolve_variation matched=true in the same turn: include that parent ID in card_product_ids before ending — never tell the shopper an inline "Add to cart" button is "below" unless you list the ID here (the server may auto-show one card if you forget finalize, but always call this tool). Optional: card_link_attributes maps each card parent ID to taxonomy slug => variation term slug (from tooling only) so card links preselect options on the product page; include partial selections when resolve_variation matched=false. The server also applies resolve_variation attributes_for_card_link when the model omits this field. BROWSE-FALLBACK FRAMING (mandatory): when the latest search_catalog in this turn returned framing_required=true (listing_mode category_browse_fallback), user_visible_text MUST state that the failed_text_query / failed_query term did not match exactly and that card_product_ids are products from filter_scope browse — not a direct match for the shopper\'s search term. See BROWSE_FALLBACK FRAMING and BROWSE_FALLBACK_ACTIVE in the system/session blocks.';
	}

	/**
	 * Schema.
	 *
	 * @return array
	 */
	public function get_input_schema() {
		return array(
			'type'                 => 'object',
			'required'             => array( 'user_visible_text' ),
			'additionalProperties' => false,
			'properties'           => array(
				'user_visible_text'    => array(
					'type'        => 'string',
					'description' => 'Full markdown reply shown to the shopper; must describe only products from tool results, using exact names from search_catalog. Match the shopper\'s level of specificity — do not add unstated sub-segments, genres, or catalogue dimensions unless they or the refreshed tool output clearly warrant it.',
				),
				'card_product_ids'     => array(
					'type'        => 'array',
					'description' => 'Ordered list of parent product IDs for storefront cards (subset of search_catalog, get_product_recommendations, or get_product_details products[].id from this turn). Omit or empty for text-only.',
					'items'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'card_link_attributes' => array(
					'type'                 => 'object',
					'description'          => 'Optional. Map each card parent ID (string key, e.g. "123") to taxonomy slug => variation term slug for URL preselection on the product page. Include partial selections (not only full resolve_variation matches). Only pairs valid for that variable product per tooling.',
					'additionalProperties' => array(
						'type'                 => 'object',
						'additionalProperties' => array( 'type' => 'string' ),
					),
				),
			),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public function execute( array $input ) {
		$text = isset( $input['user_visible_text'] ) ? trim( (string) $input['user_visible_text'] ) : '';
		if ( '' === $text ) {
			return array(
				'ok'    => false,
				'error' => 'user_visible_text required',
			);
		}

		$raw_ids = isset( $input['card_product_ids'] ) && is_array( $input['card_product_ids'] ) ? $input['card_product_ids'] : array();
		$max     = Kinedio_Catalog_Config::get_cards_max();

		$accepted = array();
		$dropped  = array();

		foreach ( $raw_ids as $rid ) {
			$id = absint( $rid );
			if ( $id <= 0 ) {
				continue;
			}
			if ( count( $accepted ) >= $max ) {
				break;
			}
			if ( in_array( $id, $accepted, true ) ) {
				continue;
			}
			if ( ! is_object( $this->context ) || ! $this->context->is_card_product_id_allowed( $id ) ) {
				$dropped[] = $id;
				continue;
			}
			$accepted[] = $id;
		}

		if ( empty( $accepted ) && is_object( $this->context ) ) {
			foreach ( $this->context->get_resolve_variation_parent_ids_this_turn() as $pid ) {
				$pid = absint( $pid );
				if ( $pid <= 0 || count( $accepted ) >= $max ) {
					continue;
				}
				if ( in_array( $pid, $accepted, true ) ) {
					continue;
				}
				if ( ! $this->context->is_card_product_id_allowed( $pid ) ) {
					continue;
				}
				$accepted[] = $pid;
			}
		}

		$hints_in  = isset( $input['card_link_attributes'] ) && is_array( $input['card_link_attributes'] ) ? $input['card_link_attributes'] : array();
		$hints_out = array();
		foreach ( $accepted as $aid ) {
			$raw_h = null;
			if ( isset( $hints_in[ (string) $aid ] ) ) {
				$raw_h = $hints_in[ (string) $aid ];
			} elseif ( isset( $hints_in[ $aid ] ) ) {
				$raw_h = $hints_in[ $aid ];
			}
			if ( ! is_array( $raw_h ) ) {
				continue;
			}
			$clean = array();
			foreach ( $raw_h as $tax => $slug ) {
				$tax = sanitize_key( (string) $tax );
				if ( '' === $tax ) {
					continue;
				}
				$clean[ $tax ] = sanitize_title( (string) $slug );
			}
			if ( ! empty( $clean ) ) {
				$hints_out[ $aid ] = $clean;
			}
		}

		if ( is_object( $this->context ) ) {
			$this->context->finalize_reply = array(
				'text'                 => $text,
				'card_ids'             => $accepted,
				'card_link_attributes' => $hints_out,
			);
		}

		$out = array(
			'ok'                        => true,
			'accepted_card_product_ids' => $accepted,
			'cards_limit'               => $max,
		);
		if ( ! empty( $dropped ) ) {
			$out['dropped_unlisted_ids'] = array_values( array_unique( array_map( 'absint', $dropped ) ) );
			$out['note']                 = 'Some IDs were not in this turn tool results and were omitted. Cards must use IDs from search_catalog, get_product_recommendations, get_product_details (ok=true), resolve_variation, or PRODUCTS_IN_CONTEXT only.';
		}
		if ( is_object( $this->context ) && empty( $this->context->allowed_card_product_ids ) && ! empty( $raw_ids ) && empty( $accepted ) ) {
			$out['warning'] = 'No search_catalog, get_product_recommendations, get_product_details, or resolve_variation in this turn yet; card list was cleared. Run one of those tools first or omit card_product_ids.';
		}

		if ( is_object( $this->context ) && $this->context->is_browse_fallback_active() ) {
			$state                   = $this->context->get_browse_fallback_state();
			$out['framing_required'] = true;
			$out['listing_mode']     = 'category_browse_fallback';
			if ( is_array( $state ) ) {
				if ( ! empty( $state['failed_query'] ) ) {
					$out['failed_query'] = (string) $state['failed_query'];
				}
				if ( ! empty( $state['filter_scope'] ) && is_array( $state['filter_scope'] ) ) {
					$out['filter_scope'] = $state['filter_scope'];
				}
			}
			$out['framing_reminder'] = 'Apply BROWSE-FALLBACK FRAMING in user_visible_text: the shopper did not get an exact match for failed_query; present card_product_ids as filter_scope browse alternatives, not as a direct hit.';
		}

		return $out;
	}
}
