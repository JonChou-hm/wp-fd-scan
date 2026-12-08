<?php
/**
 * IP lists at runtime: which hosting network an address belongs to,
 * which crawler a request claims to be and whether the claim checks
 * out, and what the owner wants done about it. Answers come from the
 * hosting and crawler range tables, the owner's custom ranges, the AI
 * user-agent directory, and the owner's settings.
 *
 * Every answer is a label unless the owner chose otherwise: hosting
 * networks carry corporate proxies and real people as well as bots,
 * so nothing here blocks by itself. The only built-in refusal is the
 * one the plugin already had — a request that claims to be a search
 * engine but comes from a hosting network and fails verification.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Security\Gr_Crawler_Verify;
use GreenPNG\Security\Gr_Ip_Matcher;

/**
 * Lookups, settings, and custom ranges of the IP lists.
 */
final class Gr_Ip_Lists {

    /** Settings option; small and autoloaded, since every front-door lookup reads it. */
    public const OPTION_SETTINGS = 'greenpng_ip_lists';

    /** Custom ranges option; not autoloaded, read only while the settings count is non-zero. */
    public const OPTION_CUSTOM = 'greenpng_ip_custom_ranges';

    /** Pre-1.3 provider registry option, folded into the custom ranges once. */
    public const LEGACY_IDC_OPTION = 'greenpng_idc_settings';

    /** Pre-1.3 crawler-list weekly toggle in the main settings. */
    public const LEGACY_WEEKLY_KEY = 'spider_segments_weekly';

    /** Pre-1.3 cron hooks of the retired refresh jobs. */
    private const LEGACY_HOOKS = array( 'greenpng_spiders_weekly', 'greenpng_spiders_refresh', 'greenpng_dch_refresh' );

    /** Pre-1.3 uploads subfolders of the retired datasets. */
    private const LEGACY_UPLOAD_DIRS = array( 'dch', 'spiders' );

    /** Per-source refresh status option. */
    public const OPTION_STATUS = 'greenpng_ip_lists_status';

    /** AI user-agent directory file name, beside the range tables. */
    public const AGENTS_FILE = 'agents.json';

    /** Custom range ceiling, so a request never loops over an unbounded list. */
    public const MAX_CUSTOM = 2000;

    /** Crawler status: no crawler claimed. */
    public const STATUS_UNCLAIMED = 'unclaimed';

    /** Crawler status: the claim was confirmed by an official list, reverse DNS, or a custom range. */
    public const STATUS_VERIFIED = 'verified';

    /** Crawler status: the claim could not be confirmed. */
    public const STATUS_UNVERIFIED = 'unverified';

    /** Crawler status: a search-engine claim from a hosting network that failed verification. */
    public const STATUS_FAKE = 'fake';

    /**
     * Per-request memo of classifications, bounded.
     *
     * @var array<string, array<string, mixed>>
     */
    private static array $memo = array();

    /**
     * Settings memo.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $settings = null;

    /**
     * Custom ranges memo.
     *
     * @var array<int, array<string, string>>|null
     */
    private static ?array $custom = null;

    /**
     * AI agent directory memo: name to category, plus the combined pattern.
     *
     * @var array{agents: array<string, string>, pattern: string, built: string, kind: string}|null
     */
    private static ?array $agents = null;

    /**
     * Forgets every memo and open table.
     *
     * @return void
     */
    public static function reset(): void {
        self::$memo     = array();
        self::$settings = null;
        self::$custom   = null;
        self::$agents   = null;
        Gr_Range_Table::reset();
        Gr_Asn_Db::reset();
    }

    /**
     * Owner settings with defaults filled in.
     *
     * @return array{disabled_sources: array<int, string>, category_actions: array<string, string>, bot_actions: array<string, string>, hosting_categories: array<int, string>, weekly: int, full_asn: int, custom_count: int}
     */
    public static function settings(): array {
        if ( null !== self::$settings ) {
            return self::$settings;
        }

        $saved = get_option( self::OPTION_SETTINGS, false );
        if ( false === $saved ) {
            $saved = self::migrate_legacy();
        }
        $saved = is_array( $saved ) ? $saved : array();

        $category_actions = array();
        foreach ( Gr_Ip_Catalog::crawler_categories() as $key => $category ) {
            $chosen                   = (string) ( $saved['category_actions'][ $key ] ?? '' );
            $category_actions[ $key ] = Gr_Ip_Catalog::is_action( $chosen ) ? $chosen : $category['default'];
        }

        $bot_actions = array();
        foreach ( (array) ( $saved['bot_actions'] ?? array() ) as $bot => $action ) {
            if ( is_string( $bot ) && is_string( $action ) && Gr_Ip_Catalog::is_action( $action ) ) {
                $bot_actions[ $bot ] = $action;
            }
        }

        $hosting_categories = array_keys( Gr_Ip_Catalog::hosting_categories() );
        if ( isset( $saved['hosting_categories'] ) && is_array( $saved['hosting_categories'] ) ) {
            $hosting_categories = array_values( array_intersect( $hosting_categories, $saved['hosting_categories'] ) );
        }

        self::$settings = array(
            'disabled_sources'   => array_values( array_intersect( array_keys( Gr_Ip_Sources::all() ), (array) ( $saved['disabled_sources'] ?? array() ) ) ),
            'category_actions'   => $category_actions,
            'bot_actions'        => $bot_actions,
            'hosting_categories' => $hosting_categories,
            'weekly'             => 1 === (int) ( $saved['weekly'] ?? 0 ) ? 1 : 0,
            'full_asn'           => 1 === (int) ( $saved['full_asn'] ?? 0 ) ? 1 : 0,
            'custom_count'       => max( 0, (int) ( $saved['custom_count'] ?? 0 ) ),
        );

        return self::$settings;
    }

    /**
     * First read on a site upgraded from 1.2: carries the old weekly
     * toggle and the old registry's custom CIDRs over, then stores the
     * new settings so this never runs again.
     *
     * @return array<string, mixed> The stored settings.
     */
    private static function migrate_legacy(): array {
        $main     = get_option( Gr_Settings::OPTION_KEY, array() );
        $settings = array(
            'weekly'       => is_array( $main ) && 1 === (int) ( $main[ self::LEGACY_WEEKLY_KEY ] ?? 0 ) ? 1 : 0,
            'custom_count' => 0,
        );

        $legacy = get_option( self::LEGACY_IDC_OPTION, false );
        if ( is_array( $legacy ) && is_array( $legacy['custom_cidrs'] ?? null ) ) {
            $rows = array();
            foreach ( $legacy['custom_cidrs'] as $cidr ) {
                $clean = self::clean_custom(
                    array(
                        'cidr' => (string) $cidr,
                        'type' => 'hosting',
                        'note' => 'Imported from the 1.2 provider registry',
                    )
                );
                if ( null !== $clean ) {
                    $rows[ $clean['cidr'] ] = $clean;
                }
            }
            $rows = array_slice( array_values( $rows ), 0, self::MAX_CUSTOM );
            if ( array() !== $rows ) {
                update_option( self::OPTION_CUSTOM, $rows, false );
                $settings['custom_count'] = count( $rows );
            }
        }
        if ( false !== $legacy ) {
            delete_option( self::LEGACY_IDC_OPTION );
        }

        foreach ( self::LEGACY_HOOKS as $hook ) {
            wp_clear_scheduled_hook( $hook );
        }
        foreach ( self::LEGACY_UPLOAD_DIRS as $sub ) {
            $dir = Gr_Upload_Dir::path( $sub );
            foreach ( is_dir( $dir ) ? (array) glob( $dir . '/{,.}*', GLOB_BRACE ) : array() as $file ) {
                if ( is_string( $file ) && is_file( $file ) ) {
                    wp_delete_file( $file );
                }
            }
            if ( is_dir( $dir ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removes the plugin's own emptied 1.2 data folder.
                rmdir( $dir );
            }
        }

        update_option( self::OPTION_SETTINGS, $settings, true );

        return $settings;
    }

    /**
     * Stores settings; unknown keys and values are dropped.
     *
     * @param array<string, mixed> $changes Partial settings.
     * @return array<string, mixed> The stored settings.
     */
    public static function save_settings( array $changes ): array {
        $current = self::settings();

        foreach ( array( 'disabled_sources', 'hosting_categories' ) as $key ) {
            if ( isset( $changes[ $key ] ) && is_array( $changes[ $key ] ) ) {
                $current[ $key ] = array_values( array_map( 'strval', $changes[ $key ] ) );
            }
        }
        foreach ( array( 'category_actions', 'bot_actions' ) as $key ) {
            if ( isset( $changes[ $key ] ) && is_array( $changes[ $key ] ) ) {
                $current[ $key ] = $changes[ $key ];
            }
        }
        foreach ( array( 'weekly', 'full_asn' ) as $key ) {
            if ( isset( $changes[ $key ] ) ) {
                $current[ $key ] = 1 === (int) $changes[ $key ] ? 1 : 0;
            }
        }
        if ( isset( $changes['custom_count'] ) ) {
            $current['custom_count'] = (int) $changes['custom_count'];
        }

        update_option( self::OPTION_SETTINGS, $current, true );
        self::reset();

        return self::settings();
    }

    /**
     * The hosting network of one address, or null.
     *
     * @param string $ip Address text.
     * @return array{id: string, name: string, category: string, source: string, first: string, last: string, asn: int}|null
     */
    public static function hosting( string $ip ): ?array {
        $custom = self::custom_match( $ip, 'hosting' );
        if ( null !== $custom ) {
            return $custom;
        }

        $label    = Gr_Range_Table::get( Gr_Ip_Sources::TABLE_HOSTING )->lookup( $ip );
        $settings = self::settings();

        if ( null === $label
            || in_array( (string) ( $label['source'] ?? '' ), $settings['disabled_sources'], true )
            || ! in_array( (string) ( $label['category'] ?? '' ), $settings['hosting_categories'], true ) ) {
            return null;
        }

        return self::shape( $label );
    }

    /**
     * The crawler whose published or custom ranges hold one address, or null.
     *
     * @param string $ip Address text.
     * @return array{id: string, name: string, category: string, source: string, first: string, last: string, asn: int}|null
     */
    public static function crawler_range( string $ip ): ?array {
        $custom = self::custom_match( $ip, 'crawler' );
        if ( null !== $custom ) {
            return $custom;
        }

        $label = Gr_Range_Table::get( Gr_Ip_Sources::TABLE_CRAWLERS )->lookup( $ip );
        if ( null === $label || in_array( (string) ( $label['source'] ?? '' ), self::settings()['disabled_sources'], true ) ) {
            return null;
        }

        return self::shape( $label );
    }

    /**
     * The crawler a user agent claims to be: a known crawler first,
     * then the AI user-agent directory.
     *
     * @param string $ua User agent.
     * @return array{id: string, name: string, operator: string, category: string, ptr: string}|null
     */
    public static function claimed_bot( string $ua ): ?array {
        $id = Gr_Ip_Catalog::bot_for_user_agent( $ua );
        if ( '' !== $id ) {
            $bot = Gr_Ip_Catalog::bots()[ $id ];

            return array(
                'id'       => $id,
                'name'     => $bot['name'],
                'operator' => $bot['operator'],
                'category' => $bot['category'],
                'ptr'      => $bot['ptr'],
            );
        }

        $agents = self::agents();
        if ( '' === $agents['pattern'] || 1 !== preg_match( $agents['pattern'], $ua, $match ) ) {
            return null;
        }

        $matched = strtolower( $match[1] );
        foreach ( $agents['agents'] as $name => $category ) {
            if ( strtolower( $name ) === $matched ) {
                return array(
                    'id'       => self::agent_id( $name ),
                    'name'     => $name,
                    'operator' => '',
                    'category' => $category,
                    'ptr'      => '',
                );
            }
        }

        return null;
    }

    /**
     * Bot id of an AI directory agent name.
     *
     * @param string $name Agent name.
     * @return string
     */
    public static function agent_id( string $name ): string {
        return 'agent:' . trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $name ) ), '-' );
    }

    /**
     * What the owner wants done with one crawler.
     *
     * @param string $bot_id   Bot id.
     * @param string $category Crawler category.
     * @return string Gr_Ip_Catalog action word.
     */
    public static function action_for( string $bot_id, string $category ): string {
        $settings = self::settings();

        return $settings['bot_actions'][ $bot_id ]
            ?? $settings['category_actions'][ $category ]
            ?? Gr_Ip_Catalog::ACTION_MONITOR;
    }

    /**
     * Full classification of one request. Reverse DNS comes from the
     * verification cache unless $live_dns is set, which only the admin
     * lookup tool does.
     *
     * @param string $ip       Address text.
     * @param string $ua       User agent.
     * @param bool   $live_dns Resolve on a cache miss instead of queueing.
     * @return array{status: string, bot: array<string, string>|null, method: string, action: string, hosting: array{id: string, name: string, category: string, source: string, first: string, last: string, asn: int}|null, range: array{id: string, name: string, category: string, source: string, first: string, last: string, asn: int}|null, ptr_host: string}
     */
    public static function classify( string $ip, string $ua, bool $live_dns = false ): array {
        $key = $ip . '|' . md5( $ua ) . ( $live_dns ? '|live' : '' );
        if ( isset( self::$memo[ $key ] ) ) {
            return self::$memo[ $key ];
        }

        $bot     = self::claimed_bot( $ua );
        $hosting = self::hosting( $ip );
        $range   = self::crawler_range( $ip );
        $result  = array(
            'status'   => self::STATUS_UNCLAIMED,
            'bot'      => $bot,
            'method'   => '',
            'action'   => Gr_Ip_Catalog::ACTION_MONITOR,
            'hosting'  => $hosting,
            'range'    => $range,
            'ptr_host' => '',
        );

        if ( null !== $bot ) {
            $result['status'] = self::STATUS_UNVERIFIED;
            $result['action'] = self::action_for( $bot['id'], $bot['category'] );

            // An operator ASN can also carry its cloud customers, so it
            // stands in for a crawler only when reverse DNS cannot.
            $by_asn = null !== $range && Gr_Ip_Sources::CRAWLER_ASN_SOURCE === $range['source'] && '' !== $bot['ptr'];
            if ( null !== $range && ! $by_asn && self::confirms( $bot, $range['id'] ) ) {
                $result['status'] = self::STATUS_VERIFIED;
                $result['method'] = 'custom' === $range['source'] ? 'custom' : 'list';
            } elseif ( '' !== $bot['ptr'] ) {
                $dns = $live_dns ? Gr_Crawler_Verify::verify( $ip, $ua ) : Gr_Crawler_Verify::cached( $ip, $ua );
                if ( null === $dns ) {
                    $result['method'] = 'pending';
                } else {
                    $result['ptr_host'] = (string) $dns['host'];
                    if ( Gr_Crawler_Verify::STATUS_VERIFIED === $dns['status'] && 1 === preg_match( $bot['ptr'], (string) $dns['host'] ) ) {
                        $result['status'] = self::STATUS_VERIFIED;
                        $result['method'] = 'dns';
                    }
                }
            }

            if ( self::STATUS_UNVERIFIED === $result['status']
                && 'pending' !== $result['method']
                && 'search' === $bot['category']
                && self::verifiable( $bot['id'] )
                && null !== $hosting
                && Gr_Ip_Catalog::HOSTING_HOSTING === $hosting['category'] ) {
                $result['status'] = self::STATUS_FAKE;
            }
        }

        if ( count( self::$memo ) > 256 ) {
            self::$memo = array();
        }
        self::$memo[ $key ] = $result;

        return $result;
    }

    /**
     * Whether a crawler can be verified at all: it has an official
     * list or a documented reverse-DNS domain.
     *
     * @param string $bot_id Bot id.
     * @return bool
     */
    public static function verifiable( string $bot_id ): bool {
        $bot = Gr_Ip_Catalog::bots()[ $bot_id ] ?? null;
        if ( null === $bot ) {
            return false;
        }
        if ( '' !== $bot['ptr'] ) {
            return true;
        }

        foreach ( Gr_Ip_Sources::all() as $source ) {
            if ( Gr_Ip_Sources::TABLE_CRAWLERS === $source['table'] && $bot_id === $source['entity'] ) {
                return true;
            }
        }

        return in_array( $bot_id, Gr_Ip_Catalog::bot_asns(), true );
    }

    /**
     * The owner's custom ranges.
     *
     * @return array<int, array{cidr: string, type: string, entity: string, name: string, note: string}>
     */
    public static function custom_ranges(): array {
        if ( null !== self::$custom ) {
            return self::$custom;
        }

        if ( 0 === self::settings()['custom_count'] ) {
            self::$custom = array();

            return self::$custom;
        }

        $saved = get_option( self::OPTION_CUSTOM, array() );
        $out   = array();
        foreach ( is_array( $saved ) ? $saved : array() as $row ) {
            if ( is_array( $row ) && is_string( $row['cidr'] ?? null ) && in_array( $row['type'] ?? '', array( 'hosting', 'crawler' ), true ) ) {
                $out[] = array(
                    'cidr'   => (string) $row['cidr'],
                    'type'   => (string) $row['type'],
                    'entity' => (string) ( $row['entity'] ?? '' ),
                    'name'   => (string) ( $row['name'] ?? '' ),
                    'note'   => (string) ( $row['note'] ?? '' ),
                );
            }
        }

        self::$custom = array_slice( $out, 0, self::MAX_CUSTOM );

        return self::$custom;
    }

    /**
     * Adds custom ranges. Invalid CIDRs, unknown crawlers, duplicates,
     * and anything past the ceiling are skipped.
     *
     * @param array<int, array<string, string>> $rows Ranges to add.
     * @return array{added: int, skipped: int}
     */
    public static function add_custom( array $rows ): array {
        $current = self::custom_ranges();
        $seen    = array();
        foreach ( $current as $row ) {
            $seen[ $row['type'] . '|' . $row['cidr'] ] = true;
        }

        $added   = 0;
        $skipped = 0;
        foreach ( $rows as $row ) {
            $clean = self::clean_custom( $row );
            if ( null === $clean || isset( $seen[ $clean['type'] . '|' . $clean['cidr'] ] ) || count( $current ) >= self::MAX_CUSTOM ) {
                ++$skipped;
                continue;
            }

            $seen[ $clean['type'] . '|' . $clean['cidr'] ] = true;
            $current[]                                     = $clean;
            ++$added;
        }

        update_option( self::OPTION_CUSTOM, $current, false );
        self::save_settings( array( 'custom_count' => count( $current ) ) );

        return array(
            'added'   => $added,
            'skipped' => $skipped,
        );
    }

    /**
     * Removes custom ranges by type and CIDR.
     *
     * @param array<int, string> $keys "type|cidr" keys.
     * @return int Removed count.
     */
    public static function remove_custom( array $keys ): int {
        $keep    = array();
        $removed = 0;
        foreach ( self::custom_ranges() as $row ) {
            if ( in_array( $row['type'] . '|' . $row['cidr'], $keys, true ) ) {
                ++$removed;
                continue;
            }
            $keep[] = $row;
        }

        update_option( self::OPTION_CUSTOM, $keep, false );
        self::save_settings( array( 'custom_count' => count( $keep ) ) );

        return $removed;
    }

    /**
     * Parses import text: one range per line as
     * "cidr,type,entity-or-name,note"; '#' lines are comments.
     *
     * @param string $text Import text.
     * @return array<int, array<string, string>>
     */
    public static function parse_import( string $text ): array {
        $rows  = array();
        $lines = preg_split( '/\R/', $text );
        foreach ( false === $lines ? array() : $lines as $line ) {
            $line = trim( $line );
            if ( '' === $line || '#' === $line[0] ) {
                continue;
            }

            $cols   = array_map( 'trim', str_getcsv( $line, ',', '"', '' ) );
            $type   = strtolower( $cols[1] ?? 'hosting' );
            $target = $cols[2] ?? '';
            $rows[] = array(
                'cidr'   => $cols[0],
                'type'   => '' === $type ? 'hosting' : $type,
                'entity' => 'crawler' === $type ? $target : ( isset( Gr_Ip_Catalog::providers()[ $target ] ) ? $target : '' ),
                'name'   => 'crawler' === $type || isset( Gr_Ip_Catalog::providers()[ $target ] ) ? '' : $target,
                'note'   => $cols[3] ?? '',
            );
        }

        return $rows;
    }

    /**
     * Custom ranges as import-compatible CSV text.
     *
     * @return string
     */
    public static function export_custom(): string {
        $lines = array( '# cidr,type,provider-or-crawler,note' );
        foreach ( self::custom_ranges() as $row ) {
            $target  = '' !== $row['entity'] ? $row['entity'] : $row['name'];
            $lines[] = implode( ',', array_map( array( self::class, 'csv_cell' ), array( $row['cidr'], $row['type'], $target, $row['note'] ) ) );
        }

        return implode( "\n", $lines ) . "\n";
    }

    /**
     * Build date, kind, and per-source counts of one range table.
     *
     * @param string $table Table name.
     * @return array{built: string, kind: string, v4: int, v6: int, sources: array<string, int>}
     */
    public static function table_status( string $table ): array {
        $meta = Gr_Range_Table::get( $table )->meta();

        return array(
            'built'   => (string) ( $meta['built'] ?? '' ),
            'kind'    => (string) ( $meta['kind'] ?? 'none' ),
            'v4'      => (int) ( $meta['counts']['v4'] ?? 0 ),
            'v6'      => (int) ( $meta['counts']['v6'] ?? 0 ),
            'sources' => array_map( 'intval', (array) ( $meta['sources'] ?? array() ) ),
        );
    }

    /**
     * The AI user-agent directory: uploads copy first, then the
     * bundled copy.
     *
     * @return array{agents: array<string, string>, pattern: string, built: string, kind: string}
     */
    public static function agents(): array {
        if ( null !== self::$agents ) {
            return self::$agents;
        }

        self::$agents = array(
            'agents'  => array(),
            'pattern' => '',
            'built'   => '',
            'kind'    => 'none',
        );

        $candidates = array(
            array( Gr_Upload_Dir::path( Gr_Range_Table::UPLOAD_SUBDIR ) . '/' . self::AGENTS_FILE, 'override' ),
            array( GREENPNG_PLUGIN_DIR . Gr_Range_Table::BUNDLED_DIR . '/' . self::AGENTS_FILE, 'bundled' ),
        );

        foreach ( $candidates as $candidate ) {
            if ( ! is_readable( $candidate[0] ) ) {
                continue;
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local data file in the plugin folder or its uploads folder, never a remote URL.
            $raw  = file_get_contents( $candidate[0] );
            $data = is_string( $raw ) ? json_decode( $raw, true ) : null;
            if ( ! is_array( $data ) || ! is_array( $data['agents'] ?? null ) ) {
                continue;
            }

            $agents = array();
            foreach ( $data['agents'] as $name => $category ) {
                if ( is_string( $name ) && '' !== $name && is_string( $category ) ) {
                    $agents[ $name ] = $category;
                }
            }

            $names = array_keys( $agents );
            usort(
                $names,
                static function ( string $a, string $b ): int {
                    return strlen( $b ) <=> strlen( $a );
                }
            );
            $quoted = array_map(
                static function ( string $name ): string {
                    return preg_quote( $name, '/' );
                },
                $names
            );

            self::$agents = array(
                'agents'  => $agents,
                'pattern' => array() === $quoted ? '' : '/(' . implode( '|', $quoted ) . ')/i',
                'built'   => (string) ( $data['built'] ?? '' ),
                'kind'    => $candidate[1],
            );
            break;
        }

        return self::$agents;
    }

    /**
     * A custom range of one type holding the address, shaped like a
     * table label.
     *
     * @param string $ip   Address text.
     * @param string $type 'hosting' or 'crawler'.
     * @return array{id: string, name: string, category: string, source: string, first: string, last: string, asn: int}|null
     */
    private static function custom_match( string $ip, string $type ): ?array {
        foreach ( self::custom_ranges() as $row ) {
            if ( $type !== $row['type'] || ! Gr_Ip_Matcher::match_cidr( $ip, $row['cidr'] ) ) {
                continue;
            }

            if ( 'crawler' === $type ) {
                $bot = Gr_Ip_Catalog::bots()[ $row['entity'] ] ?? null;
                if ( null === $bot ) {
                    continue;
                }

                return array(
                    'id'       => $row['entity'],
                    'name'     => $bot['name'],
                    'category' => $bot['category'],
                    'source'   => 'custom',
                    'first'    => $row['cidr'],
                    'last'     => '',
                    'asn'      => 0,
                );
            }

            $provider = Gr_Ip_Catalog::providers()[ $row['entity'] ] ?? null;

            return array(
                'id'       => null !== $provider ? $row['entity'] : 'custom',
                'name'     => null !== $provider ? $provider['name'] : ( '' !== $row['name'] ? $row['name'] : __( 'Custom range', 'greenpng' ) ),
                'category' => null !== $provider ? $provider['category'] : Gr_Ip_Catalog::HOSTING_HOSTING,
                'source'   => 'custom',
                'first'    => $row['cidr'],
                'last'     => '',
                'asn'      => 0,
            );
        }

        return null;
    }

    /**
     * Validates one custom row.
     *
     * @param array<string, string> $row Raw row.
     * @return array{cidr: string, type: string, entity: string, name: string, note: string}|null
     */
    private static function clean_custom( array $row ): ?array {
        $cidr = trim( (string) ( $row['cidr'] ?? '' ) );
        $type = (string) ( $row['type'] ?? '' );

        if ( ! Gr_Ip_Sources::is_cidr( $cidr ) || ! in_array( $type, array( 'hosting', 'crawler' ), true ) ) {
            return null;
        }

        $entity = sanitize_key( (string) ( $row['entity'] ?? '' ) );
        if ( 'crawler' === $type && ! isset( Gr_Ip_Catalog::bots()[ $entity ] ) ) {
            return null;
        }
        if ( 'hosting' === $type && '' !== $entity && ! isset( Gr_Ip_Catalog::providers()[ $entity ] ) ) {
            $entity = '';
        }

        return array(
            'cidr'   => $cidr,
            'type'   => $type,
            'entity' => $entity,
            'name'   => substr( sanitize_text_field( (string) ( $row['name'] ?? '' ) ), 0, 80 ),
            'note'   => substr( sanitize_text_field( (string) ( $row['note'] ?? '' ) ), 0, 160 ),
        );
    }

    /**
     * Whether a range's crawler confirms a claimed crawler: the same
     * id, or another crawler of the same operator (a Googlebot user
     * agent from Google's special-crawler ranges is still Google).
     *
     * @param array<string, string> $bot      Claimed crawler.
     * @param string                $range_id Crawler id of the range.
     * @return bool
     */
    public static function confirms( array $bot, string $range_id ): bool {
        if ( $bot['id'] === $range_id ) {
            return true;
        }

        $range_bot = Gr_Ip_Catalog::bots()[ $range_id ] ?? null;

        return null !== $range_bot && '' !== $bot['operator'] && $range_bot['operator'] === $bot['operator'];
    }

    /**
     * A table label narrowed to the public shape.
     *
     * @param array<string, mixed> $label Table label.
     * @return array{id: string, name: string, category: string, source: string, first: string, last: string, asn: int}
     */
    private static function shape( array $label ): array {
        return array(
            'id'       => (string) ( $label['id'] ?? '' ),
            'name'     => (string) ( $label['name'] ?? '' ),
            'category' => (string) ( $label['category'] ?? '' ),
            'source'   => (string) ( $label['source'] ?? '' ),
            'first'    => (string) ( $label['first'] ?? '' ),
            'last'     => (string) ( $label['last'] ?? '' ),
            'asn'      => (int) ( $label['asn'] ?? 0 ),
        );
    }

    /**
     * One CSV cell, quoted when needed.
     *
     * @param string $value Cell value.
     * @return string
     */
    private static function csv_cell( string $value ): string {
        return 1 === preg_match( '/[",\n]/', $value ) ? '"' . str_replace( '"', '""', $value ) . '"' : $value;
    }
}
