<?php
namespace LimyAnalytics;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SourceDetector {

    const CDN_HEADERS = [
        'HTTP_CF_RAY'            => 'Cloudflare',
        'HTTP_FASTLY_CLIENT_IP'  => 'Fastly',
        'HTTP_FASTLY_FF'         => 'Fastly',
        'HTTP_X_SUCURI_CLIENTIP' => 'Sucuri',
        'HTTP_X_AMZ_CF_ID'       => 'CloudFront',
        'HTTP_AKAMAI_ORIGIN_HOP' => 'Akamai',
        'HTTP_CDN_REQUESTID'     => 'Bunny',
        'HTTP_X_AZURE_REF'       => 'Azure Front Door',
        'HTTP_X_VERCEL_ID'       => 'Vercel',
        'HTTP_X_NF_REQUEST_ID'   => 'Netlify',
        'HTTP_X_QC_POP'          => 'QUIC.cloud',
    ];

    const DROPIN_SIGNATURES = [
        'WP Rocket'      => 'WP Rocket',
        'W3 Total Cache' => 'W3 Total Cache',
        'WP_CACHE_HOME'  => 'WP Super Cache',
        'wp-super-cache' => 'WP Super Cache',
        'LiteSpeed'      => 'LiteSpeed Cache',
        'Cache Enabler'  => 'Cache Enabler',
        'ezcache'        => 'ezCache',
        'Breeze'         => 'Breeze',
        'Hummingbird'    => 'Hummingbird',
        'batcache'       => 'Batcache',
        'WP Fastest'     => 'WP Fastest Cache',
        'SG Optimizer'   => 'SiteGround Optimizer',
    ];

    public static function cdn() {
        foreach ( self::CDN_HEADERS as $header => $vendor ) {
            if ( ! empty( $_SERVER[ $header ] ) ) {
                return $vendor;
            }
        }
        return null;
    }

    public static function page_cache() {
        $dropin = WP_CONTENT_DIR . '/advanced-cache.php';
        if ( ! ( defined( 'WP_CACHE' ) && WP_CACHE ) || ! is_readable( $dropin ) ) {
            return null;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $head = (string) file_get_contents( $dropin, false, null, 0, 4096 );
        foreach ( self::DROPIN_SIGNATURES as $needle => $name ) {
            if ( stripos( $head, $needle ) !== false ) {
                return $name;
            }
        }
        return __( 'Unknown page cache', 'limy-agent-analytics' );
    }

    public static function server() {
        $software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
        return $software !== '' ? $software : null;
    }
}
