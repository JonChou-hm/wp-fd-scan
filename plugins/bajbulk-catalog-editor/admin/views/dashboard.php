<?php
/**
 * Dashboard view.
 *
 * @package BajBulk\CatalogEditor
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wbpm-dashboard">
	<!-- Stats Grid -->
	<div class="wbpm-stats-grid">
		<div class="wbpm-stat-card">
			<div class="wbpm-stat-icon wbpm-stat-icon-blue">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
			</div>
			<div class="wbpm-stat-info">
				<span class="wbpm-stat-value" id="bajbulk-stat-total">—</span>
				<span class="wbpm-stat-label"><?php esc_html_e( 'Total Products', 'bajbulk-catalog-editor' ); ?></span>
			</div>
		</div>

		<div class="wbpm-stat-card">
			<div class="wbpm-stat-icon wbpm-stat-icon-green">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
			</div>
			<div class="wbpm-stat-info">
				<span class="wbpm-stat-value" id="bajbulk-stat-published">—</span>
				<span class="wbpm-stat-label"><?php esc_html_e( 'Published', 'bajbulk-catalog-editor' ); ?></span>
			</div>
		</div>

		<div class="wbpm-stat-card">
			<div class="wbpm-stat-icon wbpm-stat-icon-gray">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
			</div>
			<div class="wbpm-stat-info">
				<span class="wbpm-stat-value" id="bajbulk-stat-draft">—</span>
				<span class="wbpm-stat-label"><?php esc_html_e( 'Drafts', 'bajbulk-catalog-editor' ); ?></span>
			</div>
		</div>

		<div class="wbpm-stat-card">
			<div class="wbpm-stat-icon wbpm-stat-icon-orange">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
			</div>
			<div class="wbpm-stat-info">
				<span class="wbpm-stat-value" id="bajbulk-stat-lowstock">—</span>
				<span class="wbpm-stat-label"><?php esc_html_e( 'Low Stock', 'bajbulk-catalog-editor' ); ?></span>
			</div>
		</div>

		<div class="wbpm-stat-card">
			<div class="wbpm-stat-icon wbpm-stat-icon-red">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
			</div>
			<div class="wbpm-stat-info">
				<span class="wbpm-stat-value" id="bajbulk-stat-outofstock">—</span>
				<span class="wbpm-stat-label"><?php esc_html_e( 'Out of Stock', 'bajbulk-catalog-editor' ); ?></span>
			</div>
		</div>

		<div class="wbpm-stat-card">
			<div class="wbpm-stat-icon wbpm-stat-icon-purple">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>
			</div>
			<div class="wbpm-stat-info">
				<span class="wbpm-stat-value" id="bajbulk-stat-onsale">—</span>
				<span class="wbpm-stat-label"><?php esc_html_e( 'On Sale', 'bajbulk-catalog-editor' ); ?></span>
			</div>
		</div>
	</div>

	<!-- Quick Actions & Overview -->
	<div class="wbpm-dashboard-grid">
		<div class="wbpm-card">
			<div class="wbpm-card-header">
				<h3><?php esc_html_e( 'Quick Actions', 'bajbulk-catalog-editor' ); ?></h3>
			</div>
			<div class="wbpm-card-body">
				<div class="wbpm-quick-actions">
					<button class="wbpm-quick-btn" data-goto="bulk-editor">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
						<?php esc_html_e( 'Bulk Edit Products', 'bajbulk-catalog-editor' ); ?>
					</button>
					<button class="wbpm-quick-btn" data-goto="price-manager">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
						<?php esc_html_e( 'Update Prices', 'bajbulk-catalog-editor' ); ?>
					</button>
					<button class="wbpm-quick-btn" data-goto="stock-manager">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
						<?php esc_html_e( 'Manage Stock', 'bajbulk-catalog-editor' ); ?>
					</button>
					<button class="wbpm-quick-btn" data-goto="import-export">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
						<?php esc_html_e( 'Import / Export CSV', 'bajbulk-catalog-editor' ); ?>
					</button>
					<button class="wbpm-quick-btn" data-goto="settings">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
						<?php esc_html_e( 'Settings', 'bajbulk-catalog-editor' ); ?>
					</button>
					<button class="wbpm-quick-btn" data-goto="upgrade" style="background: #fffbeb; border-color: #fde68a; color: #d97706;">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
						<?php esc_html_e( 'Upgrade to Pro', 'bajbulk-catalog-editor' ); ?>
					</button>
				</div>
			</div>
		</div>

		<div class="wbpm-card">
			<div class="wbpm-card-header">
				<h3><?php esc_html_e( 'Store Summary', 'bajbulk-catalog-editor' ); ?></h3>
			</div>
			<div class="wbpm-card-body">
				<p style="color:#64748b; font-size:14px; line-height:1.6; margin-top:0;">
					<?php esc_html_e( 'Welcome to BajBulk Catalog Editor. Easily navigate between tabs to edit prices, manage inventory levels, duplicate items, and import/export CSV catalog data in real time.', 'bajbulk-catalog-editor' ); ?>
				</p>
			</div>
		</div>
	</div>
</div>
