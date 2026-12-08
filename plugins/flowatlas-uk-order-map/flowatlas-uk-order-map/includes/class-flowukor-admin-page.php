<?php
/**
 * Admin menu registration and scoped local asset enqueueing.
 *
 * Loads CSS/JS only on the FlowAtlas UK admin page; zero external CDN links.
 *
 * @package FlowAtlas_UK_Order_Map
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the WooCommerce submenu (or top-level menu fallback) and enqueues assets.
 */
class Flowukor_Admin_Page {

	/**
	 * Page slug.
	 */
	const PAGE_SLUG = 'flowukor-uk';

	/**
	 * Stored hook suffix from add_submenu_page / add_menu_page.
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * API client for the runtime trade catalog.
	 *
	 * @var Flowukor_Api_Client
	 */
	private $api_client;

	/**
	 * Constructor.
	 *
	 * @param Flowukor_Api_Client|null $api_client API client; a fresh one is built when omitted.
	 */
	public function __construct( ?Flowukor_Api_Client $api_client = null ) {
		$this->api_client = $api_client ? $api_client : new Flowukor_Api_Client();
	}

	/**
	 * Register admin hooks.
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register submenu under WooCommerce, or top-level menu if WooCommerce is inactive.
	 */
	public function register_menu() {
		$page_title = __( 'FlowAtlas UK — Order Map & Pop-up Finder', 'flowatlas-uk-order-map' );
		$menu_title = __( 'FlowAtlas UK', 'flowatlas-uk-order-map' );

		if ( flowukor_is_woocommerce_active() ) {
			$this->hook_suffix = (string) add_submenu_page(
				'woocommerce',
				$page_title,
				$menu_title,
				'manage_woocommerce',
				self::PAGE_SLUG,
				array( $this, 'render_page' )
			);
		} else {
			$this->hook_suffix = (string) add_menu_page(
				$page_title,
				$menu_title,
				'manage_options',
				self::PAGE_SLUG,
				array( $this, 'render_page' ),
				'dashicons-location-alt',
				58
			);
		}
	}

	/**
	 * Enqueue local CSS and JS strictly on the FlowAtlas UK admin page.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_assets( $hook ) {
		if ( '' === $this->hook_suffix || $hook !== $this->hook_suffix ) {
			return;
		}

		$ver = FLOWUKOR_VERSION;
		$url = FLOWUKOR_PLUGIN_URL;

		wp_enqueue_style(
			'flowukor-map',
			$url . 'assets/css/flowukor-uk-map.css',
			array(),
			$ver
		);

		wp_enqueue_style(
			'flowukor-admin',
			$url . 'assets/css/flowukor-admin.css',
			array( 'flowukor-map' ),
			$ver
		);

		wp_enqueue_script(
			'flowukor-map',
			$url . 'assets/js/flowukor-uk-map.js',
			array(),
			$ver,
			true
		);

		wp_enqueue_script(
			'flowukor-app',
			$url . 'assets/js/flowukor-app.js',
			array( 'flowukor-map' ),
			$ver,
			true
		);

		wp_enqueue_script(
			'flowukor-map-view',
			$url . 'assets/js/flowukor-map-view.js',
			array( 'flowukor-app', 'flowukor-map' ),
			$ver,
			true
		);

		wp_enqueue_script(
			'flowukor-lookalike-view',
			$url . 'assets/js/flowukor-lookalike-view.js',
			array( 'flowukor-app' ),
			$ver,
			true
		);

		wp_enqueue_script(
			'flowukor-popup-view',
			$url . 'assets/js/flowukor-popup-view.js',
			array( 'flowukor-app' ),
			$ver,
			true
		);

		wp_localize_script( 'flowukor-app', 'FlowukorConfig', $this->script_data() );
	}

	/**
	 * Settings and translated strings handed to the admin scripts.
	 *
	 * @return array<string, mixed>
	 */
	private function script_data() {
		return array(
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( Flowukor_Ajax_Controller::NONCE_ACTION ),
			'wooActive'    => flowukor_is_woocommerce_active(),
			'defaultDemo'  => ! flowukor_is_woocommerce_active(),
			'batchSize'    => Flowukor_Order_Aggregator::BATCH_SIZE,
			'lastSyncedAt' => (string) get_option( 'flowukor_last_synced_at', '' ),
			'siteUrl'      => FLOWUKOR_SITE_URL,
			'disclaimer'   => flowukor_disclaimer(),
			'version'      => FLOWUKOR_VERSION,
			'i18n'         => self::script_strings(),
		);
	}

	/**
	 * Every sentence the admin scripts show, so language packs can translate it.
	 *
	 * @return array<string, string>
	 */
	private static function script_strings() {
		return array(
			'requestFailed'          => __( 'Request failed.', 'flowatlas-uk-order-map' ),

			'noDistrictData'         => __( 'No UK district data yet. Click "Sync UK Orders" or enable Demo Mode.', 'flowatlas-uk-order-map' ),
			'noDistrictDataStandalone' => __( 'No district data yet. Enable Demo Mode to see 25 sample UK districts.', 'flowatlas-uk-order-map' ),
			/* translators: 1: batch number, 2: orders per batch. */
			'syncingBatch'           => __( 'Syncing UK orders batch #%1$s (%2$s orders per batch, zero PII)...', 'flowatlas-uk-order-map' ),
			/* translators: 1: order count, 2: district count. */
			'syncComplete'           => __( 'Sync complete: %1$s UK orders across %2$s postcode districts.', 'flowatlas-uk-order-map' ),
			'synced'                 => __( 'UK orders synced locally (zero PII).', 'flowatlas-uk-order-map' ),
			'loadMapFailed'          => __( 'Failed to load map data.', 'flowatlas-uk-order-map' ),
			'syncFailed'             => __( 'Order sync failed.', 'flowatlas-uk-order-map' ),
			'nothingToExport'        => __( 'No district data to export.', 'flowatlas-uk-order-map' ),

			'mapZoomIn'              => __( 'Zoom in', 'flowatlas-uk-order-map' ),
			'mapZoomOut'             => __( 'Zoom out', 'flowatlas-uk-order-map' ),
			'mapReset'               => __( 'Reset view', 'flowatlas-uk-order-map' ),
			'mapLegend'              => __( 'UK postcode districts', 'flowatlas-uk-order-map' ),
			'mapOrders'              => __( 'Orders', 'flowatlas-uk-order-map' ),
			'mapRevenue'             => __( 'Revenue', 'flowatlas-uk-order-map' ),
			'mapAov'                 => __( 'AOV', 'flowatlas-uk-order-map' ),

			/* translators: %s: audience persona name (already escaped by the script). */
			'topPersona'             => __( '<strong>Top Audience Persona:</strong> %1$s', 'flowatlas-uk-order-map' ),
			'noLookalikes'           => __( 'No lookalike postcodes available yet.', 'flowatlas-uk-order-map' ),
			'loadLookalikeFailed'    => __( 'Could not load lookalike postcodes.', 'flowatlas-uk-order-map' ),
			'noCampaigns'            => __( 'No saved ad postcode campaigns yet.', 'flowatlas-uk-order-map' ),
			'runLookalikeFirst'      => __( 'Run the lookalike search first.', 'flowatlas-uk-order-map' ),
			'campaignSaved'          => __( 'Campaign saved for lift tracking.', 'flowatlas-uk-order-map' ),
			'saveCampaignFailed'     => __( 'Could not save campaign.', 'flowatlas-uk-order-map' ),

			'noRecs'                 => __( 'No Pop-up recommendations yet. Sync UK orders or enable Demo Mode.', 'flowatlas-uk-order-map' ),
			'noRecsStandalone'       => __( 'No Pop-up recommendations yet. Enable Demo Mode to see sample districts.', 'flowatlas-uk-order-map' ),
			'loadRecsFailed'         => __( 'Could not load Pop-up recommendations.', 'flowatlas-uk-order-map' ),
			'openFullReport'         => __( 'Open Full Report', 'flowatlas-uk-order-map' ),
			'onlineOrders'           => __( 'Online Orders', 'flowatlas-uk-order-map' ),
			'highStreetSignal'       => __( 'High-Street Signal', 'flowatlas-uk-order-map' ),
			'postcodeCheckFailed'    => __( 'Postcode check failed.', 'flowatlas-uk-order-map' ),
		);
	}

	/**
	 * Render the 3-tab admin dashboard template.
	 */
	public function render_page() {
		$woo_active = flowukor_is_woocommerce_active();
		$catalog    = $this->api_client->get_business_types();

		// Keep the plugin's own default preselected while it is a catalog value;
		// otherwise fall back to the catalog's default trade.
		$selected_business_type = '';
		if ( ! is_wp_error( $catalog ) ) {
			$values                 = wp_list_pluck( $catalog['items'], 'value' );
			$catalog_default        = (string) $catalog['default'];
			$selected_business_type = in_array( 'retail', $values, true ) ? 'retail' : $catalog_default;
		}

		include FLOWUKOR_PLUGIN_DIR . 'templates/admin-dashboard.php';
	}
}
