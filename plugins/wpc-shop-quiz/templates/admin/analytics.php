<?php
/**
 * Analytics template (Free Version - Premium Upsell).
 *
 * @package WPC_Shop_Quiz
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
?>

<div class="wpcsq-pro-feature-wrap">
	<!-- Premium Notice Banner -->
	<div class="wpcsq-pro-banner">
		<div class="wpcsq-pro-banner-inner">
			<div class="wpcsq-pro-badge">
				<svg viewBox="0 0 24 24" fill="currentColor">
					<path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
				</svg>
				<?php esc_html_e( 'Premium Feature', 'wpc-shop-quiz' ); ?>
			</div>
			<h2 class="wpcsq-pro-banner-title"><?php esc_html_e( 'Quiz Analytics & Conversion Tracking', 'wpc-shop-quiz' ); ?></h2>
			<p class="wpcsq-pro-banner-desc">
				<?php
				printf(
					/* translators: %s: Upgrade link */
					esc_html__( 'This feature is only available in the Premium version. Please %s to unlock advanced quiz analytics dashboards, step-by-step drop-off funnels, completion tracking, and sales conversions.', 'wpc-shop-quiz' ),
					'<a href="' . esc_url( 'https://wpclever.net/downloads/wpc-smart-quiz/' ) . '" target="_blank" rel="noopener noreferrer" class="wpcsq-pro-link-secondary">' . esc_html__( 'upgrade to Premium', 'wpc-shop-quiz' ) . '</a>'
				);
				?>
			</p>
			<div class="wpcsq-pro-banner-actions">
				<a href="<?php echo esc_url( 'https://wpclever.net/downloads/wpc-smart-quiz/' ); ?>" target="_blank" rel="noopener noreferrer" class="wpcsq-btn-pro">
					<?php esc_html_e( 'Upgrade to Premium', 'wpc-shop-quiz' ); ?>
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<line x1="5" y1="12" x2="19" y2="12"></line>
						<polyline points="12 5 19 12 12 19"></polyline>
					</svg>
				</a>
			</div>
		</div>
	</div>

	<!-- Feature Highlights Grid -->
	<div class="wpcsq-pro-features-grid">
		<div class="wpcsq-pro-feature-item">
			<div class="wpcsq-pro-feature-icon">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<line x1="18" y1="20" x2="18" y2="10"></line>
					<line x1="12" y1="20" x2="12" y2="4"></line>
					<line x1="6" y1="20" x2="6" y2="14"></line>
				</svg>
			</div>
			<h3 class="wpcsq-pro-feature-title"><?php esc_html_e( 'Real-time Quiz KPIs', 'wpc-shop-quiz' ); ?></h3>
			<p class="wpcsq-pro-feature-text"><?php esc_html_e( 'Track total quiz starts, completed submissions, completion rates, and direct sales conversions from quizzes.', 'wpc-shop-quiz' ); ?></p>
		</div>

		<div class="wpcsq-pro-feature-item">
			<div class="wpcsq-pro-feature-icon">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>
				</svg>
			</div>
			<h3 class="wpcsq-pro-feature-title"><?php esc_html_e( 'Step Drop-off Funnel', 'wpc-shop-quiz' ); ?></h3>
			<p class="wpcsq-pro-feature-text"><?php esc_html_e( 'Visualize step-by-step drop-off points to optimize questions and eliminate friction in the recommendation journey.', 'wpc-shop-quiz' ); ?></p>
		</div>

		<div class="wpcsq-pro-feature-item">
			<div class="wpcsq-pro-feature-icon">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<circle cx="9" cy="21" r="1"></circle>
					<circle cx="20" cy="21" r="1"></circle>
					<path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
				</svg>
			</div>
			<h3 class="wpcsq-pro-feature-title"><?php esc_html_e( 'Sales & Add-to-Cart Tracking', 'wpc-shop-quiz' ); ?></h3>
			<p class="wpcsq-pro-feature-text"><?php esc_html_e( 'Measure add-to-cart conversions directly triggered from quiz product results and evaluate quiz sales performance.', 'wpc-shop-quiz' ); ?></p>
		</div>

		<div class="wpcsq-pro-feature-item">
			<div class="wpcsq-pro-feature-icon">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
					<polyline points="22,6 12,13 2,6"></polyline>
				</svg>
			</div>
			<h3 class="wpcsq-pro-feature-title"><?php esc_html_e( 'Lead Capture & Responses', 'wpc-shop-quiz' ); ?></h3>
			<p class="wpcsq-pro-feature-text"><?php esc_html_e( 'Collect customer emails before revealing results, review individual response paths, and export visitor quiz data.', 'wpc-shop-quiz' ); ?></p>
		</div>
	</div>

	<!-- Preview Showcase Card -->
	<div class="wpcsq-pro-preview-card">
		<div class="wpcsq-pro-preview-header">
			<h3 class="wpcsq-pro-preview-title">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
					<line x1="8" y1="21" x2="16" y2="21"></line>
					<line x1="12" y1="17" x2="12" y2="21"></line>
				</svg>
				<?php esc_html_e( 'Quiz Analytics Dashboard Preview', 'wpc-shop-quiz' ); ?>
			</h3>
			<span class="wpcsq-pro-preview-tag"><?php esc_html_e( 'Preview', 'wpc-shop-quiz' ); ?></span>
		</div>

		<div class="wpcsq-pro-preview-body">
			<!-- Mock KPI Grid -->
			<div class="wpcsq-mock-kpi-grid">
				<div class="wpcsq-mock-kpi-card">
					<span class="wpcsq-mock-kpi-lbl"><?php esc_html_e( 'Quiz Starts', 'wpc-shop-quiz' ); ?></span>
					<span class="wpcsq-mock-kpi-val">4,820</span>
				</div>
				<div class="wpcsq-mock-kpi-card">
					<span class="wpcsq-mock-kpi-lbl"><?php esc_html_e( 'Completions', 'wpc-shop-quiz' ); ?></span>
					<span class="wpcsq-mock-kpi-val">3,615</span>
					<span class="wpcsq-mock-kpi-rate">75.0% <?php esc_html_e( 'Rate', 'wpc-shop-quiz' ); ?></span>
				</div>
				<div class="wpcsq-mock-kpi-card">
					<span class="wpcsq-mock-kpi-lbl"><?php esc_html_e( 'Sales Conversions', 'wpc-shop-quiz' ); ?></span>
					<span class="wpcsq-mock-kpi-val">894</span>
					<span class="wpcsq-mock-kpi-rate">24.7% <?php esc_html_e( 'Rate', 'wpc-shop-quiz' ); ?></span>
				</div>
				<div class="wpcsq-mock-kpi-card">
					<span class="wpcsq-mock-kpi-lbl"><?php esc_html_e( 'Shared Pages', 'wpc-shop-quiz' ); ?></span>
					<span class="wpcsq-mock-kpi-val">428</span>
				</div>
			</div>

			<!-- Mock Charts Row -->
			<div class="wpcsq-mock-charts-row">
				<div class="wpcsq-mock-chart-box">
					<div class="wpcsq-mock-chart-title"><?php esc_html_e( 'Completion Trends (Last 7 Days)', 'wpc-shop-quiz' ); ?></div>
					<div class="wpcsq-mock-bars-container">
						<div class="wpcsq-mock-bar-col">
							<div class="wpcsq-mock-bar wpcsq-mock-bar--h35"></div>
							<span class="wpcsq-mock-bar-label">Mon</span>
						</div>
						<div class="wpcsq-mock-bar-col">
							<div class="wpcsq-mock-bar wpcsq-mock-bar--h60"></div>
							<span class="wpcsq-mock-bar-label">Tue</span>
						</div>
						<div class="wpcsq-mock-bar-col">
							<div class="wpcsq-mock-bar wpcsq-mock-bar--h45"></div>
							<span class="wpcsq-mock-bar-label">Wed</span>
						</div>
						<div class="wpcsq-mock-bar-col">
							<div class="wpcsq-mock-bar wpcsq-mock-bar--h80"></div>
							<span class="wpcsq-mock-bar-label">Thu</span>
						</div>
						<div class="wpcsq-mock-bar-col">
							<div class="wpcsq-mock-bar wpcsq-mock-bar--h65"></div>
							<span class="wpcsq-mock-bar-label">Fri</span>
						</div>
						<div class="wpcsq-mock-bar-col">
							<div class="wpcsq-mock-bar wpcsq-mock-bar--h95"></div>
							<span class="wpcsq-mock-bar-label">Sat</span>
						</div>
						<div class="wpcsq-mock-bar-col">
							<div class="wpcsq-mock-bar wpcsq-mock-bar--h75"></div>
							<span class="wpcsq-mock-bar-label">Sun</span>
						</div>
					</div>
				</div>

				<div class="wpcsq-mock-chart-box">
					<div class="wpcsq-mock-chart-title"><?php esc_html_e( 'Funnel Step Drop-off', 'wpc-shop-quiz' ); ?></div>
					<div class="wpcsq-mock-donut-preview">
						<div class="wpcsq-mock-donut-ring"></div>
						<div class="wpcsq-mock-donut-legend">
							<span>Started (100%)</span>
							<span>Completed (75%)</span>
						</div>
					</div>
				</div>
			</div>
		</div>

		<!-- Locked Overlay -->
		<div class="wpcsq-pro-preview-overlay">
			<div class="wpcsq-pro-overlay-icon">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
					<path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
				</svg>
			</div>
			<h4 class="wpcsq-pro-overlay-text"><?php esc_html_e( 'Unlock Quiz Analytics & Conversion Reports', 'wpc-shop-quiz' ); ?></h4>
			<p class="wpcsq-pro-overlay-sub"><?php esc_html_e( 'Upgrade to Premium to track completions, analyze question drop-offs, and monitor revenue generated from quiz recommendations.', 'wpc-shop-quiz' ); ?></p>
			<a href="<?php echo esc_url( 'https://wpclever.net/downloads/wpc-smart-quiz/' ); ?>" target="_blank" rel="noopener noreferrer" class="wpcsq-btn-pro">
				<?php esc_html_e( 'Get Premium Version', 'wpc-shop-quiz' ); ?>
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<line x1="5" y1="12" x2="19" y2="12"></line>
					<polyline points="12 5 19 12 12 19"></polyline>
				</svg>
			</a>
		</div>
	</div>

	<!-- Bottom CTA Card -->
	<div class="wpcsq-pro-footer-cta">
		<h3><?php esc_html_e( 'Make data-driven quiz recommendations for WooCommerce', 'wpc-shop-quiz' ); ?></h3>
		<p><?php esc_html_e( 'Unlock in-depth reporting, funnel drop-off analysis, conversion tracking, and priority support with WPC Smart Quiz Premium.', 'wpc-shop-quiz' ); ?></p>
		<a href="<?php echo esc_url( 'https://wpclever.net/downloads/wpc-smart-quiz/' ); ?>" target="_blank" rel="noopener noreferrer" class="wpcsq-btn-pro">
			<?php esc_html_e( 'Upgrade to Premium Now', 'wpc-shop-quiz' ); ?>
			<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
				<line x1="5" y1="12" x2="19" y2="12"></line>
				<polyline points="12 5 19 12 12 19"></polyline>
			</svg>
		</a>
	</div>
</div>
