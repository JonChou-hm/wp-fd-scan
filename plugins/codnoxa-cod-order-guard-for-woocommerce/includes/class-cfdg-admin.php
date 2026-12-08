<?php
/**
 * Admin settings page, activity logs viewer, privacy guide content, and form handlers.
 *
 * @package CODFraudDuplicateOrderGuardForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the WooCommerce > COD Fraud Guard settings screen and actions.
 *
 * @since 1.0.0
 */
class CFDG_Admin {

	/**
	 * Registered settings page hook suffix.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $page_hook = '';

	/**
	 * Constructor. Registers admin menus, scripts, form actions, and privacy guide hooks.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_cfdg_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_cfdg_clear_logs', array( $this, 'handle_clear_logs' ) );
		add_action( 'admin_post_cfdg_rebuild_phone_index', array( $this, 'handle_rebuild_phone_index' ) );
		add_action( 'admin_notices', array( $this, 'render_admin_notices' ) );
		add_action( 'admin_init', array( $this, 'register_privacy_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_personal_data_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_personal_data_eraser' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CFDG_PLUGIN_FILE ), array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Register submenu under WooCommerce.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_menu() {
		$this->page_hook = add_submenu_page(
			'woocommerce',
			__( 'Codnoxa – COD Fraud & Duplicate Order Guard', 'codnoxa-cod-order-guard-for-woocommerce' ),
			__( 'Codnoxa COD Guard', 'codnoxa-cod-order-guard-for-woocommerce' ),
			'manage_woocommerce',
			'cfdg-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Add a Settings link on the WordPress Plugins list table.
	 *
	 * @since 1.0.0
	 * @param array<int, string> $links Existing plugin action links.
	 * @return array<int, string>
	 */
	public function add_plugin_action_links( $links ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return $links;
		}

		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=cfdg-settings' ) ),
			esc_html__( 'Settings', 'codnoxa-cod-order-guard-for-woocommerce' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Enqueue admin CSS and JS strictly on the plugin settings page.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix Current admin screen hook suffix.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		if ( empty( $this->page_hook ) || $hook_suffix !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style(
			'cfdg-admin',
			CFDG_PLUGIN_URL . 'assets/css/cfdg-admin.css',
			array(),
			CFDG_VERSION
		);

		wp_enqueue_script(
			'cfdg-admin',
			CFDG_PLUGIN_URL . 'assets/js/cfdg-admin.js',
			array( 'jquery' ),
			CFDG_VERSION,
			true
		);

		wp_localize_script(
			'cfdg-admin',
			'cfdgAdminData',
			array(
				'confirmClearLogs' => __( 'Clear all recorded blocked checkout attempts from the activity log?', 'codnoxa-cod-order-guard-for-woocommerce' ),
			)
		);
	}

	/**
	 * Register suggested privacy policy text in WordPress Tools > Privacy Policy Guide.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$settings       = CFDG_Plugin::get_settings();
		$retention_days = isset( $settings['log_retention_days'] ) ? absint( $settings['log_retention_days'] ) : 30;
		$retention_text = $retention_days > 0
			? sprintf(
				/* translators: %d: number of days activity logs are retained */
				__( 'Blocked checkout attempts are logged locally for up to %d days (capped at the latest 100 entries) with optional IP anonymization and contact masking.', 'codnoxa-cod-order-guard-for-woocommerce' ),
				$retention_days
			)
			: __( 'Blocked checkout attempts are logged locally (capped at the latest 100 entries) with optional IP anonymization and contact masking until cleared by a store administrator.', 'codnoxa-cod-order-guard-for-woocommerce' );

		$content  = '<h3>' . esc_html__( 'Local Fraud & Duplicate Order Prevention', 'codnoxa-cod-order-guard-for-woocommerce' ) . '</h3>';
		$content .= '<p>' . esc_html__( 'To prevent duplicate orders and Cash on Delivery (COD) fraud, this store evaluates checkout billing phone numbers, billing email addresses, IP addresses, and prior order history strictly inside the local WordPress database.', 'codnoxa-cod-order-guard-for-woocommerce' ) . '</p>';
		$content .= '<ul>';
		$content .= '<li>' . esc_html__( 'Data processed: Billing phone number, billing email address, IP address, cart total, and prior order counts.', 'codnoxa-cod-order-guard-for-woocommerce' ) . '</li>';
		$content .= '<li>' . esc_html( $retention_text ) . '</li>';
		$content .= '<li>' . esc_html__( 'Temporary duplicate-order cooldown locks expire automatically after the configured cooldown window, and normalized phone lookups use non-reversible SHA-256 hashes.', 'codnoxa-cod-order-guard-for-woocommerce' ) . '</li>';
		$content .= '<li>' . esc_html__( 'External sharing: None. Zero personal data is transmitted to external fraud APIs or third-party tracking services.', 'codnoxa-cod-order-guard-for-woocommerce' ) . '</li>';
		$content .= '</ul>';

		wp_add_privacy_policy_content(
			__( 'Codnoxa – COD Fraud & Duplicate Order Guard for WooCommerce', 'codnoxa-cod-order-guard-for-woocommerce' ),
			wp_kses_post( $content )
		);
	}

	/**
	 * Register WordPress Personal Data Exporter for GDPR compliance.
	 *
	 * @since 1.0.0
	 * @param array<string, array<string, mixed>> $exporters Registered exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_personal_data_exporter( $exporters ) {
		$exporters['cfdg-privacy-exporter'] = array(
			'exporter_friendly_name' => __( 'COD Fraud & Duplicate Order Guard', 'codnoxa-cod-order-guard-for-woocommerce' ),
			'callback'               => array( $this, 'export_personal_data' ),
		);

		return $exporters;
	}

	/**
	 * Export matching personal data stored by the plugin for a given email address.
	 *
	 * @since 1.0.0
	 * @param string $email_address User email address.
	 * @param int    $page          Pagination page number.
	 * @return array<string, mixed>
	 */
	public function export_personal_data( $email_address, $page = 1 ) {
		unset( $page );

		$norm_email = CFDG_Plugin::normalize_email( $email_address );
		if ( '' === $norm_email ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$email_hash   = hash( 'sha256', $norm_email );
		$export_items = array();
		$logs         = CFDG_Plugin::get_logs();

		foreach ( $logs as $idx => $entry ) {
			$entry_hash  = isset( $entry['email_hash'] ) ? (string) $entry['email_hash'] : '';
			$entry_email = isset( $entry['email'] ) ? CFDG_Plugin::normalize_email( (string) $entry['email'] ) : '';

			if ( ( '' !== $entry_hash && hash_equals( $entry_hash, $email_hash ) ) || ( '' !== $entry_email && $entry_email === $norm_email ) ) {
				$timestamp = isset( $entry['time'] ) ? absint( $entry['time'] ) : 0;
				$time_str  = $timestamp > 0 ? wp_date( 'Y-m-d H:i:s', $timestamp ) : '';

				$export_items[] = array(
					'group_id'          => 'cfdg-activity-logs',
					'group_label'       => __( 'COD Fraud Guard Activity Logs', 'codnoxa-cod-order-guard-for-woocommerce' ),
					'group_description' => __( 'Local log records of prevented duplicate or restricted COD checkout attempts.', 'codnoxa-cod-order-guard-for-woocommerce' ),
					'item_id'           => 'cfdg-log-' . absint( $idx ),
					'data'              => array(
						array(
							'name'  => __( 'Timestamp', 'codnoxa-cod-order-guard-for-woocommerce' ),
							'value' => $time_str,
						),
						array(
							'name'  => __( 'Rule Triggered', 'codnoxa-cod-order-guard-for-woocommerce' ),
							'value' => isset( $entry['rule'] ) ? sanitize_key( (string) $entry['rule'] ) : '',
						),
						array(
							'name'  => __( 'Action Taken', 'codnoxa-cod-order-guard-for-woocommerce' ),
							'value' => isset( $entry['action'] ) ? sanitize_key( (string) $entry['action'] ) : '',
						),
						array(
							'name'  => __( 'Stored Contact (Phone)', 'codnoxa-cod-order-guard-for-woocommerce' ),
							'value' => isset( $entry['phone'] ) ? (string) $entry['phone'] : '',
						),
						array(
							'name'  => __( 'Stored Contact (Email)', 'codnoxa-cod-order-guard-for-woocommerce' ),
							'value' => isset( $entry['email'] ) ? (string) $entry['email'] : '',
						),
						array(
							'name'  => __( 'Stored IP Address', 'codnoxa-cod-order-guard-for-woocommerce' ),
							'value' => isset( $entry['ip'] ) ? (string) $entry['ip'] : '',
						),
						array(
							'name'  => __( 'Reason', 'codnoxa-cod-order-guard-for-woocommerce' ),
							'value' => isset( $entry['reason'] ) ? (string) $entry['reason'] : '',
						),
					),
				);
			}
		}

		$settings = CFDG_Plugin::get_settings();
		if ( CFDG_Risk_Engine::matches_list( (string) $settings['allowlist_entries'], '', $norm_email, '' ) ) {
			$export_items[] = array(
				'group_id'    => 'cfdg-customer-lists',
				'group_label' => __( 'COD Fraud Guard Customer Lists', 'codnoxa-cod-order-guard-for-woocommerce' ),
				'item_id'     => 'cfdg-allowlist',
				'data'        => array(
					array(
						'name'  => __( 'List Type', 'codnoxa-cod-order-guard-for-woocommerce' ),
						'value' => __( 'VIP Allowlist', 'codnoxa-cod-order-guard-for-woocommerce' ),
					),
					array(
						'name'  => __( 'Email', 'codnoxa-cod-order-guard-for-woocommerce' ),
						'value' => $norm_email,
					),
				),
			);
		}

		if ( CFDG_Risk_Engine::matches_list( (string) $settings['blocklist_entries'], '', $norm_email, '' ) ) {
			$export_items[] = array(
				'group_id'    => 'cfdg-customer-lists',
				'group_label' => __( 'COD Fraud Guard Customer Lists', 'codnoxa-cod-order-guard-for-woocommerce' ),
				'item_id'     => 'cfdg-blocklist',
				'data'        => array(
					array(
						'name'  => __( 'List Type', 'codnoxa-cod-order-guard-for-woocommerce' ),
						'value' => __( 'Manual Blocklist', 'codnoxa-cod-order-guard-for-woocommerce' ),
					),
					array(
						'name'  => __( 'Email', 'codnoxa-cod-order-guard-for-woocommerce' ),
						'value' => $norm_email,
					),
				),
			);
		}

		return array(
			'data' => $export_items,
			'done' => true,
		);
	}

	/**
	 * Register WordPress Personal Data Eraser for GDPR compliance.
	 *
	 * @since 1.0.0
	 * @param array<string, array<string, mixed>> $erasers Registered erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_personal_data_eraser( $erasers ) {
		$erasers['cfdg-privacy-eraser'] = array(
			'eraser_friendly_name' => __( 'COD Fraud & Duplicate Order Guard', 'codnoxa-cod-order-guard-for-woocommerce' ),
			'callback'             => array( $this, 'erase_personal_data' ),
		);

		return $erasers;
	}

	/**
	 * Erase matching activity logs and allowlist entries for a given email address.
	 *
	 * Fraud-prevention blocklist entries are retained under legitimate interest with an explanatory note.
	 *
	 * @since 1.0.0
	 * @param string $email_address User email address.
	 * @param int    $page          Pagination page number.
	 * @return array<string, mixed>
	 */
	public function erase_personal_data( $email_address, $page = 1 ) {
		unset( $page );

		$items_removed  = false;
		$items_retained = false;
		$messages       = array();

		$norm_email = CFDG_Plugin::normalize_email( $email_address );
		if ( '' === $norm_email ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		$email_hash = hash( 'sha256', $norm_email );
		$logs       = CFDG_Plugin::get_logs();
		$kept_logs  = array();

		foreach ( $logs as $entry ) {
			$entry_hash  = isset( $entry['email_hash'] ) ? (string) $entry['email_hash'] : '';
			$entry_email = isset( $entry['email'] ) ? CFDG_Plugin::normalize_email( (string) $entry['email'] ) : '';

			if ( ( '' !== $entry_hash && hash_equals( $entry_hash, $email_hash ) ) || ( '' !== $entry_email && $entry_email === $norm_email ) ) {
				$items_removed = true;
				continue;
			}

			$kept_logs[] = $entry;
		}

		if ( $items_removed ) {
			CFDG_Plugin::save_logs( $kept_logs );
		}

		$settings = CFDG_Plugin::get_settings( true );
		if ( CFDG_Risk_Engine::matches_list( (string) $settings['allowlist_entries'], '', $norm_email, '' ) ) {
			$settings['allowlist_entries'] = CFDG_Plugin::remove_from_list( (string) $settings['allowlist_entries'], array( $norm_email ) );
			CFDG_Plugin::save_settings( $settings );
			$items_removed = true;
		}

		if ( CFDG_Risk_Engine::matches_list( (string) $settings['blocklist_entries'], '', $norm_email, '' ) ) {
			$items_retained = true;
			$messages[]     = __( 'Fraud-prevention blocklist entries in COD Fraud Guard were retained under legitimate interest to prevent repeat abuse. Store administrators can remove them manually under WooCommerce > COD Fraud Guard.', 'codnoxa-cod-order-guard-for-woocommerce' );
		}

		return array(
			'items_removed'  => $items_removed,
			'items_retained' => $items_retained,
			'messages'       => $messages,
			'done'           => true,
		);
	}

	/**
	 * Store a short-lived per-user feedback notice and active tab state.
	 *
	 * @since 1.0.0
	 * @param string $notice_code Notice key.
	 * @param string $active_tab  Tab slug to reopen.
	 * @return void
	 */
	private function set_admin_flash( $notice_code, $active_tab = 'rules' ) {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return;
		}

		set_transient(
			'cfdg_flash_' . $user_id,
			array(
				'notice' => sanitize_key( $notice_code ),
				'tab'    => sanitize_key( $active_tab ),
			),
			30
		);
	}

	/**
	 * Read and clear any pending per-user flash notice on our settings screen.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_admin_notices() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || empty( $this->page_hook ) || $this->page_hook !== $screen->id ) {
			return;
		}

		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return;
		}

		$flash = get_transient( 'cfdg_flash_' . $user_id );
		if ( ! is_array( $flash ) || empty( $flash['notice'] ) ) {
			return;
		}

		$messages = array(
			'saved'               => __( 'COD Fraud & Duplicate Order Guard settings have been saved.', 'codnoxa-cod-order-guard-for-woocommerce' ),
			'logs_cleared'        => __( 'Activity log has been cleared.', 'codnoxa-cod-order-guard-for-woocommerce' ),
			'phone_index_rebuilt' => __( 'Historical order phone index has been synced successfully.', 'codnoxa-cod-order-guard-for-woocommerce' ),
		);

		$code = sanitize_key( (string) $flash['notice'] );
		if ( isset( $messages[ $code ] ) ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html( $messages[ $code ] )
			);
		}
	}

	/**
	 * Handle settings form submission with strict nonce, capability, and field sanitization.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function handle_save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage COD Fraud Guard settings.', 'codnoxa-cod-order-guard-for-woocommerce' ) );
		}

		check_admin_referer( 'cfdg_save_settings', 'cfdg_settings_nonce' );

		$defaults = CFDG_Plugin::get_default_settings();

		$cooldown_minutes = isset( $_POST['cooldown_minutes'] ) ? absint( wp_unslash( $_POST['cooldown_minutes'] ) ) : $defaults['cooldown_minutes'];
		$cooldown_minutes = max( 1, min( 1440, $cooldown_minutes ) );

		$cooldown_mode = isset( $_POST['cooldown_mode'] ) ? sanitize_key( wp_unslash( $_POST['cooldown_mode'] ) ) : 'strict';
		if ( ! in_array( $cooldown_mode, array( 'strict', 'same_total' ), true ) ) {
			$cooldown_mode = 'strict';
		}

		$rto_threshold = isset( $_POST['rto_threshold'] ) ? absint( wp_unslash( $_POST['rto_threshold'] ) ) : $defaults['rto_threshold'];
		$rto_threshold = max( 1, min( 50, $rto_threshold ) );

		$rto_trust_completed = isset( $_POST['rto_trust_completed'] ) ? absint( wp_unslash( $_POST['rto_trust_completed'] ) ) : $defaults['rto_trust_completed'];
		$rto_trust_completed = min( 100, $rto_trust_completed );

		$rto_action = isset( $_POST['rto_action'] ) ? sanitize_key( wp_unslash( $_POST['rto_action'] ) ) : 'restrict_cod';
		if ( ! in_array( $rto_action, array( 'restrict_cod', 'block_checkout' ), true ) ) {
			$rto_action = 'restrict_cod';
		}

		$allowed_statuses = array( 'cancelled', 'failed', 'refunded' );
		$rto_statuses     = array();
		if ( isset( $_POST['rto_statuses'] ) && is_array( $_POST['rto_statuses'] ) ) {
			$raw_statuses = array_map( 'sanitize_key', wp_unslash( $_POST['rto_statuses'] ) );
			foreach ( $raw_statuses as $status_key ) {
				if ( in_array( $status_key, $allowed_statuses, true ) ) {
					$rto_statuses[] = $status_key;
				}
			}
		}
		if ( empty( $rto_statuses ) ) {
			$rto_statuses = array( 'cancelled', 'failed', 'refunded' );
		}

		$blocklist_action = isset( $_POST['blocklist_action'] ) ? sanitize_key( wp_unslash( $_POST['blocklist_action'] ) ) : 'restrict_cod';
		if ( ! in_array( $blocklist_action, array( 'restrict_cod', 'block_checkout' ), true ) ) {
			$blocklist_action = 'restrict_cod';
		}

		$cod_max_amount     = isset( $_POST['cod_max_amount'] ) ? max( 0, (float) sanitize_text_field( wp_unslash( $_POST['cod_max_amount'] ) ) ) : 0;
		$cod_min_amount     = isset( $_POST['cod_min_amount'] ) ? max( 0, (float) sanitize_text_field( wp_unslash( $_POST['cod_min_amount'] ) ) ) : 0;
		$high_value         = isset( $_POST['high_value_threshold'] ) ? max( 0, (float) sanitize_text_field( wp_unslash( $_POST['high_value_threshold'] ) ) ) : 500;
		$log_retention_days = isset( $_POST['log_retention_days'] ) ? min( 365, absint( wp_unslash( $_POST['log_retention_days'] ) ) ) : $defaults['log_retention_days'];

		$raw_blocklist = isset( $_POST['blocklist_entries'] ) ? sanitize_textarea_field( wp_unslash( $_POST['blocklist_entries'] ) ) : '';
		$raw_allowlist = isset( $_POST['allowlist_entries'] ) ? sanitize_textarea_field( wp_unslash( $_POST['allowlist_entries'] ) ) : '';

		$active_tab = isset( $_POST['cfdg_active_tab'] ) ? sanitize_key( wp_unslash( $_POST['cfdg_active_tab'] ) ) : 'rules';
		if ( ! in_array( $active_tab, array( 'rules', 'lists', 'scoring', 'logs' ), true ) ) {
			$active_tab = 'rules';
		}

		$sanitized = array(
			'enable_cooldown'      => isset( $_POST['enable_cooldown'] ) ? 1 : 0,
			'cooldown_minutes'     => $cooldown_minutes,
			'cooldown_mode'        => $cooldown_mode,
			'cooldown_check_phone' => isset( $_POST['cooldown_check_phone'] ) ? 1 : 0,
			'cooldown_check_email' => isset( $_POST['cooldown_check_email'] ) ? 1 : 0,
			'cooldown_check_ip'    => isset( $_POST['cooldown_check_ip'] ) ? 1 : 0,
			'cooldown_message'     => isset( $_POST['cooldown_message'] ) ? sanitize_text_field( wp_unslash( $_POST['cooldown_message'] ) ) : $defaults['cooldown_message'],

			'enable_rto_guard'     => isset( $_POST['enable_rto_guard'] ) ? 1 : 0,
			'rto_threshold'        => $rto_threshold,
			'rto_statuses'         => $rto_statuses,
			'rto_action'           => $rto_action,
			'rto_trust_completed'  => $rto_trust_completed,
			'rto_cod_message'      => isset( $_POST['rto_cod_message'] ) ? sanitize_text_field( wp_unslash( $_POST['rto_cod_message'] ) ) : $defaults['rto_cod_message'],
			'rto_block_message'    => isset( $_POST['rto_block_message'] ) ? sanitize_text_field( wp_unslash( $_POST['rto_block_message'] ) ) : $defaults['rto_block_message'],

			'enable_cod_limits'    => isset( $_POST['enable_cod_limits'] ) ? 1 : 0,
			'cod_max_amount'       => round( $cod_max_amount, 2 ),
			'cod_min_amount'       => round( $cod_min_amount, 2 ),
			'cod_limit_message'    => isset( $_POST['cod_limit_message'] ) ? sanitize_text_field( wp_unslash( $_POST['cod_limit_message'] ) ) : $defaults['cod_limit_message'],

			'blocklist_entries'       => implode( "\n", CFDG_Plugin::parse_list_lines( $raw_blocklist ) ),
			'blocklist_action'        => $blocklist_action,
			'blocklist_message'       => isset( $_POST['blocklist_message'] ) ? sanitize_text_field( wp_unslash( $_POST['blocklist_message'] ) ) : $defaults['blocklist_message'],
			'blocklist_block_message' => isset( $_POST['blocklist_block_message'] ) ? sanitize_text_field( wp_unslash( $_POST['blocklist_block_message'] ) ) : $defaults['blocklist_block_message'],
			'allowlist_entries'       => implode( "\n", CFDG_Plugin::parse_list_lines( $raw_allowlist ) ),

			'enable_risk_scoring'  => isset( $_POST['enable_risk_scoring'] ) ? 1 : 0,
			'high_value_threshold' => round( $high_value, 2 ),
			'enable_activity_log'  => isset( $_POST['enable_activity_log'] ) ? 1 : 0,
			'log_retention_days'   => $log_retention_days,
			'anonymize_log_ip'     => isset( $_POST['anonymize_log_ip'] ) ? 1 : 0,
			'mask_log_pii'         => isset( $_POST['mask_log_pii'] ) ? 1 : 0,
		);

		CFDG_Plugin::save_settings( $sanitized );
		CFDG_Plugin::prune_expired_logs();
		$this->set_admin_flash( 'saved', $active_tab );

		wp_safe_redirect( admin_url( 'admin.php?page=cfdg-settings' ) );
		exit;
	}

	/**
	 * Handle Clear Activity Log form action.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function handle_clear_logs() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to clear the activity log.', 'codnoxa-cod-order-guard-for-woocommerce' ) );
		}

		check_admin_referer( 'cfdg_clear_logs', 'cfdg_clear_logs_nonce' );

		CFDG_Plugin::clear_logs();
		$this->set_admin_flash( 'logs_cleared', 'logs' );

		wp_safe_redirect( admin_url( 'admin.php?page=cfdg-settings' ) );
		exit;
	}

	/**
	 * Handle 1-click Historical Order Phone Index backfill action.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function handle_rebuild_phone_index() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to rebuild the phone history index.', 'codnoxa-cod-order-guard-for-woocommerce' ) );
		}

		check_admin_referer( 'cfdg_rebuild_phone_index', 'cfdg_rebuild_phone_index_nonce' );

		CFDG_Plugin::rebuild_phone_index( 500 );
		$this->set_admin_flash( 'phone_index_rebuilt', 'scoring' );

		wp_safe_redirect( admin_url( 'admin.php?page=cfdg-settings' ) );
		exit;
	}

	/**
	 * Render the tabbed settings and activity log page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'codnoxa-cod-order-guard-for-woocommerce' ) );
		}

		$settings = CFDG_Plugin::get_settings();
		$logs     = CFDG_Plugin::get_logs();

		$initial_tab = 'rules';
		$user_id     = get_current_user_id();
		if ( $user_id > 0 ) {
			$flash = get_transient( 'cfdg_flash_' . $user_id );
			if ( is_array( $flash ) && ! empty( $flash['tab'] ) ) {
				$candidate_tab = sanitize_key( (string) $flash['tab'] );
				if ( in_array( $candidate_tab, array( 'rules', 'lists', 'scoring', 'logs' ), true ) ) {
					$initial_tab = $candidate_tab;
				}
			}
			delete_transient( 'cfdg_flash_' . $user_id );
		}

		$blocklist_count = count( CFDG_Plugin::parse_list_lines( (string) $settings['blocklist_entries'] ) );
		$allowlist_count = count( CFDG_Plugin::parse_list_lines( (string) $settings['allowlist_entries'] ) );
		$currency_symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? wp_strip_all_tags( get_woocommerce_currency_symbol() ) : '';
		$rule_labels     = array(
			'cooldown'       => __( 'Duplicate Cooldown', 'codnoxa-cod-order-guard-for-woocommerce' ),
			'rto_history'    => __( 'RTO / Repeat Cancelled', 'codnoxa-cod-order-guard-for-woocommerce' ),
			'blocklist'      => __( 'Manual Blocklist', 'codnoxa-cod-order-guard-for-woocommerce' ),
			'cod_max_amount' => __( 'Max COD Limit', 'codnoxa-cod-order-guard-for-woocommerce' ),
			'cod_min_amount' => __( 'Min COD Limit', 'codnoxa-cod-order-guard-for-woocommerce' ),
		);
		?>
		<div class="wrap cfdg-wrap" data-cfdg-initial-tab="<?php echo esc_attr( $initial_tab ); ?>">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Codnoxa – COD Fraud & Duplicate Order Guard', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></h1>
			<hr class="wp-header-end" />

			<p class="description cfdg-subtitle">
				<?php esc_html_e( 'Block rapid duplicate orders, automatically switch high-RTO customers from Cash on Delivery to prepaid methods, and score every WooCommerce order locally.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
			</p>

			<div class="cfdg-summary-grid">
				<div class="cfdg-summary-card cfdg-summary-card--cooldown">
					<span class="cfdg-summary-value">
						<?php echo ! empty( $settings['enable_cooldown'] ) ? esc_html__( 'Active', 'codnoxa-cod-order-guard-for-woocommerce' ) : esc_html__( 'Off', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
					</span>
					<span class="cfdg-summary-label">
						<?php
						printf(
							/* translators: %d: cooldown duration in minutes */
							esc_html__( 'Duplicate Guard (%dm)', 'codnoxa-cod-order-guard-for-woocommerce' ),
							absint( $settings['cooldown_minutes'] )
						);
						?>
					</span>
				</div>
				<div class="cfdg-summary-card cfdg-summary-card--rto">
					<span class="cfdg-summary-value">
						<?php echo ! empty( $settings['enable_rto_guard'] ) ? esc_html__( 'Active', 'codnoxa-cod-order-guard-for-woocommerce' ) : esc_html__( 'Off', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
					</span>
					<span class="cfdg-summary-label">
						<?php
						printf(
							/* translators: %d: uncompleted order threshold */
							esc_html__( 'Smart RTO Guard (%d+ fails)', 'codnoxa-cod-order-guard-for-woocommerce' ),
							absint( $settings['rto_threshold'] )
						);
						?>
					</span>
				</div>
				<div class="cfdg-summary-card cfdg-summary-card--lists">
					<span class="cfdg-summary-value"><?php echo esc_html( (string) $blocklist_count . ' / ' . (string) $allowlist_count ); ?></span>
					<span class="cfdg-summary-label"><?php esc_html_e( 'Blocklist / VIP Allowlist', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></span>
				</div>
				<div class="cfdg-summary-card cfdg-summary-card--logs">
					<span class="cfdg-summary-value"><?php echo esc_html( (string) count( $logs ) ); ?></span>
					<span class="cfdg-summary-label"><?php esc_html_e( 'Logged Blocked Attempts', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></span>
				</div>
			</div>

			<nav class="nav-tab-wrapper cfdg-nav-tabs" aria-label="<?php esc_attr_e( 'COD Fraud Guard Sections', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>">
				<a href="#tab-rules" class="nav-tab<?php echo 'rules' === $initial_tab ? ' nav-tab-active' : ''; ?>" data-cfdg-tab="rules">
					<?php esc_html_e( 'Protection Rules', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
				</a>
				<a href="#tab-lists" class="nav-tab<?php echo 'lists' === $initial_tab ? ' nav-tab-active' : ''; ?>" data-cfdg-tab="lists">
					<?php esc_html_e( 'Blocklist & VIP Allowlist', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
				</a>
				<a href="#tab-scoring" class="nav-tab<?php echo 'scoring' === $initial_tab ? ' nav-tab-active' : ''; ?>" data-cfdg-tab="scoring">
					<?php esc_html_e( 'Risk Scoring & Privacy', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
				</a>
				<a href="#tab-logs" class="nav-tab<?php echo 'logs' === $initial_tab ? ' nav-tab-active' : ''; ?>" data-cfdg-tab="logs">
					<?php
					printf(
						/* translators: %d: number of logged blocked attempts */
						esc_html__( 'Activity Log (%d)', 'codnoxa-cod-order-guard-for-woocommerce' ),
						absint( count( $logs ) )
					);
					?>
				</a>
			</nav>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cfdg-settings-form">
				<input type="hidden" name="action" value="cfdg_save_settings" />
				<input type="hidden" name="cfdg_active_tab" value="<?php echo esc_attr( $initial_tab ); ?>" data-cfdg-active-tab-input />
				<?php wp_nonce_field( 'cfdg_save_settings', 'cfdg_settings_nonce' ); ?>

				<!-- TAB 1: Protection Rules -->
				<div class="cfdg-tab-panel<?php echo 'rules' === $initial_tab ? ' is-active' : ''; ?>" data-cfdg-panel="rules">
					<div class="cfdg-card">
						<h2><?php esc_html_e( '1. Duplicate Order Cooldown Guard', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'Stop accidental double orders and rapid fake-order floods from the same phone number, email, or IP address.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
						</p>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Enable Cooldown Guard', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="enable_cooldown" value="1" <?php checked( 1, (int) $settings['enable_cooldown'] ); ?> />
										<?php esc_html_e( 'Block rapid duplicate orders within the cooldown window', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cfdg-cooldown-minutes"><?php esc_html_e( 'Cooldown Window (Minutes)', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<input type="number" id="cfdg-cooldown-minutes" name="cooldown_minutes" min="1" max="1440" value="<?php echo esc_attr( (string) absint( $settings['cooldown_minutes'] ) ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( 'Recommended: 10 to 30 minutes.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cfdg-cooldown-mode"><?php esc_html_e( 'Duplicate Detection Mode', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<select id="cfdg-cooldown-mode" name="cooldown_mode">
										<option value="strict" <?php selected( 'strict', $settings['cooldown_mode'] ); ?>>
											<?php esc_html_e( 'Strict — Block any repeat order during cooldown', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
										</option>
										<option value="same_total" <?php selected( 'same_total', $settings['cooldown_mode'] ); ?>>
											<?php esc_html_e( 'Same Total Only — Block only when cart total matches recent order', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
										</option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Match Customer By', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
								<td>
									<fieldset>
										<label class="cfdg-inline-check">
											<input type="checkbox" name="cooldown_check_phone" value="1" <?php checked( 1, (int) $settings['cooldown_check_phone'] ); ?> />
											<?php esc_html_e( 'Normalized Phone Number', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
										</label>
										<label class="cfdg-inline-check">
											<input type="checkbox" name="cooldown_check_email" value="1" <?php checked( 1, (int) $settings['cooldown_check_email'] ); ?> />
											<?php esc_html_e( 'Billing Email', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
										</label>
										<label class="cfdg-inline-check">
											<input type="checkbox" name="cooldown_check_ip" value="1" <?php checked( 1, (int) $settings['cooldown_check_ip'] ); ?> />
											<?php esc_html_e( 'IP Address', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
										</label>
									</fieldset>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cfdg-cooldown-message"><?php esc_html_e( 'Checkout Notice Message', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<input type="text" id="cfdg-cooldown-message" name="cooldown_message" value="<?php echo esc_attr( (string) $settings['cooldown_message'] ); ?>" class="large-text" />
								</td>
							</tr>
						</table>
					</div>

					<div class="cfdg-card">
						<h2><?php esc_html_e( '2. Smart RTO / Repeat-Cancelled COD Blocker', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'Automatically disable Cash on Delivery for customers with a history of cancelled, failed, or refunded orders so they must pay online.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
						</p>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Enable Smart RTO Guard', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="enable_rto_guard" value="1" <?php checked( 1, (int) $settings['enable_rto_guard'] ); ?> />
										<?php esc_html_e( 'Check customer order history before allowing Cash on Delivery', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cfdg-rto-threshold"><?php esc_html_e( 'Uncompleted Orders Threshold', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<input type="number" id="cfdg-rto-threshold" name="rto_threshold" min="1" max="50" value="<?php echo esc_attr( (string) absint( $settings['rto_threshold'] ) ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( 'Trigger restriction when a customer reaches this many failed/cancelled/refunded orders.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Count These Order Statuses', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
								<td>
									<fieldset>
										<label class="cfdg-inline-check">
											<input type="checkbox" name="rto_statuses[]" value="cancelled" <?php checked( in_array( 'cancelled', (array) $settings['rto_statuses'], true ) ); ?> />
											<?php esc_html_e( 'Cancelled', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
										</label>
										<label class="cfdg-inline-check">
											<input type="checkbox" name="rto_statuses[]" value="failed" <?php checked( in_array( 'failed', (array) $settings['rto_statuses'], true ) ); ?> />
											<?php esc_html_e( 'Failed', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
										</label>
										<label class="cfdg-inline-check">
											<input type="checkbox" name="rto_statuses[]" value="refunded" <?php checked( in_array( 'refunded', (array) $settings['rto_statuses'], true ) ); ?> />
											<?php esc_html_e( 'Refunded', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
										</label>
									</fieldset>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cfdg-rto-action"><?php esc_html_e( 'Action When Triggered', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<select id="cfdg-rto-action" name="rto_action">
										<option value="restrict_cod" <?php selected( 'restrict_cod', $settings['rto_action'] ); ?>>
											<?php esc_html_e( 'Smart Prepaid Fallback — Disable COD only (Recommended)', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
										</option>
										<option value="block_checkout" <?php selected( 'block_checkout', $settings['rto_action'] ); ?>>
											<?php esc_html_e( 'Hard Block — Prevent checkout completely', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
										</option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cfdg-rto-trust"><?php esc_html_e( 'Loyal Customer Override', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<input type="number" id="cfdg-rto-trust" name="rto_trust_completed" min="0" max="100" value="<?php echo esc_attr( (string) absint( $settings['rto_trust_completed'] ) ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( 'Allow COD if the customer already has at least this many Completed orders (0 to disable override).', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cfdg-rto-cod-msg"><?php esc_html_e( 'COD Restricted Message', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<input type="text" id="cfdg-rto-cod-msg" name="rto_cod_message" value="<?php echo esc_attr( (string) $settings['rto_cod_message'] ); ?>" class="large-text" />
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cfdg-rto-block-msg"><?php esc_html_e( 'Hard Block Message', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<input type="text" id="cfdg-rto-block-msg" name="rto_block_message" value="<?php echo esc_attr( (string) $settings['rto_block_message'] ); ?>" class="large-text" />
								</td>
							</tr>
						</table>
					</div>

					<div class="cfdg-card">
						<h2><?php esc_html_e( '3. Cash on Delivery Order Amount Limits', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'Require prepaid payment on high-ticket orders (or very small orders) to reduce courier return losses.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
						</p>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Enable COD Amount Limits', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="enable_cod_limits" value="1" <?php checked( 1, (int) $settings['enable_cod_limits'] ); ?> />
										<?php esc_html_e( 'Restrict Cash on Delivery outside the allowed order total range', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="cfdg-cod-max">
										<?php
										printf(
											/* translators: %s: store currency symbol */
											esc_html__( 'Maximum COD Order Total (%s)', 'codnoxa-cod-order-guard-for-woocommerce' ),
											esc_html( $currency_symbol )
										);
										?>
									</label>
								</th>
								<td>
									<input type="number" step="0.01" min="0" id="cfdg-cod-max" name="cod_max_amount" value="<?php echo esc_attr( (string) $settings['cod_max_amount'] ); ?>" class="regular-text" />
									<p class="description"><?php esc_html_e( 'Set to 0 for no upper limit. Orders above this total require online payment.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="cfdg-cod-min">
										<?php
										printf(
											/* translators: %s: store currency symbol */
											esc_html__( 'Minimum COD Order Total (%s)', 'codnoxa-cod-order-guard-for-woocommerce' ),
											esc_html( $currency_symbol )
										);
										?>
									</label>
								</th>
								<td>
									<input type="number" step="0.01" min="0" id="cfdg-cod-min" name="cod_min_amount" value="<?php echo esc_attr( (string) $settings['cod_min_amount'] ); ?>" class="regular-text" />
									<p class="description"><?php esc_html_e( 'Set to 0 for no minimum limit.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cfdg-cod-limit-msg"><?php esc_html_e( 'Amount Limit Notice', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<input type="text" id="cfdg-cod-limit-msg" name="cod_limit_message" value="<?php echo esc_attr( (string) $settings['cod_limit_message'] ); ?>" class="large-text" />
								</td>
							</tr>
						</table>
					</div>
				</div>

				<!-- TAB 2: Blocklist & VIP Allowlist -->
				<div class="cfdg-tab-panel<?php echo 'lists' === $initial_tab ? ' is-active' : ''; ?>" data-cfdg-panel="lists">
					<div class="cfdg-card">
						<h2><?php esc_html_e( 'Manual Blocklist & VIP Allowlist', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'Enter one phone number, email address, or IP address per line. Phone numbers are normalized automatically so +8801712-345678 and 01712345678 match seamlessly.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
						</p>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="cfdg-blocklist"><?php esc_html_e( 'Manual Blocklist', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<textarea id="cfdg-blocklist" name="blocklist_entries" rows="7" class="large-text code" placeholder="<?php echo esc_attr( "01712345678\nfraud@example.com\n203.0.113.42" ); ?>"><?php echo esc_textarea( (string) $settings['blocklist_entries'] ); ?></textarea>
									<p class="description"><?php esc_html_e( 'You can also add customers directly from any WooCommerce Order Edit screen in 1 click.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cfdg-blocklist-action"><?php esc_html_e( 'Blocklist Enforcement Mode', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<select id="cfdg-blocklist-action" name="blocklist_action">
										<option value="restrict_cod" <?php selected( 'restrict_cod', $settings['blocklist_action'] ); ?>>
											<?php esc_html_e( 'Disable Cash on Delivery only (Allow prepaid)', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
										</option>
										<option value="block_checkout" <?php selected( 'block_checkout', $settings['blocklist_action'] ); ?>>
											<?php esc_html_e( 'Hard Block — Block all checkout orders', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
										</option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cfdg-blocklist-msg"><?php esc_html_e( 'Blocklist COD Restricted Message', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<input type="text" id="cfdg-blocklist-msg" name="blocklist_message" value="<?php echo esc_attr( (string) $settings['blocklist_message'] ); ?>" class="large-text" />
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cfdg-blocklist-block-msg"><?php esc_html_e( 'Blocklist Hard Block Message', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<input type="text" id="cfdg-blocklist-block-msg" name="blocklist_block_message" value="<?php echo esc_attr( (string) $settings['blocklist_block_message'] ); ?>" class="large-text" />
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cfdg-allowlist"><?php esc_html_e( 'VIP Allowlist (Always Trusted)', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<textarea id="cfdg-allowlist" name="allowlist_entries" rows="6" class="large-text code" placeholder="<?php echo esc_attr( "vip@example.com\n01812345678" ); ?>"><?php echo esc_textarea( (string) $settings['allowlist_entries'] ); ?></textarea>
									<p class="description"><?php esc_html_e( 'Entries here bypass duplicate cooldowns, RTO checks, COD amount limits, and blocklists.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></p>
								</td>
							</tr>
						</table>
					</div>
				</div>

				<!-- TAB 3: Risk Scoring & Privacy -->
				<div class="cfdg-tab-panel<?php echo 'scoring' === $initial_tab ? ' is-active' : ''; ?>" data-cfdg-panel="scoring">
					<div class="cfdg-card">
						<h2><?php esc_html_e( 'Order Risk Scoring & Local Privacy Controls', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'All risk calculations run 100% locally inside your WordPress database. No customer data is ever sent to third-party services.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
						</p>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Automatic Order Risk Scoring', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="enable_risk_scoring" value="1" <?php checked( 1, (int) $settings['enable_risk_scoring'] ); ?> />
										<?php esc_html_e( 'Score every new order (Low / Medium / High) and display a COD Risk badge in WooCommerce Orders', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="cfdg-high-value">
										<?php
										printf(
											/* translators: %s: store currency symbol */
											esc_html__( 'High-Value COD Risk Threshold (%s)', 'codnoxa-cod-order-guard-for-woocommerce' ),
											esc_html( $currency_symbol )
										);
										?>
									</label>
								</th>
								<td>
									<input type="number" step="0.01" min="0" id="cfdg-high-value" name="high_value_threshold" value="<?php echo esc_attr( (string) $settings['high_value_threshold'] ); ?>" class="regular-text" />
									<p class="description"><?php esc_html_e( 'COD orders at or above this value add +25 risk points for manual review visibility.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Blocked Attempts Activity Log', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="enable_activity_log" value="1" <?php checked( 1, (int) $settings['enable_activity_log'] ); ?> />
										<?php esc_html_e( 'Keep a lightweight log of the latest 100 blocked/restricted checkout attempts', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="cfdg-log-retention"><?php esc_html_e( 'Log Retention Period (Days)', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></label></th>
								<td>
									<input type="number" id="cfdg-log-retention" name="log_retention_days" min="0" max="365" value="<?php echo esc_attr( (string) absint( $settings['log_retention_days'] ) ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( 'Automatically prune Activity Log entries older than this many days (recommended: 30; set to 0 to disable age pruning).', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'GDPR / Privacy Protection', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
								<td>
									<fieldset>
										<label class="cfdg-block-check">
											<input type="checkbox" name="anonymize_log_ip" value="1" <?php checked( 1, (int) $settings['anonymize_log_ip'] ); ?> />
											<?php esc_html_e( 'Anonymize IP addresses stored in the Activity Log using wp_privacy_anonymize_ip()', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
										</label>
										<label class="cfdg-block-check">
											<input type="checkbox" name="mask_log_pii" value="1" <?php checked( 1, (int) $settings['mask_log_pii'] ); ?> />
											<?php esc_html_e( 'Mask phone numbers and email addresses in the Activity Log (e.g., 017***678)', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
										</label>
									</fieldset>
								</td>
							</tr>
						</table>
					</div>
				</div>

				<p class="submit cfdg-submit-bar" data-cfdg-save-bar>
					<button type="submit" class="button button-primary button-large">
						<?php esc_html_e( 'Save Guard Settings', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
					</button>
				</p>
			</form>

			<!-- TAB 3 Companion Card: Historical Phone Index Backfill (Separate form to avoid nested forms) -->
			<div class="cfdg-tab-panel<?php echo 'scoring' === $initial_tab ? ' is-active' : ''; ?>" data-cfdg-panel="scoring">
				<div class="cfdg-card">
					<div class="cfdg-log-header">
						<div>
							<h2><?php esc_html_e( 'Historical Order Phone Index', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></h2>
							<p class="description">
								<?php
								printf(
									/* translators: %d: number of unique hashed phone numbers currently indexed */
									esc_html__( 'Sync up to 500 recent pre-existing orders into the local hashed phone index so formatted phone variants match past RTO orders immediately. Currently indexed: %d unique phones.', 'codnoxa-cod-order-guard-for-woocommerce' ),
									absint( CFDG_Plugin::get_phone_index_count() )
								);
								?>
							</p>
						</div>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="cfdg_rebuild_phone_index" />
							<?php wp_nonce_field( 'cfdg_rebuild_phone_index', 'cfdg_rebuild_phone_index_nonce' ); ?>
							<button type="submit" class="button button-secondary">
								<?php esc_html_e( 'Sync Historical Orders', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
							</button>
						</form>
					</div>
				</div>
			</div>

			<!-- TAB 4: Activity Log (Separate form for Clear Log action) -->
			<div class="cfdg-tab-panel<?php echo 'logs' === $initial_tab ? ' is-active' : ''; ?>" data-cfdg-panel="logs">
				<div class="cfdg-card">
					<div class="cfdg-log-header">
						<div>
							<h2><?php esc_html_e( 'Recent Blocked & Restricted Attempts', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></h2>
							<p class="description">
								<?php
								$retention_days = isset( $settings['log_retention_days'] ) ? absint( $settings['log_retention_days'] ) : 30;
								if ( $retention_days > 0 ) {
									printf(
										/* translators: %d: retention period in days */
										esc_html__( 'Displays up to the latest 100 prevented duplicate orders or restricted COD checkout attempts. Entries older than %d days are pruned automatically.', 'codnoxa-cod-order-guard-for-woocommerce' ),
										absint( $retention_days )
									);
								} else {
									esc_html_e( 'Displays up to the latest 100 prevented duplicate orders or restricted COD checkout attempts.', 'codnoxa-cod-order-guard-for-woocommerce' );
								}
								?>
							</p>
						</div>
						<?php if ( ! empty( $logs ) ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cfdg-clear-logs-form">
								<input type="hidden" name="action" value="cfdg_clear_logs" />
								<?php wp_nonce_field( 'cfdg_clear_logs', 'cfdg_clear_logs_nonce' ); ?>
								<button type="submit" class="button button-secondary">
									<?php esc_html_e( 'Clear Activity Log', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
								</button>
							</form>
						<?php endif; ?>
					</div>

					<?php if ( empty( $logs ) ) : ?>
						<p class="cfdg-empty-log">
							<?php esc_html_e( 'No blocked or restricted checkout attempts have been recorded yet.', 'codnoxa-cod-order-guard-for-woocommerce' ); ?>
						</p>
					<?php else : ?>
						<table class="widefat striped cfdg-log-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Time', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Rule Triggered', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Action', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Contact', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'IP Address', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Cart Total', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Details', 'codnoxa-cod-order-guard-for-woocommerce' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $logs as $entry ) : ?>
									<?php
									$rule_key   = isset( $entry['rule'] ) ? sanitize_key( (string) $entry['rule'] ) : 'unknown';
									$rule_label = isset( $rule_labels[ $rule_key ] ) ? $rule_labels[ $rule_key ] : $rule_key;
									$action_key = isset( $entry['action'] ) ? sanitize_key( (string) $entry['action'] ) : 'blocked';
									$action_txt = 'restrict_cod' === $action_key
										? __( 'COD Restricted', 'codnoxa-cod-order-guard-for-woocommerce' )
										: __( 'Checkout Blocked', 'codnoxa-cod-order-guard-for-woocommerce' );
									$timestamp  = isset( $entry['time'] ) ? absint( $entry['time'] ) : 0;
									$time_str   = $timestamp > 0 ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp ) : '-';
									$contact    = array_filter(
										array(
											isset( $entry['phone'] ) ? (string) $entry['phone'] : '',
											isset( $entry['email'] ) ? (string) $entry['email'] : '',
										)
									);
									$total_val  = isset( $entry['cart_total'] ) ? (float) $entry['cart_total'] : 0.0;
									?>
									<tr>
										<td><?php echo esc_html( $time_str ); ?></td>
										<td><strong><?php echo esc_html( $rule_label ); ?></strong></td>
										<td>
											<span class="cfdg-action-badge cfdg-action-badge--<?php echo esc_attr( $action_key ); ?>">
												<?php echo esc_html( $action_txt ); ?>
											</span>
										</td>
										<td><?php echo esc_html( ! empty( $contact ) ? implode( ' / ', $contact ) : '-' ); ?></td>
										<td><code><?php echo esc_html( ! empty( $entry['ip'] ) ? (string) $entry['ip'] : '-' ); ?></code></td>
										<td><?php echo wp_kses_post( function_exists( 'wc_price' ) ? wc_price( $total_val ) : esc_html( number_format_i18n( $total_val, 2 ) ) ); ?></td>
										<td><?php echo esc_html( isset( $entry['reason'] ) ? (string) $entry['reason'] : '' ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}
}
