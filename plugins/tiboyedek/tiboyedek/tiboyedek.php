<?php
/**
 * Plugin Name:       TiboYedek – Backup, Migration & Restore
 * Description:       Back up and move your whole WordPress site with one file: database, media, themes and plugins. Step-by-step export that works on shared hosting, chunked import for large files, serialization-safe address replacement, protected backup storage and scheduled backups.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            WebTibo
 * Author URI:        https://webtibo.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tiboyedek
 * Domain Path:       /languages
 *
 * @package TiboYedek
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TIBOYEDEK_VERSION', '1.0.0' );
define( 'TIBOYEDEK_FILE', __FILE__ );
define( 'TIBOYEDEK_DIR', __DIR__ );
define( 'TIBOYEDEK_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'helpers', 'archive', 'replace', 'database', 'files', 'jobs', 'schedule' ) as $tiboyedek_f ) {
	require_once TIBOYEDEK_DIR . '/inc/' . $tiboyedek_f . '.php';
}
if ( is_admin() ) {
	require_once TIBOYEDEK_DIR . '/inc/admin.php';
}

// Pro eklentisi ve temalar için: TiboYedek API'si hazır.
add_action(
	'plugins_loaded',
	function () {
		do_action( 'tiboyedek_loaded' );
	},
	5
);

register_activation_hook(
	__FILE__,
	function () {
		tiboyedek_dir();
		set_transient( 'tiboyedek_welcome', 1, 60 );
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'tiboyedek_scheduled' );
		wp_clear_scheduled_hook( 'tiboyedek_cron_continue' );
	}
);

add_action(
	'admin_init',
	function () {
		if ( get_transient( 'tiboyedek_welcome' ) && current_user_can( tiboyedek_cap() ) && ! wp_doing_ajax() && ! isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			delete_transient( 'tiboyedek_welcome' );
			wp_safe_redirect( admin_url( 'admin.php?page=tiboyedek' ) );
			exit;
		}
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=tiboyedek' ) ) . '">' . esc_html__( 'Get started', 'tiboyedek' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=tiboyedek&tab=schedule' ) ) . '">' . esc_html__( 'Settings', 'tiboyedek' ) . '</a>'
		);
		if ( ! tiboyedek_is_pro() ) {
			$links[] = '<a href="' . esc_url( tiboyedek_pro_url( 'plugins-list' ) ) . '" target="_blank" rel="noopener" style="color:#1d7a46;font-weight:600">' . esc_html__( 'Upgrade to Pro', 'tiboyedek' ) . '</a>';
		}
		return $links;
	}
);

add_filter(
	'plugin_row_meta',
	function ( $meta, $file ) {
		if ( plugin_basename( __FILE__ ) !== $file ) {
			return $meta;
		}
		$meta[] = '<a href="https://webtibo.com/docs/tiboyedek/" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'tiboyedek' ) . '</a>';
		$meta[] = '<a href="https://wordpress.org/support/plugin/tiboyedek/" target="_blank" rel="noopener">' . esc_html__( 'Support', 'tiboyedek' ) . '</a>';
		$meta[] = '<a href="https://wordpress.org/support/plugin/tiboyedek/reviews/#new-post" target="_blank" rel="noopener">' . esc_html__( 'Rate the plugin', 'tiboyedek' ) . '</a>';
		if ( ! tiboyedek_is_pro() ) {
			$meta[] = '<a href="' . esc_url( tiboyedek_pro_url( 'plugin-row' ) ) . '" target="_blank" rel="noopener" style="color:#1d7a46;font-weight:600">' . esc_html__( 'Upgrade to Pro', 'tiboyedek' ) . '</a>';
		}
		return $meta;
	},
	10,
	2
);
