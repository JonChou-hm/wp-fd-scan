<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AlertHub_Logs {

	private $plugin_name;
	private $version;
	private $table_name;

	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;

		global $wpdb;
		$this->table_name = $wpdb->prefix . 'alerthub_logs';
	}

	/**
	 * Read and sanitize list filters from the request.
	 *
	 * @return array{
	 *   filter_level: string,
	 *   filter_alert_id: string,
	 *   date_from: string,
	 *   date_to: string,
	 *   search_query: string,
	 *   date_from_sql: string,
	 *   date_to_sql: string,
	 *   search_like: string
	 * }
	 */
	private function get_request_filters() {
		global $wpdb;

		$filter_level    = isset( $_GET['filter_level'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_level'] ) ) : '';
		$filter_alert_id = isset( $_GET['filter_alert_id'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_alert_id'] ) ) : '';
		$date_from       = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '';
		$date_to         = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '';
		$search_query    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

		return array(
			'filter_level'    => $filter_level,
			'filter_alert_id' => $filter_alert_id,
			'date_from'       => $date_from,
			'date_to'         => $date_to,
			'search_query'    => $search_query,
			'date_from_sql'   => '' !== $date_from ? $date_from . ' 00:00:00' : '',
			'date_to_sql'     => '' !== $date_to ? $date_to . ' 23:59:59' : '',
			'search_like'     => '' !== $search_query ? '%' . $wpdb->esc_like( $search_query ) . '%' : '',
		);
	}

	/**
	 * Placeholder args shared by count and list queries (after table %i).
	 *
	 * Empty filters short-circuit via (%s = '') so the SQL string stays static.
	 *
	 * @param array $filters From get_request_filters().
	 * @return array<int, string>
	 */
	private function get_filter_prepare_args( $filters ) {
		return array(
			$filters['filter_level'],
			$filters['filter_level'],
			$filters['filter_alert_id'],
			$filters['filter_alert_id'],
			$filters['date_from'],
			$filters['date_from_sql'],
			$filters['date_to'],
			$filters['date_to_sql'],
			$filters['search_query'],
			$filters['search_like'],
			$filters['search_like'],
		);
	}

	public function display_logs_content() {
		global $wpdb;

		$filters = $this->get_request_filters();

		$filter_level    = $filters['filter_level'];
		$filter_alert_id = $filters['filter_alert_id'];
		$date_from       = $filters['date_from'];
		$date_to         = $filters['date_to'];
		$search_query    = $filters['search_query'];

		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per_page = 20;
		$offset   = ( $paged - 1 ) * $per_page;

		$filter_args = $this->get_filter_prepare_args( $filters );

		/*
		 * Full SQL is a single literal string (no interpolated fragments).
		 * %i binds the table identifier (WordPress 6.2+).
		 * Empty filters match via (%s = '').
		 */
		$count_args  = array_merge( array( $this->table_name ), $filter_args );
		$total_items = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(id) FROM %i WHERE
					(%s = '' OR level = %s)
					AND (%s = '' OR alert_id = %s)
					AND (%s = '' OR created_at >= %s)
					AND (%s = '' OR created_at <= %s)
					AND (%s = '' OR title LIKE %s OR description LIKE %s)",
				...$count_args
			)
		);
		$total_pages = (int) ceil( $total_items / $per_page );

		$data_args = array_merge( array( $this->table_name ), $filter_args, array( $offset, $per_page ) );
		$results   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE
					(%s = '' OR level = %s)
					AND (%s = '' OR alert_id = %s)
					AND (%s = '' OR created_at >= %s)
					AND (%s = '' OR created_at <= %s)
					AND (%s = '' OR title LIKE %s OR description LIKE %s)
					ORDER BY created_at DESC
					LIMIT %d, %d",
				...$data_args
			)
		);

		?>
		<div style="margin-top: 20px;">
			<h1 class="wp-heading-inline" style="font-size: 23px;">Alert Logs</h1>
			<hr class="wp-header-end">

			<!-- Filters Form -->
			<form method="get" style="margin-bottom: 20px; background: #fff; padding: 15px; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
				<input type="hidden" name="page" value="alerthub">
				<input type="hidden" name="tab" value="history">

				<div class="alignleft actions bulkactions">
					<select name="filter_level">
						<option value="">All Levels</option>
						<option value="info" <?php selected( $filter_level, 'info' ); ?>>Info</option>
						<option value="warning" <?php selected( $filter_level, 'warning' ); ?>>Warning</option>
						<option value="error" <?php selected( $filter_level, 'error' ); ?>>Error</option>
					</select>

					<input type="text" name="filter_alert_id" value="<?php echo esc_attr( $filter_alert_id ); ?>" placeholder="Filter by ID" style="width: 120px;">

					<input type="date" name="date_from" value="<?php echo esc_attr( $date_from ); ?>" placeholder="Date From">
					<span>to</span>
					<input type="date" name="date_to" value="<?php echo esc_attr( $date_to ); ?>" placeholder="Date To">

					<input type="text" name="s" value="<?php echo esc_attr( $search_query ); ?>" placeholder="Search title or desc..." style="margin-left: 10px;">

					<button type="submit" class="button action">Filter</button>
					<?php if ( $filter_level || $filter_alert_id || $date_from || $date_to || $search_query ) : ?>
						<a href="<?php echo esc_url( admin_url( 'tools.php?page=alerthub&tab=history' ) ); ?>" class="button">Reset</a>
					<?php endif; ?>
				</div>
				<div style="clear:both;"></div>
			</form>

			<!-- Table -->
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th style="width: 150px;">Date</th>
						<th style="width: 120px;">Alert ID</th>
						<th style="width: 100px;">Level</th>
						<th>Title</th>
						<th>Description</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! empty( $results ) ) : ?>
						<?php foreach ( $results as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row->created_at ); ?></td>
								<td><code><?php echo esc_html( $row->alert_id ); ?></code></td>
								<td><span class="alerthub-badge alerthub-level-<?php echo esc_attr( $row->level ); ?>"><?php echo esc_html( ucfirst( $row->level ) ); ?></span></td>
								<td><strong><?php echo esc_html( $row->title ); ?></strong></td>
								<td><?php echo nl2br( esc_html( $row->description ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php else : ?>
						<tr>
							<td colspan="5">No logs found.</td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>

			<!-- Pagination -->
			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<span class="displaying-num"><?php echo esc_html( (string) $total_items ); ?> items</span>
						<?php
						$page_links = paginate_links(
							array(
								'base'      => add_query_arg( 'paged', '%#%' ),
								'format'    => '',
								'prev_text' => '&laquo;',
								'next_text' => '&raquo;',
								'total'     => $total_pages,
								'current'   => $paged,
							)
						);
						if ( $page_links ) {
							echo '<span class="pagination-links">' . wp_kses_post( $page_links ) . '</span>';
						}
						?>
					</div>
				</div>
			<?php endif; ?>

		</div>
		<?php
	}
}
