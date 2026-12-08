<?php
/**
 * Newsletter opt-in notice (Acowebs feedback UI kit v1.0.0).
 *
 * Variables: $prefix, $notice_id, $plugin_name, $user_email.
 *
 * @package ACOQVW
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$acoqvw_id = 'acofb-' . $prefix;
?>
<div class="acofb acofb-notice" id="<?php echo esc_attr( $notice_id ); ?>" data-acofb="newsletter" role="region" aria-labelledby="<?php echo esc_attr( $acoqvw_id ); ?>-nl-title">
	<button type="button" class="acofb-close" aria-label="<?php esc_attr_e( 'Dismiss', 'quick-view-for-woocommerce' ); ?>" data-acofb-action="dismiss">
		<svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M3.5 3.5l9 9m0-9l-9 9" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
	</button>

	<div class="acofb-notice-body" data-acofb-step="form">
		<div class="acofb-intro">
			<span class="acofb-badge acofb-badge--lg" aria-hidden="true"><?php ACOQVW_Feedback::view( 'acowebs-logo' ); ?></span>
			<div class="acofb-intro-copy">
				<p class="acofb-eyebrow"><?php esc_html_e( 'Acowebs · WooCommerce plugins', 'quick-view-for-woocommerce' ); ?></p>
				<h2 class="acofb-headline" id="<?php echo esc_attr( $acoqvw_id ); ?>-nl-title"><?php esc_html_e( 'Get new Acowebs plugins and features first', 'quick-view-for-woocommerce' ); ?></h2>
				<p class="acofb-text">
					<?php
					/* translators: %s: plugin name */
					echo esc_html( sprintf( __( 'Thanks for using %s! Join our newsletter to hear about new plugins, feature updates and subscriber-only offers.', 'quick-view-for-woocommerce' ), $plugin_name ) );
					?>
				</p>
				<ul class="acofb-chips">
					<li class="acofb-chip acofb-chip--blue"><?php esc_html_e( 'New plugin launches', 'quick-view-for-woocommerce' ); ?></li>
					<li class="acofb-chip acofb-chip--mint"><?php esc_html_e( 'Feature updates', 'quick-view-for-woocommerce' ); ?></li>
					<li class="acofb-chip acofb-chip--cyan"><?php esc_html_e( 'WooCommerce tips', 'quick-view-for-woocommerce' ); ?></li>
					<li class="acofb-chip acofb-chip--gold"><?php esc_html_e( 'Subscriber-only offers', 'quick-view-for-woocommerce' ); ?></li>
				</ul>
			</div>
		</div>

		<form class="acofb-panel" novalidate>
			<div class="acofb-field">
				<label class="acofb-label" for="<?php echo esc_attr( $acoqvw_id ); ?>-nl-name"><?php esc_html_e( 'First name', 'quick-view-for-woocommerce' ); ?> <span class="acofb-optional"><?php esc_html_e( '(optional)', 'quick-view-for-woocommerce' ); ?></span></label>
				<input class="acofb-input" type="text" id="<?php echo esc_attr( $acoqvw_id ); ?>-nl-name" name="name" maxlength="255" autocomplete="given-name">
			</div>
			<div class="acofb-field">
				<label class="acofb-label" for="<?php echo esc_attr( $acoqvw_id ); ?>-nl-email"><?php esc_html_e( 'Email', 'quick-view-for-woocommerce' ); ?></label>
				<input class="acofb-input" type="email" id="<?php echo esc_attr( $acoqvw_id ); ?>-nl-email" name="email" value="<?php echo esc_attr( $user_email ); ?>" maxlength="320" autocomplete="email" required>
			</div>
			<div class="acofb-hp" aria-hidden="true">
				<label for="<?php echo esc_attr( $acoqvw_id ); ?>-nl-website">Website</label>
				<input type="text" id="<?php echo esc_attr( $acoqvw_id ); ?>-nl-website" name="website" tabindex="-1" autocomplete="off">
			</div>
			<div class="acofb-actions-row">
				<button type="submit" class="acofb-btn acofb-btn--primary" data-acofb-action="subscribe"><?php esc_html_e( 'Subscribe', 'quick-view-for-woocommerce' ); ?> <span class="acofb-btn-arrow" aria-hidden="true">&rarr;</span></button>
				<button type="button" class="acofb-btn acofb-btn--text" data-acofb-action="dismiss"><?php esc_html_e( 'Not now', 'quick-view-for-woocommerce' ); ?></button>
			</div>
			<p class="acofb-msg" role="status" aria-live="polite"></p>
			<p class="acofb-privacy">
				<svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8 1a3.5 3.5 0 0 0-3.5 3.5V6H4a1.5 1.5 0 0 0-1.5 1.5v6A1.5 1.5 0 0 0 4 15h8a1.5 1.5 0 0 0 1.5-1.5v-6A1.5 1.5 0 0 0 12 6h-.5V4.5A3.5 3.5 0 0 0 8 1Zm2 5V4.5a2 2 0 1 0-4 0V6h4Z"/></svg>
				<span>
					<?php esc_html_e( 'About two emails a month from Acowebs: new plugins, updates and offers. We never sell or share your email, and you can unsubscribe anytime.', 'quick-view-for-woocommerce' ); ?>
					<a class="acofb-link" href="<?php echo esc_url( 'https://acowebs.com/privacy-policy/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'quick-view-for-woocommerce' ); ?><span class="acofb-sr"> <?php esc_html_e( '(opens in a new tab)', 'quick-view-for-woocommerce' ); ?></span></a>
				</span>
			</p>
		</form>
	</div>

	<div class="acofb-thanks" data-acofb-step="thanks" tabindex="-1" hidden>
		<span class="acofb-thanks-icon" aria-hidden="true">
			<svg viewBox="0 0 24 24" focusable="false"><path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
		</span>
		<div>
			<h2 class="acofb-title"><?php esc_html_e( "You're in!", 'quick-view-for-woocommerce' ); ?></h2>
			<p class="acofb-sub"><?php esc_html_e( 'Watch your inbox for new plugins, updates and offers from Acowebs.', 'quick-view-for-woocommerce' ); ?></p>
		</div>
	</div>
</div>
