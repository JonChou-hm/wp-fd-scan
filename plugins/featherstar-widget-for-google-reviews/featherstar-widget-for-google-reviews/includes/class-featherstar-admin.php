<?php
/**
 * Featherstar's own admin menu, with its logo: Reviews widget (the connected Featherstar account and its widgets, how
 * the widget looks, status, refresh, preview) and Review requests (after WooCommerce orders and after appointments,
 * where either is set up).
 */

defined( 'ABSPATH' ) || exit;

final class Featherstar_Admin {

	/** Featherstar → Reviews widget, the menu's first page. Before 0.7.0 it was Settings → Featherstar. */
	const SLUG = 'featherstar';

	/** Featherstar → Review requests. Before 0.7.0 it was WooCommerce → Review requests, at the same address. */
	const REQUESTS = 'featherstar-review-requests';

	/** The tab of Featherstar → Review requests for requests after appointments. */
	const APPOINTMENTS = 'appointments';

	/** The way back from Featherstar's dashboard with a widget: the URL parameter and the nonce action (connect_return()). */
	const CONNECT = 'featherstar_connect';

	/** The page the dashboard's window lands on after connect_return(): it tells the page that opened it, then closes. */
	const RETURNED = 'featherstar_returned';

	/** The way back from Featherstar's sign-in (Featherstar_Account): featherstar_oauth=1 with code and state, or error. */
	const OAUTH = 'featherstar_oauth';

	/** On the page the sign-in window lands on: go on there to Featherstar's dashboard, to create a first widget. */
	const NEXT = 'featherstar_next';

	/** Set once the site owner has answered the one-time question about the credit link (yes or no). */
	const CREDIT_ASKED = 'featherstar_credit_asked';

	/**
	 * The one-time request for a review on WordPress.org (rate_question()): 'since' is when this site was first seen
	 * with a widget of its own, 'done' is set once the request has been answered, with the answer beside it.
	 */
	const RATE = 'featherstar_rate';

	/** Where a review of the plugin is written. */
	const RATE_URL = 'https://wordpress.org/support/plugin/featherstar-widget-for-google-reviews/reviews/#new-post';

	/** Native names of the widget's languages, for the Look and reviews form. */
	const LANG_NAMES = array(
		'en'    => 'English',
		'de'    => 'Deutsch',
		'hu'    => 'Magyar',
		'fr'    => 'Français',
		'es'    => 'Español',
		'it'    => 'Italiano',
		'pt'    => 'Português',
		'nl'    => 'Nederlands',
		'pl'    => 'Polski',
		'cs'    => 'Čeština',
		'sk'    => 'Slovenčina',
		'ro'    => 'Română',
		'hr'    => 'Hrvatski',
		'sr'    => 'Srpski',
		'sl'    => 'Slovenščina',
		'bg'    => 'Български',
		'el'    => 'Ελληνικά',
		'da'    => 'Dansk',
		'sv'    => 'Svenska',
		'nb'    => 'Norsk',
		'fi'    => 'Suomi',
		'et'    => 'Eesti',
		'lv'    => 'Latviešu',
		'lt'    => 'Lietuvių',
		'uk'    => 'Українська',
		'ru'    => 'Русский',
		'tr'    => 'Türkçe',
		'ja'    => '日本語',
		'zh'    => '中文（简体）',
		'zh-TW' => '中文（繁體）',
		'ko'    => '한국어',
		'ar'    => 'العربية',
		'he'    => 'עברית',
		'hi'    => 'हिन्दी',
		'id'    => 'Bahasa Indonesia',
		'vi'    => 'Tiếng Việt',
		'th'    => 'ไทย',
		'ca'    => 'Català',
	);

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'redirect_old_pages' ) );
		add_action( 'admin_init', array( __CLASS__, 'settings' ) );
		add_action( 'admin_post_featherstar_refresh', array( __CLASS__, 'handle_refresh' ) );
		add_action( 'admin_post_featherstar_connect_account', array( __CLASS__, 'handle_connect_account' ) );
		add_action( 'admin_post_featherstar_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'admin_post_featherstar_look', array( __CLASS__, 'handle_look' ) );
		add_action( 'admin_post_featherstar_credit', array( __CLASS__, 'handle_credit' ) );
		add_action( 'admin_post_featherstar_rate', array( __CLASS__, 'handle_rate' ) );
		add_action( 'wp_ajax_featherstar_sync', array( __CLASS__, 'ajax_sync' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FEATHERSTAR_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 3 );
	}

	/** Address of a Featherstar admin page, and of one of its tabs. */
	public static function url( $page = self::SLUG, $tab = '' ) {
		return admin_url( 'admin.php?page=' . $page . ( '' === $tab ? '' : '&tab=' . $tab ) );
	}

	public static function menu() {
		// Position 26: right after Comments, above WooCommerce and the other plugins' menus.
		$hook = add_menu_page( 'Featherstar', 'Featherstar', 'manage_options', self::SLUG, array( __CLASS__, 'page' ), self::icon(), 26 );
		add_submenu_page( self::SLUG, __( 'Featherstar reviews widget', 'featherstar-widget-for-google-reviews' ), __( 'Reviews widget', 'featherstar-widget-for-google-reviews' ), 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
		add_action( 'load-' . $hook, array( __CLASS__, 'load_page' ) );
		$cap = self::requests_capability();
		if ( '' !== $cap ) {
			$requests = add_submenu_page( self::SLUG, __( 'Google review requests', 'featherstar-widget-for-google-reviews' ), __( 'Review requests', 'featherstar-widget-for-google-reviews' ), $cap, self::REQUESTS, array( __CLASS__, 'requests_page' ) );
			add_action( 'load-' . $requests, array( __CLASS__, 'load_requests_page' ) );
		}
	}

	/**
	 * The Featherstar logo in one colour for the admin menu: the star, with a gap where the feather lies on it, then the
	 * feather. WordPress paints the fills in the colours of the user's admin colour scheme.
	 */
	private static function icon() {
		$star = 'M58 16l12.9 32.2 34.7 2.3-26.7 22.3 8.5 33.7L58 88l-29.4 18.5 8.5-33.7-26.7-22.3 34.7-2.3z';
		$svg  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="5 7 106 106">'
			. '<defs><clipPath id="fs-star"><path d="' . $star . '"/></clipPath></defs>'
			// The star, less a slightly wider feather: the gap.
			. '<path clip-path="url(#fs-star)" fill="#a7aaad" fill-rule="evenodd" d="' . $star . 'M108.4 9.95C102.05 38.43 90.05 56.43 72.05 70.43C62.05 78.43 50.05 82.43 29.6 82.05C35.95 53.57 47.95 33.57 65.95 21.57C75.95 14.57 87.95 10.57 108.4 9.95Z"/>'
			// The feather.
			. '<path fill="#a7aaad" d="M104 14C98 34 86 52 68 66C58 74 46 78 34 78C40 58 52 38 70 26C80 19 92 15 104 14Z"/>'
			. '</svg>';
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- add_menu_page() takes an SVG icon only as a base64 data URI.
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/**
	 * Who may open Featherstar → Review requests: shop managers too with WooCommerce, administrators with only a booking
	 * plugin; '' when the site has neither, and the page is left out.
	 */
	private static function requests_capability() {
		if ( class_exists( 'WooCommerce' ) ) {
			return 'manage_woocommerce';
		}
		return Featherstar_Booking_Requests::sources() ? 'manage_options' : '';
	}

	/**
	 * Addresses from before 0.7.0, in bookmarks and older guides: Settings → Featherstar and its Review requests tab now
	 * open in Featherstar's own menu. WordPress would still show the page under Settings, with the wrong menu open.
	 */
	public static function redirect_old_pages() {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses the page to go to.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'options-general.php' !== $pagenow || self::SLUG !== $page ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses the page to go to.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// The tab existed only while a booking plugin was active; without one, the widget settings.
		$appointments = 'review-requests' === $tab && Featherstar_Booking_Requests::sources();
		wp_safe_redirect( $appointments ? self::url( self::REQUESTS, self::APPOINTMENTS ) : self::url() );
		exit;
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'featherstar-widget-for-google-reviews' ) . '</a>' );
		return $links;
	}

	/**
	 * The Help button in the heading of both pages: Featherstar's dashboard at its Help section, where a
	 * question goes to support and the answers are kept, in a new tab.
	 */
	private static function help_link() {
		return '<a class="button fs-help" href="' . esc_url( untrailingslashit( FEATHERSTAR_APP ) . '/#help' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Help', 'featherstar-widget-for-google-reviews' ) . '</a>';
	}

	/**
	 * WordPress adds "View details" to a plugin's row only once WordPress.org's update
	 * check has answered for it, which a new listing waits for. Until then the row gets
	 * the same link here, in place of "Visit plugin site", as WordPress does it.
	 */
	public static function row_meta( $meta, $file, $data ) {
		if ( plugin_basename( FEATHERSTAR_FILE ) !== $file || ! empty( $data['slug'] ) || ! current_user_can( 'install_plugins' ) ) {
			return $meta;
		}
		$slug = dirname( plugin_basename( FEATHERSTAR_FILE ) );
		$link = sprintf(
			'<a href="%s" class="thickbox open-plugin-details-modal" aria-label="%s" data-title="%s">%s</a>',
			esc_url( network_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . $slug . '&TB_iframe=true&width=600&height=550' ) ),
			/* translators: %s: the plugin's name */
			esc_attr( sprintf( __( 'More information about %s', 'featherstar-widget-for-google-reviews' ), $data['Name'] ) ),
			esc_attr( $data['Name'] ),
			esc_html__( 'View details', 'featherstar-widget-for-google-reviews' )
		);
		foreach ( $meta as $i => $item ) {
			if ( ! empty( $data['PluginURI'] ) && false !== strpos( $item, esc_url( $data['PluginURI'] ) ) ) {
				$meta[ $i ] = $link;
				return $meta;
			}
		}
		$meta[] = $link;
		return $meta;
	}

	public static function settings() {
		register_setting(
			'featherstar',
			Featherstar_Plugin::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array( 'widget_id' => '', 'show_credit' => 0 ),
			)
		);
	}

	public static function sanitize( $input ) {
		$id = isset( $input['widget_id'] ) ? trim( sanitize_text_field( $input['widget_id'] ) ) : '';
		// "Use a widget ID instead", under the connected account's widgets: when filled in, it wins over the list.
		$other = isset( $input['widget_id_other'] ) ? trim( sanitize_text_field( $input['widget_id_other'] ) ) : '';
		if ( '' !== $other ) {
			$id = $other;
		}
		if ( '' !== $id && ! Featherstar_Snapshot::valid_id( $id ) ) {
			add_settings_error( 'featherstar', 'bad_id', __( 'That does not look like a Featherstar widget ID.', 'featherstar-widget-for-google-reviews' ) );
			$id = '';
		}
		if ( '' !== $id && ! Featherstar_Snapshot::fetch( $id, true ) ) {
			add_settings_error(
				'featherstar',
				'fetch_failed',
				// settings_errors() prints the message as HTML: the reason can contain the server's own error text.
				esc_html(
					sprintf(
						/* translators: %s: why the download failed and what to do */
						__( 'Saved, but the widget could not be downloaded. %s', 'featherstar-widget-for-google-reviews' ),
						Featherstar_Snapshot::error_message( $id )
					)
				),
				'warning'
			);
		}
		return array(
			'widget_id'   => $id,
			// Credit link: only when the box was ticked (an unticked box is simply absent from the form data).
			'show_credit' => empty( $input['show_credit'] ) ? 0 : 1,
		);
	}

	public static function handle_refresh() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'featherstar-widget-for-google-reviews' ) );
		}
		check_admin_referer( 'featherstar_refresh' );
		$id = Featherstar_Plugin::default_widget_id();
		$ok = $id && Featherstar_Snapshot::fetch( $id, true );
		// Shown once, on the next load of the settings page. Not a URL parameter: saving the settings afterwards would carry it along.
		set_transient( self::refreshed_key(), $ok ? 'ok' : 'failed', MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url() );
		exit;
	}

	private static function refreshed_key() {
		return 'featherstar_refreshed_' . get_current_user_id();
	}

	/**
	 * A notice for the next load of Featherstar → Reviews widget, in the same per-user transient as the result of
	 * Refresh now (result_notice() names those).
	 *
	 * @param string $type    success, warning, error or info.
	 * @param string $message The text.
	 * @param string $where   '' for the top of the page, look for the Look and reviews section.
	 */
	private static function notice_later( $type, $message, $where = '' ) {
		set_transient( self::refreshed_key(), array( $type, $message, $where ), MINUTE_IN_SECONDS );
	}

	/**
	 * Before Featherstar → Reviews widget is printed: the ways back from Featherstar's sign-in and dashboard, and the
	 * page's script.
	 */
	public static function load_page() {
		self::oauth_return();
		self::connect_return();
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/** Scheme, host and port of Featherstar's dashboard: the only sender admin.js listens to. */
	private static function app_origin() {
		$u = wp_parse_url( FEATHERSTAR_APP );
		if ( empty( $u['scheme'] ) || empty( $u['host'] ) ) {
			return '';
		}
		return $u['scheme'] . '://' . $u['host'] . ( empty( $u['port'] ) ? '' : ':' . $u['port'] );
	}

	/**
	 * Connect Featherstar, in the window the button opens (admin.js): on to Featherstar's sign-in, or back to this page
	 * with the reason it cannot start.
	 */
	public static function handle_connect_account() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'featherstar-widget-for-google-reviews' ) );
		}
		check_admin_referer( 'featherstar_connect_account' );
		$url = Featherstar_Account::can_connect()
			? Featherstar_Account::authorize_url()
			: new WP_Error( 'featherstar_http', __( 'Featherstar connects only to sites whose admin address starts with https://.', 'featherstar-widget-for-google-reviews' ) );
		if ( is_wp_error( $url ) ) {
			/* translators: %s: the reason */
			self::notice_later( 'error', sprintf( __( 'Could not start connecting to Featherstar. %s', 'featherstar-widget-for-google-reviews' ), $url->get_error_message() ) );
			wp_safe_redirect( add_query_arg( self::RETURNED, '1', self::url() ) );
			exit;
		}
		// Featherstar's sign-in is on its own host, allowed for this one redirect.
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_featherstar_host' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * @param string[] $hosts Hosts wp_safe_redirect() may send to.
	 * @return string[]
	 */
	public static function allow_featherstar_host( $hosts ) {
		$hosts[] = (string) wp_parse_url( FEATHERSTAR_APP, PHP_URL_HOST );
		return $hosts;
	}

	public static function handle_disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'featherstar-widget-for-google-reviews' ) );
		}
		check_admin_referer( 'featherstar_disconnect' );
		Featherstar_Account::disconnect();
		self::notice_later( 'success', __( 'Disconnected from Featherstar. Your widget stays on your pages; connect again to choose it or change its look here.', 'featherstar-widget-for-google-reviews' ) );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * The answer to the one-time question about the credit link (credit_question()). Credit link changes it later.
	 * WordPress.org asks that a plugin shows a credit only after an explicit choice, so the link stays off until "Yes".
	 */
	public static function handle_credit() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'featherstar-widget-for-google-reviews' ) );
		}
		check_admin_referer( 'featherstar_credit' );
		$yes = isset( $_POST['choice'] ) && 'yes' === sanitize_key( wp_unslash( $_POST['choice'] ) );
		update_option( self::CREDIT_ASKED, 1, false );
		if ( $yes ) {
			$settings                = get_option( Featherstar_Plugin::OPTION, array() );
			$settings                = is_array( $settings ) ? $settings : array();
			$settings['show_credit'] = 1;
			update_option( Featherstar_Plugin::OPTION, $settings );
			self::notice_later( 'success', __( 'Thank you! The “by Featherstar” link now shows below your reviews. You can switch it off any time under Credit link.', 'featherstar-widget-for-google-reviews' ) );
		} else {
			self::notice_later( 'info', __( 'No link, then. You can switch it on any time under Credit link.', 'featherstar-widget-for-google-reviews' ) );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Whether to ask now for a review on WordPress.org. Only once the plugin has done its work on this site: five
	 * review requests sent, or a widget of the site's own (not the demo) in place for two weeks. Never after an answer.
	 */
	private static function rate_due() {
		$state = get_option( self::RATE, array() );
		$state = is_array( $state ) ? $state : array();
		if ( ! empty( $state['done'] ) ) {
			return false;
		}
		if ( Featherstar_Review_Requests::stats()['sent'] >= 5 ) {
			return true;
		}
		$id = Featherstar_Plugin::default_widget_id();
		if ( ! $id || self::is_demo( $id ) ) {
			return false;
		}
		if ( empty( $state['since'] ) ) {
			update_option( self::RATE, array( 'since' => time() ), false );
			return false;
		}
		return time() - (int) $state['since'] >= 2 * WEEK_IN_SECONDS;
	}

	/**
	 * Asks once for a review on WordPress.org, on Featherstar's own two pages only. Either answer ends it for good.
	 * "Write a review" is a link through handle_rate() to WordPress.org, in a new tab, and the card leaves this page: a
	 * link rather than a form's button, so it works the same where a new tab does not carry a form's fields.
	 */
	private static function rate_question() {
		if ( ! self::rate_due() ) {
			return;
		}
		?>
		<div class="fs-card fs-rate">
			<h2><?php esc_html_e( 'Would you review Featherstar on WordPress.org?', 'featherstar-widget-for-google-reviews' ); ?></h2>
			<p><?php esc_html_e( 'The plugin is new in the directory, and an honest review from a site that uses it helps other site owners find it. It takes a minute and a free WordPress.org account. This is asked only once.', 'featherstar-widget-for-google-reviews' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fs-actions">
				<input type="hidden" name="action" value="featherstar_rate">
				<?php wp_nonce_field( 'featherstar_rate' ); ?>
				<a class="button button-primary" target="_blank" rel="noopener" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=featherstar_rate&choice=yes' ), 'featherstar_rate' ) ); ?>"><?php esc_html_e( 'Write a review', 'featherstar-widget-for-google-reviews' ); ?></a>
				<button type="submit" name="choice" value="no" class="button"><?php esc_html_e( 'No thanks', 'featherstar-widget-for-google-reviews' ); ?></button>
			</form>
		</div>
		<?php
		wp_print_inline_script_tag( "document.querySelector( '.fs-rate a.button' ).addEventListener( 'click', function () { var card = document.querySelector( '.fs-rate' ); setTimeout( function () { card.hidden = true; }, 0 ); } );" );
	}

	/**
	 * The answer to rate_question(), from who may open either of Featherstar's pages. "Yes" goes on to the review form
	 * on WordPress.org; "No" goes back to the page it was asked on.
	 */
	public static function handle_rate() {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'featherstar-widget-for-google-reviews' ) );
		}
		check_admin_referer( 'featherstar_rate' );
		$yes = isset( $_REQUEST['choice'] ) && 'yes' === sanitize_key( wp_unslash( $_REQUEST['choice'] ) );
		update_option(
			self::RATE,
			array(
				'done'   => time(),
				'answer' => $yes ? 'yes' : 'no',
			),
			false
		);
		if ( $yes ) {
			add_filter(
				'allowed_redirect_hosts',
				function ( $hosts ) {
					$hosts[] = 'wordpress.org';
					return $hosts;
				}
			);
			wp_safe_redirect( self::RATE_URL );
			exit;
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : self::url() );
		exit;
	}

	/**
	 * The way back from Featherstar's sign-in, in the window it ran in: ?featherstar_oauth=1&code=…&state=… (or
	 * &error=…). Keeps the connection (Featherstar_Account::finish() checks the state, this request's nonce). When the
	 * site shows no widget yet, takes the account's only one; when the account has none, the window goes on to
	 * Featherstar's dashboard to create one. Then the window shows this page, which tells the page that opened it
	 * (assets/admin.js), as after connect_return().
	 */
	private static function oauth_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the OAuth state, checked by Featherstar_Account, is this request's nonce.
		if ( ! isset( $_GET[ self::OAUTH ] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
		// phpcs:enable
		$create = false;
		if ( '' !== $error || '' === $code ) {
			Featherstar_Account::take_state( $state );
			if ( 'access_denied' === $error ) {
				$notice = array( 'warning', __( 'Not connected: the access was not allowed at Featherstar.', 'featherstar-widget-for-google-reviews' ) );
			} else {
				/* translators: %s: the OAuth error code */
				$notice = array( 'error', sprintf( __( 'Featherstar could not connect this site (%s). Click Connect Featherstar again.', 'featherstar-widget-for-google-reviews' ), '' !== $error ? $error : 'no code' ) );
			}
		} else {
			$done = Featherstar_Account::finish( $code, $state );
			/* translators: %s: the reason */
			$notice = is_wp_error( $done ) ? array( 'error', sprintf( __( 'Not connected. %s', 'featherstar-widget-for-google-reviews' ), $done->get_error_message() ) ) : self::after_connect( $create );
		}
		self::notice_later( $notice[0], $notice[1] );
		$back = add_query_arg( self::RETURNED, '1', self::url() );
		wp_safe_redirect( $create ? add_query_arg( self::NEXT, 'create', $back ) : $back );
		exit;
	}

	/**
	 * Right after connecting: the notice, and whether the window goes on to Featherstar's dashboard to create a widget.
	 *
	 * @param bool $create Set to true when the account has no widget yet.
	 * @return array The notice type and message.
	 */
	private static function after_connect( &$create ) {
		$widgets = Featherstar_Account::widgets();
		if ( is_wp_error( $widgets ) ) {
			/* translators: %s: the reason */
			return array( 'warning', sprintf( __( 'Connected to Featherstar, but its widgets could not be loaded. %s', 'featherstar-widget-for-google-reviews' ), $widgets->get_error_message() ) );
		}
		$active = array();
		foreach ( $widgets as $w ) {
			if ( isset( $w['id'], $w['status'] ) && 'active' === $w['status'] && Featherstar_Snapshot::valid_id( $w['id'] ) ) {
				$active[] = $w;
			}
		}
		if ( ! $active ) {
			$create = true;
			return array( 'success', __( 'Connected to Featherstar. Create your widget in the Featherstar window: it comes back to this page by itself.', 'featherstar-widget-for-google-reviews' ) );
		}
		$current = Featherstar_Plugin::default_widget_id();
		$mine    = in_array( $current, wp_list_pluck( $widgets, 'id' ), true );
		// No widget on the site yet, or only a demo: the account's widget, when it has just one.
		if ( 1 === count( $active ) && ! $mine && ( '' === $current || self::is_demo( $current ) ) ) {
			self::use_widget( $active[0]['id'] );
			return array( 'success', __( 'Connected to Featherstar. Your widget is set and its reviews are downloaded.', 'featherstar-widget-for-google-reviews' ) );
		}
		return array( 'success', __( 'Connected to Featherstar. Choose your widget below, and change how it looks right here.', 'featherstar-widget-for-google-reviews' ) );
	}

	/** The fictional demo widgets (demo_en and the like), which a connected account's widget may replace. */
	private static function is_demo( $id ) {
		return 0 === strpos( $id, 'demo_' ) || 0 === strpos( $id, 'fs_demo_' );
	}

	/** Shows this widget on the site: saved as the form saves it (sanitize() downloads it), or downloaded again. */
	private static function use_widget( $id ) {
		if ( Featherstar_Plugin::default_widget_id() === $id ) {
			Featherstar_Snapshot::fetch( $id, true );
			return;
		}
		$settings              = get_option( Featherstar_Plugin::OPTION, array() );
		$settings              = is_array( $settings ) ? $settings : array();
		$settings['widget_id'] = $id;
		update_option( Featherstar_Plugin::OPTION, $settings );
	}

	/**
	 * Look and reviews: the settings, saved at Featherstar (the dashboard shows the same), which publishes the widget
	 * again; then this site downloads the new version.
	 */
	public static function handle_look() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'featherstar-widget-for-google-reviews' ) );
		}
		check_admin_referer( 'featherstar_look' );
		$id = Featherstar_Plugin::default_widget_id();
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is checked against its allowed values in look_config().
		$input = isset( $_POST['featherstar_look'] ) && is_array( $_POST['featherstar_look'] ) ? wp_unslash( $_POST['featherstar_look'] ) : array();
		// The values the form was printed with: only what was changed on this page is sent, so a change made meanwhile
		// in Featherstar's dashboard to another setting stays.
		$was = isset( $_POST['featherstar_look_was'] ) && is_string( $_POST['featherstar_look_was'] ) ? json_decode( wp_unslash( $_POST['featherstar_look_was'] ), true ) : null;
		// phpcs:enable
		$new    = self::look_config( $input );
		$old    = is_array( $was ) ? self::look_config( $was ) : array();
		$change = array();
		foreach ( $new as $key => $value ) {
			if ( ! array_key_exists( $key, $old ) || $old[ $key ] !== $value ) {
				$change[ $key ] = $value;
			}
		}
		// The “by Featherstar” link is this site's own setting (Credit link), not Featherstar's: it is saved here, and
		// only when the form had the box.
		$credit = null;
		if ( isset( $_POST['featherstar_look_credit'] ) ) {
			$want = empty( $input['show_credit'] ) ? 0 : 1;
			// A widget set without the link at Featherstar (a paid plan's option) gets it back there too, or the site
			// would have nothing to show.
			if ( $want && '0' === sanitize_key( wp_unslash( $_POST['featherstar_look_credit'] ) ) ) {
				$change['branding'] = true;
			}
			if ( $want !== ( Featherstar_Plugin::show_credit() ? 1 : 0 ) ) {
				$settings                = get_option( Featherstar_Plugin::OPTION, array() );
				$settings                = is_array( $settings ) ? $settings : array();
				$settings['show_credit'] = $want;
				update_option( Featherstar_Plugin::OPTION, $settings );
				// A choice was made, so the one-time question is not asked again.
				update_option( self::CREDIT_ASKED, 1, false );
				$credit = $want;
			}
		}
		if ( ! $change && null !== $credit ) {
			self::notice_later( 'success', $credit ? __( 'Saved. The “by Featherstar” link now shows below your reviews.', 'featherstar-widget-for-google-reviews' ) : __( 'Saved. The “by Featherstar” link no longer shows.', 'featherstar-widget-for-google-reviews' ), 'look' );
			wp_safe_redirect( self::url() . '#featherstar-look' );
			exit;
		}
		if ( ! $change ) {
			self::notice_later( 'info', __( 'Nothing was changed, so nothing was saved.', 'featherstar-widget-for-google-reviews' ), 'look' );
			wp_safe_redirect( self::url() . '#featherstar-look' );
			exit;
		}
		$r = Featherstar_Account::update_widget( $id, $change );
		if ( is_wp_error( $r ) ) {
			/* translators: %s: the reason */
			self::notice_later( 'error', sprintf( __( 'Not saved at Featherstar. %s', 'featherstar-widget-for-google-reviews' ), $r->get_error_message() ), 'look' );
		} elseif ( empty( $r['published'] ) ) {
			/* translators: %s: the reason */
			self::notice_later( 'warning', sprintf( __( 'Saved at Featherstar, but the widget could not be published again yet (%s). Click Refresh now in a few minutes.', 'featherstar-widget-for-google-reviews' ), isset( $r['error'] ) ? (string) $r['error'] : '' ), 'look' );
		} elseif ( ! Featherstar_Snapshot::fetch( $id, true ) ) {
			/* translators: %s: why the download failed and what to do */
			self::notice_later( 'warning', sprintf( __( 'Saved at Featherstar, but the new version could not be downloaded. %s', 'featherstar-widget-for-google-reviews' ), Featherstar_Snapshot::error_message( $id ) ), 'look' );
		} else {
			$snap = Featherstar_Snapshot::get( $id );
			if ( isset( $change['branding'] ) && empty( $snap['config']['branding'] ) ) {
				self::notice_later( 'warning', __( 'Saved at Featherstar, but the “by Featherstar” link cannot show for this widget: it is set up for a Wix site, where such links are not allowed.', 'featherstar-widget-for-google-reviews' ), 'look' );
			} else {
				self::notice_later( 'success', __( 'Saved at Featherstar. Your pages and the preview below show the new version.', 'featherstar-widget-for-google-reviews' ), 'look' );
			}
		}
		wp_safe_redirect( self::url() . '#featherstar-look' );
		exit;
	}

	/**
	 * The Look and reviews form as Featherstar names the settings. Each value is checked here, and again at Featherstar.
	 *
	 * @param array $in The form's values.
	 * @return array
	 */
	private static function look_config( $in ) {
		$c    = array();
		$pick = function ( $key, $allowed ) use ( $in, &$c ) {
			if ( isset( $in[ $key ] ) && is_string( $in[ $key ] ) && in_array( $in[ $key ], $allowed, true ) ) {
				$c[ $key ] = $in[ $key ];
			}
		};
		$pick( 'layout', Featherstar_Render::LAYOUTS );
		$pick( 'theme', Featherstar_Render::THEMES );
		$pick( 'lang', array_keys( self::LANG_NAMES ) );
		$pick( 'sort', array( 'newest', 'best' ) );
		if ( isset( $in['accent'] ) && is_string( $in['accent'] ) && preg_match( '/^#[0-9a-fA-F]{6}$/', $in['accent'] ) ) {
			$c['accent'] = strtolower( $in['accent'] );
		}
		if ( isset( $in['auto_lang'] ) && is_string( $in['auto_lang'] ) ) {
			$c['auto_lang'] = in_array( $in['auto_lang'], array( 'page', 'visitor' ), true ) ? $in['auto_lang'] : false;
		}
		if ( isset( $in['min_stars'] ) && is_numeric( $in['min_stars'] ) ) {
			$c['min_stars'] = max( 1, min( 5, (int) $in['min_stars'] ) );
		}
		if ( isset( $in['max'] ) && is_numeric( $in['max'] ) ) {
			$c['max'] = max( 1, min( 50, (int) $in['max'] ) );
		}
		// Ticked boxes only arrive ticked; the form shows all three, so a missing one was unticked.
		foreach ( array( 'only_with_text', 'show_reply', 'write_review' ) as $key ) {
			$c[ $key ] = ! empty( $in[ $key ] );
		}
		return $c;
	}

	/**
	 * When the owner comes back from Featherstar's window, or Featherstar's dashboard there says it published
	 * (assets/admin.js): downloads the widget again and says whether it changed, so the page reloads with it.
	 */
	public static function ajax_sync() {
		check_ajax_referer( 'featherstar_sync' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$id      = Featherstar_Plugin::default_widget_id();
		$before  = '' !== $id ? Featherstar_Snapshot::status( $id ) : null;
		$after   = '' !== $id ? Featherstar_Snapshot::fetch( $id, true ) : null;
		$was     = is_array( $before ) && isset( $before['data']['generated_at'] ) ? (string) $before['data']['generated_at'] : '';
		$now     = is_array( $after ) && isset( $after['generated_at'] ) ? (string) $after['generated_at'] : '';
		$changed = '' !== $now && $now !== $was;
		if ( $changed ) {
			self::notice_later( 'success', __( 'Your widget changed at Featherstar: this site downloaded the new version.', 'featherstar-widget-for-google-reviews' ) );
		}
		wp_send_json_success( array( 'changed' => $changed ) );
	}

	/** Before Featherstar → Review requests is printed: the pages' look. */
	public static function load_requests_page() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'requests_script' ) );
	}

	/** The email preview of Featherstar → Review requests, after orders. */
	public static function requests_script() {
		wp_enqueue_script( 'featherstar-requests', FEATHERSTAR_URL . 'assets/requests.js', array(), FEATHERSTAR_VERSION, array( 'in_footer' => true ) );
	}

	/**
	 * The plugins review requests work with, as found on this site: green when active, red when installed and
	 * switched off (a link to Plugins, for who may activate it). The ones that are not installed are named in one line.
	 */
	private static function plugins_html( $builders = false ) {
		if ( $builders ) {
			// Where the widget can be placed: the block editor always, and the page builders this site has. Divi and
			// Bricks come as themes too.
			$theme = strtolower( (string) get_template() );
			$known = array(
				'gutenberg'    => array( __( 'Block editor', 'featherstar-widget-for-google-reviews' ), true ),
				'elementor'    => array( 'Elementor', did_action( 'elementor/loaded' ) > 0 ),
				'divi-builder' => array( 'Divi', 'divi' === $theme || defined( 'ET_BUILDER_VERSION' ) ),
				'bb-plugin'    => array( 'Beaver Builder', class_exists( 'FLBuilder' ) ),
				'js_composer'  => array( 'WPBakery', defined( 'WPB_VC_VERSION' ) ),
				'bricks'       => array( 'Bricks', 'bricks' === $theme || defined( 'BRICKS_VERSION' ) ),
			);
		} else {
			$known = array(
				'woocommerce'                               => array( 'WooCommerce', class_exists( 'WooCommerce' ) ),
				'woocommerce-pdf-invoices-packing-slips'    => array( 'PDF Invoices & Packing Slips', function_exists( 'WPO_WCPDF' ) ),
				'ameliabooking'                             => array( 'Amelia', false ),
				'bookly-responsive-appointment-booking-tool' => array( 'Bookly', false ),
				'latepoint'                                 => array( 'LatePoint', false ),
			);
			foreach ( Featherstar_Booking_Requests::sources() as $source ) {
				foreach ( $known as $folder => $plugin ) {
					if ( $plugin[0] === $source->name ) {
						$known[ $folder ][1] = true;
					}
				}
			}
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$folders = array();
		foreach ( array_keys( get_plugins() ) as $file ) {
			$folders[ strtok( $file, '/' ) ] = true;
		}
		$html = '';
		$rest = array();
		foreach ( $known as $folder => $plugin ) {
			if ( $plugin[1] ) {
				/* translators: %s: a plugin's name */
				$html .= '<span class="fs-plugin" title="' . esc_attr( sprintf( __( '%s is active', 'featherstar-widget-for-google-reviews' ), $plugin[0] ) ) . '">' . esc_html( $plugin[0] ) . '</span>';
			} elseif ( isset( $folders[ $folder ] ) ) {
				/* translators: %s: a plugin's name */
				$label = sprintf( __( '%s: not active', 'featherstar-widget-for-google-reviews' ), $plugin[0] );
				$html .= current_user_can( 'activate_plugins' )
					? '<a class="fs-plugin fs-plugin-off" href="' . esc_url( admin_url( 'plugins.php?plugin_status=inactive' ) ) . '">' . esc_html( $label ) . '</a>'
					: '<span class="fs-plugin fs-plugin-off">' . esc_html( $label ) . '</span>';
			} else {
				$rest[] = $plugin[0];
			}
		}
		if ( $rest ) {
			/* translators: %s: a list of plugin names */
			$html .= '<span>' . esc_html( sprintf( __( 'Also works with %s.', 'featherstar-widget-for-google-reviews' ), implode( ', ', $rest ) ) ) . '</span>';
		}
		return '<p class="fs-plugins"><span>' . esc_html__( 'Found on this site:', 'featherstar-widget-for-google-reviews' ) . '</span>' . $html . '</p>';
	}

	/** The look of Featherstar's pages in the WordPress admin, like its own dashboard. */
	public static function styles() {
		wp_enqueue_style( 'featherstar-admin', FEATHERSTAR_URL . 'assets/admin.css', array(), FEATHERSTAR_VERSION );
	}

	public static function assets() {
		self::styles();
		wp_enqueue_script( 'featherstar-admin', FEATHERSTAR_URL . 'assets/admin.js', array(), FEATHERSTAR_VERSION, array( 'in_footer' => true ) );
	}

	/**
	 * Featherstar's dashboard, which this page opens in a window of its own: WordPress.org does not allow a service's
	 * pages inside the WordPress admin. There the user signs in with Google (which creates a free account), creates or
	 * picks a widget and sends it back to this page: "wp" is the way back, with a nonce. The admin language picks the
	 * dashboard's language where Featherstar has it.
	 *
	 * @param string $widget The widget this site shows now, which the dashboard opens ready to change.
	 */
	private static function connect_url( $widget = '' ) {
		$args = array(
			'wp'   => add_query_arg(
				array(
					self::CONNECT => '1',
					'_wpnonce'    => wp_create_nonce( self::CONNECT ),
				),
				self::url()
			),
			'ref'  => 'wp-plugin',
			'lang' => substr( get_user_locale(), 0, 2 ),
		);
		if ( '' !== $widget ) {
			$args['widget'] = $widget;
		}
		return untrailingslashit( FEATHERSTAR_APP ) . '/?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * The way back from Featherstar's dashboard, in the window it ran in: ?featherstar_connect=1&_wpnonce=…&widget=w_….
	 * Saves the widget ID as the form does (sanitize() downloads the widget), or downloads it again when it is the one
	 * already set and was changed there. Then the window shows this page, whose script tells the page that opened the
	 * window to reload, and closes it (assets/admin.js). The result is a notice on the next load, as after Refresh now.
	 */
	private static function connect_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the nonce is verified right below.
		if ( ! isset( $_GET[ self::CONNECT ] ) ) {
			return;
		}
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		$id    = isset( $_GET['widget'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['widget'] ) ) ) : '';
		// phpcs:enable
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, self::CONNECT ) ) {
			$result = 'connect_expired';
		} elseif ( ! Featherstar_Snapshot::valid_id( $id ) ) {
			$result = 'connect_bad';
		} else {
			self::use_widget( $id );
			$result = Featherstar_Snapshot::status( $id ) && ! Featherstar_Snapshot::last_error( $id ) ? 'connected' : 'connect_failed';
		}
		set_transient( self::refreshed_key(), $result, MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( self::RETURNED, '1', self::url() ) );
		exit;
	}

	/**
	 * The notice after Refresh now or after a widget came back from Featherstar's dashboard.
	 *
	 * @param string $result What happened: ok, failed, connected, connect_failed, connect_bad or connect_expired.
	 * @param string $id     The widget ID set now.
	 * @param bool   $copy   Whether a downloaded copy of the widget is stored.
	 * @return array The notice type (success, warning, error) and the message.
	 */
	private static function result_notice( $result, $id, $copy ) {
		switch ( $result ) {
			case 'ok':
				return array( 'success', __( 'Reviews refreshed.', 'featherstar-widget-for-google-reviews' ) );
			case 'connected':
				return array( 'success', __( 'Your widget from Featherstar is saved and its reviews are downloaded.', 'featherstar-widget-for-google-reviews' ) );
			case 'connect_failed':
				/* translators: %s: why the download failed and what to do */
				return array( 'warning', sprintf( __( 'Your widget from Featherstar is saved, but it could not be downloaded. %s', 'featherstar-widget-for-google-reviews' ), Featherstar_Snapshot::error_message( $id ) ) );
			case 'connect_bad':
				return array( 'error', __( 'Featherstar sent back no widget ID, so nothing was saved. Try again.', 'featherstar-widget-for-google-reviews' ) );
			case 'connect_expired':
				return array( 'error', __( 'The way back from Featherstar had expired, so nothing was saved. Open Featherstar again from this page.', 'featherstar-widget-for-google-reviews' ) );
		}
		/* translators: %s: why the download failed and what to do */
		$message = sprintf( __( 'Refresh failed. %s', 'featherstar-widget-for-google-reviews' ), Featherstar_Snapshot::error_message( $id ) );
		if ( $copy ) {
			$message .= ' ' . __( 'Your pages keep showing the last copy for up to 14 days after it was downloaded.', 'featherstar-widget-for-google-reviews' );
		}
		return array( 'error', $message );
	}

	/**
	 * Featherstar → Review requests: after orders (WooCommerce) and after appointments (Amelia, Bookly, LatePoint), as
	 * tabs when the site has both and the user may set up both.
	 */
	public static function requests_page() {
		$orders       = class_exists( 'WooCommerce' ) && class_exists( 'Featherstar_Review_Requests' ) && current_user_can( 'manage_woocommerce' );
		$appointments = Featherstar_Booking_Requests::sources() && current_user_can( 'manage_options' );
		if ( ! $orders && ! $appointments ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which tab to show.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$show = $appointments && ( ! $orders || self::APPOINTMENTS === $tab ) ? self::APPOINTMENTS : '';
		echo '<div class="wrap featherstar-admin"><div class="fs-head"><span class="fs-logo" aria-hidden="true"></span><div><h1>' . esc_html__( 'Google review requests', 'featherstar-widget-for-google-reviews' ) . '</h1></div>' . wp_kses_post( self::help_link() ) . '</div>';
		// WordPress moves the notices of the page to this mark.
		echo '<hr class="wp-header-end">';
		// The settings for requests after appointments are saved through options.php. Outside the Settings menu,
		// WordPress leaves showing "Settings saved." and any error to the page.
		settings_errors();
		self::rate_question();
		echo wp_kses_post( self::plugins_html() );
		if ( $orders && $appointments ) {
			$tabs = array(
				''                 => __( 'After orders', 'featherstar-widget-for-google-reviews' ),
				self::APPOINTMENTS => __( 'After appointments', 'featherstar-widget-for-google-reviews' ),
			);
			echo '<nav class="fs-tabs">';
			foreach ( $tabs as $key => $label ) {
				if ( $key === $show ) {
					echo '<a href="' . esc_url( self::url( self::REQUESTS, $key ) ) . '" class="fs-tab fs-tab-on" aria-current="page">' . esc_html( $label ) . '</a>';
				} else {
					echo '<a href="' . esc_url( self::url( self::REQUESTS, $key ) ) . '" class="fs-tab">' . esc_html( $label ) . '</a>';
				}
			}
			echo '</nav>';
		}
		if ( self::APPOINTMENTS === $show ) {
			Featherstar_Booking_Requests::page();
		} else {
			Featherstar_Review_Requests::page();
		}
		echo '</div>';
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$id      = Featherstar_Plugin::default_widget_id();
		$status  = $id ? Featherstar_Snapshot::status( $id ) : null;
		$preview = '';
		if ( $status && 'active' === ( $status['data']['status'] ?? '' ) ) {
			// The preview: the widget as on the site, drawn by the same script. A copy older than a day is downloaded
			// again first, as on a page, so the Status below then shows the new one.
			$snap = Featherstar_Snapshot::get( $id );
			if ( $snap && 'active' === ( $snap['status'] ?? '' ) ) {
				$preview = Featherstar_Render::widget( $id, array( 'preview' => true ) );
			}
			$status = Featherstar_Snapshot::status( $id );
		}
		// The connected account's widgets, asked of Featherstar on each load, so this page shows what its dashboard shows.
		$widgets = Featherstar_Account::get() ? Featherstar_Account::widgets() : null;
		// Read after widgets(), which keeps the account's email and plan, or ends a connection Featherstar refused.
		$account = Featherstar_Account::get();
		$lost    = $account ? null : Featherstar_Account::lost();
		$failed  = $account && is_wp_error( $widgets ) ? $widgets->get_error_message() : '';
		$widgets = is_array( $widgets ) ? $widgets : null;
		$mine    = null;
		foreach ( $widgets ? $widgets : array() as $w ) {
			if ( isset( $w['id'] ) && $w['id'] === $id ) {
				$mine = $w;
			}
		}
		// The window Featherstar's dashboard or sign-in sent the user back to (connect_return(), oauth_return()). It shows
		// the result too, but leaves it for the page that opened the window, which reloads.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only changes what is shown.
		$returned = isset( $_GET[ self::RETURNED ] );
		// Connected, and the account has no widget yet: that window goes on to Featherstar's dashboard to create one.
		$continue = $returned && isset( $_GET[ self::NEXT ] ) ? self::connect_url() : '';
		// phpcs:enable
		$refreshed = get_transient( self::refreshed_key() );
		if ( false !== $refreshed && ! $returned ) {
			delete_transient( self::refreshed_key() );
		}
		$look_notice = is_array( $refreshed ) && isset( $refreshed[2] ) && 'look' === $refreshed[2] ? $refreshed : null;
		// Says why the last download failed, unless a notice on this page has just said it.
		$just_said = in_array( $refreshed, array( 'failed', 'connect_failed' ), true )
			|| ( $look_notice && 'warning' === $look_notice[0] )
			|| in_array( 'fetch_failed', wp_list_pluck( get_settings_errors( 'featherstar' ), 'code' ), true );
		$problem   = $id && ! $just_said && Featherstar_Snapshot::last_error( $id ) ? Featherstar_Snapshot::error_message( $id ) : '';
		// The widget carries the "by Featherstar" link at Featherstar: always on the Free plan, a choice on Pro. Without
		// it the setting below has no effect.
		$active   = $status && 'active' === ( $status['data']['status'] ?? '' );
		$branding = ! $status || ! isset( $status['data']['config'] ) || ! array_key_exists( 'branding', (array) $status['data']['config'] ) || ! empty( $status['data']['config']['branding'] );
		$free     = ! $account || ! isset( $account['plan'] ) || 'free' === $account['plan'];
		?>
		<div class="wrap featherstar-admin" data-featherstar-page="<?php echo esc_url( self::url() ); ?>"<?php echo $returned ? ' data-featherstar-returned' : ''; ?><?php echo '' !== $continue ? ' data-featherstar-continue="' . esc_url( $continue ) . '"' : ''; ?><?php echo '' !== $id ? ' data-featherstar-sync="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-featherstar-nonce="' . esc_attr( wp_create_nonce( 'featherstar_sync' ) ) . '"' : ''; ?> data-featherstar-app="<?php echo esc_attr( self::app_origin() ); ?>">
			<div class="fs-head">
				<span class="fs-logo" aria-hidden="true"></span>
				<div>
					<h1>Featherstar</h1>
					<p><?php esc_html_e( 'Show your Google reviews on your site. Reviews are downloaded to this site once a day and printed as real HTML, so pages never wait for an outside server.', 'featherstar-widget-for-google-reviews' ); ?></p>
				</div>
				<?php echo wp_kses_post( self::help_link() ); ?>
			</div>
			<?php // WordPress moves the notices of the page to this mark. ?>
			<hr class="wp-header-end">
			<?php
			// "Settings saved." or why the widget could not be downloaded. Outside the Settings menu, WordPress leaves this to the page.
			settings_errors();
			if ( false !== $refreshed && ! $look_notice ) {
				list( $type, $message ) = is_array( $refreshed ) ? $refreshed : self::result_notice( (string) $refreshed, $id, (bool) $status );
				echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
			}
			echo '<div class="fs-grid' . ( '' !== $preview ? ' fs-has-side' : '' ) . '"><div class="fs-main">';
			self::account_box( $account, $lost, $failed, $id );
			// Asked once a real widget shows (not for the fictional demo), when it carries the link and the site has not said yes.
			if ( $active && $branding && $free && ! self::is_demo( $id ) && ! Featherstar_Plugin::show_credit() && ! get_option( self::CREDIT_ASKED ) ) {
				self::credit_question();
			} elseif ( ! $returned ) {
				self::rate_question();
			}
			?>
			<div class="fs-card">
			<form method="post" action="options.php">
				<?php settings_fields( 'featherstar' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="featherstar-widget-id"><?php echo null !== $widgets ? esc_html__( 'Widget', 'featherstar-widget-for-google-reviews' ) : esc_html__( 'Widget ID', 'featherstar-widget-for-google-reviews' ); ?></label></th>
						<td><?php self::widget_field( $widgets, $id, (bool) $mine ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Credit link', 'featherstar-widget-for-google-reviews' ); ?></th>
						<td>
							<?php if ( ! $branding ) : ?>
								<?php if ( Featherstar_Plugin::show_credit() ) : // Kept for a widget that carries the link again later. ?>
									<input type="hidden" name="<?php echo esc_attr( Featherstar_Plugin::OPTION ); ?>[show_credit]" value="1">
								<?php endif; ?>
								<p style="margin-top:0"><?php esc_html_e( 'Your widget is set without the “by Featherstar” link at Featherstar (a Pro plan option), so it never shows.', 'featherstar-widget-for-google-reviews' ); ?><?php echo $mine && isset( $mine['status'] ) && 'active' === $mine['status'] && ! self::credit_fixed( $mine ) ? ' ' . esc_html__( 'To show it, tick it under Look and reviews → Also show.', 'featherstar-widget-for-google-reviews' ) : ''; ?></p>
							<?php else : ?>
								<label for="featherstar-show-credit">
									<input name="<?php echo esc_attr( Featherstar_Plugin::OPTION ); ?>[show_credit]" id="featherstar-show-credit" type="checkbox" value="1" <?php checked( Featherstar_Plugin::show_credit() ); ?>>
									<?php esc_html_e( 'Show a small “by Featherstar” link below the reviews', 'featherstar-widget-for-google-reviews' ); ?>
								</label>
								<p class="description"><?php echo $free ? esc_html__( 'The link helps Featherstar stay free. It is off unless you tick this box, and nothing else changes either way.', 'featherstar-widget-for-google-reviews' ) : esc_html__( 'Off unless you tick this box. Nothing else changes either way.', 'featherstar-widget-for-google-reviews' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<?php if ( $id ) : ?>
				<hr class="fs-rule">
				<div class="fs-status">
				<div>
				<?php if ( $status && isset( $status['data']['source'] ) ) : ?>
					<?php if ( 'active' !== ( isset( $status['data']['status'] ) ? $status['data']['status'] : '' ) ) : ?>
						<p><span class="fs-dot fs-off"></span><?php esc_html_e( 'This widget is paused at Featherstar, so your pages show no reviews.', 'featherstar-widget-for-google-reviews' ); ?></p>
					<?php else : ?>
						<p>
							<span class="fs-dot"></span>
							<?php
							printf(
								/* translators: 1: business name, 2: review count, 3: date */
								esc_html__( '%1$s · %2$s reviews · last downloaded %3$s', 'featherstar-widget-for-google-reviews' ),
								'<strong>' . esc_html( (string) $status['data']['source']['name'] ) . '</strong>',
								esc_html( number_format_i18n( (int) $status['data']['source']['total'] ) ),
								esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $status['fetched_at'] ) )
							);
							?>
						</p>
					<?php endif; ?>
					<?php if ( $problem ) : ?>
						<p class="notice notice-warning inline"><?php echo esc_html( sprintf( /* translators: %s: why the download failed and what to do */ __( 'Last refresh problem: %s', 'featherstar-widget-for-google-reviews' ), $problem ) ); ?></p>
					<?php endif; ?>
				<?php elseif ( $problem ) : ?>
					<p class="notice notice-error inline"><?php echo esc_html( sprintf( /* translators: %s: why the download failed and what to do */ __( 'Not downloaded. %s', 'featherstar-widget-for-google-reviews' ), $problem ) ); ?></p>
				<?php else : ?>
					<p><span class="fs-dot fs-off"></span><?php esc_html_e( 'Not downloaded yet.', 'featherstar-widget-for-google-reviews' ); ?></p>
				<?php endif; ?>
				</div>
				<form class="fs-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="featherstar_refresh">
					<?php wp_nonce_field( 'featherstar_refresh' ); ?>
					<?php submit_button( __( 'Refresh now', 'featherstar-widget-for-google-reviews' ), 'secondary', 'featherstar-refresh', false ); ?>
					<a class="button" href="<?php echo esc_url( self::connect_url( $id ) ); ?>" target="_blank" rel="noopener" data-featherstar-open><?php esc_html_e( 'Edit at Featherstar', 'featherstar-widget-for-google-reviews' ); ?></a>
				</form>
				</div>
			<?php endif; ?>
			</div>

			<?php
			if ( $mine && isset( $mine['status'] ) && 'active' === $mine['status'] ) {
				self::look_form( $mine, $account, $look_notice, (bool) $branding );
			} elseif ( $look_notice ) {
				// The widget was changed or disconnected meanwhile: the result of the save still shows.
				echo '<div class="notice notice-' . esc_attr( $look_notice[0] ) . ' inline"><p>' . esc_html( $look_notice[1] ) . '</p></div>';
			}
			?>

			<?php if ( $id ) : ?>
				<div class="fs-card">
					<h2><?php esc_html_e( 'Add it to a page', 'featherstar-widget-for-google-reviews' ); ?></h2>
					<?php echo wp_kses_post( self::plugins_html( true ) ); ?>
					<p class="fs-sub"><?php esc_html_e( 'Each of these has the settings of Look and reviews. In the block, the Elementor widget and the sidebar widget, saving the page saves them to the widget at Featherstar too, unless you switch that off there. A shortcode’s options change only the place where it stands.', 'featherstar-widget-for-google-reviews' ); ?></p>
					<ul class="ul-disc">
						<li><?php echo wp_kses( __( '<strong>Block editor:</strong> add the “Featherstar Reviews” block and choose the widget and its settings in the block’s panel.', 'featherstar-widget-for-google-reviews' ), array( 'strong' => array() ) ); ?></li>
						<li><?php echo wp_kses( __( '<strong>Elementor:</strong> search for “Google Reviews” in the widget panel, drop it on the page and choose the widget and its settings in Elementor’s panel.', 'featherstar-widget-for-google-reviews' ), array( 'strong' => array() ) ); ?></li>
						<li><?php echo wp_kses( __( '<strong>Divi, Beaver Builder, WPBakery, Bricks and other page builders:</strong> paste the shortcode into a Shortcode, Code or Text module.', 'featherstar-widget-for-google-reviews' ), array( 'strong' => array() ) ); ?></li>
						<li><?php echo wp_kses( __( '<strong>Sidebar or footer:</strong> the block, or the “Featherstar Reviews” widget on a site with classic widgets.', 'featherstar-widget-for-google-reviews' ), array( 'strong' => array() ) ); ?></li>
					</ul>
					<p><code>[featherstar]</code> <code>[featherstar layout="carousel" max="6"]</code> <code>[featherstar layout="badge" theme="dark"]</code> <code>[featherstar min_stars="4" sort="best" show_reply="no"]</code></p>
				</div>
			<?php endif; ?>
			</div>

			<?php if ( '' !== $preview ) : ?>
				<div class="fs-side"><div class="fs-card">
				<h2><?php esc_html_e( 'Preview', 'featherstar-widget-for-google-reviews' ); ?></h2>
				<p class="fs-sub">
					<?php
					if ( $mine ) {
						esc_html_e( 'Your widget as it shows on your pages. When you change it above, or at Featherstar, this preview shows the new version.', 'featherstar-widget-for-google-reviews' );
					} else {
						esc_html_e( 'Your widget as set at Featherstar. To change its layout, look or reviews, click Edit at Featherstar: when you save there, this preview shows the new version.', 'featherstar-widget-for-google-reviews' );
					}
					?>
				</p>
				<?php // admin.css: position:relative keeps a popup or a floating badge inside the box; min-height leaves room for it. ?>
				<div class="featherstar-admin-preview">
					<?php echo $preview; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by Featherstar_Render. ?>
				</div>
				<?php if ( $mine && isset( $mine['status'] ) && 'active' === $mine['status'] ) : ?>
					<?php // For admin.js: the preview follows Look and reviews before it is saved. ?>
					<p class="fs-unsaved" hidden><?php esc_html_e( 'Not saved yet: this is how it will look. Click Save at Featherstar to show it on your pages. Reviews that the saved settings leave out appear after saving.', 'featherstar-widget-for-google-reviews' ); ?></p>
					<?php // For admin.js: said when a changed setting leaves the preview as it was, with the reason for that setting. ?>
					<p class="fs-unsaved fs-same" hidden
						data-lang="<?php esc_attr_e( 'The preview looks the same: its texts follow this page or your browser while Language is set to do so. The language chosen here shows when Language is “One fixed language”, and to visitors whose language the widget has no translation for.', 'featherstar-widget-for-google-reviews' ); ?>"
						data-min_stars="<?php esc_attr_e( 'The preview looks the same: every review in it has at least this many stars. Reviews that the saved settings leave out appear after saving.', 'featherstar-widget-for-google-reviews' ); ?>"
						data-max="<?php esc_attr_e( 'The preview looks the same: there are no more reviews to show than before. Reviews that the saved settings leave out appear after saving.', 'featherstar-widget-for-google-reviews' ); ?>"
						data-sort="<?php esc_attr_e( 'The preview looks the same: these reviews come in the same order either way.', 'featherstar-widget-for-google-reviews' ); ?>"
						data-other="<?php esc_attr_e( 'The preview looks the same: with these reviews and this layout, the setting makes no visible difference.', 'featherstar-widget-for-google-reviews' ); ?>"></p>
					<script type="application/json" id="featherstar-preview-data"><?php echo Featherstar_Render::preview_json( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON made safe for a script element by wp_json_encode() flags. ?></script>
				<?php endif; ?>
				</div></div>
			<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Asks once whether to show the "by Featherstar" link, with two equal answers and nothing chosen in advance: the
	 * link stays off until the site owner says yes (WordPress.org's rule for credits). Free plan only.
	 */
	private static function credit_question() {
		?>
		<div class="fs-card">
			<h2><?php esc_html_e( 'Show a small “by Featherstar” link below your reviews?', 'featherstar-widget-for-google-reviews' ); ?></h2>
			<p><?php esc_html_e( 'The link helps Featherstar stay free. It is one line of small text under the widget, to featherstar.app. Nothing else changes either way, and you can change your mind any time under Credit link.', 'featherstar-widget-for-google-reviews' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fs-actions">
				<input type="hidden" name="action" value="featherstar_credit">
				<?php wp_nonce_field( 'featherstar_credit' ); ?>
				<button type="submit" name="choice" value="yes" class="button button-primary"><?php esc_html_e( 'Yes, show the link', 'featherstar-widget-for-google-reviews' ); ?></button>
				<button type="submit" name="choice" value="no" class="button"><?php esc_html_e( 'No thanks', 'featherstar-widget-for-google-reviews' ); ?></button>
			</form>
		</div>
		<?php
	}

	/** The Connect Featherstar link: a window of its own (admin.js) that goes on to Featherstar's sign-in. */
	private static function connect_account_url() {
		return add_query_arg(
			array(
				'action'   => 'featherstar_connect_account',
				'_wpnonce' => wp_create_nonce( 'featherstar_connect_account' ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * The connected Featherstar account with Disconnect, or the way to connect one. Sites that Featherstar cannot send a
	 * sign-in back to (plain http) get the dashboard's window instead, which sends a widget back without a connection.
	 *
	 * @param array|null  $account The connection.
	 * @param string|null $lost    The email of a connection Featherstar no longer accepts.
	 * @param string      $failed  Why the widgets could not be loaded, or ''.
	 * @param string      $id      The widget ID set now.
	 */
	private static function account_box( $account, $lost, $failed, $id ) {
		if ( $account ) {
			$plans = array(
				'free'   => __( 'Free plan', 'featherstar-widget-for-google-reviews' ),
				'pro'    => __( 'Pro plan', 'featherstar-widget-for-google-reviews' ),
				'agency' => __( 'Agency plan', 'featherstar-widget-for-google-reviews' ),
			);
			$email = isset( $account['email'] ) ? (string) $account['email'] : '';
			$plan  = isset( $account['plan'] ) && isset( $plans[ $account['plan'] ] ) ? $plans[ $account['plan'] ] : '';
			?>
			<div class="fs-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fs-account">
					<input type="hidden" name="action" value="featherstar_disconnect">
					<?php wp_nonce_field( 'featherstar_disconnect' ); ?>
					<span>
						<span class="fs-dot"></span>
						<?php
						if ( '' !== $email ) {
							/* translators: %s: email address of the Featherstar account */
							printf( esc_html__( 'Connected to Featherstar as %s', 'featherstar-widget-for-google-reviews' ), '<strong>' . esc_html( $email ) . '</strong>' );
						} else {
							esc_html_e( 'Connected to Featherstar', 'featherstar-widget-for-google-reviews' );
						}
						if ( '' !== $plan ) {
							echo '<span class="fs-chip">' . esc_html( $plan ) . '</span>';
						}
						?>
					</span>
					<span class="fs-actions">
						<a class="button button-small" href="<?php echo esc_url( self::connect_url( $id ) ); ?>" target="_blank" rel="noopener" data-featherstar-open><?php esc_html_e( 'Open Featherstar', 'featherstar-widget-for-google-reviews' ); ?></a>
						<?php submit_button( __( 'Disconnect', 'featherstar-widget-for-google-reviews' ), 'secondary small', 'featherstar-disconnect', false ); ?>
					</span>
				</form>
				<?php if ( '' !== $failed ) : ?>
					<p class="notice notice-warning inline"><?php echo esc_html( sprintf( /* translators: %s: the reason */ __( 'Your widgets could not be loaded from Featherstar. %s', 'featherstar-widget-for-google-reviews' ), $failed ) ); ?></p>
				<?php endif; ?>
			</div>
			<?php
			return;
		}
		if ( null !== $lost ) {
			$text = '' !== $lost
				/* translators: %s: email address of the Featherstar account */
				? sprintf( __( 'The connection to Featherstar (%s) has ended: it was disconnected at Featherstar, or not used for 90 days. Your widget stays on your pages. Connect again to choose it and change its look here.', 'featherstar-widget-for-google-reviews' ), $lost )
				: __( 'The connection to Featherstar has ended: it was disconnected at Featherstar, or not used for 90 days. Your widget stays on your pages. Connect again to choose it and change its look here.', 'featherstar-widget-for-google-reviews' );
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $text ) . '</p></div>';
		}
		if ( ! Featherstar_Account::can_connect() ) {
			if ( '' === $id ) {
				?>
				<div class="fs-card">
					<h2><?php esc_html_e( 'Create your free widget', 'featherstar-widget-for-google-reviews' ); ?></h2>
					<p><?php esc_html_e( 'Featherstar opens in a new window. Sign in with Google, which creates your free account if you have none, connect your Google Business Profile and choose how the reviews look. Your widget then comes back to this page by itself, with no ID to copy.', 'featherstar-widget-for-google-reviews' ); ?></p>
					<p><a class="button button-primary button-hero" href="<?php echo esc_url( self::connect_url() ); ?>" target="_blank" rel="noopener" data-featherstar-open><?php esc_html_e( 'Create your free widget', 'featherstar-widget-for-google-reviews' ); ?></a></p>
					<p class="description"><?php esc_html_e( 'Already have a widget at Featherstar? Click the button and pick it there, or paste its ID below.', 'featherstar-widget-for-google-reviews' ); ?></p>
				</div>
				<?php
			}
			return;
		}
		?>
		<div class="fs-card">
			<?php if ( '' === $id ) : ?>
				<h2><?php esc_html_e( 'Create your free widget', 'featherstar-widget-for-google-reviews' ); ?></h2>
				<p><?php esc_html_e( 'Featherstar opens in a new window. Sign in with Google, which creates your free account if you have none, and allow this site to use your widgets. Then connect your Google Business Profile there and create your widget: it comes back to this page by itself, with no ID to copy. After that you choose your widget and change how it looks right here.', 'featherstar-widget-for-google-reviews' ); ?></p>
				<p><a class="button button-primary button-hero" href="<?php echo esc_url( self::connect_account_url() ); ?>" target="_blank" rel="noopener" data-featherstar-open><?php esc_html_e( 'Create your free widget', 'featherstar-widget-for-google-reviews' ); ?></a></p>
			<?php else : ?>
				<h2><?php esc_html_e( 'Connect your Featherstar account', 'featherstar-widget-for-google-reviews' ); ?></h2>
				<p><?php esc_html_e( 'Choose your widget from a list and change how it looks right here, with no ID to copy: the changes are saved at Featherstar, so its dashboard shows the same. Featherstar opens in a new window, where you sign in and allow this site to use your widgets.', 'featherstar-widget-for-google-reviews' ); ?></p>
				<p><a class="button button-primary" href="<?php echo esc_url( self::connect_account_url() ); ?>" target="_blank" rel="noopener" data-featherstar-open><?php esc_html_e( 'Connect Featherstar', 'featherstar-widget-for-google-reviews' ); ?></a></p>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'This site gets access to your widgets only: it cannot reply to reviews, see your other Featherstar data or change your plan. No password is stored here, and you can disconnect it at any time.', 'featherstar-widget-for-google-reviews' ); ?></p>
		</div>
		<?php
	}

	/**
	 * The widget to show: a list of the connected account's widgets, or the widget ID as text.
	 *
	 * @param array|null $widgets The account's widgets, or null when not connected or not loaded.
	 * @param string     $id      The widget ID set now.
	 * @param bool       $mine    Whether it is one of the account's.
	 */
	private static function widget_field( $widgets, $id, $mine ) {
		$name = Featherstar_Plugin::OPTION;
		if ( $widgets ) {
			?>
			<div class="fs-pick">
			<select name="<?php echo esc_attr( $name ); ?>[widget_id]" id="featherstar-widget-id">
				<?php if ( '' === $id ) : ?>
					<option value=""><?php esc_html_e( '— Choose a widget —', 'featherstar-widget-for-google-reviews' ); ?></option>
				<?php endif; ?>
				<?php foreach ( $widgets as $w ) : ?>
					<?php if ( isset( $w['id'] ) && Featherstar_Snapshot::valid_id( $w['id'] ) ) : ?>
						<option value="<?php echo esc_attr( $w['id'] ); ?>" <?php selected( $w['id'], $id ); ?>><?php echo esc_html( self::widget_label( $w ) ); ?></option>
					<?php endif; ?>
				<?php endforeach; ?>
				<?php if ( '' !== $id && ! $mine ) : ?>
					<?php /* translators: %s: a widget ID */ ?>
					<option value="<?php echo esc_attr( $id ); ?>" selected><?php echo esc_html( sprintf( __( '%s (not in this Featherstar account)', 'featherstar-widget-for-google-reviews' ), $id ) ); ?></option>
				<?php endif; ?>
			</select>
			<a class="button" href="<?php echo esc_url( self::connect_url() ); ?>" target="_blank" rel="noopener" data-featherstar-open><?php esc_html_e( 'Link a widget', 'featherstar-widget-for-google-reviews' ); ?></a>
			</div>
			<p class="description"><?php esc_html_e( 'The list has the widgets of your Featherstar account. Link a widget opens Featherstar, where you choose any of your widgets, or create a new one, and send it to this site.', 'featherstar-widget-for-google-reviews' ); ?></p>
			<details>
				<summary><?php esc_html_e( 'Use a widget ID instead', 'featherstar-widget-for-google-reviews' ); ?></summary>
				<p><input name="<?php echo esc_attr( $name ); ?>[widget_id_other]" type="text" class="regular-text code" placeholder="w_…" aria-label="<?php esc_attr_e( 'Widget ID', 'featherstar-widget-for-google-reviews' ); ?>"></p>
				<p class="description"><?php esc_html_e( 'A widget from another Featherstar account, or demo_en for fictional demo reviews.', 'featherstar-widget-for-google-reviews' ); ?></p>
			</details>
			<?php
			return;
		}
		if ( null !== $widgets ) {
			// Connected, and the account has no widget yet.
			?>
			<p style="margin-top:0"><?php esc_html_e( 'Your Featherstar account has no widget yet.', 'featherstar-widget-for-google-reviews' ); ?> <a class="button button-primary" href="<?php echo esc_url( self::connect_url() ); ?>" target="_blank" rel="noopener" data-featherstar-open><?php esc_html_e( 'Create your widget', 'featherstar-widget-for-google-reviews' ); ?></a></p>
			<p><input name="<?php echo esc_attr( $name ); ?>[widget_id]" id="featherstar-widget-id" type="text" class="regular-text code" value="<?php echo esc_attr( $id ); ?>" placeholder="w_…"></p>
			<p class="description"><?php esc_html_e( 'Or enter a widget ID. To try the plugin right now, enter demo_en (fictional demo reviews).', 'featherstar-widget-for-google-reviews' ); ?></p>
			<?php
			return;
		}
		?>
		<input name="<?php echo esc_attr( $name ); ?>[widget_id]" id="featherstar-widget-id" type="text" class="regular-text code" value="<?php echo esc_attr( $id ); ?>" placeholder="w_…">
		<p class="description">
			<?php
			printf(
				/* translators: %s: link to the Featherstar dashboard */
				esc_html__( 'Filled in when you send a widget here from Featherstar. You can also copy its ID at %s and paste it. To try the plugin right now, enter demo_en (fictional demo reviews).', 'featherstar-widget-for-google-reviews' ),
				'<a href="https://featherstar.app/" target="_blank" rel="noopener">featherstar.app</a>'
			);
			?>
		</p>
		<?php
	}

	/** A widget in the list: its business, its layout, and whether it is paused. */
	public static function widget_label( $w ) {
		$layouts = Featherstar_Render::layout_options();
		$label   = isset( $w['title'] ) && '' !== (string) $w['title'] ? (string) $w['title'] : (string) $w['id'];
		$layout  = isset( $w['config']['layout'] ) && is_string( $w['config']['layout'] ) && '' !== $w['config']['layout'] && isset( $layouts[ $w['config']['layout'] ] ) ? $layouts[ $w['config']['layout'] ] : '';
		if ( '' !== $layout ) {
			$label .= ' · ' . $layout;
		}
		if ( isset( $w['status'] ) && 'active' !== $w['status'] ) {
			$label .= ' · ' . __( 'paused', 'featherstar-widget-for-google-reviews' );
		}
		return $label;
	}

	/**
	 * Whether Featherstar leaves the “by Featherstar” link out of a widget that has it switched on (a widget set up
	 * for a Wix site, where such marks are not allowed): then this site cannot bring it back.
	 * Only asked for a widget whose downloaded version carries no link.
	 *
	 * @param array $w The widget, with its settings as Featherstar keeps them.
	 */
	private static function credit_fixed( $w ) {
		$c = isset( $w['config'] ) && is_array( $w['config'] ) ? $w['config'] : array();
		return ! array_key_exists( 'branding', $c ) || ! empty( $c['branding'] );
	}

	/**
	 * Look and reviews: the widget's main settings, saved at Featherstar (handle_look()). The rest (styles, rounded
	 * corners, privacy mode and more) is in Featherstar's dashboard.
	 *
	 * @param array      $w       The widget, with its settings as Featherstar keeps them.
	 * @param array|null $account The connection, for the plan.
	 * @param array|null $notice   The result of the last save: type and message.
	 * @param bool       $branding Whether the widget carries the “by Featherstar” link, so the site can show it.
	 */
	private static function look_form( $w, $account, $notice, $branding = false ) {
		$c   = isset( $w['config'] ) && is_array( $w['config'] ) ? $w['config'] : array();
		$get = function ( $key, $fallback ) use ( $c ) {
			return isset( $c[ $key ] ) ? $c[ $key ] : $fallback;
		};
		// The form's values as the browser sends them back: unticked boxes are left out.
		$auto   = $get( 'auto_lang', false );
		$values = array(
			'layout'    => (string) $get( 'layout', 'grid' ),
			'theme'     => (string) $get( 'theme', 'light' ),
			'accent'    => self::hex6( (string) $get( 'accent', '#1d4f7a' ) ),
			'auto_lang' => in_array( $auto, array( 'page', 'visitor' ), true ) ? $auto : 'off',
			'lang'      => (string) $get( 'lang', 'en' ),
			'min_stars' => (string) (int) $get( 'min_stars', 1 ),
			'max'       => (string) (int) $get( 'max', 12 ),
			'sort'      => (string) $get( 'sort', 'newest' ),
		);
		foreach ( array( 'only_with_text' => false, 'show_reply' => true, 'write_review' => true ) as $key => $default ) {
			if ( $get( $key, $default ) ) {
				$values[ $key ] = '1';
			}
		}
		$layouts = Featherstar_Render::layout_options();
		$themes  = Featherstar_Render::theme_options();
		unset( $layouts[''], $themes[''] );
		$free = ! $account || ! isset( $account['plan'] ) || 'free' === $account['plan'];
		$n    = 'featherstar_look';
		?>
		<div class="fs-card">
		<h2 id="featherstar-look"><?php esc_html_e( 'Look and reviews', 'featherstar-widget-for-google-reviews' ); ?></h2>
		<p class="fs-sub"><?php esc_html_e( 'Saved at Featherstar, so its dashboard shows the same, and on your pages right away. Styles, rounded corners, privacy mode and the other options are under Edit at Featherstar.', 'featherstar-widget-for-google-reviews' ); ?></p>
		<?php if ( $notice ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notice[0] ); ?> inline"><p><?php echo esc_html( $notice[1] ); ?></p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="featherstar_look">
			<input type="hidden" name="featherstar_look_was" value="<?php echo esc_attr( wp_json_encode( $values ) ); ?>">
			<?php wp_nonce_field( 'featherstar_look' ); ?>
			<table class="form-table fs-two" role="presentation">
				<tr>
					<th scope="row"><label for="featherstar-look-layout"><?php esc_html_e( 'Layout', 'featherstar-widget-for-google-reviews' ); ?></label></th>
					<td><?php self::select( $n . '[layout]', 'featherstar-look-layout', $layouts, $values['layout'] ); ?></td>
				</tr>
				<tr>
					<th scope="row"><label for="featherstar-look-theme"><?php esc_html_e( 'Theme', 'featherstar-widget-for-google-reviews' ); ?></label></th>
					<td>
						<?php self::select( $n . '[theme]', 'featherstar-look-theme', $themes, $values['theme'] ); ?>
						<p class="description"><?php esc_html_e( 'Automatic follows your page’s light or dark background.', 'featherstar-widget-for-google-reviews' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="featherstar-look-accent"><?php esc_html_e( 'Accent colour', 'featherstar-widget-for-google-reviews' ); ?></label></th>
					<td>
						<input type="color" name="<?php echo esc_attr( $n ); ?>[accent]" id="featherstar-look-accent" value="<?php echo esc_attr( $values['accent'] ); ?>">
						<p class="description"><?php esc_html_e( 'Buttons, links and the initials of reviewers without a photo.', 'featherstar-widget-for-google-reviews' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="featherstar-look-auto-lang"><?php esc_html_e( 'Language', 'featherstar-widget-for-google-reviews' ); ?></label></th>
					<td>
						<?php
						self::select(
							$n . '[auto_lang]',
							'featherstar-look-auto-lang',
							array(
								'page'    => __( 'The page’s language', 'featherstar-widget-for-google-reviews' ),
								'visitor' => __( 'The visitor’s language', 'featherstar-widget-for-google-reviews' ),
								'off'     => __( 'One fixed language', 'featherstar-widget-for-google-reviews' ),
							),
							$values['auto_lang']
						);
						?>
					</td>
				</tr>
				<tr class="fs-wide">
					<th scope="row"><label for="featherstar-look-lang"><?php esc_html_e( 'Fixed or fallback language', 'featherstar-widget-for-google-reviews' ); ?></label></th>
					<td>
						<?php self::select( $n . '[lang]', 'featherstar-look-lang', self::LANG_NAMES, $values['lang'] ); ?>
						<p class="description"><?php esc_html_e( 'The widget’s language when it is fixed, and otherwise when the widget has no translation for the page’s or the visitor’s language.', 'featherstar-widget-for-google-reviews' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="featherstar-look-min-stars"><?php esc_html_e( 'Lowest rating shown', 'featherstar-widget-for-google-reviews' ); ?></label></th>
					<td><?php self::select( $n . '[min_stars]', 'featherstar-look-min-stars', array( '1' => '1 ★', '2' => '2 ★', '3' => '3 ★', '4' => '4 ★', '5' => '5 ★' ), $values['min_stars'] ); ?></td>
				</tr>
				<tr>
					<th scope="row"><label for="featherstar-look-max"><?php esc_html_e( 'How many reviews at most', 'featherstar-widget-for-google-reviews' ); ?></label></th>
					<td>
						<input type="number" name="<?php echo esc_attr( $n ); ?>[max]" id="featherstar-look-max" class="small-text" min="1" max="50" value="<?php echo esc_attr( $values['max'] ); ?>">
						<p class="description"><?php echo $free ? esc_html__( 'The Free plan shows up to 20, Pro up to 50.', 'featherstar-widget-for-google-reviews' ) : esc_html__( 'Up to 50.', 'featherstar-widget-for-google-reviews' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="featherstar-look-sort"><?php esc_html_e( 'Order', 'featherstar-widget-for-google-reviews' ); ?></label></th>
					<td>
						<?php
						self::select(
							$n . '[sort]',
							'featherstar-look-sort',
							array(
								'newest' => __( 'Newest first', 'featherstar-widget-for-google-reviews' ),
								'best'   => __( 'Best first', 'featherstar-widget-for-google-reviews' ),
							),
							$values['sort']
						);
						?>
					</td>
				</tr>
				<tr class="fs-wide">
					<th scope="row"><?php esc_html_e( 'Also show', 'featherstar-widget-for-google-reviews' ); ?></th>
					<td>
						<fieldset>
							<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[only_with_text]" value="1" <?php checked( isset( $values['only_with_text'] ) ); ?>> <?php esc_html_e( 'Only reviews with text', 'featherstar-widget-for-google-reviews' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[show_reply]" value="1" <?php checked( isset( $values['show_reply'] ) ); ?>> <?php esc_html_e( 'Your replies, under the reviews', 'featherstar-widget-for-google-reviews' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[write_review]" value="1" <?php checked( isset( $values['write_review'] ) ); ?>> <?php esc_html_e( 'A “Write a review” button, to your Google review form', 'featherstar-widget-for-google-reviews' ); ?></label>
							<?php if ( $branding || ! self::credit_fixed( $w ) ) : ?>
							<?php // This site's own setting, the same as Credit link above; off unless ticked. The hidden field says whether the widget carries the link at Featherstar. ?>
							<br><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[show_credit]" value="1" <?php checked( $branding && Featherstar_Plugin::show_credit() ); ?>> <?php esc_html_e( 'A small “by Featherstar” link below the reviews', 'featherstar-widget-for-google-reviews' ); ?></label>
							<input type="hidden" name="featherstar_look_credit" value="<?php echo $branding ? '1' : '0'; ?>">
							<?php if ( ! $branding ) : ?>
								<p class="description"><?php esc_html_e( 'Your widget is set without this link at Featherstar. Ticking the box switches it on there as well.', 'featherstar-widget-for-google-reviews' ); ?></p>
							<?php endif; ?>
							<?php endif; ?>
						</fieldset>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save at Featherstar', 'featherstar-widget-for-google-reviews' ), 'primary', 'featherstar-look-save' ); ?>
		</form>
		</div>
		<?php
	}

	/**
	 * A select box.
	 *
	 * @param string $name    The field name.
	 * @param string $id      The element ID.
	 * @param array  $options Value => label.
	 * @param string $value   The selected value.
	 */
	private static function select( $name, $id, $options, $value ) {
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '">';
		foreach ( $options as $key => $label ) {
			echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( (string) $key, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/** A colour as #rrggbb for a colour field: Featherstar also keeps #rgb and #rrggbbaa. */
	private static function hex6( $color ) {
		$color = strtolower( $color );
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])[0-9a-f]?$/', $color, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}
		return preg_match( '/^#[0-9a-f]{6}/', $color, $m ) ? $m[0] : '#1d4f7a';
	}
}
