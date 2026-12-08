<?php
/**
 * @wordpress-plugin
 * Plugin Name:       Connect for Yeamazing
 * Plugin URI:
 * Description:       This is a WC addon to connect to yeamazing app
 * Version:           1.0.0
 * Author:            Yeamazing
 * Author URI:        https://yeamazing.com
 * Text Domain:       connect-yeamazing
 * Domain Path:       /languages
 * License: GPLv3
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 */

defined( 'ABSPATH' ) || die( 'Keep Silent' );

const YEAMCO_FILE = __FILE__;
define( 'YEAMCO_PATH', plugin_dir_path( YEAMCO_FILE ) );
define( 'YEAMCO_URL', plugins_url( '', YEAMCO_FILE ) );

require_once 'src/Init.php';
