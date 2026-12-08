<?php
/**
 * Plugin Name:       Clearyvo Spell Checker
 * Plugin URI:        https://wordpress.clearyvo.com/checkers/spell-checker/
 * Description:       Finds spelling mistakes on every post and page with Hunspell dictionaries (US, UK, Canadian and Australian English), checked in your browser, and fixes them from one list.
 * Version:           0.4.4
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Clearyvo
 * Author URI:        https://clearyvo.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       clearyvo-spell-checker
 *
 * @package Clearyvo_Spell_Checker
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/family/loader.php';
require_once __DIR__ . '/includes/cv-bundled-modules.php';   // family 3.8.0: the checkers this plugin includes
require_once __DIR__ . '/includes/cv-ai-actions.php';         // family 3.8.0: actions for AI assistants, with undo
// Register this copy of the checker. On plugins_loaded the newest installed copy starts, once.
$GLOBALS['wpsitechecker_copies']['spell'][] = array(
	'version' => '0.4.4',
	'dir'     => __DIR__,
	'main'    => __FILE__,
	'in_core' => false,
	'boot'    => 'cvspl_boot',
	'files'   => array( 'includes/bootstrap.php' ),
);

add_action(
	'plugins_loaded',
	function () {
		wpsitechecker_boot_copy( 'spell', __FILE__ );
	},
	5
);

register_activation_hook(
	__FILE__,
	function () {
		if ( function_exists( 'wpsitechecker_family_boot' ) ) {
			wpsitechecker_family_boot();
		}
		wpsitechecker_boot_copy( 'spell', __FILE__ );
		if ( class_exists( 'CVSPL_Store', false ) ) {
			CVSPL_Store::install();
		}
	}
);
