<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap of4301-wrap">
	<?php require __DIR__ . '/partials/header.php'; ?>

	<?php if ( $connected_msg ) : ?>
		<div class="of4301-notice of4301-notice--success"><p><?php OF4301_Icons::render( 'check', 14 ); ?> <?php esc_html_e( 'Successfully connected to Google Search Console!', 'onlinefotka-404-to-301-redirect' ); ?></p></div>
	<?php endif; ?>
	<?php if ( $error_msg ) : ?>
		<div class="of4301-notice of4301-notice--error"><p><?php OF4301_Icons::render( 'alert', 14 ); ?> <?php echo esc_html( $error_msg ); ?></p></div>
	<?php endif; ?>

	<div class="of4301-row" style="align-items:flex-start;gap:20px;">

		<!-- LEFT: Setup / Connection -->
		<div style="flex:0 0 380px;">

			<!-- Feature #1: URL Index info -->
			<div class="of4301-card" style="margin-bottom:20px;">
				<div class="of4301-card-header"><h3><?php OF4301_Icons::render( 'bulb', 15 ); ?> <?php esc_html_e( 'Smart URL Suggestions', 'onlinefotka-404-to-301-redirect' ); ?></h3></div>
				<div class="of4301-card-body of4301-card-body--padded">
					<p style="margin:0 0 12px;font-size:13px;color:#475569;">
						<?php esc_html_e( 'The suggestion engine indexes all public URLs on your site and automatically suggests the closest match for each logged 404.', 'onlinefotka-404-to-301-redirect' ); ?>
					</p>
					<div class="of4301-stat-card of4301-stat-card--blue" style="margin-bottom:12px;">
						<div class="of4301-stat-icon"><?php OF4301_Icons::render( 'link', 28 ); ?></div>
						<div class="of4301-stat-body">
							<div class="of4301-stat-value"><?php echo number_format_i18n( $index_count ); ?></div>
							<div class="of4301-stat-label"><?php esc_html_e( 'URLs in index', 'onlinefotka-404-to-301-redirect' ); ?></div>
						</div>
					</div>
					<button class="of4301-btn of4301-btn--secondary" id="of4301-rebuild-index">
						<?php OF4301_Icons::render( 'rebuild', 14 ); ?>
						<?php esc_html_e( 'Rebuild URL Index Now', 'onlinefotka-404-to-301-redirect' ); ?>
					</button>
					<span id="of4301-rebuild-msg" class="of4301-inline-message" style="display:none;margin-top:8px;"></span>
					<p class="of4301-hint" style="margin-top:8px;"><?php esc_html_e( 'Index is rebuilt automatically every hour and on post/term changes.', 'onlinefotka-404-to-301-redirect' ); ?></p>
				</div>
			</div>

			<!-- GSC Setup -->
			<div class="of4301-card">
				<div class="of4301-card-header">
					<h3><?php OF4301_Icons::render( 'search-console', 15 ); ?> <?php esc_html_e( 'Google Search Console Setup', 'onlinefotka-404-to-301-redirect' ); ?></h3>
					<?php if ( $is_connected ) : ?>
						<span class="of4301-badge of4301-badge--green"><?php esc_html_e( 'Connected', 'onlinefotka-404-to-301-redirect' ); ?></span>
					<?php endif; ?>
				</div>
				<div class="of4301-card-body of4301-card-body--padded">

					<?php if ( ! $is_configured ) : ?>
						<div class="of4301-info-box" style="background:#fef3c7;border:1px solid #fde68a;border-radius:6px;padding:14px;margin-bottom:16px;font-size:13px;">
							<strong style="font-size:13px;"><?php esc_html_e( 'Setup required — follow these steps exactly:', 'onlinefotka-404-to-301-redirect' ); ?></strong>
							<ol style="margin:10px 0 0 18px;padding:0;line-height:1.9;">
								<li><?php printf( esc_html__( 'Go to %s', 'onlinefotka-404-to-301-redirect' ), '<a href="https://console.cloud.google.com/apis/credentials" target="_blank" style="font-weight:600;">Google Cloud Console → Credentials</a>' ); ?></li>
								<li><?php esc_html_e( 'Click "Create Credentials" → "OAuth 2.0 Client ID"', 'onlinefotka-404-to-301-redirect' ); ?></li>
								<li><?php esc_html_e( 'Application type: Web application', 'onlinefotka-404-to-301-redirect' ); ?></li>
								<li>
									<strong><?php esc_html_e( 'Authorized redirect URI — copy this EXACTLY:', 'onlinefotka-404-to-301-redirect' ); ?></strong>
									<div style="display:flex;align-items:center;gap:8px;margin-top:6px;">
										<code id="of4301-callback-uri" style="background:#fff;border:1px solid #d1d5db;border-radius:4px;padding:6px 10px;font-size:12px;word-break:break-all;flex:1;"><?php echo esc_html( $callback_url ); ?></code>
										<button type="button" class="of4301-btn of4301-btn--secondary of4301-btn--sm" id="of4301-copy-uri" style="white-space:nowrap;">
											<?php OF4301_Icons::render( 'import', 13 ); ?>
											<?php esc_html_e( 'Copy', 'onlinefotka-404-to-301-redirect' ); ?>
										</button>
									</div>
									<p style="margin:4px 0 0;font-size:11px;color:#92400e;"><?php esc_html_e( 'Important: The URI must match exactly — no trailing slash, no extra parameters.', 'onlinefotka-404-to-301-redirect' ); ?></p>
								</li>
								<li><?php esc_html_e( 'Enable the "Google Search Console API" in Library', 'onlinefotka-404-to-301-redirect' ); ?></li>
								<li><?php esc_html_e( 'Copy the Client ID and Client Secret, paste below, and save', 'onlinefotka-404-to-301-redirect' ); ?></li>
							</ol>
						</div>
					<?php endif; ?>

					<form method="post">
						<?php wp_nonce_field( 'of4301_save_gsc', 'of4301_gsc_nonce' ); ?>
						<div class="of4301-field">
							<label><?php esc_html_e( 'Google Client ID', 'onlinefotka-404-to-301-redirect' ); ?></label>
							<input type="text" name="of4301_gsc_client_id" value="<?php echo esc_attr( get_option( 'of4301_gsc_client_id' ) ); ?>" class="of4301-input" placeholder="123456789-abc.apps.googleusercontent.com">
						</div>
						<div class="of4301-field">
							<label><?php esc_html_e( 'Google Client Secret', 'onlinefotka-404-to-301-redirect' ); ?></label>
							<input type="password" name="of4301_gsc_client_secret" value="<?php echo esc_attr( get_option( 'of4301_gsc_client_secret' ) ); ?>" class="of4301-input" placeholder="GOCSPX-…">
						</div>
						<div class="of4301-field">
							<label><?php esc_html_e( 'Search Console Site URL', 'onlinefotka-404-to-301-redirect' ); ?></label>
							<div style="display:flex;gap:6px;align-items:flex-start;">
								<div style="flex:1;">
									<input type="text" name="of4301_gsc_site_url" id="of4301-site-url-input"
									       value="<?php echo esc_attr( get_option( 'of4301_gsc_site_url', '' ) ); ?>"
									       class="of4301-input" placeholder="https://<?php echo esc_attr( wp_parse_url( get_bloginfo( 'url' ), PHP_URL_HOST ) ); ?>/">
									<p class="of4301-hint"><?php esc_html_e( 'Your website URL — e.g. https://karperis.sk/ — NOT the Google Search Console dashboard link.', 'onlinefotka-404-to-301-redirect' ); ?></p>
								</div>
								<?php if ( $is_connected ) : ?>
								<button type="button" class="of4301-btn of4301-btn--ghost of4301-btn--sm" id="of4301-detect-site" style="margin-top:1px;white-space:nowrap;">
									<?php OF4301_Icons::render( 'search-console', 13 ); ?>
									<?php esc_html_e( 'Auto-detect', 'onlinefotka-404-to-301-redirect' ); ?>
								</button>
								<?php endif; ?>
							</div>
							<div id="of4301-site-list" style="display:none;margin-top:8px;"></div>
						</div>
						<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
							<button type="submit" class="of4301-btn of4301-btn--primary">
								<?php OF4301_Icons::render( 'check', 14 ); ?>
								<?php esc_html_e( 'Save Credentials', 'onlinefotka-404-to-301-redirect' ); ?>
							</button>
							<?php if ( $is_configured && ! $is_connected ) : ?>
								<a href="<?php echo esc_url( $auth_url ); ?>" class="of4301-btn of4301-btn--secondary">
									<?php OF4301_Icons::render( 'google', 14 ); ?>
									<?php esc_html_e( 'Connect Google Account', 'onlinefotka-404-to-301-redirect' ); ?>
								</a>
							<?php endif; ?>
							<?php if ( $is_connected ) : ?>
								<button type="button" class="of4301-btn of4301-btn--danger" id="of4301-gsc-disconnect">
									<?php OF4301_Icons::render( 'disconnect', 14 ); ?>
									<?php esc_html_e( 'Disconnect', 'onlinefotka-404-to-301-redirect' ); ?>
								</button>
							<?php endif; ?>
						</div>
					</form>
				</div>
			</div>
		</div>

		<!-- RIGHT: Fetch & Import 404s from GSC -->
		<div class="of4301-card" style="flex:1;">
			<div class="of4301-card-header">
				<h3><?php OF4301_Icons::render( 'import', 15 ); ?> <?php esc_html_e( 'Import 404 URLs from Search Console', 'onlinefotka-404-to-301-redirect' ); ?></h3>
			</div>
			<div class="of4301-card-body of4301-card-body--padded">

				<?php if ( ! $is_connected ) : ?>
					<div class="of4301-empty-state">
						<div class="of4301-empty-state-icon"><?php OF4301_Icons::render( 'search-console', 40 ); ?></div>
						<p class="of4301-empty-state-title"><?php esc_html_e( 'Not connected to Google Search Console', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<p class="of4301-empty-state-desc"><?php esc_html_e( 'Complete the setup on the left to connect your account and import 404 URLs directly.', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
				<?php else : ?>
					<div style="display:flex;align-items:center;gap:12px;margin-bottom:20px;flex-wrap:wrap;">
						<label style="font-size:13px;font-weight:600;"><?php esc_html_e( 'Look back:', 'onlinefotka-404-to-301-redirect' ); ?></label>
						<select id="of4301-gsc-days" class="of4301-select" style="width:130px;">
							<option value="7">7 <?php esc_html_e( 'days', 'onlinefotka-404-to-301-redirect' ); ?></option>
							<option value="30">30 <?php esc_html_e( 'days', 'onlinefotka-404-to-301-redirect' ); ?></option>
							<option value="90" selected>90 <?php esc_html_e( 'days', 'onlinefotka-404-to-301-redirect' ); ?></option>
						</select>
						<label style="font-size:13px;font-weight:600;"><?php esc_html_e( 'Limit:', 'onlinefotka-404-to-301-redirect' ); ?></label>
						<select id="of4301-gsc-limit" class="of4301-select" style="width:100px;">
							<option value="100">100</option>
							<option value="200" selected>200</option>
							<option value="500">500</option>
						</select>
						<button class="of4301-btn of4301-btn--primary" id="of4301-gsc-fetch">
							<?php OF4301_Icons::render( 'refresh', 14 ); ?>
							<?php esc_html_e( 'Fetch 404 URLs', 'onlinefotka-404-to-301-redirect' ); ?>
						</button>
					</div>

					<div id="of4301-gsc-results" style="display:none;">
						<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
							<span id="of4301-gsc-result-count" style="font-size:13px;font-weight:600;color:#475569;"></span>
							<div style="display:flex;gap:8px;">
								<button class="of4301-btn of4301-btn--primary" id="of4301-gsc-import-all">
									<?php OF4301_Icons::render( 'import', 14 ); ?>
									<?php esc_html_e( 'Import all to Logs', 'onlinefotka-404-to-301-redirect' ); ?>
								</button>
								<button class="of4301-btn of4301-btn--secondary" id="of4301-gsc-create-redirects">
									<?php OF4301_Icons::render( 'redirects', 14 ); ?>
									<?php esc_html_e( 'Bulk create redirects', 'onlinefotka-404-to-301-redirect' ); ?>
								</button>
							</div>
						</div>
						<div id="of4301-gsc-table-wrap"></div>
					</div>

					<div id="of4301-gsc-loading" style="display:none;padding:40px;text-align:center;color:#64748b;">
						<span class="spinner is-active" style="float:none;margin:0 8px 0 0;"></span>
						<span id="of4301-gsc-loading-text"><?php esc_html_e( 'Fetching pages from Google Search Console and checking HTTP status…', 'onlinefotka-404-to-301-redirect' ); ?></span>
						<p style="font-size:12px;color:#94a3b8;margin:8px 0 0;"><?php esc_html_e( 'This may take 30–60 seconds. URLs are checked in parallel (10 at a time).', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>

					<div id="of4301-gsc-msg" class="of4301-inline-message" style="display:none;margin-top:12px;"></div>

					<!-- Manual paste section -->
					<div style="margin-top:28px;padding-top:20px;border-top:1px solid #e2e8f0;">
						<h4 style="margin:0 0 6px;font-size:13px;font-weight:700;color:#334155;">
							<?php OF4301_Icons::render( 'edit', 14 ); ?>
							<?php esc_html_e( 'Manual URL import from GSC', 'onlinefotka-404-to-301-redirect' ); ?>
						</h4>
						<p style="font-size:12px;color:#64748b;margin:0 0 10px;">
							<?php esc_html_e( 'Copy URLs from Google Search Console (Coverage → Not found 404 → Examples) and paste them here, one per line.', 'onlinefotka-404-to-301-redirect' ); ?>
						</p>
						<textarea id="of4301-gsc-manual-urls" class="of4301-input" rows="6"
						          style="width:100%;font-family:monospace;font-size:12px;resize:vertical;"
						          placeholder="https://karperis.sk/boilies-trvanlive/page/4/&#10;https://karperis.sk/boilies-trvanlive/page/3/&#10;https://karperis.sk/booster/page/2/"></textarea>
						<div style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap;">
							<button class="of4301-btn of4301-btn--primary" id="of4301-gsc-manual-import">
								<?php OF4301_Icons::render( 'import', 14 ); ?>
								<?php esc_html_e( 'Import to Logs', 'onlinefotka-404-to-301-redirect' ); ?>
							</button>
							<button class="of4301-btn of4301-btn--secondary" id="of4301-gsc-manual-redirects">
								<?php OF4301_Icons::render( 'redirects', 14 ); ?>
								<?php esc_html_e( 'Bulk create redirects', 'onlinefotka-404-to-301-redirect' ); ?>
							</button>
							<span id="of4301-gsc-manual-msg" class="of4301-inline-message" style="display:none;align-self:center;"></span>
						</div>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</div>
</div>
