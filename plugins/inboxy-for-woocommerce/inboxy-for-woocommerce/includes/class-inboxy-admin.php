<?php
/**
 * Inboxy Admin Settings Page
 *
 * Handles the admin settings interface
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the single "Inboxy" settings page under the WooCommerce admin
 * menu (Connection, WhatsApp login and Data sharing tabs) and enqueues the
 * assets it needs.
 */
class Inboxy_Admin {

	/**
	 * The single shared instance, created on first use.
	 *
	 * @var Inboxy_Admin|null
	 */
	private static $instance = null;

	/**
	 * Get instance
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * The one settings page slug. Everything the merchant configures is a tab
	 * on it. Two plugins used to mean two menu entries and two tokens; one
	 * plugin with two menu entries would have kept the confusing half.
	 */
	const PAGE_SLUG = 'inboxy-for-woocommerce';

	/**
	 * The admin_enqueue_scripts hook name for that page. It is derived from
	 * the parent menu and the slug, and it drifted from the slug once already
	 * (STAB-WP-001: the gate said `inboxy-woocommerce`, the menu said
	 * `inboxy-for-woocommerce`, so the settings page loaded with no CSS and no
	 * JS and every button was dead). Deriving it removes the chance of that.
	 */
	const PAGE_HOOK = 'woocommerce_page_' . self::PAGE_SLUG;

	/**
	 * Tabs, in display order. Keys are the `tab` query arg.
	 */
	public static function tabs() {
		// Every `case` in render_settings_page() must be listed here: the nav
		// draws links only for these keys and current_tab() falls back to
		// Connection for any other key, so a tab missing from this list has a
		// working renderer that nobody can reach (found 2026-09-10: Order
		// confirmation, Automations and Website chat shipped without a link).
		// tests/wp-settings-tabs-verify.php pins the two in step.
		return array(
			'connection'  => __( 'Connection', 'inboxy-for-woocommerce' ),
			'orders'      => __( 'Order confirmation', 'inboxy-for-woocommerce' ),
			'automations' => __( 'WhatsApp messages', 'inboxy-for-woocommerce' ),
			'otp'         => __( 'WhatsApp login', 'inboxy-for-woocommerce' ),
			'chat'        => __( 'Website chat', 'inboxy-for-woocommerce' ),
			'data'        => __( 'Data sharing', 'inboxy-for-woocommerce' ),
		);
	}

	/**
	 * The tab currently being rendered, validated against the tab list.
	 */
	public static function current_tab() {
		// Read-only navigation state. No nonce: this selects which panel to
		// draw and changes nothing, and the page itself is behind
		// manage_woocommerce.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'connection';
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'connection';
	}

	/**
	 * URL of one tab.
	 *
	 * @param string $tab Tab key from self::tabs(), e.g. 'connection'.
	 */
	public static function tab_url( $tab ) {
		return admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=' . rawurlencode( $tab ) );
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Add menu page under WooCommerce
	 */
	public function add_menu_page() {
		add_submenu_page(
			'woocommerce',
			__( 'Inboxy', 'inboxy-for-woocommerce' ),
			__( 'Inboxy', 'inboxy-for-woocommerce' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Enqueue admin scripts and styles
	 *
	 * @param string $hook Current admin page hook suffix, as passed by WordPress to admin_enqueue_scripts; compared against self::PAGE_HOOK so assets load only on our settings page.
	 */
	public function enqueue_scripts( $hook ) {
		if ( self::PAGE_HOOK !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'inboxy-admin',
			INBOXY_WC_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			INBOXY_WC_VERSION
		);

		wp_enqueue_script(
			'inboxy-admin',
			INBOXY_WC_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			INBOXY_WC_VERSION,
			true
		);

		wp_localize_script(
			'inboxy-admin',
			'inboxyAdmin',
			array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'connectNonce'    => wp_create_nonce( 'inboxy_connect_nonce' ),
				'disconnectNonce' => wp_create_nonce( 'inboxy_disconnect_nonce' ),
				'testNonce'       => wp_create_nonce( 'inboxy_test_nonce' ),
				'sharingNonce'    => wp_create_nonce( 'inboxy_save_data_sharing' ),
				// STAB-WP-010: admin.js posted these four, but they were never
				// created, so every save on the Order confirmation, Automations
				// and Website chat tabs answered 403 ("Could not reach Inboxy").
				'ocNonce'         => wp_create_nonce( 'inboxy_order_confirmation' ),
				'messagesNonce'   => wp_create_nonce( 'inboxy_messages' ),
				'chatNonce'       => wp_create_nonce( 'inboxy_save_chat' ),
				'widgetNonce'     => wp_create_nonce( 'inboxy_refresh_widget' ),
				'strings'         => array(
					'connecting'        => __( 'Connecting...', 'inboxy-for-woocommerce' ),
					'disconnecting'     => __( 'Disconnecting...', 'inboxy-for-woocommerce' ),
					'testing'           => __( 'Testing...', 'inboxy-for-woocommerce' ),
					'confirmDisconnect' => __( 'Are you sure you want to disconnect from Inboxy? This will remove the API keys and webhooks.', 'inboxy-for-woocommerce' ),
					'enterToken'        => __( 'Please enter your Inboxy API token.', 'inboxy-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * The plugin version as the merchant should see it (EC-06).
	 *
	 * "Version 2.0.12", then whether Inboxy has been told about it (support
	 * reads it on the company page), then whether a newer release is known.
	 * Reads only what is already cached: rendering this page never makes a
	 * request to anyone.
	 *
	 * @return string
	 */
	public static function version_line() {
		$parts = array(
			sprintf(
				/* translators: %s: the plugin version, for example 2.0.12. */
				__( 'Version %s', 'inboxy-for-woocommerce' ),
				INBOXY_WC_VERSION
			),
		);

		if ( Inboxy_Options::get( 'inboxy2_connected' ) && Inboxy_Consent::is_enabled( 'share_versions' ) ) {
			$last    = Inboxy_Version_Report::last();
			$parts[] = ( null !== $last && INBOXY_WC_VERSION === $last['version'] )
				? __( 'Inboxy knows this version', 'inboxy-for-woocommerce' )
				: __( 'Not reported to Inboxy yet', 'inboxy-for-woocommerce' );
		}

		if ( class_exists( 'Inboxy_Updater' ) && Inboxy_Updater::enabled() ) {
			$cached = get_transient( Inboxy_Updater::CACHE );
			if ( is_array( $cached ) && isset( $cached['version'] ) && version_compare( $cached['version'], INBOXY_WC_VERSION, '>' ) ) {
				$parts[] = sprintf(
					/* translators: %s: the newer plugin version available, for example 2.1.0. */
					__( 'Version %s is available on the Plugins screen', 'inboxy-for-woocommerce' ),
					$cached['version']
				);
			}
		}

		return implode( ' · ', $parts );
	}

	/**
	 * Render the settings page: brand header, tab bar, and the active tab.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$tab = self::current_tab();
		?>
		<div class="wrap inboxy-wrap">
			<div class="inboxy-header">
				<div class="inboxy-logo">
					<svg width="32" height="32" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
						<rect width="32" height="32" rx="8" fill="#3bc1a8"/>
						<path d="M8 10C8 8.89543 8.89543 8 10 8H22C23.1046 8 24 8.89543 24 10V18C24 19.1046 23.1046 20 22 20H18L14 24V20H10C8.89543 20 8 19.1046 8 18V10Z" fill="white"/>
					</svg>
					<h1><?php esc_html_e( 'Inboxy for WooCommerce', 'inboxy-for-woocommerce' ); ?></h1>
				</div>
				<p class="inboxy-description">
					<?php esc_html_e( 'WhatsApp customer service for your store: order confirmation, status updates, abandoned carts, phone login and a live chat widget.', 'inboxy-for-woocommerce' ); ?>
				</p>
				<p class="inboxy-version" id="inboxy-plugin-version">
					<?php echo esc_html( self::version_line() ); ?>
				</p>
			</div>

			<nav class="nav-tab-wrapper inboxy-tabs" aria-label="<?php esc_attr_e( 'Inboxy settings sections', 'inboxy-for-woocommerce' ); ?>">
				<?php foreach ( self::tabs() as $slug => $label ) : ?>
					<a href="<?php echo esc_url( self::tab_url( $slug ) ); ?>"
						class="nav-tab<?php echo $slug === $tab ? ' nav-tab-active' : ''; ?>"
						<?php echo $slug === $tab ? 'aria-current="page"' : ''; ?>>
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<div class="inboxy-content">
				<?php
				switch ( $tab ) {
					case 'orders':
						$this->render_orders_tab();
						break;
					case 'automations':
						$this->render_automations_tab();
						break;
					case 'otp':
						Inboxy_OTP_Login::instance()->render_settings_tab();
						break;
					case 'chat':
						$this->render_chat_tab();
						break;
					case 'data':
						$this->render_data_tab();
						break;
					default:
						$this->render_connection_tab();
				}
				?>
			</div>

			<div id="inboxy-notices"></div>
		</div>
		<?php
	}

	/**
	 * Connection tab: connect/disconnect, and what the connection produced.
	 */
	private function render_connection_tab() {
		$is_connected = Inboxy_Options::get( 'inboxy2_connected', false );
		$connected_at = Inboxy_Options::get( 'inboxy2_connected_at', '' );
		// Fable-Review 09 P38: connected, but the saved token no longer decrypts
		// (the site's security keys changed). Nothing reaches Inboxy; say so.
		$security   = new Inboxy_Security();
		$token_lost = $is_connected && $security->stored_token_unreadable();

		$webhooks        = new Inboxy_Webhooks();
		$webhook_list    = $webhooks->get_all();
		$webhook_summary = $webhooks->get_status_summary();

		$wc           = new Inboxy_WooCommerce();
		$api_key_info = $wc->get_api_key_info();

		?>
				<!-- Connection Status Card -->
				<div class="inboxy-card inboxy-status-card <?php echo $is_connected ? 'connected' : 'disconnected'; ?>">
					<div class="inboxy-card-header">
						<h2><?php esc_html_e( 'Connection Status', 'inboxy-for-woocommerce' ); ?></h2>
						<?php if ( $token_lost ) : ?>
							<span class="inboxy-status-badge warning"><?php esc_html_e( 'Reconnect needed', 'inboxy-for-woocommerce' ); ?></span>
						<?php else : ?>
							<span class="inboxy-status-badge <?php echo $is_connected ? 'success' : 'warning'; ?>">
								<?php echo $is_connected ? esc_html__( 'Connected', 'inboxy-for-woocommerce' ) : esc_html__( 'Not Connected', 'inboxy-for-woocommerce' ); ?>
							</span>
						<?php endif; ?>
					</div>
					<div class="inboxy-card-body">
						<?php if ( $token_lost ) : ?>
							<div class="notice notice-error inline" role="alert">
								<p><?php esc_html_e( 'This site can no longer read its saved Inboxy connection, usually because the security keys in wp-config.php (AUTH_KEY, AUTH_SALT) were changed. Orders, abandoned carts and WhatsApp login are not reaching Inboxy. Disconnect, then connect again.', 'inboxy-for-woocommerce' ); ?></p>
							</div>
						<?php endif; ?>
						<?php if ( $is_connected ) : ?>
							<?php
							// Set by Inboxy_Connect::finish() after a successful
							// round trip. Display state only.
							// phpcs:ignore WordPress.Security.NonceVerification.Recommended
							if ( ! empty( $_GET['inboxy_connected'] ) ) :
								?>
								<div class="notice notice-success inline" role="status">
									<p><?php esc_html_e( 'This store is connected to Inboxy.', 'inboxy-for-woocommerce' ); ?></p>
								</div>
							<?php endif; ?>
							<div class="inboxy-connection-info">
								<p>
									<strong><?php esc_html_e( 'Connected since:', 'inboxy-for-woocommerce' ); ?></strong>
									<?php echo esc_html( $connected_at ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $connected_at ) ) : '-' ); ?>
								</p>
								<?php if ( $api_key_info ) : ?>
									<p>
										<strong><?php esc_html_e( 'API Key:', 'inboxy-for-woocommerce' ); ?></strong>
										<?php echo esc_html( $api_key_info['truncated_key'] ); ?>
										<span class="inboxy-permissions">(<?php echo esc_html( $api_key_info['permissions'] ); ?>)</span>
									</p>
								<?php endif; ?>
								<p>
									<strong><?php esc_html_e( 'Webhooks:', 'inboxy-for-woocommerce' ); ?></strong>
									<?php
									echo esc_html(
										sprintf(
										/* translators: %d: number of WooCommerce webhooks currently delivering to Inboxy. */
											__( '%d active', 'inboxy-for-woocommerce' ),
											$webhook_summary['active']
										)
									);
									?>
								</p>
							</div>
							<div class="inboxy-actions">
								<button type="button" id="inboxy-test-btn" class="button button-secondary">
									<?php esc_html_e( 'Test Connection', 'inboxy-for-woocommerce' ); ?>
								</button>
								<button type="button" id="inboxy-disconnect-btn" class="button button-secondary inboxy-disconnect-btn">
									<?php esc_html_e( 'Disconnect', 'inboxy-for-woocommerce' ); ?>
								</button>
							</div>
						<?php else : ?>
							<?php
							$connect_error  = Inboxy_Connect::last_error();
							$connect_detail = Inboxy_Connect::last_error_detail();
							?>
							<?php if ( '' !== $connect_error ) : ?>
								<div class="inboxy-connect-error notice notice-error inline" role="alert">
									<p><?php echo esc_html( $connect_error ); ?></p>
									<?php if ( '' !== $connect_detail ) : ?>
										<p class="inboxy-connect-error-detail"><?php echo esc_html( $connect_detail ); ?></p>
									<?php endif; ?>
								</div>
							<?php endif; ?>

							<div class="inboxy-connect-primary">
								<p class="inboxy-connect-lead">
									<?php esc_html_e( 'Connecting shares the store address and creates a limited connector credential. Choose which records to share in the Data Sharing tab.', 'inboxy-for-woocommerce' ); ?>
								</p>
								<a class="button button-primary button-hero" href="<?php echo esc_url( Inboxy_Connect::start_url() ); ?>">
									<?php esc_html_e( 'Connect with Inboxy', 'inboxy-for-woocommerce' ); ?>
								</a>
							</div>

							<details class="inboxy-connect-advanced">
								<summary><?php esc_html_e( 'Or paste an API token instead', 'inboxy-for-woocommerce' ); ?></summary>
							<form id="inboxy-connect-form" class="inboxy-connect-form">
								<div class="inboxy-form-group">
									<label for="inboxy-api-token">
										<?php esc_html_e( 'Inboxy API Token', 'inboxy-for-woocommerce' ); ?>
									</label>
									<input type="password"
											id="inboxy-api-token"
											name="api_token"
											class="regular-text"
											placeholder="<?php esc_attr_e( 'Enter your API token from Inboxy dashboard', 'inboxy-for-woocommerce' ); ?>"
											autocomplete="off">
									<p class="description">
										<?php
										printf(
											/* translators: %s: Link to Inboxy settings */
											esc_html__( 'Get your API token from %s', 'inboxy-for-woocommerce' ),
											'<a href="https://app.inboxy.chat/api" target="_blank" rel="noopener">' .
											esc_html__( 'Inboxy Developer → API', 'inboxy-for-woocommerce' ) .
											'</a>'
										);
										?>
									</p>
								</div>
								<button type="submit" id="inboxy-connect-btn" class="button button-secondary">
									<?php esc_html_e( 'Connect with a token', 'inboxy-for-woocommerce' ); ?>
								</button>
							</form>
							</details>
						<?php endif; ?>
					</div>
				</div>

				<?php if ( $is_connected && ! empty( $webhook_list ) ) : ?>
					<!-- Webhooks Status Card -->
					<div class="inboxy-card">
						<div class="inboxy-card-header">
							<h2><?php esc_html_e( 'Registered Webhooks', 'inboxy-for-woocommerce' ); ?></h2>
						</div>
						<div class="inboxy-card-body">
							<table class="widefat inboxy-webhooks-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Event', 'inboxy-for-woocommerce' ); ?></th>
										<th><?php esc_html_e( 'Topic', 'inboxy-for-woocommerce' ); ?></th>
										<th><?php esc_html_e( 'Status', 'inboxy-for-woocommerce' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $webhook_list as $webhook ) : ?>
										<tr>
											<td><?php echo esc_html( $webhook['name'] ); ?></td>
											<td><code><?php echo esc_html( $webhook['topic'] ); ?></code></td>
											<td>
												<span class="inboxy-status-badge <?php echo 'active' === $webhook['status'] ? 'success' : 'warning'; ?>">
													<?php echo esc_html( ucfirst( $webhook['status'] ) ); ?>
												</span>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>
				<?php endif; ?>

				<!-- Help Card -->
				<div class="inboxy-card inboxy-help-card">
					<div class="inboxy-card-header">
						<h2><?php esc_html_e( 'Need Help?', 'inboxy-for-woocommerce' ); ?></h2>
					</div>
					<div class="inboxy-card-body">
						<div class="inboxy-help-links">
							<a href="https://inboxy.chat/help#woocommerce" target="_blank" rel="noopener" class="inboxy-help-link">
								<span class="dashicons dashicons-book"></span>
								<?php esc_html_e( 'Documentation', 'inboxy-for-woocommerce' ); ?>
							</a>
							<a href="https://inboxy.chat/help#contact" target="_blank" rel="noopener" class="inboxy-help-link">
								<span class="dashicons dashicons-sos"></span>
								<?php esc_html_e( 'Contact Support', 'inboxy-for-woocommerce' ); ?>
							</a>
							<a href="https://app.inboxy.chat" target="_blank" rel="noopener" class="inboxy-help-link">
								<span class="dashicons dashicons-external"></span>
								<?php esc_html_e( 'Open Inboxy Dashboard', 'inboxy-for-woocommerce' ); ?>
							</a>
						</div>
					</div>
				</div>
		<?php
	}

	/**
	 * WhatsApp messages tab (was Automations, STAB-WP-006).
	 *
	 * One engine per message (2026-10-19): abandoned-cart reminders and order
	 * updates are set up on their own pages in Inboxy, the same way for every
	 * store platform. This tab shows the store's real state from Inboxy, links
	 * to the page for this store, and pauses an older automation that would
	 * send the same message twice. It installs nothing and decides nothing.
	 */
	private function render_automations_tab() {
		if ( ! Inboxy_Options::get( 'inboxy2_connected', false ) ) {
			$this->render_connect_first();
			return;
		}

		$state  = Inboxy_Automations::setup();
		$setup  = is_array( $state['setup'] ) ? $state['setup'] : array();
		$carts  = isset( $setup['cartReminders'] ) && is_array( $setup['cartReminders'] ) ? $setup['cartReminders'] : array();
		$orders = isset( $setup['orderUpdates'] ) && is_array( $setup['orderUpdates'] ) ? $setup['orderUpdates'] : array();
		$cards  = isset( $orders['cards'] ) && is_array( $orders['cards'] ) ? $orders['cards'] : array();
		$phase  = isset( $carts['phase'] ) ? (string) $carts['phase'] : 'NOT_SET_UP';
		$count  = isset( $carts['reminderCount'] ) ? (int) $carts['reminderCount'] : 0;

		$cart_url  = Inboxy_Automations::page_url( isset( $carts['path'] ) ? $carts['path'] : null, '/e-commerce/abandoned-carts' );
		$order_url = Inboxy_Automations::page_url( isset( $orders['path'] ) ? $orders['path'] : null, '/e-commerce/order-updates' );

		$running_cards = 0;
		$any_order_set = false;
		foreach ( $cards as $card ) {
			if ( is_array( $card ) && isset( $card['state'] ) ) {
				$running_cards += 'active' === $card['state'] ? 1 : 0;
				$any_order_set  = $any_order_set || 'unset' !== $card['state'];
			}
		}
		?>
		<div class="inboxy-card">
			<div class="inboxy-card-header">
				<h2><?php esc_html_e( 'WhatsApp messages', 'inboxy-for-woocommerce' ); ?></h2>
			</div>
			<div class="inboxy-card-body">
				<p class="inboxy-sharing-intro">
					<?php esc_html_e( 'Abandoned-cart reminders and order updates are set up in Inboxy, each on its own page, the same way for every store. This shows where yours stand.', 'inboxy-for-woocommerce' ); ?>
				</p>

				<?php if ( $state['stale'] ) : ?>
					<div class="notice notice-warning inline">
						<p>
							<?php esc_html_e( 'Inboxy could not be reached just now, so this is what it said last time.', 'inboxy-for-woocommerce' ); ?>
							<?php echo esc_html( $state['error'] ); ?>
						</p>
					</div>
				<?php elseif ( ! $state['ok'] ) : ?>
					<div class="notice notice-error inline">
						<p><?php echo esc_html( $state['error'] ); ?></p>
					</div>
				<?php endif; ?>

				<div class="inboxy-recipes">
					<div class="inboxy-recipe" data-kind="CART_REMINDERS">
						<div class="inboxy-recipe-head">
							<strong><?php esc_html_e( 'Abandoned cart reminders', 'inboxy-for-woocommerce' ); ?></strong>
							<span class="inboxy-status-badge <?php echo 'ACTIVE' === $phase ? 'success' : 'warning'; ?>">
								<?php
								echo esc_html( Inboxy_Automations::phase_label( $phase ) );
								if ( 'ACTIVE' === $phase && $count > 0 ) {
									/* translators: %d: how many reminders are running. */
									echo esc_html( ' · ' . sprintf( _n( '%d reminder', '%d reminders', $count, 'inboxy-for-woocommerce' ), $count ) );
								}
								?>
							</span>
						</div>
						<p class="inboxy-recipe-desc">
							<?php esc_html_e( 'Up to three WhatsApp reminders after a shopper leaves a cart, each with its own delay and an optional discount code.', 'inboxy-for-woocommerce' ); ?>
						</p>
						<?php $this->render_still_running( $setup, 'CART_REMINDERS' ); ?>
						<div class="inboxy-recipe-actions">
							<a class="button <?php echo 'NOT_SET_UP' === $phase ? 'button-primary' : 'button-secondary'; ?>" target="_blank" rel="noopener" href="<?php echo esc_url( $cart_url ); ?>">
								<?php
								echo 'NOT_SET_UP' === $phase
									? esc_html__( 'Set up in Inboxy', 'inboxy-for-woocommerce' )
									: esc_html__( 'Open in Inboxy', 'inboxy-for-woocommerce' );
								?>
							</a>
						</div>
					</div>

					<div class="inboxy-recipe" data-kind="ORDER_UPDATES">
						<div class="inboxy-recipe-head">
							<strong><?php esc_html_e( 'Order updates and review requests', 'inboxy-for-woocommerce' ); ?></strong>
							<span class="inboxy-status-badge <?php echo $running_cards > 0 ? 'success' : 'warning'; ?>">
								<?php
								/* translators: 1: messages running, 2: messages in total. */
								echo esc_html( sprintf( __( '%1$d of %2$d running', 'inboxy-for-woocommerce' ), $running_cards, count( $cards ) ) );
								?>
							</span>
						</div>
						<p class="inboxy-recipe-desc">
							<?php esc_html_e( 'A WhatsApp message when an order ships, goes out for delivery, is delivered, cancelled or refunded — each with its own approved template — and a review request after delivery.', 'inboxy-for-woocommerce' ); ?>
						</p>
						<?php if ( ! empty( $cards ) ) : ?>
							<ul class="inboxy-message-states">
								<?php foreach ( $cards as $card ) : ?>
									<?php
									if ( ! is_array( $card ) || ! isset( $card['event'] ) ) {
										continue;
									}
									$available = ! isset( $card['available'] ) || ! empty( $card['available'] );
									?>
									<li>
										<span><?php echo esc_html( Inboxy_Automations::event_label( (string) $card['event'] ) ); ?></span>
										<span class="description">
											<?php
											echo $available
												? esc_html( Inboxy_Automations::card_state_label( isset( $card['state'] ) ? (string) $card['state'] : 'unset' ) )
												: esc_html__( 'WooCommerce does not send this status yet', 'inboxy-for-woocommerce' );
											?>
										</span>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						<?php $this->render_still_running( $setup, 'ORDER_UPDATES' ); ?>
						<div class="inboxy-recipe-actions">
							<a class="button <?php echo $any_order_set ? 'button-secondary' : 'button-primary'; ?>" target="_blank" rel="noopener" href="<?php echo esc_url( $order_url ); ?>">
								<?php
								echo $any_order_set
									? esc_html__( 'Open in Inboxy', 'inboxy-for-woocommerce' )
									: esc_html__( 'Set up in Inboxy', 'inboxy-for-woocommerce' );
								?>
							</a>
						</div>
					</div>
				</div>

				<div class="inboxy-sharing-actions">
					<button type="button" class="button button-secondary" id="inboxy-refresh-messages">
						<?php esc_html_e( 'Refresh from Inboxy', 'inboxy-for-woocommerce' ); ?>
					</button>
				</div>

				<p class="inboxy-sharing-note">
					<?php esc_html_e( 'Order confirmation is not here: it has its own tab.', 'inboxy-for-woocommerce' ); ?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * The older automations still sending one kind of message, each with a
	 * Pause button when it was installed from a recipe. A workflow the
	 * merchant built by hand is only named: it is paused from Inboxy's page.
	 *
	 * @param array  $setup The setup Inboxy returned.
	 * @param string $kind  CART_REMINDERS or ORDER_UPDATES.
	 * @return void
	 */
	private function render_still_running( array $setup, $kind ) {
		foreach ( Inboxy_Automations::still_running( $setup, $kind ) as $item ) :
			?>
			<div class="notice notice-warning inline inboxy-still-running" data-kind="<?php echo esc_attr( $kind ); ?>" data-workflow-id="<?php echo esc_attr( $item['id'] ); ?>">
				<p>
					<?php
					if ( $item['recipe'] && ! $item['doubling'] ) {
						/* translators: %s: the name of an older automation. */
						echo esc_html( sprintf( __( '"%s", an older automation, still sends this message because it is not set up in Inboxy yet. Set it up in Inboxy, then pause the older one here.', 'inboxy-for-woocommerce' ), $item['name'] ) );
					} elseif ( $item['recipe'] ) {
						/* translators: %s: the name of an older automation. */
						echo esc_html( sprintf( __( '"%s", an older automation, still sends this message. Pause it so customers do not get it twice.', 'inboxy-for-woocommerce' ), $item['name'] ) );
					} else {
						/* translators: %s: the name of an automation built in Inboxy. */
						echo esc_html( sprintf( __( '"%s", an automation in Inboxy, also sends this message. Pause it from the page in Inboxy.', 'inboxy-for-woocommerce' ), $item['name'] ) );
					}
					?>
				</p>
				<?php if ( $item['recipe'] ) : ?>
					<p>
						<button type="button" class="button button-secondary inboxy-pause-still-running">
							<?php esc_html_e( 'Pause it', 'inboxy-for-woocommerce' ); ?>
						</button>
						<span class="inboxy-sharing-status" role="status" aria-live="polite"></span>
					</p>
				<?php endif; ?>
			</div>
			<?php
		endforeach;
	}

	/**
	 * Order confirmation tab (STAB-WP-005).
	 *
	 * Reports state before it offers a switch, and names the single thing
	 * blocking the merchant when one is. "It did not send" with three possible
	 * causes is what this tab exists to replace.
	 */
	private function render_orders_tab() {
		if ( ! Inboxy_Options::get( 'inboxy2_connected', false ) ) {
			$this->render_connect_first();
			return;
		}

		$state    = Inboxy_Order_Confirmation::state();
		$blocker  = Inboxy_Order_Confirmation::blocker( $state );
		$can_edit = Inboxy_Order_Confirmation::can_enable( $state );
		?>
		<div class="inboxy-card">
			<div class="inboxy-card-header">
				<h2><?php esc_html_e( 'WhatsApp order confirmation', 'inboxy-for-woocommerce' ); ?></h2>
				<span class="inboxy-status-badge <?php echo ( $state['enabled'] && $can_edit ) ? 'success' : 'warning'; ?>">
					<?php
					if ( ! $state['ok'] ) {
						esc_html_e( 'Unknown', 'inboxy-for-woocommerce' );
					} elseif ( $state['enabled'] && $can_edit ) {
						esc_html_e( 'Sending', 'inboxy-for-woocommerce' );
					} elseif ( $state['enabled'] ) {
						esc_html_e( 'On, but blocked', 'inboxy-for-woocommerce' );
					} else {
						esc_html_e( 'Off', 'inboxy-for-woocommerce' );
					}
					?>
				</span>
			</div>
			<div class="inboxy-card-body">
				<?php
				$this_store = isset( $state['store'] ) && is_array( $state['store'] ) ? $state['store'] : null;
				$write_back = $this_store ? $this_store['writeBack'] : null;
				$settings_a = '<a href="' . esc_url( Inboxy_Order_Confirmation::SETTINGS_URL ) . '" target="_blank" rel="noopener">' .
					esc_html__( 'Inboxy → Orders → Settings', 'inboxy-for-woocommerce' ) . '</a>';
				?>
				<p class="inboxy-sharing-intro">
					<?php esc_html_e( 'When an order is placed, the customer gets a WhatsApp message with the order details and a Confirm button. Their answer is recorded on the order in Inboxy.', 'inboxy-for-woocommerce' ); ?>
					<?php
					if ( null !== $write_back ) {
						printf(
							/* translators: %s: the WooCommerce order status a confirmed order moves to, e.g. Processing. */
							esc_html__( 'When they confirm, Inboxy also moves this WooCommerce order to «%s».', 'inboxy-for-woocommerce' ),
							esc_html( Inboxy_Order_Confirmation::status_label( $write_back ) )
						);
					} else {
						esc_html_e( 'Nothing is written back to this WooCommerce order yet.', 'inboxy-for-woocommerce' );
					}
					?>
				</p>

				<?php if ( $state['stale'] ) : ?>
					<div class="notice notice-warning inline">
						<p>
							<?php esc_html_e( 'Inboxy could not be reached just now, so this is what it said last time.', 'inboxy-for-woocommerce' ); ?>
							<?php echo esc_html( $state['error'] ); ?>
						</p>
					</div>
				<?php endif; ?>

				<table class="inboxy-info-table inboxy-oc-state">
					<tr>
						<th><?php esc_html_e( 'This store in Inboxy', 'inboxy-for-woocommerce' ); ?></th>
						<td>
							<?php
							if ( null === $this_store ) {
								esc_html_e( 'Not found', 'inboxy-for-woocommerce' );
							} elseif ( $this_store['covered'] ) {
								esc_html_e( 'Connected, confirmations armed', 'inboxy-for-woocommerce' );
							} else {
								esc_html_e( 'Connected, confirmations not armed', 'inboxy-for-woocommerce' );
							}
							?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Write-back to WooCommerce', 'inboxy-for-woocommerce' ); ?></th>
						<td>
							<?php
							if ( null !== $write_back ) {
								printf(
									/* translators: %s: the WooCommerce order status a confirmed order moves to. */
									esc_html__( 'On — a confirmed order moves to «%s»', 'inboxy-for-woocommerce' ),
									esc_html( Inboxy_Order_Confirmation::status_label( $write_back ) )
								);
							} else {
								printf(
									/* translators: %s: link to the order-confirmation settings in the Inboxy dashboard. */
									esc_html__( 'Off. To change the order when a customer confirms, open %s → Reply buttons → Confirm → Customise, and choose the WooCommerce status under «On tap: what happens to the order?».', 'inboxy-for-woocommerce' ),
									$settings_a // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_url and esc_html__ above.
								);
							}
							?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'WhatsApp template', 'inboxy-for-woocommerce' ); ?></th>
						<td>
							<?php
							if ( null === $state['template'] ) {
								esc_html_e( 'None chosen yet', 'inboxy-for-woocommerce' );
							} else {
								echo esc_html( $state['template'] );
							}
							?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Sender', 'inboxy-for-woocommerce' ); ?></th>
						<td>
							<?php
							echo $state['sending']
								? esc_html__( 'Live', 'inboxy-for-woocommerce' )
								: esc_html__( 'Not running', 'inboxy-for-woocommerce' );
							?>
						</td>
					</tr>
				</table>

				<?php if ( '' !== $blocker ) : ?>
					<div class="notice notice-warning inline">
						<p><?php echo esc_html( $blocker ); ?></p>
					</div>
				<?php endif; ?>

				<form id="inboxy-oc-form">
					<label class="inboxy-sharing-row" for="inboxy-oc-enabled">
						<input type="checkbox" id="inboxy-oc-enabled" name="enabled" value="1"
							<?php checked( $state['enabled'] ); ?>
							<?php disabled( ! $can_edit ); ?> />
						<span class="inboxy-sharing-text">
							<strong><?php esc_html_e( 'Send order confirmations on WhatsApp', 'inboxy-for-woocommerce' ); ?></strong>
						</span>
					</label>

					<label class="inboxy-sharing-row" for="inboxy-oc-autosend">
						<input type="checkbox" id="inboxy-oc-autosend" name="autoSend" value="1"
							<?php checked( $state['autoSend'] ); ?>
							<?php disabled( ! $can_edit ); ?> />
						<span class="inboxy-sharing-text">
							<strong><?php esc_html_e( 'Send them automatically', 'inboxy-for-woocommerce' ); ?></strong>
							<span class="inboxy-sharing-desc"><?php esc_html_e( 'Off means each message waits for someone on your team to send it from the Inboxy inbox.', 'inboxy-for-woocommerce' ); ?></span>
						</span>
					</label>

					<div class="inboxy-sharing-actions">
						<button type="submit" class="button button-primary" id="inboxy-save-oc" <?php disabled( ! $can_edit ); ?>>
							<?php esc_html_e( 'Save', 'inboxy-for-woocommerce' ); ?>
						</button>
						<button type="button" class="button button-secondary" id="inboxy-refresh-oc">
							<?php esc_html_e( 'Refresh from Inboxy', 'inboxy-for-woocommerce' ); ?>
						</button>
						<span class="inboxy-sharing-status" id="inboxy-oc-status" role="status" aria-live="polite"></span>
					</div>
				</form>

				<div class="inboxy-oc-test">
					<label for="inboxy-oc-phone"><?php esc_html_e( 'Send a test to my phone', 'inboxy-for-woocommerce' ); ?></label>
					<input type="tel" id="inboxy-oc-phone" class="regular-text" placeholder="+201001234567" autocomplete="tel" />
					<button type="button" class="button button-secondary" id="inboxy-oc-test-btn">
						<?php esc_html_e( 'Send test', 'inboxy-for-woocommerce' ); ?>
					</button>
					<span class="inboxy-sharing-status" id="inboxy-oc-test-status" role="status" aria-live="polite"></span>
					<p class="description">
						<?php esc_html_e( 'This spends one WhatsApp message from your own allowance, and reports back whatever WhatsApp says — which is the fastest way to find out what is really blocking a send.', 'inboxy-for-woocommerce' ); ?>
					</p>
				</div>

				<p class="inboxy-sharing-note">
					<?php
					printf(
						/* translators: %s: link to the order-confirmation settings in the Inboxy dashboard. */
						esc_html__( 'The message text, the template, the order statuses that trigger it and the write-back to WooCommerce are all set in %s. This tab is the switch, not a second copy of that screen.', 'inboxy-for-woocommerce' ),
						'<a href="' . esc_url( Inboxy_Order_Confirmation::SETTINGS_URL ) . '" target="_blank" rel="noopener">' .
						esc_html__( 'Inboxy → Orders → Settings', 'inboxy-for-woocommerce' ) .
						'</a>'
					);
					?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Website chat tab (STAB-WP-007).
	 *
	 * Reports honest state before it offers a switch. A merchant whose Inboxy
	 * account has no widget yet must be told that, not shown an enable toggle
	 * that turns on nothing.
	 */
	private function render_chat_tab() {
		if ( ! Inboxy_Options::get( 'inboxy2_connected', false ) ) {
			$this->render_connect_first();
			return;
		}

		$settings  = Inboxy_Widget::settings();
		$widget_id = Inboxy_Widget::widget_id();
		?>
		<div class="inboxy-card">
			<div class="inboxy-card-header">
				<h2><?php esc_html_e( 'Website chat', 'inboxy-for-woocommerce' ); ?></h2>
				<span class="inboxy-status-badge <?php echo ( $settings['enabled'] && '' !== $widget_id ) ? 'success' : 'warning'; ?>">
					<?php
					if ( '' === $widget_id ) {
						esc_html_e( 'No widget yet', 'inboxy-for-woocommerce' );
					} elseif ( $settings['enabled'] ) {
						esc_html_e( 'Live on your storefront', 'inboxy-for-woocommerce' );
					} else {
						esc_html_e( 'Off', 'inboxy-for-woocommerce' );
					}
					?>
				</span>
			</div>
			<div class="inboxy-card-body">
				<p class="inboxy-sharing-intro">
					<?php esc_html_e( 'Put the Inboxy chat widget on your shop. Conversations land in your Inboxy inbox, and your AI agent can answer them.', 'inboxy-for-woocommerce' ); ?>
				</p>

				<?php if ( '' === $widget_id ) : ?>
					<div class="notice notice-warning inline">
						<p>
							<?php esc_html_e( 'This Inboxy account has no website chat widget yet. Create one in Inboxy, then press Refresh below.', 'inboxy-for-woocommerce' ); ?>
						</p>
					</div>
				<?php endif; ?>

				<form id="inboxy-chat-form">
					<label class="inboxy-sharing-row" for="inboxy-chat-enabled">
						<input type="checkbox" id="inboxy-chat-enabled" name="enabled" value="1" <?php checked( $settings['enabled'] ); ?> />
						<span class="inboxy-sharing-text">
							<strong><?php esc_html_e( 'Show the chat widget on my storefront', 'inboxy-for-woocommerce' ); ?></strong>
							<span class="inboxy-sharing-desc"><?php esc_html_e( 'One small script in the footer. Nothing loads before it runs.', 'inboxy-for-woocommerce' ); ?></span>
						</span>
					</label>

					<fieldset class="inboxy-fieldset">
						<legend><?php esc_html_e( 'Show it on', 'inboxy-for-woocommerce' ); ?></legend>
						<?php foreach ( Inboxy_Widget::page_choices() as $value => $label ) : ?>
							<label class="inboxy-sharing-row" for="inboxy-chat-page-<?php echo esc_attr( $value ); ?>">
								<input
									type="checkbox"
									id="inboxy-chat-page-<?php echo esc_attr( $value ); ?>"
									name="pages[]"
									value="<?php echo esc_attr( $value ); ?>"
									<?php checked( in_array( $value, $settings['pages'], true ) ); ?>
								/>
								<span class="inboxy-sharing-text"><strong><?php echo esc_html( $label ); ?></strong></span>
							</label>
						<?php endforeach; ?>
					</fieldset>

					<label class="inboxy-sharing-row" for="inboxy-chat-hide-checkout">
						<input type="checkbox" id="inboxy-chat-hide-checkout" name="hide_on_checkout" value="1" <?php checked( $settings['hide_on_checkout'] ); ?> />
						<span class="inboxy-sharing-text">
							<strong><?php esc_html_e( 'Never show it on the checkout page', 'inboxy-for-woocommerce' ); ?></strong>
							<span class="inboxy-sharing-desc"><?php esc_html_e( 'Recommended. A chat bubble over a payment field costs orders.', 'inboxy-for-woocommerce' ); ?></span>
						</span>
					</label>

					<label class="inboxy-sharing-row" for="inboxy-chat-identify">
						<input type="checkbox" id="inboxy-chat-identify" name="identify_opt_in" value="1" <?php checked( $settings['identify_opt_in'] ); ?> />
						<span class="inboxy-sharing-text">
							<strong><?php esc_html_e( 'Tell Inboxy who a signed-in customer is', 'inboxy-for-woocommerce' ); ?></strong>
							<span class="inboxy-sharing-desc"><?php esc_html_e( 'Sends the name, email and phone on the customer\'s WooCommerce account so your agent is not answering “Visitor 4821”. Never sent for guests.', 'inboxy-for-woocommerce' ); ?></span>
						</span>
					</label>

					<div class="inboxy-sharing-actions">
						<button type="submit" class="button button-primary" id="inboxy-save-chat">
							<?php esc_html_e( 'Save website chat settings', 'inboxy-for-woocommerce' ); ?>
						</button>
						<button type="button" class="button button-secondary" id="inboxy-refresh-widget">
							<?php esc_html_e( 'Refresh widget from Inboxy', 'inboxy-for-woocommerce' ); ?>
						</button>
						<span class="inboxy-sharing-status" id="inboxy-chat-status" role="status" aria-live="polite"></span>
					</div>
				</form>

				<p class="inboxy-sharing-note">
					<?php
					printf(
						/* translators: %s: link to the widget settings in the Inboxy dashboard. */
						esc_html__( 'The widget\'s colours, greeting, position and AI agent are configured in %s, not here — so there is only ever one place to change them.', 'inboxy-for-woocommerce' ),
						'<a href="https://app.inboxy.chat/website-chat/settings" target="_blank" rel="noopener">' .
						esc_html__( 'Inboxy → Website chat', 'inboxy-for-woocommerce' ) .
						'</a>'
					);
					?>
				</p>
			</div>
		</div>
		<?php
		$this->render_reviews_card();
	}

	/**
	 * Product reviews from Inboxy (REV, 2026-11-20). Read-only: like the chat,
	 * everything is switched on in Inboxy («العرض في المتجر»); this card only
	 * says what the plugin knows and how to place the reviews by hand.
	 */
	private function render_reviews_card() {
		if ( ! class_exists( 'Inboxy_Reviews' ) ) {
			return;
		}
		$config = Inboxy_Reviews::config();
		if ( $config['enabled'] ) {
			$badge = array( 'success', __( 'Showing under your products', 'inboxy-for-woocommerce' ) );
		} elseif ( '' !== $config['key'] ) {
			$badge = array( 'warning', __( 'Off in Inboxy', 'inboxy-for-woocommerce' ) );
		} else {
			$badge = array( 'warning', __( 'Not set up yet', 'inboxy-for-woocommerce' ) );
		}
		?>
		<div class="inboxy-card" id="inboxy-reviews-card">
			<div class="inboxy-card-header">
				<h2><?php esc_html_e( 'Product reviews', 'inboxy-for-woocommerce' ); ?></h2>
				<span class="inboxy-status-badge <?php echo esc_attr( $badge[0] ); ?>"><?php echo esc_html( $badge[1] ); ?></span>
			</div>
			<div class="inboxy-card-body">
				<p class="inboxy-sharing-intro">
					<?php esc_html_e( 'Reviews your customers leave through Inboxy — stars, text and photos — shown under each product once you publish them in Inboxy.', 'inboxy-for-woocommerce' ); ?>
				</p>
				<p class="inboxy-sharing-desc">
					<?php
					printf(
						/* translators: %s: the shortcode. */
						esc_html__( 'To put them somewhere else on a product page, use the shortcode %s.', 'inboxy-for-woocommerce' ),
						'<code>[inboxy_reviews]</code>'
					);
					?>
				</p>
				<p class="inboxy-sharing-note">
					<?php
					printf(
						/* translators: %s: link to the reviews settings in the Inboxy dashboard. */
						esc_html__( 'Turn them on or off in %s. This page updates within six hours, or when you reopen it after that.', 'inboxy-for-woocommerce' ),
						'<a href="https://app.inboxy.chat/e-commerce/reviews?tab=store" target="_blank" rel="noopener">' .
						esc_html__( 'Inboxy → Reviews → Show on the store', 'inboxy-for-woocommerce' ) .
						'</a>'
					);
					?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * The "you have to connect first" panel, shared by every feature tab.
	 *
	 * @return void
	 */
	private function render_connect_first() {
		?>
		<div class="inboxy-card">
			<div class="inboxy-card-body">
				<p>
					<?php esc_html_e( 'Connect the plugin first. Nothing leaves this store until you do.', 'inboxy-for-woocommerce' ); ?>
				</p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( self::tab_url( 'connection' ) ); ?>">
						<?php esc_html_e( 'Go to Connection', 'inboxy-for-woocommerce' ); ?>
					</a>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Data sharing tab.
	 *
	 * Kept separate from Connection deliberately: it is the tab a merchant
	 * opens to answer "what leaves my store", and burying it under the
	 * connect form is how it got missed. Choices can be saved before connecting.
	 */
	private function render_data_tab() {
		?>
<!-- Data Sharing Card -->
					<div class="inboxy-card inboxy-sharing-card">
						<div class="inboxy-card-header">
							<h2><?php esc_html_e( 'Data Sharing', 'inboxy-for-woocommerce' ); ?></h2>
						</div>
						<div class="inboxy-card-body">
							<p class="inboxy-sharing-intro">
								<?php esc_html_e( 'Choose what this store sends to Inboxy. Switching a category off stops it on every route — scheduled syncs and live webhooks both.', 'inboxy-for-woocommerce' ); ?>
							</p>

							<form id="inboxy-data-sharing-form">
								<?php
								$sharing = Inboxy_Consent::all();
								$schema  = Inboxy_Consent::get_schema();
								foreach ( $schema as $key => $spec ) :
									$enabled = ! empty( $sharing[ $key ] );
									?>
									<label class="inboxy-sharing-row" for="inboxy-share-<?php echo esc_attr( $key ); ?>">
										<input
											type="checkbox"
											id="inboxy-share-<?php echo esc_attr( $key ); ?>"
											name="<?php echo esc_attr( $key ); ?>"
											value="1"
											<?php checked( $enabled ); ?>
										/>
										<span class="inboxy-sharing-text">
											<strong><?php echo esc_html( $spec['label'] ); ?></strong>
											<span class="inboxy-sharing-desc"><?php echo esc_html( $spec['desc'] ); ?></span>
										</span>
									</label>
								<?php endforeach; ?>

								<div class="inboxy-sharing-actions">
									<button type="submit" class="button button-primary" id="inboxy-save-sharing">
										<?php esc_html_e( 'Save data sharing settings', 'inboxy-for-woocommerce' ); ?>
									</button>
									<span class="inboxy-sharing-status" id="inboxy-sharing-status" role="status" aria-live="polite"></span>
								</div>
							</form>

							<p class="inboxy-sharing-note">
								<?php esc_html_e( 'Orders includes status updates and notes. Enable the additional store operations you need below the sharing choices. Site settings and user accounts remain outside the connector. Disconnect to revoke access.', 'inboxy-for-woocommerce' ); ?>
							</p>
						</div>
					</div>
		<?php
	}
}
