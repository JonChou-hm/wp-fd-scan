<?php
/**
 * Lesuto Chameleon Commerce: Promo Block / Promo Grid server-side renderer.
 *
 * Mirrors shared/contracts/promo-settings.ts and chameleon-modules/src/modules/promo-block/tile.tsx
 * so the server-rendered first paint is the same DOM and the same CSS custom properties the
 * SDK hydrates to (no FOUC, no layout shift). Geometry lives in assets/css/chameleon-promo-tiles.css
 * (synced from shared/promo-tiles.css). Defaults live ONLY in config/module-config.json
 * (synced from shared/module-config.json). This class owns no default value.
 *
 * Settings cascade, low to high:
 *   1. config/module-config.json defaults
 *   2. Command Center site-wide defaults (lesuto_module_config option, then matching page rules)
 *   3. Studio instance (published module instance on a matching page rule)
 *   4. Shortcode attributes the author typed
 * Tile CONTENT (items, image, title, subtitle, href, cta) is the one exception: a saved Studio
 * instance replaces the shortcode content so a Studio edit shows on the page after a reload.
 *
 * @package Lesuto_Chameleon_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Promo_Renderer {

    public const MODULES = [ 'promo-block', 'promo-grid' ];

    /** Tile content keys. A saved Studio instance beats the shortcode for these only. */
    public const CONTENT_KEYS = [ 'items', 'image', 'title', 'subtitle', 'href', 'cta' ];

    private const MAX_TILES    = 24;
    private const MAX_B64      = 32768;
    private const MAX_RAW      = 65536;
    private const LAYOUTS      = [ 'grid', 'bento-tall-stacked', 'bento-left', '2x2' ];
    private const POSITIONS    = [ 'top-left', 'top-center', 'top-right', 'center', 'bottom-left', 'bottom-center', 'bottom-right' ];
    private const TITLE_TAGS   = [ 'h2', 'h3', 'h4', 'p' ];
    private const BUTTON_STYLES = [ 'solid', 'light', 'outline', 'link' ];
    /** Same closed list as PROMO_TABLET_BREAKPOINTS (shared/contracts/promo-settings.ts). */
    private const TABLET_BREAKPOINTS = [ '1024', '980', '900' ];
    private const DEFAULT_TABLET_BREAKPOINT = '1024';

    private const LEN_RE      = '/^(?:\d{1,4}(?:\.\d{1,3})?|\.\d{1,3})(?:px|rem|em|%|vw|vh|svh|dvh)$/iD';
    private const HEX_RE      = '/^#(?:[0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/iD';
    private const COLOR_FN_RE = '/^(?:rgba?|hsla?)\([0-9\s.,%\/]{1,48}\)$/iD';
    private const COLOR_NAME_RE = '/^[a-z]{3,20}$/iD';
    private const GRADIENT_RE = '/^(?:repeating-)?(?:linear|radial|conic)-gradient\([a-z0-9\s.,%()#\/+-]{1,220}\)$/iD';
    private const POSITION_RE = '/^(?:(?:\d{1,3}(?:\.\d{1,2})?(?:%|px)?|left|right|top|bottom|center)(?:\s+|$)){1,4}$/iD';
    private const RATIO_RE    = '/^(\d+(?:\.\d+)?)\s*[\/:]\s*(\d+(?:\.\d+)?)$/D';
    private const IMAGE_EXT_RE = '/\.(?:jpe?g|png|webp|gif|avif|svg)(?:[?#]|$)/i';

    /** @var array<string, array<int, array<string, string>>> mount attributes of the embeds rendered so far on this request, by module id */
    private static $mounts = [];

    // ------------------------------------------------------------------
    // Value sanitizers (same grammar as promo-settings.ts)
    // ------------------------------------------------------------------

    private static function str( $v ): string {
        if ( is_bool( $v ) ) {
            return $v ? 'true' : 'false';
        }
        if ( is_int( $v ) || is_float( $v ) ) {
            return (string) $v;
        }
        return is_string( $v ) ? trim( $v ) : '';
    }

    public static function length( $raw ): string {
        $v = self::str( $raw );
        if ( $v === '' || strlen( $v ) > 16 ) {
            return '';
        }
        if ( preg_match( '/^\d{1,4}(?:\.\d{1,3})?$/D', $v ) ) {
            return (float) $v == 0.0 ? '0' : $v . 'px';
        }
        return preg_match( self::LEN_RE, $v ) ? $v : '';
    }

    public static function color( $raw ): string {
        $v = self::str( $raw );
        if ( $v === '' || strlen( $v ) > 64 ) {
            return '';
        }
        if ( preg_match( self::HEX_RE, $v ) || preg_match( self::COLOR_FN_RE, $v ) || preg_match( self::COLOR_NAME_RE, $v ) ) {
            return $v;
        }
        return '';
    }

    public static function gradient( $raw ): string {
        $v = self::str( $raw );
        if ( $v === '' || strlen( $v ) > 240 || preg_match( '/url|expression|javascript/i', $v ) ) {
            return '';
        }
        return preg_match( self::GRADIENT_RE, $v ) ? $v : '';
    }

    private static function position( $raw ): string {
        $v = trim( (string) preg_replace( '/\s+/', ' ', self::str( $raw ) ) );
        return $v !== '' && strlen( $v ) <= 40 && preg_match( self::POSITION_RE, $v . ' ' ) ? $v : '';
    }

    private static function ratio( $raw ): string {
        if ( ! preg_match( self::RATIO_RE, self::str( $raw ), $m ) ) {
            return '';
        }
        return (float) $m[1] > 0 && (float) $m[2] > 0 ? $m[1] . '/' . $m[2] : '';
    }

    /** 0.6 -> "0.6", 0.05 -> "0.05", 1 -> "1". Same formatting as fmtNum in promo-settings.ts. */
    private static function fmt_num( float $n ): string {
        $s = rtrim( rtrim( number_format( $n, 3, '.', '' ), '0' ), '.' );
        return $s === '' || $s === '-0' ? '0' : $s;
    }

    private static function opacity( $raw ): string {
        $v = self::str( $raw );
        if ( $v === '' || ! is_numeric( $v ) ) {
            return '';
        }
        return self::fmt_num( min( 1.0, max( 0.0, (float) $v ) ) );
    }

    private static function cols( $raw ): string {
        $n = (int) self::str( $raw );
        return $n >= 1 && $n <= 6 ? (string) $n : '';
    }

    /** 'true' / 'false', both non-empty so an explicit off beats a lower layer's on (promoBool). */
    private static function bool_str( $raw ): string {
        $v = strtolower( self::str( $raw ) );
        if ( in_array( $v, [ 'true', '1', 'yes' ], true ) ) {
            return 'true';
        }
        if ( in_array( $v, [ 'false', '0', 'no' ], true ) ) {
            return 'false';
        }
        return '';
    }

    private static function one_of( $raw, array $allowed ): string {
        $v = strtolower( self::str( $raw ) );
        return in_array( $v, $allowed, true ) ? $v : '';
    }

    public static function layout_alias( $raw ): string {
        $v = strtolower( self::str( $raw ) );
        $v = (string) preg_replace( '/[_\s]+/', '-', $v );
        if ( $v === 'bento' || $v === 'bento-tall' || $v === 'bento-stacked' ) {
            return 'bento-tall-stacked';
        }
        if ( $v === '2-x-2' || $v === '2-by-2' ) {
            return '2x2';
        }
        return self::one_of( $v, self::LAYOUTS );
    }

    private static function clean( string $key, $raw ): string {
        switch ( $key ) {
            case 'layout':
                return self::layout_alias( $raw );
            case 'columns':
            case 'columnsTablet':
            case 'columnsMobile':
                return self::cols( $raw );
            case 'textPosition':
                return self::one_of( $raw, self::POSITIONS );
            case 'overlayColor':
                return preg_match( self::HEX_RE, self::str( $raw ) ) ? self::str( $raw ) : '';
            case 'overlayOpacity':
            case 'overlayEndOpacity':
                return self::opacity( $raw );
            case 'overlayGradient':
                return self::gradient( $raw );
            case 'imagePosition':
                return self::position( $raw );
            case 'titleTag':
                return self::one_of( $raw, self::TITLE_TAGS );
            case 'buttonStyle':
                return self::one_of( $raw, self::BUTTON_STYLES );
            case 'buttonBg':
            case 'buttonColor':
            case 'textBackdrop':
                return self::color( $raw );
            case 'textBackdropOpacity':
                return self::opacity( $raw );
            case 'aspectRatio':
                return self::ratio( $raw );
            case 'tabletBreakpoint':
                return self::one_of( preg_replace( '/px$/i', '', self::str( $raw ) ), self::TABLET_BREAKPOINTS );
            case 'tabletBento':
                return self::bool_str( $raw );
            case 'gap':
            case 'columnGap':
            case 'radius':
            case 'titleSize':
            case 'titleSizeMobile':
            case 'subtitleSize':
            case 'buttonRadius':
            case 'buttonOffset':
            case 'buttonOffsetMobile':
            case 'height':
            case 'heightTablet':
            case 'heightMobile':
            case 'heightMobileTall':
            case 'padding':
            case 'paddingTablet':
            case 'paddingMobile':
            case 'minHeight':
                return self::length( $raw );
            default:
                return self::str( $raw );
        }
    }

    // ------------------------------------------------------------------
    // Defaults: module-config.json only
    // ------------------------------------------------------------------

    /**
     * @return array<string, string>
     */
    private static function schema_defaults( string $module ): array {
        $out = [];
        foreach ( Lesuto_Module_Config::instance()->get_module_schema( $module ) as $field ) {
            if ( ! is_array( $field ) || ! isset( $field['key'] ) ) {
                continue;
            }
            if ( isset( $field['default'] ) && $field['default'] !== '' && $field['default'] !== null ) {
                $out[ (string) $field['key'] ] = (string) $field['default'];
            }
        }
        return $out;
    }

    /**
     * First layer (highest priority first) with a valid value, else the module-config default.
     *
     * @param array<int, array<string, mixed>> $layers_high_first
     * @param array<string, string>            $defaults
     */
    private static function pick( string $key, array $layers_high_first, array $defaults ): string {
        foreach ( $layers_high_first as $layer ) {
            if ( ! isset( $layer[ $key ] ) ) {
                continue;
            }
            $v = self::clean( $key, $layer[ $key ] );
            if ( $v !== '' ) {
                return $v;
            }
        }
        return self::clean( $key, $defaults[ $key ] ?? '' );
    }

    public static function build_overlay( string $position, string $color, string $start, string $end, string $custom ): string {
        if ( $custom !== '' ) {
            return $custom;
        }
        $a = (float) ( $start === '' ? 0 : $start );
        $b = (float) ( $end === '' ? 0 : $end );
        if ( $a <= 0 && $b <= 0 ) {
            return 'none';
        }
        $hex = preg_match( self::HEX_RE, $color ) ? substr( $color, 1 ) : '000000';
        if ( strlen( $hex ) <= 4 ) {
            $hex = implode( '', array_map( static function ( $c ) {
                return $c . $c;
            }, str_split( $hex ) ) );
        }
        $rgb = implode( ',', [ hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) ] );
        $rgba = static function ( float $o ) use ( $rgb ): string {
            return 'rgba(' . $rgb . ',' . self::fmt_num( $o ) . ')';
        };
        if ( $position === 'center' ) {
            $mid = $rgba( ( $a + $b ) / 2 );
            return 'linear-gradient(' . $mid . ', ' . $mid . ')';
        }
        $dir = str_starts_with( $position, 'bottom' ) ? 'to top' : 'to bottom';
        return 'linear-gradient(' . $dir . ', ' . $rgba( $a ) . ' 0%, ' . $rgba( $b ) . ' 70%)';
    }

    /**
     * Text backdrop fill, same as buildPromoTextBackdrop in promo-settings.ts: hex becomes rgba(),
     * other colours go through color-mix(); none / transparent / empty / opacity 0 turn it off.
     */
    public static function build_text_backdrop( string $color, string $opacity ): string {
        if ( $color === '' || preg_match( '/^(?:none|transparent)$/i', $color ) ) {
            return '';
        }
        $o = $opacity === '' ? 0.6 : (float) $opacity;
        if ( $o <= 0 ) {
            return '';
        }
        $o = min( 1.0, $o );
        if ( preg_match( self::HEX_RE, $color ) ) {
            $hex = substr( $color, 1 );
            if ( strlen( $hex ) <= 4 ) {
                $hex = implode( '', array_map( static function ( $c ) {
                    return $c . $c;
                }, str_split( $hex ) ) );
            }
            $rgb = implode( ',', [ hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) ] );
            return 'rgba(' . $rgb . ',' . self::fmt_num( $o ) . ')';
        }
        return 'color-mix(in srgb, ' . $color . ' ' . self::fmt_num( $o * 100 ) . '%, transparent)';
    }

    /** CSS named colours as `name:rrggbb` (same list as CSS_NAMED_HEX in promo-settings.ts). */
    private const CSS_NAMED_HEX = 
        'aliceblue:f0f8ff,antiquewhite:faebd7,aqua:00ffff,aquamarine:7fffd4,azure:f0ffff,beige:f5f5dc,' .
        'bisque:ffe4c4,black:000000,blanchedalmond:ffebcd,blue:0000ff,blueviolet:8a2be2,brown:a52a2a,' .
        'burlywood:deb887,cadetblue:5f9ea0,chartreuse:7fff00,chocolate:d2691e,coral:ff7f50,' .
        'cornflowerblue:6495ed,cornsilk:fff8dc,crimson:dc143c,cyan:00ffff,darkblue:00008b,' .
        'darkcyan:008b8b,darkgoldenrod:b8860b,darkgray:a9a9a9,darkgreen:006400,darkgrey:a9a9a9,' .
        'darkkhaki:bdb76b,darkmagenta:8b008b,darkolivegreen:556b2f,darkorange:ff8c00,darkorchid:9932cc,' .
        'darkred:8b0000,darksalmon:e9967a,darkseagreen:8fbc8f,darkslateblue:483d8b,darkslategray:2f4f4f,' .
        'darkslategrey:2f4f4f,darkturquoise:00ced1,darkviolet:9400d3,deeppink:ff1493,deepskyblue:00bfff,' .
        'dimgray:696969,dimgrey:696969,dodgerblue:1e90ff,firebrick:b22222,floralwhite:fffaf0,' .
        'forestgreen:228b22,fuchsia:ff00ff,gainsboro:dcdcdc,ghostwhite:f8f8ff,gold:ffd700,' .
        'goldenrod:daa520,gray:808080,green:008000,greenyellow:adff2f,grey:808080,honeydew:f0fff0,' .
        'hotpink:ff69b4,indianred:cd5c5c,indigo:4b0082,ivory:fffff0,khaki:f0e68c,lavender:e6e6fa,' .
        'lavenderblush:fff0f5,lawngreen:7cfc00,lemonchiffon:fffacd,lightblue:add8e6,lightcoral:f08080,' .
        'lightcyan:e0ffff,lightgoldenrodyellow:fafad2,lightgray:d3d3d3,lightgreen:90ee90,' .
        'lightgrey:d3d3d3,lightpink:ffb6c1,lightsalmon:ffa07a,lightseagreen:20b2aa,lightskyblue:87cefa,' .
        'lightslategray:778899,lightslategrey:778899,lightsteelblue:b0c4de,lightyellow:ffffe0,' .
        'lime:00ff00,limegreen:32cd32,linen:faf0e6,magenta:ff00ff,maroon:800000,mediumaquamarine:66cdaa,' .
        'mediumblue:0000cd,mediumorchid:ba55d3,mediumpurple:9370db,mediumseagreen:3cb371,' .
        'mediumslateblue:7b68ee,mediumspringgreen:00fa9a,mediumturquoise:48d1cc,mediumvioletred:c71585,' .
        'midnightblue:191970,mintcream:f5fffa,mistyrose:ffe4e1,moccasin:ffe4b5,navajowhite:ffdead,' .
        'navy:000080,oldlace:fdf5e6,olive:808000,olivedrab:6b8e23,orange:ffa500,orangered:ff4500,' .
        'orchid:da70d6,palegoldenrod:eee8aa,palegreen:98fb98,paleturquoise:afeeee,palevioletred:db7093,' .
        'papayawhip:ffefd5,peachpuff:ffdab9,peru:cd853f,pink:ffc0cb,plum:dda0dd,powderblue:b0e0e6,' .
        'purple:800080,rebeccapurple:663399,red:ff0000,rosybrown:bc8f8f,royalblue:4169e1,' .
        'saddlebrown:8b4513,salmon:fa8072,sandybrown:f4a460,seagreen:2e8b57,seashell:fff5ee,' .
        'sienna:a0522d,silver:c0c0c0,skyblue:87ceeb,slateblue:6a5acd,slategray:708090,slategrey:708090,' .
        'snow:fffafa,springgreen:00ff7f,steelblue:4682b4,tan:d2b48c,teal:008080,thistle:d8bfd8,' .
        'tomato:ff6347,turquoise:40e0d0,violet:ee82ee,wheat:f5deb3,white:ffffff,whitesmoke:f5f5f5,' .
        'yellow:ffff00,yellowgreen:9acd32';

    private static function lin_channel( float $v ): float {
        $x = $v / 255;
        return $x <= 0.03928 ? $x / 12.92 : pow( ( $x + 0.055 ) / 1.055, 2.4 );
    }

    private static function lum_of( float $r, float $g, float $b ): float {
        return 0.2126 * self::lin_channel( $r ) + 0.7152 * self::lin_channel( $g ) + 0.0722 * self::lin_channel( $b );
    }

    /** @return array{0: float, 1: float, 2: float} hsl to rgb (0-255), the standard CSS algorithm. */
    private static function hsl_to_rgb( float $h, float $s, float $l ): array {
        $hue = fmod( fmod( $h, 360.0 ) + 360.0, 360.0 ) / 360.0;
        $q   = $l < 0.5 ? $l * ( 1 + $s ) : $l + $s - $l * $s;
        $p   = 2 * $l - $q;
        $ch  = static function ( float $t ) use ( $p, $q ): float {
            $x = $t < 0 ? $t + 1 : ( $t > 1 ? $t - 1 : $t );
            if ( $x < 1 / 6 ) {
                $v = $p + ( $q - $p ) * 6 * $x;
            } elseif ( $x < 1 / 2 ) {
                $v = $q;
            } elseif ( $x < 2 / 3 ) {
                $v = $p + ( $q - $p ) * ( 2 / 3 - $x ) * 6;
            } else {
                $v = $p;
            }
            return round( $v * 255 );
        };
        return [ $ch( $hue + 1 / 3 ), $ch( $hue ), $ch( $hue - 1 / 3 ) ];
    }

    /** Relative luminance (0-1) of a sanitized colour (hex, rgb(), hsl(), any CSS name), or null when unreadable. Same as backdropLuminance in promo-settings.ts. */
    private static function backdrop_luminance( string $c ) {
        if ( preg_match( self::HEX_RE, $c ) ) {
            $hex = substr( $c, 1 );
            if ( strlen( $hex ) <= 4 ) {
                $hex = implode( '', array_map( static function ( $ch ) {
                    return $ch . $ch;
                }, str_split( $hex ) ) );
            }
            return self::lum_of( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
        }
        if ( preg_match( '/^rgba?\\(\\s*(\\d+(?:\\.\\d+)?)[\\s,]+(\\d+(?:\\.\\d+)?)[\\s,]+(\\d+(?:\\.\\d+)?)/i', $c, $m ) ) {
            return self::lum_of( (float) $m[1], (float) $m[2], (float) $m[3] );
        }
        if ( preg_match( '/^hsla?\\(\\s*(-?\\d+(?:\\.\\d+)?)(?:deg)?[\\s,]+(\\d+(?:\\.\\d+)?)%[\\s,]+(\\d+(?:\\.\\d+)?)%/i', $c, $m ) ) {
            list( $r, $g, $b ) = self::hsl_to_rgb( (float) $m[1], min( 100.0, (float) $m[2] ) / 100, min( 100.0, (float) $m[3] ) / 100 );
            return self::lum_of( $r, $g, $b );
        }
        $names = [];
        foreach ( explode( ',', self::CSS_NAMED_HEX ) as $kv ) {
            list( $k, $v ) = explode( ':', $kv );
            $names[ $k ]   = $v;
        }
        $key = strtolower( $c );
        if ( isset( $names[ $key ] ) ) {
            $v = $names[ $key ];
            return self::lum_of( hexdec( substr( $v, 0, 2 ) ), hexdec( substr( $v, 2, 2 ) ), hexdec( substr( $v, 4, 2 ) ) );
        }
        return null;
    }

    /** Whichever of white and the dark ink reads better on a mostly opaque backdrop; '' keeps the tile's white. Same as buildPromoTextBackdropInk in promo-settings.ts. */
    public static function build_text_backdrop_ink( string $color, string $opacity ): string {
        if ( self::build_text_backdrop( $color, $opacity ) === '' ) {
            return '';
        }
        $o = $opacity === '' ? 0.6 : (float) $opacity;
        if ( $o < 0.5 ) {
            return '';
        }
        $l = self::backdrop_luminance( $color );
        if ( $l === null ) {
            return '';
        }
        $dark_l   = self::lum_of( 0x1a, 0x1a, 0x1a );
        $on_white = 1.05 / ( $l + 0.05 );
        $on_dark  = ( $l + 0.05 ) / ( $dark_l + 0.05 );
        return $on_dark > $on_white ? '#1a1a1a' : '';
    }

    /**
     * @param array<int, array<string, mixed>> $layers_low_to_high
     * @return array<string, mixed>
     */
    public static function resolve_settings( string $module, array $layers_low_to_high ): array {
        $defaults = self::schema_defaults( $module );
        $layers   = array_reverse( $layers_low_to_high );
        $p        = static function ( string $key ) use ( $layers, $defaults ): string {
            return self::pick( $key, $layers, $defaults );
        };
        $is_grid = $module === 'promo-grid';
        $layout  = $is_grid ? ( $p( 'layout' ) !== '' ? $p( 'layout' ) : 'grid' ) : 'single';
        $columns = (int) $p( 'columns' );
        $columns = $columns > 0 ? $columns : 3;
        if ( $layout === 'bento-tall-stacked' ) {
            $columns = 3;
        } elseif ( $layout === 'bento-left' || $layout === '2x2' ) {
            $columns = 2;
        } elseif ( $layout === 'single' ) {
            $columns = 1;
        }
        $cols_tablet = $layout === 'single' ? 1 : ( (int) $p( 'columnsTablet' ) ?: 2 );
        $cols_mobile = $layout === 'single' ? 1 : ( (int) $p( 'columnsMobile' ) ?: 1 );
        $position    = $p( 'textPosition' ) !== '' ? $p( 'textPosition' ) : 'top-left';
        $height_m    = $p( 'heightMobile' );
        $gap         = $p( 'gap' ) !== '' ? $p( 'gap' ) : '8px';
        $radius      = $p( 'radius' ) !== '' ? $p( 'radius' ) : '0';
        return [
            'moduleId'           => $module,
            'layout'             => $layout,
            'columns'            => $columns,
            'columnsTablet'      => min( $cols_tablet, $columns ),
            'columnsMobile'      => $cols_mobile,
            'gap'                => $gap,
            'columnGap'          => $p( 'columnGap' ),
            'textPosition'       => $position,
            'radius'             => $radius,
            'overlay'            => self::build_overlay( $position, $p( 'overlayColor' ), $p( 'overlayOpacity' ), $p( 'overlayEndOpacity' ), $p( 'overlayGradient' ) ),
            'imagePosition'      => $p( 'imagePosition' ) !== '' ? $p( 'imagePosition' ) : '50% 50%',
            'titleSize'          => $p( 'titleSize' ),
            'titleSizeMobile'    => $p( 'titleSizeMobile' ),
            'titleTag'           => $p( 'titleTag' ) !== '' ? $p( 'titleTag' ) : 'h3',
            'subtitleSize'       => $p( 'subtitleSize' ),
            'buttonStyle'        => $p( 'buttonStyle' ) !== '' ? $p( 'buttonStyle' ) : 'solid',
            'buttonBg'           => $p( 'buttonBg' ),
            'buttonColor'        => $p( 'buttonColor' ),
            'buttonRadius'       => $p( 'buttonRadius' ),
            'buttonOffset'       => $p( 'buttonOffset' ),
            'buttonOffsetMobile' => $p( 'buttonOffsetMobile' ),
            'height'             => $p( 'height' ),
            'heightTablet'       => $p( 'heightTablet' ),
            'heightMobile'       => $height_m,
            'heightMobileTall'   => $p( 'heightMobileTall' ) !== '' ? $p( 'heightMobileTall' ) : $height_m,
            'padding'            => $p( 'padding' ),
            'paddingTablet'      => $p( 'paddingTablet' ),
            'paddingMobile'      => $p( 'paddingMobile' ),
            'aspectRatio'        => $p( 'aspectRatio' ),
            'minHeight'          => $p( 'minHeight' ),
            'tabletBreakpoint'   => $p( 'tabletBreakpoint' ) !== '' ? $p( 'tabletBreakpoint' ) : self::DEFAULT_TABLET_BREAKPOINT,
            'tabletBento'        => $p( 'tabletBento' ) === 'true',
            'textBackdrop'       => self::build_text_backdrop( $p( 'textBackdrop' ), $p( 'textBackdropOpacity' ) ),
            'textBackdropInk'    => self::build_text_backdrop_ink( $p( 'textBackdrop' ), $p( 'textBackdropOpacity' ) ),
        ];
    }

    /**
     * CSS custom properties on .chm-promo-root, same order as promoRootVars in TS.
     *
     * @param array<string, mixed> $s
     * @return array<int, array{0: string, 1: string}>
     */
    public static function root_vars( array $s ): array {
        $vars = [
            [ '--chm-cols', (string) $s['columns'] ],
            [ '--chm-cols-tablet', (string) $s['columnsTablet'] ],
            [ '--chm-cols-mobile', (string) $s['columnsMobile'] ],
            [ '--chm-promo-gap', $s['gap'] ],
            [ '--chm-promo-col-gap', $s['columnGap'] !== '' ? $s['columnGap'] : $s['gap'] ],
            [ '--chm-promo-height', $s['height'] ],
            [ '--chm-promo-height-tablet', $s['heightTablet'] ],
            [ '--chm-promo-height-mobile', $s['heightMobile'] ],
            [ '--chm-promo-height-mobile-tall', $s['heightMobileTall'] ],
            [ '--chm-promo-radius', $s['radius'] ],
            [ '--chm-promo-pad', $s['padding'] ],
            [ '--chm-promo-pad-tablet', $s['paddingTablet'] ],
            [ '--chm-promo-pad-mobile', $s['paddingMobile'] ],
            [ '--chm-promo-title-size', $s['titleSize'] ],
            [ '--chm-promo-title-size-mobile', $s['titleSizeMobile'] ],
            [ '--chm-promo-subtitle-size', $s['subtitleSize'] ],
            [ '--chm-promo-overlay', $s['overlay'] ],
            [ '--chm-promo-img-pos', $s['imagePosition'] ],
            [ '--chm-promo-btn-radius', $s['buttonRadius'] ],
            [ '--chm-promo-btn-offset', $s['buttonOffset'] ],
            [ '--chm-promo-btn-offset-mobile', $s['buttonOffsetMobile'] ],
        ];
        if ( $s['buttonBg'] !== '' ) {
            $vars[] = [ '--chm-promo-btn-bg', $s['buttonBg'] ];
        }
        if ( $s['buttonColor'] !== '' ) {
            $vars[] = [ '--chm-promo-btn-fg', $s['buttonColor'] ];
        }
        if ( $s['aspectRatio'] !== '' ) {
            $vars[] = [ '--chm-promo-ratio', $s['aspectRatio'] ];
        }
        if ( $s['minHeight'] !== '' ) {
            $vars[] = [ '--chm-promo-min-height', $s['minHeight'] ];
        }
        if ( $s['textBackdrop'] !== '' ) {
            $vars[] = [ '--chm-promo-text-bg', $s['textBackdrop'] ];
        }
        if ( $s['textBackdropInk'] !== '' ) {
            $vars[] = [ '--chm-promo-text-ink', $s['textBackdropInk'] ];
        }
        return $vars;
    }

    /**
     * data-* attributes on .chm-promo-grid, same as promoGridAttrs in TS.
     *
     * @param array<string, mixed> $s
     * @return array<int, array{0: string, 1: string}>
     */
    public static function grid_attrs( array $s ): array {
        $attrs = [
            [ 'data-layout', (string) $s['layout'] ],
            [ 'data-text-position', (string) $s['textPosition'] ],
            [ 'data-btn-style', (string) $s['buttonStyle'] ],
            [ 'data-cols-mobile', (string) $s['columnsMobile'] ],
        ];
        if ( $s['aspectRatio'] !== '' ) {
            $attrs[] = [ 'data-ratio', '1' ];
        }
        if ( $s['minHeight'] !== '' ) {
            $attrs[] = [ 'data-min-height', '1' ];
        }
        if ( $s['tabletBreakpoint'] !== self::DEFAULT_TABLET_BREAKPOINT ) {
            $attrs[] = [ 'data-tablet-bp', (string) $s['tabletBreakpoint'] ];
        }
        if ( $s['tabletBento'] ) {
            $attrs[] = [ 'data-tablet-bento', '1' ];
        }
        return $attrs;
    }

    /**
     * @param array<int, array<string, mixed>> $tiles
     * @return int[]
     */
    public static function tile_spans( array $tiles, string $layout ): array {
        $out = [];
        foreach ( $tiles as $i => $tile ) {
            if ( ( $tile['rowSpan'] ?? 1 ) === 2 ) {
                $out[] = 2;
            } elseif ( $layout === 'bento-tall-stacked' ) {
                $out[] = ( $i % 4 === 0 || $i % 4 === 3 ) ? 2 : 1;
            } elseif ( $layout === 'bento-left' ) {
                $out[] = $i % 3 === 0 ? 2 : 1;
            } else {
                $out[] = 1;
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------
    // Tile parsing (same sources and order as promo-tiles.ts)
    // ------------------------------------------------------------------

    private static function clean_str( $v ): string {
        return is_string( $v ) ? trim( $v ) : '';
    }

    private static function first_str( array $r, array $keys ): string {
        foreach ( $keys as $k ) {
            $v = self::clean_str( $r[ $k ] ?? null );
            if ( $v !== '' ) {
                return $v;
            }
        }
        return '';
    }

    /**
     * @param mixed $raw
     * @return array<string, mixed>|null
     */
    public static function normalize_tile( $raw, int $index ): ?array {
        if ( ! is_array( $raw ) ) {
            return null;
        }
        $shortcodes = Lesuto_Shortcodes::instance();
        $image    = self::first_str( $raw, [ 'image', 'src', 'imageUrl' ] );
        $title    = self::first_str( $raw, [ 'title', 'headline', 'label' ] );
        $subtitle = self::first_str( $raw, [ 'subtitle', 'text', 'description' ] );
        $href     = self::first_str( $raw, [ 'href', 'url', 'ctaLink', 'ctaUrl' ] );
        $cta      = self::first_str( $raw, [ 'cta', 'ctaText' ] );
        $alt      = self::first_str( $raw, [ 'imageAlt', 'alt' ] );
        if ( $alt === '' ) {
            $alt = $title;
        }
        if ( $image !== '' && ! $shortcodes->is_safe_public_image_url( $image ) ) {
            $image = '';
        }
        if ( $href !== '' && ! $shortcodes->is_safe_public_href( $href ) ) {
            $href = '';
        }
        if ( $image === '' && $title === '' ) {
            return null;
        }
        $span = $raw['rowSpan'] ?? $raw['row_span'] ?? '';
        return [
            'id'       => self::first_str( $raw, [ 'id' ] ) ?: 'promo-' . $index,
            'image'    => $image,
            'imageAlt' => $alt,
            'title'    => $title,
            'subtitle' => $subtitle,
            'href'     => $href,
            'cta'      => $cta,
            'rowSpan'  => (int) self::str( $span ) === 2 ? 2 : 1,
        ];
    }

    /**
     * @param mixed $raw
     * @return array<int, array<string, mixed>>
     */
    private static function tiles_from_array( $raw ): array {
        if ( ! is_array( $raw ) ) {
            return [];
        }
        $out  = [];
        $seen = [];
        foreach ( array_values( $raw ) as $i => $item ) {
            if ( count( $out ) >= self::MAX_TILES ) {
                break;
            }
            $tile = self::normalize_tile( $item, $i );
            if ( ! $tile ) {
                continue;
            }
            $key = strtolower( $tile['title'] ) . '::' . $tile['image'] . '::' . $tile['href'];
            if ( isset( $seen[ $key ] ) ) {
                continue;
            }
            $seen[ $key ] = true;
            $out[]        = $tile;
        }
        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private static function tiles_from_json( string $text ): array {
        $decoded = json_decode( $text, true );
        return is_array( $decoded ) && array_keys( $decoded ) === range( 0, count( $decoded ) - 1 ) ? self::tiles_from_array( $decoded ) : [];
    }

    private static function decode_entities( string $s ): string {
        return str_ireplace(
            [ '&quot;', '&#34;', '&#039;', '&apos;', '&lt;', '&gt;', '&amp;' ],
            [ '"', '"', "'", "'", '<', '>', '&' ],
            $s
        );
    }

    private static function decode_b64( string $raw ): ?string {
        $compact = (string) preg_replace( '/\s+/', '', $raw );
        if ( strlen( $compact ) > self::MAX_B64 || strlen( $compact ) < 8 || ! preg_match( '/^[A-Za-z0-9+\/]+={0,2}$/D', $compact ) ) {
            return null;
        }
        $bin = base64_decode( $compact, true );
        return is_string( $bin ) && $bin !== '' ? $bin : null;
    }

    private static function looks_like_image( string $s ): bool {
        return (bool) preg_match( self::IMAGE_EXT_RE, $s );
    }

    /**
     * Pipe rows: image|title|href|cta|subtitle|span, or title|subtitle|href|image|cta|span
     * when the 4th column is the image and the 1st is not. Same heuristic as parsePipePromoRow.
     *
     * @param string[] $parts
     * @return array<string, string>
     */
    public static function parse_pipe_row( array $parts ): array {
        $p = static function ( int $i ) use ( $parts ): string {
            return $parts[ $i ] ?? '';
        };
        $new_order = self::looks_like_image( $p( 3 ) ) && ! self::looks_like_image( $p( 0 ) );
        return $new_order
            ? [ 'title' => $p( 0 ), 'subtitle' => $p( 1 ), 'href' => $p( 2 ), 'image' => $p( 3 ), 'cta' => $p( 4 ), 'rowSpan' => $p( 5 ) ]
            : [ 'image' => $p( 0 ), 'title' => $p( 1 ), 'href' => $p( 2 ), 'cta' => $p( 3 ), 'subtitle' => $p( 4 ), 'rowSpan' => $p( 5 ) ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function tiles_from_pipes( string $raw ): array {
        $rows = array_values( array_filter( array_map( 'trim', explode( ';;', $raw ) ), static function ( $r ) {
            return $r !== '';
        } ) );
        $items = [];
        foreach ( $rows as $row ) {
            $parts = array_map( 'trim', explode( '|', $row ) );
            if ( count( $parts ) < 2 && ( $parts[0] ?? '' ) === '' ) {
                continue;
            }
            $items[] = self::parse_pipe_row( $parts );
        }
        return self::tiles_from_array( $items );
    }

    /**
     * First non-empty source wins: JSON, HTML-entity JSON, base64 JSON, then pipe rows.
     *
     * @param mixed ...$sources
     * @return array<int, array<string, mixed>>
     */
    public static function parse_tile_source( ...$sources ): array {
        foreach ( $sources as $raw ) {
            if ( $raw === null || $raw === '' ) {
                continue;
            }
            if ( is_array( $raw ) ) {
                $tiles = self::tiles_from_array( $raw );
                if ( $tiles ) {
                    return $tiles;
                }
                continue;
            }
            $text = trim( (string) $raw );
            if ( $text === '' || strlen( $text ) > self::MAX_RAW ) {
                continue;
            }
            $tiles = self::tiles_from_json( $text );
            if ( $tiles ) {
                return $tiles;
            }
            $tiles = self::tiles_from_json( self::decode_entities( $text ) );
            if ( $tiles ) {
                return $tiles;
            }
            $bin = self::decode_b64( $text );
            if ( $bin !== null ) {
                $tiles = self::tiles_from_json( $bin );
                if ( ! $tiles ) {
                    $tiles = self::tiles_from_json( self::decode_entities( $bin ) );
                }
                if ( ! $tiles ) {
                    $tiles = self::tiles_from_pipes( self::decode_entities( $bin ) );
                }
                if ( $tiles ) {
                    return $tiles;
                }
            }
            $tiles = self::tiles_from_pipes( self::decode_entities( $text ) );
            if ( $tiles ) {
                return $tiles;
            }
        }
        return [];
    }

    /**
     * Child tiles: [lesuto_promo_grid][lesuto_promo_tile image="" title=""][/lesuto_promo_grid].
     * Parsed without executing so page builders that mangle JSON attributes still work.
     *
     * @return array<int, array<string, string>>
     */
    public static function child_tiles( ?string $content ): array {
        if ( ! is_string( $content ) || $content === '' || strpos( $content, '[' ) === false ) {
            return [];
        }
        $tag = Lesuto_Shortcodes::TILE_TAG;
        if ( ! preg_match_all( '/' . get_shortcode_regex( [ $tag ] ) . '/', $content, $matches, PREG_SET_ORDER ) ) {
            return [];
        }
        $items = [];
        foreach ( $matches as $m ) {
            $atts = shortcode_parse_atts( $m[3] );
            if ( ! is_array( $atts ) ) {
                continue;
            }
            $item = [];
            foreach ( [ 'image', 'title', 'subtitle', 'href', 'cta', 'collection' ] as $k ) {
                if ( isset( $atts[ $k ] ) && is_string( $atts[ $k ] ) ) {
                    $item[ $k ] = $atts[ $k ];
                }
            }
            // [lesuto_promo_tile collection="slug" hide_if_empty="true"]: the SDK checks the
            // collection for the shopper's country and hides the tile when it is empty.
            if ( isset( $atts['hide_if_empty'] ) && is_string( $atts['hide_if_empty'] ) ) {
                $item['hideIfEmpty'] = $atts['hide_if_empty'];
            }
            $item['alt']     = isset( $atts['alt'] ) && is_string( $atts['alt'] ) ? $atts['alt'] : ( $atts['image_alt'] ?? '' );
            $item['rowSpan'] = (string) ( $atts['row_span'] ?? $atts['span'] ?? '' );
            $items[]         = $item;
        }
        return $items;
    }

    // ------------------------------------------------------------------
    // Layers: Command Center and Studio instance
    // ------------------------------------------------------------------

    /**
     * Keys come as camelCase or kebab-case; values are strings. Empty values drop out.
     *
     * @param array<string, mixed> $raw
     * @return array<string, string>
     */
    private static function normalize_layer( array $raw ): array {
        $out = [];
        foreach ( $raw as $k => $v ) {
            if ( ! is_string( $k ) || str_starts_with( $k, 'chm-' ) || str_starts_with( $k, 'chm_' ) ) {
                continue;
            }
            if ( is_array( $v ) ) {
                $v = wp_json_encode( $v );
            }
            $s = is_string( $v ) ? trim( $v ) : self::str( $v );
            if ( $s === '' || $s === '[]' || $s === 'null' ) {
                continue;
            }
            $key = strpos( $k, '-' ) !== false ? lcfirst( str_replace( ' ', '', ucwords( str_replace( '-', ' ', $k ) ) ) ) : $k;
            $out[ $key ] = $s;
        }
        return $out;
    }

    /**
     * Mirrors shared/contracts/page-url-scope.ts matchUrlPattern: `/blog*` covers /blog and
     * pages under /blog/ (never /blogroll), `/products/*` covers pages under /products/ (not
     * the listing), a mid-pattern `*` is one segment, and a query-keyed page (`/?page_id=12`)
     * only matches a pattern for that page or a global one.
     */
    private static function url_pattern_matches( string $pattern, string $path ): bool {
        if ( $pattern === '' ) {
            return false;
        }
        if ( $pattern === $path || $pattern === '*' || $pattern === '/*' ) {
            return true;
        }
        // REQUEST_URI is attacker-controlled: cap it (and the pattern) so a multi-wildcard rule cannot be driven into heavy backtracking.
        if ( strlen( $path ) > 2048 || strlen( $pattern ) > 512 ) {
            return false;
        }
        $canon_pattern = self::canonical_url_path( $pattern );
        $canon_path    = self::canonical_url_path( $path );
        if ( $canon_pattern === $canon_path ) {
            return true;
        }
        if ( ( strpos( $canon_path, '?' ) !== false ) !== ( strpos( $canon_pattern, '?' ) !== false ) ) {
            return false;
        }
        if ( strpos( $canon_pattern, '*' ) === false ) {
            return false;
        }
        $body = $canon_pattern;
        $tail = '';
        if ( substr( $body, -2 ) === '/*' ) {
            $body = substr( $body, 0, -1 );
            $tail = '.+';
        } elseif ( substr( $body, -1 ) === '*' ) {
            $body = substr( $body, 0, -1 );
            $tail = '(?:\/.*)?';
        }
        $parts = array_map( static function ( $part ) {
            return preg_quote( $part, '/' );
        }, explode( '*', $body ) );
        $regex = '/^' . implode( '[^\/?]*', $parts ) . $tail . '$/D';
        return (bool) preg_match( $regex, $canon_path );
    }

    /**
     * Page key for this request. Mirrors pageScopeKey in shared/contracts/page-url-scope.ts:
     * the path, or `/?page_id=12` style on plain permalinks where every page's path is `/`.
     */
    private static function page_scope_key( string $uri ): string {
        $path = (string) wp_parse_url( $uri, PHP_URL_PATH );
        $path = $path === '' ? '/' : $path;
        $query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
        if ( $query === '' ) {
            return $path;
        }
        parse_str( $query, $params );
        $parts = [];
        foreach ( [ 'page_id', 'p', 'product', 'post_type', 'cat', 'tag', 'attachment_id' ] as $key ) {
            if ( isset( $params[ $key ] ) && is_string( $params[ $key ] ) && preg_match( '/^[\w-]{1,80}$/', $params[ $key ] ) ) {
                $parts[] = $key . '=' . $params[ $key ];
            }
        }
        if ( ! $parts ) {
            return $path;
        }
        $is_root = $path === '/' || (bool) preg_match( '/\/index\.php$/', $path );
        return $is_root ? '/?' . implode( '&', $parts ) : $path;
    }

    /** Trailing slash is not significant ("/shop" and "/shop/" are one page; WordPress pretty URLs add it). Mirrors the SDK canonicalUrlPath. */
    private static function canonical_url_path( string $path ): string {
        if ( $path === '' ) {
            return '/';
        }
        if ( substr( $path, -1 ) === '*' ) {
            return $path;
        }
        $query = '';
        $q     = strpos( $path, '?' );
        if ( $q !== false ) {
            $query = substr( $path, $q );
            $path  = substr( $path, 0, $q );
        }
        $trimmed = rtrim( $path, '/' );
        return ( $trimmed === '' ? '/' : $trimmed ) . $query;
    }

    /**
     * Page rules whose urlPattern matches the current request path.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function matched_rules(): array {
        $rules = get_option( 'lesuto_page_rules', [] );
        if ( ! is_array( $rules ) || ! $rules ) {
            return [];
        }
        $uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $path = self::page_scope_key( $uri );
        $out  = [];
        foreach ( $rules as $rule ) {
            if ( is_array( $rule ) && isset( $rule['urlPattern'] ) && is_string( $rule['urlPattern'] )
                && self::url_pattern_matches( $rule['urlPattern'], $path ) ) {
                $out[] = $rule;
            }
        }
        return $out;
    }

    /**
     * Command Center defaults: site-wide moduleConfig, then matching page rules.
     *
     * @param array<int, array<string, mixed>> $rules
     * @return array<string, string>
     */
    public static function command_center_layer( string $module, array $rules ): array {
        $merged = [];
        $site   = get_option( 'lesuto_module_config', [] );
        if ( is_array( $site ) && isset( $site[ $module ] ) && is_array( $site[ $module ] ) ) {
            $merged = self::normalize_layer( $site[ $module ] );
        }
        foreach ( $rules as $rule ) {
            if ( isset( $rule['moduleConfig'][ $module ] ) && is_array( $rule['moduleConfig'][ $module ] ) ) {
                $merged = array_merge( $merged, self::normalize_layer( $rule['moduleConfig'][ $module ] ) );
            }
        }
        return $merged;
    }

    /**
     * Published Studio instance for the newest embed of $module on this request. Pairs
     * every embed rendered so far with pair_host_mounts (the PHP twin of pairHostMounts
     * in chameleon-modules/src/shared/host-mount-pairing.ts) and returns the layer of
     * the last one. Instances Studio added (explicit marker) or positioned (saved
     * placement) are never adopted by a shortcode.
     *
     * The SDK pairs against every mount on the finished page. PHP renders top to bottom,
     * so the embeds not rendered yet come from a scan of the post content
     * (page_mounts). Embeds outside the post content (widgets, templates) are only
     * known once rendered.
     *
     * @param array<int, array<string, mixed>>  $rules
     * @param array<int, array<string, string>> $mounts attribute maps, DOM order
     * @return array<string, string>|null
     */
    public static function studio_layer( string $module, array $rules, array $mounts ): ?array {
        if ( ! $mounts ) {
            return null;
        }
        $of_type = [];
        $placed  = [];
        foreach ( $rules as $rule ) {
            foreach ( (array) ( $rule['placements'] ?? [] ) as $placement ) {
                if ( is_array( $placement ) && ! empty( $placement['instanceId'] ) ) {
                    $placed[ (string) $placement['instanceId'] ] = true;
                }
            }
            foreach ( (array) ( $rule['moduleInstances'] ?? [] ) as $inst ) {
                if ( is_array( $inst ) && ( $inst['moduleType'] ?? '' ) === $module ) {
                    $of_type[] = $inst;
                }
            }
        }
        $mounts = array_values( $mounts );
        $paired = self::pair_host_mounts( $module, $of_type, self::page_mounts( $module, $mounts ), $placed );
        $inst   = $paired[ count( $mounts ) - 1 ] ?? null;
        return $inst ? self::normalize_layer( self::instance_config( $inst ) ) : null;
    }

    /** @var array<string, array<int, array<string, string>>>|null promo embeds found in the post content, by module id */
    private static $scanned = null;

    /** Promo shortcode tag => module id. */
    private const SHORTCODE_MODULES = [
        'lesuto_promo_block' => 'promo-block',
        'lesuto_promo_grid'  => 'promo-grid',
    ];

    /**
     * Every mount of $module on the page, in DOM order: the embeds rendered so far, then
     * the ones still ahead in the post content. The scan is used only while it agrees
     * with what was rendered (same count so far, same instance ids and occurrences), so
     * an embed rendered from a widget or template never shifts the pairing.
     *
     * @param array<int, array<string, string>> $rendered
     * @return array<int, array<string, string>>
     */
    private static function page_mounts( string $module, array $rendered ): array {
        $scanned = self::scanned_page_mounts( $module );
        if ( count( $scanned ) <= count( $rendered ) ) {
            return $rendered;
        }
        $keys = [ 'data-chm-instance', 'data-instance', 'data-chameleon-instance-id', 'data-chm-host-occurrence' ];
        foreach ( $rendered as $i => $attrs ) {
            foreach ( $keys as $key ) {
                if ( (string) ( $attrs[ $key ] ?? '' ) !== (string) ( $scanned[ $i ][ $key ] ?? '' ) ) {
                    return $rendered;
                }
            }
        }
        return array_merge( $rendered, array_slice( $scanned, count( $rendered ) ) );
    }

    /**
     * @return array<int, array<string, string>>
     */
    private static function scanned_page_mounts( string $module ): array {
        if ( self::$scanned === null ) {
            self::$scanned = [];
            $post    = function_exists( 'get_post' ) ? get_post() : null;
            $content = is_object( $post ) && isset( $post->post_content ) ? (string) $post->post_content : '';
            if ( $content !== '' && function_exists( 'get_shortcode_regex' ) && function_exists( 'shortcode_parse_atts' ) ) {
                $pattern = '/' . get_shortcode_regex( array_keys( self::SHORTCODE_MODULES ) ) . '/';
                if ( preg_match_all( $pattern, $content, $found, PREG_SET_ORDER ) ) {
                    foreach ( $found as $sc ) {
                        if ( ( $sc[1] ?? '' ) === '[' && ( $sc[6] ?? '' ) === ']' ) {
                            continue; // [[escaped]] shortcode prints literally
                        }
                        $mod  = self::SHORTCODE_MODULES[ $sc[2] ] ?? '';
                        $atts = shortcode_parse_atts( $sc[3] ?? '' );
                        $atts = is_array( $atts ) ? $atts : [];
                        // Same as render_promo_grid: enclosed [lesuto_promo_tile] children become
                        // the items the embed prints, so this scan has the attributes (and host
                        // key) the rendered embed will have.
                        if ( $mod === 'promo-grid' && (string) ( $atts['items'] ?? '' ) === '' && (string) ( $atts['items_b64'] ?? '' ) === '' ) {
                            $children = self::child_tiles( isset( $sc[5] ) ? (string) $sc[5] : null );
                            if ( $children ) {
                                $atts['items'] = (string) wp_json_encode( $children );
                            }
                        }
                        if ( $mod !== '' ) {
                            self::$scanned[ $mod ][] = self::mount_attributes( $mod, is_array( $atts ) ? $atts : [], null );
                        }
                    }
                }
            }
        }
        return self::$scanned[ $module ] ?? [];
    }

    /**
     * Mirrors pairHostMounts (chameleon-modules/src/shared/host-mount-pairing.ts) step for step:
     * 1. explicit id on the mount, 2. saved host key (chm-host-key, see host_mount_keys),
     * 3. saved host selector, 4. saved host occurrence, 5. leftover claimable instances in
     * saved order onto leftover mounts in DOM order.
     *
     * @param array<int, array<string, mixed>>  $instances saved module instances (any type)
     * @param array<int, array<string, string>> $mounts    mount attribute maps, DOM order
     * @param array<string, bool>               $placed    instance ids with a saved placement
     * @return array<int, array<string, mixed>> mount index => paired instance
     */
    public static function pair_host_mounts( string $module, array $instances, array $mounts, array $placed = [] ): array {
        $paired  = [];
        $of_type = array_values( array_filter( $instances, static function ( $inst ) use ( $module ) {
            return is_array( $inst ) && ( $inst['moduleType'] ?? '' ) === $module;
        } ) );
        $mounts = array_values( $mounts );
        if ( ! $of_type || ! $mounts ) {
            return $paired;
        }
        $mount_keys = self::host_mount_keys( $mounts );
        $claimed   = [];
        $claimable = [];
        foreach ( $of_type as $k => $inst ) {
            if ( ! self::has_explicit_studio_ownership( self::instance_config( $inst ) )
                && ! isset( $placed[ (string) ( $inst['instanceId'] ?? '' ) ] ) ) {
                $claimable[] = $k;
            }
        }

        // 1. Explicit ids. Any instance of the type, including Studio-owned ones.
        $open = [];
        foreach ( $mounts as $m => $attrs ) {
            $id = self::explicit_mount_instance_id( $attrs );
            if ( $id !== '' ) {
                $hit = null;
                foreach ( $of_type as $k => $inst ) {
                    if ( (string) ( $inst['instanceId'] ?? '' ) === $id && ! isset( $claimed[ $k ] ) ) {
                        $hit = $k;
                        break;
                    }
                }
                if ( $hit !== null ) {
                    $paired[ $m ]    = $of_type[ $hit ];
                    $claimed[ $hit ] = true;
                    continue;
                }
                // A hand-written embed still carrying a type-based id pairs like an id-less mount.
                if ( self::is_legacy_instance_id( $id, $module ) && ! self::is_studio_stamped_mount( $attrs ) ) {
                    $open[ $m ] = $attrs;
                }
                continue;
            }
            if ( ! self::is_studio_stamped_mount( $attrs ) ) {
                $open[ $m ] = $attrs;
            }
        }

        // 2. Saved host key.
        $by_key = [];
        foreach ( $claimable as $k ) {
            $key = trim( (string) ( self::instance_config( $of_type[ $k ] )['chm-host-key'] ?? '' ) );
            if ( $key !== '' && ! isset( $by_key[ $key ] ) ) {
                $by_key[ $key ] = $k;
            }
        }
        $key_open = [];
        foreach ( $open as $m => $attrs ) {
            $key = $mount_keys[ $m ] ?? '';
            $hit = ( $key !== '' && isset( $by_key[ $key ] ) ) ? $by_key[ $key ] : null;
            if ( $hit !== null && ! isset( $claimed[ $hit ] ) ) {
                $paired[ $m ]    = $of_type[ $hit ];
                $claimed[ $hit ] = true;
            } else {
                $key_open[ $m ] = $attrs;
            }
        }

        // 3. Saved selector.
        $still_open = [];
        foreach ( $key_open as $m => $attrs ) {
            $hit = null;
            foreach ( $claimable as $k ) {
                if ( isset( $claimed[ $k ] ) ) {
                    continue;
                }
                $sel = trim( (string) ( self::instance_config( $of_type[ $k ] )['chm-host-selector'] ?? '' ) );
                if ( $sel !== '' && self::mount_matches_selector( $attrs, $sel ) ) {
                    $hit = $k;
                    break;
                }
            }
            if ( $hit !== null ) {
                $paired[ $m ]    = $of_type[ $hit ];
                $claimed[ $hit ] = true;
            } else {
                $still_open[ $m ] = $attrs;
            }
        }

        // 4. Saved occurrence.
        $after_occ = [];
        foreach ( $still_open as $m => $attrs ) {
            $occ = (string) ( $attrs['data-chm-host-occurrence'] ?? '' );
            $hit = null;
            if ( $occ !== '' ) {
                foreach ( $claimable as $k ) {
                    $cfg = self::instance_config( $of_type[ $k ] );
                    if ( ! isset( $claimed[ $k ] )
                        && (string) ( $cfg['chm-origin'] ?? '' ) === 'host'
                        && (string) ( $cfg['chm-host-occurrence'] ?? '' ) === $occ ) {
                        $hit = $k;
                        break;
                    }
                }
            }
            if ( $hit !== null ) {
                $paired[ $m ]    = $of_type[ $hit ];
                $claimed[ $hit ] = true;
            } else {
                $after_occ[] = $m;
            }
        }

        // 5. Leftovers in order.
        $leftovers = [];
        foreach ( $claimable as $k ) {
            if ( ! isset( $claimed[ $k ] ) ) {
                $leftovers[] = $k;
            }
        }
        $n = min( count( $after_occ ), count( $leftovers ) );
        for ( $i = 0; $i < $n; $i++ ) {
            $paired[ $after_occ[ $i ] ] = $of_type[ $leftovers[ $i ] ];
        }
        ksort( $paired );
        return $paired;
    }

    /**
     * @param array<string, mixed> $inst
     * @return array<string, mixed>
     */
    private static function instance_config( array $inst ): array {
        return isset( $inst['config'] ) && is_array( $inst['config'] ) ? $inst['config'] : [];
    }

    /**
     * Mirrors explicitMountInstanceId: runtime-minted ids do not count.
     *
     * @param array<string, string> $attrs
     */
    private static function explicit_mount_instance_id( array $attrs ): string {
        if ( (string) ( $attrs['data-chm-runtime-mint'] ?? '' ) === '1' ) {
            return '';
        }
        foreach ( [ 'data-chm-instance', 'data-instance', 'data-chameleon-instance-id' ] as $name ) {
            $v = (string) ( $attrs[ $name ] ?? '' );
            if ( $v !== '' ) {
                return trim( $v );
            }
        }
        return '';
    }

    /**
     * Mirrors ensureHostMountKeys (shared/contracts/host-mount-key.ts): the key each mount
     * carries (data-chm-host-key) or gets, in DOM order. Identical mounts take an ordinal
     * suffix (-2, -3) after the first; Studio-stamped mounts get none.
     *
     * @param array<int, array<string, string>> $mounts
     * @return array<int, string> mount index => key ('' for Studio-stamped mounts)
     */
    private static function host_mount_keys( array $mounts ): array {
        $keys = [];
        $used = [];
        foreach ( $mounts as $m => $attrs ) {
            $k = trim( (string) ( $attrs['data-chm-host-key'] ?? '' ) );
            if ( $k !== '' ) {
                $keys[ $m ]  = $k;
                $used[ $k ] = true;
            }
        }
        foreach ( $mounts as $m => $attrs ) {
            if ( isset( $keys[ $m ] ) ) {
                continue;
            }
            if ( self::is_studio_stamped_mount( $attrs ) ) {
                $keys[ $m ] = '';
                continue;
            }
            $base = self::host_mount_key_base( (string) ( $attrs['data-chameleon'] ?? '' ), $attrs );
            $key  = $base;
            for ( $n = 2; isset( $used[ $key ] ); $n++ ) {
                $key = $base . '-' . $n;
            }
            $used[ $key ] = true;
            $keys[ $m ]   = $key;
        }
        ksort( $keys );
        return $keys;
    }

    /**
     * Mirrors hostMountKeyBase: type plus the authored data-* attributes as the browser sees
     * them. JSON-ish attributes are printed base64 (Lesuto_Shortcodes::sdk_data_attr), so they
     * are hashed in that printed form.
     *
     * @param array<string, string> $attrs
     */
    public static function host_mount_key_base( string $module, array $attrs ): string {
        // Mirrors NON_AUTHORED_ATTRS (shared/contracts/host-mount-key.ts): identity, and state only the SDK writes.
        $skip  = [
            'data-chameleon', 'data-chameleon-wrapper', 'data-instance', 'data-chameleon-instance-id', 'data-auto-placed',
            'data-chameleon-auto-product', 'data-spv', 'data-search-sidebar-height', 'data-chameleon-empty',
            'data-no-translation', 'data-no-dynamic-translation', 'data-wg-notranslate',
        ];
        $jsony = [ 'data-slides', 'data-banners', 'data-demo-slides', 'data-items' ];
        $parts = [];
        foreach ( $attrs as $name => $value ) {
            $name  = strtolower( (string) $name );
            $value = (string) $value;
            if ( strpos( $name, 'data-' ) !== 0 || strpos( $name, 'data-chm-' ) === 0 || in_array( $name, $skip, true ) ) {
                continue;
            }
            if ( in_array( $name, $jsony, true ) ) {
                $name .= '-b64';
                $value = base64_encode( html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
            }
            $parts[] = $name . '=' . $value;
        }
        sort( $parts, SORT_STRING );
        return 'k1-' . self::host_key_hash( $module . "\n" . implode( "\n", $parts ) );
    }

    /** Mirrors hostKeyHash: two 32-bit FNV-1a style hashes over the UTF-8 bytes, base36. */
    public static function host_key_hash( string $input ): string {
        $a   = 0x811c9dc5;
        $b   = 0x050c5d1f;
        $len = strlen( $input );
        for ( $i = 0; $i < $len; $i++ ) {
            $c = ord( $input[ $i ] );
            $a = ( ( $a ^ $c ) * 0x01000193 ) & 0xFFFFFFFF;
            $b = ( ( $b ^ $c ) * 0x01000193 ) & 0xFFFFFFFF;
            $b = ( $b ^ ( $b >> 15 ) ) & 0xFFFFFFFF;
        }
        return base_convert( (string) $a, 10, 36 ) . '.' . base_convert( (string) $b, 10, 36 );
    }

    /**
     * Mirrors isStudioStampedMount.
     *
     * @param array<string, string> $attrs
     */
    private static function is_studio_stamped_mount( array $attrs ): bool {
        return (string) ( $attrs['data-chm-studio'] ?? '' ) === '1'
            || (string) ( $attrs['data-chm-origin'] ?? '' ) === 'studio'
            || array_key_exists( 'data-auto-placed', $attrs );
    }

    /** Mirrors isLegacyInstanceId (shared/contracts/deployment-instance-id.ts). */
    private static function is_legacy_instance_id( string $id, string $module ): bool {
        $id = trim( $id );
        if ( $id === '' ) {
            return true;
        }
        if ( strpos( $id, 'inst_' ) === 0 ) {
            return false;
        }
        if ( $id === $module || substr( $id, -5 ) === '-auto' ) {
            return true;
        }
        if ( preg_match( '/^chm-[a-z0-9-]+-[a-z0-9]{6,12}$/iD', $id ) ) {
            return true;
        }
        return (bool) preg_match( '/^' . preg_quote( $module, '/' ) . '-\d+$/D', $id );
    }

    /**
     * Element.matches() for a shortcode mount: a `<div>` carrying only data-* attributes.
     * Supports what Studio's hostModuleSelector saves for such a mount: compound selectors
     * of a tag, `#id`, `.class` and `[attr]` / `[attr="value"]`, optionally comma-separated.
     * Combinators, pseudo-classes and structural paths need the page DOM and count as no
     * match, as the SDK does for a stale selector.
     *
     * @param array<string, string> $attrs
     */
    public static function mount_matches_selector( array $attrs, string $selector ): bool {
        $have = [];
        foreach ( $attrs as $name => $value ) {
            $have[ strtolower( (string) $name ) ] = (string) $value;
        }
        $attr_re = '/\G\[\s*([a-zA-Z_][a-zA-Z0-9_:.-]*)\s*(?:=\s*(?:"((?:[^"\\\\]|\\\\.)*)"|\'((?:[^\'\\\\]|\\\\.)*)\'|([a-zA-Z0-9_-]+))\s*)?\]/';
        $len = strlen( $selector );
        $pos = 0;
        $any = false;
        while ( true ) {
            $ok     = true;
            $parsed = false;
            $pos += strspn( $selector, " \t\n\r\f", $pos );
            if ( preg_match( '/\G(\*|[a-zA-Z][a-zA-Z0-9-]*)/', $selector, $m, 0, $pos ) ) {
                $ok      = $m[1] === '*' || strtolower( $m[1] ) === 'div';
                $pos    += strlen( $m[0] );
                $parsed  = true;
            }
            while ( $pos < $len ) {
                $c = $selector[ $pos ];
                if ( $c === '#' || $c === '.' ) {
                    if ( ! preg_match( '/\G[#.](?:[a-zA-Z0-9_-]|\\\\.)+/', $selector, $m, 0, $pos ) ) {
                        return false;
                    }
                    $ok      = false; // the mount has no id or class attribute
                    $pos    += strlen( $m[0] );
                    $parsed  = true;
                    continue;
                }
                if ( $c !== '[' ) {
                    break;
                }
                if ( ! preg_match( $attr_re, $selector, $m, PREG_UNMATCHED_AS_NULL, $pos ) ) {
                    return false;
                }
                $name = strtolower( (string) $m[1] );
                $raw  = $m[2] ?? $m[3] ?? $m[4] ?? null;
                if ( ! array_key_exists( $name, $have ) ) {
                    $ok = false;
                } elseif ( $raw !== null && $have[ $name ] !== preg_replace( '/\\\\(.)/s', '$1', $raw ) ) {
                    $ok = false;
                }
                $pos    += strlen( (string) $m[0] );
                $parsed  = true;
            }
            $pos += strspn( $selector, " \t\n\r\f", $pos );
            if ( ! $parsed ) {
                return false;
            }
            if ( $pos >= $len ) {
                // A list matches when any part matches; an unreadable part already returned false.
                return $any || $ok;
            }
            if ( $selector[ $pos ] !== ',' ) {
                return false; // combinator or pseudo-class: needs the page DOM
            }
            $any = $any || $ok;
            $pos++;
        }
    }

    /**
     * The attributes Lesuto_Shortcodes::sdk_container() writes on this embed's mount, so the
     * saved selector and occurrence pair here as they do in the browser.
     *
     * @param array<string, mixed>     $atts
     * @param array<string, bool>|null $authored
     * @return array<string, string>
     */
    public static function mount_attributes( string $module, array $atts, ?array $authored ): array {
        $out = [ 'data-chameleon' => $module ];
        foreach ( $atts as $key => $val ) {
            if ( ! is_string( $key ) || '' === $val || null === $val || false === $val || ! is_scalar( $val ) ) {
                continue;
            }
            if ( in_array( $key, [ 'mode', 'redirect', 'host_chrome' ], true ) ) {
                continue;
            }
            if ( is_array( $authored ) && ! isset( $authored[ (string) $key ] ) ) {
                continue;
            }
            $out[ 'data-' . Lesuto_Module_Config::snake_to_kebab( (string) $key ) ] = true === $val ? 'true' : (string) $val;
        }
        if ( ! empty( $atts['host_chrome'] ) ) {
            $out['data-chm-host-chrome'] = '1';
        }
        $out['data-chm-origin'] = 'host';
        return $out;
    }

    /**
     * Mirrors hasExplicitStudioOwnership (shared/contracts/instance-config.ts).
     *
     * @param array<string, mixed> $cfg
     */
    private static function has_explicit_studio_ownership( array $cfg ): bool {
        if ( ( $cfg['chm-studio'] ?? '' ) === '1' || in_array( (string) ( $cfg['studioPlaced'] ?? '' ), [ 'true', '1' ], true ) ) {
            return true;
        }
        if ( ( $cfg['chm-origin'] ?? '' ) === 'studio' ) {
            return true;
        }
        return in_array( (string) ( $cfg['auto-placed'] ?? '' ), [ 'true', '1' ], true )
            || ( $cfg['autoPlaced'] ?? '' ) === 'true';
    }

    /**
     * Studio tile content replaces shortcode tile content; look settings keep the normal order.
     *
     * @param array<string, string> $studio
     * @return array<string, string>
     */
    public static function studio_content_overrides( array $studio ): array {
        $out = [];
        foreach ( self::CONTENT_KEYS as $k ) {
            if ( isset( $studio[ $k ] ) && $studio[ $k ] !== '' ) {
                $out[ $k ] = $studio[ $k ];
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------
    // Render
    // ------------------------------------------------------------------

    /**
     * Authored shortcode attributes as a camelCase layer (what data-* becomes in the SDK).
     *
     * @param array<string, mixed> $atts
     * @param array<string, bool>|null $authored
     * @return array<string, string>
     */
    public static function authored_layer( array $atts, ?array $authored ): array {
        $out = [];
        foreach ( $atts as $key => $val ) {
            if ( ! is_string( $key ) || ( is_array( $authored ) && ! isset( $authored[ $key ] ) ) ) {
                continue;
            }
            $s = is_string( $val ) ? trim( $val ) : self::str( $val );
            if ( $s === '' ) {
                continue;
            }
            $out[ Lesuto_Module_Config::snake_to_camel( $key ) ] = $s;
        }
        return $out;
    }

    /**
     * @param array<string, mixed>     $atts      resolved shortcode atts
     * @param array<string, bool>|null $authored  keys the author typed
     */
    public static function render( string $module, array $atts, ?array $authored ): string {
        if ( ! in_array( $module, self::MODULES, true ) ) {
            return '';
        }
        $rules  = self::matched_rules();
        $cc     = self::command_center_layer( $module, $rules );
        self::$mounts[ $module ][] = self::mount_attributes( $module, $atts, $authored );
        $overrides = self::authored_layer( $atts, $authored );
        $studio = self::studio_layer( $module, $rules, self::$mounts[ $module ] );
        $config = $studio ? array_merge( $cc, $studio ) : $cc;
        if ( $studio ) {
            $content = self::studio_content_overrides( $studio );
            if ( isset( $content['items'] ) ) {
                unset( $overrides['items'], $overrides['itemsB64'] );
            }
            $overrides = array_merge( $overrides, $content );
        }

        if ( $module === 'promo-grid' ) {
            $tiles = self::parse_tile_source( $overrides['items'] ?? null, $overrides['itemsB64'] ?? null, $config['items'] ?? null, $config['itemsB64'] ?? null );
        } else {
            $one   = self::normalize_tile( self::block_fields( $config, $overrides ), 0 );
            $tiles = $one ? [ $one ] : [];
        }
        if ( ! $tiles ) {
            return '';
        }

        $settings = self::resolve_settings( $module, [ $config, $overrides ] );
        $heading  = $module === 'promo-grid' ? trim( $overrides['title'] ?? $config['title'] ?? '' ) : '';
        return self::markup( $module, $settings, $tiles, $heading );
    }

    /**
     * Flatten a single promo-block from config and overrides, as promoTileFromFields does.
     *
     * @param array<string, string> $config
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private static function block_fields( array $config, array $overrides ): array {
        $pick = static function ( array $keys ) use ( $config, $overrides ): string {
            foreach ( [ $overrides, $config ] as $layer ) {
                foreach ( $keys as $k ) {
                    if ( isset( $layer[ $k ] ) && $layer[ $k ] !== '' ) {
                        return $layer[ $k ];
                    }
                }
            }
            return '';
        };
        return [
            'image'    => $pick( [ 'image', 'bgImage' ] ),
            'imageAlt' => $pick( [ 'imageAlt', 'alt' ] ),
            'title'    => $pick( [ 'title', 'headline' ] ),
            'subtitle' => $pick( [ 'subtitle', 'text' ] ),
            'href'     => $pick( [ 'href', 'ctaLink', 'url' ] ),
            'cta'      => $pick( [ 'cta', 'ctaText' ] ),
        ];
    }

    /**
     * @param array<string, mixed>             $s
     * @param array<int, array<string, mixed>> $tiles
     */
    public static function markup( string $module, array $s, array $tiles, string $heading = '' ): string {
        $style = implode( ';', array_map( static function ( $kv ) {
            return $kv[0] . ':' . $kv[1];
        }, self::root_vars( $s ) ) );
        $grid_attrs = '';
        foreach ( self::grid_attrs( $s ) as $kv ) {
            $grid_attrs .= ' ' . $kv[0] . '="' . esc_attr( $kv[1] ) . '"';
        }
        $spans = self::tile_spans( $tiles, (string) $s['layout'] );
        $html  = '<div data-chameleon-module="' . esc_attr( $module ) . '" class="chm-promo-root" style="' . esc_attr( $style ) . '">';
        if ( $heading !== '' ) {
            $html .= '<h2 class="chm-so-moduleHeader chm-promo-heading" data-chm-so="moduleHeader">' . esc_html( $heading ) . '</h2>';
        }
        $html .= '<div class="chm-promo-grid"' . $grid_attrs . '>';
        foreach ( $tiles as $i => $tile ) {
            $html .= self::tile_markup( $tile, $s, $spans[ $i ] );
        }
        return $html . '</div></div>';
    }

    /**
     * @param array<string, mixed> $tile
     * @param array<string, mixed> $s
     */
    private static function tile_markup( array $tile, array $s, int $span ): string {
        $href     = (string) $tile['href'];
        $has_href = $href !== '' && $href !== '#';
        $label    = (string) ( $tile['title'] !== '' ? $tile['title'] : $tile['imageAlt'] );
        $tag      = in_array( $s['titleTag'], self::TITLE_TAGS, true ) ? $s['titleTag'] : 'h3';
        $body     = '<div class="chm-so-bannerShell chm-promo-tile" data-chm-so="bannerShell">';
        if ( $tile['image'] !== '' ) {
            $body .= '<img class="chm-promo-img" src="' . esc_url( $tile['image'] ) . '" alt="' . esc_attr( $has_href ? '' : $label ) . '" loading="lazy" decoding="async">';
            if ( $s['overlay'] !== 'none' ) {
                $body .= '<div class="chm-promo-overlay" aria-hidden="true"></div>';
            }
        }
        $copy = '';
        if ( $tile['title'] !== '' ) {
            $copy .= '<' . $tag . ' class="chm-so-moduleHeader chm-promo-title" data-chm-so="moduleHeader">' . esc_html( $tile['title'] ) . '</' . $tag . '>';
        }
        if ( $tile['subtitle'] !== '' ) {
            $copy .= '<p class="chm-so-moduleMeta chm-promo-subtitle" data-chm-so="moduleMeta">' . esc_html( $tile['subtitle'] ) . '</p>';
        }
        if ( $tile['cta'] !== '' ) {
            $copy .= '<span class="chm-so-submitBtn chm-promo-btn" data-chm-so="submitBtn">' . esc_html( $tile['cta'] ) . '</span>';
        }
        // The text backdrop wraps the copy only; the image overlay above is untouched.
        if ( $s['textBackdrop'] !== '' && $copy !== '' ) {
            $copy = '<div class="chm-promo-copy-box">' . $copy . '</div>';
        }
        $body .= '<div class="chm-promo-copy">' . $copy . '</div></div>';

        $span_attr = $span === 2 ? ' data-span="2"' : '';
        if ( $has_href ) {
            $aria = $label !== '' ? ' aria-label="' . esc_attr( $label ) . '"' : '';
            return '<a class="chm-promo-link" href="' . esc_url( $href ) . '"' . $aria . $span_attr . '>' . $body . '</a>';
        }
        return '<div class="chm-promo-link"' . $span_attr . '>' . $body . '</div>';
    }
}
