<?php
/**
 * TryVue End-User Credits — the shop's OWN AI try-on credit economy.
 *
 * This module lets a shop owner monetize (or gift) AI virtual try-ons to their
 * WooCommerce customers, entirely inside their own store:
 *
 *   • FREE / UNLIMITED        — every visitor may try on without limit.
 *   • FREE ALLOWANCE          — logged-in customers get N free credits, refilled
 *                                periodically (or once) — no purchase required.
 *   • SIGNUP BONUS            — N credits granted the moment a customer account
 *                                is created.
 *   • ORDER BONUS             — N credits granted for every completed order
 *                                (rewarding buyers).
 *   • CREDIT PACKAGES         — WooCommerce products that grant a fixed number of
 *                                credits when the order completes. The customer
 *                                pays through the store's OWN checkout (Stripe,
 *                                PayPal, etc.) — the shop keeps 100% of the money.
 *
 * Balance is an immutable, append-only ledger (mirroring the platform's own
 * credits engine) in a dedicated table, so every grant / spend / refund is
 * auditable and double-spend-safe (row-locked SELECT … FOR UPDATE on spend).
 *
 * BACKEND-DRIVEN GATE: this whole feature only ever runs when the shop's TryVue
 * package unlocks the `endUserCredits` entitlement (Complete & Premium). On any
 * other plan the class is inert — credits are never charged, granted or shown —
 * and the try-on stays exactly as it was (limited only by the store's own
 * TryVue plan credits). This mirrors how every other TryVue feature is gated.
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_Credits {

	/** DB schema version — bump to trigger a table upgrade on the next load. */
	const DB_VERSION = '1';

	/** Option key holding the installed ledger-table schema version. */
	const DB_VERSION_OPTION = 'tryvue_credits_db_version';

	/** Product meta flag marking a WooCommerce product as a credit package. */
	const PRODUCT_FLAG_META = '_tryvue_is_credit_pack';

	/** Product meta holding how many credits a credit-package product grants. */
	const PRODUCT_CREDITS_META = '_tryvue_pack_credits';

	/**
	 * Product meta flag: hide this credit pack from the shop catalog & search so
	 * it only ever appears inside the TryVue generator and the customer's
	 * "My Try-On Credits" account tab. When on, we force the product's
	 * WooCommerce catalog visibility to "hidden" (it stays fully purchasable by
	 * direct add-to-cart, which is exactly how both surfaces buy it).
	 */
	const PRODUCT_HIDE_META = '_tryvue_pack_hidden';


	/** Order-item / order meta guard so a completed order is only credited once. */
	const ORDER_CREDITED_META = '_tryvue_credits_granted';

	/** User meta: signup bonus already granted (idempotency guard). */
	const USER_SIGNUP_META = '_tryvue_credits_signup_done';

	/** User meta: last free-allowance refill timestamp. */
	const USER_ALLOWANCE_META = '_tryvue_credits_allowance_at';

	/** Ledger movement types. */
	const T_SIGNUP    = 'signup_bonus';
	const T_ORDER     = 'order_bonus';
	const T_PACKAGE   = 'package_purchase';
	const T_ALLOWANCE = 'free_allowance';
	const T_SPEND     = 'generation';
	const T_REFUND    = 'refund';
	const T_ADMIN     = 'admin_adjustment';

	/** @var TryVue */
	private $plugin;

	public function __construct( TryVue $plugin ) {
		$this->plugin = $plugin;

		// Ensure the ledger table exists / is up to date (cheap, version-gated).
		add_action( 'init', array( $this, 'maybe_upgrade_db' ), 1 );

		// ── Grant rules (only fire when the feature is active) ──────────────
		add_action( 'user_register', array( $this, 'on_user_register' ), 20, 1 );
		// Customer creation via WooCommerce (guest checkout that creates an account).
		add_action( 'woocommerce_created_customer', array( $this, 'on_user_register' ), 20, 1 );
		// Credit packages + order bonus are granted the moment an order reaches a paid state.
		add_action( 'woocommerce_order_status_completed', array( $this, 'on_order_paid' ), 20, 1 );
		add_action( 'woocommerce_order_status_processing', array( $this, 'on_order_paid' ), 20, 1 );

		// ── Credit-package product admin (mark a product as a credit pack) ──
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'product_fields' ) );
		// Priority 99 so we run AFTER WooCommerce core's own product save (which
		// applies the "Catalog visibility" panel at priority 10). Otherwise core
		// would overwrite the "hidden" visibility we set back to "visible".
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_product_fields' ), 99 );

		// Belt-and-braces: keep hidden packs out of EVERY front-end product loop
		// (shop, category, search, related, "Recently viewed", shortcodes, blocks
		// and the store REST product listing). WooCommerce's "hidden" catalog
		// visibility already covers shop/category/search, but personal loops like
		// "Recently viewed" query by the visitor's cookie and ignore visibility —
		// so we also exclude our flagged packs by meta at query time. The generator
		// popup and the "My Try-On Credits" tab fetch packs by explicit meta/ID and
		// are NOT affected, so a hidden pack stays fully shoppable there.
		add_action( 'woocommerce_product_query', array( $this, 'exclude_hidden_packs_from_query' ), 20 );
		add_filter( 'woocommerce_shortcode_products_query', array( $this, 'exclude_hidden_packs_shortcode' ), 20 );
		add_filter( 'woocommerce_related_products', array( $this, 'exclude_hidden_packs_related' ), 20 );



		// Filter the Products list to just the credit packages, so the link the
		// settings screen offers actually lands somewhere useful. Packages are
		// usually hidden from the catalog, which also makes them hard to find in
		// wp-admin among hundreds of real products.
		add_action( 'pre_get_posts', array( $this, 'filter_admin_pack_list' ) );

		// ── "My Try-On Credits" account tab ────────────────────────────────
		add_filter( 'woocommerce_account_menu_items', array( $this, 'account_menu_item' ), 20 );
		add_action( 'init', array( $this, 'add_account_endpoint' ) );
		add_action( 'woocommerce_account_tryvue-credits_endpoint', array( $this, 'render_account_tab' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'account_assets' ) );
	}

	/* ===================================================================== */
	/*  FEATURE GATE                                                          */
	/* ===================================================================== */

	/**
	 * Is the end-user credits economy active on this store right now?
	 *
	 * FAIL-CLOSED: requires BOTH the backend package entitlement (Complete /
	 * Premium unlock `endUserCredits`) AND the shop admin having switched the
	 * feature on. On any other plan this returns false and the whole module is
	 * inert, so a forged wp_option can never turn on paid credits by itself.
	 */
	public function is_enabled(): bool {
		// SUBSCRIPTION GATE: the whole end-user credit economy is dead without
		// an activated license AND a live subscription confirmed by the server.
		// A lapsed / cancelled account must not keep selling or charging its
		// customers' try-on credits.
		if ( ! $this->plugin->license->can_generate() ) {
			return false;
		}
		if ( ! $this->plugin->license->end_user_credits_allowed() ) {
			return false;
		}
		return 'off' !== $this->mode();
	}

	/**
	 * Billing mode the admin selected (only meaningful when the package grants it):
	 *   off        — feature disabled (default).
	 *   unlimited  — free & unlimited try-ons for everyone (no credits at all).
	 *   credits    — metered: each try-on costs credits; customers earn/buy them.
	 */
	public function mode(): string {
		$m = (string) $this->plugin->get_setting( 'credits_mode', 'off' );
		return in_array( $m, array( 'off', 'unlimited', 'credits' ), true ) ? $m : 'off';
	}

	/** Credits charged per generation (metered mode). Minimum 1. */
	public function cost_per_generation(): int {
		// Honour 0 literally: a shop owner who prices try-on at 0 credits means
		// "free for my shoppers", and must get free — clamping it up to 1 would
		// charge their customers for something the owner declared free. Only a
		// negative price is nonsense, so that is what max() guards against.
		return max( 0, (int) $this->plugin->get_setting( 'credits_cost', 1 ) );
	}

	/**
	 * How the shop charges its own customers for uploading their own item
	 * photos (a garment from another store, something from their wardrobe):
	 *   free    — included, costs the shopper nothing (default).
	 *   credits — each uploaded photo costs `uploads_cost()` credits on top of
	 *             the generation price, taken from the shopper's wallet.
	 *
	 * This is entirely the shop owner's call and has nothing to do with what
	 * TryVue bills the shop: a generation costs the shop the same whether its
	 * input images came from the catalog or from the shopper's phone.
	 */
	public function uploads_mode(): string {
		$m = (string) $this->plugin->get_setting( 'uploads_mode', 'free' );
		return in_array( $m, array( 'free', 'credits' ), true ) ? $m : 'free';
	}

	/**
	 * Credits charged per uploaded photo (only in `credits` uploads mode).
	 * 0 is honoured literally — the same contract as cost_per_generation():
	 * an owner who prices something at zero means free, and must get free.
	 */
	public function uploads_cost(): int {
		if ( 'credits' !== $this->uploads_mode() ) {
			return 0;
		}
		return max( 0, (int) $this->plugin->get_setting( 'uploads_credits_cost', 1 ) );
	}

	/** Credits gifted the moment a customer account is created. */
	public function signup_bonus(): int {
		return max( 0, (int) $this->plugin->get_setting( 'credits_signup_bonus', 0 ) );
	}

	/** Credits gifted for each completed order (loyalty reward). */
	public function order_bonus(): int {
		return max( 0, (int) $this->plugin->get_setting( 'credits_order_bonus', 0 ) );
	}

	/** Free recurring allowance size (0 = no free allowance). */
	public function allowance_amount(): int {
		return max( 0, (int) $this->plugin->get_setting( 'credits_allowance', 0 ) );
	}

	/** Free-allowance refill window in days (0 = grant once, never refill). */
	public function allowance_days(): int {
		return max( 0, (int) $this->plugin->get_setting( 'credits_allowance_days', 0 ) );
	}

	/* ===================================================================== */
	/*  LEDGER TABLE                                                          */
	/* ===================================================================== */

	/** Fully-qualified ledger table name (respects the site's table prefix). */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'tryvue_credit_ledger';
	}

	/** Create / upgrade the ledger table when the schema version changes. */
	public function maybe_upgrade_db(): void {
		if ( get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		$table           = self::table();
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		// balance_after gives an O(1) balance read (last row) and an audit trail.
		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL,
			amount INT NOT NULL,
			balance_after INT NOT NULL,
			type VARCHAR(32) NOT NULL,
			ref VARCHAR(64) NULL,
			description VARCHAR(191) NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY user_created (user_id, created_at),
			KEY ref (ref)
		) {$charset_collate};";
		dbDelta( $sql );

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/* ===================================================================== */
	/*  BALANCE + LEDGER WRITES                                               */
	/* ===================================================================== */

	/** Current credit balance for a user (0 for guests / unknown users). */
	public function balance( int $user_id ): int {
		if ( $user_id <= 0 ) {
			return 0;
		}
		global $wpdb;
		$table = self::table();
		// SUM() is the source of truth; balance_after is just a cached mirror.
		$sum = $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM {$table} WHERE user_id = %d", $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom ledger table with no core API; $table is $wpdb->prefix . a hard-coded literal (self::table()) and every value is bound with prepare(). Balances must never be served from cache.
		return (int) $sum;
	}

	/**
	 * Append a ledger row (grant or manual adjustment). Positive amount = grant,
	 * negative = charge. Returns the new balance, or the current balance if the
	 * write was a no-op (amount 0) or blocked by an idempotency ref.
	 *
	 * @param int    $user_id     WP user id.
	 * @param int    $amount      Signed credit movement.
	 * @param string $type        One of the T_* constants.
	 * @param string $description Human-readable note (shown in the account tab).
	 * @param string $ref         Optional idempotency key — if a row with this
	 *                             ref already exists, the grant is skipped.
	 */
	public function add( int $user_id, int $amount, string $type, string $description = '', string $ref = '' ): int {
		if ( $user_id <= 0 || 0 === $amount ) {
			return $this->balance( $user_id );
		}
		global $wpdb;
		$table = self::table();

		// Idempotency: never grant twice for the same source event.
		if ( '' !== $ref ) {
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE ref = %s LIMIT 1", $ref ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom ledger table with no core API; $table is $wpdb->prefix . a hard-coded literal (self::table()) and every value is bound with prepare(). Balances must never be served from cache.
			if ( $exists ) {
				return $this->balance( $user_id );
			}
		}

		$balance_after = $this->balance( $user_id ) + $amount;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom ledger table with no core API; $table is $wpdb->prefix . a hard-coded literal (self::table()) and every value is bound with prepare(). Balances must never be served from cache.
		$wpdb->insert(
			$table,
			array(
				'user_id'       => $user_id,
				'amount'        => $amount,
				'balance_after' => $balance_after,
				'type'          => substr( $type, 0, 32 ),
				'ref'           => $ref ? substr( $ref, 0, 64 ) : null,
				'description'   => $description ? substr( $description, 0, 191 ) : null,
				'created_at'    => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		return $balance_after;
	}

	/**
	 * Atomically spend credits for one generation.
	 *
	 * Uses a row-locking transaction (SELECT … FOR UPDATE over the user's rows)
	 * so two concurrent generations can never both pass the balance check and
	 * overspend. Returns the new balance on success, or -1 when the balance is
	 * insufficient (caller turns that into a friendly "buy more credits" error).
	 *
	 * @return int New balance, or -1 if insufficient.
	 */
	public function spend( int $user_id, int $cost, string $description = '', string $ref = '' ): int {
		if ( $user_id <= 0 || $cost <= 0 ) {
			return $this->balance( $user_id );
		}
		global $wpdb;
		$table = self::table();

		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom ledger table with no core API; $table is $wpdb->prefix . a hard-coded literal (self::table()) and every value is bound with prepare(). Balances must never be served from cache.
		// Lock this user's ledger rows for the duration of the transaction.
		$current = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM {$table} WHERE user_id = %d FOR UPDATE", $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom ledger table with no core API; $table is $wpdb->prefix . a hard-coded literal (self::table()) and every value is bound with prepare(). Balances must never be served from cache.

		if ( $current < $cost ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom ledger table with no core API; $table is $wpdb->prefix . a hard-coded literal (self::table()) and every value is bound with prepare(). Balances must never be served from cache.
			return -1;
		}

		$balance_after = $current - $cost;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom ledger table with no core API; $table is $wpdb->prefix . a hard-coded literal (self::table()) and every value is bound with prepare(). Balances must never be served from cache.
		$wpdb->insert(
			$table,
			array(
				'user_id'       => $user_id,
				'amount'        => -$cost,
				'balance_after' => $balance_after,
				'type'          => self::T_SPEND,
				'ref'           => $ref ? substr( $ref, 0, 64 ) : null,
				'description'   => $description ? substr( $description, 0, 191 ) : __( 'AI try-on', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'created_at'    => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom ledger table with no core API; $table is $wpdb->prefix . a hard-coded literal (self::table()) and every value is bound with prepare(). Balances must never be served from cache.

		return $balance_after;
	}

	/**
	 * Re-label an existing spend row with the platform's generation id.
	 *
	 * WHY: the shopper's credits are debited BEFORE the job is handed to the
	 * platform, so a wallet drained by a concurrent request can never let a
	 * generation through unpaid. At that moment we do not yet know the
	 * generation id, so the row is written with a temporary hold ref. Once the
	 * platform accepts the job we re-key the row to `spend:<generationId>` —
	 * which is the ref {@see refund_for_generation()} looks up when the
	 * generation later fails.
	 *
	 * Safe to call twice: the update is scoped to a row that still carries the
	 * hold ref, and it refuses to run if something already occupies the target
	 * ref (which would break the one-refund-per-generation guarantee).
	 *
	 * @return bool True when a row was re-keyed.
	 */
	public function rekey_spend( string $from_ref, string $to_ref ): bool {
		$from_ref = substr( trim( $from_ref ), 0, 64 );
		$to_ref   = substr( trim( $to_ref ), 0, 64 );
		if ( '' === $from_ref || '' === $to_ref || $from_ref === $to_ref ) {
			return false;
		}
		global $wpdb;
		$table = self::table();

		$taken = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE ref = %s LIMIT 1", $to_ref ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom ledger table with no core API; $table is $wpdb->prefix . a hard-coded literal (self::table()) and every value is bound with prepare(). Balances must never be served from cache.
		if ( $taken ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom ledger table with no core API; $table is $wpdb->prefix . a hard-coded literal (self::table()) and every value is bound with prepare(). Balances must never be served from cache.
		$updated = $wpdb->update(
			$table,
			array( 'ref' => $to_ref ),
			array( 'ref' => $from_ref, 'type' => self::T_SPEND ),
			array( '%s' ),
			array( '%s', '%s' )
		);
		return (bool) $updated;
	}

	/** Refund a previously-charged generation (e.g. the AI request failed). */
	public function refund( int $user_id, int $amount, string $description = '', string $ref = '' ): int {
		if ( $amount <= 0 ) {
			return $this->balance( $user_id );
		}
		// A ref of "spend:<gen>" becomes "refund:<gen>" so a refund is one-time.
		$refund_ref = $ref ? 'refund:' . $ref : '';
		return $this->add( $user_id, $amount, self::T_REFUND, $description ?: __( 'Refund — try-on failed', 'mirrolo-virtual-try-on-for-woocommerce' ), $refund_ref );
	}

	/**
	 * Refund the shopper for a generation that failed upstream.
	 *
	 * Looks the ORIGINAL spend row up by its idempotency ref and gives back
	 * exactly what was taken. We deliberately do NOT recompute the price via
	 * cost_per_generation(): if the admin changed the per-generation price
	 * between the charge and the failure, recomputing would refund an amount
	 * the shopper never paid. The ledger is the source of truth.
	 *
	 * Idempotent twice over: the lookup requires a T_SPEND row to exist, and
	 * add() refuses to write a second row for the same "refund:spend:<id>" ref
	 * — so the polling status endpoint can call this on every poll safely.
	 *
	 * @param string $generation_id Platform generation id used at charge time.
	 * @return int Credits refunded (0 when there was nothing to refund).
	 */
	public function refund_for_generation( string $generation_id ): int {
		$generation_id = trim( $generation_id );
		if ( '' === $generation_id || ! $this->is_enabled() || 'credits' !== $this->mode() ) {
			return 0;
		}

		global $wpdb;
		$table     = self::table();
		$spend_ref = substr( 'spend:' . $generation_id, 0, 64 );

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT user_id, amount FROM {$table} WHERE ref = %s AND type = %s LIMIT 1", $spend_ref, self::T_SPEND ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom ledger table with no core API; $table is $wpdb->prefix . a hard-coded literal (self::table()) and every value is bound with prepare(). Balances must never be served from cache.
		if ( ! $row ) {
			return 0; // never charged (feature off, unlimited mode, or guest)
		}

		$user_id = (int) $row->user_id;
		$amount  = abs( (int) $row->amount );
		if ( $user_id <= 0 || $amount <= 0 ) {
			return 0;
		}

		// ALREADY REFUNDED? The status endpoint calls this on every poll, and
		// add() correctly refuses to write a second row for the same ref — but
		// it says so by returning a balance, not a "no". Without this check we
		// returned the amount regardless, so every poll of a failed generation
		// reported a fresh refund that had not happened. The money was never
		// wrong; the answer was, and the callers use it to decide what to tell
		// the shopper and what to record.
		$refund_ref = substr( 'refund:' . $spend_ref, 0, 64 );
		$already    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE ref = %s LIMIT 1", $refund_ref ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom ledger table with no core API; $table is $wpdb->prefix . a hard-coded literal (self::table()) and every value is bound with prepare(). Balances must never be served from cache.
		if ( $already ) {
			return 0;
		}

		$this->refund( $user_id, $amount, __( 'Refund — try-on failed', 'mirrolo-virtual-try-on-for-woocommerce' ), $spend_ref );
		return $amount;
	}

	/**
	 * WHOSE wallet a generation was charged to, or 0 when it was never charged.
	 *
	 * The ledger is the only thing that knows this. The status endpoint used to
	 * answer "what is the balance now" with get_current_user_id(), which is the
	 * right user only for as long as the browser polling is still signed in as
	 * the one that paid — so a session that lapsed mid-generation was told its
	 * refund had landed in a wallet holding zero credits. The money was always
	 * correct (refund_for_generation() reads the user off the spend row); the
	 * number reported back to the shopper was not.
	 *
	 * @param string $generation_id Platform generation id used at charge time.
	 * @return int WP user id, or 0.
	 */
	public function spend_user_for_generation( string $generation_id ): int {
		$generation_id = trim( $generation_id );
		if ( '' === $generation_id ) {
			return 0;
		}
		global $wpdb;
		$table     = self::table();
		$spend_ref = substr( 'spend:' . $generation_id, 0, 64 );

		$user_id = $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$table} WHERE ref = %s AND type = %s LIMIT 1", $spend_ref, self::T_SPEND ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom ledger table with no core API; $table is $wpdb->prefix . a hard-coded literal (self::table()) and every value is bound with prepare(). Balances must never be served from cache.
		return (int) $user_id;
	}

	/** Paginated ledger rows for the account tab (newest first). */
	public function history( int $user_id, int $limit = 25 ): array {
		if ( $user_id <= 0 ) {
			return array();
		}
		global $wpdb;
		$table = self::table();
		$limit = max( 1, min( 100, $limit ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT amount, balance_after, type, description, created_at FROM {$table} WHERE user_id = %d ORDER BY id DESC LIMIT %d", $user_id, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom ledger table with no core API; $table is $wpdb->prefix . a hard-coded literal (self::table()) and every value is bound with prepare(). Balances must never be served from cache.
		return is_array( $rows ) ? $rows : array();
	}

	/* ===================================================================== */
	/*  ENTITLEMENT / CONSUMPTION HELPERS (used by the REST generate path)    */
	/* ===================================================================== */

	/**
	 * Decide whether the current visitor may run a generation and, if metered,
	 * how much it costs. Called at the top of the REST /generate handler.
	 *
	 * Returns an array:
	 *   [ 'ok' => bool, 'cost' => int, 'code' => string, 'user_id' => int ]
	 *
	 * When the feature is OFF (package doesn't grant it, or admin left it off)
	 * we return ok=true / cost=0 so try-on behaves EXACTLY as before — this
	 * module never changes stores that don't opt in.
	 *
	 * @param int|null $user_id      Visitor to authorize (defaults to current).
	 * @param int      $upload_count How many of this generation's items are
	 *                               photos the shopper uploaded. Priced on top
	 *                               of the generation when the owner set uploads
	 *                               to `credits`; ignored otherwise. The caller
	 *                               MUST pass the count it has already validated
	 *                               and capped, never the raw request value.
	 */
	public function authorize( ?int $user_id = null, int $upload_count = 0 ): array {
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;

		// Feature not active → unchanged behavior (no credit gating at all).
		if ( ! $this->is_enabled() ) {
			return array( 'ok' => true, 'cost' => 0, 'code' => '', 'user_id' => $user_id );
		}

		// Free & unlimited for everyone.
		if ( 'unlimited' === $this->mode() ) {
			return array( 'ok' => true, 'cost' => 0, 'code' => '', 'user_id' => $user_id );
		}

		// Metered mode from here on.
		if ( $user_id <= 0 ) {
			// A guest can't hold a wallet — ask them to sign in / register.
			return array( 'ok' => false, 'cost' => 0, 'code' => 'login_required', 'user_id' => 0 );
		}

		// Top up the free allowance if it's due (no purchase needed).
		$this->maybe_refill_allowance( $user_id );

		// Generation price + whatever the owner charges for the shopper's own
		// item photos. One number, one wallet movement: the hold, the re-key and
		// the refund downstream all work on the total without knowing how it was
		// composed.
		$cost = $this->cost_per_generation() + max( 0, $upload_count ) * $this->uploads_cost();
		if ( $this->balance( $user_id ) < $cost ) {
			return array( 'ok' => false, 'cost' => $cost, 'code' => 'insufficient_credits', 'user_id' => $user_id );
		}
		return array( 'ok' => true, 'cost' => $cost, 'code' => '', 'user_id' => $user_id );
	}

	/* ===================================================================== */
	/*  GRANT RULES                                                           */
	/* ===================================================================== */

	/** Signup bonus — fired on user_register / woocommerce_created_customer. */
	public function on_user_register( $user_id ): void {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || ! $this->is_enabled() || 'credits' !== $this->mode() ) {
			return;
		}
		if ( get_user_meta( $user_id, self::USER_SIGNUP_META, true ) ) {
			return; // already granted
		}
		update_user_meta( $user_id, self::USER_SIGNUP_META, 1 );

		$bonus = $this->signup_bonus();
		if ( $bonus > 0 ) {
			$this->add( $user_id, $bonus, self::T_SIGNUP, __( 'Welcome bonus', 'mirrolo-virtual-try-on-for-woocommerce' ), 'signup:' . $user_id );
		}
		// Seed the first free allowance immediately if one is configured.
		$this->maybe_refill_allowance( $user_id );
	}

	/**
	 * Order paid → grant the order loyalty bonus AND any credit packages bought.
	 * Runs on both "processing" and "completed" so it works regardless of whether
	 * the store auto-completes virtual orders. Idempotent via order meta + ledger
	 * refs, so firing twice never double-credits.
	 */
	public function on_order_paid( $order_id ): void {
		$order_id = (int) $order_id;
		if ( $order_id <= 0 || ! $this->is_enabled() || 'credits' !== $this->mode() ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$user_id = (int) $order->get_user_id();
		if ( $user_id <= 0 ) {
			return; // guest order — no wallet to credit
		}

		// Guard: only process this order once (across both status hooks).
		if ( $order->get_meta( self::ORDER_CREDITED_META ) ) {
			return;
		}

		$granted_total = 0;

		// 1) Credit packages purchased in this order.
		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			if ( ! $product ) {
				continue;
			}
			$per_pack = self::pack_credits( $product );
			if ( $per_pack <= 0 ) {
				continue;
			}
			$qty    = max( 1, (int) $item->get_quantity() );
			$credits = $per_pack * $qty;
			$this->add(
				$user_id,
				$credits,
				self::T_PACKAGE,
				/* translators: %s = product name. */
				sprintf( __( 'Credit pack: %s', 'mirrolo-virtual-try-on-for-woocommerce' ), $product->get_name() ),
				'order:' . $order_id . ':item:' . $item_id
			);
			$granted_total += $credits;
		}

		// 2) Loyalty bonus for completing an order (once per order).
		$order_bonus = $this->order_bonus();
		if ( $order_bonus > 0 ) {
			$this->add(
				$user_id,
				$order_bonus,
				self::T_ORDER,
				__( 'Order reward credits', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'order:' . $order_id . ':bonus'
			);
			$granted_total += $order_bonus;
		}

		// Mark handled so the sibling status hook is a no-op.
		$order->update_meta_data( self::ORDER_CREDITED_META, 1 );
		$order->save();

		if ( $granted_total > 0 ) {
			$order->add_order_note(
				/* translators: %d = number of TryVue credits granted. */
				sprintf( __( 'Mirrolo: granted %d AI try-on credit(s) to the customer.', 'mirrolo-virtual-try-on-for-woocommerce' ), $granted_total )
			);
		}
	}

	/**
	 * Top up a customer's free allowance when it's due.
	 *   • allowance_days = 0 → granted once (first time only).
	 *   • allowance_days > 0 → refilled every N days (never stacks — we grant the
	 *     difference needed to reach the allowance, so it's a floor not a bonus).
	 */
	public function maybe_refill_allowance( int $user_id ): void {
		$amount = $this->allowance_amount();
		if ( $user_id <= 0 || $amount <= 0 || 'credits' !== $this->mode() ) {
			return;
		}
		$days = $this->allowance_days();
		$last = (int) get_user_meta( $user_id, self::USER_ALLOWANCE_META, true );
		$now  = time();

		if ( 0 === $days ) {
			if ( $last > 0 ) {
				return; // one-time allowance already granted
			}
		} elseif ( $last > 0 && ( $now - $last ) < ( $days * DAY_IN_SECONDS ) ) {
			return; // still inside the current window
		}

		// Grant only up to the allowance floor so it doesn't stack with purchases.
		$current = $this->balance( $user_id );
		$needed  = $amount - $current;
		if ( $needed > 0 ) {
			$this->add( $user_id, $needed, self::T_ALLOWANCE, __( 'Free try-on credits', 'mirrolo-virtual-try-on-for-woocommerce' ) );
		}
		update_user_meta( $user_id, self::USER_ALLOWANCE_META, $now );
	}

	/* ===================================================================== */
	/*  CREDIT-PACKAGE PRODUCTS (WooCommerce)                                 */
	/* ===================================================================== */

	/** How many credits a product grants when purchased (0 = not a pack). */
	public static function pack_credits( WC_Product $product ): int {
		if ( 'yes' !== $product->get_meta( self::PRODUCT_FLAG_META ) ) {
			return 0;
		}
		return max( 0, (int) $product->get_meta( self::PRODUCT_CREDITS_META ) );
	}

	/**
	 * List every published credit-package product, ready for a fast "buy credits"
	 * grid / popup. Each entry carries everything the front-end needs to add the
	 * pack straight to the cart (no product-page detour):
	 *
	 *   [ id, name, credits, price, priceHtml, thumb, permalink, purchasable ]
	 *
	 * Sorted cheapest → most expensive so the smallest pack shows first. Returns
	 * an empty array when the feature is off, so callers never leak packs on a
	 * plan that doesn't grant the credit economy.
	 */
	public function credit_packs(): array {
		if ( ! $this->is_enabled() || 'credits' !== $this->mode() || ! function_exists( 'wc_get_product' ) ) {
			return array();
		}

		$out = array();
		foreach ( $this->pack_product_ids() as $pack_id ) {
			$product = wc_get_product( $pack_id );
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$credits = self::pack_credits( $product );
			if ( $credits <= 0 ) {
				continue; // belt and braces — the query already requires it
			}
			$image_id = (int) $product->get_image_id();
			$out[]    = array(
				'id'          => $product->get_id(),
				'name'        => html_entity_decode( $product->get_name(), ENT_QUOTES, 'UTF-8' ),
				'credits'     => $credits,
				'price'       => html_entity_decode( wp_strip_all_tags( wc_price( (float) $product->get_price() ) ), ENT_QUOTES, 'UTF-8' ),
				'priceHtml'   => $product->get_price_html(),
				'thumb'       => $image_id ? wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' ) : '',
				'permalink'   => get_permalink( $product->get_id() ),
				'purchasable' => $product->is_purchasable() && $product->is_in_stock(),
				// The raw number, not just the formatted string: the tab divides
				// it by the credits to work out which pack is actually the best
				// value, and a shopper can check that with a calculator — so it
				// has to come from the same figure the checkout will charge.
				'priceRaw'    => (float) $product->get_price(),
			);
		}

		// Cheapest first — the smallest pack is the easiest first purchase, and
		// a shopper who is out of credits mid-try-on wants the quickest way back
		// in. Sorted here rather than in SQL so the ordering can never interact
		// with the filtering that decides WHICH packs exist.
		usort( $out, function ( $a, $b ) {
			return $a['priceRaw'] <=> $b['priceRaw'];
		} );

		return array_slice( $out, 0, 24 );
	}


	/**
	 * meta_query fragment that removes hidden credit packs from a product loop.
	 * A pack is excluded when it is BOTH flagged as a credit pack AND flagged
	 * hidden — so a visible pack (or any normal product) is never touched.
	 */
	private function hidden_packs_meta_query(): array {
		return array(
			'relation' => 'OR',
			// Product isn't a hidden pack (meta missing → normal product).
			array(
				'key'     => self::PRODUCT_HIDE_META,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => self::PRODUCT_HIDE_META,
				'value'   => 'yes',
				'compare' => '!=',
			),
		);
	}

	/**
	 * Exclude hidden packs from the main WooCommerce product query (shop,
	 * category, tag and search loops). Only active while the feature is on.
	 *
	 * @param WP_Query $q The product query (passed by reference by WooCommerce).
	 */
	public function exclude_hidden_packs_from_query( $q ): void {
		if ( is_admin() || ! $this->is_enabled() ) {
			return;
		}
		$meta_query   = (array) $q->get( 'meta_query' );
		$meta_query[] = $this->hidden_packs_meta_query();
		$q->set( 'meta_query', $meta_query );
	}

	/**
	 * Exclude hidden packs from [products]/[sale_products]/… shortcodes and the
	 * product blocks that reuse this filter.
	 */
	public function exclude_hidden_packs_shortcode( array $query_args ): array {
		if ( is_admin() || ! $this->is_enabled() ) {
			return $query_args;
		}
		$meta_query   = isset( $query_args['meta_query'] ) ? (array) $query_args['meta_query'] : array();
		$meta_query[] = $this->hidden_packs_meta_query();
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one meta key on a small, indexed set; hiding credit packs from the catalog cannot be done any other way.
		$query_args['meta_query'] = $meta_query;
		return $query_args;
	}

	/**
	 * Strip hidden packs out of a computed "related / recently viewed" product-id
	 * list (WooCommerce's related-products & recently-viewed strips run the ids
	 * through this filter before rendering).
	 *
	 * @param int[] $product_ids Candidate product ids.
	 * @return int[] Filtered ids.
	 */
	public function exclude_hidden_packs_related( $product_ids ): array {
		if ( ! is_array( $product_ids ) || empty( $product_ids ) || ! $this->is_enabled() ) {
			return (array) $product_ids;
		}
		$out = array();
		foreach ( $product_ids as $pid ) {
			$product = wc_get_product( (int) $pid );
			if ( $product
				&& 'yes' === $product->get_meta( self::PRODUCT_FLAG_META )
				&& 'yes' === $product->get_meta( self::PRODUCT_HIDE_META ) ) {
				continue; // hidden pack → drop it
			}
			$out[] = $pid;
		}
		return $out;
	}


	/** Product-editor fields: mark a product as a credit pack + set its credits. */
	public function product_fields(): void {

		echo '<div class="options_group tryvue-credit-pack">';
		woocommerce_wp_checkbox( array(
			'id'          => self::PRODUCT_FLAG_META,
			'label'       => __( 'TryVue credit package', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'description' => __( 'Purchasing this product grants the customer AI try-on credits.', 'mirrolo-virtual-try-on-for-woocommerce' ),
		) );
		woocommerce_wp_text_input( array(
			'id'                => self::PRODUCT_CREDITS_META,
			'label'             => __( 'Credits granted', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'description'       => __( 'Number of AI try-on credits added to the buyer’s balance (per unit purchased).', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'desc_tip'          => true,
			'type'              => 'number',
			'custom_attributes' => array( 'min' => '0', 'step' => '1' ),
		) );
		woocommerce_wp_checkbox( array(
			'id'          => self::PRODUCT_HIDE_META,
			'label'       => __( 'Hide from shop & catalog', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'description' => __( 'Only show this pack inside the TryVue generator and the customer’s “My Try-On Credits” page — hide it from the shop, category pages and search. It stays fully purchasable from those two places.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'desc_tip'    => true,
		) );
		echo '</div>';
	}


	/** Persist the credit-pack product fields. */
	public function save_product_fields( $post_id ): void {
		$post_id = (int) $post_id;
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}
		$is_pack = isset( $_POST[ self::PRODUCT_FLAG_META ] ) ? 'yes' : 'no'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WC handles the nonce.
		$product->update_meta_data( self::PRODUCT_FLAG_META, $is_pack );
		$credits = isset( $_POST[ self::PRODUCT_CREDITS_META ] ) ? max( 0, (int) $_POST[ self::PRODUCT_CREDITS_META ] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$product->update_meta_data( self::PRODUCT_CREDITS_META, $credits );

		// "Hide from shop & catalog": only meaningful for actual credit packs.
		$hide = ( 'yes' === $is_pack && isset( $_POST[ self::PRODUCT_HIDE_META ] ) ) ? 'yes' : 'no'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$product->update_meta_data( self::PRODUCT_HIDE_META, $hide );

		// Drive WooCommerce's native catalog visibility from that flag:
		//   • hidden  → excluded from shop, category pages AND search, yet still
		//               fully purchasable by direct add-to-cart (the generator
		//               popup + the "My Try-On Credits" page both do exactly that).
		//   • visible → the normal storefront product it was before.
		// We only ever touch visibility when this IS a pack, so toggling the pack
		// off, or editing an ordinary product, never disturbs its own visibility.
		if ( 'yes' === $is_pack ) {
			$product->set_catalog_visibility( 'yes' === $hide ? 'hidden' : 'visible' );
		}

		$product->save();
	}


	/* ===================================================================== */
	/*  "MY TRY-ON CREDITS" ACCOUNT TAB                                       */
	/* ===================================================================== */

	/**
	 * IDs of every published credit-package product.
	 *
	 * USES WP_Query, NOT wc_get_products(). This is the whole bug fix:
	 * `wc_get_products()` accepts a fixed vocabulary of arguments and silently
	 * DROPS anything it does not recognise — including a raw `meta_query`. The
	 * old query therefore filtered nothing. It asked for "the 24 cheapest
	 * published products", got 24 ordinary shop products back, and only then
	 * discarded the ones with no credits meta.
	 *
	 * On a small test store that looks like it works. On a real catalog it is a
	 * silent failure: the limit is applied BEFORE the filtering, so a shop with
	 * 53 products and one credit pack shows the shopper an empty "Buy credits"
	 * popup — and tells them no packs are available — whenever that pack is not
	 * among the 24 cheapest things in the shop.
	 *
	 * The credits clause is part of the query for the same reason: a pack that
	 * grants nothing is not a pack, and filtering it out afterwards would put
	 * the limit back on the wrong side of the filter.
	 *
	 * @param bool $incomplete_only Return the MISCONFIGURED ones instead —
	 *                              flagged as a package but granting 0 credits.
	 * @return int[]
	 */
	private function pack_product_ids( bool $incomplete_only = false ): array {
		$credits_clause = $incomplete_only
			? array(
				'relation' => 'OR',
				array( 'key' => self::PRODUCT_CREDITS_META, 'compare' => 'NOT EXISTS' ),
				array( 'key' => self::PRODUCT_CREDITS_META, 'value' => 1, 'compare' => '<', 'type' => 'NUMERIC' ),
			)
			: array( 'key' => self::PRODUCT_CREDITS_META, 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC' );

		$query = new WP_Query( array(
			'post_type'           => 'product',
			'post_status'         => 'publish',
			// A ceiling, not a page: nobody sells a hundred credit packages, and
			// an unbounded query on a table this size is not worth the risk.
			'posts_per_page'      => 100,
			'fields'              => 'ids',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			// Ordering happens in PHP after this returns. Combining an orderby
			// meta_key with a meta_query is the kind of interaction that works
			// until someone adds a clause — and there are only ever a handful of
			// packs, so sorting them here costs nothing.
			'meta_query'          => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'AND',
				array( 'key' => self::PRODUCT_FLAG_META, 'value' => 'yes', 'compare' => '=' ),
				$credits_clause,
			),
		) );
		return array_map( 'intval', (array) $query->posts );
	}

	/**
	 * Narrow the Products list to credit packages when ?tryvue_packs=1.
	 *
	 * Scoped tightly on purpose: main query only, admin only, the product list
	 * table only, and only when the flag is present — a `pre_get_posts` hook
	 * that is loose about any of those quietly filters somebody else's screen.
	 */
	public function filter_admin_pack_list( $query ): void {
		if ( ! is_admin() || ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return;
		}
		if ( empty( $_GET['tryvue_packs'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( 'product' !== $query->get( 'post_type' ) ) {
			return;
		}
		$query->set( 'meta_query', array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array(
				'key'     => self::PRODUCT_FLAG_META,
				'value'   => 'yes',
				'compare' => '=',
			),
		) );
	}

	/**
	 * How many published credit-pack products the store has.
	 *
	 * Unlike {@see credit_packs()} this does NOT require metered mode to be on:
	 * the admin screen has to be able to say "you have no packs yet" while the
	 * shop owner is still deciding how to configure the feature. That is the
	 * question the setup guide answers, and it cannot answer it with a method
	 * that returns an empty array for a second, unrelated reason.
	 */
	public function count_credit_packs(): int {
		return count( $this->pack_product_ids() );
	}

	/**
	 * Packages the shop owner started but did not finish: the "TryVue credit
	 * package" box is ticked, but "Credits granted" is empty or zero.
	 *
	 * Worth counting separately rather than folding into the total. It is the
	 * easiest mistake to make on that screen, it produces a product that sells
	 * nothing, and from the settings page it is indistinguishable from having
	 * created no packages at all — so the guide can only be honest about
	 * "you have none" if it can also say "you have one that is unfinished".
	 */
	public function count_incomplete_packs(): int {
		return count( $this->pack_product_ids( true ) );
	}

	/**
	 * Where "Buy more credits" sends a shopper.
	 *
	 * NOT the Shop page, which is what this used to fall back to. Credit packs
	 * are deliberately hidden from the catalog — that is the whole point of the
	 * "Hide from shop catalog" flag most stores turn on, and the packs the
	 * seeder creates ship that way. Pointing the button at /shop therefore sent
	 * a customer who wanted to spend money to a page where the thing they were
	 * trying to buy is invisible.
	 *
	 * The account tab is where the packs actually are: it lists them, it shows
	 * the balance and the history, and every "Buy" there adds to the cart and
	 * jumps straight to checkout. So that is the default, and the Shop page is
	 * only ever used if the admin explicitly types it in.
	 *
	 * One helper for all three call sites (the account tab's own fallback, the
	 * studio payload and the admin placeholder) so the default cannot drift
	 * between them.
	 */
	public function buy_credits_url(): string {
		$configured = trim( (string) $this->plugin->get_setting( 'credits_shop_url', '' ) );
		if ( '' !== $configured ) {
			return $configured;
		}
		if ( function_exists( 'wc_get_account_endpoint_url' ) ) {
			$account = (string) wc_get_account_endpoint_url( 'tryvue-credits' );
			if ( '' !== $account ) {
				return $account;
			}
		}
		// Last resort only — a store whose My Account page is missing entirely.
		return function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : home_url( '/' );
	}

	/** Register the My Account endpoint (URL: /my-account/tryvue-credits/). */
	public function add_account_endpoint(): void {
		if ( ! $this->is_enabled() ) {
			return;
		}
		add_rewrite_endpoint( 'tryvue-credits', EP_ROOT | EP_PAGES );
	}

	/** Insert the tab into the My Account menu (after Dashboard). */
	public function account_menu_item( array $items ): array {
		if ( ! $this->is_enabled() || 'credits' !== $this->mode() ) {
			return $items;
		}
		$new = array();
		foreach ( $items as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'dashboard' === $key ) {
				$new['tryvue-credits'] = __( 'My Try-On Credits', 'mirrolo-virtual-try-on-for-woocommerce' );
			}
		}
		// Fallback if there was no dashboard item.
		if ( ! isset( $new['tryvue-credits'] ) ) {
			$new['tryvue-credits'] = __( 'My Try-On Credits', 'mirrolo-virtual-try-on-for-woocommerce' );
		}
		return $new;
	}

	/**
	 * Are we on /my-account/tryvue-credits/ right now?
	 *
	 * NOT is_wc_endpoint_url(). That function answers a narrower question than
	 * its name promises: it looks the endpoint up in
	 * WC()->query->get_query_vars(), which is WooCommerce's OWN fixed list —
	 * orders, downloads, edit-address and the rest — and an endpoint a plugin
	 * registered with add_rewrite_endpoint() is not in it. So it returned false
	 * on the one URL it was ever asked about, and neither the stylesheet nor
	 * the buy handler was ever enqueued: the tab shipped as unstyled markup,
	 * and "Buy now" — a <button> whose only behaviour lives in that script —
	 * did nothing at all when clicked.
	 *
	 * The page renders because woocommerce_account_content() walks
	 * $wp->query_vars and fires the endpoint action for whatever it finds
	 * there. So that is the signal to read here too: same source as the thing
	 * being styled, no dependency on a list we were never a member of.
	 */
	private static function is_credits_endpoint(): bool {
		global $wp;
		return isset( $wp ) && isset( $wp->query_vars ) && is_array( $wp->query_vars )
			&& array_key_exists( 'tryvue-credits', $wp->query_vars );
	}

	/**
	 * Stylesheet + buy handler for the credits tab, on THAT endpoint only.
	 *
	 * The tab itself renders from a `woocommerce_account_*_endpoint` action,
	 * which fires inside the_content() — long after wp_enqueue_scripts has run
	 * — so the endpoint has to be recognised here instead, from the query.
	 */
	public function account_assets(): void {
		if ( ! $this->is_enabled() || 'credits' !== $this->mode() ) {
			return;
		}
		if ( ! self::is_credits_endpoint() ) {
			return;
		}

		wp_enqueue_style(
			'tryvue-credits',
			TRYVUE_URL . 'assets/css/tryvue-credits.css',
			array(),
			TRYVUE_VERSION
		);

		// The shop's own accent colours are the only dynamic part of the sheet.
		$accent  = (string) $this->plugin->get_setting( 'accent_color', '#7c3aed' );
		$accent2 = (string) $this->plugin->get_setting( 'accent_color_2', '#a855f7' );
		wp_add_inline_style(
			'tryvue-credits',
			sprintf(
				'.tvc-wrap{--tvc:%1$s;--tvc-2:%2$s;}',
				sanitize_hex_color( $accent ) ?: '#7c3aed',
				sanitize_hex_color( $accent2 ) ?: '#a855f7'
			)
		);

		// The buy button only exists when there are packs to buy.
		if ( empty( $this->credit_packs() ) ) {
			return;
		}

		wp_enqueue_script(
			'tryvue-credits',
			TRYVUE_URL . 'assets/js/tryvue-credits.js',
			array(),
			TRYVUE_VERSION,
			true
		);

		wp_localize_script(
			'tryvue-credits',
			'TryVueCredits',
			array(
				'i18n' => array(
					'adding'     => __( 'Adding…', 'mirrolo-virtual-try-on-for-woocommerce' ),
					'addFailed'  => __( 'Sorry, we could not add that pack to your cart. Please try again.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				),
			)
		);
	}

	/** Render the account tab: balance, credit-pack shop and full history. */
	public function render_account_tab(): void {
		$user_id = get_current_user_id();
		$this->maybe_refill_allowance( $user_id );
		$balance = $this->balance( $user_id );
		$cost    = $this->cost_per_generation();
		$history = $this->history( $user_id, 30 );

		// Credit-package products shown right here for a one-click purchase — no
		// need to hunt through the shop. Each "Buy" adds to the cart and jumps
		// straight to checkout.
		$packs        = $this->credit_packs();
		$checkout_url = function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '';
		$cart_url     = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '';
		$rest_url     = esc_url_raw( rest_url( 'tryvue/v1/add-to-cart' ) );
		$rest_nonce   = wp_create_nonce( 'wp_rest' );

		// Fallback link if there are no packs configured yet.
		$shop_url = $this->buy_credits_url();

		/*
		 * THE NUMBER THE SHOPPER ACTUALLY THINKS IN.
		 *
		 * What they own is credits; what they want to know is how many more
		 * times they can see a product on themselves. "128" answers a question
		 * nobody asked. "About 64 more try-ons" is the same fact in the unit
		 * the page exists to serve, and it is free to compute.
		 */
		$per_tryon = $cost > 0 ? intdiv( $balance, $cost ) : null;
		$is_empty  = ( $cost > 0 && $balance < $cost );

		/*
		 * WHICH PACK IS ACTUALLY THE BEST DEAL.
		 *
		 * Badged from the price per credit, and only when there is a real
		 * winner: two packs at the same rate with one wearing a "best value"
		 * sticker is a claim the shopper can disprove with a calculator, and a
		 * store that gets caught doing that has lost more than a sale.
		 */
		$rates = array();
		foreach ( $packs as $i => $pack ) {
			if ( $pack['credits'] > 0 && $pack['priceRaw'] > 0 ) {
				$rates[ $i ] = $pack['priceRaw'] / $pack['credits'];
			}
		}
		$best_index = null;
		if ( count( $rates ) > 1 ) {
			$sorted = $rates;
			asort( $sorted );
			$keys = array_keys( $sorted );
			// A full percent better, or it is not worth pointing at.
			if ( $sorted[ $keys[1] ] >= $sorted[ $keys[0] ] * 1.01 ) {
				$best_index = $keys[0];
			}
		}
		// Cheap credits round to the same "0.01" at two decimals, which turns
		// the whole column into noise. Three decimals only where it is needed.
		$rate_decimals = ( $rates && min( $rates ) < 0.1 ) ? 3 : 2;

		/*
		 * FREE CREDITS THAT COME BACK. A shopper about to buy a pack deserves
		 * to know some are arriving anyway, and when.
		 */
		$allow_amount = $this->allowance_amount();
		$allow_days   = $this->allowance_days();
		$next_refill  = 0;
		if ( $allow_amount > 0 && $allow_days > 0 ) {
			$last = (int) get_user_meta( $user_id, self::USER_ALLOWANCE_META, true );
			if ( $last > 0 ) {
				$next_refill = $last + ( $allow_days * DAY_IN_SECONDS );
			}
		}

		// Somewhere to SPEND them. A balance page with no way out of it is a
		// receipt; with this it is a starting point.
		$tryon_url = ( isset( $this->plugin->page ) && $this->plugin->page->enabled() )
			? $this->plugin->page->url()
			: '';

		$type_labels = array(
			self::T_SIGNUP    => __( 'Welcome bonus', 'mirrolo-virtual-try-on-for-woocommerce' ),
			self::T_ORDER     => __( 'Order reward', 'mirrolo-virtual-try-on-for-woocommerce' ),
			self::T_PACKAGE   => __( 'Credit package', 'mirrolo-virtual-try-on-for-woocommerce' ),
			self::T_ALLOWANCE => __( 'Free credits', 'mirrolo-virtual-try-on-for-woocommerce' ),
			self::T_SPEND     => __( 'Try-on', 'mirrolo-virtual-try-on-for-woocommerce' ),
			self::T_REFUND    => __( 'Refund', 'mirrolo-virtual-try-on-for-woocommerce' ),
			self::T_ADMIN     => __( 'Adjustment', 'mirrolo-virtual-try-on-for-woocommerce' ),
		);
		?>
		<div class="tvc-wrap"
			data-rest="<?php echo esc_attr( $rest_url ); ?>"
			data-nonce="<?php echo esc_attr( $rest_nonce ); ?>"
			data-checkout="<?php echo esc_attr( $checkout_url ); ?>"
			data-cart="<?php echo esc_attr( $cart_url ); ?>">

			<!-- ════════ Balance ════════ -->
			<section class="tvc-balance<?php echo $is_empty ? ' is-empty' : ''; ?>">
				<span class="tvc-balance__glow" aria-hidden="true"></span>
				<div class="tvc-balance__head">
					<div class="tvc-balance__figure">
						<span class="tvc-balance__n"><?php echo esc_html( number_format_i18n( $balance ) ); ?></span>
						<span class="tvc-balance__unit"><?php esc_html_e( 'AI try-on credits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
					</div>
					<p class="tvc-balance__means">
						<?php
						if ( 0 === $balance ) {
							esc_html_e( 'You have run out — top up to keep trying things on.', 'mirrolo-virtual-try-on-for-woocommerce' );
						} elseif ( $is_empty ) {
							// Not zero, but not enough for one more try-on either.
							// "You have run out" next to a balance of 1 reads as a
							// bug in the counter rather than as the truth it is.
							esc_html_e( 'Not quite enough left for another try-on — top up to keep going.', 'mirrolo-virtual-try-on-for-woocommerce' );
						} elseif ( null === $per_tryon ) {
							esc_html_e( 'Try-ons are free in this store.', 'mirrolo-virtual-try-on-for-woocommerce' );
						} else {
							printf(
								/* translators: 1: number of try-ons the balance is worth, 2: credits each try-on costs. */
								esc_html( _n(
									'That is about %1$s more try-on · %2$s credits each',
									'That is about %1$s more try-ons · %2$s credits each',
									$per_tryon,
									'mirrolo-virtual-try-on-for-woocommerce'
								) ),
								esc_html( number_format_i18n( $per_tryon ) ),
								esc_html( number_format_i18n( $cost ) )
							);
						}
						?>
					</p>
				</div>
				<div class="tvc-balance__actions">
					<?php if ( ! empty( $packs ) ) : ?>
						<a class="tvc-btn tvc-btn--light" href="#tvc-packs"><?php esc_html_e( 'Buy more credits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
					<?php elseif ( $shop_url ) : ?>
						<a class="tvc-btn tvc-btn--light" href="<?php echo esc_url( $shop_url ); ?>"><?php esc_html_e( 'Buy more credits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
					<?php endif; ?>
					<?php if ( $tryon_url && ! $is_empty ) : ?>
						<a class="tvc-btn tvc-btn--ghost" href="<?php echo esc_url( $tryon_url ); ?>"><?php esc_html_e( 'Try something on', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
					<?php endif; ?>
				</div>
			</section>

			<?php if ( $next_refill ) : ?>
				<p class="tvc-refill">
					<?php
					printf(
						/* translators: 1: number of free credits, 2: the date they arrive. */
						esc_html( _n(
							'%1$s free credit tops your balance back up on %2$s.',
							'%1$s free credits top your balance back up on %2$s.',
							$allow_amount,
							'mirrolo-virtual-try-on-for-woocommerce'
						) ),
						esc_html( number_format_i18n( $allow_amount ) ),
						esc_html( date_i18n( get_option( 'date_format' ), $next_refill ) )
					);
					?>
				</p>
			<?php endif; ?>

			<!-- ════════ Packs ════════ -->
			<?php if ( ! empty( $packs ) ) : ?>
				<section class="tvc-section" id="tvc-packs">
					<h3 class="tvc-h"><?php esc_html_e( 'Buy credits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></h3>
					<div class="tvc-grid">
						<?php foreach ( $packs as $i => $pack ) :
							$pack_tryons = ( $cost > 0 ) ? intdiv( $pack['credits'], $cost ) : 0;
							$is_best     = ( null !== $best_index && $i === $best_index );
							?>
							<article class="tvc-pack<?php echo $is_best ? ' is-best' : ''; ?>">
								<?php if ( $is_best ) : ?>
									<span class="tvc-pack__badge"><?php esc_html_e( 'Best value', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
								<?php endif; ?>
								<div class="tvc-pack__id">
									<?php if ( $pack['thumb'] ) : ?>
										<img class="tvc-pack__thumb" src="<?php echo esc_url( $pack['thumb'] ); ?>" alt="" loading="lazy" width="36" height="36" />
									<?php endif; ?>
									<span class="tvc-pack__name"><?php echo esc_html( $pack['name'] ); ?></span>
								</div>
								<div class="tvc-pack__figure">
									<span class="tvc-pack__n"><?php echo esc_html( number_format_i18n( $pack['credits'] ) ); ?></span>
									<span class="tvc-pack__unit"><?php
										echo esc_html( _n( 'credit', 'credits', $pack['credits'], 'mirrolo-virtual-try-on-for-woocommerce' ) );
									?></span>
								</div>
								<?php if ( $pack_tryons > 0 ) : ?>
									<span class="tvc-pack__tryons"><?php
										printf(
											/* translators: %s: how many try-ons this pack is worth. */
											esc_html( _n( 'about %s try-on', 'about %s try-ons', $pack_tryons, 'mirrolo-virtual-try-on-for-woocommerce' ) ),
											esc_html( number_format_i18n( $pack_tryons ) )
										);
									?></span>
								<?php endif; ?>
								<div class="tvc-pack__price"><?php echo wp_kses_post( $pack['priceHtml'] ); ?></div>
								<?php if ( isset( $rates[ $i ] ) && function_exists( 'wc_price' ) ) : ?>
									<div class="tvc-pack__rate"><?php
										printf(
											/* translators: %s: the price of a single credit in this pack. */
											esc_html__( '%s per credit', 'mirrolo-virtual-try-on-for-woocommerce' ),
											wp_kses_post( wc_price( $rates[ $i ], array( 'decimals' => $rate_decimals ) ) )
										);
									?></div>
								<?php endif; ?>
								<?php if ( $pack['purchasable'] ) : ?>
									<button type="button" class="tvc-btn tvc-btn--buy buy" data-product="<?php echo esc_attr( (int) $pack['id'] ); ?>"><?php esc_html_e( 'Buy now', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></button>
								<?php else : ?>
									<a class="tvc-btn tvc-btn--buy" href="<?php echo esc_url( $pack['permalink'] ); ?>"><?php esc_html_e( 'View', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
								<?php endif; ?>
							</article>
						<?php endforeach; ?>
					</div>
					<p class="tvc-note"><?php esc_html_e( 'Credits are added to your balance as soon as your payment is confirmed.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
					<?php
					/*
					 * WHERE A FAILED PURCHASE IS REPORTED.
					 *
					 * It used to be window.alert(), which blocks the page, cannot
					 * be styled, and on a phone lands as a system dialog with no
					 * relationship to the button that caused it. An empty live
					 * region here means the message appears where the shopper is
					 * already looking, and a screen reader announces it.
					 */
					?>
					<p class="tvc-error" role="alert" aria-live="polite" hidden></p>
				</section>
			<?php endif; ?>

			<!-- ════════ Activity ════════ -->
			<section class="tvc-section">
				<h3 class="tvc-h"><?php esc_html_e( 'Activity', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></h3>

				<?php if ( empty( $history ) ) : ?>
					<p class="tvc-empty"><?php esc_html_e( 'Nothing here yet. Buy a credit package or complete an order, and it will show up on this list.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
				<?php else : ?>
					<?php
					/*
					 * A LIST, NOT A TABLE.
					 *
					 * Four columns of date / activity / credits / balance is
					 * unreadable on a phone, and My Account is overwhelmingly a
					 * phone screen. The same four facts as a row of flex items
					 * reflow instead of scrolling sideways, and the running
					 * balance — the one nobody came here for — is the only thing
					 * that drops out when there is no room for it.
					 */
					?>
					<ul class="tvc-log">
						<?php foreach ( $history as $row ) :
							$amount = (int) $row->amount;
							$label  = $type_labels[ $row->type ] ?? $row->type;
							$desc   = $row->description ? $row->description : $label;
							$ts     = strtotime( $row->created_at . ' UTC' );
							$sign   = $amount >= 0 ? 'pos' : 'neg';
							?>
							<li class="tvc-log__row">
								<span class="tvc-log__mark is-<?php echo esc_attr( $sign ); ?>" aria-hidden="true"><?php echo $amount >= 0 ? '+' : '−'; ?></span>
								<span class="tvc-log__body">
									<span class="tvc-log__what"><?php echo esc_html( $desc ); ?></span>
									<span class="tvc-log__when"><?php echo esc_html( $ts ? date_i18n( get_option( 'date_format' ), $ts ) : $row->created_at ); ?></span>
								</span>
								<span class="tvc-log__amt is-<?php echo esc_attr( $sign ); ?>"><?php echo esc_html( ( $amount >= 0 ? '+' : '' ) . number_format_i18n( $amount ) ); ?></span>
								<span class="tvc-log__bal">
									<span class="tvc-log__bal-n"><?php echo esc_html( number_format_i18n( (int) $row->balance_after ) ); ?></span>
									<span class="tvc-log__bal-l"><?php esc_html_e( 'balance', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>
		</div>
		<?php
	}
}
