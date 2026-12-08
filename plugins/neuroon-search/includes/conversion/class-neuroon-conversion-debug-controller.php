<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Conversion_Debug_Controller {

	public static function notice_cron_disabled() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		if ( strpos( $page, 'neuroon' ) !== 0 ) {
			return;
		}

		echo '<div class="notice notice-warning is-dismissible neuroon-notice-v2 neuroon-notice-v2--warning"><p>';
		echo esc_html__( 'Neuroon: WP Cron is disabled. Sales tracking retries will not work. Please configure a system cron job.', 'neuroon-search' );
		echo '</p></div>';
	}

	public static function ajax_debug() {
		check_ajax_referer( 'neuroon_conversion_debug' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Forbidden', 'neuroon-search' ), 403 );
		}

		$log    = get_option( Neuroon_Conversion_Tracking::OPTION_LOG, array() );
		$failed = get_option( Neuroon_Conversion_Tracking::OPTION_FAILED, array() );

		$cookie_raw    = isset( $_COOKIE[ Neuroon_Conversion_Tracking::COOKIE_NAME ] )
			? sanitize_text_field( wp_unslash( $_COOKIE[ Neuroon_Conversion_Tracking::COOKIE_NAME ] ) )
			: null;
		$cookie_parsed = Neuroon_Click_Attribution_Codec::decode( $cookie_raw );

		$shop_id = get_option( 'neuroon_shop_id', '' );
		$api_url = function_exists( 'neuroon_get_api_url' ) ? neuroon_get_api_url() : '(unknown)';
		$has_key = ! empty( neuroon_get_api_key() );

		$wc_active      = class_exists( 'WooCommerce' );
		$block_checkout = $wc_active && class_exists( 'Automattic\WooCommerce\Blocks\BlockTypes\Checkout' );
		$cron_disabled  = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;

		$pending_retries = array();
		$cron_array      = _get_cron_array();
		if ( is_array( $cron_array ) ) {
			foreach ( $cron_array as $timestamp => $cron ) {
				if ( isset( $cron[ Neuroon_Conversion_Tracking::RETRY_HOOK ] ) ) {
					foreach ( $cron[ Neuroon_Conversion_Tracking::RETRY_HOOK ] as $hook ) {
						$pending_retries[] = array(
							'scheduled_at' => gmdate( 'Y-m-d H:i:s', $timestamp ),
							'args'         => $hook['args'],
						);
					}
				}
			}
		}

		wp_send_json_success(
			array(
				'conversion_log'      => array_reverse( $log ),
				'failed_conversions'  => $failed,
				'wc_logger_available' => function_exists( 'wc_get_logger' ),
				'cookie'              => array(
					'present' => $cookie_raw !== null,
					'raw'     => $cookie_raw ? sanitize_text_field( substr( $cookie_raw, 0, 500 ) ) : null,
					'parsed'  => is_array( $cookie_parsed ) ? $cookie_parsed : array(),
					'count'   => is_array( $cookie_parsed ) ? count( $cookie_parsed ) : 0,
				),
				'config'              => array(
					'shop_id'        => $shop_id ? substr( $shop_id, 0, 8 ) . '...' : '(empty)',
					'api_url'        => $api_url,
					'has_api_key'    => $has_key,
					'wc_active'      => $wc_active,
					'block_checkout' => $block_checkout,
					'cron_disabled'  => $cron_disabled,
				),
				'pending_retries'     => $pending_retries,
				'metrics_14d'         => Neuroon_Conversion_Metrics::summary( 14 ),
				'server_time'         => current_time( 'mysql' ),
			)
		);
	}
}
