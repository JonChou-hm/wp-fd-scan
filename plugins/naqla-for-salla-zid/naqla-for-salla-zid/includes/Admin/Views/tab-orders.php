<?php
/**
 * Orders (HPOS), Customers & Coupons Importer Tab for Salla and Zid.
 *
 * @package NaqlaSallaZid\Admin\Views
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="naqla-sz-card">
	<div class="naqla-sz-card-header">
		<h2>🧾 <?php echo esc_html( __( 'Import Historical Orders (HPOS), Customers & Discount Coupons', 'naqla-for-salla-zid' ) ); ?></h2>
		<span class="naqla-sz-badge naqla-sz-badge-ok"><?php echo esc_html( __( 'WooCommerce Default Importer Does Not Support This!', 'naqla-for-salla-zid' ) ); ?></span>
	</div>

	<p class="naqla-sz-muted"><?php echo esc_html( __( 'Select the data type exported from Salla or Zid, upload the raw Excel/CSV file, verify the auto-mapped Arabic/English columns, and run the safe chunked import.', 'naqla-for-salla-zid' ) ); ?></p>

	<form id="naqla-sz-upload-form" data-entity-dynamic="1" enctype="multipart/form-data">
		<div class="naqla-sz-form-grid">
			<div class="naqla-sz-field">
				<label><?php echo esc_html( __( 'Data Type to Import', 'naqla-for-salla-zid' ) ); ?></label>
				<select name="entity_type" id="naqla-sz-entity-select">
					<option value="orders">🧾 <?php echo esc_html( __( 'Historical Orders (HPOS + Arabic Status Map)', 'naqla-for-salla-zid' ) ); ?></option>
					<option value="customers">👥 <?php echo esc_html( __( 'Customers List (Name, Email, Phone, City)', 'naqla-for-salla-zid' ) ); ?></option>
					<option value="coupons">🎟️ <?php echo esc_html( __( 'Discount Coupons (Percent & Fixed)', 'naqla-for-salla-zid' ) ); ?></option>
				</select>
			</div>

			<div class="naqla-sz-field">
				<label><?php echo esc_html( __( 'Source Platform', 'naqla-for-salla-zid' ) ); ?></label>
				<select name="platform" id="naqla-sz-platform-select">
					<option value="salla">🛍️ <?php echo esc_html( __( 'Salla (سلة)', 'naqla-for-salla-zid' ) ); ?></option>
					<option value="zid">🟣 <?php echo esc_html( __( 'Zid (زد)', 'naqla-for-salla-zid' ) ); ?></option>
				</select>
			</div>
		</div>

		<label class="naqla-sz-dropzone" for="naqla-sz-file-input">
			<div class="naqla-sz-dropzone-icon">📊</div>
			<div class="naqla-sz-dropzone-title"><?php echo esc_html( __( 'Select Salla / Zid Orders, Customers, or Coupons Export (.xlsx / .csv)', 'naqla-for-salla-zid' ) ); ?></div>
			<div class="naqla-sz-small-desc" id="naqla-sz-file-chosen"><?php echo esc_html( __( 'Automatic Arabic status mapping (تم التنفيذ، قيد التنفيذ، ملغي، مسترجع) & original dates preserved', 'naqla-for-salla-zid' ) ); ?></div>
			<input type="file" id="naqla-sz-file-input" name="file" accept=".csv,.xlsx,.tsv,.txt" required />
		</label>

		<div class="naqla-sz-btn-row" style="margin-top:14px;">
			<button type="submit" class="naqla-sz-btn naqla-sz-btn-primary" id="naqla-sz-btn-analyze">
				🔍 <?php echo esc_html( __( 'Analyze & Map Columns', 'naqla-for-salla-zid' ) ); ?>
			</button>
		</div>
	</form>
</section>

<section class="naqla-sz-card" id="naqla-sz-stage-panel" style="display:none;">
	<div class="naqla-sz-card-header">
		<h2>✨ <?php echo esc_html( __( 'Review Mapped Columns & Run Import', 'naqla-for-salla-zid' ) ); ?></h2>
		<span class="naqla-sz-badge naqla-sz-badge-ok" id="naqla-sz-detected-badge"></span>
	</div>

	<div id="naqla-sz-stage-summary" class="naqla-sz-alert-box naqla-sz-alert-info"></div>
	<div class="naqla-sz-mapping-grid" id="naqla-sz-mapping-grid"></div>

	<div class="naqla-sz-check-stack">
		<label class="naqla-sz-switch">
			<input type="checkbox" id="naqla-sz-dry-run-toggle" value="1" />
			<span>🧪 <?php echo esc_html( __( 'Dry Run Mode (First 10 rows only)', 'naqla-for-salla-zid' ) ); ?></span>
		</label>
	</div>

	<div class="naqla-sz-btn-row">
		<button type="button" class="naqla-sz-btn naqla-sz-btn-primary" id="naqla-sz-btn-run-import">▶️ <?php echo esc_html( __( 'Start Import Now', 'naqla-for-salla-zid' ) ); ?></button>
		<button type="button" class="naqla-sz-btn naqla-sz-btn-danger" id="naqla-sz-btn-stop-import" style="display:none;">⏹️ <?php echo esc_html( __( 'Stop', 'naqla-for-salla-zid' ) ); ?></button>
	</div>

	<div id="naqla-sz-progress-panel" class="naqla-sz-progress-panel" style="display:none;">
		<div class="naqla-sz-progress-head">
			<strong id="naqla-sz-progress-label"><?php echo esc_html( __( 'Importing...', 'naqla-for-salla-zid' ) ); ?></strong>
			<span id="naqla-sz-progress-pct">0%</span>
		</div>
		<div class="naqla-sz-progress-track">
			<div class="naqla-sz-progress-fill" id="naqla-sz-progress-fill" style="width:0%;"></div>
		</div>
		<div class="naqla-sz-progress-counters">
			<span>✅ <?php echo esc_html( __( 'Created', 'naqla-for-salla-zid' ) ); ?>: <strong id="naqla-sz-cnt-created">0</strong></span>
			<span>🔄 <?php echo esc_html( __( 'Updated', 'naqla-for-salla-zid' ) ); ?>: <strong id="naqla-sz-cnt-updated">0</strong></span>
			<span>⏭️ <?php echo esc_html( __( 'Skipped', 'naqla-for-salla-zid' ) ); ?>: <strong id="naqla-sz-cnt-skipped">0</strong></span>
			<span>❌ <?php echo esc_html( __( 'Failed', 'naqla-for-salla-zid' ) ); ?>: <strong id="naqla-sz-cnt-failed">0</strong></span>
		</div>
		<div id="naqla-sz-live-feed" class="naqla-sz-live-feed"></div>
	</div>
</section>
