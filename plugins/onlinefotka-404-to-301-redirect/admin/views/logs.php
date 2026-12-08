<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap of4301-wrap">
	<?php require __DIR__ . '/partials/header.php'; ?>

	<div class="of4301-card">
		<div class="of4301-card-header">
			<h3><?php OF4301_Icons::render( 'logs', 15 ); ?> <?php esc_html_e( 'Error Logs', 'onlinefotka-404-to-301-redirect' ); ?>
				<span class="of4301-count-badge"><?php echo number_format_i18n( $total ); ?></span>
			</h3>
			<div class="of4301-card-actions">
				<form method="get" style="display:inline-flex;gap:6px;align-items:center;">
					<input type="hidden" name="page" value="of4301-logs">
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>"
					       placeholder="<?php esc_attr_e( 'Search URL or referrer…', 'onlinefotka-404-to-301-redirect' ); ?>"
					       class="of4301-search-input">
					<button type="submit" class="of4301-btn of4301-btn--secondary of4301-btn--sm"><?php esc_html_e( 'Search', 'onlinefotka-404-to-301-redirect' ); ?></button>
					<?php if ( $search ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=of4301-logs' ) ); ?>" class="of4301-btn of4301-btn--ghost of4301-btn--sm"><?php esc_html_e( 'Clear', 'onlinefotka-404-to-301-redirect' ); ?></a>
					<?php endif; ?>
				</form>
				<button class="of4301-btn of4301-btn--secondary of4301-btn--sm" id="of4301-export-logs"><?php OF4301_Icons::render( 'export', 13 ); ?> <?php esc_html_e( 'Export CSV', 'onlinefotka-404-to-301-redirect' ); ?></button>
				<button class="of4301-btn of4301-btn--danger of4301-btn--sm" id="of4301-clear-logs"><?php OF4301_Icons::render( 'trash', 13 ); ?> <?php esc_html_e( 'Clear All', 'onlinefotka-404-to-301-redirect' ); ?></button>
			</div>
		</div>

		<?php if ( $logs ) : ?>
			<div class="of4301-table-wrap">
				<table class="of4301-table" id="of4301-logs-table">
					<thead>
						<tr>
							<th style="width:30px;"><input type="checkbox" id="of4301-select-all" title="<?php esc_attr_e( 'Select all', 'onlinefotka-404-to-301-redirect' ); ?>"></th>
							<th><?php esc_html_e( 'Requested URL', 'onlinefotka-404-to-301-redirect' ); ?></th>
							<th><?php OF4301_Icons::render( 'bulb', 13 ); ?> <?php esc_html_e( 'Suggestion', 'onlinefotka-404-to-301-redirect' ); ?></th>
							<th><?php esc_html_e( 'Referrer', 'onlinefotka-404-to-301-redirect' ); ?></th>
							<th style="width:100px;"><?php esc_html_e( 'IP', 'onlinefotka-404-to-301-redirect' ); ?></th>
							<th style="width:50px;text-align:right;"><?php esc_html_e( 'Hits', 'onlinefotka-404-to-301-redirect' ); ?></th>
							<th style="width:130px;"><?php esc_html_e( 'Date', 'onlinefotka-404-to-301-redirect' ); ?></th>
							<th style="width:140px;"><?php esc_html_e( 'Actions', 'onlinefotka-404-to-301-redirect' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $logs as $log ) : ?>
							<tr data-id="<?php echo esc_attr( $log['id'] ); ?>"
							    data-url="<?php echo esc_attr( $log['url'] ); ?>">
								<td><input type="checkbox" class="of4301-row-check" value="<?php echo esc_attr( $log['id'] ); ?>" data-url="<?php echo esc_attr( $log['url'] ); ?>"></td>
								<td class="of4301-url-cell">
									<code title="<?php echo esc_attr( $log['url'] ); ?>"><?php echo esc_html( $log['url'] ); ?></code>
								</td>
								<td class="of4301-url-cell">
									<?php if ( ! empty( $log['suggestion'] ) ) : ?>
										<span class="of4301-suggestion-badge" title="<?php echo esc_attr( $log['suggestion'] ); ?>">
											<?php OF4301_Icons::render( 'bulb', 12 ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=of4301-redirects&prefill=' . urlencode( $log['url'] ) . '&dest=' . urlencode( $log['suggestion'] ) ) ); ?>" class="of4301-suggestion-link">
												<?php echo esc_html( wp_parse_url( $log['suggestion'], PHP_URL_PATH ) ); ?>
											</a>
										</span>
									<?php else : ?>
										<span class="of4301-empty-cell">—</span>
									<?php endif; ?>
								</td>
								<td class="of4301-url-cell">
									<span title="<?php echo esc_attr( $log['referrer'] ); ?>"><?php echo esc_html( $log['referrer'] ?: '—' ); ?></span>
								</td>
								<td><?php echo esc_html( $log['ip'] ); ?></td>
								<td style="text-align:right;font-weight:600;"><?php echo number_format_i18n( $log['hit_count'] ); ?></td>
								<td><?php echo esc_html( wp_date( 'd.m.Y H:i', strtotime( $log['created_at'] ) ) ); ?></td>
								<td class="of4301-actions-cell">
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=of4301-redirects&prefill=' . urlencode( $log['url'] ) . ( ! empty( $log['suggestion'] ) ? '&dest=' . urlencode( $log['suggestion'] ) : '' ) ) ); ?>"
									   class="of4301-btn of4301-btn--secondary of4301-btn--sm"><?php OF4301_Icons::render( 'plus', 11 ); ?> <?php esc_html_e( 'Redirect', 'onlinefotka-404-to-301-redirect' ); ?></a>
									<button class="of4301-icon-btn of4301-icon-btn--danger of4301-btn-delete-log" data-id="<?php echo esc_attr( $log['id'] ); ?>"><?php OF4301_Icons::render( 'close', 12 ); ?></button>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<!-- Bulk actions bar -->
			<div class="of4301-bulk-bar" id="of4301-bulk-bar" style="display:none;">
				<span id="of4301-bulk-count">0</span> <?php esc_html_e( 'selected', 'onlinefotka-404-to-301-redirect' ); ?>
				<button class="of4301-btn of4301-btn--primary" id="of4301-bulk-create-redirects">
					<?php OF4301_Icons::render( 'redirects', 14 ); ?> <?php esc_html_e( 'Create redirects for selected', 'onlinefotka-404-to-301-redirect' ); ?>
				</button>
				<button class="of4301-btn of4301-btn--danger" id="of4301-bulk-delete"><?php OF4301_Icons::render( 'trash', 14 ); ?> <?php esc_html_e( 'Delete selected', 'onlinefotka-404-to-301-redirect' ); ?></button>
			</div>

			<?php if ( $pages > 1 ) : ?>
				<div class="of4301-pagination">
					<?php for ( $i = 1; $i <= $pages; $i++ ) : ?>
						<a href="<?php echo esc_url( add_query_arg( [ 'paged' => $i, 's' => $search ], admin_url( 'admin.php?page=of4301-logs' ) ) ); ?>"
						   class="<?php echo esc_attr( 'of4301-page-btn' . ( $i === $paged ? ' of4301-page-btn--active' : '' ) ); ?>">
							<?php echo esc_html( $i ); ?>
						</a>
					<?php endfor; ?>
				</div>
			<?php endif; ?>

		<?php else : ?>
			<p class="of4301-empty" style="padding:32px 24px;">
				<?php
				if ( $search ) {
					printf( esc_html__( 'No logs found matching "%s".', 'onlinefotka-404-to-301-redirect' ), '<strong>' . esc_html( $search ) . '</strong>' );
				} else {
					esc_html_e( 'No 404 errors have been logged yet.', 'onlinefotka-404-to-301-redirect' );
				}
				?>
			</p>
		<?php endif; ?>
	</div>
</div>

<!-- Feature #2: Bulk create redirects modal -->
<div id="of4301-bulk-modal" class="of4301-modal" style="display:none;">
	<div class="of4301-modal-backdrop"></div>
	<div class="of4301-modal-box">
		<div class="of4301-modal-header">
			<h3><?php OF4301_Icons::render( 'redirects', 16 ); ?> <?php esc_html_e( 'Create Redirects for Selected URLs', 'onlinefotka-404-to-301-redirect' ); ?></h3>
			<button class="of4301-modal-close"><?php OF4301_Icons::render( 'close', 16 ); ?></button>
		</div>
		<div class="of4301-modal-body">
			<p class="description" style="margin-bottom:16px;">
				<?php esc_html_e( 'Set a destination for each selected URL. Leave a destination empty to skip that row.', 'onlinefotka-404-to-301-redirect' ); ?>
			</p>
			<div id="of4301-bulk-redirect-rows"></div>
		</div>
		<div class="of4301-modal-footer">
			<button class="of4301-btn of4301-btn--primary" id="of4301-bulk-redirect-save">
				<?php OF4301_Icons::render( 'check', 14 ); ?> <?php esc_html_e( 'Create All Redirects', 'onlinefotka-404-to-301-redirect' ); ?>
			</button>
			<button class="of4301-btn of4301-btn--ghost of4301-modal-close"><?php esc_html_e( 'Cancel', 'onlinefotka-404-to-301-redirect' ); ?></button>
			<span id="of4301-bulk-redirect-msg" class="of4301-inline-message" style="display:none;margin-left:10px;"></span>
		</div>
	</div>
</div>
