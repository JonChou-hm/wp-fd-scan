<?php
/**
 * Admin menu registration.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Menu
 */
class NXTAF_Menu {


	/**
	 * Dashboard controller.
	 *
	 * @var NXTAF_Dashboard_Controller
	 */
	protected $dashboard_controller;

	/**
	 * Applications controller.
	 *
	 * @var NXTAF_Applications_Controller
	 */
	protected $applications_controller;

	/**
	 * Affiliates controller.
	 *
	 * @var NXTAF_Affiliates_Controller
	 */
	protected $affiliates_controller;

	/**
	 * Coupons controller.
	 *
	 * @var NXTAF_Coupons_Controller
	 */
	protected $coupons_controller;

	/**
	 * Tracking controller.
	 *
	 * @var NXTAF_Tracking_Controller
	 */
	protected $tracking_controller;

	/**
	 * Commissions controller.
	 *
	 * @var NXTAF_Commissions_Controller
	 */
	protected $commissions_controller;

	/**
	 * Payments controller.
	 *
	 * @var NXTAF_Payments_Controller
	 */
	protected $payments_controller;

	/**
	 * Reports controller.
	 *
	 * @var NXTAF_Reports_Controller
	 */
	protected $reports_controller;

	/**
	 * Notifications controller.
	 *
	 * @var NXTAF_Notifications_Controller
	 */
	protected $notifications_controller;

	/**
	 * Settings controller.
	 *
	 * @var NXTAF_Settings_Controller
	 */
	protected $settings_controller;

	/**
	 * Upgrade controller.
	 *
	 * @var NXTAF_Upgrade_Controller
	 */
	protected $upgrade_controller;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Dashboard_Controller     $dashboard_controller     Dashboard controller.
	 * @param NXTAF_Applications_Controller  $applications_controller  Applications controller.
	 * @param NXTAF_Affiliates_Controller    $affiliates_controller    Affiliates controller.
	 * @param NXTAF_Coupons_Controller       $coupons_controller       Coupons controller.
	 * @param NXTAF_Tracking_Controller      $tracking_controller      Tracking controller.
	 * @param NXTAF_Commissions_Controller   $commissions_controller   Commissions controller.
	 * @param NXTAF_Payments_Controller      $payments_controller      Payments controller.
	 * @param NXTAF_Reports_Controller       $reports_controller       Reports controller.
	 * @param NXTAF_Notifications_Controller $notifications_controller Notifications controller.
	 * @param NXTAF_Settings_Controller      $settings_controller      Settings controller.
	 * @param NXTAF_Upgrade_Controller       $upgrade_controller       Upgrade controller.
	 */
	public function __construct( $dashboard_controller, $applications_controller, $affiliates_controller, $coupons_controller, $tracking_controller, $commissions_controller, $payments_controller, $reports_controller, $notifications_controller, $settings_controller, $upgrade_controller ) {
		$this->dashboard_controller     = $dashboard_controller;
		$this->applications_controller  = $applications_controller;
		$this->affiliates_controller    = $affiliates_controller;
		$this->coupons_controller       = $coupons_controller;
		$this->tracking_controller      = $tracking_controller;
		$this->commissions_controller   = $commissions_controller;
		$this->payments_controller      = $payments_controller;
		$this->reports_controller       = $reports_controller;
		$this->notifications_controller = $notifications_controller;
		$this->settings_controller      = $settings_controller;
		$this->upgrade_controller       = $upgrade_controller;
	}

	/**
	 * Register menu hooks.
	 *
	 * @param  NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$loader->add_action( 'admin_menu', $this, 'register_menu' );
	}

	/**
	 * Register plugin menus.
	 *
	 * @return void
	 */
	public function register_menu() {
		$capability         = NXTAF_Config::get_capability();
		$dashboard_slug     = NXTAF_Config::get_dashboard_page_slug();
		$applications_slug  = NXTAF_Config::get_applications_page_slug();
		$affiliates_slug    = NXTAF_Config::get_affiliates_page_slug();
		$coupons_slug       = NXTAF_Config::get_coupons_page_slug();
		$tracking_slug      = NXTAF_Config::get_tracking_page_slug();
		$commissions_slug   = NXTAF_Config::get_commissions_page_slug();
		$payments_slug      = NXTAF_Config::get_payments_page_slug();
		$reports_slug       = NXTAF_Config::get_reports_page_slug();
		$notifications_slug = NXTAF_Config::get_notifications_page_slug();
		$settings_slug      = NXTAF_Config::get_settings_page_slug();
		$upgrade_slug       = NXTAF_Config::get_upgrade_page_slug();

		add_menu_page(
			__( 'NXT Affiliate', 'nxt-affiliate' ),
			__( 'NXT Affiliate', 'nxt-affiliate' ),
			$capability,
			$dashboard_slug,
			array( $this->dashboard_controller, 'render_page' ),
			'dashicons-groups',
			56
		);

		$menu_items = array(
			array(
				'page_title' => __( 'Dashboard', 'nxt-affiliate' ),
				'menu_title' => __( 'Dashboard', 'nxt-affiliate' ),
				'menu_slug'  => $dashboard_slug,
				'callback'   => array( $this->dashboard_controller, 'render_page' ),
			),
			array(
				'page_title' => __( 'Applications', 'nxt-affiliate' ),
				'menu_title' => __( 'Applications', 'nxt-affiliate' ),
				'menu_slug'  => $applications_slug,
				'callback'   => array( $this->applications_controller, 'render_page' ),
			),
			array(
				'page_title' => __( 'Affiliates', 'nxt-affiliate' ),
				'menu_title' => __( 'Affiliates', 'nxt-affiliate' ),
				'menu_slug'  => $affiliates_slug,
				'callback'   => array( $this->affiliates_controller, 'render_page' ),
			),
			array(
				'page_title' => __( 'Tracking', 'nxt-affiliate' ),
				'menu_title' => __( 'Tracking', 'nxt-affiliate' ),
				'menu_slug'  => $tracking_slug,
				'callback'   => array( $this->tracking_controller, 'render_page' ),
			),
			array(
				'page_title' => __( 'Coupons', 'nxt-affiliate' ),
				'menu_title' => __( 'Coupons', 'nxt-affiliate' ),
				'menu_slug'  => $coupons_slug,
				'callback'   => array( $this->coupons_controller, 'render_page' ),
			),
			array(
				'page_title' => __( 'Commissions', 'nxt-affiliate' ),
				'menu_title' => __( 'Commissions', 'nxt-affiliate' ),
				'menu_slug'  => $commissions_slug,
				'callback'   => array( $this->commissions_controller, 'render_page' ),
			),
			array(
				'page_title' => __( 'Payments', 'nxt-affiliate' ),
				'menu_title' => __( 'Payments', 'nxt-affiliate' ),
				'menu_slug'  => $payments_slug,
				'callback'   => array( $this->payments_controller, 'render_page' ),
			),
			array(
				'page_title' => __( 'Reports', 'nxt-affiliate' ),
				'menu_title' => __( 'Reports', 'nxt-affiliate' ),
				'menu_slug'  => $reports_slug,
				'callback'   => array( $this->reports_controller, 'render_page' ),
			),
			array(
				'page_title' => __( 'Notifications', 'nxt-affiliate' ),
				'menu_title' => __( 'Notifications', 'nxt-affiliate' ),
				'menu_slug'  => $notifications_slug,
				'callback'   => array( $this->notifications_controller, 'render_page' ),
			),
			array(
				'page_title' => __( 'Settings', 'nxt-affiliate' ),
				'menu_title' => __( 'Settings', 'nxt-affiliate' ),
				'menu_slug'  => $settings_slug,
				'callback'   => array( $this->settings_controller, 'render_page' ),
			),
			array(
				'page_title' => __( 'Upgrade', 'nxt-affiliate' ),
				'menu_title' => __( 'Upgrade', 'nxt-affiliate' ),
				'menu_slug'  => $upgrade_slug,
				'callback'   => array( $this->upgrade_controller, 'render_page' ),
			),
		);

		$menu_items = apply_filters( 'nxtaf_admin_menu_items', $menu_items, $dashboard_slug, $capability, $this );

		foreach ( (array) $menu_items as $item ) {
			$page_title = isset( $item['page_title'] ) ? (string) $item['page_title'] : '';
			$menu_title = isset( $item['menu_title'] ) ? (string) $item['menu_title'] : '';
			$menu_slug  = isset( $item['menu_slug'] ) ? sanitize_key( (string) $item['menu_slug'] ) : '';
			$callback   = isset( $item['callback'] ) ? $item['callback'] : null;

			if ( '' === $page_title || '' === $menu_title || '' === $menu_slug || ! is_callable( $callback ) ) {
				continue;
			}

			add_submenu_page(
				$dashboard_slug,
				$page_title,
				$menu_title,
				$capability,
				$menu_slug,
				$callback
			);
		}
	}
}
