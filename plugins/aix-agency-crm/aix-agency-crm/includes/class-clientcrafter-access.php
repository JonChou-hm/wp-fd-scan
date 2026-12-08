<?php
/**
 * Per-record access checks shared by every REST route and bulk operation.
 *
 * Companies, people and deals are the protected record types. The
 * `clientcrafter_user_can_view_record` filter (see
 * ClientCrafter_Capabilities::current_user_can_view_record) decides whether the
 * current user may see one record. Notes and tasks are never protected on
 * their own: they inherit the access of the records they belong to.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Helpers that apply the per-record view check to collections and bulk writes.
 */
class ClientCrafter_Access {

    /** Rows read per query while scanning a collection for visible rows. */
    private const SCAN_CHUNK = 500;

    /**
     * Record types protected by the per-record filter, by singular and plural name.
     *
     * @return array<string, string>
     */
    private static function table_map() {
        return array(
            'company'   => 'companies',
            'companies' => 'companies',
            'person'    => 'people',
            'people'    => 'people',
            'deal'      => 'deals',
            'deals'     => 'deals',
        );
    }

    /**
     * Whether a per-record filter is registered. When none is, every viewer
     * of the CRM sees every record and collections skip the per-row scan.
     *
     * @return bool
     */
    public static function is_restricted_mode() {
        return (bool) has_filter( 'clientcrafter_user_can_view_record' );
    }

    /**
     * Whether a table holds records the per-record filter can restrict, or
     * rows that inherit their access from such records.
     *
     * @param string $table Table short name.
     * @return bool
     */
    public static function is_access_controlled( $table ) {
        return in_array( $table, array( 'companies', 'people', 'deals', 'notes', 'tasks', 'activities' ), true );
    }

    /**
     * View check for one record reference. Unlike
     * ClientCrafter_Capabilities::current_user_can_view_record() this does not
     * require the record to exist, so rows that point at a deleted record keep
     * working for users who could see any record.
     *
     * @param string $type Record type: company, person, deal (or the plural table name).
     * @param int    $id   Record ID.
     * @return bool
     */
    public static function can_view_ref( $type, $id ) {
        $id = absint( $id );
        if ( $id < 1 || ! ClientCrafter_Capabilities::current_user_can( ClientCrafter_Capabilities::VIEW_RECORDS ) ) {
            return false;
        }
        $map  = self::table_map();
        $type = sanitize_key( (string) $type );
        if ( ! isset( $map[ $type ] ) ) {
            return false;
        }
        return (bool) apply_filters( 'clientcrafter_user_can_view_record', true, $map[ $type ], $id, get_current_user_id() );
    }

    /**
     * Whether the user may view every record in a list of references.
     *
     * @param array<int, array{0: string, 1: int}> $refs Pairs of table name and record ID.
     * @return bool
     */
    public static function can_view_refs( array $refs ) {
        foreach ( $refs as $ref ) {
            if ( ! self::can_view_ref( $ref[0], $ref[1] ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * Records a row of any CRM table belongs to, as table/ID pairs.
     *
     * - companies, people, deals: the record itself.
     * - tasks: the company, person and deal it is attached to.
     * - notes and activities: the record named by entity_type/entity_id. A note
     *   or activity on a task or on another note inherits that row's records.
     *
     * @param string                    $table Table short name.
     * @param array<string, mixed>|object $row   Database row or formatted row.
     * @param int                       $depth Recursion guard for notes on notes.
     * @return array<int, array{0: string, 1: int}>
     */
    public static function refs_for_row( $table, $row, $depth = 0 ) {
        $row  = (array) $row;
        $refs = array();
        if ( in_array( $table, array( 'companies', 'people', 'deals' ), true ) ) {
            if ( isset( $row['id'] ) && (int) $row['id'] > 0 ) {
                $refs[] = array( $table, (int) $row['id'] );
            }
            return $refs;
        }
        if ( 'tasks' === $table ) {
            return self::linked_refs( 'tasks', $row );
        }
        if ( 'notes' === $table || 'activities' === $table ) {
            $type = isset( $row['entity_type'] ) ? sanitize_key( (string) $row['entity_type'] ) : '';
            $id   = isset( $row['entity_id'] ) ? absint( $row['entity_id'] ) : 0;
            if ( $id < 1 ) {
                return $refs;
            }
            $map = self::table_map();
            if ( isset( $map[ $type ] ) ) {
                $refs[] = array( $map[ $type ], $id );
            } elseif ( ( 'task' === $type || 'note' === $type ) && $depth < 3 ) {
                $parent_table = 'task' === $type ? 'tasks' : 'notes';
                $parent       = self::fetch_row( $parent_table, $id );
                if ( $parent ) {
                    $refs = self::refs_for_row( $parent_table, $parent, $depth + 1 );
                }
            }
        }
        return $refs;
    }

    /**
     * Records a row points at when it is written, as table/ID pairs. A user
     * may only link a row to records they can view.
     *
     * - people: company_id. deals: company_id and person_id.
     * - tasks: company_id, person_id and deal_id.
     * - notes: the record named by entity_type/entity_id.
     *
     * @param string               $table Table short name.
     * @param array<string, mixed> $row   Values being written.
     * @return array<int, array{0: string, 1: int}>
     */
    public static function linked_refs( $table, array $row ) {
        $refs   = array();
        $fields = array(
            'people' => array( 'company_id' => 'companies' ),
            'deals'  => array(
                'company_id' => 'companies',
                'person_id'  => 'people',
            ),
            'tasks'  => array(
                'company_id' => 'companies',
                'person_id'  => 'people',
                'deal_id'    => 'deals',
            ),
        );
        if ( isset( $fields[ $table ] ) ) {
            foreach ( $fields[ $table ] as $column => $target ) {
                if ( isset( $row[ $column ] ) && absint( $row[ $column ] ) > 0 ) {
                    $refs[] = array( $target, absint( $row[ $column ] ) );
                }
            }
        } elseif ( 'notes' === $table ) {
            $refs = self::refs_for_row( 'notes', $row );
        }
        return $refs;
    }

    /**
     * Whether the current user may access one row of an access-controlled table.
     *
     * @param string                      $table Table short name.
     * @param array<string, mixed>|object $row   Row.
     * @return bool
     */
    public static function can_access_row( $table, $row ) {
        return self::can_view_refs( self::refs_for_row( $table, $row ) );
    }

    /**
     * Load one row as an array, or null when it does not exist.
     *
     * @param string $table Table short name.
     * @param int    $id    Row ID.
     * @return array<string, mixed>|null
     */
    public static function fetch_row( $table, $id ) {
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ClientCrafter_Db::table( $table ), absint( $id ) ), ARRAY_A );
        return is_array( $row ) ? $row : null;
    }

    /**
     * Drop the IDs of records the current user may not view.
     *
     * @param string $table Companies, people or deals.
     * @param int[]  $ids   Record IDs.
     * @return int[]
     */
    public static function filter_ids( $table, array $ids ) {
        $out = array();
        foreach ( $ids as $id ) {
            if ( self::can_view_ref( $table, (int) $id ) ) {
                $out[] = (int) $id;
            }
        }
        return $out;
    }

    /**
     * Read a collection in chunks and keep only rows the user may access.
     *
     * Returns the total number of accessible rows and the slice of them that
     * falls inside offset/limit, so pagination and totals stay correct.
     *
     * @param callable(int, int): array<int, object> $fetch     Runs the prepared SELECT for one chunk: receives a row limit and an offset into the full result.
     * @param callable(object): bool                 $accept    Receives each row; true keeps it.
     * @param int                                    $offset    Rows of the accessible set to skip.
     * @param int                                    $limit     Rows of the accessible set to return.
     * @param bool                                   $count_all Keep scanning after the page is full to count every accessible row.
     * @return array{rows: array<int, object>, total: int}
     */
    public static function scan( callable $fetch, callable $accept, $offset, $limit, $count_all = true ) {
        $offset = max( 0, (int) $offset );
        $limit  = max( 0, (int) $limit );
        $kept   = array();
        $total  = 0;
        $cursor = 0;
        do {
            $rows = call_user_func( $fetch, self::SCAN_CHUNK, $cursor );
            $rows = is_array( $rows ) ? $rows : array();
            foreach ( $rows as $row ) {
                if ( ! call_user_func( $accept, $row ) ) {
                    continue;
                }
                if ( $total >= $offset && count( $kept ) < $limit ) {
                    $kept[] = $row;
                }
                ++$total;
            }
            $cursor += self::SCAN_CHUNK;
            if ( ! $count_all && count( $kept ) >= $limit ) {
                break;
            }
        } while ( count( $rows ) === self::SCAN_CHUNK );

        return array(
            'rows'  => $kept,
            'total' => $total,
        );
    }
}
