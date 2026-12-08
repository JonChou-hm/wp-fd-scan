<?php
/**
 * Frontend: try-on button on the product page + popup container + assets.
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_Frontend {

	/** Shortcode tag that renders the try-on trigger. */
	const SHORTCODE = 'mirrolo_button';


	/** @var TryVue */
	private $plugin;

	/**
	 * Whether the studio assets were actually enqueued for THIS request.
	 *
	 * This is what decides if the popup mount point gets printed. Keying it on
	 * `is_product()` (as it used to be) meant a `[mirrolo_button]` placed on a
	 * landing page, a category description or any non-product template rendered
	 * a button with no CSS, no JS and no `#tryvue-root` to open into — a button
	 * that silently did nothing when clicked.
	 *
	 * @var bool
	 */
	private $assets_enqueued = false;

	/**
	 * True when the assets were enqueued for the EMBEDDED studio (the standalone
	 * landing page). That template prints its own `#tryvue-root`, so the footer
	 * hook must not print a second element with the same id.
	 *
	 * @var bool
	 */
	private $embed_mode = false;

	public function __construct( TryVue $plugin ) {
		$this->plugin = $plugin;

		$position = $plugin->get_setting( 'button_position', 'after_add_to_cart' );
		$hook     = 'after_add_to_cart' === $position
			? 'woocommerce_after_add_to_cart_button'
			: 'woocommerce_before_add_to_cart_button';

		add_action( $hook, array( $this, 'render_button' ) );
		add_action( 'wp_footer', array( $this, 'render_popup_root' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_shortcode( self::SHORTCODE, array( $this, 'shortcode_button' ) );
	}

	/** How the product-page button behaves: popup | page | both. */
	private function button_behavior(): string {
		$b = (string) $this->plugin->get_setting( 'button_behavior', 'popup' );
		return in_array( $b, array( 'popup', 'page', 'both' ), true ) ? $b : 'popup';
	}

	/** Icon markup used on the trigger buttons. */
	private function star_icon(): string {
		return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l1.9 5.8H20l-4.9 3.6 1.9 5.8-5-3.6-5 3.6 1.9-5.8L4 8.8h6.1z"/></svg>';
	}

	/**
	 * wp_kses allowlist for button_html().
	 *
	 * wp_kses_post() would be the obvious choice but it strips <svg>, which is
	 * the whole star icon — so the exact tag set the builder emits is spelled
	 * out here instead. Anything the builder does not produce stays out.
	 */
	private static function button_allowed_html(): array {
		return array(
			'button' => array(
				'type'             => true,
				'class'            => true,
				'data-tryvue-open' => true,
				'data-product-id'  => true,
				'data-module'      => true,
				'data-mode'        => true,
			),
			'a'      => array(
				'class' => true,
				'href'  => true,
			),
			'span'   => array( 'class' => true ),
			'svg'    => array(
				'width'        => true,
				'height'       => true,
				'viewbox'      => true,
				'fill'         => true,
				'stroke'       => true,
				'stroke-width' => true,
				'aria-hidden'  => true,
			),
			'path'   => array(
				'd'    => true,
				'fill' => true,
			),
		);
	}

	/** Build the button(s) HTML for a resolved module + product. */
	private function button_html( WC_Product $product, array $module ): string {
		$behavior = $this->button_behavior();
		$label    = $this->plugin->modules->button_text( $module );
		$out      = '';

		// Popup trigger.
		if ( 'popup' === $behavior || 'both' === $behavior ) {
			$out .= sprintf(
				'<button type="button" class="tryvue-open-btn" data-tryvue-open data-product-id="%d" data-module="%s" data-mode="%s">%s<span>%s</span></button>',
				esc_attr( $product->get_id() ),
				esc_attr( $module['id'] ),
				esc_attr( $module['mode'] ),
				$this->star_icon(),
				esc_html( $label )
			);
		}

		// Dedicated-page link.
		if ( ( 'page' === $behavior || 'both' === $behavior ) && $this->plugin->page->enabled() ) {
			$url = add_query_arg(
				array( 'product' => $product->get_id(), 'module' => $module['id'] ),
				$this->plugin->page->url()
			);
			$page_label = 'both' === $behavior ? __( 'Open full studio', 'mirrolo-virtual-try-on-for-woocommerce' ) : $label;
			$out       .= sprintf(
				'<a class="tryvue-open-btn tryvue-page-link" href="%s">%s<span>%s</span></a>',
				esc_url( $url ),
				$this->star_icon(),
				esc_html( $page_label )
			);
		}

		return $out;
	}

	/** The "See it on you" button on single product pages. */
	public function render_button(): void {
		if ( ! is_product() || ! $this->plugin->license->can_generate() ) {
			return;
		}
		global $product;
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$module = $this->plugin->modules->module_for_product( $product );
		if ( ! $module ) {
			return;
		}
		// GRACEFUL PAUSE: credits (almost) exhausted → show a friendly, on-brand
		// "we'll be right back" card instead of a button that would only fail.
		if ( $this->plugin->license->service_paused() ) {
			TryVue_Service_Notice::render_frontend_panel( $this->plugin );
			return;
		}
		echo wp_kses( $this->button_html( $product, $module ), self::button_allowed_html() );
	}


	/** Shortcode for custom placement: [mirrolo_button product_id="123"]. */
	public function shortcode_button( $atts ): string {
		$atts    = shortcode_atts( array( 'product_id' => 0 ), $atts );
		$product = wc_get_product( absint( $atts['product_id'] ) ?: get_the_ID() );
		if ( ! $product || 'publish' !== $product->get_status() || ! $this->plugin->license->can_generate() ) {
			return '';
		}
		$module = $this->plugin->modules->module_for_product( $product );
		if ( ! $module ) {
			return '';
		}
		// GRACEFUL PAUSE: same friendly card in shortcode placements. A
		// shortcode must RETURN its output, so the renderer is buffered here
		// rather than given a second, string-returning twin that could drift.
		if ( $this->plugin->license->service_paused() ) {
			ob_start();
			TryVue_Service_Notice::render_frontend_panel( $this->plugin );
			return (string) ob_get_clean();
		}

		// LATE-ENQUEUE FALLBACK. Shortcodes are expanded during `the_content`,
		// long after `wp_enqueue_scripts` has run — so a placement we could not
		// detect up front (a page builder's own storage, a widget, a block that
		// renders the shortcode) would otherwise ship a button with no assets
		// behind it. Enqueuing here still works: both the script and the style
		// are printed by `wp_footer`, which has not run yet. `enqueue()` is
		// idempotent, so on a page we DID detect this is a no-op.
		$this->ensure_assets();

		return sprintf(
			'<button type="button" class="tryvue-open-btn" data-tryvue-open data-product-id="%d" data-module="%s" data-mode="%s"><span>%s</span></button>',
			esc_attr( $product->get_id() ),
			esc_attr( $module['id'] ),
			esc_attr( $module['mode'] ),
			esc_html( $this->plugin->modules->button_text( $module ) )
		);
	}

	/**
	 * Popup mount point.
	 *
	 * Printed whenever the studio assets were enqueued for this request — the
	 * product page, a shortcode placement anywhere else, or a template that
	 * asked for them explicitly. The embedded landing page prints its own root
	 * element, so it is excluded to avoid a duplicate id in the document.
	 */
	public function render_popup_root(): void {
		if ( ! $this->assets_enqueued || $this->embed_mode ) {
			return;
		}
		echo '<div id="tryvue-root" aria-hidden="true"></div>';
	}

	/**
	 * Hooked on `wp_enqueue_scripts`.
	 *
	 * @param bool $force Enqueue the EMBEDDED studio even when not on a product
	 *                    page (used by the standalone landing page template).
	 */
	public function enqueue_assets( $force = false ): void {
		if ( $force ) {
			$this->enqueue( true );
			return;
		}
		if ( ! $this->needs_assets() ) {
			return;
		}
		$this->enqueue( false );
	}

	/**
	 * Enqueue the studio for a NON-embedded (popup) placement, on demand.
	 *
	 * Public so the shortcode — and any theme/plugin that renders a TryVue
	 * trigger by hand — can guarantee the assets are present without having to
	 * know how the popup is wired.
	 */
	public function ensure_assets(): void {
		if ( ! $this->plugin->license->can_generate() ) {
			return;
		}
		$this->enqueue( false );
	}

	/**
	 * Does THIS request need the studio assets?
	 *
	 * A product page always does. Beyond that we look for a `[mirrolo_button]`
	 * shortcode in the singular post being rendered, which covers the common
	 * "put the button on a custom landing page" case at the correct point in the
	 * request (before `wp_head`) rather than relying on the late fallback.
	 */
	private function needs_assets(): bool {
		if ( ! $this->plugin->license->can_generate() ) {
			return false;
		}
		if ( is_product() ) {
			return true;
		}
		if ( is_singular() ) {
			$post = get_post();
			if ( $post instanceof WP_Post && has_shortcode( (string) $post->post_content, self::SHORTCODE ) ) {
				return true;
			}
		}
		/**
		 * Force the try-on studio assets onto an arbitrary template (page
		 * builders that store content outside `post_content`, custom archives…).
		 *
		 * @param bool $needed Whether the assets should be enqueued.
		 */
		return (bool) apply_filters( 'tryvue_enqueue_assets', false );
	}

	/**
	 * Actually register + localize the studio bundle. Idempotent: a page that
	 * enqueues through more than one path (detected shortcode AND the late
	 * fallback) still ships exactly one copy and one `TryVueData` payload.
	 *
	 * @param bool $is_landing Render the studio inline (embed) instead of as an overlay.
	 */
	private function enqueue( bool $is_landing ): void {
		// GRACEFUL PAUSE: don't ship the studio app at all while paused — the
		// visible touchpoints already render the friendly maintenance card.
		if ( $this->plugin->license->service_paused() ) {
			return;
		}
		if ( $this->assets_enqueued ) {
			return;
		}
		$this->assets_enqueued = true;
		$this->embed_mode      = $is_landing;

		// ── WHAT THE PAGE ACTUALLY DOWNLOADS ────────────────────────────────
		//
		// The studio is an application — picker, search, variation configurator,
		// credits, photo pipeline, lightbox — and it used to be fetched, parsed
		// and applied on every view of every product page, whether or not anyone
		// pressed the button. On a WooCommerce store that is the template that
		// converts and the one most likely to be measured, and its stylesheet
		// was blocking the first paint for a feature most visitors never open.
		//
		// So there are two regimes now:
		//
		//   POPUP (the product page, a shortcode, anywhere with a trigger):
		//     a ~1KB button stylesheet and a ~2KB loader. The loader watches for
		//     the first click — warming on hover, so the download is usually
		//     already done when it lands — then injects the real bundle and
		//     replays the click into it. See assets/js/tryvue-loader.js.
		//
		//   EMBED (the standalone landing page): the studio IS the page, so it
		//     is enqueued eagerly. Deferring it there would render a blank page
		//     waiting for a click that is never coming.
		//
		// Both regimes localize the SAME `TryVueData`, so nothing downstream has
		// to know which one it is running under.
		$handle = $is_landing ? 'tryvue' : 'tryvue-loader';

		// The trigger button's own styles, always. They are what the shopper
		// sees before anything else loads, and on the landing page they still
		// cover a `[mirrolo_button]` placed in its content.
		wp_enqueue_style( 'tryvue-button', TRYVUE_URL . 'assets/css/tryvue-button.css', array(), TRYVUE_VERSION );

		// BRAND COLOUR, ON THE BUTTON. `--tv-accent` was only ever set on the
		// popup's own root element (by the studio, at open time), while the
		// stylesheet declared the defaults at `:root` — so the trigger button
		// resolved the DEFAULT purple no matter what the shop owner picked in
		// Appearance. Every store running a custom accent had a button that
		// quietly ignored it. Declaring the pair here puts the setting where the
		// button can actually see it, before any JavaScript runs.
		// Re-validated as hex on the way OUT as well as on the way in. The admin
		// screen already runs sanitize_hex_color(), but this value is being
		// interpolated into a stylesheet rather than an attribute, and a stored
		// option is exactly the sort of thing a migration, a WP-CLI one-liner or
		// another plugin can change without going near that form.
		$accent  = sanitize_hex_color( (string) $this->plugin->get_setting( 'accent_color', '#7c3aed' ) ) ?: '#7c3aed';
		$accent2 = sanitize_hex_color( (string) $this->plugin->get_setting( 'accent_color_2', '#a855f7' ) ) ?: '#a855f7';
		wp_add_inline_style(
			'tryvue-button',
			sprintf( ':root{--tv-accent:%s;--tv-accent-2:%s}', $accent, $accent2 )
		);

		if ( $is_landing ) {
			wp_enqueue_style( 'tryvue', TRYVUE_URL . 'assets/css/tryvue.css', array( 'tryvue-button' ), TRYVUE_VERSION );
			wp_enqueue_script( 'tryvue', TRYVUE_URL . 'assets/js/tryvue.js', array(), TRYVUE_VERSION, true );
		} else {
			wp_enqueue_script( 'tryvue-loader', TRYVUE_URL . 'assets/js/tryvue-loader.js', array(), TRYVUE_VERSION, true );
		}

		// Resolve a "current product" — from the product page, or from ?product= on the landing page.
		$current   = null;
		$req_pid   = isset( $_GET['product'] ) ? absint( wp_unslash( $_GET['product'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$req_module = isset( $_GET['module'] ) ? sanitize_key( wp_unslash( $_GET['module'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		global $product;
		$p = $product instanceof WC_Product ? $product : wc_get_product( $req_pid ?: get_the_ID() );

		// PUBLIC SURFACE: `?product=` is attacker-controlled on the standalone
		// landing page, and wc_get_product() happily returns drafts, private,
		// pending and scheduled products. Without this check anyone could walk
		// the id space and read the title, price, gallery and full variation
		// matrix of unreleased products straight out of TryVueData.
		if ( $p instanceof WC_Product && 'publish' !== $p->get_status() ) {
			$p = null;
		}
		if ( $p instanceof WC_Product && $p->get_image_id() ) {
			// CHEAP PAYLOAD, LIKE EVERY OTHER PRODUCT. This used to build the
			// full variation matrix inline, which meant hydrating every variation
			// of this product — on EVERY view of the product page, for every
			// visitor, including the overwhelming majority who never open the
			// studio at all. On a garment sold in five sizes and six colours that
			// is thirty variations of database work and a JSON blob measured in
			// tens of kilobytes, printed into the HTML of the store's most
			// performance-sensitive template.
			//
			// The studio already knows how to fetch options on demand — it does
			// exactly that for every product in the picker (`ensureOptions()` →
			// `/product-options`) — and open() now warms the pre-selected product
			// through the same path. So the options arrive just as fast for the
			// shopper who opens the studio, and cost nothing for everyone else.
			$current = TryVue_REST::product_payload( $p, $p->get_image_id() );
		}


		$modules = array();
		foreach ( $this->plugin->modules->enabled() as $id => $m ) {
			$modules[ $id ] = array(
				'mode'         => $m['mode'],
				'name'         => $m['name'],
				'baseLabel'    => $m['base_label'],
				// Baseline photo framing for the niche ('head' | 'bust' | '') — the
				// studio draws it as a silhouette guide and raises it per selected
				// product. Coalesced because a module registered through the
				// `tryvue_modules` filter predates this key.
				'baseFrame'    => (string) ( $m['base_frame'] ?? '' ),
				'buttonText'   => $this->plugin->modules->button_text( array_merge( $m, array( 'id' => $id ) ) ),
				// Whether the scene/destination free-text field is enabled for this module
				// (backend-driven: package must grant it AND admin must enable it).
				'sceneEnabled' => $this->plugin->modules->scene_enabled( $id ),
				// Whether shoppers may add their own item photos in this niche
				// (package must grant it, admin must enable it, and — when the
				// shop charges for it — the credit economy must be live).
				'uploadsEnabled' => $this->plugin->modules->uploads_enabled( $id ),
			);
		}


		// BACKEND-DRIVEN: how many products can be tried on at once (1–9, package-set)
		// and whether the optional scene/destination prompt is unlocked at all.
		$max_products  = max( 1, (int) $this->plugin->license->max_products() );
		$scene_allowed = $this->plugin->license->scene_description_allowed();

		// END-USER CREDITS (shop's own credit economy — Complete/Premium). Only
		// exposed in metered mode; otherwise the studio behaves exactly as before.
		$credits_meta = array( 'enabled' => false );
		if ( isset( $this->plugin->credits ) && $this->plugin->credits instanceof TryVue_Credits
			&& $this->plugin->credits->is_enabled() && 'credits' === $this->plugin->credits->mode() ) {
			$uid          = get_current_user_id();
			// Credit packs are hidden from the catalog, so this must never
			// default to the Shop page — see TryVue_Credits::buy_credits_url().
			$shop_url     = $this->plugin->credits->buy_credits_url();
			$credits_meta = array(
				'enabled'    => true,
				'cost'       => (int) $this->plugin->credits->cost_per_generation(),
				// Extra credits per photo the shopper uploads (0 when the shop
				// gives uploads away). The studio adds it into the price it shows
				// before the shopper spends anything.
				'uploadCost' => (int) $this->plugin->credits->uploads_cost(),
				'balance'    => (int) $this->plugin->credits->balance( $uid ),
				'loggedIn'   => $uid > 0,
				'shopUrl'    => esc_url_raw( $shop_url ),
				'loginUrl'   => esc_url_raw( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url() ),
				'accountUrl' => esc_url_raw( function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'tryvue-credits' ) : '' ),
			);
		}

		wp_localize_script( $handle, 'TryVueData', array(
			// Where the deferred bundle lives. Versioned so a plugin update
			// invalidates the browser's copy, exactly as wp_enqueue_* would.
			// Absent in embed mode, where the bundle is already on the page —
			// which is also how the loader knows to stand down.
			'assets'         => $is_landing ? null : array(
				'css' => add_query_arg( 'ver', TRYVUE_VERSION, TRYVUE_URL . 'assets/css/tryvue.css' ),
				'js'  => add_query_arg( 'ver', TRYVUE_VERSION, TRYVUE_URL . 'assets/js/tryvue.js' ),
			),
			'restUrl'        => esc_url_raw( rest_url( 'tryvue/v1' ) ),
			'nonce'          => wp_create_nonce( 'wp_rest' ),
			'currentProduct' => $current,
			'modules'        => $modules,
			'maxProducts'    => $max_products,
			'sceneAllowed'   => $scene_allowed,
			'credits'        => $credits_meta,
			'accent'         => $this->plugin->get_setting( 'accent_color', '#7c3aed' ),
			'accent2'        => $this->plugin->get_setting( 'accent_color_2', '#a855f7' ),
			// One theme setting drives BOTH the admin panel and the customer-facing
			// try-on studio (popup + standalone page). light | dark.
			'theme'          => in_array( $this->plugin->get_setting( 'admin_theme', 'light' ), array( 'light', 'dark' ), true ) ? $this->plugin->get_setting( 'admin_theme', 'light' ) : 'light',


			'embed'          => $is_landing, // landing page renders the studio inline (no overlay)
			'startModule'    => $req_module && isset( $modules[ $req_module ] ) ? $req_module : '',
			'pageUrl'        => $this->plugin->page->enabled() ? $this->plugin->page->url() : '',
			'cartUrl'        => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '',
			'cartCount'      => ( function_exists( 'WC' ) && WC()->cart ) ? (int) WC()->cart->get_cart_contents_count() : 0,

			// Shopper's own item photos. Per-niche availability rides on each
			// module's `uploadsEnabled` above; this is just the shared config.
			'uploads'        => array(
				// Same ceiling as the shopper's own photo. The studio re-encodes
				// every upload to JPEG at ≤1280px before it is ever sent.
				'maxBytes' => 6 * 1024 * 1024,
			),

			'i18n'           => array(

				'title'          => __( 'AI Virtual Try-On', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'uploadHint'     => __( 'JPG, PNG or WEBP — max 6MB', 'mirrolo-virtual-try-on-for-woocommerce' ),
				// Shown when the browser could not DECODE the file — which is a
				// different failure from "too big" or "wrong extension", and the
				// commonest cause by far is an iPhone HEIC opened on desktop
				// Chrome. Naming the real cause is what makes it fixable.
				'uploadUnreadable' => __( 'That photo could not be opened. iPhone HEIC photos often need converting — try saving it as JPG, or pick another one.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'uploadCta'      => __( 'Upload photo', 'mirrolo-virtual-try-on-for-woocommerce' ),
				// Photo framing guide. The AI can only dress the part of the body it
				// can see; asked for something outside the frame it invents that part
				// and the result comes back distorted. These name the framing the
				// current selection needs, next to a silhouette that shows it.
				'frameHead'      => __( 'Head and shoulders', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'frameBust'      => __( 'Head to waist', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'frameFull'      => __( 'Head to toe', 'mirrolo-virtual-try-on-for-woocommerce' ),
				/* translators: %s: product name. */
				'frameFor'       => __( 'needed for “%s”', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'frameWhy'       => __( 'The AI can only dress the part of your body that is visible in the photo. Anything outside the frame has to be invented, and invented body parts come out distorted.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'changePhoto'    => __( 'Change photo', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'searchProducts' => __( 'Search products…', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'selected'       => __( 'Selected', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'generate'       => __( 'Generate preview', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'generating'     => __( 'Creating your preview… this takes ~15 seconds', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'tryAgain'       => __( 'Try again', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'download'       => __( 'Download', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'addToCart'      => __( 'Add to cart', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'addedToCart'    => __( 'Added to cart', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'adding'         => __( 'Adding…', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'viewCart'       => __( 'View cart', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'cart'           => __( 'Cart', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'preparing'      => __( 'Preparing your try-on…', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'analyzing'      => __( 'Analyzing your photo & the products with AI', 'mirrolo-virtual-try-on-for-woocommerce' ),
				// Shown once the friendly 60s countdown elapses — reassures the shopper
				// the try-on is still coming so a busy model never feels frozen.
				'stillWorking'    => __( 'Almost there — polishing your try-on…', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'stillWorkingHint'=> __( 'The AI model is a little busy right now, so this one’s taking a bit longer. Hang tight — your try-on is on its way.', 'mirrolo-virtual-try-on-for-woocommerce' ),


				'yourResult'     => __( 'Your try-on', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'viewFull'       => __( 'View full', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'chooseOptions'  => __( 'Please choose the available options first.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'optionUnavailable' => __( 'That option combination is unavailable.', 'mirrolo-virtual-try-on-for-woocommerce' ),

				// Selected-product tiles + configuration popup.
				'configure'      => __( 'Options', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'remove'         => __( 'Remove', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'done'           => __( 'Done', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'chooseImage'    => __( 'Image sent to AI', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'chooseImageHint'=> __( 'Pick the photo that best shows the product on its own.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'options'        => __( 'Options', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'emptySelected'  => __( 'No products yet — pick some on the right.', 'mirrolo-virtual-try-on-for-woocommerce' ),

				'addAll'         => __( 'Add all', 'mirrolo-virtual-try-on-for-woocommerce' ),

				'allAdded'       => __( 'added to cart', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'error'          => __( 'Something went wrong. Please try again.', 'mirrolo-virtual-try-on-for-woocommerce' ),

				// End-user credits (shop's own credit economy).
				'creditsLabel'        => __( 'Try-on credits', 'mirrolo-virtual-try-on-for-woocommerce' ),
				/* translators: %d = credits charged per try-on. */
				'creditsCost'         => __( 'Each try-on uses %d credit(s).', 'mirrolo-virtual-try-on-for-woocommerce' ),
				/* translators: %d = the shopper's current try-on credit balance. */
				'creditsBalance'      => __( 'Your balance: %d', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'creditsLoginRequired'=> __( 'Please sign in to your account to use virtual try-on.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'creditsLogin'        => __( 'Sign in', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'creditsInsufficient' => __( 'You’re out of try-on credits. Purchase a credit pack to keep trying products on.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'creditsBuy'          => __( 'Buy credits', 'mirrolo-virtual-try-on-for-woocommerce' ),

				// Buy-credits packs popup (direct add-to-cart → checkout).
				'creditsPacksTitle'   => __( 'Buy credits', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'creditsNoPacks'      => __( 'No credit packs are available yet.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				/* translators: %d = number of credits in the pack. */
				'creditsPackCredits'  => __( '%d credits', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'creditsBuyNow'       => __( 'Buy now', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'creditsAdding'       => __( 'Adding…', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'creditsPacksNote'    => __( 'Credits are added the moment your payment is confirmed.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'view'                => __( 'View', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'close'               => __( 'Close', 'mirrolo-virtual-try-on-for-woocommerce' ),


				/* translators: %d = max number of products the plan allows per try-on. */
				'maxReached'     => sprintf( _n( 'You can select up to %d product.', 'You can select up to %d products.', $max_products, 'mirrolo-virtual-try-on-for-woocommerce' ), $max_products ),
				'sceneLabel'     => __( 'Add a place or setting (optional)', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'scenePlaceholder' => __( 'e.g. in Paris by the Eiffel Tower', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'sceneHint'      => __( 'Describe where you\'d like the scene set — keep it short (about 10 words).', 'mirrolo-virtual-try-on-for-woocommerce' ),
				// Collapsed label for the scene chip, and one-tap starting points
				// so a shopper does not face an empty field with no idea what to
				// type. Translators: keep these to two or three words each.
				'sceneAdd'       => __( 'Add a place', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'sceneSuggestions' => array(
					__( 'in Paris', 'mirrolo-virtual-try-on-for-woocommerce' ),
					__( 'on the beach', 'mirrolo-virtual-try-on-for-woocommerce' ),
					__( 'on a city street', 'mirrolo-virtual-try-on-for-woocommerce' ),
					__( 'in a studio', 'mirrolo-virtual-try-on-for-woocommerce' ),
				),
				'decorLabel'         => __( 'What should we do with your room?', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'decorReplaceTitle'  => __( 'Replace existing furniture', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'decorReplaceDesc'   => __( 'My room already has furniture — swap it for the selected product(s).', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'decorFurnishTitle'  => __( 'Furnish an empty room', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'decorFurnishDesc'   => __( 'My room is empty — arrange the selected product(s) like an interior designer.', 'mirrolo-virtual-try-on-for-woocommerce' ),

				// Niche selector + single-niche enforcement.
				'nicheLabel'     => __( 'Try-on category', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'nicheHint'      => __( 'Products from a different category can\'t be combined in one try-on.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				/* translators: %s = niche/module name, e.g. "Fashion & Clothing". */
				'switchNiche'    => __( 'Switch to %s?', 'mirrolo-virtual-try-on-for-woocommerce' ),
				/* translators: 1: current niche name, 2: the product's niche name. */
				'nicheBlocked'   => __( 'This product belongs to “%2$s”. Your current try-on is “%1$s”. Switch category to add it (this clears the current selection).', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'switchAndAdd'   => __( 'Switch & add', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'keepSelection'  => __( 'Keep current selection', 'mirrolo-virtual-try-on-for-woocommerce' ),

				// Shopper's own item photos — the second source in the picker.
				'sourceStore'    => __( 'From the store', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'sourceMine'     => __( 'My photos', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'uploadsAdd'     => __( 'Add a photo', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'uploadsIntro'   => __( 'Something from another shop, or from your own wardrobe.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'uploadsHint'    => __( 'JPG, PNG or WEBP — max 6MB. Show the item on its own if you can.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'uploadsEmpty'   => __( 'Nothing added yet.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'uploadsRemove'  => __( 'Remove photo', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'uploadsItem'    => __( 'Your photo', 'mirrolo-virtual-try-on-for-woocommerce' ),
				/* translators: %d = credits charged for each uploaded photo. */
				'uploadsCost'    => __( '%d credit(s) per photo you add', 'mirrolo-virtual-try-on-for-woocommerce' ),

				'noResults'      => __( 'No products found.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				// A request that failed and a catalog that is empty used to
				// render the same sentence. They need different ones, or nobody
				// can tell a 403 from an empty shop.
				'productsFailed' => __( 'Could not load products.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'retry'          => __( 'Try again', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'allCategories'  => __( 'All categories', 'mirrolo-virtual-try-on-for-woocommerce' ),

				'sortNewest'     => __( 'Newest', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'sortPriceAsc'   => __( 'Price: low → high', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'sortPriceDesc'  => __( 'Price: high → low', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'sortName'       => __( 'Name A–Z', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'loadMore'       => __( 'Load more products', 'mirrolo-virtual-try-on-for-woocommerce' ),
				// TRUTHFUL PRIVACY COPY. This line used to read "processed securely
				// and never stored", which was a stronger promise than the system
				// makes and stronger than the plugin's own readme. The photo really
				// is discarded once the result exists — but the RESULT is a picture
				// of the same person, hosted so their browser can open it, and it
				// lives until the plan's retention window expires. Saying "never
				// stored" while holding that image is the kind of sentence a
				// regulator reads back to you, so it says what actually happens.
				'privacy'        => __( 'Your photo is used only to create this try-on and is deleted once it is ready. The result is kept only long enough for you to view and download it.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				// Shown next to the upload control. The studio cannot verify who is
				// in a photograph, and the person who can is the one choosing the
				// file — so the ask is made where the choice happens, in one line,
				// rather than buried in a policy nobody opens.
				'photoRights'    => __( 'Please upload a photo of yourself, or one you have permission to use.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			),
		) );
	}
}