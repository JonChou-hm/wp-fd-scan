<?php
/**
 * Admin interface and menu manager.
 *
 * @package BajBulk\CatalogEditor
 */

namespace BajBulk;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BajBulk\Admin', false ) ) {

/**
 * Class Admin
 */
class Admin {

	/**
	 * Hook suffix for admin page.
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Initialize admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 55 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Register admin submenu under WooCommerce.
	 */
	public static function register_menu() {
		self::$hook_suffix = add_submenu_page(
			'woocommerce',
			__( 'BajBulk Catalog Editor', 'bajbulk-catalog-editor' ),
			__( 'Bulk Editor', 'bajbulk-catalog-editor' ),
			'manage_woocommerce',
			'bajbulk-catalog-editor',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_assets( $hook ) {
		if ( $hook !== self::$hook_suffix ) {
			return;
		}

		$version = BAJBULK_VERSION;

		// CSS
		wp_enqueue_style(
			'bajbulk-admin',
			BAJBULK_PLUGIN_URL . 'admin/css/admin.css',
			array(),
			$version
		);

		// Core JS
		wp_enqueue_script(
			'bajbulk-admin',
			BAJBULK_PLUGIN_URL . 'admin/js/admin.js',
			array( 'jquery' ),
			$version,
			true
		);

		wp_enqueue_script(
			'bajbulk-bulk-editor',
			BAJBULK_PLUGIN_URL . 'admin/js/bulk-editor.js',
			array( 'jquery', 'bajbulk-admin' ),
			$version,
			true
		);

		wp_enqueue_script(
			'bajbulk-price-manager',
			BAJBULK_PLUGIN_URL . 'admin/js/price-manager.js',
			array( 'jquery', 'bajbulk-admin' ),
			$version,
			true
		);

		wp_enqueue_script(
			'bajbulk-stock-manager',
			BAJBULK_PLUGIN_URL . 'admin/js/stock-manager.js',
			array( 'jquery', 'bajbulk-admin' ),
			$version,
			true
		);

		wp_enqueue_script(
			'bajbulk-import-export',
			BAJBULK_PLUGIN_URL . 'admin/js/import-export.js',
			array( 'jquery', 'bajbulk-admin' ),
			$version,
			true
		);

		// Pass configuration to JS
		wp_localize_script(
			'bajbulk-admin',
			'bajbulk',
			array(
				'ajax_url'       => admin_url( 'admin-ajax.php' ),
				'export_url'     => admin_url( 'admin-post.php?action=bajbulk_export_csv' ),
				'nonce'          => wp_create_nonce( 'bajbulk_nonce' ),
				'export_nonce'   => wp_create_nonce( 'bajbulk_export_nonce' ),
				'per_page'       => absint( get_option( 'bajbulk_products_per_page', 25 ) ),
				'currency'       => get_woocommerce_currency_symbol(),
				'is_pro'         => bajbulk_is_pro_active(),
				'i18n'           => array(
					'saved'           => __( 'Saved', 'bajbulk-catalog-editor' ),
					'saving'          => __( 'Saving...', 'bajbulk-catalog-editor' ),
					'error'           => __( 'An error occurred.', 'bajbulk-catalog-editor' ),
					'confirm_delete'  => __( 'Are you sure you want to permanently delete selected products?', 'bajbulk-catalog-editor' ),
					'confirm_trash'   => __( 'Are you sure you want to trash selected products?', 'bajbulk-catalog-editor' ),
					'confirm_apply'   => __( 'Are you sure you want to apply these changes to your live catalog?', 'bajbulk-catalog-editor' ),
					'select_products' => __( 'Please select at least one product.', 'bajbulk-catalog-editor' ),
					'no_products'     => __( 'No products found matching the criteria.', 'bajbulk-catalog-editor' ),
				),
			)
		);

		// Allow Pro plugin to enqueue its extra scripts
		do_action( 'bajbulk_enqueue_admin_assets', $hook );
	}

	/**
	 * Render the main application container.
	 */
	public static function render_page() {
		$is_pro        = class_exists( 'BajBulk_Pro' );
		$is_pro_active = bajbulk_is_pro_active();
		?>
		<div id="bajbulk-app" class="wbpm-wrap">
			<header class="wbpm-header">
				<div class="wbpm-header-left">
					<h1 class="wbpm-title">
						<svg class="wbpm-logo" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<rect x="2" y="3" width="20" height="18" rx="2"/>
							<line x1="8" y1="3" x2="8" y2="21"/>
							<line x1="16" y1="3" x2="16" y2="21"/>
							<line x1="2" y1="9" x2="22" y2="9"/>
							<line x1="2" y1="15" x2="22" y2="15"/>
						</svg>
						<?php echo esc_html( $is_pro_active ? __( 'BajBulk Pro', 'bajbulk-catalog-editor' ) : __( 'BajBulk Catalog Editor', 'bajbulk-catalog-editor' ) ); ?>
						<span class="wbpm-version"><?php echo esc_html( 'v' . ( $is_pro_active && defined( 'BAJBULK_PRO_VERSION' ) ? BAJBULK_PRO_VERSION : BAJBULK_VERSION ) ); ?></span>
					</h1>
				</div>
				<div class="wbpm-header-right">
					<?php if ( $is_pro ) : ?>
						<?php if ( $is_pro_active ) : ?>
							<span class="wbpm-badge" style="background:#10b981; color:#fff; font-weight:700; font-size:12px; padding:4px 12px; border-radius:20px;">
								✓ <?php esc_html_e( 'Pro Active', 'bajbulk-catalog-editor' ); ?>
							</span>
						<?php else : ?>
							<span class="wbpm-badge" style="background:#ef4444; color:#fff; font-weight:700; font-size:12px; padding:4px 12px; border-radius:20px; cursor:pointer;" onclick="BajBulk.switchTab('settings')">
								🔒 <?php esc_html_e( 'Pro Locked (License Inactive)', 'bajbulk-catalog-editor' ); ?>
							</span>
						<?php endif; ?>
					<?php else : ?>
						<button type="button" onclick="BajBulk.switchTab('upgrade')" class="wbpm-btn" style="background: linear-gradient(135deg, #f59e0b, #d97706); color:#fff; font-weight:700; font-size:12px; padding:6px 14px; border-radius:20px; border:none; cursor:pointer; display:inline-flex; align-items:center; gap:5px; box-shadow: 0 2px 8px rgba(245,158,11,0.3);">
							⚡ <?php esc_html_e( 'Upgrade to Pro', 'bajbulk-catalog-editor' ); ?>
						</button>
					<?php endif; ?>
					<span class="wbpm-header-badge" id="bajbulk-product-count"></span>
				</div>
			</header>

			<nav class="wbpm-tabs" role="tablist">
				<button class="wbpm-tab active" data-tab="dashboard" role="tab" aria-selected="true">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
					<?php esc_html_e( 'Dashboard', 'bajbulk-catalog-editor' ); ?>
				</button>
				<button class="wbpm-tab" data-tab="bulk-editor" role="tab">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
					<?php esc_html_e( 'Bulk Editor', 'bajbulk-catalog-editor' ); ?>
				</button>
				<button class="wbpm-tab" data-tab="price-manager" role="tab">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
					<?php esc_html_e( 'Price Manager', 'bajbulk-catalog-editor' ); ?>
				</button>
				<button class="wbpm-tab" data-tab="stock-manager" role="tab">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
					<?php esc_html_e( 'Stock Manager', 'bajbulk-catalog-editor' ); ?>
				</button>
				<button class="wbpm-tab" data-tab="import-export" role="tab">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
					<?php esc_html_e( 'Import / Export', 'bajbulk-catalog-editor' ); ?>
				</button>

				<?php
				// Action hook for Pro to add its tabs (Find & Replace, History, Scheduler)
				do_action( 'bajbulk_render_admin_tabs' );
				?>

				<button class="wbpm-tab" data-tab="settings" role="tab">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
					<?php esc_html_e( 'Settings', 'bajbulk-catalog-editor' ); ?>
				</button>
				<button class="wbpm-tab" data-tab="upgrade" role="tab" style="color: #d97706; font-weight: 600;">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
					<?php esc_html_e( 'Upgrade to Pro', 'bajbulk-catalog-editor' ); ?>
					<span style="background: #fef3c7; color: #d97706; font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 10px; margin-left: 2px;">PRO</span>
				</button>
			</nav>

			<main class="wbpm-content">
				<div class="wbpm-tab-panel active" data-panel="dashboard">
					<?php include BAJBULK_PLUGIN_DIR . 'admin/views/dashboard.php'; ?>
				</div>
				<div class="wbpm-tab-panel" data-panel="bulk-editor">
					<?php include BAJBULK_PLUGIN_DIR . 'admin/views/bulk-editor.php'; ?>
				</div>
				<div class="wbpm-tab-panel" data-panel="price-manager">
					<?php include BAJBULK_PLUGIN_DIR . 'admin/views/price-manager.php'; ?>
				</div>
				<div class="wbpm-tab-panel" data-panel="stock-manager">
					<?php include BAJBULK_PLUGIN_DIR . 'admin/views/stock-manager.php'; ?>
				</div>
				<div class="wbpm-tab-panel" data-panel="import-export">
					<?php include BAJBULK_PLUGIN_DIR . 'admin/views/import-export.php'; ?>
				</div>

				<?php
				// Action hook for Pro to add its tab panels
				do_action( 'bajbulk_render_admin_panels' );
				?>

				<div class="wbpm-tab-panel" data-panel="settings">
					<?php include BAJBULK_PLUGIN_DIR . 'admin/views/settings.php'; ?>
				</div>
				<div class="wbpm-tab-panel" data-panel="upgrade">
					<?php include BAJBULK_PLUGIN_DIR . 'admin/views/upgrade.php'; ?>
				</div>
			</main>

			<!-- Toast Container -->
			<div id="bajbulk-toasts" class="wbpm-toasts"></div>

			<!-- Confirmation Modal -->
			<div id="bajbulk-modal" class="wbpm-modal" style="display:none">
				<div class="wbpm-modal-overlay"></div>
				<div class="wbpm-modal-dialog">
					<div class="wbpm-modal-header">
						<h3 class="wbpm-modal-title"></h3>
						<button class="wbpm-modal-close">&times;</button>
					</div>
					<div class="wbpm-modal-body"></div>
					<div class="wbpm-modal-footer">
						<button class="wbpm-btn wbpm-btn-secondary wbpm-modal-cancel"><?php esc_html_e( 'Cancel', 'bajbulk-catalog-editor' ); ?></button>
						<button class="wbpm-btn wbpm-btn-primary wbpm-modal-confirm"><?php esc_html_e( 'Confirm', 'bajbulk-catalog-editor' ); ?></button>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
}
