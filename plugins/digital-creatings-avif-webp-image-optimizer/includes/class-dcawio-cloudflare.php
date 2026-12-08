<?php
defined( 'ABSPATH' ) || exit;

/**
 * Cloudflare compatibility for Digital Creatings AVIF WebP Image Optimizer.
 *
 * When Cloudflare caches HTML, PHP may never run — so the conversion queue stalls
 * and visitors keep receiving unoptimized markup. This module:
 *  - Converts images synchronously on origin hits (with a per-request cap).
 *  - Sends CDN bypass headers when a page still has unconverted images.
 *  - Normalizes image URLs that differ by scheme/www behind the proxy.
 *  - Serves long-lived cache headers for immutable files in dcaw-cache/.
 */
class Dcawio_Cloudflare {

    private static bool $page_incomplete = false;

    private static int $sync_count = 0;

    public static function init(): void {
        add_filter( 'dcawio_use_queue_mode', [ self::class, 'filter_queue_mode' ] );
        add_filter( 'dcawio_cache_url', [ self::class, 'append_cache_version' ], 10, 4 );
        add_action( 'send_headers', [ self::class, 'send_html_cache_headers' ], 99 );
        add_action( 'dcawio_conversion_deferred', [ self::class, 'mark_page_incomplete' ] );
        add_action( 'dcawio_image_sync_converted', [ self::class, 'increment_sync_count' ] );

        add_action( 'after_setup_theme', [ self::class, 'ensure_cache_htaccess' ], 25 );
    }

    /**
     * Whether Cloudflare (or compatible CDN) compatibility mode is active.
     */
    public static function compatibility_enabled(): bool {
        $mode = (string) Dcawio_Settings::instance()->get( 'cloudflare_mode', 'auto' );

        return match ( $mode ) {
            'on'  => true,
            'off' => false,
            default => self::is_proxy_active(),
        };
    }

    /**
     * Detect requests proxied through Cloudflare.
     */
    public static function is_proxy_active(): bool {
        $forced = apply_filters( 'dcawio_cloudflare_force', null );
        if ( null !== $forced ) {
            return (bool) $forced;
        }

        foreach ( [ 'HTTP_CF_RAY', 'HTTP_CF_CONNECTING_IP', 'HTTP_CF_IPCOUNTRY', 'HTTP_CF_VISITOR' ] as $header ) {
            if ( ! empty( $_SERVER[ $header ] ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Keep queue mode on page loads; use sync-first only when cloudflare_mode is "sync".
     */
    public static function filter_queue_mode( bool $use_queue ): bool {
        if ( ! self::compatibility_enabled() || is_admin() || wp_doing_cron() || wp_doing_ajax() ) {
            return $use_queue;
        }

        $mode = (string) Dcawio_Settings::instance()->get( 'cloudflare_mode', 'auto' );

        if ( 'sync' === $mode || 'on' === $mode ) {
            return false;
        }

        return $use_queue;
    }

    /**
     * After the sync cap, defer remaining images to the queue and bypass HTML cache.
     */
    public static function should_defer_to_queue(): bool {
        if ( ! self::compatibility_enabled() || is_admin() ) {
            return false;
        }

        return self::$sync_count >= self::sync_limit();
    }

    public static function sync_limit(): int {
        return max( 1, min( 30, (int) apply_filters( 'dcawio_cloudflare_sync_limit', 12 ) ) );
    }

    public static function increment_sync_count(): void {
        self::$sync_count++;
    }

    public static function mark_page_incomplete(): void {
        self::$page_incomplete = true;
    }

    public static function page_is_incomplete(): bool {
        return self::$page_incomplete;
    }

    /**
     * Prevent Cloudflare from caching HTML that still references unconverted images.
     */
    public static function send_html_cache_headers(): void {
        if ( is_admin() || is_feed() || is_robots() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return;
        }

        if ( ! self::compatibility_enabled() ) {
            return;
        }

        if ( headers_sent() ) {
            return;
        }

        $version = (int) Dcawio_Settings::instance()->get( 'cache_version', 1 );
        header( 'X-DCAWIO-Version: ' . $version );

        if ( self::$page_incomplete ) {
            header( 'Cache-Control: private, no-cache, no-store, must-revalidate, max-age=0' );
            header( 'CDN-Cache-Control: no-store' );
            header( 'Cloudflare-CDN-Cache-Control: no-store' );
            header( 'X-SIO-Cache: bypass' );

            return;
        }

        header( 'X-SIO-Cache: optimized' );
    }

    /**
     * Append cache_version so CDN cache busts when settings change.
     *
     * @param string               $url       Cache URL.
     * @param string               $src_path  Source filesystem path.
     * @param string               $format    avif|webp.
     * @param bool                 $is_mobile Mobile variant.
     */
    public static function append_cache_version( string $url, string $src_path, string $format, bool $is_mobile ): string {
        $version = (int) Dcawio_Settings::instance()->get( 'cache_version', 1 );
        if ( $version < 1 ) {
            return $url;
        }

        return add_query_arg( 'v', (string) $version, $url );
    }

    /**
     * Map a local image URL to an absolute filesystem path (scheme/www tolerant).
     */
    public static function url_to_local_path( string $url ): string|false {
        $url = strtok( $url, '?' ) ?: $url;
        if ( $url === '' ) {
            return false;
        }

        if ( str_starts_with( $url, '//' ) ) {
            $url = 'https:' . $url;
        }

        $site = wp_parse_url( site_url() );
        $host = is_array( $site ) ? (string) ( $site['host'] ?? '' ) : '';
        if ( $host === '' ) {
            return false;
        }

        $relative = null;

        if ( str_starts_with( $url, 'http' ) ) {
            $parsed = wp_parse_url( $url );
            if ( ! is_array( $parsed ) || empty( $parsed['host'] ) ) {
                return false;
            }

            if ( ! self::hosts_match( (string) $parsed['host'], $host ) ) {
                return false;
            }

            $relative = (string) ( $parsed['path'] ?? '' );
        } elseif ( str_starts_with( $url, '/' ) ) {
            $relative = $url;
        } else {
            return false;
        }

        $relative = '/' . ltrim( $relative, '/' );
        if ( '/' === $relative ) {
            return false;
        }
        $normalized_relative = wp_normalize_path( $relative );

        $upload = wp_upload_dir();
        $upload_baseurl_path = wp_normalize_path( (string) wp_parse_url( (string) ( $upload['baseurl'] ?? '' ), PHP_URL_PATH ) );
        $upload_basedir      = wp_normalize_path( (string) ( $upload['basedir'] ?? '' ) );
        if ( $upload_baseurl_path !== '' && $upload_basedir !== '' && str_starts_with( $normalized_relative, $upload_baseurl_path ) ) {
            $sub = ltrim( substr( $normalized_relative, strlen( $upload_baseurl_path ) ), '/' );
            $candidate = wp_normalize_path( trailingslashit( $upload_basedir ) . $sub );
            if ( is_file( $candidate ) ) {
                return $candidate;
            }
        }

        $content_url_path = wp_normalize_path( (string) wp_parse_url( content_url(), PHP_URL_PATH ) );
        if ( $content_url_path !== '' && str_starts_with( $normalized_relative, $content_url_path ) ) {
            $sub = ltrim( substr( $normalized_relative, strlen( $content_url_path ) ), '/' );
            $candidate = wp_normalize_path( trailingslashit( WP_CONTENT_DIR ) . $sub );
            if ( is_file( $candidate ) ) {
                return $candidate;
            }
        }

        $site_path = wp_normalize_path( (string) wp_parse_url( site_url(), PHP_URL_PATH ) );
        if ( $site_path !== '' && str_starts_with( $normalized_relative, $site_path ) ) {
            $sub = ltrim( substr( $normalized_relative, strlen( $site_path ) ), '/' );
            $candidate = wp_normalize_path( trailingslashit( ABSPATH ) . $sub );
            if ( is_file( $candidate ) ) {
                return $candidate;
            }
        }

        return false;
    }

    /**
     * Write MIME types and long cache headers for sio-cache static files.
     */
    public static function ensure_cache_htaccess(): void {
        if ( ! defined( 'DCAWIO_CACHE_DIR' ) ) {
            return;
        }

        if ( ! file_exists( DCAWIO_CACHE_DIR ) ) {
            return;
        }

        $rules = <<<'HTACCESS'
Options -Indexes

<IfModule mod_mime.c>
    AddType image/avif avif
    AddType image/webp webp
</IfModule>

<IfModule mod_headers.c>
    <FilesMatch "\.(avif|webp)$">
        Header set Cache-Control "public, max-age=31536000, immutable"
        Header set X-SIO-Cache "static"
    </FilesMatch>
</IfModule>
HTACCESS;

        $path = DCAWIO_CACHE_DIR . '.htaccess';
        if ( is_readable( $path ) && hash_equals( hash( 'sha256', $rules ), hash( 'sha256', (string) file_get_contents( $path ) ) ) ) {
            return;
        }

        file_put_contents( $path, $rules );
    }

    private static function hosts_match( string $a, string $b ): bool {
        return self::normalize_host( $a ) === self::normalize_host( $b );
    }

    private static function normalize_host( string $host ): string {
        $host = strtolower( $host );
        if ( str_starts_with( $host, 'www.' ) ) {
            $host = substr( $host, 4 );
        }

        return $host;
    }
}
