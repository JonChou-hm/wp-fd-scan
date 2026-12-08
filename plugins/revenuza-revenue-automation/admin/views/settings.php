<?php
/**
 * Settings admin view.
 *
 * @package Revenuza\RevenueAutomation
 *
 * @var string $page_title
 * @var string $page_slug
 */

defined( 'ABSPATH' ) || exit;

use Revenuza\RevenueAutomation\Admin\Settings;
?>
<form action="options.php" method="post" class="revenuza-settings-form">
	<?php
	settings_fields( Settings::OPTION_GROUP );
	do_settings_sections( Settings::PAGE_SLUG );
	submit_button();
	?>
</form>

<div class="revenuza-card" style="margin-top: 25px;">
	<h2><?php esc_html_e( 'Feature Module Configuration & Quick Navigation', 'revenuza-revenue-automation' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Configure dedicated settings, sequence triggers, and templates for each active revenue automation module:', 'revenuza-revenue-automation' ); ?>
	</p>

	<div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; margin-top: 15px;">
		<div style="background: #f9f9f9; padding: 15px; border: 1px solid #e5e5e5; border-radius: 4px;">
			<h4 style="margin: 0 0 5px 0; font-size: 14px;"><?php esc_html_e( 'WhatsApp Connection', 'revenuza-revenue-automation' ); ?></h4>
			<p style="font-size: 12px; color: #666; margin: 0 0 10px 0;"><?php esc_html_e( 'Configure Meta Cloud API credentials, test mode, and verify connection status.', 'revenuza-revenue-automation' ); ?></p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-connection' ) ); ?>" class="button button-small"><?php esc_html_e( 'Configure Connection', 'revenuza-revenue-automation' ); ?></a>
		</div>

		<div style="background: #f9f9f9; padding: 15px; border: 1px solid #e5e5e5; border-radius: 4px;">
			<h4 style="margin: 0 0 5px 0; font-size: 14px;"><?php esc_html_e( 'Order Notifications & Templates', 'revenuza-revenue-automation' ); ?></h4>
			<p style="font-size: 12px; color: #666; margin: 0 0 10px 0;"><?php esc_html_e( 'Map WooCommerce order events (New Order, Processing, Completed, Cancelled) to Meta templates.', 'revenuza-revenue-automation' ); ?></p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-templates' ) ); ?>" class="button button-small"><?php esc_html_e( 'Configure Notifications', 'revenuza-revenue-automation' ); ?></a>
		</div>

		<div style="background: #f9f9f9; padding: 15px; border: 1px solid #e5e5e5; border-radius: 4px;">
			<h4 style="margin: 0 0 5px 0; font-size: 14px;"><?php esc_html_e( 'Abandoned Cart Recovery', 'revenuza-revenue-automation' ); ?></h4>
			<p style="font-size: 12px; color: #666; margin: 0 0 10px 0;"><?php esc_html_e( 'Set cart abandonment delays, token expirations, recovery message sequences, and coupon incentives.', 'revenuza-revenue-automation' ); ?></p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-carts' ) ); ?>" class="button button-small"><?php esc_html_e( 'Configure Cart Recovery', 'revenuza-revenue-automation' ); ?></a>
		</div>

		<div style="background: #f9f9f9; padding: 15px; border: 1px solid #e5e5e5; border-radius: 4px;">
			<h4 style="margin: 0 0 5px 0; font-size: 14px;"><?php esc_html_e( 'Payment Recovery', 'revenuza-revenue-automation' ); ?></h4>
			<p style="font-size: 12px; color: #666; margin: 0 0 10px 0;"><?php esc_html_e( 'Configure max attempts, delay intervals, and template dispatches for pending or failed order payments.', 'revenuza-revenue-automation' ); ?></p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-payment-recovery' ) ); ?>" class="button button-small"><?php esc_html_e( 'Configure Payment Recovery', 'revenuza-revenue-automation' ); ?></a>
		</div>

		<div style="background: #f9f9f9; padding: 15px; border: 1px solid #e5e5e5; border-radius: 4px;">
			<h4 style="margin: 0 0 5px 0; font-size: 14px;"><?php esc_html_e( 'COD Verification', 'revenuza-revenue-automation' ); ?></h4>
			<p style="font-size: 12px; color: #666; margin: 0 0 10px 0;"><?php esc_html_e( 'Enable automated COD order confirmation links, reminder delays, and auto order status updates.', 'revenuza-revenue-automation' ); ?></p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-cod-orders' ) ); ?>" class="button button-small"><?php esc_html_e( 'Configure COD Verification', 'revenuza-revenue-automation' ); ?></a>
		</div>

		<div style="background: #f9f9f9; padding: 15px; border: 1px solid #e5e5e5; border-radius: 4px;">
			<h4 style="margin: 0 0 5px 0; font-size: 14px;"><?php esc_html_e( 'Automations & Campaigns', 'revenuza-revenue-automation' ); ?></h4>
			<p style="font-size: 12px; color: #666; margin: 0 0 10px 0;"><?php esc_html_e( 'Create custom trigger rules, build marketing broadcast campaigns, and analyze recovered revenue.', 'revenuza-revenue-automation' ); ?></p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-automations' ) ); ?>" class="button button-small"><?php esc_html_e( 'View Automations', 'revenuza-revenue-automation' ); ?></a>
		</div>
	</div>
</div>
