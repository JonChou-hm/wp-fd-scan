<?php
/**
 * Datacenter & IDC provider registry (ADR-0020): the provider names
 * IP policies can target, and which provider one address belongs to.
 *
 * Ranges come from the IP lists' hosting table (official provider
 * lists plus every network announced by a known hosting ASN) and the
 * owner's custom ranges; this class only keeps the policy-facing shape.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Security;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Core\Gr_Ip_Catalog;
use GreenPNG\Core\Gr_Ip_Lists;

/**
 * Policy-facing view of the hosting networks.
 */
final class Gr_Idc_Registry {

    /** Prefix of a policy condition that targets a whole hosting category. */
    public const CATEGORY_PREFIX = 'category:';

    /** Provider slugs renamed since 1.2, so saved policies keep matching. */
    private const RENAMED = array(
        'cloudflare_egress' => 'cloudflare',
    );

    /**
     * In-memory request memo cache.
     *
     * @var array<string, array{slug: string, name: string, category: string, asn: int, matched_cidr: string}|null>
     */
    private static array $memo = array();

    /**
     * Named providers a policy can target.
     *
     * @return array<string, array{name: string, category: string}>
     */
    public static function catalog(): array {
        $out = array();
        foreach ( Gr_Ip_Catalog::providers() as $slug => $provider ) {
            $out[ $slug ] = array(
                'name'     => $provider['name'],
                'category' => $provider['category'],
            );
        }

        return $out;
    }

    /**
     * A saved policy value in its current spelling.
     *
     * @param string $value Provider slug or category condition.
     * @return string
     */
    public static function canonical( string $value ): string {
        return self::RENAMED[ $value ] ?? $value;
    }

    /**
     * Whether a match satisfies one policy value: a provider slug, or
     * "category:{cloud|hosting|cdn}" for every network of that kind.
     *
     * @param array{slug: string, category: string} $hit Match from match().
     * @param string                                $value Policy value.
     * @return bool
     */
    public static function satisfies( array $hit, string $value ): bool {
        $value = self::canonical( $value );
        if ( 0 === strpos( $value, self::CATEGORY_PREFIX ) ) {
            return substr( $value, strlen( self::CATEGORY_PREFIX ) ) === $hit['category'];
        }

        return $value === $hit['slug'];
    }

    /**
     * The hosting network of one address.
     *
     * @param string $ip Candidate IP address.
     * @return array{slug: string, name: string, category: string, asn: int, matched_cidr: string}|null
     */
    public static function match( string $ip ): ?array {
        $ip = trim( $ip );
        if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
            return null;
        }

        if ( array_key_exists( $ip, self::$memo ) ) {
            return self::$memo[ $ip ];
        }

        $hosting = Gr_Ip_Lists::hosting( $ip );
        $result  = null === $hosting ? null : array(
            'slug'         => $hosting['id'],
            'name'         => $hosting['name'],
            'category'     => $hosting['category'],
            'asn'          => $hosting['asn'],
            'matched_cidr' => '' === $hosting['last'] ? $hosting['first'] : $hosting['first'] . ' - ' . $hosting['last'],
        );

        if ( count( self::$memo ) > 512 ) {
            self::$memo = array();
        }
        self::$memo[ $ip ] = $result;

        return $result;
    }

    /**
     * Resets the in-memory memo cache.
     *
     * @return void
     */
    public static function reset_memo(): void {
        self::$memo = array();
        Gr_Ip_Lists::reset();
    }
}
