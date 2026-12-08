<?php
/**
 * Dynamic query construction.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Data;

use InvalidArgumentException;
use wpdb;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin tables have no core API, and queue state must not be served from a cache.

/**
 * Builds a parameterised SELECT or DELETE and prepares it exactly once.
 *
 * The invariant this class exists to enforce:
 *
 * > No SQL string ever contains a value that did not arrive through a placeholder.
 *
 * List screens are where that invariant usually dies. A status filter, a search box
 * and a sort column arrive as request parameters, someone concatenates the easy one,
 * and the plugin has an injection. So there is exactly one place in this codebase
 * where a query is assembled from parts, and this is it.
 *
 * How the guarantees work:
 *
 * - **Values** never touch the SQL. They accumulate in an ordered argument list, and
 *   the placeholder for each is chosen from {@see ColumnFormats}, so an integer
 *   column gets `%d` rather than a quoted string.
 * - **Identifiers** are placed with the `%i` placeholder, available since WordPress
 *   6.2 and below our 6.4 floor, *and* validated against `ColumnFormats`, which is
 *   the single source of truth for what columns exist. Two allowlists that can
 *   disagree are one allowlist and one work of fiction, so this class imports that
 *   one rather than keeping its own.
 * - **Sort direction** is never interpolated: it resolves to one of two literals.
 *
 * Unknown columns are treated differently depending on which way the mistake fails:
 *
 * - {@see self::where()} throws. Dropping a condition would *widen* the result set,
 *   and silently returning every row is the worse outcome. Only our own code calls
 *   it, always with a column constant, so a throw here is a programming error caught
 *   by tests rather than anything a visitor can trigger.
 * - {@see self::order_by()} falls back to the default column. Sort order can arrive
 *   from a request parameter, and an unrecognised sort is not a reason to hand a
 *   visitor a fatal error.
 */
final class QueryBuilder {

	/**
	 * Ascending sort.
	 */
	public const ASC = 'ASC';

	/**
	 * Descending sort.
	 */
	public const DESC = 'DESC';

	/**
	 * Unprefixed table name.
	 *
	 * @var string
	 */
	private $table;

	/**
	 * WHERE fragments, already containing their placeholders.
	 *
	 * @var array<int, string>
	 */
	private $conditions = array();

	/**
	 * Ordered values for the WHERE fragments.
	 *
	 * @var array<int, mixed>
	 */
	private $values = array();

	/**
	 * Column to sort by, or null for the table's own order.
	 *
	 * @var string|null
	 */
	private $order_by = null;

	/**
	 * Sort direction, always one of the class constants.
	 *
	 * @var string
	 */
	private $order = self::ASC;

	/**
	 * Maximum rows to return, or null for no limit.
	 *
	 * @var int|null
	 */
	private $limit = null;

	/**
	 * Rows to skip.
	 *
	 * @var int
	 */
	private $offset = 0;

	/**
	 * Constructor.
	 *
	 * @param string $table Unprefixed table name, a Schema::TABLE_* constant.
	 */
	private function __construct( string $table ) {
		$this->table = $table;
	}

	/**
	 * Start a query against a table.
	 *
	 * @param string $table Unprefixed table name, a Schema::TABLE_* constant.
	 * @return self
	 */
	public static function from( string $table ): self {
		return new self( $table );
	}

	/**
	 * Add a comparison against a column.
	 *
	 * @param string $column   Column name, validated against the table's allowlist.
	 * @param mixed  $value    Value to compare, bound as a placeholder.
	 * @param string $operator One of `=`, `!=`, `<`, `<=`, `>`, `>=`.
	 * @return self
	 *
	 * @throws InvalidArgumentException If the column or operator is not allowlisted.
	 */
	public function where( string $column, $value, string $operator = '=' ): self {
		$this->assert_column( $column );

		if ( ! in_array( $operator, array( '=', '!=', '<', '<=', '>', '>=' ), true ) ) {
			throw new InvalidArgumentException( 'Unsupported comparison operator.' );
		}

		$this->conditions[] = '%i ' . $operator . ' ' . ColumnFormats::placeholder( $this->table, $column );
		$this->values[]     = $column;
		$this->values[]     = $value;

		return $this;
	}

	/**
	 * Add an IN comparison.
	 *
	 * The placeholder list is generated from the value count, so the values
	 * themselves never reach the SQL. An empty list produces a condition that matches
	 * nothing, which is the correct reading of "in an empty set" and avoids the
	 * syntax error that `IN ()` would be.
	 *
	 * @param string            $column Column name.
	 * @param array<int, mixed> $values Values to match.
	 * @return self
	 *
	 * @throws InvalidArgumentException If the column is not allowlisted.
	 */
	public function where_in( string $column, array $values ): self {
		$this->assert_column( $column );

		if ( array() === $values ) {
			$this->conditions[] = '1 = 0';

			return $this;
		}

		$placeholder  = ColumnFormats::placeholder( $this->table, $column );
		$placeholders = implode( ', ', array_fill( 0, count( $values ), $placeholder ) );

		$this->conditions[] = '%i IN ( ' . $placeholders . ' )';
		$this->values[]     = $column;

		foreach ( $values as $value ) {
			$this->values[] = $value;
		}

		return $this;
	}

	/**
	 * Add an IS NULL or IS NOT NULL condition.
	 *
	 * @param string $column  Column name.
	 * @param bool   $is_null True for IS NULL, false for IS NOT NULL.
	 * @return self
	 *
	 * @throws InvalidArgumentException If the column is not allowlisted.
	 */
	public function where_null( string $column, bool $is_null = true ): self {
		$this->assert_column( $column );

		$this->conditions[] = $is_null ? '%i IS NULL' : '%i IS NOT NULL';
		$this->values[]     = $column;

		return $this;
	}

	/**
	 * Sort the result.
	 *
	 * An unrecognised column falls back to the given default rather than throwing,
	 * because a sort column can arrive from a request parameter.
	 *
	 * @param string|null $column    Column to sort by, possibly untrusted.
	 * @param string      $direction ASC or DESC; anything else becomes ASC.
	 * @param string      $fallback  Column used when $column is not allowlisted.
	 * @return self
	 */
	public function order_by( ?string $column, string $direction = self::ASC, string $fallback = 'id' ): self {
		$resolved = null !== $column && ColumnFormats::is_known( $this->table, $column ) ? $column : $fallback;

		$this->order_by = ColumnFormats::is_known( $this->table, $resolved ) ? $resolved : null;
		$this->order    = self::DESC === strtoupper( $direction ) ? self::DESC : self::ASC;

		return $this;
	}

	/**
	 * Limit the number of rows returned.
	 *
	 * @param int $limit Maximum rows. Values below 1 remove the limit.
	 * @return self
	 */
	public function limit( int $limit ): self {
		$this->limit = $limit > 0 ? $limit : null;

		return $this;
	}

	/**
	 * Skip rows.
	 *
	 * @param int $offset Rows to skip. Negative values are treated as zero.
	 * @return self
	 */
	public function offset( int $offset ): self {
		$this->offset = max( 0, $offset );

		return $this;
	}

	/**
	 * The SELECT statement, with placeholders and no values.
	 *
	 * Exposed so tests can assert that no supplied value ever appears in the SQL.
	 *
	 * @param string $select Column list, or `*`. Not caller-supplied.
	 * @return string
	 */
	public function to_sql( string $select = '*' ): string {
		$sql = 'SELECT ' . $select . ' FROM %i';

		if ( array() !== $this->conditions ) {
			$sql .= ' WHERE ' . implode( ' AND ', $this->conditions );
		}

		if ( null !== $this->order_by ) {
			$sql .= ' ORDER BY %i ' . $this->order;
		}

		if ( null !== $this->limit ) {
			$sql .= ' LIMIT %d';
		}

		if ( $this->offset > 0 ) {
			$sql .= ' OFFSET %d';
		}

		return $sql;
	}

	/**
	 * The DELETE statement, with placeholders and no values.
	 *
	 * @return string
	 */
	public function to_delete_sql(): string {
		$sql = 'DELETE FROM %i';

		if ( array() !== $this->conditions ) {
			$sql .= ' WHERE ' . implode( ' AND ', $this->conditions );
		}

		if ( null !== $this->limit ) {
			$sql .= ' LIMIT %d';
		}

		return $sql;
	}

	/**
	 * Ordered arguments matching the placeholders in the statement.
	 *
	 * @param bool $with_offset Whether the statement includes an OFFSET placeholder.
	 * @return array<int, mixed>
	 */
	public function args( bool $with_offset = true ): array {
		$args = array( Schema::table( $this->table ) );

		foreach ( $this->values as $value ) {
			$args[] = $value;
		}

		if ( null !== $this->order_by ) {
			$args[] = $this->order_by;
		}

		if ( null !== $this->limit ) {
			$args[] = $this->limit;
		}

		if ( $with_offset && $this->offset > 0 ) {
			$args[] = $this->offset;
		}

		return $args;
	}

	/**
	 * Run the query and return rows as associative arrays.
	 *
	 * @param wpdb   $wpdb   Database handle.
	 * @param string $select Column list, or `*`. Not caller-supplied.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_rows( wpdb $wpdb, string $select = '*' ): array {
		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsFound, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The statement is assembled from placeholders only; every value and identifier reaches prepare() as an argument. This is the single audited construction site for dynamic SQL, which is why the sniff cannot see the placeholders from here.
			$wpdb->prepare( $this->to_sql( $select ), $this->args() ),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$normalised = array();

		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				/** @var array<string, mixed> $row */
				$normalised[] = $row;
			}
		}

		return $normalised;
	}

	/**
	 * Run the query and return the first column of every row.
	 *
	 * @param wpdb   $wpdb   Database handle.
	 * @param string $column Column to select, validated against the allowlist.
	 * @return array<int, string>
	 *
	 * @throws InvalidArgumentException If the column is not allowlisted.
	 */
	public function get_column( wpdb $wpdb, string $column ): array {
		$this->assert_column( $column );

		$sql  = $this->to_sql( '%i' );
		$args = $this->args();

		// The selected identifier precedes the table in the statement.
		array_unshift( $args, $column );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsFound, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- See get_rows(): placeholders only, values passed as arguments.
		$values = $wpdb->get_col( $wpdb->prepare( $sql, $args ) );

		return array_map( 'strval', $values );
	}

	/**
	 * Count the matching rows.
	 *
	 * @param wpdb $wpdb Database handle.
	 * @return int
	 */
	public function count( wpdb $wpdb ): int {
		$this->order_by = null;
		$this->limit    = null;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsFound, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- See get_rows(): placeholders only, values passed as arguments.
		$total = $wpdb->get_var( $wpdb->prepare( $this->to_sql( 'COUNT(*)' ), $this->args( false ) ) );

		return is_numeric( $total ) ? (int) $total : 0;
	}

	/**
	 * Delete the matching rows.
	 *
	 * @param wpdb $wpdb Database handle.
	 * @return int Rows deleted.
	 */
	public function delete( wpdb $wpdb ): int {
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsFound, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- See get_rows(): placeholders only, values passed as arguments.
		$deleted = $wpdb->query( $wpdb->prepare( $this->to_delete_sql(), $this->args( false ) ) );

		return is_numeric( $deleted ) ? (int) $deleted : 0;
	}

	/**
	 * Reject a column that is not writable on this table.
	 *
	 * @param string $column Column name.
	 * @return void
	 *
	 * @throws InvalidArgumentException If the column is unknown.
	 */
	private function assert_column( string $column ): void {
		if ( ! ColumnFormats::is_known( $this->table, $column ) ) {
			throw new InvalidArgumentException( 'Unknown column for this table.' );
		}
	}
}
