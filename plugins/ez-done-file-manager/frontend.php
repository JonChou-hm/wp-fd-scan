<?php 

/*
Author: MS / Marius Schmitz / FD Frank Duran
Author URI: https://ez-done.com
*/

defined('ABSPATH') or die();
define( 'EZD_PLUGIN_DIR', untrailingslashit( dirname( __FILE__ ) ) );
define( 'EZD_PLUGIN_URL', untrailingslashit( plugins_url( '', __FILE__ ) ) );
define( 'EZD_PLUGIN_MODULES_DIR', EZD_PLUGIN_DIR );
class ezdoneAdmin{
	const PLUGIN_NAME = 'ezdonefilePlugin';
	
	public function __construct() {}

public function includeScripts() {
	}


}
add_action( 'admin_enqueue_scripts', 'includeScripts' );
?>
