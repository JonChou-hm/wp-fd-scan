<?php
/**
 * Admin bootstrap.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Admin
 */
class NXTAF_Admin {


	/**
	 * Dashboard controller instance.
	 *
	 * @var NXTAF_Dashboard_Controller
	 */
	protected $dashboard_controller;

	/**
	 * Applications controller instance.
	 *
	 * @var NXTAF_Applications_Controller
	 */
	protected $applications_controller;

	/**
	 * Applications AJAX instance.
	 *
	 * @var NXTAF_Applications_Ajax
	 */
	protected $applications_ajax;

	/**
	 * Affiliates controller instance.
	 *
	 * @var NXTAF_Affiliates_Controller
	 */
	protected $affiliates_controller;

	/**
	 * Affiliates AJAX instance.
	 *
	 * @var NXTAF_Affiliates_Ajax
	 */
	protected $affiliates_ajax;

	/**
	 * Coupons controller instance.
	 *
	 * @var NXTAF_Coupons_Controller
	 */
	protected $coupons_controller;

	/**
	 * Coupons AJAX instance.
	 *
	 * @var NXTAF_Coupons_Ajax
	 */
	protected $coupons_ajax;

	/**
	 * Tracking controller instance.
	 *
	 * @var NXTAF_Tracking_Controller
	 */
	protected $tracking_controller;

	/**
	 * Tracking AJAX instance.
	 *
	 * @var NXTAF_Tracking_Ajax
	 */
	protected $tracking_ajax;

	/**
	 * Commissions controller instance.
	 *
	 * @var NXTAF_Commissions_Controller
	 */
	protected $commissions_controller;

	/**
	 * Commissions AJAX instance.
	 *
	 * @var NXTAF_Commissions_Ajax
	 */
	protected $commissions_ajax;

	/**
	 * Payments controller instance.
	 *
	 * @var NXTAF_Payments_Controller
	 */
	protected $payments_controller;

	/**
	 * Reports controller instance.
	 *
	 * @var NXTAF_Reports_Controller
	 */
	protected $reports_controller;

	/**
	 * Notifications controller instance.
	 *
	 * @var NXTAF_Notifications_Controller
	 */
	protected $notifications_controller;

	/**
	 * Payments AJAX instance.
	 *
	 * @var NXTAF_Payments_Ajax
	 */
	protected $payments_ajax;

	/**
	 * Settings controller instance.
	 *
	 * @var NXTAF_Settings_Controller
	 */
	protected $settings_controller;

	/**
	 * Upgrade controller instance.
	 *
	 * @var NXTAF_Upgrade_Controller
	 */
	protected $upgrade_controller;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Application_Service      $application_service      Applications service.
	 * @param NXTAF_Affiliate_Service        $affiliate_service        Affiliates service.
	 * @param NXTAF_Coupon_Service           $coupon_service           Coupons service.
	 * @param NXTAF_Tracking_Service         $tracking_service         Tracking service.
	 * @param NXTAF_Commission_Service       $commission_service       Commission service.
	 * @param NXTAF_Payment_Service          $payment_service          Payments service.
	 * @param NXTAF_Settings_Service         $settings_service         Settings service.
	 * @param NXTAF_Report_Service           $report_service           Reports service.
	 * @param NXTAF_Notification_Service     $notification_service     Notification service.
	 * @param NXTAF_Email_Settings_Validator $email_settings_validator Email settings validator.
	 * @param NXTAF_Notification_Registry    $notification_registry    Notification registry.
	 * @param NXTAF_Assets                   $assets                   Assets manager.
	 */
	public function __construct( $application_service, $affiliate_service, $coupon_service, $tracking_service, $commission_service, $payment_service, $settings_service, $report_service, $notification_service, $email_settings_validator, $notification_registry, $assets ) {
		include_once NXTAF_PATH . 'admin/pages/views/dashboard-page.php';
		include_once NXTAF_PATH . 'admin/pages/controllers/dashboard/dashboard-controller.php';
		include_once NXTAF_PATH . 'admin/pages/views/applications-page.php';
		include_once NXTAF_PATH . 'admin/pages/controllers/applications/applications-controller.php';
		include_once NXTAF_PATH . 'admin/pages/views/affiliates-page.php';
		include_once NXTAF_PATH . 'admin/pages/views/affiliate-view-page.php';
		include_once NXTAF_PATH . 'admin/pages/views/affiliate-edit-page.php';
		include_once NXTAF_PATH . 'admin/pages/controllers/affiliates/affiliates-controller.php';
		include_once NXTAF_PATH . 'admin/pages/views/coupons-page.php';
		include_once NXTAF_PATH . 'admin/pages/views/coupon-mapping-view-page.php';
		include_once NXTAF_PATH . 'admin/pages/views/coupon-mapping-edit-page.php';
		include_once NXTAF_PATH . 'admin/pages/controllers/coupons/coupons-controller.php';
		include_once NXTAF_PATH . 'admin/pages/views/tracking-page.php';
		include_once NXTAF_PATH . 'admin/pages/views/tracking-view-page.php';
		include_once NXTAF_PATH . 'admin/pages/controllers/tracking/tracking-controller.php';
		include_once NXTAF_PATH . 'admin/pages/views/commissions-page.php';
		include_once NXTAF_PATH . 'admin/pages/views/commission-view-page.php';
		include_once NXTAF_PATH . 'admin/pages/controllers/commissions/commissions-controller.php';
		include_once NXTAF_PATH . 'admin/pages/views/payments-page.php';
		include_once NXTAF_PATH . 'admin/pages/views/payment-view-page.php';
		include_once NXTAF_PATH . 'admin/pages/views/payment-create-page.php';
		include_once NXTAF_PATH . 'admin/pages/controllers/payments/payments-controller.php';
		include_once NXTAF_PATH . 'admin/pages/views/reports-page.php';
		include_once NXTAF_PATH . 'admin/pages/controllers/reports/reports-controller.php';
		include_once NXTAF_PATH . 'admin/pages/views/notifications-page.php';
		include_once NXTAF_PATH . 'admin/pages/views/notification-view-page.php';
		include_once NXTAF_PATH . 'admin/pages/controllers/notifications/notifications-controller.php';
		include_once NXTAF_PATH . 'admin/pages/views/settings-page.php';
		include_once NXTAF_PATH . 'admin/pages/controllers/settings/settings-controller.php';
		include_once NXTAF_PATH . 'admin/pages/views/upgrade-page.php';
		include_once NXTAF_PATH . 'admin/pages/controllers/upgrade/upgrade-controller.php';

		$this->dashboard_controller     = new NXTAF_Dashboard_Controller();
		$this->applications_controller  = new NXTAF_Applications_Controller( $application_service, $assets );
		$this->applications_ajax        = new NXTAF_Applications_Ajax( $application_service );
		$this->affiliates_controller    = new NXTAF_Affiliates_Controller( $affiliate_service, $assets );
		$this->affiliates_ajax          = new NXTAF_Affiliates_Ajax( $affiliate_service );
		$this->coupons_controller       = new NXTAF_Coupons_Controller( $coupon_service, $assets );
		$this->coupons_ajax             = new NXTAF_Coupons_Ajax( $coupon_service );
		$this->tracking_controller      = new NXTAF_Tracking_Controller( $tracking_service, $assets );
		$this->tracking_ajax            = new NXTAF_Tracking_Ajax( $tracking_service );
		$this->commissions_controller   = new NXTAF_Commissions_Controller( $commission_service, $assets );
		$this->commissions_ajax         = new NXTAF_Commissions_Ajax( $commission_service );
		$this->payments_controller      = new NXTAF_Payments_Controller( $payment_service, $assets );
		$this->payments_ajax            = new NXTAF_Payments_Ajax( $payment_service );
		$this->reports_controller       = new NXTAF_Reports_Controller( $report_service, $assets );
		$this->notifications_controller = new NXTAF_Notifications_Controller( $notification_service, $assets );
		$this->settings_controller      = new NXTAF_Settings_Controller( $settings_service, $assets, $notification_service, $email_settings_validator, $notification_registry );
		$this->upgrade_controller       = new NXTAF_Upgrade_Controller( $assets );
	}

	/**
	 * Register admin hooks.
	 *
	 * @param  NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$this->dashboard_controller->register( $loader );
		$this->applications_controller->register( $loader );
		$this->applications_ajax->register( $loader );
		$this->affiliates_controller->register( $loader );
		$this->affiliates_ajax->register( $loader );
		$this->coupons_controller->register( $loader );
		$this->coupons_ajax->register( $loader );
		$this->tracking_controller->register( $loader );
		$this->tracking_ajax->register( $loader );
		$this->commissions_controller->register( $loader );
		$this->commissions_ajax->register( $loader );
		$this->payments_controller->register( $loader );
		$this->payments_ajax->register( $loader );
		$this->reports_controller->register( $loader );
		$this->notifications_controller->register( $loader );
		$this->settings_controller->register( $loader );
		$this->upgrade_controller->register( $loader );
	}

	/**
	 * Get the dashboard controller.
	 *
	 * @return NXTAF_Dashboard_Controller
	 */
	public function get_dashboard_controller() {
		return $this->dashboard_controller;
	}

	/**
	 * Get the applications controller.
	 *
	 * @return NXTAF_Applications_Controller
	 */
	public function get_applications_controller() {
		return $this->applications_controller;
	}

	/**
	 * Get the affiliates controller.
	 *
	 * @return NXTAF_Affiliates_Controller
	 */
	public function get_affiliates_controller() {
		return $this->affiliates_controller;
	}

	/**
	 * Get the coupons controller.
	 *
	 * @return NXTAF_Coupons_Controller
	 */
	public function get_coupons_controller() {
		return $this->coupons_controller;
	}

	/**
	 * Get the tracking controller.
	 *
	 * @return NXTAF_Tracking_Controller
	 */
	public function get_tracking_controller() {
		return $this->tracking_controller;
	}

	/**
	 * Get the commissions controller.
	 *
	 * @return NXTAF_Commissions_Controller
	 */
	public function get_commissions_controller() {
		return $this->commissions_controller;
	}

	/**
	 * Get the payments controller.
	 *
	 * @return NXTAF_Payments_Controller
	 */
	public function get_payments_controller() {
		return $this->payments_controller;
	}

	/**
	 * Get the reports controller.
	 *
	 * @return NXTAF_Reports_Controller
	 */
	public function get_reports_controller() {
		return $this->reports_controller;
	}

	/**
	 * Get the notifications controller.
	 *
	 * @return NXTAF_Notifications_Controller
	 */
	public function get_notifications_controller() {
		return $this->notifications_controller;
	}

	/**
	 * Get the settings controller.
	 *
	 * @return NXTAF_Settings_Controller
	 */
	public function get_settings_controller() {
		return $this->settings_controller;
	}

	/**
	 * Get the upgrade controller.
	 *
	 * @return NXTAF_Upgrade_Controller
	 */
	public function get_upgrade_controller() {
		return $this->upgrade_controller;
	}
}
