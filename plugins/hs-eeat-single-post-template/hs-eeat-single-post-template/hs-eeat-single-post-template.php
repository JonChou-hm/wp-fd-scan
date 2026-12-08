<?php
/**
 * Plugin Name:       HS EEAT Single Post Template – Author Box, TOC & FAQ Schema
 * Plugin URI:        https://github.com/askhellosatya/hs-eeat-single-post-template
 * Description:       A clean single post template that builds reader trust: author box with credentials, sticky table of contents, FAQ, sources and E-E-A-T schema.
 * Version:           1.3.7
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Satyam Vishwakarma
 * Author URI:        https://hellosatya.com
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       hs-eeat-single-post-template
 * Domain Path:       /languages
 *
 * @package HelloSatya\EEATPostTemplate
 */

defined( 'ABSPATH' ) || exit;

// The release workflow keeps EEAT_PT_VERSION in sync with the Version header.
define( 'EEAT_PT_VERSION', '1.3.7' );
define( 'EEAT_PT_FILE', __FILE__ );
define( 'EEAT_PT_DIR_PATH', plugin_dir_path( __FILE__ ) );
define( 'EEAT_PT_DIR_URL', plugin_dir_url( __FILE__ ) );

// Loads HelloSatya\EEATPostTemplate\* classes from src/. No Composer needed at runtime.
require_once EEAT_PT_DIR_PATH . 'src/autoload.php';

register_activation_hook( __FILE__, array( 'HelloSatya\EEATPostTemplate\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'HelloSatya\EEATPostTemplate\Installer', 'deactivate' ) );
// Cleanup when the plugin is deleted lives in uninstall.php.

add_action( 'plugins_loaded', array( 'HelloSatya\EEATPostTemplate\Plugin', 'boot' ) );
