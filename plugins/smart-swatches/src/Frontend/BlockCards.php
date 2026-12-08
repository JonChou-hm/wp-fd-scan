<?php
/**
 * Swatches on block-rendered product cards (block themes, Product Collection and Products blocks).
 *
 * Block grids print no classic loop hooks of their own. On shop and archive pages WooCommerce's
 * compatibility layer (ArchiveProductTemplatesCompatibility) fires them, but only around the Title
 * block: `woocommerce_shop_loop_item_title` and `woocommerce_after_shop_loop_item_title` both run
 * after the title, so "Before Title" showed after it and "After Price" before the Price block; other
 * product grids fire none at all, so their cards had no swatches.
 *
 * Here the swatches hang on the card's own blocks instead (`render_block`, the card's product from the
 * block context), on the block the Swatch Position names, or the nearest one the card template has.
 * Inside a card template the classic hooks then print nothing (Frontend::variation_swatches_html_shop_page()),
 * so no card shows its swatches twice.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Frontend;

use WC_Product;
use WP_Block;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block card swatches.
 */
final class BlockCards {

	/**
	 * Blocks that repeat their inner blocks once per product (the card template).
	 */
	const TEMPLATES = array( 'woocommerce/product-template', 'core/post-template' );

	/**
	 * Card blocks swatches can hang on.
	 */
	const IMAGE  = 'woocommerce/product-image';
	const TITLE  = 'core/post-title';
	const PRICE  = 'woocommerce/product-price';
	const BUTTON = 'woocommerce/product-button';

	/**
	 * Where each Swatch Position goes, as [ block, side ] in order of preference: the first block the
	 * card template has wins, so a card without the named block still shows its swatches nearby.
	 */
	const ANCHORS = array(
		'before_title' => array( array( self::TITLE, 'before' ), array( self::PRICE, 'before' ), array( self::IMAGE, 'after' ), array( self::BUTTON, 'before' ) ),
		'after_title'  => array( array( self::TITLE, 'after' ), array( self::PRICE, 'before' ), array( self::IMAGE, 'after' ), array( self::BUTTON, 'before' ) ),
		'before_price' => array( array( self::PRICE, 'before' ), array( self::TITLE, 'after' ), array( self::BUTTON, 'before' ), array( self::IMAGE, 'after' ) ),
		'after_price'  => array( array( self::PRICE, 'after' ), array( self::BUTTON, 'before' ), array( self::TITLE, 'after' ), array( self::IMAGE, 'after' ) ),
		'over_image'   => array( array( self::IMAGE, 'after' ), array( self::TITLE, 'before' ), array( self::PRICE, 'before' ), array( self::BUTTON, 'before' ) ),
		'below_image'  => array( array( self::IMAGE, 'after' ), array( self::TITLE, 'before' ), array( self::PRICE, 'before' ), array( self::BUTTON, 'before' ) ),
		'after_cart'   => array( array( self::BUTTON, 'after' ), array( self::PRICE, 'after' ), array( self::TITLE, 'after' ), array( self::IMAGE, 'after' ) ),
	);

	/**
	 * The card's swatch HTML for a product.
	 *
	 * @var callable
	 */
	private $render;

	/**
	 * The Swatch Position key.
	 *
	 * @var callable
	 */
	private $position;

	/**
	 * Card templates being rendered, innermost last: each one's anchor and the products done.
	 *
	 * @var array[]
	 */
	private $stack = array();

	/**
	 * Whether this class is printing swatches (the classic hooks are then allowed through).
	 *
	 * @var bool
	 */
	private $printing = false;

	/**
	 * Constructor.
	 *
	 * @param callable $render   Returns the card's swatch HTML for a WC_Product.
	 * @param callable $position Returns the Swatch Position key.
	 */
	public function __construct( callable $render, callable $position ) {
		$this->render   = $render;
		$this->position = $position;
	}

	/**
	 * Hook in.
	 */
	public function init() {
		add_filter( 'render_block_data', array( $this, 'enter' ), 10, 1 );
		// After catalog mode has blanked the price or the button (priority 10): the swatches stay.
		add_filter( 'render_block', array( $this, 'place' ), 20, 3 );
	}

	/**
	 * Whether the classic loop hooks should print nothing: a card template that shows the swatches on
	 * its own blocks is being rendered.
	 *
	 * @return bool
	 */
	public function handles_cards() {
		if ( $this->printing || ! $this->stack ) {
			return false;
		}
		$frame = end( $this->stack );
		return null !== $frame['anchor'];
	}

	/**
	 * `render_block_data`: a card template starts; find the block its swatches hang on.
	 *
	 * @param array $parsed_block Parsed block.
	 * @return array
	 */
	public function enter( $parsed_block ) {
		if ( is_array( $parsed_block ) && isset( $parsed_block['blockName'] ) && in_array( $parsed_block['blockName'], self::TEMPLATES, true ) ) {
			$inner         = isset( $parsed_block['innerBlocks'] ) ? (array) $parsed_block['innerBlocks'] : array();
			$this->stack[] = array(
				'anchor' => $this->anchor( $inner ),
				'done'   => array(),
			);
		}
		return $parsed_block;
	}

	/**
	 * `render_block`: the swatches before or after their card block; the template's frame ends with it.
	 *
	 * @param string        $content  Block HTML.
	 * @param array         $block    Parsed block.
	 * @param WP_Block|null $instance Block instance.
	 * @return string
	 */
	public function place( $content, $block, $instance = null ) {
		$name = is_array( $block ) && isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		if ( in_array( $name, self::TEMPLATES, true ) ) {
			array_pop( $this->stack );
			return $content;
		}
		if ( ! $this->stack ) {
			return $content;
		}
		$top    = count( $this->stack ) - 1;
		$anchor = $this->stack[ $top ]['anchor'];
		if ( null === $anchor || $anchor[0] !== $name || ! $instance instanceof WP_Block || empty( $instance->context['postId'] ) ) {
			return $content;
		}
		$product_id = (int) $instance->context['postId'];
		if ( isset( $this->stack[ $top ]['done'][ $product_id ] ) || 'product' !== get_post_type( $product_id ) ) {
			return $content;
		}
		$this->stack[ $top ]['done'][ $product_id ] = true;

		$swatches = $this->swatches( $product_id );
		if ( '' === $swatches ) {
			return $content;
		}
		return 'before' === $anchor[1] ? $swatches . $content : $content . $swatches;
	}

	/**
	 * The swatch HTML of a card, with the card's product as the global product while it renders.
	 *
	 * @param int $product_id Product id.
	 * @return string
	 */
	private function swatches( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		$previous           = isset( $GLOBALS['product'] ) ? $GLOBALS['product'] : null;
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's global: the card's product, restored below.
		$this->printing     = true;
		try {
			$html = (string) call_user_func( $this->render, $product );
		} finally {
			$this->printing     = false;
			$GLOBALS['product'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		}
		return $html;
	}

	/**
	 * The block and side a card template's swatches hang on, or null when it has none of the card blocks.
	 *
	 * @param array $inner_blocks Card template inner blocks.
	 * @return array|null [ block name, 'before'|'after' ].
	 */
	private function anchor( array $inner_blocks ) {
		$present  = $this->names( $inner_blocks );
		$position = (string) call_user_func( $this->position );
		$choices  = isset( self::ANCHORS[ $position ] ) ? self::ANCHORS[ $position ] : self::ANCHORS['before_title'];
		$anchor   = null;
		foreach ( $choices as $choice ) {
			if ( isset( $present[ $choice[0] ] ) ) {
				$anchor = $choice;
				break;
			}
		}

		/**
		 * Filters where swatches go on block-rendered product cards.
		 *
		 * @since 2.0.0
		 *
		 * @param array|null $anchor   [ block name, 'before'|'after' ], or null for no swatches on these cards.
		 * @param string     $position Swatch Position key.
		 * @param string[]   $present  Block names in the card template.
		 */
		$anchor = apply_filters( 'smart_swatches_block_card_anchor', $anchor, $position, array_keys( $present ) );
		return is_array( $anchor ) && 2 === count( $anchor ) ? array_values( $anchor ) : null;
	}

	/**
	 * Block names in a block tree (nested card templates excluded).
	 *
	 * @param array $blocks Parsed blocks.
	 * @return array Name => true.
	 */
	private function names( array $blocks ) {
		$names = array();
		foreach ( $blocks as $block ) {
			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			if ( in_array( $name, self::TEMPLATES, true ) ) {
				continue;
			}
			if ( '' !== $name ) {
				$names[ $name ] = true;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$names += $this->names( (array) $block['innerBlocks'] );
			}
		}
		return $names;
	}
}
