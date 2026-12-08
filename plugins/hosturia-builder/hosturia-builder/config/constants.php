<?php
/**
 * Plugin constants. Every fixed value used by more than one class lives here.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

define( 'HOSTURIA_BUILDER_VERSION', '1.5.2' );
define( 'HOSTURIA_BUILDER_PATH', plugin_dir_path( HOSTURIA_BUILDER_FILE ) );
define( 'HOSTURIA_BUILDER_URL', plugin_dir_url( HOSTURIA_BUILDER_FILE ) );

// Bump when the custom table structure changes (drives SchemaManager).
define( 'HOSTURIA_BUILDER_DB_VERSION', '3' );

// Bump when the document JSON format changes (drives the document migrator).
define( 'HOSTURIA_BUILDER_SCHEMA_VERSION', 1 );

// Set to true in wp-config.php to force debug logging regardless of the setting.
if ( ! defined( 'HOSTURIA_BUILDER_DEBUG' ) ) {
	define( 'HOSTURIA_BUILDER_DEBUG', false );
}
