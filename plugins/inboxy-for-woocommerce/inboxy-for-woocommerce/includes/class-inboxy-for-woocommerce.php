<?php
/**
 * The plugin's main class: dependency check, includes, hooks and lifecycle.
 *
 * Lives here rather than in inboxy-for-woocommerce.php because that file is
 * the plugin header and the bootstrap function, and WordPress conventions —
 * enforced by phpcs — want a file to hold either declarations or a class, not
 * both.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
final class Inboxy_For_WooCommerce {

	/**
	 * The single shared plugin instance, created on first use.
	 *
	 * @var Inboxy_For_WooCommerce|null
	 */
	private static $instance = null;

	/**
	 * Get plugin instance
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		$this->init_updater();
		$this->check_dependencies();
		$this->includes();
		$this->init_hooks();
		$this->init_modules();
	}

	/**
	 * Start Inboxy's own update channel, when this build has one.
	 *
	 * The WordPress.org build does not ship the file (the directory delivers
	 * updates and forbids a plugin updating itself), so the `file_exists` is
	 * what makes one codebase serve both. Started whether or not WooCommerce is
	 * active: a store that lost WooCommerce still needs the plugin updated.
	 *
	 * @return void
	 */
	private function init_updater() {
		$file = INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-updater.php';
		if ( file_exists( $file ) ) {
			require_once $file;
			add_action( 'init', array( 'Inboxy_Updater', 'load_bundled_translations' ) );
			Inboxy_Updater::init();
		}
	}

	/**
	 * Check plugin dependencies
	 */
	private function check_dependencies() {
		if ( ! $this->is_woocommerce_active() ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			add_action( 'network_admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return;
		}
	}

	/**
	 * Check if WooCommerce is active
	 */
	private function is_woocommerce_active() {
		return class_exists( 'WooCommerce' ) || in_array(
			'woocommerce/woocommerce.php',
			/**
			 * This invokes WordPress' own core `active_plugins` filter to read
			 * the site's active-plugin list; it does not declare a new hook.
			 *
			 * @since 2.0.0
			 */
			apply_filters( 'active_plugins', get_option( 'active_plugins' ) ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- "active_plugins" is a WordPress core hook, not one this plugin defines.
			true
		);
	}

	/**
	 * WooCommerce missing notice
	 */
	public function woocommerce_missing_notice() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true )
			|| ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		?>
		<div class="notice notice-error">
			<p>
				<?php esc_html_e( 'Inboxy for WooCommerce requires WooCommerce to be installed and activated.', 'inboxy-for-woocommerce' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Include required files
	 */
	private function includes() {
		if ( ! $this->is_woocommerce_active() ) {
			return;
		}

		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-log.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-options.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-consent.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-security.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-api.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-woocommerce.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-webhooks.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-admin.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-abandoned-carts.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-upgrade.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-version-report.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-connect.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-widget.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-reviews.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-order-confirmation.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-automations.php';

		// OTP login module.
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/otp/class-inboxy-otp-settings.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/otp/class-inboxy-otp-surfaces.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/otp/class-inboxy-otp-errors.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/otp/class-inboxy-otp-api.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/otp/class-inboxy-otp-user-login.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/otp/class-inboxy-otp-account-phone.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/otp/class-inboxy-otp-throttle.php';
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/otp/class-inboxy-otp-login.php';
	}

	/**
	 * Boot the modules that own their own hooks.
	 *
	 * The OTP module registers admin_menu and wp_enqueue_scripts in its
	 * constructor, so it has to be built here on plugins_loaded — not on init,
	 * which fires after those hooks have already been collected.
	 */
	private function init_modules() {
		if ( ! $this->is_woocommerce_active() ) {
			return;
		}

		Inboxy_OTP_Login::instance();
		Inboxy_Connect::init();
		Inboxy_Webhooks::init();
		Inboxy_WooCommerce::migrate_legacy_key();
		Inboxy_Consent::init();

		// The settings page hooks `admin_menu`, which WordPress fires BEFORE
		// `admin_init`. Built from admin_init (as it was), the submenu was never
		// registered: WooCommerce → Inboxy did not exist, and the activation
		// redirect and the Settings link both landed on "Sorry, you are not
		// allowed to access this page." (STAB-WP-009, found on a live site).
		if ( is_admin() && class_exists( 'Inboxy_Admin' ) ) {
			Inboxy_Admin::instance();
		}
	}

	/**
	 * Initialize hooks
	 */
	private function init_hooks() {
		if ( ! $this->is_woocommerce_active() ) {
			return;
		}

		// Initialize admin.
		add_action( 'init', array( $this, 'init' ) );
		add_action( 'admin_init', array( $this, 'admin_init' ) );

		// AJAX handlers.
		add_action( 'wp_ajax_inboxy_connect', array( $this, 'ajax_connect' ) );
		add_action( 'wp_ajax_inboxy_disconnect', array( $this, 'ajax_disconnect' ) );
		add_action( 'wp_ajax_inboxy_test_connection', array( $this, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_inboxy_save_data_sharing', array( $this, 'ajax_save_data_sharing' ) );
		add_action( 'wp_ajax_inboxy_save_chat', array( $this, 'ajax_save_chat' ) );
		add_action( 'wp_ajax_inboxy_refresh_widget', array( $this, 'ajax_refresh_widget' ) );
		add_action( 'wp_ajax_inboxy_save_order_confirmation', array( $this, 'ajax_save_order_confirmation' ) );
		add_action( 'wp_ajax_inboxy_refresh_order_confirmation', array( $this, 'ajax_refresh_order_confirmation' ) );
		add_action( 'wp_ajax_inboxy_test_order_confirmation', array( $this, 'ajax_test_order_confirmation' ) );
		add_action( 'wp_ajax_inboxy_pause_still_running', array( $this, 'ajax_pause_still_running' ) );
		add_action( 'wp_ajax_inboxy_refresh_messages', array( $this, 'ajax_refresh_messages' ) );

		// Add settings link on plugins page.
		add_filter(
			'plugin_action_links_' . plugin_basename( INBOXY_WC_PLUGIN_FILE ),
			array( $this, 'add_settings_link' )
		);
	}

	/**
	 * Initialize plugin
	 */
	public function init() {
		// Carry anything owned by the two plugins this one replaces.
		Inboxy_Upgrade::maybe_run();
		// STAB-WP-004: fold the OTP module's four loose options into one array.
		Inboxy_Upgrade::maybe_migrate_otp_settings();

		// Run lightweight schema upgrades after plugin updates. Activation
		// hooks do not run when WordPress replaces an existing plugin ZIP.
		if ( get_option( 'inboxy_wc_db_version' ) !== INBOXY_WC_DB_VERSION ) {
			Inboxy_Abandoned_Carts::create_table();
			update_option( 'inboxy_wc_db_version', INBOXY_WC_DB_VERSION, false );
		}

		// Frontend checkout hooks and WP-Cron must be registered on every
		// connected request. The old admin_init-only bootstrap meant real
		// shoppers never loaded cart tracking and cron had no callback.
		if ( Inboxy_Options::get( 'inboxy2_connected' ) ) {
			if ( ! get_option( 'inboxy_wc_sharing_applied' ) && $this->set_webhook_status( 'active' ) ) {
				update_option( 'inboxy_wc_sharing_applied', true, false );
			}

			$abandoned_carts = new Inboxy_Abandoned_Carts();
			$abandoned_carts->init();

			// EC-06: tell Inboxy which plugin version this store runs.
			Inboxy_Version_Report::init();

			// STAB-WP-007. Registers wp_footer; whether anything is printed is
			// decided per request by Inboxy_Widget::should_render().
			Inboxy_Widget::init();

			// REV: product reviews from Inboxy — the [inboxy_reviews] shortcode
			// and, when the merchant switched «show on store» on in Inboxy, the
			// reviews under the product. Prints nothing otherwise.
			Inboxy_Reviews::init();
		}
	}

	/**
	 * Initialize admin
	 */
	public function admin_init() {
		if ( class_exists( 'Inboxy_Admin' ) ) {
			Inboxy_Admin::instance();
		}

		$this->add_privacy_policy_content();
	}

	/**
	 * Offer the privacy-policy text for this plugin (Settings → Privacy).
	 *
	 * WordPress.org asks plugins that send personal data to a service to say so
	 * where a site owner writes their policy. The same facts, in the same
	 * order, are in readme.txt under "External services".
	 *
	 * @return void
	 */
	private function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$paragraphs = array(
			__( 'Inboxy for WooCommerce connects this store to Inboxy (https://inboxy.chat), a customer communication service. Nothing is sent until a store administrator connects the plugin.', 'inboxy-for-woocommerce' ),
			__( 'The store administrator selects which records to share under Data Sharing. Orders can include a customer’s name, phone number, email address and shipping address for WhatsApp confirmations and updates. Product and customer record sharing each have their own switch.', 'inboxy-for-woocommerce' ),
			__( 'When a shopper leaves checkout, their cart is sent to Inboxy for a recovery message only if they ticked the consent box at checkout, together with the name, email address and phone number they entered. This site keeps the time, the wording and the IP address of that consent as proof, and deletes abandoned-cart records after 90 days.', 'inboxy-for-woocommerce' ),
			__( 'When a shopper signs in with their phone number, the number is sent to Inboxy so a one-time code can be delivered over WhatsApp, and the verified number is stored on their account. When the chat widget is on, a visitor who opens it starts a chat session with Inboxy; a signed-in customer can be identified to your team by name, email address and phone number.', 'inboxy-for-woocommerce' ),
			__( 'Inboxy also receives the version of this plugin, WordPress and WooCommerce, and the site address, so its support team can tell which version a store runs. Data held by Inboxy is covered by the Inboxy privacy policy: https://inboxy.chat/privacy-policy', 'inboxy-for-woocommerce' ),
		);

		wp_add_privacy_policy_content(
			'Inboxy for WooCommerce',
			wp_kses_post( wpautop( implode( "\n\n", $paragraphs ), false ) )
		);
	}

	/**
	 * AJAX: Connect to Inboxy
	 */
	public function ajax_connect() {
		check_ajax_referer( 'inboxy_connect_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'inboxy-for-woocommerce' ) ) );
		}

		$api_token = isset( $_POST['api_token'] ) ? sanitize_text_field( wp_unslash( $_POST['api_token'] ) ) : '';

		if ( empty( $api_token ) ) {
			wp_send_json_error( array( 'message' => __( 'API token is required.', 'inboxy-for-woocommerce' ) ) );
		}

		$result = self::connect_with_token( $api_token );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Connect this store to Inboxy with an API token.
	 *
	 * Shared by both paths onto the settings page: the merchant pasting a
	 * token, and the one-click "Connect with Inboxy" round trip
	 * (`Inboxy_Connect`, STAB-WP-003), which arrives here holding a token it
	 * just exchanged a code for. They must not drift: a connect that works one
	 * way and half-works the other is worse than only having one.
	 *
	 * Every step that creates something remote is rolled back if a later step
	 * fails, so a failed connect leaves no orphaned WooCommerce API key and no
	 * webhooks pointing at a store Inboxy does not know about.
	 *
	 * @param string $api_token Inboxy API token to authenticate as, in plain text. Never logged.
	 * @return array|WP_Error `array( 'message', 'webhooks_created' )` on success; a WP_Error naming the step that failed.
	 */
	public static function connect_with_token( $api_token ) {
		$replaced = false;
		try {
			// Step 1: Validate token and get webhook credentials.
			$api         = new Inboxy_API( $api_token );
			$credentials = $api->get_webhook_credentials();

			if ( is_wp_error( $credentials ) ) {
				return $credentials;
			}

			// Step 2: Create WooCommerce API keys. From here on a reconnect has
			// replaced the old key and webhooks (both steps delete them first).
			$replaced = true;
			$wc       = new Inboxy_WooCommerce();
			$api_keys = $wc->create_api_keys();

			if ( is_wp_error( $api_keys ) ) {
				self::mark_not_connected();
				return $api_keys;
			}

			// Step 3: Register webhooks.
			$webhooks       = new Inboxy_Webhooks();
			$webhook_result = $webhooks->register_all( $credentials['webhookUrl'], $credentials['webhookSecret'] );

			if ( is_wp_error( $webhook_result ) ) {
				// Rollback: Delete API keys.
				$wc->delete_api_keys();
				self::mark_not_connected();
				return $webhook_result;
			}

			// Step 4: Send configuration to Inboxy.
			// Sent from the merchant's saved Data Sharing settings, not
			// hardcoded. A reconnect used to re-assert `true` for every flag,
			// which is how a merchant-set `false` got silently erased.
			$config_result = $api->save_config(
				array_merge(
					array(
						'storeUrl'        => get_site_url(),
						'consumerKey'     => $api_keys['consumer_key'],
						'consumerSecret'  => $api_keys['consumer_secret'],
						'autoSyncEnabled' => true,
						'syncIntervalMin' => 5,
					),
					Inboxy_Consent::api_flags()
				)
			);

			if ( is_wp_error( $config_result ) ) {
				// Rollback: Delete API keys and webhooks.
				$wc->delete_api_keys();
				$webhooks->delete_all();
				self::mark_not_connected();
				return $config_result;
			}

			// Step 5: Store encrypted token + webhook secret. The secret is
			// the same per-company HMAC secret registered on the WooCommerce
			// webhooks above; the abandoned-cart sender reuses it to sign
			// X-WC-Webhook-Signature (Inboxy verifies and promotes the
			// company to STRICT after the first signed delivery).
			$security = new Inboxy_Security();
			$security->store_api_token( $api_token );
			$security->store_webhook_secret( $credentials['webhookSecret'] );

			// Mark as connected.
			Inboxy_Options::set( 'inboxy2_connected', true );
			Inboxy_Options::set( 'inboxy2_connected_at', current_time( 'mysql' ) );

			// EC-06: report the plugin version now rather than at the next
			// daily check, so Inboxy shows it from the first minute. Queued on
			// WP-Cron, so a slow answer cannot hold up the connect.
			Inboxy_Version_Report::queue_now();

			return array(
				'message'          => __( 'Successfully connected to Inboxy!', 'inboxy-for-woocommerce' ),
				'webhooks_created' => count( $credentials['requiredWebhooks'] ?? 8 ),
			);

		} catch ( Exception $e ) {
			if ( $replaced ) {
				$wc->delete_api_keys();
				self::mark_not_connected();
			}
			return new WP_Error( 'inboxy_connect_failed', $e->getMessage() );
		}
	}

	/**
	 * Stop claiming a connection a failed reconnect has taken apart.
	 *
	 * A reconnect deletes the old REST key and webhooks before creating new
	 * ones, and a failure rolls the new ones back too. The store kept saying
	 * "Connected" with no key and no webhooks, and orders silently stopped
	 * reaching Inboxy. Shown as not connected, the merchant connects again.
	 *
	 * @return void
	 */
	private static function mark_not_connected() {
		Inboxy_Options::delete( 'inboxy2_connected' );
		Inboxy_Options::delete( 'inboxy2_connected_at' );
		Inboxy_Options::delete( 'inboxy2_api_key_id' );
	}

	/**
	 * AJAX: save the Website chat settings (STAB-WP-007).
	 *
	 * Purely local: nothing here is pushed to Inboxy, because none of it is
	 * Inboxy's business — which pages of THIS shop show the widget is a
	 * property of this shop.
	 *
	 * @return void
	 */
	public function ajax_save_chat() {
		check_ajax_referer( 'inboxy_save_chat', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'inboxy-for-woocommerce' ) ) );
		}

		// Sanitised field by field inside Inboxy_Widget::sanitize(); the
		// map_deep here only strips slashes and control characters before the
		// whitelist runs.
		$raw = isset( $_POST['settings'] ) && is_array( $_POST['settings'] )
			? map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_text_field' )
			: array();

		$settings = Inboxy_Widget::sanitize( $raw );
		update_option( Inboxy_Widget::OPTION, $settings, false );

		// Turning the widget on with no id cached would put a loader on the
		// storefront that does nothing. Fetch one now and say so if we cannot.
		if ( $settings['enabled'] && '' === Inboxy_Widget::widget_id() ) {
			$refreshed = Inboxy_Widget::refresh_widget_id();
			if ( is_wp_error( $refreshed ) ) {
				wp_send_json_success(
					array(
						'message'  => $refreshed->get_error_message(),
						'ready'    => false,
						'settings' => $settings,
					)
				);
			}
		}

		wp_send_json_success(
			array(
				'message'  => __( 'Website chat settings saved.', 'inboxy-for-woocommerce' ),
				'ready'    => '' !== Inboxy_Widget::widget_id(),
				'settings' => $settings,
			)
		);
	}

	/**
	 * AJAX: re-fetch this company's widget id from Inboxy.
	 *
	 * @return void
	 */
	public function ajax_refresh_widget() {
		check_ajax_referer( 'inboxy_refresh_widget', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'inboxy-for-woocommerce' ) ) );
		}

		$widget_id = Inboxy_Widget::refresh_widget_id();

		if ( is_wp_error( $widget_id ) ) {
			wp_send_json_error( array( 'message' => $widget_id->get_error_message() ) );
		}

		wp_send_json_success(
			array( 'message' => __( 'Widget found. Your storefront chat is ready.', 'inboxy-for-woocommerce' ) )
		);
	}

	/**
	 * The authenticated Inboxy client, or null when this store has no token.
	 *
	 * @return Inboxy_API|null
	 */
	private function api_client() {
		$security = new Inboxy_Security();
		$token    = $security->get_api_token();

		return $token ? new Inboxy_API( $token ) : null;
	}

	/**
	 * AJAX: flip the two order-confirmation switches (STAB-WP-005).
	 *
	 * @return void
	 */
	public function ajax_save_order_confirmation() {
		check_ajax_referer( 'inboxy_order_confirmation', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'inboxy-for-woocommerce' ) ) );
		}

		$api = $this->api_client();
		if ( ! $api ) {
			wp_send_json_error( array( 'message' => __( 'Connect the plugin to Inboxy first.', 'inboxy-for-woocommerce' ) ) );
		}

		$enabled   = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );
		$auto_send = isset( $_POST['autoSend'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['autoSend'] ) );

		$result = $api->set_order_confirmation( $enabled, $auto_send );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		// The cached state is now a lie about what we just changed.
		Inboxy_Order_Confirmation::forget();

		wp_send_json_success( array( 'message' => __( 'Order confirmation settings saved.', 'inboxy-for-woocommerce' ) ) );
	}

	/**
	 * AJAX: re-read the order-confirmation state from Inboxy.
	 *
	 * @return void
	 */
	public function ajax_refresh_order_confirmation() {
		check_ajax_referer( 'inboxy_order_confirmation', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'inboxy-for-woocommerce' ) ) );
		}

		$state = Inboxy_Order_Confirmation::state( true );

		if ( ! $state['ok'] ) {
			wp_send_json_error( array( 'message' => $state['error'] ) );
		}

		wp_send_json_success( array( 'message' => __( 'Refreshed.', 'inboxy-for-woocommerce' ) ) );
	}

	/**
	 * AJAX: send one order-confirmation test message (STAB-WP-005).
	 *
	 * @return void
	 */
	public function ajax_test_order_confirmation() {
		check_ajax_referer( 'inboxy_order_confirmation', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'inboxy-for-woocommerce' ) ) );
		}

		$api = $this->api_client();
		if ( ! $api ) {
			wp_send_json_error( array( 'message' => __( 'Connect the plugin to Inboxy first.', 'inboxy-for-woocommerce' ) ) );
		}

		$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		if ( ! preg_match( '/^\+?[0-9][0-9\s()\-.]{6,}$/', $phone ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a phone number in international format, for example +201001234567.', 'inboxy-for-woocommerce' ) ) );
		}

		$result = $api->send_order_confirmation_test( $phone );

		if ( is_wp_error( $result ) ) {
			// Surfaced verbatim on purpose: WhatsApp's own wording is what
			// tells a merchant whether the number is not on WhatsApp, the
			// template is unapproved, or the channel is disconnected. Replacing
			// it with our own sentence would throw away the only useful part.
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Test sent. Check that phone.', 'inboxy-for-woocommerce' ) ) );
	}

	/**
	 * AJAX: pause an older automation that still sends a message Inboxy now
	 * sets up on its own page (one engine per message, 2026-10-19).
	 *
	 * Inboxy re-checks that it is still a duplicate and was installed from a
	 * recipe, so this can never pause a workflow the merchant built by hand.
	 *
	 * @return void
	 */
	public function ajax_pause_still_running() {
		check_ajax_referer( 'inboxy_messages', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'inboxy-for-woocommerce' ) ) );
		}

		$api = $this->api_client();
		if ( ! $api ) {
			wp_send_json_error( array( 'message' => __( 'Connect the plugin to Inboxy first.', 'inboxy-for-woocommerce' ) ) );
		}

		$kind        = isset( $_POST['kind'] ) ? sanitize_text_field( wp_unslash( $_POST['kind'] ) ) : '';
		$workflow_id = isset( $_POST['workflowId'] ) ? sanitize_text_field( wp_unslash( $_POST['workflowId'] ) ) : '';

		if ( ! Inboxy_Automations::is_kind( $kind ) || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $workflow_id ) ) {
			wp_send_json_error( array( 'message' => __( 'That automation could not be identified.', 'inboxy-for-woocommerce' ) ) );
		}

		$result = $api->pause_still_running( $kind, $workflow_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		Inboxy_Automations::forget();

		wp_send_json_success(
			array( 'message' => __( 'Paused. Only Inboxy\'s page sends this message now.', 'inboxy-for-woocommerce' ) )
		);
	}

	/**
	 * AJAX: re-read the messages setup from Inboxy.
	 *
	 * @return void
	 */
	public function ajax_refresh_messages() {
		check_ajax_referer( 'inboxy_messages', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'inboxy-for-woocommerce' ) ) );
		}

		$setup = Inboxy_Automations::setup( true );

		if ( ! $setup['ok'] ) {
			wp_send_json_error( array( 'message' => $setup['error'] ) );
		}

		wp_send_json_success( array( 'message' => __( 'Refreshed.', 'inboxy-for-woocommerce' ) ) );
	}

	/**
	 * AJAX: Disconnect from Inboxy
	 */
	public function ajax_disconnect() {
		check_ajax_referer( 'inboxy_disconnect_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'inboxy-for-woocommerce' ) ) );
		}

		try {
			// Get stored token.
			$security  = new Inboxy_Security();
			$api_token = $security->get_api_token();

			// Delete config from Inboxy (if token exists).
			if ( $api_token ) {
				$api = new Inboxy_API( $api_token );
				$api->delete_config();
			}

			// Delete WooCommerce API keys.
			$wc = new Inboxy_WooCommerce();
			$wc->delete_api_keys();

			// Delete webhooks.
			$webhooks = new Inboxy_Webhooks();
			$webhooks->delete_all();

			// Stop the abandoned-cart cron. `init()` only registers its
			// callback on a connected request, so after a disconnect the
			// event kept firing every five minutes into nothing — and kept
			// showing in WP-Cron as Inboxy work on a store that had left
			// (found by apps/wordpress-plugin/e2e, 2026-10-20). A reconnect
			// schedules it again on the next connected request.
			wp_clear_scheduled_hook( 'inboxy_check_abandoned_carts' );
			Inboxy_Abandoned_Carts::unschedule_action_scheduler();
			Inboxy_Version_Report::clear();
			delete_option( Inboxy_Version_Report::OPTION );

			// Clear stored data.
			$security->delete_api_token();
			$security->delete_webhook_secret();
			Inboxy_Options::delete( 'inboxy2_connected' );
			Inboxy_Options::delete( 'inboxy2_connected_at' );
			Inboxy_Options::delete( 'inboxy2_api_key_id' );
			// The next connect may be a different Inboxy company, and a stale
			// widget id would put another company's chat on this storefront.
			delete_option( Inboxy_Widget::ID_OPTION );
			Inboxy_Order_Confirmation::forget();
			Inboxy_Automations::forget();
			// WhatsApp login used the token deleted above; left configured,
			// shoppers kept getting a login whose every code request failed.
			Inboxy_OTP_Login::forget_setup();

			wp_send_json_success(
				array(
					'message' => __( 'Successfully disconnected from Inboxy.', 'inboxy-for-woocommerce' ),
				)
			);

		} catch ( Exception $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
	}

	/**
	 * Save the Data Sharing settings and push the sync flags to Inboxy.
	 *
	 * The local option is written FIRST and the API push second, deliberately.
	 * If the push fails the merchant's choice is still recorded here and the
	 * next connect or save carries it — whereas pushing first and failing to
	 * store would leave the two sides disagreeing with no record of what was
	 * intended. A partial success reports itself rather than claiming success.
	 */
	public function ajax_save_data_sharing() {
		check_ajax_referer( 'inboxy_save_data_sharing', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'inboxy-for-woocommerce' ) ) );
		}

		// Every value is reduced to a boolean by the loop below and nothing
		// else from this array is ever read, so the array itself needs no
		// deeper sanitisation than the strict '1' comparison it gets.
		$raw   = isset( $_POST['settings'] ) && is_array( $_POST['settings'] )
			? map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_text_field' )
			: array();
		$input = array();
		foreach ( array_keys( Inboxy_Consent::get_schema() ) as $key ) {
			$input[ $key ] = isset( $raw[ $key ] ) && '1' === $raw[ $key ];
		}
		$saved = Inboxy_Consent::save( $input );

		// Nothing to push if the store was never connected.
		if ( ! Inboxy_Options::get( 'inboxy2_connected', false ) ) {
			wp_send_json_success(
				array(
					'message'  => __( 'Settings saved.', 'inboxy-for-woocommerce' ),
					'settings' => $saved,
				)
			);
		}

		$this->set_webhook_status( 'active' );

		// EC08-03: this used to send the full config save with no token and
		// no REST key, which stopped in the plugin on "Missing required
		// field: consumerKey" before any request left, so Inboxy never heard
		// a single Data Sharing change. The flags-only endpoint needs just
		// the token the store was connected with.
		$security  = new Inboxy_Security();
		$api_token = $security->get_api_token();
		$result    = $api_token
			? ( new Inboxy_API( $api_token ) )->save_sharing( Inboxy_Consent::api_flags() )
			: new WP_Error( 'inboxy_no_token', __( 'No API token.', 'inboxy-for-woocommerce' ) );

		if ( is_wp_error( $result ) ) {
			wp_send_json_success(
				array(
					'message'  => __( 'Saved on this site, but Inboxy could not be reached — it will be sent again on the next save or reconnect.', 'inboxy-for-woocommerce' ),
					'synced'   => false,
					'settings' => $saved,
				)
			);
		}

		wp_send_json_success(
			array(
				'message'  => __( 'Settings saved and sent to Inboxy.', 'inboxy-for-woocommerce' ),
				'synced'   => true,
				'settings' => $saved,
			)
		);
	}

	/**
	 * AJAX: Test connection.
	 */
	public function ajax_test_connection() {
		check_ajax_referer( 'inboxy_test_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'inboxy-for-woocommerce' ) ) );
		}

		$security  = new Inboxy_Security();
		$api_token = $security->get_api_token();

		if ( ! $api_token ) {
			wp_send_json_error( array( 'message' => __( 'Not connected.', 'inboxy-for-woocommerce' ) ) );
		}

		$api    = new Inboxy_API( $api_token );
		$result = $api->test_connection();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Connection successful!', 'inboxy-for-woocommerce' ) ) );
	}

	/**
	 * Plugin activation
	 */
	public function activate() {
		if ( ! $this->is_woocommerce_active() ) {
			wp_die(
				esc_html__( 'Inboxy for WooCommerce requires WooCommerce to be installed and activated.', 'inboxy-for-woocommerce' ),
				'Plugin Activation Error',
				array( 'back_link' => true )
			);
		}

		// EC08-02: this used to write `inboxy2_connected=false` on every
		// activation, ten lines before the resume below checked it, so a
		// deactivate -> activate left a connected store "Not connected" with
		// its webhooks paused for good. The flag is only cleared when there is
		// no token to be connected with; a fresh install has no flag to clear.
		$security = new Inboxy_Security();
		if ( Inboxy_Options::get( 'inboxy2_connected' ) && ! $security->has_api_token() ) {
			Inboxy_Options::set( 'inboxy2_connected', false );
		}

		// Create abandoned carts table.
		require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-abandoned-carts.php';
		Inboxy_Abandoned_Carts::create_table();
		update_option( 'inboxy_wc_db_version', INBOXY_WC_DB_VERSION, false );

		// WP-LIFECYCLE-001: undo the pause applied on deactivate, so a routine
		// deactivate/reactivate (which is what every plugin update does) does
		// not leave a connected store permanently silent.
		if ( Inboxy_Options::get( 'inboxy2_connected' ) ) {
			$this->set_webhook_status( 'active' );
			Inboxy_WooCommerce::migrate_legacy_key();
		}
		delete_option( 'inboxy_wc_deactivated_at' );
	}

	/**
	 * Plugin deactivation.
	 *
	 * WP-LIFECYCLE-001 — this is now EXPLICIT about what it does and does not
	 * do, because the previous version's single `wp_clear_scheduled_hook()`
	 * left a store in a state nobody would predict:
	 *
	 *  - The 8 WooCommerce webhooks are WooCommerce objects, not plugin
	 *    objects. Deactivating this plugin did not touch them, so a
	 *    "deactivated" store kept POSTing every order, product and customer
	 *    change to Inboxy indefinitely. That is the surprising one, and it is
	 *    fixed here: the webhooks are PAUSED (not deleted) on deactivate and
	 *    resumed on activate. Pausing is reversible and keeps the merchant's
	 *    configuration; deleting would silently discard it on a routine
	 *    plugin-update deactivate/reactivate cycle.
	 *  - Credentials, the abandoned-cart table and its data are DELIBERATELY
	 *    KEPT. Deactivation is routinely temporary (every plugin update runs
	 *    through it), and destroying an encrypted token or a merchant's
	 *    recovery history on a temporary state change is not recoverable.
	 *    Permanent removal belongs to uninstall — see `uninstall.php`, which
	 *    now exists and does exactly that.
	 */
	public function deactivate() {
		// Stop our own scheduled work.
		wp_clear_scheduled_hook( 'inboxy_check_abandoned_carts' );
		// The Action Scheduler copy (2.1.3), by name for the same reason as below.
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'inboxy_check_abandoned_carts', array(), 'inboxy-for-woocommerce' );
		}
		delete_transient( 'inboxy_wc_cart_as_checked' );
		// By name, not through Inboxy_Version_Report: with WooCommerce already
		// gone the plugin's includes were never loaded, and deactivation must
		// not depend on them.
		wp_clear_scheduled_hook( 'inboxy_report_connector_version' );
		wp_clear_scheduled_hook( 'inboxy_report_connector_version_once' );

		// These classes are needed even if WooCommerce was already deactivated.
		require_once __DIR__ . '/class-inboxy-options.php';
		require_once __DIR__ . '/class-inboxy-woocommerce.php';
		$this->set_webhook_status( 'paused' );

		update_option( 'inboxy_wc_deactivated_at', current_time( 'mysql' ), false );
	}

	/**
	 * Flip the status of every Inboxy-owned WooCommerce webhook.
	 *
	 * Done through `wc_get_webhook()` when WooCommerce is loaded so its caches
	 * stay correct; falls back to a direct table write when it is not (the
	 * deactivation hook can run with WooCommerce already unavailable).
	 *
	 * @param string $status 'active' to apply the merchant’s choices, 'paused' to pause every topic.
	 * @return bool Whether WooCommerce accepted all status updates.
	 */
	private function set_webhook_status( $status ) {
		if ( function_exists( 'wc_get_webhook' ) ) {
			$manager = new Inboxy_Webhooks();
			$ids     = array_unique(
				array_merge( (array) Inboxy_Options::get( 'inboxy2_webhook_ids', array() ), wp_list_pluck( $manager->get_all(), 'webhook_id' ) )
			);
			$success = true;
			$paused  = array();
			foreach ( $ids as $webhook_id ) {
				try {
					$webhook = wc_get_webhook( $webhook_id );
					if ( ! $webhook || ! Inboxy_Webhooks::is_owned( $webhook ) ) {
						continue;
					}
					$desired = 'active' === $status && Inboxy_Webhooks::topic_enabled( $webhook->get_topic() ) ? 'active' : 'paused';
					if ( 'paused' === $desired ) {
						$paused[] = (int) $webhook_id;
					}
					if ( $desired !== $webhook->get_status() ) {
						$webhook->set_status( $desired );
						$webhook->save();
					}
				} catch ( Exception $e ) {
					$success = false;
					Inboxy_Log::debug( 'Failed to update Inboxy webhook status: ' . $e->getMessage() );
				}
			}
			Inboxy_Webhooks::cancel_pending( $paused );
			return $success;
		}

		// WooCommerce can already be inactive when we deactivate. Only pause.
		global $wpdb;
		$table = $wpdb->prefix . 'wc_webhooks';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return true;
		}
		return false !== $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s WHERE name LIKE %s',
				$table,
				'paused',
				'Inboxy - %'
			)
		);
	}

	/**
	 * Add settings link on plugins page.
	 *
	 * @param array $links Existing action links WordPress renders for this plugin's row on the Plugins screen.
	 * @return array The same links with a "Settings" link prepended.
	 */
	public function add_settings_link( $links ) {
		$settings_link = '<a href="' . admin_url( 'admin.php?page=' . Inboxy_Admin::PAGE_SLUG ) . '">' .
						__( 'Settings', 'inboxy-for-woocommerce' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
}
