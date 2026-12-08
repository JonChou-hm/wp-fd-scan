<?php
/**
 * IP lists refresh job: downloads the enabled public sources, rebuilds
 * the hosting and crawler range tables into uploads, and records one
 * status line per source. It runs only when the owner clicks the
 * update button or turns on the weekly schedule; nothing downloads on
 * activation or on a visitor request.
 *
 * A source that fails keeps the ranges it contributed to the current
 * table, so one unreachable publisher never empties a list. Each
 * source has its own failure breaker in the HTTP client.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Storage\Gr_Audit_Repository;

/**
 * Owner-started refresh of the IP lists, dispatched through Gr_Queue.
 */
final class Gr_Ip_Lists_Refresh {

    /** Queue hook of one refresh run. */
    public const HOOK = 'greenpng_ip_lists_refresh';

    /** Weekly cron event the owner can opt into. */
    public const WEEKLY = 'greenpng_ip_lists_weekly';

    /** Dedupe flag while a queued refresh has not finished. */
    public const PENDING = 'greenpng_ip_lists_refresh_pending';

    /** The pending flag self-heals, so a lost job cannot pin the button. */
    private const PENDING_TTL = 3600;

    /** Status key of the optional full ASN database. */
    public const ASN_DB_STATUS = 'asn_db';

    /** HTTP client service-key prefix; the source id completes it. */
    public const SERVICE_PREFIX = 'ip_lists_';

    /**
     * Fetcher override for the build tool and tests: receives a URL
     * and a temp-file path or '', returns the body ('' on failure).
     *
     * @var callable|null
     */
    private static $fetcher = null;

    /**
     * Path of this build's iptoasn download, '' before the first use.
     *
     * @var string
     */
    private static $iptoasn = '';

    /**
     * Registers the job and weekly callbacks, and heals a lost weekly
     * schedule for a site that opted in.
     *
     * @return void
     */
    public static function register(): void {
        add_action( self::HOOK, array( self::class, 'run' ) );
        add_action( self::WEEKLY, array( self::class, 'run_weekly' ) );
        // Settings carry translated labels, which WordPress loads at init at the earliest.
        add_action( 'init', array( self::class, 'heal_weekly' ) );
    }

    /**
     * Re-arms the weekly schedule of a site that opted in and lost it.
     *
     * @return void
     */
    public static function heal_weekly(): void {
        if ( 1 === Gr_Ip_Lists::settings()['weekly'] && ! wp_next_scheduled( self::WEEKLY ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::WEEKLY );
        }
    }

    /**
     * Arms or disarms the weekly schedule.
     *
     * @param int $on 1 or 0.
     * @return void
     */
    public static function set_weekly( int $on ): void {
        if ( 1 === $on ) {
            if ( ! wp_next_scheduled( self::WEEKLY ) ) {
                wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::WEEKLY );
            }

            return;
        }

        wp_clear_scheduled_hook( self::WEEKLY );
    }

    /**
     * Weekly event body: a disarmed site clears its stale schedule.
     *
     * @return void
     */
    public static function run_weekly(): void {
        if ( 1 !== Gr_Ip_Lists::settings()['weekly'] ) {
            wp_clear_scheduled_hook( self::WEEKLY );

            return;
        }

        self::enqueue();
    }

    /**
     * Queues one refresh unless one is already pending.
     *
     * @return bool False when a refresh is already pending.
     */
    public static function enqueue(): bool {
        if ( false !== get_transient( self::PENDING ) ) {
            return false;
        }

        set_transient( self::PENDING, time(), self::PENDING_TTL );
        Gr_Queue::enqueue( self::HOOK, array(), 0 );

        return true;
    }

    /**
     * Replaces the network fetcher; null restores the HTTP client.
     *
     * @param callable|null $fetcher Fetcher.
     * @return void
     */
    public static function set_fetcher( ?callable $fetcher ): void {
        self::$fetcher = $fetcher;
    }

    /**
     * The job body.
     *
     * @return void
     */
    public static function run(): void {
        if ( function_exists( 'wp_raise_memory_limit' ) ) {
            wp_raise_memory_limit( 'admin' );
        }

        $dir = Gr_Upload_Dir::ensure( Gr_Range_Table::UPLOAD_SUBDIR );
        $out = self::build( $dir );

        update_option( self::status_option(), $out['status'], false );
        Gr_Ip_Lists::reset();

        ( new Gr_Audit_Repository() )->log(
            'refresh',
            'ip_lists',
            'ip_lists',
            array(),
            array(
                'result'  => $out['published'] ? 'refreshed' : 'failed',
                'sources' => array_map(
                    static function ( array $row ): string {
                        return $row['result'] . ':' . $row['count'];
                    },
                    $out['status']
                ),
            ),
            0
        );

        delete_transient( self::PENDING );
    }

    /**
     * Fetches the enabled sources and publishes the tables and the AI
     * agent directory into a directory.
     *
     * @param string $dir Destination directory.
     * @return array{published: bool, status: array<string, array{result: string, count: int, at: int}>}
     */
    public static function build( string $dir ): array {
        $settings = Gr_Ip_Lists::settings();
        $status   = get_option( self::status_option(), array() );
        $status   = is_array( $status ) ? $status : array();
        $any      = false;

        foreach ( array( Gr_Ip_Sources::TABLE_HOSTING, Gr_Ip_Sources::TABLE_CRAWLERS ) as $table ) {
            $builder = new Gr_Range_Builder();
            $fresh   = array();
            $counts  = array();
            $meta    = array();

            foreach ( Gr_Ip_Sources::all() as $id => $source ) {
                if ( $table !== $source['table'] || in_array( $id, $settings['disabled_sources'], true ) ) {
                    continue;
                }

                if ( Gr_Ip_Sources::ASN_SOURCE === $id ) {
                    $added = self::add_asn_ranges( $builder, $table, $meta );
                } elseif ( Gr_Ip_Sources::CRAWLER_ASN_SOURCE === $id ) {
                    $added = self::add_crawler_asn_ranges( $builder );
                } else {
                    $added = self::add_source( $builder, $id, $source );
                }

                $status[ $id ] = array(
                    'result' => $added > 0 ? 'ok' : 'failed',
                    'count'  => max( 0, $added ),
                    'at'     => time(),
                );

                if ( $added > 0 ) {
                    $fresh[ $id ]  = true;
                    $counts[ $id ] = $added;
                }
            }

            if ( array() === $fresh ) {
                continue;
            }

            $carried = self::carry_over( $builder, $table, $fresh, $meta );
            foreach ( $carried as $id => $count ) {
                $counts[ $id ] = $count;
            }

            $published = Gr_Range_Table::publish(
                $dir,
                $table,
                $builder->segments( 4 ),
                $builder->segments( 16 ),
                array_merge(
                    $meta,
                    array(
                        'built'   => gmdate( 'Y-m-d' ),
                        'labels'  => $builder->labels(),
                        'sources' => $counts,
                    )
                )
            );
            $any       = $any || $published;
        }

        if ( ! in_array( Gr_Ip_Sources::AGENTS_SOURCE, $settings['disabled_sources'], true ) ) {
            $agents = self::refresh_agents( $dir );

            $status[ Gr_Ip_Sources::AGENTS_SOURCE ] = array(
                'result' => $agents > 0 ? 'ok' : 'failed',
                'count'  => max( 0, $agents ),
                'at'     => time(),
            );
            $any                                    = $any || $agents > 0;
        }

        if ( 1 === $settings['full_asn'] ) {
            $file   = self::iptoasn( Gr_Ip_Sources::ASN_SOURCE, Gr_Ip_Sources::IPTOASN_URL );
            $ranges = '' === $file ? 0 : Gr_Asn_Db::build( $file, $dir );

            $status[ self::ASN_DB_STATUS ] = array(
                'result' => $ranges > 0 ? 'ok' : 'failed',
                'count'  => $ranges,
                'at'     => time(),
            );
        } elseif ( Gr_Asn_Db::available() ) {
            Gr_Asn_Db::delete();
            unset( $status[ self::ASN_DB_STATUS ] );
        }

        if ( '' !== self::$iptoasn && is_file( self::$iptoasn ) ) {
            wp_delete_file( self::$iptoasn );
        }
        self::$iptoasn = '';

        Gr_Range_Table::reset();

        return array(
            'published' => $any,
            'status'    => $status,
        );
    }

    /**
     * The status option name.
     *
     * @return string
     */
    private static function status_option(): string {
        return Gr_Ip_Lists::OPTION_STATUS;
    }

    /**
     * Adds one ordinary source's ranges.
     *
     * @param Gr_Range_Builder     $builder Builder.
     * @param string               $id      Source id.
     * @param array<string, mixed> $source  Source definition.
     * @return int Ranges added.
     */
    private static function add_source( Gr_Range_Builder $builder, string $id, array $source ): int {
        $cidrs = array();

        foreach ( (array) $source['urls'] as $url ) {
            $body = self::fetch( $id, (string) $url );

            if ( 'azure_page' === $source['format'] ) {
                $link  = Gr_Ip_Sources::azure_link( $body );
                $body  = '' === $link ? '' : self::fetch( $id, $link );
                $found = Gr_Ip_Sources::parse( 'azure_json', $body );
            } else {
                $found = Gr_Ip_Sources::parse( (string) $source['format'], $body );
            }

            $cidrs = array_merge( $cidrs, $found );
        }

        if ( array() === $cidrs ) {
            return 0;
        }

        $label    = $builder->label( self::entity_label( $id, $source ) );
        $priority = Gr_Ip_Sources::PRIORITY_OFFICIAL;
        $added    = 0;
        foreach ( array_unique( $cidrs ) as $cidr ) {
            if ( $builder->add_cidr( $cidr, $label, $priority ) ) {
                ++$added;
            }
        }

        return $added;
    }

    /**
     * Adds every range announced by a hosting ASN.
     *
     * @param Gr_Range_Builder     $builder Builder.
     * @param string               $table   Table name.
     * @param array<string, mixed> $meta    Table meta, receives the ASN set.
     * @return int Ranges added.
     */
    private static function add_asn_ranges( Gr_Range_Builder $builder, string $table, array &$meta ): int {
        $source = (array) Gr_Ip_Sources::get( Gr_Ip_Sources::ASN_SOURCE );
        $urls   = (array) $source['urls'];

        $asns = array();
        foreach ( array_slice( $urls, 0, 2 ) as $url ) {
            $asns = array_merge( $asns, Gr_Ip_Sources::asns( self::fetch( Gr_Ip_Sources::ASN_SOURCE, (string) $url ) ) );
        }
        if ( array() === $asns ) {
            $previous = Gr_Range_Table::get( $table )->meta()['asns'] ?? array();
            $asns     = is_array( $previous ) ? array_map( 'intval', $previous ) : array();
        }
        foreach ( Gr_Ip_Catalog::providers() as $provider ) {
            $asns = array_merge( $asns, $provider['asns'] );
        }

        $set     = array_fill_keys( array_unique( $asns ), true );
        $crawler = Gr_Ip_Catalog::bot_asns();
        $tmp     = self::iptoasn( Gr_Ip_Sources::ASN_SOURCE, (string) $urls[2] );
        if ( '' === $tmp ) {
            return 0;
        }

        $labels = array();
        $added  = 0;
        $rows   = Gr_Ip_Sources::each_iptoasn_row(
            $tmp,
            $set,
            static function ( string $first, string $last, int $asn, string $name ) use ( $builder, &$labels, &$added ): void {
                if ( ! isset( $labels[ $asn ] ) ) {
                    $labels[ $asn ] = $builder->label( self::asn_label( $asn, $name ) );
                }
                if ( $builder->add_range( $first, $last, $labels[ $asn ], Gr_Ip_Sources::PRIORITY_ASN ) ) {
                    ++$added;
                }
            },
            static function ( int $asn, string $name ) use ( $crawler ): bool {
                return ! isset( $crawler[ $asn ] ) && Gr_Ip_Sources::is_hosting_name( $name );
            }
        );

        if ( $rows > 0 ) {
            $meta['asns'] = array_keys( $set );
        }

        return $added;
    }

    /**
     * Adds every range announced by a crawler operator's own ASNs.
     *
     * @param Gr_Range_Builder $builder Builder.
     * @return int Ranges added.
     */
    private static function add_crawler_asn_ranges( Gr_Range_Builder $builder ): int {
        $source = (array) Gr_Ip_Sources::get( Gr_Ip_Sources::CRAWLER_ASN_SOURCE );
        $owned  = Gr_Ip_Catalog::bot_asns();
        $tmp    = self::iptoasn( Gr_Ip_Sources::CRAWLER_ASN_SOURCE, (string) $source['urls'][0] );
        if ( '' === $tmp ) {
            return 0;
        }

        $bots   = Gr_Ip_Catalog::bots();
        $labels = array();
        $added  = 0;
        Gr_Ip_Sources::each_iptoasn_row(
            $tmp,
            array_fill_keys( array_keys( $owned ), true ),
            static function ( string $first, string $last, int $asn ) use ( $builder, $owned, $bots, &$labels, &$added ): void {
                if ( ! isset( $labels[ $asn ] ) ) {
                    $bot            = $owned[ $asn ];
                    $labels[ $asn ] = $builder->label(
                        array(
                            'id'       => $bot,
                            'name'     => $bots[ $bot ]['name'],
                            'category' => $bots[ $bot ]['category'],
                            'source'   => Gr_Ip_Sources::CRAWLER_ASN_SOURCE,
                            'asn'      => $asn,
                        )
                    );
                }
                if ( $builder->add_range( $first, $last, $labels[ $asn ], Gr_Ip_Sources::PRIORITY_ASN ) ) {
                    ++$added;
                }
            }
        );

        return $added;
    }

    /**
     * The iptoasn database as a local file, downloaded once per build
     * and shared by both ASN sources.
     *
     * @param string $id  Source id, naming the client's breaker.
     * @param string $url URL.
     * @return string File path, or '' when the download failed.
     */
    private static function iptoasn( string $id, string $url ): string {
        if ( '' !== self::$iptoasn ) {
            return is_file( self::$iptoasn ) && filesize( self::$iptoasn ) > 0 ? self::$iptoasn : '';
        }

        $tmp = function_exists( 'wp_tempnam' ) ? wp_tempnam( 'greenpng-ip2asn' ) : tempnam( sys_get_temp_dir(), 'greenpng' );
        if ( ! is_string( $tmp ) || '' === $tmp ) {
            return '';
        }

        self::$iptoasn = $tmp;
        self::fetch( $id, $url, $tmp );

        return is_file( $tmp ) && filesize( $tmp ) > 0 ? $tmp : '';
    }

    /**
     * Copies the current table's ranges for every source that did not
     * answer this time, so they survive the rebuild.
     *
     * @param Gr_Range_Builder     $builder Builder.
     * @param string               $table   Table name.
     * @param array<string, bool>  $fresh   Sources rebuilt this run.
     * @param array<string, mixed> $meta    Table meta; keeps the old ASN set when carried.
     * @return array<string, int> Carried range counts by source.
     */
    private static function carry_over( Gr_Range_Builder $builder, string $table, array $fresh, array &$meta ): array {
        $current = Gr_Range_Table::get( $table );
        $labels  = $current->labels();
        $map     = array();
        $counts  = array();

        foreach ( $current->records() as $record ) {
            $old    = $labels[ $record[2] ] ?? null;
            $source = is_array( $old ) ? (string) ( $old['source'] ?? '' ) : '';
            if ( '' === $source || isset( $fresh[ $source ] ) ) {
                continue;
            }

            if ( ! isset( $map[ $record[2] ] ) ) {
                $map[ $record[2] ] = $builder->label( $old );
            }

            $priority = in_array( $source, array( Gr_Ip_Sources::ASN_SOURCE, Gr_Ip_Sources::CRAWLER_ASN_SOURCE ), true ) ? Gr_Ip_Sources::PRIORITY_ASN : Gr_Ip_Sources::PRIORITY_OFFICIAL;
            $builder->add_bounds( $record[0], $record[1], $map[ $record[2] ], $priority );
            $counts[ $source ] = ( $counts[ $source ] ?? 0 ) + 1;
        }

        if ( isset( $counts[ Gr_Ip_Sources::ASN_SOURCE ] ) && ! isset( $meta['asns'] ) && isset( $current->meta()['asns'] ) ) {
            $meta['asns'] = $current->meta()['asns'];
        }

        return $counts;
    }

    /**
     * Refreshes the AI user-agent directory.
     *
     * @param string $dir Destination directory.
     * @return int Agents written, 0 on failure.
     */
    private static function refresh_agents( string $dir ): int {
        $source = (array) Gr_Ip_Sources::get( Gr_Ip_Sources::AGENTS_SOURCE );
        $agents = Gr_Ip_Sources::agents( self::fetch( Gr_Ip_Sources::AGENTS_SOURCE, (string) $source['urls'][0] ) );
        if ( array() === $agents ) {
            return 0;
        }

        $json = wp_json_encode(
            array(
                'built'  => gmdate( 'Y-m-d' ),
                'source' => 'https://github.com/ai-robots-txt/ai.robots.txt (MIT)',
                'agents' => $agents,
            )
        );
        $path = $dir . '/' . Gr_Ip_Lists::AGENTS_FILE;

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the refresh job writes its own data file under uploads; never a front-end request.
        if ( false === $json || false === file_put_contents( $path . '.tmp', $json ) ) {
            return 0;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- the rename is the atomic publish.
        if ( ! rename( $path . '.tmp', $path ) ) {
            wp_delete_file( $path . '.tmp' );

            return 0;
        }

        return count( $agents );
    }

    /**
     * Label of an official source's ranges.
     *
     * @param string               $id     Source id.
     * @param array<string, mixed> $source Source definition.
     * @return array<string, string>
     */
    private static function entity_label( string $id, array $source ): array {
        $entity = (string) $source['entity'];

        if ( Gr_Ip_Sources::TABLE_CRAWLERS === $source['table'] ) {
            $bot = Gr_Ip_Catalog::bots()[ $entity ] ?? array(
                'name'     => (string) $source['name'],
                'category' => 'fetcher',
            );

            return array(
                'id'       => $entity,
                'name'     => (string) $bot['name'],
                'category' => (string) $bot['category'],
                'source'   => $id,
            );
        }

        $provider = Gr_Ip_Catalog::providers()[ $entity ] ?? array(
            'name'     => (string) $source['name'],
            'category' => Gr_Ip_Catalog::HOSTING_HOSTING,
        );

        return array(
            'id'       => $entity,
            'name'     => (string) $provider['name'],
            'category' => (string) $provider['category'],
            'source'   => $id,
        );
    }

    /**
     * Label of one ASN's ranges: the known provider when there is one.
     *
     * @param int    $asn  ASN.
     * @param string $name Registered network name.
     * @return array<string, string|int>
     */
    private static function asn_label( int $asn, string $name ): array {
        $slug = Gr_Ip_Catalog::provider_for_asn( $asn );
        if ( '' !== $slug ) {
            $provider = Gr_Ip_Catalog::providers()[ $slug ];

            return array(
                'id'       => $slug,
                'name'     => $provider['name'],
                'category' => $provider['category'],
                'source'   => Gr_Ip_Sources::ASN_SOURCE,
                'asn'      => $asn,
            );
        }

        $clean = trim( (string) preg_replace( '/[^\x20-\x7E]/', '', $name ) );

        return array(
            'id'       => 'as' . $asn,
            'name'     => 'AS' . $asn . ( '' !== $clean ? ' ' . substr( $clean, 0, 80 ) : '' ),
            'category' => Gr_Ip_Catalog::HOSTING_HOSTING,
            'source'   => Gr_Ip_Sources::ASN_SOURCE,
            'asn'      => $asn,
        );
    }

    /**
     * One download: the body, or '' on failure. With a file path the
     * body streams to that file and the return is '1' on success.
     *
     * @param string $id   Source id, naming the client's breaker.
     * @param string $url  URL.
     * @param string $file Optional destination file.
     * @return string
     */
    private static function fetch( string $id, string $url, string $file = '' ): string {
        if ( null !== self::$fetcher ) {
            return (string) call_user_func( self::$fetcher, $url, $file );
        }

        $args = '' === $file ? array() : array(
            'stream'   => true,
            'filename' => $file,
        );

        $response = Gr_Http_Client::get( self::SERVICE_PREFIX . $id, $url, $args );
        if ( is_wp_error( $response ) ) {
            return '';
        }

        return '' === $file ? (string) $response['body'] : '1';
    }
}
