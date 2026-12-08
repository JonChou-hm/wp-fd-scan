<?php
/**
 * Bootstrap: loads the classes and wires the hooks.
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * The plugin.
 */
final class RecapKit_Plugin {

	/** Parent slug of the plugin's admin pages (the Reports menu). */
	const MENU = 'edit.php?post_type=recapkit_report';

	/** Starts the plugin. */
	public static function init() {
		$classes = array( 'post-types', 'blocks', 'templates', 'settings', 'render', 'pdf', 'reports', 'review' );
		if ( is_admin() ) {
			$classes = array_merge( $classes, array( 'builder', 'transfer' ) );
		}
		foreach ( $classes as $class ) {
			require_once RECAPKIT_PATH . 'includes/class-recapkit-' . $class . '.php';
		}

		RecapKit_Post_Types::init();
		RecapKit_Settings::init();
		RecapKit_Reports::init();
		RecapKit_Review::init();
		if ( is_admin() ) {
			RecapKit_Builder::init();
			RecapKit_Transfer::init();
			add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( RECAPKIT_FILE ), array( __CLASS__, 'action_links' ) );
		}
	}

	/** On activation: register the post types so their screens work at once. */
	public static function activate() {
		require_once RECAPKIT_PATH . 'includes/class-recapkit-post-types.php';
		RecapKit_Post_Types::register();
		if ( false === get_option( 'recapkit_settings' ) ) {
			add_option( 'recapkit_settings', array(), '', false );
		}
	}

	/** Reports › Add report, Templates, Settings. */
	public static function menu() {
		add_submenu_page( self::MENU, __( 'Add report', 'recapkit' ), __( 'Add report', 'recapkit' ), 'edit_posts', 'recapkit-add', array( 'RecapKit_Reports', 'chooser_page' ), 1 );
		add_submenu_page( self::MENU, __( 'Templates', 'recapkit' ), __( 'Templates', 'recapkit' ), 'manage_options', 'recapkit-templates', array( 'RecapKit_Builder', 'page' ), 2 );
		add_submenu_page( self::MENU, __( 'Report settings', 'recapkit' ), __( 'Settings', 'recapkit' ), 'manage_options', 'recapkit-settings', array( 'RecapKit_Settings', 'page' ), 3 );
		remove_submenu_page( self::MENU, 'post-new.php?post_type=recapkit_report' ); // "Add report" opens the template chooser instead
	}

	/** "Settings" and "Templates" links on the Plugins screen. */
	public static function action_links( $links ) {
		if ( current_user_can( 'manage_options' ) ) {
			array_unshift(
				$links,
				'<a href="' . esc_url( self::url( 'recapkit-templates' ) ) . '">' . esc_html__( 'Templates', 'recapkit' ) . '</a>',
				'<a href="' . esc_url( self::url( 'recapkit-settings' ) ) . '">' . esc_html__( 'Settings', 'recapkit' ) . '</a>'
			);
		}
		return $links;
	}

	/** URL of one of the plugin's pages. */
	public static function url( $page, array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'post_type' => 'recapkit_report',
					'page'      => $page,
				),
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	/** Version string for an asset: the plugin version plus the file's time, so a changed file is never served from cache. */
	public static function ver( $file ) {
		$time = @filemtime( RECAPKIT_PATH . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file just gets the plugin version
		return RECAPKIT_VERSION . ( $time ? '.' . $time : '' );
	}

	/** Is this one of the plugin's screens? */
	public static function is_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && ( 'recapkit_report' === $screen->post_type || false !== strpos( (string) $screen->id, 'recapkit-' ) );
	}

	/** The admin stylesheet on the plugin's screens; the scripts load where they're used. */
	public static function assets() {
		if ( ! self::is_screen() ) {
			return;
		}
		wp_enqueue_style( 'recapkit-admin', RECAPKIT_URL . 'assets/css/admin.css', array(), self::ver( 'assets/css/admin.css' ) );
		wp_enqueue_script( 'recapkit-admin', RECAPKIT_URL . 'assets/js/admin.js', array(), self::ver( 'assets/js/admin.js' ), true );
	}
}
