<?php
/**
 * Dashboard Overview Tab for Naqla Store Migrator for Salla and Zid.
 *
 * @package NaqlaSallaZid\Admin\Views
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$naqla_sz_dl_nonce    = wp_create_nonce( 'naqla_sz_download_nonce' );
$naqla_sz_salla_csv   = add_query_arg( array( 'naqla_sz_download' => 'sample_salla', '_wpnonce' => $naqla_sz_dl_nonce ), admin_url( 'admin.php?page=naqla-for-salla-zid' ) );
$naqla_sz_zid_csv     = add_query_arg( array( 'naqla_sz_download' => 'sample_zid', '_wpnonce' => $naqla_sz_dl_nonce ), admin_url( 'admin.php?page=naqla-for-salla-zid' ) );
?>
<div class="naqla-sz-grid naqla-sz-grid-4">
	<div class="naqla-sz-card naqla-sz-kpi-card">
		<div class="naqla-sz-kpi-head"><?php echo esc_html( __( 'Migrated Products', 'naqla-for-salla-zid' ) ); ?></div>
		<div class="naqla-sz-kpi-num naqla-sz-text-primary"><?php echo esc_html( (string) $stats['products'] ); ?></div>
		<div class="naqla-sz-kpi-foot">
			<?php echo esc_html( __( 'Salla', 'naqla-for-salla-zid' ) ); ?>: <strong><?php echo esc_html( (string) $stats['salla_count'] ); ?></strong> ·
			<?php echo esc_html( __( 'Zid', 'naqla-for-salla-zid' ) ); ?>: <strong><?php echo esc_html( (string) $stats['zid_count'] ); ?></strong>
		</div>
	</div>

	<div class="naqla-sz-card naqla-sz-kpi-card">
		<div class="naqla-sz-kpi-head"><?php echo esc_html( __( 'Product Variations', 'naqla-for-salla-zid' ) ); ?></div>
		<div class="naqla-sz-kpi-num"><?php echo esc_html( (string) $stats['variations'] ); ?></div>
		<div class="naqla-sz-kpi-foot"><?php echo esc_html( __( 'Colors, sizes & custom options', 'naqla-for-salla-zid' ) ); ?></div>
	</div>

	<div class="naqla-sz-card naqla-sz-kpi-card">
		<div class="naqla-sz-kpi-head"><?php echo esc_html( __( 'Orders, Customers & Coupons', 'naqla-for-salla-zid' ) ); ?></div>
		<div class="naqla-sz-kpi-num"><?php echo esc_html( (string) ( $stats['orders'] + $stats['customers'] + $stats['coupons'] ) ); ?></div>
		<div class="naqla-sz-kpi-foot">
			<?php echo esc_html( __( 'Orders', 'naqla-for-salla-zid' ) ); ?>: <strong><?php echo esc_html( (string) $stats['orders'] ); ?></strong> ·
			<?php echo esc_html( __( 'Customers', 'naqla-for-salla-zid' ) ); ?>: <strong><?php echo esc_html( (string) $stats['customers'] ); ?></strong>
		</div>
	</div>

	<div class="naqla-sz-card naqla-sz-kpi-card">
		<div class="naqla-sz-kpi-head"><?php echo esc_html( __( 'Active 301 SEO Redirects', 'naqla-for-salla-zid' ) ); ?></div>
		<div class="naqla-sz-kpi-num naqla-sz-text-gold"><?php echo esc_html( (string) $stats['redirects'] ); ?></div>
		<div class="naqla-sz-kpi-foot"><?php echo esc_html( __( 'Saved Google Visits', 'naqla-for-salla-zid' ) ); ?>: <strong><?php echo esc_html( (string) $stats['redirect_hits'] ); ?></strong></div>
	</div>
</div>

<div class="naqla-sz-grid naqla-sz-grid-2">
	<section class="naqla-sz-card naqla-sz-platform-card naqla-sz-card-salla">
		<div class="naqla-sz-card-header">
			<h2>🛍️ <?php echo esc_html( __( 'Migrate from Salla (سلة)', 'naqla-for-salla-zid' ) ); ?></h2>
			<span class="naqla-sz-badge naqla-sz-badge-salla">XLSX / CSV</span>
		</div>
		<ol class="naqla-sz-steps-list">
			<li><?php echo esc_html( __( 'In Salla Dashboard, go to Products -> Services -> Export Products (Excel or CSV).', 'naqla-for-salla-zid' ) ); ?></li>
			<li><?php echo esc_html( __( 'Do NOT open or edit the file in Excel — upload it raw directly into Naqla!', 'naqla-for-salla-zid' ) ); ?></li>
			<li><?php echo esc_html( __( 'Naqla repairs Arabic UTF-8 encoding, extracts variations, downloads WebP images, imports Rank Math/Yoast SEO meta & creates /p{id} 301 redirects.', 'naqla-for-salla-zid' ) ); ?></li>
		</ol>
		<div class="naqla-sz-btn-row" style="margin-top:14px;">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=naqla-for-salla-zid&tab=products&platform=salla' ) ); ?>" class="naqla-sz-btn naqla-sz-btn-primary">
				🚀 <?php echo esc_html( __( 'Import Salla Store', 'naqla-for-salla-zid' ) ); ?>
			</a>
			<a href="<?php echo esc_url( $naqla_sz_salla_csv ); ?>" class="naqla-sz-btn">⬇️ <?php echo esc_html( __( 'Download Salla Sample CSV', 'naqla-for-salla-zid' ) ); ?></a>
		</div>
	</section>

	<section class="naqla-sz-card naqla-sz-platform-card naqla-sz-card-zid">
		<div class="naqla-sz-card-header">
			<h2>🟣 <?php echo esc_html( __( 'Migrate from Zid (زد)', 'naqla-for-salla-zid' ) ); ?></h2>
			<span class="naqla-sz-badge naqla-sz-badge-zid">XLSX / CSV</span>
		</div>
		<ol class="naqla-sz-steps-list">
			<li><?php echo esc_html( __( 'In Zid Dashboard, go to Products -> Export Products (or Settings -> Export Requests).', 'naqla-for-salla-zid' ) ); ?></li>
			<li><?php echo esc_html( __( 'Upload the raw Zid file directly — Naqla detects parent_sku variations & option1/option2/option3 columns automatically.', 'naqla-for-salla-zid' ) ); ?></li>
			<li><?php echo esc_html( __( 'Import Products, Historical Orders (HPOS), Customers, Coupons & preserve /products/ 301 SEO redirects.', 'naqla-for-salla-zid' ) ); ?></li>
		</ol>
		<div class="naqla-sz-btn-row" style="margin-top:14px;">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=naqla-for-salla-zid&tab=products&platform=zid' ) ); ?>" class="naqla-sz-btn naqla-sz-btn-primary">
				🚀 <?php echo esc_html( __( 'Import Zid Store', 'naqla-for-salla-zid' ) ); ?>
			</a>
			<a href="<?php echo esc_url( $naqla_sz_zid_csv ); ?>" class="naqla-sz-btn">⬇️ <?php echo esc_html( __( 'Download Zid Sample CSV', 'naqla-for-salla-zid' ) ); ?></a>
		</div>
	</section>
</div>

<section class="naqla-sz-card">
	<div class="naqla-sz-card-header">
		<h2>🇸🇦 <?php echo esc_html( __( 'Post-Migration GCC Store Readiness Score', 'naqla-for-salla-zid' ) ); ?> — <?php echo esc_html( (string) $readiness['score'] ); ?>%</h2>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=naqla-for-salla-zid&tab=settings' ) ); ?>" class="naqla-sz-btn naqla-sz-btn-sm"><?php echo esc_html( __( 'View Full Checklist', 'naqla-for-salla-zid' ) ); ?></a>
	</div>

	<div class="naqla-sz-readiness-strip">
		<?php foreach ( (array) $readiness['checks'] as $naqla_sz_chk ) : ?>
			<div class="naqla-sz-chk-pill <?php echo ! empty( $naqla_sz_chk['pass'] ) ? 'is-pass' : 'is-warn'; ?>">
				<span><?php echo ! empty( $naqla_sz_chk['pass'] ) ? '✅' : '⚠️'; ?></span>
				<span><?php echo esc_html( (string) $naqla_sz_chk['title'] ); ?></span>
			</div>
		<?php endforeach; ?>
	</div>
</section>
