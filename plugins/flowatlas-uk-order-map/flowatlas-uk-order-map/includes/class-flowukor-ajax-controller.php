<?php
/**
 * AJAX controller for the flowukor_* wp_ajax endpoints.
 *
 * Every handler verifies the nonce and the caller's capability before it
 * reads any request input.
 *
 * @package FlowAtlas_UK_Order_Map
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles authenticated WordPress admin AJAX actions for FlowAtlas UK.
 */
class Flowukor_Ajax_Controller {

	/**
	 * Nonce action name.
	 */
	const NONCE_ACTION = 'flowukor_admin_nonce';

	/**
	 * Order aggregator.
	 *
	 * @var Flowukor_Order_Aggregator
	 */
	private $aggregator;

	/**
	 * API client.
	 *
	 * @var Flowukor_Api_Client
	 */
	private $api_client;

	/**
	 * Constructor.
	 *
	 * @param Flowukor_Order_Aggregator $aggregator Order aggregator.
	 * @param Flowukor_Api_Client       $api_client API client.
	 */
	public function __construct( Flowukor_Order_Aggregator $aggregator, Flowukor_Api_Client $api_client ) {
		$this->aggregator = $aggregator;
		$this->api_client = $api_client;
	}

	/**
	 * Register all wp_ajax_flowukor_* hooks.
	 */
	public function register_hooks() {
		add_action( 'wp_ajax_flowukor_sync_orders_batch', array( $this, 'handle_sync_orders_batch' ) );
		add_action( 'wp_ajax_flowukor_get_map_data', array( $this, 'handle_get_map_data' ) );
		add_action( 'wp_ajax_flowukor_get_lookalike', array( $this, 'handle_get_lookalike' ) );
		add_action( 'wp_ajax_flowukor_save_campaign', array( $this, 'handle_save_campaign' ) );
		add_action( 'wp_ajax_flowukor_get_campaigns', array( $this, 'handle_get_campaigns' ) );
		add_action( 'wp_ajax_flowukor_get_popup_recommend', array( $this, 'handle_get_popup_recommend' ) );
		add_action( 'wp_ajax_flowukor_check_popup_postcode', array( $this, 'handle_check_popup_postcode' ) );
	}

	/**
	 * Abort with HTTP 403 unless the caller may manage this plugin's data.
	 *
	 * Each handler calls check_ajax_referer() itself before touching $_POST.
	 */
	private function verify_permissions() {
		$required_cap = flowukor_is_woocommerce_active() ? 'manage_woocommerce' : 'manage_options';
		if ( ! current_user_can( $required_cap ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Insufficient permissions.', 'flowatlas-uk-order-map' ) ),
				403
			);
		}
	}

	/**
	 * Refuse business types the runtime catalog does not know.
	 *
	 * With the catalog available, a value outside its values and aliases is
	 * rejected like any other invalid input. When the catalog cannot be
	 * loaded, the value is forwarded unchanged and the service keeps
	 * validating it, as it always has.
	 *
	 * @param string $business_type Sanitized key from the request.
	 */
	private function validate_business_type( $business_type ) {
		$catalog = $this->api_client->get_business_types();

		if ( is_wp_error( $catalog ) ) {
			return;
		}

		if ( ! $this->api_client->is_accepted_business_type( $business_type, $catalog ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Please choose a business type from the list.', 'flowatlas-uk-order-map' ) ),
				400
			);
		}
	}

	/**
	 * Explain why there is nothing to compare, given how this site uses the plugin.
	 *
	 * @return string
	 */
	private function no_data_message() {
		if ( flowukor_is_woocommerce_active() ) {
			return __( 'No synced UK orders found. Sync orders or enable Demo Mode.', 'flowatlas-uk-order-map' );
		}
		return __( 'No district data yet. Enable Demo Mode to explore with sample districts.', 'flowatlas-uk-order-map' );
	}

	/**
	 * Process one batch of UK orders.
	 */
	public function handle_sync_orders_batch() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		$this->verify_permissions();

		$period_days = Flowukor_Order_Aggregator::normalize_period(
			isset( $_POST['period_days'] ) ? absint( wp_unslash( $_POST['period_days'] ) ) : 90
		);
		$page = isset( $_POST['page'] ) ? max( 1, absint( wp_unslash( $_POST['page'] ) ) ) : 1;

		$result = $this->aggregator->process_batch( $period_days, $page );
		wp_send_json_success( $result );
	}

	/**
	 * Return local district stats enriched with coordinates and town labels.
	 */
	public function handle_get_map_data() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		$this->verify_permissions();

		$period_days = Flowukor_Order_Aggregator::normalize_period(
			isset( $_POST['period_days'] ) ? absint( wp_unslash( $_POST['period_days'] ) ) : 90
		);

		$payload = array(
			'period_days' => $period_days,
			'synced_at'   => (string) get_option( 'flowukor_last_synced_at', '' ),
			'disclaimer'  => flowukor_disclaimer(),
			'geo_error'   => '',
		);

		$stats = $this->aggregator->get_district_stats( $period_days );
		if ( empty( $stats ) ) {
			$payload['districts'] = array();
			wp_send_json_success( $payload );
		}

		$codes    = wp_list_pluck( $stats, 'outward_district' );
		$enriched = $this->api_client->enrich_districts( $codes );
		$geo_map  = array();

		if ( is_wp_error( $enriched ) ) {
			// The table below does not need coordinates, so only the map bubbles are affected.
			$payload['geo_error'] = $enriched->get_error_message();
		}

		if ( ! is_wp_error( $enriched ) && isset( $enriched['districts'] ) && is_array( $enriched['districts'] ) ) {
			foreach ( $enriched['districts'] as $item ) {
				if ( ! empty( $item['outward_district'] ) ) {
					$geo_map[ strtoupper( (string) $item['outward_district'] ) ] = $item;
				}
			}
		}

		$merged = array();
		foreach ( $stats as $row ) {
			$code     = $row['outward_district'];
			$meta     = isset( $geo_map[ $code ] ) ? $geo_map[ $code ] : array();
			$merged[] = array(
				'outward_district' => $code,
				'town_label'       => isset( $meta['town_label'] ) ? sanitize_text_field( (string) $meta['town_label'] ) : $code,
				'lat'              => isset( $meta['lat'] ) ? (float) $meta['lat'] : null,
				'lon'              => isset( $meta['lon'] ) ? (float) $meta['lon'] : null,
				'segment_label'    => isset( $meta['segment_label'] ) ? sanitize_text_field( (string) $meta['segment_label'] ) : '',
				'order_count'      => $row['order_count'],
				'revenue_gbp'      => $row['revenue_gbp'],
				'unique_customers' => $row['unique_customers'],
				'aov_gbp'          => $row['order_count'] > 0 ? round( $row['revenue_gbp'] / $row['order_count'], 2 ) : 0.0,
			);
		}

		$payload['districts'] = $merged;
		wp_send_json_success( $payload );
	}

	/**
	 * Fetch ONS Census 2021 lookalike postcodes for stored district stats.
	 */
	public function handle_get_lookalike() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		$this->verify_permissions();

		$stats = $this->aggregator->get_district_stats( 365 );
		if ( empty( $stats ) ) {
			$stats = $this->aggregator->get_district_stats( 90 );
		}

		if ( empty( $stats ) ) {
			wp_send_json_error(
				array( 'message' => $this->no_data_message() ),
				400
			);
		}

		$res = $this->api_client->get_lookalike( $stats );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 502 );
		}

		$res['disclaimer'] = flowukor_disclaimer();
		wp_send_json_success( $res );
	}

	/**
	 * Save a new ad postcode campaign for lift tracking.
	 */
	public function handle_save_campaign() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		$this->verify_permissions();

		global $wpdb;

		$name      = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$channel   = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : 'meta';
		$postcodes = isset( $_POST['postcodes'] ) ? sanitize_text_field( wp_unslash( $_POST['postcodes'] ) ) : '';

		if ( '' === $name || '' === $postcodes ) {
			wp_send_json_error( array( 'message' => __( 'Campaign name and postcodes are required.', 'flowatlas-uk-order-map' ) ), 400 );
		}

		$channel  = in_array( $channel, array( 'meta', 'google' ), true ) ? $channel : 'meta';
		$raw_list = array_filter( array_map( 'trim', explode( ',', $postcodes ) ) );
		$clean    = array();
		foreach ( $raw_list as $code ) {
			$district = Flowukor_Uk_Postcode::extract_outward_district( $code );
			if ( null !== $district ) {
				$clean[] = $district;
			}
		}
		$clean = array_values( array_unique( $clean ) );

		if ( empty( $clean ) ) {
			wp_send_json_error( array( 'message' => __( 'No valid UK postcode districts provided.', 'flowatlas-uk-order-map' ) ), 400 );
		}

		$table = $wpdb->prefix . 'flowukor_campaigns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->insert(
			$table,
			array(
				'name'             => mb_substr( $name, 0, 120 ),
				'channel'          => $channel,
				'postcodes_json'   => wp_json_encode( $clean ),
				'baseline_orders'  => 0,
				'baseline_rev_gbp' => 0.00,
				'started_at'       => current_time( 'mysql', true ),
				'status'           => 'active',
			),
			array( '%s', '%s', '%s', '%d', '%f', '%s', '%s' )
		);

		if ( false === $inserted ) {
			wp_send_json_error(
				array( 'message' => __( 'The campaign could not be saved. Please try again.', 'flowatlas-uk-order-map' ) ),
				500
			);
		}

		wp_send_json_success(
			array(
				'id'        => (int) $wpdb->insert_id,
				'name'      => $name,
				'channel'   => $channel,
				'postcodes' => $clean,
			)
		);
	}

	/**
	 * List saved ad postcode campaigns.
	 */
	public function handle_get_campaigns() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		$this->verify_permissions();

		global $wpdb;
		$table = $wpdb->prefix . 'flowukor_campaigns';

		// A table name cannot be a placeholder; it is built from this install's own prefix.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name cannot be a placeholder; this reads the plugin's own table.
		$rows = $wpdb->get_results( "SELECT id, name, channel, postcodes_json, started_at, status FROM {$table} ORDER BY id DESC LIMIT 50", ARRAY_A );
		wp_send_json_success( array( 'campaigns' => is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * Fetch Pop-up store recommendations.
	 */
	public function handle_get_popup_recommend() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		$this->verify_permissions();

		$business_type = isset( $_POST['business_type'] ) ? sanitize_key( wp_unslash( $_POST['business_type'] ) ) : 'retail';
		$stats         = $this->aggregator->get_district_stats( 90 );

		if ( empty( $stats ) ) {
			wp_send_json_error(
				array( 'message' => $this->no_data_message() ),
				400
			);
		}

		$this->validate_business_type( $business_type );

		$res = $this->api_client->get_popup_recommendations( $stats, $business_type );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 502 );
		}

		$res['disclaimer'] = flowukor_disclaimer();
		wp_send_json_success( $res );
	}

	/**
	 * Evaluate a single UK postcode manually.
	 */
	public function handle_check_popup_postcode() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		$this->verify_permissions();

		$raw_postcode  = isset( $_POST['postcode'] ) ? sanitize_text_field( wp_unslash( $_POST['postcode'] ) ) : '';
		$business_type = isset( $_POST['business_type'] ) ? sanitize_key( wp_unslash( $_POST['business_type'] ) ) : 'retail';

		$district = Flowukor_Uk_Postcode::extract_outward_district( $raw_postcode );
		if ( null === $district ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid UK postcode (e.g. SW1A 1AA, M1 1AE, BS8).', 'flowatlas-uk-order-map' ) ), 400 );
		}

		$this->validate_business_type( $business_type );

		$res = $this->api_client->check_popup_postcode( $raw_postcode, $business_type );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 502 );
		}

		$res['disclaimer'] = flowukor_disclaimer();
		wp_send_json_success( $res );
	}
}
