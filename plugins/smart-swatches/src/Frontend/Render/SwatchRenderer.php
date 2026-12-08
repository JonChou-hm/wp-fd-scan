<?php
/**
 * Swatch markup for one attribute of a variable product (docs/redevelopment/PLAN.md Phase 5b).
 *
 * Replaces 1.1.7's Frontend::generate_*_html and Helper::generate_smart_swatch_html. The markup keeps
 * every 1.x class, data attribute and element order (PLAN §6.5): themes, add-ons and the 1.x script
 * depend on them. Additions:
 * - ARIA: the container is a focusable radiogroup named after the attribute, each swatch a radio with
 *   its own name and id; resources/js/frontend/a11y.js keeps the states and `aria-activedescendant` in
 *   sync and adds arrow-key navigation. The swatches themselves never take focus: 1.x draws the
 *   selection as an outline, and themes that reset `:focus { outline: 0 }` (Kadence, OceanWP) would
 *   hide the selected swatch after a click.
 * - Fixes of Appendix A §7.11: the tooltip switch is decided per render instead of being overwritten by
 *   the first one; auto-converted swatches use the swatch image size (1.x passed the tooltip type as
 *   the image size, so they loaded full-size images; their tooltips stay as 1.x showed them);
 *   button swatches show their own tooltip image; image URLs resolve to attachments once per request;
 *   the radio markup is escaped.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Frontend\Render;

use ShapedPlugin\SmartSwatches\Core\Edition;

use ShapedPlugin\SmartSwatches\Domain\AttributeSettings;
use ShapedPlugin\SmartSwatches\Domain\ColorNames;
use ShapedPlugin\SmartSwatches\Domain\ImageSubsizes;
use ShapedPlugin\SmartSwatches\Domain\Onboarding;
use ShapedPlugin\SmartSwatches\Domain\TermSwatch;

use ShapedPlugin\SmartSwatches\Frontend\Helper;
use ShapedPlugin\SmartSwatches\Settings\InstallProfile;
use ShapedPlugin\SmartSwatches\Settings\Repository;
use ShapedPlugin\SmartSwatches\Settings\Types;
use WC_Product;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Swatch renderer.
 */
final class SwatchRenderer {

	/**
	 * Swatch types rendered as swatches (others are auto-converted or left as dropdowns).
	 */
	const SWATCH_TYPES = array( 'color', 'image', 'img_with_label', 'label' );

	/**
	 * Settings.
	 *
	 * @var Repository
	 */
	private $settings;

	/**
	 * 1.x helper (attribute types, terms, variations).
	 *
	 * @var Helper
	 */
	private $helper;

	/**
	 * Attachment ids by image URL, for this request.
	 *
	 * @var array
	 */
	private $attachment_ids = array();

	/**
	 * Variations by product (and its variation IDs), for this request.
	 *
	 * @var array
	 */
	private $variations = array();

	/**
	 * 2.0 look (memoised).
	 *
	 * @var bool|null
	 */
	private $v2 = null;

	/**
	 * Constructor.
	 *
	 * @param Repository $settings Settings.
	 * @param Helper     $helper   1.x helper.
	 */
	public function __construct( Repository $settings, Helper $helper ) {
		$this->settings = $settings;
		$this->helper   = $helper;
	}

	/**
	 * Swatches for one attribute: the hidden 1.x select wrapper followed by the swatch container, or
	 * WooCommerce's own select when the attribute shows as a dropdown.
	 *
	 * @param string     $select_html WooCommerce's select markup.
	 * @param array      $args        wc_dropdown_variation_attribute_options() arguments.
	 * @param WC_Product $product     Product.
	 * @return string
	 */
	public function render( $select_html, array $args, $product ) {
		if ( ! $product instanceof WC_Product ) {
			return $select_html;
		}
		$attribute    = strtolower( $args['attribute'] );
		$type         = $this->helper->get_attribute_type( $attribute );
		$options      = $this->attribute_options( $product, $attribute );
		$product_page = $this->helper->add_product_settings();
		$context      = array(
			'product_page' => $product_page,
			// The product page's own form, not a card on it (related products, upsells): only this
			// one follows "Product Pages".
			'main_form'    => $product_page && $product->get_id() === get_queried_object_id(),
			'tooltip'      => $this->tooltips_here(),
		);
		// "Product Pages" off (Setup Wizard): the product's own form keeps WooCommerce's dropdowns;
		// cards on the page (related products) are not affected.
		if ( $context['main_form'] && ! $this->settings->get( 'product_swatches_enabled' ) ) {
			return $select_html;
		}

		switch ( $type ) {
			case 'color':
			case 'image':
			case 'img_with_label':
			case 'label':
				$html = $this->swatches( $type, $args, $product, $options, $context );
				break;
			case 'radio_btn':
				$html = $this->radios( $args, $product );
				break;
			default:
				$html = $this->auto_converted( $args, $product, $options, $context );
		}

		if ( '' === $html ) {
			return $select_html;
		}
		if ( $context['main_form'] ) {
			Onboarding::viewed_product_page();
		}
		return '<div class="sp-smart-hidden-select">' . $select_html . '</div>' . $html;
	}

	/**
	 * Whether tooltips show in this context (1.x decided this once per request by overwriting the setting).
	 *
	 * @return bool
	 */
	private function tooltips_here() {
		if ( ! $this->settings->get( 'tooltips_enabled' ) ) {
			return false;
		}
		$display = $this->settings->get( 'tooltip_display' );
		$product = $this->helper->add_product_settings();
		return 'both' === $display || ( 'product' === $display && $product ) || ( 'shop' === $display && ! $product );
	}

	/**
	 * Per-attribute swatch settings (1.x option `smart_swatches_smart_swatches_attr_{id}`).
	 *
	 * @param WC_Product $product   Product.
	 * @param string     $attribute Attribute name.
	 * @return array
	 */
	private function attribute_options( $product, $attribute ) {
		$attributes = $product->get_attributes();
		$id         = isset( $attributes[ $attribute ] ) ? $attributes[ $attribute ]->get_id() : 0;
		$stored     = get_option( 'smart_swatches_smart_swatches_attr_' . $id );
		$stored     = is_array( $stored ) ? $stored : array();
		if ( ! $id && ! taxonomy_exists( $attribute ) ) {
			$stored = $this->local_styles( $attribute );
		}
		$options = array(
			'shape'        => isset( $stored['attr_shape'] ) ? $stored['attr_shape'] : AttributeSettings::defaults()['shape'],
			// '' = the attribute has no size of its own (frame_style() falls back).
			'size'         => isset( $stored['attr_shape_size'] ) && is_numeric( $stored['attr_shape_size'] ) ? (string) $stored['attr_shape_size'] : '',
			'product_show' => isset( $stored['product_page_show_style'] ) ? $stored['product_page_show_style'] : 'default',
			'shop_show'    => isset( $stored['shop_page_show_style'] ) ? $stored['shop_page_show_style'] : 'default',
			'tooltip_type' => isset( $stored['tooltip_type'] ) ? $stored['tooltip_type'] : ( $this->settings->get( 'tooltips_enabled' ) ? 'text' : 'none' ),
		);
		if ( ! Edition::is_pro() ) {
			// Free edition: Wrap (+N more) and shop display styles are Pro, as are Text & Image tooltips.
			$options['product_show'] = Edition::product_style( $options['product_show'] );
			$options['shop_show']    = 'default';
			$options['tooltip_type'] = Edition::tooltip_type( $options['tooltip_type'] );
		}
		return $options;
	}

	/**
	 * Display styles of a product's own (local) attribute, which has no settings of its own: those of
	 * the global attribute with the same name or label (Products › Attributes), as the live preview's
	 * rows draw them, so Swatches Per View reaches every attribute. None matching: Default.
	 *
	 * @param string $attribute Local attribute name.
	 * @return array Stored settings with the two display styles only.
	 */
	private function local_styles( $attribute ) {
		$name = sanitize_title( $attribute );
		$id   = wc_attribute_taxonomy_id_by_name( $name );
		if ( ! $id ) {
			foreach ( wc_get_attribute_taxonomies() as $taxonomy ) {
				if ( sanitize_title( $taxonomy->attribute_label ) === $name ) {
					$id = (int) $taxonomy->attribute_id;
					break;
				}
			}
		}
		$stored = $id ? get_option( 'smart_swatches_smart_swatches_attr_' . $id ) : false;
		return is_array( $stored ) ? array_intersect_key( $stored, array_flip( array( 'product_page_show_style', 'shop_page_show_style' ) ) ) : array();
	}

	/**
	 * Inline frame style of colour and image swatches: size and shape (1.x `$common_style`).
	 *
	 * @param array $options Attribute options.
	 * @param array $context Render context.
	 * @return string
	 */
	private function frame_style( array $options, array $context ) {
		$radius = $this->shape_radius( $options['shape'], $context );
		$size   = $this->frame_size( $options['size'], $context['product_page'] );
		$style  = 'min-width:' . $size['width'] . 'px;min-height:' . $size['height'] . 'px;';
		// 1.x left the radius out for shapes it did not know (the swatch kept the stylesheet radius).
		return $style . ( null !== $radius ? 'border-radius:' . $radius . ';' : 'border-radius:;' );
	}

	/**
	 * Corner radius of an attribute shape (null for a shape 1.x did not know). In the 2.0 look Rounded
	 * takes Swatch Border Radius, as button swatches do: the product page's, or the shop's own on cards
	 * with their own styles. 1.x drew it at 3 px, which upgraded stores in the 1.x look keep.
	 *
	 * @param string $shape   Attribute shape: circle | square | radius.
	 * @param array  $context Render context.
	 * @return string|null
	 */
	private function shape_radius( $shape, array $context ) {
		if ( 'circle' === $shape ) {
			return '100%';
		}
		if ( 'square' === $shape ) {
			return '0px';
		}
		if ( 'radius' !== $shape ) {
			return null;
		}
		if ( ! $this->v2() ) {
			return '3px';
		}
		return absint( $this->settings->get( $this->style_key( 'border_radius', $context ) ) ) . 'px';
	}

	/**
	 * Key of a swatch style the shop has its own copy of: the shop's (`shop_` + key) on cards with
	 * their own styles ("Use Product Page Styles" off), otherwise the product page's.
	 *
	 * @param string $key     Product page key.
	 * @param array  $context Render context.
	 * @return string
	 */
	private function style_key( $key, array $context ) {
		return ! $context['product_page'] && ! $this->settings->get( 'shop_use_product_styles' ) ? 'shop_' . $key : $key;
	}

	/**
	 * Inline style of the image of an Image with Label swatch in the 2.0 look: the size colour and image
	 * swatches take (frame_size()) and the attribute's shape.
	 *
	 * @param array $options Attribute options.
	 * @param array $context Render context.
	 * @return string
	 */
	private function label_image_style( array $options, array $context ) {
		$radius = $this->shape_radius( $options['shape'], $context );
		$size   = $this->frame_size( $options['size'], $context['product_page'] );
		$style  = 'width:' . absint( $size['width'] ) . 'px;height:' . absint( $size['height'] ) . 'px;padding:0;';
		return $style . ( null !== $radius ? 'border-radius:' . $radius . ';' : '' );
	}

	/**
	 * Size of colour and image swatches, as 1.x sized them (PLAN §6.4 #5–6; the live preview mirrors it
	 * in resources/js/admin/settings/preview/attributes.js):
	 * - Swatch Global Size on: every swatch takes it, on the product page and on shop cards.
	 * - Otherwise the attribute's size on the product page (without one, the attribute default: 32 on
	 *   fresh installs, 1.x's 30 on upgraded stores) and the shop's Swatch Box Size on shop cards.
	 *
	 * @param string $own          Attribute size, '' when it has none.
	 * @param bool   $product_page Product page (not a shop card).
	 * @return array { width, height }
	 */
	private function frame_size( $own, $product_page ) {
		if ( $this->settings->get( 'global_size_enabled' ) ) {
			return $this->settings->get( 'global_size' );
		}
		if ( ! $product_page ) {
			return $this->settings->get( 'shop_box_size' );
		}
		$own = '' === $own ? (string) AttributeSettings::defaults()['size'] : $own;
		return array(
			'width'  => $own,
			'height' => $own,
		);
	}

	/**
	 * Opening tag of the swatch container.
	 *
	 * @param array      $args       Dropdown arguments.
	 * @param WC_Product $product    Product.
	 * @param array|null $options    Attribute options (null for radios, which carry no display styles).
	 * @param int        $count      Number of swatches ("Set Swatches Per View" off: all of them per view).
	 * @param array      $context    Render context.
	 * @return string
	 */
	private function container_open( array $args, $product, $options, $count = 0, array $context = array() ) {
		$name     = wc_variation_attribute_name( $args['attribute'] );
		$label    = wc_attribute_label( $args['attribute'], $product );
		$per_view = $this->per_view_of( $options, $count, $context );
		$html     = "<div class='sp-smart-swatches-container' data-display_per_view='" . esc_attr( $per_view ) . "' data-swatches-attr='" . esc_attr( $name ) . "'";
		if ( null === $options ) {
			return $html . ' >'; // 1.x radio container (spacing kept).
		}
		$html .= " data-showstyle='" . esc_attr( $options['shop_show'] ) . "' data-product-showstyle='" . esc_attr( $options['product_show'] ) . "'";
		return $html . " role='radiogroup' aria-label='" . esc_attr( $label ) . "' tabindex='0'>";
	}

	/**
	 * Swatches per view of a row, as its container prints it (`data-display_per_view`).
	 *
	 * @param array|null $options Attribute options (null for radios).
	 * @param int        $count   Number of swatches ("Set Swatches Per View" off: all of them per view).
	 * @param array      $context Render context.
	 * @return string
	 */
	private function per_view_of( $options, $count, array $context ) {
		$per_view = $this->settings->get( 'limit_per_view' ) || ! $count ? $this->per_view() : (string) $count;
		$card     = isset( $context['product_page'] ) && ! $context['product_page'];
		// Product page: Default rows fold by Swatches Per View like Wrap (display.js); upgraded stores
		// keep 1.x's "every swatch" until switched (legacy_default_all).
		if ( ! $card && $count && null !== $options && 'default' === $options['product_show'] && $this->settings->get( 'legacy_default_all' ) ) {
			$per_view = (string) $count;
		}
		if ( $card ) {
			// Cards: the shop's own Swatches Per View, for every display style (1.x used the product
			// page's, next to its "N More" cut).
			$per_view = $this->settings->get( 'limit_per_view_shop' ) || ! $count ? (string) $this->settings->get( 'per_view_shop' ) : (string) $count;
		}
		return $per_view;
	}

	/**
	 * Index of the first swatch folded away before display.js sets the row up: the swatches past
	 * Swatches Per View, unless the selected one (default attributes, a variation link) is among them,
	 * where display.js shows the whole row too. Matches display.js's addFold() and setupSlider().
	 *
	 * @param array  $terms    Swatches printed (terms or local option values), in order.
	 * @param int    $per_view Swatches per view.
	 * @param string $selected Selected value ('' = none).
	 * @return int PHP_INT_MAX when nothing folds.
	 */
	private function fold_from( array $terms, $per_view, $selected ) {
		$per_view = (int) $per_view;
		if ( $per_view < 1 || count( $terms ) <= $per_view ) {
			return PHP_INT_MAX;
		}
		if ( '' !== $selected ) {
			// WooCommerce matches term slugs (and local options) sanitized.
			$wanted = sanitize_title( $selected );
			foreach ( array_values( $terms ) as $index => $term ) {
				$value = $this->term_value( $term );
				if ( $value === $selected || sanitize_title( $value ) === $wanted ) {
					return $index < $per_view ? $per_view : PHP_INT_MAX;
				}
			}
		}
		return $per_view;
	}

	/**
	 * Swatches per view on the product page: the 2.0 setting, and on upgraded stores as 1.x read it (an
	 * empty value meant 5).
	 *
	 * @return string
	 */
	private function per_view() {
		if ( InstallProfile::UPGRADED !== $this->settings->profile() ) {
			return (string) $this->settings->get( 'per_view' );
		}
		$legacy = $this->settings->edition_view();
		return empty( $legacy['display_per_view'] ) ? '5' : (string) $legacy['display_per_view'];
	}

	/**
	 * Swatches of a typed attribute.
	 *
	 * @param string     $type    Attribute type.
	 * @param array      $args    Dropdown arguments.
	 * @param WC_Product $product Product.
	 * @param array      $options Attribute options.
	 * @param array      $context Render context.
	 * @return string
	 */
	private function swatches( $type, array $args, $product, array $options, array $context ) {
		// Every swatch is printed, also on cards: the display styles show N of them (on cards Default
		// folds like Wrap; 1.x cut the list at N with an "N More" link, PLAN §6.4 #7).
		$terms = $this->helper->get_attr_data( $product->get_id(), $args, '' );
		$frame = in_array( $type, array( 'color', 'image' ), true ) ? $this->frame_style( $options, $context ) : '';
		// 2.0 look: the image beside the label takes the attribute's shape and size (1.x drew it 24 px).
		if ( 'img_with_label' === $type && $this->v2() ) {
			$context['label_image'] = $this->label_image_style( $options, $context );
		}
		$kinds = array(
			'color'          => 'color',
			'image'          => 'image',
			'img_with_label' => 'image_with_label',
			'label'          => 'label',
		);
		$count = count( $terms['attributes'] );
		$items = $this->items( $kinds[ $type ], $terms['attributes'], $args, $product, $frame, $options['tooltip_type'], $context, $this->per_view_of( $options, $count, $context ) );
		return $this->container_open( $args, $product, $options, $count, $context ) . $items . '</div>';
	}

	/**
	 * Attributes without a swatch type, shown as images or buttons ("Attributes Without a Type").
	 *
	 * @param array      $args    Dropdown arguments.
	 * @param WC_Product $product Product.
	 * @param array      $options Attribute options.
	 * @param array      $context Render context.
	 * @return string
	 */
	private function auto_converted( array $args, $product, array $options, array $context ) {
		$images  = $this->settings->get( 'convert_to_images' );
		$buttons = $this->settings->get( 'convert_to_buttons' );
		if ( ! $images && ! $buttons ) {
			return '';
		}
		$size  = $this->settings->get( 'global_size' );
		$frame = 'min-width:' . $size['width'] . 'px;min-height:' . $size['height'] . 'px;border-radius:' . $this->settings->get( 'shop_border_radius' ) . 'px;';
		$terms = $this->helper->get_attr_data( $product->get_id(), $args, '' );
		$count = count( $terms['attributes'] );
		$items = $this->items( $images ? 'auto_convert_image' : 'auto_convert_button', $terms['attributes'], $args, $product, $frame, $options['tooltip_type'], $context, $this->per_view_of( $options, $count, $context ) );
		return $this->container_open( $args, $product, $options, $count, $context ) . $items . '</div>';
	}

	/**
	 * Radio-button attributes (native inputs, unchanged apart from escaping).
	 *
	 * @param array      $args    Dropdown arguments.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private function radios( array $args, $product ) {
		$terms = $this->helper->get_attr_data( $product->get_id(), $args, '' )['attributes'];
		$name  = wc_variation_attribute_name( $args['attribute'] );
		$html  = $this->container_open( $args, $product, null );
		// Out-of-Stock Variations › Hide applies to radios as to the other swatches.
		$hidden = $this->hidden_values( $product, $name, $terms );
		foreach ( $terms as $term ) {
			if ( isset( $hidden[ $this->term_value( $term ) ] ) ) {
				continue;
			}
			$slug  = isset( $term['term_id'] ) ? ( isset( $term['slug'] ) ? $term['slug'] : '' ) : $term;
			$label = isset( $term['term_id'] ) ? ( isset( $term['name'] ) ? $term['name'] : '' ) : $term;
			$id    = 'swatch_radio_' . $name . $product->get_id() . $slug;
			$html .= '<label class="sp-smart-swatches-item-radio-input-wrapper sp-smart-swatches-label" for="' . esc_attr( $id ) . '"> <input name="' . esc_attr( 'swatch_radio_' . $name . $product->get_id() ) . '" id="' . esc_attr( $id ) . '" class="sp-smart-swatches-item-radio-input sp-smart-swatches-item" type="radio" value="' . esc_attr( $label ) . '" data-slug="' . esc_attr( $slug ) . '" data-title="' . esc_attr( $slug ) . '" data-value="' . esc_attr( $slug ) . '" /><span class="variable-item-radio-value-wrapper">' . esc_html( $label ) . '</span></label>';
		}
		return $html . '</div>';
	}

	/**
	 * The swatch items.
	 *
	 * @param string     $kind         color|image|image_with_label|label|auto_convert_image|auto_convert_button.
	 * @param array      $terms        Terms (arrays) or local option values (strings).
	 * @param array      $args         Dropdown arguments.
	 * @param WC_Product $product      Product.
	 * @param string     $frame        Inline frame style.
	 * @param string     $tooltip_type none|text|image|text_image.
	 * @param array      $context      Render context.
	 * @param int|string $per_view     Swatches per view of the row (0 = every swatch).
	 * @return string
	 */
	private function items( $kind, array $terms, array $args, $product, $frame, $tooltip_type, array $context, $per_view = 0 ) {
		$name = wc_variation_attribute_name( $args['attribute'] );
		// Each swatch's variation by its value, found once (the last match, as
		// Helper::get_variation_by_attribute_name_value() picks it).
		$by_value = array();
		foreach ( $this->variations( $product ) as $variation ) {
			if ( isset( $variation['attributes'][ $name ] ) ) {
				$by_value[ (string) $variation['attributes'][ $name ] ] = $variation;
			}
		}
		$hidden = $this->hidden_values( $product, $name, $terms );
		$shown  = array();
		foreach ( $terms as $term ) {
			if ( ! isset( $hidden[ $this->term_value( $term ) ] ) ) {
				$shown[] = $term;
			}
		}
		// Swatches past Swatches Per View carry `ssw-pre-fold`: features.scss hides them from the first
		// paint in the styles that fold or slide them, so the row never shows every swatch until
		// display.js (a footer script) folds it. display.js takes the class off when it sets the row up.
		$fold = $this->fold_from( $shown, $per_view, isset( $args['selected'] ) ? (string) $args['selected'] : '' );
		$html = '';
		foreach ( $shown as $index => $term ) {
			$html .= $this->item( $kind, $term, $args, $by_value, $name, $frame, $tooltip_type, $context, $index >= $fold );
		}
		return $html;
	}

	/**
	 * A swatch's value: a term's slug or a local option.
	 *
	 * @param array|string $term Term array or local option value.
	 * @return string
	 */
	private function term_value( $term ) {
		return is_array( $term ) ? ( isset( $term['slug'] ) ? (string) $term['slug'] : '' ) : (string) $term;
	}

	/**
	 * Out-of-Stock Variations › Hide: the values whose swatches are left out, those that lead only to
	 * out-of-stock variations (their options stay in WooCommerce's select, unavailable). When that
	 * would be every value of the attribute, none is left out: they show as disabled, so the row never
	 * ends up as a label with nothing under it.
	 *
	 * @param \WC_Product $product Product.
	 * @param string      $name    Variation attribute name.
	 * @param array       $terms   Terms (arrays) or local option values (strings).
	 * @return array Value => true.
	 */
	private function hidden_values( $product, $name, array $terms ) {
		if ( 'hide' !== $this->settings->get( 'out_of_stock' ) ) {
			return array();
		}
		$sold_out = $this->sold_out( $product, $name );
		foreach ( $terms as $term ) {
			if ( ! isset( $sold_out[ $this->term_value( $term ) ] ) ) {
				return $sold_out;
			}
		}
		return array();
	}

	/**
	 * Values of an attribute whose every variation is out of stock (a variation for "any" value counts
	 * for all of them).
	 *
	 * @param \WC_Product $product Product.
	 * @param string      $name    Variation attribute name (attribute_pa_color).
	 * @return array Value => true.
	 */
	private function sold_out( $product, $name ) {
		$in_stock = array();
		$any      = false;
		foreach ( $this->variations( $product ) as $variation ) {
			if ( ! isset( $variation['attributes'][ $name ] ) ) {
				continue;
			}
			$value = (string) $variation['attributes'][ $name ];
			$stock = ! empty( $variation['is_in_stock'] );
			if ( '' === $value ) {
				$any = $any || $stock;
				continue;
			}
			$in_stock[ $value ] = ( isset( $in_stock[ $value ] ) && $in_stock[ $value ] ) || $stock;
		}
		if ( $any ) {
			return array();
		}
		$out = array();
		foreach ( $in_stock as $value => $stock ) {
			if ( ! $stock ) {
				$out[ (string) $value ] = true;
			}
		}
		return $out;
	}

	/**
	 * A product's variations as the swatches read them, built once per product and request (WooCommerce
	 * renders each attribute separately, so a card or product page asked for them once per attribute).
	 *
	 * @param \WC_Product $product Product.
	 * @return array Helper::get_available_variations() without the price and stock HTML.
	 */
	private function variations( $product ) {
		$key = $product->get_id() . ':' . implode( ',', $product->get_children() );
		if ( ! isset( $this->variations[ $key ] ) ) {
			$this->variations[ $key ] = $this->helper->get_available_variations( $product, true );
		}
		return $this->variations[ $key ];
	}

	/**
	 * One swatch.
	 *
	 * @param string       $kind         Swatch kind.
	 * @param array|string $term         Term array or local option value.
	 * @param array        $args         Dropdown arguments.
	 * @param array        $by_value     Variations (Helper::get_available_variations()) by this attribute's value.
	 * @param string       $name         Variation attribute name (attribute_pa_x).
	 * @param string       $frame        Inline frame style.
	 * @param string       $tooltip_type Tooltip type.
	 * @param array        $context      Render context.
	 * @param bool         $folded       Past Swatches Per View (hidden until display.js sets the row up).
	 * @return string
	 */
	private function item( $kind, $term, array $args, array $by_value, $name, $frame, $tooltip_type, array $context, $folded = false ) {
		$tooltip     = $context['tooltip'];
		$image_size  = $this->settings->get( $this->style_key( 'image_size', $context ) );
		$tip_size    = $this->settings->get( 'tooltip_image_size' );
		$is_term     = is_array( $term ) && isset( $term['term_id'] );
		$meta        = array();
		$tip_image   = '';
		$label       = $is_term ? ( empty( $term['name'] ) ? '' : $term['name'] ) : (string) $term;
		$slug        = $is_term ? ( empty( $term['slug'] ) ? '' : $term['slug'] ) : (string) $term;
		$tip_text    = $label;
		$wants_text  = in_array( $tooltip_type, array( 'text', 'text_image' ), true );
		$wants_image = in_array( $tooltip_type, array( 'image', 'text_image' ), true );

		if ( $is_term ) {
			$meta      = get_term_meta( $term['term_id'], 'ssp_attribute_options_' . $args['attribute'], true );
			$meta      = is_array( $meta ) ? $meta : array();
			$tip_text  = empty( $meta['tooltip_text'] ) ? $label : $meta['tooltip_text'];
			$tip_image = empty( $meta['tooltip_image'] ) ? '' : $this->attachment_id( $meta['tooltip_image'] );
		}
		// Local (per-product) options always had a text tooltip in 1.x. Converted swatches of global
		// attributes never had one (the button already shows the name): kept.
		$converted    = 0 === strpos( $kind, 'auto_convert_' );
		$text_markup  = ( ! $is_term || ( $wants_text && ! $converted ) ) ? '<span class="smart-swatch-tooltip-inner-text">' . esc_html( $tip_text ) . '</span> ' : '';
		$variation    = isset( $by_value[ $slug ] ) ? $by_value[ $slug ] : array();
		$stock        = isset( $variation['stock_quantity'] ) ? $variation['stock_quantity'] : '';
		$classes      = 'sp-smart-swatches-item ' . ( $tooltip ? ' smart-swatch-tooltip' : '' );
		$inner_style  = '';
		$image_markup = '';
		// Variation Stock Info, as the design draws it in both looks (appendix D §9.1): a badge on the
		// swatch's corner, coloured by stock (Stock Badge Colors), 0 for sold-out options. The product
		// page's own form and the cards (shop, archive, related products) each have their switch
		// (design of 2026-11-12). It sits beside the colour or image, so a sold-out swatch's blur
		// leaves it sharp.
		$stock_key       = empty( $context['main_form'] ) ? 'shop_stock_info' : 'variation_stock_info';
		$stock_info      = $this->settings->get( $stock_key ) && is_numeric( $stock )
			? '<div class="sp-smart-swatches-stock-info sp-smart-swatches-style-top' . $this->stock_class( (int) $stock ) . '">' . esc_attr( $stock ) . '</div>'
			: '';
		$variation_image = empty( $variation['image_id'] ) ? '' : $variation['image_id'];

		switch ( $kind ) {
			case 'color':
				$color_type = isset( $meta['color_type'] ) ? $meta['color_type'] : 'single_color';
				// Dual-colour swatches are a Pro feature: the free edition shows the first colour.
				if ( ! Edition::is_pro() && 'multi_color' === $color_type ) {
					$color_type = 'single_color';
					if ( empty( $meta['single_color'] ) && ! empty( $meta['multi_color']['color-1'] ) ) {
						$meta['single_color'] = $meta['multi_color']['color-1'];
					}
				}
				$colors = isset( $meta['multi_color'] ) ? $meta['multi_color'] : array(
					'color-1' => '',
					'color-2' => '',
				);
				// Colours as saved, but only colours (TermSwatch::css_color(): nothing that adds CSS of its own).
				$single      = TermSwatch::css_color( isset( $meta['single_color'] ) ? $meta['single_color'] : '#02ff67' );
				$colors      = is_array( $colors ) ? $colors : array();
				$inner_style = 'multi_color' === $color_type
					? 'background: linear-gradient(135deg, ' . TermSwatch::css_color( isset( $colors['color-1'] ) ? $colors['color-1'] : '' ) . ' 50%, ' . TermSwatch::css_color( isset( $colors['color-2'] ) ? $colors['color-2'] : '' ) . ' 50%);'
					: 'background:' . $single . ';';
				if ( $this->v2() && 'multi_color' !== $color_type && $this->is_light( $single ) ) {
					$classes .= ' ssw-light';
				}
				if ( $tooltip && $wants_image ) {
					$image_markup = $this->tooltip_image( $tip_image ? $tip_image : $variation_image, $tip_size );
				}
				break;
			case 'image':
			case 'image_with_label':
				$image_url   = ImageSubsizes::url( $this->attachment_id( isset( $meta['smart_swatch_image'] ) ? $meta['smart_swatch_image'] : '' ), $image_size );
				$inner_style = "background-image:url('" . esc_url( $image_url ) . "');background-size:cover;" . ( 'image_with_label' === $kind ? ' padding-right:5px;' : '' );
				if ( 'image_with_label' === $kind && isset( $context['label_image'] ) ) {
					$inner_style .= $context['label_image'];
				}
				$classes .= 'image' === $kind ? ' sp-smart-swatch-image-option' : ' sp-smart-swatch-image-option sp-smart-swatch-image-option-with-label';
				if ( $tooltip && $wants_image ) {
					// 1.x: an image swatch's own tooltip image uses the 100 × 100 tooltip size.
					$tip_url      = $tip_image ? wp_get_attachment_image_url( $tip_image, 'image' === $kind ? 'smart_swatches_tooltip_size' : $tip_size ) : $image_url;
					$tip_id       = $tip_image ? $tip_image : $this->attachment_id( isset( $meta['smart_swatch_image'] ) ? $meta['smart_swatch_image'] : '' );
					$image_markup = $tip_url ? $this->tooltip_markup( $tip_url, $tip_id, $tip_size ) : '';
				}
				break;
			case 'label':
				$classes .= ' sp-smart-swatch-image-option sp-smart-swatch-label-option';
				if ( $tooltip && $wants_image ) {
					// 1.x looked the tooltip image up with the variation image's id.
					$image_markup = $tip_image
						? $this->tooltip_image( $tip_image, $tip_size )
						: $this->tooltip_image( $variation_image, $image_size );
				}
				break;
			case 'auto_convert_image':
				$image_url   = ImageSubsizes::url( $variation_image, $image_size );
				$inner_style = "background-image:url('" . esc_url( $image_url ) . "');background-size:cover;";
				$classes    .= ' sp-smart-swatch-image-option';
				if ( $image_url && $tooltip && $this->settings->get( 'tooltip_image_preview' ) ) {
					$image_markup = $this->tooltip_image( $variation_image, $this->converted_tooltip_size( $tip_size ) );
				}
				break;
			case 'auto_convert_button':
				$classes .= ' sp-smart-swatch-label-option';
				if ( $variation_image && $tooltip && $this->settings->get( 'tooltip_image_preview' ) ) {
					$image_markup = $this->tooltip_image( $variation_image, $this->converted_tooltip_size( $tip_size ) );
				}
				break;
		}
		if ( $folded ) {
			$classes .= ' ssw-pre-fold';
		}

		$html = "<div class='" . esc_attr( $classes ) . "' data-stock='" . esc_attr( $stock ) . "' data-slug='" . esc_attr( $slug ) . "' title='" . esc_attr( $label ) . "' data-title='" . esc_attr( $label ) . "' style='" . esc_attr( $frame ) . "'"
			. " role='radio' aria-checked='false' aria-label='" . esc_attr( $label ) . "' id='" . esc_attr( $this->next_id() ) . "'>";
		if ( '' !== $inner_style ) {
			$html .= "<div class='sp-smart-swatches-inner' style='" . esc_attr( $inner_style ) . "'></div>";
		}
		$html .= $stock_info;
		if ( $tooltip && ( '' !== $text_markup || '' !== $image_markup ) && 'none' !== $tooltip_type ) {
			$html .= '<span class="smart-swatch-tooltip-inner">
                   ' . $image_markup . $text_markup . '
                </span>';
		}
		if ( in_array( $kind, array( 'image_with_label', 'label', 'auto_convert_button' ), true ) ) {
			$html .= '<div class="sp-smart-swatches-item-text">' . esc_html( $label ) . '</div>';
		}
		return $html . '</div>';
	}

	/**
	 * Swatch Filter Widget term in the 2.0 look (WooCommerce's "Filter Products by Attribute"):
	 * the term's swatch (colour, two colours, image, or a button for label and converted attributes),
	 * its name and count, inside WooCommerce's filter link. Attributes that show no swatch keep
	 * WooCommerce's own markup. The correct `data-swatches-attr` is used (1.x's radio markup had
	 * `data-watches-attr`).
	 *
	 * @param string   $term_html WooCommerce's markup.
	 * @param \WP_Term $term      Term.
	 * @param string   $link      Filter link.
	 * @param int      $count     Products with the term.
	 * @return string
	 */
	public function widget_term( $term_html, $term, $link, $count ) {
		$taxonomy = $term->taxonomy;
		$type     = $this->helper->get_attribute_type( $taxonomy );
		if ( 'select' === $type || '' === $type ) {
			$type = $this->settings->get( 'convert_to_buttons' ) || $this->settings->get( 'convert_to_images' ) ? 'label' : '';
		}
		if ( '' === $type ) {
			return $term_html;
		}
		$options = AttributeSettings::get( wc_attribute_taxonomy_id_by_name( $taxonomy ) );
		$swatch  = TermSwatch::get( $term->term_id, $taxonomy );
		$visual  = '';
		$kind    = 'label';
		if ( 'color' === $type ) {
			// No colour saved: the colour the name names (as the Setup Wizard does), else an empty ring.
			$color = '' !== $swatch['color'] ? $swatch['color'] : ColorNames::to_hex( $term->name );
			$kind  = 'color';
			$fill  = '' !== $swatch['color2']
				? 'background:linear-gradient(135deg,' . $color . ' 50%,' . $swatch['color2'] . ' 50%);'
				: ( '' !== $color ? 'background:' . $color . ';' : '' );
			$light = '' === $color ? ' is-empty' : ( '' === $swatch['color2'] && $this->is_light( $color ) ? ' ssw-light' : '' );
		} elseif ( in_array( $type, array( 'image', 'img_with_label' ), true ) ) {
			$kind  = 'image';
			$image = TermSwatch::css_url( $swatch['image'] );
			$fill  = '' !== $image ? "background-image:url('" . $image . "');" : '';
			$light = '' === $fill ? ' is-empty' : '';
		}
		if ( 'label' !== $kind ) {
			$visual = '<span class="ssw-filter__swatch ssw-shape-' . esc_attr( $options['shape'] ) . $light . '" style="' . esc_attr( $fill ) . '" aria-hidden="true"></span>';
		}
		return '<a rel="nofollow" class="ssw-filter ssw-filter--' . esc_attr( $kind ) . '" href="' . esc_url( $link ) . '" data-swatches-attr="' . esc_attr( wc_variation_attribute_name( $taxonomy ) ) . '">'
			. $visual
			. '<span class="ssw-filter__name">' . esc_html( $term->name ) . '</span>'
			. ' <span class="count">(' . absint( $count ) . ')</span></a>';
	}

	/**
	 * Tooltip image size of auto-converted swatches. 1.x passed the tooltip type as the image size, so
	 * these tooltips showed the full image: the 1.x look keeps that (a visible size on hover, found by
	 * the Phase 6 baseline), the 2.0 look uses the tooltip image size like every other swatch.
	 *
	 * @param string $tip_size Tooltip image size setting.
	 * @return string
	 */
	private function converted_tooltip_size( $tip_size ) {
		return $this->v2() ? $tip_size : 'full';
	}

	/**
	 * Whether the store uses the 2.0 look (2.0-only classes are not added to 1.x-look markup).
	 *
	 * @return bool
	 */
	private function v2() {
		if ( null === $this->v2 ) {
			$this->v2 = 'v2' === $this->settings->get( 'storefront_look' );
		}
		return $this->v2;
	}

	/**
	 * Stock badge level class: 0 (or less) grey, up to 5 amber, more green (default).
	 *
	 * @param int $stock Stock.
	 * @return string
	 */
	private function stock_class( $stock ) {
		if ( $stock <= 0 ) {
			return ' ssw-stock-out';
		}
		return $stock <= 5 ? ' ssw-stock-low' : '';
	}

	/**
	 * Light colours (relative luminance above 0.88) get an edge so they stay visible on white.
	 *
	 * @param string $color CSS colour.
	 * @return bool
	 */
	private function is_light( $color ) {
		$hex = Types::parse_color( $color );
		if ( null === $hex || '#' !== $hex[0] ) {
			return false;
		}
		$channel   = static function ( $value ) {
			$value /= 255;
			return $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
		};
		$luminance = 0.2126 * $channel( hexdec( substr( $hex, 1, 2 ) ) )
			+ 0.7152 * $channel( hexdec( substr( $hex, 3, 2 ) ) )
			+ 0.0722 * $channel( hexdec( substr( $hex, 5, 2 ) ) );
		return $luminance > 0.88;
	}

	/**
	 * A page-unique swatch id (the same product can render twice, e.g. in a grid and a quick view).
	 *
	 * @return string
	 */
	private function next_id() {
		static $count = 0;
		return 'ssw-swatch-' . ( ++$count );
	}

	/**
	 * Tooltip image of an attachment.
	 *
	 * @param int|string $attachment_id Attachment id.
	 * @param string     $size          Image size.
	 * @return string
	 */
	private function tooltip_image( $attachment_id, $size ) {
		$url = $attachment_id ? wp_get_attachment_image_url( $attachment_id, $size ) : '';
		return $url ? $this->tooltip_markup( $url, $attachment_id, $size ) : '';
	}

	/**
	 * Tooltip image markup. `src` stays as 1.x printed it (often a hard-cropped square, which cuts
	 * the top and bottom off portrait photos); the 2.0 tooltip (frontend/tooltips.js) shows the
	 * whole image from the uncropped file in the data attributes, fitted into the box of the
	 * Tooltip Image Size.
	 *
	 * @param string     $url           Image URL.
	 * @param int|string $attachment_id Attachment id (none: no uncropped file).
	 * @param string     $size          Tooltip image size.
	 * @return string
	 */
	private function tooltip_markup( $url, $attachment_id = 0, $size = '' ) {
		$data = '';
		if ( $attachment_id ) {
			$whole = $this->whole_size( $size );
			$file  = wp_get_attachment_image_src( (int) $attachment_id, $whole );
			if ( $file && $file[1] && $file[2] ) {
				$srcset = wp_get_attachment_image_srcset( (int) $attachment_id, $whole );
				$data   = " data-ssw-src='" . esc_url( $file[0] ) . "' data-ssw-width='" . absint( $file[1] ) . "' data-ssw-height='" . absint( $file[2] ) . "'"
					. ( $srcset ? " data-ssw-srcset='" . esc_attr( $srcset ) . "'" : '' );
			}
		}
		return "<span class='smart-swatch-tooltip-inner-img'><img src='" . esc_url( $url ) . "'" . $data . '/></span>';
	}

	/**
	 * The smallest image size that keeps the whole image and still covers the box of an image size
	 * (the size itself when it does not crop), or the full image.
	 *
	 * @param string $size Image size.
	 * @return string
	 */
	private function whole_size( $size ) {
		$box = self::image_box( $size );
		if ( ! $box[0] && ! $box[1] ) {
			return 'full';
		}
		$sizes = wp_get_registered_image_subsizes();
		$best  = 'full';
		$limit = PHP_INT_MAX;
		foreach ( $sizes as $name => $sub ) {
			// 0 = no limit on that side.
			$width  = $sub['width'] ? (int) $sub['width'] : PHP_INT_MAX;
			$height = $sub['height'] ? (int) $sub['height'] : PHP_INT_MAX;
			if ( empty( $sub['crop'] ) && $width >= $box[0] && $height >= $box[1] && min( $width, $height ) < $limit ) {
				$best  = $name;
				$limit = min( $width, $height );
			}
		}
		return $best;
	}

	/**
	 * Box of an image size, as the tooltip shows it: [ width, height ] in px (0 = no limit).
	 * The original upload has no limit (Tooltip Max Width still scales it down, as in 1.x).
	 * Unknown sizes take the tooltip size's 100 × 100.
	 *
	 * @param string $size Image size.
	 * @return int[]
	 */
	public static function image_box( $size ) {
		if ( 'full' === $size ) {
			return array( 0, 0 );
		}
		$sizes = wp_get_registered_image_subsizes();
		if ( ! isset( $sizes[ $size ] ) || ! ( $sizes[ $size ]['width'] || $sizes[ $size ]['height'] ) ) {
			return array( 100, 100 );
		}
		return array( (int) $sizes[ $size ]['width'], (int) $sizes[ $size ]['height'] );
	}

	/**
	 * Attachment id of an image stored as URL (1.x) or id.
	 *
	 * @param int|string $image URL or id.
	 * @return int|string
	 */
	private function attachment_id( $image ) {
		if ( ! filter_var( $image, FILTER_VALIDATE_URL ) ) {
			return $image;
		}
		if ( ! isset( $this->attachment_ids[ $image ] ) ) {
			$this->attachment_ids[ $image ] = attachment_url_to_postid( $image );
		}
		return $this->attachment_ids[ $image ];
	}
}
