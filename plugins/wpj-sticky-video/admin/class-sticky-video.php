<?php
/**
 * Admin menu and settings (FREE).
 *
 * @package WPJSV_Sticky_Video
 */

namespace wpjsv_sticky_video_free {

	if ( ! defined( 'ABSPATH' ) ) {
		exit;
	}

	/**
	 * Class WPJSV_Free_Menu_Class
	 */
	class WPJSV_Free_Menu_Class {

		/**
		 * Instance of this class.
		 *
		 * @var object|null
		 */
		protected static $instance = null;

		/**
		 * Initialization.
		 */
		public function __construct() {
			add_action( 'admin_menu', array( $this, 'add_menu' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

			add_action( 'save_wpjsv_settings', array( $this, 'save_data' ) );
			add_action( 'add_meta_boxes', array( $this, 'add_exclude_metabox' ) );
			add_action( 'save_post', array( $this, 'save_exclude_meta' ) );
		}

		/**
		 * Returns an instance of this class.
		 *
		 * @return object
		 */
		public static function get_instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Enqueue admin-only assets on plugin settings page.
		 *
		 * @param string $hook_suffix Current admin page hook.
		 */
		public function enqueue_admin_assets( $hook_suffix ) {
			if ( 'settings_page_wpjsv_sticky_video_settings' !== $hook_suffix ) {
				return;
			}

			wp_enqueue_style(
				'wpjsv-admin-settings',
				plugin_dir_url( __FILE__ ) . 'assets/css/wpj-admin-settings.css',
				array(),
				\WPJSV_STICKY_VIDEO_VERSION
			);

			wp_enqueue_script(
				'wpjsv-admin-settings',
				plugin_dir_url( __FILE__ ) . 'assets/js/wpj-admin-settings.js',
				array( 'jquery' ),
				\WPJSV_STICKY_VIDEO_VERSION,
				true
			);
		}

		/**
		 * Adding custom main menu.
		 * Hidden when PRO plugin is active (PRO shows its own menu).
		 */
		public function add_menu() {
			if ( ! function_exists( 'is_plugin_active' ) ) {
				include_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			if ( is_plugin_active( 'wpj-sticky-video-PRO/sticky-video.php' ) ) {
				return;
			}
			add_options_page(
				__( 'StickyVideo', 'wpj-sticky-video' ),
				__( 'StickyVideo', 'wpj-sticky-video' ),
				'manage_options',
				'wpjsv_sticky_video_settings',
				array( $this, 'load_template' )
			);
		}

		/**
		 * Loading menu html template.
		 */
		public function load_template() {
			do_action( 'wpjsv_before_template_load' );

			include_once __DIR__ . '/templates/wpj-sticky-video-responsive.php';

			do_action( 'wpjsv_after_template_load' );
		}

		/**
		 * Saving fields into option table.
		 */
		public function save_data() {
			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}

			if ( ! isset( $_POST['wpjsv_settings_nonce'] ) ) {
				return;
			}

			$nonce = sanitize_text_field( wp_unslash( $_POST['wpjsv_settings_nonce'] ) );
			if ( ! wp_verify_nonce( $nonce, 'wpjsv_save_settings' ) ) {
				return;
			}

			$updated_msg = '<div class="updated notice %s is-dismissible">
							<p><b>%s</b></p>
                            <button type="button" class="notice-dismiss">
                            </button>
                            </div>';

			$devices = array( 'desktop', 'tablet', 'mobile' );

			foreach ( $devices as $device ) {
				$h_key = $device . '_h_position';
				if ( isset( $_POST[ $h_key ] ) && isset( $_POST[ $device . '_h_value' ] ) && isset( $_POST[ $device . '_h_unit' ] ) ) {
					$h_pos  = sanitize_text_field( wp_unslash( $_POST[ $h_key ] ) );
					$h_val  = sanitize_text_field( wp_unslash( $_POST[ $device . '_h_value' ] ) );
					$h_unit = sanitize_text_field( wp_unslash( $_POST[ $device . '_h_unit' ] ) );

					if ( 'left' === $h_pos ) {
						update_option( 'wpjsv_' . $device . '_left', $h_val . $h_unit );
						update_option( 'wpjsv_' . $device . '_right', '' );
					} else {
						update_option( 'wpjsv_' . $device . '_right', $h_val . $h_unit );
						update_option( 'wpjsv_' . $device . '_left', '' );
					}
				}

				$v_key = $device . '_v_position';
				if ( isset( $_POST[ $v_key ] ) && isset( $_POST[ $device . '_v_value' ] ) && isset( $_POST[ $device . '_v_unit' ] ) ) {
					$v_pos  = sanitize_text_field( wp_unslash( $_POST[ $v_key ] ) );
					$v_val  = sanitize_text_field( wp_unslash( $_POST[ $device . '_v_value' ] ) );
					$v_unit = sanitize_text_field( wp_unslash( $_POST[ $device . '_v_unit' ] ) );

					if ( 'top' === $v_pos ) {
						update_option( 'wpjsv_' . $device . '_top', $v_val . $v_unit );
						update_option( 'wpjsv_' . $device . '_bottom', '' );
					} else {
						update_option( 'wpjsv_' . $device . '_bottom', $v_val . $v_unit );
						update_option( 'wpjsv_' . $device . '_top', '' );
					}
				}

				if ( isset( $_POST[ $device . '_width_value' ] ) && isset( $_POST[ $device . '_width_unit' ] ) ) {
					$w_val  = sanitize_text_field( wp_unslash( $_POST[ $device . '_width_value' ] ) );
					$w_unit = sanitize_text_field( wp_unslash( $_POST[ $device . '_width_unit' ] ) );
					update_option( 'wpjsv_' . $device . '_width', $w_val . $w_unit );
				}

				if ( isset( $_POST[ $device . '_height_value' ] ) && isset( $_POST[ $device . '_height_unit' ] ) ) {
					$h_val  = sanitize_text_field( wp_unslash( $_POST[ $device . '_height_value' ] ) );
					$h_unit = sanitize_text_field( wp_unslash( $_POST[ $device . '_height_unit' ] ) );
					update_option( 'wpjsv_' . $device . '_height', $h_val . $h_unit );
				}
			}

			update_option( 'wpjsv_left_1', get_option( 'wpjsv_desktop_left', '' ) );
			update_option( 'wpjsv_right_2', get_option( 'wpjsv_desktop_right', '20px' ) );
			update_option( 'wpjsv_top_3', get_option( 'wpjsv_desktop_top', '' ) );
			update_option( 'wpjsv_bottom_4', get_option( 'wpjsv_desktop_bottom', '20px' ) );
			update_option( 'wpjsv_width_5', get_option( 'wpjsv_desktop_width', '384px' ) );
			update_option( 'wpjsv_height_6', get_option( 'wpjsv_desktop_height', '216px' ) );

			$css_enabled = isset( $_POST['wpjsv_load_plugin_css'] ) ? '1' : '0';
			update_option( 'wpjsv_load_plugin_css', $css_enabled );

			update_option( 'wpjsv_auto_stick', isset( $_POST['wpjsv_auto_stick'] ) ? '1' : '0' );
			update_option( 'wpjsv_auto_play', isset( $_POST['wpjsv_auto_play'] ) ? '1' : '0' );

			echo wp_kses_post(
				sprintf(
					$updated_msg,
					'notice-success',
					__( 'Settings updated!', 'wpj-sticky-video' )
				)
			);
		}

		/**
		 * Register metabox for per-post sticky video exclusion.
		 */
		public function add_exclude_metabox() {
			if ( ! function_exists( 'is_plugin_active' ) ) {
				include_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			if ( is_plugin_active( 'wpj-sticky-video-PRO/sticky-video.php' ) ) {
				return;
			}
			add_meta_box(
				'wpjsv_exclude_metabox',
				__( 'WPJ Sticky Video', 'wpj-sticky-video' ),
				array( $this, 'render_exclude_metabox' ),
				array( 'post', 'page' ),
				'side',
				'default'
			);
		}

		/**
		 * Render the exclude metabox HTML.
		 *
		 * @param \WP_Post $post Current post object.
		 */
		public function render_exclude_metabox( $post ) {
			wp_nonce_field( 'wpjsv_exclude_save', 'wpjsv_exclude_nonce' );
			$exclude = get_post_meta( $post->ID, 'wpjsv_exclude_post', true );
			if ( '' === $exclude ) {
				$exclude = get_post_meta( $post->ID, 'wpj_sticky_video_exclude', true );
			}
			?>
			<label style="display: flex; align-items: center; gap: 6px; cursor: pointer;">
				<input type="checkbox" name="wpjsv_exclude_post" value="1" <?php checked( '1', $exclude ); ?> />
				<?php esc_html_e( 'Disable sticky video on this page', 'wpj-sticky-video' ); ?>
			</label>
			<?php
		}

		/**
		 * Save the per-post exclude meta.
		 *
		 * @param int $post_id Current post ID.
		 */
		public function save_exclude_meta( $post_id ) {
			if ( ! isset( $_POST['wpjsv_exclude_nonce'] ) ) {
				return;
			}

			$nonce = sanitize_text_field( wp_unslash( $_POST['wpjsv_exclude_nonce'] ) );
			if ( ! wp_verify_nonce( $nonce, 'wpjsv_exclude_save' ) ) {
				return;
			}

			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}

			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}

			if ( isset( $_POST['wpjsv_exclude_post'] ) ) {
				update_post_meta( $post_id, 'wpjsv_exclude_post', '1' );
			} else {
				delete_post_meta( $post_id, 'wpjsv_exclude_post' );
			}
			delete_post_meta( $post_id, 'wpj_sticky_video_exclude' );
		}
	}

	WPJSV_Free_Menu_Class::get_instance();
}
