<?php
/**
 * Campaigns management admin view.
 *
 * @package Revenuza\RevenueAutomation
 *
 * @var string $page_title
 * @var string $page_slug
 */

defined( 'ABSPATH' ) || exit;

use Revenuza\RevenueAutomation\API\WhatsAppAuth;
use Revenuza\RevenueAutomation\Core\EntitlementManager;
use Revenuza\RevenueAutomation\Database\Schema;
use Revenuza\RevenueAutomation\Templates\TemplateRepository;

$tmpl_repo    = new TemplateRepository();
$connection   = WhatsAppAuth::get_connection_status();
$is_test_mode = ! empty( $connection['is_test_mode'] );
$has_pro      = EntitlementManager::can( 'campaigns' );
$templates    = $tmpl_repo->get_all_for_select();

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$notice_code = isset( $_GET['revenuza_notice'] ) ? sanitize_key( wp_unslash( $_GET['revenuza_notice'] ) ) : '';

global $wpdb;
$table_name = $wpdb->prefix . 'revenuza_campaigns';

// Query campaigns if table exists.
$campaigns = array();
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name ) {
	$campaigns = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}revenuza_campaigns ORDER BY id DESC LIMIT %d", 50 ), ARRAY_A );
}
?>

<?php if ( $is_test_mode ) : ?>
	<div class="notice notice-warning revenuza-test-mode-banner">
		<p>
			<strong><?php esc_html_e( 'Developer/Test Mode', 'revenuza-revenue-automation' ); ?></strong><br />
			<?php esc_html_e( 'Messages are simulated and will not be sent via Meta WhatsApp API.', 'revenuza-revenue-automation' ); ?>
		</p>
	</div>
<?php endif; ?>

<?php if ( 'pro_required' === $notice_code ) : ?>
	<div class="notice notice-warning is-dismissible">
		<p>
			<strong><?php esc_html_e( 'Pro Extension Required', 'revenuza-revenue-automation' ); ?>:</strong>
			<?php esc_html_e( 'Targeted WhatsApp Broadcast Campaigns require the Pro Extension. Please upgrade to Pro to create and execute broadcast campaigns.', 'revenuza-revenue-automation' ); ?>
		</p>
	</div>
<?php elseif ( 'campaign_saved' === $notice_code ) : ?>
	<div class="notice notice-success is-dismissible">
		<p><?php esc_html_e( 'Campaign saved successfully.', 'revenuza-revenue-automation' ); ?></p>
	</div>
<?php elseif ( 'campaign_paused' === $notice_code ) : ?>
	<div class="notice notice-info is-dismissible">
		<p><?php esc_html_e( 'Campaign paused.', 'revenuza-revenue-automation' ); ?></p>
	</div>
<?php elseif ( 'campaign_resumed' === $notice_code ) : ?>
	<div class="notice notice-success is-dismissible">
		<p><?php esc_html_e( 'Campaign resumed.', 'revenuza-revenue-automation' ); ?></p>
	</div>
<?php elseif ( 'campaign_cancelled' === $notice_code ) : ?>
	<div class="notice notice-warning is-dismissible">
		<p><?php esc_html_e( 'Campaign cancelled.', 'revenuza-revenue-automation' ); ?></p>
	</div>
<?php elseif ( 'campaign_archived' === $notice_code ) : ?>
	<div class="notice notice-secondary is-dismissible">
		<p><?php esc_html_e( 'Campaign archived.', 'revenuza-revenue-automation' ); ?></p>
	</div>
<?php endif; ?>

<?php if ( ! $has_pro ) : ?>
	<div class="revenuza-card" style="background: linear-gradient(135deg, #128C7E 0%, #075E54 100%); color: #fff; padding: 25px; border-radius: 8px; margin-bottom: 20px;">
		<div style="display: flex; justify-content: space-between; align-items: center;">
			<div>
				<h2 style="color: #fff; margin-top: 0; font-size: 22px;"><?php esc_html_e( 'Targeted WhatsApp Broadcast Campaigns (PRO)', 'revenuza-revenue-automation' ); ?></h2>
				<p style="font-size: 14px; max-width: 650px; margin-bottom: 0; line-height: 1.5; color: #e0f2f1;">
					<?php esc_html_e( 'Engage customers with targeted marketing broadcasts, seasonal flash sales, VIP discount offers, and automated customer win-back sequences. Features customer segment filters, dynamic coupon incentives, rate-limited Action Scheduler batching, and revenue attribution.', 'revenuza-revenue-automation' ); ?>
				</p>
			</div>
			<div style="text-align: right;">
				<a href="https://revenuza.com/pricing" target="_blank" class="button button-primary button-hero" style="background: #25D366; border-color: #25D366; color: #fff; font-weight: bold;">
					<?php esc_html_e( 'Upgrade to Pro', 'revenuza-revenue-automation' ); ?>
				</a>
			</div>
		</div>
	</div>
<?php endif; ?>

<div class="revenuza-card">
	<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 15px;">
		<div>
			<h2 style="margin:0;"><?php esc_html_e( 'WhatsApp Broadcast Campaigns', 'revenuza-revenue-automation' ); ?></h2>
			<p class="description" style="margin: 5px 0 0 0;">
				<?php esc_html_e( 'Schedule rate-limited marketing promotional broadcasts to target customer segments with dynamic coupons and revenue tracking.', 'revenuza-revenue-automation' ); ?>
			</p>
		</div>
	</div>

	<!-- Campaigns List Table -->
	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col" style="width: 50px;"><?php esc_html_e( 'ID', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 200px;"><?php esc_html_e( 'Campaign Name', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 120px;"><?php esc_html_e( 'Status', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 140px;"><?php esc_html_e( 'Scheduled At', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 120px;"><?php esc_html_e( 'Progress Cursor', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 160px; text-align:right;"><?php esc_html_e( 'Actions', 'revenuza-revenue-automation' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $campaigns ) ) : ?>
				<tr>
					<td colspan="6" style="text-align: center; color: #666; padding: 20px;">
						<?php esc_html_e( 'No broadcast campaigns found. Create your first promotional campaign below.', 'revenuza-revenue-automation' ); ?>
					</td>
				</tr>
			<?php else : ?>
				<?php foreach ( $campaigns as $camp ) : ?>
					<?php
					$c_status    = (string) ( $camp['status'] ?? 'draft' );
					$badge_style = match ( $c_status ) {
						'completed'  => 'background:#e8f5e9; color:#2e7d32; border:1px solid #a5d6a7;',
						'processing' => 'background:#e3f2fd; color:#1565c0; border:1px solid #90caf9;',
						'scheduled'  => 'background:#fff8e1; color:#f57f17; border:1px solid #ffe082;',
						'paused'     => 'background:#fff3e0; color:#e65100; border:1px solid #ffe0b2;',
						'cancelled'  => 'background:#ffebee; color:#c62828; border:1px solid #ef9a9a;',
						default      => 'background:#f5f5f5; color:#616161; border:1px solid #e0e0e0;',
					};
					?>
					<tr>
						<td><code>#<?php echo esc_html( (string) $camp['id'] ); ?></code></td>
						<td><strong><?php echo esc_html( $camp['name'] ); ?></strong></td>
						<td>
							<span style="display:inline-block; padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; text-transform:uppercase; <?php echo esc_attr( $badge_style ); ?>">
								<?php echo esc_html( $c_status ); ?>
							</span>
						</td>
						<td><?php echo esc_html( $camp['scheduled_at'] ? $camp['scheduled_at'] : 'Immediate' ); ?></td>
						<td><code>ID > <?php echo esc_html( (string) ( $camp['last_customer_id'] ?? 0 ) ); ?></code></td>
						<td style="text-align:right;">
							<?php if ( $has_pro ) : ?>
								<?php if ( in_array( $c_status, array( 'scheduled', 'processing' ), true ) ) : ?>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=revenuza_pause_campaign&campaign_id=' . $camp['id'] ), 'revenuza_pause_campaign', '_revenuza_campaign_nonce' ) ); ?>" class="button button-small"><?php esc_html_e( 'Pause', 'revenuza-revenue-automation' ); ?></a>
								<?php elseif ( 'paused' === $c_status ) : ?>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=revenuza_resume_campaign&campaign_id=' . $camp['id'] ), 'revenuza_resume_campaign', '_revenuza_campaign_nonce' ) ); ?>" class="button button-small button-primary"><?php esc_html_e( 'Resume', 'revenuza-revenue-automation' ); ?></a>
								<?php endif; ?>

								<?php if ( ! in_array( $c_status, array( 'completed', 'cancelled', 'archived' ), true ) ) : ?>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=revenuza_cancel_campaign&campaign_id=' . $camp['id'] ), 'revenuza_cancel_campaign', '_revenuza_campaign_nonce' ) ); ?>" class="button button-small button-link-delete" onclick="return confirm('<?php esc_attr_e( 'Cancel this campaign broadcast?', 'revenuza-revenue-automation' ); ?>');"><?php esc_html_e( 'Cancel', 'revenuza-revenue-automation' ); ?></a>
								<?php endif; ?>
							<?php else : ?>
								<span style="color:#999; font-size:12px;"><?php esc_html_e( 'Pro Required', 'revenuza-revenue-automation' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>
</div>

<!-- Campaign Builder Form -->
<div class="revenuza-card">
	<h2><?php esc_html_e( 'Create Broadcast Campaign', 'revenuza-revenue-automation' ); ?></h2>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 15px;">
		<?php wp_nonce_field( 'revenuza_save_campaign', '_revenuza_campaign_nonce' ); ?>
		<input type="hidden" name="action" value="revenuza_save_campaign" />
		<input type="hidden" name="campaign_id" value="0" />

		<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
			<div>
				<label for="revenuza_camp_name" style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e( 'Campaign Name', 'revenuza-revenue-automation' ); ?></label>
				<input type="text" id="revenuza_camp_name" name="name" required style="width:100%;" placeholder="<?php esc_attr_e( 'e.g., Summer Flash Sale 20% Off', 'revenuza-revenue-automation' ); ?>" />
			</div>

			<div>
				<label for="revenuza_camp_template" style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e( 'WhatsApp Template', 'revenuza-revenue-automation' ); ?></label>
				<select id="revenuza_camp_template" name="template_id" required style="width:100%;">
					<option value=""><?php esc_html_e( '-- Select Template --', 'revenuza-revenue-automation' ); ?></option>
					<?php foreach ( $templates as $t ) : ?>
						<option value="<?php echo esc_attr( (string) $t['id'] ); ?>">
							<?php echo esc_html( $t['template_name'] . ' (' . $t['language'] . ')' ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>

		<!-- Target Audience Segmentation -->
		<div style="margin-bottom: 20px; background: #f9f9f9; padding: 15px; border: 1px solid #e5e5e5; border-radius: 4px;">
			<h3 style="margin-top:0; font-size:1.1em;"><?php esc_html_e( 'Target Audience Segment & Opt-in Policy', 'revenuza-revenue-automation' ); ?></h3>
			<p class="description" style="margin-bottom:10px;">
				<?php esc_html_e( 'Only customers with explicit WhatsApp marketing consent (_revenuza_whatsapp_consent = yes) will receive promotional messages.', 'revenuza-revenue-automation' ); ?>
			</p>

			<div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px;">
				<div>
					<label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e( 'Minimum Total Spend ($)', 'revenuza-revenue-automation' ); ?></label>
					<input type="number" step="0.01" name="segment_filters[min_spend]" placeholder="0.00" style="width:100%;" />
				</div>
				<div>
					<label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e( 'Minimum Order Count', 'revenuza-revenue-automation' ); ?></label>
					<input type="number" name="segment_filters[min_orders]" placeholder="0" style="width:100%;" />
				</div>
				<div>
					<label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e( 'Days Inactive (Win-back)', 'revenuza-revenue-automation' ); ?></label>
					<input type="number" name="segment_filters[days_inactive]" placeholder="0" style="width:100%;" />
				</div>
			</div>
		</div>

		<!-- Dynamic Coupon Configuration -->
		<div style="margin-bottom: 20px; background: #f9f9f9; padding: 15px; border: 1px solid #e5e5e5; border-radius: 4px;">
			<h3 style="margin-top:0; font-size:1.1em;"><?php esc_html_e( 'Dynamic Campaign Incentive Coupon (Feature #4)', 'revenuza-revenue-automation' ); ?></h3>
			<div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px;">
				<div>
					<label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e( 'Discount Type', 'revenuza-revenue-automation' ); ?></label>
					<select name="coupon_config[discount_type]" style="width:100%;">
						<option value="none"><?php esc_html_e( 'No Coupon', 'revenuza-revenue-automation' ); ?></option>
						<option value="percent"><?php esc_html_e( 'Percentage Discount (%)', 'revenuza-revenue-automation' ); ?></option>
						<option value="fixed_cart"><?php esc_html_e( 'Fixed Cart Discount ($)', 'revenuza-revenue-automation' ); ?></option>
					</select>
				</div>
				<div>
					<label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e( 'Coupon Amount', 'revenuza-revenue-automation' ); ?></label>
					<input type="number" step="0.01" name="coupon_config[amount]" placeholder="15.00" style="width:100%;" />
				</div>
				<div>
					<label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e( 'Expiry Hours', 'revenuza-revenue-automation' ); ?></label>
					<input type="number" name="coupon_config[expiry_hours]" placeholder="48" style="width:100%;" />
				</div>
			</div>
		</div>

		<!-- Schedule Picker -->
		<div style="margin-bottom: 20px;">
			<label for="revenuza_camp_schedule" style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e( 'Schedule Dispatch (WordPress Timezone)', 'revenuza-revenue-automation' ); ?></label>
			<input type="datetime-local" id="revenuza_camp_schedule" name="scheduled_at" style="width: 300px;" />
			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: formatted current site time */
						__( 'Current site time: %s', 'revenuza-revenue-automation' ),
						wp_date( 'Y-m-d H:i:s' )
					)
				);
				?>
			</p>
		</div>

		<p class="submit">
			<?php submit_button( $has_pro ? __( 'Schedule & Launch Campaign', 'revenuza-revenue-automation' ) : __( 'Schedule Campaign (PRO Required)', 'revenuza-revenue-automation' ), 'primary', 'submit', false ); ?>
		</p>
	</form>
</div>
