<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_pro = Quickout_Limits::is_pro();
?>
<div class="wrap quickout-wrap">
	<?php
	Quickout_Admin::render_banner(
		'dashicons-star-filled',
		__( 'Quickout Pro', 'quickout' ),
		$is_pro ? __( 'Every Pro feature is free during launch — no license needed.', 'quickout' ) : __( 'Unlock unlimited funnels and every conversion feature.', 'quickout' ),
		$is_pro ? __( '🎁 Free During Launch', 'quickout' ) : __( 'Free Plan', 'quickout' )
	);
	?>

	<div class="quickout-layout">
		<div>
			<?php if ( $is_pro ) : ?>
				<div class="quickout-card">
					<h2>🎁 <?php esc_html_e( 'Everything is unlocked, free', 'quickout' ); ?></h2>
					<p><?php esc_html_e( "For a limited time, every Pro feature — unlimited funnels, order bumps, multistep checkout, instant checkout, analytics, and one-click upsells — is unlocked on every install, free. No license key, no trial countdown.", 'quickout' ); ?></p>
				</div>
			<?php else : ?>
				<div class="quickout-card">
					<p><?php esc_html_e( 'You are on Quickout Free — 1 active funnel plus core checkout customization, free forever.', 'quickout' ); ?></p>

					<h2><?php esc_html_e( 'What Pro unlocks', 'quickout' ); ?></h2>
					<ul class="quickout-pro-list">
						<li><?php esc_html_e( 'Unlimited funnels', 'quickout' ); ?></li>
						<li><?php esc_html_e( 'Order bumps at checkout', 'quickout' ); ?></li>
						<li><?php esc_html_e( 'Multistep checkout layout', 'quickout' ); ?></li>
						<li><?php esc_html_e( 'Distraction-free "instant checkout" layout', 'quickout' ); ?></li>
						<li><?php esc_html_e( 'Per-funnel conversion analytics', 'quickout' ); ?></li>
						<li><?php esc_html_e( 'One-click post-purchase upsells (charges the saved card again — no re-entering details)', 'quickout' ); ?></li>
						<li><?php esc_html_e( 'Priority support', 'quickout' ); ?></li>
					</ul>

					<p style="margin-top:20px;">
						<a href="https://saifbrand.com/quickout" target="_blank" rel="noopener" class="quickout-btn">
							<?php esc_html_e( 'See Pricing & Upgrade →', 'quickout' ); ?>
						</a>
					</p>
				</div>
			<?php endif; ?>
		</div>

		<div>
			<?php Quickout_Admin::render_sidebar(); ?>
		</div>
	</div>
</div>
