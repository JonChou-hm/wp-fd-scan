<?php
/**
 * Automations management admin view.
 *
 * @package Revenuza\RevenueAutomation
 *
 * @var string $page_title
 * @var string $page_slug
 */

defined( 'ABSPATH' ) || exit;

use Revenuza\RevenueAutomation\API\WhatsAppAuth;
use Revenuza\RevenueAutomation\Automation\AutomationRepository;
use Revenuza\RevenueAutomation\Automation\AutomationRuleLimitService;
use Revenuza\RevenueAutomation\Core\EntitlementManager;
use Revenuza\RevenueAutomation\Templates\TemplateRepository;
use Revenuza\RevenueAutomation\Templates\VariableResolver;

$repository    = new AutomationRepository();
$limit_service = new AutomationRuleLimitService( $repository );
$tmpl_repo     = new TemplateRepository();
$connection    = WhatsAppAuth::get_connection_status();
$is_test_mode  = ! empty( $connection['is_test_mode'] );

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$current_page   = max( 1, absint( $_GET['paged'] ?? 1 ) );
$items_per_page = 20;

$automations = $repository->query(
	array(
		'page'     => $current_page,
		'per_page' => $items_per_page,
	)
);
$total_rules  = $repository->count();
$total_pages  = max( 1, (int) ceil( $total_rules / $items_per_page ) );
$templates    = $tmpl_repo->get_all_for_select();
$logs         = $repository->get_logs( array( 'per_page' => 10 ) );
$tokens       = VariableResolver::supported_variables();
$active_count = $limit_service->get_active_rule_count();
$max_rules    = $limit_service->get_max_rules();

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$notice_code = isset( $_GET['revenuza_notice'] ) ? sanitize_key( wp_unslash( $_GET['revenuza_notice'] ) ) : '';

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$edit_id      = isset( $_GET['action'] ) && 'edit' === $_GET['action'] ? absint( $_GET['id'] ?? 0 ) : 0;
$editing_rule = $edit_id > 0 ? $repository->find( $edit_id ) : null;
?>

<?php if ( $is_test_mode ) : ?>
	<div class="notice notice-warning revenuza-test-mode-banner">
		<p>
			<strong><?php esc_html_e( 'Developer/Test Mode', 'revenuza-revenue-automation' ); ?></strong><br />
			<?php esc_html_e( 'Messages are simulated and are not sent through WhatsApp.', 'revenuza-revenue-automation' ); ?>
		</p>
	</div>
<?php endif; ?>

<?php if ( 'automation_saved' === $notice_code ) : ?>
	<div class="notice notice-success is-dismissible">
		<p><?php esc_html_e( 'Automation rule saved successfully.', 'revenuza-revenue-automation' ); ?></p>
	</div>
<?php elseif ( 'automation_deleted' === $notice_code ) : ?>
	<div class="notice notice-success is-dismissible">
		<p><?php esc_html_e( 'Automation rule deleted.', 'revenuza-revenue-automation' ); ?></p>
	</div>
<?php elseif ( 'status_updated' === $notice_code ) : ?>
	<div class="notice notice-success is-dismissible">
		<p><?php esc_html_e( 'Automation status updated.', 'revenuza-revenue-automation' ); ?></p>
	</div>
<?php endif; ?>

<div class="revenuza-card">
	<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 15px;">
		<div>
			<h2 style="margin:0;"><?php esc_html_e( 'WhatsApp Revenue Automations', 'revenuza-revenue-automation' ); ?></h2>
			<p class="description" style="margin: 5px 0 0 0;">
				<?php esc_html_e( 'Create automated WhatsApp message workflows based on WooCommerce triggers and conditions.', 'revenuza-revenue-automation' ); ?>
			</p>
		</div>
		<div>
			<?php if ( null === $max_rules ) : ?>
				<span style="background: #e8f5e9; color: #2e7d32; padding: 6px 12px; border-radius: 12px; font-weight: 600; font-size: 12px; border: 1px solid #a5d6a7;">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: number of active rules */
							__( 'Active Rules: %d', 'revenuza-revenue-automation' ),
							$active_count
						)
					);
					?>
				</span>
			<?php else : ?>
				<span style="background: #fff3e0; color: #e65100; padding: 6px 12px; border-radius: 12px; font-weight: 600; font-size: 12px; border: 1px solid #ffe0b2;">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: number of active rules, 2: maximum allowed rules. */
							__( 'Active Rules: %1$d / %2$d', 'revenuza-revenue-automation' ),
							$active_count,
							$max_rules
						)
					);
					?>
				</span>
			<?php endif; ?>
		</div>
	</div>

	<!-- Active Automations Table -->
	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col" style="width: 200px;"><?php esc_html_e( 'Automation Name', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 160px;"><?php esc_html_e( 'Trigger', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Conditions', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Assigned Template', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 90px; text-align:center;"><?php esc_html_e( 'Status', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 140px; text-align:right;"><?php esc_html_e( 'Actions', 'revenuza-revenue-automation' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $automations ) ) : ?>
				<tr>
					<td colspan="6" style="text-align: center; color: #666; padding: 20px;">
						<?php esc_html_e( 'No automation rules created yet. Use the form below to create your first automation rule.', 'revenuza-revenue-automation' ); ?>
					</td>
				</tr>
			<?php else : ?>
				<?php foreach ( $automations as $rule ) : ?>
					<?php
					$is_active   = 'active' === $rule['status'];
					$badge_style = $is_active ? 'background:#e8f5e9; color:#2e7d32; border:1px solid #a5d6a7;' : 'background:#f5f5f5; color:#616161; border:1px solid #e0e0e0;';
					$action_def  = $rule['actions'][0] ?? array();
					$tmpl_name   = $action_def['template_name'] ?? __( 'None', 'revenuza-revenue-automation' );
					?>
					<tr>
						<td><strong><?php echo esc_html( $rule['name'] ); ?></strong></td>
						<td><code><?php echo esc_html( $rule['trigger_type'] ); ?></code></td>
						<td>
							<?php if ( ! empty( $rule['conditions'] ) ) : ?>
								<?php foreach ( $rule['conditions'] as $c ) : ?>
									<code style="font-size: 11px; background: #f0f0f1; padding: 2px 5px; border-radius: 3px; display: inline-block; margin: 2px 0;">
										<?php echo esc_html( ( $c['field'] ?? '' ) . ' ' . ( $c['operator'] ?? '' ) . ' ' . ( $c['value'] ?? '' ) ); ?>
									</code>
								<?php endforeach; ?>
							<?php else : ?>
								<span style="color:#999; font-style:italic; font-size:12px;"><?php esc_html_e( 'Always execute (No conditions)', 'revenuza-revenue-automation' ); ?></span>
							<?php endif; ?>
						</td>
						<td><code><?php echo esc_html( $tmpl_name ); ?></code></td>
						<td style="text-align:center;">
							<span style="display:inline-block; padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; text-transform:uppercase; <?php echo esc_attr( $badge_style ); ?>">
								<?php echo esc_html( $rule['status'] ); ?>
							</span>
						</td>
						<td style="text-align:right;">
							<?php
							$toggle_url = wp_nonce_url(
								admin_url( 'admin-post.php?action=revenuza_toggle_automation_status&id=' . $rule['id'] ),
								'revenuza_toggle_automation_status',
								'_revenuza_nonce'
							);
							$delete_url = wp_nonce_url(
								admin_url( 'admin-post.php?action=revenuza_delete_automation&id=' . $rule['id'] ),
								'revenuza_delete_automation',
								'_revenuza_nonce'
							);
							?>
							<a href="
							<?php
							echo esc_url(
								add_query_arg(
									array(
										'action' => 'edit',
										'id'     => $rule['id'],
									)
								)
							);
							?>
										" class="button button-small"><?php esc_html_e( 'Edit', 'revenuza-revenue-automation' ); ?></a>
							<a href="<?php echo esc_url( $toggle_url ); ?>" class="button button-small"><?php echo $is_active ? esc_html__( 'Pause', 'revenuza-revenue-automation' ) : esc_html__( 'Activate', 'revenuza-revenue-automation' ); ?></a>
							<a href="<?php echo esc_url( $delete_url ); ?>" class="button button-small button-link-delete" onclick="return confirm('<?php esc_attr_e( 'Delete this automation rule?', 'revenuza-revenue-automation' ); ?>');"><?php esc_html_e( 'Delete', 'revenuza-revenue-automation' ); ?></a>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>
</div>

<!-- Create / Edit Automation Form -->
<div class="revenuza-card">
	<h2><?php echo $editing_rule ? esc_html__( 'Edit Automation Rule', 'revenuza-revenue-automation' ) : esc_html__( 'Create New Automation Rule', 'revenuza-revenue-automation' ); ?></h2>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 15px;">
		<?php wp_nonce_field( 'revenuza_save_automation', '_revenuza_nonce' ); ?>
		<input type="hidden" name="action" value="revenuza_save_automation" />
		<input type="hidden" name="automation_id" value="<?php echo esc_attr( (string) ( $editing_rule['id'] ?? 0 ) ); ?>" />

		<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
			<div>
				<label for="revenuza_auto_name" style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e( 'Automation Name', 'revenuza-revenue-automation' ); ?></label>
				<input type="text" id="revenuza_auto_name" name="name" value="<?php echo esc_attr( $editing_rule['name'] ?? '' ); ?>" required style="width:100%;" placeholder="<?php esc_attr_e( 'e.g., VIP Order Confirmation (> $100)', 'revenuza-revenue-automation' ); ?>" />
			</div>

			<div>
				<label for="revenuza_auto_trigger" style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e( 'WooCommerce Event Trigger', 'revenuza-revenue-automation' ); ?></label>
				<select id="revenuza_auto_trigger" name="trigger_type" style="width:100%;">
					<option value="order_created" <?php selected( $editing_rule['trigger_type'] ?? '', 'order_created' ); ?>><?php esc_html_e( 'Order Created (new_order)', 'revenuza-revenue-automation' ); ?></option>
					<option value="order_status_processing" <?php selected( $editing_rule['trigger_type'] ?? '', 'order_status_processing' ); ?>><?php esc_html_e( 'Order Status: Processing', 'revenuza-revenue-automation' ); ?></option>
					<option value="order_status_completed" <?php selected( $editing_rule['trigger_type'] ?? '', 'order_status_completed' ); ?>><?php esc_html_e( 'Order Status: Completed', 'revenuza-revenue-automation' ); ?></option>
					<option value="order_status_cancelled" <?php selected( $editing_rule['trigger_type'] ?? '', 'order_status_cancelled' ); ?>><?php esc_html_e( 'Order Status: Cancelled', 'revenuza-revenue-automation' ); ?></option>
					<option value="cart_abandoned" <?php selected( $editing_rule['trigger_type'] ?? '', 'cart_abandoned' ); ?>><?php esc_html_e( 'Cart Abandoned', 'revenuza-revenue-automation' ); ?></option>
				</select>
			</div>
		</div>

		<!-- Action / Template Configuration -->
		<?php
		$first_act  = $editing_rule['actions'][0] ?? array();
		$sel_tmpl   = $first_act['template_name'] ?? '';
		$sel_lang   = $first_act['template_language'] ?? 'en_US';
		$sel_id     = absint( $first_act['template_id'] ?? 0 );
		$custom_map = is_array( $first_act['variable_mapping'] ?? null ) ? $first_act['variable_mapping'] : array();
		?>

		<div style="margin-bottom: 20px; background: #f9f9f9; padding: 15px; border: 1px solid #e5e5e5; border-radius: 4px;">
			<h3 style="margin-top:0; font-size:1.1em;"><?php esc_html_e( 'Action: Send WhatsApp Template Message', 'revenuza-revenue-automation' ); ?></h3>

			<div style="display: grid; grid-template-columns: 2fr 1fr; gap: 15px; margin-bottom: 15px;">
				<div>
					<label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e( 'WhatsApp Template', 'revenuza-revenue-automation' ); ?></label>
					<select name="template_name" style="width:100%;">
						<option value=""><?php esc_html_e( '-- Select Template --', 'revenuza-revenue-automation' ); ?></option>
						<?php foreach ( $templates as $t ) : ?>
							<option value="<?php echo esc_attr( $t['template_name'] ); ?>" <?php selected( $sel_tmpl, $t['template_name'] ); ?>>
								<?php echo esc_html( $t['template_name'] . ' (' . $t['language'] . ') [' . strtoupper( $t['status'] ) . ']' ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
				<div>
					<label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e( 'Status', 'revenuza-revenue-automation' ); ?></label>
					<select name="status" style="width:100%;">
						<option value="active" <?php selected( $editing_rule['status'] ?? 'active', 'active' ); ?>><?php esc_html_e( 'Active', 'revenuza-revenue-automation' ); ?></option>
						<option value="draft" <?php selected( $editing_rule['status'] ?? '', 'draft' ); ?>><?php esc_html_e( 'Draft (Paused)', 'revenuza-revenue-automation' ); ?></option>
					</select>
				</div>
			</div>
		</div>

		<p class="submit">
			<?php submit_button( $editing_rule ? __( 'Update Automation Rule', 'revenuza-revenue-automation' ) : __( 'Save Automation Rule', 'revenuza-revenue-automation' ), 'primary', 'submit', false ); ?>
			<?php if ( $editing_rule ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=revenuza-automations' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Cancel Edit', 'revenuza-revenue-automation' ); ?></a>
			<?php endif; ?>
		</p>
	</form>
</div>

<!-- Execution Logs View -->
<div class="revenuza-card">
	<h2><?php esc_html_e( 'Recent Automation Logs', 'revenuza-revenue-automation' ); ?></h2>
	<table class="wp-list-table widefat striped">
		<thead>
			<tr>
				<th scope="col" style="width: 150px;"><?php esc_html_e( 'Executed At', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 120px;"><?php esc_html_e( 'Automation ID', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 100px;"><?php esc_html_e( 'Order ID', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col" style="width: 100px;"><?php esc_html_e( 'Status', 'revenuza-revenue-automation' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Message / Error Details', 'revenuza-revenue-automation' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $logs ) ) : ?>
				<tr>
					<td colspan="5" style="text-align: center; color: #666; padding: 15px;">
						<?php esc_html_e( 'No automation execution logs recorded yet.', 'revenuza-revenue-automation' ); ?>
					</td>
				</tr>
			<?php else : ?>
				<?php foreach ( $logs as $l ) : ?>
					<?php
					$log_status = (string) ( $l['status'] ?? '' );
					$log_color  = 'executed' === $log_status ? '#2e7d32' : '#d32f2f';
					?>
					<tr>
						<td><?php echo esc_html( $l['executed_at'] ?? '' ); ?></td>
						<td><code>#<?php echo esc_html( (string) $l['automation_id'] ); ?></code></td>
						<td>
							<?php if ( ! empty( $l['order_id'] ) ) : ?>
								<a href="<?php echo esc_url( admin_url( 'post.php?post=' . absint( $l['order_id'] ) . '&action=edit' ) ); ?>">
									#<?php echo esc_html( (string) $l['order_id'] ); ?>
								</a>
							<?php else : ?>
								<span style="color:#999;">—</span>
							<?php endif; ?>
						</td>
						<td>
							<strong style="color: <?php echo esc_attr( $log_color ); ?>;">
								<?php echo esc_html( strtoupper( $log_status ) ); ?>
							</strong>
						</td>
						<td>
							<?php if ( ! empty( $l['message_id'] ) ) : ?>
								<?php esc_html_e( 'Message queued ID:', 'revenuza-revenue-automation' ); ?> <code>#<?php echo esc_html( (string) $l['message_id'] ); ?></code>
							<?php elseif ( ! empty( $l['error_message'] ) ) : ?>
								<span style="color:#d32f2f;"><?php echo esc_html( $l['error_message'] ); ?></span>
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
