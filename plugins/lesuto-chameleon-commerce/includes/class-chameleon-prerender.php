<?php
/**
 * Lesuto Chameleon Commerce — Render Engine host hook
 *
 * Bots (search + social unfurlers) are offered pre-rendered HTML from
 * api.lesuto.com/api/v2/prerender. If that body is empty, WordPress HTML
 * is served instead so crawlers never index a blank page.
 *
 * When the Lesuto Render Engine plugin is active and routing crawlers, it
 * answers them instead and this hook stands down, so a site never runs two
 * rendering paths.
 *
 * @package Lesuto_Chameleon_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Prerender {

    private static $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'template_redirect', [ $this, 'maybe_serve' ], 1 );
    }

    public function maybe_serve(): void {
        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return;
        }
        if ( ! Lesuto_Settings::is_connected() || self::render_engine_handles_crawlers() ) {
            return;
        }
        $ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
        if ( ! self::is_bot( $ua ) ) {
            return;
        }

        $path = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
        if ( $path === '' ) {
            $path = '/';
        }
        if ( self::should_skip( $path ) ) {
            return;
        }

        $site_key = (string) get_option( 'lesuto_site_key', '' );
        if ( $site_key === '' ) {
            return;
        }

        $page_url = self::canonical_url( $path );
        $endpoint = Lesuto_API::get_api_base_url() . '/api/v2/prerender?url=' . rawurlencode( $page_url ) . '&siteKey=' . rawurlencode( $site_key );
        $response = wp_remote_get( $endpoint, [
            'timeout' => 14,
            'headers' => [
                'Accept'     => 'text/html',
                'User-Agent' => $ua,
            ],
        ] );
        if ( is_wp_error( $response ) ) {
            return;
        }
        $code = wp_remote_retrieve_response_code( $response );
        $html = (string) wp_remote_retrieve_body( $response );
        if ( $code < 200 || $code >= 300 || strlen( trim( $html ) ) < 400 ) {
            return;
        }

        status_header( 200 );
        header( 'Content-Type: text/html; charset=utf-8' );
        header( 'Cache-Control: public, max-age=300, s-maxage=300' );
        header( 'X-Prerender: wordpress-host' );
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }

    /**
     * True while the Lesuto Render Engine plugin sends crawlers to Render Engine (it hooks this
     * filter once its API key is saved and crawler routing is on).
     */
    public static function render_engine_handles_crawlers(): bool {
        return (bool) apply_filters( 'lesuto_render_engine_handles_crawlers', false );
    }

    public static function is_bot( string $ua ): bool {
        return (bool) preg_match(
            '/googlebot|bingbot|yandexbot|duckduckbot|baiduspider|facebookexternalhit|twitterbot|linkedinbot|whatsapp|telegrambot|slackbot|discordbot|pinterestbot|applebot|gptbot|chatgpt|claudebot|bytespider/i',
            $ua
        );
    }

    public static function should_skip( string $path ): bool {
        $path = strtolower( $path );
        foreach ( [ '/wp-admin', '/wp-json', '/wp-content', '/wp-login', '/xmlrpc.php' ] as $skip ) {
            if ( strpos( $path, $skip ) !== false ) {
                return true;
            }
        }
        if ( preg_match( '#/(feed|rss|atom)(/|$)#', $path ) ) {
            return true;
        }
        if ( preg_match( '#/(robots\.txt|favicon\.ico|apple-touch-icon|sitemap[^/]*\.xml)(\?|$)#', $path ) ) {
            return true;
        }
        if ( preg_match( '#\.(js|css|xml|png|jpe?g|gif|pdf|ico|svg|webp|woff2?|ttf|eot|map|txt|json)(\?|$)#', $path ) ) {
            return true;
        }
        return false;
    }

    public static function canonical_url( string $path ): string {
        $home = defined( 'WP_HOME' ) && WP_HOME ? (string) WP_HOME : home_url();
        $home = untrailingslashit( $home );
        if ( $path === '' ) {
            $path = '/';
        }
        if ( $path[0] !== '/' ) {
            $path = '/' . $path;
        }
        return $home . $path;
    }
}
