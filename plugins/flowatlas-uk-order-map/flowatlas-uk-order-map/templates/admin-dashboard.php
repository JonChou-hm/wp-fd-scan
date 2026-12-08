<?php
/**
 * 3-Tab WordPress Admin Dashboard for FlowAtlas UK.
 *
 * @package FlowAtlas_UK_Order_Map
 * @var bool                     $woo_active             Whether WooCommerce is active.
 * @var array<string, mixed>|WP_Error $catalog          Runtime trade catalog from FlowAtlas UK.
 * @var string                   $selected_business_type Trade to preselect in the Pop-up Finder menu.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap flowukor-wrap" id="flowatlas-uk-app">
	<div class="flowukor-header">
		<div class="flowukor-header-left">
			<h1 class="flowukor-title">
				<span class="dashicons dashicons-location-alt"></span>
				<?php echo esc_html__( 'FlowAtlas UK', 'flowatlas-uk-order-map' ); ?>
			</h1>
			<?php if ( ! $woo_active ) : ?>
				<span class="flowukor-badge flowukor-badge-info">
					<?php echo esc_html__( 'Standalone Mode (No WooCommerce)', 'flowatlas-uk-order-map' ); ?>
				</span>
			<?php endif; ?>
		</div>
		<div class="flowukor-header-right">
			<label class="flowukor-demo-toggle" for="flowukor-demo-mode-toggle">
				<input type="checkbox" id="flowukor-demo-mode-toggle" <?php checked( ! $woo_active ); ?> />
				<span><?php echo esc_html__( 'UK 25-District Demo Mode', 'flowatlas-uk-order-map' ); ?></span>
			</label>
			<?php if ( $woo_active ) : ?>
				<button type="button" class="button button-primary" id="flowukor-sync-orders-btn">
					<?php echo esc_html__( 'Sync UK Orders', 'flowatlas-uk-order-map' ); ?>
				</button>
			<?php endif; ?>
		</div>
	</div>

	<div id="flowukor-notice-area" class="flowukor-notice-area" aria-live="polite"></div>

	<div id="flowukor-sync-progress" class="flowukor-progress-wrap" style="display:none;">
		<div class="flowukor-progress-bar"><div class="flowukor-progress-fill" id="flowukor-sync-progress-fill" style="width:0%;"></div></div>
		<p class="flowukor-progress-text" id="flowukor-sync-progress-text"></p>
	</div>

	<nav class="nav-tab-wrapper flowukor-tabs" role="tablist">
		<a href="#tab-map" class="nav-tab nav-tab-active" data-tab="map" role="tab" aria-selected="true">
			<?php echo esc_html__( 'Sales Map', 'flowatlas-uk-order-map' ); ?>
		</a>
		<a href="#tab-lookalike" class="nav-tab" data-tab="lookalike" role="tab" aria-selected="false">
			<?php echo esc_html__( 'Ad Postcodes', 'flowatlas-uk-order-map' ); ?>
		</a>
		<a href="#tab-popup" class="nav-tab" data-tab="popup" role="tab" aria-selected="false">
			<?php echo esc_html__( 'Pop-up Finder', 'flowatlas-uk-order-map' ); ?>
		</a>
	</nav>

	<!-- TAB 1: Sales Map -->
	<section class="flowukor-tab-panel flowukor-tab-panel-active" id="flowukor-panel-map" data-panel="map">
		<div class="flowukor-kpi-grid" id="flowukor-map-kpis">
			<div class="flowukor-kpi-card"><span class="flowukor-kpi-label"><?php echo esc_html__( 'UK Orders', 'flowatlas-uk-order-map' ); ?></span><strong class="flowukor-kpi-value" id="flowukor-kpi-orders">—</strong></div>
			<div class="flowukor-kpi-card"><span class="flowukor-kpi-label"><?php echo esc_html__( 'UK Revenue', 'flowatlas-uk-order-map' ); ?></span><strong class="flowukor-kpi-value" id="flowukor-kpi-revenue">—</strong></div>
			<div class="flowukor-kpi-card"><span class="flowukor-kpi-label"><?php echo esc_html__( 'Avg Order Value', 'flowatlas-uk-order-map' ); ?></span><strong class="flowukor-kpi-value" id="flowukor-kpi-aov">—</strong></div>
			<div class="flowukor-kpi-card"><span class="flowukor-kpi-label"><?php echo esc_html__( 'Active UK Districts', 'flowatlas-uk-order-map' ); ?></span><strong class="flowukor-kpi-value" id="flowukor-kpi-districts">—</strong></div>
		</div>

		<div class="flowukor-card">
			<div class="flowukor-card-header">
				<h2><?php echo esc_html__( 'UK Postcode District Order Heatmap', 'flowatlas-uk-order-map' ); ?></h2>
				<div class="flowukor-card-actions">
					<select id="flowukor-map-metric">
						<option value="revenue_gbp"><?php echo esc_html__( 'Bubble Size: Revenue (£)', 'flowatlas-uk-order-map' ); ?></option>
						<option value="order_count"><?php echo esc_html__( 'Bubble Size: Orders', 'flowatlas-uk-order-map' ); ?></option>
						<option value="aov_gbp"><?php echo esc_html__( 'Bubble Size: AOV (£)', 'flowatlas-uk-order-map' ); ?></option>
					</select>
					<select id="flowukor-map-period">
						<option value="90"><?php echo esc_html__( 'Last 90 Days', 'flowatlas-uk-order-map' ); ?></option>
						<option value="365"><?php echo esc_html__( 'Last 365 Days', 'flowatlas-uk-order-map' ); ?></option>
					</select>
				</div>
			</div>
			<div id="flowukor-uk-map-canvas" class="flowukor-map-canvas"></div>
			<p class="flowukor-privacy-note">
				<?php echo esc_html__( 'Zero PII: Only anonymous UK outward postcode districts (e.g. SW11, M1) and aggregated totals are stored or visualised.', 'flowatlas-uk-order-map' ); ?>
			</p>
		</div>

		<div class="flowukor-card">
			<div class="flowukor-card-header">
				<h2><?php echo esc_html__( 'Top UK Postcode Districts', 'flowatlas-uk-order-map' ); ?></h2>
				<button type="button" class="button" id="flowukor-export-map-csv-btn">
					<?php echo esc_html__( 'Export CSV', 'flowatlas-uk-order-map' ); ?>
				</button>
			</div>
			<table class="widefat striped flowukor-table" id="flowukor-top-districts-table">
				<thead>
					<tr>
						<th><?php echo esc_html__( 'District', 'flowatlas-uk-order-map' ); ?></th>
						<th><?php echo esc_html__( 'Town / Area', 'flowatlas-uk-order-map' ); ?></th>
						<th><?php echo esc_html__( 'Orders', 'flowatlas-uk-order-map' ); ?></th>
						<th><?php echo esc_html__( 'Revenue (£)', 'flowatlas-uk-order-map' ); ?></th>
						<th><?php echo esc_html__( 'AOV (£)', 'flowatlas-uk-order-map' ); ?></th>
						<th><?php echo esc_html__( 'ONS Segment', 'flowatlas-uk-order-map' ); ?></th>
					</tr>
				</thead>
				<tbody></tbody>
			</table>
		</div>
	</section>

	<!-- TAB 2: Ad Postcodes (Lookalike + Campaign Lift) -->
	<section class="flowukor-tab-panel" id="flowukor-panel-lookalike" data-panel="lookalike">
		<div class="flowukor-card">
			<div class="flowukor-card-header">
				<h2><?php echo esc_html__( 'ONS Census 2021 Lookalike Ad Postcodes', 'flowatlas-uk-order-map' ); ?></h2>
				<div class="flowukor-card-actions">
					<button type="button" class="button button-primary" id="flowukor-run-lookalike-btn">
						<?php echo esc_html__( 'Find Lookalike Postcodes', 'flowatlas-uk-order-map' ); ?>
					</button>
					<button type="button" class="button" id="flowukor-export-meta-csv-btn">
						<?php echo esc_html__( 'Export Meta / Google CSV', 'flowatlas-uk-order-map' ); ?>
					</button>
				</div>
			</div>
			<div id="flowukor-lookalike-persona" class="flowukor-persona-box"></div>
			<table class="widefat striped flowukor-table" id="flowukor-lookalike-table">
				<thead>
					<tr>
						<th><?php echo esc_html__( 'Target District', 'flowatlas-uk-order-map' ); ?></th>
						<th><?php echo esc_html__( 'Area', 'flowatlas-uk-order-map' ); ?></th>
						<th><?php echo esc_html__( 'Match Score', 'flowatlas-uk-order-map' ); ?></th>
						<th><?php echo esc_html__( 'Dominant Segment', 'flowatlas-uk-order-map' ); ?></th>
						<th><?php echo esc_html__( 'Current Orders', 'flowatlas-uk-order-map' ); ?></th>
					</tr>
				</thead>
				<tbody></tbody>
			</table>
		</div>

		<div class="flowukor-card">
			<div class="flowukor-card-header">
				<h2><?php echo esc_html__( 'Campaign Lift Tracker', 'flowatlas-uk-order-map' ); ?></h2>
			</div>
			<form id="flowukor-campaign-form" class="flowukor-inline-form">
				<input type="text" id="flowukor-campaign-name" placeholder="<?php echo esc_attr__( 'Campaign name (e.g. Q4 Meta Lookalikes)', 'flowatlas-uk-order-map' ); ?>" required />
				<select id="flowukor-campaign-channel">
					<option value="meta"><?php echo esc_html__( 'Meta Ads', 'flowatlas-uk-order-map' ); ?></option>
					<option value="google"><?php echo esc_html__( 'Google Ads', 'flowatlas-uk-order-map' ); ?></option>
				</select>
				<input type="text" id="flowukor-campaign-postcodes" placeholder="<?php echo esc_attr__( 'Postcodes (e.g. SW11, W4, BS8)', 'flowatlas-uk-order-map' ); ?>" required />
				<button type="submit" class="button button-primary"><?php echo esc_html__( 'Save Campaign', 'flowatlas-uk-order-map' ); ?></button>
			</form>
			<div id="flowukor-campaigns-list" class="flowukor-campaigns-list"></div>
		</div>
	</section>

	<!-- TAB 3: Pop-up Finder -->
	<section class="flowukor-tab-panel" id="flowukor-panel-popup" data-panel="popup">
		<div class="flowukor-card">
			<div class="flowukor-card-header">
				<h2><?php echo esc_html__( 'Manual UK Postcode Pop-up & Store Checker', 'flowatlas-uk-order-map' ); ?></h2>
			</div>
			<form id="flowukor-manual-popup-form" class="flowukor-inline-form">
				<input type="text" id="flowukor-manual-postcode" placeholder="<?php echo esc_attr__( 'Enter UK postcode (e.g. SW1A 1AA, M1 1AE)', 'flowatlas-uk-order-map' ); ?>" required />
				<?php if ( is_wp_error( $catalog ) ) : ?>
					<p class="flowukor-privacy-note" id="flowukor-business-types-error">
						<?php echo esc_html__( 'Could not load the trade list.', 'flowatlas-uk-order-map' ); ?>
						<button type="button" class="button" id="flowukor-business-types-retry"><?php echo esc_html__( 'Retry', 'flowatlas-uk-order-map' ); ?></button>
					</p>
				<?php else : ?>
					<select id="flowukor-manual-business-type">
						<?php foreach ( $catalog['items'] as $item ) : ?>
							<?php $item_value = (string) $item['value']; $item_label = (string) $item['short']; ?>
							<option value="<?php echo esc_attr( $item_value ); ?>"<?php selected( $selected_business_type, $item_value ); ?>><?php echo esc_html( $item_label ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
				<button type="submit" class="button button-primary" id="flowukor-manual-check-btn">
					<?php echo esc_html__( 'Score UK Location', 'flowatlas-uk-order-map' ); ?>
				</button>
			</form>
			<div id="flowukor-manual-popup-result" class="flowukor-popup-result"></div>
		</div>

		<div class="flowukor-card">
			<div class="flowukor-card-header">
				<h2><?php echo esc_html__( 'Recommended Pop-up Districts (Online Fans x High-Street Signals)', 'flowatlas-uk-order-map' ); ?></h2>
				<button type="button" class="button" id="flowukor-load-popup-recs-btn">
					<?php echo esc_html__( 'Refresh Recommendations', 'flowatlas-uk-order-map' ); ?>
				</button>
			</div>
			<div id="flowukor-popup-recs-grid" class="flowukor-recs-grid"></div>
		</div>
	</section>

	<footer class="flowukor-footer">
		<p class="flowukor-disclaimer"><?php echo esc_html( flowukor_disclaimer() ); ?></p>
		<p class="flowukor-footer-links">
			<a href="<?php echo esc_url( FLOWUKOR_SITE_URL . '/?src=woo_plugin' ); ?>" target="_blank" rel="noopener noreferrer">FlowAtlas UK</a>
			&middot;
			<a href="<?php echo esc_url( FLOWUKOR_SITE_URL . '/terms' ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Terms', 'flowatlas-uk-order-map' ); ?></a>
			&middot;
			<a href="<?php echo esc_url( FLOWUKOR_SITE_URL . '/privacy' ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Privacy', 'flowatlas-uk-order-map' ); ?></a>
		</p>
	</footer>
</div>