<?php
/**
 * Plugin Name: DonatePress - Donation, Crowdfunding and Fundraising Platform
 * Plugin URI: https://wordpress.org/plugins/donatepress
 * Description: Gutenberg block for donations. 
 * Author: DonatePress
 * Author URI: https://donatepress.com/
 * Version: 0.1
 * License: GPL2+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.txt
 *
 * @package CGB
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}



/**
 * Block Initializer.
 */
require_once plugin_dir_path( __FILE__ ) . 'src/init.php';
