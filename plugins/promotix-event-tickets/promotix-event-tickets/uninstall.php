<?php
/**
 * Remove PromoTix connection data and cached events when the plugin is deleted.
 *
 * @package PromoTix_Embed
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'promotix_embed_sync_events' );
delete_option( 'promotix_embed_settings' );
delete_option( 'promotix_embed_connection' );
delete_option( 'promotix_embed_event_snapshot' );
delete_transient( 'promotix_embed_events_' . get_current_blog_id() );
