<?php
/**
 * The LLMs Ledger menu: Overview (connection, AI readiness score), llms.txt file (guided setup, simple dashboard,
 * technical settings) and AI crawlers.
 *
 * @package LLMsLedger
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens for the plugin.
 */
class LLMs_Ledger_Admin {

	/**
	 * Overview (the top-level menu page).
	 */
	const PAGE = 'llms-ledger';

	/**
	 * llms.txt file: guided setup, simple dashboard, technical settings.
	 */
	const FILE_PAGE = 'llms-ledger-file';

	/**
	 * AI crawlers.
	 */
	const CRAWLERS_PAGE = 'llms-ledger-crawlers';

	/**
	 * Settings group for the file settings (unchanged since 1.0, so saved forms keep working).
	 */
	const GROUP = 'llms-ledger';

	const REDIRECT = 'llms_ledger_activation_redirect';

	/**
	 * Hook suffixes of this plugin's screens (for loading styles only there).
	 *
	 * @var string[]
	 */
	private static $hooks = array();

	/**
	 * Transient holding the last check of who serves llms.txt.
	 */
	const SERVED_BY = 'llms_ledger_served_by';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_llms_ledger_setup', array( __CLASS__, 'handle_setup' ) );
		add_action( 'admin_post_llms_ledger_view', array( __CLASS__, 'handle_view' ) );
		add_action( 'admin_post_llms_ledger_crawlers', array( __CLASS__, 'handle_crawlers' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'wp_ajax_llms_ledger_preview', array( __CLASS__, 'ajax_preview' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LLMS_LEDGER_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'update_option_' . LLMs_Ledger_Settings::OPTION, array( __CLASS__, 'forget_served_by' ) );
	}

	/**
	 * Sends the person who activated the plugin to the setup screen, once. Skipped for bulk and network activations.
	 */
	public static function maybe_redirect() {
		if ( ! get_transient( self::REDIRECT ) ) {
			return;
		}
		delete_transient( self::REDIRECT );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks whether this was a bulk activation.
		if ( isset( $_GET['activate-multi'] ) || is_network_admin() || wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * The LLMs Ledger menu, just below Settings. Its count badge only ever shows real problems with the file (from
	 * the last check, never a new request), not offers.
	 */
	public static function menu() {
		self::legacy_redirect();
		$problems = self::problem_count();
		$title    = __( 'LLMs Ledger', 'llms-ledger' );
		if ( $problems ) {
			$title .= sprintf(
				' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%1$d</span><span class="screen-reader-text">%2$s</span></span>',
				$problems,
				/* translators: %d: number of problems. */
				esc_html( sprintf( _n( '%d problem with llms.txt', '%d problems with llms.txt', $problems, 'llms-ledger' ), $problems ) )
			);
		}
		self::$hooks[] = add_menu_page(
			__( 'LLMs Ledger', 'llms-ledger' ),
			$title,
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_overview' ),
			self::menu_icon(),
			81
		);
		self::$hooks[] = add_submenu_page( self::PAGE, __( 'LLMs Ledger', 'llms-ledger' ), __( 'Overview', 'llms-ledger' ), 'manage_options', self::PAGE, array( __CLASS__, 'render_overview' ) );
		self::$hooks[] = add_submenu_page( self::PAGE, __( 'llms.txt by LLMs Ledger', 'llms-ledger' ), __( 'llms.txt file', 'llms-ledger' ), 'manage_options', self::FILE_PAGE, array( __CLASS__, 'render' ) );
		self::$hooks[] = add_submenu_page( self::PAGE, __( 'AI crawlers', 'llms-ledger' ), __( 'AI crawlers', 'llms-ledger' ), 'manage_options', self::CRAWLERS_PAGE, array( __CLASS__, 'render_crawlers' ) );
	}

	/**
	 * Settings > llms.txt moved to its own menu in 2.0: old bookmarks and links land on the file screen.
	 */
	private static function legacy_redirect() {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only redirects an old address, changes nothing.
		if ( 'options-general.php' !== $pagenow || ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$args = array();
		foreach ( array( 'view', 'published' ) as $key ) {
			if ( isset( $_GET[ $key ] ) ) {
				$args[ $key ] = sanitize_key( wp_unslash( $_GET[ $key ] ) );
			}
		}
		// phpcs:enable
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * The menu icon (a one-colour LLMs Ledger mark that WordPress tints to match the admin colour scheme).
	 *
	 * @return string
	 */
	private static function menu_icon() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$svg = file_get_contents( LLMS_LEDGER_DIR . 'assets/menu-icon.svg' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WordPress menu icons are data URIs.
		return $svg ? 'data:image/svg+xml;base64,' . base64_encode( $svg ) : 'dashicons-media-text';
	}

	/**
	 * Real problems with the file, from the last checks only (nothing is fetched to work this out).
	 *
	 * @return int
	 */
	public static function problem_count() {
		$s = LLMs_Ledger_Settings::get();
		if ( empty( $s['setup_done'] ) || empty( $s['enabled'] ) ) {
			return 0;
		}
		$count     = 0;
		$served_by = get_transient( self::SERVED_BY );
		if ( in_array( $served_by, array( 'other', 'missing' ), true ) ) {
			++$count;
		}
		if ( LLMs_Ledger_Health::conflicts() ) {
			++$count;
		}
		return $count;
	}

	/**
	 * Registers the option with its sanitizer.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			LLMs_Ledger_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'LLMs_Ledger_Settings', 'sanitize' ),
				'default'           => LLMs_Ledger_Settings::defaults(),
			)
		);
	}

	/**
	 * Styles and script, on this plugin's screen only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		$base = plugin_dir_url( LLMS_LEDGER_FILE ) . 'assets/';
		if ( 'index.php' === $hook && LLMs_Ledger_Connect::is_connected() && current_user_can( 'manage_options' ) ) {
			// The dashboard widget uses a few scoped rules from the same stylesheet.
			wp_enqueue_style( 'llms-ledger-admin', $base . 'admin.css', array(), LLMS_LEDGER_VERSION );
			return;
		}
		if ( ! in_array( $hook, self::$hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'llms-ledger-admin', $base . 'admin.css', array(), LLMS_LEDGER_VERSION );
		wp_enqueue_script( 'llms-ledger-admin', $base . 'admin.js', array(), LLMS_LEDGER_VERSION, true );
		wp_localize_script(
			'llms-ledger-admin',
			'llmsLedger',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'building' => __( 'Building your file…', 'llms-ledger' ),
				'failed'   => __( 'The preview didn\'t load. You can still publish and look at the file afterwards.', 'llms-ledger' ),
				'needText' => __( 'Please write a sentence about your business first.', 'llms-ledger' ),
				'copied'   => __( 'Copied', 'llms-ledger' ),
			)
		);
	}

	/**
	 * Marks this plugin's screens so they get the LLMs Ledger page colour.
	 *
	 * @param string $classes Body classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && in_array( $screen->id, self::$hooks, true ) ) {
			$classes .= ' llmsl-screen';
		}
		return $classes;
	}

	/**
	 * Links on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$s     = LLMs_Ledger_Settings::get();
		$label = empty( $s['setup_done'] ) ? __( 'Set up', 'llms-ledger' ) : __( 'Settings', 'llms-ledger' );
		array_unshift( $links, '<a href="' . esc_url( empty( $s['setup_done'] ) ? self::url() : self::overview_url() ) . '">' . esc_html( $label ) . '</a>' );
		return $links;
	}

	/**
	 * The llms.txt file screen's address.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::FILE_PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * The Overview screen's address.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public static function overview_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * The AI crawlers screen's address.
	 *
	 * @return string
	 */
	public static function crawlers_url() {
		return add_query_arg( array( 'page' => self::CRAWLERS_PAGE ), admin_url( 'admin.php' ) );
	}

	/**
	 * An llmsledger.com address with UTM tags, so visits from the plugin can be told apart.
	 *
	 * @param string $path    Path on llmsledger.com.
	 * @param string $content Where in the plugin the link is.
	 * @param array  $args    Extra query arguments.
	 * @return string
	 */
	public static function site_link( $path, $content, $args = array() ) {
		return add_query_arg(
			array_merge(
				$args,
				array(
					'utm_source'   => 'wp-plugin',
					'utm_medium'   => 'plugin',
					'utm_campaign' => 'llms-ledger-plugin',
					'utm_content'  => $content,
				)
			),
			'https://llmsledger.com' . $path
		);
	}

	/**
	 * The validator address for this site's file.
	 *
	 * @param string $content Where in the plugin the link is.
	 * @return string
	 */
	public static function validator_link( $content ) {
		return self::site_link( '/validator', $content, array( 'url' => rawurlencode( LLMs_Ledger_Server::url() ) ) );
	}

	/**
	 * Problems that would stop the generated file from being served.
	 *
	 * @return string[]
	 */
	public static function warnings() {
		$warnings = array();
		$served_by = self::served_by();
		if ( 'other' === $served_by ) {
			$warnings[] = __( 'Something else is answering at your llms.txt address, so visitors don\'t get the file this plugin builds. Usually that\'s an llms.txt file left in your site\'s main folder (ask whoever manages your hosting to delete or rename it, for example to llms.txt.bak) or another llms.txt plugin (deactivate it).', 'llms-ledger' );
		} elseif ( 'missing' === $served_by ) {
			$warnings[] = '' === (string) get_option( 'permalink_structure' )
				? __( 'Your llms.txt address shows "not found": with Plain permalinks, many web servers don\'t pass it to WordPress. In Settings > Permalinks, choose any option other than Plain and save.', 'llms-ledger' )
				: __( 'Your llms.txt address shows "not found", so your web server isn\'t passing it to WordPress. Ask whoever manages your hosting to let /llms.txt through to WordPress (it\'s a plain text address, like robots.txt).', 'llms-ledger' );
		}
		$others = LLMs_Ledger_Health::conflicts();
		if ( $others ) {
			$warnings[] = sprintf(
				/* translators: %s: plugin names, such as Yoast SEO. */
				__( '%s also has its llms.txt feature turned on. Use one: turn off the llms.txt option in its settings to keep this one. If it wrote a real llms.txt file into your site\'s main folder, delete that file too.', 'llms-ledger' ),
				implode( ', ', $others )
			);
		}
		if ( ! get_option( 'blog_public' ) ) {
			$warnings[] = __( 'Your site asks search engines not to index it (Settings > Reading). Your llms.txt is still published, but AI tools that respect that setting may not visit.', 'llms-ledger' );
		}
		return $warnings;
	}

	/**
	 * Who answers at the public llms.txt address: "plugin" (this plugin), "other" (a static file, another plugin or a
	 * server rule), "missing" (not found: the web server never hands the address to WordPress) or "unknown" (the site
	 * couldn't reach itself, for example behind a firewall). Asks the real public address, so it works however
	 * WordPress is installed (subfolder, separate core directory, custom web root). Runs only on this plugin's settings
	 * screen and the answer is kept for an hour (cleared when the settings are saved).
	 *
	 * @return string
	 */
	public static function served_by() {
		$settings = LLMs_Ledger_Settings::get();
		if ( empty( $settings['enabled'] ) ) {
			return 'unknown';
		}
		$cached = get_transient( self::SERVED_BY );
		if ( false !== $cached ) {
			return $cached;
		}
		$response = wp_remote_get(
			add_query_arg( 'llms_ledger_check', time(), LLMs_Ledger_Server::url() ),
			array(
				'timeout'     => 5,
				'redirection' => 3,
				// Same as WordPress core's own loopback requests: local certificates are often self-signed.
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
			)
		);
		$result = 'unknown';
		if ( ! is_wp_error( $response ) ) {
			if ( '' !== (string) wp_remote_retrieve_header( $response, LLMs_Ledger_Server::MARKER_HEADER ) ) {
				$result = 'plugin';
			} elseif ( 200 === (int) wp_remote_retrieve_response_code( $response ) && '' !== trim( (string) wp_remote_retrieve_body( $response ) ) ) {
				$result = 'other';
			} elseif ( 404 === (int) wp_remote_retrieve_response_code( $response ) ) {
				$result = 'missing';
			}
		}
		set_transient( self::SERVED_BY, $result, 'unknown' === $result ? 10 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS );
		return $result;
	}

	/**
	 * Forgets the last check of who serves the file (after the settings change).
	 */
	public static function forget_served_by() {
		delete_transient( self::SERVED_BY );
	}

	/**
	 * Reads the guided setup's fields from a request.
	 *
	 * @param array $s Current settings, used for anything not posted.
	 * @return array Settings with the posted answers applied (not yet sanitized).
	 */
	private static function posted_answers( $s ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- callers verify the nonce first.
		$s['summary']     = isset( $_POST['summary'] ) ? sanitize_text_field( wp_unslash( $_POST['summary'] ) ) : $s['summary'];
		$s['details']     = isset( $_POST['details'] ) ? sanitize_textarea_field( wp_unslash( $_POST['details'] ) ) : $s['details'];
		if ( isset( $_POST['sources'] ) && is_array( $_POST['sources'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- LLMs_Ledger_Sources::sanitize() checks every key and value.
			$s['sources'] = LLMs_Ledger_Sources::sanitize( wp_unslash( $_POST['sources'] ) );
			// When every item of a custom type is ticked, list them all, so new ones are added by themselves.
			$all = LLMs_Ledger_Sources::all();
			foreach ( $s['sources'] as $key => $cfg ) {
				if ( 'page' !== $key && 'pick' === $cfg['mode'] && isset( $all[ $key ] ) && $cfg['ids'] ) {
					$choices = wp_list_pluck( LLMs_Ledger_Sources::choices( $all[ $key ] ), 'ID' );
					if ( ! array_diff( array_map( 'intval', $choices ), $cfg['ids'] ) ) {
						$s['sources'][ $key ]['mode'] = 'all';
					}
				}
			}
		}
		// phpcs:enable
		$s['mode']    = 'auto';
		$s['enabled'] = true;
		return $s;
	}

	/**
	 * Saves the guided setup.
	 */
	public static function handle_setup() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'llms-ledger' ) );
		}
		check_admin_referer( 'llms_ledger_setup' );
		$s          = LLMs_Ledger_Settings::get();
		$experience = isset( $_POST['experience'] ) ? sanitize_key( wp_unslash( $_POST['experience'] ) ) : 'simple';

		if ( 'technical' === $experience ) {
			$s['experience'] = 'technical';
			$s['setup_done'] = true;
			update_option( LLMs_Ledger_Settings::OPTION, $s );
			wp_safe_redirect( self::url() );
			exit;
		}

		$s               = self::posted_answers( $s );
		$s['experience'] = 'simple';
		$s['setup_done'] = true;
		update_option( LLMs_Ledger_Settings::OPTION, $s );
		LLMs_Ledger_Generator::flush_cache();
		wp_safe_redirect( self::url( array( 'published' => 1 ) ) );
		exit;
	}

	/**
	 * Switches between the simple and technical views.
	 */
	public static function handle_view() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'llms-ledger' ) );
		}
		check_admin_referer( 'llms_ledger_view' );
		$s               = LLMs_Ledger_Settings::get();
		$to              = isset( $_GET['to'] ) ? sanitize_key( wp_unslash( $_GET['to'] ) ) : 'simple';
		$s['experience'] = 'technical' === $to ? 'technical' : 'simple';
		update_option( LLMs_Ledger_Settings::OPTION, $s );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Preview for the guided setup's last step.
	 */
	public static function ajax_preview() {
		check_ajax_referer( 'llms_ledger_setup' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$text = LLMs_Ledger_Generator::build( self::posted_answers( LLMs_Ledger_Settings::get() ) );
		wp_send_json_success(
			array(
				'text'   => $text,
				'checks' => LLMs_Ledger_Generator::checks( $text ),
			)
		);
	}

	/**
	 * The screen: guided setup first, then the simple or technical view.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = LLMs_Ledger_Settings::get();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses which screen to show.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';

		echo '<div class="wrap llmsl">';
		echo '<h1 class="screen-reader-text">' . esc_html__( 'llms.txt by LLMs Ledger', 'llms-ledger' ) . '</h1>';
		self::header( $s );
		if ( 'setup' === $view || empty( $s['setup_done'] ) ) {
			self::render_wizard( $s );
		} elseif ( 'technical' === $s['experience'] ) {
			self::render_technical( $s );
		} else {
			self::render_simple( $s );
		}
		self::footer();
		echo '</div>';
	}

	/**
	 * Branded header with the file's status.
	 *
	 * @param array $s Settings.
	 */
	private static function header( $s, $title = '' ) {
		$live  = ! empty( $s['enabled'] ) && ! empty( $s['setup_done'] );
		$title = '' !== $title ? $title : __( 'llms.txt for WordPress', 'llms-ledger' );
		?>
		<div class="llmsl-header">
			<img class="llmsl-logo" src="<?php echo esc_url( plugin_dir_url( LLMS_LEDGER_FILE ) . 'assets/logo-white.svg' ); ?>" alt="<?php esc_attr_e( 'LLMs Ledger', 'llms-ledger' ); ?>" width="186" height="32">
			<span class="llmsl-header-title"><?php echo esc_html( $title ); ?></span>
			<?php if ( $live ) : ?>
				<span class="llmsl-pill llmsl-pill-live"><?php esc_html_e( 'Live', 'llms-ledger' ); ?></span>
			<?php elseif ( ! empty( $s['setup_done'] ) ) : ?>
				<span class="llmsl-pill llmsl-pill-off"><?php esc_html_e( 'Off', 'llms-ledger' ); ?></span>
			<?php else : ?>
				<span class="llmsl-pill llmsl-pill-off"><?php esc_html_e( 'Not set up yet', 'llms-ledger' ); ?></span>
			<?php endif; ?>
		</div>
		<?php
		foreach ( self::warnings() as $warning ) {
			echo '<div class="llmsl-alert">' . esc_html( $warning ) . '</div>';
		}
	}

	/**
	 * Branded footer.
	 */
	private static function footer() {
		?>
		<p class="llmsl-footer">
			<?php esc_html_e( 'llms.txt by LLMs Ledger', 'llms-ledger' ); ?>
			&middot; <a href="<?php echo esc_url( self::site_link( '/validator', 'footer' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Free validator', 'llms-ledger' ); ?></a>
			&middot; <a href="<?php echo esc_url( self::site_link( '/llms-txt-examples', 'footer' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Real examples', 'llms-ledger' ); ?></a>
			&middot; <a href="<?php echo esc_url( self::site_link( '/what-is-llms-txt', 'footer' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'What is llms.txt?', 'llms-ledger' ); ?></a>
			<br>
			<?php
			if ( LLMs_Ledger_Connect::is_connected() ) {
				esc_html_e( 'This site is connected to LLMs Ledger: it sends its address and asks for its own status, nothing else. Disconnect any time on the Overview screen.', 'llms-ledger' );
			} else {
				esc_html_e( 'This plugin doesn\'t collect or send any data unless you connect it to LLMs Ledger. Links open llmsledger.com only when you click them.', 'llms-ledger' );
			}
			?>
		</p>
		<?php
	}

	/**
	 * The guided setup.
	 *
	 * @param array $s Settings.
	 */
	private static function render_wizard( $s ) {
		$summary   = '' !== $s['summary'] ? $s['summary'] : wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
		$details   = $s['details'];
		$prefilled = '';
		if ( '' === trim( $details ) ) {
			$business = LLMs_Ledger_Business::find();
			if ( $business['lines'] ) {
				$details   = implode( "\n", $business['lines'] );
				$prefilled = $business['source'];
			}
		}
		$sources   = array_filter(
			LLMs_Ledger_Sources::all(),
			function ( $source ) {
				return $source['count'] > 0 || ! empty( $source['items'] );
			}
		);
		$steps     = array(
			__( 'Get started', 'llms-ledger' ),
			__( 'Your business', 'llms-ledger' ),
			__( 'Key pages', 'llms-ledger' ),
			__( 'Extra details', 'llms-ledger' ),
			__( 'Review', 'llms-ledger' ),
		);
		?>
		<form class="llmsl-wizard" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-step="1">
			<input type="hidden" name="action" value="llms_ledger_setup">
			<?php wp_nonce_field( 'llms_ledger_setup' ); ?>

			<ol class="llmsl-progress" aria-label="<?php esc_attr_e( 'Setup steps', 'llms-ledger' ); ?>">
				<?php foreach ( $steps as $i => $label ) : ?>
					<li data-for="<?php echo esc_attr( $i + 1 ); ?>"><span class="llmsl-dot"><?php echo esc_html( $i + 1 ); ?></span><span class="llmsl-step-label"><?php echo esc_html( $label ); ?></span></li>
				<?php endforeach; ?>
			</ol>

			<section class="llmsl-card llmsl-step" data-step="1">
				<h2><?php esc_html_e( 'Let\'s help AI assistants understand your website', 'llms-ledger' ); ?></h2>
				<p class="llmsl-lead"><?php esc_html_e( 'ChatGPT, Claude, Perplexity and other AI tools read a small file called llms.txt to learn what a website is about. We\'ll make yours in about two minutes. How would you like to do it?', 'llms-ledger' ); ?></p>
				<div class="llmsl-choices">
					<label class="llmsl-choice">
						<input type="radio" name="experience" value="simple" <?php checked( 'technical' !== $s['experience'] ); ?>>
						<span class="llmsl-choice-body">
							<span class="llmsl-choice-title"><?php esc_html_e( 'Guide me through it', 'llms-ledger' ); ?></span>
							<span class="llmsl-choice-tag"><?php esc_html_e( 'Recommended', 'llms-ledger' ); ?></span>
							<span class="llmsl-choice-text"><?php esc_html_e( 'Answer three quick questions in plain English. No technical knowledge needed.', 'llms-ledger' ); ?></span>
						</span>
					</label>
					<label class="llmsl-choice">
						<input type="radio" name="experience" value="technical" <?php checked( 'technical', $s['experience'] ); ?>>
						<span class="llmsl-choice-body">
							<span class="llmsl-choice-title"><?php esc_html_e( 'I\'m technical', 'llms-ledger' ); ?></span>
							<span class="llmsl-choice-text"><?php esc_html_e( 'Go straight to every setting: write the Markdown yourself, choose sections, turn on or off the describedby link, and use the developer filter.', 'llms-ledger' ); ?></span>
						</span>
					</label>
				</div>
				<div class="llmsl-actions">
					<button type="button" class="llmsl-btn llmsl-btn-primary" data-go="choose"><?php esc_html_e( 'Continue', 'llms-ledger' ); ?></button>
				</div>
			</section>

			<section class="llmsl-card llmsl-step" data-step="2">
				<p class="llmsl-kicker"><?php esc_html_e( 'Question 1 of 3', 'llms-ledger' ); ?></p>
				<h2><label for="llmsl-summary"><?php esc_html_e( 'In one sentence, what does your business do?', 'llms-ledger' ); ?></label></h2>
				<p class="llmsl-lead"><?php esc_html_e( 'Say what you offer, who it\'s for and where. This is the first thing an AI assistant reads about you.', 'llms-ledger' ); ?></p>
				<input type="text" class="llmsl-input" id="llmsl-summary" name="summary" maxlength="300" value="<?php echo esc_attr( $summary ); ?>" placeholder="<?php esc_attr_e( 'Family-run bakery in Dublin, Ohio, making sourdough, cakes and custom wedding orders', 'llms-ledger' ); ?>">
				<p class="llmsl-error" hidden></p>
				<div class="llmsl-examples">
					<strong><?php esc_html_e( 'Good examples', 'llms-ledger' ); ?></strong>
					<ul>
						<li><?php esc_html_e( 'Licensed plumbers serving Columbus, Ohio, for repairs, water heaters and remodels.', 'llms-ledger' ); ?></li>
						<li><?php esc_html_e( 'Online shop selling handmade leather wallets and bags, shipping across the US.', 'llms-ledger' ); ?></li>
						<li><?php esc_html_e( 'Physical therapy clinic in Austin for sports injuries and post-surgery recovery.', 'llms-ledger' ); ?></li>
					</ul>
				</div>
				<div class="llmsl-actions">
					<button type="button" class="llmsl-btn" data-go="back"><?php esc_html_e( 'Back', 'llms-ledger' ); ?></button>
					<button type="button" class="llmsl-btn llmsl-btn-primary" data-go="next"><?php esc_html_e( 'Next', 'llms-ledger' ); ?></button>
				</div>
			</section>

			<section class="llmsl-card llmsl-step" data-step="3">
				<p class="llmsl-kicker"><?php esc_html_e( 'Question 2 of 3', 'llms-ledger' ); ?></p>
				<h2><?php esc_html_e( 'Which pages should AI assistants know about?', 'llms-ledger' ); ?></h2>
				<p class="llmsl-lead"><?php esc_html_e( 'Pick what a new customer needs most, like your services, prices, about and contact pages. We\'ve ticked some to start. Untick anything that isn\'t useful.', 'llms-ledger' ); ?></p>
				<?php if ( $sources ) : ?>
					<?php foreach ( $sources as $source ) : ?>
						<?php self::wizard_source( $source, $s ); ?>
					<?php endforeach; ?>
				<?php else : ?>
					<p class="llmsl-empty"><?php esc_html_e( 'Your site doesn\'t have any published pages yet. That\'s fine: your file will still have your business name and summary, and pages are added automatically when you publish them.', 'llms-ledger' ); ?></p>
				<?php endif; ?>
				<div class="llmsl-actions">
					<button type="button" class="llmsl-btn" data-go="back"><?php esc_html_e( 'Back', 'llms-ledger' ); ?></button>
					<button type="button" class="llmsl-btn llmsl-btn-primary" data-go="next"><?php esc_html_e( 'Next', 'llms-ledger' ); ?></button>
				</div>
			</section>

			<section class="llmsl-card llmsl-step" data-step="4">
				<p class="llmsl-kicker"><?php esc_html_e( 'Question 3 of 3', 'llms-ledger' ); ?></p>
				<h2><label for="llmsl-details"><?php esc_html_e( 'Anything else a customer should know?', 'llms-ledger' ); ?></label> <span class="llmsl-optional"><?php esc_html_e( 'Optional', 'llms-ledger' ); ?></span></h2>
				<p class="llmsl-lead"><?php esc_html_e( 'A few short facts help AI assistants answer questions about you correctly.', 'llms-ledger' ); ?></p>
				<textarea class="llmsl-input" id="llmsl-details" name="details" rows="4" placeholder="<?php esc_attr_e( "For example:\nOpen Tuesday to Sunday, 7am to 3pm.\nWe deliver within 20 miles of Dublin, Ohio.\nCall (614) 555-0100 or email hello@example.com.", 'llms-ledger' ); ?>"><?php echo esc_textarea( $details ); ?></textarea>
				<?php if ( '' !== $prefilled ) : ?>
					<p class="llmsl-note">
						<?php
						/* translators: %s: SEO plugin name, such as Rank Math. */
						printf( esc_html__( 'We filled this in from your %s settings. Check it\'s right, and add anything else a customer should know.', 'llms-ledger' ), esc_html( $prefilled ) );
						?>
					</p>
				<?php endif; ?>
				<p class="llmsl-hint"><?php esc_html_e( 'Ideas: opening hours, the area you serve, how to book or order, how to contact you.', 'llms-ledger' ); ?></p>
				<div class="llmsl-actions">
					<button type="button" class="llmsl-btn" data-go="back"><?php esc_html_e( 'Back', 'llms-ledger' ); ?></button>
					<button type="button" class="llmsl-btn llmsl-btn-primary" data-go="next"><?php esc_html_e( 'See my file', 'llms-ledger' ); ?></button>
				</div>
			</section>

			<section class="llmsl-card llmsl-step" data-step="5">
				<h2><?php esc_html_e( 'Here\'s what AI assistants will read', 'llms-ledger' ); ?></h2>
				<p class="llmsl-lead"><?php esc_html_e( 'Take a quick look. You can change your answers any time, and the file updates by itself when you add or edit pages.', 'llms-ledger' ); ?></p>
				<div class="llmsl-review">
					<ul class="llmsl-checks" aria-live="polite"></ul>
					<div class="llmsl-file">
						<div class="llmsl-file-bar"><span></span><span></span><span></span><code><?php echo esc_html( preg_replace( '#^https?://#', '', LLMs_Ledger_Server::url() ) ); ?></code></div>
						<pre class="llmsl-preview" tabindex="0"><?php esc_html_e( 'Building your file…', 'llms-ledger' ); ?></pre>
					</div>
				</div>
				<div class="llmsl-actions">
					<button type="button" class="llmsl-btn" data-go="back"><?php esc_html_e( 'Back', 'llms-ledger' ); ?></button>
					<button type="submit" class="llmsl-btn llmsl-btn-primary llmsl-btn-big"><?php esc_html_e( 'Publish my llms.txt', 'llms-ledger' ); ?></button>
				</div>
			</section>
		</form>
		<?php
	}

	/**
	 * One content type in the guided setup: tick boxes for short lists, a simple choice for long ones.
	 *
	 * @param array $source Source.
	 * @param array $s      Settings.
	 */
	private static function wizard_source( array $source, array $s ) {
		$key   = $source['key'];
		$name  = 'sources[' . $key . ']';
		$cfg   = LLMs_Ledger_Sources::config( $source, $s );
		$ticks = $source['post_type'] && 'post' !== $key && ( 'page' === $key || $source['count'] <= 30 );
		?>
		<fieldset class="llmsl-group">
			<legend>
				<?php echo esc_html( $source['label'] ); ?>
				<?php if ( $source['count'] ) : ?>
					<span class="llmsl-count"><?php echo esc_html( number_format_i18n( $source['count'] ) ); ?></span>
				<?php endif; ?>
			</legend>
			<?php if ( $ticks ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[mode]" value="pick">
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[heading]" value="<?php echo esc_attr( $cfg['heading'] ); ?>">
				<?php if ( 'page' !== $key ) : ?>
					<p class="llmsl-hint llmsl-hint-top">
						<?php
						/* translators: %s: content type name such as "services". */
						printf( esc_html__( 'Leave them all ticked and any new %s you publish are added automatically.', 'llms-ledger' ), esc_html( strtolower( $source['label'] ) ) );
						?>
					</p>
				<?php endif; ?>
				<div class="llmsl-pages">
					<?php
					$ticked = LLMs_Ledger_Sources::ticked( $source, $s );
					foreach ( LLMs_Ledger_Sources::choices( $source ) as $item ) :
						$note = LLMs_Ledger_Generator::note( $item );
						?>
						<label class="llmsl-page">
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[ids][]" value="<?php echo esc_attr( $item->ID ); ?>" <?php checked( in_array( $item->ID, $ticked, true ) ); ?>>
							<span>
								<span class="llmsl-page-title"><?php echo esc_html( $item->post_parent ? '— ' . get_the_title( $item ) : get_the_title( $item ) ); ?></span>
								<?php if ( '' !== $note ) : ?>
									<span class="llmsl-page-note"><?php echo esc_html( $note ); ?></span>
								<?php endif; ?>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<?php
				$mode  = in_array( $cfg['mode'], array( 'latest', 'all', 'off' ), true ) ? $cfg['mode'] : 'latest';
				$count = (int) $cfg['count'];
				?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[heading]" value="<?php echo esc_attr( $cfg['heading'] ); ?>">
				<div class="llmsl-options">
					<label>
						<input type="radio" name="<?php echo esc_attr( $name ); ?>[mode]" value="latest" <?php checked( 'latest', $mode ); ?>>
						<?php
						echo wp_kses(
							sprintf(
								self::latest_sentence( $source ),
								'<input type="number" class="llmsl-num" min="1" max="' . esc_attr( LLMs_Ledger_Sources::MAX_ITEMS ) . '" name="' . esc_attr( $name ) . '[count]" value="' . esc_attr( $count ) . '" aria-label="' . esc_attr__( 'How many', 'llms-ledger' ) . '">',
								esc_html( strtolower( $source['label'] ) )
							),
							self::input_kses()
						);
						?>
						<span class="llmsl-hint-inline"><?php esc_html_e( '(updates by itself)', 'llms-ledger' ); ?></span>
					</label>
					<?php if ( $source['count'] <= LLMs_Ledger_Sources::MAX_ITEMS ) : ?>
						<label>
							<input type="radio" name="<?php echo esc_attr( $name ); ?>[mode]" value="all" <?php checked( 'all', $mode ); ?>>
							<?php
							/* translators: %s: content type name. */
							printf( esc_html__( 'List all my %s', 'llms-ledger' ), esc_html( strtolower( $source['label'] ) ) );
							?>
						</label>
					<?php endif; ?>
					<label>
						<input type="radio" name="<?php echo esc_attr( $name ); ?>[mode]" value="off" <?php checked( 'off', $mode ); ?>>
						<?php
						/* translators: %s: content type name. */
						printf( esc_html__( 'Don\'t list %s', 'llms-ledger' ), esc_html( strtolower( $source['label'] ) ) );
						?>
					</label>
				</div>
			<?php endif; ?>
		</fieldset>
		<?php
	}

	/**
	 * "List my newest %1$s %2$s" (or next, or top), escaped, for the guided setup's count choice.
	 *
	 * @param array $source Source.
	 * @return string
	 */
	private static function latest_sentence( array $source ) {
		$order = isset( $source['order'] ) ? $source['order'] : 'newest';
		if ( 'next' === $order ) {
			/* translators: 1: number input, 2: content type name such as "events". */
			return esc_html__( 'List the next %1$s %2$s', 'llms-ledger' );
		}
		if ( 'top' === $order ) {
			/* translators: 1: number input, 2: content type name such as "best sellers". */
			return esc_html__( 'List my top %1$s %2$s', 'llms-ledger' );
		}
		/* translators: 1: number input, 2: content type name such as "blog posts". */
		return esc_html__( 'List my newest %1$s %2$s', 'llms-ledger' );
	}

	/**
	 * Allowed HTML for sentences with a number box in them.
	 *
	 * @return array
	 */
	private static function input_kses() {
		return array(
			'input' => array(
				'type'       => true,
				'class'      => true,
				'min'        => true,
				'max'        => true,
				'name'       => true,
				'value'      => true,
				'aria-label' => true,
			),
		);
	}

	/**
	 * One content type in the technical settings.
	 *
	 * @param array $source Source.
	 * @param array $s      Settings.
	 */
	private static function technical_source( array $source, array $s ) {
		$opt  = LLMs_Ledger_Settings::OPTION;
		$key  = $source['key'];
		$name = $opt . '[sources][' . $key . ']';
		$cfg  = LLMs_Ledger_Sources::config( $source, $s );
		$id   = 'llmsl-src-' . $key;
		?>
		<div class="llmsl-source">
			<div class="llmsl-source-head">
				<strong><?php echo esc_html( $source['label'] ); ?></strong>
				<code><?php echo esc_html( $key ); ?></code>
				<span class="llmsl-count"><?php echo esc_html( number_format_i18n( $source['count'] ) ); ?></span>
			</div>
			<div class="llmsl-source-fields">
				<label for="<?php echo esc_attr( $id ); ?>-mode"><?php esc_html_e( 'List', 'llms-ledger' ); ?></label>
				<select id="<?php echo esc_attr( $id ); ?>-mode" name="<?php echo esc_attr( $name ); ?>[mode]">
					<?php foreach ( LLMs_Ledger_Sources::modes( $source ) as $mode => $label ) : ?>
						<option value="<?php echo esc_attr( $mode ); ?>" <?php selected( $cfg['mode'], $mode ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="<?php echo esc_attr( $id ); ?>-count"><?php echo esc_html( LLMs_Ledger_Sources::count_word( $source ) ); ?></label>
				<input type="number" class="small-text" id="<?php echo esc_attr( $id ); ?>-count" min="1" max="<?php echo esc_attr( LLMs_Ledger_Sources::MAX_ITEMS ); ?>" name="<?php echo esc_attr( $name ); ?>[count]" value="<?php echo esc_attr( $cfg['count'] ); ?>">
				<label for="<?php echo esc_attr( $id ); ?>-heading"><?php esc_html_e( 'Heading', 'llms-ledger' ); ?></label>
				<input type="text" class="regular-text" id="<?php echo esc_attr( $id ); ?>-heading" name="<?php echo esc_attr( $name ); ?>[heading]" value="<?php echo esc_attr( $cfg['heading'] ); ?>" placeholder="<?php echo esc_attr( $source['heading'] ); ?>">
			</div>
			<?php
			$choices = LLMs_Ledger_Sources::choices( $source );
			if ( $choices ) :
				$ids = array_map( 'intval', (array) $cfg['ids'] );
				?>
				<details class="llmsl-pick"<?php echo 'pick' === $cfg['mode'] ? ' open' : ''; ?>>
					<summary><?php esc_html_e( 'Items for "Only the ones I tick"', 'llms-ledger' ); ?></summary>
					<div class="llmsl-scroll">
						<?php foreach ( $choices as $item ) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[ids][]" value="<?php echo esc_attr( $item->ID ); ?>" <?php checked( in_array( $item->ID, $ids, true ) ); ?>> <?php echo esc_html( $item->post_parent ? '— ' . get_the_title( $item ) : get_the_title( $item ) ); ?></label>
						<?php endforeach; ?>
					</div>
				</details>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Dashboard for people who chose the guided setup.
	 *
	 * @param array $s Settings.
	 */
	private static function render_simple( $s ) {
		$url  = LLMs_Ledger_Server::url();
		$text = LLMs_Ledger_Generator::build( $s );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message after the redirect.
		$published = isset( $_GET['published'] );
		?>
		<?php if ( $published ) : ?>
			<div class="llmsl-card llmsl-success">
				<h2><?php esc_html_e( 'You\'re all set. Your llms.txt is live!', 'llms-ledger' ); ?></h2>
				<p><?php esc_html_e( 'AI assistants can now find a clear summary of your business. There\'s nothing else you need to do: when you publish or edit pages, the file updates by itself.', 'llms-ledger' ); ?></p>
			</div>
		<?php endif; ?>

		<div class="llmsl-grid">
			<div class="llmsl-card">
				<h2><?php esc_html_e( 'Your llms.txt', 'llms-ledger' ); ?></h2>
				<?php if ( ! empty( $s['enabled'] ) ) : ?>
					<p class="llmsl-url"><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?></a></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Your llms.txt is turned off. Switch to the technical view to turn it back on.', 'llms-ledger' ); ?></p>
				<?php endif; ?>
				<div class="llmsl-actions llmsl-actions-left">
					<a class="llmsl-btn llmsl-btn-primary" href="<?php echo esc_url( self::validator_link( 'dashboard' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Check my score', 'llms-ledger' ); ?></a>
					<a class="llmsl-btn" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View my file', 'llms-ledger' ); ?></a>
					<a class="llmsl-btn" href="<?php echo esc_url( self::url( array( 'view' => 'setup' ) ) ); ?>"><?php esc_html_e( 'Change my answers', 'llms-ledger' ); ?></a>
				</div>
				<p class="llmsl-hint"><?php esc_html_e( '"Check my score" opens the free LLMs Ledger validator, which grades your file out of 100 and explains any fixes in plain English.', 'llms-ledger' ); ?></p>

				<h3><?php esc_html_e( 'Quick check', 'llms-ledger' ); ?></h3>
				<?php self::checks_list( $text ); ?>

				<h3><?php esc_html_e( 'It keeps itself up to date', 'llms-ledger' ); ?></h3>
				<p><?php esc_html_e( 'When you publish, edit or delete pages and posts, your file is rebuilt automatically. Come back here only if you want to change your answers.', 'llms-ledger' ); ?></p>

				<p class="llmsl-promo">
					<strong><?php esc_html_e( 'Want to know if it ever stops working?', 'llms-ledger' ); ?></strong>
					<?php esc_html_e( 'LLMs Ledger can check your llms.txt every night and email you if it breaks, for example after a hosting or theme change.', 'llms-ledger' ); ?>
					<a href="<?php echo esc_url( self::site_link( '/pricing', 'dashboard-monitoring' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See monitoring plans', 'llms-ledger' ); ?></a>
				</p>
				<?php self::addons_box(); ?>
			</div>

			<div class="llmsl-card">
				<h2><?php esc_html_e( 'What AI assistants will read', 'llms-ledger' ); ?></h2>
				<?php self::file_box( $text ); ?>
			</div>
		</div>

		<?php
		/**
		 * Fires below the simple dashboard's cards. Add-ons use it to show their status.
		 *
		 * @param array $s Plugin settings.
		 */
		do_action( 'llms_ledger_admin_cards', $s );
		?>

		<p class="llmsl-switch">
			<?php esc_html_e( 'Want full control?', 'llms-ledger' ); ?>
			<a href="<?php echo esc_url( self::view_link( 'technical' ) ); ?>"><?php esc_html_e( 'Switch to the technical view', 'llms-ledger' ); ?></a>
		</p>
		<?php
	}

	/**
	 * Full settings for technical users.
	 *
	 * @param array $s Settings.
	 */
	private static function render_technical( $s ) {
		$opt       = LLMs_Ledger_Settings::OPTION;
		$url       = LLMs_Ledger_Server::url();
		$text      = LLMs_Ledger_Generator::build( $s );
		?>
		<div class="llmsl-grid llmsl-grid-wide">
			<form class="llmsl-card" method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>
				<h2><?php esc_html_e( 'Settings', 'llms-ledger' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Publish', 'llms-ledger' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[enabled]" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?>> <?php esc_html_e( 'Serve the file at /llms.txt', 'llms-ledger' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Source', 'llms-ledger' ); ?></th>
						<td>
							<fieldset>
								<label><input type="radio" name="<?php echo esc_attr( $opt ); ?>[mode]" value="auto" <?php checked( 'auto', $s['mode'] ); ?>> <?php esc_html_e( 'Generate from the fields below', 'llms-ledger' ); ?></label><br>
								<label><input type="radio" name="<?php echo esc_attr( $opt ); ?>[mode]" value="custom" <?php checked( 'custom', $s['mode'] ); ?>> <?php esc_html_e( 'Serve my own Markdown (the "Custom file" box)', 'llms-ledger' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="llms-ledger-summary"><?php esc_html_e( 'Summary (blockquote)', 'llms-ledger' ); ?></label></th>
						<td>
							<input type="text" class="large-text" id="llms-ledger-summary" name="<?php echo esc_attr( $opt ); ?>[summary]" value="<?php echo esc_attr( $s['summary'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'description' ) ); ?>">
							<p class="description"><?php esc_html_e( 'The "> " line under the title. Empty uses the site tagline.', 'llms-ledger' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="llms-ledger-details"><?php esc_html_e( 'Details', 'llms-ledger' ); ?></label></th>
						<td>
							<textarea class="large-text" rows="3" id="llms-ledger-details" name="<?php echo esc_attr( $opt ); ?>[details]"><?php echo esc_textarea( $s['details'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Markdown between the summary and the first section. "#" and "##" headings become "###".', 'llms-ledger' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Sections', 'llms-ledger' ); ?></th>
						<td>
							<?php foreach ( LLMs_Ledger_Sources::all() as $source ) : ?>
								<?php self::technical_source( $source, $s ); ?>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'One "##" section per content type, including custom post types. Notes come from Yoast, Rank Math or AIOSEO meta descriptions, then excerpts. Add-ons can add sources with the llms_ledger_sources filter.', 'llms-ledger' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Extras', 'llms-ledger' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[include_more]" value="1" <?php checked( ! empty( $s['include_more'] ) ); ?>> <?php esc_html_e( '"More" section: privacy policy and XML sitemap', 'llms-ledger' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[describedby]" value="1" <?php checked( ! empty( $s['describedby'] ) ); ?>> <?php esc_html_e( '<link rel="describedby"> to the file on every page (llms.txt v2)', 'llms-ledger' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="llms-ledger-custom"><?php esc_html_e( 'Custom file', 'llms-ledger' ); ?></label></th>
						<td>
							<textarea class="large-text code" rows="8" id="llms-ledger-custom" name="<?php echo esc_attr( $opt ); ?>[custom]" placeholder="# <?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"><?php echo esc_textarea( $s['custom'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Served as is when "Serve my own Markdown" is selected. Tip: copy the generated file from the right and edit it.', 'llms-ledger' ); ?></p>
						</td>
					</tr>
				</table>
				<p><button type="submit" class="llmsl-btn llmsl-btn-primary"><?php esc_html_e( 'Save changes', 'llms-ledger' ); ?></button></p>
			</form>

			<div class="llmsl-side">
				<div class="llmsl-card">
					<h2><?php esc_html_e( 'Current file', 'llms-ledger' ); ?></h2>
					<?php if ( ! empty( $s['enabled'] ) ) : ?>
						<p class="llmsl-url"><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?></a></p>
					<?php endif; ?>
					<?php self::checks_list( $text ); ?>
					<?php self::file_box( $text ); ?>
					<div class="llmsl-actions llmsl-actions-left">
						<a class="llmsl-btn llmsl-btn-primary" href="<?php echo esc_url( self::validator_link( 'technical' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Validate on LLMs Ledger', 'llms-ledger' ); ?></a>
					</div>
				</div>
				<?php self::addons_box( true ); ?>
				<div class="llmsl-card">
					<h2><?php esc_html_e( 'For developers', 'llms-ledger' ); ?></h2>
					<p><?php esc_html_e( 'Change the generated lines before they\'re joined:', 'llms-ledger' ); ?></p>
					<pre class="llmsl-code">add_filter( 'llms_ledger_lines', function ( $lines, $settings ) {
	$lines[] = '';
	$lines[] = '## Docs';
	$lines[] = '- [API](https://example.com/api.md)';
	return $lines;
}, 10, 2 );</pre>
					<p class="llmsl-hint"><?php esc_html_e( 'The file is cached for an hour and rebuilt when posts, pages, the site title, tagline, permalinks or these settings change. It follows the llms.txt proposal v2.1.', 'llms-ledger' ); ?></p>
				</div>
			</div>
		</div>

		<?php
		/** This action is documented in includes/class-llms-ledger-admin.php */
		do_action( 'llms_ledger_admin_cards', $s );
		?>

		<p class="llmsl-switch">
			<a href="<?php echo esc_url( self::url( array( 'view' => 'setup' ) ) ); ?>"><?php esc_html_e( 'Run the guided setup', 'llms-ledger' ); ?></a>
			&middot;
			<a href="<?php echo esc_url( self::view_link( 'simple' ) ); ?>"><?php esc_html_e( 'Switch to the simple view', 'llms-ledger' ); ?></a>
		</p>
		<?php
	}

	/**
	 * Plugins that LLMs Ledger add-ons will cover, active on this site.
	 *
	 * @return string[] Display names.
	 */
	private static function addon_matches() {
		$active = (array) get_option( 'active_plugins', array() );
		$map    = array(
			'woocommerce/'                               => 'WooCommerce',
			'the-events-calendar/'                       => 'The Events Calendar',
			'events-manager/'                            => 'Events Manager',
			'ameliabooking/'                             => 'Amelia',
			'bookly-responsive-appointment-booking-tool/' => 'Bookly',
			'latepoint/'                                 => 'LatePoint',
			'simply-schedule-appointments/'              => 'Simply Schedule Appointments',
			'easy-digital-downloads/'                    => 'Easy Digital Downloads',
			'surecart/'                                  => 'SureCart',
			'wp-job-manager/'                            => 'WP Job Manager',
			'tutor/'                                     => 'Tutor LMS',
			'lifterlms/'                                 => 'LifterLMS',
			'give/'                                      => 'GiveWP',
			'betterdocs/'                                => 'BetterDocs',
		);
		$found = array();
		foreach ( $active as $plugin ) {
			foreach ( $map as $prefix => $name ) {
				if ( 0 === strpos( (string) $plugin, $prefix ) ) {
					$found[] = $name;
				}
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * A short note about add-ons, shown only when the site runs a plugin they'll cover.
	 *
	 * @param bool $card Wrap it in a card (technical view).
	 */
	private static function addons_box( $card = false ) {
		$matches = self::addon_matches();
		if ( ! $matches || defined( 'LLMS_LEDGER_ADDONS_VERSION' ) ) {
			return;
		}
		$names = implode( ', ', $matches );
		echo '<div class="' . esc_attr( $card ? 'llmsl-card llmsl-addons' : 'llmsl-addons' ) . '">';
		echo '<h3>' . esc_html__( 'Add-ons for your site', 'llms-ledger' ) . '</h3>';
		echo '<p>';
		echo wp_kses(
			sprintf(
				/* translators: %s: plugin names, such as WooCommerce. */
				esc_html__( 'You use %s. LLMs Ledger add-ons will list what those plugins hold, like products with prices, upcoming events or bookable services, in your llms.txt. They\'re included with every LLMs Ledger paid plan.', 'llms-ledger' ),
				'<strong>' . esc_html( $names ) . '</strong>'
			),
			array( 'strong' => array() )
		);
		echo ' <a href="' . esc_url( self::site_link( '/pricing', 'addons' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See plans', 'llms-ledger' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * Link that switches views.
	 *
	 * @param string $to 'simple' or 'technical'.
	 * @return string
	 */
	private static function view_link( $to ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'llms_ledger_view',
					'to'     => $to,
				),
				admin_url( 'admin-post.php' )
			),
			'llms_ledger_view'
		);
	}

	/**
	 * The quick checks as a list.
	 *
	 * @param string $text File text.
	 */
	private static function checks_list( $text ) {
		echo '<ul class="llmsl-checks">';
		foreach ( LLMs_Ledger_Generator::checks( $text ) as $check ) {
			echo '<li class="' . ( $check['ok'] ? 'is-ok' : 'is-bad' ) . '">' . esc_html( $check['label'] ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * The file in a window-style box with a copy button.
	 *
	 * @param string $text File text.
	 */
	private static function file_box( $text ) {
		?>
		<div class="llmsl-file">
			<div class="llmsl-file-bar"><span></span><span></span><span></span><code><?php echo esc_html( preg_replace( '#^https?://#', '', LLMs_Ledger_Server::url() ) ); ?></code><button type="button" class="llmsl-copy"><?php esc_html_e( 'Copy', 'llms-ledger' ); ?></button></div>
			<pre class="llmsl-preview" tabindex="0"><?php echo esc_html( $text ); ?></pre>
		</div>
		<?php
	}

	/**
	 * Overview: connection and AI readiness score, the file's status, AI crawlers at a glance.
	 */
	public static function render_overview() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s        = LLMs_Ledger_Settings::get();
		$messages = LLMs_Ledger_Connect::take_messages();
		echo '<div class="wrap llmsl">';
		echo '<h1 class="screen-reader-text">' . esc_html__( 'LLMs Ledger', 'llms-ledger' ) . '</h1>';
		self::header( $s, __( 'Overview', 'llms-ledger' ) );
		if ( '' !== $messages['notice'] ) {
			echo '<div class="llmsl-alert llmsl-alert-ok">' . esc_html( $messages['notice'] ) . '</div>';
		}
		if ( '' !== $messages['error'] ) {
			echo '<div class="llmsl-alert llmsl-alert-bad">' . esc_html( $messages['error'] ) . '</div>';
		}
		?>
		<div class="llmsl-grid llmsl-grid-wide">
			<div class="llmsl-main">
				<?php self::readiness_card(); ?>
			</div>
			<div class="llmsl-side">
				<?php
				self::file_card( $s );
				self::crawlers_card();
				self::addons_box( true );
				?>
			</div>
		</div>
		<?php
		/** This action is documented in includes/class-llms-ledger-admin.php */
		do_action( 'llms_ledger_admin_cards', $s );
		self::footer();
		echo '</div>';
	}

	/**
	 * A button that posts to admin-post.php with a nonce.
	 *
	 * @param string $action  Action name (also the nonce action).
	 * @param string $label   Button text.
	 * @param string $class   Extra classes.
	 * @param string $confirm Optional confirmation text (shown by the browser).
	 * @param string $icon    Optional icon name.
	 */
	private static function post_button( $action, $label, $class = '', $confirm = '', $icon = '' ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="llmsl-inline"<?php echo '' !== $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : ''; ?>>
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
			<?php wp_nonce_field( $action ); ?>
			<button type="submit" class="llmsl-btn <?php echo esc_attr( $class ); ?>" data-busy="<?php esc_attr_e( 'Working…', 'llms-ledger' ); ?>">
				<?php
				if ( '' !== $icon ) {
					self::icon( $icon );
				}
				?>
				<span><?php echo esc_html( $label ); ?></span>
			</button>
		</form>
		<?php
	}

	/**
	 * The connection card: an invitation to connect, a pending connect, or the score.
	 */
	private static function readiness_card() {
		if ( LLMs_Ledger_Connect::is_pending() ) {
			?>
			<div class="llmsl-card">
				<h2><?php esc_html_e( 'Almost connected', 'llms-ledger' ); ?></h2>
				<p class="llmsl-lead"><?php esc_html_e( 'LLMs Ledger hasn\'t seen this site\'s verification code yet. That\'s usually a page cache: clear your caching plugin\'s or host\'s cache, then try again.', 'llms-ledger' ); ?></p>
				<div class="llmsl-actions llmsl-actions-left">
					<?php
					self::post_button( 'llms_ledger_connect_retry', __( 'Try again', 'llms-ledger' ), 'llmsl-btn-primary' );
					self::post_button( 'llms_ledger_connect_cancel', __( 'Cancel', 'llms-ledger' ) );
					?>
				</div>
			</div>
			<?php
			return;
		}

		if ( ! LLMs_Ledger_Connect::is_connected() ) {
			?>
			<div class="llmsl-card llmsl-connect">
				<p class="llmsl-kicker"><?php esc_html_e( 'Free', 'llms-ledger' ); ?></p>
				<h2><?php esc_html_e( 'See how ready your site is for AI search', 'llms-ledger' ); ?></h2>
				<p class="llmsl-lead"><?php esc_html_e( 'Connect this site to a free LLMs Ledger account to see your AI readiness score here: whether ChatGPT, Claude and Perplexity can read your site, how well they understand it, and exactly what to fix.', 'llms-ledger' ); ?></p>
				<ul class="llmsl-checks">
					<li class="is-ok"><?php esc_html_e( 'Your score out of 100 and a plain-English list of fixes', 'llms-ledger' ); ?></li>
					<li class="is-ok"><?php esc_html_e( 'Proves you own the site for you (no code to paste)', 'llms-ledger' ); ?></li>
					<li class="is-ok"><?php esc_html_e( 'First site: a free 14-day trial of nightly checks and alerts, no card', 'llms-ledger' ); ?></li>
				</ul>
				<div class="llmsl-actions llmsl-actions-left">
					<?php self::post_button( 'llms_ledger_connect', __( 'Connect to LLMs Ledger', 'llms-ledger' ), 'llmsl-btn-primary llmsl-btn-big' ); ?>
				</div>
				<p class="llmsl-hint"><?php esc_html_e( 'You\'ll sign in or create a free account on llmsledger.com, then come straight back. Nothing is sent until you click Connect; after that, the plugin sends only this site\'s address and asks for its own status.', 'llms-ledger' ); ?></p>
			</div>
			<?php
			return;
		}

		$status = LLMs_Ledger_Connect::status();
		$r      = isset( $status['readiness'] ) && is_array( $status['readiness'] ) ? $status['readiness'] : null;
		$domain = '' !== $status['domain'] ? $status['domain'] : LLMs_Ledger_Connect::domain();
		$fixes  = array();
		if ( $r ) {
			foreach ( $r['to_fix'] as $code ) {
				if ( isset( $r['checks'][ $code ] ) ) {
					$fixes[ $code ] = $r['checks'][ $code ];
				}
			}
		}
		$tone = $r ? self::band_tone( $r['band'], $r['score'] ) : 'pending';
		?>
		<div class="llmsl-card llmsl-report">
			<div class="llmsl-score-head">
				<div>
					<p class="llmsl-eyebrow">
						<?php
						/* translators: %s: domain. */
						printf( esc_html__( '%s · AI readiness', 'llms-ledger' ), esc_html( $domain ) );
						?>
					</p>
					<?php if ( $r && null !== $r['score'] ) : ?>
						<h2 class="llmsl-band llmsl-tone-<?php echo esc_attr( $tone ); ?>"><?php echo esc_html( $r['band'] ); ?></h2>
						<p class="llmsl-report-sub">
							<?php
							$n = count( $fixes );
							echo esc_html(
								0 === $n
									? __( 'Nothing to fix. Your site has the basics AI tools need.', 'llms-ledger' )
									/* translators: %d: number of things to improve. */
									: sprintf( _n( '%d thing to improve.', '%d things to improve, most important first.', $n, 'llms-ledger' ), $n )
							);
							?>
						</p>
					<?php else : ?>
						<h2 class="llmsl-band"><?php esc_html_e( 'Your first score is on its way', 'llms-ledger' ); ?></h2>
						<p class="llmsl-report-sub"><?php esc_html_e( 'Click Re-check now, or come back in a few minutes.', 'llms-ledger' ); ?></p>
					<?php endif; ?>
				</div>
				<?php if ( $r && null !== $r['score'] ) : ?>
					<div class="llmsl-score llmsl-tone-<?php echo esc_attr( $tone ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: score. */ __( 'Score: %d out of 100', 'llms-ledger' ), $r['score'] ) ); ?>">
						<span class="llmsl-score-num"><?php echo esc_html( $r['score'] ); ?></span><span class="llmsl-score-of">/100</span>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( $r && $r['categories'] ) : ?>
				<div class="llmsl-bars">
					<?php foreach ( $r['categories'] as $cat ) : ?>
						<div class="llmsl-bar">
							<span class="llmsl-bar-label"><?php echo esc_html( $cat['name'] ); ?></span>
							<span class="llmsl-bar-track" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: category, 2: points, 3: maximum. */ __( '%1$s: %2$d of %3$d points', 'llms-ledger' ), $cat['name'], $cat['points'], $cat['max'] ) ); ?>"><span class="llmsl-bar-fill llmsl-fill-<?php echo esc_attr( self::score_tone( $cat['percent'] ) ); ?>" style="width: <?php echo esc_attr( $cat['percent'] ); ?>%"></span></span>
							<span class="llmsl-bar-num"><?php echo esc_html( $cat['max'] ? $cat['points'] . ' / ' . $cat['max'] : $cat['percent'] . '%' ); ?></span>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div class="llmsl-report-actions">
				<?php self::post_button( 'llms_ledger_recheck', __( 'Re-check now', 'llms-ledger' ), 'llmsl-btn-primary', '', 'refresh' ); ?>
				<?php if ( $r && '' !== $r['report_url'] ) : ?>
					<a class="llmsl-btn" href="<?php echo esc_url( self::utm( $r['report_url'], 'overview-report' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Full report', 'llms-ledger' ); ?><?php self::icon( 'external' ); ?></a>
				<?php endif; ?>
				<?php if ( ! empty( $status['dashboard_url'] ) ) : ?>
					<a class="llmsl-link" href="<?php echo esc_url( self::utm( $status['dashboard_url'], 'overview-dashboard' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open my LLMs Ledger dashboard', 'llms-ledger' ); ?></a>
				<?php endif; ?>
			</div>
			<p class="llmsl-report-note">
				<?php
				/* translators: %d: number of re-checks allowed per hour. */
				printf( esc_html__( 'Made a change? Re-check up to %d times an hour. LLMs Ledger also re-checks on its own.', 'llms-ledger' ), (int) $status['rechecks'] );
				?>
			</p>
		</div>

		<?php if ( $fixes ) : ?>
			<div class="llmsl-card llmsl-card-flush">
				<h2 class="llmsl-card-title"><?php esc_html_e( 'What to improve', 'llms-ledger' ); ?></h2>
				<ul class="llmsl-issues">
					<?php
					foreach ( $fixes as $code => $check ) :
						$fail = 'fail' === $check['status'];
						$here = self::fix_link( $code );
						$gain = max( 0, (int) $check['max'] - (int) $check['points'] );
						?>
						<li class="llmsl-issue <?php echo esc_attr( $fail ? 'is-fix' : 'is-improve' ); ?>">
							<?php self::icon( $fail ? 'x-circle' : 'alert' ); ?>
							<div class="llmsl-issue-body">
								<div class="llmsl-issue-head">
									<span><span class="llmsl-issue-label"><?php echo esc_html( $fail ? __( 'Fix', 'llms-ledger' ) : __( 'Improve', 'llms-ledger' ) ); ?></span><strong><?php echo esc_html( $check['title'] ); ?></strong></span>
									<?php if ( $gain ) : ?>
										<span class="llmsl-issue-pts">
											<?php
											/* translators: %d: points. */
											printf( esc_html__( '+%d pts', 'llms-ledger' ), (int) $gain );
											?>
										</span>
									<?php endif; ?>
								</div>
								<?php if ( '' !== $check['message'] ) : ?>
									<p><?php echo esc_html( $check['message'] ); ?></p>
								<?php endif; ?>
								<?php if ( '' !== $check['fix'] ) : ?>
									<div class="llmsl-howto"><strong><?php esc_html_e( 'How to fix:', 'llms-ledger' ); ?></strong> <?php echo esc_html( $check['fix'] ); ?></div>
								<?php endif; ?>
								<?php if ( $here ) : ?>
									<a class="llmsl-issue-link" href="<?php echo esc_url( $here['url'] ); ?>"><?php echo esc_html( $here['label'] ); ?> &rarr;</a>
								<?php endif; ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>

		<div class="llmsl-meta">
			<span class="llmsl-pill-status llmsl-status-<?php echo esc_attr( null !== $status['trial_days'] || ! empty( $status['paid'] ) ? 'current' : 'pending' ); ?>"><?php self::plan_line( $status ); ?></span>
			<?php if ( empty( $status['paid'] ) && ! empty( $status['plans_url'] ) ) : ?>
				<a href="<?php echo esc_url( self::utm( $status['plans_url'], 'overview-plans' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get nightly checks and alerts', 'llms-ledger' ); ?></a>
			<?php endif; ?>
			<?php if ( $r && $r['checked_at'] ) : ?>
				<span>
					<?php
					/* translators: %s: date and time. */
					printf( esc_html__( 'Checked %s', 'llms-ledger' ), esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $r['checked_at'] ) ) );
					?>
				</span>
			<?php endif; ?>
			<span class="llmsl-meta-end">
				<?php
				/* translators: %s: domain. */
				printf( esc_html__( 'Connected as %s', 'llms-ledger' ), esc_html( $domain ) );
				self::post_button( 'llms_ledger_disconnect', __( 'Disconnect', 'llms-ledger' ), 'llmsl-btn-link', __( 'Disconnect this site from LLMs Ledger? Your llms.txt keeps working; you just won\'t see your score here.', 'llms-ledger' ) );
				?>
			</span>
		</div>
		<?php
	}

	/**
	 * Tone for the score: the same bands as the report on llmsledger.com.
	 *
	 * @param string   $band  Band name from LLMs Ledger.
	 * @param int|null $score Score.
	 * @return string good, ok or bad.
	 */
	private static function band_tone( $band, $score ) {
		if ( 'Ready' === $band ) {
			return 'good';
		}
		if ( 'Getting there' === $band ) {
			return 'ok';
		}
		return '' === $band ? self::score_tone( (int) $score ) : 'bad';
	}

	/**
	 * Small inline icons (Feather style, the same family as llmsledger.com). Static markup only.
	 *
	 * @param string $name Icon name.
	 */
	public static function icon( $name ) {
		$paths = array(
			'check'    => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4 12 14.01l-3-3"/>',
			'x-circle' => '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6M9 9l6 6"/>',
			'alert'    => '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/>',
			'external' => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6M10 14 21 3"/>',
			'refresh'  => '<path d="M23 4v6h-6M1 20v-6h6"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>',
			'link'     => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
		);
		if ( ! isset( $paths[ $name ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup from the list above.
		echo '<svg class="llmsl-icon llmsl-icon-' . esc_attr( $name ) . '" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * "Nightly plan · free trial, 9 days left", or "Free plan · See monitoring plans".
	 *
	 * @param array $status Connection status.
	 */
	private static function plan_line( array $status ) {
		$plan = isset( $status['plan'] ) ? $status['plan'] : 'Free';
		if ( null !== $status['trial_days'] ) {
			/* translators: 1: plan name, 2: days left. */
			echo esc_html( sprintf( _n( '%1$s plan · free trial, %2$d day left', '%1$s plan · free trial, %2$d days left', (int) $status['trial_days'], 'llms-ledger' ), $plan, (int) $status['trial_days'] ) );
			return;
		}
		/* translators: %s: plan name. */
		echo esc_html( sprintf( __( '%s plan', 'llms-ledger' ), $plan ) );
	}

	/**
	 * Adds this plugin's UTM tags to an llmsledger.com address from the API.
	 *
	 * @param string $url     Address.
	 * @param string $content Where in the plugin the link is.
	 * @return string
	 */
	private static function utm( $url, $content ) {
		return add_query_arg(
			array(
				'utm_source'   => 'wp-plugin',
				'utm_medium'   => 'plugin',
				'utm_campaign' => 'llms-ledger-plugin',
				'utm_content'  => $content,
			),
			$url
		);
	}

	/**
	 * Colour for a score: good, ok or low.
	 *
	 * @param int $score 0 to 100.
	 * @return string
	 */
	private static function score_tone( $score ) {
		$score = (int) $score;
		return $score >= 80 ? 'good' : ( $score >= 50 ? 'ok' : 'low' );
	}

	/**
	 * Where in WordPress a readiness fix can be made, when it's somewhere this plugin knows.
	 *
	 * @param string $code Check code.
	 * @return array{url:string,label:string}|null
	 */
	private static function fix_link( $code ) {
		switch ( $code ) {
			case 'llms-txt':
				return array(
					'url'   => self::url(),
					'label' => __( 'Open llms.txt file', 'llms-ledger' ),
				);
			case 'ai-search-access':
			case 'ai-training':
				return array(
					'url'   => self::crawlers_url(),
					'label' => __( 'Open AI crawlers', 'llms-ledger' ),
				);
			case 'noindex':
				return array(
					'url'   => admin_url( 'options-reading.php' ),
					'label' => __( 'Open Settings > Reading', 'llms-ledger' ),
				);
			case 'title':
				return array(
					'url'   => admin_url( 'options-general.php' ),
					'label' => __( 'Open Settings > General', 'llms-ledger' ),
				);
			case 'https':
				return array(
					'url'   => admin_url( 'site-health.php' ),
					'label' => __( 'Open Site Health', 'llms-ledger' ),
				);
			default:
				return null;
		}
	}

	/**
	 * The file at a glance (Overview).
	 *
	 * @param array $s Settings.
	 */
	private static function file_card( $s ) {
		?>
		<div class="llmsl-card">
			<h2><?php esc_html_e( 'Your llms.txt', 'llms-ledger' ); ?></h2>
			<?php if ( empty( $s['setup_done'] ) ) : ?>
				<p><?php esc_html_e( 'Not set up yet. The guided setup takes about two minutes.', 'llms-ledger' ); ?></p>
				<div class="llmsl-actions llmsl-actions-left"><a class="llmsl-btn llmsl-btn-primary" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Set up llms.txt', 'llms-ledger' ); ?></a></div>
			<?php else : ?>
				<?php if ( ! empty( $s['enabled'] ) ) : ?>
					<p class="llmsl-url"><a href="<?php echo esc_url( LLMs_Ledger_Server::url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( LLMs_Ledger_Server::url() ); ?></a></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Turned off.', 'llms-ledger' ); ?></p>
				<?php endif; ?>
				<?php self::checks_list( LLMs_Ledger_Generator::get() ); ?>
				<div class="llmsl-actions llmsl-actions-left"><a class="llmsl-btn" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Edit llms.txt', 'llms-ledger' ); ?></a></div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * AI crawlers at a glance (Overview): access from the kept robots.txt check and this month's visits.
	 */
	private static function crawlers_card() {
		$access  = LLMs_Ledger_Crawlers::access();
		$bots    = LLMs_Ledger_Crawlers::bots();
		$blocked = array(
			'search'   => array(),
			'training' => array(),
		);
		foreach ( $access as $token => $state ) {
			if ( in_array( $state, array( 'blocked', 'blocked_here' ), true ) ) {
				$blocked[ $bots[ $token ]['kind'] ][] = $token;
			}
		}
		$visits = LLMs_Ledger_Crawlers::visits();
		?>
		<div class="llmsl-card">
			<h2><?php esc_html_e( 'AI crawlers', 'llms-ledger' ); ?></h2>
			<ul class="llmsl-checks">
				<?php if ( $blocked['search'] ) : ?>
					<li class="is-bad">
						<?php
						/* translators: %s: crawler names. */
						printf( esc_html__( 'Blocked AI search tools: %s', 'llms-ledger' ), esc_html( implode( ', ', $blocked['search'] ) ) );
						?>
					</li>
				<?php else : ?>
					<li class="is-ok"><?php esc_html_e( 'AI search tools can read your site', 'llms-ledger' ); ?></li>
				<?php endif; ?>
				<li class="is-ok">
					<?php
					echo esc_html(
						$blocked['training']
							/* translators: %s: crawler names. */
							? sprintf( __( 'Training crawlers blocked: %s', 'llms-ledger' ), implode( ', ', $blocked['training'] ) )
							: __( 'Training crawlers allowed', 'llms-ledger' )
					);
					?>
				</li>
			</ul>
			<h3><?php esc_html_e( 'Read your llms.txt this month', 'llms-ledger' ); ?></h3>
			<?php if ( $visits['this'] ) : ?>
				<ul class="llmsl-visits">
					<?php foreach ( array_slice( $visits['this'], 0, 5, true ) as $name => $count ) : ?>
						<li><span><?php echo esc_html( $name ); ?></span><strong><?php echo esc_html( number_format_i18n( $count ) ); ?></strong></li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="llmsl-hint llmsl-hint-flat"><?php esc_html_e( 'No AI crawler visits counted yet this month.', 'llms-ledger' ); ?></p>
			<?php endif; ?>
			<div class="llmsl-actions llmsl-actions-left"><a class="llmsl-btn" href="<?php echo esc_url( self::crawlers_url() ); ?>"><?php esc_html_e( 'Manage AI crawlers', 'llms-ledger' ); ?></a></div>
		</div>
		<?php
	}

	/**
	 * AI crawlers: who can read the site, optional blocks, and visits to llms.txt.
	 */
	public static function render_crawlers() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s        = LLMs_Ledger_Settings::get();
		$bots     = LLMs_Ledger_Crawlers::bots();
		$access   = LLMs_Ledger_Crawlers::access();
		$blocked  = LLMs_Ledger_Crawlers::blocked();
		$physical = LLMs_Ledger_Crawlers::has_physical_robots();
		$visits   = LLMs_Ledger_Crawlers::visits();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message after the redirect.
		$saved = isset( $_GET['saved'] );
		$kinds = array(
			'search'   => array(
				__( 'AI search and answers', 'llms-ledger' ),
				__( 'These fetch your pages so AI assistants can answer questions and link to you. Blocking them keeps your site out of those answers, so we recommend allowing them.', 'llms-ledger' ),
			),
			'training' => array(
				__( 'AI model training', 'llms-ledger' ),
				__( 'These collect content to train AI models. Blocking them is a fair choice and doesn\'t stop AI search tools from finding and citing you.', 'llms-ledger' ),
			),
		);
		$labels = array(
			'allowed'      => __( 'Allowed', 'llms-ledger' ),
			'blocked_here' => __( 'Blocked here', 'llms-ledger' ),
			'blocked'      => __( 'Blocked by your robots.txt', 'llms-ledger' ),
			'unknown'      => __( 'Couldn\'t check', 'llms-ledger' ),
		);
		echo '<div class="wrap llmsl">';
		echo '<h1 class="screen-reader-text">' . esc_html__( 'AI crawlers', 'llms-ledger' ) . '</h1>';
		self::header( $s, __( 'AI crawlers', 'llms-ledger' ) );
		if ( $saved ) {
			echo '<div class="llmsl-alert llmsl-alert-ok">' . esc_html__( 'Saved. Your robots.txt is updated.', 'llms-ledger' ) . '</div>';
		}
		if ( $physical ) {
			echo '<div class="llmsl-alert">' . esc_html__( 'Your site has a real robots.txt file in its main folder, so your web server sends that file and blocks set here have no effect. Edit that file instead (or ask whoever manages your hosting), or delete it to let WordPress and this plugin manage robots.txt.', 'llms-ledger' ) . '</div>';
		}
		if ( ! get_option( 'blog_public' ) ) {
			echo '<div class="llmsl-alert">' . esc_html__( 'Your site asks search engines not to index it (Settings > Reading), so WordPress\'s robots.txt already blocks every crawler.', 'llms-ledger' ) . '</div>';
		}
		?>
		<div class="llmsl-grid llmsl-grid-wide">
			<form class="llmsl-card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="llms_ledger_crawlers">
				<?php wp_nonce_field( 'llms_ledger_crawlers' ); ?>
				<h2><?php esc_html_e( 'Who can read your site', 'llms-ledger' ); ?></h2>
				<p class="llmsl-lead"><?php esc_html_e( 'Based on your site\'s robots.txt right now. Tick a crawler to block it: this plugin adds the rule to your robots.txt (untick to remove it). It never changes rules that came from somewhere else.', 'llms-ledger' ); ?></p>
				<?php foreach ( $kinds as $kind => $text ) : ?>
					<h3><?php echo esc_html( $text[0] ); ?></h3>
					<p class="llmsl-hint llmsl-hint-flat"><?php echo esc_html( $text[1] ); ?></p>
					<table class="llmsl-table">
						<thead><tr><th><?php esc_html_e( 'Block', 'llms-ledger' ); ?></th><th><?php esc_html_e( 'Crawler', 'llms-ledger' ); ?></th><th><?php esc_html_e( 'What it does', 'llms-ledger' ); ?></th><th><?php esc_html_e( 'Now', 'llms-ledger' ); ?></th></tr></thead>
						<tbody>
						<?php
						foreach ( $bots as $token => $bot ) :
							if ( $kind !== $bot['kind'] ) {
								continue;
							}
							$state = isset( $access[ $token ] ) ? $access[ $token ] : 'unknown';
							?>
							<tr>
								<td><input type="checkbox" name="blocked[]" value="<?php echo esc_attr( $token ); ?>" id="llmsl-bot-<?php echo esc_attr( sanitize_key( $token ) ); ?>" <?php checked( in_array( $token, $blocked, true ) ); ?> <?php disabled( $physical ); ?>></td>
								<td><label for="llmsl-bot-<?php echo esc_attr( sanitize_key( $token ) ); ?>"><code><?php echo esc_html( $token ); ?></code><br><span class="llmsl-hint-inline"><?php echo esc_html( $bot['owner'] ); ?></span></label></td>
								<td><?php echo esc_html( $bot['what'] ); ?></td>
								<td><span class="llmsl-state llmsl-state-<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $labels[ $state ] ); ?></span></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endforeach; ?>
				<p><button type="submit" class="llmsl-btn llmsl-btn-primary" <?php disabled( $physical ); ?>><?php esc_html_e( 'Save', 'llms-ledger' ); ?></button>
				<a class="llmsl-btn" href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View robots.txt', 'llms-ledger' ); ?></a></p>
			</form>

			<div class="llmsl-side">
				<div class="llmsl-card">
					<h2><?php esc_html_e( 'Read your llms.txt', 'llms-ledger' ); ?></h2>
					<p class="llmsl-hint llmsl-hint-flat"><?php esc_html_e( 'AI crawlers and search engines that fetched your llms.txt, counted on this site only. Visits answered by a page cache or CDN don\'t reach WordPress, so these are a minimum.', 'llms-ledger' ); ?></p>
					<h3><?php esc_html_e( 'This month', 'llms-ledger' ); ?></h3>
					<?php self::visits_list( $visits['this'], $visits['last'] ); ?>
					<?php if ( $visits['previous'] ) : ?>
						<h3><?php esc_html_e( 'Last month', 'llms-ledger' ); ?></h3>
						<?php self::visits_list( $visits['previous'], array() ); ?>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
		self::footer();
		echo '</div>';
	}

	/**
	 * A list of visit counts.
	 *
	 * @param array $counts Name => count.
	 * @param array $last   Name => last visit timestamp.
	 */
	private static function visits_list( array $counts, array $last ) {
		if ( ! $counts ) {
			echo '<p class="llmsl-hint llmsl-hint-flat">' . esc_html__( 'None counted yet.', 'llms-ledger' ) . '</p>';
			return;
		}
		echo '<ul class="llmsl-visits">';
		foreach ( $counts as $name => $count ) {
			echo '<li><span>' . esc_html( $name );
			if ( isset( $last[ $name ] ) ) {
				/* translators: %s: how long ago, such as "3 hours". */
				echo ' <em>' . esc_html( sprintf( __( 'last %s ago', 'llms-ledger' ), human_time_diff( (int) $last[ $name ] ) ) ) . '</em>';
			}
			echo '</span><strong>' . esc_html( number_format_i18n( (int) $count ) ) . '</strong></li>';
		}
		echo '</ul>';
	}

	/**
	 * Saves the AI crawler blocks.
	 */
	public static function handle_crawlers() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'llms-ledger' ) );
		}
		check_admin_referer( 'llms_ledger_crawlers' );
		$tokens = isset( $_POST['blocked'] ) && is_array( $_POST['blocked'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['blocked'] ) ) : array();
		LLMs_Ledger_Crawlers::save_blocked( $tokens );
		wp_safe_redirect( add_query_arg( 'saved', 1, self::crawlers_url() ) );
		exit;
	}

	/**
	 * Dashboard widget with the AI readiness score, for connected sites only (unconnected sites get no widget, so the
	 * WordPress dashboard never carries an offer).
	 */
	public static function dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) || ! LLMs_Ledger_Connect::is_connected() ) {
			return;
		}
		wp_add_dashboard_widget( 'llms_ledger_readiness', __( 'AI readiness (LLMs Ledger)', 'llms-ledger' ), array( __CLASS__, 'render_widget' ) );
	}

	/**
	 * The dashboard widget. Uses the kept status only (a stale one is refreshed in the background).
	 */
	public static function render_widget() {
		$status = LLMs_Ledger_Connect::status( false );
		$r      = isset( $status['readiness'] ) && is_array( $status['readiness'] ) ? $status['readiness'] : null;
		echo '<div class="llmsl-widget">';
		if ( ! $r || null === $r['score'] ) {
			echo '<p>' . esc_html__( 'Your AI readiness score will appear here after the first check.', 'llms-ledger' ) . '</p>';
		} else {
			$tone = self::band_tone( $r['band'], $r['score'] );
			echo '<div class="llmsl-widget-head"><div>';
			echo '<p class="llmsl-widget-domain">' . esc_html( '' !== $status['domain'] ? $status['domain'] : LLMs_Ledger_Connect::domain() ) . '</p>';
			echo '<p class="llmsl-widget-band llmsl-tone-' . esc_attr( $tone ) . '">' . esc_html( $r['band'] ) . '</p>';
			echo '</div><div class="llmsl-widget-score"><strong class="llmsl-tone-' . esc_attr( $tone ) . '">' . esc_html( $r['score'] ) . '</strong><span>/100</span></div></div>';
			$shown = 0;
			echo '<ul>';
			foreach ( $r['to_fix'] as $code ) {
				if ( isset( $r['checks'][ $code ] ) && $shown < 3 ) {
					$fail = 'fail' === $r['checks'][ $code ]['status'];
					echo '<li class="' . esc_attr( $fail ? 'is-fix' : 'is-improve' ) . '">';
					self::icon( $fail ? 'x-circle' : 'alert' );
					echo '<span>' . esc_html( $r['checks'][ $code ]['title'] ) . '</span></li>';
					++$shown;
				}
			}
			echo '</ul>';
			if ( ! $shown ) {
				echo '<p>' . esc_html__( 'Nothing to fix. AI assistants can read and understand your site.', 'llms-ledger' ) . '</p>';
			}
		}
		echo '<p><a href="' . esc_url( self::overview_url() ) . '">' . esc_html__( 'See the details and how to fix them', 'llms-ledger' ) . ' &rarr;</a></p>';
		echo '</div>';
	}
}
