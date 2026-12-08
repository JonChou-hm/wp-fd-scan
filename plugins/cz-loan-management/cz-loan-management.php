<?php

/**
 * The plugin Main file
 *
 * This plugin use for loan management. This support user login ,user profile, new loan by user and 
 * user registration pages.This plugin also support user chat with admin.
 * Plugin support user notifications and loan list in frontend profile page.
 * In admin panel plugin support approve user, user list, loans ( approved,pending,complete ),
 * loan list by filter, notifications, chat system with users, add and edit currency, and edit loan periods ,
 * change currencies or loan periods status.This plugin give access to admin to approve a loan ,
 * edit loan details and edit user details also.
 *
 * @link              https://www.contriverz.com/
 * @since             1.0.0
 * @package           Cz_Loan_Management
 *
 * @wordpress-plugin
 * Plugin Name:       CZ Loan Management
 * Plugin URI:        https://www.contriverz.com/wordpress/
 * Description:       This plugin use for loan management.
 * Version:           1.1
 * Author:            Team Contriverz
 * Author URI:        https://www.contriverz.com/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       cz-loan-management
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}
/** Start set plugin path function **/
function Cz_loan_management_plugin_file_path(){
$currentfilpath = dirname(__FILE__).'/cz-loan-management.php';
return $currentfilpath;
}
/** Close set plugin path function **/

/**
 * Currently plugin version.
 * Start at version 1.0.0 and use SemVer - https://semver.org
 * Rename this for your plugin and update it as you release new versions.
 */
define( 'CZ_LOAN_MANAGEMENT_VERSION', '1.1' );

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-cz-loan-management-activator.php
 */
/*function activate_cz_loan_management() {
    require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ) .'includes/class-cz-loan-management-activator.php';
    $activator = new Cz_Loan_Management_Activator();
    $activator->activate();
}*/

function activate_cz_loan_management() {
	require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ) . 'includes/class-cz-loan-management-activator.php';
	Cz_Loan_Management_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-cz-loan-management-deactivator.php
 */
function deactivate_cz_loan_management() {
	require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ) . 'includes/class-cz-loan-management-deactivator.php';
	Cz_Loan_Management_Deactivator::deactivate();
}

register_activation_hook( Cz_loan_management_plugin_file_path(), 'activate_cz_loan_management' );
register_deactivation_hook( Cz_loan_management_plugin_file_path(), 'deactivate_cz_loan_management' );

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
 require plugin_dir_path( Cz_loan_management_plugin_file_path() ) . 'includes/class-cz-loan-management.php';

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function run_cz_loan_management() {

	$plugin = new Cz_Loan_Management();
	$plugin->run();

}
run_cz_loan_management();
