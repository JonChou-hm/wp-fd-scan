<?php
/**
 * CSV Import / Export View.
 *
 * @package BajBulk\CatalogEditor
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wbpm-import-export">
	<div class="wbpm-dashboard-grid">
		<!-- Export Card -->
		<div class="wbpm-card">
			<div class="wbpm-card-header">
				<h3>
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle; margin-right:6px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
					<?php esc_html_e( 'Export Products to CSV', 'bajbulk-catalog-editor' ); ?>
				</h3>
			</div>
			<div class="wbpm-card-body">
				<form id="bajbulk-export-form" method="GET" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bajbulk_export_csv">
					<input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'bajbulk_export_nonce' ) ); ?>">

					<div class="wbpm-form-group" style="margin-bottom:16px;">
						<label class="wbpm-label"><?php esc_html_e( 'Export Target', 'bajbulk-catalog-editor' ); ?></label>
						<select id="bajbulk-export-target" name="target_type" class="wbpm-select">
							<option value="all"><?php esc_html_e( 'All Products in Catalog', 'bajbulk-catalog-editor' ); ?></option>
							<option value="selected"><?php esc_html_e( 'Selected Products in Bulk Editor', 'bajbulk-catalog-editor' ); ?></option>
							<option value="category"><?php esc_html_e( 'Specific Category', 'bajbulk-catalog-editor' ); ?></option>
						</select>
					</div>

					<div class="wbpm-form-group" id="bajbulk-export-cat-group" style="display:none; margin-bottom:16px;">
						<label class="wbpm-label"><?php esc_html_e( 'Category', 'bajbulk-catalog-editor' ); ?></label>
						<select id="bajbulk-export-category" name="category" class="wbpm-select">
							<option value=""><?php esc_html_e( 'Select Category...', 'bajbulk-catalog-editor' ); ?></option>
						</select>
					</div>

					<div class="wbpm-form-group" style="margin-bottom:20px;">
						<label class="wbpm-label" style="margin-bottom:8px; display:block;"><?php esc_html_e( 'Select Columns to Export', 'bajbulk-catalog-editor' ); ?></label>
						<div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap:8px; max-height:200px; overflow-y:auto; padding:12px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px;">
							<?php
							$available_fields = array(
								'name'              => __( 'Product Name', 'bajbulk-catalog-editor' ),
								'sku'               => __( 'SKU', 'bajbulk-catalog-editor' ),
								'regular_price'     => __( 'Regular Price', 'bajbulk-catalog-editor' ),
								'sale_price'        => __( 'Sale Price', 'bajbulk-catalog-editor' ),
								'stock_quantity'    => __( 'Stock Quantity', 'bajbulk-catalog-editor' ),
								'stock_status'      => __( 'Stock Status', 'bajbulk-catalog-editor' ),
								'categories'        => __( 'Categories', 'bajbulk-catalog-editor' ),
								'tags'              => __( 'Tags', 'bajbulk-catalog-editor' ),
								'status'            => __( 'Post Status', 'bajbulk-catalog-editor' ),
								'type'              => __( 'Product Type', 'bajbulk-catalog-editor' ),
								'weight'            => __( 'Weight', 'bajbulk-catalog-editor' ),
								'length'            => __( 'Length', 'bajbulk-catalog-editor' ),
								'width'             => __( 'Width', 'bajbulk-catalog-editor' ),
								'height'            => __( 'Height', 'bajbulk-catalog-editor' ),
								'short_description' => __( 'Short Description', 'bajbulk-catalog-editor' ),
								'description'       => __( 'Full Description', 'bajbulk-catalog-editor' ),
							);

							foreach ( $available_fields as $fkey => $flabel ) :
							?>
								<label style="display:flex; align-items:center; gap:6px; font-size:13px; cursor:pointer;">
									<input type="checkbox" name="fields[]" value="<?php echo esc_attr( $fkey ); ?>" checked>
									<?php echo esc_html( $flabel ); ?>
								</label>
							<?php endforeach; ?>
						</div>
					</div>

					<input type="hidden" id="bajbulk-export-selected-ids" name="product_ids" value="">

					<button type="submit" class="wbpm-btn wbpm-btn-primary" style="width:100%; justify-content:center;">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
						<?php esc_html_e( 'Download CSV Export', 'bajbulk-catalog-editor' ); ?>
					</button>
				</form>
			</div>
		</div>

		<!-- Import Card -->
		<div class="wbpm-card">
			<div class="wbpm-card-header">
				<h3>
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle; margin-right:6px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
					<?php esc_html_e( 'Import Products from CSV', 'bajbulk-catalog-editor' ); ?>
				</h3>
			</div>
			<div class="wbpm-card-body">
				<!-- Step 1: Upload -->
				<div id="bajbulk-import-step-upload">
					<p style="color:#64748b; font-size:14px; margin-top:0; margin-bottom:16px;">
						<?php esc_html_e( 'Upload a CSV file containing your product catalog. Products with matching SKUs or IDs will be updated; new items will be created.', 'bajbulk-catalog-editor' ); ?>
					</p>
					<div class="wbpm-form-group" style="margin-bottom:20px;">
						<input type="file" id="bajbulk-import-file" accept=".csv,text/csv" class="wbpm-input" style="padding:10px;">
					</div>
					<button id="bajbulk-btn-upload-csv" class="wbpm-btn wbpm-btn-primary" style="width:100%; justify-content:center;">
						<?php esc_html_e( 'Upload & Continue to Column Mapping →', 'bajbulk-catalog-editor' ); ?>
					</button>
				</div>

				<!-- Step 2: Mapping -->
				<div id="bajbulk-import-step-mapping" style="display:none;">
					<h4 style="margin:0 0 12px 0; font-size:15px;"><?php esc_html_e( 'Map CSV Columns to Product Fields', 'bajbulk-catalog-editor' ); ?></h4>
					<div id="bajbulk-import-mapping-table" style="max-height:260px; overflow-y:auto; margin-bottom:16px;"></div>
					<div style="display:flex; gap:10px;">
						<button id="bajbulk-btn-start-import" class="wbpm-btn wbpm-btn-primary" style="flex:1; justify-content:center;">
							<?php esc_html_e( 'Start Batch Import', 'bajbulk-catalog-editor' ); ?>
						</button>
						<button id="bajbulk-btn-cancel-import" class="wbpm-btn wbpm-btn-secondary">
							<?php esc_html_e( 'Cancel', 'bajbulk-catalog-editor' ); ?>
						</button>
					</div>
				</div>

				<!-- Step 3: Progress -->
				<div id="bajbulk-import-step-progress" style="display:none; text-align:center; padding:20px 0;">
					<div class="wbpm-loading-spinner" style="margin:0 auto 16px auto; width:36px; height:36px;"></div>
					<h4 id="bajbulk-import-progress-text" style="margin:0 0 8px 0;"><?php esc_html_e( 'Processing import batch...', 'bajbulk-catalog-editor' ); ?></h4>
					<p id="bajbulk-import-progress-stats" style="color:#64748b; font-size:14px; margin:0;"></p>
				</div>
			</div>
		</div>
	</div>
</div>
