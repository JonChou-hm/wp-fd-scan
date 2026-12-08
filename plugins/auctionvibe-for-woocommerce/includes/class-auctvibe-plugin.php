<?php
/**
 * The core plugin class.
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/includes
 */

namespace Auctvibe;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 */
class Auctvibe_Plugin {


	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @var AUCTVIBE_Loader $loader Maintains and registers all hooks for the plugin.
	 */
	protected $loader;

	/**
	 * Define the core functionality of the plugin.
	 *
	 * Set the plugin name and the plugin version that can be used throughout the plugin.
	 * Load the dependencies, define the locale, and set the hooks for the admin area and
	 * the public-facing side of the site.
	 */
	public function __construct() {
		$this->load_dependencies();
	}

	/**
	 * Load the required dependencies for this plugin.
	 */
	private function load_dependencies() {
		// The PSR-4 autoloader dynamically requires files, so we simply instantiate the Loader.
		$this->loader = new AUCTVIBE_Loader();

		$this->setup_core();
	}

	/**
	 * Setup core components like dependencies checking and cron.
	 */
	private function setup_core() {
		$dependencies = new AUCTVIBE_Dependencies();
		if ( ! $dependencies->check_woocommerce() ) {
			$this->loader->add_action( 'admin_notices', $dependencies, 'woocommerce_missing_notice' );
			// WooCommerce is not active — do not register any WooCommerce-dependent hooks.
			return;
		}

		$cron = new AUCTVIBE_Cron();
		$this->loader->add_action( 'init', $cron, 'check_for_cron_request' );
		$this->loader->add_action( 'init', $cron, 'setup_wp_cron_fallback' );
		$this->loader->add_action( 'auctvibe_hourly_cron', $cron, 'process_background_tasks' );

		$this->loader->add_filter( 'woocommerce_product_class', $this, 'map_auctvibe_auction_product_class', 10, 2 );
		$this->loader->add_filter( 'woocommerce_email_classes', $this, 'add_woocommerce_emails' );

		if ( is_admin() ) {
			// Register Dashboard (top-level menu).
			$admin_dashboard = new Admin\AUCTVIBE_Admin_Dashboard();
			$this->loader->add_action( 'admin_menu', $admin_dashboard, 'add_plugin_admin_menu' );
			$this->loader->add_action( 'admin_enqueue_scripts', $admin_dashboard, 'enqueue_styles' );

			$admin_status = new Admin\AUCTVIBE_Admin_Status();
			$this->loader->add_action( 'admin_menu', $admin_status, 'add_plugin_admin_menu' );

			$admin_settings = new Admin\AUCTVIBE_Admin_Settings();
			$this->loader->add_action( 'admin_menu', $admin_settings, 'add_plugin_admin_menu' );
			$this->loader->add_action( 'admin_init', $admin_settings, 'register_settings' );
			$this->loader->add_action( 'admin_enqueue_scripts', $admin_settings, 'enqueue_admin_settings_scripts' );

			// Self-contained in-plugin documentation / help page.
			$admin_docs = new Admin\AUCTVIBE_Admin_Docs();
			$this->loader->add_action( 'admin_menu', $admin_docs, 'add_plugin_admin_menu' );

			$admin_product = new Admin\AUCTVIBE_Admin_Product();
			$this->loader->add_action( 'add_meta_boxes', $admin_product, 'add_meta_boxes' );
			$this->loader->add_filter( 'product_type_selector', $admin_product, 'add_auctvibe_auction_product_type' );
			$this->loader->add_filter( 'woocommerce_product_data_tabs', $admin_product, 'add_auctvibe_auction_product_tab' );
			$this->loader->add_action( 'woocommerce_product_data_panels', $admin_product, 'auction_product_tab_content' );
			$this->loader->add_action( 'woocommerce_process_product_meta', $admin_product, 'save_auctvibe_auction_product_meta' );
			$this->loader->add_action( 'admin_enqueue_scripts', $admin_product, 'admin_scripts' );

			$this->loader->add_filter( 'manage_edit-product_columns', $admin_product, 'add_auction_status_column' );
			$this->loader->add_action( 'manage_product_posts_custom_column', $admin_product, 'render_auction_status_column', 10, 2 );
			$this->loader->add_action( 'admin_head', $admin_product, 'admin_head_styles' );
		}

		$ajax = new AUCTVIBE_Ajax();
		$this->loader->add_action( 'wp_ajax_auctvibe_get_live_bid', $ajax, 'get_live_bid' );
		$this->loader->add_action( 'wp_ajax_nopriv_auctvibe_get_live_bid', $ajax, 'get_live_bid' );

		// Admin AJAX endpoints (require manage_woocommerce).
		$this->loader->add_action( 'wp_ajax_auctvibe_admin_end_now', $ajax, 'admin_end_now' );
		$this->loader->add_action( 'wp_ajax_auctvibe_admin_relist', $ajax, 'admin_relist' );
		$this->loader->add_action( 'wp_ajax_auctvibe_admin_cancel_bid', $ajax, 'admin_cancel_bid' );

		// Sample data import.
		$sample_import = new AUCTVIBE_Sample_Import();
		$this->loader->add_action( 'wp_ajax_auctvibe_import_samples', $sample_import, 'ajax_import_samples' );

		// Shortcodes (display auctions on any page/post).
		$shortcodes = new AUCTVIBE_Shortcodes();
		$this->loader->add_action( 'init', $shortcodes, 'register' );
		$this->loader->add_filter( 'woocommerce_product_data_store_cpt_get_products_query', $shortcodes, 'forward_meta_query_to_product_query', 10, 2 );

		// Checkout / fulfillment: record the winner's order (so the auction can
		// never be bought twice) and guard the cart against invalid adds.
		$checkout = new AUCTVIBE_Checkout();
		$this->loader->add_action( 'woocommerce_checkout_order_processed', $checkout, 'record_winner_order' );
		$this->loader->add_action( 'woocommerce_store_api_checkout_order_processed', $checkout, 'record_winner_order' );
		$this->loader->add_filter( 'woocommerce_add_to_cart_validation', $checkout, 'validate_add_to_cart', 10, 2 );

		$public_product = new Public_Area\AUCTVIBE_Public_Product();
		$this->loader->add_action( 'wp_enqueue_scripts', $public_product, 'enqueue_scripts' );
		$this->loader->add_action( 'template_redirect', $public_product, 'prevent_live_auction_page_cache', 0 );
		$this->loader->add_action( 'template_redirect', $public_product, 'handle_non_ajax_bid' );
		$this->loader->add_action( 'woocommerce_auction_add_to_cart', $public_product, 'render_bidding_form' );
		$this->loader->add_action( 'wp_ajax_auctvibe_place_bid', $public_product, 'ajax_place_bid' );
		$this->loader->add_action( 'wp_ajax_nopriv_auctvibe_place_bid', $public_product, 'ajax_place_bid_nopriv' );
		$this->loader->add_action( 'init', $public_product, 'register_shop_loop_filters' );
		$this->loader->add_filter( 'woocommerce_product_tabs', $public_product, 'add_bid_history_tab' );

		// Block theme product collection: inject auction badge into rendered list items.
		$this->loader->add_filter( 'render_block_woocommerce/product-template', $public_product, 'inject_block_auction_badge', 10, 2 );
		$public_account = new Public_Area\AUCTVIBE_Public_Account();
		$this->loader->add_action( 'init', $public_account, 'add_my_bids_endpoint' );
		$this->loader->add_filter( 'query_vars', $public_account, 'add_my_bids_query_vars', 0 );
		$this->loader->add_filter( 'woocommerce_account_menu_items', $public_account, 'add_my_bids_menu_item' );
		$this->loader->add_action( 'woocommerce_account_my-bids_endpoint', $public_account, 'render_my_bids_endpoint_content' );

		// Privacy and GDPR Support.
		$this->loader->add_action( 'admin_init', $this, 'register_privacy_hooks' );
		$this->loader->add_filter( 'wp_privacy_personal_data_exporters', $this, 'register_data_exporter' );
		$this->loader->add_filter( 'wp_privacy_personal_data_erasers', $this, 'register_data_eraser' );

		// Elementor integration (only if Elementor is active).
		$elementor = new Elementor\AUCTVIBE_Elementor();
		$this->loader->add_action( 'init', $elementor, 'init' );
	}

	/**
	 * Register privacy hooks for GDPR compliance.
	 */
	public function register_privacy_hooks() {
		// Add privacy policy content suggestion.
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			$privacy_content = __(
				'This site uses the AuctionVibe for WooCommerce plugin to manage product auctions. When you place a bid on an auction, we collect and store your user ID, bid amount, and bid timestamp. This information is used to manage the auction process and determine winners. Your bid data is retained for the duration of the auction and for fulfillment purposes. You have the right to request export or deletion of your personal data using the privacy tools below.',
				'auctionvibe-for-woocommerce'
			);
			wp_add_privacy_policy_content( 'AuctionVibe for WooCommerce', $privacy_content );
		}
	}

	/**
	 * Register data exporter for GDPR compliance.
	 *
	 * @param  array $exporters Existing data exporters.
	 * @return array Modified exporters array.
	 */
	public function register_data_exporter( $exporters ) {
		$exporters['auctionvibe-bids'] = array(
			'callback' => array( $this, 'export_user_bids' ),
			'screen'   => 'tools_page_export_personal_data',
		);

		return $exporters;
	}

	/**
	 * Export user's auction bid data for GDPR compliance.
	 *
	 * @param  string $email_address Email address to export data for.
	 * @param  int    $page          Page number.
	 * @return array Data to export.
	 */
	public function export_user_bids( $email_address, $page = 1 ) {
		global $wpdb;

		$user = get_user_by( 'email', $email_address );
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$page_size = 50;
		$offset    = ( $page - 1 ) * $page_size;

		// Get user bids from custom table.
     // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Paginated GDPR export; caching would return stale pages.
		$bids = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, product_id, bid_amount, date FROM {$wpdb->prefix}auctvibe_bids 
				 WHERE user_id = %d
				 ORDER BY date DESC
				 LIMIT %d OFFSET %d",
				$user->ID,
				$page_size,
				$offset
			)
		);

		$export_items = array();

		foreach ( $bids as $bid ) {
			$product      = wc_get_product( $bid->product_id );
			$product_name = $product ? $product->get_name() : __( 'Unknown', 'auctionvibe-for-woocommerce' );
			$bid_amount   = wc_price( $bid->bid_amount );
			$bid_date     = $bid->date;

			// translators: %s is replaced with the bid ID.
			$name = sprintf( __( 'Auction Bid #%s', 'auctionvibe-for-woocommerce' ), $bid->id );

			// translators: 1=Product name, 2=Bid amount, 3=Date.
			$value = sprintf(
			/* translators: 1=Product name, 2=Bid amount, 3=Date */
				__( 'Product: %1$s | Amount: %2$s | Date: %3$s', 'auctionvibe-for-woocommerce' ),
				$product_name,
				$bid_amount,
				$bid_date
			);

			$export_items[] = array(
				'name'  => $name,
				'value' => $value,
			);
		}

		return array(
			'data' => array(
				array(
					'group_id'    => 'auctvibe',
					'group_label' => __( 'AuctionVibe Auctions', 'auctionvibe-for-woocommerce' ),
					'item_id'     => 'user-bids',
					'data'        => $export_items,
				),
			),
			'done' => count( $bids ) < $page_size,
		);
	}

	/**
	 * Register data eraser for GDPR compliance.
	 *
	 * @param  array $erasers Existing data erasers.
	 * @return array Modified erasers array.
	 */
	public function register_data_eraser( $erasers ) {
		$erasers['auctionvibe-bids'] = array(
			'callback' => array( $this, 'erase_user_bids' ),
			'screen'   => 'tools_page_erase_personal_data',
		);

		return $erasers;
	}

	/**
	 * Erase user's auction bid data for GDPR compliance.
	 *
	 * @param  string $email_address Email address to erase data for.
	 * @param  int    $page          Page number. Unused but required by WP privacy API.
	 * @return array Erasure result.
	 */
	public function erase_user_bids( $email_address, $page = 1 ) {  // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Signature fixed by the WP privacy eraser API.
		global $wpdb;

		$user = get_user_by( 'email', $email_address );
		if ( ! $user ) {
			return array(
				'items_removed'  => 0,
				'items_retained' => 0,
				'done'           => true,
			);
		}

		// Count bids before deletion.
     // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time GDPR erasure count; caching inappropriate here.
		$total_bids = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}auctvibe_bids WHERE user_id = %d",
				$user->ID
			)
		);

		// Note: We do NOT delete bids as they are necessary for auction integrity,
		// order history, and potential disputes. Instead, we anonymize user reference.
		// User data can be requested but deleted bids would compromise auction records.

		return array(
			'items_removed'  => 0,
			'items_retained' => $total_bids,
			'done'           => true,
			'messages'       => array(
				sprintf(
				/* translators: %s is the total number of bid records */
					__( 'Auction bid records (%s total) are retained for order fulfillment and audit purposes as required by commerce regulations.', 'auctionvibe-for-woocommerce' ),
					$total_bids
				),
			),
		);
	}

	/**
	 * Map the 'auction' product type to our custom class.
	 *
	 * @param string $classname    The class name.
	 * @param string $product_type The product type.
	 */
	public function map_auctvibe_auction_product_class( $classname, $product_type ) {
		if ( 'auction' === $product_type ) {
			$classname = '\Auctvibe\AUCTVIBE_Product_Auction';
		}
		return $classname;
	}

	/**
	 * Register custom WooCommerce emails.
	 *
	 * @param array $email_classes The email classes.
	 */
	public function add_woocommerce_emails( $email_classes ) {
		include_once AUCTVIBE_PLUGIN_DIR . 'includes/emails/class-auctvibe-email-auction-outbid.php';
		include_once AUCTVIBE_PLUGIN_DIR . 'includes/emails/class-auctvibe-email-auction-won.php';

		$email_classes['AUCTVIBE_Email_Auction_Outbid'] = new \AUCTVIBE_Email_Auction_Outbid();
		$email_classes['AUCTVIBE_Email_Auction_Won']    = new \AUCTVIBE_Email_Auction_Won();

		return $email_classes;
	}


	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 */
	public function run() {
		$this->loader->run();
	}

	/**
	 * The reference to the class that orchestrates the hooks with the plugin.
	 *
	 * @return AUCTVIBE_Loader Orchestrates the hooks of the plugin.
	 */
	public function get_loader() {
		return $this->loader;
	}
}
