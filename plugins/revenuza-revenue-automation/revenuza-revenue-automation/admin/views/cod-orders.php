<?php
/**
 * COD Orders admin view.
 *
 * @package Revenuza\RevenueAutomation
 */

defined( 'ABSPATH' ) || exit;

use Revenuza\RevenueAutomation\API\WhatsAppAuth;
use Revenuza\RevenueAutomation\Admin\Settings;
use Revenuza\RevenueAutomation\COD\CODRepository;
use Revenuza\RevenueAutomation\COD\CODEndpoint;
use Revenuza\RevenueAutomation\Templates\TemplateRepository;

$connection   = WhatsAppAuth::get_connection_status();
$is_test_mode = ! empty( $connection['is_test_mode'] );

$master_enabled   = Settings::is_enabled( 'revenuza_cod_verification_enabled' );
$expiration_hours = Settings::get( 'revenuza_cod_expiration_hours', 24 );
$reminder_enabled = Settings::is_enabled( 'revenuza_cod_reminder_enabled' );
$reminder_delay   = Settings::get( 'revenuza_cod_reminder_delay', 12 );
$confirm_action   = Settings::get( 'revenuza_cod_on_confirm_action', 'no_change' );
$decline_action   = Settings::get( 'revenuza_cod_on_decline_action', 'no_change' );
$selected_tmpl    = absint( Settings::get( 'revenuza_cod_verification_template_id', 0 ) );

$template_repo = new TemplateRepository();
$all_templates = $template_repo->get_all_for_select();

$cod_repo = new CODRepository();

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

$cod_records = $cod_repo->query( $query_args );
$total_items = $cod_repo->count( $query_args );
$total_pages = max( 1, (int) ceil( $total_items / $items_per_page ) );

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$notice_code = isset( $_GET['revenuza_notice'] ) ? sanitize_key( wp_unslash( $_GET['revenuza_notice'] ) ) : '';
?>

<div class="wrap">
	<!-- <h1 class="wp-heading-inline"><?php esc_html_e( 'COD Order Verification', 'revenuza-revenue-automation' ); ?></h1>
	<hr class="wp-header-end" /> -->

	<?php if ( $is_test_mode ) : ?>
		<div class="notice notice-warning revenuza-test-mode-banner" style="margin-top: 15px;">
			<p>
				<strong><?php esc_html_e( 'Developer/Test Mode', 'revenuza-revenue-automation' ); ?></strong><br />
				<?php esc_html_e( 'COD verification events and customer response actions are simulated. WhatsApp messages are not sent through Meta.', 'revenuza-revenue-automation' ); ?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( 'cod_settings_saved' === $notice_code ) : ?>
		<div class="notice notice-success is-dismissible" style="margin-top: 15px;">
			<p><?php esc_html_e( 'COD verification settings saved successfully.', 'revenuza-revenue-automation' ); ?></p>
		</div>
	<?php endif; ?>

	<?php settings_errors( 'revenuza_messages' ); ?>

	<div class="revenuza-card" style="background: #fff; border: 1px solid #ccd0d4; padding: 20px; border-radius: 4px; margin-top: 20px;">
		<h2><?php esc_html_e( 'COD Verification Settings', 'revenuza-revenue-automation' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Configure automated Cash on Delivery (COD) order confirmation requests via WhatsApp.', 'revenuza-revenue-automation' ); ?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 15px;">
			<?php wp_nonce_field( 'revenuza_save_cod_settings', '_revenuza_cod_nonce' ); ?>
			<input type="hidden" name="action" value="revenuza_save_cod_settings" />

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'COD Verification', 'revenuza-revenue-automation' ); ?></th>
					<td>
						<label for="revenuza_cod_verification_enabled" style="font-weight:600;">
							<input type="checkbox" id="revenuza_cod_verification_enabled" name="revenuza_cod_verification_enabled" value="yes" <?php checked( $master_enabled ); ?> />
							<?php esc_html_e( 'Enable Automated COD Order Verification', 'revenuza-revenue-automation' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="revenuza_cod_verification_template_id"><?php esc_html_e( 'Assigned WhatsApp Template', 'revenuza-revenue-automation' ); ?></label>
					</th>
					<td>
						<select id="revenuza_cod_verification_template_id" name="revenuza_cod_verification_template_id" style="max-width: 400px; width: 100%;">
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
				</tr>
				<tr>
					<th scope="row">
						<label for="revenuza_cod_expiration_hours"><?php esc_html_e( 'Verification Expiration', 'revenuza-revenue-automation' ); ?></label>
					</th>
					<td>
						<input type="number" id="revenuza_cod_expiration_hours" name="revenuza_cod_expiration_hours" value="<?php echo esc_attr( (string) $expiration_hours ); ?>" class="small-text" min="1" step="1" />
						<?php esc_html_e( 'hours', 'revenuza-revenue-automation' ); ?>
						<p class="description"><?php esc_html_e( 'Hours before unconfirmed COD verification requests expire (default: 24 hours).', 'revenuza-revenue-automation' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'COD Verification Reminder', 'revenuza-revenue-automation' ); ?></th>
					<td>
						<label for="revenuza_cod_reminder_enabled">
							<input type="checkbox" id="revenuza_cod_reminder_enabled" name="revenuza_cod_reminder_enabled" value="yes" <?php checked( $reminder_enabled ); ?> />
							<?php esc_html_e( 'Send Reminder Message If Unconfirmed', 'revenuza-revenue-automation' ); ?>
						</label>
						<br /><br />
						<input type="number" name="revenuza_cod_reminder_delay" value="<?php echo esc_attr( (string) $reminder_delay ); ?>" class="small-text" min="1" step="1" />
						<?php esc_html_e( 'hours delay after initial request', 'revenuza-revenue-automation' ); ?>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="revenuza_cod_on_confirm_action"><?php esc_html_e( 'On Customer Confirmation', 'revenuza-revenue-automation' ); ?></label>
					</th>
					<td>
						<select id="revenuza_cod_on_confirm_action" name="revenuza_cod_on_confirm_action">
							<option value="no_change" <?php selected( 'no_change', $confirm_action ); ?>><?php esc_html_e( 'No automatic WC order status change (Default)', 'revenuza-revenue-automation' ); ?></option>
							<option value="processing" <?php selected( 'processing', $confirm_action ); ?>><?php esc_html_e( 'Update WC order status to Processing', 'revenuza-revenue-automation' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="revenuza_cod_on_decline_action"><?php esc_html_e( 'On Customer Decline', 'revenuza-revenue-automation' ); ?></label>
					</th>
					<td>
						<select id="revenuza_cod_on_decline_action" name="revenuza_cod_on_decline_action">
							<option value="no_change" <?php selected( 'no_change', $decline_action ); ?>><?php esc_html_e( 'No automatic WC order status change (Default)', 'revenuza-revenue-automation' ); ?></option>
							<option value="cancelled" <?php selected( 'cancelled', $decline_action ); ?>><?php esc_html_e( 'Update WC order status to Cancelled', 'revenuza-revenue-automation' ); ?></option>
						</select>
					</td>
				</tr>
			</table>

			<p class="submit" style="margin-top: 15px;">
				<?php submit_button( __( 'Save COD Settings', 'revenuza-revenue-automation' ), 'primary', 'submit', false ); ?>
			</p>
		</form>
	</div>

	<div class="revenuza-card" style="background: #fff; border: 1px solid #ccd0d4; padding: 20px; border-radius: 4px; margin-top: 20px;">
		<h2><?php esc_html_e( 'COD Orders Lifecycle Log', 'revenuza-revenue-automation' ); ?></h2>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="margin-bottom: 15px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
			<input type="hidden" name="page" value="revenuza-cod-orders" />

			<input type="search" name="s" value="<?php echo esc_attr( $search_query ); ?>" placeholder="<?php esc_attr_e( 'Search order or phone...', 'revenuza-revenue-automation' ); ?>" style="min-width: 250px;" />

			<select name="status">
				<option value=""><?php esc_html_e( 'All Statuses', 'revenuza-revenue-automation' ); ?></option>
				<option value="pending" <?php selected( 'pending', $status_filter ); ?>><?php esc_html_e( 'Pending', 'revenuza-revenue-automation' ); ?></option>
				<option value="verification_sent" <?php selected( 'verification_sent', $status_filter ); ?>><?php esc_html_e( 'Verification Sent', 'revenuza-revenue-automation' ); ?></option>
				<option value="confirmed" <?php selected( 'confirmed', $status_filter ); ?>><?php esc_html_e( 'Confirmed', 'revenuza-revenue-automation' ); ?></option>
				<option value="declined" <?php selected( 'declined', $status_filter ); ?>><?php esc_html_e( 'Declined', 'revenuza-revenue-automation' ); ?></option>
				<option value="expired" <?php selected( 'expired', $status_filter ); ?>><?php esc_html_e( 'Expired', 'revenuza-revenue-automation' ); ?></option>
				<option value="cancelled" <?php selected( 'cancelled', $status_filter ); ?>><?php esc_html_e( 'Cancelled', 'revenuza-revenue-automation' ); ?></option>
			</select>

			<?php submit_button( __( 'Filter', 'revenuza-revenue-automation' ), 'secondary', 'filter', false ); ?>
			<?php if ( ! empty( $search_query ) || ! empty( $status_filter ) ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-cod-orders' ) ); ?>" class="button button-link"><?php esc_html_e( 'Reset Filters', 'revenuza-revenue-automation' ); ?></a>
			<?php endif; ?>
		</form>

		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th scope="col" style="width: 80px;"><?php esc_html_e( 'Order', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" style="width: 140px;"><?php esc_html_e( 'Phone', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" style="width: 130px;"><?php esc_html_e( 'Status', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" style="width: 140px;"><?php esc_html_e( 'Sent Date', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" style="width: 140px;"><?php esc_html_e( 'Responded Date', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Test Actions / Links', 'revenuza-revenue-automation' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $cod_records ) ) : ?>
					<tr>
						<td colspan="6" style="text-align: center; color: #666; padding: 20px;">
							<?php esc_html_e( 'No COD verification records found.', 'revenuza-revenue-automation' ); ?>
						</td>
					</tr>
				<?php else : ?>
					<?php foreach ( $cod_records as $rec ) : ?>
						<?php
						$status_val  = (string) ( $rec['status'] ?? 'pending' );
						$badge_style = match ( $status_val ) {
							'confirmed'         => 'background:#e8f5e9; color:#2e7d32; border:1px solid #a5d6a7;',
							'declined'          => 'background:#ffebee; color:#c62828; border:1px solid #ef9a9a;',
							'verification_sent' => 'background:#e3f2fd; color:#1565c0; border:1px solid #90caf9;',
							'expired'           => 'background:#fff3e0; color:#e65100; border:1px solid #ffcc80;',
							'cancelled'         => 'background:#f5f5f5; color:#616161; border:1px solid #e0e0e0;',
							default             => 'background:#fff8e1; color:#f57f17; border:1px solid #ffe082;',
						};
						$confirm_url = ! empty( $rec['token'] ) ? CODEndpoint::get_verification_url( (string) $rec['token'], 'confirm' ) : '';
						$decline_url = ! empty( $rec['token'] ) ? CODEndpoint::get_verification_url( (string) $rec['token'], 'decline' ) : '';
	?>
						<tr>
							<td>
								<a href="<?php echo esc_url( admin_url( 'post.php?post=' . absint( $rec['order_id'] ) . '&action=edit' ) ); ?>">
									#<?php echo esc_html( (string) $rec['order_id'] ); ?>
								</a>
							</td>
							<td><code>+<?php echo esc_html( (string) $rec['phone'] ); ?></code></td>
							<td>
								<span style="display:inline-block; padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; text-transform:uppercase; <?php echo esc_attr( $badge_style ); ?>">
									<?php echo esc_html( $status_val ); ?>
								</span>
							</td>
							<td><?php echo esc_html( ! empty( $rec['sent_at'] ) ? (string) $rec['sent_at'] : '—' ); ?></td>
							<td><?php echo esc_html( ! empty( $rec['responded_at'] ) ? (string) $rec['responded_at'] : '—' ); ?></td>
							<td>
								<?php if ( ! empty( $confirm_url ) ) : ?>
									<a href="<?php echo esc_url( $confirm_url ); ?>" target="_blank" class="button button-small" style="color:#2e7d32;">
										<?php esc_html_e( 'Confirm Link', 'revenuza-revenue-automation' ); ?>
									</a>
									<a href="<?php echo esc_url( $decline_url ); ?>" target="_blank" class="button button-small" style="color:#c62828;">
										<?php esc_html_e( 'Decline Link', 'revenuza-revenue-automation' ); ?>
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

		<?php if ( $total_pages > 1 ) : ?>
			<div class="tablenav" style="margin-top: 15px;">
				<div class="tablenav-pages">
					<span class="displaying-num">
						<?php
						printf(
							/* translators: %d: total items */
							esc_html__( '%d items', 'revenuza-revenue-automation' ),
							absint( $total_items )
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
</div>
