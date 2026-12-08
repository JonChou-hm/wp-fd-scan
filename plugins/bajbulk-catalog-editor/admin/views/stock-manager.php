<?php
/**
 * Stock Manager View.
 *
 * @package BajBulk\CatalogEditor
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wbpm-stock-manager">
	<div class="wbpm-card">
		<div class="wbpm-card-header">
			<h3><?php esc_html_e( 'Bulk Inventory & Stock Manager', 'bajbulk-catalog-editor' ); ?></h3>
		</div>
		<div class="wbpm-card-body">
			<div class="wbpm-form-grid">
				<div class="wbpm-form-group">
					<label class="wbpm-label"><?php esc_html_e( 'Target Products', 'bajbulk-catalog-editor' ); ?></label>
					<select id="bajbulk-stock-target" class="wbpm-select">
						<option value="selected"><?php esc_html_e( 'Selected Products in Bulk Editor', 'bajbulk-catalog-editor' ); ?></option>
						<option value="all"><?php esc_html_e( 'All Products in Catalog', 'bajbulk-catalog-editor' ); ?></option>
						<option value="category"><?php esc_html_e( 'Specific Category', 'bajbulk-catalog-editor' ); ?></option>
					</select>
				</div>

				<div class="wbpm-form-group" id="bajbulk-stock-cat-group" style="display:none;">
					<label class="wbpm-label"><?php esc_html_e( 'Category', 'bajbulk-catalog-editor' ); ?></label>
					<select id="bajbulk-stock-category" class="wbpm-select">
						<option value=""><?php esc_html_e( 'Select Category...', 'bajbulk-catalog-editor' ); ?></option>
					</select>
				</div>

				<div class="wbpm-form-group">
					<label class="wbpm-label"><?php esc_html_e( 'Stock Operation', 'bajbulk-catalog-editor' ); ?></label>
					<select id="bajbulk-stock-action" class="wbpm-select">
						<option value="set_quantity"><?php esc_html_e( 'Set Fixed Stock Quantity (=)', 'bajbulk-catalog-editor' ); ?></option>
						<option value="increase_quantity"><?php esc_html_e( 'Increase Stock Quantity (+)', 'bajbulk-catalog-editor' ); ?></option>
						<option value="decrease_quantity"><?php esc_html_e( 'Decrease Stock Quantity (-)', 'bajbulk-catalog-editor' ); ?></option>
						<option value="set_status"><?php esc_html_e( 'Update Stock Status Only', 'bajbulk-catalog-editor' ); ?></option>
					</select>
				</div>

				<div class="wbpm-form-group" id="bajbulk-stock-val-group">
					<label class="wbpm-label"><?php esc_html_e( 'Quantity Value', 'bajbulk-catalog-editor' ); ?></label>
					<input type="number" id="bajbulk-stock-value" class="wbpm-input" min="0" value="10" placeholder="e.g. 25">
				</div>

				<div class="wbpm-form-group" id="bajbulk-stock-status-group" style="display:none;">
					<label class="wbpm-label"><?php esc_html_e( 'New Stock Status', 'bajbulk-catalog-editor' ); ?></label>
					<select id="bajbulk-stock-status" class="wbpm-select">
						<option value="instock"><?php esc_html_e( 'In Stock', 'bajbulk-catalog-editor' ); ?></option>
						<option value="outofstock"><?php esc_html_e( 'Out of Stock', 'bajbulk-catalog-editor' ); ?></option>
						<option value="onbackorder"><?php esc_html_e( 'On Backorder', 'bajbulk-catalog-editor' ); ?></option>
					</select>
				</div>
			</div>

			<div class="wbpm-form-actions" style="margin-top:20px; display:flex; gap:12px;">
				<button id="bajbulk-btn-preview-stock" class="wbpm-btn wbpm-btn-secondary">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
					<?php esc_html_e( 'Preview Stock Changes', 'bajbulk-catalog-editor' ); ?>
				</button>
				<button id="bajbulk-btn-apply-stock" class="wbpm-btn wbpm-btn-primary">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
					<?php esc_html_e( 'Apply Stock Changes', 'bajbulk-catalog-editor' ); ?>
				</button>
			</div>
		</div>
	</div>

	<!-- Preview Results Card -->
	<div id="bajbulk-stock-preview-card" class="wbpm-card" style="display:none; margin-top:24px;">
		<div class="wbpm-card-header">
			<h3><?php esc_html_e( 'Stock Update Preview', 'bajbulk-catalog-editor' ); ?> (<span id="bajbulk-stock-preview-count">0</span>)</h3>
		</div>
		<div class="wbpm-table-responsive">
			<table class="wbpm-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Product', 'bajbulk-catalog-editor' ); ?></th>
						<th><?php esc_html_e( 'SKU', 'bajbulk-catalog-editor' ); ?></th>
						<th><?php esc_html_e( 'Current Qty', 'bajbulk-catalog-editor' ); ?></th>
						<th><?php esc_html_e( 'New Qty', 'bajbulk-catalog-editor' ); ?></th>
						<th><?php esc_html_e( 'Current Status', 'bajbulk-catalog-editor' ); ?></th>
						<th><?php esc_html_e( 'New Status', 'bajbulk-catalog-editor' ); ?></th>
					</tr>
				</thead>
				<tbody id="bajbulk-stock-preview-tbody"></tbody>
			</table>
		</div>
	</div>
</div>
