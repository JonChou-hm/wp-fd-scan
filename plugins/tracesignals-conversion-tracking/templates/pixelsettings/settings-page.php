<?php
/**
 * Settings page template.
 *
 * @package           TraceSignals
 * @subpackage        Admin
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="wrap tracesig-settings-wrap">
	
	<!-- Invisible H1 to catch WordPress admin notices so they stay above the dashboard -->
	<h1 style="display:none;"></h1>
	<?php settings_errors( 'tracesig_pixel_data' ); ?>
	
	<div class="tracesig-hero-dashboard">
		<div class="tracesig-hero-content">
			<a href="https://tracesignals.io/" target="_blank" style="text-decoration: none;" class="tracesig-hero-title tracesig-logo-container">
				<span class="tracesig-text-trace">Trace</span><span class="tracesig-text-signals">Signals</span>
				<span class="tracesig-signal-dot"></span>
			</a>
			<p class="tracesig-hero-subtitle"><?php esc_html_e( 'Accurate, Enhanced ecommerce tracking for WooCommerce with AI referral Tracking', 'tracesignals-conversion-tracking' ); ?></p>
			
			<div class="tracesig-features-grid">
				<div class="tracesig-feature-card">
					<div class="tracesig-icon"><img src="<?php echo esc_url( TRACESIG_PLUGIN_URL . 'admin/images/google-analytics-icon.png' ); ?>" alt="Google Analytics 4" /></div>
					<h3>Google Analytics 4</h3>
					<p>Sends full e-commerce data including view_item, add_to_cart, begin_checkout, and <strong>purchase</strong> events automatically.</p>
				</div>
				<div class="tracesig-feature-card">
					<div class="tracesig-icon"><img src="<?php echo esc_url( TRACESIG_PLUGIN_URL . 'admin/images/google-ads-icon.png' ); ?>" alt="Google Ads" /></div>
					<h3>Google Ads</h3>
					<p>Includes built-in <strong>Enhanced Conversions</strong> using secure first-party data, plus automatic dynamic remarketing and conversion tracking.</p>
				</div>
				<div class="tracesig-feature-card">
					<div class="tracesig-icon"><img src="<?php echo esc_url( TRACESIG_PLUGIN_URL . 'admin/images/meta-icon.png' ); ?>" alt="Meta Pixel" /></div>
					<h3>Facebook Pixel</h3>
					<p>Tracks PageView, ViewContent, AddToCart, InitiateCheckout, and <strong>Purchase</strong> events with values.</p>
				</div>
				<div class="tracesig-feature-card ai-card">
					<div class="tracesig-icon"><span class="dashicons dashicons-superhero"></span></div>
					<h3>AI Referral Engine</h3>
					<p>Detects hidden traffic from ChatGPT, Claude, Gemini, and others, passing data directly into GA4.</p>
				</div>
			</div>
		</div>
	</div>

	<div class="tracesig-main-settings-card">
		<div class="tracesig-card-header">
			<h2>Configure Your Tracking IDs</h2>
			<p>Simply enter your IDs below and we'll handle the rest.</p>
		</div>
		<form method="post" action="options.php" class="tracesig-settings-form">
			<?php
			settings_fields( 'tracesig_settings_group' );
			?>

			<div class="tab-content">
				<?php do_settings_sections( 'tracesignals-settings' ); ?>
			</div>

			<div class="tracesig-submit-wrapper">
				<?php submit_button( __( 'Save Tracking Configuration', 'tracesignals-conversion-tracking' ) ); ?>
			</div>
		</form>
	</div>

	<p class="tracesig-footer" style="text-align: center; margin-top: 30px; color: #64748b; font-size: 14px;">
		Learn more about our advanced tracking tools at <a href="https://tracesignals.io/" target="_blank" style="color: #6b21a8; font-weight: 600; text-decoration: none;">TraceSignals.io</a>
	</p>
</div>
