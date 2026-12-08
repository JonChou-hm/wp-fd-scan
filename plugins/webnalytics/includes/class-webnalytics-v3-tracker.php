<?php
if (!defined('ABSPATH')) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter


class Webnalytics_V3_Tracker {

  public function __construct() {
    add_action('wp_enqueue_scripts', [$this, 'enqueue']);
    add_action('rest_api_init', [$this, 'routes']);

    // Heatmap click capture (public, non-REST) for maximum compatibility.
    add_action('wp_ajax_webnalytics_v3_click', [$this, 'click_ajax']);
    add_action('wp_ajax_nopriv_webnalytics_v3_click', [$this, 'click_ajax']);

    // Heatmap collector ping (lets admin verify JS is actually executing on the frontend).
    add_action('wp_ajax_webnalytics_v3_heatmap_ping', [$this, 'heatmap_ping_ajax']);
    add_action('wp_ajax_nopriv_webnalytics_v3_heatmap_ping', [$this, 'heatmap_ping_ajax']);

    // WooCommerce “truth” events
    add_action('woocommerce_add_to_cart', [$this, 'hook_add_to_cart'], 10, 6);
    add_action('woocommerce_checkout_init', [$this, 'hook_begin_checkout']);
    add_action('woocommerce_payment_complete', [$this, 'hook_purchase']);
  }

  private function ensure_public_collector_key() {
    $key = get_option('webnalytics_v3_public_collector_key', '');
    if (!is_string($key) || strlen($key) < 16) {
      // 32 chars, URL-safe. Not a WP nonce (works even with aggressive caching).
      $key = wp_generate_password(32, false, false);
      update_option('webnalytics_v3_public_collector_key', $key, true);
    }
    return $key;
  }

  private function should_track() {
    $s = Webnalytics_V3_DB::settings();
    if (empty($s['enabled'])) return false;
    if (!empty($s['exclude_admins']) && current_user_can('manage_options')) return false;
    // admin-ajax.php executes in admin context (is_admin() === true). We still
    // want to accept frontend collector requests routed through admin-ajax.
    if (is_admin() && !(defined('DOING_AJAX') && DOING_AJAX)) return false;
    return true;
  }


  private function user_agent() {
    return isset($_SERVER['HTTP_USER_AGENT']) ? substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 255) : '';
  }

  private function bot_sensitivity_thresholds() {
    $s = Webnalytics_V3_DB::settings();
    $mode = (string)($s['bot_sensitivity'] ?? 'balanced');
    if ($mode === 'strict') {
      return ['suspected' => 20, 'bot' => 45];
    }
    if ($mode === 'low') {
      return ['suspected' => 40, 'bot' => 70];
    }
    return ['suspected' => 30, 'bot' => 60];
  }

  private function known_bot_patterns() {
    return [
      'googlebot' => ['category' => 'search_crawler', 'verified' => true],
      'bingbot' => ['category' => 'search_crawler', 'verified' => true],
      'duckduckbot' => ['category' => 'search_crawler', 'verified' => true],
      'applebot' => ['category' => 'search_crawler', 'verified' => true],
      'slurp' => ['category' => 'search_crawler', 'verified' => true],
      'yandexbot' => ['category' => 'search_crawler', 'verified' => true],
      'baiduspider' => ['category' => 'search_crawler', 'verified' => true],
      'facebookexternalhit' => ['category' => 'social_preview', 'verified' => true],
      'twitterbot' => ['category' => 'social_preview', 'verified' => true],
      'linkedinbot' => ['category' => 'social_preview', 'verified' => true],
      'slackbot' => ['category' => 'social_preview', 'verified' => true],
      'whatsapp' => ['category' => 'social_preview', 'verified' => true],
      'skypeuripreview' => ['category' => 'social_preview', 'verified' => true],
      'chatgpt-user' => ['category' => 'ai_agent', 'verified' => true],
      'gptbot' => ['category' => 'ai_crawler', 'verified' => true],
      'claudebot' => ['category' => 'ai_crawler', 'verified' => true],
      'perplexitybot' => ['category' => 'ai_crawler', 'verified' => true],
      'ccbot' => ['category' => 'seo_crawler', 'verified' => false],
      'semrushbot' => ['category' => 'seo_crawler', 'verified' => false],
      'ahrefsbot' => ['category' => 'seo_crawler', 'verified' => false],
      'mj12bot' => ['category' => 'seo_crawler', 'verified' => false],
      'dotbot' => ['category' => 'seo_crawler', 'verified' => false],
      'petalbot' => ['category' => 'search_crawler', 'verified' => false],
      'bytespider' => ['category' => 'ai_crawler', 'verified' => false],
    ];
  }

  private function human_validation_state($event_name, array $meta = []) {
    $interaction_count = isset($meta['interaction_count']) ? (int) $meta['interaction_count'] : 0;
    $had_focus = !empty($meta['had_focus']);
    $loaded_ms = isset($meta['page_loaded_ms']) ? (int) $meta['page_loaded_ms'] : 0;
    $engaged_seconds = isset($meta['engaged_seconds']) ? (int) $meta['engaged_seconds'] : 0;
    $js_executed = !empty($meta['js_executed']);
    $signals_raw = isset($meta['validation_signals']) ? (string) $meta['validation_signals'] : '';
    $signals = array_values(array_filter(array_map('trim', explode(',', $signals_raw))));

    $validated = false;
    if ($js_executed && $had_focus) {
      if ($event_name === 'session_validate' && ($interaction_count > 0 || $loaded_ms >= 2500 || $engaged_seconds >= 2)) {
        $validated = true;
      } elseif ($event_name === 'page_engagement' && ($interaction_count > 0 || $engaged_seconds >= 2 || $loaded_ms >= 2000)) {
        $validated = true;
      } elseif (in_array($event_name, ['add_to_cart','begin_checkout','purchase','search'], true)) {
        $validated = true;
      }
    }

    return [
      'validated' => $validated,
      'signals' => array_slice($signals, 0, 8),
    ];
  }

  private function classify_request($event_name, array $meta = []) {
    $ua = strtolower($this->user_agent());
    $score = 0;
    $reasons = [];
    $category = '';
    $name = '';
    $verified = false;

    foreach ($this->known_bot_patterns() as $pattern => $info) {
      if ($ua !== '' && strpos($ua, $pattern) !== false) {
        $name = $pattern;
        $category = (string)($info['category'] ?? 'known_bot');
        $verified = !empty($info['verified']);
        $reasons[] = 'ua:' . $pattern;
        $score = $verified ? 100 : 70;
        break;
      }
    }

    $generic_bad = ['bot', 'spider', 'crawl', 'headlesschrome', 'phantomjs', 'selenium', 'puppeteer', 'playwright', 'curl/', 'wget/', 'python-requests', 'go-http-client', 'java/', 'okhttp'];
    if ($name === '') {
      foreach ($generic_bad as $pattern) {
        if ($ua !== '' && strpos($ua, $pattern) !== false) {
          $score += 55;
          $name = trim($pattern, '/');
          $category = 'automation';
          $reasons[] = 'ua:' . $pattern;
          break;
        }
      }
    }

    $webdriver = !empty($meta['webdriver']);
    $headless = !empty($meta['headless_hint']);
    $interaction_count = isset($meta['interaction_count']) ? (int)$meta['interaction_count'] : -1;
    $had_focus = !empty($meta['had_focus']);
    $loaded_ms = isset($meta['page_loaded_ms']) ? (int)$meta['page_loaded_ms'] : -1;
    $js_executed = !empty($meta['js_executed']);
    $validation = $this->human_validation_state($event_name, $meta);

    if ($webdriver) {
      $score += 45;
      $reasons[] = 'webdriver';
      if ($category === '') $category = 'automation';
    }
    if ($headless) {
      $score += 35;
      $reasons[] = 'headless_hint';
      if ($category === '') $category = 'automation';
    }
    if ($name === '' && $event_name === 'page_view' && $js_executed && $interaction_count <= 0) {
      $score += 10;
      $reasons[] = 'awaiting_validation';
      if ($category === '') $category = 'pending_validation';
    }
    if ($js_executed && $event_name === 'page_engagement' && $interaction_count === 0 && !$had_focus) {
      $score += 15;
      $reasons[] = 'no_interaction';
    }
    if ($js_executed && $event_name === 'page_engagement' && $loaded_ms >= 0 && $loaded_ms < 800 && $interaction_count <= 0) {
      $score += 10;
      $reasons[] = 'very_fast_session';
    }
    if ($js_executed && $interaction_count > 0) {
      $score = max(0, $score - 25);
      $reasons[] = 'human_interaction';
    }
    if (!empty($validation['validated'])) {
      $score = max(0, $score - 45);
      $reasons[] = 'human_validated';
      foreach ((array) $validation['signals'] as $signal) {
        $reasons[] = 'signal:' . $signal;
      }
      if ($category === 'pending_validation') {
        $category = '';
      }
    }

    $thresholds = $this->bot_sensitivity_thresholds();
    $traffic_type = 'human';
    if ($verified) {
      $traffic_type = 'verified_bot';
    } elseif ($score >= (int)$thresholds['bot']) {
      $traffic_type = 'bot';
    } elseif ($score >= (int)$thresholds['suspected']) {
      $traffic_type = 'suspected_bot';
    }

    return [
      'traffic_type' => $traffic_type,
      'bot_score' => max(0, min(100, (int)$score)),
      'bot_reasons' => array_values(array_unique(array_filter($reasons))),
      'bot_name' => $name,
      'bot_category' => $category,
      'is_verified_bot' => $verified ? 1 : 0,
      'ua' => $ua,
      'human_validated' => !empty($validation['validated']) ? 1 : 0,
      'validation_signals' => (array) ($validation['signals'] ?? []),
    ];
  }

  private function should_skip_by_bot_class(array $classification) {
    $s = Webnalytics_V3_DB::settings();
    $traffic_type = (string)($classification['traffic_type'] ?? 'human');
    if ($traffic_type === 'verified_bot') {
      return empty($s['track_verified_bots']);
    }
    if ($traffic_type === 'bot' && !empty($s['exclude_known_bots'])) {
      return true;
    }
    if ($traffic_type === 'suspected_bot' && !empty($s['exclude_suspected_bots'])) {
      return true;
    }
    return false;
  }

  private function combine_classification(array $current, array $existing = []) {
    $rank = ['human' => 0, 'suspected_bot' => 1, 'bot' => 2, 'verified_bot' => 3];
    $cur_type = (string)($current['traffic_type'] ?? 'human');
    $old_type = (string)($existing['traffic_type'] ?? 'human');
    $current_validated = !empty($current['human_validated']);
    $old_verified = !empty($existing['is_verified_bot']);
    $old_score = (int)($existing['bot_score'] ?? 0);

    if ($current_validated && !$old_verified && in_array($old_type, ['human','suspected_bot'], true) && $old_score < 60) {
      $current['traffic_type'] = 'human';
      $current['bot_score'] = min((int)($current['bot_score'] ?? 0), 15);
      if (($existing['bot_category'] ?? '') === 'pending_validation' && empty($current['bot_category'])) {
        $current['bot_category'] = '';
      }
      if (($existing['bot_name'] ?? '') === '' || ($existing['bot_category'] ?? '') === 'pending_validation') {
        $current['bot_name'] = (string)($current['bot_name'] ?? '');
      }
    } elseif (($rank[$old_type] ?? 0) > ($rank[$cur_type] ?? 0)) {
      $current['traffic_type'] = $old_type;
    }

    if (!$current_validated) {
      $current['bot_score'] = max((int)($current['bot_score'] ?? 0), (int)($existing['bot_score'] ?? 0));
    }
    if (empty($current['bot_name']) && !empty($existing['bot_name']) && !$current_validated) {
      $current['bot_name'] = $existing['bot_name'];
    }
    if (empty($current['bot_category']) && !empty($existing['bot_category']) && !$current_validated) {
      $current['bot_category'] = $existing['bot_category'];
    }
    $current['is_verified_bot'] = !empty($current['is_verified_bot']) || !empty($existing['is_verified_bot']) ? 1 : 0;
    $reasons = array_values(array_unique(array_filter(array_merge((array)($existing['bot_reasons'] ?? []), (array)($current['bot_reasons'] ?? [])))));
    if ($current_validated) {
      $reasons = array_values(array_filter($reasons, function($reason){ return $reason !== 'awaiting_validation'; }));
    }
    $current['bot_reasons'] = array_slice($reasons, 0, 8);
    return $current;
  }

  public function enqueue() {
    if (!$this->should_track()) return;

    // Load settings once; we use these flags to decide which collectors to run on the frontend.
    $s = Webnalytics_V3_DB::settings();

    wp_enqueue_script('webnalytics-v3-tracker', WEBNALYTICS_V3_URL.'assets/js/tracker.js', [], WEBNALYTICS_V3_VER, true);

    wp_localize_script('webnalytics-v3-tracker', 'WEBNALYTICS_V3', [
      'restUrl' => esc_url_raw(rest_url('webnalytics/v3/event')),
      'clickUrl' => esc_url_raw(rest_url('webnalytics/v3/click')),
      'nonce' => wp_create_nonce('wp_rest'),
      // Public AJAX endpoint for heatmap click capture (works for logged-out visitors)
      'clickAjaxUrl' => esc_url_raw(admin_url('admin-ajax.php')),
      'clickAjaxAction' => 'webnalytics_v3_click',
      'clickAjaxKey' => $this->ensure_public_collector_key(),
      'pingAjaxAction' => 'webnalytics_v3_heatmap_ping',
      'trackScroll' => (int) ($s['track_scroll'] ?? 0),
      // v3.4.20: Ensure the heatmap click collector is enabled/disabled correctly.
      // The frontend JS expects WEBNALYTICS_V3.track_heatmap.
      'track_heatmap' => (int) ($s['track_heatmap'] ?? 0),
      'pageType' => $this->page_type(),
      'objectId' => $this->object_id(),
      'pagePath' => $this->page_path(),
      'isSearch' => is_search() ? 1 : 0,
      'searchTerm' => is_search() ? (string)get_search_query(false) : '',
      'searchType' => is_search() ? (string)$this->search_type() : 'wp'
    ]);
  }

  /**
   * Public AJAX handler to store heatmap clicks (used by the frontend collector).
   * Uses a site-level collector key (works for logged-in and logged-out visitors, even with caching).
   */
  public function click_ajax() {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Public collector uses a rotating site key, not a user nonce.

    $key = isset($_POST['key']) ? sanitize_text_field(wp_unslash($_POST['key'])) : '';
    $expected = $this->ensure_public_collector_key();
    if (empty($key) || !hash_equals($expected, $key)) {
      wp_send_json_error(['error' => 'bad_key'], 403);
    }

    if (!$this->should_track()) {
      wp_send_json_success(['ok' => true, 'skipped' => true], 200);
    }

    $classification = $this->classify_request('heatmap_click', []);
    if ($this->should_skip_by_bot_class($classification)) {
      Webnalytics_V3_DB::record_bot_counter($classification['traffic_type'], $classification['bot_category'], $classification['bot_name'], $classification['bot_score'], $classification['bot_reasons']);
      wp_send_json_success(['ok' => true, 'skipped' => true, 'traffic_type' => $classification['traffic_type']], 200);
    }

    $s = Webnalytics_V3_DB::settings();
    if (empty($s['track_heatmap'])) {
      wp_send_json_success(['ok' => true, 'skipped' => true], 200);
    }

    // Accept either JSON payload or plain fields (some WAF rules block JSON-like payload params).
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON payload is decoded and individual fields are sanitized below.
    $raw = isset($_POST['payload']) ? (string) wp_unslash($_POST['payload']) : '';
    $p = json_decode($raw, true);

    if (!is_array($p)) {
      // Build payload from form fields.
      $p = [
        'kind' => isset($_POST['kind']) ? sanitize_text_field(wp_unslash($_POST['kind'])) : 'interaction',
        'device' => isset($_POST['device']) ? sanitize_text_field(wp_unslash($_POST['device'])) : '',
        'type' => isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : '',
        'page_url' => isset($_POST['page_url']) ? esc_url_raw(wp_unslash($_POST['page_url'])) : '',
        'page_path' => isset($_POST['page_path']) ? sanitize_text_field(wp_unslash($_POST['page_path'])) : '',
        'x' => isset($_POST['x']) ? absint( wp_unslash( $_POST['x'] ) ) : 0,
        'y' => isset($_POST['y']) ? absint( wp_unslash( $_POST['y'] ) ) : 0,
        'vw' => isset($_POST['vw']) ? absint( wp_unslash( $_POST['vw'] ) ) : 1,
        'vh' => isset($_POST['vh']) ? absint( wp_unslash( $_POST['vh'] ) ) : 1,
        'session_id' => isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '',
        'visitor_id' => isset($_POST['visitor_id']) ? sanitize_text_field(wp_unslash($_POST['visitor_id'])) : '',
        'el_tag' => isset($_POST['el_tag']) ? sanitize_text_field(wp_unslash($_POST['el_tag'])) : '',
        'el_path' => isset($_POST['el_path']) ? sanitize_text_field(wp_unslash($_POST['el_path'])) : '',
        'el_left' => isset($_POST['el_left']) ? absint( wp_unslash( $_POST['el_left'] ) ) : null,
        'el_top' => isset($_POST['el_top']) ? absint( wp_unslash( $_POST['el_top'] ) ) : null,
        'el_w' => isset($_POST['el_w']) ? absint( wp_unslash( $_POST['el_w'] ) ) : null,
        'el_h' => isset($_POST['el_h']) ? absint( wp_unslash( $_POST['el_h'] ) ) : null,
      ];
    }

    $page_url  = esc_url_raw($p['page_url'] ?? '');
    // Lenient path mapping: derive path from URL if missing or empty.
    $page_path_input = $p['page_path'] ?? '';
    if ($page_path_input === '' && $page_url !== '') {
      $page_path_input = $page_url;
    }
    $page_path = Webnalytics_V3_DB::normalize_path((string) $page_path_input);
    $x = (int) ($p['x'] ?? 0);
    $y = (int) ($p['y'] ?? 0);
    $vw = (int) ($p['vw'] ?? 1);
    $vh = (int) ($p['vh'] ?? 1);

    if ($page_path === '' || $vw < 1 || $vh < 1) {
      wp_send_json_error(['ok' => false, 'error' => 'missing_fields'], 400);
    }

    $el_tag  = sanitize_text_field($p['el_tag'] ?? '');
    $el_path = sanitize_text_field($p['el_path'] ?? '');
    $el_left = isset($p['el_left']) ? (int)$p['el_left'] : null;
    $el_top  = isset($p['el_top']) ? (int)$p['el_top'] : null;
    $el_w    = isset($p['el_w']) ? (int)$p['el_w'] : null;
    $el_h    = isset($p['el_h']) ? (int)$p['el_h'] : null;

    $el_hash = null;
    if ($el_path !== '') {
      $el_hash = pack('H*', md5($el_tag . '|' . $el_path));
    }

    Webnalytics_V3_DB::insert_click([
      'page_path' => $page_path,
      'page_url' => $page_url,
      'x' => max(0,$x),
      'y' => max(0,$y),
      'vw' => $vw,
      'vh' => $vh,
      'device' => sanitize_text_field($p['device'] ?? ''),
      'session_id' => sanitize_text_field($p['session_id'] ?? ''),
      'visitor_id' => sanitize_text_field($p['visitor_id'] ?? ''),
      'el_tag' => $el_tag,
      'el_path' => $el_path,
      'el_hash' => $el_hash,
      'el_left' => $el_left,
      'el_top' => $el_top,
      'el_w' => $el_w,
      'el_h' => $el_h,
    ]);

    update_option('webnalytics_v3_heatmap_last_click', [
      'ts' => time(),
      'page_path' => $page_path,
      'device' => sanitize_text_field($p['device'] ?? ''),
    ], false);

    wp_send_json_success(['ok' => true], 200);


    // phpcs:enable WordPress.Security.NonceVerification.Missing
  }

  public function routes() {
    register_rest_route('webnalytics/v3', '/event', [
      'methods' => 'POST',
      'callback' => [$this, 'event'],
      'permission_callback' => function(\WP_REST_Request $r) {
        $nonce = $r->get_header('X-WP-Nonce');
        if (!$nonce) $nonce = $r->get_param('_wpnonce');
        return wp_verify_nonce($nonce, 'wp_rest');
      }
    ]);

    register_rest_route('webnalytics/v3', '/click', [
      'methods' => 'POST',
      'callback' => [$this, 'click'],
      'permission_callback' => function(\WP_REST_Request $r) {
        $nonce = $r->get_header('X-WP-Nonce');
        if (!$nonce) $nonce = $r->get_param('_wpnonce');
        return wp_verify_nonce($nonce, 'wp_rest');
      }
    ]);
  }

  public function event(\WP_REST_Request $r) {
    if (!$this->should_track()) return new WP_REST_Response(['ok'=>true,'skipped'=>true], 200);

    $p = $r->get_json_params();
    if (!is_array($p)) return new WP_REST_Response(['ok'=>false,'error'=>'bad_json'], 400);

    $sid  = sanitize_text_field($p['session_id'] ?? '');
    $visitor_id = sanitize_text_field($p['visitor_id'] ?? '');
    $name = sanitize_text_field($p['event_name'] ?? '');
    if (!$sid || !$name) return new WP_REST_Response(['ok'=>false,'error'=>'missing_fields'], 400);

    $page_url  = esc_url_raw($p['page_url'] ?? '');
    $page_path = sanitize_text_field($p['page_path'] ?? '');
    $page_type = sanitize_text_field($p['page_type'] ?? '');
    $object_id = isset($p['object_id']) ? (int)$p['object_id'] : null;

    $meta = (isset($p['meta']) && is_array($p['meta'])) ? $p['meta'] : [];
    $meta = array_map(function($value) {
      return is_scalar($value) ? sanitize_text_field((string)$value) : $value;
    }, $meta);

    $classification = $this->classify_request($name, $meta);
    if ($this->should_skip_by_bot_class($classification)) {
      Webnalytics_V3_DB::record_bot_counter(
        $classification['traffic_type'],
        $classification['bot_category'],
        $classification['bot_name'],
        $classification['bot_score'],
        $classification['bot_reasons']
      );
      return new WP_REST_Response(['ok'=>true,'skipped'=>true,'traffic_type'=>$classification['traffic_type']], 200);
    }

    $ref  = esc_url_raw($p['referrer'] ?? '');
    $ref_domain = $this->domain($ref);

    $utm_source   = sanitize_text_field($p['utm_source'] ?? '');
    $utm_medium   = sanitize_text_field($p['utm_medium'] ?? '');
    $utm_campaign = sanitize_text_field($p['utm_campaign'] ?? '');

    $device  = sanitize_text_field($p['device'] ?? '');
    $browser = sanitize_text_field($p['browser'] ?? '');
    $os      = sanitize_text_field($p['os'] ?? '');

    $country = '';
    if (!empty($_SERVER['HTTP_CF_IPCOUNTRY'])) {
      $country = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) );
    }

    $engaged_seconds = null;
    if ($name === 'page_engagement') {
      $engaged_seconds = max(0, (int)($meta['engaged_seconds'] ?? 0));
    }

    global $wpdb;
    $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);
    $events   = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_EVENTS);
    $now = gmdate('Y-m-d H:i:s');
    $visitors = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_VISITORS);
    $existing_session = $wpdb->get_row($wpdb->prepare("SELECT traffic_type, bot_score, bot_name, bot_category, is_verified_bot, bot_reasons, human_validated, validation_signals FROM $sessions WHERE session_id=%s LIMIT 1", $sid), ARRAY_A);
    if (is_array($existing_session) && isset($existing_session['bot_reasons'])) {
      $existing_session['bot_reasons'] = $existing_session['bot_reasons'] ? json_decode((string)$existing_session['bot_reasons'], true) : [];
    }
    $classification = $this->combine_classification($classification, is_array($existing_session) ? $existing_session : []);

    $is_returning = 0;
    if ($visitor_id) {
      $exists = $wpdb->get_var($wpdb->prepare("SELECT visitor_id FROM $visitors WHERE visitor_id=%s LIMIT 1", $visitor_id));
      if ($exists) {
        $is_returning = 1;
        $wpdb->query($wpdb->prepare("UPDATE $visitors SET last_seen=%s WHERE visitor_id=%s", $now, $visitor_id));
      } else {
        $wpdb->insert($visitors, ['visitor_id'=>$visitor_id,'first_seen'=>$now,'last_seen'=>$now]);
      }
    }

    $bot_reasons_json = !empty(Webnalytics_V3_DB::settings()['log_bot_reasons']) ? wp_json_encode($classification['bot_reasons']) : null;

    $wpdb->query($wpdb->prepare(
      "INSERT INTO $sessions
       (session_id, first_seen, last_seen, landing_url, landing_path, referrer, ref_domain, utm_source, utm_medium, utm_campaign, visitor_id, is_returning, device, browser, os, country, pageviews, engaged_seconds, is_bounce, human_validated, human_validated_at, validation_signals, traffic_type, bot_score, bot_reasons, bot_name, bot_category, is_verified_bot)
       VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%d,%s,%s,%s,%s,0,0,1,%d,%s,%s,%s,%d,%s,%s,%s,%d)
       ON DUPLICATE KEY UPDATE
        last_seen=VALUES(last_seen),
        referrer=COALESCE(NULLIF(referrer,''),VALUES(referrer)),
        ref_domain=COALESCE(NULLIF(ref_domain,''),VALUES(ref_domain)),
        utm_source=COALESCE(NULLIF(utm_source,''),VALUES(utm_source)),
        utm_medium=COALESCE(NULLIF(utm_medium,''),VALUES(utm_medium)),
        utm_campaign=COALESCE(NULLIF(utm_campaign,''),VALUES(utm_campaign)),
        visitor_id=COALESCE(NULLIF(visitor_id,''),VALUES(visitor_id)),
        is_returning=GREATEST(is_returning, VALUES(is_returning)),
        device=COALESCE(NULLIF(device,''),VALUES(device)),
        browser=COALESCE(NULLIF(browser,''),VALUES(browser)),
        os=COALESCE(NULLIF(os,''),VALUES(os)),
        country=COALESCE(NULLIF(country,''),VALUES(country)),
        landing_url=COALESCE(NULLIF(landing_url,''),VALUES(landing_url)),
        landing_path=COALESCE(NULLIF(landing_path,''),VALUES(landing_path)),
        human_validated=GREATEST(human_validated, VALUES(human_validated)),
        human_validated_at=CASE WHEN VALUES(human_validated)=1 AND human_validated_at IS NULL THEN VALUES(human_validated_at) ELSE human_validated_at END,
        validation_signals=COALESCE(NULLIF(VALUES(validation_signals),''), validation_signals),
        traffic_type=VALUES(traffic_type),
        bot_score=GREATEST(bot_score, VALUES(bot_score)),
        bot_reasons=COALESCE(VALUES(bot_reasons), bot_reasons),
        bot_name=COALESCE(NULLIF(bot_name,''),VALUES(bot_name)),
        bot_category=COALESCE(NULLIF(bot_category,''),VALUES(bot_category)),
        is_verified_bot=GREATEST(is_verified_bot, VALUES(is_verified_bot))",
      $sid,$now,$now,$page_url,$page_path,$ref,$ref_domain,$utm_source,$utm_medium,$utm_campaign,$visitor_id,$is_returning,$device,$browser,$os,$country,
      (int)($classification['human_validated'] ?? 0), !empty($classification['human_validated']) ? $now : null, !empty($classification['validation_signals']) ? implode(',', (array)$classification['validation_signals']) : null,
      $classification['traffic_type'],(int)$classification['bot_score'],$bot_reasons_json,(string)$classification['bot_name'],(string)$classification['bot_category'],(int)$classification['is_verified_bot']
    ));

    $wpdb->insert($events, [
      'session_id'=>$sid,
      'event_name'=>$name,
      'page_url'=>$page_url,
      'page_path'=>$page_path,
      'page_type'=>$page_type,
      'object_id'=>$object_id,
      'engaged_seconds'=>$engaged_seconds,
      'meta'=>wp_json_encode($meta),
      'created_at'=>$now
    ], ['%s','%s','%s','%s','%s','%d','%d','%s','%s']);

    if ($name === 'page_view') {
      $wpdb->query($wpdb->prepare("UPDATE $sessions SET pageviews=pageviews+1 WHERE session_id=%s", $sid));
    }
    if ($name === 'page_engagement' && $engaged_seconds !== null && $engaged_seconds > 0) {
      $wpdb->query($wpdb->prepare("UPDATE $sessions SET engaged_seconds=engaged_seconds+%d, is_bounce=0 WHERE session_id=%s", $engaged_seconds, $sid));
    }
    if (!empty($classification['human_validated'])) {
      $signals_sql = !empty($classification['validation_signals']) ? implode(',', (array)$classification['validation_signals']) : '';
      $wpdb->query($wpdb->prepare("UPDATE $sessions SET human_validated=1, human_validated_at=COALESCE(human_validated_at,%s), validation_signals=COALESCE(NULLIF(validation_signals,''), %s), traffic_type='human', bot_score=LEAST(bot_score, 15) WHERE session_id=%s AND is_verified_bot=0 AND (traffic_type='human' OR traffic_type='suspected_bot')", $now, $signals_sql, $sid));
    }
    if (in_array($name, ['search','add_to_cart','begin_checkout','purchase'], true)) {
      $wpdb->query($wpdb->prepare("UPDATE $sessions SET is_bounce=0 WHERE session_id=%s", $sid));
    }

    return new WP_REST_Response(['ok'=>true,'traffic_type'=>$classification['traffic_type']], 200);
  }

  public function click(\WP_REST_Request $r) {
    if (!$this->should_track()) return new WP_REST_Response(['ok'=>true,'skipped'=>true], 200);

    $classification = $this->classify_request('heatmap_click', []);
    if ($this->should_skip_by_bot_class($classification)) {
      Webnalytics_V3_DB::record_bot_counter($classification['traffic_type'], $classification['bot_category'], $classification['bot_name'], $classification['bot_score'], $classification['bot_reasons']);
      return new WP_REST_Response(['ok'=>true,'skipped'=>true,'traffic_type'=>$classification['traffic_type']], 200);
    }

    $s = Webnalytics_V3_DB::settings();
    if (empty($s['track_heatmap'])) return new WP_REST_Response(['ok'=>true,'skipped'=>true], 200);

    $p = $r->get_json_params();
    if (!is_array($p)) return new WP_REST_Response(['ok'=>false,'error'=>'bad_json'], 400);

    $page_path = sanitize_text_field($p['page_path'] ?? '');
    $page_url  = esc_url_raw($p['page_url'] ?? '');
    $x = (int) ($p['x'] ?? 0);
    $y = (int) ($p['y'] ?? 0);
    $vw = (int) ($p['vw'] ?? 1);
    $vh = (int) ($p['vh'] ?? 1);

    if ($page_path === '' || $vw < 1 || $vh < 1) {
      return new WP_REST_Response(['ok'=>false,'error'=>'missing_fields'], 400);
    }

    $el_tag  = sanitize_text_field($p['el_tag'] ?? '');
    $el_path = sanitize_text_field($p['el_path'] ?? '');
    $el_left = isset($p['el_left']) ? (int)$p['el_left'] : null;
    $el_top  = isset($p['el_top']) ? (int)$p['el_top'] : null;
    $el_w    = isset($p['el_w']) ? (int)$p['el_w'] : null;
    $el_h    = isset($p['el_h']) ? (int)$p['el_h'] : null;

    $el_hash = null;
    if ($el_path !== '') {
      // 16-byte binary hash for grouping elements
      $el_hash = pack('H*', md5($el_tag . '|' . $el_path));
    }

    Webnalytics_V3_DB::insert_click([
      'page_path' => $page_path,
      'page_url' => $page_url,
      'x' => max(0,$x),
      'y' => max(0,$y),
      'vw' => $vw,
      'vh' => $vh,
      'device' => sanitize_text_field($p['device'] ?? ''),
      'session_id' => sanitize_text_field($p['session_id'] ?? ''),
      'visitor_id' => sanitize_text_field($p['visitor_id'] ?? ''),
      'el_tag' => $el_tag,
      'el_path' => $el_path,
      'el_hash' => $el_hash,
      'el_left' => $el_left,
      'el_top' => $el_top,
      'el_w' => $el_w,
      'el_h' => $el_h,
    ]);

    return new WP_REST_Response(['ok'=>true], 200);
  }


  private function sid_cookie() {
    return !empty($_COOKIE['webnalytics_v3_sid']) ? sanitize_text_field( wp_unslash( $_COOKIE['webnalytics_v3_sid'] ) ) : '';
  }

  private function search_type() {
    // Default: WP search. If the main query is product-focused, mark as Woo product search.
    if (!is_search()) return 'wp';
    $pt = get_query_var('post_type');
    if (empty($pt) && isset($_GET['post_type'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading public query var for search context; sanitized.
      $pt = sanitize_text_field( wp_unslash( $_GET['post_type'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading public query var for search context; sanitized.
    }
    if (is_array($pt)) {
      $pt = array_map('strval', $pt);
      if (in_array('product', $pt, true)) return 'woo_product';
    } else {
      if ((string)$pt === 'product') return 'woo_product';
    }
    return 'wp';
  }


  /**
   * Public AJAX ping from the frontend heatmap collector.
   * This lets us verify that the JS is injected/executing even if the site has zero clicks.
   */
  public function heatmap_ping_ajax() {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Public ping uses rotating site key, not a user nonce.
    $key = isset($_POST['key']) ? sanitize_text_field(wp_unslash($_POST['key'])) : '';
    $expected = $this->ensure_public_collector_key();
    if (empty($key) || !hash_equals($expected, $key)) {
      wp_send_json_error(['error' => 'bad_key'], 403);
    }

    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '';
    update_option('webnalytics_v3_heatmap_last_ping', [
      'ts' => time(),
      'ua' => $ua,
    ], false);

    wp_send_json_success(['ok' => true], 200);


    // phpcs:enable WordPress.Security.NonceVerification.Missing
  }

  public function hook_add_to_cart($cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data) {
    $sid = $this->sid_cookie();
    if (!$sid) return;
    $this->server_event($sid, 'add_to_cart', 'cart', (int)$product_id, ['qty'=>(int)$quantity,'source'=>'server']);
  }

  public function hook_begin_checkout() {
    if (!function_exists('is_checkout') || !is_checkout()) return;
    $sid = $this->sid_cookie();
    if (!$sid) return;
    $this->server_event($sid, 'begin_checkout', 'checkout', null, ['source'=>'server']);
  }

  public function hook_purchase($order_id) {
    $sid = $this->sid_cookie();
    if (!$sid || !function_exists('wc_get_order')) return;
    $order = wc_get_order($order_id);
    if (!$order) return;

    $items = [];
    foreach ($order->get_items() as $it) {
      $items[] = ['product_id'=>(int)$it->get_product_id(), 'qty'=>(int)$it->get_quantity()];
    }

    $this->server_event($sid, 'purchase', 'purchase', (int)$order_id, [
      'total'=>(float)$order->get_total(),
      'currency'=>(string)$order->get_currency(),
      'items'=>$items,
      'source'=>'server'
    ]);
  }

  private function server_event($sid, $event, $page_type, $object_id, $meta) {
    global $wpdb;
    $events = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_EVENTS);

    $wpdb->insert($events, [
      'session_id'=>$sid,
      'event_name'=>$event,
      'page_url'=>'',
      'page_path'=>'',
      'page_type'=>$page_type,
      'object_id'=>$object_id,
      'engaged_seconds'=>null,
      'meta'=>wp_json_encode($meta),
      'created_at'=>gmdate('Y-m-d H:i:s')
    ], ['%s','%s','%s','%s','%s','%d','%d','%s','%s']);
  }

  private function domain($url) {
    $h = $url ? wp_parse_url($url, PHP_URL_HOST) : '';
    return $h ? strtolower(preg_replace('/^www\./','',$h)) : '';
  }

  private function page_path() {
    $req_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
    $path = wp_parse_url( home_url( add_query_arg( [], $req_uri ) ), PHP_URL_PATH );
    return $path ?: '/';
  }
  private function page_type() {
    if (function_exists('is_product') && is_product()) return 'product';
    if (function_exists('is_product_category') && is_product_category()) return 'product_category';
    if (function_exists('is_cart') && is_cart()) return 'cart';
    if (function_exists('is_checkout') && is_checkout()) return 'checkout';
    if (is_search()) return 'search';
    if (is_home() || is_front_page()) return 'home';
    if (is_page()) return 'page';
    if (is_single()) return 'post';
    if (is_404()) return '404';
    return 'other';
  }
  private function object_id() {
    if ((function_exists('is_product') && is_product()) || is_page() || is_single()) return (int)get_the_ID();
    if (function_exists('is_product_category') && is_product_category()) {
      $t = get_queried_object();
      return $t && !is_wp_error($t) ? (int)$t->term_id : 0;
    }
    return 0;
  }
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
