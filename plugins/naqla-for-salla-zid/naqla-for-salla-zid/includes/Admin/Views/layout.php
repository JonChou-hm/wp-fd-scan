<?php
/**
 * Main Admin Layout Shell for Naqla Store Migrator for Salla and Zid.
 *
 * @package NaqlaSallaZid\Admin\Views
 * @var string               $tab
 * @var array<string, mixed> $settings
 * @var array<string, int>   $stats
 * @var array<string, mixed> $readiness
 * @var bool                 $is_rtl
 * @var bool                 $wc_active
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

( static function ( array $ctx ): void {
	$tab         = $ctx['tab'];
	$settings    = $ctx['settings'];
	$stats       = $ctx['stats'];
	$readiness   = $ctx['readiness'];
	$is_rtl      = $ctx['is_rtl'];
	$wc_active   = $ctx['wc_active'];
	$theme_class = ( 'dark' === ( $settings['general']['theme_mode'] ?? 'light' ) ) ? 'naqla-sz-dark' : '';
	$dir_attr    = $is_rtl ? 'rtl' : 'ltr';
	$score       = (int) ( $readiness['score'] ?? 0 );

	$tabs = array(
		'dashboard' => array( 'icon' => '📊', 'label' => __( 'Dashboard', 'naqla-for-salla-zid' ) ),
		'products'  => array( 'icon' => '📦', 'label' => __( 'Products Importer', 'naqla-for-salla-zid' ) ),
		'orders'    => array( 'icon' => '🧾', 'label' => __( 'Orders, Customers & Coupons', 'naqla-for-salla-zid' ) ),
		'redirects' => array( 'icon' => '🔗', 'label' => __( 'SEO 301 & Sitemap', 'naqla-for-salla-zid' ) ),
		'logs'      => array( 'icon' => '⏪', 'label' => __( 'Batches & Rollback', 'naqla-for-salla-zid' ) ),
		'settings'  => array( 'icon' => '⚙️', 'label' => __( 'Readiness & Settings', 'naqla-for-salla-zid' ) ),
	);
	?>
<div class="wrap naqla-sz-app <?php echo esc_attr( $theme_class ); ?>" dir="<?php echo esc_attr( $dir_attr ); ?>">
	<header class="naqla-sz-topbar">
		<div class="naqla-sz-brand-wrap">
			<div class="naqla-sz-brand-icon" aria-hidden="true">⇄</div>
			<div>
				<h1 class="naqla-sz-brand-title">
					<?php echo esc_html( __( 'Naqla Store Migrator for Salla and Zid', 'naqla-for-salla-zid' ) ); ?>
					<span class="naqla-sz-ver">v<?php echo esc_html( NAQLA_SZ_VERSION ); ?></span>
				</h1>
				<p class="naqla-sz-brand-sub"><?php echo esc_html( __( 'Zero-Touch Salla & Zid Excel/CSV Migration, Arabic Encoding Healer, Variable Products, WebP Images & SEO 301 Redirects', 'naqla-for-salla-zid' ) ); ?></p>
			</div>
		</div>

		<div class="naqla-sz-topbar-actions">
			<span class="naqla-sz-pill <?php echo $score >= 70 ? 'naqla-sz-pill-ok' : 'naqla-sz-pill-warn'; ?>">
				<span class="naqla-sz-dot"></span>
				<?php echo esc_html( __( 'Store Readiness', 'naqla-for-salla-zid' ) ); ?>: <strong><?php echo esc_html( (string) $score ); ?>%</strong>
			</span>

			<a href="<?php echo esc_url( admin_url( 'admin.php?page=naqla-for-salla-zid&tab=products' ) ); ?>" class="naqla-sz-btn naqla-sz-btn-primary">
				📦 <?php echo esc_html( __( 'Import Salla / Zid File', 'naqla-for-salla-zid' ) ); ?>
			</a>
		</div>
	</header>

	<?php if ( ! $wc_active ) : ?>
		<div class="naqla-sz-alert-box naqla-sz-alert-danger">
			<strong>⚠️ <?php echo esc_html( __( 'WooCommerce is not active!', 'naqla-for-salla-zid' ) ); ?></strong>
			<?php echo esc_html( __( 'Please install and activate WooCommerce before migrating your Salla or Zid store.', 'naqla-for-salla-zid' ) ); ?>
		</div>
	<?php endif; ?>

	<nav class="naqla-sz-nav" aria-label="Naqla Salla & Zid Navigation">
		<?php foreach ( $tabs as $slug => $meta ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=naqla-for-salla-zid&tab=' . $slug ) ); ?>"
			   class="naqla-sz-nav-item <?php echo $tab === $slug ? 'is-active' : ''; ?>">
				<span><?php echo esc_html( $meta['icon'] ); ?></span>
				<span><?php echo esc_html( $meta['label'] ); ?></span>
				<?php if ( 'redirects' === $slug && $stats['redirects'] > 0 ) : ?>
					<span class="naqla-sz-nav-badge"><?php echo esc_html( (string) $stats['redirects'] ); ?></span>
				<?php endif; ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<div id="naqla-sz-toast-area" class="naqla-sz-toast-area"></div>

	<main class="naqla-sz-main">
		<?php
		$view_file = NAQLA_SZ_DIR . 'includes/Admin/Views/tab-' . $tab . '.php';
		if ( is_readable( $view_file ) ) {
			require $view_file;
		}
		?>
	</main>

	<footer class="naqla-sz-footer">
		<span>
			<?php echo esc_html( __( 'Naqla Store Migrator for Salla and Zid', 'naqla-for-salla-zid' ) ); ?> ·
			<?php echo esc_html( __( 'Built by', 'naqla-for-salla-zid' ) ); ?>
			<a href="https://ahmed-abdelhamed.com/" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $is_rtl ? 'أحمد عبدالحميد' : 'Ahmed Abdelhamed' ); ?></a>
		</span>
		<a href="<?php echo esc_url( NAQLA_SZ_PLUGIN_URI ); ?>" target="_blank" rel="noopener noreferrer">
			<?php echo esc_html( __( 'Official Guide & Documentation', 'naqla-for-salla-zid' ) ); ?>
		</a>
	</footer>
</div>
	<?php
} )( get_defined_vars() );
