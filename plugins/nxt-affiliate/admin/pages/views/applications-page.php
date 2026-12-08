<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Applications admin page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Applications_Page
 */
class NXTAF_Applications_Page {

	/**
	 * Render the Applications page.
	 *
	 * @param array $view_data Applications view data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$list            = isset( $view_data['list'] ) && is_array( $view_data['list'] ) ? $view_data['list'] : array();
		$filters         = isset( $view_data['filters'] ) && is_array( $view_data['filters'] ) ? $view_data['filters'] : array();
		$columns         = isset( $view_data['columns'] ) && is_array( $view_data['columns'] ) ? $view_data['columns'] : array();
		$visible_columns = isset( $view_data['visible_columns'] ) && is_array( $view_data['visible_columns'] )
			? $view_data['visible_columns']
			: NXTAF_Config::get_default_visible_columns();
		$items           = isset( $list['items'] ) && is_array( $list['items'] ) ? $list['items'] : array();
		$page_title      = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'Applications', 'nxt-affiliate' );
		$page_slug       = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_applications_page_slug();
		$active_status   = isset( $view_data['active_status'] ) ? $view_data['active_status'] : 'pending';
		$statuses        = isset( $view_data['statuses'] ) && is_array( $view_data['statuses'] ) ? $view_data['statuses'] : array();
		$status_counts   = isset( $view_data['status_counts'] ) && is_array( $view_data['status_counts'] ) ? $view_data['status_counts'] : array();
		$bulk_actions    = isset( $view_data['bulk_actions'] ) && is_array( $view_data['bulk_actions'] ) ? $view_data['bulk_actions'] : array();
		?>
		<div class="wrap nxtaf-applications-page">
			<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
			<p class="description"><?php esc_html_e( 'Review, search, and manage affiliate applications from one place.', 'nxt-affiliate' ); ?></p>

			<div id="nxtaf-admin-notice" class="notice" hidden>
				<p class="nxtaf-admin-notice__message"></p>
			</div>

			<div class="nxtaf-status-bar">
				<?php self::render_status_tabs( $page_slug, $statuses, $status_counts, $active_status, $filters ); ?>
				<div class="nxtaf-status-bar__actions">
					<?php self::render_column_visibility_control( $columns, $visible_columns ); ?>
				</div>
			</div>

			<div class="nxtaf-toolbar">
				<div class="nxtaf-toolbar__bulk">
					<label class="screen-reader-text" for="nxtaf-bulk-action"><?php esc_html_e( 'Bulk actions', 'nxt-affiliate' ); ?></label>
					<select id="nxtaf-bulk-action">
						<option value=""><?php esc_html_e( 'Bulk actions', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $bulk_actions as $action_key => $action_label ) : ?>
							<option value="<?php echo esc_attr( $action_key ); ?>"><?php echo esc_html( $action_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="button" class="button action" id="nxtaf-apply-bulk-action"><?php esc_html_e( 'Apply', 'nxt-affiliate' ); ?></button>
				</div>

				<form class="nxtaf-toolbar__filters" method="get">
					<input type="hidden" name="page" value="<?php echo esc_attr( $page_slug ); ?>" />
					<input type="hidden" name="status" value="<?php echo esc_attr( $active_status ); ?>" />

					<label class="screen-reader-text" for="nxtaf-search"><?php esc_html_e( 'Search applications', 'nxt-affiliate' ); ?></label>
					<input
						type="search"
						id="nxtaf-search"
						name="search"
						placeholder="<?php esc_attr_e( 'Search by ID, name, email, phone, WhatsApp, or URL', 'nxt-affiliate' ); ?>"
						value="<?php echo esc_attr( isset( $filters['search'] ) ? $filters['search'] : '' ); ?>"
					/>

					<label class="screen-reader-text" for="nxtaf-date-from"><?php esc_html_e( 'Applied date from', 'nxt-affiliate' ); ?></label>
					<input
						type="date"
						id="nxtaf-date-from"
						name="date_from"
						value="<?php echo esc_attr( isset( $filters['date_from'] ) ? $filters['date_from'] : '' ); ?>"
					/>

					<label class="screen-reader-text" for="nxtaf-date-to"><?php esc_html_e( 'Applied date to', 'nxt-affiliate' ); ?></label>
					<input
						type="date"
						id="nxtaf-date-to"
						name="date_to"
						value="<?php echo esc_attr( isset( $filters['date_to'] ) ? $filters['date_to'] : '' ); ?>"
					/>

					<button type="button" class="button" id="nxtaf-reset-filters"><?php esc_html_e( 'Reset', 'nxt-affiliate' ); ?></button>
				</form>
			</div>

			<div class="nxtaf-table-wrap">
				<table class="wp-list-table widefat striped table-view-list nxtaf-table">
					<thead>
						<tr>
							<th scope="col" class="manage-column check-column">
								<input type="checkbox" id="nxtaf-select-all" />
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
									<?php esc_html_e( 'No applications matched your current filters.', 'nxt-affiliate' ); ?>
								</td>
							</tr>
						<?php else : ?>
							<?php foreach ( $items as $application ) : ?>
								<?php self::render_table_row( $application, $columns, $visible_columns ); ?>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<?php self::render_pagination( $page_slug, $filters, $list ); ?>

			<div id="nxtaf-review-drawer-overlay" class="nxtaf-review-drawer__overlay" hidden></div>
			<aside id="nxtaf-review-drawer" class="nxtaf-review-drawer" aria-hidden="true">
				<div class="nxtaf-review-drawer__header">
					<h2><?php esc_html_e( 'Application Review', 'nxt-affiliate' ); ?></h2>
					<button type="button" class="button-link nxtaf-drawer-close" aria-label="<?php esc_attr_e( 'Close review drawer', 'nxt-affiliate' ); ?>">
						<?php esc_html_e( 'Close', 'nxt-affiliate' ); ?>
					</button>
				</div>
				<div id="nxtaf-review-drawer-content" class="nxtaf-review-drawer__body">
					<div class="nxtaf-review-drawer__placeholder">
						<p><?php esc_html_e( 'Select an application to review its full details here.', 'nxt-affiliate' ); ?></p>
					</div>
				</div>
			</aside>
		</div>
		<?php
	}

	/**
	 * Render status tabs.
	 *
	 * @param string $page_slug Page slug.
	 * @param array  $statuses Status labels.
	 * @param array  $counts Status counts.
	 * @param string $active_status Active status.
	 * @param array  $filters Current filters.
	 * @return void
	 */
	protected static function render_status_tabs( $page_slug, $statuses, $counts, $active_status, $filters ) {
		$tabs        = $statuses;
		$tabs['all'] = __( 'All', 'nxt-affiliate' );
		$base_args   = self::build_query_args( $filters );
		unset( $base_args['paged'] );
		?>
		<ul class="subsubsub nxtaf-status-tabs">
			<?php foreach ( $tabs as $status_key => $status_label ) : ?>
				<?php
				$tab_args           = $base_args;
				$tab_args['status'] = $status_key;
				$tab_url            = add_query_arg(
					array_merge(
						array(
							'page' => $page_slug,
						),
						$tab_args
					),
					admin_url( 'admin.php' )
				);
				$is_current         = $active_status === $status_key;
				$count              = isset( $counts[ $status_key ] ) ? (int) $counts[ $status_key ] : 0;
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
	 * @param array $columns Available columns.
	 * @param array $visible_columns Visible columns.
	 * @return void
	 */
	protected static function render_column_visibility_control( $columns, $visible_columns ) {
		?>
		<div class="nxtaf-column-chooser-wrap">
			<button type="button" class="button" id="nxtaf-column-toggle-button"><?php esc_html_e( 'Columns', 'nxt-affiliate' ); ?></button>
			<div id="nxtaf-column-chooser" class="nxtaf-column-chooser" hidden>
				<p class="description"><?php esc_html_e( 'Choose which columns stay visible for your admin account.', 'nxt-affiliate' ); ?></p>
				<div class="nxtaf-column-chooser__grid">
					<?php foreach ( $columns as $column_key => $column_label ) : ?>
						<label class="nxtaf-column-chooser__item">
							<input
								type="checkbox"
								class="nxtaf-column-toggle"
								value="<?php echo esc_attr( $column_key ); ?>"
								<?php checked( in_array( $column_key, $visible_columns, true ) ); ?>
								<?php disabled( 'actions' === $column_key ); ?>
							/>
							<span><?php echo esc_html( $column_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="nxtaf-column-chooser__actions">
					<button type="button" class="button" id="nxtaf-reset-columns"><?php esc_html_e( 'Reset', 'nxt-affiliate' ); ?></button>
					<button type="button" class="button button-primary" id="nxtaf-save-columns"><?php esc_html_e( 'Save Columns', 'nxt-affiliate' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render one table row.
	 *
	 * @param array $application Application data.
	 * @param array $columns Columns.
	 * @param array $visible_columns Visible columns.
	 * @return void
	 */
	protected static function render_table_row( $application, $columns, $visible_columns ) {
		$application_id = isset( $application['id'] ) ? absint( $application['id'] ) : 0;
		?>
		<tr data-application-id="<?php echo esc_attr( (string) $application_id ); ?>">
			<th scope="row" class="check-column">
				<input type="checkbox" class="nxtaf-row-check" value="<?php echo esc_attr( (string) $application_id ); ?>" />
			</th>
			<?php foreach ( $columns as $column_key => $column_label ) : ?>
				<?php unset( $column_label ); ?>
				<td class="<?php echo esc_attr( self::get_column_class( $column_key, $visible_columns ) ); ?>">
					<?php self::render_table_cell( $application, $column_key ); ?>
				</td>
			<?php endforeach; ?>
		</tr>
		<?php
	}

	/**
	 * Render a table cell.
	 *
	 * @param array  $application Application data.
	 * @param string $column_key Column key.
	 * @return void
	 */
	protected static function render_table_cell( $application, $column_key ) {
		switch ( $column_key ) {
			case 'application_number':
				echo '<strong>' . esc_html( isset( $application['application_number'] ) ? $application['application_number'] : '' ) . '</strong>';
				break;

			case 'applied_date':
				echo esc_html( self::format_datetime( isset( $application['applied_date'] ) ? $application['applied_date'] : '' ) );
				break;

			case 'username':
				self::render_text_value(
					isset( $application['display_username'] ) ? $application['display_username'] : '',
					__( 'Not assigned', 'nxt-affiliate' )
				);
				break;

			case 'website_profile_url':
				if ( ! empty( $application['website_profile_url'] ) ) {
					printf(
						'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
						esc_url( $application['website_profile_url'] ),
						esc_html( self::shorten_text( $application['website_profile_url'] ) )
					);
				} else {
					self::render_text_value( '', __( 'Not provided', 'nxt-affiliate' ) );
				}
				break;

			case 'promotion_summary':
				self::render_text_value(
					isset( $application['promotion_summary'] ) ? $application['promotion_summary'] : '',
					__( 'Not provided', 'nxt-affiliate' )
				);
				break;

			case 'status':
				printf(
					'<span class="nxtaf-status-badge nxtaf-status-badge--%1$s">%2$s</span>',
					esc_attr( isset( $application['status'] ) ? $application['status'] : '' ),
					esc_html( isset( $application['status_label'] ) ? $application['status_label'] : '' )
				);
				break;

			case 'actions':
				self::render_row_actions( $application );
				break;

			default:
				self::render_text_value(
					isset( $application[ $column_key ] ) ? (string) $application[ $column_key ] : '',
					__( 'Not provided', 'nxt-affiliate' )
				);
				break;
		}
	}

	/**
	 * Render row actions.
	 *
	 * @param array $application Application data.
	 * @return void
	 */
	protected static function render_row_actions( $application ) {
		$application_id = isset( $application['id'] ) ? absint( $application['id'] ) : 0;
		?>
		<div class="nxtaf-row-actions">
			<button type="button" class="button button-small nxtaf-open-review" data-id="<?php echo esc_attr( (string) $application_id ); ?>">
				<?php esc_html_e( 'Review', 'nxt-affiliate' ); ?>
			</button>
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
		<nav class="tablenav-pages nxtaf-pagination" aria-label="<?php esc_attr_e( 'Applications pagination', 'nxt-affiliate' ); ?>">
			<span class="displaying-num">
				<?php
				printf(
					/* translators: %d: application count */
					esc_html__( '%d applications', 'nxt-affiliate' ),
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
	 * Render the review drawer content.
	 *
	 * @param array $application Application data.
	 * @return void
	 */
	public static function render_review_panel( $application ) {
		$application_id   = isset( $application['id'] ) ? absint( $application['id'] ) : 0;
		$promotion_data   = isset( $application['promotion_data'] ) && is_array( $application['promotion_data'] ) ? $application['promotion_data'] : array();
		$promotion_labels = NXTAF_Config::get_promotion_methods();
		$methods          = isset( $promotion_data['methods'] ) && is_array( $promotion_data['methods'] ) ? $promotion_data['methods'] : array();
		$status_history   = isset( $application['status_history'] ) && is_array( $application['status_history'] ) ? $application['status_history'] : array();
		?>
		<div class="nxtaf-review-card" data-application-id="<?php echo esc_attr( (string) $application_id ); ?>">
			<div class="nxtaf-review-card__sticky">
				<div class="nxtaf-review-card__hero">
					<div>
						<h3><?php echo esc_html( isset( $application['application_number'] ) ? $application['application_number'] : '' ); ?></h3>
						<p><?php echo esc_html( self::format_datetime( isset( $application['applied_date'] ) ? $application['applied_date'] : '' ) ); ?></p>
					</div>
					<span class="nxtaf-status-badge nxtaf-status-badge--<?php echo esc_attr( isset( $application['status'] ) ? $application['status'] : '' ); ?>">
						<?php echo esc_html( isset( $application['status_label'] ) ? $application['status_label'] : '' ); ?>
					</span>
				</div>

				<div class="nxtaf-review-card__actions">
					<div class="nxtaf-status-control">
						<select class="nxtaf-status-select" data-id="<?php echo esc_attr( (string) $application_id ); ?>">
							<option value=""><?php esc_html_e( 'Change Status', 'nxt-affiliate' ); ?></option>
							<option value="approve"><?php esc_html_e( 'Approve', 'nxt-affiliate' ); ?></option>
							<option value="reject"><?php esc_html_e( 'Reject', 'nxt-affiliate' ); ?></option>
							<option value="request_info"><?php esc_html_e( 'Request Info', 'nxt-affiliate' ); ?></option>
							<option value="block"><?php esc_html_e( 'Block', 'nxt-affiliate' ); ?></option>
						</select>
						<button type="button" class="button button-small nxtaf-apply-status-action" data-id="<?php echo esc_attr( (string) $application_id ); ?>">
							<?php esc_html_e( 'Apply', 'nxt-affiliate' ); ?>
						</button>
					</div>
				</div>
			</div>

			<div class="nxtaf-review-grid">
				<section class="nxtaf-review-section">
					<h4><?php esc_html_e( 'Profile', 'nxt-affiliate' ); ?></h4>
					<?php self::render_detail_row( __( 'Full Name', 'nxt-affiliate' ), isset( $application['full_name'] ) ? $application['full_name'] : '' ); ?>
					<?php self::render_detail_row( __( 'Email', 'nxt-affiliate' ), isset( $application['email'] ) ? $application['email'] : '' ); ?>
					<?php self::render_detail_row( __( 'Gender', 'nxt-affiliate' ), isset( $application['gender'] ) ? $application['gender'] : '' ); ?>
					<?php self::render_detail_row( __( 'Username', 'nxt-affiliate' ), isset( $application['display_username'] ) ? $application['display_username'] : '', __( 'Not assigned', 'nxt-affiliate' ) ); ?>
					<?php self::render_detail_row( __( 'Phone Number', 'nxt-affiliate' ), isset( $application['phone_number'] ) ? $application['phone_number'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
					<?php self::render_detail_row( __( 'WhatsApp Number', 'nxt-affiliate' ), isset( $application['whatsapp_number'] ) ? $application['whatsapp_number'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
					<?php self::render_detail_row( __( 'Website / Profile URL', 'nxt-affiliate' ), isset( $application['website_profile_url'] ) ? $application['website_profile_url'] : '', __( 'Not provided', 'nxt-affiliate' ), true ); ?>
				</section>

				<section class="nxtaf-review-section">
					<h4><?php esc_html_e( 'Address', 'nxt-affiliate' ); ?></h4>
					<?php self::render_detail_row( __( 'Address Line 1', 'nxt-affiliate' ), isset( $application['address_line_1'] ) ? $application['address_line_1'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
					<?php self::render_detail_row( __( 'Address Line 2', 'nxt-affiliate' ), isset( $application['address_line_2'] ) ? $application['address_line_2'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
					<?php self::render_detail_row( __( 'Town / City', 'nxt-affiliate' ), isset( $application['town_city'] ) ? $application['town_city'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
					<?php self::render_detail_row( __( 'State / County', 'nxt-affiliate' ), isset( $application['state_county'] ) ? $application['state_county'] : '' ); ?>
					<?php self::render_detail_row( __( 'Country / Region', 'nxt-affiliate' ), isset( $application['country_region'] ) ? $application['country_region'] : '' ); ?>
					<?php self::render_detail_row( __( 'Postcode / ZIP', 'nxt-affiliate' ), isset( $application['postcode_zip'] ) ? $application['postcode_zip'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
				</section>

				<section class="nxtaf-review-section">
					<h4><?php esc_html_e( 'Promotion Plan', 'nxt-affiliate' ); ?></h4>
					<div class="nxtaf-review-list-wrap">
						<strong><?php esc_html_e( 'Methods', 'nxt-affiliate' ); ?></strong>
						<?php if ( empty( $methods ) ) : ?>
							<p class="nxtaf-muted"><?php esc_html_e( 'No promotion methods recorded.', 'nxt-affiliate' ); ?></p>
						<?php else : ?>
							<ul class="nxtaf-review-list">
								<?php foreach ( $methods as $method_key ) : ?>
									<li><?php echo esc_html( isset( $promotion_labels[ $method_key ] ) ? $promotion_labels[ $method_key ] : $method_key ); ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>
					<?php
					self::render_detail_row(
						__( 'Other Promotion Details', 'nxt-affiliate' ),
						isset( $promotion_data['other_details'] ) ? $promotion_data['other_details'] : '',
						__( 'Not provided', 'nxt-affiliate' )
					);
					?>
				</section>

				<section class="nxtaf-review-section">
					<h4><?php esc_html_e( 'Admin Notes', 'nxt-affiliate' ); ?></h4>
					<label class="screen-reader-text" for="nxtaf-admin-note"><?php esc_html_e( 'Admin note', 'nxt-affiliate' ); ?></label>
					<textarea id="nxtaf-admin-note" rows="6"><?php echo esc_textarea( isset( $application['admin_notes'] ) ? $application['admin_notes'] : '' ); ?></textarea>
					<button type="button" class="button button-primary nxtaf-save-note" data-application-id="<?php echo esc_attr( (string) $application_id ); ?>">
						<?php esc_html_e( 'Save Note', 'nxt-affiliate' ); ?>
					</button>
				</section>

				<section class="nxtaf-review-section">
					<h4><?php esc_html_e( 'Status History', 'nxt-affiliate' ); ?></h4>
					<?php if ( empty( $status_history ) ) : ?>
						<p class="nxtaf-muted"><?php esc_html_e( 'No status changes recorded yet.', 'nxt-affiliate' ); ?></p>
					<?php else : ?>
						<div class="nxtaf-status-history">
							<?php foreach ( $status_history as $history_item ) : ?>
								<div class="nxtaf-status-history__item">
									<div class="nxtaf-status-history__summary">
										<strong>
											<?php
											printf(
												/* translators: 1: previous status label, 2: new status label */
												esc_html__( '%1$s to %2$s', 'nxt-affiliate' ),
												isset( $history_item['from_status_label'] ) ? esc_html( $history_item['from_status_label'] ) : esc_html__( 'Unknown', 'nxt-affiliate' ),
												isset( $history_item['to_status_label'] ) ? esc_html( $history_item['to_status_label'] ) : esc_html__( 'Unknown', 'nxt-affiliate' )
											);
											?>
										</strong>
										<span class="nxtaf-muted">
											<?php
											echo esc_html(
												sprintf(
													/* translators: 1: admin label, 2: date time */
													__( 'By %1$s on %2$s', 'nxt-affiliate' ),
													isset( $history_item['changed_by_label'] ) ? $history_item['changed_by_label'] : __( 'System', 'nxt-affiliate' ),
													isset( $history_item['changed_at_display'] ) ? $history_item['changed_at_display'] : __( 'Unknown date', 'nxt-affiliate' )
												)
											);
											?>
										</span>
									</div>
									<?php if ( ! empty( $history_item['reason'] ) ) : ?>
										<div class="nxtaf-status-history__reason">
											<strong><?php esc_html_e( 'Reason', 'nxt-affiliate' ); ?></strong>
											<div><?php echo esc_html( $history_item['reason'] ); ?></div>
										</div>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</section>
			</div>
		</div>
		<?php
	}

	/**
	 * Render one detail row in the review drawer.
	 *
	 * @param string $label Row label.
	 * @param string $value Row value.
	 * @param string $fallback Fallback value.
	 * @param bool   $is_url Whether the value is a URL.
	 * @return void
	 */
	protected static function render_detail_row( $label, $value, $fallback = '', $is_url = false ) {
		$display_value = '' !== $value ? $value : $fallback;
		?>
		<div class="nxtaf-detail-row">
			<strong><?php echo esc_html( $label ); ?></strong>
			<div>
				<?php if ( $is_url && '' !== $value ) : ?>
					<a href="<?php echo esc_url( $value ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $value ); ?></a>
				<?php else : ?>
					<?php echo esc_html( $display_value ); ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a plain text value with fallback text.
	 *
	 * @param string $value Value.
	 * @param string $fallback Fallback.
	 * @return void
	 */
	protected static function render_text_value( $value, $fallback = '' ) {
		if ( '' === $value ) {
			echo '<span class="nxtaf-muted">' . esc_html( $fallback ) . '</span>';
			return;
		}

		echo esc_html( $value );
	}

	/**
	 * Get the CSS class list for a table column.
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
	 * Format a datetime string for display.
	 *
	 * @param string $datetime Datetime string.
	 * @return string
	 */
	protected static function format_datetime( $datetime ) {
		return NXTAF_Datetime_Helper::format_utc_datetime_for_site( $datetime );
	}

	/**
	 * Shorten a string for compact table display.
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
	 * Build query args from the active filters.
	 *
	 * @param array $filters Filters.
	 * @return array
	 */
	protected static function build_query_args( $filters ) {
		$query_args = array();

		foreach ( array( 'status', 'search', 'country_region', 'gender', 'date_from', 'date_to', 'paged' ) as $key ) {
			if ( isset( $filters[ $key ] ) && '' !== $filters[ $key ] ) {
				$query_args[ $key ] = $filters[ $key ];
			}
		}

		return $query_args;
	}
}
