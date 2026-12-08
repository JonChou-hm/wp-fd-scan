<?php
/**
 * Admin settings page for Batimo Connector.
 *
 * @package Batimo_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Batimo_Admin
 */
class Batimo_Admin {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'rest_api_notice' ) );
		add_filter( 'plugin_action_links_batimo-ai/batimo-ai.php', array( $this, 'add_settings_link' ) );

		// AJAX handlers.
		add_action( 'wp_ajax_batimo_connect', array( $this, 'ajax_connect' ) );
		add_action( 'wp_ajax_batimo_disconnect', array( $this, 'ajax_disconnect' ) );
		add_action( 'wp_ajax_batimo_save_settings', array( $this, 'ajax_save_settings' ) );
		add_action( 'wp_ajax_batimo_save_tools', array( $this, 'ajax_save_tools' ) );
		add_action( 'wp_ajax_batimo_refresh_channels', array( $this, 'ajax_refresh_channels' ) );
		add_action( 'wp_ajax_batimo_clear_log', array( $this, 'ajax_clear_log' ) );
		add_action( 'wp_ajax_batimo_refresh_log', array( $this, 'ajax_refresh_log' ) );
		add_action( 'wp_ajax_batimo_download_log', array( $this, 'ajax_download_log' ) );
	}

	/**
	 * Show admin notice if the REST API is disabled.
	 */
	public function rest_api_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$rest_disabled = false;

		// Check if the REST API URL is empty (disabled by a filter).
		$rest_url = get_rest_url();
		if ( empty( $rest_url ) ) {
			$rest_disabled = true;
		}

		// Check if common REST-disabling plugins are active.
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$blocking_plugins = array(
			'disable-json-api/disable-json-api.php',
			'disable-rest-api/disable-rest-api.php',
			'developer-developer-developer/developer-developer-developer.php',
		);
		foreach ( $blocking_plugins as $plugin ) {
			if ( is_plugin_active( $plugin ) ) {
				$rest_disabled = true;
				break;
			}
		}

		if ( ! $rest_disabled ) {
			return;
		}

		?>
		<div class="notice notice-error">
			<p>
				<strong><?php esc_html_e( 'Batimo AI:', 'batimo-ai' ); ?></strong>
				<?php esc_html_e( 'The WordPress REST API appears to be disabled on your site. Batimo requires the REST API to function.', 'batimo-ai' ); ?>
			</p>
			<p><?php esc_html_e( 'To fix this:', 'batimo-ai' ); ?></p>
			<ol>
				<li><?php esc_html_e( 'Check if you have a plugin that disables the REST API (e.g. "Disable REST API", "Disable JSON API") and deactivate it or add an exception for the batimo/v1 namespace.', 'batimo-ai' ); ?></li>
				<li><?php echo wp_kses( __( 'If your theme or custom code blocks the REST API, look for <code>rest_authentication_errors</code> or <code>rest_enabled</code> filters in your theme\'s <code>functions.php</code> and remove them.', 'batimo-ai' ), array( 'code' => array() ) ); ?></li>
				<li><?php echo wp_kses( __( 'If you use a security plugin (e.g. Wordfence, iThemes), check its settings for a "Disable REST API" option and turn it off.', 'batimo-ai' ), array( 'code' => array() ) ); ?></li>
			</ol>
		</div>
		<?php
	}

	/**
	 * Add settings menu item.
	 */
	/**
	 * Add Settings link to the plugin action links.
	 *
	 * @param array $links Existing action links.
	 * @return array Modified action links.
	 */
	public function add_settings_link( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-general.php?page=batimo-ai' ) ),
			esc_html__( 'Settings', 'batimo-ai' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}

	public function add_menu() {
		add_options_page(
			__( 'Batimo AI', 'batimo-ai' ),
			__( 'Batimo', 'batimo-ai' ),
			'manage_options',
			'batimo-ai',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin assets only on our page.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'settings_page_batimo-ai' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'batimo-admin',
			BATIMO_CONNECTOR_URL . 'assets/admin.css',
			array(),
			BATIMO_CONNECTOR_VERSION
		);

		wp_enqueue_script(
			'batimo-admin',
			BATIMO_CONNECTOR_URL . 'assets/admin.js',
			array( 'jquery' ),
			BATIMO_CONNECTOR_VERSION,
			true
		);

		wp_localize_script(
			'batimo-admin',
			'batimoAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'batimo_admin_nonce' ),
				'i18n'    => array(
					'connecting'   => __( 'Connecting…', 'batimo-ai' ),
					'disconnecting' => __( 'Disconnecting…', 'batimo-ai' ),
					'saving'       => __( 'Saving…', 'batimo-ai' ),
					'saved'        => __( 'Settings saved.', 'batimo-ai' ),
					'error'        => __( 'Something went wrong. Please try again.', 'batimo-ai' ),
					'connected'    => __( 'Connected', 'batimo-ai' ),
					'disconnected' => __( 'Disconnected', 'batimo-ai' ),
				),
			)
		);
	}

	/**
	 * Get the list of all available MCP tools with metadata.
	 *
	 * @return array
	 */
	private static function get_all_tools() {
		$woo_active = class_exists( 'WooCommerce' );

		$tools = array(
			array(
				'name'        => 'get_posts',
				'label'       => 'Get Posts',
				'description' => 'Search and list WordPress posts with pagination and filters.',
				'category'    => 'wordpress',
			),
			array(
				'name'        => 'get_post',
				'label'       => 'Get Post',
				'description' => 'Retrieve a single post by ID with full details.',
				'category'    => 'wordpress',
			),
			array(
				'name'        => 'get_page',
				'label'       => 'Get Page',
				'description' => 'Retrieve a single page by ID with full details.',
				'category'    => 'wordpress',
			),
			array(
				'name'        => 'get_site_info',
				'label'       => 'Get Site Info',
				'description' => 'Get site name, URL, description, timezone, and language.',
				'category'    => 'wordpress',
			),
		);

		if ( $woo_active ) {
			$tools[] = array(
				'name'        => 'get_products',
				'label'       => 'Get Products',
				'description' => 'Search and list WooCommerce products with pagination.',
				'category'    => 'woocommerce',
			);
			$tools[] = array(
				'name'        => 'get_product',
				'label'       => 'Get Product',
				'description' => 'Retrieve a single product with price, stock, and images.',
				'category'    => 'woocommerce',
			);
			$tools[] = array(
				'name'        => 'get_checkout_info',
				'label'       => 'Get Checkout Info',
				'description' => 'Get payment methods, shipping methods, checkout fields, and URLs.',
				'category'    => 'woocommerce',
			);
			$tools[] = array(
				'name'        => 'get_checkout_link',
				'label'       => 'Get Checkout Link',
				'description' => 'Generate a signed checkout URL with pre-loaded products and coupons.',
				'category'    => 'woocommerce',
			);
			$tools[] = array(
				'name'        => 'create_order',
				'label'       => 'Create Order',
				'description' => 'Create a WooCommerce order with line items, billing, coupons, and payment.',
				'category'    => 'woocommerce',
			);
		}

		return $tools;
	}

	/**
	 * Render the settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Check remote status on page load (only if we think we're connected).
		$is_connected = Batimo_Connection::is_connected();
		if ( $is_connected ) {
			$remote_status = Batimo_Api::check_status();
			if ( 'disconnected' === $remote_status ) {
				Batimo_Connection::disconnect();
				$is_connected = false;
			}
		}

		$channel_id     = get_option( 'batimo_selected_channel', '' );
		$webchat_on     = get_option( 'batimo_webchat_enabled', '0' );
		$disabled_tools = get_option( 'batimo_disabled_tools', array() );
		if ( ! is_array( $disabled_tools ) ) {
			$disabled_tools = array();
		}
		$woo_active = class_exists( 'WooCommerce' );
		$all_tools  = self::get_all_tools();

		// Try to fetch channels if connected.
		$channels = array();
		if ( $is_connected ) {
			$channel_data = Batimo_Api::get_channels();
			if ( ! is_wp_error( $channel_data ) && is_array( $channel_data ) ) {
				$channels = self::extract_webchat_channels( $channel_data );
			}
		}
		?>
		<div class="wrap batimo-wrap">

			<div id="batimo-notice" class="batimo-notice" style="display:none;"></div>

			<!-- Hero Header -->
			<div class="batimo-hero">
				<div class="batimo-hero-content">
					<h1 class="batimo-hero-title">Batimo AI</h1>
					<p class="batimo-hero-subtitle">
						<?php esc_html_e( 'Connect your WordPress site to Batimo — the AI platform that powers intelligent chatbots and automation for your business.', 'batimo-ai' ); ?>
					</p>
					<div class="batimo-hero-links">
						<a href="https://batimo.ai" target="_blank" rel="noopener noreferrer" class="batimo-link-btn">
							<span class="dashicons dashicons-external"></span> <?php esc_html_e( 'Learn more', 'batimo-ai' ); ?>
						</a>
						<a href="https://console.batimo.ai" target="_blank" rel="noopener noreferrer" class="batimo-link-btn batimo-link-btn--primary">
							<span class="dashicons dashicons-admin-users"></span> <?php esc_html_e( 'Open Dashboard', 'batimo-ai' ); ?>
						</a>
					</div>
				</div>
			</div>

			<div class="batimo-layout">
			<div class="batimo-main">

			<!-- How it works -->
			<div class="batimo-card batimo-how-it-works">
				<h2><span class="dashicons dashicons-info-outline"></span> <?php esc_html_e( 'How it works', 'batimo-ai' ); ?></h2>
				<div class="batimo-steps">
					<div class="batimo-step">
						<div class="batimo-step-number">1</div>
						<div class="batimo-step-text">
							<strong><?php esc_html_e( 'Create your account', 'batimo-ai' ); ?></strong>
							<span><?php echo wp_kses( __( 'Sign up at <a href="https://console.batimo.ai" target="_blank">console.batimo.ai</a> and create your AI chatbot.', 'batimo-ai' ), array( 'a' => array( 'href' => array(), 'target' => array() ) ) ); ?></span>
						</div>
					</div>
					<div class="batimo-step">
						<div class="batimo-step-number">2</div>
						<div class="batimo-step-text">
							<strong><?php esc_html_e( 'Connect your site', 'batimo-ai' ); ?></strong>
							<span><?php esc_html_e( 'Paste the connection token from your dashboard below.', 'batimo-ai' ); ?></span>
						</div>
					</div>
					<div class="batimo-step">
						<div class="batimo-step-number">3</div>
						<div class="batimo-step-text">
							<strong><?php esc_html_e( 'Go live', 'batimo-ai' ); ?></strong>
							<span><?php esc_html_e( 'Enable the webchat widget and choose which AI tools to activate.', 'batimo-ai' ); ?></span>
						</div>
					</div>
				</div>
			</div>

			<!-- Section 1: Connection -->
			<div class="batimo-card">
				<h2><span class="dashicons dashicons-admin-links"></span> <?php esc_html_e( 'Connection', 'batimo-ai' ); ?></h2>
				<p class="batimo-description">
					<?php esc_html_e( 'Connect your website to Batimo to enable AI-powered features.', 'batimo-ai' ); ?>
				</p>

				<div class="batimo-status">
					<span class="batimo-status-label"><?php esc_html_e( 'Status:', 'batimo-ai' ); ?></span>
					<span id="batimo-status-badge" class="batimo-badge <?php echo $is_connected ? 'batimo-badge--connected' : 'batimo-badge--disconnected'; ?>">
						<?php echo $is_connected ? esc_html__( 'Connected', 'batimo-ai' ) : esc_html__( 'Disconnected', 'batimo-ai' ); ?>
					</span>
				</div>

				<div class="batimo-actions">
					<?php if ( $is_connected ) : ?>
						<button type="button" id="batimo-disconnect-btn" class="button button-secondary">
							<?php esc_html_e( 'Disconnect from Batimo', 'batimo-ai' ); ?>
						</button>
					<?php else : ?>
						<div class="batimo-token-field">
							<label for="batimo-token-input"><?php esc_html_e( 'Connection Token', 'batimo-ai' ); ?></label>
							<p class="batimo-description batimo-token-hint">
								<?php echo wp_kses( __( 'Paste the connection token from your <a href="https://console.batimo.ai" target="_blank">Batimo dashboard</a>.', 'batimo-ai' ), array( 'a' => array( 'href' => array(), 'target' => array() ) ) ); ?>
							</p>
							<input type="text" id="batimo-token-input" class="regular-text" placeholder="<?php esc_attr_e( 'Enter your connection token…', 'batimo-ai' ); ?>" autocomplete="off" />
						</div>
						<button type="button" id="batimo-connect-btn" class="button button-primary">
							<?php esc_html_e( 'Connect', 'batimo-ai' ); ?>
						</button>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( $is_connected ) : ?>

			<!-- Section 2: Chatbot Selection -->
			<div class="batimo-card">
				<h2><span class="dashicons dashicons-format-chat"></span> <?php esc_html_e( 'Chatbot', 'batimo-ai' ); ?></h2>
				<p class="batimo-description">
					<?php esc_html_e( 'Select which chatbot to display on your website and manage the webchat widget.', 'batimo-ai' ); ?>
				</p>

				<?php if ( empty( $channels ) ) : ?>
					<p class="batimo-notice-inline">
						<?php echo wp_kses( __( 'No chatbot found. <a href="https://console.batimo.ai" target="_blank">Create one in your Batimo dashboard</a>.', 'batimo-ai' ), array( 'a' => array( 'href' => array(), 'target' => array() ) ) ); ?>
					</p>
				<?php else : ?>
					<div class="batimo-field-row">
						<select id="batimo-channel-select" class="batimo-select">
							<option value=""><?php esc_html_e( '— Select a chatbot —', 'batimo-ai' ); ?></option>
							<?php foreach ( $channels as $ch ) : ?>
								<option value="<?php echo esc_attr( $ch['id'] ); ?>" <?php selected( $channel_id, $ch['id'] ); ?>>
									<?php echo esc_html( ! empty( $ch['channel_name'] ) ? $ch['channel_name'] : $ch['id'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<button type="button" id="batimo-refresh-channels" class="button button-small" title="<?php esc_attr_e( 'Refresh', 'batimo-ai' ); ?>">
							<span class="dashicons dashicons-update"></span>
						</button>
					</div>
				<?php endif; ?>

				<div style="margin-top: 16px;">
					<label class="batimo-toggle">
						<input type="checkbox" id="batimo-webchat-toggle" value="1" <?php checked( $webchat_on, '1' ); ?>>
						<span class="batimo-toggle-slider"></span>
						<span class="batimo-toggle-label"><?php esc_html_e( 'Show webchat widget on your site', 'batimo-ai' ); ?></span>
					</label>
				</div>
			</div>

			<!-- Section 3: MCP Tools -->
			<div class="batimo-card">
				<h2><span class="dashicons dashicons-admin-tools"></span> <?php esc_html_e( 'AI Tools', 'batimo-ai' ); ?></h2>
				<p class="batimo-description">
					<?php esc_html_e( 'These tools allow Batimo AI to read your site content and interact with your store. Disable any tool you don\'t want the AI to use.', 'batimo-ai' ); ?>
				</p>

				<?php
				// Group tools by category.
				$wp_tools  = array_filter( $all_tools, function( $t ) { return 'wordpress' === $t['category']; } );
				$woo_tools = array_filter( $all_tools, function( $t ) { return 'woocommerce' === $t['category']; } );
				?>

				<!-- WordPress tools -->
				<h3 class="batimo-tools-group-title">
					<span class="dashicons dashicons-wordpress"></span> <?php esc_html_e( 'WordPress', 'batimo-ai' ); ?>
				</h3>
				<table class="batimo-tools-table widefat striped">
					<thead>
						<tr>
							<th class="batimo-tools-th-toggle"><?php esc_html_e( 'Active', 'batimo-ai' ); ?></th>
							<th><?php esc_html_e( 'Tool', 'batimo-ai' ); ?></th>
							<th><?php esc_html_e( 'Description', 'batimo-ai' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $wp_tools as $tool ) : ?>
							<tr>
								<td class="batimo-tools-td-toggle">
									<label class="batimo-toggle batimo-toggle--small">
										<input type="checkbox" class="batimo-tool-toggle" data-tool="<?php echo esc_attr( $tool['name'] ); ?>" <?php checked( ! in_array( $tool['name'], $disabled_tools, true ) ); ?>>
										<span class="batimo-toggle-slider"></span>
									</label>
								</td>
								<td><code><?php echo esc_html( $tool['name'] ); ?></code></td>
								<td class="batimo-tools-td-desc"><?php echo esc_html( $tool['description'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ( ! empty( $woo_tools ) ) : ?>
					<!-- WooCommerce tools -->
					<h3 class="batimo-tools-group-title" style="margin-top: 24px;">
						<span class="dashicons dashicons-cart"></span> <?php esc_html_e( 'WooCommerce', 'batimo-ai' ); ?>
					</h3>
					<table class="batimo-tools-table widefat striped">
						<thead>
							<tr>
								<th class="batimo-tools-th-toggle"><?php esc_html_e( 'Active', 'batimo-ai' ); ?></th>
								<th><?php esc_html_e( 'Tool', 'batimo-ai' ); ?></th>
								<th><?php esc_html_e( 'Description', 'batimo-ai' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $woo_tools as $tool ) : ?>
								<tr>
									<td class="batimo-tools-td-toggle">
										<label class="batimo-toggle batimo-toggle--small">
											<input type="checkbox" class="batimo-tool-toggle" data-tool="<?php echo esc_attr( $tool['name'] ); ?>" <?php checked( ! in_array( $tool['name'], $disabled_tools, true ) ); ?>>
											<span class="batimo-toggle-slider"></span>
										</label>
									</td>
									<td><code><?php echo esc_html( $tool['name'] ); ?></code></td>
									<td class="batimo-tools-td-desc"><?php echo esc_html( $tool['description'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php elseif ( ! $woo_active ) : ?>
					<p class="batimo-notice-inline" style="margin-top: 16px;">
						<span class="dashicons dashicons-info-outline"></span>
						<?php esc_html_e( 'Install and activate WooCommerce to unlock e-commerce tools (products, orders, checkout).', 'batimo-ai' ); ?>
					</p>
				<?php endif; ?>

				<p class="batimo-save-row" style="margin-top: 16px;">
					<button type="button" id="batimo-save-tools-btn" class="button button-primary">
						<?php esc_html_e( 'Save Tools', 'batimo-ai' ); ?>
					</button>
					<span id="batimo-tools-saved" class="batimo-inline-saved" style="display:none;"><?php esc_html_e( 'Saved!', 'batimo-ai' ); ?></span>
				</p>
			</div>

			<!-- Save Settings Button -->
			<p class="batimo-save-row">
				<button type="button" id="batimo-save-btn" class="button button-primary button-hero">
					<?php esc_html_e( 'Save Settings', 'batimo-ai' ); ?>
				</button>
			</p>

			<?php endif; ?>

			<!-- Section: Debug Log -->
			<?php
			$debug_on = get_option( 'batimo_debug_enabled', '0' );
			?>
			<div class="batimo-card">
				<h2><?php esc_html_e( 'Debug Log', 'batimo-ai' ); ?></h2>
				<p class="batimo-description">
					<?php esc_html_e( 'Enable debug mode to track REST API requests, authentication attempts, and API calls. Useful for troubleshooting.', 'batimo-ai' ); ?>
				</p>

				<label class="batimo-toggle">
					<input type="checkbox" id="batimo-debug-toggle" value="1" <?php checked( $debug_on, '1' ); ?>>
					<span class="batimo-toggle-slider"></span>
					<span class="batimo-toggle-label"><?php esc_html_e( 'Enable debug mode', 'batimo-ai' ); ?></span>
				</label>

				<p class="batimo-save-row" style="margin-top: 12px;">
					<button type="button" id="batimo-save-debug-btn" class="button button-primary">
						<?php esc_html_e( 'Save', 'batimo-ai' ); ?>
					</button>
				</p>

				<div class="batimo-log-viewer" style="margin-top: 20px;<?php echo '1' !== $debug_on ? ' display: none;' : ''; ?>">
					<div class="batimo-log-header">
						<span class="batimo-log-size">
							<?php
							/* translators: %s: file size */
							printf( esc_html__( 'Log size: %s', 'batimo-ai' ), esc_html( Batimo_Logger::get_log_size() ) );
							?>
						</span>
						<span class="batimo-log-actions">
							<button type="button" id="batimo-refresh-log" class="button button-small"><?php esc_html_e( 'Refresh', 'batimo-ai' ); ?></button>
							<button type="button" id="batimo-download-log" class="button button-small"><?php esc_html_e( 'Download', 'batimo-ai' ); ?></button>
							<button type="button" id="batimo-clear-log" class="button button-small button-link-delete"><?php esc_html_e( 'Clear Log', 'batimo-ai' ); ?></button>
						</span>
					</div>
					<pre id="batimo-log-output" class="batimo-log-pre"><?php echo esc_html( Batimo_Logger::read_log( 300 ) ); ?></pre>
				</div>
			</div>

			</div><!-- /.batimo-main -->

			<!-- Right Sidebar -->
			<div class="batimo-sidebar">

				<!-- About Batimo -->
				<div class="batimo-sidebar-card">
					<h3><span class="dashicons dashicons-info"></span> <?php esc_html_e( 'What is Batimo?', 'batimo-ai' ); ?></h3>
					<p>
						<?php esc_html_e( 'Batimo is an AI-powered conversational platform that helps businesses automate customer support, capture leads, book appointments, and drive sales — all through intelligent chatbots.', 'batimo-ai' ); ?>
					</p>
					<p>
						<?php esc_html_e( 'Powered by Timo, your AI assistant that learns your business and engages customers 24/7 across multiple channels from a single unified inbox.', 'batimo-ai' ); ?>
					</p>
				</div>

				<!-- Create Assistant -->
				<div class="batimo-sidebar-card batimo-sidebar-card--assistant">
					<h3><span class="dashicons dashicons-superhero-alt"></span> <?php esc_html_e( 'Create Your AI Assistant', 'batimo-ai' ); ?></h3>
					<p>
						<?php esc_html_e( 'To get started, you need to create an AI assistant in your Batimo dashboard. Your assistant is the brain behind your chatbot — it learns about your business, products, and services to provide accurate, helpful responses to your customers.', 'batimo-ai' ); ?>
					</p>
					<p>
						<?php esc_html_e( 'You can customize its personality, knowledge base, and behavior to match your brand voice.', 'batimo-ai' ); ?>
					</p>
					<a href="https://console.batimo.ai/assistant" target="_blank" rel="noopener noreferrer" class="batimo-channel-connect-btn">
						<span class="dashicons dashicons-plus-alt2"></span>
						<?php esc_html_e( 'Create Assistant', 'batimo-ai' ); ?>
					</a>
				</div>

				<!-- Supported Channels -->
				<div class="batimo-sidebar-card">
					<h3><span class="dashicons dashicons-megaphone"></span> <?php esc_html_e( 'Supported Channels', 'batimo-ai' ); ?></h3>
					<ul class="batimo-channel-list">
						<li>
							<span class="batimo-channel-icon batimo-channel-icon--webchat">
								<span class="dashicons dashicons-format-chat"></span>
							</span>
							<span class="batimo-channel-name"><?php esc_html_e( 'Website Webchat', 'batimo-ai' ); ?></span>
							<a href="https://console.batimo.ai/channels" target="_blank" rel="noopener noreferrer" class="batimo-channel-btn"><?php esc_html_e( 'Connect', 'batimo-ai' ); ?></a>
						</li>
						<li>
							<span class="batimo-channel-icon batimo-channel-icon--whatsapp">
								<span class="dashicons dashicons-phone"></span>
							</span>
							<span class="batimo-channel-name"><?php esc_html_e( 'WhatsApp', 'batimo-ai' ); ?></span>
							<a href="https://console.batimo.ai/channels" target="_blank" rel="noopener noreferrer" class="batimo-channel-btn"><?php esc_html_e( 'Connect', 'batimo-ai' ); ?></a>
						</li>
						<li>
							<span class="batimo-channel-icon batimo-channel-icon--instagram">
								<span class="dashicons dashicons-instagram"></span>
							</span>
							<span class="batimo-channel-name"><?php esc_html_e( 'Instagram', 'batimo-ai' ); ?></span>
							<a href="https://console.batimo.ai/channels" target="_blank" rel="noopener noreferrer" class="batimo-channel-btn"><?php esc_html_e( 'Connect', 'batimo-ai' ); ?></a>
						</li>
						<li>
							<span class="batimo-channel-icon batimo-channel-icon--more">
								<span class="dashicons dashicons-plus-alt"></span>
							</span>
							<span class="batimo-channel-name"><?php esc_html_e( 'More coming soon', 'batimo-ai' ); ?></span>
							<span class="batimo-channel-badge batimo-channel-badge--soon"><?php esc_html_e( 'Soon', 'batimo-ai' ); ?></span>
						</li>
					</ul>
					<a href="https://console.batimo.ai/channels" target="_blank" rel="noopener noreferrer" class="batimo-channel-connect-btn">
						<span class="dashicons dashicons-plus-alt2"></span>
						<?php esc_html_e( 'Connect Channel', 'batimo-ai' ); ?>
					</a>
				</div>

				<!-- Quick Links -->
				<div class="batimo-sidebar-card">
					<h3><span class="dashicons dashicons-admin-links"></span> <?php esc_html_e( 'Quick Links', 'batimo-ai' ); ?></h3>
					<ul class="batimo-quick-links">
						<li>
							<a href="https://console.batimo.ai" target="_blank" rel="noopener noreferrer">
								<span class="dashicons dashicons-dashboard"></span>
								<?php esc_html_e( 'Batimo Dashboard', 'batimo-ai' ); ?>
							</a>
						</li>
						<li>
							<a href="https://batimo.ai" target="_blank" rel="noopener noreferrer">
								<span class="dashicons dashicons-admin-site-alt3"></span>
								<?php esc_html_e( 'Batimo Website', 'batimo-ai' ); ?>
							</a>
						</li>
						<li>
							<a href="https://console.batimo.ai/sign-up" target="_blank" rel="noopener noreferrer">
								<span class="dashicons dashicons-admin-users"></span>
								<?php esc_html_e( 'Create Free Account', 'batimo-ai' ); ?>
							</a>
						</li>
						<li>
							<a href="https://batimo.ai/pricing" target="_blank" rel="noopener noreferrer">
								<span class="dashicons dashicons-tag"></span>
								<?php esc_html_e( 'Pricing Plans', 'batimo-ai' ); ?>
							</a>
						</li>
						<li>
							<a href="https://batimo.ai/learn" target="_blank" rel="noopener noreferrer">
								<span class="dashicons dashicons-book"></span>
								<?php esc_html_e( 'Resources & Blog', 'batimo-ai' ); ?>
							</a>
						</li>
					</ul>
				</div>

				<!-- Need Help -->
				<div class="batimo-sidebar-card batimo-sidebar-card--help">
					<h3><span class="dashicons dashicons-sos"></span> <?php esc_html_e( 'Need Help?', 'batimo-ai' ); ?></h3>
					<p>
						<?php esc_html_e( 'Not sure where to start? Book a free consultation with our experts to discover how AI chatbots can transform your business.', 'batimo-ai' ); ?>
					</p>
					<a href="https://batimo.ai/contact" target="_blank" rel="noopener noreferrer" class="batimo-help-btn">
						<span class="dashicons dashicons-email"></span>
						<?php esc_html_e( 'Contact Us', 'batimo-ai' ); ?>
					</a>
				</div>

			</div><!-- /.batimo-sidebar -->
			</div><!-- /.batimo-layout -->

		</div>
		<?php
	}

	/**
	 * AJAX: Connect to Batimo.
	 */
	public function ajax_connect() {
		check_ajax_referer( 'batimo_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'batimo-ai' ) ), 403 );
		}

		if ( empty( $_POST['token'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a connection token.', 'batimo-ai' ) ) );
		}

		$token = sanitize_text_field( wp_unslash( $_POST['token'] ) );

		$result = Batimo_Connection::connect( $token );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Connected to Batimo successfully!', 'batimo-ai' ) ) );
	}

	/**
	 * AJAX: Disconnect from Batimo.
	 */
	public function ajax_disconnect() {
		check_ajax_referer( 'batimo_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'batimo-ai' ) ), 403 );
		}

		Batimo_Connection::disconnect();

		wp_send_json_success( array( 'message' => __( 'Disconnected from Batimo.', 'batimo-ai' ) ) );
	}

	/**
	 * AJAX: Save settings (channel, webchat, MCP).
	 */
	public function ajax_save_settings() {
		check_ajax_referer( 'batimo_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'batimo-ai' ) ), 403 );
		}

		// Channel.
		if ( isset( $_POST['channel_id'] ) ) {
			$channel_id = sanitize_text_field( wp_unslash( $_POST['channel_id'] ) );
			update_option( 'batimo_selected_channel', $channel_id );

			// Clear cached webchat script when channel changes.
			delete_transient( 'batimo_webchat_script' );
			// Clear all webchat script transients.
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
					$wpdb->esc_like( '_transient_batimo_webchat_script_' ) . '%'
				)
			);
		}

		// Webchat toggle.
		if ( isset( $_POST['webchat_enabled'] ) ) {
			$webchat = sanitize_text_field( wp_unslash( $_POST['webchat_enabled'] ) );
			update_option( 'batimo_webchat_enabled', '1' === $webchat ? '1' : '0' );
		}

		// Debug toggle.
		if ( isset( $_POST['debug_enabled'] ) ) {
			$debug = sanitize_text_field( wp_unslash( $_POST['debug_enabled'] ) );
			$new_val = '1' === $debug ? '1' : '0';
			$old_val = get_option( 'batimo_debug_enabled', '0' );
			update_option( 'batimo_debug_enabled', $new_val );
			if ( $old_val !== $new_val ) {
				Batimo_Logger::info( 'ADMIN', 'Debug mode ' . ( '1' === $new_val ? 'enabled' : 'disabled' ) );
			}
		}

		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'batimo-ai' ) ) );
	}

	/**
	 * AJAX: Save tool enable/disable settings.
	 */
	public function ajax_save_tools() {
		check_ajax_referer( 'batimo_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'batimo-ai' ) ), 403 );
		}

		// disabled_tools comes as a JSON string from JS.
		$raw = isset( $_POST['disabled_tools'] ) ? sanitize_text_field( wp_unslash( $_POST['disabled_tools'] ) ) : '[]';
		$disabled = json_decode( $raw, true );

		if ( ! is_array( $disabled ) ) {
			$disabled = array();
		}

		// Sanitize each tool name.
		$disabled = array_values( array_map( 'sanitize_key', $disabled ) );

		update_option( 'batimo_disabled_tools', $disabled );

		Batimo_Logger::info( 'ADMIN', 'Tools updated', array( 'disabled' => $disabled ) );

		wp_send_json_success( array( 'message' => __( 'Tools saved.', 'batimo-ai' ) ) );
	}

	/**
	 * AJAX: Refresh channel list.
	 */
	public function ajax_refresh_channels() {
		check_ajax_referer( 'batimo_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'batimo-ai' ) ), 403 );
		}

		// Clear cache.
		delete_transient( 'batimo_channel_list' );

		$channel_data = Batimo_Api::get_channels();

		if ( is_wp_error( $channel_data ) ) {
			wp_send_json_error( array( 'message' => $channel_data->get_error_message() ) );
		}

		$channels = array();
		if ( is_array( $channel_data ) ) {
			$extracted = self::extract_webchat_channels( $channel_data );
			foreach ( $extracted as $ch ) {
				$channels[] = array(
					'id'   => sanitize_text_field( $ch['id'] ),
					'name' => sanitize_text_field( ! empty( $ch['channel_name'] ) ? $ch['channel_name'] : $ch['id'] ),
				);
			}
		}

		wp_send_json_success( array( 'channels' => $channels ) );
	}

	/**
	 * AJAX: Clear debug log.
	 */
	public function ajax_clear_log() {
		check_ajax_referer( 'batimo_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'batimo-ai' ) ), 403 );
		}

		Batimo_Logger::clear_log();
		Batimo_Logger::info( 'ADMIN', 'Debug log cleared' );

		wp_send_json_success( array( 'message' => __( 'Log cleared.', 'batimo-ai' ) ) );
	}

	/**
	 * AJAX: Refresh (read) debug log.
	 */
	public function ajax_refresh_log() {
		check_ajax_referer( 'batimo_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'batimo-ai' ) ), 403 );
		}

		wp_send_json_success( array(
			'log'  => Batimo_Logger::read_log( 300 ),
			'size' => Batimo_Logger::get_log_size(),
		) );
	}

	/**
	 * AJAX: Download debug log file.
	 */
	public function ajax_download_log() {
		check_ajax_referer( 'batimo_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'batimo-ai' ), 403 );
		}

		$file = Batimo_Logger::get_log_file();

		if ( ! file_exists( $file ) || 0 === filesize( $file ) ) {
			wp_die( esc_html__( 'No log file available.', 'batimo-ai' ) );
		}

		header( 'Content-Type: text/plain' );
		header( 'Content-Disposition: attachment; filename="batimo-debug-' . gmdate( 'Y-m-d-His' ) . '.log"' );
		header( 'Content-Length: ' . filesize( $file ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $file );
		exit;
	}

	/**
	 * Extract webchat channels from the API response.
	 *
	 * Expected format:
	 * { "data": [ { "type": "webchat", "channels": [ { "id": "...", "channel_name": "..." } ] } ] }
	 *
	 * @param array $response The raw API response body.
	 * @return array Flat list of webchat channel arrays.
	 */
	private static function extract_webchat_channels( $response ) {
		$channels = array();

		$groups = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();

		foreach ( $groups as $group ) {
			if ( ! isset( $group['type'] ) || 'webchat' !== $group['type'] ) {
				continue;
			}
			if ( ! isset( $group['channels'] ) || ! is_array( $group['channels'] ) ) {
				continue;
			}
			foreach ( $group['channels'] as $ch ) {
				if ( isset( $ch['id'] ) ) {
					$channels[] = $ch;
				}
			}
		}

		return $channels;
	}
}
