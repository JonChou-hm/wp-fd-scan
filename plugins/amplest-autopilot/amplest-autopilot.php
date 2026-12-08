<?php
/**
 * Plugin Name: Amplest Autopilot — AI Search Optimization & Structured Data (JSON-LD)
 * Plugin URI:  https://amplest.cloud/wordpress-plugin
 * Description: AI Search Optimization Plugin — Get cited by ChatGPT, Gemini, Perplexity, Copilot, and Claude
 * Version:     1.8.1
 * Author:      Amplest
 * Author URI:  https://amplest.cloud
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: amplest-autopilot
 * Domain Path: /languages
 * Requires PHP: 7.4
 * Requires at least: 6.0
 * Tested up to: 7.1
 *
 * @package Amplest_Autopilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin constants.
 */
define( 'AMPLEST_AUTOPILOT_VERSION', '1.8.1' );
define( 'AMPLEST_AUTOPILOT_FILE', __FILE__ );
define( 'AMPLEST_AUTOPILOT_DIR', plugin_dir_path( __FILE__ ) );
define( 'AMPLEST_AUTOPILOT_URL', plugin_dir_url( __FILE__ ) );
// API URL は wp-config.php で上書き可能（ローカル開発用エスケープハッチ）。
if ( ! defined( 'AMPLEST_API_URL' ) ) {
	define( 'AMPLEST_API_URL', 'https://amplest.cloud/api/wp-plugin' );
}
// Pull型アーキテクチャ用エンドポイントベースURL。
if ( ! defined( 'AMPLEST_WP_API_URL' ) ) {
	define( 'AMPLEST_WP_API_URL', 'https://amplest.cloud/api/wp' );
}

/**
 * Include required files.
 */
require_once AMPLEST_AUTOPILOT_DIR . 'includes/class-license-manager.php';
require_once AMPLEST_AUTOPILOT_DIR . 'includes/class-page-overrides.php';
require_once AMPLEST_AUTOPILOT_DIR . 'includes/class-structured-data.php';
require_once AMPLEST_AUTOPILOT_DIR . 'includes/class-aeo-metabox.php';
require_once AMPLEST_AUTOPILOT_DIR . 'includes/class-dashboard-widget.php';
require_once AMPLEST_AUTOPILOT_DIR . 'includes/class-rest-api.php';
require_once AMPLEST_AUTOPILOT_DIR . 'includes/class-llms-txt.php';
require_once AMPLEST_AUTOPILOT_DIR . 'includes/class-content-filters.php';

/**
 * Main plugin class.
 */
final class Amplest_Autopilot {

	/**
	 * Singleton instance.
	 *
	 * @var Amplest_Autopilot|null
	 */
	private static $instance = null;

	/**
	 * License manager instance.
	 *
	 * @var Amplest_License_Manager
	 */
	public $license;

	/**
	 * Structured data instance.
	 *
	 * @var Amplest_Structured_Data
	 */
	public $structured_data;

	/**
	 * AEO metabox instance.
	 *
	 * @var Amplest_AEO_Metabox
	 */
	public $metabox;

	/**
	 * Dashboard widget instance.
	 *
	 * @var Amplest_Dashboard_Widget
	 */
	public $dashboard;

	/**
	 * REST API instance.
	 *
	 * @var Amplest_REST_API
	 */
	public $rest_api;

	/**
	 * LLMS.txt generator instance.
	 *
	 * @var Amplest_LLMS_Txt
	 */
	public $llms_txt;

	/**
	 * Output-time content filters (alt overrides, breadcrumb shortcode).
	 *
	 * @var Amplest_Content_Filters
	 */
	public $content_filters;

	/**
	 * Get singleton instance.
	 *
	 * @return Amplest_Autopilot
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->license         = new Amplest_License_Manager();
		$this->structured_data = new Amplest_Structured_Data( $this->license );
		$this->metabox         = new Amplest_AEO_Metabox( $this->license );
		$this->dashboard       = new Amplest_Dashboard_Widget( $this->license );
		$this->rest_api        = new Amplest_REST_API( $this->license );
		$this->llms_txt        = new Amplest_LLMS_Txt();
		// v1.4.0: output-time filters for alt overrides and breadcrumb shortcode.
		$this->content_filters = new Amplest_Content_Filters();

		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'maybe_pull_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_ajax_amplest_activate_license', array( $this, 'ajax_activate_license' ) );
		add_action( 'wp_ajax_amplest_deactivate_license', array( $this, 'ajax_deactivate_license' ) );
		add_action( 'wp_ajax_amplest_request_scan', array( $this, 'ajax_request_scan' ) );
		add_action( 'wp_ajax_amplest_refresh_score', array( $this, 'ajax_refresh_score' ) );
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedules' ) );

		// 既存インストール対応: cron 未登録なら登録する。
		if ( ! wp_next_scheduled( 'amplest_pull_actions' ) ) {
			wp_schedule_event( time(), 'amplest_15min', 'amplest_pull_actions' );
		}

		register_activation_hook( AMPLEST_AUTOPILOT_FILE, array( $this, 'activate' ) );
		register_deactivation_hook( AMPLEST_AUTOPILOT_FILE, array( $this, 'deactivate' ) );
	}

	/**
	 * Add admin menu page.
	 */
	public function add_admin_menu() {
		add_options_page(
			__( 'Amplest Autopilot', 'amplest-autopilot' ),
			__( 'Amplest Autopilot', 'amplest-autopilot' ),
			'manage_options',
			'amplest-autopilot',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register plugin settings.
	 */
	public function register_settings() {
		register_setting( 'amplest_aio_aeo_settings', 'amplest_org_name', array(
			'type'              => 'string',
			// 反映漏れをクラウド側から検知できるように読み書きを開ける（権限は manage_options）
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => '',
		) );
		register_setting( 'amplest_aio_aeo_settings', 'amplest_org_logo', array(
			'type'              => 'string',
			// 反映漏れをクラウド側から検知できるように読み書きを開ける（権限は manage_options）
			'show_in_rest'      => true,
			'sanitize_callback' => 'esc_url_raw',
			'default'           => '',
		) );
		register_setting( 'amplest_aio_aeo_settings', 'amplest_org_description', array(
			'type'              => 'string',
			// 反映漏れをクラウド側から検知できるように読み書きを開ける（権限は manage_options）
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_textarea_field',
			'default'           => '',
		) );
		register_setting( 'amplest_aio_aeo_settings', 'amplest_org_founding_date', array(
			'type'              => 'string',
			// 反映漏れをクラウド側から検知できるように読み書きを開ける（権限は manage_options）
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => '',
		) );
		register_setting( 'amplest_aio_aeo_settings', 'amplest_org_address', array(
			'type'              => 'string',
			// 反映漏れをクラウド側から検知できるように読み書きを開ける（権限は manage_options）
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_textarea_field',
			'default'           => '',
		) );
		register_setting( 'amplest_aio_aeo_settings', 'amplest_force_org_schema', array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false,
		) );
		register_setting( 'amplest_aio_aeo_settings', 'amplest_enable_jsonld', array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => true,
		) );
		register_setting( 'amplest_aio_aeo_settings', 'amplest_enable_faq_detection', array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => true,
		) );
		register_setting( 'amplest_aio_aeo_settings', 'amplest_enable_meta_output', array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false,
		) );
		register_setting( 'amplest_aio_aeo_settings', 'amplest_llms_include_cpt_archives', array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => true,
		) );
		register_setting( 'amplest_aio_aeo_settings', 'amplest_llms_recent_limit', array(
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'default'           => 30,
		) );
		register_setting( 'amplest_aio_aeo_settings', 'amplest_llms_recent_exclude_cats', array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => '',
		) );
		register_setting( 'amplest_aio_aeo_settings', 'amplest_enable_aeo_metabox', array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => true,
		) );
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		$allowed_pages = array( 'settings_page_amplest-autopilot', 'post.php', 'post-new.php', 'index.php' );
		if ( ! in_array( $hook_suffix, $allowed_pages, true ) ) {
			return;
		}

		wp_enqueue_style(
			'amplest-admin',
			AMPLEST_AUTOPILOT_URL . 'assets/admin.css',
			array(),
			AMPLEST_AUTOPILOT_VERSION
		);

		wp_enqueue_script(
			'amplest-admin',
			AMPLEST_AUTOPILOT_URL . 'assets/admin.js',
			array( 'jquery' ),
			AMPLEST_AUTOPILOT_VERSION,
			true
		);

		wp_localize_script( 'amplest-admin', 'amplestAdmin', array(
			'ajaxUrl'             => admin_url( 'admin-ajax.php' ),
			'nonce'               => wp_create_nonce( 'amplest_admin_nonce' ),
			'activateText'        => __( 'Activate License', 'amplest-autopilot' ),
			'deactivateText'      => __( 'Deactivate License', 'amplest-autopilot' ),
			'processingText'      => __( 'Processing...', 'amplest-autopilot' ),
			'errorText'           => __( 'An error occurred. Please try again.', 'amplest-autopilot' ),
			'removeText'          => __( 'Remove', 'amplest-autopilot' ),
			'questionPlaceholder' => __( 'Enter a question...', 'amplest-autopilot' ),
			'answerPlaceholder'   => __( 'Enter an answer...', 'amplest-autopilot' ),
			'requestScanText'     => __( 'Request Scan', 'amplest-autopilot' ),
			'refreshScoreText'    => __( 'Refresh Score', 'amplest-autopilot' ),
		) );
	}

	/**
	 * Handle license activation AJAX.
	 */
	public function ajax_activate_license() {
		check_ajax_referer( 'amplest_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'amplest-autopilot' ) ) );
		}

		$license_key = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
		if ( empty( $license_key ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a license key.', 'amplest-autopilot' ) ) );
		}

		$domain = wp_parse_url( home_url(), PHP_URL_HOST );
		$result = $this->license->activate( $license_key, $domain );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array(
			'message'   => __( 'License activated successfully.', 'amplest-autopilot' ),
			'plan_tier' => $this->license->get_plan_tier(),
		) );
	}

	/**
	 * Handle license deactivation AJAX.
	 */
	public function ajax_deactivate_license() {
		check_ajax_referer( 'amplest_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'amplest-autopilot' ) ) );
		}

		$result = $this->license->deactivate();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'License deactivated successfully.', 'amplest-autopilot' ) ) );
	}

	/**
	 * Handle scan request AJAX.
	 */
	public function ajax_request_scan() {
		check_ajax_referer( 'amplest_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'amplest-autopilot' ) ) );
		}

		if ( ! in_array( $this->license->get_plan_tier(), array( 'operator', 'autopilot' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Scan requests are available on Operator and Autopilot plans.', 'amplest-autopilot' ) ) );
		}

		$license_data = get_option( 'amplest_license_data', array() );
		$response     = wp_remote_post( AMPLEST_API_URL . '/scan-request', array(
			'timeout' => 30,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array(
				'license_key' => isset( $license_data['license_key'] ) ? $license_data['license_key'] : '',
				'domain'      => wp_parse_url( home_url(), PHP_URL_HOST ),
				'keywords'    => array( get_bloginfo( 'name' ) ), // default keyword: site name
			) ),
		) );

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! empty( $body['success'] ) ) {
			wp_send_json_success( array( 'message' => __( 'Scan requested. Results will appear in a few minutes.', 'amplest-autopilot' ) ) );
		}

		$error_message = ! empty( $body['message'] ) ? sanitize_text_field( $body['message'] ) : __( 'Failed to request scan.', 'amplest-autopilot' );
		wp_send_json_error( array( 'message' => $error_message ) );
	}

	/**
	 * Handle score refresh AJAX.
	 */
	public function ajax_refresh_score() {
		check_ajax_referer( 'amplest_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'amplest-autopilot' ) ) );
		}

		$license_data = get_option( 'amplest_license_data', array() );
		if ( empty( $license_data['license_key'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Connect your Amplest account to retrieve your AI Score.', 'amplest-autopilot' ) ) );
		}

		$response = wp_remote_get(
			add_query_arg( array(
				'license_key' => $license_data['license_key'],
				'domain'      => wp_parse_url( home_url(), PHP_URL_HOST ),
			), AMPLEST_API_URL . '/score' ),
			array( 'timeout' => 15 )
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		// スコア0は正当な値。empty() だと «引用されていない» を «取得失敗» に
		// 潰してしまうため、キーの有無で判定する
		if ( array_key_exists( 'score', $body ) && null !== $body['score'] ) {
			update_option( 'amplest_ai_score', array(
				'score'       => absint( $body['score'] ),
				'updated'     => current_time( 'mysql' ),
				'details'     => isset( $body['details'] ) ? $body['details'] : array(),
				// 見出しのラベルと内訳はクラウドが決める（運用元ごとに主要指標が違う）
				'score_label' => isset( $body['score_label'] ) ? sanitize_text_field( $body['score_label'] ) : '',
				'breakdown'   => isset( $body['breakdown'] ) && is_array( $body['breakdown'] ) ? $body['breakdown'] : array(),
			) );
			wp_send_json_success( array(
				'score'   => absint( $body['score'] ),
				'updated' => current_time( 'mysql' ),
			) );
		}

		wp_send_json_error( array( 'message' => __( 'Failed to retrieve score.', 'amplest-autopilot' ) ) );
	}

	/**
	 * Render settings page.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$plan_tier    = $this->license->get_plan_tier();
		$is_active    = $this->license->is_active();
		$license_data = get_option( 'amplest_license_data', array() );
		?>
		<div class="wrap amplest-settings-wrap">
			<div class="amplest-page-header">
				<img src="<?php echo esc_url( plugins_url( 'assets/amplest-icon-128.png', __FILE__ ) ); ?>" alt="Amplest Autopilot" class="amplest-page-logo" />
				<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			</div>

			<div class="amplest-settings-grid">
				<!-- License Section -->
				<div class="amplest-card">
					<h2><?php esc_html_e( 'License Settings', 'amplest-autopilot' ); ?></h2>
					<div class="amplest-license-section">
						<div class="amplest-plan-badge amplest-plan-<?php echo esc_attr( $plan_tier ); ?>">
							<?php
							$plan_labels = array(
								'free'      => __( 'Free', 'amplest-autopilot' ),
								'planner'   => __( 'Planner', 'amplest-autopilot' ),
								'operator'  => __( 'Operator', 'amplest-autopilot' ),
								'autopilot' => __( 'Autopilot', 'amplest-autopilot' ),
							);
							echo esc_html( isset( $plan_labels[ $plan_tier ] ) ? $plan_labels[ $plan_tier ] : $plan_labels['free'] );
							?>
						</div>

						<div class="amplest-license-input-group">
							<label for="amplest-license-key"><?php esc_html_e( 'License Key', 'amplest-autopilot' ); ?></label>
							<input
								type="text"
								id="amplest-license-key"
								class="regular-text"
								value="<?php echo esc_attr( isset( $license_data['license_key'] ) ? $license_data['license_key'] : '' ); ?>"
								placeholder="<?php esc_attr_e( 'XXXX-XXXX-XXXX-XXXX', 'amplest-autopilot' ); ?>"
								<?php echo $is_active ? 'readonly' : ''; ?>
							/>
							<?php if ( $is_active ) : ?>
								<button type="button" id="amplest-deactivate-btn" class="button">
									<?php esc_html_e( 'Deactivate License', 'amplest-autopilot' ); ?>
								</button>
							<?php else : ?>
								<button type="button" id="amplest-activate-btn" class="button button-primary">
									<?php esc_html_e( 'Activate License', 'amplest-autopilot' ); ?>
								</button>
							<?php endif; ?>
						</div>
						<div id="amplest-license-message" class="amplest-message" style="display:none;"></div>

						<?php if ( ! $is_active ) : ?>
							<div class="amplest-upgrade-cta">
								<p><?php esc_html_e( 'Connect your Amplest account to enable LLM citation monitoring, AI-powered diagnosis, and automated fix delivery.', 'amplest-autopilot' ); ?></p>
								<a href="https://amplest.cloud/pricing" class="button button-primary" target="_blank" rel="noopener noreferrer">
									<?php esc_html_e( 'View Plans', 'amplest-autopilot' ); ?>
								</a>
							</div>
						<?php endif; ?>
					</div>
				</div>

				<!-- Amplest Cloud Connection -->
				<div class="amplest-card">
					<h2><?php esc_html_e( 'Amplest Cloud Connection', 'amplest-autopilot' ); ?></h2>
					<p><?php esc_html_e( 'Once your license key is activated, this plugin automatically syncs with the Amplest cloud. No additional setup is required.', 'amplest-autopilot' ); ?></p>
					<ul>
						<li><?php esc_html_e( 'Approved improvements are fetched and applied automatically every 15 minutes.', 'amplest-autopilot' ); ?></li>
						<li><?php esc_html_e( 'The plugin contacts Amplest cloud — no inbound connections to your site are needed.', 'amplest-autopilot' ); ?></li>
						<li><?php esc_html_e( 'Works with all hosting providers, including those with overseas IP restrictions (Xserver, ConoHa Wing, Sakura Internet, etc.).', 'amplest-autopilot' ); ?></li>
					</ul>
					<p class="description">
						<?php
						printf(
							/* translators: %s: link to Amplest dashboard */
							esc_html__( 'Manage improvements and settings in your %s.', 'amplest-autopilot' ),
							'<a href="https://amplest.cloud/dashboard" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Amplest dashboard', 'amplest-autopilot' ) . '</a>'
						);
						?>
					</p>
				</div>

				<!-- Organization Schema Settings -->
				<div class="amplest-card">
					<h2><?php esc_html_e( 'Organization Structured Data Settings', 'amplest-autopilot' ); ?></h2>
					<form method="post" action="options.php" id="amplest-settings-form">
						<?php settings_fields( 'amplest_aio_aeo_settings' ); ?>

						<table class="form-table" role="presentation">
							<tr>
								<th scope="row">
									<?php
									// 他のSEOプラグインが Organization を出している場合、
									// この欄が効かないことを画面上で分かるようにする
									$amplest_org_suppressed = ( defined( 'WPSEO_VERSION' )
										|| ( class_exists( 'RankMath', false ) && function_exists( 'rank_math' ) )
										|| defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) )
										&& ! get_option( 'amplest_force_org_schema', false );
									if ( $amplest_org_suppressed ) :
										?>
										<p class="description" style="color:#b26200;margin-bottom:8px;">
											<?php esc_html_e( 'Another SEO plugin already outputs Organization structured data, so these fields are not published (duplicate definitions would conflict). Edit the company details in that plugin instead.', 'amplest-autopilot' ); ?>
										</p>
										<?php
									endif;
									?>
									<label for="amplest_org_name"><?php esc_html_e( 'Organization Name', 'amplest-autopilot' ); ?></label>
								</th>
								<td>
									<input type="text" id="amplest_org_name" name="amplest_org_name"
										value="<?php echo esc_attr( get_option( 'amplest_org_name', '' ) ); ?>"
										class="regular-text" />
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="amplest_org_logo"><?php esc_html_e( 'Logo URL', 'amplest-autopilot' ); ?></label>
								</th>
								<td>
									<input type="url" id="amplest_org_logo" name="amplest_org_logo"
										value="<?php echo esc_attr( get_option( 'amplest_org_logo', '' ) ); ?>"
										class="regular-text" />
									<p class="description"><?php esc_html_e( 'Recommended: square image 112x112px or larger', 'amplest-autopilot' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="amplest_org_description"><?php esc_html_e( 'Description', 'amplest-autopilot' ); ?></label>
								</th>
								<td>
									<textarea id="amplest_org_description" name="amplest_org_description"
										rows="3" class="large-text"><?php echo esc_textarea( get_option( 'amplest_org_description', '' ) ); ?></textarea>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="amplest_org_founding_date"><?php esc_html_e( 'Founding Date', 'amplest-autopilot' ); ?></label>
								</th>
								<td>
									<input type="date" id="amplest_org_founding_date" name="amplest_org_founding_date"
										value="<?php echo esc_attr( get_option( 'amplest_org_founding_date', '' ) ); ?>" />
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="amplest_org_address"><?php esc_html_e( 'Address', 'amplest-autopilot' ); ?></label>
								</th>
								<td>
									<textarea id="amplest_org_address" name="amplest_org_address"
										rows="2" class="large-text"><?php echo esc_textarea( get_option( 'amplest_org_address', '' ) ); ?></textarea>
								</td>
							</tr>
						</table>

						<h2><?php esc_html_e( 'Feature Settings', 'amplest-autopilot' ); ?></h2>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Auto JSON-LD Injection', 'amplest-autopilot' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="amplest_enable_jsonld" value="1"
											<?php checked( get_option( 'amplest_enable_jsonld', true ) ); ?> />
										<?php esc_html_e( 'Automatically inject structured data into the <head>', 'amplest-autopilot' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Meta / OGP Output', 'amplest-autopilot' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="amplest_enable_meta_output" value="1"
											<?php checked( get_option( 'amplest_enable_meta_output', false ) ); ?> />
										<?php esc_html_e( 'Output meta description, OGP and canonical when no SEO plugin provides them', 'amplest-autopilot' ); ?>
									</label>
									<p class="description">
										<?php esc_html_e( 'Only adds tags the theme does not already output. Skipped entirely when Yoast / Rank Math / AIOSEO / SEO Framework is active.', 'amplest-autopilot' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Auto FAQ Detection', 'amplest-autopilot' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="amplest_enable_faq_detection" value="1"
											<?php checked( get_option( 'amplest_enable_faq_detection', true ) ); ?> />
										<?php esc_html_e( 'Auto-generate FAQPage structured data from H2/H3 headings in posts', 'amplest-autopilot' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'AEO Metabox', 'amplest-autopilot' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="amplest_enable_aeo_metabox" value="1"
											<?php checked( get_option( 'amplest_enable_aeo_metabox', true ) ); ?> />
										<?php esc_html_e( 'Show the AEO settings metabox in the post editor', 'amplest-autopilot' ); ?>
									</label>
								</td>
							</tr>
													<tr>
								<th scope="row"><?php esc_html_e( 'llms.txt: Custom Post Type Archives', 'amplest-autopilot' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="amplest_llms_include_cpt_archives" value="1"
											<?php checked( get_option( 'amplest_llms_include_cpt_archives', true ) ); ?> />
										<?php esc_html_e( 'Include public custom post type archives in Key Pages', 'amplest-autopilot' ); ?>
									</label>
									<p class="description">
										<?php esc_html_e( 'WordPress sitemaps do not list post type archives either, so these pages are otherwise invisible.', 'amplest-autopilot' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="amplest_llms_recent_limit"><?php esc_html_e( 'llms.txt: Recent Articles Count', 'amplest-autopilot' ); ?></label>
								</th>
								<td>
									<input type="number" id="amplest_llms_recent_limit" name="amplest_llms_recent_limit"
										min="1" max="100" class="small-text"
										value="<?php echo esc_attr( get_option( 'amplest_llms_recent_limit', 30 ) ); ?>" />
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="amplest_llms_recent_exclude_cats"><?php esc_html_e( 'llms.txt: Excluded Categories', 'amplest-autopilot' ); ?></label>
								</th>
								<td>
									<input type="text" id="amplest_llms_recent_exclude_cats" name="amplest_llms_recent_exclude_cats"
										class="regular-text"
										value="<?php echo esc_attr( get_option( 'amplest_llms_recent_exclude_cats', '' ) ); ?>" />
									<p class="description">
										<?php esc_html_e( 'Comma-separated category slugs or IDs. Use this to keep routine notices out of llms.txt.', 'amplest-autopilot' ); ?>
									</p>
								</td>
							</tr>
						</table>

						<?php submit_button( __( 'Save Settings', 'amplest-autopilot' ) ); ?>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * 15分間隔のカスタム cron スケジュールを追加する。
	 *
	 * @param array $schedules
	 * @return array
	 */
	public function add_cron_schedules( $schedules ) {
		$schedules['amplest_15min'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => 'Every 15 Minutes (Amplest)',
		);
		return $schedules;
	}

	/**
	 * 管理画面アクセス時に承認済みアクションを pull する。
	 * wp-cron が不安定なサーバー（低トラフィックサイト）向けの補完。
	 * 15分以内に実行済みの場合はスキップ（transient で制御）。
	 */
	public function maybe_pull_actions() {
		if ( get_transient( 'amplest_last_pull' ) ) {
			return;
		}
		set_transient( 'amplest_last_pull', 1, 15 * MINUTE_IN_SECONDS );
		if ( isset( $this->rest_api ) ) {
			$this->rest_api->pull_and_apply();
		}
	}

	/**
	 * Plugin activation.
	 */
	public function activate() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		add_option( 'amplest_enable_jsonld', true );
		add_option( 'amplest_enable_faq_detection', true );
		add_option( 'amplest_enable_aeo_metabox', true );
		// 既存サイトの見た目を変えないため、meta/OGP出力は明示的にONにしたときだけ
		add_option( 'amplest_enable_meta_output', false );
		add_option( 'amplest_llms_include_cpt_archives', true );
		add_option( 'amplest_llms_recent_limit', 30 );
		add_option( 'amplest_llms_recent_exclude_cats', '' );

		if ( ! wp_next_scheduled( 'amplest_daily_license_check' ) ) {
			wp_schedule_event( time(), 'daily', 'amplest_daily_license_check' );
		}
		if ( ! wp_next_scheduled( 'amplest_pull_actions' ) ) {
			wp_schedule_event( time(), 'amplest_15min', 'amplest_pull_actions' );
		}

		// v1.6.0: 有効化直後に1回 pull を試す (15 分待たずに即反映可能)
		do_action( 'amplest_pull_actions' );

		$this->llms_txt->add_rewrite_rule();
		flush_rewrite_rules();
	}

	/**
	 * Plugin deactivation.
	 */
	public function deactivate() {
		wp_clear_scheduled_hook( 'amplest_daily_license_check' );
		wp_clear_scheduled_hook( 'amplest_pull_actions' );
		delete_transient( 'amplest_last_pull' );
		flush_rewrite_rules();
	}
}

/**
 * Initialize plugin.
 *
 * @return Amplest_Autopilot
 */
function amplest_autopilot() {
	return Amplest_Autopilot::get_instance();
}

amplest_autopilot();
