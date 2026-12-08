<?php
/**
 * AI Product Studio — admin-side photoshoot module.
 *
 * The "inverted" generator: where the customer-facing try-on takes a SHOPPER
 * photo + products, the Studio takes a PRODUCT photo (+ optional human model &
 * background) and produces publish-ready marketing images for the shop ADMIN.
 * Generated images are re-hosted on TryVue storage, then imported HERE as
 * optimized local JPGs straight into the WooCommerce product gallery (the
 * fal.ai / remote URL is NEVER used on the storefront).
 *
 * ENTERPRISE DESIGN:
 *   - Its OWN wp-admin page (submenu under Mirrolo) — separate from settings.
 *   - Its OWN interactive SPA (assets/js/tryvue-studio.js) + CSS.
 *   - Its OWN WP REST proxy namespace routes — the browser never talks to
 *     api.tryvue.io directly; every server call is HMAC-signed here so the
 *     license secret stays server-side (mirrors class-tryvue-rest.php).
 *   - Double-gated: manage_woocommerce capability + backend `productStudio`
 *     entitlement (Premium). FAIL-CLOSED on both.
 *   - Single job + BULK (up to plan `studioBulkMax`) with per-item review.
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_Studio {

	/** @var TryVue */
	private $plugin;

	/** wp-admin submenu slug. */
	const MENU_SLUG = 'tryvue-studio';

	public function __construct( TryVue $plugin ) {
		$this->plugin = $plugin;
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		// Keep the product picker honest: anything that changes what a search
		// should return drops the cached id sets. See invalidate_search_cache().
		add_action( 'save_post_product', array( $this, 'invalidate_search_cache' ) );
		// `deleted_post` fires for EVERY post type, so it gets its own guarded
		// entry point — see invalidate_search_cache_on_delete().
		add_action( 'deleted_post', array( $this, 'invalidate_search_cache_on_delete' ), 10, 2 );
		add_action( 'woocommerce_update_product', array( $this, 'invalidate_search_cache' ) );
		add_action( 'woocommerce_new_product', array( $this, 'invalidate_search_cache' ) );
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  GATES (fail-closed, double-gated: capability + backend entitlement)
	 * ─────────────────────────────────────────────────────────────────── */

	/** WordPress capability required to use the studio. */
	public function required_cap(): string {
		return 'manage_woocommerce';
	}

	/**
	 * Whether the AI Product Studio is fully available on THIS store right now:
	 *   - the license is active + subscription live (can_generate), AND
	 *   - the plan grants the productStudio entitlement (Premium).
	 * The server re-enforces this on every /studio/* call.
	 */
	public function is_available(): bool {
		return $this->plugin->license->can_generate()
			&& $this->plugin->license->product_studio_allowed();
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  ADMIN MENU + PAGE
	 * ─────────────────────────────────────────────────────────────────── */

	public function menu(): void {
		add_submenu_page(
			'tryvue',
			__( 'AI Product Studio', 'mirrolo-virtual-try-on-for-woocommerce' ),
			__( 'AI Product Studio', 'mirrolo-virtual-try-on-for-woocommerce' ),
			$this->required_cap(),
			self::MENU_SLUG,
			array( $this, 'render' )
		);
	}

	/** Is the current admin screen the studio page? */
	private function is_studio_screen(): bool {
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		return $screen && false !== strpos( (string) $screen->id, self::MENU_SLUG );
	}

	/** Enqueue the studio SPA + styles ONLY on the studio screen. */
	public function assets( $hook ): void {
		if ( ! $this->is_studio_screen() ) {
			return;
		}

		wp_enqueue_media(); // for the WP media picker (model / background images)

		wp_enqueue_style(
			'tryvue-studio',
			TRYVUE_URL . 'assets/css/tryvue-studio.css',
			array(),
			TRYVUE_VERSION
		);

		wp_enqueue_script(
			'tryvue-studio',
			TRYVUE_URL . 'assets/js/tryvue-studio.js',
			array( 'wp-element', 'wp-i18n' ),
			TRYVUE_VERSION,
			true
		);

		// Without this, EVERY __() call inside the SPA silently returns English —
		// declaring the wp-i18n dependency only loads the library, it never tells
		// WordPress which translation file belongs to this handle.
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations(
				'tryvue-studio',
				'mirrolo-virtual-try-on-for-woocommerce',
				TRYVUE_PATH . 'languages'
			);
		}

		// Everything the SPA needs. NOTE: no license secret is ever exposed —
		// the browser only ever calls our own /wp-json/tryvue/v1/studio/* proxy.
		$byok = $this->plugin->license->get_byok();
		wp_localize_script( 'tryvue-studio', 'TryVueStudio', array(
			'restBase'   => esc_url_raw( rest_url( 'tryvue/v1/studio' ) ),
			// The AI Creative Studio (banners / graphics / SVG logos) lives in
			// the same SPA but behind its own proxy namespace.
			'creativeBase' => esc_url_raw( rest_url( 'tryvue/v1/creative' ) ),
			// Whether THIS install can store an SVG at all. Surfaced up front so
			// the Logo tab can offer the download path (and the one-line fix)
			// instead of letting the admin discover it at save time.
			'svgUploads' => isset( $this->plugin->creative ) && $this->plugin->creative instanceof TryVue_Creative
				? $this->plugin->creative->svg_uploads_allowed()
				: false,
			'mediaUrl'   => esc_url_raw( admin_url( 'upload.php' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'available'  => $this->is_available(),
			// Shown on the locked screen only — see TryVue_Modules::demo_video().
			'demoVideo'  => TryVue_Modules::demo_video( 'studio' ),
			'maxPhotos'  => $this->plugin->license->studio_max_photos(),
			'bulkMax'    => $this->plugin->license->studio_bulk_max(),
			'byokActive' => ! empty( $byok['active'] ),
			// When the store is not publicly reachable the AI cannot fetch the
			// product photo, so every job would fail and refund ~30 minutes
			// later. Tell the admin up front instead of letting them burn a
			// batch finding out. Empty string = reachable as far as we can tell.
			'unreachable' => $this->unreachable_reason(),
			'accent'     => array(
				'mode'  => (string) $this->plugin->get_setting( 'accent_mode', 'gradient' ),
				'from'  => (string) $this->plugin->get_setting( 'accent_color', '#7c3aed' ),
				'to'    => (string) $this->plugin->get_setting( 'accent_color_2', '#a855f7' ),
				'theme' => $this->resolve_theme(),
			),
			'portalUrl'  => 'https://app.tryvue.io/portal/#plans',
			'i18n'       => array(
				'title' => __( 'AI Product Studio', 'mirrolo-virtual-try-on-for-woocommerce' ),
			),
		) );
	}

	/**
	 * Why the AI would not be able to download this store's product images, or
	 * '' when nothing obvious is wrong.
	 *
	 * The studio hands fal.ai a PUBLIC URL to the product photo — the AI fetches
	 * it itself. On localhost, a .local/.test domain, a private IP or a site
	 * still marked "discourage search engines" behind a maintenance gate, that
	 * fetch cannot succeed, so the job fails and the credits come back only when
	 * the 30-minute watchdog sweeps it. A one-line warning up front is worth
	 * far more than a refunded batch.
	 */
	private function unreachable_reason(): string {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' === $host ) {
			return '';
		}

		if ( 'localhost' === $host || '127.0.0.1' === $host || '::1' === $host ) {
			return __( 'This store runs on localhost, so our AI cannot download your product images. The AI Product Studio needs a publicly reachable site.', 'mirrolo-virtual-try-on-for-woocommerce' );
		}

		// Reserved developer TLDs — never resolvable from the public internet.
		if ( preg_match( '/\.(local|test|localhost|invalid|example)$/', $host ) ) {
			return __( 'This store uses a local-only domain, so our AI cannot download your product images. The AI Product Studio needs a publicly reachable site.', 'mirrolo-virtual-try-on-for-woocommerce' );
		}

		// Private / link-local IPv4 ranges (RFC 1918 + 169.254/16).
		if ( filter_var( $host, FILTER_VALIDATE_IP ) && ! filter_var(
			$host,
			FILTER_VALIDATE_IP,
			FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
		) ) {
			return __( 'This store is served from a private IP address, so our AI cannot download your product images. The AI Product Studio needs a publicly reachable site.', 'mirrolo-virtual-try-on-for-woocommerce' );
		}

		return '';
	}

	/**
	 * Resolve the effective UI theme (light|dark) for the studio.
	 *
	 * Priority:
	 *   1. If the plugin `admin_theme` setting explicitly forces light|dark, honor it.
	 *   2. If it is 'auto' (or unset/invalid), FOLLOW THE REAL WP ADMIN COLOR SCHEME
	 *      so the studio never renders light text on a dark chrome (or vice-versa) —
	 *      this is the root cause of "text invisible on dark".
	 *
	 * WordPress dark-ish admin color schemes: 'midnight', 'modern', 'ectoplasm',
	 * 'ocean', 'coffee'. Everything else (fresh/light/blue/sunrise) → light.
	 */
	private function resolve_theme(): string {
		$setting = strtolower( trim( (string) $this->plugin->get_setting( 'admin_theme', 'auto' ) ) );
		if ( 'light' === $setting || 'dark' === $setting ) {
			return $setting;
		}

		// 'auto' (default): follow the logged-in admin's WP color scheme.
		$scheme = (string) get_user_option( 'admin_color' );
		if ( '' === $scheme ) {
			$scheme = 'fresh';
		}
		$dark_schemes = array( 'midnight', 'modern', 'ectoplasm', 'ocean', 'coffee' );
		return in_array( $scheme, $dark_schemes, true ) ? 'dark' : 'light';
	}


	/** The studio admin page: a single mount point for the SPA. */
	public function render(): void {
		if ( ! current_user_can( $this->required_cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to access the AI Product Studio.', 'mirrolo-virtual-try-on-for-woocommerce' ) );
		}

		// GRACEFUL PAUSE: credits exhausted → show a friendly, actionable
		// top-up panel instead of a studio whose every generation would fail.
		if ( $this->is_available() && $this->plugin->license->service_paused() ) {
			echo '<div class="wrap">';
			TryVue_Service_Notice::render_admin_panel( $this->plugin, __( 'AI Product Studio', 'mirrolo-virtual-try-on-for-woocommerce' ) );
			echo '</div>';
			return;
		}

		$theme = $this->resolve_theme();
		?>

		<div class="wrap">
			<div id="tryvue-studio-root" class="tryvue-studio" data-theme="<?php echo esc_attr( $theme ); ?>">
				<div class="tvs-boot">
					<span class="tvs-spinner" aria-hidden="true"></span>
					<p><?php esc_html_e( 'Loading AI Product Studio…', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
				</div>
			</div>
		</div>
		<?php
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  REST PROXY (browser → WP → HMAC-signed → api.tryvue.io)
	 * ─────────────────────────────────────────────────────────────────── */

	public function register_routes(): void {
		$ns   = 'tryvue/v1';
		$perm = array( $this, 'permission' );

		register_rest_route( $ns, '/studio/config', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_config' ),
			'permission_callback' => $perm,
		) );

		register_rest_route( $ns, '/studio/products', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'products' ),
			'permission_callback' => $perm,
		) );

		register_rest_route( $ns, '/studio/generate', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'generate' ),
			'permission_callback' => $perm,
		) );

		register_rest_route( $ns, '/studio/batch', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'batch' ),
			'permission_callback' => $perm,
		) );

		register_rest_route( $ns, '/studio/job/(?P<id>[a-zA-Z0-9\-]+)', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'job_status' ),
			'permission_callback' => $perm,
		) );

		register_rest_route( $ns, '/studio/batch/(?P<id>[a-zA-Z0-9\-]+)', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'batch_status' ),
			'permission_callback' => $perm,
		) );

		register_rest_route( $ns, '/studio/history', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'history' ),
			'permission_callback' => $perm,
		) );

		register_rest_route( $ns, '/studio/save-to-product', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'save_to_product' ),
			'permission_callback' => $perm,
		) );

		register_rest_route( $ns, '/studio/dismiss-notice', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'dismiss_notice' ),
			'permission_callback' => $perm,
		) );
	}

	/**
	 * User meta remembering that this admin has read the retention notice.
	 * Stored per USER rather than in the browser, so acknowledging it on a
	 * laptop also silences it on a phone — and clearing cookies does not
	 * resurrect it.
	 */
	const NOTICE_META = '_tryvue_retention_notice';

	/** How long a plain acknowledgement lasts. */
	const NOTICE_QUIET_DAYS = 30;

	/**
	 * How long it lasts while files are actually about to be swept. A shorter
	 * leash on purpose: during the week something is at stake, a monthly
	 * reminder is the same as none.
	 */
	const NOTICE_QUIET_DAYS_URGENT = 7;

	/** Remember that this admin has read the retention notice. */
	public function dismiss_notice( WP_REST_Request $request ) {
		update_user_meta( get_current_user_id(), self::NOTICE_META, array(
			'at'   => time(),
			// The number they were shown. If the plan changes, the thing they
			// acknowledged is no longer true, so the notice comes back.
			'days' => absint( $request->get_param( 'retentionDays' ) ),
		) );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Whether to show the retention notice to the CURRENT user right now.
	 *
	 * A note that can never be dismissed becomes wallpaper; one that is
	 * dismissed forever is a trap. So it comes back when it means something
	 * again:
	 *   - the plan's window changed, so the number they read is now wrong;
	 *   - a month has passed;
	 *   - or files are inside their last few days and it is worth saying again.
	 */
	private function should_show_notice( int $retention_days, int $expiring_soon ): bool {
		if ( $retention_days <= 0 ) {
			return false;
		}
		$seen = get_user_meta( get_current_user_id(), self::NOTICE_META, true );
		if ( ! is_array( $seen ) || empty( $seen['at'] ) ) {
			return true; // never acknowledged
		}
		if ( (int) ( $seen['days'] ?? 0 ) !== $retention_days ) {
			return true; // the promise itself changed
		}
		$quiet = $expiring_soon > 0 ? self::NOTICE_QUIET_DAYS_URGENT : self::NOTICE_QUIET_DAYS;
		return ( time() - (int) $seen['at'] ) > ( $quiet * DAY_IN_SECONDS );
	}

	/**
	 * Studio REST permission: a valid WP nonce + manage_woocommerce + the
	 * studio must actually be available (active license + Premium entitlement).
	 * FAIL-CLOSED on every route.
	 */
	public function permission( WP_REST_Request $request ): bool {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! wp_verify_nonce( (string) $nonce, 'wp_rest' ) ) {
			return false;
		}
		if ( ! current_user_can( $this->required_cap() ) ) {
			return false;
		}
		return $this->is_available();
	}

	/** Transient holding the cached /studio/config snapshot. */
	const CONFIG_TRANSIENT = 'tryvue_studio_config';

	/** How long the capability snapshot is reused (seconds). */
	const CONFIG_TTL = 120;

	/**
	 * Studio capability snapshot (limits, models, categories) from the server.
	 *
	 * Cached briefly. This call is the first thing the SPA makes on every page
	 * load and it blocks the whole UI behind an HMAC round-trip to
	 * api.tryvue.io; the answer (plan limits, model list, category catalog)
	 * changes at most a few times a year. Two minutes keeps the studio feeling
	 * instant while still picking up a plan change well within one coffee.
	 *
	 * The `refresh=1` parameter forces a bypass, and the cache is dropped
	 * outright whenever a generation changes the credit balance.
	 */
	public function get_config( WP_REST_Request $request ) {
		$force  = (bool) $request->get_param( 'refresh' );
		$result = false;

		if ( ! $force ) {
			$cached = get_transient( self::CONFIG_TRANSIENT );
			if ( is_array( $cached ) ) {
				$cached['cached'] = true;
				$result           = $cached;
			}
		}

		if ( false === $result ) {
			$result = $this->plugin->api->get( '/studio/config' );
			if ( is_wp_error( $result ) ) {
				return $this->rest_error( $result );
			}
			set_transient( self::CONFIG_TRANSIENT, $result, self::CONFIG_TTL );
		}

		// Computed AFTER the cache, never inside it: whether the retention notice
		// is due is a per-USER answer, and the cached snapshot is shared by every
		// admin on the site.
		$result['showRetentionNotice'] = $this->should_show_notice(
			absint( $result['retentionDays'] ?? 0 ),
			absint( $result['expiringSoon'] ?? 0 )
		);
		return rest_ensure_response( $result );
	}

	/**
	 * Drop the cached capability snapshot. Called after anything that changes
	 * the credit balance so the header never shows a stale number.
	 */
	private function flush_config_cache(): void {
		delete_transient( self::CONFIG_TRANSIENT );
	}

	/**
	 * Past studio photoshoots (server-side history). Without this the admin
	 * loses every generated photo the moment the page is reloaded, even though
	 * the images stay re-hosted on TryVue storage for the full retention
	 * window — they were simply unreachable from WordPress.
	 */
	public function history( WP_REST_Request $request ) {
		$take   = absint( $request->get_param( 'take' ) );
		$take   = $take > 0 ? min( $take, 100 ) : 24;
		$result = $this->plugin->api->get( '/studio/history?take=' . $take );
		if ( is_wp_error( $result ) ) {
			return $this->rest_error( $result );
		}
		return rest_ensure_response( array( 'items' => is_array( $result ) ? $result : array() ) );
	}

	/**
	 * Product search for the studio picker (ADMIN-side). A single query string
	 * matches across THREE fields so the admin never has to guess which one to
	 * type into: the product NAME, the product SKU (code) and the product
	 * CATEGORY name. We only expose PUBLISHED products that have at least one
	 * image the AI can actually use as a source.
	 *
	 * Implementation: instead of hacking WordPress' generated search SQL, we do
	 * the reliable thing — resolve the UNION of matching product ids from three
	 * simple, independent lookups (title/content via `s`, SKU via a meta_query,
	 * and any category whose NAME matches via a tax_query) and then run ONE
	 * clean, paged WP_Query over that id set. No `posts_search` surgery, so it
	 * can never silently break the whole query.
	 */
	public function products( WP_REST_Request $request ) {
		$search   = sanitize_text_field( (string) $request->get_param( 'search' ) );
		$category = absint( $request->get_param( 'category' ) );
		$page     = max( 1, absint( $request->get_param( 'page' ) ) );

		$q = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 12,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => false,
			// Only products the AI can actually work with. Filtering in the DB
			// rather than in PHP after the fact is what makes the page honest:
			// dropping image-less products from an already-paged result set
			// produced pages of 3 items — or none at all — while `hasMore`
			// still said there was more, and the picker looked broken.
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'     => '_thumbnail_id',
					'compare' => 'EXISTS',
				),
				$this->not_a_credit_pack_meta_query(),
			),
		);

		// Explicit category filter (term id) — kept for API compatibility.
		if ( $category ) {
			$q['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy'         => 'product_cat',
					'field'            => 'term_id',
					'terms'            => array( $category ),
					'include_children' => true,
				),
			);
		}

		// Free-text term → NAME + SKU + CATEGORY. Build the id union first, then
		// constrain the paged query to exactly those ids.
		if ( $search ) {
			$ids = $this->search_product_ids( $search );
			if ( empty( $ids ) ) {
				return rest_ensure_response( array(
					'products' => array(),
					'page'     => $page,
					'hasMore'  => false,
				) );
			}
			$q['post__in'] = $ids;
			$q['orderby']  = 'post__in';
			unset( $q['order'] );
		}

		$query = new WP_Query( $q );

		$items = array();
		foreach ( $query->posts as $post ) {
			$product = wc_get_product( $post );
			if ( ! $product ) {
				continue;
			}
			$image_id = (int) $product->get_image_id();
			if ( ! $image_id ) {
				continue; // AI needs a source image
			}
			$images = $this->product_images( $product, $image_id );
			// `_thumbnail_id` EXISTS in the database and the attachment behind it
			// does not — a deleted media file, a half-finished import, a broken
			// migration. The DB filter cannot see that; only resolving the URL
			// can. Without this the picker offered a card with no thumbnail that
			// failed at generate time with "this product has no usable image",
			// which reads as a broken studio rather than a broken product.
			if ( empty( $images ) ) {
				continue;
			}
			$items[] = array(
				'id'         => $product->get_id(),
				'title'      => html_entity_decode( $product->get_name(), ENT_QUOTES, 'UTF-8' ),
				'sku'        => $product->get_sku(),
				'images'     => $images,
				'categories' => wp_get_post_terms( $product->get_id(), 'product_cat', array( 'fields' => 'names' ) ),
			);
		}

		return rest_ensure_response( array(
			'products' => $items,
			'page'     => $page,
			'hasMore'  => $page < (int) $query->max_num_pages,
		) );
	}

	/**
	 * meta_query fragment that keeps TryVue credit packages out of the studio
	 * picker.
	 *
	 * A credit package is a checkout SKU for buying credits, not something
	 * anybody photographs — offering it as a subject is noise at best, and when
	 * the pack is also marked "Hide from shop & catalog" it directly
	 * contradicts a setting the admin explicitly chose. Filtered on the PACK
	 * flag rather than the hide flag, because a visible pack is no more
	 * photographable than a hidden one.
	 *
	 * The flag is stored as 'no' (not deleted) when unticked, so both the
	 * missing-meta and the explicit-'no' case have to pass.
	 */
	private function not_a_credit_pack_meta_query(): array {
		$key = class_exists( 'TryVue_Credits' ) ? TryVue_Credits::PRODUCT_FLAG_META : '_tryvue_is_credit_pack';
		return array(
			'relation' => 'OR',
			array(
				'key'     => $key,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => $key,
				'value'   => 'yes',
				'compare' => '!=',
			),
		);
	}

	/**
	 * Resolve the UNION of published product ids matching a free-text term by
	 * NAME (title/content), SKU (the `_sku` postmeta) OR CATEGORY name. Each of
	 * the three is a small, independent, well-tested WP_Query — combined here so
	 * a product surfaces if ANY one of them matches. Returns a de-duplicated
	 * list of ids (capped so a huge catalog can never blow up the paged query).
	 */
	private function search_product_ids( string $search ): array {
		// CACHE THE RESOLVED ID SET.
		//
		// This function is three WP_Query calls, one of them a LIKE over
		// `_sku` in postmeta, which no index can help with. On a 20k-product
		// catalog that is the most expensive thing the whole module does, and
		// the picker calls it on every search, every "Load more" and every time
		// the admin comes back to the tab.
		//
		// A search is also the most repeated action in the studio: an admin
		// types "hoodie", pages through it, generates, and types "hoodie"
		// again. Sixty seconds of memory turns all of that into one query set.
		// The cache generation bumps whenever a product changes (see
		// invalidate_search_cache), so a freshly published product still shows
		// up immediately rather than after a minute of "it's not there".
		$key    = 'tryvue_studio_search_' . self::search_cache_generation() . '_' . md5( $search );
		$cached = wp_cache_get( $key, 'tryvue_studio' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$ids = array();

		// Every branch below is pre-filtered to products that HAVE an image, so
		// the 300-id budget is spent entirely on products the studio can
		// actually use instead of being padded with unusable ones.
		$has_image = array(
			'key'     => '_thumbnail_id',
			'compare' => 'EXISTS',
		);
		$not_pack = $this->not_a_credit_pack_meta_query();

		$common = array(
			'post_type'              => 'product',
			'post_status'            => 'publish',
			'posts_per_page'         => 300,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array( $has_image, $not_pack ), // phpcs:ignore WordPress.DB.SlowDBQuery
		);

		// 1) NAME (WordPress' native title/content/excerpt search).
		$by_name = new WP_Query( array_merge( $common, array( 's' => $search ) ) );
		$ids     = array_merge( $ids, array_map( 'intval', (array) $by_name->posts ) );

		// 2) SKU — the `_sku` postmeta (partial match, e.g. "TSHIRT").
		$by_sku = new WP_Query( array_merge( $common, array(
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'AND',
				$has_image,
				$not_pack,
				array(
					'key'     => '_sku',
					'value'   => $search,
					'compare' => 'LIKE',
				),
			),
		) ) );
		$ids = array_merge( $ids, array_map( 'intval', (array) $by_sku->posts ) );

		// 3) CATEGORY — any product_cat whose NAME matches (incl. children).
		$term_ids = get_terms( array(
			'taxonomy'   => 'product_cat',
			'name__like' => $search,
			'hide_empty' => false,
			'fields'     => 'ids',
		) );
		if ( ! is_wp_error( $term_ids ) && ! empty( $term_ids ) ) {
			$by_cat = new WP_Query( array_merge( $common, array(
				'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'taxonomy'         => 'product_cat',
						'field'            => 'term_id',
						'terms'            => array_map( 'intval', (array) $term_ids ),
						'include_children' => true,
					),
				),
			) ) );
			$ids = array_merge( $ids, array_map( 'intval', (array) $by_cat->posts ) );
		}

		$ids = array_values( array_unique( array_filter( $ids ) ) );
		// Safety cap: keep the paged query bounded on very large catalogs.
		$ids = array_slice( $ids, 0, 300 );

		wp_cache_set( $key, $ids, 'tryvue_studio', self::SEARCH_CACHE_TTL );
		return $ids;
	}

	/** How long a resolved search id set is reused (seconds). */
	const SEARCH_CACHE_TTL = 60;

	/** Option holding the cache generation for studio product searches. */
	const SEARCH_CACHE_GEN = 'tryvue_studio_search_gen';

	/**
	 * The current search-cache generation.
	 *
	 * Bumping a number is how the cache is invalidated, rather than deleting
	 * keys: the keys are derived from a search TERM we cannot enumerate, and
	 * `wp_cache_delete()` on a group is not something a persistent object cache
	 * is required to support. Changing the generation orphans every old key at
	 * once and lets them expire on their own.
	 */
	private static function search_cache_generation(): int {
		return (int) get_option( self::SEARCH_CACHE_GEN, 1 );
	}

	/**
	 * Invalidate every cached studio search.
	 *
	 * Hooked to the product writes that can change what the picker should show:
	 * a new or edited product (title, SKU, categories), a deleted one, and a
	 * thumbnail change — since "has an image" is part of what the query filters
	 * on. Cheap enough to fire on all of them: it is one option write, and the
	 * alternative is an admin publishing a product and being told it does not
	 * exist.
	 */
	public function invalidate_search_cache( $post_id = 0 ): void {
		// A revision or an autosave is not a catalog change.
		if ( $post_id && ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) ) {
			return;
		}
		// ONCE PER REQUEST. Saving one product fires `save_post_product` AND
		// `woocommerce_update_product`, and a bulk edit fires the pair again for
		// every row — while the generation is a single counter that invalidates
		// everything at once, so the second write onwards buys nothing. A
		// 200-product bulk edit went from 400 option writes to one.
		if ( $this->cache_generation_bumped ) {
			return;
		}
		$this->cache_generation_bumped = true;
		update_option( self::SEARCH_CACHE_GEN, self::search_cache_generation() + 1, false );
	}

	/** Whether this request has already bumped the search-cache generation. */
	private $cache_generation_bumped = false;

	/**
	 * Invalidate the search cache when a PRODUCT is deleted.
	 *
	 * `deleted_post` is the only hook WordPress offers here and it fires for
	 * every post type there is — revisions, attachments, orders, log entries.
	 * Bumping the generation on all of them meant a media cleanup or an importer
	 * wrote this option thousands of times in one request, for caches that
	 * describe products only.
	 *
	 * WordPress passes the deleted post object (5.5+), which is the only way to
	 * know the type: by the time this runs the row is gone, so `get_post_type()`
	 * would answer false.
	 *
	 * Deleting an ATTACHMENT is deliberately NOT invalidated here. It can change
	 * whether a product still has a usable image, but products() re-resolves
	 * every image URL as it builds the page and drops the ones that no longer
	 * exist — so the worst case is already handled, without the write.
	 *
	 * @param int          $post_id Deleted post id.
	 * @param WP_Post|null $post    The post as it was, when WordPress supplies it.
	 */
	public function invalidate_search_cache_on_delete( $post_id = 0, $post = null ): void {
		$type = ( $post instanceof WP_Post ) ? $post->post_type : get_post_type( $post_id );
		if ( 'product' !== $type ) {
			return;
		}
		$this->invalidate_search_cache( $post_id );
	}


	/**
	 * Every selectable image for a product (featured + gallery). Each entry
	 * carries the attachment id (used later to optionally remove the source),
	 * a thumb (picker) and the large public URL the AI receives.
	 */
	private function product_images( WC_Product $product, int $featured_id ): array {
		$ids = array();
		if ( $featured_id ) {
			$ids[] = (int) $featured_id;
		}
		foreach ( (array) $product->get_gallery_image_ids() as $gid ) {
			$gid = (int) $gid;
			if ( $gid && ! in_array( $gid, $ids, true ) ) {
				$ids[] = $gid;
			}
		}
		$out = array();
		foreach ( $ids as $aid ) {
			$source = $this->source_image_url( $aid );
			if ( ! $source ) {
				continue;
			}
			$out[] = array(
				'id'    => $aid,
				'thumb' => wp_get_attachment_image_url( $aid, 'woocommerce_thumbnail' ) ?: $source,
				'image' => $source,
			);
		}
		return $out;
	}

	/**
	 * The URL of an attachment at the HIGHEST resolution we are willing to hand
	 * the AI.
	 *
	 * This used to be the `large` size — typically 1024px on its longest edge.
	 * That is the single biggest quality lever in the whole module: the prompt
	 * is built entirely around reproducing the product exactly, and then the
	 * model was being asked to render a 2K/4K photograph from a 1024px
	 * downscale. Fine detail that is not in the input cannot be preserved, only
	 * invented — which is precisely the failure mode the prompt fights.
	 *
	 * We therefore prefer the ORIGINAL upload, and fall back down the size
	 * ladder only when it is missing. The upper bound is left to the AI side
	 * (it downsamples as needed); there is no benefit to us throwing detail
	 * away first.
	 *
	 * Filterable via `tryvue_studio_source_image_size` for stores whose
	 * originals are enormous and whose outbound bandwidth is metered.
	 */
	private function source_image_url( int $attachment_id ): string {
		$preferred = apply_filters( 'tryvue_studio_source_image_size', 'full', $attachment_id );

		$ladder = array_values( array_unique( array_filter( array(
			$preferred,
			'full',
			'1536x1536',
			'large',
			'medium_large',
			'medium',
		) ) ) );

		foreach ( $ladder as $size ) {
			$url = wp_get_attachment_image_url( $attachment_id, $size );
			if ( $url ) {
				return $url;
			}
		}
		return '';
	}

	/**
	 * Resolve + validate the source product image an admin picked. We ONLY
	 * accept an attachment id that truly belongs to THIS product (featured or
	 * gallery) so a forged request can never leak unrelated media, then return
	 * its public large URL. Falls back to the featured image.
	 *
	 * @return array{url:string,attachmentId:int}|null
	 */
	private function resolve_source_image( WC_Product $product, int $chosen_id ): ?array {
		$featured = (int) $product->get_image_id();
		$allowed  = array_merge(
			$featured ? array( $featured ) : array(),
			array_map( 'intval', (array) $product->get_gallery_image_ids() )
		);
		$aid = ( $chosen_id && in_array( $chosen_id, $allowed, true ) ) ? $chosen_id : $featured;
		if ( ! $aid ) {
			return null;
		}
		$url = $this->source_image_url( $aid );
		if ( ! $url ) {
			return null;
		}
		return array( 'url' => $url, 'attachmentId' => $aid );
	}

	/**
	 * Resolve an admin-picked reference image (human model / background). May be
	 * a WordPress attachment id (from the media picker) or an already-public
	 * https URL. Returns a public URL the AI can fetch, or '' when none.
	 */
	private function resolve_reference_image( $raw ): string {
		if ( is_numeric( $raw ) ) {
			$url = $this->source_image_url( absint( $raw ) );
			return $url ?: '';
		}
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		// A raw URL is only accepted when it is HTTPS and lives on this site's
		// own upload host. Plain http:// would fail at the AI's fetch anyway,
		// and an arbitrary host is not something an admin should be able to
		// make our infrastructure fetch by hand-crafting a request — even an
		// admin-only path gets the narrow rule rather than the wide one.
		// (Never a data URI here: references are large, and the SPA sends ids.)
		if ( ! preg_match( '#^https://#i', $raw ) ) {
			return '';
		}
		$host      = strtolower( (string) wp_parse_url( $raw, PHP_URL_HOST ) );
		$uploads   = wp_get_upload_dir();
		$own_host  = strtolower( (string) wp_parse_url( $uploads['baseurl'] ?? home_url(), PHP_URL_HOST ) );
		$allowed   = array_map( 'strtolower', (array) apply_filters(
			'tryvue_studio_reference_hosts',
			array_filter( array( $own_host, strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) )
		) );
		if ( $host && in_array( $host, $allowed, true ) ) {
			return esc_url_raw( $raw );
		}
		return '';
	}

	/**
	 * Build the studio job body for ONE product from a raw request item.
	 * Shared by both the single-generate and bulk-batch endpoints.
	 *
	 * @return array|WP_Error
	 */
	private function build_job_body( array $item ) {
		$product_id = absint( $item['productId'] ?? 0 );
		$product    = $product_id ? wc_get_product( $product_id ) : null;
		if ( ! $product || 'publish' !== $product->get_status() ) {
			return new WP_Error( 'tryvue_bad_product', __( 'Product not found.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 404 ) );
		}

		// The picker no longer offers credit packages; this makes sure a stale
		// selection left over in an open tab cannot spend credits generating
		// marketing photos of a credit-top-up SKU.
		if ( class_exists( 'TryVue_Credits' )
			&& 'yes' === $product->get_meta( TryVue_Credits::PRODUCT_FLAG_META ) ) {
			return new WP_Error(
				'tryvue_credit_pack',
				__( 'Credit packages cannot be used in the AI Product Studio.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		$source = $this->resolve_source_image( $product, absint( $item['imageId'] ?? 0 ) );
		if ( ! $source ) {
			return new WP_Error( 'tryvue_no_image', __( 'This product has no usable image.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$max_photos = $this->plugin->license->studio_max_photos();
		$num_images = max( 1, min( (int) ( $item['numImages'] ?? 1 ), $max_photos ) );

		$body = array(
			'productId'    => (string) $product_id,
			'productTitle' => $product->get_name(),
			'productImage' => $source['url'],
			'numImages'    => $num_images,
		);

		$model_image = $this->resolve_reference_image( $item['modelImage'] ?? '' );
		if ( '' !== $model_image ) {
			$body['modelImage'] = $model_image;
		}
		$bg_image = $this->resolve_reference_image( $item['backgroundImage'] ?? '' );
		if ( '' !== $bg_image ) {
			$body['backgroundImage'] = $bg_image;
		}

		$category_id = sanitize_text_field( (string) ( $item['categoryId'] ?? '' ) );
		if ( '' !== $category_id ) {
			$body['categoryId'] = $category_id;
		}
		$custom = sanitize_text_field( (string) ( $item['customCategory'] ?? '' ) );
		if ( '' !== $custom ) {
			$body['customCategory'] = $custom;
		}
		$scene = sanitize_text_field( (string) ( $item['scene'] ?? '' ) );
		if ( '' !== $scene ) {
			$body['scene'] = $scene;
		}
		$style = sanitize_key( (string) ( $item['stylePreset'] ?? '' ) );
		if ( '' !== $style ) {
			$body['stylePreset'] = $style;
		}
		$aspect = sanitize_text_field( (string) ( $item['aspectRatio'] ?? '' ) );
		if ( '' !== $aspect ) {
			$body['aspectRatio'] = $aspect;
		}
		$model_slug = sanitize_text_field( (string) ( $item['modelSlug'] ?? '' ) );
		if ( '' !== $model_slug ) {
			$body['modelSlug'] = $model_slug;
		}

		// Whether a human belongs in the shot. Only forwarded when the UI stated
		// it explicitly — omitting it lets the server fall back to the
		// category's own `needsModel` default rather than us guessing here.
		if ( array_key_exists( 'includeModel', $item ) && null !== $item['includeModel'] ) {
			$body['includeModel'] = (bool) rest_sanitize_boolean( $item['includeModel'] );
		}

		// Replay key: makes a retried / double-clicked generate safe to send.
		$idem = $this->sanitize_idempotency_key( $item['idempotencyKey'] ?? '' );
		if ( '' !== $idem ) {
			$body['idempotencyKey'] = $idem;
		}

		return $body;
	}

	/**
	 * Keep a client-supplied idempotency key to the charset the server accepts
	 * (it becomes part of a Redis key). Anything else is dropped rather than
	 * mangled — a rewritten key would silently stop protecting the retry.
	 */
	private function sanitize_idempotency_key( $raw ): string {
		$key = trim( (string) $raw );
		if ( '' === $key || strlen( $key ) > 100 ) {
			return '';
		}
		return preg_match( '/^[A-Za-z0-9._:-]+$/', $key ) ? $key : '';
	}

	/** Create a single studio job on the server. */
	public function generate( WP_REST_Request $request ) {
		$item = (array) $request->get_json_params();
		$body = $this->build_job_body( $item );
		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$result = $this->plugin->api->post( '/studio/jobs', $body );
		if ( is_wp_error( $result ) ) {
			return $this->rest_error( $result );
		}
		if ( isset( $result['creditsBalance'] ) ) {
			$this->plugin->license->update_cached_credits( (int) $result['creditsBalance'] );
			// The cached capability snapshot carries a credit balance; a
			// generation just changed it, so the next read must be fresh.
			$this->flush_config_cache();
		}
		return rest_ensure_response( $result );
	}

	/** Create a BULK batch (up to plan `studioBulkMax`) on the server. */
	public function batch( WP_REST_Request $request ) {
		$items = (array) $request->get_param( 'items' );
		if ( empty( $items ) ) {
			return new WP_Error( 'tryvue_empty_batch', __( 'Select at least one product.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 400 ) );
		}

		// Over the plan's limit: keep the first N and SAY SO. Silently dropping
		// the tail meant an admin selected 15 products, was charged for 10, and
		// had no way to tell which five never happened.
		$bulk_max  = $this->plugin->license->studio_bulk_max();
		$truncated = 0;
		if ( count( $items ) > $bulk_max ) {
			$truncated = count( $items ) - $bulk_max;
			$items     = array_slice( $items, 0, $bulk_max );
		}

		$jobs   = array();
		$errors = array();
		foreach ( $items as $i => $item ) {
			$body = $this->build_job_body( (array) $item );
			if ( is_wp_error( $body ) ) {
				$errors[] = array( 'index' => $i, 'error' => $body->get_error_message() );
				continue;
			}
			$jobs[] = $body;
		}

		if ( empty( $jobs ) ) {
			return new WP_Error(
				'tryvue_no_valid_items',
				__( 'None of the selected products have a usable image.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		$payload = array( 'items' => $jobs );

		// A batch is ONE admin action, so the replay key belongs to the batch —
		// retrying returns the original batch instead of queueing (and paying
		// for) every selected product a second time.
		$idem = $this->sanitize_idempotency_key( $request->get_param( 'idempotencyKey' ) );
		if ( '' !== $idem ) {
			$payload['idempotencyKey'] = $idem;
		}

		$result = $this->plugin->api->post( '/studio/batches', $payload );
		if ( is_wp_error( $result ) ) {
			return $this->rest_error( $result );
		}
		if ( isset( $result['creditsBalance'] ) ) {
			$this->plugin->license->update_cached_credits( (int) $result['creditsBalance'] );
			// The cached capability snapshot carries a credit balance; a
			// generation just changed it, so the next read must be fresh.
			$this->flush_config_cache();
		}
		// Surface any items we dropped locally (bad image) alongside server result.
		$result['skipped']   = $errors;
		$result['truncated'] = $truncated;
		$result['bulkMax']   = $bulk_max;
		return rest_ensure_response( $result );
	}

	/** Poll a single studio job. */
	public function job_status( WP_REST_Request $request ) {
		$id     = sanitize_text_field( (string) $request['id'] );
		$result = $this->plugin->api->get( '/studio/jobs/' . rawurlencode( $id ) );
		if ( is_wp_error( $result ) ) {
			return $this->rest_error( $result );
		}
		return rest_ensure_response( $result );
	}

	/** Poll a bulk batch + its child jobs. */
	public function batch_status( WP_REST_Request $request ) {
		$id     = sanitize_text_field( (string) $request['id'] );
		$result = $this->plugin->api->get( '/studio/batches/' . rawurlencode( $id ) );
		if ( is_wp_error( $result ) ) {
			return $this->rest_error( $result );
		}
		return rest_ensure_response( $result );
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  SAVE TO PRODUCT — import a generated (re-hosted) image as a LOCAL,
	 *  optimized JPG straight into the WooCommerce product gallery. The fal.ai
	 *  URL is NEVER used; we sideload from the TryVue storage URL, re-encode as
	 *  JPEG and store it in the media library.
	 * ─────────────────────────────────────────────────────────────────── */

	public function save_to_product( WP_REST_Request $request ) {
		$product_id = absint( $request->get_param( 'productId' ) );
		$image_url  = esc_url_raw( (string) $request->get_param( 'imageUrl' ) );
		$set_main   = (bool) $request->get_param( 'setAsMain' );
		$remove_src = (bool) $request->get_param( 'removeSource' );
		$source_id  = absint( $request->get_param( 'sourceAttachmentId' ) );

		$product = $product_id ? wc_get_product( $product_id ) : null;
		if ( ! $product ) {
			return new WP_Error( 'tryvue_bad_product', __( 'Product not found.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 404 ) );
		}
		// HTTPS ONLY: the studio storage is always served over TLS; a plain
		// http:// URL is either a misconfiguration or a tampering attempt.
		if ( ! $image_url || ! preg_match( '#^https://#i', $image_url ) ) {
			return new WP_Error( 'tryvue_bad_image_url', __( 'Invalid image URL.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 400 ) );
		}

		// SECURITY: only allow importing from the TryVue storage host so a forged
		// request can never make WordPress fetch an arbitrary internal URL (SSRF).
		if ( ! $this->is_allowed_asset_url( $image_url ) ) {
			return new WP_Error( 'tryvue_forbidden_host', __( 'Image host is not allowed.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 403 ) );
		}

		// SERIALIZE PER PRODUCT. Attaching a photo is a read-modify-write of the
		// product's gallery: read the ids, append one, write them back. Two of
		// those running at once both read the SAME starting gallery and the last
		// write silently discards the other's image — five photos saved, one in
		// the gallery, no error anywhere.
		//
		// The studio UI already saves one at a time, so this lock is the belt to
		// that browser-side brace: it also covers a direct API caller, a second
		// admin working on the same product, and a retried request arriving
		// while the first is still in flight.
		if ( ! $this->acquire_product_lock( $product_id ) ) {
			return new WP_Error(
				'tryvue_product_busy',
				__( 'Another photo is being saved to this product right now. Please try again in a moment.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 409 )
			);
		}

		try {
			return $this->write_photo_to_product( $product_id, $image_url, $set_main, $remove_src, $source_id );
		} finally {
			// Released on EVERY exit path, including the early WP_Error returns
			// and any fatal thrown mid-import — a lock that leaks would block
			// the product until its TTL expires.
			$this->release_product_lock( $product_id );
		}
	}

	/**
	 * Import one generated photo into a product, inside the per-product lock.
	 *
	 * The product is deliberately re-read HERE rather than reused from the
	 * caller: the whole purpose of the lock is that the gallery we modify is
	 * the gallery as it stands now, not as it looked before we started waiting.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	private function write_photo_to_product(
		int $product_id,
		string $image_url,
		bool $set_main,
		bool $remove_src,
		int $source_id
	) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new WP_Error( 'tryvue_bad_product', __( 'Product not found.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 404 ) );
		}

		// ALREADY IMPORTED? Hand back the attachment a previous save created
		// instead of making a second copy of the same photo.
		//
		// The result card hides its own Save button once it succeeds, but that
		// only covers ONE card in ONE tab. The same photoshoot is reachable from
		// the History panel, from a reload, from a second browser and from a
		// direct API call — and every one of those used to append another
		// identical JPG to the gallery, with another file on disk. The check that
		// actually holds has to live here, next to the write.
		$existing = $this->find_imported_attachment( $image_url, $product_id );
		if ( $existing ) {
			// Asking for "set as main" a second time is not a no-op: the first
			// save may well have gone to the gallery.
			if ( $set_main && (int) $product->get_image_id() !== $existing ) {
				$this->attach_to_product( $product, $existing, true );
				$product->save();
			}
			return rest_ensure_response( $this->import_response(
				$product_id,
				$existing,
				$set_main,
				'',
				true
			) );
		}

		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$max_bytes = (int) apply_filters( 'tryvue_studio_max_download_bytes', 20 * 1024 * 1024 ); // 20 MB

		// Ask how big it is BEFORE pulling it down. download_url() streams the
		// whole response to a temp file, so checking the size only afterwards has
		// already paid the exact cost the check exists to avoid — on a small VPS
		// a runaway response fills /tmp before anything gets to reject it.
		// Advisory only: a missing or absent Content-Length falls through to the
		// on-disk guard below, which is the one that actually enforces.
		$head = wp_safe_remote_head( $image_url, array( 'timeout' => 15, 'redirection' => 3 ) );
		if ( ! is_wp_error( $head ) ) {
			$declared = (int) wp_remote_retrieve_header( $head, 'content-length' );
			if ( $declared > $max_bytes ) {
				return new WP_Error(
					'tryvue_image_too_large',
					__( 'The generated image is too large to import.', 'mirrolo-virtual-try-on-for-woocommerce' ),
					array( 'status' => 400 )
				);
			}
		}

		// 1) Download to a temp file.
		$tmp = download_url( $image_url, 60 );
		if ( is_wp_error( $tmp ) ) {
			return new WP_Error( 'tryvue_download_failed', $tmp->get_error_message(), array( 'status' => 502 ) );
		}

		// DoS guard: a studio asset is a single optimized photo — never more
		// than a few MB. Reject anything abnormally large before processing.
		$size = (int) @filesize( $tmp );
		if ( $size <= 0 || $size > $max_bytes ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'tryvue_image_too_large', __( 'The downloaded image is empty or too large.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 400 ) );
		}

		// Content guard: the temp file must actually BE an image (never trust
		// the URL extension or the remote content-type header).
		$imginfo = @getimagesize( $tmp );
		if ( false === $imginfo ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'tryvue_not_an_image', __( 'The downloaded file is not a valid image.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 400 ) );
		}

		// 2) Re-encode / optimize as JPEG (quality 85) so the gallery never
		//    carries an oversized PNG/WebP and the file is a clean local JPG.
		$optimized = $this->optimize_to_jpeg( $tmp );
		if ( is_wp_error( $optimized ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'tryvue_optimize_failed', $optimized->get_error_message(), array( 'status' => 500 ) );
		}

		// 3) Sideload into the media library, attached to the product.
		$filename  = 'tryvue-studio-' . $product_id . '-' . wp_generate_password( 6, false ) . '.jpg';
		$file_array = array(
			'name'     => $filename,
			'tmp_name' => $optimized,
		);
		$attachment_id = media_handle_sideload( $file_array, $product_id, sprintf(
			/* translators: %s: product name */
			__( 'AI Product Studio photo — %s', 'mirrolo-virtual-try-on-for-woocommerce' ),
			$product->get_name()
		) );

		// media_handle_sideload cleans up tmp_name on success; on error, do it here.
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $optimized );
			wp_delete_file( $tmp );
			return new WP_Error( 'tryvue_sideload_failed', $attachment_id->get_error_message(), array( 'status' => 500 ) );
		}
		wp_delete_file( $tmp );

		// Mark provenance so the admin can identify AI-generated images later,
		// and record WHICH remote asset this came from so a second save of the
		// same photo finds this attachment instead of duplicating it.
		update_post_meta( $attachment_id, '_tryvue_studio', 1 );
		update_post_meta( $attachment_id, self::SOURCE_META, $this->asset_fingerprint( $image_url ) );

		// ALT TEXT. These files go straight into a public product gallery, where
		// an image with no alt is invisible to a screen reader and worth nothing
		// to search. media_handle_sideload() sets a title and stops there, so the
		// one field that actually reaches the storefront has to be set here.
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $this->alt_text_for( $product ) );

		// 4) Attach to the product: set as main image or append to the gallery.
		$this->attach_to_product( $product, $attachment_id, $set_main );
		$product->save();

		// 5) Optionally remove the ORIGINAL source photo (validated to belong to
		//    this product) — only after the new image is safely attached.
		$source_outcome = '';
		if ( $remove_src && $source_id ) {
			$source_outcome = $this->remove_source_photo( $product, $source_id, $attachment_id, $set_main );
		}

		return rest_ensure_response( $this->import_response(
			$product_id,
			$attachment_id,
			$set_main,
			$source_outcome,
			false
		) );
	}

	/**
	 * Put an attachment on a product: either as the featured image or appended
	 * to the gallery. Does NOT save — the caller decides when to write, so a
	 * removal in the same request is one save rather than two.
	 */
	private function attach_to_product( WC_Product $product, int $attachment_id, bool $set_main ): void {
		if ( $set_main ) {
			// Demote the current featured image into the gallery so it isn't lost.
			$old_featured = (int) $product->get_image_id();
			$product->set_image_id( $attachment_id );
			$gallery = array_map( 'intval', (array) $product->get_gallery_image_ids() );
			// The new main image must not ALSO sit in the gallery, or the product
			// page shows it twice — once as the hero and once as a thumbnail.
			$gallery = array_values( array_diff( $gallery, array( $attachment_id ) ) );
			if ( $old_featured && $old_featured !== $attachment_id && ! in_array( $old_featured, $gallery, true ) ) {
				array_unshift( $gallery, $old_featured );
			}
			$product->set_gallery_image_ids( $gallery );
			return;
		}

		$gallery = array_map( 'intval', (array) $product->get_gallery_image_ids() );
		if ( ! in_array( $attachment_id, $gallery, true ) && (int) $product->get_image_id() !== $attachment_id ) {
			$gallery[] = $attachment_id;
			$product->set_gallery_image_ids( $gallery );
		}
	}

	/**
	 * Alt text for an imported studio photo.
	 *
	 * The product name is the honest answer: it is what the picture shows, it is
	 * already localized by the store, and it is what a shopper searching for the
	 * product would type. Filterable for stores with their own alt conventions.
	 */
	private function alt_text_for( WC_Product $product ): string {
		return (string) apply_filters(
			'tryvue_studio_image_alt',
			$product->get_name(),
			$product
		);
	}

	/**
	 * Unlink the source photo from the product after a generated one replaced it.
	 *
	 * DETACH ALWAYS, DELETE ONLY WHEN NOTHING ELSE POINTS AT IT.
	 *
	 * This used to be a flat `wp_delete_attachment( $id, true )` — a force-delete
	 * that also unlinks the FILE from disk. In a real shop the same photo is
	 * routinely the featured image of a variation, of a second product, of a blog
	 * post, or part of another gallery, and every one of those turned into a
	 * permanently broken image with nothing to restore. The checkbox that
	 * triggers it sits one click away from Save.
	 *
	 * So the rule is now: take it off THIS product unconditionally (which is what
	 * the admin actually asked for), and only remove the media itself when no
	 * other post references it. When it is still in use, the file stays and the
	 * response says so.
	 *
	 * @return string '' when nothing was done, 'deleted' when the media was
	 *                removed, 'detached' when it was only unlinked from here.
	 */
	private function remove_source_photo(
		WC_Product $product,
		int $source_id,
		int $attachment_id,
		bool $set_main
	): string {
		$featured = (int) $product->get_image_id();
		$gallery  = array_map( 'intval', (array) $product->get_gallery_image_ids() );
		$belongs  = ( $source_id === $featured ) || in_array( $source_id, $gallery, true );

		// Never remove the image we just imported.
		if ( ! $belongs || $source_id === $attachment_id ) {
			return '';
		}

		if ( $source_id === $featured ) {
			// The source WAS the thumbnail. Promote the new photo so the product
			// never ends up with no featured image at all, and make sure it is
			// not left duplicated in the gallery.
			$product->set_image_id( $attachment_id );
			$gallery = array_values( array_diff( $gallery, array( $attachment_id, $source_id ) ) );
		} else {
			$gallery = array_values( array_diff( $gallery, array( $source_id ) ) );
		}
		$product->set_gallery_image_ids( $gallery );
		$product->save();

		if ( $this->attachment_used_elsewhere( $source_id, $product->get_id() ) ) {
			return 'detached';
		}

		// $force_delete = false, so a site with MEDIA_TRASH enabled keeps a
		// recoverable copy. Without it WordPress deletes outright — which is
		// what the admin ticked the box for, now that we know nothing else
		// depends on this file.
		wp_delete_attachment( $source_id, false );
		return 'deleted';
	}

	/**
	 * Whether anything OTHER than this product still points at an attachment.
	 *
	 * THIS IS THE CHECK THAT STANDS BETWEEN A TICKED BOX AND A PERMANENT
	 * DELETION. `wp_delete_attachment()` only routes to the trash when a site
	 * defines MEDIA_TRASH, and almost none do — so on a default install a wrong
	 * answer here removes the file from disk with nothing to restore.
	 *
	 * Every way a WordPress store really re-uses one image:
	 *   - `_thumbnail_id`           — featured image of any post type, variations included
	 *   - `_product_image_gallery`  — WooCommerce's comma-separated gallery list
	 *   - term images               — a product CATEGORY's picture, in termmeta
	 *   - site identity             — logo, custom header, Woo's placeholder
	 *   - content + page builders   — embedded in a page body or a builder layout
	 *
	 * Anything unrecognised errs toward KEEPING the file: a stale upload costs
	 * disk space, a wrong delete costs the shop a live image.
	 */
	private function attachment_used_elsewhere( int $attachment_id, int $product_id ): bool {
		$in_use = $this->used_as_featured_image( $attachment_id, $product_id )
			|| $this->used_in_another_gallery( $attachment_id, $product_id )
			|| $this->used_as_term_image( $attachment_id )
			|| $this->used_as_site_identity( $attachment_id )
			|| $this->used_in_content( $attachment_id );

		/**
		 * Filter whether a source photo is still referenced somewhere on the site.
		 *
		 * Returning true keeps the file and merely unlinks it from the product.
		 * The checks above cannot know about every plugin that stores an image
		 * id of its own, so this is the hook for the ones that do.
		 *
		 * @param bool $in_use        Whether something still points at it.
		 * @param int  $attachment_id The attachment about to be deleted.
		 * @param int  $product_id    The product it was just removed from.
		 */
		return (bool) apply_filters( 'tryvue_studio_attachment_in_use', $in_use, $attachment_id, $product_id );
	}

	/** Featured image of any post other than this product (variations included). */
	private function used_as_featured_image( int $attachment_id, int $product_id ): bool {
		global $wpdb;

		return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT 1 FROM `{$wpdb->postmeta}` WHERE meta_key = '_thumbnail_id' AND meta_value = %d AND post_id <> %d LIMIT 1",
				$attachment_id,
				$product_id
			)
		);
	}

	/** Part of some OTHER product's gallery. */
	private function used_in_another_gallery( int $attachment_id, int $product_id ): bool {
		global $wpdb;

		// The gallery is a comma-separated id list, so the LIKE is deliberately
		// loose and exact membership is re-checked in PHP: a LIKE on "12" also
		// matches "121" and "312", and treating those as a hit would leave dead
		// files behind forever.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT post_id, meta_value FROM `{$wpdb->postmeta}` WHERE meta_key = '_product_image_gallery' AND meta_value LIKE %s AND post_id <> %d",
				'%' . $wpdb->esc_like( (string) $attachment_id ) . '%',
				$product_id
			)
		);
		foreach ( (array) $rows as $row ) {
			$ids = array_map( 'absint', array_filter( explode( ',', (string) $row->meta_value ) ) );
			if ( in_array( $attachment_id, $ids, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The picture of a TERM — most often a product category's own image, which
	 * WooCommerce stores as the `thumbnail_id` term meta.
	 *
	 * This is the miss that hurt most in practice: the shop's category tiles are
	 * routinely the featured photo of a product inside that category, and
	 * nothing in postmeta records that relationship. Deleting the file emptied
	 * the category header on a live storefront.
	 */
	private function used_as_term_image( int $attachment_id ): bool {
		global $wpdb;

		return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT 1 FROM `{$wpdb->termmeta}` WHERE meta_key IN ( 'thumbnail_id', '_thumbnail_id' ) AND meta_value = %d LIMIT 1",
				$attachment_id
			)
		);
	}

	/** The site logo, the custom header, or WooCommerce's product placeholder. */
	private function used_as_site_identity( int $attachment_id ): bool {
		$ids = array(
			(int) get_option( 'site_logo' ),
			(int) get_theme_mod( 'custom_logo' ),
			(int) get_option( 'woocommerce_placeholder_image' ),
		);

		$header = get_theme_mod( 'header_image_data' );
		if ( is_object( $header ) && isset( $header->attachment_id ) ) {
			$ids[] = (int) $header->attachment_id;
		}

		return in_array( $attachment_id, $ids, true );
	}

	/**
	 * Embedded in a page body, or inside a page builder's stored layout.
	 *
	 * Matched on the attachment's own upload PATH (`2026/08/photo.jpg`) rather
	 * than on a full URL, because that is the one form every reference shares —
	 * it survives http→https, a domain change and a CDN rewrite. The classic
	 * editor's `wp-image-{id}` class is matched too, for content that carries
	 * the id but not the path.
	 *
	 * The builder scan is pinned to known meta KEYS so MySQL can use the
	 * meta_key index; an unbounded `meta_value LIKE` over postmeta is a full
	 * table scan, and on a large store that is measured in seconds. The
	 * post_content scan is unbounded by necessity, and affordable because this
	 * runs once, on an explicitly destructive click — never on a page load.
	 */
	private function used_in_content( int $attachment_id ): bool {
		global $wpdb;

		$file = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
		$path = '' !== $file ? '%' . $wpdb->esc_like( $file ) . '%' : '';

		// post_content: Gutenberg blocks, the classic editor, and the builders
		// (Divi, WPBakery) that keep their layout as shortcodes in the body.
		$class = '%' . $wpdb->esc_like( 'wp-image-' . $attachment_id ) . '%';
		if ( '' !== $path ) {
			$sql = $wpdb->prepare(
				"SELECT 1 FROM `{$wpdb->posts}` WHERE post_status <> 'auto-draft' AND ( post_content LIKE %s OR post_content LIKE %s ) LIMIT 1",
				$class,
				$path
			);
		} else {
			$sql = $wpdb->prepare(
				"SELECT 1 FROM `{$wpdb->posts}` WHERE post_status <> 'auto-draft' AND post_content LIKE %s LIMIT 1",
				$class
			);
		}
		if ( $wpdb->get_var( $sql ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
			return true;
		}

		if ( '' === $path ) {
			return false;
		}

		/**
		 * Filter the postmeta keys searched for page-builder image references.
		 *
		 * @param string[] $keys Meta keys whose value may embed an image URL.
		 */
		$keys = (array) apply_filters( 'tryvue_studio_builder_meta_keys', array(
			'_elementor_data',       // Elementor
			'_fl_builder_data',      // Beaver Builder
			'panels_data',           // SiteOrigin Page Builder
			'_cornerstone_data',     // Cornerstone / Themeco
			'_ct_builder_shortcodes', // Oxygen
			'_themify_builder_settings',
		) );
		$keys = array_values( array_filter( array_map( 'strval', $keys ) ) );
		if ( empty( $keys ) ) {
			return false;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		$args         = array_merge( $keys, array( $path ) );

		return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
			$wpdb->prepare(
				"SELECT 1 FROM `{$wpdb->postmeta}` WHERE meta_key IN ( {$placeholders} ) AND meta_value LIKE %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only.
				$args
			)
		);
	}

	/**
	 * The response body for an import, shared by the fresh path and the
	 * already-imported path so both describe the result in the same shape.
	 *
	 * `removedSource` stays a boolean for backwards compatibility; the new
	 * `sourceOutcome` is what tells the UI whether the old photo was deleted or
	 * merely unlinked because something else still uses it.
	 */
	private function import_response(
		int $product_id,
		int $attachment_id,
		bool $set_main,
		string $source_outcome,
		bool $already_existed
	): array {
		return array(
			'ok'             => true,
			'attachmentId'   => $attachment_id,
			'thumb'          => wp_get_attachment_image_url( $attachment_id, 'woocommerce_thumbnail' ),
			'url'            => wp_get_attachment_image_url( $attachment_id, 'large' ),
			'isMain'         => $set_main,
			'removedSource'  => '' !== $source_outcome,
			'sourceOutcome'  => $source_outcome,
			'alreadyExisted' => $already_existed,
			'editUrl'        => get_edit_post_link( $product_id, 'raw' ),
		);
	}

	/** Meta key holding the fingerprint of the remote asset an import came from. */
	const SOURCE_META = '_tryvue_studio_src';

	/**
	 * A stable fingerprint of a source asset URL.
	 *
	 * Hashed rather than stored raw: the URL is long, it is only ever compared
	 * for equality, and a fixed-width meta value is what makes the lookup cheap.
	 */
	private function asset_fingerprint( string $url ): string {
		return sha1( $url );
	}

	/**
	 * The attachment a previous save already created from this asset FOR THIS
	 * PRODUCT. Returns 0 when this photo has never been imported here.
	 *
	 * Scoped to the product on purpose: a photoshoot frame belongs to exactly
	 * one product, and scoping the lookup means the answer stays correct even if
	 * a store somehow routes the same URL at two different products.
	 */
	private function find_imported_attachment( string $url, int $product_id ): int {
		$found = get_posts( array(
			'post_type'              => 'attachment',
			'post_status'            => 'inherit',
			'post_parent'            => $product_id,
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'meta_key'               => self::SOURCE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'             => $this->asset_fingerprint( $url ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		) );
		return ! empty( $found ) ? (int) $found[0] : 0;
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  PER-PRODUCT WRITE LOCK
	 *
	 *  Mirrors WordPress core's own upgrader lock (WP_Upgrader::create_lock):
	 *  an `INSERT IGNORE` against wp_options. That table has a UNIQUE index on
	 *  option_name, so exactly one concurrent request can create the row — the
	 *  atomicity comes from the database, not from PHP. add_option() looks
	 *  equivalent but checks-then-inserts, which is precisely the race we are
	 *  here to close.
	 * ─────────────────────────────────────────────────────────────────── */

	/** Seconds a held lock stays valid before it is treated as abandoned. */
	const LOCK_TTL = 180;

	/** How long a request waits for a busy product before giving up. */
	const LOCK_WAIT_TRIES = 10;
	const LOCK_WAIT_USLEEP = 500000; // 0.5s

	/** The wp_options row backing a product's lock. */
	private function lock_option_name( int $product_id ): string {
		return 'tryvue_studio_lock_' . $product_id;
	}

	/**
	 * Take the write lock for a product, waiting briefly if it is held.
	 *
	 * The wait exists because the honest answer to "someone else is saving" is
	 * usually "so wait half a second", not "error". It is bounded (5s) because
	 * a blocked request also holds a PHP worker, and the UI already serializes
	 * its own saves so real contention should be rare.
	 */
	private function acquire_product_lock( int $product_id ): bool {
		for ( $try = 0; $try < self::LOCK_WAIT_TRIES; $try++ ) {
			if ( $this->try_product_lock( $product_id ) ) {
				return true;
			}
			usleep( self::LOCK_WAIT_USLEEP );
		}
		return false;
	}

	/** One atomic attempt. True only if THIS call created the lock row. */
	private function try_product_lock( int $product_id ): bool {
		global $wpdb;

		$option = $this->lock_option_name( $product_id );

		// INSERT IGNORE: succeeds for exactly one caller, silently no-ops for
		// the rest. `autoload = no` keeps a transient lock out of every page load.
		$created = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
			$wpdb->prepare(
				"INSERT IGNORE INTO `{$wpdb->options}` (`option_name`, `option_value`, `autoload`) VALUES (%s, %s, 'no')",
				$option,
				(string) time()
			)
		);
		if ( $created ) {
			return true;
		}

		// Held by someone else — unless it was abandoned by a request that died
		// mid-import (a fatal, an OOM, a killed worker). Only then do we steal
		// it, and we re-run the atomic insert so two rescuers cannot both win.
		$held_since = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT option_value FROM `{$wpdb->options}` WHERE option_name = %s", $option )
		);
		if ( $held_since && $held_since > ( time() - self::LOCK_TTL ) ) {
			return false; // genuinely busy
		}

		$this->release_product_lock( $product_id );
		return (bool) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
			$wpdb->prepare(
				"INSERT IGNORE INTO `{$wpdb->options}` (`option_name`, `option_value`, `autoload`) VALUES (%s, %s, 'no')",
				$option,
				(string) time()
			)
		);
	}

	/** Release the lock. Safe to call when it is not held. */
	private function release_product_lock( int $product_id ): void {
		global $wpdb;
		$option = $this->lock_option_name( $product_id );
		$wpdb->delete( $wpdb->options, array( 'option_name' => $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		// The row was written behind WordPress' back, so clear the caches that
		// would otherwise keep serving it to get_option() in this process.
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
	}

	/**
	 * Re-encode an image file to an optimized JPEG (in place, new temp file).
	 * Uses WP's image editor (GD/Imagick). Returns the path to the JPEG temp
	 * file, or WP_Error.
	 *
	 * @return string|WP_Error
	 */
	private function optimize_to_jpeg( string $source_path ) {
		$editor = wp_get_image_editor( $source_path );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}
		$editor->set_quality( 85 );

		// Cap the longest edge to keep gallery images sane (2560px).
		$size = $editor->get_size();
		if ( is_array( $size ) && ! empty( $size['width'] ) && ! empty( $size['height'] ) ) {
			$max = 2560;
			if ( $size['width'] > $max || $size['height'] > $max ) {
				$editor->resize( $max, $max, false );
			}
		}

		$dest = trailingslashit( get_temp_dir() ) . 'tryvue-studio-' . wp_generate_password( 8, false ) . '.jpg';
		$saved = $editor->save( $dest, 'image/jpeg' );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return isset( $saved['path'] ) ? $saved['path'] : $dest;
	}

	/**
	 * Whether a URL is a permitted TryVue storage asset (SSRF guard). We accept
	 * the api.tryvue.io host (where the studio storage is served from) and any
	 * host explicitly allow-listed via the tryvue_studio_asset_hosts filter.
	 */
	private function is_allowed_asset_url( string $url ): bool {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! $host ) {
			return false;
		}
		$host    = strtolower( $host );
		$allowed = apply_filters( 'tryvue_studio_asset_hosts', array(
			'api.tryvue.io',
			'app.tryvue.io',
			'tryvue.io',
			'cdn.tryvue.io',
		) );
		foreach ( (array) $allowed as $h ) {
			$h = strtolower( (string) $h );
			if ( $host === $h || ( '' !== $h && substr( $host, -strlen( '.' . $h ) ) === '.' . $h ) ) {
				return true;
			}
		}
		return false;
	}

	/** Translate a WP_Error from the API client into a REST error with status. */
	private function rest_error( WP_Error $error ) {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500;
		$code   = 'tryvue_studio_error';
		$body   = is_array( $data ) && isset( $data['data'] ) && is_array( $data['data'] ) ? $data['data'] : array();
		$server_code = isset( $body['code'] ) ? (string) $body['code'] : '';

		$map = array(
			'subscription_required'         => __( 'AI Product Studio requires an active subscription.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'product_studio_not_available'  => __( 'AI Product Studio is not included in your current plan. Upgrade to Premium to unlock it.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'insufficient_credits'          => __( 'You are out of credits. Top up to keep generating product photos.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'rate_limited'                  => __( 'Too many requests — please wait a moment and try again.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'duplicate_request'             => __( 'This photoshoot is already being created — check the results panel in a moment.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'anomaly_blocked'               => __( 'Service temporarily paused. Please try again later.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'model_not_allowed'             => __( 'The selected AI model is not available on your plan.', 'mirrolo-virtual-try-on-for-woocommerce' ),
		);
		$message = $server_code && isset( $map[ $server_code ] ) ? $map[ $server_code ] : $error->get_error_message();

		return new WP_Error( $code, $message, array( 'status' => $status, 'code' => $server_code ) );
	}
}
