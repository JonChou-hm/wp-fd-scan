<?php
/**
 * Main plugin class: settings page, storefront widget injection and privacy hooks.
 *
 * @package EzyshopAI_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * EzyshopAI Connector plugin controller.
 */
class EzyshopAI_Connector_Plugin {

	/** Required capability for every write operation. */
	const CAP = 'manage_options';

	/** Settings page slug. */
	const MENU_SLUG = 'ezyshopai-connector';

	/** Widget script handle. */
	const WIDGET_HANDLE = 'ezyshopai-widget';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_post_ezyshopai_connector_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_ezyshopai_connector_connect', array( $this, 'handle_connect' ) );
		add_action( 'admin_post_ezyshopai_connector_disconnect', array( $this, 'handle_disconnect' ) );

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_widget' ) );
		add_filter( 'script_loader_tag', array( $this, 'filter_async_script' ), 10, 3 );

		add_action( 'admin_init', array( $this, 'add_privacy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'api_base'        => EZYSHOPAI_CONNECTOR_DEFAULT_API,
			'connector_token' => '',
			'store_id'        => '',
			'store_name'      => '',
			'shop_domain'     => '',
			'platform'        => 'woocommerce',
			'account_email'   => '',
		);
	}

	/**
	 * Seed defaults on activation (never wipes an existing connection).
	 *
	 * @return void
	 */
	public static function on_activate() {
		$existing = get_option( EZYSHOPAI_CONNECTOR_OPTION );
		if ( ! is_array( $existing ) ) {
			add_option( EZYSHOPAI_CONNECTOR_OPTION, self::defaults() );
		} else {
			update_option( EZYSHOPAI_CONNECTOR_OPTION, array_merge( self::defaults(), $existing ) );
		}
	}

	/**
	 * Current settings merged over defaults.
	 *
	 * @return array
	 */
	private function get_settings() {
		$saved = get_option( EZYSHOPAI_CONNECTOR_OPTION );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Persist settings.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private function update_settings( $settings ) {
		update_option( EZYSHOPAI_CONNECTOR_OPTION, array_merge( self::defaults(), $settings ) );
	}

	/**
	 * Normalise + validate the EzyshopAI base URL.
	 *
	 * @param string $base Raw value.
	 * @return string '' when invalid.
	 */
	private function validate_api_base( $base ) {
		$base = trim( (string) $base );
		if ( '' === $base ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $base ) ) {
			$base = 'https://' . $base;
		}
		$clean = esc_url_raw( $base, array( 'http', 'https' ) );
		return $clean ? rtrim( $clean, '/' ) : '';
	}

	/**
	 * Effective API base.
	 *
	 * @return string
	 */
	private function api_base() {
		$s    = $this->get_settings();
		$base = $this->validate_api_base( $s['api_base'] );
		return '' !== $base ? $base : EZYSHOPAI_CONNECTOR_DEFAULT_API;
	}

	/**
	 * The public site identifier (bare host).
	 *
	 * @return string
	 */
	private function current_site_id() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! $host ) {
			return '';
		}
		return strtolower( preg_replace( '/^www\./', '', $host ) );
	}

	/**
	 * Platform value sent to EzyshopAI. One package serves plain WordPress and WooCommerce.
	 *
	 * @return string
	 */
	private function detect_platform() {
		return 'woocommerce';
	}

	/**
	 * Register the settings page under Settings.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'EzyshopAI Connector', 'ezyshopai-connector' ),
			__( 'EzyshopAI Connector', 'ezyshopai-connector' ),
			self::CAP,
			self::MENU_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Enqueue the admin stylesheet only on this plugin's page (no inline styles).
	 *
	 * @param string $hook Current admin page.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'settings_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'ezyshopai-connector-admin',
			EZYSHOPAI_CONNECTOR_URL . 'assets/css/admin.css',
			array(),
			EZYSHOPAI_CONNECTOR_VERSION
		);
	}

	/**
	 * Inject the storefront chat widget through wp_enqueue_script.
	 *
	 * The widget only loads when the store is connected. Its visual configuration
	 * (logo, welcome text, colours, Telegram bindings) is fetched at runtime by the
	 * EzyshopAI widget script from the official config API — nothing is hard-coded here.
	 *
	 * @return void
	 */
	public function enqueue_widget() {
		if ( is_admin() ) {
			return;
		}

		$s = $this->get_settings();
		if ( empty( $s['connector_token'] ) ) {
			return;
		}

		$site_id = $this->current_site_id();
		if ( '' === $site_id ) {
			return;
		}

		$api = $this->api_base();
		$src = add_query_arg(
			array(
				'siteId'     => $site_id,
				'backendUrl' => $api,
			),
			$api . '/widget.js'
		);

		wp_enqueue_script( self::WIDGET_HANDLE, $src, array(), EZYSHOPAI_CONNECTOR_VERSION, true );
	}

	/**
	 * Add the async attribute to the widget script tag.
	 *
	 * @param string $tag    Script tag.
	 * @param string $handle Script handle.
	 * @param string $src    Script source.
	 * @return string
	 */
	public function filter_async_script( $tag, $handle, $src ) {
		if ( self::WIDGET_HANDLE !== $handle ) {
			return $tag;
		}
		if ( false === strpos( $tag, ' async' ) ) {
			$tag = str_replace( '<script ', '<script async ', $tag );
		}
		return $tag;
	}

	/**
	 * Notice transient key for the current user.
	 *
	 * @return string
	 */
	private function notice_key() {
		return 'ezyshopai_connector_notice_' . get_current_user_id();
	}

	/**
	 * Store a one-shot admin notice.
	 *
	 * @param string $type    success|error.
	 * @param string $message Message.
	 * @return void
	 */
	private function set_notice( $type, $message ) {
		set_transient( $this->notice_key(), array( 'type' => $type, 'message' => $message ), 60 );
	}

	/**
	 * Read + clear the one-shot admin notice.
	 *
	 * @return array|null
	 */
	private function take_notice() {
		$key    = $this->notice_key();
		$notice = get_transient( $key );
		if ( $notice ) {
			delete_transient( $key );
			return $notice;
		}
		return null;
	}

	/**
	 * Redirect back to the settings page.
	 *
	 * @return void
	 */
	private function redirect_back() {
		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	/**
	 * Translate an API error into a merchant-friendly message.
	 *
	 * @param array $result API result.
	 * @return string
	 */
	private function error_text( $result ) {
		$code = isset( $result['code'] ) ? $result['code'] : '';
		$map  = array(
			'CONNECTOR_CODE_INVALID'         => __( 'That connection code is not valid. Please double-check it and try again.', 'ezyshopai-connector' ),
			'CONNECTOR_CODE_EXPIRED'         => __( 'That connection code has expired. Please generate a new one in your EzyshopAI account.', 'ezyshopai-connector' ),
			'CONNECTOR_CODE_USED'            => __( 'That connection code has already been used. Please generate a new one.', 'ezyshopai-connector' ),
			'STORE_ALREADY_BOUND'            => __( 'This store has already been bound to another account.', 'ezyshopai-connector' ),
			'STORE_LIMIT_REACHED'            => __( 'Store limit reached. Please upgrade your plan.', 'ezyshopai-connector' ),
			'REFUND_UNBIND_LOCKED'           => __( 'Your account has a refund on record. Self-service unbinding is permanently locked. Please contact support.', 'ezyshopai-connector' ),
			'UNBIND_NOT_PAID'                => __( 'You need a paid subscription before unbinding this store.', 'ezyshopai-connector' ),
			'UNBIND_WINDOW_NOT_MET'          => __( 'Store unbinding is available 30 days after your first successful payment.', 'ezyshopai-connector' ),
			'CONNECTOR_PLATFORM_UNSUPPORTED' => __( 'This platform is not supported by the connector.', 'ezyshopai-connector' ),
			'CONNECTOR_SHOP_DOMAIN_REQUIRED' => __( 'This site has no resolvable domain. Please configure the WordPress site URL first.', 'ezyshopai-connector' ),
		);
		if ( isset( $map[ $code ] ) ) {
			return $map[ $code ];
		}
		return ( isset( $result['message'] ) && '' !== $result['message'] ) ? $result['message'] : __( 'The EzyshopAI request failed. Please try again.', 'ezyshopai-connector' );
	}

	/**
	 * Handle the settings form.
	 *
	 * @return void
	 */
	public function handle_save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ezyshopai-connector' ) );
		}
		check_admin_referer( 'ezyshopai_connector_save' );

		$raw     = isset( $_POST['api_base'] ) ? sanitize_text_field( wp_unslash( $_POST['api_base'] ) ) : '';
		$valid   = $this->validate_api_base( $raw );
		$s       = $this->get_settings();
		$s['api_base'] = '' !== $valid ? $valid : EZYSHOPAI_CONNECTOR_DEFAULT_API;
		$this->update_settings( $s );

		$this->set_notice( 'success', __( 'Settings saved.', 'ezyshopai-connector' ) );
		$this->redirect_back();
	}

	/**
	 * Handle the connect form (redeem a one-time connection code).
	 *
	 * @return void
	 */
	public function handle_connect() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ezyshopai-connector' ) );
		}
		check_admin_referer( 'ezyshopai_connector_connect' );

		$raw  = isset( $_POST['connection_code'] ) ? sanitize_text_field( wp_unslash( $_POST['connection_code'] ) ) : '';
		$code = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $raw ) );
		if ( '' === $code ) {
			$this->set_notice( 'error', __( 'Please enter a connection code.', 'ezyshopai-connector' ) );
			$this->redirect_back();
		}

		$domain     = $this->current_site_id();
		$store_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		if ( '' === $store_name ) {
			$store_name = $domain;
		}

		$result = EzyshopAI_Connector_API::redeem(
			$this->api_base(),
			$code,
			$this->detect_platform(),
			$domain,
			$store_name
		);

		if ( ! empty( $result['ok'] ) ) {
			$d = isset( $result['data'] ) ? $result['data'] : array();
			$s = $this->get_settings();

			$s['connector_token'] = isset( $d['token'] ) ? sanitize_text_field( $d['token'] ) : '';
			$s['store_id']        = isset( $d['store']['id'] ) ? sanitize_text_field( $d['store']['id'] ) : '';
			$s['store_name']      = isset( $d['store']['store_name'] ) ? sanitize_text_field( $d['store']['store_name'] ) : $store_name;
			$s['shop_domain']     = isset( $d['store']['shop_domain'] ) ? sanitize_text_field( $d['store']['shop_domain'] ) : $domain;
			$s['platform']        = isset( $d['store']['platform'] ) ? sanitize_text_field( $d['store']['platform'] ) : $this->detect_platform();
			$s['account_email']   = isset( $d['account']['email'] ) ? sanitize_text_field( $d['account']['email'] ) : '';
			$this->update_settings( $s );

			$this->set_notice(
				'success',
				sprintf(
					/* translators: %s: store name */
					__( 'Connected to EzyshopAI store "%s". The chat widget is now active on your storefront.', 'ezyshopai-connector' ),
					$s['store_name']
				)
			);
		} else {
			$this->set_notice( 'error', $this->error_text( $result ) );
		}

		$this->redirect_back();
	}

	/**
	 * Handle the disconnect form (delegates to the existing EzyshopAI unbind rules).
	 *
	 * @return void
	 */
	public function handle_disconnect() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ezyshopai-connector' ) );
		}
		check_admin_referer( 'ezyshopai_connector_disconnect' );

		$s = $this->get_settings();
		if ( empty( $s['connector_token'] ) ) {
			$this->set_notice( 'error', __( 'This store is not connected.', 'ezyshopai-connector' ) );
			$this->redirect_back();
		}

		$result = EzyshopAI_Connector_API::unbind( $this->api_base(), $s['connector_token'], 'plugin_disconnect' );

		if ( ! empty( $result['ok'] ) ) {
			$s['connector_token'] = '';
			$s['store_id']        = '';
			$s['store_name']      = '';
			$s['shop_domain']     = '';
			$s['account_email']   = '';
			$this->update_settings( $s );
			$this->set_notice( 'success', __( 'Disconnected from EzyshopAI.', 'ezyshopai-connector' ) );
		} else {
			$this->set_notice( 'error', $this->error_text( $result ) );
		}

		$this->redirect_back();
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$s         = $this->get_settings();
		$connected = ! empty( $s['connector_token'] );
		$notice    = $this->take_notice();
		?>
		<div class="wrap ezyshopai-connector-wrap">
			<h1><?php echo esc_html__( 'EzyshopAI Connector', 'ezyshopai-connector' ); ?></h1>
			<p class="ezyshopai-connector-lead">
				<?php echo esc_html__( 'Connect this store to EzyshopAI so the AI customer-service widget appears on your storefront. This connector is free: it never locks features, never runs a trial timer and never checks a license. Plans, quotas and AI usage are managed inside your EzyshopAI account.', 'ezyshopai-connector' ); ?>
			</p>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( 'error' === $notice['type'] ? 'error' : 'success' ); ?> is-dismissible">
					<p><?php echo esc_html( $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Connection status', 'ezyshopai-connector' ); ?></h2>
			<table class="widefat striped ezyshopai-connector-status">
				<tbody>
					<tr>
						<th><?php esc_html_e( 'Status', 'ezyshopai-connector' ); ?></th>
						<td>
							<?php if ( $connected ) : ?>
								<span class="ezyshopai-status-dot ok"></span><?php esc_html_e( 'Connected', 'ezyshopai-connector' ); ?>
							<?php else : ?>
								<span class="ezyshopai-status-dot off"></span><?php esc_html_e( 'Not connected', 'ezyshopai-connector' ); ?>
							<?php endif; ?>
						</td>
					</tr>
					<?php if ( $connected ) : ?>
						<tr><th><?php esc_html_e( 'Store name', 'ezyshopai-connector' ); ?></th><td><?php echo esc_html( $s['store_name'] ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Shop domain', 'ezyshopai-connector' ); ?></th><td><?php echo esc_html( $s['shop_domain'] ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Platform', 'ezyshopai-connector' ); ?></th><td><?php echo esc_html( $s['platform'] ); ?></td></tr>
						<?php if ( ! empty( $s['account_email'] ) ) : ?>
							<tr><th><?php esc_html_e( 'EzyshopAI account', 'ezyshopai-connector' ); ?></th><td><?php echo esc_html( $s['account_email'] ); ?></td></tr>
						<?php endif; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Connect', 'ezyshopai-connector' ); ?></h2>
			<p><?php echo esc_html__( 'Generate a one-time connection code on the "Bind Store" page of your EzyshopAI account, then paste it below.', 'ezyshopai-connector' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'ezyshopai_connector_connect' ); ?>
				<input type="hidden" name="action" value="ezyshopai_connector_connect" />
				<input type="text" name="connection_code" class="regular-text code" autocomplete="off" spellcheck="false" placeholder="ABCDE-FGHJK" />
				<p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Connect', 'ezyshopai-connector' ); ?></button></p>
			</form>

			<?php if ( $connected ) : ?>
				<h2><?php esc_html_e( 'Disconnect', 'ezyshopai-connector' ); ?></h2>
				<p><?php echo esc_html__( 'Disconnecting removes this store from your EzyshopAI account. Your EzyshopAI account rules (paid plan / 30-day window / refund lock) apply.', 'ezyshopai-connector' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'ezyshopai_connector_disconnect' ); ?>
					<input type="hidden" name="action" value="ezyshopai_connector_disconnect" />
					<p class="submit"><button type="submit" class="button"><?php esc_html_e( 'Disconnect', 'ezyshopai-connector' ); ?></button></p>
				</form>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Settings', 'ezyshopai-connector' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'ezyshopai_connector_save' ); ?>
				<input type="hidden" name="action" value="ezyshopai_connector_save" />
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="ezyshopai-api-base"><?php esc_html_e( 'EzyshopAI service URL', 'ezyshopai-connector' ); ?></label></th>
							<td>
								<input type="url" id="ezyshopai-api-base" name="api_base" class="regular-text code" value="<?php echo esc_attr( $s['api_base'] ); ?>" />
								<p class="description"><?php echo esc_html__( 'Default: https://ezyshopai.com — change only for a self-hosted or staging EzyshopAI instance.', 'ezyshopai-connector' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
				<p class="submit"><button type="submit" class="button"><?php esc_html_e( 'Save settings', 'ezyshopai-connector' ); ?></button></p>
			</form>

			<p class="ezyshopai-connector-footer">
				<a href="<?php echo esc_url( EZYSHOPAI_CONNECTOR_ACCOUNT_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Manage your EzyshopAI account & plan', 'ezyshopai-connector' ); ?></a>
				&nbsp;·&nbsp;
				<a href="<?php echo esc_url( EZYSHOPAI_CONNECTOR_PRIVACY_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'EzyshopAI privacy policy', 'ezyshopai-connector' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Add suggested privacy-policy text linking to the EzyshopAI privacy policy.
	 *
	 * @return void
	 */
	public function add_privacy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$intro = __( 'EzyshopAI Connector links this store to EzyshopAI so the AI customer-service chat widget can run on the storefront. When you connect the store, the plugin sends your store domain, store name and the one-time connection code you generated to EzyshopAI. Once connected, the storefront widget loads from EzyshopAI and visitors may interact with the chat service.', 'ezyshopai-connector' );

		$policy = '<p>' . esc_html( $intro ) . '</p>';
		$policy .= '<p>' . sprintf(
			/* translators: %s: privacy policy URL */
			esc_html__( 'See the EzyshopAI privacy policy for details: %s', 'ezyshopai-connector' ),
			'<a href="' . esc_url( EZYSHOPAI_CONNECTOR_PRIVACY_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( EZYSHOPAI_CONNECTOR_PRIVACY_URL ) . '</a>'
		) . '</p>';

		wp_add_privacy_policy_content( __( 'EzyshopAI Connector', 'ezyshopai-connector' ), $policy );
	}

	/**
	 * Register the personal-data exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['ezyshopai-connector'] = array(
			'exporter_friendly_name' => __( 'EzyshopAI Connector', 'ezyshopai-connector' ),
			'callback'               => array( $this, 'export_personal_data' ),
		);
		return $exporters;
	}

	/**
	 * Export the connector's non-secret connection metadata.
	 *
	 * @param string $email_address Email.
	 * @param int    $page          Page.
	 * @return array
	 */
	public function export_personal_data( $email_address, $page = 1 ) {
		$s    = $this->get_settings();
		$data = array();

		if ( ! empty( $s['shop_domain'] ) ) {
			$data[] = array(
				'group_id'    => 'ezyshopai-connector',
				'group_label' => __( 'EzyshopAI Connector', 'ezyshopai-connector' ),
				'item_id'     => 'ezyshopai-connector',
				'data'        => array(
					array(
						'name'  => __( 'Connected store domain', 'ezyshopai-connector' ),
						'value' => $s['shop_domain'],
					),
					array(
						'name'  => __( 'Connected store name', 'ezyshopai-connector' ),
						'value' => $s['store_name'],
					),
					array(
						'name'  => __( 'Platform', 'ezyshopai-connector' ),
						'value' => $s['platform'],
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Register the personal-data eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['ezyshopai-connector'] = array(
			'eraser_friendly_name' => __( 'EzyshopAI Connector', 'ezyshopai-connector' ),
			'callback'             => array( $this, 'erase_personal_data' ),
		);
		return $erasers;
	}

	/**
	 * Erase the locally stored connection settings.
	 *
	 * @param string $email_address Email.
	 * @param int    $page          Page.
	 * @return array
	 */
	public function erase_personal_data( $email_address, $page = 1 ) {
		$s        = $this->get_settings();
		$removed  = 0;
		if ( ! empty( $s['connector_token'] ) || ! empty( $s['shop_domain'] ) ) {
			delete_option( EZYSHOPAI_CONNECTOR_OPTION );
			$removed = 1;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}