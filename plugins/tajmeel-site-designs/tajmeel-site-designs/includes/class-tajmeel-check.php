<?php
/**
 * Site check (read only): theme, caches, Baytroots, and !important rules that may block a design.
 *
 * Nothing here writes anything.
 *
 * @package Tajmeel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Site check.
 */
class Tajmeel_Check {

	/** Properties a design sets; !important on them can block the design. */
	const PROPS = '/^(color|background|background-color|background-image|font|font-family|border-color|fill)$/i';

	/** Most rules listed. */
	const MAX = 30;

	/**
	 * Whether the active theme (or its parent) is Avada.
	 *
	 * @return bool
	 */
	public static function is_avada() {
		return 'avada' === strtolower( (string) get_template() );
	}

	/**
	 * Avada version (parent theme), or ''.
	 *
	 * @return string
	 */
	public static function avada_version() {
		return self::is_avada() ? (string) wp_get_theme( get_template() )->get( 'Version' ) : '';
	}

	/**
	 * Whether Baytroots Pro's own designs are on this site (both use the same body classes).
	 *
	 * @return bool
	 */
	public static function baytroots_designs() {
		return (bool) apply_filters( 'tajmeel_baytroots_designs_active', class_exists( 'Baytroots_Designs' ) );
	}

	/**
	 * !important colour, background and font rules in the owner's own CSS.
	 *
	 * @return array[] Each: source, selector, property.
	 */
	public static function important_rules() {
		$sources = array();
		$avada   = get_option( 'fusion_options', array() );
		if ( is_array( $avada ) && ! empty( $avada['custom_css'] ) && is_string( $avada['custom_css'] ) ) {
			$sources['avada'] = $avada['custom_css'];
		}
		$custom = wp_get_custom_css();
		if ( is_string( $custom ) && '' !== $custom ) {
			$sources['customizer'] = $custom;
		}
		$out = array();
		foreach ( $sources as $source => $css ) {
			foreach ( self::scan( $css ) as $row ) {
				$row['source'] = $source;
				$out[]         = $row;
				if ( count( $out ) >= self::MAX ) {
					return $out;
				}
			}
		}
		return $out;
	}

	/**
	 * Find !important declarations on the design's properties.
	 *
	 * @param string $css CSS text.
	 * @return array[] Each: selector, property.
	 */
	public static function scan( $css ) {
		$css = preg_replace( '#/\*.*?\*/#s', '', (string) $css );
		$out = array();
		if ( ! preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER ) ) {
			return $out;
		}
		foreach ( $m as $rule ) {
			$selector = trim( preg_replace( '/\s+/', ' ', $rule[1] ) );
			foreach ( explode( ';', $rule[2] ) as $decl ) {
				if ( false === stripos( $decl, '!important' ) || false === strpos( $decl, ':' ) ) {
					continue;
				}
				$prop = trim( substr( $decl, 0, strpos( $decl, ':' ) ) );
				if ( preg_match( self::PROPS, $prop ) ) {
					$out[] = array(
						'selector' => mb_substr( $selector, 0, 120 ),
						'property' => strtolower( $prop ),
					);
				}
			}
		}
		return $out;
	}
}
