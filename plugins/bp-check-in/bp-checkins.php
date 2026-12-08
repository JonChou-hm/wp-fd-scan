<?php
/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              https://wbcomdesigns.com/
 * @since             1.0.0
 * @package           Bp_Checkins
 *
 * @wordpress-plugin
 * Plugin Name:       Wbcom Designs - BuddyPress Check-ins
 * Plugin URI:        https://wbcomdesigns.com/downloads/buddypress-checkins/
 * Description:       BuddyPress Check-ins allows members to share their location when posting activities using the Google Places API. Requires a Google Maps API key with billing enabled.
 * Version:           2.5.2
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author:            Wbcom Designs
 * Author URI:        https://wbcomdesigns.com/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       bp-check-in
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Define Plugin Constants.
if ( ! defined( 'BPCHK_PLUGIN_VERSION' ) ) {
	define( 'BPCHK_PLUGIN_VERSION', '2.5.2' );
}
if ( ! defined( 'BPCHK_PLUGIN_PATH' ) ) {
	define( 'BPCHK_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'BPCHK_PLUGIN_URL' ) ) {
	define( 'BPCHK_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'BP_CHECKINS_PLUGIN_BASENAME' ) ) {
	define( 'BP_CHECKINS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}
if ( ! defined( 'BPCHK_TEXT_DOMAIN' ) ) {
	define( 'BPCHK_TEXT_DOMAIN', 'bp-check-in' );
}

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-bp-checkins-activator.php
 */
function bpchk_activate_bp_checkins() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-bp-checkins-activator.php';
	Bpchk_Checkins_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-bp-checkins-deactivator.php
 */
function bpchk_deactivate_bp_checkins() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-bp-checkins-deactivator.php';
	Bpchk_Checkins_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'bpchk_activate_bp_checkins' );
register_deactivation_hook( __FILE__, 'bpchk_deactivate_bp_checkins' );

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require plugin_dir_path( __FILE__ ) . 'includes/class-bp-checkins.php';


/**
 * The core plugin functions that are used to define internationalization,
 */
require BPCHK_PLUGIN_PATH . 'includes/bp-checkins-functions.php';

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function bpchk_run_bp_checkins() {
	$plugin = new Bpchk_Checkins();
	$plugin->run();
}

/**
 * Check plugin requirement on plugins loaded
 * this plugin requires BuddyPress to be installed and active
 */
add_action( 'bp_loaded', 'bpchk_plugin_init' );

/**
 * Check plugin requirement on plugins loaded,this plugin requires BuddyPress to be installed and active.
 *
 * @since    1.0.0
 */
function bpchk_plugin_init() {
	if ( bpchk_checkins_check_config() ) {
		bpchk_run_bp_checkins();
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'bpchk_plugin_links' );
	}
}

/**
 * Check plugin configuration requirements.
 *
 * @since 1.0.0
 * @return bool Whether the configuration is valid.
 */
function bpchk_checkins_check_config() {
	global $bp;

	$config = array(
		'blog_status'    => false,
		'network_active' => false,
		'network_status' => true,
	);
	if ( get_current_blog_id() === bp_get_root_blog_id() ) {
		$config['blog_status'] = true;
	}

	$network_plugins = get_site_option( 'active_sitewide_plugins', array() );

	// No Network plugins.
	if ( empty( $network_plugins ) ) {

		// Looking for BuddyPress and bp-activity plugin.
		$check[] = $bp->basename;
	}
	$check[] = BP_CHECKINS_PLUGIN_BASENAME;

	// Are they active on the network?
	$network_active = array_diff( $check, array_keys( $network_plugins ) );

	// If result is 1, your plugin is network activated
	// and not BuddyPress or vice & versa. Config is not ok.
	if ( 1 === count( $network_active ) ) {
		$config['network_status'] = false;
	}

	// We need to know if the plugin is network activated to choose the right
	// notice ( admin or network_admin ) to display the warning message.
	$config['network_active'] = isset( $network_plugins[ BP_CHECKINS_PLUGIN_BASENAME ] );

	// if BuddyPress config is different than bp-activity plugin.
	if ( ! $config['blog_status'] || ! $config['network_status'] ) {

		$warnings = array();
		if ( ! bp_core_do_network_admin() && ! $config['blog_status'] ) {
			add_action( 'admin_notices', 'bpchk_same_blog' );
			/* translators: %s: plugin name. */
			$warnings[] = sprintf( __( '%s requires to be activated on the blog where BuddyPress is activated.', 'bp-check-in' ), 'BuddyPress Check-ins' );
		}

		if ( bp_core_do_network_admin() && ! $config['network_status'] ) {
			add_action( 'admin_notices', 'bpchk_same_network_config' );
			/* translators: %s: plugin name. */
			$warnings[] = sprintf( __( '%s and BuddyPress need to share the same network configuration.', 'bp-check-in' ), 'BuddyPress Check-ins' );
		}
		$bp_active_components = bp_get_option( 'bp-active-components' );
		if ( ! array_key_exists( 'activity', $bp_active_components ) ) {
			add_action( $config['network_active'] ? 'network_admin_notices' : 'admin_notices', 'bpchk_plugin_require_activity_component_admin_notice' );
			$warnings[] = __( 'Activity component required.', 'bp-check-in' );
		}
		if ( ! empty( $warnings ) ) :
			return false;
		endif;
	}
	return true;
}
/**
 * Display admin notice for same blog requirement.
 *
 * @since 1.0.0
 */
function bpchk_same_blog() {
	echo '<div class="error"><p>'
	. esc_html( /* translators: %s: plugin name. */ sprintf( __( '%s requires to be activated on the blog where BuddyPress is activated.', 'bp-check-in' ), 'BuddyPress Check-ins' ) )
	. '</p></div>';
}

/**
 * Display admin notice for same network configuration requirement.
 *
 * @since 1.0.0
 */
function bpchk_same_network_config() {
	echo '<div class="error"><p>'
	. esc_html( /* translators: %s: plugin name. */ sprintf( __( '%s and BuddyPress need to share the same network configuration.', 'bp-check-in' ), 'BuddyPress Check-ins' ) )
	. '</p></div>';
}

/**
 * Function to through notice when buddypress activity component is not activated.
 *
 * @since    1.0.0
 */
function bpchk_plugin_require_activity_component_admin_notice() {
	$bpchk_plugin = 'BuddyPress Checkin';
	$bp_component = 'BuddyPress\'s Activity Component';

	echo '<div class="error"><p>'
	/* translators: 1: Name of the plugin 2: Name of the dependent plugin */
	. sprintf( esc_html__( '%1$s is ineffective now as it requires %2$s to be active.', 'bp-check-in' ), '<strong>' . esc_attr( $bpchk_plugin ) . '</strong>', '<strong>' . esc_attr( $bp_component ) . '</strong>' )
	. '</p></div>';
}

/**
 * Function to set plugin actions links.
 *
 * @param    array $links    Plugin settings link array.
 * @since    1.0.0
 */
function bpchk_plugin_links( $links ) {
	$bpchk_links = array(
		'<a href="' . admin_url( 'admin.php?page=bp-check-in' ) . '">' . __( 'Settings', 'bp-check-in' ) . '</a>',
		'<a href="https://wbcomdesigns.com/contact/" target="_blank">' . __( 'Support', 'bp-check-in' ) . '</a>',
	);
	return array_merge( $links, $bpchk_links );
}

/**
 *  Check if buddypress activate.
 */
function bpchk_requires_buddypress() {
	if ( ! class_exists( 'Buddypress' ) || class_exists( 'Bp_Checkins_Pro' ) ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
		add_action( 'admin_notices', 'bpchk_required_plugin_admin_notice' );
	}
}

add_action( 'admin_init', 'bpchk_requires_buddypress' );
/**
 * Throw an Alert to tell the Admin why it didn't activate.
 *
 * @author wbcomdesigns
 * @since  1.1.0
 */
function bpchk_required_plugin_admin_notice() {
	$bpquotes_plugin = esc_html( 'BuddyPress Check-ins' ); // Product name: not translated.
	if ( class_exists( 'Bp_Checkins_Pro' ) ) {

		$checkin_pro_plugin = esc_html( 'BuddyPress Check-ins Pro' );
		echo '<div class="error"><p>';

		printf(
			/* translators: 1: Name of the plugin 2: Name of the dependent plugin */
			esc_html__( 'Deactivate %1$s to use %2$s plugin.', 'bp-check-in' ),
			'<strong>' . esc_html( $checkin_pro_plugin ) . '</strong>',
			'<strong>' . esc_html( $bpquotes_plugin ) . '</strong>'
		);
		echo '</p></div>';
	} else {
		$bp_plugin = esc_html( 'BuddyPress or BuddyBoss' );
		echo '<div class="error"><p>';

		printf(
			/* translators: 1: Name of the plugin 2: Name of the dependent plugin */
			esc_html__( '%1$s is currently ineffective because it requires the %2$s plugin to be installed and active.', 'bp-check-in' ),
			'<strong>' . esc_html( $bpquotes_plugin ) . '</strong>',
			'<strong>' . esc_html( $bp_plugin ) . '</strong>'
		);
		echo '</p></div>';
	}
}



add_action( 'activated_plugin', 'bpchk_activation_redirect_settings' );
/**
 * Redirect to plugin settings page after activation.
 *
 * @since 1.0.0
 * @param string $plugin The activated plugin basename.
 */
function bpchk_activation_redirect_settings( $plugin ) {

	$is_buddypress_active = class_exists( 'BuddyPress' );
	$requested_action     = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : '';
	$requested_plugin     = isset( $_REQUEST['plugin'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['plugin'] ) ) : '';
	$nonce_action         = 'activate-plugin_' . $requested_plugin;
	if ( ! isset( $_REQUEST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ), $nonce_action ) ) {
		return;
	}
	if ( $is_buddypress_active && ! class_exists( 'Bp_Checkins_Pro' ) ) {
		if ( $plugin === plugin_basename( __FILE__ ) && $requested_action === 'activate'  && $requested_plugin === plugin_basename( __FILE__ ) ) { //phpcs:ignore
			wp_safe_redirect( admin_url( 'admin.php?page=bp-check-in' ) );
			exit;
		}
	}
	// This condition will run only when WordPress is activating a plugin via AJAX.
	if ( $plugin === $requested_plugin && $is_buddypress_active ) {
		if ( 'activate-plugin' === $requested_action ) {
			set_transient( '_bpchk_is_new_install', true, 30 );
		}
	}
}

/**
 * This function will delete transient and redirect to the plugin's settings.
 *
 * @return void
 */
function bpchk_do_activation_redirect() {
	if ( get_transient( '_bpchk_is_new_install' ) ) {
		delete_transient( '_bpchk_is_new_install' );
		wp_safe_redirect( admin_url( 'admin.php?page=bp-check-in' ) );
		exit;
	}
}
add_action( 'admin_init', 'bpchk_do_activation_redirect' );


/**
 * Tell site owners that check-in posting needs the Activity component.
 *
 * The plugin stays active without it (the profile Location field does not need Activity); only posting a check-in
 * and the Check-ins tab do.
 *
 * @since 2.5.2
 */
function bpchk_activity_off_notice() {
	if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'bp_is_active' ) || bp_is_active( 'activity' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-warning"><p>%s</p></div>',
		esc_html__( 'Check-in posting needs the BuddyPress Activity component.', 'bp-check-in' )
	);
}
add_action( 'admin_notices', 'bpchk_activity_off_notice' );
