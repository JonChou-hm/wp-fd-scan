<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<script type="text/template" id="tmpl-wc-billingo-plus-modal-pro-version">
	<div class="wc-backbone-modal wc-billingo-plus-modal-pro-version">
		<div class="wc-backbone-modal-content">
			<section class="wc-backbone-modal-main" role="main">
				<header class="wc-backbone-modal-header">
					<h1>
						<?php if(WC_Billingo_Plus_Pro::is_pro_enabled()): ?>
							<span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('The PRO version is active', 'wc-billingo-plus'); ?>
						<?php else: ?>
							<span class="dashicons dashicons-warning"></span> <?php esc_html_e('The PRO version is expired', 'wc-billingo-plus'); ?>
						<?php endif; ?>
					</h1>
					<button class="modal-close modal-close-link dashicons dashicons-no-alt">
						<span class="screen-reader-text"><?php esc_html_e( 'Close modal panel', 'wc-billingo-plus' ); ?></span>
					</button>
				</header>
				<?php if(WC_Billingo_Plus_Pro::is_pro_enabled() || (!WC_Billingo_Plus_Pro::is_pro_enabled() && WC_Billingo_Plus_Pro::get_license_key())): ?>
					<article class="wc-billingo-plus-modal-pro-version-content wc-billingo-plus-settings-widget-pro-<?php if(WC_Billingo_Plus_Pro::is_pro_enabled()): ?>state-active<?php else: ?>state-expired<?php endif; ?>">
						<p>
							<span class="wc-billingo-plus-settings-widget-pro-label"><?php esc_html_e('License key', 'wc-billingo-plus'); ?></span><br>
							<?php echo esc_html(WC_Billingo_Plus_Pro::get_license_key()); ?>
						</p>
						<?php $license = WC_Billingo_Plus_Pro::get_license_key_meta(); ?>
						<?php if(isset($license['type'])): ?>
						<p class="single-license-info">
							<span class="wc-billingo-plus-settings-widget-pro-label"><?php esc_html_e('License type', 'wc-billingo-plus'); ?></span><br>
							<?php if ( $license['type'] == 'unlimited' ): ?>
								<?php esc_html_e( 'Unlimited', 'wc-billingo-plus' ); ?>
							<?php else: ?>
								<?php esc_html_e( 'Subscription', 'wc-billingo-plus' ); ?>
							<?php endif; ?>
						</p>
						<?php endif; ?>
						<?php if(isset($license['next_payment'])): ?>
						<p class="single-license-info">
							<span class="wc-billingo-plus-settings-widget-pro-label"><?php esc_html_e('Next payment', 'wc-billingo-plus'); ?></span><br>
							<?php echo esc_html($license['next_payment']); ?>
						</p>
						<?php endif; ?>
						<p><?php esc_html_e( 'If you want to activate the license on another website, you must first deactivate it on this website.', 'wc-billingo-plus' ); ?></p>
					</article>
				<?php endif; ?>
				<footer>
					<div class="inner">
						<a class="button-secondary" id="wc_billingo_plus_deactivate_pro"><?php esc_html_e( 'Deactivate license', 'wc-billingo-plus' ); ?></a>
						<a class="button-secondary" id="wc_billingo_plus_validate_pro"><?php esc_html_e( 'Reload license', 'wc-billingo-plus' ); ?></a>
					</div>
				</footer>
			</section>
		</div>
	</div>
	<div class="wc-backbone-modal-backdrop modal-close"></div>
</script>
