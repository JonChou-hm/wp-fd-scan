<?php
/**
 * Inboxy Abandoned Carts Tracker
 *
 * Tracks cart abandonment and sends webhooks to Inboxy
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Owns the custom `wp_inboxy_abandoned_carts` table: captures in-progress
 * WooCommerce checkouts (with explicit consent), detects abandonment on a
 * WP-Cron sweep, sends the signed webhook to Inboxy, serves single-use
 * recovery links, and enforces the retention sweep.
 */
class Inboxy_Abandoned_Carts {

	/**
	 * Fully-prefixed name of this plugin's custom table (e.g. wp_inboxy_abandoned_carts).
	 *
	 * @var string
	 */
	private $table_name;

	/**
	 * Abandonment timeout in minutes (default: 15 minutes)
	 */
	const ABANDONMENT_TIMEOUT = 15;

	/** Retry failed Inboxy deliveries every 15 minutes. */
	const WEBHOOK_RETRY_MINUTES = 15;

	/** Recovery links expire after 30 days. */
	const RECOVERY_TTL_DAYS = 30;

	/**
	 * WP-LIFECYCLE-001: retention for stored cart PII (emails, phones, names,
	 * IPs, user agents). `cleanup_old_carts()` existed but had NO CALLER, so
	 * this 90-day retention was documentation, not behaviour — every abandoned
	 * cart ever captured was still in the merchant's database.
	 */
	const RETENTION_DAYS = 90;

	/**
	 * Version of the consent wording. Bump whenever the default label in
	 * `consent_text()` changes, so an old ConsentLog row still evidences the
	 * exact wording the shopper agreed to. Version 2 also requires tracking
	 * opt-in at capture time before recording an IP address or browser.
	 */
	const CONSENT_VERSION = '2';

	/** Marker for the once-a-day retention sweep. */
	const CLEANUP_MARKER_OPTION = 'inboxy_wc_last_cart_cleanup';

	/** Cart identifier held in the shopper's WooCommerce session. */
	const SESSION_KEY = 'inboxy_cart_session';

	/**
	 * The consent checkbox on the block Checkout (Additional Checkout Fields
	 * API, WooCommerce 8.9+). Same wording as the classic box.
	 */
	const BLOCK_CONSENT_FIELD = 'inboxy/cart-reminder-consent';

	/**
	 * WooCommerce-session key holding this checkout's block consent:
	 * [ cart-session id, consent time ]. Set by a tick, cleared by an untick.
	 */
	const BLOCK_CONSENT_SESSION_KEY = 'inboxy_block_consent';

	/** Order meta: the cart session the block Checkout placed this order from. */
	const ORDER_SESSION_META = '_inboxy_cart_session';

	/** Order meta: a quick-buy order already closed its cart (inboxy_cart_order_placed). */
	const ORDER_CLOSED_META = '_inboxy_cart_closed';

	/** Action Scheduler group for the abandonment sweep. */
	const AS_GROUP = 'inboxy-for-woocommerce';

	/** Only one sweep runs at a time (WP-Cron and Action Scheduler both run it). */
	const SWEEP_LOCK_OPTION = 'inboxy_wc_cart_sweep_lock';

	/**
	 * Whether WooCommerce is rendering the classic checkout's billing fields
	 * right now (the consent box goes under the phone field only there).
	 *
	 * @var bool
	 */
	private $in_checkout_billing = false;

	/**
	 * Whether this request already printed the consent box under the phone.
	 *
	 * @var bool
	 */
	private $consent_printed = false;

	/**
	 * Constructor
	 */
	public function __construct() {
		global $wpdb;
		$this->table_name = $wpdb->prefix . 'inboxy_abandoned_carts';
	}

	/**
	 * Initialize hooks
	 */
	public function init() {
		// Register the custom interval before asking WP-Cron to use it.
		add_filter( 'cron_schedules', array( $this, 'add_cron_interval' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- the 5-minute interval is deliberate: abandoned-cart detection and webhook retry both need finer granularity than WordPress' built-in schedules offer.

		// Track checkout field updates via AJAX.
		add_action( 'wp_ajax_inboxy_track_checkout', array( $this, 'ajax_track_checkout' ) );
		add_action( 'wp_ajax_nopriv_inboxy_track_checkout', array( $this, 'ajax_track_checkout' ) );

		// Track when order is completed (remove from abandoned).
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'order_completed' ), 10, 1 );
		add_action( 'woocommerce_payment_complete', array( $this, 'order_completed' ), 10, 1 );

		// WP-BUG-001: render an explicit consent checkbox inside the checkout
		// form and only capture abandoned-cart PII when consent is given.
		// 2.1.3 (B4): right under the phone field, where the shopper types the
		// number the reminder goes to. A checkout without a phone field keeps
		// it above the Place order button.
		add_filter( 'woocommerce_form_field', array( $this, 'consent_after_phone' ), 10, 2 );
		add_action( 'woocommerce_before_checkout_billing_form', array( $this, 'enter_billing_form' ) );
		add_action( 'woocommerce_after_checkout_billing_form', array( $this, 'leave_billing_form' ) );
		add_action( 'woocommerce_review_order_before_submit', array( $this, 'render_consent_fallback' ) );

		// 2.1.3 (B3): the block Checkout. A consent checkbox through the
		// Additional Checkout Fields API, and capture on the server when the
		// block sends the shopper's details (no page script).
		if ( did_action( 'woocommerce_init' ) ) {
			$this->register_block_consent_field();
		} else {
			add_action( 'woocommerce_init', array( $this, 'register_block_consent_field' ) );
		}
		// The block sends the address (phone, names) to cart/update-customer
		// and the contact section (email, this checkbox) to PATCH /checkout:
		// woocommerce_store_api_checkout_update_draft before a draft order
		// exists (WooCommerce 10.8+), update_order_from_request after.
		add_action( 'woocommerce_store_api_cart_update_customer_from_request', array( $this, 'capture_from_store_api' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_draft', array( $this, 'capture_from_checkout_request' ), 10, 1 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'capture_from_checkout_order_request' ), 10, 2 );
		// A block order closes its cart once it is paid or held for payment
		// (COD, bank transfer); a declined card leaves it open for a reminder.
		add_action( 'woocommerce_order_status_changed', array( $this, 'order_status_changed' ), 10, 3 );
		// An emptied cart is the end of that checkout: its tick is forgotten,
		// so the next person on a shared browser has to tick again.
		add_action( 'woocommerce_cart_emptied', array( $this, 'cart_emptied' ), 10, 0 );
		// A cart changed after it was saved (an item removed, restored with
		// Undo, a quantity changed): the unsent snapshot follows the cart, so
		// a reminder never quotes or restores what the shopper took out.
		add_action( 'woocommerce_cart_item_removed', array( $this, 'refresh_session_snapshot' ), 20, 0 );
		add_action( 'woocommerce_cart_item_restored', array( $this, 'restore_session_snapshot' ), 20, 0 );
		add_action( 'woocommerce_after_cart_item_quantity_update', array( $this, 'refresh_session_snapshot' ), 20, 0 );

		// 2.1.3 (B7): quick-buy and product-page order forms that skip the
		// checkout report their shopper here (see readme, "Developers").
		add_action( 'inboxy_capture_cart', array( $this, 'capture_from_hook' ), 10, 1 );
		add_action( 'inboxy_cart_order_placed', array( $this, 'form_order_placed' ), 10, 1 );

		// Enqueue in the footer when the classic checkout form is rendered.
		add_action( 'woocommerce_after_checkout_form', array( $this, 'enqueue_tracking_script' ) );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'end_session' ), 20 );

		// Restore a saved cart when the customer follows its recovery URL.
		// Run before WooCommerce's own empty-checkout redirect (priority 10),
		// otherwise a brand-new recovery session is bounced to /cart/ before
		// we can repopulate it.
		add_action( 'template_redirect', array( $this, 'maybe_restore_cart' ), 1 );

		// Schedule cron job to check for abandoned carts.
		add_action( 'inboxy_check_abandoned_carts', array( $this, 'check_abandoned_carts' ) );

		// Register cron schedule.
		if ( ! wp_next_scheduled( 'inboxy_check_abandoned_carts' ) ) {
			wp_schedule_event( time(), 'every_five_minutes', 'inboxy_check_abandoned_carts' );
		}

		// 2.1.3 (B6): also through WooCommerce's Action Scheduler, which runs
		// its queue from admin requests and its own runner too, so a quiet
		// store does not wait for its next shopper's visit as long.
		add_action( 'action_scheduler_init', array( $this, 'schedule_action_scheduler' ) );
		if ( did_action( 'action_scheduler_init' ) ) {
			$this->schedule_action_scheduler();
		}
	}

	/**
	 * Keep one recurring Action Scheduler action for the sweep. Checked at
	 * most once an hour (a marker transient), so ordinary page loads do not
	 * query the actions table.
	 *
	 * @return void
	 */
	public function schedule_action_scheduler() {
		if ( ! function_exists( 'as_schedule_recurring_action' ) || ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}
		if ( get_transient( 'inboxy_wc_cart_as_checked' ) ) {
			return;
		}
		set_transient( 'inboxy_wc_cart_as_checked', 1, HOUR_IN_SECONDS );
		if ( ! as_has_scheduled_action( 'inboxy_check_abandoned_carts', array(), self::AS_GROUP ) ) {
			as_schedule_recurring_action( time() + 60, 5 * MINUTE_IN_SECONDS, 'inboxy_check_abandoned_carts', array(), self::AS_GROUP );
		}
	}

	/**
	 * Remove the sweep from Action Scheduler (disconnect, deactivate, uninstall).
	 *
	 * @return void
	 */
	public static function unschedule_action_scheduler() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'inboxy_check_abandoned_carts', array(), self::AS_GROUP );
		}
		delete_transient( 'inboxy_wc_cart_as_checked' );
	}

	/**
	 * Add custom cron interval.
	 *
	 * @param array $schedules Existing WP-Cron schedules, keyed by interval name, as passed by the cron_schedules filter.
	 * @return array The same schedules with 'every_five_minutes' added.
	 */
	public function add_cron_interval( $schedules ) {
		$schedules['every_five_minutes'] = array(
			'interval' => 300, // 5 minutes.
			'display'  => __( 'Every Five Minutes', 'inboxy-for-woocommerce' ),
		);
		return $schedules;
	}

	/**
	 * Create database table
	 */
	public static function create_table() {
		global $wpdb;
		$table_name      = $wpdb->prefix . 'inboxy_abandoned_carts';
		$charset_collate = $wpdb->get_charset_collate();

		// WP-LIFECYCLE-001: this MUST read `CREATE TABLE`, not
		// `CREATE TABLE IF NOT EXISTS`. dbDelta extracts the table name with
		// `preg_match('|CREATE TABLE ([^ ]*)|')`, so with `IF NOT EXISTS` it
		// captures the literal string "IF" and never emits a single ALTER —
		// meaning every column added after the first release silently failed
		// to appear on existing installs. dbDelta already creates the table
		// only when it is missing, so `IF NOT EXISTS` bought nothing and cost
		// every future migration.
		$sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            session_id varchar(255) NOT NULL,
            email varchar(255) DEFAULT NULL,
            phone varchar(50) DEFAULT NULL,
            first_name varchar(100) DEFAULT NULL,
            last_name varchar(100) DEFAULT NULL,
            cart_contents longtext NOT NULL,
            cart_total decimal(10,2) NOT NULL DEFAULT 0,
            currency varchar(10) NOT NULL DEFAULT 'USD',
            status varchar(20) NOT NULL DEFAULT 'active',
            checkout_url varchar(500) DEFAULT NULL,
            recovery_url varchar(500) DEFAULT NULL,
            recovery_token_hash char(64) DEFAULT NULL,
            ip_address varchar(45) DEFAULT NULL,
            user_agent text DEFAULT NULL,
            consent_given tinyint(1) NOT NULL DEFAULT 0,
            consent_at datetime DEFAULT NULL,
            consent_text varchar(500) DEFAULT NULL,
            consent_source varchar(60) DEFAULT NULL,
            consent_version varchar(20) DEFAULT NULL,
            consent_revision bigint(20) unsigned NOT NULL DEFAULT 0,
            webhook_sent tinyint(1) NOT NULL DEFAULT 0,
            webhook_sent_at datetime DEFAULT NULL,
            webhook_attempts int unsigned NOT NULL DEFAULT 0,
            webhook_last_attempt_at datetime DEFAULT NULL,
            webhook_last_error varchar(500) DEFAULT NULL,
            recovered tinyint(1) NOT NULL DEFAULT 0,
            recovered_order_id bigint(20) DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            abandoned_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY session_id (session_id),
            KEY email (email),
            KEY status (status),
            KEY webhook_sent (webhook_sent),
            KEY recovery_token_hash (recovery_token_hash),
            KEY created_at (created_at)
        ) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Drop database table.
	 */
	public static function drop_table() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'inboxy_abandoned_carts';
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name ) );
	}

	/**
	 * Render the abandoned-cart consent checkbox inside the checkout form.
	 *
	 * @param string $placed Placement in the billing form or order review.
	 */
	public function render_consent_checkbox( $placed = 'phone' ) {
		$label = $this->consent_text();
		?>
		<p class="form-row inboxy-cart-consent" id="inboxy_marketing_consent_field">
			<input type="hidden" name="inboxy_consent_placed" value="<?php echo esc_attr( 'review' === $placed ? 'review' : 'phone' ); ?>" />
			<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
				<input type="checkbox"
						class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox"
						name="inboxy_marketing_consent"
						id="inboxy_marketing_consent"
						value="1" />
				<span><?php echo esc_html( $label ); ?></span>
			</label>
		</p>
		<?php
	}

	/**
	 * The classic checkout is printing its billing fields.
	 *
	 * @return void
	 */
	public function enter_billing_form() {
		$this->in_checkout_billing = true;
		$this->consent_printed     = false;
	}

	/**
	 * The classic checkout finished its billing fields.
	 *
	 * @return void
	 */
	public function leave_billing_form() {
		// A theme whose billing template prints the phone without
		// woocommerce_form_field() never reached consent_after_phone(): the
		// box goes at the end of the billing fields instead of nowhere.
		if ( $this->in_checkout_billing && ! $this->consent_printed ) {
			$this->consent_printed = true;
			$this->render_consent_checkbox();
		}
		$this->in_checkout_billing = false;
	}

	/**
	 * Print the consent box right after the checkout's billing phone field
	 * (2.1.3, B4). Only inside the classic checkout's billing form: the same
	 * field is rendered on My Account → Addresses, which is not a checkout.
	 *
	 * @param string $field The field's HTML.
	 * @param string $key   The field key.
	 * @return string
	 */
	public function consent_after_phone( $field, $key ) {
		if ( ! $this->in_checkout_billing || 'billing_phone' !== $key ) {
			return $field;
		}
		$this->consent_printed = true;
		ob_start();
		$this->render_consent_checkbox();
		return $field . ob_get_clean();
	}

	/**
	 * The old place, above the Place order button, for a checkout whose
	 * billing form has no phone field (a checkout field editor removed it).
	 * Decided from the field list, not from what this request printed: the
	 * order review is re-rendered by AJAX without the billing form, and a
	 * second box there would be a duplicate.
	 *
	 * @return void
	 */
	public function render_consent_fallback() {
		if ( $this->consent_printed ) {
			return;
		}
		// The order review is re-rendered by AJAX (update_order_review)
		// without the billing form. The form it posts says where the box is:
		// already under the phone means no second one here.
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			// Read-only: WooCommerce verified its own nonce for this request.
			$posted = isset( $_POST['post_data'] ) ? (string) wp_unslash( $_POST['post_data'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( false !== strpos( $posted, 'inboxy_consent_placed=phone' ) ) {
				return;
			}
		}
		$this->render_consent_checkbox( 'review' );
	}

	/**
	 * The exact wording the shopper is asked to agree to.
	 *
	 * WP-CONSENT-001: resolved SERVER-SIDE at both render and capture time.
	 * The browser is never asked what the label said — a client-supplied
	 * "consent text" is not evidence of anything, since the same crafted
	 * request that fakes the checkbox can fake the wording it claims to have
	 * agreed to.
	 */
	private function consent_text() {
		/**
		 * Filters the consent checkbox label shown at checkout and stored
		 * verbatim on the cart record as evidence of what the shopper agreed to.
		 *
		 * @since 2.0.0
		 *
		 * @param string $label Default consent wording, in English.
		 */
		return (string) apply_filters(
			'inboxy_abandoned_cart_consent_label',
			__( 'Save my details so you can remind me if I do not finish checking out.', 'inboxy-for-woocommerce' )
		);
	}

	/** Load the asset only for a classic checkout with a WooCommerce session. */
	public function enqueue_tracking_script() {
		$session_id = $this->current_or_new_session_id();
		if ( '' === $session_id ) {
			return;
		}
		wp_enqueue_script( 'inboxy-cart-checkout', INBOXY_WC_PLUGIN_URL . 'assets/js/checkout.js', array( 'jquery' ), INBOXY_WC_VERSION, true );
		wp_localize_script(
			'inboxy-cart-checkout',
			'inboxyCheckout',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'inboxy_track_checkout_' . $session_id ),
				'sessionId' => $session_id,
			)
		);
	}

	/** Return the current cart identifier without opening a new cart. */
	private function current_session_id() {
		return WC()->session ? (string) WC()->session->get( self::SESSION_KEY ) : '';
	}

	/** Use one WooCommerce session for classic checkout, blocks and quick-buy. */
	private function current_or_new_session_id() {
		$session = WC()->session;
		if ( ! $session ) {
			return '';
		}
		$id = $this->current_session_id();
		if ( '' === $id || $this->session_has_ended( $id ) ) {
			$id = wp_generate_uuid4();
			$session->set( self::SESSION_KEY, $id );
			$session->__unset( self::BLOCK_CONSENT_SESSION_KEY );
			$this->forget_stored_block_consent();
		}
		return $id;
	}

	/**
	 * Clear the block consent value WooCommerce kept for this browser (it
	 * saves order-location fields in the customer session before a draft
	 * order exists), so it is never resubmitted for the next cart.
	 *
	 * @return void
	 */
	private function forget_stored_block_consent() {
		$customer = function_exists( 'WC' ) && isset( WC()->customer ) && is_object( WC()->customer ) ? WC()->customer : null;
		if ( ! $customer || ! is_callable( array( $customer, 'delete_meta_data' ) ) ) {
			return;
		}
		$customer->delete_meta_data( '_wc_other/' . self::BLOCK_CONSENT_FIELD );
		if ( is_callable( array( $customer, 'save' ) ) ) {
			$customer->save();
		}
	}

	/** End the checkout without carrying the shopper's answer into a later cart. */
	public function end_session() {
		if ( WC()->session ) {
			WC()->session->__unset( self::SESSION_KEY );
			WC()->session->__unset( self::BLOCK_CONSENT_SESSION_KEY );
		}
		$this->forget_stored_block_consent();
	}

	/**
	 * Whether this session id's cart was already turned into an order: the
	 * newest cart row under it is recovered (a later capture would have
	 * opened a newer row).
	 *
	 * @param string $session_id The cart id from the WooCommerce session.
	 * @return bool
	 */
	private function session_has_ended( $session_id ) {
		global $wpdb;
		$latest = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT status FROM %i WHERE session_id = %s AND status IN ('active', 'abandoned', 'recovered') ORDER BY updated_at DESC, id DESC LIMIT 1",
				$this->table_name,
				$session_id
			)
		);
		return 'recovered' === $latest;
	}

	/**
	 * A consent time (ms, the browser's clock) posted by the checkout script.
	 *
	 * @param string $key The $_POST field.
	 * @return int 0 when absent or malformed.
	 */
	private static function posted_revision( $key ) {
		// The nonce was verified by the caller (ajax_track_checkout).
		$raw = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return preg_match( '/^\d{1,15}$/', $raw ) ? (int) $raw : 0;
	}

	/**
	 * The newest consent withdrawal recorded for a session, or 0.
	 *
	 * @param string $session_id The visitor's cart-session id.
	 * @return int
	 */
	private function withdrawn_revision( $session_id ) {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(consent_revision) FROM %i WHERE session_id = %s AND status = 'withdrawn'",
				$this->table_name,
				$session_id
			)
		);
	}

	/**
	 * Delete the undelivered carts saved under consent given no later than
	 * $revision. Delivered rows are left alone; they are Inboxy's now.
	 *
	 * @param string $session_id The visitor's cart-session id.
	 * @param int    $revision   The withdrawal's consent time.
	 * @return void
	 */
	private function forget_carts_before( $session_id, $revision ) {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM %i WHERE session_id = %s AND webhook_sent = 0 AND status IN ('active', 'abandoned') AND consent_revision <= %d",
				$this->table_name,
				$session_id,
				$revision
			)
		);
	}

	/**
	 * Forget the carts a shopper saved under consent they have now withdrawn,
	 * and remember the withdrawal.
	 *
	 * The withdrawal is kept as a `withdrawn` row with no personal data, so a
	 * capture that was already in flight (sent while the box was ticked,
	 * answered after the untick) is refused instead of saving the cart again,
	 * and the abandonment sweep skips a row it read before the untick. Only
	 * rows not yet delivered to Inboxy are removed: those are the ones the
	 * sweep would otherwise send.
	 *
	 * @param string $session_id The visitor's cart-session id.
	 * @param int    $revision   When consent was withdrawn (ms); 0 means now.
	 * @return void
	 */
	private function withdraw_consent( $session_id, $revision ) {
		global $wpdb;
		if ( $revision <= 0 ) {
			$revision = (int) floor( microtime( true ) * 1000 );
		}
		$now = current_time( 'mysql' );

		// Record the withdrawal first, then delete. A capture writes its row
		// first, then looks for a withdrawal; whichever runs second sees the
		// other's write, so no interleaving leaves a sendable cart.
		$marker = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE session_id = %s AND status = 'withdrawn' ORDER BY id DESC LIMIT 1",
				$this->table_name,
				$session_id
			)
		);
		if ( $marker ) {
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET consent_revision = %d, updated_at = %s WHERE id = %d AND consent_revision < %d',
					$this->table_name,
					$revision,
					$now,
					(int) $marker,
					$revision
				)
			);
		} else {
			$wpdb->insert(
				$this->table_name,
				array(
					'session_id'       => $session_id,
					'cart_contents'    => '[]',
					'status'           => 'withdrawn',
					'consent_given'    => 0,
					'consent_revision' => $revision,
					'created_at'       => $now,
					'updated_at'       => $now,
				)
			);
		}
		$this->forget_carts_before( $session_id, $revision );
	}

	/**
	 * AJAX handler for tracking checkout.
	 *
	 * WP-BUG-001: the nonce is verified, and capture is refused unless the
	 * customer gave explicit consent AND the form is meaningfully completed
	 * (a valid email or phone plus at least one more identifying field). These checks
	 * are enforced server-side so a crafted request that skips the JS gate
	 * still cannot persist PII without consent.
	 *
	 * @see Tickets/37-WordPress-Plugin/WP-BUG-001-abandoned-cart-checkout-tracking-leaks-pii-to-admin-ajax.md
	 */
	public function ajax_track_checkout() {
		$session_id = WC()->session ? WC()->session->get( self::SESSION_KEY ) : '';
		check_ajax_referer( 'inboxy_track_checkout_' . $session_id, 'nonce' );
		if ( ! $session_id || sanitize_text_field( wp_unslash( $_POST['session_id'] ?? '' ) ) !== $session_id ) {
			wp_send_json_error( 'Checkout session expired.', 403 );
		}

		// WP-BUG-001: explicit consent is the lawful basis for capture.
		$consent = isset( $_POST['consent'] ) && '1' === $_POST['consent'];
		if ( ! $consent ) {
			// An unticked box is also a withdrawal of consent given earlier
			// on this checkout: nothing saved under it may still be sent.
			$withdrawn = sanitize_text_field( wp_unslash( $_POST['session_id'] ?? '' ) );
			if ( '' !== $withdrawn ) {
				$revision = self::posted_revision( 'consent_rev' );
				// A cart this session saved through a server-clock door (the
				// block Checkout, a quick-buy form) is withdrawn at least as of
				// now, whatever this browser's clock says.
				if ( $this->has_server_clock_cart( $withdrawn ) ) {
					$revision = max( $revision, (int) floor( microtime( true ) * 1000 ) );
				}
				$this->withdraw_consent( $withdrawn, $revision );
			}
			wp_send_json_error( 'Consent required' );
		}

		// When this capture's consent was given. A capture whose consent is not
		// newer than the session's last withdrawal arrived late: refuse it.
		$result = $this->capture(
			sanitize_text_field( wp_unslash( $_POST['session_id'] ?? '' ) ),
			array(
				'email'      => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
				'phone'      => sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ),
				'first_name' => sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) ),
				'last_name'  => sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) ),
			),
			self::posted_revision( 'consent_rev' ),
			'woocommerce_checkout'
		);
		if ( true === $result ) {
			wp_send_json_success( 'Cart tracked' );
		}
		wp_send_json_error( $result );
	}

	/**
	 * Whether the session holds a consented cart saved through a door that
	 * stamps consent with the server clock (anything but the classic script).
	 *
	 * @param string $session_id The cart-session id.
	 * @return bool
	 */
	private function has_server_clock_cart( $session_id ) {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE session_id = %s AND consent_given = 1 AND status IN ('active', 'abandoned') AND consent_source <> 'woocommerce_checkout'",
				$this->table_name,
				$session_id
			)
		) > 0;
	}

	/**
	 * Save (or refresh) the cart of a shopper who consented. One function for
	 * every door: the classic checkout's script, the block Checkout's Store
	 * API requests and the public `inboxy_capture_cart` hook (2.1.3).
	 *
	 * WP-BUG-001: refused unless the form is meaningfully completed (a valid
	 * email or phone plus at least one more identifying field) and no
	 * withdrawal is newer than this consent. The caller has established
	 * consent; this never records a cart without it.
	 *
	 * @param string     $session_id The cart-session id.
	 * @param array      $fields     email, phone, first_name, last_name.
	 * @param int        $revision   When the consent behind it was given (ms).
	 * @param string     $source     Where consent was given (consent_source; starts with "woocommerce").
	 * @param array|null $items      Products as [product_id, variation_id, quantity] rows; null = the WooCommerce cart.
	 * @param string     $text       The consent wording the shopper saw; '' = this plugin's own label.
	 * @return true|string True when saved, else why not (the AJAX answer).
	 */
	private function capture( $session_id, array $fields, $revision, $source, $items = null, $text = '' ) {
		$session_id = sanitize_text_field( (string) $session_id );
		$email      = sanitize_email( (string) ( $fields['email'] ?? '' ) );
		$phone      = sanitize_text_field( (string) ( $fields['phone'] ?? '' ) );
		$first_name = sanitize_text_field( (string) ( $fields['first_name'] ?? '' ) );
		$last_name  = sanitize_text_field( (string) ( $fields['last_name'] ?? '' ) );

		$phone_digits = preg_replace( '/\D/', '', $phone );
		$has_email    = ! empty( $email ) && is_email( $email );
		$has_phone    = strlen( $phone_digits ) >= 6;

		if ( empty( $session_id ) || ( ! $has_email && ! $has_phone ) ) {
			return 'Missing required fields';
		}

		// WP-BUG-001: don't persist on a lone handle typed mid-keystroke.
		if ( empty( $first_name ) && empty( $last_name ) && ! ( $has_email && $has_phone ) ) {
			return 'Insufficient details';
		}

		if ( $this->withdrawn_after( $session_id, $revision ) ) {
			return 'Consent withdrawn';
		}

		$snapshot = null === $items ? $this->cart_snapshot() : $this->items_snapshot( $items );
		if ( null === $snapshot ) {
			return 'Cart is empty';
		}
		list( $cart_contents, $cart_total ) = $snapshot;
		$currency                           = get_woocommerce_currency();

		// Generate recovery URL.
		$recovery_token = wp_generate_uuid4();
		$recovery_url   = add_query_arg(
			array(
				'inboxy_recover' => $recovery_token,
				'session'        => $session_id,
			),
			wc_get_checkout_url()
		);

		// Save or update cart.
		global $wpdb;
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, status FROM %i WHERE session_id = %s AND status IN ('active', 'abandoned') ORDER BY created_at DESC LIMIT 1",
				$this->table_name,
				$session_id
			)
		);

		$share_tracking = Inboxy_Consent::is_enabled( 'share_tracking_data' );
		$text           = '' !== (string) $text ? sanitize_text_field( (string) $text ) : $this->consent_text();
		$data           = array(
			'session_id'          => $session_id,
			'email'               => $email,
			'phone'               => $phone,
			'first_name'          => $first_name,
			'last_name'           => $last_name,
			'cart_contents'       => wp_json_encode( $cart_contents ),
			'cart_total'          => $cart_total,
			'currency'            => $currency,
			'checkout_url'        => wc_get_checkout_url(),
			'recovery_url'        => $recovery_url,
			'recovery_token_hash' => hash( 'sha256', $recovery_token ),
			'ip_address'          => $share_tracking ? $this->get_client_ip() : null,
			'user_agent'          => $share_tracking ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) : null,
			'updated_at'          => current_time( 'mysql' ),
			// WP-CONSENT-001: the answer to the consent question is now KEPT.
			// It used to be checked here and then discarded, so the webhook
			// that eventually triggered a recovery message carried no evidence
			// of a lawful basis and Inboxy fired unconditionally.
			'consent_given'       => 1,
			'consent_at'          => current_time( 'mysql' ),
			'consent_text'        => substr( $text, 0, 500 ),
			'consent_source'      => substr( sanitize_key( $source ), 0, 60 ),
			'consent_version'     => self::CONSENT_VERSION,
			'consent_revision'    => $revision,
		);

		if ( $existing ) {
			// Customer activity means the cart is active again. Reset
			// delivery state so a later abandonment is emitted as a new
			// snapshot rather than silently suppressed forever.
			$data['status']             = 'active';
			$data['abandoned_at']       = null;
			$data['webhook_sent']       = 0;
			$data['webhook_sent_at']    = null;
			$data['webhook_last_error'] = null;
			$wpdb->update(
				$this->table_name,
				$data,
				array( 'id' => $existing->id )
			);
		} else {
			// Insert new cart.
			$data['status']     = 'active';
			$data['created_at'] = current_time( 'mysql' );
			$wpdb->insert( $this->table_name, $data );
		}

		// A withdrawal that landed while this request ran: undo the write.
		if ( $this->withdrawn_after( $session_id, $revision ) ) {
			$this->forget_carts_before( $session_id, $this->withdrawn_revision( $session_id ) );
			return 'Consent withdrawn';
		}

		return true;
	}

	/**
	 * The WooCommerce cart as stored rows and its total, or null when empty.
	 *
	 * @return array|null [ rows, total ].
	 */
	private function cart_snapshot() {
		$cart = WC()->cart;
		if ( ! $cart || $cart->is_empty() ) {
			return null;
		}

		$cart_contents = array();
		foreach ( $cart->get_cart() as $cart_item ) {
			$product         = $cart_item['data'];
			$cart_contents[] = array(
				'product_id'   => $cart_item['product_id'],
				'variation_id' => $cart_item['variation_id'] ?? 0,
				'name'         => $product->get_name(),
				'quantity'     => $cart_item['quantity'],
				'price'        => $product->get_price(),
				'subtotal'     => $cart_item['line_subtotal'],
				'image'        => wp_get_attachment_url( $product->get_image_id() ),
				'sku'          => $product->get_sku(),
			);
		}
		return array( $cart_contents, $cart->get_cart_contents_total() );
	}

	/**
	 * Products a form names (the public hook), as stored rows and their
	 * total, or null when none of them exists.
	 *
	 * @param array $items Rows of product_id, variation_id, quantity.
	 * @return array|null [ rows, total ].
	 */
	private function items_snapshot( array $items ) {
		$cart_contents = array();
		$total         = 0.0;
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$product_id   = absint( $item['product_id'] ?? 0 );
			$variation_id = absint( $item['variation_id'] ?? 0 );
			$quantity     = max( 1, absint( $item['quantity'] ?? 1 ) );
			$product      = function_exists( 'wc_get_product' ) ? wc_get_product( $variation_id ? $variation_id : $product_id ) : null;
			if ( ! $product_id || ! $product ) {
				continue;
			}
			$price           = (float) $product->get_price();
			$total          += $price * $quantity;
			$cart_contents[] = array(
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
				'name'         => $product->get_name(),
				'quantity'     => $quantity,
				'price'        => $product->get_price(),
				'subtotal'     => $price * $quantity,
				'image'        => wp_get_attachment_url( $product->get_image_id() ),
				'sku'          => $product->get_sku(),
			);
		}
		return $cart_contents ? array( $cart_contents, $total ) : null;
	}

	/**
	 * Register the block Checkout's consent checkbox (2.1.3, B3). Location
	 * `order`: the value lives on this order only. A `contact` field would be
	 * saved on the customer, restored ticked on their next checkout and shown
	 * under My Account, so a tick given once would speak for every later
	 * cart. WooCommerce 8.9+; older stores have no block consent and so no
	 * block capture.
	 *
	 * @return void
	 */
	public function register_block_consent_field() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		try {
			woocommerce_register_additional_checkout_field(
				array(
					'id'       => self::BLOCK_CONSENT_FIELD,
					'label'    => $this->consent_text(),
					'location' => 'order',
					'type'     => 'checkbox',
					'required' => false,
				)
			);
		} catch ( Throwable $e ) {
			Inboxy_Log::debug( 'Block checkout consent field not registered - ' . $e->getMessage() );
			return;
		}
	}

	/**
	 * The block Checkout sent the shopper's address (Store API
	 * `cart/update-customer`, also inside a `batch`). The consent answer
	 * travels separately (PATCH /checkout), so here it is the one kept on the
	 * customer or the draft order; without a kept "yes" nothing is saved.
	 *
	 * @param WC_Customer     $customer The customer the request just updated.
	 * @param WP_REST_Request $request  The Store API request.
	 * @return void
	 */
	public function capture_from_store_api( $customer, $request ) {
		$asked = $this->requested_consent( $request );
		if ( null !== $asked ) {
			$this->block_capture( $customer, $asked );
			return;
		}
		// No answer in this request (the address travels on its own): the
		// tick given earlier in THIS checkout, remembered in the WooCommerce
		// session with its own time. Never a value kept on the customer from
		// an earlier checkout or from My Account. A withdrawal since then
		// wins, because capture() refuses consent older than a withdrawal.
		$session_id = $this->current_or_new_session_id();
		if ( '' === $session_id ) {
			return;
		}
		$given = $this->block_consent_given( $session_id );
		if ( $given > 0 ) {
			$this->block_capture( $customer, true, $given );
		}
	}

	/**
	 * When this checkout's block consent was given (ms), or 0.
	 *
	 * @param string $session_id The cart-session id it must belong to.
	 * @return int
	 */
	private function block_consent_given( $session_id ) {
		$wc_session = function_exists( 'WC' ) && isset( WC()->session ) && is_object( WC()->session ) ? WC()->session : null;
		if ( ! $wc_session ) {
			return 0;
		}
		$kept = $wc_session->get( self::BLOCK_CONSENT_SESSION_KEY );
		if ( ! is_array( $kept ) || ( $kept[0] ?? '' ) !== $session_id ) {
			return 0;
		}
		return (int) ( $kept[1] ?? 0 );
	}

	/**
	 * The WooCommerce cart was emptied: forget this checkout's block tick,
	 * WooCommerce's stored copy of the box, and the session's undelivered
	 * saved cart.
	 *
	 * @return void
	 */
	public function cart_emptied() {
		$session_id = $this->current_session_id();
		if ( '' !== $session_id ) {
			$this->remember_block_consent( $session_id, null );
			// Nothing left to remind about: the undelivered cart saved for
			// this session goes (a bought cart is already marked recovered
			// and stays; one Inboxy holds stays Inboxy's).
			$this->forget_carts_before( $session_id, PHP_INT_MAX );
		}
		$this->forget_stored_block_consent();
	}

	/**
	 * Bring this browser's unsent saved cart in line with the WooCommerce
	 * cart. An empty cart leaves an empty snapshot, which the sweep never
	 * sends; Undo fills it again. Consent and the shopper's details are not
	 * touched. Delivered carts are Inboxy's and stay as they are.
	 *
	 * @return void
	 */
	public function refresh_session_snapshot() {
		$this->sync_session_snapshot( false );
	}

	/**
	 * Undo restored an item: the snapshot the removal emptied is filled again.
	 *
	 * @return void
	 */
	public function restore_session_snapshot() {
		$this->sync_session_snapshot( true );
	}

	/**
	 * Rewrite the session's unsent checkout snapshot from the live cart.
	 *
	 * Only carts saved at a checkout (a quick-buy form's own items are its
	 * own). A snapshot emptied by removals is filled again only by Undo,
	 * never by later additions: on a shared browser those are someone else's.
	 *
	 * @param bool $refill Whether an emptied snapshot may be filled again.
	 * @return void
	 */
	private function sync_session_snapshot( $refill ) {
		$session_id = $this->current_session_id();
		if ( '' === $session_id || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$snapshot = $this->cart_snapshot();
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET cart_contents = %s, cart_total = %s, updated_at = updated_at WHERE session_id = %s AND webhook_sent = 0 AND consent_given = 1 AND status IN ('active', 'abandoned') AND consent_source IN ('woocommerce_checkout', 'woocommerce_block_checkout') AND ( %d = 1 OR cart_contents <> '[]' )",
				$this->table_name,
				wp_json_encode( null === $snapshot ? array() : $snapshot[0] ),
				null === $snapshot ? '0' : (string) $snapshot[1],
				$session_id,
				$refill ? 1 : 0
			)
		);
	}


	/**
	 * Remember (or forget) this checkout's block consent in the WooCommerce session.
	 *
	 * @param string   $session_id The cart-session id.
	 * @param int|null $revision   The consent time; null forgets it.
	 * @return void
	 */
	private function remember_block_consent( $session_id, $revision ) {
		$wc_session = function_exists( 'WC' ) && isset( WC()->session ) && is_object( WC()->session ) ? WC()->session : null;
		if ( ! $wc_session ) {
			return;
		}
		if ( null === $revision ) {
			// Only this cart session's: another checkout's tick stays.
			$kept = $wc_session->get( self::BLOCK_CONSENT_SESSION_KEY );
			if ( is_array( $kept ) && ( $kept[0] ?? '' ) === $session_id ) {
				$wc_session->__unset( self::BLOCK_CONSENT_SESSION_KEY );
			}
			return;
		}
		$wc_session->set( self::BLOCK_CONSENT_SESSION_KEY, array( $session_id, (int) $revision ) );
	}

	/**
	 * PATCH /checkout before a draft order exists: the contact section
	 * (email and the consent box) changed. Ticking captures, unticking
	 * withdraws.
	 *
	 * @param WP_REST_Request $request The Store API request.
	 * @return void
	 */
	public function capture_from_checkout_request( $request ) {
		$customer = function_exists( 'WC' ) && isset( WC()->customer ) ? WC()->customer : null;
		$this->block_capture( $customer, $this->requested_consent( $request ) );
	}

	/**
	 * PATCH /checkout with a draft order, and the final POST (also POST
	 * /checkout/{id}, paying an existing order).
	 *
	 * The final POST resubmits whatever the form holds, including a value
	 * WooCommerce restored, so it is not a tick: it captures only under a tick
	 * this checkout remembered, with that tick's own time (so an untick
	 * processed meanwhile still wins). An order placed from another cart
	 * session (paying it later from another browser) is left alone.
	 *
	 * @param WC_Order        $order   The draft order.
	 * @param WP_REST_Request $request The Store API request.
	 * @return void
	 */
	public function capture_from_checkout_order_request( $order, $request ) {
		$recorded = is_object( $order ) && is_callable( array( $order, 'get_meta' ) ) ? (string) $order->get_meta( self::ORDER_SESSION_META, true ) : '';
		$status   = is_object( $order ) && is_callable( array( $order, 'get_status' ) ) ? (string) $order->get_status() : 'checkout-draft';
		// Paying an existing order that this browser did not place
		// (POST /checkout/{id}: an order from before this version, made in
		// wp-admin, or placed from another cart session) is not a checkout of
		// this browser's cart: nothing is captured, withdrawn or recorded. A
		// retry after a declined payment reuses this browser's own order
		// (recorded session = this one), so its answers still count.
		$current = $this->current_session_id();
		if ( 'checkout-draft' !== $status && ( '' === $recorded || $recorded !== $current ) ) {
			return;
		}
		$session_id = $this->current_or_new_session_id();
		if ( '' === $session_id ) {
			return;
		}
		if ( '' !== $recorded && $recorded !== $session_id ) {
			return;
		}

		$asked    = $this->requested_consent( $request );
		$is_final = is_object( $request ) && method_exists( $request, 'get_method' ) && 'POST' === strtoupper( (string) $request->get_method() );
		if ( $is_final && true === $asked ) {
			$given = $this->block_consent_given( $session_id );
			if ( $given > 0 ) {
				$customer = function_exists( 'WC' ) && isset( WC()->customer ) ? WC()->customer : null;
				$this->block_capture( $customer, true, $given );
			}
		} else {
			$this->capture_from_checkout_request( $request );
		}

		// The order names its cart session, so paying for it closes exactly
		// that cart (order_status_changed), never another cart of the shopper.
		if ( '' === $recorded && is_object( $order ) && is_callable( array( $order, 'update_meta_data' ) ) ) {
			$order->update_meta_data( self::ORDER_SESSION_META, $session_id );
			if ( is_callable( array( $order, 'save_meta_data' ) ) ) {
				$order->save_meta_data();
			}
		}
	}

	/**
	 * Capture or withdraw for the block Checkout.
	 *
	 * @param WC_Customer|null $customer The shopper's WooCommerce customer.
	 * @param bool|null        $consent  The answer; null = this request says nothing.
	 * @param int              $revision When that consent was given (ms); 0 = now.
	 * @return void
	 */
	private function block_capture( $customer, $consent, $revision = 0 ) {
		if ( null === $consent || ! is_object( $customer ) ) {
			return;
		}
		$session_id = $this->current_or_new_session_id();
		if ( '' === $session_id ) {
			return;
		}
		// Server time is the consent time on this door: there is no browser
		// clock, and requests from one checkout arrive in order. A refresh
		// under kept consent passes that consent's own time instead.
		if ( $revision <= 0 ) {
			$revision = (int) floor( microtime( true ) * 1000 );
		}
		if ( ! $consent ) {
			// Always remembered, even with nothing saved yet. The block sends
			// the box only when it changes, so this is one row.
			$this->remember_block_consent( $session_id, null );
			$this->withdraw_consent( $session_id, $revision );
			return;
		}
		// A tick: remembered for this checkout, so the address that follows
		// (phone typed after ticking) is captured under it.
		if ( $this->block_consent_given( $session_id ) <= 0 ) {
			$this->remember_block_consent( $session_id, $revision );
		}
		// Billing details only: the shipping phone may be a gift recipient's,
		// who never agreed to anything. With «same as shipping» WooCommerce
		// copies the address into billing, so the usual case is covered.
		$this->capture(
			$session_id,
			array(
				'email'      => $customer->get_billing_email(),
				'phone'      => $customer->get_billing_phone(),
				'first_name' => $customer->get_billing_first_name(),
				'last_name'  => $customer->get_billing_last_name(),
			),
			$revision,
			'woocommerce_block_checkout'
		);
	}

	/**
	 * The consent answer a Store API request carries, or null.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return bool|null
	 */
	private function requested_consent( $request ) {
		$fields = is_object( $request ) && method_exists( $request, 'get_param' ) ? $request->get_param( 'additional_fields' ) : null;
		if ( is_array( $fields ) && array_key_exists( self::BLOCK_CONSENT_FIELD, $fields ) ) {
			return filter_var( $fields[ self::BLOCK_CONSENT_FIELD ], FILTER_VALIDATE_BOOLEAN );
		}
		return null;
	}

	/**
	 * Public capture for forms that skip the checkout (2.1.3, B7).
	 *
	 * A quick-buy popup or a product-page order form calls
	 * `do_action( 'inboxy_capture_cart', $args )` once the shopper typed a
	 * phone and ticked that form's own consent box, and
	 * `do_action( 'inboxy_cart_order_placed', $order_id )` when its order is
	 * created. Args: `consent` (true to save; false withdraws what this
	 * browser saved; anything else is ignored), `phone`, `email`,
	 * `first_name`, `last_name`, `items` (rows of product_id, variation_id,
	 * quantity; default the WooCommerce cart), `source` (a slug, stored as
	 * `woocommerce_form_<source>`) and `consent_text` (the label the form
	 * showed). Same rules and storage as the checkout; see the readme.
	 *
	 * @param array $args See above.
	 * @return void
	 */
	public function capture_from_hook( $args ) {
		if ( ! is_array( $args ) || ! array_key_exists( 'consent', $args ) ) {
			return;
		}
		// true saves, an explicit no withdraws, anything else (null, an
		// unset checkbox, junk) is no answer and changes nothing.
		if ( null === $args['consent'] || '' === $args['consent'] ) {
			return;
		}
		$answer = is_bool( $args['consent'] ) ? $args['consent'] : filter_var( $args['consent'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
		if ( null === $answer ) {
			return;
		}
		$session_id = $this->current_or_new_session_id();
		if ( '' === $session_id ) {
			return;
		}
		$revision = (int) floor( microtime( true ) * 1000 );
		if ( false === $answer ) {
			$this->withdraw_consent( $session_id, $revision );
			return;
		}
		$source = sanitize_key( (string) ( $args['source'] ?? 'form' ) );
		$this->capture(
			$session_id,
			array(
				'email'      => (string) ( $args['email'] ?? '' ),
				'phone'      => (string) ( $args['phone'] ?? '' ),
				'first_name' => (string) ( $args['first_name'] ?? '' ),
				'last_name'  => (string) ( $args['last_name'] ?? '' ),
			),
			$revision,
			'woocommerce_form_' . ( '' !== $source ? $source : 'form' ),
			isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : null,
			(string) ( $args['consent_text'] ?? '' )
		);
	}

	/**
	 * Whether the session withdrew consent at or after $revision, i.e. the
	 * consent a capture relies on has since been taken back.
	 *
	 * @param string $session_id The visitor's cart-session id.
	 * @param int    $revision   When the capture's consent was given (ms), or 0.
	 * @return bool
	 */
	private function withdrawn_after( $session_id, $revision ) {
		$withdrawn = $this->withdrawn_revision( $session_id );
		return $withdrawn > 0 && $revision <= $withdrawn;
	}

	/**
	 * Get the client IP address.
	 *
	 * WP-CONSENT-001: this used to PREFER `HTTP_CLIENT_IP`, then
	 * `HTTP_X_FORWARDED_FOR`, and only fall back to `REMOTE_ADDR`. Both of
	 * those are request headers — anyone can send them, with any value. The
	 * IP stored here is the "proof of consent" IP on a GDPR record, so that
	 * ordering meant the one field whose entire purpose is to be evidence was
	 * the one field the shopper could forge, while the value the web server
	 * actually observed was thrown away.
	 *
	 * `REMOTE_ADDR` is now authoritative. A proxy header is consulted ONLY
	 * when the site owner has explicitly declared that the site sits behind a
	 * trusted reverse proxy — define `INBOXY_TRUSTED_PROXY` in wp-config.php,
	 * or return true from the `inboxy_behind_trusted_proxy` filter. Even then
	 * `HTTP_CLIENT_IP` stays ignored: no standard proxy sets it, and it is a
	 * pure spoofing vector.
	 */
	private function get_client_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] )
			? (string) sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: '';

		// Short-circuits on the wp-config.php constant so the filter below is
		// consulted only when the site owner has not already declared this
		// explicitly — preserved as an if/else (rather than `||`) so the hook
		// docblock can sit directly above the apply_filters() call.
		if ( defined( 'INBOXY_TRUSTED_PROXY' ) && INBOXY_TRUSTED_PROXY ) {
			$behind_proxy = true;
		} else {
			/**
			 * Filters whether this site sits behind a trusted reverse proxy, so
			 * X-Forwarded-For can be trusted for the consent-record IP address.
			 * Defaults to false — REMOTE_ADDR is authoritative unless a site owner
			 * explicitly opts in, since a proxy header can otherwise be forged by
			 * anyone.
			 *
			 * @since 2.0.0
			 *
			 * @param bool $behind_proxy Whether to trust HTTP_X_FORWARDED_FOR. Default false.
			 */
			$behind_proxy = apply_filters( 'inboxy_behind_trusted_proxy', false );
		}

		if ( $behind_proxy && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			// Left-most entry is the originating client as recorded by the
			// first proxy in the chain.
			$forwarded = (string) sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
			$candidate = trim( explode( ',', $forwarded )[0] );
			if ( $this->is_valid_ip( $candidate ) ) {
				return sanitize_text_field( $candidate );
			}
		}

		return $this->is_valid_ip( $remote ) ? sanitize_text_field( $remote ) : '';
	}

	/**
	 * Reject anything that is not a syntactically valid IP address.
	 *
	 * @param string $value Candidate IP address string to validate.
	 * @return bool True if $value is a syntactically valid IPv4 or IPv6 address.
	 */
	private function is_valid_ip( $value ) {
		return is_string( $value ) && '' !== $value && false !== filter_var( $value, FILTER_VALIDATE_IP );
	}

	/**
	 * Mark cart as recovered when order is placed.
	 *
	 * @param int|WC_Order $order_id The order just placed or paid for (the block
	 *                              Checkout's Store API hook passes the order itself).
	 */
	public function order_completed( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$order_id = $order->get_id();

		// A quick-buy order closed its cart when the form reported it; its
		// later payment_complete must not close the shopper's next cart.
		if ( is_callable( array( $order, 'get_meta' ) ) && '' !== (string) $order->get_meta( self::ORDER_CLOSED_META, true ) ) {
			return;
		}

		// A block Checkout order names its cart session: close that cart and
		// nothing else (payment_complete after the status change must not
		// close the shopper's other cart by email or phone).
		$session = is_callable( array( $order, 'get_meta' ) ) ? (string) $order->get_meta( self::ORDER_SESSION_META, true ) : '';
		if ( '' !== $session ) {
			$this->close_session_cart( $order_id, $session );
			return;
		}

		global $wpdb;

		$email = $order->get_billing_email();
		$phone = $order->get_billing_phone();
		if ( empty( $email ) && empty( $phone ) ) {
			return;
		}

		// Find the recent cart by either handle; phone-only OTP checkouts do
		// not necessarily have an email address. Both branches are always
		// present in the query (never built as a variable-length OR list) so
		// the placeholder count and the argument count provably agree: when a
		// handle is empty, its own "%s != ''" guard makes that branch false
		// rather than matching every row with a NULL/empty column.
		$cart = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id FROM %i
             WHERE ( ( %s != \'\' AND email = %s ) OR ( %s != \'\' AND phone = %s ) )
             AND status IN (%s, %s)
             ORDER BY updated_at DESC LIMIT 1',
				$this->table_name,
				$email,
				$email,
				$phone,
				$phone,
				'active',
				'abandoned'
			)
		);

		if ( $cart ) {
			$wpdb->update(
				$this->table_name,
				array(
					'status'             => 'recovered',
					'recovered'          => 1,
					'recovered_order_id' => $order_id,
					'updated_at'         => current_time( 'mysql' ),
				),
				array( 'id' => $cart->id )
			);
		}
	}

	/**
	 * A quick-buy or product-page form created its order
	 * (`do_action( 'inboxy_cart_order_placed', $order_id )`, called in the
	 * buyer's request): close this browser's cart once, and mark the order
	 * so its payment closes nothing more.
	 *
	 * @param int $order_id The order.
	 * @return void
	 */
	public function form_order_placed( $order_id ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( ! $order || ( is_callable( array( $order, 'get_meta' ) ) && '' !== (string) $order->get_meta( self::ORDER_CLOSED_META, true ) ) ) {
			return;
		}
		// The form ran in the buyer's browser: close that browser's cart, the
		// one inboxy_capture_cart saved, never another cart by email or phone.
		$session_id = $this->current_session_id();
		if ( '' !== $session_id ) {
			$this->close_session_cart( (int) $order->get_id(), $session_id );
		}
		if ( is_callable( array( $order, 'update_meta_data' ) ) ) {
			$order->update_meta_data( self::ORDER_CLOSED_META, '1' );
			if ( is_callable( array( $order, 'save_meta_data' ) ) ) {
				$order->save_meta_data();
			}
		}
	}

	/**
	 * An order moved from unpaid to paid or held for payment (COD, bank
	 * transfer): its cart is done. Only that first move counts — a later
	 * change (completed weeks later) must not close the shopper's next cart.
	 *
	 * @param int    $order_id The order.
	 * @param string $from     Previous status.
	 * @param string $to       New status.
	 * @return void
	 */
	public function order_status_changed( $order_id, $from, $to ) {
		if ( ! in_array( $from, array( 'pending', 'failed', 'checkout-draft', 'draft' ), true )
			|| ! in_array( $to, array( 'processing', 'on-hold', 'completed' ), true ) ) {
			return;
		}
		// Only an order the block Checkout placed, and only the cart session
		// it recorded: no matching by email or phone, so an older order moved
		// along in wp-admin can never close the shopper's newer cart.
		$order   = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		$session = $order && is_callable( array( $order, 'get_meta' ) ) ? (string) $order->get_meta( self::ORDER_SESSION_META, true ) : '';
		if ( '' === $session ) {
			return;
		}
		$this->close_session_cart( (int) $order->get_id(), $session );
	}

	/**
	 * Mark the open cart of one cart session recovered by an order.
	 *
	 * @param int    $order_id The order.
	 * @param string $session  The cart session the order was placed from.
	 * @return void
	 */
	private function close_session_cart( $order_id, $session ) {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status = 'recovered', recovered = 1, recovered_order_id = %d, updated_at = %s WHERE session_id = %s AND status IN ('active', 'abandoned')",
				$this->table_name,
				$order_id,
				current_time( 'mysql' ),
				$session
			)
		);
		$this->remember_block_consent( $session, null );
	}

	/**
	 * Check for abandoned carts (called by cron).
	 */
	public function check_abandoned_carts() {
		// WP-Cron and Action Scheduler both run this (2.1.3, B6): one at a time.
		$token = $this->acquire_sweep_lock();
		if ( ! $token ) {
			return;
		}
		try {
			$this->sweep_abandoned_carts();
		} finally {
			$this->release_sweep_lock( $token );
		}
	}

	/**
	 * The named database lock for this site's sweep.
	 *
	 * @return string
	 */
	private function sweep_lock_name() {
		global $wpdb;
		return substr( $wpdb->prefix . 'inboxy_cart_sweep', 0, 64 );
	}

	/**
	 * Take the sweep lock: MySQL's GET_LOCK, which only one connection can
	 * hold and which a crashed sweep's closed connection releases by itself.
	 * Where named locks do not exist, an INSERT IGNORE row in the options
	 * table (bypassing add_option(), whose existence check and upsert let
	 * two racing requests both "win"); a row older than ten minutes is a
	 * crashed sweep's and is taken over by a conditional DELETE.
	 *
	 * @return string|false 'named', the row token, or false when busy.
	 */
	private function acquire_sweep_lock() {
		global $wpdb;
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $this->sweep_lock_name() ) );
		if ( '1' === (string) $got ) {
			return 'named';
		}
		if ( '0' === (string) $got ) {
			return false;
		}
		$token = time() . ':' . wp_generate_uuid4();
		if ( $this->insert_lock_row( $token ) ) {
			return $token;
		}
		$held = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::SWEEP_LOCK_OPTION ) );
		if ( '' === $held || time() - (int) strtok( $held, ':' ) < 10 * MINUTE_IN_SECONDS ) {
			return false;
		}
		// Only the taker whose DELETE removed that exact stale row goes on.
		if ( 1 !== (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, self::SWEEP_LOCK_OPTION, $held ) ) ) {
			return false;
		}
		return $this->insert_lock_row( $token ) ? $token : false;
	}

	/**
	 * INSERT IGNORE the lock row: true only for the request that created it.
	 *
	 * @param string $token The lock token.
	 * @return bool
	 */
	private function insert_lock_row( $token ) {
		global $wpdb;
		return 1 === (int) $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
				$wpdb->options,
				self::SWEEP_LOCK_OPTION,
				$token
			)
		);
	}

	/**
	 * Release the sweep lock taken by acquire_sweep_lock().
	 *
	 * @param string $token What acquire_sweep_lock() returned.
	 * @return void
	 */
	private function release_sweep_lock( $token ) {
		global $wpdb;
		if ( 'named' === $token ) {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $this->sweep_lock_name() ) );
			return;
		}
		// Only our own row: a sweep that took over a stale one keeps it.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, self::SWEEP_LOCK_OPTION, $token ) );
	}

	/**
	 * The sweep itself: mark idle carts abandoned and send them.
	 *
	 * @return void
	 */
	private function sweep_abandoned_carts() {
		global $wpdb;

		/**
		 * Filters how many minutes of inactivity mark a cart abandoned.
		 *
		 * @since 2.0.0
		 *
		 * @param int $timeout_minutes Minutes of inactivity before a cart is abandoned. Default self::ABANDONMENT_TIMEOUT (15).
		 */
		$timeout_minutes = max( 1, (int) apply_filters( 'inboxy_abandonment_timeout', self::ABANDONMENT_TIMEOUT ) );
		// WP-SEC-TIME-001: time(), not current_time( 'timestamp' ). The latter
		// returns a site-local-shifted epoch; feeding that into wp_date() (which
		// itself applies the site timezone to a true UTC epoch) would apply the
		// offset twice on any site with a non-zero gmt_offset, comparing a
		// double-shifted cutoff against `updated_at`/`webhook_last_attempt_at`
		// values stored via current_time( 'mysql' ) (single-shifted). time()
		// keeps this a single, correct shift.
		$wordpress_now = time();
		$cutoff_time   = wp_date( 'Y-m-d H:i:s', $wordpress_now - ( $timeout_minutes * MINUTE_IN_SECONDS ) );
		$retry_cutoff  = wp_date(
			'Y-m-d H:i:s',
			$wordpress_now - ( self::WEBHOOK_RETRY_MINUTES * MINUTE_IN_SECONDS )
		);

		// Find carts that haven't been updated in X minutes.
		$abandoned_carts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
             WHERE ((email IS NOT NULL AND email != '') OR (phone IS NOT NULL AND phone != ''))
             AND consent_given = 1
             AND webhook_sent = 0
             AND (
                (status = 'active' AND updated_at < %s)
                OR
                (status = 'abandoned' AND (webhook_last_attempt_at IS NULL OR webhook_last_attempt_at < %s))
             )",
				$this->table_name,
				$cutoff_time,
				$retry_cutoff
			)
		);

		foreach ( $abandoned_carts as $cart ) {
			// An emptied cart (every item removed) has nothing to remind about,
			// and is not marked abandoned either: Undo brings it back active.
			$items = json_decode( (string) ( $cart->cart_contents ?? '' ), true );
			if ( is_array( $items ) && array() === $items ) {
				continue;
			}
			if ( 'active' === $cart->status ) {
				// Mark as abandoned once; retries must preserve the original
				// abandonment time used by automations and reporting.
				$wpdb->update(
					$this->table_name,
					array(
						'status'       => 'abandoned',
						'abandoned_at' => current_time( 'mysql' ),
						// `updated_at` is the shopper's last activity in SITE
						// time (current_time('mysql')). The column is
						// `ON UPDATE CURRENT_TIMESTAMP`, so any write that does
						// not name it — this one, the attempt counter, the
						// sent flag, the failure note — silently rewrote it to
						// the database server's clock, usually UTC: hours off
						// on every non-UTC site, which then picked the wrong
						// cart to mark recovered (found by
						// apps/wordpress-plugin/e2e, 2026-10-20). Bookkeeping
						// writes now keep it as it was.
						'updated_at'   => $cart->updated_at,
					),
					array( 'id' => $cart->id )
				);
				$cart->status       = 'abandoned';
				$cart->abandoned_at = current_time( 'mysql' );
			}

			// Send webhook to Inboxy if not already sent. Read the row again
			// right before sending: the shopper may have unticked consent since
			// the SELECT above, and that row must not go out.
			$sendable = $this->sendable_cart( (int) $cart->id );
			if ( $sendable ) {
				$this->send_abandonment_webhook( $sendable );
			}
		}

		// WP-LIFECYCLE-001: run the retention sweep from the cron that already
		// exists. `cleanup_old_carts()` shipped with ZERO callers, so the
		// documented 90-day retention never ran and every cart's PII (email,
		// phone, name, IP, user agent) accumulated forever. Once a day is
		// enough — the sweep is a single ranged DELETE.
		$this->maybe_cleanup_old_carts();
	}

	/**
	 * The cart row as it is now, if it may still be sent: consent given, not
	 * delivered, still open, and no withdrawal at or after its consent.
	 *
	 * @param int $cart_id ID of the abandoned-carts row.
	 * @return object|null The fresh row, or null when it must not be sent.
	 */
	private function sendable_cart( $cart_id ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT c.* FROM %i c
             WHERE c.id = %d
             AND c.consent_given = 1
             AND c.webhook_sent = 0
             AND c.status IN ('active', 'abandoned')
             AND NOT EXISTS (
                SELECT 1 FROM %i w
                WHERE w.session_id = c.session_id
                AND w.status = 'withdrawn'
                AND w.consent_revision >= c.consent_revision
             )",
				$this->table_name,
				$cart_id,
				$this->table_name
			)
		);
	}

	/**
	 * Run the retention sweep at most once every 24 hours.
	 * Retention is filterable but floored at 1 day — a merchant cannot
	 * accidentally configure "delete everything immediately".
	 */
	public function maybe_cleanup_old_carts() {
		$last = (int) get_option( self::CLEANUP_MARKER_OPTION, 0 );
		if ( $last && ( time() - $last ) < DAY_IN_SECONDS ) {
			return;
		}
		update_option( self::CLEANUP_MARKER_OPTION, time(), false );

		/**
		 * Filters how many days of history are kept before cart PII (email,
		 * phone, name, IP, user agent) is permanently deleted.
		 *
		 * @since 2.0.0
		 *
		 * @param int $days Retention window in days. Default self::RETENTION_DAYS (90).
		 */
		$days = (int) apply_filters( 'inboxy_abandoned_cart_retention_days', self::RETENTION_DAYS );
		$this->cleanup_old_carts( max( 1, $days ) );
	}

	/**
	 * A stored cart time as an ISO 8601 UTC string, or null.
	 *
	 * STAB-WOO-011: the cart columns hold site-local MySQL times
	 * (current_time( 'mysql' )), which carry no zone. Sent as-is, Inboxy read
	 * them as UTC, so a UTC+3 store's carts were abandoned three hours in the
	 * future. Convert at the boundary; the stored values stay as they are.
	 *
	 * @param string|null $local_mysql Site-local 'Y-m-d H:i:s', as stored.
	 * @return string|null ISO 8601 with a +00:00 offset, or null when empty.
	 */
	public static function utc_iso( $local_mysql ) {
		if ( empty( $local_mysql ) || '0000-00-00 00:00:00' === $local_mysql ) {
			return null;
		}
		return get_gmt_from_date( $local_mysql, 'c' );
	}

	/**
	 * Send abandonment webhook to Inboxy
	 *
	 * Signed with X-WC-Webhook-Signature (HMAC-SHA256, base64, over the exact
	 * request body) using the same per-company webhook secret registered on
	 * the main WooCommerce webhooks. Inboxy verifies it at
	 * POST /api/v1/woocommerce/abandoned-cart and promotes the company to
	 * STRICT after the first signed delivery (SEC-WEBHOOK-MATRIX-005).
	 *
	 * @param object $cart Row from the abandoned-carts table (as returned by $wpdb->get_results()), whose delivery status this call updates.
	 * @return bool|null True on a successful delivery, false on failure; null is never returned but the caller does not use the return value either way.
	 */
	private function send_abandonment_webhook( $cart ) {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i
             SET webhook_attempts = webhook_attempts + 1,
                 webhook_last_attempt_at = %s,
                 updated_at = updated_at
             WHERE id = %d',
				$this->table_name,
				current_time( 'mysql' ),
				$cart->id
			)
		);

		$security  = new Inboxy_Security();
		$api_token = $security->get_api_token();

		if ( empty( $api_token ) ) {
			Inboxy_Log::debug( 'Cannot send abandoned cart webhook - no API token' );
			$this->record_webhook_failure( $cart->id, 'No API token' );
			return false;
		}

		$cart_contents = json_decode( $cart->cart_contents, true );

		// Earlier versions captured these fields even when tracking was off.
		$share_tracking = (int) ( $cart->consent_version ?? 0 ) >= 2 && Inboxy_Consent::is_enabled( 'share_tracking_data' );

		$payload = array(
			// NOTE: the receiver does not branch on this field; the canonical
			// value (matching the receiver's test fixtures) is 'abandoned_cart'.
			'event'          => 'abandoned_cart',
			'cartId'         => (int) $cart->id,
			'sessionId'      => $cart->session_id,
			'customer'       => array(
				'email'     => $cart->email,
				'phone'     => $cart->phone,
				'firstName' => $cart->first_name,
				'lastName'  => $cart->last_name,
			),
			'items'          => $cart_contents,
			'total'          => array(
				'amount'   => floatval( $cart->cart_total ),
				'currency' => $cart->currency,
			),
			'checkoutUrl'    => $cart->checkout_url,
			'recoveryUrl'    => $cart->recovery_url,
			'abandonedAt'    => self::utc_iso( $cart->abandoned_at ?? null ) ?? gmdate( 'c' ),
			// 2.1.3 (B5): the shopper's last checkout activity. `updated_at`
			// is kept as exactly that (bookkeeping writes never move it), and
			// Inboxy counts its grace and reminder delays from it, so the 15
			// minutes waited here are not added on top.
			'lastActivityAt' => self::utc_iso( $cart->updated_at ?? null ),
			'createdAt'      => self::utc_iso( $cart->created_at ?? null ),
			'storeUrl'       => get_site_url(),
			// WP-CONSENT-001: transmit the lawful basis with the cart. Inboxy
			// refuses to fire the abandoned-cart trigger or the v2 bridge when
			// consent cannot be established (see
			// apps/api/src/modules/woocommerce/abandoned-cart-consent.ts), so
			// omitting this block means the cart is stored and never messaged.
			'consent'        => array(
				'given'     => ! empty( $cart->consent_given ),
				'at'        => self::utc_iso( $cart->consent_at ?? null ),
				'text'      => $cart->consent_text ?? null,
				'source'    => $cart->consent_source ?? 'woocommerce_checkout',
				'version'   => $cart->consent_version ?? '1',
				// Gated on the merchant's Data Sharing setting, which defaults
				// OFF. This is consent evidence, not data the product runs on —
				// and on the Inboxy side it lands only in ConsentLog, since the
				// abandoned-cart row's own ipAddress/userAgent columns are never
				// written. Sending it by default costs exposure and buys nothing.
				'ip'        => $share_tracking ? ( $cart->ip_address ?? null ) : null,
				'userAgent' => $share_tracking ? ( $cart->user_agent ?? null ) : null,
			),
		);

		// Encode ONCE and sign those exact bytes — the receiver verifies the
		// HMAC over the raw request body.
		$body = wp_json_encode( $payload );

		$headers = array(
			'Authorization'              => 'Bearer ' . $api_token,
			'Content-Type'               => 'application/json',
			// WP-CONSENT-002: declare the connector version on the delivery
			// itself. Inboxy's per-store consent gate treats >= 1.3.0 as
			// "this store transmits consent", which permanently removes the
			// legacy grace pass for it — so a consent block stripped in
			// transit becomes a refusal rather than a silent free send.
			// The consent block in the body is the primary signal; this header
			// is the backstop for the case where the block never arrives.
			'X-Inboxy-Connector-Version' => INBOXY_WC_VERSION,
		);

		$webhook_secret = $this->get_webhook_secret( $security, $api_token );
		if ( ! empty( $webhook_secret ) ) {
			$headers['X-WC-Webhook-Signature'] = base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encodes an HMAC signature for an HTTP header, the same encoding WooCommerce's own webhooks use, not obfuscated code.
				hash_hmac( 'sha256', $body, $webhook_secret, true )
			);
		} else {
			// Unsigned sends keep working only while the company has never
			// delivered a signed cart (Inboxy's log-only phase) — log loudly.
			Inboxy_Log::debug( 'Abandoned cart webhook sent UNSIGNED - webhook secret unavailable' );
		}

		$response = wp_remote_post(
			INBOXY_API_URL . '/api/v1/woocommerce/abandoned-cart',
			array(
				'method'  => 'POST',
				'timeout' => 30,
				'headers' => $headers,
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			Inboxy_Log::debug( 'Abandoned cart webhook failed - ' . $response->get_error_message() );
			$this->record_webhook_failure( $cart->id, $response->get_error_message() );
			return false;
		}

		$status_code = wp_remote_retrieve_response_code( $response );

		if ( $status_code >= 200 && $status_code < 300 ) {
			// Mark webhook as sent.
			$wpdb->update(
				$this->table_name,
				array(
					'webhook_sent'       => 1,
					'webhook_sent_at'    => current_time( 'mysql' ),
					'webhook_last_error' => null,
					'updated_at'         => $cart->updated_at,
				),
				array( 'id' => $cart->id )
			);
			return true;
		}

		$response_body  = json_decode( wp_remote_retrieve_body( $response ), true );
		$response_error = is_array( $response_body )
			? ( $response_body['code'] ?? $response_body['error'] ?? '' )
			: '';
		$failure        = 'HTTP ' . $status_code . ( $response_error ? ': ' . $response_error : '' );
		Inboxy_Log::debug( 'Abandoned cart webhook failed - ' . $failure );
		$this->record_webhook_failure( $cart->id, $failure );
		return false;
	}

	/**
	 * Persist the latest delivery failure so it is visible and retryable.
	 *
	 * @param int    $cart_id ID of the abandoned-carts row to update.
	 * @param string $message Human-readable failure reason, truncated to 500 characters before storage.
	 */
	private function record_webhook_failure( $cart_id, $message ) {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET webhook_last_error = %s, updated_at = updated_at WHERE id = %d',
				$this->table_name,
				substr( sanitize_text_field( $message ), 0, 500 ),
				(int) $cart_id
			)
		);
	}

	/**
	 * Restore an abandoned cart from its single-store recovery URL.
	 * The random token is stored as SHA-256; the raw bearer only exists in the
	 * customer-facing link delivered by Inboxy.
	 */
	public function maybe_restore_cart() {
		// The recovery link is a bearer credential delivered to one customer's
		// WhatsApp, not a form submission: the token below IS the proof, and a
		// nonce cannot exist for a link opened days later on another device.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['inboxy_recover'] ) || empty( $_GET['session'] ) || ! function_exists( 'WC' ) ) {
			return;
		}

		// Direct recovery links can arrive before WooCommerce has initialized
		// a cart for this anonymous browser. Explicitly load the customer/cart
		// session instead of treating that valid first visit as an invalid
		// recovery link.
		if ( ! WC()->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}

		$token      = sanitize_text_field( wp_unslash( $_GET['inboxy_recover'] ) );
		$session_id = sanitize_text_field( wp_unslash( $_GET['session'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! preg_match( '/^[a-f0-9-]{20,64}$/i', $token ) || empty( $session_id ) ) {
			return;
		}

		global $wpdb;
		// WP-SEC-TIME-001: time(), not current_time( 'timestamp' ) — see the
		// identical note in check_abandoned_carts(). This value is fed into
		// wp_date() and compared against `created_at`, which is stored via
		// current_time( 'mysql' ); time() keeps that a single, correct shift
		// instead of applying the site's gmt_offset twice.
		$recovery_cutoff = wp_date(
			'Y-m-d H:i:s',
			time() - ( self::RECOVERY_TTL_DAYS * DAY_IN_SECONDS )
		);
		$cart            = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i
             WHERE session_id = %s
             AND recovery_token_hash = %s
             AND created_at >= %s
             AND status IN (\'active\', \'abandoned\')
             ORDER BY created_at DESC LIMIT 1',
				$this->table_name,
				$session_id,
				hash( 'sha256', $token ),
				$recovery_cutoff
			)
		);

		if ( ! $cart || ! WC()->cart ) {
			Inboxy_Log::debug(
				'Inboxy: Cart recovery failed - ' .
				( ! $cart ? 'recovery record not found' : 'WooCommerce cart unavailable' )
			);
			wc_add_notice( __( 'This cart recovery link is invalid or has expired.', 'inboxy-for-woocommerce' ), 'error' );
			wp_safe_redirect( wc_get_cart_url() );
			exit;
		}

		$items = json_decode( $cart->cart_contents, true );
		if ( ! is_array( $items ) || empty( $items ) ) {
			wc_add_notice( __( 'The saved cart is empty or unavailable.', 'inboxy-for-woocommerce' ), 'error' );
			wp_safe_redirect( wc_get_cart_url() );
			exit;
		}
		WC()->cart->empty_cart();
		$restored = 0;
		foreach ( $items as $item ) {
			$product_id   = absint( $item['product_id'] ?? 0 );
			$variation_id = absint( $item['variation_id'] ?? 0 );
			$quantity     = max( 1, absint( $item['quantity'] ?? 1 ) );
			if ( $product_id && WC()->cart->add_to_cart( $product_id, $quantity, $variation_id ) ) {
				++$restored;
			}
		}

		if ( $restored > 0 ) {
			wc_add_notice( __( 'Your saved cart has been restored.', 'inboxy-for-woocommerce' ), 'success' );
			wp_safe_redirect( wc_get_checkout_url() );
		} else {
			wc_add_notice( __( 'The saved products are no longer available.', 'inboxy-for-woocommerce' ), 'error' );
			wp_safe_redirect( wc_get_cart_url() );
		}
		exit;
	}

	/**
	 * Get the webhook signing secret.
	 *
	 * Stored at connect time since 1.1.0. Installs connected with <= 1.0.0
	 * never stored it — self-heal by fetching the same credentials the
	 * connect flow uses (the secret is deterministic per company) and
	 * persisting them for next time.
	 *
	 * @param Inboxy_Security $security  Security helper used to read/write the stored secret.
	 * @param string          $api_token Decrypted API token, used to self-heal by re-fetching credentials when no secret is stored yet.
	 * @return string|null The webhook secret, or null if none is stored and Inboxy could not be reached to fetch one.
	 */
	private function get_webhook_secret( $security, $api_token ) {
		$secret = $security->get_webhook_secret();
		if ( ! empty( $secret ) ) {
			return $secret;
		}

		$api         = new Inboxy_API( $api_token );
		$credentials = $api->get_webhook_credentials();

		if ( is_wp_error( $credentials ) || empty( $credentials['webhookSecret'] ) ) {
			return null;
		}

		$security->store_webhook_secret( $credentials['webhookSecret'] );
		return $credentials['webhookSecret'];
	}

	/**
	 * Get abandoned carts for display.
	 *
	 * @param array $args Query overrides: 'status', 'limit', 'offset', 'orderby' (whitelisted column) and 'order' ('ASC'/'DESC'); merged over documented defaults.
	 * @return array List of matching row objects, as returned by $wpdb->get_results().
	 */
	public function get_abandoned_carts( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'status'  => 'abandoned',
			'limit'   => 20,
			'offset'  => 0,
			'orderby' => 'abandoned_at',
			'order'   => 'DESC',
		);

		$args = wp_parse_args( $args, $defaults );

		// WP-SEC-004: $orderby and $order are SQL identifiers/keywords and
		// cannot be bound with $wpdb->prepare placeholders, so they must be
		// whitelisted before interpolation. Anything not on the allow-list
		// falls back to the safe defaults — no caller can inject SQL via
		// ORDER BY regardless of what $args is passed.
		// @see Tickets/37-WordPress-Plugin/WP-SEC-004-abandoned-carts-orderby-injection.md.
		$allowed_orderby = array( 'id', 'abandoned_at', 'cart_total', 'created_at', 'updated_at' );
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'abandoned_at';

		if ( 'ASC' === strtoupper( (string) $args['order'] ) ) {
			return $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE status = %s ORDER BY %i ASC LIMIT %d OFFSET %d',
					$this->table_name,
					$args['status'],
					$orderby,
					$args['limit'],
					$args['offset']
				)
			);
		}
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE status = %s ORDER BY %i DESC LIMIT %d OFFSET %d',
				$this->table_name,
				$args['status'],
				$orderby,
				$args['limit'],
				$args['offset']
			)
		);
	}

	/**
	 * Get abandoned carts count.
	 *
	 * @param string $status Cart status to count, e.g. 'abandoned' or 'recovered'.
	 * @return int Number of rows with that status.
	 */
	public function get_abandoned_carts_count( $status = 'abandoned' ) {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE status = %s',
				$this->table_name,
				$status
			)
		);
	}

	/**
	 * Get cart statistics.
	 *
	 * @return array Associative array with 'total_abandoned', 'total_recovered', 'recovery_rate' (percent), 'total_value_abandoned' and 'total_value_recovered', all over the last 30 days.
	 */
	public function get_stats() {
		global $wpdb;

		$stats = array(
			'total_abandoned'       => 0,
			'total_recovered'       => 0,
			'recovery_rate'         => 0,
			'total_value_abandoned' => 0,
			'total_value_recovered' => 0,
		);

		// Abandoned count (last 30 days).
		$stats['total_abandoned'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i
             WHERE status = %s
             AND abandoned_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)',
				$this->table_name,
				'abandoned'
			)
		);

		// Recovered count (last 30 days).
		$stats['total_recovered'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i
             WHERE status = %s
             AND updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)',
				$this->table_name,
				'recovered'
			)
		);

		// Recovery rate.
		$total = $stats['total_abandoned'] + $stats['total_recovered'];
		if ( $total > 0 ) {
			$stats['recovery_rate'] = round( ( $stats['total_recovered'] / $total ) * 100, 1 );
		}

		// Total abandoned value.
		$stats['total_value_abandoned'] = (float) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(cart_total), 0) FROM %i
             WHERE status = %s
             AND abandoned_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)',
				$this->table_name,
				'abandoned'
			)
		);

		// Total recovered value.
		$stats['total_value_recovered'] = (float) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(cart_total), 0) FROM %i
             WHERE status = %s
             AND updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)',
				$this->table_name,
				'recovered'
			)
		);

		return $stats;
	}

	/**
	 * Clean up old carts.
	 *
	 * @param int $days Delete rows whose created_at is older than this many days.
	 */
	public function cleanup_old_carts( $days = 90 ) {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)',
				$this->table_name,
				$days
			)
		);
	}
}
