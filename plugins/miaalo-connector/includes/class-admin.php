<?php
/**
 * Miaalo Atlassian-inspired admin UI with custom endpoint URL, encrypted API key,
 * one-click WPForms discovery, live JSON preview, and PII-free telemetry.
 *
 * @package FairShare\MiaaloConnector
 */

namespace FairShare\MiaaloConnector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin {

	private $sender;
	private $inspector;

	public function __construct( Sender $sender, Form_Inspector $inspector ) {
		$this->sender    = $sender;
		$this->inspector = $inspector;
	}

	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_miaalo_fetch_form_fields', array( $this, 'ajax_fetch_form_fields' ) );
		add_action( 'admin_post_miaalo_wpforms_test', array( $this, 'handle_test_submission' ) );
		add_action( 'admin_post_miaalo_wpforms_clear_logs', array( $this, 'handle_clear_logs' ) );
		add_action( 'admin_post_miaalo_toggle_spam', array( $this, 'handle_toggle_spam' ) );
		add_action( 'admin_post_miaalo_clear_spam_logs', array( $this, 'handle_clear_spam_logs' ) );
	}

	public function add_menu() {
		add_options_page(
			__( 'Miaalo Connector', 'miaalo-connector' ),
			__( 'Miaalo Connector', 'miaalo-connector' ),
			'manage_options',
			Plugin::SLUG,
			array( $this, 'render_page' )
		);
	}

	public function register_settings() {
		register_setting(
			'miaalo_wpforms_v5_group',
			Plugin::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
			)
		);
	}

	public function enqueue_assets( $hook_suffix ) {
		if ( 'settings_page_' . Plugin::SLUG !== $hook_suffix ) {
			return;
		}

		wp_register_style( 'miaalo-wpforms-admin', false, array(), Plugin::VERSION );
		wp_enqueue_style( 'miaalo-wpforms-admin' );
		wp_add_inline_style( 'miaalo-wpforms-admin', $this->get_admin_css() );

		$settings    = get_option( Plugin::OPTION_KEY, array() );
		$connections = $this->get_connections_for_ui( $settings );
		$forms       = $this->inspector->get_available_forms();
		$fetch_nonce = wp_create_nonce( 'miaalo_fetch_nonce' );

		wp_register_script( 'miaalo-wpforms-admin', false, array(), Plugin::VERSION, true );
		wp_enqueue_script( 'miaalo-wpforms-admin' );
		wp_localize_script(
			'miaalo-wpforms-admin',
			'miaaloAdminConfig',
			array(
				'optKey'    => Plugin::OPTION_KEY,
				'nonce'     => $fetch_nonce,
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'connCount' => count( $connections ),
				'forms'     => $forms,
			)
		);
		wp_add_inline_script( 'miaalo-wpforms-admin', $this->get_admin_js() );
	}

	public function ajax_fetch_form_fields() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'miaalo-connector' ) ), 403 );
		}

		check_ajax_referer( 'miaalo_fetch_nonce', 'nonce' );

		$form_source = isset( $_POST['form_id'] ) ? sanitize_text_field( wp_unslash( $_POST['form_id'] ) ) : '';
		$mode        = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'fetch';
		$conn_idx    = isset( $_POST['conn_idx'] ) ? absint( wp_unslash( $_POST['conn_idx'] ) ) : 0;
		$settings    = get_option( Plugin::OPTION_KEY, array() );
		$connections = $this->get_connections_for_ui( $settings );
		$cur_conn    = $connections[ $conn_idx ] ?? array();
		$cur_source  = $cur_conn['form_source'] ?? '';
		$existing    = ( 'update' === $mode && ! empty( $cur_conn['field_mappings'] ) && $cur_source === $form_source )
			? $cur_conn['field_mappings']
			: array();

		$result = $this->inspector->extract_form_mappings( $form_source, $existing );
		if ( empty( $result['success'] ) ) {
			wp_send_json_error( $result, 400 );
		}

		wp_send_json_success( $result );
	}

	public function sanitize_settings( $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return get_option( Plugin::OPTION_KEY, array() );
		}

		if ( ! is_array( $input ) ) {
			$input = array();
		}

		$existing = get_option( Plugin::OPTION_KEY, array() );
		$clean    = array();

		$clean['enabled']              = ! empty( $input['enabled'] ) ? 1 : 0;
		$clean['smart_fallback']       = ! empty( $input['smart_fallback'] ) ? 1 : 0;
		$clean['auto_retry']           = ! empty( $input['auto_retry'] ) ? 1 : 0;
		$clean['alert_on_failure']     = ! empty( $input['alert_on_failure'] ) ? 1 : 0;
		$clean['phone_prefix_91']      = ! empty( $input['phone_prefix_91'] ) ? 1 : 0;
		$clean['spam_enabled']         = isset( $input['spam_enabled'] ) ? ( ! empty( $input['spam_enabled'] ) ? 1 : 0 ) : ( ! empty( $existing['spam_enabled'] ) ? 1 : 0 );
		$clean['spam_block_urls']      = ! empty( $input['spam_block_urls'] ) ? 1 : 0;
		$clean['spam_block_pitches']   = ! empty( $input['spam_block_pitches'] ) ? 1 : 0;
		$clean['spam_block_keywords']  = ! empty( $input['spam_block_keywords'] ) ? 1 : 0;
		$clean['spam_use_wp_keys']     = ! empty( $input['spam_use_wp_keys'] ) ? 1 : 0;
		$clean['spam_frontend_guard']  = ! empty( $input['spam_frontend_guard'] ) ? 1 : 0;
		$allowed_cooldowns             = array( 0, 30, 60, 300, 900 );
		$cooldown                      = isset( $input['spam_cooldown_sec'] ) ? absint( $input['spam_cooldown_sec'] ) : 60;
		$clean['spam_cooldown_sec']    = in_array( $cooldown, $allowed_cooldowns, true ) ? $cooldown : 60;
		$clean['spam_custom_keywords'] = isset( $input['spam_custom_keywords'] ) ? sanitize_textarea_field( (string) $input['spam_custom_keywords'] ) : '';
		$clean['endpoint_url']         = isset( $input['endpoint_url'] ) ? esc_url_raw( trim( (string) $input['endpoint_url'] ) ) : '';

		$timeout          = isset( $input['timeout'] ) ? absint( $input['timeout'] ) : 10;
		$clean['timeout'] = ( $timeout >= 5 && $timeout <= 20 ) ? $timeout : 10;

		$new_key = isset( $input['new_api_key'] ) ? trim( (string) $input['new_api_key'] ) : '';
		if ( '' !== $new_key ) {
			$clean['api_key_encrypted'] = Crypto::encrypt( $new_key );
			$clean['api_key_hint']      = Crypto::mask_key( $new_key );
		} else {
			$clean['api_key_encrypted'] = $existing['api_key_encrypted'] ?? '';
			$clean['api_key_hint']      = $existing['api_key_hint'] ?? '';
		}

		$connections     = array();
		$allowed_formats = array( 'text', 'digits', 'email', 'textarea', 'number' );

		if ( isset( $input['form_connections'] ) && is_array( $input['form_connections'] ) ) {
			foreach ( $input['form_connections'] as $conn ) {
				if ( ! is_array( $conn ) ) {
					continue;
				}
				$source   = isset( $conn['form_source'] ) ? sanitize_text_field( (string) $conn['form_source'] ) : 'all';
				$enabled  = ! empty( $conn['enabled'] ) ? 1 : 0;
				$mappings = array();

				if ( isset( $conn['field_mappings'] ) && is_array( $conn['field_mappings'] ) ) {
					foreach ( $conn['field_mappings'] as $row ) {
						$pkey     = isset( $row['payload_key'] ) ? sanitize_key( $row['payload_key'] ) : '';
						$fid      = isset( $row['field_id'] ) ? strtolower( sanitize_text_field( trim( (string) $row['field_id'] ) ) ) : '';
						$format   = isset( $row['format'] ) && in_array( $row['format'], $allowed_formats, true ) ? $row['format'] : 'text';
						$required = ! empty( $row['required'] ) ? 1 : 0;
						$label    = isset( $row['field_label'] ) ? sanitize_text_field( $row['field_label'] ) : '';

						if ( '' !== $pkey && '' !== $fid ) {
							$mappings[] = array(
								'field_id'    => $fid,
								'field_label' => $label,
								'payload_key' => $pkey,
								'format'      => $format,
								'required'    => $required,
							);
						}
					}
				}

				$connections[] = array(
					'enabled'        => $enabled,
					'form_source'    => $source,
					'field_mappings' => $mappings,
				);
			}
		}

		if ( empty( $connections ) ) {
			$connections[] = array(
				'enabled'        => 1,
				'form_source'    => 'all',
				'field_mappings' => array(),
			);
		}

		$clean['form_connections'] = $connections;
		return $clean;
	}

	public function handle_test_submission() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'miaalo-connector' ) );
		}

		check_admin_referer( 'miaalo_wpforms_test_action', 'miaalo_wpforms_test_nonce' );

		$rate_key = 'miaalo_test_rl_' . get_current_user_id();
		if ( get_transient( $rate_key ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'        => Plugin::SLUG,
						'miaalo_test' => 'ratelimit',
					),
					admin_url( 'options-general.php' )
				)
			);
			exit;
		}
		set_transient( $rate_key, 1, 5 );

		$settings     = get_option( Plugin::OPTION_KEY, array() );
		$api_key      = Crypto::get_api_key( $settings );
		$endpoint_url = Crypto::get_endpoint_url( $settings );
		$timeout      = isset( $settings['timeout'] ) ? absint( $settings['timeout'] ) : 10;

		if ( '' === $api_key || '' === $endpoint_url ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'        => Plugin::SLUG,
						'miaalo_test' => 'missing',
					),
					admin_url( 'options-general.php' )
				)
			);
			exit;
		}

		$result = $this->sender->send_payload(
			$endpoint_url,
			array(
				'api_key' => $api_key,
				'name'    => 'Miaalo Connector Test',
				'phone'   => '919850830247',
				'email'   => 'info@fairshare.tech',
				'message' => 'Test ping from Miaalo WPForms Connector v' . Plugin::VERSION,
			),
			$timeout,
			0,
			0
		);

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => Plugin::SLUG,
					'miaalo_test' => $result['success'] ? 'ok' : 'fail',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	public function handle_clear_logs() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'miaalo-connector' ) );
		}

		check_admin_referer( 'miaalo_clear_logs_action', 'miaalo_clear_logs_nonce' );
		delete_option( Plugin::LOG_KEY );
		delete_option( Plugin::STATUS_KEY );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => Plugin::SLUG,
					'miaalo_tab' => 'logs',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	public function handle_toggle_spam() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'miaalo-connector' ) );
		}

		check_admin_referer( 'miaalo_toggle_spam_action', 'miaalo_toggle_spam_nonce' );

		$settings                 = get_option( Plugin::OPTION_KEY, array() );
		$new_state                = empty( $settings['spam_enabled'] ) ? 1 : 0;
		$settings['spam_enabled'] = $new_state;

		if ( 1 === $new_state ) {
			if ( ! isset( $settings['spam_block_urls'] ) ) {
				$settings['spam_block_urls'] = 1;
			}
			if ( ! isset( $settings['spam_block_pitches'] ) ) {
				$settings['spam_block_pitches'] = 1;
			}
			if ( ! isset( $settings['spam_block_keywords'] ) ) {
				$settings['spam_block_keywords'] = 1;
			}
			if ( ! isset( $settings['spam_use_wp_keys'] ) ) {
				$settings['spam_use_wp_keys'] = 1;
			}
			if ( ! isset( $settings['spam_frontend_guard'] ) ) {
				$settings['spam_frontend_guard'] = 1;
			}
			if ( ! isset( $settings['spam_cooldown_sec'] ) ) {
				$settings['spam_cooldown_sec'] = 60;
			}
		}

		update_option( Plugin::OPTION_KEY, $settings, false );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => Plugin::SLUG,
					'miaalo_tab'  => 'antispam',
					'miaalo_spam' => $new_state ? 'enabled' : 'disabled',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	public function handle_clear_spam_logs() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'miaalo-connector' ) );
		}

		check_admin_referer( 'miaalo_clear_spam_logs_action', 'miaalo_clear_spam_logs_nonce' );
		delete_option( Plugin::SPAM_LOG_KEY );
		delete_option( Plugin::SPAM_COUNT_KEY );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => Plugin::SLUG,
					'miaalo_tab'  => 'antispam',
					'miaalo_spam' => 'cleared',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	private function get_connections_for_ui( array $settings ) {
		if ( ! empty( $settings['form_connections'] ) && is_array( $settings['form_connections'] ) ) {
			return array_values( $settings['form_connections'] );
		}

		$selected_form = ! empty( $settings['form_source'] )
			? (string) $settings['form_source']
			: ( ! empty( $settings['form_id'] ) ? 'wpforms:' . absint( $settings['form_id'] ) : 'all' );
		$mappings      = ! empty( $settings['field_mappings'] ) && is_array( $settings['field_mappings'] )
			? $settings['field_mappings']
			: array();

		return array(
			array(
				'enabled'        => 1,
				'form_source'    => $selected_form,
				'field_mappings' => $mappings,
			),
		);
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings      = get_option( Plugin::OPTION_KEY, array() );
		$last_status   = get_option( Plugin::STATUS_KEY, array() );
		$logs          = get_option( Plugin::LOG_KEY, array() );
		$spam_logs     = get_option( Plugin::SPAM_LOG_KEY, array() );
		$spam_count    = absint( get_option( Plugin::SPAM_COUNT_KEY, 0 ) );
		$spam_enabled  = ! empty( $settings['spam_enabled'] );
		$queue         = get_option( Plugin::QUEUE_KEY, array() );
		$queue_count   = is_array( $queue ) ? count( $queue ) : 0;
		$has_const_key = defined( 'MIAALO_API_KEY' ) && '' !== trim( (string) MIAALO_API_KEY );
		$has_const_url = defined( 'MIAALO_ENDPOINT_URL' ) && '' !== trim( (string) MIAALO_ENDPOINT_URL );
		$forms         = $this->inspector->get_available_forms();
		$connections   = $this->get_connections_for_ui( $settings );
		$cipher_label  = Crypto::get_cipher_label();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice after redirect.
		$test_notice   = isset( $_GET['miaalo_test'] ) ? sanitize_key( wp_unslash( $_GET['miaalo_test'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice after redirect.
		$spam_notice   = isset( $_GET['miaalo_spam'] ) ? sanitize_key( wp_unslash( $_GET['miaalo_spam'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only active tab selection after redirect.
		$active_tab    = isset( $_GET['miaalo_tab'] ) ? sanitize_key( wp_unslash( $_GET['miaalo_tab'] ) ) : 'mapping';
		if ( ! in_array( $active_tab, array( 'mapping', 'antispam', 'maintenance', 'logs' ), true ) ) {
			$active_tab = 'mapping';
		}
		?>
		<div id="miaalo-v5-app" class="wrap">
			<div class="miaalo-v5-shell">
				<div class="miaalo-v5-topbar">
					<div class="miaalo-v5-brand">
						<div class="miaalo-v5-logo">M</div>
						<div>
							<h1 class="miaalo-v5-title"><?php esc_html_e( 'Miaalo Connector', 'miaalo-connector' ); ?></h1>
							<p class="miaalo-v5-sub"><?php esc_html_e( 'Zero-maintenance multi-form to API bridge with AES-256-GCM encryption & Anti-Spam Shield.', 'miaalo-connector' ); ?></p>
						</div>
					</div>
					<div class="miaalo-v5-badges">
						<span class="miaalo-v5-badge">v<?php echo esc_html( Plugin::VERSION ); ?></span>
						<span class="miaalo-v5-badge-ok"><?php esc_html_e( 'Self-Healing Active', 'miaalo-connector' ); ?></span>
						<?php if ( $spam_enabled ) : ?>
							<span class="miaalo-v5-badge-ok"><?php esc_html_e( 'Anti-Spam On', 'miaalo-connector' ); ?></span>
						<?php endif; ?>
					</div>
				</div>

				<?php if ( '' !== $test_notice ) : ?>
					<?php if ( 'ok' === $test_notice ) : ?>
						<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Test submission delivered to your endpoint successfully.', 'miaalo-connector' ); ?></p></div>
					<?php elseif ( 'missing' === $test_notice ) : ?>
						<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Enter and save your custom Endpoint URL and API Key before testing.', 'miaalo-connector' ); ?></p></div>
					<?php elseif ( 'ratelimit' === $test_notice ) : ?>
						<div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'Please wait 5 seconds between test submissions.', 'miaalo-connector' ); ?></p></div>
					<?php else : ?>
						<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Test submission failed. Check the Activity Log tab for details.', 'miaalo-connector' ); ?></p></div>
					<?php endif; ?>
				<?php endif; ?>

				<?php if ( '' !== $spam_notice ) : ?>
					<?php if ( 'enabled' === $spam_notice ) : ?>
						<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Anti-Spam Shield is now active. Spam and link submissions will be blocked before consuming API credits.', 'miaalo-connector' ); ?></p></div>
					<?php elseif ( 'disabled' === $spam_notice ) : ?>
						<div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'Anti-Spam Shield has been disabled for this website.', 'miaalo-connector' ); ?></p></div>
					<?php elseif ( 'cleared' === $spam_notice ) : ?>
						<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Blocked spam log cleared.', 'miaalo-connector' ); ?></p></div>
					<?php endif; ?>
				<?php endif; ?>

				<div class="miaalo-v5-sec-grid">
					<div class="miaalo-v5-sec-box">
						<div class="miaalo-v5-sec-k"><?php esc_html_e( 'Encryption', 'miaalo-connector' ); ?></div>
						<div class="miaalo-v5-sec-v"><?php echo esc_html( $cipher_label ); ?></div>
					</div>
					<div class="miaalo-v5-sec-box">
						<div class="miaalo-v5-sec-k"><?php esc_html_e( 'Anti-Spam Shield', 'miaalo-connector' ); ?></div>
						<div class="miaalo-v5-sec-v">
							<?php if ( $spam_enabled ) : ?>
								<?php /* translators: %d: Number of blocked spam submissions */ ?>
								<span style="color:#36b37e;"><?php echo esc_html( sprintf( __( 'On (%d Blocked)', 'miaalo-connector' ), (int) $spam_count ) ); ?></span>
							<?php else : ?>
								<span style="color:#6b778c;"><?php esc_html_e( 'Off', 'miaalo-connector' ); ?></span>
							<?php endif; ?>
						</div>
					</div>
					<div class="miaalo-v5-sec-box">
						<div class="miaalo-v5-sec-k"><?php esc_html_e( 'Auto-Retry Queue', 'miaalo-connector' ); ?></div>
						<div class="miaalo-v5-sec-v"><?php echo esc_html( sprintf( '%d Queued', (int) $queue_count ) ); ?></div>
					</div>
					<div class="miaalo-v5-sec-box">
						<div class="miaalo-v5-sec-k"><?php esc_html_e( 'Last Sync', 'miaalo-connector' ); ?></div>
						<div class="miaalo-v5-sec-v">
							<?php
							if ( ! empty( $last_status ) ) {
								echo ! empty( $last_status['success'] ) ? '<span style="color:#36b37e;">HTTP 200 OK</span>' : '<span style="color:#de350b;">Error</span>';
							} else {
								esc_html_e( 'Idle', 'miaalo-connector' );
							}
							?>
						</div>
					</div>
				</div>

				<div class="miaalo-v5-tabs" role="tablist">
					<button type="button" class="miaalo-v5-tab <?php echo 'mapping' === $active_tab ? 'is-active' : ''; ?>" data-tab="mapping"><?php esc_html_e( 'Connection & Mapping', 'miaalo-connector' ); ?></button>
					<button type="button" class="miaalo-v5-tab <?php echo 'antispam' === $active_tab ? 'is-active' : ''; ?>" data-tab="antispam">
						<?php esc_html_e( 'Anti-Spam Shield', 'miaalo-connector' ); ?>
						<?php if ( ! empty( $spam_logs ) && is_array( $spam_logs ) ) : ?>
							<span class="miaalo-v5-tab-count"><?php echo (int) count( $spam_logs ); ?></span>
						<?php endif; ?>
					</button>
					<button type="button" class="miaalo-v5-tab <?php echo 'maintenance' === $active_tab ? 'is-active' : ''; ?>" data-tab="maintenance"><?php esc_html_e( 'Zero-Maintenance & Self-Healing', 'miaalo-connector' ); ?></button>
					<button type="button" class="miaalo-v5-tab <?php echo 'logs' === $active_tab ? 'is-active' : ''; ?>" data-tab="logs"><?php esc_html_e( 'Activity Log & Test', 'miaalo-connector' ); ?></button>
				</div>

				<div class="miaalo-v5-panel <?php echo 'antispam' === $active_tab ? 'is-active' : ''; ?>" data-panel="antispam">
					<div class="miaalo-v5-card">
						<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
							<div>
								<div style="display:flex; align-items:center; gap:10px; margin-bottom:4px;">
									<h2 class="miaalo-v5-card-title" style="margin:0;"><?php esc_html_e( 'Anti-Spam Shield Activation', 'miaalo-connector' ); ?></h2>
									<span class="miaalo-v5-pill <?php echo $spam_enabled ? 'miaalo-v5-ok' : 'miaalo-v5-muted'; ?>">
										<?php echo $spam_enabled ? esc_html__( 'Active', 'miaalo-connector' ) : esc_html__( 'Disabled', 'miaalo-connector' ); ?>
									</span>
								</div>
								<p class="miaalo-v5-card-sub" style="margin:0;">
									<?php
									/* translators: %d: Total blocked spam submissions (API credits saved) */
									echo esc_html( sprintf( __( 'Enable or disable Anti-Spam Shield for this website anytime. Total blocked so far: %d (API credits saved).', 'miaalo-connector' ), (int) $spam_count ) );
									?>
								</p>
							</div>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="miaalo_toggle_spam" />
								<?php wp_nonce_field( 'miaalo_toggle_spam_action', 'miaalo_toggle_spam_nonce' ); ?>
								<button type="submit" class="<?php echo $spam_enabled ? 'miaalo-v5-btn-danger' : 'miaalo-v5-btn-primary'; ?>">
									<?php echo $spam_enabled ? esc_html__( 'Disable Anti-Spam Shield', 'miaalo-connector' ) : esc_html__( 'Enable Anti-Spam Shield', 'miaalo-connector' ); ?>
								</button>
							</form>
						</div>
					</div>
				</div>

				<form method="post" action="options.php">
					<?php settings_fields( 'miaalo_wpforms_v5_group' ); ?>

					<div class="miaalo-v5-panel <?php echo 'mapping' === $active_tab ? 'is-active' : ''; ?>" data-panel="mapping">
						<div class="miaalo-v5-card">
							<h2 class="miaalo-v5-card-title"><?php esc_html_e( '1. Custom Endpoint & API Key', 'miaalo-connector' ); ?></h2>
							<p class="miaalo-v5-card-sub"><?php esc_html_e( "Enter this website's unique HTTPS endpoint URL and API key. No hardcoded domains.", 'miaalo-connector' ); ?></p>

							<div class="miaalo-v5-grid-2">
								<div class="miaalo-v5-field">
									<label for="miaalo-endpoint-url"><?php esc_html_e( 'URL Endpoint', 'miaalo-connector' ); ?></label>
									<?php if ( $has_const_url ) : ?>
										<input id="miaalo-endpoint-url" type="url" value="<?php echo esc_attr( MIAALO_ENDPOINT_URL ); ?>" disabled />
										<div class="miaalo-v5-hint"><?php esc_html_e( 'Locked via MIAALO_ENDPOINT_URL in wp-config.php.', 'miaalo-connector' ); ?></div>
									<?php else : ?>
										<input id="miaalo-endpoint-url" type="url" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[endpoint_url]" value="<?php echo esc_attr( $settings['endpoint_url'] ?? '' ); ?>" placeholder="https://your-unique-endpoint.com/api/..." required />
										<div class="miaalo-v5-hint"><?php esc_html_e( 'Must use https://. Protected by WordPress SSRF validation.', 'miaalo-connector' ); ?></div>
									<?php endif; ?>
								</div>

								<div class="miaalo-v5-field">
									<label for="miaalo-api-key"><?php esc_html_e( 'API Key', 'miaalo-connector' ); ?></label>
									<?php if ( $has_const_key ) : ?>
										<input id="miaalo-api-key" type="text" value="<?php esc_attr_e( 'Locked via MIAALO_API_KEY in wp-config.php', 'miaalo-connector' ); ?>" disabled />
										<div class="miaalo-v5-hint"><?php esc_html_e( 'Zero-DB mode active.', 'miaalo-connector' ); ?></div>
									<?php else : ?>
										<input id="miaalo-api-key" type="password" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[new_api_key]" value="" placeholder="<?php echo ! empty( $settings['api_key_hint'] ) ? esc_attr( 'Saved: ' . $settings['api_key_hint'] . ' (leave blank to keep)' ) : esc_attr__( 'Paste your API Key', 'miaalo-connector' ); ?>" autocomplete="new-password" />
										<div class="miaalo-v5-hint"><?php esc_html_e( 'Encrypted at rest with AES-256-GCM.', 'miaalo-connector' ); ?></div>
									<?php endif; ?>
								</div>
							</div>

							<div class="miaalo-v5-toggle">
								<label>
									<input type="checkbox" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[enabled]" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?> />
									<strong><?php esc_html_e( 'Active', 'miaalo-connector' ); ?></strong> &mdash; <?php esc_html_e( 'Forward submissions from the selected form automatically.', 'miaalo-connector' ); ?>
								</label>
							</div>
						</div>

						<div id="miaalo-connections-list">
							<?php foreach ( $connections as $conn_idx => $conn ) : ?>
								<?php
								$conn_source   = isset( $conn['form_source'] ) ? (string) $conn['form_source'] : 'all';
								$conn_mappings = ! empty( $conn['field_mappings'] ) && is_array( $conn['field_mappings'] ) ? $conn['field_mappings'] : array();
								$conn_enabled  = ! isset( $conn['enabled'] ) || ! empty( $conn['enabled'] );
								?>
								<div class="miaalo-v5-card miaalo-conn-card" data-conn-idx="<?php echo (int) $conn_idx; ?>">
									<div class="miaalo-conn-head">
										<?php /* translators: %d: Form connection number (1, 2, 3...) */ ?>
										<h2 class="miaalo-v5-card-title miaalo-conn-title"><?php echo esc_html( sprintf( __( 'Form Connection #%d', 'miaalo-connector' ), (int) $conn_idx + 1 ) ); ?></h2>
										<div class="miaalo-conn-actions">
											<label style="font-size:13.5px; font-weight:600;">
												<input type="checkbox" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[form_connections][<?php echo (int) $conn_idx; ?>][enabled]" value="1" <?php checked( $conn_enabled ); ?> />
												<?php esc_html_e( 'Enabled', 'miaalo-connector' ); ?>
											</label>
											<button type="button" class="miaalo-v5-btn-secondary miaalo-remove-conn" style="height:32px !important; line-height:30px !important; padding:0 12px !important; font-size:12.5px !important;"><?php esc_html_e( 'Remove Form', 'miaalo-connector' ); ?></button>
										</div>
									</div>
									<p class="miaalo-v5-card-sub"><?php esc_html_e( 'Select a form and click Fetch & Auto-Map, or Re-retrieve & Update after editing the form. Shares the Endpoint URL & API Key above.', 'miaalo-connector' ); ?></p>

									<div class="miaalo-v5-form-bar">
										<select class="miaalo-form-select" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[form_connections][<?php echo (int) $conn_idx; ?>][form_source]">
											<option value="all" <?php selected( $conn_source, 'all' ); ?>><?php esc_html_e( '★ All Forms (Auto-Detect & Forward Any Form)', 'miaalo-connector' ); ?></option>
											<?php foreach ( $forms as $f ) : ?>
												<option value="<?php echo esc_attr( $f['source'] ); ?>" <?php selected( $conn_source, $f['source'] ); ?>>
													<?php echo esc_html( $f['title'] ); ?>
												</option>
											<?php endforeach; ?>
										</select>

										<button type="button" class="miaalo-v5-btn-primary miaalo-btn-fetch"><?php esc_html_e( 'Fetch & Auto-Map', 'miaalo-connector' ); ?></button>
										<button type="button" class="miaalo-v5-btn-secondary miaalo-btn-update"><?php esc_html_e( 'Re-retrieve & Update', 'miaalo-connector' ); ?></button>
									</div>

									<div class="miaalo-fetch-msg" aria-live="polite"></div>

									<table class="miaalo-v5-table miaalo-mapping-table">
										<thead>
											<tr>
												<th style="width: 24%;"><?php esc_html_e( 'Form Field', 'miaalo-connector' ); ?></th>
												<th style="width: 10%;"><?php esc_html_e( 'ID', 'miaalo-connector' ); ?></th>
												<th style="width: 24%;"><?php esc_html_e( 'JSON Key', 'miaalo-connector' ); ?></th>
												<th style="width: 24%;"><?php esc_html_e( 'Sanitization', 'miaalo-connector' ); ?></th>
												<th style="width: 8%; text-align:center;"><?php esc_html_e( 'Req.', 'miaalo-connector' ); ?></th>
												<th style="width: 10%; text-align:center;"><?php esc_html_e( 'Remove', 'miaalo-connector' ); ?></th>
											</tr>
										</thead>
										<tbody>
											<?php if ( empty( $conn_mappings ) ) : ?>
												<tr class="miaalo-empty-row">
													<td colspan="6" style="text-align:center; padding:24px; color:#6b778c;">
														<?php esc_html_e( 'Select a form above and click "Fetch & Auto-Map" to load its fields.', 'miaalo-connector' ); ?>
													</td>
												</tr>
											<?php else : ?>
												<?php foreach ( $conn_mappings as $idx => $row ) : ?>
													<tr>
														<td><input type="text" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[form_connections][<?php echo (int) $conn_idx; ?>][field_mappings][<?php echo (int) $idx; ?>][field_label]" value="<?php echo esc_attr( $row['field_label'] ?? ( 'Field ' . (string) $row['field_id'] ) ); ?>" /></td>
														<td><input type="text" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[form_connections][<?php echo (int) $conn_idx; ?>][field_mappings][<?php echo (int) $idx; ?>][field_id]" value="<?php echo esc_attr( (string) $row['field_id'] ); ?>" required /></td>
														<td><input type="text" class="miaalo-json-key-input" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[form_connections][<?php echo (int) $conn_idx; ?>][field_mappings][<?php echo (int) $idx; ?>][payload_key]" value="<?php echo esc_attr( $row['payload_key'] ); ?>" required /></td>
														<td>
															<select name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[form_connections][<?php echo (int) $conn_idx; ?>][field_mappings][<?php echo (int) $idx; ?>][format]">
																<option value="text" <?php selected( $row['format'], 'text' ); ?>><?php esc_html_e( 'Text', 'miaalo-connector' ); ?></option>
																<option value="digits" <?php selected( $row['format'], 'digits' ); ?>><?php esc_html_e( 'Phone (Digits Only)', 'miaalo-connector' ); ?></option>
																<option value="email" <?php selected( $row['format'], 'email' ); ?>><?php esc_html_e( 'Email', 'miaalo-connector' ); ?></option>
																<option value="textarea" <?php selected( $row['format'], 'textarea' ); ?>><?php esc_html_e( 'Textarea / Message', 'miaalo-connector' ); ?></option>
																<option value="number" <?php selected( $row['format'], 'number' ); ?>><?php esc_html_e( 'Number', 'miaalo-connector' ); ?></option>
															</select>
														</td>
														<td style="text-align:center;"><input type="checkbox" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[form_connections][<?php echo (int) $conn_idx; ?>][field_mappings][<?php echo (int) $idx; ?>][required]" value="1" <?php checked( ! empty( $row['required'] ) ); ?> /></td>
														<td style="text-align:center;"><button type="button" class="miaalo-v5-remove" aria-label="Remove">&times;</button></td>
													</tr>
												<?php endforeach; ?>
											<?php endif; ?>
										</tbody>
									</table>

									<div class="miaalo-v5-preview miaalo-json-preview"></div>

									<div class="miaalo-v5-footer">
										<button type="button" class="miaalo-v5-btn-secondary miaalo-add-row"><?php esc_html_e( '+ Add Custom Row', 'miaalo-connector' ); ?></button>
									</div>
								</div>
							<?php endforeach; ?>
						</div>

						<div class="miaalo-v5-card" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
							<button type="button" class="miaalo-v5-btn-secondary" id="miaalo-add-connection"><?php esc_html_e( '+ Add Another Form', 'miaalo-connector' ); ?></button>
							<button type="submit" class="miaalo-v5-btn-primary"><?php esc_html_e( 'Save All Settings', 'miaalo-connector' ); ?></button>
						</div>
					</div>

					<div class="miaalo-v5-panel <?php echo 'antispam' === $active_tab ? 'is-active' : ''; ?>" data-panel="antispam">
						<div class="miaalo-v5-card">
							<h2 class="miaalo-v5-card-title"><?php esc_html_e( 'Anti-Spam Protection Rules', 'miaalo-connector' ); ?></h2>
							<p class="miaalo-v5-card-sub"><?php esc_html_e( 'Customize which spam, link, and bot submissions are stopped before calling Miaalo (saving API credits).', 'miaalo-connector' ); ?></p>

							<p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[spam_block_urls]" value="1" <?php checked( ! isset( $settings['spam_block_urls'] ) || ! empty( $settings['spam_block_urls'] ) ); ?> />
									<strong><?php esc_html_e( 'Block Links & URLs (Server-Side)', 'miaalo-connector' ); ?></strong>
								</label>
							</p>
							<p class="miaalo-v5-hint" style="margin-bottom:16px;"><?php esc_html_e( 'Blocks submissions containing http://, https://, www., HTML links, shorteners (bit.ly, t.me, wa.me), or bare domains in non-email fields.', 'miaalo-connector' ); ?></p>

							<p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[spam_frontend_guard]" value="1" <?php checked( ! isset( $settings['spam_frontend_guard'] ) || ! empty( $settings['spam_frontend_guard'] ) ); ?> />
									<strong><?php esc_html_e( 'Block Pasting Links on Frontend Forms', 'miaalo-connector' ); ?></strong>
								</label>
							</p>
							<p class="miaalo-v5-hint" style="margin-bottom:16px;"><?php esc_html_e( 'Prevents visitors from pasting URLs into form text/message boxes and shows an inline warning before submission.', 'miaalo-connector' ); ?></p>

							<p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[spam_block_pitches]" value="1" <?php checked( ! isset( $settings['spam_block_pitches'] ) || ! empty( $settings['spam_block_pitches'] ) ); ?> />
									<strong><?php esc_html_e( 'Block Cold-Outreach & AI/SEO Sales Pitches (Smart Scoring)', 'miaalo-connector' ); ?></strong>
								</label>
							</p>
							<p class="miaalo-v5-hint" style="margin-bottom:16px;"><?php esc_html_e( 'Catches modern link-free bot pitches (e.g. AI/SEO audit offers, "reply list/yes for the link", unsolicited store/website pitches) when 2+ spam signals match.', 'miaalo-connector' ); ?></p>

							<p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[spam_block_keywords]" value="1" <?php checked( ! isset( $settings['spam_block_keywords'] ) || ! empty( $settings['spam_block_keywords'] ) ); ?> />
									<strong><?php esc_html_e( 'Block Common Bot & Spam Keywords', 'miaalo-connector' ); ?></strong>
								</label>
							</p>
							<p class="miaalo-v5-hint" style="margin-bottom:16px;"><?php esc_html_e( 'Blocks SEO/backlink pitches, crypto/casino scams, and automated marketing blasts.', 'miaalo-connector' ); ?></p>

							<p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[spam_use_wp_keys]" value="1" <?php checked( ! isset( $settings['spam_use_wp_keys'] ) || ! empty( $settings['spam_use_wp_keys'] ) ); ?> />
									<strong><?php esc_html_e( 'Also Match WordPress Disallowed Comment Keys', 'miaalo-connector' ); ?></strong>
								</label>
							</p>
							<p class="miaalo-v5-hint" style="margin-bottom:16px;"><?php esc_html_e( 'Uses your existing WordPress Settings -> Discussion -> Disallowed Comment Keys list.', 'miaalo-connector' ); ?></p>

							<div class="miaalo-v5-grid-2" style="margin-top:16px;">
								<div class="miaalo-v5-field">
									<label for="miaalo-spam-cooldown"><?php esc_html_e( 'Duplicate / Flood Cooldown', 'miaalo-connector' ); ?></label>
									<select id="miaalo-spam-cooldown" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[spam_cooldown_sec]">
										<?php
										$cooldown_options = array(
											0   => __( 'Off (Allow Immediate Repeat)', 'miaalo-connector' ),
											30  => __( '30 Seconds', 'miaalo-connector' ),
											60  => __( '60 Seconds (Recommended)', 'miaalo-connector' ),
											300 => __( '5 Minutes', 'miaalo-connector' ),
											900 => __( '15 Minutes', 'miaalo-connector' ),
										);
										$cur_cooldown = isset( $settings['spam_cooldown_sec'] ) ? absint( $settings['spam_cooldown_sec'] ) : 60;
										foreach ( $cooldown_options as $sec => $label ) :
											?>
											<option value="<?php echo (int) $sec; ?>" <?php selected( $cur_cooldown, $sec ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
									<div class="miaalo-v5-hint"><?php esc_html_e( 'Blocks identical repeat messages from the same phone/email/IP within the cooldown window, or 4+ rapid burst submissions within 2 minutes.', 'miaalo-connector' ); ?></div>
								</div>

								<div class="miaalo-v5-field">
									<label for="miaalo-spam-keywords"><?php esc_html_e( 'Custom Blocked Keywords (Optional)', 'miaalo-connector' ); ?></label>
									<textarea id="miaalo-spam-keywords" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[spam_custom_keywords]" rows="3" placeholder="e.g. seo agency, buy leads, telegram" style="width:100%; padding:9px 12px; border:1px solid #bfc7d5; border-radius:4px; font-size:13.5px;"><?php echo esc_textarea( $settings['spam_custom_keywords'] ?? '' ); ?></textarea>
									<div class="miaalo-v5-hint"><?php esc_html_e( 'Separate keywords with commas or new lines (case-insensitive).', 'miaalo-connector' ); ?></div>
								</div>
							</div>

							<div class="miaalo-v5-footer">
								<span></span>
								<button type="submit" class="miaalo-v5-btn-primary"><?php esc_html_e( 'Save Anti-Spam Rules', 'miaalo-connector' ); ?></button>
							</div>
						</div>
					</div>

					<div class="miaalo-v5-panel <?php echo 'maintenance' === $active_tab ? 'is-active' : ''; ?>" data-panel="maintenance">
						<div class="miaalo-v5-card">
							<h2 class="miaalo-v5-card-title"><?php esc_html_e( 'Multi-Year Unattended Operation ("Set & Forget")', 'miaalo-connector' ); ?></h2>
							<p class="miaalo-v5-card-sub"><?php esc_html_e( 'Engineered to run for 3+ years without manual intervention, database bloat, or broken field IDs.', 'miaalo-connector' ); ?></p>

							<p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[smart_fallback]" value="1" <?php checked( ! isset( $settings['smart_fallback'] ) || ! empty( $settings['smart_fallback'] ) ); ?> />
									<strong><?php esc_html_e( 'Self-Healing Smart Field Fallback', 'miaalo-connector' ); ?></strong>
								</label>
							</p>
							<p class="miaalo-v5-hint" style="margin-bottom:16px;"><?php esc_html_e( 'If someone edits the form months later and deletes/recreates a field with a new ID, automatically match fields by type/label so leads are never lost.', 'miaalo-connector' ); ?></p>

							<p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[auto_retry]" value="1" <?php checked( ! isset( $settings['auto_retry'] ) || ! empty( $settings['auto_retry'] ) ); ?> />
									<strong><?php esc_html_e( 'Encrypted Background Auto-Retry Queue (WP-Cron)', 'miaalo-connector' ); ?></strong>
								</label>
							</p>
							<p class="miaalo-v5-hint" style="margin-bottom:16px;"><?php esc_html_e( 'If the receiving server has a temporary outage or timeout, encrypts the lead with AES-256-GCM and retries up to 3 times automatically.', 'miaalo-connector' ); ?></p>

							<p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[alert_on_failure]" value="1" <?php checked( ! isset( $settings['alert_on_failure'] ) || ! empty( $settings['alert_on_failure'] ) ); ?> />
									<strong><?php esc_html_e( 'Admin Email Alert on Persistent Endpoint Failure', 'miaalo-connector' ); ?></strong>
								</label>
							</p>
							<p class="miaalo-v5-hint" style="margin-bottom:16px;"><?php esc_html_e( 'Sends at most 1 alert per 24 hours to the site admin email if a lead still fails after all 3 retry attempts.', 'miaalo-connector' ); ?></p>

							<p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[phone_prefix_91]" value="1" <?php checked( ! empty( $settings['phone_prefix_91'] ) ); ?> />
									<strong><?php esc_html_e( 'Auto-prepend "91" to 10-digit phone numbers', 'miaalo-connector' ); ?></strong>
								</label>
							</p>
							<p class="miaalo-v5-hint" style="margin-bottom:18px;"><?php esc_html_e( 'Converts 10-digit Indian mobile numbers to 91XXXXXXXXXX automatically.', 'miaalo-connector' ); ?></p>

							<div class="miaalo-v5-field" style="max-width: 260px;">
								<label for="miaalo-timeout"><?php esc_html_e( 'HTTP Timeout (Seconds)', 'miaalo-connector' ); ?></label>
								<select id="miaalo-timeout" name="<?php echo esc_attr( Plugin::OPTION_KEY ); ?>[timeout]">
									<?php foreach ( array( 5, 8, 10, 15, 20 ) as $sec ) : ?>
										<option value="<?php echo (int) $sec; ?>" <?php selected( absint( $settings['timeout'] ?? 10 ), $sec ); ?>>
											<?php echo esc_html( $sec . ' seconds' ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>

							<div class="miaalo-v5-footer">
								<span></span>
								<button type="submit" class="miaalo-v5-btn-primary"><?php esc_html_e( 'Save Settings', 'miaalo-connector' ); ?></button>
							</div>
						</div>
					</div>
				</form>

				<div class="miaalo-v5-panel <?php echo 'antispam' === $active_tab ? 'is-active' : ''; ?>" data-panel="antispam">
					<div class="miaalo-v5-card">
						<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
							<div>
								<h2 class="miaalo-v5-card-title"><?php esc_html_e( 'Blocked Spam Messages (Review Quarantine)', 'miaalo-connector' ); ?></h2>
								<p class="miaalo-v5-card-sub" style="margin:0;"><?php esc_html_e( 'Shows the last 50 blocked submissions with full field details so you can review them without spending Miaalo API credits.', 'miaalo-connector' ); ?></p>
							</div>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="miaalo_clear_spam_logs" />
								<?php wp_nonce_field( 'miaalo_clear_spam_logs_action', 'miaalo_clear_spam_logs_nonce' ); ?>
								<button type="submit" class="miaalo-v5-btn-secondary"><?php esc_html_e( 'Clear Blocked Spam', 'miaalo-connector' ); ?></button>
							</form>
						</div>

						<table class="miaalo-v5-table">
							<thead>
								<tr>
									<th style="width:17%;"><?php esc_html_e( 'Timestamp & IP', 'miaalo-connector' ); ?></th>
									<th style="width:16%;"><?php esc_html_e( 'Form / Source', 'miaalo-connector' ); ?></th>
									<th style="width:24%;"><?php esc_html_e( 'Block Reason', 'miaalo-connector' ); ?></th>
									<th style="width:43%;"><?php esc_html_e( 'Submitted Message & Details', 'miaalo-connector' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $spam_logs ) || ! is_array( $spam_logs ) ) : ?>
									<tr><td colspan="4" style="text-align:center; padding:24px; color:#6b778c;"><?php esc_html_e( 'No spam submissions blocked yet.', 'miaalo-connector' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( $spam_logs as $item ) : ?>
										<tr>
											<td style="vertical-align:top;">
												<div><?php echo esc_html( $item['timestamp'] ?? '' ); ?></div>
												<?php if ( ! empty( $item['ip'] ) ) : ?>
													<div class="miaalo-v5-hint" style="margin-top:3px;"><?php echo esc_html( $item['ip'] ); ?></div>
												<?php endif; ?>
											</td>
											<td style="vertical-align:top;">
												<strong><?php echo esc_html( strtoupper( (string) ( $item['provider'] ?? 'FORM' ) ) ); ?></strong>
												<?php if ( ! empty( $item['form_id'] ) ) : ?>
													<div class="miaalo-v5-hint" style="margin-top:3px;"><?php echo esc_html( sprintf( 'Form #%d', absint( $item['form_id'] ) ) ); ?></div>
												<?php endif; ?>
											</td>
											<td style="vertical-align:top;">
												<span class="miaalo-v5-pill miaalo-v5-err" style="white-space:normal; line-height:1.4;"><?php echo esc_html( $item['reason'] ?? '' ); ?></span>
											</td>
											<td style="vertical-align:top;">
												<?php if ( ! empty( $item['fields'] ) && is_array( $item['fields'] ) ) : ?>
													<div class="miaalo-spam-fields">
														<?php foreach ( $item['fields'] as $f ) : ?>
															<div class="miaalo-spam-field-row"><strong><?php echo esc_html( (string) ( $f['label'] ?? 'Field' ) ); ?>:</strong> <?php echo esc_html( (string) ( $f['value'] ?? '' ) ); ?></div>
														<?php endforeach; ?>
													</div>
												<?php else : ?>
													<span style="color:#6b778c;">&mdash;</span>
												<?php endif; ?>
											</td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>

				<div class="miaalo-v5-panel <?php echo 'logs' === $active_tab ? 'is-active' : ''; ?>" data-panel="logs">
					<div class="miaalo-v5-card">
						<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
							<div>
								<h2 class="miaalo-v5-card-title"><?php esc_html_e( 'Sync Activity Log (Auto-Pruned, PII-Free)', 'miaalo-connector' ); ?></h2>
								<p class="miaalo-v5-card-sub" style="margin:0;"><?php esc_html_e( 'Capped at 15 entries so your database never grows over multi-year use.', 'miaalo-connector' ); ?></p>
							</div>
							<div style="display:flex; gap:8px;">
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="miaalo_wpforms_test" />
									<?php wp_nonce_field( 'miaalo_wpforms_test_action', 'miaalo_wpforms_test_nonce' ); ?>
									<button type="submit" class="miaalo-v5-btn-primary"><?php esc_html_e( 'Send Test Submission', 'miaalo-connector' ); ?></button>
								</form>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="miaalo_wpforms_clear_logs" />
									<?php wp_nonce_field( 'miaalo_clear_logs_action', 'miaalo_clear_logs_nonce' ); ?>
									<button type="submit" class="miaalo-v5-btn-secondary"><?php esc_html_e( 'Clear Log', 'miaalo-connector' ); ?></button>
								</form>
							</div>
						</div>

						<table class="miaalo-v5-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Timestamp', 'miaalo-connector' ); ?></th>
									<th><?php esc_html_e( 'Form / Entry', 'miaalo-connector' ); ?></th>
									<th><?php esc_html_e( 'Status', 'miaalo-connector' ); ?></th>
									<th><?php esc_html_e( 'Response', 'miaalo-connector' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $logs ) || ! is_array( $logs ) ) : ?>
									<tr><td colspan="4" style="text-align:center; padding:24px; color:#6b778c;"><?php esc_html_e( 'No sync events recorded yet.', 'miaalo-connector' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( $logs as $item ) : ?>
										<tr>
											<td><?php echo esc_html( $item['timestamp'] ?? '' ); ?></td>
											<td><?php echo esc_html( ! empty( $item['form_id'] ) ? sprintf( 'Form #%d (Entry #%d)', absint( $item['form_id'] ), absint( $item['entry_id'] ?? 0 ) ) : 'Admin Test Ping' ); ?></td>
											<td>
												<span class="miaalo-v5-pill <?php echo ! empty( $item['success'] ) ? 'miaalo-v5-ok' : 'miaalo-v5-err'; ?>">
													<?php echo ! empty( $item['success'] ) ? esc_html__( 'Delivered', 'miaalo-connector' ) : esc_html__( 'Failed', 'miaalo-connector' ); ?>
												</span>
											</td>
											<td><?php echo esc_html( $item['message'] ?? '' ); ?></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
				<div class="miaalo-v5-org-footer" style="text-align:center; font-size:12.5px; color:#6b778c; padding-top:8px;">
					<?php esc_html_e( 'Built by', 'miaalo-connector' ); ?>
					<a href="<?php echo esc_url( 'https://fairshare.tech/' ); ?>" target="_blank" rel="noopener noreferrer" style="color:#0c66e4; text-decoration:none; font-weight:600;"><?php esc_html_e( 'FairShare IT Services', 'miaalo-connector' ); ?></a>
					&middot;
					<a href="<?php echo esc_url( 'https://miaalo.com/' ); ?>" target="_blank" rel="noopener noreferrer" style="color:#0c66e4; text-decoration:none;"><?php esc_html_e( 'Miaalo', 'miaalo-connector' ); ?></a>
					&middot;
					<a href="<?php echo esc_url( 'https://websiteswatch.com/' ); ?>" target="_blank" rel="noopener noreferrer" style="color:#0c66e4; text-decoration:none;"><?php esc_html_e( 'WebsitesWatch', 'miaalo-connector' ); ?></a>
				</div>
			</div>
		</div>
		<?php
	}

	private function get_admin_css() {
		return '
			#miaalo-v5-app { display: flex; justify-content: center; padding: 28px 16px 64px; background: #f4f6f8; margin-left: -20px; min-height: calc(100vh - 32px); }
			#miaalo-v5-app * { box-sizing: border-box; }
			.miaalo-v5-shell { width: 100%; max-width: 940px; font-family: "Atlassian Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #172b4d; }
			.miaalo-v5-topbar { display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; padding-bottom: 18px; border-bottom: 1px solid #e5e7eb; margin-bottom: 24px; }
			.miaalo-v5-brand { display: flex; align-items: center; gap: 14px; }
			.miaalo-v5-logo { width: 42px; height: 42px; border-radius: 8px; background: #0c66e4; color: #ffffff; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 19px; }
			.miaalo-v5-title { margin: 0; font-size: 24px; font-weight: 700; letter-spacing: -0.02em; color: #172b4d; }
			.miaalo-v5-sub { margin: 3px 0 0; font-size: 14px; color: #6b778c; }
			.miaalo-v5-badges { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
			.miaalo-v5-badge { font-size: 12px; font-weight: 600; padding: 6px 12px; border: 1px solid #e5e7eb; border-radius: 9999px; background: #ffffff; color: #172b4d; }
			.miaalo-v5-badge-ok { font-size: 12px; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; padding: 5px 12px; border-radius: 9999px; background: #e3fcef; color: #1f7a53; }
			.miaalo-v5-sec-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 24px; }
			.miaalo-v5-sec-box { background: #ffffff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 16px; }
			.miaalo-v5-sec-k { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #6b778c; }
			.miaalo-v5-sec-v { font-size: 15px; font-weight: 600; color: #172b4d; margin-top: 6px; }
			.miaalo-v5-tabs { display: flex; gap: 8px; margin-bottom: 24px; border-bottom: 1px solid #e5e7eb; padding-bottom: 12px; }
			.miaalo-v5-tab { background: transparent; border: 1px solid transparent; border-radius: 6px; padding: 8px 16px; font-size: 14px; font-weight: 600; color: #6b778c; cursor: pointer; }
			.miaalo-v5-tab:hover { color: #172b4d; background: #ffffff; }
			.miaalo-v5-tab.is-active { background: #e9f2fe; color: #0c66e4; border-color: #cce0ff; }
			.miaalo-v5-panel { display: none; }
			.miaalo-v5-panel.is-active { display: block; }
			.miaalo-v5-card { background: #ffffff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 24px; margin-bottom: 24px; }
			.miaalo-v5-card-title { font-size: 18px; font-weight: 600; margin: 0 0 4px; color: #172b4d; }
			.miaalo-v5-card-sub { font-size: 14px; color: #6b778c; margin: 0 0 20px; }
			.miaalo-v5-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
			.miaalo-v5-field label { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; margin-bottom: 6px; color: #172b4d; }
			.miaalo-v5-field input[type="url"], .miaalo-v5-field input[type="password"], .miaalo-v5-field input[type="text"], .miaalo-v5-field select { width: 100%; padding: 9px 12px; border: 1px solid #bfc7d5; border-radius: 4px; font-size: 14px; color: #172b4d; background: #ffffff; }
			.miaalo-v5-field input[type="url"] { font-family: "Atlassian Mono", ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 13px; }
			.miaalo-v5-field input:focus, .miaalo-v5-field select:focus { outline: none; border-color: #0c66e4; box-shadow: 0 0 0 2px #e9f2fe; }
			.miaalo-v5-hint { font-size: 12.5px; color: #6b778c; margin-top: 6px; }
			.miaalo-v5-toggle { margin-top: 18px; padding-top: 16px; border-top: 1px solid #e5e7eb; font-size: 14px; color: #172b4d; }
			.miaalo-v5-form-bar { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; background: #f4f6f8; border: 1px solid #e5e7eb; padding: 12px; border-radius: 8px; margin-bottom: 14px; }
			.miaalo-v5-form-bar select { flex: 1; min-width: 240px; height: 38px; padding: 0 12px; border: 1px solid #bfc7d5; border-radius: 4px; font-size: 14px; color: #172b4d; background: #ffffff; }
			.miaalo-v5-btn-primary { background: #0c66e4 !important; color: #ffffff !important; border: 1px solid #0c66e4 !important; border-radius: 6px !important; padding: 0 16px !important; height: 38px !important; line-height: 36px !important; font-size: 14px !important; font-weight: 600 !important; cursor: pointer; }
			.miaalo-v5-btn-primary:hover { background: #0a5ad1 !important; }
			.miaalo-v5-btn-secondary { background: #ffffff !important; color: #172b4d !important; border: 1px solid #bfc7d5 !important; border-radius: 6px !important; padding: 0 16px !important; height: 38px !important; line-height: 36px !important; font-size: 14px !important; font-weight: 600 !important; cursor: pointer; }
			.miaalo-v5-btn-secondary:hover { background: #f4f6f8 !important; }
			.miaalo-v5-table { width: 100%; border-collapse: collapse; margin-top: 8px; }
			.miaalo-v5-table th { text-align: left; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #6b778c; border-bottom: 1px solid #e5e7eb; padding: 10px 8px; }
			.miaalo-v5-table td { padding: 10px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: middle; }
			.miaalo-v5-table input[type="text"], .miaalo-v5-table input[type="number"], .miaalo-v5-table select { width: 100%; padding: 7px 10px; border: 1px solid #bfc7d5; border-radius: 4px; font-size: 13.5px; color: #172b4d; background: #ffffff; }
			.miaalo-v5-table input:focus, .miaalo-v5-table select:focus { outline: none; border-color: #0c66e4; box-shadow: 0 0 0 2px #e9f2fe; }
			.miaalo-v5-remove { background: #ffffff; border: 1px solid #e5e7eb; color: #6b778c; border-radius: 4px; width: 30px; height: 30px; cursor: pointer; font-size: 16px; }
			.miaalo-v5-remove:hover { border-color: #de350b; color: #de350b; background: #ffebe6; }
			.miaalo-v5-footer { margin-top: 18px; padding-top: 16px; border-top: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
			.miaalo-v5-preview { background: #172b4d; color: #e9f2fe; font-family: "Atlassian Mono", ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 13px; padding: 16px; border-radius: 8px; overflow-x: auto; margin-top: 16px; line-height: 1.5; white-space: pre; }
			.miaalo-v5-pill { display: inline-block; padding: 3px 10px; border-radius: 9999px; font-size: 12px; font-weight: 700; }
			.miaalo-v5-ok { background: #e3fcef; color: #1f7a53; }
			.miaalo-v5-err { background: #ffebe6; color: #de350b; }
			.miaalo-v5-muted { background: #ebecf0; color: #42526e; }
			.miaalo-v5-btn-danger { background: #de350b !important; color: #ffffff !important; border: 1px solid #de350b !important; border-radius: 6px !important; padding: 0 16px !important; height: 38px !important; line-height: 36px !important; font-size: 14px !important; font-weight: 600 !important; cursor: pointer; }
			.miaalo-v5-btn-danger:hover { background: #bf2600 !important; }
			.miaalo-v5-tab-count { display: inline-block; margin-left: 6px; padding: 1px 7px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: #ffebe6; color: #de350b; }
			.miaalo-spam-fields { background: #f4f6f8; border: 1px solid #e5e7eb; border-radius: 6px; padding: 8px 10px; font-size: 12.5px; line-height: 1.5; word-break: break-word; }
			.miaalo-spam-field-row { margin-bottom: 4px; }
			.miaalo-spam-field-row:last-child { margin-bottom: 0; }
			.miaalo-fetch-msg { font-size: 13.5px; margin: 4px 0 8px; font-weight: 500; min-height: 20px; }
			.miaalo-conn-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 4px; }
			.miaalo-conn-actions { display: flex; align-items: center; gap: 12px; }
			@media (max-width: 760px) { .miaalo-v5-grid-2 { grid-template-columns: 1fr; } .miaalo-v5-sec-grid { grid-template-columns: 1fr 1fr; } }
		';
	}

	private function get_admin_js() {
		return '
		(function() {
			if (typeof miaaloAdminConfig === "undefined") return;
			var optKey        = miaaloAdminConfig.optKey;
			var nonce         = miaaloAdminConfig.nonce;
			var ajaxUrl       = miaaloAdminConfig.ajaxUrl;
			var formsList     = Array.isArray(miaaloAdminConfig.forms) ? miaaloAdminConfig.forms : [];
			var nextConnIdx   = parseInt(miaaloAdminConfig.connCount || 1, 10);
			var connContainer = document.getElementById("miaalo-connections-list");

			document.querySelectorAll(".miaalo-v5-tab").forEach(function(btn) {
				btn.addEventListener("click", function() {
					var target = btn.getAttribute("data-tab");
					document.querySelectorAll(".miaalo-v5-tab").forEach(function(t) { t.classList.remove("is-active"); });
					document.querySelectorAll(".miaalo-v5-panel").forEach(function(p) { p.classList.remove("is-active"); });
					btn.classList.add("is-active");
					document.querySelectorAll(".miaalo-v5-panel[data-panel=\'" + target + "\']").forEach(function(p) {
						p.classList.add("is-active");
					});
				});
			});

			function escapeHtml(str) {
				var div = document.createElement("div");
				div.appendChild(document.createTextNode(str || ""));
				return div.innerHTML;
			}

			function renumberConnections() {
				if (!connContainer) return;
				connContainer.querySelectorAll(".miaalo-conn-card").forEach(function(card, i) {
					var title = card.querySelector(".miaalo-conn-title");
					if (title) title.textContent = "Form Connection #" + (i + 1);
				});
			}

			function renderRow(connIdx, row, idx) {
				var fmt = row.format || "text";
				var req = row.required ? "checked" : "";
				var prefix = optKey + "[form_connections][" + connIdx + "][field_mappings][" + idx + "]";
				return "<tr>" +
					"<td><input type=\"text\" name=\"" + prefix + "[field_label]\" value=\"" + escapeHtml(row.field_label || "") + "\" /></td>" +
					"<td><input type=\"text\" name=\"" + prefix + "[field_id]\" value=\"" + escapeHtml(String(row.field_id || "")) + "\" required /></td>" +
					"<td><input type=\"text\" class=\"miaalo-json-key-input\" name=\"" + prefix + "[payload_key]\" value=\"" + escapeHtml(row.payload_key || "") + "\" required /></td>" +
					"<td><select name=\"" + prefix + "[format]\">" +
						"<option value=\"text\"" + (fmt === "text" ? " selected" : "") + ">Text</option>" +
						"<option value=\"digits\"" + (fmt === "digits" ? " selected" : "") + ">Phone (Digits Only)</option>" +
						"<option value=\"email\"" + (fmt === "email" ? " selected" : "") + ">Email</option>" +
						"<option value=\"textarea\"" + (fmt === "textarea" ? " selected" : "") + ">Textarea / Message</option>" +
						"<option value=\"number\"" + (fmt === "number" ? " selected" : "") + ">Number</option>" +
					"</select></td>" +
					"<td style=\"text-align:center;\"><input type=\"checkbox\" name=\"" + prefix + "[required]\" value=\"1\" " + req + " /></td>" +
					"<td style=\"text-align:center;\"><button type=\"button\" class=\"miaalo-v5-remove\" aria-label=\"Remove\">&times;</button></td>" +
				"</tr>";
			}

			function bindConnectionCard(card) {
				var connIdx    = card.getAttribute("data-conn-idx");
				var formSel    = card.querySelector(".miaalo-form-select");
				var msgBox     = card.querySelector(".miaalo-fetch-msg");
				var tableBody  = card.querySelector(".miaalo-mapping-table tbody");
				var previewBox = card.querySelector(".miaalo-json-preview");
				var btnFetch   = card.querySelector(".miaalo-btn-fetch");
				var btnUpdate  = card.querySelector(".miaalo-btn-update");
				var btnAddRow  = card.querySelector(".miaalo-add-row");
				var btnRemove  = card.querySelector(".miaalo-remove-conn");
				var rowIndex   = tableBody ? tableBody.querySelectorAll("tr:not(.miaalo-empty-row)").length : 0;

				function updateJsonPreview() {
					if (!tableBody || !previewBox) return;
					var sample = { api_key: "••••••••••••" };
					tableBody.querySelectorAll("tr").forEach(function(tr) {
						var keyInput = tr.querySelector("input[name*=\'[payload_key]\']");
						var fidInput = tr.querySelector("input[name*=\'[field_id]\']");
						if (keyInput && fidInput && keyInput.value.trim()) {
							sample[keyInput.value.trim()] = "<field_" + (fidInput.value || "?") + ">";
						}
					});
					previewBox.textContent = "Payload Preview: " + JSON.stringify(sample, null, 2);
				}

				function removeEmptyState() {
					if (!tableBody) return;
					var empty = tableBody.querySelector(".miaalo-empty-row");
					if (empty) empty.remove();
				}

				function fetchForm(mode) {
					var formId = formSel ? formSel.value : "";
					if (!formId || formId === "0") {
						msgBox.style.color = "#de350b";
						msgBox.textContent = "Please select a form first.";
						return;
					}
					msgBox.style.color = "#0c66e4";
					msgBox.textContent = "Fetching fields from form...";

					var body = new URLSearchParams();
					body.append("action", "miaalo_fetch_form_fields");
					body.append("nonce", nonce);
					body.append("form_id", formId);
					body.append("mode", mode);
					body.append("conn_idx", connIdx);

					fetch(ajaxUrl, {
						method: "POST",
						credentials: "same-origin",
						headers: { "Content-Type": "application/x-www-form-urlencoded" },
						body: body.toString()
					})
					.then(function(r) { return r.json(); })
					.then(function(res) {
						if (!res.success || !res.data || !res.data.mappings) {
							msgBox.style.color = "#de350b";
							msgBox.textContent = (res.data && res.data.message) ? res.data.message : "Could not fetch form fields.";
							return;
						}
						tableBody.innerHTML = "";
						rowIndex = 0;
						res.data.mappings.forEach(function(item) {
							tableBody.insertAdjacentHTML("beforeend", renderRow(connIdx, item, rowIndex));
							rowIndex++;
						});
						msgBox.style.color = "#1f7a53";
						msgBox.textContent = res.data.message;
						updateJsonPreview();
					})
					.catch(function() {
						msgBox.style.color = "#de350b";
						msgBox.textContent = "Network error while fetching form fields.";
					});
				}

				if (btnFetch) btnFetch.addEventListener("click", function() { fetchForm("fetch"); });
				if (btnUpdate) btnUpdate.addEventListener("click", function() { fetchForm("update"); });
				if (btnAddRow) {
					btnAddRow.addEventListener("click", function() {
						removeEmptyState();
						tableBody.insertAdjacentHTML("beforeend", renderRow(connIdx, { field_label: "Custom Field", field_id: "", payload_key: "", format: "text", required: 0 }, rowIndex));
						rowIndex++;
						updateJsonPreview();
					});
				}
				if (btnRemove) {
					btnRemove.addEventListener("click", function() {
						var total = connContainer ? connContainer.querySelectorAll(".miaalo-conn-card").length : 1;
						if (total <= 1) {
							msgBox.style.color = "#de350b";
							msgBox.textContent = "At least one form connection block is required.";
							return;
						}
						card.remove();
						renumberConnections();
					});
				}
				if (tableBody) {
					tableBody.addEventListener("input", updateJsonPreview);
					tableBody.addEventListener("click", function(e) {
						if (e.target && e.target.classList.contains("miaalo-v5-remove")) {
							var tr = e.target.closest("tr");
							if (tr) tr.remove();
							updateJsonPreview();
						}
					});
				}

				updateJsonPreview();
			}

			document.querySelectorAll(".miaalo-conn-card").forEach(bindConnectionCard);

			var btnAddConn = document.getElementById("miaalo-add-connection");
			if (btnAddConn && connContainer) {
				btnAddConn.addEventListener("click", function() {
					var idx = nextConnIdx++;
					var optionsHtml = "<option value=\"all\">★ All Forms (Auto-Detect &amp; Forward Any Form)</option>";
					formsList.forEach(function(f) {
						optionsHtml += "<option value=\"" + escapeHtml(f.source) + "\">" + escapeHtml(f.title) + "</option>";
					});
					var html = "<div class=\"miaalo-v5-card miaalo-conn-card\" data-conn-idx=\"" + idx + "\">" +
						"<div class=\"miaalo-conn-head\">" +
							"<h2 class=\"miaalo-v5-card-title miaalo-conn-title\">Form Connection #" + (connContainer.querySelectorAll(".miaalo-conn-card").length + 1) + "</h2>" +
							"<div class=\"miaalo-conn-actions\">" +
								"<label style=\"font-size:13.5px; font-weight:600;\"><input type=\"checkbox\" name=\"" + optKey + "[form_connections][" + idx + "][enabled]\" value=\"1\" checked /> Enabled</label>" +
								"<button type=\"button\" class=\"miaalo-v5-btn-secondary miaalo-remove-conn\" style=\"height:32px !important; line-height:30px !important; padding:0 12px !important; font-size:12.5px !important;\">Remove Form</button>" +
							"</div>" +
						"</div>" +
						"<p class=\"miaalo-v5-card-sub\">Select a form and click Fetch &amp; Auto-Map, or Re-retrieve &amp; Update after editing the form. Every row stays editable.</p>" +
						"<div class=\"miaalo-v5-form-bar\">" +
							"<select class=\"miaalo-form-select\" name=\"" + optKey + "[form_connections][" + idx + "][form_source]\">" + optionsHtml + "</select>" +
							"<button type=\"button\" class=\"miaalo-v5-btn-primary miaalo-btn-fetch\">Fetch &amp; Auto-Map</button>" +
							"<button type=\"button\" class=\"miaalo-v5-btn-secondary miaalo-btn-update\">Re-retrieve &amp; Update</button>" +
						"</div>" +
						"<div class=\"miaalo-fetch-msg\" aria-live=\"polite\"></div>" +
						"<table class=\"miaalo-v5-table miaalo-mapping-table\">" +
							"<thead><tr>" +
								"<th style=\"width: 24%;\">Form Field</th>" +
								"<th style=\"width: 10%;\">ID</th>" +
								"<th style=\"width: 24%;\">JSON Key</th>" +
								"<th style=\"width: 24%;\">Sanitization</th>" +
								"<th style=\"width: 8%; text-align:center;\">Req.</th>" +
								"<th style=\"width: 10%; text-align:center;\">Remove</th>" +
							"</tr></thead>" +
							"<tbody><tr class=\"miaalo-empty-row\"><td colspan=\"6\" style=\"text-align:center; padding:24px; color:#6b778c;\">Select a form above and click \"Fetch &amp; Auto-Map\" to load its fields.</td></tr></tbody>" +
						"</table>" +
						"<div class=\"miaalo-v5-preview miaalo-json-preview\"></div>" +
						"<div class=\"miaalo-v5-footer\"><button type=\"button\" class=\"miaalo-v5-btn-secondary miaalo-add-row\">+ Add Custom Row</button></div>" +
					"</div>";
					connContainer.insertAdjacentHTML("beforeend", html);
					var newCard = connContainer.querySelector(".miaalo-conn-card[data-conn-idx=\'" + idx + "\']");
					if (newCard) bindConnectionCard(newCard);
				});
			}
		})();
		';
	}
}
