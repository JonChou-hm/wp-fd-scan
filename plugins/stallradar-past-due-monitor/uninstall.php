<?php
/**
 * Removal, for the build that ships without a licensing SDK.
 *
 * The SDK's after_uninstall hook does this job in the builds that bundle it,
 * and WordPress honours only one uninstall.php per plugin - so this file must
 * stand aside if a vendor directory is ever present alongside it.
 *
 * @package PastDueActions
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( file_exists( __DIR__ . '/freemius/start.php' ) ) {
	return;
}

require_once __DIR__ . '/includes/class-qwatch-uninstall.php';
QWATCH_Uninstall::run();
