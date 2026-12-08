<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/conversion/class-neuroon-click-attribution-codec.php';
require_once __DIR__ . '/conversion/class-neuroon-conversion-metrics.php';
require_once __DIR__ . '/conversion/class-neuroon-conversion-logger.php';
require_once __DIR__ . '/conversion/class-neuroon-conversion-order-state.php';
require_once __DIR__ . '/conversion/class-neuroon-conversion-signal-store.php';
require_once __DIR__ . '/conversion/class-neuroon-conversion-consent.php';
require_once __DIR__ . '/conversion/class-neuroon-conversion-builder.php';
require_once __DIR__ . '/conversion/class-neuroon-conversion-api-client.php';
require_once __DIR__ . '/conversion/class-neuroon-conversion-retry-queue.php';
require_once __DIR__ . '/conversion/class-neuroon-conversion-debug-controller.php';
require_once __DIR__ . '/conversion/class-neuroon-conversion-session-channel.php';
require_once __DIR__ . '/conversion/class-neuroon-conversion-signal-resolver.php';
require_once __DIR__ . '/conversion/class-neuroon-conversion-checkout-field-channel.php';
require_once __DIR__ . '/conversion/class-neuroon-conversion-store-api-channel.php';
require_once __DIR__ . '/widget/class-neuroon-widget-config.php';

class Neuroon_Conversion_Tracking {

	const COOKIE_NAME              = 'neuroon_clicks';
	const OPTION_LOG               = 'neuroon_conversion_log';
	const OPTION_FAILED            = 'neuroon_failed_conversions';
	const RETRY_HOOK               = 'neuroon_retry_conversion';
	const REPLAY_HOOK              = 'neuroon_replay_failed_conversions';
	const MAX_ATTEMPTS             = 5;
	const RETRY_DELAYS             = array( 300, 900, 3600, 14400, 43200 );
	const REPLAY_MAX_PER_RUN       = 25;
	const PRUNE_DAYS               = 14;
	const LOG_MAX_ENTRIES          = 100;
	const FAILED_MAX_DAYS          = 180;
	const MAX_COOKIE_SIZE          = Neuroon_Click_Attribution_Codec::MAX_RAW_BYTES;
	const MAX_RATE_LIMITED_RETRIES = 10;

	private static $initialized = false;

	public static function is_tracking_enabled() {
		return (bool) get_option( 'neuroon_tracking_consent', false );
	}

	public static function is_visitor_request() {
		if ( wp_doing_cron() ) {
			return false;
		}
		return ! is_admin() || wp_doing_ajax();
	}

	public static function filter_visitor_consent( $allowed ) {
		if ( ! $allowed || ! self::is_visitor_request() ) {
			return $allowed;
		}
		return Neuroon_Widget_Config::is_visitor_tracking_allowed();
	}

	public static function filter_order_consent( $allowed, $order_id ) {
		if ( ! $allowed ) {
			return false;
		}

		$snapshot = Neuroon_Conversion_Consent::allows_for_order( $order_id );
		if ( false === $snapshot ) {
			return false;
		}

		return self::resolve_order_consent( $allowed, $snapshot );
	}

	private static function resolve_order_consent( $allowed, $snapshot ) {
		if ( Neuroon_Conversion_Consent::buyer_is_present() || ( null === $snapshot && self::is_visitor_request() ) ) {
			return Neuroon_Widget_Config::is_visitor_tracking_allowed();
		}

		return null === $snapshot ? $allowed : $snapshot;
	}

	public static function init() {
		if ( self::$initialized ) {
			return;
		}

		if ( ! self::is_tracking_enabled() ) {
			return;
		}

		add_filter( 'neuroon_conversion_session_channel', array( __CLASS__, 'filter_visitor_consent' ) );
		add_filter( 'neuroon_conversion_tracking_allowed', array( __CLASS__, 'filter_order_consent' ), 10, 2 );

		add_action( 'template_redirect', array( __CLASS__, 'maybe_clear_cookie' ) );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'track_conversion' ), 20 );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'track_conversion' ), 10, 1 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'track_conversion' ), 10, 1 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'track_conversion' ), 10, 1 );
		add_action( self::RETRY_HOOK, array( __CLASS__, 'handle_retry' ), 10, 3 );
		add_action( self::REPLAY_HOOK, array( __CLASS__, 'replay_failed_conversions' ) );
		if ( ! wp_next_scheduled( self::REPLAY_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::REPLAY_HOOK );
		}

		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'persist_clicks_to_order_meta' ), 10 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'persist_clicks_to_order_meta_from_order' ), 10 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'capture_session_snapshot' ), 10, 0 );

		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			add_action( 'admin_notices', array( __CLASS__, 'notice_cron_disabled' ) );
		}

		add_action( 'wp_ajax_neuroon_conversion_debug', array( __CLASS__, 'ajax_debug' ) );

		Neuroon_Conversion_Checkout_Field_Channel::init();
		Neuroon_Conversion_Store_Api_Channel::init();

		self::$initialized = true;
	}

	public static function track_conversion( $order_id ) {
		$order_id = absint( $order_id );
		if ( ! $order_id || ! apply_filters( 'neuroon_conversion_tracking_allowed', true, $order_id ) || Neuroon_Conversion_Order_State::is_tracked( $order_id ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		if ( ! Neuroon_Conversion_Builder::is_order_countable( $order ) ) {
			self::defer_uncountable_order( $order_id, $order );
			return;
		}

		self::track_countable_order( $order_id, $order );
	}

	private static function defer_uncountable_order( $order_id, $order ) {
		Neuroon_Conversion_Logger::debug( 'Order not countable yet, deferring', array( 'order_id' => $order_id, 'status' => $order->get_status() ) );
		if ( apply_filters( 'neuroon_conversion_persist_on_defer', true ) ) {
			Neuroon_Conversion_Signal_Store::persist_clicks_to_order_meta( $order_id );
		}
	}

	private static function track_countable_order( $order_id, $order ) {
		if ( ! Neuroon_Conversion_Order_State::claim_lock( $order_id ) ) {
			return;
		}

		Neuroon_Conversion_Metrics::increment( 'orders_countable_seen' );

		$resolved = Neuroon_Conversion_Signal_Resolver::resolve( $order_id );
		$clicks   = $resolved['clicks'];
		Neuroon_Conversion_Logger::debug( 'track_conversion entry', array( 'order_id' => $order_id, 'clicks_count' => count( $clicks ) ) );
		if ( empty( $clicks ) ) {
			Neuroon_Conversion_Logger::log( 'No cookie', array( 'order_id' => $order_id ), 'warning' );
			Neuroon_Conversion_Metrics::increment( 'orders_no_signal' );
			Neuroon_Conversion_Order_State::release_lock( $order_id );
			return;
		}

		if ( $order->get_meta( '_neuroon_clicks_raw' ) ) {
			$order->delete_meta_data( '_neuroon_clicks_raw' );
			$order->save();
		}

		$conversions = Neuroon_Conversion_Builder::build( $order, $clicks );
		if ( empty( $conversions ) ) {
			Neuroon_Conversion_Logger::log( 'No matching items', array( 'order_id' => $order_id ), 'warning' );
			Neuroon_Conversion_Metrics::increment( 'orders_no_match' );
			Neuroon_Conversion_Order_State::release_lock( $order_id );
			return;
		}

		$outcome = Neuroon_Conversion_Api_Client::send( $order, $conversions );

		if ( null !== $outcome ) {
			Neuroon_Conversion_Logger::log( 'Tracked', array( 'order_id' => $order_id, 'count' => count( $conversions ) ) );
			$attributed = Neuroon_Conversion_Order_State::record_delivery( $order, $conversions, $outcome, 'live' );
			if ( $attributed && $resolved['source'] ) {
				Neuroon_Conversion_Metrics::increment( 'signal_source_' . $resolved['source'] );
			}
		} else {
			Neuroon_Conversion_Retry_Queue::schedule( $order_id, $conversions, 1 );
			Neuroon_Conversion_Order_State::release_lock( $order_id );
		}
	}

	public static function track_conversion_from_order( $order ) {
		if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
			return;
		}
		self::track_conversion( $order->get_id() );
	}

	public static function maybe_clear_cookie() {
		Neuroon_Conversion_Signal_Store::maybe_clear_cookie();
	}

	public static function persist_clicks_to_order_meta( $order_id ) {
		Neuroon_Conversion_Signal_Store::persist_clicks_to_order_meta( $order_id );
	}

	public static function persist_clicks_to_order_meta_from_order( $order ) {
		Neuroon_Conversion_Signal_Store::persist_clicks_to_order_meta_from_order( $order );
	}

	public static function capture_session_snapshot() {
		Neuroon_Conversion_Session_Channel::snapshot_from_cookie();
	}

	public static function handle_retry( $order_id, $conversions, $attempt ) {
		Neuroon_Conversion_Retry_Queue::handle_retry( $order_id, $conversions, $attempt );
	}

	public static function replay_failed_conversions() {
		Neuroon_Conversion_Retry_Queue::replay_failed();
	}

	public static function sanitize_cookie_clicks( $raw ) {
		return Neuroon_Click_Attribution_Codec::decode( $raw );
	}

	public static function ajax_debug() {
		Neuroon_Conversion_Debug_Controller::ajax_debug();
	}

	public static function notice_cron_disabled() {
		Neuroon_Conversion_Debug_Controller::notice_cron_disabled();
	}
}
