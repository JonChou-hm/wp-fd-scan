<?php
/**
 * Core runtime admin status page.
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MyObserver_Network_Runtime_Admin {
	/**
	 * Upgrade/learn-more URL.
	 */
	private const MYOBSERVER_UPGRADE_URL = 'https://myobserver.io/#roadmap';

	/**
	 * Admin settings asset handle.
	 */
	private const SETTINGS_SCRIPT_HANDLE = 'myobserver-network-runtime-admin';

	/**
	 * Singleton instance.
	 *
	 * @var MyObserver_Network_Runtime_Admin|null
	 */
	private static $instance = null;

	/**
	 * Registered page hook.
	 *
	 * @var string
	 */
	private $page_hook = '';

	/**
	 * Registered parent settings page hook.
	 *
	 * @var string
	 */
	private $parent_page_hook = '';

	/**
	 * Registered settings page hook.
	 *
	 * @var string
	 */
	private $settings_page_hook = '';

	/**
	 * Get singleton instance.
	 *
	 * @return MyObserver_Network_Runtime_Admin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_menu', array( $this, 'register_menu' ), 98 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_ajax_myobserver_network_runtime_list_openai_models', array( $this, 'ajax_list_openai_models' ) );
		add_action( 'wp_ajax_myobserver_network_runtime_list_claude_models', array( $this, 'ajax_list_claude_models' ) );
	}

	/**
	 * Register local settings used when shared settings owner is unavailable.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			MyObserver_Network_Identifiers::settings_group(),
			MyObserver_Network_Identifiers::option_name( 'embeddings_provider' ),
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_provider' ),
				'default'           => 'openai',
			)
		);

		register_setting(
			MyObserver_Network_Identifiers::settings_group(),
			MyObserver_Network_Identifiers::option_name( 'chat_provider' ),
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_provider' ),
				'default'           => 'openai',
			)
		);

		register_setting(
			MyObserver_Network_Identifiers::settings_group(),
			MyObserver_Network_Identifiers::option_name( 'openai_api_key' ),
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			MyObserver_Network_Identifiers::settings_group(),
			MyObserver_Network_Identifiers::option_name( 'claude_api_key' ),
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			MyObserver_Network_Identifiers::settings_group(),
			MyObserver_Network_Identifiers::option_name( 'claude_embeddings_url' ),
			array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
				'default'           => 'https://api.anthropic.com/v1/embeddings',
			)
		);

		register_setting(
			MyObserver_Network_Identifiers::settings_group(),
			MyObserver_Network_Identifiers::option_name( 'llm_chat_model' ),
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => 'gpt-4o-mini',
			)
		);

		register_setting(
			MyObserver_Network_Identifiers::settings_group(),
			MyObserver_Network_Identifiers::option_name( 'openai_embedding_model' ),
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => 'text-embedding-3-small',
			)
		);

		register_setting(
			MyObserver_Network_Identifiers::settings_group(),
			MyObserver_Network_Identifiers::option_name( 'claude_chat_model' ),
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => 'claude-3-5-sonnet-latest',
			)
		);

		register_setting(
			MyObserver_Network_Identifiers::settings_group(),
			MyObserver_Network_Identifiers::option_name( 'claude_embedding_model' ),
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => 'claude-3-5-haiku-latest',
			)
		);
	}

	/**
	 * Sanitize provider name.
	 *
	 * @param mixed $value Raw provider value.
	 * @return string
	 */
	public function sanitize_provider( $value ) {
		$provider = sanitize_key( (string) $value );
		if ( ! in_array( $provider, array( 'openai', 'claude' ), true ) ) {
			return 'openai';
		}
		return $provider;
	}

	/**
	 * Register runtime status menu.
	 *
	 * @return void
	 */
	public function register_menu() {
		// When companion UI is active, let it own the Network admin experience.
		if ( class_exists( 'MONC_Admin' ) ) {
			return;
		}

		$parent_slug = $this->resolve_shared_parent_slug();
		$created_parent = false;
		if ( '' === $parent_slug ) {
			$this->parent_page_hook = (string) add_menu_page(
				__( 'My Observer', 'myobserver-runtime-network-monitor' ),
				__( 'My Observer', 'myobserver-runtime-network-monitor' ),
				'manage_options',
				'myobserver',
				array( $this, 'render_settings_page' ),
				'dashicons-shield-alt',
				58
			);
			$parent_slug = 'myobserver';
			$created_parent = true;
		}

		// When this plugin creates the parent, define the first submenu label explicitly.
		if ( $created_parent ) {
			$this->settings_page_hook = (string) add_submenu_page(
				$parent_slug,
				__( 'My Observer Settings', 'myobserver-runtime-network-monitor' ),
				__( 'Settings', 'myobserver-runtime-network-monitor' ),
				'manage_options',
				'myobserver',
				array( $this, 'render_settings_page' )
			);
		}

		$this->page_hook = (string) add_submenu_page(
			$parent_slug,
			__( 'MyObserver Network Runtime', 'myobserver-runtime-network-monitor' ),
			__( 'My Observer Runtime Network Monitor', 'myobserver-runtime-network-monitor' ),
			'manage_options',
			'myobserver-network-runtime',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin assets for the settings screen.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		$allowed_hooks = array_filter(
			array(
				(string) $this->parent_page_hook,
				(string) $this->settings_page_hook,
			)
		);

		if ( empty( $allowed_hooks ) || ! in_array( (string) $hook_suffix, $allowed_hooks, true ) ) {
			return;
		}

		$script_path = MYOBSERVER_NETWORK_PLUGIN_PATH . 'assets/js/mon-runtime-settings.js';
		if ( ! file_exists( $script_path ) ) {
			return;
		}

		wp_register_script(
			self::SETTINGS_SCRIPT_HANDLE,
			MYOBSERVER_NETWORK_PLUGIN_URL . 'assets/js/mon-runtime-settings.js',
			array(),
			(string) filemtime( $script_path ),
			true
		);

		wp_localize_script(
			self::SETTINGS_SCRIPT_HANDLE,
			'myobserverNetworkRuntimeAdmin',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'openAiAction' => 'myobserver_network_runtime_list_openai_models',
				'openAiNonce'  => wp_create_nonce( 'myobserver_network_runtime_list_openai_models' ),
				'claudeAction' => 'myobserver_network_runtime_list_claude_models',
				'claudeNonce'  => wp_create_nonce( 'myobserver_network_runtime_list_claude_models' ),
			)
		);

		wp_enqueue_script( self::SETTINGS_SCRIPT_HANDLE );
	}

	/**
	 * Resolve shared parent slug when a MyObserver suite parent exists.
	 *
	 * @return string
	 */
	private function resolve_shared_parent_slug() {
		$candidates = apply_filters(
			'myobserver_network_shared_parent_slugs',
			array(
				'myobserver',
				'rag-bot-settings',
				'myobserver-runtime-errors',
			)
		);

		if ( ! is_array( $candidates ) ) {
			return '';
		}

		global $menu;
		$existing = array();
		if ( is_array( $menu ) ) {
			foreach ( $menu as $item ) {
				if ( isset( $item[2] ) ) {
					$existing[] = (string) $item[2];
				}
			}
		}

		foreach ( $candidates as $slug ) {
			$slug = sanitize_key( (string) $slug );
			if ( '' !== $slug && in_array( $slug, $existing, true ) ) {
				return $slug;
			}
		}

		return '';
	}

	/**
	 * Render status page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( is_admin() ) {
			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
		}

		$limit_param       = isset( $_GET['myobserver_network_runtime_limit'] ) ? absint( $_GET['myobserver_network_runtime_limit'] ) : 20; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$source_param      = isset( $_GET['myobserver_network_source'] ) ? sanitize_key( (string) $_GET['myobserver_network_source'] ) : 'live'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$source_param      = in_array( $source_param, array( 'live', 'vektor' ), true ) ? $source_param : 'live';
		$runtime_log_limit = max( 5, min( $limit_param, 100 ) );
		$queue_count       = class_exists( 'MyObserver_Network_Queue' ) ? MyObserver_Network_Queue::count() : 0;
		$archive_path      = class_exists( 'MyObserver_Network_Queue' ) ? MyObserver_Network_Queue::archive_file() : '';
		$archive_bytes     = ( '' !== $archive_path && file_exists( $archive_path ) ) ? filesize( $archive_path ) : 0;
		$archive_size_text = size_format( (float) $archive_bytes, 2 );
		$recent_rows       = array();
		$recent_source     = 'archive';
		if ( 'vektor' === $source_param && class_exists( 'MyObserver_Network_Vektor' ) ) {
			$recent_rows   = MyObserver_Network_Vektor::recent_logs( $runtime_log_limit );
			$recent_source = 'vektor';
		}
		if ( empty( $recent_rows ) && class_exists( 'MyObserver_Network_Queue' ) ) {
			$recent_rows   = MyObserver_Network_Queue::archive_logs( $runtime_log_limit );
			$recent_source = 'archive';
		}
		$next_cron         = wp_next_scheduled( MyObserver_Network_Identifiers::queue_cron_hook() );
		$next_cron_text    = $next_cron ? wp_date( 'Y-m-d H:i:s T', (int) $next_cron ) : __( 'Not scheduled', 'myobserver-runtime-network-monitor' );
		$runtime_state     = class_exists( 'MyObserver_Network_Vektor' ) ? MyObserver_Network_Vektor::index_runtime_state() : array( 'ok' => false, 'reason' => '' );
		$companion_active  = class_exists( 'MONC_Admin' );
		$runtime_plugin_key = $this->find_runtime_error_monitor_plugin_key();
		$runtime_installed  = '' !== $runtime_plugin_key;
		$runtime_active     = $runtime_installed && function_exists( 'is_plugin_active' ) ? is_plugin_active( $runtime_plugin_key ) : false;

		?>
		<div class="wrap mon-runtime-wrap">
			<h1><?php esc_html_e( 'MyObserver Network Runtime', 'myobserver-runtime-network-monitor' ); ?></h1>
			<p><?php esc_html_e( 'Core capture and processing are active on this site.', 'myobserver-runtime-network-monitor' ); ?></p>

			<table class="widefat striped" style="max-width:900px;">
				<tbody>
					<tr>
						<th style="width:280px;"><?php esc_html_e( 'Capture Queue Size', 'myobserver-runtime-network-monitor' ); ?></th>
						<td><?php echo esc_html( (string) $queue_count ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Archive File Size', 'myobserver-runtime-network-monitor' ); ?></th>
						<td><?php echo esc_html( (string) $archive_size_text ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Next Queue Processor Run', 'myobserver-runtime-network-monitor' ); ?></th>
						<td><?php echo esc_html( (string) $next_cron_text ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Indexing Runtime', 'myobserver-runtime-network-monitor' ); ?></th>
						<td>
							<?php
							if ( ! empty( $runtime_state['ok'] ) ) {
								esc_html_e( 'Ready', 'myobserver-runtime-network-monitor' );
							} else {
								esc_html_e( 'Not Ready', 'myobserver-runtime-network-monitor' );
								if ( ! empty( $runtime_state['reason'] ) ) {
									echo ': ' . esc_html( (string) $runtime_state['reason'] );
								}
							}
							?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Companion Dashboard Plugin', 'myobserver-runtime-network-monitor' ); ?></th>
						<td>
							<?php
							if ( $companion_active ) {
								esc_html_e( 'Active', 'myobserver-runtime-network-monitor' );
							} else {
								esc_html_e( 'Not active (optional)', 'myobserver-runtime-network-monitor' );
							}
							?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Runtime Error Monitor', 'myobserver-runtime-network-monitor' ); ?></th>
						<td>
							<?php
							if ( $runtime_active ) {
								esc_html_e( 'Active', 'myobserver-runtime-network-monitor' );
							} elseif ( $runtime_installed ) {
								esc_html_e( 'Installed (inactive)', 'myobserver-runtime-network-monitor' );
							} else {
								esc_html_e( 'Not installed', 'myobserver-runtime-network-monitor' );
								echo ' ';
								?>
								<a class="button button-secondary" href="<?php echo esc_url( 'https://wordpress.org/plugins/myobserver-runtime-error-monitor/' ); ?>" target="_blank" rel="noopener">
									<?php esc_html_e( 'Download', 'myobserver-runtime-network-monitor' ); ?>
								</a>
								<?php
							}
							?>
						</td>
					</tr>
				</tbody>
			</table>

			<h2 style="margin-top:24px;"><?php esc_html_e( 'Recent Network Logs (Free)', 'myobserver-runtime-network-monitor' ); ?></h2>
			<p>
				<?php
				if ( 'vektor' === $recent_source ) {
					esc_html_e( 'Showing indexed Vektor rows (may lag until cron runs).', 'myobserver-runtime-network-monitor' );
				} else {
					esc_html_e( 'Showing live archive rows captured by the core runtime (fast local writes).', 'myobserver-runtime-network-monitor' );
				}
				?>
			</p>
			<form method="get" style="margin:8px 0 12px;">
				<input type="hidden" name="page" value="myobserver-network-runtime" />
				<label for="myobserver_network_runtime_limit"><?php esc_html_e( 'Rows', 'myobserver-runtime-network-monitor' ); ?></label>
				<select id="myobserver_network_runtime_limit" name="myobserver_network_runtime_limit">
					<option value="20" <?php selected( 20, $runtime_log_limit ); ?>>20</option>
					<option value="50" <?php selected( 50, $runtime_log_limit ); ?>>50</option>
					<option value="100" <?php selected( 100, $runtime_log_limit ); ?>>100</option>
				</select>
				<label for="myobserver_network_source" style="margin-left:12px;"><?php esc_html_e( 'Source', 'myobserver-runtime-network-monitor' ); ?></label>
				<select id="myobserver_network_source" name="myobserver_network_source">
					<option value="live" <?php selected( 'live', $source_param ); ?>><?php esc_html_e( 'Live (Archive)', 'myobserver-runtime-network-monitor' ); ?></option>
					<option value="vektor" <?php selected( 'vektor', $source_param ); ?>><?php esc_html_e( 'Indexed (Vektor)', 'myobserver-runtime-network-monitor' ); ?></option>
				</select>
				<?php submit_button( __( 'Refresh', 'myobserver-runtime-network-monitor' ), 'secondary', '', false ); ?>
			</form>

			<table class="widefat striped" style="max-width:1200px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Time', 'myobserver-runtime-network-monitor' ); ?></th>
						<th><?php esc_html_e( 'Direction', 'myobserver-runtime-network-monitor' ); ?></th>
						<th><?php esc_html_e( 'Method', 'myobserver-runtime-network-monitor' ); ?></th>
						<th><?php esc_html_e( 'Path / URL', 'myobserver-runtime-network-monitor' ); ?></th>
						<th><?php esc_html_e( 'Status', 'myobserver-runtime-network-monitor' ); ?></th>
						<th><?php esc_html_e( 'Duration (ms)', 'myobserver-runtime-network-monitor' ); ?></th>
						<th><?php esc_html_e( 'IP', 'myobserver-runtime-network-monitor' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $recent_rows ) ) : ?>
						<tr>
							<td colspan="7"><?php esc_html_e( 'No network logs captured yet. Visit frontend pages or trigger outbound HTTP requests, then refresh.', 'myobserver-runtime-network-monitor' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $recent_rows as $row ) : ?>
							<?php
							$time      = sanitize_text_field( (string) ( $row['time'] ?? '' ) );
							$direction = sanitize_text_field( (string) ( $row['direction'] ?? '' ) );
							$method    = sanitize_text_field( (string) ( $row['method'] ?? '' ) );
							$path      = sanitize_text_field( (string) ( $row['endpoint_path'] ?? '' ) );
							$url       = esc_url_raw( (string) ( $row['url'] ?? '' ) );
							$status    = sanitize_text_field( (string) ( $row['status_code'] ?? '' ) );
							$duration  = isset( $row['duration_ms'] ) ? (string) floatval( $row['duration_ms'] ) : '';
							$ip        = sanitize_text_field( (string) ( $row['ip_address'] ?? '' ) );
							$target    = '' !== $path ? $path : $url;
							?>
							<tr>
								<td><?php echo esc_html( '' !== $time ? $time : '-' ); ?></td>
								<td><?php echo esc_html( '' !== $direction ? $direction : '-' ); ?></td>
								<td><?php echo esc_html( '' !== $method ? $method : '-' ); ?></td>
								<td style="word-break:break-all;"><?php echo esc_html( '' !== $target ? $target : '-' ); ?></td>
								<td><?php echo esc_html( '' !== $status ? $status : '-' ); ?></td>
								<td><?php echo esc_html( '' !== $duration ? $duration : '-' ); ?></td>
								<td><?php echo esc_html( '' !== $ip ? $ip : '-' ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Render core settings page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		$companion_active = class_exists( 'MONC_Admin' );
		$shared_owner     = $this->has_shared_settings_owner();
		?>
		<div class="wrap mon-runtime-wrap">
			<h1><?php esc_html_e( 'My Observer Settings', 'myobserver-runtime-network-monitor' ); ?></h1>
			<p><?php esc_html_e( 'MyObserver Network core runtime is active and collecting telemetry.', 'myobserver-runtime-network-monitor' ); ?></p>
			<?php $this->render_premium_cta(); ?>
			<?php if ( $companion_active ) : ?>
				<div class="notice notice-success inline">
					<p><?php esc_html_e( 'Companion dashboard is active. Open Network Monitor from the menu to view full management UI.', 'myobserver-runtime-network-monitor' ); ?></p>
				</div>
			<?php else : ?>
				<div class="notice notice-info inline">
					<p><?php esc_html_e( 'Companion dashboard is optional. You can still view free network logs and runtime status on the Network Runtime page.', 'myobserver-runtime-network-monitor' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( $shared_owner ) : ?>
				<div class="notice notice-info inline">
					<p><?php esc_html_e( 'LLM keys and model settings are managed in the shared Woo-RAG/My Observer settings page.', 'myobserver-runtime-network-monitor' ); ?></p>
				</div>
			<?php else : ?>
				<?php $this->render_local_settings_form(); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Detect if a shared settings owner (Woo-RAG) is active.
	 *
	 * @return bool
	 */
	private function has_shared_settings_owner() {
		return class_exists( 'RAG_Admin_Settings_Page' ) || class_exists( 'RAG_Settings' );
	}

	/**
	 * Render local fallback settings form when this is the only plugin installed.
	 *
	 * @return void
	 */
	private function render_local_settings_form() {
		?>
		<h2><?php esc_html_e( 'LLM Settings', 'myobserver-runtime-network-monitor' ); ?></h2>
		<p><?php esc_html_e( 'Configure provider keys/models used by Network runtime features on this site.', 'myobserver-runtime-network-monitor' ); ?></p>
		<form method="post" action="options.php" style="max-width:900px;">
			<?php settings_fields( MyObserver_Network_Identifiers::settings_group() ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="myobserver_network_embeddings_provider"><?php esc_html_e( 'Embeddings Provider', 'myobserver-runtime-network-monitor' ); ?></label></th>
					<td>
						<?php $embeddings_provider = (string) MyObserver_Network_Identifiers::get_option( 'embeddings_provider', 'openai' ); ?>
						<select id="myobserver_network_embeddings_provider" name="<?php echo esc_attr( MyObserver_Network_Identifiers::option_name( 'embeddings_provider' ) ); ?>">
							<option value="openai" <?php selected( 'openai', $embeddings_provider ); ?>>openai</option>
							<option value="claude" <?php selected( 'claude', $embeddings_provider ); ?>>claude</option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="myobserver_network_chat_provider"><?php esc_html_e( 'Chat Provider', 'myobserver-runtime-network-monitor' ); ?></label></th>
					<td>
						<?php $chat_provider = (string) MyObserver_Network_Identifiers::get_option( 'chat_provider', 'openai' ); ?>
						<select id="myobserver_network_chat_provider" name="<?php echo esc_attr( MyObserver_Network_Identifiers::option_name( 'chat_provider' ) ); ?>">
							<option value="openai" <?php selected( 'openai', $chat_provider ); ?>>openai</option>
							<option value="claude" <?php selected( 'claude', $chat_provider ); ?>>claude</option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="myobserver_network_openai_api_key"><?php esc_html_e( 'OpenAI API Key', 'myobserver-runtime-network-monitor' ); ?></label></th>
					<td><input type="password" class="regular-text code" id="myobserver_network_openai_api_key" name="<?php echo esc_attr( MyObserver_Network_Identifiers::option_name( 'openai_api_key' ) ); ?>" value="<?php echo esc_attr( (string) MyObserver_Network_Identifiers::get_option( 'openai_api_key', '' ) ); ?>" autocomplete="off" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="myobserver_network_llm_chat_model"><?php esc_html_e( 'OpenAI Chat Model', 'myobserver-runtime-network-monitor' ); ?></label></th>
					<td>
						<?php $openai_chat_model = (string) MyObserver_Network_Identifiers::get_option( 'llm_chat_model', 'gpt-4o-mini' ); ?>
						<select id="myobserver_network_llm_chat_model" name="<?php echo esc_attr( MyObserver_Network_Identifiers::option_name( 'llm_chat_model' ) ); ?>">
							<option value="<?php echo esc_attr( $openai_chat_model ); ?>"><?php echo esc_html( $openai_chat_model ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="myobserver_network_openai_embedding_model"><?php esc_html_e( 'OpenAI Embedding Model', 'myobserver-runtime-network-monitor' ); ?></label></th>
					<td>
						<?php $openai_embedding_model = (string) MyObserver_Network_Identifiers::get_option( 'openai_embedding_model', 'text-embedding-3-small' ); ?>
						<select id="myobserver_network_openai_embedding_model" name="<?php echo esc_attr( MyObserver_Network_Identifiers::option_name( 'openai_embedding_model' ) ); ?>">
							<option value="<?php echo esc_attr( $openai_embedding_model ); ?>"><?php echo esc_html( $openai_embedding_model ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="myobserver_network_claude_api_key"><?php esc_html_e( 'Claude API Key', 'myobserver-runtime-network-monitor' ); ?></label></th>
					<td><input type="password" class="regular-text code" id="myobserver_network_claude_api_key" name="<?php echo esc_attr( MyObserver_Network_Identifiers::option_name( 'claude_api_key' ) ); ?>" value="<?php echo esc_attr( (string) MyObserver_Network_Identifiers::get_option( 'claude_api_key', '' ) ); ?>" autocomplete="off" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="myobserver_network_claude_chat_model"><?php esc_html_e( 'Claude Chat Model', 'myobserver-runtime-network-monitor' ); ?></label></th>
					<td>
						<?php $claude_chat_model = (string) MyObserver_Network_Identifiers::get_option( 'claude_chat_model', 'claude-3-5-sonnet-latest' ); ?>
						<select id="myobserver_network_claude_chat_model" name="<?php echo esc_attr( MyObserver_Network_Identifiers::option_name( 'claude_chat_model' ) ); ?>">
							<option value="<?php echo esc_attr( $claude_chat_model ); ?>"><?php echo esc_html( $claude_chat_model ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="myobserver_network_claude_embedding_model"><?php esc_html_e( 'Claude Embedding Model', 'myobserver-runtime-network-monitor' ); ?></label></th>
					<td>
						<?php $claude_embedding_model = (string) MyObserver_Network_Identifiers::get_option( 'claude_embedding_model', 'claude-3-5-haiku-latest' ); ?>
						<select id="myobserver_network_claude_embedding_model" name="<?php echo esc_attr( MyObserver_Network_Identifiers::option_name( 'claude_embedding_model' ) ); ?>">
							<option value="<?php echo esc_attr( $claude_embedding_model ); ?>"><?php echo esc_html( $claude_embedding_model ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="myobserver_network_claude_embeddings_url"><?php esc_html_e( 'Claude Embeddings URL', 'myobserver-runtime-network-monitor' ); ?></label></th>
					<td><input type="url" class="regular-text code" id="myobserver_network_claude_embeddings_url" name="<?php echo esc_attr( MyObserver_Network_Identifiers::option_name( 'claude_embeddings_url' ) ); ?>" value="<?php echo esc_attr( (string) MyObserver_Network_Identifiers::get_option( 'claude_embeddings_url', 'https://api.anthropic.com/v1/embeddings' ) ); ?>" /></td>
				</tr>
			</table>
			<?php submit_button( __( 'Save Settings', 'myobserver-runtime-network-monitor' ) ); ?>
		</form>
		<?php
	}

	/**
	 * AJAX: list OpenAI models for dropdown population.
	 *
	 * @return void
	 */
	public function ajax_list_openai_models() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized request.', 'myobserver-runtime-network-monitor' ) ), 403 );
		}
		check_ajax_referer( 'myobserver_network_runtime_list_openai_models', 'nonce' );

		$api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['api_key'] ) ) : '';
		if ( '' === $api_key ) {
			wp_send_json_error( array( 'message' => __( 'OpenAI API key is required.', 'myobserver-runtime-network-monitor' ) ), 400 );
		}

		$response = wp_remote_get(
			'https://api.openai.com/v1/models',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ), 502 );
		}

		$status = intval( wp_remote_retrieve_response_code( $response ) );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status > 299 ) {
			$message = __( 'Unable to fetch OpenAI models.', 'myobserver-runtime-network-monitor' );
			if ( is_array( $body ) && ! empty( $body['error']['message'] ) ) {
				$message = sanitize_text_field( (string) $body['error']['message'] );
			}
			wp_send_json_error( array( 'message' => $message ), $status > 0 ? $status : 502 );
		}

		$models = array();
		if ( is_array( $body ) && ! empty( $body['data'] ) && is_array( $body['data'] ) ) {
			foreach ( $body['data'] as $item ) {
				if ( is_array( $item ) && ! empty( $item['id'] ) ) {
					$models[] = sanitize_text_field( (string) $item['id'] );
				}
			}
		}
		$models = array_values( array_unique( array_filter( $models ) ) );
		sort( $models, SORT_NATURAL | SORT_FLAG_CASE );
		wp_send_json_success( array( 'models' => $models ) );
	}

	/**
	 * AJAX: list Claude models for dropdown population.
	 *
	 * @return void
	 */
	public function ajax_list_claude_models() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized request.', 'myobserver-runtime-network-monitor' ) ), 403 );
		}
		check_ajax_referer( 'myobserver_network_runtime_list_claude_models', 'nonce' );

		$api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['api_key'] ) ) : '';
		if ( '' === $api_key ) {
			wp_send_json_error( array( 'message' => __( 'Claude API key is required.', 'myobserver-runtime-network-monitor' ) ), 400 );
		}

		$response = wp_remote_get(
			'https://api.anthropic.com/v1/models',
			array(
				'timeout' => 20,
				'headers' => array(
					'x-api-key'         => $api_key,
					'anthropic-version' => '2023-06-01',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ), 502 );
		}

		$status = intval( wp_remote_retrieve_response_code( $response ) );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status > 299 ) {
			$message = __( 'Unable to fetch Claude models.', 'myobserver-runtime-network-monitor' );
			if ( is_array( $body ) && ! empty( $body['error']['message'] ) ) {
				$message = sanitize_text_field( (string) $body['error']['message'] );
			}
			wp_send_json_error( array( 'message' => $message ), $status > 0 ? $status : 502 );
		}

		$models = array();
		if ( is_array( $body ) && ! empty( $body['data'] ) && is_array( $body['data'] ) ) {
			foreach ( $body['data'] as $item ) {
				if ( is_array( $item ) && ! empty( $item['id'] ) ) {
					$models[] = sanitize_text_field( (string) $item['id'] );
				}
			}
		}
		$models = array_values( array_unique( array_filter( $models ) ) );
		sort( $models, SORT_NATURAL | SORT_FLAG_CASE );
		wp_send_json_success( array( 'models' => $models ) );
	}

	/**
	 * Render premium dashboard CTA block.
	 *
	 * @return void
	 */
	private function render_premium_cta() {
		$upgrade_url = esc_url( self::MYOBSERVER_UPGRADE_URL );
		?>
		<div class="notice notice-info inline" style="margin:8px 0 16px; padding:12px 14px;">
			<p style="margin:0 0 6px;"><strong><?php esc_html_e( 'Need advanced MyObserver UI features?', 'myobserver-runtime-network-monitor' ); ?></strong></p>
			<p style="margin:0 0 8px;"><?php esc_html_e( 'Explore optional premium dashboards and management tools on MyObserver.', 'myobserver-runtime-network-monitor' ); ?></p>
			<p style="margin:0;"><a class="button button-secondary" href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn More at MyObserver.io', 'myobserver-runtime-network-monitor' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Try to find the installed plugin file key for the Runtime Error Monitor plugin.
	 *
	 * @return string Plugin key suitable for is_plugin_active(), or empty string.
	 */
	private function find_runtime_error_monitor_plugin_key() {
		if ( ! function_exists( 'get_plugins' ) ) {
			return '';
		}

		$plugins = get_plugins();
		if ( ! is_array( $plugins ) || empty( $plugins ) ) {
			return '';
		}

		$needle = 'myobserver-runtime-error-monitor';
		foreach ( $plugins as $key => $data ) {
			$key_text = strtolower( (string) $key );
			if ( false !== strpos( $key_text, $needle ) ) {
				return (string) $key;
			}

			$text_domain = strtolower( (string) ( $data['TextDomain'] ?? '' ) );
			if ( $needle === $text_domain ) {
				return (string) $key;
			}

			$name = strtolower( (string) ( $data['Name'] ?? '' ) );
			if ( '' !== $name && false !== strpos( $name, 'runtime error monitor' ) ) {
				return (string) $key;
			}
		}

		return '';
	}
}
