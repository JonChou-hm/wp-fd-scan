<?php
/**
 * Lists stay in the database when this plugin is deleted.
 * Installing it again brings them back.
 *
 * @package InsightPricelist
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
