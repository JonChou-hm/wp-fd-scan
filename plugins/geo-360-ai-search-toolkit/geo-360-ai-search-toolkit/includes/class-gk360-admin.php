<?php
/**
 * Settings page (Settings › GEO 360 AI Search Toolkit), welcome notice, review request and plugin row link.
 *
 * @package GEO_360_AI_Search_Toolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens.
 */
final class GK360_Admin {

	const PAGE = 'geo-360-ai-search-toolkit';

	/**
	 * Option holding the review request state: array( 'state' => 'later'|'never', 'until' => timestamp ).
	 */
	const OPT_REVIEW = 'gk360_review';

	/**
	 * Days of use before the review request may appear, and days hidden after "Maybe later".
	 */
	const REVIEW_AFTER_DAYS = 14;
	const REVIEW_SNOOZE_DAYS = 30;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_notices', array( __CLASS__, 'welcome_notice' ) );
		add_action( 'admin_post_gk360_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_gk360_register', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_gk360_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_post_gk360_dismiss', array( __CLASS__, 'dismiss' ) );
		add_action( 'admin_post_gk360_indexnow_send', array( __CLASS__, 'indexnow_send' ) );
		add_action( 'admin_post_gk360_review', array( __CLASS__, 'review_action' ) );
		add_action( 'admin_init', array( __CLASS__, 'remember_install_time' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GK360_FILE ), array( __CLASS__, 'action_link' ) );
	}

	/**
	 * Settings page URL.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	public static function url( $tab = 'modules' ) {
		return add_query_arg(
			array(
				'page' => self::PAGE,
				'tab'  => $tab,
			),
			admin_url( 'options-general.php' )
		);
	}

	/**
	 * Product page, in Vietnamese for Vietnamese admin locales.
	 *
	 * @return string
	 */
	public static function product_url() {
		return 0 === strpos( get_user_locale(), 'vi' ) ? 'https://geo360.top/geo-kit/' : 'https://geo360.top/en/geo-kit-plugin/';
	}

	/**
	 * Menu entry.
	 */
	public static function menu() {
		add_options_page( __( 'GEO 360 AI Search Toolkit', 'geo-360-ai-search-toolkit' ), __( 'GEO 360 AI Search Toolkit', 'geo-360-ai-search-toolkit' ), 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'geo-360-ai-search-toolkit' ) . '</a>' );
		return $links;
	}

	/**
	 * One welcome notice after activation, only on the Plugins screen and this plugin's page.
	 */
	public static function welcome_notice() {
		if ( ! get_option( 'gk360_notice_show' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'settings_page_' . self::PAGE ), true ) ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=gk360_dismiss' ), 'gk360_dismiss' );
		printf(
			'<div class="notice notice-info"><p>%1$s <a href="%2$s">%3$s</a> · <a href="%4$s">%5$s</a></p></div>',
			esc_html__( 'GEO 360 AI Search Toolkit is active. Nothing changes on your site until you switch modules on.', 'geo-360-ai-search-toolkit' ),
			esc_url( self::url() ),
			esc_html__( 'Choose modules', 'geo-360-ai-search-toolkit' ),
			esc_url( $dismiss ),
			esc_html__( 'Dismiss', 'geo-360-ai-search-toolkit' )
		);
	}

	/**
	 * Dismisses the welcome notice for good.
	 */
	public static function dismiss() {
		self::guard();
		check_admin_referer( 'gk360_dismiss' );
		delete_option( 'gk360_notice_show' );
		update_option( 'gk360_notice_done', 1, false );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : self::url() );
		exit;
	}

	/**
	 * Sites updated from 1.0.0 have no activation time yet: start counting from the first admin load.
	 */
	public static function remember_install_time() {
		if ( ! get_option( 'gk360_activated_at' ) ) {
			update_option( 'gk360_activated_at', time(), false );
		}
	}

	/**
	 * Whether the optional review request may be shown now (this plugin's settings page only).
	 *
	 * @return bool
	 */
	private static function review_due() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		$since = (int) get_option( 'gk360_activated_at' );
		if ( ! $since || time() - $since < self::REVIEW_AFTER_DAYS * DAY_IN_SECONDS ) {
			return false;
		}
		$r = get_option( self::OPT_REVIEW, array() );
		if ( ! is_array( $r ) || empty( $r['state'] ) ) {
			return true;
		}
		if ( 'never' === $r['state'] ) {
			return false;
		}
		return time() >= (int) ( $r['until'] ?? 0 );
	}

	/**
	 * Short, dismissible review request. Nothing depends on leaving a review.
	 */
	private static function review_notice() {
		if ( ! self::review_due() ) {
			return;
		}
		$later = wp_nonce_url( admin_url( 'admin-post.php?action=gk360_review&do=later' ), 'gk360_review' );
		$never = wp_nonce_url( admin_url( 'admin-post.php?action=gk360_review&do=never' ), 'gk360_review' );
		printf(
			'<div class="notice notice-info inline gk360-review"><p>%1$s</p><p><a class="button button-primary" href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a> <a class="button" href="%4$s">%5$s</a> <a class="button-link" href="%6$s">%7$s</a></p></div>',
			esc_html__( 'Thank you for using GEO 360 AI Search Toolkit. If it helps your site, would you mind leaving a short review on WordPress.org? It helps other site owners find it.', 'geo-360-ai-search-toolkit' ),
			esc_url( 'https://wordpress.org/support/plugin/geo-360-ai-search-toolkit/reviews/#new-post' ),
			esc_html__( 'Leave a review', 'geo-360-ai-search-toolkit' ),
			esc_url( $later ),
			esc_html__( 'Maybe later', 'geo-360-ai-search-toolkit' ),
			esc_url( $never ),
			esc_html__( 'Don\'t show again', 'geo-360-ai-search-toolkit' )
		);
	}

	/**
	 * "Maybe later" hides the review request for 30 days; "Don't show again" hides it for good.
	 */
	public static function review_action() {
		self::guard();
		check_admin_referer( 'gk360_review' );
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		if ( 'never' === $do ) {
			update_option( self::OPT_REVIEW, array( 'state' => 'never' ), false );
		} else {
			update_option(
				self::OPT_REVIEW,
				array(
					'state' => 'later',
					'until' => time() + self::REVIEW_SNOOZE_DAYS * DAY_IN_SECONDS,
				),
				false
			);
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Capability check for every form handler (each handler verifies its own nonce right after).
	 */
	private static function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'geo-360-ai-search-toolkit' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Stores a one-time message and redirects to a tab.
	 *
	 * @param string $tab  Tab.
	 * @param string $type success|error.
	 * @param string $text Message.
	 */
	private static function done( $tab, $type, $text ) {
		set_transient( 'gk360_flash_' . get_current_user_id(), array( 'type' => $type, 'text' => $text ), 300 );
		wp_safe_redirect( self::url( $tab ) );
		exit;
	}

	/**
	 * Saves module settings.
	 */
	public static function save() {
		self::guard();
		check_admin_referer( 'gk360_save' );
		$s = gk360_settings();
		foreach ( array( 'noindex_feed', 'image_load', 'preload', 'font_order', 'slug', 'indexnow' ) as $k ) {
			$s[ $k ] = empty( $_POST[ $k ] ) ? 0 : 1;
		}
		$raw  = isset( $_POST['preload_urls'] ) ? sanitize_textarea_field( wp_unslash( $_POST['preload_urls'] ) ) : '';
		$urls = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$u = esc_url_raw( trim( $line ), array( 'https', 'http' ) );
			if ( $u ) {
				$urls[] = $u;
			}
		}
		$s['preload_urls'] = implode( "\n", array_slice( array_unique( $urls ), 0, 10 ) );
		update_option( GK360_OPT, $s );
		self::done( 'modules', 'success', __( 'Settings saved.', 'geo-360-ai-search-toolkit' ) );
	}

	/**
	 * Free registration.
	 */
	public static function register() {
		self::guard();
		check_admin_referer( 'gk360_register' );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			self::done( 'service', 'error', __( 'Please enter a valid email address.', 'geo-360-ai-search-toolkit' ) );
		}
		if ( empty( $_POST['consent'] ) ) {
			self::done( 'service', 'error', __( 'Please tick the consent box to register.', 'geo-360-ai-search-toolkit' ) );
		}
		if ( GK360_Service::full_kit_active() ) {
			self::done( 'service', 'error', __( 'The full GEO 360 plugin is active on this site. Use it, or deactivate it before registering here.', 'geo-360-ai-search-toolkit' ) );
		}
		$r = GK360_Service::register( $email );
		if ( true !== $r ) {
			self::done( 'service', 'error', $r );
		}
		self::done( 'service', 'success', __( 'Registered. GEO scoring and writing-style checks are now available in the post editor.', 'geo-360-ai-search-toolkit' ) );
	}

	/**
	 * Forgets the service connection.
	 */
	public static function disconnect() {
		self::guard();
		check_admin_referer( 'gk360_disconnect' );
		GK360_Service::disconnect();
		self::done( 'service', 'success', __( 'Disconnected. No data will be sent to the GEO 360 service.', 'geo-360-ai-search-toolkit' ) );
	}

	/**
	 * Manual IndexNow submission of recently modified posts.
	 */
	public static function indexnow_send() {
		self::guard();
		check_admin_referer( 'gk360_indexnow_send' );
		if ( ! gk360_on( 'indexnow' ) || ! class_exists( 'GK360_IndexNow' ) ) {
			self::done( 'modules', 'error', __( 'Turn on IndexNow first.', 'geo-360-ai-search-toolkit' ) );
		}
		$n   = isset( $_POST['count'] ) ? max( 1, min( 200, absint( wp_unslash( $_POST['count'] ) ) ) ) : 20;
		$ids = get_posts(
			array(
				'post_type'   => GK360_IndexNow::post_types(),
				'post_status' => 'publish',
				'numberposts' => $n,
				'fields'      => 'ids',
				'orderby'     => 'modified',
			)
		);
		$r = GK360_IndexNow::send( array_map( 'get_permalink', $ids ) );
		/* translators: 1: number of URLs, 2: HTTP status code. */
		$text = sprintf( __( 'Sent %1$d URLs to IndexNow (response %2$s).', 'geo-360-ai-search-toolkit' ), count( $ids ), (string) $r['code'] );
		self::done( 'modules', $r['ok'] ? 'success' : 'error', $text );
	}

	/**
	 * Settings page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab switch only, no state change.
		$tab  = isset( $_GET['tab'] ) && 'service' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ? 'service' : 'modules';
		$tabs = array(
			'modules' => __( 'Modules', 'geo-360-ai-search-toolkit' ),
			'service' => __( 'GEO score & style (free service)', 'geo-360-ai-search-toolkit' ),
		);
		echo '<div class="wrap gk360-wrap"><h1>' . esc_html__( 'GEO 360 AI Search Toolkit', 'geo-360-ai-search-toolkit' ) . '</h1>';
		$flash = get_transient( 'gk360_flash_' . get_current_user_id() );
		if ( is_array( $flash ) && ! empty( $flash['text'] ) ) {
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( 'success' === $flash['type'] ? 'success' : 'error' ), esc_html( $flash['text'] ) );
			delete_transient( 'gk360_flash_' . get_current_user_id() );
		}
		self::review_notice();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $label ) {
			printf( '<a class="nav-tab%s" href="%s">%s</a>', $k === $tab ? ' nav-tab-active' : '', esc_url( self::url( $k ) ), esc_html( $label ) );
		}
		echo '</nav><div class="gk360-cols"><div class="gk360-main">';
		if ( 'service' === $tab ) {
			self::tab_service();
		} else {
			self::tab_modules();
		}
		echo '</div><div class="gk360-side">';
		self::upgrade_card();
		echo '</div></div></div>';
	}

	/**
	 * One checkbox row.
	 *
	 * @param string $key   Setting key.
	 * @param string $title Title.
	 * @param string $desc  Description.
	 */
	private static function toggle( $key, $title, $desc ) {
		$s = gk360_settings();
		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="%2$s" value="1"%3$s> %4$s</label><p class="description">%5$s</p></td></tr>',
			esc_html( $title ),
			esc_attr( $key ),
			checked( ! empty( $s[ $key ] ), true, false ),
			esc_html__( 'On', 'geo-360-ai-search-toolkit' ),
			esc_html( $desc )
		);
	}

	/**
	 * Modules tab.
	 */
	private static function tab_modules() {
		$s = gk360_settings();
		echo '<p>' . esc_html__( 'These modules run on your site only. They need no account and send nothing to GEO 360.', 'geo-360-ai-search-toolkit' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'gk360_save' );
		echo '<input type="hidden" name="action" value="gk360_save"><table class="form-table" role="presentation">';
		self::toggle( 'noindex_feed', __( 'Keep feeds out of the index', 'geo-360-ai-search-toolkit' ), __( 'Sends "X-Robots-Tag: noindex, follow" on RSS/Atom feeds so search engines drop feed URLs from their index but still follow their links. Do not block feeds in robots.txt at the same time, or crawlers will never see this header.', 'geo-360-ai-search-toolkit' ) );
		self::toggle( 'image_load', __( 'Image loading in post content', 'geo-360-ai-search-toolkit' ), __( 'The first image in the content loads with high priority (likely LCP); the following images get loading="lazy" and decoding="async". Only attributes are added; src, alt and layout stay the same.', 'geo-360-ai-search-toolkit' ) );
		self::toggle( 'preload', __( 'Front page preload hints', 'geo-360-ai-search-toolkit' ), __( 'Adds <link rel="preload"> on the front page for the URLs below: images set as CSS backgrounds (often the LCP element) or .woff2 fonts.', 'geo-360-ai-search-toolkit' ) );
		printf(
			'<tr><th scope="row"><label for="gk360-preload-urls">%1$s</label></th><td><textarea id="gk360-preload-urls" name="preload_urls" rows="4" class="large-text code" placeholder="https://example.com/wp-content/uploads/hero.webp">%2$s</textarea><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Preload URLs', 'geo-360-ai-search-toolkit' ),
			esc_textarea( (string) $s['preload_urls'] ),
			esc_html__( 'One URL per line, at most 10. Preload only what is really above the fold.', 'geo-360-ai-search-toolkit' )
		);
		self::toggle( 'font_order', __( 'Vietnamese font subset order (LiteSpeed Cache)', 'geo-360-ai-search-toolkit' ), __( 'When LiteSpeed Cache inlines Google Fonts, reorders @font-face blocks so Vietnamese text uses the vietnamese subset instead of also downloading latin-ext. Has no effect without LiteSpeed Cache.', 'geo-360-ai-search-toolkit' ) );
		self::toggle( 'slug', __( 'Slug & category advisor', 'geo-360-ai-search-toolkit' ), __( 'Shows a box in the post editor that scores the URL slug, warns about duplicate or near-duplicate slugs (keyword cannibalization) and suggests an existing category. Editor only.', 'geo-360-ai-search-toolkit' ) );
		self::toggle( 'indexnow', __( 'IndexNow', 'geo-360-ai-search-toolkit' ), __( 'Notifies Bing, Yandex, Seznam and other IndexNow engines when a post or page is published or updated. When on, the URL of each published item and a site key are sent to api.indexnow.org.', 'geo-360-ai-search-toolkit' ) );
		echo '</table>';
		submit_button();
		echo '</form>';

		if ( gk360_on( 'indexnow' ) && class_exists( 'GK360_IndexNow' ) ) {
			self::indexnow_panel();
		}
	}

	/**
	 * IndexNow key, manual submission and log.
	 */
	private static function indexnow_panel() {
		$key = GK360_IndexNow::key();
		$url = home_url( '/' . $key . '.txt' );
		echo '<h2>' . esc_html__( 'IndexNow', 'geo-360-ai-search-toolkit' ) . '</h2>';
		/* translators: %s: key file URL. */
		echo '<p>' . esc_html( sprintf( __( 'Key file: %s', 'geo-360-ai-search-toolkit' ), $url ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'gk360_indexnow_send' );
		echo '<input type="hidden" name="action" value="gk360_indexnow_send"><label>' . esc_html__( 'Recently modified items to submit:', 'geo-360-ai-search-toolkit' )
			. ' <input type="number" name="count" value="20" min="1" max="200" class="small-text"></label> ';
		submit_button( __( 'Submit now', 'geo-360-ai-search-toolkit' ), 'secondary', 'submit', false );
		echo '</form>';
		$log = get_option( 'gk360_indexnow_log', array() );
		if ( is_array( $log ) && $log ) {
			echo '<table class="widefat striped gk360-log"><thead><tr><th>' . esc_html__( 'Time', 'geo-360-ai-search-toolkit' ) . '</th><th>' . esc_html__( 'URLs', 'geo-360-ai-search-toolkit' ) . '</th><th>' . esc_html__( 'Response', 'geo-360-ai-search-toolkit' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $log, 0, 20 ) as $row ) {
				printf(
					'<tr><td>%s</td><td>%d</td><td>%s</td></tr>',
					esc_html( wp_date( 'Y-m-d H:i', (int) ( $row['time'] ?? 0 ) ) ),
					(int) ( $row['count'] ?? 0 ),
					esc_html( (string) ( $row['code'] ?? '' ) )
				);
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * Service tab: registration / connection status.
	 */
	private static function tab_service() {
		echo '<p>' . esc_html__( 'GEO scoring (AI search readiness of a post, measured against GEO criteria) and writing-style checks run on the GEO 360 service, not on your site. The free plan includes a monthly number of checks set by the service.', 'geo-360-ai-search-toolkit' ) . '</p>';
		if ( GK360_Service::full_kit_active() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The full GEO 360 plugin is active on this site and already provides these features. The free service connection here is disabled to avoid conflicts.', 'geo-360-ai-search-toolkit' ) . '</p></div>';
			return;
		}
		$d = GK360_Service::data();
		if ( GK360_Service::connected() ) {
			echo '<table class="form-table" role="presentation">';
			printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html__( 'Domain', 'geo-360-ai-search-toolkit' ), esc_html( GK360_Service::domain() ) );
			printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html__( 'Email', 'geo-360-ai-search-toolkit' ), esc_html( (string) ( $d['email'] ?? '' ) ) );
			printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html__( 'Plan', 'geo-360-ai-search-toolkit' ), esc_html( ucfirst( (string) ( $d['plan'] ?? 'free' ) ) ) );
			printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html__( 'Consent given', 'geo-360-ai-search-toolkit' ), esc_html( wp_date( get_option( 'date_format' ), (int) $d['consent'] ) ) );
			echo '</table><p>' . esc_html__( 'Use the "GEO score & writing style" box in the post editor. Content is sent only when you click a button there.', 'geo-360-ai-search-toolkit' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'gk360_disconnect' );
			echo '<input type="hidden" name="action" value="gk360_disconnect">';
			submit_button( __( 'Disconnect this site', 'geo-360-ai-search-toolkit' ), 'secondary' );
			echo '</form>';
			return;
		}
		$user = wp_get_current_user();
		echo '<h2>' . esc_html__( 'Register for free', 'geo-360-ai-search-toolkit' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'gk360_register' );
		echo '<input type="hidden" name="action" value="gk360_register"><table class="form-table" role="presentation">';
		printf(
			'<tr><th scope="row"><label for="gk360-email">%s</label></th><td><input id="gk360-email" type="email" name="email" class="regular-text" required value="%s"></td></tr>',
			esc_html__( 'Email', 'geo-360-ai-search-toolkit' ),
			esc_attr( $user->user_email )
		);
		echo '<tr><th scope="row">' . esc_html__( 'Consent', 'geo-360-ai-search-toolkit' ) . '</th><td><label><input type="checkbox" name="consent" value="1" required> ';
		echo wp_kses(
			sprintf(
				/* translators: 1: domain, 2: Terms of Use URL, 3: Privacy Policy URL. */
				__( 'I agree to send this site\'s domain (%1$s) and the email above to the GEO 360 service, and to send a post\'s title, content, meta description and focus keyword whenever I click "Score GEO" or "Check style". I accept the <a href="%2$s" target="_blank" rel="noopener">Terms of Use</a> and <a href="%3$s" target="_blank" rel="noopener">Privacy Policy</a>.', 'geo-360-ai-search-toolkit' ),
				esc_html( GK360_Service::domain() ),
				esc_url( GK360_Service::terms_url() ),
				esc_url( GK360_Service::privacy_url() )
			),
			array(
				'a' => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
			)
		);
		echo '</label></td></tr></table>';
		echo '<p class="description">' . esc_html__( 'To prove you manage this domain, the service calls back this site once at /wp-json/ptk-geo-kit/v1/xac-minh. The site must be public and use HTTPS.', 'geo-360-ai-search-toolkit' ) . '</p>';
		submit_button( __( 'Register for free', 'geo-360-ai-search-toolkit' ) );
		echo '</form>';
	}

	/**
	 * Upgrade card (Pro / Pro-Max run on the GEO 360 service, not in this plugin).
	 */
	private static function upgrade_card() {
		$items = array(
			__( 'Unlimited GEO scoring, with the reasons behind each score and how to fix them', 'geo-360-ai-search-toolkit' ),
			__( 'Full writing-style report: every issue, why it matters and a suggested fix', 'geo-360-ai-search-toolkit' ),
			__( 'Entity schema for organization, authors, FAQ and services', 'geo-360-ai-search-toolkit' ),
			__( 'Internal links by topic cluster and a technical SEO audit', 'geo-360-ai-search-toolkit' ),
			__( 'PageSpeed / Core Web Vitals optimization plans', 'geo-360-ai-search-toolkit' ),
			__( 'Pro-Max: a daily keyword push, a daily AI Overview answer push and security monitoring with incident alerts', 'geo-360-ai-search-toolkit' ),
		);
		echo '<div class="gk360-card"><h2>' . esc_html__( 'Upgrade to Pro / Pro-Max', 'geo-360-ai-search-toolkit' ) . '</h2><ul>';
		foreach ( $items as $i ) {
			echo '<li>' . esc_html( $i ) . '</li>';
		}
		echo '</ul><p class="gk360-muted">' . esc_html__( 'Paid plans are delivered by the GEO 360 service and its full plugin; this free plugin contains no locked features.', 'geo-360-ai-search-toolkit' ) . '</p>';
		printf( '<p><a class="button button-primary" href="%s" target="_blank" rel="noopener">%s</a></p></div>', esc_url( self::product_url() ), esc_html__( 'See plans', 'geo-360-ai-search-toolkit' ) );
	}
}
