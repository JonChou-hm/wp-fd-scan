<?php
/**
 * Dashboard admin view.
 *
 * @package Revenuza\RevenueAutomation
 *
 * @var string $page_title
 * @var string $page_slug
 */

defined( 'ABSPATH' ) || exit;

use Revenuza\RevenueAutomation\API\WhatsAppAuth;
use Revenuza\RevenueAutomation\Analytics\AnalyticsService;
use Revenuza\RevenueAutomation\Database\Migration;

$analytics_service = new AnalyticsService();
$metrics           = $analytics_service->get_summary_metrics( 30 );
$connection        = WhatsAppAuth::get_connection_status();
$is_connected      = ! empty( $connection['is_connected'] );
$is_test_mode      = ! empty( $connection['is_test_mode'] );
?>

<?php if ( $is_test_mode ) : ?>
	<div class="notice notice-warning revenuza-test-mode-banner">
		<p>
			<strong><?php esc_html_e( 'Developer/Test Mode Active', 'revenuza-revenue-automation' ); ?></strong><br />
			<?php esc_html_e( 'Messages are simulated and are not sent through WhatsApp.', 'revenuza-revenue-automation' ); ?>
		</p>
	</div>
<?php endif; ?>

<!-- Dashboard Summary -->
<div class="revenuza-card" style="margin-bottom: 20px;">
	<h2><?php esc_html_e( 'Revenue Automation Overview', 'revenuza-revenue-automation' ); ?></h2>
	<p><?php esc_html_e( 'Automated customer communication & revenue recovery performance for the last 30 days.', 'revenuza-revenue-automation' ); ?></p>
</div>

<!-- KPI Cards Grid -->
<div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin-bottom: 20px;">
	<div class="revenuza-card" style="border-left: 4px solid #2e7d32; padding: 15px;">
		<div style="font-size: 11px; text-transform: uppercase; color: #666; font-weight: 600; margin-bottom: 5px;">
			<?php esc_html_e( '30-Day Recovered Revenue', 'revenuza-revenue-automation' ); ?>
		</div>
		<div style="font-size: 24px; font-weight: 700; color: #2e7d32;">
			<?php echo esc_html( $metrics['formatted_recovered'] ); ?>
		</div>
	</div>

	<div class="revenuza-card" style="border-left: 4px solid #0288d1; padding: 15px;">
		<div style="font-size: 11px; text-transform: uppercase; color: #666; font-weight: 600; margin-bottom: 5px;">
			<?php esc_html_e( 'Cart Recovery Rate', 'revenuza-revenue-automation' ); ?>
		</div>
		<div style="font-size: 24px; font-weight: 700; color: #0288d1;">
			<?php echo esc_html( (string) $metrics['cart_recovery']['rate'] . '%' ); ?>
		</div>
		<div style="font-size: 11px; color: #888; margin-top: 4px;">
			<?php echo esc_html( (int) $metrics['cart_recovery']['recovered'] . ' ' . __( 'carts recovered', 'revenuza-revenue-automation' ) ); ?>
		</div>
	</div>

	<div class="revenuza-card" style="border-left: 4px solid #ed6c02; padding: 15px;">
		<div style="font-size: 11px; text-transform: uppercase; color: #666; font-weight: 600; margin-bottom: 5px;">
			<?php esc_html_e( 'COD Confirmation Rate', 'revenuza-revenue-automation' ); ?>
		</div>
		<div style="font-size: 24px; font-weight: 700; color: #ed6c02;">
			<?php echo esc_html( (string) $metrics['cod_verification']['rate'] . '%' ); ?>
		</div>
		<div style="font-size: 11px; color: #888; margin-top: 4px;">
			<?php echo esc_html( (int) $metrics['cod_verification']['confirmed'] . ' ' . __( 'orders confirmed', 'revenuza-revenue-automation' ) ); ?>
		</div>
	</div>

	<div class="revenuza-card" style="border-left: 4px solid #7b1fa2; padding: 15px;">
		<div style="font-size: 11px; text-transform: uppercase; color: #666; font-weight: 600; margin-bottom: 5px;">
			<?php esc_html_e( 'Messages Sent', 'revenuza-revenue-automation' ); ?>
		</div>
		<div style="font-size: 24px; font-weight: 700; color: #7b1fa2;">
			<?php echo esc_html( (string) $metrics['messages']['sent'] ); ?>
		</div>
		<div style="font-size: 11px; color: #888; margin-top: 4px;">
			<?php echo esc_html( (string) $metrics['messages']['read_rate'] . '% ' . __( 'read rate', 'revenuza-revenue-automation' ) ); ?>
		</div>
	</div>
</div>

<!-- System Status & Quick Actions -->
<div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px;">
	<div class="revenuza-card">
		<h3><?php esc_html_e( 'Quick Actions', 'revenuza-revenue-automation' ); ?></h3>
		<div style="display: flex; gap: 10px; flex-wrap: wrap; margin-top: 15px;">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-connection' ) ); ?>" class="button button-primary"><?php esc_html_e( 'WhatsApp Connection', 'revenuza-revenue-automation' ); ?></a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-templates' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Templates & Order Notifications', 'revenuza-revenue-automation' ); ?></a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-automations' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Automations', 'revenuza-revenue-automation' ); ?></a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-revenue' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Detailed Analytics', 'revenuza-revenue-automation' ); ?></a>
		</div>
	</div>

	<div class="revenuza-card">
		<h3><?php esc_html_e( 'System Status', 'revenuza-revenue-automation' ); ?></h3>
		<ul class="revenuza-status-list" style="margin-top: 10px;">
			<li>
				<strong><?php esc_html_e( 'WhatsApp API Mode', 'revenuza-revenue-automation' ); ?>:</strong>
				<span style="font-weight:600; color: <?php echo $is_test_mode ? '#ed6c02' : '#2e7d32'; ?>;">
					<?php echo $is_test_mode ? esc_html__( 'Developer/Test Mode', 'revenuza-revenue-automation' ) : esc_html__( 'Live Meta API', 'revenuza-revenue-automation' ); ?>
				</span>
			</li>
			<li>
				<strong><?php esc_html_e( 'Plugin Version', 'revenuza-revenue-automation' ); ?>:</strong>
				<?php echo esc_html( REVENUZA_RA_VERSION ); ?>
			</li>
			<li>
				<strong><?php esc_html_e( 'Database Schema', 'revenuza-revenue-automation' ); ?>:</strong>
				<?php echo Migration::tables_exist() ? esc_html__( 'Ready', 'revenuza-revenue-automation' ) : esc_html__( 'Missing', 'revenuza-revenue-automation' ); ?>
			</li>
		</ul>
	</div>
</div>
