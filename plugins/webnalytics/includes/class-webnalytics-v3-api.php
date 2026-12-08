<?php
if (!defined('ABSPATH')) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter


class Webnalytics_V3_API {

  public function __construct() {
    add_action('rest_api_init', [$this, 'routes']);
  }

  /**
   * Permission callback for REST export endpoints.
   *
   * Must be public (WP_REST_Server uses call_user_func()).
   * Return true on success, or WP_Error on failure.
   */
  public function verify_token(\WP_REST_Request $r) {
    $s = Webnalytics_V3_DB::settings();
    $expected = trim((string)($s['developer_token'] ?? ''));
    if ($expected === '') {
      return new \WP_Error('rest_forbidden', 'Developer token is not configured.', ['status' => 401]);
    }

    $auth = (string)$r->get_header('authorization');
    if (!$auth) {
      // Some servers normalize header casing.
      $auth = (string)$r->get_header('Authorization');
    }
    // Allow API key via X-API-Key header or api_key query param (handy for server-to-server).
    if (!$auth) {
      $xkey = (string)$r->get_header('x-api-key');
      if (!$xkey) $xkey = (string)$r->get_header('X-API-Key');
      if ($xkey) {
        $token = trim($xkey);
        if ($token === '' || !hash_equals($expected, $token)) {
          return new \WP_Error('rest_forbidden', 'Invalid API key.', ['status' => 401]);
        }
        update_option('webnalytics_v3_last_rest_access', current_time('mysql'));
        return true;
      }
      $qkey = (string)$r->get_param('api_key');
      if ($qkey) {
        $token = trim($qkey);
        if ($token === '' || !hash_equals($expected, $token)) {
          return new \WP_Error('rest_forbidden', 'Invalid API key.', ['status' => 401]);
        }
        update_option('webnalytics_v3_last_rest_access', current_time('mysql'));
        return true;
      }
    }

    if (!preg_match('/Bearer\s+(.+)/i', $auth, $m)) {
      return new \WP_Error('rest_forbidden', 'Missing Bearer token.', ['status' => 401]);
    }
    $token = trim($m[1]);
    if ($token === '' || !hash_equals($expected, $token)) {
      return new \WP_Error('rest_forbidden', 'Invalid token.', ['status' => 401]);
    }

    // Light footprint sync status: record the last successful REST access time.
    // This helps the Connect page show whether the app/developer is actively pulling data.
    update_option('webnalytics_v3_last_rest_access', current_time('mysql'));

    return true;
  }

  public function verify_admin(\WP_REST_Request $r) {
    if (!is_user_logged_in() || !current_user_can('manage_options')) {
      return new \WP_Error('rest_forbidden', 'Sorry, you are not allowed to access this resource.', ['status' => 403]);
    }
    return true;
  }

// ---------------- Cursor Pagination Helpers ----------------
private function cursor_decode($cursor) {
  if (!$cursor) return null;
  $raw = base64_decode((string)$cursor, true);
  if ($raw === false || $raw === '') return null;
  $data = json_decode($raw, true);
  if (!is_array($data) || !isset($data['v'])) return null;
  if ((int)$data['v'] !== 1) return null;
  return $data;
}

private function cursor_encode(array $data) {
  $data['v'] = 1;
  return base64_encode(wp_json_encode($data));
}

private function clamp_limit($limit, $def = 50, $max = 5000) {
  $limit = (int)$limit;
  if ($limit < 1) $limit = (int)$def;
  if ($limit > (int)$max) $limit = (int)$max;
  return $limit;
}


private function export_events_count($events, $from, $to) {
  global $wpdb;

  if ($from && $to) {
    return (int) $wpdb->get_var(
      $wpdb->prepare(
        "SELECT COUNT(*) FROM $events WHERE created_at >= %s AND created_at <= %s",
        $from . ' 00:00:00',
        $to . ' 23:59:59'
      )
    );
  }

  if ($from) {
    return (int) $wpdb->get_var(
      $wpdb->prepare(
        "SELECT COUNT(*) FROM $events WHERE created_at >= %s",
        $from . ' 00:00:00'
      )
    );
  }

  if ($to) {
    return (int) $wpdb->get_var(
      $wpdb->prepare(
        "SELECT COUNT(*) FROM $events WHERE created_at <= %s",
        $to . ' 23:59:59'
      )
    );
  }

  return (int) $wpdb->get_var("SELECT COUNT(*) FROM $events");
}

private function export_events_rows_by_page($events, $from, $to, $limit, $offset) {
  global $wpdb;

  if ($from && $to) {
    return $wpdb->get_results(
      $wpdb->prepare(
        "SELECT * FROM $events WHERE created_at >= %s AND created_at <= %s ORDER BY id ASC LIMIT %d OFFSET %d",
        $from . ' 00:00:00',
        $to . ' 23:59:59',
        (int) $limit,
        (int) $offset
      ),
      ARRAY_A
    );
  }

  if ($from) {
    return $wpdb->get_results(
      $wpdb->prepare(
        "SELECT * FROM $events WHERE created_at >= %s ORDER BY id ASC LIMIT %d OFFSET %d",
        $from . ' 00:00:00',
        (int) $limit,
        (int) $offset
      ),
      ARRAY_A
    );
  }

  if ($to) {
    return $wpdb->get_results(
      $wpdb->prepare(
        "SELECT * FROM $events WHERE created_at <= %s ORDER BY id ASC LIMIT %d OFFSET %d",
        $to . ' 23:59:59',
        (int) $limit,
        (int) $offset
      ),
      ARRAY_A
    );
  }

  return $wpdb->get_results(
    $wpdb->prepare(
      "SELECT * FROM $events ORDER BY id ASC LIMIT %d OFFSET %d",
      (int) $limit,
      (int) $offset
    ),
    ARRAY_A
  );
}

private function export_events_rows_by_since($events, $from, $to, $since_id, $limit) {
  global $wpdb;

  if ($from && $to) {
    return $wpdb->get_results(
      $wpdb->prepare(
        "SELECT * FROM $events WHERE id > %d AND created_at >= %s AND created_at <= %s ORDER BY id ASC LIMIT %d",
        (int) $since_id,
        $from . ' 00:00:00',
        $to . ' 23:59:59',
        (int) $limit
      ),
      ARRAY_A
    );
  }

  if ($from) {
    return $wpdb->get_results(
      $wpdb->prepare(
        "SELECT * FROM $events WHERE id > %d AND created_at >= %s ORDER BY id ASC LIMIT %d",
        (int) $since_id,
        $from . ' 00:00:00',
        (int) $limit
      ),
      ARRAY_A
    );
  }

  if ($to) {
    return $wpdb->get_results(
      $wpdb->prepare(
        "SELECT * FROM $events WHERE id > %d AND created_at <= %s ORDER BY id ASC LIMIT %d",
        (int) $since_id,
        $to . ' 23:59:59',
        (int) $limit
      ),
      ARRAY_A
    );
  }

  return $wpdb->get_results(
    $wpdb->prepare(
      "SELECT * FROM $events WHERE id > %d ORDER BY id ASC LIMIT %d",
      (int) $since_id,
      (int) $limit
    ),
    ARRAY_A
  );
}

private function export_sessions_count($sessions, $from, $to) {
  global $wpdb;

  if ($from && $to) {
    return (int) $wpdb->get_var(
      $wpdb->prepare(
        "SELECT COUNT(*) FROM $sessions WHERE last_seen >= %s AND last_seen <= %s",
        $from . ' 00:00:00',
        $to . ' 23:59:59'
      )
    );
  }

  if ($from) {
    return (int) $wpdb->get_var(
      $wpdb->prepare(
        "SELECT COUNT(*) FROM $sessions WHERE last_seen >= %s",
        $from . ' 00:00:00'
      )
    );
  }

  if ($to) {
    return (int) $wpdb->get_var(
      $wpdb->prepare(
        "SELECT COUNT(*) FROM $sessions WHERE last_seen <= %s",
        $to . ' 23:59:59'
      )
    );
  }

  return (int) $wpdb->get_var("SELECT COUNT(*) FROM $sessions");
}

private function export_sessions_rows_by_page($sessions, $from, $to, $limit, $offset) {
  global $wpdb;

  if ($from && $to) {
    return $wpdb->get_results(
      $wpdb->prepare(
        "SELECT * FROM $sessions WHERE last_seen >= %s AND last_seen <= %s ORDER BY last_seen ASC, session_id ASC LIMIT %d OFFSET %d",
        $from . ' 00:00:00',
        $to . ' 23:59:59',
        (int) $limit,
        (int) $offset
      ),
      ARRAY_A
    );
  }

  if ($from) {
    return $wpdb->get_results(
      $wpdb->prepare(
        "SELECT * FROM $sessions WHERE last_seen >= %s ORDER BY last_seen ASC, session_id ASC LIMIT %d OFFSET %d",
        $from . ' 00:00:00',
        (int) $limit,
        (int) $offset
      ),
      ARRAY_A
    );
  }

  if ($to) {
    return $wpdb->get_results(
      $wpdb->prepare(
        "SELECT * FROM $sessions WHERE last_seen <= %s ORDER BY last_seen ASC, session_id ASC LIMIT %d OFFSET %d",
        $to . ' 23:59:59',
        (int) $limit,
        (int) $offset
      ),
      ARRAY_A
    );
  }

  return $wpdb->get_results(
    $wpdb->prepare(
      "SELECT * FROM $sessions ORDER BY last_seen ASC, session_id ASC LIMIT %d OFFSET %d",
      (int) $limit,
      (int) $offset
    ),
    ARRAY_A
  );
}

private function export_sessions_rows_by_cursor($sessions, $from, $to, $cur_last_seen, $cur_sid, $limit) {
  global $wpdb;

  if ($cur_last_seen && $cur_sid) {
    if ($from && $to) {
      return $wpdb->get_results(
        $wpdb->prepare(
          "SELECT * FROM $sessions WHERE last_seen >= %s AND last_seen <= %s AND (last_seen > %s OR (last_seen = %s AND session_id > %s)) ORDER BY last_seen ASC, session_id ASC LIMIT %d",
          $from . ' 00:00:00',
          $to . ' 23:59:59',
          $cur_last_seen,
          $cur_last_seen,
          $cur_sid,
          (int) $limit
        ),
        ARRAY_A
      );
    }

    if ($from) {
      return $wpdb->get_results(
        $wpdb->prepare(
          "SELECT * FROM $sessions WHERE last_seen >= %s AND (last_seen > %s OR (last_seen = %s AND session_id > %s)) ORDER BY last_seen ASC, session_id ASC LIMIT %d",
          $from . ' 00:00:00',
          $cur_last_seen,
          $cur_last_seen,
          $cur_sid,
          (int) $limit
        ),
        ARRAY_A
      );
    }

    if ($to) {
      return $wpdb->get_results(
        $wpdb->prepare(
          "SELECT * FROM $sessions WHERE last_seen <= %s AND (last_seen > %s OR (last_seen = %s AND session_id > %s)) ORDER BY last_seen ASC, session_id ASC LIMIT %d",
          $to . ' 23:59:59',
          $cur_last_seen,
          $cur_last_seen,
          $cur_sid,
          (int) $limit
        ),
        ARRAY_A
      );
    }

    return $wpdb->get_results(
      $wpdb->prepare(
        "SELECT * FROM $sessions WHERE (last_seen > %s OR (last_seen = %s AND session_id > %s)) ORDER BY last_seen ASC, session_id ASC LIMIT %d",
        $cur_last_seen,
        $cur_last_seen,
        $cur_sid,
        (int) $limit
      ),
      ARRAY_A
    );
  }

  return $this->export_sessions_rows_by_page($sessions, $from, $to, $limit, 0);
}


private function envelope($items, $next_cursor, $limit, $meta = [], $request = null, $totalRecords = null, $filteredCount = null) {
  // Default envelope: Laravel-style with cursor pagination.
  // Legacy/previous format can be requested via ?legacy=1
  $req = $request instanceof \WP_REST_Request ? $request : null;
  $legacy = $req ? (bool)$req->get_param('legacy') : false;

  // Prevent caching of API responses (avoid defining global cache constants).
  nocache_headers();

  if ($legacy) {
    $resp = new \WP_REST_Response([
      'items' => $items,
      'next_cursor' => $next_cursor,
      'has_more' => !empty($next_cursor),
      'count' => is_array($items) ? count($items) : 0,
      'limit' => (int)$limit,
      'meta' => (object)$meta,
      'rows' => $items,
    ], 200);
    $this->apply_nocache_headers($resp);
    $resp->header('X-Webnalytics-Envelope', 'legacy');
    $resp->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    $resp->header('Pragma', 'no-cache');
    return $resp;
  }

  $route = $req ? (string)$req->get_route() : '';
  $is_export = $req && (strpos($route, '/export/') !== false);

  $items_count = is_array($items) ? count($items) : 0;
  if ($totalRecords === null) $totalRecords = $items_count;
  if ($filteredCount === null) $filteredCount = $totalRecords;

  // Compute offset/page from cursor (preferred) or page param.
  $page = (int)($req ? $req->get_param('page') : 0);
  $offset = 0;
  $cur = $req ? $this->cursor_decode($req->get_param('cursor')) : null;
  if (is_array($cur) && isset($cur['offset'])) {
    $offset = (int)$cur['offset'];
  } elseif ($page > 0) {
    $offset = max(0, ($page - 1) * (int)$limit);
  }

  // Previous cursor derived from current offset (best-effort).
  $prev_cursor = '';
  if ($offset > 0) {
    $prev_cursor = $this->cursor_encode(['offset' => max(0, $offset - (int)$limit)]);
  }

  // Export endpoints: remove draw + recordsFiltered. Provide fetched/remaining counts for pagination UX.
  if ($is_export) {
    $recordsFetched = (int)min((int)$totalRecords, max(0, $offset) + $items_count);
    $recordsRemaining = (int)max(0, (int)$totalRecords - $recordsFetched);
    $has_more = !empty($next_cursor) ? true : ($recordsRemaining > 0);

    $resp = new \WP_REST_Response([
      'success' => true,
      'message' => 'Records fetched successfully.',
      'data' => [
        'recordsTotal' => (int)$totalRecords,
        'recordsFetched' => (int)$recordsFetched,
        'recordsRemaining' => (int)$recordsRemaining,

        // Pagination info MUST be inside data (requested by client app).
        'has_more' => (bool)$has_more,
        'next_cursor' => (string)$next_cursor,
        'prev_cursor' => (string)$prev_cursor,
        'limit' => (int)$limit,
        'offset' => (int)$offset,
        'page' => (int)$page,

        'records' => $items,
      ],
      'errors' => null,
    ], 200);

    // Keep headers for backward compatibility.
    $resp->header('X-Webnalytics-Next-Cursor', (string)$next_cursor);
    $resp->header('X-Webnalytics-Prev-Cursor', (string)$prev_cursor);
    $resp->header('X-Webnalytics-Has-More', $has_more ? '1' : '0');
    $resp->header('X-Webnalytics-Limit', (string)(int)$limit);
    $resp->header('X-Webnalytics-Total', (string)(int)$totalRecords);
    $resp->header('X-Webnalytics-Fetched', (string)(int)$recordsFetched);
    $resp->header('X-Webnalytics-Remaining', (string)(int)$recordsRemaining);
    $resp->header('X-Webnalytics-Offset', (string)(int)$offset);
    if ($page > 0) $resp->header('X-Webnalytics-Page', (string)(int)$page);
    if (!empty($meta)) {
      $resp->header('X-Webnalytics-Meta', base64_encode(wp_json_encode($meta)));
    }

    $this->apply_nocache_headers($resp);
    $resp->header('X-Webnalytics-Envelope', 'export');
    return $resp;
  }

  // Default endpoints (non-export): keep draw + recordsFiltered.
  $draw = $req ? (int)$req->get_param('draw') : 0;
  $has_more = !empty($next_cursor);

  $resp = new \WP_REST_Response([
    'success' => true,
    'message' => 'Records fetched successfully.',
    'data' => [
      'draw' => (int)$draw,
      'recordsTotal' => (int)$totalRecords,
      'recordsFiltered' => (int)$filteredCount,

      // Pagination info inside data (requested by client app).
      'has_more' => (bool)$has_more,
      'next_cursor' => (string)$next_cursor,
      'prev_cursor' => (string)$prev_cursor,
      'limit' => (int)$limit,
      'offset' => (int)$offset,
      'page' => (int)$page,

      'records' => $items,
    ],
    'errors' => null,
  ], 200);

  // Keep headers for backward compatibility.
  $resp->header('X-Webnalytics-Next-Cursor', (string)$next_cursor);
  $resp->header('X-Webnalytics-Prev-Cursor', (string)$prev_cursor);
  $resp->header('X-Webnalytics-Has-More', $has_more ? '1' : '0');
  $resp->header('X-Webnalytics-Limit', (string)(int)$limit);
  $resp->header('X-Webnalytics-Total', (string)(int)$totalRecords);
  $resp->header('X-Webnalytics-Filtered', (string)(int)$filteredCount);
  $resp->header('X-Webnalytics-Draw', (string)(int)$draw);
  if (!empty($meta)) {
    $resp->header('X-Webnalytics-Meta', base64_encode(wp_json_encode($meta)));
  }

  $this->apply_nocache_headers($resp);
  $resp->header('X-Webnalytics-Envelope', 'laravel');
  return $resp;
}



private function apply_nocache_headers(\WP_REST_Response $resp) {
  $resp->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
  $resp->header('Pragma', 'no-cache');
  $resp->header('Expires', '0');
  $resp->header('X-Robots-Tag', 'noindex, nofollow');
}

private function safe_count_from_subquery($subquery_sql, $args = []) {
  global $wpdb;
  $sql = "SELECT COUNT(*) FROM ( $subquery_sql ) c";
  if (!empty($args)) {
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Wrapper query string is dynamic but is prepared with spread args.
    return (int)$wpdb->get_var( $wpdb->prepare( $sql, ...$args ) );
  }
  /* phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter */
  return (int) $wpdb->get_var( $sql );
}

public function routes() {
    register_rest_route('webnalytics/v3', '/summary', [
      'methods'=>'GET','callback'=>[$this,'summary'],'permission_callback'=>[$this,'verify_token']
    ]);

    // Info endpoint (install time + data collection start)
    register_rest_route('webnalytics/v3', '/info', [
      'methods'=>'GET','callback'=>[$this,'info'],'permission_callback'=>[$this,'verify_token']
    ]);
	    // Response headers are applied per-response in envelope()/apply_nocache_headers().
register_rest_route('webnalytics/v3', '/pages', [
      'methods'=>'GET','callback'=>[$this,'pages'],'permission_callback'=>[$this,'verify_token']
    ]);
    register_rest_route('webnalytics/v3', '/referrers', [
      'methods'=>'GET','callback'=>[$this,'referrers'],'permission_callback'=>[$this,'verify_token']
    ]);
    register_rest_route('webnalytics/v3', '/funnels', [
      'methods'=>'GET','callback'=>[$this,'funnels'],'permission_callback'=>[$this,'verify_token']
    ]);
    register_rest_route('webnalytics/v3', '/realtime', [
      'methods'=>'GET','callback'=>[$this,'realtime'],'permission_callback'=>[$this,'verify_token']
    ]);
    register_rest_route('webnalytics/v3', '/admin/realtime', [
      'methods'=>'GET','callback'=>[$this,'realtime_admin'],'permission_callback'=>[$this,'verify_admin']
    ]);

// -------- Paginated endpoints (cursor-based) --------
register_rest_route('webnalytics/v3', '/geo', [
  'methods'=>'GET','callback'=>[$this,'geo'],'permission_callback'=>[$this,'verify_token']
]);
register_rest_route('webnalytics/v3', '/devices', [
  'methods'=>'GET','callback'=>[$this,'devices'],'permission_callback'=>[$this,'verify_token']
]);
register_rest_route('webnalytics/v3', '/search-terms', [
  'methods'=>'GET','callback'=>[$this,'search_terms'],'permission_callback'=>[$this,'verify_token']
]);
register_rest_route('webnalytics/v3', '/heatmap/clicks', [
  'methods'=>'GET','callback'=>[$this,'heatmap_clicks'],'permission_callback'=>[$this,'verify_token']
]);
register_rest_route('webnalytics/v3', '/heatmap/elements', [
  'methods'=>'GET','callback'=>[$this,'heatmap_elements'],'permission_callback'=>[$this,'verify_token']
]);



    // -------- Read-only export endpoints (Developer Token) --------
    register_rest_route('webnalytics/v3', '/export/meta', [
      'methods' => 'GET',
      'callback' => [$this, 'export_meta'],
      'permission_callback' => [$this, 'verify_token'],
    ]);

    register_rest_route('webnalytics/v3', '/export/events', [
      'methods' => 'GET',
      'callback' => [$this, 'export_events'],
      'permission_callback' => [$this, 'verify_token'],
    ]);

    register_rest_route('webnalytics/v3', '/export/sessions', [
      'methods' => 'GET',
      'callback' => [$this, 'export_sessions'],
      'permission_callback' => [$this, 'verify_token'],
    ]);

    register_rest_route('webnalytics/v3', '/export/pages', [
      'methods' => 'GET',
      'callback' => [$this, 'export_pages'],
      'permission_callback' => [$this, 'verify_token'],
    ]);

    register_rest_route('webnalytics/v3', '/export/referrers', [
      'methods' => 'GET',
      'callback' => [$this, 'export_referrers'],
      'permission_callback' => [$this, 'verify_token'],
    ]);

    register_rest_route('webnalytics/v3', '/export/devices', [
      'methods' => 'GET',
      'callback' => [$this, 'export_devices'],
      'permission_callback' => [$this, 'verify_token'],
    ]);

    register_rest_route('webnalytics/v3', '/export/geo', [
      'methods' => 'GET',
      'callback' => [$this, 'export_geo'],
      'permission_callback' => [$this, 'verify_token'],
    ]);

    register_rest_route('webnalytics/v3', '/export/funnels', [
      'methods' => 'GET',
      'callback' => [$this, 'funnels'],
      'permission_callback' => [$this, 'verify_token'],
    ]);

    // Sankey / Journey export (page -> page edges)
    


register_rest_route('webnalytics/v3', '/export/heatmap_clicks', [
  'methods' => 'GET',
  'callback' => [$this, 'heatmap_clicks'],
  'permission_callback' => [$this, 'verify_token'],
]);

register_rest_route('webnalytics/v3', '/export/heatmap_elements', [
  'methods' => 'GET',
  'callback' => [$this, 'heatmap_elements'],
  'permission_callback' => [$this, 'verify_token'],
]);

register_rest_route('webnalytics/v3', '/export/flow', [
      'methods' => 'GET',
      'callback' => [$this, 'export_flow'],
      'permission_callback' => [$this, 'verify_token'],
    ]);

    register_rest_route('webnalytics/v3', '/export/orders', [
      'methods' => 'GET',
      'callback' => [$this, 'export_orders'],
      'permission_callback' => [$this, 'verify_token'],
    ]);

    register_rest_route('webnalytics/v3', '/export/search-terms', [
      'methods' => 'GET',
      'callback' => [$this, 'export_search_terms'],
      'permission_callback' => [$this, 'verify_token'],
    ]);
  }

  private function range(\WP_REST_Request $r) {
    $start = sanitize_text_field($r->get_param('start') ?: '');
    $end   = sanitize_text_field($r->get_param('end') ?: '');
    if (!$start || !$end) {
      $days = (int)($r->get_param('days') ?: 30);
      if (!in_array($days,[1,7,14,30,90],true)) $days=30;
      $end = gmdate('Y-m-d');
      $start = gmdate('Y-m-d', time() - ($days*DAY_IN_SECONDS));
    }
    return [$start.' 00:00:00', $end.' 23:59:59'];
  }

  public function summary(\WP_REST_Request $r) {
    global $wpdb;
    [$start,$end] = $this->range($r);
    $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);
    $events   = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_EVENTS);

    $visitors = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $sessions WHERE last_seen BETWEEN %s AND %s", $start,$end));
    $views    = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $events WHERE event_name='page_view' AND created_at BETWEEN %s AND %s", $start,$end));
    $avg_dur  = (int)$wpdb->get_var($wpdb->prepare("SELECT IFNULL(AVG(engaged_seconds),0) FROM $sessions WHERE last_seen BETWEEN %s AND %s", $start,$end));
    $bounce   = (float)$wpdb->get_var($wpdb->prepare("SELECT IFNULL(AVG(is_bounce),0)*100 FROM $sessions WHERE last_seen BETWEEN %s AND %s", $start,$end));

    $payload = [
      'start'=>$start,'end'=>$end,
      'visitors'=>$visitors,
      'sessions'=>$visitors,
      'views'=>$views,
      'avg_session_duration_sec'=>$avg_dur,
      'bounce_rate'=>$bounce,
      'views_per_session'=>$visitors>0? round($views/max(1,$visitors),2):0
    ];
    return $this->envelope([$payload], null, 1, ['from'=>$start,'to'=>$end,'type'=>'summary'], $r, 1, 1);
  }

  
public function pages(\WP_REST_Request $r) {
  global $wpdb;
  [$start,$end] = $this->range($r);
  $events = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_EVENTS);

  $limit = $this->clamp_limit($r->get_param('limit'), 50, 5000);
  $cursor = $this->cursor_decode($r->get_param('cursor'));
  $offset = (is_array($cursor) && isset($cursor['offset'])) ? (int)$cursor['offset'] : 0;
  $offset = $cursor ? (int)($cursor['offset'] ?? 0) : 0;
  $cur_views = $cursor ? (int)($cursor['views'] ?? 0) : null;
  $cur_key = $cursor ? (string)($cursor['key'] ?? '') : null;

  // Paginated aggregate: ORDER BY views DESC, page_path ASC
  $base = "
    SELECT page_path,
           MAX(page_type) AS page_type,
           COUNT(CASE WHEN event_name='page_view' THEN 1 END) AS views,
           COUNT(DISTINCT session_id) AS visitors,
           AVG(CASE WHEN event_name='page_engagement' THEN engaged_seconds ELSE NULL END) AS avg_engaged
    FROM $events
    WHERE created_at BETWEEN %s AND %s
      AND event_name IN ('page_view','page_engagement')
      AND page_path <> ''
    GROUP BY page_path
  ";

  $sql = "SELECT * FROM ( $base ) t";
  $args = [$start, $end];

  if ($cursor && $cur_key !== null) {
    $sql .= " WHERE (t.views < %d OR (t.views = %d AND t.page_path > %s))";
    $args[] = $cur_views;
    $args[] = $cur_views;
    $args[] = $cur_key;
  }

  $sql .= " ORDER BY t.views DESC, t.page_path ASC LIMIT %d";
  $args[] = $limit + 1;

  // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic query string is prepared via spread args.
  $rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A);

  $has_more = count($rows) > $limit;
  if ($has_more) array_pop($rows);

  $next_cursor = null;
  if ($has_more && !empty($rows)) {
    $last = end($rows);
    $next_cursor = $this->cursor_encode([
      'views' => (int)$last['views'],
      'key' => (string)$last['page_path'],
          'offset' => (int)($offset + count($rows)),
    ]);
}

  $total = $this->safe_count_from_subquery($base, [$start,$end]);

  return $this->envelope($rows, $next_cursor, $limit, ['from'=>$start,'to'=>$end,'sort'=>'views_desc'], $r, $total, $total);
}


  
public function referrers(\WP_REST_Request $r) {
  global $wpdb;
  [$start,$end] = $this->range($r);
  $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);

  $limit = $this->clamp_limit($r->get_param('limit'), 50, 5000);
  $cursor = $this->cursor_decode($r->get_param('cursor'));
  $offset = $cursor ? (int)($cursor['offset'] ?? 0) : 0;
  $cur_sessions = $cursor ? (int)($cursor['sessions'] ?? 0) : null;
  $cur_key = $cursor ? (string)($cursor['key'] ?? '') : null;

  $base = "
    SELECT ref_domain AS ref_domain, COUNT(*) AS sessions
    FROM $sessions
    WHERE last_seen BETWEEN %s AND %s AND ref_domain <> ''
    GROUP BY ref_domain
  ";

  $sql = "SELECT * FROM ( $base ) t";
  $args = [$start, $end];

  if ($cursor && $cur_key !== null) {
    $sql .= " WHERE (t.sessions < %d OR (t.sessions = %d AND t.ref_domain > %s))";
    $args[] = $cur_sessions;
    $args[] = $cur_sessions;
    $args[] = $cur_key;
  }
  $sql .= " ORDER BY t.sessions DESC, t.ref_domain ASC LIMIT %d";
  $args[] = $limit + 1;

  // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic query string is prepared via spread args.
  $rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A);

  $has_more = count($rows) > $limit;
  if ($has_more) array_pop($rows);

  $next_cursor = null;
  if ($has_more && !empty($rows)) {
    $last = end($rows);
    $next_cursor = $this->cursor_encode([
      'sessions' => (int)$last['sessions'],
      'key' => (string)$last['ref_domain'],
    ]);
  }

  $total = $this->safe_count_from_subquery($base, [$start,$end]);

  return $this->envelope($rows, $next_cursor, $limit, ['from'=>$start,'to'=>$end,'sort'=>'sessions_desc'], $r, $total, $total);
}




public function geo(\WP_REST_Request $r) {
  global $wpdb;
  [$start,$end] = $this->range($r);
  $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);

  $limit = $this->clamp_limit($r->get_param('limit'), 50, 5000);
  $cursor = $this->cursor_decode($r->get_param('cursor'));
  $offset = $cursor ? (int)($cursor['offset'] ?? 0) : 0;
  $cur_sessions = $cursor ? (int)($cursor['sessions'] ?? 0) : null;
  $cur_key = $cursor ? (string)($cursor['key'] ?? '') : null;

  $base = "
    SELECT country AS country, COUNT(*) AS sessions
    FROM $sessions
    WHERE last_seen BETWEEN %s AND %s AND country <> '' AND country IS NOT NULL
    GROUP BY country
  ";

  $sql = "SELECT * FROM ( $base ) t";
  $args = [$start, $end];

  if ($cursor && $cur_key !== null) {
    $sql .= " WHERE (t.sessions < %d OR (t.sessions = %d AND t.country > %s))";
    $args[] = $cur_sessions;
    $args[] = $cur_sessions;
    $args[] = $cur_key;
  }

  $sql .= " ORDER BY t.sessions DESC, t.country ASC LIMIT %d";
  $args[] = $limit + 1;

  // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic query string is prepared via spread args.
  $rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A);

  $has_more = count($rows) > $limit;
  if ($has_more) array_pop($rows);

  $next_cursor = null;
  if ($has_more && !empty($rows)) {
    $last = end($rows);
    $next_cursor = $this->cursor_encode([
      'sessions' => (int)$last['sessions'],
      'key' => (string)$last['country'],
    ]);
  }

  $total = $this->safe_count_from_subquery($base, [$start,$end]);

  return $this->envelope($rows, $next_cursor, $limit, ['from'=>$start,'to'=>$end,'sort'=>'sessions_desc'], $r, $total, $total);
}

public function devices(\WP_REST_Request $r) {
  global $wpdb;
  [$start,$end] = $this->range($r);
  $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);

  $limit = $this->clamp_limit($r->get_param('limit'), 50, 5000);
  $cursor = $this->cursor_decode($r->get_param('cursor'));
  $offset = $cursor ? (int)($cursor['offset'] ?? 0) : 0;
  $cur_sessions = $cursor ? (int)($cursor['sessions'] ?? 0) : null;
  $cur_key = $cursor ? (string)($cursor['key'] ?? '') : null;

  $base = "
    SELECT device AS device, COUNT(*) AS sessions
    FROM $sessions
    WHERE last_seen BETWEEN %s AND %s AND device <> '' AND device IS NOT NULL
    GROUP BY device
  ";

  $sql = "SELECT * FROM ( $base ) t";
  $args = [$start, $end];

  if ($cursor && $cur_key !== null) {
    $sql .= " WHERE (t.sessions < %d OR (t.sessions = %d AND t.device > %s))";
    $args[] = $cur_sessions;
    $args[] = $cur_sessions;
    $args[] = $cur_key;
  }

  $sql .= " ORDER BY t.sessions DESC, t.device ASC LIMIT %d";
  $args[] = $limit + 1;

  // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic query string is prepared via spread args.
  $rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A);

  $has_more = count($rows) > $limit;
  if ($has_more) array_pop($rows);

  $next_cursor = null;
  if ($has_more && !empty($rows)) {
    $last = end($rows);
    $next_cursor = $this->cursor_encode([
      'sessions' => (int)$last['sessions'],
      'key' => (string)$last['device'],
    ]);
  }

  $total = $this->safe_count_from_subquery($base, [$start,$end]);

  return $this->envelope($rows, $next_cursor, $limit, ['from'=>$start,'to'=>$end,'sort'=>'sessions_desc'], $r, $total, $total);
}

public function search_terms(\WP_REST_Request $r) {
  global $wpdb;
  [$start,$end] = $this->range($r);
  $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);

  $limit = $this->clamp_limit($r->get_param('limit'), 50, 5000);

  $col = $wpdb->get_var("SHOW COLUMNS FROM $sessions LIKE 'search_term'");
  if (!$col) {
    return $this->envelope([], null, $limit, ['note' => 'search_term column not present in sessions table']);
  }

  $cursor = $this->cursor_decode($r->get_param('cursor'));
  $offset = $cursor ? (int)($cursor['offset'] ?? 0) : 0;
  $cur_sessions = $cursor ? (int)($cursor['sessions'] ?? 0) : null;
  $cur_key = $cursor ? (string)($cursor['key'] ?? '') : null;

  $base = "
    SELECT search_term AS term, COUNT(*) AS sessions
    FROM $sessions
    WHERE last_seen BETWEEN %s AND %s AND search_term <> '' AND search_term IS NOT NULL
    GROUP BY search_term
  ";

  $sql = "SELECT * FROM ( $base ) t";
  $args = [$start, $end];

  if ($cursor && $cur_key !== null) {
    $sql .= " WHERE (t.sessions < %d OR (t.sessions = %d AND t.term > %s))";
    $args[] = $cur_sessions;
    $args[] = $cur_sessions;
    $args[] = $cur_key;
  }

  $sql .= " ORDER BY t.sessions DESC, t.term ASC LIMIT %d";
  $args[] = $limit + 1;

  // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic query string is prepared via spread args.
  $rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A);

  $has_more = count($rows) > $limit;
  if ($has_more) array_pop($rows);

  $next_cursor = null;
  if ($has_more && !empty($rows)) {
    $last = end($rows);
    $next_cursor = $this->cursor_encode([
      'sessions' => (int)$last['sessions'],
      'key' => (string)$last['term'],
    ]);
  }

  $total = $this->safe_count_from_subquery($base, [$start,$end]);

  return $this->envelope($rows, $next_cursor, $limit, ['from'=>$start,'to'=>$end,'sort'=>'sessions_desc'], $r, $total, $total);
}

public function heatmap_clicks(\WP_REST_Request $r) {
  global $wpdb;
  $clicks = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_CLICKS);

  $from = sanitize_text_field($r->get_param('from') ?: '');
  $to   = sanitize_text_field($r->get_param('to') ?: '');
  $page_path = sanitize_text_field($r->get_param('page_path') ?: '');
  $device = sanitize_text_field($r->get_param('device') ?: '');

  $limit = $this->clamp_limit($r->get_param('limit'), 500, 5000);
  $cursor = $this->cursor_decode($r->get_param('cursor'));
  $offset = $cursor ? (int)($cursor['offset'] ?? 0) : 0;
  $cur_ts = $cursor ? (string)($cursor['ts'] ?? '') : '';
  $cur_id = $cursor ? (int)($cursor['id'] ?? 0) : 0;

  $where = [];
  $args = [];

  if ($from) { $where[] = "created_at >= %s"; $args[] = $from . " 00:00:00"; }
  if ($to)   { $where[] = "created_at <= %s"; $args[] = $to . " 23:59:59"; }
  if ($page_path) { $where[] = "page_path = %s"; $args[] = $page_path; }
  if ($device && $device !== 'all') { $where[] = "device = %s"; $args[] = $device; }

  if ($cursor && $cur_ts) {
    $where[] = "(created_at < %s OR (created_at = %s AND id < %d))";
    $args[] = $cur_ts;
    $args[] = $cur_ts;
    $args[] = $cur_id;
  }

  $where_sql = $where ? ("WHERE " . implode(" AND ", $where)) : "";
  $args2 = array_merge( $args, array( $limit + 1 ) );
  $rows = $wpdb->get_results(
    $wpdb->prepare(
      "SELECT id, created_at, page_path, x, y, vw, vh, device, el_tag, el_path, el_left, el_top, el_w, el_h
       FROM $clicks $where_sql
       ORDER BY created_at DESC, id DESC
       LIMIT %d",
      ...$args2
    ),
    ARRAY_A
  );


  $has_more = count($rows) > $limit;
  if ($has_more) array_pop($rows);

  $next_cursor = null;
  if ($has_more && !empty($rows)) {
    $last = end($rows);
    $next_cursor = $this->cursor_encode([
      'ts' => (string)$last['created_at'],
      'id' => (int)$last['id'],
    ]);
  }

  return $this->envelope($rows, $next_cursor, $limit, ['from'=>$from,'to'=>$to,'page_path'=>$page_path,'device'=>$device,'sort'=>'created_at_desc'], $r);
}

public function heatmap_elements(\WP_REST_Request $r) {
  global $wpdb;
  $clicks = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_CLICKS);

  $from = sanitize_text_field($r->get_param('from') ?: '');
  $to   = sanitize_text_field($r->get_param('to') ?: '');
  $page_path = sanitize_text_field($r->get_param('page_path') ?: '');
  $device = sanitize_text_field($r->get_param('device') ?: '');

  $limit = $this->clamp_limit($r->get_param('limit'), 200, 2000);
  $cursor = $this->cursor_decode($r->get_param('cursor'));
  $offset = $cursor ? (int)($cursor['offset'] ?? 0) : 0;
  $cur_clicks = $cursor ? (int)($cursor['clicks'] ?? 0) : null;
  $cur_key = $cursor ? (string)($cursor['key'] ?? '') : null;

  $where = [];
  $args = [];

  if ($from) { $where[] = "created_at >= %s"; $args[] = $from . " 00:00:00"; }
  if ($to)   { $where[] = "created_at <= %s"; $args[] = $to . " 23:59:59"; }
  if ($page_path) { $where[] = "page_path = %s"; $args[] = $page_path; }
  if ($device && $device !== 'all') { $where[] = "device = %s"; $args[] = $device; }

  $key_expr = "CONCAT(IFNULL(HEX(el_hash),''),'|',COALESCE(el_path,''),'|',COALESCE(el_tag,''),'|',COALESCE(el_left,0),'|',COALESCE(el_top,0),'|',COALESCE(el_w,0),'|',COALESCE(el_h,0))";

  $sql = "SELECT * FROM (
            SELECT
              IFNULL(HEX(el_hash), '') AS el_hash_hex,
              COALESCE(el_path, '') AS el_path,
              COALESCE(el_tag, '') AS el_tag,
              COALESCE(el_left, 0) AS el_left,
              COALESCE(el_top, 0) AS el_top,
              COALESCE(el_w, 0) AS el_w,
              COALESCE(el_h, 0) AS el_h,
              COUNT(*) AS clicks
            FROM $clicks ";
  if ($where) {
    $sql .= "WHERE " . implode(" AND ", $where) . " ";
  }
  $sql .= "GROUP BY el_hash_hex, el_path, el_tag, el_left, el_top, el_w, el_h
          ) t ";

  if ($cursor && $cur_key !== null) {
    $sql .= "WHERE (t.clicks < %d OR (t.clicks = %d AND $key_expr > %s)) ";
    $args2 = array_merge($args, [$cur_clicks, $cur_clicks, $cur_key, $limit + 1]);
  } else {
    $args2 = array_merge($args, [$limit + 1]);
  }

  $sql .= "ORDER BY t.clicks DESC, $key_expr ASC LIMIT %d";

  // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic query string is prepared via spread args.
  $rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args2 ), ARRAY_A);

  $has_more = count($rows) > $limit;
  if ($has_more) array_pop($rows);

  $next_cursor = null;
  if ($has_more && !empty($rows)) {
    $last = end($rows);
    $key = $last['el_hash_hex'] . '|' . $last['el_path'] . '|' . $last['el_tag'] . '|' . $last['el_left'] . '|' . $last['el_top'] . '|' . $last['el_w'] . '|' . $last['el_h'];
    $next_cursor = $this->cursor_encode([
      'clicks' => (int)$last['clicks'],
      'key' => (string)$key,
    ]);
  }

  return $this->envelope($rows, $next_cursor, $limit, ['from'=>$from,'to'=>$to,'page_path'=>$page_path,'device'=>$device,'sort'=>'clicks_desc'], $r);
}

  public function funnels(\WP_REST_Request $r) {
    global $wpdb;
    [$start,$end] = $this->range($r);
    $events = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_EVENTS);

    $pv  = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT session_id) FROM $events WHERE created_at BETWEEN %s AND %s AND event_name='page_view' AND page_type='product'", $start,$end));
    $atc = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT session_id) FROM $events WHERE created_at BETWEEN %s AND %s AND event_name='add_to_cart'", $start,$end));
    $chk = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT session_id) FROM $events WHERE created_at BETWEEN %s AND %s AND event_name='begin_checkout'", $start,$end));
    $pur = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT session_id) FROM $events WHERE created_at BETWEEN %s AND %s AND event_name='purchase'", $start,$end));

    $payload = [
      'start'=>$start,'end'=>$end,
      'product_view_sessions'=>$pv,
      'add_to_cart_sessions'=>$atc,
      'begin_checkout_sessions'=>$chk,
      'purchase_sessions'=>$pur,
    ];

    return $this->envelope([$payload], null, 1, ['from'=>$start,'to'=>$end,'type'=>'funnels'], $r, 1, 1);
  }

  private function realtime_payload(\WP_REST_Request $r) {
    global $wpdb;
    $minutes = (int)($r->get_param('minutes') ?: 30);
    if ($minutes < 5) $minutes = 5;
    if ($minutes > 180) $minutes = 180;

    $events = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_EVENTS);
    $cutoff = gmdate('Y-m-d H:i:s', time() - ($minutes * MINUTE_IN_SECONDS));

    $views = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $events WHERE created_at >= %s AND event_name='page_view'", $cutoff));
    $active_sessions = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT session_id) FROM $events WHERE created_at >= %s", $cutoff));

    $series = $wpdb->get_results($wpdb->prepare("
      SELECT DATE_FORMAT(created_at,'%%Y-%%m-%%d %%H:%%i:00') as t,
             SUM(CASE WHEN event_name='page_view' THEN 1 ELSE 0 END) views
      FROM $events
      WHERE created_at >= %s
      GROUP BY t
      ORDER BY t ASC
    ", $cutoff), ARRAY_A);

    return [
      'window_minutes' => $minutes,
      'active_sessions' => $active_sessions,
      'views' => $views,
      'series' => is_array($series) ? $series : [],
    ];
  }

  public function realtime(\WP_REST_Request $r) {
    $payload = $this->realtime_payload($r);

    return $this->envelope([ $payload ], null, 1, [], $r, 1, 1);
  }

  public function realtime_admin(\WP_REST_Request $r) {
    return rest_ensure_response($this->realtime_payload($r));
  }

// ---------------- Export handlers (read-only) ----------------

public function export_meta(\WP_REST_Request $r) {
  $s = Webnalytics_V3_DB::settings();
  $payload = [
    'site_url' => home_url('/'),
    'wp_url' => site_url('/'),
    'plugin_version' => WEBNALYTICS_V3_VER,
    'developer_token_present' => !empty($s['developer_token']),
    'timezone' => wp_timezone_string(),
    'utc_now' => gmdate('c'),
  ];
  return $this->envelope([$payload], null, 1, ['type'=>'export_meta'], $r, 1, 1);
}

public function export_events(\WP_REST_Request $r) {
  global $wpdb;
  $events = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_EVENTS);

  $cursor = $this->cursor_decode($r->get_param('cursor'));
  $since_id = 0;
  $offset = (is_array($cursor) && isset($cursor['offset'])) ? (int) $cursor['offset'] : 0;
  if (is_array($cursor) && isset($cursor['since_id'])) {
    $since_id = (int) $cursor['since_id'];
  } else {
    $since_id = (int) ($r->get_param('since_id') ?: 0);
  }

  $limit = $this->clamp_limit($r->get_param('limit'), 500, 5000);
  $from = sanitize_text_field($r->get_param('from') ?: '');
  $to   = sanitize_text_field($r->get_param('to') ?: '');

  $page = (int) ($r->get_param('page') ?: 0);
  if ($page > 0) {
    $totalAll = $this->export_events_count($events, $from, $to);

    $offset = max(0, ($page - 1) * (int) $limit);
    $rows = $this->export_events_rows_by_page($events, $from, $to, $limit, $offset);

    $has_more = ($offset + count($rows)) < $totalAll;
    $next_cursor = $has_more ? $this->cursor_encode(['since_id' => !empty($rows) ? (int) end($rows)['id'] : 0, 'offset' => (int) ($offset + count($rows))]) : '';

    return $this->envelope(
      $rows,
      $next_cursor,
      $limit,
      ['type' => 'export_events', 'from' => $from, 'to' => $to, 'page' => $page, 'sort' => 'id_asc'],
      $r,
      $totalAll,
      $totalAll
    );
  }

  $totalAll = $this->export_events_count($events, $from, $to);

  $rows = $this->export_events_rows_by_since($events, $from, $to, $since_id, (int) $limit + 1);

  $has_more = count($rows) > $limit;
  if ($has_more) {
    array_pop($rows);
  }

  $next_since = $since_id;
  if (!empty($rows)) {
    $last = end($rows);
    $next_since = max($next_since, (int) $last['id']);
  }

  $next_cursor = $has_more ? $this->cursor_encode(['since_id' => (int) $next_since, 'offset' => (int) ($offset + count($rows))]) : '';

  return $this->envelope(
    $rows,
    $next_cursor,
    $limit,
    ['type' => 'export_events', 'from' => $from, 'to' => $to, 'since_id' => $since_id, 'sort' => 'id_asc'],
    $r,
    $totalAll,
    $totalAll
  );
}

public function export_sessions(\WP_REST_Request $r) {
  global $wpdb;
  $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);

  $limit = $this->clamp_limit($r->get_param('limit'), 500, 5000);
  $from = sanitize_text_field($r->get_param('from') ?: '');
  $to   = sanitize_text_field($r->get_param('to') ?: '');

  $page = (int) ($r->get_param('page') ?: 0);
  if ($page > 0) {
    $totalAll = $this->export_sessions_count($sessions, $from, $to);

    $offset = max(0, ($page - 1) * (int) $limit);
    $rows = $this->export_sessions_rows_by_page($sessions, $from, $to, $limit, $offset);

    $has_more = ($offset + count($rows)) < $totalAll;
    $next_cursor = '';
    if ($has_more && !empty($rows)) {
      $last = end($rows);
      $next_cursor = $this->cursor_encode([
        'last_seen' => (string) $last['last_seen'],
        'session_id' => (string) $last['session_id'],
        'offset' => (int) ($offset + count($rows)),
      ]);
    }

    return $this->envelope(
      $rows,
      $next_cursor,
      $limit,
      ['type' => 'export_sessions', 'from' => $from, 'to' => $to, 'page' => $page, 'sort' => 'last_seen_asc'],
      $r,
      $totalAll,
      $totalAll
    );
  }

  $offset = 0;
  $cursor_raw = (string) ($r->get_param('cursor') ?: '');
  $cur_last_seen = '';
  $cur_sid = '';
  if ($cursor_raw) {
    $decoded = $this->cursor_decode($cursor_raw);
    if (is_array($decoded) && !empty($decoded['last_seen']) && !empty($decoded['session_id'])) {
      $cur_last_seen = (string) $decoded['last_seen'];
      $cur_sid = (string) $decoded['session_id'];
      if (isset($decoded['offset'])) {
        $offset = (int) $decoded['offset'];
      }
    } else {
      $legacy = base64_decode($cursor_raw, true);
      if (is_string($legacy) && strpos($legacy, '|') !== false) {
        [$cur_last_seen, $cur_sid] = explode('|', $legacy, 2);
      }
    }
  }

  $totalAll = $this->export_sessions_count($sessions, $from, $to);

  $rows = $this->export_sessions_rows_by_cursor($sessions, $from, $to, $cur_last_seen, $cur_sid, (int) $limit + 1);

  $has_more = count($rows) > $limit;
  if ($has_more) {
    array_pop($rows);
  }

  $next_cursor = '';
  if ($has_more && !empty($rows)) {
    $last = end($rows);
    $next_cursor = $this->cursor_encode([
      'last_seen' => (string) $last['last_seen'],
      'session_id' => (string) $last['session_id'],
      'offset' => (int) ($offset + count($rows)),
    ]);
  }

  return $this->envelope(
    $rows,
    $next_cursor,
    $limit,
    ['type' => 'export_sessions', 'from' => $from, 'to' => $to, 'sort' => 'last_seen_asc'],
    $r,
    $totalAll,
    $totalAll
  );
}

public function export_pages(\WP_REST_Request $r) { return $this->pages($r); }


public function export_referrers(\WP_REST_Request $r) { return $this->referrers($r); }


public function export_devices(\WP_REST_Request $r) { return $this->devices($r); }


public function export_geo(\WP_REST_Request $r) { return $this->geo($r); }


public function export_orders(\WP_REST_Request $r) {
  global $wpdb;
  [$start,$end] = $this->range($r);
  $events = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_EVENTS);

  $limit = $this->clamp_limit($r->get_param('limit'), 500, 5000);

  // Optional page-based pagination (1-based) for app-style page navigation.
  $page = (int)($r->get_param('page') ?: 0);
  if ($page > 0) {
    // Total (filtered window, no cursor applied)
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared.
    $totalAll = (int)$wpdb->get_var($wpdb->prepare(
      "SELECT COUNT(*) FROM $events WHERE created_at BETWEEN %s AND %s AND event_name='purchase'",
      $start, $end
    ));

    $offset = max(0, ($page - 1) * (int)$limit);

    $rows = $wpdb->get_results($wpdb->prepare("
      SELECT id, session_id, object_id AS order_id, created_at
      FROM $events
      WHERE created_at BETWEEN %s AND %s
        AND event_name='purchase'
      ORDER BY id ASC
      LIMIT %d OFFSET %d
    ", $start, $end, (int)$limit, (int)$offset), ARRAY_A);

    // Optionally enrich with order totals if Woo is present
    if (function_exists('wc_get_order')) {
      foreach ($rows as &$row) {
        $oid = (int)$row['order_id'];
        if ($oid) {
          $o = wc_get_order($oid);
          if ($o) {
            $row['total'] = (float)$o->get_total();
            $row['currency'] = (string)$o->get_currency();
          }
        }
      }
      unset($row);
    }

    $has_more = ($offset + count($rows)) < $totalAll;
    $next_cursor = '';
    if ($has_more && !empty($rows)) {
      $last = end($rows);
      $next_cursor = $this->cursor_encode(['since_id' => (int)$last['id'], 'offset' => (int)($offset + count($rows))]);
    }

    return $this->envelope(
      $rows,
      $next_cursor,
      $limit,
      ['type'=>'export_orders','from'=>$start,'to'=>$end,'page'=>$page,'sort'=>'id_asc'],
      $r,
      $totalAll,
      $totalAll
    );
  }


  // Cursor: base64(json {"v":1,"since_id":123})
  $cursor = $this->cursor_decode($r->get_param('cursor'));
  $since_id = (is_array($cursor) && isset($cursor['since_id'])) ? (int)$cursor['since_id'] : (int)($r->get_param('since_id') ?: 0);

  // Total (filtered window, ignores cursor since_id so the app can show remaining)
  // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared.
  $totalAll = (int)$wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM $events WHERE created_at BETWEEN %s AND %s AND event_name='purchase'",
    $start, $end
  ));

  $rows = $wpdb->get_results($wpdb->prepare("
    SELECT id, session_id, object_id AS order_id, created_at
    FROM $events
    WHERE created_at BETWEEN %s AND %s
      AND event_name='purchase'
      AND id > %d
    ORDER BY id ASC
    LIMIT %d
  ", $start, $end, $since_id, $limit + 1), ARRAY_A);

  $has_more = count($rows) > $limit;
  if ($has_more) array_pop($rows);

  // Optionally enrich with order totals if Woo is present
  if (function_exists('wc_get_order')) {
    foreach ($rows as &$row) {
      $oid = (int)$row['order_id'];
      if ($oid) {
        $o = wc_get_order($oid);
        if ($o) {
          $row['total'] = (float)$o->get_total();
          $row['currency'] = (string)$o->get_currency();
        }
      }
    }
    unset($row);
  }

  $next_cursor = '';
  if ($has_more && !empty($rows)) {
    $last = end($rows);
    $next_cursor = $this->cursor_encode(['since_id' => (int)$last['id'], 'offset' => (int)($offset + count($rows))]);
}

  return $this->envelope(
    $rows,
    $next_cursor,
    $limit,
    ['type'=>'export_orders','from'=>$start,'to'=>$end,'sort'=>'id_asc'],
    $r,
    $totalAll,
    $totalAll
  );
}

public function export_search_terms(\WP_REST_Request $r) { return $this->search_terms($r); }


/**
 * Export Sankey/Journey edges (page -> page) in a D3-sankey friendly format.
 *
 * Query params:
 * - start=YYYY-MM-DD
 * - end=YYYY-MM-DD
 * - days=1|7|14|30|90 (fallback)
 * - limit (default 300, max 2000)
 * - metric=sessions|events (default sessions)
 */
public function export_flow(\WP_REST_Request $r) {
  global $wpdb;

  [$start,$end] = $this->range($r);
  $limit = (int)($r->get_param('limit') ?: 300);
  if ($limit < 50) $limit = 50;
  if ($limit > 2000) $limit = 2000;
  $metric = sanitize_key($r->get_param('metric') ?: 'sessions');
  $metric_col = ($metric === 'events') ? 'count_events' : 'count_sessions';

  $edges = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_FLOW_EDGES);

  $start_ymd = (int) gmdate('Ymd', strtotime($start));
  $end_ymd   = (int) gmdate('Ymd', strtotime($end));

  $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $edges ) );
  if ( $exists !== $edges ) {
    $payload = [
      'nodes' => [],
      'links' => [],
      'metric' => $metric,
      'range' => ['start'=>substr($start,0,10), 'end'=>substr($end,0,10)],
      'note' => 'Flow edges table not found.',
    ];
    return $this->envelope([$payload], null, 1, ['type'=>'export_flow','from'=>$start,'to'=>$end], $r, 1, 1);
  }

  $rows = $wpdb->get_results(
    $wpdb->prepare(
      "SELECT source_url_path AS src, target_url_path AS dst, SUM($metric_col) AS val
       FROM $edges
       WHERE date_ymd BETWEEN %d AND %d
         AND source_url_path IS NOT NULL AND source_url_path <> ''
         AND target_url_path IS NOT NULL AND target_url_path <> ''
       GROUP BY src, dst
       ORDER BY val DESC
       LIMIT %d",
      (int) $start_ymd,
      (int) $end_ymd,
      (int) $limit
    ),
    ARRAY_A
  );

  $nodes = [];
  $seen  = [];
  $links = [];

  if ($rows) {
    foreach ($rows as $row) {
      $src = (string)($row['src'] ?? '');
      $dst = (string)($row['dst'] ?? '');
      $val = (int)($row['val'] ?? 0);
      if ($src === '' || $dst === '' || $src === $dst || $val <= 0) continue;

      if (!isset($seen[$src])) { $seen[$src] = true; $nodes[] = ['id'=>$src]; }
      if (!isset($seen[$dst])) { $seen[$dst] = true; $nodes[] = ['id'=>$dst]; }

      $links[] = ['source'=>$src, 'target'=>$dst, 'value'=>$val];
    }
  }

  $payload = [
    'nodes' => $nodes,
    'links' => $links,
    'metric' => $metric,
    'range' => ['start'=>substr($start,0,10), 'end'=>substr($end,0,10)],
  ];

  return $this->envelope([$payload], null, 1, ['type'=>'export_flow','from'=>$start,'to'=>$end], $r, 1, 1);
}



  public function info(\WP_REST_Request $r) {
    global $wpdb;

    $installed_mysql = (string)get_option('webnalytics_v3_installed_at', '');
    $installed_iso = $installed_mysql ? mysql2date('c', $installed_mysql, false) : '';

    // Determine earliest data point across core tables (best-effort).
    $mins = [];

    $tables = [
      $wpdb->prefix . \Webnalytics_V3_DB::TABLE_EVENTS   => 'created_at',
      $wpdb->prefix . \Webnalytics_V3_DB::TABLE_SESSIONS => 'created_at',
      $wpdb->prefix . \Webnalytics_V3_DB::TABLE_CLICKS   => 'created_at',
    ];

    foreach ($tables as $t => $col) {
      // Suppress errors if table missing (older installs).
      $min = $wpdb->get_var("SELECT MIN($col) FROM $t");
      if ($min) $mins[] = (string)$min;
    }

    sort($mins);
    $start_mysql = $mins ? $mins[0] : $installed_mysql;
    $start_iso = $start_mysql ? mysql2date('c', $start_mysql, false) : $installed_iso;

    $last_rest = (string)get_option('webnalytics_v3_last_rest_access', '');

    $resp = new \WP_REST_Response([
      'success' => true,
      'message' => 'Info fetched successfully.',
      'data' => [
        'plugin' => [
          'name' => 'Webnalytics — Privacy-Friendly On-site Analytics',
          'version' => WEBNALYTICS_V3_VER,
        ],
        'installed_at' => $installed_iso,
        'data_collection_start' => $start_iso,
        'last_rest_access_at' => $last_rest ? mysql2date('c', $last_rest, false) : null,
        'site' => [
          'home_url' => home_url('/'),
          'wp_version' => get_bloginfo('version'),
          'timezone' => wp_timezone_string(),
        ],
      ],
      'errors' => null,
    ], 200);

    $this->apply_nocache_headers($resp);
    $resp->header('X-Webnalytics-Envelope', 'info');
    return $resp;
  }


}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
