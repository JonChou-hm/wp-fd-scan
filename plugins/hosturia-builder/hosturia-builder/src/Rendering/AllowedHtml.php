<?php
/**
 * The HTML builder output may contain.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rendering;

defined( 'ABSPATH' ) || exit;

/**
 * Allowed tags and attributes for wp_kses() on rendered builder HTML: post
 * HTML plus what the widgets draw (SVG icons, form fields, video and map
 * frames, dialogs, disclosure widgets, popovers). No script, style, object
 * or embed elements, and no event-handler attributes. Every place that
 * hands builder HTML to WordPress prints wp_kses( $html, AllowedHtml::tags() ).
 */
final class AllowedHtml {

	// ARIA attributes (without the "aria-" prefix) widgets may use.
	private const ARIA = array( 'activedescendant', 'atomic', 'autocomplete', 'busy', 'checked', 'colcount', 'colindex', 'colspan', 'controls', 'current', 'describedby', 'description', 'details', 'disabled', 'errormessage', 'expanded', 'flowto', 'haspopup', 'hidden', 'invalid', 'keyshortcuts', 'label', 'labelledby', 'level', 'live', 'modal', 'multiline', 'multiselectable', 'orientation', 'owns', 'placeholder', 'posinset', 'pressed', 'readonly', 'relevant', 'required', 'roledescription', 'rowcount', 'rowindex', 'rowspan', 'selected', 'setsize', 'sort', 'valuemax', 'valuemin', 'valuenow', 'valuetext' );

	/**
	 * Cached list.
	 *
	 * @var array<string, array<string, bool>>|null
	 */
	private static ?array $tags = null;

	/**
	 * Let style attributes keep the anchor positioning the image hotspots
	 * use (WordPress already allows CSS custom properties), and the
	 * background picture with a color overlay that StyleVariables writes.
	 */
	public static function register(): void {
		add_filter( 'safe_style_css', array( self::class, 'style_properties' ) );
		add_filter( 'safecss_filter_attr_allow_css', array( self::class, 'allow_background_overlay' ), 10, 2 );
	}

	/**
	 * WordPress keeps a url() in a CSS variable only when the value starts
	 * with url(, so a background picture with a color overlay in front of it
	 * (StyleVariables::background_image) would be dropped. Allow exactly that
	 * shape and nothing else: an --hb-bg-* variable, two color-mix() layers of
	 * a site color or hex color, then one http(s) picture address without
	 * quotes, brackets or spaces. What WordPress passes here is the value
	 * with var() and simple gradients already removed.
	 *
	 * @param bool   $allow      WordPress's decision.
	 * @param string $css_string The declaration being checked.
	 */
	public static function allow_background_overlay( $allow, $css_string ): bool {
		if ( $allow ) {
			return true;
		}
		$layer = 'color-mix\(in srgb,(?:#[0-9a-f]{3,8})? \d{1,3}%,transparent\)';

		return 1 === preg_match( '/^--hb-bg-[a-z0-9_]{1,40}:(?:linear-gradient\(' . $layer . ',' . $layer . '\))?,url\("https?:\/\/[^"()\\\\\s<>]+"\)$/', (string) $css_string );
	}

	/**
	 * Add the anchor positioning properties to WordPress's allowed list.
	 *
	 * @param string[] $properties Allowed CSS properties.
	 * @return string[]
	 */
	public static function style_properties( array $properties ): array {
		return array_merge( $properties, array( 'anchor-name', 'position-anchor' ) );
	}

	/**
	 * Allowed tags => attributes.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function tags(): array {
		if ( null !== self::$tags ) {
			return self::$tags;
		}

		$global = array(
			'class'        => true,
			'id'           => true,
			'style'        => true,
			'title'        => true,
			'role'         => true,
			'dir'          => true,
			'lang'         => true,
			'hidden'       => true,
			'tabindex'     => true,
			'inert'        => true,
			'popover'      => true,
			'data-*'       => true,
			'itemprop'     => true,
			'itemscope'    => true,
			'itemtype'     => true,
			'translate'    => true,
			'draggable'    => true,
			'part'         => true,
			'slot'         => true,
			'enterkeyhint' => true,
		);

		// wp_kses() supports a wildcard only for data-*, so ARIA attributes are listed.
		foreach ( self::ARIA as $aria ) {
			$global[ 'aria-' . $aria ] = true;
		}

		$tags = wp_kses_allowed_html( 'post' );
		$more = array(
			'nav'      => array(),
			'main'     => array(),
			'header'   => array(),
			'footer'   => array(),
			'section'  => array(),
			'article'  => array(),
			'aside'    => array(),
			'bdi'      => array(),
			'time'     => array( 'datetime' => true ),
			'picture'  => array(),
			'source'   => array(
				'srcset' => true,
				'sizes'  => true,
				'media'  => true,
				'type'   => true,
				'src'    => true,
			),
			'img'      => array(
				'src'           => true,
				'srcset'        => true,
				'sizes'         => true,
				'alt'           => true,
				'width'         => true,
				'height'        => true,
				'loading'       => true,
				'decoding'      => true,
				'fetchpriority' => true,
			),
			'a'        => array(
				'href'                => true,
				'target'              => true,
				'rel'                 => true,
				'download'            => true,
				'hreflang'            => true,
				'popovertarget'       => true,
				'popovertargetaction' => true,
			),
			'button'   => array(
				'type'                => true,
				'name'                => true,
				'value'               => true,
				'disabled'            => true,
				'popovertarget'       => true,
				'popovertargetaction' => true,
				'commandfor'          => true,
				'command'             => true,
			),
			'details'  => array(
				'open' => true,
				'name' => true,
			),
			'summary'  => array(),
			'dialog'   => array(
				'open'     => true,
				'closedby' => true,
			),
			'iframe'   => array(
				'src'             => true,
				'title'           => true,
				'width'           => true,
				'height'          => true,
				'loading'         => true,
				'allow'           => true,
				'allowfullscreen' => true,
				'referrerpolicy'  => true,
				'sandbox'         => true,
			),
			'form'     => array(
				'action'       => true,
				'method'       => true,
				'novalidate'   => true,
				'autocomplete' => true,
				'name'         => true,
				'enctype'      => true,
			),
			'label'    => array( 'for' => true ),
			'input'    => array(
				'type'         => true,
				'name'         => true,
				'value'        => true,
				'placeholder'  => true,
				'required'     => true,
				'checked'      => true,
				'disabled'     => true,
				'readonly'     => true,
				'min'          => true,
				'max'          => true,
				'step'         => true,
				'minlength'    => true,
				'maxlength'    => true,
				'pattern'      => true,
				'autocomplete' => true,
				'inputmode'    => true,
				'size'         => true,
				'multiple'     => true,
				'accept'       => true,
				'list'         => true,
			),
			'select'   => array(
				'name'         => true,
				'required'     => true,
				'multiple'     => true,
				'disabled'     => true,
				'autocomplete' => true,
				'size'         => true,
			),
			'option'   => array(
				'value'    => true,
				'selected' => true,
				'disabled' => true,
				'label'    => true,
			),
			'optgroup' => array(
				'label'    => true,
				'disabled' => true,
			),
			'textarea' => array(
				'name'         => true,
				'rows'         => true,
				'cols'         => true,
				'placeholder'  => true,
				'required'     => true,
				'readonly'     => true,
				'disabled'     => true,
				'maxlength'    => true,
				'minlength'    => true,
				'autocomplete' => true,
			),
			'output'   => array(
				'for'  => true,
				'name' => true,
			),
			'progress' => array(
				'value' => true,
				'max'   => true,
			),
			'meter'    => array(
				'value' => true,
				'min'   => true,
				'max'   => true,
				'low'   => true,
				'high'  => true,
			),
			'th'       => array(
				'scope'   => true,
				'colspan' => true,
				'rowspan' => true,
				'headers' => true,
			),
			'td'       => array(
				'colspan' => true,
				'rowspan' => true,
				'headers' => true,
			),
			'svg'      => array(
				'xmlns'               => true,
				'viewbox'             => true,
				'width'               => true,
				'height'              => true,
				'fill'                => true,
				'stroke'              => true,
				'stroke-width'        => true,
				'stroke-linecap'      => true,
				'stroke-linejoin'     => true,
				'preserveaspectratio' => true,
				'focusable'           => true,
				'overflow'            => true,
			),
			'g'        => self::svg_shape(),
			'path'     => self::svg_shape() + array(
				'd'          => true,
				'pathlength' => true,
			),
			'circle'   => self::svg_shape() + array(
				'cx'         => true,
				'cy'         => true,
				'r'          => true,
				'pathlength' => true,
			),
			'ellipse'  => self::svg_shape() + array(
				'cx' => true,
				'cy' => true,
				'rx' => true,
				'ry' => true,
			),
			'rect'     => self::svg_shape() + array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
				'ry'     => true,
			),
			'line'     => self::svg_shape() + array(
				'x1' => true,
				'y1' => true,
				'x2' => true,
				'y2' => true,
			),
			'polyline' => self::svg_shape() + array( 'points' => true ),
			'polygon'  => self::svg_shape() + array( 'points' => true ),
			'title'    => array(),
			'noscript' => array(),
		);

		foreach ( $more as $tag => $attributes ) {
			$tags[ $tag ] = array_merge( $tags[ $tag ] ?? array(), $attributes );
		}
		foreach ( $tags as $tag => $attributes ) {
			$tags[ $tag ] = array_merge( (array) $attributes, $global );
		}

		/**
		 * Tags and attributes allowed in rendered builder HTML. Add-on widgets
		 * that draw other markup add it here.
		 *
		 * @param array<string, array<string, bool>> $tags Allowed tags => attributes.
		 */
		self::$tags = (array) apply_filters( 'hosturia_builder/allowed_html', $tags );

		return self::$tags;
	}

	/**
	 * Presentation attributes shared by SVG shapes.
	 *
	 * @return array<string, bool>
	 */
	private static function svg_shape(): array {
		return array(
			'fill'              => true,
			'fill-rule'         => true,
			'clip-rule'         => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'stroke-dasharray'  => true,
			'stroke-dashoffset' => true,
			'opacity'           => true,
			'transform'         => true,
		);
	}
}
