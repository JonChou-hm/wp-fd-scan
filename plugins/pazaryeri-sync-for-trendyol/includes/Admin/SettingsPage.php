<?php
namespace WooTrendyolSync\Admin;

use WooTrendyolSync\Logger;
use WooTrendyolSync\Plugin;
use WooTrendyolSync\Settings;

class SettingsPage {
	const SLUG    = 'pazaryeri-sync-for-trendyol';
	const PRO_URL = 'https://ahmedesa.lemonsqueezy.com';

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_post_tysync_sync_now', array( $this, 'sync_now' ) );
	}

	public function menu() {
		add_submenu_page( 'woocommerce', __( 'Trendyol Sync', 'pazaryeri-sync-for-trendyol' ), __( 'Trendyol Sync', 'pazaryeri-sync-for-trendyol' ), 'manage_woocommerce', self::SLUG, array( $this, 'render' ) );
	}

	public function register() {
		register_setting( 'tysync', Settings::OPTION, array( 'sanitize_callback' => array( Settings::class, 'sanitize' ) ) );
	}

	public function sync_now() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'pazaryeri-sync-for-trendyol' ), 403 );
		}
		check_admin_referer( 'tysync_sync_now' );
		Plugin::run_stock();
		do_action( 'tysync_sync_now' );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=logs&synced=1' ) );
		exit;
	}

	public static function field( $name, $label, $type = 'text', $help = '' ) {
		$s  = Settings::all();
		$id = 'tysync_' . $name;
		$n  = Settings::OPTION . "[$name]";
		echo '<tr><th><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		if ( 'checkbox' === $type ) {
			echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '" value="1" ' . checked( $s[ $name ], 1, false ) . '>';
		} elseif ( 'password' === $type ) {
			echo '<input type="password" id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '" value="" autocomplete="new-password" placeholder="' . esc_attr( $s[ $name ] ? __( '(saved)', 'pazaryeri-sync-for-trendyol' ) : '' ) . '" class="regular-text">';
		} else {
			echo '<input type="' . esc_attr( $type ) . '" step="any" id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '" value="' . esc_attr( $s[ $name ] ) . '" class="regular-text">';
		}
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	public function render() {
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification
		$s    = Settings::all();
		$tabs = apply_filters(
			'tysync_admin_tabs',
			array(
				'settings' => __( 'Settings', 'pazaryeri-sync-for-trendyol' ),
				'logs'     => __( 'Logs', 'pazaryeri-sync-for-trendyol' ),
			)
		);
		echo '<div class="wrap"><h1>' . esc_html__( 'Trendyol Sync', 'pazaryeri-sync-for-trendyol' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $l ) {
			echo '<a class="nav-tab ' . ( $tab === $k ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $k ) ) . '">' . esc_html( $l ) . '</a>';
		}
		echo '</nav>';

		if ( 'logs' === $tab ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Time (UTC)', 'pazaryeri-sync-for-trendyol' ) . '</th><th>' . esc_html__( 'Level', 'pazaryeri-sync-for-trendyol' ) . '</th><th>' . esc_html__( 'Context', 'pazaryeri-sync-for-trendyol' ) . '</th><th>' . esc_html__( 'Message', 'pazaryeri-sync-for-trendyol' ) . '</th></tr></thead><tbody>';
			foreach ( Logger::recent() as $r ) {
				echo '<tr><td>' . esc_html( $r->created_at ) . '</td><td>' . esc_html( $r->level ) . '</td><td>' . esc_html( $r->context ) . '</td><td>' . esc_html( $r->message ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
			return;
		}
		if ( 'settings' !== $tab ) {
			do_action( 'tysync_admin_tab_' . $tab );
			echo '</div>';
			return;
		}

		echo '<form method="post" action="options.php">';
		settings_fields( 'tysync' );
		echo '<h2>' . esc_html__( 'Trendyol API', 'pazaryeri-sync-for-trendyol' ) . '</h2><p>' . esc_html__( 'Seller Panel > Hesap Bilgilerim > Entegrasyon Bilgileri.', 'pazaryeri-sync-for-trendyol' ) . '</p><table class="form-table">';
		self::field( 'seller_id', __( 'Supplier / Seller ID', 'pazaryeri-sync-for-trendyol' ) );
		self::field( 'api_key', __( 'API Key', 'pazaryeri-sync-for-trendyol' ) );
		self::field( 'api_secret', __( 'API Secret', 'pazaryeri-sync-for-trendyol' ), 'password' );
		self::field( 'stage', __( 'Use stage environment', 'pazaryeri-sync-for-trendyol' ), 'checkbox' );
		self::field( 'store_front', 'storeFrontCode', 'text', __( 'Only for international storefronts (e.g. RO, GR, SA). Leave empty for Trendyol TR.', 'pazaryeri-sync-for-trendyol' ) );
		echo '</table><h2>' . esc_html__( 'Sync', 'pazaryeri-sync-for-trendyol' ) . '</h2><table class="form-table">';
		echo '<tr><th>' . esc_html__( 'Barcode source', 'pazaryeri-sync-for-trendyol' ) . '</th><td><select name="' . esc_attr( Settings::OPTION ) . '[barcode_source]">';
		foreach ( array(
			'meta' => __( 'Trendyol barcode field', 'pazaryeri-sync-for-trendyol' ),
			'sku'  => __( 'SKU', 'pazaryeri-sync-for-trendyol' ),
			'gtin' => __( 'GTIN/EAN (WooCommerce 9.2+)', 'pazaryeri-sync-for-trendyol' ),
		) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $s['barcode_source'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
		self::field( 'unmanaged_stock', __( 'Stock to send for products without stock management', 'pazaryeri-sync-for-trendyol' ), 'number', __( 'Used for in-stock products that do not track quantity. 0 = send 0.', 'pazaryeri-sync-for-trendyol' ) );
		$intervals = array(
			'hourly'     => __( 'Hourly', 'pazaryeri-sync-for-trendyol' ),
			'twicedaily' => __( 'Twice daily', 'pazaryeri-sync-for-trendyol' ),
			'daily'      => __( 'Daily', 'pazaryeri-sync-for-trendyol' ),
		);
		$intervals = array( 'tysync_15min' => __( 'Every 15 minutes', 'pazaryeri-sync-for-trendyol' ) ) + $intervals;
		echo '<tr><th>' . esc_html__( 'Sync interval', 'pazaryeri-sync-for-trendyol' ) . '</th><td><select name="' . esc_attr( Settings::OPTION ) . '[interval]">';
		foreach ( $intervals as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $s['interval'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
		self::field( 'sync_prices', __( 'Sync prices', 'pazaryeri-sync-for-trendyol' ), 'checkbox', __( 'Also send WooCommerce regular and sale prices to Trendyol (listPrice and salePrice).', 'pazaryeri-sync-for-trendyol' ) );
		self::field( 'price_multiplier', __( 'Price multiplier', 'pazaryeri-sync-for-trendyol' ), 'number', __( 'Applied to WooCommerce prices before sending, e.g. 1.15 for +15%. 1 = same price.', 'pazaryeri-sync-for-trendyol' ) );
		do_action( 'tysync_settings_rows', $s );
		echo '</table>';
		if ( ! Plugin::features()->is_pro() ) {
			echo '<p>' . esc_html__( 'Need product upload, order import and returns? Have a look at the separate Pro add-on:', 'pazaryeri-sync-for-trendyol' ) . ' <a href="' . esc_url( self::PRO_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Trendyol Sync Pro', 'pazaryeri-sync-for-trendyol' ) . '</a></p>';
		}
		submit_button();
		echo '</form><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tysync_sync_now">';
		wp_nonce_field( 'tysync_sync_now' );
		submit_button( __( 'Sync now', 'pazaryeri-sync-for-trendyol' ), 'secondary' );
		echo '</form></div>';
	}
}
