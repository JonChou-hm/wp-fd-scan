<?php
/*
Plugin Name: GNA Send Post
Version: 0.9.2
Plugin URI: http://wordpress.org/plugins/gna-send-post/
Author: Chris Mok
Author URI: http://webgna.com/
Description: Automatically send or update when new post is created or modified.
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
Text Domain: gna-send-post
*/

if(!defined('ABSPATH'))exit; //Exit if accessed directly

include_once('gna-send-post-core.php');

register_activation_hook(__FILE__, array('GNA_SendPost', 'activate_handler'));		//activation hook
register_deactivation_hook(__FILE__, array('GNA_SendPost', 'deactivate_handler'));	//deactivation hook
