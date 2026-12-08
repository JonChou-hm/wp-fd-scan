<?php defined( 'ABSPATH' ) || exit;
$prefill      = sanitize_text_field( wp_unslash( $_GET['prefill'] ?? '' ) );
$prefill_dest = esc_url_raw( wp_unslash( $_GET['dest'] ?? '' ) );
?>
<div class="wrap of4301-wrap">
	<?php require __DIR__ . '/partials/header.php'; ?>

	<div class="of4301-row" style="align-items:flex-start;">

		<!-- ADD / EDIT FORM -->
		<div class="of4301-card" style="flex:0 0 380px;">
			<div class="of4301-card-header">
				<h3 id="of4301-form-title">➕ <?php esc_html_e( 'Add Redirect Rule', 'onlinefotka-404-to-301-redirect' ); ?></h3>
			</div>
			<div class="of4301-card-body--padded">
				<form id="of4301-redirect-form">
					<input type="hidden" id="of4301-edit-id" value="0">

					<div class="of4301-field">
						<label class="of4301-label" for="of4301-source">
							<?php esc_html_e( 'Source URL / Pattern', 'onlinefotka-404-to-301-redirect' ); ?>
							<span class="of4301-required">*</span>
						</label>
						<input type="text" id="of4301-source" name="source" class="of4301-input"
						       placeholder="/old-page/" value="<?php echo esc_attr( $prefill ); ?>">
						<p class="of4301-hint"><?php esc_html_e( 'Wildcard: /shop/* or /blog/**. Regex: ^/old/(.+)$', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>

					<div class="of4301-field">
						<label class="of4301-label" for="of4301-destination">
							<?php esc_html_e( 'Destination URL', 'onlinefotka-404-to-301-redirect' ); ?>
							<span class="of4301-required">*</span>
						</label>
						<input type="text" id="of4301-destination" name="destination" class="of4301-input"
						       placeholder="https://example.com/new-page/" value="<?php echo esc_attr( $prefill_dest ); ?>">
					</div>

					<div class="of4301-form-row">
						<div class="of4301-field" style="flex:1;">
							<label class="of4301-label" for="of4301-match-type"><?php esc_html_e( 'Match Type', 'onlinefotka-404-to-301-redirect' ); ?></label>
							<select id="of4301-match-type" name="match_type" class="of4301-select" style="width:100%;">
								<option value="exact"><?php esc_html_e( 'Exact match', 'onlinefotka-404-to-301-redirect' ); ?></option>
								<option value="wildcard"><?php esc_html_e( 'Wildcard', 'onlinefotka-404-to-301-redirect' ); ?></option>
								<option value="regex"><?php esc_html_e( 'Regex', 'onlinefotka-404-to-301-redirect' ); ?></option>
								<option value="prefix"><?php esc_html_e( 'Prefix', 'onlinefotka-404-to-301-redirect' ); ?></option>
							</select>
						</div>
						<div class="of4301-field" style="flex:1;">
							<label class="of4301-label" for="of4301-http-code"><?php esc_html_e( 'HTTP Code', 'onlinefotka-404-to-301-redirect' ); ?></label>
							<select id="of4301-http-code" name="http_code" class="of4301-select" style="width:100%;">
								<option value="301">301 — <?php esc_html_e( 'Permanent', 'onlinefotka-404-to-301-redirect' ); ?></option>
								<option value="302">302 — <?php esc_html_e( 'Temporary', 'onlinefotka-404-to-301-redirect' ); ?></option>
								<option value="307">307 — Temp. Redirect</option>
								<option value="308">308 — Perm. Redirect</option>
							</select>
						</div>
					</div>

					<div class="of4301-field">
						<label class="of4301-toggle-row">
							<label class="of4301-toggle">
								<input type="checkbox" id="of4301-enabled" name="enabled" value="1" checked>
								<span class="of4301-toggle-slider"></span>
							</label>
							<span class="of4301-toggle-label"><?php esc_html_e( 'Enable this rule', 'onlinefotka-404-to-301-redirect' ); ?></span>
						</label>
					</div>

					<div class="of4301-form-actions">
						<button type="submit" class="of4301-btn of4301-btn--primary" id="of4301-save-redirect">
							<?php esc_html_e( 'Save Rule', 'onlinefotka-404-to-301-redirect' ); ?>
						</button>
						<button type="button" class="of4301-btn of4301-btn--secondary" id="of4301-cancel-edit" style="display:none;">
							<?php esc_html_e( 'Cancel', 'onlinefotka-404-to-301-redirect' ); ?>
						</button>
					</div>
					<div id="of4301-form-message" class="of4301-inline-message" style="display:none;margin-top:12px;"></div>
				</form>

				<div class="of4301-divider"></div>

				<div class="of4301-import-section">
					<p class="of4301-import-title"><?php esc_html_e( 'Import from CSV', 'onlinefotka-404-to-301-redirect' ); ?></p>
					<p class="of4301-hint" style="margin-bottom:10px;"><?php esc_html_e( 'Columns: source, destination, match_type, http_code', 'onlinefotka-404-to-301-redirect' ); ?></p>
					<form id="of4301-import-form" enctype="multipart/form-data" style="display:flex;gap:8px;align-items:center;">
						<label class="of4301-file-btn">
							<input type="file" name="csv_file" accept=".csv" id="of4301-csv-file" style="display:none;">
							<span id="of4301-csv-name"><?php esc_html_e( 'Choose file…', 'onlinefotka-404-to-301-redirect' ); ?></span>
						</label>
						<button type="submit" class="of4301-btn of4301-btn--secondary"><?php esc_html_e( 'Import', 'onlinefotka-404-to-301-redirect' ); ?></button>
					</form>
					<div id="of4301-import-message" class="of4301-inline-message" style="display:none;margin-top:8px;"></div>
				</div>
			</div>
		</div>

		<!-- RULES LIST -->
		<div class="of4301-card" style="flex:1;min-width:0;">
			<div class="of4301-card-header">
				<h3>🔀 <?php esc_html_e( 'Redirect Rules', 'onlinefotka-404-to-301-redirect' ); ?>
					<span class="of4301-count-badge"><?php echo count( $redirects ); ?></span>
				</h3>
				<div style="display:flex;gap:8px;align-items:center;">
					<button class="of4301-btn of4301-btn--secondary of4301-btn--sm" id="of4301-check-destinations">
						⚡ <?php esc_html_e( 'Check Destinations', 'onlinefotka-404-to-301-redirect' ); ?>
					</button>
					<button class="of4301-btn of4301-btn--secondary of4301-btn--sm" id="of4301-export-redirects">
						⬇ <?php esc_html_e( 'Export CSV', 'onlinefotka-404-to-301-redirect' ); ?>
					</button>
				</div>
			</div>

			<?php if ( $redirects ) : ?>
				<div class="of4301-table-wrap">
					<table class="of4301-table" id="of4301-redirects-table">
						<thead>
							<tr>
								<th style="width:24px;"></th>
								<th><?php esc_html_e( 'Source', 'onlinefotka-404-to-301-redirect' ); ?></th>
								<th><?php esc_html_e( 'Destination', 'onlinefotka-404-to-301-redirect' ); ?></th>
								<th style="width:90px;"><?php esc_html_e( 'Type', 'onlinefotka-404-to-301-redirect' ); ?></th>
								<th style="width:55px;text-align:center;"><?php esc_html_e( 'Code', 'onlinefotka-404-to-301-redirect' ); ?></th>
								<th style="width:72px;text-align:center;" title="<?php esc_attr_e( 'Destination health — click Check Destinations to verify', 'onlinefotka-404-to-301-redirect' ); ?>"><?php esc_html_e( 'Health', 'onlinefotka-404-to-301-redirect' ); ?></th>
								<th style="width:60px;text-align:center;"><?php esc_html_e( 'Active', 'onlinefotka-404-to-301-redirect' ); ?></th>
								<th style="width:80px;"><?php esc_html_e( 'Actions', 'onlinefotka-404-to-301-redirect' ); ?></th>
							</tr>
						</thead>
						<tbody id="of4301-sortable">
							<?php foreach ( $redirects as $r ) : ?>
								<?php
									$ds      = $r['dest_status'] ?? null;
									$dc      = (int) ( $r['dest_http_code'] ?? 0 );
									$ds_cls  = $ds ? 'of4301-health-badge--' . esc_attr( $ds ) : 'of4301-health-badge--unchecked';
									$ds_lbl  = $ds === 'ok' ? '✓ ' . $dc : ( $ds === 'dead' ? '✗ ' . $dc : ( $ds === 'error' ? '? err' : '—' ) );
								?>
								<tr data-id="<?php echo esc_attr( $r['id'] ); ?>"
								    data-source="<?php echo esc_attr( $r['source'] ); ?>"
								    data-dest="<?php echo esc_attr( $r['destination'] ); ?>"
								    data-match="<?php echo esc_attr( $r['match_type'] ); ?>"
								    data-code="<?php echo esc_attr( $r['http_code'] ); ?>"
								    data-enabled="<?php echo esc_attr( $r['enabled'] ); ?>"
								    data-dest-status="<?php echo esc_attr( $ds ?? '' ); ?>"
								    data-dest-checked="<?php echo esc_attr( $r['dest_checked_at'] ?? '' ); ?>">
									<td class="of4301-drag-handle" title="drag">⠿</td>
									<td class="of4301-url-cell"><code><?php echo esc_html( $r['source'] ); ?></code></td>
									<td class="of4301-url-cell"><span title="<?php echo esc_attr( $r['destination'] ); ?>"><?php echo esc_html( $r['destination'] ); ?></span></td>
									<td>
										<span class="of4301-match-badge of4301-match-badge--<?php echo esc_attr( $r['match_type'] ); ?>">
											<?php echo esc_html( $r['match_type'] ); ?>
										</span>
									</td>
									<td style="text-align:center;font-weight:700;color:#475569;"><?php echo esc_html( $r['http_code'] ); ?></td>
									<td style="text-align:center;">
										<span class="of4301-health-badge <?php echo esc_attr( $ds_cls ); ?>"
										      title="<?php echo esc_attr( $r['dest_checked_at'] ? sprintf( __( 'Last checked: %s', 'onlinefotka-404-to-301-redirect' ), $r['dest_checked_at'] ) : __( 'Not checked yet', 'onlinefotka-404-to-301-redirect' ) ); ?>">
											<?php echo esc_html( $ds_lbl ); ?>
										</span>
									</td>
									<td style="text-align:center;">
										<label class="of4301-toggle" style="justify-content:center;">
											<input type="checkbox" class="of4301-toggle-enabled"
											       data-id="<?php echo esc_attr( $r['id'] ); ?>"
											       <?php checked( $r['enabled'], 1 ); ?>>
											<span class="of4301-toggle-slider"></span>
										</label>
									</td>
									<td class="of4301-actions-cell">
										<button class="of4301-icon-btn" data-id="<?php echo esc_attr( $r['id'] ); ?>" title="Edit">✎</button>
										<button class="of4301-icon-btn of4301-icon-btn--danger of4301-btn-delete-redirect" data-id="<?php echo esc_attr( $r['id'] ); ?>" title="Delete">✕</button>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php else : ?>
				<div class="of4301-empty-state">
					<div class="of4301-empty-state-icon">🔀</div>
					<p><?php esc_html_e( 'No redirect rules yet.', 'onlinefotka-404-to-301-redirect' ); ?></p>
					<p class="of4301-empty-state-sub"><?php esc_html_e( 'Use the form on the left to add your first rule.', 'onlinefotka-404-to-301-redirect' ); ?></p>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>
