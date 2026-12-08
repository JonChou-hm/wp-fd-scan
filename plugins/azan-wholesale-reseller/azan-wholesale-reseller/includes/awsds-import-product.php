<?php
if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

function awsds_import_products()
{
	// Initialize at the start with other counters
	$imported_count = 0;
	$duplicate_count = 0;
	$restored_count = 0;
	$updated_count = 0;
	// Check if the import action is triggered
	if (isset($_POST['apply_bulk_action'])) {
		// Clear various caches before import
		if (function_exists('wc_cache_helper')) {
			wc_cache_helper()->get_transient_version('product');
		}
		delete_transient('wc_products_onsale');
		wp_cache_delete('product-transient-version', 'transient');

		// Check if WooCommerce is active
		if (!class_exists('WooCommerce')) {
			return;
		}

		check_admin_referer('awsds_bulk_actions', 'awsds_nonce');

		if (empty($_POST['selected_products']) || !is_array($_POST['selected_products'])) {
			// Display an error message if no products are selected
			echo '<div class="notice notice-error is-dismissible" style="display: block !important;"><p style="display: block !important;">' .
				sprintf(esc_html__('Select at least one product to import.', 'azan-wholesale-reseller')) .
				'</p></div>';

			return;
		}

		global $wpdb;

		// Initialize counters
		$updated_products = array();
		$duplicate_products = array();
		$restored_products = array();

		$api_products = array();
		if (!empty($GLOBALS['awsds_api_data']) && is_array($GLOBALS['awsds_api_data'])) {
			foreach ($GLOBALS['awsds_api_data'] as $product) {
				$api_products[$product['id']] = $product;
			}
		}

		// Merge cross-page products sent via selected_products_data
		if (!empty($_POST['selected_products_data']) && is_array($_POST['selected_products_data'])) {
			foreach (wp_unslash($_POST['selected_products_data']) as $p_id => $p_json) {
				if (!isset($api_products[$p_id])) {
					$decoded = json_decode($p_json, true);
					if (!empty($decoded) && is_array($decoded) && isset($decoded['id'])) {
						$api_products[$p_id] = $decoded;
					}
				}
			}
		}

		// Process products in batches
		$batch_size = 50; // Process 50 products at a time
		$selected_products = isset($_POST['selected_products']) ? array_map('intval', wp_unslash($_POST['selected_products'])) : array();
		$total_batches = ceil(count($selected_products) / $batch_size);

		for ($batch = 0; $batch < $total_batches; $batch++) {
			$batch_products = array_slice($selected_products, $batch * $batch_size, $batch_size);

			foreach ($batch_products as $product_id) {
				if (isset($api_products[$product_id])) {
					$product = $api_products[$product_id];
					$product_name = sanitize_text_field($product['name']);
					$product_sku = sanitize_text_field($product['sku'] ?? '');

					// Check if the product already exists
					$existing_product_id = $wpdb->get_var($wpdb->prepare(
						"SELECT ID FROM {$wpdb->prefix}posts WHERE post_title = %s AND post_type = 'product' LIMIT 1",
						$product_name
					));

					// Check if SKU exists and is valid
					if (empty($product_sku)) {
						continue;
					}

					// Direct database check for SKU
					$existing_sku_product_id = $wpdb->get_var($wpdb->prepare(
						"SELECT post_id
						FROM {$wpdb->postmeta}
						WHERE meta_key = '_sku'
						AND meta_value = %s",
						$product_sku
					));

					// If direct query fails, try WooCommerce function
					if (!$existing_sku_product_id) {
						$existing_sku_product_id = wc_get_product_id_by_sku($product_sku);
					}
					// If direct query and WC function both fail, continue to the next product
					if ($existing_sku_product_id) {
						// Update the product with matching SKU
						$current_stock = get_post_meta($existing_sku_product_id, '_stock', true);
						$current_price = get_post_meta($existing_sku_product_id, '_price', true);
						$current_mrp = get_post_meta($existing_sku_product_id, '_regular_price', true);	
                        $current_wholesale = get_post_meta($existing_sku_product_id, 'wholesale_price', true);
						$current_supplier = get_post_meta($existing_sku_product_id, 'supplier', true);
						$current_manage_stock = get_post_meta($existing_sku_product_id, '_manage_stock', true);

						// Convert values to floats
						$stock = floatval($product['stock']);
						$wholesale_price = floatval($product['wholesale_price']);

						// Determine the price to set
						$price_to_set = null;
						if (!empty($product['product_reseller_price'])) {
							$price_to_set = floatval($product['product_reseller_price']);
						} elseif (!empty($product['mrp_price'])) {
							$price_to_set = floatval($product['mrp_price']);
						}

						$values_updated = false;
						$updated_values = array();

						// Update stock if different
						if ($current_stock != $stock) {
							update_post_meta($existing_sku_product_id, '_stock', $stock);
							update_post_meta($existing_sku_product_id, '_stock_status', $stock > 0 ? 'instock' : 'outofstock');
							$updated_values[] = sprintf('Stock: %s → %s', $current_stock, $stock);
							$values_updated = true;
						}

						// Update price if it's different
						if ($current_price !== null && $current_price != $price_to_set) {
							update_post_meta($existing_sku_product_id, '_price', $price_to_set);
							$updated_values[] = sprintf('Price: %s → %s', $current_price, $price_to_set);
							$values_updated = true;
						}
						if ($price_to_set !== null && $current_mrp != $price_to_set) {
							update_post_meta($existing_sku_product_id, '_regular_price', $price_to_set);
							$updated_values[] = sprintf('Price: %s → %s', $current_mrp, $price_to_set);
							$values_updated = true;
						}
						if ($current_wholesale != $wholesale_price) {
							update_post_meta($existing_sku_product_id, 'wholesale_price', $wholesale_price);
							$updated_values[] = sprintf('Wholesale: %s → %s', $current_wholesale, $wholesale_price);
							$values_updated = true;
						}
						if ($current_supplier != AWSDS_DEFAULT_SUPPLIER) {
							update_post_meta($existing_sku_product_id, 'supplier', AWSDS_DEFAULT_SUPPLIER);
							$updated_values[] = sprintf('Supplier: %s → %s', $current_supplier, AWSDS_DEFAULT_SUPPLIER);
							$values_updated = true;
						}
						if (!get_post_meta($existing_sku_product_id, 'supplier_product_id', true)) {
							update_post_meta($existing_sku_product_id, 'supplier_product_id', sanitize_text_field((string) $product_id));
						}
						if ($current_manage_stock == '' || $current_manage_stock === null) {
							update_post_meta($existing_sku_product_id, '_manage_stock', 'yes');
							$values_updated = true;
						}

						if ($values_updated) {
							$updated_count++;
							$updated_products[$product_name] = $updated_values;
						} else {
							$duplicate_count++;
							$duplicate_products[] = $product_name;
						}
						continue;
					}

					// Original code for creating new product if no SKU match found
					if ($existing_product_id) {
						$product_status = get_post_status($existing_product_id);

						if ($product_status === 'trash') {
							// Restore the product
							wp_update_post([
								'ID' => $existing_product_id,
								'post_status' => 'publish'
							]);

							$restored_count++;
							$restored_products[] = $product_name;
						} else {
							// Check and update if API values are different
							$current_stock = get_post_meta($existing_product_id, '_stock', true);
							$current_manage_stock = get_post_meta($existing_product_id, '_manage_stock', true);
							$current_price = get_post_meta($existing_product_id, '_price', true);
							$current_mrp = get_post_meta($existing_product_id, '_regular_price', true);
							$current_wholesale = get_post_meta($existing_product_id, 'wholesale_price', true);
							$current_supplier = get_post_meta($existing_product_id, 'supplier', true);

							// Convert values to floats
							$stock = floatval($product['stock']);
							$mrp_price = floatval($product['mrp_price']);
							$wholesale_price = floatval($product['wholesale_price']);

							// Update only if values are different
							$values_updated = false;
							$updated_values = array(); // Reset for each product

							if ($current_stock != $stock) {
								update_post_meta($existing_product_id, '_stock', $stock);
								update_post_meta($existing_product_id, '_stock_status', $stock > 0 ? 'instock' : 'outofstock');
								$updated_values[] = sprintf('Stock: %s → %s', $current_stock, $stock);
								$values_updated = true;
							}
							if ($current_price !== null && $current_price != $mrp_price) {
								update_post_meta($existing_product_id, '_price', $mrp_price);
								$updated_values[] = sprintf('Price: %s → %s', $current_price, $mrp_price);
								$values_updated = true;
							}
							if ($current_mrp != $mrp_price) {
								update_post_meta($existing_product_id, '_regular_price', $mrp_price);
								$updated_values[] = sprintf('MRP: %s → %s', $current_mrp, $mrp_price);
								$values_updated = true;
							}
							if ($current_wholesale != $wholesale_price) {
								update_post_meta($existing_product_id, 'wholesale_price', $wholesale_price);
								$updated_values[] = sprintf('Wholesale: %s → %s', $current_wholesale, $wholesale_price);
								$values_updated = true;
							}
							if ($current_supplier != AWSDS_DEFAULT_SUPPLIER) {
								update_post_meta($existing_product_id, 'supplier', AWSDS_DEFAULT_SUPPLIER);
								$updated_values[] = sprintf('Supplier: %s → %s', $current_supplier, AWSDS_DEFAULT_SUPPLIER);
								$values_updated = true;
							}
							if (!get_post_meta($existing_product_id, 'supplier_product_id', true)) {
								update_post_meta($existing_product_id, 'supplier_product_id', sanitize_text_field((string) $product_id));
							}
							if ($current_manage_stock == '' || $current_manage_stock === null) {
								update_post_meta($existing_product_id, '_manage_stock', 'yes');
								$values_updated = true;
							}
							if ($values_updated) {
								$updated_count++;
								$updated_products[$product_name] = $updated_values;
							} else {
								$duplicate_count++;
								$duplicate_products[] = $product_name;
							}
						}
						continue;
					}

					// Extract product data
					$product_slug = sanitize_title($product['slug'] ?? ($product['name'] ?? ''));
					$wholesale_price = floatval($product['wholesale_price']);
					$stock = floatval($product['stock']);

					// Determine the price to set
					$price_to_set = null;
					if (!empty($product['product_reseller_price'])) {
						$price_to_set = floatval($product['product_reseller_price']);
					} elseif (!empty($product['mrp_price'])) {
						$price_to_set = floatval($product['mrp_price']);
					}

					// Handle both array and string formats for product images
					$product_image = '';
					if (isset($product['pictures'])) {
						if (is_array($product['pictures'])) {
							// Assign first image, fallback to second
							if (!empty($product['pictures'][0])) {
								$product_image = esc_url_raw($product['pictures'][0]);
							} elseif (!empty($product['pictures'][1])) {
								$product_image = esc_url_raw($product['pictures'][1]);
							}
						} elseif (is_string($product['pictures']) && !empty($product['pictures'])) {
							$product_image = esc_url_raw($product['pictures']);
						}
					}

					$supplier = sanitize_text_field($_POST['supplier'][$product_id] ?? AWSDS_DEFAULT_SUPPLIER);
					$supplier_product_id = sanitize_text_field($_POST['supplier_product_id'][$product_id] ?? $product_id);

					$post_data = [
						'post_title' => $product_name,
						'post_name' => $product_slug,
						'post_content' => '',
						'post_status' => 'publish',
						'post_type' => 'product',
						'post_author' => get_current_user_id(),
						'post_excerpt' => ''
					];

					$post_id = wp_insert_post($post_data);

					if ($post_id) {
						if ($price_to_set !== null) {
							update_post_meta($post_id, '_regular_price', $price_to_set);
						}
						update_post_meta($post_id, '_price', $price_to_set);
						update_post_meta($post_id, 'wholesale_price', $wholesale_price);
						update_post_meta($post_id, '_stock', $stock);
						update_post_meta($post_id, '_manage_stock', 'yes');
						update_post_meta($post_id, '_sku', sanitize_text_field($product_sku));
						update_post_meta($post_id, '_visibility', 'visible');

						wp_set_object_terms($post_id, 'simple', 'product_type');
						wp_set_object_terms($post_id, 'Imported', 'product_cat');

						update_post_meta($post_id, 'supplier', $supplier);
						update_post_meta($post_id, 'supplier_product_id', $supplier_product_id);

						if (!empty($product_image)) {
							awsds_download_and_set_product_image($post_id, $product_image);
						}

						$imported_count++;
					}
				}
			}

			// Clear memory after each batch
			if (function_exists('wc_cache_helper')) {
				wc_cache_helper()->get_transient_version('product', true);
			}
		}

		// Display Messages
		if ($imported_count > 0) {
			echo '<div class="notice notice-success is-dismissible" style="display: block !important;"><p style="display: block !important;">' .
				wp_kses_post(sprintf(
					// translators: %d is the number of products imported.
					esc_html__('%d products have been imported successfully.', 'azan-wholesale-reseller'),
					intval($imported_count)
				)) .
				'</p></div>';
		}

		if ($restored_count > 0) {
			echo '<div class="notice notice-info is-dismissible" style="display: block !important;"><p style="display: block !important;">' .
				wp_kses_post(sprintf(
					// translators: %1$d is the number of products restored, %2$s is their formatted names.
					__('%1$d products were <strong>restored</strong> from the trash: %2$s', 'azan-wholesale-reseller'),
					intval($restored_count),
					wp_kses_post(implode(', ', array_map(function ($product) {
						return '<strong>' . esc_html($product) . '</strong>';
					}, $restored_products)))
				)) .
				'</p></div>';
		}

		if ($duplicate_count > 0) {
			echo '<div class="notice notice-warning is-dismissible" style="display: block !important;"><p style="display: block !important;">' .
				wp_kses_post(sprintf(
					// translators: %1$d is the number of duplicate products, %2$s is their formatted names.
					esc_html__('%1$d products were skipped because they already exist: %2$s', 'azan-wholesale-reseller'),
					intval($duplicate_count),
					esc_html(implode(', ', $duplicate_products))
				)) .
				'</p></div>';
		}

		if ($imported_count === 0 && $restored_count === 0 && $duplicate_count === 0 && $updated_count === 0) {
			echo '<div class="notice notice-error is-dismissible" style="display: block !important;"><p style="display: block !important;">' .
				esc_html__('No products were imported.', 'azan-wholesale-reseller') .
				'</p></div>';
		}
		// Update the display message
		if ($updated_count > 0) {
			echo '<div class="notice notice-warning is-dismissible" style="display: block !important;"><p style="display: block !important;">' .
				wp_kses_post(sprintf(
					// translators: %d is the number of products updated.
					esc_html__('%d products were updated with new values:', 'azan-wholesale-reseller'),
					intval($updated_count)
				)) . '<br>';
			foreach ($updated_products as $name => $changes) {
				echo wp_kses_post('<strong>' . esc_html($name) . '</strong>: ' .
					esc_html(implode(', ', $changes)) . '<br>');
			}
			echo '</p></div>';
		}

		if ($imported_count > 0 || $updated_count > 0 || $duplicate_count > 0 || $restored_count > 0) {
			
		}
	}


	// Debug logging function
	function awsds_debug_log($message)
	{
		if (get_option('awsds-debug-manage') == 1) {
			global $wpdb;
			$table_name = $wpdb->prefix . 'awsds_logs';
			$log_url = isset($GLOBALS['awsds_api_url']) ? $GLOBALS['awsds_api_url'] : '';
			$date = current_time('mysql');

			$wpdb->insert(
				$table_name,
				[
					'url' => $log_url,
					'type' => 'info',
					'message' => $message,
					'date' => $date
				]
			);
		}
	}

	// Call debug log function at the end of import process
	if (get_option('awsds-debug-manage') == 1) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'awsds_logs';
	   // Use the API endpoint for logging if available
	   $api_url = isset($GLOBALS['awsds_api_url']) ? $GLOBALS['awsds_api_url'] : '';
	   $date = current_time('mysql');

	   // Example for updated products
	   if ($updated_count > 0) {
		   foreach ($updated_products as $name => $changes) {
			   $wpdb->insert(
				   $table_name,
				   [
					   'url' => $api_url,
					   'type' => 'info',
					   'message' => sprintf(
						   // translators: %1$s is the product name, %2$s is the list of changes
						   __('Product "%1$s" updated: %2$s', 'azan-wholesale-reseller'),
						   $name,
						   implode(', ', $changes)
					   ),
					   'date' => $date
				   ]
			   );
		   }
	   }
	}
}

if (!function_exists('awsds_get_imported_products_lookup')) {
	/**
	 * Batch-check which API products are already imported in WooCommerce (excluding trashed/auto-draft posts)
	 * using a single SQL query by supplier_product_id and _sku.
	 *
	 * @param array $api_products Array of API product arrays on the current page.
	 * @return array ['by_id' => [supplier_pid => wc_post_id], 'by_sku' => [sku => wc_post_id]]
	 */
	function awsds_get_imported_products_lookup(array $api_products)
	{
		global $wpdb;

		$lookup = [
			'by_id' => [],
			'by_sku' => [],
		];

		if (empty($api_products)) {
			return $lookup;
		}

		$supplier_ids = [];
		$skus = [];

		foreach ($api_products as $item) {
			if (!is_array($item)) {
				continue;
			}
			if (isset($item['id']) && $item['id'] !== '') {
				$supplier_ids[] = (string) $item['id'];
			}
			if (!empty($item['sku'])) {
				$skus[] = (string) $item['sku'];
			}
		}

		$supplier_ids = array_values(array_unique($supplier_ids));
		$skus = array_values(array_unique($skus));

		if (!empty($supplier_ids)) {
			$id_placeholders = implode(',', array_fill(0, count($supplier_ids), '%s'));
			$query_args = array_merge([AWSDS_DEFAULT_SUPPLIER], $supplier_ids);
			$rows = $wpdb->get_results($wpdb->prepare(
				"SELECT p.ID AS post_id, pm_pid.meta_value AS supplier_product_id
				 FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} pm_sup ON p.ID = pm_sup.post_id AND pm_sup.meta_key = 'supplier' AND pm_sup.meta_value = %s
				 INNER JOIN {$wpdb->postmeta} pm_pid ON p.ID = pm_pid.post_id AND pm_pid.meta_key = 'supplier_product_id'
				 WHERE p.post_type = 'product'
				   AND p.post_status NOT IN ('trash', 'auto-draft')
				   AND pm_pid.meta_value IN ({$id_placeholders})",
				$query_args
			));
			if (is_array($rows)) {
				foreach ($rows as $r) {
					$lookup['by_id'][(string) $r->supplier_product_id] = (int) $r->post_id;
				}
			}
		}

		if (!empty($skus)) {
			$sku_placeholders = implode(',', array_fill(0, count($skus), '%s'));
			$sku_rows = $wpdb->get_results($wpdb->prepare(
				"SELECT p.ID AS post_id, pm_sku.meta_value AS sku
				 FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} pm_sku ON p.ID = pm_sku.post_id AND pm_sku.meta_key = '_sku'
				 WHERE p.post_type = 'product'
				   AND p.post_status NOT IN ('trash', 'auto-draft')
				   AND pm_sku.meta_value IN ({$sku_placeholders})",
				$skus
			));
			if (is_array($sku_rows)) {
				foreach ($sku_rows as $sr) {
					$lookup['by_sku'][(string) $sr->sku] = (int) $sr->post_id;
				}
			}
		}

		return $lookup;
	}
}