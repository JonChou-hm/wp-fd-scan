<?php
/**
 * SEO 301 Redirects & Salla/Zid Old Sitemap Auto-Matcher Tab.
 *
 * @package NaqlaSallaZid\Admin\Views
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use NaqlaSallaZid\SEO\RedirectManager;

$naqla_sz_redirects   = RedirectManager::list_redirects( 150 );
$naqla_sz_dl_nonce    = wp_create_nonce( 'naqla_sz_download_nonce' );
$naqla_sz_rm_csv_url  = add_query_arg( array( 'naqla_sz_download' => 'redirects_rankmath', '_wpnonce' => $naqla_sz_dl_nonce ), admin_url( 'admin.php?page=naqla-for-salla-zid' ) );
$naqla_sz_std_csv_url = add_query_arg( array( 'naqla_sz_download' => 'redirects_csv', '_wpnonce' => $naqla_sz_dl_nonce ), admin_url( 'admin.php?page=naqla-for-salla-zid' ) );
$naqla_sz_red_cfg     = $settings['redirects'];
?>
<div class="naqla-sz-grid naqla-sz-grid-2">
	<section class="naqla-sz-card">
		<div class="naqla-sz-card-header">
			<h2>🗺️ <?php echo esc_html( __( 'Old Salla / Zid Sitemap 301 Auto-Matcher', 'naqla-for-salla-zid' ) ); ?></h2>
			<span class="naqla-sz-badge naqla-sz-badge-ok">SEO Shield</span>
		</div>

		<p class="naqla-sz-muted"><?php echo esc_html( __( 'Enter your old Salla or Zid sitemap.xml URL before cancelling your old store. Naqla matches old /p{id} and Arabic product slugs against your new WooCommerce products and activates 301 redirects automatically.', 'naqla-for-salla-zid' ) ); ?></p>

		<form id="naqla-sz-sitemap-form">
			<div class="naqla-sz-field">
				<label><?php echo esc_html( __( 'Old Store Sitemap URL', 'naqla-for-salla-zid' ) ); ?></label>
				<input type="url" name="sitemap_url" required placeholder="https://oldstore.sa/sitemap.xml" dir="ltr" />
			</div>
			<div class="naqla-sz-field">
				<label><?php echo esc_html( __( 'Source Platform', 'naqla-for-salla-zid' ) ); ?></label>
				<select name="platform">
					<option value="salla">🛍️ <?php echo esc_html( __( 'Salla (سلة)', 'naqla-for-salla-zid' ) ); ?></option>
					<option value="zid">🟣 <?php echo esc_html( __( 'Zid (زد)', 'naqla-for-salla-zid' ) ); ?></option>
				</select>
			</div>
			<button type="submit" class="naqla-sz-btn naqla-sz-btn-primary" id="naqla-sz-btn-scan-sitemap">🔎 <?php echo esc_html( __( 'Scan Sitemap & Generate 301 Rules', 'naqla-for-salla-zid' ) ); ?></button>
		</form>
		<div id="naqla-sz-sitemap-result" class="naqla-sz-alert-box" style="display:none;"></div>
	</section>

	<section class="naqla-sz-card">
		<div class="naqla-sz-card-header">
			<h2>🔗 <?php echo esc_html( __( 'Manual 301 Redirect & Engine Controls', 'naqla-for-salla-zid' ) ); ?></h2>
		</div>

		<form id="naqla-sz-add-redirect-form">
			<div class="naqla-sz-field">
				<label><?php echo esc_html( __( 'Old Salla / Zid Path', 'naqla-for-salla-zid' ) ); ?></label>
				<input type="text" name="source_path" required placeholder="/p105421" dir="ltr" />
			</div>
			<div class="naqla-sz-field">
				<label><?php echo esc_html( __( 'New WooCommerce URL', 'naqla-for-salla-zid' ) ); ?></label>
				<input type="url" name="target_url" required placeholder="<?php echo esc_attr( home_url( '/product/abaya-linen/' ) ); ?>" dir="ltr" />
			</div>
			<div class="naqla-sz-btn-row">
				<button type="submit" class="naqla-sz-btn naqla-sz-btn-primary">➕ <?php echo esc_html( __( 'Add 301 Rule', 'naqla-for-salla-zid' ) ); ?></button>
				<a href="<?php echo esc_url( $naqla_sz_rm_csv_url ); ?>" class="naqla-sz-btn">⬇️ <?php echo esc_html( __( 'Export for Rank Math', 'naqla-for-salla-zid' ) ); ?></a>
				<a href="<?php echo esc_url( $naqla_sz_std_csv_url ); ?>" class="naqla-sz-btn">⬇️ <?php echo esc_html( __( 'Export CSV', 'naqla-for-salla-zid' ) ); ?></a>
			</div>
		</form>

		<hr class="naqla-sz-hr" />

		<form class="naqla-sz-settings-form">
			<label class="naqla-sz-switch" style="margin-bottom:10px;">
				<input type="checkbox" name="redirects[enabled]" value="1" <?php checked( ! empty( $naqla_sz_red_cfg['enabled'] ) ); ?> />
				<span><strong><?php echo esc_html( __( 'Enable Built-in 301 Redirect Engine (Keep plugin active to protect SEO)', 'naqla-for-salla-zid' ) ); ?></strong></span>
			</label>
			<button type="submit" class="naqla-sz-btn naqla-sz-btn-sm">💾 <?php echo esc_html( __( 'Save', 'naqla-for-salla-zid' ) ); ?></button>
		</form>
	</section>
</div>

<section class="naqla-sz-card">
	<div class="naqla-sz-card-header">
		<h2>📋 <?php echo esc_html( __( 'Active 301 Redirects', 'naqla-for-salla-zid' ) ); ?> (<?php echo esc_html( (string) count( $naqla_sz_redirects ) ); ?>)</h2>
	</div>

	<?php if ( empty( $naqla_sz_redirects ) ) : ?>
		<div class="naqla-sz-empty-ok">
			<div class="naqla-sz-empty-icon">🔗</div>
			<p class="naqla-sz-muted"><?php echo esc_html( __( 'No 301 redirects recorded yet. Import products or scan your old store sitemap above.', 'naqla-for-salla-zid' ) ); ?></p>
		</div>
	<?php else : ?>
		<div class="naqla-sz-table-wrap">
			<table class="naqla-sz-table">
				<thead>
					<tr>
						<th><?php echo esc_html( __( 'Platform', 'naqla-for-salla-zid' ) ); ?></th>
						<th><?php echo esc_html( __( 'Old Path', 'naqla-for-salla-zid' ) ); ?></th>
						<th><?php echo esc_html( __( 'New WooCommerce URL', 'naqla-for-salla-zid' ) ); ?></th>
						<th><?php echo esc_html( __( 'Hits', 'naqla-for-salla-zid' ) ); ?></th>
						<th><?php echo esc_html( __( 'Action', 'naqla-for-salla-zid' ) ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $naqla_sz_redirects as $naqla_sz_r ) : ?>
						<tr>
							<td><span class="naqla-sz-badge naqla-sz-badge-<?php echo esc_attr( (string) $naqla_sz_r['platform'] ); ?>"><?php echo esc_html( strtoupper( (string) $naqla_sz_r['platform'] ) ); ?></span></td>
							<td dir="ltr"><code><?php echo esc_html( (string) $naqla_sz_r['source_path'] ); ?></code></td>
							<td dir="ltr"><a href="<?php echo esc_url( (string) $naqla_sz_r['target_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) $naqla_sz_r['target_url'] ); ?></a></td>
							<td><strong><?php echo esc_html( (string) $naqla_sz_r['hits'] ); ?></strong></td>
							<td>
								<button type="button" class="naqla-sz-btn naqla-sz-btn-xs naqla-sz-btn-danger naqla-sz-del-redirect" data-id="<?php echo esc_attr( (string) $naqla_sz_r['id'] ); ?>">🗑️</button>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>
