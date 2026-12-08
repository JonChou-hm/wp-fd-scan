<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PXWFCM_Admin {

	public function __construct() {
		// Priority 99 — FluentCart's own top-level menu ('fluent-cart') must
		// already be registered before we call add_submenu_page() against it,
		// or WordPress silently builds a broken link (missing the
		// admin.php?page= prefix) for our submenu item instead of erroring,
		// and clicking it just bounces to the dashboard.
		add_action( 'admin_menu', array( $this, 'menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function menu() {
		add_submenu_page(
			'fluent-cart',
			'WooCommerce Migrator',
			'WC Migrator',
			'manage_options',
			'pxwfcm-migrator',
			array( $this, 'render' )
		);
		// Fallback top-level menu in case FluentCart's menu slug differs / isn't registered yet.
		if ( ! defined( 'PXWFCM_HAS_TOPLEVEL' ) ) {
			add_menu_page(
				'WC to FluentCart Migrator',
				'WC → FluentCart',
				'manage_options',
				'pxwfcm-migrator-top',
				array( $this, 'render' ),
				'dashicons-randomize',
				58
			);
		}
	}

	public function assets( $hook ) {
		if ( strpos( $hook, 'pxwfcm-migrator' ) === false ) {
			return;
		}
		wp_enqueue_style( 'pxwfcm-admin', PXWFCM_URL . 'assets/admin.css', array(), PXWFCM_VERSION );
		wp_enqueue_script( 'pxwfcm-admin', PXWFCM_URL . 'assets/admin.js', array( 'jquery' ), PXWFCM_VERSION, true );
		wp_localize_script(
			'pxwfcm-admin',
			'PXWFCM',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'pxwfcm_nonce' ),
			)
		);
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$wc_ok = class_exists( 'WooCommerce' );
		$fc_ok = class_exists( 'FluentCart\App\Models\Product' ) || defined( 'FLUENT_CART_VERSION' ) || function_exists( 'FluentCartApi' );
		?>
		<div class="wrap pxwfcm-wrap">

			<div class="pxwfcm-header">
				<div class="pxwfcm-header-title">
					<h1>Pxel Migration Toolkit for FluentCart</h1>
					<span class="pxwfcm-version">v<?php echo esc_html( PXWFCM_VERSION ); ?></span>
				</div>
				<p class="pxwfcm-header-sub">Reads from WooCommerce, writes into FluentCart. Your WooCommerce store is never modified — re-running a step is safe, already-migrated records are skipped, not duplicated.</p>
			</div>

			<div class="pxwfcm-requirements">
				<span class="pxwfcm-req <?php echo esc_attr( $wc_ok ? 'pxwfcm-req-ok' : 'pxwfcm-req-bad' ); ?>">
					<?php echo esc_html( $wc_ok ? '✓' : '✕' ); ?> WooCommerce <?php echo esc_html( $wc_ok ? 'active' : 'not detected' ); ?>
				</span>
				<span class="pxwfcm-req <?php echo esc_attr( $fc_ok ? 'pxwfcm-req-ok' : 'pxwfcm-req-bad' ); ?>">
					<?php echo esc_html( $fc_ok ? '✓' : '✕' ); ?> FluentCart <?php echo esc_html( $fc_ok ? 'active' : 'not detected' ); ?>
				</span>
			</div>

			<div class="notice notice-warning pxwfcm-notice"><p><strong>Before you run this on production:</strong> take a database backup, and rehearse on a staging copy first — or turn on Dry Run in the Migration tab to preview what each step would do without writing anything. Downloadable file attachments and product categories/tags are not migrated automatically — re-link those in FluentCart afterward.</p></div>

			<div class="pxwfcm-tabs">
				<button type="button" class="pxwfcm-tab-btn active" data-tab="preflight">Pre-flight Check</button>
				<button type="button" class="pxwfcm-tab-btn" data-tab="migrate">Migration</button>
				<button type="button" class="pxwfcm-tab-btn" data-tab="settings">Settings</button>
				<button type="button" class="pxwfcm-tab-btn" data-tab="tools">Maintenance Tools</button>
				<button type="button" class="pxwfcm-tab-btn" data-tab="log">Activity Log</button>
			</div>

			<div class="pxwfcm-tab-panel" data-tab-panel="preflight">
				<div class="pxwfcm-card">
					<h2>Pre-flight Check</h2>
					<p class="description">Read-only against both WooCommerce and FluentCart — this only looks, it doesn't write anything. Run it before Step 1 to see what will actually happen, and catch likely problem spots (unsupported product types, $0 prices, missing emails) while they're still cheap to fix in WooCommerce.</p>
					<button id="pxwfcm-run-preflight" class="button button-primary">Run Pre-flight Check</button>
					<div id="pxwfcm-preflight-results"></div>
				</div>
			</div>

			<div class="pxwfcm-tab-panel" data-tab-panel="migrate" hidden>
				<div class="pxwfcm-dry-run-toggle">
					<label>
						<input type="checkbox" id="pxwfcm-dry-run" />
						<strong>Dry run</strong> — simulate every step, log what would happen, write nothing to FluentCart.
					</label>
				</div>
				<div id="pxwfcm-dry-run-banner" class="notice notice-info pxwfcm-dry-run-banner" hidden>
					<p><strong>Dry run is ON.</strong> Nothing below will be written to FluentCart. Turn it off when you're ready for a real migration.</p>
				</div>

				<div id="pxwfcm-steps" class="pxwfcm-steps">
					<?php $this->render_step( 'customer', '1', 'Customers', 'Deduplicated by email across all orders and registered users.' ); ?>
					<?php $this->render_step( 'product', '2', 'Products', 'Simple, variable, and External/Affiliate products, with variations.' ); ?>
					<?php $this->render_step( 'order', '3', 'Orders', 'Line items, addresses, transactions, refunds, applied coupons.' ); ?>
					<?php $this->render_step( 'coupon', '4', 'Coupons', 'Discount codes, limits, and product restrictions.' ); ?>
					<?php $this->render_step( 'subscription', '5', 'Subscriptions', 'Only runs if WooCommerce Subscriptions is active.' ); ?>
					<?php $this->render_step( 'recount', '6', 'Recount & Verify', 'Rebuilds customer LTV/purchase stats and coupon use counts from migrated orders.' ); ?>
				</div>

				<p class="pxwfcm-actions">
					<button id="pxwfcm-run-all" class="button button-primary button-hero">Run Full Migration</button>
					<button id="pxwfcm-reset" class="button">Reset Migration Bookkeeping</button>
				</p>
			</div>

			<div class="pxwfcm-tab-panel" data-tab-panel="settings" hidden>
				<div class="pxwfcm-card">
					<h2>Product Fulfillment Type</h2>
					<p class="description">Governs how new products are classified when migrated (Step 2). External/Affiliate products are always migrated as Digital regardless of this setting.</p>
					<select id="pxwfcm-fulfillment-override">
						<option value="auto" <?php selected( PXWFCM_Helper::get_fulfillment_override(), 'auto' ); ?>>Auto-detect from WooCommerce's Virtual/Downloadable flags</option>
						<option value="digital" <?php selected( PXWFCM_Helper::get_fulfillment_override(), 'digital' ); ?>>Force all products to Digital</option>
						<option value="physical" <?php selected( PXWFCM_Helper::get_fulfillment_override(), 'physical' ); ?>>Force all products to Physical</option>
						<option value="service" <?php selected( PXWFCM_Helper::get_fulfillment_override(), 'service' ); ?>>Force all products to Service</option>
					</select>
					<p class="description">If your store delivers files outside WooCommerce (Envato, Freemius, Gumroad, etc.), WooCommerce's own Virtual/Downloadable checkboxes are usually never set — "Auto-detect" then migrates everything as Physical. Force Digital in that case. This only affects products migrated <em>after</em> you change it.</p>
					<p class="pxwfcm-status" id="pxwfcm-fulfillment-save-status"></p>
				</div>
			</div>

			<div class="pxwfcm-tab-panel" data-tab-panel="tools" hidden>
				<div class="pxwfcm-card">
					<h2>Fix Already-Migrated Records</h2>
					<p class="description">Safe — these update existing FluentCart records in place. They never create or delete anything.</p>

					<?php $this->render_tool( 'pxwfcm-fix-prices', 'Fix Prices', 'Corrects product/variation prices stored as a plain decimal instead of cents (e.g. $16 showing as $0.16).' ); ?>
					<?php $this->render_tool( 'pxwfcm-fix-stock', 'Fix Stock', "Corrects out-of-stock products/variations that migrated as unlimited stock (WooCommerce items not using quantity tracking), and re-derives price for variable products that fell back to $0." ); ?>
					<?php $this->render_tool( 'pxwfcm-fix-fulfillment', 'Fix Fulfillment Type', "Re-applies the Settings tab's fulfillment type to products already in FluentCart." ); ?>
					<?php $this->render_tool( 'pxwfcm-fix-external', 'Fix External/Affiliate Products', 'Marks them inactive/out-of-stock/Digital and stores the outbound URL + button text as product meta (external_product_url, external_product_button) for your template to read.' ); ?>
				</div>

				<div class="pxwfcm-card pxwfcm-danger-zone">
					<h2>⚠ Danger Zone</h2>
					<p class="description">These delete data. Each asks for confirmation and skips any record with orders attached as a safety net — but double-check before clicking.</p>

					<?php $this->render_tool( 'pxwfcm-reset-products', 'Clear Product Mapping', 'Use after deleting products directly from FluentCart, so Step 2 recreates them instead of skipping them. Only clears product bookkeeping.', true ); ?>
					<?php $this->render_tool( 'pxwfcm-delete-customers', 'Delete Migrated Customers', 'Deletes FluentCart customers matching current WooCommerce data, and clears the customer mapping.', true ); ?>
					<?php $this->render_tool( 'pxwfcm-delete-all-customers', 'Delete ALL FluentCart Customers', 'Broader — deletes every customer in FluentCart regardless of origin. Use if FluentCart has leftover test/demo customers.', true ); ?>
				</div>
			</div>

			<div class="pxwfcm-tab-panel" data-tab-panel="log" hidden>
				<div id="pxwfcm-log" class="pxwfcm-log"></div>
			</div>

		</div>
		<?php
	}

	protected function render_step( $key, $number, $title, $desc ) {
		?>
		<div class="pxwfcm-step" data-step="<?php echo esc_attr( $key ); ?>">
			<div class="pxwfcm-step-head">
				<div class="pxwfcm-step-title">
					<span class="pxwfcm-step-number"><?php echo esc_html( $number ); ?></span>
					<h3><?php echo esc_html( $title ); ?></h3>
				</div>
				<button class="button pxwfcm-run-step">Run</button>
			</div>
			<p class="description"><?php echo esc_html( $desc ); ?></p>
			<div class="pxwfcm-progress"><div class="pxwfcm-progress-bar"></div></div>
			<p class="pxwfcm-status pxwfcm-count">Loading…</p>
		</div>
		<?php
	}

	protected function render_tool( $id, $title, $desc, $danger = false ) {
		?>
		<div class="pxwfcm-tool-row <?php echo esc_attr( $danger ? 'pxwfcm-tool-danger' : '' ); ?>">
			<div class="pxwfcm-tool-info">
				<strong><?php echo esc_html( $title ); ?></strong>
				<p class="description"><?php echo esc_html( $desc ); ?></p>
			</div>
			<div class="pxwfcm-tool-action">
				<button id="<?php echo esc_attr( $id ); ?>" class="button <?php echo esc_attr( $danger ? 'pxwfcm-btn-danger' : '' ); ?>"><?php echo esc_html( $title ); ?></button>
				<p class="pxwfcm-status" id="<?php echo esc_attr( $id ); ?>-status"></p>
			</div>
		</div>
		<?php
	}
}
