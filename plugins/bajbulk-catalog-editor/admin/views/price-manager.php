<?php
/**
 * Price Manager View.
 *
 * @package BajBulk\CatalogEditor
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wbpm-price-manager">
	<div class="wbpm-card">
		<div class="wbpm-card-header">
			<h3><?php esc_html_e( 'Bulk Price Adjustment Tool', 'bajbulk-catalog-editor' ); ?></h3>
		</div>
		<div class="wbpm-card-body">
			<div class="wbpm-form-grid">
				<div class="wbpm-form-group">
					<label class="wbpm-label"><?php esc_html_e( 'Target Products', 'bajbulk-catalog-editor' ); ?></label>
					<select id="bajbulk-price-target" class="wbpm-select">
						<option value="selected"><?php esc_html_e( 'Selected Products in Bulk Editor', 'bajbulk-catalog-editor' ); ?></option>
						<option value="all"><?php esc_html_e( 'All Products in Catalog', 'bajbulk-catalog-editor' ); ?></option>
						<option value="category"><?php esc_html_e( 'Specific Category', 'bajbulk-catalog-editor' ); ?></option>
					</select>
				</div>

				<div class="wbpm-form-group" id="bajbulk-price-cat-group" style="display:none;">
					<label class="wbpm-label"><?php esc_html_e( 'Category', 'bajbulk-catalog-editor' ); ?></label>
					<select id="bajbulk-price-category" class="wbpm-select">
						<option value=""><?php esc_html_e( 'Select Category...', 'bajbulk-catalog-editor' ); ?></option>
					</select>
				</div>

				<div class="wbpm-form-group">
					<label class="wbpm-label"><?php esc_html_e( 'Field to Adjust', 'bajbulk-catalog-editor' ); ?></label>
					<select id="bajbulk-price-field" class="wbpm-select">
						<option value="regular_price"><?php esc_html_e( 'Regular Price', 'bajbulk-catalog-editor' ); ?></option>
						<option value="sale_price"><?php esc_html_e( 'Sale Price', 'bajbulk-catalog-editor' ); ?></option>
					</select>
				</div>

				<div class="wbpm-form-group">
					<label class="wbpm-label"><?php esc_html_e( 'Operation', 'bajbulk-catalog-editor' ); ?></label>
					<select id="bajbulk-price-operation" class="wbpm-select">
						<option value="increase_percent"><?php esc_html_e( 'Increase by Percentage (+%)', 'bajbulk-catalog-editor' ); ?></option>
						<option value="decrease_percent"><?php esc_html_e( 'Decrease by Percentage (-%)', 'bajbulk-catalog-editor' ); ?></option>
						<option value="increase_fixed"><?php esc_html_e( 'Increase by Fixed Amount (+)', 'bajbulk-catalog-editor' ); ?></option>
						<option value="decrease_fixed"><?php esc_html_e( 'Decrease by Fixed Amount (-)', 'bajbulk-catalog-editor' ); ?></option>
						<option value="set_fixed"><?php esc_html_e( 'Set Fixed Price (=)', 'bajbulk-catalog-editor' ); ?></option>
					</select>
				</div>

				<div class="wbpm-form-group">
					<label class="wbpm-label"><?php esc_html_e( 'Adjustment Value', 'bajbulk-catalog-editor' ); ?></label>
					<input type="number" id="bajbulk-price-value" class="wbpm-input" step="0.01" min="0" placeholder="e.g. 10 or 5.50">
				</div>

				<div class="wbpm-form-group">
					<label class="wbpm-label"><?php esc_html_e( 'Rounding Rules', 'bajbulk-catalog-editor' ); ?></label>
					<select id="bajbulk-price-round" class="wbpm-select">
						<option value="none"><?php esc_html_e( 'No Rounding (Exact)', 'bajbulk-catalog-editor' ); ?></option>
						<option value="99"><?php esc_html_e( 'Charm Pricing .99 (e.g. 19.99)', 'bajbulk-catalog-editor' ); ?></option>
						<option value="95"><?php esc_html_e( 'Charm Pricing .95 (e.g. 19.95)', 'bajbulk-catalog-editor' ); ?></option>
						<option value="round"><?php esc_html_e( 'Round to Nearest Integer', 'bajbulk-catalog-editor' ); ?></option>
						<option value="ceil"><?php esc_html_e( 'Always Round Up (Ceil)', 'bajbulk-catalog-editor' ); ?></option>
						<option value="floor"><?php esc_html_e( 'Always Round Down (Floor)', 'bajbulk-catalog-editor' ); ?></option>
					</select>
				</div>
			</div>

			<div class="wbpm-form-actions" style="margin-top:20px; display:flex; gap:12px; flex-wrap:wrap;">
				<button id="bajbulk-btn-preview-price" class="wbpm-btn wbpm-btn-secondary">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
					<?php esc_html_e( 'Preview Price Changes', 'bajbulk-catalog-editor' ); ?>
				</button>
				<button id="bajbulk-btn-apply-price" class="wbpm-btn wbpm-btn-primary">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
					<?php esc_html_e( 'Apply Price Changes', 'bajbulk-catalog-editor' ); ?>
				</button>
				<button id="bajbulk-btn-clear-sales" class="wbpm-btn wbpm-btn-danger">
					<?php esc_html_e( 'Clear All Sale Prices', 'bajbulk-catalog-editor' ); ?>
				</button>
			</div>
		</div>
	</div>

	<!-- Preview Results Card -->
	<div id="bajbulk-price-preview-card" class="wbpm-card" style="display:none; margin-top:24px;">
		<div class="wbpm-card-header">
			<h3><?php esc_html_e( 'Price Calculation Preview', 'bajbulk-catalog-editor' ); ?> (<span id="bajbulk-price-preview-count">0</span>)</h3>
		</div>
		<div class="wbpm-table-responsive">
			<table class="wbpm-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Product', 'bajbulk-catalog-editor' ); ?></th>
						<th><?php esc_html_e( 'SKU', 'bajbulk-catalog-editor' ); ?></th>
						<th><?php esc_html_e( 'Field', 'bajbulk-catalog-editor' ); ?></th>
						<th><?php esc_html_e( 'Current Price', 'bajbulk-catalog-editor' ); ?></th>
						<th><?php esc_html_e( 'New Price', 'bajbulk-catalog-editor' ); ?></th>
					</tr>
				</thead>
				<tbody id="bajbulk-price-preview-tbody"></tbody>
			</table>
		</div>
	</div>
</div>
