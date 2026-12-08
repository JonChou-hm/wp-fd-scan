<?php
/**
 * Kairopop's top-level admin menu.
 *
 * Not connected: a server-rendered connect screen in core admin markup.
 * Connected: the React app (admin/src, built into build/) mounts on #kairopop-admin
 * and fills the screen; its sections are submenus that open the same page with
 * a `view` query arg, like the Shopify app's navigation.
 *
 * @package Kairopop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin page and its connect / disconnect actions.
 */
class Kairopop_Admin_Page {

	const SLUG       = 'kairopop';
	const CAPABILITY = 'manage_woocommerce';
	const SCRIPT     = 'kairopop-admin';

	/**
	 * Hook suffix of the page, for enqueueing on it only.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_post_kairopop_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_kairopop_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'current_submenu' ), 10, 2 );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * App sections shown as submenus (admin/src/ui/router.tsx), keyed by `view`.
	 * The home view has no key; it is the top-level page itself.
	 *
	 * @return array<string, string>
	 */
	private static function sections() {
		return array(
			'settings'     => __( 'Settings', 'kairopop' ),
			'integrations' => __( 'Integrations', 'kairopop' ),
			'subscription' => __( 'Subscription', 'kairopop' ),
			'help'         => __( 'Help', 'kairopop' ),
		);
	}

	/**
	 * Adds the top-level page and, while connected, a submenu per app section.
	 *
	 * @return void
	 */
	public static function register_menu() {
		self::$hook = (string) add_menu_page(
			__( 'Kairopop', 'kairopop' ),
			__( 'Kairopop', 'kairopop' ),
			self::CAPABILITY,
			self::SLUG,
			array( __CLASS__, 'render' ),
			self::menu_icon(),
			58
		);

		if ( Kairopop_Connection::is_connected() ) {
			add_submenu_page( self::SLUG, __( 'Kairopop', 'kairopop' ), __( 'Home', 'kairopop' ), self::CAPABILITY, self::SLUG );
			foreach ( self::sections() as $view => $label ) {
				// No callback: WordPress links the slug as is, so it opens this page with the view.
				add_submenu_page( self::SLUG, $label, $label, self::CAPABILITY, self::section_slug( $view ) );
			}
		}

		if ( function_exists( 'wc_admin_connect_page' ) ) {
			wc_admin_connect_page(
				array(
					'id'        => 'kairopop',
					'screen_id' => 'toplevel_page_' . self::SLUG,
					'title'     => __( 'Kairopop', 'kairopop' ),
				)
			);
		}
	}

	/**
	 * Submenu slug (and link) of a section.
	 *
	 * @param string $view Section key.
	 * @return string
	 */
	private static function section_slug( $view ) {
		return 'admin.php?page=' . self::SLUG . '&view=' . $view;
	}

	/**
	 * Highlights the submenu of the section in the URL.
	 *
	 * @param string|null $submenu_file Current submenu slug.
	 * @param string      $parent_file  Current menu slug.
	 * @return string|null
	 */
	public static function current_submenu( $submenu_file, $parent_file ) {
		if ( self::SLUG !== $parent_file ) {
			return $submenu_file;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		return isset( self::sections()[ $view ] ) ? self::section_slug( $view ) : self::SLUG;
	}

	/**
	 * Marks the screen while the app runs, so its styles can fill the screen (admin/src/ui/styles/screen.scss).
	 *
	 * @param string $classes Body classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen = get_current_screen();
		if ( $screen && 'toplevel_page_' . self::SLUG === $screen->id && Kairopop_Connection::is_connected() ) {
			$classes .= ' kairopop-app-screen';
		}
		return $classes;
	}

	/**
	 * Menu icon: Companion's sparkle, tinted by WordPress like dashicons.
	 *
	 * @return string
	 */
	private static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M10 1.5c.4 3.9 2.6 6.1 6.5 6.5-3.9.4-6.1 2.6-6.5 6.5-.4-3.9-2.6-6.1-6.5-6.5 3.9-.4 6.1-2.6 6.5-6.5Zm5 11c.2 1.7 1.1 2.6 2.8 2.8-1.7.2-2.6 1.1-2.8 2.8-.2-1.7-1.1-2.6-2.8-2.8 1.7-.2 2.6-1.1 2.8-2.8Z"/></svg>';
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- data URI for the menu icon.
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/**
	 * The admin app's script, styles, translations and config, on this page while connected.
	 *
	 * @param string $hook Current admin page.
	 * @return void
	 */
	public static function enqueue( $hook ) {
		if ( $hook !== self::$hook || ! Kairopop_Connection::is_connected() ) {
			return;
		}
		$dir   = plugin_dir_path( KAIROPOP_FILE ) . 'build/';
		$url   = plugins_url( 'build/', KAIROPOP_FILE );
		$asset = file_exists( $dir . 'index.asset.php' ) ? require $dir . 'index.asset.php' : null;
		if ( ! is_array( $asset ) ) {
			self::enqueue_disconnect_confirm();
			return;
		}
		wp_enqueue_script( self::SCRIPT, $url . 'index.js', $asset['dependencies'], $asset['version'], array( 'in_footer' => true ) );
		wp_add_inline_script( self::SCRIPT, 'window.kairopopAdmin = ' . wp_json_encode( self::config() ) . ';', 'before' );
		if ( file_exists( $dir . 'index.css' ) ) {
			wp_enqueue_style( self::SCRIPT, $url . 'index.css', array( 'wp-components' ), $asset['version'] );
			wp_style_add_data( self::SCRIPT, 'rtl', 'replace' );
		}
	}

	/**
	 * Without the app build (development checkout) render_connected() shows a
	 * disconnect form; this asks before it is sent.
	 *
	 * @return void
	 */
	private static function enqueue_disconnect_confirm() {
		$handle = 'kairopop-disconnect';
		wp_register_script( $handle, false, array(), KAIROPOP_VERSION, array( 'in_footer' => true ) );
		wp_enqueue_script( $handle );
		$message = __( 'Disconnect your store from Kairopop? Popups stop showing until you connect again.', 'kairopop' );
		wp_add_inline_script(
			$handle,
			'(function(){var f=document.getElementById("kairopop-disconnect");if(f){f.addEventListener("submit",function(e){if(!window.confirm(' . wp_json_encode( $message ) . ')){e.preventDefault();}});}})();'
		);
	}

	/**
	 * What the admin app reads from window.kairopopAdmin (admin/src/platform/env.d.ts).
	 *
	 * @return array
	 */
	private static function config() {
		return array(
			'apiUrl'     => untrailingslashit( KAIROPOP_API_URL ),
			'shop'       => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'homeUrl'    => home_url( '/' ),
			'pageUrl'    => admin_url( 'admin.php?page=' . self::SLUG ),
			'locale'     => str_replace( '_', '-', get_user_locale() ),
			'currency'   => get_woocommerce_currency(),
			'version'    => KAIROPOP_VERSION,
			// Popup skin images go through the admin proxy; an <img> sends no nonce header.
			'assets'     => array(
				'url'   => rest_url( Kairopop_Rest::NAMESPACE_V1 . '/admin/design-assets/' ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
			),
			'disconnect' => array(
				'url'   => admin_url( 'admin-post.php?action=kairopop_disconnect' ),
				'nonce' => wp_create_nonce( 'kairopop_disconnect' ),
			),
		);
	}

	/**
	 * Connect button.
	 *
	 * @return void
	 */
	public static function handle_connect() {
		self::guard( 'kairopop_connect' );
		$result = Kairopop_Connection::connect();
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', self::error_message( $result ) );
		} else {
			self::flash( 'success', __( 'Your store is connected to Kairopop.', 'kairopop' ) );
		}
		self::back();
	}

	/**
	 * Disconnect button.
	 *
	 * @return void
	 */
	public static function handle_disconnect() {
		self::guard( 'kairopop_disconnect' );
		Kairopop_Connection::disconnect();
		self::flash( 'success', __( 'Your store is disconnected from Kairopop. Campaigns and results are kept.', 'kairopop' ) );
		self::back();
	}

	/**
	 * Page body.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		if ( Kairopop_Connection::is_connected() && wp_script_is( self::SCRIPT, 'enqueued' ) ) {
			self::render_flash();
			echo '<div id="kairopop-admin" class="kairopop-app-root"></div>';
			return;
		}
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Kairopop', 'kairopop' ); ?></h1>
			<hr class="wp-header-end">
			<?php
			self::render_flash();
			if ( Kairopop_Connection::is_connected() ) {
				self::render_connected();
			} else {
				self::render_disconnected();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Not connected: explain and offer the connect button.
	 *
	 * @return void
	 */
	private static function render_disconnected() {
		?>
		<div class="notice notice-info inline">
			<p><?php esc_html_e( 'Connect your store so Companion can scan your orders, customers and coupons and suggest popup campaigns.', 'kairopop' ); ?></p>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="kairopop_connect">
			<?php wp_nonce_field( 'kairopop_connect' ); ?>
			<?php submit_button( __( 'Connect store', 'kairopop' ), 'primary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Connected without a build (development checkout): connection details and the disconnect button.
	 *
	 * @return void
	 */
	private static function render_connected() {
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Status', 'kairopop' ); ?></th>
				<td><?php esc_html_e( 'Connected', 'kairopop' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Store', 'kairopop' ); ?></th>
				<td><code><?php echo esc_html( home_url() ); ?></code></td>
			</tr>
		</table>

		<form id="kairopop-disconnect" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 2em;">
			<input type="hidden" name="action" value="kairopop_disconnect">
			<?php wp_nonce_field( 'kairopop_disconnect' ); ?>
			<button type="submit" class="button-link button-link-delete">
				<?php esc_html_e( 'Disconnect store', 'kairopop' ); ?>
			</button>
		</form>
		<?php
	}

	/**
	 * Message for an API or connect error.
	 *
	 * @param WP_Error $error Error.
	 * @return string
	 */
	private static function error_message( WP_Error $error ) {
		switch ( $error->get_error_code() ) {
			case 'wordpress.https_required':
				return __( 'Your store must use HTTPS to connect to Kairopop.', 'kairopop' );
			case 'wordpress.verify_failed':
				return __( 'Kairopop could not reach your store to confirm the connection. Make sure the WordPress REST API is reachable and try again.', 'kairopop' );
			case 'wordpress.domain_taken':
				return __( 'This domain is already connected to another Kairopop store.', 'kairopop' );
			case 'wordpress.needs_reconnect':
				return __( 'Kairopop can no longer access your store. Disconnect and connect again.', 'kairopop' );
			default:
				return $error->get_error_message();
		}
	}

	/**
	 * Checks capability and nonce of an admin-post action.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'kairopop' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Keeps a notice for the next page load.
	 *
	 * @param string $type    success, error, warning or info.
	 * @param string $message Text.
	 * @return void
	 */
	private static function flash( $type, $message ) {
		set_transient(
			'kairopop_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);
	}

	/**
	 * Shows and clears the kept notice.
	 *
	 * @return void
	 */
	private static function render_flash() {
		$key    = 'kairopop_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( $key );
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $notice['type'] ),
			esc_html( $notice['message'] )
		);
	}

	/**
	 * Back to the page.
	 *
	 * @return void
	 */
	private static function back() {
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}
}
