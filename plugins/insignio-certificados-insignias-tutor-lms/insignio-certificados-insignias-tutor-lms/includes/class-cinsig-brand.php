<?php
/**
 * Identidad del sitio: colores, logo y nombre.
 *
 * Detecta automáticamente los colores del sitio (Elementor, theme.json de
 * temas de bloques, Astra, Kadence, GeneratePress, Blocksy, OceanWP, Divi y
 * opciones comunes del Personalizador). Cualquier valor puede fijarse a mano
 * en Certificados → Ajustes → Marca.
 *
 * @package CINSIG_Certificados
 */

defined( 'ABSPATH' ) || exit;

class CINSIG_Brand {

	const FALLBACK_PRIMARY = '#1f3a8a';
	const FALLBACK_ACCENT  = '#c9a227';

	/**
	 * Caché por petición.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Identidad resuelta.
	 *
	 * @return array{primary:string,accent:string,primary_dark:string,soft:string,line:string,on_primary:string,text:string,logo_id:int,logo_url:string,name:string,source:string}
	 */
	public static function get() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$s        = CINSIG_Data::settings();
		$detected = self::detect();

		$primary = self::hex( $s['brand_primary'] );
		$accent  = self::hex( $s['brand_accent'] );
		$source  = $primary ? __( 'Plugin settings', 'insignio-certificados-insignias-tutor-lms' ) : $detected['source'];
		if ( ! $primary ) {
			$primary = $detected['primary'] ? $detected['primary'] : self::FALLBACK_PRIMARY;
		}
		if ( ! $accent ) {
			$accent = $detected['accent'] && $detected['accent'] !== $primary ? $detected['accent'] : self::FALLBACK_ACCENT;
		}

		$logo_id = (int) $s['brand_logo'];
		if ( ! $logo_id || ! wp_attachment_is_image( $logo_id ) ) {
			$logo_id = self::detect_logo();
		}

		$name = trim( (string) $s['brand_name'] );
		if ( '' === $name ) {
			$name = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		}

		self::$cache = array(
			'primary'      => $primary,
			'accent'       => $accent,
			'primary_dark' => self::mix( $primary, '#000000', 0.35 ),
			'soft'         => self::mix( $primary, '#ffffff', 0.92 ),
			'line'         => self::mix( $primary, '#ffffff', 0.82 ),
			'on_primary'   => self::readable_on( $primary ),
			'text'         => self::mix( $primary, '#1a1a1a', 0.85 ),
			'logo_id'      => $logo_id,
			'logo_url'     => $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'full' ) : '',
			'name'         => $name,
			'source'       => $source ? $source : __( 'Default colors', 'insignio-certificados-insignias-tutor-lms' ),
		);
		return self::$cache;
	}

	/**
	 * Limpia la caché (después de guardar ajustes).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/* ---------------- Detección ---------------- */

	/**
	 * Busca los colores del sitio.
	 *
	 * @return array{primary:string,accent:string,source:string}
	 */
	public static function detect() {
		$sources = array(
			__( 'Elementor (global colors)', 'insignio-certificados-insignias-tutor-lms' ) => array( __CLASS__, 'from_elementor' ),
			__( 'Theme (theme.json)', 'insignio-certificados-insignias-tutor-lms' )        => array( __CLASS__, 'from_theme_json' ),
			__( 'Theme (Customizer)', 'insignio-certificados-insignias-tutor-lms' )        => array( __CLASS__, 'from_theme_options' ),
		);
		foreach ( $sources as $label => $cb ) {
			$c = call_user_func( $cb );
			if ( ! empty( $c[0] ) ) {
				return array(
					'primary' => $c[0],
					'accent'  => isset( $c[1] ) ? (string) $c[1] : '',
					'source'  => $label,
				);
			}
		}
		return array(
			'primary' => '',
			'accent'  => '',
			'source'  => '',
		);
	}

	/**
	 * Colores globales del kit activo de Elementor.
	 *
	 * @return array
	 */
	public static function from_elementor() {
		$kit = (int) get_option( 'elementor_active_kit' );
		if ( ! $kit ) {
			return array();
		}
		$ps = get_post_meta( $kit, '_elementor_page_settings', true );
		if ( ! is_array( $ps ) || empty( $ps['system_colors'] ) || ! is_array( $ps['system_colors'] ) ) {
			return array();
		}
		$map = array();
		foreach ( $ps['system_colors'] as $c ) {
			if ( isset( $c['_id'], $c['color'] ) ) {
				$map[ $c['_id'] ] = self::hex( $c['color'] );
			}
		}
		// Elementor trae por defecto #6EC1E4 / #61CE70: si siguen así, no son de la marca.
		if ( isset( $map['primary'] ) && '#6ec1e4' === $map['primary'] && isset( $map['accent'] ) && '#61ce70' === $map['accent'] ) {
			return array();
		}
		return self::pick_pair( array( $map['primary'] ?? '', $map['accent'] ?? '', $map['secondary'] ?? '' ) );
	}

	/**
	 * Paleta del tema de bloques (theme.json).
	 *
	 * @return array
	 */
	public static function from_theme_json() {
		if ( ! function_exists( 'wp_get_global_settings' ) || ! function_exists( 'wp_theme_has_theme_json' ) || ! wp_theme_has_theme_json() ) {
			return array();
		}
		$palette = wp_get_global_settings( array( 'color', 'palette' ) );
		$colors  = array();
		foreach ( array( 'custom', 'theme' ) as $origin ) {
			if ( ! empty( $palette[ $origin ] ) && is_array( $palette[ $origin ] ) ) {
				foreach ( $palette[ $origin ] as $c ) {
					if ( isset( $c['slug'], $c['color'] ) && self::hex( $c['color'] ) ) {
						$colors[ $c['slug'] ] = self::hex( $c['color'] );
					}
				}
			}
		}
		if ( ! $colors ) {
			return array();
		}
		$pref    = array( 'primary', 'brand', 'accent', 'accent-1', 'vivid-purple', 'secondary', 'accent-2', 'tertiary', 'accent-3', 'contrast' );
		$ordered = array();
		foreach ( $pref as $slug ) {
			if ( isset( $colors[ $slug ] ) ) {
				$ordered[] = $colors[ $slug ];
			}
		}
		return self::pick_pair( array_merge( $ordered, array_values( $colors ) ) );
	}

	/**
	 * Opciones de temas populares y del Personalizador.
	 *
	 * @return array
	 */
	public static function from_theme_options() {
		$c = array();

		// Astra.
		$astra = get_option( 'astra-settings' );
		if ( is_array( $astra ) ) {
			if ( ! empty( $astra['global-color-palette']['palette'] ) && is_array( $astra['global-color-palette']['palette'] ) ) {
				$c = array_merge( $c, array_values( $astra['global-color-palette']['palette'] ) );
			}
			foreach ( array( 'theme-color', 'link-color' ) as $k ) {
				if ( ! empty( $astra[ $k ] ) ) {
					$c[] = $astra[ $k ];
				}
			}
		}

		// Kadence.
		$kadence = json_decode( (string) get_option( 'kadence_global_palette' ), true );
		if ( is_array( $kadence ) && ! empty( $kadence['active'] ) && ! empty( $kadence[ $kadence['active'] ] ) ) {
			foreach ( (array) $kadence[ $kadence['active'] ] as $row ) {
				if ( ! empty( $row['color'] ) ) {
					$c[] = $row['color'];
				}
			}
		}

		// GeneratePress.
		$gp = get_option( 'generate_settings' );
		if ( is_array( $gp ) && ! empty( $gp['global_colors'] ) && is_array( $gp['global_colors'] ) ) {
			foreach ( $gp['global_colors'] as $row ) {
				if ( ! empty( $row['color'] ) && 0 !== strpos( (string) $row['color'], 'var(' ) ) {
					$c[] = $row['color'];
				}
			}
		}

		// Blocksy.
		$blocksy = get_theme_mod( 'colorPalette' );
		if ( is_array( $blocksy ) ) {
			foreach ( $blocksy as $row ) {
				if ( is_array( $row ) && ! empty( $row['color'] ) ) {
					$c[] = $row['color'];
				}
			}
		}

		// Divi.
		$divi = get_option( 'et_divi' );
		if ( is_array( $divi ) && ! empty( $divi['accent_color'] ) ) {
			$c[] = $divi['accent_color'];
		}

		// OceanWP y nombres comunes del Personalizador.
		foreach ( array( 'ocean_primary_color', 'primary_color', 'theme_color', 'accent_color', 'link_color', 'secondary_color' ) as $mod ) {
			$v = get_theme_mod( $mod );
			if ( is_string( $v ) && '' !== $v ) {
				$c[] = $v;
			}
		}

		return self::pick_pair( array_values( array_filter( array_map( array( __CLASS__, 'hex' ), $c ) ) ) );
	}

	/**
	 * Elige principal (con color y legible sobre blanco) y acento de una lista ordenada.
	 *
	 * @param array $list Colores en orden de preferencia.
	 * @return array [principal, acento]
	 */
	public static function pick_pair( $list ) {
		$primary = self::first_colorful( $list, '', 0.55 );
		if ( ! $primary ) {
			$light = self::first_colorful( $list );
			if ( ! $light ) {
				return array( '', '' );
			}
			list( $h, $sat ) = self::hsl( $light );
			$primary         = self::from_hsl( $h, $sat, 0.38 );
		}
		return array( $primary, self::first_colorful( $list, $primary ) );
	}

	/**
	 * Logo del sitio (Personalizador / Elementor) o ícono del sitio.
	 *
	 * @return int
	 */
	public static function detect_logo() {
		$id = (int) get_theme_mod( 'custom_logo' );
		if ( $id && wp_attachment_is_image( $id ) ) {
			return $id;
		}
		$id = (int) get_option( 'site_logo' ); // Temas de bloques.
		if ( $id && wp_attachment_is_image( $id ) ) {
			return $id;
		}
		$id = (int) get_option( 'site_icon' );
		return $id && wp_attachment_is_image( $id ) ? $id : 0;
	}

	/* ---------------- Utilidades de color ---------------- */

	/**
	 * Normaliza a #rrggbb (acepta #rgb, #rrggbbaa y rgb()).
	 *
	 * @param mixed $c Color.
	 * @return string '' si no es válido.
	 */
	public static function hex( $c ) {
		$c = strtolower( trim( (string) $c ) );
		if ( preg_match( '/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/', $c, $m ) ) {
			return sprintf( '#%02x%02x%02x', min( 255, $m[1] ), min( 255, $m[2] ), min( 255, $m[3] ) );
		}
		if ( preg_match( '/^#?([0-9a-f]{3})$/', $c, $m ) ) {
			$h = $m[1];
			return '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		if ( preg_match( '/^#?([0-9a-f]{6})([0-9a-f]{2})?$/', $c, $m ) ) {
			return '#' . $m[1];
		}
		return '';
	}

	/**
	 * Hex a RGB.
	 *
	 * @param string $hex Color.
	 * @return int[]
	 */
	public static function rgb( $hex ) {
		$hex = ltrim( self::hex( $hex ), '#' );
		if ( '' === $hex ) {
			return array( 0, 0, 0 );
		}
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}

	/**
	 * Mezcla dos colores.
	 *
	 * @param string $a      Color.
	 * @param string $b      Color.
	 * @param float  $amount 0 = a, 1 = b.
	 * @return string
	 */
	public static function mix( $a, $b, $amount ) {
		$x = self::rgb( $a );
		$y = self::rgb( $b );
		$o = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$o[] = (int) round( $x[ $i ] + ( $y[ $i ] - $x[ $i ] ) * $amount );
		}
		return vsprintf( '#%02x%02x%02x', $o );
	}

	/**
	 * Luminancia relativa (WCAG).
	 *
	 * @param string $hex Color.
	 * @return float
	 */
	public static function luminance( $hex ) {
		$l = array();
		foreach ( self::rgb( $hex ) as $v ) {
			$v   = $v / 255;
			$l[] = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
	}

	/**
	 * Texto legible (blanco o casi negro) sobre un fondo.
	 *
	 * @param string $bg Fondo.
	 * @return string
	 */
	public static function readable_on( $bg ) {
		return self::luminance( $bg ) > 0.42 ? '#1a1a1a' : '#ffffff';
	}

	/**
	 * Hex a HSL.
	 *
	 * @param string $hex Color.
	 * @return float[] h (0-360), s (0-1), l (0-1)
	 */
	public static function hsl( $hex ) {
		list( $r, $g, $b ) = array_map(
			function ( $v ) {
				return $v / 255;
			},
			self::rgb( $hex )
		);
		$max = max( $r, $g, $b );
		$min = min( $r, $g, $b );
		$l   = ( $max + $min ) / 2;
		$d   = $max - $min;
		if ( 0.0 === (float) $d ) {
			return array( 0, 0, $l );
		}
		$s = $d / ( 1 - abs( 2 * $l - 1 ) );
		if ( $max === $r ) {
			$h = 60 * fmod( ( $g - $b ) / $d, 6 );
		} elseif ( $max === $g ) {
			$h = 60 * ( ( $b - $r ) / $d + 2 );
		} else {
			$h = 60 * ( ( $r - $g ) / $d + 4 );
		}
		return array( $h < 0 ? $h + 360 : $h, $s, $l );
	}

	/**
	 * HSL a hex.
	 *
	 * @param float $h Tono.
	 * @param float $s Saturación.
	 * @param float $l Luminosidad.
	 * @return string
	 */
	public static function from_hsl( $h, $s, $l ) {
		$h = fmod( fmod( $h, 360 ) + 360, 360 );
		$s = max( 0, min( 1, $s ) );
		$l = max( 0, min( 1, $l ) );
		$c = ( 1 - abs( 2 * $l - 1 ) ) * $s;
		$x = $c * ( 1 - abs( fmod( $h / 60, 2 ) - 1 ) );
		$m = $l - $c / 2;
		$seg = (int) floor( $h / 60 );
		$rgb = array( array( $c, $x, 0 ), array( $x, $c, 0 ), array( 0, $c, $x ), array( 0, $x, $c ), array( $x, 0, $c ), array( $c, 0, $x ) );
		$v   = $rgb[ min( 5, $seg ) ];
		return sprintf( '#%02x%02x%02x', round( ( $v[0] + $m ) * 255 ), round( ( $v[1] + $m ) * 255 ), round( ( $v[2] + $m ) * 255 ) );
	}

	/**
	 * ¿Tiene color (no es blanco, negro ni gris)?
	 *
	 * @param string $hex Color.
	 * @return bool
	 */
	public static function is_colorful( $hex ) {
		if ( ! self::hex( $hex ) ) {
			return false;
		}
		list( , $s, $l ) = self::hsl( $hex );
		return $s >= 0.25 && $l >= 0.12 && $l <= 0.85;
	}

	/**
	 * Primer color con color de la lista, distinto de $not.
	 *
	 * @param array  $list  Colores.
	 * @param string $not   Color a evitar.
	 * @param float  $max_l Luminosidad máxima (HSL).
	 * @return string
	 */
	public static function first_colorful( $list, $not = '', $max_l = 1.0 ) {
		foreach ( $list as $c ) {
			$c = self::hex( $c );
			if ( $c && $c !== $not && self::is_colorful( $c ) && self::hsl( $c )[2] <= $max_l ) {
				if ( $not ) {
					// Que se distinga del principal.
					list( $h1 ) = self::hsl( $not );
					list( $h2 ) = self::hsl( $c );
					$diff       = abs( $h1 - $h2 );
					if ( min( $diff, 360 - $diff ) < 18 ) {
						continue;
					}
				}
				return $c;
			}
		}
		return '';
	}

	/**
	 * Variables CSS de la marca.
	 *
	 * @param string $selector Selector.
	 * @return string
	 */
	public static function css_vars( $selector = ':root' ) {
		$b = self::get();
		return $selector . '{--cinsig-brand:' . $b['primary'] . ';--cinsig-brand-dark:' . $b['primary_dark'] . ';--cinsig-brand-2:' . $b['accent']
			. ';--cinsig-brand-2-dark:' . self::mix( $b['accent'], '#000000', 0.3 ) . ';--cinsig-brand-soft:' . $b['soft'] . ';--cinsig-brand-line:' . $b['line']
			. ';--cinsig-brand-on:' . $b['on_primary'] . ';--cinsig-brand-text:' . $b['text'] . '}';
	}

	/**
	 * Colores para el diseño de un certificado.
	 *
	 * @param array $design Diseño guardado.
	 * @return array
	 */
	public static function design_colors( $design ) {
		$b       = self::get();
		$primary = ! empty( $design['primary'] ) && 'auto' !== $design['primary'] ? self::hex( $design['primary'] ) : '';
		$accent  = ! empty( $design['accent'] ) && 'auto' !== $design['accent'] ? self::hex( $design['accent'] ) : '';
		return array(
			'primary' => $primary ? $primary : $b['primary'],
			'accent'  => $accent ? $accent : $b['accent'],
		);
	}
}
