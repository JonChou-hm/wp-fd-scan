<?php
/**
 * Manual placement: the `[dfvi3dpr_viewer]` shortcode and the `dfvi3dpr/viewer` block. Both render the same widget.
 *
 * Neither needs WooCommerce: a product id given explicitly works on any page. Inside a WooCommerce product
 * page, omitting the id uses the product's own DF Views settings.
 *
 * @package DFViewsWoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode and block registration.
 */
final class Dfvi3dpr_Shortcode {

	const TAG   = 'dfvi3dpr_viewer';
	const BLOCK = 'dfvi3dpr/viewer';

	/**
	 * Hook everything.
	 */
	public static function init(): void {
		add_shortcode( self::TAG, array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * `[dfvi3dpr_viewer product="prd_…" ratio="16/9,1/1" loading="click|lazy|eager" image="<attachment id>" config="metal:gold" title="…"]`
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'product' => '',
				'ratio'   => '',
				'loading' => '',
				'config'  => '',
				'title'   => '',
				'class'   => '',
				'image'   => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);
		return self::render_args( $atts, 'shortcode' );
	}

	/**
	 * Server-side block: attributes mirror the shortcode.
	 */
	public static function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			DFVI3DPR_DIR . 'blocks/viewer',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
	}

	/**
	 * Block render callback.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( array $attributes ): string {
		$args = array(
			'product' => (string) ( $attributes['product'] ?? '' ),
			'ratio'   => (string) ( $attributes['ratio'] ?? '' ),
			'loading' => (string) ( $attributes['loading'] ?? '' ),
			'config'  => (string) ( $attributes['config'] ?? '' ),
			'title'   => (string) ( $attributes['title'] ?? '' ),
			'class'   => '',
			'image'   => (string) ( $attributes['imageId'] ?? '' ),
		);
		$inner = self::render_args( $args, 'block' );
		if ( '' === $inner ) {
			return '';
		}
		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : 'class="wp-block-df-views-viewer"';
		return '<div ' . $wrapper . '>' . $inner . '</div>';
	}

	/**
	 * Common path: resolve an omitted product id from the current WooCommerce product, then render.
	 *
	 * @param array<string,string> $args    Normalised arguments.
	 * @param string               $context `shortcode` or `block`.
	 * @return string
	 */
	private static function render_args( array $args, string $context ): string {
		$product  = Dfvi3dpr_Viewer::extract_product_id( (string) $args['product'] );
		$image_id = absint( $args['image'] ?? 0 );
		if ( $image_id > 0 && ! wp_attachment_is_image( $image_id ) ) {
			$image_id = 0;
		}
		$current = self::current_product_settings();
		if ( 0 === $image_id && null !== $current ) {
			// Inside a WooCommerce product the preview is the product's own image.
			$image_id = (int) $current['image_id'];
		}
		if ( '' === $args['title'] && null !== $current ) {
			$args['title'] = (string) $current['title'];
		}
		$sync = null;
		if ( '' === $product ) {
			if ( null === $current || ! $current['enabled'] ) {
				return '';
			}
			$product = $current['product'];
			// The product's own viewer inside its own page follows the variation form like the automatic placements do.
			$sync = $current['sync'];
			if ( '' === $args['ratio'] ) {
				$args['ratio'] = $current['ratio'];
			}
			if ( '' === $args['loading'] ) {
				$args['loading'] = $current['loading'];
			}
		}
		$args['product']  = $product;
		$args['context']  = $context;
		$args['image_id'] = $image_id;
		$args['sync']     = $sync;
		unset( $args['image'] );
		return Dfvi3dpr_Widget::render( $args );
	}

	/**
	 * DF Views settings of the product being displayed, when WooCommerce is active and we are on a product.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function current_product_settings(): ?array {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return null;
		}
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return null;
		}
		return array_merge(
			Dfvi3dpr_Settings::for_product( $product->get_id() ),
			array(
				'image_id' => (int) $product->get_image_id(),
				'title'    => $product->get_name(),
				'sync'     => Dfvi3dpr_Variants::sync_data( $product ),
			)
		);
	}
}
