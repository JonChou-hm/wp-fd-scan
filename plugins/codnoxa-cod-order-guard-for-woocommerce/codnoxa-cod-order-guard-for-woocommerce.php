<?php
/**
 * Plugin Name:       Codnoxa – COD Fraud & Duplicate Order Guard for WooCommerce
 * Description:       Stop fake COD orders, rapid duplicate orders, and repeat non-delivery buyers with smart prepaid fallback, local risk scoring, and HPOS support.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   11.3
 * Author:            Md Delwar Hossain
 * Author URI:        https://devhossain.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       codnoxa-cod-order-guard-for-woocommerce
 * Domain Path:       /languages
 *
 * @package CODFraudDuplicateOrderGuardForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CFDG_VERSION', '1.0.0' );
define( 'CFDG_PLUGIN_FILE', __FILE__ );
define( 'CFDG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CFDG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CFDG_SETTINGS_KEY', 'cfdg_settings' );
define( 'CFDG_LOGS_KEY', 'cfdg_logs' );
define( 'CFDG_PHONE_INDEX_KEY', 'cfdg_phone_index' );

/**
 * Main plugin bootstrap and shared data helper class.
 *
 * @since 1.0.0
 */
final class CFDG_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @since 1.0.0
	 * @var CFDG_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Checkout guard handler.
	 *
	 * @since 1.0.0
	 * @var CFDG_Checkout|null
	 */
	public $checkout = null;

	/**
	 * Order table and metabox handler.
	 *
	 * @since 1.0.0
	 * @var CFDG_Orders|null
	 */
	public $orders = null;

	/**
	 * Admin settings handler.
	 *
	 * @since 1.0.0
	 * @var CFDG_Admin|null
	 */
	public $admin = null;

	/**
	 * Cached plugin settings for the current request.
	 *
	 * @since 1.0.0
	 * @var array<string, mixed>|null
	 */
	private static $settings_cache = null;

	/**
	 * Return the singleton plugin instance.
	 *
	 * @since 1.0.0
	 * @return CFDG_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor. Registers core hooks.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		add_action( 'before_woocommerce_init', array( $this, 'declare_hpos_compatibility' ) );
		add_action( 'plugins_loaded', array( $this, 'init' ), 20 );
		add_action( 'init', array( $this, 'ensure_scheduled_events' ) );
		add_action( 'cfdg_daily_log_cleanup', array( __CLASS__, 'prune_expired_logs' ) );
		register_deactivation_hook( CFDG_PLUGIN_FILE, array( __CLASS__, 'deactivate' ) );
	}

	/**
	 * Ensure daily log retention cleanup cron event is scheduled.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function ensure_scheduled_events() {
		if ( ! wp_next_scheduled( 'cfdg_daily_log_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'cfdg_daily_log_cleanup' );
		}
	}

	/**
	 * Clean up scheduled events on plugin deactivation.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'cfdg_daily_log_cleanup' );
	}

	/**
	 * Declare compatibility with WooCommerce HPOS and Cart/Checkout Blocks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function declare_hpos_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				CFDG_PLUGIN_FILE,
				true
			);
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'cart_checkout_blocks',
				CFDG_PLUGIN_FILE,
				true
			);
		}
	}

	/**
	 * Initialize plugin modules once plugins are loaded.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return;
		}

		require_once CFDG_PLUGIN_DIR . 'includes/class-cfdg-risk-engine.php';
		require_once CFDG_PLUGIN_DIR . 'includes/class-cfdg-checkout.php';
		require_once CFDG_PLUGIN_DIR . 'includes/class-cfdg-orders.php';
		require_once CFDG_PLUGIN_DIR . 'includes/class-cfdg-admin.php';

		$this->checkout = new CFDG_Checkout();
		$this->orders   = new CFDG_Orders();
		$this->admin    = new CFDG_Admin();
	}

	/**
	 * Display admin dashboard notice when WooCommerce is missing or inactive.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function woocommerce_missing_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) ) {
			return;
		}

		$woo_plugin_file = 'woocommerce/woocommerce.php';
		$is_installed    = file_exists( WP_PLUGIN_DIR . '/' . $woo_plugin_file );
		$action_html     = '';

		if ( $is_installed ) {
			$activate_url = wp_nonce_url(
				self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $woo_plugin_file ) ),
				'activate-plugin_' . $woo_plugin_file
			);
			$action_html  = sprintf(
				' <a class="button button-primary" href="%1$s">%2$s</a>',
				esc_url( $activate_url ),
				esc_html__( 'Activate WooCommerce', 'codnoxa-cod-order-guard-for-woocommerce' )
			);
		} elseif ( current_user_can( 'install_plugins' ) ) {
			$install_url = wp_nonce_url(
				self_admin_url( 'update.php?action=install-plugin&plugin=woocommerce' ),
				'install-plugin_woocommerce'
			);
			$action_html = sprintf(
				' <a class="button button-primary" href="%1$s">%2$s</a>',
				esc_url( $install_url ),
				esc_html__( 'Install WooCommerce', 'codnoxa-cod-order-guard-for-woocommerce' )
			);
		}

		printf(
			'<div class="notice notice-error is-dismissible"><p><strong>%1$s</strong> %2$s%3$s</p></div>',
			esc_html__( 'Codnoxa – COD Fraud & Duplicate Order Guard for WooCommerce:', 'codnoxa-cod-order-guard-for-woocommerce' ),
			esc_html__( 'This plugin requires WooCommerce to be installed and active.', 'codnoxa-cod-order-guard-for-woocommerce' ),
			wp_kses(
				$action_html,
				array(
					'a' => array(
						'class' => true,
						'href'  => true,
					),
				)
			)
		);
	}

	/**
	 * Return default plugin settings.
	 *
	 * @since 1.0.0
	 * @return array<string, mixed>
	 */
	public static function get_default_settings() {
		return array(
			// Duplicate Order Cooldown Guard.
			'enable_cooldown'      => 1,
			'cooldown_minutes'     => 10,
			'cooldown_mode'        => 'strict',
			'cooldown_check_phone' => 1,
			'cooldown_check_email' => 1,
			'cooldown_check_ip'    => 1,
			'cooldown_message'     => __( 'A recent order was just placed with these details. Please wait a few minutes before placing another order.', 'codnoxa-cod-order-guard-for-woocommerce' ),

			// Smart RTO / Repeat-Cancelled COD Blocker.
			'enable_rto_guard'     => 1,
			'rto_threshold'        => 2,
			'rto_statuses'         => array( 'cancelled', 'failed', 'refunded' ),
			'rto_action'           => 'restrict_cod',
			'rto_trust_completed'  => 3,
			'rto_cod_message'      => __( 'Cash on Delivery is unavailable for these billing details due to previous uncompleted orders. Please select an online payment method to complete your order.', 'codnoxa-cod-order-guard-for-woocommerce' ),
			'rto_block_message'    => __( 'We are unable to process this order right now due to previous uncompleted orders. Please contact store support for assistance.', 'codnoxa-cod-order-guard-for-woocommerce' ),

			// COD Order Amount Limits.
			'enable_cod_limits'    => 0,
			'cod_max_amount'       => 0,
			'cod_min_amount'       => 0,
			'cod_limit_message'    => __( 'Cash on Delivery is not available for this order total. Please select an online payment method.', 'codnoxa-cod-order-guard-for-woocommerce' ),

			// Blocklist & VIP Allowlist.
			'blocklist_entries'       => '',
			'blocklist_action'        => 'restrict_cod',
			'blocklist_message'       => __( 'Cash on Delivery is unavailable for these billing details. Please select another payment method or contact support.', 'codnoxa-cod-order-guard-for-woocommerce' ),
			'blocklist_block_message' => __( 'We are unable to process this order with these billing details. Please contact store support for assistance.', 'codnoxa-cod-order-guard-for-woocommerce' ),
			'allowlist_entries'       => '',

			// Order Risk Scoring & Activity Log Privacy.
			'enable_risk_scoring'  => 1,
			'high_value_threshold' => 500,
			'enable_activity_log'  => 1,
			'log_retention_days'   => 30,
			'anonymize_log_ip'     => 1,
			'mask_log_pii'         => 1,
		);
	}

	/**
	 * Retrieve merged plugin settings.
	 *
	 * @since 1.0.0
	 * @param bool $force_refresh Whether to bypass request cache.
	 * @return array<string, mixed>
	 */
	public static function get_settings( $force_refresh = false ) {
		if ( null !== self::$settings_cache && ! $force_refresh ) {
			return self::$settings_cache;
		}

		$saved = get_option( CFDG_SETTINGS_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$settings = wp_parse_args( $saved, self::get_default_settings() );

		if ( ! is_array( $settings['rto_statuses'] ) || empty( $settings['rto_statuses'] ) ) {
			$settings['rto_statuses'] = array( 'cancelled', 'failed', 'refunded' );
		}

		self::$settings_cache = $settings;

		return self::$settings_cache;
	}

	/**
	 * Save plugin settings and refresh request cache.
	 *
	 * @since 1.0.0
	 * @param array<string, mixed> $settings Sanitized settings array.
	 * @return bool
	 */
	public static function save_settings( $settings ) {
		$merged               = wp_parse_args( $settings, self::get_default_settings() );
		self::$settings_cache = $merged;

		return update_option( CFDG_SETTINGS_KEY, $merged, false );
	}

	/**
	 * Normalize a phone number into a canonical digit string for reliable matching.
	 *
	 * Strips formatting characters and compares the trailing 10 digits when available
	 * so local and international variants (e.g. 01712-345678 and +8801712345678) match.
	 *
	 * @since 1.0.0
	 * @param string $phone Raw phone string.
	 * @return string Normalized phone key or empty string when too short.
	 */
	public static function normalize_phone( $phone ) {
		$digits = preg_replace( '/\D+/', '', (string) $phone );
		if ( ! is_string( $digits ) || strlen( $digits ) < 6 ) {
			return '';
		}

		if ( strlen( $digits ) > 10 ) {
			return substr( $digits, -10 );
		}

		return $digits;
	}

	/**
	 * Normalize an email address for comparison.
	 *
	 * @since 1.0.0
	 * @param string $email Raw email address.
	 * @return string Lowercase sanitized email or empty string.
	 */
	public static function normalize_email( $email ) {
		$clean = sanitize_email( trim( (string) $email ) );
		return '' !== $clean ? strtolower( $clean ) : '';
	}

	/**
	 * Normalize and validate an IP address.
	 *
	 * @since 1.0.0
	 * @param string $ip Raw IP address string.
	 * @return string Valid IP address or empty string.
	 */
	public static function normalize_ip( $ip ) {
		$ip = trim( (string) $ip );
		if ( '' === $ip ) {
			return '';
		}

		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? strtolower( $ip ) : '';
	}

	/**
	 * Retrieve the current visitor IP address safely via WooCommerce Geolocation.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public static function get_client_ip() {
		if ( class_exists( 'WC_Geolocation' ) ) {
			$ip = WC_Geolocation::get_ip_address();
			return self::normalize_ip( (string) $ip );
		}

		return '';
	}

	/**
	 * Mask a phone number for privacy-conscious activity logs.
	 *
	 * @since 1.0.0
	 * @param string $phone Raw phone string.
	 * @return string
	 */
	public static function mask_phone( $phone ) {
		$phone = trim( (string) $phone );
		$len   = strlen( $phone );

		if ( $len <= 4 ) {
			return $phone;
		}

		return substr( $phone, 0, 3 ) . str_repeat( '*', max( 2, $len - 6 ) ) . substr( $phone, -3 );
	}

	/**
	 * Mask an email address for privacy-conscious activity logs.
	 *
	 * @since 1.0.0
	 * @param string $email Raw email address.
	 * @return string
	 */
	public static function mask_email( $email ) {
		$email = trim( (string) $email );
		if ( '' === $email || false === strpos( $email, '@' ) ) {
			return $email;
		}

		list( $local, $domain ) = explode( '@', $email, 2 );
		$visible                = strlen( $local ) > 2 ? substr( $local, 0, 2 ) : substr( $local, 0, 1 );

		return $visible . '***@' . $domain;
	}

	/**
	 * Prune activity log entries older than the configured retention period.
	 *
	 * @since 1.0.0
	 * @return array<int, array<string, mixed>> Remaining log entries.
	 */
	public static function prune_expired_logs() {
		$logs = get_option( CFDG_LOGS_KEY, array() );
		if ( ! is_array( $logs ) ) {
			return array();
		}

		$settings       = self::get_settings();
		$retention_days = isset( $settings['log_retention_days'] ) ? absint( $settings['log_retention_days'] ) : 30;

		if ( $retention_days > 0 && ! empty( $logs ) ) {
			$cutoff = time() - ( $retention_days * DAY_IN_SECONDS );
			$pruned = array();

			foreach ( $logs as $entry ) {
				$entry_time = isset( $entry['time'] ) ? absint( $entry['time'] ) : 0;
				if ( 0 === $entry_time || $entry_time >= $cutoff ) {
					$pruned[] = $entry;
				}
			}

			if ( count( $pruned ) !== count( $logs ) ) {
				update_option( CFDG_LOGS_KEY, $pruned, false );
				return $pruned;
			}
		}

		return $logs;
	}

	/**
	 * Retrieve stored blocked/restricted attempt logs, pruning entries past retention.
	 *
	 * @since 1.0.0
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_logs() {
		return self::prune_expired_logs();
	}

	/**
	 * Persist the activity log array directly.
	 *
	 * @since 1.0.0
	 * @param array<int, array<string, mixed>> $logs Sanitized log entries.
	 * @return bool
	 */
	public static function save_logs( $logs ) {
		return update_option( CFDG_LOGS_KEY, array_values( (array) $logs ), false );
	}

	/**
	 * Record a blocked or restricted checkout attempt (capped at 100 entries).
	 *
	 * @since 1.0.0
	 * @param array<string, mixed> $entry Log entry details.
	 * @return void
	 */
	public static function add_log_entry( $entry ) {
		$settings = self::get_settings();
		if ( empty( $settings['enable_activity_log'] ) ) {
			return;
		}

		$mask_pii     = ! empty( $settings['mask_log_pii'] );
		$anonymize_ip = ! empty( $settings['anonymize_log_ip'] );

		$raw_phone  = isset( $entry['phone'] ) ? sanitize_text_field( (string) $entry['phone'] ) : '';
		$raw_email  = isset( $entry['email'] ) ? sanitize_email( (string) $entry['email'] ) : '';
		$norm_email = self::normalize_email( $raw_email );
		$raw_ip     = isset( $entry['ip'] ) ? self::normalize_ip( (string) $entry['ip'] ) : '';

		if ( $anonymize_ip && '' !== $raw_ip && function_exists( 'wp_privacy_anonymize_ip' ) ) {
			$raw_ip = (string) wp_privacy_anonymize_ip( $raw_ip );
		}

		$record = array(
			'time'       => time(),
			'rule'       => isset( $entry['rule'] ) ? sanitize_key( (string) $entry['rule'] ) : 'unknown',
			'action'     => isset( $entry['action'] ) ? sanitize_key( (string) $entry['action'] ) : 'blocked',
			'phone'      => $mask_pii ? self::mask_phone( $raw_phone ) : $raw_phone,
			'email'      => $mask_pii ? self::mask_email( $raw_email ) : $raw_email,
			'email_hash' => '' !== $norm_email ? hash( 'sha256', $norm_email ) : '',
			'ip'         => $raw_ip,
			'cart_total' => isset( $entry['cart_total'] ) ? round( (float) $entry['cart_total'], 2 ) : 0.0,
			'reason'     => isset( $entry['reason'] ) ? sanitize_text_field( (string) $entry['reason'] ) : '',
		);

		$logs = self::get_logs();
		array_unshift( $logs, $record );

		if ( count( $logs ) > 100 ) {
			$logs = array_slice( $logs, 0, 100 );
		}

		self::save_logs( $logs );
	}

	/**
	 * Clear all stored activity logs.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	public static function clear_logs() {
		return self::save_logs( array() );
	}

	/**
	 * Return a privacy-safe SHA-256 hash prefix for a normalized phone number.
	 *
	 * @since 1.0.0
	 * @param string $phone Raw phone string.
	 * @return string 24-character hex hash or empty string.
	 */
	public static function get_phone_hash( $phone ) {
		$norm = self::normalize_phone( $phone );
		if ( '' === $norm ) {
			return '';
		}

		return substr( hash( 'sha256', 'cfdg_phone_' . $norm ), 0, 24 );
	}

	/**
	 * Record an order ID in the local hashed normalized-phone index for accurate RTO lookups.
	 *
	 * Stores only non-reversible phone hashes mapped to order IDs (capped to keep storage small).
	 *
	 * @since 1.0.0
	 * @param WC_Order $order WooCommerce order object.
	 * @return void
	 */
	public static function index_order_phone( $order ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		$order_id = absint( $order->get_id() );
		if ( $order_id <= 0 ) {
			return;
		}

		$phone_hash = self::get_phone_hash( (string) $order->get_billing_phone() );
		if ( '' === $phone_hash ) {
			return;
		}

		$index = get_option( CFDG_PHONE_INDEX_KEY, array() );
		if ( ! is_array( $index ) ) {
			$index = array();
		}

		$ids = isset( $index[ $phone_hash ] ) && is_array( $index[ $phone_hash ] )
			? array_map( 'absint', $index[ $phone_hash ] )
			: array();

		if ( ! in_array( $order_id, $ids, true ) ) {
			array_unshift( $ids, $order_id );
		}

		if ( count( $ids ) > 50 ) {
			$ids = array_slice( $ids, 0, 50 );
		}

		// Move recently updated hash to the end (LRU eviction beyond 5,000 unique phones).
		unset( $index[ $phone_hash ] );
		$index[ $phone_hash ] = $ids;

		if ( count( $index ) > 5000 ) {
			$index = array_slice( $index, -5000, null, true );
		}

		update_option( CFDG_PHONE_INDEX_KEY, $index, false );
	}

	/**
	 * Backfill recent historical orders into the local hashed normalized-phone index.
	 *
	 * Processes orders in small paged batches for memory safety and writes the option once.
	 *
	 * @since 1.0.0
	 * @param int $max_orders Maximum number of recent orders to scan.
	 * @return int Number of orders indexed with a valid billing phone.
	 */
	public static function rebuild_phone_index( $max_orders = 500 ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}

		$index = get_option( CFDG_PHONE_INDEX_KEY, array() );
		if ( ! is_array( $index ) ) {
			$index = array();
		}

		$limit_total = max( 1, min( 2000, absint( $max_orders ) ) );
		$batch_size  = 100;
		$max_pages   = (int) ceil( $limit_total / $batch_size );
		$indexed     = 0;

		for ( $page = 1; $page <= $max_pages; $page++ ) {
			$orders = wc_get_orders(
				array(
					'type'    => 'shop_order',
					'limit'   => $batch_size,
					'page'    => $page,
					'orderby' => 'date',
					'order'   => 'DESC',
				)
			);

			if ( ! is_array( $orders ) || empty( $orders ) ) {
				break;
			}

			foreach ( $orders as $order ) {
				if ( ! is_a( $order, 'WC_Order' ) || 'auto-draft' === $order->get_status() ) {
					continue;
				}

				$phone_hash = self::get_phone_hash( (string) $order->get_billing_phone() );
				if ( '' === $phone_hash ) {
					continue;
				}

				$order_id = absint( $order->get_id() );
				$ids      = isset( $index[ $phone_hash ] ) && is_array( $index[ $phone_hash ] )
					? array_map( 'absint', $index[ $phone_hash ] )
					: array();

				if ( ! in_array( $order_id, $ids, true ) ) {
					$ids[] = $order_id;
				}

				if ( count( $ids ) > 50 ) {
					$ids = array_slice( $ids, 0, 50 );
				}

				unset( $index[ $phone_hash ] );
				$index[ $phone_hash ] = $ids;
				++$indexed;
			}

			if ( count( $orders ) < $batch_size ) {
				break;
			}
		}

		if ( count( $index ) > 5000 ) {
			$index = array_slice( $index, -5000, null, true );
		}

		update_option( CFDG_PHONE_INDEX_KEY, $index, false );

		return $indexed;
	}

	/**
	 * Return the number of unique phone hashes currently stored in the phone index.
	 *
	 * @since 1.0.0
	 * @return int
	 */
	public static function get_phone_index_count() {
		$index = get_option( CFDG_PHONE_INDEX_KEY, array() );
		return is_array( $index ) ? count( $index ) : 0;
	}

	/**
	 * Retrieve indexed order IDs matching a normalized phone number.
	 *
	 * @since 1.0.0
	 * @param string $phone Raw phone string.
	 * @return array<int, int>
	 */
	public static function get_indexed_order_ids_for_phone( $phone ) {
		$phone_hash = self::get_phone_hash( $phone );
		if ( '' === $phone_hash ) {
			return array();
		}

		$index = get_option( CFDG_PHONE_INDEX_KEY, array() );
		if ( ! is_array( $index ) || empty( $index[ $phone_hash ] ) || ! is_array( $index[ $phone_hash ] ) ) {
			return array();
		}

		return array_values( array_filter( array_map( 'absint', $index[ $phone_hash ] ) ) );
	}

	/**
	 * Parse a newline-separated list of blocklist/allowlist entries into clean unique values.
	 *
	 * @since 1.0.0
	 * @param string $raw_text Raw textarea string.
	 * @return array<int, string>
	 */
	public static function parse_list_lines( $raw_text ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $raw_text );
		if ( ! is_array( $lines ) ) {
			return array();
		}

		$clean = array();
		foreach ( $lines as $line ) {
			$value = trim( sanitize_text_field( $line ) );
			if ( '' !== $value ) {
				$clean[ strtolower( $value ) ] = $value;
			}
		}

		return array_values( $clean );
	}

	/**
	 * Append entries to a list option while avoiding duplicates.
	 *
	 * @since 1.0.0
	 * @param string             $existing_text Existing newline-separated list.
	 * @param array<int, string> $new_entries   Values to add.
	 * @return string
	 */
	public static function append_to_list( $existing_text, $new_entries ) {
		$current = self::parse_list_lines( $existing_text );
		$indexed = array();

		foreach ( $current as $item ) {
			$indexed[ strtolower( $item ) ] = $item;
		}

		foreach ( $new_entries as $entry ) {
			$value = trim( sanitize_text_field( (string) $entry ) );
			if ( '' !== $value ) {
				$indexed[ strtolower( $value ) ] = $value;
			}
		}

		return implode( "\n", array_values( $indexed ) );
	}

	/**
	 * Remove matching phone/email/IP entries from a list option.
	 *
	 * @since 1.0.0
	 * @param string             $existing_text Existing newline-separated list.
	 * @param array<int, string> $targets       Values to remove.
	 * @return string
	 */
	public static function remove_from_list( $existing_text, $targets ) {
		$current           = self::parse_list_lines( $existing_text );
		$normalized_phones = array();
		$normalized_exact  = array();

		foreach ( $targets as $target ) {
			$val = trim( (string) $target );
			if ( '' === $val ) {
				continue;
			}
			$normalized_exact[] = strtolower( $val );
			$phone_key          = self::normalize_phone( $val );
			if ( '' !== $phone_key ) {
				$normalized_phones[] = $phone_key;
			}
		}

		$kept = array();
		foreach ( $current as $item ) {
			$lower = strtolower( $item );
			if ( in_array( $lower, $normalized_exact, true ) ) {
				continue;
			}

			$item_phone = self::normalize_phone( $item );
			if ( '' !== $item_phone && in_array( $item_phone, $normalized_phones, true ) ) {
				continue;
			}

			$kept[] = $item;
		}

		return implode( "\n", $kept );
	}
}

/**
 * Return the main plugin instance.
 *
 * @since 1.0.0
 * @return CFDG_Plugin
 */
function cfdg_plugin() {
	return CFDG_Plugin::instance();
}

cfdg_plugin();
