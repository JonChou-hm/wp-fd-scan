<?php
/**
 * Bulk Editor View.
 *
 * @package BajBulk\CatalogEditor
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wbpm-bulk-editor">
	<!-- Filter & Search Toolbar -->
	<div class="wbpm-card wbpm-filter-card">
		<div class="wbpm-filter-row">
			<div class="wbpm-filter-group wbpm-search-group">
				<input type="text" id="bajbulk-search" class="wbpm-input" placeholder="<?php esc_attr_e( 'Search by product name or keyword...', 'bajbulk-catalog-editor' ); ?>">
			</div>
			<div class="wbpm-filter-group">
				<input type="text" id="bajbulk-filter-sku" class="wbpm-input" placeholder="<?php esc_attr_e( 'Filter by SKU...', 'bajbulk-catalog-editor' ); ?>">
			</div>
			<div class="wbpm-filter-group">
				<select id="bajbulk-filter-category" class="wbpm-select">
					<option value=""><?php esc_html_e( 'All Categories', 'bajbulk-catalog-editor' ); ?></option>
				</select>
			</div>
			<div class="wbpm-filter-group">
				<select id="bajbulk-filter-status" class="wbpm-select">
					<option value=""><?php esc_html_e( 'All Statuses', 'bajbulk-catalog-editor' ); ?></option>
					<option value="publish"><?php esc_html_e( 'Published', 'bajbulk-catalog-editor' ); ?></option>
					<option value="draft"><?php esc_html_e( 'Draft', 'bajbulk-catalog-editor' ); ?></option>
					<option value="pending"><?php esc_html_e( 'Pending Review', 'bajbulk-catalog-editor' ); ?></option>
					<option value="private"><?php esc_html_e( 'Private', 'bajbulk-catalog-editor' ); ?></option>
				</select>
			</div>
			<div class="wbpm-filter-group">
				<select id="bajbulk-filter-stock" class="wbpm-select">
					<option value=""><?php esc_html_e( 'All Stock Statuses', 'bajbulk-catalog-editor' ); ?></option>
					<option value="instock"><?php esc_html_e( 'In Stock', 'bajbulk-catalog-editor' ); ?></option>
					<option value="outofstock"><?php esc_html_e( 'Out of Stock', 'bajbulk-catalog-editor' ); ?></option>
					<option value="onbackorder"><?php esc_html_e( 'On Backorder', 'bajbulk-catalog-editor' ); ?></option>
				</select>
			</div>
			<div class="wbpm-filter-group">
				<select id="bajbulk-filter-type" class="wbpm-select">
					<option value=""><?php esc_html_e( 'All Types', 'bajbulk-catalog-editor' ); ?></option>
					<option value="simple"><?php esc_html_e( 'Simple Product', 'bajbulk-catalog-editor' ); ?></option>
					<option value="variable"><?php esc_html_e( 'Variable Product', 'bajbulk-catalog-editor' ); ?></option>
					<option value="grouped"><?php esc_html_e( 'Grouped Product', 'bajbulk-catalog-editor' ); ?></option>
					<option value="external"><?php esc_html_e( 'External / Affiliate', 'bajbulk-catalog-editor' ); ?></option>
				</select>
			</div>
			<div class="wbpm-filter-actions">
				<button id="bajbulk-btn-filter" class="wbpm-btn wbpm-btn-primary">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
					<?php esc_html_e( 'Filter', 'bajbulk-catalog-editor' ); ?>
				</button>
				<button id="bajbulk-btn-reset-filters" class="wbpm-btn wbpm-btn-secondary">
					<?php esc_html_e( 'Reset', 'bajbulk-catalog-editor' ); ?>
				</button>
			</div>
		</div>
	</div>

	<!-- Bulk Operations Bar -->
	<div class="wbpm-actions-bar">
		<div class="wbpm-bulk-ops">
			<select id="bajbulk-bulk-action-select" class="wbpm-select">
				<option value=""><?php esc_html_e( 'Bulk Actions...', 'bajbulk-catalog-editor' ); ?></option>
				<optgroup label="<?php esc_attr_e( 'Post Status', 'bajbulk-catalog-editor' ); ?>">
					<option value="status:publish"><?php esc_html_e( 'Set to Published', 'bajbulk-catalog-editor' ); ?></option>
					<option value="status:draft"><?php esc_html_e( 'Set to Draft', 'bajbulk-catalog-editor' ); ?></option>
					<option value="status:private"><?php esc_html_e( 'Set to Private', 'bajbulk-catalog-editor' ); ?></option>
				</optgroup>
				<optgroup label="<?php esc_attr_e( 'Stock Status', 'bajbulk-catalog-editor' ); ?>">
					<option value="stock_status:instock"><?php esc_html_e( 'Mark In Stock', 'bajbulk-catalog-editor' ); ?></option>
					<option value="stock_status:outofstock"><?php esc_html_e( 'Mark Out of Stock', 'bajbulk-catalog-editor' ); ?></option>
					<option value="stock_status:onbackorder"><?php esc_html_e( 'Mark On Backorder', 'bajbulk-catalog-editor' ); ?></option>
				</optgroup>
				<optgroup label="<?php esc_attr_e( 'Management', 'bajbulk-catalog-editor' ); ?>">
					<option value="duplicate"><?php esc_html_e( 'Duplicate Selected', 'bajbulk-catalog-editor' ); ?></option>
					<option value="trash"><?php esc_html_e( 'Move to Trash', 'bajbulk-catalog-editor' ); ?></option>
					<option value="delete"><?php esc_html_e( 'Delete Permanently', 'bajbulk-catalog-editor' ); ?></option>
				</optgroup>
			</select>
			<button id="bajbulk-btn-apply-bulk" class="wbpm-btn wbpm-btn-secondary">
				<?php esc_html_e( 'Apply', 'bajbulk-catalog-editor' ); ?>
			</button>
		</div>

		<div class="wbpm-table-meta">
			<span id="bajbulk-selected-count">0 <?php esc_html_e( 'selected', 'bajbulk-catalog-editor' ); ?></span>
			<span class="wbpm-meta-separator">•</span>
			<span id="bajbulk-total-count">0 <?php esc_html_e( 'total products', 'bajbulk-catalog-editor' ); ?></span>
		</div>
	</div>

	<!-- Products Table Container -->
	<div class="wbpm-card wbpm-table-card">
		<div class="wbpm-table-responsive">
			<table id="bajbulk-products-table" class="wbpm-table">
				<thead>
					<tr>
						<th class="wbpm-th-cb"><input type="checkbox" id="bajbulk-cb-all"></th>
						<th class="wbpm-th-img"><?php esc_html_e( 'Image', 'bajbulk-catalog-editor' ); ?></th>
						<th class="wbpm-th-name"><?php esc_html_e( 'Product Name', 'bajbulk-catalog-editor' ); ?></th>
						<th class="wbpm-th-sku"><?php esc_html_e( 'SKU', 'bajbulk-catalog-editor' ); ?></th>
						<th class="wbpm-th-price"><?php esc_html_e( 'Regular Price', 'bajbulk-catalog-editor' ); ?></th>
						<th class="wbpm-th-price"><?php esc_html_e( 'Sale Price', 'bajbulk-catalog-editor' ); ?></th>
						<th class="wbpm-th-stock"><?php esc_html_e( 'Stock Qty', 'bajbulk-catalog-editor' ); ?></th>
						<th class="wbpm-th-status"><?php esc_html_e( 'Stock Status', 'bajbulk-catalog-editor' ); ?></th>
						<th class="wbpm-th-status"><?php esc_html_e( 'Status', 'bajbulk-catalog-editor' ); ?></th>
						<th class="wbpm-th-actions"><?php esc_html_e( 'Actions', 'bajbulk-catalog-editor' ); ?></th>
					</tr>
				</thead>
				<tbody id="bajbulk-products-tbody">
					<tr>
						<td colspan="10" class="wbpm-td-empty">
							<div class="wbpm-loading-spinner"></div>
							<span><?php esc_html_e( 'Loading products...', 'bajbulk-catalog-editor' ); ?></span>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<!-- Pagination Footer -->
		<div class="wbpm-table-footer">
			<div class="wbpm-pagination-info" id="bajbulk-pagination-info">
				<?php esc_html_e( 'Showing 0-0 of 0 items', 'bajbulk-catalog-editor' ); ?>
			</div>
			<div class="wbpm-pagination" id="bajbulk-pagination"></div>
		</div>
	</div>
</div>
