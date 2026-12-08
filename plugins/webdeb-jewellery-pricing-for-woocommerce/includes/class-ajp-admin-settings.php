<?php
/**
 * Admin app — "Jewellery Pricing" top-level menu.
 *
 * Screens: Dashboard · Metal Rates · Purities · Stones · Pricing & Tax · Appearance ·
 *          Live Rates · Tools · License
 *
 * @package WDJP_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class WDJP_Admin_Settings {

	const PAGE = 'wdjp-jewellery-pricing';

	public function __construct() {
		add_action( 'admin_menu',                   [ $this, 'add_menu' ] );
		add_action( 'admin_post_wdjp_save_settings', [ $this, 'handle_save' ] );
		add_action( 'admin_enqueue_scripts',        [ $this, 'enqueue_admin_assets' ] );
		add_action( 'admin_init',                   [ $this, 'activation_redirect' ] );
		add_filter( 'plugin_action_links_' . WDJP_PLUGIN_BASENAME, [ $this, 'plugin_action_links' ] );
		add_filter( 'admin_footer_text',            [ $this, 'footer_text' ], 20 );
		add_filter( 'update_footer',                [ $this, 'footer_version' ], 20 );
		add_filter( 'admin_body_class',             [ $this, 'body_class' ] );
	}

	private static function is_our_screen(): bool {
		// Read-only screen check; no data is changed.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['page'] ) && self::PAGE === sanitize_key( wp_unslash( $_GET['page'] ) );
	}

	/* ── Menu & chrome ──────────────────────────────────────────────────── */

	public function add_menu(): void {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#a7aaad" stroke-width="1.8" stroke-linejoin="round"><path d="M6 3h12l4 6-10 12L2 9z"/><path d="M2 9h20M11 3 8 9l4 12 4-12-3-6"/></svg>' );
		add_menu_page(
			__( 'Jewellery Pricing', 'webdeb-jewellery-pricing-for-woocommerce' ),
			__( 'Jewellery Pricing', 'webdeb-jewellery-pricing-for-woocommerce' ),
			'manage_woocommerce',
			self::PAGE,
			[ $this, 'render_page' ],
			$icon,
			56
		);
	}

	public function activation_redirect(): void {
		if ( ! get_transient( 'wdjp_activation_redirect' ) ) { return; }
		delete_transient( 'wdjp_activation_redirect' );
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) ) { return; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check only.
		wp_safe_redirect( wdjp_admin_url( 'dashboard' ) );
		exit;
	}

	public function body_class( $classes ) {
		return self::is_our_screen() ? $classes . ' ajp-admin-app' : $classes;
	}

	public function footer_text( $text ) {
		if ( ! self::is_our_screen() ) { return $text; }
		return sprintf(
			/* translators: %s: company link */
			esc_html__( 'WebDeb Jewellery Pricing — crafted by %s', 'webdeb-jewellery-pricing-for-woocommerce' ),
			'<a href="https://webdebsolutions.com" target="_blank" rel="noopener">WebDeb Solutions</a>'
		);
	}

	public function footer_version( $text ) {
		return self::is_our_screen() ? 'v' . esc_html( WDJP_VERSION ) : $text;
	}

	public function plugin_action_links( $links ) {
		$custom = [ '<a href="' . esc_url( wdjp_admin_url( 'dashboard' ) ) . '">' . esc_html__( 'Dashboard', 'webdeb-jewellery-pricing-for-woocommerce' ) . '</a>' ];
		if ( ! defined( 'WDJP_PRO_VERSION' ) ) {
			$custom[] = '<a href="' . esc_url( WDJP_PRO_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get AJP Pro', 'webdeb-jewellery-pricing-for-woocommerce' ) . '</a>';
		}
		return array_merge( $custom, $links );
	}


	/* ── Assets ─────────────────────────────────────────────────────────── */

	public function enqueue_admin_assets( $hook ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
		$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		if ( 'edit.php' === $hook && 'product' === $post_type ) {
			wp_enqueue_style( 'wdjp-admin', WDJP_PLUGIN_URL . 'assets/admin.css', [], WDJP_VERSION );
			return;
		}
		if ( ! self::is_our_screen() ) { return; }

		$deps = [ 'jquery' ];
		if ( self::current_tab() === 'appearance' ) {
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_style( 'wdjp-frontend', WDJP_PLUGIN_URL . 'assets/frontend.css', [], WDJP_VERSION );
			$deps[] = 'wp-color-picker';
		}
		wp_enqueue_style( 'wdjp-admin', WDJP_PLUGIN_URL . 'assets/admin.css', [], WDJP_VERSION );
		wp_enqueue_script( 'wdjp-admin', WDJP_PLUGIN_URL . 'assets/admin.js', $deps, WDJP_VERSION, true );
		wp_localize_script( 'wdjp-admin', 'WDJP_Admin', [
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'toolsNonce' => wp_create_nonce( 'wdjp_tools' ),
			'currency'   => wdjp_currency_symbol(),
			'presets'    => wdjp_style_presets(),
			'i18n'       => [
				'checking'  => __( 'Checking…', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'status'    => __( 'Status:', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'failed'    => __( 'Request failed. Please try again.', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'copied'    => __( 'Copied', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'running'   => __( 'Recalculating…', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'done'      => __( 'Done — %1$d of %2$d items checked, %3$d updated.', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'addMetal'  => __( 'Add metal', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'editMetal' => __( 'Edit metal', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'addStone'  => __( 'Add stone', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'editStone' => __( 'Edit stone', 'webdeb-jewellery-pricing-for-woocommerce' ),
			],
		] );

	}

	/* ── Icons (stroke icons, 24px grid) ────────────────────────────────── */

	/**
	 * Allowed SVG markup for the plugin's inline icons (used with wp_kses).
	 */
	public static function svg_kses(): array {
		$common = [ 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'opacity' => true, 'class' => true, 'transform' => true ];
		return [
			'svg'      => $common + [ 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'aria-hidden' => true, 'focusable' => true, 'role' => true, 'preserveaspectratio' => true, 'style' => true ],
			'g'        => $common,
			'path'     => $common + [ 'd' => true ],
			'rect'     => $common + [ 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ],
			'circle'   => $common + [ 'cx' => true, 'cy' => true, 'r' => true ],
			'ellipse'  => $common + [ 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ],
			'line'     => $common + [ 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ],
			'polyline' => $common + [ 'points' => true ],
			'polygon'  => $common + [ 'points' => true ],
			'defs'     => [],
			'lineargradient' => [ 'id' => true, 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ],
			'stop'     => [ 'offset' => true, 'stop-color' => true, 'stop-opacity' => true ],
		];
	}

	/**
	 * Echo an icon, escaped.
	 */
	public static function the_icon( string $name, int $size = 18 ): void {
		echo wp_kses( self::icon( $name, $size ), self::svg_kses() );
	}

	public static function icon( string $name, int $size = 18 ): string {
		static $paths = [
			'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
			'coins'     => '<ellipse cx="9" cy="7" rx="6" ry="3"/><path d="M3 7v5c0 1.7 2.7 3 6 3s6-1.3 6-3V7"/><path d="M9 15v2c0 1.7 2.7 3 6 3s6-1.3 6-3v-5c0-1.7-2.7-3-6-3"/>',
			'diamond'   => '<path d="M6 3h12l4 6-10 12L2 9z"/><path d="M2 9h20"/><path d="M11 3 8 9l4 12 4-12-3-6"/>',
			'gem'       => '<path d="M12 2 3 9l9 13 9-13z"/><path d="M3 9h18M12 2v20M7.5 9 12 22l4.5-13"/>',
			'receipt'   => '<path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
			'palette'   => '<path d="M12 3a9 9 0 1 0 0 18c1.1 0 1.5-.8 1.5-1.6 0-1.2-1-1.6-1-2.6 0-.9.7-1.6 1.6-1.6H16a5 5 0 0 0 5-5C21 6.4 17 3 12 3z"/><circle cx="7.5" cy="11" r="1"/><circle cx="10" cy="7" r="1"/><circle cx="15" cy="7.5" r="1"/>',
			'refresh'   => '<path d="M20 11a8 8 0 0 0-14.6-4.4L4 8"/><path d="M4 3v5h5"/><path d="M4 13a8 8 0 0 0 14.6 4.4L20 16"/><path d="M20 21v-5h-5"/>',
			'wrench'    => '<path d="M14.7 6.3a4 4 0 0 0 5 5L21 13l-8 8-3-3 8-8-1.3-1.3a4 4 0 0 1-5-5L10 2"/><path d="m3 21 6-6"/>',
			'key'       => '<circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 9.2-9.2M17 6l3 3M14 9l2 2"/>',
			'lock'      => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
			'x'         => '<path d="M18 6 6 18M6 6l12 12"/>',
			'plus'      => '<path d="M12 5v14M5 12h14"/>',
			'edit'      => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13 7 4 4"/>',
			'trash'     => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
			'check'     => '<path d="m5 12 5 5 9-10"/>',
			'alert'     => '<path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17h.01"/>',
			'external'  => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
			'book'      => '<path d="M4 4h6a3 3 0 0 1 3 3v13a2 2 0 0 0-2-2H4z"/><path d="M20 4h-5a2 2 0 0 0-2 2v14a2 2 0 0 1 2-2h5z"/>',
			'support'   => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4"/><path d="m5.6 5.6 3.6 3.6M14.8 14.8l3.6 3.6M18.4 5.6l-3.6 3.6M9.2 14.8l-3.6 3.6"/>',
			'up'        => '<path d="m6 14 6-6 6 6"/>',
			'down'      => '<path d="m6 10 6 6 6-6"/>',
			'recycle'   => '<path d="M7 19H4.8a1.8 1.8 0 0 1-1.5-2.7L7 10"/><path d="M11 19h8.2a1.8 1.8 0 0 0 1.5-2.7L19 13"/><path d="m14 16-3 3 3 3"/><path d="M8.3 13.6 7 10l-3.6 1.3"/><path d="m9.3 5.6 1.2-2a1.8 1.8 0 0 1 3 0L17 10"/><path d="m13.4 9.5 3.6.5.6-3.6"/>',
			'hammer'    => '<path d="m15 12-8.5 8.5a2.1 2.1 0 0 1-3-3L12 9"/><path d="M17.6 15 22 10.6 13.4 2 9 6.4z"/>',
			'copy'      => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/>',
			'download'  => '<path d="M12 3v12M7 10l5 5 5-5M5 21h14"/>',
			'upload'    => '<path d="M12 21V9M7 14l5-5 5 5M5 3h14"/>',
			'clock'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'box'       => '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
			'layers'    => '<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/>',
			'zap'       => '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
			'sparkle'   => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M6 18l2.5-2.5M15.5 8.5 18 6"/>',
			'info'      => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/>',
			'cart'      => '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.5 12h11L21 7H6"/>',
		];
		$p = $paths[ $name ] ?? $paths['info'];
		return '<svg class="ajp-i" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
	}

	/* ── Navigation ─────────────────────────────────────────────────────── */

	public static function tabs(): array {
		$tabs = [
			'dashboard'  => [ 'label' => __( 'Dashboard', 'webdeb-jewellery-pricing-for-woocommerce' ),     'icon' => 'dashboard', 'pro' => false, 'desc' => __( 'Today’s rates and store health at a glance.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
			'metals'     => [ 'label' => __( 'Metal Rates', 'webdeb-jewellery-pricing-for-woocommerce' ),   'icon' => 'coins',     'pro' => false, 'desc' => __( 'Pure (24KT / 999) rate per gram for each metal.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
			'karats'     => [ 'label' => __( 'Purities', 'webdeb-jewellery-pricing-for-woocommerce' ),      'icon' => 'diamond',   'pro' => false, 'desc' => __( 'Karat / fineness labels and their purity percentage.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
			'pricing'    => [ 'label' => __( 'Pricing & Tax', 'webdeb-jewellery-pricing-for-woocommerce' ), 'icon' => 'receipt',   'pro' => false, 'desc' => __( 'Which price customers see, GST and cart behaviour.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
			'tools'      => [ 'label' => __( 'Tools', 'webdeb-jewellery-pricing-for-woocommerce' ),         'icon' => 'wrench',    'pro' => false, 'desc' => __( 'Recalculate stored prices, backup and restore settings.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
		];
		/**
		 * Add-ons register extra screens: [ key => [ label, icon, desc, after ] ].
		 * Render with the "wdjp_render_tab_{key}" action.
		 */
		$extra = (array) apply_filters( 'wdjp_admin_tabs', [] );
		foreach ( $extra as $key => $t ) {
			$after = $t['after'] ?? 'tools';
			$pos   = array_search( $after, array_keys( $tabs ), true );
			$pos   = $pos === false ? count( $tabs ) : $pos + 1;
			$tabs  = array_slice( $tabs, 0, $pos, true ) + [ sanitize_key( $key ) => $t + [ 'pro' => false ] ] + array_slice( $tabs, $pos, null, true );
		}
		return $tabs;
	}

	private static function current_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab selection.
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		$aliases = [ 'karat' => 'karats', 'gst' => 'pricing', 'table_style' => 'appearance' ];
		$tab     = $aliases[ $tab ] ?? $tab;
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'dashboard';
	}

	/* ── Page ───────────────────────────────────────────────────────────── */

	public function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'webdeb-jewellery-pricing-for-woocommerce' ) );
		}
		$tab  = self::current_tab();
		$tabs = self::tabs();
		$pro  = wdjp_is_pro();
		?>
		<div class="wrap ajp-app">
			<h1 class="screen-reader-text"><?php esc_html_e( 'WebDeb Jewellery Pricing', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h1>

			<header class="ajp-topbar">
				<div class="ajp-brand">
					<span class="ajp-brand-mark"><img src="<?php echo esc_url( WDJP_PLUGIN_URL . 'assets/img/ajp-icon.png' ); ?>" width="36" height="36" alt=""></span>
					<span class="ajp-brand-text">
						<strong><?php esc_html_e( 'WebDeb Jewellery Pricing', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></strong>
						<small><?php esc_html_e( 'by WebDeb Solutions', 'webdeb-jewellery-pricing-for-woocommerce' ); ?> · v<?php echo esc_html( WDJP_VERSION ); ?></small>
					</span>
				</div>
				<div class="ajp-topbar-actions">
					<?php if ( $pro ) : ?>
						<span class="ajp-plan ajp-plan--pro"><?php self::the_icon( 'sparkle', 14 ); ?>PRO</span>
					<?php endif; ?>
					<a class="ajp-topbar-link" href="<?php echo esc_url( WDJP_DOCS_URL ); ?>" target="_blank" rel="noopener"><?php self::the_icon( 'book', 16 ); ?><span><?php esc_html_e( 'Docs', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span></a>
					<a class="ajp-topbar-link" href="<?php echo esc_url( WDJP_SUPPORT_URL ); ?>"><?php self::the_icon( 'support', 16 ); ?><span><?php esc_html_e( 'Support', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span></a>
					<?php if ( ! defined( 'WDJP_PRO_VERSION' ) ) : ?>
						<a class="ajp-btn ajp-btn--gold ajp-btn--sm" href="<?php echo esc_url( WDJP_PRO_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get AJP Pro', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></a>
					<?php endif; ?>
				</div>
			</header>
			<hr class="wp-header-end">

			<div class="ajp-shell">
				<nav class="ajp-nav" aria-label="<?php esc_attr_e( 'Jewellery Pricing sections', 'webdeb-jewellery-pricing-for-woocommerce' ); ?>">
					<?php foreach ( $tabs as $key => $t ) : ?>
						<a href="<?php echo esc_url( wdjp_admin_url( $key ) ); ?>" class="ajp-nav-item<?php echo $key === $tab ? ' is-active' : ''; ?>" <?php echo $key === $tab ? 'aria-current="page"' : ''; ?>>
							<?php self::the_icon( $t['icon'] ); ?>
							<span><?php echo esc_html( $t['label'] ); ?></span>
						</a>
					<?php endforeach; ?>
					<div class="ajp-nav-foot">
						<span><?php esc_html_e( 'A product of', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span>
						<a href="https://webdebsolutions.com" target="_blank" rel="noopener">WebDeb Solutions</a>
					</div>
				</nav>

				<main class="ajp-main">
					<div class="ajp-page-head">
						<div>
							<h2><?php echo esc_html( $tabs[ $tab ]['label'] ); ?></h2>
							<p><?php echo esc_html( $tabs[ $tab ]['desc'] ); ?></p>
						</div>
						<div class="ajp-page-actions"><?php $this->page_actions( $tab ); ?></div>
					</div>

					<?php $this->flash(); ?>

					<?php
					switch ( $tab ) {
						case 'metals':     $this->render_metals();     break;
						case 'karats':     $this->render_karats();     break;
						case 'pricing':    $this->render_pricing();    break;
						case 'tools':      $this->render_tools();      break;
						case 'dashboard':  $this->render_dashboard();  break;
						default:
							if ( has_action( 'wdjp_render_tab_' . $tab ) ) {
								do_action( 'wdjp_render_tab_' . $tab );
							} else {
								$this->render_dashboard();
							}
					}
					?>
				</main>
			</div>
		</div>
		<?php
	}

	private function page_actions( string $tab ): void {
		if ( $tab === 'metals' && WDJP_Metal_Manager::can_add_metal() ) {
			echo '<button type="button" class="ajp-btn ajp-btn--primary" data-open="ajp-metal-dialog" data-mode="add">';
			self::the_icon( 'plus', 16 );
			echo esc_html__( 'Add metal', 'webdeb-jewellery-pricing-for-woocommerce' ) . '</button>';
		} elseif ( $tab === 'dashboard' ) {
			echo '<a class="ajp-btn" href="' . esc_url( admin_url( 'edit.php?post_type=product' ) ) . '">';
			self::the_icon( 'box', 16 );
			echo esc_html__( 'Products', 'webdeb-jewellery-pricing-for-woocommerce' ) . '</a>';
		}
		do_action( 'wdjp_page_actions', $tab );
	}

	private function flash(): void {
		// Display-only notice after a redirect; the action itself was nonce-checked.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$msg    = isset( $_GET['wdjp_msg'] ) ? sanitize_key( wp_unslash( $_GET['wdjp_msg'] ) ) : '';
		$detail = isset( $_GET['wdjp_detail'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['wdjp_detail'] ) ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$map = [
			'saved'        => [ 'success', __( 'Changes saved. Stored product prices are being refreshed in the background.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
			'rates'        => [ 'success', __( 'Rates updated. Every jewellery price on your store now uses the new rates.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
			'deleted'      => [ 'success', __( 'Deleted.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
			'in_use'       => [ 'warning', __( 'This metal is used by products. Reassign them before deleting it.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
			'imported'     => [ 'success', __( 'Settings imported.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
			'import_error' => [ 'error',   __( 'That file is not a valid Jewellery Pricing export.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
			'invalid'      => [ 'error',   __( 'Please fill in all required fields with valid values.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
		];
		/**
		 * Add-ons add their own flash messages: [ key => [ tone, text ] ].
		 */
		$map = (array) apply_filters( 'wdjp_flash_messages', $map );
		$n   = $map[ $msg ] ?? null;
		if ( ! $n ) { return; }
		$icon = [ 'success' => 'check', 'warning' => 'alert', 'error' => 'alert', 'info' => 'info' ][ $n[0] ];
		echo '<div class="ajp-flash ajp-flash--' . esc_attr( $n[0] ) . '" role="status">';
		self::the_icon( $icon );
		echo '<span>' . esc_html( $n[1] );
		if ( $detail ) { echo ' <small>' . esc_html( $detail ) . '</small>'; }
		echo '</span><button type="button" class="ajp-flash-x" aria-label="' . esc_attr__( 'Dismiss', 'webdeb-jewellery-pricing-for-woocommerce' ) . '">';
		self::the_icon( 'x', 14 );
		echo '</button></div>';
	}

	/* ── Shared UI bits ─────────────────────────────────────────────────── */

	public static function form_open( string $tab, string $action = '', array $attrs = [] ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"';
		foreach ( $attrs as $k => $v ) {
			echo ' ' . esc_attr( sanitize_key( $k ) ) . '="' . esc_attr( $v ) . '"';
		}
		echo '>';
		wp_nonce_field( 'wdjp_save_settings', 'wdjp_nonce' );
		echo '<input type="hidden" name="action" value="wdjp_save_settings"><input type="hidden" name="wdjp_tab" value="' . esc_attr( $tab ) . '">';
		if ( $action ) { echo '<input type="hidden" name="wdjp_action" value="' . esc_attr( $action ) . '">'; }
	}


	public static function sparkline( array $series, int $w = 120, int $h = 34 ): string {
		$vals = array_map( static function ( $p ) { return (float) $p[1]; }, $series );
		if ( count( $vals ) < 2 ) { return ''; }
		$min = min( $vals );
		$max = max( $vals );
		$rng = ( $max - $min ) ?: 1;
		$n   = count( $vals ) - 1;
		$pts = [];
		foreach ( $vals as $i => $v ) {
			$pts[] = round( $i / $n * ( $w - 4 ) + 2, 1 ) . ',' . round( $h - 3 - ( $v - $min ) / $rng * ( $h - 6 ), 1 );
		}
		$up = end( $vals ) >= reset( $vals );
		return '<svg class="ajp-spark ' . ( $up ? 'is-up' : 'is-down' ) . '" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '" aria-hidden="true"><polyline points="' . esc_attr( implode( ' ', $pts ) ) . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"/></svg>';
	}

	public static function money( float $v, int $dec = 2 ): string {
		return wdjp_currency_symbol() . number_format_i18n( $v, $dec );
	}

	public static function toggle( string $name, bool $on, string $label, string $help = '' ): void {
		?>
		<label class="ajp-toggle-row">
			<span class="ajp-switch"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $on ); ?>><span class="ajp-switch-ui"></span></span>
			<span class="ajp-toggle-text"><strong><?php echo esc_html( $label ); ?></strong><?php if ( $help ) : ?><span><?php echo esc_html( $help ); ?></span><?php endif; ?></span>
		</label>
		<?php
	}

	/* ══ Dashboard ══════════════════════════════════════════════════════ */

	private function render_dashboard(): void {
		$metals   = WDJP_Metal_Manager::get_metals();
		$karats   = WDJP_Metal_Manager::get_karat_purities();
		$history  = (array) get_option( 'wdjp_rate_history', [] );
		$counts   = WDJP_Tools::count_enabled();
		$auto     = (bool) apply_filters( 'wdjp_rates_automated', false );
		$newest   = 0;
		foreach ( $metals as $m ) { $newest = max( $newest, (int) ( $m['updated'] ?? 0 ) ); }
		$stale    = $newest && ( time() - $newest ) > DAY_IN_SECONDS;
		?>
		<?php if ( $stale && ! $auto ) : ?>
			<div class="ajp-flash ajp-flash--warning"><?php self::the_icon( 'clock' ); ?><span><?php
				/* translators: %s: time ago */
				echo esc_html( sprintf( __( 'Metal rates were last updated %s. Update today’s rates below.', 'webdeb-jewellery-pricing-for-woocommerce' ), wdjp_time_ago( $newest ) ) ); ?></span></div>
		<?php endif; ?>

		<div class="ajp-rate-strip">
			<?php foreach ( array_slice( $metals, 0, 4 ) as $m ) :
				$series = (array) ( $history[ $m['id'] ] ?? [] );
				$prev   = count( $series ) >= 2 ? (float) $series[ count( $series ) - 2 ][1] : 0;
				$delta  = $prev > 0 ? ( ( (float) $m['rate'] - $prev ) / $prev ) * 100 : 0;
				?>
				<div class="ajp-card ajp-rate-tile">
					<div class="ajp-rate-tile-top">
						<span class="ajp-eyebrow"><?php echo esc_html( $m['name'] ); ?> · <?php esc_html_e( 'pure', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span>
						<?php if ( abs( $delta ) >= 0.01 ) : ?>
							<span class="ajp-delta <?php echo $delta >= 0 ? 'is-up' : 'is-down'; ?>"><?php self::the_icon( $delta >= 0 ? 'up' : 'down', 12 ); ?><?php echo esc_html( number_format_i18n( abs( $delta ), 2 ) ); ?>%</span>
						<?php endif; ?>
					</div>
					<div class="ajp-rate-tile-value"><?php echo esc_html( self::money( (float) $m['rate'] ) ); ?><small>/g</small></div>
					<?php echo wp_kses( self::sparkline( $series ), self::svg_kses() ); ?>
					<div class="ajp-chips">
						<?php foreach ( array_slice( $karats, 0, 4, true ) as $k => $p ) : ?>
							<span class="ajp-chip"><b><?php echo esc_html( $k ); ?></b> <?php echo esc_html( self::money( (float) $m['rate'] * $p / 100, 0 ) ); ?></span>
						<?php endforeach; ?>
					</div>
					<div class="ajp-rate-tile-foot"><?php self::the_icon( 'clock', 13 ); ?><?php echo esc_html( wdjp_time_ago( (int) ( $m['updated'] ?? 0 ) ) ); ?></div>
				</div>
			<?php endforeach; ?>
			<?php if ( empty( $metals ) ) : ?>
				<div class="ajp-card ajp-empty-card"><p><?php esc_html_e( 'No metals yet.', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></p><a class="ajp-btn ajp-btn--primary" href="<?php echo esc_url( wdjp_admin_url( 'metals' ) ); ?>"><?php esc_html_e( 'Add your first metal', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></a></div>
			<?php endif; ?>
		</div>

		<div class="ajp-kpis">
			<div class="ajp-kpi"><span class="ajp-kpi-icon"><?php self::the_icon( 'box' ); ?></span><div><strong><?php echo esc_html( number_format_i18n( $counts['product'] ) ); ?></strong><span><?php esc_html_e( 'Priced products', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span></div></div>
			<div class="ajp-kpi"><span class="ajp-kpi-icon"><?php self::the_icon( 'layers' ); ?></span><div><strong><?php echo esc_html( number_format_i18n( $counts['product_variation'] ) ); ?></strong><span><?php esc_html_e( 'Priced variations', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span></div></div>
			<div class="ajp-kpi"><span class="ajp-kpi-icon"><?php self::the_icon( 'gem' ); ?></span><div><strong><?php echo esc_html( number_format_i18n( count( WDJP_Stone_Manager::get_stones() ) ) ); ?></strong><span><?php esc_html_e( 'Stones', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span></div></div>
			<div class="ajp-kpi"><span class="ajp-kpi-icon"><?php self::the_icon( 'coins' ); ?></span><div><strong><?php echo esc_html( number_format_i18n( count( $metals ) ) ); ?></strong><span><?php esc_html_e( 'Metals', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span></div></div>
		</div>

		<div class="ajp-grid ajp-grid--dash">
			<div class="ajp-card">
				<div class="ajp-card-h">
					<h3><?php esc_html_e( 'Update today’s rates', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h3>
					<span class="ajp-muted"><?php esc_html_e( 'Pure rate per gram', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span>
				</div>
				<?php if ( $metals ) : ?>
					<?php self::form_open( 'metals', 'quick_rates', [ 'class' => 'ajp-quick-rates' ] ); ?>
						<?php foreach ( WDJP_Metal_Manager::get_metals_for_ui() as $m ) : ?>
							<label class="ajp-quick-row">
								<span class="ajp-quick-name"><?php echo esc_html( $m['name'] ); ?></span>
								<span class="ajp-input-affix ajp-input-affix--lead">
									<em><?php echo esc_html( wdjp_currency_symbol() ); ?></em>
									<input type="number" step="0.01" min="0" name="rates[<?php echo esc_attr( $m['id'] ); ?>]" value="<?php echo esc_attr( $m['rate'] ); ?>" data-old="<?php echo esc_attr( $m['rate'] ); ?>" class="ajp-quick-input">
								</span>
								<span class="ajp-quick-delta" aria-live="polite"></span>
							</label>
						<?php endforeach; ?>
						<div class="ajp-btn-row"><button class="ajp-btn ajp-btn--primary" type="submit"><?php esc_html_e( 'Apply new rates', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></button></div>
					</form>
				<?php else : ?>
					<p class="ajp-muted"><?php esc_html_e( 'Add a metal to start.', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="ajp-card">
				<div class="ajp-card-h"><h3><?php esc_html_e( 'Setup checklist', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h3></div>
				<?php
				$steps = [
					[ ! empty( $metals ), __( 'Set your metal rates', 'webdeb-jewellery-pricing-for-woocommerce' ), wdjp_admin_url( 'metals' ) ],
					[ count( $karats ) > 0, __( 'Review purity percentages', 'webdeb-jewellery-pricing-for-woocommerce' ), wdjp_admin_url( 'karats' ) ],
					[ $counts['total'] > 0, __( 'Enable pricing on a product', 'webdeb-jewellery-pricing-for-woocommerce' ), admin_url( 'edit.php?post_type=product' ) ],
					[ ! empty( $history ), __( 'Update a rate from the dashboard', 'webdeb-jewellery-pricing-for-woocommerce' ), wdjp_admin_url( 'dashboard' ) ],
				];
				$done = count( array_filter( wp_list_pluck( $steps, 0 ) ) );
				?>
				<div class="ajp-progress"><span style="width:<?php echo esc_attr( (string) round( $done / count( $steps ) * 100 ) ); ?>%"></span></div>
				<ul class="ajp-checklist">
					<?php foreach ( $steps as $s ) : ?>
						<li class="<?php echo $s[0] ? 'is-done' : ''; ?>">
							<span class="ajp-check-dot"><?php if ( $s[0] ) { self::the_icon( 'check', 12 ); } ?></span>
							<a href="<?php echo esc_url( $s[2] ); ?>"><?php echo esc_html( $s[1] ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>

			<div class="ajp-card">
				<div class="ajp-card-h"><h3><?php esc_html_e( 'How a price is built', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h3></div>
				<ol class="ajp-formula">
					<li><b><?php esc_html_e( 'Metal', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></b> <span><?php esc_html_e( 'weight × pure rate × purity %', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span></li>
					<li><b><?php esc_html_e( 'Wastage', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></b> <span><?php esc_html_e( 'metal × wastage %', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span></li>
					<li><b><?php esc_html_e( 'Stones', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></b> <span><?php esc_html_e( 'carats × rate per carat', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span></li>
					<li><b><?php esc_html_e( 'Making', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></b> <span><?php esc_html_e( '% of the above, or fixed per piece', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span></li>
					<li><b><?php esc_html_e( 'GST', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></b> <span><?php esc_html_e( '% of everything above', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span></li>
				</ol>
			</div>

			<div class="ajp-card">
				<div class="ajp-card-h"><h3><?php esc_html_e( 'Shortcodes', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h3></div>
				<?php foreach ( [
					'[wdjp_metal_rates]'          => __( 'Today’s rate board — for your home page or header.', 'webdeb-jewellery-pricing-for-woocommerce' ),
					'[wdjp_price_table]'          => __( 'Price breakup of the current product.', 'webdeb-jewellery-pricing-for-woocommerce' ),
					'[wdjp_price_table id="123"]' => __( 'Price breakup of any product, anywhere.', 'webdeb-jewellery-pricing-for-woocommerce' ),
				] as $code => $desc ) : ?>
					<div class="ajp-code-row">
						<code><?php echo esc_html( $code ); ?></code>
						<button type="button" class="ajp-icon-btn" data-copy="<?php echo esc_attr( $code ); ?>" aria-label="<?php esc_attr_e( 'Copy', 'webdeb-jewellery-pricing-for-woocommerce' ); ?>"><?php self::the_icon( 'copy', 15 ); ?></button>
						<span><?php echo esc_html( $desc ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>

			<?php if ( ! defined( 'WDJP_PRO_VERSION' ) ) : ?>
			<div class="ajp-card ajp-promo">
				<div class="ajp-card-h"><h3><?php esc_html_e( 'AJP Pro add-on', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h3></div>
				<p class="ajp-muted"><?php esc_html_e( 'A separate plugin for stores that sell studded and size-based jewellery:', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></p>
				<ul class="ajp-promo-list">
					<li><?php esc_html_e( 'Diamonds and gemstones priced per carat', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></li>
					<li><?php esc_html_e( 'Per-variation pricing for sizes and purities', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></li>
					<li><?php esc_html_e( 'Wastage calculator', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></li>
					<li><?php esc_html_e( 'Automatic live metal rates and an appearance studio', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></li>
				</ul>
				<a class="ajp-btn" href="<?php echo esc_url( WDJP_PRO_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Learn more', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></a>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ══ Metals ═════════════════════════════════════════════════════════ */

	private function render_metals(): void {
		$metals  = WDJP_Metal_Manager::get_metals();
		$karats  = WDJP_Metal_Manager::get_karat_purities();
		?>
		<div class="ajp-card ajp-card--flush">
			<table class="ajp-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Metal', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th>
						<th class="num"><?php esc_html_e( 'Pure rate / g', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Rates by purity', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th>
						<th class="num"><?php esc_html_e( 'Default GST', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Updated', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th>
						<th class="actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $metals ) ) : ?>
					<tr><td colspan="6" class="ajp-table-empty"><?php esc_html_e( 'No metals yet — add one to start pricing.', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $metals as $m ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $m['name'] ); ?></strong></td>
						<td class="num ajp-strong"><?php echo esc_html( self::money( (float) $m['rate'] ) ); ?></td>
						<td><div class="ajp-chips">
							<?php foreach ( $karats as $k => $p ) : ?>
								<span class="ajp-chip"><b><?php echo esc_html( $k ); ?></b> <?php echo esc_html( self::money( (float) $m['rate'] * $p / 100, 0 ) ); ?></span>
							<?php endforeach; ?>
						</div></td>
						<td class="num"><?php echo esc_html( (float) ( $m['gst'] ?? 3 ) . '%' ); ?></td>
						<td class="ajp-muted"><?php echo esc_html( wdjp_time_ago( (int) ( $m['updated'] ?? 0 ) ) ); ?></td>
						<td class="actions">
														<button type="button" class="ajp-icon-btn" data-open="ajp-metal-dialog" data-mode="edit"
							        data-id="<?php echo esc_attr( $m['id'] ); ?>" data-name="<?php echo esc_attr( $m['name'] ); ?>"
							        data-rate="<?php echo esc_attr( $m['rate'] ); ?>" data-gst="<?php echo esc_attr( $m['gst'] ?? 3 ); ?>"
							        aria-label="<?php esc_attr_e( 'Edit', 'webdeb-jewellery-pricing-for-woocommerce' ); ?>"><?php self::the_icon( 'edit', 16 ); ?></button>
							<?php self::form_open( 'metals', 'delete', [ 'class' => 'ajp-inline-form', 'data-confirm' => sprintf( /* translators: %s metal */ __( 'Delete %s? Products using it will show no price until reassigned.', 'webdeb-jewellery-pricing-for-woocommerce' ), $m['name'] ) ] ); ?>
								<input type="hidden" name="metal_id" value="<?php echo esc_attr( $m['id'] ); ?>">
								<button type="submit" class="ajp-icon-btn ajp-icon-btn--danger" aria-label="<?php esc_attr_e( 'Delete', 'webdeb-jewellery-pricing-for-woocommerce' ); ?>"><?php self::the_icon( 'trash', 16 ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>


		<dialog class="ajp-dialog" id="ajp-metal-dialog" aria-labelledby="ajp-metal-dialog-title">
			<?php self::form_open( 'metals', 'save', [ 'class' => 'ajp-dialog-form' ] ); ?>
				<input type="hidden" name="metal_id" value="">
				<div class="ajp-dialog-head"><h3 id="ajp-metal-dialog-title"><?php esc_html_e( 'Add metal', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h3><button type="button" class="ajp-icon-btn" data-close><?php self::the_icon( 'x' ); ?></button></div>
				<div class="ajp-dialog-body">
					<label class="ajp-fld"><span class="ajp-fld-label"><?php esc_html_e( 'Name', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span><input class="ajp-input" type="text" name="metal_name" required placeholder="<?php esc_attr_e( 'e.g. Gold', 'webdeb-jewellery-pricing-for-woocommerce' ); ?>"></label>
					<label class="ajp-fld"><span class="ajp-fld-label"><?php esc_html_e( 'Pure rate per gram (24KT / 999)', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span><span class="ajp-input-affix ajp-input-affix--lead"><em><?php echo esc_html( wdjp_currency_symbol() ); ?></em><input type="number" step="0.01" min="0.01" name="metal_rate" required></span></label>
					<label class="ajp-fld"><span class="ajp-fld-label"><?php esc_html_e( 'Default GST', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span><span class="ajp-input-affix"><input type="number" step="0.01" min="0" max="100" name="metal_gst" value="3"><em>%</em></span><small class="ajp-fld-hint"><?php esc_html_e( 'Used when a product does not set its own GST.', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></small></label>
				</div>
				<div class="ajp-dialog-foot"><button type="button" class="ajp-btn" data-close><?php esc_html_e( 'Cancel', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></button><button type="submit" class="ajp-btn ajp-btn--primary"><?php esc_html_e( 'Save metal', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></button></div>
			</form>
		</dialog>
		<?php
	}

	/* ══ Purities ═══════════════════════════════════════════════════════ */

	private function render_karats(): void {
		$karats  = WDJP_Metal_Manager::get_karat_purities();
		$metals  = WDJP_Metal_Manager::get_metals();
		$base    = $metals ? (float) $metals[0]['rate'] : 6000;
		$base_nm = $metals ? $metals[0]['name'] : __( 'Gold', 'webdeb-jewellery-pricing-for-woocommerce' );
		$i       = 0;
		?>
		<?php self::form_open( 'karats', 'save', [ 'class' => 'ajp-card ajp-card--flush' ] ); ?>
			<table class="ajp-table" id="ajp-karat-table" data-base="<?php echo esc_attr( $base ); ?>">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Label', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Purity', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th>
						<th class="num"><?php /* translators: %s: metal name */ echo esc_html( sprintf( __( '%s rate / g', 'webdeb-jewellery-pricing-for-woocommerce' ), $base_nm ) ); ?></th>
						<th class="actions"></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $karats as $label => $pct ) : ?>
					<tr>
						<td>
							<input type="hidden" name="karats[<?php echo esc_attr( $i ); ?>][orig]" value="<?php echo esc_attr( $label ); ?>">
							<input class="ajp-input ajp-input--sm" type="text" name="karats[<?php echo esc_attr( $i ); ?>][label]" value="<?php echo esc_attr( $label ); ?>" maxlength="20">
						</td>
						<td><span class="ajp-input-affix ajp-input-affix--sm"><input type="number" name="karats[<?php echo esc_attr( $i ); ?>][purity]" value="<?php echo esc_attr( $pct ); ?>" min="1" max="100" step="0.01" class="ajp-karat-pct"><em>%</em></span></td>
						<td class="num ajp-strong ajp-karat-rate"><?php echo esc_html( self::money( $base * $pct / 100 ) ); ?></td>
						<td class="actions">
								<label class="ajp-icon-btn ajp-icon-btn--danger" title="<?php esc_attr_e( 'Remove', 'webdeb-jewellery-pricing-for-woocommerce' ); ?>"><input type="checkbox" class="screen-reader-text ajp-remove-karat" name="karats[<?php echo esc_attr( $i ); ?>][remove]" value="1"><?php self::the_icon( 'trash', 16 ); ?></label>
						</td>
					</tr>
				<?php $i++; endforeach; ?>
					<?php if ( WDJP_Metal_Manager::can_add_purity() ) : ?>
					<tr class="ajp-row-new">
						<td><input class="ajp-input ajp-input--sm" type="text" name="new_karat_label" placeholder="<?php esc_attr_e( 'e.g. 14KT', 'webdeb-jewellery-pricing-for-woocommerce' ); ?>" maxlength="20"></td>
						<td><span class="ajp-input-affix ajp-input-affix--sm"><input type="number" name="new_karat_purity" min="1" max="100" step="0.01" placeholder="58.5" class="ajp-karat-pct"><em>%</em></span></td>
						<td class="num ajp-muted ajp-karat-rate">—</td>
						<td class="actions ajp-muted"><?php esc_html_e( 'New', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></td>
					</tr>
					<?php endif; ?>
				</tbody>
			</table>
			<div class="ajp-card-foot">
				<span class="ajp-muted"><?php esc_html_e( 'Common values: 24KT 99.9 · 22KT 91.6 · 18KT 75 · 14KT 58.5 · 925 Silver 92.5 · 950 Platinum 95', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span>
				<button type="submit" class="ajp-btn ajp-btn--primary"><?php esc_html_e( 'Save purities', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></button>
			</div>
		</form>
		<?php
	}



	/* ══ Pricing & Tax ══════════════════════════════════════════════════ */

	private function render_pricing(): void {
		$s     = wdjp_settings();
		$slabs = (array) get_option( 'wdjp_gst_slabs', [ 3, 5, 12, 18 ] );
		$wctax = function_exists( 'wc_tax_enabled' ) && wc_tax_enabled();
		self::form_open( 'pricing', 'save' );
		?>
		<div class="ajp-grid ajp-grid--2">
			<div class="ajp-card">
				<div class="ajp-card-h"><h3><?php esc_html_e( 'Price customers see', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h3></div>
				<div class="ajp-radio-cards">
					<?php foreach ( [
						'display_total' => [ __( 'Final price (incl. GST)', 'webdeb-jewellery-pricing-for-woocommerce' ), __( 'Metal + stones + making + GST. Recommended for Indian jewellery stores.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
						'before_tax'    => [ __( 'Price before tax', 'webdeb-jewellery-pricing-for-woocommerce' ), __( 'Metal + stones + making. Choose this if WooCommerce adds tax.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
						'material'      => [ __( 'Metal + stones only', 'webdeb-jewellery-pricing-for-woocommerce' ), __( 'Making charge and GST shown separately in the breakup.', 'webdeb-jewellery-pricing-for-woocommerce' ) ],
					] as $val => $txt ) : ?>
						<label class="ajp-radio-card">
							<input type="radio" name="s[display_price_mode]" value="<?php echo esc_attr( $val ); ?>" <?php checked( $s['display_price_mode'], $val ); ?>>
							<span><strong><?php echo esc_html( $txt[0] ); ?></strong><small><?php echo esc_html( $txt[1] ); ?></small></span>
						</label>
					<?php endforeach; ?>
				</div>
				<?php if ( $wctax && $s['display_price_mode'] === 'display_total' ) : ?>
					<p class="ajp-callout ajp-callout--warn"><?php esc_html_e( 'WooCommerce taxes are enabled. If a GST tax rate is configured there, choose “Price before tax” so GST is not counted twice.', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="ajp-card">
				<div class="ajp-card-h"><h3><?php esc_html_e( 'GST', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h3></div>
				<div class="ajp-form-grid">
					<label class="ajp-fld"><span class="ajp-fld-label"><?php esc_html_e( 'Default GST', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span><span class="ajp-input-affix"><input type="number" name="s[gst_default]" value="<?php echo esc_attr( $s['gst_default'] ); ?>" min="0" max="100" step="0.01"><em>%</em></span><small class="ajp-fld-hint"><?php esc_html_e( 'Fallback when neither the product nor the metal sets GST.', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></small></label>
					<label class="ajp-fld"><span class="ajp-fld-label"><?php esc_html_e( 'GST slabs (suggestions)', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span><input class="ajp-input" type="text" name="gst_slabs" value="<?php echo esc_attr( implode( ', ', $slabs ) ); ?>" placeholder="3, 5, 12, 18"><small class="ajp-fld-hint"><?php esc_html_e( 'Shown as quick picks in the product editor.', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></small></label>
				</div>
				<?php self::toggle( 's[gst_as_fee]', $s['gst_as_fee'] === '1', __( 'Charge GST at checkout as a fee', 'webdeb-jewellery-pricing-for-woocommerce' ), __( 'Only if WooCommerce taxes are not set up. Adds a “GST” line to cart and checkout.', 'webdeb-jewellery-pricing-for-woocommerce' ) ); ?>
				<label class="ajp-fld"><span class="ajp-fld-label"><?php esc_html_e( 'GST fee label', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span><input class="ajp-input" type="text" name="s[gst_fee_label]" value="<?php echo esc_attr( $s['gst_fee_label'] ); ?>"></label>
			</div>

			<div class="ajp-card">
				<div class="ajp-card-h"><h3><?php esc_html_e( 'Cart & checkout', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h3></div>
				<label class="ajp-fld"><span class="ajp-fld-label"><?php esc_html_e( 'Making charge fee label', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span><input class="ajp-input" type="text" name="s[making_fee_label]" value="<?php echo esc_attr( $s['making_fee_label'] ); ?>"></label>
				<?php self::toggle( 's[cart_breakdown]', $s['cart_breakdown'] === '1', __( 'Show jewellery breakup in cart totals', 'webdeb-jewellery-pricing-for-woocommerce' ), __( 'Metal + stones, making charge and price before tax above the order total.', 'webdeb-jewellery-pricing-for-woocommerce' ) ); ?>
				<?php self::toggle( 's[cart_item_meta]', $s['cart_item_meta'] === '1', __( 'Show metal, purity and weight under cart items', 'webdeb-jewellery-pricing-for-woocommerce' ) ); ?>
				<?php self::toggle( 's[savings_banner]', $s['savings_banner'] === '1', __( '“You saved” banner', 'webdeb-jewellery-pricing-for-woocommerce' ), __( 'Appears when making-charge or overall discounts apply.', 'webdeb-jewellery-pricing-for-woocommerce' ) ); ?>
				<?php self::toggle( 's[block_zero_price]', $s['block_zero_price'] === '1', __( 'Block purchase when price cannot be calculated', 'webdeb-jewellery-pricing-for-woocommerce' ), __( 'Safety net: a product with a missing metal or weight can’t be bought at ₹0.', 'webdeb-jewellery-pricing-for-woocommerce' ) ); ?>
			</div>

			<div class="ajp-card">
				<div class="ajp-card-h"><h3><?php esc_html_e( 'Product page', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h3></div>
				<div class="ajp-form-grid">
					<label class="ajp-fld"><span class="ajp-fld-label"><?php esc_html_e( 'Breakup position', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span>
						<select class="ajp-input" name="s[table_position]">
							<option value="summary" <?php selected( $s['table_position'], 'summary' ); ?>><?php esc_html_e( 'Below price (automatic)', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></option>
							<option value="before_cart" <?php selected( $s['table_position'], 'before_cart' ); ?>><?php esc_html_e( 'Above Add to cart', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></option>
							<option value="after_summary" <?php selected( $s['table_position'], 'after_summary' ); ?>><?php esc_html_e( 'Below product summary', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></option>
							<option value="shortcode" <?php selected( $s['table_position'], 'shortcode' ); ?>><?php esc_html_e( 'Only where I place the shortcode', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></option>
						</select>
					</label>
					<label class="ajp-fld"><span class="ajp-fld-label"><?php esc_html_e( 'Title', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span><input class="ajp-input" type="text" name="s[table_title]" value="<?php echo esc_attr( $s['table_title'] ); ?>"></label>
				</div>
				<?php self::toggle( 's[table_collapsed]', $s['table_collapsed'] === '1', __( 'Start collapsed', 'webdeb-jewellery-pricing-for-woocommerce' ), __( 'Customers tap the header to open the breakup.', 'webdeb-jewellery-pricing-for-woocommerce' ) ); ?>
				<?php self::toggle( 's[show_header_total]', $s['show_header_total'] === '1', __( 'Show total in the header', 'webdeb-jewellery-pricing-for-woocommerce' ) ); ?>
				<?php self::toggle( 's[show_rate_note]', $s['show_rate_note'] === '1', __( 'Show rate note below the table', 'webdeb-jewellery-pricing-for-woocommerce' ) ); ?>
				<label class="ajp-fld"><span class="ajp-fld-label"><?php esc_html_e( 'Rate note', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></span><textarea class="ajp-input" name="s[rate_note_text]" rows="2"><?php echo esc_textarea( $s['rate_note_text'] ); ?></textarea></label>
			</div>
		</div>
		<div class="ajp-savebar"><button type="submit" class="ajp-btn ajp-btn--primary"><?php esc_html_e( 'Save settings', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></button></div>
		</form>
		<?php
	}





	/* ══ Tools ══════════════════════════════════════════════════════════ */

	private function render_tools(): void {
		$counts  = WDJP_Tools::count_enabled();
		$last    = (int) get_option( 'wdjp_last_recalc', 0 );
		$pending = (bool) get_option( 'wdjp_recalc_pending', false );
		?>
		<div class="ajp-grid ajp-grid--2">
			<div class="ajp-card">
				<div class="ajp-card-h"><h3><?php esc_html_e( 'Recalculate stored prices', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h3></div>
				<p class="ajp-muted"><?php esc_html_e( 'Customers always see live prices. Shop sorting, price filters and feeds use the stored price — it refreshes automatically after every rate change, or run it now.', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></p>
				<dl class="ajp-dl ajp-dl--inline">
					<dt><?php esc_html_e( 'Items', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $counts['total'] ) ); ?></dd>
					<dt><?php esc_html_e( 'Last run', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></dt><dd><?php echo esc_html( wdjp_time_ago( $last ) ); ?><?php echo $pending ? ' · ' . esc_html__( 'background refresh queued', 'webdeb-jewellery-pricing-for-woocommerce' ) : ''; ?></dd>
				</dl>
				<div class="ajp-progress ajp-progress--lg" hidden id="ajp-recalc-progress"><span></span></div>
				<p class="ajp-inline-msg" id="ajp-recalc-msg" role="status"></p>
				<button type="button" class="ajp-btn ajp-btn--primary" id="ajp-recalc-btn"><?php self::the_icon( 'refresh', 16 ); ?><?php esc_html_e( 'Recalculate now', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></button>
			</div>

			<div class="ajp-card">
				<div class="ajp-card-h"><h3><?php esc_html_e( 'Backup & restore', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h3></div>
				<p class="ajp-muted"><?php esc_html_e( 'Move metals, purities, stones, pricing and appearance between stores — handy when setting up a client site.', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></p>
				<div class="ajp-btn-row">
					<a class="ajp-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wdjp_export_settings' ), 'wdjp_export' ) ); ?>"><?php self::the_icon( 'download', 16 ); ?><?php esc_html_e( 'Export settings', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></a>
				</div>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ajp-import" data-confirm="<?php esc_attr_e( 'Importing replaces your current settings. Continue?', 'webdeb-jewellery-pricing-for-woocommerce' ); ?>">
					<?php wp_nonce_field( 'wdjp_import', 'wdjp_import_nonce' ); ?>
					<input type="hidden" name="action" value="wdjp_import_settings">
					<input type="file" name="wdjp_import_file" accept="application/json,.json" required>
					<button type="submit" class="ajp-btn"><?php self::the_icon( 'upload', 16 ); ?><?php esc_html_e( 'Import', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></button>
				</form>
			</div>

			<div class="ajp-card ajp-span-2">
				<div class="ajp-card-h"><h3><?php esc_html_e( 'System status', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></h3></div>
				<dl class="ajp-dl ajp-dl--cols">
					<dt><?php esc_html_e( 'Plugin', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></dt><dd><?php echo esc_html( WDJP_VERSION ); ?></dd>
					<dt>WordPress</dt><dd><?php echo esc_html( get_bloginfo( 'version' ) ); ?></dd>
					<dt>WooCommerce</dt><dd><?php echo esc_html( defined( 'WC_VERSION' ) ? WC_VERSION : '—' ); ?></dd>
					<dt>PHP</dt><dd><?php echo esc_html( PHP_VERSION ); ?></dd>
					<dt><?php esc_html_e( 'WooCommerce taxes', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></dt><dd><?php echo wc_tax_enabled() ? esc_html__( 'Enabled', 'webdeb-jewellery-pricing-for-woocommerce' ) : esc_html__( 'Disabled', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></dd>
					<dt><?php esc_html_e( 'Currency', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></dt><dd><?php echo esc_html( get_woocommerce_currency() ); ?></dd>
					<dt>WP-Cron</dt><dd><?php echo ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ? esc_html__( 'Disabled (use a server cron)', 'webdeb-jewellery-pricing-for-woocommerce' ) : esc_html__( 'Enabled', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></dd>
				</dl>
			</div>
		</div>
		<?php
	}

	/* ══ Save handler ═══════════════════════════════════════════════════ */

	public function handle_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'webdeb-jewellery-pricing-for-woocommerce' ) );
		}
		check_admin_referer( 'wdjp_save_settings', 'wdjp_nonce' );

		$tab    = isset( $_POST['wdjp_tab'] ) ? sanitize_key( wp_unslash( $_POST['wdjp_tab'] ) ) : 'dashboard';
		$action = isset( $_POST['wdjp_action'] ) ? sanitize_key( wp_unslash( $_POST['wdjp_action'] ) ) : 'save';
		$msg    = 'saved';
		$back   = $tab;

		switch ( $tab ) {
			case 'metals':
				$msg = $this->save_metals( $action, self::posted_metal() );
				if ( 'quick_rates' === $action ) { $back = 'dashboard'; }
				break;
			case 'karats':
				$msg = $this->save_karats( self::posted_karats() );
				break;
			case 'pricing':
				$this->save_pricing( self::posted_pricing() );
				break;
			default:
				/**
				 * Add-on screens save here. The nonce and capability are already verified;
				 * add-ons read and sanitize their own fields. Return a flash message key.
				 */
				$msg = sanitize_key( (string) apply_filters( 'wdjp_save_tab', 'saved', $tab, $action ) );
		}

		wp_safe_redirect( wdjp_admin_url( $back, [ 'wdjp_msg' => $msg ] ) );
		exit;
	}

	/* ── Posted form data (nonce verified in handle_save) ──────────────── */
	// phpcs:disable WordPress.Security.NonceVerification.Missing

	private static function posted_metal(): array {
		$rates = [];
		if ( isset( $_POST['rates'] ) && is_array( $_POST['rates'] ) ) {
			foreach ( wp_unslash( $_POST['rates'] ) as $id => $rate ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is cast to float below.
				$rates[ sanitize_key( $id ) ] = (float) $rate;
			}
		}
		return [
			'rates'      => $rates,
			'metal_id'   => isset( $_POST['metal_id'] ) ? sanitize_key( wp_unslash( $_POST['metal_id'] ) ) : '',
			'metal_name' => isset( $_POST['metal_name'] ) ? sanitize_text_field( wp_unslash( $_POST['metal_name'] ) ) : '',
			'metal_rate' => isset( $_POST['metal_rate'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['metal_rate'] ) ) : 0.0,
			'metal_gst'  => isset( $_POST['metal_gst'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['metal_gst'] ) ) : 3.0,
		];
	}

	private static function posted_karats(): array {
		$rows = [];
		if ( isset( $_POST['karats'] ) && is_array( $_POST['karats'] ) ) {
			foreach ( map_deep( wp_unslash( $_POST['karats'] ), 'sanitize_text_field' ) as $row ) {
				if ( ! is_array( $row ) ) { continue; }
				$rows[] = [
					'orig'   => (string) ( $row['orig'] ?? '' ),
					'label'  => (string) ( $row['label'] ?? ( $row['orig'] ?? '' ) ),
					'purity' => (float) ( $row['purity'] ?? 0 ),
					'remove' => ! empty( $row['remove'] ),
				];
			}
		}
		return [
			'karats'           => $rows,
			'new_karat_label'  => isset( $_POST['new_karat_label'] ) ? sanitize_text_field( wp_unslash( $_POST['new_karat_label'] ) ) : '',
			'new_karat_purity' => isset( $_POST['new_karat_purity'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['new_karat_purity'] ) ) : 0.0,
		];
	}

	private static function posted_pricing(): array {
		$in = [];
		if ( isset( $_POST['s'] ) && is_array( $_POST['s'] ) ) {
			$raw = wp_unslash( $_POST['s'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every key is sanitized individually below.
			foreach ( [ 'display_price_mode', 'table_position' ] as $k ) {
				$in[ $k ] = isset( $raw[ $k ] ) ? sanitize_key( $raw[ $k ] ) : '';
			}
			foreach ( [ 'gst_fee_label', 'making_fee_label', 'table_title' ] as $k ) {
				$in[ $k ] = isset( $raw[ $k ] ) ? sanitize_text_field( $raw[ $k ] ) : '';
			}
			$in['gst_default']    = isset( $raw['gst_default'] ) ? (float) sanitize_text_field( $raw['gst_default'] ) : 3.0;
			$in['rate_note_text'] = isset( $raw['rate_note_text'] ) ? sanitize_textarea_field( $raw['rate_note_text'] ) : '';
			foreach ( [ 'gst_as_fee', 'cart_breakdown', 'savings_banner', 'cart_item_meta', 'table_collapsed', 'show_rate_note', 'show_header_total', 'block_zero_price' ] as $k ) {
				$in[ $k ] = ! empty( $raw[ $k ] );
			}
		}
		return [
			's'         => $in,
			'gst_slabs' => isset( $_POST['gst_slabs'] ) ? sanitize_text_field( wp_unslash( $_POST['gst_slabs'] ) ) : '',
		];
	}

	// phpcs:enable WordPress.Security.NonceVerification.Missing

	private function save_metals( string $action, array $p ): string {
		if ( $action === 'quick_rates' ) {
			$rates = [];
			foreach ( (array) ( $p['rates'] ?? [] ) as $id => $rate ) { $rates[ sanitize_key( $id ) ] = (float) $rate; }
			WDJP_Metal_Manager::update_rates( $rates );
			return 'rates';
		}
		if ( $action === 'delete' ) {
			$id = sanitize_key( $p['metal_id'] ?? '' );
			if ( WDJP_Metal_Manager::count_products_using_metal( $id ) > 0 ) { return 'in_use'; }
			WDJP_Metal_Manager::delete_metal( $id );
			return 'deleted';
		}

		$id   = sanitize_key( $p['metal_id'] ?? '' );
		$name = sanitize_text_field( (string) ( $p['metal_name'] ?? '' ) );
		$rate = (float) ( $p['metal_rate'] ?? 0 );
		$gst  = (float) ( $p['metal_gst'] ?? 3 );
		if ( $name === '' || $rate <= 0 ) { return 'invalid'; }

		if ( $id && WDJP_Metal_Manager::get_metal_by_id( $id ) ) {
			WDJP_Metal_Manager::update_metal( $id, $name, $rate, $gst );
			return 'saved';
		}
		if ( ! WDJP_Metal_Manager::can_add_metal() ) { return 'invalid'; }
		WDJP_Metal_Manager::add_metal( $name, $rate, $gst );
		return 'saved';
	}

	private function save_karats( array $p ): string {
		$existing = WDJP_Metal_Manager::get_karat_purities();
		$out      = [];
		$i        = 0;
		foreach ( (array) ( $p['karats'] ?? [] ) as $row ) {
			$orig   = sanitize_text_field( (string) ( $row['orig'] ?? '' ) );
			$label  = strtoupper( sanitize_text_field( (string) ( $row['label'] ?? $orig ) ) );
			$purity = min( 100, max( 0, (float) ( $row['purity'] ?? 0 ) ) );
			$i++;
			if ( $label === '' || ! array_key_exists( $orig, $existing ) ) { continue; }
			if ( ! empty( $row['remove'] ) ) { continue; }
			if ( $purity <= 0 ) { $purity = (float) $existing[ $orig ]; }
			$out[ $label ] = $purity;

			// Keep products working when a label is renamed.
			if ( $label !== $orig ) {
				global $wpdb;
				$wpdb->update( $wpdb->postmeta, [ 'meta_value' => $label ], [ 'meta_key' => '_wdjp_karat', 'meta_value' => $orig ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
				if ( function_exists( 'wp_cache_supports' ) && function_exists( 'wp_cache_flush_group' ) && wp_cache_supports( 'flush_group' ) ) {
					wp_cache_flush_group( 'post_meta' );
				} else {
					wp_cache_flush();
				}
			}
		}
		{
			$nl = strtoupper( sanitize_text_field( (string) ( $p['new_karat_label'] ?? '' ) ) );
			$np = min( 100, max( 0, (float) ( $p['new_karat_purity'] ?? 0 ) ) );
			$max = WDJP_Metal_Manager::max_purities();
			if ( $nl !== '' && $np > 0 && ( isset( $out[ $nl ] ) || 0 === $max || count( $out ) < $max ) ) { $out[ $nl ] = $np; }
		}
		if ( empty( $out ) ) { return 'invalid'; }
		WDJP_Metal_Manager::save_karat_purities( $out );
		return 'saved';
	}


	private function save_pricing( array $p ): void {
		$in  = (array) ( $p['s'] ?? [] );
		$cur = wdjp_settings();
		$out = $cur;

		$out['display_price_mode'] = in_array( $in['display_price_mode'] ?? '', [ 'display_total', 'before_tax', 'material' ], true ) ? $in['display_price_mode'] : 'display_total';
		$out['gst_default']        = min( 100, max( 0, (float) ( $in['gst_default'] ?? 3 ) ) );
		$out['table_position']     = in_array( $in['table_position'] ?? '', [ 'summary', 'before_cart', 'after_summary', 'shortcode' ], true ) ? $in['table_position'] : 'summary';
		foreach ( [ 'gst_fee_label', 'making_fee_label', 'table_title' ] as $k ) {
			$v         = sanitize_text_field( (string) ( $in[ $k ] ?? '' ) );
			$out[ $k ] = $v !== '' ? $v : wdjp_default_settings()[ $k ];
		}
		$out['rate_note_text'] = sanitize_textarea_field( (string) ( $in['rate_note_text'] ?? '' ) );
		foreach ( [ 'gst_as_fee', 'cart_breakdown', 'savings_banner', 'cart_item_meta', 'table_collapsed', 'show_rate_note', 'show_header_total', 'block_zero_price' ] as $k ) {
			$out[ $k ] = ! empty( $in[ $k ] ) ? '1' : '0';
		}
		update_option( 'wdjp_settings', $out );

		$slabs = array_values( array_unique( array_filter( array_map( 'floatval', explode( ',', (string) ( $p['gst_slabs'] ?? '' ) ) ), static function ( $v ) { return $v > 0 && $v <= 100; } ) ) );
		if ( $slabs ) { update_option( 'wdjp_gst_slabs', $slabs ); }
	}


}
