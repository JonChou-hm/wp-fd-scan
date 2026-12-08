<?php
/**
 * Uninstall: Benchnote stores no settings of its own. Projects and their fields are
 * your content, so they stay in the database, ready if you install Benchnote again.
 *
 * @package Benchnote
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
