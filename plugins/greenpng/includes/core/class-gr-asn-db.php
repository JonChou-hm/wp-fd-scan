<?php
/**
 * Full IP-to-network database (opt-in): every announced range with
 * its network number (ASN), and every network's registered name, so
 * any address can be named — a home broadband provider as well as a
 * data center. Built from the iptoasn.com file the IP lists refresh
 * already downloads, only when the owner turns it on; it lives under
 * uploads (about 10 MB) and is never bundled with the plugin.
 *
 * Record files hold fixed-width records — binary start, binary end,
 * four-byte ASN — sorted and disjoint, searched with fseek binary
 * search. Names sit in a separate JSON file read only to show a name.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Lookup and build of the full ASN database.
 */
final class Gr_Asn_Db {

    /** Meta file name. */
    private const META = 'asn.json';

    /** Meta format version. */
    private const FORMAT = 1;

    /**
     * Resolved meta, false when the database is absent.
     *
     * @var array<string, mixed>|false|null
     */
    private static $meta = null;

    /**
     * Names by ASN, loaded on first use.
     *
     * @var array<string, string>|null
     */
    private static ?array $names = null;

    /**
     * Open record handles by family width.
     *
     * @var array<int, resource|false>
     */
    private static array $handles = array();

    /**
     * Directory the database lives in.
     *
     * @return string
     */
    public static function dir(): string {
        return Gr_Upload_Dir::path( Gr_Range_Table::UPLOAD_SUBDIR );
    }

    /**
     * Whether the database is built and readable.
     *
     * @return bool
     */
    public static function available(): bool {
        return false !== self::meta();
    }

    /**
     * Build date and counts, or an empty array when absent.
     *
     * @return array<string, mixed>
     */
    public static function state(): array {
        $meta = self::meta();

        return false === $meta ? array() : array(
            'built'  => (string) ( $meta['built'] ?? '' ),
            'v4'     => (int) ( $meta['counts']['v4'] ?? 0 ),
            'v6'     => (int) ( $meta['counts']['v6'] ?? 0 ),
            'asns'   => (int) ( $meta['asns'] ?? 0 ),
            'source' => 'https://iptoasn.com/ (PDDL 1.0)',
        );
    }

    /**
     * The network announcing an address.
     *
     * @param string $ip         Address text.
     * @param bool   $with_name  Also read the registered name.
     * @return array{asn: int, name: string}|null
     */
    public static function lookup( string $ip, bool $with_name = false ): ?array {
        if ( ! self::available() ) {
            return null;
        }

        $bin = Gr_Range_Builder::to_binary( $ip );
        if ( null === $bin ) {
            return null;
        }

        $width  = strlen( $bin );
        $size   = 2 * $width + 4;
        $handle = self::handle( $width );
        $meta   = self::meta();
        $count  = false === $meta ? 0 : (int) ( $meta['counts'][ 4 === $width ? 'v4' : 'v6' ] ?? 0 );
        if ( false === $handle || 0 === $count ) {
            return null;
        }

        $lo = 0;
        $hi = $count - 1;
        while ( $lo <= $hi ) {
            $mid = intdiv( $lo + $hi, 2 );
            if ( 0 !== fseek( $handle, $mid * $size ) ) {
                return null;
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- binary search over a local data file; no WordPress filesystem API exists for seeking reads.
            $raw = fread( $handle, $size );
            if ( false === $raw || strlen( $raw ) !== $size ) {
                return null;
            }

            if ( strcmp( $bin, substr( $raw, 0, $width ) ) < 0 ) {
                $hi = $mid - 1;
            } elseif ( strcmp( $bin, substr( $raw, $width, $width ) ) > 0 ) {
                $lo = $mid + 1;
            } else {
                $asn = unpack( 'N', substr( $raw, 2 * $width, 4 ) );
                $asn = false === $asn ? 0 : (int) $asn[1];

                return array(
                    'asn'  => $asn,
                    'name' => $with_name ? self::name( $asn ) : '',
                );
            }
        }

        return null;
    }

    /**
     * A network's registered name, '' when unknown.
     *
     * @param int $asn ASN.
     * @return string
     */
    public static function name( int $asn ): string {
        if ( null === self::$names ) {
            self::$names = array();
            $meta        = self::meta();
            $path        = false === $meta ? '' : self::dir() . '/' . (string) ( $meta['names'] ?? '' );
            if ( '' !== $path && is_readable( $path ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local data file under uploads, never a remote URL.
                $decoded     = json_decode( (string) file_get_contents( $path ), true );
                self::$names = is_array( $decoded ) ? $decoded : array();
            }
        }

        return (string) ( self::$names[ (string) $asn ] ?? '' );
    }

    /**
     * Builds the database from a downloaded iptoasn file. Rows must
     * arrive in address order, as iptoasn publishes them; a row that
     * starts inside or before the previous one is dropped.
     *
     * @param string $source Path of ip2asn-combined.tsv.gz.
     * @param string $dir    Destination directory.
     * @return int Ranges written, 0 on failure.
     */
    public static function build( string $source, string $dir = '' ): int {
        $dir   = '' !== $dir ? $dir : self::dir();
        $build = gmdate( 'YmdHis' ) . substr( md5( uniqid( '', true ) ), 0, 6 );
        $files = array(
            'v4'    => 'asn-' . $build . '-v4.dat',
            'v6'    => 'asn-' . $build . '-v6.dat',
            'names' => 'asn-' . $build . '-names.json',
        );
        if ( ! is_dir( $dir ) || ! wp_is_writable( $dir ) ) {
            return 0;
        }

        $out = array();
        foreach ( array( 'v4', 'v6' ) as $family ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streams a large binary file the refresh job writes under uploads.
            $out[ $family ] = fopen( $dir . '/' . $files[ $family ], 'wb' );
            if ( false === $out[ $family ] ) {
                self::discard( $dir, $files );

                return 0;
            }
        }

        $names = array();
        /**
         * Records written per family.
         *
         * @var array{v4: int, v6: int} $counts
         */
        $counts = array(
            'v4' => 0,
            'v6' => 0,
        );
        /**
         * Row being merged per family: start, end, ASN.
         *
         * @var array{v4: array{0: string, 1: string, 2: int}|null, v6: array{0: string, 1: string, 2: int}|null} $pending
         */
        $pending = array(
            'v4' => null,
            'v6' => null,
        );
        $flush   = static function ( string $family ) use ( &$pending, &$counts, $out ): void {
            $row = $pending[ $family ];
            if ( null !== $row ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- appends one record to the build file opened above.
                fwrite( $out[ $family ], $row[0] . $row[1] . pack( 'N', $row[2] ) );
                ++$counts[ $family ];
            }
            $pending[ $family ] = null;
        };

        $rows = Gr_Ip_Sources::each_iptoasn_row(
            $source,
            array(),
            static function ( string $first, string $last, int $asn, string $name ) use ( &$pending, &$names, $flush ): void {
                $start = Gr_Range_Builder::to_binary( $first );
                $end   = Gr_Range_Builder::to_binary( $last );
                if ( null === $start || null === $end || strlen( $start ) !== strlen( $end ) || strcmp( $start, $end ) > 0 ) {
                    return;
                }
                $family = 4 === strlen( $start ) ? 'v4' : 'v6';
                $prev   = $pending[ $family ];

                if ( null !== $prev && strcmp( $start, $prev[1] ) <= 0 ) {
                    return;
                }
                if ( null !== $prev && $prev[2] === $asn && self::next( $prev[1] ) === $start ) {
                    $pending[ $family ][1] = $end;
                } else {
                    $flush( $family );
                    $pending[ $family ] = array( $start, $end, $asn );
                }

                if ( ! isset( $names[ $asn ] ) ) {
                    $names[ $asn ] = trim( (string) preg_replace( '/[^\x20-\x7E]/', '', $name ) );
                }
            },
            static function (): bool {
                return true;
            }
        );
        $flush( 'v4' );
        $flush( 'v6' );
        foreach ( $out as $handle ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the build file opened above.
            fclose( $handle );
        }

        $json = wp_json_encode( $names );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the refresh job writes its own data file under uploads.
        if ( $rows <= 0 || 0 === $counts['v4'] || false === $json || false === file_put_contents( $dir . '/' . $files['names'], $json ) ) {
            self::discard( $dir, $files );

            return 0;
        }

        $previous = self::read_meta( $dir );
        $meta     = wp_json_encode(
            array(
                'format' => self::FORMAT,
                'built'  => gmdate( 'Y-m-d' ),
                'files'  => array(
                    'v4' => $files['v4'],
                    'v6' => $files['v6'],
                ),
                'names'  => $files['names'],
                'counts' => $counts,
                'asns'   => count( $names ),
            )
        );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the refresh job writes its own data file under uploads.
        if ( false === $meta || false === file_put_contents( $dir . '/' . self::META . '.tmp', $meta ) ) {
            self::discard( $dir, $files );

            return 0;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- the rename is the atomic publish.
        rename( $dir . '/' . self::META . '.tmp', $dir . '/' . self::META );

        if ( is_array( $previous ) ) {
            self::discard( $dir, array_merge( (array) $previous['files'], array( (string) ( $previous['names'] ?? '' ) ) ), $files );
        }
        self::reset();

        return $counts['v4'] + $counts['v6'];
    }

    /**
     * Removes the database.
     *
     * @return void
     */
    public static function delete(): void {
        $dir  = self::dir();
        $meta = self::read_meta( $dir );
        if ( is_array( $meta ) ) {
            wp_delete_file( $dir . '/' . self::META );
            self::discard( $dir, array_merge( (array) $meta['files'], array( (string) ( $meta['names'] ?? '' ) ) ) );
        }
        self::reset();
    }

    /**
     * Closes handles and forgets the loaded meta and names.
     *
     * @return void
     */
    public static function reset(): void {
        foreach ( self::$handles as $handle ) {
            if ( false !== $handle ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the read handle opened by handle().
                fclose( $handle );
            }
        }
        self::$handles = array();
        self::$meta    = null;
        self::$names   = null;
    }

    /**
     * The address right after a binary address.
     *
     * @param string $bin Binary address.
     * @return string
     */
    private static function next( string $bin ): string {
        for ( $i = strlen( $bin ) - 1; $i >= 0; $i-- ) {
            $byte = ord( $bin[ $i ] );
            if ( 255 !== $byte ) {
                $bin[ $i ] = chr( $byte + 1 );

                return $bin;
            }
            $bin[ $i ] = "\0";
        }

        return $bin;
    }

    /**
     * Deletes build files, sparing the ones named in $keep.
     *
     * @param string                    $dir   Directory.
     * @param array<int|string, string> $files File names.
     * @param array<int|string, string> $keep  File names to keep.
     * @return void
     */
    private static function discard( string $dir, array $files, array $keep = array() ): void {
        foreach ( $files as $file ) {
            if ( '' !== $file && ! in_array( $file, $keep, true ) && 1 === preg_match( '/^asn-[0-9a-f]+-(?:v4|v6)\.dat$|^asn-[0-9a-f]+-names\.json$/', $file ) && is_file( $dir . '/' . $file ) ) {
                wp_delete_file( $dir . '/' . $file );
            }
        }
    }

    /**
     * The meta of the published database.
     *
     * @return array<string, mixed>|false
     */
    private static function meta() {
        if ( null === self::$meta ) {
            $meta       = self::read_meta( self::dir() );
            self::$meta = null === $meta ? false : $meta;
        }

        return self::$meta;
    }

    /**
     * Reads and validates the meta file of a directory.
     *
     * @param string $dir Directory.
     * @return array<string, mixed>|null
     */
    private static function read_meta( string $dir ): ?array {
        $path = $dir . '/' . self::META;
        if ( ! is_readable( $path ) ) {
            return null;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local data file under uploads, never a remote URL.
        $meta = json_decode( (string) file_get_contents( $path ), true );

        return is_array( $meta ) && self::FORMAT === (int) ( $meta['format'] ?? 0 ) && is_array( $meta['files'] ?? null ) && is_array( $meta['counts'] ?? null ) ? $meta : null;
    }

    /**
     * The open handle of one family's record file.
     *
     * @param int $width 4 or 16.
     * @return resource|false
     */
    private static function handle( int $width ) {
        if ( array_key_exists( $width, self::$handles ) ) {
            return self::$handles[ $width ];
        }

        $meta = self::meta();
        $file = false === $meta ? '' : (string) ( $meta['files'][ 4 === $width ? 'v4' : 'v6' ] ?? '' );
        $path = self::dir() . '/' . $file;

        self::$handles[ $width ] = '' !== $file && is_readable( $path )
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- read-only access to a local data file for the binary search.
            ? fopen( $path, 'rb' )
            : false;

        return self::$handles[ $width ];
    }
}
