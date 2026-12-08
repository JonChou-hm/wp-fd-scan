<?php defined( 'ABSPATH' ) || exit;
$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'of4301';
$tabs = [
	'of4301'           => [ 'label' => __( 'Dashboard',      'onlinefotka-404-to-301-redirect' ), 'icon' => 'dashboard'      ],
	'of4301-logs'      => [ 'label' => __( 'Error Logs',     'onlinefotka-404-to-301-redirect' ), 'icon' => 'logs'           ],
	'of4301-redirects' => [ 'label' => __( 'Redirect Rules', 'onlinefotka-404-to-301-redirect' ), 'icon' => 'redirects'      ],
	'of4301-settings'  => [ 'label' => __( 'Settings',       'onlinefotka-404-to-301-redirect' ), 'icon' => 'settings'       ],
	'of4301-gsc'       => [ 'label' => __( 'Search Console', 'onlinefotka-404-to-301-redirect' ), 'icon' => 'search-console' ],
];
?>
<div class="of4301-header">
	<div class="of4301-header-top">
		<div class="of4301-logo">
			<span class="of4301-logo-icon"><?php OF4301_Icons::render( 'logo', 26 ); ?></span>
			<div>
				<strong><?php esc_html_e( 'Onlinefotka 404 to 301 Redirect', 'onlinefotka-404-to-301-redirect' ); ?></strong>
				<span class="of4301-version">v<?php echo esc_html( OF4301_VERSION ); ?></span>
			</div>
		</div>
		<div class="of4301-header-badges">
			<?php if ( ! get_option( 'of4301_redirect_enabled', '1' ) ) : ?>
				<span class="of4301-badge of4301-badge--red"><?php OF4301_Icons::render( 'close', 11 ); ?> <?php esc_html_e( 'Redirect OFF', 'onlinefotka-404-to-301-redirect' ); ?></span>
			<?php else : ?>
				<span class="of4301-badge of4301-badge--green"><?php OF4301_Icons::render( 'active', 11 ); ?> <?php esc_html_e( 'Active', 'onlinefotka-404-to-301-redirect' ); ?></span>
			<?php endif; ?>
			<?php if ( class_exists( 'WooCommerce' ) ) : ?>
				<span class="of4301-badge of4301-badge--purple"><?php OF4301_Icons::render( 'woocommerce', 11 ); ?> WooCommerce</span>
			<?php endif; ?>
		</div>
	</div>
	<nav class="of4301-tabs">
		<?php foreach ( $tabs as $slug => $tab ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>"
			   class="<?php echo esc_attr( 'of4301-tab' . ( $current_page === $slug ? ' of4301-tab--active' : '' ) ); ?>">
				<?php OF4301_Icons::render( $tab['icon'], 15 ); ?>
				<?php echo esc_html( $tab['label'] ); ?>
			</a>
		<?php endforeach; ?>
	</nav>
</div>
