<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Affiliates list page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Affiliates_Page
 */
class NXTAF_Affiliates_Page {

	/**
	 * Render the affiliates list page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$list            = isset( $view_data['list'] ) && is_array( $view_data['list'] ) ? $view_data['list'] : array();
		$filters         = isset( $view_data['filters'] ) && is_array( $view_data['filters'] ) ? $view_data['filters'] : array();
		$columns         = isset( $view_data['columns'] ) && is_array( $view_data['columns'] ) ? $view_data['columns'] : array();
		$visible_columns = isset( $view_data['visible_columns'] ) && is_array( $view_data['visible_columns'] ) ? $view_data['visible_columns'] : NXTAF_Config::get_default_affiliate_columns();
		$items           = isset( $list['items'] ) && is_array( $list['items'] ) ? $list['items'] : array();
		$page_title      = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'Affiliates', 'nxt-affiliate' );
		$page_slug       = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_affiliates_page_slug();
		$active_status   = isset( $view_data['active_status'] ) ? $view_data['active_status'] : 'all';
		$statuses        = isset( $view_data['statuses'] ) ? $view_data['statuses'] : array();
		$status_counts   = isset( $view_data['status_counts'] ) ? $view_data['status_counts'] : array();
		$bulk_actions    = isset( $view_data['bulk_actions'] ) ? $view_data['bulk_actions'] : array();
		$portal_statuses = isset( $view_data['portal_statuses'] ) ? $view_data['portal_statuses'] : array();
		$source_types    = isset( $view_data['source_types'] ) ? $view_data['source_types'] : array();
		$linked_options  = isset( $view_data['linked_user_options'] ) ? $view_data['linked_user_options'] : array();
		$is_trash_view   = ! empty( $view_data['is_trash_view'] );
		?>
		<div class="wrap nxtaf-affiliates-page">
			<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
			<p class="description">
				<?php
				echo esc_html(
					$is_trash_view
						? __( 'Restore trashed affiliates or delete them permanently after resolver safety checks pass.', 'nxt-affiliate' )
						: __( 'Manage approved affiliates, referral codes, statuses, and portal access in one place.', 'nxt-affiliate' )
				);
				?>
			</p>

			<div id="nxtaf-affiliates-notice" class="notice" hidden>
				<p class="nxtaf-admin-notice__message"></p>
			</div>

			<div class="nxtaf-status-bar">
				<?php self::render_status_tabs( $page_slug, $statuses, $status_counts, $active_status, $filters ); ?>
				<div class="nxtaf-status-bar__actions">
					<?php self::render_column_visibility_control( $columns, $visible_columns ); ?>
				</div>
			</div>

			<form class="nxtaf-toolbar" method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( $page_slug ); ?>" />

				<div class="nxtaf-toolbar__filters">
					<label class="screen-reader-text" for="nxtaf-affiliate-search"><?php esc_html_e( 'Search affiliates', 'nxt-affiliate' ); ?></label>
					<input
						type="search"
						id="nxtaf-affiliate-search"
						name="search"
						placeholder="<?php esc_attr_e( 'Search by ID, name, email, referral code, phone, WhatsApp, or website', 'nxt-affiliate' ); ?>"
						value="<?php echo esc_attr( isset( $filters['search'] ) ? $filters['search'] : '' ); ?>"
					/>

					<select name="affiliate_status">
						<option value="all"><?php esc_html_e( 'All statuses', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $statuses as $status_key => $status_label ) : ?>
							<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( $active_status, $status_key ); ?>>
								<?php echo esc_html( $status_label ); ?>
							</option>
						<?php endforeach; ?>
						<option value="trash" <?php selected( $active_status, 'trash' ); ?>><?php esc_html_e( 'Trash', 'nxt-affiliate' ); ?></option>
					</select>

					<select name="portal_status">
						<option value=""><?php esc_html_e( 'Any portal status', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $portal_statuses as $status_key => $status_label ) : ?>
							<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( isset( $filters['portal_status'] ) ? $filters['portal_status'] : '', $status_key ); ?>>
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

					<select name="linked_user">
						<?php foreach ( $linked_options as $linked_key => $linked_label ) : ?>
							<option value="<?php echo esc_attr( $linked_key ); ?>" <?php selected( isset( $filters['linked_user'] ) ? $filters['linked_user'] : '', $linked_key ); ?>>
								<?php echo esc_html( $linked_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<input type="date" name="date_from" value="<?php echo esc_attr( isset( $filters['date_from'] ) ? $filters['date_from'] : '' ); ?>" />
					<input type="date" name="date_to" value="<?php echo esc_attr( isset( $filters['date_to'] ) ? $filters['date_to'] : '' ); ?>" />

					<button type="submit" class="button"><?php esc_html_e( 'Filter', 'nxt-affiliate' ); ?></button>
					<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => $page_slug ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Reset', 'nxt-affiliate' ); ?></a>
				</div>

				<div class="nxtaf-toolbar__bulk">
					<label class="screen-reader-text" for="nxtaf-affiliate-bulk-action"><?php esc_html_e( 'Bulk actions', 'nxt-affiliate' ); ?></label>
					<select id="nxtaf-affiliate-bulk-action">
						<option value=""><?php esc_html_e( 'Bulk actions', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $bulk_actions as $action_key => $action_label ) : ?>
							<option value="<?php echo esc_attr( $action_key ); ?>"><?php echo esc_html( $action_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="button" class="button action" id="nxtaf-apply-affiliate-bulk-action"><?php esc_html_e( 'Apply', 'nxt-affiliate' ); ?></button>
				</div>
			</form>

			<div class="nxtaf-table-wrap">
				<table class="wp-list-table widefat striped table-view-list nxtaf-table">
					<thead>
						<tr>
							<th scope="col" class="manage-column check-column">
								<input type="checkbox" id="nxtaf-affiliate-select-all" />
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
									<?php echo esc_html( $is_trash_view ? __( 'Trash is empty right now.', 'nxt-affiliate' ) : __( 'No affiliates matched your current filters.', 'nxt-affiliate' ) ); ?>
								</td>
							</tr>
						<?php else : ?>
							<?php foreach ( $items as $affiliate ) : ?>
								<?php self::render_table_row( $affiliate, $columns, $visible_columns, $page_slug ); ?>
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
	 * Render status tabs.
	 *
	 * @param string $page_slug Page slug.
	 * @param array  $statuses Status map.
	 * @param array  $counts Status counts.
	 * @param string $active_status Active status.
	 * @param array  $filters Current filters.
	 * @return void
	 */
	protected static function render_status_tabs( $page_slug, $statuses, $counts, $active_status, $filters ) {
		$tabs      = array( 'all' => __( 'All', 'nxt-affiliate' ) ) + $statuses + array( 'trash' => __( 'Trash', 'nxt-affiliate' ) );
		$base_args = self::build_query_args( $filters );
		unset( $base_args['paged'] );
		?>
		<ul class="subsubsub nxtaf-status-tabs">
			<?php foreach ( $tabs as $status_key => $status_label ) : ?>
				<?php
				$tab_args                     = $base_args;
				$tab_args['affiliate_status'] = $status_key;
				$tab_url                      = add_query_arg(
					array_merge(
						array(
							'page' => $page_slug,
						),
						$tab_args
					),
					admin_url( 'admin.php' )
				);
				$is_current                   = $active_status === $status_key;
				$count                        = isset( $counts[ $status_key ] ) ? (int) $counts[ $status_key ] : 0;
				?>
				<li>
					<a class="<?php echo esc_attr( $is_current ? 'current' : '' ); ?>" href="<?php echo esc_url( $tab_url ); ?>">
						<?php echo esc_html( $status_label ); ?>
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
			<button type="button" class="button" id="nxtaf-affiliate-column-toggle"><?php esc_html_e( 'Columns', 'nxt-affiliate' ); ?></button>
			<div id="nxtaf-affiliate-column-chooser" class="nxtaf-column-chooser" hidden>
				<p class="description"><?php esc_html_e( 'Choose which affiliate columns stay visible for your admin account.', 'nxt-affiliate' ); ?></p>
				<div class="nxtaf-column-chooser__grid">
					<?php foreach ( $columns as $column_key => $column_label ) : ?>
						<label class="nxtaf-column-chooser__item">
							<input
								type="checkbox"
								class="nxtaf-affiliate-column-toggle"
								value="<?php echo esc_attr( $column_key ); ?>"
								<?php checked( in_array( $column_key, $visible_columns, true ) ); ?>
								<?php disabled( 'actions' === $column_key ); ?>
							/>
							<span><?php echo esc_html( $column_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="nxtaf-column-chooser__actions">
					<button type="button" class="button" id="nxtaf-reset-affiliate-columns"><?php esc_html_e( 'Reset', 'nxt-affiliate' ); ?></button>
					<button type="button" class="button button-primary" id="nxtaf-save-affiliate-columns"><?php esc_html_e( 'Save Columns', 'nxt-affiliate' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a main row and quick edit row.
	 *
	 * @param array  $affiliate Affiliate data.
	 * @param array  $columns Columns.
	 * @param array  $visible_columns Visible columns.
	 * @param string $page_slug Page slug.
	 * @return void
	 */
	protected static function render_table_row( $affiliate, $columns, $visible_columns, $page_slug ) {
		$affiliate_id   = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;
		$primary_column = self::get_primary_column( $columns, $visible_columns );
		?>
		<tr data-affiliate-id="<?php echo esc_attr( (string) $affiliate_id ); ?>">
			<th scope="row" class="check-column">
				<input type="checkbox" class="nxtaf-affiliate-row-check" value="<?php echo esc_attr( (string) $affiliate_id ); ?>" />
			</th>
			<?php foreach ( $columns as $column_key => $column_label ) : ?>
				<?php unset( $column_label ); ?>
				<td class="<?php echo esc_attr( self::get_column_class( $column_key, $visible_columns ) ); ?>">
					<?php self::render_table_cell( $affiliate, $column_key, $page_slug, $primary_column ); ?>
				</td>
			<?php endforeach; ?>
		</tr>
		<tr class="nxtaf-affiliate-quick-edit-row" data-affiliate-id="<?php echo esc_attr( (string) $affiliate_id ); ?>" hidden>
			<td colspan="<?php echo esc_attr( (string) ( count( $columns ) + 1 ) ); ?>">
				<div class="nxtaf-affiliate-quick-edit">
					<div class="nxtaf-affiliate-quick-edit__grid">
						<label>
							<span><?php esc_html_e( 'Affiliate Status', 'nxt-affiliate' ); ?></span>
							<select class="nxtaf-affiliate-quick-status">
								<?php foreach ( NXTAF_Config::get_affiliate_statuses() as $status_key => $status_label ) : ?>
									<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( isset( $affiliate['affiliate_status'] ) ? $affiliate['affiliate_status'] : '', $status_key ); ?>>
										<?php echo esc_html( $status_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</label>
						<label>
							<span><?php esc_html_e( 'Portal Status', 'nxt-affiliate' ); ?></span>
							<select class="nxtaf-affiliate-quick-portal">
								<?php foreach ( NXTAF_Config::get_portal_statuses() as $status_key => $status_label ) : ?>
									<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( isset( $affiliate['portal_status'] ) ? $affiliate['portal_status'] : '', $status_key ); ?>>
										<?php echo esc_html( $status_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</label>
					</div>
					<div class="nxtaf-affiliate-quick-edit__actions">
						<button type="button" class="button button-primary nxtaf-save-quick-affiliate" data-id="<?php echo esc_attr( (string) $affiliate_id ); ?>">
							<?php esc_html_e( 'Save', 'nxt-affiliate' ); ?>
						</button>
						<button type="button" class="button nxtaf-cancel-quick-affiliate"><?php esc_html_e( 'Cancel', 'nxt-affiliate' ); ?></button>
					</div>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render one table cell.
	 *
	 * @param array  $affiliate Affiliate data.
	 * @param string $column_key Column key.
	 * @param string $page_slug Page slug.
	 * @param string $primary_column Primary visible column key.
	 * @return void
	 */
	protected static function render_table_cell( $affiliate, $column_key, $page_slug, $primary_column ) {
		$affiliate_id = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;
		$view_url     = add_query_arg(
			array(
				'page'         => $page_slug,
				'action'       => 'view',
				'affiliate_id' => $affiliate_id,
			),
			admin_url( 'admin.php' )
		);
		$edit_url     = add_query_arg(
			array(
				'page'         => $page_slug,
				'action'       => 'edit',
				'affiliate_id' => $affiliate_id,
			),
			admin_url( 'admin.php' )
		);
		$is_trashed   = ! empty( $affiliate['is_trashed'] );
		$trash_url    = add_query_arg(
			array(
				'page'             => $page_slug,
				'affiliate_status' => 'trash',
			),
			admin_url( 'admin.php' )
		);
		$live_url     = add_query_arg(
			array(
				'page' => $page_slug,
			),
			admin_url( 'admin.php' )
		);

		switch ( $column_key ) {
			case 'affiliate_number':
				?>
				<strong><a href="<?php echo esc_url( $view_url ); ?>"><?php echo esc_html( isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : '' ); ?></a></strong>
				<?php
				break;

			case 'joined_date':
			case 'approved_at':
				echo esc_html( self::format_datetime( isset( $affiliate[ 'joined_date' === $column_key ? 'created_at' : $column_key ] ) ? $affiliate[ 'joined_date' === $column_key ? 'created_at' : $column_key ] : '' ) );
				break;

			case 'website_profile_url':
				if ( ! empty( $affiliate['website_profile_url'] ) ) {
					printf(
						'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
						esc_url( $affiliate['website_profile_url'] ),
						esc_html( self::shorten_text( $affiliate['website_profile_url'] ) )
					);
				} else {
					self::render_text_value( '', __( 'Not provided', 'nxt-affiliate' ) );
				}
				break;

			case 'affiliate_status':
				printf(
					'<span class="nxtaf-status-badge nxtaf-status-badge--%1$s">%2$s</span>',
					esc_attr( isset( $affiliate['display_affiliate_status'] ) ? $affiliate['display_affiliate_status'] : '' ),
					esc_html( isset( $affiliate['display_affiliate_status_label'] ) ? $affiliate['display_affiliate_status_label'] : '' )
				);

				if ( ! empty( $affiliate['is_trashed'] ) ) {
					echo '<div class="nxtaf-status-detail">' . esc_html__( 'Previous:', 'nxt-affiliate' ) . ' ' . esc_html( isset( $affiliate['previous_affiliate_status_label'] ) ? $affiliate['previous_affiliate_status_label'] : '' ) . '</div>';
				}
				break;

			case 'portal_status':
				printf(
					'<span class="nxtaf-status-badge nxtaf-status-badge--%1$s">%2$s</span>',
					esc_attr( isset( $affiliate['display_portal_status'] ) ? $affiliate['display_portal_status'] : '' ),
					esc_html( isset( $affiliate['display_portal_status_label'] ) ? $affiliate['display_portal_status_label'] : '' )
				);

				if ( ! empty( $affiliate['is_trashed'] ) ) {
					echo '<div class="nxtaf-status-detail">' . esc_html__( 'Previous:', 'nxt-affiliate' ) . ' ' . esc_html( isset( $affiliate['previous_portal_status_label'] ) ? $affiliate['previous_portal_status_label'] : '' ) . '</div>';
				}
				break;

			case 'source_type':
				self::render_text_value( isset( $affiliate['source_type_label'] ) ? $affiliate['source_type_label'] : '', __( 'Not provided', 'nxt-affiliate' ) );
				break;

			case 'linked_user':
				self::render_text_value( isset( $affiliate['linked_user_label'] ) ? $affiliate['linked_user_label'] : '', __( 'Not linked', 'nxt-affiliate' ) );
				break;

			case 'username':
				self::render_text_value( isset( $affiliate['display_username'] ) ? $affiliate['display_username'] : '', __( 'Not provided', 'nxt-affiliate' ) );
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
					isset( $affiliate[ $column_key ] ) ? (string) $affiliate[ $column_key ] : '',
					__( 'Not provided', 'nxt-affiliate' )
				);
				break;
		}

		if ( $column_key === $primary_column ) {
			self::render_row_actions( $affiliate_id, $is_trashed, $view_url, $edit_url, $live_url, $trash_url );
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
		<nav class="tablenav-pages nxtaf-pagination" aria-label="<?php esc_attr_e( 'Affiliates pagination', 'nxt-affiliate' ); ?>">
			<span class="displaying-num">
				<?php
				printf(
					/* translators: %d: affiliate count */
					esc_html__( '%d affiliates', 'nxt-affiliate' ),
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
	 * Render a text value with a fallback.
	 *
	 * @param string $value Value.
	 * @param string $fallback Fallback.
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
	 * @param int    $affiliate_id Affiliate ID.
	 * @param bool   $is_trashed Whether the affiliate is trashed.
	 * @param string $view_url View URL.
	 * @param string $edit_url Edit URL.
	 * @param string $live_url Live list URL.
	 * @param string $trash_url Trash list URL.
	 * @return void
	 */
	protected static function render_row_actions( $affiliate_id, $is_trashed, $view_url, $edit_url, $live_url, $trash_url ) {
		?>
		<div class="row-actions">
			<?php if ( $is_trashed ) : ?>
				<span class="view"><a href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View', 'nxt-affiliate' ); ?></a> | </span>
				<span class="restore"><a href="#" class="nxtaf-run-affiliate-action" data-action="restore" data-id="<?php echo esc_attr( (string) $affiliate_id ); ?>" data-redirect-url="<?php echo esc_url( $live_url ); ?>"><?php esc_html_e( 'Restore', 'nxt-affiliate' ); ?></a> | </span>
				<span class="delete"><a href="#" class="nxtaf-run-affiliate-action nxtaf-row-action-delete" data-action="delete_permanently" data-id="<?php echo esc_attr( (string) $affiliate_id ); ?>" data-redirect-url="<?php echo esc_url( $trash_url ); ?>"><?php esc_html_e( 'Delete Permanently', 'nxt-affiliate' ); ?></a></span>
			<?php else : ?>
				<span class="edit"><a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'nxt-affiliate' ); ?></a> | </span>
				<span class="inline"><a href="#" class="nxtaf-open-quick-edit" data-id="<?php echo esc_attr( (string) $affiliate_id ); ?>"><?php esc_html_e( 'Quick Edit', 'nxt-affiliate' ); ?></a> | </span>
				<span class="view"><a href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View', 'nxt-affiliate' ); ?></a></span>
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
	 * Shorten long text.
	 *
	 * @param string $text Text.
	 * @param int    $length Max length.
	 * @return string
	 */
	protected static function shorten_text( $text, $length = 48 ) {
		$text = wp_strip_all_tags( $text );

		if ( strlen( $text ) <= $length ) {
			return $text;
		}

		return substr( $text, 0, $length - 3 ) . '...';
	}

	/**
	 * Build query args from filters.
	 *
	 * @param array $filters Filters.
	 * @return array
	 */
	protected static function build_query_args( $filters ) {
		$query_args = array();

		foreach ( array( 'affiliate_status', 'search', 'portal_status', 'country_region', 'source_type', 'linked_user', 'date_from', 'date_to', 'paged' ) as $key ) {
			if ( isset( $filters[ $key ] ) && '' !== $filters[ $key ] ) {
				$query_args[ $key ] = $filters[ $key ];
			}
		}

		return $query_args;
	}
}
