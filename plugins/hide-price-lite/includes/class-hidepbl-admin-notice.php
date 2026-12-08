<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'HIDEPBL_Admin_Notice' ) ) {

	class HIDEPBL_Admin_Notice {

		const USER_META_KEY  = 'hidepbl_pro_notice_dismissed_at';
		const NONCE_ACTION   = 'hidepbl_dismiss_pro_notice';
		const REAPPEAR_AFTER = 604800; // 7 days in seconds.

		private static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		private function __clone() {}

		public function __wakeup() {}

		public function __construct() {
			add_action( 'admin_notices', array( __CLASS__, 'hidepbl_render_notice' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'hidepbl_enqueue_dismiss_script' ) );
			add_action( 'wp_ajax_hidepbl_dismiss_pro_notice', array( __CLASS__, 'hidepbl_handle_dismiss' ) );
		}

		public static function hidepbl_render_notice() {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return;
			}
			if ( ! HIDEPBL_Settings::hidepbl_is_current_screen() ) {
				return;
			}
			$user_id = get_current_user_id();
			if ( ! $user_id ) {
				return;
			}
			$dismissed_at = (int) get_user_meta( $user_id, self::USER_META_KEY, true );
			if ( $dismissed_at && ( time() - $dismissed_at ) < self::REAPPEAR_AFTER ) {
				return;
			}
			?>
			<div class="notice notice-info is-dismissible hidepbl-pro-notice">
				<h3 style="margin:0.5em 0 0.25em;font-size:14px;font-weight:600;">
					<?php esc_html_e( "You're using Hide Price Button Lite", 'hide-price-lite' ); ?>
				</h3>
				<p>
					<?php esc_html_e( 'Lite hides prices and the Add to Cart button globally for guests and one extra role. Upgrade to Pro for per-product, per-category, per-country, multi-role, and request-a-quote controls.', 'hide-price-lite' ); ?>
				</p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( HIDEPBL_PRO_URL ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Upgrade to Pro', 'hide-price-lite' ); ?>
					</a>
				</p>
			</div>
			<?php
		}

		public static function hidepbl_enqueue_dismiss_script() {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return;
			}
			if ( ! HIDEPBL_Settings::hidepbl_is_current_screen() ) {
				return;
			}
			$handle = 'hidepbl-admin-notice';
			wp_register_script( $handle, '', array( 'jquery' ), HIDEPBL_VERSION, true );
			wp_enqueue_script( $handle );
			$script = sprintf(
				'(function($){"use strict";$(function(){$(document).on("click",".hidepbl-pro-notice .notice-dismiss",function(){$.post(%1$s,{action:"hidepbl_dismiss_pro_notice",_wpnonce:%2$s});});});})(jQuery);',
				wp_json_encode( admin_url( 'admin-ajax.php' ) ),
				wp_json_encode( wp_create_nonce( self::NONCE_ACTION ) )
			);
			wp_add_inline_script( $handle, $script );
		}

		public static function hidepbl_handle_dismiss() {
			check_ajax_referer( self::NONCE_ACTION );
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error();
			}
			update_user_meta( get_current_user_id(), self::USER_META_KEY, time() );
			wp_send_json_success();
		}
	}

	HIDEPBL_Admin_Notice::instance();
}
