<?php
/**
 * The core plugin class.
 *
 * Boots the 2.0 settings migration, the 1.x database updates, the admin screens, the REST API and
 * the storefront. Smart Swatches shares every storage key with Smart Swatches Pro, so stores keep
 * their swatches when they upgrade from 1.0.x, move to Pro, or roll back.
 *
 * @since      1.0.0
 * @package    smart-swatches
 * @author     ShapedPlugin <support@shapedplugin.com>
 */

namespace ShapedPlugin\SmartSwatches;

use ShapedPlugin\SmartSwatches\Admin\Admin;
use ShapedPlugin\SmartSwatches\Admin\AttributesScreen;
use ShapedPlugin\SmartSwatches\Admin\DBUpdates;
use ShapedPlugin\SmartSwatches\Admin\Menu;
use ShapedPlugin\SmartSwatches\Admin\SetupWizardPage;
use ShapedPlugin\SmartSwatches\Admin\TermsScreen;
use ShapedPlugin\SmartSwatches\Core\Assets;
use ShapedPlugin\SmartSwatches\Domain\AttributeTypes;
use ShapedPlugin\SmartSwatches\Domain\CustomAttributes;
use ShapedPlugin\SmartSwatches\Domain\SwatchJobs;
use ShapedPlugin\SmartSwatches\Frontend\Frontend;
use ShapedPlugin\SmartSwatches\Migration\Migrator;
use ShapedPlugin\SmartSwatches\Rest\AttributesController;
use ShapedPlugin\SmartSwatches\Rest\OnboardingController;
use ShapedPlugin\SmartSwatches\Rest\SettingsController;
use ShapedPlugin\SmartSwatches\Rest\TermsController;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Cannot access directly.
}

/**
 * The final class of the Smart Swatches plugin.
 */
final class SmartSwatches {
	/**
	 * Plugin version.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public $version = SMART_SWATCHES_VERSION;

	/**
	 * SmartSwatches instance.
	 *
	 * @since 1.0.0
	 *
	 * @var SmartSwatches
	 */
	private static $instance;

	/**
	 * Initialize the SmartSwatches class.
	 *
	 * @since 1.0.0
	 *
	 * @return SmartSwatches
	 */
	public static function instance() {
		if ( ! isset( self::$instance ) && ! ( self::$instance instanceof SmartSwatches ) ) {
			self::$instance = new SmartSwatches();
			self::$instance->run();
		}

		return self::$instance;
	}

	/**
	 * Run the plugin.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function run() {
		// The 2.0 schema migration first: it has to see the store before the 1.x updater below stamps a
		// version option on every install (fresh and upgraded stores get different defaults).
		Migrator::maybe_run();
		// 1.x database updates before anything reads settings.
		( new DBUpdates() )->do_updates();

		new Frontend();

		SettingsController::init();
		AttributesController::init();
		TermsController::init();
		OnboardingController::init();
		// Setup Wizard batches, also run by Action Scheduler (cron and its own runner).
		SwatchJobs::init();
		// Smart Swatches attribute types (Products › Attributes, REST and CLI).
		AttributeTypes::init();
		// Custom product attribute names (live preview), refreshed when products change.
		CustomAttributes::init();

		if ( is_admin() ) {
			new Admin();
			Assets::init();
			Menu::init();
			AttributesScreen::init();
			TermsScreen::init();
			SetupWizardPage::init();
		}

		add_filter( 'woocommerce_loop_add_to_cart_args', array( $this, 'shop_page_add_to_cart_args' ), 10, 2 );
		add_action( 'activated_plugin', array( $this, 'redirect_to' ) );
		add_action( 'init', array( $this, 'load_text_domain' ) );
	}

	/**
	 * After activation, open the Setup Wizard (fresh stores that have not finished it) or the settings.
	 *
	 * @param string $plugin Plugin file.
	 * @return void
	 */
	public function redirect_to( $plugin ) {
		if ( SMART_SWATCHES_BASE !== $plugin || wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		// Bulk activation from the Plugins screen activates several plugins at once: stay there.
		if ( isset( $_POST['checked'] ) && is_array( $_POST['checked'] ) && count( $_POST['checked'] ) > 1 ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only check of WordPress's own bulk form.
			return;
		}
		$wizard = SetupWizardPage::activation_target();
		wp_safe_redirect( $wizard ? $wizard : Menu::url( 'general' ) );
		exit;
	}

	/**
	 * Arguments for shop page add to cart button
	 *
	 * @param array  $args array of button arguments.
	 * @param object $product current product object.
	 * @return array
	 * @since 1.0.0
	 */
	public function shop_page_add_to_cart_args( $args, $product ) {
		if ( $product->is_type( 'variable' ) ) {
			$args['class']                                 .= ' sp-smart-swatches_ajax_add_to_cart';
			$args['attributes']['data-add_to_cart_text']    = esc_html__( 'Add to Cart', 'smart-swatches' );
			$args['attributes']['data-select_options_text'] = apply_filters( 'woocommerce_product_add_to_cart_text', $product->add_to_cart_text(), $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's filter.
		}
		return $args;
	}

	/**
	 * Load the plugin's translations (WordPress.org language packs load on their own; this adds the
	 * bundled ones).
	 *
	 * @since 1.0.0
	 */
	public function load_text_domain() {
		load_plugin_textdomain( 'smart-swatches', false, dirname( SMART_SWATCHES_BASE ) . '/languages/' );
	}
}
