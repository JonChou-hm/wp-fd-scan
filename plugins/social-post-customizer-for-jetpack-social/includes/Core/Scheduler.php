<?php
/**
 * Scheduler
 *
 * Manages WordPress Cron events for JSPC.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Core;

use JetpackSocialPostCustomizer\Repositories\LogRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Scheduler.
 */
final class Scheduler {

  private LogRepository $logs;
  private Cache $cache;

  public function __construct( LogRepository $logs, Cache $cache )
  {
    $this->logs  = $logs;
    $this->cache = $cache;
  }

  
  /**
     * Cron hook names.
     */
  public const HOOK_CLEAN_LOGS  = 'jspc_clean_logs';
  public const HOOK_CLEAR_CACHE = 'jspc_clear_cache';
  public const HOOK_SYNC        = 'jspc_sync';
  
  /**
     * Register scheduler hooks.
     *
     * @return void
     */
  public function register(): void {
    
    add_action(
    self::HOOK_CLEAN_LOGS,
    array( $this, 'cleanLogs' )
    );
    
    add_action(
    self::HOOK_CLEAR_CACHE,
    array( $this, 'clearCache' )
    );
    
    add_action(
    self::HOOK_SYNC,
    array( $this, 'sync' )
    );
  }
  
  /**
     * Schedule recurring events.
     *
     * @return void
     */
  public function activate(): void {
    
    $this->scheduleEvent(
    self::HOOK_CLEAN_LOGS,
    'daily'
    );
    
    $this->scheduleEvent(
    self::HOOK_CLEAR_CACHE,
    'hourly'
    );
    
    $this->scheduleEvent(
    self::HOOK_SYNC,
    'twicedaily'
    );
  }
  
  /**
     * Remove scheduled events.
     *
     * @return void
     */
  public function deactivate(): void {
    
    $this->unscheduleEvent( self::HOOK_CLEAN_LOGS );
    $this->unscheduleEvent( self::HOOK_CLEAR_CACHE );
    $this->unscheduleEvent( self::HOOK_SYNC );
  }
  
  /**
     * Clean old logs.
     *
     * @return void
     */
  public function cleanLogs(): void {
    $this->logs->prune();

    /**
     * Allow repositories/services to perform additional cleanup.
     */
    do_action( 'jspc_scheduler_clean_logs', $this );
  }
  /**
     * Clear plugin cache.
     *
     * @return void
     */
  public function clearCache(): void {
    $this->cache->flush();

    /**
     * Allow repositories/services to perform additional cache cleanup.
     */
    do_action( 'jspc_scheduler_clear_cache', $this );
  }
  /**
     * Synchronize plugin data.
     *
     * @return void
     */
  public function sync(): void {
    /**
     * No core sync operation exists in 3.0.0-LTS.
     * Keep the extension hook without inventing new behavior.
     */
    do_action( 'jspc_scheduler_sync', $this );
  }
  /**
     * Schedule a recurring event if not already scheduled.
     *
     * @param string $hook Hook name.
     * @param string $recurrence Cron recurrence.
     *
     * @return void
     */
  private function scheduleEvent(
  string $hook,
  string $recurrence
  ): void {
    
    if ( ! wp_next_scheduled( $hook ) ) {
      
      wp_schedule_event(
      time(),
      $recurrence,
      $hook
      );
    }
  }
  
  /**
     * Unschedule an event.
     *
     * @param string $hook Hook name.
     *
     * @return void
     */
  private function unscheduleEvent(
  string $hook
  ): void {
    
    $timestamp = wp_next_scheduled( $hook );
    
    if ( false !== $timestamp ) {
      
      wp_unschedule_event(
      $timestamp,
      $hook
      );
    }
  }
  
  /**
     * Determine whether an event is scheduled.
     *
     * @param string $hook Hook name.
     *
     * @return bool
     */
  public function isScheduled(
  string $hook
  ): bool {
    
    return false !== wp_next_scheduled( $hook );
  }
  
  /**
     * Get next scheduled timestamp.
     *
     * @param string $hook Hook name.
     *
     * @return int|null
     */
  public function nextRun(
  string $hook
  ): ?int {
    
    $timestamp = wp_next_scheduled( $hook );
    
    return false === $timestamp
    ? null
    : (int) $timestamp;
  }
}