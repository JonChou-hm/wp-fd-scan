<?php
/**
 * Main Plugin Coordinator class.
 *
 * @package SuiteWaveLabs\BoostBump
 */

namespace SuiteWaveLabs\BoostBump;

use SuiteWaveLabs\BoostBump\Admin\OfferPostType;
use SuiteWaveLabs\BoostBump\Admin\OfferMetaBox;
use SuiteWaveLabs\BoostBump\Admin\AnalyticsPage;
use SuiteWaveLabs\BoostBump\Admin\SettingsPage;
use SuiteWaveLabs\BoostBump\Frontend\BumpRenderer;
use SuiteWaveLabs\BoostBump\Frontend\CartHandler;
use SuiteWaveLabs\BoostBump\Analytics\Tracker;
use SuiteWaveLabs\BoostBump\Blocks\CheckoutBlock;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Plugin
 */
class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Subsystem instances.
	 *
	 * @var array
	 */
	public $services = array();

	/**
	 * Get singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->init_services();
		$this->init_hooks();
	}

	/**
	 * Initialize all plugin subsystems.
	 */
	private function init_services() {
		$this->services['post_type']      = new OfferPostType();
		$this->services['meta_box']       = new OfferMetaBox();
		$this->services['analytics_page'] = new AnalyticsPage();
		$this->services['settings_page']  = new SettingsPage();
		$this->services['bump_renderer']  = new BumpRenderer();
		$this->services['cart_handler']   = new CartHandler();
		$this->services['tracker']        = new Tracker();
		$this->services['checkout_block'] = new CheckoutBlock( $this->services['cart_handler'] );
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		add_action( 'admin_init', array( Tracker::class, 'maybe_create_tables' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_filter( 'plugin_action_links_' . BOOSTBUMP_BASENAME, array( $this, 'add_action_links' ) );
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		$screen              = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_boostbump_screen = ( $screen && OfferPostType::POST_TYPE === $screen->post_type )
			|| ( 'boostbump_offer_page_boostbump-analytics' === $hook );

		if ( ! $is_boostbump_screen ) {
			return;
		}

		// SelectWoo (WooCommerce's Select2) and its styles, which ship in woocommerce_admin_styles.
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'selectWoo' );
		wp_enqueue_script( 'wc-enhanced-select' );

		wp_enqueue_style(
			'boostbump-frontend-preview',
			BOOSTBUMP_URL . 'assets/css/bump.css',
			array(),
			BOOSTBUMP_VERSION
		);

		wp_enqueue_style(
			'boostbump-admin',
			BOOSTBUMP_URL . 'assets/css/admin.css',
			array( 'boostbump-frontend-preview' ),
			BOOSTBUMP_VERSION
		);

		wp_enqueue_script(
			'boostbump-admin',
			BOOSTBUMP_URL . 'assets/js/admin.js',
			array( 'jquery', 'selectWoo' ),
			BOOSTBUMP_VERSION,
			true
		);

		wp_localize_script(
			'boostbump-admin',
			'boostbump_admin_vars',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'boostbump_admin_nonce' ),
				'currency' => array(
					'symbol'       => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
					'format'       => html_entity_decode( get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8' ),
					'decimals'     => wc_get_price_decimals(),
					'decimal_sep'  => wc_get_price_decimal_separator(),
					'thousand_sep' => wc_get_price_thousand_separator(),
				),
				'i18n'     => array(
					'select_product'      => __( 'Search for a product…', 'boostbump-for-woocommerce' ),
					'searching'           => __( 'Searching…', 'boostbump-for-woocommerce' ),
					'no_results'          => __( 'No matching products found', 'boostbump-for-woocommerce' ),
					'sample_product'      => __( 'Sample Product Name', 'boostbump-for-woocommerce' ),
					/* translators: %s: percentage discount */
					'save_percent'        => str_replace( '%%', '%', __( 'Save %s%% Today', 'boostbump-for-woocommerce' ) ),
					/* translators: %s: formatted discount savings price */
					'save_fixed'          => __( 'Save %s', 'boostbump-for-woocommerce' ),
					/* translators: %s: formatted regular price */
					'regular_price_note'  => __( 'Offer will be sold at standard regular price (%s).', 'boostbump-for-woocommerce' ),
					/* translators: 1: discounted price, 2: savings text, 3: regular price */
					'customer_pays_note'  => __( 'Customer pays %1$s (%2$s off regular price %3$s).', 'boostbump-for-woocommerce' ),
					'enter_discount_note' => __( 'Enter a discount amount above.', 'boostbump-for-woocommerce' ),
					'default_callout'     => __( 'Special Offer', 'boostbump-for-woocommerce' ),
					'default_headline'    => __( 'Yes, add this to my order!', 'boostbump-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Enqueue frontend checkout assets.
	 */
	public function enqueue_frontend_assets() {
		// Registered everywhere so the Checkout block integration can enqueue it wherever the block renders.
		wp_register_style(
			'boostbump-frontend',
			BOOSTBUMP_URL . 'assets/css/bump.css',
			array(),
			BOOSTBUMP_VERSION
		);

		$is_block_checkout = has_block( 'woocommerce/checkout' );

		if ( ! $is_block_checkout && ( ! is_checkout() || is_order_received_page() ) ) {
			return;
		}

		wp_enqueue_style( 'boostbump-frontend' );

		// The Checkout block loads its own script (see Blocks\CheckoutIntegration).
		if ( $is_block_checkout ) {
			return;
		}

		wp_enqueue_script(
			'boostbump-frontend',
			BOOSTBUMP_URL . 'assets/js/bump.js',
			array( 'jquery' ),
			BOOSTBUMP_VERSION,
			true
		);

		wp_localize_script(
			'boostbump-frontend',
			'boostbump_vars',
			array(
				'ajax_url'   => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'boostbump_checkout_nonce' ),
				'i18n_error' => __( 'Could not update offer. Please try again.', 'boostbump-for-woocommerce' ),
			)
		);
	}

	/**
	 * Add custom action links on plugins.php page.
	 *
	 * @param array $links Existing plugin links.
	 * @return array
	 */
	public function add_action_links( $links ) {
		$custom_links = array(
			'<a href="' . esc_url( admin_url( 'edit.php?post_type=boostbump_offer' ) ) . '">' . esc_html__( 'Offers', 'boostbump-for-woocommerce' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=boostbump-analytics' ) ) . '">' . esc_html__( 'Analytics & ROI', 'boostbump-for-woocommerce' ) . '</a>',
		);
		return array_merge( $custom_links, $links );
	}

	/**
	 * Plugin activation routine.
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated.
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( $site_id );
				Tracker::create_tables();
				restore_current_blog();
			}
		} else {
			Tracker::create_tables();
		}

		flush_rewrite_rules();
	}

	/**
	 * Plugin deactivation routine.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}
}
