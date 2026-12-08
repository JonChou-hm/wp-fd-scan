<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings → HTchat. Every action checks manage_options and a nonce; the connect
 * callback is protected by a per-user one-time state value instead.
 */
class HTchat_Admin {
	const SLUG = 'htchat';
	const CAP  = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'legacy_redirect' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'activation_redirect' ) );
		add_action( 'wp_ajax_htchat_login', array( __CLASS__, 'ajax_login' ) );
		add_action( 'wp_ajax_htchat_test', array( __CLASS__, 'ajax_test' ) );
		add_action( 'admin_init', array( __CLASS__, 'dispatch_post' ), 5 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( HTCHAT_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	public static function menu() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><path fill="black" fill-rule="evenodd" d="M14 12h36a6 6 0 0 1 6 6v22a6 6 0 0 1-6 6H29l-12 9v-9h-3a6 6 0 0 1-6-6V18a6 6 0 0 1 6-6zm7 10v14h5v-5h6v5h5V22h-5v5h-6v-5zm19 0v4h3v10h5V26h3v-4z"/></svg>';
		add_menu_page( __( 'HTchat', 'htsend-live-chat' ), __( 'HTchat', 'htsend-live-chat' ), self::CAP, self::SLUG, array( __CLASS__, 'render' ), 'data:image/svg+xml;base64,' . base64_encode( $svg ), 65 );
	}

	/** Old Settings → HTchat links keep working: send them to the new top-level page. */
	public static function legacy_redirect() {
		global $pagenow;
		if ( 'options-general.php' === $pagenow && isset( $_GET['page'] ) && self::SLUG === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			unset( $args['page'] );
			wp_safe_redirect( self::page_url( array_map( 'sanitize_text_field', (array) $args ) ) );
			exit;
		}
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'htsend-live-chat' ) . '</a>' );
		return $links;
	}

	public static function activation_redirect() {
		if ( get_transient( 'htchat_activation_redirect' ) ) {
			delete_transient( 'htchat_activation_redirect' );
			if ( current_user_can( self::CAP ) && ! isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				wp_safe_redirect( self::page_url() );
				exit;
			}
		}
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'htchat-admin', HTCHAT_URL . 'assets/admin.css', array(), HTCHAT_VERSION );
		wp_enqueue_script( 'htchat-admin', HTCHAT_URL . 'assets/admin.js', array(), HTCHAT_VERSION, true );
		wp_localize_script(
			'htchat-admin',
			'htchatAdmin',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'testNonce' => wp_create_nonce( 'htchat_test' ),
				'i18n'      => array(
					'signingIn'  => __( 'Signing in…', 'htsend-live-chat' ),
					'connected'  => __( 'Connected! Loading…', 'htsend-live-chat' ),
					'testing'    => __( 'Testing…', 'htsend-live-chat' ),
					'unexpected' => __( 'WordPress returned an unexpected page instead of a test result. A security or caching plugin may be blocking admin-ajax.php.', 'htsend-live-chat' ),
					'reachOk'    => __( 'Your website can reach HTchat.', 'htsend-live-chat' ),
					'reachBad'   => __( 'A problem was found. See details below.', 'htsend-live-chat' ),
					'failed'     => __( 'The test could not run. Check your internet connection and reload the page.', 'htsend-live-chat' ),
				),
			)
		);
	}

	private static function guard( $action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to manage HTchat.', 'htsend-live-chat' ), 403 );
		}
		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'htchat_' . $action ) ) {
			// Never show WordPress's "link expired" wall; reload the page with fresh forms instead.
			self::back( __( 'The page was open for a while, so it was refreshed. Please try again.', 'htsend-live-chat' ), 'warning' );
		}
	}

	private static function back( $notice, $type = 'success' ) {
		wp_safe_redirect( self::page_url( array( 'htchat_notice' => rawurlencode( $notice ), 'htchat_type' => $type ) ) );
		exit;
	}

	/**
	 * Forms post to the HTchat page itself (not admin-post.php), so security,
	 * login-hiding and caching plugins can never show the "link expired" wall.
	 */
	public static function dispatch_post() {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) || ! isset( $_GET['page'] ) || self::SLUG !== $_GET['page'] || empty( $_POST['htchat_action'] ) ) {
			return;
		}
		$a = sanitize_key( wp_unslash( $_POST['htchat_action'] ) );
		// phpcs:enable
		$map = array( 'htchat_disconnect' => 'action_disconnect', 'htchat_verify' => 'action_verify', 'htchat_save' => 'action_save', 'htchat_login' => 'action_login' );
		if ( isset( $map[ $a ] ) ) {
			call_user_func( array( __CLASS__, $map[ $a ] ) );
			exit;
		}
	}

	/* ---------- actions ---------- */

	/** Saves the site token + widget key. Returns false if HTchat's reply is unusable. */
	private static function store_connection( $res ) {
		if ( empty( $res['ok'] ) || empty( $res['token'] ) || ! HTchat_Settings::is_valid_widget_key( isset( $res['widget_key'] ) ? $res['widget_key'] : '' ) ) {
			return false;
		}
		HTchat_Settings::set_token( (string) $res['token'] );
		HTchat_Settings::update(
			array(
				'mode'           => 'connected',
				'widget_key'     => (string) $res['widget_key'],
				'workspace_name' => sanitize_text_field( (string) $res['workspace_name'] ),
				'account_email'  => sanitize_email( (string) $res['account_email'] ),
				'connection_id'  => sanitize_text_field( (string) $res['connection_id'] ),
				'enabled'        => true,
				'last_verify_at' => 0,
				'last_verify_ok' => null,
				'last_verify'    => array(),
				'link_problem'   => '',
			)
		);
		delete_transient( 'htchat_status_cache' );
		HTchat_Cache::purge_all();
		// Report the install without making HTchat load this site while PHP waits (that loop could exhaust PHP workers).
		HTchat_API::verify( true );
		return true;
	}

	private static function connected_msg() {
		return __( 'Connected. HTchat is now live on your website. Manage everything from your HTchat dashboard.', 'htsend-live-chat' );
	}

	public static function action_disconnect() {
		self::guard( 'disconnect' );
		$res = HTchat_API::disconnect();
		HTchat_Settings::clear_connection();
		HTchat_Cache::purge_all();
		if ( empty( $res['ok'] ) && 401 !== (int) $res['status'] ) {
			self::back( __( 'HTchat disconnected on this site. HTchat could not be reached to revoke the link — you can revoke it under Settings → Installation in HTchat.', 'htsend-live-chat' ), 'warning' );
		}
		self::back( __( 'HTchat disconnected', 'htsend-live-chat' ) );
	}

	public static function action_verify() {
		self::guard( 'verify' );
		$s = HTchat_Settings::get();
		if ( 'connected' !== $s['mode'] ) {
			self::back( __( 'Connect HTchat before verifying.', 'htsend-live-chat' ), 'error' );
		}
		HTchat_Cache::purge_all();
		$res = HTchat_API::verify( $s['enabled'] );
		if ( 401 === (int) $res['status'] ) {
			// Keep the site connected; only an explicit Disconnect clears it.
			HTchat_Settings::update( array( 'link_problem' => 'unauthorized' ) );
			self::back( __( 'HTchat did not accept this website\'s connection. If you revoked it in HTchat, click Disconnect and connect again.', 'htsend-live-chat' ), 'error' );
		}
		HTchat_Settings::update( array( 'link_problem' => '' ) );
		$checks = isset( $res['checks'] ) && is_array( $res['checks'] ) ? $res['checks'] : array();
		$clean  = array();
		foreach ( $checks as $c ) {
			$clean[] = array(
				'label' => sanitize_text_field( isset( $c['label'] ) ? $c['label'] : '' ),
				'ok'    => ! empty( $c['ok'] ),
			);
		}
		if ( empty( $clean ) && ! empty( $res['error'] ) ) {
			$clean[] = array( 'label' => sanitize_text_field( $res['error'] ), 'ok' => false );
		}
		$ok = ! empty( $res['ok'] ) && ! empty( $res['installed'] );
		HTchat_Settings::update(
			array(
				'last_verify_at' => time(),
				'last_verify_ok' => $ok,
				'last_verify'    => $clean,
			)
		);
		self::back( $ok ? __( 'HTchat is installed and working', 'htsend-live-chat' ) : __( 'HTchat installation could not be verified', 'htsend-live-chat' ), $ok ? 'success' : 'error' );
	}

	public static function action_save() {
		self::guard( 'save' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$paths = isset( $_POST['exclude_paths'] ) ? sanitize_textarea_field( wp_unslash( $_POST['exclude_paths'] ) ) : '';
		HTchat_Settings::update(
			array(
				'enabled'       => ! empty( $_POST['enabled'] ),
				'exclude_paths' => $paths,
				'display_pages' => ( isset( $_POST['display_pages'] ) && 'home' === $_POST['display_pages'] ) ? 'home' : 'all',
				'hide_cart'     => ! empty( $_POST['hide_cart'] ),
				'hide_checkout' => ! empty( $_POST['hide_checkout'] ),
				'hide_account'  => ! empty( $_POST['hide_account'] ),
				'hide_funnels'  => ! empty( $_POST['hide_funnels'] ),
			)
		);
		// phpcs:enable
		HTchat_Cache::purge_all();
		self::back( __( 'Settings saved. Your website cache was cleared so visitors see the change right away.', 'htsend-live-chat' ) );
	}

	/** Reads + validates the sign-in fields, then asks HTchat (server-to-server). */
	private static function do_login() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by caller.
		$email = isset( $_POST['htchat_email'] ) ? sanitize_email( wp_unslash( $_POST['htchat_email'] ) ) : '';
		$pass  = isset( $_POST['htchat_password'] ) ? (string) wp_unslash( $_POST['htchat_password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		// phpcs:enable
		if ( ! is_email( $email ) || '' === $pass ) {
			return __( 'Enter your HTchat email and password.', 'htsend-live-chat' );
		}
		$res = HTchat_API::login( $email, $pass );
		if ( self::store_connection( $res ) ) {
			return true;
		}
		if ( ! empty( $res['error'] ) ) {
			return (string) $res['error'];
		}
		if ( empty( $res['status'] ) ) {
			return __( 'This website could not reach HTchat. Your host may block outgoing connections — please ask them to allow htchat.app.', 'htsend-live-chat' );
		}
		return __( 'HTchat could not sign you in.', 'htsend-live-chat' );
	}

	/** Instant sign-in (no page reload) — shows errors right under the button. */
	public static function ajax_login() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to manage HTchat.', 'htsend-live-chat' ) ), 403 );
		}
		if ( ! check_ajax_referer( 'htchat_login', '_wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The page was open for a while. Refresh it and sign in again.', 'htsend-live-chat' ), 'reload' => true ) );
		}
		$r = self::do_login();
		if ( true === $r ) {
			wp_send_json_success( array( 'redirect' => self::page_url( array( 'htchat_notice' => rawurlencode( self::connected_msg() ), 'htchat_type' => 'success' ) ) ) );
		}
		wp_send_json_error( array( 'message' => $r ) );
	}

	/** Fallback when JavaScript is off: classic form post. */
	public static function ajax_test() {
		if ( ! current_user_can( self::CAP ) || ! check_ajax_referer( 'htchat_test', '_wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Reload the page and try again.', 'htsend-live-chat' ) ) );
		}
		$checks = HTchat_API::diagnose();
		$ok     = true;
		foreach ( $checks as $c ) {
			$ok = $ok && ! empty( $c['ok'] );
		}
		wp_send_json_success( array( 'ok' => $ok, 'checks' => $checks ) );
	}

	private static function test_card() {
		?>
		<div class="htchat-card" id="htchat-test">
			<h2><?php esc_html_e( 'Connection test', 'htsend-live-chat' ); ?></h2>
			<p class="htchat-muted"><?php esc_html_e( 'Checks whether this website\'s server can reach HTchat, and explains any network or server problem.', 'htsend-live-chat' ); ?></p>
			<button type="button" class="button" id="htchat-test-btn"><?php esc_html_e( 'Run connection test', 'htsend-live-chat' ); ?></button>
			<div id="htchat-test-out" aria-live="polite"></div>
		</div>
		<?php
	}

	public static function action_login() {
		self::guard( 'login' );
		$r = self::do_login();
		if ( true === $r ) {
			self::back( self::connected_msg() );
		}
		self::back( $r, 'error' );
	}

	/* ---------- status refresh (detects revocation from HTchat) ---------- */

	private static function refresh_status() {
		$s = HTchat_Settings::get();
		if ( 'connected' !== $s['mode'] || get_transient( 'htchat_status_cache' ) ) {
			return;
		}
		$res = HTchat_API::status();
		set_transient( 'htchat_status_cache', 1, 5 * MINUTE_IN_SECONDS );
		// Background checks never disconnect the site; they only record a problem.
		if ( 401 === (int) $res['status'] ) {
			HTchat_Settings::update( array( 'link_problem' => 'unauthorized' ) );
			return;
		}
		if ( ! empty( $res['ok'] ) ) {
			HTchat_Settings::update( array( 'link_problem' => '' ) );
		}
		if ( ! empty( $res['ok'] ) && HTchat_Settings::is_valid_widget_key( isset( $res['widget_key'] ) ? $res['widget_key'] : '' ) ) {
			HTchat_Settings::update(
				array(
					'widget_key'     => (string) $res['widget_key'],
					'workspace_name' => sanitize_text_field( (string) $res['workspace_name'] ),
				)
			);
		}
	}

	/* ---------- view ---------- */

	private static function button( $action, $label, $class = 'button', $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( self::page_url() ) . '" style="display:inline"' . ( $confirm ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' : '' ) . '>';
		echo '<input type="hidden" name="htchat_action" value="htchat_' . esc_attr( $action ) . '">';
		wp_nonce_field( 'htchat_' . $action );
		echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form> ';
	}

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		self::refresh_status();
		$s         = HTchat_Settings::get();
		$connected = 'connected' === $s['mode'];
		if ( $connected && 'unauthorized' === $s['link_problem'] ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'HTchat could not confirm this website\'s connection. The chat widget keeps running. If you revoked this site in HTchat, click Disconnect and connect again.', 'htsend-live-chat' ) . '</p></div>';
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$notice = isset( $_GET['htchat_notice'] ) ? sanitize_text_field( wp_unslash( $_GET['htchat_notice'] ) ) : '';
		$ntype  = isset( $_GET['htchat_type'] ) ? sanitize_key( wp_unslash( $_GET['htchat_type'] ) ) : 'success';
		$how    = isset( $_GET['how'] );
		// phpcs:enable
		$dash = HTchat_API::app_url( '/conversations' );
		?>
		<div class="wrap htchat-wrap">
			<div class="htchat-head">
				<img src="<?php echo esc_url( HTCHAT_URL . 'assets/htchat-logo.png' ); ?>" alt="HTchat logo">
				<h1><?php esc_html_e( 'HTchat', 'htsend-live-chat' ); ?></h1>
			</div>
			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( in_array( $ntype, array( 'success', 'error', 'warning' ), true ) ? $ntype : 'info' ); ?> is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $connected ) : ?>
				<div class="htchat-login">
					<div class="htchat-login-form">
						<div class="htchat-login-brand"><img class="htchat-login-logo" src="<?php echo esc_url( HTCHAT_URL . 'assets/htchat-logo.png' ); ?>" alt="HTchat logo"><span>HTchat</span></div>
						<h2><?php esc_html_e( 'Sign in to HTchat', 'htsend-live-chat' ); ?></h2>
						<form id="htchat-login-form" method="post" action="<?php echo esc_url( self::page_url() ); ?>">
							<input type="hidden" name="htchat_action" value="htchat_login">
							<?php wp_nonce_field( 'htchat_login' ); ?>
							<input type="email" name="htchat_email" required autocomplete="email" placeholder="<?php esc_attr_e( 'Enter your email', 'htsend-live-chat' ); ?>">
							<a class="htchat-forgot" target="_blank" rel="noopener" href="<?php echo esc_url( HTchat_API::app_url( '/auth?mode=forgot' ) ); ?>"><?php esc_html_e( 'Forgot password?', 'htsend-live-chat' ); ?></a>
							<div class="htchat-pw"><input type="password" id="htchat-pw" name="htchat_password" required autocomplete="current-password" placeholder="<?php esc_attr_e( 'Your password', 'htsend-live-chat' ); ?>"><button type="button" id="htchat-pw-toggle" aria-label="<?php esc_attr_e( 'Show password', 'htsend-live-chat' ); ?>">&#128065;</button></div>
							<p id="htchat-login-msg" class="htchat-login-msg" role="alert" hidden></p>
							<button type="submit" id="htchat-signin" class="htchat-signin"><?php esc_html_e( 'Sign In', 'htsend-live-chat' ); ?> &rsaquo;</button>
						</form>
						<p class="htchat-muted"><?php esc_html_e( 'Do not have an account?', 'htsend-live-chat' ); ?> <a target="_blank" rel="noopener" href="<?php echo esc_url( HTchat_API::app_url( '/auth?mode=signup' ) ); ?>"><?php esc_html_e( 'Register', 'htsend-live-chat' ); ?></a></p>
					</div>
					<div class="htchat-login-side">
						<h3><?php esc_html_e( 'Live chat & AI support', 'htsend-live-chat' ); ?></h3>
						<ul>
							<li><?php esc_html_e( 'Shared team inbox', 'htsend-live-chat' ); ?></li>
							<li><?php esc_html_e( 'AI agent that answers from your knowledge', 'htsend-live-chat' ); ?></li>
							<li><?php esc_html_e( 'Live visitors and contacts', 'htsend-live-chat' ); ?></li>
							<li><?php esc_html_e( 'Conversations stay in HTchat, not WordPress', 'htsend-live-chat' ); ?></li>
						</ul>
						<p><?php esc_html_e( 'Your password is checked by HTchat once and never saved in WordPress.', 'htsend-live-chat' ); ?></p>
					</div>
				</div>
			<?php else : ?>
				<div class="htchat-card">
					<h2><?php esc_html_e( 'Connection', 'htsend-live-chat' ); ?></h2>
					<p class="htchat-status"><span class="htchat-dot ok"></span><?php esc_html_e( 'Connected', 'htsend-live-chat' ); ?></p>
					<table class="form-table" role="presentation">
						<tr><th><?php esc_html_e( 'HTchat account', 'htsend-live-chat' ); ?></th><td><?php echo esc_html( $s['account_email'] ? $s['account_email'] : '—' ); ?></td></tr>
						<tr><th><?php esc_html_e( 'HTchat business', 'htsend-live-chat' ); ?></th><td><?php echo esc_html( $s['workspace_name'] ); ?></td></tr>
						<tr><th><?php esc_html_e( 'WordPress site', 'htsend-live-chat' ); ?></th><td><code><?php echo esc_html( home_url( '/' ) ); ?></code></td></tr>
					</table>
					<?php self::button( 'disconnect', __( 'Disconnect HTchat', 'htsend-live-chat' ), 'button button-link-delete', __( 'Are you sure you want to disconnect this WordPress website from HTchat?', 'htsend-live-chat' ) ); ?>
				</div>
			<?php endif; ?>

			<?php if ( $connected ) : ?>
				<div class="htchat-card">
					<h2><?php esc_html_e( 'Chat widget', 'htsend-live-chat' ); ?></h2>
					<p class="htchat-status"><span class="htchat-dot ok"></span><?php esc_html_e( 'Live on every page of this website', 'htsend-live-chat' ); ?></p>
					<p class="htchat-muted"><?php esc_html_e( 'Colours, greeting, which pages show the chat, and all other settings are managed in your HTchat dashboard. Changes apply here automatically.', 'htsend-live-chat' ); ?></p>
					<p>
						<a class="button button-primary" target="_blank" rel="noopener" href="<?php echo esc_url( HTchat_API::app_url( '/settings/widget' ) ); ?>"><?php esc_html_e( 'Open widget settings in HTchat', 'htsend-live-chat' ); ?></a>
						<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( $dash ); ?>"><?php esc_html_e( 'Open HTchat inbox', 'htsend-live-chat' ); ?></a>
					</p>
				</div>
			<?php endif; ?>

			<?php self::test_card(); ?>

			<div class="htchat-card">
				<h2><?php esc_html_e( 'Support', 'htsend-live-chat' ); ?></h2>
				<p>
					<a target="_blank" rel="noopener" href="<?php echo esc_url( HTchat_API::app_url( '/install/wordpress' ) ); ?>"><?php esc_html_e( 'Documentation', 'htsend-live-chat' ); ?></a> ·
					<a target="_blank" rel="noopener" href="<?php echo esc_url( HTchat_API::app_url( '/contact' ) ); ?>"><?php esc_html_e( 'HTchat Support', 'htsend-live-chat' ); ?></a> ·
					<a target="_blank" rel="noopener" href="<?php echo esc_url( $dash ); ?>"><?php esc_html_e( 'Open HTchat Dashboard', 'htsend-live-chat' ); ?></a>
				</p>
				<p class="htchat-muted"><?php echo esc_html( sprintf( 'HTchat %s', HTCHAT_VERSION ) ); ?></p>
			</div>
		</div>
		<?php
	}
}
