<?php
/**
 * Runs when the plugin is deleted: removes the one saved setting.
 *
 * @package NPC
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'npc_lsn_settings' );
