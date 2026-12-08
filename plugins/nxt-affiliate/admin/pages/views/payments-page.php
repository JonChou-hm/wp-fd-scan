<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Payments list page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Payments_Page
 */
class NXTAF_Payments_Page {

	/**
	 * Render the payments list page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$list              = isset( $view_data['list'] ) && is_array( $view_data['list'] ) ? $view_data['list'] : array();
		$filters           = isset( $view_data['filters'] ) && is_array( $view_data['filters'] ) ? $view_data['filters'] : array();
		$columns           = isset( $view_data['columns'] ) && is_array( $view_data['columns'] ) ? $view_data['columns'] : array();
		$visible_columns   = isset( $view_data['visible_columns'] ) && is_array( $view_data['visible_columns'] ) ? $view_data['visible_columns'] : NXTAF_Config::get_default_payment_columns();
		$items             = isset( $list['items'] ) && is_array( $list['items'] ) ? $list['items'] : array();
		$page_title        = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'Payments', 'nxt-affiliate' );
		$page_slug         = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_payments_page_slug();
		$tabs              = isset( $view_data['tabs'] ) && is_array( $view_data['tabs'] ) ? $view_data['tabs'] : NXTAF_Config::get_payment_tabs();
		$status_counts     = isset( $view_data['status_counts'] ) && is_array( $view_data['status_counts'] ) ? $view_data['status_counts'] : array();
		$statuses          = isset( $view_data['statuses'] ) && is_array( $view_data['statuses'] ) ? $view_data['statuses'] : array();
		$payment_methods   = isset( $view_data['payment_methods'] ) && is_array( $view_data['payment_methods'] ) ? $view_data['payment_methods'] : array();
		$affiliate_options = isset( $view_data['affiliate_options'] ) && is_array( $view_data['affiliate_options'] ) ? $view_data['affiliate_options'] : array();
		$active_tab        = isset( $view_data['active_tab'] ) ? $view_data['active_tab'] : 'all';
		$admin_notice      = isset( $view_data['admin_notice'] ) && is_array( $view_data['admin_notice'] ) ? $view_data['admin_notice'] : array();
		$create_url        = add_query_arg(
			array(
				'page'   => $page_slug,
				'action' => 'create',
			),
			admin_url( 'admin.php' )
		);
		?>
		<div class="wrap nxtaf-payments-page">
			<div class="nxtaf-payments-page__header">
				<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
				<a class="page-title-action" href="<?php echo esc_url( $create_url ); ?>"><?php esc_html_e( 'Create Payment', 'nxt-affiliate' ); ?></a>
			</div>
			<hr class="wp-header-end" />

			<div class="metabox-prefs nxtaf-payments-page__notice-area">
				<div
					id="nxtaf-payments-notice"
					class="notice nxtaf-payments-page__notice <?php echo esc_attr( ! empty( $admin_notice['message'] ) ? ( 'error' === $admin_notice['type'] ? 'notice-error is-dismissible' : 'notice-success is-dismissible' ) : '' ); ?>"
					<?php echo empty( $admin_notice['message'] ) ? 'hidden' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static hidden attribute only. ?>
				>
					<p class="nxtaf-admin-notice__message"><?php echo esc_html( ! empty( $admin_notice['message'] ) ? $admin_notice['message'] : '' ); ?></p>
				</div>
			</div>

			<div class="nxtaf-payments-page__body">
				<p class="description">
					<?php esc_html_e( 'Review payout batches, settlement status, and which approved commissions have already been grouped into draft or paid affiliate payouts.', 'nxt-affiliate' ); ?>
				</p>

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
						<label class="screen-reader-text" for="nxtaf-payment-search"><?php esc_html_e( 'Search payments', 'nxt-affiliate' ); ?></label>
						<input
							type="search"
							id="nxtaf-payment-search"
							name="search"
							placeholder="<?php esc_attr_e( 'Search by payment ID, affiliate, or reference number', 'nxt-affiliate' ); ?>"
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

						<select name="payment_method">
							<option value=""><?php esc_html_e( 'Any payment method', 'nxt-affiliate' ); ?></option>
							<?php foreach ( $payment_methods as $method_key => $method_label ) : ?>
								<option value="<?php echo esc_attr( $method_key ); ?>" <?php selected( isset( $filters['payment_method'] ) ? $filters['payment_method'] : '', $method_key ); ?>>
									<?php echo esc_html( $method_label ); ?>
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

						<input
							type="text"
							name="currency"
							placeholder="<?php esc_attr_e( 'Currency', 'nxt-affiliate' ); ?>"
							value="<?php echo esc_attr( isset( $filters['currency'] ) ? $filters['currency'] : '' ); ?>"
						/>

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
										<?php esc_html_e( 'No payments matched your current filters.', 'nxt-affiliate' ); ?>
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
			<button type="button" class="button" id="nxtaf-payment-column-toggle"><?php esc_html_e( 'Columns', 'nxt-affiliate' ); ?></button>
			<div id="nxtaf-payment-column-chooser" class="nxtaf-column-chooser" hidden>
				<p class="description"><?php esc_html_e( 'Choose which payment columns stay visible for your admin account.', 'nxt-affiliate' ); ?></p>
				<div class="nxtaf-column-chooser__grid">
					<?php foreach ( $columns as $column_key => $column_label ) : ?>
						<label class="nxtaf-column-chooser__item">
							<input
								type="checkbox"
								class="nxtaf-payment-column-toggle"
								value="<?php echo esc_attr( $column_key ); ?>"
								<?php checked( in_array( $column_key, $visible_columns, true ) ); ?>
								<?php disabled( 'actions' === $column_key ); ?>
							/>
							<span><?php echo esc_html( $column_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="nxtaf-column-chooser__actions">
					<button type="button" class="button" id="nxtaf-reset-payment-columns"><?php esc_html_e( 'Reset', 'nxt-affiliate' ); ?></button>
					<button type="button" class="button button-primary" id="nxtaf-save-payment-columns"><?php esc_html_e( 'Save Columns', 'nxt-affiliate' ); ?></button>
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
		$payment_id     = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
		$primary_column = self::get_primary_column( $columns, $visible_columns );
		?>
		<tr data-payment-id="<?php echo esc_attr( (string) $payment_id ); ?>">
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
		$payment_id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
		$view_url   = add_query_arg(
			array(
				'page'       => $page_slug,
				'action'     => 'view',
				'payment_id' => $payment_id,
			),
			admin_url( 'admin.php' )
		);

		switch ( $column_key ) {
			case 'payment_number':
				?>
				<strong><a href="<?php echo esc_url( $view_url ); ?>"><?php echo esc_html( isset( $item['payment_number'] ) ? $item['payment_number'] : '' ); ?></a></strong>
				<?php
				break;

			case 'created_at':
			case 'updated_at':
			case 'paid_at':
				echo esc_html( self::format_datetime( isset( $item[ $column_key ] ) ? $item[ $column_key ] : '' ) );
				break;

			case 'affiliate':
				self::render_text_value( isset( $item['affiliate_label'] ) ? $item['affiliate_label'] : '', __( 'Unknown affiliate', 'nxt-affiliate' ) );
				break;

			case 'gross_amount':
				self::render_amount_value( isset( $item['gross_display'] ) ? $item['gross_display'] : '', __( 'Not available', 'nxt-affiliate' ), 'gross' );
				break;

			case 'net_amount':
				self::render_amount_value( isset( $item['net_display'] ) ? $item['net_display'] : '', __( 'Not available', 'nxt-affiliate' ), 'net' );
				break;

			case 'adjustment_amount':
				self::render_amount_value( isset( $item['adjustment_display'] ) ? $item['adjustment_display'] : '', __( 'Not available', 'nxt-affiliate' ), 'adjustment' );
				break;

			case 'payment_method':
				self::render_text_value( isset( $item['method_label'] ) ? $item['method_label'] : '', __( 'Not set yet', 'nxt-affiliate' ) );
				break;

			case 'status':
				printf(
					'<span class="nxtaf-status-badge nxtaf-status-badge--%1$s">%2$s</span>',
					esc_attr( isset( $item['status'] ) ? $item['status'] : '' ),
					esc_html( isset( $item['status_label'] ) ? $item['status_label'] : '' )
				);
				break;

			case 'paid_by':
				self::render_text_value( isset( $item['paid_by_label'] ) ? $item['paid_by_label'] : '', __( 'Not available', 'nxt-affiliate' ) );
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
		$available_actions = self::get_table_actions( isset( $item['available_actions'] ) && is_array( $item['available_actions'] ) ? $item['available_actions'] : array() );
		$payment_id        = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
		$separator_needed  = false;

		if ( empty( $available_actions ) ) {
			return;
		}
		?>
		<div class="row-actions">
			<?php foreach ( $available_actions as $action_key => $action_label ) : ?>
				<?php if ( $separator_needed ) : ?>
					<span class="separator"> | </span>
				<?php endif; ?>
				<?php if ( 'view' === $action_key ) : ?>
					<span class="view"><a href="<?php echo esc_url( $view_url ); ?>"><?php echo esc_html( $action_label ); ?></a></span>
				<?php else : ?>
					<span class="<?php echo esc_attr( $action_key ); ?>">
						<a href="#" class="nxtaf-payment-action-link" data-payment-id="<?php echo esc_attr( (string) $payment_id ); ?>" data-action-type="<?php echo esc_attr( $action_key ); ?>" data-payment-method="<?php echo esc_attr( isset( $item['payment_method'] ) ? $item['payment_method'] : '' ); ?>"><?php echo esc_html( $action_label ); ?></a>
					</span>
				<?php endif; ?>
				<?php $separator_needed = true; ?>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render action buttons in the dedicated Actions column.
	 *
	 * @param array  $item Row data.
	 * @param string $view_url View URL.
	 * @return void
	 */
	protected static function render_action_buttons( $item, $view_url ) {
		$available_actions = self::get_table_actions( isset( $item['available_actions'] ) && is_array( $item['available_actions'] ) ? $item['available_actions'] : array() );
		$payment_id        = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
		?>
		<div class="nxtaf-row-actions">
			<?php foreach ( $available_actions as $action_key => $action_label ) : ?>
				<?php if ( 'view' === $action_key ) : ?>
					<a class="button button-small" href="<?php echo esc_url( $view_url ); ?>"><?php echo esc_html( $action_label ); ?></a>
				<?php else : ?>
					<a class="button button-small nxtaf-payment-action-link" href="#" data-payment-id="<?php echo esc_attr( (string) $payment_id ); ?>" data-action-type="<?php echo esc_attr( $action_key ); ?>" data-payment-method="<?php echo esc_attr( isset( $item['payment_method'] ) ? $item['payment_method'] : '' ); ?>">
						<?php echo esc_html( $action_label ); ?>
					</a>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
		<?php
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
		<nav class="tablenav-pages nxtaf-pagination" aria-label="<?php esc_attr_e( 'Payments pagination', 'nxt-affiliate' ); ?>">
			<span class="displaying-num">
				<?php
				printf(
					/* translators: %d: payment count */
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
	 * Render one colored amount value with fallback text.
	 *
	 * @param string $value Value.
	 * @param string $fallback Fallback text.
	 * @param string $tone Tone key.
	 * @return void
	 */
	protected static function render_amount_value( $value, $fallback, $tone ) {
		if ( '' === $value ) {
			self::render_text_value( $value, $fallback );
			return;
		}

		printf(
			'<span class="nxtaf-payment-amount nxtaf-payment-amount--%1$s">%2$s</span>',
			esc_attr( sanitize_html_class( $tone ) ),
			esc_html( $value )
		);
	}

	/**
	 * Get the row actions allowed on the payments table.
	 *
	 * @param array $available_actions Available actions.
	 * @return array<string, string>
	 */
	protected static function get_table_actions( $available_actions ) {
		$allowed = array( 'view', 'mark_paid', 'move_to_hold', 'resume' );
		$actions = array();

		foreach ( (array) $available_actions as $action_key => $action_label ) {
			if ( in_array( $action_key, $allowed, true ) ) {
				$actions[ $action_key ] = $action_label;
			}
		}

		return $actions;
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

		return 'payment_number';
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
