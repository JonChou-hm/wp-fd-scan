<?php
/**
 * The plugin's menu in WordPress admin: connect the store, run audits, disconnect.
 *
 * @package Webnotics_CRO_Audit_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen and its form handlers.
 */
class Auditra_Cro_Admin {

	const PAGE          = 'auditra-cro-audit';
	const PAGE_RUN      = 'auditra-cro-audit-run';
	const PAGE_BILLING  = 'auditra-cro-audit-billing';
	const PAGE_SETTINGS = 'auditra-cro-audit-settings';
	const CAPABILITY    = 'manage_woocommerce';
	// User meta: this user's answer to the review question.
	const REVIEW_META   = 'auditra_cro_review';
	const REVIEW_PAUSE  = 14 * DAY_IN_SECONDS;

	/**
	 * Admin page hook of each screen: audits (Overview), run, billing, settings.
	 *
	 * @var string[]
	 */
	private static $hooks = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_auditra_cro_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_auditra_cro_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AUDITRA_CRO_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * The plugin's menu.
	 */
	public static function menu() {
		$render = array( __CLASS__, 'render' );
		// A menu of its own, just below WooCommerce and its Products, Analytics and Marketing menus.
		self::$hooks['audits'] = add_menu_page( __( 'Webnotics CRO Audit for WooCommerce', 'webnotics-cro-audit-for-woocommerce' ), __( 'CRO Audit', 'webnotics-cro-audit-for-woocommerce' ), self::CAPABILITY, self::PAGE, $render, 'dashicons-search', 58.6 );
		// Overview (past audits, reports), Run Audit (the audit in progress or a new one),
		// Billing (everything about paying), Settings (connection, checks, help).
		add_submenu_page( self::PAGE, __( 'Overview', 'webnotics-cro-audit-for-woocommerce' ), __( 'Overview', 'webnotics-cro-audit-for-woocommerce' ), self::CAPABILITY, self::PAGE, $render );
		self::$hooks['run']      = add_submenu_page( self::PAGE, __( 'Run Audit', 'webnotics-cro-audit-for-woocommerce' ), __( 'Run Audit', 'webnotics-cro-audit-for-woocommerce' ), self::CAPABILITY, self::PAGE_RUN, $render );
		self::$hooks['billing']  = add_submenu_page( self::PAGE, __( 'Billing', 'webnotics-cro-audit-for-woocommerce' ), __( 'Billing', 'webnotics-cro-audit-for-woocommerce' ), self::CAPABILITY, self::PAGE_BILLING, $render );
		self::$hooks['settings'] = add_submenu_page( self::PAGE, __( 'Settings', 'webnotics-cro-audit-for-woocommerce' ), __( 'Settings', 'webnotics-cro-audit-for-woocommerce' ), self::CAPABILITY, self::PAGE_SETTINGS, $render );
	}

	/**
	 * Which screen of the plugin is open: audits, run, billing or settings.
	 *
	 * @return string
	 */
	private static function current_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$name   = $screen ? array_search( $screen->id, self::$hooks, true ) : false;
		return is_string( $name ) ? $name : 'audits';
	}

	/**
	 * Styles on the plugin's screen. The script only once connected.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function assets( $hook ) {
		if ( ! in_array( $hook, self::$hooks, true ) ) {
			return;
		}
		$url = plugin_dir_url( AUDITRA_CRO_FILE );
		wp_enqueue_style( 'auditra-cro-admin', $url . 'assets/admin.css', array(), AUDITRA_CRO_VERSION );
		if ( Auditra_Cro_Api::is_connected() ) {
			wp_enqueue_script( 'auditra-cro-admin', $url . 'assets/admin.js', array( 'wp-api-fetch', 'wp-i18n' ), AUDITRA_CRO_VERSION, true );
			wp_set_script_translations( 'auditra-cro-admin', 'webnotics-cro-audit-for-woocommerce' );
		}
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::screen_url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'webnotics-cro-audit-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/**
	 * URL of the plugin's screen.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * URL of one screen of the plugin.
	 *
	 * @param string $screen audits, run, billing or settings.
	 * @return string
	 */
	public static function screen_url( $screen ) {
		$pages = array(
			'run'      => self::PAGE_RUN,
			'billing'  => self::PAGE_BILLING,
			'settings' => self::PAGE_SETTINGS,
		);
		return add_query_arg( 'page', isset( $pages[ $screen ] ) ? $pages[ $screen ] : self::PAGE, admin_url( 'admin.php' ) );
	}

	/**
	 * What this site needs before it can be connected and audited, checked live.
	 * Each item: state (ok, warn or fail), text, an optional settings link, and why (true on a
	 * failing check that the plugin's questions and answers explain).
	 *
	 * @return array[]
	 */
	public static function checks() {
		$home   = wp_parse_url( Auditra_Cro_Api::site_url() );
		$https  = ! empty( $home['scheme'] ) && 'https' === $home['scheme'];
		$root   = empty( $home['path'] ) || '/' === $home['path'];
		$pretty = '' !== (string) get_option( 'permalink_structure' );
		$soon   = 'yes' === get_option( 'woocommerce_coming_soon' );

		return array(
			array(
				'state' => $https ? 'ok' : 'fail',
				'text'  => $https
					? __( 'Your site uses https.', 'webnotics-cro-audit-for-woocommerce' )
					: __( 'Your site must use https before it can be connected.', 'webnotics-cro-audit-for-woocommerce' ),
				'why'   => ! $https,
			),
			array(
				'state' => $root ? 'ok' : 'fail',
				'text'  => $root
					? __( 'WordPress runs at the root of your domain.', 'webnotics-cro-audit-for-woocommerce' )
					: __( 'WordPress must run at the root of your domain (not in a sub folder) to be connected.', 'webnotics-cro-audit-for-woocommerce' ),
				'why'   => ! $root,
			),
			array(
				'state' => $pretty ? 'ok' : 'fail',
				'text'  => $pretty
					? __( 'Pretty permalinks are on, so the service can confirm this site.', 'webnotics-cro-audit-for-woocommerce' )
					: __( 'Turn on pretty permalinks (Settings, Permalinks, any option except Plain) so the service can confirm this site.', 'webnotics-cro-audit-for-woocommerce' ),
				'link'  => $pretty ? '' : admin_url( 'options-permalink.php' ),
				'label' => __( 'Open Permalinks', 'webnotics-cro-audit-for-woocommerce' ),
				'why'   => ! $pretty,
			),
			array(
				'state' => defined( 'WC_VERSION' ) ? 'ok' : 'fail',
				'text'  => defined( 'WC_VERSION' )
					/* translators: %s: WooCommerce version */
					? sprintf( __( 'WooCommerce %s is active.', 'webnotics-cro-audit-for-woocommerce' ), WC_VERSION )
					: __( 'Activate WooCommerce first.', 'webnotics-cro-audit-for-woocommerce' ),
			),
			array(
				'state' => $soon ? 'warn' : 'ok',
				'text'  => $soon
					? __( 'Your store is in Coming soon mode. Shoppers and the scanner only see the coming soon page, so audits stop. Set Site visibility to Live before you run an audit.', 'webnotics-cro-audit-for-woocommerce' )
					: __( 'Your store is live, so the scanner sees what shoppers see.', 'webnotics-cro-audit-for-woocommerce' ),
				'link'  => $soon ? admin_url( 'admin.php?page=wc-settings&tab=site-visibility' ) : '',
				'label' => __( 'Open Site visibility', 'webnotics-cro-audit-for-woocommerce' ),
			),
		);
	}

	/**
	 * Why this site cannot connect yet, or an empty string.
	 *
	 * @return string
	 */
	public static function blocker() {
		foreach ( self::checks() as $check ) {
			if ( 'fail' === $check['state'] ) {
				return $check['text'];
			}
		}
		return '';
	}

	/**
	 * Where this user stands with the review question: when a finished report was first
	 * opened (seen), how often Later was pressed (later), hidden until (until), answered (done).
	 *
	 * @return array
	 */
	public static function review_state() {
		$saved = get_user_meta( get_current_user_id(), self::REVIEW_META, true );
		$saved = is_array( $saved ) ? $saved : array();
		return array(
			'seen'  => isset( $saved['seen'] ) ? (int) $saved['seen'] : 0,
			'later' => isset( $saved['later'] ) ? (int) $saved['later'] : 0,
			'until' => isset( $saved['until'] ) ? (int) $saved['until'] : 0,
			'done'  => ! empty( $saved['done'] ),
		);
	}

	/**
	 * A finished report was opened by this user. Only the first time is kept.
	 */
	public static function review_seen() {
		$state = self::review_state();
		if ( ! $state['seen'] ) {
			$state['seen'] = time();
			update_user_meta( get_current_user_id(), self::REVIEW_META, $state );
		}
	}

	/**
	 * This user's answer. Later hides the question for 14 days, and a second Later for good.
	 * Write a review and Do not show again hide it for good.
	 *
	 * @param string $answer review, later or never.
	 */
	public static function review_answer( $answer ) {
		$state = self::review_state();
		if ( 'later' === $answer ) {
			++$state['later'];
			$state['until'] = time() + self::REVIEW_PAUSE;
		}
		if ( 'later' !== $answer || $state['later'] > 1 ) {
			$state['done'] = true;
		}
		update_user_meta( get_current_user_id(), self::REVIEW_META, $state );
	}

	/**
	 * Whether to ask this user for a review now: after a finished report was opened on an
	 * earlier screen load, and not while the question is answered or put off.
	 *
	 * @return bool
	 */
	public static function review_due() {
		$state = self::review_state();
		return $state['seen'] > 0 && ! $state['done'] && time() >= $state['until'];
	}

	/**
	 * The review question. The same box for everyone, on the plugin's own screens only.
	 */
	private static function render_review() {
		?>
		<div class="auditra-cro-review auditra-cro-noprint" role="region" aria-label="<?php esc_attr_e( 'Review this plugin', 'webnotics-cro-audit-for-woocommerce' ); ?>">
			<p><?php esc_html_e( 'Was this report useful? A review on WordPress.org helps other store owners find the plugin.', 'webnotics-cro-audit-for-woocommerce' ); ?></p>
			<div class="auditra-cro-review-actions">
				<a class="button button-primary" href="<?php echo esc_url( AUDITRA_CRO_REVIEW_URL ); ?>" target="_blank" rel="noopener" data-auditra-cro-review="review"><?php esc_html_e( 'Write a review', 'webnotics-cro-audit-for-woocommerce' ); ?></a>
				<button type="button" class="button" data-auditra-cro-review="later"><?php esc_html_e( 'Later', 'webnotics-cro-audit-for-woocommerce' ); ?></button>
				<button type="button" class="button-link" data-auditra-cro-review="never"><?php esc_html_e( 'Do not show again', 'webnotics-cro-audit-for-woocommerce' ); ?></button>
			</div>
		</div>
		<?php
	}

	/**
	 * Connect button handler. On success the screen opens straight on a new audit.
	 */
	public static function handle_connect() {
		self::guard( 'auditra_cro_connect' );
		$blocker = self::blocker();
		if ( '' !== $blocker ) {
			self::back( 'error', $blocker );
		}
		$res = Auditra_Cro_Api::connect();
		if ( is_wp_error( $res ) ) {
			self::back( 'error', $res->get_error_message() );
		}
		self::back( 'success', __( 'Your store is connected. Your pages are being listed so you can choose what to scan.', 'webnotics-cro-audit-for-woocommerce' ), 'start', 'run' );
	}

	/**
	 * Disconnect button handler.
	 */
	public static function handle_disconnect() {
		self::guard( 'auditra_cro_disconnect' );
		$res = Auditra_Cro_Api::disconnect();
		if ( is_wp_error( $res ) ) {
			self::back( 'error', __( 'Disconnect did not finish, so this site is still connected and nothing was deleted.', 'webnotics-cro-audit-for-woocommerce' ) . ' ' . $res->get_error_message(), '', 'settings' );
		}
		self::back( 'success', __( 'Disconnected. The service deleted the data it held for this site.', 'webnotics-cro-audit-for-woocommerce' ), '', 'settings' );
	}

	/**
	 * Capability and nonce check for a form post.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'webnotics-cro-audit-for-woocommerce' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Redirects back to the screen with a one time notice for this user.
	 *
	 * @param string $type     success or error.
	 * @param string $message  Text to show.
	 * @param string $fragment Screen to open, for example start.
	 * @param string $screen   Page to go back to: audits, run, billing or settings.
	 */
	private static function back( $type, $message, $fragment = '', $screen = 'audits' ) {
		set_transient( 'auditra_cro_notice_' . get_current_user_id(), array( $type, $message ), 60 );
		wp_safe_redirect( self::screen_url( $screen ) . ( '' !== $fragment ? '#' . $fragment : '' ) );
		exit;
	}

	/**
	 * Links to the service's legal pages, for use inside translated sentences.
	 *
	 * @return array Allowed tags for wp_kses.
	 */
	private static function link_tags() {
		return array(
			'a' => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		);
	}

	/**
	 * The screen.
	 */
	public static function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$notice_key = 'auditra_cro_notice_' . get_current_user_id();
		$notice     = get_transient( $notice_key );
		delete_transient( $notice_key );
		$connected = Auditra_Cro_Api::is_connected();
		$status    = $connected ? Auditra_Cro_Api::status() : null;
		// A 401 above forgets the key, so read it again.
		$connected = Auditra_Cro_Api::is_connected();
		?>
		<div class="wrap auditra-cro">
			<header class="auditra-cro-brand">
				<span class="auditra-cro-logo" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><circle cx="10.5" cy="10.5" r="6.5"/><path d="M20 20l-4.6-4.6"/><path d="M7.8 10.8l1.9 1.9 3.4-3.6"/></svg>
				</span>
				<div class="auditra-cro-brand-text">
					<h1 class="auditra-cro-title"><?php esc_html_e( 'Webnotics CRO Audit', 'webnotics-cro-audit-for-woocommerce' ); ?> <span class="auditra-cro-ver"><?php echo esc_html( 'v' . AUDITRA_CRO_VERSION ); ?></span></h1>
					<p class="auditra-cro-tagline"><?php esc_html_e( 'AI conversion audit of your WooCommerce store', 'webnotics-cro-audit-for-woocommerce' ); ?></p>
				</div>
				<div class="auditra-cro-pills">
					<?php if ( defined( 'WC_VERSION' ) ) : ?>
						<span class="auditra-cro-pill is-ok">
							<?php
							/* translators: %s: WooCommerce version */
							echo esc_html( sprintf( __( 'WooCommerce %s', 'webnotics-cro-audit-for-woocommerce' ), WC_VERSION ) );
							?>
						</span>
					<?php else : ?>
						<span class="auditra-cro-pill is-bad"><?php esc_html_e( 'WooCommerce not active', 'webnotics-cro-audit-for-woocommerce' ); ?></span>
					<?php endif; ?>
					<?php if ( ! $connected ) : ?>
						<span class="auditra-cro-pill is-warn"><?php esc_html_e( 'Not connected', 'webnotics-cro-audit-for-woocommerce' ); ?></span>
					<?php endif; ?>
				</div>
			</header>
			<hr class="wp-header-end" />

			<?php if ( is_array( $notice ) && 2 === count( $notice ) ) : ?>
				<div class="notice notice-<?php echo 'success' === $notice[0] ? 'success' : 'error'; ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
			<?php endif; ?>

			<?php
			// The buttons of the review question need the script, which only loads while connected.
			if ( $connected && self::review_due() ) {
				self::render_review();
			}
			$screen = self::current_screen();
			if ( ! $connected ) {
				self::render_connect();
			} elseif ( 'settings' === $screen ) {
				self::render_setup( $status );
			} else {
				self::render_connected( $screen );
			}
			?>

			<footer class="auditra-cro-footer">
				<span>
					<?php
					/* translators: %s: plugin version */
					echo esc_html( sprintf( __( 'Webnotics CRO Audit for WooCommerce %s by Webnotics Pvt LTD', 'webnotics-cro-audit-for-woocommerce' ), AUDITRA_CRO_VERSION ) );
					?>
				</span>
				<a href="<?php echo esc_url( AUDITRA_CRO_TERMS_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Terms', 'webnotics-cro-audit-for-woocommerce' ); ?></a>
				<a href="<?php echo esc_url( AUDITRA_CRO_PRIVACY_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy', 'webnotics-cro-audit-for-woocommerce' ); ?></a>
				<a href="<?php echo esc_url( 'mailto:' . AUDITRA_CRO_SUPPORT_EMAIL ); ?>"><?php esc_html_e( 'Support', 'webnotics-cro-audit-for-woocommerce' ); ?></a>
				<span class="auditra-cro-footer-note"><?php esc_html_e( 'Webnotics CRO Audit connects to an external audit service operated by Webnotics Pvt LTD, called Auditra.', 'webnotics-cro-audit-for-woocommerce' ); ?></span>
			</footer>
		</div>
		<?php
	}

	/**
	 * Not connected yet: what the plugin does, the live checks, and the Connect button.
	 */
	private static function render_connect() {
		$checks  = self::checks();
		$blocker = self::blocker();
		?>
		<section class="auditra-cro-hero">
			<div class="auditra-cro-hero-main">
				<p class="auditra-cro-eyebrow"><?php esc_html_e( 'AI conversion audit for WooCommerce', 'webnotics-cro-audit-for-woocommerce' ); ?></p>
				<h2 class="auditra-cro-headline"><?php esc_html_e( 'Find what stops shoppers from buying', 'webnotics-cro-audit-for-woocommerce' ); ?></h2>
				<p class="auditra-cro-lead"><?php esc_html_e( 'Webnotics CRO Audit opens the pages you choose on desktop and mobile, the way a shopper sees them. An AI model then marks what may stop people from buying, with the evidence and a clear fix for each finding.', 'webnotics-cro-audit-for-woocommerce' ); ?></p>

				<div class="auditra-cro-activate">
					<div class="auditra-cro-activate-head">
						<span><?php esc_html_e( 'Store to audit', 'webnotics-cro-audit-for-woocommerce' ); ?></span>
						<?php if ( '' === $blocker ) : ?>
							<span class="auditra-cro-pill is-ok"><?php esc_html_e( 'Ready to connect', 'webnotics-cro-audit-for-woocommerce' ); ?></span>
						<?php else : ?>
							<span class="auditra-cro-pill is-bad"><?php esc_html_e( 'Cannot connect yet', 'webnotics-cro-audit-for-woocommerce' ); ?></span>
						<?php endif; ?>
					</div>
					<div class="auditra-cro-url">
						<svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
						<code><?php echo esc_html( Auditra_Cro_Api::site_url() ); ?></code>
					</div>
					<?php if ( untrailingslashit( AUDITRA_CRO_API_BASE ) !== AUDITRA_CRO_DEFAULT_API_BASE ) : ?>
						<p class="auditra-cro-testsetup">
							<?php
							/* translators: %s: address of the Webnotics CRO Audit service */
							echo esc_html( sprintf( __( 'Test setup: this site connects to the Webnotics CRO Audit service at %s, not the live service.', 'webnotics-cro-audit-for-woocommerce' ), AUDITRA_CRO_API_BASE ) );
							?>
						</p>
					<?php endif; ?>
					<p class="auditra-cro-scope"><?php esc_html_e( 'Only this site can be scanned. Checkout, account and admin pages are never opened, and no orders are placed.', 'webnotics-cro-audit-for-woocommerce' ); ?></p>

					<?php if ( '' !== $blocker ) : ?>
						<div class="notice notice-warning inline"><p><?php echo esc_html( $blocker ); ?></p></div>
					<?php else : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="auditra_cro_connect" />
							<?php wp_nonce_field( 'auditra_cro_connect' ); ?>
							<button type="submit" class="auditra-cro-cta">
								<span><?php esc_html_e( 'Connect store and start an audit', 'webnotics-cro-audit-for-woocommerce' ); ?></span>
								<svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
							</button>
						</form>
					<?php endif; ?>

					<ul class="auditra-cro-ticks">
						<li><?php esc_html_e( 'Home page audit free in your first month', 'webnotics-cro-audit-for-woocommerce' ); ?></li>
						<li><?php esc_html_e( 'Desktop and mobile screenshots', 'webnotics-cro-audit-for-woocommerce' ); ?></li>
						<li><?php esc_html_e( 'A clear fix for every finding', 'webnotics-cro-audit-for-woocommerce' ); ?></li>
					</ul>
					<p class="auditra-cro-legal">
						<?php
						printf(
							wp_kses(
								/* translators: 1: terms URL, 2: privacy URL */
								__( 'Connecting sends this site\'s address to the Webnotics CRO Audit service. By connecting you agree to the <a href="%1$s" target="_blank" rel="noopener">terms</a> and <a href="%2$s" target="_blank" rel="noopener">privacy policy</a>.', 'webnotics-cro-audit-for-woocommerce' ),
								self::link_tags()
							),
							esc_url( AUDITRA_CRO_TERMS_URL ),
							esc_url( AUDITRA_CRO_PRIVACY_URL )
						);
						?>
					</p>
				</div>
			</div>

			<div class="auditra-cro-hero-side">
				<figure class="auditra-cro-sample">
					<div class="auditra-cro-sample-bar">
						<span class="auditra-cro-dots" aria-hidden="true"><i></i><i></i><i></i></span>
						<span><?php esc_html_e( 'What a report looks like', 'webnotics-cro-audit-for-woocommerce' ); ?></span>
						<span class="auditra-cro-tag"><?php esc_html_e( 'Example', 'webnotics-cro-audit-for-woocommerce' ); ?></span>
					</div>
					<div class="auditra-cro-sample-shot" aria-hidden="true">
						<div class="sk-nav"><i></i><i></i><i></i><i></i></div>
						<div class="sk-hero">
							<i class="sk-line w70"></i><i class="sk-line w45"></i>
							<span class="sk-mark m1"><b>1</b></span>
						</div>
						<div class="sk-row">
							<i></i><i></i><i></i>
							<span class="sk-mark m2"><b>2</b></span>
						</div>
					</div>
					<ol class="auditra-cro-sample-list">
						<li>
							<span class="auditra-cro-n">1</span>
							<div>
								<strong><?php esc_html_e( 'The hero has no clear call to action', 'webnotics-cro-audit-for-woocommerce' ); ?></strong>
								<span class="auditra-cro-badges"><span class="auditra-cro-badge i-high"><?php esc_html_e( 'Impact: High', 'webnotics-cro-audit-for-woocommerce' ); ?></span> <span class="auditra-cro-badge"><?php esc_html_e( 'Effort: Low', 'webnotics-cro-audit-for-woocommerce' ); ?></span></span>
								<p><?php esc_html_e( 'Fix: Add a Shop now button under the headline that links to your shop page.', 'webnotics-cro-audit-for-woocommerce' ); ?></p>
							</div>
						</li>
						<li>
							<span class="auditra-cro-n">2</span>
							<div>
								<strong><?php esc_html_e( 'No reviews or trust signals near the products', 'webnotics-cro-audit-for-woocommerce' ); ?></strong>
								<span class="auditra-cro-badges"><span class="auditra-cro-badge i-medium"><?php esc_html_e( 'Impact: Medium', 'webnotics-cro-audit-for-woocommerce' ); ?></span> <span class="auditra-cro-badge"><?php esc_html_e( 'Effort: Low', 'webnotics-cro-audit-for-woocommerce' ); ?></span></span>
								<p><?php esc_html_e( 'Fix: Show star ratings on product cards and a free returns note.', 'webnotics-cro-audit-for-woocommerce' ); ?></p>
							</div>
						</li>
					</ol>
					<figcaption class="auditra-cro-sample-note"><?php esc_html_e( 'An example of the format. Your report lists what the audit finds on your own pages, with numbered marks on each screenshot.', 'webnotics-cro-audit-for-woocommerce' ); ?></figcaption>
				</figure>
			</div>
		</section>

		<section class="auditra-cro-features" aria-label="<?php esc_attr_e( 'How the audit works', 'webnotics-cro-audit-for-woocommerce' ); ?>">
			<div class="auditra-cro-feature">
				<span class="auditra-cro-ficon" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3M8 12h8"/></svg></span>
				<div>
					<h3><?php esc_html_e( 'AI review of each page', 'webnotics-cro-audit-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'An AI model reads the screenshots and the page content, then lists issues by impact and effort, each with a fix.', 'webnotics-cro-audit-for-woocommerce' ); ?></p>
				</div>
			</div>
			<div class="auditra-cro-feature">
				<span class="auditra-cro-ficon" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><rect x="2" y="4" width="14" height="10" rx="1.5"/><path d="M6 18h6M9 14v4"/><rect x="17.5" y="8" width="4.5" height="10" rx="1"/></svg></span>
				<div>
					<h3><?php esc_html_e( 'Desktop and mobile', 'webnotics-cro-audit-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'Every page is captured at 1280 px desktop and 390 px mobile width. Pages that share a template are scanned once.', 'webnotics-cro-audit-for-woocommerce' ); ?></p>
				</div>
			</div>
			<div class="auditra-cro-feature">
				<span class="auditra-cro-ficon" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M12 3l7 3v5c0 4.5-3 8.5-7 10-4-1.5-7-5.5-7-10V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg></span>
				<div>
					<h3><?php esc_html_e( 'A polite, read only visitor', 'webnotics-cro-audit-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'The scanner names itself in its user agent, follows your robots.txt and only opens the public pages you choose.', 'webnotics-cro-audit-for-woocommerce' ); ?></p>
				</div>
			</div>
		</section>

		<div class="auditra-cro-split">
			<section class="auditra-cro-panel">
				<h2><?php esc_html_e( 'Before you connect', 'webnotics-cro-audit-for-woocommerce' ); ?></h2>
				<?php self::render_checks( $checks ); ?>
			</section>
			<?php self::render_help(); ?>
		</div>
		<?php
	}

	/**
	 * The live checks as a list.
	 *
	 * @param array[] $checks From checks().
	 */
	private static function render_checks( $checks ) {
		?>
				<ul class="auditra-cro-checks">
			<?php foreach ( $checks as $check ) : ?>
				<li class="is-<?php echo esc_attr( $check['state'] ); ?>">
					<span class="screen-reader-text">
						<?php
						if ( 'ok' === $check['state'] ) {
							esc_html_e( 'Done:', 'webnotics-cro-audit-for-woocommerce' );
						} elseif ( 'warn' === $check['state'] ) {
							esc_html_e( 'Check:', 'webnotics-cro-audit-for-woocommerce' );
						} else {
							esc_html_e( 'Needed:', 'webnotics-cro-audit-for-woocommerce' );
						}
						?>
					</span>
					<span><?php echo esc_html( $check['text'] ); ?>
						<?php if ( ! empty( $check['link'] ) ) : ?>
							<a href="<?php echo esc_url( $check['link'] ); ?>"><?php echo esc_html( $check['label'] ); ?></a>
						<?php endif; ?>
						<?php if ( ! empty( $check['why'] ) ) : ?>
							<a href="<?php echo esc_url( AUDITRA_CRO_FAQ_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Why is this needed?', 'webnotics-cro-audit-for-woocommerce' ); ?></a>
						<?php endif; ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="auditra-cro-env">
			<?php
			/* translators: 1: WordPress version, 2: PHP version */
			echo esc_html( sprintf( __( 'WordPress %1$s, PHP %2$s', 'webnotics-cro-audit-for-woocommerce' ), get_bloginfo( 'version' ), PHP_VERSION ) );
			?>
		</p>
		<?php
	}

	/**
	 * Support address and data links.
	 */
	private static function render_help() {
		?>
			<section class="auditra-cro-panel">
			<h2><?php esc_html_e( 'Need help?', 'webnotics-cro-audit-for-woocommerce' ); ?></h2>
			<p>
				<?php
				/* translators: %s: support email address */
				echo esc_html( sprintf( __( 'Questions about connecting, billing or a report? Email %s with your store\'s domain. We reply within one business day.', 'webnotics-cro-audit-for-woocommerce' ), AUDITRA_CRO_SUPPORT_EMAIL ) );
				?>
			</p>
			<p class="auditra-cro-links">
				<a class="button" href="<?php echo esc_url( 'mailto:' . AUDITRA_CRO_SUPPORT_EMAIL ); ?>"><?php esc_html_e( 'Email support', 'webnotics-cro-audit-for-woocommerce' ); ?></a>
				<a class="button" href="<?php echo esc_url( AUDITRA_CRO_PRIVACY_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'What data is sent', 'webnotics-cro-audit-for-woocommerce' ); ?></a>
			</p>
		</section>
		<?php
	}

	/**
	 * Settings: the connection, the store checks, how an audit works, and help.
	 *
	 * @param array|WP_Error|null $status Plan and credits from the service.
	 */
	private static function render_setup( $status ) {
		?>
		<div class="auditra-cro-rhead">
			<div>
				<h2><?php esc_html_e( 'Settings', 'webnotics-cro-audit-for-woocommerce' ); ?></h2>
				<p class="auditra-cro-muted"><?php esc_html_e( 'The connection to the service, what your store needs for good scans, and where to get help.', 'webnotics-cro-audit-for-woocommerce' ); ?></p>
			</div>
		</div>
		<?php if ( untrailingslashit( AUDITRA_CRO_API_BASE ) !== AUDITRA_CRO_DEFAULT_API_BASE ) : ?>
			<p class="auditra-cro-testsetup">
				<?php
				/* translators: %s: address of the Webnotics CRO Audit service */
				echo esc_html( sprintf( __( 'Test setup: this site connects to the Webnotics CRO Audit service at %s, not the live service.', 'webnotics-cro-audit-for-woocommerce' ), AUDITRA_CRO_API_BASE ) );
				?>
			</p>
		<?php endif; ?>
		<div class="auditra-cro-split auditra-cro-setup">
			<div>
				<?php self::render_connection_card( $status ); ?>
				<section class="auditra-cro-panel">
					<h2><?php esc_html_e( 'Store checks', 'webnotics-cro-audit-for-woocommerce' ); ?></h2>
					<?php self::render_checks( self::checks() ); ?>
				</section>
			</div>
			<div>
				<section class="auditra-cro-panel">
					<h2><?php esc_html_e( 'How an audit works', 'webnotics-cro-audit-for-woocommerce' ); ?></h2>
					<ol class="auditra-cro-howto">
						<li><strong><?php esc_html_e( 'List pages.', 'webnotics-cro-audit-for-woocommerce' ); ?></strong> <?php esc_html_e( 'The service reads your sitemaps and menus and lists your pages. Checkout and account pages are left out.', 'webnotics-cro-audit-for-woocommerce' ); ?></li>
						<li><strong><?php esc_html_e( 'Choose pages.', 'webnotics-cro-audit-for-woocommerce' ); ?></strong> <?php esc_html_e( 'You pick what to scan. Pages that share a template are scanned once.', 'webnotics-cro-audit-for-woocommerce' ); ?></li>
						<li><strong><?php esc_html_e( 'Scan.', 'webnotics-cro-audit-for-woocommerce' ); ?></strong> <?php esc_html_e( 'Each page is captured at 1280 px desktop and 390 px mobile width and reviewed by an AI model. Each scanned page uses one plan page or credit.', 'webnotics-cro-audit-for-woocommerce' ); ?></li>
						<li><strong><?php esc_html_e( 'Read the report.', 'webnotics-cro-audit-for-woocommerce' ); ?></strong> <?php esc_html_e( 'Findings by impact and effort, with numbered marks on the screenshots and a fix for each.', 'webnotics-cro-audit-for-woocommerce' ); ?></li>
					</ol>
					<p><a class="button button-primary" href="<?php echo esc_url( self::screen_url( 'run' ) ); ?>"><?php esc_html_e( 'Run an audit', 'webnotics-cro-audit-for-woocommerce' ); ?></a></p>
				</section>
				<?php self::render_help(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Connected: the audit, run or billing app. The connection lives on Settings only.
	 *
	 * @param string $screen audits, run or billing.
	 */
	private static function render_connected( $screen ) {
		// The Billing form lists countries by name, from WooCommerce's own list, so nobody types a code.
		$countries = array();
		$base      = '';
		if ( 'billing' === $screen && function_exists( 'WC' ) && WC()->countries ) {
			$countries = array_map( 'wp_specialchars_decode', WC()->countries->get_countries() );
			$base      = WC()->countries->get_base_country();
		}
		// Once a finished report was opened, the script has no need to say so again.
		$review = self::review_state();
		?>
		<div id="auditra-cro-app"
			data-screen="<?php echo esc_attr( $screen ); ?>"
			data-countries="<?php echo esc_attr( wp_json_encode( $countries ) ); ?>"
			data-base-country="<?php echo esc_attr( $base ); ?>"
			data-audits-url="<?php echo esc_url( self::screen_url( 'audits' ) ); ?>"
			data-run-url="<?php echo esc_url( self::screen_url( 'run' ) ); ?>"
			data-billing-url="<?php echo esc_url( self::screen_url( 'billing' ) ); ?>"
			data-site="<?php echo esc_url( Auditra_Cro_Api::site_url() ); ?>"
			data-fix="<?php echo esc_url( AUDITRA_CRO_FIX_URL ); ?>"
			data-review-seen="<?php echo esc_attr( $review['seen'] ? '1' : '0' ); ?>"
			data-help="<?php echo esc_url( AUDITRA_CRO_API_BASE . '/support' ); ?>"
			data-privacy="<?php echo esc_url( AUDITRA_CRO_PRIVACY_URL ); ?>"
			data-support="<?php echo esc_url( 'mailto:' . AUDITRA_CRO_SUPPORT_EMAIL ); ?>"><noscript><p><?php esc_html_e( 'Turn on JavaScript to run audits.', 'webnotics-cro-audit-for-woocommerce' ); ?></p></noscript></div>
		<?php
	}

	/**
	 * The connection: site, plan, credits, and the Disconnect step.
	 *
	 * @param array|WP_Error|null $status Plan and credits from the service.
	 */
	private static function render_connection_card( $status ) {
		?>
		<section class="auditra-cro-panel auditra-cro-connection">
			<h2><?php esc_html_e( 'Connection', 'webnotics-cro-audit-for-woocommerce' ); ?></h2>
			<?php if ( is_wp_error( $status ) ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( $status->get_error_message() ); ?></p></div>
			<?php elseif ( is_array( $status ) ) : ?>
				<dl class="auditra-cro-facts">
					<div><dt><?php esc_html_e( 'Site', 'webnotics-cro-audit-for-woocommerce' ); ?></dt><dd><?php echo esc_html( isset( $status['site'] ) ? (string) $status['site'] : '' ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Plan', 'webnotics-cro-audit-for-woocommerce' ); ?></dt><dd><?php echo esc_html( isset( $status['plan'] ) ? (string) $status['plan'] : '' ); ?> <a class="auditra-cro-plan-link" href="<?php echo esc_url( self::screen_url( 'billing' ) ); ?>"><?php esc_html_e( 'Plans and credits', 'webnotics-cro-audit-for-woocommerce' ); ?></a></dd></div>
					<div><dt><?php esc_html_e( 'Credits', 'webnotics-cro-audit-for-woocommerce' ); ?></dt><dd><?php echo esc_html( isset( $status['credits'] ) ? (string) (int) $status['credits'] : '0' ); ?></dd></div>
					<?php if ( ! empty( $status['connectedAt'] ) && false !== strtotime( (string) $status['connectedAt'] ) ) : ?>
						<div><dt><?php esc_html_e( 'Connected since', 'webnotics-cro-audit-for-woocommerce' ); ?></dt><dd><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( (string) $status['connectedAt'] ) ) ); ?></dd></div>
					<?php endif; ?>
				</dl>
			<?php endif; ?>
			<details class="auditra-cro-danger">
				<summary class="button"><?php esc_html_e( 'Disconnect and delete data', 'webnotics-cro-audit-for-woocommerce' ); ?></summary>
				<div class="auditra-cro-danger-body" role="group" aria-label="<?php esc_attr_e( 'Confirm disconnect', 'webnotics-cro-audit-for-woocommerce' ); ?>">
					<p><strong><?php esc_html_e( 'Disconnect this store?', 'webnotics-cro-audit-for-woocommerce' ); ?></strong></p>
					<p><?php esc_html_e( 'The service deletes everything it holds for this site: audits, screenshots, plan, credits and billing details. GST invoices are kept, because tax law requires it.', 'webnotics-cro-audit-for-woocommerce' ); ?></p>
					<?php if ( is_array( $status ) && ! empty( $status['subscription'] ) ) : ?>
						<p class="auditra-cro-danger-warn">
							<?php
							/* translators: %s: plan name */
							echo esc_html( sprintf( __( 'Your %s subscription is cancelled now. The current month is not refunded.', 'webnotics-cro-audit-for-woocommerce' ), isset( $status['plan'] ) ? (string) $status['plan'] : '' ) );
							?>
						</p>
					<?php endif; ?>
					<?php if ( is_array( $status ) && ! empty( $status['credits'] ) ) : ?>
						<p class="auditra-cro-danger-warn">
							<?php
							/* translators: %d: number of page credits */
							echo esc_html( sprintf( _n( 'Your %d unused page credit is lost.', 'Your %d unused page credits are lost.', (int) $status['credits'], 'webnotics-cro-audit-for-woocommerce' ), (int) $status['credits'] ) );
							?>
						</p>
					<?php endif; ?>
					<p><?php esc_html_e( 'Only want to remove the plugin? Just delete it under Plugins: your account, plan and credits stay, and you can connect again later.', 'webnotics-cro-audit-for-woocommerce' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="auditra_cro_disconnect" />
						<?php wp_nonce_field( 'auditra_cro_disconnect' ); ?>
						<button type="submit" class="button auditra-cro-btn-danger"><?php esc_html_e( 'Yes, disconnect and delete', 'webnotics-cro-audit-for-woocommerce' ); ?></button>
						<button type="button" class="button-link" data-auditra-cro-close><?php esc_html_e( 'Cancel', 'webnotics-cro-audit-for-woocommerce' ); ?></button>
					</form>
				</div>
			</details>
		</section>
		<?php
	}
}
