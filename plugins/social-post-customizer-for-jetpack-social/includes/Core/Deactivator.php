<?php
/**
 * Plugin Deactivator
 *
 * Handles plugin deactivation.
 *
 * @package JetpackSocialPostCustomizer
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin Deactivator.
 */
final class Deactivator {
  
  /**
     * Deactivate plugin.
     *
     * @return void
     */
  public static function deactivate(): void {
    
    self::clear_scheduled_events();
    
    self::delete_transients();
    
    self::flush_rewrite_rules();
    
    /**
         * Fires after plugin deactivation.
         */
    do_action( 'jspc_deactivated' );
  }
  
  /**
     * Clear scheduled cron events.
     *
     * @return void
     */
  private static function clear_scheduled_events(): void {
    
    $events = array(
    'jspc_clean_logs',
    'jspc_clear_cache',
    'jspc_sync',
    );
    
    foreach ( $events as $event ) {
      
      while ( false !== ( $timestamp = wp_next_scheduled( $event ) ) ) {
        wp_unschedule_event( $timestamp, $event );
      }
    }
  }
  
  /**
     * Delete temporary transients.
     *
     * @return void
     */
  private static function delete_transients(): void {
    
    $transients = array(
    'jspc_preview_cache',
    'jspc_system_info',
    'jspc_plugin_check',
    );
    
    foreach ( $transients as $transient ) {
      delete_transient( $transient );
    }
  }
  
  /**
     * Flush rewrite rules.
     *
     * @return void
     */
  private static function flush_rewrite_rules(): void {
    
    flush_rewrite_rules();
  }
}