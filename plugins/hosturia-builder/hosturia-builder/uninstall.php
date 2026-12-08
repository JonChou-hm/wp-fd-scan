<?php
/**
 * Uninstall: removes all plugin data.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// "wp plugin uninstall --deactivate" has already loaded the plugin and its constants.
if ( ! defined( 'HOSTURIA_BUILDER_FILE' ) ) {
	define( 'HOSTURIA_BUILDER_FILE', __DIR__ . '/hosturia-builder.php' );
}

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/src/autoload.php';

\Hosturia\Builder\Core\Uninstaller::uninstall();
