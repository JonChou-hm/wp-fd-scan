<?php
/**
 * Deleting the plugin forgets the saved frame sets and its own settings. The frame
 * images stay in the Media Library, and pages keep their Quicky Scroll Blocks' content.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'quicky_scroll_frame_sets' );
delete_transient( 'quicky_scroll_welcome' );
