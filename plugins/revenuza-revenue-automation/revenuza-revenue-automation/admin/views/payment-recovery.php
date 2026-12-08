<?php
/**
 * Payment Recovery admin view.
 *
 * @package Revenuza\RevenueAutomation
 */

defined( 'ABSPATH' ) || exit;

use Revenuza\RevenueAutomation\API\WhatsAppAuth;
use Revenuza\RevenueAutomation\Admin\Settings;
use Revenuza\RevenueAutomation\Messages\MessageRepository;
use Revenuza\RevenueAutomation\Templates\TemplateRepository;

$connection   = WhatsAppAuth::get_connection_status();
$is_test_mode = ! empty( $connection['is_test_mode'] );

$master_enabled = Settings::is_enabled( 'revenuza_payment_recovery_enabled' );
$max_attempts   = Settings::get( 'revenuza_payment_recovery_max_attempts', 3 );

$template_repo = new TemplateRepository();
$all_templates = $template_repo->get_all_for_select();

$message_repo = new MessageRepository();

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$current_page = max( 1, absint( $_GET['paged'] ?? 1 ) );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$status_filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$search_query = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

$items_per_page = 20;
$query_args     = array(
	'page'     => $current_page,
	'per_page' => 100,
	'search'   => $search_query,
);

if ( ! empty( $status_filter ) ) {
	$query_args['status'] = $status_filter;
}

$raw_messages = $message_repo->query( $query_args );
$payment_msgs = array_values(
	array_filter(
		$raw_messages,
		static function ( $msg ) {
			return str_starts_with( (string) ( $msg['message_type'] ?? '' ), 'payment_recovery' );
		}
	)
);

$total_items = count( $payment_msgs );
$total_pages = max( 1, (int) ceil( $total_items / $items_per_page ) );
$offset      = ( $current_page - 1 ) * $items_per_page;
$paged_msgs  = array_slice( $payment_msgs, $offset, $items_per_page );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$notice_code = isset( $_GET['revenuza_notice'] ) ? sanitize_key( wp_unslash( $_GET['revenuza_notice'] ) ) : '';
?>

<div class="wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Payment Recovery', 'revenuza-revenue-automation' ); ?></h1>
	<hr class="wp-header-end" />

	<?php if ( $is_test_mode ) : ?>
		<div class="notice notice-warning revenuza-test-mode-banner" style="margin-top: 15px;">
			<p>
				<strong><?php esc_html_e( 'Developer/Test Mode', 'revenuza-revenue-automation' ); ?></strong><br />
				<?php esc_html_e( 'Payment recovery events and message dispatches are simulated. Messages are not sent through Meta.', 'revenuza-revenue-automation' ); ?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( 'payment_recovery_settings_saved' === $notice_code ) : ?>
		<div class="notice notice-success is-dismissible" style="margin-top: 15px;">
			<p><?php esc_html_e( 'Payment recovery settings saved successfully.', 'revenuza-revenue-automation' ); ?></p>
		</div>
	<?php endif; ?>

	<?php settings_errors( 'revenuza_messages' ); ?>

	<div class="revenuza-card" style="background: #fff; border: 1px solid #ccd0d4; padding: 20px; border-radius: 4px; margin-top: 20px;">
		<h2><?php esc_html_e( 'Payment Recovery Settings', 'revenuza-revenue-automation' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Automate WhatsApp recovery messages for orders with pending or failed payments.', 'revenuza-revenue-automation' ); ?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 15px;">
			<?php wp_nonce_field( 'revenuza_save_payment_recovery_settings', '_revenuza_payment_recovery_nonce' ); ?>
			<input type="hidden" name="action" value="revenuza_save_payment_recovery_settings" />

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Payment Recovery', 'revenuza-revenue-automation' ); ?></th>
					<td>
						<label for="revenuza_payment_recovery_enabled" style="font-weight:600;">
							<input type="checkbox" id="revenuza_payment_recovery_enabled" name="revenuza_payment_recovery_enabled" value="yes" <?php checked( $master_enabled ); ?> />
							<?php esc_html_e( 'Enable Automated Payment Recovery', 'revenuza-revenue-automation' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="revenuza_payment_recovery_max_attempts"><?php esc_html_e( 'Max Attempts', 'revenuza-revenue-automation' ); ?></label>
					</th>
					<td>
						<input type="number" id="revenuza_payment_recovery_max_attempts" name="revenuza_payment_recovery_max_attempts" value="<?php echo esc_attr( (string) $max_attempts ); ?>" class="small-text" min="1" max="3" step="1" />
						<p class="description"><?php esc_html_e( 'Maximum recovery message attempts allowed per order (1 - 3).', 'revenuza-revenue-automation' ); ?></p>
					</td>
				</tr>
			</table>

			<h3 style="margin-top: 20px;"><?php esc_html_e( 'Recovery Sequence Steps', 'revenuza-revenue-automation' ); ?></h3>

			<?php
			$display_payment_steps = 10;
			?>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th scope="col" style="width: 140px;"><?php esc_html_e( 'Step', 'revenuza-revenue-automation' ); ?></th>
						<th scope="col" style="width: 100px; text-align: center;"><?php esc_html_e( 'Enabled', 'revenuza-revenue-automation' ); ?></th>
						<th scope="col" style="width: 150px;"><?php esc_html_e( 'Delay (Minutes)', 'revenuza-revenue-automation' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Assigned WhatsApp Template', 'revenuza-revenue-automation' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php for ( $step_index = 1; $step_index <= $display_payment_steps; $step_index++ ) : ?>
						<?php
						$step_enabled  = Settings::is_enabled( 'revenuza_payment_recovery_step_' . $step_index . '_enabled' );
						$default_delay = ( $step_index - 1 ) * 1440 > 0 ? ( $step_index - 1 ) * 1440 : 30;
						$step_delay    = Settings::get( 'revenuza_payment_recovery_step_' . $step_index . '_delay', $default_delay );
						$selected_tmpl = absint( Settings::get( 'revenuza_payment_recovery_step_' . $step_index . '_template_id', 0 ) );
						?>
						<tr>
							<td>
								<strong><?php printf( /* translators: %d: step number */ esc_html__( 'Recovery #%d', 'revenuza-revenue-automation' ), absint( $step_index ) ); ?></strong>
							</td>
							<td style="text-align: center; vertical-align: middle;">
								<input type="checkbox" name="revenuza_payment_recovery_step_<?php echo esc_attr( (string) $step_index ); ?>_enabled" value="yes" <?php checked( $step_enabled ); ?> />
							</td>
							<td>
								<input type="number" name="revenuza_payment_recovery_step_<?php echo esc_attr( (string) $step_index ); ?>_delay" value="<?php echo esc_attr( (string) $step_delay ); ?>" class="small-text" min="5" step="1" />
								<span class="description">(<?php echo esc_html( (string) round( $step_delay / 60, 1 ) ); ?> hrs)</span>
							</td>
							<td>
								<select name="revenuza_payment_recovery_step_<?php echo esc_attr( (string) $step_index ); ?>_template_id" style="max-width: 400px; width: 100%;">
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
					<?php endfor; ?>
				</tbody>
			</table>

			<p class="submit" style="margin-top: 15px;">
				<?php submit_button( __( 'Save Recovery Settings', 'revenuza-revenue-automation' ), 'primary', 'submit', false ); ?>
			</p>
		</form>
	</div>

	<div class="revenuza-card" style="background: #fff; border: 1px solid #ccd0d4; padding: 20px; border-radius: 4px; margin-top: 20px;">
		<h2><?php esc_html_e( 'Payment Recovery Log', 'revenuza-revenue-automation' ); ?></h2>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="margin-bottom: 15px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
			<input type="hidden" name="page" value="revenuza-payment-recovery" />

			<input type="search" name="s" value="<?php echo esc_attr( $search_query ); ?>" placeholder="<?php esc_attr_e( 'Search order, phone, or template...', 'revenuza-revenue-automation' ); ?>" style="min-width: 250px;" />

			<select name="status">
				<option value=""><?php esc_html_e( 'All Statuses', 'revenuza-revenue-automation' ); ?></option>
				<option value="queued" <?php selected( 'queued', $status_filter ); ?>><?php esc_html_e( 'Queued', 'revenuza-revenue-automation' ); ?></option>
				<option value="sent" <?php selected( 'sent', $status_filter ); ?>><?php esc_html_e( 'Sent', 'revenuza-revenue-automation' ); ?></option>
				<option value="delivered" <?php selected( 'delivered', $status_filter ); ?>><?php esc_html_e( 'Delivered', 'revenuza-revenue-automation' ); ?></option>
				<option value="read" <?php selected( 'read', $status_filter ); ?>><?php esc_html_e( 'Read', 'revenuza-revenue-automation' ); ?></option>
				<option value="failed" <?php selected( 'failed', $status_filter ); ?>><?php esc_html_e( 'Failed', 'revenuza-revenue-automation' ); ?></option>
			</select>

			<?php submit_button( __( 'Filter', 'revenuza-revenue-automation' ), 'secondary', 'filter', false ); ?>
			<?php if ( ! empty( $search_query ) || ! empty( $status_filter ) ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-payment-recovery' ) ); ?>" class="button button-link"><?php esc_html_e( 'Reset Filters', 'revenuza-revenue-automation' ); ?></a>
			<?php endif; ?>
		</form>

		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th scope="col" style="width: 80px;"><?php esc_html_e( 'Order', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" style="width: 140px;"><?php esc_html_e( 'Phone', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" style="width: 140px;"><?php esc_html_e( 'Step', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Template', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" style="width: 100px;"><?php esc_html_e( 'Status', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" style="width: 150px;"><?php esc_html_e( 'Sent Date', 'revenuza-revenue-automation' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $paged_msgs ) ) : ?>
					<tr>
						<td colspan="6" style="text-align: center; color: #666; padding: 20px;">
							<?php esc_html_e( 'No payment recovery messages recorded.', 'revenuza-revenue-automation' ); ?>
						</td>
					</tr>
				<?php else : ?>
					<?php foreach ( $paged_msgs as $msg ) : ?>
						<?php
						$msg_status  = (string) ( $msg['status'] ?? 'queued' );
						$badge_style = match ( $msg_status ) {
							'read'      => 'background:#e8f5e9; color:#2e7d32; border:1px solid #a5d6a7;',
							'delivered' => 'background:#e3f2fd; color:#1565c0; border:1px solid #90caf9;',
							'sent'      => 'background:#fff8e1; color:#f57f17; border:1px solid #ffe082;',
							'failed'    => 'background:#ffebee; color:#c62828; border:1px solid #ef9a9a;',
							default     => 'background:#f5f5f5; color:#616161; border:1px solid #e0e0e0;',
						};
	?>
						<tr>
							<td>
								<?php if ( ! empty( $msg['order_id'] ) ) : ?>
									<a href="<?php echo esc_url( admin_url( 'post.php?post=' . absint( $msg['order_id'] ) . '&action=edit' ) ); ?>">
										#<?php echo esc_html( (string) $msg['order_id'] ); ?>
									</a>
								<?php else : ?>
									<span style="color:#999;">—</span>
								<?php endif; ?>
							</td>
							<td><code>+<?php echo esc_html( (string) $msg['phone'] ); ?></code></td>
							<td><?php echo esc_html( (string) $msg['message_type'] ); ?></td>
							<td><?php echo esc_html( (string) $msg['template_name'] ); ?></td>
							<td>
								<span style="display:inline-block; padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; text-transform:uppercase; <?php echo esc_attr( $badge_style ); ?>">
									<?php echo esc_html( $msg_status ); ?>
								</span>
							</td>
							<td><?php echo esc_html( ! empty( $msg['created_at'] ) ? (string) $msg['created_at'] : '—' ); ?></td>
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
							/* translators: %d: total messages */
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
