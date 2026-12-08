<?php
// Prevent direct access
if (!defined('ABSPATH')) {
	exit;
}

// Check if WooCommerce is active
if (!function_exists('is_plugin_active')) {
	include_once ABSPATH . 'wp-admin/includes/plugin.php';
}

if (!is_plugin_active('woocommerce/woocommerce.php')) {
	return; // Stop execution if WooCommerce is not active
}

$logs = isset($GLOBALS['awsds_logs']) ? $GLOBALS['awsds_logs'] : array();
$total_logs_count = isset($GLOBALS['awsds_logs_total']) ? $GLOBALS['awsds_logs_total'] : count($logs);

// Handle log emptying (POST)
$log_emptied = false;
if (isset($_POST['awsds_empty_log']) && check_admin_referer('awsds_empty_log_action', 'awsds_empty_log_nonce')) {
	global $wpdb;
	$table_name = $wpdb->prefix . 'awsds_logs';
	$wpdb->query("TRUNCATE TABLE $table_name");
	$logs = array();
	$total_logs_count = 0;
	$log_emptied = true;
}

$page = isset($GLOBALS['awsds_logs_page']) ? intval($GLOBALS['awsds_logs_page']) : 1;
$per_page = isset($GLOBALS['awsds_logs_per_page']) ? intval($GLOBALS['awsds_logs_per_page']) : 30;
$total_pages = $per_page > 0 ? ceil($total_logs_count / $per_page) : 1;
$sl_start = ($page - 1) * $per_page + 1;
$current_admin_page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : 'awsds-debug-log';
$awsds_debug_log_base_url = admin_url('admin.php?page=' . $current_admin_page);
?>
<div class="awsds_main_area">
	<div class="awsds_body_area awsds_common">
		<h3 id="title"><?php esc_html_e('Debug Log', 'azan-wholesale-reseller'); ?> <span style="font-weight: 400; color: #64748b;">(<?php echo esc_html($total_logs_count); ?>)</span></h3>

		<div class="bulk-actions" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
			<div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
				<span style="font-size: 13px; color: #475569; font-weight: 500;">
					<?php
					// translators: %1$d is the current page, %2$d is the total pages
					printf(esc_html__('Showing logs - Page %1$d of %2$d', 'azan-wholesale-reseller'), intval($page), intval($total_pages > 0 ? $total_pages : 1)); ?>
				</span>
			</div>
			<form method="post" id="awsds-empty-log-form" data-log-count="<?php echo esc_attr(intval($total_logs_count)); ?>" data-log-emptied="<?php echo $log_emptied ? '1' : '0'; ?>" style="margin: 0;">
				<?php wp_nonce_field('awsds_empty_log_action', 'awsds_empty_log_nonce'); ?>
				<input type="hidden" name="awsds_empty_log" value="1">
				<button type="submit" id="awsds-empty-log-btn" class="button" style="height: 32px; min-height: 32px; line-height: 30px; font-weight: 600; font-size: 13px; padding: 0 14px; color: #b32d2e; border-color: #b32d2e; display: inline-flex; align-items: center; gap: 5px;">
					<span class="dashicons dashicons-trash" style="font-size: 15px; width: 15px; height: 15px; line-height: 15px;"></span>
					<?php esc_html_e('Empty Log', 'azan-wholesale-reseller'); ?>
				</button>
			</form>
		</div>

		<?php if (empty($logs)): ?>
			<div style="text-align: center; padding: 40px 20px; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px;">
				<span class="dashicons dashicons-info" style="font-size: 36px; width: 36px; height: 36px; color: #94a3b8;"></span>
				<p style="font-size: 15px; color: #64748b; margin: 10px 0 0;"><?php esc_html_e('No log entries found.', 'azan-wholesale-reseller'); ?></p>
			</div>
		<?php else: ?>
			<div style="background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; overflow: hidden; box-shadow: 0 1px 2px rgba(0,0,0,0.04);">
				<table class="wp-list-table widefat fixed striped" style="border: none;">
					<thead>
						<tr>
							<th style="width: 60px;"><?php esc_html_e('#', 'azan-wholesale-reseller'); ?></th>
							<th style="width: 170px;"><?php esc_html_e('Date', 'azan-wholesale-reseller'); ?></th>
							<th style="width: 90px;"><?php esc_html_e('Type', 'azan-wholesale-reseller'); ?></th>
							<th><?php esc_html_e('Message', 'azan-wholesale-reseller'); ?></th>
							<th><?php esc_html_e('URL', 'azan-wholesale-reseller'); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($logs as $i => $log): ?>
							<tr>
								<td><?php echo esc_html($sl_start + $i); ?></td>
								<td><?php echo esc_html($log['date']); ?></td>
								<td>
									<?php
									$type = strtolower(esc_html($log['type']));
									if ($type === 'error') {
										echo '<span style="display:inline-flex;align-items:center;padding:2px 8px;border-radius:9999px;font-size:11px;font-weight:600;background:#fef2f2;color:#dc2626;border:1px solid #fecaca;">' . esc_html($log['type']) . '</span>';
									} elseif ($type === 'warning') {
										echo '<span style="display:inline-flex;align-items:center;padding:2px 8px;border-radius:9999px;font-size:11px;font-weight:600;background:#fffbeb;color:#d97706;border:1px solid #fde68a;">' . esc_html($log['type']) . '</span>';
									} else {
										echo '<span style="display:inline-flex;align-items:center;padding:2px 8px;border-radius:9999px;font-size:11px;font-weight:600;background:#f0fdf4;color:#16a34a;border:1px solid #bbf7d0;">' . esc_html($log['type']) . '</span>';
									}
									?>
								</td>
								<td style="word-break: break-word; white-space: normal;"><?php echo esc_html($log['message']); ?></td>
								<td style="word-break: break-all;">
									<?php if (!empty($log['url'])): ?>
										<a href="<?php echo esc_url($log['url']); ?>" target="_blank" rel="noopener noreferrer" style="color: #2271b1; text-decoration: none;">
											<?php echo esc_html($log['url']); ?>
										</a>
									<?php else: ?>
										<span style="color: #94a3b8;">-</span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<?php if ($total_pages > 1): ?>
				<div class="pagination" style="margin-top: 18px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
					<?php if ($page > 1): ?>
						<a href="<?php echo esc_url(add_query_arg(array('log_page' => $page - 1), $awsds_debug_log_base_url)); ?>" class="button">
							<?php echo esc_html__('« Previous', 'azan-wholesale-reseller'); ?>
						</a>
					<?php endif; ?>
					<span style="font-weight: 500; font-size: 13px; color: #475569;">
						<?php
						// translators: %1$d is the current page, %2$d is the total pages
						printf(esc_html__('Page %1$d of %2$d', 'azan-wholesale-reseller'), intval($page), intval($total_pages)); ?>
					</span>
					<?php if ($page < $total_pages): ?>
						<a href="<?php echo esc_url(add_query_arg(array('log_page' => $page + 1), $awsds_debug_log_base_url)); ?>" class="button">
							<?php echo esc_html__('Next »', 'azan-wholesale-reseller'); ?>
						</a>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<p style="margin-top: 10px; color: #64748b; font-size: 12px;">
				<?php
				// translators: %d is the number of entries per page
				printf(esc_html__('Showing %d entries per page.', 'azan-wholesale-reseller'), intval($per_page)); ?>
			</p>
		<?php endif; ?>
	</div>
</div>
