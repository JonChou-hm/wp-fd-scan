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

$orders = $GLOBALS['awsds_orders'] ?? array();
$per_page = $GLOBALS['awsds_orders_per_page'] ?? 100;
$current_page = $GLOBALS['awsds_orders_page'] ?? 1;
$total_orders = isset($GLOBALS['awsds_orders_total']) ? $GLOBALS['awsds_orders_total'] : count($orders);
$total_pages = $per_page > 0 ? ceil($total_orders / $per_page) : 1;
?>
<div class="awsds_main_area">
	<div class="awsds_body_area awsds_common">
		<h3 id="title"><?php echo esc_html__('Orders Log', 'azan-wholesale-reseller'); ?> <span style="font-weight: 400; color: #64748b;">(<?php echo esc_html($total_orders); ?>)</span></h3>
		<?php wp_nonce_field('awsds_bulk_actions', 'awsds_nonce'); ?>

		<div class="bulk-actions" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
			<div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
				<span style="font-size: 13px; color: #475569; font-weight: 500;">
					<?php
					// translators: %d is the number of items
					printf(esc_html__('Showing %d items', 'azan-wholesale-reseller'), count($orders)); ?>
				</span>
			</div>
			<!-- Toggle Button -->
			<button id="toggle-options" type="button"
				style="background: #fff; color: #2271b1; border: 1px solid #2271b1; height: 32px; min-height: 32px; line-height: 30px; padding: 0 12px; cursor: pointer; border-radius: 4px; font-weight: 600; font-size: 13px; display: inline-flex; align-items: center; gap: 4px;">
				<?php esc_html_e('Screen Options', 'azan-wholesale-reseller'); ?> <span class="toggle-arrow">▲</span>
			</button>
		</div>

		<!-- Options Container -->
		<div id="options-container-order"
			style="display: none; max-height: 0; overflow: hidden; transition: max-height 0.3s ease, opacity 0.3s ease, padding 0.3s ease; background: #f9f9f9; padding: 0 15px; border: 1px solid #ddd; border-radius: 5px; opacity: 0; margin-bottom: 14px;">
			<h4 style="margin: 15px 0 10px; font-size: 13px; color: #1d2327;"><?php esc_html_e('Columns', 'azan-wholesale-reseller'); ?></h4>
			<div style="display: flex; flex-wrap: wrap; gap: 15px;">
				<label><input type="checkbox" checked data-column="2"> <?php esc_html_e('Order', 'azan-wholesale-reseller'); ?></label>
				<label><input type="checkbox" checked data-column="3"> <?php esc_html_e('Date', 'azan-wholesale-reseller'); ?></label>
				<label><input type="checkbox" checked data-column="4"> <?php esc_html_e('Status', 'azan-wholesale-reseller'); ?></label>
				<label><input type="checkbox" checked data-column="5"> <?php esc_html_e('Total', 'azan-wholesale-reseller'); ?></label>
				<label><input type="checkbox" checked data-column="6"> <?php esc_html_e('Order ID', 'azan-wholesale-reseller'); ?></label>
			</div>

			<!-- Pagination Input Field -->
			<div style="margin: 15px 0; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
				<label for="items_per_page" style="font-size: 13px; font-weight: 500;"><?php esc_html_e('Number of items per page:', 'azan-wholesale-reseller'); ?></label>
				<input type="number" id="items_per_page" name="items_per_page"
					value="<?php echo esc_attr($per_page); ?>" style="width: 80px; height: 30px; line-height: 28px; padding: 0 8px;" min="1"
					max="300">
				<button type="button" id="apply-items-per-page"
					style="background-color: #2271b1; color: #fff; border-color: #2271b1; height: 30px; line-height: 28px; padding: 0 12px; cursor: pointer; border-radius: 3px; font-size: 12px;">
					<?php esc_html_e('Apply', 'azan-wholesale-reseller'); ?>
				</button>
			</div>
		</div>

		<?php if (!empty($orders)): ?>
			<div style="background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; overflow: hidden; box-shadow: 0 1px 2px rgba(0,0,0,0.04);">
				<table class="wp-list-table-order widefat fixed striped orders order-table" style="border: none;">
					<thead>
						<tr>
							<th scope="col" style="width:60px;"><?php echo esc_html__('SL', 'azan-wholesale-reseller'); ?></th>
							<th scope="col"><?php echo esc_html__('Order', 'azan-wholesale-reseller'); ?></th>
							<th scope="col"><?php echo esc_html__('Date', 'azan-wholesale-reseller'); ?></th>
							<th scope="col"><?php echo esc_html__('Status', 'azan-wholesale-reseller'); ?></th>
							<th scope="col"><?php echo esc_html__('Total', 'azan-wholesale-reseller'); ?></th>
							<th scope="col"><?php echo esc_html__('Order ID', 'azan-wholesale-reseller'); ?></th>
							<th scope="col"><?php echo esc_html__('Action', 'azan-wholesale-reseller'); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						$sl = ($current_page - 1) * $per_page + 1;
						foreach ($orders as $order):
							if (!$order)
								continue;
							?>
							<tr>
								<td><?php echo esc_html($sl++); ?></td>
								<td>
									<?php $edit_url = !empty($order->edit_url) ? $order->edit_url : admin_url('post.php?post=' . $order->id . '&action=edit'); ?>
									<a href="<?php echo esc_url($edit_url); ?>" style="font-weight: 600; color: #2271b1; text-decoration: none;">
										<?php echo esc_html('#' . $order->id . ' ' . ($order->billing_first_name ?? '') . ' ' . ($order->billing_last_name ?? '')); ?>
									</a>
								</td>
								<td>
									<?php echo !empty($order->date_created_gmt) ? esc_html(date_i18n(get_option('date_format'), strtotime($order->date_created_gmt))) : ''; ?>
								</td>
								<td>
									<?php
									$status = strtolower($order->status ?? '');
									if ($status === 'wc-processing') {
										echo '<span style="display:inline-flex;align-items:center;padding:2px 8px;border-radius:9999px;font-size:11px;font-weight:600;background:#f0fdf4;color:#16a34a;border:1px solid #bbf7d0;">' . esc_html__('Processing', 'azan-wholesale-reseller') . '</span>';
									} elseif ($status === 'wc-completed' || $status === 'complete') {
										echo '<span style="display:inline-flex;align-items:center;padding:2px 8px;border-radius:9999px;font-size:11px;font-weight:600;background:#eff6ff;color:#2563eb;border:1px solid #bfdbfe;">' . esc_html__('Completed', 'azan-wholesale-reseller') . '</span>';
									} else {
										echo '<span style="display:inline-flex;align-items:center;padding:2px 8px;border-radius:9999px;font-size:11px;font-weight:600;background:#f8fafc;color:#475569;border:1px solid #e2e8f0;">' . esc_html(ucfirst(str_replace('wc-', '', $status))) . '</span>';
									}
									?>
								</td>
								<td><?php echo wp_kses_post(wc_price($order->total_amount ?? 0)); ?></td>
								<td class="supplier-order-id-cell">
									<?php
									echo !empty($order->supplier_order_id)
										? '<code style="background: #f1f5f9; padding: 2px 6px; border-radius: 3px; font-size: 11px; color: #475569;">' . esc_html($order->supplier_order_id) . '</code>'
										: '<span style="color:#94a3b8;">—</span>';
									?>
								</td>
								<td>
									<div style="display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
										<a href="<?php echo esc_url($edit_url); ?>"
											title="<?php echo esc_attr__('View Order', 'azan-wholesale-reseller'); ?>"
											class="button button-small" style="height: 28px; line-height: 26px; font-size: 12px;">
											<?php esc_html_e('View', 'azan-wholesale-reseller'); ?>
										</a>
										<?php
										if (!empty($order->supplier_order_id)) {
											echo '<span class="dashicons dashicons-saved" title="' . esc_attr__('Order Submitted', 'azan-wholesale-reseller') . '" style="color: #16a34a;"></span>';
										} else {
											?>
											<a href="#" class="button button-small resend-order"
												data-order-id="<?php echo esc_attr($order->id); ?>"
												title="<?php echo esc_attr__('Re-send Order', 'azan-wholesale-reseller'); ?>" style="height: 28px; line-height: 26px; font-size: 12px;">
												<?php esc_html_e('Re-send', 'azan-wholesale-reseller'); ?>
											</a>
											<?php
										}
										?>
									</div>
								</td>
							</tr>
							<?php
						endforeach;
						?>
					</tbody>
				</table>
			</div>
		<?php else: ?>
			<div style="text-align: center; padding: 40px 20px; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px;">
				<span class="dashicons dashicons-info" style="font-size: 36px; width: 36px; height: 36px; color: #94a3b8;"></span>
				<p style="font-size: 15px; color: #64748b; margin: 10px 0 0;"><?php echo esc_html__('No orders found.', 'azan-wholesale-reseller'); ?></p>
			</div>
		<?php endif; ?>

		<?php if ($total_pages > 1): ?>
			<div class="pagination" style="margin-top: 18px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
				<?php
				$prev_page = max(1, $current_page - 1);
				$next_page = $current_page + 1;
				$current_page_param = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : 'awsds-order-log';
				?>
				<?php if ($current_page > 1): ?>
					<a href="<?php echo esc_url(add_query_arg(array('page_num' => $prev_page, 'items_per_page' => $per_page), admin_url('admin.php?page=' . $current_page_param))); ?>" class="button">
						<?php echo esc_html__('« Previous', 'azan-wholesale-reseller'); ?>
					</a>
				<?php endif; ?>
				<span style="font-weight: 500; font-size: 13px; color: #475569;">
					<?php
					// translators: %1$d is the current page, %2$d is the total pages
					printf(esc_html__('Page %1$d of %2$d', 'azan-wholesale-reseller'), intval($current_page), intval($total_pages)); ?>
				</span>
				<?php if ($current_page < $total_pages): ?>
					<a href="<?php echo esc_url(add_query_arg(array('page_num' => $next_page, 'items_per_page' => $per_page), admin_url('admin.php?page=' . $current_page_param))); ?>" class="button">
						<?php echo esc_html__('Next »', 'azan-wholesale-reseller'); ?>
					</a>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<!-- Pagination Form -->
		<form id="pagination-form" method="get" action="">
			<input type="hidden" name="page" value="<?php echo esc_attr(isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : 'awsds-order-log'); ?>">
			<input type="hidden" name="items_per_page" id="hidden-items-per-page" value="<?php echo esc_attr(intval($per_page)); ?>">
		</form>
	</div>
</div>


