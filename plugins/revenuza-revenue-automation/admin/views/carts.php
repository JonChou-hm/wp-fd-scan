<?php
/**
 * Abandoned Carts admin view.
 *
 * @package Revenuza\RevenueAutomation
 *
 * @var string $page_title
 * @var string $page_slug
 */

defined( 'ABSPATH' ) || exit;

use Revenuza\RevenueAutomation\API\WhatsAppAuth;
use Revenuza\RevenueAutomation\Admin\Settings;
use Revenuza\RevenueAutomation\Cart\CartRepository;
use Revenuza\RevenueAutomation\Cart\RecoveryEndpoint;
use Revenuza\RevenueAutomation\Templates\TemplateRepository;

$cart_repo     = new CartRepository();
$template_repo = new TemplateRepository();
$connection    = WhatsAppAuth::get_connection_status();
$is_test_mode  = ! empty( $connection['is_test_mode'] );

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$current_page = max( 1, absint( $_GET['paged'] ?? 1 ) );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$status_filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$search_query = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

$items_per_page = 20;
$query_args     = array(
	'page'     => $current_page,
	'per_page' => $items_per_page,
	'status'   => $status_filter,
	'search'   => $search_query,
);

$carts         = $cart_repo->query( $query_args );
$total_carts   = $cart_repo->count( $query_args );
$total_pages   = max( 1, (int) ceil( $total_carts / $items_per_page ) );
$all_templates = $template_repo->get_all_for_select();

$master_enabled   = Settings::is_enabled( 'revenuza_abandoned_cart_enabled' );
$timeout_minutes  = Settings::get( 'revenuza_abandonment_timeout', 30 );
$expiration_hours = Settings::get( 'revenuza_cart_expiration_hours', 72 );

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$notice_code = isset( $_GET['revenuza_notice'] ) ? sanitize_key( wp_unslash( $_GET['revenuza_notice'] ) ) : '';
?>

<?php if ( $is_test_mode ) : ?>
	<div class="notice notice-warning revenuza-test-mode-banner">
		<p>
			<strong><?php esc_html_e( 'Developer/Test Mode', 'revenuza-revenue-automation' ); ?></strong><br />
			<?php esc_html_e( 'Cart tracking, abandonment detection, and recovery links work locally. Simulated WhatsApp messages are not sent through Meta.', 'revenuza-revenue-automation' ); ?>
		</p>
	</div>
<?php endif; ?>

<?php if ( 'cart_settings_saved' === $notice_code ) : ?>
	<div class="notice notice-success is-dismissible">
		<p><?php esc_html_e( 'Abandoned cart recovery settings saved successfully.', 'revenuza-revenue-automation' ); ?></p>
	</div>
<?php endif; ?>

<div class="revenuza-card">
	<h2><?php esc_html_e( 'Abandoned Cart Recovery Settings', 'revenuza-revenue-automation' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Configure cart abandonment thresholds, recovery message sequences, and expiration times.', 'revenuza-revenue-automation' ); ?>
	</p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 15px;">
		<?php wp_nonce_field( 'revenuza_save_cart_settings', '_revenuza_cart_nonce' ); ?>
		<input type="hidden" name="action" value="revenuza_save_cart_settings" />

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Cart Recovery', 'revenuza-revenue-automation' ); ?></th>
				<td>
					<label for="revenuza_abandoned_cart_enabled" style="font-weight:600;">
						<input type="checkbox" id="revenuza_abandoned_cart_enabled" name="revenuza_abandoned_cart_enabled" value="yes" <?php checked( $master_enabled ); ?> />
						<?php esc_html_e( 'Enable Abandoned Cart Recovery Automation', 'revenuza-revenue-automation' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="revenuza_abandonment_timeout"><?php esc_html_e( 'Abandonment Delay', 'revenuza-revenue-automation' ); ?></label>
				</th>
				<td>
					<input type="number" id="revenuza_abandonment_timeout" name="revenuza_abandonment_timeout" value="<?php echo esc_attr( (string) $timeout_minutes ); ?>" class="small-text" min="5" step="1" />
					<?php esc_html_e( 'minutes', 'revenuza-revenue-automation' ); ?>
					<p class="description"><?php esc_html_e( 'Time after last cart activity before a cart is marked abandoned (default: 30 minutes).', 'revenuza-revenue-automation' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="revenuza_cart_expiration_hours"><?php esc_html_e( 'Cart Expiration', 'revenuza-revenue-automation' ); ?></label>
				</th>
				<td>
					<input type="number" id="revenuza_cart_expiration_hours" name="revenuza_cart_expiration_hours" value="<?php echo esc_attr( (string) $expiration_hours ); ?>" class="small-text" min="1" step="1" />
					<?php esc_html_e( 'hours', 'revenuza-revenue-automation' ); ?>
					<p class="description"><?php esc_html_e( 'Time after which recovery tokens expire and recovery attempts stop (default: 72 hours).', 'revenuza-revenue-automation' ); ?></p>
				</td>
			</tr>
		</table>

		<h3 style="margin-top: 20px;"><?php esc_html_e( 'Recovery Sequence', 'revenuza-revenue-automation' ); ?></h3>

		<?php
		$display_steps = 10;
		$can_coupon    = \Revenuza\RevenueAutomation\Core\EntitlementManager::can( 'coupon_recovery' );
		?>

		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th scope="col" style="width: 140px;"><?php esc_html_e( 'Step', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" style="width: 100px; text-align: center;"><?php esc_html_e( 'Enabled', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" style="width: 130px;"><?php esc_html_e( 'Delay (Minutes)', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Assigned WhatsApp Template', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" style="width: 250px;"><?php esc_html_e( 'Dynamic Coupon Incentive', 'revenuza-revenue-automation' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php for ( $step_index = 1; $step_index <= $display_steps; $step_index++ ) : ?>
					<?php
					$step_enabled  = Settings::is_enabled( 'revenuza_cart_recovery_step_' . $step_index . '_enabled' );
					$default_delay = ( $step_index - 1 ) * 1440 > 0 ? ( $step_index - 1 ) * 1440 : 30;
					$step_delay    = Settings::get( 'revenuza_cart_recovery_step_' . $step_index . '_delay', $default_delay );
					$selected_tmpl = absint( Settings::get( 'revenuza_cart_recovery_step_' . $step_index . '_template_id', 0 ) );

					$c_enabled   = Settings::is_enabled( 'revenuza_cart_recovery_step_' . $step_index . '_coupon_enabled' );
					$c_type      = (string) Settings::get( 'revenuza_cart_recovery_step_' . $step_index . '_coupon_type', 'percent' );
					$c_amount    = floatval( Settings::get( 'revenuza_cart_recovery_step_' . $step_index . '_coupon_amount', 10 ) );
					$c_expiry    = absint( Settings::get( 'revenuza_cart_recovery_step_' . $step_index . '_coupon_expiry_hours', 24 ) );
					$is_c_locked = ! $can_coupon;
					?>
					<tr>
						<td>
							<strong><?php printf( /* translators: %d: step number */ esc_html__( 'Recovery #%d', 'revenuza-revenue-automation' ), absint( $step_index ) ); ?></strong>
						</td>
						<td style="text-align: center; vertical-align: middle;">
							<input type="checkbox" name="revenuza_cart_recovery_step_<?php echo esc_attr( (string) $step_index ); ?>_enabled" value="yes" <?php checked( $step_enabled ); ?> />
						</td>
						<td>
							<input type="number" name="revenuza_cart_recovery_step_<?php echo esc_attr( (string) $step_index ); ?>_delay" value="<?php echo esc_attr( (string) $step_delay ); ?>" class="small-text" min="1" step="1" />
							<span class="description">(<?php echo esc_html( (string) round( $step_delay / 60, 1 ) ); ?> hrs)</span>
						</td>
						<td>
							<select name="revenuza_cart_recovery_step_<?php echo esc_attr( (string) $step_index ); ?>_template_id" style="max-width: 400px; width: 100%;">
								<option value="0"><?php esc_html_e( '-- Select Template --', 'revenuza-revenue-automation' ); ?></option>
								<?php foreach ( $all_templates as $tmpl ) : ?>
									<option value="<?php echo esc_attr( $tmpl['id'] ); ?>" <?php selected( $selected_tmpl, (int) $tmpl['id'] ); ?>>
										<?php
										printf(
											'%1$s (%2$s)',
											esc_html( $tmpl['template_name'] ),
											esc_html( $tmpl['language'] )
										);
										?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
						<td>
							<label style="display:inline-block; font-size:12px; font-weight:600;">
								<input type="checkbox" name="revenuza_cart_recovery_step_<?php echo esc_attr( (string) $step_index ); ?>_coupon_enabled" value="yes" <?php checked( $c_enabled ); ?> <?php disabled( $is_c_locked ); ?> />
								<?php esc_html_e( 'Auto Coupon', 'revenuza-revenue-automation' ); ?>
								<?php if ( ! $can_coupon ) : ?>
									<span class="revenuza-pro-badge" style="background:#2271b1; color:#fff; font-size:9px; padding:1px 4px; border-radius:3px;">PRO</span>
								<?php endif; ?>
							</label>
							<div style="margin-top:4px; font-size:11px;">
								<input type="number" name="revenuza_cart_recovery_step_<?php echo esc_attr( (string) $step_index ); ?>_coupon_amount" value="<?php echo esc_attr( (string) $c_amount ); ?>" class="small-text" min="0" step="0.5" style="width:55px;" <?php disabled( $is_c_locked ); ?> />
								<select name="revenuza_cart_recovery_step_<?php echo esc_attr( (string) $step_index ); ?>_coupon_type" style="font-size:11px; height:26px; padding:0 4px;" <?php disabled( $is_c_locked ); ?>>
									<option value="percent" <?php selected( $c_type, 'percent' ); ?>>%</option>
									<option value="fixed_cart" <?php selected( $c_type, 'fixed_cart' ); ?>><?php esc_html_e( 'Fixed', 'revenuza-revenue-automation' ); ?></option>
								</select>
								<span><?php esc_html_e( 'Exp:', 'revenuza-revenue-automation' ); ?></span>
								<input type="number" name="revenuza_cart_recovery_step_<?php echo esc_attr( (string) $step_index ); ?>_coupon_expiry_hours" value="<?php echo esc_attr( (string) $c_expiry ); ?>" class="small-text" min="1" step="1" style="width:45px;" <?php disabled( $is_c_locked ); ?> />
								<span>h</span>
							</div>
						</td>
					</tr>
				<?php endfor; ?>
			</tbody>
		</table>

		<p class="submit" style="margin-top: 15px;">
			<?php submit_button( __( 'Save Recovery Settings', 'revenuza-revenue-automation' ), 'primary', 'submit', false ); ?>
		</p>
	</form>

</div>

<div class="revenuza-card">
	<h2><?php esc_html_e( 'Tracked Abandoned Carts', 'revenuza-revenue-automation' ); ?></h2>

	<!-- Filter controls -->
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="margin-bottom: 15px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
		<input type="hidden" name="page" value="revenuza-carts" />

		<input type="search" name="s" value="<?php echo esc_attr( $search_query ); ?>" placeholder="<?php esc_attr_e( 'Search email, phone, or session...', 'revenuza-revenue-automation' ); ?>" style="min-width: 250px;" />

		<select name="status">
			<option value=""><?php esc_html_e( 'All Statuses', 'revenuza-revenue-automation' ); ?></option>
			<option value="active" <?php selected( 'active', $status_filter ); ?>><?php esc_html_e( 'Active', 'revenuza-revenue-automation' ); ?></option>
			<option value="abandoned" <?php selected( 'abandoned', $status_filter ); ?>><?php esc_html_e( 'Abandoned', 'revenuza-revenue-automation' ); ?></option>
			<option value="recovering" <?php selected( 'recovering', $status_filter ); ?>><?php esc_html_e( 'Recovering', 'revenuza-revenue-automation' ); ?></option>
			<option value="recovered" <?php selected( 'recovered', $status_filter ); ?>><?php esc_html_e( 'Recovered', 'revenuza-revenue-automation' ); ?></option>
			<option value="expired" <?php selected( 'expired', $status_filter ); ?>><?php esc_html_e( 'Expired', 'revenuza-revenue-automation' ); ?></option>
			<option value="cancelled" <?php selected( 'cancelled', $status_filter ); ?>><?php esc_html_e( 'Cancelled', 'revenuza-revenue-automation' ); ?></option>
		</select>

		<?php submit_button( __( 'Filter', 'revenuza-revenue-automation' ), 'secondary', 'filter', false ); ?>
		<?php if ( ! empty( $search_query ) || ! empty( $status_filter ) ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-carts' ) ); ?>" class="button button-link"><?php esc_html_e( 'Reset Filters', 'revenuza-revenue-automation' ); ?></a>
		<?php endif; ?>
	</form>

	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col" style="width: 60px;"><?php esc_html_e( 'ID', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Customer / Contact', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 130px;"><?php esc_html_e( 'Phone', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 100px;"><?php esc_html_e( 'Cart Total', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 100px;"><?php esc_html_e( 'Status', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 140px;"><?php esc_html_e( 'Abandoned Date', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Recovery Link', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 100px;"><?php esc_html_e( 'Order ID', 'revenuza-revenue-automation' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $carts ) ) : ?>
				<tr>
					<td colspan="8" style="text-align: center; color: #666; padding: 20px;">
						<?php esc_html_e( 'No cart records found.', 'revenuza-revenue-automation' ); ?>
					</td>
				</tr>
			<?php else : ?>
				<?php foreach ( $carts as $cart ) : ?>
					<?php
					$cart_status = (string) ( $cart['status'] ?? 'active' );
					$badge_style = match ( $cart_status ) {
						'recovered'  => 'background:#e8f5e9; color:#2e7d32; border:1px solid #a5d6a7;',
						'recovering' => 'background:#e3f2fd; color:#1565c0; border:1px solid #90caf9;',
						'abandoned'  => 'background:#fff8e1; color:#f57f17; border:1px solid #ffe082;',
						'expired'    => 'background:#ffebee; color:#c62828; border:1px solid #ef9a9a;',
						'cancelled'  => 'background:#f5f5f5; color:#616161; border:1px solid #e0e0e0;',
						default      => 'background:#f0f4c3; color:#827717; border:1px solid #dce775;',
					};
					$recovery_url = ! empty( $cart['recovery_token'] ) ? RecoveryEndpoint::get_recovery_url( (string) $cart['recovery_token'] ) : '';
	?>
					<tr>
						<td>#<?php echo esc_html( (string) $cart['id'] ); ?></td>
						<td>
							<?php if ( ! empty( $cart['email'] ) ) : ?>
								<strong><?php echo esc_html( $cart['email'] ); ?></strong>
							<?php elseif ( ! empty( $cart['customer_id'] ) ) : ?>
								<?php esc_html_e( 'Customer ID:', 'revenuza-revenue-automation' ); ?> <?php echo esc_html( (string) $cart['customer_id'] ); ?>
							<?php else : ?>
								<span style="color:#999; font-style:italic;"><?php esc_html_e( 'Guest Session', 'revenuza-revenue-automation' ); ?></span>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( ! empty( $cart['phone'] ) ) : ?>
								<code>+<?php echo esc_html( $cart['phone'] ); ?></code>
							<?php else : ?>
								<span style="color:#999;">—</span>
							<?php endif; ?>
						</td>
						<td>
							<?php echo esc_html( wp_strip_all_tags( wc_price( floatval( $cart['cart_total'] ?? 0 ), array( 'currency' => (string) ( $cart['currency'] ?? 'USD' ) ) ) ) ); ?>
						</td>
						<td>
							<span style="display:inline-block; padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; text-transform:uppercase; <?php echo esc_attr( $badge_style ); ?>">
								<?php echo esc_html( $cart_status ); ?>
							</span>
						</td>
						<td><?php echo esc_html( ! empty( $cart['abandoned_at'] ) ? (string) $cart['abandoned_at'] : '—' ); ?></td>
						<td>
							<?php if ( ! empty( $recovery_url ) ) : ?>
								<a href="<?php echo esc_url( $recovery_url ); ?>" target="_blank" style="font-size: 11px; word-break: break-all;">
									<?php echo esc_html( $recovery_url ); ?>
								</a>
							<?php else : ?>
								<span style="color:#999;">—</span>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( ! empty( $cart['recovered_order_id'] ) ) : ?>
								<a href="<?php echo esc_url( admin_url( 'post.php?post=' . absint( $cart['recovered_order_id'] ) . '&action=edit' ) ); ?>">
									#<?php echo esc_html( (string) $cart['recovered_order_id'] ); ?>
								</a>
							<?php else : ?>
								<span style="color:#999;">—</span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>

	<!-- Pagination -->
	<?php if ( $total_pages > 1 ) : ?>
		<div class="tablenav" style="margin-top: 15px;">
			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php
					printf(
						/* translators: %d: total carts */
						esc_html__( '%d items', 'revenuza-revenue-automation' ),
						absint( $total_carts )
					);
					?>
				</span>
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
