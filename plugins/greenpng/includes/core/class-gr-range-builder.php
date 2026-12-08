<?php
/**
 * Labeled range builder for the IP lists: takes possibly overlapping
 * CIDRs and address ranges, each carrying a label and a priority, and
 * produces the disjoint, sorted segments Gr_Range_Table searches.
 * Where ranges overlap, the lowest priority number wins, so an
 * official provider list outranks a range derived from ASN data.
 *
 * Addresses travel as big-endian binary strings (4 bytes for IPv4,
 * 16 for IPv6): equal-length binary strings compare in address order
 * under strcmp, which keeps one code path for both families and
 * avoids integer width problems on 32-bit PHP.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Collects labeled ranges and resolves them into disjoint segments.
 */
final class Gr_Range_Builder {

    /** Priority multiplier: the heap key is priority * SLOT + range index. */
    private const SLOT = 16777216;

    /**
     * Label payloads, by index.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $labels = array();

    /**
     * Label index by its canonical JSON, so equal payloads share one slot.
     *
     * @var array<string, int>
     */
    private array $label_index = array();

    /**
     * Sweep events per family width: position . type byte . range index.
     *
     * @var array<int, array<int, string>>
     */
    private array $events = array(
        4  => array(),
        16 => array(),
    );

    /**
     * Priority of each range, by range index.
     *
     * @var array<int, int>
     */
    private array $priority = array();

    /**
     * Label index of each range, by range index.
     *
     * @var array<int, int>
     */
    private array $range_label = array();

    /**
     * Interns one label payload and returns its index.
     *
     * @param array<string, mixed> $label Label payload (id, name, category, source, ...).
     * @return int
     */
    public function label( array $label ): int {
        ksort( $label );
        $key = (string) wp_json_encode( $label );

        if ( ! isset( $this->label_index[ $key ] ) ) {
            $this->label_index[ $key ] = count( $this->labels );
            $this->labels[]            = $label;
        }

        return $this->label_index[ $key ];
    }

    /**
     * Every interned label, by index.
     *
     * @return array<int, array<string, mixed>>
     */
    public function labels(): array {
        return $this->labels;
    }

    /**
     * Adds one CIDR or bare address.
     *
     * @param string $cidr     CIDR or address text.
     * @param int    $label    Label index from label().
     * @param int    $priority Lower wins on overlap.
     * @return bool False when the text is not a valid CIDR or address.
     */
    public function add_cidr( string $cidr, int $label, int $priority ): bool {
        $bounds = self::cidr_bounds( $cidr );
        if ( null === $bounds ) {
            return false;
        }

        $this->add_bounds( $bounds[0], $bounds[1], $label, $priority );

        return true;
    }

    /**
     * Adds one inclusive first-to-last address range.
     *
     * @param string $first    First address text.
     * @param string $last     Last address text.
     * @param int    $label    Label index from label().
     * @param int    $priority Lower wins on overlap.
     * @return bool False when either end is invalid, the families differ, or the range is reversed.
     */
    public function add_range( string $first, string $last, int $label, int $priority ): bool {
        $start = self::to_binary( $first );
        $end   = self::to_binary( $last );

        if ( null === $start || null === $end || strlen( $start ) !== strlen( $end ) || strcmp( $start, $end ) > 0 ) {
            return false;
        }

        $this->add_bounds( $start, $end, $label, $priority );

        return true;
    }

    /**
     * Adds one range by its binary bounds.
     *
     * @param string $start    Binary first address.
     * @param string $end      Binary last address, same width.
     * @param int    $label    Label index from label().
     * @param int    $priority Lower wins on overlap.
     * @return void
     */
    public function add_bounds( string $start, string $end, int $label, int $priority ): void {
        $width = strlen( $start );
        if ( ( 4 !== $width && 16 !== $width ) || strlen( $end ) !== $width ) {
            return;
        }

        $index = count( $this->priority );
        if ( $index >= self::SLOT ) {
            return;
        }

        $this->priority[ $index ]    = max( 0, $priority );
        $this->range_label[ $index ] = $label;

        $packed                   = pack( 'N', $index );
        $this->events[ $width ][] = $start . "\x01" . $packed;

        $after = self::increment( $end );
        if ( null !== $after ) {
            $this->events[ $width ][] = $after . "\x00" . $packed;
        }
    }

    /**
     * Number of ranges added so far.
     *
     * @return int
     */
    public function count(): int {
        return count( $this->priority );
    }

    /**
     * Resolves one family into disjoint, sorted segments. Adjacent
     * segments with the same label are folded into one.
     *
     * @param int $width 4 for IPv4, 16 for IPv6.
     * @return array<int, array{0: string, 1: string, 2: int}> Binary start, binary end, label index.
     */
    public function segments( int $width ): array {
        $events = $this->events[ $width ] ?? array();
        if ( array() === $events ) {
            return array();
        }

        sort( $events, SORT_STRING );

        $heap     = new \SplMinHeap();
        $removed  = array();
        $segments = array();
        $total    = count( $events );
        $cursor   = 0;

        while ( $cursor < $total ) {
            $position = substr( $events[ $cursor ], 0, $width );

            while ( $cursor < $total && 0 === strncmp( $events[ $cursor ], $position, $width ) ) {
                $unpacked = unpack( 'N', substr( $events[ $cursor ], $width + 1, 4 ) );
                $index    = false === $unpacked ? 0 : (int) $unpacked[1];

                if ( "\x01" === $events[ $cursor ][ $width ] ) {
                    $heap->insert( $this->priority[ $index ] * self::SLOT + $index );
                } else {
                    $removed[ $index ] = true;
                }
                ++$cursor;
            }

            while ( ! $heap->isEmpty() && isset( $removed[ $heap->top() % self::SLOT ] ) ) {
                $heap->extract();
            }

            if ( $heap->isEmpty() ) {
                continue;
            }

            $label = $this->range_label[ $heap->top() % self::SLOT ];
            $end   = $cursor < $total
                ? self::decrement( substr( $events[ $cursor ], 0, $width ) )
                : str_repeat( "\xFF", $width );

            $last = count( $segments ) - 1;
            if ( $last >= 0 && $segments[ $last ][2] === $label && self::increment( $segments[ $last ][1] ) === $position ) {
                $segments[ $last ][1] = (string) $end;
                continue;
            }

            $segments[] = array( $position, (string) $end, $label );
        }

        return $segments;
    }

    /**
     * Binary form of one address, or null when it is not one.
     *
     * @param string $ip Address text.
     * @return string|null
     */
    public static function to_binary( string $ip ): ?string {
        $ip = trim( $ip );
        if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
            return null;
        }

        $bin = inet_pton( $ip );

        return false === $bin ? null : $bin;
    }

    /**
     * Binary first and last address of one CIDR or bare address.
     *
     * @param string $cidr CIDR or address text.
     * @return array{0: string, 1: string}|null
     */
    public static function cidr_bounds( string $cidr ): ?array {
        $cidr  = trim( $cidr );
        $slash = strpos( $cidr, '/' );
        $net   = false === $slash ? $cidr : substr( $cidr, 0, $slash );

        $bin = self::to_binary( $net );
        if ( null === $bin ) {
            return null;
        }

        $bits = strlen( $bin ) * 8;
        if ( false === $slash ) {
            $prefix = $bits;
        } else {
            $digits = substr( $cidr, $slash + 1 );
            if ( '' === $digits || ! ctype_digit( $digits ) || (int) $digits > $bits ) {
                return null;
            }
            $prefix = (int) $digits;
        }

        $start = $bin;
        $end   = $bin;
        $width = strlen( $bin );
        for ( $byte = 0; $byte < $width; $byte++ ) {
            $keep = max( 0, min( 8, $prefix - $byte * 8 ) );
            $mask = ( 0xFF << ( 8 - $keep ) ) & 0xFF;

            $start[ $byte ] = chr( ord( $bin[ $byte ] ) & $mask );
            $end[ $byte ]   = chr( ord( $bin[ $byte ] ) | ( ~$mask & 0xFF ) );
        }

        return array( $start, $end );
    }

    /**
     * Binary address plus one, or null past the top of the family.
     *
     * @param string $bin Binary address.
     * @return string|null
     */
    public static function increment( string $bin ): ?string {
        for ( $i = strlen( $bin ) - 1; $i >= 0; $i-- ) {
            $value = ord( $bin[ $i ] ) + 1;
            if ( $value <= 0xFF ) {
                $bin[ $i ] = chr( $value );

                return $bin;
            }
            $bin[ $i ] = "\x00";
        }

        return null;
    }

    /**
     * Binary address minus one; the event list never asks below zero.
     *
     * @param string $bin Binary address.
     * @return string
     */
    public static function decrement( string $bin ): string {
        for ( $i = strlen( $bin ) - 1; $i >= 0; $i-- ) {
            $value = ord( $bin[ $i ] ) - 1;
            if ( $value >= 0 ) {
                $bin[ $i ] = chr( $value );

                return $bin;
            }
            $bin[ $i ] = "\xFF";
        }

        return $bin;
    }
}
