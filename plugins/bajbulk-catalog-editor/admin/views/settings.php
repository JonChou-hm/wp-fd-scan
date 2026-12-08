<?php
/**
 * Settings view.
 *
 * @package BajBulk\CatalogEditor
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wbpm-settings">
	<div class="wbpm-card" style="max-width:640px; background:#fff; border-radius:12px; padding:24px; border:1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);">
		<div class="wbpm-card-header" style="padding-bottom:14px; border-bottom:1px solid #e2e8f0; margin-bottom:20px;">
			<h3 style="margin:0; font-size:18px; font-weight:700; color:#0f172a; display:flex; align-items:center; gap:8px;">
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
				<?php esc_html_e( 'General Plugin Settings', 'bajbulk-catalog-editor' ); ?>
			</h3>
		</div>
		<div class="wbpm-card-body">
			<div class="wbpm-form-group" style="margin-bottom:20px;">
				<label class="wbpm-label" style="font-weight:600; font-size:14px; margin-bottom:6px; display:block; color:#1e293b;" for="bajbulk-setting-per-page">
					<?php esc_html_e( 'Products Per Page', 'bajbulk-catalog-editor' ); ?>
				</label>
				<input type="number" id="bajbulk-setting-per-page" class="wbpm-input" min="5" max="100" value="<?php echo esc_attr( get_option( 'bajbulk_products_per_page', 25 ) ); ?>" style="width:100%; padding:9px 12px; border:1px solid #cbd5e1; border-radius:6px;">
				<p class="wbpm-field-desc" style="font-size:12px; color:#64748b; margin-top:4px;">
					<?php esc_html_e( 'Number of products loaded per page in the bulk table (default is 25).', 'bajbulk-catalog-editor' ); ?>
				</p>
			</div>

			<div class="wbpm-form-group" style="margin-bottom:20px;">
				<label class="wbpm-label" style="font-weight:600; font-size:14px; margin-bottom:6px; display:block; color:#1e293b;" for="bajbulk-setting-low-stock">
					<?php esc_html_e( 'Low Stock Threshold', 'bajbulk-catalog-editor' ); ?>
				</label>
				<input type="number" id="bajbulk-setting-low-stock" class="wbpm-input" min="0" value="<?php echo esc_attr( get_option( 'bajbulk_low_stock_threshold', 5 ) ); ?>" style="width:100%; padding:9px 12px; border:1px solid #cbd5e1; border-radius:6px;">
				<p class="wbpm-field-desc" style="font-size:12px; color:#64748b; margin-top:4px;">
					<?php esc_html_e( 'Products with inventory quantity at or below this count will trigger the low stock badge.', 'bajbulk-catalog-editor' ); ?>
				</p>
			</div>

			<div class="wbpm-form-group" style="margin-bottom:20px;">
				<label class="wbpm-label" style="font-weight:600; font-size:14px; margin-bottom:6px; display:block; color:#1e293b;" for="bajbulk-setting-delimiter">
					<?php esc_html_e( 'CSV Delimiter', 'bajbulk-catalog-editor' ); ?>
				</label>
				<select id="bajbulk-setting-delimiter" class="wbpm-select" style="width:100%;">
					<?php $current_delimiter = get_option( 'bajbulk_csv_delimiter', ',' ); ?>
					<option value="," <?php selected( $current_delimiter, ',' ); ?>><?php esc_html_e( 'Comma (,)', 'bajbulk-catalog-editor' ); ?></option>
					<option value=";" <?php selected( $current_delimiter, ';' ); ?>><?php esc_html_e( 'Semicolon (;)', 'bajbulk-catalog-editor' ); ?></option>
					<option value="&#9;" <?php selected( $current_delimiter, "\t" ); ?>><?php esc_html_e( 'Tab (\t)', 'bajbulk-catalog-editor' ); ?></option>
					<option value="|" <?php selected( $current_delimiter, '|' ); ?>><?php esc_html_e( 'Pipe (|)', 'bajbulk-catalog-editor' ); ?></option>
				</select>
				<p class="wbpm-field-desc" style="font-size:12px; color:#64748b; margin-top:4px;">
					<?php esc_html_e( 'Delimiter character used for parsing and generating CSV files.', 'bajbulk-catalog-editor' ); ?>
				</p>
			</div>

			<div class="wbpm-form-actions" style="margin-top:24px;">
				<button id="bajbulk-save-settings-btn" class="wbpm-btn wbpm-btn-primary" style="padding:10px 24px; border-radius:6px; font-weight:600; cursor:pointer; font-size:14px; display:inline-flex; align-items:center; gap:6px;">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
					<?php esc_html_e( 'Save Settings', 'bajbulk-catalog-editor' ); ?>
				</button>
			</div>
		</div>
	</div>

	<?php
	/**
	 * Action hook for Pro or add-ons to render extra settings panels.
	 */
	do_action( 'bajbulk_render_settings' );
	?>
</div>
