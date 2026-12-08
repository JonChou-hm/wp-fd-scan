<?php
/**
 * Plugin Name:       MISAGO SEO Check
 * Description:       Let an AI agent (Claude, Codex and others) check your search rankings and traffic and propose page improvements. It never rewrites your content.
 * Plugin URI:        https://cih-web.com/misago-seo/
 * Version:           1.0.7
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            CIH合同会社
 * Author URI:        https://cih-web.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       misago-seo-check
 */

defined( 'ABSPATH' ) || exit;

// 古い一体版（CIH AIブログエージェント 0.7.x）が有効なままだと、同じ名前のプログラムが二重になる。
// その場合は何もせず、案内だけを出す（一体版を無効にしてから使う）。
if ( defined( 'AIAG_BUNDLED' ) ) {
	// 直販版（MISAGO Pro）に同じ機能が入っている。こちらは何もしない（データは共通なので、そのまま使える）。
	add_action(
		'admin_notices',
		static function () {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( current_user_can( 'activate_plugins' ) && $screen && 'plugins' === $screen->id ) {
				echo '<div class="notice notice-info"><p>' . esc_html__( 'MISAGO SEO Check：直販版の「MISAGO Pro」に同じ機能が入っているので、こちらは使っていません。このプラグインは無効にしてかまいません（データはそのまま使えます）。', 'misago-seo-check' ) . '</p></div>';
			}
		}
	);
	return;
}
if ( defined( 'AIAG_FILE' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'MISAGO SEO Check：古い「CIH AIブログエージェント」（0.7.x）が有効になっています。先に古い方を無効にしてください（データはそのまま使えます）。', 'misago-seo-check' ) . '</p></div>';
			}
		}
	);
	return;
}

define( 'AIAG_VERSION', '1.0.7' );
define( 'AIAG_DB_VERSION', '8' );
define( 'AIAG_FILE', __FILE__ );
define( 'AIAG_DIR', plugin_dir_path( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'CIH\\AiBlogAgent\\';
		if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
			return;
		}
		$rel = substr( $class, strlen( $prefix ) );
		if ( 0 === strncmp( $rel, 'Agent\\', 6 ) ) {
			return; // 直販版（MISAGO Pro）のクラスは、直販版が読む
		}
		$file = AIAG_DIR . 'includes/' . str_replace( '\\', '/', $rel ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'CIH\\AiBlogAgent\\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CIH\\AiBlogAgent\\Activator', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'CIH\\AiBlogAgent\\Plugin', 'boot' ), 5 );
