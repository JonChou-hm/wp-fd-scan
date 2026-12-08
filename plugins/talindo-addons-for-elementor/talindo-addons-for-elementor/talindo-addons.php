<?php
/**
 * Plugin Name:       Talindo Addons for Elementor
 * Plugin URI:        https://xtra-addons.com
 * Description:       Free Elementor addons: 42 widgets, 5 extensions and Xtra Library — 47 ready-made sections and 10 full-page designs, with motion on every widget.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  elementor
 * Author:            Digi Talindo
 * Author URI:        https://dgtalindo.id
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       talindo-addons-for-elementor
 * Domain Path:       /languages
 * Elementor tested up to: 4.4
 * Elementor Pro tested up to: 4.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'XTRA_VERSION', '1.0.0' );
define( 'XTRA_MIN_ELEMENTOR', '3.18.0' );
define( 'XTRA_FILE', __FILE__ );
define( 'XTRA_PATH', plugin_dir_path( __FILE__ ) );
define( 'XTRA_URL', plugin_dir_url( __FILE__ ) );
define( 'XTRA_ASSETS', XTRA_URL . 'assets/' );
define( 'XTRA_INC', XTRA_PATH . 'includes/' );
define( 'XTRA_WIDGETS', XTRA_PATH . 'widgets/' );
define( 'XTRA_WP_VERSION', get_bloginfo( 'version' ) );

/**
 * Bootstrap the plugin after Elementor is loaded.
 */
function xtra_init() {
	if ( ! did_action( 'elementor/loaded' ) ) {
		add_action( 'admin_notices', 'xtra_elementor_missing_notice' );
		return;
	}

	if ( defined( 'ELEMENTOR_VERSION' ) && version_compare( ELEMENTOR_VERSION, XTRA_MIN_ELEMENTOR, '<' ) ) {
		add_action( 'admin_notices', 'xtra_elementor_outdated_notice' );
		return;
	}

	require_once XTRA_INC . 'Plugin.php';
	\Xtra\Addons\Plugin::instance();
}
add_action( 'plugins_loaded', 'xtra_init', 10 );

/**
 * Admin notice when Elementor is not active.
 */
function xtra_elementor_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	?>
	<div class="notice notice-error">
		<p>
			<?php
			printf(
				/* translators: %s: Elementor plugin link */
				esc_html__( 'Talindo Addons for Elementor requires %s to be installed and activated.', 'talindo-addons-for-elementor' ),
				'<strong>' . esc_html__( 'Elementor', 'talindo-addons-for-elementor' ) . '</strong>'
			);
			?>
		</p>
	</div>
	<?php
}

/**
 * Admin notice when the installed Elementor is older than the minimum supported version.
 */
function xtra_elementor_outdated_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	?>
	<div class="notice notice-error">
		<p>
			<?php
			printf(
				/* translators: %s: minimum Elementor version number */
				esc_html__( 'Talindo Addons for Elementor requires Elementor %s or later. Please update Elementor.', 'talindo-addons-for-elementor' ),
				esc_html( XTRA_MIN_ELEMENTOR )
			);
			?>
		</p>
	</div>
	<?php
}

/**
 * Activation hook — set default options and flush rewrite rules.
 */
function xtra_activate() {
	if ( ! get_option( 'xtra_settings' ) ) {
		add_option( 'xtra_settings', array() );
	}
	flush_rewrite_rules();
}
register_activation_hook( XTRA_FILE, 'xtra_activate' );

/**
 * Deactivation hook — flush rewrite rules.
 */
function xtra_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( XTRA_FILE, 'xtra_deactivate' );
