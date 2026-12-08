<?php
/**
 * Plugin Name: ICWT Responsive Device Preview
 * Description: Enhances the built-in WordPress editor preview with a device selection for the frontend preview. Works with classic and block editor.
 * Version: 1.5.6
 * Requires at least: 5.0
 * Requires PHP: 7.0
 * Author: ICWT GmbH
 * Author URI: https://www.icwt.de
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: icwt-responsive-device-preview
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ICWT_RESPONSIVE_DEVICE_PREVIEW_VERSION', '1.5.6' );

class ICWT_Responsive_Device_Preview_Plugin {

	public function __construct() {
		// Modify the built-in preview link
		add_filter( 'preview_post_link', array( $this, 'modify_preview_link' ), 10, 2 );

		// Handle the custom device preview request
		add_action( 'template_redirect', array( $this, 'handle_preview_request' ) );

		// Global output buffering to catch all links when in iframe
		add_action( 'template_redirect', array( $this, 'start_output_buffer' ), 1 );

		// Hide admin bar in the device preview
		add_filter( 'show_admin_bar', array( $this, 'hide_admin_bar' ) );

		// Settings page
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );

		// Frontend controls
		add_action( 'wp_footer', array( $this, 'maybe_render_frontend_controls' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_filter( 'template_include', array( $this, 'stop_template_loader_on_preview' ) );

		// Custom styles for iframe to handle admin bar visibility
		add_action( 'wp_head', array( $this, 'add_iframe_custom_styles' ) );

		// Automatic redirection for Show on Frontend
		add_action( 'template_redirect', array( $this, 'maybe_redirect_to_preview' ), 5 );

		// Add settings link to plugin overview
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'add_plugin_action_links' ) );

		// Admin bar menu
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_menu' ), 100 );

		// Handle admin bar toggles
		add_action( 'init', array( $this, 'handle_admin_bar_toggles' ) );
	}

	/**
	 * Adds a menu to the admin bar.
	 */
	public function add_admin_bar_menu( $wp_admin_bar ) {
		if ( is_admin() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$is_active      = get_user_meta( get_current_user_id(), 'irdp_active', true ) === '1';
		$nonce          = wp_create_nonce( 'irdp_admin_bar_action' );

		// Toggle Active
		$toggle_href = add_query_arg( 'irdp_toggle_active', 1 );
		if ( $is_active ) {
			$toggle_href = remove_query_arg( array( 'icwt_responsive_device_preview', 'is_icwt_responsive_device_iframe', 'irdp_device' ), $toggle_href );
		}

		$wp_admin_bar->add_node( array(
			'id'    => 'irdp-toggle-active',
			'title' => ( $is_active ? '<span class="ab-icon dashicons-smartphone"></span>' . esc_html__( 'Disable Device Preview', 'icwt-responsive-device-preview' ) : '<span class="ab-icon dashicons-smartphone"></span>' . esc_html__( 'Enable Device Preview', 'icwt-responsive-device-preview' ) ),
			'href'  => wp_nonce_url( $toggle_href, 'irdp_admin_bar_action', 'irdp_nonce' ),
			'meta'  => array(
				'target' => '_parent',
			),
		) );

		// Settings Link
		$wp_admin_bar->add_node( array(
			'parent' => 'irdp-toggle-active',
			'id'     => 'irdp-settings',
			'title'  => esc_html__( 'Settings', 'icwt-responsive-device-preview' ),
			'href'   => admin_url( 'options-general.php?page=icwt-responsive-device-preview' ),
			'meta'   => array(
				'target' => '_parent',
			),
		) );
	}

	/**
	 * Handles toggle actions from the admin bar.
	 */
	public function handle_admin_bar_toggles() {
		if ( is_admin() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$nonce = isset( $_GET['irdp_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['irdp_nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'irdp_admin_bar_action' ) ) {
			return;
		}

		if ( isset( $_GET['irdp_toggle_active'] ) ) {
			$user_id   = get_current_user_id();
			$is_active = get_user_meta( $user_id, 'irdp_active', true ) === '1';
			
			$redirect_url = remove_query_arg( array( 'irdp_toggle_active', 'irdp_nonce' ) );
			
			// If we just enabled it, we want to make sure the preview wrapper is triggered
			if ( ! $is_active ) {
				$redirect_url = add_query_arg( array(
					'icwt_responsive_device_preview' => 1,
					'irdp_nonce' => wp_create_nonce( 'icwt_responsive_device_preview_action' )
				), remove_query_arg( 'is_icwt_responsive_device_iframe', $redirect_url ) );
			} else {
				// If we disabled it, remove preview params
				$redirect_url = remove_query_arg( array( 'icwt_responsive_device_preview', 'irdp_nonce', 'is_icwt_responsive_device_iframe', 'irdp_device' ), $redirect_url );
				
				// Set a flag to let JS know we just disabled it to prevent immediate redirect loop
				$redirect_url = add_query_arg( 'irdp_disabled', '1', $redirect_url );

				// Ensure no fragments or other query params that might interfere are left
				// and specifically remove any trailing ampersands or question marks
				$redirect_url = preg_replace( '/[?&]$/', '', $redirect_url );
			}

			if ( $is_active ) {
				update_user_meta( $user_id, 'irdp_active', '0' );
			} else {
				update_user_meta( $user_id, 'irdp_active', '1' );
			}

			wp_safe_redirect( $redirect_url );
			exit;
		}
	}

	public function add_plugin_action_links( $links ) {
		$settings_link = '<a href="' . admin_url( 'options-general.php?page=icwt-responsive-device-preview' ) . '">' . esc_html__( 'Settings', 'icwt-responsive-device-preview' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Starts output buffering if we are inside the preview iframe.
	 */
	public function start_output_buffer() {
		if ( ! is_admin() && current_user_can( 'edit_posts' ) && isset( $_GET['is_icwt_responsive_device_iframe'] ) ) {
			$nonce = isset( $_GET['irdp_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['irdp_nonce'] ) ) : '';
			if ( ! $nonce || ! wp_verify_nonce( $nonce, 'icwt_responsive_device_preview_action' ) ) {
				return;
			}
			// Skip for non-HTML requests if possible, but template_redirect is usually for HTML
			ob_start( array( $this, 'process_output' ) );
		}
	}

	/**
	 * Process the buffered output and append iframe parameters to links.
	 */
	public function process_output( $content ) {
		return $this->append_iframe_param_to_links( $content );
	}

	/**
	 * Appends the iframe parameter to internal links when inside the preview iframe.
	 */
	public function append_iframe_param_to_links( $content ) {
		if ( is_admin() || ! isset( $_GET['is_icwt_responsive_device_iframe'] ) ) {
			return $content;
		}

		$nonce = isset( $_GET['irdp_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['irdp_nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'icwt_responsive_device_preview_action' ) ) {
			return $content;
		}

		$home_url = home_url();
		
		// Regex to find internal links
		// Matches <a ... href="URL" ...>
		// We only want to target internal links to avoid issues with external ones.
		return preg_replace_callback(
			'/<a\s+([^>]*?)href=(["\'])([^"\']+?)\2([^>]*?)>/i',
			function( $matches ) use ( $home_url, $nonce ) {
				$before_href = $matches[1];
				$quote       = $matches[2];
				$url         = $matches[3];
				$after_href  = $matches[4];

				// Skip links that are part of the admin bar
				if ( strpos( $before_href, 'ab-item' ) !== false || strpos( $after_href, 'ab-item' ) !== false ) {
					return $matches[0];
				}

				// Check if it's an internal link
				if ( strpos( $url, $home_url ) === 0 || ( strpos( $url, '/' ) === 0 && strpos( $url, '//' ) !== 0 ) ) {
 				// Avoid anchor links and already modified links
					if ( strpos( $url, '#' ) !== 0 && strpos( $url, 'icwt_responsive_device_preview' ) === false ) {
						// Filter out common asset extensions and admin links
						if ( ! preg_match( '/\.(jpg|jpeg|png|gif|svg|pdf|zip|mp4|webm|mp3)$/i', $url ) && strpos( $url, 'wp-admin' ) === false ) {
							$new_url = add_query_arg(
								array(
									'icwt_responsive_device_preview' => 1,
									'irdp_nonce'                       => $nonce
								),
								$url
							);
							return sprintf( '<a %shref=%s%s%s%s>', $before_href, $quote, $new_url, $quote, $after_href );
						}
					}
				}
				return $matches[0];
			},
			$content
		);
	}

	/**
	 * Automatically redirects to the preview wrapper if Show on Frontend is active
	 * and we are on a regular frontend page.
	 */
	public function maybe_redirect_to_preview() {
		if ( is_admin() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		if ( isset( $_GET['is_icwt_responsive_device_iframe'] ) ) {
			$nonce = isset( $_GET['irdp_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['irdp_nonce'] ) ) : '';
			if ( $nonce && wp_verify_nonce( $nonce, 'icwt_responsive_device_preview_action' ) ) {
				return;
			}
		}

		if ( isset( $_GET['icwt_responsive_device_preview'] ) ) {
			$nonce = isset( $_GET['irdp_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['irdp_nonce'] ) ) : '';
			if ( $nonce && wp_verify_nonce( $nonce, 'icwt_responsive_device_preview_action' ) ) {
				return;
			}
		}

		// Only redirect if the user has specifically chosen to see the preview
		// We can check user meta for this.
		$is_active = get_user_meta( get_current_user_id(), 'irdp_active', true ) === '1';

		if ( ! $is_active || isset( $_GET['irdp_disabled'] ) ) {
			return;
		}

		$url = add_query_arg(
			array(
				'icwt_responsive_device_preview' => 1,
				'irdp_nonce'                     => wp_create_nonce( 'icwt_responsive_device_preview_action' )
			)
		);

		// If this is a preview link from editor, it might already have query params
		// add_query_arg preserves existing ones, which is good.

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Adds the settings page to the admin menu.
	 */
	public function add_settings_page() {
		add_options_page(
			esc_html__( 'Responsive Device Preview Settings', 'icwt-responsive-device-preview' ),
			esc_html__( 'Responsive Preview', 'icwt-responsive-device-preview' ),
			'manage_options',
			'icwt-responsive-device-preview',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Registers the plugin settings.
	 */
	public function register_settings() {
		register_setting( 'icwt_responsive_device_preview_settings', 'irdp_tablet_width', array( 'type' => 'number', 'default' => 768, 'sanitize_callback' => 'absint' ) );
		register_setting( 'icwt_responsive_device_preview_settings', 'irdp_tablet_height', array( 'type' => 'number', 'default' => 1024, 'sanitize_callback' => 'absint' ) );
		register_setting( 'icwt_responsive_device_preview_settings', 'irdp_mobile_width', array( 'type' => 'number', 'default' => 375, 'sanitize_callback' => 'absint' ) );
		register_setting( 'icwt_responsive_device_preview_settings', 'irdp_mobile_height', array( 'type' => 'number', 'default' => 667, 'sanitize_callback' => 'absint' ) );

		add_settings_section(
			'irdp_viewport_section',
			esc_html__( 'Viewport Sizes', 'icwt-responsive-device-preview' ),
			null,
			'icwt-responsive-device-preview'
		);

		add_settings_field(
			'irdp_tablet_size',
			esc_html__( 'Tablet Size', 'icwt-responsive-device-preview' ),
			array( $this, 'render_tablet_size_field' ),
			'icwt-responsive-device-preview',
			'irdp_viewport_section'
		);

		add_settings_field(
			'irdp_mobile_size',
			esc_html__( 'Mobile Size', 'icwt-responsive-device-preview' ),
			array( $this, 'render_mobile_size_field' ),
			'icwt-responsive-device-preview',
			'irdp_viewport_section'
		);
	}

	public function render_tablet_size_field() {
		$width  = get_option( 'irdp_tablet_width', 768 );
		$height = get_option( 'irdp_tablet_height', 1024 );
		?>
		<input type="number" name="irdp_tablet_width" value="<?php echo esc_attr( $width ); ?>" class="small-text"> x 
		<input type="number" name="irdp_tablet_height" value="<?php echo esc_attr( $height ); ?>" class="small-text"> px
		<p class="description"><?php esc_html_e( 'Width x Height', 'icwt-responsive-device-preview' ); ?></p>
		<?php
	}

	public function render_mobile_size_field() {
		$width  = get_option( 'irdp_mobile_width', 375 );
		$height = get_option( 'irdp_mobile_height', 667 );
		?>
		<input type="number" name="irdp_mobile_width" value="<?php echo esc_attr( $width ); ?>" class="small-text"> x 
		<input type="number" name="irdp_mobile_height" value="<?php echo esc_attr( $height ); ?>" class="small-text"> px
		<p class="description"><?php esc_html_e( 'Width x Height', 'icwt-responsive-device-preview' ); ?></p>
		<?php
	}

	/**
	 * Renders the settings page.
	 */
	public function render_settings_page() {
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'icwt_responsive_device_preview_settings' );
				do_settings_sections( 'icwt-responsive-device-preview' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Enqueues assets on the frontend if needed.
	 */
	public function enqueue_frontend_assets() {
		if ( is_admin() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$is_active = get_user_meta( get_current_user_id(), 'irdp_active', true ) === '1';
		$is_preview_mode = isset( $_GET['icwt_responsive_device_preview'] ) || isset( $_GET['is_icwt_responsive_device_iframe'] );

		// Don't enqueue if not active, unless we are already in preview mode (e.g. following a link)
		if ( ! $is_active && ! $is_preview_mode ) {
			return;
		}

		// Don't enqueue if already in preview mode with valid nonce (handled in handle_preview_request/render_preview_page)
		if ( isset( $_GET['icwt_responsive_device_preview'] ) ) {
			$nonce = isset( $_GET['irdp_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['irdp_nonce'] ) ) : '';
			if ( $nonce && wp_verify_nonce( $nonce, 'icwt_responsive_device_preview_action' ) ) {
				return;
			}
		}
		if ( isset( $_GET['is_icwt_responsive_device_iframe'] ) ) {
			$nonce = isset( $_GET['irdp_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['irdp_nonce'] ) ) : '';
			if ( $nonce && wp_verify_nonce( $nonce, 'icwt_responsive_device_preview_action' ) ) {
				return;
			}
		}

		$tablet_width  = get_option( 'irdp_tablet_width', 768 );
		$mobile_width  = get_option( 'irdp_mobile_width', 375 );

		$css_path = plugin_dir_path( __FILE__ ) . 'assets/css/preview.css';
		$js_path  = plugin_dir_path( __FILE__ ) . 'assets/js/preview.js';
		$css_ver  = file_exists( $css_path ) ? filemtime( $css_path ) : ICWT_RESPONSIVE_DEVICE_PREVIEW_VERSION;
		$js_ver   = file_exists( $js_path ) ? filemtime( $js_path ) : ICWT_RESPONSIVE_DEVICE_PREVIEW_VERSION;

		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'icwt-responsive-device-preview', plugins_url( 'assets/css/preview.css', __FILE__ ), array( 'dashicons' ), $css_ver );
		wp_enqueue_script( 'icwt-responsive-device-preview', plugins_url( 'assets/js/preview.js', __FILE__ ), array(), $js_ver, true );
		wp_localize_script( 'icwt-responsive-device-preview', 'irdp_data', array(
			'nonce'     => wp_create_nonce( 'icwt_responsive_device_preview_action' ),
			'is_active' => ( get_user_meta( get_current_user_id(), 'irdp_active', true ) === '1' ),
		) );

		$custom_css = "
			.view-tablet:not(.view-desktop) body > *:not(.icwt-responsive-device-preview-controls):not(#wpadminbar) {
				max-width: " . intval( $tablet_width ) . "px !important;
			}
			.view-mobile:not(.view-desktop) body > *:not(.icwt-responsive-device-preview-controls):not(#wpadminbar) {
				max-width: " . intval( $mobile_width ) . "px !important;
			}
		";
		wp_add_inline_style( 'icwt-responsive-device-preview', $custom_css );
	}

	public function maybe_render_frontend_controls() {
		if ( is_admin() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$is_active = get_user_meta( get_current_user_id(), 'irdp_active', true ) === '1';
		$is_preview_mode = isset( $_GET['icwt_responsive_device_preview'] ) || isset( $_GET['is_icwt_responsive_device_iframe'] );

		// Don't render if not active, unless we are already in preview mode
		if ( ! $is_active && ! $is_preview_mode ) {
			return;
		}

		// Don't render if already in preview mode (iframe)
		if ( isset( $_GET['is_icwt_responsive_device_iframe'] ) ) {
			$nonce = isset( $_GET['irdp_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['irdp_nonce'] ) ) : '';
			if ( $nonce && wp_verify_nonce( $nonce, 'icwt_responsive_device_preview_action' ) ) {
				return;
			}
		}

		// We DO want to render if icwt_responsive_device_preview=1 is present (the wrapper)
		// Or if we are on a regular page and the feature is active.

		$this->render_controls();
	}

	/**
	 * Renders the preview controls.
	 */
	private function render_controls() {
		$tablet_width  = get_option( 'irdp_tablet_width', 768 );
		$mobile_width  = get_option( 'irdp_mobile_width', 375 );
		?>
		<div class="icwt-responsive-device-preview-controls">
			<button type="button" class="preview-desktop active" onclick="setDevice('desktop', this)" title="<?php echo esc_attr__( 'Desktop', 'icwt-responsive-device-preview' ); ?>">
				<span class="dashicons dashicons-desktop"></span>
				<span class="screen-reader-text"><?php echo esc_html__( 'Desktop', 'icwt-responsive-device-preview' ); ?></span>
			</button>
            <button type="button" class="preview-tablet" onclick="setDevice('tablet', this)" title="<?php 
				/* translators: %d: Tablet width in pixels */
				echo esc_attr( sprintf( __( 'Tablet (%dpx)', 'icwt-responsive-device-preview' ), $tablet_width ) ); ?>">
				<span class="dashicons dashicons-tablet"></span>
				<span class="screen-reader-text"><?php echo esc_html__( 'Tablet', 'icwt-responsive-device-preview' ); ?></span>
			</button>
            <button type="button" class="preview-mobile" onclick="setDevice('mobile', this)" title="<?php 
				/* translators: %d: Mobile width in pixels */
				echo esc_attr( sprintf( __( 'Mobile (%dpx)', 'icwt-responsive-device-preview' ), $mobile_width ) ); ?>">
				<span class="dashicons dashicons-smartphone"></span>
				<span class="screen-reader-text"><?php echo esc_html__( 'Mobile', 'icwt-responsive-device-preview' ); ?></span>
			</button>
            <div class="drag-handle" title="<?php echo esc_attr__( 'Drag to move', 'icwt-responsive-device-preview' ); ?>">
                <span class="dashicons dashicons-move"></span>
            </div>
            <button type="button" class="hide-controls" onclick="toggleControls()" title="<?php echo esc_attr__( 'Hide Toolbar. Reload the page to show it again', 'icwt-responsive-device-preview' ); ?>">
                <span class="dashicons dashicons-hidden"></span>
                <span class="screen-reader-text"><?php echo esc_html__( 'Hide Toolbar. Reload the page to show it again', 'icwt-responsive-device-preview' ); ?></span>
            </button>
            <div class="credits">
				<?php echo esc_html__( 'made by', 'icwt-responsive-device-preview' ); ?><a href='https://www.icwt.de/' target='_blank' rel='noopener noreferrer'
						  class='relative -top-[3px]'>
					<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 538.388 177.7' class='h-4 w-auto'
						 fill='#fff'><title>ICWT</title>
						<path d='M0,175.915V76.692H25.586v99.222Z'></path>
						<path d='M48.792,126.378c0-30.645,23.206-51.322,53.7-51.322,23.95,0,36.892,13.537,43.288,26.479L123.766,112.1c-3.273-7.884-11.752-14.43-21.272-14.43-16.215,0-27.669,12.347-27.669,28.711,0,16.214,11.454,28.71,27.669,28.71,9.52,0,18-6.545,21.272-14.43l22.016,10.413c-6.4,12.645-19.338,26.628-43.288,26.628C72,177.7,48.792,156.874,48.792,126.378Z'></path>
						<path d='M241.73,175.915l-15.024-62.181-15.024,62.181H184.607L156.194,76.692H184.9l15.024,66.2,16.958-66.2h19.636l16.958,66.2,14.876-66.2h28.859L268.8,175.915Z'></path>
						<path d='M337.829,175.915V99.006H310.01V76.692h81.073V99.006H363.415v76.908Z'></path>
						<path d='M442.442,56.082h16.4l-14.773-27.7L459.687,0H443.14L427.792,28.4Z'></path>
						<path d='M507.337,56.082h16.4L538.388,28.4,523.048,0H506.493l15.616,28.387Z'></path>
						<path d='M463.535,56.082h17.029L501.422,0H485.433Z'></path>
					</svg>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Hides the admin bar when in device preview mode.
	 */
	public function hide_admin_bar( $show ) {
		// Only hide if we are in the preview wrapper
		if ( isset( $_GET['icwt_responsive_device_preview'] ) ) {
			// Check for our custom nonce before processing
			$nonce = isset( $_GET['irdp_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['irdp_nonce'] ) ) : '';
			if ( $nonce && wp_verify_nonce( $nonce, 'icwt_responsive_device_preview_action' ) ) {
				return false;
			}
		}

		// We don't hide it for the iframe anymore, so it's available in desktop mode.
		// JS will handle hiding it for mobile/tablet views inside the iframe via add_iframe_custom_styles.
		return $show;
	}

	/**
	 * Injects a style tag and base target into the iframe.
	 */
	public function add_iframe_custom_styles() {
		if ( ! current_user_can( 'edit_posts' ) || ! isset( $_GET['is_icwt_responsive_device_iframe'] ) ) {
			return;
		}
		// Verify nonce
		$nonce = isset( $_GET['irdp_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['irdp_nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'icwt_responsive_device_preview_action' ) ) {
			return;
		}
		echo '<base target="_parent">';
	}

	/**
	 * Adds icwt_responsive_device_preview=1 to the standard preview link.
	 */
	public function modify_preview_link( $link, $post ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return $link;
		}

		$is_active = get_user_meta( get_current_user_id(), 'irdp_active', true ) === '1';

		if ( ! $is_active ) {
			return $link;
		}

		// Don't add if we are already in the device preview or in the iframe
		if ( isset( $_GET['icwt_responsive_device_preview'] ) ) {
			$nonce = isset( $_GET['irdp_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['irdp_nonce'] ) ) : '';
			if ( $nonce && wp_verify_nonce( $nonce, 'icwt_responsive_device_preview_action' ) ) {
				return $link;
			}
		}
		if ( isset( $_GET['is_icwt_responsive_device_iframe'] ) ) {
			$nonce = isset( $_GET['irdp_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['irdp_nonce'] ) ) : '';
			if ( $nonce && wp_verify_nonce( $nonce, 'icwt_responsive_device_preview_action' ) ) {
				return $link;
			}
		}

		return add_query_arg(
			array(
				'icwt_responsive_device_preview' => 1,
				'irdp_nonce'           => wp_create_nonce( 'icwt_responsive_device_preview_action' ),
			),
			$link
		);
	}

	/**
	 * Handles the device preview page rendering.
	 */
	public function handle_preview_request() {
		if ( ! isset( $_GET['icwt_responsive_device_preview'] ) ) {
			return;
		}

		// Verify nonce
		$nonce = isset( $_GET['irdp_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['irdp_nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'icwt_responsive_device_preview_action' ) ) {
			return;
		}

		// Check permissions if it's a specific post preview
		$p_id       = isset( $_GET['p'] ) ? intval( $_GET['p'] ) : 0;
		$page_id_in = isset( $_GET['page_id'] ) ? intval( $_GET['page_id'] ) : 0;

		$post_id = 0;
		if ( $p_id ) {
			$post_id = intval( $p_id );
		} elseif ( $page_id_in ) {
			$post_id = intval( $page_id_in );
		}

		if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You do not have permission to preview this post.', 'icwt-responsive-device-preview' ) );
		} elseif ( ! $post_id && ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to use the responsive preview.', 'icwt-responsive-device-preview' ) );
		}

		// The iframe link should be the current URL but with is_icwt_responsive_device_iframe=1, our nonce and WITHOUT icwt_responsive_device_preview
		$iframe_link = add_query_arg(
			array(
				'is_icwt_responsive_device_iframe' => 1,
				'irdp_nonce'             => $nonce,
			),
			remove_query_arg( array( 'icwt_responsive_device_preview', 'irdp_nonce' ) )
		);

		$this->render_preview_page( $iframe_link );
		exit;
	}

	public function stop_template_loader_on_preview( $template ) {
		if ( isset( $_GET['icwt_responsive_device_preview'] ) ) {
			$nonce = isset( $_GET['irdp_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['irdp_nonce'] ) ) : '';
			if ( $nonce && wp_verify_nonce( $nonce, 'icwt_responsive_device_preview_action' ) ) {
				// Check nonce and permissions here too if needed, but handle_preview_request should have handled it if it's our request
				return false; 
			}
		}
		return $template;
	}

	private function render_preview_page( $preview_link ) {
		$tablet_width  = get_option( 'irdp_tablet_width', 768 );
		$tablet_height = get_option( 'irdp_tablet_height', 1024 );
		$mobile_width  = get_option( 'irdp_mobile_width', 375 );
		$mobile_height = get_option( 'irdp_mobile_height', 667 );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title>
				<?php
				/* translators: %s: Site title */
				printf( esc_html__( 'Preview - %s', 'icwt-responsive-device-preview' ), esc_html( get_bloginfo( 'name' ) ) );
				?>
			</title>
			<?php 
			// Enqueue dashicons and plugin styles manually since we are in template_redirect
			wp_enqueue_style( 'dashicons' );
			wp_enqueue_style( 'icwt-responsive-device-preview', plugins_url( 'assets/css/preview.css', __FILE__ ), array( 'dashicons' ), ICWT_RESPONSIVE_DEVICE_PREVIEW_VERSION );
			wp_print_styles( array( 'icwt-responsive-device-preview' ) );
			?>
			<style>
				.view-tablet #preview-frame {
					width: <?php echo intval( $tablet_width ); ?>px;
					height: <?php echo intval( $tablet_height ); ?>px;
				}
				.view-mobile #preview-frame {
					width: <?php echo intval( $mobile_width ); ?>px;
					height: <?php echo intval( $mobile_height ); ?>px;
				}
			</style>
		</head>
		<body class="view-desktop">
			<div class="device-wrapper">
				<iframe id="preview-frame" src="<?php echo esc_url( $preview_link ); ?>"></iframe>
			</div>

			<?php 
			// Check if we already rendered controls via wp_footer hook 
			// Actually, render_preview_page is called during template_redirect, 
			// and we exit; right after. So wp_footer won't be called for the wrapper page itself 
			// because we are providing our own HTML and not calling wp_footer().
			$this->render_controls(); 
			?>

			<?php
			wp_enqueue_script( 'icwt-responsive-device-preview', plugins_url( 'assets/js/preview.js', __FILE__ ), array(), ICWT_RESPONSIVE_DEVICE_PREVIEW_VERSION, true );
			wp_localize_script( 'icwt-responsive-device-preview', 'irdp_data', array(
				'nonce' => wp_create_nonce( 'icwt_responsive_device_preview_action' ),
			) );
			wp_print_scripts( array( 'icwt-responsive-device-preview' ) );
			?>
		</body>
		</html>
		<?php
	}
}

new ICWT_Responsive_Device_Preview_Plugin();
