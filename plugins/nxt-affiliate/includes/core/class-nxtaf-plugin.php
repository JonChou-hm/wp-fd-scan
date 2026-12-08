<?php
/**
 * Main plugin composition root.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Plugin
 */
class NXTAF_Plugin {


	/**
	 * Singleton instance.
	 *
	 * @var NXTAF_Plugin|null
	 */
	protected static $instance = null;

	/**
	 * Hook loader.
	 *
	 * @var NXTAF_Loader
	 */
	protected $loader;

	/**
	 * Registered component map grouped by type.
	 *
	 * @var array<string, array<string, object>>
	 */
	protected $components = array();

	/**
	 * Whether the plugin has been booted.
	 *
	 * @var bool
	 */
	protected $booted = false;

	/**
	 * Get the singleton instance.
	 *
	 * @return NXTAF_Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	protected function __construct() {
		$this->loader = new NXTAF_Loader();
		$this->register_components();
	}

	/**
	 * Run the plugin.
	 *
	 * @return void
	 */
	public function run() {
		if ( $this->booted ) {
			return;
		}

		$this->loader->run();
		$this->booted = true;

		/**
		 * Fires after NXT Affiliate has fully booted and registered all hooks.
		 *
		 * @param NXTAF_Plugin $plugin Plugin bootstrap instance.
		 */
		do_action( 'nxtaf_boot', $this );
	}

	/**
	 * Get one registered component or an entire component group.
	 *
	 * @param  string $group Component group.
	 * @param  string $key   Optional component key.
	 * @return object|array<string, object>|null
	 */
	public function get_component( $group, $key = '' ) {
		$group = sanitize_key( (string) $group );
		$key   = sanitize_key( (string) $key );

		if ( '' === $group ) {
			return null;
		}

		if ( '' === $key ) {
			return isset( $this->components[ $group ] ) ? $this->components[ $group ] : array();
		}

		return isset( $this->components[ $group ][ $key ] ) ? $this->components[ $group ][ $key ] : null;
	}

	/**
	 * Store one component instance in the internal registry.
	 *
	 * @param  string $group     Component group.
	 * @param  string $key       Component key.
	 * @param  object $component Component instance.
	 * @return void
	 */
	protected function register_component( $group, $key, $component ) {
		$group = sanitize_key( (string) $group );
		$key   = sanitize_key( (string) $key );

		if ( '' === $group || '' === $key || ! is_object( $component ) ) {
			return;
		}

		if ( ! isset( $this->components[ $group ] ) || ! is_array( $this->components[ $group ] ) ) {
			$this->components[ $group ] = array();
		}

		$this->components[ $group ][ $key ] = $component;
	}

	/**
	 * Run installer maintenance for schema and defaults.
	 *
	 * @return void
	 */
	public function maybe_upgrade_database() {
		NXTAF_Installer::maybe_upgrade();
	}

	/**
	 * Keep the affiliate trash cleanup schedule aligned with settings.
	 *
	 * @return void
	 */
	public function maybe_sync_affiliate_cleanup_schedule() {
		$hook = 'nxtaf_cleanup_trashed_affiliates';

		if ( NXTAF_Config::is_affiliate_auto_cleanup_enabled() ) {
			if ( ! wp_next_scheduled( $hook ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', $hook );
			}

			return;
		}

		wp_clear_scheduled_hook( $hook );
	}

	/**
	 * Register plugin components.
	 *
	 * @return void
	 */
	protected function register_components() {
		$assets                        = new NXTAF_Assets();
		$application_dao               = new NXTAF_Application_DAO();
		$affiliate_dao                 = new NXTAF_Affiliate_DAO();
		$coupon_mapping_dao            = new NXTAF_Coupon_Mapping_DAO();
		$tracking_dao                  = new NXTAF_Tracking_DAO();
		$commission_dao                = new NXTAF_Commission_DAO();
		$payment_dao                   = new NXTAF_Payment_DAO();
		$payment_item_dao              = new NXTAF_Payment_Item_DAO();
		$notification_dao              = new NXTAF_Notification_DAO();
		$report_dao                    = new NXTAF_Report_DAO();
		$portal_dao                    = new NXTAF_Affiliate_Portal_DAO();
		$application_validator         = new NXTAF_Application_Validator();
		$affiliate_validator           = new NXTAF_Affiliate_Validator();
		$coupon_validator              = new NXTAF_Coupon_Validator();
		$tracking_validator            = new NXTAF_Tracking_Validator();
		$commission_validator          = new NXTAF_Commission_Validator();
		$payment_validator             = new NXTAF_Payment_Validator();
		$report_validator              = new NXTAF_Report_Validator();
		$notification_validator        = new NXTAF_Notification_Validator();
		$registration_validator        = new NXTAF_Registration_Validator();
		$portal_validator              = new NXTAF_Affiliate_Portal_Validator();
		$settings_validator            = new NXTAF_Settings_Validator();
		$email_settings_validator      = new NXTAF_Email_Settings_Validator();
		$integration_auth_service      = new NXTAF_Integration_Auth_Service();
		$audit_service                 = new NXTAF_Audit_Service();
		$notification_registry         = new NXTAF_Notification_Registry();
		$notification_template_service = new NXTAF_Notification_Template_Service();
		$email_notification_service    = new NXTAF_Email_Notification_Service();
		$identity_resolver             = new NXTAF_Affiliate_Identity_Resolver( $affiliate_dao );
		$affiliate_service             = new NXTAF_Affiliate_Service( $affiliate_dao, $affiliate_validator, $application_dao, $identity_resolver, $audit_service );
		$coupon_service                = new NXTAF_Coupon_Service( $coupon_mapping_dao, $coupon_validator, $affiliate_dao, $identity_resolver, $audit_service );
		$tracking_service              = new NXTAF_Tracking_Service( $tracking_dao, $tracking_validator, $coupon_service, $affiliate_dao, $identity_resolver, $audit_service );
		$payment_service               = new NXTAF_Payment_Service( $payment_dao, $payment_item_dao, $payment_validator, $commission_dao, $affiliate_dao, $audit_service );
		$commission_service            = new NXTAF_Commission_Service( $commission_dao, $commission_validator, $tracking_dao, $affiliate_dao, $identity_resolver, $audit_service, $payment_service, $payment_item_dao );
		$notification_service          = new NXTAF_Notification_Service( $notification_dao, $notification_validator, $notification_registry, $notification_template_service, $email_notification_service, $affiliate_dao );
		$report_service                = new NXTAF_Report_Service( $report_dao, $report_validator, $affiliate_dao );
		$application_service           = new NXTAF_Application_Service( $application_dao, $application_validator, $audit_service, $affiliate_service, $identity_resolver );
		$registration_service          = new NXTAF_Registration_Service( $registration_validator, $application_service, $application_dao, $identity_resolver, $affiliate_service );
		$portal_service                = new NXTAF_Affiliate_Portal_Service( $portal_dao, $portal_validator, $affiliate_service, $application_dao, $identity_resolver, $coupon_service, $affiliate_dao );
		$settings_service              = new NXTAF_Settings_Service( $settings_validator, $email_settings_validator, $notification_registry );
		$runtime_contract              = new NXTAF_Runtime_Contract( $integration_auth_service, $assets, $settings_service, $portal_service, $affiliate_service, $affiliate_dao, $identity_resolver, $tracking_service, $tracking_dao );
		$integration_rest_controller   = new NXTAF_Integration_REST_Controller( $runtime_contract, $integration_auth_service );
		$admin                         = new NXTAF_Admin( $application_service, $affiliate_service, $coupon_service, $tracking_service, $commission_service, $payment_service, $settings_service, $report_service, $notification_service, $email_settings_validator, $notification_registry, $assets );
		$frontend                      = new NXTAF_Frontend( $registration_service, $portal_service, $assets );
		$menu                          = new NXTAF_Menu(
			$admin->get_dashboard_controller(),
			$admin->get_applications_controller(),
			$admin->get_affiliates_controller(),
			$admin->get_coupons_controller(),
			$admin->get_tracking_controller(),
			$admin->get_commissions_controller(),
			$admin->get_payments_controller(),
			$admin->get_reports_controller(),
			$admin->get_notifications_controller(),
			$admin->get_settings_controller(),
			$admin->get_upgrade_controller()
		);

		$this->register_component( 'utilities', 'loader', $this->loader );
		$this->register_component( 'utilities', 'assets', $assets );
		$this->register_component( 'utilities', 'menu', $menu );

		$this->register_component( 'services', 'application', $application_service );
		$this->register_component( 'services', 'affiliate', $affiliate_service );
		$this->register_component( 'services', 'coupon', $coupon_service );
		$this->register_component( 'services', 'tracking', $tracking_service );
		$this->register_component( 'services', 'commission', $commission_service );
		$this->register_component( 'services', 'payment', $payment_service );
		$this->register_component( 'services', 'settings', $settings_service );
		$this->register_component( 'services', 'report', $report_service );
		$this->register_component( 'services', 'notification', $notification_service );
		$this->register_component( 'services', 'registration', $registration_service );
		$this->register_component( 'services', 'portal', $portal_service );
		$this->register_component( 'services', 'audit', $audit_service );
		$this->register_component( 'services', 'notification_registry', $notification_registry );
		$this->register_component( 'services', 'identity_resolver', $identity_resolver );
		$this->register_component( 'services', 'contract', $runtime_contract );
		$this->register_component( 'services', 'integration_auth', $integration_auth_service );

		$this->register_component( 'controllers', 'dashboard', $admin->get_dashboard_controller() );
		$this->register_component( 'controllers', 'applications', $admin->get_applications_controller() );
		$this->register_component( 'controllers', 'affiliates', $admin->get_affiliates_controller() );
		$this->register_component( 'controllers', 'coupons', $admin->get_coupons_controller() );
		$this->register_component( 'controllers', 'tracking', $admin->get_tracking_controller() );
		$this->register_component( 'controllers', 'commissions', $admin->get_commissions_controller() );
		$this->register_component( 'controllers', 'payments', $admin->get_payments_controller() );
		$this->register_component( 'controllers', 'reports', $admin->get_reports_controller() );
		$this->register_component( 'controllers', 'notifications', $admin->get_notifications_controller() );
		$this->register_component( 'controllers', 'settings', $admin->get_settings_controller() );
		$this->register_component( 'controllers', 'upgrade', $admin->get_upgrade_controller() );
		$this->register_component( 'controllers', 'integration_rest', $integration_rest_controller );

		$this->loader->add_action( 'init', $this, 'maybe_upgrade_database', 1 );
		$this->loader->add_action( 'init', $this, 'maybe_sync_affiliate_cleanup_schedule', 15 );
		$this->loader->add_action( 'nxtaf_cleanup_trashed_affiliates', $affiliate_service, 'cleanup_expired_trashed_affiliates' );
		$this->loader->add_action( 'woocommerce_checkout_order_processed', $tracking_service, 'handle_checkout_order_processed', 20, 1 );
		$this->loader->add_action( 'woocommerce_store_api_checkout_order_processed', $tracking_service, 'handle_store_api_checkout_order_processed', 20, 1 );
		$this->loader->add_action( 'nxtaf_tracking_recorded', $commission_service, 'handle_tracking_recorded', 20, 1 );
		$this->loader->add_action( 'nxtaf_tracking_invalidated', $commission_service, 'handle_tracking_invalidated', 20, 1 );
		$this->loader->add_action( 'nxtaf_audit_event', $notification_service, 'handle_audit_event', 20, 3 );
		$this->loader->add_action( 'woocommerce_order_status_changed', $commission_service, 'handle_order_status_changed', 20, 4 );
		$this->loader->add_action( 'woocommerce_order_refunded', $commission_service, 'handle_order_refunded', 20, 2 );
		$this->loader->add_action( 'woocommerce_order_status_refunded', $commission_service, 'handle_order_status_refunded', 20, 1 );
		$this->loader->add_action( 'woocommerce_order_status_cancelled', $commission_service, 'handle_order_status_cancelled', 20, 1 );

		$assets->register( $this->loader );
		$admin->register( $this->loader );
		$frontend->register( $this->loader );
		$menu->register( $this->loader );
		$integration_rest_controller->register( $this->loader );
	}
}
