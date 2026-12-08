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

// Include required files
require_once dirname(dirname(__FILE__)) . "/config/config.php";
require_once dirname(dirname(__FILE__)) . "/includes/awsds-import-product.php";

// Ensure data and meta are available
$data = $data ?? ($GLOBALS['awsds_api_data'] ?? []);
$meta = $GLOBALS['awsds_api_meta'] ?? [];
$categories_list = $categories ?? ($GLOBALS['awsds_api_categories'] ?? []);
$brands_list = $brands ?? ($GLOBALS['awsds_api_brands'] ?? []);
$filters = $GLOBALS['awsds_active_filters'] ?? [];

$product_search_name = $filters['product_search_name'] ?? '';
$selected_categories = $filters['selected_categories'] ?? [];
$selected_brands = $filters['selected_brands'] ?? [];
$min_price = $filters['min_price'] ?? '';
$max_price = $filters['max_price'] ?? '';
$sort_by = $filters['sort_by'] ?? '';
$selected_product = $filters['selected_product'] ?? '';
$added_from_date = $filters['added_from_date'] ?? '';
$reference_sku = $filters['reference_sku'] ?? '';
$latest_imported_sku = $filters['latest_imported_sku'] ?? '';
$use_date_wise_api = !empty($filters['use_date_wise_api']);
$api_notice = $GLOBALS['awsds_api_notice'] ?? null;

// Get current page number safely
$current_page = isset($_GET['page_num']) ? max(1, intval($_GET['page_num'])) : 1;
$per_page = isset($per_page) ? $per_page : ($GLOBALS['awsds_per_page'] ?? 28);

// Product import function
awsds_import_products();

// Batch-check which products on this page are already imported in WooCommerce
$imported_lookup = (!empty($data) && is_array($data) && function_exists('awsds_get_imported_products_lookup'))
	? awsds_get_imported_products_lookup($data)
	: ['by_id' => [], 'by_sku' => []];
?>

<div class="awsds_main_area">
	<div class="awsds_body_area awsds_common">
		<h3 id="title"><?php echo esc_html__('Products', 'azan-wholesale-reseller'); ?></h3>

		<?php if (!empty($api_notice) && !empty($api_notice['message'])): ?>
			<div class="notice notice-<?php echo esc_attr($api_notice['type'] ?? 'error'); ?> is-dismissible" style="display: block !important; margin: 10px 0 14px;">
				<p style="display: block !important;"><?php echo esc_html($api_notice['message']); ?></p>
			</div>
		<?php endif; ?>

		<!-- Filter Panel -->
		<?php
		$active_filters_count = 0;
		if (!empty($product_search_name)) $active_filters_count++;
		if (!empty($selected_categories)) $active_filters_count += count($selected_categories);
		if (!empty($selected_brands)) $active_filters_count += count($selected_brands);
		if ($min_price !== '' || $max_price !== '') $active_filters_count++;
		if (!empty($sort_by)) $active_filters_count++;
		$selected_product_param = isset($_GET['selected_product']) ? sanitize_text_field(wp_unslash($_GET['selected_product'])) : '';
		if (!empty($selected_product_param)) $active_filters_count++;
		if ($added_from_date !== '') $active_filters_count++;
		if ($reference_sku !== '') $active_filters_count++;
		$has_active_filters = ($active_filters_count > 0);
		$current_page_param = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : 'awsds-import-product';
		$reset_url = admin_url('admin.php?page=' . $current_page_param);
		$reset_nonce = wp_create_nonce('awsds_import_product_action');
		?>
		<div id="awsds-filter-panel">
			<div id="awsds-filter-panel-header">
				<div class="awsds-filter-header-left">
					<span class="awsds-filter-header-title">
						<span class="dashicons dashicons-filter"></span>
						<?php esc_html_e('Filter Products', 'azan-wholesale-reseller'); ?>
					</span>
					<?php if ($has_active_filters): ?>
						<span class="awsds-filter-active-pill">
							<span class="dashicons dashicons-yes-alt" style="font-size: 13px; width: 13px; height: 13px;"></span>
							<?php
							// translators: %d is the number of active filters.
							echo esc_html(sprintf(esc_html__('%d Active', 'azan-wholesale-reseller'), absint($active_filters_count)));
							?>
							<a href="<?php echo esc_url(add_query_arg('_wpnonce', $reset_nonce, $reset_url)); ?>" class="awsds-filter-quick-reset" title="<?php esc_attr_e('Clear all filters', 'azan-wholesale-reseller'); ?>">&times;</a>
						</span>
					<?php endif; ?>
				</div>

				<div class="awsds-filter-header-right">
					<?php if (isset($meta['total'])): ?>
						<span class="awsds-filter-total-badge">
							<?php
							echo wp_kses(
								sprintf(
									// translators: %s is the formatted total product count.
									esc_html__('Total: %s', 'azan-wholesale-reseller'),
									'<strong>' . esc_html(number_format_i18n(absint($meta['total']))) . '</strong>'
								),
								['strong' => []]
							);
							?>
						</span>
					<?php endif; ?>
					<button type="button" class="awsds-filter-toggle-btn" id="awsds-toggle-filters" title="<?php esc_attr_e('Toggle Filters', 'azan-wholesale-reseller'); ?>">
						<span class="dashicons dashicons-arrow-up-alt2"></span>
						<span class="awsds-toggle-text"><?php esc_html_e('Hide Filters', 'azan-wholesale-reseller'); ?></span>
					</button>
				</div>
			</div>

			<div id="awsds-filter-panel-body">
				<form method="get" action="" id="awsds-filter-form">
					<input type="hidden" name="page" value="<?php echo esc_attr($current_page_param); ?>">
					<input type="hidden" name="page_num" value="1">
					<?php if (isset($per_page)): ?>
						<input type="hidden" name="items_per_page" value="<?php echo esc_attr(intval($per_page)); ?>">
					<?php endif; ?>
					<?php wp_nonce_field('awsds_import_product_action', '_wpnonce', false); ?>

					<div class="awsds-filter-grid">
						<!-- Row 1: Product Name Search (Cols 1-4) -->
						<div class="awsds-filter-col col-search">
							<label for="filter_product_search_name"><?php esc_html_e('Product Name', 'azan-wholesale-reseller'); ?></label>
							<div class="awsds-search-input-wrap">
								<span class="dashicons dashicons-search" style="left: 500px !important;"></span>
								<input type="text" id="filter_product_search_name" name="product_search_name"
									value="<?php echo esc_attr($product_search_name); ?>"
									placeholder="<?php esc_attr_e('Search products by name...', 'azan-wholesale-reseller'); ?>">
							</div>
						</div>

						<!-- Row 1: Categories Multi-Select (Cols 5-8) -->
						<div class="awsds-filter-col col-cat">
							<label for="filter_category_id"><?php esc_html_e('Categories', 'azan-wholesale-reseller'); ?></label>
							<select id="filter_category_id" name="category_id[]" multiple class="awsds-selectwoo" data-placeholder="<?php esc_attr_e('Select categories...', 'azan-wholesale-reseller'); ?>">
								<?php foreach ($categories_list as $cat): ?>
									<option value="<?php echo esc_attr($cat['id']); ?>" <?php selected(in_array($cat['id'], $selected_categories)); ?>>
										<?php echo esc_html($cat['name']); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>

						<!-- Row 1: Brands Multi-Select (Cols 9-12) -->
						<div class="awsds-filter-col col-brand">
							<label for="filter_brand_id"><?php esc_html_e('Brands', 'azan-wholesale-reseller'); ?></label>
							<select id="filter_brand_id" name="brand_id[]" multiple class="awsds-selectwoo" data-placeholder="<?php esc_attr_e('Select brands...', 'azan-wholesale-reseller'); ?>">
								<?php foreach ($brands_list as $brand): ?>
									<option value="<?php echo esc_attr($brand['id']); ?>" <?php selected(in_array($brand['id'], $selected_brands)); ?>>
										<?php echo esc_html($brand['name']); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>

						<!-- Row 2: Price Range (Cols 1-4) -->
						<div class="awsds-filter-col col-price">
							<label><?php esc_html_e('Price Range (MRP)', 'azan-wholesale-reseller'); ?></label>
							<div class="awsds-price-group">
								<input type="number" name="min_price" id="filter_min_price"
									value="<?php echo esc_attr($min_price !== '' ? $min_price : ''); ?>"
									placeholder="<?php esc_attr_e('Min', 'azan-wholesale-reseller'); ?>" min="0" step="any">
								<span class="awsds-price-sep">–</span>
								<input type="number" name="max_price" id="filter_max_price"
									value="<?php echo esc_attr($max_price !== '' ? $max_price : ''); ?>"
									placeholder="<?php esc_attr_e('Max', 'azan-wholesale-reseller'); ?>" min="0" step="any">
							</div>
						</div>

						<!-- Row 2: Added From Date (Cols 5-8) -->
						<div class="awsds-filter-col col-date">
							<label for="filter_added_from_date"><?php esc_html_e('New Products From Date', 'azan-wholesale-reseller'); ?></label>
							<input type="date" id="filter_added_from_date" name="added_from_date"
								value="<?php echo esc_attr($added_from_date); ?>"
								max="<?php echo esc_attr(current_time('Y-m-d')); ?>">
						</div>

						<!-- Row 2: Reference SKU (Cols 9-12) -->
						<div class="awsds-filter-col col-ref-sku">
							<label for="filter_reference_sku" style="display: flex !important; justify-content: space-between; align-items: center; gap: 6px;">
								<span><?php esc_html_e('After Reference SKU', 'azan-wholesale-reseller'); ?></span>
								<?php if ($latest_imported_sku !== ''): ?>
									<button type="button" class="awsds-use-last-sku-btn"
										onclick="var el=document.getElementById('filter_reference_sku');if(el){el.value='<?php echo esc_js($latest_imported_sku); ?>';el.focus();}"
										title="<?php
										echo esc_attr(sprintf(
											// translators: %s is the last imported SKU.
											__('Click to fill last imported SKU (%s)', 'azan-wholesale-reseller'),
											$latest_imported_sku
										));
										?>">
										<?php esc_html_e('Use Last SKU', 'azan-wholesale-reseller'); ?>
									</button>
								<?php endif; ?>
							</label>
							<input type="text" id="filter_reference_sku" name="reference_sku"
								value="<?php echo esc_attr($reference_sku); ?>"
								placeholder="<?php
								if ($latest_imported_sku !== '') {
									echo esc_attr(sprintf(
										// translators: %s is an example SKU value.
										__('e.g. %s', 'azan-wholesale-reseller'),
										$latest_imported_sku
									));
								} else {
									echo esc_attr__('Enter reference SKU...', 'azan-wholesale-reseller');
								}
								?>">
						</div>

						<!-- Row 3: Sort By (Cols 1-4) -->
						<div class="awsds-filter-col col-sort">
							<label for="filter_sort_by"><?php esc_html_e('Sort By', 'azan-wholesale-reseller'); ?></label>
							<select id="filter_sort_by" name="sort_by" class="awsds-filter-select">
								<option value=""><?php esc_html_e('Default Sorting', 'azan-wholesale-reseller'); ?></option>
								<option value="price_low" <?php selected($sort_by, 'price_low'); ?>><?php esc_html_e('Price: Low to High', 'azan-wholesale-reseller'); ?></option>
								<option value="price_high" <?php selected($sort_by, 'price_high'); ?>><?php esc_html_e('Price: High to Low', 'azan-wholesale-reseller'); ?></option>
								<option value="latest" <?php selected($sort_by, 'latest'); ?>><?php esc_html_e('Newest', 'azan-wholesale-reseller'); ?></option>
								<option value="oldest" <?php selected($sort_by, 'oldest'); ?>><?php esc_html_e('Oldest', 'azan-wholesale-reseller'); ?></option>
							</select>
						</div>

						<!-- Row 3: Product Status (Cols 5-8) -->
						<div class="awsds-filter-col col-status">
							<label for="filter_selected_product"><?php esc_html_e('Product Status', 'azan-wholesale-reseller'); ?></label>
							<?php $curr_sp = isset($_GET['selected_product']) ? sanitize_text_field($_GET['selected_product']) : ''; ?>
							<select id="filter_selected_product" name="selected_product" class="awsds-filter-select" <?php disabled($use_date_wise_api); ?> title="<?php echo $use_date_wise_api ? esc_attr__('Not used when Date / Reference SKU filter is active', 'azan-wholesale-reseller') : ''; ?>">
								<option value="" <?php selected($curr_sp, ''); ?>><?php esc_html_e('Default (Configured)', 'azan-wholesale-reseller'); ?></option>
								<option value="0" <?php selected($curr_sp, '0'); ?>><?php esc_html_e('Unselected Only (0)', 'azan-wholesale-reseller'); ?></option>
								<option value="1" <?php selected($curr_sp, '1'); ?>><?php esc_html_e('Selected Only (1)', 'azan-wholesale-reseller'); ?></option>
							</select>
						</div>

						<!-- Row 3: Action Buttons (Cols 9-12, right-aligned) -->
						<div class="awsds-filter-col col-actions">
							<label class="awsds-filter-actions-label" style="visibility: hidden; user-select: none;" aria-hidden="true">&nbsp;</label>
							<div class="awsds-filter-actions">
								<button type="submit" class="button button-primary awsds-btn-filter" id="awsds-filter-submit-btn">
									<span class="dashicons dashicons-filter"></span>
									<?php esc_html_e('Filter', 'azan-wholesale-reseller'); ?>
								</button>

								<?php if ($has_active_filters): ?>
									<a href="<?php echo esc_url($reset_url); ?>" class="button awsds-btn-reset" title="<?php esc_attr_e('Clear all active filters', 'azan-wholesale-reseller'); ?>">
										<span class="dashicons dashicons-image-rotate"></span>
										<?php esc_html_e('Reset', 'azan-wholesale-reseller'); ?>
									</a>
								<?php endif; ?>
							</div>
						</div>
					</div>
				</form>
			</div>
		</div>

		<form method="post" action="" id="awsds-products-bulk-form">
			<?php wp_nonce_field('awsds_bulk_actions', 'awsds_nonce'); ?>

			<div class="bulk-actions" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
				<div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
					<label class="awsds-select-all-label">
						<input type="checkbox" id="select-all">
						<span class="awsds-select-all-text"><?php echo esc_html__('Select All', 'azan-wholesale-reseller'); ?></span>
					</label>
					<button type="submit" class="button button-primary import-button" name="apply_bulk_action" id="awsds-bulk-import-btn" style="height: 32px; min-height: 32px; line-height: 30px; font-weight: 600; font-size: 13px; padding: 0 16px;">
						<span class="dashicons dashicons-download" style="font-size: 15px; width: 15px; height: 15px; vertical-align: middle; margin-bottom: 10px;"></span>
						<?php echo esc_html__('Import Selected', 'azan-wholesale-reseller'); ?> (<span class="awsds-import-count">0</span>)
					</button>
					<span id="awsds-selected-badge" class="awsds-selected-badge" style="display: none;">
						<span class="awsds-import-count">0</span> <?php echo esc_html__('selected', 'azan-wholesale-reseller'); ?>
						<button type="button" id="awsds-clear-selection-btn" style="background: none; border: none; color: #b32d2e; margin-left: 6px; cursor: pointer; padding: 0; font-size: 11px; text-decoration: underline; font-weight: 600;" title="<?php esc_attr_e('Clear all selected products across pages', 'azan-wholesale-reseller'); ?>">
							(<?php echo esc_html__('Clear', 'azan-wholesale-reseller'); ?>)
						</button>
					</span>
				</div>
				<!-- Toggle Button -->
				<button id="toggle-options" type="button"
					style="background: #fff; color: #2271b1; border: 1px solid #2271b1; height: 32px; min-height: 32px; line-height: 30px; padding: 0 12px; cursor: pointer; border-radius: 4px; font-weight: 600; font-size: 13px; display: inline-flex; align-items: center; gap: 4px;">
					Screen Options ▲
				</button>
			</div>

			<!-- Options Container -->
			<div id="options-container"
				style="display: none; max-height: 0; overflow: hidden; transition: opacity 0.3s ease, max-height 0.3s ease; background: #f9f9f9; padding: 15px; border: 1px solid #ddd; border-radius: 5px; margin-top: 10px; margin-bottom: 14px;">
				<h4 style="margin: 0 0 10px 0; font-size: 13px; color: #1d2327;"><?php esc_html_e('Pagination Settings', 'azan-wholesale-reseller'); ?></h4>
				<div style="display: flex; align-items: center; gap: 10px;">
					<label for="items_per_page" style="font-size: 13px; font-weight: 500;"><?php esc_html_e('Number of items per page:', 'azan-wholesale-reseller'); ?></label>
					<input type="number" id="items_per_page" name="items_per_page"
						value="<?php echo esc_attr($per_page); ?>" style="width: 80px; height: 30px; line-height: 28px; padding: 0 8px;" min="1" max="300">
					<button type="button" id="apply-items-per-page" class="button"
						style="background-color: #2271b1; color: #fff; border-color: #2271b1; height: 30px; line-height: 28px; padding: 0 12px; cursor: pointer; border-radius: 3px; font-size: 12px;">
						<?php esc_html_e('Apply', 'azan-wholesale-reseller'); ?>
					</button>
				</div>
			</div>

			<!-- Products Cards Grid -->
			<div class="awsds-products-grid" id="awsds-products-grid">
				<?php if (!empty($data)): ?>
					<?php foreach ($data as $product): ?>
						<?php if (isset($product['id'], $product['name'])): ?>
							<?php
							$wholesale = floatval($product['wholesale_price'] ?? 0);
							$mrp = floatval($product['mrp_price'] ?? 0);
							$discount_percent = ($mrp > $wholesale && $mrp > 0) ? round((($mrp - $wholesale) / $mrp) * 100) : 0;
							$formatted_wholesale = (floor($wholesale) == $wholesale) ? number_format($wholesale) : number_format($wholesale, 2);
							$formatted_mrp = (floor($mrp) == $mrp) ? number_format($mrp) : number_format($mrp, 2);
							$stock = intval($product['stock'] ?? 0);
							$is_in_stock = ($stock > 0);

							$brand_name = !empty($product['product_brands']) ? trim(explode(',', $product['product_brands'])[0]) : '';
							$cat_name = !empty($product['product_categories']) ? trim(explode(',', $product['product_categories'])[0]) : '';

							$image_url = '';
							if (!empty($product['pictures']) && is_array($product['pictures'])) {
								$image_url = !empty($product['pictures'][0]) ? $product['pictures'][0] : (!empty($product['pictures'][1]) ? $product['pictures'][1] : '');
							} elseif (!empty($product['pictures']) && is_string($product['pictures'])) {
								$image_url = $product['pictures'];
							}
							if (empty($image_url)) {
								$image_url = plugins_url('assets/images/dummy-product.png', dirname(__FILE__));
							}
							$fallback_image = plugins_url('assets/images/dummy-product.png', dirname(__FILE__));
							$p_id_str = (string) $product['id'];
							$p_sku_str = !empty($product['sku']) ? (string) $product['sku'] : '';
							$imported_wc_id = $imported_lookup['by_id'][$p_id_str] ?? ($p_sku_str !== '' ? ($imported_lookup['by_sku'][$p_sku_str] ?? 0) : 0);
							$is_imported = ($imported_wc_id > 0);
							$product_for_json = $product;
							$product_for_json['is_imported'] = $is_imported;
							?>
							<div class="awsds-product-card<?php echo $is_imported ? ' is-imported' : ''; ?>" id="awsds-card-<?php echo esc_attr($product['id']); ?>" data-product-id="<?php echo esc_attr($product['id']); ?>">
								<!-- Card Image Wrap with Imported Tag & Quick View Pill -->
								<div class="awsds-card-image-wrap">
									<?php if ($is_imported): ?>
										<span class="awsds-imported-badge" title="<?php
										echo esc_attr(sprintf(
											// translators: %d is the imported WooCommerce product ID.
											__('Already imported in WooCommerce (ID #%d)', 'azan-wholesale-reseller'),
											absint($imported_wc_id)
										));
										?>">
											<span class="dashicons dashicons-yes-alt"></span>
											<?php esc_html_e('Imported', 'azan-wholesale-reseller'); ?>
										</span>
									<?php endif; ?>
									<img src="<?php echo esc_url($image_url); ?>"
										alt="<?php echo esc_attr($product['name']); ?>"
										loading="lazy"
										onerror="this.onerror=null;this.src='<?php echo esc_url($fallback_image); ?>';">
									<button type="button" class="awsds-quick-view-btn" data-product-id="<?php echo esc_attr($product['id']); ?>" title="<?php esc_attr_e('Quick view product', 'azan-wholesale-reseller'); ?>">
										<span class="dashicons dashicons-visibility"></span>
										<?php esc_html_e('Quick view', 'azan-wholesale-reseller'); ?>
									</button>
								</div>

								<!-- Card Body -->
								<div class="awsds-card-body">
									<!-- Pills Row -->
									<div class="awsds-card-pills">
										<?php if (!empty($brand_name)): ?>
											<span class="awsds-pill awsds-pill-brand"><?php echo esc_html($brand_name); ?></span>
										<?php endif; ?>
										<?php if (!empty($cat_name)): ?>
											<span class="awsds-pill awsds-pill-cat"><?php echo esc_html($cat_name); ?></span>
										<?php endif; ?>
									</div>

									<!-- Product Title -->
									<h4 class="awsds-card-title" title="<?php echo esc_attr($product['name']); ?>">
										<?php echo esc_html($product['name']); ?>
									</h4>

									<!-- SKU & ID -->
									<div class="awsds-card-meta">
										<?php if (!empty($product['sku'])): ?>
											<span>SKU <?php echo esc_html($product['sku']); ?></span>
										<?php endif; ?>
										<span>ID <?php echo esc_html($product['id']); ?></span>
									</div>

									<!-- Stock Status -->
									<div class="awsds-card-stock <?php echo $is_in_stock ? 'in-stock' : 'out-of-stock'; ?>">
										<span class="awsds-stock-dot"></span>
										<span><?php echo $is_in_stock ? esc_html__('In stock', 'azan-wholesale-reseller') : esc_html__('Out of stock', 'azan-wholesale-reseller'); ?></span>
									</div>

									<!-- Price Row -->
									<div class="awsds-card-price-row">
										<span class="awsds-price-wholesale">BDT <?php echo esc_html($formatted_wholesale); ?></span>
										<?php if ($mrp > $wholesale): ?>
											<span class="awsds-price-mrp">BDT <?php echo esc_html($formatted_mrp); ?></span>
											<?php if ($discount_percent > 0): ?>
												<span class="awsds-price-discount"><?php echo esc_html($discount_percent); ?>% off</span>
											<?php endif; ?>
										<?php endif; ?>
									</div>
								</div>

								<!-- Card Footer: Checkbox & Hidden Inputs -->
								<div class="awsds-card-footer">
									<label class="awsds-card-checkbox-label">
										<input type="checkbox" class="row-checkbox" name="selected_products[]" value="<?php echo esc_attr($product['id']); ?>">
										<span class="awsds-checkbox-custom"></span>
										<span class="awsds-checkbox-text"><?php esc_html_e('Select to import', 'azan-wholesale-reseller'); ?></span>
									</label>
									<input type="hidden" name="supplier[<?php echo esc_attr($product['id']); ?>]" value="<?php echo esc_attr(AWSDS_DEFAULT_SUPPLIER); ?>">
									<input type="hidden" name="supplier_product_id[<?php echo esc_attr($product['id']); ?>]" value="<?php echo esc_attr($product['id']); ?>">
								</div>

								<!-- Embedded Product JSON for instant Quick View -->
								<script type="application/json" class="awsds-product-json" id="awsds-product-json-<?php echo esc_attr($product['id']); ?>"><?php echo wp_json_encode($product_for_json); ?></script>
							</div>
						<?php endif; ?>
					<?php endforeach; ?>
				<?php else: ?>
					<div class="awsds-no-products" style="grid-column: 1 / -1; text-align: center; padding: 40px 20px; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px;">
						<span class="dashicons dashicons-warning" style="font-size: 36px; width: 36px; height: 36px; color: #94a3b8;"></span>
						<p style="font-size: 15px; color: #64748b; margin: 10px 0 0;"><?php echo esc_html__('No products found matching your filter criteria.', 'azan-wholesale-reseller'); ?></p>
					</div>
				<?php endif; ?>
			</div>

			<?php if (!empty($data)): ?>
				<div class="bulk-actions-bottom" style="display: flex; align-items: center; justify-content: flex-start; margin-top: 20px; padding: 10px 14px; background: #f6f7f7; border: 1px solid #c3c4c7; border-radius: 4px;">
					<button type="submit" class="button button-primary" name="apply_bulk_action" style="height: 32px; min-height: 32px; line-height: 30px; font-weight: 600; font-size: 13px; padding: 0 16px;">
						<span class="dashicons dashicons-download" style="font-size: 15px; width: 15px; height: 15px; vertical-align: middle; margin-bottom: 10px;"></span>
						<?php echo esc_html__('Import Selected', 'azan-wholesale-reseller'); ?> (<span class="awsds-import-count">0</span>)
					</button>
				</div>
			<?php endif; ?>
		</form>
		<form id="pagination-form" method="get" action="">
			<input type="hidden" name="page"
				value="<?php echo esc_attr($current_page_param); ?>">
			<input type="hidden" name="items_per_page" id="hidden-items-per-page"
				value="<?php echo esc_attr(intval($per_page)); ?>">
			<?php if (!empty($product_search_name)): ?>
				<input type="hidden" name="product_search_name" value="<?php echo esc_attr($product_search_name); ?>">
			<?php endif; ?>
			<?php foreach ($selected_categories as $cat_id): ?>
				<input type="hidden" name="category_id[]" value="<?php echo esc_attr($cat_id); ?>">
			<?php endforeach; ?>
			<?php foreach ($selected_brands as $b_id): ?>
				<input type="hidden" name="brand_id[]" value="<?php echo esc_attr($b_id); ?>">
			<?php endforeach; ?>
			<?php if ($min_price !== ''): ?>
				<input type="hidden" name="min_price" value="<?php echo esc_attr($min_price); ?>">
			<?php endif; ?>
			<?php if ($max_price !== ''): ?>
				<input type="hidden" name="max_price" value="<?php echo esc_attr($max_price); ?>">
			<?php endif; ?>
			<?php if (!empty($sort_by)): ?>
				<input type="hidden" name="sort_by" value="<?php echo esc_attr($sort_by); ?>">
			<?php endif; ?>
			<?php if (!empty($selected_product_param)): ?>
				<input type="hidden" name="selected_product" value="<?php echo esc_attr($selected_product_param); ?>">
			<?php endif; ?>
			<?php if ($added_from_date !== ''): ?>
				<input type="hidden" name="added_from_date" value="<?php echo esc_attr($added_from_date); ?>">
			<?php endif; ?>
			<?php if ($reference_sku !== ''): ?>
				<input type="hidden" name="reference_sku" value="<?php echo esc_attr($reference_sku); ?>">
			<?php endif; ?>
			<?php wp_nonce_field('awsds_import_product_action', '_wpnonce', false); ?>
		</form>
		<!-- Pagination -->
		<div class="pagination" style="margin-top: 15px; display: flex; align-items: center; gap: 10px;">
			<?php
			$total_pages = $meta['last_page'] ?? null;
			$prev_page = max(1, $current_page - 1);
			$next_page = $current_page + 1;
			$nonce = wp_create_nonce('awsds_import_product_action');
			?>
			<?php if ($current_page > 1): ?>
				<a href="<?php echo esc_url(add_query_arg(['page_num' => $prev_page, 'items_per_page' => $per_page, '_wpnonce' => $nonce])); ?>" class="button">
					<?php echo esc_html__('« Previous', 'azan-wholesale-reseller'); ?>
				</a>
			<?php endif; ?>

			<span style="font-weight: 500;">
				<?php
				echo esc_html__('Page', 'azan-wholesale-reseller') . ' ' . esc_html($current_page);
				if ($total_pages) {
					echo ' ' . esc_html__('of', 'azan-wholesale-reseller') . ' ' . esc_html($total_pages);
				}
				?>
			</span>

			<?php if (!$total_pages || $current_page < $total_pages): ?>
				<a href="<?php echo esc_url(add_query_arg(['page_num' => $next_page, 'items_per_page' => $per_page, '_wpnonce' => $nonce])); ?>" class="button">
					<?php echo esc_html__('Next »', 'azan-wholesale-reseller'); ?>
				</a>
			<?php endif; ?>
		</div>
	</div>

	<!-- Quick View Modal Popup -->
	<div id="awsds-quick-view-modal" class="awsds-modal-backdrop" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="awsds-modal-title">
		<div class="awsds-modal-dialog">
			<button type="button" class="awsds-modal-close" id="awsds-modal-close-btn" aria-label="<?php esc_attr_e('Close quick view', 'azan-wholesale-reseller'); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
			<div class="awsds-modal-content">
				<!-- Top Section: 2 Columns (Gallery + Primary Details) -->
				<div class="awsds-modal-top">
					<!-- Left: Gallery -->
					<div class="awsds-modal-gallery">
						<div class="awsds-modal-main-image-wrap">
							<img id="awsds-modal-main-img" src="" alt="" />
						</div>
						<div class="awsds-modal-thumbnails" id="awsds-modal-thumbnails">
							<!-- Dynamic thumbnail items inserted via JS -->
						</div>
					</div>

					<!-- Right: Product Details -->
					<div class="awsds-modal-info">
						<div class="awsds-modal-badges" id="awsds-modal-badges">
							<!-- Brand & Category pills -->
						</div>
						<h2 class="awsds-modal-title" id="awsds-modal-title"></h2>
						<div class="awsds-modal-meta" id="awsds-modal-meta">
							<!-- SKU & Supplier Product ID -->
						</div>

						<!-- Pricing Cards Box (3 columns) -->
						<div class="awsds-modal-pricing-box">
							<div class="awsds-modal-pricing-col">
								<span class="awsds-modal-price-label"><?php esc_html_e('Wholesale Price', 'azan-wholesale-reseller'); ?></span>
								<span class="awsds-modal-price-value" id="awsds-modal-wholesale-price"></span>
							</div>
							<div class="awsds-modal-pricing-col">
								<span class="awsds-modal-price-label"><?php esc_html_e('Retail (MRP)', 'azan-wholesale-reseller'); ?></span>
								<span class="awsds-modal-price-value strike" id="awsds-modal-mrp-price"></span>
							</div>
							<div class="awsds-modal-pricing-col">
								<span class="awsds-modal-price-label"><?php esc_html_e('Profit / Discount', 'azan-wholesale-reseller'); ?></span>
								<span class="awsds-modal-discount-badge" id="awsds-modal-discount"></span>
							</div>
						</div>

						<!-- Stock Status -->
						<div class="awsds-modal-stock" id="awsds-modal-stock">
							<span class="awsds-stock-dot"></span>
							<span id="awsds-modal-stock-text"></span>
						</div>

						<!-- Modal Action: Select for Import -->
						<div class="awsds-modal-action-row">
							<button type="button" class="button button-primary" id="awsds-modal-toggle-select-btn">
								<span class="dashicons dashicons-yes-alt" style="margin-bottom: 10px;"></span>
								<span id="awsds-modal-select-btn-text"><?php esc_html_e('Select to Import', 'azan-wholesale-reseller'); ?></span>
							</button>
						</div>
					</div>
				</div>

				<!-- Bottom Section: Tabs (Overview & Full Details) -->
				<div class="awsds-modal-tabs-wrap">
					<div class="awsds-modal-tabs-nav" role="tablist">
						<button type="button" class="awsds-modal-tab-btn active" data-tab="overview" role="tab" aria-selected="true">
							<?php esc_html_e('Overview', 'azan-wholesale-reseller'); ?>
						</button>
						<button type="button" class="awsds-modal-tab-btn" data-tab="details" role="tab" aria-selected="false">
							<?php esc_html_e('Full Details', 'azan-wholesale-reseller'); ?>
						</button>
					</div>
					<div class="awsds-modal-tab-content active" id="awsds-tab-overview" role="tabpanel">
						<div class="awsds-modal-description" id="awsds-modal-overview-text"></div>
					</div>
					<div class="awsds-modal-tab-content" id="awsds-tab-details" role="tabpanel">
						<table class="awsds-modal-details-table">
							<tbody id="awsds-modal-details-rows">
								<!-- Populated via JS -->
							</tbody>
						</table>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>



