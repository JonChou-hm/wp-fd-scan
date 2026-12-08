<?php
/**
 * Module: order of Google Fonts @font-face subsets for Vietnamese text (LiteSpeed Cache only).
 *
 * Google Fonts splits a family into vietnamese / latin-ext / latin blocks whose unicode-range
 * overlap on Vietnamese letters; the block declared last wins. Reordering each run of blocks to
 * latin-ext, latin, vietnamese avoids downloading latin-ext just to draw Vietnamese letters, and
 * drops font preloads that point to those latin-ext files. Fonts and design do not change.
 *
 * @package GEO_360_AI_Search_Toolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reorders inlined @font-face blocks.
 *
 * @param string $html Page HTML from LiteSpeed Cache.
 * @return string
 */
function gk360_font_order( $html ) {
	if ( ! is_string( $html ) || false === stripos( $html, '@font-face' ) ) {
		return $html;
	}
	$ext  = array();
	$html = (string) preg_replace_callback(
		'#(?:(?:/\*[^*]*\*/\s*)?@font-face\s*\{[^}]*\}\s*){2,}#i',
		function ( $m ) use ( &$ext ) {
			preg_match_all( '#(?:/\*[^*]*\*/\s*)?@font-face\s*\{[^}]*\}\s*#i', $m[0], $blocks );
			$groups = array( 0 => array(), 1 => array(), 2 => array() );
			$viet   = array();
			foreach ( $blocks[0] as $b ) {
				$u    = strtoupper( $b );
				$kind = false !== strpos( $u, 'U+1EA0' ) ? 2 : ( false !== strpos( $u, 'U+0100-02' ) ? 0 : 1 );
				$groups[ $kind ][] = $b;
				$fam  = preg_match( '#font-family\s*:\s*[\'"]?([^;\'"}]+)#i', $b, $f ) ? strtolower( trim( $f[1] ) ) : '';
				if ( 2 === $kind ) {
					$viet[ $fam ] = true;
				}
			}
			foreach ( $groups[0] as $b ) {
				$fam = preg_match( '#font-family\s*:\s*[\'"]?([^;\'"}]+)#i', $b, $f ) ? strtolower( trim( $f[1] ) ) : '';
				if ( isset( $viet[ $fam ] ) && preg_match( '#url\(\s*[\'"]?([^\'")]+\.woff2)#i', $b, $uu ) ) {
					$ext[ basename( $uu[1] ) ] = true;
				}
			}
			return implode( '', $groups[0] ) . implode( '', $groups[1] ) . implode( '', $groups[2] );
		},
		$html
	);
	if ( $ext ) {
		$html = (string) preg_replace_callback(
			'#<link\b[^>]*rel=["\']?preload["\']?[^>]*>#i',
			function ( $l ) use ( $ext ) {
				if ( false === stripos( $l[0], 'as="font"' ) && false === stripos( $l[0], "as='font'" ) ) {
					return $l[0];
				}
				foreach ( array_keys( $ext ) as $file ) {
					if ( false !== strpos( $l[0], $file ) ) {
						return '';
					}
				}
				return $l[0];
			},
			$html
		);
	}
	return $html;
}
add_filter( 'litespeed_buffer_after', 'gk360_font_order', 90 );
