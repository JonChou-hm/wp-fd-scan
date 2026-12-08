<?php
/**
 * Uninstall: delete the plugin's options, transients and user meta.
 *
 * @package TagDuck
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/autoload.php';

\TagDuck\Uninstaller::run();
