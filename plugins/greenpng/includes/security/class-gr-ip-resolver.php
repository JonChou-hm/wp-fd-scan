<?php
/**
 * Client IP resolution (docs/10 §1, fixing reference flaw S1): proxy
 * headers are client-forgeable, so by default only REMOTE_ADDR is
 * trusted. Two exceptions, each tied to who the direct peer is:
 * a peer inside Cloudflare's published ranges vouches for
 * CF-Connecting-IP (Cloudflare refuses to let its customers rewrite
 * cf- headers), and a peer the owner listed as a trusted proxy
 * vouches for the one header the owner chose for it.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Security;

use GreenPNG\Core\Gr_Ip_Sources;
use GreenPNG\Core\Gr_Range_Table;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Single source of client-IP truth for security logging, rate limits, and
 * bans; every consumer goes through greenpng_get_client_ip().
 */
final class Gr_Ip_Resolver {

    /** Header read from trusted proxies unless the owner picks another. */
    public const DEFAULT_HEADER = 'x-forwarded-for';

    /** Hosting-table source id of Cloudflare's published ranges. */
    public const CLOUDFLARE_SOURCE = 'cloudflare';

    /**
     * Headers a trusted proxy may carry the visitor address in, by
     * setting value. Only X-Forwarded-For is a chain; every other
     * header holds one address.
     *
     * @var array<string, string>
     */
    public const HEADERS = array(
        'x-forwarded-for'           => 'HTTP_X_FORWARDED_FOR',
        'cf-connecting-ip'          => 'HTTP_CF_CONNECTING_IP',
        'true-client-ip'            => 'HTTP_TRUE_CLIENT_IP',
        'x-real-ip'                 => 'HTTP_X_REAL_IP',
        'fastly-client-ip'          => 'HTTP_FASTLY_CLIENT_IP',
        'x-sucuri-clientip'         => 'HTTP_X_SUCURI_CLIENTIP',
        'incap-client-ip'           => 'HTTP_INCAP_CLIENT_IP',
        'cloudfront-viewer-address' => 'HTTP_CLOUDFRONT_VIEWER_ADDRESS',
        'ali-cdn-real-ip'           => 'HTTP_ALI_CDN_REAL_IP',
        'eo-connecting-ip'          => 'HTTP_EO_CONNECTING_IP',
    );

    /**
     * Request headers that reveal an edge service in front of the
     * site, by provider id. Presence only; none of them is trusted
     * on its own.
     *
     * @var array<string, array<int, string>>
     */
    public const SIGNATURES = array(
        'cloudflare' => array( 'HTTP_CF_RAY', 'HTTP_CF_CONNECTING_IP' ),
        'akamai'     => array( 'HTTP_AKAMAI_ORIGIN_HOP', 'HTTP_TRUE_CLIENT_IP' ),
        'fastly'     => array( 'HTTP_FASTLY_CLIENT_IP', 'HTTP_FASTLY_FF' ),
        'sucuri'     => array( 'HTTP_X_SUCURI_CLIENTIP', 'HTTP_X_SUCURI_ID' ),
        'imperva'    => array( 'HTTP_INCAP_CLIENT_IP' ),
        'cloudfront' => array( 'HTTP_X_AMZ_CF_ID', 'HTTP_CLOUDFRONT_VIEWER_ADDRESS' ),
        'alibaba'    => array( 'HTTP_ALI_CDN_REAL_IP' ),
        'edgeone'    => array( 'HTTP_EO_CONNECTING_IP', 'HTTP_EO_LOG_UUID' ),
    );

    /**
     * The header each provider's visitor address arrives in.
     *
     * @var array<string, string>
     */
    public const PROVIDER_HEADER = array(
        'cloudflare' => 'cf-connecting-ip',
        'akamai'     => 'true-client-ip',
        'fastly'     => 'fastly-client-ip',
        'sucuri'     => 'x-sucuri-clientip',
        'imperva'    => 'incap-client-ip',
        'cloudfront' => 'cloudfront-viewer-address',
        'alibaba'    => 'ali-cdn-real-ip',
        'edgeone'    => 'eo-connecting-ip',
    );

    /**
     * Resolves the client IP under the trust policy.
     *
     * @return string Validated IP, or '0.0.0.0' when nothing valid exists.
     */
    public static function resolve(): string {
        return self::trace()['ip'];
    }

    /**
     * What the resolver saw on this request and why it chose the
     * address it did: the peer, the edge services whose headers are
     * present, the path taken ('none', 'direct', 'cloudflare',
     * 'proxy', 'proxy_missing'), and whether the web server already
     * put the visitor address into REMOTE_ADDR (Apache mod_remoteip,
     * nginx real_ip), which shows as an edge header carrying the
     * peer itself.
     *
     * @return array{ip: string, peer: string, via: string, header: string, cloudflare_peer: bool, trusted_peer: bool, providers: array<int, string>, server_resolved: bool}
     */
    public static function inspect(): array {
        $trace              = self::trace();
        $trace['providers'] = self::providers();

        $trace['server_resolved'] = false;
        if ( 'direct' === $trace['via'] ) {
            foreach ( $trace['providers'] as $provider ) {
                $header = self::PROVIDER_HEADER[ $provider ] ?? '';
                if ( '' !== $header && self::single( self::HEADERS[ $header ] ) === $trace['peer'] ) {
                    $trace['server_resolved'] = true;
                    break;
                }
            }
        }

        return $trace;
    }

    /**
     * The resolution itself, with its reasoning kept for inspect().
     *
     * @return array{ip: string, peer: string, via: string, header: string, cloudflare_peer: bool, trusted_peer: bool}
     */
    private static function trace(): array {
        $remote = filter_var(
            isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
            FILTER_VALIDATE_IP
        );

        $out = array(
            'ip'              => '0.0.0.0',
            'peer'            => '',
            'via'             => 'none',
            'header'          => '',
            'cloudflare_peer' => false,
            'trusted_peer'    => false,
        );

        if ( false === $remote ) {
            return $out;
        }

        $out['peer'] = $remote;
        $out['ip']   = $remote;
        $out['via']  = 'direct';

        $settings = greenpng()->settings();

        $out['cloudflare_peer'] = self::from_cloudflare( $remote );
        if ( $out['cloudflare_peer'] && 1 === (int) $settings->get( 'cloudflare_client_ip', 1 ) ) {
            $client = self::single( 'HTTP_CF_CONNECTING_IP' );
            if ( '' === $client ) {
                // Cloudflare lets a zone drop CF-Connecting-IP but always
                // appends the visitor to X-Forwarded-For itself.
                $client = self::rightmost_forwarded();
            }
            if ( '' !== $client ) {
                $out['ip']     = $client;
                $out['via']    = 'cloudflare';
                $out['header'] = 'cf-connecting-ip';

                return $out;
            }
        }

        if ( 1 !== (int) $settings->get( 'trust_proxy_headers' ) ) {
            return $out;
        }

        $trusted = $settings->get( 'trusted_proxies' );
        if ( ! is_array( $trusted ) || ! Gr_Ip_Matcher::match( $remote, $trusted ) ) {
            return $out;
        }

        $out['trusted_peer'] = true;
        $out['header']       = self::header_setting();

        $client = self::DEFAULT_HEADER === $out['header']
            ? self::walk_forwarded_for( $remote, $trusted )
            : self::single( self::HEADERS[ $out['header'] ] );

        if ( '' === $client || $client === $remote ) {
            $out['via'] = 'proxy_missing';

            return $out;
        }

        $out['ip']  = $client;
        $out['via'] = 'proxy';

        return $out;
    }

    /**
     * The owner's header choice, folded back to the default when the
     * stored word is not one this class reads.
     *
     * @return string
     */
    public static function header_setting(): string {
        $header = (string) greenpng()->settings()->get( 'proxy_ip_header', self::DEFAULT_HEADER );

        return isset( self::HEADERS[ $header ] ) ? $header : self::DEFAULT_HEADER;
    }

    /**
     * Whether the peer sits in Cloudflare's published ranges. Only
     * requests that carry a Cloudflare header pay for the lookup.
     *
     * @param string $remote Direct peer address.
     * @return bool
     */
    private static function from_cloudflare( string $remote ): bool {
        if ( ! isset( $_SERVER['HTTP_CF_RAY'] ) && ! isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
            return false;
        }

        $label = Gr_Range_Table::get( Gr_Ip_Sources::TABLE_HOSTING )->lookup( $remote );

        return is_array( $label ) && self::CLOUDFLARE_SOURCE === (string) ( $label['source'] ?? '' );
    }

    /**
     * Edge services whose headers are on this request.
     *
     * @return array<int, string>
     */
    private static function providers(): array {
        $found = array();
        foreach ( self::SIGNATURES as $provider => $keys ) {
            foreach ( $keys as $key ) {
                if ( isset( $_SERVER[ $key ] ) && '' !== $_SERVER[ $key ] ) {
                    $found[] = $provider;
                    break;
                }
            }
        }

        return $found;
    }

    /**
     * One address from a single-address header, or '' when absent or
     * invalid; a list keeps its first entry, which is what these
     * services write. CloudFront-Viewer-Address always ends in the
     * viewer's port ("198.51.100.10:46532", "2001:db8::1:443"), with
     * or without brackets around an IPv6 address.
     *
     * @param string $key $_SERVER key.
     * @return string
     */
    private static function single( string $key ): string {
        if ( ! isset( $_SERVER[ $key ] ) ) {
            return '';
        }

        $value = trim( explode( ',', sanitize_text_field( wp_unslash( (string) $_SERVER[ $key ] ) ) )[0] );

        if ( self::HEADERS['cloudfront-viewer-address'] === $key ) {
            $value = (string) preg_replace( '/:\d+$/', '', $value );
            $value = trim( $value, '[]' );
        }

        return false === filter_var( $value, FILTER_VALIDATE_IP ) ? '' : $value;
    }

    /**
     * The last X-Forwarded-For hop, or '' when absent or invalid.
     *
     * @return string
     */
    private static function rightmost_forwarded(): string {
        if ( ! isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
            return '';
        }

        $hops = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
        $last = trim( (string) end( $hops ) );

        return false === filter_var( $last, FILTER_VALIDATE_IP ) ? '' : $last;
    }

    /**
     * Right-scan of X-Forwarded-For: each proxy appends the address it
     * saw, so the rightmost hops are proxy-vouched; the first untrusted
     * hop from the right is the real client. A hop that is not a valid IP
     * ends the scan (the header is lying at that point) and an
     * all-trusted chain falls back to the socket value — both return
     * REMOTE_ADDR, the one address that cannot be forged.
     *
     * @param string             $remote  Direct peer address.
     * @param array<int, string> $trusted Trusted CIDR list.
     * @return string
     */
    private static function walk_forwarded_for( string $remote, array $trusted ): string {
        if ( ! isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
            return $remote;
        }

        $header = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
        if ( '' === trim( $header ) ) {
            return $remote;
        }

        $hops = array_map( 'trim', explode( ',', $header ) );

        for ( $i = count( $hops ) - 1; $i >= 0; $i-- ) {
            $hop = (string) $hops[ $i ];

            if ( ! filter_var( $hop, FILTER_VALIDATE_IP ) ) {
                return $remote;
            }

            if ( ! Gr_Ip_Matcher::match( $hop, $trusted ) ) {
                return $hop;
            }
        }

        return $remote;
    }
}
