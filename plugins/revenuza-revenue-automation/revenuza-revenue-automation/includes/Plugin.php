<?php
/**
 * Main plugin bootstrap.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation;

use Revenuza\RevenueAutomation\Admin\Admin;
use Revenuza\RevenueAutomation\Admin\Assets;
use Revenuza\RevenueAutomation\Admin\AutomationHandler;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether the plugin has been initialized.
	 *
	 * @var bool
	 */
	private bool $initialized = false;

	/**
	 * Get the plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize the plugin.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}

		if ( ! $this->meets_requirements() ) {
			return;
		}

		$this->declare_hpos_compatibility();
		$this->maybe_upgrade_database();

		Orders\OrderEvents::register();
		Messages\MessageQueue::register();

		( new Cart\CartTracker() )->init();
		( new Cart\CartJobHandler() )->init();
		( new Cart\RecoveryEndpoint() )->init();
		( new Cart\CartOrderMatcher() )->init();

		( new Payments\PaymentRecoveryService() )->init();
		( new Payments\PaymentJobHandler() )->init();

		( new COD\CODVerificationService() )->init();
		( new COD\CODJobHandler() )->init();
		( new COD\CODEndpoint() )->init();

		( new Automation\AutomationEngine() )->init();
		( new Analytics\AttributionService() )->init();
		( new Privacy\PrivacyIntegration() )->init();
		Privacy\ConsentService::init();
		( new Assets() )->init();

		if ( is_admin() ) {
			( new Admin() )->init();
			( new AutomationHandler() )->register_hooks();
		}

		$this->initialized = true;

		/**
		 * Fires after the plugin has fully initialized.
		 *
		 * @since 1.0.0
		 */
		do_action( 'revenuza_loaded' );
	}

	/**
	 * Check runtime requirements.
	 *
	 * @return bool
	 */
	private function meets_requirements(): bool {
		if ( ! $this->is_woocommerce_active() ) {
			add_action( 'admin_notices', array( $this, 'render_woocommerce_missing_notice' ) );

			return false;
		}

		global $wp_version;

		if ( version_compare( $wp_version, '6.0', '<' ) ) {
			add_action( 'admin_notices', array( $this, 'render_wordpress_version_notice' ) );

			return false;
		}

		return true;
	}

	/**
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 */
	private function is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Declare HPOS compatibility.
	 *
	 * @return void
	 */
	private function declare_hpos_compatibility(): void {
		add_action(
			'before_woocommerce_init',
			static function (): void {
				if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
						'custom_order_tables',
						REVENUZA_RA_PLUGIN_FILE,
						true
					);
				}
			}
		);
	}

	/**
	 * Run database migrations when the plugin version changes.
	 *
	 * @return void
	 */
	private function maybe_upgrade_database(): void {
		$installed_version = get_option( 'revenuza_db_version', '' );

		if ( version_compare( (string) $installed_version, REVENUZA_RA_DB_VERSION, '>=' ) ) {
			return;
		}

		Database\Migration::install();
	}

	/**
	 * Render admin notice when WooCommerce is missing.
	 *
	 * @return void
	 */
	public function render_woocommerce_missing_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p>';
		echo esc_html__(
			'Revenuza Revenue Automation requires WooCommerce to be installed and active.',
			'revenuza-revenue-automation'
		);
		echo '</p></div>';
	}

	/**
	 * Render admin notice when WordPress is too old.
	 *
	 * @return void
	 */
	public function render_wordpress_version_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p>';
		echo esc_html__(
			'Revenuza Revenue Automation requires WordPress 6.0 or higher.',
			'revenuza-revenue-automation'
		);
		echo '</p></div>';
	}
}
