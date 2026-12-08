<?php
/**
 * Revenue & Analytics admin view.
 *
 * @package Revenuza\RevenueAutomation
 *
 * @var string $page_title
 * @var string $page_slug
 */

defined( 'ABSPATH' ) || exit;

use Revenuza\RevenueAutomation\Analytics\AnalyticsService;
use Revenuza\RevenueAutomation\Analytics\RevenueRepository;

$analytics_service = new AnalyticsService();
$revenue_repo      = new RevenueRepository();

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$days_filter    = absint( $_GET['days'] ?? 0 );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$current_page   = max( 1, absint( $_GET['paged'] ?? 1 ) );
$items_per_page = 20;

$metrics      = $analytics_service->get_summary_metrics( $days_filter );
$attributions = $revenue_repo->query_attributions(
	array(
		'days'     => $days_filter,
		'page'     => $current_page,
		'per_page' => $items_per_page,
	)
);
$total_count  = $revenue_repo->count( array( 'days' => $days_filter ) );
$total_pages  = max( 1, (int) ceil( $total_count / $items_per_page ) );

$currency_sym = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$';
?>

<div class="revenuza-card" style="margin-bottom: 20px;">
	<div style="display:flex; justify-content:space-between; align-items:center;">
		<div>
			<h2 style="margin:0;"><?php esc_html_e( 'Revenue Attribution & Analytics', 'revenuza-revenue-automation' ); ?></h2>
			<p class="description" style="margin: 5px 0 0 0;">
				<?php esc_html_e( 'Track measurable sales revenue recovered through automated WhatsApp messaging.', 'revenuza-revenue-automation' ); ?>
			</p>
		</div>

		<!-- Date Filter -->
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex; gap:10px; align-items:center;">
			<input type="hidden" name="page" value="revenuza-revenue" />
			<label for="revenuza_days_filter" style="font-weight:600; font-size:12px;"><?php esc_html_e( 'Time Period:', 'revenuza-revenue-automation' ); ?></label>
			<select id="revenuza_days_filter" name="days" onchange="this.form.submit();" style="font-size:12px;">
				<option value="0" <?php selected( $days_filter, 0 ); ?>><?php esc_html_e( 'All Time', 'revenuza-revenue-automation' ); ?></option>
				<option value="7" <?php selected( $days_filter, 7 ); ?>><?php esc_html_e( 'Last 7 Days', 'revenuza-revenue-automation' ); ?></option>
				<option value="30" <?php selected( $days_filter, 30 ); ?>><?php esc_html_e( 'Last 30 Days', 'revenuza-revenue-automation' ); ?></option>
				<option value="90" <?php selected( $days_filter, 90 ); ?>><?php esc_html_e( 'Last 90 Days', 'revenuza-revenue-automation' ); ?></option>
			</select>
		</form>
	</div>
</div>

<!-- KPI Cards Grid -->
<div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin-bottom: 20px;">
	<div class="revenuza-card" style="border-left: 4px solid #2e7d32; padding: 15px;">
		<div style="font-size: 11px; text-transform: uppercase; color: #666; font-weight: 600; margin-bottom: 5px;">
			<?php esc_html_e( 'Total Recovered Revenue', 'revenuza-revenue-automation' ); ?>
		</div>
		<div style="font-size: 24px; font-weight: 700; color: #2e7d32;">
			<?php echo esc_html( $metrics['formatted_recovered'] ); ?>
		</div>
	</div>

	<div class="revenuza-card" style="border-left: 4px solid #0288d1; padding: 15px;">
		<div style="font-size: 11px; text-transform: uppercase; color: #666; font-weight: 600; margin-bottom: 5px;">
			<?php esc_html_e( 'Cart Recovery Revenue', 'revenuza-revenue-automation' ); ?>
		</div>
		<div style="font-size: 24px; font-weight: 700; color: #0288d1;">
			<?php echo esc_html( $currency_sym . number_format( floatval( $metrics['by_type']['cart_recovery']['total'] ?? 0 ), 2 ) ); ?>
		</div>
		<div style="font-size: 11px; color: #888; margin-top: 4px;">
			<?php echo esc_html( (int) ( $metrics['by_type']['cart_recovery']['count'] ?? 0 ) . ' ' . __( 'orders recovered', 'revenuza-revenue-automation' ) ); ?>
		</div>
	</div>

	<div class="revenuza-card" style="border-left: 4px solid #ed6c02; padding: 15px;">
		<div style="font-size: 11px; text-transform: uppercase; color: #666; font-weight: 600; margin-bottom: 5px;">
			<?php esc_html_e( 'COD & Payment Recovery', 'revenuza-revenue-automation' ); ?>
		</div>
		<?php
		$cod_val     = floatval( $metrics['by_type']['cod_recovery']['total'] ?? 0 );
		$pay_val     = floatval( $metrics['by_type']['payment_recovery']['total'] ?? 0 );
		$cod_pay_tot = $cod_val + $pay_val;
		?>
		<div style="font-size: 24px; font-weight: 700; color: #ed6c02;">
			<?php echo esc_html( $currency_sym . number_format( $cod_pay_tot, 2 ) ); ?>
		</div>
		<div style="font-size: 11px; color: #888; margin-top: 4px;">
			<?php echo esc_html( ( (int) ( $metrics['by_type']['cod_recovery']['count'] ?? 0 ) + (int) ( $metrics['by_type']['payment_recovery']['count'] ?? 0 ) ) . ' ' . __( 'orders verified', 'revenuza-revenue-automation' ) ); ?>
		</div>
	</div>

	<div class="revenuza-card" style="border-left: 4px solid #7b1fa2; padding: 15px;">
		<div style="font-size: 11px; text-transform: uppercase; color: #666; font-weight: 600; margin-bottom: 5px;">
			<?php esc_html_e( 'Automation Workflows', 'revenuza-revenue-automation' ); ?>
		</div>
		<div style="font-size: 24px; font-weight: 700; color: #7b1fa2;">
			<?php echo esc_html( $currency_sym . number_format( floatval( $metrics['by_type']['automation']['total'] ?? 0 ), 2 ) ); ?>
		</div>
		<div style="font-size: 11px; color: #888; margin-top: 4px;">
			<?php echo esc_html( (int) ( $metrics['by_type']['automation']['count'] ?? 0 ) . ' ' . __( 'orders attributed', 'revenuza-revenue-automation' ) ); ?>
		</div>
	</div>
</div>

<!-- Detailed Attributions Table -->
<div class="revenuza-card">
	<h2><?php esc_html_e( 'Attributed Orders', 'revenuza-revenue-automation' ); ?></h2>
	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col" style="width: 150px;"><?php esc_html_e( 'Date', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 100px;"><?php esc_html_e( 'Order ID', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 160px;"><?php esc_html_e( 'Attribution Source', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 110px; text-align:right;"><?php esc_html_e( 'Order Total', 'revenuza-revenue-automation' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $attributions ) ) : ?>
				<tr>
					<td colspan="4" style="text-align: center; color: #666; padding: 20px;">
						<?php esc_html_e( 'No attributed revenue records found for this period.', 'revenuza-revenue-automation' ); ?>
					</td>
				</tr>
			<?php else : ?>
				<?php foreach ( $attributions as $attr ) : ?>
					<?php
					$attr_type   = (string) ( $attr['attribution_type'] ?? '' );
					$label       = ucwords( str_replace( '_', ' ', $attr_type ) );
					$badge_color = match ( $attr_type ) {
						'cart_recovery'    => '#0288d1',
						'payment_recovery' => '#ed6c02',
						'cod_recovery'     => '#2e7d32',
						'automation'       => '#7b1fa2',
						default            => '#666666',
					};
	?>
					<tr>
						<td><?php echo esc_html( (string) ( $attr['attributed_at'] ?? '' ) ); ?></td>
						<td>
							<a href="<?php echo esc_url( admin_url( 'post.php?post=' . absint( $attr['order_id'] ) . '&action=edit' ) ); ?>">
								<strong>#<?php echo esc_html( (string) $attr['order_id'] ); ?></strong>
							</a>
						</td>
						<td>
							<span style="display:inline-block; padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; color:#fff; background-color:<?php echo esc_attr( $badge_color ); ?>;">
								<?php echo esc_html( $label ); ?>
							</span>
						</td>
						<td style="text-align:right; font-weight:600;">
							<?php echo esc_html( $currency_sym . number_format( floatval( $attr['order_total'] ), 2 ) ); ?>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>

	<?php if ( $total_pages > 1 ) : ?>
		<div class="tablenav" style="margin-top: 15px;">
			<div class="tablenav-pages">
				<?php
				echo paginate_links( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					array(
						'base'      => add_query_arg( 'paged', '%#%' ),
						'format'    => '',
						'prev_text' => '&laquo;',
						'next_text' => '&raquo;',
						'total'     => $total_pages,
						'current'   => $current_page,
					)
				);
				?>
			</div>
		</div>
	<?php endif; ?>
</div>
