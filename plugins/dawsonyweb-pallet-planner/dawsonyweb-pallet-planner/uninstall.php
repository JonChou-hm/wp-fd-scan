<?php
/**
 * Pallet plans and product carton profiles are retained intentionally.
 * Removing a warehouse tool must not silently destroy stored job records.
 * See readme.txt for export and permanent-removal instructions.
 *
 * @package DawsonyWebPalletPlanner
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
