<?php
/**
 * REST API template (Free Version - Premium Upsell).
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
			<h2 class="wpcsq-pro-banner-title"><?php esc_html_e( 'REST API & Headless Integration', 'wpc-shop-quiz' ); ?></h2>
			<p class="wpcsq-pro-banner-desc">
				<?php
				printf(
					/* translators: %s: Upgrade link */
					esc_html__( 'This feature is only available in the Premium version. Please %s to unlock full REST API endpoints, manage quizzes programmatically, integrate headless storefronts, and automate recommendations.', 'wpc-shop-quiz' ),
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
					<rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
					<path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
				</svg>
			</div>
			<h3 class="wpcsq-pro-feature-title"><?php esc_html_e( 'Secure Authentication', 'wpc-shop-quiz' ); ?></h3>
			<p class="wpcsq-pro-feature-text"><?php esc_html_e( 'Authenticate requests securely via WordPress Application Passwords or WooCommerce Consumer Keys with role permissions.', 'wpc-shop-quiz' ); ?></p>
		</div>

		<div class="wpcsq-pro-feature-item">
			<div class="wpcsq-pro-feature-icon">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<polyline points="16 18 22 12 16 6"></polyline>
					<polyline points="8 6 2 12 8 18"></polyline>
				</svg>
			</div>
			<h3 class="wpcsq-pro-feature-title"><?php esc_html_e( 'Full Quiz CRUD Endpoints', 'wpc-shop-quiz' ); ?></h3>
			<p class="wpcsq-pro-feature-text"><?php esc_html_e( 'Programmatically create, update, duplicate, and query quiz questions, steps, and recommendation mapping via /wpcsq/v1/.', 'wpc-shop-quiz' ); ?></p>
		</div>

		<div class="wpcsq-pro-feature-item">
			<div class="wpcsq-pro-feature-icon">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
				</svg>
			</div>
			<h3 class="wpcsq-pro-feature-title"><?php esc_html_e( 'Headless Quiz Submissions', 'wpc-shop-quiz' ); ?></h3>
			<p class="wpcsq-pro-feature-text"><?php esc_html_e( 'Submit visitor answers from headless Next.js or mobile applications and retrieve matched product recommendations in real-time.', 'wpc-shop-quiz' ); ?></p>
		</div>

		<div class="wpcsq-pro-feature-item">
			<div class="wpcsq-pro-feature-icon">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<circle cx="12" cy="12" r="10"></circle>
					<polyline points="12 6 12 12 16 14"></polyline>
				</svg>
			</div>
			<h3 class="wpcsq-pro-feature-title"><?php esc_html_e( 'Rate Limiting Protection', 'wpc-shop-quiz' ); ?></h3>
			<p class="wpcsq-pro-feature-text"><?php esc_html_e( 'Safeguard public submission endpoints from brute-force spam with built-in per-IP rate limits and customized thresholds.', 'wpc-shop-quiz' ); ?></p>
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
				<?php esc_html_e( 'REST API Endpoints Preview', 'wpc-shop-quiz' ); ?>
			</h3>
			<span class="wpcsq-pro-preview-tag"><?php esc_html_e( 'Preview', 'wpc-shop-quiz' ); ?></span>
		</div>

		<div class="wpcsq-pro-preview-body">
			<!-- Mock API Endpoints -->
			<div class="wpcsq-mock-api-row">
				<div class="wpcsq-mock-api-left">
					<span class="wpcsq-mock-method wpcsq-mock-method--get">GET</span>
					<span class="wpcsq-mock-endpoint">/wpcsq/v1/quizzes</span>
				</div>
				<span class="wpcsq-mock-api-desc"><?php esc_html_e( 'List all quizzes with pagination, status filter, and metadata', 'wpc-shop-quiz' ); ?></span>
			</div>

			<div class="wpcsq-mock-api-row">
				<div class="wpcsq-mock-api-left">
					<span class="wpcsq-mock-method wpcsq-mock-method--post">POST</span>
					<span class="wpcsq-mock-endpoint">/wpcsq/v1/quizzes</span>
				</div>
				<span class="wpcsq-mock-api-desc"><?php esc_html_e( 'Create a new quiz with custom steps, choices, and rules', 'wpc-shop-quiz' ); ?></span>
			</div>

			<div class="wpcsq-mock-api-row">
				<div class="wpcsq-mock-api-left">
					<span class="wpcsq-mock-method wpcsq-mock-method--post">POST</span>
					<span class="wpcsq-mock-endpoint">/wpcsq/v1/quizzes/{id}/submit</span>
				</div>
				<span class="wpcsq-mock-api-desc"><?php esc_html_e( 'Submit answers and get scored product results & discount coupon', 'wpc-shop-quiz' ); ?></span>
			</div>

			<div class="wpcsq-mock-api-row">
				<div class="wpcsq-mock-api-left">
					<span class="wpcsq-mock-method wpcsq-mock-method--get">GET</span>
					<span class="wpcsq-mock-endpoint">/wpcsq/v1/analytics</span>
				</div>
				<span class="wpcsq-mock-api-desc"><?php esc_html_e( 'Retrieve quiz session counts, completion rates, and conversion metrics', 'wpc-shop-quiz' ); ?></span>
			</div>

			<div class="wpcsq-mock-code-box">
				curl -X POST https://example.com/wp-json/wpcsq/v1/quizzes/12/submit \<br>
				&nbsp;&nbsp;-H "Content-Type: application/json" \<br>
				&nbsp;&nbsp;-d '{"answers":{"step_1":"choice_a","step_2":"choice_b"}}'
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
			<h4 class="wpcsq-pro-overlay-text"><?php esc_html_e( 'Unlock REST API & Headless Endpoints', 'wpc-shop-quiz' ); ?></h4>
			<p class="wpcsq-pro-overlay-sub"><?php esc_html_e( 'Upgrade to Premium to build custom headless quiz frontends, automate catalog syncing, and integrate with external marketing platforms.', 'wpc-shop-quiz' ); ?></p>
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
		<h3><?php esc_html_e( 'Ready to build headless or automated quiz experiences?', 'wpc-shop-quiz' ); ?></h3>
		<p><?php esc_html_e( 'Power modern headless storefronts, mobile applications, and marketing automation with the WPC Smart Quiz Premium REST API.', 'wpc-shop-quiz' ); ?></p>
		<a href="<?php echo esc_url( 'https://wpclever.net/downloads/wpc-smart-quiz/' ); ?>" target="_blank" rel="noopener noreferrer" class="wpcsq-btn-pro">
			<?php esc_html_e( 'Upgrade to Premium Now', 'wpc-shop-quiz' ); ?>
			<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
				<line x1="5" y1="12" x2="19" y2="12"></line>
				<polyline points="12 5 19 12 12 19"></polyline>
			</svg>
		</a>
	</div>
</div>
