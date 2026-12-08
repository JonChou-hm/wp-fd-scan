<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Coupons list page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Coupons_Page
 */
class NXTAF_Coupons_Page {

	/**
	 * Render the coupons list page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$list             = isset( $view_data['list'] ) && is_array( $view_data['list'] ) ? $view_data['list'] : array();
		$filters          = isset( $view_data['filters'] ) && is_array( $view_data['filters'] ) ? $view_data['filters'] : array();
		$columns          = isset( $view_data['columns'] ) && is_array( $view_data['columns'] ) ? $view_data['columns'] : array();
		$visible_columns  = isset( $view_data['visible_columns'] ) && is_array( $view_data['visible_columns'] ) ? $view_data['visible_columns'] : NXTAF_Config::get_default_coupon_columns();
		$items            = isset( $list['items'] ) && is_array( $list['items'] ) ? $list['items'] : array();
		$page_title       = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'Coupons', 'nxt-affiliate' );
		$page_slug        = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_coupons_page_slug();
		$tabs             = isset( $view_data['tabs'] ) && is_array( $view_data['tabs'] ) ? $view_data['tabs'] : NXTAF_Config::get_coupon_tabs();
		$status_counts    = isset( $view_data['status_counts'] ) && is_array( $view_data['status_counts'] ) ? $view_data['status_counts'] : array();
		$bulk_actions     = isset( $view_data['bulk_actions'] ) && is_array( $view_data['bulk_actions'] ) ? $view_data['bulk_actions'] : array();
		$mapping_statuses = isset( $view_data['mapping_statuses'] ) && is_array( $view_data['mapping_statuses'] ) ? $view_data['mapping_statuses'] : array();
		$coupon_statuses  = isset( $view_data['coupon_statuses'] ) && is_array( $view_data['coupon_statuses'] ) ? $view_data['coupon_statuses'] : array();
		$affiliate_opts   = isset( $view_data['affiliate_options'] ) && is_array( $view_data['affiliate_options'] ) ? $view_data['affiliate_options'] : array();
		$discount_types   = isset( $view_data['discount_types'] ) && is_array( $view_data['discount_types'] ) ? $view_data['discount_types'] : array();
		$expiry_states    = isset( $view_data['expiry_states'] ) && is_array( $view_data['expiry_states'] ) ? $view_data['expiry_states'] : array();
		$active_tab       = isset( $view_data['active_tab'] ) ? $view_data['active_tab'] : 'all';
		$is_unassigned    = ! empty( $view_data['is_unassigned_view'] );
		$woo_available    = ! empty( $view_data['woo_available'] );
		$dependency_notice = isset( $view_data['dependency_notice'] ) ? $view_data['dependency_notice'] : '';
		$search_placeholder = $is_unassigned
			? __( 'Search by coupon code or coupon ID', 'nxt-affiliate' )
			: __( 'Search by coupon code, mapping ID, affiliate, or coupon ID', 'nxt-affiliate' );
		?>
		<div class="wrap nxtaf-coupons-page">
			<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Assign WooCommerce coupons to affiliates and keep attribution readiness in sync without changing WooCommerce discount rules.', 'nxt-affiliate' ); ?>
			</p>

			<div id="nxtaf-coupons-notice" class="notice" hidden>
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
					<label class="screen-reader-text" for="nxtaf-coupon-search"><?php esc_html_e( 'Search coupons', 'nxt-affiliate' ); ?></label>
					<input
						type="search"
						id="nxtaf-coupon-search"
						name="search"
						placeholder="<?php echo esc_attr( $search_placeholder ); ?>"
						value="<?php echo esc_attr( isset( $filters['search'] ) ? $filters['search'] : '' ); ?>"
					/>

					<?php if ( ! $is_unassigned ) : ?>
						<select name="mapping_status">
							<option value=""><?php esc_html_e( 'Any mapping status', 'nxt-affiliate' ); ?></option>
							<?php foreach ( $mapping_statuses as $status_key => $status_label ) : ?>
								<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( isset( $filters['mapping_status'] ) ? $filters['mapping_status'] : '', $status_key ); ?>>
									<?php echo esc_html( $status_label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					<?php endif; ?>

					<select name="coupon_status">
						<option value=""><?php esc_html_e( 'Any WooCommerce status', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $coupon_statuses as $status_key => $status_label ) : ?>
							<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( isset( $filters['coupon_status'] ) ? $filters['coupon_status'] : '', $status_key ); ?>>
								<?php echo esc_html( $status_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<?php if ( ! $is_unassigned ) : ?>
						<select name="affiliate_id">
							<option value="0"><?php esc_html_e( 'Any affiliate', 'nxt-affiliate' ); ?></option>
							<?php foreach ( $affiliate_opts as $affiliate_option ) : ?>
								<option value="<?php echo esc_attr( (string) $affiliate_option['id'] ); ?>" <?php selected( isset( $filters['affiliate_id'] ) ? absint( $filters['affiliate_id'] ) : 0, $affiliate_option['id'] ); ?>>
									<?php echo esc_html( $affiliate_option['label'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					<?php endif; ?>

					<select name="discount_type">
						<option value=""><?php esc_html_e( 'Any discount type', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $discount_types as $discount_key => $discount_label ) : ?>
							<option value="<?php echo esc_attr( $discount_key ); ?>" <?php selected( isset( $filters['discount_type'] ) ? $filters['discount_type'] : '', $discount_key ); ?>>
								<?php echo esc_html( $discount_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<select name="expiry_state">
						<?php foreach ( $expiry_states as $state_key => $state_label ) : ?>
							<option value="<?php echo esc_attr( $state_key ); ?>" <?php selected( isset( $filters['expiry_state'] ) ? $filters['expiry_state'] : '', $state_key ); ?>>
								<?php echo esc_html( $state_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<?php if ( ! $is_unassigned ) : ?>
						<input type="date" name="date_from" value="<?php echo esc_attr( isset( $filters['date_from'] ) ? $filters['date_from'] : '' ); ?>" />
						<input type="date" name="date_to" value="<?php echo esc_attr( isset( $filters['date_to'] ) ? $filters['date_to'] : '' ); ?>" />
					<?php endif; ?>
					<button type="submit" class="button"><?php esc_html_e( 'Filter', 'nxt-affiliate' ); ?></button>
					<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => $page_slug ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Reset', 'nxt-affiliate' ); ?></a>
					<button type="button" class="button" id="nxtaf-sync-coupons" <?php disabled( ! $woo_available ); ?>><?php esc_html_e( 'Sync with WooCommerce Coupons', 'nxt-affiliate' ); ?></button>
				</div>

				<?php if ( ! $is_unassigned ) : ?>
					<div class="nxtaf-toolbar__bulk">
						<label class="screen-reader-text" for="nxtaf-coupon-bulk-action"><?php esc_html_e( 'Bulk actions', 'nxt-affiliate' ); ?></label>
						<select id="nxtaf-coupon-bulk-action">
							<option value=""><?php esc_html_e( 'Bulk actions', 'nxt-affiliate' ); ?></option>
							<?php foreach ( $bulk_actions as $action_key => $action_label ) : ?>
								<option value="<?php echo esc_attr( $action_key ); ?>"><?php echo esc_html( $action_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<button type="button" class="button action" id="nxtaf-apply-coupon-bulk-action"><?php esc_html_e( 'Apply', 'nxt-affiliate' ); ?></button>
					</div>
				<?php endif; ?>
			</form>

			<div class="nxtaf-table-wrap">
				<table class="wp-list-table widefat striped table-view-list nxtaf-table">
					<thead>
						<tr>
							<th scope="col" class="manage-column check-column">
								<?php if ( ! $is_unassigned ) : ?>
									<input type="checkbox" id="nxtaf-coupon-select-all" />
								<?php endif; ?>
							</th>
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
								<td colspan="<?php echo esc_attr( (string) ( count( $columns ) + 1 ) ); ?>" class="nxtaf-empty-state">
									<?php esc_html_e( 'No coupons matched your current filters.', 'nxt-affiliate' ); ?>
								</td>
							</tr>
						<?php else : ?>
							<?php foreach ( $items as $item ) : ?>
								<?php self::render_table_row( $item, $columns, $visible_columns, $page_slug, $is_unassigned ); ?>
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
			<button type="button" class="button" id="nxtaf-coupon-column-toggle"><?php esc_html_e( 'Columns', 'nxt-affiliate' ); ?></button>
			<div id="nxtaf-coupon-column-chooser" class="nxtaf-column-chooser" hidden>
				<p class="description"><?php esc_html_e( 'Choose which coupon columns stay visible for your admin account.', 'nxt-affiliate' ); ?></p>
				<div class="nxtaf-column-chooser__grid">
					<?php foreach ( $columns as $column_key => $column_label ) : ?>
						<label class="nxtaf-column-chooser__item">
							<input
								type="checkbox"
								class="nxtaf-coupon-column-toggle"
								value="<?php echo esc_attr( $column_key ); ?>"
								<?php checked( in_array( $column_key, $visible_columns, true ) ); ?>
								<?php disabled( 'actions' === $column_key ); ?>
							/>
							<span><?php echo esc_html( $column_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="nxtaf-column-chooser__actions">
					<button type="button" class="button" id="nxtaf-reset-coupon-columns"><?php esc_html_e( 'Reset', 'nxt-affiliate' ); ?></button>
					<button type="button" class="button button-primary" id="nxtaf-save-coupon-columns"><?php esc_html_e( 'Save Columns', 'nxt-affiliate' ); ?></button>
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
	 * @param bool   $is_unassigned_view Whether the Unassigned tab is active.
	 * @return void
	 */
	protected static function render_table_row( $item, $columns, $visible_columns, $page_slug, $is_unassigned_view ) {
		$mapping_id     = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
		$coupon_id      = isset( $item['coupon_id'] ) ? absint( $item['coupon_id'] ) : 0;
		$is_mapping     = 'mapping' === ( isset( $item['record_type'] ) ? $item['record_type'] : 'mapping' );
		$primary_column = self::get_primary_column( $columns, $visible_columns );
		?>
		<tr data-mapping-id="<?php echo esc_attr( (string) $mapping_id ); ?>" data-coupon-id="<?php echo esc_attr( (string) $coupon_id ); ?>">
			<th scope="row" class="check-column">
				<?php if ( ! $is_unassigned_view && $is_mapping ) : ?>
					<input type="checkbox" class="nxtaf-coupon-row-check" value="<?php echo esc_attr( (string) $mapping_id ); ?>" />
				<?php endif; ?>
			</th>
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
		$mapping_id   = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
		$coupon_id    = isset( $item['coupon_id'] ) ? absint( $item['coupon_id'] ) : 0;
		$view_url     = add_query_arg(
			array_filter(
				array(
					'page'       => $page_slug,
					'action'     => 'view',
					'mapping_id' => $mapping_id,
					'coupon_id'  => $mapping_id > 0 ? null : $coupon_id,
				)
			),
			admin_url( 'admin.php' )
		);
		$edit_url     = add_query_arg(
			array_filter(
				array(
					'page'       => $page_slug,
					'action'     => 'edit',
					'mapping_id' => $mapping_id,
					'coupon_id'  => $mapping_id > 0 ? null : $coupon_id,
				)
			),
			admin_url( 'admin.php' )
		);
		$woo_edit_url = isset( $item['edit_in_woocommerce_url'] ) ? $item['edit_in_woocommerce_url'] : '';

		switch ( $column_key ) {
			case 'coupon_code_snapshot':
				?>
				<strong><a href="<?php echo esc_url( $view_url ); ?>"><?php echo esc_html( isset( $item['coupon_code_display'] ) ? $item['coupon_code_display'] : '' ); ?></a></strong>
				<?php
				break;

			case 'mapping_number':
				self::render_text_value( isset( $item['mapping_number'] ) ? $item['mapping_number'] : '', __( 'Not assigned', 'nxt-affiliate' ) );
				break;

			case 'affiliate':
				self::render_text_value( isset( $item['affiliate_label'] ) ? $item['affiliate_label'] : '', __( 'Unassigned', 'nxt-affiliate' ) );
				break;

			case 'mapping_status':
				printf(
					'<span class="nxtaf-status-badge nxtaf-status-badge--%1$s">%2$s</span>',
					esc_attr( isset( $item['mapping_status'] ) ? $item['mapping_status'] : '' ),
					esc_html( isset( $item['mapping_status_label'] ) ? $item['mapping_status_label'] : '' )
				);
				break;

			case 'coupon_status_snapshot':
				printf(
					'<span class="nxtaf-status-badge nxtaf-status-badge--%1$s">%2$s</span>',
					esc_attr( isset( $item['coupon_status_snapshot'] ) ? $item['coupon_status_snapshot'] : '' ),
					esc_html( isset( $item['coupon_status_snapshot_label'] ) ? $item['coupon_status_snapshot_label'] : '' )
				);
				break;

			case 'discount_type':
				self::render_text_value( isset( $item['discount_type'] ) ? $item['discount_type'] : '', __( 'Unavailable', 'nxt-affiliate' ) );
				break;

			case 'amount':
				self::render_text_value( isset( $item['amount_display'] ) ? $item['amount_display'] : '', __( 'Unavailable', 'nxt-affiliate' ) );
				break;

			case 'expiry_date':
				self::render_text_value( isset( $item['expiry_date_display'] ) ? $item['expiry_date_display'] : '', __( 'No expiry', 'nxt-affiliate' ) );
				break;

			case 'usage_limit':
				self::render_text_value( isset( $item['usage_limit_display'] ) ? $item['usage_limit_display'] : '', __( 'Unlimited', 'nxt-affiliate' ) );
				break;

			case 'usage_count':
				self::render_text_value( isset( $item['usage_count_display'] ) ? $item['usage_count_display'] : '', '0' );
				break;

			case 'notes_preview':
				self::render_text_value( isset( $item['notes_preview'] ) ? $item['notes_preview'] : '', __( 'No notes', 'nxt-affiliate' ) );
				break;

			case 'created_at':
			case 'updated_at':
			case 'last_synced_at':
				echo esc_html( self::format_datetime( isset( $item[ $column_key ] ) ? $item[ $column_key ] : '' ) );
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
			self::render_row_actions( $view_url, $edit_url, $woo_edit_url );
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
		<nav class="tablenav-pages nxtaf-pagination" aria-label="<?php esc_attr_e( 'Coupons pagination', 'nxt-affiliate' ); ?>">
			<span class="displaying-num">
				<?php
				printf(
					/* translators: %d: coupon mapping count */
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
	 * @param string $edit_url Edit URL.
	 * @param string $woo_edit_url WooCommerce edit URL.
	 * @return void
	 */
	protected static function render_row_actions( $view_url, $edit_url, $woo_edit_url ) {
		?>
		<div class="row-actions">
			<span class="view"><a href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View', 'nxt-affiliate' ); ?></a> | </span>
			<span class="edit"><a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit Assignment', 'nxt-affiliate' ); ?></a><?php echo '' !== $woo_edit_url ? ' | ' : ''; ?></span>
			<?php if ( '' !== $woo_edit_url ) : ?>
				<span class="edit"><a href="<?php echo esc_url( $woo_edit_url ); ?>"><?php esc_html_e( 'Edit in WooCommerce', 'nxt-affiliate' ); ?></a></span>
			<?php endif; ?>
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

		foreach ( array( 'tab', 'search', 'mapping_status', 'coupon_status', 'affiliate_id', 'discount_type', 'expiry_state', 'date_from', 'date_to', 'paged' ) as $key ) {
			if ( isset( $filters[ $key ] ) && '' !== (string) $filters[ $key ] ) {
				$query_args[ $key ] = $filters[ $key ];
			}
		}

		return $query_args;
	}
}
