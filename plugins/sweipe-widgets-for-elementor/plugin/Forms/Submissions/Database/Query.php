<?php
/**
 * Database Query Builder
 *
 * Fluent query builder for form submissions.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Submissions\Database;

// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- every query in this class names the two plugin tables through $wpdb->prefix, builds its IN () placeholder list from count(), and passes user values only through $wpdb->prepare().

/**
 * Class Query
 *
 * Query builder for form submissions.
 */
class Query {

	/**
	 * WordPress database instance.
	 *
	 * @var \wpdb
	 */
	private \wpdb $wpdb;

	/**
	 * Submissions table name.
	 *
	 * @var string
	 */
	private string $submissions_table;

	/**
	 * Values table name.
	 *
	 * @var string
	 */
	private string $values_table;

	/**
	 * WHERE clauses.
	 *
	 * @var array
	 */
	private array $where = array();

	/**
	 * ORDER BY clause.
	 *
	 * @var string
	 */
	private string $order_by = 'created_at';

	/**
	 * ORDER direction.
	 *
	 * @var string
	 */
	private string $order = 'DESC';

	/**
	 * LIMIT clause.
	 *
	 * @var int|null
	 */
	private ?int $limit = null;

	/**
	 * OFFSET clause.
	 *
	 * @var int
	 */
	private int $offset = 0;

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;

		$this->wpdb              = $wpdb;
		$this->submissions_table = Migration::get_submissions_table();
		$this->values_table      = Migration::get_values_table();
	}

	/**
	 * Filter by form ID.
	 *
	 * @param string $form_id Form ID.
	 * @return self
	 */
	public function form( string $form_id ): self {
		$this->where[] = $this->wpdb->prepare( 'form_id = %s', $form_id );
		return $this;
	}

	/**
	 * Filter by post ID.
	 *
	 * @param int $post_id Post ID.
	 * @return self
	 */
	public function post( int $post_id ): self {
		$this->where[] = $this->wpdb->prepare( 'post_id = %d', $post_id );
		return $this;
	}

	/**
	 * Filter by status.
	 *
	 * @param string $status Status.
	 * @return self
	 */
	public function status( string $status ): self {
		$this->where[] = $this->wpdb->prepare( 'status = %s', $status );
		return $this;
	}

	/**
	 * Filter by date range.
	 *
	 * @param string      $from Start date (Y-m-d).
	 * @param string|null $to   End date (Y-m-d).
	 * @return self
	 */
	public function date_range( string $from, ?string $to = null ): self {
		if ( $to ) {
			$this->where[] = $this->wpdb->prepare(
				'DATE(created_at) BETWEEN %s AND %s',
				$from,
				$to
			);
		} else {
			$this->where[] = $this->wpdb->prepare( 'DATE(created_at) = %s', $from );
		}
		return $this;
	}

	/**
	 * Filter by created after date.
	 *
	 * @param string $date Date (Y-m-d H:i:s).
	 * @return self
	 */
	public function after( string $date ): self {
		$this->where[] = $this->wpdb->prepare( 'created_at > %s', $date );
		return $this;
	}

	/**
	 * Filter by created before date.
	 *
	 * @param string $date Date (Y-m-d H:i:s).
	 * @return self
	 */
	public function before( string $date ): self {
		$this->where[] = $this->wpdb->prepare( 'created_at < %s', $date );
		return $this;
	}

	/**
	 * Search in field values.
	 *
	 * @param string $search Search term.
	 * @return self
	 */
	public function search( string $search ): self {
		$like          = '%' . $this->wpdb->esc_like( $search ) . '%';
		$this->where[] = $this->wpdb->prepare(
			"id IN (SELECT submission_id FROM {$this->values_table} WHERE value LIKE %s)",
			$like
		);
		return $this;
	}

	/**
	 * Set order by.
	 *
	 * @param string $column    Column name.
	 * @param string $direction Direction (ASC/DESC).
	 * @return self
	 */
	public function order_by( string $column, string $direction = 'DESC' ): self {
		$allowed_columns = array( 'id', 'form_id', 'form_name', 'status', 'created_at' );

		if ( in_array( $column, $allowed_columns, true ) ) {
			$this->order_by = $column;
			$this->order    = in_array( strtoupper( $direction ), array( 'ASC', 'DESC' ), true )
				? strtoupper( $direction )
				: 'DESC';
		}

		return $this;
	}

	/**
	 * Set limit.
	 *
	 * @param int $limit Limit.
	 * @return self
	 */
	public function limit( int $limit ): self {
		$this->limit = max( 1, $limit );
		return $this;
	}

	/**
	 * Set offset.
	 *
	 * @param int $offset Offset.
	 * @return self
	 */
	public function offset( int $offset ): self {
		$this->offset = max( 0, $offset );
		return $this;
	}

	/**
	 * Paginate results.
	 *
	 * @param int $page     Page number (1-based).
	 * @param int $per_page Items per page.
	 * @return self
	 */
	public function paginate( int $page, int $per_page = 20 ): self {
		$page          = max( 1, $page );
		$this->limit   = max( 1, $per_page );
		$this->offset  = ( $page - 1 ) * $this->limit;
		return $this;
	}

	/**
	 * Get all submissions.
	 *
	 * @return array
	 */
	public function get(): array {
		$sql = "SELECT * FROM {$this->submissions_table}";

		if ( ! empty( $this->where ) ) {
			$sql .= ' WHERE ' . implode( ' AND ', $this->where );
		}

		$sql .= " ORDER BY {$this->order_by} {$this->order}";

		if ( null !== $this->limit ) {
			$sql .= $this->wpdb->prepare( ' LIMIT %d OFFSET %d', $this->limit, $this->offset );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $this->wpdb->get_results( $sql, ARRAY_A ) ?: array();
	}

	/**
	 * Get single submission by ID.
	 *
	 * @param int $id Submission ID.
	 * @return array|null
	 */
	public function find( int $id ): ?array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$submission = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"SELECT * FROM {$this->submissions_table} WHERE id = %d",
				$id
			),
			ARRAY_A
		);

		return $submission ?: null;
	}

	/**
	 * Get submission with field values.
	 *
	 * @param int $id Submission ID.
	 * @return array|null
	 */
	public function find_with_values( int $id ): ?array {
		$submission = $this->find( $id );

		if ( ! $submission ) {
			return null;
		}

		$submission['values'] = $this->get_values( $id );

		return $submission;
	}

	/**
	 * Get field values for submission.
	 *
	 * @param int $submission_id Submission ID.
	 * @return array
	 */
	public function get_values( int $submission_id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM {$this->values_table} WHERE submission_id = %d ORDER BY id ASC",
				$submission_id
			),
			ARRAY_A
		) ?: array();
	}

	/**
	 * Count submissions.
	 *
	 * @return int
	 */
	public function count(): int {
		$sql = "SELECT COUNT(*) FROM {$this->submissions_table}";

		if ( ! empty( $this->where ) ) {
			$sql .= ' WHERE ' . implode( ' AND ', $this->where );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $this->wpdb->get_var( $sql );
	}

	/**
	 * Insert submission.
	 *
	 * @param array $data    Submission data.
	 * @param array $values  Field values.
	 * @return int|false Submission ID or false on failure.
	 */
	public function insert( array $data, array $values = array() ) {
		$defaults = array(
			'form_id'        => '',
			'form_name'      => '',
			'post_id'        => 0,
			'user_id'        => null,
			'user_ip'        => '',
			'user_agent'     => '',
			'referrer'       => '',
			'page_url'       => '',
			'status'         => 'unread',
			'created_at'     => current_time( 'mysql' ),
			'created_at_gmt' => current_time( 'mysql', true ),
		);

		$data = wp_parse_args( $data, $defaults );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $this->wpdb->insert(
			$this->submissions_table,
			$data,
			array( '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return false;
		}

		$submission_id = $this->wpdb->insert_id;

		// Insert field values.
		foreach ( $values as $field_id => $field_data ) {
			$value = $field_data['value'] ?? '';

			// Serialize arrays for storage.
			if ( is_array( $value ) ) {
				$value = wp_json_encode( $value );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$this->wpdb->insert(
				$this->values_table,
				array(
					'submission_id' => $submission_id,
					'field_id'      => $field_id,
					'field_label'   => $field_data['label'] ?? '',
					'field_type'    => $field_data['type'] ?? 'text',
					'value'         => $value,
				),
				array( '%d', '%s', '%s', '%s', '%s' )
			);
		}

		return $submission_id;
	}

	/**
	 * Update submission.
	 *
	 * @param int   $id   Submission ID.
	 * @param array $data Data to update.
	 * @return bool
	 */
	public function update( int $id, array $data ): bool {
		$allowed = array( 'status' );
		$data    = array_intersect_key( $data, array_flip( $allowed ) );

		if ( empty( $data ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $this->wpdb->update(
			$this->submissions_table,
			$data,
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Delete submission.
	 *
	 * @param int $id Submission ID.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		// Values are deleted via CASCADE.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $this->wpdb->delete(
			$this->submissions_table,
			array( 'id' => $id ),
			array( '%d' )
		);

		return false !== $deleted;
	}

	/**
	 * Delete multiple submissions.
	 *
	 * @param array $ids Submission IDs.
	 * @return int Number of deleted rows.
	 */
	public function delete_many( array $ids ): int {
		if ( empty( $ids ) ) {
			return 0;
		}

		$ids         = array_map( 'absint', $ids );
		$ids         = array_filter( $ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$deleted = $this->wpdb->query(
			$this->wpdb->prepare(
				"DELETE FROM {$this->submissions_table} WHERE id IN ($placeholders)",
				$ids
			)
		);

		return (int) $deleted;
	}

	/**
	 * Mark submissions as read.
	 *
	 * @param array $ids Submission IDs.
	 * @return int Number of updated rows.
	 */
	public function mark_read( array $ids ): int {
		return $this->update_status( $ids, 'read' );
	}

	/**
	 * Mark submissions as unread.
	 *
	 * @param array $ids Submission IDs.
	 * @return int Number of updated rows.
	 */
	public function mark_unread( array $ids ): int {
		return $this->update_status( $ids, 'unread' );
	}

	/**
	 * Update status for multiple submissions.
	 *
	 * @param array  $ids    Submission IDs.
	 * @param string $status New status.
	 * @return int Number of updated rows.
	 */
	private function update_status( array $ids, string $status ): int {
		if ( empty( $ids ) ) {
			return 0;
		}

		$ids          = array_map( 'absint', $ids );
		$ids          = array_filter( $ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$updated = $this->wpdb->query(
			$this->wpdb->prepare(
				"UPDATE {$this->submissions_table} SET status = %s WHERE id IN ($placeholders)",
				array_merge( array( $status ), $ids )
			)
		);

		return (int) $updated;
	}

	/**
	 * Get unique form IDs with labels.
	 *
	 * @return array
	 */
	public function get_forms(): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $this->wpdb->get_results(
			"SELECT DISTINCT form_id, form_name FROM {$this->submissions_table} ORDER BY form_name ASC",
			ARRAY_A
		) ?: array();
	}

	/**
	 * Get submission counts by status.
	 *
	 * @return array
	 */
	public function get_status_counts(): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $this->wpdb->get_results(
			"SELECT status, COUNT(*) as count FROM {$this->submissions_table} GROUP BY status",
			ARRAY_A
		) ?: array();

		$counts = array(
			'all'    => 0,
			'unread' => 0,
			'read'   => 0,
		);

		foreach ( $results as $row ) {
			$counts[ $row['status'] ] = (int) $row['count'];
			$counts['all']           += (int) $row['count'];
		}

		return $counts;
	}

	/**
	 * Reset query builder.
	 *
	 * @return self
	 */
	public function reset(): self {
		$this->where    = array();
		$this->order_by = 'created_at';
		$this->order    = 'DESC';
		$this->limit    = null;
		$this->offset   = 0;

		return $this;
	}
}
