<?php
/**
 * Graceful service-pause notices.
 *
 * When the store's TryVue credit balance runs (almost) out, every AI feature
 * would start failing server-side with `insufficient_credits`. Instead of
 * letting shoppers hit raw errors mid-experience, the plugin switches every
 * touchpoint into a polished "We'll be right back" state:
 *
 *   - CUSTOMER-FACING (no mention of credits/billing — the store never looks
 *     broke or broken): the try-on button, the standalone landing page and the
 *     AI chat launcher render a friendly, on-brand maintenance card.
 *   - ADMIN-FACING (honest + actionable): the AI Product Studio and global
 *     wp-admin notices explain that credits ran out and link straight to the
 *     TryVue portal to top up — service resumes instantly after.
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_Service_Notice {

	/** Portal credits page (top-up packs). `#credits` is the real route — the
	 *  portal has no `#billing` page, so the old link silently landed on the
	 *  dashboard instead of the packs the notice was pointing at. */
	const PORTAL_BILLING = 'https://app.tryvue.io/portal/#credits';

	/** Portal BYOK page — where the owner pastes their fal.ai key. */
	const PORTAL_BYOK = 'https://app.tryvue.io/portal/#byok';

	/** Where a shop owner creates a fal.ai key in the first place. */
	const FAL_KEYS = 'https://fal.ai/dashboard/keys';

	/** fal.ai billing dashboard (BYOK owners top up their own wallet there). */
	const FAL_BILLING = 'https://fal.ai/dashboard/billing';

	/** Accent colors from settings (fall back to brand purple). */
	private static function accents( TryVue $plugin ): array {
		return array(
			(string) $plugin->get_setting( 'accent_color', '#7c3aed' ),
			(string) $plugin->get_setting( 'accent_color_2', '#a855f7' ),
		);
	}

	/** Shared sparkle icon (inline SVG, inherits currentColor). */
	private static function sparkle( int $size = 22 ): string {
		return sprintf(
			'<svg width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.9 5.8H20l-4.9 3.6 1.9 5.8-5-3.6-5 3.6 1.9-5.8L4 8.8h6.1z"/></svg>',
			$size
		);
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  CUSTOMER-FACING (storefront) — calm, on-brand, zero jargon
	 * ─────────────────────────────────────────────────────────────────── */

	/**
	 * Inline maintenance card shown IN PLACE of the try-on button / studio
	 * embed. Deliberately warm and small — reads like a scheduled tune-up,
	 * never like an outage or a billing problem.
	 *
	 * Echoes directly, fully escaped: the only markup that is not a literal is
	 * the sparkle icon, which goes through a tight wp_kses() allowlist.
	 *
	 * @param TryVue $plugin  Plugin instance.
	 * @param string $variant 'inline' (product page, compact) | 'panel' (landing page, larger).
	 */
	public static function render_frontend_panel( TryVue $plugin, string $variant = 'inline' ): void {
		self::enqueue_paused_assets( $plugin );

		$is_panel = ( 'panel' === $variant );
		$classes  = 'tryvue-paused-notice' . ( $is_panel ? ' tryvue-paused-notice--panel' : '' );
		?>
		<div class="<?php echo esc_attr( $classes ); ?>" role="status">
			<div class="tryvue-paused-notice__icon"><?php echo wp_kses( self::sparkle( $is_panel ? 34 : 20 ), self::svg_allowed_html() ); ?></div>
			<div class="tryvue-paused-notice__title"><?php esc_html_e( 'We’ll be right back', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></div>
			<div class="tryvue-paused-notice__text"><?php esc_html_e( 'This experience is getting a quick tune-up to serve you even better. Please check back in a little while — thank you for your patience!', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></div>
		</div>
		<?php
	}

	/**
	 * Self-contained maintenance CHAT LAUNCHER — replaces the real AI chat
	 * widget while paused. Same familiar floating bubble; tapping it opens a
	 * friendly "be right back" card instead of a broken chat. No REST calls, so
	 * it can never error.
	 */
	public static function render_chat_launcher( TryVue $plugin ): void {
		self::enqueue_paused_assets( $plugin, true );

		$position = (string) $plugin->get_setting( 'chat_position', 'right' );
		$side     = ( 'left' === $position ) ? 'left' : 'right';
		?>
		<div id="tryvue-chat-paused" data-side="<?php echo esc_attr( $side ); ?>">
			<div id="tryvue-chat-paused-card" hidden>
				<div class="tvp-card__icon"><?php echo wp_kses( self::sparkle( 28 ), self::svg_allowed_html() ); ?></div>
				<div class="tvp-card__title"><?php esc_html_e( 'We’ll be right back', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></div>
				<div class="tvp-card__text">
					<?php esc_html_e( 'Our shopping assistant is getting a quick tune-up. Please check back in a little while — we can’t wait to help you again!', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>
				</div>
			</div>
			<button type="button" id="tryvue-chat-paused-btn" aria-expanded="false"
				aria-controls="tryvue-chat-paused-card"
				aria-label="<?php esc_attr_e( 'Assistant temporarily unavailable', 'mirrolo-virtual-try-on-for-woocommerce' ); ?>">
				<?php echo wp_kses( self::sparkle( 24 ), self::svg_allowed_html() ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * Register + enqueue the storefront pause stylesheet (and, for the chat
	 * launcher, its toggle script).
	 *
	 * Called from the renderers rather than from `wp_enqueue_scripts`, because
	 * whether a page shows a paused touchpoint at all is only known once the
	 * template runs — a product page decides inside the WooCommerce loop, and
	 * the assistant decides in the footer. wp_enqueue_style() is safe that late
	 * for a stylesheet, and the script is registered with `in_footer` so it is
	 * printed by wp_footer() either way. Both calls are idempotent, so several
	 * touchpoints on one page still ship exactly one copy.
	 *
	 * @param TryVue $plugin      Plugin instance (accent colours).
	 * @param bool   $with_script Also enqueue the launcher toggle.
	 */
	public static function enqueue_paused_assets( TryVue $plugin, bool $with_script = false ): void {
		if ( ! wp_style_is( 'tryvue-paused', 'enqueued' ) ) {
			wp_enqueue_style(
				'tryvue-paused',
				TRYVUE_URL . 'assets/css/tryvue-paused.css',
				array(),
				TRYVUE_VERSION
			);

			list( $accent, $accent2 ) = self::accents( $plugin );
			wp_add_inline_style(
				'tryvue-paused',
				sprintf(
					'.tryvue-paused-notice,#tryvue-chat-paused{--tvp-accent:%1$s;--tvp-accent-2:%2$s;}',
					sanitize_hex_color( $accent ) ?: '#7c3aed',
					sanitize_hex_color( $accent2 ) ?: '#a855f7'
				)
			);
		}

		if ( $with_script && ! wp_script_is( 'tryvue-paused', 'enqueued' ) ) {
			wp_enqueue_script(
				'tryvue-paused',
				TRYVUE_URL . 'assets/js/tryvue-paused.js',
				array(),
				TRYVUE_VERSION,
				true
			);
		}
	}

	/**
	 * wp_kses allowlist for the sparkle icon. Kept next to sparkle() so the
	 * markup and the filter that lets it through can never drift apart.
	 */
	private static function svg_allowed_html(): array {
		return array(
			'svg'  => array(
				'width'            => true,
				'height'           => true,
				'viewbox'          => true,
				'fill'             => true,
				'stroke'           => true,
				'stroke-width'     => true,
				'stroke-linecap'   => true,
				'stroke-linejoin'  => true,
				'aria-hidden'      => true,
				'class'            => true,
			),
			'path' => array(
				'd'    => true,
				'fill' => true,
			),
		);
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  ADMIN-FACING — honest, actionable, one-click fix
	 * ─────────────────────────────────────────────────────────────────── */

	/**
	 * FIRST-RUN CHOICE — "how do you want to power the AI?".
	 *
	 * Shown the moment the plugin is connected and the store has no key and no
	 * credits. Two honest paths, BYOK first because it costs the owner nothing
	 * through us and is what makes a free package genuinely usable:
	 *
	 *   1. Your own fal.ai key — usage billed by fal.ai, directly, at their
	 *      prices. Nothing to buy from TryVue.
	 *   2. TryVue credits — no external account, buy a pack and go.
	 *
	 * Rendered with the admin panel's own CSS tokens (--tv-*) so it follows the
	 * light/dark theme the owner picked instead of fighting it.
	 *
	 * @param TryVue $plugin Plugin instance.
	 */
	public static function render_setup_card( TryVue $plugin ): void {
		self::enqueue_admin_notice_assets( $plugin );
		$byok_allowed = $plugin->license->byok_allowed();
		?>
		<div class="tryvue-setup-card">
			<div class="tryvue-setup-card__head">
				<div class="tryvue-setup-card__icon"><?php echo wp_kses( self::sparkle( 22 ), self::svg_allowed_html() ); ?></div>
				<div>
					<h2 class="tryvue-setup-card__title"><?php esc_html_e( 'One last step: choose how your AI generations are paid for', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></h2>
					<p class="tryvue-setup-card__lede"><?php esc_html_e( 'Your plugin is connected and every setting below is yours to configure. AI images are generated on fal.ai, so a generation has to be paid for somehow — pick whichever suits you. Nothing on your storefront changes until you do; shoppers simply do not see the AI features yet.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
				</div>
			</div>

			<div class="tryvue-setup-card__options">
				<?php if ( $byok_allowed ) : ?>
					<div class="tryvue-setup-card__option tryvue-setup-card__option--recommended">
						<div class="tryvue-setup-card__option-head">
							<b class="tryvue-setup-card__option-name"><?php esc_html_e( 'Use your own fal.ai key', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></b>
							<span class="tryvue-setup-card__badge"><?php esc_html_e( 'Recommended', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
						</div>
						<p><?php esc_html_e( 'Generations bill straight to your own fal.ai account, at fal.ai’s prices. You buy nothing from us — not now, not later.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
						<ol class="tryvue-setup-card__steps">
							<li><?php esc_html_e( 'Create a free fal.ai account and add credit there.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></li>
							<li><?php esc_html_e( 'Copy an API key from fal.ai → Dashboard → Keys.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></li>
							<li><?php esc_html_e( 'Paste it in your TryVue portal — it is encrypted on our servers and never stored in WordPress.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></li>
						</ol>
						<a href="<?php echo esc_url( self::PORTAL_BYOK ); ?>" target="_blank" rel="noopener" class="button button-primary"><?php esc_html_e( 'Connect my fal.ai key', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
					</div>
				<?php endif; ?>

				<div class="tryvue-setup-card__option">
					<b class="tryvue-setup-card__option-name"><?php esc_html_e( 'Buy TryVue credits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></b>
					<p><?php esc_html_e( 'No external account to set up. One credit is one generation, and top-ups never expire.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
					<ol class="tryvue-setup-card__steps">
						<li><?php esc_html_e( 'Pick a credit pack in your TryVue portal.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></li>
						<li><?php esc_html_e( 'Your store resumes within a minute of the purchase.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></li>
					</ol>
					<a href="<?php echo esc_url( self::PORTAL_BILLING ); ?>" target="_blank" rel="noopener" class="button"><?php esc_html_e( 'Buy credits', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
				</div>
			</div>

			<p class="tryvue-setup-card__foot"><?php esc_html_e( 'You can switch between the two at any time in your TryVue portal — your key can be removed, and credits you bought never expire.', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Full-panel replacement for admin SPAs (AI Product Studio) while paused.
	 * Explains WHY and offers the one-click fix. Three flavours:
	 *   - nothing funded yet → the first-run "choose how to pay" card;
	 *   - platform credits ran out → top up at the TryVue portal;
	 *   - BYOK: the owner's OWN fal.ai wallet ran out → top up at fal.ai
	 *     Billing (service resumes automatically on the next generation).
	 *
	 * @param TryVue $plugin       Plugin instance.
	 * @param string $feature_name Name of the paused feature, for the heading.
	 */
	public static function render_admin_panel( TryVue $plugin, string $feature_name ): void {
		self::enqueue_admin_notice_assets( $plugin );

		// Nothing has run out YET — the owner simply has not chosen how to pay
		// for generations. Offer the choice instead of a top-up button for a
		// balance that was never funded.
		if ( $plugin->license->needs_power_setup() ) {
			echo '<div class="tryvue-setup-panel">';
			self::render_setup_card( $plugin );
			echo '</div>';
			return;
		}

		$byok = $plugin->license->byok_exhausted();

		if ( $byok ) {
			/* translators: %s = feature name. */
			$heading = sprintf( __( '%s is paused — your fal.ai balance ran out', 'mirrolo-virtual-try-on-for-woocommerce' ), $feature_name );
			$line_1  = __( 'You are using your own fal.ai API key (BYOK), and fal.ai rejected the last generation because your fal.ai account balance is exhausted.', 'mirrolo-virtual-try-on-for-woocommerce' );
			$line_2  = __( 'Don’t worry — your shoppers see a friendly “We’ll be right back” notice instead of errors, and nothing is lost. Top up your fal.ai balance and everything resumes automatically on the next generation. You can also switch back to TryVue platform credits in your portal at any time.', 'mirrolo-virtual-try-on-for-woocommerce' );
			$cta_url = self::FAL_BILLING;
			$cta     = __( 'Top up your fal.ai balance', 'mirrolo-virtual-try-on-for-woocommerce' );
			$foot    = __( 'The pause lifts automatically once fal.ai accepts a generation again, or instantly after re-validating your key in the TryVue portal.', 'mirrolo-virtual-try-on-for-woocommerce' );
		} else {
			/* translators: %s = feature name. */
			$heading = sprintf( __( '%s is paused — you’re out of credits', 'mirrolo-virtual-try-on-for-woocommerce' ), $feature_name );
			/* translators: %d = credits remaining. */
			$line_1  = sprintf( __( 'Your TryVue credit balance is down to %d, so AI generations can’t run right now.', 'mirrolo-virtual-try-on-for-woocommerce' ), max( 0, (int) $plugin->license->credits_remaining() ) );
			$line_2  = __( 'Don’t worry — your shoppers see a friendly “We’ll be right back” notice instead of errors, and nothing is lost. Top up your credits and everything resumes instantly.', 'mirrolo-virtual-try-on-for-woocommerce' );
			$cta_url = self::PORTAL_BILLING;
			$cta     = __( 'Top up credits — resume instantly', 'mirrolo-virtual-try-on-for-woocommerce' );
			$foot    = __( 'Balances refresh automatically within a minute of your top-up.', 'mirrolo-virtual-try-on-for-woocommerce' );
		}
		?>
		<div class="tryvue-paused-admin">
			<div class="tryvue-paused-admin__icon"><?php echo wp_kses( self::sparkle( 30 ), self::svg_allowed_html() ); ?></div>
			<h2 class="tryvue-paused-admin__title"><?php echo esc_html( $heading ); ?></h2>
			<p class="tryvue-paused-admin__text"><?php echo esc_html( $line_1 ); ?></p>
			<p class="tryvue-paused-admin__text tryvue-paused-admin__text--last"><?php echo esc_html( $line_2 ); ?></p>
			<a href="<?php echo esc_url( $cta_url ); ?>" target="_blank" rel="noopener" class="button button-primary button-hero"><?php echo esc_html( $cta ); ?></a>
			<p class="tryvue-paused-admin__foot"><?php echo esc_html( $foot ); ?></p>
		</div>
		<?php
	}

	/**
	 * Stylesheet for the two admin-facing cards above. Idempotent, and safe to
	 * call from a renderer: both cards are drawn inside an admin page body, so
	 * `admin_print_footer_scripts` still has the late style to print.
	 *
	 * @param TryVue $plugin Plugin instance (accent colours).
	 */
	public static function enqueue_admin_notice_assets( TryVue $plugin ): void {
		if ( wp_style_is( 'tryvue-admin-notice', 'enqueued' ) ) {
			return;
		}

		wp_enqueue_style(
			'tryvue-admin-notice',
			TRYVUE_URL . 'assets/css/tryvue-admin-notice.css',
			array(),
			TRYVUE_VERSION
		);

		list( $accent, $accent2 ) = self::accents( $plugin );
		wp_add_inline_style(
			'tryvue-admin-notice',
			sprintf(
				'.tryvue-setup-card,.tryvue-paused-admin{--tvn-accent:%1$s;--tvn-accent-2:%2$s;}',
				sanitize_hex_color( $accent ) ?: '#7c3aed',
				sanitize_hex_color( $accent2 ) ?: '#a855f7'
			)
		);
	}

	/**
	 * Are we on the TryVue settings screen (the `tryvue` top-level menu page)?
	 *
	 * `get_current_screen()` is unavailable early in some requests, so the query
	 * arg is the fallback — both are checked rather than trusting either alone.
	 */
	private static function is_tryvue_screen(): bool {
		if ( function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
			if ( $screen && 'toplevel_page_tryvue' === $screen->id ) {
				return true;
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check, no state changes.
		return isset( $_GET['page'] ) && 'tryvue' === sanitize_key( wp_unslash( $_GET['page'] ) );
	}

	/**
	 * Which admin screens may carry a TryVue notice.
	 *
	 * A store owner spends most of their day in wp-admin doing things that have
	 * nothing to do with this plugin, and a plugin that follows them into the
	 * post editor and the media library to talk about its own billing is
	 * hijacking the dashboard, not informing anyone. So the notices are confined
	 * to the places where the message is actually actionable: the Dashboard, the
	 * Plugins list, WooCommerce's own screens and TryVue's own pages. Everywhere
	 * else the plugin stays quiet — the message is still waiting on the screens
	 * that matter, and none of it is time-critical enough to justify more.
	 */
	private static function notices_allowed_here(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		if ( ! $screen ) {
			return false;
		}

		$id = (string) $screen->id;

		if ( in_array( $id, array( 'dashboard', 'plugins', 'plugins-network', 'update-core' ), true ) ) {
			return true;
		}
		// TryVue's own pages, and WooCommerce's (products, orders, settings).
		if ( false !== strpos( $id, 'tryvue' ) || false !== strpos( $id, 'woocommerce' ) ) {
			return true;
		}
		return in_array( (string) $screen->post_type, array( 'product', 'shop_order' ), true );
	}

	/**
	 * Global wp-admin notices, for `manage_woocommerce` users, on the screens
	 * notices_allowed_here() permits:
	 *   - SETUP: info-level, dismissible for 30 days.
	 *   - PAUSED (≤ pause threshold): error-level — customers are currently
	 *     seeing the maintenance state, so this one is not snoozable.
	 *   - LOW (≤ 20): warning-level, snoozable for 3 days so it nudges without
	 *     nagging.
	 */
	public static function admin_notices( TryVue $plugin ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( ! self::notices_allowed_here() ) {
			return;
		}

		// Handle the "remind me later" snooze for the low-credit warning.
		if ( isset( $_GET['tryvue_snooze_credits'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'tryvue_snooze_credits' ) ) {
			set_transient( 'tryvue_credits_notice_snooze', 1, 3 * DAY_IN_SECONDS );
		}

		// "Not now" on the first-run setup notice. The plugin sits idle rather
		// than nagging: the same message stays available in full on the TryVue
		// screen, which is where someone ready to act would go anyway.
		if ( isset( $_GET['tryvue_dismiss_setup'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'tryvue_dismiss_setup' ) ) {
			set_transient( 'tryvue_setup_notice_snooze', 1, 30 * DAY_IN_SECONDS );
		}

		// "I topped up — check again now" → force a live heartbeat immediately.
		if ( isset( $_GET['tryvue_force_refresh'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'tryvue_force_refresh' ) ) {
			delete_transient( 'tryvue_paused_recheck' );
			$plugin->license->heartbeat();
		}

		$credits = (int) $plugin->license->credits_remaining();
		$portal  = self::PORTAL_BILLING;
		$refresh = wp_nonce_url( add_query_arg( 'tryvue_force_refresh', 1 ), 'tryvue_force_refresh' );

		// FIRST RUN — no key, no credits: this is a setup step, not an outage.
		// Telling a fresh store "your credits have run out" would be false and
		// would read as "this plugin is not really free".
		//
		// The whole branch returns, on EVERY screen. Skipping only the printing
		// and falling through would land such a store on the "your credits have
		// run out" alert below — the exact sentence this state exists to avoid.
		// On the TryVue screen we stay silent because the page already renders
		// the full version of this message, with both options and their steps,
		// at the top of the screen.
		if ( $plugin->license->needs_power_setup() ) {
			if ( self::is_tryvue_screen() || get_transient( 'tryvue_setup_notice_snooze' ) ) {
				return;
			}
			$byok_allowed = $plugin->license->byok_allowed();
			$dismiss      = wp_nonce_url( add_query_arg( 'tryvue_dismiss_setup', 1 ), 'tryvue_dismiss_setup' );
			printf(
				'<div class="notice notice-info"><p><strong>%1$s</strong><br/>%2$s</p><p>%3$s<a class="button" href="%4$s" target="_blank" rel="noopener">%5$s</a> <a class="button" href="%6$s">%7$s</a> <a class="button-link" href="%8$s">%9$s</a></p></div>',
				esc_html__( 'Mirrolo: choose how your AI generations are paid for', 'mirrolo-virtual-try-on-for-woocommerce' ),
				$byok_allowed
					? esc_html__( 'Your plugin is connected. AI images are generated on fal.ai, so pick one: connect your own fal.ai key (you pay fal.ai directly, nothing to buy from us) or buy TryVue credits. Until then the AI features stay hidden from your shoppers — nothing on your storefront is broken.', 'mirrolo-virtual-try-on-for-woocommerce' )
					: esc_html__( 'Your plugin is connected. AI images are generated on fal.ai, so your store needs TryVue credits before the AI features appear to shoppers. Until then they stay hidden — nothing on your storefront is broken.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				$byok_allowed
					? sprintf(
						'<a class="button button-primary" href="%1$s" target="_blank" rel="noopener">%2$s</a> ',
						esc_url( self::PORTAL_BYOK ),
						esc_html__( 'Connect my fal.ai key', 'mirrolo-virtual-try-on-for-woocommerce' )
					)
					: '',
				esc_url( self::PORTAL_BILLING ),
				$byok_allowed ? esc_html__( 'Buy credits instead', 'mirrolo-virtual-try-on-for-woocommerce' ) : esc_html__( 'Buy credits', 'mirrolo-virtual-try-on-for-woocommerce' ),
				esc_url( $refresh ),
				esc_html__( 'Done — check again', 'mirrolo-virtual-try-on-for-woocommerce' ),
				esc_url( $dismiss ),
				esc_html__( 'Not now', 'mirrolo-virtual-try-on-for-woocommerce' )
			);
			return;
		}

		if ( $plugin->license->service_paused() ) {
			if ( $plugin->license->byok_exhausted() ) {
				// BYOK flavour: the owner's OWN fal.ai wallet ran dry — point at
				// fal.ai Billing, not the TryVue portal.
				printf(
					'<div class="notice notice-error"><p><strong>%1$s</strong><br/>%2$s</p><p><a class="button button-primary" href="%3$s" target="_blank" rel="noopener">%4$s</a> <a class="button" href="%5$s" target="_blank" rel="noopener">%6$s</a> <a class="button" href="%7$s">%8$s</a></p></div>',
					esc_html__( 'Mirrolo: AI features are paused on your storefront — your fal.ai balance is exhausted.', 'mirrolo-virtual-try-on-for-woocommerce' ),
					esc_html__( 'You are using your own fal.ai API key (BYOK) and fal.ai rejected the last generation for insufficient funds. Your customers currently see a friendly “We’ll be right back” notice instead of errors. Top up your fal.ai balance and everything resumes automatically — or switch back to TryVue credits in your portal.', 'mirrolo-virtual-try-on-for-woocommerce' ),
					esc_url( self::FAL_BILLING ),
					esc_html__( 'Top up fal.ai balance', 'mirrolo-virtual-try-on-for-woocommerce' ),
					esc_url( 'https://app.tryvue.io/portal/' ),
					esc_html__( 'Manage BYOK in portal', 'mirrolo-virtual-try-on-for-woocommerce' ),
					esc_url( $refresh ),
					esc_html__( 'I topped up — check again', 'mirrolo-virtual-try-on-for-woocommerce' )
				);
				return;
			}
			// Offer BOTH ways out, not just the one that costs money here: a
			// store that keeps running dry is usually better off on its own
			// fal.ai key, and hiding that option would be self-serving.
			printf(
				'<div class="notice notice-error"><p><strong>%1$s</strong><br/>%2$s</p><p><a class="button button-primary" href="%3$s" target="_blank" rel="noopener">%4$s</a> %5$s<a class="button" href="%6$s">%7$s</a></p></div>',
				esc_html__( 'Mirrolo: AI features are paused on your storefront — your credits have run out.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				esc_html__( 'Your customers currently see a friendly “We’ll be right back” notice instead of the Virtual Try-On and AI Assistant. Top up your credits and everything resumes instantly — no errors were shown to shoppers.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				esc_url( $portal ),
				esc_html__( 'Top up credits now', 'mirrolo-virtual-try-on-for-woocommerce' ),
				$plugin->license->byok_allowed()
					? sprintf(
						'<a class="button" href="%1$s" target="_blank" rel="noopener">%2$s</a> ',
						esc_url( self::PORTAL_BYOK ),
						esc_html__( 'Use my own fal.ai key instead', 'mirrolo-virtual-try-on-for-woocommerce' )
					)
					: '',
				esc_url( $refresh ),
				esc_html__( 'I topped up — check again', 'mirrolo-virtual-try-on-for-woocommerce' )
			);
			return;
		}

		// While BYOK is active with a funded wallet, platform credits are not
		// being consumed — a low TryVue balance is irrelevant noise. Skip it.
		$byok = $plugin->license->get_byok();
		if ( ! empty( $byok['active'] ) ) {
			return;
		}

		if ( $plugin->license->credits_low() && ! get_transient( 'tryvue_credits_notice_snooze' ) ) {
			$snooze = wp_nonce_url( add_query_arg( 'tryvue_snooze_credits', 1 ), 'tryvue_snooze_credits' );
			printf(
				'<div class="notice notice-warning"><p><strong>%1$s</strong><br/>%2$s</p><p><a class="button button-primary" href="%3$s" target="_blank" rel="noopener">%4$s</a> <a class="button" href="%5$s">%6$s</a></p></div>',
				esc_html( sprintf( /* translators: %d = credits remaining. */ __( 'Mirrolo: only %d credits left on your account.', 'mirrolo-virtual-try-on-for-woocommerce' ), max( 0, $credits ) ) ),
				esc_html__( 'When credits run out, the AI features your customers use (Virtual Try-On, AI Shopping Assistant, AI Product Studio) will gracefully pause until you top up. Add credits now to avoid any interruption.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				esc_url( $portal ),
				esc_html__( 'Top up credits', 'mirrolo-virtual-try-on-for-woocommerce' ),
				esc_url( $snooze ),
				esc_html__( 'Remind me in 3 days', 'mirrolo-virtual-try-on-for-woocommerce' )
			);
		}
	}
}