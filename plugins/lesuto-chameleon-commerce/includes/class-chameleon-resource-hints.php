<?php
/**
 * Lesuto Chameleon Commerce - SDK resource hints
 *
 * chameleon.js is a deferred footer script, so the browser only discovers it after parsing
 * the whole page. <head> now tells the browser about it early:
 *   - preload of the exact script URL WordPress prints (same ?ver=, same filters), so it is
 *     fetched once, in parallel with the page, and still runs deferred;
 *   - preconnect to the SDK origin (a classic script, one IIFE bundle: no crossorigin) and to the
 *     API origin the store is configured with (the SDK calls it with CORS and no credentials,
 *     hence crossorigin="anonymous"; a connection opened without it would not be reused).
 * Hosts come from the plugin settings (lesuto_sdk_url, lesuto_api_url), never hard-coded.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Resource_Hints {

    const SDK_HANDLE = 'lesuto-sdk';

    /**
     * SDK script URL from the settings (pinned version or the auto-updating build). Built by the
     * generated sdkScriptUrl() port (shared/contracts), so a pinned version is the published
     * `v2/<version>/chameleon.js`, the same URL every other surface uses.
     */
    public static function sdk_script_url(): string {
        $pinned = (string) get_option( 'lesuto_sdk_update_mode', 'auto' ) === 'pinned';
        return Lesuto_Sdk_Script_Url::build(
            get_option( 'lesuto_sdk_url', Lesuto_Sdk_Script_Url::DEFAULT_BASE_URL ),
            $pinned ? get_option( 'lesuto_pinned_sdk_version', '' ) : ''
        );
    }

    /** Called once the SDK script is enqueued for this request. */
    public static function register(): void {
        add_filter( 'wp_resource_hints', [ __CLASS__, 'resource_hints' ], 10, 2 );
        if ( function_exists( 'wp_preload_resources' ) ) {
            add_filter( 'wp_preload_resources', [ __CLASS__, 'preload_resources' ] );
        } else {
            // WordPress 6.0 has no preload API.
            add_action( 'wp_head', [ __CLASS__, 'print_preload' ], 2 );
        }
    }

    /** The script URL exactly as WordPress prints it for the enqueued handle. */
    public static function enqueued_sdk_src(): string {
        $scripts = function_exists( 'wp_scripts' ) ? wp_scripts() : null;
        $dep     = $scripts && isset( $scripts->registered[ self::SDK_HANDLE ] ) ? $scripts->registered[ self::SDK_HANDLE ] : null;
        if ( ! $dep || ! is_string( $dep->src ) || $dep->src === '' ) {
            return '';
        }
        $src = $dep->src;
        if ( $dep->ver ) {
            $src = add_query_arg( 'ver', (string) $dep->ver, $src );
        }
        return (string) apply_filters( 'script_loader_src', $src, self::SDK_HANDLE );
    }

    /**
     * Preconnect hints in wp_resource_hints shape: the SDK host (no crossorigin) and the
     * configured API host (crossorigin anonymous). The site's own origin needs none.
     *
     * @return array<int, array{href: string, crossorigin?: string}>
     */
    public static function preconnects(): array {
        $self  = self::origin( home_url( '/' ) );
        $out   = [];
        $hints = [
            [ self::origin( self::sdk_script_url() ), '' ],
            [ self::origin( class_exists( 'Lesuto_API' ) ? Lesuto_API::get_api_base_url() : '' ), 'anonymous' ],
        ];
        foreach ( $hints as [ $origin, $cors ] ) {
            if ( $origin === '' || $origin === $self ) {
                continue;
            }
            $hint = [ 'href' => $origin ];
            if ( $cors !== '' ) {
                $hint['crossorigin'] = $cors;
            }
            if ( ! in_array( $hint, $out, true ) ) {
                $out[] = $hint;
            }
        }
        return $out;
    }

    private static function origin( string $url ): string {
        $parts = wp_parse_url( $url );
        if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), [ 'http', 'https' ], true ) ) {
            return '';
        }
        return strtolower( $parts['scheme'] ) . '://' . strtolower( $parts['host'] ) . ( ! empty( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
    }

    /**
     * @param array<int, mixed> $urls
     * @return array<int, mixed>
     */
    public static function resource_hints( $urls, $relation ) {
        if ( $relation !== 'preconnect' || ! is_array( $urls ) ) {
            return $urls;
        }
        foreach ( self::preconnects() as $hint ) {
            $urls[] = $hint;
        }
        return $urls;
    }

    /**
     * @param array<int, mixed> $resources
     * @return array<int, mixed>
     */
    public static function preload_resources( $resources ) {
        $src = self::enqueued_sdk_src();
        if ( $src === '' || ! is_array( $resources ) ) {
            return $resources;
        }
        $resources[] = [
            'href' => $src,
            'as'   => 'script',
        ];
        return $resources;
    }

    public static function print_preload(): void {
        $src = self::enqueued_sdk_src();
        if ( $src !== '' ) {
            echo '<link rel="preload" href="' . esc_url( $src ) . '" as="script" />' . "\n";
        }
    }
}
