<?php
if (!defined('ABSPATH')) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter


class Webnalytics_V3_DB {
  const TABLE_EVENTS   = 'webnalytics_v3_events';
  const TABLE_SESSIONS = 'webnalytics_v3_sessions';
  const TABLE_VISITORS = 'webnalytics_v3_visitors';
  const TABLE_FLOW_EDGES = 'webnalytics_v3_flow_edges';
  const TABLE_PAGES_DIM  = 'webnalytics_v3_pages_dim';
  const TABLE_CLICKS    = 'webnalytics_v3_clicks';



private static function table_exists($table_name_with_prefix) {
  global $wpdb;
  $like = $wpdb->esc_like($table_name_with_prefix);
  $found = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $like));
  return ($found === $table_name_with_prefix);
}

private static function ensure_tables() {
  global $wpdb;
  require_once ABSPATH . 'wp-admin/includes/upgrade.php';
  $cc = $wpdb->get_charset_collate();

  $sessions = $wpdb->prefix . self::TABLE_SESSIONS;
  $events   = $wpdb->prefix . self::TABLE_EVENTS;
  $visitors = $wpdb->prefix . self::TABLE_VISITORS;
  $pages    = $wpdb->prefix . self::TABLE_PAGES_DIM;
  $flow     = $wpdb->prefix . self::TABLE_FLOW_EDGES;
  $clicks   = $wpdb->prefix . self::TABLE_CLICKS;

  // Create tables idempotently (dbDelta is safe to re-run)
  dbDelta("CREATE TABLE $sessions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    session_id VARCHAR(64) NOT NULL,
    first_seen DATETIME NOT NULL,
    last_seen DATETIME NOT NULL,

    landing_url TEXT NULL,
    landing_path VARCHAR(255) NULL,

    referrer TEXT NULL,
    ref_domain VARCHAR(190) NULL,

    utm_source VARCHAR(120) NULL,
    utm_medium VARCHAR(120) NULL,
    utm_campaign VARCHAR(120) NULL,

    visitor_id VARCHAR(64) NULL,
    is_returning TINYINT(1) NOT NULL DEFAULT 0,

    device VARCHAR(20) NULL,
    browser VARCHAR(40) NULL,
    os VARCHAR(40) NULL,

    country VARCHAR(8) NULL,
    city VARCHAR(80) NULL,

    pageviews INT UNSIGNED NOT NULL DEFAULT 0,
    engaged_seconds INT UNSIGNED NOT NULL DEFAULT 0,
    is_bounce TINYINT(1) NOT NULL DEFAULT 1,
    human_validated TINYINT(1) NOT NULL DEFAULT 0,
    human_validated_at DATETIME NULL,
    validation_signals VARCHAR(255) NULL,
    traffic_type VARCHAR(20) NOT NULL DEFAULT 'human',
    bot_score INT UNSIGNED NOT NULL DEFAULT 0,
    bot_reasons TEXT NULL,
    bot_name VARCHAR(120) NULL,
    bot_category VARCHAR(40) NULL,
    is_verified_bot TINYINT(1) NOT NULL DEFAULT 0,

    PRIMARY KEY (id),
    UNIQUE KEY session_id (session_id),
    KEY last_seen (last_seen),
    KEY ref_domain (ref_domain),
    KEY landing_path (landing_path),
    KEY visitor_id (visitor_id),
    KEY device (device),
    KEY country (country),
    KEY traffic_type (traffic_type),
    KEY bot_category (bot_category)
  ) $cc;");

  dbDelta("CREATE TABLE $visitors (
    visitor_id VARCHAR(64) NOT NULL,
    first_seen DATETIME NOT NULL,
    last_seen DATETIME NOT NULL,
    PRIMARY KEY (visitor_id),
    KEY last_seen (last_seen)
  ) $cc;");

  dbDelta("CREATE TABLE $events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    session_id VARCHAR(64) NOT NULL,
    event_name VARCHAR(60) NOT NULL,

    page_url TEXT NULL,
    page_path VARCHAR(255) NULL,
    page_type VARCHAR(40) NULL,
    object_id BIGINT UNSIGNED NULL,

    engaged_seconds INT UNSIGNED NULL,
    meta LONGTEXT NULL,

    created_at DATETIME NOT NULL,

    PRIMARY KEY (id),
    KEY created_at (created_at),
    KEY created_id (created_at, id),
    KEY event_name (event_name),
    KEY session_id (session_id),
    KEY page_path (page_path),
    KEY page_type (page_type),
    KEY object_id (object_id)
  ) $cc;");

  dbDelta("CREATE TABLE $pages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    url_hash VARBINARY(16) NOT NULL,
    url_path VARCHAR(255) NOT NULL,
    title VARCHAR(255) NULL,
    post_id BIGINT UNSIGNED NULL,
    first_seen_at DATETIME NULL,
    last_seen_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY url_hash (url_hash),
    KEY post_id (post_id),
    KEY last_seen_at (last_seen_at)
  ) $cc;");

  dbDelta("CREATE TABLE $flow (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    date_ymd INT NOT NULL,
    source_page_id BIGINT UNSIGNED NULL,
    target_page_id BIGINT UNSIGNED NULL,
    source_url_hash VARBINARY(16) NOT NULL,
    target_url_hash VARBINARY(16) NOT NULL,
    source_url_path VARCHAR(255) NULL,
    target_url_path VARCHAR(255) NULL,
    edge_type VARCHAR(20) NOT NULL DEFAULT 'pageview',
    count_sessions INT UNSIGNED NOT NULL DEFAULT 0,
    count_events INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY edge_unique (date_ymd, source_url_hash, target_url_hash, edge_type),
    KEY date_ymd (date_ymd),
    KEY source_url_hash (source_url_hash),
    KEY target_url_hash (target_url_hash)
  ) $cc;");

  dbDelta("CREATE TABLE $clicks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_at DATETIME NOT NULL,
    page_path VARCHAR(255) NOT NULL,
    page_url TEXT NULL,
    x INT NOT NULL,
    y INT NOT NULL,
    vw INT NOT NULL,
    vh INT NOT NULL,
    device VARCHAR(20) NULL,
    session_id VARCHAR(64) NULL,
    visitor_id VARCHAR(64) NULL,
    el_tag VARCHAR(20) NULL,
    el_path VARCHAR(512) NULL,
    el_hash VARBINARY(16) NULL,
    el_left INT NULL,
    el_top INT NULL,
    el_w INT NULL,
    el_h INT NULL,
    PRIMARY KEY (id),
    KEY created_at (created_at),
    KEY created_id (created_at, id),
    KEY page_path (page_path),
    KEY el_hash (el_hash),
    KEY page_created_device (page_path, created_at, device),
    KEY page_created_id (page_path, created_at, id)
  ) $cc;");
}

  
public static function activate() {
  // Create/upgrade tables.
  self::ensure_tables();

  // Initialize options once (add_option won't overwrite).
  add_option('webnalytics_v3_version', WEBNALYTICS_V3_VER, '', 'yes');

  // Track install time (first activation) for Info API.
  add_option('webnalytics_v3_installed_at', current_time('mysql'), '', 'no');


  add_option('webnalytics_v3_settings', [
    'enabled' => 1,
    'exclude_admins' => 1,
    'retention_days' => 90,
    'track_scroll' => 0,
    'track_heatmap' => 1,

    // Geo defaults
    'geo_mode' => 'auto',            // auto|cloudflare|buyer_only|geolite2|ipapi|off
    'geo_ipapi_provider' => 'ipapi', // ipapi|ipinfo
    'geo_ipapi_key' => '',
    'geo_geolite2_path' => '',

    // Local-only export token (for optional REST exports)
    'developer_token' => wp_generate_password(32, false, false),

    // Bot filtering defaults
    'exclude_known_bots' => 1,
    'exclude_suspected_bots' => 0,
    'bot_sensitivity' => 'balanced',
    'track_verified_bots' => 1,
    'log_bot_reasons' => 1,
  ]);

  add_option('webnalytics_v3_bot_counters', [], '', 'no');

  // DB schema version marker for incremental migrations
  add_option('webnalytics_v3_db_ver', 350, '', 'no');
}

  public static function maybe_upgrade() {
    // Ensure core tables exist before running any schema checks.
    self::ensure_tables();
    $v = get_option('webnalytics_v3_version');
    if ($v !== WEBNALYTICS_V3_VER) update_option('webnalytics_v3_version', WEBNALYTICS_V3_VER);

    // Non-destructive schema upgrades (adds missing columns/tables only)
    if (method_exists(__CLASS__, 'maybe_upgrade_schema')) {
      self::maybe_upgrade_schema();
    }

    // safety: ensure engaged_seconds column exists on events table
    global $wpdb;
    $events = $wpdb->prefix . self::TABLE_EVENTS;
    if (self::table_exists($events)) {
      $col = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM $events LIKE %s", 'engaged_seconds'));
      if (!$col) {
        $wpdb->query("ALTER TABLE $events ADD COLUMN engaged_seconds INT UNSIGNED NULL");
      }
    }
  }



  public static function table($name) {
    global $wpdb;
    return esc_sql($wpdb->prefix . $name);
  }

  public static function settings() {
    $d = [
  'enabled' => 1,
  'exclude_admins' => 1,
  'retention_days' => 90,
  'track_scroll' => 0,
      'track_heatmap' => 1,

  // Geo defaults
  'geo_mode' => 'auto',
  'geo_ipapi_provider' => 'ipapi',
  'geo_ipapi_key' => '',
  'geo_geolite2_path' => '',

  'developer_token' => '',
  'exclude_known_bots' => 1,
  'exclude_suspected_bots' => 0,
  'bot_sensitivity' => 'balanced',
  'track_verified_bots' => 1,
  'log_bot_reasons' => 1,
];

    return wp_parse_args(get_option('webnalytics_v3_settings', []), $d);
  }

  public static function update_settings($new) {
    $s = self::settings();
    update_option('webnalytics_v3_settings', array_merge($s, $new));
  }

  /**
   * Normalize a URL path for stable storage/querying.
   * - Ensures leading slash
   * - Removes query/fragment if a full URL is passed
   * - Removes trailing slash (except root)
   */
  public static function normalize_path($path_or_url) {
    $p = (string)$path_or_url;
    if ($p === '') return '/';

    // If a full URL is passed, extract its path.
    if (preg_match('~^https?://~i', $p)) {
      $parsed = wp_parse_url($p);
      $p = is_array($parsed) && !empty($parsed['path']) ? (string)$parsed['path'] : '/';
    } else {
      // Strip query/fragment from raw paths, if present.
      $p = preg_replace('~[?#].*$~', '', $p);
    }

    if ($p === '') $p = '/';
    if ($p[0] !== '/') $p = '/' . $p;

    // Normalize trailing slash
    if ($p !== '/') {
      $p = untrailingslashit($p);
      if ($p === '') $p = '/';
    }

    return $p;
  }
  public static function insert_click($row) {
    global $wpdb;
    $t = $wpdb->prefix . self::TABLE_CLICKS;
    $page_path = self::normalize_path($row['page_path'] ?? '');

    $wpdb->insert($t, [
      'created_at' => current_time('mysql'),
      'page_path'  => sanitize_text_field($page_path),
      'page_url'   => esc_url_raw($row['page_url'] ?? ''),
      'x'          => (int) ($row['x'] ?? 0),
      'y'          => (int) ($row['y'] ?? 0),
      'vw'         => max(1, (int) ($row['vw'] ?? 1)),
      'vh'         => max(1, (int) ($row['vh'] ?? 1)),
      'device'     => sanitize_text_field($row['device'] ?? ''),
      'session_id' => sanitize_text_field($row['session_id'] ?? ''),
      'visitor_id' => sanitize_text_field($row['visitor_id'] ?? ''),
      'el_tag'     => sanitize_text_field($row['el_tag'] ?? ''),
      'el_path'    => sanitize_text_field($row['el_path'] ?? ''),
      'el_hash'    => $row['el_hash'] ?? null,
      'el_left'    => isset($row['el_left']) ? (int)$row['el_left'] : null,
      'el_top'     => isset($row['el_top']) ? (int)$row['el_top'] : null,
      'el_w'       => isset($row['el_w']) ? (int)$row['el_w'] : null,
      'el_h'       => isset($row['el_h']) ? (int)$row['el_h'] : null,
    ], ['%s','%s','%s','%d','%d','%d','%d','%s','%s','%s','%s','%s','%s','%d','%d','%d','%d']);
  }

  public static function get_clicks($page_path, $start, $end, $limit = 5000, $device = '') {
    global $wpdb;
    $t = $wpdb->prefix . self::TABLE_CLICKS;
    $page_path = self::normalize_path($page_path);
    $page_path_alt = ($page_path === '/') ? '/' : trailingslashit($page_path);
    // In case older data stored with trailing slashes, query both.
    $limit = max(1, min(20000, (int)$limit));
    $device = sanitize_text_field($device);
    if ($device !== '') {
      return $wpdb->get_results(
        $wpdb->prepare(
          "SELECT x,y,vw,vh,created_at,device FROM $t WHERE (page_path=%s OR page_path=%s) AND created_at >= %s AND created_at <= %s AND device=%s ORDER BY id DESC LIMIT %d",
          $page_path, $page_path_alt, $start . ' 00:00:00', $end . ' 23:59:59', $device, $limit
        ),
        ARRAY_A
      );
    }

    return $wpdb->get_results(
      $wpdb->prepare(
        "SELECT x,y,vw,vh,created_at,device FROM $t WHERE (page_path=%s OR page_path=%s) AND created_at >= %s AND created_at <= %s ORDER BY id DESC LIMIT %d",
        $page_path, $page_path_alt, $start . ' 00:00:00', $end . ' 23:59:59', $limit
      ),
      ARRAY_A
    );
  }


  public static function get_click_elements($page_path, $start, $end, $limit = 500, $device = '') {
    global $wpdb;
    $t = $wpdb->prefix . self::TABLE_CLICKS;
    $page_path = self::normalize_path($page_path);
    $page_path_alt = ($page_path === '/') ? '/' : trailingslashit($page_path);
    $limit = max(1, min(2000, (int)$limit));

    $device = sanitize_text_field($device);

    $params = array( $page_path, $page_path_alt, $start . ' 00:00:00', $end . ' 23:59:59' );

    if ( $device !== '' ) {
      $params[] = $device;
      $params[] = $limit;
      $sql = "SELECT el_hash, el_tag, el_path,
                AVG(el_left) as el_left, AVG(el_top) as el_top,
                AVG(el_w) as el_w, AVG(el_h) as el_h,
                AVG(vw) as vw, AVG(vh) as vh,
                COUNT(*) as clicks
             FROM $t
             WHERE (page_path=%s OR page_path=%s) AND created_at >= %s AND created_at <= %s
               AND device=%s
               AND el_hash IS NOT NULL
               AND el_w IS NOT NULL AND el_h IS NOT NULL
             GROUP BY el_hash, el_tag, el_path
             ORDER BY clicks DESC
             LIMIT %d";
      // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic SQL string is prepared via spread params.
      $rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );
    } else {
      $params[] = $limit;
      $sql = "SELECT el_hash, el_tag, el_path,
                AVG(el_left) as el_left, AVG(el_top) as el_top,
                AVG(el_w) as el_w, AVG(el_h) as el_h,
                AVG(vw) as vw, AVG(vh) as vh,
                COUNT(*) as clicks
             FROM $t
             WHERE (page_path=%s OR page_path=%s) AND created_at >= %s AND created_at <= %s
               AND el_hash IS NOT NULL
               AND el_w IS NOT NULL AND el_h IS NOT NULL
             GROUP BY el_hash, el_tag, el_path
             ORDER BY clicks DESC
             LIMIT %d";
      // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic SQL string is prepared via spread params.
      $rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );
    }


    $total = 0;
    foreach ($rows as $r) { $total += (int)($r['clicks'] ?? 0); }
    if ($total <= 0) $total = 1;

    foreach ($rows as &$r) {
      $r['pct'] = round(((int)$r['clicks'] / $total) * 100, 1);
      // normalize numeric fields
      foreach (['el_left','el_top','el_w','el_h','vw','vh'] as $k) {
        $r[$k] = (int) round((float)($r[$k] ?? 0));
      }
      $r['clicks'] = (int)($r['clicks'] ?? 0);
      // binary hash -> hex for JS
      if (!empty($r['el_hash'])) {
        $r['el_hash'] = bin2hex($r['el_hash']);
      }
    }
    unset($r);

    return $rows;
  }


public static function bot_counters() {
  $data = get_option('webnalytics_v3_bot_counters', []);
  return is_array($data) ? $data : [];
}

public static function record_bot_counter($traffic_type, $category = '', $name = '', $score = 0, $reasons = []) {
  $data = self::bot_counters();
  $day = gmdate('Y-m-d');
  if (!isset($data[$day]) || !is_array($data[$day])) {
    $data[$day] = [
      'bot' => 0,
      'suspected_bot' => 0,
      'verified_bot' => 0,
      'categories' => [],
      'names' => [],
      'last_score' => 0,
      'last_reasons' => [],
    ];
  }
  if (!isset($data[$day][$traffic_type])) {
    $data[$day][$traffic_type] = 0;
  }
  $data[$day][$traffic_type] = (int)$data[$day][$traffic_type] + 1;
  if ($category !== '') {
    if (!isset($data[$day]['categories'][$category])) {
      $data[$day]['categories'][$category] = 0;
    }
    $data[$day]['categories'][$category]++;
  }
  if ($name !== '') {
    if (!isset($data[$day]['names'][$name])) {
      $data[$day]['names'][$name] = 0;
    }
    $data[$day]['names'][$name]++;
  }
  $data[$day]['last_score'] = (int)$score;
  $data[$day]['last_reasons'] = array_values(array_slice(array_filter(array_map('sanitize_text_field', (array)$reasons)), 0, 5));

  if (count($data) > 30) {
    ksort($data);
    $data = array_slice($data, -30, null, true);
  }

  update_option('webnalytics_v3_bot_counters', $data, false);
}

public static function recent_bot_summary($days = 7) {
  $days = max(1, (int)$days);
  $data = self::bot_counters();
  if (empty($data)) {
    return [
      'bot' => 0,
      'suspected_bot' => 0,
      'verified_bot' => 0,
      'categories' => [],
      'names' => [],
    ];
  }

  $summary = [
    'bot' => 0,
    'suspected_bot' => 0,
    'verified_bot' => 0,
    'categories' => [],
    'names' => [],
  ];

  $cutoff = gmdate('Y-m-d', time() - (($days - 1) * DAY_IN_SECONDS));
  foreach ($data as $day => $row) {
    if ($day < $cutoff || !is_array($row)) {
      continue;
    }
    foreach (['bot', 'suspected_bot', 'verified_bot'] as $k) {
      $summary[$k] += (int)($row[$k] ?? 0);
    }
    foreach ((array)($row['categories'] ?? []) as $k => $v) {
      if (!isset($summary['categories'][$k])) $summary['categories'][$k] = 0;
      $summary['categories'][$k] += (int)$v;
    }
    foreach ((array)($row['names'] ?? []) as $k => $v) {
      if (!isset($summary['names'][$k])) $summary['names'][$k] = 0;
      $summary['names'][$k] += (int)$v;
    }
  }
  arsort($summary['categories']);
  arsort($summary['names']);
  $summary['categories'] = array_slice($summary['categories'], 0, 5, true);
  $summary['names'] = array_slice($summary['names'], 0, 5, true);
  return $summary;
}

public static function maybe_upgrade_schema() {
  global $wpdb;
  // Ensure core tables exist before applying incremental migrations.
  self::ensure_tables();
  $ver = (int) get_option('webnalytics_v3_db_ver', 0);
  if ($ver >= 350) return;

  $sessions = $wpdb->prefix . self::TABLE_SESSIONS;
  $visitors = $wpdb->prefix . self::TABLE_VISITORS;

  // Add columns to sessions if missing
  $cols = self::table_exists($sessions) ? $wpdb->get_col("SHOW COLUMNS FROM $sessions", 0) : [];
  if (!in_array('visitor_id', $cols, true)) {
    $wpdb->query("ALTER TABLE $sessions ADD COLUMN visitor_id VARCHAR(64) NULL");
    $wpdb->query("ALTER TABLE $sessions ADD KEY visitor_id (visitor_id)");
  }
  if (!in_array('is_returning', $cols, true)) {
    $wpdb->query("ALTER TABLE $sessions ADD COLUMN is_returning TINYINT(1) NOT NULL DEFAULT 0");
  }
  if (!in_array('traffic_type', $cols, true)) {
    $wpdb->query("ALTER TABLE $sessions ADD COLUMN traffic_type VARCHAR(20) NOT NULL DEFAULT 'human'");
  }
  if (!in_array('human_validated', $cols, true)) {
    $wpdb->query("ALTER TABLE $sessions ADD COLUMN human_validated TINYINT(1) NOT NULL DEFAULT 0 AFTER is_bounce");
  }
  if (!in_array('human_validated_at', $cols, true)) {
    $wpdb->query("ALTER TABLE $sessions ADD COLUMN human_validated_at DATETIME NULL AFTER human_validated");
  }
  if (!in_array('validation_signals', $cols, true)) {
    $wpdb->query("ALTER TABLE $sessions ADD COLUMN validation_signals VARCHAR(255) NULL AFTER human_validated_at");
  }
  if (!in_array('bot_score', $cols, true)) {
    $wpdb->query("ALTER TABLE $sessions ADD COLUMN bot_score INT UNSIGNED NOT NULL DEFAULT 0");
  }
  if (!in_array('bot_reasons', $cols, true)) {
    $wpdb->query("ALTER TABLE $sessions ADD COLUMN bot_reasons TEXT NULL");
  }
  if (!in_array('bot_name', $cols, true)) {
    $wpdb->query("ALTER TABLE $sessions ADD COLUMN bot_name VARCHAR(120) NULL");
  }
  if (!in_array('bot_category', $cols, true)) {
    $wpdb->query("ALTER TABLE $sessions ADD COLUMN bot_category VARCHAR(40) NULL");
  }
  if (!in_array('is_verified_bot', $cols, true)) {
    $wpdb->query("ALTER TABLE $sessions ADD COLUMN is_verified_bot TINYINT(1) NOT NULL DEFAULT 0");
  }

  // Create visitors table if missing
  $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $visitors));
  if ($exists !== $visitors) {
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $cc = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $visitors (
      visitor_id VARCHAR(64) NOT NULL,
      first_seen DATETIME NOT NULL,
      last_seen DATETIME NOT NULL,
      PRIMARY KEY (visitor_id),
      KEY last_seen (last_seen)
    ) $cc;");
  }

    // Ensure Flow/Sankey tables exist (v3.4.0)
  require_once ABSPATH . 'wp-admin/includes/upgrade.php';
  $cc = $wpdb->get_charset_collate();
  $pages = $wpdb->prefix . self::TABLE_PAGES_DIM;
  $flow  = $wpdb->prefix . self::TABLE_FLOW_EDGES;

  dbDelta("CREATE TABLE $pages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    url_hash VARBINARY(16) NOT NULL,
    url_path VARCHAR(255) NOT NULL,
    title VARCHAR(255) NULL,
    post_id BIGINT UNSIGNED NULL,
    first_seen_at DATETIME NULL,
    last_seen_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY url_hash (url_hash),
    KEY post_id (post_id),
    KEY last_seen_at (last_seen_at)
  ) $cc;");

  dbDelta("CREATE TABLE $flow (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    date_ymd INT NOT NULL,
    source_page_id BIGINT UNSIGNED NULL,
    target_page_id BIGINT UNSIGNED NULL,
    source_url_hash VARBINARY(16) NOT NULL,
    target_url_hash VARBINARY(16) NOT NULL,
    source_url_path VARCHAR(255) NULL,
    target_url_path VARCHAR(255) NULL,
    edge_type VARCHAR(20) NOT NULL DEFAULT 'pageview',
    count_sessions INT UNSIGNED NOT NULL DEFAULT 0,
    count_events INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY edge_unique (date_ymd, source_url_hash, target_url_hash, edge_type),
    KEY date_ymd (date_ymd),
    KEY source_url_hash (source_url_hash),
    KEY target_url_hash (target_url_hash)
  ) $cc;");

  
  // Click heatmap table (v3.4.7)
  $clicks = $wpdb->prefix . self::TABLE_CLICKS;
  dbDelta("CREATE TABLE $clicks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_at DATETIME NOT NULL,
    page_path VARCHAR(255) NOT NULL,
    page_url TEXT NULL,
    x INT NOT NULL,
    y INT NOT NULL,
    vw INT NOT NULL,
    vh INT NOT NULL,
    device VARCHAR(20) NULL,
    session_id VARCHAR(64) NULL,
    visitor_id VARCHAR(64) NULL,
    PRIMARY KEY (id),
    KEY created_at (created_at),
    KEY created_id (created_at, id),
    KEY page_path (page_path),
    KEY el_hash (el_hash)
  ) $cc;");

  
  // Add columns to clicks table if missing (v3.4.7)
  $clicks = $wpdb->prefix . self::TABLE_CLICKS;
  $click_cols = self::table_exists($clicks) ? $wpdb->get_col("SHOW COLUMNS FROM $clicks", 0) : [];  if (!in_array('el_tag', $click_cols, true))    $wpdb->query("ALTER TABLE $clicks ADD COLUMN el_tag VARCHAR(20) NULL");
  if (!in_array('el_path', $click_cols, true))   $wpdb->query("ALTER TABLE $clicks ADD COLUMN el_path VARCHAR(512) NULL");
  if (!in_array('el_hash', $click_cols, true))   $wpdb->query("ALTER TABLE $clicks ADD COLUMN el_hash VARBINARY(16) NULL");
  if (!in_array('el_left', $click_cols, true))   $wpdb->query("ALTER TABLE $clicks ADD COLUMN el_left INT NULL");
  if (!in_array('el_top', $click_cols, true))    $wpdb->query("ALTER TABLE $clicks ADD COLUMN el_top INT NULL");
  if (!in_array('el_w', $click_cols, true))      $wpdb->query("ALTER TABLE $clicks ADD COLUMN el_w INT NULL");
  if (!in_array('el_h', $click_cols, true))      $wpdb->query("ALTER TABLE $clicks ADD COLUMN el_h INT NULL");

  // ensure index
  $indexes = $wpdb->get_results("SHOW INDEX FROM $clicks", ARRAY_A);
  $has_el_hash = false;
  foreach ($indexes as $ix) { if (($ix['Key_name'] ?? '') === 'el_hash') { $has_el_hash = true; break; } }
  if (!$has_el_hash) { $wpdb->query("ALTER TABLE $clicks ADD KEY el_hash (el_hash)"); }

  // v3.4.8: add a composite index to speed up heatmap filtering by page/date/device
  $indexes = $wpdb->get_results("SHOW INDEX FROM $clicks", ARRAY_A);
  $has_pp_cd_dev = false;
  foreach ($indexes as $ix) {
    if (($ix['Key_name'] ?? '') === 'page_created_device') { $has_pp_cd_dev = true; break; }
  }
  if (!$has_pp_cd_dev) {
    // page_path + created_at + device
    $wpdb->query("ALTER TABLE $clicks ADD KEY page_created_device (page_path, created_at, device),
    KEY page_created_id (page_path, created_at, id)");
  }

update_option('webnalytics_v3_db_ver', 350, false);
}

}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
