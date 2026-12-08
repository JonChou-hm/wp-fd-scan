<?php
namespace Attic\Admin;

use Attic\Scan\Finding;
use Attic\Support\Caps;

defined( 'ABSPATH' ) || exit;

final class FindingsTable extends \WP_List_Table {

	private int $scan_id = 0;

	public function __construct() {
		parent::__construct(
			[
				'singular' => 'finding',
				'plural'   => 'findings',
				'ajax'     => false,
			]
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only GET param selecting which scan to show.
		$this->scan_id = isset( $_GET['scan'] ) ? absint( wp_unslash( $_GET['scan'] ) ) : 0;

		if ( ! $this->scan_id ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; single-row lookup for default scan.
			$this->scan_id = (int) $wpdb->get_var(
				"SELECT id FROM {$wpdb->prefix}attic_scans WHERE status = 'done' ORDER BY id DESC LIMIT 1"
			);
		}
	}

	public function get_columns(): array {
		return [
			'cb'          => '<input type="checkbox" />',
			'target_key'  => __( 'Item', 'attic-safe-database-audit' ),
			'rule'        => __( 'Rule', 'attic-safe-database-audit' ),
			'size_bytes'  => __( 'Size', 'attic-safe-database-audit' ),
			'confidence'  => __( 'Confidence', 'attic-safe-database-audit' ),
			'attributed'  => __( 'Attribution', 'attic-safe-database-audit' ),
			'references'  => __( 'Code refs', 'attic-safe-database-audit' ),
			'evidence'    => __( 'Evidence', 'attic-safe-database-audit' ),
		];
	}

	public function get_bulk_actions(): array {
		return [
			'quarantine' => __( 'Quarantine selected', 'attic-safe-database-audit' ),
		];
	}

	protected function column_cb( $item ): string {
		return sprintf(
			'<input type="checkbox" name="finding_ids[]" value="%d" />',
			(int) $item->id
		);
	}

	protected function get_sortable_columns(): array {
		return [
			'target_key' => [ 'target_key', false ],
			'size_bytes' => [ 'size_bytes', true ],
			'confidence' => [ 'confidence', false ],
		];
	}

	public function prepare_items(): void {
		global $wpdb;

		$per_page = 50;
		$page     = $this->get_pagenum();

		// Read-only sort/filter params; whitelisted before touching SQL.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only GET params, no data mutation.
		$orderby_in = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		$orderby    = in_array( $orderby_in, [ 'target_key', 'size_bytes', 'confidence' ], true )
			? $orderby_in
			: 'size_bytes';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only GET params, no data mutation.
		$order = 'ASC' === strtoupper( sanitize_key( (string) ( $_GET['order'] ?? '' ) ) ) ? 'ASC' : 'DESC';

		if ( $this->scan_id ) {
			$count_sql = "SELECT COUNT(*) FROM {$wpdb->prefix}attic_findings WHERE state = %s AND scan_id = %d";
			$list_args = [ Finding::STATE_OPEN, $this->scan_id ];
		} else {
			$count_sql = "SELECT COUNT(*) FROM {$wpdb->prefix}attic_findings WHERE state = %s";
			$list_args = [ Finding::STATE_OPEN ];
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- ORDER BY fragment is whitelisted above; everything else static.
		$list_sql = "SELECT * FROM {$wpdb->prefix}attic_findings WHERE state = %s"
			. ( $this->scan_id ? ' AND scan_id = %d' : '' )
			. " ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- own tables; paginated unique data not cacheable; ORDER BY whitelisted.
		$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$list_args ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own tables; paginated data not cacheable; $list_sql built from static strings + whitelisted ORDER BY.
		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- ORDER BY fragment whitelisted above.
			$wpdb->prepare( $list_sql, ...array_merge( $list_args, [ $per_page, ( $page - 1 ) * $per_page ] ) )
		);

		$this->items = is_array( $rows ) ? $rows : [];

		$this->_column_headers = [ $this->get_columns(), [], $this->get_sortable_columns(), 'target_key' ];
		$this->set_pagination_args(
			[
				'total_items' => $total,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
			]
		);
	}

	/**
	 * The Item column. Most targets are self-describing names; meta rows are
	 * addressed by row id, which means nothing to a reader, so those get
	 * rendered from their evidence instead.
	 */
	protected function column_target_key( $item ): string {
		if ( Finding::TYPE_META !== $item->target_type ) {
			return '<code>' . esc_html( $item->target_key ) . '</code>';
		}

		$evidence = json_decode( (string) $item->evidence, true );
		$evidence = is_array( $evidence ) ? $evidence : [];

		$table    = (string) ( $evidence['meta_table'] ?? 'meta' );
		$meta_key = (string) ( $evidence['meta_key'] ?? '' );
		$parent   = (int) ( $evidence['parent_fk'] ?? 0 );

		return sprintf(
			'<code>%1$s</code><br /><span class="attic-muted">%2$s</span>',
			esc_html( '' !== $meta_key ? $meta_key : $item->target_key ),
			esc_html( sprintf(
				/* translators: 1: meta table name, 2: missing parent row id */
				__( 'in %1$s — parent row %2$d no longer exists', 'attic-safe-database-audit' ),
				$table,
				$parent
			) )
		);
	}

	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'rule':
				return esc_html( $item->rule );
			case 'size_bytes':
				return size_format( (int) $item->size_bytes );
			case 'confidence':
				$tone = [
					'high'   => 'bad',
					'review' => 'warn',
					'info'   => 'ok',
				][ $item->confidence ] ?? 'warn';
				return '<span class="attic-chip attic-chip--' . esc_attr( $tone ) . '">' . esc_html( $item->confidence ) . '</span>';
			case 'attributed':
				return $item->attributed_slug
					? esc_html( $item->attributed_slug . ' (' . $item->attributed_state . ')' )
					: '<em>' . esc_html__( 'unknown', 'attic-safe-database-audit' ) . '</em>';
			case 'references':
				return (int) $item->code_refs . ' / ' . (int) $item->prefix_refs;
			case 'evidence':
				$data = json_decode( (string) $item->evidence, true );
				if ( ! is_array( $data ) ) {
					return '—';
				}
				$out = [];
				foreach ( $data as $key => $value ) {
					if ( is_scalar( $value ) ) {
						$out[] = esc_html( $key . ': ' . $value );
					}
				}
				return implode( '<br/>', array_slice( $out, 0, 4 ) );
			default:
				return isset( $item->$column_name ) ? esc_html( $item->$column_name ) : '';
		}
	}

	public function no_items(): void {
		esc_html_e( 'No findings. Nothing was flagged.', 'attic-safe-database-audit' );
	}
}
