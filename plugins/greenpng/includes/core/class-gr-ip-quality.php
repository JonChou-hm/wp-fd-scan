<?php
/**
 * Datacenter classifier (ADR-0011 D1/D4): whether one address sits in
 * a known hosting network, answered from the IP lists' hosting table
 * with no SQL, so the landing upsert stays at its documented query
 * count. The answer is a category word ('hosting') or '' — a
 * display-and-report signal, never a bot verdict: hosting addresses
 * carry corporate proxies, compliant crawlers, and real people, so
 * nothing downstream may act on it automatically.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Whether one address sits in a known datacenter range.
 */
final class Gr_Ip_Quality {

    /** The one category this layer can answer. */
    public const CATEGORY_HOSTING = 'hosting';

    /**
     * The category for one address: 'hosting' inside a known hosting
     * network, '' otherwise — including malformed input and a missing
     * table, which are unknowns, not negatives.
     *
     * @param string $ip Textual address.
     * @return string
     */
    public static function category( string $ip ): string {
        return null === Gr_Ip_Lists::hosting( $ip ) ? '' : self::CATEGORY_HOSTING;
    }

    /**
     * Forgets the open tables so the next lookup reads a fresh build.
     *
     * @return void
     */
    public static function reset_for_tests(): void {
        Gr_Ip_Lists::reset();
    }

    /**
     * Which hosting table is live: 'override' after a refresh,
     * 'bundled' with the plugin copy, 'none' when no table reads.
     *
     * @return string
     */
    public static function source(): string {
        return Gr_Ip_Lists::table_status( Gr_Ip_Sources::TABLE_HOSTING )['kind'];
    }

    /**
     * The live table's build date and range counts.
     *
     * @return array{built: string, v4: int, v6: int}
     */
    public static function describe(): array {
        $status = Gr_Ip_Lists::table_status( Gr_Ip_Sources::TABLE_HOSTING );

        return array(
            'built' => $status['built'],
            'v4'    => $status['v4'],
            'v6'    => $status['v6'],
        );
    }
}
