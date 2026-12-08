<?php
/**
 * Abandoned cart recovery — Privacy & capture panel.
 *
 * Injected into the shared Zypento admin page via the
 * `zypento_admin_page_content` action. Matches the section-row
 * pattern used by the shell-owned panels so it visually belongs.
 *
 * Local variables in scope (set by the action handler):
 *   $zypento_ac_collect_email  bool — current toggle state.
 *
 * Wrapped in <section class="zypento-panel" data-panel="..."> so
 * the tab-swap JS can show/hide it without colliding with the
 * shell-owned panels.
 *
 * @package zypento-abandoned-cart-recovery
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<section class="zypento-panel" data-panel=".zypento-privacy-capture">

	<form class="zypento-cart-settings-content" novalidate>

		<div class="zypento-panel-head">
			<h1><?php esc_html_e( 'Privacy &amp; capture', 'zypento-abandoned-cart-recovery' ); ?></h1>
			<p><?php esc_html_e( 'Control which shopper data leaves your store and how Zypento uses it.', 'zypento-abandoned-cart-recovery' ); ?></p>
		</div>

		<div class="zypento-section-row">
			<div class="zypento-section-desc">
				<h3><?php esc_html_e( 'Collect shopper email at checkout', 'zypento-abandoned-cart-recovery' ); ?></h3>
				<p>
					<?php esc_html_e( 'When ON, the email a guest types into the WooCommerce checkout is sent to Zypento and used to deliver cart-recovery emails. When OFF (the default), guest carts are still tracked for analytics, but recovery emails cannot be sent to guest checkouts. Logged-in customer carts are unaffected.', 'zypento-abandoned-cart-recovery' ); ?>
					<br><br>
					<a href="https://zypento.com/help/cart-recovery-compliance" target="_blank" rel="noopener"><?php esc_html_e( 'Read the compliance guide →', 'zypento-abandoned-cart-recovery' ); ?></a>
				</p>
			</div>
			<div class="zypento-section-ctrl" data-type="collect_checkout_email">
				<div class="zypento-ctrl-row">
					<div class="zypento-toggle"
					     data-toggle
					     data-name="collect_checkout_email"
					     <?php echo ! empty( $zypento_ac_collect_email ) ? 'data-on="yes"' : ''; ?>></div>
					<span class="zypento-ctrl-label"><?php esc_html_e( 'Enabled', 'zypento-abandoned-cart-recovery' ); ?></span>
				</div>

				<div class="zypento-locked">
					<div class="zypento-locked-row">
						<div>
							<div class="zypento-ctrl-label"><?php esc_html_e( 'Before turning this on…', 'zypento-abandoned-cart-recovery' ); ?></div>
							<div class="zypento-ctrl-hint" style="margin-top: 4px;">
								<?php esc_html_e( 'Make sure you have a lawful basis (soft opt-in under PECR / GDPR, or explicit consent at checkout) and that your privacy notice tells shoppers their email may be used for cart-recovery messaging.', 'zypento-abandoned-cart-recovery' ); ?>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>

		<div class="zypento-panel-foot">
			<p class="zypento-msg zypento-cart-message"></p>
			<button type="button" class="zypento-btn is-primary zypento-cart-submit"><?php esc_html_e( 'Save changes', 'zypento-abandoned-cart-recovery' ); ?></button>
		</div>

	</form>

</section>
