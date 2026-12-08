<?php
/**
 * The plugin's own admin area: the "BulCommerce" menu, the brand bar with the
 * section tabs shared by every screen, the admin styles and the small actions
 * of the brand bar (clearing the plugin's caches).
 *
 * Screens register themselves under AdminApp::PARENT and are reached through the
 * tabs; the sidebar menu under "BulCommerce" lists only the enabled couriers,
 * each opening its own settings.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Settings;

final class AdminApp {

	public const PARENT = 'bulcom-dashboard';

	public const CAPABILITY = 'manage_woocommerce';

	/** Screens reachable from the tabs, in menu order. The Licence tab is shown only in the paid edition (tab_labels). */
	public const TABS = array( 'bulcom-dashboard', 'bulcom-cod', 'bulcom-settings', 'bulcom-couriers', 'bulcom-checkout-design', 'bulcom-addons', 'bulcom-help', 'bulcom-about', 'bulcom-pro', 'bulcom-license' );

	/** Screens without a menu entry, and the tab they belong to. */
	public const HIDDEN = array(
		'bulcom-setup'         => 'bulcom-settings',
		'bulcom-courier-setup' => 'bulcom-couriers',
		'bulcom-nra-audit'   => 'bulcom-settings',
		'bulcom-archive'     => 'bulcom-settings',
		'bulcom-microinvest' => 'bulcom-settings',
		'bulcom-addon'       => 'bulcom-addons',
		'bulcom-stripe'      => 'bulcom-addons',
		'bulcom-doc-access'  => 'bulcom-addons',
		'bulcom-store-pickup' => 'bulcom-couriers',
		// The paid batch of FluentCart waybills belongs with the couriers, like the pickup screen.
		'bulcom-fc-waybills' => 'bulcom-couriers',
		// The fiscal receipts of FluentCart sales belong with the settings that switch them on.
		'bulcom-fc-receipts' => 'bulcom-settings',
		'bulcom-transfer'    => 'bulcom-addons',
		'bulcom-products'    => 'bulcom-addons',
		// The checkout template lives under the "Checkout design" tab as a sub-tab, not as a top tab of its own.
		'bulcom-checkout-templates' => 'bulcom-checkout-design',
	);

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 9 );
		add_action( 'admin_menu', array( $this, 'order_menu' ), 999 );
		add_action( 'admin_head', array( $this, 'sidebar_menu' ) );
		add_filter( 'submenu_file', array( $this, 'highlight' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_action( 'admin_post_bulcom_clear_cache', array( $this, 'clear_cache' ) );
		add_action( 'admin_init', array( $this, 'lock_redirect' ) );
	}

	/**
	 * Whether the plugin's admin is locked behind an unentered licence. The free core is never locked —
	 * only the paid edition answers the filter, turning it on until the licence is active (its store keeps
	 * running either way; this gates the admin screens, not the shop). @see ProModule.
	 */
	public static function locked(): bool {
		return (bool) apply_filters( 'bulcommerce_admin_locked', false );
	}

	/** While locked, every plugin screen funnels to the licence page, so the only thing to do is enter the key. */
	public function lock_redirect(): void {
		if ( ! self::locked() ) {
			return;
		}
		$page = self::current_page();
		if ( 'bulcom-license' === $page || ! self::is_app_page() ) {
			return;
		}
		wp_safe_redirect( self::url( 'bulcom-license' ) );
		exit;
	}

	/** @return array<string,string> slug => label */
	public static function tab_labels(): array {
		$labels = array(
			'bulcom-dashboard'          => __( 'Dashboard', 'bulcommerce' ),
			'bulcom-cod'                => __( 'Cash on delivery', 'bulcommerce' ),
			'bulcom-settings'           => __( 'Settings', 'bulcommerce' ),
			'bulcom-couriers'           => __( 'Shipping methods', 'bulcommerce' ),
			'bulcom-checkout-design'    => __( 'Checkout design', 'bulcommerce' ),
			'bulcom-addons'             => __( 'Add-ons', 'bulcommerce' ),
			'bulcom-help'               => __( 'Help', 'bulcommerce' ),
			'bulcom-about'              => __( 'About', 'bulcommerce' ),
		);
		// An add-on that replaces the checkout outright (the paid custom checkout) owns its looks, so it
		// can take these two tabs out of the way. The screens stay registered and reachable by link —
		// the delivery options they style are still the ones the replacement checkout shows.
		if ( ! CheckoutDesignPage::tab_visible() ) {
			unset( $labels['bulcom-checkout-design'] );
		}
		// The Licence screen exists only in the paid edition, so its tab appears only there.
		if ( \BulCommerce\Edition::is_pro() ) {
			// Before the licence is active, it is the only screen, so it is the only tab.
			if ( self::locked() ) {
				return array( 'bulcom-license' => __( 'Licence', 'bulcommerce' ) );
			}
			$labels['bulcom-license'] = __( 'Licence', 'bulcommerce' );
		}
		/**
		 * Screens an add-on adds to the tab bar, as slug => label. The order of the array is the order
		 * of the tabs, so an add-on places its own with self::insert_tab().
		 *
		 * @param array<string,string> $labels
		 */
		return (array) apply_filters( 'bulcommerce_admin_tabs', $labels );
	}

	/**
	 * Put a tab straight after another one (by slug), or at the end when that one is not shown.
	 *
	 * @param array<string,string> $labels
	 * @param array<string,string> $add    slug => label, in the order they should appear
	 * @return array<string,string>
	 */
	public static function insert_tab( array $labels, array $add, string $after ): array {
		$at = array_search( $after, array_keys( $labels ), true );
		if ( false === $at ) {
			return $labels + $add;
		}
		return array_slice( $labels, 0, $at + 1, true ) + $add + array_slice( $labels, $at + 1, null, true );
	}

	public static function url( string $slug, array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . $slug ) );
	}

	/**
	 * The two sub-tabs under the "Checkout design" top tab — the template is chosen on one, designed on
	 * the other. Rendered at the top of both pages so they read as one area with two tabs.
	 */
	public static function checkout_subnav( string $current ): void {
		$tabs = array(
			CheckoutDesignPage::SLUG    => __( 'Checkout design', 'bulcommerce' ),
			CheckoutTemplatesPage::SLUG => __( 'Checkout template', 'bulcommerce' ),
		);
		echo '<div class="bulcom-subtabs bulcom-subtabs--pages" role="tablist">';
		foreach ( $tabs as $slug => $label ) {
			printf(
				'<a class="bulcom-subtab%1$s" role="tab" aria-selected="%2$s" href="%3$s">%4$s</a>',
				$slug === $current ? ' is-active' : '',
				$slug === $current ? 'true' : 'false',
				esc_url( self::url( $slug ) ),
				esc_html( $label )
			);
		}
		echo '</div>';
	}

	public function menu(): void {
		// The BulCommerce mark itself - the cart with the parcel and the tick on it - squared up for
		// the twenty pixels WordPress gives a menu icon, with its coordinates scaled to that square
		// and rounded, because CorelDRAW wrote them to five decimals and two are more than this size
		// can show. One colour, and black, because WordPress repaints a menu icon itself: grey in a
		// normal row, white in the open one. The colour logo stays for the places that have colour
		// and room: the screen headings, the Add-ons card, the wordpress.org banner.
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><g fill="black" transform="translate(0 1.35)"><path d="M7.82 12.7l-0.15 0.5c-0.02,0.05 -0.03,0.07 -0.04,0.12l-0.08 0.35c0.09,-0.01 0.18,-0.02 0.27,-0.02 0.19,0 0.38,0.03 0.56,0.08 0.03,-0.16 0.17,-0.61 0.21,-0.74 0.02,-0.08 0.06,-0.21 0.07,-0.28 0.1,0 0.14,-0.02 0.26,-0.02l4.24 0c-0.08,-0.1 -0.15,-0.19 -0.21,-0.28 -0.12,-0.18 -0.24,-0.37 -0.32,-0.58 -0.18,-0.46 -0.26,-0.84 -0.27,-1.23l-2.75 0c-0.07,0 -0.15,0 -0.22,0 -0.1,-0 -0.11,-0.02 -0.22,-0.02 -0.3,-0 -0.67,0.01 -0.92,-0.03 -0.6,-0.12 -0.66,-0.55 -0.83,-1.08l-0.43 -1.46c-0.16,-0.64 -0.45,-1.52 -0.64,-2.2l-0.53 -1.84c-0.03,-0.1 -0.06,-0.21 -0.09,-0.33l-0.14 -0.2c-0.01,-0.01 -0.02,-0.04 -0.04,-0.05 -0.1,-0.09 -0.21,-0.14 -0.35,-0.14l-0.91 0c0.1,0.27 0.2,0.65 0.26,0.85 0.15,0.54 0.34,1.12 0.47,1.66 0.16,0.64 0.44,1.48 0.61,2.14l0.73 2.62c0.04,0.15 0.1,0.32 0.14,0.47 0.17,0.61 0.31,1.23 0.89,1.55 0.09,0.05 0.33,0.15 0.45,0.16z"/><path d="M14.23 10.09c0,-0.22 0.14,-0.41 0.3,-0.48 0.21,-0.09 0.44,-0.02 0.59,0.12l0.62 0.59c0.06,0.06 0.14,0.16 0.23,0.19l0.56 -0.52c0.19,-0.18 0.39,-0.35 0.55,-0.55 0.16,-0.19 0.4,-0.34 0.55,-0.53 0.09,-0.11 0.18,-0.18 0.28,-0.28 0.11,-0.1 0.17,-0.18 0.38,-0.17 0.14,0.01 0.25,0.05 0.33,0.13 0.24,0.25 0.19,0.52 -0.04,0.73 -0.05,0.05 -0.09,0.09 -0.14,0.13 -0.06,0.06 -0.08,0.08 -0.13,0.14l-0.85 0.83c-0.09,0.09 -0.2,0.18 -0.28,0.27l-0.41 0.41c-0.06,0.06 -0.08,0.1 -0.14,0.16l-0.42 0.41c-0.47,0.33 -0.75,-0.15 -0.91,-0.3l-0.14 -0.15c-0.05,-0.05 -0.09,-0.09 -0.14,-0.15l-0.57 -0.6c-0.08,-0.11 -0.2,-0.2 -0.2,-0.39zm2.12 3.54c0.78,0.03 1.47,-0.16 2.05,-0.52 0.34,-0.21 0.68,-0.49 0.91,-0.82 0.76,-1.04 0.91,-2.3 0.37,-3.54 -0.09,-0.21 -0.16,-0.35 -0.28,-0.54 -0.11,-0.17 -0.22,-0.34 -0.36,-0.49l-0.2 -0.21c-0.07,-0.07 -0.15,-0.14 -0.22,-0.2 -0.17,-0.14 -0.32,-0.22 -0.52,-0.33 -0.58,-0.32 -1.04,-0.38 -1.68,-0.41 -0.55,-0.02 -1.02,0.12 -1.42,0.27 -0.3,0.11 -0.56,0.3 -0.81,0.48l-0.43 0.41c-0.07,0.08 -0.13,0.15 -0.2,0.24 -0.19,0.24 -0.44,0.72 -0.52,1.01 -0.24,0.86 -0.26,1.49 0.09,2.4 0.08,0.21 0.2,0.4 0.32,0.58 0.25,0.38 0.74,0.88 1.15,1.1 0.53,0.29 1,0.52 1.74,0.55z"/><path d="M7.5 3.17c0,0.49 -0.02,3.92 0.01,4.11 0.02,0.1 0.01,0.08 0.09,0.12l0.54 0.29c0.1,0.05 0.18,0.09 0.28,0.14l0.4 0.22c0.05,0.02 0.09,0.04 0.14,0.07l2.3 1.21c0.06,0.03 0.06,0.01 0.13,-0.02 0.08,-0.04 0.2,-0.14 0.28,-0.14 0,-0.16 0.04,-0.31 0.02,-0.5 -0.03,-0.27 -0.02,-1.23 -0.02,-1.54 0,-0.71 -0.02,-1.36 -0.02,-2.07 -0.09,-0.05 -0.18,-0.09 -0.28,-0.14 -0.05,-0.03 -0.09,-0.05 -0.14,-0.07l-0.7 -0.35c-0.07,-0.03 -0.09,-0.05 -0.1,0.04l0 0.64c0,0.16 -0.02,0.24 -0.02,0.4 0,0.14 0,0.28 0,0.42l-0.38 -0.31c-0.04,-0.04 -0.05,-0.04 -0.09,-0.08l-0.29 -0.24c-0.08,0.02 -0.11,0.05 -0.18,0.09 -0.07,0.04 -0.12,0.06 -0.19,0.1 -0.09,0.05 -0.29,0.16 -0.38,0.18 0,-0.35 0.02,-0.65 0.02,-1.02 0,-0.35 0,-0.69 0,-1.04 -0.09,-0.02 -0.26,-0.12 -0.35,-0.17 -0.12,-0.06 -0.98,-0.5 -1.05,-0.51 -0,0.09 -0.02,0.08 -0.02,0.17z"/><path d="M12.11 5.13c0,0.65 -0.02,1.24 -0.02,1.9 0,0.18 -0.02,0.3 -0.02,0.46l0 1.46c0.08,-0.02 0.21,-0.1 0.28,-0.14 0.25,-0.15 0.1,0.02 0.35,-0.53 0.04,-0.1 0.1,-0.2 0.15,-0.29 0.12,-0.2 0.39,-0.57 0.56,-0.74l0.46 -0.4c0.58,-0.46 1.49,-0.83 2.24,-0.83l0.48 0c0.11,0 0.11,0.02 0.21,0.02 0.05,-0.22 0.02,-2.95 0.02,-3.42 -0.07,0.01 -0.23,0.11 -0.3,0.15l-0.44 0.23c-0.06,0.03 -0.09,0.05 -0.15,0.08l-2.06 1.11c-0.43,0.24 -1.49,0.76 -1.77,0.95z"/><path d="M10.53 3.54l0 0.5c0,0.08 0.31,0.2 0.36,0.23l0.78 0.41c0.07,0.04 0.12,0.06 0.19,0.1 0.12,0.06 0.09,0.05 0.19,-0.01 0.46,-0.27 1.05,-0.55 1.54,-0.84 0.13,-0.07 0.26,-0.13 0.39,-0.21l1.93 -1.05c0.06,-0.04 0.12,-0.06 0.19,-0.1 0.11,-0.06 0.5,-0.3 0.6,-0.32l0 -0.04c-0.06,-0.01 -1.01,-0.56 -1.14,-0.64 -0.07,-0.04 -0.13,-0.07 -0.2,-0.11 -0.61,-0.35 -0.51,-0.37 -0.77,-0.21l-2.14 1.18c-0.07,0.04 -0.13,0.06 -0.2,0.11l-1.55 0.87c-0.06,0.03 -0.17,0.06 -0.17,0.14z"/><path d="M7.75 2.7l0.79 0.4c0.13,0.07 0.26,0.13 0.4,0.2 0.1,0.05 0.1,0.06 0.2,0.01 0.3,-0.16 0.67,-0.4 0.96,-0.54l0.77 -0.42c0.06,-0.03 0.11,-0.06 0.19,-0.1l2.71 -1.45c0.06,-0.04 0.15,-0.06 0.19,-0.12l-0.58 -0.3c-0.08,-0.04 -0.12,-0.07 -0.2,-0.11 -0.07,-0.04 -0.12,-0.06 -0.19,-0.1l-0.31 -0.16c-0.1,-0.05 -0.13,-0.02 -0.31,0.09 -0.34,0.21 -0.93,0.5 -1.35,0.74l-0.77 0.42c-0.07,0.04 -0.12,0.06 -0.2,0.11l-0.77 0.43c-0.07,0.04 -0.12,0.06 -0.19,0.1 -0.08,0.05 -0.12,0.07 -0.2,0.11 -0.18,0.1 -1.1,0.61 -1.14,0.67z"/><path d="M3.73 2.75l1.13 0c0.24,0 0.42,0.1 0.55,0.22 0.03,0.03 0.06,0.07 0.09,0.11 0.01,-0.01 0.02,-0.01 0.03,-0.02 -0.11,-0.34 -0.23,-0.68 -0.34,-0.88 -0.16,-0.3 -0.43,-0.55 -0.75,-0.67 -0.1,-0.04 -0.27,-0.08 -0.41,-0.08l-2.78 0c-0.92,0 -1.07,0.94 -0.46,1.23 0.26,0.12 0.79,0.07 1.15,0.07 0.41,0 0.81,0 1.22,0 0.24,0 0.42,-0.01 0.57,0.02z"/><path d="M0 4.44c0,0.24 0,0.32 0.2,0.49 0.1,0.09 0.28,0.12 0.47,0.12l2.46 0c0.29,0 0.57,-0.23 0.57,-0.49l0 -0.14c0,-0.27 -0.27,-0.47 -0.55,-0.47l-2.58 0c-0.29,0 -0.57,0.22 -0.57,0.49z"/><path d="M2 6.42c0,0.24 0,0.32 0.14,0.49 0.07,0.09 0.19,0.12 0.33,0.12l1.69 0c0.2,0 0.39,-0.23 0.39,-0.49l0 -0.14c0,-0.27 -0.19,-0.47 -0.38,-0.47l-1.78 0c-0.2,0 -0.39,0.22 -0.39,0.49z"/><path d="M7.55 13.93c-0.95,0 -1.73,0.73 -1.73,1.64 0,0.91 0.77,1.64 1.73,1.64 0.95,0 1.73,-0.73 1.73,-1.64 0,-0.91 -0.77,-1.64 -1.73,-1.64zm0 0.83c-0.42,0 -0.76,0.32 -0.76,0.72 0,0.4 0.34,0.72 0.76,0.72 0.42,0 0.76,-0.32 0.76,-0.72 0,-0.4 -0.34,-0.72 -0.76,-0.72z"/><path d="M13.84 14.13c-0.84,0.54 -1.1,1.62 -0.59,2.41 0.51,0.79 1.61,1 2.44,0.46 0.84,-0.54 1.1,-1.62 0.59,-2.41 -0.51,-0.79 -1.61,-1 -2.44,-0.46zm0.47 0.73c-0.37,0.24 -0.49,0.72 -0.26,1.07 0.23,0.35 0.71,0.44 1.08,0.2 0.37,-0.24 0.49,-0.72 0.26,-1.07 -0.23,-0.35 -0.71,-0.44 -1.08,-0.2z"/><path d="M5.73 2.62l1.91 -0.19c0.03,-0.03 0.06,-0.05 0.1,-0.08 0.03,-0.02 0.07,-0.04 0.1,-0.06 0.02,-0.06 0.06,-0.11 0.11,-0.17 0.14,-0.14 0.54,-0.31 0.8,-0.43 -0.05,-0.01 -0.1,-0.02 -0.15,-0.03 -0.06,-0.01 -0.11,-0.01 -0.17,-0.01l-3.68 -0.22c0.05,0.02 0.1,0.04 0.14,0.06 0.38,0.17 0.67,0.47 0.77,0.8 0.03,0.09 0.05,0.2 0.07,0.33z"/></g></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon as a data URI.
		add_menu_page( 'BulCommerce', 'BulCommerce', self::CAPABILITY, self::PARENT, array( new DashboardPage(), 'render' ), $icon, 56 );
	}

	/** Menu entries in tab order; helper screens keep working without an entry. */
	public function order_menu(): void {
		global $submenu;
		if ( empty( $submenu[ self::PARENT ] ) ) {
			return;
		}
		$order = array_flip( array_merge( array_keys( self::tab_labels() ), self::TABS, array_keys( self::HIDDEN ) ) );
		$items = array_values( $submenu[ self::PARENT ] );
		usort( $items, static fn( $a, $b ) => ( $order[ $a[2] ] ?? 99 ) <=> ( $order[ $b[2] ] ?? 99 ) );
		$submenu[ self::PARENT ] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reordering the plugin's own submenu.
	}

	/**
	 * The sidebar lists the settings, then the enabled couriers. The screens stay registered
	 * (WordPress checks access against the menu before this runs); the first
	 * entry keeps the top-level link on the dashboard and is not shown.
	 */
	public function sidebar_menu(): void {
		global $submenu;
		if ( empty( $submenu[ self::PARENT ] ) ) {
			return;
		}
		// Locked: nothing but the licence entry in the sidebar either.
		if ( self::locked() ) {
			$submenu[ self::PARENT ] = array( // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the plugin's own submenu.
				array( 'BulCommerce', self::CAPABILITY, self::PARENT, 'BulCommerce' ),
				array( __( 'Licence', 'bulcommerce' ), self::CAPABILITY, 'bulcom-license', __( 'Licence', 'bulcommerce' ) ),
			);
			return;
		}
		$items = array(
			array( 'BulCommerce', self::CAPABILITY, self::PARENT, 'BulCommerce' ),
			array( __( 'Settings', 'bulcommerce' ), self::CAPABILITY, SettingsPage::SLUG, __( 'Settings', 'bulcommerce' ) ),
		);
		foreach ( \BulCommerce\Shipping\CourierProfiles::enabled() as $profile ) {
			$items[] = array( $profile->name(), self::CAPABILITY, self::courier_menu_slug( $profile->id() ), $profile->name() );
		}
		$submenu[ self::PARENT ] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the plugin's own submenu.
	}

	public static function courier_menu_slug( string $courier ): string {
		return 'admin.php?page=' . \BulCommerce\Shipping\Admin\CourierSettingsPage::SLUG . '&tab=' . $courier;
	}

	/**
	 * @param string|null $submenu_file
	 * @param string      $parent_file
	 */
	public function highlight( $submenu_file, $parent_file ) {
		$page    = self::current_page();
		$courier = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen is shown.
		if ( \BulCommerce\Shipping\Admin\CourierSettingsPage::SLUG === $page && '' !== $courier ) {
			return self::courier_menu_slug( $courier );
		}
		if ( SettingsPage::SLUG === $page || SettingsPage::SLUG === ( self::HIDDEN[ $page ] ?? '' ) ) {
			return SettingsPage::SLUG; // the settings and the screens opened from them
		}
		return self::is_app_page() ? self::PARENT : $submenu_file;
	}

	public static function current_page(): string {
		return sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen is shown.
	}

	public static function is_app_page(): bool {
		$page = self::current_page();
		return in_array( $page, self::TABS, true )
			|| isset( self::HIDDEN[ $page ] )
			|| array_key_exists( $page, self::tab_labels() )
			/**
			 * Screens an add-on keeps styled even while it has taken its own tab out of the bar — the
			 * paid custom-checkout screen, say, whose tab shows only while the design is in use.
			 *
			 * @param string[] $pages
			 */
			|| in_array( $page, array_map( 'strval', (array) apply_filters( 'bulcommerce_app_pages', array() ) ), true );
	}

	/** @param string $classes */
	public function body_class( $classes ) {
		return self::is_app_page() ? $classes . ' bulcom-admin' : $classes;
	}

	public function assets(): void {
		// The first item of the plugin's own submenu repeats the menu name; it is hidden everywhere in the admin.
		wp_register_style( 'bulcom-admin-menu', false, array(), BULCOMMERCE_VERSION );
		wp_enqueue_style( 'bulcom-admin-menu' );
		wp_add_inline_style( 'bulcom-admin-menu', '#toplevel_page_' . self::PARENT . ' .wp-submenu li.wp-first-item{display:none}' );
		if ( ! self::is_app_page() ) {
			return;
		}
		wp_enqueue_style( 'bulcom-admin', BULCOMMERCE_URL . 'assets/css/admin.css', array(), BULCOMMERCE_VERSION );
		wp_enqueue_script( 'bulcom-admin', BULCOMMERCE_URL . 'assets/js/admin.js', array(), BULCOMMERCE_VERSION, true );
		wp_localize_script(
			'bulcom-admin',
			'bulcomAdmin',
			array(
				'copied'      => __( 'Copied', 'bulcommerce' ),
				'copy'        => __( 'Click to copy', 'bulcommerce' ),
				'chooseLogo'  => __( 'Choose a logo', 'bulcommerce' ),
				'useLogo'     => __( 'Use this image', 'bulcommerce' ),
				'originalLogo' => __( 'Courier name as text', 'bulcommerce' ),
				'ownLogo'     => __( 'Own logo', 'bulcommerce' ),
				'courierLogo' => __( 'Courier logo', 'bulcommerce' ),
				'showSecret'  => __( 'Show password', 'bulcommerce' ),
				'hideSecret'  => __( 'Hide password', 'bulcommerce' ),
				'secretError' => __( 'The saved password could not be shown. Reload the page and try again.', 'bulcommerce' ),
				// The settings that change the look of a document, for the preview beside them.
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'documentFields' => \BulCommerce\Documents\DocumentPreview::FIELDS,
			)
		);
		if ( in_array( self::current_page(), array( 'bulcom-checkout-design', 'bulcom-custom-checkout', 'bulcom-setup', 'bulcom-settings' ), true ) ) {
			wp_enqueue_media();
		}
		// The side cart's own stylesheet: the preview on its settings screen is the panel itself.
		if ( 'bulcom-addon' === self::current_page() && 'cart_drawer' === sanitize_key( wp_unslash( $_GET['addon'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which add-on's screen is open.
			$drawer = \BulCommerce\Checkout\CartDrawerSettings::all();
			$accent = sanitize_hex_color( $drawer['accent'] ) ?: '#0f62d6';
			$on     = sanitize_hex_color( $drawer['accent_text'] ) ?: '#ffffff';
			wp_enqueue_style( 'bulcom-cart-drawer', BULCOMMERCE_URL . 'assets/css/cart-drawer.css', array( 'bulcom-admin' ), BULCOMMERCE_VERSION );
			wp_add_inline_style(
				'bulcom-cart-drawer',
				'.bulcom-drawer-preview__stage{--bulcom-drawer-accent:' . $accent . ';--bulcom-drawer-on-accent:' . $on . ';--bulcom-drawer-radius:' . \BulCommerce\Checkout\CartDrawerSettings::radius( $drawer['radius'] ) . ';}'
			);
		}
		if ( in_array( self::current_page(), array( 'bulcom-checkout-design', 'bulcom-checkout-templates', 'bulcom-setup' ), true ) ) {
			wp_enqueue_style( 'bulcom-delivery', BULCOMMERCE_URL . 'assets/css/delivery.css', array(), BULCOMMERCE_VERSION );
			wp_add_inline_style( 'bulcom-delivery', \BulCommerce\Shipping\Checkout\DeliveryDisplay::css_variables( '.bulcom-preview' ) );
		}
	}

	/** Opens a screen: brand bar and tabs. */
	public static function open( string $active, string $class = '' ): void {
		$labels = self::tab_labels();
		$active = self::HIDDEN[ $active ] ?? $active;
		?>
		<div class="wrap bulcom-app <?php echo esc_attr( $class ); ?>">
			<div class="bulcom-brand">
				<div class="bulcom-brand__name"><strong>BulCommerce</strong><span><?php echo esc_html( \BulCommerce\Edition::is_pro() ? 'Pro' : 'BG' ); ?></span></div>
				<div class="bulcom-brand__actions">
					<a class="bulcom-btn bulcom-btn--white" href="https://www.facebook.com/groups/1023163440723550" target="_blank" rel="noopener noreferrer"><?php echo Icon::svg( 'chat' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?><?php esc_html_e( 'Questions', 'bulcommerce' ); ?></a>
					<?php if ( ! self::locked() ) : // The other actions open plugin screens that are locked until the licence is active. ?>
						<a class="bulcom-btn bulcom-btn--white" href="<?php echo esc_url( self::url( 'bulcom-help' ) ); ?>"><?php echo Icon::svg( 'help' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?><?php esc_html_e( 'Help and diagnostics', 'bulcommerce' ); ?></a>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'bulcom_clear_cache' ); ?>
						<input type="hidden" name="action" value="bulcom_clear_cache">
						<input type="hidden" name="back" value="<?php echo esc_attr( self::current_page() ?: self::PARENT ); ?>">
						<?php $addon = sanitize_key( wp_unslash( $_GET['addon'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which add-on's screen to return to. ?>
						<?php if ( '' !== $addon ) : ?>
							<input type="hidden" name="back_addon" value="<?php echo esc_attr( $addon ); ?>">
						<?php endif; ?>
						<button class="bulcom-btn bulcom-btn--white"><?php echo Icon::svg( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?><?php esc_html_e( 'Clear cache', 'bulcommerce' ); ?></button>
					</form>
					<?php endif; ?>
				</div>
			</div>
			<h1 class="screen-reader-text"><?php echo esc_html( $labels[ $active ] ?? 'BulCommerce' ); ?></h1>
			<hr class="wp-header-end">
			<div class="bulcom-body">
				<nav class="bulcom-nav" aria-label="BulCommerce">
					<?php foreach ( $labels as $slug => $label ) : ?>
						<a class="bulcom-nav__tab<?php echo $slug === $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( self::url( $slug ) ); ?>"<?php echo $slug === $active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>
				<?php self::flash(); ?>
				<div class="bulcom-content">
		<?php
	}

	public static function close(): void {
		echo '</div></div></div>';
	}

	/** One-time message after an action on the plugin's screens. */
	public static function notice( string $type, string $message ): void {
		set_transient( 'bulcom_admin_notice_' . get_current_user_id(), compact( 'type', 'message' ), 120 );
	}

	/**
	 * Warnings a settings validation raised while saving outside options.php (wizard, add-ons,
	 * design, templates), kept for the next screen: options.php would show them, those saves do not.
	 */
	public static function keep_settings_errors( string $option ): void {
		if ( ! function_exists( 'get_settings_errors' ) ) {
			return;
		}
		$messages = array_values( array_unique( array_map( static fn( $e ) => wp_strip_all_tags( (string) ( $e['message'] ?? '' ) ), array_filter( get_settings_errors( $option ), static fn( $e ) => 'success' !== ( $e['type'] ?? '' ) ) ) ) );
		if ( ! $messages ) {
			return;
		}
		$key     = 'bulcom_admin_warnings_' . get_current_user_id();
		$current = get_transient( $key );
		set_transient( $key, array_values( array_unique( array_merge( is_array( $current ) ? $current : array(), $messages ) ) ), 120 );
		// Shown once: a later save in the same request must not repeat them.
		global $wp_settings_errors;
		if ( is_array( $wp_settings_errors ) ) {
			$wp_settings_errors = array_values( array_filter( $wp_settings_errors, static fn( $e ) => ( $e['setting'] ?? '' ) !== $option ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- removing the messages just carried over.
		}
	}

	private static function flash(): void {
		$notice = get_transient( 'bulcom_admin_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) {
			delete_transient( 'bulcom_admin_notice_' . get_current_user_id() );
			$type = in_array( $notice['type'] ?? '', array( 'success', 'error', 'info' ), true ) ? $notice['type'] : 'info';
			echo '<div class="bulcom-flash bulcom-flash--' . esc_attr( $type ) . '" role="status">' . esc_html( (string) ( $notice['message'] ?? '' ) ) . '</div>';
		}
		$warnings = get_transient( 'bulcom_admin_warnings_' . get_current_user_id() );
		if ( is_array( $warnings ) && $warnings ) {
			delete_transient( 'bulcom_admin_warnings_' . get_current_user_id() );
			foreach ( $warnings as $warning ) {
				echo '<div class="bulcom-flash bulcom-flash--error" role="alert">' . esc_html( (string) $warning ) . '</div>';
			}
		}
	}

	public static function guard(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
	}

	/** Redirect back to one of the plugin's screens. */
	public static function back( string $fallback, array $args = array() ): void {
		$page = sanitize_key( wp_unslash( $_POST['back'] ?? $_GET['back'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- only chooses the screen to return to; actions check their nonce.
		$page = in_array( $page, self::TABS, true ) || isset( self::HIDDEN[ $page ] ) ? $page : $fallback;
		// One add-on's settings screen is told apart by its add-on.
		$addon = sanitize_key( wp_unslash( $_POST['back_addon'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- only chooses the screen to return to.
		if ( 'bulcom-addon' === $page && '' !== $addon ) {
			$args['addon'] = $addon;
		}
		wp_safe_redirect( self::url( $page, $args ) );
		exit;
	}

	/** Removes the plugin's cached prices, dashboard figures and update data. */
	public function clear_cache(): void {
		self::guard();
		check_admin_referer( 'bulcom_clear_cache' );
		$removed = self::flush_caches();
		self::notice( 'success', wp_using_ext_object_cache() ? __( 'Cache cleared.', 'bulcommerce' ) : sprintf( /* translators: %d: number of cached entries */ _n( 'Cache cleared (%d entry).', 'Cache cleared (%d entries).', $removed, 'bulcommerce' ), $removed ) );
		self::back( self::PARENT );
	}

	public static function flush_caches(): int {
		global $wpdb;
		$names   = (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_bulcom\\_quote\\_%' OR option_name LIKE '\\_transient\\_bulcom\\_dash\\_%' OR option_name LIKE '\\_transient\\_bulcom\\_cod\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- finding the plugin's own transients.
		$removed = 0;
		foreach ( $names as $name ) {
			$removed += delete_transient( substr( (string) $name, strlen( '_transient_' ) ) ) ? 1 : 0;
		}
		$removed += delete_site_transient( 'bulcom_pro_update' ) ? 1 : 0;
		// With a persistent object cache the transients are not in the database: new keys make the old ones unused.
		\BulCommerce\Settings::bump_cache_version();
		if ( class_exists( \WC_Cache_Helper::class ) ) {
			\WC_Cache_Helper::get_transient_version( 'shipping', true ); // shipping rates are calculated again
		}
		\BulCommerce\Shipping\Nomenclature::flush_memo();
		return $removed;
	}

	/**
	 * Settings of another module saved through its own validation, given in the
	 * shape of a submitted form (a ticked box is "yes", an unticked one empty).
	 *
	 * @param callable(array):array $sanitize
	 * @param string[]              $checkboxes
	 */
	public static function store_option( string $option, array $values, array $checkboxes, callable $sanitize ): void {
		foreach ( $checkboxes as $key ) {
			$values[ $key ] = 'yes' === ( $values[ $key ] ?? '' ) ? 'yes' : '';
		}
		update_option( $option, has_filter( 'sanitize_option_' . $option ) ? $values : $sanitize( $values ) );
		self::keep_settings_errors( $option );
	}

	/** WooCommerce's order list, optionally filtered by status (HPOS or posts). */
	public static function orders_url( string $status = '' ): string {
		$hpos = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		$url  = $hpos ? admin_url( 'admin.php?page=wc-orders' ) : admin_url( 'edit.php?post_type=shop_order' );
		return '' === $status ? $url : add_query_arg( $hpos ? 'status' : 'post_status', $status, $url );
	}

	/**
	 * An amount as plain text, whichever shop this is.
	 *
	 * @param string $currency the currency of the amount; empty for a sum in the shop's own money.
	 */
	public static function money( int $minor, string $currency = '' ): string {
		return \BulCommerce\Store::money( $minor, $currency );
	}

	/** Plugin language chosen in the settings: '' follows WordPress. */
	/** Kept here for the screens that set it; the answer itself is Settings'. */
	public static function language(): string {
		return Settings::language();
	}
}
