<?php
/**
 * Tool: get_product_details (batch — 1 to N parent product IDs in a single round-trip).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Tool_Get_Product_Details
 */
class Kinedio_Tool_Get_Product_Details extends Kinedio_Tool_Abstract {

	/**
	 * Description max length when returning products (token budget).
	 */
	const DESCRIPTION_TRUNCATE = 800;

	/**
	 * Default upper bound for the number of IDs accepted per call.
	 */
	const DEFAULT_MAX_BATCH = 3;

	/**
	 * Agent context (optional, used to feed PRODUCTS_IN_CONTEXT across turns).
	 *
	 * @var Kinedio_Agent_Context|null
	 */
	private $context;

	/**
	 * Constructor.
	 *
	 * @param Kinedio_Agent_Context|null $context Agent context.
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
		return 'get_product_details';
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return 'Fetch full detail for 1 to ' . $this->get_max_batch() . ' products in a single call. Use one ID for a single SKU; use two or more IDs to compare products in one round-trip (saves iterations and tokens). include_variations=true (required before resolve_variation / add_to_cart on a variable product) returns full variations[] list AND variation_attributes_summary. include_variations=false (default — recommended for browsing comparisons) still returns variation_attributes_summary for variable products (lightweight: dimensions the shopper must choose with options and option_labels), without the full variations[] list. variation_attributes_summary is authoritative: it lists ONLY dimensions with more than one purchasable option on that SKU; use option_labels for shopper-facing text and options slugs in resolve_variation arguments. Errors are per-product: products[i].ok=false with products[i].error explains the issue while other IDs return normal data. Always check products[i].ok before reading other fields.';
	}

	/**
	 * Schema.
	 *
	 * @return array
	 */
	public function get_input_schema() {
		return array(
			'type'                 => 'object',
			'required'             => array( 'product_ids' ),
			'additionalProperties' => false,
			'properties'           => array(
				'product_ids'        => array(
					'type'        => 'array',
					'items'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'minItems'    => 1,
					'maxItems'    => $this->get_max_batch(),
					'uniqueItems' => true,
					'description' => 'Product IDs to fetch (1 to ' . $this->get_max_batch() . '). Use exact IDs from products[].id returned by search_catalog / get_product_recommendations earlier this turn or listed in PRODUCTS_IN_CONTEXT. Variation IDs are auto-promoted to their parent.',
				),
				'include_variations' => array(
					'type'        => 'boolean',
					'description' => 'When true, each variable product also returns its full variations[] list (variation_id, attributes, price_html, in_stock, url). Set to true before resolve_variation or add_to_cart on a variable SKU. For browsing comparisons keep it false to save tokens; variation_attributes_summary is still returned for variable products.',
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
		$raw_ids = isset( $input['product_ids'] ) && is_array( $input['product_ids'] ) ? $input['product_ids'] : array();
		$ids     = array();
		foreach ( $raw_ids as $raw ) {
			$pid = absint( $raw );
			if ( $pid > 0 && ! in_array( $pid, $ids, true ) ) {
				$ids[] = $pid;
			}
		}

		if ( empty( $ids ) ) {
			return array(
				'ok'        => false,
				'error'     => 'invalid_product_ids',
				'requested' => count( $raw_ids ),
				'returned'  => 0,
				'products'  => array(),
			);
		}

		$max = $this->get_max_batch();
		if ( count( $ids ) > $max ) {
			$ids = array_slice( $ids, 0, $max );
		}

		$include_var   = ! empty( $input['include_variations'] );
		$truncate_desc = self::DESCRIPTION_TRUNCATE;
		$ok_count      = 0;
		$products      = array();
		$remembered    = array();

		foreach ( $ids as $pid ) {
			$product    = wc_get_product( $pid );
			$parent_pid = $pid;
			$promoted   = false;

			if ( $product && $product->is_type( 'variation' ) ) {
				$parent_pid = (int) $product->get_parent_id();
				if ( $parent_pid > 0 ) {
					$product  = wc_get_product( $parent_pid );
					$promoted = true;
				} else {
					$product = null;
				}
			}

			// Reject products that are not eligible to be surfaced to the assistant (not published,
			// or "hidden" from catalog and search): they must not be detailed, recommended or carded.
			if ( ! Kinedio_Catalog_Visibility::is_product_eligible_for_chat( $product, $parent_pid ) ) {
				$products[] = array(
					'id'    => $pid,
					'ok'    => false,
					'error' => 'not_found',
				);
				continue;
			}

			$row = $this->build_product_row( $product, $parent_pid, $include_var, $truncate_desc );
			if ( $promoted ) {
				$row['promoted_from_variation'] = true;
				$row['input_id']                = $pid;
			}
			$products[]     = $row;
			$remembered_row = $row;
			// Simple products: get_product_details unlocks inline card add. Variable parents: only resolve_variation.
			$row_type = isset( $row['type'] ) ? (string) $row['type'] : $product->get_type();
			if ( 'variable' !== $row_type ) {
				$remembered_row['decision_unlocked'] = true;
			}
			$remembered[] = $remembered_row;
			++$ok_count;
		}

		if ( $this->context && ! empty( $remembered ) ) {
			$this->context->remember_product_rows( $remembered );
			$card_ids = array();
			foreach ( $remembered as $row ) {
				if ( ! empty( $row['id'] ) ) {
					$card_ids[] = (int) $row['id'];
				}
			}
			if ( ! empty( $card_ids ) ) {
				$this->context->merge_allowed_card_ids( $card_ids );
			}
		}

		return array(
			'ok'           => $ok_count > 0,
			'requested'    => count( $ids ),
			'returned'     => $ok_count,
			'summary_only' => ! $include_var,
			'products'     => $products,
		);
	}

	/**
	 * Build a single product detail row used inside products[].
	 *
	 * @param WC_Product $product       Product (parent for variables).
	 * @param int        $product_id    Parent product ID.
	 * @param bool       $include_var   Whether to include the full variations[] list.
	 * @param int        $truncate_desc Max description length (0 = no truncation).
	 * @return array<string,mixed>
	 */
	private function build_product_row( WC_Product $product, $product_id, $include_var, $truncate_desc ) {
		$type = $product->get_type();

		$row = array(
			'id'                => (int) $product_id,
			'ok'                => true,
			'name'              => $product->get_name(),
			'type'              => $type,
			'short_description' => wp_strip_all_tags( $product->get_short_description() ),
			'description'       => self::truncate_text( wp_strip_all_tags( $product->get_description() ), (int) $truncate_desc ),
			'price_html'        => Kinedio_Payload_Builder::clean_price_html( $product->get_price_html() ),
			'url'               => Kinedio_I18n::provider()->get_product_permalink( (int) $product_id ),
		);

		if ( Kinedio_Catalog_Config::expose_stock_in_tool_payloads() ) {
			$row['in_stock'] = $product->is_in_stock();
		}

		if ( 'variable' === $type && $product instanceof WC_Product_Variable ) {
			$summary = Kinedio_Variation_Dimensions::attributes_summary( $product );
			if ( ! empty( $summary ) ) {
				$row['variation_attributes_summary'] = $summary;
			}
			$row['variation_dimensions'] = Kinedio_Variation_Dimensions::compact_summary( $product );

			if ( $include_var ) {
				$vars = array();
				foreach ( $product->get_children() as $vid ) {
					$v = wc_get_product( $vid );
					if ( ! $v || ! $v->is_type( 'variation' ) ) {
						continue;
					}
					$var_row = array(
						'variation_id' => (int) $vid,
						'attributes'   => $v->get_attributes(),
						'price_html'   => Kinedio_Payload_Builder::clean_price_html( $v->get_price_html() ),
						'url'          => $v->get_permalink(),
					);
					if ( Kinedio_Catalog_Config::expose_stock_in_tool_payloads() ) {
						$var_row['in_stock'] = $v->is_in_stock();
					}
					$vars[] = $var_row;
				}
				$row['variations'] = $vars;
			}
		}

		return $row;
	}

	/**
	 * Max product IDs accepted per call (filterable, hard-capped to 10 to protect prompt size).
	 *
	 * @return int
	 */
	private function get_max_batch() {
		$value = (int) apply_filters( 'kinedio_get_product_details_max_batch', self::DEFAULT_MAX_BATCH );
		if ( $value < 1 ) {
			$value = 1;
		}
		if ( $value > 10 ) {
			$value = 10;
		}
		return $value;
	}

	/**
	 * Mid-text truncation with an ellipsis when over the limit.
	 *
	 * @param string $text  Source text.
	 * @param int    $limit Max length (0 = no truncation).
	 * @return string
	 */
	private static function truncate_text( $text, $limit ) {
		$text = (string) $text;
		if ( $limit <= 0 ) {
			return $text;
		}
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $text, 'UTF-8' ) <= $limit ) {
				return $text;
			}
			return rtrim( mb_substr( $text, 0, $limit, 'UTF-8' ) ) . '…';
		}
		if ( strlen( $text ) <= $limit ) {
			return $text;
		}
		return rtrim( substr( $text, 0, $limit ) ) . '…';
	}
}
