<?php
/**
 * Shop swatches — the markup on each product card.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints each product card's swatches (from PersoNailit_Shop_Swatches),
 * with everything the script needs in data attributes. Classic themes:
 * after the card's link (woocommerce_after_shop_loop_item); block themes:
 * after a product loop's Product Price block.
 */
class PersoNailit_Shop_Swatches_Frontend {

	/**
	 * The instance the plugin created (and hooked), for
	 * personailit_get_listing_swatches_html().
	 *
	 * @var PersoNailit_Shop_Swatches_Frontend|null
	 */
	private static $instance = null;

	/**
	 * The plugin's instance, or null before the plugin has booted.
	 * Creating another instance would register the hooks twice — use this.
	 *
	 * @return PersoNailit_Shop_Swatches_Frontend|null
	 */
	public static function get_instance() {
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	public function __construct() {
		self::$instance = $this;

		add_action( 'woocommerce_after_shop_loop_item', array( $this, 'render_classic' ), 7 );
		add_filter( 'render_block', array( $this, 'render_block' ), 10, 3 );
	}

	/**
	 * Classic themes: prints the swatches for the loop's current product.
	 *
	 * @return void
	 */
	public function render_classic() {

		global $product;

		if ( $product instanceof WC_Product ) {
			echo $this->get_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while built in get_html().
		}
	}

	/**
	 * Block themes: after a product loop's Product Price block.
	 *
	 * @param string        $block_content Rendered block HTML.
	 * @param array         $block         Parsed block.
	 * @param WP_Block|null $instance      Block instance (carries the loop context).
	 * @return string
	 */
	public function render_block( $block_content, $block, $instance = null ) {

		if ( empty( $block['blockName'] ) || 'woocommerce/product-price' !== $block['blockName'] ) {
			return $block_content;
		}

		$context = ( $instance && isset( $instance->context ) && is_array( $instance->context ) ) ? $instance->context : array();

		// Only inside a product loop (it passes a query context).
		if ( empty( $context['postId'] ) || ( ! isset( $context['query'] ) && empty( $context['queryId'] ) ) ) {
			return $block_content;
		}

		$product = wc_get_product( (int) $context['postId'] );

		return $product ? $block_content . $this->get_html( $product ) : $block_content;
	}

	/**
	 * The swatches markup for one card ('' when there's nothing to show).
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public function get_html( $product ) {

		if ( ! PersoNailit_Shop_Swatches::is_enabled() ) {
			return '';
		}

		$defaults     = PersoNailit_Admin_Global_Settings::get_defaults();
		$max_elements = (int) PersoNailit_Settings::get_global_setting( 'listing_elements_max', $defaults['listing_elements_max'] );
		$max_elements = $max_elements >= 1 ? $max_elements : $defaults['listing_elements_max'];

		$data = PersoNailit_Shop_Swatches::get_card_elements( $product->get_id(), $max_elements );

		if ( ! $data ) {
			return '';
		}

		wp_enqueue_script( 'personailit-shop-swatches' );

		$max_options = (int) PersoNailit_Settings::get_global_setting( 'listing_swatches_max', $defaults['listing_swatches_max'] );
		$max_options = $max_options >= 1 ? $max_options : $defaults['listing_swatches_max'];

		// data-product-id / data-can-add: the phone panel adds simple products
		// straight to the cart; anything else opens the product page.
		$can_add = $product->is_type( 'simple' ) && $product->is_purchasable() && $product->is_in_stock();

		$html  = '<div class="personailit-listing-swatches" data-product-url="' . esc_url( $product->get_permalink() ) . '"';
		$html .= ' data-product-id="' . esc_attr( $product->get_id() ) . '"';
		$html .= ' data-can-add="' . ( $can_add ? '1' : '0' ) . '"';

		if ( ! empty( $data['combinations'] ) ) {
			$html .= ' data-combinations="' . esc_attr( wp_json_encode( $this->get_combinations_data( $product, $data['combinations'] ) ) ) . '"';
			$html .= ' data-base-values="' . esc_attr( wp_json_encode( (object) $data['base_values'] ) ) . '"';
		}

		$html .= '>';

		foreach ( $data['elements'] as $item ) {
			$html .= $this->get_element_html( $product, $item['element'], $item['options'], $max_options );
		}

		return $html . '</div>';
	}

	/**
	 * One element's group: every option; closed, only the current one shows.
	 *
	 * @param WC_Product $product Product.
	 * @param array      $element The element.
	 * @param array      $options Its options (PersoNailit_Shop_Swatches::build_options()).
	 * @param int        $max     "Max visible" options when open.
	 * @return string
	 */
	private function get_element_html( $product, array $element, array $options, $max ) {

		// Shown while closed: the starting option, or the first.
		$current = 0;

		foreach ( $options as $i => $option ) {
			if ( $option['is_default'] ) {
				$current = $i;
				break;
			}
		}

		$hidden = count( $options ) - $max;

		// The phone panel's row title follows the product page's rules.
		$html = '<div class="personailit-ls-element is-collapsed" role="group" aria-label="' . esc_attr( $this->get_group_label( $element ) ) . '" data-element-id="' . esc_attr( $element['id'] ) . '" data-max="' . (int) $max . '"'
			. ' data-show-title="' . ( PersoNailit_Element_Instance_Settings::is_title_visible( isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array() ) ? '1' : '0' ) . '"'
			. ' data-show-selected="' . ( $this->is_selected_label_visible( $element ) ? '1' : '0' ) . '">';

		foreach ( $options as $i => $option ) {
			$html .= $this->get_swatch_html( $product, $option, $i === $current );
		}

		if ( $hidden > 0 ) {
			$html .= '<a class="personailit-ls-more" href="' . esc_url( $product->get_permalink() ) . '" aria-label="' . esc_attr(
				sprintf(
					/* translators: %d: number of options not shown in the product card. */
					_n( '%d more option', '%d more options', $hidden, 'personailit' ),
					$hidden
				)
			) . '">+' . (int) $hidden . '</a>';
		}

		return $html . '</div>';
	}

	/**
	 * The combos with image and price HTML resolved.
	 *
	 * @param WC_Product $product      Product.
	 * @param array      $combinations PersoNailit_Shop_Swatches::get_combinations_payload().
	 * @return array[]
	 */
	private function get_combinations_data( $product, array $combinations ) {

		$data = array();

		foreach ( $combinations as $combination ) {

			$item = array( 'values' => (object) $combination['values'] );

			if ( $combination['image_id'] ) {
				$item += $this->get_image_data( $combination['image_id'] );
			}

			if ( null !== $combination['price'] ) {
				$item['priceHtml'] = $this->get_price_html( $product, $combination['price'], $combination['regular_price'] );
			}

			$data[] = $item;
		}

		return $data;
	}

	/**
	 * Card-size image data for an attachment.
	 *
	 * @param int $image_id Attachment id.
	 * @return array 'image', 'imageSrcset', 'imageSizes' — empty when the image doesn't exist.
	 */
	private function get_image_data( $image_id ) {

		$image = wp_get_attachment_image_src( $image_id, 'woocommerce_thumbnail' );

		if ( ! $image ) {
			return array();
		}

		return array(
			'image'       => $image[0],
			'imageSrcset' => (string) wp_get_attachment_image_srcset( $image_id, 'woocommerce_thumbnail' ),
			'imageSizes'  => (string) wp_get_attachment_image_sizes( $image_id, 'woocommerce_thumbnail' ),
		);
	}

	/**
	 * One swatch button (drawn by swatch kind), with its preview data.
	 *
	 * @param WC_Product $product    Product.
	 * @param array      $option     Option from PersoNailit_Shop_Swatches::build_options().
	 * @param bool       $is_current Whether it's the option shown while the list is closed.
	 * @return string
	 */
	private function get_swatch_html( $product, array $option, $is_current = false ) {

		$kind = isset( $option['swatch']['kind'] ) ? $option['swatch']['kind'] : PersoNailit_Element_Choice_Interface::SWATCH_TEXT;

		$attributes = array(
			'type'          => 'button',
			'class'         => 'personailit-ls-swatch personailit-ls-swatch--' . $kind
				. ( $is_current ? ' is-current' : '' )
				. ( $option['is_default'] ? ' is-selected' : '' ),
			'title'         => $option['label'],
			'aria-label'    => $option['label'],
			'aria-pressed'  => $option['is_default'] ? 'true' : 'false',
			'data-value-id' => $option['id'],
		);

		// The option's own image and price (the script combines them).
		$image = $option['image_id'] ? $this->get_image_data( $option['image_id'] ) : array();

		if ( $image ) {
			$attributes['data-image-src']    = $image['image'];
			$attributes['data-image-srcset'] = $image['imageSrcset'];
			$attributes['data-image-sizes']  = $image['imageSizes'];
		}

		if ( null !== $option['price'] ) {
			$attributes['data-price-html'] = $this->get_price_html( $product, $option['price'], $option['regular_price'] );
		}

		$inner = '';

		if ( PersoNailit_Element_Choice_Interface::SWATCH_COLOR === $kind ) {

			$hex = isset( $option['swatch']['value'] ) ? sanitize_hex_color( $option['swatch']['value'] ) : '';

			$attributes['style'] = '--pi-ls-color:' . ( $hex ? $hex : '#ffffff' );

		} elseif ( PersoNailit_Element_Choice_Interface::SWATCH_IMAGE === $kind && ! empty( $option['swatch']['image_id'] ) ) {

			$inner = wp_get_attachment_image(
				(int) $option['swatch']['image_id'],
				'thumbnail',
				false,
				array(
					'alt'     => '',
					'loading' => 'lazy',
				)
			);

		} else {
			$inner = '<span class="personailit-ls-swatch-text">' . esc_html( $option['label'] ) . '</span>';
		}

		$html = '<button';

		foreach ( $attributes as $name => $value ) {
			$html .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}

		return $html . '>' . $inner . '</button>';
	}

	/**
	 * An option's price HTML, like WooCommerce shows prices in the loop.
	 *
	 * @param WC_Product $product       Product.
	 * @param float      $price         Price to show.
	 * @param float|null $regular_price Price before sale (null when not on sale).
	 * @return string
	 */
	private function get_price_html( $product, $price, $regular_price ) {

		$display = wc_get_price_to_display( $product, array( 'price' => $price ) );

		$html = null !== $regular_price
			? wc_format_sale_price( wc_get_price_to_display( $product, array( 'price' => $regular_price ) ), $display )
			: wc_price( $display );

		return $html . $product->get_price_suffix( $price );
	}

	/**
	 * Whether the product page shows the chosen option's name ("Show selected label").
	 *
	 * @param array $element Previewed element.
	 * @return bool
	 */
	private function is_selected_label_visible( array $element ) {

		$registry = ( new PersoNailit_Elements() )->get_elements();
		$type     = $element['type'];

		if ( ! isset( $registry[ $type ]['class'] ) || ! class_exists( $registry[ $type ]['class'] ) ) {
			return true;
		}

		$instance = new $registry[ $type ]['class']();

		if ( ! $instance instanceof PersoNailit_Element_Defaults_Interface ) {
			return true;
		}

		$defaults = $instance->get_default_settings();

		if ( ! isset( $defaults['show_selected_label'] ) ) {
			return true;
		}

		return 'yes' === PersoNailit_Settings::resolve_element_default( $type, 'show_selected_label', $defaults['show_selected_label'] );
	}

	/**
	 * The element's title as the product page shows it, without a trailing colon.
	 *
	 * @param array $element Previewed element.
	 * @return string
	 */
	private function get_group_label( array $element ) {

		$settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
		$registry = ( new PersoNailit_Elements() )->get_elements();
		$type     = $element['type'];
		$title    = isset( $registry[ $type ]['label'] ) ? $registry[ $type ]['label'] : '';

		if ( isset( $registry[ $type ]['class'] ) && class_exists( $registry[ $type ]['class'] ) ) {

			$instance = new $registry[ $type ]['class']();

			if ( $instance instanceof PersoNailit_Element_Defaults_Interface ) {

				$defaults = $instance->get_default_settings();

				if ( ! empty( $defaults['title'] ) ) {
					$title = PersoNailit_Settings::resolve_element_default( $type, 'title', $defaults['title'] );
				}
			}
		}

		$title = PersoNailit_Element_Instance_Settings::resolve_title( $settings, $title );

		return rtrim( trim( (string) $title ), ": \t" );
	}
}
