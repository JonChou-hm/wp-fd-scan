<?php
if (!defined('ABSPATH')) exit;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter


class Webnalytics_V3_Flow {

  const CRON_HOOK = 'webnalytics_v3_flow_aggregate';

  public static function init() {
    add_filter('cron_schedules', [__CLASS__, 'cron_schedules']);
    add_action(self::CRON_HOOK, [__CLASS__, 'cron']);

    // Ensure scheduled
    self::schedule();
  }

  public static function activate() {
    self::schedule(true);
  }

  public static function deactivate() {
    $ts = wp_next_scheduled(self::CRON_HOOK);
    while ($ts) {
      wp_unschedule_event($ts, self::CRON_HOOK);
      $ts = wp_next_scheduled(self::CRON_HOOK);
    }
    wp_clear_scheduled_hook(self::CRON_HOOK);
  }

  public static function cron_schedules($schedules) {
    if (!isset($schedules['webnalytics_10min'])) {
      $schedules['webnalytics_10min'] = [
        'interval' => 600,
        'display'  => __('Every 10 Minutes (Webnalytics)', 'webnalytics'),
      ];
    }
    return $schedules;
  }

  private static function schedule($force = false) {
    if ($force) {
      self::deactivate();
    }
    if (!wp_next_scheduled(self::CRON_HOOK)) {
      wp_schedule_event(time() + 120, 'webnalytics_10min', self::CRON_HOOK);
    }
  }

  public static function cron() {
    if (!class_exists('Webnalytics_V3_DB')) return;
    if (!defined('WEBNALYTICS_V3_VER')) return;

    // Avoid overlapping runs
    if (get_transient('webnalytics_v3_flow_lock')) return;
    set_transient('webnalytics_v3_flow_lock', 1, 20);

    try {
      self::aggregate_recent();
    } catch (\Throwable $e) {
      // Store last error for admin visibility
      update_option('webnalytics_v3_flow_last_error', $e->getMessage(), false);

    }

    delete_transient('webnalytics_v3_flow_lock');
  }

  /**
   * Build aggregated page->page edges from existing page_view events.
   * This prepares DB structure for Premium Sankey/Flow UI.
   *
   * Non-destructive: reads events and upserts into flow edges table.
   */
  public static function aggregate_recent($window_minutes = 30) {
    global $wpdb;

    $events  = $wpdb->prefix . Webnalytics_V3_DB::TABLE_EVENTS;
    $edges   = $wpdb->prefix . Webnalytics_V3_DB::TABLE_FLOW_EDGES;

    // Determine time window using last_run for incremental processing
    $now = time();
    $last = (int) get_option('webnalytics_v3_flow_last_run', 0);

    // First run: process last X minutes
    $from = $last ? max($last - 60, $now - ($window_minutes * 60)) : ($now - ($window_minutes * 60));

    // Convert to MySQL DATETIME strings (site timezone)
    $from_dt = gmdate('Y-m-d H:i:s', $from);
    $to_dt   = gmdate('Y-m-d H:i:s', $now);

    // Fetch page_view events in the range
    $prepared_sql = $wpdb->prepare(
      "SELECT id, session_id, page_path, created_at
       FROM $events
       WHERE event_name = %s
         AND created_at > %s
         AND created_at <= %s
         AND session_id IS NOT NULL
         AND session_id <> ''
         AND page_path IS NOT NULL
         AND page_path <> ''
       ORDER BY session_id ASC, created_at ASC, id ASC
       LIMIT 20000",
      'page_view', $from_dt, $to_dt
    );

    $rows = $wpdb->get_results( $prepared_sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $prepared_sql is prepared above.
    if (!$rows) {
      update_option('webnalytics_v3_flow_last_run', $now, false);
      return;
    }

    // Group by session
    $by_session = [];
    foreach ($rows as $r) {
      $sid = (string) $r['session_id'];
      if (!isset($by_session[$sid])) $by_session[$sid] = [];
      $by_session[$sid][] = $r;
    }

    // Aggregate edges
    $agg = []; // key => ['date_ymd'=>, 'from'=>, 'to'=>, 'sess'=>, 'ev'=>]
    foreach ($by_session as $sid => $events_rows) {
      $seen_session_edges = []; // per-session unique edge per day for count_sessions
      $n = count($events_rows);
      for ($i=0; $i < $n-1; $i++) {
        $from_row = $events_rows[$i];
        $to_row   = $events_rows[$i+1];

        $from_path = (string) $from_row['page_path'];
        $to_path   = (string) $to_row['page_path'];
        if ($from_path === '' || $to_path === '' || $from_path === $to_path) continue;

        $ts = strtotime($from_row['created_at']);
        if (!$ts) $ts = $now;
        $date_ymd = (int) gmdate('Ymd', $ts);

        $k = $date_ymd . '|' . $from_path . '|' . $to_path;

        if (!isset($agg[$k])) {
          $agg[$k] = [
            'date_ymd' => $date_ymd,
            'from' => $from_path,
            'to' => $to_path,
            'count_events' => 0,
            'count_sessions' => 0,
          ];
        }
        $agg[$k]['count_events']++;

        // session uniqueness per edge per day
        $sk = $date_ymd . '|' . $from_path . '|' . $to_path;
        if (!isset($seen_session_edges[$sk])) {
          $seen_session_edges[$sk] = 1;
          $agg[$k]['count_sessions']++;
        }
      }
    }

    if (!$agg) {
      update_option('webnalytics_v3_flow_last_run', $now, false);
      return;
    }

    // Batch upsert
    $values = [];
    $params = [];
    $updated_at = current_time('mysql');

    foreach ($agg as $row) {
      $from_md5 = md5($row['from']);
      $to_md5   = md5($row['to']);

      $values[] = "(%d, UNHEX(%s), UNHEX(%s), %s, %s, %s, %d, %d, %s)";
      $params[] = $row['date_ymd'];
      $params[] = $from_md5;
      $params[] = $to_md5;
      $params[] = $row['from'];
      $params[] = $row['to'];
      $params[] = 'pageview';
      $params[] = (int) $row['count_sessions'];
      $params[] = (int) $row['count_events'];
      $params[] = $updated_at;
    }

    // Build query
    $insert_sql = "INSERT INTO $edges
      (date_ymd, source_url_hash, target_url_hash, source_url_path, target_url_path, edge_type, count_sessions, count_events, updated_at)
      VALUES " . implode(',', $values) . "
      ON DUPLICATE KEY UPDATE
        count_sessions = count_sessions + VALUES(count_sessions),
        count_events   = count_events + VALUES(count_events),
        updated_at     = VALUES(updated_at),
        source_url_path = VALUES(source_url_path),
        target_url_path = VALUES(target_url_path)";

    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic VALUES list with placeholders; prepared via spread params.


    $prepared_sql = $wpdb->prepare( $insert_sql, ...$params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $insert_sql contains placeholders; prepared with spread params.
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $prepared_sql is prepared above.

    $wpdb->query( $prepared_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $prepared_sql is prepared above.

    update_option('webnalytics_v3_flow_last_run', $now, false);
    update_option('webnalytics_v3_flow_last_error', '', false);
  }
}

// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
