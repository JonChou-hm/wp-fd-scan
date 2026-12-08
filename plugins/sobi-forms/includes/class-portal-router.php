<?php
/**
 * Portal router: intercepts requests and serves portal app shell.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles portal routing and shell rendering.
 */
final class Sobiforms_Portal_Router {

	/**
	 * Public magic-link token query arg (end-user visible).
	 */
	const QUERY_TOKEN = 't';

	/**
	 * Public logout query arg (end-user visible).
	 */
	const QUERY_LOGOUT = 'logout';

	/**
	 * Initialize portal routing.
	 */
	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'parse_request' ), 10 );
		add_action( 'template_redirect', array( __CLASS__, 'template_redirect' ), 1 );
	}

	/**
	 * Hide WP admin bar on portal (logged-in operators still hit this surface).
	 */
	private static function suppress_admin_bar() {
		show_admin_bar( false );
		add_filter( 'show_admin_bar', '__return_false', 999 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'dequeue_front_chrome' ), 100 );
	}

	/**
	 * Drop theme / block front styles so the portal inbox isn't restyled by the theme.
	 */
	public static function dequeue_front_chrome() {
		global $wp_styles;

		if ( ! ( $wp_styles instanceof \WP_Styles ) ) {
			return;
		}

		$theme       = wp_get_theme();
		$theme_handles = array_filter(
			array(
				$theme->get_stylesheet(),
				$theme->get_template(),
				'wp-block-library',
				'wp-block-library-theme',
				'global-styles',
				'classic-theme-styles',
			)
		);

		foreach ( $theme_handles as $handle ) {
			wp_dequeue_style( $handle );
			wp_deregister_style( $handle );
		}

		// Child/parent themes often enqueue extras under arbitrary handles — drop anything from the theme dir.
		$theme_uri = trailingslashit( get_stylesheet_directory_uri() );
		$parent_uri = trailingslashit( get_template_directory_uri() );
		foreach ( $wp_styles->queue as $handle ) {
			$src = $wp_styles->registered[ $handle ]->src ?? '';
			if ( ! is_string( $src ) || '' === $src ) {
				continue;
			}
			if ( 0 === strpos( $src, $theme_uri ) || 0 === strpos( $src, $parent_uri ) ) {
				wp_dequeue_style( $handle );
			}
		}
	}

	/**
	 * Resolve the request path relative to home (handles broken rewrites).
	 *
	 * @return string
	 */
	private static function current_request_path() {
		global $wp;
		$path = trim( (string) ( $wp->request ?? '' ), '/' );
		if ( '' !== $path ) {
			return $path;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Path compared to configured portal slug only.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$uri_path = trim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );
		$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );

		if ( '' !== $home_path ) {
			if ( $uri_path === $home_path ) {
				return '';
			}
			$prefix = $home_path . '/';
			if ( 0 === strpos( $uri_path, $prefix ) ) {
				return trim( substr( $uri_path, strlen( $prefix ) ), '/' );
			}
		}

		return $uri_path;
	}

	/**
	 * Whether the current request targets the portal path.
	 *
	 * @return bool
	 */
	private static function is_portal_path_request() {
		return self::current_request_path() === Sobiforms_Inbox_Pro_Settings::get_portal_path();
	}

	/**
	 * Parse request and detect portal path.
	 *
	 * @param WP $wp WordPress environment.
	 */
	public static function parse_request( $wp ) {
		if ( ! Sobiforms_Inbox_Pro_Settings::portal_enabled() ) {
			return;
		}

		if ( self::is_portal_path_request() ) {
			$wp->query_vars['sobiforms_portal'] = true;
			self::suppress_admin_bar();
		}
	}

	/**
	 * Render portal shell if portal path matched.
	 */
	public static function template_redirect() {
		if ( ! Sobiforms_Inbox_Pro_Settings::portal_enabled() ) {
			return;
		}

		global $wp;
		if ( empty( $wp->query_vars['sobiforms_portal'] ) ) {
			return;
		}

		self::suppress_admin_bar();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public magic-link redeem.
		if ( isset( $_GET[ self::QUERY_TOKEN ] ) ) {
			self::handle_magic_link_redeem();
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Logout link.
		if ( isset( $_GET[ self::QUERY_LOGOUT ] ) ) {
			self::handle_logout();
			exit;
		}

		self::render_portal_shell();
		exit;
	}

	/**
	 * Handle magic link redeem.
	 */
	private static function handle_magic_link_redeem() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$token = isset( $_GET[ self::QUERY_TOKEN ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::QUERY_TOKEN ] ) ) : '';

		$viewer = Sobiforms_Portal_Auth::redeem_magic_link( $token );
		if ( $viewer ) {
			$portal_path = Sobiforms_Inbox_Pro_Settings::get_portal_path();
			wp_safe_redirect( home_url( '/' . $portal_path ) );
			exit;
		}

		wp_die( esc_html__( 'Invalid or expired magic link.', 'sobi-forms' ) );
	}

	/**
	 * Handle logout.
	 */
	private static function handle_logout() {
		Sobiforms_Portal_Auth::destroy_session();
		$portal_path = Sobiforms_Inbox_Pro_Settings::get_portal_path();
		wp_safe_redirect( home_url( '/' . $portal_path ) );
		exit;
	}

	/**
	 * Render portal app shell (login or React inbox).
	 */
	private static function render_portal_shell() {
		$session_viewer = Sobiforms_Portal_Auth::get_session_viewer();
		$authed         = is_array( $session_viewer );
		$display        = class_exists( 'Sobiforms_Branding' ) ? Sobiforms_Branding::get_display_name() : get_bloginfo( 'name' );
		$portal_path    = Sobiforms_Inbox_Pro_Settings::get_portal_path();
		$logout_url     = add_query_arg( self::QUERY_LOGOUT, '1', home_url( '/' . $portal_path ) );
		$viewer_email   = $authed ? (string) ( $session_viewer['email'] ?? '' ) : '';

		if ( $authed ) {
			self::enqueue_inbox_assets();
		} else {
			$portal_css     = SOBIFORMS_PATH . 'assets/css/portal.css';
			$portal_css_ver = file_exists( $portal_css ) ? (string) filemtime( $portal_css ) : SOBIFORMS_VERSION;
			wp_enqueue_style( 'sobiforms-portal', SOBIFORMS_URL . 'assets/css/portal.css', array(), $portal_css_ver );

			$portal_js     = SOBIFORMS_PATH . 'assets/js/portal-inbox.js';
			$portal_js_ver = file_exists( $portal_js ) ? (string) filemtime( $portal_js ) : SOBIFORMS_VERSION;
			wp_enqueue_script( 'sobiforms-portal-inbox', SOBIFORMS_URL . 'assets/js/portal-inbox.js', array(), $portal_js_ver, true );
			wp_localize_script(
				'sobiforms-portal-inbox',
				'sobiformsPortal',
				array(
					'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
					'nonce'      => wp_create_nonce( 'sobiforms_portal' ),
					'actor'      => null,
					'portalPath' => $portal_path,
					'strings'    => array(
						'email'         => __( 'Email', 'sobi-forms' ),
						'continue'      => __( 'Continue', 'sobi-forms' ),
						'checkEmail'    => __( 'Check your email for a sign-in link and code.', 'sobi-forms' ),
						'enterOtp'      => __( 'Enter code from email', 'sobi-forms' ),
						'verify'        => __( 'Verify code', 'sobi-forms' ),
						'otpHint'       => __( 'Prefer one click? Open the sign-in link from the same email.', 'sobi-forms' ),
						'emailRequired' => __( 'Please enter your email address.', 'sobi-forms' ),
						'codeRequired'  => __( 'Enter the 6-digit code from your email.', 'sobi-forms' ),
						'logout'        => __( 'Log out', 'sobi-forms' ),
						'inbox'         => __( 'Inbox', 'sobi-forms' ),
					),
				)
			);
		}

		status_header( 200 );
		nocache_headers();
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?> class="sobiforms-portal-html">
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1.0">
			<title><?php echo esc_html( $display ); ?> — <?php echo esc_html__( 'Portal', 'sobi-forms' ); ?></title>
			<?php wp_head(); ?>
		</head>
		<body class="sobiforms-portal<?php echo $authed ? ' sobiforms-portal--authed sobiforms-inbox-screen' : ''; ?>">
			<header class="sobiforms-portal__chrome">
				<div class="sobiforms-portal__brand"><?php echo esc_html( $display ); ?></div>
				<?php if ( $authed ) : ?>
					<div class="sobiforms-portal__chrome-meta">
						<div class="sobiforms-portal__account" data-sobiforms-portal-account>
							<button
								type="button"
								class="sobiforms-portal__account-trigger"
								aria-expanded="false"
								aria-haspopup="menu"
								aria-controls="sobiforms-portal-account-menu"
								aria-label="<?php
								echo esc_attr(
									sprintf(
										/* translators: %s: viewer email */
										__( 'Account menu for %s', 'sobi-forms' ),
										$viewer_email
									)
								);
								?>"
							>
								<span class="sobiforms-portal__viewer"><?php echo esc_html( $viewer_email ); ?></span>
								<span class="sobiforms-portal__account-chevron" aria-hidden="true">
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
										<polyline points="6 9 12 15 18 9"></polyline>
									</svg>
								</span>
							</button>
							<ul
								id="sobiforms-portal-account-menu"
								class="sobiforms-portal__account-menu"
								role="menu"
								hidden
							>
								<li role="none">
									<a
										role="menuitem"
										class="sobiforms-portal__account-option"
										href="<?php echo esc_url( $logout_url ); ?>"
									>
										<?php esc_html_e( 'Log out', 'sobi-forms' ); ?>
									</a>
								</li>
							</ul>
						</div>
					</div>
				<?php endif; ?>
			</header>
			<main class="sobiforms-portal__main">
				<?php if ( $authed ) : ?>
					<div id="sobiforms-inbox-root" class="sobiforms-submissions-inbox-root sobiforms-portal-inbox-root"></div>
				<?php else : ?>
					<div id="sobiforms-portal-app"></div>
				<?php endif; ?>
			</main>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
	}

	/**
	 * Enqueue the shared React inbox on the portal surface.
	 */
	private static function enqueue_inbox_assets() {
		$script_path = SOBIFORMS_PATH . 'build/admin-inbox/index.tsx.js';
		$asset_path  = SOBIFORMS_PATH . 'build/admin-inbox/index.tsx.asset.php';

		if ( ! file_exists( $script_path ) ) {
			return;
		}

		$asset = file_exists( $asset_path )
			? include $asset_path
			: array(
				'dependencies' => array(),
				'version'      => SOBIFORMS_VERSION,
			);

		wp_enqueue_style(
			'sobiforms-inbox',
			SOBIFORMS_URL . 'build/admin-inbox/index.tsx.css',
			array(),
			$asset['version']
		);

		// Portal shell overrides must load after shared inbox CSS.
		$portal_css     = SOBIFORMS_PATH . 'assets/css/portal.css';
		$portal_css_ver = file_exists( $portal_css ) ? (string) filemtime( $portal_css ) : SOBIFORMS_VERSION;
		wp_enqueue_style(
			'sobiforms-portal',
			SOBIFORMS_URL . 'assets/css/portal.css',
			array( 'sobiforms-inbox' ),
			$portal_css_ver
		);

		wp_enqueue_script(
			'sobiforms-inbox',
			SOBIFORMS_URL . 'build/admin-inbox/index.tsx.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		$portal_chrome_js     = SOBIFORMS_PATH . 'assets/js/portal-chrome.js';
		$portal_chrome_js_ver = file_exists( $portal_chrome_js ) ? (string) filemtime( $portal_chrome_js ) : SOBIFORMS_VERSION;
		wp_enqueue_script(
			'sobiforms-portal-chrome',
			SOBIFORMS_URL . 'assets/js/portal-chrome.js',
			array(),
			$portal_chrome_js_ver,
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'sobiforms-inbox', 'sobi-forms', SOBIFORMS_PATH . 'languages' );
		}

		wp_localize_script(
			'sobiforms-inbox',
			'sobiformsInbox',
			Sobiforms_Admin_Inbox_Ajax::get_bootstrap_config( 'portal' )
		);
	}
}
