<?php
/**
 * Fonts the active theme already loads. Nothing here is downloaded.
 *
 * @package InsightPricelist
 */

namespace InsightPricelist;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Fonts {
	public static function choices() {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}
		$values = array();
		self::collect_settings( $values );
		self::collect_mods( $values );
		self::collect_options( $values );
		self::collect_css( wp_get_custom_css(), $values );
		self::collect_css_files( $values );

		$choices = array();
		$seen    = array();
		foreach ( $values as $css ) {
			$label = self::label( $css );
			$key   = strtolower( $label );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$choices[]    = array(
				'value' => $css,
				'label' => $label,
			);
		}
		usort(
			$choices,
			function ( $a, $b ) {
				return strcasecmp( $a['label'], $b['label'] );
			}
		);
		$cached = $choices;
		return $cached;
	}

	private static function add( array &$values, $raw ) {
		$css = Data::font_family( is_string( $raw ) ? $raw : '' );
		if ( '' === $css || 'inherit' === $css ) {
			return;
		}
		$values[ $css ] = $css;
	}

	private static function label( $css ) {
		$first = trim( explode( ',', $css )[0], " \t\n\r\0\x0B\"'" );
		return '' === $first ? $css : $first;
	}

	private static function collect_settings( array &$values ) {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return;
		}
		$groups = wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
		if ( ! is_array( $groups ) ) {
			return;
		}
		self::walk( $groups, $values );
	}

	private static function collect_mods( array &$values ) {
		$mods = get_theme_mods();
		if ( is_array( $mods ) ) {
			self::walk( $mods, $values );
		}
		$parent = get_option( 'theme_mods_' . get_template() );
		if ( is_array( $parent ) ) {
			self::walk( $parent, $values );
		}
	}

	private static function collect_options( array &$values ) {
		foreach ( array( 'kadence_blocks_data', 'kadence_blocks_config', 'gspb_global_settings' ) as $name ) {
			$option = get_option( $name );
			if ( is_array( $option ) ) {
				self::walk( $option, $values );
			}
		}
	}

	private static function collect_css_files( array &$values ) {
		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) ) {
			return;
		}
		$paths = glob( trailingslashit( $upload['basedir'] ) . 'kadence-styles/*.css' );
		if ( ! is_array( $paths ) ) {
			return;
		}
		foreach ( array_slice( $paths, 0, 8 ) as $path ) {
			if ( ! is_readable( $path ) || filesize( $path ) > 400000 ) {
				continue;
			}
			$css = file_get_contents( $path );
			if ( is_string( $css ) ) {
				self::collect_css( $css, $values );
			}
		}
	}

	private static function collect_css( $css, array &$values ) {
		if ( ! is_string( $css ) || '' === $css ) {
			return;
		}
		if ( preg_match_all( '/font-family\s*:\s*([^;}{]+)/i', $css, $matches ) ) {
			foreach ( $matches[1] as $family ) {
				self::add( $values, $family );
			}
		}
	}

	private static function walk( $data, array &$values, $depth = 0 ) {
		if ( $depth > 8 || ! is_array( $data ) ) {
			return;
		}
		foreach ( $data as $key => $value ) {
			if ( is_string( $value ) ) {
				if ( is_string( $key ) && in_array( $key, array( 'family', 'fontFamily', 'font-family', 'font_family' ), true ) ) {
					self::add( $values, $value );
				} elseif ( strlen( $value ) > 1 && strlen( $value ) < 200000 && '{' === substr( ltrim( $value ), 0, 1 ) ) {
					$decoded = json_decode( $value, true );
					if ( is_array( $decoded ) ) {
						self::walk( $decoded, $values, $depth + 1 );
					}
				}
				continue;
			}
			if ( is_array( $value ) ) {
				self::walk( $value, $values, $depth + 1 );
			}
		}
	}
}
