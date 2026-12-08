<?php
/**
 * Storzen — Quick Setup Wizard
 *
 * 4-step onboarding wizard:
 * 1. Store type
 * 2. Core modules
 * 3. Conversion boosters
 * 4. Elementor widgets
 *
 * Page slug : storzen-setup-wizard
 * Option    : storzen_wizard_complete
 *
 * @package storzen
 * @since   1.1.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Storzen_Setup_Wizard
 */
if ( ! class_exists( 'Storzen_Setup_Wizard' ) ) {

class Storzen_Setup_Wizard {

	const PAGE_SLUG    = 'storzen-setup-wizard';
	const OPT_COMPLETE = 'storzen_wizard_complete';
	const OPT_NOTICE   = 'storzen_wizard_notice_dismissed';

	public function __construct() {
		/*
		 * Priority 25 — must run AFTER the Storzen panel registers the parent
		 * top-level menu ('storzen') via Panel::_wp_menus(), which itself fires
		 * on `admin_menu` at default priority 10 but is loaded inside an `init`
		 * callback at priority 20 (load_admin_panel). Because WordPress fires
		 * `init` then `admin_menu` sequentially, the panel's add_menu_page() is
		 * always attached before our callback runs at priority 25 — ensuring the
		 * 'storzen' parent exists when add_submenu_page() is called.
		 *
		 * Using priority 10 (the old default) caused WordPress to throw
		 * "Sorry, you are not allowed to access this page" because the parent
		 * slug had not yet been registered when the submenu was added.
		 */
		add_action( 'admin_menu',    array( $this, 'register_page' ), 25 );
		add_action( 'admin_notices', array( $this, 'maybe_show_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_storzen_wizard_save',    array( $this, 'ajax_save' ) );
		add_action( 'wp_ajax_storzen_wizard_dismiss', array( $this, 'ajax_dismiss_notice' ) );
	}

	// ── Admin menu (hidden submenu) ───────────────────────────────────────────

	public function register_page(): void {
		add_submenu_page(
			'storzen',                              // parent slug — must already exist
			__( 'Quick Setup Wizard', 'storzen' ),
			__( 'Setup Wizard', 'storzen' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	// ── Assets (wizard page only) ─────────────────────────────────────────────

	/**
	 * Enqueue the wizard stylesheet/script on the wizard screen only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_assets( $hook_suffix ): void {
		if ( ! is_string( $hook_suffix ) || false === strpos( $hook_suffix, self::PAGE_SLUG ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_enqueue_style( 'storzen-setup-wizard', STORZEN_CSS . '/admin-setup-wizard.css', array(), STORZEN_VERSION );
		wp_enqueue_script( 'storzen-setup-wizard', STORZEN_JS . '/admin-setup-wizard.js', array( 'jquery' ), STORZEN_VERSION, true );
		wp_localize_script(
			'storzen-setup-wizard',
			'storzenWizard',
			array(
				'nonce'       => wp_create_nonce( 'storzen_wizard_save' ),
				'recommended' => $this->get_all_recommended(),
				'i18n'        => array(
					'saving'        => __( 'Saving…', 'storzen' ),
					'summary'       => __( 'Summary', 'storzen' ),
					'modulesEnabled' => __( 'modules enabled', 'storzen' ),
					'widgetsEnabled' => __( 'Elementor widget options enabled', 'storzen' ),
					'saveFailed'    => __( 'Save failed. Please try again.', 'storzen' ),
					'finish'        => __( 'Finish setup', 'storzen' ),
					'requestFailed' => __( 'Request failed. Check your connection.', 'storzen' ),
				),
			)
		);
	}

	// ── Admin notice — show on fresh install ──────────────────────────────────

	public function maybe_show_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( get_option( self::OPT_COMPLETE ) || get_option( self::OPT_NOTICE ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || strpos( $screen->id, 'storzen' ) === false ) {
			return;
		}
		$wizard_url = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		$nonce      = wp_create_nonce( 'storzen_wizard_dismiss' );

		wp_enqueue_script( 'storzen-wizard-notice', STORZEN_JS . '/admin-wizard-notice.js', array( 'jquery' ), STORZEN_VERSION, true );
		?>
		<div class="notice notice-info szw-notice" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;padding:14px 16px;border-left-color:#7c3aed">
			<div style="display:flex;align-items:center;gap:12px">
				<span style="font-size:22px">⚡</span>
				<div>
					<strong><?php esc_html_e( 'Welcome to Storzen!', 'storzen' ); ?></strong>
					<p style="margin:2px 0 0;color:#555"><?php esc_html_e( 'Run the Quick Setup Wizard to enable the right modules for your store in 2 minutes.', 'storzen' ); ?></p>
				</div>
			</div>
			<div style="display:flex;gap:8px;align-items:center">
				<a href="<?php echo esc_url( $wizard_url ); ?>" class="button button-primary" style="background:#1a1a2e;border-color:#1a1a2e;color:#e9d5ff">
					<?php esc_html_e( '⚡ Run Setup Wizard', 'storzen' ); ?>
				</a>
				<button type="button" class="button szw-dismiss" data-nonce="<?php echo esc_attr( $nonce ); ?>">
					<?php esc_html_e( 'Dismiss', 'storzen' ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	// ── AJAX: dismiss notice ──────────────────────────────────────────────────

	public function ajax_dismiss_notice(): void {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		// Both nonce AND capability are required — nonce alone does not
		// prevent a logged-in subscriber/customer from calling this endpoint.
		if ( ! wp_verify_nonce( $nonce, 'storzen_wizard_dismiss' )
			|| ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'storzen' ) ), 403 );
		}

		update_option( self::OPT_NOTICE, '1', false );
		wp_send_json_success();
	}

	// ── AJAX: save wizard settings ────────────────────────────────────────────

	public function ajax_save(): void {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'storzen_wizard_save' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'storzen' ) ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below
		$raw_modules = isset( $_POST['modules'] ) ? wp_unslash( $_POST['modules'] ) : array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below
		$raw_widgets = isset( $_POST['widgets'] ) ? wp_unslash( $_POST['widgets'] ) : array();
		$store_type  = isset( $_POST['store_type'] ) ? sanitize_key( wp_unslash( $_POST['store_type'] ) ) : 'general';

		$module_registry    = class_exists( 'Storzen_Modules' ) ? Storzen_Modules::get_module_definitions() : array();
		$allowed_modules    = array_values( array_intersect( array_keys( $this->get_module_definitions() ), array_keys( $module_registry ) ) );
		$widget_definitions = $this->get_widget_definitions();
		$allowed_widgets    = array_keys( $widget_definitions );

		$modules = array();
		if ( is_array( $raw_modules ) ) {
			foreach ( $raw_modules as $m ) {
				$m = sanitize_key( $m );
				if ( in_array( $m, $allowed_modules, true ) ) {
					$modules[] = $m;
				}
			}
		}
		$modules = array_values( array_unique( $modules ) );

		$widgets = array();
		if ( is_array( $raw_widgets ) ) {
			foreach ( $raw_widgets as $w ) {
				$w = sanitize_key( $w );
				if ( in_array( $w, $allowed_widgets, true ) ) {
					$widgets[] = $w;
				}
			}
		}
		$widgets = array_values( array_unique( $widgets ) );

		// Save module states in the same structure used by Storzen_Modules.
		$module_option = get_option( 'storzen_modules_settings', array() );
		if ( ! is_array( $module_option ) ) {
			$module_option = array();
		}
		$saved_modules = isset( $module_option['modules'] ) && is_array( $module_option['modules'] ) ? $module_option['modules'] : array();
		foreach ( $allowed_modules as $key ) {
			$saved_modules[ $key ] = in_array( $key, $modules, true );
		}
		$module_option['modules'] = $saved_modules;
		update_option( 'storzen_modules_settings', $module_option, false );

		// Widgets only exist inside Elementor. Without a usable Elementor the
		// Widgets step is replaced by a hint and sends nothing, so leave the
		// saved widget toggles exactly as they are instead of switching them off.
		$elementor_ready = $this->is_elementor_ready();
		if ( $elementor_ready ) {
			// Save selections into the Settings-panel options read by Elementor's widget loader.
			$widget_groups = array();
			foreach ( $widget_definitions as $key => $definition ) {
				$tab = $definition['tab'];
				if ( ! isset( $widget_groups[ $tab ] ) ) {
					$widget_groups[ $tab ] = (array) get_option( 'pk_storzen_widgets_' . $tab, array() );
				}
				$widget_groups[ $tab ][ $key ] = in_array( $key, $widgets, true );
			}
			foreach ( $widget_groups as $tab => $values ) {
				update_option( 'pk_storzen_widgets_' . $tab, $values, false );
			}
		}

		// Save store type + mark complete
		update_option( 'storzen_store_type', $store_type );
		update_option( self::OPT_COMPLETE, '1' );

		wp_send_json_success( array(
			'message'      => __( 'Setup complete! Redirecting…', 'storzen' ),
			'redirect_url' => admin_url( 'admin.php?page=storzen&sz_wizard=done' ),
			'modules_on'   => count( $modules ),
			'widgets_on'   => $elementor_ready ? count( $widgets ) : null,
		) );
	}

	/**
	 * Can the Elementor widgets be configured right now?
	 *
	 * @return bool
	 */
	private function is_elementor_ready(): bool {
		if ( ! class_exists( 'Storzen_Setup_Health' ) ) {
			return did_action( 'elementor/loaded' ) > 0;
		}
		$state = Storzen_Setup_Health::elementor_state();
		return 'active' === $state['status'];
	}

	// ── Helper: module definitions ────────────────────────────────────────────

	private function get_module_definitions(): array {
		return array(
			'quick_view'        => __( 'Quick View', 'storzen' ),
			'wishlist'          => __( 'Wishlist', 'storzen' ),
			'variation_swatches'=> __( 'Variation Swatches', 'storzen' ),
			'stock_scarcity'    => __( 'Stock Scarcity', 'storzen' ),
			'sale_notification' => __( 'Sale Notification', 'storzen' ),
			'recently_viewed'   => __( 'Recently Viewed', 'storzen' ),
			'flash_countdown'   => __( 'Flash Countdown', 'storzen' ),
			'shipping_bar'      => __( 'Shipping Bar', 'storzen' ),
			'sticky_atc'        => __( 'Sticky Add to Cart', 'storzen' ),
			'order_bump'        => __( 'Order Bump', 'storzen' ),
			'back_in_stock'     => __( 'Back in Stock', 'storzen' ),
			'compare'           => __( 'Compare', 'storzen' ),
			'announcement_bar'  => __( 'Announcement Bar', 'storzen' ),
			'sale_badge'        => __( 'Sale Badge', 'storzen' ),
		);
	}

	// ── Helper: widget definitions ────────────────────────────────────────────

	private function get_widget_definitions(): array {
		return array(
			'product_card'              => array( 'label' => __( 'Product Card', 'storzen' ), 'tab' => 'shop', 'default' => true ),
			'archive_grid'              => array( 'label' => __( 'Archive Products Grid', 'storzen' ), 'tab' => 'shop', 'default' => true ),
			'product_carousel'          => array( 'label' => __( 'Product Carousel', 'storzen' ), 'tab' => 'shop', 'default' => true ),
			'product_grid_w'            => array( 'label' => __( 'Product Grid', 'storzen' ), 'tab' => 'shop', 'default' => true ),
			'elementor_shop_tab'        => array( 'label' => __( 'Tab Style', 'storzen' ), 'tab' => 'shop', 'default' => true ),
			'elementor_shop_list'       => array( 'label' => __( 'List Style', 'storzen' ), 'tab' => 'shop', 'default' => true ),
			'elementor_shop_sidebar'    => array( 'label' => __( 'Shop With Sidebar', 'storzen' ), 'tab' => 'shop', 'default' => true ),
			'archive_ordering'          => array( 'label' => __( 'Archive Ordering', 'storzen' ), 'tab' => 'shop', 'default' => true ),
			'archive_result_count'      => array( 'label' => __( 'Archive Result Count', 'storzen' ), 'tab' => 'shop', 'default' => true ),
			'archive_title'             => array( 'label' => __( 'Archive Title', 'storzen' ), 'tab' => 'shop', 'default' => true ),
			'product_title'             => array( 'label' => __( 'Product Title', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'product_price'             => array( 'label' => __( 'Product Price', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'product_atc'               => array( 'label' => __( 'Add to Cart', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'product_gallery'           => array( 'label' => __( 'Product Gallery', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'product_desc'              => array( 'label' => __( 'Product Description', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'related_products'          => array( 'label' => __( 'Related Products', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'sticky_atc'                => array( 'label' => __( 'Sticky Add to Cart', 'storzen' ), 'tab' => 'shop_details', 'default' => false ),
			'product_meta'              => array( 'label' => __( 'SKU, Category & Tags', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'product_service_info'      => array( 'label' => __( 'Product Service Info', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'product_reviews'           => array( 'label' => __( 'Product Reviews', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'product_stock_widget'      => array( 'label' => __( 'Product Stock', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'product_upsells'           => array( 'label' => __( 'Upsell Products', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'product_breadcrumbs'       => array( 'label' => __( 'Product Breadcrumbs', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'call_for_price'            => array( 'label' => __( 'Call for Price', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'product_alert_banner'      => array( 'label' => __( 'Product Alert Banner', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'stock_progress_bar_widget' => array( 'label' => __( 'Stock Progress Bar', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'product_badges_widget'     => array( 'label' => __( 'Product Badges', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'product_share_buttons'     => array( 'label' => __( 'Share Buttons', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'recently_viewed_widget'    => array( 'label' => __( 'Recently Viewed', 'storzen' ), 'tab' => 'shop_details', 'default' => true ),
			'cart_empty_message'        => array( 'label' => __( 'Empty Cart Message', 'storzen' ), 'tab' => 'cart', 'default' => true ),
			'cart_cross_sell_widget'    => array( 'label' => __( 'Cross-Sell Products', 'storzen' ), 'tab' => 'cart', 'default' => true ),
			'wc_notices_widget'         => array( 'label' => __( 'WooCommerce Notices', 'storzen' ), 'tab' => 'cart', 'default' => true ),
			'checkout_trust_badges'     => array( 'label' => __( 'Checkout Trust Badges', 'storzen' ), 'tab' => 'checkout', 'default' => true ),
		);
	}

	/** Get saved widget states, falling back to the registered widget defaults. */
	private function get_saved_widget_states(): array {
		$states = array();
		foreach ( $this->get_widget_definitions() as $key => $definition ) {
			$option = get_option( 'pk_storzen_widgets_' . $definition['tab'], array() );
			$states[ $key ] = is_array( $option ) && array_key_exists( $key, $option )
				? (bool) $option[ $key ]
				: (bool) $definition['default'];
		}
		return $states;
	}

	// ── Helper: recommended modules per store type ────────────────────────────

	private function get_all_recommended(): array {
		return array(
			'fashion'  => array( 'quick_view', 'wishlist', 'variation_swatches', 'stock_scarcity', 'sale_badge', 'flash_countdown', 'sticky_atc' ),
			'digital'  => array( 'quick_view', 'flash_countdown', 'order_bump', 'sale_notification', 'recently_viewed', 'announcement_bar' ),
			'physical' => array( 'quick_view', 'wishlist', 'shipping_bar', 'stock_scarcity', 'sale_notification', 'sticky_atc', 'back_in_stock' ),
			'b2b'      => array( 'quick_view', 'compare', 'announcement_bar', 'stock_scarcity', 'recently_viewed', 'sale_badge' ),
			'general'  => array( 'quick_view', 'wishlist', 'stock_scarcity', 'sale_notification', 'sticky_atc', 'flash_countdown', 'shipping_bar' ),
		);
	}

	private function get_recommended( string $store_type ): array {
		$map = $this->get_all_recommended();
		return $map[ $store_type ] ?? $map['general'];
	}

	// ── Render page ───────────────────────────────────────────────────────────

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$nonce       = wp_create_nonce( 'storzen_wizard_save' );
		$modules     = $this->get_module_definitions();
		$widgets     = $this->get_widget_definitions();
		$module_option = get_option( 'storzen_modules_settings', array() );
		$saved_mods    = is_array( $module_option ) && isset( $module_option['modules'] ) && is_array( $module_option['modules'] )
			? $module_option['modules']
			: array();
		$widget_states = $this->get_saved_widget_states();
		$store_type  = get_option( 'storzen_store_type', 'general' );
		$recommended = $this->get_recommended( $store_type );
		$elementor   = class_exists( 'Storzen_Setup_Health' )
			? Storzen_Setup_Health::elementor_state()
			: array( 'status' => did_action( 'elementor/loaded' ) ? 'active' : 'missing', 'message' => '', 'action_url' => '', 'action_label' => '' );
		$elementor_ready = 'active' === $elementor['status'];

		$store_types = array(
			'general'  => array( 'label' => __( 'General store', 'storzen' ),      'desc' => __( 'A bit of everything — a balanced starter set', 'storzen' ),          'icon' => '🛍️' ),
			'fashion'  => array( 'label' => __( 'Fashion & apparel', 'storzen' ),  'desc' => __( 'Clothing, shoes, accessories — swatches, wishlist, quick view', 'storzen' ), 'icon' => '👗' ),
			'digital'  => array( 'label' => __( 'Digital products', 'storzen' ),   'desc' => __( 'Downloads, software, courses — order bump, countdown, social proof', 'storzen' ), 'icon' => '💻' ),
			'physical' => array( 'label' => __( 'Physical goods', 'storzen' ),     'desc' => __( 'General merchandise — shipping bar, stock alerts', 'storzen' ),      'icon' => '📦' ),
			'b2b'      => array( 'label' => __( 'B2B / catalog', 'storzen' ),      'desc' => __( 'Product catalogs — compare, announcements, recently viewed', 'storzen' ), 'icon' => '🏭' ),
		);

		$conversion_modules = array(
			'flash_countdown' => array( 'label' => __( 'Flash Countdown', 'storzen' ),        'desc' => __( 'Urgency timer', 'storzen' )),
			'shipping_bar'    => array( 'label' => __( 'Shipping Bar', 'storzen' ),           'desc' => __( 'Free shipping nudge', 'storzen' )),
			'sticky_atc'      => array( 'label' => __( 'Sticky Add to Cart', 'storzen' ),     'desc' => __( 'Always-visible cart btn', 'storzen' )),
			'order_bump'      => array( 'label' => __( 'Order Bump', 'storzen' ),             'desc' => __( 'Cart upsell', 'storzen' )),
			'back_in_stock'   => array( 'label' => __( 'Back in Stock', 'storzen' ),          'desc' => __( 'Email opt-in', 'storzen' )),
		);
		?>
		<div class="szw-page-overlay">
		<div class="szw-centered-wrap">

		<!-- ── Page Header ───────────────────────────────────────────────── -->
		<div class="szw-head">
			<div class="szw-head-icon">⚡</div>
			<div style="flex:1">
				<h1><?php esc_html_e( 'Quick Setup Wizard', 'storzen' ); ?></h1>
				<p><?php esc_html_e( 'Configure Storzen in 4 steps — takes about 2 minutes.', 'storzen' ); ?></p>
			</div>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=storzen' ) ); ?>"
			   title="<?php esc_attr_e( 'Skip wizard', 'storzen' ); ?>"
			   style="color:rgba(255,255,255,.45);font-size:20px;line-height:1;text-decoration:none;flex-shrink:0;padding:4px;border-radius:6px;transition:color .15s"
			   onmouseover="this.style.color='rgba(255,255,255,.9)'"
			   onmouseout="this.style.color='rgba(255,255,255,.45)'">✕</a>
		</div>

		<!-- ── Step indicators ───────────────────────────────────────────── -->
		<div class="szw-steps" id="szw-steps">
			<div class="szw-step szw-active">
				<div class="szw-step-n">🏪 <?php esc_html_e( 'Step 1', 'storzen' ); ?></div>
				<div class="szw-step-lbl"><?php esc_html_e( 'Store type', 'storzen' ); ?></div>
			</div>
			<div class="szw-step">
				<div class="szw-step-n">⚙️ <?php esc_html_e( 'Step 2', 'storzen' ); ?></div>
				<div class="szw-step-lbl"><?php esc_html_e( 'Core modules', 'storzen' ); ?></div>
			</div>
			<div class="szw-step">
				<div class="szw-step-n">💰 <?php esc_html_e( 'Step 3', 'storzen' ); ?></div>
				<div class="szw-step-lbl"><?php esc_html_e( 'Conversion', 'storzen' ); ?></div>
			</div>
			<div class="szw-step">
				<div class="szw-step-n">🧩 <?php esc_html_e( 'Step 4', 'storzen' ); ?></div>
				<div class="szw-step-lbl"><?php esc_html_e( 'Widgets', 'storzen' ); ?></div>
			</div>
		</div>

		<!-- ── Wizard Card ───────────────────────────────────────────────── -->
		<div class="szw-card">

			<!-- ── Step 1: Store type ──────────────────────────────────── -->
			<div id="szw-step-0">
				<div class="szw-card-head">
					<div class="szw-card-icon">🏪</div>
					<div>
						<h2><?php esc_html_e( 'What type of WooCommerce store do you run?', 'storzen' ); ?></h2>
						<p><?php esc_html_e( "We'll recommend the best modules for your store.", 'storzen' ); ?></p>
					</div>
				</div>
				<div class="szw-body">
					<div class="szw-store-grid">
						<?php foreach ( $store_types as $key => $data ) :
							$checked = $store_type === $key;
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- values escaped below
						?>
						<label class="szw-store-opt<?php echo $checked ? ' szw-sel' : ''; ?>">
							<input type="radio" name="szw_store_type" value="<?php echo esc_attr( $key ); ?>"<?php checked( $checked ); ?>>
							<span class="szw-store-icon" aria-hidden="true"><?php echo esc_html( $data['icon'] ); ?></span>
							<div>
								<div class="szw-store-opt-lbl"><?php echo esc_html( $data['label'] ); ?></div>
								<div class="szw-store-opt-desc"><?php echo esc_html( $data['desc'] ); ?></div>
							</div>
						</label>
						<?php endforeach; ?>
					</div>
				</div>
				<div class="szw-footer">
					<div class="szw-progress">
						<div class="szw-progress-bar"><div class="szw-progress-fill" style="width:25%"></div></div>
						<span>1 / 4</span>
					</div>
					<button type="button" class="button szw-btn szw-btn-primary szw-next" data-step="0">
						<?php esc_html_e( 'Next', 'storzen' ); ?> →
					</button>
				</div>
			</div>

			<!-- ── Step 2: Core modules ────────────────────────────────── -->
			<div id="szw-step-1" style="display:none">
				<div class="szw-card-head">
					<div class="szw-card-icon">⚙️</div>
					<div>
						<h2><?php esc_html_e( 'Enable core modules', 'storzen' ); ?></h2>
						<p><?php esc_html_e( 'Recommended for your store type. Toggle any on or off.', 'storzen' ); ?></p>
					</div>
				</div>
		<div class="szw-body">
					<div class="szw-mod-grid" id="szw-core-mods">
						<?php foreach ( array_diff_key( $modules, $conversion_modules ) as $key => $label ) :
							$on = array_key_exists( $key, $saved_mods ) ? (bool) $saved_mods[ $key ] : in_array( $key, $recommended, true ); ?>
						<label class="szw-mod<?php echo $on ? ' szw-on' : ''; ?>" data-key="<?php echo esc_attr( $key ); ?>">
							<input type="checkbox" name="szw_modules[]" value="<?php echo esc_attr( $key ); ?>"<?php checked( $on ); ?>>
							<div>
								<div class="szw-mod-name"><?php echo esc_html( $label ); ?></div>
							</div>
						</label>
						<?php endforeach; ?>
					</div>
				</div>
				<div class="szw-footer">
					<div class="szw-progress">
						<div class="szw-progress-bar"><div class="szw-progress-fill" style="width:50%"></div></div>
						<span>2 / 4</span>
					</div>
					<div style="display:flex;gap:8px">
						<button type="button" class="button szw-btn szw-btn-secondary szw-prev" data-step="1">← <?php esc_html_e( 'Back', 'storzen' ); ?></button>
						<button type="button" class="button szw-btn szw-btn-primary szw-next" data-step="1"><?php esc_html_e( 'Next', 'storzen' ); ?> →</button>
					</div>
				</div>
			</div>

			<!-- ── Step 3: Conversion boosters ────────────────────────── -->
			<div id="szw-step-2" style="display:none">
				<div class="szw-card-head">
					<div class="szw-card-icon">💰</div>
					<div>
						<h2><?php esc_html_e( 'Conversion boosters', 'storzen' ); ?></h2>
						<p><?php esc_html_e( 'Increase average order value and reduce cart abandonment.', 'storzen' ); ?></p>
					</div>
				</div>
				<div class="szw-body">
					<div class="szw-conv-grid">
						<?php foreach ( $conversion_modules as $key => $data ) :
							$on         = array_key_exists( $key, $saved_mods ) ? (bool) $saved_mods[ $key ] : in_array( $key, $recommended, true );
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- values escaped below
							?>
						<label class="szw-conv<?php echo $on ? ' szw-on' : ''; ?>"
							   data-key="<?php echo esc_attr( $key ); ?>">
							<input type="checkbox" name="szw_conv_modules[]" value="<?php echo esc_attr( $key ); ?>"<?php checked( $on ); ?>>
							<div>
								<div class="szw-conv-name">
									<?php echo esc_html( $data['label'] ); ?>
								</div>
								<div class="szw-conv-desc"><?php echo esc_html( $data['desc'] ); ?></div>
							</div>
						</label>
						<?php endforeach; ?>
					</div>
				</div>
				<div class="szw-footer">
					<div class="szw-progress">
						<div class="szw-progress-bar"><div class="szw-progress-fill" style="width:75%"></div></div>
						<span>3 / 4</span>
					</div>
					<div style="display:flex;gap:8px">
						<button type="button" class="button szw-btn szw-btn-secondary szw-prev" data-step="2">← <?php esc_html_e( 'Back', 'storzen' ); ?></button>
						<button type="button" class="button szw-btn szw-btn-primary szw-next" data-step="2"><?php esc_html_e( 'Next', 'storzen' ); ?> →</button>
					</div>
				</div>
			</div>

			<!-- ── Step 4: Widgets ─────────────────────────────────────── -->
			<div id="szw-step-3" style="display:none">
				<div class="szw-card-head">
					<div class="szw-card-icon">🧩</div>
					<div>
						<h2><?php esc_html_e( 'Elementor widgets', 'storzen' ); ?></h2>
						<p><?php esc_html_e( 'Choose which widgets to load in your Elementor editor.', 'storzen' ); ?></p>
					</div>
				</div>
				<div class="szw-body">
					<?php if ( $elementor_ready ) : ?>
					<div class="szw-widget-grid">
						<?php
						foreach ( $widgets as $key => $widget ) :
							$on = $widget_states[ $key ]; ?>
						<label class="szw-widget<?php echo $on ? ' szw-on' : ''; ?>" data-key="<?php echo esc_attr( $key ); ?>">
							<input type="checkbox" name="szw_widgets[]" value="<?php echo esc_attr( $key ); ?>"<?php checked( $on ); ?>>
							<span class="szw-widget-name"><?php echo esc_html( $widget['label'] ); ?></span>
						</label>
						<?php endforeach; ?>
					</div>
					<div class="szw-info-box" style="margin-top:12px">
						<span aria-hidden="true">⚡</span>
						<span><?php esc_html_e( 'Only enabled widgets load in Elementor. Disabled widgets have zero performance impact.', 'storzen' ); ?></span>
					</div>
					<?php else : ?>
					<div class="szw-el-missing" id="szw-el-missing" role="status">
						<div class="szw-el-missing-icon" aria-hidden="true">🧩</div>
						<div>
							<h3><?php esc_html_e( 'Elementor is needed for widgets', 'storzen' ); ?></h3>
							<p><?php echo esc_html( $elementor['message'] ); ?></p>
							<p class="szw-el-missing-note"><?php esc_html_e( 'You can finish the setup now — your modules will be saved and work without Elementor. Come back to this wizard once Elementor is active to choose widgets.', 'storzen' ); ?></p>
							<?php if ( ! empty( $elementor['action_url'] ) && ! empty( $elementor['action_label'] ) ) : ?>
								<a class="button szw-btn szw-btn-secondary" href="<?php echo esc_url( $elementor['action_url'] ); ?>"><?php echo esc_html( $elementor['action_label'] ); ?></a>
							<?php endif; ?>
						</div>
					</div>
					<?php endif; ?>
				</div>
				<div class="szw-footer">
					<div class="szw-progress">
						<div class="szw-progress-bar"><div class="szw-progress-fill" style="width:100%"></div></div>
						<span>4 / 4</span>
					</div>
					<div style="display:flex;gap:8px">
						<button type="button" class="button szw-btn szw-btn-secondary szw-prev" data-step="3">← <?php esc_html_e( 'Back', 'storzen' ); ?></button>
						<button type="button" class="button szw-btn szw-btn-primary" id="szw-finish">
							🚀 <?php esc_html_e( 'Finish setup', 'storzen' ); ?>
						</button>
					</div>
				</div>
			</div>

			<!-- ── Done ────────────────────────────────────────────────── -->
			<div id="szw-done" style="display:none">
				<div class="szw-success">
					<div class="szw-success-icon">🎉</div>
					<h2 class="szw-success-title"><?php esc_html_e( 'Your store is ready!', 'storzen' ); ?></h2>
					<p class="szw-success-desc"><?php esc_html_e( 'Your selections have been saved. Enabled modules and widgets are ready to use where supported.', 'storzen' ); ?></p>
					<div class="szw-success-summary" id="szw-summary"></div>
					<div class="szw-action-group">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=storzen' ) ); ?>" class="button szw-btn szw-btn-primary">
							<?php esc_html_e( '→ Go to Storzen settings', 'storzen' ); ?>
						</a>
						<?php if ( $elementor_ready ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=storzen-import-templates' ) ); ?>" class="button szw-btn szw-btn-secondary">
							<?php esc_html_e( '🗂 Browse templates', 'storzen' ); ?>
						</a>
						<?php endif; ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=storzen-modules' ) ); ?>" class="button szw-btn szw-btn-secondary">
							<?php esc_html_e( '✔ Check setup health', 'storzen' ); ?>
						</a>
					</div>
				</div>
			</div>

		</div><!-- .szw-card -->


		</div><!-- .szw-centered-wrap -->
		</div><!-- .szw-page-overlay -->
		<?php
	}

	// ── Static: show notice on first activation ───────────────────────────────

	public static function on_activation(): void {
		delete_option( self::OPT_COMPLETE );
		delete_option( self::OPT_NOTICE );
	}

} // end class Storzen_Setup_Wizard

} // end if class_exists Storzen_Setup_Wizard
