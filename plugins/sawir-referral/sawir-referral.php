<?php
/**
 * Plugin Name: Sawir Referral – Refer a Friend for WooCommerce
 * Plugin URI:  https://wordpress.org/plugins/sawir-referral/
 * Description: Give-and-get referral program built on WooCommerce coupons. Customers share a personal code or link (WhatsApp-first); friends get a discount, advocates earn a reward coupon after the order clears.
 * Version:     1.1.0
 * Author:      Ricardo Sawir, Sawir Studio LLC
 * Author URI:  https://sawirstudio.com
 * Developer:   Ricardo Sawir
 * Developer URI: https://x.com/RicardoSawir
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 11.2
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sawir-referral
 *
 * @package SawirReferral
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SWRF_VERSION', '1.1.0' );
define( 'SWRF_FILE', __FILE__ );
define( 'SWRF_SETTINGS_OPTION', 'swrf_settings' );

/**
 * Main plugin class.
 *
 * Model: every referral is one row in the events table, keyed uniquely by order.
 *
 *   (trigger status) → held ──release──▶ releasing ──▶ approved ──full/threshold refund──▶ reversed | flagged
 *                       │                   │
 *                       └──void order──▶ reversed ◀──void order (in-flight release aborts)
 *
 * Every status change is a compare-and-swap on the row (see transition()), so two
 * processes racing on the same referral can never both issue a reward.
 */
final class Sawir_Referral_For_WooCommerce {

	const COOKIE   = 'swrf_ref';
	const ENDPOINT = 'referrals';
	const GROUP    = 'sawir-referral';
	const BATCH    = 100;

	/**
	 * Singleton instance.
	 *
	 * @var Sawir_Referral_For_WooCommerce|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Sawir_Referral_For_WooCommerce
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hook everything up.
	 */
	private function __construct() {
		add_action( 'before_woocommerce_init', array( $this, 'declare_wc_compatibility' ) );
		add_action( 'plugins_loaded', array( $this, 'maybe_boot' ) );
	}

	/**
	 * Activation: events table + account endpoint.
	 */
	public static function activate() {
		self::create_table();
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
		flush_rewrite_rules();
	}

	/**
	 * Create or upgrade the events table (dbDelta is idempotent).
	 *
	 * The UNIQUE order index is what makes recording a referral race-free: a second
	 * insert for the same order is ignored by the database, not by a PHP check.
	 */
	public static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = $wpdb->prefix . 'swrf_events';
		$charset_collate = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				advocate_id bigint(20) unsigned NOT NULL,
				order_id bigint(20) unsigned NOT NULL,
				coupon_code varchar(100) NOT NULL,
				friend_email varchar(190) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'held',
				reward_code varchar(100) NOT NULL DEFAULT '',
				note varchar(255) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				release_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY advocate_id (advocate_id),
				UNIQUE KEY order_unique (order_id)
			) {$charset_collate};"
		);

		update_option( 'swrf_db_version', SWRF_VERSION );
	}

	/**
	 * Run the schema after plugin updates or on sites where activation never fired.
	 * Runs on every boot (one autoloaded option read) because referrals are recorded
	 * from webhooks and cron, not only from wp-admin.
	 */
	public function maybe_upgrade_db() {
		if ( get_option( 'swrf_db_version' ) !== SWRF_VERSION ) {
			self::create_table();
		}
	}

	/**
	 * Deactivation: flush endpoint rules.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Declare HPOS and Checkout Blocks compatibility.
	 */
	public function declare_wc_compatibility() {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SWRF_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', SWRF_FILE, true );
		}
	}

	/**
	 * Boot only when WooCommerce is active.
	 */
	public function maybe_boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return;
		}

		$this->maybe_upgrade_db();

		add_action( 'init', array( $this, 'register_endpoint' ) );
		add_action( 'template_redirect', array( $this, 'capture_ref_link' ), 1 );
		add_action( 'woocommerce_add_to_cart', array( $this, 'apply_ref_coupon_from_cookie' ) );

		// Eligibility: early on the cart (best effort), authoritative at checkout (classic + blocks).
		add_filter( 'woocommerce_coupon_is_valid', array( $this, 'validate_referral_coupon' ), 10, 3 );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'gate_classic_checkout' ), 20, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'gate_block_checkout' ), 10, 1 );

		add_filter( 'woocommerce_account_menu_items', array( $this, 'account_menu_item' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( $this, 'render_account_page' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( $this, 'endpoint_title' ) );

		add_action( 'woocommerce_order_status_processing', array( $this, 'record_referral' ) );
		add_action( 'woocommerce_order_status_completed', array( $this, 'record_referral' ) );
		add_action( 'swrf_release_reward', array( $this, 'release_reward' ) );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'reverse_for_order' ) );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'reverse_for_order' ) );
		add_action( 'woocommerce_order_status_failed', array( $this, 'reverse_for_order' ) );
		add_action( 'woocommerce_order_refunded', array( $this, 'maybe_reverse_on_refund' ), 10, 2 );

		add_action( 'swrf_sync_codes', array( $this, 'sync_codes' ) );
		add_action( 'add_option_' . SWRF_SETTINGS_OPTION, array( $this, 'schedule_code_sync' ), 10, 0 );
		add_action( 'update_option_' . SWRF_SETTINGS_OPTION, array( $this, 'maybe_schedule_code_sync' ), 10, 2 );

		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'handle_admin_actions' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SWRF_FILE ), array( $this, 'settings_link' ) );
	}

	/**
	 * Admin notice when WooCommerce is missing.
	 */
	public function woocommerce_missing_notice() {
		echo '<div class="notice notice-error"><p>' .
			esc_html__( 'Sawir Referral requires WooCommerce to be installed and active.', 'sawir-referral' ) .
			'</p></div>';
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public function defaults() {
		return array(
			'discount_type'      => 'percent',
			'discount_amount'    => 10,
			'reward_amount'      => 10,
			'reward_trigger'     => 'completed',
			'hold_days'          => 14,
			'refund_threshold'   => 50,
			'reward_expiry_days' => 90,
			'usage_limit'        => 0,
			'per_friend_limit'   => 1,
			'new_customer_only'  => 1,
		);
	}

	/**
	 * Current settings merged over defaults.
	 *
	 * @return array
	 */
	public function settings() {
		return wp_parse_args( (array) get_option( SWRF_SETTINGS_OPTION, array() ), $this->defaults() );
	}

	/**
	 * Events table name.
	 *
	 * @return string
	 */
	private function table() {
		global $wpdb;
		return $wpdb->prefix . 'swrf_events';
	}

	/**
	 * Register the My Account endpoint.
	 */
	public function register_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	/* ---------------------------------------------------------------------
	 * Advocate codes
	 * ------------------------------------------------------------------- */

	/**
	 * Get (or lazily create) the advocate's personal coupon code.
	 *
	 * @param int $user_id User ID.
	 * @return string Coupon code, empty string on failure.
	 */
	public function get_advocate_code( $user_id ) {
		$user_id = (int) $user_id;
		$code    = get_user_meta( $user_id, '_swrf_code', true );

		if ( $code && wc_get_coupon_id_by_code( $code ) ) {
			return $code;
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return '';
		}

		$base = preg_replace( '/[^a-z0-9]/', '', strtolower( $user->user_login ) );
		$base = $base ? substr( $base, 0, 12 ) : 'friend';
		$code = 'ref-' . $base;
		while ( wc_get_coupon_id_by_code( $code ) ) {
			$code = 'ref-' . $base . '-' . strtolower( wp_generate_password( 4, false ) );
		}

		$coupon = new WC_Coupon();
		$coupon->set_code( $code );
		$this->apply_code_settings( $coupon, $this->settings() );
		/* translators: 1: user login, 2: user ID. */
		$coupon->set_description( sprintf( __( 'Referral code for %1$s (user #%2$d). Managed by Sawir Referral.', 'sawir-referral' ), $user->user_login, $user_id ) );
		$coupon->update_meta_data( '_swrf_advocate', $user_id );
		$coupon->save();

		update_user_meta( $user_id, '_swrf_code', $coupon->get_code() );

		return $coupon->get_code();
	}

	/**
	 * Shape an advocate coupon from the settings. Used at creation and when settings change,
	 * so every code always matches what the account page promises.
	 *
	 * @param WC_Coupon $coupon Advocate coupon.
	 * @param array     $s      Settings.
	 */
	private function apply_code_settings( WC_Coupon $coupon, array $s ) {
		$coupon->set_discount_type( 'fixed_cart' === $s['discount_type'] ? 'fixed_cart' : 'percent' );
		$coupon->set_amount( (float) $s['discount_amount'] );
		$coupon->set_individual_use( true );
		$coupon->set_usage_limit( max( 0, (int) $s['usage_limit'] ) );               // 0 = unlimited.
		$coupon->set_usage_limit_per_user( max( 0, (int) $s['per_friend_limit'] ) ); // 0 = unlimited.
	}

	/**
	 * Settings saved: resync existing codes only when a coupon-shaping value changed.
	 *
	 * @param mixed $old Previous value.
	 * @param mixed $new New value.
	 */
	public function maybe_schedule_code_sync( $old, $new ) {
		$keys = array( 'discount_type', 'discount_amount', 'usage_limit', 'per_friend_limit' );
		$old  = wp_parse_args( (array) $old, $this->defaults() );
		$new  = wp_parse_args( (array) $new, $this->defaults() );
		foreach ( $keys as $key ) {
			if ( (string) $old[ $key ] !== (string) $new[ $key ] ) {
				$this->schedule_code_sync();
				return;
			}
		}
	}

	/**
	 * Start (or restart) the background resync of all advocate codes.
	 */
	public function schedule_code_sync() {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_unschedule_all_actions( 'swrf_sync_codes' );
			as_enqueue_async_action( 'swrf_sync_codes', array( 0 ), self::GROUP );
			return;
		}
		$after = 0;
		do {
			$after = $this->sync_codes( $after );
		} while ( $after );
	}

	/**
	 * Resync one batch of advocate codes to the current settings, then queue the next.
	 *
	 * @param int $after_id Resume after this coupon ID.
	 * @return int Last coupon ID processed when more may remain, 0 when done.
	 */
	public function sync_codes( $after_id = 0 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.post_id FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = '_swrf_advocate' AND p.post_type = 'shop_coupon' AND pm.post_id > %d
				ORDER BY pm.post_id ASC LIMIT %d",
				(int) $after_id,
				self::BATCH
			)
		);

		$s = $this->settings();
		foreach ( $ids as $id ) {
			$coupon = new WC_Coupon( (int) $id );
			$this->apply_code_settings( $coupon, $s );
			$coupon->save();
		}

		if ( count( $ids ) < self::BATCH ) {
			return 0;
		}

		$last = (int) end( $ids );
		if ( function_exists( 'as_enqueue_async_action' ) && doing_action( 'swrf_sync_codes' ) ) {
			as_enqueue_async_action( 'swrf_sync_codes', array( $last ), self::GROUP );
		}
		return $last;
	}

	/* ---------------------------------------------------------------------
	 * Link capture + auto-apply (links are sugar over the coupon primitive)
	 * ------------------------------------------------------------------- */

	/**
	 * ?ref=CODE lands the code in a first-party cookie, then applies it if a cart exists.
	 */
	public function capture_ref_link() {
		if ( empty( $_GET['ref'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public inbound share link.
			return;
		}

		$code = wc_format_coupon_code( sanitize_text_field( wp_unslash( $_GET['ref'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $this->advocate_for_code( $code ) ) {
			return;
		}

		wc_setcookie( self::COOKIE, $code, time() + 30 * DAY_IN_SECONDS, is_ssl(), true );
		$_COOKIE[ self::COOKIE ] = $code;

		$this->apply_ref_coupon_from_cookie();
	}

	/**
	 * Apply the remembered code once the cart has contents.
	 *
	 * Silent on failure: this runs inside add-to-cart (including Store API requests from
	 * the Cart/Checkout blocks), and a queued error notice there would surface later as
	 * an unrelated checkout or payment error.
	 */
	public function apply_ref_coupon_from_cookie() {
		if ( empty( $_COOKIE[ self::COOKIE ] ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		$code = wc_format_coupon_code( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) );
		if ( ! $code || WC()->cart->is_empty() || WC()->cart->has_discount( $code ) ) {
			return;
		}

		$notices = function_exists( 'wc_get_notices' ) ? wc_get_notices() : null;
		if ( ! WC()->cart->apply_coupon( $code ) ) {
			if ( null !== $notices ) {
				wc_set_notices( $notices );
			}
			// One shot: invalid / self-use / expired — stop retrying on every add-to-cart.
			wc_setcookie( self::COOKIE, '', time() - HOUR_IN_SECONDS, is_ssl(), true );
			unset( $_COOKIE[ self::COOKIE ] );
		}
	}

	/* ---------------------------------------------------------------------
	 * Eligibility — one rule set, checked at three points:
	 *   1. coupon apply (cart; email may still be unknown),
	 *   2. checkout submit (classic + blocks; full billing data, blocks the order),
	 *   3. reward recording (the order itself; denies the reward, never the order).
	 * ------------------------------------------------------------------- */

	/**
	 * Advocate user ID behind a referral code, 0 when the code is not a referral code.
	 *
	 * @param string $code Coupon code.
	 * @return int
	 */
	private function advocate_for_code( $code ) {
		$coupon_id = $code ? wc_get_coupon_id_by_code( $code ) : 0;
		return $coupon_id ? (int) get_post_meta( $coupon_id, '_swrf_advocate', true ) : 0;
	}

	/**
	 * Normalize an email so trivial variants of one inbox compare equal:
	 * case, surrounding whitespace, "+tag" sub-addresses, and Gmail dots / googlemail.com.
	 *
	 * @param string $email Raw email.
	 * @return string Canonical email, '' when not an email.
	 */
	public static function canonical_email( $email ) {
		$email = strtolower( trim( (string) $email ) );
		$at    = strrpos( $email, '@' );
		if ( ! $at ) {
			return '';
		}

		$local  = substr( $email, 0, $at );
		$domain = substr( $email, $at + 1 );
		$plus   = strpos( $local, '+' );
		if ( false !== $plus && $plus > 0 ) {
			$local = substr( $local, 0, $plus );
		}
		if ( 'gmail.com' === $domain || 'googlemail.com' === $domain ) {
			$local  = str_replace( '.', '', $local );
			$domain = 'gmail.com';
		}

		return $local . '@' . $domain;
	}

	/**
	 * Why this customer may not use (or be credited for) this advocate's code.
	 *
	 * @param int      $advocate_id Advocate user ID.
	 * @param int      $customer_id Customer user ID, 0 for guests.
	 * @param string[] $emails      Customer emails known so far (billing, account); may be empty.
	 * @param WC_Order $order       The order being checked, when it already exists.
	 * @return string Customer-facing reason, '' when eligible.
	 */
	public function ineligible_reason( $advocate_id, $customer_id, array $emails, $order = null ) {
		$advocate = get_userdata( (int) $advocate_id );
		if ( ! $advocate ) {
			return __( 'This referral code is no longer valid.', 'sawir-referral' );
		}

		$customer_id = (int) $customer_id;
		if ( $customer_id && $customer_id === (int) $advocate_id ) {
			return __( 'You cannot use your own referral code.', 'sawir-referral' );
		}

		$emails    = array_values( array_unique( array_filter( array_map( 'trim', $emails ), 'is_email' ) ) );
		$canonical = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'canonical_email' ), $emails ) ) ) );
		$own       = array_filter( array_map( array( __CLASS__, 'canonical_email' ), array( $advocate->user_email, get_user_meta( $advocate->ID, 'billing_email', true ) ) ) );
		if ( array_intersect( $canonical, $own ) ) {
			return __( 'You cannot use your own referral code.', 'sawir-referral' );
		}

		$s = $this->settings();
		if ( ! empty( $s['new_customer_only'] ) && $this->has_prior_orders( $customer_id, $emails, $order ) ) {
			return __( 'This referral code is for new customers only.', 'sawir-referral' );
		}

		$limit = (int) $s['per_friend_limit'];
		if ( $limit > 0 && $canonical && $this->count_friend_referrals( (int) $advocate_id, $canonical, $order ? $order->get_id() : 0 ) >= $limit ) {
			return __( 'You have already used this referral code.', 'sawir-referral' );
		}

		return '';
	}

	/**
	 * Whether the customer (by account or any of their emails) has an earlier real order.
	 *
	 * @param int           $customer_id Customer user ID or 0.
	 * @param string[]      $emails      Valid emails.
	 * @param WC_Order|null $order       Order under check: excluded, and only older orders count.
	 * @return bool
	 */
	private function has_prior_orders( $customer_id, array $emails, $order = null ) {
		// Orders store raw emails, so search both the raw and the canonical form (catches "jane+x@" vs an earlier "jane@").
		$who = array_values( array_unique( array_filter( array_merge( $emails, array_map( array( __CLASS__, 'canonical_email' ), $emails ) ) ) ) );
		if ( $customer_id ) {
			$who[] = (int) $customer_id;
		}
		if ( ! $who ) {
			return false;
		}

		$args = array(
			'customer' => $who,
			'status'   => array( 'processing', 'completed', 'on-hold', 'refunded' ),
			'limit'    => 2,
			'return'   => 'ids',
		);
		if ( $order && $order->get_date_created() ) {
			$args['date_created'] = '<=' . $order->get_date_created()->getTimestamp(); // Same second counts; the order itself is excluded below.
		}

		$ids = array_map( 'intval', wc_get_orders( $args ) );
		return (bool) array_diff( $ids, array( $order ? (int) $order->get_id() : 0 ) );
	}

	/**
	 * Referrals already credited from this advocate to this friend (any email variant).
	 *
	 * @param int      $advocate_id      Advocate user ID.
	 * @param string[] $canonical_emails Canonical friend emails.
	 * @param int      $exclude_order_id Order to leave out.
	 * @return int
	 */
	private function count_friend_referrals( $advocate_id, array $canonical_emails, $exclude_order_id = 0 ) {
		global $wpdb;
		$in = implode( ',', array_fill( 0, count( $canonical_emails ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %s per email, built above.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE advocate_id = %d AND order_id <> %d AND status <> 'reversed' AND friend_email IN ({$in})", array_merge( array( (int) $advocate_id, (int) $exclude_order_id ), $canonical_emails ) ) );
	}

	/**
	 * Emails to check for an order: billing plus the customer's account email.
	 *
	 * @param WC_Order $order Order.
	 * @return string[]
	 */
	private function order_emails( $order ) {
		$emails = array( (string) $order->get_billing_email() );
		$user   = $order->get_customer_id() ? get_userdata( $order->get_customer_id() ) : false;
		if ( $user ) {
			$emails[] = $user->user_email;
		}
		return $emails;
	}

	/**
	 * Coupon validity filter: early, best-effort check (block self-use and existing customers).
	 *
	 * @param bool              $valid     Current validity.
	 * @param WC_Coupon         $coupon    Coupon being validated.
	 * @param WC_Discounts|null $discounts Discounts context (cart or order).
	 * @return bool
	 * @throws Exception When the referral code may not be used by this customer.
	 */
	public function validate_referral_coupon( $valid, $coupon, $discounts = null ) {
		if ( ! $valid || ! $coupon instanceof WC_Coupon ) {
			return $valid;
		}

		$advocate_id = (int) $coupon->get_meta( '_swrf_advocate' );
		if ( ! $advocate_id ) {
			return $valid;
		}

		$object = $discounts instanceof WC_Discounts ? $discounts->get_object() : null;
		if ( $object instanceof WC_Order ) {
			// Applied to an order (e.g. from wp-admin): judge the order's customer, not the logged-in admin.
			$reason = $this->ineligible_reason( $advocate_id, $object->get_customer_id(), $this->order_emails( $object ), $object );
		} else {
			$emails = array();
			if ( function_exists( 'WC' ) && WC()->customer ) {
				$emails[] = WC()->customer->get_billing_email();
				$emails[] = WC()->customer->get_email();
			}
			if ( is_user_logged_in() ) {
				$emails[] = wp_get_current_user()->user_email;
			}
			$reason = $this->ineligible_reason( $advocate_id, get_current_user_id(), $emails );
		}

		if ( $reason ) {
			throw new Exception( esc_html( $reason ) );
		}

		return $valid;
	}

	/**
	 * Classic checkout: the billing email is final here, so this is the authoritative check.
	 *
	 * @param array    $data   Posted checkout data.
	 * @param WP_Error $errors Checkout errors.
	 */
	public function gate_classic_checkout( $data, $errors ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		$emails = array( isset( $data['billing_email'] ) ? (string) $data['billing_email'] : '' );
		if ( is_user_logged_in() ) {
			$emails[] = wp_get_current_user()->user_email;
		}

		foreach ( WC()->cart->get_applied_coupons() as $code ) {
			$reason = $this->checkout_reason( $code, get_current_user_id(), $emails );
			if ( $reason ) {
				$errors->add( 'swrf_referral', $reason );
			}
		}
	}

	/**
	 * Checkout block / Store API: same check against the order being placed.
	 *
	 * @param WC_Order $order Order being placed.
	 * @throws Exception Store API RouteException (or Exception) when a referral code is not allowed.
	 */
	public function gate_block_checkout( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		foreach ( $order->get_coupon_codes() as $code ) {
			$reason = $this->checkout_reason( $code, $order->get_customer_id(), $this->order_emails( $order ), $order );
			if ( ! $reason ) {
				continue;
			}
			if ( class_exists( \Automattic\WooCommerce\StoreApi\Exceptions\RouteException::class ) ) {
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'swrf_referral_ineligible', esc_html( $reason ), 400 );
			}
			throw new Exception( esc_html( $reason ) );
		}
	}

	/**
	 * Shared checkout rule: on failure, drop the code from the cart (as WooCommerce does for
	 * its own coupon errors) and explain, so the shopper reviews the new total before paying.
	 *
	 * @param string        $code        Coupon code.
	 * @param int           $customer_id Customer user ID or 0.
	 * @param string[]      $emails      Customer emails.
	 * @param WC_Order|null $order       Order, when it exists.
	 * @return string Message, '' when allowed or not a referral code.
	 */
	private function checkout_reason( $code, $customer_id, array $emails, $order = null ) {
		$advocate_id = $this->advocate_for_code( $code );
		if ( ! $advocate_id ) {
			return '';
		}

		$reason = $this->ineligible_reason( $advocate_id, $customer_id, $emails, $order );
		if ( ! $reason ) {
			return '';
		}

		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->remove_coupon( $code );
			WC()->cart->calculate_totals();
		}

		/* translators: 1: coupon code, 2: reason. */
		return sprintf( __( 'Referral code %1$s was removed: %2$s Please review your order total and place the order again.', 'sawir-referral' ), wc_strtoupper( $code ), $reason );
	}

	/* ---------------------------------------------------------------------
	 * Referral lifecycle: record → hold → release / reverse
	 * ------------------------------------------------------------------- */

	/**
	 * When the order reaches the configured trigger status, record the referral and
	 * schedule the reward. Ineligible referrals are recorded as reversed, with the reason,
	 * so the store owner can see why no reward was issued.
	 *
	 * @param int $order_id Order ID.
	 */
	public function record_referral( $order_id ) {
		global $wpdb;

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$s = $this->settings();
		if ( 'processing' !== $s['reward_trigger'] && ! $order->has_status( 'completed' ) ) {
			return;
		}

		if ( $this->get_event_by_order( $order->get_id() ) ) {
			return;
		}

		$advocate_id = 0;
		$used_code   = '';
		foreach ( $order->get_coupon_codes() as $code ) {
			$advocate_id = $this->advocate_for_code( $code );
			if ( $advocate_id ) {
				$used_code = $code;
				break;
			}
		}
		if ( ! $advocate_id ) {
			return;
		}

		$reason = $this->ineligible_reason( $advocate_id, $order->get_customer_id(), $this->order_emails( $order ), $order );
		$hold   = max( 0, (int) $s['hold_days'] );
		$now    = current_time( 'mysql' );

		// INSERT IGNORE + the UNIQUE order index: if two status hooks race, exactly one row wins.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$this->table()} (advocate_id, order_id, coupon_code, friend_email, status, note, created_at, release_at) VALUES (%d, %d, %s, %s, %s, %s, %s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$advocate_id,
				$order->get_id(),
				$used_code,
				self::canonical_email( $order->get_billing_email() ),
				$reason ? 'reversed' : 'held',
				$reason ? substr( $reason, 0, 255 ) : '',
				$now,
				gmdate( 'Y-m-d H:i:s', strtotime( $now ) + $hold * DAY_IN_SECONDS )
			)
		);
		if ( 1 !== (int) $inserted ) {
			return;
		}
		$event_id = (int) $wpdb->insert_id;

		if ( $reason ) {
			/* translators: %s: reason. */
			$order->add_order_note( sprintf( __( 'Sawir Referral: no reward issued. %s', 'sawir-referral' ), $reason ) );
			return;
		}

		/* translators: 1: advocate display name, 2: number of days. */
		$order->add_order_note( sprintf( _n( 'Sawir Referral: referral by %1$s recorded. Reward releases in %2$d day if the order is not refunded.', 'Sawir Referral: referral by %1$s recorded. Reward releases in %2$d days if the order is not refunded.', $hold, 'sawir-referral' ), get_userdata( $advocate_id )->display_name, $hold ) );

		if ( 0 === $hold ) {
			$this->release_reward( $event_id );
			return;
		}

		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + $hold * DAY_IN_SECONDS, 'swrf_release_reward', array( $event_id ), self::GROUP );
		} else {
			wp_schedule_single_event( time() + $hold * DAY_IN_SECONDS, 'swrf_release_reward', array( $event_id ) );
		}
	}

	/**
	 * Hold window elapsed: issue the reward coupon, unless the order has been voided.
	 *
	 * The event is claimed (held → releasing) before anything else, so a scheduled run, a
	 * duplicate run, and an admin "Release now" can overlap safely: only the claimant issues.
	 *
	 * @param int $event_id Event ID.
	 * @throws Throwable Rethrows coupon/mail failures after returning the event to held.
	 */
	public function release_reward( $event_id ) {
		$event_id = (int) $event_id;
		if ( ! $this->transition( $event_id, 'held', 'releasing' ) ) {
			return; // Already released, being released, or reversed.
		}

		$event    = $this->get_event( $event_id );
		$order    = wc_get_order( $event->order_id );
		$advocate = get_userdata( $event->advocate_id );

		if ( ! $order || ! $advocate || $this->order_is_void( $order ) ) {
			$this->transition( $event_id, 'releasing', 'reversed', array( 'note' => __( 'Order was cancelled or refunded before the reward was released.', 'sawir-referral' ) ) );
			return;
		}

		$s = $this->settings();
		try {
			$coupon = $this->create_reward_coupon( $event, $advocate, $s );
		} catch ( Throwable $e ) {
			$this->transition( $event_id, 'releasing', 'held' ); // Let the next attempt retry.
			throw $e;
		}

		// If the order was voided while we were creating the coupon, reverse_for_order()
		// moved the event off 'releasing' — drop the coupon we just made instead of issuing it.
		if ( ! $this->transition( $event_id, 'releasing', 'approved', array( 'reward_code' => $coupon->get_code() ) ) ) {
			wp_delete_post( $coupon->get_id(), true );
			return;
		}

		$this->send_reward_email( $advocate, $coupon, $s );

		/**
		 * Fires after a referral reward coupon is issued.
		 *
		 * @param int    $event_id    Referral event ID.
		 * @param string $coupon_code Reward coupon code.
		 * @param int    $advocate_id Advocate user ID.
		 */
		do_action( 'swrf_reward_issued', $event_id, $coupon->get_code(), (int) $event->advocate_id );
	}

	/**
	 * Create the advocate's single-use reward coupon.
	 *
	 * @param object  $event    Event row.
	 * @param WP_User $advocate Advocate.
	 * @param array   $s        Settings.
	 * @return WC_Coupon
	 */
	private function create_reward_coupon( $event, $advocate, $s ) {
		do {
			$code = 'thanks-' . strtolower( wp_generate_password( 6, false ) );
		} while ( wc_get_coupon_id_by_code( $code ) );

		$coupon = new WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( 'fixed_cart' );
		$coupon->set_amount( (float) $s['reward_amount'] );
		$coupon->set_usage_limit( 1 );
		$coupon->set_usage_limit_per_user( 1 );
		$coupon->set_email_restrictions( array( $advocate->user_email ) );
		if ( (int) $s['reward_expiry_days'] > 0 ) {
			$coupon->set_date_expires( time() + (int) $s['reward_expiry_days'] * DAY_IN_SECONDS );
		}
		/* translators: %d: referral event ID. */
		$coupon->set_description( sprintf( __( 'Referral reward (event #%d). Managed by Sawir Referral.', 'sawir-referral' ), $event->id ) );
		$coupon->update_meta_data( '_swrf_reward', $event->id );
		$coupon->save();

		return $coupon;
	}

	/**
	 * Send the reward email through the WooCommerce mailer template.
	 *
	 * @param WP_User   $advocate Advocate user.
	 * @param WC_Coupon $coupon   Reward coupon.
	 * @param array     $s        Settings.
	 */
	private function send_reward_email( $advocate, $coupon, $s ) {
		$mailer  = WC()->mailer();
		$site    = get_bloginfo( 'name' );
		$heading = __( 'Your referral reward', 'sawir-referral' );
		/* translators: %s: site name. */
		$subject = sprintf( __( 'Your reward from %s', 'sawir-referral' ), $site );

		/* translators: %s: site name. */
		$body = '<p>' . sprintf( esc_html__( 'A friend you referred placed an order at %s. Thank you!', 'sawir-referral' ), esc_html( $site ) ) . '</p>';
		/* translators: 1: coupon amount, 2: coupon code. */
		$body .= '<p>' . sprintf( __( 'Here is your %1$s coupon: %2$s', 'sawir-referral' ), wc_price( (float) $s['reward_amount'] ), '<strong>' . esc_html( $coupon->get_code() ) . '</strong>' ) . '</p>';
		if ( $coupon->get_date_expires() ) {
			/* translators: %s: expiry date. */
			$body .= '<p>' . sprintf( esc_html__( 'Valid until %s.', 'sawir-referral' ), esc_html( $coupon->get_date_expires()->date_i18n( get_option( 'date_format' ) ) ) ) . '</p>';
		}

		/**
		 * Filter the reward email subject / body before sending.
		 *
		 * @param string    $subject  Subject line.
		 * @param WP_User   $advocate Advocate user.
		 * @param WC_Coupon $coupon   Reward coupon.
		 */
		$subject = apply_filters( 'swrf_reward_email_subject', $subject, $advocate, $coupon );
		$body    = apply_filters( 'swrf_reward_email_body', $body, $advocate, $coupon );

		$mailer->send( $advocate->user_email, $subject, $mailer->wrap_message( $heading, $body ) );
	}

	/**
	 * Order cancelled/refunded/failed (or manual reverse): void the referral.
	 *  - held:      reversed, release unscheduled.
	 *  - releasing: reversed; the in-flight release sees this and discards its coupon.
	 *  - approved:  unredeemed reward revoked → reversed; redeemed → flagged for review.
	 *
	 * @param int $order_id Order ID.
	 */
	public function reverse_for_order( $order_id ) {
		$event = $this->get_event_by_order( $order_id );
		if ( ! $event ) {
			return;
		}

		$note = __( 'Order was cancelled or refunded.', 'sawir-referral' );

		if ( in_array( $event->status, array( 'held', 'releasing' ), true ) ) {
			if ( $this->transition( $event->id, $event->status, 'reversed', array( 'note' => $note ) ) ) {
				$this->unschedule_release( $event->id );
				return;
			}
			$event = $this->get_event( $event->id ); // Lost a race; act on the new state.
		}

		if ( $event && 'approved' === $event->status ) {
			// Claw back while it's still safe: an unredeemed reward coupon is revoked (trashed,
			// restorable by the store owner). A redeemed one can only be flagged for review.
			if ( $this->revoke_unused_reward( $event ) ) {
				$this->transition( $event->id, 'approved', 'reversed', array( 'note' => $note ) );
			} else {
				$this->transition( $event->id, 'approved', 'flagged', array( 'note' => __( 'Order was refunded after the reward was issued and redeemed.', 'sawir-referral' ) ) );
			}
		}
	}

	/**
	 * Refund created: reverse once refunds reach the configured share of the order.
	 *
	 * @param int $order_id  Order ID.
	 * @param int $refund_id Refund ID (unused).
	 */
	public function maybe_reverse_on_refund( $order_id, $refund_id = 0 ) {
		unset( $refund_id );
		$order = wc_get_order( $order_id );
		if ( $order && $this->refund_reverses( $order ) ) {
			$this->reverse_for_order( $order_id );
		}
	}

	/**
	 * Whether the order no longer earns a reward.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private function order_is_void( $order ) {
		return in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed' ), true ) || $this->refund_reverses( $order );
	}

	/**
	 * Whether refunds have reached the reversal threshold (percent of the order total).
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private function refund_reverses( $order ) {
		$total = (float) $order->get_total();
		if ( $total <= 0 ) {
			return false;
		}
		$s     = $this->settings();
		$share = min( 100, max( 1, (int) $s['refund_threshold'] ) ) / 100;
		return (float) $order->get_total_refunded() >= $total * $share - 0.01;
	}

	/**
	 * Trash the reward coupon if it has not been redeemed yet.
	 *
	 * @param object $event Event row.
	 * @return bool True when nothing redeemable remains (revoked or already gone).
	 */
	private function revoke_unused_reward( $event ) {
		$coupon_id = $event->reward_code ? wc_get_coupon_id_by_code( $event->reward_code ) : 0;
		if ( ! $coupon_id ) {
			return true;
		}

		$coupon = new WC_Coupon( $coupon_id );
		if ( $coupon->get_usage_count() > 0 ) {
			return false;
		}

		wp_trash_post( $coupon_id );
		return true;
	}

	/**
	 * Fetch one event row by ID.
	 *
	 * @param int $event_id Event ID.
	 * @return object|null
	 */
	private function get_event( $event_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d", $event_id ) );
	}

	/**
	 * Fetch one event row by order ID.
	 *
	 * @param int $order_id Order ID.
	 * @return object|null
	 */
	private function get_event_by_order( $order_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE order_id = %d ORDER BY id ASC LIMIT 1", $order_id ) );
	}

	/**
	 * Atomically move an event from one status to another (compare-and-swap).
	 *
	 * @param int    $event_id Event ID.
	 * @param string $from     Required current status.
	 * @param string $to       New status.
	 * @param array  $extra    Extra columns to set.
	 * @return bool True when this call made the change.
	 */
	private function transition( $event_id, $from, $to, $extra = array() ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return 1 === (int) $wpdb->update(
			$this->table(),
			array_merge( array( 'status' => $to ), $extra ),
			array(
				'id'     => (int) $event_id,
				'status' => $from,
			)
		);
	}

	/**
	 * Drop the pending release action for an event.
	 *
	 * @param int $event_id Event ID.
	 */
	private function unschedule_release( $event_id ) {
		if ( function_exists( 'as_unschedule_action' ) ) {
			as_unschedule_action( 'swrf_release_reward', array( (int) $event_id ), self::GROUP );
		}
		wp_clear_scheduled_hook( 'swrf_release_reward', array( (int) $event_id ) );
	}

	/* ---------------------------------------------------------------------
	 * My Account
	 * ------------------------------------------------------------------- */

	/**
	 * Add the endpoint to the account menu, before logout.
	 *
	 * @param array $items Menu items.
	 * @return array
	 */
	public function account_menu_item( $items ) {
		$logout = isset( $items['customer-logout'] ) ? $items['customer-logout'] : null;
		unset( $items['customer-logout'] );
		$items[ self::ENDPOINT ] = __( 'Refer a friend', 'sawir-referral' );
		if ( null !== $logout ) {
			$items['customer-logout'] = $logout;
		}
		return $items;
	}

	/**
	 * Endpoint page title.
	 *
	 * @return string
	 */
	public function endpoint_title() {
		return __( 'Refer a friend', 'sawir-referral' );
	}

	/**
	 * Render the account endpoint content.
	 */
	public function render_account_page() {
		global $wpdb;

		$user_id = get_current_user_id();
		$code    = $this->get_advocate_code( $user_id );
		if ( ! $code ) {
			echo '<p>' . esc_html__( 'Referral codes are not available right now. Please try again later.', 'sawir-referral' ) . '</p>';
			return;
		}

		$s              = $this->settings();
		$link           = add_query_arg( 'ref', $code, home_url( '/' ) );
		$discount_label = 'percent' === $s['discount_type']
			? $s['discount_amount'] . '%'
			: wp_strip_all_tags( wc_price( (float) $s['discount_amount'] ) );
		$reward_label   = wp_strip_all_tags( wc_price( (float) $s['reward_amount'] ) );

		/* translators: 1: discount, 2: site name, 3: coupon code, 4: share link. */
		$wa_text = sprintf( __( 'Hey! Get %1$s off at %2$s with my code %3$s — %4$s', 'sawir-referral' ), $discount_label, get_bloginfo( 'name' ), $code, $link );
		$wa_url  = 'https://wa.me/?text=' . rawurlencode( $wa_text );

		if ( 'processing' === $s['reward_trigger'] ) {
			/* translators: 1: friend discount, 2: advocate reward. */
			$pitch = __( 'Share your code: friends get %1$s off their order, and you get a %2$s coupon once their order is paid.', 'sawir-referral' );
		} else {
			/* translators: 1: friend discount, 2: advocate reward. */
			$pitch = __( 'Share your code: friends get %1$s off their order, and you get a %2$s coupon once their order is completed.', 'sawir-referral' );
		}
		echo '<p>' . esc_html( sprintf( $pitch, $discount_label, $reward_label ) ) . '</p>';

		echo '<p style="font-size:1.5em;"><strong>' . esc_html( $code ) . '</strong></p>';
		echo '<p><code>' . esc_html( $link ) . '</code></p>';
		echo '<p>';
		echo '<button type="button" class="button swrf-copy" data-link="' . esc_attr( $link ) . '" data-done="' . esc_attr__( 'Copied!', 'sawir-referral' ) . '">' . esc_html__( 'Copy link', 'sawir-referral' ) . '</button> ';
		echo '<a class="button" style="background:#25D366;color:#fff;" href="' . esc_url( $wa_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Share on WhatsApp', 'sawir-referral' ) . '</a>';
		echo '</p>';
		wp_register_script( 'swrf-copy', false, array(), SWRF_VERSION, true );
		wp_enqueue_script( 'swrf-copy' );
		wp_add_inline_script( 'swrf-copy', 'document.querySelectorAll(".swrf-copy").forEach(function(b){b.addEventListener("click",function(){navigator.clipboard.writeText(b.dataset.link);b.textContent=b.dataset.done;});});' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$events = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE advocate_id = %d ORDER BY id DESC LIMIT 50", $user_id ) );

		echo '<h3>' . esc_html__( 'Your referrals', 'sawir-referral' ) . '</h3>';
		if ( ! $events ) {
			echo '<p>' . esc_html__( 'No referrals yet. Share your code to get started!', 'sawir-referral' ) . '</p>';
			return;
		}

		$labels = array(
			'held'      => __( 'Pending', 'sawir-referral' ),
			'releasing' => __( 'Pending', 'sawir-referral' ),
			'approved'  => __( 'Rewarded', 'sawir-referral' ),
			'flagged'   => __( 'Rewarded', 'sawir-referral' ),
			'reversed'  => __( 'Not eligible', 'sawir-referral' ),
		);

		echo '<table class="woocommerce-table shop_table"><thead><tr>';
		echo '<th>' . esc_html__( 'Date', 'sawir-referral' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'sawir-referral' ) . '</th>';
		echo '<th>' . esc_html__( 'Reward', 'sawir-referral' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $events as $event ) {
			$status = isset( $labels[ $event->status ] ) ? $labels[ $event->status ] : $event->status;
			echo '<tr>';
			echo '<td>' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $event->created_at ) ) ) . '</td>';
			echo '<td>' . esc_html( $status ) . '</td>';
			echo '<td>' . ( $event->reward_code ? '<code>' . esc_html( $event->reward_code ) . '</code>' : '—' ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------- */

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public function settings_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=sawir-referral&tab=settings' ) ) . '">' . esc_html__( 'Settings', 'sawir-referral' ) . '</a>' );
		return $links;
	}

	/**
	 * Register the admin page.
	 */
	public function register_admin_page() {
		add_submenu_page(
			'woocommerce',
			__( 'Referrals', 'sawir-referral' ),
			__( 'Referrals', 'sawir-referral' ),
			'manage_woocommerce',
			'sawir-referral',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Register the settings option.
	 */
	public function register_settings() {
		register_setting(
			'swrf_settings_group',
			SWRF_SETTINGS_OPTION,
			array( 'sanitize_callback' => array( $this, 'sanitize_settings' ) )
		);
	}

	/**
	 * Handle the Release/Reverse row actions from the events list, then redirect.
	 */
	public function handle_admin_actions() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified below before acting.
		if ( ! isset( $_GET['page'], $_GET['swrf_action'], $_GET['event'] ) || 'sawir-referral' !== $_GET['page'] ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$event_id = absint( $_GET['event'] );
		check_admin_referer( 'swrf_event_' . $event_id );

		$action = sanitize_key( wp_unslash( $_GET['swrf_action'] ) );
		$event  = $this->get_event( $event_id );

		if ( $event ) {
			if ( 'release' === $action && in_array( $event->status, array( 'held', 'releasing' ), true ) ) {
				if ( 'releasing' === $event->status ) {
					// Retry a release that died mid-way (e.g. a fatal error); the claim is re-taken below.
					$this->transition( $event_id, 'releasing', 'held' );
				}
				$this->release_reward( $event_id );
				$this->unschedule_release( $event_id );
			} elseif ( 'reverse' === $action && in_array( $event->status, array( 'held', 'releasing', 'approved' ), true ) ) {
				$this->reverse_for_order( (int) $event->order_id );
			}
		}

		wp_safe_redirect( remove_query_arg( array( 'swrf_action', 'event', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Sanitize settings input.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$input = (array) $input;
		$out   = $this->defaults();

		$out['discount_type']      = ( isset( $input['discount_type'] ) && 'fixed_cart' === $input['discount_type'] ) ? 'fixed_cart' : 'percent';
		$out['discount_amount']    = isset( $input['discount_amount'] ) ? max( 0, (float) $input['discount_amount'] ) : $out['discount_amount'];
		$out['reward_amount']      = isset( $input['reward_amount'] ) ? max( 0, (float) $input['reward_amount'] ) : $out['reward_amount'];
		$out['reward_trigger']     = ( isset( $input['reward_trigger'] ) && 'processing' === $input['reward_trigger'] ) ? 'processing' : 'completed';
		$out['hold_days']          = isset( $input['hold_days'] ) ? max( 0, (int) $input['hold_days'] ) : $out['hold_days'];
		$out['refund_threshold']   = isset( $input['refund_threshold'] ) ? min( 100, max( 1, (int) $input['refund_threshold'] ) ) : $out['refund_threshold'];
		$out['reward_expiry_days'] = isset( $input['reward_expiry_days'] ) ? max( 0, (int) $input['reward_expiry_days'] ) : $out['reward_expiry_days'];
		$out['usage_limit']        = isset( $input['usage_limit'] ) ? max( 0, (int) $input['usage_limit'] ) : $out['usage_limit'];
		$out['per_friend_limit']   = isset( $input['per_friend_limit'] ) ? max( 0, (int) $input['per_friend_limit'] ) : $out['per_friend_limit'];
		$out['new_customer_only']  = empty( $input['new_customer_only'] ) ? 0 : 1;

		return $out;
	}

	/**
	 * Render the admin page (events + settings tabs).
	 */
	public function render_admin_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'events'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$url = admin_url( 'admin.php?page=sawir-referral' );

		echo '<div class="wrap"><h1>' . esc_html__( 'Referrals', 'sawir-referral' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper">';
		echo '<a href="' . esc_url( $url ) . '" class="nav-tab' . ( 'events' === $tab ? ' nav-tab-active' : '' ) . '">' . esc_html__( 'Referrals', 'sawir-referral' ) . '</a>';
		echo '<a href="' . esc_url( $url . '&tab=settings' ) . '" class="nav-tab' . ( 'settings' === $tab ? ' nav-tab-active' : '' ) . '">' . esc_html__( 'Settings', 'sawir-referral' ) . '</a>';
		echo '</nav>';

		if ( 'settings' === $tab ) {
			$this->render_settings_tab();
		} else {
			$this->render_events_tab();
		}

		echo '</div>';
	}

	/**
	 * Events list tab.
	 */
	private function render_events_tab() {
		global $wpdb;

		$per_page = 20;
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$offset   = ( $paged - 1 ) * $per_page;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table()}" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$events = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset ) );

		$colors = array(
			'held'      => '#dba617',
			'releasing' => '#2271b1',
			'approved'  => '#00a32a',
			'reversed'  => '#787c82',
			'flagged'   => '#d63638',
		);

		if ( ! $events ) {
			echo '<p>' . esc_html__( 'No referrals recorded yet.', 'sawir-referral' ) . '</p>';
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$this->table()} GROUP BY status", OBJECT_K );
		echo '<p style="margin-top:1em;">';
		printf(
			/* translators: 1-4: counts per status. */
			esc_html__( 'Pending: %1$d · Rewarded: %2$d · Reversed: %3$d · Flagged: %4$d', 'sawir-referral' ),
			( isset( $counts['held'] ) ? (int) $counts['held']->n : 0 ) + ( isset( $counts['releasing'] ) ? (int) $counts['releasing']->n : 0 ),
			isset( $counts['approved'] ) ? (int) $counts['approved']->n : 0,
			isset( $counts['reversed'] ) ? (int) $counts['reversed']->n : 0,
			isset( $counts['flagged'] ) ? (int) $counts['flagged']->n : 0
		);
		echo '</p>';

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Date', 'sawir-referral' ) . '</th>';
		echo '<th>' . esc_html__( 'Advocate', 'sawir-referral' ) . '</th>';
		echo '<th>' . esc_html__( 'Order', 'sawir-referral' ) . '</th>';
		echo '<th>' . esc_html__( 'Code used', 'sawir-referral' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'sawir-referral' ) . '</th>';
		echo '<th>' . esc_html__( 'Reward', 'sawir-referral' ) . '</th>';
		echo '<th>' . esc_html__( 'Release date', 'sawir-referral' ) . '</th>';
		echo '<th>' . esc_html__( 'Actions', 'sawir-referral' ) . '</th>';
		echo '</tr></thead><tbody>';

		$page_url = admin_url( 'admin.php?page=sawir-referral' );
		foreach ( $events as $event ) {
			$advocate = get_userdata( $event->advocate_id );
			$order    = wc_get_order( $event->order_id );
			$color    = isset( $colors[ $event->status ] ) ? $colors[ $event->status ] : '#787c82';

			$actions = array();
			if ( 'held' === $event->status ) {
				$actions[ __( 'Release now', 'sawir-referral' ) ] = 'release';
				$actions[ __( 'Reverse', 'sawir-referral' ) ]     = 'reverse';
			} elseif ( 'releasing' === $event->status ) {
				$actions[ __( 'Retry release', 'sawir-referral' ) ] = 'release';
				$actions[ __( 'Reverse', 'sawir-referral' ) ]       = 'reverse';
			} elseif ( 'approved' === $event->status ) {
				$actions[ __( 'Revoke reward', 'sawir-referral' ) ] = 'reverse';
			}
			$action_links = array();
			foreach ( $actions as $label => $action ) {
				$action_links[] = '<a href="' . esc_url( wp_nonce_url( add_query_arg( array( 'swrf_action' => $action, 'event' => (int) $event->id ), $page_url ), 'swrf_event_' . $event->id ) ) . '">' . esc_html( $label ) . '</a>';
			}

			echo '<tr>';
			echo '<td>' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $event->created_at ) ) ) . '</td>';
			echo '<td>' . ( $advocate ? '<a href="' . esc_url( get_edit_user_link( $advocate->ID ) ) . '">' . esc_html( $advocate->display_name ) . '</a>' : '#' . (int) $event->advocate_id ) . '</td>';
			echo '<td>' . ( $order ? '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a>' : '#' . (int) $event->order_id ) . '</td>';
			echo '<td><code>' . esc_html( $event->coupon_code ) . '</code></td>';
			echo '<td><span style="color:' . esc_attr( $color ) . ';font-weight:600;">' . esc_html( $event->status ) . '</span>';
			if ( $event->note ) {
				echo '<br><small>' . esc_html( $event->note ) . '</small>';
			}
			echo '</td>';
			echo '<td>' . ( $event->reward_code ? '<code>' . esc_html( $event->reward_code ) . '</code>' : '—' ) . '</td>';
			echo '<td>' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $event->release_at ) ) ) . '</td>';
			echo '<td>' . ( $action_links ? wp_kses_post( implode( ' | ', $action_links ) ) : '—' ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		$pages = (int) ceil( $total / $per_page );
		if ( $pages > 1 ) {
			echo '<p>' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'total'   => $pages,
						'current' => $paged,
					)
				)
			) . '</p>';
		}
	}

	/**
	 * Settings tab.
	 */
	private function render_settings_tab() {
		$s = $this->settings();

		echo '<form method="post" action="options.php" style="margin-top:1em;max-width:640px;">';
		settings_fields( 'swrf_settings_group' );

		echo '<table class="form-table">';

		echo '<tr><th scope="row"><label for="swrf-discount_type">' . esc_html__( 'Friend discount type', 'sawir-referral' ) . '</label></th><td>';
		echo '<select id="swrf-discount_type" name="' . esc_attr( SWRF_SETTINGS_OPTION ) . '[discount_type]">';
		echo '<option value="percent"' . selected( $s['discount_type'], 'percent', false ) . '>' . esc_html__( 'Percentage', 'sawir-referral' ) . '</option>';
		echo '<option value="fixed_cart"' . selected( $s['discount_type'], 'fixed_cart', false ) . '>' . esc_html__( 'Fixed amount', 'sawir-referral' ) . '</option>';
		echo '</select></td></tr>';

		$this->settings_number_field( 'discount_amount', __( 'Friend discount amount', 'sawir-referral' ), __( 'Percentage or fixed amount (store currency), per the type above.', 'sawir-referral' ), '0.01' );
		$this->settings_number_field( 'reward_amount', __( 'Advocate reward amount', 'sawir-referral' ), __( 'Fixed-amount coupon (store currency) issued to the advocate.', 'sawir-referral' ), '0.01' );

		echo '<tr><th scope="row"><label for="swrf-reward_trigger">' . esc_html__( 'Start the hold when the order is', 'sawir-referral' ) . '</label></th><td>';
		echo '<select id="swrf-reward_trigger" name="' . esc_attr( SWRF_SETTINGS_OPTION ) . '[reward_trigger]">';
		echo '<option value="completed"' . selected( $s['reward_trigger'], 'completed', false ) . '>' . esc_html__( 'Completed', 'sawir-referral' ) . '</option>';
		echo '<option value="processing"' . selected( $s['reward_trigger'], 'processing', false ) . '>' . esc_html__( 'Paid (Processing or Completed)', 'sawir-referral' ) . '</option>';
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Choose "Paid" if your store does not mark orders Completed. The hold period below still applies.', 'sawir-referral' ) . '</p>';
		echo '</td></tr>';

		$this->settings_number_field( 'hold_days', __( 'Hold period (days)', 'sawir-referral' ), __( 'The reward is issued this many days after the order reaches the status above, so refunds can cancel it first. 0 issues immediately.', 'sawir-referral' ) );
		$this->settings_number_field( 'refund_threshold', __( 'Cancel reward at refund (%)', 'sawir-referral' ), __( 'Cancel the reward once this share of the friend\'s order has been refunded. 100 cancels only on a full refund.', 'sawir-referral' ) );
		$this->settings_number_field( 'reward_expiry_days', __( 'Reward expiry (days)', 'sawir-referral' ), __( 'Reward coupons expire after this many days. 0 for no expiry.', 'sawir-referral' ) );
		$this->settings_number_field( 'usage_limit', __( 'Uses per referral code', 'sawir-referral' ), __( 'Caps how often one advocate code can be used in total (leak protection). 0 for unlimited.', 'sawir-referral' ) );
		$this->settings_number_field( 'per_friend_limit', __( 'Uses per friend', 'sawir-referral' ), __( 'How many orders one friend can place with the same code, matched by account and by email (including +tag and Gmail-dot variants). 0 for unlimited.', 'sawir-referral' ) );

		echo '<tr><th scope="row">' . esc_html__( 'New customers only', 'sawir-referral' ) . '</th><td><label>';
		echo '<input type="checkbox" name="' . esc_attr( SWRF_SETTINGS_OPTION ) . '[new_customer_only]" value="1"' . checked( $s['new_customer_only'], 1, false ) . ' /> ';
		echo esc_html__( 'Only customers without a previous order (by account or billing email) can use a referral code.', 'sawir-referral' );
		echo '</label></td></tr>';

		echo '</table>';
		echo '<p class="description">' . esc_html__( 'Changes to the friend discount and usage limits are applied to all existing referral codes in the background.', 'sawir-referral' ) . '</p>';
		submit_button();
		echo '</form>';
	}

	/**
	 * One number field row.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Field label.
	 * @param string $desc  Description.
	 * @param string $step  Input step.
	 */
	private function settings_number_field( $key, $label, $desc = '', $step = '1' ) {
		$s = $this->settings();
		echo '<tr><th scope="row"><label for="swrf-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input type="number" id="swrf-' . esc_attr( $key ) . '" name="' . esc_attr( SWRF_SETTINGS_OPTION . '[' . $key . ']' ) . '" value="' . esc_attr( $s[ $key ] ) . '" step="' . esc_attr( $step ) . '" min="0" class="small-text" />';
		if ( $desc ) {
			echo '<p class="description">' . esc_html( $desc ) . '</p>';
		}
		echo '</td></tr>';
	}
}

Sawir_Referral_For_WooCommerce::instance();

register_activation_hook( __FILE__, array( 'Sawir_Referral_For_WooCommerce', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Sawir_Referral_For_WooCommerce', 'deactivate' ) );
