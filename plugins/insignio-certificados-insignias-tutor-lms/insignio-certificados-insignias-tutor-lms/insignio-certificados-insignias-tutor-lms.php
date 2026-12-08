<?php
/**
 * Plugin Name:       Insignio – Certificados e Insignias para Tutor LMS
 * Description:       Course certificates that use your site's logo and colors, LinkedIn "Add to profile" button and course badges for Tutor LMS.
 * Version:           1.0.2
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  tutor
 * Author:            Karla Oviedo
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       insignio-certificados-insignias-tutor-lms
 */

defined( 'ABSPATH' ) || exit;

define( 'CINSIG_VERSION', '1.0.2' );
define( 'CINSIG_FILE', __FILE__ );
define( 'CINSIG_DIR', plugin_dir_path( __FILE__ ) );
define( 'CINSIG_URL', plugin_dir_url( __FILE__ ) );
define( 'CINSIG_PRO_URL', '' );

require_once CINSIG_DIR . 'includes/class-cinsig-data.php';
require_once CINSIG_DIR . 'includes/class-cinsig-brand.php';
require_once CINSIG_DIR . 'includes/class-cinsig-templates.php';
require_once CINSIG_DIR . 'includes/class-cinsig-admin.php';
require_once CINSIG_DIR . 'includes/class-cinsig-frontend.php';
require_once CINSIG_DIR . 'includes/class-cinsig-presets.php';
require_once CINSIG_DIR . 'includes/class-cinsig-linkedin.php';
require_once CINSIG_DIR . 'includes/class-cinsig-badges.php';

/**
 * Arranque. Se engancha tarde para que Tutor LMS ya esté cargado.
 */
function cinsig_boot() {
	CINSIG_Templates::init();
	CINSIG_Admin::init();
	CINSIG_Frontend::init();
	CINSIG_Presets::init();
	CINSIG_Badges::init();

	// Al actualizar el plugin reemplazando archivos no se ejecuta la activación:
	// regeneramos las URLs del panel (nueva pestaña "Insignias") una sola vez.
	if ( get_option( 'cinsig_version' ) !== CINSIG_VERSION ) {
		update_option( 'cinsig_version', CINSIG_VERSION );
		update_option( 'cinsig_flush_rewrite', 1 );
	}

	if ( ! function_exists( 'tutor_utils' ) ) {
		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Insignio:', 'insignio-certificados-insignias-tutor-lms' ) . '</strong> ' . esc_html__( 'requires Tutor LMS to be active.', 'insignio-certificados-insignias-tutor-lms' ) . '</p></div>';
			}
		);
	}
}
add_action( 'plugins_loaded', 'cinsig_boot', 20 );

/**
 * La entrada del menú del panel del alumno debe existir también al regenerar
 * reglas de reescritura durante la activación.
 */
add_filter( 'tutor_dashboard/nav_items', array( 'CINSIG_Frontend', 'add_dashboard_nav' ) );
add_filter( 'tutor_dashboard/nav_items', array( 'CINSIG_Badges', 'add_dashboard_nav' ), 11 );

register_activation_hook(
	__FILE__,
	function () {
		update_option( 'cinsig_flush_rewrite', 1 );
		update_option( 'cinsig_install_presets', 1 );
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		flush_rewrite_rules();
	}
);

add_action(
	'init',
	function () {
		if ( get_option( 'cinsig_flush_rewrite' ) ) {
			delete_option( 'cinsig_flush_rewrite' );
			flush_rewrite_rules();
		}
	},
	99
);
