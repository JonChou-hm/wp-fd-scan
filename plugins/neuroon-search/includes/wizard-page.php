<?php
/**
 * Setup Wizard - Full-page modal overlay
 *
 * 5-step wizard shown post-activation to guide users through
 * API key verification, product sync, and widget configuration.
 *
 * @package Neuroon_Search
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
	exit;
}

$neuroon_wizard_step     = (int) get_option('neuroon_wizard_step', 0);
$neuroon_is_verified     = get_option('neuroon_verified', false);
$neuroon_existing_key    = $neuroon_is_verified ? Neuroon_Verification::mask_api_key(neuroon_get_api_key()) : '';
$neuroon_shop_id         = get_option('neuroon_shop_id', '');
$neuroon_site_url        = get_site_url();

// Product counts for step 3
$neuroon_simple_count    = 0;
$neuroon_variation_count = 0;
if (!class_exists('Neuroon_Product_Sync_DB') && defined('NEUROON_PLUGIN_DIR')) {
	require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-db.php';
}
if (class_exists('Neuroon_Product_Sync_DB')) {
	$neuroon_storefront_counts = Neuroon_Product_Sync_DB::count_storefront_syncable();
	$neuroon_simple_count    = $neuroon_storefront_counts['products'];
	$neuroon_variation_count = $neuroon_storefront_counts['variations'];
}
$neuroon_total_products = $neuroon_simple_count + $neuroon_variation_count;

// Widget settings for step 4
$neuroon_widget_theme   = get_option('neuroon_widget_theme', 'light');
$neuroon_replace_search = Neuroon_Widget_Seamless::is_enabled();
$neuroon_hidden_when_connector = neuroon_connector_has_connect_block() ? ' hidden' : '';
?>

<div class="neuroon-wizard-overlay"
	id="neuroon-wizard-overlay"
	role="dialog"
	aria-modal="true"
	aria-label="<?php esc_attr_e('Setup Wizard', 'neuroon-search'); ?>">

	<div class="neuroon-wizard-modal">

		<!-- ── Progress indicator ─────────────────────────── -->
		<div class="neuroon-wizard-progress" role="list" aria-label="<?php esc_attr_e('Setup progress', 'neuroon-search'); ?>">
			<?php for ($neuroon_i = 1; $neuroon_i <= 5; $neuroon_i++) : ?>
				<?php if ($neuroon_i > 1) : ?>
					<div class="neuroon-wizard-connector" data-connector="<?php echo esc_attr($neuroon_i - 1); ?>" aria-hidden="true"></div>
				<?php endif; ?>
				<span
					class="neuroon-wizard-dot <?php echo $neuroon_i === 1 ? 'is-active' : ''; ?>"
					data-step="<?php echo esc_attr($neuroon_i); ?>"
					role="listitem"
					aria-label="<?php
						/* translators: %d: step number */
						printf(esc_attr__('Step %d', 'neuroon-search'), intval($neuroon_i));
					?>"
				>
					<span class="neuroon-wizard-dot-number" aria-hidden="true"><?php echo esc_html($neuroon_i); ?></span>
					<svg class="neuroon-wizard-dot-check" width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true">
						<path d="M3 7l3 3 5-5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
				</span>
			<?php endfor; ?>
		</div>

		<!-- ── Step content ───────────────────────────────── -->
		<div class="neuroon-wizard-modal-inner">
			<div class="neuroon-wizard-steps">

				<!-- ════════════════════════════════════════
				     Step 1: Welcome
				     ════════════════════════════════════════ -->
				<div class="neuroon-wizard-step is-active" data-step="1">
					<div class="neuroon-wizard-step-content neuroon-text-center">

						<div class="neuroon-wizard-logo" aria-hidden="true">
							<svg width="32" height="32" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
								<rect width="32" height="32" rx="8" fill="#35e7ec"/>
								<path d="M9 23V9l14 14V9" stroke="#142843" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
							</svg>
						</div>

						<h2 class="neuroon-wizard-step-title">
							<?php esc_html_e('Set up Neuroon Search in 2 minutes', 'neuroon-search'); ?>
						</h2>

						<p class="neuroon-wizard-step-description">
							<?php esc_html_e('Your customers will find products using natural language instead of exact keywords.', 'neuroon-search'); ?>
						</p>

						<!-- What you need checklist -->
						<ul class="neuroon-wizard-checklist">
							<li>
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
								<span><?php esc_html_e('A Neuroon account (free tier available)', 'neuroon-search'); ?></span>
							</li>
							<li>
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
								<span><?php esc_html_e('Your store, connected with one click', 'neuroon-search'); ?></span>
							</li>
						</ul>

					</div>

					<!-- Footer: Skip left (ghost), Get Started right (primary) -->
					<div class="neuroon-wizard-footer">
						<div class="neuroon-wizard-footer-left">
							<button type="button"
								id="neuroon-wizard-skip"
								class="neuroon-wizard-btn-ghost neuroon-wizard-skip">
								<?php esc_html_e('Skip setup', 'neuroon-search'); ?>
							</button>
						</div>
						<div class="neuroon-wizard-footer-right">
							<button type="button"
								id="neuroon-wizard-get-started"
								class="neuroon-wizard-btn-primary neuroon-wizard-next"
								data-next="2">
								<?php esc_html_e('Get Started', 'neuroon-search'); ?>
								<span class="neuroon-wizard-btn-arrow" aria-hidden="true">
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
								</span>
							</button>
						</div>
					</div>
				</div>

				<!-- ════════════════════════════════════════
				     Step 2: API Key
				     ════════════════════════════════════════ -->
				<div class="neuroon-wizard-step" data-step="2">
					<div class="neuroon-wizard-step-content">

						<div class="neuroon-wizard-step-label">
							<?php
							/* translators: %1$d: current step, %2$d: total steps */
							printf(esc_html__('Step %1$d of %2$d', 'neuroon-search'), 2, 5);
							?>
						</div>

						<h2 class="neuroon-wizard-step-title">
							<?php esc_html_e('Connect your store', 'neuroon-search'); ?>
						</h2>

						<p class="neuroon-wizard-step-description">
							<?php echo esc_html(neuroon_connector_has_connect_block() ? __('Connect with Neuroon in one click. Neuroon confirms the store and brings you back here, ready to go.', 'neuroon-search') : __('Paste the API key from your Neuroon dashboard to link this store.', 'neuroon-search')); ?>
						</p>

						<?php if (neuroon_connector_has_connect_block()) { \Neuroon\Connector\Connector::admin()->render_connect_block(); } ?>
						<div class="neuroon-wizard-field"<?php echo esc_attr($neuroon_hidden_when_connector); ?>>
							<label for="neuroon-wizard-api-key" class="neuroon-wizard-label">
								<?php esc_html_e('API Key', 'neuroon-search'); ?>
							</label>
							<div class="neuroon-wizard-input-group">
								<input type="text"
									id="neuroon-wizard-api-key"
									class="neuroon-wizard-input"
									placeholder="sk_live_..."
									autocomplete="off"
									spellcheck="false"
									value=""
									aria-describedby="neuroon-wizard-api-key-hint"
								/>
								<button type="button"
									id="neuroon-wizard-verify-btn"
									class="neuroon-wizard-btn-primary neuroon-wizard-btn-verify"
									disabled>
									<?php esc_html_e('Verify Key', 'neuroon-search'); ?>
								</button>
							</div>
							<p id="neuroon-wizard-api-key-hint" class="neuroon-wizard-checkbox-hint">
								<?php esc_html_e('Format: sk_live_... — find it in your Neuroon dashboard', 'neuroon-search'); ?>
							</p>
						</div>

						<!-- Verification status — JS reveals the correct child -->
						<div id="neuroon-wizard-verify-status" class="neuroon-wizard-status" aria-live="polite"<?php echo esc_attr($neuroon_hidden_when_connector); ?>>
							<div class="neuroon-wizard-status-loading" style="display:none;">
								<span class="neuroon-wizard-spinner" aria-hidden="true"></span>
								<span><?php esc_html_e('Verifying key...', 'neuroon-search'); ?></span>
							</div>
							<div id="neuroon-wizard-verify-success" class="neuroon-wizard-verify-result" style="display:none;">
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
								<span class="neuroon-wizard-status-message"></span>
							</div>
							<div id="neuroon-wizard-verify-error" class="neuroon-wizard-verify-error" style="display:none;">
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
								<span class="neuroon-wizard-status-message"></span>
							</div>
						</div>
					</div>

					<div class="neuroon-wizard-footer">
						<div class="neuroon-wizard-footer-left">
							<button type="button"
								class="neuroon-wizard-btn-secondary neuroon-wizard-prev neuroon-wizard-back"
								data-prev="1">
								<span class="neuroon-wizard-btn-arrow neuroon-wizard-btn-arrow--back" aria-hidden="true">
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
								</span>
								<?php esc_html_e('Back', 'neuroon-search'); ?>
							</button>
						</div>
						<div class="neuroon-wizard-footer-right">
							<button type="button"
								class="neuroon-wizard-btn-primary neuroon-wizard-next"
								data-next="3"
								disabled<?php echo esc_attr($neuroon_hidden_when_connector); ?>>
								<?php esc_html_e('Continue', 'neuroon-search'); ?>
								<span class="neuroon-wizard-btn-arrow" aria-hidden="true">
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
								</span>
							</button>
						</div>
					</div>
				</div>

				<!-- ════════════════════════════════════════
				     Step 3: First Sync
				     ════════════════════════════════════════ -->
				<div class="neuroon-wizard-step" data-step="3">
					<div class="neuroon-wizard-step-content">

						<div class="neuroon-wizard-step-label">
							<?php /* translators: %1$d: current step, %2$d: total steps */ printf(esc_html__('Step %1$d of %2$d', 'neuroon-search'), 3, 5); ?>
						</div>

						<h2 class="neuroon-wizard-step-title">
							<?php esc_html_e('Send your products', 'neuroon-search'); ?>
						</h2>

						<p class="neuroon-wizard-step-description">
							<?php esc_html_e('We\'ll upload your product catalogue so customers can search it instantly.', 'neuroon-search'); ?>
						</p>

						<!-- Product count info card -->
						<div class="neuroon-wizard-sync-info">
							<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#0891b2" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex-shrink:0;margin-top:1px"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
							<div>
								<p class="neuroon-wizard-product-count" id="neuroon-wizard-product-count" style="margin:0 0 3px;">
									<?php
									printf(
										/* translators: %1$d: total products, %2$d: simple products, %3$d: variations */
										esc_html__('Found %1$d products (%2$d simple + %3$d variations)', 'neuroon-search'),
										absint($neuroon_total_products),
										absint($neuroon_simple_count),
										absint($neuroon_variation_count)
									);
									?>
								</p>
								<p class="neuroon-wizard-checkbox-hint" id="neuroon-wizard-plan-limit" style="display:none;margin:0;"></p>
							</div>
						</div>

						<!-- Sync area -->
						<div id="neuroon-wizard-sync-area">
							<button type="button" id="neuroon-wizard-start-sync" class="neuroon-wizard-btn-primary" style="margin-bottom:16px;">
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg>
								<?php esc_html_e('Start Sync', 'neuroon-search'); ?>
							</button>

							<!-- Progress bar -->
							<div id="neuroon-wizard-sync-progress" class="neuroon-wizard-sync-progress" style="display:none;">
								<div class="neuroon-wizard-sync-bar-track"
									role="progressbar"
									aria-valuenow="0"
									aria-valuemin="0"
									aria-valuemax="100"
									aria-label="<?php esc_attr_e('Sync progress', 'neuroon-search'); ?>">
									<div class="neuroon-wizard-sync-bar" id="neuroon-wizard-sync-bar"></div>
								</div>
								<p class="neuroon-wizard-sync-text" id="neuroon-wizard-sync-text" aria-live="polite"></p>
							</div>

							<!-- Success notice -->
							<div id="neuroon-wizard-sync-complete" style="display:none;">
								<div class="neuroon-wizard-verify-result">
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
									<p id="neuroon-wizard-sync-summary" style="margin:0;font-size:13px;color:#0f172a;"></p>
								</div>
							</div>

							<!-- Error notice -->
							<div id="neuroon-wizard-sync-error" style="display:none;">
								<div class="neuroon-wizard-verify-error" style="align-items:flex-start;">
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="margin-top:1px;"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
									<div>
										<p id="neuroon-wizard-sync-error-msg" style="margin:0 0 4px;"></p>
										<p style="margin:0;font-size:12px;color:#475569;">
											<?php esc_html_e('You can fix these later in the Products tab.', 'neuroon-search'); ?>
										</p>
									</div>
								</div>
							</div>
						</div>
					</div>

					<div class="neuroon-wizard-footer">
						<div class="neuroon-wizard-footer-left">
							<button type="button"
								class="neuroon-wizard-btn-secondary neuroon-wizard-prev neuroon-wizard-back"
								data-prev="2">
								<span class="neuroon-wizard-btn-arrow neuroon-wizard-btn-arrow--back" aria-hidden="true">
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
								</span>
								<?php esc_html_e('Back', 'neuroon-search'); ?>
							</button>
						</div>
						<div class="neuroon-wizard-footer-right">
							<button type="button"
								class="neuroon-wizard-btn-primary neuroon-wizard-next"
								data-next="4">
								<?php esc_html_e('Continue', 'neuroon-search'); ?>
								<span class="neuroon-wizard-btn-arrow" aria-hidden="true">
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
								</span>
							</button>
						</div>
					</div>
				</div>

				<!-- ════════════════════════════════════════
				     Step 4: Widget Config
				     ════════════════════════════════════════ -->
				<div class="neuroon-wizard-step" data-step="4">
					<div class="neuroon-wizard-step-content">

						<div class="neuroon-wizard-step-label">
							<?php /* translators: %1$d: current step, %2$d: total steps */ printf(esc_html__('Step %1$d of %2$d', 'neuroon-search'), 4, 5); ?>
						</div>

						<h2 class="neuroon-wizard-step-title">
							<?php esc_html_e('Customize your search', 'neuroon-search'); ?>
						</h2>

						<p class="neuroon-wizard-step-description">
							<?php esc_html_e('Choose how the search widget looks on your store. You can always change this later.', 'neuroon-search'); ?>
						</p>

						<!-- Theme selector -->
						<div class="neuroon-wizard-field">
							<label class="neuroon-wizard-label" id="neuroon-theme-group-label">
								<?php esc_html_e('Widget theme', 'neuroon-search'); ?>
							</label>
							<div class="neuroon-wizard-theme-group"
								role="radiogroup"
								aria-labelledby="neuroon-theme-group-label">
								<button type="button"
									class="neuroon-wizard-theme-btn <?php echo $neuroon_widget_theme === 'light' ? 'is-active' : ''; ?>"
									data-theme="light"
									role="radio"
									aria-checked="<?php echo $neuroon_widget_theme === 'light' ? 'true' : 'false'; ?>">
									<!-- Sun icon -->
									<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
									<?php esc_html_e('Light', 'neuroon-search'); ?>
								</button>
								<button type="button"
									class="neuroon-wizard-theme-btn <?php echo $neuroon_widget_theme === 'dark' ? 'is-active' : ''; ?>"
									data-theme="dark"
									role="radio"
									aria-checked="<?php echo $neuroon_widget_theme === 'dark' ? 'true' : 'false'; ?>">
									<!-- Moon icon -->
									<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
									<?php esc_html_e('Dark', 'neuroon-search'); ?>
								</button>
								<button type="button"
									class="neuroon-wizard-theme-btn <?php echo $neuroon_widget_theme === 'auto' ? 'is-active' : ''; ?>"
									data-theme="auto"
									role="radio"
									aria-checked="<?php echo $neuroon_widget_theme === 'auto' ? 'true' : 'false'; ?>">
									<!-- Monitor icon -->
									<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
									<?php esc_html_e('Auto', 'neuroon-search'); ?>
								</button>
							</div>
						</div>

						<!-- Replace search checkbox -->
						<div class="neuroon-wizard-field neuroon-wizard-checkbox-group">
							<label class="neuroon-wizard-label" for="neuroon-wizard-replace-search">
								<?php esc_html_e('Where to show', 'neuroon-search'); ?>
							</label>
							<label class="neuroon-wizard-checkbox-label">
								<input type="checkbox"
									id="neuroon-wizard-replace-search"
									<?php checked($neuroon_replace_search); ?>
								/>
								<span><?php esc_html_e('Replace WooCommerce default search', 'neuroon-search'); ?></span>
							</label>
							<p class="neuroon-wizard-checkbox-hint">
								<?php esc_html_e('The Neuroon widget will appear wherever the WooCommerce search form is embedded.', 'neuroon-search'); ?>
								</p>
								<?php $neuroon_wizard_search_page_id = Neuroon_Search_Placement::get_search_page_id(); ?>
								<p class="neuroon-wizard-checkbox-hint">
									<?php if ($neuroon_wizard_search_page_id > 0) : ?>
										<a class="neuroon-link-alone" href="<?php echo esc_url(get_permalink($neuroon_wizard_search_page_id)); ?>" target="_blank" rel="noopener"><?php esc_html_e('View the search page', 'neuroon-search'); ?></a>
									<?php else : ?>
										<a class="neuroon-link-alone" href="<?php echo esc_url(Neuroon_Search_Placement::get_create_page_url('asistente')); ?>"><?php esc_html_e('Create the search page', 'neuroon-search'); ?></a>
									<?php endif; ?>
							</p>
						</div>
					</div>

					<div class="neuroon-wizard-footer">
						<div class="neuroon-wizard-footer-left">
							<button type="button"
								class="neuroon-wizard-btn-secondary neuroon-wizard-prev neuroon-wizard-back"
								data-prev="3">
								<span class="neuroon-wizard-btn-arrow neuroon-wizard-btn-arrow--back" aria-hidden="true">
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
								</span>
								<?php esc_html_e('Back', 'neuroon-search'); ?>
							</button>
						</div>
						<div class="neuroon-wizard-footer-right">
							<button type="button"
								class="neuroon-wizard-btn-primary neuroon-wizard-next"
								data-next="5">
								<?php esc_html_e('Continue', 'neuroon-search'); ?>
								<span class="neuroon-wizard-btn-arrow" aria-hidden="true">
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
								</span>
							</button>
						</div>
					</div>
				</div>

				<!-- ════════════════════════════════════════
				     Step 5: Celebration
				     ════════════════════════════════════════ -->
				<div class="neuroon-wizard-step" data-step="5">
					<div class="neuroon-wizard-step-content neuroon-wizard-celebration neuroon-text-center">

						<!-- Confetti lives inside .neuroon-wizard-celebration (position:relative) -->
						<div id="neuroon-wizard-confetti" class="neuroon-wizard-confetti" aria-hidden="true"></div>

						<!-- Animated checkmark -->
						<div class="neuroon-wizard-checkmark" aria-hidden="true">
							<svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
						</div>

						<h2 class="neuroon-wizard-step-title">
							<?php esc_html_e("You're live!", 'neuroon-search'); ?>
						</h2>

						<p class="neuroon-wizard-step-description">
							<?php esc_html_e('Neuroon Search is now active. Your customers can start finding products instantly.', 'neuroon-search'); ?>
						</p>

						<!-- Pro tips card -->
						<div class="neuroon-wizard-pro-tips">
							<span class="neuroon-wizard-pro-tips-title"><?php esc_html_e('Pro tips', 'neuroon-search'); ?></span>
							<ul class="neuroon-wizard-tips-list">
								<li><?php esc_html_e('Search analytics are available in the Status tab', 'neuroon-search'); ?></li>
								<li>
								<a href="<?php echo esc_url(admin_url('admin.php?page=neuroon-search&tab=widget&widget_tab=appearance')); ?>" id="neuroon-wizard-widget-link">
									<?php esc_html_e('Fine-tune widget colors in the Widget tab', 'neuroon-search'); ?>
								</a>
							</li>
								<li><?php esc_html_e('Auto-sync keeps your products up to date automatically', 'neuroon-search'); ?></li>
							</ul>
						</div>
					</div>

					<!-- Footer: Test it left, Dashboard right — clear hierarchy -->
					<div class="neuroon-wizard-footer">
						<div class="neuroon-wizard-footer-left">
							<button type="button"
								id="neuroon-wizard-dashboard"
								class="neuroon-wizard-btn-secondary neuroon-wizard-finish">
								<?php esc_html_e('Go to dashboard', 'neuroon-search'); ?>
							</button>
						</div>
						<div class="neuroon-wizard-footer-right">
							<a href="<?php echo esc_url($neuroon_site_url); ?>"
								target="_blank"
								rel="noopener noreferrer"
								id="neuroon-wizard-test"
								class="neuroon-wizard-btn-primary neuroon-wizard-test">
								<?php esc_html_e('Test it now', 'neuroon-search'); ?>
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
							</a>
						</div>
					</div>
				</div>

			</div><!-- .neuroon-wizard-steps -->
		</div><!-- .neuroon-wizard-modal-inner -->
	</div><!-- .neuroon-wizard-modal -->
</div><!-- .neuroon-wizard-overlay -->
