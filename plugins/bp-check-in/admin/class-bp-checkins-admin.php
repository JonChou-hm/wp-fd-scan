<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Legacy file name.
/**
 * Legacy admin service class.
 *
 * As of 2.5.0 the admin UI moved to the card-panel controller
 * {@see Bpchk_Admin} (includes/admin/). This class is retained only for the
 * server-side handlers that are still hooked from
 * Bpchk_Checkins::define_admin_hooks():
 *
 *  - bpchk_verify_apikey()          — wp_ajax_bpchk_verify_apikey
 *  - bpchk_setup_admin_bar_links()  — bp_setup_admin_bar
 *  - bp_checkin_add_yozer_activity_setting() — yz_activity_post_types (Youzer)
 *
 * The previous menu / enqueue / settings-page / tab / notice-suppression
 * methods were removed in the wrapper migration; their responsibilities are
 * now owned by Bpchk_Admin.
 *
 * @link       https://wbcomdesigns.com/
 * @since      1.0.0
 *
 * @package    Bp_Checkins
 * @subpackage Bp_Checkins/admin
 * @author     Wbcom Designs <admin@wbcomdesigns.com>
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Bpchk_Checkins_Admin' ) ) :
	// phpcs:ignore Squiz.Commenting.ClassComment.Missing -- Class docblock is above.
	class Bpchk_Checkins_Admin {

		/**
		 * The ID of this plugin.
		 *
		 * @since    1.0.0
		 * @access   private
		 * @var      string    $plugin_name    The ID of this plugin.
		 */
		private $plugin_name;

		/**
		 * The version of this plugin.
		 *
		 * @since    1.0.0
		 * @access   private
		 * @var      string    $version    The current version of this plugin.
		 */
		private $version;

		/**
		 * Initialize the class and set its properties.
		 *
		 * @since    1.0.0
		 * @param      string $plugin_name       The name of this plugin.
		 * @param      string $version    The version of this plugin.
		 */
		public function __construct( $plugin_name, $version ) {
			$this->plugin_name = $plugin_name;
			$this->version     = $version;
		}

		/**
		 * AJAX: verify the Google Maps/Places API key.
		 *
		 * @since 1.0.0
		 */
		public function bpchk_verify_apikey() {
			if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'bp-checkin-nonce' ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Security check failed.', 'bp-check-in' ) ) );
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				exit();
			}
			if ( isset( $_POST['action'] ) && 'bpchk_verify_apikey' === sanitize_text_field( wp_unslash( $_POST['action'] ) ) ) {
				$apikey    = isset( $_POST['apikey'] ) ? sanitize_text_field( wp_unslash( $_POST['apikey'] ) ) : '';
				$latitude  = ( isset( $_POST['latitude'] ) && is_numeric( $_POST['latitude'] ) ) ? floatval( $_POST['latitude'] ) : 0;
				$longitude = ( isset( $_POST['longitude'] ) && is_numeric( $_POST['longitude'] ) ) ? floatval( $_POST['longitude'] ) : 0;

				$radius = 10000;

				$response         = Bpchk_Checkins::bpchk_fetch_google_places( $apikey, $latitude, $longitude, $radius );
				$response_message = Bpchk_Checkins::bpchk_check_google_maps_api_key( $apikey );
				$code             = wp_remote_retrieve_response_code( $response );
				$response_body    = wp_remote_retrieve_body( $response );
				$response_status  = json_decode( $response_body, true );
				if ( ! empty( $response_message ) ) {
					$message = 'not-verified';
					bp_update_option( 'bpchk_apikey_verified', 'no' );
				} elseif ( 'REQUEST_DENIED' === $response_status['status'] ) {
					$message = 'not-verified';
					bp_update_option( 'bpchk_apikey_verified', 'no' );
				} else {
					$message = 'verified';
					bp_update_option( 'bpchk_apikey_verified', 'yes' );
				}

				$response = array(
					'message'        => $message,
					'error_response' => $response_message,
				);
				wp_send_json_success( $response );
				die;
			}
		}

		/**
		 * This function will list the checkin link in the dropdown list.
		 *
		 * @param    array $wp_admin_nav    BuddyPress Check-ins nav array.
		 */
		public function bpchk_setup_admin_bar_links( $wp_admin_nav = array() ) {
			global $wp_admin_bar;

			// No tab, no link: the link would open a 404.
			if ( ! bpchk_checkin_tab_enabled() ) {
				return;
			}

			$checkin_tab_name   = bpchk_checkin_tab_name();
			$profile_menu_slug  = bpchk_checkin_tab_slug();
			$profile_menu_title = apply_filters( 'bpchk_member_profile_checkin_tab_name', esc_html( $checkin_tab_name ) );

			$base_url = bp_loggedin_user_domain() . $profile_menu_slug;
			if ( is_user_logged_in() ) {
				$wp_admin_bar->add_menu(
					array(
						'parent' => 'my-account-buddypress',
						'id'     => 'my-account-' . $profile_menu_slug,
						'title'  => $profile_menu_title,
						'href'   => trailingslashit( $base_url ),
					)
				);
			}
		}

		/**
		 * Add check in activity setting in youzer settings.
		 *
		 * @param array $post_types Activity post types.
		 * @return array
		 */
		public function bp_checkin_add_yozer_activity_setting( $post_types ) {
			$post_types['activity_bpchk_chkins'] = __( 'Activity Check-Ins', 'bp-check-in' );

			return $post_types;
		}
	}
endif;
