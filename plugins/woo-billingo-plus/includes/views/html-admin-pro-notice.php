<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>


<div class="wc-billingo-plus-settings wc-billingo-plus-pro-widget">
	<ul>
		<li><?php esc_html_e('Create invoices automatically based on the order status', 'wc-billingo-plus'); ?></li>
		<li><?php esc_html_e('Handle bank transfers automatically using Bankszinkron', 'wc-billingo-plus'); ?></li>
		<li><?php esc_html_e('Attach the invoices to the e-mails sent by WooCommerce', 'wc-billingo-plus'); ?></li>
		<li><?php esc_html_e('Simplify the purchase process for your private customers with e-receipts', 'wc-billingo-plus'); ?></li>
		<li><?php esc_html_e('Advanced features, including multiple accounts, bulk actions and advanced tax rates', 'wc-billingo-plus'); ?></li>
	</ul>
	<div class="wc-billingo-plus-pro-widget-cta">
		<a class="button button-primary button-hero" href="https://visztpeter.me/woocommerce-billingo-plus-hu/">
			<span class="dashicons dashicons-cart"></span> 
			<span><?php esc_html_e( 'Purchase PRO version', 'wc-billingo-plus' ); ?></span>
		</a>
		<span>
			<strong><small><?php esc_html_e('from', 'wc-billingo-plus'); ?></small> <span><?php esc_html_e( '30 EUR / year', 'wc-billingo-plus' ); ?></span></strong>
		</span>
	</div>
	<div class="wc-billingo-plus-pro-widget-activate">
		<input class="input-text regular-input" type="text" name="woocommerce_wc_billingo_plus_pro_key" id="woocommerce_wc_billingo_plus_pro_key" value="" placeholder="<?php esc_html_e( 'License key', 'wc-billingo-plus' ); ?>">
		<button class="button" type="button" id="wc_billingo_plus_activate_pro"><?php esc_html_e('Activate', 'wc-billingo-plus'); ?></button>
	</div>
	<div class="wc-billingo-plus-pro-widget-notice" style="display:none">
		<span class="dashicons dashicons-warning"></span>
		<p></p>
	</div>
	
</div>
