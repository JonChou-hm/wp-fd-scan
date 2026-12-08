<?php
/**
 * Labeled range table: the on-disk form of one IP list (data-center
 * ranges, crawler ranges). Each family is a file of fixed-width
 * records — binary start, binary end, two-byte label index — sorted
 * and disjoint, searched with fseek binary search, so a lookup costs
 * about twenty small reads and never loads the whole list into memory.
 * A JSON meta file names the record files and carries the labels.
 *
 * The refreshed copy under uploads wins over the copy bundled with
 * the plugin. A publish writes new record files under a fresh build
 * id and switches the meta file last, so a lookup never pairs one
 * build's labels with another build's records.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * One named range table, opened lazily and memoized per request.
 */
final class Gr_Range_Table {

    /** Uploads subdirectory of refreshed tables. */
    public const UPLOAD_SUBDIR = 'ip-lists';

    /** Bundled tables, relative to the plugin root. */
    public const BUNDLED_DIR = 'assets/data/ip-lists';

    /** Format version written into every meta file. */
    public const FORMAT = 1;

    /** Labels are stored in two bytes. */
    public const MAX_LABELS = 65535;

    /**
     * Open tables by name.
     *
     * @var array<string, self>
     */
    private static array $tables = array();

    /**
     * Table name, e.g. 'hosting'.
     *
     * @var string
     */
    private string $name;

    /**
     * Resolved meta with 'dir' and 'kind' added, or an empty array.
     *
     * @var array<string, mixed>|null
     */
    private ?array $meta = null;

    /**
     * Open record file handles by family width.
     *
     * @var array<int, resource|false>
     */
    private array $handles = array();

    /**
     * Constructor.
     *
     * @param string $name Table name.
     */
    private function __construct( string $name ) {
        $this->name = $name;
    }

    /**
     * The memoized table for one name.
     *
     * @param string $name Table name.
     * @return self
     */
    public static function get( string $name ): self {
        if ( ! isset( self::$tables[ $name ] ) ) {
            self::$tables[ $name ] = new self( $name );
        }

        return self::$tables[ $name ];
    }

    /**
     * Closes every handle and forgets every table, so the next lookup
     * reads a freshly published build.
     *
     * @return void
     */
    public static function reset(): void {
        foreach ( self::$tables as $table ) {
            $table->close();
        }
        self::$tables = array();
    }

    /**
     * The label of the segment holding one address, with the segment
     * bounds added as text; null when no segment holds it.
     *
     * @param string $ip Address text.
     * @return array<string, mixed>|null
     */
    public function lookup( string $ip ): ?array {
        $bin = Gr_Range_Builder::to_binary( $ip );
        if ( null === $bin ) {
            return null;
        }

        $width = strlen( $bin );
        $size  = 2 * $width + 2;
        $count = $this->count( $width );

        $lo = 0;
        $hi = $count - 1;
        while ( $lo <= $hi ) {
            $mid    = intdiv( $lo + $hi, 2 );
            $record = $this->read( $width, $mid, $size );
            if ( null === $record ) {
                return null;
            }

            if ( strcmp( $bin, $record[0] ) < 0 ) {
                $hi = $mid - 1;
            } elseif ( strcmp( $bin, $record[1] ) > 0 ) {
                $lo = $mid + 1;
            } else {
                $label = $this->labels()[ $record[2] ] ?? null;
                if ( ! is_array( $label ) ) {
                    return null;
                }
                $label['first'] = (string) inet_ntop( $record[0] );
                $label['last']  = (string) inet_ntop( $record[1] );

                return $label;
            }
        }

        return null;
    }

    /**
     * Every record of both families, in address order.
     *
     * @return \Generator<int, array{0: string, 1: string, 2: int}>
     */
    public function records(): \Generator {
        foreach ( array( 4, 16 ) as $width ) {
            $size  = 2 * $width + 2;
            $count = $this->count( $width );
            for ( $i = 0; $i < $count; $i++ ) {
                $record = $this->read( $width, $i, $size );
                if ( null === $record ) {
                    break;
                }
                yield $record;
            }
        }
    }

    /**
     * The resolved meta: labels, counts, build date, source status,
     * plus 'kind' ('override', 'bundled', or 'none').
     *
     * @return array<string, mixed>
     */
    public function meta(): array {
        if ( null !== $this->meta ) {
            return $this->meta;
        }

        $this->meta = array( 'kind' => 'none' );

        $candidates = array(
            array( Gr_Upload_Dir::path( self::UPLOAD_SUBDIR ), 'override' ),
            array( GREENPNG_PLUGIN_DIR . self::BUNDLED_DIR, 'bundled' ),
        );

        foreach ( $candidates as $candidate ) {
            $meta = self::read_meta( $candidate[0], $this->name );
            if ( null !== $meta ) {
                $meta['dir']  = $candidate[0];
                $meta['kind'] = $candidate[1];
                $this->meta   = $meta;
                break;
            }
        }

        return $this->meta;
    }

    /**
     * Label payloads, by index.
     *
     * @return array<int, array<string, mixed>>
     */
    public function labels(): array {
        $labels = $this->meta()['labels'] ?? array();

        return is_array( $labels ) ? $labels : array();
    }

    /**
     * Publishes one table into a directory: record files under a new
     * build id, then the meta file, then the previous build's record
     * files are removed.
     *
     * @param string                                          $dir    Destination directory.
     * @param string                                          $name   Table name.
     * @param array<int, array{0: string, 1: string, 2: int}> $v4     IPv4 segments from Gr_Range_Builder.
     * @param array<int, array{0: string, 1: string, 2: int}> $v6     IPv6 segments.
     * @param array<string, mixed>                            $meta   Labels and descriptive fields.
     * @return bool
     */
    public static function publish( string $dir, string $name, array $v4, array $v6, array $meta ): bool {
        if ( ! is_dir( $dir ) || count( (array) ( $meta['labels'] ?? array() ) ) > self::MAX_LABELS ) {
            return false;
        }

        $previous = self::read_meta( $dir, $name );
        $build    = gmdate( 'YmdHis' ) . substr( md5( uniqid( '', true ) ), 0, 6 );
        $files    = array(
            'v4' => $name . '-' . $build . '-v4.dat',
            'v6' => $name . '-' . $build . '-v6.dat',
        );

        foreach ( array(
            'v4' => $v4,
            'v6' => $v6,
        ) as $family => $segments ) {
            $body = '';
            foreach ( $segments as $segment ) {
                $body .= $segment[0] . $segment[1] . pack( 'n', $segment[2] );
            }
            if ( ! self::write_atomic( $dir . '/' . $files[ $family ], $body ) ) {
                return false;
            }
        }

        $meta['format'] = self::FORMAT;
        $meta['name']   = $name;
        $meta['files']  = $files;
        $meta['counts'] = array(
            'v4' => count( $v4 ),
            'v6' => count( $v6 ),
        );

        $json = wp_json_encode( $meta );
        if ( false === $json || ! self::write_atomic( $dir . '/' . $name . '.json', $json ) ) {
            return false;
        }

        if ( null !== $previous ) {
            foreach ( (array) ( $previous['files'] ?? array() ) as $old ) {
                if ( is_string( $old ) && ! in_array( $old, $files, true ) && is_file( $dir . '/' . $old ) ) {
                    wp_delete_file( $dir . '/' . $old );
                }
            }
        }

        return true;
    }

    /**
     * Reads and validates one meta file.
     *
     * @param string $dir  Directory.
     * @param string $name Table name.
     * @return array<string, mixed>|null
     */
    private static function read_meta( string $dir, string $name ): ?array {
        $path = $dir . '/' . $name . '.json';
        if ( ! is_readable( $path ) ) {
            return null;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local data file in the plugin folder or its uploads folder, never a remote URL.
        $raw  = file_get_contents( $path );
        $meta = is_string( $raw ) ? json_decode( $raw, true ) : null;

        if ( ! is_array( $meta ) || self::FORMAT !== (int) ( $meta['format'] ?? 0 ) || ! is_array( $meta['labels'] ?? null ) || ! is_array( $meta['files'] ?? null ) ) {
            return null;
        }

        return $meta;
    }

    /**
     * Writes a file beside its target and renames it into place.
     *
     * @param string $path Target path.
     * @param string $body File contents.
     * @return bool
     */
    private static function write_atomic( string $path, string $body ): bool {
        $tmp = $path . '.tmp';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the refresh job or build tool writes its own data files; never a front-end request.
        if ( false === file_put_contents( $tmp, $body ) ) {
            return false;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- the rename is the atomic publish.
        if ( ! rename( $tmp, $path ) ) {
            wp_delete_file( $tmp );

            return false;
        }

        return true;
    }

    /**
     * Record count of one family, from the meta.
     *
     * @param int $width 4 or 16.
     * @return int
     */
    private function count( int $width ): int {
        $counts = $this->meta()['counts'] ?? array();

        return is_array( $counts ) ? max( 0, (int) ( $counts[ 4 === $width ? 'v4' : 'v6' ] ?? 0 ) ) : 0;
    }

    /**
     * One record by index.
     *
     * @param int $width Family width.
     * @param int $index Record index.
     * @param int $size  Record size in bytes.
     * @return array{0: string, 1: string, 2: int}|null
     */
    private function read( int $width, int $index, int $size ): ?array {
        $handle = $this->handle( $width );
        if ( false === $handle || 0 !== fseek( $handle, $index * $size ) ) {
            return null;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- binary search over a local data file; no WordPress filesystem API exists for seeking reads.
        $raw = fread( $handle, $size );
        if ( false === $raw || strlen( $raw ) !== $size ) {
            return null;
        }

        $label = unpack( 'n', substr( $raw, 2 * $width, 2 ) );

        return array(
            substr( $raw, 0, $width ),
            substr( $raw, $width, $width ),
            false === $label ? 0 : (int) $label[1],
        );
    }

    /**
     * The open handle of one family's record file.
     *
     * @param int $width Family width.
     * @return resource|false
     */
    private function handle( int $width ) {
        if ( array_key_exists( $width, $this->handles ) ) {
            return $this->handles[ $width ];
        }

        $meta = $this->meta();
        $file = (string) ( $meta['files'][ 4 === $width ? 'v4' : 'v6' ] ?? '' );
        $path = (string) ( $meta['dir'] ?? '' ) . '/' . $file;

        $this->handles[ $width ] = '' !== $file && is_readable( $path )
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- read-only access to a local data file for the binary search.
            ? fopen( $path, 'rb' )
            : false;

        return $this->handles[ $width ];
    }

    /**
     * Closes this table's handles.
     *
     * @return void
     */
    private function close(): void {
        foreach ( $this->handles as $handle ) {
            if ( false !== $handle ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the read handle opened above.
                fclose( $handle );
            }
        }
        $this->handles = array();
    }
}
