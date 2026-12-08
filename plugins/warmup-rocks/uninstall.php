<?php
/** Remove plugin settings on uninstall. */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'warmup_rocks_hook_url' );
delete_option( 'warmup_rocks_auto_warm' );
delete_option( 'warmup_rocks_last_result' );
delete_option( 'warmup_rocks_installed_at' );
delete_option( 'warmup_rocks_review_state' );
wp_clear_scheduled_hook( 'warmup_rocks_trigger_warming' );
