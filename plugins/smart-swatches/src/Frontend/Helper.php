<?php
/**
 * The Helper class for frontend functionality.
 *
 * @package    smart-swatches
 * @subpackage smart-swatches/Frontend
 * @author     ShapedPlugin <support@shapedplugin.com>
 */

namespace ShapedPlugin\SmartSwatches\Frontend;

use ShapedPlugin\SmartSwatches\Core\Edition;

use ShapedPlugin\SmartSwatches\Domain\TermSwatch;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Helper class for frontend functionality.
 *
 * This class contains methods for handling frontend operations.
 *
 * @since 1.0.0
 */
class Helper {
	/**
	 * Defaults value of options.
	 *
	 * The values Smart Swatches 1.0.x rendered with (stock info off, 15 px tooltip text, left-aligned
	 * shop swatches…). Upgraded stores resolve every key missing from their saved option to these, so
	 * nothing changes on the storefront after the update (shop swatches were always centred in 1.0.x). Keys 1.0.x did not have keep the values Pro
	 * 1.x used, which match what those features showed when off.
	 *
	 * @var array
	 */
	public $defaults = array(
		'dropdwon_to_button'            => '1',
		'dropdwon_to_image'             => '0',
		'disable_attr_style'            => 'blur',
		'cross_color'                   => '#FF0000',
		'disable_stock_out'             => '0',
		'clear_reselect'                => '1',
		'variation_stock_info'          => '0',
		'generate_variation_url'        => '0',
		'variation_threshold'           => '30',
		'swatch_active_on'              => 'on_click',
		'swatch_widget'                 => '0',
		'thumbnails_sizes'              => 'thumbnail',
		'swatch_border'                 => array(
			'color'     => '#dddddd',
			'color2'    => '#0085BA',
			'color3'    => '#0085BA',
			'all'       => 1,
			'radius'    => 2,
			'all_hover' => 2,
		),
		'swatch_bg_color'               => array(
			'color'        => '#FFFFFF',
			'hover_color'  => '#FF9A02',
			'active_color' => '#FFFFFF',
		),
		'swatch_font_size'              => '13',
		'display_per_view'              => '5',
		'swatch_text_color'             => array(
			'color'        => '#444444',
			'hover_color'  => '#FFFFFF',
			'active_color' => '#FF9A02',
		),
		'show_variation_label'          => '0',
		'vari_label_separator'          => ':',
		'tooltip'                       => '1',
		'tooltip_display'               => 'both',
		'tooltip_position'              => 'top',
		'tooltip_effect'                => 'grow',
		'tooltip_font_size'             => '15',
		'tooltip_color'                 => array(
			'color'    => '#FFFFFF',
			'bg_color' => '#616161',
		),
		'tooltip_padding'               => array(
			'top'    => '2',
			'right'  => '2',
			'bottom' => '2',
			'left'   => '2',
			'unit'   => 'px',
		),
		'show_image_tooltip'            => '1',
		'tooltip_sizes'                 => 'smart_swatches_tooltip_size',
		'tooltip_max_width'             => '220',
		'archive_swatch'                => '1',
		'override_product_page_style'   => '0',
		'swatch_postion'                => 'before_price',
		'swatch_alignment'              => 'center', // 1.0.x always centred shop swatches.
		'attr_limit'                    => '5',
		'attr_thumbnail_size'           => 'thumbnail',
		'check_global_size'             => false,
		'attr_box_size'                 => array(
			'width'  => '30',
			'height' => '30',
			'unit'   => 'px',
		),
		'attr_box_size_for_shop'        => array(
			'width'  => '30',
			'height' => '30',
			'unit'   => 'px',
		),
		'shop_swatch_border'            => array(
			'color'     => '#dddddd',
			'color2'    => '#0085BA',
			'color3'    => '#0085BA',
			'all'       => 1,
			'radius'    => 2,
			'all_hover' => 2,
		),
		'shop_swatch_bg'                => array(
			'color'        => '#dddddd',
			'hover_color'  => '#0085BA',
			'active_color' => '#0085BA',
		),
		'shop_swatch_font_size'         => '18',
		'shop_swatch_text_color'        => array(
			'color'        => '#444444',
			'hover_color'  => '#FFFFFF',
			'active_color' => '#FFFFFF',
		),
		'swatch_padding'                => array(
			'width'  => '1',
			'height' => '1',
			'unit'   => 'px',
		),
		'shop_swatch_padding'           => array(
			'width'  => '1',
			'height' => '1',
			'unit'   => 'px',
		),
		'button_swatch_padding'         => array(
			'width'  => '5',
			'height' => '12',
			'unit'   => 'px',
		),
		'shop_button_swatch_padding'    => array(
			'width'  => '5',
			'height' => '12',
			'unit'   => 'px',
		),
		'swatch_margin'                 => array(
			'top'    => '0',
			'right'  => '0',
			'bottom' => '0',
			'left'   => '0',
			'unit'   => 'px',
		),
		'shop_variation_label'          => '0',
		'catalog_mode'                  => '0',
		'catalog_mode_hide_add_to_cart' => '0',
		'catalog_mode_hide_price'       => '0',
		'attr_display'                  => 'product_attr',
		'catalog_attr_rules'            => '', // Scalar on purpose — see wp_parse_args_recursive() trap in the plan.
		'advanced_tabbed'               => array(
			'disable_style'  => 0,
			'additional_css' => '',
			'license_key'    => '',
		),
	);
	/**
	 * This function returns true if current page is product type page
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function add_product_settings() {
		return apply_filters(
			'smart_swatches_requires_global_settings',
			is_product()
		);
	}

	/**
	 * This function returns true if current page is shop/archive type page
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function add_shop_settings() {
		return apply_filters(
			'smart_swatches_requires_shop_settings',
			is_shop() || is_product_category() || is_product_taxonomy()
		);
	}
	/**
	 * Get attribute type.
	 *
	 * @param array $attribute Attributes.
	 * @return string
	 */
	public function get_attribute_type( $attribute ) {
		if ( taxonomy_exists( $attribute ) ) {
			$attribute_taxonomies = wc_get_attribute_taxonomies();
			foreach ( $attribute_taxonomies as $tax ) {
				if ( 'pa_' . $tax->attribute_name === $attribute ) {
					// Image with Label is a Pro type: the free edition renders it as Image.
					return Edition::attribute_type( $tax->attribute_type );
				}
			}
		}
	}
	/**
	 * Get filtered attributes.
	 *
	 * @param  int   $product_id  product id.
	 * @param  array $args variation defaults.
	 * @param  int   $attr_limit  Number of terms to keep.
	 * @return array
	 */
	public function get_attr_data( $product_id, $args, $attr_limit ) {
		$after_specific  = array();
		$attr_terms      = \wc_get_product_terms( $product_id, strtolower( $args['attribute'] ), array( 'fields' => 'all' ) );
		$converted_array = array();
		foreach ( $attr_terms as $term ) {
			$converted_array[] = (array) $term;
		}
		if ( ! empty( $converted_array ) ) {
			$specific_values = $args['options'];
			$after_specific  = array_filter(
				$converted_array,
				function ( $item ) use ( $specific_values ) {
					return in_array( $item['slug'], $specific_values ); // phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict -- 1.x matching kept (numeric slugs).
				}
			);
		} else {
			$after_specific = $args['options'];
		}

		if ( ! empty( $attr_limit ) && $attr_limit < count( $after_specific ) && $after_specific > 0 && ! is_product() ) {
			/* translators: %1$1s, %3$3s: Html Tag, %2$2s: Extra attribute count */
			$more_link = sprintf( __( '%1$1s %2$2s More %3$3s', 'smart-swatches' ), '<a href="' . esc_url( get_permalink( $product_id ) ) . '">', ( count( $after_specific ) - $attr_limit ), '</a>' );
			return array(
				'attributes' => array_splice( $after_specific, 0, $attr_limit ),
				'more_link'  => $more_link,
			);
		}
		return array(
			'attributes' => $after_specific,
			'more_link'  => '',
		);
	}


	/**
	 * Get variation_by_attribute_name_value.
	 *
	 * @param  array  $available_variations  available variation.
	 * @param  string $attribute_name attribute name.
	 * @param  string $slug slug.
	 * @return array
	 */
	public function get_variation_by_attribute_name_value( $available_variations, $attribute_name, $slug ) {
		return array_reduce(
			(array) $available_variations,
			function ( $item, $variation ) use ( $attribute_name, $slug ) {

				// A variation made before the attribute was added has no value for it.
				if ( isset( $variation['attributes'][ $attribute_name ] ) && $variation['attributes'][ $attribute_name ] === $slug ) {
					$item = $variation;
				}

				return $item;
			},
			array()
		);
	}

	/**
	 * Get available variations data
	 *
	 * @param  object $product product.
	 * @param  bool   $light   Leave out the price and stock HTML (empty strings): the 2.0 swatches don't
	 *                         read them, and they cost a price calculation per variation.
	 * @return array
	 */
	public function get_available_variations( $product, $light = false ) {
		if ( ! $product instanceof \WC_Product ) {
			return array();
		}
		$variation_ids        = $product->get_children();
		$available_variations = array();
		if ( $variation_ids ) {
			_prime_post_caches( $variation_ids );
		}
		foreach ( $variation_ids as $variation_id ) {
			$variation = wc_get_product( $variation_id );
			if ( ! $variation ) {
				continue;
			}
			// Disabled variations (and ones without a price) are left out, as WooCommerce's own list
			// leaves them out (same filter).
			if ( apply_filters( 'woocommerce_hide_invisible_variations', true, $product->get_id(), $variation ) && ! $variation->variation_is_visible() ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's filter.
				continue;
			}
			$available_variation    = array(
				'attributes'           => $variation->get_variation_attributes(),
				'image_id'             => $variation->get_image_id(),
				'is_in_stock'          => $variation->is_in_stock(),
				'is_purchasable'       => $variation->is_purchasable(),
				'variation_id'         => $variation->get_id(),
				'variation_image_id'   => $variation->get_image_id(),
				'stock_quantity'       => $variation->get_stock_quantity(),
				'product_id'           => $product->get_id(),
				'availability_html'    => $light ? '' : wc_get_stock_html( $variation ),
				'price_html'           => $light ? '' : '<span class="price">' . $variation->get_price_html() . '</span>',
				'variation_is_active'  => $variation->variation_is_active(),
				'variation_is_visible' => $variation->variation_is_visible(),
			);
			$available_variations[] = $available_variation;

		}
		$available_variation = array_values( array_filter( $available_variations ) );
		return $available_variation;
	}

	/**
	 * Generates HTML markup for smart swatches based on provided parameters.
	 *
	 * @param array  $term Term data including 'term_id', 'name', and 'slug'.
	 * @param array  $args Additional arguments for generating swatches.
	 * @param array  $available_variations Array of available variations.
	 * @param string $common_style Common CSS styles for the swatch.
	 * @param string $tooltip_class CSS class for tooltip.
	 * @param array  $settings Settings for the smart swatches.
	 * @param string $get_attribute_name Name of the attribute.
	 * @param string $type Type of swatch ('color', 'image', 'image_with_label', 'auto_convert_image', 'auto_convert_button').
	 * @param string $swatches_image_size Optional. Size of the swatches image.
	 * @param string $tooltip_type Tooltip type.
	 * @return string HTML markup for the smart swatches.
	 */
	public function generate_smart_swatch_html( $term, $args, $available_variations, $common_style, $tooltip_class, $settings, $get_attribute_name, $type, $swatches_image_size = '', $tooltip_type = 'none' ) {
		if ( isset( $term['term_id'] ) ) {
			$term_id             = isset( $term['term_id'] ) ? $term['term_id'] : '';
			$term_name           = ! empty( $term['name'] ) ? $term['name'] : '';
			$slug                = ! empty( $term['slug'] ) ? $term['slug'] : '';
			$meta_key            = 'ssp_attribute_options_' . $args['attribute'];
			$meta                = get_term_meta( $term_id, $meta_key, true );
			$tooltip_text        = ! empty( $meta['tooltip_text'] ) ? $meta['tooltip_text'] : $term_name;
			$tooltip_image       = ! empty( $meta['tooltip_image'] ) ?
			attachment_url_to_postid( $meta['tooltip_image'] ) : '';
			$tooltip_text_markup = 'text' === $tooltip_type || 'text_image' === $tooltip_type ? '<span class="smart-swatch-tooltip-inner-text">' . esc_html( $tooltip_text ) . '</span> ' : '';
		} else {
			$slug                = $term;
			$term_name           = $term;
			$tooltip_text        = $term;
			$meta                = array();
			$tooltip_image       = '';
			$tooltip_text_markup = '<span class="smart-swatch-tooltip-inner-text">' . esc_html( $tooltip_text ) . '</span> ';
		}
		$current_data         = $this->get_variation_by_attribute_name_value( $available_variations, $get_attribute_name, $slug );
		$stock_info           = '';
		$tooltip_sizes        = ! empty( $settings['tooltip_sizes'] ) ? $settings['tooltip_sizes'] : '';
		$stock_quantity       = isset( $current_data['stock_quantity'] ) ? $current_data['stock_quantity'] : '';
		$items_class          = 'sp-smart-swatches-item ' . $tooltip_class;
		$tooltip_image_markup = '';
		$inner_style          = '';
		$button_text          = '';
		if ( $settings['variation_stock_info'] && ! empty( $stock_quantity ) ) {
			$stock_info = '<div class="sp-smart-swatches-stock-info sp-smart-swatches-style-top">' . esc_attr( $stock_quantity ) . '</div>';
		}
		switch ( $type ) {
			case 'color':
				$color_meta   = $meta;
				$color_type   = isset( $color_meta['color_type'] ) && Edition::is_pro() ? $color_meta['color_type'] : 'single_color';
				$multi_color  = isset( $color_meta['multi_color'] ) ? $color_meta['multi_color'] : array(
					'color-1' => '',
					'color-2' => '',
				);
				$single_color = isset( $color_meta['single_color'] ) ? $color_meta['single_color'] : '#02ff67';
				$inner_style  = ( 'multi_color' === $color_type ) ? 'background: linear-gradient(135deg, ' . TermSwatch::css_color( isset( $multi_color['color-1'] ) ? $multi_color['color-1'] : '' ) . ' 50%, ' . TermSwatch::css_color( isset( $multi_color['color-2'] ) ? $multi_color['color-2'] : '' ) . ' 50%);' : 'background:' . TermSwatch::css_color( $single_color ) . ';';
				if ( $settings['tooltip'] && ( 'image' === $tooltip_type || 'text_image' === $tooltip_type ) ) {
					$image_id = empty( $tooltip_image ) && ! empty( $current_data['image_id'] ) ? $current_data['image_id'] : $tooltip_image;
					if ( ! empty( $image_id ) ) {
						$image_url            = wp_get_attachment_image_url( $image_id, $tooltip_sizes );
						$tooltip_image_markup = "<span class='smart-swatch-tooltip-inner-img'><img src='" . esc_url( $image_url ) . "'/></span>";
					}
				}
				break;
			case 'image':
				$image_key = 'smart_swatch_image';
				$image     = isset( $meta[ $image_key ] ) ? $meta[ $image_key ] : '';
				if ( filter_var( $image, FILTER_VALIDATE_URL ) ) {
					// $image is a URL.
					$image     = attachment_url_to_postid( $image );
					$image_url = wp_get_attachment_image_url( $image, $swatches_image_size );
				} else {
					// $image is an attachment ID.
					$image_url = wp_get_attachment_image_url( $image, $swatches_image_size );
				}
				$inner_style  = "background-image:url('" . esc_url( $image_url ) . "');background-size:cover;";
				$items_class .= ' sp-smart-swatch-image-option';
				$image_url    = ! empty( $tooltip_image ) ? wp_get_attachment_image_url( $tooltip_image, 'smart_swatches_tooltip_size' ) : $image_url;
				if ( ! empty( $image_url ) && $settings['tooltip'] && ( 'image' === $tooltip_type || 'text_image' === $tooltip_type ) ) {
					$tooltip_image_markup = "<span class='smart-swatch-tooltip-inner-img'><img src='" . esc_url( $image_url ) . "'/></span>";
				}
				break;
			case 'image_with_label':
				$image_key = 'smart_swatch_image';
				$image     = isset( $meta[ $image_key ] ) ? $meta[ $image_key ] : '';
				if ( filter_var( $image, FILTER_VALIDATE_URL ) ) {
					// $image is a URL
					$image     = attachment_url_to_postid( $image );
					$image_url = wp_get_attachment_image_url( $image, $swatches_image_size );
				} else {
					// $image is an attachment ID
					$image_url = wp_get_attachment_image_url( $image, $swatches_image_size );
				}
				$inner_style  = "background-image:url('" . esc_url( $image_url ) . "');background-size:cover; padding-right:5px;";
				$items_class .= ' sp-smart-swatch-image-option sp-smart-swatch-image-option-with-label';
				$image_url    = ! empty( $tooltip_image ) ? wp_get_attachment_image_url( $tooltip_image, $tooltip_sizes ) : $image_url;
				if ( ! empty( $image_url ) && $settings['tooltip'] && ( 'image' === $tooltip_type || 'text_image' === $tooltip_type ) ) {
					$tooltip_image_markup = "<span class='smart-swatch-tooltip-inner-img'><img src='" . esc_url( $image_url ) . "'/></span>";
				}
				break;
			case 'auto_convert_image':
				$image_id     = ! empty( $current_data['image_id'] ) ? $current_data['image_id'] : '';
				$image_url    = wp_get_attachment_image_url( $image_id, $swatches_image_size );
				$inner_style  = "background-image:url('" . esc_url( $image_url ) . "');background-size:cover;";
				$tooltip_type =
				$items_class .= ' sp-smart-swatch-image-option';
				if ( ! empty( $image_url ) && $settings['tooltip'] && $settings['show_image_tooltip'] ) {
					$tooltip_type         = 'text_image';
					$tooltip_image_markup = "<span class='smart-swatch-tooltip-inner-img'><img src='" . esc_url( $image_url ) . "'/></span>";
				}
				break;
			case 'label':
				$image_id     = ! empty( $current_data['image_id'] ) ? $current_data['image_id'] : '';
				$image_url    = wp_get_attachment_image_url( $image_id, $swatches_image_size );
				$items_class .= ' sp-smart-swatch-image-option sp-smart-swatch-label-option';
				$image_url    = ! empty( $tooltip_image ) ? wp_get_attachment_image_url( $image_id, $tooltip_sizes ) : $image_url;
				if ( ! empty( $image_url ) && $settings['tooltip'] && ( 'image' === $tooltip_type || 'text_image' === $tooltip_type ) ) {
					$tooltip_image_markup = "<span class='smart-swatch-tooltip-inner-img'><img src='" . esc_url( $image_url ) . "'/></span>";
				}
				break;
			case 'auto_convert_button':
				$items_class .= ' sp-smart-swatch-label-option';
				$image_id     = ! empty( $current_data['image_id'] ) ? $current_data['image_id'] : '';
				$image_url    = wp_get_attachment_image_url( $image_id, $swatches_image_size );
				$tooltip_type = $settings['tooltip'] ? 'text' : '';
				if ( ! empty( $image_url ) && $settings['tooltip'] && $settings['show_image_tooltip'] ) {
					$tooltip_type         = 'text_image';
					$tooltip_image_markup = "<span class='smart-swatch-tooltip-inner-img'><img src='" . esc_url( $image_url ) . "'/></span>";
				}
				break;
			default:
				// Handle default case.
				break;
		}

		$safe_term_name = wp_strip_all_tags( $term_name );
		$html           = "<div class='$items_class' data-stock='" . esc_attr( $stock_quantity ) . "' data-slug='" . esc_attr( $slug ) . "' title='" . esc_attr( $safe_term_name ) . "' data-title='" . esc_attr( $safe_term_name ) . "' style='" . esc_attr( $common_style ) . "'>";
		if ( ! empty( $inner_style ) || ! empty( $stock_info ) ) {
				$html .= "<div class='sp-smart-swatches-inner' style='" . esc_attr( $inner_style ) . "'>";
				$html .= $stock_info;
				$html .= '</div>';
		}
		if ( $settings['tooltip'] && ( ! empty( $tooltip_text_markup ) || ! empty( $tooltip_image_markup ) ) && 'none' !== $tooltip_type ) {
				$html .= '<span class="smart-swatch-tooltip-inner">
                   ' . $tooltip_image_markup . $tooltip_text_markup . '
                </span>';
		}

		if ( 'image_with_label' === $type || 'auto_convert_button' === $type || 'label' === $type ) {
			$html .= '<div class="sp-smart-swatches-item-text">' . esc_html( $term_name ) . '</div>';
		}
		$html .= '</div>';

		return $html;
	}
	/**
	 * Recursively merges user-defined arguments with default values.
	 *
	 * @param mixed $args User-defined arguments. Can be an array or a string.
	 * @param mixed $defaults Default values. Can be an array or a string.
	 * @return array The merged array of user-defined arguments and default values.
	 */
	public function wp_parse_args_recursive( $args, $defaults ) {
		// Merge the arrays recursively.
		$parsed_args = $defaults;

		foreach ( $defaults as $key => $default ) {
			// If both the default and the argument value are arrays, merge them recursively.
			if ( isset( $defaults[ $key ] ) && is_array( $default ) && isset( $args[ $key ] ) ) {
				$parsed_args[ $key ] = $this->wp_parse_args_recursive( $args[ $key ], $default );
			} else {
				// Otherwise, override the default with the argument value.
				$parsed_args[ $key ] = isset( $args[ $key ] ) ? $args[ $key ] : $default;
			}
		}

		return $parsed_args;
	}

	/**
	 * Generates HTML markup for radio input smart swatches based on provided parameters.
	 *
	 * @param mixed  $term Term data or term slug.
	 * @param array  $args Additional arguments for generating swatches.
	 * @param array  $available_variations Array of available variations.
	 * @param string $get_attribute_name Name of the attribute.
	 * @param int    $product_id Product ID.
	 * @return string HTML markup for the radio input smart swatches.
	 */
	public function generate_smart_swatch_radio_input_html( $term, $args, $available_variations, $get_attribute_name, $product_id ) {
		$html = '';
		if ( isset( $term['term_id'] ) ) {
			$term_id      = $term['term_id'];
			$term_name    = ! empty( $term['name'] ) ? $term['name'] : '';
			$slug         = ! empty( $term['slug'] ) ? $term['slug'] : '';
			$image_meta   = get_term_meta( $term_id, 'ssp_attribute_options_' . $args['attribute'], true );
			$tooltip_text = isset( $image_meta['tooltip_text'] ) ? $image_meta['tooltip_text'] : $term_name;
			$current_data = $this->get_variation_by_attribute_name_value( $available_variations, $get_attribute_name, $slug );
		} else {
			$slug      = $term;
			$term_name = $term;
		}
		$html .= '<label class="sp-smart-swatches-item-radio-input-wrapper sp-smart-swatches-label" for="swatch_radio_' . esc_attr( $get_attribute_name . $product_id . $slug ) . '"> <input name="swatch_radio_' . esc_attr( $get_attribute_name . $product_id ) . '" id="swatch_radio_' . esc_attr( $get_attribute_name . $product_id . $slug ) . '" class="sp-smart-swatches-item-radio-input sp-smart-swatches-item" type="radio" value="' . esc_attr( $term_name ) . '" data-slug="' . esc_attr( $slug ) . '" data-title="' . esc_attr( $slug ) . '" data-value="' . esc_attr( $slug ) . '" /><span class="variable-item-radio-value-wrapper">' . esc_html( $term_name ) . '</span></label>';
		return $html;
	}


	/**
	 * Add image sizes.
	 *
	 * @return void
	 */
	public function add_image_sizes() {
		add_image_size( 'smart_swatches_image_size', 50, 50, 1 );
		add_image_size( 'smart_swatches_tooltip_size', 100, 100, 1 );
	}
}
