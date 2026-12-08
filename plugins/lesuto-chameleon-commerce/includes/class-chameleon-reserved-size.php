<?php
/**
 * First-paint reserved sizes for async modules (CLS guard).
 *
 * Port of shared/contracts/reserved-size.ts. Numbers come from config/reserved-sizes.json
 * (synced from shared/reserved-sizes.json). shared/reserved-sizes.golden.json is asserted by
 * both runtimes, so any drift between this file and the TS formula fails CI.
 *
 * @package Lesuto_Chameleon
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Reserved_Size {

    /** @var array<string,mixed>|null */
    private static $data = null;

    /** @return array<string,mixed> */
    public static function data(): array {
        if ( self::$data === null ) {
            $path = dirname( __DIR__ ) . '/config/reserved-sizes.json';
            $raw  = is_readable( $path ) ? file_get_contents( $path ) : false;
            $json = $raw !== false ? json_decode( $raw, true ) : null;
            self::$data = is_array( $json ) ? $json : [];
        }
        return self::$data;
    }

    /** Test seam: drop the cached JSON. */
    public static function reset(): void {
        self::$data = null;
    }

    public static function band_for_width( int $width ): string {
        $bp = self::data()['breakpoints'];
        if ( $width <= (int) $bp['mobileMax'] ) {
            return 'mobile';
        }
        if ( $width <= (int) $bp['tabletMax'] ) {
            return 'tablet';
        }
        return 'desktop';
    }

    public static function nominal_width( string $band ): int {
        return (int) self::data()['nominalWidths'][ $band ];
    }

    /** Read a setting by camelCase key, falling back to the snake_case shortcode attribute. */
    private static function setting( array $settings, string $camel ) {
        if ( array_key_exists( $camel, $settings ) ) {
            return $settings[ $camel ];
        }
        $snake = strtolower( (string) preg_replace( '/([a-z0-9])([A-Z])/', '$1_$2', $camel ) );
        return array_key_exists( $snake, $settings ) ? $settings[ $snake ] : null;
    }

    private static function to_int( $raw ): ?int {
        if ( is_int( $raw ) ) {
            return $raw;
        }
        if ( is_float( $raw ) ) {
            return is_finite( $raw ) ? (int) $raw : null;
        }
        if ( ! is_string( $raw ) ) {
            return null;
        }
        $t = trim( $raw );
        if ( ! preg_match( '/^-?\d+(\.\d+)?$/', $t ) ) {
            return null;
        }
        return (int) (float) $t;
    }

    private static function clamp( int $n, int $min, int $max ): int {
        return max( $min, min( $max, $n ) );
    }

    private static function is_off( $raw ): bool {
        if ( $raw === false ) {
            return true;
        }
        if ( ! is_string( $raw ) ) {
            return false;
        }
        return in_array( strtolower( trim( $raw ) ), [ 'false', '0', 'no', 'off' ], true );
    }

    public static function columns( array $settings, int $width ): int {
        $d        = self::data();
        $authored = self::clamp( self::to_int( self::setting( $settings, 'columns' ) ) ?? (int) $d['grid']['defaultColumns'], 1, 12 );
        $cap      = $authored;
        $best     = null;
        foreach ( $d['columnCaps'] as $step ) {
            $max = (int) $step['maxWidth'];
            if ( $width <= $max && ( $best === null || $max < $best ) ) {
                $best = $max;
                $cap  = min( $authored, (int) $step['cap'] );
            }
        }
        // Columns on tablet / phone (1-6) are exact in their band (responsive-grid.ts).
        $band  = self::band_for_width( $width );
        $exact = null;
        if ( $band === 'mobile' ) {
            $exact = self::to_int( self::setting( $settings, 'columnsMobile' ) );
        } elseif ( $band === 'tablet' ) {
            $exact = self::to_int( self::setting( $settings, 'columnsTablet' ) );
        }
        if ( $exact !== null && $exact >= 1 && $exact <= 6 ) {
            return $exact;
        }
        return $cap;
    }

    public static function limit( array $settings, int $width, int $default_limit ): int {
        $l    = self::data()['limit'];
        $min  = (int) $l['min'];
        $max  = (int) $l['max'];
        $raw  = self::setting( $settings, 'limit' );
        if ( $raw === null ) {
            $raw = self::setting( $settings, 'pageSize' );
        }
        $d    = self::clamp( self::to_int( $raw ) ?? $default_limit, $min, $max );
        $band = self::band_for_width( $width );
        if ( $band === 'desktop' ) {
            return $d;
        }
        if ( $band === 'tablet' ) {
            $t = self::to_int( self::setting( $settings, 'limitTablet' ) );
            if ( $t !== null && $t > 0 ) {
                return self::clamp( $t, $min, $max );
            }
            return self::clamp( min( $d, (int) $l['tabletCap'], max( $min, intdiv( 2 * $d + 2, 3 ) ) ), $min, $max );
        }
        $m = self::to_int( self::setting( $settings, 'limitMobile' ) );
        if ( $m !== null && $m > 0 ) {
            return self::clamp( $m, $min, $max );
        }
        return self::clamp( min( $d, (int) $l['mobileCap'], max( $min, intdiv( $d + 1, 2 ) ) ), $min, $max );
    }

    private static function footer_cart_row( array $settings, int $row ): int {
        $wants_cart = ! self::is_off( self::setting( $settings, 'addToCart' ) );
        return ( $wants_cart && self::setting( $settings, 'cartPlacement' ) === 'footer' ) ? $row : 0;
    }

    /** Grid photo height per px of card width: cardPhotoRatio when set, else imageAspect (reserved-size.ts). */
    public static function grid_image_aspect( array $settings ): float {
        $g     = self::data()['grid'];
        $ratio = (string) ( self::setting( $settings, 'cardPhotoRatio' ) ?? '' );
        $map   = isset( $g['photoAspects'] ) && is_array( $g['photoAspects'] ) ? $g['photoAspects'] : [];
        return array_key_exists( $ratio, $map ) ? (float) $map[ $ratio ] : (float) $g['imageAspect'];
    }

    /** @return array{minHeight:int} */
    private static function grid_size( array $settings, int $width, int $default_limit ): array {
        $g     = self::data()['grid'];
        $cols  = self::columns( $settings, $width );
        $limit = self::limit( $settings, $width, $default_limit );
        $gap   = (int) $g['gap'];
        $rows  = min( (int) $g['maxRows'], intdiv( $limit + $cols - 1, $cols ) );
        $card_w = max( 0, intdiv( $width - $gap * ( $cols - 1 ), $cols ) );
        $image_h = (int) floor( $card_w * self::grid_image_aspect( $settings ) + 0.5 );
        $card_h = $image_h + (int) $g['cardBody'] + self::footer_cart_row( $settings, (int) $g['footerCartRow'] );
        return [ 'minHeight' => $rows * $card_h + max( 0, $rows - 1 ) * $gap ];
    }

    /** @return array{minHeight:int} */
    private static function slider_size( array $settings ): array {
        $s      = self::data()['slider'];
        // The slider only renders its header row when Show header is on AND a title or header link is authored.
        $has_title = trim( (string) ( self::setting( $settings, 'title' ) ?? '' ) ) !== ''
            || trim( (string) ( self::setting( $settings, 'headerLink' ) ?? '' ) ) !== '';
        $header    = ( self::is_off( self::setting( $settings, 'showHeader' ) ) || ! $has_title ) ? 0 : (int) $s['headerRow'];
        $image  = self::clamp( self::to_int( self::setting( $settings, 'imageHeight' ) ) ?? (int) $s['defaultImageHeight'], 0, 2000 );
        return [ 'minHeight' => $header + $image + (int) $s['cardBody'] + self::footer_cart_row( $settings, (int) $s['footerCartRow'] ) ];
    }

    /** @return array{minHeight:int,minWidth?:int} */
    private static function header_box( string $key ): array {
        $h = self::data()['header'][ $key ];
        $box = [ 'minHeight' => (int) $h['minHeight'] ];
        if ( (int) $h['minWidth'] > 0 ) {
            $box['minWidth'] = (int) $h['minWidth'];
        }
        return $box;
    }

    /**
     * Reserved box for a module at a host width, or null when the module has no measured formula.
     *
     * @return array{minHeight:int,minWidth?:int}|null
     */
    public static function host_size( string $module, array $settings, int $width ): ?array {
        $d = self::data();
        if ( $module === 'product-grid' ) {
            return self::grid_size( $settings, $width, (int) $d['grid']['defaultLimit'] );
        }
        if ( $module === 'product-slider' ) {
            // Same resolution as the SDK loader: explicit variant, else layout=grid, else carousel.
            $variant = (string) ( self::setting( $settings, 'variant' ) ?? '' );
            if ( $variant === '' ) {
                $variant = strtolower( (string) ( self::setting( $settings, 'layout' ) ?? '' ) ) === 'grid' ? 'grid' : 'carousel';
            }
            if ( $variant === 'grid' ) {
                return self::grid_size( $settings, $width, (int) $d['slider']['defaultLimit'] );
            }
            // Filmstrip and magazine are not governed by Image height; no measured formula for them.
            return $variant === 'carousel' ? self::slider_size( $settings ) : null;
        }
        if ( $module === 'search' ) {
            $layout = self::setting( $settings, 'layout' );
            if ( $layout === null ) {
                $layout = self::setting( $settings, 'variant' );
            }
            $layout = strtolower( (string) ( $layout ?? '' ) );
            $header = self::setting( $settings, 'header' );
            $is_header = $header === true || in_array( strtolower( (string) ( $header ?? '' ) ), [ 'true', '1', 'yes', 'inline' ], true );
            if ( $layout === 'compact' || $layout === 'header' || $is_header ) {
                return self::header_box( 'search-compact' );
            }
            return null;
        }
        if ( in_array( $module, [ 'currency-selector', 'account-menu', 'cart-trigger' ], true ) ) {
            return self::header_box( $module );
        }
        return null;
    }

    /**
     * Inline style for the server-rendered host: desktop min-height plus per-band custom
     * properties that chameleon-wp.css switches to inside the media queries.
     */
    public static function placeholder_style( string $module, array $settings ): string {
        $by_band = [];
        foreach ( [ 'desktop', 'tablet', 'mobile' ] as $band ) {
            $size = self::host_size( $module, $settings, self::nominal_width( $band ) );
            if ( $size === null ) {
                return '';
            }
            $by_band[ $band ] = $size;
        }
        $css = 'min-height:' . $by_band['desktop']['minHeight'] . 'px;';
        if ( isset( $by_band['desktop']['minWidth'] ) ) {
            $css .= 'min-width:' . $by_band['desktop']['minWidth'] . 'px;';
        }
        if ( $by_band['tablet']['minHeight'] !== $by_band['desktop']['minHeight'] ) {
            $css .= '--chm-reserve-h-tablet:' . $by_band['tablet']['minHeight'] . 'px;';
        }
        if ( $by_band['mobile']['minHeight'] !== $by_band['desktop']['minHeight'] ) {
            $css .= '--chm-reserve-h-mobile:' . $by_band['mobile']['minHeight'] . 'px;';
        }
        return $css;
    }
}
