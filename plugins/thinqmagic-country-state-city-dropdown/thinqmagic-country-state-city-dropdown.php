<?php
/**
 * Plugin Name: Thinqmagic Country State City Dropdown for WPForms
 * Plugin URI:  https://thinqmagictech.com/product/wpforms-country-state-city-dropdown/
 * Description: Adds a dynamic "Country State City" cascading dropdown field to WPForms.
 * Version:     1.1.0
 * Author:      Thinqmagic Techsoft
 * Author URI:  https://thinqmagictech.com
 * Text Domain: thinqmagic-country-state-city-dropdown
 * Domain Path: /languages
 * Requires at least: 5.5
 * Requires PHP: 7.2
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main Plugin Class
 */
class WPForms_Smart_Location {

	/**
	 * Instance of this class.
	 *
	 * @var object
	 */
	private static $instance;

	/**
	 * Main instance.
	 *
	 * @return object
	 */
	public static function get_instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
			self::$instance->init();
		}
		return self::$instance;
	}

	/**
	 * Initialize plugin.
	 */
	private function init() {
		// Wait for WPForms to load.
		add_action( 'wpforms_loaded', array( $this, 'load_files' ), 10 );

		// Plugin action links on plugins page.
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'plugin_action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'plugin_row_meta' ), 10, 2 );

		// Admin Pro Promotion Notice on Dashboard and WPForms Overview.
		add_action( 'admin_notices', array( $this, 'render_pro_admin_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_notice_scripts' ) );
		add_action( 'wp_ajax_wpforms_cscd_dismiss_pro_notice', array( $this, 'ajax_dismiss_pro_notice' ) );
	}

	/**
	 * Add Upgrade to Pro link on Plugins list page.
	 *
	 * @param array $links Plugin action links.
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		$pro_link = sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer" style="color: #ff6a00; font-weight: 700;">%s</a>',
			esc_url( 'https://thinqmagictech.com/product/wpforms-country-state-city-dropdown-pro/' ),
			esc_html__( '★ Upgrade to Pro', 'thinqmagic-country-state-city-dropdown' )
		);
		array_unshift( $links, $pro_link );
		return $links;
	}

	/**
	 * Add row meta links.
	 *
	 * @param array  $links Plugin row meta links.
	 * @param string $file  Plugin file name.
	 * @return array
	 */
	public function plugin_row_meta( $links, $file ) {
		if ( plugin_basename( __FILE__ ) === $file ) {
			// Replace "Visit plugin site" with "View details" linking to the product page
			foreach ( $links as $key => $link ) {
				if ( false !== strpos( $link, 'Visit plugin site' ) ) {
					$links[ $key ] = sprintf(
						'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
						esc_url( 'https://thinqmagictech.com/product/wpforms-country-state-city-dropdown/' ),
						esc_html__( 'View details', 'thinqmagic-country-state-city-dropdown' )
					);
				}
			}

			// Add Pro version link
			$links[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer" style="color: #0284c7; font-weight: 600;">%s</a>',
				esc_url( 'https://thinqmagictech.com/product/wpforms-country-state-city-dropdown-pro/' ),
				esc_html__( 'Get Pro Version', 'thinqmagic-country-state-city-dropdown' )
			);
		}
		return $links;
	}

	/**
	 * Enqueue inline script for dismissing the Pro notice.
	 */
	public function enqueue_admin_notice_scripts() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( get_user_meta( get_current_user_id(), 'wpforms_cscd_pro_notice_dismissed', true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$is_dashboard        = ( 'dashboard' === $screen->id );
		$is_wpforms_overview = ( 'wpforms_page_wpforms-overview' === $screen->id || 'wpforms_page_wpforms-overview' === $screen->base );

		if ( ! $is_dashboard && ! $is_wpforms_overview ) {
			return;
		}

		$script = "
		jQuery(document).ready(function($) {
			$(document).on('click', '.wpforms-cscd-pro-notice .notice-dismiss, .wpforms-cscd-dismiss-btn', function(e) {
				e.preventDefault();
				var \$notice = $(this).closest('.wpforms-cscd-pro-notice');
				var nonce   = \$notice.data('nonce');
				\$notice.fadeTo(100, 0, function() {
					$(this).slideUp(100, function() {
						$(this).remove();
					});
				});
				$.post(ajaxurl, {
					action: 'wpforms_cscd_dismiss_pro_notice',
					nonce: nonce
				});
			});
		});";

		wp_add_inline_script( 'jquery', $script );
	}

	/**
	 * Render Pro Promotion Notice on Dashboard and WPForms Overview pages.
	 */
	public function render_pro_admin_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Check if dismissed
		if ( get_user_meta( get_current_user_id(), 'wpforms_cscd_pro_notice_dismissed', true ) ) {
			return;
		}

		// Only show on Dashboard and WPForms Overview screens
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$is_dashboard        = ( 'dashboard' === $screen->id );
		$is_wpforms_overview = ( 'wpforms_page_wpforms-overview' === $screen->id || 'wpforms_page_wpforms-overview' === $screen->base );

		if ( ! $is_dashboard && ! $is_wpforms_overview ) {
			return;
		}

		$pro_url = 'https://thinqmagictech.com/product/wpforms-country-state-city-dropdown-pro/';
		$nonce   = wp_create_nonce( 'wpforms_cscd_dismiss_nonce' );
		?>
		<div class="notice notice-info wpforms-cscd-pro-notice is-dismissible" data-nonce="<?php echo esc_attr( $nonce ); ?>" style="position: relative; border-left-color: #0066cc; background: #ffffff; padding: 16px 20px; margin: 15px 0 20px 0; border-radius: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
			<div style="display: flex; align-items: flex-start; justify-content: space-between;">
				<div style="flex: 1;">
					<h3 style="margin: 0 0 6px 0; font-size: 14px; font-weight: 700; color: #1e293b; display: flex; align-items: center; gap: 8px;">
						<span>🚀</span> <?php esc_html_e( 'Upgrade your forms with WPForms Country State City Dropdown PRO!', 'thinqmagic-country-state-city-dropdown' ); ?>
					</h3>
					<p style="margin: 0 0 12px 0; font-size: 13px; color: #64748b; line-height: 1.5;">
						<?php esc_html_e( 'Unlock GeoIP Country Auto-Detect, Google Places Autocomplete, Country Whitelisting, and Complete Address Block.', 'thinqmagic-country-state-city-dropdown' ); ?>
					</p>
					<div style="display: flex; align-items: center; gap: 14px;">
						<a href="<?php echo esc_url( $pro_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary" style="background: #185a9d; border-color: #185a9d; color: #ffffff; font-weight: 600; padding: 4px 14px; height: auto; font-size: 13px; text-decoration: none; border-radius: 4px;">
							<?php esc_html_e( 'Upgrade to PRO Version →', 'thinqmagic-country-state-city-dropdown' ); ?>
						</a>
						<a href="#" class="wpforms-cscd-dismiss-btn" style="color: #64748b; text-decoration: none; font-size: 13px;">
							<?php esc_html_e( 'Dismiss Notice', 'thinqmagic-country-state-city-dropdown' ); ?>
						</a>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX handler to dismiss Pro notice permanently.
	 */
	public function ajax_dismiss_pro_notice() {
		check_ajax_referer( 'wpforms_cscd_dismiss_nonce', 'nonce' );
		if ( current_user_can( 'manage_options' ) ) {
			update_user_meta( get_current_user_id(), 'wpforms_cscd_pro_notice_dismissed', 1 );
			wp_send_json_success();
		}
		wp_send_json_error();
	}

	/**
	 * Load plugin files and classes.
	 */
	public function load_files() {
		// Include data provider.
		require_once plugin_dir_path( __FILE__ ) . 'includes/class-smart-location-data.php';

		// Include and register the field.
		require_once plugin_dir_path( __FILE__ ) . 'includes/class-smart-location-field.php';
		new WPForms_Smart_Location_Field();
	}
}

// Init plugin.
WPForms_Smart_Location::get_instance();
