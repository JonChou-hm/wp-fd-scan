<?php
/**
 * Admin panel: license activation, modules, category mapping, texts, limits.
 *
 * Modern tabbed UI — all settings live in one <form> so a single "Save"
 * persists every tab. Tabs are toggled with tiny vanilla JS + CSS (no build
 * step); the active tab is remembered in the URL hash and localStorage so a
 * save/redirect returns you to the tab you were on.
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_Admin {

	/** Portal base — the customer portal is a hash-routed SPA under /portal/. */
	const PORTAL = 'https://app.tryvue.io/portal/';

	/** @var TryVue */
	private $plugin;

	/** @var string Hook suffix of our settings screen, set by menu(). */
	private $hook = '';

	public function __construct( TryVue $plugin ) {
		$this->plugin = $plugin;
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_print_footer_scripts', array( $this, 'menu_link_hash' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TRYVUE_FILE ), array( $this, 'action_links' ) );
		add_action( 'admin_post_tryvue_save', array( $this, 'save' ) );
		add_action( 'admin_post_tryvue_license', array( $this, 'license_action' ) );
	}

	public function menu(): void {
		$this->hook = add_menu_page(
			'Mirrolo', 'Mirrolo', 'manage_woocommerce', 'tryvue',
			array( $this, 'render' ), 'dashicons-visibility', 56
		);
	}

	/**
	 * Is the store still missing a working connection to TryVue?
	 *
	 * True when there are no credentials at all, and also when credentials
	 * exist but the last verified snapshot says the license is not valid
	 * (revoked, suspended, account deleted). In both cases nothing else in
	 * the panel can do anything useful, so the License tab is the only screen
	 * worth landing on.
	 */
	private function needs_license_setup(): bool {
		$license = $this->plugin->license;
		if ( ! $license->is_active() ) {
			return true;
		}
		$status = $license->get_status();
		return empty( $status['valid'] );
	}

	/**
	 * Point the top-level "Mirrolo" menu link at the License tab while the
	 * store is not connected — admin.php?page=tryvue#tv-license — so clicking
	 * it lands on the one thing that still needs doing. Once the license is
	 * active and valid the link stays the plain admin.php?page=tryvue.
	 *
	 * Done on the rendered anchor rather than by rewriting the registered menu
	 * slug: WordPress derives the page title, the "current menu" highlight and
	 * the capability check from that slug, and all three misbehave the moment
	 * it stops being a plain page slug. Landing on the right tab does NOT
	 * depend on this script — the panel itself forces the tab server-side (see
	 * `forceTab` in {@see assets()}); this only puts the hash in the URL so the
	 * link is honest about where it goes.
	 */
	public function menu_link_hash(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! $this->needs_license_setup() ) {
			return;
		}

		wp_print_inline_script_tag(
			'(function(){' .
			'var li=document.getElementById("toplevel_page_tryvue");' .
			'var a=li&&li.querySelector("a.menu-top");' .
			'if(a&&a.href.indexOf("#")===-1){a.href+="#tv-license";}' .
			'})();'
		);
	}

	/**
	 * "Settings" on our own row in Plugins → Installed Plugins.
	 *
	 * The admin menu entry is easy to miss on a site running thirty plugins,
	 * and the Plugins screen is exactly where someone stands the moment they
	 * finish installing — so the shortest path to the panel has to start
	 * there, next to Deactivate. Same rule as the menu link: while the store
	 * is not connected it points at the License tab, otherwise at the panel.
	 *
	 * @param array $links Action links WordPress already built (Deactivate…).
	 * @return array
	 */
	public function action_links( $links ): array {
		$url = admin_url( 'admin.php?page=tryvue' );
		if ( $this->needs_license_setup() ) {
			$url .= '#tv-license';
		}

		// Normalised into its own variable first: array_unshift() takes its
		// array by reference, and a cast expression is not a variable.
		$links = (array) $links;

		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( $url ),
				esc_html__( 'Settings', 'mirrolo-virtual-try-on-for-woocommerce' )
			)
		);

		return $links;
	}

	/**
	 * Stylesheet + behaviour for the settings panel, on OUR screen only.
	 *
	 * Loading these anywhere else would put 150 lines of CSS and a tab router
	 * on every admin page in the site for no reason, so the hook suffix that
	 * add_menu_page() handed back is the gate.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function assets( $hook ): void {
		if ( $hook !== $this->hook ) {
			return;
		}

		wp_enqueue_style(
			'tryvue-admin',
			TRYVUE_URL . 'assets/css/tryvue-admin.css',
			array(),
			TRYVUE_VERSION
		);

		wp_enqueue_script(
			'tryvue-admin',
			TRYVUE_URL . 'assets/js/tryvue-admin.js',
			array(),
			TRYVUE_VERSION,
			true
		);

		wp_localize_script(
			'tryvue-admin',
			'TryVueAdmin',
			array(
				// While the store is not connected the panel always opens on
				// the License tab, whatever tab localStorage last remembered.
				'forceTab' => $this->needs_license_setup() ? 'license' : '',
				'i18n' => array(
					'colorSingle' => __( 'Color', 'mirrolo-virtual-try-on-for-woocommerce' ),
					'colorFirst'  => __( 'First color', 'mirrolo-virtual-try-on-for-woocommerce' ),
					'copied'      => __( 'Copied!', 'mirrolo-virtual-try-on-for-woocommerce' ),
				),
			)
		);
	}

	/** Build a portal URL for a given hash route, e.g. portal_url('plans'). */
	private function portal_url( string $route = '' ): string {
		return $route ? self::PORTAL . '#' . ltrim( $route, '#' ) : self::PORTAL;
	}

	/* --------------------------------------------------------------------- */
	/*  Professional inline-SVG icon helpers (no emojis anywhere in the UI)  */
	/* --------------------------------------------------------------------- */

	/**
	 * Safely echo a trusted inline SVG string through a tight wp_kses allowlist.
	 * Used for the per-module icons defined in class-tryvue-modules.php.
	 */
	public static function icon_svg( string $svg ): string {
		return wp_kses( $svg, self::svg_allowed_html() );
	}

	/** wp_kses allowlist covering the SVG primitives our icons use. */
	private static function svg_allowed_html(): array {
		$attrs = array(
			'viewbox'          => true,
			'width'            => true,
			'height'           => true,
			'fill'             => true,
			'stroke'           => true,
			'stroke-width'     => true,
			'stroke-linecap'   => true,
			'stroke-linejoin'  => true,
			'stroke-miterlimit'=> true,
			'class'            => true,
			'aria-hidden'      => true,
			'focusable'        => true,
			'role'             => true,
			'd'                => true,
			'points'           => true,
			'cx'               => true,
			'cy'               => true,
			'r'                => true,
			'rx'               => true,
			'ry'               => true,
			'x'                => true,
			'y'                => true,
			'x1'               => true,
			'y1'               => true,
			'x2'               => true,
			'y2'               => true,
			'transform'        => true,
			'opacity'          => true,
		);
		return array(
			'svg'      => $attrs,
			'g'        => $attrs,
			'path'     => $attrs,
			'circle'   => $attrs,
			'rect'     => $attrs,
			'line'     => $attrs,
			'polyline' => $attrs,
			'polygon'  => $attrs,
			'ellipse'  => $attrs,
		);
	}

	/** Small professional lock line-icon (inherits currentColor). */
	public static function lock_icon(): string {
		return '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4.5" y="10.5" width="15" height="10" rx="2"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg>';
	}

	/** Professional plug / power line-icon (billing tab, inherits currentColor). */
	public static function plug_icon(): string {
		return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 2v5M15 2v5"/><path d="M6 7h12v3a6 6 0 0 1-12 0z"/><path d="M12 16v6"/></svg>';
	}

	/**
	 * The TryVue brand mark — the ringed "A" face logo.
	 * Solid white fill so it reads on the dark gradient hero.
	 */
	public static function brand_logo_svg(): string {
		return '<svg viewBox="0 0 88.72 88.72" width="30" height="30" fill="#fff" aria-hidden="true"><path d="M44.359,82.476C23.306,82.476 6.241,65.411 6.241,44.359C6.241,23.307 23.306,6.241 44.359,6.241C65.411,6.241 82.476,23.307 82.476,44.359C82.476,65.411 65.411,82.476 44.359,82.476ZM44.359,0C19.86,0 0,19.86 0,44.359C0,68.858 19.86,88.718 44.359,88.718C68.857,88.718 88.717,68.858 88.717,44.359C88.717,19.86 68.857,0 44.359,0Z"/><path d="M26.619,44.848L34.027,32.136L40.621,44.848L45.961,44.848L36.252,26.13L32.099,26.028L21.132,44.848L26.619,44.848Z"/><path d="M21.748,54.241C21.748,54.241 29.594,63.692 44.359,63.692C59.123,63.692 67.428,54.241 67.428,54.241Z"/><path d="M65.512,38.889C65.512,41.91 63.063,44.359 60.043,44.359C57.021,44.359 54.572,41.91 54.572,38.889C54.572,35.868 57.021,33.419 60.043,33.419C63.063,33.419 65.512,35.868 65.512,38.889Z"/></svg>';
	}


	/**
	 * Flatten the product-category terms into an ordered, hierarchical list
	 * (parent then child), each row carrying its depth and full breadcrumb
	 * path. This lets the mapping <select> show real subcategories (indented)
	 * with no duplicates instead of the old flat, ambiguous name list.
	 */
	private function category_tree( array $terms ): array {
		$by_parent = array();
		foreach ( $terms as $t ) {
			$by_parent[ (int) $t->parent ][] = $t;
		}
		foreach ( $by_parent as &$siblings ) {
			usort( $siblings, static function ( $a, $b ) {
				return strcasecmp( $a->name, $b->name );
			} );
		}
		unset( $siblings );
		$out  = array();
		$walk = function ( $parent, $depth, $path ) use ( &$walk, &$by_parent, &$out ) {
			if ( empty( $by_parent[ $parent ] ) ) {
				return;
			}
			foreach ( $by_parent[ $parent ] as $t ) {
				$name      = html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' );
				$sep       = " \xE2\x80\xBA ";
				$full_path = $path ? $path . $sep . $name : $name;
				$out[]     = array(
					'id'    => (int) $t->term_id,
					'name'  => $name,
					'depth' => (int) $depth,
					'path'  => $full_path,
					'count' => (int) $t->count,
				);
				$walk( (int) $t->term_id, $depth + 1, $full_path );
			}
		};
		$walk( 0, 0, '' );
		return $out;
	}

	/** License activate / deactivate / refresh handler. */
	public function license_action(): void {
		check_admin_referer( 'tryvue_license' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Forbidden' );
		}
		$do  = sanitize_key( $_POST['do'] ?? '' );
		$msg = '';

		if ( 'activate' === $do ) {
			$email = sanitize_text_field( wp_unslash( $_POST['email'] ?? '' ) );
			// Password may contain special chars — do not run through sanitize_email/text.
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a password must reach the API byte-for-byte; sanitising it would corrupt valid passwords. It is never stored, echoed or interpolated into SQL.
			$password = isset( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : '';
			// 6-digit ownership code, only present on the second submit of the
			// license-key path (see the confirmation step below).
			$code   = sanitize_text_field( wp_unslash( $_POST['confirmation_code'] ?? '' ) );
			$result = $this->plugin->license->activate( $email, $password, $code );

			if ( is_wp_error( $result ) ) {
				$err_code = $result->get_error_code();
				if ( in_array( $err_code, array( 'tryvue_confirmation_required', 'tryvue_confirmation_invalid', 'tryvue_confirmation_expired' ), true ) ) {
					// ANTI-THEFT STEP: the server emailed a code to the account
					// owner. Remember which key we were activating (a transient,
					// never the password) so the re-rendered form can ask only
					// for the code instead of making them retype everything.
					set_transient( 'tryvue_pending_activation_key', $email, 20 * MINUTE_IN_SECONDS );
					$msg = 'code:' . $result->get_error_message();
				} else {
					delete_transient( 'tryvue_pending_activation_key' );
					$msg = 'err:' . $result->get_error_message();
				}
			} else {
				delete_transient( 'tryvue_pending_activation_key' );
				$msg = 'ok:' . __( 'License activated!', 'mirrolo-virtual-try-on-for-woocommerce' );
			}

		} elseif ( 'connect_start' === $do ) {
			// One-click "Connect your store": start a session on the server, then
			// send the shop owner to the portal to sign up + buy a plan. On return
			// they land back here with ?tv_connect=1 and we silently claim.
			$return_url = add_query_arg(
				array( 'page' => 'tryvue', 'tv_connect' => '1' ),
				admin_url( 'admin.php' )
			);
			$result = $this->plugin->license->start_connect( $return_url );
			if ( is_wp_error( $result ) ) {
				$msg = 'err:' . $result->get_error_message();
			} else {
				// Hand off to the portal — credentials are provisioned
				// automatically. wp_safe_redirect() cannot be used because the
				// destination is deliberately off-site, so the host is verified
				// here rather than taken on trust from the API response.
				$portal_url  = esc_url_raw( (string) ( $result['portalUrl'] ?? '' ) );
				$portal_host = (string) wp_parse_url( $portal_url, PHP_URL_HOST );
				if ( ! preg_match( '/(^|\.)tryvue\.io$/i', $portal_host ) ) {
					$msg = 'err:' . __( 'TryVue returned an invalid connect link. Please try again.', 'mirrolo-virtual-try-on-for-woocommerce' );
				} else {
					wp_redirect( $portal_url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- intentional off-site redirect to the TryVue portal; host verified above.
					exit;
				}
			}
		} elseif ( 'connect_claim' === $do ) {
			// Manual "I've finished — connect now" retry from the return banner.
			$result = $this->plugin->license->claim_connect();
			if ( is_wp_error( $result ) ) {
				$msg = 'err:' . $result->get_error_message();
			} elseif ( isset( $result['status'] ) && 'ready' === $result['status'] ) {
				$msg = 'ok:' . __( 'Your store is connected! 🎉', 'mirrolo-virtual-try-on-for-woocommerce' );
			} else {
				$msg = 'err:' . __( 'Almost there — your subscription is still processing. Please try again in a few seconds.', 'mirrolo-virtual-try-on-for-woocommerce' );
			}
		} elseif ( 'deactivate' === $do ) {
			$this->plugin->license->deactivate();
			$msg = 'ok:' . __( 'License deactivated.', 'mirrolo-virtual-try-on-for-woocommerce' );
		} elseif ( 'refresh' === $do ) {
			$result = $this->plugin->license->heartbeat();
			$msg    = is_wp_error( $result ) ? 'err:' . $result->get_error_message() : 'ok:' . __( 'Status refreshed.', 'mirrolo-virtual-try-on-for-woocommerce' );
		}

		wp_safe_redirect( add_query_arg( array( 'page' => 'tryvue', 'tv_msg' => rawurlencode( $msg ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Auto-claim a pending connect session on the TryVue admin page.
	 *
	 * Runs whenever a connect session is in progress — NOT only when the shop
	 * owner comes back through the portal's return link (?tv_connect=1). Real
	 * users often navigate back to wp-admin manually (new tab, closed the
	 * portal tab, clicked their bookmark…), and before this the plugin would
	 * just sit on the "Connect your store" screen forever even though the
	 * subscription was already paid. Now ANY visit to the TryVue page while a
	 * connect is pending silently retries the claim, so the store activates
	 * no matter which way the owner returns.
	 *
	 * @return string '' on nothing-to-do, or 'ready' / 'pending' / 'expired'.
	 */
	public function maybe_auto_claim_connect(): string {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return '';
		}
		if ( $this->plugin->license->is_active() ) {
			// Already connected — only show the celebratory state on the
			// explicit return redirect, otherwise render the normal page.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag on a return redirect; selects which banner to render and changes nothing.
			return empty( $_GET['tv_connect'] ) ? '' : 'ready';
		}
		if ( '' === $this->plugin->license->pending_connect_id() ) {
			return '';
		}
		$result = $this->plugin->license->claim_connect();
		if ( is_wp_error( $result ) ) {
			// A dead session (expired / claimed elsewhere) must not trap the UI
			// in "pending" forever — clear it so the owner can start fresh.
			if ( 'tryvue_connect_expired' === $result->get_error_code() ) {
				delete_option( 'tryvue_connect_id' );
				return 'expired';
			}
			return 'pending';
		}
		return isset( $result['status'] ) ? (string) $result['status'] : 'pending';
	}


	/** Settings save handler. */
	public function save(): void {
		check_admin_referer( 'tryvue_save' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Forbidden' );
		}

		$this->plugin->update_setting( 'enabled_modules', array_map( 'sanitize_key', (array) ( $_POST['enabled_modules'] ?? array() ) ) );
		$this->plugin->update_setting( 'default_module', sanitize_key( $_POST['default_module'] ?? '' ) );
		$this->plugin->update_setting( 'button_position', sanitize_key( $_POST['button_position'] ?? 'after_add_to_cart' ) );
		$accent  = sanitize_hex_color( wp_unslash( $_POST['accent_color'] ?? '#7c3aed' ) ) ?: '#7c3aed';
		$this->plugin->update_setting( 'accent_color', $accent );

		// Brand color mode: "single" (one flat brand color, no gradient) or
		// "gradient" (two colors). In single mode the second color mirrors the
		// first so every gradient renders as one solid, on-brand color instead
		// of fading into the old default purple (the "half changes" bug).
		$accent_mode = sanitize_key( $_POST['accent_mode'] ?? 'gradient' );
		$accent_mode = in_array( $accent_mode, array( 'single', 'gradient' ), true ) ? $accent_mode : 'gradient';
		$this->plugin->update_setting( 'accent_mode', $accent_mode );

		$accent2 = sanitize_hex_color( wp_unslash( $_POST['accent_color_2'] ?? '#a855f7' ) ) ?: '#a855f7';
		// In single mode, force the second stop to equal the first so the UI is
		// a clean solid color everywhere.
		$this->plugin->update_setting( 'accent_color_2', 'single' === $accent_mode ? $accent : $accent2 );

		// Admin panel theme: light | dark. Controlled solely by this setting and
		// persisted here on save (no live header toggle / localStorage override).
		$admin_theme = sanitize_key( $_POST['admin_theme'] ?? 'light' );
		$this->plugin->update_setting( 'admin_theme', in_array( $admin_theme, array( 'light', 'dark' ), true ) ? $admin_theme : 'light' );

		$this->plugin->update_setting( 'visitor_daily_limit', absint( $_POST['visitor_daily_limit'] ?? TryVue_REST::DEFAULT_DAILY_LIMIT ) );

		// "Powered by TryVue AI" credit on the storefront. An unchecked box
		// posts nothing, so absence means OFF — which is exactly the default
		// guideline 10 requires. Nothing but this tick can turn it on.
		$this->plugin->update_setting( 'show_branding', ! empty( $_POST['show_branding'] ) );


		$texts = array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- an array of per-module button labels; each key and value is sanitised on the next line.
		foreach ( (array) wp_unslash( $_POST['button_texts'] ?? array() ) as $id => $text ) {
			$texts[ sanitize_key( $id ) ] = sanitize_text_field( $text );
		}
		$this->plugin->update_setting( 'button_texts', $texts );

		// Per-module "scene / destination" free-text field opt-in. The backend
		// entitlement (sceneDescription) is the real gate — scene_enabled() will
		// still return false on a plan without it — but we persist the admin's
		// raw choice here so it survives plan changes.
		$this->plugin->update_setting( 'module_scene', array_map( 'sanitize_key', (array) ( $_POST['module_scene'] ?? array() ) ) );

		// Per-module opt-in for shoppers' own item photos, and what the shop
		// charges its OWN customers for them. Same contract as module_scene: the
		// package entitlement is the real gate (uploads_enabled() stays false
		// without it), we just keep the owner's choice across plan changes.
		$this->plugin->update_setting( 'module_uploads', array_map( 'sanitize_key', (array) ( $_POST['module_uploads'] ?? array() ) ) );
		$uploads_mode = sanitize_key( $_POST['uploads_mode'] ?? 'free' );
		$this->plugin->update_setting( 'uploads_mode', in_array( $uploads_mode, array( 'free', 'credits' ), true ) ? $uploads_mode : 'free' );
		$this->plugin->update_setting( 'uploads_credits_cost', absint( $_POST['uploads_credits_cost'] ?? 1 ) );


		$mapping = array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a module => term-id map; keys go through sanitize_key() and values through absint() on the next line.
		foreach ( (array) wp_unslash( $_POST['category_mapping'] ?? array() ) as $id => $terms ) {
			$mapping[ sanitize_key( $id ) ] = array_map( 'absint', (array) $terms );
		}
		$this->plugin->update_setting( 'category_mapping', $mapping );

		// PHOTO FRAMING PER CATEGORY. How much of the shopper has to be visible
		// in their photo for the products in a category to come out right — the
		// shop owner's own answer, which takes precedence over the built-in
		// keyword heuristic (see TryVue_REST::product_frame). Only the three
		// known levels are accepted so a forged or stale key cannot land in the
		// option and quietly outrank everything.
		$frames = array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a frame => term-id map; keys are checked against a fixed list and values go through absint().
		foreach ( (array) wp_unslash( $_POST['category_frames'] ?? array() ) as $frame => $terms ) {
			$frame = sanitize_key( $frame );
			if ( in_array( $frame, array( 'head', 'bust', 'full' ), true ) ) {
				$frames[ $frame ] = array_values( array_unique( array_map( 'absint', (array) $terms ) ) );
			}
		}
		$this->plugin->update_setting( 'category_frames', $frames );

		// Button behavior & standalone landing page.
		$behavior = sanitize_key( $_POST['button_behavior'] ?? 'popup' );
		$this->plugin->update_setting( 'button_behavior', in_array( $behavior, array( 'popup', 'page', 'both' ), true ) ? $behavior : 'popup' );

		$old_slug    = $this->plugin->page->slug();
		$old_enabled = $this->plugin->page->enabled();

		$this->plugin->update_setting( 'page_enabled', empty( $_POST['page_enabled'] ) ? 0 : 1 );
		$new_slug = sanitize_title( wp_unslash( $_POST['page_slug'] ?? '' ) );
		$this->plugin->update_setting( 'page_slug', $new_slug ?: 'try-on' );
		$this->plugin->update_setting( 'page_title', sanitize_text_field( wp_unslash( $_POST['page_title'] ?? '' ) ) );
		$this->plugin->update_setting( 'page_subtitle', sanitize_text_field( wp_unslash( $_POST['page_subtitle'] ?? '' ) ) );

		// Flush rewrite rules when the slug or enabled state changed so the URL works immediately.
		if ( $old_slug !== $this->plugin->page->slug() || $old_enabled !== $this->plugin->page->enabled() ) {
			$this->plugin->page->add_rewrite();
			TryVue_Page::flush();
		}

		// ── Customer credits (end-user AI try-on credit economy) ─────────────
		// The real gate is the backend `endUserCredits` entitlement — the module
		// stays inert on plans without it even if these get persisted. We still
		// save the admin's raw choices so they survive plan changes / re-locks.
		$old_credits_mode = $this->plugin->credits->mode();

		$credits_mode = sanitize_key( $_POST['credits_mode'] ?? 'off' );
		$this->plugin->update_setting( 'credits_mode', in_array( $credits_mode, array( 'off', 'unlimited', 'credits' ), true ) ? $credits_mode : 'off' );
		$this->plugin->update_setting( 'credits_cost', max( 1, absint( $_POST['credits_cost'] ?? 1 ) ) );
		$this->plugin->update_setting( 'credits_signup_bonus', absint( $_POST['credits_signup_bonus'] ?? 0 ) );
		$this->plugin->update_setting( 'credits_order_bonus', absint( $_POST['credits_order_bonus'] ?? 0 ) );
		$this->plugin->update_setting( 'credits_allowance', absint( $_POST['credits_allowance'] ?? 0 ) );
		$this->plugin->update_setting( 'credits_allowance_days', absint( $_POST['credits_allowance_days'] ?? 0 ) );
		$this->plugin->update_setting( 'credits_shop_url', esc_url_raw( wp_unslash( $_POST['credits_shop_url'] ?? '' ) ) );

		// The "My Try-On Credits" account endpoint only registers when the
		// feature is enabled — flush rewrite rules when that on/off state
		// changed so /my-account/tryvue-credits/ starts (or stops) working now.
		if ( ( 'off' === $old_credits_mode ) !== ( 'off' === $this->plugin->credits->mode() ) ) {
			$this->plugin->credits->add_account_endpoint();
			flush_rewrite_rules( false );
		}

		wp_safe_redirect( add_query_arg( array( 'page' => 'tryvue', 'tv_msg' => rawurlencode( 'ok:' . __( 'Settings saved.', 'mirrolo-virtual-try-on-for-woocommerce' ) ) ), admin_url( 'admin.php' ) ) );
		exit;
	}


	/** Main admin page. */
	public function render(): void {
		$license  = $this->plugin->license;

		// One-click "Connect your store" return handler. If the shop owner just
		// came back from the portal (?tv_connect=1) after buying a plan, try to
		// silently claim the license now — zero copy-paste of credentials.
		$connect_state = $this->maybe_auto_claim_connect();

		// LIVE re-validation against the backend on page load. This is what
		// makes the panel authoritative: if the account/license was deleted,
		// revoked or suspended, the plugin self-deactivates here and the
		// activation form is shown instead of a stale "Active" state.
		//
		// This screen re-checks on effectively EVERY load, not once a minute.
		// It is the one page an owner opens *in order to* check state — after a
		// top-up, a plan change, a fal.ai key, a cancelled account — so a
		// snapshot up to a minute old is exactly the wrong answer here: you
		// refresh, nothing changes, and the plugin looks broken. The rest of
		// the admin still reads the cached snapshot and costs nothing.
		//
		// The two numbers: a 5-second floor absorbs the double page-load a
		// redirect produces (connect return, settings save) without firing two
		// heartbeats; a 15-second ceiling keeps a slow or unreachable API from
		// holding this page open for the full background budget (65s) while
		// the owner stares at a blank screen. On timeout the last verified
		// snapshot is still shown — the call fails soft by design.
		$license->maybe_refresh( 5, 15 );

		$status   = $license->get_status();

		$plan     = $license->get_plan();
		$deact    = $license->get_deactivation_reason();
		$active   = $license->is_active();

		$modules  = $this->plugin->modules->all();
		$enabled  = (array) $this->plugin->get_setting( 'enabled_modules', array( 'fashion' ) );
		$mapping  = (array) $this->plugin->get_setting( 'category_mapping', array() );
		$frames   = (array) $this->plugin->get_setting( 'category_frames', array() );
		$texts    = (array) $this->plugin->get_setting( 'button_texts', array() );
		// Per-module "scene / destination" opt-in + whether the package unlocks it.
		$scene_on      = array_map( 'sanitize_key', (array) $this->plugin->get_setting( 'module_scene', array() ) );
		$scene_allowed = $active && $license->scene_description_allowed();
		// Customer uploads — per-module opt-in, whether the package unlocks it,
		// and how the shop charges its own customers for it (free / credits).
		$uploads_on      = array_map( 'sanitize_key', (array) $this->plugin->get_setting( 'module_uploads', array() ) );
		$uploads_allowed = $active && $license->customer_uploads_allowed();
		$uploads_mode    = $this->plugin->credits->uploads_mode();
		$uploads_cost    = max( 0, (int) $this->plugin->get_setting( 'uploads_credits_cost', 1 ) );
		// Charging for uploads spends the shop's OWN customer-credit economy, so
		// it only works once that is live and metered.
		$uploads_wallet_ready = $this->plugin->credits->is_enabled() && 'credits' === $this->plugin->credits->mode();
		$cats     = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		$cat_rows = ( is_array( $cats ) && ! is_wp_error( $cats ) ) ? $this->category_tree( $cats ) : array();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- display-only status text set by our own redirect; sanitize_text_field() is applied last, after rawurldecode().
		$msg      = isset( $_GET['tv_msg'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['tv_msg'] ) ) ) : '';

		// ANTI-THEFT: set while the server is waiting for the 6-digit ownership
		// code it emailed to the account owner. Holds the license key being
		// activated so the owner only has to type the code.
		$pending_key = (string) get_transient( 'tryvue_pending_activation_key' );


		// Honest, live badge for the header/license section.
		$lic_valid   = ! empty( $status['valid'] );
		$byok        = $license->get_byok();
		$byok_allowed = ! empty( $byok['allowed'] );
		$byok_active  = ! empty( $byok['active'] );

		// Admin panel theme — driven solely by the saved `admin_theme` setting.
		// The dropdown in "Display & limits" gives a live in-page preview; the
		// theme only persists on Save (no header toggle / localStorage override).
		$admin_theme_default = (string) $this->plugin->get_setting( 'admin_theme', 'light' );
		$admin_theme_default = in_array( $admin_theme_default, array( 'light', 'dark' ), true ) ? $admin_theme_default : 'light';
		?>
		<div class="wrap tryvue-admin" data-theme="<?php echo esc_attr( $admin_theme_default ); ?>" data-theme-default="<?php echo esc_attr( $admin_theme_default ); ?>">

			<?php
			/*
			 * WHERE WORDPRESS PUTS ADMIN NOTICES.
			 *
			 * wp-admin's common.js relocates every `.notice` to just after the
			 * first <h1>/<h2> inside `.wrap` — and our only <h1> lives inside
			 * the purple hero card, so notices were landing *inside* it,
			 * squeezed between the product title and its tagline.
			 *
			 * `.wp-header-end` is the marker core looks for first: notices are
			 * moved to sit right after it. Placing it above the hero puts them
			 * back at the very top of the screen, where a WordPress admin
			 * expects them, and where our "choose how generations are paid for"
			 * card can actually be seen.
			 */
			?>
			<hr class="wp-header-end" />

			<?php if ( $msg ) : ?>
				<div class="notice <?php echo esc_attr( 0 === strpos( $msg, 'ok:' ) ? 'notice-success' : ( 0 === strpos( $msg, 'code:' ) ? 'notice-warning' : 'notice-error' ) ); ?> is-dismissible tv-save-notice">
					<p><?php echo esc_html( substr( $msg, strpos( $msg, ':' ) + 1 ) ); ?></p>
				</div>
			<?php endif; ?>

			<?php
			/*
			 * FIRST-RUN CHOICE — the store is connected but has no fal.ai key
			 * and no credits, so it cannot generate anything yet: connect a key
			 * (recommended, and what makes the free package actually usable) or
			 * buy credits. It disappears by itself the moment either is in place.
			 *
			 * Deliberately ABOVE the hero. On this screen this card replaces the
			 * global wp-admin notice (Service_Notice suppresses it here to avoid
			 * saying the same thing twice), so it has to sit where a notice
			 * would — at the very top, not below the branding.
			 */
			if ( $active && class_exists( 'TryVue_Service_Notice' ) && $license->needs_power_setup() ) {
				// Self-built markup, every interpolated value already escaped —
				// echoed raw like the other Service_Notice panels, because
				// wp_kses_post() strips the layout CSS it is built with.
				TryVue_Service_Notice::render_setup_card( $this->plugin );
			}
			?>

			<!-- ============ HERO ============ -->
			<div class="tv-hero">
				<div class="tv-hero__title">
					<div class="tv-hero__logo" aria-hidden="true"><?php echo wp_kses( self::brand_logo_svg(), self::svg_allowed_html() );?></div>
					<div>

						<h1>Mirrolo <span class="tv-hero__by"><?php esc_html_e( 'by TryVue', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span></h1>
						<p><?php esc_html_e( 'AI virtual try-on for WooCommerce — let customers see products on themselves or in their home before buying.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
						<p style="margin-top:8px;font-size:12px;opacity:.9;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
							<span><?php
								printf(
									/* translators: %s = the installed TryVue version number. */
									esc_html__( 'Version %s', 'mirrolo-virtual-try-on-for-woocommerce' ),
									esc_html( defined( 'TRYVUE_VERSION' ) ? TRYVUE_VERSION : '' )
								);
							?></span>
							<?php if ( class_exists( 'TryVue_Updater' ) ) : ?>
								<a href="<?php echo esc_url( TryVue_Updater::check_button_url() ); ?>" style="color:#fff;text-decoration:underline;">
									<?php esc_html_e( 'Check for updates now', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
								</a>
							<?php endif; ?>
						</p>
					</div>

				</div>
				<div class="tv-stats">
					<div class="tv-stat">

						<b><?php echo esc_html( $active ? (string) ( $status['credits'] ?? '—' ) : '—' ); ?></b>
						<span><?php esc_html_e( 'Credits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
					</div>

					<div class="tv-stat">
						<b><?php echo esc_html( $plan['name'] ?? __( 'None', 'mirrolo-virtual-try-on-for-woocommerce' ) ); ?></b>
						<span><?php esc_html_e( 'Plan', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
					</div>
					<div class="tv-stat">
						<b><?php echo $byok_active ? esc_html__( 'Your key', 'mirrolo-virtual-try-on-for-woocommerce' ) : esc_html__( 'Credits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></b>
						<span><?php esc_html_e( 'Billing', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
					</div>
				</div>
			</div>

			<!-- ============ TABBED SHELL ============ -->
			<div class="tv-shell">
				<div class="tv-tabs" role="tablist">
					<button type="button" class="tv-tab" data-tab="license" role="tab">
						<span class="dashicons dashicons-admin-network"></span>
						<?php esc_html_e( 'License', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
						<?php if ( $active ) : ?><span class="tv-dot <?php echo esc_attr( $lic_valid ? 'ok' : 'bad' ); ?>"></span><?php endif; ?>
					</button>
					<button type="button" class="tv-tab" data-tab="modules" role="tab">
						<span class="dashicons dashicons-screenoptions"></span>
						<?php esc_html_e( 'Niche modules', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
					</button>
					<button type="button" class="tv-tab" data-tab="display" role="tab">
						<span class="dashicons dashicons-admin-appearance"></span>
						<?php esc_html_e( 'Display & limits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
					</button>
					<button type="button" class="tv-tab" data-tab="page" role="tab">
						<span class="dashicons dashicons-admin-page"></span>
						<?php esc_html_e( 'Standalone page', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
					</button>
					<button type="button" class="tv-tab" data-tab="customercredits" role="tab">
						<span class="dashicons dashicons-tickets-alt"></span>
						<?php esc_html_e( 'Customer credits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
					</button>
					<button type="button" class="tv-tab" data-tab="billing" role="tab">
						<span class="dashicons dashicons-cart"></span>
						<?php esc_html_e( 'Credits & billing', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
					</button>
				</div>

				<div class="tv-panels">

					<!-- ============ TAB: LICENSE ============ -->
					<section class="tv-panel" data-panel="license" role="tabpanel">
						<div class="tv-panel__head">
							<h2><?php esc_html_e( 'License', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
								<?php if ( $active ) : ?>
									<span class="tv-badge <?php echo $lic_valid ? 'ok' : 'bad'; ?>"><?php echo esc_html( $lic_valid ? __( 'Active', 'mirrolo-virtual-try-on-for-woocommerce' ) : __( 'Not entitled', 'mirrolo-virtual-try-on-for-woocommerce' ) ); ?></span>
								<?php else : ?>
									<?php // Not connected yet: the first thing to answer is "what does this cost me?" ?>
									<span class="tv-badge free"><?php esc_html_e( 'Free plan — no card needed', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
								<?php endif; ?>
							</h2>
							<?php if ( $active ) : ?>
								<p><?php esc_html_e( 'This site is connected to your TryVue account at tryvue.io — the service that runs the AI behind Mirrolo. What the plugin unlocks is driven by your plan there.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
							<?php else : ?>
								<p>
									<strong><?php esc_html_e( 'Starting is free, and stays free.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></strong>
									<?php esc_html_e( 'Connect this site to a TryVue account at tryvue.io — the service that runs the AI behind Mirrolo. The Starter plan costs nothing and asks for no card. AI generations are the only thing that costs: pay with credits, or connect your own fal.ai key and they bill to your own AI account instead, so you buy nothing from us.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
								</p>
							<?php endif; ?>
						</div>

						<div class="tv-card">
						<?php if ( ! $active ) : ?>
							<?php if ( '' !== $deact ) : ?>
								<div class="notice notice-error inline" style="margin:0 0 14px;padding:10px 12px">
									<p style="margin:0"><strong><?php esc_html_e( 'This site was automatically deactivated.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></strong><br/>
									<?php echo esc_html( $deact ); ?></p>
								</div>
							<?php endif; ?>
							<?php if ( 'pending' === $connect_state ) : ?>
								<div class="notice notice-warning inline" style="margin:0 0 14px;padding:12px 14px">
									<p style="margin:0 0 8px"><strong><?php esc_html_e( 'Almost there — finishing your connection…', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></strong><br/>
									<?php esc_html_e( 'Your payment is still being confirmed. This usually takes just a few seconds. Click below to finish connecting your store.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0">
										<?php wp_nonce_field( 'tryvue_license' ); ?>
										<input type="hidden" name="action" value="tryvue_license" />
										<input type="hidden" name="do" value="connect_claim" />
										<?php submit_button( __( 'Finish connecting', 'mirrolo-virtual-try-on-for-woocommerce' ), 'primary', 'submit', false ); ?>
									</form>
								</div>
							<?php endif; ?>

							<?php // ── ANTI-THEFT: confirm a NEW site with the 6-digit code emailed to the account owner ── ?>
							<?php if ( '' !== $pending_key ) : ?>
								<div class="notice notice-warning inline" style="margin:0 0 16px;padding:14px 16px">
									<p style="margin:0 0 6px"><strong><?php esc_html_e( 'Confirm this site to finish activation', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></strong></p>
									<p style="margin:0 0 12px;font-size:12.5px">
										<?php
										printf(
											/* translators: %s: this site's domain */
											esc_html__( 'For your security, activating a license on a new site (%s) has to be approved by the account owner. We just emailed a 6-digit code to the TryVue account email — enter it below.', 'mirrolo-virtual-try-on-for-woocommerce' ),
											'<strong>' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</strong>'
										);
										?>
									</p>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0">
										<?php wp_nonce_field( 'tryvue_license' ); ?>
										<input type="hidden" name="action" value="tryvue_license" />
										<input type="hidden" name="do" value="activate" />
										<input type="hidden" name="email" value="<?php echo esc_attr( $pending_key ); ?>" />
										<p style="margin:0 0 10px;display:flex;gap:8px;align-items:center;flex-wrap:wrap">
											<label for="tv-confirm-code" style="font-weight:600;font-size:12.5px;margin:0"><?php esc_html_e( 'Confirmation code', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
											<input type="text" id="tv-confirm-code" name="confirmation_code" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" placeholder="123456" required
												style="width:130px;letter-spacing:.32em;font-size:16px;font-weight:700;text-align:center" />
											<?php submit_button( __( 'Confirm & activate', 'mirrolo-virtual-try-on-for-woocommerce' ), 'primary', 'submit', false ); ?>
										</p>
									</form>
									<p style="margin:0;font-size:12px;opacity:.85">
										<?php esc_html_e( 'The code expires in 15 minutes. Didn\'t get it? Check the inbox of the email used for your TryVue account (and its spam folder), then submit the activation form again to get a new code.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
									</p>
								</div>
							<?php endif; ?>

							<?php // ── PRIMARY: one-click "Connect your store" (Jetpack/Woo.com style) ── ?>
							<div class="tv-lock-note" style="background:#f5f3ff;border-color:#ddd6fe;margin:0 0 16px">
								<span class="ico" style="color:var(--tv-brand)"><?php echo wp_kses( self::plug_icon(), self::svg_allowed_html() );?></span>
								<div>
									<p style="color:var(--tv-ink);font-weight:600;margin:0 0 4px"><?php esc_html_e( 'Connect your store in one click', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
									<p style="color:var(--tv-muted);margin:0 0 12px;font-size:12.5px"><?php esc_html_e( 'We\'ll take you to tryvue.io — the account service behind Mirrolo, run by us — to create your account and pick a plan, then bring you right back, activated automatically. No license keys to copy.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0">
										<?php wp_nonce_field( 'tryvue_license' ); ?>
										<input type="hidden" name="action" value="tryvue_license" />
										<input type="hidden" name="do" value="connect_start" />
										<?php submit_button( __( 'Connect your store (1-click)', 'mirrolo-virtual-try-on-for-woocommerce' ), 'primary large', 'submit', false ); ?>
									</form>
								</div>
							</div>

							<?php // ── SECONDARY: manual activation for existing accounts / site moves ── ?>
							<details style="margin:0 0 4px">
								<summary style="cursor:pointer;color:var(--tv-muted);font-size:13px;font-weight:600"><?php esc_html_e( 'Already have a TryVue account? Sign in manually', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></summary>
								<div style="padding:12px 0 0">
									<p style="margin:0 0 12px">
										<a class="button" href="<?php echo esc_url( $this->portal_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the TryVue portal ↗', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
									</p>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<?php wp_nonce_field( 'tryvue_license' ); ?>
										<input type="hidden" name="action" value="tryvue_license" />
										<input type="hidden" name="do" value="activate" />
										<p>
											<label><strong><?php esc_html_e( 'TryVue account email', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></strong></label><br/>
											<input type="email" name="email" class="regular-text" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" autocomplete="username" required />
										</p>
										<p>
											<label><strong><?php esc_html_e( 'TryVue account password', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></strong></label><br/>
											<input type="password" name="password" class="regular-text" autocomplete="current-password" placeholder="••••••••" />
											<br/><span class="description"><?php esc_html_e( 'Leave the password blank and enter a TV-… license key in the email field to re-activate an existing license (site move / re-install).', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
										</p>
										<?php submit_button( __( 'Activate plugin', 'mirrolo-virtual-try-on-for-woocommerce' ), 'secondary', 'submit', false ); ?>
									</form>
								</div>
							</details>
						<?php else : ?>
							<div class="tv-key-line">
								<span><?php esc_html_e( 'License key', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
								<code><?php echo esc_html( get_option( 'tryvue_license_key' ) ); ?></code>
								<span>·</span>
								<span><?php esc_html_e( 'Account', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
								<code><?php echo esc_html( get_option( 'tryvue_account_email', '—' ) ); ?></code>
							</div>
							<?php if ( ! empty( $status['lastError'] ) ) : ?>
								<p style="color:#b91c1c"><?php echo esc_html( $status['lastError'] ); ?></p>
							<?php endif; ?>
							<div class="tv-license-actions">
								<a class="button button-primary" href="<?php echo esc_url( $this->portal_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Manage plan & buy credits ↗', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<?php wp_nonce_field( 'tryvue_license' ); ?>
									<input type="hidden" name="action" value="tryvue_license" />
									<input type="hidden" name="do" value="refresh" />
									<?php submit_button( __( 'Refresh status', 'mirrolo-virtual-try-on-for-woocommerce' ), 'secondary', 'submit', false ); ?>
								</form>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Deactivate the license on this site?', 'mirrolo-virtual-try-on-for-woocommerce' ) ); ?>')">
									<?php wp_nonce_field( 'tryvue_license' ); ?>
									<input type="hidden" name="action" value="tryvue_license" />
									<input type="hidden" name="do" value="deactivate" />
									<?php submit_button( __( 'Deactivate', 'mirrolo-virtual-try-on-for-woocommerce' ), 'delete', 'submit', false ); ?>
								</form>
							</div>

						<?php endif; ?>
						</div>
					</section>

					<!-- ============ SETTINGS FORM (modules + display + page) ============ -->
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="tv-settings-form">
						<?php wp_nonce_field( 'tryvue_save' ); ?>
						<input type="hidden" name="action" value="tryvue_save" />

						<!-- ============ TAB: NICHE MODULES ============ -->
						<section class="tv-panel" data-panel="modules" role="tabpanel">
							<div class="tv-panel__head">
								<h2><?php esc_html_e( 'Niche modules', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></h2>
								<p><?php esc_html_e( 'Enable the modules that match your store, map product categories and customize the button text. Modules not included in your plan are locked.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
							</div>

							<?php $mods_all_locked = ! $active; ?>
							<?php foreach ( $modules as $id => $m ) : ?>
								<?php $mod_allowed = ! $mods_all_locked && $license->module_allowed( $id ); ?>
								<div class="tv-mod<?php echo esc_attr( $mod_allowed ? '' : ' is-locked' ); ?>">
									<span class="emoji"><?php echo wp_kses( self::icon_svg( $m['icon'] ), self::svg_allowed_html() );?></span>
									<div class="tv-mod-body">
										<label>
											<input type="checkbox" name="enabled_modules[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( $mod_allowed && in_array( $id, $enabled, true ) ); ?> <?php disabled( ! $mod_allowed ); ?> />
											<strong><?php echo esc_html( $m['name'] ); ?></strong>
											<?php if ( ! $mod_allowed ) : ?>
												<span class="tv-badge bad" style="margin-left:8px"><?php echo wp_kses( self::lock_icon(), self::svg_allowed_html() );?> <?php esc_html_e( 'Not in your plan', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
											<?php endif; ?>
										</label>
										<p><?php echo esc_html( $m['description'] ); ?></p>
										<?php if ( ! $mod_allowed ) : ?>
											<div class="tv-lock-note">
												<span class="ico"><?php echo wp_kses( self::lock_icon(), self::svg_allowed_html() );?></span>

												<p><?php esc_html_e( 'This module is not included in your current plan.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
													<a href="<?php echo esc_url( $this->portal_url( 'plans' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Upgrade to unlock ↗', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a></p>
											</div>
										<?php else : ?>
										<div class="tv-row">
											<div>
												<label><?php esc_html_e( 'Button text', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
												<input type="text" name="button_texts[<?php echo esc_attr( $id ); ?>]"
													value="<?php echo esc_attr( $texts[ $id ] ?? '' ); ?>"
													placeholder="<?php echo esc_attr( $m['button_text'] ); ?>" />

												<?php // Scene / destination free-text field — Complete & Premium, FASHION module only. ?>
												<?php if ( $scene_allowed && 'fashion' === $id ) : ?>
													<label style="font-weight:400;margin-top:10px">
														<input type="checkbox" name="module_scene[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, $scene_on, true ) ); ?> />
														<?php esc_html_e( 'Let shoppers add a place / setting (e.g. “in Paris by the Eiffel Tower”)', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
													</label>
													<p style="color:var(--tv-muted);font-size:11.5px;margin:4px 0 0"><?php esc_html_e( 'Adds a short optional prompt (~10 words) so the AI places the try-on in that scene.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
												<?php elseif ( 'fashion' === $id ) : ?>
													<?php // Package locks the feature — preserve the admin's raw choice across saves. ?>
													<?php if ( in_array( $id, $scene_on, true ) ) : ?>
														<input type="hidden" name="module_scene[]" value="<?php echo esc_attr( $id ); ?>" />
													<?php endif; ?>
													<p style="color:var(--tv-muted);font-size:11.5px;margin:8px 0 0">
														<?php echo wp_kses( self::lock_icon(), self::svg_allowed_html() );?> <?php esc_html_e( 'Scene / destination prompt is available on Complete & Premium.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>

														<a href="<?php echo esc_url( $this->portal_url( 'plans' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Upgrade ↗', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
													</p>
												<?php else : ?>
													<?php // Non-fashion modules never get the scene field; keep any stray choice out of the form. ?>
												<?php endif; ?>
											</div>
											<div>
												<label><?php esc_html_e( 'Product categories (Ctrl/Cmd+click for multiple)', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
												<select name="category_mapping[<?php echo esc_attr( $id ); ?>][]" multiple size="8">
													<?php
													$sel_ids = array_map( 'intval', (array) ( $mapping[ $id ] ?? array() ) );
													foreach ( $cat_rows as $row ) :
														$indent = str_repeat( "\xC2\xA0\xC2\xA0\xC2\xA0", (int) $row['depth'] );
														?>
														<option value="<?php echo esc_attr( $row['id'] ); ?>"
															title="<?php echo esc_attr( $row['path'] ); ?>"
															<?php selected( in_array( (int) $row['id'], $sel_ids, true ) ); ?>>
															<?php echo esc_html( $indent . $row['name'] . ' (' . $row['count'] . ')' ); ?>
														</option>
													<?php endforeach; ?>
												</select>
											</div>
										</div>
										<?php endif; ?>
									</div>
								</div>
							<?php endforeach; ?>

							<?php // ===== Photo framing per category ===== ?>
							<div class="tv-card">
								<h3><?php esc_html_e( 'Photo framing per category', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></h3>
								<p class="desc" style="margin:0 0 12px">
									<?php esc_html_e( 'The AI can only dress the part of a shopper’s body that is visible in their photo. Asked for shoes on a photo cropped at the waist, it has to invent the legs — and invented legs come back distorted. So the studio tells each shopper which framing to send, based on what they picked.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
								</p>
								<p class="desc" style="margin:0 0 12px">
									<?php esc_html_e( 'TryVue already recognises common product words in English, Romanian, Spanish, French, German and Italian. Use this when it cannot: another language, or a catalogue named by style code. Anything you leave empty keeps the automatic behaviour — this only ever overrides, it never switches the guidance off.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
								</p>

								<div class="tv-row">
									<?php
									$frame_choices = array(
										'full' => array(
											'label' => __( 'Head to toe', 'mirrolo-virtual-try-on-for-woocommerce' ),
											'hint'  => __( 'Shoes, boots, trousers, jeans, long dresses, jumpsuits — anything worn below the waist.', 'mirrolo-virtual-try-on-for-woocommerce' ),
										),
										'bust' => array(
											'label' => __( 'Head to waist', 'mirrolo-virtual-try-on-for-woocommerce' ),
											'hint'  => __( 'Bags, watches, bracelets, belts, gloves — worn below the head but above the knee.', 'mirrolo-virtual-try-on-for-woocommerce' ),
										),
										'head' => array(
											'label' => __( 'Head and shoulders', 'mirrolo-virtual-try-on-for-woocommerce' ),
											'hint'  => __( 'Glasses, earrings, necklaces, hats. On a full-length photo these are a handful of pixels and the try-on gets worse, so keeping them close is the point.', 'mirrolo-virtual-try-on-for-woocommerce' ),
										),
									);
									foreach ( $frame_choices as $frame_key => $frame_meta ) :
										$frame_sel = array_map( 'intval', (array) ( $frames[ $frame_key ] ?? array() ) );
										?>
										<div>
											<label><?php echo esc_html( $frame_meta['label'] ); ?></label>
											<select name="category_frames[<?php echo esc_attr( $frame_key ); ?>][]" multiple size="7">
												<?php foreach ( $cat_rows as $row ) :
													$indent = str_repeat( "\xC2\xA0\xC2\xA0\xC2\xA0", (int) $row['depth'] );
													?>
													<option value="<?php echo esc_attr( $row['id'] ); ?>"
														title="<?php echo esc_attr( $row['path'] ); ?>"
														<?php selected( in_array( (int) $row['id'], $frame_sel, true ) ); ?>>
														<?php echo esc_html( $indent . $row['name'] . ' (' . $row['count'] . ')' ); ?>
													</option>
												<?php endforeach; ?>
											</select>
											<p class="desc"><?php echo esc_html( $frame_meta['hint'] ); ?></p>
										</div>
									<?php endforeach; ?>
								</div>

								<p class="desc" style="margin:12px 0 0">
									<?php esc_html_e( 'A product in more than one of these lists asks for the widest framing of them — a necklace next to a pair of boots still needs the full-length photo the boots need. Subcategories are not included automatically: list them if they need the same framing.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
								</p>
							</div>

							<?php // ===== Customer uploads — one card holds the whole feature ===== ?>
							<div class="tv-card">
								<h3><?php esc_html_e( 'Shoppers’ own photos', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></h3>
								<p class="desc" style="margin:0 0 12px">
									<?php esc_html_e( 'Let a shopper add a photo of something you don’t sell — a jacket from another store, a chair they already own — and try it on together with your products.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
									<?php
									printf(
										/* translators: 1: max items per try-on on this plan, 2: how many of the shop's own products are left after 3 uploads. */
										esc_html__( 'Uploads and your products share one limit: %1$d items per try-on in total, so 3 uploaded photos leave room for %2$d of yours.', 'mirrolo-virtual-try-on-for-woocommerce' ),
										(int) $license->max_products(),
										(int) max( 0, $license->max_products() - 3 )
									);
									?>
								</p>

								<?php if ( ! $uploads_allowed ) : ?>
									<?php // Package locks the feature — preserve the admin's raw choices across saves. ?>
									<?php foreach ( $uploads_on as $u_saved ) : ?>
										<input type="hidden" name="module_uploads[]" value="<?php echo esc_attr( $u_saved ); ?>" />
									<?php endforeach; ?>
									<input type="hidden" name="uploads_mode" value="<?php echo esc_attr( $uploads_mode ); ?>" />
									<input type="hidden" name="uploads_credits_cost" value="<?php echo esc_attr( $uploads_cost ); ?>" />
									<div class="tv-lock-note">
										<span class="ico"><?php echo wp_kses( self::lock_icon(), self::svg_allowed_html() );?></span>
										<p><?php esc_html_e( 'Shoppers’ own photos are not included in your current plan.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
											<a href="<?php echo esc_url( $this->portal_url( 'plans' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Upgrade to unlock ↗', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a></p>
									</div>
								<?php else : ?>
									<div class="tv-form-grid">
										<label><?php esc_html_e( 'Enable on', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
										<div>
											<?php foreach ( $modules as $u_id => $u_mod ) : ?>
												<?php $u_live = $license->module_allowed( $u_id ) && in_array( $u_id, $enabled, true ); ?>
												<label style="font-weight:400;display:block;margin-bottom:6px">
													<input type="checkbox" name="module_uploads[]" value="<?php echo esc_attr( $u_id ); ?>"
														<?php checked( in_array( $u_id, $uploads_on, true ) ); ?> <?php disabled( ! $u_live ); ?> />
													<?php echo esc_html( $u_mod['name'] ); ?>
													<?php if ( ! $u_live ) : ?>
														<span class="tv-badge bad" style="margin-left:6px"><?php esc_html_e( 'module off', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
													<?php endif; ?>
												</label>
											<?php endforeach; ?>
											<p class="desc"><?php esc_html_e( 'Turn a niche module on above before you can offer uploads for it.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
										</div>

										<label><?php esc_html_e( 'Cost to your customers', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
										<div>
											<select name="uploads_mode">
												<option value="free" <?php selected( $uploads_mode, 'free' ); ?>><?php esc_html_e( 'Free — included for every shopper', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
												<option value="credits" <?php selected( $uploads_mode, 'credits' ); ?>><?php esc_html_e( 'Paid — costs credits from the shopper’s balance', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
											</select>
											<p class="desc"><?php esc_html_e( 'This is what YOUR customers pay you, out of the credit packages they buy from your store. What TryVue bills you does not change: a try-on costs the same whether its photos came from your catalog or from the shopper.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
										</div>

										<label><?php esc_html_e( 'Credits per uploaded photo', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
										<div>
											<input type="number" min="0" step="1" name="uploads_credits_cost" value="<?php echo esc_attr( $uploads_cost ); ?>" />
											<p class="desc"><?php esc_html_e( 'Added to the try-on price for each photo the shopper uploads — 3 photos at 1 credit each cost 3 credits on top. Only applies in the Paid mode above.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
										</div>
									</div>

									<?php if ( 'credits' === $uploads_mode && ! $uploads_wallet_ready ) : ?>
										<div class="tv-note tv-note--info" style="margin-top:12px">
											<p><?php esc_html_e( 'Charging for uploads spends your own customer credits, so it needs Customer credits set to Metered first. Until then uploads stay hidden from shoppers — that way nobody gets for free what you meant to sell.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
										</div>
									<?php endif; ?>
								<?php endif; ?>
							</div>
						</section>

						<!-- ============ TAB: DISPLAY & LIMITS ============ -->
						<section class="tv-panel" data-panel="display" role="tabpanel">
							<div class="tv-panel__head">
								<h2><?php esc_html_e( 'Display & limits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></h2>
								<p><?php esc_html_e( 'Control where and how the try-on button appears on your product pages.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
							</div>

							<div class="tv-card">
								<div class="tv-form-grid">
									<label><?php esc_html_e( 'Default module', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
									<div>
										<select name="default_module">
											<option value=""><?php esc_html_e( '— none (button hidden) —', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
											<?php foreach ( $modules as $id => $m ) : ?>
												<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $this->plugin->get_setting( 'default_module', '' ), $id ); ?>><?php echo esc_html( $m['name'] ); ?></option>
											<?php endforeach; ?>
										</select>
										<p class="desc"><?php esc_html_e( 'Used for products that are not mapped to any module above.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
									</div>

									<label><?php esc_html_e( 'Button position', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
									<div>
										<select name="button_position">
											<option value="after_add_to_cart" <?php selected( $this->plugin->get_setting( 'button_position', 'after_add_to_cart' ), 'after_add_to_cart' ); ?>><?php esc_html_e( 'After Add to Cart', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
											<option value="before_add_to_cart" <?php selected( $this->plugin->get_setting( 'button_position' ), 'before_add_to_cart' ); ?>><?php esc_html_e( 'Before Add to Cart', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
										</select>
										<p class="desc"><?php esc_html_e( 'Or place it anywhere with the [mirrolo_button] shortcode.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
									</div>

									<label><?php esc_html_e( 'Button behavior', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
									<div>
										<?php $behavior = $this->plugin->get_setting( 'button_behavior', 'popup' ); ?>
										<select name="button_behavior">
											<option value="popup" <?php selected( $behavior, 'popup' ); ?>><?php esc_html_e( 'Open the popup (on the product page)', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
											<option value="page" <?php selected( $behavior, 'page' ); ?>><?php esc_html_e( 'Go to the dedicated try-on page', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
											<option value="both" <?php selected( $behavior, 'both' ); ?>><?php esc_html_e( 'Both — popup button + "Open full studio" link', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
										</select>
										<p class="desc"><?php esc_html_e( 'The dedicated page must be enabled (Standalone page tab) for page options to work.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
									</div>

									<?php
									$accent_mode = (string) $this->plugin->get_setting( 'accent_mode', 'gradient' );
									$accent_mode = in_array( $accent_mode, array( 'single', 'gradient' ), true ) ? $accent_mode : 'gradient';
									$accent_1    = $this->plugin->get_setting( 'accent_color', '#7c3aed' );
									$accent_2    = $this->plugin->get_setting( 'accent_color_2', '#a855f7' );
									?>
									<label><?php esc_html_e( 'Brand color', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
									<div>
										<select name="accent_mode" id="tv-accent-mode">
											<option value="single" <?php selected( $accent_mode, 'single' ); ?>><?php esc_html_e( 'One solid color', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
											<option value="gradient" <?php selected( $accent_mode, 'gradient' ); ?>><?php esc_html_e( 'Two-color gradient', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
										</select>
										<div class="tv-accent-picker" style="margin-top:12px;display:flex;align-items:center;gap:16px;flex-wrap:wrap">
											<label style="font-weight:600;font-size:12px;color:var(--tv-ink);display:flex;align-items:center;gap:8px;margin:0">
												<span id="tv-accent-1-label"><?php esc_html_e( 'Color', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
												<input type="color" name="accent_color" id="tv-accent-1" value="<?php echo esc_attr( $accent_1 ); ?>" style="width:44px;height:34px;padding:2px;border:1px solid var(--tv-line);border-radius:8px;background:#fff;cursor:pointer" />
											</label>
											<label id="tv-accent-2-wrap" style="font-weight:600;font-size:12px;color:var(--tv-ink);display:flex;align-items:center;gap:8px;margin:0<?php echo 'single' === $accent_mode ? ';display:none' : ''; ?>">
												<span><?php esc_html_e( 'Second color', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
												<input type="color" name="accent_color_2" id="tv-accent-2" value="<?php echo esc_attr( $accent_2 ); ?>" style="width:44px;height:34px;padding:2px;border:1px solid var(--tv-line);border-radius:8px;background:#fff;cursor:pointer" />
											</label>
											<span id="tv-accent-preview" style="width:120px;height:34px;border-radius:8px;border:1px solid var(--tv-line);background:linear-gradient(135deg,<?php echo esc_attr( $accent_1 ); ?>,<?php echo esc_attr( 'single' === $accent_mode ? $accent_1 : $accent_2 ); ?>)"></span>
										</div>
										<p class="desc"><?php esc_html_e( 'Sets the accent used across the try-on studio (buttons, badges and highlights). Pick one solid color, or two for a gradient.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
									</div>

									<label><?php esc_html_e( 'Interface theme', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
									<div>
										<?php
										$admin_theme = (string) $this->plugin->get_setting( 'admin_theme', 'light' );
										$admin_theme = in_array( $admin_theme, array( 'light', 'dark' ), true ) ? $admin_theme : 'light';
										?>
										<select name="admin_theme" id="tv-admin-theme">
											<option value="light" <?php selected( $admin_theme, 'light' ); ?>><?php esc_html_e( 'Light', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
											<option value="dark" <?php selected( $admin_theme, 'dark' ); ?>><?php esc_html_e( 'Dark', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
										</select>
										<p class="desc"><?php esc_html_e( 'One switch for everything: applies to BOTH this admin panel and the customer-facing try-on studio (popup + standalone page). Change it here and both flip together. Saved as the default for this site.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
									</div>

									<label><?php esc_html_e( 'Credit on your storefront', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
									<div>
										<label style="font-weight:400">
											<input type="checkbox" name="show_branding" value="1" <?php checked( $this->plugin->show_branding() ); ?> />
											<?php esc_html_e( 'Show a small “Powered by TryVue AI” credit to my visitors', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
										</label>
										<p class="desc"><?php esc_html_e( 'Off by default, and nothing is added to your public pages unless you tick this. When on, a small credit linking to tryvue.io appears in the assistant panel and at the bottom of the standalone try-on page. You can turn it back off at any time.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
									</div>


									<label><?php esc_html_e( 'Visitor daily try-on limit', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
									<div>
										<input type="number" min="0" name="visitor_daily_limit" value="<?php echo esc_attr( TryVue_REST::visitor_daily_limit( $this->plugin ) ); ?>" />
										<p class="desc">
											<?php esc_html_e( 'How many try-ons one shopper can run per day. Try-ons that fail are not counted.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
											<br />
											<?php
											printf(
												/* translators: %d = the default daily limit. */
												esc_html__( 'Default: %d. Setting it to 0 removes the daily cap — your plan credits then become the only limit, so leave it on unless you have another control in place. A short burst limit always applies regardless of this setting.', 'mirrolo-virtual-try-on-for-woocommerce' ),
												(int) TryVue_REST::DEFAULT_DAILY_LIMIT
											);
											?>
										</p>
									</div>
								</div>
							</div>
						</section>

						<!-- ============ TAB: STANDALONE PAGE ============ -->
						<?php
						$page_allowed  = $active && $license->standalone_page_allowed();
						$page_toggle   = (bool) $this->plugin->get_setting( 'page_enabled', 1 );
						$page_enabled  = $this->plugin->page->enabled();
						$page_slug     = $this->plugin->page->slug();
						$page_url      = $this->plugin->page->url();
						$page_title    = $this->plugin->get_setting( 'page_title', __( 'Virtual Try-On Studio', 'mirrolo-virtual-try-on-for-woocommerce' ) );
						$page_subtitle = $this->plugin->get_setting( 'page_subtitle', __( 'Upload your photo, pick a few products and see how they look — instantly, powered by AI.', 'mirrolo-virtual-try-on-for-woocommerce' ) );
						?>
						<section class="tv-panel" data-panel="page" role="tabpanel">
							<div class="tv-panel__head">
								<h2><?php esc_html_e( 'Standalone try-on page', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
									<?php if ( ! $page_allowed ) : ?>
										<span class="tv-badge bad"><?php echo wp_kses( self::lock_icon(), self::svg_allowed_html() );?> <?php esc_html_e( 'Not in your plan', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>

									<?php else : ?>
										<span class="tv-badge <?php echo $page_enabled ? 'ok' : 'bad'; ?>"><?php echo $page_enabled ? esc_html__( 'Live', 'mirrolo-virtual-try-on-for-woocommerce' ) : esc_html__( 'Disabled', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
									<?php endif; ?>
								</h2>
								<p><?php esc_html_e( 'Publish a full-screen version of the try-on studio at its own URL — perfect for ads, email, social media or QR codes.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
							</div>

							<div class="tv-card">
							<?php if ( ! $page_allowed ) : ?>
								<div class="tv-lock-note">
									<span class="ico"><?php echo wp_kses( self::lock_icon(), self::svg_allowed_html() );?></span>
									<p><strong><?php esc_html_e( 'The standalone try-on page is not included in your current plan.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></strong><br/>
									<?php esc_html_e( 'Upgrade to unlock a shareable full-screen try-on page with its own public URL.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
									<a href="<?php echo esc_url( $this->portal_url( 'plans' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Upgrade to unlock ↗', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a></p>
								</div>
								<?php // Preserve the admin's raw choice across saves even while locked. ?>
								<input type="hidden" name="page_enabled" value="<?php echo esc_attr( $page_toggle ? '1' : '0' ); ?>" />
								<input type="hidden" name="page_slug" value="<?php echo esc_attr( $page_slug ); ?>" />
								<input type="hidden" name="page_title" value="<?php echo esc_attr( $page_title ); ?>" />
								<input type="hidden" name="page_subtitle" value="<?php echo esc_attr( $page_subtitle ); ?>" />
							<?php else : ?>
								<div class="tv-form-grid">
									<label><?php esc_html_e( 'Enable dedicated page', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
									<div>
										<label style="font-weight:400">
											<input type="checkbox" name="page_enabled" value="1" <?php checked( $page_toggle ); ?> />
											<?php esc_html_e( 'Serve the full-screen studio at a public URL', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
										</label>
									</div>

									<label><?php esc_html_e( 'Page URL slug', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
									<div>
										<code><?php echo esc_html( trailingslashit( home_url( '/' ) ) ); ?></code>
										<input type="text" name="page_slug" value="<?php echo esc_attr( $page_slug ); ?>" placeholder="try-on" style="width:200px;max-width:200px;display:inline-block" />
										<p class="desc"><?php esc_html_e( 'Letters, numbers and dashes only, e.g. “try-on”, “virtual-fitting”, “studio”.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
									</div>

									<label><?php esc_html_e( 'Public link', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
									<div>
										<input type="text" id="tv-page-url" class="tv-copy-src" readonly value="<?php echo esc_attr( $page_url ); ?>" />
										<button type="button" class="button tv-copy-btn" data-copy="tv-page-url"><?php esc_html_e( 'Copy', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></button>
										<a class="button" href="<?php echo esc_url( $page_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open ↗', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
										<p class="desc"><?php esc_html_e( 'If the link 404s right after changing the slug, save once more (rewrite rules refresh on save).', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
										<div class="tv-note tv-note--info" style="margin-top:10px;padding:11px 13px;border:1px solid #c3d9ef;border-left:3px solid #2271b1;border-radius:6px;background:#f0f6fc;font-size:13px;line-height:1.5">
											<strong><?php esc_html_e( 'Still getting a 404 when you open the page?', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></strong><br/>
											<?php
											printf(
												/* translators: 1: opening link tag to Permalink Settings, 2: closing link tag */
												esc_html__( 'Go to %1$sSettings → Permalinks%2$s, select “Post name” (or any Custom Structure) instead of “Plain”, then click “Save Changes”. This regenerates WordPress’ URL rules and the try-on page link will work every time.', 'mirrolo-virtual-try-on-for-woocommerce' ),
												'<a href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '" target="_blank" rel="noopener"><strong>',
												'</strong></a>'
											);
											?>
										</div>
									</div>

									<label><?php esc_html_e( 'Page headline', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
									<div><input type="text" name="page_title" class="regular-text" value="<?php echo esc_attr( $page_title ); ?>" /></div>

									<label><?php esc_html_e( 'Page subtitle', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
									<div><textarea name="page_subtitle" class="large-text" rows="2"><?php echo esc_textarea( $page_subtitle ); ?></textarea></div>
								</div>
							<?php endif; ?>
							</div>
						</section>

						<!-- ============ TAB: CUSTOMER CREDITS ============ -->
						<?php
						$cc_allowed        = $active && $license->end_user_credits_allowed();
						$cc_mode           = (string) $this->plugin->get_setting( 'credits_mode', 'off' );
						$cc_cost           = (int) $this->plugin->get_setting( 'credits_cost', 1 );
						$cc_signup_bonus   = (int) $this->plugin->get_setting( 'credits_signup_bonus', 0 );
						$cc_order_bonus    = (int) $this->plugin->get_setting( 'credits_order_bonus', 0 );
						$cc_allowance      = (int) $this->plugin->get_setting( 'credits_allowance', 0 );
						$cc_allowance_days = (int) $this->plugin->get_setting( 'credits_allowance_days', 0 );
						$cc_shop_url       = (string) $this->plugin->get_setting( 'credits_shop_url', '' );
						?>
						<section class="tv-panel" data-panel="customercredits" role="tabpanel">
							<div class="tv-panel__head">
								<h2><?php esc_html_e( 'Customer credits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
									<?php if ( ! $cc_allowed ) : ?>
										<span class="tv-badge bad"><?php echo wp_kses( self::lock_icon(), self::svg_allowed_html() );?> <?php esc_html_e( 'Not in your plan', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
									<?php elseif ( 'off' !== $cc_mode ) : ?>
										<span class="tv-badge ok"><?php esc_html_e( 'Active', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
									<?php endif; ?>
								</h2>
								<p><?php esc_html_e( 'Give or sell AI try-on credits to your own store customers — welcome bonuses, order rewards, free allowances or paid credit packages sold through your own checkout (you keep 100% of the money).', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
							</div>

							<?php if ( ! $cc_allowed ) : ?>
								<div class="tv-card">
									<div class="tv-lock-note">
										<span class="ico"><?php echo wp_kses( self::lock_icon(), self::svg_allowed_html() );?></span>
										<p><strong><?php esc_html_e( 'Customer credits is not included in your current plan.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></strong><br/>
										<?php esc_html_e( 'Upgrade to Complete or Premium to sell and gift AI try-on credits to your own customers.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
										<a href="<?php echo esc_url( $this->portal_url( 'plans' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Upgrade to unlock ↗', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a></p>
									</div>
									<?php // Preserve the admin's raw choices across saves even while locked. ?>
									<input type="hidden" name="credits_mode" value="<?php echo esc_attr( $cc_mode ); ?>" />
									<input type="hidden" name="credits_cost" value="<?php echo esc_attr( $cc_cost ); ?>" />
									<input type="hidden" name="credits_signup_bonus" value="<?php echo esc_attr( $cc_signup_bonus ); ?>" />
									<input type="hidden" name="credits_order_bonus" value="<?php echo esc_attr( $cc_order_bonus ); ?>" />
									<input type="hidden" name="credits_allowance" value="<?php echo esc_attr( $cc_allowance ); ?>" />
									<input type="hidden" name="credits_allowance_days" value="<?php echo esc_attr( $cc_allowance_days ); ?>" />
									<input type="hidden" name="credits_shop_url" value="<?php echo esc_attr( $cc_shop_url ); ?>" />
								</div>
							<?php else : ?>
								<?php
								// SETUP GUIDE — first, because it answers the question the rest of
								// this tab cannot: "I switched it on and my customers still can't
								// buy anything." Credits are sold as ordinary WooCommerce products
								// that the shop owner has to create; nothing here creates them.
								$cc_pack_count      = (int) $this->plugin->credits->count_credit_packs();
								$cc_pack_incomplete = (int) $this->plugin->credits->count_incomplete_packs();
								$cc_new_url    = admin_url( 'post-new.php?post_type=product' );
								$cc_list_url   = admin_url( 'edit.php?post_type=product&tryvue_packs=1' );
								$cc_account    = function_exists( 'wc_get_account_endpoint_url' )
									? (string) wc_get_account_endpoint_url( 'tryvue-credits' ) : '';
								?>
								<div class="tv-card">
									<h3>
										<?php esc_html_e( 'Selling credits: create the packages first', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
										<?php if ( $cc_pack_count > 0 ) : ?>
											<span class="tv-badge ok" style="margin-left:8px">
												<?php
												printf(
													/* translators: %d = number of credit packages the store has published. */
													esc_html( _n( '%d package live', '%d packages live', $cc_pack_count, 'mirrolo-virtual-try-on-for-woocommerce' ) ),
													absint( $cc_pack_count )
												);
												?>
											</span>
										<?php else : ?>
											<span class="tv-badge bad" style="margin-left:8px"><?php esc_html_e( 'No packages yet', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
										<?php endif; ?>
									</h3>

									<p class="desc" style="margin-top:2px">
										<?php esc_html_e( 'A credit package is an ordinary WooCommerce product. Your customer buys it through your own checkout, and the credits land in their balance the moment the payment is confirmed. Until you publish at least one, customers can earn free credits but cannot buy any.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
									</p>

									<?php if ( $cc_pack_incomplete > 0 ) : ?>
										<div class="tv-note" style="margin-top:12px;padding:12px 14px;border:1px solid #f0c33c;border-left:3px solid #dba617;border-radius:6px;background:#fcf9e8;font-size:13px;line-height:1.55">
											<strong>
												<?php
												printf(
													/* translators: %d = number of products flagged as a credit package but granting no credits. */
													esc_html( _n(
														'%d product is marked as a credit package but grants no credits.',
														'%d products are marked as credit packages but grant no credits.',
														$cc_pack_incomplete, 'mirrolo-virtual-try-on-for-woocommerce' ) ),
													absint( $cc_pack_incomplete )
												);
												?>
											</strong><br/>
											<?php
											printf(
												/* translators: %s = the exact field label (bold). */
												esc_html__( 'The box is ticked but %s is empty or zero, so buying it gives the customer nothing. Open the product and set the number of credits.', 'mirrolo-virtual-try-on-for-woocommerce' ),
												'<strong>' . esc_html__( 'Credits granted', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</strong>'
											);
											?>
											<a href="<?php echo esc_url( $cc_list_url ); ?>"><?php esc_html_e( 'Show these products', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
										</div>
									<?php endif; ?>

									<div class="tv-note tv-note--info" style="margin-top:12px;padding:13px 15px;border:1px solid #c3d9ef;border-left:3px solid #2271b1;border-radius:6px;background:#f0f6fc;font-size:13px;line-height:1.6">
										<strong><?php esc_html_e( 'How to create one', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></strong>
										<ol style="margin:8px 0 0;padding-left:20px">
											<li><?php esc_html_e( 'Products → Add New. Give it a name and a price, e.g. “50 try-on credits”.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></li>
											<li>
												<?php
												printf(
													/* translators: 1: "Product data → General" (bold), 2: the exact checkbox label (bold). */
													esc_html__( 'In %1$s, tick %2$s.', 'mirrolo-virtual-try-on-for-woocommerce' ),
													'<strong>' . esc_html__( 'Product data → General', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</strong>',
													'<strong>' . esc_html__( 'TryVue credit package', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</strong>'
												);
												?>
											</li>
											<li>
												<?php
												printf(
													/* translators: %s = the exact field label (bold). */
													esc_html__( 'Set %s — how many credits one purchase adds to the buyer’s balance.', 'mirrolo-virtual-try-on-for-woocommerce' ),
													'<strong>' . esc_html__( 'Credits granted', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</strong>'
												);
												?>
											</li>
											<li>
												<?php
												printf(
													/* translators: %s = the exact checkbox label (bold). */
													esc_html__( 'Optional: tick %s to keep the package out of your shop and search. It stays fully purchasable from the try-on studio and the customer’s credits page — which is where people actually buy it.', 'mirrolo-virtual-try-on-for-woocommerce' ),
													'<strong>' . esc_html__( 'Hide from shop & catalog', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</strong>'
												);
												?>
											</li>
											<li><?php esc_html_e( 'Publish. It appears immediately in the “Buy credits” popup inside the try-on studio.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></li>
										</ol>
										<p style="margin:10px 0 0">
											<?php esc_html_e( 'Most stores publish two or three packages at different sizes, so a customer can pick a small one to try and a larger one for value.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
										</p>
									</div>

									<p style="margin-top:12px">
										<a class="button button-primary" href="<?php echo esc_url( $cc_new_url ); ?>">
											<?php esc_html_e( 'Create a credit package', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
										</a>
										<?php if ( $cc_pack_count > 0 ) : ?>
											<a class="button" href="<?php echo esc_url( $cc_list_url ); ?>">
												<?php esc_html_e( 'View existing packages', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
											</a>
										<?php endif; ?>
										<?php if ( '' !== $cc_account ) : ?>
											<a class="button" href="<?php echo esc_url( $cc_account ); ?>" target="_blank" rel="noopener">
												<?php esc_html_e( 'See the customer’s credits page ↗', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
											</a>
										<?php endif; ?>
									</p>

									<?php if ( 'credits' !== $cc_mode ) : ?>
										<p class="desc" style="margin-top:10px">
											<?php esc_html_e( 'Note: packages are only offered to customers in Metered mode. In Free & unlimited mode nobody needs credits, so nothing is sold.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
										</p>
									<?php endif; ?>
								</div>

								<div class="tv-card">
									<h3><?php esc_html_e( 'Mode', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></h3>
									<div class="tv-form-grid">
										<label><?php esc_html_e( 'Credits mode', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
										<div>
											<select name="credits_mode">
												<option value="off" <?php selected( $cc_mode, 'off' ); ?>><?php esc_html_e( 'Off — no customer credits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
												<option value="unlimited" <?php selected( $cc_mode, 'unlimited' ); ?>><?php esc_html_e( 'Free & unlimited — everyone can try on', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
												<option value="credits" <?php selected( $cc_mode, 'credits' ); ?>><?php esc_html_e( 'Metered — each try-on costs credits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></option>
											</select>
											<p class="desc"><?php esc_html_e( 'In metered mode, shoppers must be logged in and hold enough credits to run a try-on.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
										</div>

										<label><?php esc_html_e( 'Cost per try-on', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
										<div>
											<input type="number" min="1" step="1" name="credits_cost" value="<?php echo esc_attr( max( 1, $cc_cost ) ); ?>" />
											<p class="desc"><?php esc_html_e( 'Credits deducted from the customer for each AI try-on (metered mode only).', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
										</div>
									</div>
								</div>

								<div class="tv-card">
									<h3><?php esc_html_e( 'Free credits customers earn', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></h3>
									<div class="tv-form-grid">
										<label><?php esc_html_e( 'Signup bonus', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
										<div>
											<input type="number" min="0" step="1" name="credits_signup_bonus" value="<?php echo esc_attr( $cc_signup_bonus ); ?>" />
											<p class="desc"><?php esc_html_e( 'Credits gifted the moment a customer account is created. 0 = none.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
										</div>

										<label><?php esc_html_e( 'Order reward', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
										<div>
											<input type="number" min="0" step="1" name="credits_order_bonus" value="<?php echo esc_attr( $cc_order_bonus ); ?>" />
											<p class="desc"><?php esc_html_e( 'Credits gifted for every completed order (loyalty reward). 0 = none.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
										</div>

										<label><?php esc_html_e( 'Free allowance', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
										<div>
											<input type="number" min="0" step="1" name="credits_allowance" value="<?php echo esc_attr( $cc_allowance ); ?>" />
											<p class="desc"><?php esc_html_e( 'A free credit floor topped up automatically for logged-in customers. 0 = no free allowance.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
										</div>

										<label><?php esc_html_e( 'Allowance refill (days)', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
										<div>
											<input type="number" min="0" step="1" name="credits_allowance_days" value="<?php echo esc_attr( $cc_allowance_days ); ?>" />
											<p class="desc"><?php esc_html_e( 'How often the free allowance refills. 0 = grant once and never refill.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
										</div>
									</div>
								</div>

								<div class="tv-card">
									<h3><?php esc_html_e( 'Paid credit packages', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></h3>
									<p class="desc" style="margin:0 0 12px">
										<?php esc_html_e( 'Sell credits through your own store: edit any WooCommerce product, tick “TryVue credit package” and set how many credits it grants. Buyers pay through your normal checkout and the credits are added automatically when the order completes.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
									</p>
									<div class="tv-form-grid">
										<label><?php esc_html_e( '“Buy more credits” link', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></label>
										<div>
											<input type="text" name="credits_shop_url" class="regular-text" value="<?php echo esc_attr( $cc_shop_url ); ?>" placeholder="<?php echo esc_attr( $this->plugin->credits->buy_credits_url() ); ?>" />
											<p class="desc">
												<?php esc_html_e( 'Where the “Buy more credits” button sends a customer when no packages are shown inline.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?><br/>
												<?php esc_html_e( 'Leave blank — the default is the customer’s own credits page, which lists every package and buys in one click. Do not point this at your Shop page: packages are normally hidden from the catalog, so a customer sent there finds nothing to buy.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
											</p>
										</div>
									</div>
									<p class="desc" style="margin:12px 0 0">
										<?php esc_html_e( 'Customers see their balance and history under My Account → “My Try-On Credits”.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
									</p>
								</div>
							<?php endif; ?>
						</section>

						<div class="tv-actionbar">
							<span class="tv-hint"><?php esc_html_e( 'Changes to Niche modules, Display, Standalone page and Customer credits are saved together.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
							<?php submit_button( __( 'Save settings', 'mirrolo-virtual-try-on-for-woocommerce' ), 'primary', 'submit', false ); ?>
						</div>
					</form>

					<!-- ============ TAB: CREDITS & BILLING ============ -->
					<section class="tv-panel" data-panel="billing" role="tabpanel">
						<div class="tv-panel__head">
							<h2><?php esc_html_e( 'Credits & billing', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
								<?php if ( $active ) : ?>
									<span class="tv-badge <?php echo $byok_active ? 'ok' : 'info'; ?>"><?php echo $byok_active ? esc_html__( 'Using your fal.ai key', 'mirrolo-virtual-try-on-for-woocommerce' ) : esc_html__( 'Using TryVue credits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
								<?php endif; ?>
							</h2>
							<p><?php esc_html_e( 'Your subscription covers the plugin, updates and support. Generations run on TryVue credits or your own fal.ai key (BYOK).', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
						</div>

						<?php if ( ! $active ) : ?>
							<div class="tv-card">
								<div class="tv-lock-note">
									<span class="ico"><?php echo wp_kses( self::plug_icon(), self::svg_allowed_html() );?></span>
									<p><?php esc_html_e( 'Activate the plugin (License tab) to see your credit balance and billing options.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
									<a href="<?php echo esc_url( $this->portal_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the TryVue portal ↗', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a></p>
								</div>
							</div>
						<?php else : ?>
							<div class="tv-card">
								<div class="tv-key-line">
									<span><strong><?php esc_html_e( 'Credits balance', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></strong></span>
									<code><?php echo esc_html( (string) ( $status['credits'] ?? 0 ) ); ?></code>
									<span>·</span>
									<span><strong><?php esc_html_e( 'Billing mode', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></strong></span>
									<code><?php echo $byok_active ? esc_html__( 'Your own fal.ai key', 'mirrolo-virtual-try-on-for-woocommerce' ) : esc_html__( 'TryVue credits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></code>
								</div>

								<?php if ( $byok_allowed ) : ?>
									<p class="description"><?php esc_html_e( 'BYOK is available on your plan. Add and manage your fal.ai key securely in the portal — the key is encrypted on our servers and never stored in WordPress.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
								<?php else : ?>
									<p class="description"><?php esc_html_e( 'BYOK (using your own fal.ai key) is not included in your current package. Upgrade in the portal to unlock it — the plan cards show which ones include it.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
								<?php endif; ?>

								<p style="display:flex;gap:8px;flex-wrap:wrap;margin:14px 0 0">
									<a class="button button-primary" href="<?php echo esc_url( $this->portal_url( 'credits' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Buy credits ↗', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
									<?php if ( $byok_allowed ) : ?>
										<a class="button" href="<?php echo esc_url( $this->portal_url( 'byok' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Manage my fal.ai key ↗', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
									<?php else : ?>
										<a class="button" href="<?php echo esc_url( $this->portal_url( 'plans' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Upgrade plan ↗', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
									<?php endif; ?>
									<a class="button" href="<?php echo esc_url( $this->portal_url( 'plans' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View plans ↗', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
								</p>
							</div>
						<?php endif; ?>
					</section>

				</div><!-- /.tv-panels -->
			</div><!-- /.tv-shell -->

		</div>
		<?php
	}
}
