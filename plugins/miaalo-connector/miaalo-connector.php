<?php
/**
 * Plugin Name:       Miaalo Connector
 * Plugin URI:        https://miaalo.com/
 * Description:       Connect WordPress forms to Miaalo or any HTTPS CRM endpoint with multi-form mapping, AES-256-GCM encryption, and Anti-Spam Shield by FairShare IT.
 * Version:           5.5.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            FairShare IT Services Pvt Ltd
 * Author URI:        https://fairshare.tech/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       miaalo-connector
 */

namespace FairShare\MiaaloConnector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( __NAMESPACE__ . '\Plugin' ) ) {

	final class Plugin {

		const VERSION        = '5.5.2';
		const OPTION_KEY     = 'miaalo_wpforms_v5_settings';
		const STATUS_KEY     = 'miaalo_wpforms_v5_status';
		const LOG_KEY        = 'miaalo_wpforms_v5_logs';
		const SPAM_LOG_KEY   = 'miaalo_wpforms_v5_spam_logs';
		const SPAM_COUNT_KEY = 'miaalo_wpforms_v5_spam_count';
		const QUEUE_KEY      = 'miaalo_wpforms_v5_retry_queue';
		const CRON_HOOK      = 'miaalo_wpforms_v5_retry_cron';
		const SLUG           = 'miaalo-connector';

		private static $instance = null;

		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		private function __construct() {
			$dir = plugin_dir_path( __FILE__ );

			require_once $dir . 'includes/class-crypto.php';
			require_once $dir . 'includes/class-form-inspector.php';
			require_once $dir . 'includes/class-spam-guard.php';
			require_once $dir . 'includes/class-sender.php';
			require_once $dir . 'includes/class-admin.php';

			register_activation_hook( __FILE__, array( __CLASS__, 'activate' ) );
			register_deactivation_hook( __FILE__, array( __CLASS__, 'deactivate' ) );

			add_action( 'plugins_loaded', array( $this, 'init' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'action_links' ) );
		}

		public static function activate() {
			if ( false === get_option( self::OPTION_KEY ) ) {
				$legacy = get_option( 'miaalo_wpforms_v4_settings', get_option( 'miaalo_wpforms_v3_settings', array() ) );

				$defaults = array(
					'enabled'           => isset( $legacy['enabled'] ) ? (int) $legacy['enabled'] : 1,
					'endpoint_url'      => isset( $legacy['endpoint_url'] ) ? esc_url_raw( (string) $legacy['endpoint_url'] ) : '',
					'api_key_encrypted' => $legacy['api_key_encrypted'] ?? '',
					'api_key_hint'      => $legacy['api_key_hint'] ?? '',
					'form_source'       => ! empty( $legacy['form_id'] ) ? 'wpforms:' . absint( $legacy['form_id'] ) : '',
					'form_id'           => isset( $legacy['form_id'] ) ? absint( $legacy['form_id'] ) : 0,
					'smart_fallback'    => 1,
					'auto_retry'        => 1,
					'alert_on_failure'  => 1,
					'phone_prefix_91'      => isset( $legacy['phone_prefix_91'] ) ? (int) $legacy['phone_prefix_91'] : 1,
					'timeout'              => isset( $legacy['timeout'] ) ? absint( $legacy['timeout'] ) : 10,
					'spam_enabled'         => 0,
					'spam_block_urls'      => 1,
					'spam_block_pitches'   => 1,
					'spam_block_keywords'  => 1,
					'spam_use_wp_keys'     => 1,
					'spam_frontend_guard'  => 1,
					'spam_cooldown_sec'    => 60,
					'spam_custom_keywords' => '',
					'field_mappings'       => ! empty( $legacy['field_mappings'] ) && is_array( $legacy['field_mappings'] ) ? $legacy['field_mappings'] : array(),
				);

				add_option( self::OPTION_KEY, $defaults, '', false );
			}
		}

		public static function deactivate() {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}

		public function init() {
			Spam_Guard::register_frontend_hooks();

			$sender = new Sender();
			$sender->register_hooks();

			if ( is_admin() ) {
				$inspector = new Form_Inspector();
				$admin     = new Admin( $sender, $inspector );
				$admin->register_hooks();
			}
		}

		public function action_links( $links ) {
			$url  = admin_url( 'options-general.php?page=' . self::SLUG );
			$link = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Settings', 'miaalo-connector' ) );
			array_unshift( $links, $link );
			return $links;
		}
	}

	Plugin::instance();
}
