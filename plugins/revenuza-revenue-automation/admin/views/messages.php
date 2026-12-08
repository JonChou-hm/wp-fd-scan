<?php
/**
 * WhatsApp Message Logs admin view.
 *
 * @package Revenuza\RevenueAutomation
 *
 * @var string $page_title
 * @var string $page_slug
 */

defined( 'ABSPATH' ) || exit;

use Revenuza\RevenueAutomation\API\WhatsAppAuth;
use Revenuza\RevenueAutomation\Messages\MessageRepository;
use Revenuza\RevenueAutomation\Orders\OrderEventRegistry;

$repository   = new MessageRepository();
$connection   = WhatsAppAuth::get_connection_status();
$is_test_mode = ! empty( $connection['is_test_mode'] );

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$current_page = max( 1, absint( $_GET['paged'] ?? 1 ) );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$status_filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$msg_type_filter = isset( $_GET['message_type'] ) ? sanitize_key( wp_unslash( $_GET['message_type'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$order_filter = ! empty( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$date_from = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$date_to = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '';

$items_per_page = 20;
$query_args     = array(
	'page'         => $current_page,
	'per_page'     => $items_per_page,
	'status'       => $status_filter,
	'message_type' => $msg_type_filter,
	'order_id'     => $order_filter,
	'date_from'    => $date_from,
	'date_to'      => $date_to,
);

$messages       = $repository->query( $query_args );
$total_messages = $repository->count( $query_args );
$total_pages    = max( 1, (int) ceil( $total_messages / $items_per_page ) );
$events         = OrderEventRegistry::get_events();
?>

<?php if ( $is_test_mode ) : ?>
	<div class="notice notice-warning revenuza-test-mode-banner">
		<p>
			<strong><?php esc_html_e( 'Developer/Test Mode', 'revenuza-revenue-automation' ); ?></strong><br />
			<?php esc_html_e( 'Messages shown here are simulated and were not sent through WhatsApp.', 'revenuza-revenue-automation' ); ?>
		</p>
	</div>
<?php endif; ?>

<div class="revenuza-card">
	<h2><?php esc_html_e( 'Message Logs', 'revenuza-revenue-automation' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'View real-time status and delivery logs for all automated WhatsApp messages.', 'revenuza-revenue-automation' ); ?>
	</p>

	<!-- Filter Controls -->
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="margin-top: 15px; margin-bottom: 20px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
		<input type="hidden" name="page" value="revenuza-messages" />

		<select name="status">
			<option value=""><?php esc_html_e( 'All Statuses', 'revenuza-revenue-automation' ); ?></option>
			<option value="queued" <?php selected( 'queued', $status_filter ); ?>><?php esc_html_e( 'Queued', 'revenuza-revenue-automation' ); ?></option>
			<option value="sending" <?php selected( 'sending', $status_filter ); ?>><?php esc_html_e( 'Sending', 'revenuza-revenue-automation' ); ?></option>
			<option value="sent" <?php selected( 'sent', $status_filter ); ?>><?php esc_html_e( 'Sent', 'revenuza-revenue-automation' ); ?></option>
			<option value="failed" <?php selected( 'failed', $status_filter ); ?>><?php esc_html_e( 'Failed', 'revenuza-revenue-automation' ); ?></option>
		</select>

		<select name="message_type">
			<option value=""><?php esc_html_e( 'All Message Types', 'revenuza-revenue-automation' ); ?></option>
			<?php foreach ( $events as $ev ) : ?>
				<option value="<?php echo esc_attr( $ev['message_type'] ); ?>" <?php selected( $ev['message_type'], $msg_type_filter ); ?>>
					<?php echo esc_html( $ev['label'] ); ?>
				</option>
			<?php endforeach; ?>
		</select>

		<input type="number" name="order_id" value="<?php echo $order_filter ? esc_attr( (string) $order_filter ) : ''; ?>" placeholder="<?php esc_attr_e( 'Order ID', 'revenuza-revenue-automation' ); ?>" style="width: 110px;" />

		<label style="font-size: 12px; color: #50575e;">
			<?php esc_html_e( 'From:', 'revenuza-revenue-automation' ); ?>
			<input type="date" name="date_from" value="<?php echo esc_attr( $date_from ); ?>" />
		</label>

		<label style="font-size: 12px; color: #50575e;">
			<?php esc_html_e( 'To:', 'revenuza-revenue-automation' ); ?>
			<input type="date" name="date_to" value="<?php echo esc_attr( $date_to ); ?>" />
		</label>

		<?php submit_button( __( 'Filter', 'revenuza-revenue-automation' ), 'secondary', 'filter', false ); ?>
		<?php if ( ! empty( $status_filter ) || ! empty( $msg_type_filter ) || ! empty( $order_filter ) || ! empty( $date_from ) || ! empty( $date_to ) ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-messages' ) ); ?>" class="button button-link"><?php esc_html_e( 'Reset', 'revenuza-revenue-automation' ); ?></a>
		<?php endif; ?>
	</form>

	<div class="table-responsive">
		<table class="wp-list-table widefat striped revenuza-messages-table">
			<thead>
				<tr>
					<th scope="col" class="col-date"><?php esc_html_e( 'Date', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" class="col-order"><?php esc_html_e( 'Order', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" class="col-phone"><?php esc_html_e( 'Phone', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" class="col-event"><?php esc_html_e( 'Event / Type', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" class="col-template"><?php esc_html_e( 'Template', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" class="col-status"><?php esc_html_e( 'Status', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" class="col-meta-id"><?php esc_html_e( 'Meta Message ID', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" class="col-error"><?php esc_html_e( 'Error Details', 'revenuza-revenue-automation' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $messages ) ) : ?>
					<tr>
						<td colspan="8" style="text-align: center; color: #666; padding: 20px;">
							<?php esc_html_e( 'No message logs found.', 'revenuza-revenue-automation' ); ?>
						</td>
					</tr>
				<?php else : ?>
					<?php foreach ( $messages as $msg ) : ?>
						<?php
						$msg_status  = (string) ( $msg['status'] ?? 'queued' );
						$badge_style = match ( $msg_status ) {
							'sent'    => 'background:#e8f5e9; color:#2e7d32; border:1px solid #a5d6a7;',
							'sending' => 'background:#e3f2fd; color:#1565c0; border:1px solid #90caf9;',
							'queued'  => 'background:#fff8e1; color:#f57f17; border:1px solid #ffe082;',
							'failed'  => 'background:#ffebee; color:#c62828; border:1px solid #ef9a9a;',
							default   => 'background:#f5f5f5; color:#616161; border:1px solid #e0e0e0;',
						};

						$event_key   = OrderEventRegistry::get_event_key_by_message_type( (string) ( $msg['message_type'] ?? '' ) );
						$event_def   = $event_key ? OrderEventRegistry::get_event( $event_key ) : null;
						$event_label = $event_def['label'] ?? ( $msg['message_type'] ?? 'N/A' );
	?>
						<tr>
							<td class="col-date"><?php echo esc_html( $msg['created_at'] ?? '' ); ?></td>
							<td class="col-order">
								<?php if ( ! empty( $msg['order_id'] ) ) : ?>
									<?php
									$target_order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $msg['order_id'] ) : false;
									$order_url    = $target_order
										? $target_order->get_edit_order_url()
										: admin_url( 'post.php?post=' . absint( $msg['order_id'] ) . '&action=edit' );
									?>
									<a href="<?php echo esc_url( $order_url ); ?>">
										#<?php echo esc_html( (string) $msg['order_id'] ); ?>
									</a>
								<?php else : ?>
									<span style="color:#999;">—</span>
								<?php endif; ?>
							</td>
							<td class="col-phone"><code>+<?php echo esc_html( (string) ( $msg['phone'] ?? '' ) ); ?></code></td>
							<td class="col-event"><strong><?php echo esc_html( $event_label ); ?></strong></td>
							<td class="col-template">
								<?php echo esc_html( (string) ( $msg['template_name'] ?? '' ) ); ?>
								<?php if ( ! empty( $msg['template_language'] ) ) : ?>
									<br /><code style="font-size: 11px;">(<?php echo esc_html( (string) $msg['template_language'] ); ?>)</code>
								<?php endif; ?>
							</td>
							<td class="col-status">
								<span style="display:inline-block; padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; text-transform:uppercase; <?php echo esc_attr( $badge_style ); ?>">
									<?php echo esc_html( $msg_status ); ?>
								</span>
							</td>
							<td class="col-meta-id">
								<?php if ( ! empty( $msg['meta_message_id'] ) ) : ?>
									<code style="font-size: 11px; word-break: break-all;"><?php echo esc_html( (string) $msg['meta_message_id'] ); ?></code>
								<?php else : ?>
									<span style="color:#999;">—</span>
								<?php endif; ?>
							</td>
							<td class="col-error">
								<?php if ( 'failed' === $msg_status && ( ! empty( $msg['error_message'] ) || ! empty( $msg['error_code'] ) ) ) : ?>
									<span style="color:#c62828; font-size:12px; display:block; word-break:break-word; white-space:normal;">
										<?php if ( ! empty( $msg['error_code'] ) ) : ?>
											<strong>[<?php echo esc_html( (string) $msg['error_code'] ); ?>]</strong>
										<?php endif; ?>
										<?php echo esc_html( (string) ( $msg['error_message'] ?? '' ) ); ?>
									</span>
								<?php else : ?>
									<span style="color:#999;">—</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>

	<!-- Pagination -->
	<?php if ( $total_pages > 1 ) : ?>
		<div class="tablenav" style="margin-top: 15px;">
			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php
					printf(
						/* translators: %d: total messages */
						esc_html__( '%d items', 'revenuza-revenue-automation' ),
						(int) $total_messages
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

