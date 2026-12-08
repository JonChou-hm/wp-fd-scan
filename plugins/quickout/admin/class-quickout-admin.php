<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Quickout_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_settings_save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'in_admin_header', array( __CLASS__, 'suppress_foreign_notices' ) );
	}

	/**
	 * Other active plugins hook admin_notices/all_admin_notices globally, so
	 * their banners (e.g. CartFlows' own "help us build features" ad) were
	 * bleeding into every Quickout admin screen. Scoped to screens Quickout
	 * itself owns (both CPTs' list/edit screens and every Quickout submenu
	 * page, all of which share the `quickout` prefix in their screen id) —
	 * every notice actually shown on those screens is rendered directly in
	 * the page markup, not via these hooks, so it's safe to clear everything
	 * else specifically there.
	 */
	public static function suppress_foreign_notices() {
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( $screen->id, 'quickout' ) ) {
			return;
		}
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
	}

	public static function register_menu() {
		// Parent menu item is the quickout_funnel CPT list (registered with
		// show_in_menu = 'edit.php?post_type=quickout_funnel'); we just add
		// extra pages under it here.
		add_submenu_page(
			'edit.php?post_type=quickout_funnel',
			__( 'Checkout Fields', 'quickout' ),
			__( 'Checkout Fields', 'quickout' ),
			'manage_woocommerce',
			'quickout-checkout-fields',
			array( __CLASS__, 'render_checkout_fields_page' )
		);

		add_submenu_page(
			'edit.php?post_type=quickout_funnel',
			__( 'Upgrade to Pro', 'quickout' ),
			__( 'Upgrade to Pro', 'quickout' ),
			'manage_woocommerce',
			'quickout-upgrade',
			array( __CLASS__, 'render_upgrade_page' )
		);
	}

	public static function enqueue( $hook ) {
		if ( strpos( $hook, 'quickout' ) === false && 'edit.php' !== $hook && 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'quickout-admin', QUICKOUT_URL . 'admin/assets/css/admin.css', array(), QUICKOUT_VERSION );
	}

	public static function get_manageable_field_groups() {
		if ( ! function_exists( 'WC' ) ) {
			return array();
		}
		return WC()->checkout()->get_checkout_fields();
	}

	public static function handle_settings_save() {
		if ( empty( $_POST['quickout_checkout_fields_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['quickout_checkout_fields_nonce'] ) ), 'quickout_checkout_fields' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$groups   = self::get_manageable_field_groups();
		$settings = array();
		$posted   = isset( $_POST['quickout_fields'] ) ? wp_unslash( $_POST['quickout_fields'] ) : array();

		foreach ( $groups as $group_key => $fields ) {
			if ( ! in_array( $group_key, array( 'billing', 'shipping' ), true ) ) {
				continue; // Order-notes/account fields are left as WooCommerce defaults for now.
			}
			foreach ( $fields as $field_key => $field ) {
				$posted_field = isset( $posted[ $group_key ][ $field_key ] ) ? $posted[ $group_key ][ $field_key ] : array();
				$settings[ $group_key ][ $field_key ] = array(
					'enabled'  => ! empty( $posted_field['enabled'] ),
					'required' => ! empty( $posted_field['required'] ),
					'priority' => isset( $field['priority'] ) ? (int) $field['priority'] : 10,
					'label'    => isset( $posted_field['label'] ) ? sanitize_text_field( $posted_field['label'] ) : '',
				);
			}
		}

		Quickout_Checkout_Fields::save_settings( $settings );
		add_settings_error( 'quickout', 'quickout_saved', __( 'Checkout field settings saved.', 'quickout' ), 'success' );
	}

	public static function render_checkout_fields_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		require QUICKOUT_PATH . 'admin/views/checkout-fields-page.php';
	}

	public static function render_upgrade_page() {
		require QUICKOUT_PATH . 'admin/views/upgrade-page.php';
	}

	/**
	 * Shared banner header — every Quickout admin screen (this class's
	 * own pages and every pro/*-settings-page.php) opens with this so the
	 * whole plugin reads as one consistent product instead of a pile of
	 * bare WordPress `.wrap` screens.
	 */
	public static function render_banner( $icon, $title, $subtitle = '', $badge = '' ) {
		?>
		<div class="quickout-banner">
			<div class="quickout-banner-title">
				<span class="dashicons <?php echo esc_attr( $icon ); ?>"></span>
				<div>
					<h1><?php echo esc_html( $title ); ?></h1>
					<?php if ( $subtitle ) : ?>
						<p><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( $badge ) : ?>
				<span class="quickout-banner-badge"><?php echo esc_html( $badge ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Shared cross-sell + help sidebar, used by every screen that opts into
	 * the two-column `.quickout-layout` (main content + sidebar).
	 */
	public static function render_sidebar() {
		?>
		<div class="quickout-side-card">
			<h3>🧩 <?php esc_html_e( 'More from SaifBrand', 'quickout' ); ?></h3>
			<p><?php esc_html_e( 'Quickout is one of several plugins & tools we build. See everything at our store.', 'quickout' ); ?></p>
			<a href="https://saifbrand.com/products" target="_blank" rel="noopener" class="quickout-btn quickout-btn-outline" style="width:100%;justify-content:center;">
				<?php esc_html_e( 'Visit Our Store →', 'quickout' ); ?>
			</a>
		</div>
		<div class="quickout-side-card">
			<h3>💬 <?php esc_html_e( 'Need help?', 'quickout' ); ?></h3>
			<p><?php esc_html_e( 'Questions about setting up a funnel? Reach out any time.', 'quickout' ); ?></p>
			<a href="https://chat.saifbrand.com" target="_blank" rel="noopener" class="quickout-btn" style="width:100%;justify-content:center;">
				<?php esc_html_e( 'Live Chat', 'quickout' ); ?>
			</a>
		</div>
		<?php
	}
}
