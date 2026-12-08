<?php
/**
 * Vars: $events, $total_events, $status_counts, $per_page, $paged,
 * $status_filter, $search, $baseline_ready, $files_tracked, $next_scan,
 * $scan_in_progress, $search_actionable_total, $accepted_matching_total,
 * $nonce. Provided by Pivofim_Admin::render_dashboard_page().
 */
defined( 'ABSPATH' ) || exit;

$pivofim_base_url = admin_url( 'admin.php?page=' . PIVOFIM_ADMIN_SLUG );
// 'all' is an explicit tab key/URL value, distinct from no status param at
// all (which defaults to 'new' -- see Pivofim_Admin::render_dashboard_page()).
$tabs        = array(
	'new'          => __( 'New', 'p-ivo-file-integrity-monitor' ),
	'notified'     => __( 'Notified', 'p-ivo-file-integrity-monitor' ),
	'acknowledged' => __( 'Acknowledged', 'p-ivo-file-integrity-monitor' ),
	'accepted'     => __( 'Accepted', 'p-ivo-file-integrity-monitor' ),
	'all'          => __( 'All', 'p-ivo-file-integrity-monitor' ),
);
$pivofim_active_tab  = '' === $status_filter ? 'all' : $status_filter;
?>
<div class="wrap pivofim-wrap">
	<h1><?php esc_html_e( 'P-ivo File Integrity Monitor', 'p-ivo-file-integrity-monitor' ); ?></h1>

	<?php if ( ! $baseline_ready ) : ?>
		<div class="pivofim-baseline-notice">
			<?php esc_html_e( "The initial baseline is still being built in the background. Change scanning starts once it's done.", 'p-ivo-file-integrity-monitor' ); ?>
		</div>
	<?php endif; ?>

	<div class="pivofim-stats">
		<div class="pivofim-stat" title="<?php esc_attr_e( 'Files confirmed as normal — either from initial setup or after you reviewed and accepted them. Newly detected files stay separate until you review them.', 'p-ivo-file-integrity-monitor' ); ?>">
			<span class="pivofim-stat-label"><?php esc_html_e( 'Trusted Files', 'p-ivo-file-integrity-monitor' ); ?></span>
			<span class="pivofim-stat-value"><?php echo esc_html( number_format_i18n( $files_tracked ) ); ?></span>
		</div>
		<div class="pivofim-stat pivofim-stat--scan">
			<span class="pivofim-stat-label"><?php esc_html_e( 'Next scan', 'p-ivo-file-integrity-monitor' ); ?></span>
			<div class="pivofim-scan-row">
				<span class="pivofim-stat-value"><?php echo $next_scan ? esc_html( wp_date( 'd.m.Y H:i', $next_scan ) ) : esc_html__( 'not scheduled', 'p-ivo-file-integrity-monitor' ); ?></span>
				<button type="button" id="pivofim-scan-now" data-nonce="<?php echo esc_attr( $nonce ); ?>" <?php disabled( $scan_in_progress ); ?>>
					<?php esc_html_e( 'Scan now', 'p-ivo-file-integrity-monitor' ); ?>
				</button>
				<span class="pivofim-progress" id="pivofim-scan-progress" hidden><span class="pivofim-progress-bar"></span></span>
			</div>
			<?php
			/*
			 * Deliberately its own block below the flex row, not a flex item
			 * inside .pivofim-scan-row -- the running-scan message is long,
			 * and as a flex item its unbroken width would fight the row for
			 * space. A plain block-level line wraps on its own terms and
			 * can't affect anything beside it. The JS writes the live
			 * "Scanning n / total files…" progress here too.
			 */
			?>
			<div id="pivofim-scan-status">
				<?php if ( $scan_in_progress ) : ?>
					<?php esc_html_e( 'A scan is currently running (started from this browser, another tab, or the automatic schedule).', 'p-ivo-file-integrity-monitor' ); ?>
				<?php endif; ?>
			</div>
		</div>
	</div>

	<ul class="subsubsub">
		<?php
		$pivofim_tab_items = array();

		foreach ( $tabs as $pivofim_tab_key => $pivofim_tab_label ) {
			$pivofim_tab_args    = array( 'status' => $pivofim_tab_key );
			if ( '' !== $search ) {
				$pivofim_tab_args['s'] = $search;
			}
			$pivofim_tab_url         = add_query_arg( $pivofim_tab_args, $pivofim_base_url );
			$pivofim_tab_class       = $pivofim_tab_key === $pivofim_active_tab ? ' class="current"' : '';
			$pivofim_tab_count       = isset( $status_counts[ $pivofim_tab_key ] ) ? $status_counts[ $pivofim_tab_key ] : 0;
			$pivofim_tab_items[] = '<li><a href="' . esc_url( $pivofim_tab_url ) . '"' . $pivofim_tab_class . '>' . esc_html( $pivofim_tab_label )
				. ' <span class="pivofim-tab-count">(' . esc_html( number_format_i18n( $pivofim_tab_count ) ) . ')</span></a></li>';
		}

		// No " | " join here -- a bare separator between flex-item <li>s becomes
		// its own anonymous flex item with its own (mismatched) line box, which
		// is what made the divider float above the tab text. The divider is a
		// CSS border on <li> instead (see ul.subsubsub li:not(:first-child) in
		// admin.css), which is sized to the full <li> box and stays aligned.
		echo implode( '', $pivofim_tab_items ); // phpcs:ignore -- built entirely from esc_url()/esc_html() above.
		?>
	</ul>

	<form method="get" class="pivofim-search-form">
		<input type="hidden" name="page" value="<?php echo esc_attr( PIVOFIM_ADMIN_SLUG ); ?>" />
		<input type="hidden" name="status" value="<?php echo esc_attr( $pivofim_active_tab ); ?>" />
		<label for="pivofim-search-input" class="screen-reader-text"><?php esc_html_e( 'Search by file path', 'p-ivo-file-integrity-monitor' ); ?></label>
		<input type="search" id="pivofim-search-input" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search by file path…', 'p-ivo-file-integrity-monitor' ); ?>" />
		<button type="submit" class="button"><?php esc_html_e( 'Search', 'p-ivo-file-integrity-monitor' ); ?></button>
		<?php if ( '' !== $search ) : ?>
			<a class="button" href="<?php echo esc_url( add_query_arg( 'status', $pivofim_active_tab, $pivofim_base_url ) ); ?>"><?php esc_html_e( 'Clear', 'p-ivo-file-integrity-monitor' ); ?></a>
		<?php endif; ?>
	</form>

	<div class="tablenav top">
		<div class="alignleft actions bulkactions">
			<label for="pivofim-bulk-action-selector" class="screen-reader-text"><?php esc_html_e( 'Select bulk action', 'p-ivo-file-integrity-monitor' ); ?></label>
			<?php
			// Options are per-tab, not unconditional: a row's status decides
			// which actions can apply to it, so the dropdown only offers what
			// at least one visible row could actually use. '' is the "All"
			// tab, where every status is potentially visible at once.
			$pivofim_show_acknowledge_option = in_array( $status_filter, array( 'new', 'notified', '' ), true );
			$pivofim_show_accept_option      = in_array( $status_filter, array( 'new', 'notified', 'acknowledged', '' ), true );
			$pivofim_show_delete_option      = in_array( $status_filter, array( 'accepted', '' ), true );
			?>
			<select id="pivofim-bulk-action-selector">
				<option value="-1"><?php esc_html_e( 'Bulk actions', 'p-ivo-file-integrity-monitor' ); ?></option>
				<?php if ( $pivofim_show_acknowledge_option ) : ?>
					<option value="acknowledge"><?php esc_html_e( 'Mark as reviewed', 'p-ivo-file-integrity-monitor' ); ?></option>
				<?php endif; ?>
				<?php if ( $pivofim_show_accept_option ) : ?>
					<option value="accept"><?php esc_html_e( 'Accept as correct', 'p-ivo-file-integrity-monitor' ); ?></option>
				<?php endif; ?>
				<?php if ( $pivofim_show_delete_option ) : ?>
					<option value="delete_accepted"><?php esc_html_e( 'Delete accepted events', 'p-ivo-file-integrity-monitor' ); ?></option>
				<?php endif; ?>
			</select>
			<button
				type="button"
				class="button"
				id="pivofim-bulk-apply"
				data-nonce="<?php echo esc_attr( $nonce ); ?>"
				data-status="<?php echo esc_attr( $status_filter ); ?>"
				data-search="<?php echo esc_attr( $search ); ?>"
				data-accepted-total="<?php echo esc_attr( $accepted_matching_total ); ?>"
			>
				<?php esc_html_e( 'Apply', 'p-ivo-file-integrity-monitor' ); ?>
			</button>
			<span id="pivofim-bulk-status"></span>
		</div>
		<?php if ( '' !== $search && $search_actionable_total > 0 ) : ?>
			<div class="pivofim-select-matching">
				<span id="pivofim-select-all-matching-prompt">
					<a href="#" id="pivofim-select-all-matching" data-total="<?php echo esc_attr( $search_actionable_total ); ?>">
						<?php
						printf(
							/* translators: %s: number of new/notified events matching the current search */
							esc_html__( 'Select all %s items matching this search', 'p-ivo-file-integrity-monitor' ),
							esc_html( number_format_i18n( $search_actionable_total ) )
						);
						?>
					</a>
				</span>
				<span id="pivofim-select-all-matching-active" hidden>
					<?php
					printf(
						/* translators: %s: number of new/notified events matching the current search */
						esc_html__( 'All %s items selected.', 'p-ivo-file-integrity-monitor' ),
						esc_html( number_format_i18n( $search_actionable_total ) )
					);
					?>
					<a href="#" id="pivofim-clear-matching-selection"><?php esc_html_e( 'Clear selection', 'p-ivo-file-integrity-monitor' ); ?></a>
				</span>
			</div>
		<?php endif; ?>
	</div>

	<div class="pivofim-table-wrap">
		<table class="widefat striped">
			<thead>
				<tr>
					<td class="manage-column column-cb check-column">
						<label for="pivofim-select-all" class="screen-reader-text"><?php esc_html_e( 'Select all', 'p-ivo-file-integrity-monitor' ); ?></label>
						<input type="checkbox" id="pivofim-select-all" />
					</td>
					<th><?php esc_html_e( 'File', 'p-ivo-file-integrity-monitor' ); ?></th>
					<th><?php esc_html_e( 'Change', 'p-ivo-file-integrity-monitor' ); ?></th>
					<th><?php esc_html_e( 'Source', 'p-ivo-file-integrity-monitor' ); ?></th>
					<th><?php esc_html_e( 'Scanned', 'p-ivo-file-integrity-monitor' ); ?></th>
					<th><?php esc_html_e( 'Status', 'p-ivo-file-integrity-monitor' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'p-ivo-file-integrity-monitor' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $events ) ) : ?>
				<tr>
					<td colspan="7"><?php esc_html_e( 'No changes to display.', 'p-ivo-file-integrity-monitor' ); ?></td>
				</tr>
			<?php else : ?>
				<?php foreach ( $events as $pivofim_event ) : ?>
					<?php
					/*
					 * Keyed strictly to this row's own status, never to
					 * $status_filter/$pivofim_active_tab — the same row must render
					 * identically whether it's seen through its own status
					 * tab or through "All". Acknowledged is NOT terminal for
					 * "accept": its baseline was never updated, so accepting
					 * it is still a meaningful action (the admin changing
					 * their mind). "Mark as reviewed" is redundant for it
					 * (already acknowledged) and for Accepted (superseded).
					 * Accepted has no remaining per-row action at all — its
					 * only path forward is the bulk "Delete accepted events"
					 * action, via the checkbox below.
					 */
					$pivofim_can_review = in_array( $pivofim_event->status, array( 'new', 'notified' ), true );
					$pivofim_can_accept = in_array( $pivofim_event->status, array( 'new', 'notified', 'acknowledged' ), true );
					?>
					<tr data-event-id="<?php echo esc_attr( $pivofim_event->id ); ?>">
						<th class="check-column">
							<input type="checkbox" class="pivofim-row-select" value="<?php echo esc_attr( $pivofim_event->id ); ?>" />
						</th>
						<td><?php echo esc_html( $pivofim_event->file_path ); ?></td>
						<td>
							<span class="pivofim-change pivofim-change--<?php echo esc_attr( $pivofim_event->change_type ); ?>">
								<?php echo esc_html( ucfirst( $pivofim_event->change_type ) ); ?>
							</span>
						</td>
						<td><?php echo esc_html( Pivofim_Notifier::source_label( $pivofim_event->detection_source ) ); ?></td>
						<td><?php echo esc_html( $pivofim_event->detected_at ); ?></td>
						<td>
							<span class="pivofim-stamp pivofim-stamp--<?php echo esc_attr( $pivofim_event->status ); ?>">
								<?php echo esc_html( ucfirst( $pivofim_event->status ) ); ?>
							</span>
						</td>
						<td>
							<?php if ( $pivofim_can_review || $pivofim_can_accept ) : ?>
								<div class="pivofim-actions">
									<?php if ( $pivofim_can_review ) : ?>
										<button type="button" class="button pivofim-acknowledge" data-nonce="<?php echo esc_attr( $nonce ); ?>">
											<?php esc_html_e( 'Mark as reviewed', 'p-ivo-file-integrity-monitor' ); ?>
										</button>
									<?php endif; ?>
									<?php if ( $pivofim_can_accept ) : ?>
										<button type="button" class="button pivofim-accept" data-nonce="<?php echo esc_attr( $nonce ); ?>">
											<?php esc_html_e( 'Accept as correct', 'p-ivo-file-integrity-monitor' ); ?>
										</button>
									<?php endif; ?>
								</div>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>
	</div>

	<?php
	$pivofim_total_pages = (int) ceil( $total_events / $per_page );

	if ( $pivofim_total_pages > 1 ) :
		?>
		<div class="tablenav">
			<div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%' ),
							'format'  => '',
							'current' => $paged,
							'total'   => $pivofim_total_pages,
						)
					)
				);
				?>
			</div>
		</div>
	<?php endif; ?>
</div>
