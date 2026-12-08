<?php
/**
 * WhatsApp Templates & Event Mapping admin view.
 *
 * @package Revenuza\RevenueAutomation
 *
 * @var string $page_title
 * @var string $page_slug
 */

defined( 'ABSPATH' ) || exit;

use Revenuza\RevenueAutomation\API\WhatsAppAuth;
use Revenuza\RevenueAutomation\Orders\OrderEventRegistry;
use Revenuza\RevenueAutomation\Orders\OrderNotificationSettings;
use Revenuza\RevenueAutomation\Templates\TemplateRepository;

$repository   = new TemplateRepository();
$connection   = WhatsAppAuth::get_connection_status();
$is_test_mode = ! empty( $connection['is_test_mode'] );

// Handle search, status filter & pagination.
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

$templates       = $repository->get_templates( $query_args );
$total_templates = $repository->count_templates( $query_args );
$total_pages     = max( 1, (int) ceil( $total_templates / $items_per_page ) );
$all_for_select  = $repository->get_all_for_select();
$events          = OrderEventRegistry::get_events();
$event_settings  = OrderNotificationSettings::get_all_event_settings();
$master_enabled  = OrderNotificationSettings::is_enabled();

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$notice_code = isset( $_GET['revenuza_notice'] ) ? sanitize_key( wp_unslash( $_GET['revenuza_notice'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
$notice_msg  = isset( $_GET['revenuza_msg'] ) ? sanitize_text_field( rawurldecode( (string) wp_unslash( $_GET['revenuza_msg'] ) ) ) : '';
?>

<?php if ( $is_test_mode ) : ?>
	<div class="notice notice-warning revenuza-test-mode-banner">
		<p>
			<strong><?php esc_html_e( 'Developer/Test Mode', 'revenuza-revenue-automation' ); ?></strong><br />
			<?php esc_html_e( 'Messages are simulated and are not sent through WhatsApp. Mock templates are provided for testing workflows locally.', 'revenuza-revenue-automation' ); ?>
		</p>
	</div>
<?php endif; ?>

<?php if ( 'templates_refreshed' === $notice_code ) : ?>
	<div class="notice notice-success is-dismissible">
		<p><?php echo esc_html( ! empty( $notice_msg ) ? $notice_msg : __( 'Templates refreshed successfully.', 'revenuza-revenue-automation' ) ); ?></p>
	</div>
<?php elseif ( 'refresh_failed' === $notice_code ) : ?>
	<div class="notice notice-error is-dismissible">
		<p><?php echo esc_html( ! empty( $notice_msg ) ? $notice_msg : __( 'Failed to refresh templates.', 'revenuza-revenue-automation' ) ); ?></p>
	</div>
<?php elseif ( 'notifications_saved' === $notice_code ) : ?>
	<div class="notice notice-success is-dismissible">
		<p><?php esc_html_e( 'Order notification settings saved.', 'revenuza-revenue-automation' ); ?></p>
	</div>
<?php endif; ?>

<div class="revenuza-card">
	<div class="revenuza-card-header flex-between" style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 15px;">
		<div>
			<h2 style="margin:0;"><?php esc_html_e( 'WhatsApp Templates', 'revenuza-revenue-automation' ); ?></h2>
			<p class="description" style="margin: 5px 0 0 0;">
				<?php
				if ( $is_test_mode ) {
					esc_html_e( 'In Developer/Test Mode, click refresh to load mock templates for workflow testing.', 'revenuza-revenue-automation' );
				} else {
					esc_html_e( 'Synchronize Meta-approved templates from your connected WhatsApp Business Account.', 'revenuza-revenue-automation' );
				}
				?>
			</p>
		</div>
		<div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'revenuza_refresh_templates', '_revenuza_templates_nonce' ); ?>
				<input type="hidden" name="action" value="revenuza_refresh_templates" />
				<?php submit_button( __( 'Refresh Templates', 'revenuza-revenue-automation' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
	</div>
</div>

<div class="revenuza-card">
	<h2><?php esc_html_e( 'Order Notification Mapping', 'revenuza-revenue-automation' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Enable WooCommerce event notifications and select the WhatsApp template to send for each event.', 'revenuza-revenue-automation' ); ?>
	</p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="revenuza-events-form" style="margin-top: 15px;">
		<?php wp_nonce_field( 'revenuza_save_order_notifications', '_revenuza_templates_nonce' ); ?>
		<input type="hidden" name="action" value="revenuza_save_order_notifications" />

		<div style="margin-bottom: 20px;">
			<label for="revenuza_order_notifications_enabled" style="font-weight: 600; font-size: 1.1em;">
				<input type="checkbox" id="revenuza_order_notifications_enabled" name="revenuza_order_notifications_enabled" value="yes" <?php checked( $master_enabled ); ?> />
				<?php esc_html_e( 'Enable Order Notifications Globally', 'revenuza-revenue-automation' ); ?>
			</label>
			<p class="description" style="margin-left: 24px;">
				<?php esc_html_e( 'When disabled, no order notifications will be queued or sent for any event.', 'revenuza-revenue-automation' ); ?>
			</p>
		</div>

		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th scope="col" style="width: 180px;"><?php esc_html_e( 'WooCommerce Event', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" style="width: 80px; text-align: center;"><?php esc_html_e( 'Enabled', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col" style="width: 280px;"><?php esc_html_e( 'Assigned WhatsApp Template', 'revenuza-revenue-automation' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Template Parameter Mapping', 'revenuza-revenue-automation' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				$supported_tokens = \Revenuza\RevenueAutomation\Templates\VariableResolver::supported_variables();
				foreach ( $events as $event_key => $event ) :
					?>
					<?php
					$setting           = $event_settings[ $event_key ] ?? array(
						'enabled'          => 'no',
						'template_id'      => 0,
						'variable_mapping' => array(),
					);
					$is_enabled        = 'yes' === ( $setting['enabled'] ?? 'no' );
					$selected_id       = absint( $setting['template_id'] ?? 0 );
					$custom_map        = is_array( $setting['variable_mapping'] ?? null ) ? $setting['variable_mapping'] : array();
					$assigned_template = null;
					if ( $selected_id > 0 ) {
						foreach ( $all_for_select as $t_candidate ) {
							if ( (int) $t_candidate['id'] === $selected_id ) {
								$assigned_template = $t_candidate;
								break;
							}
						}
					}

					$components     = is_array( $assigned_template['components'] ?? null ) ? $assigned_template['components'] : array();
					$header_def     = $components['HEADER'] ?? null;
					$header_format  = strtoupper( (string) ( $header_def['format'] ?? 'TEXT' ) );
					$is_unsupported = in_array( $header_format, array( 'IMAGE', 'VIDEO', 'DOCUMENT', 'LOCATION', 'CAROUSEL' ), true );
					$placeholders   = is_array( $assigned_template['variables'] ?? null ) ? $assigned_template['variables'] : array();
					?>
					<tr>
						<td>
							<strong><?php echo esc_html( $event['label'] ); ?></strong>
							<br /><code style="font-size: 11px;"><?php echo esc_html( $event['hook'] ); ?></code>
						</td>
						<td style="text-align: center; vertical-align: middle;">
							<input type="checkbox" name="revenuza_events[<?php echo esc_attr( $event_key ); ?>][enabled]" value="yes" <?php checked( $is_enabled ); ?> />
						</td>
						<td>
							<select name="revenuza_events[<?php echo esc_attr( $event_key ); ?>][template_id]" style="width: 100%;">
								<option value="0"><?php esc_html_e( '-- Select Template --', 'revenuza-revenue-automation' ); ?></option>
								<?php foreach ( $all_for_select as $tmpl ) : ?>
									<option value="<?php echo esc_attr( $tmpl['id'] ); ?>" <?php selected( $selected_id, (int) $tmpl['id'] ); ?>>
										<?php
										printf(
											'%1$s (%2$s) [%3$s]',
											esc_html( $tmpl['template_name'] ),
											esc_html( $tmpl['language'] ),
											esc_html( strtoupper( $tmpl['status'] ) )
										);
										?>
									</option>
								<?php endforeach; ?>
							</select>
							<?php if ( $is_unsupported ) : ?>
								<div class="notice notice-error inline" style="margin: 8px 0 0 0; padding: 6px 10px; border-left-color: #d32f2f;">
									<p style="margin: 0; font-size: 12px; color: #d32f2f;">
										<strong><?php esc_html_e( 'Warning:', 'revenuza-revenue-automation' ); ?></strong>
										<?php esc_html_e( 'This template requires an image header, which is not configured for this event.', 'revenuza-revenue-automation' ); ?>
									</p>
								</div>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( ! empty( $placeholders ) ) : ?>
								<div style="display: flex; flex-direction: column; gap: 6px;">
									<?php foreach ( $placeholders as $ph ) : ?>
										<?php
										$ph_key  = (string) $ph;
										$sel_tok = $custom_map[ $ph_key ] ?? \Revenuza\RevenueAutomation\Templates\VariableResolver::positional_to_variable( (int) $ph_key, 'order' );
										?>
										<div style="display: flex; align-items: center; gap: 8px; font-size: 12px;">
											<code style="font-weight: bold; background: #f0f0f1; padding: 2px 6px; border-radius: 3px;">{{<?php echo esc_html( $ph_key ); ?>}}</code>
											<span>&rarr;</span>
											<select name="revenuza_events[<?php echo esc_attr( $event_key ); ?>][variable_mapping][<?php echo esc_attr( $ph_key ); ?>]" style="font-size: 12px; height: 28px; line-height: 28px; padding: 0 6px;">
												<?php foreach ( $supported_tokens as $token ) : ?>
													<option value="<?php echo esc_attr( $token ); ?>" <?php selected( $sel_tok, $token ); ?>>
														<?php echo esc_html( ucwords( str_replace( '_', ' ', $token ) ) ); ?> (<?php echo esc_html( $token ); ?>)
													</option>
												<?php endforeach; ?>
											</select>
										</div>
									<?php endforeach; ?>
								</div>
							<?php else : ?>
								<span style="color: #999; font-style: italic; font-size: 12px;"><?php esc_html_e( 'No variables in template', 'revenuza-revenue-automation' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<p class="submit" style="margin-top: 15px;">
			<?php submit_button( __( 'Save Event Notifications', 'revenuza-revenue-automation' ), 'primary', 'submit', false ); ?>
		</p>
	</form>
</div>

<div class="revenuza-card">
	<h2><?php esc_html_e( 'Registered Templates', 'revenuza-revenue-automation' ); ?></h2>

	<!-- Filter controls -->
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="margin-bottom: 15px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
		<input type="hidden" name="page" value="revenuza-templates" />
		<input type="search" name="s" value="<?php echo esc_attr( $search_query ); ?>" placeholder="<?php esc_attr_e( 'Search templates...', 'revenuza-revenue-automation' ); ?>" />
		<select name="status">
			<option value=""><?php esc_html_e( 'All Statuses', 'revenuza-revenue-automation' ); ?></option>
			<option value="approved" <?php selected( 'approved', $status_filter ); ?>><?php esc_html_e( 'Approved', 'revenuza-revenue-automation' ); ?></option>
			<option value="pending" <?php selected( 'pending', $status_filter ); ?>><?php esc_html_e( 'Pending', 'revenuza-revenue-automation' ); ?></option>
			<option value="rejected" <?php selected( 'rejected', $status_filter ); ?>><?php esc_html_e( 'Rejected', 'revenuza-revenue-automation' ); ?></option>
			<option value="draft" <?php selected( 'draft', $status_filter ); ?>><?php esc_html_e( 'Draft', 'revenuza-revenue-automation' ); ?></option>
		</select>
		<?php submit_button( __( 'Filter', 'revenuza-revenue-automation' ), 'secondary', 'filter', false ); ?>
		<?php if ( ! empty( $search_query ) || ! empty( $status_filter ) ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-templates' ) ); ?>" class="button button-link"><?php esc_html_e( 'Reset Filters', 'revenuza-revenue-automation' ); ?></a>
		<?php endif; ?>
	</form>

	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Template Name', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 100px;"><?php esc_html_e( 'Language', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 120px;"><?php esc_html_e( 'Category', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 110px;"><?php esc_html_e( 'Status', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Supported Variables', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 160px;"><?php esc_html_e( 'Last Updated', 'revenuza-revenue-automation' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $templates ) ) : ?>
				<tr>
					<td colspan="6" style="text-align: center; color: #666; padding: 20px;">
						<?php esc_html_e( 'No templates found. Click "Refresh Templates" to sync templates from Meta or Developer/Test Mode.', 'revenuza-revenue-automation' ); ?>
					</td>
				</tr>
			<?php else : ?>
				<?php foreach ( $templates as $tmpl ) : ?>
					<?php
					$status_color = match ( strtolower( (string) $tmpl['status'] ) ) {
						'approved' => '#2e7d32',
						'pending'  => '#ed6c02',
						'rejected' => '#d32f2f',
						default    => '#666666',
					};
	?>
					<tr>
						<td>
							<strong><?php echo esc_html( $tmpl['template_name'] ); ?></strong>
							<?php if ( $is_test_mode && in_array( $tmpl['template_name'], array( 'order_confirmation', 'order_processing', 'order_completed', 'hello_world', 'mock_fail' ), true ) ) : ?>
								<span style="font-size: 10px; background: #e0f2fe; color: #0369a1; padding: 2px 6px; border-radius: 3px; margin-left: 6px; font-weight: 500;">
									<?php esc_html_e( 'Mock Template', 'revenuza-revenue-automation' ); ?>
								</span>
							<?php endif; ?>
						</td>
						<td><code><?php echo esc_html( $tmpl['language'] ); ?></code></td>
						<td><?php echo esc_html( $tmpl['category'] ); ?></td>
						<td>
							<span style="display: inline-block; padding: 2px 8px; border-radius: 12px; font-size: 11px; font-weight: 600; color: #fff; background-color: <?php echo esc_attr( $status_color ); ?>;">
								<?php echo esc_html( strtoupper( (string) $tmpl['status'] ) ); ?>
							</span>
						</td>
						<td>
							<?php if ( ! empty( $tmpl['variables'] ) && is_array( $tmpl['variables'] ) ) : ?>
								<?php foreach ( $tmpl['variables'] as $var ) : ?>
									<code style="font-size: 11px; background: #f0f0f1; padding: 2px 5px; border-radius: 3px; margin-right: 4px; display: inline-block; margin-bottom: 2px;">
										{{<?php echo esc_html( $var ); ?>}}
									</code>
								<?php endforeach; ?>
							<?php else : ?>
								<span style="color: #999; font-style: italic; font-size: 12px;"><?php esc_html_e( 'None', 'revenuza-revenue-automation' ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $tmpl['updated_at'] ); ?></td>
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
						/* translators: %d: total templates */
						esc_html__( '%d templates', 'revenuza-revenue-automation' ),
						(int) $total_templates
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
