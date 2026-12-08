<?php
/**
 * Plugin Name:       Menulo Add Page to Menu
 * Plugin URI:        https://wordpress.org/plugins/menulo-add-page-to-menu/
 * Description:       Add a WordPress page to your navigation menu in one click from the Pages list — no trip to Appearance → Menus.
 * Version:           1.1.6
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Simple WP Plugins
 * Author URI:        https://simplewpplugins.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       menulo-add-page-to-menu
 * Domain Path:       /languages
 *
 * @package MenuloAddPageToMenu
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MENULO_VERSION', '1.1.6' );
define( 'MENULO_FILE', __FILE__ );
define( 'MENULO_DIR', plugin_dir_path( __FILE__ ) );
define( 'MENULO_URL', plugin_dir_url( __FILE__ ) );
define( 'MENULO_WEBSITE', 'https://simplewpplugins.com/' );
define( 'MENULO_SUPPORT_EMAIL', 'support@simplewpplugins.com' );

/** @deprecated Use MENULO_* constants */
define( 'SAPTM_VERSION', MENULO_VERSION );
define( 'SAPTM_FILE', MENULO_FILE );
define( 'SAPTM_DIR', MENULO_DIR );
define( 'SAPTM_URL', MENULO_URL );
define( 'SAPTM_WEBSITE', MENULO_WEBSITE );
define( 'SAPTM_SUPPORT_EMAIL', MENULO_SUPPORT_EMAIL );

/**
 * Support mailto URL with optional subject line.
 *
 * @param string $subject Email subject.
 * @return string
 */
function saptm_get_support_mailto_url( string $subject = '' ): string {
	$url = 'mailto:' . SAPTM_SUPPORT_EMAIL;

	if ( '' !== $subject ) {
		$url = add_query_arg( 'subject', rawurlencode( $subject ), $url );
	}

	return $url;
}

require_once SAPTM_DIR . 'includes/class-saptm-menu-helper.php';
require_once SAPTM_DIR . 'includes/class-saptm-no-menu-notice.php';
require_once SAPTM_DIR . 'includes/class-saptm-add-to-menu.php';
require_once SAPTM_DIR . 'includes/class-saptm-assets.php';
require_once SAPTM_DIR . 'includes/class-saptm-editor.php';

/**
 * Load plugin translations.
 *
 * @return void
 */
function saptm_load_textdomain(): void {
	load_plugin_textdomain(
		'menulo-add-page-to-menu',
		false,
		dirname( plugin_basename( __FILE__ ) ) . '/languages'
	);
}
add_action( 'plugins_loaded', 'saptm_load_textdomain', 0 );

/**
 * Bootstrap plugin features.
 *
 * @return void
 */
function saptm_bootstrap_plugin(): void {
	if ( defined( 'MENULO_PRO_VERSION' ) || defined( 'SAPTM_PRO_VERSION' ) ) {
		return;
	}

	( new SAPTM_Add_To_Menu() )->init();
	( new SAPTM_Assets() )->init();
	( new SAPTM_No_Menu_Notice() )->init();
	( new SAPTM_Editor() )->init();
}
add_action( 'plugins_loaded', 'saptm_bootstrap_plugin' );

/**
 * Plugin action links.
 *
 * @param array<string> $links Plugin action links.
 * @return array<string>
 */
function saptm_plugin_action_links( array $links ): array {
	$links[] = sprintf(
		'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
		esc_url( SAPTM_WEBSITE ),
		esc_html__( 'More from Simple WP Plugins', 'menulo-add-page-to-menu' )
	);

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'saptm_plugin_action_links' );

/**
 * Plugin row meta links.
 *
 * @param array<string> $links Plugin row meta links.
 * @param string        $file  Plugin file.
 * @return array<string>
 */
function saptm_plugin_row_meta( array $links, string $file ): array {
	if ( plugin_basename( __FILE__ ) !== $file ) {
		return $links;
	}

	$links[] = sprintf(
		'<a href="%1$s">%2$s</a>',
		esc_url( saptm_get_support_mailto_url() ),
		esc_html__( 'Support', 'menulo-add-page-to-menu' )
	);

	return $links;
}
add_filter( 'plugin_row_meta', 'saptm_plugin_row_meta', 10, 2 );
