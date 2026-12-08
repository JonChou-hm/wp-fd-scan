<?php
/**
 * Single source of truth for every global setting (docs/redevelopment/PLAN.md §7).
 *
 * Each field has a clean canonical key (one per control in the 2.0 settings UI) and says where its
 * value lives:
 *
 * - `legacy`: a path inside the 1.x option `smart_swatches_ssp_settings`. These keys keep their
 *   1.x names and formats so Pro 1.1.x (rollback) and the free plugin keep reading them.
 * - `v2`: the 2.0 option `smart_swatches_pro_settings`, which 1.x never touches. On upgraded
 *   installs a v2 field that has not been saved yet is derived from the legacy values
 *   (`upgraded`), so the old settings screen and the stored data never get out of sync.
 *
 * Defaults: `default` is the fresh-install value (the design prototype, Appendix B §11). Legacy
 * fields on upgraded installs fall back to 1.1.7's runtime defaults (`Helper::$defaults`),
 * which is what those stores have been rendering.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field definitions.
 */
final class Schema {

	/**
	 * Schema version written by the migrator.
	 */
	const VERSION = '2.0.0';

	/**
	 * 1.x settings option (shared with the free plugin).
	 */
	const LEGACY_OPTION = 'smart_swatches_ssp_settings';

	/**
	 * 2.0 settings option.
	 */
	const OPTION = 'smart_swatches_pro_settings';

	/**
	 * Schema bookkeeping: version, install profile, migration date.
	 */
	const META_OPTION = 'smart_swatches_pro_schema';

	/**
	 * Memoised field list.
	 *
	 * @var array|null
	 */
	private static $fields = null;

	/**
	 * All fields keyed by canonical key.
	 *
	 * @return array
	 */
	public static function fields() {
		if ( null === self::$fields ) {
			self::$fields = array();
			foreach ( self::definitions() as $field ) {
				self::$fields[ $field['key'] ] = $field + array(
					'pro'      => false,
					'internal' => false,
					'ui'       => '',
				);
			}
		}
		return self::$fields;
	}

	/**
	 * Whether the settings app receives a field. Internal fields (hidden compatibility flags) have
	 * no control of their own; `ui = read` sends one anyway (e.g. to explain legacy behaviour).
	 *
	 * @param array $field Field definition.
	 * @return bool
	 */
	public static function readable( array $field ) {
		return ! $field['internal'] || '' !== $field['ui'];
	}

	/**
	 * Whether the settings app may save a field: every regular field, plus internal fields with
	 * `ui = write` (the one-click "switch to the new behaviour" actions of legacy notices).
	 *
	 * @param array $field Field definition.
	 * @return bool
	 */
	public static function writable( array $field ) {
		return ! $field['internal'] || 'write' === $field['ui'];
	}

	/**
	 * One field definition.
	 *
	 * @param string $key Canonical key.
	 * @return array|null
	 */
	public static function field( $key ) {
		$fields = self::fields();
		return isset( $fields[ $key ] ) ? $fields[ $key ] : null;
	}

	/**
	 * Definitions in UI order: tab → group → field.
	 *
	 * @return array
	 */
	private static function definitions() {
		$triplet = static function ( $base, $hover, $active ) {
			return array(
				'default' => $base,
				'hover'   => $hover,
				'active'  => $active,
			);
		};
		$sides   = static function ( $top, $right, $bottom, $left, $unit = 'px' ) {
			return array(
				'top'    => $top,
				'right'  => $right,
				'bottom' => $bottom,
				'left'   => $left,
				'unit'   => $unit,
			);
		};

		// Legacy two-value padding { width: top & bottom, height: left & right } <-> four sides.
		$padding_from_legacy = static function ( $legacy_key ) use ( $sides ) {
			return static function ( array $legacy ) use ( $legacy_key, $sides ) {
				$value  = isset( $legacy[ $legacy_key ] ) && is_array( $legacy[ $legacy_key ] ) ? $legacy[ $legacy_key ] : array();
				$top    = isset( $value['width'] ) ? (int) $value['width'] : 0;
				$side   = isset( $value['height'] ) ? (int) $value['height'] : 0;
				$unit   = isset( $value['unit'] ) ? $value['unit'] : 'px';
				$result = $sides( $top, $side, $top, $side, $unit );
				return $result;
			};
		};
		$padding_to_legacy   = static function ( $legacy_key ) {
			return static function ( array $value, array $legacy ) use ( $legacy_key ) {
				$legacy[ $legacy_key ] = array(
					'width'  => (string) $value['top'],
					'height' => (string) $value['left'],
					'unit'   => $value['unit'],
				);
				return $legacy;
			};
		};
		// Stock badge colours (Variation Stock Info): more than 5 left, 5 or fewer, none.
		$stock_colors = array(
			'in'  => '#00A32A',
			'low' => '#DBA617',
			'out' => '#DCDCDE',
		);
		// Copy a legacy colour group (whatever its key names) into a default/hover/active triplet.
		$colors_from_legacy = static function ( $legacy_key, array $keys ) {
			return static function ( array $legacy ) use ( $legacy_key, $keys ) {
				$value = isset( $legacy[ $legacy_key ] ) && is_array( $legacy[ $legacy_key ] ) ? $legacy[ $legacy_key ] : array();
				$out   = array();
				foreach ( $keys as $state => $legacy_state ) {
					$out[ $state ] = isset( $value[ $legacy_state ] ) ? $value[ $legacy_state ] : '';
				}
				return $out;
			};
		};
		$border_keys        = array(
			'default' => 'color',
			'hover'   => 'color2',
			'active'  => 'color3',
		);
		$state_keys         = array(
			'default' => 'color',
			'hover'   => 'hover_color',
			'active'  => 'active_color',
		);

		$image_sizes = array(
			'smart_swatches_image_size' => 'Smart Swatches — 50 × 50 (hard crop)',
			'thumbnail'                 => 'Thumbnail — 150 × 150',
			'medium'                    => 'Medium — 300 × 300',
			'full'                      => 'Full size',
		);
		// Card order. Before Title / Before Price are 1.x's positions, stored as 1.x stored them.
		$display = array(
			'over_image'   => 'Over Product Image',
			'below_image'  => 'Below Product Image',
			'before_title' => 'Before Title',
			'after_title'  => 'After Title',
			'before_price' => 'Before Price',
			'after_price'  => 'After Price',
			'after_cart'   => 'After Add to Cart',
		);
		$border  = array(
			'solid'  => 'Solid',
			'dashed' => 'Dashed',
			'dotted' => 'Dotted',
			'double' => 'Double',
			'none'   => 'None',
		);

		return array(
			// ---------------------------------------------------------------- General › Swatch Behavior.
			array(
				// Design of 2026-11-12 (free and Pro): Show as Usual / Disable / Hide for swatches that
				// lead only to out-of-stock variations. Disable and Hide both make those variations
				// unavailable (1.x's switch, written through, so 1.x and WooCommerce's filter keep
				// reading it); Hide also leaves their swatches out.
				'key'           => 'out_of_stock',
				'tab'           => 'general',
				'group'         => 'behavior',
				'type'          => 'enum',
				'options'       => array(
					'show'    => 'Show as Usual',
					'disable' => 'Disable',
					'hide'    => 'Hide',
				),
				'default'       => 'show',
				'upgraded'      => static function ( array $legacy ) {
					return ! empty( $legacy['disable_stock_out'] ) && '0' !== $legacy['disable_stock_out'] ? 'disable' : 'show';
				},
				'write_through' => static function ( $value, array $legacy ) {
					$legacy['disable_stock_out'] = 'show' === $value ? '0' : '1';
					return $legacy;
				},
				// The 1.x switch is what the storefront applies (WooCommerce's variation filter): when
				// something else rewrites it (the 1.x screens, Pro), it wins.
				'reconcile'     => static function ( $value, array $legacy ) {
					$on = ! empty( $legacy['disable_stock_out'] ) && '0' !== $legacy['disable_stock_out'];
					if ( ! $on ) {
						return 'show';
					}
					return 'show' === $value ? 'disable' : $value;
				},
			),
			array(
				// 1.x's "Disable Out of Stock Attribute" switch: Out-of-Stock Variations writes it.
				'key'      => 'disable_out_of_stock',
				'tab'      => 'general',
				'group'    => 'behavior',
				'type'     => 'bool',
				'default'  => false,
				'legacy'   => 'disable_stock_out',
				'internal' => true,
			),
			array(
				'key'         => 'disabled_style',
				'tab'         => 'general',
				'group'       => 'behavior',
				'type'        => 'enum',
				'options'     => array(
					'cross'           => 'Cross',
					'blur'            => 'Blur',
					'blur_with_cross' => 'Blur + cross',
					'grayscale'       => 'Grayscale',
					'hide'            => 'Hide',
				),
				'pro_options' => array( 'blur_with_cross', 'grayscale', 'hide' ),
				'default'     => 'blur',
				'legacy'      => 'disable_attr_style',
			),
			array(
				'key'     => 'cross_color',
				'tab'     => 'general',
				'group'   => 'behavior',
				'type'    => 'color',
				'default' => '#C0392B',
				'legacy'  => 'cross_color',
			),
			array(
				'key'     => 'clear_on_reselect',
				'tab'     => 'general',
				'group'   => 'behavior',
				'type'    => 'bool',
				'default' => true,
				'legacy'  => 'clear_reselect',
			),
			array(
				'key'     => 'generate_variation_url',
				'tab'     => 'general',
				'group'   => 'behavior',
				'type'    => 'bool',
				'default' => false,
				'legacy'  => 'generate_variation_url',
				'pro'     => true,
			),

			// ---------------------------------------------------------------- General › Fallbacks.
			array(
				'key'     => 'convert_to_images',
				'tab'     => 'general',
				'group'   => 'fallbacks',
				'type'    => 'bool',
				'default' => false,
				'legacy'  => 'dropdwon_to_image',
			),
			array(
				'key'     => 'convert_to_buttons',
				'tab'     => 'general',
				'group'   => 'fallbacks',
				'type'    => 'bool',
				'default' => true,
				'legacy'  => 'dropdwon_to_button',
			),
			array(
				'key'     => 'global_size_enabled',
				'tab'     => 'general',
				'group'   => 'fallbacks',
				'type'    => 'bool',
				'default' => false,
				'legacy'  => 'check_global_size',
			),
			array(
				'key'     => 'global_size',
				'tab'     => 'general',
				'group'   => 'fallbacks',
				'type'    => 'size',
				'default' => array(
					'width'  => 32,
					'height' => 32,
				),
				'min'     => 10,
				'max'     => 120,
				'legacy'  => 'attr_box_size',
			),

			// ---------------------------------------------------------------- General › Tooltips.
			array(
				'key'     => 'tooltips_enabled',
				'tab'     => 'general',
				'group'   => 'tooltips',
				'type'    => 'bool',
				'default' => true,
				'legacy'  => 'tooltip',
			),
			array(
				'key'           => 'tooltip_display',
				'tab'           => 'general',
				'group'         => 'tooltips',
				'type'          => 'enum',
				'options'       => array(
					'both'    => 'Product Page and Shop Page',
					'product' => 'Product Page',
					'shop'    => 'Shop Page',
					'none'    => 'Neither',
				),
				'default'       => 'both',
				'legacy'        => 'tooltip_display',
				// 1.x has no "neither" value: also switch tooltips off for readers that only check `tooltip` (PLAN §6.3).
				'write_through' => static function ( $value, array $legacy ) {
					if ( 'none' === $value ) {
						$legacy['tooltip'] = '0';
					}
					return $legacy;
				},
			),
			array(
				'key'     => 'tooltip_image_preview',
				'tab'     => 'general',
				'group'   => 'tooltips',
				'type'    => 'bool',
				'default' => true,
				'legacy'  => 'show_image_tooltip',
			),
			array(
				'key'     => 'tooltip_image_size',
				'tab'     => 'general',
				'group'   => 'tooltips',
				'type'    => 'enum',
				'options' => array(
					'smart_swatches_tooltip_size' => 'Tooltip size — 100×100',
					'thumbnail'                   => 'Thumbnail — 150×150',
					'medium'                      => 'Medium — 300×300',
				),
				'open'    => true, // Any registered image size saved by 1.x stays valid.
				'default' => 'smart_swatches_tooltip_size',
				'legacy'  => 'tooltip_sizes',
			),
			array(
				'key'     => 'tooltip_image_padding',
				'tab'     => 'general',
				'group'   => 'tooltips',
				'type'    => 'sides',
				'default' => $sides( 2, 2, 2, 2 ),
				'min'     => 0,
				'max'     => 60,
				'legacy'  => 'tooltip_padding',
			),
			array(
				'key'     => 'tooltip_position',
				'tab'     => 'general',
				'group'   => 'tooltips',
				'type'    => 'enum',
				'options' => array(
					'top'    => 'Top',
					'right'  => 'Right',
					'bottom' => 'Bottom',
					'left'   => 'Left',
				),
				'default' => 'top',
				'legacy'  => 'tooltip_position',
			),
			array(
				'key'     => 'tooltip_text_color',
				'tab'     => 'general',
				'group'   => 'tooltips',
				'type'    => 'color',
				'default' => '#1D2327',
				'legacy'  => 'tooltip_color.color',
			),
			array(
				'key'     => 'tooltip_background',
				'tab'     => 'general',
				'group'   => 'tooltips',
				'type'    => 'color',
				'default' => '#FFFFFF',
				'legacy'  => 'tooltip_color.bg_color',
			),
			array(
				'key'     => 'tooltip_font_size',
				'tab'     => 'general',
				'group'   => 'tooltips',
				'type'    => 'int',
				'default' => 13,
				'min'     => 8,
				'max'     => 40,
				'legacy'  => 'tooltip_font_size',
			),
			array(
				'key'     => 'tooltip_max_width',
				'tab'     => 'general',
				'group'   => 'tooltips',
				'type'    => 'int',
				'default' => 140,
				'min'     => 40,
				'max'     => 600,
				'step'    => 5,
				'legacy'  => 'tooltip_max_width',
			),
			array(
				'key'               => 'tooltip_effect',
				'tab'               => 'general',
				'group'             => 'tooltips',
				'type'              => 'enum',
				'options'           => array(
					'grow'  => 'Grow',
					'fade'  => 'Fade',
					'swing' => 'Swing',
					'slide' => 'Slide',
					'none'  => 'None',
				),
				'default'           => 'fade',
				'legacy'            => 'tooltip_effect',
				'pro'               => true,
				// 1.0.x offered Fade/Slide/None: upgraded free stores keep their choice.
				'free_keeps_stored' => true,
				'free_options'      => array( 'fade', 'slide', 'none' ),
			),

			// ---------------------------------------------------------------- Product Page › Display.
			array(
				// Setup Wizard "Product Pages" (2.0; 1.x always showed them). The Product Page tab has no
				// row for it in the design: it shows a note with "Turn on" while it is off.
				'key'     => 'product_swatches_enabled',
				'tab'     => 'product',
				'group'   => 'display',
				'type'    => 'bool',
				'default' => true,
			),

			// ---------------------------------------------------------------- Product Page › Labels.
			array(
				'key'            => 'label_position',
				'tab'            => 'product',
				'group'          => 'labels',
				'type'           => 'enum',
				'options'        => array(
					'above'  => 'Above',
					'beside' => 'Beside',
					'hidden' => 'Hidden',
				),
				'legacy_options' => array( 'theme' => 'Theme' ), // 1.x layout: no label markup change.
				'default'        => 'above',
				'upgraded'       => 'theme',
				'pro'            => true,
				// Free keeps 1.0.x's layout: Theme is active but not offered as a tab (ProductPage.js).
				'free'           => 'theme',
			),
			array(
				'key'     => 'show_selected_label',
				'tab'     => 'product',
				'group'   => 'labels',
				'type'    => 'bool',
				'default' => true,
				'legacy'  => 'show_variation_label',
			),
			array(
				'key'        => 'label_separator',
				'tab'        => 'product',
				'group'      => 'labels',
				'type'       => 'string',
				'default'    => ':',
				'max_length' => 3,
				'legacy'     => 'vari_label_separator',
			),

			// ---------------------------------------------------------------- Product Page › Layout.
			array(
				'key'      => 'limit_per_view',
				'tab'      => 'product',
				'group'    => 'layout',
				'type'     => 'bool',
				'default'  => true,
				// Stores upgraded from 1.x start with every swatch in view; the count is kept for when
				// Set Swatches Per View is turned on.
				'upgraded' => false,
			),
			array(
				'key'     => 'per_view',
				'tab'     => 'product',
				'group'   => 'layout',
				'type'    => 'int',
				'default' => 4,
				'min'     => 1,
				'max'     => 50,
				'legacy'  => 'display_per_view',
			),
			array(
				// 1.x showed every swatch of a Default-style attribute on the product page. 2.0 folds them
				// by Swatches Per View, as shop cards do; upgraded stores keep 1.x's until switched.
				'key'      => 'legacy_default_all',
				'tab'      => 'product',
				'group'    => 'layout',
				'type'     => 'bool',
				'default'  => false,
				'upgraded' => true,
				'internal' => true,
				'ui'       => 'write',
			),
			array(
				'key'      => 'area_max_width',
				'tab'      => 'product',
				'group'    => 'layout',
				'type'     => 'length',
				'units'    => array( 'px', '%' ),
				'default'  => array(
					'value' => 480,
					'unit'  => 'px',
				),
				'upgraded' => array(
					'value' => 100,
					'unit'  => '%',
				),
				'max'      => 1200,
			),
			array(
				'key'      => 'swatch_spacing',
				'tab'      => 'product',
				'group'    => 'layout',
				'type'     => 'int',
				'default'  => 4,
				'upgraded' => 8, // 1.x CSS: .sp-smart-swatches-container { grid-gap: 8px }.
				'min'      => 0,
				'max'      => 28,
				'step'     => 2,
			),
			array(
				// Lives in the live-preview header in the design; a real setting.
				'key'      => 'swatch_shape',
				'tab'      => 'product',
				'group'    => 'layout',
				'type'     => 'enum',
				'options'  => array(
					'square'  => 'Square',
					'rounded' => 'Rounded',
					'circle'  => 'Circle',
				),
				'default'  => 'rounded',
				'upgraded' => 'rounded',
			),
			array(
				'key'     => 'border_width',
				'tab'     => 'product',
				'group'   => 'layout',
				'type'    => 'int',
				'default' => 1,
				'min'     => 0,
				'max'     => 10,
				'legacy'  => 'swatch_border.all',
			),
			array(
				'key'     => 'border_hover_width',
				'tab'     => 'product',
				'group'   => 'layout',
				'type'    => 'int',
				'default' => 1,
				'min'     => 0,
				'max'     => 10,
				'legacy'  => 'swatch_border.all_hover',
			),
			array(
				'key'     => 'border_radius',
				'tab'     => 'product',
				'group'   => 'layout',
				'type'    => 'int',
				'default' => 4,
				'min'     => 0,
				'max'     => 30,
				'legacy'  => 'swatch_border.radius',
			),
			array(
				'key'      => 'border_style',
				'tab'      => 'product',
				'group'    => 'layout',
				'type'     => 'enum',
				'options'  => $border,
				'default'  => 'solid',
				'upgraded' => 'solid', // 1.x drew a solid outline.
			),
			array(
				// 1.x had one switch for product pages and cards; it stays the product page's (design
				// of 2026-11-12: last row of Product Page › Layout).
				'key'     => 'variation_stock_info',
				'tab'     => 'product',
				'group'   => 'layout',
				'type'    => 'bool',
				'default' => false,
				'legacy'  => 'variation_stock_info',
			),
			array(
				'key'     => 'stock_badge_colors',
				'tab'     => 'product',
				'group'   => 'layout',
				'type'    => 'color_set',
				'default' => $stock_colors,
			),

			// ---------------------------------------------------------------- Product Page › Color & Image Swatches.
			array(
				'key'         => 'media_border_color',
				'tab'         => 'product',
				'group'       => 'media',
				'type'        => 'color_set',
				'default'     => $triplet( 'rgba(221, 222, 225, 0)', '#C3C4C7', '#2271B1' ),
				'legacy'      => 'swatch_border',
				'legacy_keys' => $border_keys,
			),
			array(
				'key'         => 'media_background',
				'tab'         => 'product',
				'group'       => 'media',
				'type'        => 'color_set',
				'default'     => $triplet( '#FFFFFF', '#F6F7F7', '#F0F6FC' ),
				'legacy'      => 'swatch_bg_color',
				'legacy_keys' => $state_keys,
			),
			array(
				'key'     => 'image_size',
				'tab'     => 'product',
				'group'   => 'media',
				'type'    => 'enum',
				'options' => $image_sizes,
				'open'    => true,
				'default' => 'smart_swatches_image_size',
				'legacy'  => 'thumbnails_sizes',
			),
			array(
				'key'           => 'media_padding',
				'tab'           => 'product',
				'group'         => 'media',
				'type'          => 'sides',
				'default'       => $sides( 0, 0, 0, 0 ),
				'min'           => 0,
				'max'           => 60,
				'upgraded'      => $padding_from_legacy( 'swatch_padding' ),
				'write_through' => $padding_to_legacy( 'swatch_padding' ),
			),

			// ---------------------------------------------------------------- Product Page › Button Swatches.
			array(
				'key'      => 'button_border_color',
				'tab'      => 'product',
				'group'    => 'button',
				'type'     => 'color_set',
				'default'  => $triplet( '#DDDEE1', '#C3C4C7', '#2271B1' ),
				'upgraded' => $colors_from_legacy( 'swatch_border', $border_keys ),
			),
			array(
				'key'      => 'button_background',
				'tab'      => 'product',
				'group'    => 'button',
				'type'     => 'color_set',
				'default'  => $triplet( '#FFFFFF', '#F6F7F7', '#F0F6FC' ),
				'upgraded' => $colors_from_legacy( 'swatch_bg_color', $state_keys ),
			),
			array(
				'key'         => 'button_text_color',
				'tab'         => 'product',
				'group'       => 'button',
				'type'        => 'color_set',
				'default'     => $triplet( '#3C434A', '#1D2327', '#2271B1' ),
				'legacy'      => 'swatch_text_color',
				'legacy_keys' => $state_keys,
			),
			array(
				'key'     => 'button_font_size',
				'tab'     => 'product',
				'group'   => 'button',
				'type'    => 'int',
				'default' => 14,
				'min'     => 10,
				'max'     => 24,
				'legacy'  => 'swatch_font_size',
			),
			array(
				'key'           => 'button_padding',
				'tab'           => 'product',
				'group'         => 'button',
				'type'          => 'sides',
				'default'       => $sides( 8, 8, 8, 8 ),
				'min'           => 0,
				'max'           => 60,
				'upgraded'      => $padding_from_legacy( 'button_swatch_padding' ),
				'write_through' => $padding_to_legacy( 'button_swatch_padding' ),
			),

			// ---------------------------------------------------------------- Shop / Archive › Display.
			array(
				'key'     => 'shop_swatches_enabled',
				'tab'     => 'archive',
				'group'   => 'display',
				'type'    => 'bool',
				'default' => true,
				'legacy'  => 'archive_swatch',
			),
			array(
				// `legacy` follows the 1.x catalog settings live: catalog mode off → every
				// attribute, on → the 1.x rules (PLAN §7.4). Saved by the 2.0 UI as custom/all.
				'key'            => 'card_attribute_mode',
				'tab'            => 'archive',
				'group'          => 'display',
				'type'           => 'enum',
				'options'        => array(
					'custom' => 'Custom',
					'all'    => 'All',
				),
				// `legacy_first`: written by the 1.x rule conversion when no rule named a store
				// attribute (1.x then showed each product's first attribute).
				'legacy_options' => array(
					'legacy'       => '1.x Rules',
					'legacy_first' => 'First Attribute (1.x)',
				),
				'default'        => 'custom',
				'upgraded'       => 'legacy',
				'pro'            => true,
				// Free cards show every attribute (as 1.0.x did); priority and limits are Pro.
				'free'           => 'all',
			),
			array(
				// [ { attribute_id: int, enabled: bool }, … ] in display order; custom product
				// attributes no store attribute names: { attribute_id: 0, custom: key, enabled }
				// (Domain\CardPriority). Empty on fresh installs until the store has attributes; the
				// UI seeds it.
				'key'     => 'card_attribute_priority',
				'tab'     => 'archive',
				'group'   => 'display',
				'type'    => 'list',
				'items'   => array(
					'attribute_id' => 'int',
					'custom'       => 'slug',
					'enabled'      => 'bool',
				),
				'default' => array(),
				'pro'     => true,
			),
			array(
				// Product tag rules kept by the 1.x rule conversion (the 2.0 UI has no tag rules):
				// [ { tags: int[], attribute_id: int }, … ] in the 1.x order.
				'key'      => 'card_tag_rules',
				'tab'      => 'archive',
				'group'    => 'display',
				'type'     => 'list',
				'default'  => array(),
				'internal' => true,
				'ui'       => 'read',
				'pro'      => true, // Pro 1.x catalog mode: free renders it off, as 1.0.x did.
			),
			array(
				// Caps the Custom list and All (design of 2026-10-26).
				'key'     => 'card_max_attributes',
				'tab'     => 'archive',
				'group'   => 'display',
				'type'    => 'int',
				'default' => 1,
				'min'     => 1,
				'max'     => 10,
				'pro'     => true,
				// Free cards show every attribute, as 1.0.x did (no limit).
				'free'    => 999,
			),
			array(
				'key'     => 'swatches_activate_on',
				'tab'     => 'archive',
				'group'   => 'display',
				'type'    => 'enum',
				'options' => array(
					'click' => 'Click',
					'hover' => 'Hover',
				),
				'default' => 'click',
				'legacy'  => 'swatch_active_on',
				'map'     => array(
					'click' => 'on_click',
					'hover' => 'mouseover',
				),
				'pro'     => true,
			),
			array(
				'key'      => 'carry_selection',
				'tab'      => 'archive',
				'group'    => 'display',
				'type'     => 'bool',
				'default'  => true,
				'upgraded' => true,
				'pro'      => true,
				'free'     => false,
			),
			array(
				'key'      => 'limit_per_view_shop',
				'tab'      => 'archive',
				'group'    => 'display',
				'type'     => 'bool',
				'default'  => true,
				// Stores upgraded from 1.x start with every swatch in view; the count is kept for when
				// Set Swatches Per View is turned on.
				'upgraded' => false,
			),
			array(
				'key'     => 'per_view_shop',
				'tab'     => 'archive',
				'group'   => 'display',
				'type'    => 'int',
				'default' => 5,
				'min'     => 1,
				'max'     => 50,
				'legacy'  => 'attr_limit',
			),
			array(
				// Colour and image swatches on shop cards while Swatch Global Size is off (1.x's
				// "Attribute Box Size on Shop page"); the product page uses each attribute's size.
				'key'     => 'shop_box_size',
				'tab'     => 'archive',
				'group'   => 'display',
				'type'    => 'size',
				'default' => array(
					'width'  => 32,
					'height' => 32,
				),
				'min'     => 10,
				'max'     => 120,
				'legacy'  => 'attr_box_size_for_shop',
				// Free (QC F-02): no row in the dashboard, so no saves either. Cards use the unsaved
				// size (1.0.13 had no shop box size); a size saved by Pro is kept but not applied.
				'pro'     => true,
			),
			array(
				// Upgraded stores. 1.x cut shop cards at N swatches + an "N More" link (PLAN §6.4 #7);
				// 2.0 folds them by Swatches Per View instead, and this now only keeps the Default
				// style's rows unclipped while the limit is off. Read by the live preview.
				'key'      => 'legacy_more_link',
				'tab'      => 'archive',
				'group'    => 'display',
				'type'     => 'bool',
				'default'  => false,
				'upgraded' => true,
				'internal' => true,
				'ui'       => 'read',
			),

			// ---------------------------------------------------------------- Shop / Archive › Layout.
			array(
				'key'         => 'shop_position',
				'tab'         => 'archive',
				'group'       => 'layout',
				'type'        => 'enum',
				'options'     => $display,
				'default'     => 'after_title',
				'legacy'      => 'swatch_postion',
				'pro_options' => array( 'over_image', 'below_image' ),
			),
			array(
				'key'     => 'shop_show_swatches',
				'tab'     => 'archive',
				'group'   => 'layout',
				'type'    => 'enum',
				'options' => array(
					'always' => 'Always',
					'hover'  => 'On Hover',
				),
				'default' => 'always',
				'pro'     => true,
				// No row in the free settings app (the design leaves it out).
				'free_ui' => false,
			),
			array(
				'key'     => 'shop_touch_behavior',
				'tab'     => 'archive',
				'group'   => 'layout',
				'type'    => 'enum',
				'options' => array(
					'show' => 'Always Show',
					'hide' => 'Hide',
				),
				'default' => 'show',
				'pro'     => true,
				'free_ui' => false,
			),
			array(
				'key'     => 'shop_alignment',
				'tab'     => 'archive',
				'group'   => 'layout',
				'type'    => 'enum',
				'options' => array(
					'left'   => 'Left',
					'center' => 'Center',
					'right'  => 'Right',
				),
				'default' => 'left',
				'legacy'  => 'swatch_alignment',
			),
			array(
				'key'     => 'shop_show_attribute_name',
				'tab'     => 'archive',
				'group'   => 'layout',
				'type'    => 'bool',
				'default' => false,
				'legacy'  => 'shop_variation_label',
			),
			array(
				'key'      => 'reserve_swatch_height',
				'tab'      => 'archive',
				'group'    => 'layout',
				'type'     => 'bool',
				'default'  => true,
				'upgraded' => false,
			),
			array(
				// Shop cards' own switch (design of 2026-11-12). Upgraded stores keep 1.x's single
				// switch, which showed the badges on cards too.
				'key'      => 'shop_stock_info',
				'tab'      => 'archive',
				'group'    => 'layout',
				'type'     => 'bool',
				'default'  => false,
				// Saving the product page's switch rewrites the 1.x key this one is derived from.
				'pin_with' => 'variation_stock_info',
				'upgraded' => static function ( array $legacy ) {
					return ! empty( $legacy['variation_stock_info'] ) && '0' !== $legacy['variation_stock_info'];
				},
			),
			array(
				'key'     => 'shop_stock_badge_colors',
				'tab'     => 'archive',
				'group'   => 'layout',
				'type'    => 'color_set',
				'default' => $stock_colors,
			),
			array(
				// Read by the live preview (cards hide single-option attributes).
				'key'      => 'hide_single_option',
				'tab'      => 'archive',
				'group'    => 'layout',
				'type'     => 'bool',
				'default'  => true,
				'upgraded' => false,
				'internal' => true,
				'ui'       => 'read',
				// "Hide swatches that add nothing" is a Pro feature: free cards show every attribute.
				'pro'      => true,
				'free'     => false,
			),

			// ---------------------------------------------------------------- Shop / Archive › Styles.
			array(
				'key'     => 'shop_use_product_styles',
				'tab'     => 'archive',
				'group'   => 'styles',
				'type'    => 'bool',
				'default' => true,
				'legacy'  => 'override_product_page_style',
			),
			array(
				'key'     => 'shop_border_width',
				'tab'     => 'archive',
				'group'   => 'styles',
				'type'    => 'int',
				'default' => 1,
				'min'     => 0,
				'max'     => 10,
				'legacy'  => 'shop_swatch_border.all',
			),
			array(
				'key'     => 'shop_border_hover_width',
				'tab'     => 'archive',
				'group'   => 'styles',
				'type'    => 'int',
				'default' => 1,
				'min'     => 0,
				'max'     => 10,
				'legacy'  => 'shop_swatch_border.all_hover',
			),
			array(
				'key'     => 'shop_border_radius',
				'tab'     => 'archive',
				'group'   => 'styles',
				'type'    => 'int',
				'default' => 4,
				'min'     => 0,
				'max'     => 30,
				'legacy'  => 'shop_swatch_border.radius',
			),
			array(
				'key'      => 'shop_border_style',
				'tab'      => 'archive',
				'group'    => 'styles',
				'type'     => 'enum',
				'options'  => $border,
				'default'  => 'solid',
				'upgraded' => 'solid',
			),
			array(
				'key'         => 'shop_media_border_color',
				'tab'         => 'archive',
				'group'       => 'styles',
				'type'        => 'color_set',
				'default'     => $triplet( 'rgba(221, 222, 225, 0)', '#C3C4C7', '#2271B1' ),
				'legacy'      => 'shop_swatch_border',
				'legacy_keys' => $border_keys,
			),
			array(
				'key'         => 'shop_media_background',
				'tab'         => 'archive',
				'group'       => 'styles',
				'type'        => 'color_set',
				'default'     => $triplet( '#FFFFFF', '#F6F7F7', '#F0F6FC' ),
				'legacy'      => 'shop_swatch_bg',
				'legacy_keys' => $state_keys,
			),
			array(
				// 1.x stored attr_thumbnail_size but never used it: shop images used the product
				// image size. Upgraded stores therefore derive from thumbnails_sizes.
				'key'           => 'shop_image_size',
				'tab'           => 'archive',
				'group'         => 'styles',
				'type'          => 'enum',
				'options'       => $image_sizes,
				'open'          => true,
				'default'       => 'smart_swatches_image_size',
				'upgraded'      => static function ( array $legacy ) {
					return isset( $legacy['thumbnails_sizes'] ) ? $legacy['thumbnails_sizes'] : 'thumbnail';
				},
				'write_through' => static function ( $value, array $legacy ) {
					$legacy['attr_thumbnail_size'] = $value;
					return $legacy;
				},
			),
			array(
				'key'           => 'shop_media_padding',
				'tab'           => 'archive',
				'group'         => 'styles',
				'type'          => 'sides',
				'default'       => $sides( 0, 0, 0, 0 ),
				'min'           => 0,
				'max'           => 60,
				'upgraded'      => $padding_from_legacy( 'shop_swatch_padding' ),
				'write_through' => $padding_to_legacy( 'shop_swatch_padding' ),
			),
			array(
				'key'      => 'shop_button_border_color',
				'tab'      => 'archive',
				'group'    => 'styles',
				'type'     => 'color_set',
				'default'  => $triplet( '#DDDEE1', '#C3C4C7', '#2271B1' ),
				'upgraded' => $colors_from_legacy( 'shop_swatch_border', $border_keys ),
			),
			array(
				'key'      => 'shop_button_background',
				'tab'      => 'archive',
				'group'    => 'styles',
				'type'     => 'color_set',
				'default'  => $triplet( '#FFFFFF', '#F6F7F7', '#F0F6FC' ),
				'upgraded' => $colors_from_legacy( 'shop_swatch_bg', $state_keys ),
			),
			array(
				'key'         => 'shop_button_text_color',
				'tab'         => 'archive',
				'group'       => 'styles',
				'type'        => 'color_set',
				'default'     => $triplet( '#3C434A', '#1D2327', '#2271B1' ),
				'legacy'      => 'shop_swatch_text_color',
				'legacy_keys' => $state_keys,
			),
			array(
				'key'     => 'shop_button_font_size',
				'tab'     => 'archive',
				'group'   => 'styles',
				'type'    => 'int',
				'default' => 12,
				'min'     => 10,
				'max'     => 24,
				'legacy'  => 'shop_swatch_font_size',
			),
			array(
				'key'           => 'shop_button_padding',
				'tab'           => 'archive',
				'group'         => 'styles',
				'type'          => 'sides',
				'default'       => $sides( 4, 6, 4, 6 ),
				'min'           => 0,
				'max'           => 60,
				'upgraded'      => $padding_from_legacy( 'shop_button_swatch_padding' ),
				'write_through' => $padding_to_legacy( 'shop_button_swatch_padding' ),
			),
			array(
				'key'     => 'shop_margin',
				'tab'     => 'archive',
				'group'   => 'styles',
				'type'    => 'sides',
				'default' => $sides( 8, 0, 8, 0 ),
				'min'     => 0,
				'max'     => 60,
				'legacy'  => 'swatch_margin',
			),

			// ---------------------------------------------------------------- Shop / Archive › 1.x-only (no UI).
			array(
				'key'      => 'catalog_mode',
				'tab'      => 'archive',
				'group'    => 'legacy',
				'type'     => 'bool',
				'default'  => false,
				'legacy'   => 'catalog_mode',
				'internal' => true,
				'ui'       => 'read',
				'pro'      => true, // Pro 1.x catalog mode: free renders it off, as 1.0.x did.
			),
			array(
				'key'      => 'catalog_hide_add_to_cart',
				'tab'      => 'archive',
				'group'    => 'legacy',
				'type'     => 'bool',
				'default'  => false,
				'legacy'   => 'catalog_mode_hide_add_to_cart',
				'internal' => true,
				'ui'       => 'write',
				'pro'      => true, // Pro 1.x catalog mode: free renders it off, as 1.0.x did.
			),
			array(
				'key'      => 'catalog_hide_price',
				'tab'      => 'archive',
				'group'    => 'legacy',
				'type'     => 'bool',
				'default'  => false,
				'legacy'   => 'catalog_mode_hide_price',
				'internal' => true,
				'ui'       => 'write',
				'pro'      => true, // Pro 1.x catalog mode: free renders it off, as 1.0.x did.
			),
			array(
				'key'      => 'catalog_rules',
				'tab'      => 'archive',
				'group'    => 'legacy',
				'type'     => 'list',
				'default'  => array(),
				'legacy'   => 'catalog_attr_rules',
				'internal' => true,
				'ui'       => 'read',
				'pro'      => true, // Pro 1.x catalog mode: free renders it off, as 1.0.x did.
			),

			// ---------------------------------------------------------------- Product Page › Look (no control yet).
			array(
				// Upgraded stores keep 1.1.7's storefront look; fresh installs get the 2.0 design (PLAN §13 D15).
				// The Product Page tab will offer "Switch to the new look" (ui = write).
				'key'      => 'storefront_look',
				'tab'      => 'product',
				'group'    => 'look',
				'type'     => 'enum',
				'options'  => array(
					'v2'     => '2.0 design',
					'legacy' => '1.x look',
				),
				'default'  => 'v2',
				'upgraded' => 'legacy',
				'internal' => true,
				'ui'       => 'write',
			),

			// ---------------------------------------------------------------- Settings › Advanced Controls.
			array(
				'key'      => 'load_assets_conditionally',
				'tab'      => 'settings',
				'group'    => 'controls',
				'type'     => 'bool',
				'default'  => true,
				'upgraded' => false,
			),
			array(
				// 1.x had a "Disable Plugin Default Stylesheet" checkbox that did nothing; its stored
				// value is deliberately not carried over (PLAN §6.4 #12).
				'key'      => 'disable_default_stylesheet',
				'tab'      => 'settings',
				'group'    => 'controls',
				'type'     => 'bool',
				'default'  => false,
				'upgraded' => false,
			),
			array(
				// Visible "Colour: Navy" text next to the attribute name. Off for upgraded stores, which never
				// showed it when "Show Variation Label" was off (PLAN §13 D16).
				'key'      => 'a11y_selected_text',
				'tab'      => 'settings',
				'group'    => 'controls',
				'type'     => 'bool',
				'default'  => true,
				'upgraded' => false,
			),
			array(
				'key'     => 'variation_threshold',
				'tab'     => 'settings',
				'group'   => 'controls',
				'type'    => 'int',
				'default' => 30,
				'min'     => 0,
				'max'     => 999,
				'legacy'  => 'variation_threshold',
			),
			array(
				'key'     => 'swatch_filter_widget',
				'tab'     => 'settings',
				'group'   => 'controls',
				'type'    => 'bool',
				'default' => false,
				'legacy'  => 'swatch_widget',
				'pro'     => true,
			),
			array(
				// Pro 1.x's `advanced_tabbed.clean_data` was never acted on (PLAN §6.4 #13), but the free
				// plugin's own top-level `clean_data` was (1.0.13 uninstall.php): that choice carries over.
				'key'        => 'remove_data_on_delete',
				'tab'        => 'settings',
				'group'      => 'controls',
				'type'       => 'bool',
				'default'    => false,
				// Read from the stored option: the merged 1.x view only keeps keys Helper::$defaults has.
				'upgraded'   => static function () {
					$legacy = get_option( self::LEGACY_OPTION );
					return is_array( $legacy ) && isset( $legacy['clean_data'] ) && Types::to_bool( $legacy['clean_data'] );
				},
				// Arms data removal for whoever deletes the plugin later: only an administrator may switch it
				// on (shop managers can still switch it off). Repository::update().
				'enable_cap' => 'manage_options',
			),

			array(
				// Smart Swatches Pro's licence key (1.x storage). Never sent to the settings app; kept for Pro.
				'key'      => 'license_key',
				'tab'      => 'settings',
				'group'    => 'license',
				'type'     => 'string',
				'default'  => '',
				'legacy'   => 'advanced_tabbed.license_key',
				'internal' => true,
			),

			// ---------------------------------------------------------------- Settings › Custom CSS.
			array(
				'key'     => 'additional_css',
				'tab'     => 'settings',
				'group'   => 'css',
				'type'    => 'css',
				'default' => '',
				'legacy'  => 'advanced_tabbed.additional_css',
			),
		);
	}
}
