<?php
/**
 * Gift card apply/remove field at cart & checkout.
 *
 * @var array $applied Applied card codes => card IDs
 * @package WPC_Gift_Cards
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="wpcgc-redeem-wrapper">
	<div class="wpcgc-redeem-header">
		<span class="wpcgc-redeem-title">🎁 <?php esc_html_e( 'Have a gift card?', 'wpc-egift-cards' ); ?></span>
	</div>
	<div class="wpcgc-redeem-form">
		<div class="wpcgc-redeem-input-group">
			<input type="text" id="wpcgc-redeem-code" class="wpcgc-redeem-input"
			       placeholder="<?php esc_attr_e( 'Enter gift card code', 'wpc-egift-cards' ); ?>"
			       autocomplete="off" spellcheck="false" />
			<button type="button" id="wpcgc-apply-btn" class="wpcgc-redeem-btn"><?php esc_html_e( 'Apply', 'wpc-egift-cards' ); ?></button>
		</div>
		<div id="wpcgc-redeem-message" class="wpcgc-redeem-message"></div>
	</div>
	<?php if ( ! empty( $applied ) ) : ?>
		<div class="wpcgc-applied-list">
			<?php foreach ( $applied as $code => $card_id ) :
				$card = Wpcgc_Card_Manager::get( $card_id );
				if ( ! $card ) { continue; }
				?>
				<div class="wpcgc-applied-item" data-code="<?php echo esc_attr( $code ); ?>">
					<div class="wpcgc-applied-info">
						<span class="wpcgc-applied-code"><?php echo esc_html( Wpcgc_Card_Manager::format_code( $code ) ); ?></span>
						<span class="wpcgc-applied-balance"><?php echo wp_kses_post( wc_price( $card->current_balance, [ 'currency' => $card->currency ] ) ); ?></span>
					</div>
					<button type="button" class="wpcgc-remove-card-btn" data-code="<?php echo esc_attr( $code ); ?>"
					        title="<?php esc_attr_e( 'Remove', 'wpc-egift-cards' ); ?>">×</button>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
