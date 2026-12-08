<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>

<div class="wc-billingo-plus-settings-submenu">
	<?php if(WC_Billingo_Plus_Pro::is_pro_enabled() || (!WC_Billingo_Plus_Pro::is_pro_enabled() && WC_Billingo_Plus_Pro::get_license_key())): ?>
		<?php if(WC_Billingo_Plus_Pro::is_pro_enabled()): ?>
			<a href="#" class="wc-billingo-plus-settings-submenu-pro button pro-active">
				<span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('The PRO version is active', 'wc-billingo-plus'); ?>
			</a>
		<?php else: ?>
			<a href="#" class="wc-billingo-plus-settings-submenu-pro button expired">
				<span class="dashicons dashicons-warning"></span> <?php esc_html_e('The PRO version is expired', 'wc-billingo-plus'); ?>
			</a>
		<?php endif; ?>
	<?php else: ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=wc-billingo-plus&section=automations' ) ); ?>" class="wc-billingo-plus-settings-submenu-pro-setup button">
			<span class="dashicons dashicons-cart"></span> <?php esc_html_e('Setup PRO version', 'wc-billingo-plus'); ?>
		</a>
	<?php endif; ?>
	<a class="button" href="https://visztpeter.me/dokumentacio/" target="_blank"><span class="dashicons dashicons-editor-help"></span> <?php esc_html_e( 'Documentation', 'wc-billingo-plus' ); ?></a>
	<a class="button" href="https://wordpress.org/support/plugin/woo-billingo-plus/" target="_blank"><span class="dashicons dashicons-admin-comments"></span> <?php esc_html_e( 'Forum', 'wc-billingo-plus' ); ?></a>
	<a class="button" href="https://wordpress.org/support/plugin/woo-billingo-plus/reviews/#new-post" target="_blank"><span class="dashicons dashicons-star-filled"></span> <?php esc_html_e( 'Review', 'wc-billingo-plus' ); ?></a>

	<?php include( dirname( __FILE__ ) . '/html-modal-pro-version.php' ); ?>
</div>