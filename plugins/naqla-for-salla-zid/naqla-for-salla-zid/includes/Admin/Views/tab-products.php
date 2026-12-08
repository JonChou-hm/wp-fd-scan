<?php
/**
 * Zero-Touch Salla & Zid Products Importer Tab (Native XLSX/CSV Upload, Column Mapping & Chunked Progress).
 *
 * @package NaqlaSallaZid\Admin\Views
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$naqla_sz_pre_platform = isset( $_GET['platform'] ) ? sanitize_key( wp_unslash( (string) $_GET['platform'] ) ) : 'auto';
$naqla_sz_imp          = $settings['import'];
$naqla_sz_dl_nonce     = wp_create_nonce( 'naqla_sz_download_nonce' );
$naqla_sz_salla_csv    = add_query_arg( array( 'naqla_sz_download' => 'sample_salla', '_wpnonce' => $naqla_sz_dl_nonce ), admin_url( 'admin.php?page=naqla-for-salla-zid' ) );
$naqla_sz_zid_csv      = add_query_arg( array( 'naqla_sz_download' => 'sample_zid', '_wpnonce' => $naqla_sz_dl_nonce ), admin_url( 'admin.php?page=naqla-for-salla-zid' ) );
?>
<div class="naqla-sz-grid naqla-sz-grid-2">
	<section class="naqla-sz-card">
		<div class="naqla-sz-card-header">
			<h2>📦 <?php echo esc_html( __( 'Step 1: Upload Raw Salla or Zid Products File', 'naqla-for-salla-zid' ) ); ?></h2>
			<span class="naqla-sz-badge naqla-sz-badge-ok"><?php echo esc_html( __( 'Native XLSX + Arabic UTF-8 Healer', 'naqla-for-salla-zid' ) ); ?></span>
		</div>

		<p class="naqla-sz-muted"><?php echo esc_html( __( 'Upload the exact .xlsx or .csv file exported from Salla or Zid without manual edits. Naqla auto-detects the platform, repairs broken Arabic characters, and maps all columns automatically.', 'naqla-for-salla-zid' ) ); ?></p>

		<form id="naqla-sz-upload-form" data-entity="products" enctype="multipart/form-data">
			<div class="naqla-sz-field">
				<label><?php echo esc_html( __( 'Source Platform', 'naqla-for-salla-zid' ) ); ?></label>
				<select name="platform" id="naqla-sz-platform-select">
					<option value="auto" <?php selected( $naqla_sz_pre_platform, 'auto' ); ?>>🤖 <?php echo esc_html( __( 'Auto-Detect (Salla or Zid)', 'naqla-for-salla-zid' ) ); ?></option>
					<option value="salla" <?php selected( $naqla_sz_pre_platform, 'salla' ); ?>>🛍️ <?php echo esc_html( __( 'Salla (سلة)', 'naqla-for-salla-zid' ) ); ?></option>
					<option value="zid" <?php selected( $naqla_sz_pre_platform, 'zid' ); ?>>🟣 <?php echo esc_html( __( 'Zid (زد)', 'naqla-for-salla-zid' ) ); ?></option>
				</select>
			</div>

			<label class="naqla-sz-dropzone" for="naqla-sz-file-input">
				<div class="naqla-sz-dropzone-icon">📂</div>
				<div class="naqla-sz-dropzone-title"><?php echo esc_html( __( 'Click to select or drop your Salla / Zid file (.xlsx or .csv)', 'naqla-for-salla-zid' ) ); ?></div>
				<div class="naqla-sz-small-desc" id="naqla-sz-file-chosen"><?php echo esc_html( __( 'Supports Arabic & English headers, Variable Options, SEO Meta & Multiple Images', 'naqla-for-salla-zid' ) ); ?></div>
				<input type="file" id="naqla-sz-file-input" name="file" accept=".csv,.xlsx,.tsv,.txt" required />
			</label>

			<div class="naqla-sz-btn-row" style="margin-top:14px;">
				<button type="submit" class="naqla-sz-btn naqla-sz-btn-primary" id="naqla-sz-btn-analyze">
					🔍 <?php echo esc_html( __( 'Analyze File & Preview Mapping', 'naqla-for-salla-zid' ) ); ?>
				</button>
				<a href="<?php echo esc_url( $naqla_sz_salla_csv ); ?>" class="naqla-sz-btn naqla-sz-btn-sm">⬇️ <?php echo esc_html( __( 'Salla Sample', 'naqla-for-salla-zid' ) ); ?></a>
				<a href="<?php echo esc_url( $naqla_sz_zid_csv ); ?>" class="naqla-sz-btn naqla-sz-btn-sm">⬇️ <?php echo esc_html( __( 'Zid Sample', 'naqla-for-salla-zid' ) ); ?></a>
			</div>
		</form>
	</section>

	<section class="naqla-sz-card">
		<div class="naqla-sz-card-header">
			<h2>🎛️ <?php echo esc_html( __( 'Import & Optimization Options', 'naqla-for-salla-zid' ) ); ?></h2>
		</div>

		<form class="naqla-sz-settings-form">
			<div class="naqla-sz-form-grid">
				<div class="naqla-sz-field">
					<label><?php echo esc_html( __( 'Batch Size (Products per Chunk)', 'naqla-for-salla-zid' ) ); ?></label>
					<input type="number" min="5" max="60" name="import[batch_size]" value="<?php echo esc_attr( (string) $naqla_sz_imp['batch_size'] ); ?>" />
				</div>
				<div class="naqla-sz-field">
					<label><?php echo esc_html( __( 'Imported Product Status', 'naqla-for-salla-zid' ) ); ?></label>
					<select name="import[product_status]">
						<option value="publish" <?php selected( (string) $naqla_sz_imp['product_status'], 'publish' ); ?>><?php echo esc_html( __( 'Published', 'naqla-for-salla-zid' ) ); ?></option>
						<option value="draft" <?php selected( (string) $naqla_sz_imp['product_status'], 'draft' ); ?>><?php echo esc_html( __( 'Draft (Review First)', 'naqla-for-salla-zid' ) ); ?></option>
					</select>
				</div>
			</div>

			<div class="naqla-sz-check-stack">
				<label class="naqla-sz-switch">
					<input type="checkbox" name="import[update_existing]" value="1" <?php checked( ! empty( $naqla_sz_imp['update_existing'] ) ); ?> />
					<span><?php echo esc_html( __( 'Update existing products matched by SKU / Remote ID', 'naqla-for-salla-zid' ) ); ?></span>
				</label>
				<label class="naqla-sz-switch">
					<input type="checkbox" name="import[download_images]" value="1" <?php checked( ! empty( $naqla_sz_imp['download_images'] ) ); ?> />
					<span><?php echo esc_html( __( 'Download remote Salla/Zid images locally into WordPress Media Library', 'naqla-for-salla-zid' ) ); ?></span>
				</label>
				<label class="naqla-sz-switch">
					<input type="checkbox" name="import[convert_webp]" value="1" <?php checked( ! empty( $naqla_sz_imp['convert_webp'] ) ); ?> />
					<span><?php echo esc_html( __( 'Convert downloaded images automatically to fast WebP', 'naqla-for-salla-zid' ) ); ?></span>
				</label>
				<label class="naqla-sz-switch">
					<input type="checkbox" name="import[import_seo_meta]" value="1" <?php checked( ! empty( $naqla_sz_imp['import_seo_meta'] ) ); ?> />
					<span><?php echo esc_html( __( 'Import SEO Title & Meta Description directly to Rank Math & Yoast SEO', 'naqla-for-salla-zid' ) ); ?></span>
				</label>
				<label class="naqla-sz-switch">
					<input type="checkbox" name="import[create_301_redirects]" value="1" <?php checked( ! empty( $naqla_sz_imp['create_301_redirects'] ) ); ?> />
					<span><?php echo esc_html( __( 'Auto-generate 301 SEO Redirects (/p{id} for Salla, /products/ for Zid)', 'naqla-for-salla-zid' ) ); ?></span>
				</label>
			</div>

			<button type="submit" class="naqla-sz-btn naqla-sz-btn-primary">💾 <?php echo esc_html( __( 'Save Import Options', 'naqla-for-salla-zid' ) ); ?></button>
		</form>
	</section>
</div>

<section class="naqla-sz-card" id="naqla-sz-stage-panel" style="display:none;">
	<div class="naqla-sz-card-header">
		<h2>✨ <?php echo esc_html( __( 'Step 2: Review Auto-Detected Columns & Start Import', 'naqla-for-salla-zid' ) ); ?></h2>
		<span class="naqla-sz-badge naqla-sz-badge-ok" id="naqla-sz-detected-badge"></span>
	</div>

	<div id="naqla-sz-stage-summary" class="naqla-sz-alert-box naqla-sz-alert-info"></div>

	<div class="naqla-sz-mapping-grid" id="naqla-sz-mapping-grid"></div>

	<div class="naqla-sz-check-stack">
		<label class="naqla-sz-switch">
			<input type="checkbox" id="naqla-sz-dry-run-toggle" value="1" />
			<span>🧪 <?php echo esc_html( __( 'Dry Run Mode (Test with first 10 items only — safe 1-Click Rollback)', 'naqla-for-salla-zid' ) ); ?></span>
		</label>
	</div>

	<div class="naqla-sz-btn-row">
		<button type="button" class="naqla-sz-btn naqla-sz-btn-primary" id="naqla-sz-btn-run-import">▶️ <?php echo esc_html( __( 'Start Chunked Import Now', 'naqla-for-salla-zid' ) ); ?></button>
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
