<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Tracking list page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Tracking_Page
 */
class NXTAF_Tracking_Page {

	/**
	 * Render the tracking list page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$list             = isset( $view_data['list'] ) && is_array( $view_data['list'] ) ? $view_data['list'] : array();
		$filters          = isset( $view_data['filters'] ) && is_array( $view_data['filters'] ) ? $view_data['filters'] : array();
		$columns          = isset( $view_data['columns'] ) && is_array( $view_data['columns'] ) ? $view_data['columns'] : array();
		$visible_columns  = isset( $view_data['visible_columns'] ) && is_array( $view_data['visible_columns'] ) ? $view_data['visible_columns'] : NXTAF_Config::get_default_tracking_columns();
		$items            = isset( $list['items'] ) && is_array( $list['items'] ) ? $list['items'] : array();
		$page_title       = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'Tracking', 'nxt-affiliate' );
		$page_slug        = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_tracking_page_slug();
		$tabs             = isset( $view_data['tabs'] ) && is_array( $view_data['tabs'] ) ? $view_data['tabs'] : NXTAF_Config::get_tracking_tabs();
		$status_counts    = isset( $view_data['status_counts'] ) && is_array( $view_data['status_counts'] ) ? $view_data['status_counts'] : array();
		$statuses         = isset( $view_data['statuses'] ) && is_array( $view_data['statuses'] ) ? $view_data['statuses'] : array();
		$source_types     = isset( $view_data['source_types'] ) && is_array( $view_data['source_types'] ) ? $view_data['source_types'] : array();
		$reason_codes     = isset( $view_data['reason_codes'] ) && is_array( $view_data['reason_codes'] ) ? $view_data['reason_codes'] : array();
		$affiliate_opts   = isset( $view_data['affiliate_options'] ) && is_array( $view_data['affiliate_options'] ) ? $view_data['affiliate_options'] : array();
		$active_tab       = isset( $view_data['active_tab'] ) ? $view_data['active_tab'] : 'coupon_attributions';
		$dependency_notice = isset( $view_data['dependency_notice'] ) ? $view_data['dependency_notice'] : '';
		?>
		<div class="wrap nxtaf-tracking-page">
			<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Review coupon-based affiliate attribution records, rejected attempts, and the exact order snapshots future commissions will rely on.', 'nxt-affiliate' ); ?>
			</p>

			<div id="nxtaf-tracking-notice" class="notice" hidden>
				<p class="nxtaf-admin-notice__message"></p>
			</div>

			<?php if ( '' !== $dependency_notice ) : ?>
				<div class="notice notice-warning">
					<p><?php echo esc_html( $dependency_notice ); ?></p>
				</div>
			<?php endif; ?>

			<div class="nxtaf-status-bar">
				<?php self::render_status_tabs( $page_slug, $tabs, $status_counts, $active_tab, $filters ); ?>
				<div class="nxtaf-status-bar__actions">
					<?php self::render_column_visibility_control( $columns, $visible_columns ); ?>
				</div>
			</div>

			<form class="nxtaf-toolbar" method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( $page_slug ); ?>" />
				<input type="hidden" name="tab" value="<?php echo esc_attr( $active_tab ); ?>" />

				<div class="nxtaf-toolbar__filters">
					<label class="screen-reader-text" for="nxtaf-tracking-search"><?php esc_html_e( 'Search tracking', 'nxt-affiliate' ); ?></label>
					<input
						type="search"
						id="nxtaf-tracking-search"
						name="search"
						placeholder="<?php esc_attr_e( 'Search by tracking ID, coupon code, order ID, affiliate, or customer email', 'nxt-affiliate' ); ?>"
						value="<?php echo esc_attr( isset( $filters['search'] ) ? $filters['search'] : '' ); ?>"
					/>

					<select name="status">
						<option value=""><?php esc_html_e( 'Any status', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $statuses as $status_key => $status_label ) : ?>
							<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( isset( $filters['status'] ) ? $filters['status'] : '', $status_key ); ?>>
								<?php echo esc_html( $status_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<select name="source_type">
						<option value=""><?php esc_html_e( 'Any source', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $source_types as $source_key => $source_label ) : ?>
							<option value="<?php echo esc_attr( $source_key ); ?>" <?php selected( isset( $filters['source_type'] ) ? $filters['source_type'] : '', $source_key ); ?>>
								<?php echo esc_html( $source_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<select name="affiliate_id">
						<option value="0"><?php esc_html_e( 'Any affiliate', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $affiliate_opts as $affiliate_option ) : ?>
							<option value="<?php echo esc_attr( (string) $affiliate_option['id'] ); ?>" <?php selected( isset( $filters['affiliate_id'] ) ? absint( $filters['affiliate_id'] ) : 0, $affiliate_option['id'] ); ?>>
								<?php echo esc_html( $affiliate_option['label'] ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<select name="reason_code">
						<option value=""><?php esc_html_e( 'Any reason code', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $reason_codes as $reason_key => $reason_label ) : ?>
							<option value="<?php echo esc_attr( $reason_key ); ?>" <?php selected( isset( $filters['reason_code'] ) ? $filters['reason_code'] : '', $reason_key ); ?>>
								<?php echo esc_html( $reason_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<input type="date" name="date_from" value="<?php echo esc_attr( isset( $filters['date_from'] ) ? $filters['date_from'] : '' ); ?>" />
					<input type="date" name="date_to" value="<?php echo esc_attr( isset( $filters['date_to'] ) ? $filters['date_to'] : '' ); ?>" />
					<button type="submit" class="button"><?php esc_html_e( 'Filter', 'nxt-affiliate' ); ?></button>
					<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => $page_slug ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Reset', 'nxt-affiliate' ); ?></a>
				</div>
			</form>

			<div class="nxtaf-table-wrap">
				<table class="wp-list-table widefat striped table-view-list nxtaf-table">
					<thead>
						<tr>
							<?php foreach ( $columns as $column_key => $column_label ) : ?>
								<th scope="col" class="<?php echo esc_attr( self::get_column_class( $column_key, $visible_columns ) ); ?>">
									<?php echo esc_html( $column_label ); ?>
								</th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $items ) ) : ?>
							<tr>
								<td colspan="<?php echo esc_attr( (string) count( $columns ) ); ?>" class="nxtaf-empty-state">
									<?php esc_html_e( 'No tracking records matched your current filters.', 'nxt-affiliate' ); ?>
								</td>
							</tr>
						<?php else : ?>
							<?php foreach ( $items as $item ) : ?>
								<?php self::render_table_row( $item, $columns, $visible_columns, $page_slug ); ?>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<?php self::render_pagination( $page_slug, $filters, $list ); ?>
		</div>
		<?php
	}

	/**
	 * Render the status tabs.
	 *
	 * @param string $page_slug Page slug.
	 * @param array  $tabs Tabs.
	 * @param array  $counts Counts.
	 * @param string $active_tab Active tab.
	 * @param array  $filters Filters.
	 * @return void
	 */
	protected static function render_status_tabs( $page_slug, $tabs, $counts, $active_tab, $filters ) {
		$base_args = self::build_query_args( $filters );
		unset( $base_args['paged'] );
		?>
		<ul class="subsubsub nxtaf-status-tabs">
			<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
				<?php
				$tab_args        = $base_args;
				$tab_args['tab'] = $tab_key;
				$tab_url         = add_query_arg(
					array_merge(
						array(
							'page' => $page_slug,
						),
						$tab_args
					),
					admin_url( 'admin.php' )
				);
				$is_current      = $active_tab === $tab_key;
				$count           = isset( $counts[ $tab_key ] ) ? (int) $counts[ $tab_key ] : 0;
				?>
				<li>
					<a class="<?php echo esc_attr( $is_current ? 'current' : '' ); ?>" href="<?php echo esc_url( $tab_url ); ?>">
						<?php echo esc_html( $tab_label ); ?>
						<span class="count">(<?php echo esc_html( (string) $count ); ?>)</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Render the column chooser.
	 *
	 * @param array $columns All columns.
	 * @param array $visible_columns Visible columns.
	 * @return void
	 */
	protected static function render_column_visibility_control( $columns, $visible_columns ) {
		?>
		<div class="nxtaf-column-chooser-wrap">
			<button type="button" class="button" id="nxtaf-tracking-column-toggle"><?php esc_html_e( 'Columns', 'nxt-affiliate' ); ?></button>
			<div id="nxtaf-tracking-column-chooser" class="nxtaf-column-chooser" hidden>
				<p class="description"><?php esc_html_e( 'Choose which tracking columns stay visible for your admin account.', 'nxt-affiliate' ); ?></p>
				<div class="nxtaf-column-chooser__grid">
					<?php foreach ( $columns as $column_key => $column_label ) : ?>
						<label class="nxtaf-column-chooser__item">
							<input
								type="checkbox"
								class="nxtaf-tracking-column-toggle"
								value="<?php echo esc_attr( $column_key ); ?>"
								<?php checked( in_array( $column_key, $visible_columns, true ) ); ?>
								<?php disabled( 'actions' === $column_key ); ?>
							/>
							<span><?php echo esc_html( $column_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="nxtaf-column-chooser__actions">
					<button type="button" class="button" id="nxtaf-reset-tracking-columns"><?php esc_html_e( 'Reset', 'nxt-affiliate' ); ?></button>
					<button type="button" class="button button-primary" id="nxtaf-save-tracking-columns"><?php esc_html_e( 'Save Columns', 'nxt-affiliate' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a table row.
	 *
	 * @param array  $item Row data.
	 * @param array  $columns Columns.
	 * @param array  $visible_columns Visible columns.
	 * @param string $page_slug Page slug.
	 * @return void
	 */
	protected static function render_table_row( $item, $columns, $visible_columns, $page_slug ) {
		$tracking_id    = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
		$primary_column = self::get_primary_column( $columns, $visible_columns );
		?>
		<tr data-tracking-id="<?php echo esc_attr( (string) $tracking_id ); ?>">
			<?php foreach ( $columns as $column_key => $column_label ) : ?>
				<?php unset( $column_label ); ?>
				<td class="<?php echo esc_attr( self::get_column_class( $column_key, $visible_columns ) ); ?>">
					<?php self::render_table_cell( $item, $column_key, $page_slug, $primary_column ); ?>
				</td>
			<?php endforeach; ?>
		</tr>
		<?php
	}

	/**
	 * Render one table cell.
	 *
	 * @param array  $item Row data.
	 * @param string $column_key Column key.
	 * @param string $page_slug Page slug.
	 * @param string $primary_column Primary visible column key.
	 * @return void
	 */
	protected static function render_table_cell( $item, $column_key, $page_slug, $primary_column ) {
		$tracking_id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
		$view_url    = add_query_arg(
			array(
				'page'        => $page_slug,
				'action'      => 'view',
				'tracking_id' => $tracking_id,
			),
			admin_url( 'admin.php' )
		);

		switch ( $column_key ) {
			case 'tracking_number':
				?>
				<strong><a href="<?php echo esc_url( $view_url ); ?>"><?php echo esc_html( isset( $item['tracking_number'] ) ? $item['tracking_number'] : '' ); ?></a></strong>
				<?php
				break;

			case 'created_at':
			case 'updated_at':
				echo esc_html( self::format_datetime( isset( $item[ $column_key ] ) ? $item[ $column_key ] : '' ) );
				break;

			case 'affiliate':
				self::render_text_value( isset( $item['affiliate_label'] ) ? $item['affiliate_label'] : '', __( 'Unknown affiliate', 'nxt-affiliate' ) );
				break;

			case 'coupon_code_snapshot':
				self::render_text_value( isset( $item['coupon_code_snapshot'] ) ? $item['coupon_code_snapshot'] : '', __( 'Unavailable', 'nxt-affiliate' ) );
				break;

			case 'customer':
				self::render_text_value( isset( $item['customer_label'] ) ? $item['customer_label'] : '', __( 'Unavailable', 'nxt-affiliate' ) );
				break;

			case 'source_type':
				self::render_text_value( isset( $item['source_label'] ) ? $item['source_label'] : '', __( 'Unknown', 'nxt-affiliate' ) );
				break;

			case 'status':
				printf(
					'<span class="nxtaf-status-badge nxtaf-status-badge--%1$s">%2$s</span>',
					esc_attr( isset( $item['status'] ) ? $item['status'] : '' ),
					esc_html( isset( $item['status_label'] ) ? $item['status_label'] : '' )
				);
				break;

			case 'reason_code':
				self::render_text_value( isset( $item['reason_label'] ) ? $item['reason_label'] : '', __( 'None', 'nxt-affiliate' ) );
				break;

			case 'notes_preview':
				self::render_text_value( isset( $item['notes_preview'] ) ? $item['notes_preview'] : '', __( 'No notes', 'nxt-affiliate' ) );
				break;

			case 'actions':
				?>
				<div class="nxtaf-row-actions">
					<a class="button button-small" href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View', 'nxt-affiliate' ); ?></a>
				</div>
				<?php
				break;

			default:
				self::render_text_value(
					isset( $item[ $column_key ] ) ? (string) $item[ $column_key ] : '',
					__( 'Not available', 'nxt-affiliate' )
				);
				break;
		}

		if ( $column_key === $primary_column ) {
			self::render_row_actions( $view_url );
		}
	}

	/**
	 * Render pagination.
	 *
	 * @param string $page_slug Page slug.
	 * @param array  $filters Filters.
	 * @param array  $list_data List data.
	 * @return void
	 */
	protected static function render_pagination( $page_slug, $filters, $list_data ) {
		$total_pages = isset( $list_data['pages'] ) ? (int) $list_data['pages'] : 0;

		if ( $total_pages < 2 ) {
			return;
		}

		$current_page        = isset( $list_data['paged'] ) ? max( 1, (int) $list_data['paged'] ) : 1;
		$query_args          = self::build_query_args( $filters );
		$query_args['page']  = $page_slug;
		$query_args['paged'] = '%#%';

		$links = paginate_links(
			array(
				'base'      => add_query_arg( $query_args, admin_url( 'admin.php' ) ),
				'format'    => '',
				'total'     => $total_pages,
				'current'   => $current_page,
				'type'      => 'array',
				'prev_text' => __( 'Previous', 'nxt-affiliate' ),
				'next_text' => __( 'Next', 'nxt-affiliate' ),
			)
		);

		if ( empty( $links ) ) {
			return;
		}
		?>
		<nav class="tablenav-pages nxtaf-pagination" aria-label="<?php esc_attr_e( 'Tracking pagination', 'nxt-affiliate' ); ?>">
			<span class="displaying-num">
				<?php
				printf(
					/* translators: %d: tracking record count */
					esc_html__( '%d items', 'nxt-affiliate' ),
					isset( $list_data['total'] ) ? (int) $list_data['total'] : 0
				);
				?>
			</span>
			<span class="pagination-links">
				<?php foreach ( $links as $link ) : ?>
					<?php echo wp_kses_post( $link ); ?>
				<?php endforeach; ?>
			</span>
		</nav>
		<?php
	}

	/**
	 * Render a text value with fallback text.
	 *
	 * @param string $value Value.
	 * @param string $fallback Fallback text.
	 * @return void
	 */
	protected static function render_text_value( $value, $fallback ) {
		if ( '' === $value ) {
			echo '<span class="nxtaf-muted">' . esc_html( $fallback ) . '</span>';
			return;
		}

		echo esc_html( $value );
	}

	/**
	 * Render row actions under the primary visible column.
	 *
	 * @param string $view_url View URL.
	 * @return void
	 */
	protected static function render_row_actions( $view_url ) {
		?>
		<div class="row-actions">
			<span class="view"><a href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View', 'nxt-affiliate' ); ?></a></span>
		</div>
		<?php
	}

	/**
	 * Get a column class string.
	 *
	 * @param string $column_key Column key.
	 * @param array  $visible_columns Visible columns.
	 * @return string
	 */
	protected static function get_column_class( $column_key, $visible_columns ) {
		$classes = array(
			'nxtaf-column',
			'nxtaf-column--' . sanitize_html_class( $column_key ),
		);

		if ( ! in_array( $column_key, $visible_columns, true ) ) {
			$classes[] = 'nxtaf-is-hidden';
		}

		return implode( ' ', $classes );
	}

	/**
	 * Get the first visible non-actions column.
	 *
	 * @param array $columns All columns.
	 * @param array $visible_columns Visible columns.
	 * @return string
	 */
	protected static function get_primary_column( $columns, $visible_columns ) {
		foreach ( $columns as $column_key => $column_label ) {
			unset( $column_label );

			if ( 'actions' === $column_key ) {
				continue;
			}

			if ( in_array( $column_key, $visible_columns, true ) ) {
				return $column_key;
			}
		}

		return 'actions';
	}

	/**
	 * Format a stored UTC datetime for display.
	 *
	 * @param string $datetime Datetime string.
	 * @return string
	 */
	protected static function format_datetime( $datetime ) {
		return NXTAF_Datetime_Helper::format_utc_datetime_for_site( $datetime );
	}

	/**
	 * Build query args from the current filters.
	 *
	 * @param array $filters Filters.
	 * @return array
	 */
	protected static function build_query_args( $filters ) {
		$query_args = array();

		foreach ( array( 'tab', 'search', 'status', 'source_type', 'affiliate_id', 'reason_code', 'date_from', 'date_to', 'paged' ) as $key ) {
			if ( isset( $filters[ $key ] ) && '' !== (string) $filters[ $key ] ) {
				$query_args[ $key ] = $filters[ $key ];
			}
		}

		return $query_args;
	}
}
