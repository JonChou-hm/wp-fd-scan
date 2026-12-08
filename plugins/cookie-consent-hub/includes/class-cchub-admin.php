<?php
/**
 * Settings screen and the admin-side AJAX endpoints.
 *
 * @package Cookie_Consent_Hub
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the settings screen and the admin-side AJAX endpoints.
 */
class CCHub_Admin {

	/**
	 * Banner and blocking settings live in separate option groups on purpose.
	 *
	 * WordPress's options.php updates *every* option registered to the
	 * submitted group, writing null for any that the form did not post. With
	 * both forms sharing one group, saving the blocking form silently wiped the
	 * banner settings and vice versa.
	 */
	const BANNER_GROUP   = 'cchub_banner_group';
	const BLOCKING_GROUP = 'cchub_blocking_group';

	/**
	 * Must stay in step with VALID_REGIONS in the hub's settingsHandlers.ts.
	 * "all" is deliberately absent — PATCH /api/wp/settings rejects it.
	 */
	const REGIONS = array( 'global', 'eu', 'us', 'eea_uk', 'brazil' );

	const SIDES = array( 'bottom-right', 'bottom-left', 'top-right', 'top-left', 'bottom-center', 'top-center' );

	/**
	 * Register admin hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_cchub_connect', array( $this, 'ajax_connect' ) );
		add_action( 'wp_ajax_cchub_disconnect', array( $this, 'ajax_disconnect' ) );
		add_action( 'wp_ajax_cchub_sync_settings', array( $this, 'ajax_sync_settings' ) );
		add_action( 'wp_ajax_cchub_save_settings', array( $this, 'ajax_save_settings' ) );
		add_action( 'wp_ajax_cchub_status_check', array( $this, 'ajax_status_check' ) );
	}

	/**
	 * Add the settings screen under Settings.
	 *
	 * @return void
	 */
	public function add_menu() {
		add_options_page(
			__( 'Cookie Consent Hub', 'cookie-consent-hub' ),
			__( 'Cookie Consent Hub', 'cookie-consent-hub' ),
			'manage_options',
			'cookie-consent-hub',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register each stored setting against its own option group.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::BANNER_GROUP,
			'cchub_popup_enabled',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default'           => true,
			)
		);
		register_setting(
			self::BANNER_GROUP,
			'cchub_popup_region',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_region' ),
				'default'           => 'global',
			)
		);
		register_setting(
			self::BANNER_GROUP,
			'cchub_popup_side',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_side' ),
				'default'           => 'bottom-right',
			)
		);
		register_setting(
			self::BLOCKING_GROUP,
			'cchub_script_blocking',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default'           => true,
			)
		);
	}

	/**
	 * Coerce an incoming region to one the API accepts.
	 *
	 * @param mixed $value Submitted region.
	 * @return string
	 */
	public function sanitize_region( $value ) {
		return in_array( $value, self::REGIONS, true ) ? $value : 'global';
	}

	/**
	 * Coerce an incoming position to one the API accepts.
	 *
	 * @param mixed $value Submitted position.
	 * @return string
	 */
	public function sanitize_side( $value ) {
		return in_array( $value, self::SIDES, true ) ? $value : 'bottom-right';
	}

	/**
	 * Load the admin stylesheet and script on our screen only.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'settings_page_cookie-consent-hub' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'cchub-admin',
			CCHUB_PLUGIN_URL . 'admin/css/cchub-admin.css',
			array(),
			CCHUB_VERSION
		);
		wp_enqueue_script(
			'cchub-admin',
			CCHUB_PLUGIN_URL . 'admin/js/cchub-admin.js',
			array( 'jquery' ),
			CCHUB_VERSION,
			true
		);
		wp_localize_script(
			'cchub-admin',
			'cchubAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cchub_admin_nonce' ),
				'i18n'    => array(
					'disconnecting'    => __( 'Disconnecting…', 'cookie-consent-hub' ),
					'disconnectPrompt' => __( 'Disconnect this site? Your banner will stop showing to visitors straight away.', 'cookie-consent-hub' ),
					'syncing'          => __( 'Pushing…', 'cookie-consent-hub' ),
					'syncedJustNow'    => __( 'Pushed to your dashboard.', 'cookie-consent-hub' ),
					'syncFailed'       => __( 'Could not push these settings.', 'cookie-consent-hub' ),
					'checking'         => __( 'Checking…', 'cookie-consent-hub' ),
					'checkFailed'      => __( 'The check could not be completed.', 'cookie-consent-hub' ),
					'networkError'     => __( 'Could not reach CookieConsentHub. Check your connection and try again.', 'cookie-consent-hub' ),
				),
			)
		);
	}

	/**
	 * Render the settings screen.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		require_once CCHUB_PLUGIN_DIR . 'admin/views/settings-page.php';
	}

	/**
	 * Validate a pasted API key and store the connection it resolves to.
	 *
	 * @return void
	 */
	public function ajax_connect() {
		check_ajax_referer( 'cchub_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'cookie-consent-hub' ) ), 403 );
		}

		$api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
		if ( empty( $api_key ) || 0 !== strpos( $api_key, 'cch_live_' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid API key format. It should start with cch_live_', 'cookie-consent-hub' ) ) );
		}

		$client = new CCHub_Api_Client();
		$result = $client->validate_key( $api_key );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		// The API key is a live credential and is only ever read in wp-admin,
		// so it is stored without autoload.
		update_option( 'cchub_api_key', $api_key, false );
		update_option( 'cchub_domain_id', sanitize_text_field( $result['domainId'] ?? '' ), false );
		update_option( 'cchub_encrypted_data_id', sanitize_text_field( $result['encryptedDataId'] ?? '' ) );
		update_option( 'cchub_script_url', esc_url_raw( $result['scriptUrl'] ?? '' ) );
		update_option( 'cchub_connected', true );
		update_option( 'cchub_last_synced', time(), false );

		if ( isset( $result['settings'] ) && is_array( $result['settings'] ) ) {
			$s = $result['settings'];
			if ( isset( $s['cookiePopupEnabled'] ) ) {
				update_option( 'cchub_popup_enabled', (bool) $s['cookiePopupEnabled'] );
			}
			if ( isset( $s['cookiePopupShowingRegion'] ) ) {
				update_option( 'cchub_popup_region', $this->sanitize_region( $s['cookiePopupShowingRegion'] ), false );
			}
			if ( isset( $s['cookiePopupShowingSide'] ) ) {
				update_option( 'cchub_popup_side', $this->sanitize_side( $s['cookiePopupShowingSide'] ), false );
			}
		}

		// A key can be valid while the subscription behind it is not. The banner
		// will not load in that state, so record it and say so plainly rather
		// than reporting a clean connection.
		$subscription = isset( $result['subscription'] ) && is_array( $result['subscription'] ) ? $result['subscription'] : null;
		update_option( 'cchub_sub_status', $subscription ? sanitize_text_field( $subscription['status'] ) : '', false );
		update_option( 'cchub_sub_plan', $subscription ? sanitize_text_field( $subscription['plan'] ) : '', false );

		// endsAt arrives as an ISO 8601 string and may be null on plans that do
		// not expire. Stored as a timestamp so the screen can date it.
		$ends_at = 0;
		if ( $subscription && ! empty( $subscription['endsAt'] ) ) {
			$parsed  = strtotime( (string) $subscription['endsAt'] );
			$ends_at = $parsed ? $parsed : 0;
		}
		update_option( 'cchub_sub_ends_at', $ends_at, false );

		wp_send_json_success(
			array(
				'message'      => $subscription
					? __( 'Connected.', 'cookie-consent-hub' )
					: __( 'Connected, but this site has no active subscription — the banner will not load until that is sorted out.', 'cookie-consent-hub' ),
				'domainUrl'    => $result['domainUrl'] ?? '',
				'subscription' => $subscription,
				'region'       => get_option( 'cchub_popup_region', 'global' ),
				'side'         => get_option( 'cchub_popup_side', 'bottom-right' ),
				'blocking'     => (bool) get_option( 'cchub_script_blocking', true ),
			)
		);
	}

	/**
	 * Save the three headline settings without a page reload.
	 *
	 * Used by the setup flow. Writes locally first so the site is in the right
	 * state even if the push to the SaaS fails, and reports that push
	 * separately instead of failing the whole save.
	 *
	 * @return void
	 */
	public function ajax_save_settings() {
		check_ajax_referer( 'cchub_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'cookie-consent-hub' ) ), 403 );
		}

		$region   = isset( $_POST['region'] ) ? sanitize_text_field( wp_unslash( $_POST['region'] ) ) : 'global';
		$side     = isset( $_POST['side'] ) ? sanitize_text_field( wp_unslash( $_POST['side'] ) ) : 'bottom-right';
		$blocking = isset( $_POST['blocking'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['blocking'] ) );

		update_option( 'cchub_popup_region', $this->sanitize_region( $region ), false );
		update_option( 'cchub_popup_side', $this->sanitize_side( $side ), false );
		update_option( 'cchub_script_blocking', $blocking );

		$client = new CCHub_Api_Client();
		$pushed = $client->update_settings(
			array(
				'cookiePopupEnabled'       => (bool) get_option( 'cchub_popup_enabled', true ),
				'cookiePopupShowingRegion' => $this->sanitize_region( $region ),
				'cookiePopupShowingSide'   => $this->sanitize_side( $side ),
			)
		);

		if ( ! is_wp_error( $pushed ) ) {
			update_option( 'cchub_last_synced', time(), false );
		}

		wp_send_json_success(
			array(
				'synced'    => ! is_wp_error( $pushed ),
				'syncError' => is_wp_error( $pushed ) ? $pushed->get_error_message() : '',
			)
		);
	}

	/**
	 * Load the site's own front page and report whether the consent script is
	 * actually there.
	 *
	 * "Is it working?" is the question every support ticket starts with, and it
	 * is answerable from the server in one request.
	 *
	 * @return void
	 */
	public function ajax_status_check() {
		check_ajax_referer( 'cchub_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'cookie-consent-hub' ) ), 403 );
		}

		$reason = $this->injection_blocker();
		if ( $reason ) {
			wp_send_json_success(
				array(
					'state'    => 'fail',
					'headline' => __( 'The banner is not being added to your pages.', 'cookie-consent-hub' ),
					'details'  => array( $reason ),
				)
			);
		}

		/**
		 * Filters the request used to fetch the site's own front page.
		 *
		 * Useful on staging and local installs whose certificate the server
		 * cannot verify, or behind basic auth.
		 *
		 * @param array $args Arguments passed to wp_remote_get().
		 */
		$args = apply_filters(
			'cchub_status_check_args',
			array(
				'timeout'     => 15,
				'redirection' => 3,
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
			)
		);

		$response = wp_remote_get( home_url( '/' ), $args );

		if ( is_wp_error( $response ) ) {
			wp_send_json_success(
				array(
					'state'    => 'warn',
					'headline' => __( 'We could not load your site from the server to check.', 'cookie-consent-hub' ),
					'details'  => array(
						$response->get_error_message(),
						__( 'This often means a local certificate or a firewall, not a problem with the banner. Open your site in a private window and look for the banner yourself.', 'cookie-consent-hub' ),
					),
				)
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( 200 !== $code ) {
			wp_send_json_success(
				array(
					'state'    => 'warn',
					/* translators: %d: HTTP status code */
					'headline' => sprintf( __( 'Your home page answered with HTTP %d, so we could not check it.', 'cookie-consent-hub' ), (int) $code ),
					'details'  => array(),
				)
			);
		}

		if ( false === strpos( $body, 'id="CookieConsentHub"' ) ) {
			wp_send_json_success(
				array(
					'state'    => 'fail',
					'headline' => __( 'The consent script is not on your home page.', 'cookie-consent-hub' ),
					'details'  => array(
						__( 'If you use a caching or optimisation plugin, clear its cache and check again — it may still be serving a copy made before the plugin was connected.', 'cookie-consent-hub' ),
					),
				)
			);
		}

		$details = array( __( 'The consent script is present on your home page.', 'cookie-consent-hub' ) );
		$state   = 'ok';

		$script_url = get_option( 'cchub_script_url', '' );
		if ( $script_url ) {
			$head = wp_remote_head( $script_url, array( 'timeout' => 10 ) );
			if ( is_wp_error( $head ) || 200 !== wp_remote_retrieve_response_code( $head ) ) {
				$state     = 'warn';
				$details[] = __( 'The script file itself did not respond when we asked for it. Visitors may see no banner even though the tag is in place.', 'cookie-consent-hub' );
			} else {
				$details[] = __( 'The script file loads from the CDN.', 'cookie-consent-hub' );
			}
		}

		if ( 'ok' === $state && ! get_option( 'cchub_sub_status', '' ) ) {
			$state     = 'warn';
			$details[] = __( 'No active subscription was recorded for this site, so the banner may stop loading.', 'cookie-consent-hub' );
		}

		wp_send_json_success(
			array(
				'state'    => $state,
				'headline' => 'ok' === $state
					? __( 'Your consent banner is live.', 'cookie-consent-hub' )
					: __( 'The banner is set up, but something needs attention.', 'cookie-consent-hub' ),
				'details'  => $details,
			)
		);
	}

	/**
	 * Turn a stored plan name into something worth showing a customer.
	 *
	 * Plan names come from the platform and are free text. Ours happen to be
	 * slugs like "monthly", which read like a database value; a plan actually
	 * named "Agency Pro" should be left exactly as it is.
	 *
	 * @param string $plan Stored plan name.
	 * @return string
	 */
	public static function plan_label( $plan ) {
		$plan = trim( (string) $plan );
		if ( '' === $plan ) {
			return '';
		}

		// Only touch it when it looks machine-generated: lower case, no spaces.
		if ( preg_match( '/^[a-z0-9]+([_-][a-z0-9]+)*$/', $plan ) ) {
			return ucwords( str_replace( array( '-', '_' ), ' ', $plan ) );
		}

		return $plan;
	}

	/**
	 * Human wording for a subscription status.
	 *
	 * Only "active" and "trialing" can reach the plugin today — the platform
	 * withholds the subscription object entirely for anything else — but the
	 * others are mapped so a future status never renders as a raw token.
	 *
	 * @param string $status Stored status.
	 * @return string
	 */
	public static function status_label( $status ) {
		switch ( (string) $status ) {
			case 'active':
				return __( 'Active', 'cookie-consent-hub' );
			case 'trialing':
				return __( 'Trial', 'cookie-consent-hub' );
			case 'past_due':
				return __( 'Past due', 'cookie-consent-hub' );
			case 'canceled':
			case 'cancelled':
				return __( 'Cancelled', 'cookie-consent-hub' );
			case '':
				return '';
			default:
				return ucfirst( str_replace( '_', ' ', (string) $status ) );
		}
	}

	/**
	 * Label and value for the billing-period fact shown next to the plan.
	 *
	 * The same timestamp means different things depending on status: the end of
	 * a trial, or the date the next payment is taken. It is only refreshed when
	 * the plugin talks to the platform, so a date in the past means the stored
	 * copy is stale rather than that the subscription definitely lapsed.
	 *
	 * @return array{label: string, value: string, stale: bool}|null Null when there is no date to show.
	 */
	public static function period_fact() {
		$ends_at = (int) get_option( 'cchub_sub_ends_at', 0 );
		if ( $ends_at <= 0 ) {
			return null;
		}

		$status = (string) get_option( 'cchub_sub_status', '' );
		$date   = wp_date( (string) get_option( 'date_format' ), $ends_at );
		$now    = time();

		if ( $ends_at < $now ) {
			return array(
				/* translators: shown when the stored billing date has already passed */
				'label' => 'trialing' === $status
					? __( 'Trial ended', 'cookie-consent-hub' )
					: __( 'Period ended', 'cookie-consent-hub' ),
				'value' => $date,
				'stale' => true,
			);
		}

		return array(
			'label' => 'trialing' === $status
				? __( 'Trial ends', 'cookie-consent-hub' )
				: __( 'Renews', 'cookie-consent-hub' ),
			'value' => sprintf(
				/* translators: 1: formatted date, 2: human time difference such as "6 days" */
				__( '%1$s (in %2$s)', 'cookie-consent-hub' ),
				$date,
				human_time_diff( $now, $ends_at )
			),
			'stale' => false,
		);
	}

	/**
	 * Why the script tag would not be printed, if there is such a reason.
	 *
	 * Mirrors CCHub_Script_Injector::should_inject() for the cases an
	 * administrator can act on.
	 *
	 * @return string Empty when nothing is blocking injection.
	 */
	private function injection_blocker() {
		if ( ! get_option( 'cchub_connected', false ) ) {
			return __( 'The plugin is not connected to a CookieConsentHub account yet.', 'cookie-consent-hub' );
		}
		if ( ! get_option( 'cchub_popup_enabled', true ) ) {
			return __( 'The banner is switched off in this plugin\'s settings.', 'cookie-consent-hub' );
		}
		if ( ! get_option( 'cchub_script_url', '' ) || ! get_option( 'cchub_encrypted_data_id', '' ) ) {
			return __( 'The connection is incomplete — disconnect and connect again to refresh it.', 'cookie-consent-hub' );
		}
		return '';
	}

	/**
	 * Forget the stored key and everything derived from it.
	 *
	 * @return void
	 */
	public function ajax_disconnect() {
		check_ajax_referer( 'cchub_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'cookie-consent-hub' ) ), 403 );
		}

		update_option( 'cchub_api_key', '', false );
		update_option( 'cchub_domain_id', '', false );
		update_option( 'cchub_encrypted_data_id', '' );
		update_option( 'cchub_script_url', '' );
		update_option( 'cchub_connected', false );
		update_option( 'cchub_last_synced', 0, false );
		update_option( 'cchub_sub_status', '', false );
		update_option( 'cchub_sub_plan', '', false );
		update_option( 'cchub_sub_ends_at', 0, false );
		delete_transient( 'cchub_settings_cache' );
		delete_transient( 'cchub_subscription_cache' );

		// The banner has just stopped showing, so the setup prompt is worth
		// seeing again even by someone who dismissed it previously.
		CCHub_Onboarding::reset_notice_dismissals();

		wp_send_json_success( array( 'message' => __( 'Disconnected.', 'cookie-consent-hub' ) ) );
	}

	/**
	 * Push the locally stored banner settings up to the dashboard.
	 *
	 * @return void
	 */
	public function ajax_sync_settings() {
		check_ajax_referer( 'cchub_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'cookie-consent-hub' ) ), 403 );
		}

		$client = new CCHub_Api_Client();
		$result = $client->update_settings(
			array(
				'cookiePopupEnabled'       => (bool) get_option( 'cchub_popup_enabled', true ),
				'cookiePopupShowingRegion' => $this->sanitize_region( get_option( 'cchub_popup_region', 'global' ) ),
				'cookiePopupShowingSide'   => $this->sanitize_side( get_option( 'cchub_popup_side', 'bottom-right' ) ),
			)
		);

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		update_option( 'cchub_last_synced', time(), false );
		wp_send_json_success( array( 'message' => __( 'Settings synced to CookieConsentHub.', 'cookie-consent-hub' ) ) );
	}
}
