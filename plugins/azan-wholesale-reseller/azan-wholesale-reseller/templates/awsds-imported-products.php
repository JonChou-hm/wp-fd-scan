<?php
if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

// Check if WooCommerce is active and functions are available
if (!function_exists('wc_get_product')) {
	$wc_file = WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';
	if (file_exists($wc_file)) {
		require_once $wc_file;
	} else {
		echo '<div class="notice notice-error"><p>' . esc_html__('WooCommerce is required to view imported products.', 'azan-wholesale-reseller') . '</p></div>';
		return;
	}
}

// Set up pagination
$paged = max(1, intval($GLOBALS['awsds_imported_paged'] ?? 1));
$per_page = max(1, intval($GLOBALS['awsds_imported_per_page'] ?? 100));
$total_products = max(0, intval($GLOBALS['awsds_imported_total'] ?? 0));
$imported_products = $GLOBALS['awsds_imported_products'] ?? null;
$offset = ($paged - 1) * $per_page;
$total_pages = (int) ceil($total_products / $per_page);
$current_page_param = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : 'awsds-imported-products';
?>

<div class="awsds_main_area">
	<div class="awsds_body_area awsds_common">
		<h3 id="title"><?php echo esc_html__('Imported Products', 'azan-wholesale-reseller'); ?> <span style="font-weight: 400; color: #64748b;">(<?php echo esc_html($total_products); ?>)</span></h3>

		<div class="awsds-imported-products-container">
			<div class="bulk-actions" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
				<div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
					<span style="font-size: 13px; color: #475569; font-weight: 500;">
						<?php
						echo esc_html(sprintf(
							// translators: %d is the number of items on the current page.
							esc_html__('Showing %d items', 'azan-wholesale-reseller'),
							absint($imported_products ? $imported_products->post_count : 0)
						)); ?>
					</span>
					<?php if ($imported_products && $imported_products->have_posts()): ?>
						<button type="button" id="awsds-bulk-update-stock" class="button button-primary" style="height: 32px; min-height: 32px; line-height: 30px; font-weight: 600; font-size: 13px; padding: 0 14px; display: inline-flex; align-items: center; gap: 5px;">
							<span class="dashicons dashicons-update" style="font-size: 15px; width: 15px; height: 15px; line-height: 15px;"></span>
							<?php esc_html_e('Update Stock (Bulk)', 'azan-wholesale-reseller'); ?>
						</button>
						<button type="button" id="awsds-update-all-stock" class="button" style="height: 32px; min-height: 32px; line-height: 30px; font-size: 13px; padding: 0 14px; display: inline-flex; align-items: center; gap: 5px;">
							<span class="dashicons dashicons-image-rotate" style="font-size: 15px; width: 15px; height: 15px; line-height: 15px;"></span>
							<?php esc_html_e('Update Stock (All)', 'azan-wholesale-reseller'); ?>
						</button>
					<?php endif; ?>
				</div>
				<!-- Toggle Button -->
				<button id="toggle-options" type="button"
					style="background: #fff; color: #2271b1; border: 1px solid #2271b1; height: 32px; min-height: 32px; line-height: 30px; padding: 0 12px; cursor: pointer; border-radius: 4px; font-weight: 600; font-size: 13px; display: inline-flex; align-items: center; gap: 4px;">
					<?php esc_html_e('Screen Options', 'azan-wholesale-reseller'); ?> <span class="toggle-arrow">▲</span>
				</button>
			</div>

			<!-- Options Container -->
			<div id="options-containers"
				style="display: none; max-height: 0px; overflow: hidden; transition: max-height 0.3s ease, opacity 0.3s ease, padding 0.3s ease; background: #f9f9f9; padding: 0 15px; border: 1px solid #ddd; border-radius: 5px; opacity: 0; margin-bottom: 14px;">
				<div style="display: flex; flex-wrap: wrap; gap: 15px;">
					<label><input type="checkbox" checked data-column="3"> <?php esc_html_e('Product Name', 'azan-wholesale-reseller'); ?></label>
					<label><input type="checkbox" checked data-column="4"> <?php esc_html_e('SKU', 'azan-wholesale-reseller'); ?></label>
					<label><input type="checkbox" checked data-column="5"> <?php esc_html_e('Price', 'azan-wholesale-reseller'); ?></label>
					<label><input type="checkbox" checked data-column="6"> <?php esc_html_e('Wholesale Price', 'azan-wholesale-reseller'); ?></label>
					<label><input type="checkbox" checked data-column="7"> <?php esc_html_e('Stock', 'azan-wholesale-reseller'); ?></label>
					<label><input type="checkbox" checked data-column="8"> <?php esc_html_e('Supplier Product ID (SPID)', 'azan-wholesale-reseller'); ?></label>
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
			<?php

			if ($imported_products && $imported_products->have_posts()): ?>
				<div style="background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; overflow: hidden; box-shadow: 0 1px 2px rgba(0,0,0,0.04);">
					<table class="wp-list-table awsds-import-product-table widefat fixed striped" style="border: none;">
						<thead>
							<tr>
								<th width="40"><input type="checkbox" id="awsds-select-all-imported"></th>
								<th width="60"><?php echo esc_html__('#', 'azan-wholesale-reseller'); ?></th>
								<th><?php echo esc_html__('Product Name', 'azan-wholesale-reseller'); ?></th>
								<th><?php echo esc_html__('SKU', 'azan-wholesale-reseller'); ?></th>
								<th><?php echo esc_html__('Price', 'azan-wholesale-reseller'); ?></th>
								<th><?php echo esc_html__('Wholesale Price', 'azan-wholesale-reseller'); ?></th>
								<th><?php echo esc_html__('Stock', 'azan-wholesale-reseller'); ?></th>
								<th><?php echo esc_html__('Supplier Product ID (SPID)', 'azan-wholesale-reseller'); ?></th>
								<th><?php echo esc_html__('Actions', 'azan-wholesale-reseller'); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php
							$serial_number = $offset + 1;
							while ($imported_products->have_posts()):
								$imported_products->the_post();
								$product = wc_get_product(get_the_ID());
								if (!$product)
									continue;

								// Get wholesale price and supplier product ID
								$wholesale_price = get_post_meta($product->get_id(), 'wholesale_price', true);
								$supplier_product_id = get_post_meta($product->get_id(), 'supplier_product_id', true);

								// Get stock quantity and status
								$stock_qty = $product->get_stock_quantity();
								$is_in_stock = $product->is_in_stock();
								$stock_status = $is_in_stock ? 'in-stock' : 'out-of-stock';
								$stock_text = $is_in_stock ? __('In Stock', 'azan-wholesale-reseller') : __('Out of Stock', 'azan-wholesale-reseller');
								?>
								<tr data-product-id="<?php echo esc_attr($product->get_id()); ?>" data-supplier-product-id="<?php echo esc_attr($supplier_product_id); ?>">
									<td><input type="checkbox" class="awsds-imported-row-checkbox" value="<?php echo esc_attr($product->get_id()); ?>" data-supplier-product-id="<?php echo esc_attr($supplier_product_id); ?>"></td>
									<td><?php echo esc_html($serial_number++); ?></td>
									<td>
										<a href="<?php echo esc_url(get_edit_post_link()); ?>" style="font-weight: 600; color: #2271b1; text-decoration: none;">
											<?php echo esc_html($product->get_name()); ?>
										</a>
									</td>
									<td><?php echo esc_html($product->get_sku()); ?></td>
									<td><?php echo wp_kses_post(wc_price($product->get_price())); ?></td>
									<td><?php echo $wholesale_price !== '' ? wp_kses_post(wc_price($wholesale_price)) : '-'; ?></td>
									<td>
										<span class="awsds-imported-stock" data-product-id="<?php echo esc_attr($product->get_id()); ?>" style="display: inline-flex; align-items: center; gap: 5px; font-size: 12px; font-weight: 600; color: <?php echo ($stock_status === 'in-stock') ? '#16a34a' : '#dc2626'; ?>;">
											<span style="width: 6px; height: 6px; border-radius: 50%; background: <?php echo ($stock_status === 'in-stock') ? '#16a34a' : '#dc2626'; ?>;"></span>
											<span class="awsds-imported-stock-text"><?php echo esc_html($stock_text); ?><?php if ($stock_qty !== null): ?> (<?php echo esc_html($stock_qty); ?>)<?php endif; ?></span>
										</span>
									</td>
									<td><code style="background: #f1f5f9; padding: 2px 6px; border-radius: 3px; font-size: 11px; color: #475569;"><?php echo esc_html($supplier_product_id); ?></code></td>
									<td>
										<div style="display: flex; gap: 6px; flex-wrap: wrap;">
											<button type="button" class="button button-small awsds-single-update-stock" data-product-id="<?php echo esc_attr($product->get_id()); ?>" data-supplier-product-id="<?php echo esc_attr($supplier_product_id); ?>" style="height: 28px; line-height: 26px; font-size: 12px;">
												<?php echo esc_html__('Update Stock', 'azan-wholesale-reseller'); ?>
											</button>
											<a href="<?php echo esc_url(get_edit_post_link()); ?>" class="button button-small" style="height: 28px; line-height: 26px; font-size: 12px;">
												<?php echo esc_html__('Edit', 'azan-wholesale-reseller'); ?>
											</a>
											<a href="<?php echo esc_url(get_permalink()); ?>" class="button button-small" target="_blank" style="height: 28px; line-height: 26px; font-size: 12px;">
												<?php echo esc_html__('View', 'azan-wholesale-reseller'); ?>
											</a>
										</div>
									</td>
								</tr>
							<?php endwhile; ?>
						</tbody>
					</table>
				</div>

			<?php if ($total_pages > 1): ?>
				<div class="pagination" style="margin-top: 18px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
					<?php if ($paged > 1): ?>
						<a href="<?php echo esc_url(add_query_arg(['page' => $current_page_param, 'paged' => $paged - 1, 'items_per_page' => $per_page])); ?>" class="button">
							<?php echo esc_html__('« Previous', 'azan-wholesale-reseller'); ?>
						</a>
					<?php endif; ?>
					<span style="font-weight: 500; font-size: 13px; color: #475569;">
						<?php
						// translators: %1$d is the current page, %2$d is the total pages
						printf(esc_html__('Page %1$d of %2$d', 'azan-wholesale-reseller'), intval($paged), intval($total_pages)); ?>
					</span>
					<?php if ($paged < $total_pages): ?>
						<a href="<?php echo esc_url(add_query_arg(['page' => $current_page_param, 'paged' => $paged + 1, 'items_per_page' => $per_page])); ?>" class="button">
							<?php echo esc_html__('Next »', 'azan-wholesale-reseller'); ?>
						</a>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php wp_reset_postdata(); ?>
		<?php else: ?>
			<div style="text-align: center; padding: 40px 20px; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; margin-top: 14px;">
				<span class="dashicons dashicons-info" style="font-size: 36px; width: 36px; height: 36px; color: #94a3b8;"></span>
				<p style="font-size: 15px; color: #64748b; margin: 10px 0 0;"><?php echo esc_html__('No imported products found.', 'azan-wholesale-reseller'); ?></p>
			</div>
		<?php endif; ?>
		<!-- Pagination Form -->
		<form id="pagination-form" method="get" action="">
			<input type="hidden" name="page" value="<?php echo esc_attr($current_page_param); ?>">
			<input type="hidden" name="items_per_page" id="hidden-items-per-page"
				value="<?php echo esc_attr($per_page); ?>">
		</form>
	</div>
</div>


