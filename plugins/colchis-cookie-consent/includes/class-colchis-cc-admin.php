<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's page in wp-admin: an item of its own in the left menu ("Colchis Cookies"), with tabs.
 *
 * Everything on the page is plain HTML and one stylesheet and script, loaded on this page only. Nothing here
 * contacts a Colchis server until the site owner presses the Connect button; the one exception that applies only
 * to an already connected site is the connection check at the top of the Overview tab (see connection_status()).
 */
class Colchis_CC_Admin {

	const PAGE = Colchis_CC_Connect::PAGE;

	/**
	 * The cookie mark as a menu icon: 20 × 20, one colour. WordPress repaints it to match the admin colour scheme.
	 * Source (what the base64 text below says):
	 * <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="black"><path fill-rule="evenodd" d="M17.959 7.019A8.5 8.5 0 1 1 12.981 2.041A3.6 3.6 0 0 0 17.959 7.019ZM7 5.9a1.1 1.1 0 1 0 0 2.2a1.1 1.1 0 1 0 0-2.2ZM6.2 11.4a1.1 1.1 0 1 0 0 2.2a1.1 1.1 0 1 0 0-2.2ZM11.6 13a1.1 1.1 0 1 0 0 2.2a1.1 1.1 0 1 0 0-2.2ZM11 8.3a.9.9 0 1 0 0 1.8a.9.9 0 1 0 0-1.8Z"/></svg>
	 */
	const MENU_ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCIgZmlsbD0iYmxhY2siPjxwYXRoIGZpbGwtcnVsZT0iZXZlbm9kZCIgZD0iTTE3Ljk1OSA3LjAxOUE4LjUgOC41IDAgMSAxIDEyLjk4MSAyLjA0MUEzLjYgMy42IDAgMCAwIDE3Ljk1OSA3LjAxOVpNNyA1LjlhMS4xIDEuMSAwIDEgMCAwIDIuMmExLjEgMS4xIDAgMSAwIDAtMi4yWk02LjIgMTEuNGExLjEgMS4xIDAgMSAwIDAgMi4yYTEuMSAxLjEgMCAxIDAgMC0yLjJaTTExLjYgMTNhMS4xIDEuMSAwIDEgMCAwIDIuMmExLjEgMS4xIDAgMSAwIDAtMi4yWk0xMSA4LjNhLjkuOSAwIDEgMCAwIDEuOGEuOS45IDAgMSAwIDAtMS44WiIvPjwvc3ZnPgo=';

	/** Colours offered in the colour sample on the Banner tab (see colour_card()). The first one is the banner's own. */
	const SWATCHES = array( '#B87333', '#1C1A18', '#3F4B5B', '#2F7D5B', '#2563EB', '#B4235A' );

	private $hook = '';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_init', array( $this, 'redirect_old_url' ) );
		add_action( 'admin_init', array( $this, 'privacy_policy_content' ) );
		add_action( 'admin_notices', array( $this, 'conflict_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/colchis-cookie-consent.php' ), array( $this, 'action_links' ) );
	}

	/**
	 * Suggested text for Settings → Privacy (the site owner's privacy policy page).
	 */
	public function privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<h2>' . esc_html__( 'Cookie consent banner', 'colchis-cookie-consent' ) . '</h2>';
		$text .= '<p>' . esc_html__( 'This site uses the Colchis Cookie Consent plugin. When a visitor makes a choice in the cookie banner, the choice is stored in a cookie named colchis_consent in the visitor’s browser (the cookie contains the chosen categories and a time stamp, no name or contact data). Trackers that need consent are not loaded before the visitor agrees.', 'colchis-cookie-consent' ) . '</p>';
		if ( Colchis_CC_Settings::is_connected() ) {
			$text .= '<p>' . esc_html__( 'This site is connected to the Colchis service (colchislab.com), which provides the interface of the cookie banner (texts, styles and dialogs, loaded from cdn.colchislab.com) and its settings (loaded from api.colchislab.com). The script that blocks trackers is a file of this plugin on this site. To keep proof of consent, each choice is sent to the service together with the site’s domain, a random anonymous visitor ID, the language, the page address and the browser name. The consent record keeps only a shortened, one-way hashed form of the IP address; the service’s server logs keep the IP address for a limited time for security.', 'colchis-cookie-consent' ) . '</p>';
		}
		wp_add_privacy_policy_content( __( 'Colchis Cookie Consent', 'colchis-cookie-consent' ), wp_kses_post( wpautop( $text, false ) ) );
	}

	// ------------------------------------------------------------------------------------------ menu, links, assets

	public function add_menu() {
		$this->hook = add_menu_page(
			__( 'Colchis Cookie Consent', 'colchis-cookie-consent' ),
			__( 'Colchis Cookies', 'colchis-cookie-consent' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' ),
			self::MENU_ICON,
			'58.7'
		);
		if ( $this->hook ) {
			add_action( 'load-' . $this->hook, array( 'Colchis_CC_Connect', 'on_page_load' ) );
		}
	}

	/** Until 0.8.0 the page lived under Settings. Bookmarks and old links still work. */
	public function redirect_old_url() {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only compares the page name, then goes to the same page in its new place.
		if ( 'options-general.php' === $pagenow && isset( $_GET['page'] ) && self::PAGE === $_GET['page'] ) {
			wp_safe_redirect( Colchis_CC_Connect::page_url() );
			exit;
		}
	}

	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( Colchis_CC_Connect::page_url() ) . '">' . esc_html__( 'Settings', 'colchis-cookie-consent' ) . '</a>' );
		return $links;
	}

	public function enqueue( $hook_suffix ) {
		if ( ! $this->hook || $hook_suffix !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'colchis-cc-admin', COLCHIS_CC_PLUGIN_URL . 'assets/admin.css', array(), COLCHIS_CC_VERSION );
		wp_enqueue_script( 'colchis-cc-admin', COLCHIS_CC_PLUGIN_URL . 'assets/admin.js', array(), COLCHIS_CC_VERSION, true );
		wp_localize_script(
			'colchis-cc-admin',
			'colchisCC',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => Colchis_CC_Connect::AJAX_STATUS,
				'nonce'   => wp_create_nonce( Colchis_CC_Connect::AJAX_STATUS ),
				'i18n'    => array(
					'checking' => __( 'Waiting for you to finish in the Colchis dashboard…', 'colchis-cookie-consent' ),
					'offline'  => __( 'Could not ask Colchis just now. Trying again…', 'colchis-cookie-consent' ),
				),
			)
		);
	}

	public function register() {
		register_setting(
			'colchis_cc_group',
			COLCHIS_CC_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Colchis_CC_Settings', 'sanitize' ),
				'default'           => Colchis_CC_Settings::defaults(),
			)
		);
	}

	/**
	 * Other cookie plugins running next to ours = two banners and double blocking.
	 */
	private function active_conflicts() {
		$known = array(
			'cookie-law-info/cookie-law-info.php'              => 'CookieYes',
			'complianz-gdpr/complianz-gpdr.php'                => 'Complianz',
			'cookiebot/cookiebot.php'                          => 'Cookiebot',
			'gdpr-cookie-compliance/moove-gdpr.php'            => 'GDPR Cookie Compliance',
			'real-cookie-banner/index.php'                     => 'Real Cookie Banner',
			'cookie-notice/cookie-notice.php'                  => 'Cookie Notice',
			'borlabs-cookie/borlabs-cookie.php'                => 'Borlabs Cookie',
			'iubenda-cookie-law-solution/iubenda_cookie_solution.php' => 'iubenda',
		);
		$active = array();
		foreach ( $known as $file => $name ) {
			if ( is_plugin_active( $file ) ) {
				$active[] = $name;
			}
		}
		return $active;
	}

	public function conflict_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'toplevel_page_' . self::PAGE !== $screen->id ) {
			return;
		}
		$active = $this->active_conflicts();
		if ( ! $active ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: list of plugin names */
					__( 'Another cookie plugin is active: %s. Deactivate it so visitors do not see two banners.', 'colchis-cookie-consent' ),
					implode( ', ', $active )
				)
			)
		);
	}

	/**
	 * Asks the platform whether this site's domain is registered and verified. Only for a connected site.
	 * Cached for 5 minutes; "Check again" bypasses the cache.
	 *
	 * @return array{state:string,message:string}
	 */
	private function connection_status( $force = false ) {
		$host = Colchis_CC_Settings::site_host();
		$key  = 'colchis_cc_conn_' . md5( $host );
		if ( ! $force ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$response = wp_remote_get(
			trailingslashit( COLCHIS_CC_API_URL ) . 'v1/banner/' . rawurlencode( $host ),
			array(
				'timeout' => 8,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			$result = array(
				'state'   => 'error',
				'message' => __( 'Could not reach the Colchis platform. The banner still works with default settings; try again later.', 'colchis-cookie-consent' ),
			);
			// Short cache so a temporary outage does not slow down the settings page.
			set_transient( $key, $result, MINUTE_IN_SECONDS );
			return $result;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		// The server-side consent cookie must be scoped exactly as the banner scopes it.
		Colchis_CC_Consent_Cookie::set_scope( is_array( $data ) && ! empty( $data['registered'] ) );
		if ( is_array( $data ) && ! empty( $data['registered'] ) ) {
			$result = array(
				'state'   => 'ok',
				'message' => __( 'Your site is registered and verified. Settings from your dashboard are applied to the banner.', 'colchis-cookie-consent' ),
			);
		} else {
			$result = array(
				'state'   => 'unregistered',
				'message' => __( 'This domain is not registered yet. The banner already blocks trackers and shows the default design, but consents are not logged until the site is added in the Colchis dashboard.', 'colchis-cookie-consent' ),
			);
		}
		set_transient( $key, $result, 5 * MINUTE_IN_SECONDS );
		return $result;
	}

	// ------------------------------------------------------------------------------------------ small pieces

	/** @return array<string,string> tab slug => label */
	private function tabs() {
		return array(
			'overview' => __( 'Overview', 'colchis-cookie-consent' ),
			'banner'   => __( 'Banner', 'colchis-cookie-consent' ),
			'blocking' => __( 'Blocking', 'colchis-cookie-consent' ),
			'help'     => __( 'Help & data', 'colchis-cookie-consent' ),
		);
	}

	private function initial_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chooses which tab is open, nothing more.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		return isset( $this->tabs()[ $tab ] ) ? $tab : 'overview';
	}

	/** Small fixed pictures. The markup is static (nothing from a visitor or a setting goes into it). */
	private function icon( $name ) {
		$paths = array(
			'check' => '<path d="M5 10.5l3.2 3.2L15 6.8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
			'warn'  => '<path d="M10 3.2l7.2 12.6H2.8L10 3.2z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M10 8v3.4M10 13.6v.1" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
			'off'   => '<circle cx="10" cy="10" r="6.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M6 10h8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
			'arrow' => '<path d="M4 10h11M11 5.5L15.5 10 11 14.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
			'cookie' => '<path fill="currentColor" fill-rule="evenodd" d="M17.959 7.019A8.5 8.5 0 1 1 12.981 2.041A3.6 3.6 0 0 0 17.959 7.019ZM7 5.9a1.1 1.1 0 1 0 0 2.2a1.1 1.1 0 1 0 0-2.2ZM6.2 11.4a1.1 1.1 0 1 0 0 2.2a1.1 1.1 0 1 0 0-2.2ZM11.6 13a1.1 1.1 0 1 0 0 2.2a1.1 1.1 0 1 0 0-2.2ZM11 8.3a.9.9 0 1 0 0 1.8a.9.9 0 1 0 0-1.8Z"/>',
		);
		$path = isset( $paths[ $name ] ) ? $paths[ $name ] : '';
		return '<svg class="cc-ico cc-ico-' . esc_attr( $name ) . '" viewBox="0 0 20 20" width="20" height="20" aria-hidden="true" focusable="false">' . $path . '</svg>';
	}

	/** One on/off row of the settings: a switch, a title and a line of explanation. */
	private function switch_row( $field, $label, $description, $value, $note = '' ) {
		$id = 'colchis-' . $field;
		?>
		<div class="cc-row">
			<span class="cc-switch">
				<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( COLCHIS_CC_OPTION ); ?>[<?php echo esc_attr( $field ); ?>]" value="1" <?php checked( $value, 1 ); ?>>
				<span class="cc-slider" aria-hidden="true"></span>
			</span>
			<div class="cc-row-text">
				<label class="cc-row-title" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
				<p class="cc-muted"><?php echo esc_html( $description ); ?></p>
				<?php if ( '' !== $note ) : ?>
					<p class="cc-muted cc-note"><?php echo esc_html( $note ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/** The button that starts the connection. It belongs to a form kept outside the settings form (action_forms()). */
	private function connect_button( $label = '' ) {
		?>
		<button type="submit" form="cc-f-start" class="button cc-btn cc-btn-primary">
			<?php echo esc_html( '' !== $label ? $label : __( 'Connect to Colchis', 'colchis-cookie-consent' ) ); ?>
			<?php echo $this->icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup from icon() ?>
		</button>
		<?php
	}

	/**
	 * The small forms behind the buttons (Connect, Open the Colchis page again, Cancel, Link this site (with the code
	 * typed into the field that points at it), Cancel after the approval, "I already added this site", Disconnect,
	 * "Not now").
	 * HTML has no forms inside forms, so they sit here, outside the settings form, and the buttons point at them
	 * with the form="" attribute. Each carries its own nonce; every handler checks it and the user's rights.
	 */
	private function action_forms() {
		$forms = array(
			'start'   => Colchis_CC_Connect::ACTION_START,
			'resume'  => Colchis_CC_Connect::ACTION_RESUME,
			'cancel'  => Colchis_CC_Connect::ACTION_CANCEL,
			'confirm' => Colchis_CC_Connect::ACTION_CONFIRM,
			'decline' => Colchis_CC_Connect::ACTION_DECLINE,
			'manual'  => Colchis_CC_Connect::ACTION_MANUAL,
			'off'     => Colchis_CC_Connect::ACTION_OFF,
			'hint'    => Colchis_CC_Connect::ACTION_HINT,
		);
		foreach ( $forms as $id => $action ) {
			?>
			<form id="cc-f-<?php echo esc_attr( $id ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
				<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( $action ) ); ?>">
			</form>
			<?php
		}
	}

	// ------------------------------------------------------------------------------------------ the page

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$force = false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['colchis_recheck'] ) && check_admin_referer( 'colchis_recheck' ) ) {
			$force = true;
		}

		$s         = Colchis_CC_Settings::get();
		$connected = Colchis_CC_Settings::is_connected();
		$pending   = $connected ? null : Colchis_CC_Connect::pending();
		// Nothing is sent to the Colchis service unless the site owner has connected the site.
		$status = $connected ? $this->connection_status( $force ) : null;
		$flash  = Colchis_CC_Connect::take_flash();
		$tab    = $this->initial_tab();
		?>
		<div class="wrap colchis-wrap" id="colchis-cc" data-initial-tab="<?php echo esc_attr( $tab ); ?>" data-pending="<?php echo $pending && ! Colchis_CC_Connect::is_approved( $pending ) ? '1' : '0'; ?>">
			<div class="cc-head">
				<div class="cc-brand">
					<span class="cc-logo"><?php echo $this->icon( 'cookie' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup from icon() ?></span>
					<div>
						<h1><?php esc_html_e( 'Colchis Cookie Consent', 'colchis-cookie-consent' ); ?></h1>
						<span class="cc-version">
							<?php
							/* translators: %s: plugin version number, for example 0.8.0 */
							echo esc_html( sprintf( __( 'Version %s', 'colchis-cookie-consent' ), COLCHIS_CC_VERSION ) );
							?>
						</span>
					</div>
				</div>
				<div class="cc-pills">
					<span class="cc-pill <?php echo $s['enabled'] ? 'is-on' : 'is-off'; ?>"><?php echo esc_html( $s['enabled'] ? __( 'Banner is on', 'colchis-cookie-consent' ) : __( 'Banner is off', 'colchis-cookie-consent' ) ); ?></span>
					<?php if ( $connected ) : ?>
						<span class="cc-pill is-on"><?php esc_html_e( 'Connected', 'colchis-cookie-consent' ); ?></span>
					<?php elseif ( Colchis_CC_Connect::is_approved( $pending ) ) : ?>
						<span class="cc-pill is-wait"><?php esc_html_e( 'Waiting for the code', 'colchis-cookie-consent' ); ?></span>
					<?php elseif ( $pending ) : ?>
						<span class="cc-pill is-wait"><?php esc_html_e( 'Waiting for approval', 'colchis-cookie-consent' ); ?></span>
					<?php else : ?>
						<span class="cc-pill"><?php esc_html_e( 'Works on its own', 'colchis-cookie-consent' ); ?></span>
					<?php endif; ?>
				</div>
			</div>
			<hr class="wp-header-end">

			<?php
			settings_errors();
			if ( '' !== $flash ) {
				printf(
					'<div class="notice %s is-dismissible"><p>%s</p></div>',
					Colchis_CC_Connect::is_good( $flash ) ? 'notice-success' : 'notice-error',
					esc_html( Colchis_CC_Connect::message( $flash ) )
				);
			}
			?>

			<form method="post" action="options.php" id="colchis-form">
				<?php settings_fields( 'colchis_cc_group' ); ?>

				<div class="cc-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Colchis Cookie Consent', 'colchis-cookie-consent' ); ?>">
					<?php foreach ( $this->tabs() as $slug => $label ) : ?>
						<button type="button" role="tab" class="cc-tab" id="cc-tab-<?php echo esc_attr( $slug ); ?>" data-tab="<?php echo esc_attr( $slug ); ?>" aria-controls="cc-panel-<?php echo esc_attr( $slug ); ?>" aria-selected="<?php echo $slug === $tab ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
					<?php endforeach; ?>
				</div>

				<section class="cc-panel" id="cc-panel-overview" role="tabpanel" aria-labelledby="cc-tab-overview" <?php echo 'overview' === $tab ? '' : 'hidden'; ?>>
					<?php $this->panel_overview( $s, $connected, $pending, $status ); ?>
				</section>
				<section class="cc-panel" id="cc-panel-banner" role="tabpanel" aria-labelledby="cc-tab-banner" <?php echo 'banner' === $tab ? '' : 'hidden'; ?>>
					<?php $this->panel_banner( $s, $connected ); ?>
				</section>
				<section class="cc-panel" id="cc-panel-blocking" role="tabpanel" aria-labelledby="cc-tab-blocking" <?php echo 'blocking' === $tab ? '' : 'hidden'; ?>>
					<?php $this->panel_blocking( $s ); ?>
				</section>
				<section class="cc-panel" id="cc-panel-help" role="tabpanel" aria-labelledby="cc-tab-help" <?php echo 'help' === $tab ? '' : 'hidden'; ?>>
					<?php $this->panel_help( $s, $connected ); ?>
				</section>

				<div class="cc-savebar">
					<?php submit_button( __( 'Save changes', 'colchis-cookie-consent' ), 'primary cc-btn cc-btn-primary', 'submit', false ); ?>
					<span class="cc-muted"><?php esc_html_e( 'If you use a caching plugin, clear its cache after saving.', 'colchis-cookie-consent' ); ?></span>
				</div>
			</form>

			<?php $this->action_forms(); ?>
		</div>
		<?php
	}

	// ------------------------------------------------------------------------------------------ tab: Overview

	private function panel_overview( $s, $connected, $pending, $status ) {
		?>
		<div class="cc-grid">
			<?php $this->connection_card( $connected, $pending, $status ); ?>
			<?php $this->status_card( $s ); ?>
		</div>
		<?php
		if ( $connected && ! get_user_meta( get_current_user_id(), 'colchis_cc_hint_sites', true ) ) {
			$this->sites_hint();
		}
	}

	private function connection_card( $connected, $pending, $status ) {
		$host = Colchis_CC_Settings::site_host();
		?>
		<div class="cc-card cc-card-connect">
			<?php if ( $connected ) : ?>
				<?php $c = Colchis_CC_Settings::connection(); ?>
				<span class="cc-eyebrow is-good"><?php echo $this->icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup from icon() ?> <?php esc_html_e( 'Connected', 'colchis-cookie-consent' ); ?></span>
				<h2>
					<?php
					/* translators: %s: the site's domain name */
					echo esc_html( sprintf( __( '%s is connected to Colchis', 'colchis-cookie-consent' ), $host ) );
					?>
				</h2>
				<?php if ( $status ) : ?>
					<p class="cc-status cc-status-<?php echo esc_attr( $status['state'] ); ?>">
						<?php echo $this->icon( 'ok' === $status['state'] ? 'check' : 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup from icon() ?>
						<span><?php echo esc_html( $status['message'] ); ?>
							<a href="<?php echo esc_url( wp_nonce_url( Colchis_CC_Connect::page_url( array( 'colchis_recheck' => 1 ) ), 'colchis_recheck' ) ); ?>"><?php esc_html_e( 'Check again', 'colchis-cookie-consent' ); ?></a>
						</span>
					</p>
				<?php endif; ?>
				<div class="cc-actions">
					<a class="button cc-btn cc-btn-primary" href="<?php echo esc_url( Colchis_CC_Settings::dashboard_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open my dashboard', 'colchis-cookie-consent' ); ?> <?php echo $this->icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup from icon() ?></a>
					<?php if ( ! empty( $c['domain_id'] ) ) : ?>
						<a class="button cc-btn" href="<?php echo esc_url( Colchis_CC_Settings::dashboard_url( 'cookies' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Cookie scan results', 'colchis-cookie-consent' ); ?></a>
						<a class="button cc-btn" href="<?php echo esc_url( Colchis_CC_Settings::dashboard_url( 'settings' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Colours and design', 'colchis-cookie-consent' ); ?></a>
					<?php endif; ?>
				</div>
				<p class="cc-muted"><?php esc_html_e( 'Design, colours, the list of cookies found on your site, the consent log and your plan are managed in the dashboard.', 'colchis-cookie-consent' ); ?></p>
				<details class="cc-disconnect">
					<summary><?php esc_html_e( 'Disconnect this site', 'colchis-cookie-consent' ); ?></summary>
					<p class="cc-muted"><?php esc_html_e( 'The banner then works on its own again: it keeps blocking trackers, but its design and texts come from this page and nothing is logged in the dashboard. Your site and its data stay in your Colchis account until you remove them there.', 'colchis-cookie-consent' ); ?></p>
					<button type="submit" form="cc-f-off" class="button cc-btn"><?php esc_html_e( 'Yes, disconnect', 'colchis-cookie-consent' ); ?></button>
				</details>

			<?php elseif ( Colchis_CC_Connect::is_approved( $pending ) ) : ?>
				<span class="cc-eyebrow is-wait"><?php echo $this->icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup from icon() ?> <?php esc_html_e( 'Approved in the dashboard', 'colchis-cookie-consent' ); ?></span>
				<h2><?php esc_html_e( 'Type the code to link this site', 'colchis-cookie-consent' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: %s: the site's domain name */
						esc_html__( 'The Colchis dashboard has approved the connection of %s and is showing a 6-digit code in the browser where you pressed Connect there. Type that code below to finish.', 'colchis-cookie-consent' ),
						'<strong>' . esc_html( $host ) . '</strong>'
					);
					?>
				</p>
				<p class="cc-code-row">
					<label for="cc-code"><?php esc_html_e( 'Code from the dashboard', 'colchis-cookie-consent' ); ?></label>
					<input type="text" id="cc-code" name="colchis_cc_code" form="cc-f-confirm" class="cc-code" inputmode="numeric" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="12" placeholder="123456" required aria-describedby="cc-code-help">
				</p>
				<div class="cc-actions">
					<button type="submit" form="cc-f-confirm" class="button cc-btn cc-btn-primary"><?php esc_html_e( 'Link this site', 'colchis-cookie-consent' ); ?> <?php echo $this->icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup from icon() ?></button>
					<button type="submit" form="cc-f-decline" class="button cc-btn"><?php esc_html_e( 'Cancel', 'colchis-cookie-consent' ); ?></button>
				</div>
				<p class="cc-muted" id="cc-code-help"><?php esc_html_e( 'Did not see a code, or did not approve this connection yourself? Press Cancel: nothing is linked and the request is deleted. Then press Connect again. The code is here so that nobody else can take your site with a link that got into the wrong hands. After five wrong codes the request is deleted.', 'colchis-cookie-consent' ); ?></p>
				<p class="cc-muted cc-account-line">
					<?php esc_html_e( 'Account that approved:', 'colchis-cookie-consent' ); ?>
					<span class="cc-account-mask" id="cc-account"><?php echo esc_html( $pending['approved_account'] ); ?></span>
				</p>
				<p class="cc-muted">
					<?php
					$left = max( 1, (int) ceil( ( (int) $pending['expires'] - time() ) / MINUTE_IN_SECONDS ) );
					/* translators: %d: minutes left before the request runs out */
					echo esc_html( sprintf( _n( 'The request runs out in about %d minute.', 'The request runs out in about %d minutes.', $left, 'colchis-cookie-consent' ), $left ) );
					?>
				</p>

			<?php elseif ( $pending ) : ?>
				<span class="cc-eyebrow is-wait"><span class="cc-spinner" aria-hidden="true"></span> <?php esc_html_e( 'Waiting for you', 'colchis-cookie-consent' ); ?></span>
				<h2><?php esc_html_e( 'Finish in the Colchis dashboard', 'colchis-cookie-consent' ); ?></h2>
				<p><?php esc_html_e( 'A Colchis page should have opened. Sign in or create a free account there and press “Connect”. It then shows a 6-digit code. This page updates by itself and asks you for that code.', 'colchis-cookie-consent' ); ?></p>
				<p class="cc-status cc-status-wait" id="cc-wait-status" role="status" aria-live="polite">
					<?php if ( ! empty( $pending['checked_at'] ) ) : ?>
						<?php echo $this->icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup from icon() ?>
						<span><?php esc_html_e( 'Colchis has checked your site. Waiting for you to finish in the dashboard…', 'colchis-cookie-consent' ); ?></span>
					<?php else : ?>
						<span><?php esc_html_e( 'Waiting for you to finish in the Colchis dashboard…', 'colchis-cookie-consent' ); ?></span>
					<?php endif; ?>
				</p>
				<div class="cc-actions">
					<button type="submit" form="cc-f-resume" formtarget="_blank" class="button cc-btn cc-btn-primary"><?php esc_html_e( 'Open the Colchis page again', 'colchis-cookie-consent' ); ?> <?php echo $this->icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup from icon() ?></button>
					<a class="button cc-btn" href="<?php echo esc_url( Colchis_CC_Connect::page_url( array( Colchis_CC_Connect::QUERY => 'done' ) ) ); ?>"><?php esc_html_e( 'I have finished — check now', 'colchis-cookie-consent' ); ?></a>
					<button type="submit" form="cc-f-cancel" class="button cc-btn cc-btn-quiet"><?php esc_html_e( 'Cancel', 'colchis-cookie-consent' ); ?></button>
				</div>
				<p class="cc-muted">
					<?php
					$left = max( 1, (int) ceil( ( (int) $pending['expires'] - time() ) / MINUTE_IN_SECONDS ) );
					/* translators: %d: minutes left before the request runs out */
					echo esc_html( sprintf( _n( 'The request runs out in about %d minute.', 'The request runs out in about %d minutes.', $left, 'colchis-cookie-consent' ), $left ) );
					?>
				</p>

			<?php else : ?>
				<span class="cc-eyebrow"><?php esc_html_e( 'Optional · free account', 'colchis-cookie-consent' ); ?></span>
				<h2><?php esc_html_e( 'Connect your site to Colchis', 'colchis-cookie-consent' ); ?></h2>
				<p><?php esc_html_e( 'The banner already works on its own. Connect it to a free Colchis account to see which cookies your site really uses, change colours and layout, and keep a log of consents as proof.', 'colchis-cookie-consent' ); ?></p>
				<ol class="cc-steps">
					<li><?php esc_html_e( 'Press Connect.', 'colchis-cookie-consent' ); ?></li>
					<li><?php esc_html_e( 'Sign in, or create a free account, and press Connect there. The dashboard shows you a 6-digit code.', 'colchis-cookie-consent' ); ?></li>
					<li><?php esc_html_e( 'Come back here, type the code and press “Link this site”. Then you land in your dashboard. There is no DNS record, file or tag to add.', 'colchis-cookie-consent' ); ?></li>
				</ol>
				<div class="cc-actions"><?php $this->connect_button(); ?></div>
				<p class="cc-muted cc-fine">
					<?php
					printf(
						/* translators: 1: the site's domain name, 2: link to the terms, 3: link to the privacy policy */
						esc_html__( 'Nothing is sent before you press the button. Then this site’s address (%1$s) is sent to api.colchislab.com and your browser opens the Colchis dashboard. %2$s · %3$s', 'colchis-cookie-consent' ),
						'<strong>' . esc_html( $host ) . '</strong>',
						'<a href="https://colchislab.com/terms/" target="_blank" rel="noopener">' . esc_html__( 'Terms', 'colchis-cookie-consent' ) . '</a>',
						'<a href="https://colchislab.com/privacy-policy/" target="_blank" rel="noopener">' . esc_html__( 'Privacy policy', 'colchis-cookie-consent' ) . '</a>'
					);
					?>
				</p>
				<p class="cc-muted cc-fine"><?php esc_html_e( 'On the free Colchis plan the service’s banner shows a small credit line naming ColchisLab; a paid plan can remove it in the dashboard. This plugin itself never adds a credit.', 'colchis-cookie-consent' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** "What your site does now": the state of things in a few lines, with one nudge where something is missing. */
	private function status_card( $s ) {
		$lang      = Colchis_CC_Settings::effective_language();
		$policy    = ! empty( $s['policy_url'] ) ? $s['policy_url'] : ( function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '' );
		$lang_text = 'auto' === $lang
			? sprintf(
				/* translators: %s: the language of this site, e.g. "English" */
				__( 'Automatic: the language of your site (%s), or each page in its own language on the Colchis Pro plan', 'colchis-cookie-consent' ),
				Colchis_CC_Settings::language_label( Colchis_CC_Settings::site_language() )
			)
			: Colchis_CC_Settings::language_label( $lang );
		$rows      = array(
			array(
				$s['enabled'] ? 'ok' : 'off',
				__( 'Cookie banner', 'colchis-cookie-consent' ),
				$s['enabled'] ? __( 'Shown to your visitors', 'colchis-cookie-consent' ) : __( 'Switched off: no banner, and nothing is blocked', 'colchis-cookie-consent' ),
			),
			array(
				$s['enabled'] ? 'ok' : 'off',
				__( 'Trackers', 'colchis-cookie-consent' ),
				! empty( $s['server_block'] ) && Colchis_CC_Blocker::supported()
					? __( 'Held back until the visitor agrees, in the page itself and in the browser', 'colchis-cookie-consent' )
					: __( 'Held back in the visitor’s browser until the visitor agrees', 'colchis-cookie-consent' ),
			),
			array( 'ok', __( 'Language', 'colchis-cookie-consent' ), $lang_text ),
			array(
				$policy ? 'ok' : 'warn',
				__( 'Privacy policy link', 'colchis-cookie-consent' ),
				$policy ? __( 'Shown in the banner', 'colchis-cookie-consent' ) : __( 'None yet. Add it on the Banner tab so visitors can read how you use cookies.', 'colchis-cookie-consent' ),
			),
		);
		?>
		<div class="cc-card cc-card-status">
			<h2><?php esc_html_e( 'What your site does now', 'colchis-cookie-consent' ); ?></h2>
			<ul class="cc-list">
				<?php foreach ( $rows as $row ) : ?>
					<li class="is-<?php echo esc_attr( $row[0] ); ?>">
						<?php echo $this->icon( 'ok' === $row[0] ? 'check' : ( 'warn' === $row[0] ? 'warn' : 'off' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup from icon() ?>
						<span><strong><?php echo esc_html( $row[1] ); ?></strong><br><?php echo esc_html( $row[2] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * A plain note, shown once the site is connected, that one account can hold many sites. It lives on this
	 * page only, says what is true without promising an amount, and goes away for good with "Not now".
	 */
	private function sites_hint() {
		?>
		<div class="cc-card cc-card-hint">
			<div>
				<h2><?php esc_html_e( 'More than one website?', 'colchis-cookie-consent' ); ?></h2>
				<p>
					<?php esc_html_e( 'One Colchis account can hold all your sites, for an agency or for several businesses of your own. Install this plugin on the other sites and press Connect on each, and they all appear in the same dashboard. Agencies and owners of several sites can ask us about a discount or cashback.', 'colchis-cookie-consent' ); ?>
					<a href="mailto:info@colchislab.com"><?php esc_html_e( 'Write to us', 'colchis-cookie-consent' ); ?></a>
				</p>
			</div>
			<button type="submit" form="cc-f-hint" class="button cc-btn cc-btn-quiet"><?php esc_html_e( 'Not now', 'colchis-cookie-consent' ); ?></button>
		</div>
		<?php
	}

	// ------------------------------------------------------------------------------------------ tab: Banner

	private function panel_banner( $s, $connected ) {
		$name    = COLCHIS_CC_OPTION;
		$fields  = Colchis_CC_Settings::text_fields();
		$default = isset( $fields['description'][1] ) ? $fields['description'][1] : '';
		$message = isset( $s['texts']['description'] ) ? $s['texts']['description'] : '';
		?>
		<div class="cc-card">
			<h2><?php esc_html_e( 'What visitors read', 'colchis-cookie-consent' ); ?></h2>
			<div class="cc-two">
				<div>
					<p class="cc-field">
						<label for="colchis-lang"><?php esc_html_e( 'Language', 'colchis-cookie-consent' ); ?></label>
						<select id="colchis-lang" name="<?php echo esc_attr( $name ); ?>[language]">
							<?php
							$langs = array_merge( array( 'auto' => __( 'Automatic (visitor’s browser language)', 'colchis-cookie-consent' ) ), Colchis_CC_Settings::languages() );
							// "Automatic" is not available on its own, so the list shows the language the banner really uses.
							$chosen = ( 'auto' === $s['language'] && ! $connected ) ? Colchis_CC_Settings::site_language() : $s['language'];
							foreach ( $langs as $code => $label ) {
								// One language per site on its own; several languages on one site are part of
								// the service's Pro plan, which chooses the language of each page there.
								$lock = ( 'auto' === $code && ! $connected );
								if ( $lock ) {
									$label .= ' — ' . __( 'with the Colchis Pro plan', 'colchis-cookie-consent' );
								}
								printf(
									'<option value="%s" %s %s>%s</option>',
									esc_attr( $code ),
									selected( $chosen, $code, false ),
									$lock ? 'disabled' : '',
									esc_html( $label )
								);
							}
							?>
						</select>
						<?php if ( ! $connected ) : ?>
							<span class="cc-muted">
								<?php
								printf(
									/* translators: %s: the language the banner uses now, e.g. "English". */
									esc_html__( 'The banner is shown in one language: %s. A site in several languages, where each page shows the banner in its own language, needs a Colchis account.', 'colchis-cookie-consent' ),
									'<strong>' . esc_html( Colchis_CC_Settings::language_label( Colchis_CC_Settings::effective_language() ) ) . '</strong>'
								);
								?>
							</span>
						<?php endif; ?>
					</p>

					<p class="cc-field">
						<label for="colchis-message"><?php esc_html_e( 'Banner message', 'colchis-cookie-consent' ); ?></label>
						<textarea id="colchis-message" name="<?php echo esc_attr( $name ); ?>[texts][description]" rows="4" placeholder="<?php echo esc_attr( $default ); ?>" data-default="<?php echo esc_attr( $default ); ?>"><?php echo esc_textarea( $message ); ?></textarea>
						<span class="cc-muted"><?php esc_html_e( 'The sentence visitors read in the banner. Leave it empty to use the built-in text, which speaks the banner’s language. Other words — the heading, the buttons, the settings window — are under Advanced customization below.', 'colchis-cookie-consent' ); ?></span>
					</p>

					<p class="cc-field">
						<label for="colchis-policy-url"><?php esc_html_e( 'Privacy policy link', 'colchis-cookie-consent' ); ?></label>
						<input type="url" id="colchis-policy-url" name="<?php echo esc_attr( $name ); ?>[policy_url]" value="<?php echo esc_attr( $s['policy_url'] ); ?>" placeholder="https://example.com/privacy-policy/">
						<span class="cc-muted">
							<?php
							$wp_policy = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
							if ( $wp_policy ) {
								/* translators: %s: address of the privacy policy page chosen in WordPress */
								echo esc_html( sprintf( __( 'Shown in the banner as a link. Leave empty to use the page chosen in Settings > Privacy (currently: %s). If this is a page of your site that has translations (Polylang or WPML), visitors get the link of the translation in their language.', 'colchis-cookie-consent' ), $wp_policy ) );
							} else {
								esc_html_e( 'Shown in the banner as a link. Leave empty to use the page chosen in Settings > Privacy — no page is chosen there yet, so no link is shown. Type the address of your privacy policy here or choose the page in Settings > Privacy.', 'colchis-cookie-consent' );
							}
							?>
						</span>
					</p>
				</div>
				<?php $this->preview( $default, $message ); ?>
			</div>
		</div>

		<?php $this->colour_card( $connected ); ?>

		<details class="cc-card cc-advanced" <?php echo $this->has_advanced_texts( $s ) ? 'open' : ''; ?>>
			<summary>
				<span class="cc-adv-title"><?php esc_html_e( 'Advanced customization', 'colchis-cookie-consent' ); ?></span>
				<span class="cc-muted"><?php esc_html_e( 'Every other text of the banner and its settings window, for changing the wording or for a language the plugin does not carry, such as Turkish or Swedish.', 'colchis-cookie-consent' ); ?></span>
			</summary>
			<p class="cc-muted"><?php esc_html_e( 'Leave a field empty to keep the built-in text. Your text is shown whichever language is selected above.', 'colchis-cookie-consent' ); ?></p>
			<?php foreach ( $this->text_groups() as $group => $keys ) : ?>
				<h3><?php echo esc_html( $group ); ?></h3>
				<div class="cc-texts">
					<?php
					foreach ( $keys as $key ) {
						if ( ! isset( $fields[ $key ] ) ) {
							continue;
						}
						list( $label, $hint, $long ) = $fields[ $key ];
						$id    = 'colchis-text-' . $key;
						$value = isset( $s['texts'][ $key ] ) ? $s['texts'][ $key ] : '';
						?>
						<p class="cc-field<?php echo $long ? ' is-long' : ''; ?>">
							<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
							<?php if ( $long ) : ?>
								<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>[texts][<?php echo esc_attr( $key ); ?>]" rows="3" placeholder="<?php echo esc_attr( $hint ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
							<?php else : ?>
								<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>[texts][<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $hint ); ?>">
							<?php endif; ?>
						</p>
						<?php
					}
					?>
				</div>
			<?php endforeach; ?>
		</details>
		<?php
	}

	/** The texts of the Advanced customization area, in groups. Any text the groups forget still gets a field. */
	private function text_groups() {
		$groups = array(
			__( 'Banner', 'colchis-cookie-consent' )                  => array( 'title', 'acceptAll', 'rejectAll', 'customize', 'policyLink' ),
			__( 'Settings window', 'colchis-cookie-consent' )         => array( 'prefsTitle', 'prefsDescription', 'save', 'close', 'alwaysOn', 'necessaryName', 'necessaryDesc', 'preferencesName', 'preferencesDesc', 'analyticsName', 'analyticsDesc', 'marketingName', 'marketingDesc' ),
			__( 'Blocked content (maps, videos)', 'colchis-cookie-consent' ) => array( 'placeholderText', 'placeholderButton' ),
			__( 'Cookie icon and notices', 'colchis-cookie-consent' ) => array( 'floatingLabel', 'gpcNotice' ),
		);
		$listed = array( 'description' ); // the simple field above
		foreach ( $groups as $keys ) {
			$listed = array_merge( $listed, $keys );
		}
		$rest = array_diff( array_keys( Colchis_CC_Settings::text_fields() ), $listed );
		if ( $rest ) {
			$groups[ __( 'Other texts', 'colchis-cookie-consent' ) ] = array_values( $rest );
		}
		return $groups;
	}

	/** Open the Advanced area when the owner has already written something in it. */
	private function has_advanced_texts( $s ) {
		if ( empty( $s['texts'] ) || ! is_array( $s['texts'] ) ) {
			return false;
		}
		return array() !== array_diff( array_keys( $s['texts'] ), array( 'description' ) );
	}

	/** A layout sketch of the banner. The words are the owner's own message; colours and layout are the dashboard's. */
	private function preview( $default, $message ) {
		$fields = Colchis_CC_Settings::text_fields();
		?>
		<div class="cc-preview" aria-hidden="true">
			<div class="cc-pv-page"><span></span><span></span><span></span></div>
			<div class="cc-pv-banner">
				<strong><?php echo esc_html( $fields['title'][1] ); ?></strong>
				<p id="cc-pv-text"><?php echo esc_html( '' !== $message ? $message : $default ); ?></p>
				<div class="cc-pv-actions">
					<span class="is-primary"><?php echo esc_html( $fields['acceptAll'][1] ); ?></span>
					<span><?php echo esc_html( $fields['rejectAll'][1] ); ?></span>
					<span><?php echo esc_html( $fields['customize'][1] ); ?></span>
				</div>
			</div>
			<p class="cc-pv-note"><?php esc_html_e( 'A sketch: the real banner speaks your visitor’s language.', 'colchis-cookie-consent' ); ?></p>
		</div>
		<?php
	}

	/**
	 * The colour sample. It is only a sample: nothing here is saved, and the swatches have no field name, so they
	 * can never be submitted. The banner's colours are part of the Colchis dashboard, so choosing one does not change
	 * the banner; the page says so at once and points to the one place where it can be done.
	 */
	private function colour_card( $connected ) {
		?>
		<div class="cc-card cc-colours" id="cc-colours">
			<h2><?php esc_html_e( 'Colours', 'colchis-cookie-consent' ); ?></h2>
			<p class="cc-muted"><?php esc_html_e( 'The banner’s main colour — buttons, accents and the line on top.', 'colchis-cookie-consent' ); ?></p>
			<div class="cc-swatches" role="group" aria-label="<?php esc_attr_e( 'Main colour', 'colchis-cookie-consent' ); ?>">
				<?php foreach ( self::SWATCHES as $i => $hex ) : ?>
					<button type="button" class="cc-swatch" data-colour="<?php echo esc_attr( $hex ); ?>" style="--sw: <?php echo esc_attr( $hex ); ?>" aria-pressed="<?php echo 0 === $i ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr( $hex ); ?>"></button>
				<?php endforeach; ?>
				<label class="cc-swatch cc-swatch-own" title="<?php esc_attr_e( 'Pick any colour', 'colchis-cookie-consent' ); ?>">
					<input type="color" value="#b87333" aria-label="<?php esc_attr_e( 'Pick any colour', 'colchis-cookie-consent' ); ?>">
					<span aria-hidden="true">+</span>
				</label>
			</div>
			<div class="cc-colour-note" id="cc-colour-note" role="status" aria-live="polite" hidden>
				<?php if ( $connected ) : ?>
					<p><?php esc_html_e( 'Colours are set in your Colchis dashboard, and a change there reaches the banner on your site right away.', 'colchis-cookie-consent' ); ?></p>
					<a class="button cc-btn cc-btn-primary" href="<?php echo esc_url( Colchis_CC_Settings::dashboard_url( 'settings' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open colour settings', 'colchis-cookie-consent' ); ?> <?php echo $this->icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup from icon() ?></a>
				<?php else : ?>
					<p><?php esc_html_e( 'To change the colour, connect this site to Colchis. It is free, takes about a minute, and your colour is then applied to the banner on your site.', 'colchis-cookie-consent' ); ?></p>
					<?php $this->connect_button(); ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	// ------------------------------------------------------------------------------------------ tab: Blocking

	private function panel_blocking( $s ) {
		?>
		<div class="cc-card">
			<h2><?php esc_html_e( 'Banner and blocking', 'colchis-cookie-consent' ); ?></h2>
			<?php
			$this->switch_row(
				'enabled',
				__( 'Show the banner and block trackers before consent', 'colchis-cookie-consent' ),
				__( 'Switch this off and visitors see no banner and nothing is blocked.', 'colchis-cookie-consent' ),
				$s['enabled']
			);
			$this->switch_row(
				'server_block',
				__( 'Block known trackers in the page itself, before it reaches the visitor (recommended)', 'colchis-cookie-consent' ),
				__( 'The trackers are marked in the page’s HTML on your server, so they cannot load even for a moment. The banner blocks the same trackers in the visitor’s browser as well.', 'colchis-cookie-consent' ),
				$s['server_block'],
				Colchis_CC_Blocker::supported() ? '' : __( 'Needs WordPress 6.9 or newer; until then the banner blocks the same trackers in the visitor’s browser.', 'colchis-cookie-consent' )
			);
			$this->switch_row(
				'block_gtm',
				__( 'Block Google Tag Manager until analytics consent', 'colchis-cookie-consent' ),
				__( 'Its inline snippet is always blocked too.', 'colchis-cookie-consent' ),
				$s['block_gtm']
			);
			$this->switch_row(
				'block_inline',
				__( 'Also block other inline tracking snippets — Meta Pixel, Hotjar, Clarity (recommended)', 'colchis-cookie-consent' ),
				__( 'Turn this off only if a snippet on your site mixes tracking code with site functionality.', 'colchis-cookie-consent' ),
				$s['block_inline']
			);
			?>
		</div>
		<div class="cc-card">
			<h2><?php esc_html_e( 'Consent memory', 'colchis-cookie-consent' ); ?></h2>
			<?php
			$this->switch_row(
				'safari_cookie',
				__( 'Remember the choice in Safari for the full period (recommended)', 'colchis-cookie-consent' ),
				__( 'Safari deletes cookies written by scripts after 7 days, so Safari visitors see the banner again every week. With this on, your own server re-issues the same consent cookie, which Safari keeps. Nothing extra is stored and no new data is collected.', 'colchis-cookie-consent' ),
				$s['safari_cookie']
			);
			?>
		</div>
		<?php
	}

	// ------------------------------------------------------------------------------------------ tab: Help & data

	private function panel_help( $s, $connected ) {
		?>
		<div class="cc-card">
			<h2><?php esc_html_e( 'If something does not look right', 'colchis-cookie-consent' ); ?></h2>
			<p><?php esc_html_e( 'If you use a caching or optimization plugin, clear its cache after saving. The banner script must stay the first script in the page head and must not be delayed or deferred; the plugin marks it so that common optimizers leave it alone.', 'colchis-cookie-consent' ); ?></p>
			<?php
			$this->switch_row(
				'debug',
				__( 'Debug mode', 'colchis-cookie-consent' ),
				__( 'Prints what is blocked to the browser console, so you can see what the banner does on a page.', 'colchis-cookie-consent' ),
				$s['debug']
			);
			?>
		</div>

		<div class="cc-card">
			<h2><?php esc_html_e( 'What is sent, and when', 'colchis-cookie-consent' ); ?></h2>
			<?php if ( $connected ) : ?>
				<p><?php esc_html_e( 'This site is connected to the Colchis service. The script that blocks trackers is still a file of this plugin on your own site, so trackers stay blocked even if the service cannot be reached. Besides that:', 'colchis-cookie-consent' ); ?></p>
				<ul class="cc-bullets">
					<li><?php esc_html_e( 'Visitors’ browsers load the banner’s interface (texts, styles, dialogs) from cdn.colchislab.com and its settings from api.colchislab.com.', 'colchis-cookie-consent' ); ?></li>
					<li><?php esc_html_e( 'Each consent choice is sent to api.colchislab.com: your domain, a random visitor ID, the choice, the language, the page address and the browser name. The consent record keeps only a shortened, one-way hashed form of the IP address.', 'colchis-cookie-consent' ); ?></li>
					<li><?php esc_html_e( 'This page and a daily check ask the service whether your domain is registered.', 'colchis-cookie-consent' ); ?></li>
				</ul>
				<p class="cc-muted"><?php esc_html_e( 'On the free Colchis plan the service’s banner shows a small credit line naming ColchisLab; a paid plan can remove it in the dashboard. This plugin itself never adds a credit.', 'colchis-cookie-consent' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Nothing. Until you press Connect, this plugin does not contact any Colchis server and your visitors’ browsers load all banner files from your own site.', 'colchis-cookie-consent' ); ?></p>
				<p class="cc-muted"><?php esc_html_e( 'When you press Connect, this site’s address is sent to api.colchislab.com to start the connection. After you have connected, the banner’s interface loads from cdn.colchislab.com, its settings from api.colchislab.com, and each consent choice is logged there as proof.', 'colchis-cookie-consent' ); ?></p>
			<?php endif; ?>
			<p class="cc-muted">
				<?php
				printf(
					/* translators: 1: link to the terms, 2: link to the privacy policy */
					esc_html__( 'Use of the service is subject to the %1$s and %2$s at colchislab.com.', 'colchis-cookie-consent' ),
					'<a href="https://colchislab.com/terms/" target="_blank" rel="noopener">' . esc_html__( 'terms', 'colchis-cookie-consent' ) . '</a>',
					'<a href="https://colchislab.com/privacy-policy/" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'colchis-cookie-consent' ) . '</a>'
				);
				?>
			</p>
		</div>

		<?php if ( ! $connected ) : ?>
			<div class="cc-card">
				<h2><?php esc_html_e( 'The automatic connection does not work for my site', 'colchis-cookie-consent' ); ?></h2>
				<p class="cc-muted"><?php esc_html_e( 'The automatic connection needs your site to open over https:// at its main address. If that is not the case, add the site in the Colchis dashboard by hand, then press this button so the banner uses your dashboard settings. Nothing is sent when you press it.', 'colchis-cookie-consent' ); ?></p>
				<div class="cc-actions">
					<a class="button cc-btn" href="<?php echo esc_url( COLCHIS_CC_APP_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the Colchis dashboard', 'colchis-cookie-consent' ); ?></a>
					<button type="submit" form="cc-f-manual" class="button cc-btn"><?php esc_html_e( 'I already added this site in the dashboard', 'colchis-cookie-consent' ); ?></button>
				</div>
			</div>
		<?php endif; ?>
		<?php
	}
}
