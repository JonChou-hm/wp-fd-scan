<?php
/**
 * Tool: add_to_cart
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Tool_Add_To_Cart
 */
class Kinedio_Tool_Add_To_Cart extends Kinedio_Tool_Abstract {

	/**
	 * Turn context (resolved variation attributes after resolve_variation).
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
		return 'add_to_cart';
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return 'Add a simple product or a resolved variation to the cart. For variable products you must pass variation_id when known. On success the result includes cart_url and checkout_url for markdown links in your reply.';
	}

	/**
	 * Schema.
	 *
	 * @return array
	 */
	public function get_input_schema() {
		return array(
			'type'                 => 'object',
			'required'             => array( 'product_id', 'quantity' ),
			'additionalProperties' => false,
			'properties'           => array(
				'product_id'   => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Parent product ID.',
				),
				// Integer only: Anthropic often rejects type: [integer,null]. For simple products omit the field.
				'variation_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Variation post ID for variable products; omit for simple products.',
				),
				'quantity'     => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 99,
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
		$product_id   = isset( $input['product_id'] ) ? absint( $input['product_id'] ) : 0;
		$variation_id = array_key_exists( 'variation_id', $input ) && null !== $input['variation_id'] ? absint( $input['variation_id'] ) : 0;
		$qty          = isset( $input['quantity'] ) ? max( 1, min( 99, (int) $input['quantity'] ) ) : 1;

		if ( ! $product_id || ! WC()->cart ) {
			return array(
				'ok'    => false,
				'error' => 'invalid',
			);
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->is_purchasable() ) {
			return array(
				'ok'    => false,
				'error' => 'not_purchasable',
			);
		}

		$variation = array();
		if ( $product->is_type( 'variable' ) ) {
			$vp    = null;
			$valid = false;
			if ( $variation_id > 0 ) {
				$vp    = wc_get_product( $variation_id );
				$valid = $vp && $vp->is_type( 'variation' ) && (int) $vp->get_parent_id() === $product_id;
			}
			if ( ! $valid && $this->context instanceof Kinedio_Agent_Context ) {
				$pending = $this->context->get_add_to_cart_confirmation_pending();
				if ( is_array( $pending )
					&& (int) $pending['product_id'] === $product_id
					&& ! empty( $pending['variation_id'] ) ) {
					$variation_id = (int) $pending['variation_id'];
					$vp           = wc_get_product( $variation_id );
					$valid        = $vp && $vp->is_type( 'variation' ) && (int) $vp->get_parent_id() === $product_id;
				}
				if ( ! $valid ) {
					$guessed = $this->context->guess_variation_id_for_product( $product_id );
					if ( $guessed > 0 ) {
						$variation_id = $guessed;
						$vp           = wc_get_product( $variation_id );
						$valid        = $vp && $vp->is_type( 'variation' ) && (int) $vp->get_parent_id() === $product_id;
					}
				}
			}
			if ( ! $valid ) {
				if ( $variation_id <= 0 ) {
					return array(
						'ok'    => false,
						'error' => 'variation_required',
						'hint'  => 'Use resolve_variation or get_product_details first.',
					);
				}
				return array(
					'ok'    => false,
					'error' => 'bad_variation',
					'hint'  => 'Use variation_id from get_product_details or resolve_variation in this chat; do not invent IDs.',
				);
			}
			$fallback_slugs = array();
			if ( $this->context instanceof Kinedio_Agent_Context ) {
				$ctx_vid = $this->context->get_resolved_variation_id_for_product( $product_id );
				if ( $ctx_vid > 0 && $ctx_vid !== $variation_id ) {
					return array(
						'ok'    => false,
						'error' => 'variation_mismatch',
						'hint'  => 'Use the variation_id already resolved for this product in this chat (from resolve_variation).',
					);
				}
				if ( $ctx_vid <= 0 || $ctx_vid === $variation_id ) {
					$fallback_slugs = $this->context->get_resolved_variation_link_attributes_for_product( $product_id );
					if ( empty( $fallback_slugs ) ) {
						$fallback_slugs = $this->context->get_catalog_search_attributes_for_product( $product_id );
					}
				}
			}
			if ( $vp instanceof WC_Product_Variation ) {
				$variation = Kinedio_Variation_Cart_Attributes::build_for_cart( $vp, $fallback_slugs );
			}
		} else {
			$variation_id = 0;
		}

		try {
			$key = WC()->cart->add_to_cart( $product_id, $qty, $variation_id, $variation );
		} catch ( Exception $e ) {
			return array(
				'ok'    => false,
				'error' => $e->getMessage(),
			);
		}

		if ( ! $key ) {
			return array(
				'ok'    => false,
				'error' => 'add_failed',
			);
		}

		return array(
			'ok'           => true,
			'line_key'     => (string) $key,
			'cart_count'   => WC()->cart->get_cart_contents_count(),
			'cart_url'     => (string) wc_get_cart_url(),
			'checkout_url' => (string) wc_get_checkout_url(),
		);
	}
}
