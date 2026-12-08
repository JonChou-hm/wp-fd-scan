<?php
/**
 * Research Hub admin menu and dashboard screen.
 *
 * Responsibilities: register the top-level menu, keep its submenu in order,
 * enqueue the dashboard assets and render the dashboard view. Data comes from
 * CBAH_Admin_Dashboard_Data; markup lives in views/admin-dashboard.php.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CBAH_Admin_Dashboard {

	const MENU_SLUG = 'cbah-research-hub';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_menu', array( $this, 'order_submenu' ), 999 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function register_menu() {
		add_menu_page(
			__( 'Research Hub', 'spindle-market-research' ),
			__( 'Research Hub', 'spindle-market-research' ),
			'edit_posts',
			self::MENU_SLUG,
			array( $this, 'render' ),
			'dashicons-chart-pie',
			30
		);

		// The first submenu entry shares the parent slug so it acts as the default page.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Dashboard', 'spindle-market-research' ),
			__( 'Dashboard', 'spindle-market-research' ),
			'edit_posts',
			self::MENU_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Dashboard first, then Settings, Help, Migration, Demo, then the content types.
	 */
	public function order_submenu() {
		global $submenu;

		if ( empty( $submenu[ self::MENU_SLUG ] ) || ! is_array( $submenu[ self::MENU_SLUG ] ) ) {
			return;
		}

		$order  = array( self::MENU_SLUG, 'cbah-settings', 'cbah-shortcodes', 'cbah-fi-migration', 'cbah-demo-content' );
		$groups = array_fill_keys( $order, array() );
		$others = array();

		foreach ( $submenu[ self::MENU_SLUG ] as $item ) {
			$slug = isset( $item[2] ) ? $item[2] : '';
			if ( isset( $groups[ $slug ] ) ) {
				$groups[ $slug ][] = $item;
			} else {
				$others[] = $item;
			}
		}

		$sorted = array();
		foreach ( $groups as $items ) {
			$sorted = array_merge( $sorted, $items );
		}

		$submenu[ self::MENU_SLUG ] = array_merge( $sorted, $others ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_assets( $hook_suffix ) {
		$hook_suffix = (string) $hook_suffix;

		if ( false !== strpos( $hook_suffix, 'cbah-settings' ) || false !== strpos( $hook_suffix, 'cbah-shortcodes' ) || false !== strpos( $hook_suffix, 'cbah-fi-migration' ) || false !== strpos( $hook_suffix, 'cbah-demo-content' ) ) {
			wp_enqueue_style( 'cbah-utility-admin', CBAH_PLUGIN_URL . 'admin/css/cbah-utility.css', array(), cbah_asset_version( 'admin/css/cbah-utility.css' ) );
		}

		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_script( 'cbah-dashboard-admin', CBAH_PLUGIN_URL . 'admin/js/cbah-dashboard.js', array(), cbah_asset_version( 'admin/js/cbah-dashboard.js' ), true );
		wp_enqueue_style( 'cbah-dashboard-admin', CBAH_PLUGIN_URL . 'admin/css/cbah-dashboard.css', array(), cbah_asset_version( 'admin/css/cbah-dashboard.css' ) );
	}

	public function render() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'spindle-market-research' ) );
		}

		$dashboard = ( new CBAH_Admin_Dashboard_Data() )->get_data();

		// The ticker is optional (Research Hub > Settings). When it is off, no widget
		// markup and no TradingView configuration are output, so the browser never
		// requests anything from TradingView.
		$settings       = CBAH_Settings::get_settings();
		$ticker_enabled = ! empty( $settings['admin_tradingview_ticker'] );

		if ( $ticker_enabled ) {
			wp_add_inline_script(
				'cbah-dashboard-admin',
				'window.CBAH_ADMIN_DATA = ' . wp_json_encode(
					array( 'tradingView' => array( 'symbols' => $dashboard['tv_symbols'] ) ),
					JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
				) . ';',
				'before'
			);
		}

		$site_title = trim( (string) get_bloginfo( 'name' ) );
		$site_title = '' === $site_title
			? __( 'Spindle Market Research Hub', 'spindle-market-research' )
			/* translators: %s: site name. */
			: sprintf( __( '%s Research Hub', 'spindle-market-research' ), $site_title );

		$subtitle            = $dashboard['subtitle'];
		$tv_symbols          = $ticker_enabled ? $dashboard['tv_symbols'] : array();
		$categories          = $dashboard['categories'];
		$published_this_week = $dashboard['published_this_week'];
		$recent_posts        = $dashboard['recent_posts'];

		require CBAH_PLUGIN_PATH . 'views/admin-dashboard.php';
	}
}
