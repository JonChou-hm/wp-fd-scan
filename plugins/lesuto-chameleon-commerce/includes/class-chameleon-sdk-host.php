<?php
/**
 * What the SDK script tag tells the SDK about this WordPress host.
 *
 * - data-base-path: where Lesuto's routes (/product/, /collections/, /brands/, search) live
 *   under the origin. That is the WordPress home path (an install in /shop/), plus the language
 *   folder on TranslatePress, which filters home_url() for the current language so that core
 *   WP::parse_request strips /th/ before matching rewrite rules: /th/product/oak/ resolves.
 *   Polylang adds the language folder only to core rewrite groups (PLL_Links_Directory leaves
 *   rules added with add_rewrite_rule() unprefixed), so /th/product/oak/ would 404 there; WPML's
 *   handling of custom rules is not confirmed. On those two the base stays the WordPress home
 *   path until Lesuto registers language-prefixed routes for them.
 * - data-language-source="html": a multilingual plugin serves one translated page per
 *   language, so the page's <html lang> is the language the shopper is reading and wins over
 *   a language picked earlier in the SDK.
 *
 * Generic host plumbing only. No merchant-specific behavior belongs here.
 *
 * @package Lesuto_Chameleon_Commerce
 */

defined( 'ABSPATH' ) || exit;

final class Lesuto_SDK_Host {

    /**
     * Home URL for the language of the page being served, from whichever multilingual plugin is
     * active. Keys per-language caches; not every plugin serves Lesuto routes under it.
     */
    public static function language_home_url(): string {
        // TranslatePress filters home_url() for the current language.
        $home = (string) home_url( '/' );
        // Polylang only filters home_url() for whitelisted callers; ask it directly.
        if ( function_exists( 'pll_home_url' ) ) {
            $pll = pll_home_url();
            if ( is_string( $pll ) && $pll !== '' ) {
                $home = $pll;
            }
        }
        // WPML returns the current language home through this filter.
        return (string) apply_filters( 'wpml_home_url', $home );
    }

    /**
     * Cache key for the language of the page being served ('' for the site root).
     */
    public static function language_cache_key(): string {
        $path = wp_parse_url( self::language_home_url(), PHP_URL_PATH );
        return self::normalize_base_path( is_string( $path ) ? $path : '' );
    }

    /**
     * True when Lesuto's own rewrite rules answer under the current language folder.
     */
    public static function routes_follow_language_home(): bool {
        return class_exists( 'TRP_Translate_Press' )
            && ! defined( 'ICL_SITEPRESS_VERSION' )
            && ! defined( 'POLYLANG_VERSION' )
            && ! function_exists( 'pll_current_language' );
    }

    /**
     * Site base path without a trailing slash ('' for the origin root).
     */
    public static function base_path(): string {
        $home = self::routes_follow_language_home() ? (string) home_url( '/' ) : (string) get_option( 'home' );
        $home = (string) apply_filters( 'lesuto_sdk_home_url', $home );
        $path = wp_parse_url( $home, PHP_URL_PATH );
        return self::normalize_base_path( is_string( $path ) ? $path : '' );
    }

    /**
     * '/th/' becomes '/th'. Root, empty, or anything that is not a plain path becomes ''.
     */
    public static function normalize_base_path( string $path ): string {
        $path = trim( $path );
        if ( $path === '' || $path[0] !== '/' || str_starts_with( $path, '//' ) || strlen( $path ) > 512 ) {
            return '';
        }
        if ( preg_match( '/[\s<>"\'`\\\\?#]/', $path ) ) {
            return '';
        }
        $segments = array_values( array_filter( explode( '/', $path ), 'strlen' ) );
        foreach ( $segments as $segment ) {
            if ( $segment === '.' || $segment === '..' ) {
                return '';
            }
        }
        return $segments ? '/' . implode( '/', $segments ) : '';
    }

    /**
     * True when a multilingual plugin serves one translated page per language.
     */
    public static function has_multilingual_plugin(): bool {
        return class_exists( 'TRP_Translate_Press' )
            || defined( 'ICL_SITEPRESS_VERSION' )
            || defined( 'POLYLANG_VERSION' )
            || function_exists( 'pll_current_language' );
    }

    /**
     * 'html' when the page's <html lang> is the shopper's language, else ''.
     */
    public static function language_source(): string {
        $source = (string) apply_filters( 'lesuto_sdk_language_source', self::has_multilingual_plugin() ? 'html' : '' );
        return $source === 'html' ? 'html' : '';
    }

    /**
     * Extra attributes for the SDK script tag (leading space, escaped).
     */
    public static function script_attributes(): string {
        $out  = '';
        $base = self::base_path();
        if ( $base !== '' ) {
            $out .= ' data-base-path="' . esc_attr( $base . '/' ) . '"';
        }
        if ( self::language_source() === 'html' ) {
            $out .= ' data-language-source="html"';
        }
        return $out;
    }
}
