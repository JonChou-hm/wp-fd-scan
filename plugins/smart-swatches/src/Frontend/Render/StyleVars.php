<?php
/**
 * Settings → CSS custom properties for the storefront (docs/redevelopment/PLAN.md Phase 5).
 *
 * The static stylesheets in build/frontend/ read every setting-dependent value from these
 * properties, so the page carries one short `:root{…}` rule instead of 1.x's generated CSS.
 * Values come from Settings\Repository: upgraded stores get exactly the values 1.x rendered.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Frontend\Render;

use ShapedPlugin\SmartSwatches\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSS custom properties.
 */
final class StyleVars {

	/**
	 * Settings.
	 *
	 * @var Repository
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Repository $settings Settings.
	 */
	public function __construct( Repository $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Property name => value.
	 *
	 * @return array
	 */
	public function all() {
		$s      = $this->settings;
		$effect = $s->get( 'tooltip_effect' );
		$align  = $s->get( 'shop_alignment' );

		$vars = array(
			// Tooltip.
			'--ssw-tip-color'       => $s->get( 'tooltip_text_color' ),
			'--ssw-tip-bg'          => $s->get( 'tooltip_background' ),
			'--ssw-tip-max-width'   => $this->px( $s->get( 'tooltip_max_width' ) ),
			'--ssw-tip-font-size'   => $this->px( $s->get( 'tooltip_font_size' ) ),
			// 1.x wrote three values here, so the left padding silently took the right one (Appendix A §7.11).
			'--ssw-tip-img-padding' => $this->sides( $s->get( 'tooltip_image_padding' ) ),
			// Hidden state before the effect class is added (1.x: fade/grow/slide start invisible).
			'--ssw-tip-opacity'     => in_array( $effect, array( 'fade', 'grow', 'slide' ), true ) ? '0' : '1',
			'--ssw-tip-transform'   => array(
				'grow'  => 'scale(0.1)',
				'slide' => 'translateY(-10px)',
			)[ $effect ] ?? 'none',

			// Disabled "Cross" style.
			'--ssw-cross-icon'      => $this->cross_icon( $s->get( 'cross_color' ) ),

			// Shop cards: alignment and margin.
			'--ssw-s-align'         => $align,
			'--ssw-s-justify'       => 'right' === $align ? 'flex-end' : $align,
			'--ssw-s-margin'        => $this->sides( $s->get( 'shop_margin' ) ),
		);

		$area  = $s->get( 'area_max_width' );
		$vars += array(
			// Product page layout (2.0).
			'--ssw-p-gap'          => $this->px( $s->get( 'swatch_spacing' ) ),
			'--ssw-p-area'         => $area['value'] . $area['unit'],
			'--ssw-cross-color'    => $s->get( 'cross_color' ),
			// 2.0 look tooltips: the side they grow from, and their transition (none in the 1.x look).
			'--ssw-tip-origin'     => array(
				'top'    => 'bottom center',
				'bottom' => 'top center',
				'left'   => 'center right',
				'right'  => 'center left',
			)[ $s->get( 'tooltip_position' ) ] ?? 'bottom center',
			'--ssw-tip-transition' => 'none',
		);
		if ( 'v2' === $s->get( 'storefront_look' ) ) {
			$vars = array_merge( $vars, $this->v2_tooltip( $effect, $s->get( 'tooltip_position' ) ) );
		}

		$vars += $this->swatch_vars( 'p', '' ) + $this->swatch_vars( 's', 'shop_' );
		$vars += $this->stock_vars( 'p', $s->get( 'stock_badge_colors' ) ) + $this->stock_vars( 's', $s->get( 'shop_stock_badge_colors' ) );
		if ( 'legacy' === $s->get( 'storefront_look' ) ) {
			// 1.1.7: a selected button on shop cards with their own styles took the product page's active
			// outline colour (the shop rule set `border-color`). Kept for the 1.x look.
			$vars['--ssw-s-btn-border-active'] = $vars['--ssw-p-border-active'];
		}
		return $vars;
	}

	/**
	 * 2.0 tooltip effects (appendix D §9.4): hidden state and transition by effect and position.
	 *
	 * @param string $effect   grow|fade|swing|slide|none.
	 * @param string $position top|right|bottom|left.
	 * @return array
	 */
	private function v2_tooltip( $effect, $position ) {
		$swing    = array(
			'top'    => 'rotateX(-75deg)',
			'bottom' => 'rotateX(75deg)',
			'left'   => 'rotateY(75deg)',
			'right'  => 'rotateY(-75deg)',
		);
		$slide    = array(
			'top'    => 'translateY(-8px)',
			'bottom' => 'translateY(8px)',
			'left'   => 'translateX(-8px)',
			'right'  => 'translateX(8px)',
		);
		$position = isset( $swing[ $position ] ) ? $position : 'top';
		$effects  = array(
			'grow'  => array( 'scale(0.5)', 'opacity 160ms ease, transform 240ms cubic-bezier(0.3, 1.3, 0.6, 1)' ),
			'fade'  => array( 'none', 'opacity 180ms ease, transform 220ms cubic-bezier(0.2, 0, 0, 1)' ),
			'swing' => array( 'perspective(300px) ' . $swing[ $position ], 'opacity 180ms ease, transform 380ms cubic-bezier(0.3, 1.5, 0.55, 1)' ),
			'slide' => array( $slide[ $position ], 'opacity 180ms ease, transform 220ms cubic-bezier(0.2, 0, 0, 1)' ),
		);
		if ( ! isset( $effects[ $effect ] ) ) {
			return array(
				'--ssw-tip-opacity'    => '1',
				'--ssw-tip-transform'  => 'none',
				'--ssw-tip-transition' => 'none',
			);
		}
		return array(
			'--ssw-tip-opacity'    => '0',
			'--ssw-tip-transform'  => $effects[ $effect ][0],
			'--ssw-tip-transition' => $effects[ $effect ][1],
		);
	}

	/**
	 * Swatch frame and colour properties of one scope (`p` product page, `s` shop cards).
	 *
	 * @param string $scope  Property scope.
	 * @param string $prefix Setting key prefix.
	 * @return array
	 */
	private function swatch_vars( $scope, $prefix ) {
		$s          = $this->settings;
		$border     = $s->get( $prefix . 'media_border_color' );
		$bg         = $s->get( $prefix . 'media_background' );
		$text       = $s->get( $prefix . 'button_text_color' );
		$btn_border = $s->get( $prefix . 'button_border_color' );
		$btn_bg     = $s->get( $prefix . 'button_background' );
		$width      = (int) $s->get( $prefix . 'border_width' );
		$hover      = (int) $s->get( $prefix . 'border_hover_width' );
		$style      = $s->get( $prefix . 'border_style' );
		$media_pad  = $s->get( $prefix . 'media_padding' );
		$p          = "--ssw-{$scope}-";
		return array(
			$p . 'border-width'        => $this->px( $width ),
			$p . 'border-hover-width'  => $this->px( $hover ),
			$p . 'radius'              => $this->radius( $s->get( $prefix . 'border_radius' ) ),
			// "None" still frames the selected swatch; "Double" needs 3 px to show two lines.
			$p . 'border-style'        => ( 'none' === $style || ( 'double' === $style && $width < 3 ) ) ? ( 'none' === $style ? 'none' : 'solid' ) : $style,
			$p . 'border-style-active' => ( 'none' === $style || ( 'double' === $style && $width < 3 ) ) ? 'solid' : $style,
			// 2.0 look: the hover width is an extra outer ring, and a margin keeps every state the same size.
			$p . 'ring'                => $this->px( max( 0, $hover - $width ) ),
			$p . 'frame-margin'        => $this->px( max( $width, $hover ) - $width ),
			// A hover width under the border width thins the border by this much (the margin takes it up).
			$p . 'hover-shrink'        => $this->px( max( 0, $width - $hover ) ),
			$p . 'btn-border'          => $btn_border['default'],
			$p . 'btn-border-hover'    => $btn_border['hover'],
			$p . 'btn-border-active'   => $btn_border['active'],
			$p . 'btn-bg'              => $btn_bg['default'],
			$p . 'btn-bg-hover'        => $btn_bg['hover'],
			$p . 'btn-bg-active'       => $btn_bg['active'],
			$p . 'border'              => $border['default'],
			$p . 'border-hover'        => $border['hover'],
			$p . 'border-active'       => $border['active'],
			$p . 'bg'                  => $bg['default'],
			$p . 'bg-hover'            => $bg['hover'],
			$p . 'bg-active'           => $bg['active'],
			$p . 'text'                => $text['default'],
			$p . 'text-hover'          => $text['hover'],
			$p . 'text-active'         => $text['active'],
			$p . 'font-size'           => $this->px( $s->get( $prefix . 'button_font_size' ) ),
			$p . 'padding'             => $this->sides( $media_pad ),
			// 2.0 look: the padding insets the colour or image within the swatch size (look-v2.scss).
			$p . 'padding-x'           => ( $media_pad['left'] + $media_pad['right'] ) . $media_pad['unit'],
			$p . 'padding-y'           => ( $media_pad['top'] + $media_pad['bottom'] ) . $media_pad['unit'],
			$p . 'button-padding'      => $this->sides( $s->get( $prefix . 'button_padding' ) ),
		);
	}

	/**
	 * Stock badge colours (Variation Stock Info) and their text: dark on light badges (brightness
	 * above 150 of 255), white otherwise, so the number stays readable (design of 2026-11-12).
	 *
	 * @param string $scope  p (product page) or s (cards).
	 * @param array  $colors { in, low, out }.
	 * @return array
	 */
	private function stock_vars( $scope, array $colors ) {
		$vars = array();
		foreach ( array( 'in', 'low', 'out' ) as $level ) {
			$color                                        = $colors[ $level ];
			$vars[ "--ssw-{$scope}-stock-{$level}" ]      = $color;
			$vars[ "--ssw-{$scope}-stock-{$level}-text" ] = self::stock_text( $color );
		}
		return $vars;
	}

	/**
	 * Text colour on a stock badge.
	 *
	 * @param string $color Badge colour (#RRGGBB or rgba()).
	 * @return string
	 */
	public static function stock_text( $color ) {
		$rgb = array( 0, 0, 0 );
		if ( preg_match( '/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})/i', (string) $color, $m ) ) {
			$rgb = array( hexdec( $m[1] ), hexdec( $m[2] ), hexdec( $m[3] ) );
		} elseif ( preg_match( '/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/i', (string) $color, $m ) ) {
			$rgb = array( (int) $m[1], (int) $m[2], (int) $m[3] );
		}
		return ( $rgb[0] * 299 + $rgb[1] * 587 + $rgb[2] * 114 ) / 1000 > 150 ? '#1D2327' : '#FFFFFF';
	}

	/**
	 * The `:root` rule.
	 *
	 * @return string
	 */
	public function css() {
		$declarations = '';
		foreach ( $this->all() as $name => $value ) {
			// Values are generated from sanitised settings; strip anything that could end the rule anyway,
			// except the `;base64,` of a data URI (the cross icon), which is useless without it.
			$declarations .= $name . ':' . preg_replace( '/;(?!base64,)|[{}<]/', '', (string) $value ) . ';';
		}
		return ':root{' . $declarations . '}';
	}

	/**
	 * Pixel length.
	 *
	 * @param int $value Value.
	 * @return string
	 */
	private function px( $value ) {
		return (int) $value . 'px';
	}

	/**
	 * Swatch corner radius for the global swatch shape (per-attribute shapes of colour and image
	 * swatches still apply inline). Upgraded stores are "rounded", i.e. the 1.x radius.
	 *
	 * @param int $rounded Radius used by the Rounded shape.
	 * @return string
	 */
	private function radius( $rounded ) {
		$shape = $this->settings->get( 'swatch_shape' );
		if ( 'circle' === $shape ) {
			return '999px';
		}
		return 'square' === $shape ? '1px' : $this->px( $rounded );
	}

	/**
	 * Body classes for settings that change the product-page layout. Values that keep the 1.x
	 * layout add no class, so upgraded stores' markup and styles stay as they were.
	 *
	 * @return string[]
	 */
	public function body_classes() {
		$s       = $this->settings;
		$classes = array();
		if ( 'v2' === $s->get( 'storefront_look' ) ) {
			$classes[] = 'ssw-look-v2';
		}
		$label = $s->get( 'label_position' );
		if ( 'theme' !== $label ) {
			$classes[] = 'ssw-label-' . $label;
		}
		// Selected Variation Label off, "Always show selected value as text" on: the value is for screen readers only.
		if ( ! $s->get( 'show_selected_label' ) && $s->get( 'a11y_selected_text' ) ) {
			$classes[] = 'ssw-label-sr';
		}
		$area = $s->get( 'area_max_width' );
		if ( ! ( 100 === (int) $area['value'] && '%' === $area['unit'] ) ) {
			$classes[] = 'ssw-area-limited';
		}
		if ( ! $s->get( 'shop_use_product_styles' ) ) {
			$classes[] = 'ssw-shop-own';
		}
		// Shop cards (PLAN Phase 6). Every class is off for 1.x values.
		$position = $s->get( 'shop_position' );
		$hover    = in_array( $position, array( 'over_image', 'below_image' ), true ) && 'hover' === $s->get( 'shop_show_swatches' );
		if ( $hover ) {
			$classes[] = 'ssw-card-hover';
			if ( 'hide' === $s->get( 'shop_touch_behavior' ) ) {
				$classes[] = 'ssw-card-touch-hide';
			}
		}
		// Swatches over the image or shown on hover take no room in the card: nothing to reserve.
		if ( $s->get( 'reserve_swatch_height' ) && 'over_image' !== $position && ! $hover ) {
			$classes[] = 'ssw-card-reserve';
		}
		if ( ! $s->get( 'legacy_more_link' ) ) {
			// Cards print every swatch: the Default style keeps them to one row (appendix D §9.3).
			$classes[] = 'ssw-card-row';
		}
		return $classes;
	}

	/**
	 * Four-side shorthand.
	 *
	 * @param array $sides { top, right, bottom, left, unit }.
	 * @return string
	 */
	private function sides( array $sides ) {
		$unit = $sides['unit'];
		return "{$sides['top']}{$unit} {$sides['right']}{$unit} {$sides['bottom']}{$unit} {$sides['left']}{$unit}";
	}

	/**
	 * The 1.x cross icon in the configured colour.
	 *
	 * @param string $color Colour.
	 * @return string
	 */
	private function cross_icon( $color ) {
		$svg = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M21.8808 0.363592C22.3656 -0.121197 23.1516 -0.121197 23.6364 0.363592C24.1212 0.84838 24.1212 1.63438 23.6364 2.11917L13.7556 12L23.6364 21.8808C24.1212 22.3656 24.1212 23.1516 23.6364 23.6364C23.1516 24.1212 22.3656 24.1212 21.8808 23.6364L12 13.7556L2.11917 23.6364C1.63438 24.1212 0.848379 24.1212 0.363592 23.6364C-0.121197 23.1516 -0.121197 22.3656 0.363592 21.8808L10.2444 12L0.363592 2.11917C-0.121197 1.63438 -0.121197 0.84838 0.363592 0.363592C0.848381 -0.121197 1.63438 -0.121197 2.11917 0.363592L12 10.2444L21.8808 0.363592Z" fill="' . esc_attr( $color ) . '"/></svg>';
		return 'url(data:image/svg+xml;base64,' . base64_encode( $svg ) . ')'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
}
