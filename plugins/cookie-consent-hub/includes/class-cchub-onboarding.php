<?php
/**
 * First-run setup flow.
 *
 * @package Cookie_Consent_Hub
 */

defined( 'ABSPATH' ) || exit;

/**
 * First-run setup flow.
 *
 * The plugin does nothing at all until it holds an API key, so a fresh install
 * lands on a dedicated setup screen rather than a settings page full of
 * controls that cannot take effect yet.
 */
class CCHub_Onboarding {

	const PAGE = 'cookie-consent-hub-setup';

	/**
	 * Parent slug the setup screen hangs off.
	 *
	 * Deliberately a slug with no top-level menu behind it. That registers the
	 * page hook and keeps its title in $submenu — which get_admin_page_title()
	 * needs — while rendering no menu item, because there is no parent menu to
	 * render it under. Registering under a real parent and then calling
	 * remove_submenu_page() also hides the item, but it deletes the title along
	 * with it, leaving core to run strip_tags( null ) on PHP 8.
	 */
	const PARENT = 'cchub-hidden';

	/** Per-user record that the "not connected" notice was dismissed. */
	const NOTICE_META = 'cchub_setup_notice_dismissed';

	/**
	 * Register the setup screen's hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_page' ), 11 );
		add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_notice_script' ) );
		add_action( 'admin_notices', array( $this, 'setup_notice' ) );
		add_action( 'wp_ajax_cchub_finish_setup', array( $this, 'ajax_finish_setup' ) );
		add_action( 'wp_ajax_cchub_dismiss_notice', array( $this, 'ajax_dismiss_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CCHUB_PLUGIN_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Admin URL of the setup screen.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/**
	 * Register the setup screen without giving it a menu item.
	 *
	 * It is reachable by link only — a permanent menu entry for a one-time flow
	 * is clutter once setup is done. See self::PARENT for why it is hidden this
	 * way rather than with remove_submenu_page().
	 *
	 * @return void
	 */
	public function add_page() {
		add_submenu_page(
			self::PARENT,
			__( 'Set up Cookie Consent Hub', 'cookie-consent-hub' ),
			__( 'Set up Cookie Consent Hub', 'cookie-consent-hub' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * Send a first-time activator straight to setup.
	 *
	 * Skipped for bulk activation — hijacking the response mid-batch would
	 * strand the other plugins the user just activated.
	 *
	 * @return void
	 */
	public function maybe_redirect() {
		if ( ! get_transient( 'cchub_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'cchub_activation_redirect' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check on WordPress's own bulk-activation marker.
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
			return;
		}

		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Load the setup screen's stylesheet and script on that screen only.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		// Matched by suffix rather than by the full hook name: the prefix
		// depends on the parent slug, and this page's parent is a stub.
		if ( substr( $hook, -strlen( self::PAGE ) ) !== self::PAGE ) {
			return;
		}

		wp_enqueue_style( 'cchub-admin', CCHUB_PLUGIN_URL . 'admin/css/cchub-admin.css', array(), CCHUB_VERSION );
		wp_enqueue_script( 'cchub-setup', CCHUB_PLUGIN_URL . 'admin/js/cchub-setup.js', array( 'jquery' ), CCHUB_VERSION, true );

		wp_localize_script(
			'cchub-setup',
			'cchubSetup',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'cchub_admin_nonce' ),
				'settingsUrl' => admin_url( 'options-general.php?page=cookie-consent-hub' ),
				'siteUrl'     => home_url( '/' ),
				'i18n'        => array(
					'connecting'    => __( 'Connecting…', 'cookie-consent-hub' ),
					'connect'       => __( 'Connect', 'cookie-consent-hub' ),
					'enterKey'      => __( 'Paste the API key from your dashboard to continue.', 'cookie-consent-hub' ),
					'badFormat'     => __( 'That does not look like a Cookie Consent Hub key. Keys begin with cch_live_.', 'cookie-consent-hub' ),
					'connectFailed' => __( 'Connection failed.', 'cookie-consent-hub' ),
					'networkError'  => __( 'Could not reach CookieConsentHub. Check your connection and try again.', 'cookie-consent-hub' ),
					'saving'        => __( 'Saving…', 'cookie-consent-hub' ),
					'saveFailed'    => __( 'Could not save those settings.', 'cookie-consent-hub' ),
					'checking'      => __( 'Checking your site…', 'cookie-consent-hub' ),
					'checkAgain'    => __( 'Check again', 'cookie-consent-hub' ),
				),
			)
		);
	}

	/**
	 * Whether the "not connected" prompt belongs on this request.
	 *
	 * @return bool
	 */
	private function should_show_notice() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'options-general' ), true ) ) {
			return false;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		if ( get_option( 'cchub_connected', false ) ) {
			return false;
		}
		return ! get_user_meta( get_current_user_id(), self::NOTICE_META, true );
	}

	/**
	 * Record the dismissal server-side when the user closes the notice.
	 *
	 * WordPress draws the dismiss button for `is-dismissible` but only hides
	 * the notice client-side, so without this it would return on every page.
	 * Enqueued here rather than from admin_notices, which runs after the head
	 * scripts have been printed — an inline script attached to an already
	 * printed handle is silently dropped.
	 *
	 * @return void
	 */
	public function enqueue_notice_script() {
		if ( ! $this->should_show_notice() ) {
			return;
		}

		wp_enqueue_script( 'jquery' );
		wp_add_inline_script(
			'jquery',
			sprintf(
				'jQuery(function($){$(document).on("click",".cchub-notice .notice-dismiss",function(){' .
					'$.post(%s,{action:"cchub_dismiss_notice",nonce:%s});});});',
				wp_json_encode( admin_url( 'admin-ajax.php' ) ),
				wp_json_encode( wp_create_nonce( 'cchub_admin_nonce' ) )
			)
		);
	}

	/**
	 * Point an unconfigured install at the setup screen.
	 *
	 * Deliberately limited to the Plugins and Settings screens: a plugin that
	 * follows the user around every admin page is a nuisance. It also stops
	 * appearing the moment a key is stored, and can be dismissed for good
	 * before then — dismissal is per user, and is cleared again if the site is
	 * ever disconnected, because at that point it is news once more.
	 *
	 * @return void
	 */
	public function setup_notice() {
		if ( ! $this->should_show_notice() ) {
			return;
		}
		?>
		<div class="notice notice-info is-dismissible cchub-notice">
			<p>
				<strong><?php esc_html_e( 'Cookie Consent Hub is not connected yet.', 'cookie-consent-hub' ); ?></strong>
				<?php esc_html_e( 'Your consent banner will not appear until you connect the plugin to your account.', 'cookie-consent-hub' ); ?>
			</p>
			<p>
				<a href="<?php echo esc_url( self::url() ); ?>" class="button button-primary">
					<?php esc_html_e( 'Finish setup', 'cookie-consent-hub' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Add a Settings / Set up shortcut to the plugin row.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		$connected = (bool) get_option( 'cchub_connected', false );

		$own = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $connected ? admin_url( 'options-general.php?page=cookie-consent-hub' ) : self::url() ),
			$connected ? esc_html__( 'Settings', 'cookie-consent-hub' ) : esc_html__( 'Set up', 'cookie-consent-hub' )
		);

		array_unshift( $links, $own );
		return $links;
	}

	/**
	 * Record that setup finished cleanly, retiring the prompt.
	 *
	 * @return void
	 */
	public function ajax_finish_setup() {
		check_ajax_referer( 'cchub_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'cookie-consent-hub' ) ), 403 );
		}

		update_option( 'cchub_setup_complete', true, false );
		wp_send_json_success();
	}

	/**
	 * Remember that this user dismissed the "not connected" notice.
	 *
	 * @return void
	 */
	public function ajax_dismiss_notice() {
		check_ajax_referer( 'cchub_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'cookie-consent-hub' ) ), 403 );
		}

		update_user_meta( get_current_user_id(), self::NOTICE_META, 1 );
		wp_send_json_success();
	}

	/**
	 * Let the notice speak again for everyone once the site is disconnected.
	 *
	 * @return void
	 */
	public static function reset_notice_dismissals() {
		$users = get_users(
			array(
				'meta_key' => self::NOTICE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Bounded to users who dismissed the notice, run once on disconnect.
				'fields'   => 'ID',
				'number'   => 200,
			)
		);

		foreach ( $users as $user_id ) {
			delete_user_meta( $user_id, self::NOTICE_META );
		}
	}

	/**
	 * Render the setup screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		require CCHUB_PLUGIN_DIR . 'admin/views/setup-page.php';
	}
}
