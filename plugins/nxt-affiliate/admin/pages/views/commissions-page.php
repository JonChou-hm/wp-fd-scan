<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Commissions list page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Commissions_Page
 */
class NXTAF_Commissions_Page {

	/**
	 * Render the commissions list page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$list              = isset( $view_data['list'] ) && is_array( $view_data['list'] ) ? $view_data['list'] : array();
		$filters           = isset( $view_data['filters'] ) && is_array( $view_data['filters'] ) ? $view_data['filters'] : array();
		$columns           = isset( $view_data['columns'] ) && is_array( $view_data['columns'] ) ? $view_data['columns'] : array();
		$visible_columns   = isset( $view_data['visible_columns'] ) && is_array( $view_data['visible_columns'] ) ? $view_data['visible_columns'] : NXTAF_Config::get_default_commission_columns();
		$items             = isset( $list['items'] ) && is_array( $list['items'] ) ? $list['items'] : array();
		$page_title        = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'Commissions', 'nxt-affiliate' );
		$page_slug         = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_commissions_page_slug();
		$tabs              = isset( $view_data['tabs'] ) && is_array( $view_data['tabs'] ) ? $view_data['tabs'] : NXTAF_Config::get_commission_tabs();
		$status_counts     = isset( $view_data['status_counts'] ) && is_array( $view_data['status_counts'] ) ? $view_data['status_counts'] : array();
		$statuses          = isset( $view_data['statuses'] ) && is_array( $view_data['statuses'] ) ? $view_data['statuses'] : array();
		$source_types      = isset( $view_data['source_types'] ) && is_array( $view_data['source_types'] ) ? $view_data['source_types'] : array();
		$reason_codes      = isset( $view_data['reason_codes'] ) && is_array( $view_data['reason_codes'] ) ? $view_data['reason_codes'] : array();
		$affiliate_options = isset( $view_data['affiliate_options'] ) && is_array( $view_data['affiliate_options'] ) ? $view_data['affiliate_options'] : array();
		$active_tab        = isset( $view_data['active_tab'] ) ? $view_data['active_tab'] : 'all';
		$dependency_notice = isset( $view_data['dependency_notice'] ) ? $view_data['dependency_notice'] : '';
		?>
		<div class="wrap nxtaf-commissions-page">
			<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Review generated affiliate earnings, commission status changes, and refund-driven financial adjustments linked to tracked orders.', 'nxt-affiliate' ); ?>
			</p>

			<div id="nxtaf-commissions-notice" class="notice" hidden>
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
					<label class="screen-reader-text" for="nxtaf-commission-search"><?php esc_html_e( 'Search commissions', 'nxt-affiliate' ); ?></label>
					<input
						type="search"
						id="nxtaf-commission-search"
						name="search"
						placeholder="<?php esc_attr_e( 'Search by commission ID, order ID, tracking ID, affiliate, coupon code, or customer email', 'nxt-affiliate' ); ?>"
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
						<?php foreach ( $affiliate_options as $affiliate_option ) : ?>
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
									<?php esc_html_e( 'No commissions matched your current filters.', 'nxt-affiliate' ); ?>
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
			<button type="button" class="button" id="nxtaf-commission-column-toggle"><?php esc_html_e( 'Columns', 'nxt-affiliate' ); ?></button>
			<div id="nxtaf-commission-column-chooser" class="nxtaf-column-chooser" hidden>
				<p class="description"><?php esc_html_e( 'Choose which commission columns stay visible for your admin account.', 'nxt-affiliate' ); ?></p>
				<div class="nxtaf-column-chooser__grid">
					<?php foreach ( $columns as $column_key => $column_label ) : ?>
						<label class="nxtaf-column-chooser__item">
							<input
								type="checkbox"
								class="nxtaf-commission-column-toggle"
								value="<?php echo esc_attr( $column_key ); ?>"
								<?php checked( in_array( $column_key, $visible_columns, true ) ); ?>
								<?php disabled( 'actions' === $column_key ); ?>
							/>
							<span><?php echo esc_html( $column_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="nxtaf-column-chooser__actions">
					<button type="button" class="button" id="nxtaf-reset-commission-columns"><?php esc_html_e( 'Reset', 'nxt-affiliate' ); ?></button>
					<button type="button" class="button button-primary" id="nxtaf-save-commission-columns"><?php esc_html_e( 'Save Columns', 'nxt-affiliate' ); ?></button>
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
		$commission_id  = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
		$primary_column = self::get_primary_column( $columns, $visible_columns );
		?>
		<tr data-commission-id="<?php echo esc_attr( (string) $commission_id ); ?>">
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
		$commission_id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
		$view_url      = add_query_arg(
			array(
				'page'          => $page_slug,
				'action'        => 'view',
				'commission_id' => $commission_id,
			),
			admin_url( 'admin.php' )
		);

		switch ( $column_key ) {
			case 'commission_number':
				?>
				<strong><a href="<?php echo esc_url( $view_url ); ?>"><?php echo esc_html( isset( $item['commission_number'] ) ? $item['commission_number'] : '' ); ?></a></strong>
				<?php
				break;

			case 'created_at':
			case 'updated_at':
			case 'approved_at':
			case 'paid_at':
				echo esc_html( self::format_datetime( isset( $item[ $column_key ] ) ? $item[ $column_key ] : '' ) );
				break;

			case 'affiliate':
				self::render_text_value( isset( $item['affiliate_label'] ) ? $item['affiliate_label'] : '', __( 'Unknown affiliate', 'nxt-affiliate' ) );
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

				if ( ! empty( $item['payment_status_context_label'] ) ) {
					printf(
						'<span class="nxtaf-commission-payment-status"><span class="nxtaf-status-badge nxtaf-status-badge--%1$s">%2$s</span></span>',
						esc_attr( isset( $item['payment_status'] ) ? $item['payment_status'] : '' ),
						esc_html( $item['payment_status_context_label'] )
					);
				}
				break;

			case 'base_amount':
				self::render_text_value( isset( $item['base_amount_display'] ) ? $item['base_amount_display'] : '', __( 'Not available', 'nxt-affiliate' ) );
				break;

			case 'commission_amount':
				self::render_text_value( isset( $item['commission_amount_display'] ) ? $item['commission_amount_display'] : '', __( 'Not available', 'nxt-affiliate' ) );
				break;

			case 'customer':
				self::render_text_value( isset( $item['customer_label'] ) ? $item['customer_label'] : '', __( 'Unavailable', 'nxt-affiliate' ) );
				break;

			case 'commission_type':
				self::render_text_value( isset( $item['commission_type_label'] ) ? $item['commission_type_label'] : '', __( 'Unknown', 'nxt-affiliate' ) );
				break;

			case 'commission_rate':
				self::render_text_value( isset( $item['commission_rate_display'] ) ? $item['commission_rate_display'] : '', __( 'Unavailable', 'nxt-affiliate' ) );
				break;

			case 'reason_code':
				self::render_text_value( isset( $item['reason_label'] ) ? $item['reason_label'] : '', __( 'None', 'nxt-affiliate' ) );
				break;

			case 'actions':
				self::render_action_buttons( $item, $view_url );
				break;

			default:
				self::render_text_value(
					isset( $item[ $column_key ] ) ? (string) $item[ $column_key ] : '',
					__( 'Not available', 'nxt-affiliate' )
				);
				break;
		}

		if ( $column_key === $primary_column ) {
			self::render_row_actions( $item, $view_url );
		}
	}

	/**
	 * Render row actions under the primary visible column.
	 *
	 * @param array  $item Row data.
	 * @param string $view_url View URL.
	 * @return void
	 */
	protected static function render_row_actions( $item, $view_url ) {
		$available_actions = self::get_list_row_actions( $item );
		$commission_id     = isset( $item['id'] ) ? absint( $item['id'] ) : 0;

		if ( empty( $available_actions ) ) {
			return;
		}
		?>
		<div class="row-actions">
			<?php if ( isset( $available_actions['view'] ) ) : ?>
				<span class="view">
					<a href="<?php echo esc_url( $view_url ); ?>"><?php echo esc_html( $available_actions['view'] ); ?></a><?php echo isset( $available_actions['approve'] ) ? ' | ' : ''; ?>
				</span>
			<?php endif; ?>
			<?php if ( isset( $available_actions['approve'] ) ) : ?>
				<span class="edit">
					<a href="#" class="nxtaf-commission-action-link" data-commission-id="<?php echo esc_attr( (string) $commission_id ); ?>" data-action-type="approve"><?php echo esc_html( $available_actions['approve'] ); ?></a>
				</span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render the action buttons in the dedicated Actions column.
	 *
	 * @param array  $item Row data.
	 * @param string $view_url View URL.
	 * @return void
	 */
	protected static function render_action_buttons( $item, $view_url ) {
		$available_actions = self::get_list_row_actions( $item );
		$commission_id     = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
		?>
		<div class="nxtaf-row-actions">
			<?php foreach ( $available_actions as $action_key => $action_label ) : ?>
				<?php if ( 'view' === $action_key ) : ?>
					<a class="button button-small" href="<?php echo esc_url( $view_url ); ?>"><?php echo esc_html( $action_label ); ?></a>
				<?php else : ?>
					<a
						class="button button-small nxtaf-commission-action-link"
						href="#"
						data-commission-id="<?php echo esc_attr( (string) $commission_id ); ?>"
						data-action-type="<?php echo esc_attr( $action_key ); ?>"
					>
						<?php echo esc_html( $action_label ); ?>
					</a>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Get the list-table actions allowed for one row.
	 *
	 * @param array $item Row data.
	 * @return array<string, string>
	 */
	protected static function get_list_row_actions( $item ) {
		$available_actions = isset( $item['available_actions'] ) && is_array( $item['available_actions'] ) ? $item['available_actions'] : array();
		$list_actions      = array();

		if ( isset( $available_actions['view'] ) ) {
			$list_actions['view'] = $available_actions['view'];
		}

		if ( isset( $available_actions['approve'] ) ) {
			$list_actions['approve'] = $available_actions['approve'];
		}

		return $list_actions;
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
		<nav class="tablenav-pages nxtaf-pagination" aria-label="<?php esc_attr_e( 'Commissions pagination', 'nxt-affiliate' ); ?>">
			<span class="displaying-num">
				<?php
				printf(
					/* translators: %d: commission count */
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
	 * Get the primary visible data column.
	 *
	 * @param array $columns All columns.
	 * @param array $visible_columns Visible columns.
	 * @return string
	 */
	protected static function get_primary_column( $columns, $visible_columns ) {
		foreach ( $columns as $column_key => $column_label ) {
			unset( $column_label );

			if ( in_array( $column_key, $visible_columns, true ) && 'actions' !== $column_key ) {
				return $column_key;
			}
		}

		return 'commission_number';
	}

	/**
	 * Build a CSS class for one column.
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
	 * Build query args while removing empty values.
	 *
	 * @param array $filters Filters.
	 * @return array<string, mixed>
	 */
	protected static function build_query_args( $filters ) {
		$args = array();

		foreach ( (array) $filters as $key => $value ) {
			if ( '' === $value || null === $value || array() === $value ) {
				continue;
			}

			$args[ $key ] = $value;
		}

		return $args;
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
}
