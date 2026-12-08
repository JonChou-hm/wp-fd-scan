<?php
/**
 * Check Balance shortcode template [wpcgc_check_balance].
 *
 * @package WPC_Gift_Cards
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="wpcgc-redeem-wrapper wpcgc-check-balance-wrapper">
	<div class="wpcgc-redeem-header">
		<span class="wpcgc-redeem-title">💳 <?php esc_html_e( 'Check Gift Card Balance', 'wpc-egift-cards' ); ?></span>
	</div>
	<div class="wpcgc-redeem-form">
		<div class="wpcgc-redeem-input-group">
			<input type="text" id="wpcgc-balance-code" class="wpcgc-redeem-input"
			       placeholder="<?php esc_attr_e( 'Enter gift card code', 'wpc-egift-cards' ); ?>"
			       autocomplete="off" spellcheck="false" />
			<button type="button" id="wpcgc-balance-check-btn" class="wpcgc-redeem-btn">
				<?php esc_html_e( 'Check Balance', 'wpc-egift-cards' ); ?>
			</button>
		</div>
		<div id="wpcgc-balance-result" class="wpcgc-redeem-message" style="display:none;">
			<div class="wpcgc-balance-amount"></div>
			<div class="wpcgc-balance-details"></div>
		</div>
	</div>
</div>
