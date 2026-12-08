<?php
/**
 * Email Log admin screen.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\EmailLog;

use WordTenance\AllInOneUtilities\Admin\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A submenu under All-In-One Utilities listing every logged email, with
 * summary counts, status tabs, a filter bar (search, date range with quick
 * ranges, format, page size), sortable columns, pagination, a CSV export
 * of whatever is filtered, a popup (fetched
 * via AJAX, rendered with HTML bodies isolated in a sandboxed iframe) for
 * a single email's full content, and delete actions. Only registered
 * while Settings → Emails → Email Log is turned on.
 */
final class LogAdminPage {

	public const PAGE_SLUG = 'aiou-email-log';
	private const CAP      = 'manage_options';
	private const PER_PAGE = 20;

	/**
	 * Page sizes offered in the filter bar.
	 */
	private const PER_PAGE_CHOICES = array( 20, 50, 100 );

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'maybe_register_page' ) );
		add_action( 'admin_post_aiou_email_log_action', array( $this, 'handle_action' ) );
		add_action( 'wp_ajax_aiou_email_log_view', array( $this, 'ajax_view' ) );
	}

	/**
	 * Register the submenu, only while email logging is enabled.
	 *
	 * @return void
	 */
	public function maybe_register_page(): void {

		if ( ! Feature::is_enabled() ) {
			return;
		}

		add_submenu_page(
			Menu::SLUG,
			__( 'Email Log', 'all-in-one-utilities' ),
			__( 'Email Log', 'all-in-one-utilities' ),
			self::CAP,
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * The current list filters, read from the query string.
	 *
	 * @return array{status: string, s: string, date_from: string, date_to: string, format: string, orderby: string, order: string, per_page: int, paged: int}
	 */
	private function current_filters(): array {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filtering/sorting/searching/pagination.
		$get = static function ( string $key ): string {
			return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		};

		$status   = $get( 'status' );
		$format   = $get( 'format' );
		$orderby  = sanitize_key( $get( 'orderby' ) );
		$per_page = absint( $get( 'per_page' ) );

		$filters = array(
			'status'    => in_array( $status, array( 'sent', 'failed' ), true ) ? $status : '',
			's'         => $get( 's' ),
			'date_from' => LogRepository::valid_date( $get( 'date_from' ) ),
			'date_to'   => LogRepository::valid_date( $get( 'date_to' ) ),
			'format'    => in_array( $format, array( 'html', 'plain' ), true ) ? $format : '',
			'orderby'   => in_array( $orderby, LogRepository::SORTABLE, true ) ? $orderby : 'sent_at',
			'order'     => 'asc' === strtolower( $get( 'order' ) ) ? 'ASC' : 'DESC',
			'per_page'  => in_array( $per_page, self::PER_PAGE_CHOICES, true ) ? $per_page : self::PER_PAGE,
			'paged'     => max( 1, absint( $get( 'paged' ) ) ),
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// A reversed range is almost always a slip -- swap rather than show nothing.
		if ( $filters['date_from'] && $filters['date_to'] && $filters['date_from'] > $filters['date_to'] ) {
			list( $filters['date_from'], $filters['date_to'] ) = array( $filters['date_to'], $filters['date_from'] );
		}

		return $filters;
	}

	/**
	 * The filters in the shape LogRepository expects.
	 *
	 * @param array $f Filters from current_filters().
	 * @return array
	 */
	private function repo_args( array $f ): array {
		return array(
			'status'    => $f['status'],
			'search'    => $f['s'],
			'date_from' => $f['date_from'],
			'date_to'   => $f['date_to'],
			'format'    => $f['format'],
		);
	}

	/**
	 * Render the log screen.
	 *
	 * @return void
	 */
	public function render(): void {

		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'all-in-one-utilities' ), '', array( 'response' => 403 ) );
		}

		$notice = get_transient( 'aiou_email_log_notice_' . get_current_user_id() );
		delete_transient( 'aiou_email_log_notice_' . get_current_user_id() );

		$f    = $this->current_filters();
		$args = $this->repo_args( $f );

		$rows = LogRepository::query(
			$args + array(
				'page'     => $f['paged'],
				'per_page' => $f['per_page'],
				'orderby'  => $f['orderby'],
				'order'    => $f['order'],
			)
		);

		$total       = LogRepository::count( $args );
		$total_pages = (int) ceil( $total / $f['per_page'] );

		// Tab counts honour every other filter, so they always add up to what the tabs show.
		$counts = array(
			''       => LogRepository::count( array( 'status' => '' ) + $args ),
			'sent'   => LogRepository::count( array( 'status' => 'sent' ) + $args ),
			'failed' => LogRepository::count( array( 'status' => 'failed' ) + $args ),
		);

		$day_ago   = gmdate( 'Y-m-d', (int) current_time( 'timestamp' ) - DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- sent_at is stored in site time.
		$stats     = array(
			'all'    => LogRepository::count(),
			'sent'   => LogRepository::count( array( 'status' => 'sent' ) ),
			'failed' => LogRepository::count( array( 'status' => 'failed' ) ),
			'recent' => LogRepository::count( array( 'date_from' => $day_ago ) ),
		);
		$fail_rate = $stats['all'] ? round( 100 * $stats['failed'] / $stats['all'] ) : 0;

		$filtered = '' !== $f['s'] || $f['date_from'] || $f['date_to'] || $f['format'];

		?>
		<div class="wrap aiou-wrap aiou-log">
			<div class="aiou-log__head">
				<h1><?php esc_html_e( 'Email Log', 'all-in-one-utilities' ); ?></h1>
				<a class="aiou-btn aiou-btn--ghost" href="<?php echo esc_url( $this->export_url( $f ) ); ?>">
					<span class="dashicons dashicons-download" aria-hidden="true"></span>
					<?php echo $filtered || $f['status'] ? esc_html__( 'Export filtered (CSV)', 'all-in-one-utilities' ) : esc_html__( 'Export CSV', 'all-in-one-utilities' ); ?>
				</a>
			</div>
			<hr class="wp-header-end" />

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endif; ?>

			<div class="aiou-stats">
				<div class="aiou-stat">
					<span class="aiou-stat__label"><?php esc_html_e( 'Logged emails', 'all-in-one-utilities' ); ?></span>
					<span class="aiou-stat__value"><?php echo esc_html( number_format_i18n( $stats['all'] ) ); ?></span>
				</div>
				<div class="aiou-stat">
					<span class="aiou-stat__label"><?php esc_html_e( 'Sent', 'all-in-one-utilities' ); ?></span>
					<span class="aiou-stat__value"><?php echo esc_html( number_format_i18n( $stats['sent'] ) ); ?></span>
				</div>
				<div class="aiou-stat<?php echo $stats['failed'] ? ' aiou-stat--alert' : ''; ?>">
					<span class="aiou-stat__label"><?php esc_html_e( 'Failed', 'all-in-one-utilities' ); ?></span>
					<span class="aiou-stat__value"><?php echo esc_html( number_format_i18n( $stats['failed'] ) ); ?></span>
					<?php /* translators: %s: percentage of logged emails that failed */ ?>
					<span class="aiou-stat__note"><?php echo esc_html( sprintf( __( '%s%% of all', 'all-in-one-utilities' ), number_format_i18n( $fail_rate ) ) ); ?></span>
				</div>
				<div class="aiou-stat">
					<span class="aiou-stat__label"><?php esc_html_e( 'Since yesterday', 'all-in-one-utilities' ); ?></span>
					<span class="aiou-stat__value"><?php echo esc_html( number_format_i18n( $stats['recent'] ) ); ?></span>
				</div>
			</div>

			<nav class="aiou-log__tabs" aria-label="<?php esc_attr_e( 'Filter by status', 'all-in-one-utilities' ); ?>">
				<?php
				$tabs = array(
					''       => __( 'All', 'all-in-one-utilities' ),
					'sent'   => __( 'Sent', 'all-in-one-utilities' ),
					'failed' => __( 'Failed', 'all-in-one-utilities' ),
				);
				foreach ( $tabs as $key => $label ) :
					$active = $f['status'] === $key;
					?>
					<a href="
					<?php
					echo esc_url(
						$this->list_url(
							$f,
							array(
								'status' => $key,
								'paged'  => 1,
							)
						)
					);
					?>
								" class="aiou-log__tab<?php echo $active ? ' is-active' : ''; ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>>
						<?php echo esc_html( $label ); ?> <span class="aiou-log__count"><?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="aiou-log__filters">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>" />
				<?php if ( $f['status'] ) : ?>
					<input type="hidden" name="status" value="<?php echo esc_attr( $f['status'] ); ?>" />
				<?php endif; ?>
				<input type="hidden" name="orderby" value="<?php echo esc_attr( $f['orderby'] ); ?>" />
				<input type="hidden" name="order" value="<?php echo esc_attr( strtolower( $f['order'] ) ); ?>" />

				<div class="aiou-log__field aiou-log__field--search">
					<label for="aiou-email-log-search-input"><?php esc_html_e( 'Search', 'all-in-one-utilities' ); ?></label>
					<input type="search" id="aiou-email-log-search-input" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Recipient, subject or error…', 'all-in-one-utilities' ); ?>" />
				</div>
				<div class="aiou-log__field">
					<label for="aiou-log-from"><?php esc_html_e( 'From', 'all-in-one-utilities' ); ?></label>
					<input type="date" id="aiou-log-from" name="date_from" value="<?php echo esc_attr( $f['date_from'] ); ?>" />
				</div>
				<div class="aiou-log__field">
					<label for="aiou-log-to"><?php esc_html_e( 'To', 'all-in-one-utilities' ); ?></label>
					<input type="date" id="aiou-log-to" name="date_to" value="<?php echo esc_attr( $f['date_to'] ); ?>" />
				</div>
				<div class="aiou-log__field">
					<label for="aiou-log-format"><?php esc_html_e( 'Format', 'all-in-one-utilities' ); ?></label>
					<select id="aiou-log-format" name="format">
						<option value=""><?php esc_html_e( 'HTML and plain text', 'all-in-one-utilities' ); ?></option>
						<option value="html" <?php selected( $f['format'], 'html' ); ?>><?php esc_html_e( 'HTML only', 'all-in-one-utilities' ); ?></option>
						<option value="plain" <?php selected( $f['format'], 'plain' ); ?>><?php esc_html_e( 'Plain text only', 'all-in-one-utilities' ); ?></option>
					</select>
				</div>
				<div class="aiou-log__field">
					<label for="aiou-log-per-page"><?php esc_html_e( 'Per page', 'all-in-one-utilities' ); ?></label>
					<select id="aiou-log-per-page" name="per_page">
						<?php foreach ( self::PER_PAGE_CHOICES as $n ) : ?>
							<option value="<?php echo esc_attr( (string) $n ); ?>" <?php selected( $f['per_page'], $n ); ?>><?php echo esc_html( number_format_i18n( $n ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="aiou-log__field aiou-log__field--actions">
					<button type="submit" class="aiou-btn"><?php esc_html_e( 'Apply filters', 'all-in-one-utilities' ); ?></button>
					<?php if ( $filtered ) : ?>
						<a class="aiou-log__reset" href="<?php echo esc_url( $this->list_url( array(), array( 'status' => $f['status'] ) ) ); ?>"><?php esc_html_e( 'Reset', 'all-in-one-utilities' ); ?></a>
					<?php endif; ?>
				</div>

				<div class="aiou-log__quick">
					<span class="aiou-log__quick-label"><?php esc_html_e( 'Quick range:', 'all-in-one-utilities' ); ?></span>
					<?php
					foreach ( $this->quick_ranges() as $range ) :
						$active = $f['date_from'] === $range['from'] && $f['date_to'] === $range['to'];
						?>
						<a class="aiou-log__chip<?php echo $active ? ' is-active' : ''; ?>" href="
						<?php
						echo esc_url(
							$this->list_url(
								$f,
								array(
									'date_from' => $range['from'],
									'date_to'   => $range['to'],
									'paged'     => 1,
								)
							)
						);
						?>
												"><?php echo esc_html( $range['label'] ); ?></a>
					<?php endforeach; ?>
				</div>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aiou-log__card">
				<input type="hidden" name="action" value="aiou_email_log_action" />
				<input type="hidden" name="task" value="delete_selected" />
				<?php wp_nonce_field( 'aiou-email-log-bulk' ); ?>

				<div class="aiou-log__toolbar">
					<div class="aiou-log__bulk">
						<?php submit_button( __( 'Delete selected', 'all-in-one-utilities' ), 'secondary', '', false ); ?>
						<?php
						/**
						 * Fires after the log's "Delete selected" button, inside the
						 * selection form (Pro adds "Retry selected").
						 */
						do_action( 'aiou_email_log_bulk_actions' );
						?>
					</div>
					<span class="aiou-log__total">
						<?php
						/* translators: %s: number of matching logged emails */
						echo esc_html( sprintf( _n( '%s email', '%s emails', $total, 'all-in-one-utilities' ), number_format_i18n( $total ) ) );
						?>
					</span>
				</div>

				<div class="aiou-log__scroll">
					<table class="wp-list-table widefat aiou-email-log-table">
						<thead>
							<?php $this->column_headers( $f ); ?>
						</thead>
						<tbody>
							<?php if ( empty( $rows ) ) : ?>
								<tr class="aiou-log__empty"><td colspan="6">
									<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
									<?php
									if ( $filtered || $f['status'] ) {
										esc_html_e( 'No logged emails match these filters.', 'all-in-one-utilities' );
									} else {
										esc_html_e( 'No emails have been logged yet.', 'all-in-one-utilities' );
									}
									?>
								</td></tr>
							<?php else : ?>
								<?php foreach ( $rows as $row ) : ?>
									<?php $failed = 'sent' !== $row->status; ?>
									<tr<?php echo $failed ? ' class="is-failed"' : ''; ?>>
										<th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="<?php echo esc_attr( (string) $row->id ); ?>" aria-label="<?php esc_attr_e( 'Select this email', 'all-in-one-utilities' ); ?>" /></th>
										<td class="aiou-log__col-status"><span class="aiou-log__badge <?php echo $failed ? 'aiou-log__badge--failed' : 'aiou-log__badge--sent'; ?>"><?php echo esc_html( $failed ? __( 'Failed', 'all-in-one-utilities' ) : __( 'Sent', 'all-in-one-utilities' ) ); ?></span></td>
										<td class="aiou-log__col-date">
											<span class="aiou-log__date"><?php echo esc_html( mysql2date( 'Y-m-d', $row->sent_at ) ); ?></span>
											<span class="aiou-log__time"><?php echo esc_html( mysql2date( 'H:i', $row->sent_at ) ); ?></span>
										</td>
										<td class="aiou-log__col-to"><?php echo esc_html( $row->to_address ); ?></td>
										<td class="aiou-log__col-subject">
											<span class="aiou-log__subject"><?php echo esc_html( '' !== $row->subject ? $row->subject : __( '(no subject)', 'all-in-one-utilities' ) ); ?></span>
											<?php if ( $row->is_html ) : ?>
												<span class="aiou-log__tag">HTML</span>
											<?php endif; ?>
											<?php if ( $failed && ! empty( $row->error ) ) : ?>
												<span class="aiou-log__error" title="<?php echo esc_attr( $row->error ); ?>"><?php echo esc_html( wp_html_excerpt( $row->error, 120, '…' ) ); ?></span>
											<?php endif; ?>
										</td>
										<td class="aiou-log__col-actions">
											<button type="button" class="button button-small aiou-eye-btn" data-aiou-log-view="<?php echo esc_attr( (string) $row->id ); ?>" aria-label="<?php esc_attr_e( 'View email content', 'all-in-one-utilities' ); ?>" title="<?php esc_attr_e( 'View', 'all-in-one-utilities' ); ?>">
												<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
											</button>
											<?php $this->delete_link( (int) $row->id ); ?>
											<?php
											/**
											 * Fires after a log row's own actions (Pro adds "Retry").
											 *
											 * @param object $row The log entry.
											 */
											do_action( 'aiou_email_log_row_actions', $row );
											?>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>

				<?php $this->pagination_links( $f, $total_pages ); ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aiou-confirm-form aiou-email-log-clear-all" data-confirm-message="<?php esc_attr_e( 'Delete every logged email? This cannot be undone.', 'all-in-one-utilities' ); ?>">
				<input type="hidden" name="action" value="aiou_email_log_action" />
				<input type="hidden" name="task" value="clear_all" />
				<?php wp_nonce_field( 'aiou-email-log-clear-all' ); ?>
				<?php submit_button( __( 'Clear entire log now', 'all-in-one-utilities' ), 'secondary aiou-log__danger', '', false ); ?>
			</form>
		</div>

		<div class="aiou-modal-overlay" id="aiou-email-log-modal" hidden>
			<div class="aiou-modal" role="dialog" aria-modal="true" aria-labelledby="aiou-email-log-modal-title">
				<div class="aiou-modal__header">
					<h2 id="aiou-email-log-modal-title"></h2>
					<button type="button" class="aiou-modal__close" aria-label="<?php esc_attr_e( 'Close', 'all-in-one-utilities' ); ?>">&times;</button>
				</div>
				<div class="aiou-modal__body"></div>
			</div>
		</div>
		<?php
	}

	/**
	 * "Today", "Last 7 days", "Last 30 days" and "This month", in site time.
	 *
	 * @return array<int, array{label: string, from: string, to: string}>
	 */
	private function quick_ranges(): array {

		$now   = (int) current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- sent_at is stored in site time.
		$today = gmdate( 'Y-m-d', $now );

		return array(
			array(
				'label' => __( 'Today', 'all-in-one-utilities' ),
				'from'  => $today,
				'to'    => $today,
			),
			array(
				'label' => __( 'Last 7 days', 'all-in-one-utilities' ),
				'from'  => gmdate( 'Y-m-d', $now - 6 * DAY_IN_SECONDS ),
				'to'    => $today,
			),
			array(
				'label' => __( 'Last 30 days', 'all-in-one-utilities' ),
				'from'  => gmdate( 'Y-m-d', $now - 29 * DAY_IN_SECONDS ),
				'to'    => $today,
			),
			array(
				'label' => __( 'This month', 'all-in-one-utilities' ),
				'from'  => gmdate( 'Y-m-01', $now ),
				'to'    => $today,
			),
		);
	}

	/**
	 * Build a list URL from the current filters plus overrides, leaving out
	 * anything at its default so links stay short.
	 *
	 * @param array $f         Filters from current_filters() (or a subset).
	 * @param array $overrides Values to change.
	 * @return string
	 */
	private function list_url( array $f, array $overrides = array() ): string {

		$f    = array_merge( $f, $overrides );
		$args = array( 'page' => self::PAGE_SLUG );

		foreach ( array( 'status', 's', 'date_from', 'date_to', 'format' ) as $key ) {
			if ( ! empty( $f[ $key ] ) ) {
				$args[ $key ] = $f[ $key ];
			}
		}
		if ( ! empty( $f['orderby'] ) && ( 'sent_at' !== $f['orderby'] || 'ASC' === ( $f['order'] ?? 'DESC' ) ) ) {
			$args['orderby'] = $f['orderby'];
			$args['order']   = strtolower( $f['order'] ?? 'DESC' );
		}
		if ( ! empty( $f['per_page'] ) && self::PER_PAGE !== (int) $f['per_page'] ) {
			$args['per_page'] = (int) $f['per_page'];
		}
		if ( ! empty( $f['paged'] ) && (int) $f['paged'] > 1 ) {
			$args['paged'] = (int) $f['paged'];
		}

		return add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * The CSV export link for the current filters.
	 *
	 * @param array $f Filters from current_filters().
	 * @return string
	 */
	private function export_url( array $f ): string {

		$args = array(
			'action' => 'aiou_email_log_action',
			'task'   => 'export',
		);

		foreach ( array( 'status', 's', 'date_from', 'date_to', 'format' ) as $key ) {
			if ( '' !== $f[ $key ] ) {
				$args[ $key ] = rawurlencode( $f[ $key ] );
			}
		}

		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'aiou-email-log-export' );
	}

	/**
	 * Render the sortable column header row.
	 *
	 * @param array $f Filters from current_filters().
	 * @return void
	 */
	private function column_headers( array $f ): void {

		$columns = array(
			'status'     => __( 'Status', 'all-in-one-utilities' ),
			'sent_at'    => __( 'Date', 'all-in-one-utilities' ),
			'to_address' => __( 'To', 'all-in-one-utilities' ),
			'subject'    => __( 'Subject', 'all-in-one-utilities' ),
		);

		echo '<tr>';
		echo '<td class="manage-column column-cb check-column"><input type="checkbox" id="cb-select-all-1" aria-label="' . esc_attr__( 'Select all', 'all-in-one-utilities' ) . '" /></td>';

		foreach ( $columns as $key => $label ) {

			$current    = $f['orderby'] === $key;
			$next_order = ( $current && 'ASC' === $f['order'] ) ? 'DESC' : 'ASC';
			$url        = $this->list_url(
				$f,
				array(
					'orderby' => $key,
					'order'   => $next_order,
					'paged'   => 1,
				)
			);

			$indicator = '';
			$aria      = '';
			if ( $current ) {
				$indicator = ' <span class="aiou-log__sort" aria-hidden="true">' . ( 'ASC' === $f['order'] ? '&uarr;' : '&darr;' ) . '</span>';
				$aria      = ' aria-sort="' . ( 'ASC' === $f['order'] ? 'ascending' : 'descending' ) . '"';
			}

			echo '<th scope="col" class="aiou-log__col-' . esc_attr( $key ) . '"' . $aria . '><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . $indicator . '</a></th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $indicator and $aria are literal HTML fragments built above, not user input.
		}

		echo '<th scope="col" class="aiou-log__col-actions"><span class="screen-reader-text">' . esc_html__( 'Actions', 'all-in-one-utilities' ) . '</span></th>';
		echo '</tr>';
	}

	/**
	 * Render one row's "Delete" action link.
	 *
	 * @param int $id Row id.
	 * @return void
	 */
	private function delete_link( int $id ): void {

		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'aiou_email_log_action',
					'task'   => 'delete_one',
					'id'     => $id,
				),
				admin_url( 'admin-post.php' )
			),
			'aiou-email-log-delete-' . $id
		);

		printf( ' <a href="%s" class="button button-small">%s</a>', esc_url( $url ), esc_html__( 'Delete', 'all-in-one-utilities' ) );
	}

	/**
	 * Render pagination links.
	 *
	 * @param array $f           Filters from current_filters().
	 * @param int   $total_pages Total pages.
	 * @return void
	 */
	private function pagination_links( array $f, int $total_pages ): void {

		if ( $total_pages < 2 ) {
			return;
		}

		$links = paginate_links(
			array(
				'base'      => str_replace( '999999999', '%#%', $this->list_url( $f, array( 'paged' => 999999999 ) ) ),
				'format'    => '',
				'current'   => min( $f['paged'], $total_pages ),
				'total'     => $total_pages,
				'type'      => 'plain',
				'mid_size'  => 1,
				'prev_text' => '&lsaquo; ' . esc_html__( 'Previous', 'all-in-one-utilities' ),
				'next_text' => esc_html__( 'Next', 'all-in-one-utilities' ) . ' &rsaquo;',
			)
		);

		if ( $links ) {
			echo '<div class="aiou-log__pages">' . $links . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- paginate_links() output is already escaped.
		}
	}

	/**
	 * Handle a delete/clear action.
	 *
	 * @return void
	 */
	public function handle_action(): void {

		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'all-in-one-utilities' ), '', array( 'response' => 403 ) );
		}

		$task     = isset( $_REQUEST['task'] ) ? sanitize_key( wp_unslash( $_REQUEST['task'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified per-task below with check_admin_referer(), which needs $task decided first.
		$redirect = wp_get_referer();
		$redirect = $redirect ? $redirect : admin_url( 'admin.php?page=' . self::PAGE_SLUG );

		switch ( $task ) {

			case 'export':
				check_admin_referer( 'aiou-email-log-export' );
				$this->export_csv();
				// No break needed: the CSV export always exits.

			case 'delete_one':
				$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
				check_admin_referer( 'aiou-email-log-delete-' . $id );
				LogRepository::delete( array( $id ) );
				$this->notice( $redirect, 'success', __( 'Logged email deleted.', 'all-in-one-utilities' ) );
				// no break: notice() always redirects and exit()s.

			case 'delete_selected':
				check_admin_referer( 'aiou-email-log-bulk' );
				$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
				if ( empty( $ids ) ) {
					$this->notice( $redirect, 'error', __( 'No logged emails were selected.', 'all-in-one-utilities' ) );
				}
				LogRepository::delete( $ids );
				/* translators: %d: number of deleted rows */
				$this->notice( $redirect, 'success', sprintf( _n( '%d logged email deleted.', '%d logged emails deleted.', count( $ids ), 'all-in-one-utilities' ), count( $ids ) ) );
				// no break: notice() always redirects and exit()s.

			case 'clear_all':
				check_admin_referer( 'aiou-email-log-clear-all' );
				LogRepository::delete_all();
				$this->notice( $redirect, 'success', __( 'The email log has been cleared.', 'all-in-one-utilities' ) );
				// no break: notice() always redirects and exit()s.

			default:
				$this->notice( $redirect, 'error', __( 'Unknown action.', 'all-in-one-utilities' ) );
		}
	}

	/**
	 * Stream the logged emails matching the current filters as a CSV file.
	 *
	 * @return never
	 */
	private function export_csv() {

		$rows = LogRepository::export_rows( $this->repo_args( $this->current_filters() ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="email-log-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a download, not touching the filesystem.

		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM, so Excel reads accented characters correctly.
		fputcsv( $out, array( 'Date', 'Status', 'To', 'Subject', 'Format', 'Error' ), ',', '"', '\\' );

		foreach ( $rows as $row ) {
			fputcsv(
				$out,
				array_map(
					array( $this, 'csv_cell' ),
					array( $row->sent_at, $row->status, $row->to_address, $row->subject, $row->is_html ? 'HTML' : 'Plain text', (string) $row->error )
				),
				',',
				'"',
				'\\'
			);
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Neutralise spreadsheet formulas (a subject like "=HYPERLINK(...)") so
	 * opening the export in Excel or Sheets can't run anything.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	private function csv_cell( $value ): string {

		$value = (string) $value;

		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}

		return $value;
	}

	/**
	 * Store a one-time notice and redirect back to the log screen.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $type     'success' or 'error'.
	 * @param string $message  Notice text.
	 * @return never
	 */
	private function notice( string $redirect, string $type, string $message ) {
		set_transient(
			'aiou_email_log_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * AJAX: fetch one logged email's full content for the popup.
	 *
	 * @return void
	 */
	public function ajax_view(): void {

		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'all-in-one-utilities' ) ), 403 );
		}

		check_ajax_referer( 'aiou-email-log-view' );

		$id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$row = $id ? LogRepository::get( $id ) : null;

		if ( ! $row ) {
			wp_send_json_error( array( 'message' => __( 'That logged email could not be found.', 'all-in-one-utilities' ) ), 404 );
		}

		$headers = array();
		if ( ! empty( $row->headers ) ) {
			$headers = array_values( array_filter( preg_split( '/\r\n|\r|\n/', (string) $row->headers ) ) );
		}

		wp_send_json_success(
			array(
				'subject' => (string) $row->subject,
				'to'      => (string) $row->to_address,
				'sent_at' => mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row->sent_at ),
				'status'  => (string) $row->status,
				'error'   => (string) $row->error,
				'is_html' => (bool) $row->is_html,
				'body'    => null === $row->body ? null : (string) $row->body,
				'headers' => $headers,
			)
		);
	}
}
