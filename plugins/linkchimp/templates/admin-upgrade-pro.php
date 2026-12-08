<?php
/**
 * Admin Upgrade to Pro View for LinkChimp
 *
 * @package LinkChimp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pro_buy_url = 'https://chimpjar.com';
?>

<div class="wrap linkchimp-pro-wrap">

	<!-- Hero Header -->
	<div class="linkchimp-hero">
		<span class="linkchimp-badge"><?php echo esc_html__( '🚀 Supercharge Your Internal Linking', 'linkchimp' ); ?></span>
		<h1><?php echo esc_html__( 'Unlock The Full SEO Power with LinkChimp Pro', 'linkchimp' ); ?></h1>
		<p><?php echo esc_html__( 'Automate links for WooCommerce products, fix orphan posts in 1-click, show live hover preview tooltips, and dominate Google search rankings.', 'linkchimp' ); ?></p>
		<a href="<?php echo esc_url( $pro_buy_url ); ?>" target="_blank" class="linkchimp-btn-cta">
			<?php echo esc_html__( 'Upgrade to Pro Now →', 'linkchimp' ); ?>
		</a>
	</div>

	<!-- Top Pro Feature Cards -->
	<div class="linkchimp-feature-grid">
		<div class="linkchimp-feat-card">
			<h3><span class="dashicons dashicons-cart" style="color:#2271b1;"></span> <?php echo esc_html__( 'WooCommerce Auto Linker', 'linkchimp' ); ?></h3>
			<p><?php echo esc_html__( 'Generate hundreds of keyword rules from your product titles in seconds and boost your store sales organically.', 'linkchimp' ); ?></p>
		</div>

		<div class="linkchimp-feat-card">
			<h3><span class="dashicons dashicons-admin-links" style="color:#22c55e;"></span> <?php echo esc_html__( '1-Click Orphan Post Audit', 'linkchimp' ); ?></h3>
			<p><?php echo esc_html__( 'Discover all published posts and products with ZERO incoming internal links and fix them instantly in a single click.', 'linkchimp' ); ?></p>
		</div>

		<div class="linkchimp-feat-card">
			<h3><span class="dashicons dashicons-visibility" style="color:#f59e0b;"></span> <?php echo esc_html__( 'Live Hover Link Tooltips', 'linkchimp' ); ?></h3>
			<p><?php echo esc_html__( 'Display Wikipedia-style interactive preview cards with post thumbnail and excerpt when visitors hover over links.', 'linkchimp' ); ?></p>
		</div>

		<div class="linkchimp-feat-card">
			<h3><span class="dashicons dashicons-upload" style="color:#8b5cf6;"></span> <?php echo esc_html__( 'Smart CSV Auto-Match', 'linkchimp' ); ?></h3>
			<p><?php echo esc_html__( 'Upload a list of keywords and let LinkChimp automatically match them with your existing articles and product URLs.', 'linkchimp' ); ?></p>
		</div>

		<div class="linkchimp-feat-card">
			<h3><span class="dashicons dashicons-dismiss" style="color:#ef4444;"></span> <?php echo esc_html__( 'Advanced Exclusions', 'linkchimp' ); ?></h3>
			<p><?php echo esc_html__( 'Easily exclude specific categories or individual post/page IDs where you do not want automated links to appear.', 'linkchimp' ); ?></p>
		</div>

		<div class="linkchimp-feat-card">
			<h3><span class="dashicons dashicons-sos" style="color:#0ea5e9;"></span> <?php echo esc_html__( 'Priority VIP Support', 'linkchimp' ); ?></h3>
			<p><?php echo esc_html__( 'Get instant priority ticket support and direct help from our core development team whenever you need it.', 'linkchimp' ); ?></p>
		</div>
	</div>

	<!-- Free vs Pro Comparison Table -->
	<div class="linkchimp-table-card">
		<table class="linkchimp-compare-table">
			<thead>
				<tr>
					<th style="width: 50%;"><?php echo esc_html__( 'Features & Capabilities', 'linkchimp' ); ?></th>
					<th style="text-align: center; width: 25%;"><?php echo esc_html__( 'Free Version', 'linkchimp' ); ?></th>
					<th style="text-align: center; width: 25%; background: #ecfdf5; color: #047857; font-weight: 800;"><?php echo esc_html__( 'PRO Version ⚡', 'linkchimp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<tr>
					<td><strong><?php echo esc_html__( 'Keyword-based Auto Internal Linking', 'linkchimp' ); ?></strong></td>
					<td style="text-align: center;"><span class="linkchimp-check">✓</span></td>
					<td style="text-align: center; background: #f0fdf4;"><span class="linkchimp-check">✓</span></td>
				</tr>
				<tr>
					<td><strong><?php echo esc_html__( 'Max Links Per Post Control', 'linkchimp' ); ?></strong></td>
					<td style="text-align: center;"><span class="linkchimp-check">✓</span></td>
					<td style="text-align: center; background: #f0fdf4;"><span class="linkchimp-check">✓</span></td>
				</tr>
				<tr>
					<td><strong><?php echo esc_html__( 'Dofollow / Nofollow / Target Blank Settings', 'linkchimp' ); ?></strong></td>
					<td style="text-align: center;"><span class="linkchimp-check">✓</span></td>
					<td style="text-align: center; background: #f0fdf4;"><span class="linkchimp-check">✓</span></td>
				</tr>
				<tr>
					<td><strong><?php echo esc_html__( 'Live Editor Keyword Suggestions', 'linkchimp' ); ?></strong></td>
					<td style="text-align: center;"><span class="linkchimp-check">✓</span></td>
					<td style="text-align: center; background: #f0fdf4;"><span class="linkchimp-check">✓</span></td>
				</tr>
				<tr>
					<td><strong><?php echo esc_html__( 'WooCommerce Auto Product Generator', 'linkchimp' ); ?></strong></td>
					<td style="text-align: center;"><span class="linkchimp-cross">✕</span></td>
					<td style="text-align: center; background: #f0fdf4;"><span class="linkchimp-check">✓</span></td>
				</tr>
				<tr>
					<td><strong><?php echo esc_html__( 'Orphan Posts & Pages Audit (1-Click Fix)', 'linkchimp' ); ?></strong></td>
					<td style="text-align: center;"><span class="linkchimp-cross">✕</span></td>
					<td style="text-align: center; background: #f0fdf4;"><span class="linkchimp-check">✓</span></td>
				</tr>
				<tr>
					<td><strong><?php echo esc_html__( 'Orphan WooCommerce Products Audit', 'linkchimp' ); ?></strong></td>
					<td style="text-align: center;"><span class="linkchimp-cross">✕</span></td>
					<td style="text-align: center; background: #f0fdf4;"><span class="linkchimp-check">✓</span></td>
				</tr>
				<tr>
					<td><strong><?php echo esc_html__( 'Smart CSV Bulk Import (Auto-Match URLs)', 'linkchimp' ); ?></strong></td>
					<td style="text-align: center;"><span class="linkchimp-cross">✕</span></td>
					<td style="text-align: center; background: #f0fdf4;"><span class="linkchimp-check">✓</span></td>
				</tr>
				<tr>
					<td><strong><?php echo esc_html__( 'Wikipedia-Style Hover Link Tooltips', 'linkchimp' ); ?></strong></td>
					<td style="text-align: center;"><span class="linkchimp-cross">✕</span></td>
					<td style="text-align: center; background: #f0fdf4;"><span class="linkchimp-check">✓</span></td>
				</tr>
				<tr>
					<td><strong><?php echo esc_html__( 'Exclude Specific Categories & Post IDs', 'linkchimp' ); ?></strong></td>
					<td style="text-align: center;"><span class="linkchimp-cross">✕</span></td>
					<td style="text-align: center; background: #f0fdf4;"><span class="linkchimp-check">✓</span></td>
				</tr>
				<tr>
					<td><strong><?php echo esc_html__( 'Priority 24/7 Email & Ticket Support', 'linkchimp' ); ?></strong></td>
					<td style="text-align: center; color: #94a3b8;"><?php echo esc_html__( 'Community', 'linkchimp' ); ?></td>
					<td style="text-align: center; background: #f0fdf4; font-weight: 700; color: #047857;"><?php echo esc_html__( 'VIP Priority', 'linkchimp' ); ?></td>
				</tr>
			</tbody>
		</table>
	</div>

	<!-- Bottom Guarantee Box -->
	<div class="linkchimp-guarantee">
		<p>
			<span class="dashicons dashicons-shield" style="color:#22c55e; font-size:20px; vertical-align:middle;"></span>
			<strong><?php echo esc_html__( '100% Risk-Free 14-Day Money-Back Guarantee.', 'linkchimp' ); ?></strong>
			<?php echo esc_html__( 'If LinkChimp Pro doesn\'t improve your internal SEO, we will refund you in full.', 'linkchimp' ); ?>
		</p>
		<p style="margin-top: 15px;">
			<a href="<?php echo esc_url( $pro_buy_url ); ?>" target="_blank" class="linkchimp-btn-cta">
				<?php echo esc_html__( 'Get LinkChimp Pro Today ⚡', 'linkchimp' ); ?>
			</a>
		</p>
	</div>

</div>