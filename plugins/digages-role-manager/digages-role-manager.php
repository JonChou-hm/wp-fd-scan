<?php
/**
 * Plugin Name:       Digages Role Manager
 * Plugin URI:        https://digages.com/role-manager
 * Description:       Advanced WordPress role manager: create custom roles, restrict admin menu pages, control CRUD and plugin-specific actions, and receive email alerts on unauthorized actions.
 * Version:           1.0.4
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Digages
 * Author URI:        https://digages.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       digages-role-manager
 * Domain Path:       /languages
 *
 * @package Digages_Role_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ─────────────────────────────────────────────────────────────────────────────
// Constants
// ─────────────────────────────────────────────────────────────────────────────
define( 'DIGAGES_RM_VERSION', '1.0.4' );
define( 'DIGAGES_RM_FILE',    __FILE__ );
define( 'DIGAGES_RM_DIR',     plugin_dir_path( __FILE__ ) );
define( 'DIGAGES_RM_URL',     plugin_dir_url( __FILE__ ) );
define( 'DIGAGES_RM_SLUG',    'digages-role-manager' );

require_once DIGAGES_RM_DIR . 'includes/plugin-integrations.php';
require_once DIGAGES_RM_DIR . 'includes/about.php';

// ─────────────────────────────────────────────────────────────────────────────
// Activation / Deactivation / Uninstall
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_activate() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	$defaults = array(
		'digages_rm_alert_emails' => '',
		'digages_rm_roles'        => array(),
	);

	foreach ( $defaults as $key => $value ) {
		if ( false === get_option( $key ) ) {
			add_option( $key, $value );
		}
	}

	flush_rewrite_rules();
}
register_activation_hook( DIGAGES_RM_FILE, 'digages_role_manager_activate' );

function digages_role_manager_deactivate() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	flush_rewrite_rules();
}
register_deactivation_hook( DIGAGES_RM_FILE, 'digages_role_manager_deactivate' );

// ─────────────────────────────────────────────────────────────────────────────
// Enqueue Admin Assets
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_enqueue_assets( $hook ) {
	$pages = array(
		'toplevel_page_digages-role-manager',
		'digages-role-manager_page_digages-rm-roles',
		'digages-role-manager_page_digages-rm-edit-role',
		'digages-role-manager_page_digages-rm-settings',
		'digages-role-manager_page_digages-rm-audit-log',
		'digages-role-manager_page_digages-rm-role-templates',
		'digages-role-manager_page_digages-rm-about',
	);
	// phpcs:disable
	$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	// phpcs:enable
	$is_plugin_page = in_array( $current_page, digages_rm_admin_pages(), true );

	if ( ! in_array( $hook, $pages, true ) && ! $is_plugin_page ) {
		return;
	}

	$css_file    = DIGAGES_RM_DIR . 'assets/css/admin.css';
	$js_file     = DIGAGES_RM_DIR . 'assets/js/admin.js';
	$css_version = file_exists( $css_file ) ? (string) filemtime( $css_file ) : DIGAGES_RM_VERSION;
	$js_version  = file_exists( $js_file ) ? (string) filemtime( $js_file ) : DIGAGES_RM_VERSION;

	wp_enqueue_style(
		'digages-rm-css',
		DIGAGES_RM_URL . 'assets/css/admin.css',
		array(),
		$css_version,
		'all'
	);

	$about_css = DIGAGES_RM_DIR . 'assets/css/about.css';
	$phosphor_regular_css = DIGAGES_RM_DIR . 'assets/css/phosphoricons/regular/style.css';
	$phosphor_fill_css    = DIGAGES_RM_DIR . 'assets/css/phosphoricons/fill/style.css';
	$bootstrap_icons_css  = DIGAGES_RM_DIR . 'assets/css/bootstrapicon/bootstrap-icons.min.css';

	wp_enqueue_style( 'digages-rm-phosphor-regular', DIGAGES_RM_URL . 'assets/css/phosphoricons/regular/style.css', array(), (string) filemtime( $phosphor_regular_css ) );
	wp_enqueue_style( 'digages-rm-phosphor-fill', DIGAGES_RM_URL . 'assets/css/phosphoricons/fill/style.css', array(), (string) filemtime( $phosphor_fill_css ) );
	wp_enqueue_style( 'digages-rm-bootstrap-icons', DIGAGES_RM_URL . 'assets/css/bootstrapicon/bootstrap-icons.min.css', array(), (string) filemtime( $bootstrap_icons_css ) );
	wp_enqueue_style( 'digages-rm-about', DIGAGES_RM_URL . 'assets/css/about.css', array( 'digages-rm-css', 'digages-rm-phosphor-regular', 'digages-rm-phosphor-fill', 'digages-rm-bootstrap-icons' ), file_exists( $about_css ) ? (string) filemtime( $about_css ) : DIGAGES_RM_VERSION );

	wp_enqueue_script(
		'digages-rm-js',
		DIGAGES_RM_URL . 'assets/js/admin.js',
		array( 'jquery' ),
		$js_version,
		true
	);

	wp_localize_script(
		'digages-rm-js',
		'digagesRM',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'digages_rm_nonce' ),
			'i18n'    => array(
				'confirmDelete'  => esc_html__( 'Are you sure you want to delete this role? This cannot be undone.', 'digages-role-manager' ),
				'confirmReset'   => esc_html__( 'Reset all settings to defaults?', 'digages-role-manager' ),
				'saved'          => esc_html__( 'Saved!', 'digages-role-manager' ),
				'error'          => esc_html__( 'An error occurred. Please try again.', 'digages-role-manager' ),
				'noneSelected'   => esc_html__( 'None selected', 'digages-role-manager' ),
				'selected'       => esc_html__( 'selected', 'digages-role-manager' ),
				'clearAll'       => esc_html__( 'Clear all', 'digages-role-manager' ),
				'searchPlaceholder' => esc_html__( 'Search...', 'digages-role-manager' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'digages_role_manager_enqueue_assets' );

// ─────────────────────────────────────────────────────────────────────────────
// Admin Menu
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_admin_menu() {
	add_menu_page(
		esc_html__( 'Role Manager', 'digages-role-manager' ),
		esc_html__( 'Role Manager', 'digages-role-manager' ),
		'manage_options',
		'digages-role-manager',
		'digages_role_manager_dashboard_page',
		'dashicons-groups',
		58
	);

	add_submenu_page(
		'digages-role-manager',
		esc_html__( 'Dashboard', 'digages-role-manager' ),
		esc_html__( 'Dashboard', 'digages-role-manager' ),
		'manage_options',
		'digages-role-manager',
		'digages_role_manager_dashboard_page'
	);

	add_submenu_page(
		'digages-role-manager',
		esc_html__( 'Manage Roles', 'digages-role-manager' ),
		esc_html__( 'Manage Roles', 'digages-role-manager' ),
		'manage_options',
		'digages-rm-roles',
		'digages_role_manager_roles_page'
	);

	add_submenu_page(
		'digages-role-manager',
		esc_html__( 'Create / Edit Role', 'digages-role-manager' ),
		esc_html__( 'Create Role', 'digages-role-manager' ),
		'manage_options',
		'digages-rm-edit-role',
		'digages_role_manager_edit_role_page'
	);

	add_submenu_page(
		'digages-role-manager',
		esc_html__( 'Audit Log', 'digages-role-manager' ),
		esc_html__( 'Audit Log', 'digages-role-manager' ),
		'manage_options',
		'digages-rm-audit-log',
		'digages_role_manager_audit_log_page'
	);

	add_submenu_page(
		'digages-role-manager',
		esc_html__( 'Role Templates', 'digages-role-manager' ),
		esc_html__( 'Role Templates', 'digages-role-manager' ),
		'manage_options',
		'digages-rm-role-templates',
		'digages_role_manager_role_templates_page'
	);

	add_submenu_page(
		'digages-role-manager',
		esc_html__( 'Settings', 'digages-role-manager' ),
		esc_html__( 'Settings', 'digages-role-manager' ),
		'manage_options',
		'digages-rm-settings',
		'digages_role_manager_settings_page'
	);

	add_submenu_page(
		'digages-role-manager',
		__( 'Help Center', 'digages-role-manager' ),
		__( 'Help Center', 'digages-role-manager' ),
		'manage_options',
		'digages-rm-about',
		'digages_role_manager_help_page'
	);
}
add_action( 'admin_menu', 'digages_role_manager_admin_menu' );

// ─────────────────────────────────────────────────────────────────────────────
// Helper: Get all saved custom roles
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_get_roles() {
	$roles = get_option( 'digages_rm_roles', array() );
	return is_array( $roles ) ? $roles : array();
}

// ─────────────────────────────────────────────────────────────────────────────
// Helper: Get single role by slug
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_get_role( $role_slug ) {
	$roles = digages_role_manager_get_roles();
	return isset( $roles[ $role_slug ] ) ? $roles[ $role_slug ] : null;
}

// ─────────────────────────────────────────────────────────────────────────────
// Helper: Save roles array
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_save_roles( $roles ) {
	update_option( 'digages_rm_roles', $roles );
}

/**
 * Synchronize the users assigned to a managed role.
 *
 * Selected users receive the managed role as their site role. Users removed
 * from the selection fall back to the site's default role when needed.
 * Administrator accounts are never reassigned by this control.
 *
 * @param string $role_slug Role slug.
 * @param int[]  $selected_user_ids Selected user IDs.
 */
function digages_role_manager_assign_users_to_role( $role_slug, $selected_user_ids ) {
	$selected_user_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $selected_user_ids ) ) ) );
	$current_user_ids  = array_map( 'absint', get_users( array(
		'role'   => $role_slug,
		'fields' => 'ids',
	) ) );

	foreach ( array_diff( $current_user_ids, $selected_user_ids ) as $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			continue;
		}

		$user->remove_role( $role_slug );
		if ( empty( $user->roles ) ) {
			$default_role = get_option( 'default_role', 'subscriber' );
			if ( $default_role && $default_role !== $role_slug && get_role( $default_role ) ) {
				$user->add_role( $default_role );
			}
		}
	}

	foreach ( $selected_user_ids as $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user || in_array( 'administrator', (array) $user->roles, true ) ) {
			continue;
		}
		$user->set_role( $role_slug );
	}
}

// Whether a custom role has any configured access inside wp-admin.
function digages_role_manager_role_needs_admin_access( $role_data ) {
	$allowed_menus   = isset( $role_data['allowed_menus'] ) ? array_filter( (array) $role_data['allowed_menus'] ) : array();
	$allowed_actions = isset( $role_data['allowed_actions'] ) ? array_filter( (array) $role_data['allowed_actions'] ) : array();

	return ! empty( $allowed_menus ) || ! empty( $allowed_actions );
}

// ─────────────────────────────────────────────────────────────────────────────
// Helper: Get all admin menu pages
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_get_admin_menu_pages() {
	global $menu, $submenu;

	$pages = array();

	if ( ! is_array( $menu ) ) {
		return $pages;
	}

	foreach ( $menu as $item ) {
		if ( empty( $item[2] ) ) {
			continue;
		}
		$pages[ $item[2] ] = array(
			'title'    => ! empty( $item[0] ) ? wp_strip_all_tags( $item[0] ) : $item[2],
			'slug'     => $item[2],
			'children' => array(),
		);

		if ( isset( $submenu[ $item[2] ] ) && is_array( $submenu[ $item[2] ] ) ) {
			foreach ( $submenu[ $item[2] ] as $sub ) {
				if ( empty( $sub[2] ) ) {
					continue;
				}
				$pages[ $item[2] ]['children'][ $sub[2] ] = array(
					'title' => ! empty( $sub[0] ) ? wp_strip_all_tags( $sub[0] ) : $sub[2],
					'slug'  => $sub[2],
				);
			}
		}
	}

	return apply_filters( 'digages_rm_admin_menu_pages', $pages );
}

// ─────────────────────────────────────────────────────────────────────────────
// Helper: Detect available actions (core + plugins)
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_get_available_actions() {
	$actions = array(
		'core' => array(
			'label'   => __( 'WordPress Core', 'digages-role-manager' ),
			'actions' => array(
				'create_posts'    => __( 'Create Posts', 'digages-role-manager' ),
				'edit_posts'      => __( 'Edit Posts', 'digages-role-manager' ),
				'delete_posts'    => __( 'Delete Posts', 'digages-role-manager' ),
				'publish_posts'   => __( 'Publish Posts', 'digages-role-manager' ),
				'create_pages'    => __( 'Create Pages', 'digages-role-manager' ),
				'edit_pages'      => __( 'Edit Pages', 'digages-role-manager' ),
				'delete_pages'    => __( 'Delete Pages', 'digages-role-manager' ),
				'publish_pages'   => __( 'Publish Pages', 'digages-role-manager' ),
				'upload_files'    => __( 'Upload Files / Media', 'digages-role-manager' ),
				'manage_comments' => __( 'Manage Comments', 'digages-role-manager' ),
				'create_users'    => __( 'Create Users', 'digages-role-manager' ),
				'edit_users'      => __( 'Edit Users', 'digages-role-manager' ),
				'delete_users'    => __( 'Delete Users', 'digages-role-manager' ),
				'manage_options'  => __( 'Manage Options / Settings', 'digages-role-manager' ),
				'install_plugins' => __( 'Install Plugins', 'digages-role-manager' ),
				'activate_plugins'=> __( 'Activate Plugins', 'digages-role-manager' ),
				'update_plugins'  => __( 'Update Plugins', 'digages-role-manager' ),
				'delete_plugins'  => __( 'Delete Plugins', 'digages-role-manager' ),
				'install_themes'  => __( 'Install Themes', 'digages-role-manager' ),
				'switch_themes'   => __( 'Switch Themes', 'digages-role-manager' ),
				'edit_theme_options' => __( 'Edit Theme Options', 'digages-role-manager' ),
				'export'          => __( 'Export Data', 'digages-role-manager' ),
				'import'          => __( 'Import Data', 'digages-role-manager' ),
			),
		),
	);

	// WooCommerce
	if ( class_exists( 'WooCommerce' ) ) {
		$actions['woocommerce'] = array(
			'label'   => __( 'WooCommerce', 'digages-role-manager' ),
			'actions' => array(
				'wc_create_orders'           => __( 'Create Orders', 'digages-role-manager' ),
				'wc_edit_orders'             => __( 'Edit Orders', 'digages-role-manager' ),
				'wc_delete_orders'           => __( 'Delete Orders', 'digages-role-manager' ),
				'wc_order_status_pending'    => __( 'Set Order → Pending', 'digages-role-manager' ),
				'wc_order_status_processing' => __( 'Set Order → Processing', 'digages-role-manager' ),
				'wc_order_status_on-hold'    => __( 'Set Order → On Hold', 'digages-role-manager' ),
				'wc_order_status_completed'  => __( 'Set Order → Completed', 'digages-role-manager' ),
				'wc_order_status_cancelled'  => __( 'Set Order → Cancelled', 'digages-role-manager' ),
				'wc_order_status_refunded'   => __( 'Set Order → Refunded', 'digages-role-manager' ),
				'wc_order_status_failed'     => __( 'Set Order → Failed', 'digages-role-manager' ),
				'wc_create_products'         => __( 'Create Products', 'digages-role-manager' ),
				'wc_edit_products'           => __( 'Edit Products', 'digages-role-manager' ),
				'wc_delete_products'         => __( 'Delete Products', 'digages-role-manager' ),
				'wc_manage_coupons'          => __( 'Manage Coupons', 'digages-role-manager' ),
				'wc_manage_settings'         => __( 'Manage WooCommerce Settings', 'digages-role-manager' ),
				'wc_view_reports'            => __( 'View Reports', 'digages-role-manager' ),
			),
		);
	}

	// Easy Digital Downloads
	if ( class_exists( 'Easy_Digital_Downloads' ) ) {
		$actions['edd'] = array(
			'label'   => __( 'Easy Digital Downloads', 'digages-role-manager' ),
			'actions' => array(
				'edd_create_payments'  => __( 'Create Payments', 'digages-role-manager' ),
				'edd_edit_payments'    => __( 'Edit Payments', 'digages-role-manager' ),
				'edd_delete_payments'  => __( 'Delete Payments', 'digages-role-manager' ),
				'edd_manage_downloads' => __( 'Manage Downloads', 'digages-role-manager' ),
				'edd_view_reports'     => __( 'View Reports', 'digages-role-manager' ),
			),
		);
	}

	// ACF
	if ( class_exists( 'ACF' ) || function_exists( 'acf' ) ) {
		$actions['acf'] = array(
			'label'   => __( 'Advanced Custom Fields', 'digages-role-manager' ),
			'actions' => array(
				'acf_edit_field_groups' => __( 'Edit Field Groups', 'digages-role-manager' ),
				'acf_delete_field_groups' => __( 'Delete Field Groups', 'digages-role-manager' ),
			),
		);
	}

	// Gravity Forms
	if ( class_exists( 'GFForms' ) ) {
		$actions['gravityforms'] = array(
			'label'   => __( 'Gravity Forms', 'digages-role-manager' ),
			'actions' => array(
				'gf_create_forms'  => __( 'Create Forms', 'digages-role-manager' ),
				'gf_edit_forms'    => __( 'Edit Forms', 'digages-role-manager' ),
				'gf_delete_forms'  => __( 'Delete Forms', 'digages-role-manager' ),
				'gf_view_entries'  => __( 'View Entries', 'digages-role-manager' ),
				'gf_delete_entries'=> __( 'Delete Entries', 'digages-role-manager' ),
			),
		);
	}

	return apply_filters( 'digages_rm_available_actions', $actions );
}

// ─────────────────────────────────────────────────────────────────────────────
// Helper: Build role slug from name
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_name_to_slug( $name ) {
	return 'drm_' . sanitize_key( str_replace( ' ', '_', strtolower( $name ) ) );
}

// ─────────────────────────────────────────────────────────────────────────────
// Helper: Log an audit event
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_log( $user_id, $action, $context = '' ) {
	$logs = get_option( 'digages_rm_audit_log', array() );
	if ( ! is_array( $logs ) ) {
		$logs = array();
	}

	$logs[] = array(
		'timestamp' => current_time( 'mysql' ),
		'user_id'   => absint( $user_id ),
		'action'    => sanitize_text_field( $action ),
		'context'   => sanitize_textarea_field( $context ),
		'ip'        => sanitize_text_field( digages_role_manager_get_ip() ),
	);

	// Keep last 500 entries
	if ( count( $logs ) > 500 ) {
		$logs = array_slice( $logs, -500 );
	}

	update_option( 'digages_rm_audit_log', $logs );
}

// ─────────────────────────────────────────────────────────────────────────────
// Helper: Get current user IP
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_get_ip() {
	$keys = array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' );
	foreach ( $keys as $key ) {
		if ( ! empty( $_SERVER[ $key ] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
			$ip = explode( ',', $ip );
			return trim( $ip[0] );
		}
	}
	return 'unknown';
}

// ─────────────────────────────────────────────────────────────────────────────
// Helper: Send alert email
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_send_alert( $user_id, $action_key, $context = '' ) {
	$emails_raw = get_option( 'digages_rm_alert_emails', '' );
	if ( empty( $emails_raw ) ) {
		return;
	}

	$emails = array_filter( array_map( 'trim', explode( ',', $emails_raw ) ) );
	if ( empty( $emails ) ) {
		return;
	}

	$user      = get_userdata( $user_id );
	$user_name = $user ? $user->display_name . ' (' . $user->user_email . ')' : 'Unknown User #' . $user_id;
	$site_name = get_bloginfo( 'name' );

	$subject = sprintf(
		/* translators: 1: site name */
		__( '[%s] Unauthorized Action Attempted', 'digages-role-manager' ),
		$site_name
	);

	$message  = sprintf( __( 'Hello,', 'digages-role-manager' ) ) . "\n\n";
	$message .= sprintf(
		/* translators: 1: user name, 2: action key */
		__( 'User %1$s attempted an unauthorized action: %2$s', 'digages-role-manager' ),
		$user_name,
		$action_key
	) . "\n\n";

	if ( $context ) {
		$message .= __( 'Details:', 'digages-role-manager' ) . "\n" . $context . "\n\n";
	}

	$message .= __( 'Time:', 'digages-role-manager' ) . ' ' . current_time( 'mysql' ) . "\n";
	$message .= __( 'IP:', 'digages-role-manager' ) . ' ' . digages_role_manager_get_ip() . "\n";
	$message .= __( 'Site URL:', 'digages-role-manager' ) . ' ' . home_url() . "\n\n";
	$message .= '-- ' . "\n" . $site_name . ' ' . __( 'Role Manager', 'digages-role-manager' );

	$headers = array( 'Content-Type: text/plain; charset=UTF-8' );

	foreach ( $emails as $email ) {
		if ( is_email( $email ) ) {
			wp_mail( $email, $subject, $message, $headers );
		}
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// Restrict Admin Menu Pages
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_restrict_menus() {
	if ( ! is_admin() || current_user_can( 'administrator' ) ) {
		return;
	}

	$current_user = wp_get_current_user();
	if ( empty( $current_user->roles ) ) {
		return;
	}

	$roles     = digages_role_manager_get_roles();
	$user_role = $current_user->roles[0];

	if ( ! isset( $roles[ $user_role ] ) ) {
		return;
	}

	$role_data       = $roles[ $user_role ];
	$allowed_menus   = isset( $role_data['allowed_menus'] ) ? (array) $role_data['allowed_menus'] : array();

	global $menu, $submenu;

	foreach ( $menu as $key => $item ) {
		if ( empty( $item[2] ) ) {
			continue;
		}
		if ( empty( $allowed_menus ) ) { continue; }
		$has_allowed_child = false;
		foreach ( (array) ( $submenu[ $item[2] ] ?? array() ) as $sub ) {
			if ( in_array( $sub[2], $allowed_menus, true ) ) {
				$has_allowed_child = true;
			} else {
				remove_submenu_page( $item[2], $sub[2] );
			}
		}
		if ( ! in_array( $item[2], $allowed_menus, true ) && ! $has_allowed_child ) {
			remove_menu_page( $item[2] );
		}
	}
}
add_action( 'admin_menu', 'digages_role_manager_restrict_menus', 999 );

// ─────────────────────────────────────────────────────────────────────────────
// Restrict direct URL access to admin pages
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_is_allowed_admin_slug( $check_slug, $allowed_menus ) {
	$check_slug = trim( (string) $check_slug );

	if ( '' === $check_slug ) {
		return false;
	}

	foreach ( $allowed_menus as $allowed ) {
		$allowed = trim( (string) $allowed );

		if ( '' === $allowed ) {
			continue;
		}

		if ( $check_slug === $allowed ) {
			return true;
		}

	}

	return false;
}

function digages_role_manager_get_current_admin_slugs( $screen = null ) {
	global $pagenow;

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$current_page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

	if ( $current_page ) {
		return array( $current_page );
	}

	$post_type = '';

	if ( $screen && ! empty( $screen->post_type ) ) {
		$post_type = sanitize_key( $screen->post_type );
	}

	if ( ! $post_type ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
	}

	if ( ! $post_type && 'post.php' === $pagenow ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;

		if ( $post_id ) {
			$post_type = get_post_type( $post_id );
		}
	}

	if ( ! $post_type ) {
		$post_type = 'post';
	}

	$post_type_query = 'post' === $post_type ? '' : '?post_type=' . $post_type;
	$slugs           = array();

	if ( in_array( $pagenow, array( 'edit.php', 'post.php', 'post-new.php' ), true ) ) {
		if ( 'post.php' === $pagenow ) {
			$slugs[] = 'edit.php' . $post_type_query;
			$slugs[] = 'post-new.php' . $post_type_query;
		} else {
			$slugs[] = $pagenow . $post_type_query;
		}
	} elseif ( 'edit-tags.php' !== $pagenow ) {
		$slugs[] = $pagenow;
	}

	if ( 'edit-tags.php' === $pagenow ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : '';

		if ( $taxonomy ) {
			$slugs[] = 'edit-tags.php?taxonomy=' . $taxonomy;
			$slugs[] = 'edit-tags.php?taxonomy=' . $taxonomy . '&post_type=' . $post_type;
		} else {
			$slugs[] = $pagenow;
		}
	}

	return array_values( array_unique( array_filter( $slugs ) ) );
}

function digages_role_manager_restrict_admin_access( $screen = null ) {
	if ( ! is_admin() || current_user_can( 'administrator' ) || ! is_user_logged_in() ) {
		return;
	}

	$current_user = wp_get_current_user();
	if ( empty( $current_user->roles ) ) {
		return;
	}

	$roles     = digages_role_manager_get_roles();
	$user_role = $current_user->roles[0];

	if ( ! isset( $roles[ $user_role ] ) ) {
		return;
	}

	$role_data     = $roles[ $user_role ];
	$allowed_menus = isset( $role_data['allowed_menus'] ) ? (array) $role_data['allowed_menus'] : array();

	if ( empty( $allowed_menus ) ) {
		return;
	}

	$check_slugs = digages_role_manager_get_current_admin_slugs( $screen );

	foreach ( $check_slugs as $check_slug ) {
		if ( digages_role_manager_is_allowed_admin_slug( $check_slug, $allowed_menus ) ) {
			return;
		}
	}

	// log and alert
	$context = implode( ', ', $check_slugs );
	digages_role_manager_log( get_current_user_id(), 'blocked_admin_page_access', $context );
	digages_role_manager_send_alert( get_current_user_id(), 'blocked_admin_page_access', $context );

	wp_die( esc_html__( 'You are not permitted to access this admin page.', 'digages-role-manager' ), '', array( 'response' => 403, 'back_link' => true ) );
}
add_action( 'current_screen', 'digages_role_manager_restrict_admin_access' );

// ─────────────────────────────────────────────────────────────────────────────
// Intercept restricted actions
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_check_action( $action_key, $context = '' ) {
	if ( current_user_can( 'administrator' ) || ! is_user_logged_in() ) {
		return true; // Admins always pass
	}

	$current_user = wp_get_current_user();
	if ( empty( $current_user->roles ) ) {
		return true;
	}

	$roles     = digages_role_manager_get_roles();
	$user_role = $current_user->roles[0];

	if ( ! isset( $roles[ $user_role ] ) ) {
		return true;
	}

	$role_data       = $roles[ $user_role ];
	$allowed_actions = isset( $role_data['allowed_actions'] ) ? (array) $role_data['allowed_actions'] : array();

	if ( in_array( $action_key, $allowed_actions, true ) ) {
		return true;
	}

	// Blocked
	digages_role_manager_log( get_current_user_id(), 'blocked_action:' . $action_key, $context );
	digages_role_manager_send_alert( get_current_user_id(), $action_key, $context );

	return false;
}

// ─────────────────────────────────────────────────────────────────────────────
// WooCommerce: Intercept order status changes
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_wc_order_status_change( $order_id, $old_status, $new_status ) {
	// WOODP status changes were authorized before its handler ran, including
	// verifying that the order belongs to the Direct Payments gateway.
	if ( 'woodp_manage_payments' === digages_rm_request_permission() && digages_rm_plugin_action_allowed( 'woodp_manage_payments' ) ) {
		$order = wc_get_order( $order_id );
		if ( $order && 'digages_direct_payments' === $order->get_payment_method() ) { return; }
	}
	$action_key = 'wc_order_status_' . $new_status;
	$context    = sprintf( 'Order #%d: %s → %s', $order_id, $old_status, $new_status );

	if ( ! digages_role_manager_check_action( $action_key, $context ) ) {
		// Revert
		$order = wc_get_order( $order_id );
		if ( $order ) {
			// Temporarily remove hook to avoid loop
			remove_action( 'woocommerce_order_status_changed', 'digages_role_manager_wc_order_status_change', 10 );
			$order->update_status( $old_status, __( 'Action blocked by Role Manager.', 'digages-role-manager' ) );
			add_action( 'woocommerce_order_status_changed', 'digages_role_manager_wc_order_status_change', 10, 3 );

			if ( function_exists( 'wc_add_notice' ) ) {
				wc_add_notice( __( 'You are not permitted to set this order status.', 'digages-role-manager' ), 'error' );
			}
		}
	}
}

if ( class_exists( 'WooCommerce' ) ) {
	add_action( 'woocommerce_order_status_changed', 'digages_role_manager_wc_order_status_change', 10, 3 );
}

// ─────────────────────────────────────────────────────────────────────────────
// Intercept post/page operations
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_check_post_save( $post_id, $post, $update ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( wp_is_post_revision( $post_id ) ) {
		return;
	}

	$post_type = $post->post_type;

	if ( $update ) {
		$action = ( 'page' === $post_type ) ? 'edit_pages' : 'edit_posts';
	} else {
		$action = ( 'page' === $post_type ) ? 'create_pages' : 'create_posts';
	}

	$context = sprintf( 'Post ID: %d, Type: %s, Title: %s', $post_id, $post_type, $post->post_title );
	digages_role_manager_check_action( $action, $context );
}
add_action( 'save_post', 'digages_role_manager_check_post_save', 10, 3 );

function digages_role_manager_check_post_delete( $post_id ) {
	$post      = get_post( $post_id );
	if ( ! $post ) {
		return;
	}
	$post_type = $post->post_type;
	$action    = ( 'page' === $post_type ) ? 'delete_pages' : 'delete_posts';
	$context   = sprintf( 'Post ID: %d, Type: %s', $post_id, $post_type );
	digages_role_manager_check_action( $action, $context );
}
add_action( 'before_delete_post', 'digages_role_manager_check_post_delete' );

// ─────────────────────────────────────────────────────────────────────────────
// Intercept user operations
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_check_user_create( $user_id ) {
	$context = 'User ID: ' . $user_id;
	digages_role_manager_check_action( 'create_users', $context );
}
add_action( 'user_register', 'digages_role_manager_check_user_create' );

function digages_role_manager_check_user_update( $user_id, $old_user_data ) {
	$context = 'User ID: ' . $user_id;
	digages_role_manager_check_action( 'edit_users', $context );
}
add_action( 'profile_update', 'digages_role_manager_check_user_update', 10, 2 );

function digages_role_manager_check_user_delete( $user_id ) {
	$context = 'User ID: ' . $user_id;
	digages_role_manager_check_action( 'delete_users', $context );
}
add_action( 'delete_user', 'digages_role_manager_check_user_delete' );

// ─────────────────────────────────────────────────────────────────────────────
// Intercept media upload
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_check_upload( $file ) {
	digages_role_manager_check_action( 'upload_files', 'File: ' . $file['name'] );
	return $file;
}
add_filter( 'wp_handle_upload_prefilter', 'digages_role_manager_check_upload' );

// ─────────────────────────────────────────────────────────────────────────────
// Intercept plugin install/activate/delete
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_check_plugin_activate( $plugin ) {
	$context = 'Plugin: ' . $plugin;
	digages_role_manager_check_action( 'activate_plugins', $context );
}
add_action( 'activate_plugin', 'digages_role_manager_check_plugin_activate' );

function digages_role_manager_check_plugin_delete( $plugin_file ) {
	$context = 'Plugin: ' . $plugin_file;
	digages_role_manager_check_action( 'delete_plugins', $context );
}
add_action( 'pre_uninstall_plugin', 'digages_role_manager_check_plugin_delete' );

// ─────────────────────────────────────────────────────────────────────────────
// Apply capabilities from saved roles to WP roles
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_sync_capabilities() {
	$roles = digages_role_manager_get_roles();

	// Map our action keys to real WP caps
	$cap_map = array(
		'create_posts'    => 'edit_posts',
		'edit_posts'      => 'edit_posts',
		'delete_posts'    => 'delete_posts',
		'publish_posts'   => 'publish_posts',
		'create_pages'    => 'edit_pages',
		'edit_pages'      => 'edit_pages',
		'delete_pages'    => 'delete_pages',
		'publish_pages'   => 'publish_pages',
		'upload_files'    => 'upload_files',
		'manage_comments' => 'moderate_comments',
		'create_users'    => 'create_users',
		'edit_users'      => 'edit_users',
		'delete_users'    => 'delete_users',
		'manage_options'  => 'manage_options',
		'install_plugins' => 'install_plugins',
		'activate_plugins'=> 'activate_plugins',
		'update_plugins'  => 'update_plugins',
		'delete_plugins'  => 'delete_plugins',
		'install_themes'  => 'install_themes',
		'switch_themes'   => 'switch_themes',
		'edit_theme_options' => 'edit_theme_options',
		'export'          => 'export',
		'import'          => 'import',
	);

	foreach ( $roles as $slug => $data ) {
		$wp_role = get_role( $slug );
		if ( ! $wp_role ) {
			continue;
		}

		$allowed = isset( $data['allowed_actions'] ) ? (array) $data['allowed_actions'] : array();

		// WordPress requires "read" to enter wp-admin. Grant it whenever this
		// role has at least one configured admin menu or action.
		if ( digages_role_manager_role_needs_admin_access( $data ) ) {
			$wp_role->add_cap( 'read' );
		}

		foreach ( $cap_map as $action => $cap ) {
			if ( in_array( $action, $allowed, true ) ) {
				$wp_role->add_cap( $cap );
			} else {
				$wp_role->remove_cap( $cap );
			}
		}

		// WooCommerce capabilities
		if ( class_exists( 'WooCommerce' ) ) {
			$wc_cap_map = array(
				'wc_create_orders'   => array( 'edit_shop_orders' ),
				'wc_edit_orders'     => array( 'edit_shop_orders', 'edit_others_shop_orders', 'edit_private_shop_orders', 'edit_published_shop_orders', 'read_private_shop_orders' ),
				'wc_delete_orders'   => array( 'delete_shop_orders', 'delete_private_shop_orders', 'delete_published_shop_orders', 'delete_others_shop_orders' ),
				'wc_create_products' => array( 'edit_products', 'publish_products' ),
				'wc_edit_products'   => array( 'edit_products', 'edit_others_products', 'edit_private_products', 'edit_published_products', 'read_private_products' ),
				'wc_delete_products' => array( 'delete_products', 'delete_private_products', 'delete_published_products', 'delete_others_products' ),
				'wc_manage_coupons'  => array( 'edit_shop_coupons', 'edit_others_shop_coupons', 'publish_shop_coupons', 'read_private_shop_coupons', 'delete_shop_coupons', 'delete_private_shop_coupons', 'delete_published_shop_coupons', 'delete_others_shop_coupons', 'edit_private_shop_coupons', 'edit_published_shop_coupons' ),
				'wc_manage_settings' => array( 'manage_woocommerce' ),
				'wc_view_reports'    => array( 'view_woocommerce_reports' ),
			);

			$wc_allowed_caps = array();
			$wc_all_caps     = array();

			foreach ( $wc_cap_map as $action => $caps ) {
				$wc_all_caps = array_merge( $wc_all_caps, $caps );

				if ( in_array( $action, $allowed, true ) ) {
					$wc_allowed_caps = array_merge( $wc_allowed_caps, $caps );
				}
			}

			$wc_allowed_caps = array_unique( $wc_allowed_caps );
			$wc_all_caps     = array_unique( $wc_all_caps );

			foreach ( $wc_all_caps as $cap ) {
				if ( in_array( $cap, $wc_allowed_caps, true ) ) {
					$wp_role->add_cap( $cap );
				} else {
					$wp_role->remove_cap( $cap );
				}
			}
		}
	}
}
add_action( 'init', 'digages_role_manager_sync_capabilities' );

// ─────────────────────────────────────────────────────────────────────────────
// AJAX: Delete Role
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_ajax_delete_role() {
	check_ajax_referer( 'digages_rm_nonce', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'digages-role-manager' ) ) );
	}

	$role_slug = isset( $_POST['role_slug'] ) ? sanitize_key( wp_unslash( $_POST['role_slug'] ) ) : '';

	if ( empty( $role_slug ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid role slug.', 'digages-role-manager' ) ) );
	}

	// Prevent deleting built-in roles
	$built_in = array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' );
	if ( in_array( $role_slug, $built_in, true ) ) {
		wp_send_json_error( array( 'message' => __( 'Cannot delete built-in WordPress roles.', 'digages-role-manager' ) ) );
	}

	// Remove from WP roles
	remove_role( $role_slug );

	// Remove from our stored data
	$roles = digages_role_manager_get_roles();
	unset( $roles[ $role_slug ] );
	digages_role_manager_save_roles( $roles );

	digages_role_manager_log( get_current_user_id(), 'deleted_role', $role_slug );

	wp_send_json_success( array( 'message' => __( 'Role deleted.', 'digages-role-manager' ) ) );
}
add_action( 'wp_ajax_digages_rm_delete_role', 'digages_role_manager_ajax_delete_role' );

// ─────────────────────────────────────────────────────────────────────────────
// AJAX: Toggle role status
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_ajax_toggle_role() {
	check_ajax_referer( 'digages_rm_nonce', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'digages-role-manager' ) ) );
	}

	$role_slug = isset( $_POST['role_slug'] ) ? sanitize_key( wp_unslash( $_POST['role_slug'] ) ) : '';
	$status    = isset( $_POST['status'] ) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : 'active';

	$roles = digages_role_manager_get_roles();

	if ( ! isset( $roles[ $role_slug ] ) ) {
		wp_send_json_error( array( 'message' => __( 'Role not found.', 'digages-role-manager' ) ) );
	}

	$roles[ $role_slug ]['status'] = ( 'active' === $status ) ? 'inactive' : 'active';
	digages_role_manager_save_roles( $roles );

	digages_role_manager_log( get_current_user_id(), 'toggled_role', $role_slug . ':' . $roles[ $role_slug ]['status'] );

	wp_send_json_success( array(
		'message' => __( 'Role status updated.', 'digages-role-manager' ),
		'status'  => $roles[ $role_slug ]['status'],
	) );
}
add_action( 'wp_ajax_digages_rm_toggle_role', 'digages_role_manager_ajax_toggle_role' );

// ─────────────────────────────────────────────────────────────────────────────
// Save Role (Create/Edit) handler
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_handle_save_role() {
	if (
		! isset( $_POST['digages_rm_save_role_nonce'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['digages_rm_save_role_nonce'] ) ), 'digages_rm_save_role' )
	) {
		return;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'digages-role-manager' ) );
	}

	$role_name        = isset( $_POST['role_name'] ) ? sanitize_text_field( wp_unslash( $_POST['role_name'] ) ) : '';
	$role_slug        = isset( $_POST['role_slug'] ) ? sanitize_key( wp_unslash( $_POST['role_slug'] ) ) : '';
	$role_description = isset( $_POST['role_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['role_description'] ) ) : '';
	$is_edit          = isset( $_POST['is_edit'] ) && '1' === $_POST['is_edit'];
	$original_slug    = isset( $_POST['original_slug'] ) ? sanitize_key( wp_unslash( $_POST['original_slug'] ) ) : '';

	// Build slug from name on create
	if ( ! $is_edit ) {
		$role_slug = digages_role_manager_name_to_slug( $role_name );
	}

	$allowed_menus   = isset( $_POST['allowed_menus'] ) && is_array( $_POST['allowed_menus'] )
		? array_map( 'sanitize_text_field', wp_unslash( $_POST['allowed_menus'] ) )
		: array();

	$allowed_actions = isset( $_POST['allowed_actions'] ) && is_array( $_POST['allowed_actions'] )
		? array_map( 'sanitize_text_field', wp_unslash( $_POST['allowed_actions'] ) )
		: array();

	$assigned_user_ids = isset( $_POST['assigned_users'] ) && is_array( $_POST['assigned_users'] )
		? array_map( 'absint', wp_unslash( $_POST['assigned_users'] ) )
		: array();

	$inherit_role    = isset( $_POST['inherit_role'] ) ? sanitize_key( wp_unslash( $_POST['inherit_role'] ) ) : '';
	$redirect_url    = isset( $_POST['redirect_url'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_url'] ) ) : '';
	$login_redirect  = isset( $_POST['login_redirect'] ) ? esc_url_raw( wp_unslash( $_POST['login_redirect'] ) ) : '';
	$color_scheme    = isset( $_POST['color_scheme'] ) ? sanitize_text_field( wp_unslash( $_POST['color_scheme'] ) ) : 'default';

	if ( empty( $role_name ) ) {
		wp_safe_redirect( add_query_arg( array(
			'page'    => 'digages-rm-edit-role',
			'drm_msg' => 'error_name',
		), admin_url( 'admin.php' ) ) );
		exit;
	}

	$roles = digages_role_manager_get_roles();

	if ( ! $is_edit ) {
		// Check duplicate
		if ( isset( $roles[ $role_slug ] ) || get_role( $role_slug ) ) {
			wp_safe_redirect( add_query_arg( array(
				'page'    => 'digages-rm-edit-role',
				'drm_msg' => 'error_exists',
			), admin_url( 'admin.php' ) ) );
			exit;
		}

		// Get caps from inherit role
		$caps = array();
		if ( $inherit_role ) {
			$inherit = get_role( $inherit_role );
			if ( $inherit ) {
				$caps = $inherit->capabilities;
			}
		}

		if ( digages_role_manager_role_needs_admin_access( array(
			'allowed_menus'   => $allowed_menus,
			'allowed_actions' => $allowed_actions,
		) ) ) {
			$caps['read'] = true;
		}

		add_role( $role_slug, $role_name, $caps );
	}

	$template_key = $is_edit ? ( $roles[ $original_slug ]['template'] ?? '' ) : '';
	$role_status = $is_edit ? ( $roles[ $original_slug ]['status'] ?? 'active' ) : 'active';
	$roles[ $role_slug ] = array(
		'template'        => $template_key,
		'name'            => $role_name,
		'slug'            => $role_slug,
		'description'     => $role_description,
		'allowed_menus'   => $allowed_menus,
		'allowed_actions' => $allowed_actions,
		'inherit_role'    => $inherit_role,
		'redirect_url'    => $redirect_url,
		'login_redirect'  => $login_redirect,
		'color_scheme'    => $color_scheme,
		'status'          => $role_status,
		'created'         => $is_edit ? ( $roles[ $original_slug ]['created'] ?? current_time( 'mysql' ) ) : current_time( 'mysql' ),
		'modified'        => current_time( 'mysql' ),
	);

	// If editing and slug changed (not supported currently but handled safely)
	if ( $is_edit && $original_slug && $original_slug !== $role_slug ) {
		unset( $roles[ $original_slug ] );
	}

	digages_role_manager_save_roles( $roles );
	digages_role_manager_assign_users_to_role( $role_slug, $assigned_user_ids );

	digages_role_manager_log(
		get_current_user_id(),
		$is_edit ? 'edited_role' : 'created_role',
		$role_slug
	);

	wp_safe_redirect( add_query_arg( array(
		'page'    => 'digages-rm-roles',
		'drm_msg' => $is_edit ? 'updated' : 'created',
	), admin_url( 'admin.php' ) ) );
	exit;
}
add_action( 'admin_init', 'digages_role_manager_handle_save_role' );

// ─────────────────────────────────────────────────────────────────────────────
// Save Settings handler
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_handle_save_settings() {
	if (
		! isset( $_POST['digages_rm_settings_nonce'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['digages_rm_settings_nonce'] ) ), 'digages_rm_save_settings' )
	) {
		return;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'digages-role-manager' ) );
	}

	$alert_emails = isset( $_POST['alert_emails'] ) ? sanitize_text_field( wp_unslash( $_POST['alert_emails'] ) ) : '';
	update_option( 'digages_rm_alert_emails', $alert_emails );

	$log_retention = isset( $_POST['log_retention'] ) ? absint( $_POST['log_retention'] ) : 500;
	update_option( 'digages_rm_log_retention', $log_retention );

	$enable_audit = isset( $_POST['enable_audit'] ) ? '1' : '0';
	update_option( 'digages_rm_enable_audit', $enable_audit );

	wp_safe_redirect( add_query_arg( array(
		'page'    => 'digages-rm-settings',
		'drm_msg' => 'saved',
	), admin_url( 'admin.php' ) ) );
	exit;
}
add_action( 'admin_init', 'digages_role_manager_handle_save_settings' );

// ─────────────────────────────────────────────────────────────────────────────
// Login redirect by role
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_login_redirect( $redirect_to, $request, $user ) {
	if ( is_wp_error( $user ) || ! isset( $user->roles ) ) {
		return $redirect_to;
	}

	$roles     = digages_role_manager_get_roles();
	$user_role = $user->roles[0] ?? '';

	if ( isset( $roles[ $user_role ]['login_redirect'] ) && ! empty( $roles[ $user_role ]['login_redirect'] ) ) {
		return esc_url( $roles[ $user_role ]['login_redirect'] );
	}

	return $redirect_to;
}
add_filter( 'login_redirect', 'digages_role_manager_login_redirect', 10, 3 );

// ─────────────────────────────────────────────────────────────────────────────
// Admin color scheme by role
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_admin_color_scheme( $user_id ) {
	$current_user = get_userdata( $user_id );
	if ( ! $current_user || empty( $current_user->roles ) ) {
		return;
	}

	$roles     = digages_role_manager_get_roles();
	$user_role = $current_user->roles[0];

	if ( isset( $roles[ $user_role ]['color_scheme'] ) && 'default' !== $roles[ $user_role ]['color_scheme'] ) {
		remove_filter( 'get_user_option_admin_color', '__return_false' );
		update_user_option( $user_id, 'admin_color', sanitize_text_field( $roles[ $user_role ]['color_scheme'] ) );
	}
}
add_action( 'set_current_user', function() {
	$uid = get_current_user_id();
	if ( $uid ) {
		digages_role_manager_admin_color_scheme( $uid );
	}
} );

// ─────────────────────────────────────────────────────────────────────────────
// Helper: Admin notices from query args
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_admin_notice() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$msg = isset( $_GET['drm_msg'] ) ? sanitize_key( $_GET['drm_msg'] ) : '';
	if ( ! $msg ) {
		return;
	}

	$messages = array(
		'created'      => array( 'success', __( 'Role created successfully.', 'digages-role-manager' ) ),
		'updated'      => array( 'success', __( 'Role updated successfully.', 'digages-role-manager' ) ),
		'saved'        => array( 'success', __( 'Settings saved successfully.', 'digages-role-manager' ) ),
		'deleted'      => array( 'success', __( 'Role deleted successfully.', 'digages-role-manager' ) ),
		'error_name'   => array( 'error',   __( 'Role name is required.', 'digages-role-manager' ) ),
		'error_exists' => array( 'error',   __( 'A role with that name/slug already exists.', 'digages-role-manager' ) ),
	);

	if ( ! isset( $messages[ $msg ] ) ) {
		return;
	}

	list( $type, $text ) = $messages[ $msg ];
	printf(
		'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
		esc_attr( $type ),
		esc_html( $text )
	);
}
add_action( 'admin_notices', 'digages_role_manager_admin_notice' );

// ─────────────────────────────────────────────────────────────────────────────
// DASHBOARD PAGE
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_dashboard_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'digages-role-manager' ) );
	}

	$roles    = digages_role_manager_get_roles();
	$logs     = get_option( 'digages_rm_audit_log', array() );
	$wp_roles = wp_roles()->roles;
	?>
	<div class="wrap digages-rm-wrap">
		<?php
		$digages_rm_page_title  = __( 'Role Manager', 'digages-role-manager' );
		$digages_rm_show_create = true;
		include DIGAGES_RM_DIR . 'includes/header.php';
		?>

		<div class="digages-rm-stats-row">
			<div class="digages-rm-stat-card">
				<div class="digages-rm-stat-icon dashicons dashicons-groups"></div>
				<div class="digages-rm-stat-value"><?php echo esc_html( count( $roles ) ); ?></div>
				<div class="digages-rm-stat-label"><?php esc_html_e( 'Custom Roles', 'digages-role-manager' ); ?></div>
			</div>
			<div class="digages-rm-stat-card">
				<div class="digages-rm-stat-icon dashicons dashicons-admin-users"></div>
				<div class="digages-rm-stat-value"><?php echo esc_html( count( $wp_roles ) ); ?></div>
				<div class="digages-rm-stat-label"><?php esc_html_e( 'Total WP Roles', 'digages-role-manager' ); ?></div>
			</div>
			<div class="digages-rm-stat-card">
				<div class="digages-rm-stat-icon dashicons dashicons-list-view"></div>
				<div class="digages-rm-stat-value"><?php echo esc_html( count( $logs ) ); ?></div>
				<div class="digages-rm-stat-label"><?php esc_html_e( 'Audit Events', 'digages-role-manager' ); ?></div>
			</div>
			<div class="digages-rm-stat-card">
				<div class="digages-rm-stat-icon dashicons dashicons-admin-network"></div>
				<div class="digages-rm-stat-value"><?php echo esc_html( count_users()['total_users'] ); ?></div>
				<div class="digages-rm-stat-label"><?php esc_html_e( 'Total Users', 'digages-role-manager' ); ?></div>
			</div>
		</div>

		<div class="digages-rm-two-col">
			<div class="digages-rm-card">
				<h2><?php esc_html_e( 'Quick Actions', 'digages-role-manager' ); ?></h2>
				<div class="digages-rm-quick-actions">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=digages-rm-edit-role' ) ); ?>" class="button button-primary button-hero">
						<span class="dashicons dashicons-plus-alt"></span>
						<?php esc_html_e( 'Create New Role', 'digages-role-manager' ); ?>
					</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=digages-rm-roles' ) ); ?>" class="button button-secondary button-hero">
						<span class="dashicons dashicons-list-view"></span>
						<?php esc_html_e( 'Manage Roles', 'digages-role-manager' ); ?>
					</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=digages-rm-settings' ) ); ?>" class="button button-secondary button-hero">
						<span class="dashicons dashicons-admin-settings"></span>
						<?php esc_html_e( 'Settings', 'digages-role-manager' ); ?>
					</a>
				</div>
			</div>

			<div class="digages-rm-card">
				<h2><?php esc_html_e( 'Recent Audit Events', 'digages-role-manager' ); ?></h2>
				<?php
				$recent = array_slice( array_reverse( $logs ), 0, 5 );
				if ( $recent ) :
				?>
				<table class="wp-list-table widefat fixed striped digages-rm-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Time', 'digages-role-manager' ); ?></th>
							<th><?php esc_html_e( 'User', 'digages-role-manager' ); ?></th>
							<th><?php esc_html_e( 'Action', 'digages-role-manager' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $recent as $log ) :
							$u = get_userdata( $log['user_id'] );
						?>
						<tr>
							<td><?php echo esc_html( $log['timestamp'] ); ?></td>
							<td><?php echo $u ? esc_html( $u->user_login ) : esc_html( '#' . $log['user_id'] ); ?></td>
							<td><code><?php echo esc_html( $log['action'] ); ?></code></td>
						</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php else : ?>
					<p class="digages-rm-empty"><?php esc_html_e( 'No audit events yet.', 'digages-role-manager' ); ?></p>
				<?php endif; ?>
				<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=digages-rm-audit-log' ) ); ?>"><?php esc_html_e( 'View full audit log →', 'digages-role-manager' ); ?></a></p>
			</div>
		</div>

		<div class="digages-rm-card">
			<h2><?php esc_html_e( 'Active Custom Roles', 'digages-role-manager' ); ?></h2>
			<?php if ( $roles ) : ?>
			<table class="wp-list-table widefat fixed striped digages-rm-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Role Name', 'digages-role-manager' ); ?></th>
						<th><?php esc_html_e( 'Slug', 'digages-role-manager' ); ?></th>
						<th><?php esc_html_e( 'Status', 'digages-role-manager' ); ?></th>
						<th><?php esc_html_e( 'Users', 'digages-role-manager' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'digages-role-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $roles as $slug => $data ) :
						$users_in_role = get_users( array( 'role' => $slug, 'count_total' => true, 'number' => 0 ) );
					?>
					<tr>
						<td><strong><?php echo esc_html( $data['name'] ); ?></strong></td>
						<td><code><?php echo esc_html( $slug ); ?></code></td>
						<td>
							<span class="digages-rm-badge <?php echo 'active' === ( $data['status'] ?? 'active' ) ? 'digages-rm-badge--active' : 'digages-rm-badge--inactive'; ?>">
								<?php echo 'active' === ( $data['status'] ?? 'active' ) ? esc_html__( 'Active', 'digages-role-manager' ) : esc_html__( 'Inactive', 'digages-role-manager' ); ?>
							</span>
						</td>
						<td><?php echo esc_html( count( $users_in_role ) ); ?></td>
						<td>
							<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'digages-rm-edit-role', 'role' => $slug ), admin_url( 'admin.php' ) ) ); ?>" class="button button-small"><?php esc_html_e( 'Edit', 'digages-role-manager' ); ?></a>
						</td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php else : ?>
				<p class="digages-rm-empty">
					<?php esc_html_e( 'No custom roles created yet.', 'digages-role-manager' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=digages-rm-edit-role' ) ); ?>"><?php esc_html_e( 'Create your first role →', 'digages-role-manager' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

// ─────────────────────────────────────────────────────────────────────────────
// ROLES LIST PAGE
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_roles_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'digages-role-manager' ) );
	}

	$roles = digages_role_manager_get_roles();
	?>
	<div class="wrap digages-rm-wrap">
		<?php
		$digages_rm_page_title  = __( 'Manage Roles', 'digages-role-manager' );
		$digages_rm_show_create = true;
		include DIGAGES_RM_DIR . 'includes/header.php';
		?>

		<?php if ( empty( $roles ) ) : ?>
			<div class="digages-rm-card">
				<p class="digages-rm-empty">
					<?php esc_html_e( 'No custom roles yet.', 'digages-role-manager' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=digages-rm-edit-role' ) ); ?>"><?php esc_html_e( 'Create one now →', 'digages-role-manager' ); ?></a>
				</p>
			</div>
		<?php else : ?>
		<table class="wp-list-table widefat fixed striped digages-rm-table">
			<thead>
				<tr>
					<th style="width:20%"><?php esc_html_e( 'Role Name', 'digages-role-manager' ); ?></th>
					<th style="width:15%"><?php esc_html_e( 'Slug', 'digages-role-manager' ); ?></th>
					<th style="width:25%"><?php esc_html_e( 'Description', 'digages-role-manager' ); ?></th>
					<th style="width:8%"><?php esc_html_e( 'Users', 'digages-role-manager' ); ?></th>
					<th style="width:10%"><?php esc_html_e( 'Status', 'digages-role-manager' ); ?></th>
					<th style="width:15%"><?php esc_html_e( 'Modified', 'digages-role-manager' ); ?></th>
					<th style="width:15%"><?php esc_html_e( 'Actions', 'digages-role-manager' ); ?></th>
				</tr>
			</thead>
			<tbody id="digages-rm-roles-tbody">
				<?php foreach ( $roles as $slug => $data ) :
					$users_in_role = get_users( array( 'role' => $slug, 'number' => 0 ) );
					$status        = $data['status'] ?? 'active';
				?>
				<tr id="digages-rm-row-<?php echo esc_attr( $slug ); ?>">
					<td><strong><?php echo esc_html( $data['name'] ); ?></strong></td>
					<td><code><?php echo esc_html( $slug ); ?></code></td>
					<td><?php echo esc_html( $data['description'] ?? '' ); ?></td>
					<td><?php echo esc_html( count( $users_in_role ) ); ?></td>
					<td>
						<span class="digages-rm-badge <?php echo 'active' === $status ? 'digages-rm-badge--active' : 'digages-rm-badge--inactive'; ?>" id="digages-rm-status-badge-<?php echo esc_attr( $slug ); ?>">
							<?php echo 'active' === $status ? esc_html__( 'Active', 'digages-role-manager' ) : esc_html__( 'Inactive', 'digages-role-manager' ); ?>
						</span>
					</td>
					<td><?php echo esc_html( $data['modified'] ?? '-' ); ?></td>
					<td>
						<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'digages-rm-edit-role', 'role' => $slug ), admin_url( 'admin.php' ) ) ); ?>" class="button button-small"><?php esc_html_e( 'Edit', 'digages-role-manager' ); ?></a>
						<button type="button"
							class="button button-small digages-rm-toggle-btn"
							data-slug="<?php echo esc_attr( $slug ); ?>"
							data-status="<?php echo esc_attr( $status ); ?>">
							<?php echo 'active' === $status ? esc_html__( 'Disable', 'digages-role-manager' ) : esc_html__( 'Enable', 'digages-role-manager' ); ?>
						</button>
						<button type="button"
							class="button button-small button-link-delete digages-rm-delete-btn"
							data-slug="<?php echo esc_attr( $slug ); ?>"
							data-name="<?php echo esc_attr( $data['name'] ); ?>">
							<?php esc_html_e( 'Delete', 'digages-role-manager' ); ?>
						</button>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
	</div>
	<?php
}

// ─────────────────────────────────────────────────────────────────────────────
// CREATE / EDIT ROLE PAGE
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_edit_role_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'digages-role-manager' ) );
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$edit_slug = isset( $_GET['role'] ) ? sanitize_key( wp_unslash( $_GET['role'] ) ) : '';
	$is_edit   = ! empty( $edit_slug );
	$role_data = $is_edit ? digages_role_manager_get_role( $edit_slug ) : array();

	if ( $is_edit && ! $role_data ) {
		echo '<div class="wrap"><div class="notice notice-error"><p>' . esc_html__( 'Role not found.', 'digages-role-manager' ) . '</p></div></div>';
		return;
	}

	$admin_pages     = digages_role_manager_get_admin_menu_pages();
	$available_actions = digages_role_manager_get_available_actions();
	$allowed_menus   = $role_data['allowed_menus'] ?? array();
	$allowed_actions_saved = $role_data['allowed_actions'] ?? array();
	$wp_roles_list   = wp_roles()->roles;
	$assignable_users = get_users( array(
		'role__not_in' => array( 'administrator' ),
		'orderby'      => 'display_name',
		'order'        => 'ASC',
	) );
	$selected_user_ids = array();
	if ( $is_edit ) {
		foreach ( $assignable_users as $assignable_user ) {
			if ( in_array( $edit_slug, (array) $assignable_user->roles, true ) ) {
				$selected_user_ids[] = (int) $assignable_user->ID;
			}
		}
	}
	$color_schemes   = array(
		'default'   => __( 'Default (Fresh)', 'digages-role-manager' ),
		'light'     => __( 'Light', 'digages-role-manager' ),
		'modern'    => __( 'Modern', 'digages-role-manager' ),
		'blue'      => __( 'Ocean', 'digages-role-manager' ),
		'coffee'    => __( 'Coffee', 'digages-role-manager' ),
		'ectoplasm' => __( 'Ectoplasm', 'digages-role-manager' ),
		'midnight'  => __( 'Midnight', 'digages-role-manager' ),
		'ocean'     => __( 'Ocean Blue', 'digages-role-manager' ),
		'sunrise'   => __( 'Sunrise', 'digages-role-manager' ),
	);
	?>
	<div class="wrap digages-rm-wrap">
		<?php
		$digages_rm_page_title = $is_edit ? __( 'Edit Role', 'digages-role-manager' ) : __( 'Create New Role', 'digages-role-manager' );
		include DIGAGES_RM_DIR . 'includes/header2.php';
		?>

		<form method="post" action="" id="digages-rm-role-form">
			<?php wp_nonce_field( 'digages_rm_save_role', 'digages_rm_save_role_nonce' ); ?>
			<input type="hidden" name="is_edit" value="<?php echo $is_edit ? '1' : '0'; ?>">
			<input type="hidden" name="original_slug" value="<?php echo esc_attr( $edit_slug ); ?>">

			<div class="digages-rm-two-col">

				<!-- Left column -->
				<div>
					<!-- Basic Info -->
					<div class="digages-rm-card">
						<h2><?php esc_html_e( 'Basic Information', 'digages-role-manager' ); ?></h2>

						<table class="form-table">
							<tr>
								<th><label for="role_name"><?php esc_html_e( 'Role Name', 'digages-role-manager' ); ?> <span class="required">*</span></label></th>
								<td>
									<input type="text" id="role_name" name="role_name"
										class="regular-text"
										value="<?php echo esc_attr( $role_data['name'] ?? '' ); ?>"
										required <?php echo $is_edit ? 'readonly' : ''; ?>>
									<?php if ( $is_edit ) : ?>
										<input type="hidden" name="role_name" value="<?php echo esc_attr( $role_data['name'] ?? '' ); ?>">
										<p class="description"><?php esc_html_e( 'Role name cannot be changed after creation.', 'digages-role-manager' ); ?></p>
									<?php else : ?>
										<p class="description"><?php esc_html_e( 'A unique human-readable name for this role.', 'digages-role-manager' ); ?></p>
									<?php endif; ?>
								</td>
							</tr>
							<?php if ( $is_edit ) : ?>
							<tr>
								<th><?php esc_html_e( 'Role Slug', 'digages-role-manager' ); ?></th>
								<td>
									<input type="hidden" name="role_slug" value="<?php echo esc_attr( $edit_slug ); ?>">
									<code><?php echo esc_html( $edit_slug ); ?></code>
								</td>
							</tr>
							<?php endif; ?>
							<tr>
								<th><label for="role_description"><?php esc_html_e( 'Description', 'digages-role-manager' ); ?></label></th>
								<td>
									<textarea id="role_description" name="role_description" rows="3" class="large-text"><?php echo esc_textarea( $role_data['description'] ?? '' ); ?></textarea>
								</td>
							</tr>
							<?php if ( ! $is_edit ) : ?>
							<tr>
								<th><label for="inherit_role"><?php esc_html_e( 'Inherit From', 'digages-role-manager' ); ?></label></th>
								<td>
									<select id="inherit_role" name="inherit_role">
										<option value=""><?php esc_html_e( '- None -', 'digages-role-manager' ); ?></option>
										<?php foreach ( $wp_roles_list as $slug => $wp_role ) : ?>
											<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $wp_role['name'] ); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'Optionally inherit capabilities from an existing role.', 'digages-role-manager' ); ?></p>
								</td>
							</tr>
							<?php endif; ?>
							<tr>
								<th><label for="color_scheme"><?php esc_html_e( 'Admin Color Scheme', 'digages-role-manager' ); ?></label></th>
								<td>
									<select id="color_scheme" name="color_scheme">
										<?php foreach ( $color_schemes as $val => $label ) : ?>
											<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $role_data['color_scheme'] ?? 'default', $val ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
							<tr>
								<th><label for="login_redirect"><?php esc_html_e( 'Login Redirect URL', 'digages-role-manager' ); ?></label></th>
								<td>
									<input type="url" id="login_redirect" name="login_redirect"
										class="large-text"
										value="<?php echo esc_url( $role_data['login_redirect'] ?? '' ); ?>">
									<p class="description"><?php esc_html_e( 'Where to redirect users of this role after login. Leave empty for default.', 'digages-role-manager' ); ?></p>
								</td>
							</tr>
						</table>
					</div>

					<!-- User Assignment -->
					<div class="digages-rm-card">
						<h2><?php esc_html_e( 'Assign Users', 'digages-role-manager' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Select the users who should have this role. Assigning a user replaces their current non-administrator role.', 'digages-role-manager' ); ?></p>
						<br>

						<?php $selected_user_count = count( $selected_user_ids ); ?>
						<div class="digages-multi-select-wrap digages-ms-dropdown" id="digages-rm-user-select-wrap">
							<button type="button" class="digages-ms-trigger">
								<span class="digages-ms-trigger-text">
									<?php
									echo $selected_user_count > 0
										? esc_html( sprintf(
											/* translators: %d: Number of selected users. */
											_n( '%d user selected', '%d users selected', $selected_user_count, 'digages-role-manager' ),
											$selected_user_count
										) )
										: esc_html__( 'Select users...', 'digages-role-manager' );
									?>
								</span>
								<span class="digages-ms-trigger-arrow">&#8964;</span>
							</button>
							<div class="digages-ms-panel">
								<div class="digages-ms-search-wrap">
									<input type="text" class="digages-ms-search" placeholder="<?php esc_attr_e( 'Search users...', 'digages-role-manager' ); ?>">
								</div>
								<div class="digages-ms-options">
									<?php if ( $assignable_users ) : ?>
										<?php foreach ( $assignable_users as $assignable_user ) :
											$user_selected = in_array( (int) $assignable_user->ID, $selected_user_ids, true );
											$user_label = sprintf( '%1$s (%2$s)', $assignable_user->display_name, $assignable_user->user_email );
											?>
											<label class="digages-ms-option <?php echo $user_selected ? 'digages-ms-selected' : ''; ?>">
												<input type="checkbox" name="assigned_users[]" value="<?php echo esc_attr( $assignable_user->ID ); ?>" <?php checked( $user_selected ); ?>>
												<?php echo esc_html( $user_label ); ?>
											</label>
										<?php endforeach; ?>
									<?php else : ?>
										<p class="digages-rm-empty"><?php esc_html_e( 'No users are available for assignment.', 'digages-role-manager' ); ?></p>
									<?php endif; ?>
								</div>
								<div class="digages-ms-footer">
									<span class="digages-ms-count"><?php echo esc_html( sprintf( _n( '%d selected', '%d selected', $selected_user_count, 'digages-role-manager' ), $selected_user_count ) ); ?></span>
									<button type="button" class="button button-small digages-ms-clear"><?php esc_html_e( 'Clear all', 'digages-role-manager' ); ?></button>
								</div>
							</div>
						</div>
					</div>

					<!-- Admin Menu Access -->
					<div class="digages-rm-card">
						<h2><?php esc_html_e( 'Admin Menu Access', 'digages-role-manager' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Select which admin menu items this role can access. Unselected items will be hidden and blocked.', 'digages-role-manager' ); ?></p>
						<br>

						<?php
						$menu_count = count( array_filter( $allowed_menus ) );
						?>
						<div class="digages-multi-select-wrap digages-ms-dropdown" id="digages-rm-menu-select-wrap">
							<button type="button" class="digages-ms-trigger">
								<span class="digages-ms-trigger-text">
									<?php
										echo $menu_count > 0
											? esc_html(
												sprintf(
													/* translators: %d: Number of selected menu items. */
													_n(
														'%d menu item selected',
														'%d menu items selected',
														$menu_count,
														'digages-role-manager'
													),
													$menu_count
												)
											)
											: esc_html__( 'Select menu items...', 'digages-role-manager' );
										?>
								</span>
								<span class="digages-ms-trigger-arrow">&#8964;</span>
							</button>
							<div class="digages-ms-panel">
								<div class="digages-ms-search-wrap">
									<input type="text" class="digages-ms-search" placeholder="<?php esc_attr_e( 'Search menu items...', 'digages-role-manager' ); ?>">
								</div>
								<div class="digages-ms-options">
									<?php foreach ( $admin_pages as $page_slug => $page ) :
										$selected = in_array( $page_slug, $allowed_menus, true );
									?>
										<label class="digages-ms-option <?php echo $selected ? 'digages-ms-selected' : ''; ?>">
											<input type="checkbox" name="allowed_menus[]"
												value="<?php echo esc_attr( $page_slug ); ?>"
												<?php checked( $selected ); ?>>
											<?php echo esc_html( $page['title'] ?: $page_slug ); ?>
										</label>
										<?php foreach ( $page['children'] as $sub_slug => $sub ) :
											$sub_selected = in_array( $sub_slug, $allowed_menus, true );
										?>
											<label class="digages-ms-option digages-ms-option--child <?php echo $sub_selected ? 'digages-ms-selected' : ''; ?>">
												<input type="checkbox" name="allowed_menus[]"
													value="<?php echo esc_attr( $sub_slug ); ?>"
													<?php checked( $sub_selected ); ?>>
												&nbsp;&nbsp;↳ <?php echo esc_html( $sub['title'] ?: $sub_slug ); ?>
											</label>
										<?php endforeach; ?>
									<?php endforeach; ?>
								</div>
								<div class="digages-ms-footer">
									<span class="digages-ms-count">
										<?php
											echo $menu_count > 0
												? esc_html(
													sprintf(
														/* translators: %d: Number of selected menu items. */
														_n(
															'%d selected',
															'%d selected',
															$menu_count,
															'digages-role-manager'
														),
														number_format_i18n( $menu_count )
													)
												)
												: esc_html__( 'None selected', 'digages-role-manager' );
											?>
									</span>
									<button type="button" class="button button-small digages-ms-clear"><?php esc_html_e( 'Clear all', 'digages-role-manager' ); ?></button>
								</div>
							</div>
						</div>
					</div>
				</div>

				<!-- Right column: Allowed Actions -->
				<div>
					<div class="digages-rm-card">
						<h2><?php esc_html_e( 'Allowed Actions', 'digages-role-manager' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Select which actions users of this role are permitted to perform. Blocked actions will be logged and trigger alert emails.', 'digages-role-manager' ); ?></p>
						<br>

						<?php foreach ( $available_actions as $group_key => $group ) :
							$group_actions = $group['actions'];
							$group_selected = array_intersect( array_keys( $group_actions ), $allowed_actions_saved );
							$group_count = count( $group_selected );
						?>
						<div class="digages-rm-action-group">
							<div class="digages-rm-action-group-header">
								<h3><?php echo esc_html( $group['label'] ); ?></h3>
								<label class="digages-rm-select-all-group">
									<input type="checkbox" class="digages-rm-group-toggle" data-group="<?php echo esc_attr( $group_key ); ?>"
										<?php checked( count( $group_actions ) === $group_count ); ?>>
									<?php esc_html_e( 'Select All', 'digages-role-manager' ); ?>
								</label>
							</div>

							<?php
							$action_keys = array_keys( $group_actions );
							$act_count   = count( array_intersect( $action_keys, $allowed_actions_saved ) );
							?>
							<div class="digages-multi-select-wrap digages-ms-dropdown" id="digages-rm-actions-<?php echo esc_attr( $group_key ); ?>-wrap">
								<button type="button" class="digages-ms-trigger">
									<span class="digages-ms-trigger-text">
										<?php
											echo $act_count > 0
												? esc_html(
													sprintf(
														/* translators: %d: Number of selected actions. */
														_n(
															'%d action selected',
															'%d actions selected',
															$act_count,
															'digages-role-manager'
														),
														number_format_i18n( $act_count )
													)
												)
												: esc_html__( 'Select actions...', 'digages-role-manager' );
										?>
									</span>
									<span class="digages-ms-trigger-arrow">&#8964;</span>
								</button>
								<div class="digages-ms-panel">
									<div class="digages-ms-search-wrap">
										<input type="text" class="digages-ms-search" placeholder="<?php esc_attr_e( 'Search actions...', 'digages-role-manager' ); ?>">
									</div>
									<div class="digages-ms-options">
										<?php foreach ( $group_actions as $action_key => $action_label ) :
											$is_allowed = in_array( $action_key, $allowed_actions_saved, true );
										?>
											<label class="digages-ms-option <?php echo $is_allowed ? 'digages-ms-selected' : ''; ?>">
												<input type="checkbox" name="allowed_actions[]"
													value="<?php echo esc_attr( $action_key ); ?>"
													data-group="<?php echo esc_attr( $group_key ); ?>"
													<?php checked( $is_allowed ); ?>>
												<?php echo esc_html( $action_label ); ?>
											</label>
										<?php endforeach; ?>
									</div>
									<div class="digages-ms-footer">
										<span class="digages-ms-count">
											<?php
												echo $act_count > 0
													? esc_html(
														sprintf(
															/* translators: %d: Number of selected actions. */
															_n(
																'%d selected',
																'%d selected',
																$act_count,
																'digages-role-manager'
															),
															number_format_i18n( $act_count )
														)
													)
													: esc_html__( 'None selected', 'digages-role-manager' );
											?>
										</span>
										<button type="button" class="button button-small digages-ms-clear"><?php esc_html_e( 'Clear all', 'digages-role-manager' ); ?></button>
									</div>
								</div>
							</div>
						</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div><!-- /.digages-rm-two-col -->

			<div class="digages-rm-submit-bar">
				<?php submit_button(
					$is_edit ? __( 'Update Role', 'digages-role-manager' ) : __( 'Create Role', 'digages-role-manager' ),
					'primary large',
					'submit',
					false
				); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=digages-rm-roles' ) ); ?>" class="button button-secondary button-large">
					<?php esc_html_e( 'Cancel', 'digages-role-manager' ); ?>
				</a>
			</div>
		</form>
	</div>
	<?php
}

// ─────────────────────────────────────────────────────────────────────────────
// AUDIT LOG PAGE
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_audit_log_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'digages-role-manager' ) );
	}

	// Handle clear log
	if (
		isset( $_POST['digages_rm_clear_log_nonce'] ) &&
		wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['digages_rm_clear_log_nonce'] ) ), 'digages_rm_clear_log' )
	) {
		delete_option( 'digages_rm_audit_log' );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Audit log cleared.', 'digages-role-manager' ) . '</p></div>';
	}

	$logs     = get_option( 'digages_rm_audit_log', array() );
	$logs     = is_array( $logs ) ? array_reverse( $logs ) : array();

	// Filter
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$filter_action = isset( $_GET['filter_action'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_action'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$filter_user = isset( $_GET['filter_user'] ) ? absint( $_GET['filter_user'] ) : 0;

	if ( $filter_action ) {
		$logs = array_filter( $logs, function( $l ) use ( $filter_action ) {
			return strpos( $l['action'], $filter_action ) !== false;
		} );
	}
	if ( $filter_user ) {
		$logs = array_filter( $logs, function( $l ) use ( $filter_user ) {
			return (int) $l['user_id'] === $filter_user;
		} );
	}
	?>
	<div class="wrap digages-rm-wrap">
		<?php
		$digages_rm_page_title = __( 'Audit Log', 'digages-role-manager' );
		include DIGAGES_RM_DIR . 'includes/header2.php';
		?>

		<div class="digages-rm-card">
			<div class="digages-rm-audit-filters">
				<form method="get" action="">
					<input type="hidden" name="page" value="digages-rm-audit-log">
					<input type="text" name="filter_action" placeholder="<?php esc_attr_e( 'Filter by action...', 'digages-role-manager' ); ?>" value="<?php echo esc_attr( $filter_action ); ?>">
					<input type="number" name="filter_user" placeholder="<?php esc_attr_e( 'Filter by User ID...', 'digages-role-manager' ); ?>" value="<?php echo esc_attr( $filter_user ?: '' ); ?>" style="width:180px">
					<?php submit_button( __( 'Filter', 'digages-role-manager' ), 'secondary', 'filter_submit', false ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=digages-rm-audit-log' ) ); ?>" class="button"><?php esc_html_e( 'Reset', 'digages-role-manager' ); ?></a>
				</form>

				<form method="post" action="" style="margin-left:auto">
					<?php wp_nonce_field( 'digages_rm_clear_log', 'digages_rm_clear_log_nonce' ); ?>
					<button type="submit" class="button button-link-delete" onclick="return confirm('<?php esc_attr_e( 'Clear all audit log entries? This cannot be undone.', 'digages-role-manager' ); ?>')">
						<?php esc_html_e( 'Clear Log', 'digages-role-manager' ); ?>
					</button>
				</form>
			</div>

			<?php if ( $logs ) : ?>
			<table class="wp-list-table widefat fixed striped digages-rm-table">
				<thead>
					<tr>
						<th style="width:15%"><?php esc_html_e( 'Timestamp', 'digages-role-manager' ); ?></th>
						<th style="width:15%"><?php esc_html_e( 'User', 'digages-role-manager' ); ?></th>
						<th style="width:25%"><?php esc_html_e( 'Action', 'digages-role-manager' ); ?></th>
						<th style="width:35%"><?php esc_html_e( 'Context', 'digages-role-manager' ); ?></th>
						<th style="width:10%"><?php esc_html_e( 'IP', 'digages-role-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $logs as $log ) :
						$u = get_userdata( $log['user_id'] );
						$is_blocked = strpos( $log['action'], 'blocked' ) !== false;
					?>
					<tr class="<?php echo $is_blocked ? 'digages-rm-log--blocked' : ''; ?>">
						<td><?php echo esc_html( $log['timestamp'] ); ?></td>
						<td>
							<?php if ( $u ) : ?>
								<a href="<?php echo esc_url( get_edit_user_link( $log['user_id'] ) ); ?>"><?php echo esc_html( $u->user_login ); ?></a>
							<?php else : ?>
								<?php echo esc_html( '#' . $log['user_id'] ); ?>
							<?php endif; ?>
						</td>
						<td>
							<code class="<?php echo $is_blocked ? 'digages-rm-action--blocked' : ''; ?>">
								<?php echo esc_html( $log['action'] ); ?>
							</code>
						</td>
						<td><?php echo esc_html( $log['context'] ); ?></td>
						<td><code><?php echo esc_html( $log['ip'] ); ?></code></td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php else : ?>
				<p class="digages-rm-empty"><?php esc_html_e( 'No audit entries found.', 'digages-role-manager' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

// ─────────────────────────────────────────────────────────────────────────────
// SETTINGS PAGE
// ─────────────────────────────────────────────────────────────────────────────
function digages_role_manager_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'digages-role-manager' ) );
	}

	$alert_emails  = get_option( 'digages_rm_alert_emails', '' );
	$log_retention = get_option( 'digages_rm_log_retention', 500 );
	$enable_audit  = get_option( 'digages_rm_enable_audit', '1' );
	?>
	<div class="wrap digages-rm-wrap">
		<?php
		$digages_rm_page_title = __( 'Settings', 'digages-role-manager' );
		include DIGAGES_RM_DIR . 'includes/header2.php';
		?>

		<form method="post" action="">
			<?php wp_nonce_field( 'digages_rm_save_settings', 'digages_rm_settings_nonce' ); ?>

			<div class="digages-rm-card">
				<h2><?php esc_html_e( 'Alert Email Addresses', 'digages-role-manager' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Enter one or more email addresses separated by commas. These will receive alerts when a restricted action is attempted.', 'digages-role-manager' ); ?>
				</p>
				<br>
				<table class="form-table">
					<tr>
						<th><label for="alert_emails"><?php esc_html_e( 'Alert Emails', 'digages-role-manager' ); ?></label></th>
						<td>
							<input type="text" id="alert_emails" name="alert_emails"
								class="large-text"
								placeholder="email1@example.com,email2@example.com"
								value="<?php echo esc_attr( $alert_emails ); ?>">
							<p class="description"><?php esc_html_e( 'Separate multiple emails with commas.', 'digages-role-manager' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

			<div class="digages-rm-card">
				<h2><?php esc_html_e( 'Audit Log Settings', 'digages-role-manager' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><label for="enable_audit"><?php esc_html_e( 'Enable Audit Logging', 'digages-role-manager' ); ?></label></th>
						<td>
							<label>
								<input type="checkbox" id="enable_audit" name="enable_audit" value="1" <?php checked( $enable_audit, '1' ); ?>>
								<?php esc_html_e( 'Record audit log entries for all role-related actions', 'digages-role-manager' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th><label for="log_retention"><?php esc_html_e( 'Log Retention (entries)', 'digages-role-manager' ); ?></label></th>
						<td>
							<input type="number" id="log_retention" name="log_retention"
								min="50" max="10000" step="50"
								value="<?php echo esc_attr( $log_retention ); ?>"
								style="width:120px">
							<p class="description"><?php esc_html_e( 'Maximum number of audit log entries to keep. Older entries are pruned automatically.', 'digages-role-manager' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

			<div class="digages-rm-card">
				<h2><?php esc_html_e( 'Plugin Information', 'digages-role-manager' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Plugin Version', 'digages-role-manager' ); ?></th>
						<td><code><?php echo esc_html( DIGAGES_RM_VERSION ); ?></code></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Active Custom Roles', 'digages-role-manager' ); ?></th>
						<td><?php echo esc_html( count( digages_role_manager_get_roles() ) ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'WooCommerce', 'digages-role-manager' ); ?></th>
						<td>
							<?php if ( class_exists( 'WooCommerce' ) ) : ?>
								<span class="digages-rm-badge digages-rm-badge--active"><?php esc_html_e( 'Active - WooCommerce actions available', 'digages-role-manager' ); ?></span>
							<?php else : ?>
								<span class="digages-rm-badge digages-rm-badge--inactive"><?php esc_html_e( 'Not installed', 'digages-role-manager' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				</table>
			</div>

			<div class="digages-rm-submit-bar">
				<?php submit_button( __( 'Save Settings', 'digages-role-manager' ), 'primary large', 'submit', false ); ?>
			</div>
		</form>
	</div>
	<?php
}
