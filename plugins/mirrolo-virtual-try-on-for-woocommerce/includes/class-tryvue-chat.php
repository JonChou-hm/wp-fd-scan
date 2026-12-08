<?php
/**
 * AI Shopping Assistant — customer-facing chat module.
 *
 * A NEW, separate module (built exactly like the AI Product Studio) that puts a
 * conversational assistant on the storefront. Shoppers chat with it, and it
 * recommends REAL products from the store (name, options, price, link,
 * add-to-cart) grounded in a synced product catalog + a store "brain" the owner
 * fills in during onboarding.
 *
 * ENTERPRISE DESIGN:
 *   - A customer-facing WIDGET rendered on the storefront (wp_footer), enqueued
 *     for anonymous visitors — the widget only talks to our own WP REST proxy.
 *   - An admin ONBOARDING page (wp-admin submenu under Mirrolo) where the owner
 *     answers the "store brain" questions + syncs the WooCommerce catalog.
 *   - Its OWN WP REST proxy routes — the browser NEVER talks to api.tryvue.io
 *     directly; every server call is HMAC-signed here so the license secret
 *     stays server-side (mirrors class-tryvue-rest.php / class-tryvue-studio.php).
 *   - Double-gated: backend `chatAssistant` entitlement (Premium, fail-closed).
 *     Public visitor endpoints require a public REST nonce; admin endpoints
 *     additionally require manage_woocommerce.
 *   - Monetized via TryVue credits — 0.20 credits per assistant message (the
 *     server is authoritative; without a live subscription the module is dead).
 *
 * COLLABORATORS (this class stays the module's front door; the work lives in
 * focused, independently readable units):
 *   - TryVue_Chat_Catalog : product → grounding payload (pure, testable)
 *   - TryVue_Chat_Sync    : background full sync + incremental deltas
 *   - TryVue_Chat_Limits  : daily quotas + concurrency admission control
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_Chat {

	/** @var TryVue */
	private $plugin;

	/** wp-admin submenu slug. */
	const MENU_SLUG = 'tryvue-chat';

	/** Option key storing the "chat enabled + placement" settings. */
	const OPT_ENABLED        = 'chat_enabled';
	const OPT_PLACEMENT      = 'chat_placement';   // all | shop | product | none
	const OPT_PAGES          = 'chat_pages';       // array of page IDs (placement=pages)
	const OPT_GREETING       = 'chat_greeting';
	/**
	 * Local mirror of the owner's suggested opening questions.
	 *
	 * Same reasoning as the greeting beside it: the storefront needs these to
	 * paint the widget, and it cannot make an HTTP round-trip to the brain on a
	 * page view to get them.
	 */
	const OPT_QUESTIONS      = 'chat_questions';
	const OPT_LAUNCHER       = 'chat_launcher_text';
	const OPT_LAST_SYNC      = 'chat_catalog_synced_at';
	const OPT_VISION_ENABLED = 'chat_vision_enabled'; // owner switch for AI Vision (defaults ON when available)
	const OPT_ACCESS         = 'chat_access';          // everyone | members | everyone_prompt | members_prompt
	const OPT_POSITION       = 'chat_position';        // right | left — which corner hosts the launcher/panel

	/** One-time marker: the safe daily-quota defaults have been materialised. */
	const OPT_LIMITS_MIGRATED = 'chat_limits_defaulted';

	/**
	 * Local mirror of "the store brain has the answers the assistant needs".
	 *
	 * The brain itself lives upstream, but the storefront gate below runs on
	 * EVERY page view — it cannot make an HTTP round-trip to find out whether
	 * the owner filled the form in. So we record the verdict here whenever the
	 * brain is read or written through this plugin.
	 */
	const OPT_BRAIN_READY = 'chat_brain_ready';

	/**
	 * The brain fields without which the assistant cannot answer anything
	 * truthfully: who the store is, and what it sells. Everything else in the
	 * form improves the answers; these two are what make them possible.
	 */
	const BRAIN_REQUIRED = array( 'storeName', 'whatYouSell' );

	/** Transient holding the widget-safe capability snapshot. */
	const CFG_CACHE_KEY = 'tryvue_chat_cfg';

	/**
	 * How long the widget capability snapshot is cached.
	 *
	 * WHY THIS EXISTS: /chat/config was an HMAC-signed upstream round-trip for
	 * EVERY visitor who opened the widget, to fetch values that change roughly
	 * never. On a store with real traffic that is thousands of pointless calls a
	 * day, each one adding latency to the shopper's first interaction. Five
	 * minutes is short enough that a plan change lands almost immediately and
	 * long enough that the call effectively disappears.
	 */
	const CFG_CACHE_TTL = 300;

	/**
	 * Upstream timeout for one assistant turn.
	 *
	 * The assistant makes a couple of tool-calling rounds, so it needs real
	 * headroom — a truncated valid reply is a worse failure than a slow one.
	 * What makes this safe is not a short timeout but the concurrency ceiling in
	 * TryVue_Chat_Limits: a bounded number of workers can ever be held at once.
	 */
	const MESSAGE_TIMEOUT = 90;

	/**
	 * Largest AI Vision upload the proxy will forward, in bytes of base64.
	 *
	 * The widget already downscales to 1568px and targets ~1.5MB, so this is the
	 * ceiling for a hand-crafted request rather than a real one. Kept tight
	 * because this endpoint is reachable by anonymous visitors: every extra
	 * megabyte allowed is memory a stranger can make the site allocate.
	 */
	const MAX_IMAGE_BYTES = 2200000;

	/**
	 * Valid audience/access modes for the storefront widget.
	 *   - everyone         : show to everyone; anonymous visitors can chat freely.
	 *   - members          : show ONLY to logged-in customers (hidden for guests).
	 *   - everyone_prompt  : show to everyone; guests can chat, but the widget
	 *                        gently invites them to create an account/log in.
	 *   - members_prompt   : show to everyone; guests see the widget + a prompt
	 *                        to log in, but must sign in BEFORE they can send a
	 *                        message (the composer is gated until authenticated).
	 */
	const ACCESS_MODES = array( 'everyone', 'members', 'everyone_prompt', 'members_prompt' );


	public function __construct( TryVue $plugin ) {
		$this->plugin = $plugin;

		add_action( 'admin_menu', array( $this, 'menu' ), 21 );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'frontend_assets' ) );
		add_action( 'wp_footer', array( $this, 'render_widget_root' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'init', array( $this, 'maybe_migrate' ) );
	}

	/**
	 * The assistant visitor id for a signed-in customer.
	 *
	 * ONE definition, deliberately public and static. Two callers depend on this
	 * string being identical: visitor_id() below, which sends it upstream while
	 * the shopper is chatting, and TryVue_Chat_Privacy, which uses it to find
	 * that shopper again when they ask for their data or its deletion. If those
	 * two ever disagreed the failure would be silent and the worst kind — the
	 * erasure request would succeed, match zero rows, and everyone involved would
	 * read that as "there was nothing to delete".
	 *
	 * @param int $user_id WordPress user id.
	 */
	public static function account_visitor_id( int $user_id ): string {
		return 'u' . $user_id;
	}

	/**
	 * Materialise the safe daily-quota defaults for stores upgrading from a
	 * build where "unlimited" was the implicit default.
	 *
	 * Written EXPLICITLY rather than applied as a silent fallback, for one
	 * reason: a limit the owner cannot see is a limit they cannot trust. After
	 * this runs, the numbers appear in the settings screen exactly as if they
	 * had chosen them, and changing or clearing them works normally.
	 *
	 * A key that is already present is never touched — its presence proves the
	 * owner saved the widget settings at least once, so whatever is there
	 * (including a deliberate 0 = unlimited) is a real choice, not a default.
	 */
	public function maybe_migrate(): void {
		if ( '1' === (string) $this->plugin->get_setting( self::OPT_LIMITS_MIGRATED, '' ) ) {
			return;
		}
		$settings = get_option( 'tryvue_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();

		if ( ! array_key_exists( 'chat_visitor_daily_limit', $settings ) ) {
			$settings['chat_visitor_daily_limit'] = TryVue_Chat_Limits::DEFAULT_GUEST_DAILY_LIMIT;
		}
		if ( ! array_key_exists( 'chat_account_daily_limit', $settings ) ) {
			$settings['chat_account_daily_limit'] = TryVue_Chat_Limits::DEFAULT_ACCOUNT_DAILY_LIMIT;
		}
		$settings[ self::OPT_LIMITS_MIGRATED ] = '1';
		update_option( 'tryvue_settings', $settings );
	}


	/* ─────────────────────────────────────────────────────────────────────
	 *  GATES (fail-closed: backend `chatAssistant` entitlement, Premium)
	 * ─────────────────────────────────────────────────────────────────── */

	/** WordPress capability required to manage the assistant (admin side). */
	public function required_cap(): string {
		return 'manage_woocommerce';
	}

	/**
	 * Whether the AI Shopping Assistant is fully available on THIS store now:
	 *   - the license is active + subscription live (can_generate), AND
	 *   - the plan grants the chatAssistant entitlement (Premium).
	 * The server re-enforces this on every /chat/* call.
	 */
	public function is_available(): bool {
		return $this->plugin->license->can_generate()
			&& $this->plugin->license->chat_assistant_allowed();
	}

	/**
	 * Whether the widget may appear on the storefront.
	 *
	 * THREE things must be true, and the third one is the reason this comment
	 * exists. A plan that includes the assistant used to switch it on the moment
	 * the subscription landed — the widget appeared on the shop with an empty
	 * store brain and an unsynced catalog, so it greeted real shoppers and then
	 * could not answer a single question about the store. A silent bubble that
	 * says "I don't know" is worse for the merchant than no bubble at all, and
	 * they had no way to know it was happening.
	 *
	 * So availability (plan) and the owner's own switch are no longer enough:
	 * the store must also be SET UP. Until then the assistant stays invisible to
	 * shoppers while remaining fully configurable in wp-admin, and the admin
	 * screen says exactly what is missing (see setup_steps()).
	 */
	public function is_enabled(): bool {
		$enabled = $this->plugin->get_setting( self::OPT_ENABLED, '1' );
		return $this->is_available() && '1' === (string) $enabled && $this->is_ready();
	}

	/** Whether the owner has switched the widget ON, ignoring setup progress. */
	public function is_switched_on(): bool {
		return '1' === (string) $this->plugin->get_setting( self::OPT_ENABLED, '1' );
	}

	/**
	 * Has the store done the minimum that makes the assistant useful?
	 *
	 * Deliberately cheap: two local options, no HTTP call and no COUNT(*), so
	 * this can sit in front of every storefront request without costing
	 * anything. Both flags are written by the flows that satisfy them —
	 * save_brain()/get_brain() and TryVue_Chat_Sync::complete_run().
	 */
	public function is_ready(): bool {
		foreach ( $this->setup_steps() as $step ) {
			if ( $step['required'] && ! $step['done'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The go-live checklist, in the order an owner should work through it.
	 *
	 * Returned to the admin screen as-is, so the list the merchant reads and the
	 * gate the storefront enforces are literally the same data — they cannot
	 * drift into telling different stories.
	 */
	public function setup_steps(): array {
		$brain_ready = '1' === (string) $this->plugin->get_setting( self::OPT_BRAIN_READY, '' );
		$last_sync   = (string) $this->plugin->get_setting( self::OPT_LAST_SYNC, '' );
		$products    = $this->count_catalog_products();

		if ( $products > 0 ) {
			/* translators: %d: number of published products. */
			$products_body = sprintf( _n( '%d published product found.', '%d published products found.', $products, 'mirrolo-virtual-try-on-for-woocommerce' ), $products );
		} else {
			$products_body = __( 'This store has no published products yet. The assistant recommends from your own catalog, so there is nothing for it to suggest.', 'mirrolo-virtual-try-on-for-woocommerce' );
		}

		return array(
			array(
				'id'       => 'brain',
				'required' => true,
				'done'     => $brain_ready,
				'title'    => __( 'Tell the assistant about your store', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'body'     => __( 'Fill in at least your store name and what you sell. Without these two the assistant has nothing to ground its answers in, so it would greet shoppers and then be unable to help them.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'cta'      => __( 'Open Store brain', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'tab'      => 'brain',
			),
			array(
				'id'       => 'products',
				'required' => false,
				'done'     => $products > 0,
				'title'    => __( 'Have products published', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'body'     => $products_body,
				'cta'      => '',
				'tab'      => '',
			),
			array(
				'id'       => 'catalog',
				'required' => true,
				'done'     => '' !== $last_sync,
				'title'    => __( 'Sync your catalog', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'body'     => __( 'The assistant only ever recommends products it has been given. Run one full sync now; after that it keeps itself up to date as you edit products.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'cta'      => __( 'Open Catalog', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'tab'      => 'catalog',
			),
		);
	}

	/**
	 * Record whether a brain payload satisfies the minimum, and remember it.
	 *
	 * @param array $brain Brain fields as returned by, or sent to, the server.
	 */
	private function remember_brain_ready( array $brain ): bool {
		$ready = true;
		foreach ( self::BRAIN_REQUIRED as $field ) {
			if ( '' === trim( (string) ( $brain[ $field ] ?? '' ) ) ) {
				$ready = false;
				break;
			}
		}
		$this->plugin->update_setting( self::OPT_BRAIN_READY, $ready ? '1' : '' );
		return $ready;
	}

	/**
	 * Mirror the owner's suggested questions locally.
	 *
	 * The owner fills these in during onboarding and the server has always fed
	 * them to the model as "questions you may ask". The shopper never saw them —
	 * which inverted their whole purpose. The hardest moment in any chat widget
	 * is the empty composer: someone opens it, has nothing to type, and closes
	 * it again. These are the store's own answer to that, written by the person
	 * who knows what their customers actually ask.
	 *
	 * Mirrored rather than fetched for the same reason as the greeting: the
	 * widget bootstraps on a storefront page view, which cannot afford a call
	 * upstream. Stored as a plain list, capped and trimmed exactly as the save
	 * path does, so the two can never disagree about what was kept.
	 *
	 * @param array $brain Brain answers (already unwrapped from the envelope).
	 */
	private function remember_questions( array $brain ): void {
		$questions = isset( $brain['questions'] ) && is_array( $brain['questions'] )
			? $brain['questions']
			: array();

		$clean = array();
		foreach ( array_slice( $questions, 0, 8 ) as $q ) {
			$q = self::truncate( sanitize_text_field( self::as_text( $q ) ), 200 );
			if ( '' !== $q ) {
				$clean[] = $q;
			}
		}
		$this->plugin->update_setting( self::OPT_QUESTIONS, $clean );
	}

	/**
	 * The onboarding ANSWERS inside a /chat/brain payload.
	 *
	 * The server wraps them in an envelope — `{ profile: {…}, catalogCount,
	 * catalogSyncedAt, updatedAt }` — and reading that envelope as if it were
	 * the answers is what used to close the go-live gate on a store that had
	 * already filled the form in: `storeName` is not a key of the envelope, so
	 * every load of the admin screen concluded the brain was empty, wrote the
	 * flag away, hid the widget from the storefront, and asked the owner to redo
	 * work they had just saved.
	 *
	 * Unwraps when the envelope is present and passes an already-flat payload
	 * through untouched, so the same reader serves a load response and the body
	 * we ourselves sent.
	 *
	 * @param mixed $payload Decoded /chat/brain response, or the answers alone.
	 */
	private static function brain_profile( $payload ): array {
		if ( ! is_array( $payload ) ) {
			return array();
		}
		if ( isset( $payload['profile'] ) && is_array( $payload['profile'] ) ) {
			return $payload['profile'];
		}
		return $payload;
	}

	/**
	 * Whether AI Vision (photo analysis) is fully live on THIS store right now:
	 *   - the AI Shopping Assistant is enabled + available, AND
	 *   - the plan grants the chatVision entitlement (Premium sub-feature), AND
	 *   - the owner has NOT switched it off in the admin (defaults ON).
	 *
	 * The owner can independently switch this off even when their plan includes
	 * it (they may simply not want photo uploads on their storefront). The server
	 * re-enforces the entitlement + separate credit cost on every vision request.
	 */
	public function is_vision_enabled(): bool {
		if ( ! $this->is_enabled() || ! $this->plugin->license->chat_vision_allowed() ) {
			return false;
		}
		$switch = $this->plugin->get_setting( self::OPT_VISION_ENABLED, '1' );
		return '1' === (string) $switch;
	}

	/**
	 * Which corner hosts the launcher + panel: 'right' (default) or 'left'.
	 * Shared by the live widget AND the graceful-pause maintenance launcher
	 * (TryVue_Service_Notice reads the same `chat_position` setting), so the
	 * bubble never jumps sides between states.
	 */
	public function widget_position(): string {
		$pos = (string) $this->plugin->get_setting( self::OPT_POSITION, 'right' );
		return 'left' === $pos ? 'left' : 'right';
	}

	/**
	 * The owner-selected audience/access mode (validated). Defaults to
	 * 'everyone' — the least restrictive, backward-compatible behaviour.
	 */
	public function access_mode(): string {
		$mode = (string) $this->plugin->get_setting( self::OPT_ACCESS, 'everyone' );
		return in_array( $mode, self::ACCESS_MODES, true ) ? $mode : 'everyone';
	}

	/**
	 * Whether a message may actually be SENT on the current request under the
	 * access mode. This is the SERVER-SIDE gate (the widget also enforces it in
	 * the UI, but this is the authoritative check): the two "members"-flavoured
	 * modes require a logged-in user, so a guest replaying the message endpoint
	 * is rejected regardless of what the browser does.
	 */
	private function access_allows_send(): bool {
		$mode = $this->access_mode();
		if ( 'members' === $mode || 'members_prompt' === $mode ) {
			return is_user_logged_in();
		}
		return true; // everyone / everyone_prompt
	}


	/* ─────────────────────────────────────────────────────────────────────
	 *  ADMIN MENU + ONBOARDING PAGE
	 * ─────────────────────────────────────────────────────────────────── */

	public function menu(): void {
		add_submenu_page(
			'tryvue',
			__( 'AI Shopping Assistant', 'mirrolo-virtual-try-on-for-woocommerce' ),
			__( 'AI Shopping Assistant', 'mirrolo-virtual-try-on-for-woocommerce' ),
			$this->required_cap(),
			self::MENU_SLUG,
			array( $this, 'render' )
		);
	}

	/** Is the current admin screen the chat onboarding page? */
	private function is_chat_screen(): bool {
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		return $screen && false !== strpos( (string) $screen->id, self::MENU_SLUG );
	}

	/** Enqueue the onboarding SPA + styles ONLY on the chat admin screen. */
	public function admin_assets( $hook ): void {
		if ( ! $this->is_chat_screen() ) {
			return;
		}

		// The owner is about to READ the catalog size. A cached count is right
		// for the storefront gate, which only needs to know the number exists,
		// and wrong here, where a stale figure next to "sync your catalog" is
		// indistinguishable from the sync having failed.
		$this->flush_count_cache();

		wp_enqueue_style(
			'tryvue-chat-admin',
			TRYVUE_URL . 'assets/css/tryvue-chat-admin.css',
			array(),
			TRYVUE_VERSION
		);

		wp_enqueue_script(
			'tryvue-chat-admin',
			TRYVUE_URL . 'assets/js/tryvue-chat-admin.js',
			array( 'wp-element', 'wp-i18n' ),
			TRYVUE_VERSION,
			true
		);

		wp_localize_script( 'tryvue-chat-admin', 'TryVueChatAdmin', array(
			'restBase'      => esc_url_raw( rest_url( 'tryvue/v1/chat' ) ),
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'available'     => $this->is_available(),
			'enabled'       => $this->is_switched_on(),
			// Go-live gate. `setup` is the same array is_ready() decides on, so
			// the checklist the owner reads cannot disagree with the gate the
			// storefront enforces.
			'setup'         => $this->setup_steps(),
			'ready'         => $this->is_ready(),
			'live'          => $this->is_enabled(),
			'placement'     => (string) $this->plugin->get_setting( self::OPT_PLACEMENT, 'all' ),
			'pages'         => array_map( 'intval', (array) $this->plugin->get_setting( self::OPT_PAGES, array() ) ),
			'launcherText'  => (string) $this->plugin->get_setting( self::OPT_LAUNCHER, __( 'Ask our assistant', 'mirrolo-virtual-try-on-for-woocommerce' ) ),
			'position'      => $this->widget_position(),
			'visitorDailyLimit' => (int) $this->plugin->get_setting( 'chat_visitor_daily_limit', TryVue_Chat_Limits::DEFAULT_GUEST_DAILY_LIMIT ),
			'accountDailyLimit' => (int) $this->plugin->get_setting( 'chat_account_daily_limit', TryVue_Chat_Limits::DEFAULT_ACCOUNT_DAILY_LIMIT ),
			'accessMode'        => $this->access_mode(),

			'costPerMsg'    => $this->plugin->license->chat_credits_per_message(),
			'maxProducts'   => $this->plugin->license->chat_max_products(),

			// AI Vision (photo analysis) — a separate Premium sub-feature the
			// owner can independently switch on/off (defaults ON when the plan
			// grants it). Billed separately at a higher per-message cost.
			'visionAvailable'  => $this->plugin->license->chat_vision_allowed(),
			'visionEnabled'    => '1' === (string) $this->plugin->get_setting( self::OPT_VISION_ENABLED, '1' ),
			'visionCostPerMsg' => $this->plugin->license->chat_vision_credits_per_message(),


			'productCount'  => $this->count_catalog_products(),
			'lastSync'      => (string) $this->plugin->get_setting( self::OPT_LAST_SYNC, '' ),
			// The full catalog-health picture, so the screen renders the true
			// state on first paint instead of flashing "never synced".
			'sync'          => $this->plugin->chat_sync->status(),
			'pageList'      => $this->page_options(),
			// The language picker: the list, and the entry this store probably
			// needs. Both are only ever a starting point — the field is required
			// and the owner is the one who knows their customers.
			'languages'     => self::languages(),
			'suggestedLanguage' => $this->suggested_language(),
			// `from`/`to` land in style.setProperty() on the admin root, same as
			// on the storefront — guarded for the same reason.
			'accent'        => array(
				'mode'  => (string) $this->plugin->get_setting( 'accent_mode', 'gradient' ),
				'from'  => $this->safe_color( (string) $this->plugin->get_setting( 'accent_color', '#7c3aed' ), '#7c3aed' ),
				'to'    => $this->safe_color( (string) $this->plugin->get_setting( 'accent_color_2', '#a855f7' ), '#a855f7' ),
				'theme' => $this->resolve_theme(),
			),
			'portalUrl'     => 'https://app.tryvue.io/portal/#plans',
			// Shown on the locked screen only — a 20-second demo does more to
			// explain the assistant than the paragraph above it.
			'demoVideo'     => TryVue_Modules::demo_video( 'assistant' ),
		) );
	}

	/**
	 * Languages offered in the store-brain picker.
	 *
	 * Written in each language's OWN name, because that is how a shop owner
	 * recognises their market at a glance — a Greek merchant looks for Ελληνικά,
	 * not for "Greek" spelled in English.
	 *
	 * A list, and therefore incomplete by construction. That is why the picker
	 * keeps a free-text escape: this covers the markets a WooCommerce store is
	 * usually in, and the shop we did not think of must still be able to say so.
	 * The value stored is the name itself, not a code — it is read by a model
	 * that understands "Română" perfectly and would only be guessing at "ro_RO".
	 *
	 * @return array<int,array{value:string,label:string,match:string}>
	 *   `match` is the locale/country prefix used to pre-select an entry.
	 */
	public static function languages(): array {
		$list = array(
			array( 'Română', 'ro' ),        array( 'English', 'en' ),
			array( 'Deutsch', 'de' ),       array( 'Français', 'fr' ),
			array( 'Español', 'es' ),       array( 'Italiano', 'it' ),
			array( 'Português', 'pt' ),     array( 'Nederlands', 'nl' ),
			array( 'Polski', 'pl' ),        array( 'Čeština', 'cs' ),
			array( 'Slovenčina', 'sk' ),    array( 'Magyar', 'hu' ),
			array( 'Български', 'bg' ),     array( 'Hrvatski', 'hr' ),
			array( 'Srpski', 'sr' ),        array( 'Slovenščina', 'sl' ),
			array( 'Ελληνικά', 'el' ),      array( 'Türkçe', 'tr' ),
			array( 'Русский', 'ru' ),       array( 'Українська', 'uk' ),
			array( 'Svenska', 'sv' ),       array( 'Norsk', 'nb' ),
			array( 'Dansk', 'da' ),         array( 'Suomi', 'fi' ),
			array( 'Íslenska', 'is' ),      array( 'Eesti', 'et' ),
			array( 'Latviešu', 'lv' ),      array( 'Lietuvių', 'lt' ),
			array( 'العربية', 'ar' ),        array( 'עברית', 'he' ),
			array( 'فارسی', 'fa' ),          array( 'हिन्दी', 'hi' ),
			array( 'ไทย', 'th' ),            array( 'Tiếng Việt', 'vi' ),
			array( 'Bahasa Indonesia', 'id' ), array( 'Bahasa Melayu', 'ms' ),
			array( '日本語', 'ja' ),          array( '한국어', 'ko' ),
			array( '中文', 'zh' ),            array( 'Filipino', 'tl' ),
			array( 'Kiswahili', 'sw' ),     array( 'Shqip', 'sq' ),
			array( 'Македонски', 'mk' ),    array( 'Bosanski', 'bs' ),
			array( 'Català', 'ca' ),        array( 'Euskara', 'eu' ),
			array( 'Galego', 'gl' ),        array( 'Afrikaans', 'af' ),
		);
		$out = array();
		foreach ( $list as $row ) {
			$out[] = array( 'value' => $row[0], 'label' => $row[0], 'match' => $row[1] );
		}
		return $out;
	}

	/**
	 * The entry this store most likely needs, so the owner confirms rather than
	 * searches.
	 *
	 * A SUGGESTION and nothing more — it is exactly the guess that fails
	 * silently when a .com shop with an en_US locale sells into Romania, which
	 * is why the field is required even though this exists. Pre-filling a form
	 * is help; deciding on the owner's behalf is how the wrong answer gets
	 * saved without anybody reading it.
	 */
	private function suggested_language(): string {
		$signals = array();
		$locale  = strtolower( (string) get_locale() );          // ro_RO
		if ( '' !== $locale ) {
			$signals[] = substr( $locale, 0, 2 );
		}
		$country = (string) get_option( 'woocommerce_default_country', '' );
		$country = strtolower( trim( (string) strtok( $country, ':' ) ) );
		if ( '' !== $country ) {
			$signals[] = $country;
		}

		foreach ( $signals as $signal ) {
			foreach ( self::languages() as $lang ) {
				if ( $lang['match'] === $signal ) {
					return $lang['value'];
				}
			}
		}
		return '';
	}

	/** Published pages for the "show on specific pages" placement picker. */
	private function page_options(): array {
		$pages = get_pages( array( 'sort_column' => 'menu_order,post_title', 'number' => 200 ) );
		$out   = array();
		foreach ( (array) $pages as $p ) {
			$out[] = array( 'id' => (int) $p->ID, 'title' => html_entity_decode( $p->post_title, ENT_QUOTES, 'UTF-8' ) );
		}
		return $out;
	}

	/** Transient holding the published-product count. */
	const COUNT_CACHE_KEY = 'tryvue_chat_product_count';

	/**
	 * How long the product count may be reused. It feeds one ADVISORY checklist
	 * line, so minutes of staleness cost nothing, while a live count on every
	 * storefront request costs a table scan.
	 */
	const COUNT_CACHE_TTL = 300;

	/** @var int|null Per-request memo of the product count. */
	private $product_count;

	/**
	 * How many products a full sync would actually ship.
	 *
	 * Delegated to the sync engine so the number on the screen and the number
	 * the engine walks can never disagree — two independent counts of "the
	 * catalog" is exactly how a progress bar starts lying.
	 *
	 * CACHED, in two layers, because of where this is read from. setup_steps()
	 * builds the whole checklist, is_ready() walks that checklist, and
	 * should_show_widget() calls is_ready() — from BOTH wp_enqueue_scripts and
	 * wp_footer. So the uncached version ran `SELECT COUNT(*) FROM wp_posts`
	 * twice on every single storefront page view, for a number that decides
	 * nothing: the products step is advisory (`required => false`), so the gate
	 * never even looks at it. The memo collapses the two reads within a request;
	 * the transient collapses the requests.
	 */
	private function count_catalog_products(): int {
		if ( null !== $this->product_count ) {
			return $this->product_count;
		}
		$cached = get_transient( self::COUNT_CACHE_KEY );
		if ( false !== $cached ) {
			$this->product_count = (int) $cached;
			return $this->product_count;
		}
		$this->product_count = $this->plugin->chat_sync->count_products();
		set_transient( self::COUNT_CACHE_KEY, $this->product_count, self::COUNT_CACHE_TTL );
		return $this->product_count;
	}

	/**
	 * Drop the cached product count.
	 *
	 * Called when the owner is looking straight at the number and an
	 * out-of-date one would read as a bug rather than as a cache.
	 */
	public function flush_count_cache(): void {
		$this->product_count = null;
		delete_transient( self::COUNT_CACHE_KEY );
	}

	/** Resolve the effective UI theme (light|dark) — mirrors the studio module. */
	private function resolve_theme(): string {
		$setting = strtolower( trim( (string) $this->plugin->get_setting( 'admin_theme', 'auto' ) ) );
		if ( 'light' === $setting || 'dark' === $setting ) {
			return $setting;
		}
		$scheme = (string) get_user_option( 'admin_color' );
		if ( '' === $scheme ) {
			$scheme = 'fresh';
		}
		$dark_schemes = array( 'midnight', 'modern', 'ectoplasm', 'ocean', 'coffee' );
		return in_array( $scheme, $dark_schemes, true ) ? 'dark' : 'light';
	}

	/** The chat admin onboarding page: a single mount point for the SPA. */
	public function render(): void {
		if ( ! current_user_can( $this->required_cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to access the AI Shopping Assistant.', 'mirrolo-virtual-try-on-for-woocommerce' ) );
		}
		$theme = $this->resolve_theme();
		?>
		<div class="wrap">
			<div id="tryvue-chat-admin-root" class="tryvue-chat-admin" data-theme="<?php echo esc_attr( $theme ); ?>">
				<div class="tvc-boot">
					<span class="tvc-spinner" aria-hidden="true"></span>
					<p><?php esc_html_e( 'Loading AI Shopping Assistant…', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
				</div>
			</div>
		</div>
		<?php
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  STOREFRONT WIDGET (anonymous visitors)
	 * ─────────────────────────────────────────────────────────────────── */

	/** Whether the widget should render on the CURRENT storefront request. */
	private function should_show_widget(): bool {
		if ( ! $this->is_enabled() ) {
			return false;
		}
		if ( is_admin() ) {
			return false;
		}
		// Audience gate: the two "members-only" modes hide the widget entirely
		// from anonymous visitors. The "prompt" variants still render for guests
		// (the widget itself shows the sign-in call-to-action).
		if ( 'members' === $this->access_mode() && ! is_user_logged_in() ) {
			return false;
		}
		$placement = (string) $this->plugin->get_setting( self::OPT_PLACEMENT, 'all' );

		switch ( $placement ) {
			case 'none':
				return false;
			case 'shop':
				return function_exists( 'is_shop' ) && ( is_shop() || is_product_category() || is_product_tag() || is_product() );
			case 'product':
				return function_exists( 'is_product' ) && is_product();
			case 'pages':
				$ids = array_map( 'intval', (array) $this->plugin->get_setting( self::OPT_PAGES, array() ) );
				return ! empty( $ids ) && is_page( $ids );
			case 'all':
			default:
				return true;
		}
	}

	/** Enqueue the customer-facing widget assets (anonymous-capable). */
	public function frontend_assets(): void {
		if ( ! $this->should_show_widget() ) {
			return;
		}
		// GRACEFUL PAUSE: credits (almost) exhausted → don't ship the real chat
		// app at all; render_widget_root() shows a friendly self-contained
		// "we'll be right back" launcher instead so shoppers never see errors.
		if ( $this->plugin->license->service_paused() ) {
			return;
		}

		// ── LAZY BY DEFAULT ────────────────────────────────────────────────
		// The assistant is ~66KB of JS and ~36KB of CSS, and it used to load on
		// EVERY storefront page — the stylesheet in the <head>, where it blocks
		// the first paint. Almost nobody opens a chat widget, so the great
		// majority of a shop's visitors paid for the assistant in full and never
		// saw it. On a WooCommerce store that is not an abstract cost: Core Web
		// Vitals feed conversion and ranking, so the widget was taxing the sales
		// it exists to increase.
		//
		// So the heavy pair is REGISTERED, not enqueued — registered because
		// that is what makes WordPress resolve their versioned URLs for us, and
		// because a caching or optimisation plugin that filters script URLs gets
		// to do its work on a registered handle exactly as it would on an
		// enqueued one. What actually ships is the small loader below, which
		// fetches them on the first sign that a shopper is reaching for the
		// launcher. See assets/js/tryvue-chat-boot.js.
		wp_register_style(
			'tryvue-chat',
			TRYVUE_URL . 'assets/css/tryvue-chat.css',
			array(),
			TRYVUE_VERSION
		);
		wp_register_script(
			'tryvue-chat',
			TRYVUE_URL . 'assets/js/tryvue-chat.js',
			array(),
			TRYVUE_VERSION,
			true
		);
		wp_enqueue_script(
			'tryvue-chat-boot',
			TRYVUE_URL . 'assets/js/tryvue-chat-boot.js',
			array(),
			TRYVUE_VERSION,
			true
		);

		$greeting = (string) $this->plugin->get_setting(
			self::OPT_GREETING,
			__( 'Hi! Looking for something? I can help you find the perfect product.', 'mirrolo-virtual-try-on-for-woocommerce' )
		);
		$launcher = (string) $this->plugin->get_setting(
			self::OPT_LAUNCHER,
			__( 'Ask our assistant', 'mirrolo-virtual-try-on-for-woocommerce' )
		);

		// Localised onto the LOADER, which is the handle that ships. The heavy
		// script reads the same `window.TryVueChat` when it arrives.
		wp_localize_script( 'tryvue-chat-boot', 'TryVueChat', array(
			// What the loader fetches on first intent. Read back through
			// wp_scripts()/wp_styles() rather than rebuilt from TRYVUE_URL, so a
			// CDN or cache plugin that rewrote the registered URL is honoured
			// here too — rebuilding them would quietly route around it.
			'assets'     => array(
				'css' => $this->asset_url( 'style', 'tryvue-chat' ),
				'js'  => $this->asset_url( 'script', 'tryvue-chat' ),
			),
			// The browser ONLY ever calls our own WP proxy — never api.tryvue.io.
			'restUrl'    => esc_url_raw( rest_url( 'tryvue/v1' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'greeting'   => $greeting,
			'launcher'   => $launcher,
			// One-tap openers, written by the owner during onboarding. The
			// widget shows them only before the first message.
			'questions'  => array_values( (array) $this->plugin->get_setting( self::OPT_QUESTIONS, array() ) ),
			// Where the shopper is standing (see page_context()).
			'context'    => $this->page_context(),
			'position'   => $this->widget_position(),
			// Both reach a CSS custom property that the widget writes straight
			// into style.setProperty(), so they go through the same guard the
			// boot launcher's inline style uses. The settings screen already
			// stores these through sanitize_hex_color(), which is exactly why
			// the read side must agree: a value that arrived any other way
			// (WP-CLI, a migration, a plugin filtering the settings blob) would
			// otherwise be painted by one of these two paths and rejected by
			// the other, and the launcher would change colour the moment the
			// real widget replaced it.
			'accent'     => $this->safe_color( (string) $this->plugin->get_setting( 'accent_color', '#7c3aed' ), '#7c3aed' ),
			'accent2'    => $this->safe_color( (string) $this->plugin->get_setting( 'accent_color_2', '#a855f7' ), '#a855f7' ),
			'theme'      => in_array( $this->plugin->get_setting( 'admin_theme', 'light' ), array( 'light', 'dark' ), true )
				? $this->plugin->get_setting( 'admin_theme', 'light' ) : 'light',
			'cartUrl'    => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '',
			// OPT-IN credit + link. Off for every store until the owner ticks
			// the box in Display & limits — see TryVue::show_branding().
			'branding'   => $this->plugin->show_branding(),
			// Audience/access mode + whether THIS visitor is signed in, so the
			// widget can show the right sign-in prompt / gate the composer. The
			// login URL returns the shopper to the current page after auth.
			'accessMode'  => $this->access_mode(),
			'loggedIn'    => is_user_logged_in(),
			// Built from home_url(), never from the Host header: a request can
			// claim any host it likes, and a return-to URL assembled from one is
			// an open-redirect primitive handed to whoever sends it.
			'loginUrl'    => wp_login_url( home_url( add_query_arg( array() ) ) ),
			'registerUrl' => get_option( 'users_can_register' ) ? wp_registration_url() : '',

			// AI Vision (photo analysis): the widget shows the upload button ONLY
			// when the plan grants it AND the owner has left it switched ON.
			'visionEnabled'    => $this->is_vision_enabled(),
			'visionCostPerMsg' => $this->plugin->license->chat_vision_credits_per_message(),
			'i18n'       => array(
				'title'       => __( 'Shopping assistant', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'status'      => __( 'Online — usually replies instantly', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'placeholder' => __( 'Type your message…', 'mirrolo-virtual-try-on-for-woocommerce' ),

				'send'        => __( 'Send', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'thinking'    => __( 'Thinking…', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'addToCart'   => __( 'Add to cart', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'added'       => __( 'Added', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'adding'      => __( 'Adding…', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'viewCart'    => __( 'View cart', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'view'        => __( 'View', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'options'     => __( 'Options', 'mirrolo-virtual-try-on-for-woocommerce' ),
				// Rendered on a product card and on the panel's close button.
				// Both used to be English literals in the widget script, so a
				// Romanian shop showed "Out of stock" under every sold-out
				// product while every other word on the card was translated.
				'outOfStock'  => __( 'Out of stock', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'close'       => __( 'Close', 'mirrolo-virtual-try-on-for-woocommerce' ),

				// Variant picker on a product card. A variable product used to
				// offer nothing but a "View" link, so the assistant did all the
				// work of finding the right item and then sent the shopper away
				// to start again on the product page.
				/* translators: %s: option name, e.g. "Size". */
				'chooseOption'   => __( 'Choose %s', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'chooseOptions'  => __( 'Pick your options to add this to the cart.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'comboUnavailable' => __( 'That combination isn’t available.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'comboOutOfStock'  => __( 'That option is out of stock.', 'mirrolo-virtual-try-on-for-woocommerce' ),

				// Opening suggestions. Labelled for screen readers, which
				// otherwise meet a row of unexplained buttons under the
				// greeting.
				'suggestions'    => __( 'Suggested questions', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'error'       => __( 'Something went wrong. Please try again.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'unavailable' => __( 'The assistant is unavailable right now. Please try again later.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'poweredBy'   => __( 'Powered by TryVue AI', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'reset'       => __( 'New chat', 'mirrolo-virtual-try-on-for-woocommerce' ),

				// AI Vision (photo upload) strings.
				'attach'        => __( 'Attach a photo', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'photoAttached' => __( 'Photo attached', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'removePhoto'   => __( 'Remove photo', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'analyzePhoto'  => __( 'Please take a look at this photo.', 'mirrolo-virtual-try-on-for-woocommerce' ),

				// Access-mode / sign-in strings (audience gating).
				'loginRequired' => __( 'Please sign in to chat with the assistant.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'loginPrompt'   => __( 'Have an account? Sign in for a personalised experience.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'signIn'        => __( 'Sign in', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'createAccount' => __( 'Create an account', 'mirrolo-virtual-try-on-for-woocommerce' ),
			),

		) );

	}

	/**
	 * What the shopper is LOOKING AT while they type.
	 *
	 * Without this the assistant answers every question from a standing start.
	 * Someone on a product page who asks "does this come in blue?" sends the
	 * word "blue" into a blind catalog search, and the reply is a guess about
	 * the whole shop rather than an answer about the thing on their screen. The
	 * shopper is not being unclear — "this" is perfectly clear where they are
	 * standing. We were simply the only ones in the conversation who could not
	 * see it.
	 *
	 * Deliberately narrow. It reports WHERE the visitor is, never who they are,
	 * and every value is read from WordPress itself rather than from anything
	 * the browser sends, so it cannot be steered by a crafted request. The
	 * server treats it as a hint for the prompt, never as a permission.
	 *
	 * @return array Empty on a page with no commerce context worth naming.
	 */
	private function page_context(): array {
		if ( function_exists( 'is_product' ) && is_product() ) {
			// get_queried_object_id(), not get_the_ID(): this runs on
			// wp_enqueue_scripts, outside the loop, where the global post is not
			// guaranteed to be the product a theme is about to render.
			$product = wc_get_product( get_queried_object_id() );
			if ( $product && 'publish' === $product->get_status() ) {
				return array(
					'type'      => 'product',
					'productId' => (string) $product->get_id(),
					'title'     => self::truncate(
						html_entity_decode( $product->get_name(), ENT_QUOTES, 'UTF-8' ),
						200
					),
				);
			}
		}

		if ( function_exists( 'is_product_category' ) && ( is_product_category() || is_product_tag() ) ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				return array(
					'type'  => 'category',
					'title' => self::truncate(
						html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
						200
					),
				);
			}
		}

		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return array( 'type' => 'cart' );
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return array( 'type' => 'checkout' );
		}
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return array( 'type' => 'shop' );
		}

		return array();
	}

	/** The widget mount point (rendered in the footer for anonymous visitors). */
	public function render_widget_root(): void {
		if ( ! $this->should_show_widget() ) {
			return;
		}
		// GRACEFUL PAUSE: replace the real widget with the friendly maintenance
		// launcher (same familiar bubble, polished "be right back" card).
		if ( $this->plugin->license->service_paused() ) {
			TryVue_Service_Notice::render_chat_launcher( $this->plugin );
			return;
		}
		echo '<div id="tryvue-chat-root" aria-hidden="true"></div>';
		$this->render_boot_launcher();
	}

	/**
	 * The launcher a shopper sees BEFORE the assistant has been downloaded.
	 *
	 * A real <button>, with the real label, in the real corner and the owner's
	 * own colours — rendered here rather than by the loader script so it is in
	 * the tab order and announced by a screen reader before any JavaScript runs
	 * at all, and so a shopper on a slow connection can see the assistant exists
	 * instead of watching it appear late.
	 *
	 * Its styles are inlined next to it, in the footer, rather than enqueued:
	 * this is under a kilobyte, and a separate stylesheet for it would either
	 * block the first paint (the exact cost we are removing) or arrive after the
	 * button and flash it unstyled.
	 */
	private function render_boot_launcher(): void {
		$label    = (string) $this->plugin->get_setting( self::OPT_LAUNCHER, __( 'Ask our assistant', 'mirrolo-virtual-try-on-for-woocommerce' ) );
		$accent   = (string) $this->plugin->get_setting( 'accent_color', '#7c3aed' );
		$accent2  = (string) $this->plugin->get_setting( 'accent_color_2', $accent );
		$is_left  = 'left' === $this->widget_position();

		// Sanitised because both values reach a `style` attribute. A colour that
		// does not parse falls back rather than being printed.
		$accent  = $this->safe_color( $accent, '#7c3aed' );
		$accent2 = $this->safe_color( $accent2, $accent );
		?>
<style id="tryvue-chat-launch-css">
/* GEOMETRY MATCHED TO .tvc-launcher IN tryvue-chat.css, ON PURPOSE.
   This button is replaced by the real one the instant the assistant finishes
   downloading. Any difference in size, offset, radius or stacking shows up as
   the launcher visibly jumping under the shopper's cursor at exactly the moment
   they clicked it — which reads as a glitch, not as a fast load. Height, edge
   inset, padding, gap, font size and z-index below are the real launcher's own
   values, including its 480px breakpoint and the iOS safe-area allowance. */
#tryvue-chat-launch{position:fixed;bottom:20px;z-index:2147483000;display:inline-flex;align-items:center;justify-content:center;gap:10px;height:58px;padding:0 22px 0 18px;border:0;border-radius:999px;cursor:pointer;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;font-size:15px;font-weight:600;line-height:1;color:#fff;background:linear-gradient(135deg,var(--tvc-boot-from),var(--tvc-boot-to));box-shadow:0 10px 30px rgba(0,0,0,.18)}
#tryvue-chat-launch.tvc-boot--right{right:20px}
#tryvue-chat-launch.tvc-boot--left{left:20px}
#tryvue-chat-launch:focus-visible{outline:none;box-shadow:0 10px 30px rgba(0,0,0,.18),0 0 0 3px #fff,0 0 0 6px var(--tvc-boot-from)}
#tryvue-chat-launch.is-loading{opacity:.75;cursor:progress}
#tryvue-chat-launch svg{flex:0 0 auto}
@media(max-width:480px){
#tryvue-chat-launch{bottom:14px;width:56px;height:56px;padding:0;bottom:calc(14px + env(safe-area-inset-bottom,0px))}
#tryvue-chat-launch.tvc-boot--right{right:14px}
#tryvue-chat-launch.tvc-boot--left{left:14px}
#tryvue-chat-launch .tvc-boot__label{display:none}
}
@media(prefers-reduced-motion:no-preference){#tryvue-chat-launch{transition:transform .15s ease}#tryvue-chat-launch:hover{transform:translateY(-1px)}}
</style>
<button type="button"
	id="tryvue-chat-launch"
	class="<?php echo $is_left ? 'tvc-boot--left' : 'tvc-boot--right'; ?>"
	style="--tvc-boot-from:<?php echo esc_attr( $accent ); ?>;--tvc-boot-to:<?php echo esc_attr( $accent2 ); ?>"
	aria-label="<?php echo esc_attr( $label ); ?>"><?php
	// Deliberately NO aria-expanded / aria-controls here. The panel they would
	// describe does not exist until the assistant is fetched, and a button that
	// announces itself as "collapsed" while controlling nothing tells a screen
	// reader something false. The real launcher carries both the moment it
	// replaces this one.
	?><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg><span class="tvc-boot__label"><?php echo esc_html( $label ); ?></span></button>
		<?php
	}

	/**
	 * A CSS colour safe to print into a style attribute, or the fallback.
	 *
	 * Accepts only the shapes the settings screen can produce (#rgb / #rrggbb).
	 * Anything else is a stored value that did not come from the colour picker,
	 * and a style attribute is not the place to find out what it is.
	 *
	 * @param string $value    Stored colour.
	 * @param string $fallback Used when $value is not a plain hex colour.
	 */
	private function safe_color( string $value, string $fallback ): string {
		$value = trim( $value );
		return preg_match( '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value ) ? $value : $fallback;
	}

	/**
	 * The final URL WordPress will serve a registered handle from.
	 *
	 * Read back from the registry rather than rebuilt from TRYVUE_URL: caching
	 * and CDN plugins rewrite `src` on registered handles, and rebuilding the
	 * path here would route the loader around whatever they did.
	 *
	 * @param string $kind   'script' or 'style'.
	 * @param string $handle Registered handle.
	 */
	private function asset_url( string $kind, string $handle ): string {
		$registry = 'style' === $kind ? wp_styles() : wp_scripts();
		$src      = isset( $registry->registered[ $handle ] ) ? $registry->registered[ $handle ]->src : '';
		if ( ! $src ) {
			return '';
		}
		// `isset()` is true for a registered `ver` of false, which a caching
		// plugin sets when it wants no cache-buster. `?ver=` on the end of a URL
		// is not harmful, but it is not what anyone intended either.
		$ver = ! empty( $registry->registered[ $handle ]->ver )
			? $registry->registered[ $handle ]->ver
			: TRYVUE_VERSION;
		return esc_url_raw( add_query_arg( 'ver', $ver, $src ) );
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  REST PROXY (browser → WP → HMAC-signed → api.tryvue.io)
	 * ─────────────────────────────────────────────────────────────────── */

	public function register_routes(): void {
		$ns = 'tryvue/v1';

		// PUBLIC (storefront visitor) endpoints — nonce + enabled + available.
		register_rest_route( $ns, '/chat/config', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_config' ),
			'permission_callback' => array( $this, 'public_permission' ),
		) );
		register_rest_route( $ns, '/chat/message', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'message' ),
			'permission_callback' => array( $this, 'public_permission' ),
		) );
		// Nonce refresh for full-page-cached storefronts: a cached page may ship
		// a stale X-WP-Nonce (nonces expire after ~24h). The widget calls this
		// (uncached) endpoint to obtain a fresh nonce and transparently retries.
		// It leaks nothing (a REST nonce is not a secret — it is embedded in
		// every page anyway) and is only live while the widget itself is live.
		register_rest_route( $ns, '/chat/nonce', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'refresh_nonce' ),
			'permission_callback' => '__return_true',
		) );

		// ADMIN endpoints — additionally require manage_woocommerce.
		register_rest_route( $ns, '/chat/brain', array(
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_brain' ),
				'permission_callback' => array( $this, 'admin_permission' ),
			),
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'save_brain' ),
				'permission_callback' => array( $this, 'admin_permission' ),
			),
		) );
		/*
		 * AI-suggested search vocabulary. NO LONGER REACHABLE from this plugin.
		 *
		 * The screen that called it is gone. It asked a model to propose a
		 * handful of synonym groups for the owner to review and paid credits for
		 * the privilege — and the assistant now derives the same vocabulary from
		 * the whole catalog automatically, on a better model, for free, covering
		 * every word rather than the five or ten the suggester happened to pick.
		 * Keeping it on the screen meant selling something the store already had.
		 *
		 * The ROUTE stays for now, and only for the window where a browser holds
		 * a cached copy of the previous admin bundle. It can be deleted once no
		 * store is plausibly still running that build.
		 *
		 * POST rather than GET because it spends credits and runs an LLM call
		 * upstream — an ACTION, which no prefetch or cached read may trigger.
		 */
		register_rest_route( $ns, '/chat/synonyms', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'suggest_synonyms' ),
			'permission_callback' => array( $this, 'admin_permission' ),
		) );
		// Catalog sync. POST starts a BACKGROUND run and returns immediately;
		// GET reports progress. The browser is no longer the thing driving the
		// sync — it merely watches one, so closing the tab changes nothing.
		register_rest_route( $ns, '/chat/sync', array(
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'start_sync' ),
				'permission_callback' => array( $this, 'admin_permission' ),
			),
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'sync_status' ),
				'permission_callback' => array( $this, 'admin_permission' ),
			),
		) );
		register_rest_route( $ns, '/chat/settings', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'save_settings' ),
			'permission_callback' => array( $this, 'admin_permission' ),
		) );
		// Go-live checklist. Read after every step the owner completes, so the
		// screen never claims the assistant is live before the gate agrees.
		// ── WHAT THE SHOP'S CUSTOMERS ACTUALLY ASKED ──────────────────────
		// Read-only, admin-gated proxies onto the merchant-facing reporting.
		// The transcripts were being written and read by nobody; these are what
		// finally put them in front of the person paying for them.
		register_rest_route( $ns, '/chat/conversations', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'list_conversations' ),
			'permission_callback' => array( $this, 'admin_permission' ),
		) );
		register_rest_route( $ns, '/chat/conversations/(?P<id>[a-zA-Z0-9\-]+)', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_conversation' ),
			'permission_callback' => array( $this, 'admin_permission' ),
		) );
		register_rest_route( $ns, '/chat/insights', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_insights' ),
			'permission_callback' => array( $this, 'admin_permission' ),
		) );

		register_rest_route( $ns, '/chat/setup', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'setup_status' ),
			'permission_callback' => array( $this, 'admin_permission' ),
		) );
	}

	/** The checklist + gate verdict, as the admin screen needs it. */
	public function setup_status( WP_REST_Request $request ) {
		// Read after every step the owner completes, so it must reflect what
		// they just did. Not on a timer (the sync progress poll is a different
		// endpoint), so this cannot become a hot query.
		$this->flush_count_cache();
		return rest_ensure_response(
			array(
				'setup' => $this->setup_steps(),
				'ready' => $this->is_ready(),
				'live'  => $this->is_enabled(),
			)
		);
	}

	/**
	 * Public REST permission (storefront widget): a valid WP nonce is required
	 * (blocks external abuse) AND the assistant must be enabled + available.
	 * Anonymous visitors are allowed — no capability check. FAIL-CLOSED.
	 *
	 * Answers with a WP_Error rather than `false`, because the two ways a
	 * shopper can be turned away here need to stay TELLABLE APART:
	 *
	 *   - a stale nonce (403 `tryvue_bad_nonce`) is worth one silent retry with
	 *     a fresh one — that is the entire purpose of /chat/nonce on a
	 *     full-page-cached storefront;
	 *   - an assistant that is switched off or not set up (503) must NOT be
	 *     retried: the nonce was never the problem and a second attempt fails
	 *     in exactly the same way.
	 *
	 * Returning `false` collapsed both into WordPress's generic `rest_forbidden`
	 * — and, worse, into a status that DEPENDS ON THE VISITOR: 403 when signed
	 * in, 401 when not. So the widget chased a nonce it did not need, on a store
	 * where the module was simply off, and showed the shopper the failure of
	 * that chase. FAIL-CLOSED is unchanged: nothing here ever grants access.
	 *
	 * @return true|WP_Error
	 */
	public function public_permission( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! wp_verify_nonce( (string) $nonce, 'wp_rest' ) ) {
			return new WP_Error(
				'tryvue_bad_nonce',
				__( 'Your session has expired. Please refresh the page and try again.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}
		if ( ! $this->is_enabled() ) {
			return new WP_Error(
				'tryvue_chat_unavailable',
				__( 'The assistant is unavailable right now. Please try again later.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 503 )
			);
		}
		return true;
	}

	/**
	 * Admin REST permission: nonce + manage_woocommerce + available.
	 * FAIL-CLOSED.
	 *
	 * Each refusal says which of the three it was. "Sorry, you are not allowed
	 * to do that." is what WordPress prints for all of them, and an owner whose
	 * subscription lapsed reads that as a bug in the plugin rather than as
	 * something they can fix.
	 *
	 * @return true|WP_Error
	 */
	public function admin_permission( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! wp_verify_nonce( (string) $nonce, 'wp_rest' ) ) {
			return new WP_Error(
				'tryvue_bad_nonce',
				__( 'Your session has expired. Please reload this page and try again.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}
		if ( ! current_user_can( $this->required_cap() ) ) {
			return new WP_Error(
				'tryvue_forbidden',
				__( 'You do not have permission to manage the AI Shopping Assistant.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}
		if ( ! $this->is_available() ) {
			return new WP_Error(
				'tryvue_chat_not_available',
				__( 'The AI Shopping Assistant is not active on this store. Check your licence and plan under Mirrolo.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * Issue a fresh public REST nonce for the widget. Full-page caches
	 * (Cloudflare, WP Rocket…) may serve HTML carrying a nonce that has since
	 * expired; the widget calls this uncached endpoint on a 403 and retries
	 * once with the fresh nonce. A REST nonce is NOT a secret (it ships in
	 * every page), so exposing it here adds no attack surface — the endpoint
	 * only answers while the assistant itself is live (fail-closed).
	 */
	public function refresh_nonce( WP_REST_Request $request ) {
		if ( ! $this->is_enabled() ) {
			// Same code + status the message endpoint uses when the module is
			// off, so the widget has ONE thing to recognise instead of two.
			return new WP_Error(
				'tryvue_chat_unavailable',
				__( 'The assistant is unavailable right now. Please try again later.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 503 )
			);
		}
		$response = rest_ensure_response( array( 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		return $response;
	}

	/**
	 * The store's recent assistant conversations, newest first.
	 *
	 * A thin, admin-gated proxy: the server owns retention and tenant scoping,
	 * so nothing here decides who may see what beyond `admin_permission`.
	 */
	public function list_conversations( WP_REST_Request $request ) {
		$query = array();
		$take  = (int) $request->get_param( 'take' );
		if ( $take > 0 ) {
			$query['take'] = min( $take, 100 );
		}
		$before = sanitize_text_field( self::as_text( $request->get_param( 'before' ) ) );
		if ( '' !== $before ) {
			$query['before'] = $before;
		}

		$path   = '/chat/conversations' . ( empty( $query ) ? '' : '?' . http_build_query( $query ) );
		$result = $this->plugin->api->get( $path );
		if ( is_wp_error( $result ) ) {
			return $this->rest_error( $result );
		}
		return rest_ensure_response( $result );
	}

	/** One full transcript, for the merchant reading a single thread. */
	public function get_conversation( WP_REST_Request $request ) {
		$id = sanitize_text_field( self::as_text( $request->get_param( 'id' ) ) );
		if ( '' === $id ) {
			return new WP_Error( 'tryvue_bad_request', __( 'Missing conversation id.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 400 ) );
		}
		$result = $this->plugin->api->get( '/chat/conversations/' . rawurlencode( $id ) );
		if ( is_wp_error( $result ) ) {
			return $this->rest_error( $result );
		}
		return rest_ensure_response( $result );
	}

	/**
	 * The gap list — what shoppers asked for and did NOT get a product for.
	 *
	 * The most commercially useful thing the assistant produces, and until now
	 * the plugin had no way to show it.
	 */
	public function get_insights( WP_REST_Request $request ) {
		$days   = (int) $request->get_param( 'days' );
		$path   = '/chat/insights' . ( $days > 0 ? '?' . http_build_query( array( 'days' => $days ) ) : '' );
		$result = $this->plugin->api->get( $path );
		if ( is_wp_error( $result ) ) {
			return $this->rest_error( $result );
		}
		return rest_ensure_response( $result );
	}

	/**
	 * Assistant capability snapshot for the widget — proxied from the server,
	 * then FILTERED to a widget-safe whitelist. SECURITY: the raw server config
	 * includes business-sensitive fields (the store's credit balance, plan
	 * name/slug, rate limits, catalog size) that must NEVER be exposed to an
	 * anonymous storefront visitor. Only what the widget genuinely needs to
	 * render passes through.
	 */
	public function get_config( WP_REST_Request $request ) {
		$cached = get_transient( self::CFG_CACHE_KEY );
		if ( is_array( $cached ) ) {
			// `visionEnabled` is re-evaluated on every read rather than cached:
			// it depends on a LOCAL switch the owner can flip at any moment, and
			// a five-minute lag on "stop accepting customer photos" is the one
			// part of this snapshot that must never be stale.
			$cached['visionEnabled'] = ! empty( $cached['visionEnabled'] ) && $this->is_vision_enabled();
			return rest_ensure_response( $cached );
		}

		$result = $this->plugin->api->get( '/chat/config' );
		if ( is_wp_error( $result ) ) {
			// Deliberately NOT cached: a transient upstream failure must not
			// turn into five minutes of a dead widget.
			return $this->rest_error( $result, true );
		}

		$config = array(
			'enabled'             => ! empty( $result['enabled'] ),
			'configured'          => ! empty( $result['configured'] ),
			'greeting'            => isset( $result['greeting'] ) ? (string) $result['greeting'] : '',
			'maxProductsPerReply' => isset( $result['maxProductsPerReply'] ) ? (int) $result['maxProductsPerReply'] : 3,
			'visionEnabled'       => ! empty( $result['visionEnabled'] ),
		);
		set_transient( self::CFG_CACHE_KEY, $config, self::CFG_CACHE_TTL );

		$config['visionEnabled'] = $config['visionEnabled'] && $this->is_vision_enabled();
		return rest_ensure_response( $config );
	}

	/**
	 * Drop the cached capability snapshot.
	 *
	 * Called whenever something the widget bootstraps from changes locally, so
	 * an owner never has to wait out a TTL to see their own edit take effect.
	 */
	public function flush_config_cache(): void {
		delete_transient( self::CFG_CACHE_KEY );
	}

	/**
	 * Send a shopper message to the assistant. The heavy lifting (LLM call,
	 * product grounding, credit debit) happens on the TryVue server; here we
	 * just forward the conversation + a stable visitor id, then relay the reply
	 * (including any real products the assistant surfaced) back to the widget.
	 */
	public function message( WP_REST_Request $request ) {
		// GRACEFUL PAUSE: never let an in-flight conversation die with a raw
		// error once the credits run out mid-session — reply with a calm,
		// customer-safe maintenance message instead.
		if ( $this->plugin->license->service_paused() ) {
			return new WP_Error(
				'tryvue_chat_paused',
				__( 'Our assistant is getting a quick tune-up — please check back in a little while. Thank you for your patience!', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 503 )
			);
		}

		$text    = trim( self::as_text( $request->get_param( 'message' ) ) );
		$convo   = sanitize_text_field( self::as_text( $request->get_param( 'conversationId' ) ) );
		$history = (array) $request->get_param( 'history' );

		// Optional AI Vision photo. When present the shopper can send just an
		// image with no text (the assistant analyzes the photo), so a message is
		// only required when there is NO valid image attached.
		$image = $this->normalize_image( self::as_text( $request->get_param( 'image' ) ) );

		if ( '' === $text && '' === $image ) {
			return new WP_Error( 'tryvue_empty_message', __( 'Please type a message.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 400 ) );
		}

		// AUDIENCE GATE (server-authoritative): under the "members" or
		// "members_prompt" modes a message may only be sent by a logged-in
		// customer. A guest hitting this endpoint directly is rejected with a
		// 401 regardless of what the widget UI allows — the browser gate is UX,
		// this is the real enforcement.
		if ( ! $this->access_allows_send() ) {
			return new WP_Error(
				'tryvue_login_required',
				__( 'Please sign in to your account to chat with the assistant.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 401, 'code' => 'login_required' )
			);
		}


		// A photo may ONLY be forwarded when AI Vision is live on this store
		// (plan grants it + owner switched it on). FAIL-CLOSED: silently drop the
		// image otherwise so the request degrades to a plain text message.
		if ( '' !== $image && ! $this->is_vision_enabled() ) {
			$image = '';
			if ( '' === $text ) {
				return new WP_Error( 'tryvue_empty_message', __( 'Please type a message.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 400 ) );
			}
		}
		// Hard cap the message length locally (server re-validates). Multibyte-
		// safe so a Romanian/accented character is never split mid-sequence
		// (which would forward invalid UTF-8 upstream).
		$text = self::truncate( $text, 2000 );

		// Per-visitor / per-account daily cap. HARD-ENFORCED: the slot is
		// claimed atomically BEFORE anything reaches the API, so an over-quota
		// message can never cost credits, and it is refunded when the upstream
		// call fails so an error never eats a shopper's allowance. See
		// TryVue_Chat_Limits for the full contract. The TryVue server adds its
		// OWN per-visitor ceilings on top (defence in depth), so even a spoofed
		// or rotating client cannot drain credits.
		$quota = TryVue_Chat_Limits::resolve_quota( $this->plugin, $this->client_ip() );
		if ( ! TryVue_Chat_Limits::claim( $quota['key'], $quota['limit'] ) ) {
			return new WP_Error(
				'tryvue_chat_visitor_limit',
				__( 'You have reached today’s message limit. Please come back tomorrow.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 429 )
			);
		}

		// CONCURRENCY CEILING. An assistant turn holds a PHP worker for as long
		// as the model takes to answer. Without a bound, a handful of visitors
		// — or one script — can occupy every worker the host has and take the
		// whole storefront down, not just the chat. Refusing the extra turn
		// politely is strictly better than the shop going offline.
		$slot = TryVue_Chat_Limits::acquire_slot();
		if ( '' === $slot ) {
			TryVue_Chat_Limits::refund( $quota['key'] );
			return new WP_Error(
				'tryvue_chat_busy',
				__( 'The assistant is helping a lot of shoppers right now. Please try again in a moment.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 503 )
			);
		}

		// Sanitize the short history the widget sends for context (role + text).
		// Every turn is re-checked as an ARRAY first: `history` is a JSON value a
		// caller chooses, so it can just as easily be a list of strings, and only
		// an array has the two keys read here.
		$clean_history = array();
		foreach ( array_slice( $history, -12 ) as $turn ) {
			$turn    = is_array( $turn ) ? $turn : array();
			$role    = isset( $turn['role'] ) && 'assistant' === $turn['role'] ? 'assistant' : 'user';
			$content = self::truncate( self::as_text( $turn['content'] ?? '' ), 2000 );
			if ( '' !== $content ) {
				$clean_history[] = array( 'role' => $role, 'content' => $content );
			}
		}

		$body = array(
			'message'   => $text,
			'visitorId' => $this->visitor_id( self::as_text( $request->get_param( 'visitorId' ) ) ),
			'history'   => $clean_history,
		);
		if ( '' !== $convo ) {
			$body['conversationId'] = $convo;
		}
		// Where the shopper was standing when they typed. Re-derived from the
		// REQUEST rather than trusted from the widget: the browser is told what
		// page it is on so it can decide whether to send anything at all, but
		// what actually reaches the assistant is validated here. A visitor who
		// forges a productId would only be lying to themselves about which
		// product the reply discusses — but "harmless to forge" is not a reason
		// to forward unvalidated input, and a product id that reaches the
		// catalog lookup should always be one this store really published.
		$context = $this->sanitize_context( $request->get_param( 'context' ) );
		if ( ! empty( $context ) && false === get_transient( self::CTX_UNSUPPORTED_KEY ) ) {
			$body['context'] = $context;
		}
		// Forward the validated AI Vision photo (data URL or https URL). The
		// server re-validates it, enforces the chatVision entitlement, selects
		// the vision model and bills the SEPARATE higher vision credit cost.
		if ( '' !== $image ) {
			$body['image'] = $image;
		}

		// The assistant can make a couple of tool-calling rounds, so allow real
		// headroom — well above the model's worst-case latency — so a
		// slow-but-valid reply is never cut off into a generic error.
		$result = $this->plugin->api->post( '/chat/message', $body, self::MESSAGE_TIMEOUT );

		// A server that predates page context validates request bodies strictly
		// and rejects the unknown key outright, with a 400 — which would turn
		// "we can now see what the shopper is looking at" into "every message on
		// this store fails". The plugin auto-updates and the server is deployed
		// separately, so the two are NEVER guaranteed to move together: a
		// rollback, a staged rollout, or simply releasing in the wrong order is
		// enough to put a new plugin in front of an old server.
		//
		// So the feature degrades instead of breaking. The verdict is remembered
		// for an hour, because paying two upstream round-trips per message to
		// re-learn the same thing is its own outage. This mirrors what the
		// catalog sync already does with its `deleted` key.
		if ( is_wp_error( $result ) && isset( $body['context'] ) && 400 === self::error_status( $result ) ) {
			set_transient( self::CTX_UNSUPPORTED_KEY, 1, self::CTX_UNSUPPORTED_TTL );
			unset( $body['context'] );
			$result = $this->plugin->api->post( '/chat/message', $body, self::MESSAGE_TIMEOUT );
		}

		// Hand the worker back the moment the upstream call returns: everything
		// below is local work and must not hold a concurrency slot.
		TryVue_Chat_Limits::release_slot( $slot );

		if ( is_wp_error( $result ) ) {
			// Refund the visitor's daily-quota claim — a failed message must not
			// consume it.
			TryVue_Chat_Limits::refund( $quota['key'] );
			return $this->rest_error( $result, true );
		}

		// Enrich any products the assistant referenced with live WooCommerce
		// data (price, url, add-to-cart type/variations) so the widget can show
		// a real, purchasable card even if the server only returned an id.
		if ( ! empty( $result['products'] ) && is_array( $result['products'] ) ) {
			$result['products'] = $this->hydrate_products( $result['products'] );
		}

		// Keep the cached credit balance in sync for the admin dashboard.
		if ( isset( $result['creditsBalance'] ) ) {
			$this->plugin->license->update_cached_credits( (int) $result['creditsBalance'] );
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Marker: this store's server does not understand page context yet.
	 * Short-lived on purpose — the moment the server is updated, the feature
	 * comes back by itself with nothing for anyone to reset.
	 */
	const CTX_UNSUPPORTED_KEY = 'tryvue_chat_ctx_unsupported';
	const CTX_UNSUPPORTED_TTL = HOUR_IN_SECONDS;

	/**
	 * HTTP status carried by an upstream error, or 0 when the request never
	 * reached the server at all (DNS, timeout). A transport failure must never
	 * be mistaken for the server REJECTING something.
	 *
	 * @param WP_Error $error Upstream error.
	 */
	private static function error_status( WP_Error $error ): int {
		$data = $error->get_error_data();
		return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
	}

	/**
	 * Validate the page context a widget claims to be showing.
	 *
	 * The widget is handed this by PHP in the first place, so in normal use this
	 * only echoes back what we ourselves wrote. It is re-checked anyway, because
	 * "the client sends back what we gave it" describes the honest client, and
	 * the type is the only thing separating a hint in a prompt from a product id
	 * that goes on to be looked up. The title is re-read from the PRODUCT rather
	 * than taken from the request, so a crafted name can never be smuggled into
	 * the assistant's context.
	 *
	 * @param mixed $raw The `context` request parameter.
	 */
	private function sanitize_context( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$type  = sanitize_key( self::as_text( $raw['type'] ?? '' ) );
		$types = array( 'product', 'category', 'shop', 'cart', 'checkout' );
		if ( ! in_array( $type, $types, true ) ) {
			return array();
		}

		if ( 'product' === $type ) {
			// Through as_text() rather than absint() alone: absint() on an ARRAY
			// yields 1, so `{"productId":[]}` would quietly claim the shopper is
			// standing on product #1 and the assistant would answer about it.
			$id      = absint( self::as_text( $raw['productId'] ?? 0 ) );
			$product = $id ? wc_get_product( $id ) : null;
			if ( ! $product || 'publish' !== $product->get_status() ) {
				return array();
			}
			return array(
				'type'      => 'product',
				'productId' => (string) $id,
				'title'     => self::truncate(
					html_entity_decode( $product->get_name(), ENT_QUOTES, 'UTF-8' ),
					200
				),
			);
		}

		$context = array( 'type' => $type );
		if ( 'category' === $type ) {
			$title = self::truncate( sanitize_text_field( self::as_text( $raw['title'] ?? '' ) ), 200 );
			if ( '' === $title ) {
				return array();
			}
			$context['title'] = $title;
		}
		return $context;
	}

	/** Multibyte-safe truncation (never splits a UTF-8 character mid-sequence). */
	private static function truncate( string $s, int $len ): string {
		return TryVue_Chat_Catalog::truncate( $s, $len );
	}

	/**
	 * A request value as text, for input that arrives as JSON and is therefore
	 * whatever the sender felt like putting there.
	 *
	 * `(string) $request->get_param( 'message' )` reads as a safe coercion and
	 * is not one. JSON gives us arrays and objects as well as strings, and
	 * casting an array to string in PHP 8 emits "Array to string conversion" and
	 * then yields the literal word "Array" — so a request body of
	 * `{"message": []}` writes a warning into the store's error log on every
	 * attempt and forwards the word "Array" to the assistant as if a shopper had
	 * typed it. Neither is dangerous. Both are noise a stranger can generate at
	 * will, in a log the owner needs for real problems.
	 *
	 * A non-scalar is not a truncated string, it is the absence of one, so it
	 * collapses to '' and every caller's existing "empty" handling takes over:
	 * an empty message is refused, an empty conversation id starts a new thread,
	 * an empty image degrades to a text-only turn.
	 *
	 * @param mixed $value Raw request/JSON value.
	 */
	private static function as_text( $value ): string {
		if ( is_string( $value ) ) {
			return $value;
		}
		// Numbers and booleans are a sender being loose with types, not hostile;
		// keep the value. Arrays, objects and null have no text to keep.
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * A stable, non-PII visitor identity for CONVERSATION CONTINUITY.
	 *
	 * Three sources, in order of how well they identify the same human:
	 *
	 *   1. The WordPress user id, when signed in. Authoritative.
	 *   2. A random token the widget minted and keeps in its own storage. This
	 *      is what a returning shopper actually is: the IP+user-agent hash it
	 *      replaces changed every time a phone moved between wifi and mobile
	 *      data (losing the thread mid-conversation) and was IDENTICAL for every
	 *      shopper behind one office router or carrier NAT (merging strangers
	 *      into one thread). It is salted before use so the value we store is
	 *      not the value the client holds.
	 *   3. The old IP+user-agent hash, for a client that sends nothing.
	 *
	 * A client-supplied token is safe HERE and nowhere else: it decides which
	 * conversation history is continued, never what anyone is allowed to spend.
	 * Every quota stays keyed on the account or the observed IP precisely
	 * because those are the parts a visitor must not be able to choose.
	 *
	 * @param string $client_token Opaque token sent by the widget (optional).
	 */
	private function visitor_id( string $client_token = '' ): string {
		$uid = get_current_user_id();
		if ( $uid > 0 ) {
			return self::account_visitor_id( $uid );
		}

		$client_token = preg_replace( '/[^A-Za-z0-9\-]/', '', $client_token );
		if ( is_string( $client_token ) && strlen( $client_token ) >= 16 ) {
			return 'c' . substr( md5( substr( $client_token, 0, 64 ) . wp_salt( 'nonce' ) ), 0, 16 );
		}

		$ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$seed = $this->client_ip() . $ua . wp_salt( 'nonce' );
		return 'v' . substr( md5( $seed ), 0, 16 );
	}

	/**
	 * Resolve the REAL client IP, safely.
	 *
	 * REMOTE_ADDR is authoritative by default — forwarded headers (X-Real-IP,
	 * X-Forwarded-For) are attacker-controlled and are ONLY consulted when
	 * REMOTE_ADDR is a private/loopback address, i.e. the direct peer is a
	 * local reverse proxy (nginx/Apache on the same host or LAN). An external
	 * attacker always arrives with a PUBLIC REMOTE_ADDR, so they can never
	 * spoof themselves a fresh counter by faking a header. Hosts behind a CDN
	 * should use their web server's real-IP module (e.g. nginx
	 * real_ip_header) — and the `tryvue_client_ip` filter is the professional
	 * escape hatch for any custom topology.
	 */
	private function client_ip(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip     = $remote;

		$is_private = ! filter_var(
			$remote,
			FILTER_VALIDATE_IP,
			FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
		);
		if ( $is_private ) {
			foreach ( array( 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR' ) as $header ) {
				$raw = isset( $_SERVER[ $header ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) : '';
				if ( '' === $raw ) {
					continue;
				}
				// X-Forwarded-For may be a chain — the FIRST entry is the client.
				$candidate = trim( explode( ',', $raw )[0] );
				if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
					$ip = $candidate;
					break;
				}
			}
		}

		/**
		 * Filter the resolved client IP used for the per-visitor daily limit
		 * and the conversation fingerprint. Lets hosts with unusual proxy
		 * topologies (custom CDN headers, trusted-proxy lists) plug in their
		 * own resolution.
		 *
		 * @param string $ip The resolved client IP.
		 */
		return (string) apply_filters( 'tryvue_client_ip', $ip );
	}

	/**
	 * Validate + normalize a shopper-supplied AI Vision photo.
	 *
	 * Accepts ONLY:
	 *   - a base64 data URL: data:image/(png|jpe?g|webp|gif);base64,<payload>, OR
	 *   - an https:// image URL.
	 * Anything else (empty, http, javascript:, oversized) collapses to '' so the
	 * request degrades to a plain text message. The server re-validates the exact
	 * same contract; this is defense-in-depth + an early size guard.
	 *
	 * @param string $raw Raw `image` request param.
	 * @return string A safe image reference, or '' when nothing valid was sent.
	 */
	private function normalize_image( string $raw ): string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '';
		}
		// Base64 data URL. The size guard runs BEFORE the pattern match: a
		// regex over a multi-megabyte string sent by an anonymous visitor is
		// itself the thing we are defending against, so the cheap check comes
		// first. The server enforces its own hard ceiling as well.
		if ( 0 === stripos( $raw, 'data:image/' ) ) {
			if ( strlen( $raw ) > self::MAX_IMAGE_BYTES ) {
				return '';
			}
			return preg_match( '#^data:image/(png|jpe?g|webp|gif);base64,[A-Za-z0-9+/=\r\n]+$#', $raw ) ? $raw : '';
		}
		// Remote https image URL.
		if ( 0 === stripos( $raw, 'https://' ) && filter_var( $raw, FILTER_VALIDATE_URL ) ) {
			return strlen( $raw ) > 2000 ? '' : esc_url_raw( $raw );
		}
		return '';
	}

	/**
	 * Largest variation matrix worth putting on a chat card.
	 *
	 * The picker is only an improvement while it stays a better place to choose
	 * than the product page. A product with hundreds of combinations is not that
	 * — the dropdowns become unusable, and the matrix itself would be shipped to
	 * the browser inside every reply that mentions the product.
	 *
	 * The ceiling is generous on purpose: a shoe in eleven sizes and five
	 * colours is fifty-five combinations and is exactly the case the picker was
	 * built for. Past this, the card degrades to the "View" link it used to be —
	 * which is honest, and cheap, and never wrong. TRUNCATING instead would be
	 * the one unacceptable option: a matrix missing rows makes real combinations
	 * resolve to "not available", so the card would start lying about the shop's
	 * own stock.
	 */
	const MAX_CARD_VARIANTS = 60;

	/**
	 * Is this product small enough to configure inside the conversation?
	 *
	 * @param WC_Product_Variable $product Parent product.
	 */
	private function card_can_configure( WC_Product_Variable $product ): bool {
		return count( $product->get_children() ) <= self::MAX_CARD_VARIANTS;
	}

	/**
	 * Hydrate assistant-referenced products with live WooCommerce data. Each
	 * item may arrive as { id } (or already partly filled); we only ever expose
	 * PUBLISHED, purchasable products so the assistant can't surface a draft.
	 */
	private function hydrate_products( array $products ): array {
		$out = array();
		foreach ( $products as $p ) {
			$id      = absint( is_array( $p ) ? ( $p['id'] ?? 0 ) : 0 );
			$product = $id ? wc_get_product( $id ) : null;
			if ( ! $product || 'publish' !== $product->get_status() ) {
				continue;
			}
			$image_id = (int) $product->get_image_id();
			$card     = array(
				'id'        => $id,
				'title'     => html_entity_decode( $product->get_name(), ENT_QUOTES, 'UTF-8' ),
				// The store's OWN price formatting, which for a variable product
				// is the range rather than whichever end get_price() happens to
				// return. A card the shopper can now buy a variant from must not
				// advertise a number the variant does not cost.
				'price'     => TryVue_REST::price_label( $product ),
				'url'       => get_permalink( $id ),
				'thumb'     => $image_id ? wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' ) : '',
				'type'      => $product->get_type(),
				'inStock'   => $product->is_in_stock(),
				'reason'    => sanitize_text_field( self::as_text( $p['reason'] ?? '' ) ),
			);
			if ( $product instanceof WC_Product_Variable && $this->card_can_configure( $product ) ) {
				// Read the two serializers DIRECTLY rather than through
				// product_payload(). That helper only fills `attributes` and
				// `variations` when asked to (its third argument), so calling it
				// the short way shipped two empty arrays on every variable
				// product while this code read as though it were sending the
				// matrix — the card promised options it never carried. Going
				// straight to the source also skips the image gallery and the
				// niche-module mapping product_payload() builds, neither of
				// which a chat card renders.
				$card['attributes'] = TryVue_REST::variation_attributes( $product );
				$card['variations'] = TryVue_REST::variation_matrix( $product );
			}
			$out[] = $card;
		}
		return $out;
	}

	/* ── Admin: store brain ──────────────────────────────────────────────── */

	/** Load the current store brain (proxied from the server). */
	public function get_brain( WP_REST_Request $request ) {
		$result = $this->plugin->api->get( '/chat/brain' );
		if ( is_wp_error( $result ) ) {
			return $this->rest_error( $result );
		}
		// Learn the readiness verdict from what the server already holds. This is
		// what stops the new go-live gate from locking out a store that filled the
		// brain in months ago: opening the screen once re-establishes the flag,
		// with no migration step and nothing for the owner to redo.
		$profile = self::brain_profile( $result );
		$this->remember_brain_ready( $profile );
		// Same catch-up as the readiness flag above: a store that filled these
		// in before the storefront could show them gets them mirrored the first
		// time the screen is opened, with nothing for the owner to redo.
		$this->remember_questions( $profile );
		$this->flush_config_cache();
		return rest_ensure_response( $result );
	}

	/**
	 * Per-field ceilings for the store brain.
	 *
	 * These MIRROR the server's validation exactly. Duplicating them here is
	 * deliberate: without a local check, an owner who writes 2,100 characters of
	 * returns policy gets an HTTP 400 carrying a class-validator sentence about
	 * "shippingReturns must be shorter than or equal to 2000 characters" — which
	 * names a field they never saw and a rule nobody told them about. Checking
	 * locally lets us say which box is too long, in their language, before
	 * anything is sent. Truncating instead would be worse: it silently throws
	 * away words the owner deliberately wrote.
	 */
	const BRAIN_LIMITS = array(
		'storeName'       => 200,
		'whatYouSell'     => 2000,
		'tone'            => 60,
		'audience'        => 1000,
		'shippingReturns' => 2000,
		'usps'            => 2000,
		// 40, not 10. Ten was sized for a locale code ("ro_RO") back when this
		// field was an optional hint. It is now a required answer written by a
		// person in their own words, and "Bahasa Indonesia" is sixteen characters.
		// A limit that rejects a correct answer is worse than no limit.
		'language'        => 40,
		'policies'        => 2000,
		'greeting'        => 400,
		'doNotSay'        => 2000,
	);

	/** Human labels for the brain fields, used only in validation messages. */
	private function brain_labels(): array {
		return array(
			'storeName'       => __( 'Store name', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'whatYouSell'     => __( 'What you sell', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'tone'            => __( 'Tone of voice', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'audience'        => __( 'Who you sell to', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'shippingReturns' => __( 'Shipping & returns', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'usps'            => __( 'What makes you different', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'language'        => __( 'Language your customers speak', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'policies'        => __( 'Policies', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'greeting'        => __( 'Greeting', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'doNotSay'        => __( 'Things never to say', 'mirrolo-virtual-try-on-for-woocommerce' ),
		);
	}

	/** Save the store brain answers (proxied to the server). */
	public function save_brain( WP_REST_Request $request ) {
		$in = (array) $request->get_json_params();

		// Whitelist + sanitize the onboarding fields; the server re-validates.
		$body   = array();
		$labels = $this->brain_labels();
		foreach ( self::BRAIN_LIMITS as $f => $max ) {
			if ( ! isset( $in[ $f ] ) ) {
				continue;
			}
			$value = sanitize_textarea_field( self::as_text( $in[ $f ] ) );
			// Compared through the same guarded truncation the rest of the
			// module uses, so the check is multibyte-correct on every build.
			if ( self::truncate( $value, $max ) !== $value ) {
				return new WP_Error(
					'tryvue_chat_brain_too_long',
					sprintf(
						/* translators: 1: field label, 2: maximum number of characters. */
						__( '“%1$s” is too long — please keep it under %2$d characters.', 'mirrolo-virtual-try-on-for-woocommerce' ),
						$labels[ $f ] ?? $f,
						$max
					),
					array( 'status' => 400, 'field' => $f )
				);
			}
			$body[ $f ] = $value;
		}
		/*
		 * THE LANGUAGE IS REQUIRED.
		 *
		 * It stopped being a preference the day the assistant began deriving its
		 * search vocabulary from the catalog. The server reads the words in a
		 * shop's product names and works out what its customers type instead —
		 * "tricou" for a T-shirt — and that translation is only possible if it
		 * knows which language they speak.
		 *
		 * Everything else is a guess with a failure mode nobody sees: a .com
		 * shop whose WordPress locale is en_US while it sells into Romania emits
		 * no usable signal at all, so the vocabulary comes out in the catalog's
		 * own language, and every shopper searching in theirs is told the shop
		 * has nothing in stock. The products are there. Nobody can find them,
		 * and no error is raised anywhere.
		 *
		 * Enforced HERE and not only in the browser: the admin screen refuses it
		 * too, but a rule that lives only in a form is a rule a request can walk
		 * around.
		 */
		if ( ! isset( $body['language'] ) || '' === trim( (string) $body['language'] ) ) {
			return new WP_Error(
				'tryvue_chat_brain_language_required',
				__( 'Please fill in the language your customers speak. The assistant uses it to learn what shoppers search for in your store — without it, they may be told a product is unavailable when you have it in stock.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 400, 'field' => 'language' )
			);
		}

		// Suggested questions: an array of short strings. Trimmed per item as
		// well as per array — one pasted paragraph would otherwise be sent as a
		// "suggested question" and rejected downstream.
		if ( isset( $in['questions'] ) && is_array( $in['questions'] ) ) {
			$body['questions'] = array_values( array_filter( array_map(
				function ( $q ) { return self::truncate( sanitize_text_field( self::as_text( $q ) ), 200 ); },
				array_slice( $in['questions'], 0, 8 )
			) ) );
		}

		// Store search vocabulary: one comma-separated group per line. Sent as
		// an array of lines so the server can compile it without re-splitting
		// on a newline convention that differs between browsers and platforms.
		if ( isset( $in['synonyms'] ) && is_array( $in['synonyms'] ) ) {
			$body['synonyms'] = array_values( array_filter( array_map(
				function ( $s ) { return self::truncate( sanitize_text_field( self::as_text( $s ) ), 300 ); },
				array_slice( $in['synonyms'], 0, 200 )
			) ) );
		}

		// The store's WordPress locale, reported automatically. This is what lets
		// the assistant greet and answer in the shop's own language before the
		// owner has configured anything — the Language field above still wins
		// when they fill it in, because that is a choice and this is only an
		// observation.
		$body['locale'] = (string) get_locale();

		$result = $this->plugin->api->post( '/chat/brain', $body );
		if ( is_wp_error( $result ) ) {
			return $this->rest_error( $result );
		}

		// Mirror the greeting locally so the widget can render instantly.
		if ( isset( $body['greeting'] ) && '' !== $body['greeting'] ) {
			$this->plugin->update_setting( self::OPT_GREETING, $body['greeting'] );
		}
		// And the opening questions, which the widget offers as one-tap chips.
		// Written from what the SERVER stored when it echoes the profile back,
		// so an owner who clears the field sees the chips disappear rather than
		// keeping yesterday's list alive on their shop.
		if ( isset( $result['profile'] ) && is_array( $result['profile'] ) ) {
			$this->remember_questions( $result['profile'] );
		} elseif ( isset( $in['questions'] ) ) {
			$this->remember_questions( $body );
		}

		// Re-evaluate the go-live gate against what the server actually STORED —
		// falling back to what we sent only if it does not echo the profile back.
		// Clearing a required field has to close the gate again, not just open
		// it once; reading the server's copy means the flag and the brain can
		// never disagree, whatever a partial request left out.
		$this->remember_brain_ready(
			( isset( $result['profile'] ) && is_array( $result['profile'] ) )
				? $result['profile']
				: $body
		);

		// The brain feeds the widget bootstrap — the owner must see their own
		// edit on the storefront immediately, not after the cache expires.
		$this->flush_config_cache();

		return rest_ensure_response( $result );
	}

	/**
	 * How long to wait for a suggestion run before giving up on it.
	 *
	 * Deliberately ABOVE the server's own 110-second ceiling for the AI call.
	 * The two numbers used to disagree — we waited 90 seconds for something the
	 * server was still allowed to spend 110 on — so a slow run was cut off HERE,
	 * and the owner got a cURL timeout for a request that went on to succeed
	 * upstream. Whichever side gives up first writes the message they read, and
	 * that should be the side that knows what the AI actually did.
	 */
	const SYNONYMS_TIMEOUT = 120;

	/**
	 * Ask the server for search-vocabulary suggestions built from THIS store's
	 * own catalog words — the terms shoppers type that the product titles never
	 * say ("manusi" for Gloves, "polizor" for an angle grinder).
	 *
	 * Nothing is saved here. The server returns proposals that it has already
	 * validated against the catalog and proven with a real search, each carrying
	 * the number of products it unlocks; the owner ticks what fits their niche
	 * and saves them through the normal brain endpoint.
	 *
	 * A generous timeout: the upstream call runs one LLM completion and then
	 * re-searches the catalog once per proposed word, which is the whole point —
	 * it is slower than a read, and rushing it would truncate the proof.
	 */
	public function suggest_synonyms( WP_REST_Request $request ) {
		// WHO this shop sells to. WordPress is the only party that actually knows:
		// the server can guess a market from a ccTLD, but a .com store in São
		// Paulo is invisible to that guess while `pt_BR` is not. Sent as hints —
		// the server treats them as one input to a prompt, never as a gate, so an
		// exotic locale can only ever help.
		$country = (string) get_option( 'woocommerce_default_country', '' );
		// Woo stores base location as "DE" or "DE:BE" (country:state).
		$country = strtoupper( trim( (string) strtok( $country, ':' ) ) );

		$result = $this->plugin->api->post( '/chat/synonyms/suggest', array(
			'locale'  => (string) get_locale(),
			'country' => $country,
		), self::SYNONYMS_TIMEOUT );
		if ( is_wp_error( $result ) ) {
			// The server answers with a machine code ("catalog_empty"). Shown raw
			// it reads like a crash; the shop owner needs the sentence that tells
			// them what to DO about it.
			$codes = array(
				'assistant_not_configured' => __( 'Fill in the store brain and sync your catalog first — the suggestions are built from your own products.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'catalog_empty'            => __( 'Your catalog has not been synced yet. Open the Catalog tab and sync it, then try again.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'insufficient_credits'     => __( 'Not enough credits for a suggestion run. Top up and try again.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'rate_limited'             => __( 'You have run this a few times in the last hour. Please wait a little before trying again.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'assistant_unavailable'    => __( 'The AI could not be reached just now. Nothing was charged — please try again in a moment.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			);
			$code = $result->get_error_message();
			if ( isset( $codes[ $code ] ) ) {
				return new WP_Error(
					'tryvue_chat_synonyms',
					$codes[ $code ],
					array( 'status' => 400 )
				);
			}
			return $this->rest_error( $result );
		}
		return rest_ensure_response( $result );
	}

	/* ── Admin: catalog sync ─────────────────────────────────────────────── */

	/**
	 * Start a full catalog sync IN THE BACKGROUND and return immediately.
	 *
	 * The browser used to drive this loop page by page, which meant a closed
	 * tab, a sleeping laptop or a single 500 at page 20 of 50 left the server
	 * holding a truncated catalog. Now the request only asks for a run; the work
	 * is done by scheduled jobs that resume from a cursor and survive anything
	 * the browser does. The SPA polls GET /chat/sync purely to watch.
	 *
	 * Idempotent: pressing the button while a healthy run is in flight reports
	 * that run rather than starting a competing one.
	 */
	public function start_sync( WP_REST_Request $request ) {
		$this->plugin->chat_sync->start( 'manual' );
		return rest_ensure_response( $this->plugin->chat_sync->status() );
	}

	/**
	 * Report catalog health: progress, freshness, and whether the snapshot on
	 * the server is known to be whole.
	 *
	 * Also NUDGES a stalled run. Some hosts disable WP-Cron without installing a
	 * real one, and on those sites a background job would simply never fire. As
	 * long as the owner has this screen open we run a batch inline — bounded by
	 * the engine's own time budget — so a broken cron degrades into a slower
	 * sync instead of a feature that silently does nothing.
	 */
	public function sync_status( WP_REST_Request $request ) {
		$this->plugin->chat_sync->nudge();
		return rest_ensure_response( $this->plugin->chat_sync->status() );
	}


	/* ── Admin: widget settings (placement, launcher, enabled) ───────────── */

	public function save_settings( WP_REST_Request $request ) {
		$in = (array) $request->get_json_params();

		if ( isset( $in['enabled'] ) ) {
			$this->plugin->update_setting( self::OPT_ENABLED, ! empty( $in['enabled'] ) ? '1' : '0' );
		}
		if ( isset( $in['placement'] ) ) {
			$placement = sanitize_key( self::as_text( $in['placement'] ) );
			if ( ! in_array( $placement, array( 'all', 'shop', 'product', 'pages', 'none' ), true ) ) {
				$placement = 'all';
			}
			$this->plugin->update_setting( self::OPT_PLACEMENT, $placement );
		}
		if ( isset( $in['pages'] ) && is_array( $in['pages'] ) ) {
			$this->plugin->update_setting( self::OPT_PAGES, array_map( 'absint', $in['pages'] ) );
		}
		if ( isset( $in['launcherText'] ) ) {
			$this->plugin->update_setting( self::OPT_LAUNCHER, sanitize_text_field( self::as_text( $in['launcherText'] ) ) );
		}
		if ( isset( $in['position'] ) ) {
			$pos = sanitize_key( self::as_text( $in['position'] ) );
			$this->plugin->update_setting( self::OPT_POSITION, 'left' === $pos ? 'left' : 'right' );
		}
		if ( isset( $in['visitorDailyLimit'] ) ) {
			$this->plugin->update_setting( 'chat_visitor_daily_limit', max( 0, absint( $in['visitorDailyLimit'] ) ) );
		}
		if ( isset( $in['accountDailyLimit'] ) ) {
			$this->plugin->update_setting( 'chat_account_daily_limit', max( 0, absint( $in['accountDailyLimit'] ) ) );
		}
		if ( isset( $in['accessMode'] ) ) {
			$mode = sanitize_key( self::as_text( $in['accessMode'] ) );
			if ( ! in_array( $mode, self::ACCESS_MODES, true ) ) {
				$mode = 'everyone';
			}
			$this->plugin->update_setting( self::OPT_ACCESS, $mode );
		}

		// AI Vision on/off — the owner may switch this off even when their plan
		// grants it (they simply may not want photo uploads on the storefront).
		if ( isset( $in['visionEnabled'] ) ) {
			$this->plugin->update_setting( self::OPT_VISION_ENABLED, ! empty( $in['visionEnabled'] ) ? '1' : '0' );
		}

		// Placement, audience and the vision switch all change what the widget
		// bootstrap should say — invalidate the cached snapshot immediately.
		$this->flush_config_cache();

		return rest_ensure_response( array(
			'ok'                => true,
			'enabled'           => '1' === (string) $this->plugin->get_setting( self::OPT_ENABLED, '1' ),
			'placement'         => (string) $this->plugin->get_setting( self::OPT_PLACEMENT, 'all' ),
			'visionEnabled'     => '1' === (string) $this->plugin->get_setting( self::OPT_VISION_ENABLED, '1' ),
			'accessMode'        => $this->access_mode(),
			'position'          => $this->widget_position(),
			'visitorDailyLimit' => (int) $this->plugin->get_setting( 'chat_visitor_daily_limit', TryVue_Chat_Limits::DEFAULT_GUEST_DAILY_LIMIT ),
			'accountDailyLimit' => (int) $this->plugin->get_setting( 'chat_account_daily_limit', TryVue_Chat_Limits::DEFAULT_ACCOUNT_DAILY_LIMIT ),
		) );
	}

	/**
	 * Translate a WP_Error from the API client into a REST error with status.
	 *
	 * @param WP_Error $error  The upstream error.
	 * @param bool     $public True when the response reaches an anonymous
	 *                         storefront visitor: unknown/unmapped errors are
	 *                         then collapsed to a generic, friendly message so
	 *                         raw upstream details ("API error (HTTP 500)")
	 *                         never leak to shoppers. Admin responses keep the
	 *                         detailed message for troubleshooting.
	 */
	private function rest_error( WP_Error $error, bool $public = false ) {
		$data        = $error->get_error_data();
		$status      = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500;
		$body        = is_array( $data ) && isset( $data['data'] ) && is_array( $data['data'] ) ? $data['data'] : array();
		$server_code = isset( $body['code'] ) ? (string) $body['code'] : '';

		$map = array(
			'subscription_required'      => __( 'The shopping assistant requires an active subscription.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'chat_assistant_not_available' => __( 'The AI Shopping Assistant is not included in your current plan. Upgrade to Premium to unlock it.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'insufficient_credits'       => __( 'You are out of credits. Top up to keep the assistant running.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'rate_limited'               => __( 'Too many messages — please wait a moment and try again.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'anomaly_blocked'            => __( 'Service temporarily paused. Please try again later.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'chat_provider_not_configured' => __( 'The assistant is temporarily unavailable. Please try again later.', 'mirrolo-virtual-try-on-for-woocommerce' ),
		);
		// CUSTOMER-SAFE OVERRIDES: a shopper must NEVER learn the store ran out
		// of credits or has a billing problem — collapse those to the same calm
		// "be right back" tone as the graceful pause state.
		$public_map = array(
			'insufficient_credits'  => __( 'Our assistant is getting a quick tune-up — please check back in a little while. Thank you for your patience!', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'subscription_required' => __( 'Our assistant is getting a quick tune-up — please check back in a little while. Thank you for your patience!', 'mirrolo-virtual-try-on-for-woocommerce' ),
		);

		// A request that never got an ANSWER is not an application error and must
		// not be reported as one. WordPress surfaces it as `http_request_failed`
		// carrying whatever cURL said — "cURL error 28: Operation timed out after
		// 90000 milliseconds with 0 bytes received" — which reads to a shop owner
		// as a crash, gives no hint that the work may well have completed on our
		// side, and tells them nothing about what to do next. Say all three
		// things instead, and keep 504 (not 500) so the status code agrees with
		// the sentence.
		if ( 'http_request_failed' === $error->get_error_code() ) {
			$raw = $error->get_error_message();
			$is_timeout = ( false !== stripos( $raw, 'timed out' ) )
				|| ( false !== stripos( $raw, 'timeout' ) )
				|| ( false !== stripos( $raw, 'operation aborted' ) );

			return new WP_Error(
				'tryvue_chat_error',
				$public
					? __( 'The assistant is unavailable right now. Please try again later.', 'mirrolo-virtual-try-on-for-woocommerce' )
					: ( $is_timeout
						? __( 'TryVue did not answer in time, so we stopped waiting. The work may still have finished on our side — reload this page in a minute and check before trying again.', 'mirrolo-virtual-try-on-for-woocommerce' )
						: __( 'We could not reach TryVue from your server. This is usually a temporary network or firewall issue on the hosting side — please try again in a moment.', 'mirrolo-virtual-try-on-for-woocommerce' )
					),
				array( 'status' => $is_timeout ? 504 : 502, 'code' => $is_timeout ? 'upstream_timeout' : 'upstream_unreachable' )
			);
		}

		if ( $public && $server_code && isset( $public_map[ $server_code ] ) ) {
			$message = $public_map[ $server_code ];
		} elseif ( $server_code && isset( $map[ $server_code ] ) ) {
			$message = $map[ $server_code ];
		} elseif ( $public ) {
			$message = __( 'The assistant is unavailable right now. Please try again later.', 'mirrolo-virtual-try-on-for-woocommerce' );
		} else {
			$message = $error->get_error_message();
		}

		return new WP_Error( 'tryvue_chat_error', $message, array( 'status' => $status, 'code' => $server_code ) );
	}
}
